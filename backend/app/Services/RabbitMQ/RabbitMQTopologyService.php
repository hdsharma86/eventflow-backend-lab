<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

class RabbitMQTopologyService
{
    public function __construct(
        private readonly RabbitMQManagementService $management
    ) {
    }

    public function getTopology(): array
    {
        $startedAt = hrtime(true);

        $exchanges = $this->management->getExchanges();

        $queues = $this->management->getQueues();

        $bindings = $this->management->getBindings();

        $exchanges = array_map(
            fn (array $exchange): array => [
                'name' => $exchange['name'],

                'type' => $exchange['type'],

                'durable' => $exchange['durable'] ?? false,

                'internal' => $exchange['internal'] ?? false,
            ],
            $exchanges
        );

        $queues = array_map(
            fn (array $queue): array => [
                'name' => $queue['name'],

                'type' => $queue['type'] ?? null,

                'durable' => $queue['durable'] ?? false,

                'messages' => $queue['messages'] ?? null,

                'messages_ready' =>
                    $queue['messages_ready'] ?? null,

                'messages_unacknowledged' =>
                    $queue['messages_unacknowledged'] ?? null,

                'consumers' => $queue['consumers'] ?? null,

                'state' => $queue['state'] ?? null,
            ],
            $queues
        );

        $bindings = array_map(
            fn (array $binding): array => [
                'source' => $binding['source'],

                'destination' => $binding['destination'],

                'destination_type' =>
                    $binding['destination_type'],

                'routing_key' => $binding['routing_key'] ?? '',

                'arguments' => $binding['arguments'] ?? [],
            ],
            $bindings
        );

        return [
            'vhost' => config('rabbitmq.vhost'),

            'summary' => [
                'exchanges' => count($exchanges),

                'queues' => count($queues),

                'bindings' => count($bindings),

                'consumers' => array_sum(
                    array_column($queues, 'consumers')
                ),
            ],

            'exchanges' => $exchanges,

            'queues' => $queues,

            'bindings' => $bindings,

            'latency_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),

            'checked_at' => now()->toISOString(),
        ];
    }
}
