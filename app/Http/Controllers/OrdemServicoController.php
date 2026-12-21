<?php

namespace App\Http\Controllers;

use App\Models\OrdemServico;
use App\Models\ModeloOs;
use App\Models\Servico;
use App\Models\User;
use App\Models\Veiculo;
use App\Support\Checklist;
use App\Support\Dinheiro;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrdemServicoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('os.ver');
        $visao = $request->query('visao') === 'todas' ? 'todas' : 'patio';
        $usuarioId = $request->user()->id;
        $ordens = OrdemServico::with(['veiculo', 'cliente'])->withCount([
            'mensagens as mensagens_novas' => fn ($q) => $q
                ->where(fn ($autores) => $autores->where('user_id', '<>', $usuarioId)->orWhereNull('user_id'))
                ->whereRaw('os_mensagens.id > COALESCE((SELECT ultima_mensagem_id FROM os_conversa_leituras WHERE ordem_servico_id = os_mensagens.ordem_servico_id AND user_id = ?), 0)', [$usuarioId]),
        ]);

        if ($visao === 'patio') {
            $abertas = $ordens->with('mecanico')
                ->whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio()))
                ->orderBy('numero')->get()
                ->groupBy(fn ($os) => $os->status->value);

            return view('os.index', ['visao' => $visao, 'colunas' => $abertas]);
        }

        $status = StatusOs::tryFrom((string) $request->query('status'));
        $busca = $request->query('busca');
        // Filtros como na busca de OS do sistema antigo.
        $f = [
            'documento' => preg_replace('/[^0-9A-Za-z]/', '', (string) $request->query('documento')),
            'veiculo' => trim((string) $request->query('veiculo')),
            'chassi' => strtoupper(trim((string) $request->query('chassi'))),
            'de' => $request->date('de'),
            'ate' => $request->date('ate'),
            'origem' => in_array($request->query('origem'), OrdemServico::ORIGENS, true) ? $request->query('origem') : null,
            'responsavel' => (int) $request->query('responsavel') ?: null,
            'situacao' => in_array($request->query('situacao'), ['orcamentos', 'abertas', 'fechadas', 'finalizadas', 'canceladas'], true) ? $request->query('situacao') : null,
        ];
        $situacoes = [
            'orcamentos' => array_map(fn ($s) => $s->value, StatusOs::orcamentos()),
            'abertas' => array_map(fn ($s) => $s->value, StatusOs::emAberto()),
            'fechadas' => [StatusOs::Pronta->value],
            'finalizadas' => [StatusOs::Entregue->value],
            'canceladas' => [StatusOs::Cancelada->value],
        ];

        return view('os.index', [
            'visao' => $visao,
            'busca' => $busca,
            'status' => $status,
            'f' => $f,
            'mecanicos' => $this->mecanicos(),
            'ordens' => $ordens->with('mecanico')
                ->busca($busca)
                ->when($status, fn ($q) => $q->where('status', $status->value))
                ->when($f['situacao'], fn ($q) => $q->whereIn('status', $situacoes[$f['situacao']]))
                ->when($f['documento'], fn ($q) => $q->whereHas('cliente', fn ($c) => $c->where('cpf_cnpj', 'like', '%'.$f['documento'].'%')))
                ->when($f['veiculo'], fn ($q) => $q->whereHas('veiculo', fn ($v) => $v->where('modelo', 'like', '%'.$f['veiculo'].'%')->orWhere('marca', 'like', '%'.$f['veiculo'].'%')))
                ->when($f['chassi'], fn ($q) => $q->whereHas('veiculo', fn ($v) => $v->where('chassi', 'like', '%'.$f['chassi'].'%')))
                ->when($f['de'], fn ($q) => $q->where('created_at', '>=', $f['de']->startOfDay()))
                ->when($f['ate'], fn ($q) => $q->where('created_at', '<=', $f['ate']->endOfDay()))
                ->when($f['origem'], fn ($q) => $q->where('origem', $f['origem']))
                ->when($f['responsavel'], fn ($q) => $q->where('mecanico_id', $f['responsavel']))
                ->orderByDesc('numero')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('os.editar');
        $veiculo = Veiculo::with('cliente')->findOrFail($request->query('veiculo_id'));
        $aberta = $veiculo->ordens()->whereIn('status', array_map(fn ($s) => $s->value, StatusOs::doPatio()))->first();

        return view('os.form', [
            'os' => new OrdemServico([
                'veiculo_id' => $veiculo->id,
                'cliente_id' => $veiculo->cliente_id,
                // Km fica em branco: cada OS guarda o km daquele dia (o último registrado aparece como ajuda).
                'consultor_id' => auth()->id(),
                'garantia_dias' => OrdemServico::GARANTIA_PADRAO,
            ]),
            'veiculo' => $veiculo,
            'aberta' => $aberta,
            'mecanicos' => $this->mecanicos(),
            'clientes' => $this->clientes(),
            'equipe' => $this->equipe(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('os.editar');
        $dados = $this->validar($request, true) + ['orcamento' => $request->boolean('orcamento')];
        $entrada = $dados['entrada_em'] ?? null;
        unset($dados['entrada_em']);
        try {
            $os = OrdemServico::abrir($dados);
            if ($entrada && ! \Illuminate\Support\Carbon::parse($entrada)->isSameMinute(now())) {
                $os->corrigirEntrada(\Illuminate\Support\Carbon::parse($entrada), $os->km_entrada, 'lançada depois que o carro entrou');
            }
        } catch (DomainException $e) {
            return back()->withErrors(['cliente_id' => $e->getMessage()])->withInput();
        }

        return redirect()->route('os.show', $os)->with('ok', ($dados['orcamento'] ? 'Orçamento '.$os->numeroFormatado().' aberto' : 'OS '.$os->numeroFormatado().' aberta').'. Agora adicione os serviços e peças.');
    }

    /** Venda balcão: abre uma OS sem carro e já vai para lançar as peças. */
    public function balcao(Request $request)
    {
        $this->authorize('os.editar');
        $dados = $request->validate([
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('empresa_id', Tenant::id())->whereNull('deleted_at')],
        ]);
        $os = OrdemServico::abrir(['balcao' => true, 'cliente_id' => $dados['cliente_id'] ?? null, 'consultor_id' => auth()->id()]);

        return redirect()->route('os.show', $os)->withFragment('adicionar-item')->with('ok', 'Venda balcão '.$os->numeroFormatado().' aberta. Lance as peças.');
    }

    /**
     * Serviço rápido: sem cadastrar cliente nem carro. Escreve placa e nome (opcionais),
     * o serviço e o valor; já abre pronto para receber. Placa já cadastrada liga ao dono.
     */
    public function rapido(Request $request)
    {
        $this->authorize('os.editar');
        $request->merge([
            'placa' => \App\Support\Placa::normalizar($request->input('placa')) ?: null,
            'valor' => trim((string) $request->input('valor')) === '' ? null : \App\Support\Dinheiro::paraCentavos($request->input('valor')),
        ]);
        $dados = $request->validate([
            'placa' => ['nullable', function ($a, $v, $falhar) {
                if ($v && ! \App\Support\Placa::valida($v)) {
                    $falhar('Placa inválida.');
                }
            }],
            'nome' => ['nullable', 'string', 'max:120'],
            'servico' => ['required', 'string', 'max:200'],
            'valor' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ], ['servico.required' => 'Escreva o serviço.'], ['servico' => 'serviço']);

        $veiculo = $dados['placa'] ? Veiculo::whereIn('placa', \App\Support\Placa::equivalentes($dados['placa']))->first() : null;
        $os = DB::transaction(function () use ($dados, $veiculo) {
            $os = OrdemServico::abrir([
                'balcao' => true, 'rapido' => true, 'consultor_id' => auth()->id(),
                'cliente_id' => $veiculo?->cliente_id,
                'placa_avulsa' => $dados['placa'],
                'nome_avulso' => trim((string) ($dados['nome'] ?? '')) ?: ($veiculo?->cliente?->nome),
            ]);
            $os->itens()->create([
                'tipo' => 'servico', 'descricao' => trim($dados['servico']), 'quantidade' => 1,
                'valor_unitario_centavos' => $dados['valor'] ?? 0, 'situacao' => 'aprovado',
            ]);
            $os->recalcular();
            $os->registrar('Item incluído: '.trim($dados['servico']));

            return $os;
        });

        return redirect()->route('os.show', $os)->with('ok', 'Serviço rápido '.$os->numeroFormatado().' aberto.'.(($dados['valor'] ?? null) === null ? ' Coloque o valor do serviço.' : ' Quando terminar, é só receber e entregar.'));
    }

    public function show(OrdemServico $os)
    {
        $this->authorize('os.ver');
        $os->load(['veiculo', 'cliente', 'consultor', 'mecanico', 'itens.mecanico', 'itens.produto', 'fotos', 'inspecoes', 'garantias', 'laudo', 'comprasPendentes', 'terceirizados', 'trocaOleo', 'eventos.user', 'contasReceber', 'notas', 'aceites.user']);
        $mensagens = $os->mensagens()->with('autor:id,name')->latest('id')->limit(100)->get();
        if ($ultima = $mensagens->first()) {
            $leitura = ['ordem_servico_id' => $os->id, 'user_id' => auth()->id()];
            DB::table('os_conversa_leituras')->insertOrIgnore($leitura + ['ultima_mensagem_id' => $ultima->id]);
            DB::table('os_conversa_leituras')->where($leitura)->where('ultima_mensagem_id', '<', $ultima->id)
                ->update(['ultima_mensagem_id' => $ultima->id]);
        }

        return view('os.show', [
            'os' => $os,
            'consultasCnh' => auth()->user()->can('mobilidade.ver')
                ? \App\Models\CnhConsulta::where('ordem_servico_id', $os->id)->latest('id')->limit(10)->get()
                : collect(),
            'comprasPorProduto' => auth()->user()->can('compras.lancar')
                ? \App\Models\CompraItem::with('compra')->whereIn('produto_id', $os->itens->where('situacao', 'aprovado')->pluck('produto_id')->filter())
                    ->whereHas('compra', fn ($q) => $q->where('status', 'lancada'))->latest('id')->limit(150)->get()->groupBy('produto_id')
                : collect(),
            'oleoAnterior' => $os->veiculo->ordens()->whereKeyNot($os->id)->where('status', StatusOs::Entregue)
                ->whereHas('trocaOleo')->with('trocaOleo')->first()?->trocaOleo,
            'mensagens' => $mensagens->reverse(),
            'produtos' => \App\Models\Produto::where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'aplicacao', 'codigo', 'referencia_fabricante', 'codigo_barras', 'grupo_equivalencia', 'preco_centavos', 'estoque', 'unidade']),
            // Códigos dos fornecedores também acham a peça na busca da OS.
            'codigosFornecedor' => \App\Models\ProdutoFornecedorCodigo::query()->get(['produto_id', 'codigo'])->groupBy('produto_id')->map(fn ($c) => $c->pluck('codigo')->join(' ')),
            // Reservado em OS de todos os produtos numa consulta só (antes era uma por produto).
            'reservados' => \App\Models\OrdemServicoItem::where('situacao', 'aprovado')->where('tipo', 'peca')->where('estoque_baixado', false)->whereNotNull('produto_id')
                ->whereHas('ordemServico', fn ($q) => $q->whereIn('status', ['aprovada', 'em_servico', 'pronta']))
                ->groupBy('produto_id')->selectRaw('produto_id, SUM(quantidade) as total')->pluck('total', 'produto_id'),
            'caixaAberto' => \App\Models\Caixa::aberto() !== null,
            'servicos' => Servico::with('categoria')->where('ativo', true)->orderBy('nome')->get(),
            'modelosOs' => $os->status->aceitaItens() && auth()->user()->can('os.editar')
                ? ModeloOs::where('ativo', true)->orderBy('nome')->get(['id', 'nome'])
                : collect(),
            'mecanicos' => $this->mecanicos(),
            'outras' => $os->veiculo->ordens()->where('id', '<>', $os->id)->with(['itens', 'inspecoes'])->limit(10)->get(),
        ]);
    }

    public function edit(OrdemServico $os)
    {
        $this->authorize('os.editar');
        abort_unless($os->status->noPatio(), 403, 'OS encerrada não pode ser alterada.');
        $os->load(['veiculo.cliente', 'cliente']);

        return view('os.form', ['os' => $os, 'veiculo' => $os->veiculo, 'aberta' => null, 'mecanicos' => $this->mecanicos(), 'clientes' => $this->clientes(), 'equipe' => $this->equipe()]);
    }

    public function update(Request $request, OrdemServico $os)
    {
        $this->authorize('os.editar');
        $dados = $this->validar($request, false);
        unset($dados['entrada_em']);
        // O status verificado no route binding pode estar desatualizado.
        // Edição, mudança de etapa e aprovação devem serializar na mesma OS.
        DB::transaction(function () use ($os, $dados) {
            $atual = OrdemServico::whereKey($os->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($atual->status->noPatio(), 403, 'OS encerrada não pode ser alterada.');
            $atual->update($dados);
            if ($atual->km_entrada !== null) {
                $veiculo = Veiculo::whereKey($atual->veiculo_id)->lockForUpdate()->first();
                if ($veiculo && $atual->km_entrada > (int) $veiculo->km_atual) {
                    $veiculo->update(['km_atual' => $atual->km_entrada]);
                }
            }
            $atual->recalcular();
        }, 3);

        return redirect()->route('os.show', $os)->with('ok', 'OS atualizada.');
    }

    /** Diagnóstico e mecânico responsável (o mecânico também pode preencher). */
    public function diagnostico(Request $request, OrdemServico $os)
    {
        $this->authorize('os.executar');
        $dados = $request->validate([
            'diagnostico' => ['nullable', 'string', 'max:5000'],
            'mecanico_id' => ['nullable', Rule::exists('users', 'id')->where('empresa_id', Tenant::id())],
        ], [], ['mecanico_id' => 'mecânico']);
        DB::transaction(function () use ($os, $dados) {
            $atual = OrdemServico::whereKey($os->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($atual->status->noPatio(), 403, 'OS encerrada não pode ser alterada.');
            $atual->update($dados);
        }, 3);

        return back()->with('ok', 'Diagnóstico salvo.');
    }

    public function desconto(Request $request, OrdemServico $os)
    {
        $this->authorize('os.editar');
        $novoDesconto = max(0, Dinheiro::paraCentavos($request->input('desconto')));
        try {
            // Mesmo bloqueio usado no recebimento: uma alteração de desconto
            // concorrente não pode mudar o total de uma OS já quitada/faturada.
            DB::transaction(function () use ($os, $novoDesconto) {
                $atual = OrdemServico::whereKey($os->id)->lockForUpdate()->firstOrFail();
                abort_unless($atual->status->aceitaItens() || $atual->status === StatusOs::Pronta, 403);
                if ($atual->recebido_em !== null || $atual->cobrancasValendo()->exists()) {
                    throw new DomainException('Não é possível alterar o desconto após registrar cobrança ou recebimento da OS.');
                }
                $atual->desconto_centavos = $novoDesconto;
                $atual->recalcular();
                $atual->alterouOrcamento();
                $atual->registrar('Desconto: '.Dinheiro::formatar($atual->desconto_centavos));
            }, 3);
        } catch (DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return back()->with('ok', 'Desconto aplicado.');
    }

    /** Mudanças de etapa: enviar, aprovar, iniciar, concluir, entregar, cancelar. */
    public function acao(Request $request, OrdemServico $os, string $acao)
    {
        $permissao = match ($acao) {
            'enviar', 'aprovar', 'aprovar-tudo', 'entregar', 'novo-link', 'gerar-os', 'situacao-orcamento' => 'os.editar',
            'ja-feito' => 'os.executar',
            'reabrir', 'excluir' => 'os.cancelar',
            'ajustar' => 'os.editar',
            'corrigir-entrada' => 'os.editar',
            'nome-cliente' => 'os.editar',
            'iniciar', 'concluir' => 'os.executar',
            'cancelar' => 'os.cancelar',
            default => abort(404),
        };
        $this->authorize($permissao);

        try {
            switch ($acao) {
                case 'enviar':
                    $os->marcarEnviado();
                    $link = $os->cliente?->linkWhatsapp($this->mensagemWhatsapp($os));
                    if ($request->boolean('whatsapp') && $link) {
                        return redirect()->away($link);
                    }

                    return back()->with('ok', 'Orçamento marcado como enviado. Link para o cliente: '.$os->linkAprovacao());
                case 'aprovar':
                    $ids = array_map('intval', (array) $request->input('itens', []));
                    if (! $ids) {
                        return back()->with('erro', 'Marque os itens que o cliente aprovou.');
                    }
                    $os->aprovar($ids, auth()->user()->name.' (no balcão/telefone)', $request->ip(), 'balcao', $request->userAgent());

                    return back()->with('ok', 'Aprovação registrada.');
                case 'aprovar-tudo':
                    // Cliente aprovou pessoalmente: pula o envio do link.
                    $os->aprovar(null, auth()->user()->name.' (no balcão/telefone)', $request->ip(), 'balcao', $request->userAgent());

                    return back()->with('ok', 'Orçamento aprovado. Pode começar o serviço.');
                case 'ja-feito':
                    // Serviço já executado: registra a aprovação e marca como pronta.
                    $this->authorize('os.editar');
                    if ($os->itens()->where('situacao', 'pendente')->exists()) {
                        $os->aprovar(null, auth()->user()->name.' (serviço já feito, lançado na oficina)', $request->ip(), 'balcao', $request->userAgent());
                    }
                    $os->concluir();

                    return back()->with('ok', 'OS lançada como pronta. Agora é só receber e entregar.');
                case 'iniciar':
                    $os->iniciar();

                    return back()->with('ok', 'Serviço iniciado.');
                case 'concluir':
                    $os->concluir();

                    return back()->with('ok', 'Carro marcado como pronto. Avise o cliente pelo WhatsApp.');
                case 'entregar':
                    $os->entregar();

                    return back()->with('ok', 'Carro entregue. Garantia até '.$os->garantiaAte()?->format('d/m/Y').'.');
                case 'novo-link':
                    $os->novoLink();

                    return back()->with('ok', 'Link novo gerado. O anterior não funciona mais.');
                case 'nome-cliente':
                    // Venda balcão / serviço rápido sem cadastro: só o nome, para aparecer na OS e na impressão.
                    if ($os->cliente_id || ! ($os->balcao || $os->rapido)) {
                        throw new DomainException('Esta OS já tem cliente cadastrado.');
                    }
                    $nome = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $request->input('nome'))), 0, 120);
                    $os->update(['nome_avulso' => $nome ?: null]);
                    $os->registrar($nome ? 'Nome do cliente: '.$nome.'.' : 'Nome do cliente removido.');

                    return back()->with('ok', $nome ? 'Nome do cliente salvo.' : 'Nome removido.');
                case 'corrigir-entrada':
                    $request->merge(['km_entrada' => preg_replace('/\D/', '', (string) $request->input('km_entrada')) ?: null]);
                    $d = $request->validate([
                        'entrada_em' => ['required', 'date', 'before_or_equal:now', 'after:'.now()->subYear()->toDateString()],
                        'km_entrada' => ['nullable', 'integer', 'min:0', 'max:5000000'],
                    ], ['entrada_em.before_or_equal' => 'A data de entrada não pode ser no futuro.'], ['entrada_em' => 'data de entrada', 'km_entrada' => 'km']);
                    $os->corrigirEntrada(\Illuminate\Support\Carbon::parse($d['entrada_em']), $d['km_entrada'] ?? null);

                    return back()->with('ok', 'Entrada corrigida.');
                case 'ajustar':
                    $os->voltarParaServico((string) $request->input('motivo'));

                    return back()->with('ok', 'OS reaberta. Arrume os itens e feche de novo.');
                case 'reabrir':
                    $motivo = trim((string) $request->input('motivo'));
                    if ($motivo === '') {
                        return back()->with('erro', 'Informe o motivo da reabertura.');
                    }
                    $os->reabrir($motivo);

                    return back()->with('ok', 'OS reaberta. Peças devolvidas ao estoque e comissões não pagas retiradas.');
                case 'gerar-os':
                    $os->gerarOs();

                    return back()->with('ok', 'Orçamento virou a O.S. '.$os->numeroFormatado().'. Pode começar o serviço.');
                case 'situacao-orcamento':
                    $sit = (string) $request->input('situacao');
                    if (! isset(OrdemServico::SITUACOES_ORCAMENTO[$sit]) || ! in_array($os->status, StatusOs::orcamentos(), true)) {
                        return back()->with('erro', 'Escolha uma situação válida para o orçamento.');
                    }
                    $os->update(['orcamento_situacao' => $sit]);
                    $os->registrar('Situação do orçamento: '.OrdemServico::SITUACOES_ORCAMENTO[$sit]);

                    return back()->with('ok', 'Situação do orçamento atualizada.');
                case 'excluir':
                    try {
                        $os->excluir((string) $request->input('motivo'));
                    } catch (DomainException $e) {
                        return redirect()->to(route('os.show', $os).'#excluir-os')->with('erro', $e->getMessage())->with('erro_excluir', true);
                    }

                    return redirect()->route('os.index')->with('ok', ($os->balcao ? 'Venda balcão ' : 'OS ').$os->numeroFormatado().' excluída. Peças voltaram ao estoque e os recebimentos foram estornados.');
                case 'cancelar':
                    $motivo = trim((string) $request->input('motivo'));
                    if ($motivo === '') {
                        return back()->with('erro', 'Informe o motivo do cancelamento.');
                    }
                    $os->cancelar($motivo);

                    return back()->with('ok', 'OS cancelada.');
            }
        } catch (DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }
    }

    public function imprimir(OrdemServico $os)
    {
        $this->authorize('os.ver');
        $os->load(['veiculo', 'cliente', 'consultor', 'mecanico', 'itens']);

        // Recebimento de OS é sempre da área oficina (mesmo se a pessoa estiver na locadora).
        $pagamentos = \App\Support\Area::com(\App\Support\Area::OFICINA, fn () => $os->cobrancasValendo()->get());

        return view('os.imprimir', ['os' => $os, 'empresa' => auth()->user()->empresa, 'loja' => auth()->user()->loja, 'pagamentos' => $pagamentos]);
    }

    // ---------- apoio ----------

    private function mensagemWhatsapp(OrdemServico $os): string
    {
        $v = $os->veiculo;

        return 'Olá, '.$this->primeiroNome($os).'! Segue o orçamento do seu '.trim($v->descricao()).' ('.$v->placaFormatada().'): '
            .$os->totalFormatado().".\n\nVeja os itens e aprove por aqui: ".$os->linkAprovacao()."\n\n".$this->empresa();
    }

    private function primeiroNome(OrdemServico $os): string
    {
        return $os->cliente ? explode(' ', trim($os->cliente->nome))[0] : '';
    }

    private function empresa(): string
    {
        return auth()->user()->empresa->nome_fantasia;
    }

    private function clientes()
    {
        return \App\Models\Cliente::orderBy('nome')->get(['id', 'nome']);
    }

    /** Quem pode ser o consultor (atendeu o cliente). */
    private function equipe()
    {
        return User::daEmpresaAtual()->where('ativo', true)->orderBy('name')->get(['id', 'name']);
    }

    private function mecanicos()
    {
        return User::daEmpresaAtual()->where('ativo', true)
            ->whereIn('perfil', [Perfil::Mecanico->value, Perfil::Dono->value, Perfil::Gerente->value, Perfil::Consultor->value])
            ->orderByRaw("case when perfil = 'mecanico' then 0 else 1 end")->orderBy('name')->get(['id', 'name', 'perfil']);
    }

    private function validar(Request $request, bool $nova): array
    {
        $request->merge([
            'km_entrada' => preg_replace('/\D/', '', (string) $request->input('km_entrada')) ?: null,
        ]);
        $regras = [
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('empresa_id', Tenant::id())->whereNull('deleted_at')],
            'mecanico_id' => ['nullable', Rule::exists('users', 'id')->where('empresa_id', Tenant::id())],
            'consultor_id' => ['sometimes', 'nullable', Rule::exists('users', 'id')->where('empresa_id', Tenant::id())],
            'km_entrada' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'combustivel' => ['nullable', 'integer', 'between:0,4'],
            'defeito_relatado' => ['nullable', 'string', 'max:5000'],
            'observacoes' => ['nullable', 'string', 'max:5000'],
            'previsao_entrega' => ['nullable', 'date'],
            'garantia_dias' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'origem' => ['nullable', Rule::in(OrdemServico::ORIGENS)],
            'checklist' => ['nullable', 'array'],
            'entrada_em' => ['nullable', 'date', 'before_or_equal:now', 'after:'.now()->subYear()->toDateString()],
        ];
        if ($nova) {
            $regras['veiculo_id'] = ['required', Rule::exists('veiculos', 'id')->where('empresa_id', Tenant::id())->whereNull('deleted_at')];
        }
        $dados = $request->validate($regras, [], [
            'km_entrada' => 'km de entrada', 'defeito_relatado' => 'defeito relatado',
            'previsao_entrega' => 'previsão de entrega', 'garantia_dias' => 'garantia', 'mecanico_id' => 'mecânico', 'entrada_em' => 'data de entrada',
        ]);
        // Em uma OS NOVA, o cliente precisa coincidir com o proprietário do veículo.
        // A abertura revalida isso sob bloqueio, caso ocorra transferência simultânea.
        // Em uma OS EXISTENTE, o cliente é um vínculo histórico e financeiro:
        // editar observações/garantia não pode transferir dívidas ou aceites para
        // o proprietário atual do veículo depois de uma venda.
        if ($nova) {
            $veiculo = Veiculo::findOrFail($dados['veiculo_id']);
            if (array_key_exists('cliente_id', $dados) && $dados['cliente_id'] !== null
                && (int) $dados['cliente_id'] !== (int) $veiculo->cliente_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cliente_id' => 'O cliente selecionado não é o proprietário atual do veículo.',
                ]);
            }
            $dados['cliente_id'] = $veiculo->cliente_id;
        } else {
            $osOriginal = $request->route('os');
            if (array_key_exists('cliente_id', $dados)
                && (int) $dados['cliente_id'] !== (int) $osOriginal->cliente_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cliente_id' => 'O cliente desta OS é histórico e não pode ser trocado nesta edição.',
                ]);
            }
            unset($dados['cliente_id']);
        }
        $dados['checklist'] = Checklist::limpar($request->input('checklist'));
        if ($nova) {
            // O padrão é somente para uma OS nova: em uma edição parcial,
            // ausência do campo não deve sobrescrever a garantia existente.
            $dados['garantia_dias'] ??= OrdemServico::GARANTIA_PADRAO;
            $dados['consultor_id'] ??= auth()->id();
        }

        return $dados;
    }
}
