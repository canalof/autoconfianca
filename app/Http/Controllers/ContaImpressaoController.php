<?php

namespace App\Http\Controllers;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Folha de uma conta a receber ou a pagar com todas as parcelas (como a impressão do Oficina Inteligente).
 * Parcelas: pelo grupo (lançadas aqui) ou pela mesma descrição/pessoa e "n/total" (vindas do Oficina Inteligente).
 */
class ContaImpressaoController extends Controller
{
    public function receber(ContaReceber $conta)
    {
        $this->authorize('financeiro.ver');
        $conta->load(['cliente', 'formaPagamento']);
        $parcelas = $conta->grupo ? $conta->parcelasDoGrupo() : self::parecidas($conta, 'cliente_id');

        return $this->folha('receber', $conta, $parcelas, $conta->cliente?->nome, $conta->cliente?->cpf_cnpj);
    }

    public function pagar(ContaPagar $conta)
    {
        $this->authorize('financeiro.ver');
        $conta->load('fornecedor');

        return $this->folha('pagar', $conta, self::parecidas($conta, 'fornecedor_id'), $conta->fornecedor?->nome, $conta->fornecedor?->cpf_cnpj ?? null);
    }

    private function folha(string $tipo, Model $conta, Collection $parcelas, ?string $pessoa, ?string $documento)
    {
        $quitada = fn ($p) => in_array($p->status, ['recebida', 'paga'], true);
        $linhas = $parcelas->map(fn ($p) => [
            'conta' => $p, 'parcela' => self::numeroParcela($p), 'descricao' => self::base((string) $p->descricao),
            'quitada' => $quitada($p), 'quitada_em' => $p->recebido_em ?? $p->pago_em ?? null,
            'forma' => $p->forma_recebida ?? $p->forma_paga ?? null,
        ])->values();
        $validas = $parcelas->whereNotIn('status', ['cancelada', 'estornada']);

        return view('financeiro.conta-imprimir', [
            'tipo' => $tipo, 'conta' => $conta, 'linhas' => $linhas, 'pessoa' => $pessoa, 'documentoPessoa' => $documento,
            'parcelaDaConta' => self::numeroParcela($conta) ?: '1/'.max(1, $parcelas->count()),
            'totalAberto' => (int) $validas->where('status', 'aberta')->sum('valor_centavos'),
            'totalQuitado' => (int) $validas->filter($quitada)->sum('valor_centavos'),
            'empresa' => auth()->user()->empresa,
        ]);
    }

    /** Descrição sem a marca do Oficina Inteligente ("[OI-P 2118 3/15]") e sem "(3/15)". */
    public static function base(string $descricao): string
    {
        return trim(preg_replace(['/\s*\[OI[- ][^\]]*\]/u', '/\s*\(\d+\/\d+\)\s*$/u'], '', $descricao));
    }

    public static function numeroParcela(Model $c): ?string
    {
        if (! empty($c->parcela)) {
            return $c->parcela;
        }
        if (preg_match('/\[OI[- ][^\]]*?(\d+\/\d+)\]|\((\d+\/\d+)\)\s*$/u', (string) $c->descricao, $m)) {
            return $m[1] ?: $m[2];
        }

        return null;
    }

    /** Parcelas irmãs: mesma pessoa, mesma descrição-base e mesmo total de parcelas. */
    private static function parecidas(Model $conta, string $campoPessoa): Collection
    {
        $base = self::base((string) $conta->descricao);
        $total = ($n = self::numeroParcela($conta)) ? explode('/', $n)[1] : null;
        if (! $total || $base === '') {
            return collect([$conta]);
        }
        $like = str_replace(['%', '_'], ['\%', '\_'], $base).'%';

        return $conta::query()->where($campoPessoa, $conta->$campoPessoa)->where('descricao', 'like', $like)->limit(200)->get()
            ->filter(fn ($p) => self::base((string) $p->descricao) === $base && ($x = self::numeroParcela($p)) && explode('/', $x)[1] === $total)
            ->sortBy(fn ($p) => sprintf('%05d', (int) explode('/', self::numeroParcela($p))[0]).$p->vencimento->format('Ymd'))
            ->values();
    }
}
