<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Store\Model;

use Magento\Config\Model\ResourceModel\Config;
use Magento\Framework\App\Config\ConfigResource\ConfigInterface;
use Magento\Framework\App\Config\Storage\Writer;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\ObjectManager\Config\Reader\Dom;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * An existing installation must be able to boot the CLI before setup:upgrade enables new modules.
 */
class ConfigurationBootstrapTest extends TestCase
{
    public function testConfigurationStorageIsAvailableBeforeEnablingStoreConfig(): void
    {
        $manager = Bootstrap::getObjectManager();
        $store = $manager->get(ComponentRegistrar::class)->getPath(ComponentRegistrar::MODULE, 'Magento_Store');
        $resolver = $this->createStub(FileResolverInterface::class);
        $resolver->method('get')->willReturn([
            file_get_contents(BP . '/app/etc/di.xml'),
            file_get_contents($store . '/etc/di.xml'),
        ]);

        $config = $manager->create(Dom::class, ['fileResolver' => $resolver])->read('global');

        self::assertSame(Config::class, $config['preferences'][ConfigInterface::class] ?? null);
        self::assertSame(Writer::class, $config['preferences'][WriterInterface::class] ?? null);
        self::assertArrayHasKey('resource', $config[Value::class]['arguments'] ?? []);
    }
}
