<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StoreBanRequest;
use App\Models\BlockedUploader;
use App\Services\Admin\AuditLog;
use App\Services\BanList;
use App\Services\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** IP e reti che non possono caricare. */
class BanController extends AdminController
{
    public function index(): View
    {
        return $this->page('bans', ['bans' => BlockedUploader::active()->latest()->paginate(50)]);
    }

    public function store(StoreBanRequest $request, BanList $bans, AuditLog $audit): RedirectResponse
    {
        $ban = $bans->add($request->validated('network'), $request->validated('reason') ?: 'Aggiunto dall\'admin', (int) $request->validated('days'));
        app(SecurityLog::class)->record('admin_block_ip', $request->ip());
        // L'indirizzo completo sta solo nell'elenco dei ban, che scade: il registro dura di più.
        $audit->record('ban', '#'.$ban->id, ['rete' => SecurityLog::mask($ban->network), 'giorni' => (int) $request->validated('days'), 'motivo' => $ban->reason]);

        return back()->with('status', "Ban attivo per {$ban->network}: i nuovi caricamenti sono bloccati.");
    }

    public function destroy(BlockedUploader $ban, AuditLog $audit): RedirectResponse
    {
        $ban->delete();
        $audit->record('unban', '#'.$ban->id, ['rete' => $ban->network ? SecurityLog::mask($ban->network) : 'solo hash']);

        return back()->with('status', 'Ban rimosso.');
    }
}
