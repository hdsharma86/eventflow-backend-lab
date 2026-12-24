<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SystemHealthService;
use Illuminate\Http\JsonResponse;

class SystemHealthController extends Controller
{
    public function __construct(
        private readonly SystemHealthService $healthService
    ) {
    }

    public function __invoke(): JsonResponse
    {
        return response()
            ->json($this->healthService->getHealth())
            ->header('Cache-Control', 'no-store');
    }
}
