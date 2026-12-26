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
    | Declare topic exchange
    |--------------------------------------------------------------------------
    */

    $exchange = 'eventflow.topic';

    $channel->exchange_declare(
        $exchange,
        'topic',
        false,
        true,
        false
    );

    echo "[OK] Exchange created: {$exchange}\n";

    /*
    |--------------------------------------------------------------------------
    | Queue and binding pattern definitions
    |--------------------------------------------------------------------------
    */

    $bindings = [
        'eventflow.topic.orders' => 'order.*',
        'eventflow.topic.payments' => 'payment.*',
        'eventflow.topic.audit' => '#',
        'eventflow.topic.failures' => '*.failed',
    ];

    /*
    |--------------------------------------------------------------------------
    | Declare queues and create bindings
    |--------------------------------------------------------------------------
    */

    foreach ($bindings as $queue => $pattern) {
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
            $pattern
        );

        echo "[OK] Binding: {$pattern} => {$queue}\n";
    }

    echo "\nTopic exchange setup completed successfully.\n";

} finally {
    $channel->close();
    $connection->close();
}
