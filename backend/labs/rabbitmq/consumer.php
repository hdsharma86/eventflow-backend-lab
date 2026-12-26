<?php

require __DIR__ . '/../../vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Dotenv\Dotenv;

Dotenv::createImmutable(__DIR__ . '/../..')->safeLoad();

// 1. Establish connection
$connection = new AMQPStreamConnection(
    $_ENV['RABBITMQ_HOST'],
    (int) $_ENV['RABBITMQ_PORT'],
    $_ENV['RABBITMQ_USER'],
    $_ENV['RABBITMQ_PASSWORD'],
    $_ENV['RABBITMQ_VHOST']
);

// 2. Create channel
$channel = $connection->channel();

// 3. Declare queue
$channel->queue_declare(
    'eventflow.orders',
    false,
    true,
    false,
    false
);

// 4. Configure prefetch
$channel->basic_qos(0, 1, false);

// 5. Define message processing callback
$callback = function (AMQPMessage $message) {

    try {
        $order = json_decode(
            $message->getBody(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        echo "\nReceived order: {$order['order_id']}\n";
        echo "Customer: {$order['customer']}\n";
        echo "Product: {$order['product']}\n";
        echo "Processing...\n";

        // Simulate background processing
        sleep(5);

        // Acknowledge successful processing
        $message->ack();

        echo "Order processed successfully.\n";

    } catch (\Throwable $exception) {

        echo "Error: {$exception->getMessage()}\n";

        // Reject without requeuing
        $message->nack(false, false);
    }
};

// 6. Register consumer
$channel->basic_consume(
    'eventflow.orders',
    '',
    false,
    false,
    false,
    false,
    $callback
);

echo "Consumer started. Waiting for messages...\n";
echo "Press CTRL+C to stop.\n";

// 7. Continuously listen for messages
try {
    while ($channel->is_consuming()) {
        $channel->wait();
    }
} finally {
    $channel->close();
    $connection->close();
}
