<?php

namespace App\Http\Controllers;

use App\Models\Comissao;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\EstoqueMovimento;
use App\Models\OrdemServico;
use App\Support\Area;
use App\Support\StatusOs;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * DRE (resultado por competência), DRF (regime de caixa) e fluxo de caixa projetado,
 * como em "Resultados" do sistema antigo. Só a área oficina.
 */
class DreController extends Controller
{
    /** Compra de peças vai para o estoque: no DRE entra como custo quando a peça é vendida. */
    public const CATEGORIA_PECAS = 'Peças e fornecedores';

    public function index(Request $request)
    {
        $this->authorize('financeiro.ver');
        $ano = (int) $request->query('ano', now()->year);
        $ano = $ano >= 2000 && $ano <= 2100 ? $ano : now()->year;
        $regime = $request->query('regime') === 'caixa' ? 'caixa' : 'competencia';
        $ini = CarbonImmutable::create($ano, 1, 1)->startOfDay();
        $fim = $ini->endOfYear();

        $dados = Area::com(Area::OFICINA, fn () => $regime === 'caixa' ? $this->caixa($ini, $fim) : $this->competencia($ini, $fim));

        return view('financeiro.dre', $dados + ['ano' => $ano, 'regime' => $regime, 'mesAtual' => $ano === now()->year ? now()->month : 12]);
    }

    private function competencia(CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $mes = fn ($data) => (int) $data->format('n');
        $ordens = OrdemServico::with('itens')->where('status', StatusOs::Entregue->value)->whereBetween('entregue_em', [$ini, $fim])->get(['id', 'entregue_em', 'total_centavos']);
        $servicos = $pecas = $cmv = $comissoes = $outras = $compras = array_fill(1, 12, 0);
        $mesDaOs = [];
        foreach ($ordens as $os) {
            $m = $mes($os->entregue_em);
            $mesDaOs[$os->id] = $m;
            $aprov = $os->itens->where('situacao', 'aprovado');
            $sub = (int) $aprov->sum('total_centavos');
            $fator = $sub > 0 ? $os->total_centavos / $sub : 0;
            $servicos[$m] += (int) round($aprov->where('tipo', 'servico')->sum('total_centavos') * $fator);
            $pecas[$m] += (int) round($aprov->where('tipo', '<>', 'servico')->sum('total_centavos') * $fator);
        }
        if ($mesDaOs) {
            foreach (array_chunk(array_keys($mesDaOs), 500) as $ids) {
                EstoqueMovimento::where('origem', 'os')->whereIn('origem_id', $ids)->get(['origem_id', 'quantidade', 'custo_unitario_centavos'])
                    ->each(function ($mv) use (&$cmv, $mesDaOs) {
                        // Saída (quantidade negativa) é custo; devolução da OS reaberta (positiva) desconta.
                        $cmv[$mesDaOs[$mv->origem_id]] += (int) round(-(float) $mv->quantidade * (int) $mv->custo_unitario_centavos);
                    });
                Comissao::whereIn('ordem_servico_id', $ids)->get(['ordem_servico_id', 'valor_centavos'])
                    ->each(function ($c) use (&$comissoes, $mesDaOs) { $comissoes[$mesDaOs[$c->ordem_servico_id]] += (int) $c->valor_centavos; });
            }
        }
        ContaReceber::whereNull('ordem_servico_id')->where('status', '<>', 'estornada')->whereBetween('vencimento', [$ini->toDateString(), $fim->toDateString()])
            ->get(['vencimento', 'valor_centavos'])->each(function ($c) use (&$outras, $mes) { $outras[$mes($c->vencimento)] += (int) $c->valor_centavos; });
        $despesas = [];
        ContaPagar::whereBetween('vencimento', [$ini->toDateString(), $fim->toDateString()])->whereIn('status', ['aberta', 'paga'])
            ->get(['vencimento', 'valor_centavos', 'categoria'])->each(function ($c) use (&$despesas, &$compras, $mes) {
                $cat = $c->categoria ?: 'Outros';
                if ($cat === self::CATEGORIA_PECAS) {
                    $compras[$mes($c->vencimento)] += (int) $c->valor_centavos;

                    return;
                }
                $despesas[$cat] ??= array_fill(1, 12, 0);
                $despesas[$cat][$mes($c->vencimento)] += (int) $c->valor_centavos;
            });
        ksort($despesas);

        $soma = fn (array ...$linhas) => array_map(fn (...$v) => array_sum($v), ...$linhas) ?: array_fill(1, 12, 0);
        $menos = fn (array $a, array $b) => array_combine(array_keys($a), array_map(fn ($x, $y) => $x - $y, $a, $b));
        $receita = array_combine(range(1, 12), $soma($servicos, $pecas, $outras));
        $lucroBruto = $menos($menos($receita, $cmv), $comissoes);
        $totalDespesas = $despesas ? array_combine(range(1, 12), $soma(...array_values($despesas))) : array_fill(1, 12, 0);
        $resultado = $menos($lucroBruto, $totalDespesas);

        $linhas = [
            ['Receita de serviços', $servicos, 'receita'],
            ['Receita de peças', $pecas, 'receita'],
            ['Outras receitas', $outras, 'receita'],
            ['Receita bruta', $receita, 'total'],
            ['(−) Custo das peças vendidas', $cmv, 'custo'],
            ['(−) Comissões', $comissoes, 'custo'],
            ['Lucro bruto', $lucroBruto, 'total'],
        ];
        foreach ($despesas as $cat => $v) {
            $linhas[] = ['(−) '.$cat, $v, 'despesa'];
        }
        $linhas[] = ['Total de despesas', $totalDespesas, 'subtotal'];
        $linhas[] = ['Resultado (lucro ou prejuízo)', $resultado, 'resultado'];

        // Ponto de equilíbrio: quanto precisa faturar para pagar as despesas, pela margem do ano.
        $rec = array_sum($receita);
        $margem = $rec > 0 ? ($rec - array_sum($cmv) - array_sum($comissoes)) / $rec : 0;
        $mesesComDado = max(1, count(array_filter($receita)) ?: 1);

        return [
            'linhas' => $linhas,
            'compras' => $compras,
            'margem' => $margem,
            'equilibrio' => $margem > 0 ? (int) round(array_sum($totalDespesas) / $mesesComDado / $margem) : null,
            'despesaMedia' => (int) round(array_sum($totalDespesas) / $mesesComDado),
            'semCusto' => $ordens->flatMap->itens->where('situacao', 'aprovado')->where('tipo', 'peca')->whereNull('produto_id')->count(),
        ];
    }

    private function caixa(CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $mes = fn ($data) => (int) $data->format('n');
        $daOs = $outras = array_fill(1, 12, 0);
        ContaReceber::where('status', 'recebida')->where('forma_recebida', '!=', 'abatimento')->whereBetween('recebido_em', [$ini, $fim])
            ->get(['recebido_em', 'valor_centavos', 'ordem_servico_id'])->each(function ($c) use (&$daOs, &$outras, $mes) {
                $c->ordem_servico_id ? $daOs[$mes($c->recebido_em)] += (int) $c->valor_centavos : $outras[$mes($c->recebido_em)] += (int) $c->valor_centavos;
            });
        $saidas = [];
        ContaPagar::where('status', 'paga')->whereBetween('pago_em', [$ini, $fim])->get(['pago_em', 'valor_centavos', 'categoria'])
            ->each(function ($c) use (&$saidas, $mes) {
                $cat = $c->categoria ?: 'Outros';
                $saidas[$cat] ??= array_fill(1, 12, 0);
                $saidas[$cat][$mes($c->pago_em)] += (int) $c->valor_centavos;
            });
        ksort($saidas);
        $entradas = array_combine(range(1, 12), array_map(fn ($a, $b) => $a + $b, $daOs, $outras));
        $totalSaidas = array_fill(1, 12, 0);
        foreach ($saidas as $v) {
            foreach ($v as $m => $x) {
                $totalSaidas[$m] += $x;
            }
        }
        $saldo = array_combine(range(1, 12), array_map(fn ($a, $b) => $a - $b, $entradas, $totalSaidas));
        $acum = [];
        $t = 0;
        foreach ($saldo as $m => $v) {
            $acum[$m] = $t += $v;
        }

        $linhas = [['Recebido das OS', $daOs, 'receita'], ['Outros recebimentos', $outras, 'receita'], ['Total de entradas', $entradas, 'total']];
        foreach ($saidas as $cat => $v) {
            $linhas[] = ['(−) '.$cat, $v, 'despesa'];
        }
        $linhas[] = ['Total de saídas', $totalSaidas, 'subtotal'];
        $linhas[] = ['Saldo do mês', $saldo, 'resultado'];
        $linhas[] = ['Saldo acumulado no ano', $acum, 'subtotal'];

        return ['linhas' => $linhas, 'compras' => null, 'margem' => null, 'equilibrio' => null, 'despesaMedia' => null, 'semCusto' => 0];
    }

    /** Fluxo de caixa: o que vai entrar e sair nos próximos dias, com saldo acumulado. */
    public function fluxo(Request $request)
    {
        $this->authorize('financeiro.ver');
        $dias = in_array((int) $request->query('dias'), [7, 15, 30, 60, 90], true) ? (int) $request->query('dias') : 30;
        $saldoInicial = \App\Support\Dinheiro::paraCentavos((string) $request->query('saldo', '0')) ?? 0;
        $hoje = CarbonImmutable::today();
        $ate = $hoje->addDays($dias - 1);

        [$receber, $pagar, $vencRec, $vencPag] = Area::com(Area::OFICINA, function () use ($hoje, $ate) {
            return [
                ContaReceber::with('cliente:id,nome')->where('status', 'aberta')->whereBetween('vencimento', [$hoje->toDateString(), $ate->toDateString()])->orderBy('vencimento')->get(),
                ContaPagar::with('fornecedor:id,nome')->where('status', 'aberta')->whereBetween('vencimento', [$hoje->toDateString(), $ate->toDateString()])->orderBy('vencimento')->get(),
                (int) ContaReceber::where('status', 'aberta')->where('vencimento', '<', $hoje->toDateString())->sum('valor_centavos'),
                (int) ContaPagar::where('status', 'aberta')->where('vencimento', '<', $hoje->toDateString())->sum('valor_centavos'),
            ];
        });
        $porDia = [];
        foreach ($receber as $c) {
            $porDia[$c->vencimento->toDateString()]['entra'][] = $c;
        }
        foreach ($pagar as $c) {
            $porDia[$c->vencimento->toDateString()]['sai'][] = $c;
        }
        ksort($porDia);
        $saldo = $saldoInicial;
        $linhas = [];
        $menor = null;
        foreach ($porDia as $d => $mov) {
            $e = collect($mov['entra'] ?? [])->sum('valor_centavos');
            $s = collect($mov['sai'] ?? [])->sum('valor_centavos');
            $saldo += $e - $s;
            $linhas[] = ['data' => CarbonImmutable::parse($d), 'entra' => $mov['entra'] ?? [], 'sai' => $mov['sai'] ?? [], 'e' => $e, 's' => $s, 'saldo' => $saldo];
            $menor = $menor === null || $saldo < $menor['saldo'] ? ['data' => CarbonImmutable::parse($d), 'saldo' => $saldo] : $menor;
        }

        return view('financeiro.fluxo', [
            'dias' => $dias, 'saldoInicial' => $saldoInicial, 'linhas' => $linhas, 'menor' => $menor,
            'totalEntra' => (int) $receber->sum('valor_centavos'), 'totalSai' => (int) $pagar->sum('valor_centavos'),
            'vencRec' => $vencRec, 'vencPag' => $vencPag, 'saldoFinal' => $saldo,
        ]);
    }
}
