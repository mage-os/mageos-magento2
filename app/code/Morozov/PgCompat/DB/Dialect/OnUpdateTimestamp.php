<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * ON UPDATE CURRENT_TIMESTAMP. As in MySQL, the column gets the current time when the row changes, unless the
 * statement sets the column itself, even to the value it already has.
 *
 * A trigger sees only the old and the new row, not the list of columns in SET. So there are two triggers: the first
 * is declared BEFORE UPDATE OF the column, runs only when the statement mentions it, and tells the second to keep the
 * value. Triggers run in the order of their names.
 *
 * The triggers are named after the column only, so they stay valid when Magento renames the table.
 */
class OnUpdateTimestamp
{
    public const FUNCTION_NAME = 'pgcompat_on_update_timestamp';

    private const TRIGGER_PREFIX = 'pgcompat_on_update_';

    /** Must sort before TRIGGER_PREFIX */
    private const KEEP_PREFIX = 'pgcompat_keep_';

    private const MAX_NAME_LENGTH = 63;

    /**
     * Get the statements that create the triggers of a column
     *
     * @param string $table
     * @param string $column
     * @return string[] Statements to run in this order; safe to run again
     */
    public static function createStatements(string $table, string $column): array
    {
        $statements = [
            'CREATE OR REPLACE FUNCTION ' . self::FUNCTION_NAME . '() RETURNS trigger LANGUAGE plpgsql AS '
                . "$$ DECLARE keep text := 'pgcompat.keep_' || md5(TG_ARGV[0]); BEGIN"
                . " IF TG_NARGS > 1 THEN PERFORM set_config(keep, '1', true); RETURN NEW; END IF;"
                . " IF current_setting(keep, true) = '1' THEN PERFORM set_config(keep, '', true); RETURN NEW; END IF;"
                . ' RETURN jsonb_populate_record(NEW, jsonb_build_object(TG_ARGV[0], ' . TypeMapper::NOW . ')); END; $$',
            ...self::dropStatements($table, $column),
        ];
        $quotedColumn = PgIdentifier::quote($column);
        $argument = PgIdentifier::quoteValue($column);
        $triggers = [
            self::KEEP_PREFIX => ['UPDATE OF ' . $quotedColumn, $argument . ", 'keep'"],
            self::TRIGGER_PREFIX => ['UPDATE', $argument],
        ];
        foreach ($triggers as $prefix => [$event, $arguments]) {
            $statements[] = sprintf(
                'CREATE TRIGGER %s BEFORE %s ON %s FOR EACH ROW'
                    . ' WHEN (OLD.* IS DISTINCT FROM NEW.* AND OLD.%s IS NOT DISTINCT FROM NEW.%s)'
                    . ' EXECUTE FUNCTION %s(%s)',
                PgIdentifier::quote(self::triggerName($prefix, $column)),
                $event,
                PgIdentifier::quote($table),
                $quotedColumn,
                $quotedColumn,
                self::FUNCTION_NAME,
                $arguments
            );
        }
        return $statements;
    }

    /**
     * Postgres refuses to drop or retype a column while a trigger refers to it, so these have to run first.
     *
     * @param string $table
     * @param string $column
     * @return string[]
     */
    public static function dropStatements(string $table, string $column): array
    {
        return array_map(
            static fn (string $prefix) => sprintf(
                'DROP TRIGGER IF EXISTS %s ON %s',
                PgIdentifier::quote(self::triggerName($prefix, $column)),
                PgIdentifier::quote($table)
            ),
            [self::KEEP_PREFIX, self::TRIGGER_PREFIX]
        );
    }

    /**
     * Query for the columns of a table that have the trigger.
     *
     * @param string $table
     * @return string
     */
    public static function columnsQuery(string $table): string
    {
        return 'SELECT a.attname FROM pg_trigger t'
            . ' JOIN pg_proc p ON p.oid = t.tgfoid'
            . ' JOIN pg_class c ON c.oid = t.tgrelid'
            . ' JOIN pg_namespace n ON n.oid = c.relnamespace'
            . ' JOIN pg_attribute a ON a.attrelid = c.oid AND NOT a.attisdropped'
            . " AND t.tgargs = convert_to(CAST(a.attname AS text), 'UTF8') || decode('00', 'hex')"
            . ' WHERE p.proname = ' . PgIdentifier::quoteValue(self::FUNCTION_NAME)
            . " AND n.nspname = 'public' AND c.relname = " . PgIdentifier::quoteValue($table);
    }

    /**
     * Get the name of a trigger
     *
     * @param string $prefix
     * @param string $column
     * @return string
     */
    private static function triggerName(string $prefix, string $column): string
    {
        $name = $prefix . $column;
        return strlen($name) <= self::MAX_NAME_LENGTH ? $name : $prefix . hash('md5', $column);
    }
}
