<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAEmpresa;
use App\Models\Concerns\SeparadoPorArea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContaReceber extends Model
{
    use Auditavel, PertenceAEmpresa, SeparadoPorArea;

    protected $table = 'contas_receber';

    protected $fillable = ['cliente_id', 'ordem_servico_id', 'categoria', 'descricao', 'parcela', 'grupo', 'tipo_documento', 'documento', 'emitido_em', 'codigo_barras', 'observacao', 'valor_centavos', 'vencimento', 'forma', 'forma_pagamento_id', 'status', 'recebido_em', 'forma_recebida', 'area', 'reserva_id'];

    protected function casts(): array
    {
        return ['emitido_em' => 'date', 'vencimento' => 'date', 'recebido_em' => 'datetime', 'valor_centavos' => 'integer'];
    }

    public const TIPOS_DOCUMENTO = ['os' => 'Ordem de serviço', 'boleto' => 'Boleto', 'cheque' => 'Cheque', 'promissoria' => 'Nota promissória', 'carne' => 'Carnê', 'cartao' => 'Cartão', 'duplicata' => 'Duplicata', 'acordo' => 'Acordo', 'outros' => 'Outros'];

    /** Plano de contas das entradas (a locadora usa "locacao", que tem tela própria). */
    public const CATEGORIAS = ['servicos' => 'Serviços e peças (OS)', 'pecas' => 'Venda de peças', 'acordo' => 'Acordo / renegociação', 'outros' => 'Outras receitas'];

    /** Parcelas do mesmo lançamento (ela mesma, se foi lançada sozinha). */
    public function parcelasDoGrupo(): \Illuminate\Support\Collection
    {
        return $this->grupo
            ? static::where('grupo', $this->grupo)->orderBy('vencimento')->orderBy('id')->get()
            : collect([$this]);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    public function ordemServico(): BelongsTo
    {
        return $this->belongsTo(OrdemServico::class);
    }

    public function vencida(): bool
    {
        return $this->status === 'aberta' && $this->vencimento->lt(today());
    }

    public function formaPagamento(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(FormaPagamento::class);
    }

    /** Nome da forma como a oficina cadastrou (ou o nome padrão). */
    public function nomeForma(): string
    {
        return $this->formaPagamento?->nome ?? (\App\Services\Financeiro\Financeiro::FORMAS[$this->forma] ?? (string) $this->forma);
    }
}
