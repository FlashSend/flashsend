<?php

namespace App\Http\Controllers;

use App\Models\FileRequest;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Richieste di file ("chiedimi un file").
 *
 * Chi chiede (nel suo browser):
 *   - genera una coppia di chiavi ECDH P-256 e una chiave AES per il titolo;
 *   - POST /api/requests con il titolo cifrato → uuid + token della casella;
 *   - ottiene due link:
 *       /r/{uuid}#k=…&pk=…          da mandare ai clienti (chiave del titolo + chiave pubblica)
 *       /r/{uuid}/casella#k=…&sk=…&t=…  solo per sé (chiave privata + token)
 *
 * Chi carica: usa il normale upload cifrato (POST /api/transfers/multipart/init con
 * request_uuid + wrapped_key). Il server non vede né la chiave pubblica né quella privata:
 * conserva solo la chiave del file avvolta, che può aprire soltanto il richiedente.
 */
class FileRequestController extends Controller
{
    public function __construct(
        private readonly Turnstile $turnstile,
        private readonly AbuseGuard $abuse,
    ) {}

    /** Pagina per creare una richiesta. */
    public function create(): Response
    {
        return response()->view('requests.create');
    }

    public function store(Request $request): JsonResponse
    {
        $this->abuse->ensureNotBlocked($request->ip());

        $data = $request->validate([
            'encrypted_meta' => ['required', 'string', 'max:8192', 'regex:/^[A-Za-z0-9_-]+$/'],
            'expiry_days' => ['nullable', 'integer', Rule::in(config('filedrop.request_expiry_days'))],
        ]);

        $this->turnstile->verify($request->input('cf_turnstile_response'), $request->ip(), 'request');

        $days = (int) ($data['expiry_days'] ?? config('filedrop.default_request_expiry_days'));
        $token = Str::random(48);

        $fileRequest = new FileRequest([
            'encrypted_meta' => $data['encrypted_meta'],
            'owner_token_hash' => hash('sha256', $token),
            'max_uploads' => (int) config('filedrop.request_max_uploads'),
            'creator_ip_hash' => AbuseGuard::hashIp($request->ip()),
            'expires_at' => now()->addDays($days),
        ]);
        $fileRequest->uuid = (string) Str::uuid7();
        $fileRequest->save();

        return response()->json([
            'uuid' => $fileRequest->uuid,
            'owner_token' => $token,   // va solo nel link della casella, dopo il #
            'upload_url' => route('requests.show', $fileRequest),
            'inbox_url' => route('requests.inbox', $fileRequest),
            'expires_at' => $fileRequest->expires_at->toIso8601String(),
            'max_uploads' => $fileRequest->max_uploads,
        ], Response::HTTP_CREATED);
    }

    /** Pagina di caricamento per i clienti. */
    public function show(FileRequest $fileRequest): Response
    {
        return response()
            ->view('requests.upload', ['fileRequest' => $fileRequest], $fileRequest->isOpen() ? 200 : 410)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** Casella del richiedente (il token e la chiave privata sono nel #). */
    public function inboxPage(FileRequest $fileRequest): Response
    {
        return response()
            ->view('requests.inbox', ['fileRequest' => $fileRequest])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** Elenco dei file ricevuti (solo con il token della casella). */
    public function inbox(Request $request, FileRequest $fileRequest): JsonResponse
    {
        $this->authorizeOwner($request, $fileRequest);

        $files = $fileRequest->transfers()
            ->where('status', Transfer::STATUS_READY)
            ->where('expires_at', '>', now())
            ->whereNull('disabled_at')
            ->latest('completed_at')
            ->get()
            ->map(fn (Transfer $t) => [
                'uuid' => $t->uuid,
                'encrypted_meta' => $t->encrypted_meta,
                'wrapped_key' => $t->wrapped_key,
                'size_bytes' => $t->size_bytes,
                'size_human' => $t->humanSize(),
                'completed_at' => $t->completed_at?->toIso8601String(),
                'expires_at' => $t->expires_at->toIso8601String(),
                'download_count' => $t->download_count,
                'url' => route('transfers.show', $t),   // senza chiave: la casella aggiunge #key=… in locale
            ]);

        return response()->json([
            'open' => $fileRequest->isOpen(),
            'closed' => $fileRequest->closed_at !== null,
            'expires_at' => $fileRequest->expires_at->toIso8601String(),
            'uploads_count' => $fileRequest->uploads_count,
            'max_uploads' => $fileRequest->max_uploads,
            'files' => $files,
        ]);
    }

    /** Il richiedente chiude la richiesta: niente più caricamenti (i file ricevuti restano). */
    public function close(Request $request, FileRequest $fileRequest): JsonResponse
    {
        $this->authorizeOwner($request, $fileRequest);

        if ($fileRequest->closed_at === null) {
            $fileRequest->forceFill(['closed_at' => now()])->save();
        }

        return response()->json(['closed' => true]);
    }

    private function authorizeOwner(Request $request, FileRequest $fileRequest): void
    {
        abort_unless($fileRequest->checkOwnerToken($request->input('owner_token')), Response::HTTP_NOT_FOUND);
    }
}
