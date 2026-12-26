<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

use Closure;
use InvalidArgumentException;
use PhpAmqpLib\Connection\AMQPStreamConnection;

class RabbitMQConnectionFactory
{
    /*
    |--------------------------------------------------------------------------
    | Create RabbitMQ connection
    |--------------------------------------------------------------------------
    */

    public function createConnection(): AMQPStreamConnection
    {
        $config = config('rabbitmq');

        if (
            empty($config['host']) ||
            empty($config['user']) ||
            !isset($config['password'])
        ) {
            throw new InvalidArgumentException(
                'RabbitMQ connection configuration is incomplete.'
            );
        }

        return new AMQPStreamConnection(
            host: $config['host'],
            port: (int) $config['port'],
            user: $config['user'],
            password: $config['password'],
            vhost: $config['vhost'],

            connection_timeout: (float) $config['connection_timeout'],

            read_write_timeout: (float) $config['read_write_timeout'],

            keepalive: true,

            heartbeat: (int) $config['heartbeat']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Execute an operation using a managed channel
    |--------------------------------------------------------------------------
    */

    public function withChannel(Closure $callback): mixed
    {
        $connection = $this->createConnection();

        $channel = null;

        try {
            $channel = $connection->channel();

            return $callback($channel);

        } finally {
            try {
                if ($channel !== null && $channel->is_open()) {
                    $channel->close();
                }
            } finally {
                $connection->close();
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Check RabbitMQ AMQP connectivity
    |--------------------------------------------------------------------------
    */

    public function ping(): array
    {
        $startedAt = hrtime(true);

        $this->withChannel(
            fn ($channel): bool => $channel->is_open()
        );

        return [
            'connected' => true,

            'host' => config('rabbitmq.host'),

            'port' => config('rabbitmq.port'),

            'vhost' => config('rabbitmq.vhost'),

            'latency_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),
        ];
    }
}
