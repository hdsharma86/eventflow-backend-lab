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

$queue = 'eventflow.idempotency.tasks';

$workerId = gethostname() . '-' . getmypid();

$redisKey = 'eventflow:native:idempotency:inventory';

$redisDatabase = (int) ($_ENV['REDIS_DB'] ?? 0);

/*
|--------------------------------------------------------------------------
| Redis connection
|--------------------------------------------------------------------------
*/

$redis = new Redis();

$redis->connect(
    $_ENV['REDIS_HOST'] ?? 'redis',
    (int) ($_ENV['REDIS_PORT'] ?? 6379),
    5.0
);

$redisPassword = $_ENV['REDIS_PASSWORD'] ?? null;
$redisUsername = $_ENV['REDIS_USERNAME'] ?? null;

if (!in_array($redisPassword, [null, '', 'null', '(null)'], true)) {
    $credentials = !empty($redisUsername)
        ? [$redisUsername, $redisPassword]
        : $redisPassword;

    if (!$redis->auth($credentials)) {
        throw new RuntimeException('Redis authentication failed.');
    }
}

$redis->select($redisDatabase);

/*
|--------------------------------------------------------------------------
| Initialize simulated inventory
|--------------------------------------------------------------------------
|
| HSETNX creates the stock field only if it does not already exist.
|
*/

$redis->hSetNx(
    $redisKey,
    'stock',
    '100'
);

/*
|--------------------------------------------------------------------------
| Atomic idempotency operation
|--------------------------------------------------------------------------
*/

$luaScript = <<<'LUA'

local key = KEYS[1]
local eventId = ARGV[1]
local quantity = tonumber(ARGV[2])

local processedField = 'processed:' .. eventId

local currentStock = tonumber(
    redis.call('HGET', key, 'stock')
)

if not currentStock then
    return redis.error_reply('Invalid inventory state')
end

-- Check if this event has already been processed.

if redis.call('HEXISTS', key, processedField) == 1 then
    return {0, currentStock}
end

-- Validate available stock.

if currentStock < quantity then
    return {-1, currentStock}
end

-- Calculate new inventory quantity.

local updatedStock = currentStock - quantity

-- Update inventory and mark event as processed together.

redis.call(
    'HSET',
    key,
    'stock',
    updatedStock,
    processedField,
    '1'
)

return {1, updatedStock}

LUA;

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

$channel->queue_declare(
    $queue,
    false,
    true,
    false,
    false
);

$channel->basic_qos(
    0,
    1,
    false
);

/*
|--------------------------------------------------------------------------
| Consumer callback
|--------------------------------------------------------------------------
*/

$callback = function (AMQPMessage $message) use (
    $redis,
    $redisKey,
    $luaScript,
    $workerId
): void {
    /*
    |--------------------------------------------------------------------------
    | Decode and validate message
    |--------------------------------------------------------------------------
    */

    try {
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
                $payload['data']['order_id'],
                $payload['data']['quantity']
            )
        ) {
            throw new RuntimeException('Invalid event payload.');
        }

        $eventId = $payload['event_id'];
        $quantity = $payload['data']['quantity'];

        if (
            !is_string($eventId) ||
            $eventId === '' ||
            !is_int($quantity) ||
            $quantity <= 0
        ) {
            throw new RuntimeException('Invalid event data.');
        }

    } catch (Throwable $exception) {
        echo "[INVALID] {$exception->getMessage()}\n";

        $message->nack(false, false);

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Display message information
    |--------------------------------------------------------------------------
    */

    echo "========================================\n";
    echo "[RECEIVED] {$eventId}\n";
    echo "Worker: {$workerId}\n";
    echo "Order ID: {$payload['data']['order_id']}\n";
    echo "Quantity: {$quantity}\n";

    /*
    |--------------------------------------------------------------------------
    | Execute atomic Redis operation
    |--------------------------------------------------------------------------
    */

    try {
        $result = $redis->eval(
            $luaScript,
            [
                $redisKey,
                $eventId,
                (string) $quantity,
            ],
            1
        );

        if (!is_array($result) || count($result) !== 2) {
            throw new RuntimeException(
                'Redis operation returned an invalid result.'
            );
        }

        $status = (int) $result[0];
        $remainingStock = (int) $result[1];

    } catch (Throwable $exception) {
        echo "[REDIS ERROR] {$exception->getMessage()}\n";

        /*
         * Leave the delivery unacknowledged.
         * Closing the connection allows RabbitMQ to requeue it.
         */

        throw new RuntimeException(
            'Unable to complete idempotent operation.',
            0,
            $exception
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Handle operation result
    |--------------------------------------------------------------------------
    */

    switch ($status) {
        case 1:
            echo "[PROCESSED] Inventory updated.\n";
            break;

        case 0:
            echo "[DUPLICATE] Event already processed.\n";
            echo "[SKIPPED] No inventory changes made.\n";
            break;

        case -1:
            echo "[REJECTED] Insufficient inventory.\n";

            $message->nack(false, false);

            return;

        default:
            throw new RuntimeException(
                'Unexpected Redis operation status.'
            );
    }

    echo "Remaining Stock: {$remainingStock}\n";

    /*
    |--------------------------------------------------------------------------
    | Acknowledge message
    |--------------------------------------------------------------------------
    */

    $message->ack();

    echo "[ACK] Delivery acknowledged.\n\n";
};

/*
|--------------------------------------------------------------------------
| Start consumer
|--------------------------------------------------------------------------
*/

try {
    echo "========================================\n";
    echo "EventFlow Idempotent Consumer\n";
    echo "========================================\n";
    echo "Worker ID: {$workerId}\n";
    echo "Queue: {$queue}\n";
    echo "Redis Database: {$redisDatabase}\n";
    echo "Current Stock: " . $redis->hGet($redisKey, 'stock') . "\n";
    echo "Waiting for messages...\n\n";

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
    try {
        if ($channel->is_open()) {
            $channel->close();
        }
    } finally {
        try {
            $connection->close();
        } finally {
            $redis->close();
        }
    }
}
