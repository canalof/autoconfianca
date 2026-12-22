@php use App\Support\Dinheiro; use App\Services\Financeiro\Financeiro; use App\Models\ContaPagar; @endphp
<x-app titulo="Contas a pagar">
    <x-titulo titulo="Contas a pagar" :sub="'Em aberto '.Dinheiro::formatar($totalAberto).' · próximos 7 dias '.Dinheiro::formatar($totalSemana)" icone="M12 21V3M7 16l5 5 5-5" cor="bg-[#fcecea] text-erro" />
    @if (session('imprimir_conta'))
        <div class="card card-corpo mb-4 flex flex-wrap items-center justify-between gap-3 border-ok/40 bg-[#effaf3]">
            <span class="text-[15px]"><strong>Conta lançada.</strong> Quer imprimir a folha com as parcelas?</span>
            <a href="{{ route('pagar.imprimir', session('imprimir_conta')) }}" target="_blank" class="btn-primario">Imprimir conta lançada</a>
        </div>
    @endif
    @include('financeiro._abas', ['abas' => ['abertas' => 'Em aberto', 'vencidas' => 'Vencidas', 'pagas' => 'Pagas']])
    <form class="filtros" role="search">
        <input type="hidden" name="filtro" value="{{ $filtro }}">
        <label class="campo lg:col-span-2"><span>Descrição ou nº do documento</span><input name="busca" value="{{ $f['busca'] }}" class="input"></label>
        <label class="campo"><span>{{ $filtro === 'pagas' ? 'Pago' : 'Vencimento' }} de</span><input type="date" name="de" value="{{ $f['de']?->format('Y-m-d') }}" class="input"></label>
        <label class="campo"><span>até</span><input type="date" name="ate" value="{{ $f['ate']?->format('Y-m-d') }}" class="input"></label>
        <label class="campo"><span>Fornecedor</span><select name="fornecedor" class="input"><option value="">Todos</option>@foreach ($fornecedores as $fo)<option value="{{ $fo->id }}" @selected($f['fornecedor'] === $fo->id)>{{ $fo->nome }}</option>@endforeach</select></label>
        <label class="campo"><span>Categoria</span><select name="categoria" class="input"><option value="">Todas</option>@foreach (ContaPagar::CATEGORIAS as $cat)<option @selected($f['categoria'] === $cat)>{{ $cat }}</option>@endforeach</select></label>
        <div class="flex flex-wrap items-end gap-2 lg:col-span-6">
            <button class="btn-primario">Buscar</button>
            <a href="{{ request()->url() }}?filtro={{ $filtro }}&periodo=hoje" class="btn">Para hoje</a>
            <a href="{{ request()->url() }}?filtro={{ $filtro }}&periodo=semana" class="btn">Para a semana</a>
            @if (collect($f)->filter()->isNotEmpty())<a href="{{ request()->url() }}?filtro={{ $filtro }}" class="btn">Limpar</a>@endif
            <span class="ml-auto self-center text-[15px]">Total da lista: <strong>{{ Dinheiro::formatar($totalFiltro) }}</strong></span>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th>Vencimento</th><th>Descrição</th><th class="hidden sm:table-cell">Categoria</th><th class="text-right">Valor</th><th></th></tr></thead>
            <tbody>
            @forelse ($contas as $c)
                <tr>
                    <td><x-vencimento :data="$c->vencimento" :quitada="$c->pago_em" /></td>
                    <td><div class="font-medium">{{ $c->descricao }}</div>@if($c->fornecedor)<div class="text-sm text-suave">{{ $c->fornecedor->nome }}{{ $c->documento ? ' · doc. '.$c->documento : '' }}</div>@endif</td>
                    <td class="hidden text-sm sm:table-cell">{{ $c->categoria }}</td>
                    <td class="whitespace-nowrap text-right font-semibold">{{ Dinheiro::formatar($c->valor_centavos) }}</td>
                    <td class="text-right">
                        <a href="{{ route('pagar.imprimir', $c) }}" target="_blank" class="mb-1 inline-block text-sm text-marca underline">Imprimir</a>
                        @if ($c->status === 'aberta')
                            @can('financeiro.editar')
                                <details class="mb-1 text-left">
                                    <summary class="cursor-pointer text-right text-sm text-marca underline">Alterar</summary>
                                    <form method="post" action="{{ route('pagar.update', $c) }}" class="mt-2 grid gap-2 sm:grid-cols-[150px_120px_auto]">
                                        @csrf @method('PUT')
                                        <input type="date" name="vencimento" value="{{ $c->vencimento->format('Y-m-d') }}" class="input py-1 text-sm" aria-label="Vencimento" required>
                                        <input name="valor" value="{{ Dinheiro::campo($c->valor_centavos) }}" data-mascara="dinheiro" inputmode="decimal" class="input py-1 text-right text-sm" aria-label="Valor" required>
                                        <input type="hidden" name="documento" value="{{ $c->documento }}">
                                        <button class="btn btn-sm">Salvar</button>
                                    </form>
                                </details>
                                <form method="post" action="{{ route('pagar.pagar', $c) }}" class="flex justify-end gap-1">
                                    @csrf
                                    <select name="forma" class="input w-auto py-1 text-sm" aria-label="Forma">
                                        @foreach (['pix', 'boleto', 'transferencia', 'dinheiro', 'debito', 'credito'] as $f)<option value="{{ $f }}">{{ Financeiro::FORMAS[$f] }}</option>@endforeach
                                    </select>
                                    <button class="btn btn-sm">Paguei</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-vazio titulo="Nada por aqui" texto="Nenhuma conta a pagar nesta lista." icone="M20 6L9 17l-5-5" /></td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $contas->links() }}
    </div>

    @can('financeiro.editar')
        <section class="card card-corpo mt-6 max-w-3xl">
            <h2 class="mb-3">Lançar despesa</h2>
            <form method="post" action="{{ route('pagar.store') }}" class="grid gap-3 sm:grid-cols-6">
                @csrf
                <x-campo nome="descricao" rotulo="Descrição" required placeholder="Ex.: Aluguel do galpão" class="sm:col-span-3" />
                <label class="campo sm:col-span-3"><span>Categoria</span><select name="categoria" class="input">@foreach(ContaPagar::CATEGORIAS as $cat)<option>{{ $cat }}</option>@endforeach</select></label>
                <label class="campo sm:col-span-3"><span>Fornecedor</span><select name="fornecedor_id" class="input"><option value="">—</option>@foreach($fornecedores as $f)<option value="{{ $f->id }}">{{ $f->nome }}</option>@endforeach</select></label>
                <x-campo nome="valor" rotulo="Valor (R$)" mascara="dinheiro" inputmode="decimal" required class="sm:col-span-1" />
                <x-campo nome="vencimento" rotulo="Vencimento" tipo="date" required class="sm:col-span-2" />
                <x-campo nome="documento" rotulo="Nº do documento" class="sm:col-span-2" />
                <x-campo nome="repetir" rotulo="Repetir por quantos meses" tipo="number" min="1" max="24" valor="1" ajuda="Conta fixa: o mesmo valor todo mês (aluguel, internet)" class="sm:col-span-2" />
                <div class="sm:col-span-6 rounded border border-linha p-3" data-parcelar>
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="campo w-32"><span>Parcelas</span><input type="number" min="1" max="48" value="1" class="input" data-parcelar-qtd></label>
                        <label class="campo w-40"><span>A cada</span><select class="input" data-parcelar-intervalo><option value="30">30 dias</option><option value="mes">mês (mesmo dia)</option><option value="28">28 dias</option><option value="15">15 dias</option><option value="7">7 dias</option></select></label>
                        <button type="button" class="btn" data-parcelar-gerar>Dividir em parcelas</button>
                    </div>
                    <p class="mt-1 text-xs text-suave">Boleto parcelado: o valor acima é o total. Divide, e você pode mudar a data e o valor de cada parcela antes de lançar.</p>
                    <div class="mt-3 space-y-2" data-parcelar-lista></div>
                    <p class="mt-2 text-sm" data-parcelar-soma></p>
                </div>
                <div class="flex items-end sm:col-span-2"><button class="btn-primario">Lançar</button></div>
            </form>
        </section>
    @endcan
</x-app>
