{{--
    Grafico a barre in SVG generato dal server (nessun JavaScript).
    $values: [etichetta giorno => valore], $format: callable per i tooltip, $limit: linea orizzontale opzionale.
--}}
@php
    $vals = array_values($values);
    $labels = array_keys($values);
    $n = max(1, count($vals));
    $max = max(1, max($vals ?: [0]), $limit ?? 0);
    $w = 600; $h = 160; $gap = $n > 40 ? 1 : 3;
    $bw = ($w - $gap * ($n - 1)) / $n;
@endphp
<svg viewBox="0 0 {{ $w }} {{ $h + 18 }}" class="w-full" role="img" aria-label="{{ $aria }}">
    @foreach ($vals as $i => $v)
        @php $bh = $v > 0 ? max(2, $v / $max * $h) : 0; $x = $i * ($bw + $gap); @endphp
        <rect x="{{ round($x, 2) }}" y="{{ round($h - $bh, 2) }}" width="{{ round($bw, 2) }}" height="{{ round($bh, 2) }}" rx="2"
              class="{{ $i === $n - 1 ? 'fill-violet-400' : 'fill-indigo-500/70' }}">
            <title>{{ \Illuminate\Support\Carbon::parse($labels[$i])->format('d/m') }}: {{ $format($v) }}</title>
        </rect>
    @endforeach
    @if (! empty($limit))
        @php $ly = $h - $limit / $max * $h; @endphp
        <line x1="0" x2="{{ $w }}" y1="{{ $ly }}" y2="{{ $ly }}" class="stroke-rose-400/70" stroke-width="1" stroke-dasharray="4 4" />
        <text x="{{ $w }}" y="{{ max(10, $ly - 4) }}" text-anchor="end" class="fill-rose-300 text-[10px]">limite {{ $format($limit) }}</text>
    @endif
    <text x="0" y="{{ $h + 14 }}" class="fill-slate-500 text-[10px]">{{ \Illuminate\Support\Carbon::parse($labels[0])->format('d/m') }}</text>
    <text x="{{ $w }}" y="{{ $h + 14 }}" text-anchor="end" class="fill-slate-500 text-[10px]">oggi</text>
</svg>
