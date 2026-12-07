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

    {{-- Saudação --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1>{{ $h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite') }}, {{ explode(' ', $u->name)[0] }}</h1>
            <p class="mt-1 text-suave">{{ ucfirst(now()->translatedFormat('l, d \\d\\e F')) }}@can('os.ver') · {{ $patioTotal }} {{ $patioTotal === 1 ? 'carro' : 'carros' }} no pátio @if ($entregasHoje) · {{ $entregasHoje }} {{ $entregasHoje === 1 ? 'entrega prevista' : 'entregas previstas' }} hoje @endif @endcan</p>
        </div>
        <div class="flex gap-2 lg:hidden">
            @can('os.editar')<form method="post" action="{{ route('os.balcao') }}">@csrf<button class="btn btn-sm">{!! $svg('balcao', 'h-4 w-4') !!} Venda balcão</button></form>@endcan
        </div>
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
        $corAt = ['erro' => 'bg-[#fff1f2] text-[#e11d48]', 'alerta' => 'bg-[#fffbeb] text-[#d97706]', 'marca' => 'bg-[#eff6ff] text-[#2563eb]'];
    @endphp
    @php
        $din = fn ($c) => 'R$ '.number_format($c / 100, 2, ',', '.');
        $dinCurto = fn ($c) => 'R$ '.number_format($c / 100, 0, ',', '.');
        // Mini gráfico (linha + área) para os cartões de indicador.
        $spark = function (array $v, string $cor) {
            $n = count($v); $max = max(1, max($v ?: [0])); $pts = [];
            foreach (array_values($v) as $i => $y) { $pts[] = round($i * 200 / max(1, $n - 1), 1).' '.round(34 - $y / $max * 28, 1); }
            $linha = 'M'.implode(' L', $pts); $id = 'sp'.substr(md5($cor.implode(',', $v)), 0, 6);
            return '<svg class="mt-3 h-10 w-full" viewBox="0 0 200 38" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="'.$id.'" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="'.$cor.'" stop-opacity=".22"/><stop offset="1" stop-color="'.$cor.'" stop-opacity="0"/></linearGradient></defs><path d="'.$linha.' L200 38 L0 38Z" fill="url(#'.$id.')"/><path d="'.$linha.'" fill="none" stroke="'.$cor.'" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/></svg>';
        };
        $variacao = function ($agora, $antes) {
            if ($antes <= 0) { return $agora > 0 ? ['novo', 'selo-variacao-up'] : null; }
            $p = round(($agora - $antes) / $antes * 100);
            return [($p >= 0 ? '↑ ' : '↓ ').abs($p).'%', $p >= 0 ? 'selo-variacao-up' : 'selo-variacao-dn'];
        };
    @endphp

    @can('financeiro.ver')
        @php
            $ticketSerie = array_map(fn ($f, $o) => $o ? intdiv($f, $o) : 0, $mes['serieFat'], $mes['serieOs']);
            $kpis = [
                ['dinheiro', 'bg-[#eff6ff] text-[#2563eb]', 'Faturamento do mês', $dinCurto($mes['faturamento']), $variacao($mes['faturamento'], $mes['faturamentoAntes']), 'vs. mesmo período do mês passado', $spark($mes['serieFat'], '#3b82f6')],
                ['ok', 'bg-[#ecfdf5] text-[#059669]', 'OS entregues', (string) $mes['os'], $variacao($mes['os'], $mes['osAntes']), 'vs. mesmo período do mês passado', $spark($mes['serieOs'], '#10b981')],
                ['ticket', 'bg-[#f5f3ff] text-[#7c3aed]', 'Ticket médio', $dinCurto($mes['ticket']), $variacao($mes['ticket'], $mes['ticketAntes']), 'vs. mesmo período do mês passado', $spark($ticketSerie, '#8b5cf6')],
                ['grafico', 'bg-[#fff7ed] text-[#ea580c]', 'Previsão de entrada', $dinCurto($mes['previsao']), null, 'OS abertas e prontas, ainda não entregues', ''],
            ];
        @endphp
        <section class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Indicadores do mês">
            @foreach ($kpis as [$icone, $cor, $rot, $valor, $var, $sub, $grafico])
                <div class="card px-5 pb-3 pt-4">
                    <div class="flex items-center justify-between text-[13px] font-medium text-suave">{{ $rot }}<span class="inline-flex h-9 w-9 items-center justify-center rounded-xl {{ $cor }}">{!! $svg($icone, 'h-[18px] w-[18px]') !!}</span></div>
                    <div class="mt-1 text-[28px] font-bold tracking-tight">{{ $valor }}</div>
                    <div class="mt-0.5 flex items-center gap-2 text-[12.5px] text-suave">@if ($var)<span class="{{ $var[1] }}">{{ $var[0] }}</span>@endif<span class="truncate">{{ $sub }}</span></div>
                    {!! $grafico ?: '<div class="mt-3 h-10 border-t border-dashed border-linha pt-2 text-[12.5px] text-suave">Serviços '.e($din($mes['servicos'])).' · Peças '.e($din($mes['pecas'])).'</div>' !!}
                </div>
            @endforeach
        </section>

        @php
            $fat = $mes['meses']->values()->all(); $desp = $mes['despesas']->values()->all(); $rotMeses = $mes['meses']->keys()->map(fn ($k) => ucfirst(\Carbon\Carbon::createFromFormat('!Y-m', $k)->translatedFormat('M')))->all();
            $topo = max(1, max(array_merge($fat, $desp)));
            $passo = 10 ** max(0, floor(log10($topo)) - 0); $topo = ceil($topo / $passo) * $passo;
            $x = fn ($i) => 50 + $i * (570 / max(1, count($fat) - 1));
            $y = fn ($v) => 175 - $v / $topo * 150;
            $linhaFat = collect($fat)->map(fn ($v, $i) => round($x($i), 1).' '.round($y($v), 1))->implode(' L');
            $linhaDesp = collect($desp)->map(fn ($v, $i) => round($x($i), 1).' '.round($y($v), 1))->implode(' L');
        @endphp
        <div class="mb-5 grid gap-4 xl:grid-cols-[1.7fr_1fr]">
            <section class="card px-5 py-4" aria-label="Faturamento e despesas dos últimos 6 meses">
                <div class="flex flex-wrap items-center justify-between gap-2"><h2>Faturamento × despesas</h2>
                    <div class="flex gap-4 text-xs text-suave"><span><i class="mr-1.5 inline-block h-2 w-2 rounded-sm bg-[#2563eb]"></i>Faturamento (OS entregues)</span><span><i class="mr-1.5 inline-block h-2 w-2 rounded-sm bg-[#cbd5e1]"></i>Despesas pagas</span></div></div>
                <svg viewBox="0 0 640 205" class="mt-3 w-full" role="img" aria-label="Gráfico de faturamento e despesas por mês">
                    <defs><linearGradient id="gfat" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#3b82f6" stop-opacity=".25"/><stop offset="1" stop-color="#3b82f6" stop-opacity="0"/></linearGradient></defs>
                    @foreach ([0, .25, .5, .75, 1] as $f)
                        <line x1="50" x2="630" y1="{{ $y($topo * $f) }}" y2="{{ $y($topo * $f) }}" stroke="#eef2f6"/>
                        <text x="0" y="{{ $y($topo * $f) + 4 }}" fill="#94a3b8" font-size="11">{{ $topo * $f >= 100000 ? number_format($topo * $f / 100000, 0, ',', '.').' mil' : number_format($topo * $f / 100, 0, ',', '.') }}</text>
                    @endforeach
                    <path d="M{{ $linhaFat }} L{{ $x(count($fat) - 1) }} 175 L50 175Z" fill="url(#gfat)"/>
                    <path d="M{{ $linhaDesp }}" fill="none" stroke="#cbd5e1" stroke-width="2" stroke-dasharray="5 5"/>
                    <path d="M{{ $linhaFat }}" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linejoin="round"/>
                    @foreach ($fat as $i => $v)
                        <circle cx="{{ $x($i) }}" cy="{{ $y($v) }}" r="{{ $loop->last ? 5 : 3 }}" fill="#fff" stroke="#2563eb" stroke-width="2"><title>{{ $rotMeses[$i] }}: faturamento {{ $din($v) }} · despesas {{ $din($desp[$i]) }}</title></circle>
                        <text x="{{ $x($i) }}" y="198" fill="#64748b" font-size="11" text-anchor="middle">{{ $rotMeses[$i] }}</text>
                    @endforeach
                </svg>
            </section>
            @include('partials.painel-atencao')
        </div>
    @else
        <div class="mb-5">@include('partials.painel-atencao')</div>
    @endcan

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
            $estiloSit = fn ($st) => match ($st) {
                \App\Support\StatusOs::Pronta => ['bg-[#ecfdf5] text-[#047857]', '#10b981', 100],
                \App\Support\StatusOs::Orcamento, \App\Support\StatusOs::Aguardando => ['bg-[#fffbeb] text-[#b45309]', '#f59e0b', 25],
                \App\Support\StatusOs::Aprovada => ['bg-[#f5f3ff] text-[#6d28d9]', '#8b5cf6', 45],
                default => ['bg-[#eff6ff] text-[#1d4ed8]', '#3b82f6', 70],
            };
        @endphp
        <section class="card mb-5 overflow-hidden" aria-label="Carros no pátio">
            <div class="flex items-center justify-between px-5 py-4"><h2>No pátio agora</h2><a href="{{ route('os.index') }}" class="text-sm font-semibold text-marca hover:underline">{{ $patioTotal }} {{ $patioTotal === 1 ? 'carro' : 'carros' }} · ver quadro →</a></div>
            @if ($patioLista->isEmpty())
                <x-vazio titulo="Nenhum carro no pátio agora" texto="Quando um carro chegar, é só clicar em Receber carro." icone="{{ $ic['carro'] }}" />
            @else
                <div class="overflow-x-auto">
                    <table class="tabela">
                        <thead><tr><th>Placa</th><th>Carro</th><th class="hidden md:table-cell">Cliente</th><th>Situação</th><th class="hidden sm:table-cell">No pátio</th><th class="hidden lg:table-cell">Andamento</th>@can('financeiro.ver')<th class="text-right">Total</th>@endcan</tr></thead>
                        <tbody>
                        @foreach ($patioLista as $o)
                            @php [$corSit, $corBarra, $pct] = $estiloSit($o->status); $dias = (int) $o->created_at->copy()->startOfDay()->diffInDays(today()); @endphp
                            <tr class="cursor-pointer" onclick="location.href='{{ route('os.show', $o) }}'">
                                <td><x-placa :placa="$o->veiculo->placa" /></td>
                                <td><a href="{{ route('os.show', $o) }}" class="font-semibold hover:underline">{{ $o->veiculo->exists ? ($o->veiculo->modelo ?: 'Modelo não informado') : 'Venda balcão' }}</a><div class="text-xs text-suave">{{ collect([$o->veiculo->marca, $o->veiculo->ano_modelo])->filter()->join(' · ') ?: 'OS '.$o->numeroFormatado() }}</div></td>
                                <td class="hidden max-w-48 truncate md:table-cell">{{ $o->cliente?->nome ?? '—' }}</td>
                                <td><span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $corSit }}"><span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $o->status->rotulo() }}</span></td>
                                <td class="hidden sm:table-cell"><span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-[#fff1f2] text-[#be123c]' => $dias >= 7, 'bg-[#fffbeb] text-[#b45309]' => $dias >= 3 && $dias < 7, 'bg-[#f1f5f9] text-[#475569]' => $dias < 3])>{{ $dias === 0 ? 'hoje' : ($dias === 1 ? 'há 1 dia' : 'há '.$dias.' dias') }}</span></td>
                                <td class="hidden lg:table-cell"><div class="h-1.5 w-24 overflow-hidden rounded-full bg-[#eef2f6]"><div class="h-full rounded-full" style="width: {{ $pct }}%; background: {{ $corBarra }}"></div></div></td>
                                @can('financeiro.ver')<td class="whitespace-nowrap text-right font-bold">{{ $o->totalFormatado() }}</td>@endcan
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endcan

    @can('financeiro.ver')
        @php
            $diasMes = now()->daysInMonth;
            $maxDia = max(1, collect(range(1, $diasMes))->map(fn ($d) => max($mes['recebidoDia'][$d] ?? 0, $mes['pagoDia'][$d] ?? 0))->max());
            $maxResp = max(1, $mes['responsaveis']->map(fn ($r) => $r['servico'] + $r['peca'])->max() ?? 1);
        @endphp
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
