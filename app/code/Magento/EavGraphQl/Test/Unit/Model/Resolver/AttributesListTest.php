<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\EavGraphQl\Test\Unit\Model\Resolver;

use Magento\EavGraphQl\Model\Output\GetAttributeDataInterface;
use Magento\EavGraphQl\Model\Resolver\AttributesList;
use Magento\EavGraphQl\Model\Resolver\GetFilteredAttributes;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\EnumLookup;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\TestCase;

class AttributesListTest extends TestCase
{
    public function testUnmappedEntityCannotReachAttributeRepository(): void
    {
        $lookup = $this->createStub(EnumLookup::class);
        $lookup->method('getEnumValueFromField')->willReturn('');
        $attributes = $this->createMock(GetFilteredAttributes::class);
        $attributes->expects(self::never())->method('execute');
        $resolver = new AttributesList($lookup, $this->createStub(GetAttributeDataInterface::class), $attributes);
        $this->expectException(GraphQlInputException::class);
        $resolver->resolve(
            $this->createStub(Field::class),
            null,
            $this->createStub(ResolveInfo::class),
            null,
            ['entityType' => 'UNAVAILABLE']
        );
    }
}
