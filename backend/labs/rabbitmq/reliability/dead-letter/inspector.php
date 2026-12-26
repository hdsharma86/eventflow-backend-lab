<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use PhpAmqpLib\Connection\AMQPStreamConnection;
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
| Inspector configuration
|--------------------------------------------------------------------------
*/

$queue = 'eventflow.reliability.dlq';

$limit = max(
    1,
    min(100, (int) ($argv[1] ?? 10))
);

$inspected = 0;
$pendingMessages = [];

$statistics = [
    'rejected' => 0,
    'expired' => 0,
    'other' => 0,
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
    echo "========================================\n";
    echo "EventFlow Dead-Letter Queue Inspector\n";
    echo "========================================\n";
    echo "Queue: {$queue}\n";
    echo "Inspection Limit: {$limit}\n";
    echo "Mode: Inspect and Requeue\n";
    echo "========================================\n\n";

    /*
    |--------------------------------------------------------------------------
    | Fetch messages individually
    |--------------------------------------------------------------------------
    */

    for ($i = 0; $i < $limit; $i++) {
        $message = $channel->basic_get(
            $queue,
            false
        );

        if ($message === null) {
            break;
        }

        /*
        |--------------------------------------------------------------------------
        | Hold messages until inspection completes
        |--------------------------------------------------------------------------
        */

        $pendingMessages[] = $message;

        $inspected++;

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
        | Extract dead-letter history
        |--------------------------------------------------------------------------
        */

        $deathHistory = $headers['x-death'] ?? [];

        $latestDeath = $deathHistory[0] ?? [];

        $reason = $latestDeath['reason'] ?? 'unknown';
        $sourceQueue = $latestDeath['queue'] ?? 'unknown';
        $sourceExchange = $latestDeath['exchange'] ?? 'unknown';
        $deathCount = $latestDeath['count'] ?? 0;

        $originalRoutingKeys = $latestDeath['routing-keys'] ?? [];

        $originalRoutingKey = is_array($originalRoutingKeys)
            ? implode(', ', $originalRoutingKeys)
            : (string) $originalRoutingKeys;

        /*
        |--------------------------------------------------------------------------
        | Decode original message
        |--------------------------------------------------------------------------
        */

        $payload = json_decode(
            $message->body,
            true
        );

        if (!is_array($payload)) {
            $payload = [];
        }

        /*
        |--------------------------------------------------------------------------
        | Update inspection statistics
        |--------------------------------------------------------------------------
        */

        match ($reason) {
            'rejected' => $statistics['rejected']++,
            'expired' => $statistics['expired']++,
            default => $statistics['other']++,
        };

        /*
        |--------------------------------------------------------------------------
        | Display message details
        |--------------------------------------------------------------------------
        */

        echo "MESSAGE #{$inspected}\n";
        echo "----------------------------------------\n";

        echo 'Event ID: '
            . ($payload['event_id'] ?? 'unknown') . PHP_EOL;

        echo 'Task ID: '
            . ($payload['data']['task_id'] ?? 'unknown') . PHP_EOL;

        echo 'Correlation ID: '
            . ($payload['correlation_id'] ?? 'unknown') . PHP_EOL;

        echo "Failure Reason: {$reason}\n";
        echo "Source Queue: {$sourceQueue}\n";
        echo "Source Exchange: {$sourceExchange}\n";
        echo "Original Routing Key(s): {$originalRoutingKey}\n";
        echo "Death Count: {$deathCount}\n";

        echo "\nDead-Letter History:\n";

        echo json_encode(
            $deathHistory,
            JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
        ) . PHP_EOL;

        echo "\nMessage Payload:\n";

        if ($payload !== []) {
            echo json_encode(
                $payload,
                JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
            ) . PHP_EOL;
        } else {
            echo $message->body . PHP_EOL;
        }

        echo "========================================\n\n";
    }

    /*
    |--------------------------------------------------------------------------
    | Display inspection summary
    |--------------------------------------------------------------------------
    */

    echo "INSPECTION SUMMARY\n";
    echo "========================================\n";
    echo "Messages inspected: {$inspected}\n";
    echo "Rejected: {$statistics['rejected']}\n";
    echo "Expired: {$statistics['expired']}\n";
    echo "Other reasons: {$statistics['other']}\n";

    if ($inspected === 0) {
        echo "\nNo messages found in the dead-letter queue.\n";
    }

} finally {
    /*
    |--------------------------------------------------------------------------
    | Requeue all inspected messages
    |--------------------------------------------------------------------------
    */

    try {
        if ($channel->is_open()) {
            foreach ($pendingMessages as $message) {
                $message->nack(false, true);
            }

            echo "\nInspected messages requeued successfully.\n";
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
}
