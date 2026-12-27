<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TaxClass\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\PatchHistory;
use Magento\TaxClass\Setup\Patch\Data\CreateDefaultTaxClasses;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Preserve existing tax class assignments when separating customer groups from tax calculation.
 */
class CreateDefaultTaxClassesTest extends TestCase
{
    public function testExistingInstallation(): void
    {
        $setup = $this->createMock(ModuleDataSetupInterface::class);
        $setup->expects(self::never())->method('getConnection');
        $history = $this->createMock(PatchHistory::class);
        $history->expects(self::once())->method('isApplied')->with('old_patch')->willReturn(true);
        $patch = new CreateDefaultTaxClasses($setup, $history, ['old_patch']);
        self::assertSame([], $patch->getAliases());
        $patch->apply();
    }

    /**
     * @param int|false $existingId
     * @return void
     */
    #[DataProvider('taxClassProvider')]
    public function testCreateOnEmptyTableOnly(int|false $existingId): void
    {
        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $connection = $this->createMock(AdapterInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturn('shop_tax_class');
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('limit')->willReturnSelf();
        $connection->expects(self::once())->method('select')->willReturn($select);
        $connection->expects(self::once())->method('fetchOne')->with($select)->willReturn($existingId);
        $connection->expects($existingId === false ? self::once() : self::never())
            ->method('insertMultiple')->with('shop_tax_class', [
                ['class_id' => 2, 'class_name' => 'Taxable Goods', 'class_type' => 'PRODUCT'],
                ['class_id' => 3, 'class_name' => 'Retail Customer', 'class_type' => 'CUSTOMER'],
            ]);
        (new CreateDefaultTaxClasses($setup, $this->createStub(PatchHistory::class)))->apply();
    }

    /**
     * @return array
     */
    public static function taxClassProvider(): array
    {
        return ['existing classes' => [9], 'empty table' => [false]];
    }
}
