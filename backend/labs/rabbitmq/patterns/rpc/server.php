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
| Server configuration
|--------------------------------------------------------------------------
*/

$queue = 'eventflow.rpc.requests';

$processingDelay = max(
    0,
    (int) ($_ENV['RABBITMQ_PROCESSING_DELAY'] ?? 5)
);

$products = [
    101 => 500,
    102 => 750,
    103 => 1200,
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

$consumerChannel = $connection->channel();
$publisherChannel = $connection->channel();

$publisherChannel->confirm_select();

try {
    /*
    |--------------------------------------------------------------------------
    | Declare request queue
    |--------------------------------------------------------------------------
    */

    $consumerChannel->queue_declare(
        $queue,
        false,
        true,
        false,
        false
    );

    $consumerChannel->basic_qos(0, 1, false);

    echo "========================================\n";
    echo "EventFlow RPC Server\n";
    echo "========================================\n";
    echo "Request Queue: {$queue}\n";
    echo "Waiting for requests...\n\n";

    /*
    |--------------------------------------------------------------------------
    | Request callback
    |--------------------------------------------------------------------------
    */

    $callback = function (AMQPMessage $message) use (
        $publisherChannel,
        $products,
        $processingDelay
    ): void {
        /*
        |--------------------------------------------------------------------------
        | Validate RPC properties
        |--------------------------------------------------------------------------
        */

        if (
            !$message->has('reply_to') ||
            !$message->has('correlation_id')
        ) {
            echo "[INVALID] Missing RPC properties.\n";

            $message->nack(false, false);

            return;
        }

        $replyTo = $message->get('reply_to');
        $correlationId = $message->get('correlation_id');

        if ($replyTo === '' || $correlationId === '') {
            $message->nack(false, false);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Process request
        |--------------------------------------------------------------------------
        */

        try {
            $request = json_decode(
                $message->body,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $productId = $request['product_id'] ?? null;
            $quantity = $request['quantity'] ?? null;

            if (
                !is_int($productId) ||
                !isset($products[$productId])
            ) {
                throw new RuntimeException('Product not found.');
            }

            if (
                !is_int($quantity) ||
                $quantity <= 0 ||
                $quantity > 100000
            ) {
                throw new RuntimeException('Invalid quantity.');
            }

            echo "[REQUEST] {$correlationId}\n";
            echo "Product ID: {$productId}\n";
            echo "Quantity: {$quantity}\n";

            sleep($processingDelay);

            $unitPrice = $products[$productId];

            $response = [
                'status' => 'success',
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => $unitPrice * $quantity,
                'currency' => 'INR',
            ];

        } catch (Throwable $exception) {
            $response = [
                'status' => 'failed',
                'message' => $exception->getMessage(),
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Configure response confirmations
        |--------------------------------------------------------------------------
        */

        $confirmed = false;
        $rejected = false;
        $returned = false;

        $publisherChannel->set_ack_handler(
            function (AMQPMessage $message) use (&$confirmed): void {
                $confirmed = true;
            }
        );

        $publisherChannel->set_nack_handler(
            function (AMQPMessage $message) use (&$rejected): void {
                $rejected = true;
            }
        );

        $publisherChannel->set_return_listener(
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
        | Publish response
        |--------------------------------------------------------------------------
        */

        $responseMessage = new AMQPMessage(
            json_encode(
                $response,
                JSON_THROW_ON_ERROR
            ),
            [
                'content_type' => 'application/json',
                'correlation_id' => $correlationId,
            ]
        );

        $publisherChannel->basic_publish(
            $responseMessage,
            '',
            $replyTo,
            true
        );

        $publisherChannel->wait_for_pending_acks_returns(5);

        if (!$confirmed || $rejected) {
            throw new RuntimeException(
                'RPC response publication could not be confirmed.'
            );
        }

        if ($returned) {
            echo "[RETURNED] Client callback queue unavailable.\n";
        } else {
            echo "[RESPONSE] Response published successfully.\n";
        }

        /*
        |--------------------------------------------------------------------------
        | Acknowledge original request
        |--------------------------------------------------------------------------
        */

        $message->ack();

        echo "[ACK] Request acknowledged.\n";
        echo "========================================\n\n";
    };

    $consumerChannel->basic_consume(
        $queue,
        '',
        false,
        false,
        false,
        false,
        $callback
    );

    while ($consumerChannel->is_consuming()) {
        $consumerChannel->wait();
    }

} finally {
    try {
        if ($consumerChannel->is_open()) {
            $consumerChannel->close();
        }
    } finally {
        try {
            if ($publisherChannel->is_open()) {
                $publisherChannel->close();
            }
        } finally {
            $connection->close();
        }
    }
}
