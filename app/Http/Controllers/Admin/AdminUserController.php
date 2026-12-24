<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdminAccounts;
use App\Services\Admin\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pagina "Amministratori" (solo il titolare): aggiunge account, crea link monouso,
 * toglie o ridà l'accesso, cambia i permessi. Ogni azione finisce nel registro.
 */
class AdminUserController extends AdminController
{
    public function __construct(private readonly AdminAccounts $accounts, private readonly AuditLog $audit) {}

    public function index(Request $request): View
    {
        return $this->page('users', [
            'users' => AdminAccounts::all(),
            'roles' => config('admin.roles'),
            // Link appena creato: compare una volta sola, poi resta solo il suo hash.
            'invite' => $request->session()->pull('admin.invite_link'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Prima dei controlli: per SQLite "Collega" e "collega" sono nomi diversi.
        $username = $request->input('username');
        $request->merge(['username' => is_string($username) ? Str::lower(trim($username)) : null]);

        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9._-]+$/D',
                Rule::notIn([Str::lower((string) config('admin.username'))]),
                Rule::unique('admin_users', 'username')],
            'role' => ['required', Rule::in(array_keys(config('admin.roles')))],
        ], [
            'username.regex' => 'Il nome può contenere solo lettere, numeri, punto, trattino e trattino basso.',
            'username.unique' => 'Esiste già un amministratore con questo nome.',
            'username.not_in' => 'Questo nome è quello del titolare.',
        ]);

        $username = $data['username'];
        $token = $this->accounts->invite($username, $data['role'], AdminAccounts::currentName());
        $this->audit->record('admin_invite', $username, ['permessi' => config('admin.roles')[$data['role']]]);

        return $this->withLink($username, $token, "Account {$username} creato.");
    }

    public function act(Request $request, int $id, string $action): RedirectResponse
    {
        $user = AdminAccounts::find($id) ?? abort(404);

        $request->validate([
            'confirm' => in_array($action, ['disattiva', 'elimina', 'nuovo-link'], true) ? ['required', Rule::in(['1'])] : ['nullable'],
            'role' => $action === 'permessi' ? ['required', Rule::in(array_keys(config('admin.roles')))] : ['nullable'],
        ], ['confirm.required' => 'Conferma l\'azione.']);

        switch ($action) {
            case 'nuovo-link':
                $token = $this->accounts->resetLink($id);
                $this->audit->record('admin_reset', $user->username);

                return $this->withLink($user->username, $token, "Nuovo link per {$user->username}: la password e il 2FA di prima non valgono più.");
            case 'disattiva':
                $this->accounts->setDisabled($id, true);
                $this->audit->record('admin_disable', $user->username);

                return back()->with('status', "Accesso tolto a {$user->username}: è uscito subito da tutte le sessioni.");
            case 'riattiva':
                $this->accounts->setDisabled($id, false);
                $this->audit->record('admin_enable', $user->username);

                return back()->with('status', "Accesso ridato a {$user->username}.".($user->password_hash ? '' : ' Serve un nuovo link per impostare la password.'));
            case 'permessi':
                $role = (string) $request->input('role');
                $this->accounts->setRole($id, $role);
                $this->audit->record('admin_role', $user->username, ['permessi' => config('admin.roles')[$role]]);

                return back()->with('status', "Permessi di {$user->username}: ".config('admin.roles')[$role].'.');
            case 'elimina':
                $this->accounts->delete($id);
                $this->audit->record('admin_delete', $user->username);

                return back()->with('status', "Account {$user->username} eliminato. Le sue azioni restano nel registro.");
        }

        abort(404);
    }

    private function withLink(string $username, string $token, string $status): RedirectResponse
    {
        return redirect()->route('admin.users')
            ->with('status', $status)
            ->with('admin.invite_link', [
                'username' => $username,
                'url' => route('admin.setup', $token),
                'hours' => (int) config('admin.invite_hours', 48),
            ]);
    }
}
