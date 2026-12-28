<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\TestFramework\Dependency\DbRule;
use Magento\TestFramework\Dependency\RuleInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Database use through resource models also contributes to the module graph.
 */
class ResourceModelDependencyTest extends TestCase
{
    /**
     * @param string $source
     * @param string $type
     */
    #[DataProvider('queries')]
    public function testDependency(string $source, string $type): void
    {
        $rule = new DbRule(['foreign_table' => 'Magento\Provider']);
        $file = '/module/Model/ResourceModel/Resource.php';
        $deps = $rule->getDependencyInfo('Magento\Consumer', 'php', $file, $source);

        self::assertSame([['modules' => ['Magento\Provider'], 'type' => $type, 'source' => 'foreign_table']], $deps);
    }

    /**
     * @return array
     */
    public static function queries(): array
    {
        return [
            ['$this->_init("foreign_table", "id");', RuleInterface::TYPE_HARD],
            ['$this->getTableName("foreign_table");', RuleInterface::TYPE_HARD],
            ['$table = $this->getTable("foreign_table");', RuleInterface::TYPE_HARD],
            [
                '$table = $this->getTable("foreign_table"); if (!$this->getConnection()->isTableExists($table))'
                . ' { return $this; }',
                RuleInterface::TYPE_SOFT
            ],
            [
                '$table = $this->getTable("foreign_table"); if (!$this->getConnection()->isTableExists($other))'
                . ' { return; }',
                RuleInterface::TYPE_HARD
            ]
        ];
    }
}
