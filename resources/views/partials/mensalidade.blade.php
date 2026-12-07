@php
    $avisoMensalidade = config('softmax.mostrar_aviso') && \App\Services\SoftMax\Mensalidade::podeVer(auth()->user()) && ! request()->routeIs('mensalidade.*')
        ? \App\Services\SoftMax\Mensalidade::aviso()
        : null;
@endphp
@if ($avisoMensalidade)
    @php
        $f = $avisoMensalidade['fatura'];
        $d = $avisoMensalidade['dias'];
        $quando = match (true) {
            $d < 0 => 'venceu em '.$avisoMensalidade['vencimento']->format('d/m'),
            $d === 0 => 'vence hoje',
            $d === 1 => 'vence amanhã',
            default => 'vence em '.$avisoMensalidade['vencimento']->format('d/m'),
        };
        $atrasada = $d < 0;
    @endphp
    <div class="mb-5 flex flex-wrap items-center gap-3 rounded-md border px-4 py-3 text-[15px] {{ $atrasada ? 'border-[#ecc3bf] bg-[#fcf0ef] text-[#8c241d]' : 'border-[#f0d58a] bg-[#fff7df] text-[#6b4e00]' }}" role="status">
        <span><strong>{{ $f['descricao'] }}</strong> ({{ \App\Services\SoftMax\Mensalidade::reais((int) $f['valor_centavos']) }}) {{ $quando }}.</span>
        <a href="{{ route('mensalidade.index') }}" class="btn btn-sm ml-auto">Pagar com Pix</a>
    </div>
@endif
