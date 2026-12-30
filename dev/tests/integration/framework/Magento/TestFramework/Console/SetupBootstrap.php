<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TestFramework\Console;

use Magento\Framework\App\ObjectManagerFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Setup\Model\Bootstrap;

/**
 * Applies additional DI configuration to the object managers that a setup command creates while it runs
 */
class SetupBootstrap extends Bootstrap
{
    /**
     * @param array $diConfiguration
     */
    public function __construct(private readonly array $diConfiguration)
    {
    }

    /**
     * @inheritdoc
     */
    public function createObjectManagerFactory($rootDir, array $initParams)
    {
        $factory = parent::createObjectManagerFactory($rootDir, $initParams);

        return new class ($factory, $this->diConfiguration) {
            /**
             * @param ObjectManagerFactory $factory
             * @param array $diConfiguration
             */
            public function __construct(
                private readonly ObjectManagerFactory $factory,
                private readonly array $diConfiguration
            ) {
            }

            /**
             * Create the object manager and apply the additional configuration
             *
             * @param array $arguments
             * @return ObjectManagerInterface
             */
            public function create(array $arguments): ObjectManagerInterface
            {
                $objectManager = $this->factory->create($arguments);
                $objectManager->configure($this->diConfiguration);

                return $objectManager;
            }
        };
    }
}
