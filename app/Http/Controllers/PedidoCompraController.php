<?php

namespace App\Http\Controllers;

use App\Models\ContaPagar;
use App\Models\Fornecedor;
use App\Models\OrdemServicoItem;
use App\Models\PedidoCompra;
use App\Models\PedidoCompraItem;
use App\Models\Produto;
use App\Support\Dinheiro;
use App\Support\StatusOs;
use App\Support\Tenant;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Análise de estoque (curva ABC, parados, sugestão de compra) e pedidos de compra ao fornecedor. */
class PedidoCompraController extends Controller
{
    public function analise(Request $request)
    {
        $this->authorize('estoque.ver');
        $dias = in_array((int) $request->query('dias'), [30, 60, 90, 180, 365], true) ? (int) $request->query('dias') : 90;
        $cobertura = in_array((int) $request->query('cobertura'), [15, 30, 45, 60], true) ? (int) $request->query('cobertura') : 30;
        $ver = in_array($request->query('ver'), ['comprar', 'parados', 'A', 'B', 'C', 'todos'], true) ? $request->query('ver') : 'comprar';

        $vendas = OrdemServicoItem::query()
            ->join('ordens_servico', 'ordens_servico.id', '=', 'ordem_servico_itens.ordem_servico_id')
            ->where('ordens_servico.empresa_id', Tenant::id())
            ->where('ordens_servico.status', StatusOs::Entregue->value)->whereNull('ordens_servico.deleted_at')
            ->where('ordens_servico.entregue_em', '>=', now()->subDays($dias))
            ->where('ordem_servico_itens.situacao', 'aprovado')->whereNotNull('ordem_servico_itens.produto_id')
            ->groupBy('ordem_servico_itens.produto_id')
            ->selectRaw('ordem_servico_itens.produto_id as produto_id, SUM(ordem_servico_itens.quantidade) as qtd, SUM(ordem_servico_itens.total_centavos) as total, MAX(ordens_servico.entregue_em) as ultima')
            ->get()->keyBy('produto_id');
        $ultimaVendaGeral = OrdemServicoItem::query()
            ->join('ordens_servico', 'ordens_servico.id', '=', 'ordem_servico_itens.ordem_servico_id')
            ->where('ordens_servico.empresa_id', Tenant::id())->where('ordens_servico.status', StatusOs::Entregue->value)
            ->whereNotNull('ordem_servico_itens.produto_id')->groupBy('ordem_servico_itens.produto_id')
            ->selectRaw('ordem_servico_itens.produto_id as produto_id, MAX(ordens_servico.entregue_em) as ultima')->pluck('ultima', 'produto_id');

        $produtos = Produto::where('ativo', true)->with('fornecedor:id,nome')
            ->get(['id', 'codigo', 'nome', 'aplicacao', 'estoque', 'estoque_minimo', 'custo_centavos', 'ultimo_custo_centavos', 'preco_centavos', 'fornecedor_id', 'unidade']);

        // Curva ABC pelo valor vendido: A = 80% do faturamento, B = até 95%, C = o resto.
        $totalVendido = max(1, (int) $vendas->sum('total'));
        $acum = 0;
        $classe = [];
        foreach ($vendas->sortByDesc('total') as $v) {
            $acum += (int) $v->total;
            $classe[$v->produto_id] = $acum / $totalVendido <= 0.8 || ! $classe ? 'A' : ($acum / $totalVendido <= 0.95 ? 'B' : 'C');
        }

        $linhas = $produtos->map(function ($p) use ($vendas, $classe, $dias, $cobertura, $ultimaVendaGeral) {
            $v = $vendas->get($p->id);
            $qtd = (float) ($v->qtd ?? 0);
            $media = $qtd / $dias;
            $alvo = max((float) $p->estoque_minimo, $media * $cobertura);
            $sugerido = max(0, (int) ceil($alvo - (float) $p->estoque));
            $ultima = $ultimaVendaGeral[$p->id] ?? null;

            return (object) [
                'p' => $p, 'qtd' => $qtd, 'total' => (int) ($v->total ?? 0), 'classe' => $classe[$p->id] ?? null,
                'mediaMes' => $media * 30, 'sugerido' => $sugerido,
                'ultima' => $ultima ? \Carbon\Carbon::parse($ultima) : null,
                'parado' => (float) $p->estoque > 0 && $qtd == 0.0,
                'valorEstoque' => (int) round(max(0, (float) $p->estoque) * $p->custo_centavos),
            ];
        });

        $resumo = [
            'A' => $linhas->where('classe', 'A')->count(), 'B' => $linhas->where('classe', 'B')->count(), 'C' => $linhas->where('classe', 'C')->count(),
            'comprar' => $linhas->where('sugerido', '>', 0)->count(),
            'parados' => $linhas->where('parado', true)->count(),
            'valorParado' => (int) $linhas->where('parado', true)->sum('valorEstoque'),
        ];
        $lista = match ($ver) {
            'comprar' => $linhas->where('sugerido', '>', 0)->sortBy([fn ($a, $b) => strcmp($a->classe ?? 'Z', $b->classe ?? 'Z'), fn ($a, $b) => $b->total <=> $a->total]),
            'parados' => $linhas->where('parado', true)->sortByDesc('valorEstoque'),
            'A', 'B', 'C' => $linhas->where('classe', $ver)->sortByDesc('total'),
            default => $linhas->sortByDesc('total'),
        };

        return view('estoque.analise', [
            'dias' => $dias, 'cobertura' => $cobertura, 'ver' => $ver, 'resumo' => $resumo,
            'lista' => $lista->values()->take(500), 'qtdLista' => $lista->count(),
            'pedidos' => PedidoCompra::with('fornecedor:id,nome')->whereIn('status', ['rascunho', 'enviado'])->latest('id')->limit(10)->get(),
        ]);
    }

    public function index()
    {
        $this->authorize('estoque.ver');

        return view('estoque.pedidos', ['pedidos' => PedidoCompra::with('fornecedor:id,nome')->withCount('itens')->latest('id')->paginate(30)]);
    }

    /** Cria pedidos a partir dos produtos marcados: um pedido por fornecedor (sem fornecedor fica num pedido só). */
    public function store(Request $request)
    {
        $this->authorize('compras.lancar');
        $dados = $request->validate([
            'itens' => ['required', 'array', 'min:1'],
            'itens.*.produto_id' => ['required', 'integer', Rule::exists('produtos', 'id')->where('empresa_id', Tenant::id())],
            'itens.*.quantidade' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'itens.*.marcado' => ['nullable'],
        ], ['itens.required' => 'Marque pelo menos um produto.']);
        $marcados = collect($dados['itens'])->filter(fn ($i) => ! empty($i['marcado']) && (float) ($i['quantidade'] ?? 0) > 0);
        if ($marcados->isEmpty()) {
            return back()->with('erro', 'Marque pelo menos um produto com quantidade.');
        }
        $produtos = Produto::whereIn('id', $marcados->pluck('produto_id'))->get()->keyBy('id');
        $criados = DB::transaction(function () use ($marcados, $produtos) {
            $criados = [];
            foreach ($marcados->groupBy(fn ($i) => $produtos[$i['produto_id']]->fornecedor_id ?: 0) as $fornecedorId => $itens) {
                $pedido = PedidoCompra::create(['numero' => PedidoCompra::proximoNumero(), 'fornecedor_id' => $fornecedorId ?: null, 'user_id' => auth()->id(), 'status' => 'rascunho']);
                foreach ($itens as $i) {
                    $p = $produtos[$i['produto_id']];
                    $pedido->itens()->updateOrCreate(['produto_id' => $p->id], ['quantidade' => round((float) $i['quantidade'], 3), 'custo_centavos' => (int) ($p->ultimo_custo_centavos ?: $p->custo_centavos)]);
                }
                $pedido->recalcular();
                $criados[] = $pedido;
            }

            return $criados;
        });

        return count($criados) === 1
            ? redirect()->route('pedidos-compra.show', $criados[0])->with('ok', 'Pedido '.$criados[0]->numeroFormatado().' criado. Confira e envie ao fornecedor.')
            : redirect()->route('pedidos-compra.index')->with('ok', count($criados).' pedidos criados, um para cada fornecedor.');
    }

    public function show(PedidoCompra $pedido)
    {
        $this->authorize('estoque.ver');
        $pedido->load(['itens.produto', 'fornecedor', 'user']);

        return view('estoque.pedido', [
            'pedido' => $pedido,
            'fornecedores' => Fornecedor::orderBy('nome')->get(['id', 'nome']),
            'mensagem' => $this->mensagem($pedido),
        ]);
    }

    public function imprimir(PedidoCompra $pedido)
    {
        $this->authorize('estoque.ver');
        $pedido->load(['itens.produto', 'fornecedor']);

        return view('estoque.pedido-imprimir', ['pedido' => $pedido, 'empresa' => auth()->user()->empresa]);
    }

    public function update(Request $request, PedidoCompra $pedido)
    {
        $this->authorize('compras.lancar');
        abort_unless($pedido->editavel(), 403, 'Pedido encerrado não pode ser alterado.');
        $dados = $request->validate([
            'fornecedor_id' => ['nullable', Rule::exists('fornecedores', 'id')->where('empresa_id', Tenant::id())],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'itens' => ['nullable', 'array'],
            'itens.*.quantidade' => ['required', 'numeric', 'min:0', 'max:999999'],
            'itens.*.custo' => ['nullable', 'string', 'max:20'],
            'novo_produto' => ['nullable', 'string', 'max:120'],
            'nova_quantidade' => ['nullable', 'numeric', 'min:0.001', 'max:999999'],
        ]);
        $novo = null;
        if (trim((string) ($dados['novo_produto'] ?? '')) !== '') {
            $t = trim($dados['novo_produto']);
            $novo = Produto::where('ativo', true)->where(fn ($q) => $q->where('codigo', $t)->orWhere('codigo_barras', $t)->orWhere('referencia_fabricante', $t))->first()
                ?? Produto::where('ativo', true)->where('nome', 'like', '%'.$t.'%')->orderBy('nome')->first();
            if (! $novo) {
                return back()->withInput()->with('erro', 'Nenhum produto encontrado para "'.$t.'".');
            }
        }
        DB::transaction(function () use ($pedido, $dados, $novo) {
            $pedido->update(['fornecedor_id' => $dados['fornecedor_id'] ?? null, 'observacoes' => $dados['observacoes'] ?? null]);
            foreach ($dados['itens'] ?? [] as $id => $i) {
                $item = $pedido->itens()->whereKey((int) $id)->first();
                if (! $item) {
                    continue;
                }
                if ((float) $i['quantidade'] <= 0) {
                    $item->delete();

                    continue;
                }
                $item->update(['quantidade' => round((float) $i['quantidade'], 3), 'custo_centavos' => isset($i['custo']) && $i['custo'] !== '' ? Dinheiro::paraCentavos($i['custo']) : $item->custo_centavos]);
            }
            if ($novo) {
                $p = $novo;
                $pedido->itens()->updateOrCreate(['produto_id' => $p->id], ['quantidade' => round((float) ($dados['nova_quantidade'] ?? 1), 3), 'custo_centavos' => (int) ($p->ultimo_custo_centavos ?: $p->custo_centavos)]);
            }
            $pedido->recalcular();
        });

        return back()->with('ok', 'Pedido salvo.');
    }

    public function acao(Request $request, PedidoCompra $pedido, string $acao)
    {
        $this->authorize('compras.lancar');
        try {
            switch ($acao) {
                case 'enviado':
                    abort_unless($pedido->status === 'rascunho', 403);
                    $pedido->update(['status' => 'enviado', 'enviado_em' => now()]);

                    return back()->with('ok', 'Pedido marcado como enviado ao fornecedor.');
                case 'cancelar':
                    abort_unless($pedido->editavel(), 403);
                    $pedido->update(['status' => 'cancelado']);

                    return back()->with('ok', 'Pedido cancelado.');
                case 'receber':
                    return $this->receber($request, $pedido);
            }
        } catch (DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }
        abort(404);
    }

    /**
     * Recebeu a mercadoria. Se a entrada vai ser feita pela nota (XML), só marca como recebido,
     * para não somar o estoque duas vezes. Senão, dá entrada agora com o custo do pedido.
     */
    private function receber(Request $request, PedidoCompra $pedido)
    {
        abort_unless($pedido->editavel(), 403);
        $dados = $request->validate([
            'entrada' => ['required', Rule::in(['nota', 'pedido'])],
            'lancar_conta' => ['nullable', 'boolean'],
            'vencimento' => ['nullable', 'required_if:lancar_conta,1', 'date'],
        ], [], ['vencimento' => 'vencimento da conta']);
        DB::transaction(function () use ($pedido, $dados) {
            $atual = PedidoCompra::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (! $atual->editavel()) {
                throw new DomainException('Este pedido já foi recebido ou cancelado.');
            }
            if ($dados['entrada'] === 'pedido') {
                foreach ($atual->itens()->with('produto')->get() as $item) {
                    $item->produto->movimentar((float) $item->quantidade, 'entrada', 'pedido', $atual->id, $item->custo_centavos, 'Pedido de compra '.$atual->numeroFormatado());
                }
            }
            if (! empty($dados['lancar_conta']) && $atual->total_centavos > 0) {
                ContaPagar::create([
                    'fornecedor_id' => $atual->fornecedor_id, 'categoria' => DreController::CATEGORIA_PECAS,
                    'descricao' => 'Pedido de compra '.$atual->numeroFormatado(), 'valor_centavos' => $atual->total_centavos,
                    'vencimento' => $dados['vencimento'], 'status' => 'aberta',
                ]);
            }
            $atual->update(['status' => 'recebido', 'recebido_em' => now()]);
        });

        return back()->with('ok', $dados['entrada'] === 'pedido' ? 'Pedido recebido e peças lançadas no estoque.' : 'Pedido marcado como recebido. Dê entrada pela nota (XML) em Notas de compra.');
    }

    private function mensagem(PedidoCompra $p): string
    {
        $linhas = $p->itens->map(fn ($i) => '• '.rtrim(rtrim(number_format((float) $i->quantidade, 3, ',', ''), '0'), ',').' '.($i->produto->unidade ?: 'UN').' '.$i->produto->nome
            .($i->produto->referencia_fabricante ? ' (ref. '.$i->produto->referencia_fabricante.')' : ''))->join("\n");

        return 'Olá! Pedido de compra '.$p->numeroFormatado().' da '.auth()->user()->empresa->nome_fantasia.":\n".$linhas.($p->observacoes ? "\n\nObs.: ".$p->observacoes : '')."\n\nPode confirmar preço e prazo de entrega?";
    }
}
