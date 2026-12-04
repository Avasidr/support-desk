<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Services\Dashboard\DashboardMetrics;
use Illuminate\Http\Resources\Json\JsonResource;

final class DashboardController extends Controller
{
    public function __construct(private DashboardMetrics $metrics) {}

    public function summary(DashboardRequest $request, string $scope): JsonResource
    {
        return new JsonResource($this->metrics->summary($request->user(), $scope, $request->validated()));
    }

    public function history(DashboardRequest $request, string $scope): JsonResource
    {
        return new JsonResource($this->metrics->history($request->user(), $scope, $request->validated()));
    }
}
