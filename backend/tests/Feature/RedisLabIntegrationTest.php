<?php

namespace Tests\Feature;

use App\Exceptions\RedisCommandException;
use App\Services\RedisLabService;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedisLabIntegrationTest extends TestCase
{
    private RedisLabService $service;

    private string $testKey;

    private bool $safeToCleanup = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Prevent accidental execution against application data.

        $this->assertTrue(
            app()->environment('testing')
        );

        $this->assertSame(
            3,
            (int) config('database.redis.lab.database')
        );

        $this->assertSame(
            'eventflow:test:',
            config('database.redis.lab.prefix')
        );

        $client = Redis::connection('lab')->client();

        $this->assertSame(
            3,
            $client->getDBNum()
        );

        $this->assertSame(
            'eventflow:test:',
            $client->getOption(\Redis::OPT_PREFIX)
        );

        $this->service = app(
            RedisLabService::class
        );

        $this->testKey = 'integration:'
            . bin2hex(random_bytes(12));

        $this->safeToCleanup = true;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->safeToCleanup) {
                $this->service->deleteKey(
                    $this->testKey
                );
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_string_can_be_stored_and_retrieved(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['EventFlow']
        );

        $response = $this->service->executeOperation(
            'GET',
            $this->testKey
        );

        $this->assertSame(
            'EventFlow',
            $response['result']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame(
            'string',
            $details['type']
        );
    }

    public function test_counter_can_be_incremented_and_decremented(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['10']
        );

        $increment = $this->service->executeOperation(
            'INCR',
            $this->testKey
        );

        $this->assertSame(
            11,
            $increment['result']
        );

        $decrement = $this->service->executeOperation(
            'DECR',
            $this->testKey
        );

        $this->assertSame(
            10,
            $decrement['result']
        );
    }

    public function test_hash_fields_can_be_stored_and_retrieved(): void
    {
        $this->service->executeOperation(
            'HSET',
            $this->testKey,
            ['name', 'EventFlow']
        );

        $this->service->executeOperation(
            'HSET',
            $this->testKey,
            ['type', 'Backend Lab']
        );

        $response = $this->service->executeOperation(
            'HGET',
            $this->testKey,
            ['name']
        );

        $this->assertSame(
            'EventFlow',
            $response['result']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame('hash', $details['type']);
        $this->assertSame(2, $details['size']);
    }

    public function test_list_preserves_item_order(): void
    {
        $this->service->executeOperation(
            'RPUSH',
            $this->testKey,
            ['Order-002']
        );

        $this->service->executeOperation(
            'LPUSH',
            $this->testKey,
            ['Order-001']
        );

        $this->service->executeOperation(
            'RPUSH',
            $this->testKey,
            ['Order-003']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame('list', $details['type']);
        $this->assertSame(3, $details['size']);

        $this->assertSame(
            [
                'Order-001',
                'Order-002',
                'Order-003',
            ],
            $details['value']
        );
    }

    public function test_set_does_not_allow_duplicate_members(): void
    {
        $this->service->executeOperation(
            'SADD',
            $this->testKey,
            ['Laravel']
        );

        $duplicate = $this->service->executeOperation(
            'SADD',
            $this->testKey,
            ['Laravel']
        );

        $this->assertSame(
            0,
            $duplicate['result']
        );

        $this->service->executeOperation(
            'SADD',
            $this->testKey,
            ['Redis']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame('set', $details['type']);
        $this->assertSame(2, $details['size']);

        $this->assertEqualsCanonicalizing(
            ['Laravel', 'Redis'],
            $details['value']
        );

        $this->service->executeOperation(
            'SREM',
            $this->testKey,
            ['Laravel']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame(1, $details['size']);
    }

    public function test_sorted_set_orders_members_by_score(): void
    {
        $this->service->executeOperation(
            'ZADD',
            $this->testKey,
            ['200', 'David']
        );

        $this->service->executeOperation(
            'ZADD',
            $this->testKey,
            ['100', 'John']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame('zset', $details['type']);
        $this->assertSame(2, $details['size']);

        $this->assertSame(
            [
                [
                    'member' => 'John',
                    'score' => 100.0,
                ],
                [
                    'member' => 'David',
                    'score' => 200.0,
                ],
            ],
            $details['value']
        );

        $this->service->executeOperation(
            'ZREM',
            $this->testKey,
            ['John']
        );

        $details = $this->service->getKeyDetails(
            $this->testKey
        );

        $this->assertSame(1, $details['size']);
    }

    public function test_key_expiration_can_be_set(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['Temporary value']
        );

        $response = $this->service->updateTtl(
            $this->testKey,
            60
        );

        $this->assertTrue($response['exists']);
        $this->assertTrue($response['updated']);

        $this->assertGreaterThan(
            0,
            $response['ttl']
        );

        $this->assertLessThanOrEqual(
            60,
            $response['ttl']
        );
    }

    public function test_key_expiration_can_be_removed(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['Persistent value']
        );

        $this->service->updateTtl(
            $this->testKey,
            60
        );

        $response = $this->service->updateTtl(
            $this->testKey,
            null
        );

        $this->assertTrue($response['exists']);
        $this->assertSame(-1, $response['ttl']);
        $this->assertFalse($response['has_expiration']);
    }

    public function test_key_can_be_deleted(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['Delete me']
        );

        $response = $this->service->deleteKey(
            $this->testKey
        );

        $this->assertTrue(
            $response['deleted']
        );

        $this->assertNull(
            $this->service->getKeyDetails(
                $this->testKey
            )
        );
    }

    public function test_missing_key_returns_null(): void
    {
        $response = $this->service->executeOperation(
            'GET',
            $this->testKey
        );

        $this->assertNull(
            $response['result']
        );
    }

    public function test_wrong_key_type_throws_command_exception(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['String value']
        );

        $this->expectException(
            RedisCommandException::class
        );

        $this->service->executeOperation(
            'HSET',
            $this->testKey,
            ['name', 'EventFlow']
        );
    }

    public function test_invalid_counter_throws_command_exception(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['Not a number']
        );

        $this->expectException(
            RedisCommandException::class
        );

        $this->service->executeOperation(
            'INCR',
            $this->testKey
        );
    }

    public function test_key_can_be_discovered_using_scan(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['Discover me']
        );

        $cursor = '0';

        $discoveredKeys = [];

        $iterations = 0;

        do {
            $response = $this->service->getKeys(
                $cursor,
                20
            );

            foreach ($response['keys'] as $key) {
                $discoveredKeys[] = $key['key'];
            }

            $cursor = (string) $response['next_cursor'];

            $iterations++;

            $this->assertLessThan(
                1000,
                $iterations,
                'SCAN did not complete within the test limit.'
            );

        } while ($cursor !== '0');

        $this->assertContains(
            $this->testKey,
            $discoveredKeys
        );
    }

    public function test_redis_statistics_are_available(): void
    {
        $stats = $this->service->getStats();

        $this->assertSame(
            3,
            $stats['database']['index']
        );

        $this->assertNotEmpty(
            $stats['server']['version']
        );

        $this->assertGreaterThan(
            0,
            $stats['memory']['used_bytes']
        );

        $this->assertGreaterThanOrEqual(
            0,
            $stats['latency_ms']
        );
    }

    public function test_key_actually_expires(): void
    {
        $this->service->executeOperation(
            'SET',
            $this->testKey,
            ['Temporary value']
        );

        $this->service->updateTtl(
            $this->testKey,
            1
        );

        $deadline = hrtime(true) + 3_000_000_000;

        do {
            $details = $this->service->getKeyDetails(
                $this->testKey
            );

            if ($details === null) {
                break;
            }

            usleep(100_000);

        } while (hrtime(true) < $deadline);

        $this->assertNull($details);
    }
}
