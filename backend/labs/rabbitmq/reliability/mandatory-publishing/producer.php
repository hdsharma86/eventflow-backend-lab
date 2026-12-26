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

$exchange = 'eventflow.direct';
$routingKey = $argv[1] ?? 'order.created';
$entityId = (int) ($argv[2] ?? 1001);

$confirmationTimeout = 5;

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

    /*
    |--------------------------------------------------------------------------
    | Handle publisher ACK
    |--------------------------------------------------------------------------
    */

    $channel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed = true;

            echo "[BROKER ACK] Publication confirmed.\n";
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Handle publisher NACK
    |--------------------------------------------------------------------------
    */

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

            echo "\n[RETURNED] Message could not be routed.\n";
            echo "Reply Code: {$replyCode}\n";
            echo "Reply Text: {$replyText}\n";
            echo "Exchange: {$exchange}\n";
            echo "Routing Key: {$routingKey}\n";
            echo "Message ID: {$message->get('message_id')}\n";
            echo "Payload: {$message->body}\n\n";
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Prepare message
    |--------------------------------------------------------------------------
    */

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => $routingKey,
        'order_id' => $entityId,
        'source' => 'eventflow-laravel',
        'correlation_id' => 'order-' . $entityId,
        'created_at' => date(DATE_ATOM),
    ];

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
    | Publish with mandatory flag
    |--------------------------------------------------------------------------
    */

    $startedAt = hrtime(true);

    $channel->basic_publish(
        $message,
        $exchange,
        $routingKey,
        true
    );

    echo "[PUBLISH] Message submitted.\n";
    echo "Mandatory Publishing: Enabled\n";
    echo "Exchange: {$exchange}\n";
    echo "Routing Key: {$routingKey}\n\n";

    /*
    |--------------------------------------------------------------------------
    | Wait for confirmations and returned messages
    |--------------------------------------------------------------------------
    */

    $channel->wait_for_pending_acks_returns(
        $confirmationTimeout
    );

    /*
    |--------------------------------------------------------------------------
    | Evaluate final publication result
    |--------------------------------------------------------------------------
    */

    $latency = round(
        (hrtime(true) - $startedAt) / 1_000_000,
        3
    );

    if ($returned) {
        echo "[FAILED] Message was not routed to any queue.\n";

    } elseif ($rejected) {
        echo "[FAILED] Broker rejected the publication.\n";

    } elseif ($confirmed) {
        echo "[SUCCESS] Publication confirmed and routed.\n";

        $exitCode = 0;

    } else {
        echo "[UNKNOWN] Publication outcome not confirmed.\n";
    }

    echo "Response latency: {$latency} ms\n";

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
