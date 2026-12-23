<?php

namespace App\Http\Controllers\Admin;

use App\Models\Feedback;
use App\Services\Admin\AuditLog;
use App\Services\SiteStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeedbackAdminController extends AdminController
{
    public function index(Request $request, SiteStats $stats): View
    {
        $view = in_array($request->query('vista'), ['tutti', 'commenti'], true) ? $request->query('vista') : 'nuovi';

        return $this->page('feedback', [
            'view' => $view,
            'items' => Feedback::query()
                ->when($view === 'nuovi', fn ($q) => $q->whereNull('handled_at'))
                ->when($view === 'commenti', fn ($q) => $q->whereNotNull('comment'))
                ->latest()->orderByDesc('id')->paginate(50)->withQueryString(),
            'days' => 30,
            'series' => $stats->daily(30),
            'o' => $stats->overview(),
            'feedback' => $stats->feedback(),
        ]);
    }

    /** Segna come gestito, o di nuovo da gestire. */
    public function update(Feedback $feedback, AuditLog $audit): RedirectResponse
    {
        $feedback->forceFill(['handled_at' => $feedback->handled_at ? null : now()])->save();
        $audit->record('feedback', '#'.$feedback->id, ['stato' => $feedback->handled_at ? 'gestito' : 'da gestire']);

        return back()->with('status', $feedback->handled_at ? 'Feedback segnato come gestito.' : 'Feedback di nuovo da gestire.');
    }

    public function handleAll(AuditLog $audit): RedirectResponse
    {
        $n = Feedback::query()->whereNull('handled_at')->update(['handled_at' => now()]);
        $audit->record('feedback', null, ['stato' => 'gestiti', 'quanti' => $n]);

        return back()->with('status', "Feedback segnati come gestiti: {$n}.");
    }
}
