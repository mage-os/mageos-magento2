# Postgento (`Morozov_PgCompat`)

This is a fork of Kirill Morozov’s Magento PostgreSQL compatibility module (`Morozov_PgCompat`). It is a PostgreSQL adapter for Magento Open Source / [Mage-OS](https://github.com/mage-os/mageos-magento2). Magento still runs on MySQL by default; this module adds a native Postgres engine selected from `env.php` (`db/connection/default/engine`).

## Why Postgres instead of Magento’s MySQL

Magento treats the database as a dumb InnoDB store plus a separate OpenSearch cluster. Postgres is a platform Magento can actually grow into:

- **GIS** — [PostGIS](https://postgis.net/) for store locators, delivery zones, and geo inventory. MySQL’s spatial types are a thin afterthought.
- **Procedures in real languages** — PL/pgSQL, PL/Python, PL/v8, SQL/PSM. Magento’s MySQL stored-routine story is `DELIMITER //` and pain.
- **Extensions** — `citext`, `pg_trgm`, `pgvector`, `uuid-ossp`, foreign data wrappers, logical replication. Install an extension; don’t wait for a Magento module to reinvent it in PHP.
- **Admin that isn’t MySQL Workbench / phpMyAdmin** — [pgAdmin](https://www.pgadmin.org/), `psql`, and a query planner you can read. Magento’s MySQL tooling is the 2009 LAMP leftover.

MySQL stays supported so existing shops don’t break. Postgres is the reason this module exists.

## How it works with core

This branch already contains the portable SQL the module needs, so there are no patch files to apply:

- Core call sites use `AdapterInterface` methods and `SqlDialectInterface` instead of MySQL-only SQL. `Pdo\Mysql` and
  `DB\Adapter\Pdo\Postgres` both implement the dialect interface.
- `registration.php` registers the Postgres connection with `ConnectionAdapterRegistrar`, so `setup:install` can use it
  before module configuration is loaded.
- MySQL-only session settings (`max_heap_table_size`, `max_allowed_packet`, `UNIQUE_CHECKS`) are skipped on Postgres by
  plugins under `Compat/` and by the adapter.

- `ON UPDATE CURRENT_TIMESTAMP` does not exist in Postgres, so each such column gets a trigger. One difference from
  MySQL: writing the column's current value back together with another change still updates the date.

[COMPATIBILITY.md](COMPATIBILITY.md) lists every MySQL and Postgres difference we found and how it is solved.

On a MySQL store the module does nothing: connection, locks and queries stay Magento's own.

## Install

The module is already in this branch, in `app/code/Morozov/PgCompat`. You need PHP with `pdo_pgsql`, Postgres 16 or newer
and OpenSearch for the catalog search.

```bash
git clone -b pgcompat-postgres https://github.com/Genaker/mageos-magento2
cd mageos-magento2
composer install
```

Postgres install (empty database; `model` stays `mysql4`):

```bash
bin/magento setup:install \
  --db-engine=postgresql \
  --db-host=127.0.0.1 \
  --db-name=magento \
  --db-user=magento \
  --db-password=magento \
  --backend-frontname=admin \
  --search-engine=opensearch \
  ...
```

MySQL: `--db-engine=mysql`. Then `bin/magento indexer:reindex` and `bin/magento cache:flush`.

On Postgres also collect statistics once, after the installation and after a large import (`postgento:migrate` does it
itself). It takes seconds:

```bash
bin/magento postgento:maintenance analyze
```

## Maintenance

Postgres collects statistics by itself only after 50 changes in a table. Small tables such as `store` never get that
many, and then it expects 119 stores instead of one and chooses slow plans. So the cron job
`postgento_maintain_database` runs `VACUUM (ANALYZE, SKIP_LOCKED)` every night at 3:30. The store stays available.
It took 6 seconds for a database of 590 MB.

Between the nights Postgres cleans a table by itself, by default when a fifth of its rows are old versions left by
updates. Magento updates the same rows again and again, so the attribute tables stayed at 15 to 20% of old versions
after an import: loading 100 products took 35 ms instead of 18 ms, an export of 5000 products 730 ms instead of
610 ms (MySQL 8.4: 21 ms and 690 ms). So at the end of `setup:install` and `setup:upgrade` every table gets
`autovacuum_vacuum_scale_factor = 0.02` (`Setup/Recurring.php`, `AutovacuumThreshold`): it is cleaned at 2%. After an
import over 6000 products the five product tables were clean 20 seconds later. It is a setting of the table, so it
works on a managed service too, and reading and writing go on while it is set. A table that already has an
autovacuum setting of its own keeps it.

A table that Magento makes while the store runs gets the setting when it is made (`TableTuning`, called by the
adapter). The indexers of the customer grid and of catalog rules drop their tables and make them anew; before, these
tables were left without the setting until the next `setup:upgrade`.

The rest is run by hand when it is needed, for example after months of heavy imports:

| `bin/magento postgento:maintenance` | What it does | The store |
|---|---|---|
| without a task, or `all` | Writes every table and index anew | **Closed**: the command turns maintenance mode on, and off at the end |
| `reindex` | Builds the indexes anew; they became 20% smaller in the test | Open |
| `vacuum` | The same as the nightly job | Open |
| `analyze` | Only the statistics | Open |

`all` asks before it closes the store; `--yes` skips the question. It needs free disk space for a copy of the largest
table.

## Slow and failed queries

Failed Postgres statements are always written to `var/log/sqltopostgres.log`.

For slow ones use the query log of Magento. This writes every query over 50 ms to `var/debug/db.log`, with its values,
time and the code that ran it. On Postgres the plan is added when it has a problem, such as a scan of a large table:

```bash
bin/magento dev:query-log:enable --include-all-queries=false --query-time-threshold=0.05 --include-index-check=true
bin/magento dev:query-log:disable
```

The log contains customer data and grows quickly. Switch it off when you have found the query.

## Connections

Opening a Postgres connection costs more than a MySQL one, because Postgres starts a process for it. Magento opens one
per request, so this is a few milliseconds per page. There are two ways to reuse connections; choose one:

| | Persistent connections of PHP | PgBouncer |
|---|---|---|
| Set up | `'persistent' => '1'` in `db/connection/default` of `app/etc/env.php` | A separate program; its port goes into `host` |
| Connection and first query | 0.24 ms (new connection: 5.8 ms, with a SCRAM password 12.8 ms) | 0.6 ms |
| Open connections | At least one for each PHP-FPM process, also when it is idle | As many as `default_pool_size` |
| Query plans | Kept for the next requests | Kept until the end of the request |
| Too many visitors | Limited by `pm.max_children` of PHP-FPM | They wait in the queue |

Persistent connections are used for web requests only, not for commands. Before the module reuses
one, it removes temporary tables, locks and settings of the previous request. Keep the number of PHP-FPM processes
below `max_connections` of Postgres.

PgBouncer has to use `pool_mode = session` with `server_reset_query = DISCARD ALL`: Magento needs temporary tables,
`GET_LOCK` and the last inserted id, which belong to one connection.

### Kept query plans

Postgres plans every query before it runs it, and for the small queries of Magento this takes longer than the query
itself. The adapter therefore takes the values out of each `SELECT` and prepares it once (`PREPARE`); the next one with
other values uses the same plan (`EXECUTE`). Only the plan is kept, never the data, so results are always current, and
Postgres plans again by itself after a table or its statistics have changed.
Each `entity_type` has its own plan: one plan for categories and products alike made the menu query read all of
`url_rewrite`, 7.5 ms instead of 0.4 ms.

Ids are taken out too, also the ones written without quotes: `entity_id = 25` and `product_id IN (87, 88)`, the list as
one array, also when the ids are in quotes (`entity_id IN ('87', '88')`): a list of four products is then the same
statement as a list of five. So the next product or category uses the plans of the previous one. A kept plan is used as it is
(`plan_cache_mode = force_generic_plan`): left alone, Postgres planned many statements of a page again every time,
5 ms of planning for 0.5 ms of work. A statement with `LIKE`, a range or `BETWEEN` on a value is still planned for that
value, because there the right plan depends on it. Lists of more than 100 numbers are not prepared.

In a statement with `DISTINCT` or `GROUP BY`, a value written among the columns and again in `ORDER BY` or `GROUP BY`
is one parameter in both places. Postgres looks for the expression of the order among the columns, and with two
parameters it did not find it: the options of a bundle ran without a plan, 6.5 ms instead of 0.6 ms.

Thirty different pages opened once each, time of all queries of a page, persistent connections:

| | MySQL 8.4 | Postgres, before | Postgres, now |
|---|---|---|---|
| Product page, 66 queries | 22 ms | 30 ms | 19 ms |
| Category page, 276 queries | 182 ms | 218 ms | 125 ms |

The plans are in the memory of the Postgres connection. Redis is not involved, and there are no extra trips to the
server. They help most with persistent connections, because the next page finds them ready. Product page, database on
another server (0.5 ms), median:

| Postgres as usual | Persistent connection | Persistent connection and kept plans | MySQL, persistent connection |
|---|---|---|---|
| 404 ms | 360 ms | 330 ms | 329 ms |

Each plan takes about 60 KB in every connection, with a limit of 500 plans, so count on up to 30 MB for each PHP-FPM
process. `'plan_cache' => '0'` next to `host` in `app/etc/env.php` switches it off.

### Sorted lists and indexes

MySQL puts empty values first when it sorts, Postgres last. The module asks Postgres for the order of MySQL
(`ASC NULLS FIRST`, `DESC NULLS LAST`), and an ordinary index of Postgres cannot give rows in that order: a page of the
order grid sorted by date sorted all 300 000 orders, 45 ms, and 400 ms sorted by order number. MySQL needs 1 to 3 ms.

So indexes keep empty values first, as MySQL does: `(created_at NULLS FIRST)`. The page then takes 0.2 ms. This is
done for columns that can be empty and are not whole numbers. By whole numbers (`customer_id`, `store_id`) rows are
grouped and joined, which Postgres does from an index only in its own order; with every column changed, the report
of customers by orders took 1.45 s instead of 1.1 s.

`setup:install` and `setup:upgrade` bring the indexes in order at their end (`Setup/Recurring.php`, `IndexOrder`), also
after a column has changed from empty to required. It is one query when there is nothing to do; the first time on a
store with 118 000 products and 300 000 orders it built 92 indexes in 9 seconds. A table cannot be written to while
one of its indexes is built. Primary keys and indexes with an order or operators of their own stay as they are.

A unique key is a constraint in Postgres, and the index of a constraint is always in the order of Postgres. A unique
key with such a column is therefore replaced by a unique index of the same name (48 of the 141 unique keys of a new
store). It forbids the same rows, `ON CONFLICT` and foreign keys work with it, and Magento reads it as the same unique
key. The order grid of 300 000 orders sorted by order number then takes 0.1 to 0.3 ms instead of 400 ms. A unique key
that a foreign key of another table points to stays a constraint.

A table that Magento makes while the store runs is brought in order when it is made (`TableTuning`, called by the
adapter). The indexer of the customer grid drops its table and makes it anew, so its indexes were back in the order of
Postgres after the first full reindex: the customer grid of 200 000 customers sorted by date took 41 ms instead of
0.1 ms. The check costs 4 ms for a table that is made.

#### Lists sorted by a column with many equal values

The module adds the primary key to every order, so equal rows come in a fixed order. An index of InnoDB ends with the
primary key and gives that order for free. An index of Postgres does not, so Postgres sorted all rows of the first
value: the order grid sorted by status took 15 ms, sorted by store 35 ms, and the customer grid sorted by group 49 ms,
where MySQL needs 1 ms.

So in the tables that the admin shows as sorted lists, every index that is not unique ends with the primary key:
`(status NULLS FIRST, entity_id)`. All columns that can be empty keep empty values first there, whole numbers too.
These lists then take 0.6 to 1 ms, as in MySQL. Sorted downwards by one column, equal rows of such a table come by the
key downwards, which is the order MySQL gives when it reads its index backwards; the pages are the same as in MySQL.

The list tables are named by the end of their name in `etc/di.xml`: `_grid` and `_grid_flat` (orders, invoices,
shipments, credit memos, customers). Another module adds its own and runs `setup:upgrade`:

```xml
<type name="Morozov\PgCompat\DB\Dialect\ListTables">
    <arguments>
        <argument name="endings" xsi:type="array">
            <item name="my_list" xsi:type="string">my_module_list</item>
        </argument>
    </arguments>
</type>
```

The number of added columns is written in the comment of the index (`KeyEnding`). Magento reads the index without
them, so `setup:upgrade` sees no difference to the declared schema.

The price is size and a little time when rows are written, because Postgres cannot store equal values of such an index
once: the indexes of 300 000 orders in the order grid take 123 MB instead of 66 MB (MySQL 106 MB). Inserting 20 000
orders into the grid took 1.6 to 1.9 s instead of 1.3 to 1.4 s, updating them the same 1.5 s. That is why only list
tables get such indexes.

## Move a MySQL store to Postgres

Install a new store of the same version on an empty Postgres database (see above), with `crypt/key` of the old store in
its `app/etc/env.php`. Then close the old store, so no order arrives during the copy:

```bash
# in the old store
bin/magento maintenance:enable
bin/magento cron:remove

# in the new store
export MYSQL_PWD='...'
bin/magento postgento:migrate --host=old-server:3306 --dbname=magento --user=magento --dry-run
bin/magento postgento:migrate --host=old-server:3306 --dbname=magento --user=magento
bin/magento setup:upgrade
bin/magento indexer:reindex
bin/magento cache:flush
```

The command shows how far it is and about how much time is left. In a log file it writes only the finished steps; `-v`
also names every table.

`--dry-run` only checks both stores and shows what will be copied. Add `--prefix=...` if the old tables have a prefix. The
new server only needs access to the MySQL port of the old one, for example through an SSH tunnel; a user with the
`SELECT` right is enough.

When both stores are on the same server, `--from=/path/to/old/magento` replaces these options (give one or the
other, not both). The command then reads the database settings from `app/etc/env.php` there, and does not start if the
old store is not in maintenance mode or its encryption key is missing in the new one. Without `--from` check these two
yourself.

When the new server cannot reach the old MySQL, move a dump. Close the old store **before** making it: the command cannot
see orders that were placed after the dump.

```bash
# on the old server
mysqldump --single-transaction --quick --hex-blob --no-tablespaces --skip-triggers \
  --default-character-set=utf8mb4 -u magento -p magento | gzip > old.sql.gz

# on the new server: a temporary MySQL (use the image of MariaDB if the dump is from MariaDB)
docker run -d --name old-mysql -p 127.0.0.1:3309:3306 -e MYSQL_ROOT_PASSWORD=temporary -e MYSQL_DATABASE=magento \
  mysql:8.0 --skip-log-bin --innodb-flush-log-at-trx-commit=0 --innodb-doublewrite=0
gunzip -c old.sql.gz | docker exec -i -e MYSQL_PWD=temporary old-mysql \
  mysql -uroot --default-character-set=utf8mb4 magento
MYSQL_PWD=temporary bin/magento postgento:migrate --host=127.0.0.1:3309 --dbname=magento --user=root

# after you have checked the new store
docker rm -f -v old-mysql
```

`mysqldump` rounds columns of the type `float` to six digits. Magento itself keeps prices in `decimal`, which is exact.

- **All data of the new database is replaced**, including settings and admin users. Only the address and index prefix of
  the search engine stay. The old database is only read.
- Tables and columns of third-party modules are created and copied too. If one of them cannot be moved, it is reported
  and the rest continues. An error in a table of Magento itself undoes everything.
- After the copy the number of rows and a total of every column are compared with MySQL.
- If orders, carts or customers were saved in the old store during the copy, everything is undone.
- Index tables, cache, sessions and the cron schedule are not copied, because Magento fills them again.
- Copy `pub/media` yourself, and check the addresses of the site and of other services in the settings.
- Tested with MySQL 8.0 and MariaDB 11.4 as the old database.
- `--skip="report_*,..."` leaves out tables you do not need.

## Architecture (short)

- `postgresql` / `postgres` / `pgsql` → `DB\Postgres` → `DB\Adapter\Pdo\Postgres` (`Zend_Db_Adapter_Pdo_Pgsql`). Does not extend Magento’s MySQL adapter.
- `mysql` → Magento's own `Pdo\Mysql`; the module does not replace it.

## Tests

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/Morozov/PgCompat/Test/Unit
```

(When the module is in `vendor/genaker/module-postgento`, point PHPUnit at that path.)

The tests in `Test/Integration/DB` need a database. Run them before Magento's own integration tests: they take seconds
and show which rule is broken. They also pass on MySQL, which is how the expected results were checked.

| Test | What it checks |
|---|---|
| `MysqlBehaviourTest` | What core expects from inserts, updates, ids and empty values |
| `MysqlSyntaxTest` | Queries that only MySQL accepts |
| `SqlDialectTest` | The methods of `SqlDialectInterface` |
| `AffectedFunctionsTest` | One Magento function for each difference that broke it, with only the rows it reads |
| `CoreQueriesTest` | Each query of core that was changed |

```bash
cd dev/tests/integration
for t in ../../../app/code/Morozov/PgCompat/Test/Integration/DB/*Test.php; do ../../../vendor/bin/phpunit "$t"; done
```
