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

$service = $argv[1] ?? 'finance';

$queues = [
    'finance' => 'eventflow.headers.finance',
    'operations' => 'eventflow.headers.operations',
    'regional' => 'eventflow.headers.regional',
];

if (!isset($queues[$service])) {
    echo "Invalid service type.\n";
    echo "Available services: finance, operations, regional\n";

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
    echo "EventFlow Headers Consumer\n";
    echo "========================================\n";
    echo "Service: {$service}\n";
    echo "Worker ID: {$workerId}\n";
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
        $service,
        $workerId,
        $processingDelay
    ): void {
        try {
            /*
            |--------------------------------------------------------------------------
            | Extract application headers
            |--------------------------------------------------------------------------
            */

            $headers = [];

            if ($message->has('application_headers')) {
                $headerTable = $message->get('application_headers');

                if ($headerTable instanceof AMQPTable) {
                    $headers = $headerTable->getNativeData();
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Decode message body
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
                    $payload['event'],
                    $payload['correlation_id'],
                    $payload['data']['task_id']
                )
            ) {
                throw new RuntimeException('Invalid task payload.');
            }

            $department = $headers['department'] ?? 'unknown';
            $priority = $headers['priority'] ?? 'unknown';
            $region = $headers['region'] ?? 'unknown';

            echo "[RECEIVED] {$payload['event']}\n";
            echo "Worker: {$workerId}\n";
            echo "Event ID: {$payload['event_id']}\n";
            echo "Task ID: {$payload['data']['task_id']}\n";
            echo "Correlation ID: {$payload['correlation_id']}\n\n";

            echo "Message Headers:\n";
            echo "Department: {$department}\n";
            echo "Priority: {$priority}\n";
            echo "Region: {$region}\n\n";

            /*
            |--------------------------------------------------------------------------
            | Simulate specialized service processing
            |--------------------------------------------------------------------------
            */

            switch ($service) {
                case 'finance':
                    echo "[FINANCE SERVICE]\n";
                    echo "Processing urgent financial task...\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Finance task completed.\n";
                    break;

                case 'operations':
                    echo "[OPERATIONS SERVICE]\n";
                    echo "Processing operational task...\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Operations task completed.\n";
                    break;

                case 'regional':
                    echo "[REGIONAL SERVICE]\n";
                    echo "Processing task for region: {$region}\n";

                    sleep($processingDelay);

                    echo "[SIMULATED] Regional task completed.\n";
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

        echo "[ACK] Task processed successfully.\n";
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
