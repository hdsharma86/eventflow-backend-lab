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
| Consumer configuration
|--------------------------------------------------------------------------
*/

$exchange = 'eventflow.retry';
$queue = 'eventflow.retry.tasks';

$workerId = gethostname() . '-' . getmypid();

$processingDelay = max(
    0,
    (int) ($_ENV['RABBITMQ_PROCESSING_DELAY'] ?? 5)
);

$retryDelays = [
    1 => 'retry.5s',
    2 => 'retry.15s',
    3 => 'retry.30s',
];

$maxRetries = count($retryDelays);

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

/*
|--------------------------------------------------------------------------
| Separate consumer and publisher channels
|--------------------------------------------------------------------------
*/

$consumerChannel = $connection->channel();
$publisherChannel = $connection->channel();

$publisherChannel->confirm_select();

$consumerChannel->basic_qos(
    0,
    1,
    false
);

/*
|--------------------------------------------------------------------------
| Retry publishing helper
|--------------------------------------------------------------------------
*/

$publishRetry = function (
    array $payload,
    string $routingKey
) use (
    $publisherChannel,
    $exchange
): void {
    $confirmed = false;
    $rejected = false;
    $returned = false;

    $publisherChannel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed = true;
        }
    );

    $publisherChannel->set_nack_handler(
        function (AMQPMessage $message) use (&$rejected): void {
            $rejected = true;
        }
    );

    $publisherChannel->set_return_listener(
        function (
            $replyCode,
            $replyText,
            $exchange,
            $routingKey,
            AMQPMessage $message
        ) use (&$returned): void {
            $returned = true;
        }
    );

    $retryMessage = new AMQPMessage(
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

    $publisherChannel->basic_publish(
        $retryMessage,
        $exchange,
        $routingKey,
        true
    );

    $publisherChannel->wait_for_pending_acks_returns(5);

    if (!$confirmed || $rejected || $returned) {
        throw new RuntimeException(
            'Retry publication could not be confirmed.'
        );
    }

    echo "[BROKER ACK] Retry publication confirmed.\n";
};

/*
|--------------------------------------------------------------------------
| Consumer callback
|--------------------------------------------------------------------------
*/

$callback = function (AMQPMessage $message) use (
    $workerId,
    $processingDelay,
    $retryDelays,
    $maxRetries,
    $publishRetry
): void {
    /*
    |--------------------------------------------------------------------------
    | Decode and validate message
    |--------------------------------------------------------------------------
    */

    try {
        $payload = json_decode(
            $message->body,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (
            !is_array($payload) ||
            !isset(
                $payload['event_id'],
                $payload['correlation_id'],
                $payload['retry']['count'],
                $payload['data']['task_id'],
                $payload['data']['fail_until']
            )
        ) {
            throw new RuntimeException('Invalid retry payload.');
        }

        $retryCount = $payload['retry']['count'];
        $failUntil = $payload['data']['fail_until'];

        if (
            !is_int($retryCount) ||
            !is_int($failUntil) ||
            $retryCount < 0 ||
            $retryCount > $maxRetries ||
            $failUntil < 0
        ) {
            throw new RuntimeException('Invalid retry configuration.');
        }

    } catch (Throwable $exception) {
        echo "[INVALID] {$exception->getMessage()}\n";
        echo "[DLQ] Rejecting invalid message.\n";

        $message->nack(false, false);

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Display task information
    |--------------------------------------------------------------------------
    */

    $taskId = $payload['data']['task_id'];
    $attempt = $retryCount + 1;

    echo "========================================\n";
    echo "[RECEIVED] Task #{$taskId}\n";
    echo "Worker: {$workerId}\n";
    echo "Attempt: {$attempt}\n";
    echo "Retry Count: {$retryCount}/{$maxRetries}\n";

    /*
    |--------------------------------------------------------------------------
    | Simulate business processing
    |--------------------------------------------------------------------------
    */

    echo "[PROCESSING] Executing task...\n";

    sleep($processingDelay);

    /*
    |--------------------------------------------------------------------------
    | Successful processing
    |--------------------------------------------------------------------------
    */

    if ($retryCount >= $failUntil) {
        echo "[SUCCESS] Task completed successfully.\n";

        $message->ack();

        echo "[ACK] Original delivery acknowledged.\n\n";

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Handle processing failure
    |--------------------------------------------------------------------------
    */

    echo "[FAILED] Simulated temporary failure.\n";

    /*
    |--------------------------------------------------------------------------
    | Check maximum retries
    |--------------------------------------------------------------------------
    */

    if ($retryCount >= $maxRetries) {
        echo "[EXHAUSTED] Maximum retries reached.\n";
        echo "[DLQ] Rejecting task to permanent DLQ.\n\n";

        $message->nack(false, false);

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Prepare retry payload
    |--------------------------------------------------------------------------
    */

    $nextRetry = $retryCount + 1;

    $payload['retry']['count'] = $nextRetry;
    $payload['retry']['max_retries'] = $maxRetries;
    $payload['retry']['last_error'] = 'Simulated temporary failure';
    $payload['retry']['last_failed_at'] = date(DATE_ATOM);

    $retryRoutingKey = $retryDelays[$nextRetry];

    echo "[RETRY] Scheduling retry #{$nextRetry}\n";
    echo "Retry Routing Key: {$retryRoutingKey}\n";

    /*
    |--------------------------------------------------------------------------
    | Publish retry before acknowledging original delivery
    |--------------------------------------------------------------------------
    */

    try {
        $publishRetry(
            $payload,
            $retryRoutingKey
        );

    } catch (Throwable $exception) {
        echo "[ERROR] {$exception->getMessage()}\n";
        echo "[RECOVERY] Original delivery remains unacknowledged.\n";

        /*
         * Stop this worker.
         * Closing the channel/connection allows RabbitMQ
         * to requeue the unacknowledged original delivery.
         */

        throw new RuntimeException(
            'Unable to schedule retry safely.',
            0,
            $exception
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Acknowledge original delivery
    |--------------------------------------------------------------------------
    */

    $message->ack();

    echo "[ACK] Original delivery acknowledged.\n";
    echo "[WAITING] Task moved to delayed retry queue.\n\n";
};

/*
|--------------------------------------------------------------------------
| Start consumer
|--------------------------------------------------------------------------
*/

try {
    echo "========================================\n";
    echo "EventFlow Automatic Retry Consumer\n";
    echo "========================================\n";
    echo "Worker ID: {$workerId}\n";
    echo "Queue: {$queue}\n";
    echo "Maximum Retries: {$maxRetries}\n";
    echo "Waiting for tasks...\n\n";

    $consumerChannel->basic_consume(
        $queue,
        '',
        false,
        false,
        false,
        false,
        $callback
    );

    while ($consumerChannel->is_consuming()) {
        $consumerChannel->wait();
    }

} finally {
    try {
        if ($consumerChannel->is_open()) {
            $consumerChannel->close();
        }
    } finally {
        try {
            if ($publisherChannel->is_open()) {
                $publisherChannel->close();
            }
        } finally {
            $connection->close();
        }
    }
}
