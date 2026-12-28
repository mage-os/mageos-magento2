# MySQL and Postgres differences in Magento

Problems we hit while running Magento on Postgres, and where each one is solved. Class names are relative to
`Morozov\PgCompat` unless they start with `Magento`.

## SQL syntax

| Magento sends | Postgres | Solution |
|---|---|---|
| `FIND_IN_SET(…)` as a whole condition | Needs true or false, not a number | `> 0` is added: `DB\Dialect\MysqlSyntax` |
| `" "` in double quotes is a text | It is the name of a column | A blank one becomes `' '`: `DB\Dialect\MysqlSyntax` |
| A number put into a quoted text: `REPLACE(value, ',?,', ',')` | The number got its own quotes, so options of a multiselect attribute could not be deleted | The number is inserted without quotes: `DB\Dialect\SqlExpressions` |
| Names in backticks | Syntax error | Changed to double quotes: `DB\Dialect\MysqlSyntax` |
| `col != ""`, `date < "2025-01-01"` | Double quotes mean a column name | Empty text and dates get single quotes: `MysqlSyntax`. Other values are found when Postgres reports a missing column: `RejectedSyntax` |
| `ON DUPLICATE KEY UPDATE`, `INSERT IGNORE` | Do not exist | `ON CONFLICT`, using the table's unique index: `UpsertBuilder`, `MysqlSyntax` |
| `ON DUPLICATE KEY UPDATE` and `INSERT IGNORE` react to every unique key | `ON CONFLICT` with an update names one key | `INSERT IGNORE` names no key. An update is repeated with the key that Postgres reports: `OtherUniqueKey` |
| `ON DUPLICATE KEY UPDATE count = count + 1` | `count` is ambiguous: stored or new value | The table name is added, `VALUES(col)` becomes `EXCLUDED.col`: `UpsertBuilder::updateExpression()` |
| Two processes that update the same rows in a different order block each other; InnoDB sees it at once and cancels one | Postgres sees it after one second (`deadlock_timeout`), so imports in parallel almost stop | The rows of `insertOnDuplicate()` go in the order of their key: `UpsertBuilder::inKeyOrder()`. Rows that get new ids and have a text in the key, such as URL rewrites, stay in the order that core gave |
| `ON DUPLICATE KEY UPDATE` in SQL written by hand | The list of columns to update was not read, so all of them were overwritten; with a table name in backticks the clause was lost | The list is translated: `QueryRewriter` |
| `CREATE TEMPORARY TABLE ... IGNORE (SELECT ...)` with a key keeps one row for each key and has indexes | Repeated rows stayed and there were no indexes | `DISTINCT ON` the key, then the indexes: `Postgres::createTemporaryTableFromSelect()` |
| `INTERVAL 5 DAY`, `REGEXP`, `MATCH ... AGAINST` | Different syntax | Translated: `MysqlSyntax` |
| `DELETE ... LIMIT`, also with `ORDER BY` | Does not exist | Rows are picked by `ctid`: `MysqlSyntax` |
| `UPDATE ... JOIN`, `DELETE ... JOIN` | Different syntax | Built from the select: `SelectWriteSql`. An `UPDATE ... JOIN` written by hand is translated: `MysqlSyntax`. `LEFT JOIN` and `DELETE` written by hand are not |
| The index check of the query log (`dev:query-log:enable --include-index-check=true`) reads the columns of `EXPLAIN` | Other columns; a query with named values stopped with an error | Reads the plan of Postgres: `QueryPlanAnalyzer` |
| `OPTIMIZE TABLE`, `ANALYZE TABLE` | Syntax error | `ANALYZE`; Postgres frees the space by itself: `QueryRewriter` |
| `SHOW TABLES`, `SHOW TRIGGERS`, `information_schema.TRIGGERS` | Do not exist or look different | Read from the Postgres catalog: `QueryRewriter` |
| `EXPLAIN` answers with a `rows` column; the product grid reads it to limit counting | Answers with text | The function `pgcompat_explain()` returns that column: `QueryRewriter` |
| `GROUP_CONCAT`, `FIELD()` | Do not exist | New methods of `Magento\Framework\DB\Adapter\SqlDialectInterface` |

## Same query, different rules

| Behavior in MySQL | Postgres | Solution |
|---|---|---|
| `GROUP BY` allows other columns in the result | Error | `any_value()` is added when the select is turned into SQL: `SelectAdjuster`. Some core queries were changed to use `MIN`/`MAX` |
| `HAVING` can use an alias (`orders_count > 0`) | Error | The alias is replaced with its expression: `SelectAdjuster` |
| `HAVING` can use a column that is not grouped | Error | `any_value()` is added: `SelectAdjuster` |
| Two selected columns with one name can be used in `ORDER BY` | Error, the name is ambiguous. The report of ordered products did not open | Sorted by the last one: `SelectAdjuster` |
| `GROUP BY website_id` takes the selected column when several tables have it | Error, the name is ambiguous | The table of the selected column is added: `SelectAdjuster` |
| `SELECT COUNT(*), name` without `GROUP BY` returns one row | Error | `any_value()` is added and the order is dropped: `SelectAdjuster` |
| Zend recognises `IF(...)` given as text in `ORDER BY` or `GROUP BY` as an expression | `CASE WHEN ...` is taken for the name of a column | Accepted when it repeats a selected column or was made by `getCheckSql()`. Other text stays quoted, because it may come from a request: `SelectAdjuster` |
| Groups usually come in order | Any order | A grouped select without `ORDER BY` is sorted by its groups: `SelectAdjuster` |
| `HAVING` without `GROUP BY` filters rows | Error | Moved to `WHERE`: `SelectAdjuster` |
| `ORDER BY` can use an alias inside an expression | Error | The alias is replaced with its expression: `SelectAdjuster` |
| `SELECT DISTINCT` can be ordered by something that is not selected | Error | It is added to the result as an extra column: `SelectAdjuster` |
| Empty values (`NULL`) come first when sorting up | They come last | `NULLS FIRST` or `NULLS LAST` is added for columns that can be null: `SelectAdjuster` |
| Spaces at the end of a text are ignored in comparisons | They matter | Removed when a product is looked up by SKU: `Compat\Catalog\IgnoreTrailingSpacesInSku` |
| Text comparison ignores case | Case matters | `LIKE` becomes `ILIKE`. Email, SKU, coupon code, region, URL and similar columns use `citext`: `CaseInsensitiveColumns` |
| `LIKE` works on dates and numbers | Error | The value is compared as text: `MysqlSyntax` |
| `''`, `' '`, `'12 USD'`, `true`, `false` go into number columns | Error | Converted by column type: `BindCoercer`, `EmptyIdCondition` |
| A number is a condition (`CASE WHEN qty THEN`) and a condition is a number (`MIN(a > b)`) | Error | `getCheckSql()` adds `!= 0` to a bare column name. The bundle stock query returns 1 or 0 |
| `1 / 2` is `0.5`; `1 / 0` is `NULL` | `0`; error | Fixed in the catalog rule indexer, the only place we found it |
| `LEAST()` and `GREATEST()` of values with a `NULL` are `NULL` | They leave the `NULL` out. A grouped product without children could look salable | `SqlExpressions::least()`, `greatest()` |
| One insert may contain the same key twice; the last row wins | Error | The insert is repeated with only the last row for each key: `RepeatedRows` |
| Text compared with a number is read as a number: `id = ''` means `id = 0` | Error | The select is repeated with the number: `NumberComparison`. `UPDATE` and `DELETE` still fail, so that a wrong id cannot change rows |
| An empty id in a condition is 0, also in `!=` and `IN` | Error, or `NULL`, which matches nothing | Written as 0: `SqlExpressions`, `EmptyIdCondition` |
| An insert of several rows, `INSERT ... SELECT` and `UPDATE` store 0 or empty text instead of `NULL` in a required column, and the largest allowed number instead of one that does not fit. Magento turns the strict mode off | Error | The statement is repeated with such values: `NonStrictInsert` |
| A text put into a number column gives the number it starts with, or 0 | Error | The insert is repeated with such numbers: `NonStrictInsert` |
| `'0000-00-00 00:00:00'` is a date | Error | `1970-01-01 00:00:00`: `MysqlSyntax` |
| A date chosen by `CASE` can be written to a date column | Error, the result is text | Converted to a date: `BindCoercer` |
| A number column can be compared with a text column | Error | The query is repeated with both compared as text: `RejectedSyntax` |
| A column can be a condition: `WHERE (qty)` | Error | The query is repeated with `<> 0`: `RejectedSyntax` |
| A text that is too long is cut | Error | Cut to the length of the column: `BindCoercer` |
| A table alias with capital letters works without quotes | Read in lower case and not found | The select is repeated with quotes around the alias: `MixedCaseAliases` |
| Rows without `ORDER BY` usually come in primary key order | An updated row moves to another place | The primary key of the first table is added to the order, also to decide between equal rows: `PostgresSelect`. SQL written by hand is not |

## Tables and columns

| MySQL | Postgres | Solution |
|---|---|---|
| `ON UPDATE CURRENT_TIMESTAMP` | Does not exist | Triggers for each such column. As in MySQL, a date that the statement sets itself is kept: `OnUpdateTimestamp` |
| `CURRENT_TIMESTAMP` is the time of the statement, without the fraction of a second | The time when the transaction started, rounded to the nearest second | `statement_timestamp()` cut to seconds: `TypeMapper::NOW` |
| `DROP TEMPORARY TABLE` never touches a permanent table | `DROP TABLE` does, when there is no temporary one | The name is looked up only in `pg_temp`: `Postgres::dropTemporaryTable()` |
| A `NULL` id in an insert gets the next number | Error | Replaced with `DEFAULT`: `Postgres::insertOnDuplicate()` |
| Dropping a column only removes it from an index over several columns | The whole index is dropped | The index is created again without the column: `Postgres::dropColumn()` |
| `AUTO_INCREMENT` follows ids that were inserted by hand | The sequence does not move | Moved forward after the insert: `IdentitySynchronizer` |
| `lastInsertId()` after an insert of several rows returns the first id | The last one. Queue messages were left out of their queue | All rows go in one statement with `RETURNING`, and the first id is remembered: `Postgres::insertMultiple()` |
| An insert of several rows gets consecutive ids | Other inserts may take ids in between | Queue messages are saved one by one: `Compat\MysqlMq\SaveMessagesOneByOne` |
| `AUTO_INCREMENT` also follows ids copied with `INSERT INTO t SELECT *` | The sequence does not move; updating catalog price rules failed | Moved forward: `IdentitySynchronizer` |
| Binary columns are read and written as strings | Read as streams, written in hexadecimal form | Converted: `DB\Statement\Postgres`, `BindCoercer` |
| `FULLTEXT` index; the search field of the admin grids takes its columns from it | Does not exist. Without it the customer, invoice, shipment and credit memo grids ignored the searched text | One `pg_trgm` index: `TextSearchIndex`. See below |
| Index names are unique within a table, up to 64 characters | Unique within the schema, up to 63 | Table name is added and long names are shortened: `NameResolver`. `getIndexList()` returns the name that Magento gave |
| `TINYINT`, `MEDIUMTEXT`, `UNSIGNED` and similar types | Do not exist | Closest type: `TypeMapper`. Compared by Postgres type so that `setup:upgrade` sees no changes: `ColumnSignature` |
| Dates have whole seconds | Fractions are kept, and Magento cannot read such a date; API tokens stopped working | Date columns are created as `timestamp(0)`: `TypeMapper` |
| `setup:uninstall` drops and recreates the database | A session cannot drop its own database | The `public` schema is recreated instead: `QueryRewriter` |
| `GET_LOCK()` and related functions | Do not exist | Created in the database on top of advisory locks: `CompatBootstrap`. As in MySQL, a lock disappears with its connection |

## Speed

| MySQL | Postgres | Solution |
|---|---|---|
| A list of thousands of ids, `product_id IN (1, 2, ...)`, inside a join is cheap | The list is prepared again for every row: 4.1 s of a 4.2 s query in the category index | From 1000 ids declared as integers the bounds are used for the index and the list, as one array, for a check: `LongIdList`. The same query takes 0.2 s. From 10,000 ids also when there are large gaps between them: 0.8 s instead of 133 s for 100,000 ids |
| A list sorted by a column that can be empty, as the order grid by date | Empty values come last and an index keeps them last, so the order of MySQL cannot be read from an index: all rows are sorted, 45 to 400 ms for 300 000 orders | Indexes keep empty values first in columns that can be empty and are not whole numbers: `IndexOrder`, at the end of `setup:upgrade` and when the adapter makes a table (the customer grid is dropped and made anew by its indexer). A unique key with such a column becomes a unique index of the same name, because the index of a constraint is always in the order of Postgres. 0.1 to 0.8 ms, MySQL 0.6 to 3 ms |
| A list sorted by a column with many equal values (status, store, customer group) | An index of InnoDB ends with the primary key, so equal rows come by the key without sorting, downwards when the index is read backwards. An index of Postgres does not: all rows of the first value are sorted, 15 to 50 ms for 200 000 to 300 000 rows against 1 ms | In list tables (`_grid`, `_grid_flat`, see `ListTables` in `etc/di.xml`) every index that is not unique ends with the primary key, and equal rows of a list sorted downwards by one column come by the key downwards: `IndexOrder`, `KeyEnding`, `SelectAdjuster`. 0.6 to 1 ms and the same pages as MySQL. The indexes of the order grid are 123 MB instead of 66 MB for 300 000 orders (MySQL 106 MB). Other tables are not changed |
| Old versions of updated rows are removed all the time | They stay until autovacuum cleans the table, by default at 20% of its rows: after an import, loading 100 products took 35 ms instead of 18 ms | Every table is cleaned at 2%: `AutovacuumThreshold`, at the end of `setup:upgrade` and when the adapter makes a table. A table with its own autovacuum setting keeps it |
| Thousands of small queries, as in the product import | Every query is planned again, about 0.08 ms more for each | The plan of a `SELECT` is kept in the connection and used for other values and ids, as it is: `PlanCache`. The import of 3000 products took 13.7 s, before 14.9 s, on MySQL 8.4 13.5 s (average of two runs) |

## What the module creates in the database

On the first connection the module creates these functions in the `public` schema:
`IF`, `IFNULL`, `FIND_IN_SET`, `UTC_TIMESTAMP`, `TIMEDIFF`, `TIME_TO_SEC`, `UNIX_TIMESTAMP`, `GET_LOCK`, `RELEASE_LOCK`, `IS_USED_LOCK`,
`PGCOMPAT_EXPLAIN`, and `ROUND` for floating-point numbers.
It also installs the `citext` and `pg_trgm` extensions. The database user must be allowed to do both.

A database function is the simplest fix when only the function is missing: core and extensions keep their SQL.
It cannot help with syntax or with `GROUP BY` and `HAVING`, because Postgres rejects those queries before any function
runs. We use plain SQL functions, not a compiled Postgres extension, because managed hosting such as Amazon RDS
does not allow installing your own.

Next candidates: `DATE_FORMAT`, `DATEDIFF`, `FIELD`, `SUBSTRING_INDEX`, and a simple `GROUP_CONCAT`.

## Search in the admin

The search field and the column filters of the admin grids find any part of an email, name, phone or document number,
for example `gmail.com`. MySQL reads the whole table for that, because `LIKE '%...%'` cannot use its indexes.

- Every `FULLTEXT` index that Magento declares becomes one GIN index over the same columns.
- Short columns use `pg_trgm` (three-letter parts). Addresses are searched by the beginning of a word: the same index on
  them would be more than three times larger and slower to update.
- All searched columns are in the index. If one of them had none, Postgres would read the whole table.
- Measured on 200,000 orders: 102 ms with an index only on the email, 5 ms with this index. A new order takes about
  0.3 ms longer to save.
- A search for one or two letters, or for a word that most rows have, still reads the table.
- A load of many rows is slower: 100,000 rows of the order grid take 14 s, 7 s on MySQL and 5 s without the index. For a
  large load of your own, drop the index and create it again afterwards: 5 s and 3 s. The migration command does so.

## Catalog search

Magento uses OpenSearch, as on MySQL.

## Moving a MySQL store

`bin/magento postgento:migrate` copies an existing store. What differs between the databases and how it is solved:

| Difference | Solution |
| --- | --- |
| Zero dates (`0000-00-00`) do not exist in Postgres | `NULL`, or 1970-01-01 when the column is required |
| A text in Postgres cannot hold a zero byte | The byte is left out |
| MySQL can hold rows whose parent row is gone | The rows are copied, the foreign key checks only new rows, and it is reported |
| MySQL rounds a `float` to six digits when it is read as text | The number is read with full precision |
| `enum`, `set`, `json`, `time`, `year`, `bit`, `double` in third-party tables | Text or numeric columns |
| Spatial types | Not moved; the table is reported |
| The next id comes from `AUTO_INCREMENT` | The sequence of the identity column continues from the same number |
| Order numbers come from `sequence_*` tables | These tables are copied and continue the same way |

## Known gaps

- Text columns that are not in `CaseInsensitiveColumns` are case-sensitive in `=` comparisons.
- Sorting by the primary key may slow down a query with `LIMIT` and a filter that has its own index. Such a query
  should set its order itself.
- `NOW()` in SQL written by hand is still the start of the transaction and is rounded.
- Databases installed by an earlier version of the module keep fractions of a second and the old default time.
- `lastInsertId()` after `insertOnDuplicate()` with several rows returns the last id, not the first.
- One insert whose rows repeat different unique keys of a table still fails.
- `UNSIGNED` is not enforced: MySQL stores 0 instead of a negative number, Postgres stores the negative number.
- A number column compared with a text column is compared as text: `1` is not equal to `'1,12'`, on MySQL it is.
- Integer division and division by zero in extensions follow Postgres rules.
- An expression that mixes an aggregate and an ungrouped column, such as `price * SUM(qty)`, is not changed.
- `Magento\Cron\Model\ResourceModel\Schedule::trySetJobUniqueStatusAtomic()` locks rows of a `LEFT JOIN`, which Postgres
  rejects. Core does not call this method.
- `MATCH ... AGAINST` with a mode, such as `IN BOOLEAN MODE`, reads every row. Core uses it for search synonyms.
- Other text columns still tell `'a'` from `'a '`.
- Magento's own database backup (`setup:backup --db`, off by default) writes a dump in the language of MySQL and does not
  work on Postgres. Use `pg_dump`.
- Postgres 16 or newer is required because of `any_value()`.
