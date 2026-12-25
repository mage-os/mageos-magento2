<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Setup;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\Statement;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementAggregator;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementFactory;
use Magento\Framework\Setup\Declaration\Schema\Dto\Column;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraint;
use Magento\Framework\Setup\Declaration\Schema\DryRunLogger;
use Morozov\PgCompat\DB\Ddl\MysqlToPostgres;
use Morozov\PgCompat\DB\Dialect\NameResolver;
use Morozov\PgCompat\DB\Dialect\TypeMapper;
use Morozov\PgCompat\DB\Setup\DbSchemaWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DbSchemaWriterTest extends TestCase
{
    private const UPDATED_AT = '`updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP';

    /**
     * @var string[]
     */
    private array $queries = [];

    #[DataProvider('columnChanges')]
    public function testModifyColumnChangesTheWholeDefinition(string $definition, string $expected): void
    {
        $this->execute($this->writer()->modifyColumn('c', 'default', 't', $definition));

        $this->assertSame('ALTER TABLE "t" ' . $expected, end($this->queries));
    }

    public static function columnChanges(): array
    {
        return [
            'nullable' => [
                '`c` varchar(64) NULL',
                'ALTER COLUMN "c" TYPE varchar(64), ALTER COLUMN "c" DROP NOT NULL, ALTER COLUMN "c" DROP DEFAULT',
            ],
            'default' => [
                "`c` varchar(64) NOT NULL DEFAULT 'a b'",
                'ALTER COLUMN "c" TYPE varchar(64), ALTER COLUMN "c" SET NOT NULL,'
                    . ' ALTER COLUMN "c" SET DEFAULT \'a b\'',
            ],
            'type of two words' => [
                '`c` double NOT NULL DEFAULT 0',
                'ALTER COLUMN "c" TYPE double precision, ALTER COLUMN "c" SET NOT NULL,'
                    . ' ALTER COLUMN "c" SET DEFAULT 0',
            ],
        ];
    }

    public function testOnUpdateBecomesATrigger(): void
    {
        $writer = $this->writer();
        foreach ([
            $writer->createTable('t', 'default', [self::UPDATED_AT], []),
            $writer->addElement('updated_at', 'default', 't', self::UPDATED_AT, Column::TYPE),
            $writer->modifyColumn('updated_at', 'default', 't', self::UPDATED_AT),
        ] as $statement) {
            $this->queries = [];
            $this->execute($statement);
            $this->assertStringContainsString(
                'CREATE TRIGGER "pgcompat_on_update_updated_at" BEFORE UPDATE ON "t"',
                end($this->queries)
            );
        }
    }

    public function testTriggerIsRemovedBeforeItsColumnChanges(): void
    {
        $writer = $this->writer();
        foreach ([
            $writer->dropElement('default', 'updated_at', 't', Column::TYPE),
            $writer->modifyColumn('updated_at', 'default', 't', '`updated_at` timestamp NULL DEFAULT NULL'),
        ] as $statement) {
            $this->queries = [];
            $this->execute($statement);
            $this->assertCount(3, $this->queries);
            $this->assertSame('DROP TRIGGER IF EXISTS "pgcompat_on_update_updated_at" ON "t"', $this->queries[1]);
        }
    }

    public function testAUniqueKeyIsDroppedWhetherItIsAConstraintOrAnIndex(): void
    {
        $this->execute($this->writer()->dropElement('default', 't_CODE', 't', Constraint::UNIQUE_TYPE));

        $this->assertSame(
            ['ALTER TABLE "t" DROP CONSTRAINT IF EXISTS "t_CODE"', 'DROP INDEX IF EXISTS "t_CODE"'],
            $this->queries
        );
    }

    private function execute(Statement $statement): void
    {
        $aggregator = $this->createStub(StatementAggregator::class);
        $aggregator->method('getStatementsBank')->willReturn([[$statement]]);
        $this->writer()->compile($aggregator, false);
    }

    private function writer(): DbSchemaWriter
    {
        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('quoteIdentifier')->willReturnCallback(static fn (string $name) => '"' . $name . '"');
        $adapter->method('query')->willReturnCallback(function (string $sql) {
            $this->queries[] = $sql;
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($adapter);
        $factory = $this->createStub(StatementFactory::class);
        $factory->method('create')->willReturnCallback(static fn (...$arguments) => new Statement(...$arguments));
        return new DbSchemaWriter(
            $resource,
            $factory,
            $this->createStub(DryRunLogger::class),
            new MysqlToPostgres(new TypeMapper(), new NameResolver())
        );
    }
}
