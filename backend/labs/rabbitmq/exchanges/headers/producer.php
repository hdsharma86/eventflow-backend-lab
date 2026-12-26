<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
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
| Producer configuration
|--------------------------------------------------------------------------
*/

$exchange = 'eventflow.headers';

$department = strtolower($argv[1] ?? 'finance');
$priority = strtolower($argv[2] ?? 'high');
$region = strtolower($argv[3] ?? 'india');

$taskId = (int) ($argv[4] ?? 1001);

/*
|--------------------------------------------------------------------------
| Validate message attributes
|--------------------------------------------------------------------------
*/

$departments = ['finance', 'operations', 'sales'];
$priorities = ['low', 'normal', 'high'];
$regions = ['india', 'europe', 'usa'];

if (
    !in_array($department, $departments, true) ||
    !in_array($priority, $priorities, true) ||
    !in_array($region, $regions, true)
) {
    echo "Invalid message attributes.\n";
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
    | Prepare message headers
    |--------------------------------------------------------------------------
    */

    $headers = [
        'department' => $department,
        'priority' => $priority,
        'region' => $region,
    ];

    /*
    |--------------------------------------------------------------------------
    | Prepare event payload
    |--------------------------------------------------------------------------
    */

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => 'task.created',
        'source' => 'eventflow-laravel',
        'correlation_id' => 'task-' . $taskId,

        'data' => [
            'task_id' => $taskId,
            'description' => 'Process assigned business task',
        ],

        'created_at' => date(DATE_ATOM),
    ];

    /*
    |--------------------------------------------------------------------------
    | Create message with application headers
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
            'application_headers' => new AMQPTable($headers),
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Publish event to headers exchange
    |--------------------------------------------------------------------------
    */

    $channel->basic_publish(
        $message,
        $exchange,
        ''
    );

    echo "========================================\n";
    echo "[PUBLISHED] Task submitted\n";
    echo "Exchange: {$exchange}\n";
    echo "Exchange Type: headers\n";
    echo "Task ID: {$taskId}\n";
    echo "Department: {$department}\n";
    echo "Priority: {$priority}\n";
    echo "Region: {$region}\n";
    echo "========================================\n";

    echo "Message Headers:\n";

    echo json_encode(
        $headers,
        JSON_PRETTY_PRINT
    ) . PHP_EOL;

    echo "\nMessage Payload:\n";

    echo json_encode(
        $payload,
        JSON_PRETTY_PRINT
    ) . PHP_EOL;

} finally {
    $channel->close();
    $connection->close();
}
