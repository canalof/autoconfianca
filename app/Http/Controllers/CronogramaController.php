<?php

namespace App\Http\Controllers;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Cronograma de pagamentos e recebimentos: contas a receber e a pagar de um período, dia a dia,
 * com totais e versão para imprimir (?imprimir=1). Respeita a área atual (oficina/locadora).
 */
class CronogramaController extends Controller
{
    public function __invoke(Request $request)
    {
        $this->authorize('financeiro.ver');
        $de = $this->data($request->query('de')) ?? now()->startOfMonth();
        $ate = $this->data($request->query('ate')) ?? now()->endOfMonth();
        if ($ate->lt($de)) {
            [$de, $ate] = [$ate, $de];
        }
        if ($de->diffInDays($ate) > 400) {
            $ate = $de->copy()->addDays(400);
        }
        $tipo = in_array($request->query('tipo'), ['receber', 'pagar'], true) ? $request->query('tipo') : 'ambos';
        $situacao = in_array($request->query('situacao'), ['todas', 'pagas'], true) ? $request->query('situacao') : 'abertas';
        $busca = trim((string) $request->query('busca'));
        $vencidas = $request->boolean('vencidas');

        $filtrar = function ($q, string $pessoa) use ($de, $ate, $situacao, $busca, $vencidas) {
            $q->where(function ($w) use ($de, $ate, $situacao, $vencidas) {
                $w->whereBetween('vencimento', [$de->toDateString(), $ate->toDateString()]);
                if ($vencidas && $situacao === 'abertas') {
                    $w->orWhere(fn ($v) => $v->where('vencimento', '<', $de->toDateString())->where('status', 'aberta'));
                }
            });
            match ($situacao) {
                'abertas' => $q->where('status', 'aberta'),
                'pagas' => $q->whereIn('status', ['recebida', 'paga']),
                default => $q->whereIn('status', ['aberta', 'recebida', 'paga']),
            };
            if ($busca !== '') {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%';
                $q->where(fn ($b) => $b->where('descricao', 'like', $like)->orWhere('documento', 'like', $like)
                    ->orWhereHas($pessoa, fn ($p) => $p->where('nome', 'like', $like)));
            }

            return $q->orderBy('vencimento')->orderBy('id')->limit(2000)->get();
        };

        $receber = $tipo === 'pagar' ? collect() : $filtrar(ContaReceber::with('cliente:id,nome'), 'cliente')
            ->map(fn ($c) => $this->linha('receber', $c, $c->cliente?->nome, $c->parcela, $c->status === 'recebida', $c->recebido_em));
        $pagar = $tipo === 'receber' ? collect() : $filtrar(ContaPagar::with('fornecedor:id,nome'), 'fornecedor')
            ->map(fn ($c) => $this->linha('pagar', $c, $c->fornecedor?->nome, null, $c->status === 'paga', $c->pago_em));

        /** @var Collection $linhas */
        $linhas = $receber->concat($pagar)->sortBy(fn ($l) => $l['vencimento']->format('Ymd').($l['tipo'] === 'receber' ? '0' : '1').str_pad((string) $l['id'], 10, '0', STR_PAD_LEFT))->values();
        $dias = $linhas->groupBy(fn ($l) => $l['vencimento']->toDateString());

        $dados = [
            'de' => $de, 'ate' => $ate, 'tipo' => $tipo, 'situacao' => $situacao, 'busca' => $busca, 'vencidas' => $vencidas,
            'dias' => $dias, 'quantidade' => $linhas->count(),
            'totalReceber' => (int) $receber->sum('valor'), 'totalPagar' => (int) $pagar->sum('valor'),
            'empresa' => auth()->user()->empresa,
        ];

        return view($request->boolean('imprimir') ? 'financeiro.cronograma-imprimir' : 'financeiro.cronograma', $dados);
    }

    private function linha(string $tipo, $c, ?string $pessoa, ?string $parcela, bool $quitada, $quitadaEm): array
    {
        // Contas que vieram do Oficina Inteligente trazem "[OI-P 2338 2/7]" na descrição: a parcela sai de lá.
        $descricao = (string) $c->descricao;
        if (! $parcela && preg_match('/\[OI(?:-[PR])?\s*\d+\s+(\d+\/\d+)\]/u', $descricao, $m)) {
            $parcela = $m[1];
        }

        return [
            'tipo' => $tipo, 'id' => $c->id, 'vencimento' => $c->vencimento, 'pessoa' => $pessoa,
            'descricao' => trim(preg_replace('/\s*\[OI[- ][^\]]*\]/u', '', $descricao)), 'documento' => $c->documento, 'parcela' => $parcela,
            'valor' => (int) $c->valor_centavos, 'quitada' => $quitada, 'quitada_em' => $quitadaEm,
            'url' => $tipo === 'receber' ? route('receber.show', $c->id) : route('pagar.index', ['busca' => $c->documento ?: $descricao]),
        ];
    }

    private function data(?string $v): ?Carbon
    {
        try {
            return $v ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
