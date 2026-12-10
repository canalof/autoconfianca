<?php

namespace App\Services\Financeiro;

use App\Models\ContaBancaria;
use App\Models\ContaReceber;
use App\Models\Empresa;
use App\Models\MensagemWhatsapp;
use App\Services\WhatsApp\WhatsApp;
use App\Support\Dinheiro;
use App\Support\Placa;

/**
 * Cobrança do que ficou a receber (pagamento em aberto, a prazo, boleto, lançamento manual).
 * Cartão que a maquininha paga depois e abatimento não são cobrados: o cliente já pagou.
 * Automático (opção da oficina, empresas.cobranca_whatsapp): no dia do vencimento e 3 dias depois, uma vez cada,
 * só para cliente que aceita WhatsApp. Manual: botão "Cobrar pelo WhatsApp" na conta.
 */
class Cobranca
{
    public const DIAS_DEPOIS = 3;

    private const NAO_COBRAR = ['debito', 'credito', 'abatimento'];

    public static function cobravel(ContaReceber $c): bool
    {
        return $c->status === 'aberta' && $c->cliente_id && ! in_array($c->forma, self::NAO_COBRAR, true)
            && ! in_array($c->formaPagamento?->tipo, self::NAO_COBRAR, true);
    }

    public static function texto(ContaReceber $c, Empresa $empresa): string
    {
        $nome = $c->cliente ? explode(' ', trim($c->cliente->nome))[0] : '';
        $ref = '';
        if ($os = $c->ordemServico) {
            $placa = $os->placaMostrar();
            $ref = ' referente à OS '.$os->numeroFormatado().($placa ? ' ('.Placa::formatar($placa).')' : '');
        } elseif ($c->descricao) {
            $ref = ' referente a '.mb_substr($c->descricao, 0, 80);
        }
        $quando = $c->vencimento->isToday() ? 'que vence hoje'
            : ($c->vencimento->isPast() ? 'que venceu em '.$c->vencimento->format('d/m') : 'com vencimento em '.$c->vencimento->format('d/m'));
        $texto = 'Olá'.($nome ? ', '.$nome : '').'! Aqui é da '.$empresa->nome_fantasia.'. Passando para lembrar do pagamento de '
            .Dinheiro::formatar($c->valor_centavos).$ref.', '.$quando.'.';
        if ($pix = self::pix($empresa)) {
            $texto .= ' Pode pagar pelo Pix: '.$pix.'.';
        }

        return $texto.' Se já pagou, pode desconsiderar. Qualquer dúvida, é só responder.';
    }

    /** Chave Pix da primeira conta bancária ativa com chave (módulo Bancos ligado). */
    private static function pix(Empresa $empresa): ?string
    {
        if (! $empresa->temModulo('bancos')) {
            return null;
        }
        $conta = ContaBancaria::where('ativa', true)->whereNotNull('pix_chave')->orderBy('id')->first();

        return $conta?->pix_chave ? $conta->pix_chave.($conta->pix_recebedor ? ' ('.$conta->pix_recebedor.')' : '') : null;
    }

    /** Envio automático do dia (chamado pelo torque:lembretes, já com a empresa fixada). */
    public function executar(Empresa $empresa, WhatsApp $whatsapp): int
    {
        if (! $empresa->cobranca_whatsapp) {
            return 0;
        }
        $enviados = 0;
        $contas = ContaReceber::with(['cliente', 'ordemServico.veiculo', 'formaPagamento'])->where('status', 'aberta')
            ->where(fn ($q) => $q->whereDate('vencimento', today())->orWhereDate('vencimento', today()->subDays(self::DIAS_DEPOIS)))
            ->limit(200)->get();
        foreach ($contas as $c) {
            if (! self::cobravel($c) || ! $c->cliente->aceita_whatsapp) {
                continue;
            }
            $tipo = $c->vencimento->isToday() ? 'cobranca_vencimento' : 'cobranca_atraso';
            if (MensagemWhatsapp::where('tipo', $tipo)->where('referencia_id', $c->id)->exists()) {
                continue;
            }
            if ($whatsapp->enviar($empresa, $c->cliente->whatsapp ?: $c->cliente->telefone, self::texto($c, $empresa), $tipo, $c->id)) {
                $enviados++;
            }
        }

        return $enviados;
    }
}
