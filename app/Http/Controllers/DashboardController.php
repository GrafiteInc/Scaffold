<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the Dashboard.
     *
     * @return View
     */
    public function get(Request $request)
    {
        $images = $request->user()
            ->uploads()
            ->images()
            ->latest('id')
            ->limit(24)
            ->get();

        // TODO: Enable charting again later - it breaks tests
        // $chart = app(\App\View\Charts\CanChart::class)->html();

        $chart = null;

        return view('dashboard', compact('images', 'chart'));
    }
}
