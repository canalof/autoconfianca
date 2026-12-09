<x-app titulo="Buscar">
    <h1 class="mb-1">Buscar</h1>
    <form method="get" action="{{ route('buscar') }}" class="mb-5 flex max-w-xl gap-2">
        <input type="search" name="q" value="{{ $termo }}" class="input" placeholder="Placa, nome, telefone, CPF, nº da OS, peça ou serviço" autofocus>
        <button class="btn-primario">Buscar</button>
    </form>

    @if (mb_strlen($termo) >= 2 && $veiculos->isEmpty() && $clientes->isEmpty() && $ordens->isEmpty() && $produtos->isEmpty() && $servicos->isEmpty())
        <p class="text-suave">Nada encontrado para "{{ $termo }}".@can('os.editar') Carro novo? <a href="{{ route('recepcao', ['placa' => \App\Support\Placa::normalizar($termo)]) }}" class="font-semibold underline">Buscar a placa na Recepção</a>.@endcan</p>
    @endif

    @if ($ordens->isNotEmpty())
        <section class="card mb-4"><h2 class="border-b border-linha px-5 py-3">Ordens de serviço</h2>
            <ul class="divide-y divide-linha">@foreach ($ordens as $o)
                <li><a href="{{ route('os.show', $o) }}" class="flex items-center gap-4 px-5 py-3 hover:bg-[#fafbfc]"><span class="font-semibold">OS {{ $o->numeroFormatado() }}</span><x-placa :placa="$o->veiculo->placa" /><span class="min-w-0 flex-1 truncate">{{ $o->cliente?->nome }}</span><span class="text-sm text-suave">{{ $o->status->rotulo() }}</span></a></li>
            @endforeach</ul>
        </section>
    @endif

    @if ($veiculos->isNotEmpty())
        <section class="card mb-4"><h2 class="border-b border-linha px-5 py-3">Veículos</h2>
            <ul class="divide-y divide-linha">@foreach ($veiculos as $v)
                <li><a href="{{ route('veiculos.show', $v) }}" class="flex items-center gap-4 px-5 py-3 hover:bg-[#fafbfc]"><x-placa :placa="$v->placa" /><span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $v->descricao() ?: 'Sem modelo' }}</span><span class="block truncate text-sm text-suave">{{ $v->cliente?->nome ?? 'Sem dono cadastrado' }}</span></span></a></li>
            @endforeach</ul>
        </section>
    @endif

    @if ($clientes->isNotEmpty())
        <section class="card mb-4"><h2 class="border-b border-linha px-5 py-3">Clientes</h2>
            <ul class="divide-y divide-linha">@foreach ($clientes as $c)
                <li><a href="{{ route('clientes.show', $c) }}" class="flex items-center gap-4 px-5 py-3 hover:bg-[#fafbfc]"><span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $c->nome }}</span><span class="block truncate text-sm text-suave">{{ collect([$c->whatsapp ?: $c->telefone, $c->documentoFormatado()])->filter()->join(' · ') }}</span></span></a></li>
            @endforeach</ul>
        </section>
    @endif
    @if ($produtos->isNotEmpty())
        <section class="card mb-4"><h2 class="flex items-center justify-between border-b border-linha px-5 py-3"><span>Peças e produtos</span><a href="{{ route('produtos.index', ['busca' => $termo]) }}" class="text-sm font-semibold text-asfalto-3 hover:underline">Ver no estoque</a></h2>
            <ul class="divide-y divide-linha">@foreach ($produtos as $p)
                <li><a href="{{ route('produtos.show', $p) }}" class="flex items-center gap-4 px-5 py-3 hover:bg-[#fafbfc]">
                    <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $p->nome }}</span><span class="block truncate text-sm text-suave">{{ collect([$p->marca, $p->referencia_fabricante, $p->aplicacao])->filter()->join(' · ') }}</span></span>
                    <span @class(['whitespace-nowrap text-sm font-semibold', 'text-ok' => (float) $p->estoque > 0, 'text-erro' => (float) $p->estoque < 0, 'text-suave' => (float) $p->estoque == 0])>{{ \App\Models\Produto::formatarQtd((float) $p->estoque) }} {{ $p->unidade ?: 'UN' }}</span>
                    <span class="w-24 whitespace-nowrap text-right font-semibold">{{ $p->preco_centavos ? \App\Support\Dinheiro::formatar($p->preco_centavos) : '—' }}</span>
                </a></li>
            @endforeach</ul>
        </section>
    @endif

    @if ($servicos->isNotEmpty())
        <section class="card mb-4"><h2 class="border-b border-linha px-5 py-3">Serviços</h2>
            <ul class="divide-y divide-linha">@foreach ($servicos as $s)
                <li class="flex items-center gap-4 px-5 py-3"><span class="min-w-0 flex-1 truncate font-medium">{{ $s->nome }}</span><span class="w-24 whitespace-nowrap text-right font-semibold">{{ \App\Support\Dinheiro::formatar($s->preco_centavos) }}</span></li>
            @endforeach</ul>
        </section>
    @endif
</x-app>
