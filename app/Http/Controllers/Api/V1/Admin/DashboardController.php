<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardStatsService $stats) {}

    /** GET /admin/dashboard — admin only; aggregate stats in one DB round-trip. */
    public function index(): JsonResponse
    {
        // Explicit gate check — also guarded by the route's role middleware.
        Gate::authorize('access-admin-dashboard');

        return response()->json(['data' => $this->stats->stats()]);
    }
}
