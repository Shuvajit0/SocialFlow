<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminStats;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function __invoke(AdminStats $stats): Response
    {
        return Inertia::render('admin/dashboard', [
            'stats' => $stats->dashboard(),
            'horizonUrl' => url((string) config('horizon.path', 'horizon')),
        ]);
    }
}
