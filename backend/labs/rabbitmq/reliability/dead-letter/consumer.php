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

$queue = 'eventflow.reliability.tasks';

$workerId = gethostname() . '-' . getmypid();

$prefetchCount = max(
    1,
    (int) ($_ENV['RABBITMQ_PREFETCH_COUNT'] ?? 1)
);

$processingDelay = max(
    0,
    (int) ($_ENV['RABBITMQ_PROCESSING_DELAY'] ?? 5)
);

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
    | Configure consumer prefetch
    |--------------------------------------------------------------------------
    */

    $channel->basic_qos(
        0,
        $prefetchCount,
        false
    );

    echo "========================================\n";
    echo "EventFlow Reliability Consumer\n";
    echo "========================================\n";
    echo "Worker ID: {$workerId}\n";
    echo "Queue: {$queue}\n";
    echo "Prefetch: {$prefetchCount}\n";
    echo "Processing Delay: {$processingDelay}s\n";
    echo "Waiting for tasks...\n";
    echo "========================================\n\n";

    /*
    |--------------------------------------------------------------------------
    | Message processing callback
    |--------------------------------------------------------------------------
    */

    $callback = function (AMQPMessage $message) use (
        $workerId,
        $processingDelay
    ): void {
        $startedAt = hrtime(true);

        try {
            /*
            |--------------------------------------------------------------------------
            | Decode and validate message
            |--------------------------------------------------------------------------
            */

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
                    $payload['data']['task_id'],
                    $payload['data']['mode'],
                    $payload['data']['simulate_failure']
                )
            ) {
                throw new RuntimeException('Invalid task payload.');
            }

            $data = $payload['data'];

            $taskId = $data['task_id'];
            $mode = $data['mode'];

            echo "[RECEIVED] Task #{$taskId}\n";
            echo "Worker: {$workerId}\n";
            echo "Mode: {$mode}\n";
            echo "Event ID: {$payload['event_id']}\n";

            /*
            |--------------------------------------------------------------------------
            | Simulate business processing
            |--------------------------------------------------------------------------
            */

            echo "[PROCESSING] Executing task...\n";

            sleep($processingDelay);

            /*
            |--------------------------------------------------------------------------
            | Simulate intentional failure
            |--------------------------------------------------------------------------
            */

            if ($data['simulate_failure'] === true) {
                throw new RuntimeException(
                    "Intentional processing failure for task #{$taskId}"
                );
            }

            echo "[COMPLETED] Task processed successfully.\n";

        } catch (Throwable $exception) {
            /*
            |--------------------------------------------------------------------------
            | Handle task failure
            |--------------------------------------------------------------------------
            */

            echo "[FAILED] {$exception->getMessage()}\n";
            echo "[NACK] Rejecting message without requeue.\n";

            $message->nack(
                false,
                false
            );

            echo "[DLX] Message rejected for dead-letter routing.\n";
            echo "========================================\n\n";

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Acknowledge successful task
        |--------------------------------------------------------------------------
        */

        $message->ack();

        $processingTime = round(
            (hrtime(true) - $startedAt) / 1_000_000,
            3
        );

        echo "[ACK] Task acknowledged.\n";
        echo "Processing Time: {$processingTime} ms\n";
        echo "========================================\n\n";
    };

    /*
    |--------------------------------------------------------------------------
    | Register consumer
    |--------------------------------------------------------------------------
    */

    $channel->basic_consume(
        $queue,
        '',
        false,
        false,
        false,
        false,
        $callback
    );

    while ($channel->is_consuming()) {
        $channel->wait();
    }

} finally {
    $channel->close();
    $connection->close();
}
