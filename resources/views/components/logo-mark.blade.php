{{-- Simbolo di FlashSend (temporaneo). Decorativo: accanto c'è sempre il nome. --}}
<img src="{{ asset('img/simbolo.svg') }}?v={{ @filemtime(public_path('img/simbolo.svg')) ?: '0' }}" alt="" width="32" height="32" {{ $attributes->merge(['class' => 'shrink-0']) }}>
