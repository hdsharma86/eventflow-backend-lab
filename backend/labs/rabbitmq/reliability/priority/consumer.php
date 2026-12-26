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
| Consumer configuration
|--------------------------------------------------------------------------
*/

$queue = 'eventflow.priority.tasks';

$workerId = gethostname() . '-' . getmypid();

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

    /*
    |--------------------------------------------------------------------------
    | Configure prefetch
    |--------------------------------------------------------------------------
    */

    $channel->basic_qos(0, 1, false);

    echo "========================================\n";
    echo "EventFlow Priority Consumer\n";
    echo "========================================\n";
    echo "Worker: {$workerId}\n";
    echo "Queue: {$queue}\n";
    echo "Prefetch: 1\n";
    echo "Waiting for tasks...\n\n";

    /*
    |--------------------------------------------------------------------------
    | Consumer callback
    |--------------------------------------------------------------------------
    */

    $callback = function (AMQPMessage $message) use (
        $processingDelay
    ): void {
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
                    $payload['data']['task_id'],
                    $payload['data']['name']
                )
            ) {
                throw new RuntimeException('Invalid task payload.');
            }

            $priority = $message->has('priority')
                ? (int) $message->get('priority')
                : 0;

            echo "========================================\n";
            echo "[RECEIVED] {$payload['data']['name']}\n";
            echo "Task ID: {$payload['data']['task_id']}\n";
            echo "Priority: {$priority}\n";

            echo "[PROCESSING] Executing task...\n";

            sleep($processingDelay);

            echo "[COMPLETED] Task processed.\n";

        } catch (Throwable $exception) {
            echo "[FAILED] {$exception->getMessage()}\n";

            $message->nack(false, false);

            return;
        }

        $message->ack();

        echo "[ACK] Message acknowledged.\n\n";
    };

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
    try {
        if ($channel->is_open()) {
            $channel->close();
        }
    } finally {
        $connection->close();
    }
}
