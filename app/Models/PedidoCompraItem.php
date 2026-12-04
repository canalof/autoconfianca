<?php

namespace App\Models;

use App\Models\Concerns\PertenceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PedidoCompraItem extends Model
{
    use PertenceAEmpresa;

    protected $table = 'pedido_compra_itens';

    protected $fillable = ['pedido_compra_id', 'produto_id', 'quantidade', 'custo_centavos'];

    protected function casts(): array
    {
        return ['quantidade' => 'decimal:3', 'custo_centavos' => 'integer'];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class)->withTrashed();
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoCompra::class, 'pedido_compra_id');
    }
}
