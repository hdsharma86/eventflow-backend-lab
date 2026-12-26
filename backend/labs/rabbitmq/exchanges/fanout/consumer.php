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

$service = $argv[1] ?? 'inventory';

$queues = [
    'inventory' => 'eventflow.fanout.inventory',
    'notifications' => 'eventflow.fanout.notifications',
    'analytics' => 'eventflow.fanout.analytics',
];

if (!isset($queues[$service])) {
    echo "Invalid service type.\n";
    echo "Available services: inventory, notifications, analytics\n";

    exit(1);
}

$queue = $queues[$service];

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
    | Configure prefetch
    |--------------------------------------------------------------------------
    */

    $channel->basic_qos(
        0,
        $prefetchCount,
        false
    );

    echo "========================================\n";
    echo "EventFlow Fanout Consumer\n";
    echo "========================================\n";
    echo "Service: {$service}\n";
    echo "Worker ID: {$workerId}\n";
    echo "Queue: {$queue}\n";
    echo "Prefetch: {$prefetchCount}\n";
    echo "Processing Delay: {$processingDelay}s\n";
    echo "Waiting for events...\n";
    echo "========================================\n\n";

    /*
    |--------------------------------------------------------------------------
    | Message processing callback
    |--------------------------------------------------------------------------
    */

    $callback = function (AMQPMessage $message) use (
        $service,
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
                ($payload['event'] ?? null) !== 'order.created' ||
                !isset(
                    $payload['event_id'],
                    $payload['correlation_id'],
                    $payload['data']['order_id'],
                    $payload['data']['product_id'],
                    $payload['data']['quantity'],
                    $payload['data']['customer_email'],
                    $payload['data']['total']
                )
            ) {
                throw new RuntimeException('Invalid order event.');
            }

            $data = $payload['data'];

            echo "[RECEIVED] {$payload['event']}\n";
            echo "Event ID: {$payload['event_id']}\n";
            echo "Correlation ID: {$payload['correlation_id']}\n";
            echo "Order ID: {$data['order_id']}\n\n";

            /*
            |--------------------------------------------------------------------------
            | Simulate independent business services
            |--------------------------------------------------------------------------
            */

            switch ($service) {
                case 'inventory':
                    echo "[INVENTORY] Updating product stock...\n";
                    echo "Product ID: {$data['product_id']}\n";
                    echo "Quantity: {$data['quantity']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Stock updated.\n";
                    break;

                case 'notifications':
                    echo "[NOTIFICATIONS] Sending order email...\n";
                    echo "Recipient: {$data['customer_email']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Email sent.\n";
                    break;

                case 'analytics':
                    echo "[ANALYTICS] Recording sales event...\n";
                    echo "Order value: {$data['total']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Sales statistics updated.\n";
                    break;
            }

        } catch (Throwable $exception) {
            echo "[FAILED] {$exception->getMessage()}\n";

            $message->nack(false, false);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Acknowledge successful processing
        |--------------------------------------------------------------------------
        */

        $message->ack();

        echo "[ACK] Event processed successfully.\n";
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
