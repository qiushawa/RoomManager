<?php

namespace App\Http\Controllers;

use App\Services\Admin\AdminStatisticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AdminStatisticsController extends Controller
{
    public function statistics(Request $request, AdminStatisticsService $statistics)
    {
        $semesterId = $request->integer('semester') ?: null;

        return Inertia::render('Admin/Statistics', [
            'stats' => $statistics->build($semesterId),
        ]);
    }
}
