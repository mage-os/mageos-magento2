<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\DB\Setup;

use Magento\Framework\Setup\Declaration\Schema\Dto\Constraint;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraints\Internal;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraints\Reference;
use Magento\Framework\Setup\Declaration\Schema\Dto\Index;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Morozov\PgCompat\DB\Dialect\NameResolver;

/**
 * Gives existing indexes and constraints the names they have in db_schema.xml.
 *
 * Postgres index names are unique per schema and at most 63 bytes, so the module stores them with the table name and
 * a hash, and an indexer table swap changes them again. An element is recognised by its stored name first, then by
 * its type and columns. Elements that match nothing keep their database name, so they can still be dropped.
 */
class DeclaredNames
{
    private const FULLTEXT = 'fulltext';

    /**
     * @param NameResolver $names
     */
    public function __construct(private readonly NameResolver $names)
    {
    }

    /**
     * Get the existing table with the declared names
     *
     * @param Table $declared
     * @param Table $existing
     * @return Table
     */
    public function apply(Table $declared, Table $existing): Table
    {
        return new Table(
            $existing->getName(),
            $existing->getType(),
            $existing->getNameWithoutPrefix(),
            $existing->getResource(),
            $existing->getEngine(),
            $existing->getCharset(),
            $existing->getCollation(),
            (string) $existing->getOnCreate(),
            $existing->getComment(),
            $existing->getColumns(),
            $this->match($existing->getName(), $declared->getIndexes(), $existing->getIndexes()),
            $this->match($existing->getName(), $declared->getConstraints(), $existing->getConstraints())
        );
    }

    /**
     * Match the existing elements with the declared ones
     *
     * @param string $table
     * @param Index[]|Constraint[] $declared
     * @param Index[]|Constraint[] $existing
     * @return Index[]|Constraint[]
     */
    private function match(string $table, array $declared, array $existing): array
    {
        $result = [];
        $left = $existing;
        $pending = [];
        foreach ($declared as $element) {
            $key = $this->find($left, fn ($item, $name) => $this->signature($item) === $this->signature($element)
                && in_array($name, [$element->getName(), $this->names->relationName($element->getName(), $table)], true));
            if ($key === null) {
                $pending[] = $element;
                continue;
            }
            $result[$element->getName()] = $this->rename($left[$key], $element);
            unset($left[$key]);
        }
        foreach ($pending as $element) {
            $key = $this->find($left, fn ($item) => $this->signature($item) === $this->signature($element));
            if ($key !== null) {
                $result[$element->getName()] = $this->rename($left[$key], $element);
                unset($left[$key]);
            }
        }
        return $result + $left;
    }

    /**
     * Find an element
     *
     * @param array $elements
     * @param callable $matches
     * @return int|string|null
     */
    private function find(array $elements, callable $matches): int|string|null
    {
        foreach ($elements as $key => $element) {
            if ($matches($element, $element->getName())) {
                return $key;
            }
        }
        return null;
    }

    /**
     * Get what an index or a key consists of
     *
     * @param Index|Constraint $element
     * @return array
     */
    private function signature(Index|Constraint $element): array
    {
        if ($element instanceof Reference) {
            return [
                'foreign',
                $element->getColumn()->getName(),
                $element->getReferenceTable()->getName(),
                $element->getReferenceColumn()->getName(),
                strtoupper($element->getOnDelete()),
            ];
        }
        $isFulltext = $element instanceof Index && $element->getIndexType() === self::FULLTEXT;
        return [$element->getType(), $isFulltext, ...array_values($element->getColumnNames())];
    }

    /**
     * Get the element with its declared name
     *
     * @param Index|Constraint $element
     * @param Index|Constraint $declared
     * @return Index|Constraint
     */
    private function rename(Index|Constraint $element, Index|Constraint $declared): Index|Constraint
    {
        $name = $declared->getName();
        $short = $declared->getNameWithoutPrefix();
        return match (true) {
            $element instanceof Index => new Index(
                $name,
                $element->getType(),
                $element->getTable(),
                $element->getColumns(),
                $element->getIndexType(),
                $short
            ),
            $element instanceof Reference => new Reference(
                $name,
                $element->getType(),
                $element->getTable(),
                $short,
                $element->getColumn(),
                $element->getReferenceTable(),
                $element->getReferenceColumn(),
                $declared->getOnDelete()
            ),
            $element instanceof Internal => new Internal(
                $name,
                $element->getType(),
                $element->getTable(),
                $short,
                $element->getColumns()
            ),
            default => $element,
        };
    }
}
