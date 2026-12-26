<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

class RabbitMQLabService
{
    /*
    |--------------------------------------------------------------------------
    | Dependency injection
    |--------------------------------------------------------------------------
    */

    public function __construct(
        private readonly RabbitMQManagementService $managementService,
        private readonly RabbitMQExchangeService $exchangeService,
        private readonly RabbitMQQueueService $queueService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Get dashboard data
    |--------------------------------------------------------------------------
    */

    public function getDashboard(): array
    {
        $startedAt = hrtime(true);

        $overview = $this->managementService->getOverview();

        $queues = $this->queueService->getQueues();

        $exchanges = $this->exchangeService->getExchanges();

        return [
            'connection' => [
                'connected' => true,

                'host' => config('rabbitmq.host'),

                'port' => config('rabbitmq.port'),

                'vhost' => config('rabbitmq.vhost'),

                'rabbitmq_version' =>
                    $overview['rabbitmq_version'] ?? null,

                'management_version' =>
                    $overview['management_version'] ?? null,

                'cluster_name' =>
                    $overview['cluster_name'] ?? null,
            ],

            'statistics' => $this->buildStatistics(
                $queues,
                $exchanges
            ),

            'message_rates' => $this->buildMessageRates(
                $queues
            ),

            'exchange_distribution' =>
                $this->buildExchangeDistribution($exchanges),

            'queue_distribution' =>
                $this->buildQueueDistribution($queues),

            'top_queues' => $this->getTopQueues($queues),

            'queues' => $queues,

            'exchanges' => $exchanges,

            'metadata' => [
                'generated_at' => now()->toIso8601String(),

                'latency_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Build dashboard statistics
    |--------------------------------------------------------------------------
    */

    private function buildStatistics(
        array $queues,
        array $exchanges
    ): array {
        $queueCollection = collect($queues);

        $exchangeCollection = collect($exchanges);

        return [
            'total_queues' => $queueCollection->count(),

            'total_exchanges' => $exchangeCollection->count(),

            'builtin_exchanges' => $exchangeCollection
                ->where('is_builtin', true)
                ->count(),

            'custom_exchanges' => $exchangeCollection
                ->where('is_builtin', false)
                ->count(),

            'lab_queues' => $queueCollection
                ->where('is_lab_resource', true)
                ->count(),

            'lab_exchanges' => $exchangeCollection
                ->where('is_lab_resource', true)
                ->count(),

            'total_messages' => $this->sumMetric(
                $queues,
                'messages'
            ),

            'messages_ready' => $this->sumMetric(
                $queues,
                'messages_ready'
            ),

            'messages_unacknowledged' => $this->sumMetric(
                $queues,
                'messages_unacknowledged'
            ),

            'total_consumers' => $this->sumMetric(
                $queues,
                'consumers'
            ),

            'queue_memory_bytes' => $this->sumMetric(
                $queues,
                'memory_bytes'
            ),

            'message_bytes' => $this->sumMetric(
                $queues,
                'message_bytes'
            ),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Build message rates
    |--------------------------------------------------------------------------
    */

    private function buildMessageRates(array $queues): array
    {
        return [
            'publish_rate' => $this->sumMetric(
                $queues,
                'message_stats.publish_rate'
            ),

            'deliver_rate' => $this->sumMetric(
                $queues,
                'message_stats.deliver_rate'
            ),

            'ack_rate' => $this->sumMetric(
                $queues,
                'message_stats.ack_rate'
            ),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Exchange distribution
    |--------------------------------------------------------------------------
    */

    private function buildExchangeDistribution(
        array $exchanges
    ): array {
        return collect($exchanges)
            ->groupBy('type')
            ->map(
                fn ($items, $type): array => [
                    'type' => $type,
                    'count' => $items->count(),
                ]
            )
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Queue distribution
    |--------------------------------------------------------------------------
    */

    private function buildQueueDistribution(array $queues): array
    {
        return collect($queues)
            ->groupBy(function (array $queue): string {
                $name = $queue['name'];

                return match (true) {
                    str_contains($name, '.dlq') => 'dead_letter',

                    str_starts_with($name, 'eventflow.retry.')
                        => 'retry_lab',

                    str_starts_with($name, 'eventflow.direct.')
                        => 'direct_lab',

                    str_starts_with($name, 'eventflow.fanout.')
                        => 'fanout_lab',

                    str_starts_with($name, 'eventflow.topic.')
                        => 'topic_lab',

                    str_starts_with($name, 'eventflow.headers.')
                        => 'headers_lab',

                    str_starts_with($name, 'eventflow.priority.')
                        => 'priority_lab',

                    str_starts_with($name, 'eventflow.idempotency.')
                        => 'idempotency_lab',

                    str_starts_with($name, 'eventflow.rpc.')
                        => 'rpc_lab',

                    str_starts_with($name, 'eventflow.reliability.')
                        => 'reliability_lab',

                    str_starts_with($name, 'eventflow.lab.')
                        => 'interactive_lab',

                    default => 'other',
                };
            })
            ->map(
                fn ($items, $category): array => [
                    'category' => $category,
                    'count' => $items->count(),
                ]
            )
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Get most populated queues
    |--------------------------------------------------------------------------
    */

    private function getTopQueues(array $queues): array
    {
        return collect($queues)
            ->filter(
                fn (array $queue): bool =>
                    is_numeric($queue['messages'] ?? null)
            )
            ->sortByDesc('messages')
            ->take(10)
            ->map(
                fn (array $queue): array => [
                    'name' => $queue['name'],
                    'messages' => $queue['messages'],
                    'messages_ready' => $queue['messages_ready'],
                    'messages_unacknowledged' =>
                        $queue['messages_unacknowledged'],
                    'consumers' => $queue['consumers'],
                ]
            )
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Sum available metrics without inventing zero values
    |--------------------------------------------------------------------------
    */

    private function sumMetric(
        array $items,
        string $key
    ): int|float|null {
        $total = 0;

        foreach ($items as $item) {
            $value = data_get($item, $key);

            if (!is_numeric($value)) {
                return null;
            }

            $total += $value + 0;
        }

        return $total;
    }
}
