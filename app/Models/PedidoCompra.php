<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PedidoCompra extends Model
{
    use Auditavel, PertenceAEmpresa;

    protected $table = 'pedidos_compra';

    public const STATUS = ['rascunho' => 'Montando', 'enviado' => 'Enviado ao fornecedor', 'recebido' => 'Recebido', 'cancelado' => 'Cancelado'];

    protected $fillable = ['numero', 'fornecedor_id', 'user_id', 'status', 'observacoes', 'total_centavos', 'enviado_em', 'recebido_em'];

    protected function casts(): array
    {
        return ['enviado_em' => 'datetime', 'recebido_em' => 'datetime', 'total_centavos' => 'integer'];
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function itens(): HasMany
    {
        return $this->hasMany(PedidoCompraItem::class)->orderBy('id');
    }

    public function numeroFormatado(): string
    {
        return str_pad((string) $this->numero, 4, '0', STR_PAD_LEFT);
    }

    public function editavel(): bool
    {
        return in_array($this->status, ['rascunho', 'enviado'], true);
    }

    public function recalcular(): void
    {
        $this->total_centavos = (int) $this->itens()->get()->sum(fn ($i) => (int) round((float) $i->quantidade * $i->custo_centavos));
        $this->save();
    }

    public static function proximoNumero(): int
    {
        return ((int) static::max('numero')) + 1;
    }

    public function cor(): string
    {
        return match ($this->status) {
            'recebido' => 'border-[#b7dcc6] bg-[#e6f4ec] text-ok',
            'enviado' => 'border-[#c4d3f0] bg-marca-claro text-marca',
            'cancelado' => 'border-[#ecc3bf] bg-[#fcecea] text-erro',
            default => 'border-[#f0d58a] bg-[#fff3d6] text-[#a35d00]',
        };
    }
}
