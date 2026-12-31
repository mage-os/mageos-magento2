<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Cache;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Observe the normal type list writes within one request without changing the persistent flags.
 */
class InvalidationCollector implements ResetAfterRequestInterface
{
    /** @var array<string, array{requests:int, pending:bool, cleaned:bool}>|null */
    private ?array $entries = null;

    /**
     * Start a batch. Keep the existing batch across internal forwards.
     *
     * @return void
     */
    public function start(): void
    {
        $this->entries ??= [];
    }

    /**
     * Retain the state before the first request for a type.
     *
     * @param string[] $types
     * @param array $pending
     * @return void
     */
    public function record(array $types, array $pending): void
    {
        if ($this->entries === null) {
            return;
        }
        foreach ($types as $type) {
            $this->entries[$type] ??= ['requests' => 0, 'pending' => isset($pending[$type]), 'cleaned' => false];
            $this->entries[$type]['requests']++;
            if ($this->entries[$type]['cleaned']) {
                $this->entries[$type]['pending'] = isset($pending[$type]);
                $this->entries[$type]['cleaned'] = false;
            }
        }
    }

    /**
     * An explicit clean supersedes earlier requests for this type.
     *
     * @param string $type
     * @return void
     */
    public function cleaned(string $type): void
    {
        if (isset($this->entries[$type])) {
            $this->entries[$type]['cleaned'] = true;
        }
    }

    /**
     * Finish before running any consumers so their own invalidations cannot re-enter the batch.
     *
     * @return array<string, array{requests:int, pending:bool, cleaned:bool}>
     */
    public function finish(): array
    {
        $entries = $this->entries;
        $this->entries = null;
        return $entries ?? [];
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->entries = null;
    }
}
