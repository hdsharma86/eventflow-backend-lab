<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use PhpAmqpLib\Connection\AMQPStreamConnection;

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
    | Declare fanout exchange
    |--------------------------------------------------------------------------
    */

    $exchange = 'eventflow.fanout';

    $channel->exchange_declare(
        $exchange,
        'fanout',
        false,
        true,
        false
    );

    echo "[OK] Exchange created: {$exchange}\n";

    /*
    |--------------------------------------------------------------------------
    | Define subscriber queues
    |--------------------------------------------------------------------------
    */

    $queues = [
        'eventflow.fanout.inventory',
        'eventflow.fanout.notifications',
        'eventflow.fanout.analytics',
    ];

    /*
    |--------------------------------------------------------------------------
    | Declare queues and bindings
    |--------------------------------------------------------------------------
    */

    foreach ($queues as $queue) {
        $channel->queue_declare(
            $queue,
            false,
            true,
            false,
            false
        );

        echo "[OK] Queue created: {$queue}\n";

        $channel->queue_bind(
            $queue,
            $exchange
        );

        echo "[OK] Queue bound to exchange: {$queue}\n";
    }

    echo "\nFanout exchange setup completed successfully.\n";

} finally {
    $channel->close();
    $connection->close();
}
