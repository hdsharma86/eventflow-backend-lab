<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedisTestEnvironmentTest extends TestCase
{
    public function test_redis_testing_configuration_is_isolated(): void
    {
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
    }

    public function test_redis_testing_connection_is_available(): void
    {
        $this->assertTrue(
            app()->environment('testing')
        );

        $this->assertSame(
            3,
            (int) config('database.redis.lab.database')
        );

        $connection = Redis::connection('lab');

        $client = $connection->client();

        $this->assertSame(
            3,
            $client->getDBNum()
        );

        $this->assertSame(
            'eventflow:test:',
            $client->getOption(\Redis::OPT_PREFIX)
        );

        $response = $connection->ping();

        $this->assertTrue(
            $response === true
            || in_array(
                strtoupper((string) $response),
                ['PONG', '+PONG'],
                true
            )
        );
    }
}
