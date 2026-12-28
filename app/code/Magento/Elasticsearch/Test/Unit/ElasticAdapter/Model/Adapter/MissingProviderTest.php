<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\Test\Unit\ElasticAdapter\Model\Adapter;

use LogicException;
use Magento\AdvancedSearch\Model\Client\ClientResolver;
use Magento\Elasticsearch\Elasticsearch5\Model\Adapter\BatchDataMapper\CategoryFieldsProviderProxy;
use Magento\Elasticsearch\Elasticsearch5\Model\Adapter\FieldMapper\ProductFieldMapperProxy;
use Magento\Elasticsearch\Elasticsearch5\Model\Client\ClientFactoryProxy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MissingProviderTest extends TestCase
{
    /**
     * @return array
     */
    public static function proxies(): array
    {
        return [
            [CategoryFieldsProviderProxy::class, 'getFields', [[], 0]],
            [ProductFieldMapperProxy::class, 'getAllAttributesTypes', []],
            [ClientFactoryProxy::class, 'create', []],
        ];
    }

    /**
     * @param string $class
     * @param string $method
     * @param array $arguments
     * @return void
     */
    #[DataProvider('proxies')]
    public function testNoProviderForEngine(string $class, string $method, array $arguments): void
    {
        $resolver = $this->createStub(ClientResolver::class);
        $resolver->method('getCurrentEngine')->willReturn('other');
        $proxy = new $class($resolver, []);
        $this->expectException(LogicException::class);
        $proxy->$method(...$arguments);
    }
}
