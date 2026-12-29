<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\Mview\View\Changelog;
use Magento\Framework\Mview\View\CollectionFactory;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Framework\Mview\View\Subscription;

/**
 * Class for removing old triggers that were created by mview
 */
class TriggerCleaner
{
    /**
     * @var CollectionFactory
     */
    private $viewCollectionFactory;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var ViewFactory
     */
    private $viewFactory;

    /**
     * @var array
     */
    private $processedTriggers = [];

    /**
     * @var array
     */
    private $DbTriggers = [];

    /**
     * @var string
     */
    private $currentUser;

    /**
     * @param CollectionFactory $viewCollectionFactory
     * @param ResourceConnection $resource
     * @param ViewFactory $viewFactory
     */
    public function __construct(
        CollectionFactory $viewCollectionFactory,
        ResourceConnection $resource,
        ViewFactory $viewFactory
    ) {
        $this->viewCollectionFactory = $viewCollectionFactory;
        $this->resource = $resource;
        $this->viewFactory = $viewFactory;
    }

    /**
     * Remove the outdated trigger from the system
     *
     * @return bool
     * @throws \Exception
     */
    public function removeTriggers(): bool
    {
        $this->processedTriggers = [];
        $this->getDbTriggers();

        // Get list of views that are enabled
        $viewCollection = $this->viewCollectionFactory->create();
        $viewList = $viewCollection->getViewsByStateMode(StateInterface::MODE_ENABLED);

        // Check triggers declaration for the enabled views and update them if any changes
        $expectedTriggers = [];
        foreach ($viewList as $view) {
            $subscriptions = $view->getSubscriptions();
            foreach ($subscriptions as $subscriptionConfig) {
                /* @var $subscription Subscription */
                $subscription = $view->initSubscriptionInstance($subscriptionConfig);
                $viewTriggers = $subscription->create(false)->getTriggers();
                foreach ($viewTriggers as $viewTrigger) {
                    $expectedTriggers[$viewTrigger->getName()] = [$viewTrigger, $subscription];
                }
            }
        }

        foreach ($expectedTriggers as [$viewTrigger, $subscription]) {
            $this->processViewTriggers([$viewTrigger], $subscription);
        }

        // Remove any remaining triggers from db that are not linked to a view
        $remainingTriggers = array_diff_key($this->DbTriggers, $this->processedTriggers);
        foreach ($remainingTriggers as $trigger) {
            if ($this->isMviewTrigger($trigger)) {
                $view = $this->createViewByTableName($trigger['EVENT_OBJECT_TABLE']);
                $view->unsubscribe();
                $view->getState()->delete();
            }
        }

        return true;
    }

    /**
     * Process and update View Triggers if changes were made
     *
     * @param array $viewTriggers
     * @param Subscription $subscription
     * @return void
     */
    private function processViewTriggers(array $viewTriggers, Subscription $subscription): void
    {
        foreach ($viewTriggers as $viewTrigger) {
            if ($this->shouldUpdateTrigger($viewTrigger)) {
                $subscription->saveTrigger($viewTrigger);
            }
            $this->processedTriggers[$viewTrigger->getName()] = true;
        }
    }

    /**
     * Determine whether an existing DB trigger needs to be recreated.
     *
     * @param Trigger $viewTrigger
     * @return bool
     */
    private function shouldUpdateTrigger(Trigger $viewTrigger): bool
    {
        if (!array_key_exists($viewTrigger->getName(), $this->DbTriggers)) {
            return true;
        }

        $expectedStatement = trim(implode(PHP_EOL, $viewTrigger->getStatements()));
        $dbStatement = trim($this->DbTriggers[$viewTrigger->getName()]['ACTION_STATEMENT']);

        // The adapter adds one outer block, including around compound subscription statements.
        $endLength = str_ends_with($dbStatement, 'END;') ? 4 : 3;
        if (str_starts_with($dbStatement, 'BEGIN')
            && ctype_space(substr($dbStatement, 5, 1))
            && substr($dbStatement, -$endLength, 3) === 'END'
            && ctype_space(substr($dbStatement, -$endLength - 1, 1))
        ) {
            $dbStatement = trim(substr($dbStatement, 5, -$endLength));
        }

        return $expectedStatement !== $dbStatement
            || ($this->DbTriggers[$viewTrigger->getName()]['DEFINER'] ?? '') !== $this->currentUser;
    }

    /**
     * Retrieve list of all triggers from DB
     *
     * @return void
     */
    private function getDbTriggers(): void
    {
        $connection = $this->resource->getConnection();
        $dbName = $this->resource->getSchemaName(ResourceConnection::DEFAULT_CONNECTION);
        $sql = $connection->select()
            ->from(
                ['information_schema.TRIGGERS'],
                ['TRIGGER_NAME', 'ACTION_STATEMENT', 'EVENT_OBJECT_TABLE', 'DEFINER']
            )
            ->where('TRIGGER_SCHEMA = ?', $dbName);
        $this->DbTriggers = $connection->fetchAssoc($sql);
        $this->currentUser = (string)$connection->fetchOne('SELECT CURRENT_USER()');
    }

    /**
     * Check whether the trigger has the name mview gives to the triggers of its table and writes to a changelog table
     *
     * Triggers that mview did not create, for example custom ones, are left as they are.
     *
     * @param array $trigger
     * @return bool
     */
    private function isMviewTrigger(array $trigger): bool
    {
        if (!str_contains($trigger['ACTION_STATEMENT'], '_' . Changelog::NAME_SUFFIX . '`')) {
            return false;
        }

        foreach (Trigger::getListOfEvents() as $event) {
            $mviewTriggerName = $this->resource->getTriggerName(
                $trigger['EVENT_OBJECT_TABLE'],
                Trigger::TIME_AFTER,
                $event
            );
            if (strtolower($mviewTriggerName) === $trigger['TRIGGER_NAME']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Create view by db table name
     *
     * Create a view that has the table name so that unsubscribe can be used to
     * remove triggers with the correct naming structure from the db
     *
     * @param string $tableName
     * @return ViewInterface
     */
    private function createViewByTableName(string $tableName): ViewInterface
    {
        $subscription[$tableName] = [
            'name' => $tableName,
            'column' => '',
            'subscription_model' => null
        ];
        $data['data'] = [
            'subscriptions' => $subscription,
        ];

        $view = $this->viewFactory->create($data);
        $view->setId('old_view');
        $view->getState()->setMode(StateInterface::MODE_ENABLED);

        return $view;
    }
}
