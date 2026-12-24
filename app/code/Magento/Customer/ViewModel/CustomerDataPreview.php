<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\ViewModel;

use Magento\Customer\Block\CustomerData;
use Magento\Customer\ViewModel\Customer\Auth;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\State as AppState;
use Magento\Framework\App\View\Deployment\Version as DeploymentVersion;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Inline scripts that show customer data sections at first paint, before RequireJS and Knockout have loaded
 *
 * The page is cached for all visitors of a kind, so per-visitor data comes from the customer data cache in
 * localStorage. Each script inlines Magento_Customer/js/customer-data/storage-validity.js, whose getSection()
 * returns a section only where customer-data.js will show that stored section as it is on this page.
 */
class CustomerDataPreview implements ArgumentInterface
{
    private const VALIDITY_SCRIPT = 'Magento_Customer::js/customer-data/storage-validity.js';

    private const CACHE_KEY_PREFIX = 'customer_data_preview_';

    /**
     * The CustomerData block is where customer-data.js gets its settings (Magento_Customer::js/customer-data.phtml):
     * its expirable section names are a DI argument of that type, which Magento_Persistent extends. Reading them
     * from the block keeps the preview's rules in step with customer-data.js.
     *
     * @param Auth $auth
     * @param CustomerData $customerData
     * @param StoreManagerInterface $storeManager
     * @param AssetRepository $assetRepository
     * @param ConfigCache $configCache
     * @param DeploymentVersion $deploymentVersion
     * @param AppState $appState
     * @param InlineInterface $inlineTranslation
     */
    public function __construct(
        private readonly Auth $auth,
        private readonly CustomerData $customerData,
        private readonly StoreManagerInterface $storeManager,
        private readonly AssetRepository $assetRepository,
        private readonly ConfigCache $configCache,
        private readonly DeploymentVersion $deploymentVersion,
        private readonly AppState $appState,
        private readonly InlineInterface $inlineTranslation
    ) {
    }

    /**
     * Whether the page is rendered for a logged-in customer
     *
     * @return bool
     */
    public function isLoggedIn(): bool
    {
        return $this->auth->isLoggedIn();
    }

    /**
     * Whether the page may show the guest greeting at first paint
     *
     * True for anonymous visitors. Magento_Persistent excludes visitors it recognises by their persistent cookie,
     * whom it greets by name. Not with inline translation active: the welcome message is already editable in the
     * Knockout binding, and a second copy as text would show up as another, HTML-escaped entry.
     *
     * @return bool
     */
    public function showsGuestGreeting(): bool
    {
        return !$this->isLoggedIn() && !$this->inlineTranslation->isAllowed();
    }

    /**
     * Wrap a script body that previews customer data
     *
     * The body runs with two variables: `validity`, the storage-validity module, and `config`, the settings of
     * customer-data.js on this page (isLoggedIn, customerShare, expirableSectionNames, expirableSectionLifetime)
     * plus websiteId and storeId. A typical body starts with
     * `const section = validity.getSection(validity.read, 'cart', config);` and returns when it is null.
     * Errors thrown by the module or the body, such as from blocked storage, are caught.
     *
     * @param string $body JavaScript
     * @return string JavaScript for an inline script tag; empty when the rules cannot be read
     */
    public function getScript(string $body): string
    {
        $validity = $this->getValidityScript();
        if ($validity === '') {
            return '';
        }
        $store = $this->storeManager->getStore();
        $config = json_encode(
            [
                'isLoggedIn' => $this->isLoggedIn() ? 1 : 0,
                'customerShare' => (string) $this->auth->getCustomerShareScope(),
                'expirableSectionNames' => $this->customerData->getExpirableSectionNames(),
                'expirableSectionLifetime' => (int) $this->customerData->getExpirableSectionLifetime(),
                'websiteId' => (int) $store->getWebsiteId(),
                'storeId' => (int) $store->getId(),
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        );

        return <<<JS
(function (config) {
    'use strict';

    let validity;

    try {
        (function (define) {
{$validity}
        }(function (dependencies, factory) {
            validity = (typeof dependencies === 'function' ? dependencies : factory)();
        }));
{$body}
    } catch (e) {
        // Blocked storage, unexpected data or an overridden module: leave it to Knockout.
    }
}({$config}));
JS;
    }

    /**
     * Content of storage-validity.js as deployed, cached per static content version
     *
     * Reading an asset runs its preprocessors (JS minification included) and may rewrite its copy in
     * var/view_preprocessed, so it is read once per deployment rather than on every page and kept in the config
     * cache. In developer mode the file is read every time, so that changes to it show without a cache flush; in
     * default mode the static content version stays the same, so a changed file shows after the config cache is
     * cleaned.
     *
     * @return string empty when the file cannot be read
     */
    private function getValidityScript(): string
    {
        try {
            $asset = $this->assetRepository->createAsset(self::VALIDITY_SCRIPT);
            if ($this->appState->getMode() === AppState::MODE_DEVELOPER) {
                return (string) $asset->getContent();
            }
            $cacheKey = self::CACHE_KEY_PREFIX . sha1($asset->getPath() . '|' . $this->deploymentVersion->getValue());
            $content = $this->configCache->load($cacheKey);
            if (is_string($content) && $content !== '') {
                return $content;
            }
            $content = (string) $asset->getContent();
            if ($content !== '') {
                $this->configCache->save($content, $cacheKey);
            }

            return $content;
        } catch (LocalizedException | NotFoundException | \UnexpectedValueException $e) {
            return '';
        }
    }
}
