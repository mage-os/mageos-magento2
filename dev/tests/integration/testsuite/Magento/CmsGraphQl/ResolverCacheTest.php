<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CmsGraphQl;

use Magento\CmsGraphQl\Model\Resolver\Blocks;
use Magento\CmsGraphQl\Model\Resolver\Page;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\ObjectManager\Config\Reader\Dom;
use Magento\GraphQlResolverCache\Model\Resolver\Result\CacheKey\Calculator\Provider;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Check resolver cache variation with and without customer data.
 */
class ResolverCacheTest extends TestCase
{
    /**
     * Merge only the GraphQL configuration of the selected modules.
     *
     * @param array $modules
     * @param array $expected
     * @return void
     */
    #[DataProvider('moduleSets')]
    public function testCacheFactors(array $modules, array $expected): void
    {
        $manager = Bootstrap::getObjectManager();
        $reader = $manager->get(Reader::class);
        $files = [];
        foreach ($modules as $module) {
            $path = $reader->getModuleDir('etc', $module) . '/graphql/di.xml';
            $files[$path] = file_get_contents($path);
        }
        $resolver = $this->createStub(FileResolverInterface::class);
        $resolver->method('get')->willReturn($files);
        $config = $manager->create(Dom::class, ['fileResolver' => $resolver])->read('graphql');
        $factors = $config[Provider::class]['arguments']['factorProviders'];
        foreach ([Page::class, Blocks::class] as $class) {
            self::assertEqualsCanonicalizing($expected, array_keys($factors[$class]));
        }
    }

    /**
     * @return array
     */
    public static function moduleSets(): array
    {
        return [
            'guest' => [['Magento_CmsGraphQl'], ['currency', 'store']],
            'customer' => [
                ['Magento_CmsGraphQl', 'Magento_CustomerGraphQl'],
                ['currency', 'store', 'customergroup', 'customertaxrate', 'isloggedin'],
            ],
        ];
    }
}
