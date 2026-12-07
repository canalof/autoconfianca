@php use App\Support\Dinheiro; use App\Models\Produto; @endphp
<x-app titulo="Análise de estoque">
    <x-titulo titulo="Análise de estoque" :sub="'Vendas dos últimos '.$dias.' dias, nas OS entregues.'" icone="M4 20V10M10 20V4M16 20v-7M22 20H2" cor="bg-[#fff3d6] text-[#a35d00]">
        <a href="{{ route('pedidos-compra.index') }}" class="btn">Pedidos de compra</a>
    </x-titulo>

    @php
        $abas = [
            'comprar' => ['Para comprar', $resumo['comprar'], 'bg-sinal text-white'],
            'A' => ['Curva A', $resumo['A'], 'bg-ok text-white'],
            'B' => ['Curva B', $resumo['B'], 'bg-marca text-white'],
            'C' => ['Curva C', $resumo['C'], 'bg-suave text-white'],
            'parados' => ['Parados', $resumo['parados'], 'bg-[#a35d00] text-white'],
            'todos' => ['Todos', null, ''],
        ];
    @endphp
    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card card-corpo"><div class="text-sm text-suave">Curva A</div><div class="mt-1 text-2xl font-bold">{{ $resumo['A'] }} produtos</div><div class="text-sm text-suave">Os que fazem 80% do que vende em peças: nunca deixe faltar.</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">Para comprar</div><div class="mt-1 text-2xl font-bold text-sinal">{{ $resumo['comprar'] }} produtos</div><div class="text-sm text-suave">Abaixo do mínimo ou do que vende em {{ $cobertura }} dias.</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">Parados (sem venda no período)</div><div class="mt-1 text-2xl font-bold text-[#a35d00]">{{ $resumo['parados'] }} produtos</div><div class="text-sm text-suave">{{ Dinheiro::formatar($resumo['valorParado']) }} empatados (pelo custo).</div></div>
    </div>

    <form class="filtros items-end">
        <input type="hidden" name="ver" value="{{ $ver }}">
        <label class="campo"><span>Vendas dos últimos</span><select name="dias" class="input">@foreach ([30, 60, 90, 180, 365] as $d)<option value="{{ $d }}" @selected($d === $dias)>{{ $d }} dias</option>@endforeach</select></label>
        <label class="campo"><span>Comprar para quantos dias</span><select name="cobertura" class="input">@foreach ([15, 30, 45, 60] as $d)<option value="{{ $d }}" @selected($d === $cobertura)>{{ $d }} dias</option>@endforeach</select></label>
        <div class="flex items-end"><button class="btn-primario">Atualizar</button></div>
    </form>

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Lista">
        @foreach ($abas as $chave => [$rot, $qtd, $cor])
            <a href="{{ request()->fullUrlWithQuery(['ver' => $chave]) }}" @class(['inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm font-semibold', 'border-marca bg-marca-claro text-marca' => $ver === $chave, 'border-linha bg-white text-suave hover:border-marca' => $ver !== $chave])>
                {{ $rot }}@if ($qtd !== null)<span class="rounded-full px-1.5 text-xs {{ $cor }}">{{ $qtd }}</span>@endif
            </a>
        @endforeach
    </nav>

    <form method="post" action="{{ route('pedidos-compra.store') }}">
        @csrf
        <div class="card overflow-x-auto">
            <table class="tabela">
                <thead><tr>
                    @can('compras.lancar')<th class="w-8"><input type="checkbox" class="h-4 w-4" aria-label="Marcar todos" onclick="document.querySelectorAll('[data-marcar]').forEach(c => c.checked = this.checked)"></th>@endcan
                    <th>Produto</th><th class="text-center">Curva</th><th class="text-right">Vendido</th><th class="hidden text-right md:table-cell">Por mês</th><th class="text-right">Estoque</th><th class="hidden text-right sm:table-cell">Mínimo</th><th class="hidden lg:table-cell">Última venda</th><th class="text-right">Comprar</th>
                </tr></thead>
                <tbody>
                @forelse ($lista as $i => $l)
                    @php $corCurva = ['A' => 'bg-ok text-white', 'B' => 'bg-marca text-white', 'C' => 'bg-[#e2e8f0] text-texto'][$l->classe] ?? 'bg-white text-suave border border-linha'; @endphp
                    <tr>
                        @can('compras.lancar')<td><input type="hidden" name="itens[{{ $i }}][produto_id]" value="{{ $l->p->id }}"><input type="checkbox" name="itens[{{ $i }}][marcado]" value="1" class="h-4 w-4" data-marcar @checked($ver === 'comprar' && $l->sugerido > 0) aria-label="Comprar {{ $l->p->nome }}"></td>@endcan
                        <td><a href="{{ route('produtos.show', $l->p) }}" class="font-semibold hover:underline">{{ $l->p->nome }}</a><div class="text-xs text-suave">{{ collect([$l->p->codigo, $l->p->fornecedor?->nome])->filter()->join(' · ') }}</div></td>
                        <td class="text-center"><span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold {{ $corCurva }}">{{ $l->classe ?? '–' }}</span></td>
                        <td class="whitespace-nowrap text-right">{{ Produto::formatarQtd($l->qtd) }}<div class="text-xs text-suave">{{ Dinheiro::formatar($l->total) }}</div></td>
                        <td class="hidden text-right md:table-cell">{{ number_format($l->mediaMes, 1, ',', '.') }}</td>
                        @php $selo = (float) $l->p->estoque <= 0 ? 'border-[#ecc3bf] bg-[#fcecea] text-erro' : ($l->p->noMinimo() ? 'border-[#f0d58a] bg-[#fff3d6] text-[#a35d00]' : 'border-[#b7dcc6] bg-[#e6f4ec] text-ok'); @endphp
                        <td class="text-right"><span class="rotulo {{ $selo }}">{{ Produto::formatarQtd($l->p->estoque) }}</span></td>
                        <td class="hidden text-right text-suave sm:table-cell">{{ (float) $l->p->estoque_minimo ? Produto::formatarQtd($l->p->estoque_minimo) : '—' }}</td>
                        <td class="hidden whitespace-nowrap text-sm lg:table-cell">@if ($l->ultima){{ $l->ultima->format('d/m/Y') }}<div class="text-xs text-suave">{{ $l->ultima->diffForHumans() }}</div>@else<span class="text-suave">Nunca</span>@endif</td>
                        <td class="text-right">@can('compras.lancar')<input name="itens[{{ $i }}][quantidade]" value="{{ $l->sugerido ?: '' }}" class="input ml-auto w-20 py-1 text-right text-sm" inputmode="decimal" aria-label="Quantidade para comprar">@else {{ $l->sugerido ?: '—' }} @endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-vazio titulo="Nada nesta lista" texto="Mude o período ou a lista acima." icone="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($qtdLista > 500)<p class="mt-2 text-sm text-suave">Mostrando os 500 primeiros de {{ $qtdLista }}.</p>@endif
        @can('compras.lancar')
            @if ($lista->isNotEmpty())
                <div class="sticky bottom-0 mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-linha bg-white/95 px-4 py-3 shadow-lg backdrop-blur">
                    <p class="text-sm text-suave">Marque os produtos e confira a quantidade. O sistema faz um pedido para cada fornecedor do cadastro do produto.</p>
                    <button class="btn-primario">Criar pedido de compra</button>
                </div>
            @endif
        @endcan
    </form>
    <p class="mt-3 text-sm text-suave">Sugestão de compra: o maior entre o estoque mínimo e a média de venda para {{ $cobertura }} dias, menos o que já tem. Curva ABC pelo valor vendido no período.</p>
</x-app>
