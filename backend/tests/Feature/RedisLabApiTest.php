<?php

namespace Tests\Feature;

use App\Exceptions\RedisCommandException;
use App\Services\RedisLabService;
use Mockery\MockInterface;
use Tests\TestCase;

class RedisLabApiTest extends TestCase
{
    private const BASE_URL = '/api/v1/redis';

    public function test_statistics_endpoint_returns_success(): void
    {
        $stats = [
            'server' => [
                'version' => '8.0.0',
            ],
            'database' => [
                'index' => 2,
                'total_keys' => 5,
            ],
            'latency_ms' => 0.25,
        ];

        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) use ($stats) {
                $mock->shouldReceive('getStats')
                    ->once()
                    ->andReturn($stats);
            }
        );

        $this->getJson(self::BASE_URL.'/stats')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.database.index', 2)
            ->assertJsonPath('data.database.total_keys', 5);
    }

    public function test_key_explorer_uses_default_parameters(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('getKeys')
                    ->once()
                    ->with('0', 20)
                    ->andReturn([
                        'keys' => [],
                        'next_cursor' => '0',
                        'completed' => true,
                    ]);
            }
        );

        $this->getJson(self::BASE_URL.'/keys')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.completed', true);
    }

    public function test_invalid_scan_count_is_rejected(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldNotReceive('getKeys');
            }
        );

        $this->getJson(self::BASE_URL.'/keys?count=500')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['count']);
    }

    public function test_key_details_are_returned(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('getKeyDetails')
                    ->once()
                    ->with('product:101')
                    ->andReturn([
                        'key' => 'product:101',
                        'type' => 'string',
                        'value' => 'Laptop',
                        'ttl' => -1,
                    ]);
            }
        );

        $this->getJson(
            self::BASE_URL.'/keys/product:101'
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'string')
            ->assertJsonPath('data.value', 'Laptop');
    }

    public function test_missing_key_returns_not_found(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('getKeyDetails')
                    ->once()
                    ->with('missing-key')
                    ->andReturn(null);
            }
        );

        $this->getJson(
            self::BASE_URL.'/keys/missing-key'
        )
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'Redis key not found.'
            );
    }

    public function test_valid_redis_operation_is_executed(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('executeOperation')
                    ->once()
                    ->with('SET', 'company', ['EventFlow'])
                    ->andReturn([
                        'command' => 'SET',
                        'key' => 'company',
                        'result' => true,
                    ]);
            }
        );

        $this->postJson(
            self::BASE_URL.'/operations',
            [
                'command' => 'set',
                'key' => 'company',
                'arguments' => ['EventFlow'],
            ]
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.command', 'SET');
    }

    public function test_restricted_command_is_rejected(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldNotReceive('executeOperation');
            }
        );

        $this->postJson(
            self::BASE_URL.'/operations',
            [
                'command' => 'FLUSHALL',
                'key' => 'test',
                'arguments' => [],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['command']);
    }

    public function test_incorrect_argument_count_is_rejected(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldNotReceive('executeOperation');
            }
        );

        $this->postJson(
            self::BASE_URL.'/operations',
            [
                'command' => 'HSET',
                'key' => 'employee:101',
                'arguments' => ['name'],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['arguments']);
    }

    public function test_redis_command_error_returns_422(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('executeOperation')
                    ->once()
                    ->andThrow(
                        new RedisCommandException(
                            'HSET',
                            'WRONGTYPE Operation against a key holding the wrong kind of value'
                        )
                    );
            }
        );

        $this->postJson(
            self::BASE_URL.'/operations',
            [
                'command' => 'HSET',
                'key' => 'company',
                'arguments' => ['name', 'EventFlow'],
            ]
        )
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'The selected command is incompatible with the Redis key type.'
            );
    }

    public function test_redis_failure_returns_503(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('getStats')
                    ->once()
                    ->andThrow(
                        new \RedisException(
                            'Connection refused'
                        )
                    );
            }
        );

        $this->getJson(self::BASE_URL.'/stats')
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_key_expiration_can_be_updated(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('updateTtl')
                    ->once()
                    ->with('company', 60)
                    ->andReturn([
                        'exists' => true,
                        'updated' => true,
                        'ttl' => 60,
                    ]);
            }
        );

        $this->patchJson(
            self::BASE_URL.'/keys/company/ttl',
            ['seconds' => 60]
        )
            ->assertOk()
            ->assertJsonPath('data.ttl', 60);
    }

    public function test_key_expiration_can_be_removed(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('updateTtl')
                    ->once()
                    ->with('company', null)
                    ->andReturn([
                        'exists' => true,
                        'updated' => true,
                        'ttl' => -1,
                    ]);
            }
        );

        $this->patchJson(
            self::BASE_URL.'/keys/company/ttl',
            ['seconds' => null]
        )
            ->assertOk()
            ->assertJsonPath('data.ttl', -1);
    }

    public function test_missing_expiration_field_is_rejected(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldNotReceive('updateTtl');
            }
        );

        $this->patchJson(
            self::BASE_URL.'/keys/company/ttl',
            []
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['seconds']);
    }

    public function test_empty_expiration_value_is_rejected(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldNotReceive('updateTtl');
            }
        );

        $this->patchJson(
            self::BASE_URL.'/keys/company/ttl',
            ['seconds' => '']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['seconds']);
    }

    public function test_key_can_be_deleted(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('deleteKey')
                    ->once()
                    ->with('company')
                    ->andReturn([
                        'key' => 'company',
                        'deleted' => true,
                    ]);
            }
        );

        $this->deleteJson(
            self::BASE_URL.'/keys/company'
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.deleted', true);
    }

    public function test_whitespace_is_preserved(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('executeOperation')
                    ->once()
                    ->with('SET', 'company', ['  EventFlow  '])
                    ->andReturn([
                        'result' => true,
                    ]);
            }
        );

        $this->postJson(
            self::BASE_URL.'/operations',
            [
                'command' => 'SET',
                'key' => 'company',
                'arguments' => ['  EventFlow  '],
            ]
        )->assertOk();
    }

    public function test_empty_redis_string_is_preserved(): void
    {
        $this->mock(
            RedisLabService::class,
            function (MockInterface $mock) {
                $mock->shouldReceive('executeOperation')
                    ->once()
                    ->with('SET', 'company', [''])
                    ->andReturn([
                        'result' => true,
                    ]);
            }
        );

        $this->postJson(
            self::BASE_URL.'/operations',
            [
                'command' => 'SET',
                'key' => 'company',
                'arguments' => [''],
            ]
        )->assertOk();
    }
}
