<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OrdemServico;
use App\Support\StatusOs;
use App\Models\PlacaConsulta;
use App\Models\Veiculo;

class PainelController extends Controller
{
    public function __invoke()
    {
        if (\App\Support\Area::locadora()) {
            return redirect()->route('locadora.painel');
        }
        $inicioMes = now()->startOfMonth();

        $tema = auth()->user()->temaTela();

        $dados = $this->resumoDoMes($inicioMes) + [
            'totalClientes' => Cliente::count(),
            'clientesMes' => Cliente::where('created_at', '>=', $inicioMes)->count(),
            'totalVeiculos' => Veiculo::count(),
            'veiculosMes' => Veiculo::where('created_at', '>=', $inicioMes)->count(),
            'osAntigas' => \App\Models\HistoricoOsAnterior::count(),
            'ultimosVeiculos' => Veiculo::with('cliente')->latest()->limit(6)->get(),
            'patioLista' => OrdemServico::with(['veiculo', 'cliente'])->whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio()))->orderBy('created_at')->limit(8)->get(),
            'patioTotal' => OrdemServico::whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio()))->count(),
            'entregasHoje' => OrdemServico::whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio()))->whereDate('previsao_entrega', today())->count(),
            'porStatus' => OrdemServico::whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio()))
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'entreguesMes' => OrdemServico::where('status', StatusOs::Entregue->value)->where('entregue_em', '>=', $inicioMes)->count(),
            'valorEntreguesMes' => (int) OrdemServico::where('status', StatusOs::Entregue->value)->where('entregue_em', '>=', $inicioMes)->sum('total_centavos'),
            'agendaHoje' => \App\Models\Agendamento::with('veiculo')->whereDate('inicio', today())->whereNotIn('status', ['cancelado'])->orderBy('inicio')->get(),
            'estoqueBaixo' => \App\Models\Produto::abaixoDoMinimo()->count(),
            'receberVencido' => (int) \App\Models\ContaReceber::where('status', 'aberta')->where('vencimento', '<', today())->sum('valor_centavos'),
            'pagarHoje' => (int) \App\Models\ContaPagar::where('status', 'aberta')->where('vencimento', '<=', today())->sum('valor_centavos'),
            // Com WhatsApp automático os lembretes saem sozinhos às 9h: o aviso de "para enviar" só vale sem ele
            'lembretesSemana' => app(\App\Services\WhatsApp\WhatsApp::class)->disponivel(auth()->user()->empresa) ? 0
                : \App\Models\Lembrete::where('status', 'pendente')->whereBetween('data_prevista', [today()->subDays(30), today()->addDays(7)])->count(),
            'whatsappEstado' => app(\App\Services\WhatsApp\WhatsApp::class)->disponivel(auth()->user()->empresa) ? auth()->user()->empresa->whatsapp_estado : null,
            'pedidosRemarcar' => \App\Models\MensagemRecebida::where('acao', 'pediu_remarcar')->whereNull('vista_em')->count(),
            'caixa' => \App\Models\Caixa::aberto(),
            'usuariosAtivos' => \App\Models\User::where('ativo', true)->count(),
            'mecanicos' => \App\Models\User::where('ativo', true)->where('perfil', \App\Support\Perfil::Mecanico)->count(),
            'lembretesPendentes' => \App\Models\Lembrete::where('status', 'pendente')->whereBetween('data_prevista', [today()->subDays(30), today()->addDays(30)])->count(),
            'aniversariosMes' => Cliente::whereNotNull('nascimento')->whereMonth('nascimento', now()->month)->count(),
            'receberAberto' => (int) \App\Models\ContaReceber::where('status', 'aberta')->sum('valor_centavos'),
            'pagarSemana' => (int) \App\Models\ContaPagar::where('status', 'aberta')->whereBetween('vencimento', [today(), today()->addDays(7)])->sum('valor_centavos'),
            'posVenda' => app(\App\Services\WhatsApp\WhatsApp::class)->disponivel(auth()->user()->empresa) ? 0 : \App\Services\Os\PosVenda::pendentes(auth()->user()->empresa)->count(),
            'aniversariosHoje' => Cliente::whereNotNull('nascimento')->whereMonth('nascimento', now()->month)->whereDay('nascimento', now()->day)->orderBy('nome')->limit(5)->get(['id', 'nome', 'whatsapp', 'telefone']),
            'atrasadas' => OrdemServico::with(['veiculo', 'cliente'])
                ->whereIn('status', [StatusOs::Aprovada->value, StatusOs::EmServico->value, StatusOs::Orcamento->value, StatusOs::Aguardando->value])
                ->whereNotNull('previsao_entrega')->where('previsao_entrega', '<', now())->orderBy('previsao_entrega')->limit(5)->get(),
        ];
        $dados['atencao'] = \App\Support\PendenciasHoje::para(auth()->user(), $dados);

        return view(match ($tema) { 'classico' => 'painel-classico', 'premium' => 'painel-premium', default => 'painel' }, $dados);
    }

    /** Números do mês no estilo do painel antigo: vendas, financeiro por dia e vendas por responsável. */
    private function resumoDoMes(\Carbon\CarbonInterface $inicioMes): array
    {
        $entregues = OrdemServico::where('status', StatusOs::Entregue->value)->where('entregue_em', '>=', $inicioMes);
        $qtdOs = (clone $entregues)->count();
        $faturamento = (int) (clone $entregues)->sum('total_centavos');
        $previsao = (int) OrdemServico::whereIn('status', [StatusOs::Aprovada->value, StatusOs::EmServico->value, StatusOs::Pronta->value])->sum('total_centavos');

        $itens = \App\Models\OrdemServicoItem::query()
            ->join('ordens_servico', 'ordens_servico.id', '=', 'ordem_servico_itens.ordem_servico_id')
            ->where('ordens_servico.status', StatusOs::Entregue->value)
            ->where('ordens_servico.entregue_em', '>=', $inicioMes)
            ->whereNull('ordens_servico.deleted_at')
            ->where('ordem_servico_itens.situacao', 'aprovado');
        $porTipo = (clone $itens)->groupBy('ordem_servico_itens.tipo')
            ->selectRaw('ordem_servico_itens.tipo as tipo, SUM(ordem_servico_itens.quantidade * ordem_servico_itens.valor_unitario_centavos) as total')
            ->pluck('total', 'tipo');
        $porResponsavel = (clone $itens)
            ->selectRaw('COALESCE(ordem_servico_itens.mecanico_id, ordens_servico.mecanico_id) as responsavel, ordem_servico_itens.tipo as tipo, SUM(ordem_servico_itens.quantidade * ordem_servico_itens.valor_unitario_centavos) as total')
            ->groupByRaw('COALESCE(ordem_servico_itens.mecanico_id, ordens_servico.mecanico_id), ordem_servico_itens.tipo')
            ->get();
        $nomes = \App\Models\User::whereIn('id', $porResponsavel->pluck('responsavel')->filter()->unique())->pluck('name', 'id');
        $responsaveis = $porResponsavel->groupBy('responsavel')->map(fn ($g, $id) => [
            'nome' => $nomes[$id] ?? 'Sem responsável',
            'servico' => (int) $g->where('tipo', 'servico')->sum('total'),
            'peca' => (int) $g->where('tipo', 'peca')->sum('total'),
        ])->sortByDesc(fn ($r) => $r['servico'] + $r['peca'])->values();

        $recebidoDia = \App\Models\ContaReceber::where('status', 'recebida')->where('forma_recebida', '!=', 'abatimento')->where('recebido_em', '>=', $inicioMes)->get(['recebido_em', 'valor_centavos'])
            ->groupBy(fn ($c) => (int) $c->recebido_em->format('j'))->map->sum('valor_centavos');
        $pagoDia = \App\Models\ContaPagar::where('status', 'paga')->where('pago_em', '>=', $inicioMes)->get(['pago_em', 'valor_centavos'])
            ->groupBy(fn ($c) => (int) $c->pago_em->format('j'))->map->sum('valor_centavos');

        // Mesmo pedaço do mês passado (dia 1 até o dia de hoje), para comparar sem distorcer.
        $antes = [$inicioMes->copy()->subMonthNoOverflow(), $inicioMes->copy()->subMonthNoOverflow()->addDays(now()->day - 1)->endOfDay()];
        $entreguesAntes = OrdemServico::where('status', StatusOs::Entregue->value)->whereBetween('entregue_em', $antes);
        $osAntes = (clone $entreguesAntes)->count();
        $fatAntes = (int) (clone $entreguesAntes)->sum('total_centavos');
        $seisMeses = OrdemServico::where('status', StatusOs::Entregue->value)->where('entregue_em', '>=', $inicioMes->copy()->subMonthsNoOverflow(5))->get(['entregue_em', 'total_centavos'])
            ->groupBy(fn ($o) => $o->entregue_em->format('Y-m'))->map->sum('total_centavos');
        $meses = collect(range(5, 0))->mapWithKeys(fn ($i) => [$inicioMes->copy()->subMonthsNoOverflow($i)->format('Y-m') => 0])
            ->map(fn ($v, $k) => (int) ($seisMeses[$k] ?? 0));

        // Despesas pagas por mês (para o gráfico faturamento × despesas) e série diária dos últimos 30 dias.
        $despesasMes = \App\Models\ContaPagar::where('status', 'paga')->where('pago_em', '>=', $inicioMes->copy()->subMonthsNoOverflow(5))->get(['pago_em', 'valor_centavos'])
            ->groupBy(fn ($c) => $c->pago_em->format('Y-m'))->map->sum('valor_centavos');
        $despesas = $meses->map(fn ($v, $k) => (int) ($despesasMes[$k] ?? 0));
        $ultimos30 = OrdemServico::where('status', StatusOs::Entregue->value)->where('entregue_em', '>=', today()->subDays(29))->get(['entregue_em', 'total_centavos'])
            ->groupBy(fn ($o) => $o->entregue_em->toDateString());
        $serie = collect(range(29, 0))->map(fn ($i) => today()->subDays($i)->toDateString());
        $serieFat = $serie->map(fn ($d) => (int) ($ultimos30[$d] ?? collect())->sum('total_centavos'))->values()->all();
        $serieOs = $serie->map(fn ($d) => ($ultimos30[$d] ?? collect())->count())->values()->all();

        // Estoque do mês (como "Entradas × Saídas (CMV)" do sistema antigo): valor a custo, por dia.
        $movs = \App\Models\EstoqueMovimento::where('created_at', '>=', $inicioMes)->get(['created_at', 'quantidade', 'custo_unitario_centavos', 'origem']);
        $valorMov = fn ($m) => (int) round(abs((float) $m->quantidade) * (int) $m->custo_unitario_centavos);
        $entradasDia = $movs->filter(fn ($m) => (float) $m->quantidade > 0 && in_array($m->origem, ['compra', 'manual', 'pedido', 'devolucao_cliente'], true))
            ->groupBy(fn ($m) => (int) $m->created_at->format('j'))->map(fn ($g) => $g->sum($valorMov));
        $saidasDia = $movs->filter(fn ($m) => (float) $m->quantidade < 0 && $m->origem === 'os')
            ->groupBy(fn ($m) => (int) $m->created_at->format('j'))->map(fn ($g) => $g->sum($valorMov));
        $quebra = (int) $movs->filter(fn ($m) => (float) $m->quantidade < 0 && $m->origem === 'perda')->sum($valorMov);
        $agendasDia = \App\Models\Agendamento::where('inicio', '>=', $inicioMes)->where('inicio', '<', $inicioMes->copy()->addMonthNoOverflow())
            ->whereNotIn('status', ['cancelado'])->get(['inicio'])->groupBy(fn ($a) => (int) $a->inicio->format('j'))->map->count();
        $faturamentoDia = (clone $entregues)->get(['entregue_em', 'total_centavos'])->groupBy(fn ($o) => (int) $o->entregue_em->format('j'))->map->sum('total_centavos');

        return [
            'mes' => [
                'faturamentoDia' => $faturamentoDia,
                'entradasDia' => $entradasDia,
                'saidasDia' => $saidasDia,
                'entradas' => (int) $entradasDia->sum(),
                'cmv' => (int) $saidasDia->sum(),
                'quebra' => $quebra,
                'agendasDia' => $agendasDia,
                'despesas' => $despesas,
                'serieFat' => $serieFat,
                'serieOs' => $serieOs,
                'osAntes' => $osAntes,
                'faturamentoAntes' => $fatAntes,
                'ticketAntes' => $osAntes ? intdiv($fatAntes, $osAntes) : 0,
                'meses' => $meses,
                'os' => $qtdOs,
                'faturamento' => $faturamento,
                'ticket' => $qtdOs ? intdiv($faturamento, $qtdOs) : 0,
                'previsao' => $previsao,
                'servicos' => (int) ($porTipo['servico'] ?? 0),
                'pecas' => (int) ($porTipo['peca'] ?? 0),
                'responsaveis' => $responsaveis,
                'recebidoDia' => $recebidoDia,
                'pagoDia' => $pagoDia,
                'recebidoMes' => (int) $recebidoDia->sum(),
                'pagoMes' => (int) $pagoDia->sum(),
                'recebidoHoje' => (int) ($recebidoDia[(int) now()->format('j')] ?? 0),
                'pagoHoje' => (int) ($pagoDia[(int) now()->format('j')] ?? 0),
            ],
        ];
    }
}
