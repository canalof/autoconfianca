@props(['data', 'quitada' => null, 'rotuloQuitada' => 'pago'])
{{-- Selo de vencimento com cor: quitada (verde), vencida (vermelho), hoje (laranja), em dia (neutro). --}}
@php
    $dias = (int) today()->diffInDays($data->copy()->startOfDay(), false);
    [$classe, $texto] = match (true) {
        (bool) $quitada => ['border-[#b7dcc6] bg-[#e6f4ec] text-ok', ucfirst($rotuloQuitada).' '.$quitada->format('d/m')],
        $dias < 0 => ['border-[#ecc3bf] bg-[#fcecea] text-erro', 'Vencida há '.abs($dias).' '.(abs($dias) === 1 ? 'dia' : 'dias')],
        $dias === 0 => ['border-[#f0d58a] bg-[#fff3d6] text-[#a35d00]', 'Vence hoje'],
        $dias <= 7 => ['border-linha bg-[#f6f4f1] text-texto', 'Em '.$dias.' '.($dias === 1 ? 'dia' : 'dias')],
        default => ['border-linha bg-white text-suave', 'Em dia'],
    };
@endphp
<div class="whitespace-nowrap font-semibold">{{ $data->format('d/m/Y') }}</div>
<span class="rotulo mt-0.5 {{ $classe }}">{{ $texto }}</span>
