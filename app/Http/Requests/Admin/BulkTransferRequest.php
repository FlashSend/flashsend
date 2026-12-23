<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** L'accesso è già verificato dal middleware AdminAuth. */
class BulkTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['disable', 'delete'])],
            'uuids' => ['required', 'array', 'max:50'],
            'uuids.*' => ['uuid', 'distinct'],
            'confirm' => ['required', Rule::in(['1'])],
        ];
    }

    public function messages(): array
    {
        return ['uuids.required' => 'Seleziona almeno un link.', 'confirm.*' => 'Conferma l\'azione.'];
    }
}
