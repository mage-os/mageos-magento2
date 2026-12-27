<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TaxClass\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchHistory;
use Magento\Tax\Model\ClassModel;

/**
 * Seed the class IDs used by the default customer groups and product attribute.
 */
class CreateDefaultTaxClasses implements DataPatchInterface
{
    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param PatchHistory $history
     * @param string[] $predecessors
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly PatchHistory $history,
        private readonly array $predecessors = []
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        // The original patch also creates product attributes and rates. Do not mark it applied on new installs.
        foreach ($this->predecessors as $patch) {
            if ($this->history->isApplied($patch)) {
                return;
            }
        }

        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('tax_class');
        if ($connection->fetchOne($connection->select()->from($table, ['class_id'])->limit(1)) === false) {
            $connection->insertMultiple($table, [
                ['class_id' => 2, 'class_name' => 'Taxable Goods', 'class_type' => ClassModel::TAX_CLASS_TYPE_PRODUCT],
                [
                    'class_id' => 3,
                    'class_name' => 'Retail Customer',
                    'class_type' => ClassModel::TAX_CLASS_TYPE_CUSTOMER
                ],
            ]);
        }
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
