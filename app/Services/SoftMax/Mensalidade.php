<?php

namespace App\Services\SoftMax;

use App\Models\Empresa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mensalidade do sistema cobrada pela SoftMax: faturas em aberto com Pix,
 * aviso na tela perto do vencimento e "Já paguei". A baixa é feita na SoftMax.
 * Se a SoftMax não responder, o sistema segue normal, só sem o aviso.
 */
class Mensalidade
{
    private const CACHE = 'softmax:mensalidade';

    public static function ligada(): bool
    {
        return filled(config('softmax.token')) && filled(config('softmax.url'));
    }

    public static function empresaId(): ?int
    {
        $configurada = config('softmax.empresa_id');

        if (filled($configurada)) {
            return (int) $configurada;
        }

        return Cache::remember('softmax:empresa', 3600, fn () => Empresa::query()->orderBy('id')->value('id'));
    }

    /** Só o dono da empresa titular vê a mensalidade. */
    public static function podeVer(?User $user): bool
    {
        return $user !== null
            && self::ligada()
            && (int) $user->empresa_id === self::empresaId()
            && $user->can('empresa.configurar');
    }

    /** @return array<string, mixed>|null */
    public static function situacao(bool $atualizar = false): ?array
    {
        if (! self::ligada()) {
            return null;
        }

        if ($atualizar) {
            Cache::forget(self::CACHE);
        }

        $dados = Cache::get(self::CACHE);

        if ($dados === null) {
            $dados = self::buscar();
            Cache::put(self::CACHE, $dados, now()->addMinutes(isset($dados['erro']) ? 10 : 30));
        }

        return isset($dados['erro']) ? null : $dados;
    }

    /** Fatura que pede aviso na tela (vence logo ou já venceu). */
    public static function aviso(): ?array
    {
        $dados = self::situacao();

        foreach ($dados['abertas'] ?? [] as $fatura) {
            if (($fatura['situacao'] ?? '') !== 'aberta' && empty($fatura['atrasada'])) {
                continue;
            }

            $vencimento = CarbonImmutable::parse($fatura['vencimento'])->startOfDay();
            $dias = (int) today()->diffInDays($vencimento, false);

            if ($dias <= (int) config('softmax.avisar_dias_antes', 5)) {
                return ['fatura' => $fatura, 'dias' => $dias, 'vencimento' => $vencimento];
            }
        }

        return null;
    }

    public static function informar(int $faturaId): bool
    {
        if (! self::ligada()) {
            return false;
        }

        try {
            $resposta = self::http()->post(self::endereco(), ['acao' => 'informar', 'fatura_id' => $faturaId]);
            $ok = $resposta->successful() && $resposta->json('ok') === true;
        } catch (Throwable $e) {
            Log::warning('SoftMax: falha ao informar pagamento', ['erro' => $e->getMessage()]);
            $ok = false;
        }

        Cache::forget(self::CACHE);

        return $ok;
    }

    /** @return array<string, mixed> */
    private static function buscar(): array
    {
        try {
            $resposta = self::http()->get(self::endereco());

            if ($resposta->successful() && $resposta->json('ok') === true) {
                return $resposta->json();
            }

            Log::warning('SoftMax: resposta inesperada da mensalidade', ['status' => $resposta->status()]);
        } catch (Throwable $e) {
            Log::warning('SoftMax: mensalidade indisponível', ['erro' => $e->getMessage()]);
        }

        return ['erro' => true];
    }

    private static function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withToken((string) config('softmax.token'))->acceptJson()->timeout(4)->connectTimeout(3);
    }

    private static function endereco(): string
    {
        return config('softmax.url').'/api/mensalidade.php';
    }

    public static function reais(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}
