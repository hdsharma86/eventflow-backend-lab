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

    $mainExchange = 'eventflow.reliability';
    $deadLetterExchange = 'eventflow.reliability.dlx';

    $taskQueue = 'eventflow.reliability.tasks';
    $expiringQueue = 'eventflow.reliability.expiring';
    $deadLetterQueue = 'eventflow.reliability.dlq';

    /*
    |--------------------------------------------------------------------------
    | Declare main exchange
    |--------------------------------------------------------------------------
    */

    $channel->exchange_declare(
        $mainExchange,
        'direct',
        false,
        true,
        false
    );

    echo "[OK] Main exchange created: {$mainExchange}\n";

    /*
    |--------------------------------------------------------------------------
    | Declare dead-letter exchange
    |--------------------------------------------------------------------------
    */

    $channel->exchange_declare(
        $deadLetterExchange,
        'direct',
        false,
        true,
        false
    );

    echo "[OK] Dead-letter exchange created: {$deadLetterExchange}\n";

    /*
    |--------------------------------------------------------------------------
    | Declare dead-letter queue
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
        $deadLetterExchange,
        'task.dead'
    );

    echo "[OK] Dead-letter queue created: {$deadLetterQueue}\n";

    /*
    |--------------------------------------------------------------------------
    | Declare main processing queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $taskQueue,
        false,
        true,
        false,
        false,
        false,
        new AMQPTable([
            'x-dead-letter-exchange' => $deadLetterExchange,
            'x-dead-letter-routing-key' => 'task.dead',
        ])
    );

    $channel->queue_bind(
        $taskQueue,
        $mainExchange,
        'task.process'
    );

    echo "[OK] Processing queue created: {$taskQueue}\n";

    /*
    |--------------------------------------------------------------------------
    | Declare expiring message queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $expiringQueue,
        false,
        true,
        false,
        false,
        false,
        new AMQPTable([
            'x-message-ttl' => 10000,
            'x-dead-letter-exchange' => $deadLetterExchange,
            'x-dead-letter-routing-key' => 'task.dead',
        ])
    );

    $channel->queue_bind(
        $expiringQueue,
        $mainExchange,
        'task.expire'
    );

    echo "[OK] Expiring queue created: {$expiringQueue}\n";
    echo "[OK] Message TTL: 10000 milliseconds\n";

    /*
    |--------------------------------------------------------------------------
    | Setup completed
    |--------------------------------------------------------------------------
    */

    echo "\n========================================\n";
    echo "Dead-letter infrastructure ready.\n";
    echo "========================================\n";

} finally {
    $channel->close();
    $connection->close();
}
