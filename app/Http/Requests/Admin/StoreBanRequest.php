<?php

namespace App\Http\Requests\Admin;

use App\Services\BanList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** L'accesso è già verificato dal middleware AdminAuth. */
class StoreBanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'network' => ['required', 'string', 'max:50', function ($attribute, $value, $fail) {
                [$ip, $bits] = array_pad(explode('/', (string) $value, 2), 2, null);
                $v6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
                if (! $v6 && filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    return $fail('Scrivi un indirizzo IP o una rete, per esempio 203.0.113.7 o 203.0.113.0/24.');
                }
                // Reti più larghe bloccherebbero intere regioni o operatori.
                [$min, $max] = $v6 ? [32, 128] : [16, 32];
                if ($bits !== null && (! ctype_digit($bits) || (int) $bits < $min || (int) $bits > $max)) {
                    $fail("La rete deve essere tra /{$min} e /{$max}.");
                }
            }],
            'reason' => ['nullable', 'string', 'max:255'],
            'days' => ['required', 'integer', Rule::in(array_keys(BanList::DURATIONS))],
        ];
    }
}
