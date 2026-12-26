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

$exchange = 'eventflow.topic';

$routingKey = $argv[1] ?? 'order.created';
$entityId = (int) ($argv[2] ?? 1001);

if (!preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)*$/', $routingKey)) {
    echo "Invalid routing key.\n";

    exit(1);
}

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
    | Extract event information
    |--------------------------------------------------------------------------
    */

    $segments = explode('.', $routingKey);

    $category = $segments[0];

    $action = count($segments) > 1
        ? $segments[count($segments) - 1]
        : 'unknown';

    /*
    |--------------------------------------------------------------------------
    | Prepare event payload
    |--------------------------------------------------------------------------
    */

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => $routingKey,
        'category' => $category,
        'action' => $action,
        'source' => 'eventflow-laravel',
        'correlation_id' => $category . '-' . $entityId,

        'data' => [
            'entity_id' => $entityId,
            'status' => $action,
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
    | Publish event
    |--------------------------------------------------------------------------
    */

    $channel->basic_publish(
        $message,
        $exchange,
        $routingKey
    );

    echo "========================================\n";
    echo "[PUBLISHED] Event submitted\n";
    echo "Exchange: {$exchange}\n";
    echo "Exchange Type: topic\n";
    echo "Routing Key: {$routingKey}\n";
    echo "Category: {$category}\n";
    echo "Action: {$action}\n";
    echo "Entity ID: {$entityId}\n";
    echo "========================================\n";

    echo json_encode(
        $payload,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;

} finally {
    $channel->close();
    $connection->close();
}
