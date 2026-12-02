<?php

namespace App\Support;

class Telefone
{
    /** "19994827163" → "(19) 99482-7163". Texto que não é telefone brasileiro volta como veio. */
    public static function formatar(?string $valor): string
    {
        $valor = trim((string) $valor);
        $d = preg_replace('/\D/', '', $valor);
        if (strlen($d) > 11 && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }

        return match (strlen($d)) {
            11 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7)),
            10 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6)),
            default => $valor,
        };
    }
}
