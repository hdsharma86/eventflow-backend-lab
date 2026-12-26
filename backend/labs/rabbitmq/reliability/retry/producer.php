<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Exception\AMQPTimeoutException;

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

$exchange = 'eventflow.retry';
$routingKey = 'task.process';

$taskId = (int) ($argv[1] ?? 1001);
$failUntil = max(0, (int) ($argv[2] ?? 2));

$maxRetries = 3;

$confirmed = false;
$rejected = false;
$returned = false;
$exitCode = 1;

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
    | Publisher confirmations
    |--------------------------------------------------------------------------
    */

    $channel->confirm_select();

    $channel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed = true;

            echo "[BROKER ACK] Publication confirmed.\n";
        }
    );

    $channel->set_nack_handler(
        function (AMQPMessage $message) use (&$rejected): void {
            $rejected = true;

            echo "[BROKER NACK] Publication rejected.\n";
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Handle returned messages
    |--------------------------------------------------------------------------
    */

    $channel->set_return_listener(
        function (
            $replyCode,
            $replyText,
            $exchange,
            $routingKey,
            AMQPMessage $message
        ) use (&$returned): void {
            $returned = true;

            echo "[RETURNED] {$replyCode}: {$replyText}\n";
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Prepare task payload
    |--------------------------------------------------------------------------
    */

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => 'task.created',
        'source' => 'eventflow-laravel',
        'correlation_id' => 'task-' . $taskId,

        'retry' => [
            'count' => 0,
            'max_retries' => $maxRetries,
        ],

        'data' => [
            'task_id' => $taskId,
            'fail_until' => $failUntil,
            'description' => 'Automatic retry test task',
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
    | Publish task
    |--------------------------------------------------------------------------
    */

    $startedAt = hrtime(true);

    $channel->basic_publish(
        $message,
        $exchange,
        $routingKey,
        true
    );

    $channel->wait_for_pending_acks_returns(5);

    $latency = round(
        (hrtime(true) - $startedAt) / 1_000_000,
        3
    );

    echo "\n========================================\n";
    echo "EventFlow Retry Producer\n";
    echo "========================================\n";
    echo "Task ID: {$taskId}\n";
    echo "Simulated Failures: {$failUntil}\n";
    echo "Maximum Retries: {$maxRetries}\n";
    echo "Maximum Attempts: " . ($maxRetries + 1) . "\n";
    echo "Exchange: {$exchange}\n";
    echo "Routing Key: {$routingKey}\n";
    echo "Confirmation Latency: {$latency} ms\n";

    if ($returned) {
        echo "[FAILED] Message was not routed.\n";

    } elseif ($rejected) {
        echo "[FAILED] Broker rejected the publication.\n";

    } elseif ($confirmed) {
        echo "[SUCCESS] Task published and routed successfully.\n";

        $exitCode = 0;

    } else {
        echo "[UNKNOWN] Publication outcome not confirmed.\n";
    }

    echo "========================================\n";

} catch (AMQPTimeoutException $exception) {
    echo "[TIMEOUT] Publication outcome is unknown.\n";

} catch (Throwable $exception) {
    echo "[ERROR] {$exception->getMessage()}\n";

} finally {
    try {
        if ($channel->is_open()) {
            $channel->close();
        }
    } finally {
        $connection->close();
    }
}

exit($exitCode);
