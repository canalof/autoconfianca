<?php

namespace App\Services\Os;

use App\Models\Empresa;
use App\Models\OrdemServico;
use App\Services\WhatsApp\WhatsApp;
use App\Support\StatusOs;
use Illuminate\Support\Collection;

/**
 * Pós-venda: alguns dias depois da entrega, pergunta ao cliente como ficou o carro.
 * Sai sozinho com o WhatsApp automático (junto com os lembretes das 9h); sem ele, a equipe envia pela lista.
 */
class PosVenda
{
    /** Entregas que já passaram do prazo e ainda não receberam a mensagem (até 7 dias de atraso). */
    public static function pendentes(Empresa $empresa): Collection
    {
        $dias = (int) $empresa->posvenda_dias;
        if ($dias <= 0) {
            return collect();
        }

        return OrdemServico::with(['cliente', 'veiculo'])
            ->where('status', StatusOs::Entregue->value)->whereNull('posvenda_enviado_em')->whereNotNull('cliente_id')
            ->whereBetween('entregue_em', [today()->subDays($dias + 7), today()->subDays($dias)->endOfDay()])
            ->whereHas('cliente', fn ($c) => $c->where('aceita_whatsapp', true))
            ->orderBy('entregue_em')->get()
            ->filter(fn ($os) => WhatsApp::numero($os->cliente->whatsapp ?: $os->cliente->telefone));
    }

    public static function mensagem(OrdemServico $os, Empresa $empresa): string
    {
        $nome = explode(' ', trim((string) $os->cliente?->nome))[0];
        $carro = $os->veiculo->exists ? 'o '.($os->veiculo->modelo ?: 'carro') : 'a peça que levou';

        $texto = 'Olá, '.$nome.'! Aqui é da '.$empresa->nome_fantasia.'. Passando para saber: como ficou '.$carro.' depois do serviço? '
            .'Se notar qualquer coisa diferente, é só responder esta mensagem. Obrigado pela confiança!';
        if ($link = trim((string) $empresa->link_avaliacao)) {
            $texto .= "\n\nSe puder, deixe sua avaliação no Google. Leva um minuto e ajuda muito a oficina: ".$link;
        }

        return $texto;
    }

    /** Envio automático. Retorna quantas mensagens saíram. */
    public function executar(Empresa $empresa, WhatsApp $whatsapp): int
    {
        if (! $whatsapp->disponivel($empresa)) {
            return 0;
        }
        $n = 0;
        foreach (self::pendentes($empresa) as $os) {
            if ($whatsapp->enviar($empresa, $os->cliente->whatsapp ?: $os->cliente->telefone, self::mensagem($os, $empresa), 'pos_venda', $os->id)) {
                $os->forceFill(['posvenda_enviado_em' => now()])->saveQuietly();
                $n++;
            }
        }

        return $n;
    }
}
