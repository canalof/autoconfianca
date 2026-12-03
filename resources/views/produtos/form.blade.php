@php use App\Support\Dinheiro; use App\Models\Produto; $novo = ! $produto->exists; @endphp
<x-app :titulo="$novo ? 'Novo produto' : 'Editar produto'">
    <h1 class="mb-5">{{ $novo ? 'Novo produto' : 'Editar '.$produto->nome }}</h1>
    <form method="post" data-avisar-saida action="{{ $novo ? route('produtos.store') : route('produtos.update', $produto) }}" class="card card-corpo max-w-3xl">
        @csrf @unless($novo) @method('put') @endunless
        @include('partials.duplicados')
        <div class="grid gap-4 md:grid-cols-6">
            <x-campo nome="nome" rotulo="Nome" :valor="$produto->nome" required class="md:col-span-4" placeholder="Ex.: Pastilha de freio dianteira HB20" />
            <label class="campo md:col-span-2"><span>Fabricante / marca</span>
                <input name="fabricante_nome" list="lista-fabricantes" value="{{ old('fabricante_nome', $produto->fabricante?->nome ?? $produto->marca) }}" class="input" maxlength="80" placeholder="Escolha ou digite" autocomplete="off">
                <datalist id="lista-fabricantes">@foreach($fabricantes as $f)<option value="{{ $f->nome }}"></option>@endforeach</datalist>
            </label>
            <label class="campo md:col-span-2"><span>Categoria</span>
                <input name="categoria_nome" list="lista-categorias" value="{{ old('categoria_nome', $produto->categoria?->nome) }}" class="input" maxlength="80" placeholder="Escolha ou digite" autocomplete="off">
                <datalist id="lista-categorias">@foreach($categorias as $c)<option value="{{ $c->nome }}"></option>@endforeach</datalist>
            </label>
            <label class="campo md:col-span-2"><span>Fornecedor</span>
                <select name="fornecedor_id" class="input"><option value="">—</option>@foreach($fornecedores as $f)<option value="{{ $f->id }}" @selected((int) old('fornecedor_id', $produto->fornecedor_id) === $f->id)>{{ $f->nome }}</option>@endforeach</select>
            </label>
            <x-campo nome="aplicacao" rotulo="Aplicação (em quais carros serve)" :valor="$produto->aplicacao" maxlength="255" class="md:col-span-4" placeholder="Ex.: Onix 1.0 2016 a 2019, Prisma · ou: Todos" />
            <p class="-mt-2 text-xs text-suave md:col-span-6">Fabricante ou categoria nova? É só digitar o nome: ela é cadastrada ao salvar. Para corrigir ou desativar, use <a href="{{ route('auxiliar.index', 'categorias') }}" class="underline" target="_blank">Categorias</a> ou <a href="{{ route('auxiliar.index', 'fabricantes') }}" class="underline" target="_blank">Fabricantes</a>.</p>
            <x-campo nome="codigo" rotulo="Código interno" :valor="$produto->codigo" class="md:col-span-2" :placeholder="$novo ? 'Automático: '.Produto::proximoCodigo() : ''" :ajuda="$novo ? 'Deixe em branco para gerar' : null" />
            <div class="md:col-span-2">
                <x-campo nome="codigo_barras" rotulo="Código de barras" :valor="$produto->codigo_barras" inputmode="numeric" />
                <x-leitor-barras campo="codigo_barras" class="mt-2" />
            </div>
            <x-campo nome="referencia_fabricante" rotulo="Referência do fabricante" :valor="$produto->referencia_fabricante" class="md:col-span-2" />
            <x-campo nome="grupo_equivalencia" rotulo="Grupo de equivalência (mesmo código nas peças compatíveis)" :valor="$produto->grupo_equivalencia" maxlength="80" class="md:col-span-2" />
            <x-campo nome="ncm" rotulo="NCM" :valor="$produto->ncm" inputmode="numeric" maxlength="8" ajuda="Necessário para emitir nota" class="md:col-span-2" />
            <label class="campo md:col-span-2"><span>Unidade</span>
                <select name="unidade" class="input">@foreach(Produto::UNIDADES as $u => $r)<option value="{{ $u }}" @selected(old('unidade', $produto->unidade) === $u)>{{ $u }} · {{ $r }}</option>@endforeach</select>
            </label>
            <x-campo nome="localizacao" rotulo="Onde fica" :valor="$produto->localizacao" placeholder="Ex.: Prateleira B3" class="md:col-span-2" />
            <x-campo nome="estoque_minimo" rotulo="Estoque mínimo" :valor="(float) $produto->estoque_minimo ? Produto::formatarQtd($produto->estoque_minimo) : ''" inputmode="decimal" ajuda="Avisa quando chegar nesse número" class="md:col-span-3" />
            <x-campo nome="custo" rotulo="Custo médio (R$)" :valor="Dinheiro::campo($produto->custo_centavos)" mascara="dinheiro" inputmode="decimal" :ajuda="$novo ? 'Custo de compra' : 'Recalculado a cada entrada com custo'" class="md:col-span-3" />
            <x-campo nome="preco" rotulo="Preço de venda (R$)" :valor="Dinheiro::campo($produto->preco_centavos)" mascara="dinheiro" inputmode="decimal" class="md:col-span-3" />
            @if ($novo)
                <x-campo nome="estoque_inicial" rotulo="Quantidade em estoque agora" inputmode="decimal" class="md:col-span-3" />
            @else
                <label class="flex items-center gap-2 self-end pb-3 text-[15px] md:col-span-3"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" class="h-5 w-5 accent-asfalto" @checked($produto->ativo)> Produto ativo</label>
            @endif
        </div>
        <div class="mt-5 flex gap-3">
            <button class="btn-primario">{{ $novo ? 'Cadastrar produto' : 'Salvar produto' }}</button>
            <a href="{{ $novo ? route('produtos.index') : route('produtos.show', $produto) }}" class="btn">Voltar</a>
        </div>
    </form>
</x-app>
