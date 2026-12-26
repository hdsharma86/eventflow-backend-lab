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

$service = $argv[1] ?? 'orders';

$queues = [
    'orders' => 'eventflow.topic.orders',
    'payments' => 'eventflow.topic.payments',
    'audit' => 'eventflow.topic.audit',
    'failures' => 'eventflow.topic.failures',
];

if (!isset($queues[$service])) {
    echo "Invalid service type.\n";
    echo "Available services: orders, payments, audit, failures\n";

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
    | Configure consumer prefetch
    |--------------------------------------------------------------------------
    */

    $channel->basic_qos(
        0,
        $prefetchCount,
        false
    );

    echo "========================================\n";
    echo "EventFlow Topic Consumer\n";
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
                $payload['event_id'],
                $payload['event'],
                $payload['category'],
                $payload['action'],
                $payload['correlation_id'],
                $payload['data']['entity_id']
            )) {
                throw new RuntimeException('Invalid event payload.');
            }

            $routingKey = $message->getRoutingKey();

            echo "[RECEIVED] {$payload['event']}\n";
            echo "Worker: {$workerId}\n";
            echo "Routing Key: {$routingKey}\n";
            echo "Event ID: {$payload['event_id']}\n";
            echo "Correlation ID: {$payload['correlation_id']}\n\n";

            /*
            |--------------------------------------------------------------------------
            | Specialized service processing
            |--------------------------------------------------------------------------
            */

            switch ($service) {
                case 'orders':
                    echo "[ORDER SERVICE]\n";
                    echo "Order ID: {$payload['data']['entity_id']}\n";
                    echo "Action: {$payload['action']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Order event processed.\n";
                    break;

                case 'payments':
                    echo "[PAYMENT SERVICE]\n";
                    echo "Payment ID: {$payload['data']['entity_id']}\n";
                    echo "Action: {$payload['action']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Payment event processed.\n";
                    break;

                case 'audit':
                    echo "[AUDIT SERVICE]\n";
                    echo "Category: {$payload['category']}\n";
                    echo "Action: {$payload['action']}\n";
                    echo "Event: {$payload['event']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Activity logged.\n";
                    break;

                case 'failures':
                    echo "[FAILURE MONITORING SERVICE]\n";
                    echo "Alert: {$payload['event']}\n";
                    echo "Entity ID: {$payload['data']['entity_id']}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Failure alert recorded.\n";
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
