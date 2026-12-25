<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Setup;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Setup\Declaration\Schema\Dto\Columns\Integer;
use Magento\Framework\Setup\Declaration\Schema\Dto\Columns\StringBinary;
use Magento\Framework\Setup\Declaration\Schema\Dto\Columns\Timestamp;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraints\Internal;
use Magento\Framework\Setup\Declaration\Schema\Dto\Index;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Morozov\PgCompat\DB\Dialect\NameResolver;
use Morozov\PgCompat\DB\Dialect\TypeMapper;
use Morozov\PgCompat\DB\EngineResolver;
use Morozov\PgCompat\DB\Setup\ColumnSignature;
use Morozov\PgCompat\DB\Setup\Comparator;
use Morozov\PgCompat\DB\Setup\DeclaredNames;
use PHPUnit\Framework\TestCase;

class SchemaComparisonTest extends TestCase
{
    public function testTypesStoredTheSameWayAreEqualOnPostgresOnly(): void
    {
        $table = $this->table();
        $declared = new Integer('id', 'int', $table, null, false, true, false, 0, 'ID');
        $existing = new Integer('id', 'bigint', $table, null, false, false, false, 0);

        $this->assertTrue($this->comparator('postgresql')->compare($declared, $existing));
        $this->assertFalse($this->comparator('mysql')->compare($declared, $existing));

        $this->assertTrue($this->comparator('postgresql')->compare(
            new Timestamp('at', 'datetime', $table, 'NULL', true, null, 'At'),
            new Timestamp('at', 'timestamp', $table, 'NULL', true, null)
        ));
    }

    public function testMissingOnUpdateIsFound(): void
    {
        $table = $this->table();
        $column = static fn (?string $onUpdate) =>
            new Timestamp('at', 'timestamp', $table, 'CURRENT_TIMESTAMP', false, $onUpdate);

        $this->assertFalse(
            $this->comparator('postgresql')->compare($column('CURRENT_TIMESTAMP'), $column(null))
        );
    }

    public function testRealChangesAreStillFound(): void
    {
        $table = $this->table();
        $comparator = $this->comparator('postgresql');
        $column = static fn (int $length, bool $nullable = false, ?string $default = null) =>
            new StringBinary('code', 'varchar', $table, $length, $nullable, $default);

        $this->assertFalse($comparator->compare($column(64), $column(32)));
        $this->assertFalse($comparator->compare($column(32, true), $column(32)));
        $this->assertFalse($comparator->compare($column(32, false, 'a'), $column(32, false, 'b')));
        $this->assertTrue($comparator->compare($column(32), $column(32, false, '')));
    }

    public function testStoredNamesAreMatchedByNameAndThenByColumns(): void
    {
        $table = $this->table();
        $a = new Integer('a', 'int', $table, null, false, false, false);
        $b = new Integer('b', 'int', $table, null, false, false, false);
        $index = static fn (string $name, array $columns) => new Index($name, 'index', $table, $columns, 'btree', $name);

        $declared = $this->table(
            ['T_A' => $index('T_A', [$a]), 'T_B' => $index('T_B', [$b])],
            ['T_UNQ' => new Internal('T_UNQ', 'unique', $table, 'T_UNQ', [$a, $b])]
        );
        $existing = $this->table(
            ['t_T_A' => $index('t_T_A', [$a]), 't__temp1_b' => $index('t__temp1_b', [$b]), 'old' => $index('old', [$b, $a])],
            ['t_wrong' => new Internal('t_wrong', 'unique', $table, 't_wrong', [$b, $a])]
        );

        $result = (new DeclaredNames(new NameResolver()))->apply($declared, $existing);

        $this->assertSame(['T_A', 'T_B', 'old'], array_keys($result->getIndexes()));
        $this->assertSame(['t_wrong'], array_keys($result->getConstraints()), 'Column order matters for a unique key');
    }

    private function table(array $indexes = [], array $constraints = []): Table
    {
        return new Table('t', 'table', 't', 'default', 'innodb', '', '', '', null, [], $indexes, $constraints);
    }

    private function comparator(string $engine): Comparator
    {
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturn(['engine' => $engine]);
        return new Comparator(new EngineResolver($config), new ColumnSignature(new TypeMapper()));
    }
}
