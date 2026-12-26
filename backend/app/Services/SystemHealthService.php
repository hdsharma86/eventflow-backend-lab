<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Throwable;
use Illuminate\Support\Facades\Http;

class SystemHealthService
{
    /**
     * Collect application and infrastructure health.
     */
    public function getHealth(): array
    {
        return [
            'runtime' => $this->getRuntimeInformation(),

            'services' => [
                'laravel' => $this->checkLaravel(),
                'mysql' => $this->checkMySQL(),
                'redis' => $this->checkRedis(),
                'rabbitmq' => $this->checkRabbitMQ(),
                'kafka' => $this->checkKafka(),
                'docker' => $this->checkDocker(),
                'node' => $this->checkNode(),
            ],

            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Retrieve application runtime information.
     */
    private function getRuntimeInformation(): array
    {
        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'timezone' => config('app.timezone'),
        ];
    }

    /**
     * Check Laravel application availability.
     */
    private function checkLaravel(): array
    {
        return [
            'status' => 'online',
            'latency_ms' => null,
        ];
    }

    /**
     * Check MySQL database connectivity.
     */
    private function checkMySQL(): array
    {
        return $this->checkConnection(function () {
            DB::connection('mysql')->select('SELECT 1');
        });
    }

    /**
     * Check Redis server connectivity.
     */
    private function checkRedis(): array
    {
        return $this->checkConnection(function () {
            $response = Redis::connection()->ping();

            if (
                $response !== true
                && strtoupper((string) $response) !== 'PONG'
                && strtoupper((string) $response) !== '+PONG'
            ) {
                throw new RuntimeException(
                    'Unexpected Redis ping response.'
                );
            }
        });
    }

    /**
     * RabbitMQ connectivity will be implemented later.
     */
    private function checkRabbitMQ(): array
    {
        return $this->checkConnection(function () {
            $host = config('services.rabbitmq.host');
            $port = config('services.rabbitmq.management_port');

            $response = Http::withBasicAuth(
                config('services.rabbitmq.user'),
                config('services.rabbitmq.password')
            )
                ->connectTimeout(2)
                ->timeout(3)
                ->get(
                    "http://{$host}:{$port}/api/health/checks/ready-to-serve-clients"
                );

            $response->throw();

            return $response->json('status') === 'ok';
        });
    }
    /**
     * Kafka connectivity will be implemented later.
     */
    private function checkKafka(): array
    {
        return $this->checkConnection(function () {
            $host = config('kafka.host', 'kafka');

            $port = (int) config('kafka.port', 29092);

            $timeout = (float) config(
                'kafka.connection_timeout',
                3
            );

            $connection = @fsockopen(
                $host,
                $port,
                $errorCode,
                $errorMessage,
                $timeout
            );

            if ($connection === false) {
                throw new RuntimeException(
                    "Kafka connection failed: {$errorMessage}"
                );
            }

            fclose($connection);
        });
    }

    private function checkNode(): array
    {
        return $this->checkConnection(function () {
            $response = Http::connectTimeout(2)
                ->timeout(3)
                ->get('http://node:5173/@vite/client');

            return $response->successful();
        });
    }

    private function checkDocker(): array
    {
        return [
            'status' => file_exists('/.dockerenv')
                ? 'online'
                : 'unknown',
            'latency_ms' => null,
        ];
    }

    /**
     * Execute a connectivity check and measure latency.
     */
    private function checkConnection(Closure $callback): array
    {
        $startedAt = hrtime(true);

        try {
            $result = $callback();

            if ($result === false) {
                throw new RuntimeException(
                    'Service connectivity check failed.'
                );
            }
            return [
                'status' => 'connected',
                'latency_ms' => $this->elapsedMilliseconds(
                    $startedAt
                ),
            ];

        } catch (Throwable $exception) {
            report($exception);

            return [
                'status' => 'disconnected',
                'latency_ms' => null,
            ];
        }
    }

    /**
     * Convert elapsed nanoseconds into milliseconds.
     */
    private function elapsedMilliseconds(
        int|float $startedAt
    ): float {
        return round(
            (hrtime(true) - $startedAt) / 1_000_000,
            2
        );
    }

    /**
     * Return the status of an unconfigured service.
     */
    private function notConfigured(): array
    {
        return [
            'status' => 'not_configured',
            'latency_ms' => null,
        ];
    }
}
