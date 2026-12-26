<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RabbitMQ\RabbitMQLabService;
use App\Services\RabbitMQ\RabbitMQExchangeService;
use App\Services\RabbitMQ\RabbitMQQueueService;
use App\Services\RabbitMQ\RabbitMQPublisherService;
use App\Services\RabbitMQ\RabbitMQConsumerService;
use App\Services\RabbitMQ\RabbitMQReliabilityService;
use App\Services\RabbitMQ\RabbitMQTopologyService;
use Illuminate\Validation\Rule;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;
use OutOfBoundsException;
use Throwable;

class RabbitMQLabController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Dependency injection
    |--------------------------------------------------------------------------
    */

    public function __construct(
        private readonly RabbitMQLabService $labService,
        private readonly RabbitMQExchangeService $exchangeService,
        private readonly RabbitMQQueueService $queueService,
        private readonly RabbitMQPublisherService $publisherService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Dashboard overview
    |--------------------------------------------------------------------------
    */

    public function dashboard(): JsonResponse
    {
        return $this->respond(
            fn () => $this->labService->getDashboard()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | List exchanges
    |--------------------------------------------------------------------------
    */

    public function exchanges(): JsonResponse
    {
        return $this->respond(
            fn () => $this->exchangeService->getExchanges()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Exchange details
    |--------------------------------------------------------------------------
    */

    public function exchangeDetails(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->respond(
            fn () => $this->exchangeService->getExchangeDetails(
                $validated['name'] ?? ''
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Supported exchange types
    |--------------------------------------------------------------------------
    */

    public function exchangeTypes(): JsonResponse
    {
        return $this->respond(
            fn () => $this->exchangeService->getSupportedTypes()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Create exchange
    |--------------------------------------------------------------------------
    */

    public function storeExchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'type' => [
                'required',
                'in:direct,fanout,topic,headers',
            ],
            'durable' => [
                'sometimes',
                'boolean',
            ],
        ]);

        return $this->respond(
            fn () => $this->exchangeService->createExchange(
                $validated['name'],
                $validated['type'],
                (bool) ($validated['durable'] ?? true)
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | List queues
    |--------------------------------------------------------------------------
    */

    public function queues(): JsonResponse
    {
        return $this->respond(
            fn () => $this->queueService->getQueues()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Queue details
    |--------------------------------------------------------------------------
    */

    public function queueDetails(string $name): JsonResponse
    {
        return $this->respond(
            fn () => $this->queueService->getQueueDetails($name)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Create queue
    |--------------------------------------------------------------------------
    */

    public function storeQueue(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'durable' => [
                'sometimes',
                'boolean',
            ],
            'message_ttl' => [
                'nullable',
                'integer',
                'min:0',
                'max:86400000',
            ],
            'max_priority' => [
                'nullable',
                'integer',
                'min:1',
                'max:5',
            ],
        ]);

        return $this->respond(
            fn () => $this->queueService->createQueue(
                $validated['name'],

                (bool) ($validated['durable'] ?? true),

                isset($validated['message_ttl'])
                    ? (int) $validated['message_ttl']
                    : null,

                isset($validated['max_priority'])
                    ? (int) $validated['max_priority']
                    : null
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Create queue binding
    |--------------------------------------------------------------------------
    */

    public function storeBinding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'queue' => [
                'required',
                'string',
                'max:255',
            ],
            'exchange' => [
                'required',
                'string',
                'max:255',
            ],
            'routing_key' => [
                'nullable',
                'string',
                'max:255',
            ],
            'headers' => [
                'sometimes',
                'array',
                'max:11',
            ],
        ]);

        return $this->respond(
            fn () => $this->queueService->bindQueue(
                $validated['queue'],
                $validated['exchange'],
                $validated['routing_key'] ?? '',
                $validated['headers'] ?? []
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Inspect messages
    |--------------------------------------------------------------------------
    */

    public function inspectMessages(
        Request $request,
        string $name
    ): JsonResponse {
        $validated = $request->validate([
            'limit' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        return $this->respond(
            fn () => $this->queueService->inspectMessages(
                $name,
                (int) ($validated['limit'] ?? 10)
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Publish message
    |--------------------------------------------------------------------------
    */

    public function publish(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'exchange' => [
                'nullable',
                'string',
                'max:255',
            ],
            'routing_key' => [
                'nullable',
                'string',
                'max:255',
            ],
            'payload' => [
                'required',
                'array',
            ],
            'options' => [
                'sometimes',
                'array:headers,priority,ttl,persistent,message_id,correlation_id',
            ],
            'options.headers' => [
                'sometimes',
                'array',
                'max:10',
            ],
            'options.priority' => [
                'sometimes',
                'integer',
                'min:0',
                'max:5',
            ],
            'options.ttl' => [
                'nullable',
                'integer',
                'min:0',
                'max:86400000',
            ],
            'options.persistent' => [
                'sometimes',
                'boolean',
            ],
            'options.message_id' => [
                'sometimes',
                'string',
                'max:255',
            ],
            'options.correlation_id' => [
                'sometimes',
                'string',
                'max:255',
            ],
        ]);

        $options = $validated['options'] ?? [];

        if (isset($options['priority'])) {
            $options['priority'] = (int) $options['priority'];
        }

        if (isset($options['ttl'])) {
            $options['ttl'] = (int) $options['ttl'];
        }

        if (isset($options['persistent'])) {
            $options['persistent'] = (bool) $options['persistent'];
        }

        return $this->respond(
            function () use ($validated, $options): JsonResponse {
                $result = $this->publisherService->publish(
                    $validated['exchange'] ?? '',
                    $validated['routing_key'] ?? '',
                    $validated['payload'],
                    $options
                );

                $httpStatus = match ($result['status']) {
                    'routed' => 200,
                    'unroutable' => 422,
                    'rejected' => 502,
                    default => 503,
                };

                return response()->json([
                    'success' => $result['success'],
                    'data' => $result,
                ], $httpStatus);
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Standard API response and error handling
    |--------------------------------------------------------------------------
    */

    private function respond(Closure $callback): JsonResponse
    {
        /*
         * The interactive engineering lab is currently
         * restricted to local and testing environments.
         */

        abort_unless(
            app()->environment('local', 'testing'),
            404
        );

        try {
            $result = $callback();

            if ($result instanceof JsonResponse) {
                return $result;
            }

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);

        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);

        } catch (OutOfBoundsException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 404);

        } catch (RequestException $exception) {
            report($exception);

            $status = $exception->response->status() === 404
                ? 404
                : 502;

            return response()->json([
                'success' => false,

                'message' => $status === 404
                    ? 'RabbitMQ resource not found.'
                    : 'RabbitMQ Management API request failed.',
            ], $status);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to complete RabbitMQ operation.',
            ], 503);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Get RabbitMQ consumers
    |--------------------------------------------------------------------------
    */

    public function consumers(
        RabbitMQConsumerService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        try {
            return response()->json([
                'success' => true,
                'data' => $service->getConsumers(),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to retrieve RabbitMQ consumers.',
            ], 503);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Run acknowledgement experiment
    |--------------------------------------------------------------------------
    */

    public function runAcknowledgement(
        Request $request,
        RabbitMQReliabilityService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        $validated = $request->validate([
            'action' => [
                'required',
                'string',
                Rule::in([
                    'ack',
                    'nack_requeue',
                    'nack_discard',
                ]),
            ],
        ]);

        try {
            $result = $service->runAcknowledgement(
                $validated['action']
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to execute acknowledgement experiment.',
            ], 503);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Run dead-letter experiment
    |--------------------------------------------------------------------------
    */

    public function runDeadLetter(
        Request $request,
        RabbitMQReliabilityService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        $validated = $request->validate([
            'reason' => [
                'required',
                'string',
                Rule::in([
                    'rejected',
                    'expired',
                ]),
            ],
        ]);

        try {
            return response()->json([
                'success' => true,

                'data' => $service->runDeadLetter(
                    $validated['reason']
                ),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,

                'message' =>
                    'Unable to execute dead-letter experiment.',
            ], 503);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Run delayed retry experiment
    |--------------------------------------------------------------------------
    */

    public function runRetry(
        Request $request,
        RabbitMQReliabilityService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        $validated = $request->validate([
            'success_on_attempt' => [
                'required',
                'integer',
                Rule::in([0, 1, 2, 3]),
            ],
        ]);

        try {
            return response()->json([
                'success' => true,

                'data' => $service->runRetry(
                    (int) $validated['success_on_attempt']
                ),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,

                'message' =>
                    'Unable to execute delayed retry experiment.',
            ], 503);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Run idempotency experiment
    |--------------------------------------------------------------------------
    */

    public function runIdempotency(
        Request $request,
        RabbitMQReliabilityService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        $validated = $request->validate([
            'enabled' => [
                'required',
                'boolean',
            ],

            'copies' => [
                'required',
                'integer',
                'min:2',
                'max:10',
            ],
        ]);

        try {
            return response()->json([
                'success' => true,

                'data' => $service->runIdempotency(
                    (bool) $validated['enabled'],
                    (int) $validated['copies']
                ),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,

                'message' =>
                    'Unable to execute idempotency experiment.',
            ], 503);
        }
    }

    public function runRecovery(
        RabbitMQReliabilityService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        try {
            return response()->json([
                'success' => true,
                'data' => $service->runRecovery(),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to execute consumer recovery experiment.',
            ], 503);
        }
    }

    public function runPriority(
    RabbitMQReliabilityService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        try {
            return response()->json([
                'success' => true,
                'data' => $service->runPriority(),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to execute message priority experiment.',
            ], 503);
        }
    }

    public function topology(
        RabbitMQTopologyService $service
    ): JsonResponse {
        abort_unless(
            app()->environment(['local', 'testing']),
            403
        );

        try {
            return response()->json([
                'success' => true,
                'data' => $service->getTopology(),
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to retrieve RabbitMQ topology.',
            ], 503);
        }
    }
}
