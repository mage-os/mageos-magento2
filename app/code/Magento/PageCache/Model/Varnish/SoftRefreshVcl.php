<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Model\Varnish;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\PageCache\PageGenerations;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;

/**
 * The part of the VCL that delivers outdated pages while Varnish fetches the new ones
 */
class SoftRefreshVcl
{
    private const FILE = 'varnish-soft-refresh.vcl';

    /**
     * @param DeploymentConfig $deploymentConfig
     * @param Reader $reader
     * @param ReadFactory $readFactory
     */
    public function __construct(
        private readonly DeploymentConfig $deploymentConfig,
        private readonly Reader $reader,
        private readonly ReadFactory $readFactory
    ) {
    }

    /**
     * Whether the VCL has to support soft refresh.
     *
     * The VCL can be generated on the command line, so PHP-FPM is not required here.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->deploymentConfig->get(PageGenerations::CONFIG_PATH) === true;
    }

    /**
     * Get the VCL to insert into the template.
     *
     * @return string
     */
    public function getVcl(): string
    {
        return $this->isEnabled()
            ? $this->readFactory->create($this->reader->getModuleDir(Dir::MODULE_ETC_DIR, 'Magento_PageCache'))
                ->readFile(self::FILE)
            : '';
    }

    /**
     * Limit the time an outdated page may be delivered.
     *
     * @param int $gracePeriod
     * @return int
     */
    public function limitGracePeriod(int $gracePeriod): int
    {
        return $this->isEnabled() ? min($gracePeriod, PageGenerations::MAX_OUTDATED_SECONDS) : $gracePeriod;
    }
}
