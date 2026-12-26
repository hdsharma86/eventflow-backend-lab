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
| Read command-line arguments
|--------------------------------------------------------------------------
*/

$routingKey = $argv[1] ?? 'order.created';
$orderId = (int) ($argv[2] ?? 1001);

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

    $exchange = 'eventflow.direct';

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => $routingKey,
        'order_id' => $orderId,
        'source' => 'eventflow-laravel',
        'correlation_id' => 'order-' . $orderId,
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
    | Publish message
    |--------------------------------------------------------------------------
    */

    $channel->basic_publish(
        $message,
        $exchange,
        $routingKey
    );

    echo "[PUBLISHED] Message submitted\n";
    echo "Exchange: {$exchange}\n";
    echo "Routing Key: {$routingKey}\n";
    echo "Order ID: {$orderId}\n";
    echo "Payload: {$message->body}\n";

} finally {
    $channel->close();
    $connection->close();
}
