<section class="card">
    <div class="flex flex-wrap items-center gap-4 border-b border-linha px-5 py-4">
        <x-placa :placa="$placa" tamanho="md" />
        <div class="min-w-0 flex-1">
            @if ($dados ?? null)
                <div class="text-lg font-semibold">{{ trim($dados->marca.' '.$dados->modelo) }}{{ $dados->anoModelo ? ' '.($dados->anoFabricacao && $dados->anoFabricacao !== $dados->anoModelo ? $dados->anoFabricacao.'/' : '').$dados->anoModelo : '' }}</div>
                <div class="text-sm text-suave">{{ collect([$dados->versao !== $dados->modelo ? $dados->versao : null, $dados->cor, $dados->combustivel, $dados->municipio ? $dados->municipio.($dados->uf ? '/'.$dados->uf : '') : null])->filter()->implode(' · ') }}</div>
                <div class="text-xs text-suave">Dados da consulta de placa. Ainda não está no cadastro da oficina: confira com o cliente ao cadastrar.</div>
            @else
                <div class="text-lg font-semibold">{{ $anterior?->veiculo ?: 'Placa nova' }}</div>
                <div class="text-sm text-suave">Este carro ainda não está no cadastro da oficina. Preencha marca e modelo no cadastro.</div>
            @endif
        </div>
        <span class="rotulo border-[#f0d58a] bg-[#fff7df] text-sinal-escuro">{{ $anterior ? 'Já veio no sistema antigo' : 'Primeira visita' }}</span>
    </div>

    @if ($aviso ?? null)
        <p class="border-b border-linha bg-[#fff7df] px-5 py-3 text-[15px] text-sinal-escuro">{{ $aviso }}</p>
    @endif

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
