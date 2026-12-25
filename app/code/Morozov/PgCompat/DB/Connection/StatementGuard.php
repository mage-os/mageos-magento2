<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Connection;

/**
 * Lets a transaction go on after a statement has failed, as MySQL does.
 *
 * Postgres refuses everything after an error until it goes back to a savepoint. A savepoint before every statement
 * costs two more trips to the server each time, so one is set only after the transaction has changed something. As long
 * as it has only read, the last savepoint, or the beginning of the transaction, is just as good to go back to.
 */
class StatementGuard
{
    private ?string $savepoint = null;

    private bool $changed = false;

    private int $number = 0;

    /**
     * A transaction has been started.
     */
    public function begin(): void
    {
        $this->savepoint = null;
        $this->changed = false;
    }

    /**
     * Something outside of the guard may have changed data, or used savepoints of its own.
     */
    public function forget(): void
    {
        $this->savepoint = null;
        $this->changed = true;
    }

    public function before(\PDO $connection): void
    {
        if (!$this->changed) {
            return;
        }
        $release = $this->savepoint === null ? '' : 'RELEASE SAVEPOINT ' . $this->savepoint . '; ';
        $savepoint = 'magento_q' . (++$this->number);
        // Both in one trip. Not together with the statement itself: a syntax error there would undo the savepoint too.
        $connection->exec($release . 'SAVEPOINT ' . $savepoint);
        $this->savepoint = $savepoint;
        $this->changed = false;
    }

    public function succeeded(string $sql): void
    {
        $this->changed = $this->changed || !$this->onlyReads($sql);
    }

    public function failed(\PDO $connection): void
    {
        $connection->exec(
            $this->savepoint === null ? 'ROLLBACK AND CHAIN' : 'ROLLBACK TO SAVEPOINT ' . $this->savepoint
        );
        $this->changed = false;
    }

    /**
     * Going back must not lose row locks either, so SELECT ... FOR UPDATE counts as a change.
     */
    private function onlyReads(string $sql): bool
    {
        return preg_match('/^[\s(]*(SELECT|SHOW|EXPLAIN)\b/i', $sql)
            && !preg_match('/\b(FOR\s+(UPDATE|SHARE|NO\s+KEY|KEY\s+SHARE)|INTO)\b/i', $sql);
    }
}
