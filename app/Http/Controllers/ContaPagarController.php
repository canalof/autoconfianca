<?php

namespace App\Http\Controllers;

use App\Models\ContaPagar;
use App\Models\Fornecedor;
use App\Services\Financeiro\Financeiro;
use App\Support\Dinheiro;
use App\Support\Tenant;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContaPagarController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('financeiro.ver');
        $filtro = $request->query('filtro', 'abertas');
        $q = ContaPagar::with('fornecedor');
        $atalho = $request->query('periodo');
        $f = [
            'de' => $atalho === 'hoje' || $atalho === 'semana' ? today() : $request->date('de'),
            'ate' => $atalho === 'hoje' ? today() : ($atalho === 'semana' ? today()->addDays(7) : $request->date('ate')),
            'busca' => trim((string) $request->query('busca')),
            'fornecedor' => (int) $request->query('fornecedor') ?: null,
            'categoria' => in_array($request->query('categoria'), ContaPagar::CATEGORIAS, true) ? $request->query('categoria') : null,
        ];
        $campoData = $filtro === 'pagas' ? 'pago_em' : 'vencimento';
        $q->when($f['de'], fn ($x) => $x->where($campoData, '>=', $f['de']->startOfDay()))
            ->when($f['ate'], fn ($x) => $x->where($campoData, '<=', $f['ate']->endOfDay()))
            ->when($f['busca'] !== '', fn ($x) => $x->where(fn ($w) => $w->where('descricao', 'like', '%'.$f['busca'].'%')->orWhere('documento', 'like', '%'.$f['busca'].'%')))
            ->when($f['fornecedor'], fn ($x) => $x->where('fornecedor_id', $f['fornecedor']))
            ->when($f['categoria'], fn ($x) => $x->where('categoria', $f['categoria']));
        match ($filtro) {
            'vencidas' => $q->where('status', 'aberta')->where('vencimento', '<', today()),
            'pagas' => $q->where('status', 'paga')->orderByDesc('pago_em'),
            default => $q->where('status', 'aberta'),
        };

        return view('financeiro.pagar', [
            'contas' => $q->orderBy('vencimento')->paginate(40)->withQueryString(),
            'filtro' => $filtro,
            'totalAberto' => (int) ContaPagar::where('status', 'aberta')->sum('valor_centavos'),
            'totalSemana' => (int) ContaPagar::where('status', 'aberta')->whereBetween('vencimento', [today(), today()->addDays(7)])->sum('valor_centavos'),
            'fornecedores' => Fornecedor::orderBy('nome')->get(['id', 'nome']),
            'f' => $f,
            'totalFiltro' => (int) (clone $q)->reorder()->sum('valor_centavos'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('financeiro.editar');
        if (is_array($request->input('parcelas')) && count($request->input('parcelas')) > 0) {
            return $this->storeParcelado($request);
        }
        $request->merge(['valor_centavos' => Dinheiro::paraCentavos($request->input('valor'))]);
        $dados = $request->validate([
            'fornecedor_id' => ['nullable', Rule::exists('fornecedores', 'id')->where('empresa_id', Tenant::id())->whereNull('deleted_at')],
            'categoria' => ['required', Rule::in(ContaPagar::CATEGORIAS)],
            'descricao' => ['required', 'string', 'max:200'],
            'documento' => ['nullable', 'string', 'max:40'],
            'valor_centavos' => ['integer', 'min:1'],
            'vencimento' => ['required', 'date'],
            'repetir' => ['nullable', 'integer', 'min:1', 'max:24'],
        ], ['valor_centavos.min' => 'Informe o valor.'], ['repetir' => 'repetições']);

        $vezes = (int) ($dados['repetir'] ?? 1);
        unset($dados['repetir']);
        $venc = Carbon::parse($dados['vencimento']);
        // Todas as parcelas precisam ser gravadas juntas: sem lançamento parcial.
        $primeira = DB::transaction(function () use ($vezes, $dados, $venc) {
            $primeira = null;
            for ($i = 0; $i < $vezes; $i++) {
                $c = ContaPagar::create(array_merge($dados, [
                    'vencimento' => $venc->copy()->addMonthsNoOverflow($i),
                    'descricao' => $dados['descricao'].($vezes > 1 ? ' ('.($i + 1).'/'.$vezes.')' : ''),
                ]));
                $primeira ??= $c;
            }

            return $primeira;
        }, 3);

        return back()->with('ok', $vezes > 1 ? "{$vezes} contas lançadas." : 'Conta lançada.')->with('imprimir_conta', $primeira->id);
    }

    /** Boleto parcelado: cada parcela com vencimento e valor que a pessoa conferiu/alterou na tela. */
    private function storeParcelado(Request $request)
    {
        $parcelas = collect($request->input('parcelas'))->values()->map(fn ($p) => [
            'vencimento' => $p['vencimento'] ?? null,
            'valor_centavos' => Dinheiro::paraCentavos($p['valor'] ?? null),
        ])->all();
        $request->merge(['parcelas_ok' => $parcelas]);
        $dados = $request->validate([
            'fornecedor_id' => ['nullable', Rule::exists('fornecedores', 'id')->where('empresa_id', Tenant::id())->whereNull('deleted_at')],
            'categoria' => ['required', Rule::in(ContaPagar::CATEGORIAS)],
            'descricao' => ['required', 'string', 'max:200'],
            'documento' => ['nullable', 'string', 'max:40'],
            'parcelas_ok' => ['required', 'array', 'min:1', 'max:48'],
            'parcelas_ok.*.vencimento' => ['required', 'date'],
            'parcelas_ok.*.valor_centavos' => ['integer', 'min:1'],
        ], ['parcelas_ok.*.valor_centavos.min' => 'Informe o valor de todas as parcelas.', 'parcelas_ok.*.vencimento.required' => 'Informe o vencimento de todas as parcelas.']);

        $n = count($dados['parcelas_ok']);
        $base = collect($dados)->only(['fornecedor_id', 'categoria', 'descricao', 'documento'])->all();
        $primeira = DB::transaction(function () use ($dados, $base, $n) {
            $primeira = null;
            foreach ($dados['parcelas_ok'] as $i => $p) {
                $c = ContaPagar::create(array_merge($base, [
                    'valor_centavos' => $p['valor_centavos'],
                    'vencimento' => Carbon::parse($p['vencimento']),
                    'descricao' => $base['descricao'].($n > 1 ? ' ('.($i + 1).'/'.$n.')' : ''),
                ]));
                $primeira ??= $c;
            }

            return $primeira;
        }, 3);

        return back()->with('ok', $n > 1 ? "{$n} parcelas lançadas." : 'Conta lançada.')->with('imprimir_conta', $primeira->id);
    }

    /** Alterar vencimento ou valor de uma parcela ainda em aberto (boleto prorrogado, juros, desconto). */
    public function update(Request $request, ContaPagar $conta)
    {
        $this->authorize('financeiro.editar');
        $request->merge(['valor_centavos' => Dinheiro::paraCentavos($request->input('valor'))]);
        $dados = $request->validate([
            'vencimento' => ['required', 'date'],
            'valor_centavos' => ['integer', 'min:1'],
            'documento' => ['nullable', 'string', 'max:40'],
        ], ['valor_centavos.min' => 'Informe o valor.']);
        $ok = DB::transaction(function () use ($conta, $dados) {
            $atual = ContaPagar::query()->whereKey($conta->getKey())->lockForUpdate()->firstOrFail();
            if ($atual->status !== 'aberta') {
                return false;
            }
            $atual->update($dados);

            return true;
        }, 3);
        if (! $ok) {
            return back()->with('erro', 'Só dá para alterar conta em aberto.');
        }

        return back()->with('ok', 'Parcela alterada.');
    }

    public function pagar(Request $request, ContaPagar $conta, Financeiro $financeiro)
    {
        $this->authorize('financeiro.editar');
        $forma = (string) $request->input('forma');
        abort_unless(in_array($forma, Financeiro::IMEDIATAS, true) || $forma === 'boleto', 422);
        try {
            $financeiro->pagarConta($conta, $forma);
        } catch (DomainException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return back()->with('ok', 'Pagamento registrado.');
    }

    public function cancelar(ContaPagar $conta)
    {
        $this->authorize('financeiro.editar');
        // O model recebido por route binding pode ter ficado desatualizado
        // enquanto outra requisição quitava este mesmo título.
        $cancelada = DB::transaction(function () use ($conta) {
            $atual = ContaPagar::query()->whereKey($conta->getKey())->lockForUpdate()->firstOrFail();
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
