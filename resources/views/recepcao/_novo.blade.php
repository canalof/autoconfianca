<section class="card">
    <div class="flex flex-wrap items-center gap-4 border-b border-linha px-5 py-4">
        <x-placa :placa="$placa" tamanho="md" />
        <div class="min-w-0 flex-1">
            <div class="text-lg font-semibold">{{ $anterior?->veiculo ?: 'Placa nova' }}</div>
            <div class="text-sm text-suave">Este carro ainda não está no cadastro da oficina. Preencha marca e modelo no cadastro.</div>
        </div>
        <span class="rotulo border-[#f0d58a] bg-[#fff7df] text-sinal-escuro">{{ $anterior ? 'Já veio no sistema antigo' : 'Primeira visita' }}</span>
    </div>

    @if ($anterior)
        <p class="border-b border-linha bg-[#eff6ff] px-5 py-3 text-[15px] text-[#1e3a8a]">
            Encontrado no histórico do sistema antigo: OS {{ $anterior->numero }} de {{ $anterior->data?->format('d/m/Y') }}@if ($anterior->cliente_nome), cliente {{ $anterior->cliente_nome }}@endif. Confira com o cliente antes de cadastrar.
        </p>
    @endif

    @can('veiculos.editar')
        <div class="flex flex-wrap gap-3 border-t border-linha px-5 py-4">
            @can('clientes.editar')
                <a href="{{ route('clientes.create', ['placa' => $placa]) }}" class="btn-primario">Cadastrar cliente novo e o carro</a>
            @endcan
            <a href="{{ route('veiculos.create', ['placa' => $placa]) }}" class="btn">O dono já é cliente</a>
        </div>
    @endcan
</section>
