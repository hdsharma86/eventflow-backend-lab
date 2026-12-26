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

// 4. Prepare order data
$order = [
    'event' => 'order.created',
    'order_id' => uniqid('ORD-'),
    'customer' => 'John',
    'product' => 'Laptop',
    'quantity' => 1,
    'amount' => 45000,
    'created_at' => date(DATE_ATOM),
];

// 5. Create message
$message = new AMQPMessage(
    json_encode($order, JSON_THROW_ON_ERROR),
    [
        'content_type' => 'application/json',
        'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
    ]
);

// 6. Publish message
$channel->basic_publish(
    $message,
    '',
    'eventflow.orders'
);

echo "Message sent: {$order['order_id']}\n";

// 7. Close resources
$channel->close();
$connection->close();
