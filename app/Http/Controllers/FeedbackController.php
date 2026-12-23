<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Feedback 👍/👎 dopo l'upload. Anonimo: non salviamo IP, browser né il file a cui si riferisce.
 * Si legge con: php artisan app:feedback
 */
class FeedbackController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Le API non hanno CSRF: si accetta solo JSON (un form di un altro sito non può mandarlo
        // senza CORS) e, se il browser indica l'origine, solo dal nostro sito.
        abort_unless($request->isJson(), Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        $origin = (string) $request->headers->get('Origin', '');
        if ($origin !== '') {
            $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
            $allowed = array_merge(\App\Services\Turnstile::allowedHostnames(), [strtolower($request->getHost())]);
            abort_unless(in_array($host, $allowed, true), Response::HTTP_FORBIDDEN);
        }

        $data = $request->validate([
            'positive' => ['required', 'boolean'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'context' => ['nullable', 'string', 'in:upload,request'],
        ], [
            'comment.max' => __('Il commento può avere al massimo 1000 caratteri.'),
        ]);

        Feedback::create([
            'positive' => (bool) $data['positive'],
            'comment' => filled($data['comment'] ?? null) ? trim(\App\Support\LinkKey::strip($data['comment'])) : null,
            'context' => $data['context'] ?? 'upload',
        ]);

        return response()->json(['message' => __('Grazie per il feedback!')], Response::HTTP_CREATED);
    }
}
