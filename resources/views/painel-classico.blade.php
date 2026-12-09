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


    @php
        $mesNome = now()->translatedFormat('M/y');
        $atualizado = 'Últ. atual.: '.now()->format('d/m H:i');
        $diasMes = now()->daysInMonth;
        // Barras por dia do mês (uma ou duas séries), no estilo dos gráficos do painel antigo.
        $barras = function (array $series, string $rotulo) use ($diasMes, $din) {
            $max = 1;
            foreach (range(1, $diasMes) as $d) { foreach ($series as $s) { $max = max($max, (int) ($s['dados'][$d] ?? 0)); } }
            $html = '<div class="mt-3 flex h-36 items-end gap-[2px]" role="img" aria-label="'.e($rotulo).'">';
            foreach (range(1, $diasMes) as $d) {
                $tit = 'Dia '.$d.': '.collect($series)->map(fn ($s) => $s['nome'].' '.($s['moeda'] ?? true ? $din((int) ($s['dados'][$d] ?? 0)) : (int) ($s['dados'][$d] ?? 0)))->join(' · ');
                $html .= '<div class="flex h-full min-w-0 flex-1 items-end gap-px" title="'.e($tit).'">';
                foreach ($series as $s) { $html .= '<div class="flex-1 rounded-t-[2px] '.$s['cor'].'" style="height:'.round(((int) ($s['dados'][$d] ?? 0)) / $max * 100).'%"></div>'; }
                $html .= '</div>';
            }
            $html .= '</div><div class="mt-1 flex justify-between text-[11px] text-suave"><span>1</span><span>'.intdiv($diasMes, 2).'</span><span>'.$diasMes.'</span></div>';
            $html .= '<div class="mt-1 flex flex-wrap gap-3 text-[11.5px] text-suave">'.collect($series)->map(fn ($s) => '<span><i class="mr-1 inline-block h-2 w-2 rounded-sm '.$s['cor'].'"></i>'.e($s['nome']).'</span>')->join('').'</div>';
            return $html;
        };
        $lucro = $mes['faturamento'] - $mes['cmv'] - $mes['pagoMes'];
        $margem = $mes['faturamento'] > 0 ? ($mes['faturamento'] - $mes['cmv']) / $mes['faturamento'] : 0;
        $equilibrio = $margem > 0 ? (int) round($mes['pagoMes'] / $margem) : null;
        $pctServ = ($mes['servicos'] + $mes['pecas']) > 0 ? round($mes['servicos'] / ($mes['servicos'] + $mes['pecas']) * 100) : 0;
        $suporte = 'https://wa.me/5519995667551';
    @endphp

    {{-- Faixa de cima, como no sistema antigo: empresa, alertas, caixa, agenda, suporte e atalhos --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[1fr_1.7fr_1fr_1fr_1.2fr]">
        <section class="painel-caixa">
            <h2 class="painel-caixa-titulo">Empresa</h2>
            <p class="font-semibold">{{ $u->empresa->nome_fantasia ?: $u->empresa->razao_social }}</p>
            @if ($u->empresa->cnpj)<p class="text-sm">{{ \App\Support\Documento::formatar($u->empresa->cnpj) }}</p>@endif
            <p class="mt-1 text-sm text-suave">{{ ucfirst(now()->translatedFormat('l, d/m')) }} · {{ $h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite') }}, {{ explode(' ', $u->name)[0] }}</p>
        </section>
        <section class="painel-caixa border-[#f3c5c5] bg-[#fdf0f0]">
            <h2 class="painel-caixa-titulo">Alertas @if ($atencao->isNotEmpty())<span class="ml-1 rounded-full bg-sinal px-1.5 text-[11px] text-white">{{ $atencao->count() }}</span>@endif</h2>
            @if ($atencao->isEmpty())
                <p class="text-sm text-suave">Tudo em dia por aqui.</p>
            @else
                <ul class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
                    @foreach ($atencao->take(6) as [$icone, $cor, $titulo, $sub, $link, $acao])
                        <li class="truncate"><a href="{{ $link }}" class="hover:underline" title="{{ $sub }}">{{ $titulo }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="painel-caixa">
            <h2 class="painel-caixa-titulo">Caixa</h2>
            @if ($caixa)
                <p class="text-sm">Aberto desde <strong>{{ $caixa->aberto_em->format('d/m H:i') }}</strong></p>
                @can('financeiro.ver')<p class="text-sm">Dinheiro na gaveta: <strong>{{ $din($caixa->dinheiroEsperado()) }}</strong></p>@endcan
                @if (! $caixa->aberto_em->isToday())<p class="text-sm font-semibold text-erro">Feche o caixa do dia anterior</p>@endif
            @else
                <p class="text-sm">Fechado</p>
            @endif
            @can('caixa.operar')<a href="{{ route('caixa.index') }}" class="mt-1 inline-block text-sm font-semibold text-marca hover:underline">{{ $caixa ? 'Ver caixa' : 'Abrir caixa' }}</a>@endcan
        </section>
        <section class="painel-caixa">
            <h2 class="painel-caixa-titulo">Hoje</h2>
            <ul class="space-y-0.5 text-sm">
                @can('os.ver')<li><a href="{{ route('os.index') }}" class="hover:underline">No pátio: <strong>{{ $patioTotal }}</strong></a>{{ $entregasHoje ? ' · entregar hoje: '.$entregasHoje : '' }}</li>@endcan
                @can('agenda.ver')<li><a href="{{ route('agenda.index') }}" class="hover:underline">Agenda: <strong>{{ $agendaHoje->count() }}</strong> {{ $agendaHoje->count() === 1 ? 'horário' : 'horários' }}</a></li>@endcan
                @can('clientes.ver')@if ($aniversariosHoje->isNotEmpty())<li>Aniversário: {{ $aniversariosHoje->pluck('nome')->map(fn ($n) => explode(' ', $n)[0])->join(', ') }}</li>@endif @endcan
            </ul>
        </section>
        <section class="painel-caixa">
            <h2 class="painel-caixa-titulo">Atalhos</h2>
            <div class="flex flex-wrap gap-x-3 gap-y-1 text-sm">
                @can('os.editar')<a href="{{ route('recepcao') }}" class="font-semibold text-marca hover:underline">Receber carro</a>
                <a href="{{ route('recepcao') }}#servico-rapido" class="font-semibold text-marca hover:underline">Serviço rápido</a>@endcan
                @can('agenda.ver')<a href="{{ route('agenda.index') }}" class="font-semibold text-marca hover:underline">Agenda</a>@endcan
                @can('financeiro.editar')<a href="{{ route('receber.create') }}" class="font-semibold text-marca hover:underline">Conta a receber</a>@endcan
                <a href="{{ $suporte }}" target="_blank" rel="noopener" class="font-semibold text-ok hover:underline">Suporte (WhatsApp)</a>
            </div>
        </section>
    </div>

    @can('financeiro.ver')
        <div class="mb-4 grid gap-4 xl:grid-cols-2">
            {{-- Vendas --}}
            <fieldset class="quadro">
                <legend>Vendas</legend>
                <p class="painel-sub">Vendas do mês de {{ $mesNome }}. {{ $atualizado }}</p>
                <div class="painel-tiles">
                    <div class="painel-tile"><span>O.S. entregues</span><strong>{{ $mes['os'] }}</strong></div>
                    <div class="painel-tile"><span>Tk. médio</span><strong>{{ $din($mes['ticket']) }}</strong></div>
                    <div class="painel-tile"><span>Faturamento</span><strong>{{ $din($mes['faturamento']) }}</strong></div>
                    <div class="painel-tile"><span>Previsão</span><strong>{{ $din($mes['previsao']) }}</strong></div>
                </div>
                <p class="mt-2 text-center text-[12.5px] text-suave">Serviços {{ $din($mes['servicos']) }} · Peças {{ $din($mes['pecas']) }}</p>
                {!! $barras([['nome' => 'Faturamento do dia (OS entregues)', 'cor' => 'bg-marca', 'dados' => $mes['faturamentoDia']]], 'Faturamento por dia') !!}
            </fieldset>

            {{-- Estoque --}}
            <fieldset class="quadro">
                <legend>Estoque</legend>
                <p class="painel-sub">Entradas × saídas do estoque do mês de {{ $mesNome }} (a custo). {{ $atualizado }}</p>
                <div class="painel-tiles">
                    <div class="painel-tile"><span>Entradas</span><strong>{{ $din($mes['entradas']) }}</strong></div>
                    <div class="painel-tile"><span>Saídas (CMV)</span><strong>{{ $din($mes['cmv']) }}</strong></div>
                    <div class="painel-tile"><span>Perdas</span><strong>{{ $din($mes['quebra']) }}</strong></div>
                    <div class="painel-tile"><span>Estoque mínimo</span><strong><a href="{{ route('produtos.index', ['filtro' => 'minimo']) }}" class="hover:underline">{{ $estoqueBaixo }}</a></strong></div>
                </div>
                {!! $barras([['nome' => 'Entradas', 'cor' => 'bg-ok', 'dados' => $mes['entradasDia']], ['nome' => 'Saídas (CMV)', 'cor' => 'bg-sinal/70', 'dados' => $mes['saidasDia']]], 'Entradas e saídas do estoque por dia') !!}
            </fieldset>

            {{-- Financeiro --}}
            <fieldset class="quadro">
                <legend>Financeiro</legend>
                <p class="painel-sub">Recebimentos × pagamentos do mês de {{ $mesNome }}. {{ $atualizado }}</p>
                <div class="painel-tiles">
                    <div class="painel-tile"><span>Recebimentos</span><strong class="text-ok">{{ $din($mes['recebidoMes']) }}</strong></div>
                    <div class="painel-tile"><span>Pagamentos</span><strong class="text-erro">{{ $din($mes['pagoMes']) }}</strong></div>
                    <div class="painel-tile"><span>Diferença</span><strong @class(['text-erro' => $mes['recebidoMes'] < $mes['pagoMes']])>{{ $din($mes['recebidoMes'] - $mes['pagoMes']) }}</strong></div>
                    <div class="painel-tile"><span>A pagar em 7 dias</span><strong><a href="{{ route('fluxo.index') }}" class="hover:underline">{{ $din($pagarSemana) }}</a></strong></div>
                </div>
                {!! $barras([['nome' => 'Recebido', 'cor' => 'bg-ok', 'dados' => $mes['recebidoDia']], ['nome' => 'Pago', 'cor' => 'bg-erro/70', 'dados' => $mes['pagoDia']]], 'Recebido e pago por dia') !!}
            </fieldset>

            {{-- Funcionário --}}
            <fieldset class="quadro">
                <legend>Funcionário</legend>
                <p class="painel-sub">Vendas por responsável do mês de {{ $mesNome }}. {{ $atualizado }}</p>
                <div class="painel-tiles">
                    <div class="painel-tile"><span>% Prod.</span><strong>{{ $mes['servicos'] + $mes['pecas'] ? (100 - $pctServ).'%' : '—' }}</strong></div>
                    <div class="painel-tile"><span>% Serv.</span><strong>{{ $mes['servicos'] + $mes['pecas'] ? $pctServ.'%' : '—' }}</strong></div>
                    <div class="painel-tile"><span>Mecânicos</span><strong>{{ $mecanicos }}</strong></div>
                    <div class="painel-tile"><span>Usuários</span><strong>{{ $usuariosAtivos }}</strong></div>
                </div>
                @php $maxResp = max(1, $mes['responsaveis']->map(fn ($r) => $r['servico'] + $r['peca'])->max() ?? 1); @endphp
                <div class="mt-3 space-y-2">
                    @forelse ($mes['responsaveis']->take(6) as $r)
                        <div>
                            <div class="flex justify-between text-sm"><span class="truncate font-medium">{{ $r['nome'] }}</span><span class="text-suave">{{ $din($r['servico'] + $r['peca']) }}</span></div>
                            <div class="mt-0.5 flex h-3 overflow-hidden rounded-sm bg-fundo" title="Serviços {{ $din($r['servico']) }} · Peças {{ $din($r['peca']) }}">
                                <div class="bg-marca" style="width: {{ round($r['servico'] / $maxResp * 100, 1) }}%"></div>
                                <div class="bg-sinal/60" style="width: {{ round($r['peca'] / $maxResp * 100, 1) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm text-suave">Nenhuma OS entregue neste mês ainda.</p>
                    @endforelse
                    <div class="flex gap-3 text-[11.5px] text-suave"><span><i class="mr-1 inline-block h-2 w-2 rounded-sm bg-marca"></i>Serviços</span><span><i class="mr-1 inline-block h-2 w-2 rounded-sm bg-sinal/60"></i>Peças</span></div>
                </div>
            </fieldset>

            {{-- Marketing --}}
            <fieldset class="quadro">
                <legend>Marketing</legend>
                <p class="painel-sub">Agenda, preventivas e relacionamento do mês de {{ $mesNome }}. {{ $atualizado }}</p>
                <div class="painel-tiles">
                    <div class="painel-tile"><span>Agendas no mês</span><strong><a href="{{ route('agenda.index') }}" class="hover:underline">{{ (int) $mes['agendasDia']->sum() }}</a></strong></div>
                    <div class="painel-tile"><span>Preventivas</span><strong><a href="{{ route('lembretes.index') }}" class="hover:underline">{{ $lembretesPendentes }}</a></strong></div>
                    <div class="painel-tile"><span>Pós-venda</span><strong><a href="{{ route('pos-venda.index') }}" class="hover:underline">{{ $posVenda }}</a></strong></div>
                    <div class="painel-tile"><span>Aniversariantes</span><strong>{{ $aniversariosMes }}</strong></div>
                </div>
                {!! $barras([['nome' => 'Agendamentos por dia', 'cor' => 'bg-[#8b5cf6]', 'dados' => $mes['agendasDia'], 'moeda' => false]], 'Agendamentos por dia') !!}
            </fieldset>

            {{-- Resultado --}}
            <fieldset class="quadro">
                <legend>Resultado</legend>
                <p class="painel-sub">Resultado do mês de {{ $mesNome }}: faturamento − custo das peças − contas pagas. {{ $atualizado }}</p>
                <div class="painel-tiles">
                    <div class="painel-tile painel-tile-amarelo"><span>Ponto de equilíbrio</span><strong>{{ $equilibrio !== null ? $din($equilibrio) : '—' }}</strong></div>
                    <div class="painel-tile painel-tile-amarelo"><span>Atingido</span><strong>{{ $equilibrio ? min(999, round($mes['faturamento'] / max(1, $equilibrio) * 100)).'%' : '—' }}</strong></div>
                    <div class="painel-tile painel-tile-amarelo sm:col-span-2"><span>Lucro ou prejuízo</span><strong @class(['text-ok' => $lucro > 0, 'text-erro' => $lucro < 0])>{{ $din($lucro) }}</strong></div>
                </div>
                @php
                    $fat = $mes['meses']->values()->all(); $desp = $mes['despesas']->values()->all();
                    $rotMeses = $mes['meses']->keys()->map(fn ($k) => ucfirst(\Carbon\Carbon::createFromFormat('!Y-m', $k)->translatedFormat('M')))->all();
                    $topo = max(1, max(array_merge($fat, $desp)));
                @endphp
                <div class="mt-3 grid h-36 grid-cols-6 items-end gap-3" role="img" aria-label="Faturamento e despesas dos últimos 6 meses">
                    @foreach ($fat as $i => $v)
                        <div class="flex h-full flex-col justify-end" title="{{ $rotMeses[$i] }}: faturamento {{ $din($v) }} · despesas {{ $din($desp[$i]) }}">
                            <div class="flex h-full items-end gap-1"><div class="flex-1 rounded-t-[2px] bg-marca" style="height: {{ round($v / $topo * 100) }}%"></div><div class="flex-1 rounded-t-[2px] bg-[#cbd5e1]" style="height: {{ round($desp[$i] / $topo * 100) }}%"></div></div>
                            <div class="mt-1 text-center text-[11px] text-suave">{{ $rotMeses[$i] }}</div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex gap-3 text-[11.5px] text-suave"><span><i class="mr-1 inline-block h-2 w-2 rounded-sm bg-marca"></i>Faturamento (6 meses)</span><span><i class="mr-1 inline-block h-2 w-2 rounded-sm bg-[#cbd5e1]"></i>Despesas pagas</span></div>
            </fieldset>
        </div>
    @else
        <div class="mb-4">@include('partials.painel-atencao')</div>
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

</x-app>
