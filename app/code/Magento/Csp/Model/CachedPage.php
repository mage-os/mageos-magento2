<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp\Model;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * What the CSP header needs to know about a page that is served from the built-in full page cache.
 *
 * Such a request is not routed, so neither the request nor a controller can tell which page it is.
 */
class CachedPage implements ResetAfterRequestInterface
{
    /**
     * @var string|null
     */
    private ?string $fullActionName = null;

    /**
     * @var PolicyInterface[]|null
     */
    private ?array $policies = null;

    /**
     * Set the page that is served from the cache.
     *
     * @param string $fullActionName
     * @param PolicyInterface[]|null $policies The complete list for a page whose controller modifies the policies
     * @return void
     */
    public function set(string $fullActionName, ?array $policies = null): void
    {
        $this->fullActionName = $fullActionName;
        $this->policies = $policies;
    }

    /**
     * Get the full action name, or null if the page is not served from the cache.
     *
     * @return string|null
     */
    public function getFullActionName(): ?string
    {
        return $this->fullActionName;
    }

    /**
     * Get the complete list of policies, or null if they have to be collected.
     *
     * @return PolicyInterface[]|null
     */
    public function getPolicies(): ?array
    {
        return $this->policies;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->fullActionName = null;
        $this->policies = null;
    }
}
