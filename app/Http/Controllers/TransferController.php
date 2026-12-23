<?php

namespace App\Http\Controllers;

use App\Models\AbuseReport;
use App\Models\FileRequest;
use App\Models\Transfer;
use App\Services\AbuseGuard;
use App\Services\PasswordGuard;
use App\Services\R2Multipart;
use App\Services\StorageBrake;
use App\Services\TrafficCap;
use App\Services\Turnstile;
use App\Services\UploadQuota;
use App\Support\ClientIp;
use Aws\Exception\AwsException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Transfer cifrati end-to-end con multipart upload diretto su Cloudflare R2.
 *
 * Il server non vede MAI:
 *   - i byte del file (vanno dal browser a R2 e da R2 al browser);
 *   - la chiave AES (vive solo nel frammento #key=… dell'URL, che i browser non inviano);
 *   - nome e tipo del file (arrivano già cifrati in encrypted_meta).
 *
 * Upload:
 *   POST /api/transfers/multipart/init           → crea il multipart su R2 + record "uploading"
 *   POST /api/transfers/{uuid}/multipart/presign-part → URL PUT firmato per una parte (15 min)
 *        (il browser cifra ogni chunk e fa PUT diretto su R2, 3 in parallelo, leggendo l'ETag)
 *   POST /api/transfers/{uuid}/multipart/resume   → dopo una pausa: quali parti sono già su R2
 *   POST /api/transfers/{uuid}/multipart/complete → CompleteMultipartUpload + verifica dimensione
 *   POST /api/transfers/{uuid}/multipart/abort    → AbortMultipartUpload + elimina il record
 *
 * Download:
 *   GET  /t/{uuid}            → pagina (il browser decifra il nome con la chiave nel #)
 *   POST /t/{uuid}/download   → password/scadenza/limite, +1 download, URL GET firmato (15 min)
 *
 *   POST /api/transfers/{uuid}/download/resume → nuovo URL per continuare un download interrotto,
 *                               senza contarne un altro (serve il biglietto dato dalla POST sopra)
 *
 * Mittente (con il token di upload, che resta solo nel suo browser):
 *   POST /api/transfers/{uuid}/status  → ricevuta di download (quante volte, quando)
 *   POST /api/transfers/{uuid}/delete  → elimina subito il file
 *
 * Abusi:
 *   POST /t/{uuid}/report     → segnalazione (DSA "notice and action"); dopo N segnalazioni
 *                               da IP diversi il link si disattiva da solo (il file resta su R2).
 */
class TransferController extends Controller
{
    /** Limite S3/R2 al numero di parti di un multipart upload. */
    private const MAX_PARTS = 10000;

    public function __construct(
        private readonly R2Multipart $r2,
        private readonly UploadQuota $quota,
        private readonly Turnstile $turnstile,
        private readonly AbuseGuard $abuse,
    ) {}

    /* ================================================================== */
    /*  API multipart (JSON)                                               */
    /* ================================================================== */

    public function init(Request $request): JsonResponse
    {
        $this->abuse->ensureNotBlocked($request->ip());

        $data = $request->validate([
            'size_bytes' => ['required', 'integer', 'min:1', 'max:'.config('filedrop.max_size_bytes')],
            // Nome e MIME cifrati nel browser (AES-256-GCM, base64url). Il server li conserva senza poterli leggere.
            // Per i pacchetti di più file contiene anche l'elenco dei file, quindi può essere lungo.
            'encrypted_meta' => ['required', 'string', 'max:'.config('filedrop.max_meta_length'), 'regex:/^[A-Za-z0-9_-]+$/'],
            'expiry_days' => ['nullable', 'integer', Rule::in(config('filedrop.expiry_days'))],
            'max_downloads' => ['nullable', 'integer', Rule::in(config('filedrop.download_limits'))],
            // Password: almeno 8 caratteri, con almeno una lettera e un numero.
            'password' => ['nullable', 'string', 'min:8', 'max:128', 'regex:/\pL/u', 'regex:/\pN/u'],
            // Invio verso una richiesta di file: chiave del file avvolta per il richiedente (ECDH).
            'request_uuid' => ['nullable', 'uuid', 'required_with:wrapped_key'],
            'wrapped_key' => ['nullable', 'string', 'max:512', 'regex:/^[A-Za-z0-9_-]+$/', 'required_with:request_uuid'],
            // Token di download derivato dalla chiave nel browser (HMAC, non rivela la chiave):
            // senza, chi conosce solo l'UUID potrebbe consumare i download limitati.
            'download_token' => ['nullable', 'string', 'size:43', 'regex:/^[A-Za-z0-9_-]+$/'],
        ], [
            'size_bytes.max' => __('Il file supera la dimensione massima consentita.'),
            'password.min' => __('La password deve avere almeno 8 caratteri.'),
            'password.regex' => __('La password deve contenere almeno una lettera e un numero.'),
        ]);

        $fileRequest = null;
        if (filled($data['request_uuid'] ?? null)) {
            $fileRequest = FileRequest::find($data['request_uuid']);
            if (! $fileRequest || ! $fileRequest->isOpen()) {
                throw ValidationException::withMessages(['request_uuid' => __('Questa richiesta di file è scaduta o chiusa.')]);
            }
            // Il richiedente sceglie lui chi scarica: niente password né limiti da chi carica.
            $data['password'] = null;
            $data['max_downloads'] = null;
            $data['expiry_days'] = config('filedrop.default_expiry_days');
        }

        $size = (int) $data['size_bytes'];
        $chunkSize = (int) config('filedrop.chunk_size_bytes');
        $parts = (int) ceil($size / $chunkSize);

        if ($parts > self::MAX_PARTS) {
            throw ValidationException::withMessages(['size_bytes' => __('Troppe parti: aumenta FILEDROP_CHUNK_SIZE_BYTES.')]);
        }

        // Spazio quasi pieno: solo scadenze brevi (App\Services\StorageBrake). Prima del CAPTCHA, che vale una volta sola.
        $days = (int) ($data['expiry_days'] ?? config('filedrop.default_expiry_days'));
        if (! in_array($days, StorageBrake::shortDays(), true) && app(StorageBrake::class)->active($size)) {
            throw ValidationException::withMessages(['expiry_days' => StorageBrake::message()]);
        }

        // CAPTCHA prima della quota: un bot respinto non consuma i limiti giornalieri.
        $this->turnstile->verify($request->input('cf_turnstile_response'), $request->ip(), 'upload');

        // Limiti giornalieri (per IP e totale del sito) sui byte dichiarati.
        // La firma delle parti con Content-Length impedisce di caricare più di quanto dichiarato.
        $quotaKeys = $this->quota->reserve(ClientIp::bucket($request->ip()), $size);

        $uuid = (string) Str::uuid7();
        $uploadToken = Str::random(48);

        // Il prefisso con i giorni permette una Lifecycle Rule per ogni durata.
        $objectKey = sprintf('%s/%dd/%s/payload.enc', config('filedrop.key_prefix'), $days, $uuid);

        // Un posto nella richiesta, in modo atomico (anche con caricamenti in parallelo).
        if ($fileRequest) {
            $taken = FileRequest::whereKey($fileRequest->uuid)
                ->whereNull('closed_at')
                ->whereColumn('uploads_count', '<', 'max_uploads')
                ->increment('uploads_count');
            if ($taken === 0) {
                $this->quota->release($quotaKeys, $size);
                throw ValidationException::withMessages(['request_uuid' => __('Questa richiesta ha già ricevuto il numero massimo di file.')]);
            }
        }

        // Prima il multipart su R2: se fallisce non resta un record orfano nel DB.
        try {
            $uploadId = $this->r2->create($objectKey);
        } catch (AwsException $e) {
            $this->quota->release($quotaKeys, $size);
            if ($fileRequest) {
                FileRequest::whereKey($fileRequest->uuid)->where('uploads_count', '>', 0)->decrement('uploads_count');
            }
            Log::error('CreateMultipartUpload fallito', ['error' => $e->getAwsErrorCode() ?? $e->getMessage()]);
            abort(Response::HTTP_SERVICE_UNAVAILABLE, __('Lo storage R2 non risponde: controlla credenziali, bucket ed endpoint nel .env.'));
        }

        $transfer = new Transfer([
            'original_name' => null,
            'mime_type' => null,
            'object_key' => $objectKey,
            'r2_upload_id' => $uploadId,
            'size_bytes' => $size,
            'is_encrypted' => true,
            'chunk_size_bytes' => $chunkSize,
            'parts_count' => $parts,
            'encrypted_meta' => $data['encrypted_meta'],
            'password_hash' => filled($data['password'] ?? null) ? Hash::make($data['password']) : null,
            'upload_token_hash' => hash('sha256', $uploadToken),
            'uploader_ip_hash' => AbuseGuard::hashIp(ClientIp::bucket($request->ip())),
            'download_token_hash' => filled($data['download_token'] ?? null) ? hash('sha256', $data['download_token']) : null,
            'status' => Transfer::STATUS_UPLOADING,
            'expires_at' => now()->addDays($days),
            'max_downloads' => $data['max_downloads'] ?? null,
            'request_uuid' => $fileRequest?->uuid,
            'wrapped_key' => $fileRequest ? $data['wrapped_key'] : null,
        ]);
        $transfer->uuid = $uuid;
        $transfer->save();

        // Se l'upload viene annullato o resta fermo si restituiscono i byte mai caricati (App\Services\UploadQuota).
        $this->quota->remember($uuid, $quotaKeys, $size);

        return response()->json([
            'uuid' => $uuid,
            'upload_id' => $uploadId,
            'upload_token' => $uploadToken,   // autorizza presign/complete/abort: solo chi ha avviato l'upload
            'chunk_size' => $chunkSize,
            'parts_count' => $parts,
            'expires_at' => $transfer->expires_at->toIso8601String(),
            'resume_until' => $this->resumeUntil($transfer),
        ], Response::HTTP_CREATED);
    }

    /**
     * Riprende un upload dopo una pausa, un'interruzione della rete o la chiusura della pagina:
     * risponde con le parti che R2 ha già, il browser carica solo le altre.
     */
    public function resume(Request $request, Transfer $transfer): JsonResponse
    {
        // La risposta di complete può perdersi per strada: in quel caso il file è già pronto.
        if ($transfer->isReady() && $transfer->checkUploadToken($this->uploadToken($request))) {
            return response()->json(['completed' => true, 'result' => $this->uploadResult($transfer)]);
        }

        $this->authorizeUpload($request, $transfer);
        $this->abuse->ensureNotBlocked($request->ip());

        try {
            $parts = $this->r2->listParts($transfer->object_key, $transfer->r2_upload_id);
        } catch (AwsException $e) {
            // Upload già eliminato da R2 (lifecycle rule): non c'è più nulla da riprendere.
            abort_if($e->getAwsErrorCode() === 'NoSuchUpload', Response::HTTP_CONFLICT, __('Questo upload non è più in corso.'));
            Log::warning('ListParts fallito', ['uuid' => $transfer->uuid, 'error' => $e->getAwsErrorCode()]);
            abort(Response::HTTP_SERVICE_UNAVAILABLE, __('Lo storage non risponde, riprova tra poco.'));
        }

        // Pausa lunga: la quota era tornata disponibile, si prenota di nuovo quello che manca.
        $uploaded = array_sum(array_column($parts, 'Size'));
        if ($this->quota->unpark($transfer->uuid, ClientIp::bucket($request->ip()), $transfer->size_bytes, $uploaded)) {
            Cache::put('upload-progress:'.$transfer->uuid, ['bytes' => $uploaded, 'at' => now()->getTimestamp()], now()->addDays(2));
        }

        return response()->json([
            'completed' => false,
            'chunk_size' => $transfer->chunk_size_bytes,
            'parts_count' => $transfer->parts_count,
            'size_bytes' => $transfer->size_bytes,
            'parts' => array_values(array_filter($parts, fn ($p) => $p['PartNumber'] >= 1 && $p['PartNumber'] <= $transfer->parts_count
                && $p['Size'] === $transfer->encryptedPartSize($p['PartNumber']))),
            'resume_until' => $this->resumeUntil($transfer),
        ]);
    }

    /**
     * URL PUT firmati per una o più parti. Accetta part_number (singolo)
     * oppure part_numbers (fino a 20, per risparmiare round-trip).
     */
    public function presignPart(Request $request, Transfer $transfer): JsonResponse
    {
        $this->authorizeUpload($request, $transfer);
        $this->ensureNotParked($transfer);

        $max = $transfer->parts_count;
        $data = $request->validate([
            'part_number' => ['required_without:part_numbers', 'integer', 'min:1', "max:{$max}"],
            'part_numbers' => ['required_without:part_number', 'array', 'max:20'],
            'part_numbers.*' => ['integer', 'distinct', 'min:1', "max:{$max}"],
        ]);

        $ttl = (int) config('filedrop.part_url_ttl_minutes');
        $signLength = (bool) config('filedrop.sign_part_length');
        $sign = fn (int $n) => $this->r2->presignPart(
            $transfer->object_key,
            $transfer->r2_upload_id,
            $n,
            $ttl,
            $signLength ? $transfer->encryptedPartSize($n) : null,
        );

        if (isset($data['part_number'])) {
            return response()->json(['part_number' => (int) $data['part_number'], 'url' => $sign((int) $data['part_number'])]);
        }

        $urls = [];
        foreach ($data['part_numbers'] as $n) {
            $urls[(int) $n] = $sign((int) $n);
        }

        return response()->json(['urls' => $urls]);
    }

    public function complete(Request $request, Transfer $transfer): JsonResponse
    {
        $this->authorizeUpload($request, $transfer);
        $this->ensureNotParked($transfer);

        $count = $transfer->parts_count;
        $data = $request->validate([
            'parts' => ['required', 'array', "size:{$count}"],
            'parts.*.PartNumber' => ['required', 'integer', 'min:1', "max:{$count}"],
            'parts.*.ETag' => ['required', 'string', 'max:256'],
        ], ['parts.size' => __('Mancano alcune parti del file.')]);

        // Ordine crescente e nessun buco: 1, 2, …, N.
        $parts = collect($data['parts'])
            ->map(fn ($p) => ['PartNumber' => (int) $p['PartNumber'], 'ETag' => (string) $p['ETag']])
            ->sortBy('PartNumber')
            ->values();

        if ($parts->pluck('PartNumber')->all() !== range(1, $count)) {
            throw ValidationException::withMessages(['parts' => __('Elenco delle parti non valido.')]);
        }

        try {
            $this->r2->complete($transfer->object_key, $transfer->r2_upload_id, $parts->all());
        } catch (AwsException $e) {
            Log::warning('CompleteMultipartUpload fallito', ['uuid' => $transfer->uuid, 'error' => $e->getAwsErrorCode()]);

            throw ValidationException::withMessages(['parts' => 'R2 non ha accettato le parti caricate. Riprova l\'upload.']);
        }

        // Chi possiede gli URL firmati potrebbe aver caricato altro: controlliamo la dimensione (HEAD, zero byte).
        if ($this->r2->size($transfer->object_key) !== $transfer->encryptedSizeBytes()) {
            $this->r2->delete($transfer->object_key);
            $this->quota->settle($transfer->uuid);
            $transfer->delete();

            throw ValidationException::withMessages(['parts' => __('La dimensione del file caricato non corrisponde. Upload annullato.')]);
        }

        $transfer->forceFill([
            'status' => Transfer::STATUS_READY,
            'r2_upload_id' => null,
            'completed_at' => now(),
        ])->save();
        $this->quota->settle($transfer->uuid);

        return response()->json($this->uploadResult($transfer));
    }

    /** Dati del link pronto, per il mittente. */
    private function uploadResult(Transfer $transfer): array
    {
        return [
            'uuid' => $transfer->uuid,
            // Senza chiave: il browser aggiunge "#key=…" in locale.
            'share_url' => route('transfers.show', $transfer),
            'size_bytes' => $transfer->size_bytes,
            'size_human' => $transfer->humanSize(),
            'expires_at' => $transfer->expires_at->toIso8601String(),
            'is_protected' => $transfer->isProtected(),
            'max_downloads' => $transfer->max_downloads,
        ];
    }

    public function abort(Request $request, Transfer $transfer): Response
    {
        $this->authorizeUpload($request, $transfer);

        $this->cancelUpload($transfer, $this->r2, $this->quota);

        return response()->noContent();
    }

    /* ================================================================== */
    /*  Pagine pubbliche del destinatario                                  */
    /* ================================================================== */

    public function show(Transfer $transfer): Response
    {
        abort_unless($transfer->isReady(), Response::HTTP_NOT_FOUND);

        return response()
            ->view('download', ['transfer' => $transfer], $transfer->isAvailable() ? 200 : 410)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            // Il frammento #key non viene mai inviato, ma per sicurezza niente Referer verso terzi.
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Verifica password, scadenza e limite; incrementa il contatore e rilascia
     * un URL GET firmato (15 min). È una POST con CSRF: crawler e anteprime
     * dei link non consumano download.
     *
     * - Transfer cifrati: risposta JSON {url}; il browser scarica e decifra.
     * - Transfer legacy non cifrati: redirect 302 diretto al file.
     */
    public function download(Request $request, Transfer $transfer): JsonResponse|RedirectResponse
    {
        abort_unless($transfer->isReady(), Response::HTTP_NOT_FOUND);

        if ($transfer->isDisabled()) {
            return $this->downloadError($request, 'transfer', __('Questo file è stato rimosso perché viola i Termini di servizio.'), 410);
        }

        if (! $transfer->isAvailable()) {
            return $this->downloadError($request, 'transfer', __('Questo transfer è scaduto o ha raggiunto il limite di download.'), 410);
        }

        // Blocco progressivo dei tentativi (per transfer e per IP): vedi App\Services\PasswordGuard.
        // Link senza chiave: il browser manda un token derivato dalla chiave (filedrop-crypto.js).
        // Non conta come tentativo di password: il token non si indovina.
        if (! $transfer->checkDownloadToken($request->input('download_token'))) {
            return $this->downloadError($request, 'transfer', __('Il link è incompleto: manca la chiave dopo il #. Chiedi a chi te l\'ha inviato il link completo.'), 403);
        }

        $passwords = app(PasswordGuard::class);
        $ip = ClientIp::bucket($request->ip());

        if ($transfer->isProtected() && ($wait = $passwords->lockedFor($transfer, $ip)) !== null) {
            return $this->downloadError($request, 'password', PasswordGuard::message($wait), 429);
        }

        if (! $transfer->checkPassword($request->input('password'))) {
            $passwords->recordFailure($transfer, $ip);

            return $this->downloadError($request, 'password', __('Password non corretta.'), 422);
        }

        if ($transfer->isProtected()) {
            $passwords->recordSuccess($transfer, $ip);
        }

        // Tetto al traffico del sito, prima di contare il download e firmare l'URL.
        $traffic = app(TrafficCap::class);
        $receipt = $traffic->take(TrafficCap::DOWNLOAD, $transfer->size_bytes);
        if ($receipt === null) {
            return $this->downloadError($request, 'transfer', $traffic->message(), 429);
        }

        // Incremento atomico: il limite regge anche con richieste parallele.
        $affected = Transfer::query()
            ->whereKey($transfer->getKey())
            ->where('expires_at', '>', now())
            ->whereNull('disabled_at')
            ->where(fn ($q) => $q->whereNull('max_downloads')->orWhereColumn('download_count', '<', 'max_downloads'))
            ->increment('download_count', 1, ['last_downloaded_at' => now()]);

        if ($affected === 0) {
            $traffic->release($receipt, $transfer->size_bytes);

            return $this->downloadError($request, 'transfer', __('Questo transfer ha appena raggiunto il limite di download.'), 410);
        }

        // Ricevuta per il mittente: quando è stato scaricato la prima volta.
        Transfer::whereKey($transfer->getKey())->whereNull('first_downloaded_at')->update(['first_downloaded_at' => now()]);

        $ttl = (int) config('filedrop.download_url_ttl_minutes');

        if ($transfer->is_encrypted) {
            return response()->json([
                'url' => $this->r2->presignGet($transfer->object_key, $ttl),
                'expires_in' => $ttl * 60,
                // Per continuare questo stesso download dopo una pausa: vedi resumeDownload().
                'resume_ticket' => $this->resumeTicket($transfer),
            ]);
        }

        return redirect()->away($this->r2->presignGet($transfer->object_key, $ttl, [
            'ResponseContentDisposition' => $this->contentDisposition($transfer->original_name ?? 'file'),
            'ResponseContentType' => $transfer->mime_type ?? 'application/octet-stream',
        ]));
    }

    /**
     * Nuovo URL per continuare un download già contato (pausa, rete caduta, URL scaduto).
     * Password e limite sono stati verificati quando è stato rilasciato il biglietto, che vale solo
     * per questo file. Il browser chiede a R2 i byte da dove era arrivato (Range).
     */
    public function resumeDownload(Request $request, Transfer $transfer): JsonResponse
    {
        abort_unless($transfer->isReady(), Response::HTTP_NOT_FOUND);

        if ($transfer->isDisabled()) {
            return $this->downloadError($request, 'transfer', __('Questo file è stato rimosso perché viola i Termini di servizio.'), 410);
        }

        try {
            $ticket = json_decode(Crypt::decryptString((string) $request->input('ticket')), true);
        } catch (DecryptException) {
            $ticket = null;
        }

        $valid = is_array($ticket) && ($ticket['download'] ?? null) === $transfer->uuid && (int) ($ticket['until'] ?? 0) > now()->getTimestamp();
        if (! $valid || $transfer->isExpired()) {
            return $this->downloadError($request, 'transfer', __('Il tempo per riprendere questo download è finito. Ricarica la pagina e scaricalo di nuovo.'), 410);
        }

        $ttl = (int) config('filedrop.download_url_ttl_minutes');

        return response()->json([
            'url' => $this->r2->presignGet($transfer->object_key, $ttl),
            'expires_in' => $ttl * 60,
        ]);
    }

    /**
     * Biglietto cifrato (APP_KEY), senza nulla da salvare nel database. Con un limite di download vale
     * quanto il file resta su R2 dopo l'ultimo download, altrimenti fino alla scadenza.
     */
    private function resumeTicket(Transfer $transfer): string
    {
        $until = $transfer->expires_at;
        if ($transfer->max_downloads !== null) {
            $until = $until->min(now()->addHours((int) config('filedrop.self_destruct_grace_hours')));
        }

        return Crypt::encryptString(json_encode(['download' => $transfer->uuid, 'until' => $until->getTimestamp()]));
    }

    /**
     * Ricevuta di download per il mittente. Serve il token di upload, che il
     * browser del mittente conserva insieme al link: senza, nessuno sa chi ha scaricato.
     * Non registriamo chi scarica (né IP né altro): solo quante volte e quando.
     */
    public function status(Request $request, Transfer $transfer): JsonResponse
    {
        $this->authorizeOwner($request, $transfer);

        return response()->json([
            'uuid' => $transfer->uuid,
            'download_count' => $transfer->download_count,
            'max_downloads' => $transfer->max_downloads,
            'first_downloaded_at' => $transfer->first_downloaded_at?->toIso8601String(),
            'last_downloaded_at' => $transfer->last_downloaded_at?->toIso8601String(),
            'expires_at' => $transfer->expires_at->toIso8601String(),
            'state' => match (true) {
                $transfer->isDisabled() => 'disabled',
                $transfer->isExpired() => 'expired',
                $transfer->hasReachedDownloadLimit() => 'used_up',
                default => 'active',
            },
        ]);
    }

    /** Pagina della ricevuta (i dati arrivano da status(), con il token nel #). */
    public function receipt(Transfer $transfer): Response
    {
        abort_unless($transfer->isReady(), Response::HTTP_NOT_FOUND);

        return response()
            ->view('receipt', ['transfer' => $transfer])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** Il mittente elimina subito il file (R2 + record). */
    public function destroy(Request $request, Transfer $transfer): JsonResponse
    {
        $this->authorizeOwner($request, $transfer);

        // Disattivato per abuso: il file resta a disposizione del gestore (ed eventualmente
        // delle autorità). Chi l'ha caricato non può cancellarlo.
        if ($transfer->isDisabled()) {
            return response()->json([
                'message' => __('Questo file è stato disattivato in seguito a una segnalazione e non può essere eliminato dal mittente.'),
                'code' => 'disabled',
            ], Response::HTTP_CONFLICT);
        }

        try {
            $this->r2->delete($transfer->object_key);
        } catch (AwsException $e) {
            Log::warning('Eliminazione su richiesta del mittente fallita', ['uuid' => $transfer->uuid, 'error' => $e->getAwsErrorCode()]);
        }

        $transfer->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * Segnalazione di abuso dalla pagina di download. Una sola segnalazione
     * per transfer e IP; dopo filedrop.auto_disable_after_reports segnalazioni
     * da IP diversi il link viene disattivato (il file resta su R2 finché il
     * gestore non decide con php artisan app:disable-transfer).
     */
    public function report(Request $request, Transfer $transfer): JsonResponse
    {
        abort_unless($transfer->isReady(), Response::HTTP_NOT_FOUND);

        $data = $request->validate([
            'reason' => ['required', 'string', Rule::in(array_keys(AbuseReport::REASONS))],
            'details' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
        ], [
            'reason.required' => __('Scegli il motivo della segnalazione.'),
            'reason.in' => __('Scegli il motivo della segnalazione.'),
            'email.email' => __('L\'indirizzo email non è valido.'),
            'details.max' => __('La descrizione può avere al massimo 2000 caratteri.'),
        ]);

        $this->turnstile->verify($request->input('cf_turnstile_response'), $request->ip(), 'report');

        // Una segnalazione per "connessione": IPv4 /24, IPv6 /48 (App\Support\ClientIp).
        $ipHash = AbuseGuard::hashIp(ClientIp::reportBucket($request->ip()));
        $report = AbuseReport::firstOrCreate(
            ['transfer_uuid' => $transfer->uuid, 'reporter_ip_hash' => $ipHash],
            [
                'reason' => $data['reason'],
                'details' => \App\Support\LinkKey::strip($data['details'] ?? null),
                'reporter_email' => $data['email'] ?? null,
            ],
        );

        if ($report->wasRecentlyCreated) {
            Log::warning('Nuova segnalazione di abuso', [
                'report' => $report->id,
                'transfer' => $transfer->uuid,
                'reason' => $report->reason,
            ]);

            // Si disattiva da solo solo per i motivi gravi (abusi su minori, malware, phishing):
            // per gli altri decide il gestore dall'area admin, così 3 segnalazioni di comodo
            // non bastano a far sparire il file di qualcun altro.
            $threshold = (int) config('filedrop.auto_disable_after_reports');
            $count = AbuseReport::where('transfer_uuid', $transfer->uuid)
                ->where('status', AbuseReport::STATUS_OPEN)
                ->whereIn('reason', (array) config('filedrop.auto_disable_reasons', []))
                ->count();

            if ($threshold > 0 && $count >= $threshold && ! $transfer->isDisabled()) {
                // Il file resta su R2 (si può riattivare se le segnalazioni sono infondate) ma è già
                // inaccessibile: si scarica solo con un URL firmato che il server ora rifiuta (410),
                // il bucket non è pubblico e gli URL già emessi scadono entro download_url_ttl_minutes.
                $this->abuse->disable($transfer, "Disattivato in automatico dopo {$count} segnalazioni", deleteObject: false);
                app(\App\Services\SecurityLog::class)->record('auto_disabled', $request->ip(), $transfer->uuid, 410);
                // Qualunque sia il motivo, il file cifrato si conserva prima che R2 lo cancelli alla scadenza.
                $this->abuse->hold($transfer, $transfer->disabled_reason);
                app(\App\Services\SecurityLog::class)->record('auto_hold', null, $transfer->uuid);
                Log::warning('Transfer disattivato in automatico', ['transfer' => $transfer->uuid, 'reports' => $count]);
            }
        }

        if (! $report->wasRecentlyCreated) {
            // Una sola segnalazione per IP e per link: la seconda non conta e non cambia nulla.
            return response()->json([
                'message' => __('Hai già segnalato questo file da questa connessione. La segnalazione precedente è in esame: non serve inviarla di nuovo.'),
                'code' => 'already_reported',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'message' => __('Grazie, la segnalazione è stata inviata. La esamineremo il prima possibile.'),
        ], Response::HTTP_CREATED);
    }

    /* ================================================================== */
    /*  Helper                                                             */
    /* ================================================================== */

    /**
     * Annulla un upload multipart: abort su R2, restituzione della quota non usata,
     * posto libero nella richiesta di file, record eliminato. Usato anche da app:release-stale-uploads.
     */
    public static function cancelUpload(Transfer $transfer, R2Multipart $r2, UploadQuota $quota): int
    {
        $uploaded = 0;
        try {
            if ($transfer->r2_upload_id) {
                $uploaded = $r2->uploadedBytes($transfer->object_key, $transfer->r2_upload_id);
            }
        } catch (\Throwable $e) {
            // Se non sappiamo quanto è stato caricato, non restituiamo nulla (prudenza).
            $uploaded = PHP_INT_MAX;
        }

        try {
            if ($transfer->r2_upload_id) {
                $r2->abort($transfer->object_key, $transfer->r2_upload_id);
            }
        } catch (AwsException $e) {
            // Non bloccante: app:prune-transfers e la lifecycle rule "abort incomplete multipart" ci riprovano.
            Log::warning('AbortMultipartUpload fallito', ['uuid' => $transfer->uuid, 'error' => $e->getAwsErrorCode()]);
        }

        $released = $quota->releaseUnused($transfer->uuid, $uploaded);

        if ($transfer->request_uuid) {
            FileRequest::whereKey($transfer->request_uuid)->where('uploads_count', '>', 0)->decrement('uploads_count');
        }

        $transfer->delete();

        return $released;
    }

    private function uploadToken(Request $request): mixed
    {
        return $request->input('upload_token') ?? $request->header('X-Upload-Token');
    }

    /** Fino a quando un upload interrotto si può riprendere (poi app:prune-transfers lo elimina). */
    private function resumeUntil(Transfer $transfer): string
    {
        return $transfer->created_at->copy()->addHours((int) config('filedrop.pending_ttl_hours'))->min($transfer->expires_at)->toIso8601String();
    }

    /** Dopo una pausa lunga la quota è stata restituita: prima di caricare altro va prenotata di nuovo (resume). */
    private function ensureNotParked(Transfer $transfer): void
    {
        if ($this->quota->isParked($transfer->uuid)) {
            throw new HttpResponseException(response()->json([
                'message' => __('Questo upload è in pausa: riprendilo per continuare.'),
                'code' => 'upload_parked',
            ], Response::HTTP_CONFLICT));
        }
    }

    private function authorizeUpload(Request $request, Transfer $transfer): void
    {
        $token = $this->uploadToken($request);

        abort_unless($transfer->checkUploadToken($token), Response::HTTP_FORBIDDEN, __('Token di upload non valido.'));
        abort_unless(
            $transfer->status === Transfer::STATUS_UPLOADING && $transfer->r2_upload_id,
            Response::HTTP_CONFLICT,
            __('Questo upload non è più in corso.')
        );
    }

    private function authorizeOwner(Request $request, Transfer $transfer): void
    {
        $token = $this->uploadToken($request);

        abort_unless($transfer->isReady() && $transfer->checkUploadToken($token), Response::HTTP_NOT_FOUND);
    }

    private function downloadError(Request $request, string $field, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => [$field => [$message]]], $status);
        }

        return back()->withErrors([$field => $message]);
    }

    /** Content-Disposition RFC 6266 con fallback ASCII e filename* UTF-8. */
    private function contentDisposition(string $name): string
    {
        $fallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', Str::ascii($name)) ?: 'file';

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback);
    }
}
