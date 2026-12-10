<?php

namespace App\Support;

use App\Models\AgendaSolicitacao;
use App\Models\Caixa;
use App\Models\ContaReceber;
use App\Models\OrdemServico;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * "Pendências de hoje" do Início (os três temas): o que está parado e precisa de alguém.
 * Cada item: [ícone, cor (erro|alerta|marca), título, detalhe, link, ação]. Só entra o que a pessoa pode resolver.
 * $d traz o que o PainelController já calculou (whatsappEstado, pedidosRemarcar, caixa, atrasadas, ...).
 */
class PendenciasHoje
{
    public static function para(User $u, array $d): Collection
    {
        $din = fn (int $c) => Dinheiro::formatar($c);
        $plural = fn (int $n, string $um, string $varios) => $n === 1 ? $um : $n.' '.$varios;

        $caixa = $d['caixa'] ?? null;
        $prontas = $u->can('os.ver') ? OrdemServico::with('veiculo')->where('status', StatusOs::Pronta->value)->orderBy('concluido_em')->get() : collect();
        $prontasAntigas = $prontas->filter(fn ($o) => $o->concluido_em && $o->concluido_em->lt(today()));
        $receberHoje = $u->can('financeiro.ver') ? ContaReceber::where('status', 'aberta')->whereDate('vencimento', today()) : null;
        $nReceberHoje = $receberHoje ? (clone $receberHoje)->count() : 0;
        $pedidos = $u->can('agenda.ver') ? AgendaSolicitacao::where('status', 'pendente')->count() : 0;
        $atrasadas = $d['atrasadas'] ?? collect();
        $semZap = $u->can('clientes.editar') ? self::clientesSemWhatsapp() : collect();

        return collect([
            $u->can('agenda.ver') && ($d['whatsappEstado'] ?? null) && $d['whatsappEstado'] !== 'open'
                ? ['zap', 'erro', 'WhatsApp da oficina desconectado', 'As mensagens automáticas não estão saindo', route('whatsapp.index'), 'Ver'] : null,
            $u->can('caixa.operar') && $caixa && $caixa->aberto_em->lt(today())
                ? ['caixa', 'erro', 'Caixa aberto desde '.$caixa->aberto_em->format('d/m'), 'Feche o caixa do dia anterior e abra o de hoje', route('caixa.index'), 'Fechar'] : null,
            $u->can('caixa.operar') && ! $caixa
                ? ['caixa', 'alerta', 'O caixa está fechado', 'Abra para receber em dinheiro', route('caixa.index'), 'Abrir'] : null,
            $u->can('agenda.ver') && ($d['pedidosRemarcar'] ?? 0)
                ? ['zap', 'alerta', $plural($d['pedidosRemarcar'], '1 cliente quer remarcar', 'clientes querem remarcar'), 'Pedido recebido pelo WhatsApp', route('whatsapp.index'), 'Ver'] : null,
            $semZap->isNotEmpty()
                ? ['zap', 'alerta', $semZap->count() === 1 ? '1 cliente com número sem WhatsApp' : $semZap->count().' clientes com número sem WhatsApp',
                    'Os avisos não chegam: corrija o celular no cadastro · '.$semZap->take(3)->pluck('nome')->join(', '),
                    $semZap->count() === 1 ? route('clientes.edit', $semZap->first()) : route('whatsapp.index'), 'Corrigir'] : null,
            $pedidos
                ? ['agenda', 'alerta', $plural($pedidos, '1 pedido de agendamento sem resposta', 'pedidos de agendamento sem resposta'), 'Do site, da área do cliente ou do WhatsApp', route('agenda.index').'#pedidos', 'Responder'] : null,
            $prontas->isNotEmpty()
                ? ['chave', $prontasAntigas->isNotEmpty() ? 'erro' : 'marca', $plural($prontas->count(), '1 carro pronto esperando entrega', 'carros prontos esperando entrega'),
                    $prontas->take(4)->map(fn ($o) => ($p = $o->placaMostrar()) ? \App\Support\Placa::formatar($p) : 'Balcão')->join(', ').($prontasAntigas->isNotEmpty() ? ' · '.$plural($prontasAntigas->count(), '1 desde antes de hoje', 'desde antes de hoje') : ''),
                    route('os.index', ['status' => StatusOs::Pronta->value]), 'Ver'] : null,
            $u->can('os.ver') && $atrasadas->isNotEmpty()
                ? ['relogio', 'erro', $atrasadas->count().' '.($atrasadas->count() === 1 ? 'OS passou' : 'OS passaram').' da previsão', $atrasadas->map(fn ($o) => $o->veiculo->placaFormatada() ?: 'Balcão')->join(', '), route('os.index'), 'Ver'] : null,
            $u->can('financeiro.ver') && ($d['receberVencido'] ?? 0)
                ? ['dinheiro', 'erro', $din($d['receberVencido']).' a receber vencido', 'Clientes com pagamento atrasado: dá para cobrar pelo WhatsApp', route('receber.index', ['filtro' => 'vencidas']), 'Cobrar'] : null,
            $nReceberHoje
                ? ['dinheiro', 'alerta', $din((int) $receberHoje->sum('valor_centavos')).' a receber hoje', $plural($nReceberHoje, '1 conta vence hoje', 'contas vencem hoje'), route('receber.index', ['periodo' => 'hoje']), 'Ver'] : null,
            $u->can('financeiro.ver') && ($d['pagarHoje'] ?? 0)
                ? ['dinheiro', 'alerta', $din($d['pagarHoje']).' para pagar até hoje', 'Contas vencendo ou vencidas', route('pagar.index', ['filtro' => 'abertas']), 'Pagar'] : null,
            $u->can('estoque.ver') && ($d['estoqueBaixo'] ?? 0)
                ? ['caixa-estoque', 'alerta', $d['estoqueBaixo'].' '.($d['estoqueBaixo'] === 1 ? 'produto' : 'produtos').' no estoque mínimo', 'Hora de fazer pedido', route('produtos.index', ['filtro' => 'minimo']), 'Ver'] : null,
            $u->can('agenda.ver') && ($d['lembretesSemana'] ?? 0)
                ? ['chave', 'marca', $d['lembretesSemana'].' '.($d['lembretesSemana'] === 1 ? 'revisão' : 'revisões').' para avisar', 'Lembretes de revisão vencendo', route('lembretes.index'), 'Avisar'] : null,
            $u->can('agenda.ver') && ($d['posVenda'] ?? 0)
                ? ['zap', 'marca', $d['posVenda'].' '.($d['posVenda'] === 1 ? 'pós-venda' : 'pós-vendas').' para enviar', 'Perguntar como ficou o carro', route('pos-venda.index'), 'Enviar'] : null,
            $u->can('clientes.ver') && ($d['aniversariosHoje'] ?? collect())->isNotEmpty()
                ? ['bolo', 'marca', $d['aniversariosHoje']->count() === 1 ? 'Aniversário de '.$d['aniversariosHoje']->first()->nome : $d['aniversariosHoje']->count().' aniversariantes hoje', $d['aniversariosHoje']->pluck('nome')->join(', '), route('agenda.index'), 'Parabéns'] : null,
        ])->filter()->values();
    }

    /** Clientes cujo celular a Evolution recusou nos últimos 30 dias (e que ainda estão com o mesmo número). */
    private static function clientesSemWhatsapp(): Collection
    {
        $falhas = \App\Models\MensagemWhatsapp::where('status', 'falhou')->where('created_at', '>', now()->subDays(30))
            ->where(fn ($q) => $q->where('erro', \App\Services\WhatsApp\WhatsApp::SEM_WHATSAPP)->orWhere(fn ($w) => $w->where('erro', 'like', 'HTTP 400%')->where('tentativas', '>=', 3)))
            ->whereNotNull('referencia_id')->latest('id')->limit(50)->get(['tipo', 'referencia_id', 'destino']);
        $modelos = ['lembrete' => \App\Models\Lembrete::class, 'pos_venda' => OrdemServico::class, 'agenda_vespera' => \App\Models\Agendamento::class,
            'cobranca_vencimento' => ContaReceber::class, 'cobranca_atraso' => ContaReceber::class];

        return $falhas->map(function ($m) use ($modelos) {
            $cliente = isset($modelos[$m->tipo]) ? $modelos[$m->tipo]::with('cliente')->find($m->referencia_id)?->cliente : null;

            return $cliente && \App\Services\WhatsApp\WhatsApp::numero($cliente->whatsapp ?: $cliente->telefone) === $m->destino ? $cliente : null;
        })->filter()->unique('id')->values();
    }
}
