<?php

namespace App\Http\Controllers;

use App\Services\Funnel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Riceve un passaggio della home (vedi App\Services\Funnel). Risponde sempre 204, tranne se spenti. */
class FunnelController extends Controller
{
    public function __invoke(Request $request, Funnel $funnel): Response
    {
        abort_unless(Funnel::enabled(), 404);
        $funnel->record($request, (string) $request->query('s'));

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
