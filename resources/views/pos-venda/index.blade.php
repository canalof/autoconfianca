<x-app titulo="Pós-venda">
    <x-titulo titulo="Pós-venda" :sub="$empresa->posvenda_dias ? 'Mensagem perguntando como ficou o carro, '.$empresa->posvenda_dias.' dias depois da entrega.' : 'Desligado. Ligue em Empresa e módulos.'" icone="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12z" cor="bg-[#e6f4ec] text-ok">
        @can('empresa.configurar')<a href="{{ route('empresa.edit') }}" class="btn">Mudar os dias</a>@endcan
    </x-titulo>

    @if ($automatico)
        <div class="mb-4 rounded-xl border border-[#b7dcc6] bg-[#eef8f2] px-4 py-3 text-[15px] text-[#185c35]">O WhatsApp automático está ligado: as mensagens saem sozinhas todo dia às 9h. A lista abaixo é só para conferir.</div>
    @endif

    <section class="card mb-5">
        <div class="flex items-center gap-2 border-b border-linha px-5 py-3"><h2>Para enviar</h2><span class="rounded-full bg-sinal px-2 text-sm font-semibold text-white">{{ $pendentes->count() }}</span></div>
        @forelse ($pendentes as $os)
            @php
                $n = \App\Services\WhatsApp\WhatsApp::numero($os->cliente->whatsapp ?: $os->cliente->telefone);
                $link = 'https://wa.me/'.$n.'?text='.rawurlencode(\App\Services\Os\PosVenda::mensagem($os, $empresa));
            @endphp
            <div class="flex flex-wrap items-center gap-3 border-b border-linha px-5 py-3 last:border-b-0">
                <x-placa :placa="$os->veiculo->placa" />
                <div class="min-w-0 flex-1">
                    <div class="truncate font-semibold">{{ $os->cliente->nome }}</div>
                    <div class="text-sm text-suave">OS <a href="{{ route('os.show', $os) }}" class="hover:underline">{{ $os->numeroFormatado() }}</a> · entregue {{ $os->entregue_em->format('d/m') }} ({{ $os->entregue_em->diffForHumans() }})</div>
                </div>
                @can('agenda.editar')
                    <a href="{{ $link }}" target="_blank" rel="noopener" class="btn-primario btn-sm">Abrir WhatsApp</a>
                    <form method="post" action="{{ route('pos-venda.enviado', $os) }}">@csrf<button class="btn btn-sm">Já enviei</button></form>
                @endcan
            </div>
        @empty
            <x-vazio titulo="Nada para enviar agora" texto="Os carros entregues aparecem aqui quando passar o prazo do pós-venda." icone="M20 6L9 17l-5-5" />
        @endforelse
    </section>

    @if ($enviados->isNotEmpty())
        <section class="card">
            <div class="border-b border-linha px-5 py-3"><h2>Enviados por último</h2></div>
            <ul class="divide-y divide-linha">
                @foreach ($enviados as $os)
                    <li class="flex items-center gap-3 px-5 py-2.5 text-sm"><x-placa :placa="$os->veiculo->placa" /><span class="min-w-0 flex-1 truncate">{{ $os->cliente?->nome }}</span><span class="text-suave">{{ $os->posvenda_enviado_em->format('d/m H:i') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-app>
