<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Config;

/**
 * Coordinate value writes, including nested backend model writes, with a single configuration reload.
 */
class ConfigSave
{
    /** @var bool */
    private static bool $pending = false;

    /**
     * Reload system configuration even if only part of the batch was persisted.
     *
     * An error can leave a transaction open. Reloading then would cache values that are never committed.
     *
     * @param ReinitableConfigInterface $config
     * @param callable $save
     * @return void
     */
    public static function execute(ReinitableConfigInterface $config, callable $save): void
    {
        $previous = self::$pending;
        self::$pending = true;
        $reload = false;
        try {
            $save();
            $reload = true;
        } catch (\Exception $exception) {
            $reload = true;
            throw $exception;
        } finally {
            self::$pending = $previous;
            if ($reload) {
                $config->reinit();
            }
        }
    }

    /**
     * Whether the caller will reload config after persisting these values.
     *
     * @return bool
     */
    public static function isReloadPending(): bool
    {
        return self::$pending;
    }
}
