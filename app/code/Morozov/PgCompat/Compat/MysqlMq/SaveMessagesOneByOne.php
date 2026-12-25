<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\MysqlMq;

use Magento\MysqlMq\Model\ResourceModel\Queue;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;

/**
 * Core saves several messages with one insert and takes the ids that follow the first one. InnoDB gives such an
 * insert consecutive ids. Postgres does not promise it: with two publishers at once, a message could be left out of
 * its queue and another one put into it twice.
 */
class SaveMessagesOneByOne
{
    /**
     * Save messages one by one, so that each id is known
     *
     * @param Queue $subject
     * @param callable $proceed
     * @param mixed $messageTopic
     * @param array $messages
     * @return array
     */
    public function aroundSaveMessages(Queue $subject, callable $proceed, $messageTopic, array $messages): array
    {
        if (!$subject->getConnection() instanceof Postgres) {
            return $proceed($messageTopic, $messages);
        }
        return array_map(
            static fn ($message) => $subject->saveMessage($messageTopic, $message),
            array_values($messages)
        );
    }
}
