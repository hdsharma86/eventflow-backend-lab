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
    | Declare direct exchange
    |--------------------------------------------------------------------------
    */

    $exchange = 'eventflow.direct';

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
    | Queue and routing key definitions
    |--------------------------------------------------------------------------
    */

    $bindings = [
        'eventflow.direct.orders' => 'order.created',
        'eventflow.direct.payments' => 'payment.completed',
        'eventflow.direct.notifications' => 'notification.send',
    ];

    /*
    |--------------------------------------------------------------------------
    | Declare queues and create bindings
    |--------------------------------------------------------------------------
    */

    foreach ($bindings as $queue => $routingKey) {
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
            $exchange,
            $routingKey
        );

        echo "[OK] Binding created: {$routingKey} => {$queue}\n";
    }

    echo "\nDirect exchange setup completed successfully.\n";
} finally {
    $channel->close();
    $connection->close();
}
