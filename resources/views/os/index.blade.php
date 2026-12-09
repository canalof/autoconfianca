@php use App\Support\StatusOs; use App\Support\Dinheiro; @endphp
<x-app titulo="Ordens de serviço">
    <x-titulo titulo="Ordens de serviço" :sub="$visao === 'patio' ? $colunas->flatten()->count().' no pátio agora' : null" icone="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 12h6M9 16h4">
        @can('os.editar')
            <form method="post" action="{{ route('os.balcao') }}">@csrf<button class="btn">Venda balcão</button></form>
            <a href="{{ route('recepcao') }}" class="btn-primario">+ Abrir OS pela placa</a>
        @endcan
    </x-titulo>

    <nav class="mb-5 flex gap-1 border-b border-linha" aria-label="Visão">
        @foreach (['patio' => 'No pátio', 'todas' => 'Todas as OS'] as $chave => $rotulo)
            <a href="{{ route('os.index', ['visao' => $chave]) }}" @class([
                '-mb-px border-b-[3px] px-4 py-2.5 text-[15px] font-semibold',
                'border-sinal text-texto' => $visao === $chave,
                'border-transparent text-suave hover:text-texto' => $visao !== $chave,
            ]) @if($visao === $chave) aria-current="page" @endif>{{ $rotulo }}</a>
        @endforeach
    </nav>

    @if ($visao === 'patio')
        @if ($colunas->flatten()->isEmpty())
            <div class="card">
                <x-vazio titulo="Nenhum carro no pátio agora" texto="Quando um carro chegar, digite a placa na Recepção e abra a OS." icone="M5 16h14l-1.5-5.5A2 2 0 0 0 15.6 9H8.4a2 2 0 0 0-1.9 1.5zM7 16v2M17 16v2M7.5 13h.01M16.5 13h.01">
                    @can('os.editar')<a href="{{ route('recepcao') }}" class="btn-primario">Receber um carro</a>@endcan
                </x-vazio>
            </div>
        @else
            <div class="-mx-4 overflow-x-auto px-4 pb-2 lg:mx-0 lg:px-0">
                @php
                    // OS simples: só duas colunas, "Em aberto" e "Fechada".
                    $grupos = \App\Support\ModoOs::simples()
                        ? array_values(array_filter([
                            $colunas->has(StatusOs::Orcamento->value) || $colunas->has(StatusOs::Aguardando->value) ? [StatusOs::Orcamento, StatusOs::orcamentos()] : null,
                            [StatusOs::EmServico, StatusOs::emAberto()], [StatusOs::Pronta, [StatusOs::Pronta]],
                        ]))
                        : array_map(fn ($s) => [$s, [$s]], StatusOs::doPatio());
                @endphp
                <div @class(['grid gap-3', 'min-w-[900px] grid-cols-5' => count($grupos) > 2, 'grid-cols-1 sm:grid-cols-2' => count($grupos) === 2, 'grid-cols-1 sm:grid-cols-3' => count($grupos) === 3])>
                    @foreach ($grupos as [$st, $estados])
                        @php $lista = collect($estados)->flatMap(fn ($e) => $colunas->get($e->value, collect()))->sortByDesc('id')->values(); @endphp
                        <section class="flex flex-col rounded-lg bg-[#e8eaed] p-2" aria-label="{{ $st->rotulo() }}">
                            @php
                                $corCol = match ($st) {
                                    StatusOs::Pronta => ['bg-ok', 'border-l-ok'],
                                    StatusOs::Orcamento, StatusOs::Aguardando => ['bg-[#e0a100]', 'border-l-[#e0a100]'],
                                    StatusOs::Aprovada => ['bg-[#6b3fc4]', 'border-l-[#6b3fc4]'],
                                    default => ['bg-marca', 'border-l-marca'],
                                };
                            @endphp
                            <h2 class="flex items-center justify-between px-2 py-1.5 text-[15px]">
                                <span class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full {{ $corCol[0] }}"></span>{{ $st->rotulo() }}</span>
                                <span class="rounded-full bg-white px-2 text-sm font-semibold text-suave">{{ $lista->count() }}</span>
                            </h2>
                            <div @class(['mt-1 grid gap-2', 'xl:grid-cols-2' => count($grupos) <= 3])>
                                @foreach ($lista as $os)
                                    @php
                                        $diasPatio = (int) $os->created_at->copy()->startOfDay()->diffInDays(today());
                                        $corPatio = $diasPatio >= 7 ? 'bg-[#fcecea] text-erro' : ($diasPatio >= 3 ? 'bg-[#fff3d6] text-[#a35d00]' : 'bg-[#f1f5f9] text-suave');
                                    @endphp
                                    <div class="rounded-lg border border-l-4 border-linha {{ $corCol[1] }} bg-white p-3 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                                    <a href="{{ route('os.show', $os) }}" class="block">
                                        <div class="flex items-center justify-between gap-2">
                                            <x-placa :placa="$os->placaMostrar()" />
                                            <span class="text-sm font-semibold text-suave">#{{ $os->numero }}</span>
                                        </div>
                                        <div class="mt-2 flex items-center gap-1.5">
                                            @if ($os->veiculo->marca)<span class="rounded bg-asfalto px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">{{ \Illuminate\Support\Str::limit($os->veiculo->marca, 10, '') }}</span>@endif
                                            <span class="truncate font-semibold">{{ $os->veiculo->exists ? ($os->veiculo->modelo ?: $os->veiculo->descricao() ?: 'Modelo não informado') : ($os->tipoBalcao() ?? 'Venda balcão').($os->nome_avulso ? ' · '.$os->nome_avulso : '') }}</span>
                                        </div>
                                        <div class="mt-1"><span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $corPatio }}"><svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/></svg>{{ $diasPatio === 0 ? 'Entrou hoje' : ($diasPatio === 1 ? 'Há 1 dia' : 'Há '.$diasPatio.' dias') }}</span></div>
                                        <div class="truncate text-sm text-suave">{{ $os->cliente?->nome ?? 'Sem cliente' }}</div>
                                        <div class="mt-2 flex items-center justify-between text-sm">
                                            <span class="font-semibold">{{ Dinheiro::formatar($os->total_centavos) }}</span>
                                            @if ($os->previsao_entrega)
                                                <span @class(['text-erro font-semibold' => $os->previsao_entrega->isPast() && $st !== StatusOs::Pronta, 'text-suave' => ! $os->previsao_entrega->isPast() || $st === StatusOs::Pronta])>
                                                    {{ $os->previsao_entrega->isToday() ? 'hoje '.$os->previsao_entrega->format('H:i') : $os->previsao_entrega->format('d/m H:i') }}
                                                </span>
                                            @endif
                                        </div>
                                        @if ($os->mecanico)<div class="mt-1 truncate text-xs text-suave">{{ $os->mecanico->name }}</div>@endif
                                    </a>
                                    @if ($os->mensagens_novas)
                                        <a href="{{ route('os.show', $os) }}#conversa-interna" class="rotulo mt-2 border-sinal">{{ $os->mensagens_novas }} nova(s)</a>
                                    @endif
                                    @can('os.editar')
                                        <a href="{{ route('os.edit', $os) }}" class="btn btn-sm mt-2" aria-label="Editar OS {{ $os->numeroFormatado() }}">Editar OS</a>
                                    @endcan
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        @endif
    @else
        @php $temFiltro = $busca || $status || collect($f)->filter()->isNotEmpty(); @endphp
        <form class="card card-corpo mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6" role="search">
            <input type="hidden" name="visao" value="todas">
            <label class="campo lg:col-span-2"><span>Nº, placa ou cliente</span><input name="busca" value="{{ $busca }}" class="input" placeholder="Ex.: 2258, BWW0B92, Maria"></label>
            <label class="campo"><span>CPF/CNPJ</span><input name="documento" value="{{ $f['documento'] }}" class="input" inputmode="numeric"></label>
            <label class="campo"><span>Veículo</span><input name="veiculo" value="{{ $f['veiculo'] }}" class="input" placeholder="Ex.: Onix"></label>
            <label class="campo"><span>Chassi</span><input name="chassi" value="{{ $f['chassi'] }}" class="input"></label>
            <label class="campo"><span>Situação</span>
                <select name="situacao" class="input">
                    <option value="">Todas</option>
                    @foreach (['orcamentos' => 'Orçamentos', 'abertas' => 'Em aberto', 'fechadas' => 'Fechadas (aguardando retirada)', 'finalizadas' => 'Finalizadas (entregues)', 'canceladas' => 'Canceladas'] as $v => $r)<option value="{{ $v }}" @selected($f['situacao'] === $v)>{{ $r }}</option>@endforeach
                </select>
            </label>
            <label class="campo"><span>De</span><input type="date" name="de" value="{{ $f['de']?->format('Y-m-d') }}" class="input"></label>
            <label class="campo"><span>Até</span><input type="date" name="ate" value="{{ $f['ate']?->format('Y-m-d') }}" class="input"></label>
            <label class="campo"><span>Responsável</span>
                <select name="responsavel" class="input"><option value="">Todos</option>@foreach ($mecanicos as $m)<option value="{{ $m->id }}" @selected($f['responsavel'] === $m->id)>{{ $m->name }}</option>@endforeach</select>
            </label>
            <label class="campo"><span>Como conheceu</span>
                <select name="origem" class="input"><option value="">Todas</option>@foreach (\App\Models\OrdemServico::ORIGENS as $o)<option @selected($f['origem'] === $o)>{{ $o }}</option>@endforeach</select>
            </label>
            <div class="flex items-end gap-2 lg:col-span-2">
                <button class="btn-primario">Buscar</button>
                @if ($temFiltro)<a href="{{ route('os.index', ['visao' => 'todas']) }}" class="btn">Limpar</a>@endif
            </div>
        </form>

        <div class="card overflow-x-auto">
            <table class="tabela">
                <thead><tr><th>OS</th><th class="hidden sm:table-cell">Data</th><th>Placa</th><th class="hidden md:table-cell">Veículo</th><th>Cliente</th><th class="hidden lg:table-cell">Responsável</th><th>Situação</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                @forelse ($ordens as $os)
                    <tr>
                        <td>
                            <a class="font-semibold hover:underline" href="{{ route('os.show', $os) }}">{{ $os->numeroFormatado() }}</a>
                            @if ($os->mensagens_novas)
                                <div class="mt-2"><a href="{{ route('os.show', $os) }}#conversa-interna" class="rotulo border-sinal">{{ $os->mensagens_novas }} nova(s)</a></div>
                            @endif
                            @if ($os->status->noPatio())
                                @can('os.editar')
                                    <div class="mt-2"><a href="{{ route('os.edit', $os) }}" class="btn btn-sm" aria-label="Editar OS {{ $os->numeroFormatado() }}">Editar OS</a></div>
                                @endcan
                            @endif
                        </td>
                        <td class="hidden whitespace-nowrap text-sm sm:table-cell">{{ $os->created_at->format('d/m/y') }}<div class="text-suave">{{ $os->created_at->format('H:i') }}{{ $os->entregue_em ? ' – '.$os->entregue_em->format('H:i') : '' }}</div></td>
                        <td><x-placa :placa="$os->placaMostrar()" /></td>
                        <td class="hidden md:table-cell">{{ $os->veiculo->exists ? $os->veiculo->descricao() : $os->tipoBalcao() }}</td>
                        <td>{{ $os->cliente?->nome ?? ($os->nome_avulso ?: '—') }}@if($os->origem)<div class="text-xs text-suave">{{ $os->origem }}</div>@endif</td>
                        <td class="hidden text-sm lg:table-cell">{{ $os->mecanico?->name ?? '—' }}</td>
                        <td><span class="rotulo {{ $os->status->cor() }}">{{ $os->status->rotulo() }}</span></td>
                        <td class="whitespace-nowrap text-right font-semibold">{{ Dinheiro::formatar($os->total_centavos) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-suave">Nenhuma OS encontrada.</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $ordens->links() }}
        </div>
    @endif
</x-app>
