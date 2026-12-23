<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbuseReport;
use App\Services\TrafficCap;
use Illuminate\View\View;

/** Base delle pagine admin: aggiunge i dati del menu e degli avvisi comuni. */
abstract class AdminController extends Controller
{
    protected function page(string $name, array $data): View
    {
        return view('admin.pages.'.$name, $data + [
            'reportsOpen' => AbuseReport::query()->where('status', AbuseReport::STATUS_OPEN)->count(),
            'trafficStatus' => app(TrafficCap::class)->status(),
        ]);
    }
}
