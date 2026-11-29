<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\Admin\AdminBookingQueryService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AdminDashboardController extends Controller
{
    /**
     * 管理員首頁＝審核工作區：頂部待辦狀態列 + 可篩選的借用列表（預設顯示待審核）。
     */
    public function dashboard(Request $request, AdminBookingQueryService $bookingQuery)
    {
        $filters = $bookingQuery->filtersFrom($request, Booking::STATUS_PENDING);

        return Inertia::render('Admin/Dashboard', [
            'bookings' => $bookingQuery->paginate($filters),
            'filters' => $bookingQuery->filtersForView($filters),
            'summary' => $bookingQuery->summary(),
            'buildings' => $bookingQuery->buildingOptions(),
            'periods' => $bookingQuery->periods(),
        ]);
    }
}
