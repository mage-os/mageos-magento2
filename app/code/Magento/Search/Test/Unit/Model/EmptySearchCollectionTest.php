<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Search\Test\Unit\Model;

use Magento\Search\Model\EmptySearchCollection;
use PHPUnit\Framework\TestCase;

class EmptySearchCollectionTest extends TestCase
{
    public function testFilterWithoutProviderReturnsNoResults(): void
    {
        $collection = new EmptySearchCollection();
        self::assertSame($collection, $collection->addSearchFilter('boots'));
        self::assertCount(0, $collection);
        self::assertSame([], iterator_to_array($collection));
    }
}
