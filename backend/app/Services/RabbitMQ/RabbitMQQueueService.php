<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

use InvalidArgumentException;
use RuntimeException;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

class RabbitMQQueueService
{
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
    | List queues
    |--------------------------------------------------------------------------
    */

    public function getQueues(): array
    {
        return collect(
            $this->managementService->getQueues()
        )
            ->map(
                fn (array $queue): array =>
                    $this->formatQueue($queue)
            )
            ->sortBy('name')
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Get queue details
    |--------------------------------------------------------------------------
    */

    public function getQueueDetails(string $name): array
    {
        $queue = $this->managementService->getQueue($name);

        return [
            ...$this->formatQueue($queue),

            'bindings' => $this->getBindings($name),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Get queue bindings
    |--------------------------------------------------------------------------
    */

    public function getBindings(string $queueName): array
    {
        return collect(
            $this->managementService->getBindings()
        )
            ->filter(
                fn (array $binding): bool =>
                    ($binding['destination'] ?? '') === $queueName
                    && ($binding['destination_type'] ?? '') === 'queue'
            )
            ->map(
                fn (array $binding): array => [
                    'source' => $binding['source'],
                    'destination' => $binding['destination'],
                    'routing_key' => $binding['routing_key'] ?? '',
                    'arguments' => $binding['arguments'] ?? [],
                ]
            )
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Create lab queue
    |--------------------------------------------------------------------------
    */

    public function createQueue(
        string $name,
        bool $durable = true,
        ?int $messageTtl = null,
        ?int $maxPriority = null
    ): array {
        $this->validateLabResourceName($name);

        $arguments = [
            'x-queue-type' => 'classic',
        ];

        if ($messageTtl !== null) {
            if ($messageTtl < 0 || $messageTtl > 86400000) {
                throw new InvalidArgumentException(
                    'Message TTL must be between 0 and 86400000 ms.'
                );
            }

            $arguments['x-message-ttl'] = $messageTtl;
        }

        if ($maxPriority !== null) {
            if ($maxPriority < 1 || $maxPriority > 5) {
                throw new InvalidArgumentException(
                    'Lab queue priority must be between 1 and 5.'
                );
            }

            $arguments['x-max-priority'] = $maxPriority;
        }

        return $this->connectionFactory->withChannel(
            function (AMQPChannel $channel) use (
                $name,
                $durable,
                $arguments
            ): array {
                $channel->queue_declare(
                    $name,
                    false,
                    $durable,
                    false,
                    false,
                    false,
                    new AMQPTable($arguments)
                );

                return [
                    'declared' => true,
                    'name' => $name,
                    'durable' => $durable,
                    'arguments' => $arguments,
                ];
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Bind queue to exchange
    |--------------------------------------------------------------------------
    */

    public function bindQueue(
        string $queue,
        string $exchange,
        string $routingKey = '',
        array $headers = []
    ): array {
        $this->validateLabResourceName($queue);
        $this->validateLabResourceName($exchange);

        $exchangeDetails = $this->managementService
            ->getExchange($exchange);

        $exchangeType = $exchangeDetails['type'];

        if (strlen($routingKey) > 255) {
            throw new InvalidArgumentException(
                'Routing key is too long.'
            );
        }

        if ($exchangeType === 'headers') {
            $this->validateHeaderBindings($headers);

            $routingKey = '';
        } elseif ($headers !== []) {
            throw new InvalidArgumentException(
                'Header conditions require a headers exchange.'
            );
        }

        if ($exchangeType === 'fanout') {
            $routingKey = '';
        }

        return $this->connectionFactory->withChannel(
            function (AMQPChannel $channel) use (
                $queue,
                $exchange,
                $routingKey,
                $headers
            ): array {
                $channel->queue_bind(
                    $queue,
                    $exchange,
                    $routingKey,
                    false,
                    new AMQPTable($headers)
                );

                return [
                    'bound' => true,
                    'queue' => $queue,
                    'exchange' => $exchange,
                    'routing_key' => $routingKey,
                    'arguments' => $headers,
                ];
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Inspect queued messages
    |--------------------------------------------------------------------------
    */

    public function inspectMessages(
        string $queue,
        int $limit = 10
    ): array {
        if (!str_starts_with($queue, 'eventflow.')) {
            throw new InvalidArgumentException(
                'Only EventFlow queues can be inspected.'
            );
        }

        $maximumLimit = (int) config(
            'rabbitmq.lab.maximum_inspection_limit',
            100
        );

        $limit = max(1, min($limit, $maximumLimit));

        /*
         * Avoid interfering with actively consumed queues.
         */

        $queueDetails = $this->managementService
            ->getQueue($queue);

        if (
            ($queueDetails['consumers'] ?? 0) > 0 ||
            ($queueDetails['messages_unacknowledged'] ?? 0) > 0
        ) {
            throw new RuntimeException(
                'Stop active consumers before inspecting this queue.'
            );
        }

        return $this->connectionFactory->withChannel(
            function (AMQPChannel $channel) use (
                $queue,
                $limit
            ): array {
                $messages = [];
                $deliveries = [];

                try {
                    for ($i = 0; $i < $limit; $i++) {
                        $message = $channel->basic_get(
                            $queue,
                            false
                        );

                        if ($message === null) {
                            break;
                        }

                        $deliveries[] = $message;

                        $headers = [];

                        if ($message->has('application_headers')) {
                            $table = $message->get(
                                'application_headers'
                            );

                            if ($table instanceof AMQPTable) {
                                $headers = $table->getNativeData();
                            }
                        }

                        $body = $message->body;

                        $preview = substr($body, 0, 8192);

                        $encoding = 'utf-8';

                        if (!mb_check_encoding($preview, 'UTF-8')) {
                            $preview = base64_encode($preview);

                            $encoding = 'base64';
                        }

                        $messages[] = [
                            'message_id' => $message->has('message_id')
                                ? $message->get('message_id')
                                : null,

                            'correlation_id' =>
                                $message->has('correlation_id')
                                    ? $message->get('correlation_id')
                                    : null,

                            'routing_key' => $message->getRoutingKey(),

                            'priority' => $message->has('priority')
                                ? $message->get('priority')
                                : 0,

                            'content_type' =>
                                $message->has('content_type')
                                    ? $message->get('content_type')
                                    : null,

                            'headers' => $headers,

                            'body' => $preview,

                            'body_encoding' => $encoding,

                            'body_size' => strlen($body),

                            'preview_limited' => strlen($body) > 8192,
                        ];
                    }

                } finally {
                    foreach ($deliveries as $delivery) {
                        $delivery->nack(false, true);
                    }
                }

                return [
                    'queue' => $queue,
                    'inspected' => count($messages),
                    'requeued' => true,
                    'messages' => $messages,
                ];
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate lab resource name
    |--------------------------------------------------------------------------
    */

    private function validateLabResourceName(string $name): void
    {
        if (
            strlen($name) > 255 ||
            !preg_match(
                '/^eventflow\.lab\.[a-z0-9][a-z0-9._-]*$/',
                $name
            )
        ) {
            throw new InvalidArgumentException(
                'Resource name must start with eventflow.lab.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validate header matching conditions
    |--------------------------------------------------------------------------
    */

    private function validateHeaderBindings(array $headers): void
    {
        $match = $headers['x-match'] ?? null;

        if (!in_array($match, ['all', 'any'], true)) {
            throw new InvalidArgumentException(
                'Header matching mode must be all or any.'
            );
        }

        $conditions = $headers;

        unset($conditions['x-match']);

        if (
            count($conditions) === 0 ||
            count($conditions) > 10
        ) {
            throw new InvalidArgumentException(
                'Provide between 1 and 10 header conditions.'
            );
        }

        foreach ($conditions as $key => $value) {
            if (
                !is_string($key) ||
                !preg_match('/^[a-zA-Z0-9._-]+$/', $key) ||
                str_starts_with($key, 'x-') ||
                !is_scalar($value)
            ) {
                throw new InvalidArgumentException(
                    'Invalid header binding condition.'
                );
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Format queue for frontend consumption
    |--------------------------------------------------------------------------
    */

    private function formatQueue(array $queue): array
    {
        $name = $queue['name'] ?? '';

        $arguments = $queue['arguments'] ?? [];

        return [
            'name' => $name,

            'vhost' => $queue['vhost'] ?? config('rabbitmq.vhost'),

            'type' => $queue['type'] ?? 'unknown',

            'state' => $queue['state'] ?? 'unknown',

            'durable' => (bool) ($queue['durable'] ?? false),

            'auto_delete' => (bool) ($queue['auto_delete'] ?? false),

            'exclusive' => (bool) ($queue['exclusive'] ?? false),

            'is_lab_resource' => str_starts_with(
                $name,
                'eventflow.lab.'
            ),

            'messages' => $queue['messages'] ?? null,

            'messages_ready' => $queue['messages_ready'] ?? null,

            'messages_unacknowledged' =>
                $queue['messages_unacknowledged'] ?? null,

            'consumers' => $queue['consumers'] ?? null,

            'memory_bytes' => $queue['memory'] ?? null,

            'message_bytes' => $queue['message_bytes'] ?? null,

            'arguments' => $arguments,

            'message_ttl' => $arguments['x-message-ttl'] ?? null,

            'max_priority' => $arguments['x-max-priority'] ?? null,

            'dead_letter_exchange' =>
                $arguments['x-dead-letter-exchange'] ?? null,

            'message_stats' => [
                'publish' => data_get(
                    $queue,
                    'message_stats.publish'
                ),

                'deliver' => data_get(
                    $queue,
                    'message_stats.deliver_get'
                ),

                'ack' => data_get(
                    $queue,
                    'message_stats.ack'
                ),

                'publish_rate' => data_get(
                    $queue,
                    'message_stats.publish_details.rate'
                ),

                'deliver_rate' => data_get(
                    $queue,
                    'message_stats.deliver_get_details.rate'
                ),

                'ack_rate' => data_get(
                    $queue,
                    'message_stats.ack_details.rate'
                ),
            ],
        ];
    }
}
