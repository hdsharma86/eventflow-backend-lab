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

$mode = strtolower($argv[1] ?? 'success');
$taskId = (int) ($argv[2] ?? 1001);

$exchange = 'eventflow.reliability';

$allowedModes = [
    'success',
    'fail',
    'expire',
];

if (!in_array($mode, $allowedModes, true)) {
    echo "Invalid mode.\n";
    echo "Available modes: success, fail, expire\n";

    exit(1);
}

$routingKey = $mode === 'expire'
    ? 'task.expire'
    : 'task.process';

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
    | Enable publisher confirmations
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
    | Handle unroutable messages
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
            echo "Routing Key: {$routingKey}\n";
        }
    );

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
            'mode' => $mode,
            'description' => 'Reliability lab test task',
            'simulate_failure' => $mode === 'fail',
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
    | Publish message
    |--------------------------------------------------------------------------
    */

    $startedAt = hrtime(true);

    $channel->basic_publish(
        $message,
        $exchange,
        $routingKey,
        true
    );

    echo "========================================\n";
    echo "EventFlow Reliability Producer\n";
    echo "========================================\n";
    echo "Task ID: {$taskId}\n";
    echo "Mode: {$mode}\n";
    echo "Exchange: {$exchange}\n";
    echo "Routing Key: {$routingKey}\n\n";

    /*
    |--------------------------------------------------------------------------
    | Wait for broker response
    |--------------------------------------------------------------------------
    */

    $channel->wait_for_pending_acks_returns(5);

    $latency = round(
        (hrtime(true) - $startedAt) / 1_000_000,
        3
    );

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

    echo "Confirmation latency: {$latency} ms\n";

    if ($exitCode === 0 && $mode === 'expire') {
        echo "[INFO] Message TTL is 10 seconds.\n";
        echo "[INFO] Observe the dead-letter queue after expiration.\n";
    }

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
