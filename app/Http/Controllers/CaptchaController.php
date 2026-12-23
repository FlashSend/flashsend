<?php

namespace App\Http\Controllers;

use App\Services\Turnstile;
use App\Support\CaptchaFrame;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Riquadro isolato con la verifica anti-bot (vedi App\Support\CaptchaFrame). Niente sessione né cookie. */
class CaptchaController extends Controller
{
    public const ACTIONS = ['upload', 'report', 'request'];

    public function __invoke(Request $request): Response
    {
        $action = $request->query('action');
        $lang = $request->query('lang');

        abort_unless(Turnstile::enabled() && in_array($action, self::ACTIONS, true), 404);

        return response()->view('captcha', [
            'config' => [
                'siteKey' => Turnstile::siteKey(),
                'action' => $action,
                'lang' => is_string($lang) && array_key_exists($lang, config('filedrop.locales')) ? $lang : 'auto',
                'parents' => CaptchaFrame::parents(),
            ],
        ]);
    }
}
