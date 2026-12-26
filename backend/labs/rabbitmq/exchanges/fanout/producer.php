<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

/*
|--------------------------------------------------------------------------
| Load environment variables
|--------------------------------------------------------------------------
*/

$dotenv = Dotenv::createImmutable(dirname(__DIR__, 4));
$dotenv->safeLoad();

/*
|--------------------------------------------------------------------------
| Producer configuration
|--------------------------------------------------------------------------
*/

$orderId = (int) ($argv[1] ?? 1001);

$exchange = 'eventflow.fanout';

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
    | Prepare event payload
    |--------------------------------------------------------------------------
    */

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => 'order.created',
        'source' => 'eventflow-laravel',
        'correlation_id' => 'order-' . $orderId,

        'data' => [
            'order_id' => $orderId,
            'customer_name' => 'Demo Customer',
            'customer_email' => 'customer@example.com',
            'product_id' => 101,
            'quantity' => 2,
            'total' => 2500,
            'currency' => 'INR',
        ],

        'created_at' => date(DATE_ATOM),
    ];

    /*
    |--------------------------------------------------------------------------
    | Create persistent message
    |--------------------------------------------------------------------------
    */

    $message = new AMQPMessage(
        json_encode(
            $payload,
            JSON_THROW_ON_ERROR
        ),
        [
            'content_type' => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'message_id' => $payload['event_id'],
            'correlation_id' => $payload['correlation_id'],
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Publish message to fanout exchange
    |--------------------------------------------------------------------------
    */

    $channel->basic_publish(
        $message,
        $exchange,
        ''
    );

    echo "========================================\n";
    echo "[PUBLISHED] Order event submitted\n";
    echo "Exchange: {$exchange}\n";
    echo "Exchange Type: fanout\n";
    echo "Event: order.created\n";
    echo "Order ID: {$orderId}\n";
    echo "========================================\n";

    echo json_encode(
        $payload,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;

} finally {
    $channel->close();
    $connection->close();
}
