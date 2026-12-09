<?php

namespace App\Models;

use App\Models\Concerns\PertenceAEmpresa;
use App\Models\Concerns\SeparadoPorArea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Caixa do dia: abre com um troco, recebe e paga, fecha conferindo o dinheiro da gaveta. */
class Caixa extends Model
{
    use PertenceAEmpresa, SeparadoPorArea;

    protected $fillable = ['aberto_por', 'fechado_por', 'aberto_em', 'fechado_em', 'saldo_inicial_centavos', 'dinheiro_esperado_centavos', 'dinheiro_contado_centavos', 'observacao'];

    protected function casts(): array
    {
        return ['aberto_em' => 'datetime', 'fechado_em' => 'datetime'];
    }

    public static function aberto(): ?self
    {
        return static::whereNull('fechado_em')->latest('id')->first();
    }

    public function movimentos(): HasMany
    {
        return $this->hasMany(CaixaMovimento::class)->orderByDesc('id');
    }

    public function abertoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aberto_por');
    }

    public function fechadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fechado_por');
    }

    /** @return array<string,int> total por forma (só entradas de recebimento) */
    public function recebidoPorForma(): array
    {
        $entra = $this->movimentos()->reorder()->where('tipo', 'recebimento')->selectRaw('forma, sum(valor_centavos) as total')->groupBy('forma')->pluck('total', 'forma');
        $sai = $this->movimentos()->reorder()->where('tipo', 'estorno')->selectRaw('forma, sum(valor_centavos) as total')->groupBy('forma')->pluck('total', 'forma');

        return self::saldoLiquidoPorForma($entra->all(), $sai->all());
    }

    /**
     * Soma recebimentos e estornos de um caixa, incluindo formas que só
     * tiveram estorno (ex.: cartão de venda recebida em caixa anterior).
     *
     * @param  array<string, int|numeric-string>  $recebimentos
     * @param  array<string, int|numeric-string>  $estornos
     * @return array<string, int>
     */
    public static function saldoLiquidoPorForma(array $recebimentos, array $estornos): array
    {
        $totais = [];
        foreach ($recebimentos as $forma => $valor) {
            $totais[$forma] = (int) $valor;
        }
        foreach ($estornos as $forma => $valor) {
            $totais[$forma] = ($totais[$forma] ?? 0) - (int) $valor;
        }

        return $totais;
    }

    /** Quanto deveria haver de dinheiro na gaveta. */
    public function dinheiroEsperado(): int
    {
        $soma = fn (string $tipo) => (int) $this->movimentos()->reorder()->where('tipo', $tipo)->where('forma', 'dinheiro')->sum('valor_centavos');

        return $this->saldo_inicial_centavos + $soma('recebimento') + $soma('suprimento') - $soma('sangria') - $soma('pagamento') - $soma('estorno');
    }
}
