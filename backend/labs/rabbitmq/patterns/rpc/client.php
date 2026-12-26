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
| Client configuration
|--------------------------------------------------------------------------
*/

$requestQueue = 'eventflow.rpc.requests';

$productId = (int) ($argv[1] ?? 101);
$quantity = (int) ($argv[2] ?? 3);

$timeout = 15;

$correlationId = bin2hex(random_bytes(16));

$response = null;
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
    | Declare request queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $requestQueue,
        false,
        true,
        false,
        false
    );

    /*
    |--------------------------------------------------------------------------
    | Create temporary callback queue
    |--------------------------------------------------------------------------
    */

    [$callbackQueue] = $channel->queue_declare(
        '',
        false,
        false,
        true,
        true
    );

    /*
    |--------------------------------------------------------------------------
    | Publisher confirmations
    |--------------------------------------------------------------------------
    */

    $channel->confirm_select();

    $confirmed = false;
    $rejected = false;
    $returned = false;

    $channel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed = true;
        }
    );

    $channel->set_nack_handler(
        function (AMQPMessage $message) use (&$rejected): void {
            $rejected = true;
        }
    );

    $channel->set_return_listener(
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

    /*
    |--------------------------------------------------------------------------
    | Prepare RPC request
    |--------------------------------------------------------------------------
    */

    $request = [
        'product_id' => $productId,
        'quantity' => $quantity,
    ];

    $message = new AMQPMessage(
        json_encode(
            $request,
            JSON_THROW_ON_ERROR
        ),
        [
            'content_type' => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'reply_to' => $callbackQueue,
            'correlation_id' => $correlationId,
            'expiration' => (string) ($timeout * 1000),
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Publish request
    |--------------------------------------------------------------------------
    */

    $startedAt = hrtime(true);

    $channel->basic_publish(
        $message,
        '',
        $requestQueue,
        true
    );

    $channel->wait_for_pending_acks_returns(5);

    if (!$confirmed || $rejected || $returned) {
        throw new RuntimeException(
            'RPC request publication failed or was not confirmed.'
        );
    }

    echo "========================================\n";
    echo "EventFlow RPC Client\n";
    echo "========================================\n";
    echo "Product ID: {$productId}\n";
    echo "Quantity: {$quantity}\n";
    echo "Correlation ID: {$correlationId}\n";
    echo "Callback Queue: {$callbackQueue}\n";
    echo "[WAITING] Waiting for remote response...\n\n";

    /*
    |--------------------------------------------------------------------------
    | Receive correlated response
    |--------------------------------------------------------------------------
    */

    $callback = function (AMQPMessage $message) use (
        &$response,
        $correlationId
    ): void {
        if (
            $message->has('correlation_id') &&
            $message->get('correlation_id') === $correlationId
        ) {
            $response = json_decode(
                $message->body,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        }

        $message->ack();
    };

    $channel->basic_consume(
        $callbackQueue,
        '',
        false,
        false,
        false,
        false,
        $callback
    );

    /*
    |--------------------------------------------------------------------------
    | Wait with a deadline
    |--------------------------------------------------------------------------
    */

    $deadline = microtime(true) + $timeout;

    while ($response === null) {
        $remaining = $deadline - microtime(true);

        if ($remaining <= 0) {
            throw new RuntimeException(
                'RPC response timeout exceeded.'
            );
        }

        $channel->wait(
            null,
            false,
            $remaining
        );
    }

    $latency = round(
        (hrtime(true) - $startedAt) / 1_000_000,
        3
    );

    /*
    |--------------------------------------------------------------------------
    | Display response
    |--------------------------------------------------------------------------
    */

    echo "[RESPONSE RECEIVED]\n";

    echo json_encode(
        $response,
        JSON_PRETTY_PRINT
    ) . PHP_EOL;

    echo "\nRound-trip latency: {$latency} ms\n";

    $exitCode = ($response['status'] ?? null) === 'success'
        ? 0
        : 1;

} catch (AMQPTimeoutException $exception) {
    echo "[TIMEOUT] Remote response not received.\n";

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
