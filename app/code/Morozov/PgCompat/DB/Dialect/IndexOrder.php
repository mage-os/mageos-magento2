<?php

declare(strict_types=1);

// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Lets Postgres read rows from an index in the order MySQL sorts them.
 *
 * MySQL puts empty values first, and {@see SelectAdjuster} asks Postgres for the same: ASC NULLS FIRST, DESC NULLS
 * LAST. An index of Postgres keeps them last, so it could not give that order: a page of the order grid sorted by date
 * sorted all 300 000 orders, 45 to 400 ms, where MySQL and an index that keeps them first need less than 1 ms.
 *
 * Only columns that can be empty and are not whole numbers are changed. By whole numbers rows are grouped and joined
 * (customer_id, store_id), which Postgres does from an index only in its own order; lists are sorted by dates, names
 * and amounts.
 *
 * In a list table ({@see ListTables}) every column that can be empty is changed, and an index that is not unique
 * ends with the primary key. The module adds that key to every order, so that equal rows come in a fixed order. An
 * index of InnoDB ends with the key and gives that order for free; without it Postgres sorted all rows of the first
 * value: the order grid sorted by status took 15 ms and the customer grid sorted by group 49 ms, MySQL 1 ms. The
 * added columns are named in the comment of the index, see {@see KeyEnding}.
 *
 * A unique key is a constraint in Postgres, and the index of a constraint is always in the order of Postgres. Such a
 * key is replaced by a unique index of the same name, which forbids the same rows: the order grid sorted by the
 * number of the order sorted all 300 000 orders, 0.4 s, where MySQL needs less than 1 ms. A key that a foreign key
 * of another table points to stays as it is.
 */
class IndexOrder
{
    private const NEW_NAME = '"pgcompat_index_order"';

    /**
     * Indexes whose order can be chosen, each with its columns: name, may be empty, is a whole number, keeps empty
     * values first. Keys of the table, indexes of expressions and indexes with their own order, operators or
     * collation are left out. %s is the number of columns at the end that the module added.
     */
    private const INDEXES = <<<'SQL'
        SELECT quote_ident(c.relname) AS name, i.indrelid::regclass::text AS table_name, i.indisunique AS is_unique,
               quote_ident(x.conname) AS constraint_name, t.relname AS bare_table_name, %s AS added,
               (
                   SELECT json_agg(quote_ident(ka.attname) ORDER BY kk.place)
                   FROM pg_index p
                   CROSS JOIN LATERAL unnest(p.indkey::int2[]) WITH ORDINALITY AS kk (attnum, place)
                   JOIN pg_attribute ka ON ka.attrelid = p.indrelid AND ka.attnum = kk.attnum
                   WHERE p.indrelid = i.indrelid AND p.indisprimary
               ) AS key,
               json_agg(
                   json_build_array(
                       quote_ident(a.attname),
                       NOT a.attnotnull,
                       a.atttypid IN ('int2'::regtype, 'int4'::regtype, 'int8'::regtype),
                       k.flags & 2 <> 0
                   )
                   ORDER BY k.place
               ) AS columns,
               pg_get_expr(i.indpred, i.indrelid) AS condition
        FROM pg_index i
        JOIN pg_class c ON c.oid = i.indexrelid AND c.relkind = 'i' AND c.relnamespace = 'public'::regnamespace
        JOIN pg_class t ON t.oid = i.indrelid AND t.relname = COALESCE(?, t.relname)
        JOIN pg_am m ON m.oid = c.relam AND m.amname = 'btree'
        LEFT JOIN pg_constraint x ON x.conindid = i.indexrelid AND x.contype = 'u'
        CROSS JOIN LATERAL unnest(i.indkey::int2[], i.indoption::int2[], i.indclass::oid[], i.indcollation::oid[])
            WITH ORDINALITY AS k (attnum, flags, operators, collation_id, place)
        JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum
        JOIN pg_opclass o ON o.oid = k.operators
        WHERE i.indisvalid AND i.indexprs IS NULL AND i.indnkeyatts = i.indnatts AND NOT i.indnullsnotdistinct
            AND NOT EXISTS (
                SELECT 1 FROM pg_constraint other
                WHERE other.conindid = i.indexrelid AND (other.contype <> 'u' OR other.condeferrable)
            )
        GROUP BY c.relname, i.indexrelid, i.indrelid, i.indisunique, i.indpred, x.conname, t.relname
        HAVING bool_and(o.opcdefault AND k.collation_id = a.attcollation AND k.flags & 1 = 0)
        ORDER BY c.relname
        SQL;

    /**
     * @param ListTables $listTables
     */
    public function __construct(private readonly ListTables $listTables)
    {
    }

    /**
     * Builds every index that differs anew. The table cannot be written to while one of its indexes is built.
     *
     * @param \PDO $connection
     * @param string|null $table One table, or null for all tables
     * @return int Number of indexes that were built anew
     */
    public function align(\PDO $connection, ?string $table = null): int
    {
        $statement = $connection->prepare(sprintf(self::INDEXES, KeyEnding::countSql('i.indexrelid')));
        $statement->execute([$table]);
        $built = 0;
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $index) {
            $isUnique = in_array($index['is_unique'], [true, 't', '1', 1], true);
            $wanted = $this->wantedColumns($index, $isUnique);
            if ($wanted === null) {
                continue;
            }
            [$columns, $added] = $wanted;
            // One statement for Postgres, so the old index stays if the new one cannot be built.
            $connection->exec(sprintf(
                'CREATE %sINDEX %s ON %s USING btree (%s)%s; %s; ALTER INDEX %s RENAME TO %s%s',
                $isUnique ? 'UNIQUE ' : '',
                self::NEW_NAME,
                $index['table_name'],
                implode(', ', $columns),
                $index['condition'] === null ? '' : ' WHERE ' . $index['condition'],
                $index['constraint_name'] === null
                    ? 'DROP INDEX ' . $index['name']
                    : 'ALTER TABLE ' . $index['table_name'] . ' DROP CONSTRAINT ' . $index['constraint_name'],
                self::NEW_NAME,
                $index['name'],
                $added ? sprintf("; COMMENT ON INDEX %s IS '%s'", $index['name'], KeyEnding::comment($added)) : ''
            ));
            $built++;
        }
        return $built;
    }

    /**
     * Get the columns an index should have, or null to keep it
     *
     * @param array $index
     * @param bool $isUnique
     * @return array|null The columns as the index needs them and how many of them are added from the primary key,
     *     or null when the index has them so already
     */
    private function wantedColumns(array $index, bool $isUnique): ?array
    {
        $columns = json_decode((string) $index['columns'], true);
        $own = array_slice($columns, 0, count($columns) - (int) $index['added']);
        $isList = $this->listTables->contains((string) $index['bare_table_name']);
        $wanted = [];
        foreach ($own as [$name, $canBeEmpty, $isWholeNumber]) {
            $wanted[] = $name . ($canBeEmpty && ($isList || !$isWholeNumber) ? ' NULLS FIRST' : '');
        }
        $key = $isList && !$isUnique ? json_decode((string) ($index['key'] ?? '[]'), true) : [];
        $ending = array_values(array_diff($key ?: [], array_column($own, 0)));
        $current = array_map(static fn (array $column) => $column[0] . ($column[3] ? ' NULLS FIRST' : ''), $columns);
        $wanted = array_merge($wanted, $ending);
        return $wanted === $current ? null : [$wanted, count($ending)];
    }
}
