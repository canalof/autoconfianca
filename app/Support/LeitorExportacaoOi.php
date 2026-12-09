<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;
use RuntimeException;

/**
 * Exportação do Oficina Inteligente ("ExportacaoCliente_24.xls" etc.): apesar do .xls, é uma
 * página HTML com uma tabela. Lê a maior tabela e devolve as linhas com o cabeçalho como chave.
 * Tira o apóstrofo que o sistema antigo põe na frente de alguns valores ("'1/3").
 */
class LeitorExportacaoOi
{
    /** @return \Generator<int, array<string, string>> */
    public static function linhas(string $arquivo): \Generator
    {
        $html = @file_get_contents($arquivo);
        if ($html === false) {
            throw new RuntimeException("Não consegui abrir {$arquivo}.");
        }
        if (! str_contains(substr($html, 0, 4000), '<')) {
            throw new RuntimeException(basename($arquivo).' não parece uma exportação do Oficina Inteligente (esperava HTML).');
        }
        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $maior = null;
        $maiorN = -1;
        foreach ($dom->getElementsByTagName('table') as $t) {
            $n = (new DOMXPath($dom))->query('.//tr', $t)->length;
            if ($n > $maiorN) {
                [$maior, $maiorN] = [$t, $n];
            }
        }
        if (! $maior) {
            return;
        }
        $cabecalho = null;
        foreach ((new DOMXPath($dom))->query('.//tr', $maior) as $tr) {
            $celulas = [];
            foreach ($tr->childNodes as $c) {
                if (in_array($c->nodeName, ['td', 'th'], true)) {
                    $celulas[] = self::limpar($c->textContent);
                }
            }
            if ($cabecalho === null) {
                $cabecalho = $celulas;

                continue;
            }
            if (array_filter($celulas, fn ($v) => $v !== '') === []) {
                continue;
            }
            $linha = [];
            foreach ($cabecalho as $i => $nome) {
                $linha[$nome] = $celulas[$i] ?? '';
            }
            yield $linha;
        }
    }

    private static function limpar(string $v): string
    {
        $v = trim(str_replace("\u{00A0}", ' ', $v));

        return str_starts_with($v, "'") ? ltrim(substr($v, 1)) : $v;
    }
}
