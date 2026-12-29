<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnalyticsRangeRequest;
use App\Services\PlatformAnalytics;
use Illuminate\View\View;

/**
 * F20: the admin's KPI dashboard for a date range
 * (class diagram: Administrator.viewAnalytics(from, to)).
 */
class AnalyticsController extends Controller
{
    public function __invoke(AnalyticsRangeRequest $request, PlatformAnalytics $analytics): View
    {
        $from = $request->from();
        $to = $request->to();

        return view('admin.analytics.index', [
            'from' => $from,
            'to' => $to,
            'report' => $analytics->report($from, $to),
            'presets' => [
                'Last 7 days' => 7,
                'Last 30 days' => 30,
                'Last 90 days' => 90,
            ],
        ]);
    }
}
