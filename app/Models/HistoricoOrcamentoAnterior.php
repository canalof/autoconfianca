<?php

namespace App\Models;

use App\Models\Concerns\PertenceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Orçamento do sistema anterior (Oficina Inteligente), importado só para consulta. */
class HistoricoOrcamentoAnterior extends Model
{
    use PertenceAEmpresa;

    protected $table = 'historico_orcamentos_anteriores';

    protected $fillable = ['cliente_id', 'veiculo_id', 'numero', 'data', 'status', 'cliente_nome', 'placa', 'veiculo', 'responsavel', 'observacao', 'finalizado_em', 'total_centavos', 'itens'];

    protected function casts(): array
    {
        return ['data' => 'date', 'finalizado_em' => 'date', 'itens' => 'array'];
    }
}
