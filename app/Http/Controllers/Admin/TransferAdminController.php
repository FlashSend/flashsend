<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\DisableTransfer;
use App\Http\Requests\Admin\BulkTransferRequest;
use App\Models\AbuseReport;
use App\Models\Transfer;
use App\Services\Admin\AuditLog;
use App\Services\Admin\EvidencePackage;
use App\Services\Admin\Moderation;
use App\Services\Admin\TransferTable;
use App\Services\Admin\UploadProgress;
use App\Services\BanList;
use App\Services\R2Multipart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Tabella dei link, dettaglio di un invio e azioni. Le regole stanno in App\Services\Admin\Moderation. */
class TransferAdminController extends AdminController
{
    /** Azioni ammesse nella rotta. Quelle che cambiano molto chiedono "confirm". */
    public const ACTIONS = ['disattiva', 'riattiva', 'quarantena', 'elimina', 'falso-positivo', 'chiudi', 'banna'];

    private const NEEDS_CONFIRM = ['elimina', 'falso-positivo', 'banna'];

    public function index(Request $request, TransferTable $table): View|RedirectResponse
    {
        $search = trim((string) $request->query('cerca'));
        if ($uuid = DisableTransfer::parseUuid($search)) {
            return redirect()->route('admin.links.show', $uuid);
        }
        $search = strtolower(mb_substr((string) preg_replace('/[^0-9a-fA-F-]/', '', $search), 0, 36));

        $filter = array_key_exists((string) $request->query('filtro'), TransferTable::FILTERS) ? (string) $request->query('filtro') : 'tutti';
        $sort = array_key_exists((string) $request->query('ordina'), TransferTable::SORTS) ? (string) $request->query('ordina') : 'creato';
        $ascending = $request->query('verso') === 'su';

        return $this->page('links', [
            'filter' => $filter, 'search' => $search, 'sort' => $sort, 'ascending' => $ascending,
            'counts' => $table->counts(),
            'links' => $filter === 'cancellati'
                ? $table->deleted($search)
                : $table->query($filter, $search, $sort, $ascending)->paginate(50)->withQueryString(),
        ]);
    }

    public function show(string $uuid, Moderation $moderation): View
    {
        $uuid = strtolower($uuid);
        $transfer = Transfer::find($uuid);
        $deleted = DB::table('deleted_transfers')->where('uuid', $uuid)->first();
        $reports = AbuseReport::where('transfer_uuid', $uuid)->latest()->get();
        $events = DB::table('security_log')->where('transfer_uuid', $uuid)->orderByDesc('id')->limit(200)->get();
        abort_if(! $transfer && ! $deleted && $reports->isEmpty() && $events->isEmpty(), 404);

        $uploaderIp = DB::table('security_log')->where('transfer_uuid', $uuid)->where('event', 'upload_started')->value('ip');

        return $this->page('link', [
            'uuid' => $uuid, 't' => $transfer, 'deleted' => $deleted, 'reports' => $reports, 'events' => $events,
            'uploaderIp' => $uploaderIp,
            'uploaderBanned' => $uploaderIp && app(BanList::class)->isBanned($uploaderIp),
            'deleteBlocked' => $transfer ? $moderation->deletionBlockedBecause($transfer) : null,
        ]);
    }

    /** Legge da R2 quanto è arrivato di un upload in corso (solo quando si preme "Aggiorna"). */
    public function progress(string $uuid, UploadProgress $progress): RedirectResponse
    {
        $transfer = Transfer::find(strtolower($uuid));
        abort_unless(UploadProgress::applies($transfer), 404);

        return $progress->refresh($transfer)
            ? back()
            : back()->withErrors(['progress' => 'R2 non ha risposto: riprova tra poco.']);
    }

    public function act(Request $request, string $uuid, string $action, Moderation $moderation): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
            'days' => ['nullable', 'integer', Rule::in(array_keys(BanList::DURATIONS))],
            'confirm' => in_array($action, self::NEEDS_CONFIRM, true) ? ['required', Rule::in(['1'])] : ['nullable'],
        ], ['confirm.required' => 'Conferma l\'azione.']);

        $uuid = strtolower($uuid);
        $transfer = Transfer::find($uuid);
        // Queste valgono anche quando il link non c'è più: riguardano le segnalazioni o chi ha caricato.
        abort_if(! $transfer && ! in_array($action, ['falso-positivo', 'chiudi', 'banna'], true), 404);
        $reason = filled($data['reason'] ?? null) ? $data['reason'] : 'Violazione dei Termini di servizio';

        $message = match ($action) {
            'disattiva' => $moderation->disable($transfer, $reason),
            'riattiva' => $moderation->enable($transfer),
            'quarantena' => $moderation->hold($transfer, $reason),
            'elimina' => $moderation->destroy($transfer),
            'falso-positivo' => $moderation->falsePositive($uuid, $transfer),
            'chiudi' => $moderation->close($uuid, $transfer),
            'banna' => $moderation->banUploader($uuid, $transfer, $reason, (int) ($data['days'] ?? 30)),
        };

        return back()->with('status', $message);
    }

    public function bulk(BulkTransferRequest $request, Moderation $moderation): RedirectResponse
    {
        $delete = $request->validated('action') === 'delete';
        $done = 0;
        $skipped = [];

        foreach (Transfer::whereIn('uuid', $request->validated('uuids'))->get() as $transfer) {
            $message = $delete ? $moderation->destroy($transfer, bulk: true) : $moderation->disable($transfer, 'Disattivato dall\'admin');
            $ok = $delete ? ! $transfer->exists : true;
            $ok ? $done++ : $skipped[] = substr($transfer->uuid, 0, 8).': '.$message;
        }

        $text = $delete ? "Link cancellati: {$done}." : "Link disattivati: {$done}.";

        return redirect()->route('admin.links', array_filter($request->only('filtro', 'ordina', 'verso')))
            ->with('status', $text.($skipped ? ' Saltati: '.implode(' ', $skipped) : ''));
    }

    /** Pacchetto ZIP del caso, senza il file cifrato. */
    public function evidence(string $uuid, EvidencePackage $package, AuditLog $audit): Response
    {
        $uuid = strtolower($uuid);
        $transfer = Transfer::find($uuid);
        abort_if(! $transfer && ! AbuseReport::where('transfer_uuid', $uuid)->exists(), 404);

        $zip = $package->build($uuid, $transfer);
        $audit->record('export', $uuid, ['sha256' => hash('sha256', $zip)]);

        return response($zip, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="caso-'.$uuid.'.zip"',
        ]);
    }

    /** Copia cifrata in quarantena, scaricata direttamente da R2: senza la chiave non si può aprire. */
    public function encryptedCopy(Transfer $transfer, R2Multipart $r2, AuditLog $audit): RedirectResponse
    {
        abort_unless($transfer->isHeld() && $transfer->held_object_key, 404);
        $audit->record('download_copy', $transfer->uuid);

        return redirect()->away($r2->presignGet($transfer->held_object_key, 5, [
            'ResponseContentDisposition' => 'attachment; filename="'.$transfer->uuid.'.enc"',
        ]));
    }
}
