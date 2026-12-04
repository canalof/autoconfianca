<?php

namespace App\Http\Controllers;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\OrdemServico;
use App\Models\OrdemServicoItem;
use App\Support\Area;
use App\Support\CsvSeguro;
use App\Support\Dinheiro;
use App\Support\StatusOs;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Relatórios para imprimir (ou salvar em PDF) e baixar no Excel, como no sistema antigo:
 * fechamento diário, listagem de OS, OS por pagamento e vendas por grupo/marca.
 */
class RelatoriosOficinaController extends Controller
{
    public const TIPOS = [
        'fechamento' => ['Fechamento diário', 'financeiro.ver'],
        'os' => ['Listagem de OS', 'os.ver'],
        'pagamentos' => ['OS por pagamento', 'financeiro.ver'],
        'grupos' => ['Vendas por grupo e marca', 'financeiro.ver'],
        'participacao' => ['Participação e comissões', 'financeiro.ver'],
    ];

    public function index()
    {
        abort_unless(collect(self::TIPOS)->contains(fn ($t) => auth()->user()->can($t[1])), 403);

        return view('relatorios.index');
    }

    public function show(Request $request, string $tipo)
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404);
        $this->authorize(self::TIPOS[$tipo][1]);
        $de = CarbonImmutable::parse($request->date('de') ?? today())->startOfDay();
        $ate = CarbonImmutable::parse($request->date('ate') ?? $de)->endOfDay();
        if ($ate->lt($de)) {
            [$de, $ate] = [$ate->startOfDay(), $de->endOfDay()];
        }
        // Dinheiro da OS é sempre da área oficina.
        $rel = Area::com(Area::OFICINA, fn () => $this->{$tipo}($request, $de, $ate));
        $rel['titulo'] = self::TIPOS[$tipo][0];
        $rel['periodo'] = $de->isSameDay($ate) ? $de->format('d/m/Y') : $de->format('d/m/Y').' a '.$ate->format('d/m/Y');

        if ($request->query('formato') === 'excel') {
            return $this->csv($tipo.'-'.$de->format('Y-m-d').'.csv', $rel);
        }

        return view('relatorios.imprimir', ['rel' => $rel, 'empresa' => auth()->user()->empresa, 'tipo' => $tipo]);
    }

    private function fechamento(Request $r, $de, $ate): array
    {
        $entregues = OrdemServico::with(['veiculo', 'cliente'])->where('status', StatusOs::Entregue->value)->whereBetween('entregue_em', [$de, $ate])->orderBy('numero')->get();
        $recebidas = ContaReceber::with('formaPagamento')->where('status', 'recebida')->whereBetween('recebido_em', [$de, $ate])->get();
        $aPrazo = ContaReceber::with(['formaPagamento', 'cliente'])->whereBetween('created_at', [$de, $ate])->where('status', 'aberta')->get();
        $pagas = ContaPagar::with('fornecedor')->where('status', 'paga')->whereBetween('pago_em', [$de, $ate])->orderBy('pago_em')->get();
        $porForma = $recebidas->groupBy(fn ($c) => $c->nomeForma())->map->sum('valor_centavos')->sortDesc();
        $dinheiroEntrou = (int) $recebidas->where('forma_recebida', '!=', 'abatimento')->sum('valor_centavos');

        return [
            'resumo' => [
                ['OS entregues', (string) $entregues->count()],
                ['Faturado (OS entregues)', Dinheiro::formatar((int) $entregues->sum('total_centavos'))],
                ['Recebido', Dinheiro::formatar($dinheiroEntrou)],
                ['Lançado a receber', Dinheiro::formatar((int) $aPrazo->sum('valor_centavos'))],
                ['Pago', Dinheiro::formatar((int) $pagas->sum('valor_centavos'))],
                ['Saldo do dia (recebido − pago)', Dinheiro::formatar($dinheiroEntrou - (int) $pagas->sum('valor_centavos'))],
            ],
            'secoes' => [
                ['Recebimentos por forma', ['Forma', 'Valor'], $porForma->map(fn ($v, $f) => [$f, Dinheiro::formatar($v)])->values()->all(), ['Total', Dinheiro::formatar((int) $porForma->sum())]],
                ['OS entregues', ['OS', 'Placa', 'Cliente', 'Total'], $entregues->map(fn ($o) => [$o->numeroFormatado(), $o->veiculo->placaFormatada() ?: 'Balcão', $o->cliente?->nome ?? '—', Dinheiro::formatar($o->total_centavos)])->all(), null],
                ['Lançado a receber', ['Vencimento', 'Cliente / descrição', 'Forma', 'Valor'], $aPrazo->map(fn ($c) => [$c->vencimento->format('d/m/Y'), trim(($c->cliente?->nome ?? '').' '.$c->descricao.($c->parcela ? ' '.$c->parcela : '')), $c->nomeForma(), Dinheiro::formatar($c->valor_centavos)])->all(), null],
                ['Pagamentos', ['Descrição', 'Fornecedor', 'Forma', 'Valor'], $pagas->map(fn ($c) => [$c->descricao, $c->fornecedor?->nome ?? '—', \App\Services\Financeiro\Financeiro::FORMAS[$c->forma_paga] ?? (string) $c->forma_paga, Dinheiro::formatar($c->valor_centavos)])->all(), null],
            ],
        ];
    }

    private function os(Request $r, $de, $ate): array
    {
        $campo = in_array($r->query('data'), ['created_at', 'entregue_em', 'previsao_entrega'], true) ? $r->query('data') : 'created_at';
        $ordens = OrdemServico::with(['veiculo', 'cliente', 'mecanico'])
            ->whereBetween($campo, [$de, $ate])
            ->when($r->boolean('abertas'), fn ($q) => $q->whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio())))
            ->when(trim((string) $r->query('cliente')) !== '', fn ($q) => $q->whereHas('cliente', fn ($c) => $c->where('nome', 'like', '%'.trim((string) $r->query('cliente')).'%')))
            ->orderBy('numero')->get();

        return [
            'resumo' => [['OS', (string) $ordens->count()], ['Total', Dinheiro::formatar((int) $ordens->sum('total_centavos'))]],
            'secoes' => [['', ['OS', 'Data', 'Placa', 'Veículo', 'Cliente', 'Responsável', 'Situação', 'Total'],
                $ordens->map(fn ($o) => [$o->numeroFormatado(), $o->created_at->format('d/m/Y'), $o->veiculo->placaFormatada() ?: 'Balcão', $o->veiculo->exists ? $o->veiculo->descricao() : 'Venda balcão', $o->cliente?->nome ?? '—', $o->mecanico?->name ?? '—', $o->status->rotulo(), Dinheiro::formatar($o->total_centavos)])->all(),
                ['', '', '', '', '', '', 'Total', Dinheiro::formatar((int) $ordens->sum('total_centavos'))]]],
        ];
    }

    private function pagamentos(Request $r, $de, $ate): array
    {
        $ordens = OrdemServico::with(['veiculo', 'cliente', 'contasReceber.formaPagamento'])->where('status', StatusOs::Entregue->value)->whereBetween('entregue_em', [$de, $ate])->orderBy('numero')->get();
        $todas = $ordens->flatMap->contasReceber;
        $porForma = $todas->groupBy(fn ($c) => $c->nomeForma())->map->sum('valor_centavos')->sortDesc();

        return [
            'resumo' => $porForma->map(fn ($v, $f) => [$f, Dinheiro::formatar($v)])->values()->all(),
            'secoes' => [['', ['OS', 'Entrega', 'Placa', 'Cliente', 'Pagamento', 'Total'],
                $ordens->map(fn ($o) => [$o->numeroFormatado(), $o->entregue_em->format('d/m/Y'), $o->veiculo->placaFormatada() ?: 'Balcão', $o->cliente?->nome ?? '—',
                    $o->contasReceber->groupBy(fn ($c) => $c->nomeForma())->map(fn ($g, $f) => $f.' '.Dinheiro::formatar((int) $g->sum('valor_centavos')).($g->count() > 1 ? ' ('.$g->count().'x)' : ''))->join(' + ') ?: 'Sem pagamento', Dinheiro::formatar($o->total_centavos)])->all(),
                ['', '', '', '', 'Total', Dinheiro::formatar((int) $ordens->sum('total_centavos'))]]],
        ];
    }

    private function grupos(Request $r, $de, $ate): array
    {
        $itens = OrdemServicoItem::with(['produto.categoria', 'produto.fabricante'])
            ->where('situacao', 'aprovado')
            ->whereHas('ordemServico', fn ($q) => $q->where('status', StatusOs::Entregue->value)->whereBetween('entregue_em', [$de, $ate]))
            ->get();
        $linhas = fn ($g) => $g->map(fn ($is, $nome) => [$nome, rtrim(rtrim(number_format((float) $is->sum('quantidade'), 3, ',', '.'), '0'), ','), Dinheiro::formatar((int) $is->sum('total_centavos'))])->sortBy(0)->values()->all();
        $pecas = $itens->where('tipo', 'peca');

        return [
            'resumo' => [['Peças', Dinheiro::formatar((int) $pecas->sum('total_centavos'))], ['Serviços', Dinheiro::formatar((int) $itens->where('tipo', 'servico')->sum('total_centavos'))]],
            'secoes' => [
                ['Peças por grupo', ['Grupo', 'Quantidade', 'Total'], $linhas($pecas->groupBy(fn ($i) => $i->produto?->categoria?->nome ?? 'Sem grupo')), null],
                ['Peças por marca', ['Marca', 'Quantidade', 'Total'], $linhas($pecas->groupBy(fn ($i) => $i->produto?->marcaNome() ?? 'Sem marca')), null],
                ['Serviços', ['Serviço', 'Quantidade', 'Total'], $linhas($itens->where('tipo', 'servico')->groupBy('descricao')), null],
            ],
        ];
    }

    /** Quanto cada pessoa fez nas OS fechadas (entregues) no período, como mecânico e como consultor, com a comissão pelos percentuais do usuário. */
    private function participacao(Request $r, $de, $ate): array
    {
        $ordens = OrdemServico::with(['itens'])->where('status', StatusOs::Entregue->value)->whereBetween('entregue_em', [$de, $ate])->get();
        $pessoas = \App\Models\User::where('empresa_id', \App\Support\Tenant::id())->get(['id', 'name', 'comissao_percentual', 'comissao_pecas_percentual', 'comissao_consultor_percentual'])->keyBy('id');
        $soma = [];
        $nova = fn () => ['os' => [], 'servico' => 0, 'peca' => 0, 'atendidas' => 0, 'qtdAtendidas' => 0];
        foreach ($ordens as $os) {
            $sub = (int) $os->itens->where('situacao', 'aprovado')->sum('total_centavos');
            $fator = $sub > 0 ? $os->total_centavos / $sub : 0; // desconto proporcional, como na comissão
            foreach ($os->itens->where('situacao', 'aprovado') as $item) {
                $quem = $item->mecanico_id ?: $os->mecanico_id ?: 0;
                $soma[$quem] ??= $nova();
                $soma[$quem]['os'][$os->id] = true;
                $soma[$quem][$item->tipo === 'servico' ? 'servico' : 'peca'] += (int) round($item->total_centavos * $fator);
            }
            if ($os->consultor_id) {
                $soma[$os->consultor_id] ??= $nova();
                $soma[$os->consultor_id]['atendidas'] += (int) $os->total_centavos;
                $soma[$os->consultor_id]['qtdAtendidas']++;
            }
        }
        $linhas = collect($soma)->map(function ($s, $id) use ($pessoas) {
            $p = $pessoas[$id] ?? null;
            $com = (int) round($s['servico'] * (float) ($p->comissao_percentual ?? 0) / 100)
                + (int) round($s['peca'] * (float) ($p->comissao_pecas_percentual ?? 0) / 100)
                + (int) round($s['atendidas'] * (float) ($p->comissao_consultor_percentual ?? 0) / 100);

            return ['nome' => $p->name ?? 'Sem responsável', 'os' => count($s['os']), 'servico' => $s['servico'], 'peca' => $s['peca'],
                'atendidas' => $s['atendidas'], 'qtdAtendidas' => $s['qtdAtendidas'], 'comissao' => $com,
                'pcts' => $p ? collect(['serv.' => $p->comissao_percentual, 'peças' => $p->comissao_pecas_percentual, 'cons.' => $p->comissao_consultor_percentual])->filter(fn ($v) => (float) $v > 0)->map(fn ($v, $k) => $k.' '.rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',').'%')->join(' · ') : ''];
        })->sortBy('nome')->values();

        return [
            'resumo' => [['OS fechadas', (string) $ordens->count()], ['Serviços', Dinheiro::formatar((int) $linhas->sum('servico'))], ['Comissões', Dinheiro::formatar((int) $linhas->sum('comissao'))]],
            'secoes' => [['', ['Pessoa', 'OS (mecânico)', 'Serviços', 'Peças', 'Atendeu (consultor)', '% de comissão', 'Comissão'],
                $linhas->map(fn ($l) => [$l['nome'], (string) $l['os'], Dinheiro::formatar($l['servico']), Dinheiro::formatar($l['peca']), $l['qtdAtendidas'] ? $l['qtdAtendidas'].' OS · '.Dinheiro::formatar($l['atendidas']) : '—', $l['pcts'] ?: '—', Dinheiro::formatar($l['comissao'])])->all(),
                ['Total', '', Dinheiro::formatar((int) $linhas->sum('servico')), Dinheiro::formatar((int) $linhas->sum('peca')), '', '', Dinheiro::formatar((int) $linhas->sum('comissao'))]]],
        ];
    }

    private function csv(string $nome, array $rel)
    {
        return response()->streamDownload(function () use ($rel) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            $linha = fn (array $l) => fputcsv($f, array_map(CsvSeguro::celula(...), $l), ';', '"', '');
            $linha([$rel['titulo'], $rel['periodo']]);
            foreach ($rel['resumo'] as $r) {
                $linha($r);
            }
            foreach ($rel['secoes'] as [$titulo, $cab, $linhas, $total]) {
                $linha([]);
                if ($titulo !== '') {
                    $linha([$titulo]);
                }
                $linha($cab);
                foreach ($linhas as $l) {
                    $linha($l);
                }
                if ($total) {
                    $linha($total);
                }
            }
            fclose($f);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
