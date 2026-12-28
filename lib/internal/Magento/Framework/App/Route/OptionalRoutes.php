<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Route;

/**
 * Routes supplied by optional modules independently of layout block data.
 */
class OptionalRoutes
{
    /**
     * @param string[] $routes
     */
    public function __construct(private array $routes = [])
    {
    }

    /**
     * Return an empty route when the corresponding feature is unavailable.
     *
     * @param string $name
     * @return string
     */
    public function get(string $name): string
    {
        return $this->routes[$name] ?? '';
    }
}
