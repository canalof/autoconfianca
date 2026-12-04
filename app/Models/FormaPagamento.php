<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Forma de pagamento cadastrada pela oficina (ex.: "Mercado Pago = Visa (Crédito)", "Garantia"). */
class FormaPagamento extends Model
{
    use Auditavel, PertenceAEmpresa;

    protected $table = 'formas_pagamento';

    public const TIPOS = [
        'dinheiro' => 'Dinheiro (entra no caixa)',
        'pix' => 'Pix',
        'debito' => 'Cartão de débito',
        'credito' => 'Cartão de crédito',
        'transferencia' => 'Transferência',
        'boleto' => 'Boleto (conta a receber)',
        'prazo' => 'A prazo / faturado (conta a receber)',
        'aberto' => 'Pagamento em aberto (conta a receber)',
        'abatimento' => 'Sem entrada de dinheiro (desconto, garantia, uso interno)',
    ];

    protected $fillable = ['nome', 'tipo', 'dias_para_receber', 'parcelas_mensais', 'ativo', 'ordem'];

    protected function casts(): array
    {
        return ['dias_para_receber' => 'integer', 'parcelas_mensais' => 'boolean', 'ativo' => 'boolean', 'ordem' => 'integer'];
    }

    /** @return Collection<int, self> */
    public static function ativas(): Collection
    {
        return self::where('ativo', true)->orderBy('ordem')->orderBy('nome')->get();
    }

    public function aceitaParcelas(): bool
    {
        return in_array($this->tipo, ['credito', 'boleto', 'prazo'], true);
    }

    public function viraContaAReceber(): bool
    {
        return in_array($this->tipo, ['boleto', 'prazo', 'aberto'], true)
            || (in_array($this->tipo, ['debito', 'credito'], true) && $this->dias_para_receber > 0);
    }
}
