<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

use InvalidArgumentException;
use OutOfBoundsException;
use PhpAmqpLib\Channel\AMQPChannel;

class RabbitMQExchangeService
{
    /*
    |--------------------------------------------------------------------------
    | Supported exchange types
    |--------------------------------------------------------------------------
    */

    private const SUPPORTED_TYPES = [
        'direct',
        'fanout',
        'topic',
        'headers',
    ];

    /*
    |--------------------------------------------------------------------------
    | Dependency injection
    |--------------------------------------------------------------------------
    */

    public function __construct(
        private readonly RabbitMQConnectionFactory $connectionFactory,
        private readonly RabbitMQManagementService $managementService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | List exchanges
    |--------------------------------------------------------------------------
    */

    public function getExchanges(): array
    {
        return collect(
            $this->managementService->getExchanges()
        )
            ->map(
                fn (array $exchange): array =>
                    $this->formatExchange($exchange)
            )
            ->sortBy('name')
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Get exchange details
    |--------------------------------------------------------------------------
    */

    public function getExchangeDetails(string $name): array
    {
        $exchange = collect(
            $this->managementService->getExchanges()
        )->first(
            fn (array $exchange): bool =>
                $exchange['name'] === $name
        );

        if ($exchange === null) {
            throw new OutOfBoundsException(
                "RabbitMQ exchange [{$name}] was not found."
            );
        }

        return [
            ...$this->formatExchange($exchange),

            'bindings' => $this->getBindings($name),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Get outgoing exchange bindings
    |--------------------------------------------------------------------------
    */

    public function getBindings(string $exchangeName): array
    {
        return collect(
            $this->managementService->getBindings()
        )
            ->filter(
                fn (array $binding): bool =>
                    ($binding['source'] ?? '') === $exchangeName
            )
            ->map(
                fn (array $binding): array => [
                    'source' => $binding['source'],

                    'destination' => $binding['destination'],

                    'destination_type' => $binding['destination_type'],

                    'routing_key' => $binding['routing_key'] ?? '',

                    'arguments' => $binding['arguments'] ?? [],

                    'properties_key' => $binding['properties_key']
                        ?? null,
                ]
            )
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Create lab exchange
    |--------------------------------------------------------------------------
    */

    public function createExchange(
        string $name,
        string $type,
        bool $durable = true
    ): array {
        $this->validateExchangeName($name);

        if (!in_array($type, self::SUPPORTED_TYPES, true)) {
            throw new InvalidArgumentException(
                "Unsupported RabbitMQ exchange type [{$type}]."
            );
        }

        $this->connectionFactory->withChannel(
            function (AMQPChannel $channel) use (
                $name,
                $type,
                $durable
            ): void {
                $channel->exchange_declare(
                    $name,
                    $type,
                    false,
                    $durable,
                    false,
                    false
                );
            }
        );

        return [
            'declared' => true,
            'name' => $name,
            'type' => $type,
            'durable' => $durable,
            'auto_delete' => false,
            'internal' => false,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Supported exchange types
    |--------------------------------------------------------------------------
    */

    public function getSupportedTypes(): array
    {
        return self::SUPPORTED_TYPES;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate lab exchange name
    |--------------------------------------------------------------------------
    */

    private function validateExchangeName(string $name): void
    {
        if (
            strlen($name) > 255 ||
            !preg_match(
                '/^eventflow\.lab\.[a-z0-9][a-z0-9._-]*$/',
                $name
            )
        ) {
            throw new InvalidArgumentException(
                'Lab exchange names must start with eventflow.lab. '
                . 'and contain lowercase letters, numbers, '
                . 'dots, underscores or hyphens.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Format exchange for frontend consumption
    |--------------------------------------------------------------------------
    */

    private function formatExchange(array $exchange): array
    {
        $name = $exchange['name'] ?? '';

        return [
            'name' => $name,

            'display_name' => $name === ''
                ? 'Default Exchange'
                : $name,

            'type' => $exchange['type'] ?? 'unknown',

            'vhost' => $exchange['vhost']
                ?? config('rabbitmq.vhost'),

            'durable' => (bool) ($exchange['durable'] ?? false),

            'auto_delete' => (bool) (
                $exchange['auto_delete'] ?? false
            ),

            'internal' => (bool) ($exchange['internal'] ?? false),

            'arguments' => $exchange['arguments'] ?? [],

            'is_builtin' => $name === ''
                || str_starts_with($name, 'amq.'),

            'is_lab_resource' => str_starts_with(
                $name,
                'eventflow.lab.'
            ),

            'message_stats' => [
                'publish_in' => data_get(
                    $exchange,
                    'message_stats.publish_in'
                ),

                'publish_out' => data_get(
                    $exchange,
                    'message_stats.publish_out'
                ),

                'publish_in_rate' => data_get(
                    $exchange,
                    'message_stats.publish_in_details.rate'
                ),

                'publish_out_rate' => data_get(
                    $exchange,
                    'message_stats.publish_out_details.rate'
                ),
            ],
        ];
    }
}
