<?php

namespace App\Http\Controllers;

use App\Services\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /health: 200 {"status":"ok"} oppure 503 {"status":"error"}.
 * Il dettaglio dei controlli si vede solo con l'header "Authorization: Bearer <HEALTH_TOKEN>".
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthCheck $health): JsonResponse
    {
        $checks = $health->run();
        $ok = ! in_array(false, array_column($checks, 'ok'), true);
        $body = ['status' => $ok ? 'ok' : 'error'];

        $token = (string) config('filedrop.health_token');
        if ($token !== '' && hash_equals($token, (string) $request->bearerToken())) {
            $body['checks'] = $checks;
        }

        return response()->json($body, $ok ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
