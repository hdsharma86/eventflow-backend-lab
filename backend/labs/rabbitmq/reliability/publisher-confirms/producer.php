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
$orderId = (int) ($argv[2] ?? 1001);

$confirmationTimeout = 5;

$confirmed = false;
$rejected = false;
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
    | Enable publisher confirmation mode
    |--------------------------------------------------------------------------
    */

    $channel->confirm_select();

    /*
    |--------------------------------------------------------------------------
    | Handle positive publisher confirmation
    |--------------------------------------------------------------------------
    */

    $channel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed = true;

            echo "[BROKER ACK] Publication confirmed.\n";
            echo "Message ID: {$message->get('message_id')}\n";
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Handle negative publisher confirmation
    |--------------------------------------------------------------------------
    */

    $channel->set_nack_handler(
        function (AMQPMessage $message) use (&$rejected): void {
            $rejected = true;

            echo "[BROKER NACK] Publication rejected.\n";
            echo "Message ID: {$message->get('message_id')}\n";
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Prepare event payload
    |--------------------------------------------------------------------------
    */

    $payload = [
        'event_id' => bin2hex(random_bytes(16)),
        'event' => $routingKey,
        'order_id' => $orderId,
        'source' => 'eventflow-laravel',
        'correlation_id' => 'order-' . $orderId,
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
    | Publish message and measure confirmation latency
    |--------------------------------------------------------------------------
    */

    $startedAt = hrtime(true);

    $channel->basic_publish(
        $message,
        $exchange,
        $routingKey
    );

    echo "[PUBLISH] Message submitted.\n";
    echo "Exchange: {$exchange}\n";
    echo "Routing Key: {$routingKey}\n";
    echo "[WAITING] Waiting for broker confirmation...\n\n";

    /*
    |--------------------------------------------------------------------------
    | Wait for pending publisher confirmations
    |--------------------------------------------------------------------------
    */

    $channel->wait_for_pending_acks(
        $confirmationTimeout
    );

    $latency = round(
        (hrtime(true) - $startedAt) / 1_000_000,
        3
    );

    if ($confirmed && !$rejected) {
        echo "[SUCCESS] Broker confirmation received.\n";
        echo "Confirmation latency: {$latency} ms\n";

        $exitCode = 0;
    } else {
        echo "[FAILED] Positive confirmation not received.\n";
    }

} catch (AMQPTimeoutException $exception) {
    echo "[TIMEOUT] Broker confirmation not received in time.\n";
    echo "Publication outcome is unknown.\n";

} catch (Throwable $exception) {
    echo "[ERROR] {$exception->getMessage()}\n";
    echo "Publication outcome could not be confirmed.\n";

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
