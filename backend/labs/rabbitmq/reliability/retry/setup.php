<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Wire\AMQPTable;

/*
|--------------------------------------------------------------------------
| Load environment variables
|--------------------------------------------------------------------------
*/

$dotenv = Dotenv::createImmutable(dirname(__DIR__, 4));
$dotenv->safeLoad();

/*
|--------------------------------------------------------------------------
| RabbitMQ connection
|--------------------------------------------------------------------------
*/

$connection = new AMQPStreamConnection(
    $_ENV['RABBITMQ_HOST'] ?? 'rabbitmq',
    (int) ($_ENV['RABBITMQ_PORT'] ?? 5672),
    $_ENV['RABBITMQ_USER'],
    $_ENV['RABBITMQ_PASSWORD'],
    $_ENV['RABBITMQ_VHOST'] ?? '/'
);

$channel = $connection->channel();

try {
    /*
    |--------------------------------------------------------------------------
    | Resource definitions
    |--------------------------------------------------------------------------
    */

    $exchange = 'eventflow.retry';

    $mainQueue = 'eventflow.retry.tasks';
    $deadLetterQueue = 'eventflow.retry.dlq';

    /*
    |--------------------------------------------------------------------------
    | Declare exchange
    |--------------------------------------------------------------------------
    */

    $channel->exchange_declare(
        $exchange,
        'direct',
        false,
        true,
        false
    );

    echo "[OK] Exchange created: {$exchange}\n";

    /*
    |--------------------------------------------------------------------------
    | Declare permanent dead-letter queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $deadLetterQueue,
        false,
        true,
        false,
        false
    );

    $channel->queue_bind(
        $deadLetterQueue,
        $exchange,
        'task.failed'
    );

    echo "[OK] Dead-letter queue: {$deadLetterQueue}\n";

    /*
    |--------------------------------------------------------------------------
    | Declare main processing queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $mainQueue,
        false,
        true,
        false,
        false,
        false,
        new AMQPTable([
            'x-dead-letter-exchange' => $exchange,
            'x-dead-letter-routing-key' => 'task.failed',
        ])
    );

    $channel->queue_bind(
        $mainQueue,
        $exchange,
        'task.process'
    );

    echo "[OK] Processing queue: {$mainQueue}\n";

    /*
    |--------------------------------------------------------------------------
    | Retry queue definitions
    |--------------------------------------------------------------------------
    */

    $retryQueues = [
        [
            'name' => 'eventflow.retry.5s',
            'routing_key' => 'retry.5s',
            'ttl' => 5000,
        ],
        [
            'name' => 'eventflow.retry.15s',
            'routing_key' => 'retry.15s',
            'ttl' => 15000,
        ],
        [
            'name' => 'eventflow.retry.30s',
            'routing_key' => 'retry.30s',
            'ttl' => 30000,
        ],
    ];

    /*
    |--------------------------------------------------------------------------
    | Declare delayed retry queues
    |--------------------------------------------------------------------------
    */

    foreach ($retryQueues as $retryQueue) {
        $channel->queue_declare(
            $retryQueue['name'],
            false,
            true,
            false,
            false,
            false,
            new AMQPTable([
                'x-message-ttl' => $retryQueue['ttl'],
                'x-dead-letter-exchange' => $exchange,
                'x-dead-letter-routing-key' => 'task.process',
            ])
        );

        $channel->queue_bind(
            $retryQueue['name'],
            $exchange,
            $retryQueue['routing_key']
        );

        echo "[OK] Retry queue: {$retryQueue['name']}\n";
        echo "     TTL: {$retryQueue['ttl']} ms\n";
        echo "     Routing Key: {$retryQueue['routing_key']}\n";
    }

    echo "\n========================================\n";
    echo "Retry infrastructure ready.\n";
    echo "========================================\n";

} finally {
    $channel->close();
    $connection->close();
}
