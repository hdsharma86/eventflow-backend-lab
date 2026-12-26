<?php

declare(strict_types=1);

namespace App\Services\RabbitMQ;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RabbitMQManagementService
{
    /*
    |--------------------------------------------------------------------------
    | Management API client
    |--------------------------------------------------------------------------
    */

    private function client(): PendingRequest
    {
        $config = config('rabbitmq');

        $management = $config['management'];

        $baseUrl = sprintf(
            '%s://%s:%d/api',
            $management['scheme'],
            $management['host'],
            $management['port']
        );

        return Http::baseUrl($baseUrl)
            ->withBasicAuth(
                $config['user'],
                $config['password']
            )
            ->acceptJson()
            ->connectTimeout(
                $management['timeout']
            )
            ->timeout(
                $management['timeout']
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Execute management API GET request
    |--------------------------------------------------------------------------
    */

    private function get(
        string $endpoint,
        array $query = []
    ): array {
        $response = $this->client()
            ->get(
                ltrim($endpoint, '/'),
                $query
            )
            ->throw()
            ->json();

        if (!is_array($response)) {
            throw new RuntimeException(
                'Invalid RabbitMQ Management API response.'
            );
        }

        return $response;
    }

    /*
    |--------------------------------------------------------------------------
    | Encoded virtual host
    |--------------------------------------------------------------------------
    */

    private function vhost(): string
    {
        return rawurlencode(
            (string) config('rabbitmq.vhost')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Broker overview
    |--------------------------------------------------------------------------
    */

    public function getOverview(): array
    {
        return $this->get('overview');
    }

    /*
    |--------------------------------------------------------------------------
    | Virtual host information
    |--------------------------------------------------------------------------
    */

    public function getVirtualHost(): array
    {
        return $this->get(
            "vhosts/{$this->vhost()}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get queues
    |--------------------------------------------------------------------------
    */

    public function getQueues(): array
    {
        return $this->get(
            "queues/{$this->vhost()}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get specific queue
    |--------------------------------------------------------------------------
    */

    public function getQueue(string $name): array
    {
        $queue = rawurlencode($name);

        return $this->get(
            "queues/{$this->vhost()}/{$queue}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get exchanges
    |--------------------------------------------------------------------------
    */

    public function getExchanges(): array
    {
        return $this->get(
            "exchanges/{$this->vhost()}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get specific exchange
    |--------------------------------------------------------------------------
    */

    public function getExchange(string $name): array
    {
        $exchange = rawurlencode($name);

        return $this->get(
            "exchanges/{$this->vhost()}/{$exchange}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get bindings
    |--------------------------------------------------------------------------
    */

    public function getBindings(): array
    {
        return $this->get(
            "bindings/{$this->vhost()}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get consumers
    |--------------------------------------------------------------------------
    */

    public function getConsumers(): array
    {
        return $this->get(
            "consumers/{$this->vhost()}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get virtual host connections
    |--------------------------------------------------------------------------
    */

    public function getConnections(): array
    {
        return $this->get(
            "vhosts/{$this->vhost()}/connections"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Get RabbitMQ nodes
    |--------------------------------------------------------------------------
    */

    public function getNodes(): array
    {
        return $this->get('nodes');
    }

    /*
    |--------------------------------------------------------------------------
    | Check management API connectivity
    |--------------------------------------------------------------------------
    */

    public function ping(): array
    {
        $startedAt = hrtime(true);

        $overview = $this->getOverview();

        return [
            'connected' => true,

            'rabbitmq_version' => $overview['rabbitmq_version']
                ?? null,

            'management_version' => $overview['management_version']
                ?? null,

            'cluster_name' => $overview['cluster_name']
                ?? null,

            'latency_ms' => round(
                (hrtime(true) - $startedAt) / 1_000_000,
                3
            ),
        ];
    }
}
