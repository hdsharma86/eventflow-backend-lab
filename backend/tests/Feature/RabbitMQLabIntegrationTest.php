<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\RabbitMQ\RabbitMQConnectionFactory;
use App\Services\RabbitMQ\RabbitMQManagementService;
use App\Services\RabbitMQ\RabbitMQReliabilityService;
use App\Services\RabbitMQ\RabbitMQTopologyService;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('rabbitmq')]
class RabbitMQLabIntegrationTest extends TestCase
{
    private RabbitMQReliabilityService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(
            RabbitMQReliabilityService::class
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Connectivity
    |--------------------------------------------------------------------------
    */

    public function test_amqp_connection_is_available(): void
    {
        $factory = app(
            RabbitMQConnectionFactory::class
        );

        $result = $factory->ping();

        $this->assertTrue($result['connected']);

        $this->assertSame(
            config('rabbitmq.vhost'),
            $result['vhost']
        );

        $this->assertGreaterThanOrEqual(
            0,
            $result['latency_ms']
        );
    }

    public function test_management_api_is_available(): void
    {
        $management = app(
            RabbitMQManagementService::class
        );

        $result = $management->ping();

        $this->assertTrue($result['connected']);

        $this->assertNotEmpty(
            $result['rabbitmq_version']
        );

        $this->assertGreaterThanOrEqual(
            0,
            $result['latency_ms']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Message acknowledgement
    |--------------------------------------------------------------------------
    */

    public function test_message_can_be_acknowledged(): void
    {
        $result = $this->service->runAcknowledgement(
            'ack'
        );

        $this->assertTrue(
            $result['verified']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Dead-letter messaging
    |--------------------------------------------------------------------------
    */

    public function test_rejected_message_is_dead_lettered(): void
    {
        $result = $this->service->runDeadLetter(
            'rejected'
        );

        $this->assertTrue(
            $result['verified']
        );
    }

    public function test_expired_message_is_dead_lettered(): void
    {
        $result = $this->service->runDeadLetter(
            'expired'
        );

        $this->assertTrue(
            $result['verified']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Retry mechanism
    |--------------------------------------------------------------------------
    */

    public function test_message_succeeds_on_first_attempt(): void
    {
        $result = $this->service->runRetry(1);

        $this->assertTrue(
            $result['verified']
        );
    }

    public function test_message_succeeds_after_retries(): void
    {
        $result = $this->service->runRetry(3);

        $this->assertTrue(
            $result['verified']
        );
    }

    public function test_exhausted_message_reaches_failure_queue(): void
    {
        $result = $this->service->runRetry(0);

        $this->assertTrue(
            $result['verified']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Idempotency
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_processing_is_prevented(): void
    {
        $result = $this->service->runIdempotency(
            true,
            3
        );

        $this->assertTrue(
            $result['verified']
        );
    }

    public function test_unprotected_duplicate_processing_is_demonstrated(): void
    {
        $result = $this->service->runIdempotency(
            false,
            3
        );

        $this->assertTrue(
            $result['verified']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Consumer failure and recovery
    |--------------------------------------------------------------------------
    */

    public function test_unacknowledged_message_is_recovered(): void
    {
        $result = $this->service->runRecovery();

        $this->assertTrue(
            $result['verified']
        );

        $this->assertFalse(
            $result['first_delivery']['acknowledged']
        );

        $this->assertFalse(
            $result['first_delivery']['redelivered']
        );

        $this->assertTrue(
            $result['second_delivery']['redelivered']
        );

        $this->assertTrue(
            $result['second_delivery']['acknowledged']
        );

        $this->assertSame(
            $result['first_delivery']['message_id'],
            $result['second_delivery']['message_id']
        );

        $this->assertTrue(
            $result['verification']['queue_empty']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Message priority
    |--------------------------------------------------------------------------
    */

    public function test_fifo_and_priority_delivery_order(): void
    {
        $result = $this->service->runPriority();

        $this->assertTrue(
            $result['verified']
        );

        $this->assertSame(
            ['A', 'B', 'C', 'D', 'E'],
            array_column(
                $result['fifo_deliveries'],
                'id'
            )
        );

        $this->assertSame(
            ['B', 'D', 'E', 'C', 'A'],
            array_column(
                $result['priority_deliveries'],
                'id'
            )
        );

        $this->assertSame(
            [5, 4, 3, 2, 1],
            array_column(
                $result['priority_deliveries'],
                'priority'
            )
        );

        $this->assertTrue(
            $result['verification']['fifo_queue_empty']
        );

        $this->assertTrue(
            $result['verification']['priority_queue_empty']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Broker topology
    |--------------------------------------------------------------------------
    */

    public function test_broker_topology_is_available(): void
    {
        $service = app(
            RabbitMQTopologyService::class
        );

        $result = $service->getTopology();

        $this->assertIsArray($result['exchanges']);

        $this->assertIsArray($result['queues']);

        $this->assertIsArray($result['bindings']);

        $this->assertNotEmpty($result['exchanges']);

        $this->assertSame(
            count($result['exchanges']),
            $result['summary']['exchanges']
        );

        $this->assertSame(
            count($result['queues']),
            $result['summary']['queues']
        );

        $this->assertSame(
            count($result['bindings']),
            $result['summary']['bindings']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | API integration
    |--------------------------------------------------------------------------
    */

    public function test_topology_api_returns_successful_response(): void
    {
        $response = $this->getJson(
            '/api/v1/rabbitmq/topology'
        );

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'vhost',
                    'summary',
                    'exchanges',
                    'queues',
                    'bindings',
                    'latency_ms',
                    'checked_at',
                ],
            ]);
    }

    public function test_recovery_api_executes_experiment(): void
    {
        $response = $this->postJson(
            '/api/v1/rabbitmq/reliability/recovery'
        );

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath(
                'data.second_delivery.redelivered',
                true
            );
    }

    public function test_priority_api_executes_experiment(): void
    {
        $response = $this->postJson(
            '/api/v1/rabbitmq/reliability/priority'
        );

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath(
                'data.verification.priority_order_verified',
                true
            );
    }
}
