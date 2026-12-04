@php use App\Support\Dinheiro; use App\Services\Financeiro\Financeiro; @endphp
<x-app titulo="Contas a receber">
    <x-titulo titulo="Contas a receber" :sub="'Em aberto '.Dinheiro::formatar($totalAberto).($totalVencido ? ' · vencido '.Dinheiro::formatar($totalVencido) : '')" icone="M12 3v18M17 8l-5-5-5 5" cor="bg-[#e6f4ec] text-ok" />
    @include('financeiro._abas', ['abas' => ['abertas' => 'Em aberto', 'vencidas' => 'Vencidas', 'recebidas' => 'Recebidas']])
    <form class="filtros" role="search">
        <input type="hidden" name="filtro" value="{{ $filtro }}">
        <label class="campo lg:col-span-2"><span>Cliente ou descrição</span><input name="busca" value="{{ $f['busca'] }}" class="input"></label>
        <label class="campo"><span>{{ $filtro === 'recebidas' ? 'Recebido' : 'Vencimento' }} de</span><input type="date" name="de" value="{{ $f['de']?->format('Y-m-d') }}" class="input"></label>
        <label class="campo"><span>até</span><input type="date" name="ate" value="{{ $f['ate']?->format('Y-m-d') }}" class="input"></label>
        <label class="campo lg:col-span-2"><span>Forma</span><select name="forma" class="input"><option value="">Todas</option>@foreach ($formasLista as $fp)<option value="f:{{ $fp->id }}" @selected($f['forma'] === 'f:'.$fp->id)>{{ $fp->nome }}</option>@endforeach @foreach (\App\Services\Financeiro\Financeiro::FORMAS as $v => $nomeF)<option value="{{ $v }}" @selected($f['forma'] === $v)>{{ $nomeF }} (padrão)</option>@endforeach</select></label>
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
            <thead><tr><th>Vencimento</th><th>Cliente / descrição</th><th class="text-right">Valor</th><th></th></tr></thead>
            <tbody>
            @forelse ($contas as $c)
                <tr>
                    <td>@if ($c->status === 'estornada')<div class="whitespace-nowrap font-semibold">{{ $c->vencimento->format('d/m/Y') }}</div><span class="rotulo mt-0.5 border-linha text-suave">Estornada</span>@else<x-vencimento :data="$c->vencimento" :quitada="$c->recebido_em" rotulo-quitada="recebido" />@endif</td>
                    <td>
                        <div class="font-medium">{{ $c->cliente?->nome ?? 'Sem cliente' }}</div>
                        <div class="text-sm text-suave">{{ $c->descricao }}{{ $c->parcela ? ' · '.$c->parcela : '' }} · {{ $c->nomeForma() }}</div>
                    </td>
                    <td class="whitespace-nowrap text-right font-semibold">{{ Dinheiro::formatar($c->valor_centavos) }}</td>
                    <td class="text-right">
                        @if ($c->status === 'estornada')
                            <span class="rotulo border-[#ecc3bf] bg-[#fcf0ef] text-erro">Estornada</span>
                        @elseif ($c->status === 'recebida' && auth()->user()->can('financeiro.editar'))
                            <details class="inline-block text-left">
                                <summary class="cursor-pointer text-sm text-suave">Estornar</summary>
                                <form method="post" action="{{ route('receber.estornar', $c) }}" class="mt-2 flex gap-1" data-confirmar="Registrar estorno de {{ Dinheiro::formatar($c->valor_centavos) }}?">
                                    @csrf<input name="motivo" class="input py-1 text-sm" required minlength="5" placeholder="Motivo" aria-label="Motivo do estorno"><button class="btn-perigo btn-sm">Estornar</button>
                                </form>
                            </details>
                        @endif
                        @if ($c->status === 'aberta')
                            <div class="flex flex-wrap justify-end gap-2">
                                @can('caixa.operar')
                                    <form method="post" action="{{ route('receber.receber', $c) }}" class="flex gap-1">
                                        @csrf
                                        <select name="forma" class="input w-auto py-1 text-sm" aria-label="Forma">
                                            @foreach (Financeiro::IMEDIATAS as $f)<option value="{{ $f }}">{{ Financeiro::FORMAS[$f] }}</option>@endforeach
                                        </select>
                                        <button class="btn btn-sm">Recebi</button>
                                    </form>
                                @endcan
                                @if ($c->cliente && ($l = $c->cliente->linkWhatsapp('Olá, '.explode(' ', $c->cliente->nome)[0].'! Passando para lembrar do pagamento de '.Dinheiro::formatar($c->valor_centavos).' com vencimento em '.$c->vencimento->format('d/m/Y').'. '.auth()->user()->empresa->nome_fantasia)))
                                    <a href="{{ $l }}" target="_blank" rel="noopener" class="btn btn-sm">Cobrar</a>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-vazio titulo="Nada por aqui" texto="Nenhuma conta a receber nesta lista." icone="M20 6L9 17l-5-5" /></td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $contas->links() }}
    </div>

    @can('financeiro.editar')
        <details class="card card-corpo mt-6 max-w-2xl">
            <summary class="cursor-pointer font-semibold">Lançar conta a receber avulsa</summary>
            <form method="post" action="{{ route('receber.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="campo"><span>Cliente</span><select name="cliente_id" class="input"><option value="">—</option>@foreach($clientes as $cl)<option value="{{ $cl->id }}">{{ $cl->nome }}</option>@endforeach</select></label>
                <x-campo nome="descricao" rotulo="Descrição" required />
                <x-campo nome="valor" rotulo="Valor (R$)" mascara="dinheiro" inputmode="decimal" required />
                <x-campo nome="vencimento" rotulo="Vencimento" tipo="date" required />
                <div><button class="btn-primario">Lançar</button></div>
            </form>
        </details>
    @endcan
</x-app>
