<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\DB\Connection;

/**
 * Lets Postgres plan a SELECT once and use the plan again for other values.
 *
 * Planning a small query takes Postgres longer than running it. The values are taken out of the text, so that all
 * SELECTs that differ only in them become one prepared statement of the connection. That includes the numbers that
 * differ from page to page: ids after "=" and lists of ids, which become one array. PREPARE goes together with the first
 * EXECUTE, so nothing costs an extra trip to the server. The kept plan is used as it is, see ConnectionFactory; only
 * for a pattern or a range Postgres decides itself whether one plan is good for all values.
 */
class PlanCache
{
    /** Plans take memory of the server process, about 60 KB each. */
    private const LIMIT = 500;
    private const MAX_LENGTH = 20000;
    private const MAX_VALUES = 100;
    private const MAX_READY = 1000;
    /** A longer list of numbers is rarely asked for again, and without its values Postgres would search it slowly. */
    private const MAX_LIST = 100;
    private const MAX_INTEGER = 2147483647;

    private const PLAN = 'pgento_';
    /** Statements that cannot be prepared are remembered in the connection too, as an empty statement. */
    private const UNFIT = 'pgento_no_';

    /** Temporary tables have a new name every time. */
    private const TEMPORARY = ['tmp_', 'pg_temp'];

    /**
     * A plan for all entity types is bad for the rare ones: url_rewrite has few categories among many products.
     * There are only a few types, so each gets its own statement.
     */
    private const ENTITY_TYPE = '"?\bentity_type"?(?:::\w++)?\s*+=\s*+\'(?:[^\']|\'\')*+\'';

    private const VALUE = '/' . self::ENTITY_TYPE
        . '|"[^"]*+"'
        // The type belongs to the value here, so it stays where it is.
        . '|(?<=\bINTERVAL\s|\bDATE\s|\bTIME\s|\bTIMESTAMP\s|\bTIMESTAMPTZ\s|\bB|\bX|\bN|\bU&)\'(?:[^\']|\'\')*+\''
        . '|(?<long>\'\{[\d,]*+\}\'(?=::bigint\[\]))'
        . '|(?<not>\bNOT\s++)?+\bIN\s*+\(\s*+(?<ints>\d{1,18}+(?:\s*+,\s*+\d{1,18}+)*+)\s*+\)'
        . '|(?<![-<>=!~@#|&^%*\/+:])=\s*+(?<int>\d{1,18}+)(?![.\w:\[])'
        // Ids in quotes: Postgres gives the array the type of what it is compared with, as it does to each of them.
        . '|(?<no>\bNOT\s++)?+\bIN\s*+\(\s*+(?<quoted>\'\d{1,18}+\'(?:\s*+,\s*+\'\d{1,18}+\')*+)\s*+\)'
        . '|(?<escaped>(?<=\bE)\')'
        . '|(?<value>\'(?:[^\']|\'\')*+\')'
        . '|(?<position>\?)'
        . '|(?<![:\w]):(?<name>[a-z_]\w*+)/i';

    /** With a pattern or a range Postgres has to see the value to choose between an index and the whole table. */
    private const NEEDS_VALUE = '/(?:\b(?:I?LIKE|SIMILAR\s+TO|BETWEEN)|(?<![-<>!=])[<>]=?+(?!>)|!?~\*?)\s*+\$\d/i';
    /** Lasts until the end of the statement, or of the transaction it is in. */
    private const PLAN_FOR_VALUE = 'SET LOCAL plan_cache_mode = auto; ';

    /** Has expressions that Postgres looks for among the columns of the statement. */
    private const COMPARES_EXPRESSIONS = '/^\s*+SELECT\s++DISTINCT\b|\bGROUP\s++BY\b/i';
    private const CLAUSE = '/\'(?:[^\']|\'\')*+\'|"[^"]*+"|[()]|\bDISTINCT\s++FROM\b|\bFROM\b|\b(?:GROUP|ORDER)\s++BY\b/i';

    /** Comments, several statements, or something else that is not understood here. */
    private const UNCLEAR = '/--|\/\*|;|\\\\|\$(?!\d)/';

    /** Trying again does not help: deadlocks, timeouts, lost connections. */
    private const FINAL_ERRORS = '/SQLSTATE\[(?:08|40|53|55|57|58|HY)/';

    /**
     * @var bool
     */
    private bool $enabled = false;

    /**
     * @var bool
     */
    private bool $persistent = false;

    /** @var array<string, bool> Name of a statement in the connection => whether its plan is still valid */
    private array $plans = [];

    /** @var array<string, bool> */
    private array $unfit = [];

    /** @var array<string, bool> */
    private array $seen = [];

    /**
     * Most SELECTs of a request come again with the same values, so their text does not have to be taken apart again.
     *
     * @var array<string, array{0: string, 1: string}> SELECT => name of its statement and the EXECUTE that runs it
     */
    private array $ready = [];

    /**
     * @var string
     */
    private string $current = '';

    /**
     * A connection has been opened.
     *
     * @param \PDO $connection
     * @param bool $enabled
     * @param string[]|null $statements Prepared statements that a persistent connection has kept, null for a new one
     * @return void
     */
    public function connected(\PDO $connection, bool $enabled, ?array $statements = null): void
    {
        $this->enabled = $enabled;
        $this->persistent = $statements !== null;
        $this->plans = $this->unfit = $this->seen = $this->ready = [];
        if (count($statements ?? []) >= self::LIMIT) {
            $connection->exec('DEALLOCATE ALL');
            return;
        }
        foreach ($statements ?? [] as $name) {
            if (str_starts_with($name, self::UNFIT)) {
                $this->unfit[self::PLAN . substr($name, strlen(self::UNFIT))] = true;
            } else {
                $this->plans[$name] = true;
            }
        }
    }

    /**
     * The statement that runs this SELECT with a kept plan, or null when it has to run as it is.
     *
     * @param string $sql
     * @param mixed $bind
     * @param \PDO $connection
     * @return string|null
     */
    public function find(string $sql, mixed $bind, \PDO $connection): ?string
    {
        if (!$this->enabled) {
            return null;
        }
        $bind = is_array($bind) ? $bind : [$bind];
        if (!$bind && isset($this->ready[$sql])) {
            [$name, $execute] = $this->ready[$sql];
            if (!empty($this->plans[$name]) && !isset($this->unfit[$name])) {
                $this->current = $name;
                return $execute;
            }
        }
        if (!$this->canBePrepared($sql)) {
            return null;
        }
        $values = [];
        $template = $this->takeValuesOut($sql, $bind, $connection, $values);
        if ($template === null || count($values) > self::MAX_VALUES) {
            return null;
        }
        $name = self::PLAN . hash('xxh128', $template);
        if (isset($this->unfit[$name])) {
            return null;
        }
        $execute = (preg_match(self::NEEDS_VALUE, $template) ? self::PLAN_FOR_VALUE : '')
            . 'EXECUTE ' . $name . ($values ? '(' . implode(',', $values) . ')' : '');
        if (!$bind) {
            if (count($this->ready) >= self::MAX_READY) {
                $this->ready = [];
            }
            $this->ready[$sql] = [$name, $execute];
        }
        if (empty($this->plans[$name])) {
            // Only a persistent connection is likely to need a statement again that has been used once.
            if ((!$this->persistent && !isset($this->seen[$name])) || count($this->plans) >= self::LIMIT) {
                $this->seen[$name] = true;
                return null;
            }
            $execute = (isset($this->plans[$name]) ? 'DEALLOCATE ' . $name . '; ' : '')
                . 'PREPARE ' . $name . ' AS ' . $template . '; ' . $execute;
        }
        $this->current = $name;
        return $execute;
    }

    /**
     * Remember that the current plan works
     *
     * @return void
     */
    public function succeeded(): void
    {
        $this->plans[$this->current] = true;
    }

    /**
     * Forget a failed plan and tell whether to run the query without one
     *
     * @param string $error
     * @return bool Whether the statement should be run as it was written
     */
    public function failed(string $error): bool
    {
        if (preg_match(self::FINAL_ERRORS, $error)) {
            return false;
        }
        if (str_contains($error, 'SQLSTATE[42P05]')) {
            // Prepared before, by a statement that then failed.
            $this->plans[$this->current] = true;
            $this->current = '';
        } elseif (str_contains($error, 'SQLSTATE[26000]')) {
            // A pool in between gives every statement another connection.
            $this->enabled = false;
            $this->current = '';
        } elseif (str_contains($error, 'SQLSTATE[0A000]') && isset($this->plans[$this->current])) {
            // A column of the table has been changed.
            $this->plans[$this->current] = false;
            $this->current = '';
        }
        return true;
    }

    /**
     * The statement has failed with a plan, and works as it was written.
     *
     * @param \PDO $connection
     * @return void
     */
    public function worksOnlyAsWritten(\PDO $connection): void
    {
        if ($this->current === '') {
            return;
        }
        $this->unfit[$this->current] = true;
        if ($this->persistent) {
            $connection->exec(
                'PREPARE ' . self::UNFIT . substr($this->current, strlen(self::PLAN)) . ' AS SELECT 1'
            );
        }
    }

    /**
     * Check whether a query may keep its plan
     *
     * @param string $sql
     * @return bool
     */
    private function canBePrepared(string $sql): bool
    {
        if (strlen($sql) > self::MAX_LENGTH || !preg_match('/^[\s(]*+SELECT\b/i', $sql)) {
            return false;
        }
        foreach (self::TEMPORARY as $name) {
            if (stripos($sql, $name) !== false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Replace the values in a query with parameters
     *
     * @param string $sql
     * @param array $bind
     * @param \PDO $connection
     * @param string[] $values SQL of the values, in the order of the parameters
     * @return string|null
     */
    private function takeValuesOut(string $sql, array $bind, \PDO $connection, array &$values): ?string
    {
        $positions = 0;
        $isClear = true;
        $same = [];
        $isCompared = false;
        $parameter = function (string $value, string $type = '') use (&$values, &$same, &$isCompared): string {
            if (!$isCompared) {
                $values[] = $value;
                return '$' . count($values) . $type;
            }
            if (!isset($same[$value . $type])) {
                $values[] = $value;
                $same[$value . $type] = count($values);
            }
            return '$' . $same[$value . $type] . $type;
        };
        $replace = function (array $match) use ($bind, $connection, $parameter, &$positions, &$isClear): string {
            if ($match['value'] !== null) {
                return $parameter($match['value']);
            }
            if ($match['escaped'] !== null) {
                $isClear = false;
                return '';
            }
            if ($match['int'] !== null) {
                return '= ' . $parameter($match['int'], '::' . $this->integerType([$match['int']]));
            }
            if ($match['ints'] !== null) {
                $numbers = preg_split('/\s*,\s*/', $match['ints']);
                if (count($numbers) > self::MAX_LIST) {
                    $isClear = false;
                    return '';
                }
                return ($match['not'] === null ? '= ANY(' : '<> ALL(')
                    . $parameter("'{" . implode(',', $numbers) . "}'", '::' . $this->integerType($numbers) . '[]')
                    . ')';
            }
            if ($match['quoted'] !== null) {
                $numbers = preg_split('/\'\s*,\s*\'/', trim($match['quoted'], "'"));
                if (count($numbers) > self::MAX_LIST) {
                    $isClear = false;
                    return '';
                }
                return ($match['no'] === null ? '= ANY(' : '<> ALL(')
                    . $parameter("'{" . implode(',', $numbers) . "}'") . ')';
            }
            if ($match['long'] !== null) {
                $isClear = false;
                return '';
            }
            if ($match['position'] === null && $match['name'] === null) {
                return $match[0];
            }
            $key = $match['position'] !== null ? $positions++ : ':' . $match['name'];
            if (!array_key_exists($key, $bind) && $match['name'] !== null) {
                $key = $match['name'];
            }
            if (!array_key_exists($key, $bind) || !($bind[$key] === null || is_scalar($bind[$key]))) {
                $isClear = false;
                return '';
            }
            return $parameter($bind[$key] === null ? 'NULL' : $connection->quote((string) $bind[$key]));
        };
        $template = '';
        foreach ($this->clauses($sql) as $index => $clause) {
            // Columns, grouping and order: there the same value is the same parameter.
            $isCompared = $index !== 1;
            $template .= preg_replace_callback(self::VALUE, $replace, $clause, -1, $count, PREG_UNMATCHED_AS_NULL);
        }
        return !$isClear || preg_match(self::UNCLEAR, $template) ? null : $template;
    }

    /**
     * Split a query where equal values have to be one parameter
     *
     * With DISTINCT or GROUP BY, Postgres looks for the expressions of ORDER BY and GROUP BY among the columns, and
     * finds them only when the same value is the same parameter in both.
     *
     * @param string $sql
     * @return string[] The columns, the tables with their conditions, the grouping with the order
     */
    private function clauses(string $sql): array
    {
        if (!preg_match(self::COMPARES_EXPRESSIONS, $sql)) {
            return ['', $sql, ''];
        }
        $depth = 0;
        $from = null;
        preg_match_all(self::CLAUSE, $sql, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$word, $offset]) {
            if ($word === '(' || $word === ')') {
                $depth += $word === '(' ? 1 : -1;
            } elseif ($depth === 0 && $from === null && strcasecmp($word, 'FROM') === 0) {
                $from = $offset;
            } elseif ($depth === 0 && $from !== null && preg_match('/^(?:GROUP|ORDER)\s/i', $word)) {
                return [substr($sql, 0, $from), substr($sql, $from, $offset - $from), substr($sql, $offset)];
            }
        }
        return ['', $sql, ''];
    }

    /**
     * The type Postgres gives to the same numbers written in the statement.
     *
     * @param string[] $numbers
     * @return string
     */
    private function integerType(array $numbers): string
    {
        return max(array_map('intval', $numbers)) > self::MAX_INTEGER ? 'bigint' : 'integer';
    }
}
