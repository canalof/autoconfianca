<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Leitor simples de .xlsx (primeira aba), sem dependências: o arquivo é um zip com XML.
 * Devolve linhas como arrays associativos pelo cabeçalho da linha $linhaCabecalho (1 = primeira).
 * Datas do Excel vêm como número de série; use LeitorXlsx::data() para converter.
 */
class LeitorXlsx
{
    /** @return iterable<int, array<string, string|null>> */
    public static function linhas(string $arquivo, int $linhaCabecalho = 1, ?string $nomeAba = null): iterable
    {
        $zip = new ZipArchive;
        if ($zip->open($arquivo) !== true) {
            throw new RuntimeException("Não consegui abrir {$arquivo}. Ele precisa estar no formato .xlsx (abra no Excel ou LibreOffice e salve como .xlsx).");
        }
        $textos = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sst = simplexml_load_string($xml);
            foreach ($sst->si as $si) {
                $textos[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }
        $aba = $nomeAba !== null ? self::abaPorNome($zip, $nomeAba) : self::primeiraAba($zip);
        if ($aba === null) {
            $zip->close();

            return;
        }
        $xml = $zip->getFromName($aba);
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException("A planilha {$arquivo} não tem abas.");
        }
        $sheet = simplexml_load_string($xml);
        $cab = null;
        foreach ($sheet->sheetData->row as $row) {
            $n = (int) $row['r'];
            $valores = [];
            foreach ($row->c as $c) {
                $col = self::coluna(preg_replace('/\d+/', '', (string) $c['r']));
                $t = (string) $c['t'];
                $v = match ($t) {
                    's' => $textos[(int) $c->v] ?? null,
                    'inlineStr' => (string) $c->is->t,
                    default => isset($c->v) ? (string) $c->v : null,
                };
                $valores[$col] = $v === null ? null : trim($v);
            }
            if ($n < $linhaCabecalho) {
                continue;
            }
            if ($n === $linhaCabecalho) {
                $cab = $valores;

                continue;
            }
            if ($cab === null || ! array_filter($valores, fn ($v) => $v !== null && $v !== '')) {
                continue;
            }
            $linha = [];
            foreach ($cab as $i => $nome) {
                $linha[(string) $nome] = $valores[$i] ?? null;
            }
            yield $n => $linha;
        }
    }

    /** Nomes das abas, na ordem. @return list<string> */
    public static function abas(string $arquivo): array
    {
        $zip = new ZipArchive;
        if ($zip->open($arquivo) !== true) {
            throw new RuntimeException("Não consegui abrir {$arquivo}.");
        }
        $wb = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $zip->close();
        $nomes = [];
        foreach ($wb?->sheets->sheet ?? [] as $s) {
            $nomes[] = (string) $s['name'];
        }

        return $nomes;
    }

    /**
     * Aba inteira como grade (linha => [coluna => valor]), para planilhas com vários blocos
     * lado a lado. Linhas e colunas começam em 1. Células vazias não aparecem.
     *
     * @return array<int, array<int, string>>
     */
    public static function grade(string $arquivo, string $nomeAba): array
    {
        $zip = new ZipArchive;
        if ($zip->open($arquivo) !== true) {
            throw new RuntimeException("Não consegui abrir {$arquivo}.");
        }
        $textos = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach (simplexml_load_string($xml)->si as $si) {
                $textos[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }
        $aba = self::abaPorNome($zip, $nomeAba);
        $xml = $aba ? $zip->getFromName($aba) : false;
        $zip->close();
        if ($xml === false) {
            return [];
        }
        $grade = [];
        foreach (simplexml_load_string($xml)->sheetData->row as $row) {
            foreach ($row->c as $c) {
                $t = (string) $c['t'];
                $v = match ($t) {
                    's' => $textos[(int) $c->v] ?? null,
                    'inlineStr' => (string) $c->is->t,
                    default => isset($c->v) ? (string) $c->v : null,
                };
                if ($v === null || trim($v) === '') {
                    continue;
                }
                $ref = (string) $c['r'];
                $grade[(int) preg_replace('/\D/', '', $ref)][self::coluna(preg_replace('/\d+/', '', $ref)) + 1] = trim($v);
            }
        }
        ksort($grade);

        return $grade;
    }

    /** Número de série do Excel ou "dd/mm/aaaa" → "aaaa-mm-dd". */
    public static function data(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $v, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
            return substr($v, 0, 10);
        }
        if (is_numeric($v)) {
            return gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
        }

        return null;
    }

    /** Caminho da aba com esse nome, ou null se a planilha não tiver. */
    private static function abaPorNome(ZipArchive $zip, string $nome): ?string
    {
        $wb = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $rels = simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
        if (! $wb || ! $rels) {
            return null;
        }
        foreach ($wb->sheets->sheet as $s) {
            if (mb_strtolower((string) $s['name']) !== mb_strtolower($nome)) {
                continue;
            }
            $id = (string) $s->attributes('r', true)['id'];
            foreach ($rels->Relationship as $r) {
                if ((string) $r['Id'] === $id) {
                    return 'xl/'.ltrim(str_replace('/xl/', '', (string) $r['Target']), '/');
                }
            }
        }

        return null;
    }

    private static function primeiraAba(ZipArchive $zip): string
    {
        $wb = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $rels = simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
        if ($wb && $rels) {
            $id = (string) $wb->sheets->sheet[0]->attributes('r', true)['id'];
            foreach ($rels->Relationship as $r) {
                if ((string) $r['Id'] === $id) {
                    return 'xl/'.ltrim(str_replace('/xl/', '', (string) $r['Target']), '/');
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function coluna(string $letras): int
    {
        $n = 0;
        foreach (str_split($letras) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return $n - 1;
    }
}
