<?php

namespace App\Http\Controllers;

use App\Models\Produto;
use App\Support\Dinheiro;
use App\Support\MovimentacaoManual;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProdutoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('estoque.ver');
        $busca = $request->query('busca');
        $filtro = $request->query('filtro');

        $categoria = $request->query('categoria');
        $fabricante = (int) $request->query('fabricante') ?: null;
        $fornecedor = (int) $request->query('fornecedor') ?: null;
        $local = trim((string) $request->query('local'));
        $ncm = preg_replace('/\D/', '', (string) $request->query('ncm'));
        $situacao = $request->query('situacao');

        return view('produtos.index', [
            'categorias' => \App\Models\Categoria::where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'fabricantes' => \App\Models\Fabricante::where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'fornecedores' => \App\Models\Fornecedor::orderBy('nome')->get(['id', 'nome']),
            'categoria' => $categoria,
            'f' => compact('fabricante', 'fornecedor', 'local', 'ncm', 'situacao'),
            'produtos' => Produto::with(['fabricante', 'fornecedor'])->busca($busca)
                ->when($categoria, fn ($q) => $q->where('categoria_id', $categoria))
                ->when($fabricante, fn ($q) => $q->where('fabricante_id', $fabricante))
                ->when($fornecedor, fn ($q) => $q->where('fornecedor_id', $fornecedor))
                ->when($local !== '', fn ($q) => $q->where('localizacao', 'like', '%'.$local.'%'))
                ->when($ncm !== '', fn ($q) => $q->where('ncm', 'like', $ncm.'%'))
                ->when($situacao === 'inativos', fn ($q) => $q->where('ativo', false), fn ($q) => $q->when($situacao === 'ativos', fn ($q2) => $q2->where('ativo', true)))
                ->when($situacao === 'com_saldo', fn ($q) => $q->where('estoque', '>', 0))
                ->when($filtro === 'minimo', fn ($q) => $q->abaixoDoMinimo())
                ->when($filtro === 'negativo', fn ($q) => $q->where('estoque', '<', 0))
                // Mesma peça cadastrada mais de uma vez (ex.: uma para cada carro): lado a lado para conferir.
                ->when($filtro === 'repetidos', fn ($q) => $q->where('ativo', true)->whereIn('referencia_fabricante', Produto::where('ativo', true)->whereNotNull('referencia_fabricante')->whereRaw('length(referencia_fabricante) >= 4')->select('referencia_fabricante')->groupBy('referencia_fabricante')->havingRaw('count(*) > 1'))->reorder('referencia_fabricante')->orderBy('id'))
                ->orderBy('nome')->paginate(40)->withQueryString(),
            'busca' => $busca,
            'filtro' => $filtro,
            'qtdMinimo' => Produto::abaixoDoMinimo()->count(),
            'valorEstoque' => (int) Produto::where('estoque', '>', 0)->selectRaw('sum(estoque * custo_centavos) as v')->value('v'),
        ]);
    }

    public function create()
    {
        $this->authorize('estoque.editar');

        return view('produtos.form', ['produto' => new Produto(['unidade' => 'UN', 'ativo' => true])] + $this->listas());
    }

    public function store(Request $request)
    {
        $this->authorize('estoque.editar');
        $dados = $this->validar($request);
        if (! $request->boolean('confirmar_duplicado') && ($parecidos = \App\Support\Duplicados::produtos($dados))->isNotEmpty()) {
            return back()->withInput()->with('duplicados', $parecidos->map(fn ($p) => ['nome' => $p->nome, 'url' => route('produtos.show', $p), 'info' => null])->all());
        }
        // Estoque inicial não faz parte do cadastro simples: precisa ser validado
        // antes de criar o produto, com a mesma precisão (3 casas) do saldo.
        $request->merge([
            'estoque_inicial' => str_replace(',', '.', trim((string) $request->input('estoque_inicial'))),
        ]);
        $inicialValidado = $request->validate([
            'estoque_inicial' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'regex:/^\d+(?:\.\d{1,3})?$/'],
        ]);
        $inicial = (float) ($inicialValidado['estoque_inicial'] ?? 0);

        // Produto e primeira movimentação formam uma operação atômica.
        // Uma exceção ao registrar saldo/custo não deixa produto parcial.
        $p = DB::transaction(function () use ($dados, $inicial) {
            $produto = Produto::create($dados);
            if ($inicial > 0) {
                $produto->movimentar($inicial, 'entrada', 'manual', null, $dados['custo_centavos'], 'Estoque inicial');
            }

            return $produto;
        });

        return redirect()->route('produtos.show', $p)->with('ok', $p->nome.' cadastrado.');
    }

    public function show(Produto $produto)
    {
        $this->authorize('estoque.ver');

        $precos = \App\Models\Auditoria::with('usuario')->where('empresa_id', \App\Support\Tenant::id())->where('modelo', 'Produto')->where('modelo_id', $produto->id)
            ->latest('id')->limit(100)->get()
            ->filter(fn ($a) => array_intersect(array_keys($a->depois ?? []), ['preco_centavos', 'custo_centavos']))->take(15);

        $similares = $produto->grupo_equivalencia
            ? Produto::where('grupo_equivalencia', $produto->grupo_equivalencia)->whereKeyNot($produto->id)
                ->where('ativo', true)->where('unidade', $produto->unidade)->orderByDesc('estoque')->limit(30)->get()
            : collect();

        return view('produtos.show', ['produto' => $produto->load(['categoria', 'fabricante']), 'movimentos' => $produto->movimentos()->with('user')->limit(60)->get(), 'precos' => $precos, 'similares' => $similares,
            'repetidos' => $produto->ativo ? \App\Services\Estoque\JuntarProdutos::repetidosDe($produto) : collect()]);
    }

    /** Junta outro cadastro da mesma peça neste (este fica; o outro passa o saldo e fica inativo). */
    public function juntar(Request $request, Produto $produto)
    {
        $this->authorize('estoque.editar');
        $dados = $request->validate([
            'outro_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('produtos', 'id')->where('empresa_id', \App\Support\Tenant::id())->where('ativo', true)],
        ]);
        $outro = Produto::findOrFail($dados['outro_id']);
        try {
            \App\Services\Estoque\JuntarProdutos::juntar($produto, $outro);
        } catch (\DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return redirect()->route('produtos.show', $produto)->with('ok', 'Cadastro #'.$outro->id.' juntado neste. Saldo e carros da aplicação vieram para cá; o outro ficou inativo.');
    }

    public function edit(Produto $produto)
    {
        $this->authorize('estoque.editar');

        return view('produtos.form', ['produto' => $produto] + $this->listas());
    }

    public function update(Request $request, Produto $produto)
    {
        $this->authorize('estoque.editar');
        $produto->update($this->validar($request, $produto));

        return redirect()->route('produtos.show', $produto)->with('ok', 'Produto atualizado.');
    }

    public function destroy(Produto $produto)
    {
        $this->authorize('estoque.editar');
        $produto->delete();

        return redirect()->route('produtos.index')->with('ok', $produto->nome.' removido.');
    }

    /**
     * Mexer no saldo sempre com motivo: entrada sem nota, perda/uso interno, devoluções e contagem de inventário.
     * Grava usuário, data, saldo anterior, saldo novo e motivo.
     */
    public function movimentar(Request $request, Produto $produto)
    {
        $this->authorize('estoque.editar');
        $request->merge([
            'quantidade' => str_replace(',', '.', (string) $request->input('quantidade')),
            'custo' => $request->filled('custo') ? Dinheiro::paraCentavos($request->input('custo')) : null,
        ]);
        $dados = $request->validate([
            'tipo' => ['required', 'in:entrada,perda,devolucao_cliente,devolucao_fornecedor,contagem'],
            'quantidade' => ['required', 'numeric', 'min:0', 'max:9999999', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'custo' => ['nullable', 'integer', 'min:0'],
            'observacao' => ['required', 'string', 'min:3', 'max:255'],
        ], ['observacao.required' => 'Escreva o motivo. Ele fica no histórico do produto.'], ['quantidade' => 'quantidade', 'observacao' => 'motivo']);
        $q = (float) $dados['quantidade'];
        $motivo = $dados['observacao'];

        try {
            if ($dados['tipo'] === 'contagem') {
                // O alvo e o saldo atual devem ser lidos sob o mesmo bloqueio.
                $alterado = DB::transaction(function () use ($produto, $q, $motivo) {
                    $atual = Produto::whereKey($produto->getKey())->lockForUpdate()->firstOrFail();
                    $dif = round($q - (float) $atual->estoque, 3);
                    if ($dif == 0.0) {
                        return false;
                    }
                    $atual->movimentar($dif, 'ajuste', 'ajuste', null, null, 'Contagem: '.Produto::formatarQtd($q).' · '.$motivo);
                    $produto->setRawAttributes($atual->getAttributes(), true);

                    return true;
                });
                if (! $alterado) {
                    return back()->with('ok', 'A contagem bate com o sistema.');
                }
            } else {
                if ($q <= 0) {
                    return back()->withErrors(['quantidade' => 'Informe uma quantidade maior que zero.'])->withInput();
                }
                // A regra pura mantém tipo físico e origem separados; assim
                // devoluções nunca tentam persistir o tipo inválido 'devolucao'.
                [$quantidade, $tipo, $origem, $custo] = MovimentacaoManual::preparar(
                    $dados['tipo'], $q, $dados['custo'] ?? null, $produto->custo_centavos,
                );
                $produto->movimentar($quantidade, $tipo, $origem, null, $custo, $motivo);
            }
        } catch (\DomainException $e) {
            // Uma devolução, perda ou contagem sem saldo suficiente é erro
            // de operação, não falha interna (HTTP 500).
            return back()->withErrors(['quantidade' => $e->getMessage()])->withInput();
        }

        return back()->with('ok', 'Estoque atualizado: '.$produto->estoqueFormatado().'.');
    }

    private function listas(): array
    {
        return [
            'categorias' => \App\Models\Categoria::where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'fabricantes' => \App\Models\Fabricante::where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'fornecedores' => \App\Models\Fornecedor::orderBy('nome')->get(['id', 'nome']),
        ];
    }

    private function validar(Request $request, ?Produto $produto = null): array
    {
        // Fabricante e categoria podem ser digitados: o que não existir é cadastrado.
        foreach (['fabricante' => \App\Models\Fabricante::class, 'categoria' => \App\Models\Categoria::class] as $campo => $model) {
            $nome = trim(preg_replace('/\s+/', ' ', (string) $request->input("{$campo}_nome")));
            if ($request->has("{$campo}_nome")) {
                $nome = mb_substr($nome, 0, 80);
                $request->merge(["{$campo}_id" => $nome === '' ? null : ($model::whereRaw('LOWER(nome) = ?', [mb_strtolower($nome)])->value('id') ?? $model::create(['nome' => $nome, 'ativo' => true])->id)]);
            }
        }
        $request->merge([
            'custo_centavos' => Dinheiro::paraCentavos($request->input('custo')),
            'preco_centavos' => Dinheiro::paraCentavos($request->input('preco')),
            'estoque_minimo' => str_replace(',', '.', (string) ($request->input('estoque_minimo') ?: 0)),
            'ncm' => preg_replace('/\D/', '', (string) $request->input('ncm')) ?: null,
            'codigo_barras' => preg_replace('/\D/', '', (string) $request->input('codigo_barras')) ?: null,
            'unidade' => strtoupper((string) $request->input('unidade')) ?: 'UN',
        ]);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'aplicacao' => ['nullable', 'string', 'max:255'],
            'fornecedor_id' => ['nullable', Rule::exists('fornecedores', 'id')->where('empresa_id', Tenant::id())],
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique('produtos', 'codigo')->where('empresa_id', Tenant::id())->whereNull('deleted_at')->ignore($produto?->id)],
            'codigo_barras' => ['nullable', 'digits_between:8,14'],
            'referencia_fabricante' => ['nullable', 'string', 'max:40'],
            'grupo_equivalencia' => ['nullable', 'string', 'max:80'],
            'categoria_id' => ['nullable', Rule::exists('categorias', 'id')->where('empresa_id', Tenant::id())],
            'fabricante_id' => ['nullable', Rule::exists('fabricantes', 'id')->where('empresa_id', Tenant::id())],
            'unidade' => ['required', Rule::in(array_keys(Produto::UNIDADES))],
            'ncm' => ['nullable', 'digits:8'],
            'localizacao' => ['nullable', 'string', 'max:40'],
            'custo_centavos' => ['integer', 'min:0'],
            'preco_centavos' => ['integer', 'min:0'],
            'estoque_minimo' => ['numeric', 'min:0', 'max:9999999', 'regex:/^\d+(?:\.\d{1,3})?$/'],
        ], ['codigo.unique' => 'Já existe um produto com este código.'], ['codigo_barras' => 'código de barras', 'ncm' => 'NCM']);
        $dados['ativo'] = $request->boolean('ativo', true);

        return $dados;
    }
}
