@php use App\Support\Dinheiro; use App\Models\Produto; @endphp
<x-app :titulo="$produto->nome">
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1>{{ $produto->nome }}</h1>
            @if ($produto->aplicacao)<p class="text-[15px]"><span class="text-suave">Aplicação:</span> <strong>{{ $produto->aplicacao }}</strong></p>@endif
            <p class="text-suave">{{ collect([$produto->marcaNome(), $produto->categoria?->nome, $produto->codigo ? 'Cód. '.$produto->codigo : null, $produto->referencia_fabricante ? 'Ref. '.$produto->referencia_fabricante : null, $produto->fornecedor ? 'Fornecedor: '.$produto->fornecedor->nome : null, $produto->codigo_barras, $produto->ncm ? 'NCM '.$produto->ncm : 'Sem NCM'])->filter()->join(' · ') }}</p>
        </div>
        <div class="flex gap-2">
            @can('auditoria.ver')<a href="{{ route('historico', ['produto', $produto->id]) }}" class="btn">Ver histórico</a>@endcan
            @can('estoque.editar')<a href="{{ route('produtos.edit', $produto) }}" class="btn">Editar</a>@endcan
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <div class="card card-corpo"><div class="text-sm text-suave">Em estoque</div><div @class(['mt-1 text-3xl font-semibold', 'text-erro' => (float) $produto->estoque < 0, 'text-sinal-escuro' => $produto->noMinimo()])>{{ $produto->estoqueFormatado() }}</div><div class="text-sm text-suave">reservado em OS: {{ Produto::formatarQtd($produto->reservado()) }} · mínimo {{ Produto::formatarQtd($produto->estoque_minimo) }}</div></div>
        @can('estoque.editar')<div class="card card-corpo"><div class="text-sm text-suave">Custo médio</div><div class="mt-1 text-3xl font-semibold">{{ Dinheiro::formatar($produto->custo_centavos) }}</div>@if($produto->ultimo_custo_centavos !== null)<div class="text-sm text-suave">última compra {{ Dinheiro::formatar($produto->ultimo_custo_centavos) }}</div>@endif</div>@endcan
        <div class="card card-corpo"><div class="text-sm text-suave">Preço de venda</div><div class="mt-1 text-3xl font-semibold">{{ Dinheiro::formatar($produto->preco_centavos) }}</div>
            @if ($produto->custo_centavos && auth()->user()->can('estoque.editar'))<div class="text-sm text-suave">margem {{ number_format(($produto->preco_centavos - $produto->custo_centavos) / max(1, $produto->preco_centavos) * 100, 0) }}%</div>@endif</div>
        <div class="card card-corpo"><div class="text-sm text-suave">Onde fica</div><div class="mt-1 text-xl font-semibold">{{ $produto->localizacao ?: '—' }}</div></div>
    </div>

    @if ($repetidos->isNotEmpty())
        <section class="card card-corpo mb-6 space-y-3 border-l-4 border-l-[#f0b400]">
            <div>
                <h2>Mesma peça cadastrada mais de uma vez</h2>
                <p class="text-sm text-suave">Mesma referência{{ $produto->marcaNome() ? ' e marca' : '' }} ({{ $produto->referencia_fabricante }}). Ao juntar, este cadastro fica (com este preço e nome), recebe o saldo e os carros da aplicação, e o outro fica inativo. O histórico não se perde.</p>
            </div>
            <ul class="divide-y divide-linha rounded-md border border-linha">
                @foreach ($repetidos as $r)
                    <li class="flex flex-wrap items-center gap-3 px-3 py-2.5">
                        <span class="min-w-0 flex-1"><a href="{{ route('produtos.show', $r) }}" class="font-semibold hover:underline">{{ $r->nome }}</a> <span class="text-sm text-suave">#{{ $r->id }}{{ $r->codigo ? ' · cód. '.$r->codigo : '' }}</span>
                            @if ($r->aplicacao)<span class="block text-sm"><span class="text-suave">Aplicação:</span> {{ $r->aplicacao }}</span>@endif</span>
                        <span class="text-sm">{{ $r->estoqueFormatado() }}</span>
                        <span class="w-24 text-right font-semibold">{{ Dinheiro::formatar($r->preco_centavos) }}</span>
                        @can('estoque.editar')
                            <form method="post" action="{{ route('produtos.juntar', $produto) }}" data-confirmar="Juntar o cadastro #{{ $r->id }} neste? Este fica com o preço {{ Dinheiro::formatar($produto->preco_centavos) }}; o outro fica inativo.">
                                @csrf <input type="hidden" name="outro_id" value="{{ $r->id }}">
                                <button class="btn btn-sm">Juntar neste cadastro</button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($produto->grupo_equivalencia)
        <section class="card card-corpo mb-6 space-y-2">
            <h2>Peças equivalentes · {{ $produto->grupo_equivalencia }}</h2>
            <p class="text-sm text-suave">Grupo definido pela oficina. Confira a aplicação no veículo antes de usar.</p>
            @forelse ($similares as $similar)
                <p><a class="underline" href="{{ route('produtos.show', $similar) }}">{{ $similar->nome }}</a> · {{ $similar->estoqueFormatado() }} em estoque · {{ Dinheiro::formatar($similar->preco_centavos) }}</p>
            @empty
                <p>Nenhum outro produto ativo do grupo com a mesma unidade.</p>
            @endforelse
        </section>
    @endif
    <div class="grid gap-6 lg:grid-cols-[1.6fr_1fr] [&>*]:min-w-0">
        <section class="card overflow-x-auto">
            <div class="border-b border-linha px-5 py-4"><h2>Movimentações</h2></div>
            <table class="tabela">
                <thead><tr><th>Quando</th><th>Origem / motivo</th><th class="text-right">Qtd</th><th class="text-right">Saldo</th></tr></thead>
                <tbody>
                @forelse ($movimentos as $m)
                    <tr>
                        <td class="whitespace-nowrap text-sm">{{ $m->created_at->format('d/m/Y H:i') }}<div class="text-xs text-suave">{{ $m->user?->name }}</div></td>
                        <td class="text-sm">{{ $m->origemTexto() }}@if($m->observacao)<div class="text-xs text-suave">{{ $m->observacao }}</div>@endif</td>
                        <td @class(['whitespace-nowrap text-right font-semibold', 'text-ok' => (float) $m->quantidade > 0, 'text-erro' => (float) $m->quantidade < 0])>{{ (float) $m->quantidade > 0 ? '+' : '' }}{{ Produto::formatarQtd($m->quantidade) }}</td>
                        <td class="whitespace-nowrap text-right">@if($m->saldo_anterior !== null)<span class="text-suave">{{ Produto::formatarQtd($m->saldo_anterior) }} →</span> @endif{{ Produto::formatarQtd($m->saldo) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8 text-center text-suave">Sem movimentações.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        @can('estoque.editar')
            <section class="card card-corpo h-fit">
                <h2 class="mb-3">Mexer no estoque</h2>
                <form method="post" action="{{ route('produtos.movimentar', $produto) }}" class="space-y-3">
                    @csrf
                    <label class="campo"><span>O que aconteceu</span>
                        <select name="tipo" class="input" data-tipo-movimento>
                            <option value="entrada">Entrou mercadoria (sem nota)</option>
                            <option value="perda">Perda, quebra ou uso interno</option>
                            <option value="devolucao_cliente">Cliente devolveu (volta ao estoque)</option>
                            <option value="devolucao_fornecedor">Devolvi ao fornecedor (sai do estoque)</option>
                            <option value="contagem">Contei a prateleira (corrigir saldo)</option>
                        </select>
                    </label>
                    <x-campo nome="quantidade" rotulo="Quantidade" inputmode="decimal" required ajuda="Na contagem, informe quanto tem de verdade." />
                    <x-campo nome="custo" rotulo="Custo unitário (R$)" mascara="dinheiro" inputmode="decimal" ajuda="Só na entrada; recalcula o custo médio" data-so-entrada />
                    <x-campo nome="observacao" rotulo="Motivo (obrigatório)" required placeholder="Ex.: caixa amassada, contagem de sábado" />
                    <button class="btn-primario">Registrar</button>
                </form>
            </section>
        @endcan
    </div>

    @if ($precos->isNotEmpty() && auth()->user()->can('estoque.editar'))
        <section class="card mt-6 overflow-x-auto">
            <div class="border-b border-linha px-5 py-4"><h2>Histórico de preço e custo</h2></div>
            <table class="tabela">
                <thead><tr><th>Quando</th><th>Quem</th><th class="text-right">Custo</th><th class="text-right">Preço de venda</th></tr></thead>
                <tbody>
                @foreach ($precos as $a)
                    <tr>
                        <td class="whitespace-nowrap text-sm">{{ $a->created_at->format('d/m/Y H:i') }}</td>
                        <td class="text-sm">{{ $a->usuario?->name ?? 'Sistema' }}{{ ($a->depois['motivo'] ?? null) ? ' · '.$a->depois['motivo'] : '' }}</td>
                        <td class="whitespace-nowrap text-right">@isset($a->depois['custo_centavos'])<span class="text-suave">{{ Dinheiro::formatar((int) ($a->antes['custo_centavos'] ?? 0)) }} →</span> {{ Dinheiro::formatar((int) $a->depois['custo_centavos']) }}@endisset</td>
                        <td class="whitespace-nowrap text-right">@isset($a->depois['preco_centavos'])<span class="text-suave">{{ Dinheiro::formatar((int) ($a->antes['preco_centavos'] ?? 0)) }} →</span> {{ Dinheiro::formatar((int) $a->depois['preco_centavos']) }}@endisset</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-app>
