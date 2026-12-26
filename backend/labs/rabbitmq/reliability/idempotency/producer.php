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
| Producer configuration
|--------------------------------------------------------------------------
*/

$queue = 'eventflow.idempotency.tasks';

$orderId = max(1, (int) ($argv[1] ?? 1001));

$copies = max(
    1,
    min(100, (int) ($argv[2] ?? 5))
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
    | Declare durable queue
    |--------------------------------------------------------------------------
    */

    $channel->queue_declare(
        $queue,
        false,
        true,
        false,
        false
    );

    /*
    |--------------------------------------------------------------------------
    | Publisher confirmation configuration
    |--------------------------------------------------------------------------
    */

    $channel->confirm_select();

    $confirmed = 0;
    $rejected = 0;
    $returned = 0;

    $channel->set_ack_handler(
        function (AMQPMessage $message) use (&$confirmed): void {
            $confirmed++;
        }
    );

    $channel->set_nack_handler(
        function (AMQPMessage $message) use (&$rejected): void {
            $rejected++;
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
            $returned++;
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Prepare one logical event
    |--------------------------------------------------------------------------
    */

    $eventId = 'idempotency-demo-order-' . $orderId;

    $payload = [
        'event_id' => $eventId,
        'event' => 'order.created',
        'correlation_id' => 'order-' . $orderId,

        'data' => [
            'order_id' => $orderId,
            'quantity' => 2,
        ],

        'created_at' => date(DATE_ATOM),
    ];

    /*
    |--------------------------------------------------------------------------
    | Publish duplicate copies of the same event
    |--------------------------------------------------------------------------
    */

    for ($i = 1; $i <= $copies; $i++) {
        $message = new AMQPMessage(
            json_encode(
                $payload,
                JSON_THROW_ON_ERROR
            ),
            [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id' => $eventId,
                'correlation_id' => $payload['correlation_id'],
            ]
        );

        $channel->basic_publish(
            $message,
            '',
            $queue,
            true
        );

        echo "[PUBLISHED] Copy {$i}/{$copies}\n";
        echo "Event ID: {$eventId}\n\n";
    }

    $channel->wait_for_pending_acks_returns(5);

    echo "========================================\n";
    echo "Logical events: 1\n";
    echo "Published copies: {$copies}\n";
    echo "Confirmed: {$confirmed}\n";
    echo "Rejected: {$rejected}\n";
    echo "Returned: {$returned}\n";
    echo "========================================\n";

    if (
        $confirmed !== $copies ||
        $rejected > 0 ||
        $returned > 0
    ) {
        throw new RuntimeException(
            'Not all publications were confirmed and routed.'
        );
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
