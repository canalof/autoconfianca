<x-app titulo="Painel">
    @php
        $ic = [
            'carro' => 'M5 16h14l-1.5-5.5A2 2 0 0 0 15.6 9H8.4a2 2 0 0 0-1.9 1.5zM7 16v2M17 16v2M7.5 13h.01M16.5 13h.01',
            'balcao' => 'M3 9l1.5-5h15L21 9M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0zM5 13v8h14v-8',
            'agenda' => 'M7 3v4M17 3v4M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z',
            'caixa' => 'M3 7h18v12H3zM3 11h18M7 15h3',
            'os' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 12h6M9 16h4',
            'chave' => 'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
            'ok' => 'M20 6L9 17l-5-5',
            'alerta' => 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
            'dinheiro' => 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
            'ticket' => 'M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3a2 2 0 0 0 0 4v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-3a2 2 0 0 0 0-4z',
            'grafico' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
            'bolo' => 'M20 21V12a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v9M4 16s1.5-1 4-1 4 2 6 2 4-1 4-1M2 21h20M12 10V6M12 3h.01',
            'caixa-estoque' => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
            'zap' => 'M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12z',
            'relogio' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
            'seta' => 'M9 6l6 6-6 6',
        ];
        $svg = fn ($nome, $classe = 'h-5 w-5') => '<svg class="'.$classe.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$ic[$nome].'"/></svg>';
        $h = now()->hour;
        $u = auth()->user();
    @endphp

    {{-- Boas-vindas e atalhos --}}
    <div class="mb-5 overflow-hidden rounded-xl bg-gradient-to-r from-asfalto via-marca-2 to-marca text-white shadow-md">
        <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-5">
            <div>
                <h1 class="text-white">{{ $h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite') }}, {{ explode(' ', $u->name)[0] }}</h1>
                <p class="text-white/75">{{ ucfirst(now()->translatedFormat('l, d \d\e F')) }}@if (isset($porStatus)) · {{ collect($porStatus)->sum() }} {{ collect($porStatus)->sum() === 1 ? 'carro' : 'carros' }} no pátio @endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('os.editar')
                    <a href="{{ route('recepcao') }}" class="inline-flex items-center gap-2 rounded-lg bg-sinal px-4 py-2.5 font-semibold shadow hover:bg-sinal-escuro">{!! $svg('carro') !!} Receber carro</a>
                    <form method="post" action="{{ route('os.balcao') }}">@csrf<button class="inline-flex items-center gap-2 rounded-lg bg-white/15 px-4 py-2.5 font-semibold hover:bg-white/25">{!! $svg('balcao') !!} Venda balcão</button></form>
                @endcan
                @can('agenda.ver')<a href="{{ route('agenda.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-white/15 px-4 py-2.5 font-semibold hover:bg-white/25">{!! $svg('agenda') !!} Agenda</a>@endcan
                @can('caixa.operar')<a href="{{ route('caixa.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-white/15 px-4 py-2.5 font-semibold hover:bg-white/25">{!! $svg('caixa') !!} {{ $caixa ? 'Caixa' : 'Abrir caixa' }}</a>@endcan
            </div>
        </div>
        <div class="marca-faixa h-1"></div>
    </div>

    {{-- Precisa de atenção --}}
    @php
        $din0 = fn ($c) => 'R$ '.number_format($c / 100, 2, ',', '.');
        $atencao = collect([
            $u->can('agenda.ver') && $whatsappEstado && $whatsappEstado !== 'open' ? ['zap', 'erro', 'WhatsApp da oficina desconectado', 'As mensagens automáticas não estão saindo', route('whatsapp.index'), 'Ver'] : null,
            $u->can('agenda.ver') && $pedidosRemarcar ? ['zap', 'alerta', $pedidosRemarcar.' '.($pedidosRemarcar === 1 ? 'cliente quer' : 'clientes querem').' remarcar', 'Pedido recebido pelo WhatsApp', route('whatsapp.index'), 'Ver'] : null,
            $u->can('caixa.operar') && ! $caixa ? ['caixa', 'alerta', 'O caixa está fechado', 'Abra para receber em dinheiro', route('caixa.index'), 'Abrir'] : null,
            $u->can('os.ver') && $atrasadas->isNotEmpty() ? ['relogio', 'erro', $atrasadas->count().' '.($atrasadas->count() === 1 ? 'OS passou' : 'OS passaram').' da previsão', $atrasadas->map(fn ($o) => $o->veiculo->placaFormatada() ?: 'Balcão')->join(', '), route('os.index'), 'Ver'] : null,
            $u->can('financeiro.ver') && $receberVencido ? ['dinheiro', 'erro', $din0($receberVencido).' a receber vencido', 'Clientes com pagamento atrasado', route('receber.index', ['filtro' => 'vencidas']), 'Cobrar'] : null,
            $u->can('financeiro.ver') && $pagarHoje ? ['dinheiro', 'alerta', $din0($pagarHoje).' para pagar até hoje', 'Contas vencendo ou vencidas', route('pagar.index', ['filtro' => 'abertas']), 'Pagar'] : null,
            $u->can('estoque.ver') && $estoqueBaixo ? ['caixa-estoque', 'alerta', $estoqueBaixo.' '.($estoqueBaixo === 1 ? 'produto' : 'produtos').' no estoque mínimo', 'Hora de fazer pedido', route('produtos.index', ['filtro' => 'minimo']), 'Ver'] : null,
            $u->can('agenda.ver') && $lembretesSemana ? ['chave', 'marca', $lembretesSemana.' '.($lembretesSemana === 1 ? 'revisão' : 'revisões').' para avisar', 'Lembretes de revisão vencendo', route('lembretes.index'), 'Avisar'] : null,
            $u->can('agenda.ver') && $posVenda ? ['zap', 'marca', $posVenda.' '.($posVenda === 1 ? 'pós-venda' : 'pós-vendas').' para enviar', 'Perguntar como ficou o carro', route('pos-venda.index'), 'Enviar'] : null,
            $u->can('clientes.ver') && $aniversariosHoje->isNotEmpty() ? ['bolo', 'marca', $aniversariosHoje->count() === 1 ? 'Aniversário de '.$aniversariosHoje->first()->nome : $aniversariosHoje->count().' aniversariantes hoje', $aniversariosHoje->pluck('nome')->join(', '), route('agenda.index'), 'Parabéns'] : null,
        ])->filter();
        $corAt = ['erro' => 'bg-[#fcecea] text-erro', 'alerta' => 'bg-[#fff3d6] text-[#a35d00]', 'marca' => 'bg-marca-claro text-marca'];
    @endphp
    @if ($atencao->isNotEmpty())
        <section class="card mb-5">
            <div class="flex items-center gap-2 border-b border-linha px-5 py-3"><span class="text-sinal">{!! $svg('alerta') !!}</span><h2>Precisa de atenção</h2><span class="rounded-full bg-sinal px-2 text-sm font-semibold text-white">{{ $atencao->count() }}</span></div>
            <div class="grid divide-y divide-linha md:grid-cols-2 md:divide-y-0">
                @foreach ($atencao as [$icone, $cor, $titulo, $sub, $link, $acao])
                    <a href="{{ $link }}" class="flex items-center gap-3 border-linha px-5 py-3 hover:bg-[#faf8f5] md:border-b">
                        <span class="icone-bola h-10 w-10 {{ $corAt[$cor] }}">{!! $svg($icone) !!}</span>
                        <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $titulo }}</span><span class="block truncate text-sm text-suave">{{ $sub }}</span></span>
                        <span class="flex items-center text-sm font-semibold text-marca">{{ $acao }}{!! $svg('seta', 'h-4 w-4') !!}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @can('agenda.ver')
        @if ($agendaHoje->isNotEmpty())
            <div class="card mb-5">
                <div class="flex items-center justify-between border-b border-linha px-5 py-3"><h2 class="flex items-center gap-2"><span class="text-marca">{!! $svg('agenda') !!}</span>Agenda de hoje</h2><a href="{{ route('agenda.index') }}" class="text-sm font-semibold text-marca">Ver agenda</a></div>
                <ul class="divide-y divide-linha">
                    @foreach ($agendaHoje as $a)
                        <li class="flex items-center gap-4 px-5 py-2.5">
                            <span class="rounded-md bg-marca-claro px-2 py-1 text-sm font-bold text-marca">{{ $a->inicio->format('H:i') }}</span>
                            @if ($a->placa)<x-placa :placa="$a->placa" />@endif
                            <span class="min-w-0 flex-1 truncate">{{ $a->nome }} · {{ $a->servico }}</span>
                            <span class="text-sm text-suave">{{ \App\Models\Agendamento::STATUS[$a->status] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endcan

    @can('os.ver')
        @php
            $patio = \App\Support\StatusOs::doPatio();
            if (\App\Support\ModoOs::simples()) {
                $porStatus = collect(['orcamento' => collect(\App\Support\StatusOs::orcamentos())->sum(fn ($e) => $porStatus[$e->value] ?? 0), 'em_servico' => collect(\App\Support\StatusOs::emAberto())->sum(fn ($e) => $porStatus[$e->value] ?? 0), 'pronta' => $porStatus['pronta'] ?? 0]);
                $patio = [\App\Support\StatusOs::Orcamento, \App\Support\StatusOs::EmServico, \App\Support\StatusOs::Pronta];
            }
            $estiloPatio = fn ($st) => match ($st) {
                \App\Support\StatusOs::Pronta => ['ok', 'bg-[#e6f4ec] text-ok', 'border-l-ok'],
                \App\Support\StatusOs::Orcamento, \App\Support\StatusOs::Aguardando => ['os', 'bg-[#fff3d6] text-[#a35d00]', 'border-l-[#e0a100]'],
                default => ['chave', 'bg-marca-claro text-marca', 'border-l-marca'],
            };
        @endphp
        <div class="mb-2 flex items-center justify-between"><h2>No pátio agora</h2><a href="{{ route('os.index') }}" class="text-sm font-semibold text-marca">Ver quadro</a></div>
        <div @class(['mb-5 grid gap-3', 'sm:grid-cols-3' => count($patio) === 3, 'sm:grid-cols-2 lg:grid-cols-5' => count($patio) > 3])>
            @foreach ($patio as $st)
                @php [$icone, $cor, $borda] = $estiloPatio($st); $n = $porStatus[$st->value] ?? 0; @endphp
                <a href="{{ route('os.index') }}" class="card flex items-center gap-4 border-l-4 {{ $borda }} px-5 py-4 hover:border-marca">
                    <span class="icone-bola {{ $cor }}">{!! $svg($icone) !!}</span>
                    <span>
                        <span class="block text-3xl font-bold leading-none">{{ $n }}</span>
                        <span class="mt-1 block text-sm text-suave">{{ \App\Support\ModoOs::simples() ? match ($st) { \App\Support\StatusOs::Pronta => 'Fechadas, aguardando retirada', \App\Support\StatusOs::Orcamento => 'Orçamentos', default => 'Em aberto' } : ($st === \App\Support\StatusOs::Pronta ? 'Prontos' : $st->rotulo()) }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    @endcan

    @can('financeiro.ver')
        @php
            $din = fn ($c) => 'R$ '.number_format($c / 100, 2, ',', '.');
            $diasMes = now()->daysInMonth;
            $maxDia = max(1, collect(range(1, $diasMes))->map(fn ($d) => max($mes['recebidoDia'][$d] ?? 0, $mes['pagoDia'][$d] ?? 0))->max());
            $maxResp = max(1, $mes['responsaveis']->map(fn ($r) => $r['servico'] + $r['peca'])->max() ?? 1);
        @endphp
        @php
            $variacao = function ($agora, $antes) {
                if ($antes <= 0) { return $agora > 0 ? ['novo', 'text-ok'] : null; }
                $p = round(($agora - $antes) / $antes * 100);
                return [($p >= 0 ? '↑ ' : '↓ ').abs($p).'%', $p >= 0 ? 'text-ok' : 'text-erro'];
            };
            $kpis = [
                ['os', 'bg-marca-claro text-marca', 'OS entregues', (string) $mes['os'], $variacao($mes['os'], $mes['osAntes']), null],
                ['dinheiro', 'bg-[#e6f4ec] text-ok', 'Faturamento', $din($mes['faturamento']), $variacao($mes['faturamento'], $mes['faturamentoAntes']), 'Serviços '.$din($mes['servicos']).' · Peças '.$din($mes['pecas'])],
                ['ticket', 'bg-[#f1ecfb] text-[#6b3fc4]', 'Ticket médio', $din($mes['ticket']), $variacao($mes['ticket'], $mes['ticketAntes']), null],
                ['grafico', 'bg-[#fff3d6] text-[#a35d00]', 'Previsão (OS abertas e prontas)', $din($mes['previsao']), null, 'Valor das OS ainda não entregues'],
            ];
        @endphp
        <section class="mb-5">
            <h2 class="mb-2">Vendas de {{ now()->translatedFormat('F') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($kpis as [$icone, $cor, $rot, $valor, $var, $sub])
                    <div class="card card-corpo">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm text-suave">{{ $rot }}</div>
                                <div class="mt-1 text-2xl font-bold">{{ $valor }}</div>
                            </div>
                            <span class="icone-bola {{ $cor }}">{!! $svg($icone) !!}</span>
                        </div>
                        @if ($var)<div class="mt-2 text-sm"><span class="font-semibold {{ $var[1] }}">{{ $var[0] }}</span> <span class="text-suave">vs. mesmo período do mês passado</span></div>@endif
                        @if ($sub)<div class="mt-1 text-sm text-suave">{{ $sub }}</div>@endif
                    </div>
                @endforeach
            </div>
        </section>

        @php $maxMes = max(1, $mes['meses']->max()); @endphp
        <section class="card card-corpo mb-5" aria-label="Faturamento dos últimos 6 meses">
            <div class="mb-4 flex items-baseline justify-between"><h2>Faturamento dos últimos 6 meses</h2><a href="{{ route('relatorios.index') }}" class="text-sm font-semibold text-marca">Relatórios</a></div>
            <div class="flex h-44 items-end gap-3 sm:gap-6">
                @foreach ($mes['meses'] as $ym => $v)
                    @php $atual = $loop->last; @endphp
                    <div class="flex h-full flex-1 flex-col items-center justify-end gap-1" title="{{ $din($v) }}">
                        <span class="text-xs font-semibold {{ $atual ? 'text-marca' : 'text-suave' }}">{{ $v ? 'R$ '.number_format($v / 100000, $v >= 1000000 ? 0 : 1, ',', '.').' mil' : '—' }}</span>
                        <div class="w-full max-w-16 rounded-t-md {{ $atual ? 'bg-gradient-to-t from-marca-2 to-marca' : 'bg-[#c9d6ee]' }}" style="height: {{ max(2, round($v / $maxMes * 100)) }}%"></div>
                        <span class="text-xs font-medium {{ $atual ? 'text-marca' : 'text-suave' }}">{{ ucfirst(\Carbon\Carbon::createFromFormat('!Y-m', $ym)->translatedFormat('M')) }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="mb-5 grid gap-4 lg:grid-cols-2">
            <section class="card card-corpo" aria-label="Recebimentos e pagamentos do mês">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2>Recebido × pago no mês</h2>
                    <a href="{{ route('relatorio.index') }}" class="text-sm font-semibold text-marca">Ver resumo</a>
                </div>
                <div class="mb-3 grid grid-cols-3 gap-2 text-sm">
                    <div><div class="text-suave">Recebido</div><div class="font-semibold text-ok">{{ $din($mes['recebidoMes']) }}</div></div>
                    <div><div class="text-suave">Pago</div><div class="font-semibold text-erro">{{ $din($mes['pagoMes']) }}</div></div>
                    <div><div class="text-suave">Diferença</div><div @class(['font-semibold', 'text-erro' => $mes['recebidoMes'] < $mes['pagoMes']])>{{ $din($mes['recebidoMes'] - $mes['pagoMes']) }}</div></div>
                </div>
                <div class="flex h-32 items-end gap-[2px]" role="img" aria-label="Recebido e pago por dia">
                    @foreach (range(1, $diasMes) as $d)
                        @php $r = $mes['recebidoDia'][$d] ?? 0; $pg = $mes['pagoDia'][$d] ?? 0; @endphp
                        <div class="flex h-full min-w-0 flex-1 items-end gap-px" title="Dia {{ $d }}: recebido {{ $din($r) }} · pago {{ $din($pg) }}">
                            <div class="flex-1 rounded-t-sm bg-ok" style="height: {{ round($r / $maxDia * 100) }}%"></div>
                            <div class="flex-1 rounded-t-sm bg-erro/70" style="height: {{ round($pg / $maxDia * 100) }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex justify-between text-xs text-suave"><span>1</span><span>{{ intdiv($diasMes, 2) }}</span><span>{{ $diasMes }}</span></div>
                <p class="mt-2 text-sm">Hoje: recebido <strong>{{ $din($mes['recebidoHoje']) }}</strong> · pago <strong>{{ $din($mes['pagoHoje']) }}</strong></p>
            </section>

            <section class="card card-corpo" aria-label="Vendas por responsável no mês">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2>Vendas por responsável</h2>
                    <span class="flex gap-3 text-xs text-suave"><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-marca"></span>Serviços</span><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-sinal/60"></span>Peças</span></span>
                </div>
                @forelse ($mes['responsaveis'] as $r)
                    <div class="mb-2">
                        <div class="flex justify-between text-sm"><span class="truncate font-medium">{{ $r['nome'] }}</span><span class="text-suave">{{ $din($r['servico'] + $r['peca']) }}</span></div>
                        <div class="mt-0.5 flex h-3 overflow-hidden rounded-sm bg-fundo" title="Serviços {{ $din($r['servico']) }} · Peças {{ $din($r['peca']) }}">
                            <div class="bg-marca" style="width: {{ round($r['servico'] / $maxResp * 100, 1) }}%"></div>
                            <div class="bg-sinal/60" style="width: {{ round($r['peca'] / $maxResp * 100, 1) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-suave">Nenhuma OS entregue neste mês ainda.</p>
                @endforelse
                <p class="mt-2 text-xs text-suave">Pelo mecânico de cada item (ou o da OS), nas OS entregues no mês.</p>
            </section>
        </div>
    @endcan

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @can('os.ver')
            <div class="card card-corpo"><div class="text-sm text-suave">Carros entregues no mês</div><div class="mt-1 text-3xl font-semibold">{{ $entreguesMes }}</div>@can('financeiro.ver')<div class="text-sm text-suave">R$ {{ number_format($valorEntreguesMes / 100, 2, ',', '.') }} em serviços</div>@endcan</div>
        @endcan
        <div class="card card-corpo"><div class="text-sm text-suave">Clientes</div><div class="mt-1 text-3xl font-semibold">{{ number_format($totalClientes, 0, ',', '.') }}</div><div class="text-sm text-suave">+{{ $clientesMes }} neste mês</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">Veículos</div><div class="mt-1 text-3xl font-semibold">{{ number_format($totalVeiculos, 0, ',', '.') }}</div><div class="text-sm text-suave">+{{ $veiculosMes }} neste mês</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">Consulta de placa no mês</div><div class="mt-1 text-3xl font-semibold">{{ $consultasMes }}</div>@can('financeiro.ver')<div class="text-sm text-suave">R$ {{ number_format($gastoPlacaMes / 100, 2, ',', '.') }} gastos</div>@endcan</div>
    </div>

    <div class="card mt-6">
        <div class="flex items-center justify-between border-b border-linha px-5 py-4">
            <h2>Últimos veículos cadastrados</h2>
            <a href="{{ route('veiculos.index') }}" class="text-sm font-semibold text-marca hover:underline">Ver todos</a>
        </div>
        @if ($ultimosVeiculos->isEmpty())
            <p class="px-5 py-10 text-center text-suave">Nenhum veículo ainda.@can('os.editar') Use <a class="font-semibold underline" href="{{ route('recepcao') }}">Receber um carro</a> para cadastrar o primeiro pela placa.@endcan</p>
        @else
            <ul class="divide-y divide-linha">
                @foreach ($ultimosVeiculos as $v)
                    <li><a href="{{ route('veiculos.show', $v) }}" class="flex items-center gap-4 px-5 py-3 hover:bg-[#fafbfc]">
                        <x-placa :placa="$v->placa" />
                        <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $v->descricao() ?: 'Sem modelo' }}</span><span class="block truncate text-sm text-suave">{{ $v->cliente?->nome ?? 'Sem dono cadastrado' }}</span></span>
                        <span class="hidden text-sm text-suave sm:block">{{ $v->created_at->diffForHumans() }}</span>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </div>
</x-app>
