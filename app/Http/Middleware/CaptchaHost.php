<?php

namespace App\Http\Middleware;

use App\Support\CaptchaFrame;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'host della verifica anti-bot serve solo il riquadro, e il riquadro sta solo lì: se il sito
 * rispondesse anche da quell'origine, lo script di Turnstile potrebbe leggerne pagine e localStorage.
 */
class CaptchaHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = CaptchaFrame::host();

        if ($host !== '') {
            $onCaptchaHost = strtolower($request->getHost()) === $host;
            abort_if($onCaptchaHost !== $request->is(CaptchaFrame::PATH), 404);
        }

        return $next($request);
    }
}
