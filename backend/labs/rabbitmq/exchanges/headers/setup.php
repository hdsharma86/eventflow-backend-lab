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
    | Declare headers exchange
    |--------------------------------------------------------------------------
    */

    $exchange = 'eventflow.headers';

    $channel->exchange_declare(
        $exchange,
        'headers',
        false,
        true,
        false
    );

    echo "[OK] Exchange created: {$exchange}\n";

    /*
    |--------------------------------------------------------------------------
    | Define queues and header matching conditions
    |--------------------------------------------------------------------------
    */

    $bindings = [
        'eventflow.headers.finance' => [
            'x-match' => 'all',
            'department' => 'finance',
            'priority' => 'high',
        ],

        'eventflow.headers.operations' => [
            'x-match' => 'any',
            'department' => 'operations',
            'priority' => 'high',
        ],

        'eventflow.headers.regional' => [
            'x-match' => 'all',
            'region' => 'india',
        ],
    ];

    /*
    |--------------------------------------------------------------------------
    | Declare queues and create header bindings
    |--------------------------------------------------------------------------
    */

    foreach ($bindings as $queue => $headers) {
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
            '',
            false,
            new AMQPTable($headers)
        );

        echo "[OK] Header binding created: {$queue}\n";

        echo json_encode(
            $headers,
            JSON_PRETTY_PRINT
        ) . PHP_EOL;
    }

    echo "\nHeaders exchange setup completed successfully.\n";

} finally {
    $channel->close();
    $connection->close();
}
