<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

class RabbitMQConsumerService
{
    public function __construct(
        private readonly RabbitMQManagementService $management
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Get consumers
    |--------------------------------------------------------------------------
    */

    public function getConsumers(): array
    {
        $startedAt = hrtime(true);

        $consumers = array_map(
            fn (array $consumer): array =>
                $this->normalizeConsumer($consumer),

            $this->management->getConsumers()
        );

        usort(
            $consumers,
            fn (array $first, array $second): int =>
                strcmp(
                    $first['queue'] ?? '',
                    $second['queue'] ?? ''
                )
        );

        return [
            'statistics' => $this->buildStatistics($consumers),

            'consumers' => $consumers,

            'metadata' => [
                'vhost' => config('rabbitmq.vhost'),

                'latency_ms' => round(
                    (hrtime(true) - $startedAt) / 1_000_000,
                    3
                ),

                'checked_at' => now()->toIso8601String(),
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Normalize consumer details
    |--------------------------------------------------------------------------
    */

    private function normalizeConsumer(
        array $consumer
    ): array {
        $queue = $consumer['queue'] ?? [];

        $channel = $consumer['channel_details'] ?? [];

        $queueName = $queue['name'] ?? null;

        $consumerTag = $consumer['consumer_tag'] ?? null;

        return [
            'id' => hash(
                'sha256',
                json_encode([
                    $queueName,
                    $channel['name'] ?? null,
                    $consumerTag,
                ], JSON_THROW_ON_ERROR)
            ),

            'consumer_tag' => $consumerTag,

            'queue' => $queueName,

            'vhost' => $queue['vhost']
                ?? config('rabbitmq.vhost'),

            'active' => $consumer['active'] ?? null,

            'activity_status' =>
                $consumer['activity_status'] ?? null,

            'ack_required' =>
                $consumer['ack_required'] ?? null,

            'acknowledgement_mode' =>
                match ($consumer['ack_required'] ?? null) {
                    true => 'manual',
                    false => 'automatic',
                    default => 'unknown',
                },

            'prefetch_count' =>
                $consumer['prefetch_count'] ?? null,

            'exclusive' =>
                $consumer['exclusive'] ?? null,

            'arguments' =>
                $consumer['arguments'] ?? [],

            'channel' => [
                'name' => $channel['name'] ?? null,

                'number' => $channel['number'] ?? null,

                'node' => $channel['node'] ?? null,
            ],

            'connection' => [
                'name' =>
                    $channel['connection_name'] ?? null,

                'peer_host' =>
                    $channel['peer_host'] ?? null,

                'peer_port' =>
                    $channel['peer_port'] ?? null,

                'user' =>
                    $channel['user'] ?? null,
            ],

            'is_lab_resource' =>
                is_string($queueName)
                && str_starts_with(
                    $queueName,
                    'eventflow.lab.'
                ),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Build consumer statistics
    |--------------------------------------------------------------------------
    */

    private function buildStatistics(
        array $consumers
    ): array {
        $active = 0;
        $inactive = 0;
        $unknown = 0;

        $manualAcknowledgement = 0;
        $automaticAcknowledgement = 0;
        $unknownAcknowledgement = 0;

        $exclusive = 0;
        $prefetchValues = [];

        $queues = [];

        foreach ($consumers as $consumer) {
            match ($consumer['active']) {
                true => $active++,
                false => $inactive++,
                default => $unknown++,
            };

            match ($consumer['acknowledgement_mode']) {
                'manual' => $manualAcknowledgement++,
                'automatic' => $automaticAcknowledgement++,
                default => $unknownAcknowledgement++,
            };

            if ($consumer['exclusive'] === true) {
                $exclusive++;
            }

            if (is_int($consumer['prefetch_count'])) {
                $prefetchValues[] =
                    $consumer['prefetch_count'];
            }

            if ($consumer['queue'] !== null) {
                $queues[] = $consumer['queue'];
            }
        }

        return [
            'total_consumers' => count($consumers),

            'active_consumers' => $active,

            'inactive_consumers' => $inactive,

            'unknown_activity' => $unknown,

            'manual_acknowledgement' =>
                $manualAcknowledgement,

            'automatic_acknowledgement' =>
                $automaticAcknowledgement,

            'unknown_acknowledgement' =>
                $unknownAcknowledgement,

            'exclusive_consumers' => $exclusive,

            'subscribed_queues' =>
                count(array_unique($queues)),

            'prefetch' => [
                'minimum' => $prefetchValues
                    ? min($prefetchValues)
                    : null,

                'maximum' => $prefetchValues
                    ? max($prefetchValues)
                    : null,

                'average' => $prefetchValues
                    ? round(
                        array_sum($prefetchValues)
                        / count($prefetchValues),
                        2
                    )
                    : null,
            ],
        ];
    }
}
