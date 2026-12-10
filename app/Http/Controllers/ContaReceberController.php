<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\ContaReceber;
use App\Services\Financeiro\Financeiro;
use App\Support\Dinheiro;
use App\Support\Tenant;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContaReceberController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('financeiro.ver');
        $filtro = $request->query('filtro', 'abertas');

        $q = ContaReceber::with(['cliente', 'ordemServico', 'formaPagamento']);
        $f = $this->filtros($request);
        $campoData = $filtro === 'recebidas' ? 'recebido_em' : 'vencimento';
        $q->when($f['de'], fn ($x) => $x->where($campoData, '>=', $f['de']->startOfDay()))
            ->when($f['ate'], fn ($x) => $x->where($campoData, '<=', $f['ate']->endOfDay()))
            ->when($f['busca'] !== '', fn ($x) => $x->where(fn ($w) => $w->where('descricao', 'like', '%'.$f['busca'].'%')->orWhereHas('cliente', fn ($c) => $c->where('nome', 'like', '%'.$f['busca'].'%'))))
            ->when($f['forma'], fn ($x) => str_starts_with($f['forma'], 'f:') ? $x->where('forma_pagamento_id', (int) substr($f['forma'], 2)) : $x->where('forma', $f['forma']));
        match ($filtro) {
            'vencidas' => $q->where('status', 'aberta')->where('vencimento', '<', today()),
            'recebidas' => $q->whereIn('status', ['recebida', 'estornada'])->orderByDesc('recebido_em'),
            default => $q->where('status', 'aberta'),
        };

        return view('financeiro.receber', [
            'contas' => $q->orderBy('vencimento')->paginate(40)->withQueryString(),
            'filtro' => $filtro,
            'totalAberto' => (int) ContaReceber::where('status', 'aberta')->sum('valor_centavos'),
            'totalVencido' => (int) ContaReceber::where('status', 'aberta')->where('vencimento', '<', today())->sum('valor_centavos'),
            'clientes' => Cliente::orderBy('nome')->get(['id', 'nome']),
            'f' => $f,
            'formasLista' => \App\Models\FormaPagamento::orderBy('ordem')->get(['id', 'nome']),
            'totalFiltro' => (int) (clone $q)->reorder()->sum('valor_centavos'),
        ]);
    }

    /** Período (de/até, com atalhos "hoje" e "semana"), busca e forma. */
    private function filtros(Request $request): array
    {
        $atalho = $request->query('periodo');
        $de = $atalho === 'hoje' || $atalho === 'semana' ? today() : $request->date('de');
        $ate = $atalho === 'hoje' ? today() : ($atalho === 'semana' ? today()->addDays(7) : $request->date('ate'));

        return ['de' => $de, 'ate' => $ate, 'busca' => trim((string) $request->query('busca')), 'forma' => (string) $request->query('forma') ?: null];
    }

    /** Lançamento completo: dados do documento, cronograma de parcelas e, se já pagou, o recebimento da 1ª. */
    public function create()
    {
        $this->authorize('financeiro.editar');

        return view('financeiro.receber-nova', [
            'clientes' => Cliente::orderBy('nome')->get(['id', 'nome']),
            'formas' => \App\Models\FormaPagamento::orderBy('ordem')->get(['id', 'nome', 'tipo']),
        ]);
    }

    /** Lança à vista (uma conta) ou parcelado (cronograma conferido na tela). */
    public function store(Request $request, Financeiro $financeiro)
    {
        $this->authorize('financeiro.editar');
        $parcelas = collect($request->input('parcelas'))->values()->map(fn ($p) => [
            'vencimento' => $p['vencimento'] ?? null,
            'valor_centavos' => Dinheiro::paraCentavos($p['valor'] ?? null),
        ]);
        if ($parcelas->count() < 2) {
            $parcelas = collect([['vencimento' => $request->input('vencimento'), 'valor_centavos' => Dinheiro::paraCentavos($request->input('valor'))]]);
        }
        $request->merge(['parcelas_ok' => $parcelas->all(), 'os_numero' => preg_replace('/\D/', '', (string) $request->input('os_numero')) ?: null]);
        $dados = $request->validate([
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('empresa_id', Tenant::id())->whereNull('deleted_at')],
            'descricao' => ['required', 'string', 'max:200'],
            'tipo_documento' => ['nullable', Rule::in(array_keys(ContaReceber::TIPOS_DOCUMENTO))],
            'documento' => ['nullable', 'string', 'max:40'],
            'os_numero' => ['nullable', 'integer', Rule::exists('ordens_servico', 'numero')->where('empresa_id', Tenant::id())->whereNull('deleted_at')],
            'emitido_em' => ['nullable', 'date'],
            'codigo_barras' => ['nullable', 'string', 'max:60'],
            'categoria' => ['nullable', Rule::in(array_keys(ContaReceber::CATEGORIAS))],
            'forma_pagamento_id' => ['nullable', Rule::exists('formas_pagamento', 'id')->where('empresa_id', Tenant::id())],
            'observacao' => ['nullable', 'string', 'max:2000'],
            'parcelas_ok' => ['required', 'array', 'min:1', 'max:48'],
            'parcelas_ok.*.vencimento' => ['required', 'date'],
            'parcelas_ok.*.valor_centavos' => ['integer', 'min:1'],
            'ja_recebido' => ['nullable', 'boolean'],
            'forma_recebida' => ['required_if:ja_recebido,1', 'nullable', Rule::in(Financeiro::IMEDIATAS)],
        ], [
            'parcelas_ok.*.valor_centavos.min' => 'Informe o valor.', 'parcelas_ok.*.vencimento.required' => 'Informe o vencimento.',
            'os_numero.exists' => 'Não achei essa OS.', 'forma_recebida.required_if' => 'Escolha como foi recebido.',
        ], ['os_numero' => 'OS']);

        $os = ($dados['os_numero'] ?? null) ? \App\Models\OrdemServico::where('numero', $dados['os_numero'])->first() : null;
        $forma = ($dados['forma_pagamento_id'] ?? null) ? \App\Models\FormaPagamento::find($dados['forma_pagamento_id']) : null;
        $n = count($dados['parcelas_ok']);
        $base = collect($dados)->only(['descricao', 'tipo_documento', 'documento', 'emitido_em', 'codigo_barras', 'categoria', 'observacao', 'forma_pagamento_id'])->all() + [
            'cliente_id' => $dados['cliente_id'] ?? $os?->cliente_id,
            'ordem_servico_id' => $os?->id,
            'forma' => $forma && isset(Financeiro::FORMAS[$forma->tipo]) ? $forma->tipo : 'prazo',
        ];
        $base['grupo'] = $n > 1 ? (string) \Illuminate\Support\Str::ulid() : null;
        $contas = DB::transaction(fn () => collect($dados['parcelas_ok'])->map(fn ($p, $i) => ContaReceber::create($base + [
            'parcela' => $n > 1 ? ($i + 1).'/'.$n : null,
            'valor_centavos' => $p['valor_centavos'],
            'vencimento' => \Carbon\Carbon::parse($p['vencimento']),
        ])), 3);

        $msg = ($n > 1 ? "{$n} parcelas lançadas" : 'Conta a receber lançada').', total '.Dinheiro::formatar($contas->sum('valor_centavos')).'.';
        if ($request->boolean('ja_recebido')) {
            try {
                $this->authorize('caixa.operar');
                $financeiro->receberConta($contas->first(), $dados['forma_recebida']);
                $msg .= ' '.($n > 1 ? '1ª parcela' : 'Valor').' recebido ('.Financeiro::FORMAS[$dados['forma_recebida']].').';
            } catch (DomainException|\Illuminate\Auth\Access\AuthorizationException $e) {
                return redirect()->route('receber.show', $contas->first())->with('ok', $msg)->with('erro', 'Não recebeu: '.$e->getMessage());
            }
        }

        return redirect()->route('receber.show', $contas->first())->with('ok', $msg);
    }

    /** Ficha da conta, como no sistema antigo: documento, recebimento, parcelas, histórico e origem. */
    public function show(ContaReceber $conta)
    {
        $this->authorize('financeiro.ver');
        $conta->load(['cliente', 'ordemServico', 'formaPagamento']);

        return view('financeiro.receber-conta', [
            'conta' => $conta,
            'parcelas' => $conta->parcelasDoGrupo(),
            'historico' => \App\Models\Auditoria::with('usuario')->where('empresa_id', Tenant::id())->where('modelo', 'ContaReceber')->where('modelo_id', $conta->id)->latest('id')->limit(30)->get(),
            'formas' => \App\Models\FormaPagamento::orderBy('ordem')->get(['id', 'nome', 'tipo']),
        ]);
    }

    /** Corrige dados de uma conta ainda em aberto (vencimento, valor, documento...). */
    public function update(Request $request, ContaReceber $conta)
    {
        $this->authorize('financeiro.editar');
        $request->merge(['valor_centavos' => Dinheiro::paraCentavos($request->input('valor'))]);
        $dados = $request->validate([
            'descricao' => ['required', 'string', 'max:200'],
            'tipo_documento' => ['nullable', Rule::in(array_keys(ContaReceber::TIPOS_DOCUMENTO))],
            'documento' => ['nullable', 'string', 'max:40'],
            'emitido_em' => ['nullable', 'date'],
            'codigo_barras' => ['nullable', 'string', 'max:60'],
            'categoria' => ['nullable', Rule::in(array_keys(ContaReceber::CATEGORIAS))],
            'forma_pagamento_id' => ['nullable', Rule::exists('formas_pagamento', 'id')->where('empresa_id', Tenant::id())],
            'observacao' => ['nullable', 'string', 'max:2000'],
            'valor_centavos' => ['integer', 'min:1'],
            'vencimento' => ['required', 'date'],
        ], ['valor_centavos.min' => 'Informe o valor.']);
        $ok = DB::transaction(function () use ($conta, $dados) {
            $atual = ContaReceber::whereKey($conta->id)->lockForUpdate()->firstOrFail();
            if ($atual->status !== 'aberta') {
                return false;
            }
            $atual->update($dados);

            return true;
        }, 3);

        return $ok ? back()->with('ok', 'Conta salva.') : back()->with('erro', 'Só dá para alterar conta em aberto.');
    }

    public function receber(Request $request, ContaReceber $conta, Financeiro $financeiro)
    {
        $this->authorize('caixa.operar');
        $forma = (string) $request->input('forma');
        abort_unless(isset(Financeiro::FORMAS[$forma]) && in_array($forma, Financeiro::IMEDIATAS, true), 422);
        try {
            $financeiro->receberConta($conta, $forma);
        } catch (DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return back()->with('ok', Dinheiro::formatar($conta->valor_centavos).' recebido.');
    }

    /** Liga/desliga a cobrança automática pelo WhatsApp (no vencimento e 3 dias depois). */
    public function cobrancaAutomatica(Request $request)
    {
        $this->authorize('financeiro.editar');
        $empresa = auth()->user()->empresa;
        $empresa->update(['cobranca_whatsapp' => $request->boolean('ligar')]);

        return back()->with('ok', $empresa->cobranca_whatsapp
            ? 'Cobrança automática ligada: o cliente recebe aviso no dia do vencimento e 3 dias depois.'
            : 'Cobrança automática desligada.');
    }

    public function estornar(Request $request, ContaReceber $conta, Financeiro $financeiro)
    {
        $this->authorize('financeiro.editar');
        try {
            $financeiro->estornarRecebimento($conta, (string) $request->input('motivo'));
        } catch (DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return back()->with('ok', 'Estorno registrado.');
    }

    public function cancelar(ContaReceber $conta)
    {
        $this->authorize('financeiro.editar');
        // Revalidar sob bloqueio para não cancelar um recebimento concluído
        // por outra requisição depois do route binding.
        $cancelada = DB::transaction(function () use ($conta) {
            $atual = ContaReceber::query()->whereKey($conta->getKey())->lockForUpdate()->firstOrFail();
            if ($atual->status !== 'aberta') {
                return false;
            }
            $atual->update(['status' => 'cancelada']);
            return true;
        }, 3);
        abort_unless($cancelada, 422, 'Somente contas em aberto podem ser canceladas.');

        return back()->with('ok', 'Conta cancelada.');
    }
}
