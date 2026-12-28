<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter\SymfonyAdapters;

/** Records queued commands and replays their results for the Predis-shaped test client. */
class RedisTagAdapterTestPipeline
{
    /** @var RedisTagAdapterTestClient */
    private RedisTagAdapterTestClient $client;

    /** @var array<int, array{0:string,1:array}> */
    private array $queued = [];

    public function __construct(RedisTagAdapterTestClient $client)
    {
        $this->client = $client;
    }

    public function execute(): array
    {
        $this->client->pipelineCount++;
        $results = [];
        $transaction = null;
        foreach ($this->queued as [$method, $args]) {
            if ($method === 'multi') {
                $transaction = [];
            } elseif ($method === 'exec') {
                $results[] = $this->executeTransaction($transaction);
                $transaction = null;
                continue;
            } elseif ($transaction !== null) {
                $transaction[] = [$method, $args];
            } elseif ($method === 'watch') {
                $this->client->watchedKeys = $args;
            }
            $results[] = match ($method) {
                'smembers' => $this->client->sets[$args[0]] ?? [],
                'exists' => 0,
                default => true,
            };
        }

        return $results;
    }

    private function executeTransaction(array $commands): ?array
    {
        if (array_intersect($this->client->contendedKeys, $this->client->watchedKeys)) {
            return null;
        }
        array_push($this->client->committed, ...$commands);

        return array_fill(0, count($commands), 1);
    }

    public function __call($method, $arguments)
    {
        $method = strtolower($method);
        $this->queued[] = [$method, $arguments];
        $this->client->commands[] = [$method, $arguments];

        return $this;
    }
}
