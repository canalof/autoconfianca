<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAEmpresa;
use App\Support\Placa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Agendamento extends Model
{
    use Auditavel, PertenceAEmpresa;

    public const STATUS = ['agendado' => 'Agendado', 'confirmado' => 'Confirmado', 'chegou' => 'Chegou', 'faltou' => 'Não veio', 'cancelado' => 'Cancelado', 'proposto' => 'Proposto ao cliente'];

    protected $fillable = ['cliente_id', 'veiculo_id', 'ordem_servico_id', 'user_id', 'nome', 'telefone', 'placa', 'inicio', 'duracao_minutos', 'servico', 'status', 'lembrete_enviado_em', 'observacoes'];

    protected function casts(): array
    {
        return ['inicio' => 'datetime', 'lembrete_enviado_em' => 'datetime'];
    }

    public function setPlacaAttribute($v): void
    {
        $this->attributes['placa'] = Placa::normalizar($v) ?: null;
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    public function veiculo(): BelongsTo
    {
        return $this->belongsTo(Veiculo::class)->withTrashed();
    }

    /** Dados de contato para achar o mesmo cliente: cadastro, placa (antiga/Mercosul) ou final do telefone. */
    public static function chaveContato(?int $clienteId, ?string $placa, ?string $telefone): array
    {
        $fone = substr(preg_replace('/\D/', '', (string) $telefone), -8);
        $placa = Placa::normalizar($placa);

        return [
            'cliente' => $clienteId ?: null,
            'placas' => $placa !== '' ? Placa::equivalentes($placa) : [],
            'fone' => strlen($fone) === 8 ? $fone : null,
        ];
    }

    public static function mesmoContato(array $a, array $b): bool
    {
        return ($a['cliente'] && (int) $a['cliente'] === (int) $b['cliente'])
            || array_intersect($a['placas'], $b['placas']) !== []
            || ($a['fone'] && $a['fone'] === $b['fone']);
    }

    /** Mesmo cliente no mesmo dia: contato igual ou o mesmo nome completo. */
    public function pareceMesmo(self $outro): bool
    {
        $nome = fn ($n) => mb_strtolower(preg_replace('/\s+/', ' ', trim(\Illuminate\Support\Str::ascii((string) $n))));

        return static::mesmoContato($this->contato(), $outro->contato())
            || ($nome($this->nome) !== '' && str_contains($nome($this->nome), ' ') && $nome($this->nome) === $nome($outro->nome));
    }

    public function contato(): array
    {
        return static::chaveContato($this->cliente_id, $this->placa ?: $this->veiculo?->placa, $this->telefone ?: ($this->cliente?->whatsapp ?: $this->cliente?->telefone));
    }

    /** Horários ainda valendo (não cancelados nem faltas) a partir de hoje. */
    public function scopeValendo($q)
    {
        return $q->whereNotIn('status', ['cancelado', 'faltou']);
    }

    public function statusCor(): string
    {
        return match ($this->status) {
            'confirmado' => 'border-l-ok',
            'chegou' => 'border-l-placa',
            'faltou', 'cancelado' => 'border-l-erro opacity-60',
            default => 'border-l-sinal',
        };
    }

    public function linkWhatsapp(string $texto): ?string
    {
        $n = preg_replace('/\D/', '', (string) ($this->telefone ?: $this->cliente?->whatsapp ?: $this->cliente?->telefone));
        if (strlen($n) < 10) {
            return null;
        }

        return 'https://wa.me/'.(strlen($n) <= 11 ? '55'.$n : $n).'?text='.rawurlencode($texto);
    }
}
