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

$queue = 'eventflow.priority.tasks';

$tasks = [
    [
        'task_id' => 1001,
        'name' => 'Generate monthly report',
        'priority' => 1,
    ],
    [
        'task_id' => 1002,
        'name' => 'Send marketing email',
        'priority' => 2,
    ],
    [
        'task_id' => 1003,
        'name' => 'Send order confirmation',
        'priority' => 3,
    ],
    [
        'task_id' => 1004,
        'name' => 'Verify payment',
        'priority' => 4,
    ],
    [
        'task_id' => 1005,
        'name' => 'Send security alert',
        'priority' => 5,
    ],
];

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
    | Declare priority queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $queue,
        false,
        true,
        false,
        false,
        false,
        new AMQPTable([
            'x-queue-type' => 'classic',
            'x-max-priority' => 5,
        ])
    );

    echo "[OK] Priority queue created.\n";
    echo "Queue: {$queue}\n";
    echo "Maximum Priority: 5\n\n";

    /*
    |--------------------------------------------------------------------------
    | Publisher confirmations
    |--------------------------------------------------------------------------
    */

    $channel->confirm_select();

    $confirmed = 0;
    $rejected = 0;
    $returned = 0;

    $channel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed++;
        }
    );

    $channel->set_nack_handler(
        function (AMQPMessage $message) use (&$rejected): void {
            $rejected++;
        }
    );

    $channel->set_return_listener(
        function (
            $replyCode,
            $replyText,
            $exchange,
            $routingKey,
            AMQPMessage $message
        ) use (&$returned): void {
            $returned++;
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Publish tasks from low to high priority
    |--------------------------------------------------------------------------
    */

    foreach ($tasks as $task) {
        $eventId = bin2hex(random_bytes(16));

        $payload = [
            'event_id' => $eventId,
            'event' => 'task.created',
            'correlation_id' => 'task-' . $task['task_id'],
            'data' => $task,
            'created_at' => date(DATE_ATOM),
        ];

        $message = new AMQPMessage(
            json_encode(
                $payload,
                JSON_THROW_ON_ERROR
            ),
            [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id' => $eventId,
                'correlation_id' => $payload['correlation_id'],
                'priority' => $task['priority'],
            ]
        );

        $channel->basic_publish(
            $message,
            '',
            $queue,
            true
        );

        echo "[PUBLISHED] {$task['name']}\n";
        echo "Task ID: {$task['task_id']}\n";
        echo "Priority: {$task['priority']}\n\n";
    }

    $channel->wait_for_pending_acks_returns(5);

    echo "========================================\n";
    echo "Total tasks: " . count($tasks) . "\n";
    echo "Confirmed: {$confirmed}\n";
    echo "Rejected: {$rejected}\n";
    echo "Returned: {$returned}\n";
    echo "========================================\n";

    if (
        $confirmed !== count($tasks) ||
        $rejected > 0 ||
        $returned > 0
    ) {
        throw new RuntimeException(
            'Not all tasks were published successfully.'
        );
    }

} finally {
    try {
        if ($channel->is_open()) {
            $channel->close();
        }
    } finally {
        $connection->close();
    }
}
