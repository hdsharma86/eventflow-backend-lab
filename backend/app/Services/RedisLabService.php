<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use App\Exceptions\RedisCommandException;

class RedisLabService
{
    private const ALLOWED_OPERATIONS = [
        'SET'   => 1,
        'GET'   => 0,
        'INCR'  => 0,
        'DECR'  => 0,
        'HSET'  => 2,
        'HGET'  => 1,
        'LPUSH' => 1,
        'RPUSH' => 1,
        'SADD'  => 1,
        'SREM'  => 1,
        'ZADD'  => 2,
        'ZREM'  => 1,
    ];

    private function getClient(): \Redis
    {
        return Redis::connection('lab')->client();
    }

    public function getStats(): array
    {
        $startedAt = hrtime(true);

        $connection = Redis::connection('lab');

        $info = $connection->info();

        $totalKeys = $connection->dbsize();

        $hits = (int) ($info['keyspace_hits'] ?? 0);
        $misses = (int) ($info['keyspace_misses'] ?? 0);

        $totalRequests = $hits + $misses;

        $hitRate = $totalRequests > 0
            ? round(($hits / $totalRequests) * 100, 2)
            : 0;

        return [
            'server' => [
                'version' => $info['redis_version'] ?? null,
                'mode' => $info['redis_mode'] ?? null,
                'uptime_seconds' => (int) (
                    $info['uptime_in_seconds'] ?? 0
                ),
            ],

            'memory' => [
                'used_bytes' => (int) (
                    $info['used_memory'] ?? 0
                ),
                'used_human' => $info['used_memory_human'] ?? null,
                'peak_bytes' => (int) (
                    $info['used_memory_peak'] ?? 0
                ),
                'peak_human' => $info['used_memory_peak_human'] ?? null,
                'max_bytes' => (int) (
                    $info['maxmemory'] ?? 0
                ),
                'fragmentation_ratio' => (float) (
                    $info['mem_fragmentation_ratio'] ?? 0
                ),
            ],

            'clients' => [
                'connected' => (int) (
                    $info['connected_clients'] ?? 0
                ),
                'blocked' => (int) (
                    $info['blocked_clients'] ?? 0
                ),
            ],

            'performance' => [
                'total_commands' => (int) (
                    $info['total_commands_processed'] ?? 0
                ),
                'operations_per_second' => (int) (
                    $info['instantaneous_ops_per_sec'] ?? 0
                ),
                'hits' => $hits,
                'misses' => $misses,
                'hit_rate' => $hitRate,
                'expired_keys' => (int) (
                    $info['expired_keys'] ?? 0
                ),
                'evicted_keys' => (int) (
                    $info['evicted_keys'] ?? 0
                ),
            ],

            'database' => [
                'index' => (int) config('database.redis.lab.database'),
                'total_keys' => (int) $totalKeys,
            ],

            'latency_ms' => $this->elapsedMilliseconds($startedAt),

            'checked_at' => now()->toIso8601String(),
        ];
    }


    public function getKeys( string $cursor = '0', int $count = 20 ): array {
        $startedAt = hrtime(true);

        if (!preg_match('/\A[0-9]{1,20}\z/', $cursor)) {
            throw new \InvalidArgumentException('Invalid Redis scan cursor.');
        }

        $client = $this->getClient();
        $prefix = $this->getPrefix($client);

        $count = max(1, min($count, 100));

        // Execute SCAN using physical Redis key names.
        $result = $this->executeCommand($client, 'SCAN',
            $cursor,
            'MATCH',
            $prefix . '*',
            'COUNT',
            (string) $count
        );

        if (!is_array($result) || count($result) !== 2) {
            throw new \RuntimeException(
                'Unable to scan Redis keys.'
            );
        }

        [$nextCursor, $keys] = $result;

        $items = [];

        foreach (array_unique($keys) as $key) {
            if (!str_starts_with($key, $prefix)) {
                continue;
            }

            $type = $this->executeCommand($client, 'TYPE', $key);
            $ttl = $this->executeCommand($client, 'TTL', $key);

            // The key may have expired after SCAN.
            if ($type === 'none' || $ttl === -2) {
                continue;
            }

            $items[] = [
                'key' => substr($key, strlen($prefix)),
                'type' => $type,
                'ttl' => $ttl,
                'has_expiration' => $ttl >= 0,
            ];
        }

        return [
            'database' => (int) config(
                'database.redis.lab.database'
            ),
            'keys' => $items,
            'returned_count' => count($items),
            'next_cursor' => (string) $nextCursor,
            'completed' => (string) $nextCursor === '0',
            'latency_ms' => $this->elapsedMilliseconds($startedAt),
        ];
    }



    public function getKeyDetails(string $key): ?array
    {
        $startedAt = hrtime(true);

        $client = $this->getClient();

        $physicalKey = $this->resolvePhysicalKey(
            $client,
            $key
        );

        $type = $this->getKeyType(
            $client,
            $physicalKey
        );

        if ($type === 'none') {
            return null;
        }

        $ttl = $this->executeCommand(
            $client,
            'TTL',
            $physicalKey
        );

        if ($ttl === -2) {
            return null;
        }

        $memory = $this->executeCommand(
            $client,
            'MEMORY',
            'USAGE',
            $physicalKey
        );

        $details = $this->getKeyValue(
            $client,
            $physicalKey,
            $type
        );

        return [
            'key' => $key,
            'type' => $type,
            'ttl' => $ttl,
            'has_expiration' => $ttl >= 0,
            'memory_bytes' => is_int($memory)
                ? $memory
                : null,
            'size' => $details['size'],
            'value' => $details['value'],
            'preview_limited' => $details['preview_limited'],
            'latency_ms' => $this->elapsedMilliseconds(
                $startedAt
            ),
        ];
    }


    private function getKeyValue( \Redis $client, string $key, string $type ): array {
        $limit = 100;
        $stringLimit = 4096;

        switch ($type) {
            case 'string':
                $size = $this->executeCommand($client, 'STRLEN', $key);

                return [
                    'size' => $size,
                    'value' => $this->executeCommand($client, 'GETRANGE',
                        $key,
                        '0',
                        (string) ($stringLimit - 1)
                    ),
                    'preview_limited' => $size > $stringLimit,
                ];

            case 'hash':
                $size = $this->executeCommand($client, 'HLEN', $key);

                [$cursor, $entries] = $this->executeCommand($client, 'HSCAN',
                    $key,
                    '0',
                    'COUNT',
                    (string) $limit
                );

                $value = [];

                for ($i = 0; $i < count($entries); $i += 2) {
                    if (count($value) >= $limit) {
                        break;
                    }

                    $value[] = [
                        'field' => $entries[$i],
                        'value' => $entries[$i + 1],
                    ];
                }

                return [
                    'size' => $size,
                    'value' => $value,
                    'preview_limited' => (string) $cursor !== '0'
                        || $size > count($value),
                ];

            case 'list':
                $size = $this->executeCommand($client, 'LLEN', $key);

                return [
                    'size' => $size,
                    'value' => $this->executeCommand($client, 'LRANGE',
                        $key,
                        '0',
                        (string) ($limit - 1)
                    ),
                    'preview_limited' => $size > $limit,
                ];

            case 'set':
                $size = $this->executeCommand($client, 'SCARD', $key);

                [$cursor, $members] = $this->executeCommand($client, 'SSCAN',
                    $key,
                    '0',
                    'COUNT',
                    (string) $limit
                );

                $value = array_slice($members, 0, $limit);

                return [
                    'size' => $size,
                    'value' => $value,
                    'preview_limited' => (string) $cursor !== '0'
                        || $size > count($value),
                ];

            case 'zset':
                $size = $this->executeCommand($client, 'ZCARD', $key);

                $entries = $this->executeCommand($client, 'ZRANGE',
                    $key,
                    '0',
                    (string) ($limit - 1),
                    'WITHSCORES'
                );

                $value = [];

                for ($i = 0; $i < count($entries); $i += 2) {
                    $value[] = [
                        'member' => $entries[$i],
                        'score' => (float) $entries[$i + 1],
                    ];
                }

                return [
                    'size' => $size,
                    'value' => $value,
                    'preview_limited' => $size > $limit,
                ];

            default:
                return [
                    'size' => null,
                    'value' => null,
                    'preview_limited' => true,
                ];
        }
    }

    public function executeOperation(
        string $command,
        string $key,
        array $arguments = []
    ): array {
        $command = strtoupper(trim($command));

        if (!array_key_exists(
            $command,
            self::ALLOWED_OPERATIONS
        )) {
            throw new \InvalidArgumentException(
                'Redis operation is not allowed.'
            );
        }

        if (!preg_match('/\A[a-zA-Z0-9:_-]{1,150}\z/', $key)) {
            throw new \InvalidArgumentException(
                'Invalid Redis key name.'
            );
        }

        $expectedArguments = self::ALLOWED_OPERATIONS[$command];

        if (count($arguments) !== $expectedArguments) {
            throw new \InvalidArgumentException(
                "Command {$command} requires "
                . "{$expectedArguments} argument(s)."
            );
        }

        $arguments = array_values($arguments);

        foreach ($arguments as $argument) {
            if (!is_string($argument)) {
                throw new \InvalidArgumentException(
                    'Arguments must be strings.'
                );
            }

            if (strlen($argument) > 4096) {
                throw new \InvalidArgumentException(
                    'Argument exceeds the maximum allowed size.'
                );
            }
        }

        if ($command === 'ZADD') {
            if (
                !is_numeric($arguments[0])
                || !is_finite((float) $arguments[0])
            ) {
                throw new \InvalidArgumentException(
                    'Sorted set score must be a finite number.'
                );
            }
        }

        $client = $this->getClient();

        $physicalKey = $this->resolvePhysicalKey($client, $key);

        $startedAt = hrtime(true);

        $result = $this->executeCommand($client, $command,
            $physicalKey,
            ...$arguments
        );

        $latency = $this->elapsedMilliseconds($startedAt);


        if (
            in_array($command, ['GET', 'HGET'], true)
            && $result === false
        ) {
            $result = null;
        }

        return [
            'command' => $command,
            'key' => $key,
            'arguments' => $arguments,
            'result' => $result,
            'latency_ms' => $latency,
            'executed_at' => now()->toIso8601String(),
        ];
    }

    private function resolvePhysicalKey(
        \Redis $client,
        string $key
    ): string {
        if (!preg_match('/\A[a-zA-Z0-9:_-]{1,150}\z/', $key)) {
            throw new \InvalidArgumentException(
                'Invalid Redis key name.'
            );
        }

        $prefix = $this->getPrefix($client);

        return $prefix . $key;
    }


    public function updateTtl(
        string $key,
        ?int $seconds
    ): array {
        if (
            $seconds !== null
            && ($seconds < 1 || $seconds > 2592000)
        ) {
            throw new \InvalidArgumentException(
                'TTL must be between 1 and 2592000 seconds.'
            );
        }

        $client = $this->getClient();

        $physicalKey = $this->resolvePhysicalKey(
            $client,
            $key
        );

        $startedAt = hrtime(true);

        if ($seconds === null) {
            $command = 'PERSIST';

            $result = $this->executeCommand($client, 'PERSIST',
                $physicalKey
            );
        } else {
            $command = 'EXPIRE';

            $result = $this->executeCommand($client, 'EXPIRE',
                $physicalKey,
                (string) $seconds
            );
        }


        $ttl = $this->executeCommand($client, 'TTL',
            $physicalKey
        );

        return [
            'key' => $key,
            'command' => $command,
            'updated' => (int) $result === 1,
            'exists' => $ttl !== -2,
            'ttl' => $ttl,
            'has_expiration' => $ttl >= 0,
            'latency_ms' => $this->elapsedMilliseconds($startedAt),
            'executed_at' => now()->toIso8601String(),
        ];
    }


    public function deleteKey(string $key): array
    {
        $client = $this->getClient();

        $physicalKey = $this->resolvePhysicalKey(
            $client,
            $key
        );

        $startedAt = hrtime(true);

        $result = $this->executeCommand($client, 'DEL',
            $physicalKey
        );


        return [
            'key' => $key,
            'command' => 'DEL',
            'deleted' => (int) $result === 1,
            'latency_ms' => $this->elapsedMilliseconds($startedAt),
            'executed_at' => now()->toIso8601String(),
        ];
    }

    private function getPrefix(\Redis $client): string
    {
        $prefix = (string) $client->getOption(\Redis::OPT_PREFIX);

        if ($prefix === '') {
            throw new \RuntimeException('Redis Lab key prefix is not configured.');
        }

        return $prefix;
    }


    private function executeCommand(
        \Redis $client,
        string $command,
        string ...$arguments
    ): mixed {
        $client->clearLastError();

        try {
            $result = $client->rawCommand(
                $command,
                ...$arguments
            );
        } catch (\RedisException $exception) {
            $this->throwRedisError(
                $command,
                $exception->getMessage(),
                $exception
            );
        }

        $error = $client->getLastError();

        if (is_string($error) && $error !== '') {
            $this->throwRedisError(
                $command,
                $error
            );
        }

        return $result;
    }


    private function throwRedisError(
        string $command,
        string $error,
        ?\Throwable $previous = null
    ): never {
        $normalizedError = strtoupper(trim($error));

        $commandErrorPatterns = [
            'WRONGTYPE',
            'ERR VALUE IS NOT AN INTEGER',
            'ERR INCREMENT OR DECREMENT WOULD OVERFLOW',
            'ERR VALUE IS NOT A VALID FLOAT',
            'ERR MIN OR MAX IS NOT A FLOAT',
            'ERR INVALID FLOAT',
        ];

        foreach ($commandErrorPatterns as $pattern) {
            if (str_starts_with($normalizedError, $pattern)) {
                throw new RedisCommandException(
                    $command,
                    $error,
                    $previous
                );
            }
        }

        if ($previous instanceof \RedisException) {
            throw $previous;
        }

        throw new \RedisException(
            $error,
            0,
            $previous
        );
    }


    private function getKeyType(
        \Redis $client,
        string $physicalKey
    ): string {
        $prefix = $this->getPrefix($client);

        if (!str_starts_with($physicalKey, $prefix)) {
            throw new \InvalidArgumentException(
                'Invalid Redis key prefix.'
            );
        }

        // Native PhpRedis methods automatically apply
        // the configured connection prefix.

        $logicalKey = substr(
            $physicalKey,
            strlen($prefix)
        );

        $type = $client->type($logicalKey);

        return match ($type) {
            \Redis::REDIS_STRING => 'string',
            \Redis::REDIS_HASH => 'hash',
            \Redis::REDIS_LIST => 'list',
            \Redis::REDIS_SET => 'set',
            \Redis::REDIS_ZSET => 'zset',
            \Redis::REDIS_STREAM => 'stream',
            \Redis::REDIS_NOT_FOUND => 'none',

            default => throw new \RuntimeException(
                'Unexpected Redis key type.'
            ),
        };
    }


    private function elapsedMilliseconds(int|float $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1_000_000, 2);
    }
}
