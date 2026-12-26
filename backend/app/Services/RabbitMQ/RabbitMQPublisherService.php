<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

class RabbitMQPublisherService
{
    /*
    |--------------------------------------------------------------------------
    | Dependency injection
    |--------------------------------------------------------------------------
    */

    public function __construct(
        private readonly RabbitMQConnectionFactory $connectionFactory
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Publish a message
    |--------------------------------------------------------------------------
    */

    public function publish(
        string $exchange,
        string $routingKey,
        array $payload,
        array $options = []
    ): array {
        $this->validateDestination(
            $exchange,
            $routingKey
        );

        $headers = $options['headers'] ?? [];
        $priority = $options['priority'] ?? 0;
        $ttl = $options['ttl'] ?? null;

        $persistent = $options['persistent']
            ?? config('rabbitmq.publisher.persistent', true);

        $messageId = $options['message_id']
            ?? (string) Str::uuid();

        $correlationId = $options['correlation_id']
            ?? (string) Str::uuid();

        /*
        |--------------------------------------------------------------------------
        | Validate message options
        |--------------------------------------------------------------------------
        */

        $this->validateOptions(
            $headers,
            $priority,
            $ttl,
            $persistent,
            $messageId,
            $correlationId
        );

        /*
        |--------------------------------------------------------------------------
        | Encode message payload
        |--------------------------------------------------------------------------
        */

        $body = json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );

        if (strlen($body) > 65536) {
            throw new InvalidArgumentException(
                'Lab message payload cannot exceed 64 KB.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Build AMQP message properties
        |--------------------------------------------------------------------------
        */

        $properties = [
            'content_type' => 'application/json',

            'delivery_mode' => $persistent
                ? AMQPMessage::DELIVERY_MODE_PERSISTENT
                : AMQPMessage::DELIVERY_MODE_NON_PERSISTENT,

            'message_id' => $messageId,

            'correlation_id' => $correlationId,

            'priority' => $priority,
        ];

        if ($ttl !== null) {
            $properties['expiration'] = (string) $ttl;
        }

        if ($headers !== []) {
            $properties['application_headers'] = new AMQPTable(
                $headers
            );
        }

        $message = new AMQPMessage(
            $body,
            $properties
        );

        /*
        |--------------------------------------------------------------------------
        | Execute publishing operation
        |--------------------------------------------------------------------------
        */

        return $this->connectionFactory->withChannel(
            function (AMQPChannel $channel) use (
                $message,
                $exchange,
                $routingKey,
                $messageId,
                $correlationId,
                $persistent,
                $priority,
                $ttl,
                $body
            ): array {
                $confirmed = false;
                $rejected = false;
                $returned = false;

                $returnDetails = null;
                $timedOut = false;

                /*
                |--------------------------------------------------------------------------
                | Enable publisher confirmations
                |--------------------------------------------------------------------------
                */

                $channel->confirm_select();

                $channel->set_ack_handler(
                    function (AMQPMessage $message) use (
                        &$confirmed
                    ): void {
                        $confirmed = true;
                    }
                );

                $channel->set_nack_handler(
                    function (AMQPMessage $message) use (
                        &$rejected
                    ): void {
                        $rejected = true;
                    }
                );

                /*
                |--------------------------------------------------------------------------
                | Handle unroutable messages
                |--------------------------------------------------------------------------
                */

                $channel->set_return_listener(
                    function (
                        $replyCode,
                        $replyText,
                        $exchange,
                        $routingKey,
                        AMQPMessage $message
                    ) use (
                        &$returned,
                        &$returnDetails
                    ): void {
                        $returned = true;

                        $returnDetails = [
                            'code' => $replyCode,
                            'message' => $replyText,
                            'exchange' => $exchange,
                            'routing_key' => $routingKey,
                        ];
                    }
                );

                /*
                |--------------------------------------------------------------------------
                | Publish message
                |--------------------------------------------------------------------------
                */

                $startedAt = hrtime(true);

                try {
                    $channel->basic_publish(
                        $message,
                        $exchange,
                        $routingKey,
                        true
                    );

                    $channel->wait_for_pending_acks_returns(
                        (float) config(
                            'rabbitmq.publisher.confirmation_timeout',
                            5
                        )
                    );

                } catch (AMQPTimeoutException $exception) {
                    $timedOut = true;
                }

                /*
                |--------------------------------------------------------------------------
                | Determine publication result
                |--------------------------------------------------------------------------
                */

                $status = match (true) {
                    $returned => 'unroutable',
                    $rejected => 'rejected',
                    $confirmed => 'routed',
                    default => 'unknown',
                };

                return [
                    'success' => $status === 'routed',

                    'status' => $status,

                    'message_id' => $messageId,

                    'correlation_id' => $correlationId,

                    'exchange' => $exchange,

                    'routing_key' => $routingKey,

                    'confirmed' => $confirmed,

                    'rejected' => $rejected,

                    'returned' => $returned,

                    'timed_out' => $timedOut,

                    'mandatory' => true,

                    'persistent' => $persistent,

                    'priority' => $priority,

                    'ttl' => $ttl,

                    'size_bytes' => strlen($body),

                    'return_details' => $returnDetails,

                    'latency_ms' => round(
                        (hrtime(true) - $startedAt) / 1_000_000,
                        3
                    ),

                    'published_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Publish directly to a lab queue
    |--------------------------------------------------------------------------
    */

    public function publishToQueue(
        string $queue,
        array $payload,
        array $options = []
    ): array {
        return $this->publish(
            '',
            $queue,
            $payload,
            $options
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate message destination
    |--------------------------------------------------------------------------
    */

    private function validateDestination(
        string $exchange,
        string $routingKey
    ): void {
        /*
         * When using the default exchange, the routing key
         * identifies the destination queue.
         */

        $destination = $exchange === ''
            ? $routingKey
            : $exchange;

        if (
            strlen($destination) > 255 ||
            !preg_match(
                '/^eventflow\.lab\.[a-z0-9][a-z0-9._-]*$/',
                $destination
            )
        ) {
            throw new InvalidArgumentException(
                'Publishing is restricted to eventflow.lab. resources.'
            );
        }

        if (strlen($routingKey) > 255) {
            throw new InvalidArgumentException(
                'Routing key is too long.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validate publishing options
    |--------------------------------------------------------------------------
    */

    private function validateOptions(
        mixed $headers,
        mixed $priority,
        mixed $ttl,
        mixed $persistent,
        mixed $messageId,
        mixed $correlationId
    ): void {
        if (!is_array($headers) || count($headers) > 10) {
            throw new InvalidArgumentException(
                'Provide a maximum of 10 message headers.'
            );
        }

        foreach ($headers as $key => $value) {
            if (
                !is_string($key) ||
                !preg_match('/^[a-zA-Z0-9._-]+$/', $key) ||
                str_starts_with($key, 'x-') ||
                !is_scalar($value) ||
                strlen((string) $value) > 1024
            ) {
                throw new InvalidArgumentException(
                    'Invalid application header.'
                );
            }
        }

        if (
            !is_int($priority) ||
            $priority < 0 ||
            $priority > 5
        ) {
            throw new InvalidArgumentException(
                'Priority must be between 0 and 5.'
            );
        }

        if (
            $ttl !== null &&
            (!is_int($ttl) || $ttl < 0 || $ttl > 86400000)
        ) {
            throw new InvalidArgumentException(
                'TTL must be between 0 and 86400000 ms.'
            );
        }

        if (!is_bool($persistent)) {
            throw new InvalidArgumentException(
                'Persistent must be a boolean.'
            );
        }

        foreach ([$messageId, $correlationId] as $id) {
            if (
                !is_string($id) ||
                $id === '' ||
                strlen($id) > 255
            ) {
                throw new InvalidArgumentException(
                    'Invalid message or correlation ID.'
                );
            }
        }
    }
}
