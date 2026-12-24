<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Redis\RedisKeyIndexRequest;
use App\Http\Requests\Api\V1\Redis\RedisOperationRequest;
use App\Http\Requests\Api\V1\Redis\RedisUpdateTtlRequest;
use App\Services\RedisLabService;
use Closure;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Throwable;
use App\Exceptions\RedisCommandException;

class RedisLabController extends Controller
{
    public function __construct(
        private readonly RedisLabService $redisLabService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Redis Statistics
    |--------------------------------------------------------------------------
    */

    public function stats(): JsonResponse
    {
        return $this->handle(function () {
            return $this->success(
                $this->redisLabService->getStats()
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Redis Key Explorer
    |--------------------------------------------------------------------------
    */

    public function keys(
        RedisKeyIndexRequest $request
    ): JsonResponse {
        return $this->handle(function () use ($request) {
            $data = $this->redisLabService->getKeys(
                $request->cursor(),
                $request->scanCount()
            );

            return $this->success($data);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Redis Key Details
    |--------------------------------------------------------------------------
    */

    public function show(string $key): JsonResponse
    {
        return $this->handle(function () use ($key) {
            $data = $this->redisLabService
                ->getKeyDetails($key);

            if ($data === null) {
                return $this->error(
                    'Redis key not found.',
                    404
                );
            }

            return $this->success($data);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Redis Operations Playground
    |--------------------------------------------------------------------------
    */

    public function execute(
        RedisOperationRequest $request
    ): JsonResponse {
        return $this->handle(function () use ($request) {
            $data = $this->redisLabService
                ->executeOperation(
                    $request->command(),
                    $request->redisKey(),
                    $request->arguments()
                );

            return $this->success(
                $data,
                'Redis operation executed successfully.'
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | TTL Management
    |--------------------------------------------------------------------------
    */

    public function updateTtl(
        RedisUpdateTtlRequest $request
    ): JsonResponse {
        return $this->handle(function () use ($request) {
            $data = $this->redisLabService->updateTtl(
                $request->redisKey(),
                $request->seconds()
            );

            if (!$data['exists']) {
                return $this->error(
                    'Redis key not found.',
                    404
                );
            }

            $message = $request->seconds() === null
                ? 'Redis key is persistent.'
                : 'Redis key expiration updated successfully.';

            return $this->success(
                $data,
                $message
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Key Deletion
    |--------------------------------------------------------------------------
    */

    public function destroy(string $key): JsonResponse
    {
        return $this->handle(function () use ($key) {
            $data = $this->redisLabService
                ->deleteKey($key);

            if (!$data['deleted']) {
                return $this->error(
                    'Redis key not found.',
                    404
                );
            }

            return $this->success(
                $data,
                'Redis key deleted successfully.'
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Private Helpers — Exception Handling
    |--------------------------------------------------------------------------
    */


    private function handle(
        Closure $callback
    ): JsonResponse {
        try {
            return $callback();

        } catch (RedisCommandException $exception) {
            return $this->error(
                $exception->getUserMessage(),
                422
            );

        } catch (InvalidArgumentException $exception) {
            return $this->error(
                'Invalid Redis request.',
                422
            );

        } catch (\RedisException $exception) {
            report($exception);

            return $this->error(
                'Redis service is currently unavailable or unable to process the request.',
                503
            );

        } catch (Throwable $exception) {
            report($exception);

            return $this->error(
                'Unable to process the Redis request.',
                500
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Private Helpers — API Responses
    |--------------------------------------------------------------------------
    */

    private function success(
        array $data,
        ?string $message = null,
        int $status = 200
    ): JsonResponse {
        $response = [
            'success' => true,
            'data' => $data,
        ];

        if ($message !== null) {
            $response['message'] = $message;
        }

        return response()
            ->json(
                $response,
                $status,
                [],
                JSON_INVALID_UTF8_SUBSTITUTE
            )
            ->header('Cache-Control', 'no-store');
    }

    private function error(
        string $message,
        int $status
    ): JsonResponse {
        return response()
            ->json([
                'success' => false,
                'message' => $message,
            ], $status)
            ->header('Cache-Control', 'no-store');
    }
}
