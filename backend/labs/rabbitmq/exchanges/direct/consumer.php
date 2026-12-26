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

$consumerType = $argv[1] ?? 'orders';

$queues = [
    'orders' => 'eventflow.direct.orders',
    'payments' => 'eventflow.direct.payments',
    'notifications' => 'eventflow.direct.notifications',
];

if (!isset($queues[$consumerType])) {
    echo "Invalid consumer type.\n";
    echo "Available types: orders, payments, notifications\n";

    exit(1);
}

$queue = $queues[$consumerType];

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

    /*
    |--------------------------------------------------------------------------
    | Display worker information
    |--------------------------------------------------------------------------
    */

    echo "========================================\n";
    echo "EventFlow Direct Exchange Consumer\n";
    echo "========================================\n";
    echo "Worker ID: {$workerId}\n";
    echo "Consumer Type: {$consumerType}\n";
    echo "Queue: {$queue}\n";
    echo "Prefetch: {$prefetchCount}\n";
    echo "Processing Delay: {$processingDelay}s\n";
    echo "Waiting for messages...\n";
    echo "========================================\n\n";

    /*
    |--------------------------------------------------------------------------
    | Message processing callback
    |--------------------------------------------------------------------------
    */

    $callback = function (AMQPMessage $message) use (
        $consumerType,
        $workerId,
        $processingDelay
    ): void {
        try {
            $payload = json_decode(
                $message->body,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($payload) || !isset(
                $payload['event'],
                $payload['order_id']
            )) {
                throw new RuntimeException('Invalid event payload.');
            }

            $event = $payload['event'];
            $orderId = $payload['order_id'];

            echo "[RECEIVED] {$event}\n";
            echo "Worker: {$workerId}\n";
            echo "Order ID: {$orderId}\n";

            /*
            |--------------------------------------------------------------------------
            | Simulate specialized task processing
            |--------------------------------------------------------------------------
            */

            match ($consumerType) {
                'orders' => print("Processing order...\n"),
                'payments' => print("Processing payment...\n"),
                'notifications' => print("Sending notification...\n"),
            };

            sleep($processingDelay);

        } catch (Throwable $exception) {
            echo "[FAILED] {$exception->getMessage()}\n";

            // Reject without requeueing.
            $message->nack(false);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Acknowledge successful processing
        |--------------------------------------------------------------------------
        */

        $message->ack();

        echo "[ACK] Task completed successfully.\n";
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

    /*
    |--------------------------------------------------------------------------
    | Keep worker running
    |--------------------------------------------------------------------------
    */

    while ($channel->is_consuming()) {
        $channel->wait();
    }

} finally {
    $channel->close();
    $connection->close();
}
