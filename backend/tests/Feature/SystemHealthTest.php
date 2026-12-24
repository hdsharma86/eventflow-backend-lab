<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    /**
     * Mock successful infrastructure connections.
     */
    private function mockHealthyServices(): void
    {
        DB::shouldReceive('connection')
            ->with('mysql')
            ->andReturnSelf();

        DB::shouldReceive('select')
            ->with('SELECT 1')
            ->andReturn([(object) ['1' => 1]]);

        Redis::shouldReceive('connection')
            ->andReturnSelf();

        Redis::shouldReceive('ping')
            ->andReturn(true);
    }

    public function test_ping_endpoint_is_available(): void
    {
        $this->getJson('/api/v1/ping')
            ->assertOk()
            ->assertJsonPath('status', 'online')
            ->assertJsonStructure([
                'application',
                'status',
                'timestamp',
            ]);
    }

    public function test_health_endpoint_returns_expected_structure(): void
    {
        $this->mockHealthyServices();

        $this->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonStructure([
                'runtime' => [
                    'php_version',
                    'laravel_version',
                    'environment',
                    'timezone',
                ],
                'services' => [
                    'laravel' => [
                        'status',
                        'latency_ms',
                    ],
                    'mysql' => [
                        'status',
                        'latency_ms',
                    ],
                    'redis' => [
                        'status',
                        'latency_ms',
                    ],
                    'rabbitmq' => [
                        'status',
                        'latency_ms',
                    ],
                    'kafka' => [
                        'status',
                        'latency_ms',
                    ],
                ],
                'checked_at',
            ]);
    }

    public function test_healthy_services_are_reported_correctly(): void
    {
        $this->mockHealthyServices();

        $this->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonPath(
                'services.laravel.status',
                'online'
            )
            ->assertJsonPath(
                'services.mysql.status',
                'connected'
            )
            ->assertJsonPath(
                'services.redis.status',
                'connected'
            );
    }

    public function test_unconfigured_services_are_reported_correctly(): void
    {
        $this->mockHealthyServices();

        $this->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonPath(
                'services.rabbitmq.status',
                'not_configured'
            )
            ->assertJsonPath(
                'services.kafka.status',
                'not_configured'
            );
    }

    public function test_service_latency_is_numeric(): void
    {
        $this->mockHealthyServices();

        $response = $this->getJson('/api/v1/system/health')
            ->assertOk();

        $mysqlLatency = $response->json(
            'services.mysql.latency_ms'
        );

        $redisLatency = $response->json(
            'services.redis.latency_ms'
        );

        $this->assertIsNumeric($mysqlLatency);
        $this->assertIsNumeric($redisLatency);

        $this->assertGreaterThanOrEqual(0, $mysqlLatency);
        $this->assertGreaterThanOrEqual(0, $redisLatency);
    }

    public function test_redis_failure_does_not_break_health_endpoint(): void
    {
        DB::shouldReceive('connection')
            ->with('mysql')
            ->andReturnSelf();

        DB::shouldReceive('select')
            ->with('SELECT 1')
            ->andReturn([(object) ['1' => 1]]);

        Redis::shouldReceive('connection')
            ->andThrow(
                new RuntimeException('Simulated Redis failure')
            );

        $this->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonPath(
                'services.redis.status',
                'disconnected'
            )
            ->assertJsonPath(
                'services.redis.latency_ms',
                null
            )
            ->assertJsonPath(
                'services.mysql.status',
                'connected'
            )
            ->assertJsonPath(
                'services.laravel.status',
                'online'
            );
    }

    public function test_mysql_failure_does_not_break_health_endpoint(): void
    {
        DB::shouldReceive('connection')
            ->with('mysql')
            ->andThrow(
                new RuntimeException('Simulated MySQL failure')
            );

        Redis::shouldReceive('connection')
            ->andReturnSelf();

        Redis::shouldReceive('ping')
            ->andReturn(true);

        $this->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonPath(
                'services.mysql.status',
                'disconnected'
            )
            ->assertJsonPath(
                'services.mysql.latency_ms',
                null
            )
            ->assertJsonPath(
                'services.redis.status',
                'connected'
            )
            ->assertJsonPath(
                'services.laravel.status',
                'online'
            );
    }

    public function test_health_response_is_not_cached(): void
    {
        $this->mockHealthyServices();

        $response = $this->getJson('/api/v1/system/health')
            ->assertOk();

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );
    }
}
