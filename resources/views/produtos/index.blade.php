@php use App\Support\Dinheiro; use App\Models\Produto; @endphp
<x-app titulo="Produtos">
    <x-titulo titulo="Produtos e estoque" :sub="number_format($produtos->total(), 0, ',', '.').' produtos'.(auth()->user()->can('estoque.editar') ? ' · valor em estoque (custo) '.Dinheiro::formatar($valorEstoque) : '')" icone="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8" cor="bg-[#fff3d6] text-[#a35d00]">
            <a href="{{ route('auxiliar.index', 'categorias') }}" class="btn">Categorias</a>
            <a href="{{ route('auxiliar.index', 'fabricantes') }}" class="btn">Fabricantes</a>
            @can('estoque.editar')<a href="{{ route('balancos.create') }}" class="btn">Balanço</a>@endcan
            @can('estoque.editar')<a href="{{ route('importar', 'produtos') }}" class="btn">Importar</a>@endcan
            @can('estoque.editar')<a href="{{ route('exportar.cadastro', 'produtos') }}" class="btn">Exportar</a>@endcan
            @can('compras.lancar')<a href="{{ route('compras.index') }}" class="btn">Entrada por XML</a>@endcan
            @can('estoque.editar')<a href="{{ route('produtos.create') }}" class="btn-primario">+ Novo produto</a>@endcan
    </x-titulo>

    @if ($qtdMinimo && $filtro !== 'minimo')
        <a href="{{ route('produtos.index', ['filtro' => 'minimo']) }}" class="mb-4 flex items-center justify-between gap-3 rounded-md border border-[#f0d58a] bg-[#fff7df] px-4 py-3 text-[15px] hover:border-sinal">
            <span><strong>{{ $qtdMinimo }} {{ $qtdMinimo === 1 ? 'produto está' : 'produtos estão' }}</strong> no estoque mínimo ou abaixo. Hora de comprar.</span>
            <span class="font-semibold">Ver lista</span>
        </a>
    @endif

    @php $temFiltro = $busca || $filtro || $categoria || collect($f)->filter()->isNotEmpty(); @endphp
    <form class="filtros" role="search">
        <label class="campo lg:col-span-2"><span>Descrição, código, referência ou carro</span>
            <span class="flex gap-2"><input id="busca" name="busca" value="{{ $busca }}" class="input" placeholder="Ex.: pastilha onix, 10003168"><x-leitor-barras campo="busca" /></span>
        </label>
        <label class="campo"><span>Grupo (categoria)</span><select name="categoria" class="input"><option value="">Todos</option>@foreach($categorias as $c)<option value="{{ $c->id }}" @selected((string) $categoria === (string) $c->id)>{{ $c->nome }}</option>@endforeach</select></label>
        <label class="campo"><span>Marca</span><select name="fabricante" class="input"><option value="">Todas</option>@foreach($fabricantes as $fb)<option value="{{ $fb->id }}" @selected($f['fabricante'] === $fb->id)>{{ $fb->nome }}</option>@endforeach</select></label>
        <label class="campo"><span>Fornecedor</span><select name="fornecedor" class="input"><option value="">Todos</option>@foreach($fornecedores as $fo)<option value="{{ $fo->id }}" @selected($f['fornecedor'] === $fo->id)>{{ $fo->nome }}</option>@endforeach</select></label>
        <label class="campo"><span>Onde fica</span><input name="local" value="{{ $f['local'] }}" class="input" placeholder="Ex.: B3"></label>
        <label class="campo"><span>NCM</span><input name="ncm" value="{{ $f['ncm'] }}" class="input" inputmode="numeric"></label>
        <label class="campo"><span>Estoque</span><select name="filtro" class="input"><option value="">Todos</option><option value="minimo" @selected($filtro === 'minimo')>No mínimo ou abaixo</option><option value="negativo" @selected($filtro === 'negativo')>Negativo</option><option value="repetidos" @selected($filtro === 'repetidos')>Mesma referência cadastrada mais de uma vez</option></select></label>
        <label class="campo"><span>Situação</span><select name="situacao" class="input"><option value="">Ativos e inativos</option><option value="ativos" @selected($f['situacao'] === 'ativos')>Só ativos</option><option value="com_saldo" @selected($f['situacao'] === 'com_saldo')>Com saldo</option><option value="inativos" @selected($f['situacao'] === 'inativos')>Inativos</option></select></label>
        <div class="flex items-end gap-2 lg:col-span-2">
            <button class="btn-primario">Buscar</button>
            @if ($temFiltro)<a href="{{ route('produtos.index') }}" class="btn">Limpar</a>@endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th class="hidden md:table-cell">Código</th><th class="hidden lg:table-cell">Referência</th><th>Descrição</th><th class="hidden lg:table-cell">Marca</th><th class="hidden sm:table-cell">Local</th><th class="text-right">Estoque</th><th class="hidden text-right sm:table-cell">Mínimo</th><th class="text-right">Preço</th></tr></thead>
            <tbody>
            @forelse ($produtos as $p)
                <tr @class(['opacity-55' => ! $p->ativo])>
                    <td class="hidden whitespace-nowrap text-sm md:table-cell">{{ $p->codigo ?: $p->codigo_barras }}</td>
                    <td class="hidden whitespace-nowrap text-sm lg:table-cell">{{ $p->referencia_fabricante }}</td>
                    <td><a href="{{ route('produtos.show', $p) }}" class="font-semibold hover:underline">{{ $p->nome }}</a>@if($p->aplicacao)<div class="text-xs"><span class="text-suave">Aplicação:</span> {{ $p->aplicacao }}</div>@endif<div class="text-xs text-suave lg:hidden">{{ collect([$p->marcaNome(), $p->referencia_fabricante ? 'ref. '.$p->referencia_fabricante : null])->filter()->join(' · ') }}</div></td>
                    <td class="hidden text-sm lg:table-cell">{{ $p->marcaNome() }}</td>
                    <td class="hidden sm:table-cell text-sm">{{ $p->localizacao }}</td>
                    @php $selo = (float) $p->estoque <= 0 ? 'border-[#ecc3bf] bg-[#fcecea] text-erro' : ($p->noMinimo() ? 'border-[#f0d58a] bg-[#fff3d6] text-[#a35d00]' : 'border-[#b7dcc6] bg-[#e6f4ec] text-ok'); @endphp
                    <td class="whitespace-nowrap text-right"><span class="rotulo {{ $selo }}" title="{{ (float) $p->estoque <= 0 ? 'Sem estoque' : ($p->noMinimo() ? 'No mínimo' : 'Estoque ok') }}">{{ $p->estoqueFormatado() }}</span></td>
                    <td class="hidden whitespace-nowrap text-right text-suave sm:table-cell">{{ (float) $p->estoque_minimo ? Produto::formatarQtd($p->estoque_minimo) : '—' }}</td>
                    <td class="whitespace-nowrap text-right font-semibold">{{ Dinheiro::formatar($p->preco_centavos) }}</td>
                </tr>
            @empty
                <tr><td colspan="8">@if ($temFiltro)<x-vazio titulo="Nenhum produto com esses filtros" texto="Tente outra palavra, código ou o nome do carro."><a href="{{ route('produtos.index') }}" class="btn">Limpar filtros</a></x-vazio>@else<x-vazio titulo="Nenhum produto ainda" texto="Cadastre manualmente ou importe o XML de uma nota de compra." icone="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8">@can('estoque.editar')<a href="{{ route('produtos.create') }}" class="btn-primario">Cadastrar produto</a>@endcan</x-vazio>@endif</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $produtos->links() }}
    </div>
</x-app>
