<?php

namespace App\Services\Importacao;

use App\Models\Categoria;
use App\Models\Produto;
use App\Support\Dinheiro;
use App\Support\LeitorXlsx;
use Illuminate\Support\Facades\DB;

/**
 * Importa a planilha de estoque da oficina (abas PNEU, FILTROS, ÓLEOS, PEÇAS, com blocos lado a lado).
 *
 * Cada bloco começa numa linha de cabeçalho (MARCA, MEDIDA, PEÇAS, LAMPÂDA...) e o título do bloco fica
 * acima dele ("FILTRO DE ÓLEO", "ÓLEO DE MOTOR", aro do pneu...). No óleo de motor, linha só com a marca
 * ("HAVOLINE") abre um grupo; nos blocos com coluna PRODUTO, linha só com texto ("SANGRIA") é título.
 *
 * Regras:
 * - Produto já cadastrado (mesma referência, código ou nome) recebe preço e custo da planilha e só
 *   completa campos vazios (marca, referência, aplicação, categoria). O nome não muda.
 * - Produto novo é criado com categoria, marca, referência, aplicação, preço, custo e unidade.
 * - Quantidade só entra quando o saldo atual é zero (primeiro acerto). "ok" na quantidade = tem, sem número:
 *   só recebe saldo com a opção $ok (ex.: 1 para testes). Saldo diferente de zero nunca é alterado aqui.
 * - Coluna "GUTO (30%)" é ignorada.
 */
class PlanilhaEstoque
{
    private const CABECALHOS = ['MARCA', 'MEDIDA', 'PEÇAS', 'PECAS', 'LAMPÂDA', 'LAMPADA'];

    /** Seções cujo nome sozinho não diz o que é o produto. */
    private const NOME_SECAO = ['SANGRIA' => 'FLUIDO DE FREIO'];

    /** Marca do óleo: a do grupo ("HAVOLINE") quando o nome começa por ela ("HAV."), senão a primeira palavra. */
    private static function marcaDoOleo(string $nome, ?string $grupo): ?string
    {
        $primeira = strtok(trim($nome), ' .') ?: null;
        if ($grupo && $primeira && str_starts_with(mb_strtoupper($grupo), mb_strtoupper(mb_substr($primeira, 0, 3)))) {
            return $grupo;
        }

        return $primeira;
    }

    /** @return list<array<string, mixed>> */
    public static function ler(string $arquivo): array
    {
        $itens = [];
        foreach (LeitorXlsx::abas($arquivo) as $aba) {
            $grade = LeitorXlsx::grade($arquivo, $aba);
            $itens = array_merge($itens, self::lerAba($aba, $grade));
        }

        return $itens;
    }

    /** @param array<int, array<int, string>> $grade */
    private static function lerAba(string $aba, array $grade): array
    {
        $up = fn ($v) => mb_strtoupper(trim((string) $v));
        $tipoAba = match (true) {
            str_contains($up($aba), 'PNEU') => 'pneu',
            str_contains($up($aba), 'FILTRO') => 'filtro',
            str_contains($up($aba), 'LEO') => 'oleo',
            default => 'peca',
        };

        // Blocos: [linha do cabeçalho, coluna inicial, mapa papel => coluna, título]
        $blocos = [];
        foreach ($grade as $l => $cels) {
            foreach ($cels as $c => $v) {
                if (! in_array($up($v), self::CABECALHOS, true)) {
                    continue;
                }
                // Mesmo cabeçalho (ex.: MARCA) dentro de um bloco já mapeado nesta linha: ignora.
                foreach ($blocos as $b) {
                    if ($b['linha'] === $l && $c > $b['col'] && $c <= $b['fim']) {
                        continue 2;
                    }
                }
                $mapa = [];
                $fim = $c;
                for ($k = $c; isset($cels[$k]); $k++) {
                    $nome = $up($cels[$k]);
                    $papel = match (true) {
                        in_array($nome, ['MARCA'], true) => 'marca',
                        $nome === 'MEDIDA' => 'medida',
                        str_starts_with($nome, 'REFER') => 'referencia',
                        in_array($nome, ['PRODUTO', 'PEÇAS', 'PECAS', 'LAMPÂDA', 'LAMPADA'], true) => 'produto',
                        in_array($nome, ['VEICULO', 'VEÍCULO', 'CARRO'], true) => 'aplicacao',
                        str_starts_with($nome, 'VEND') => 'venda',
                        in_array($nome, ['CUSTO', 'PAGOU'], true) => 'custo',
                        str_starts_with($nome, 'QUANT') => 'quantidade',
                        default => null,
                    };
                    if ($papel && ! isset($mapa[$papel])) {
                        $mapa[$papel] = $k;
                    }
                    $fim = $k;
                }
                // Título: primeiro texto acima, na coluna do bloco (ou uma à esquerda/direita).
                $titulo = null;
                for ($x = $l - 1; $x >= max(1, $l - 4) && $titulo === null; $x--) {
                    foreach ([$c, $c - 1, $c + 1] as $cc) {
                        if (isset($grade[$x][$cc]) && ! in_array($up($grade[$x][$cc]), self::CABECALHOS, true)) {
                            $titulo = trim($grade[$x][$cc]);
                            break;
                        }
                    }
                }
                $blocos[] = ['linha' => $l, 'col' => $c, 'fim' => $fim, 'mapa' => $mapa, 'titulo' => $titulo];
            }
        }

        $itens = [];
        foreach ($blocos as $i => $b) {
            // O bloco termina na próxima linha de cabeçalho que começa na mesma coluna.
            $ate = PHP_INT_MAX;
            foreach ($blocos as $j => $o) {
                if ($j !== $i && $o['linha'] > $b['linha'] && abs($o['col'] - $b['col']) <= 1) {
                    $ate = min($ate, $o['linha']);
                }
            }
            $grupo = null;
            $secao = $b['titulo'];
            foreach ($grade as $l => $cels) {
                if ($l <= $b['linha'] || $l >= $ate) {
                    continue;
                }
                $val = fn (string $papel) => isset($b['mapa'][$papel]) ? trim((string) ($cels[$b['mapa'][$papel]] ?? '')) : '';
                $doBloco = array_filter($cels, fn ($v, $c) => $c >= $b['col'] && $c <= $b['fim'], ARRAY_FILTER_USE_BOTH);
                if (! $doBloco) {
                    continue;
                }
                $soPrimeira = count($doBloco) === 1 && isset($doBloco[$b['col']]);
                if ($soPrimeira) {
                    $texto = trim($doBloco[$b['col']]);
                    // Óleo de motor: "HAVOLINE" (sem número) abre grupo de marca; "IPI. 5W40" é produto sem preço.
                    if ($tipoAba === 'oleo' && ! isset($b['mapa']['produto'])) {
                        if (! preg_match('/\d/', $texto)) {
                            $grupo = $texto;

                            continue;
                        }
                    } elseif ($tipoAba !== 'peca' && $tipoAba !== 'filtro') {
                        $secao = $texto;

                        continue;
                    }
                }

                $marca = $val('marca');
                $produto = $val('produto');
                $referencia = $val('referencia');
                $medida = $val('medida');
                $secaoTxt = $secao ? mb_strtoupper($secao) : null;

                [$nome, $marcaFinal, $categoria, $unidade] = match (true) {
                    $tipoAba === 'pneu' => ['PNEU '.$medida.' '.$marca, $marca, 'Pneus', 'UN'],
                    $tipoAba === 'filtro' => [trim(($secaoTxt ?? 'FILTRO').' '.$marca.' '.$referencia), $marca, self::titulo($secao ?? 'Filtros'), 'UN'],
                    $tipoAba === 'oleo' && ! isset($b['mapa']['produto']) => ['ÓLEO MOTOR '.$marca, self::marcaDoOleo($marca, $grupo), 'Óleos de motor', 'L'],
                    $tipoAba === 'oleo' => [trim(($produto ?: (self::NOME_SECAO[$secaoTxt] ?? $secaoTxt ?? '')).' '.$marca), $marca, self::titulo(self::NOME_SECAO[$secaoTxt] ?? $secao ?? 'Fluidos'), 'UN'],
                    default => [$produto, null, self::titulo(str_starts_with($up($cels[$b['col']] ?? '') ?: $up($grade[$b['linha']][$b['col']] ?? ''), 'LAMP') ? 'Lâmpadas' : ($b['titulo'] ?? 'Peças')), 'UN'],
                };
                $nome = trim(preg_replace('/\s+/', ' ', (string) $nome));
                if ($nome === '' || ($tipoAba === 'pneu' && ($medida === '' || $marca === ''))) {
                    continue;
                }
                $qtd = $val('quantidade');
                $aplicacao = $val('aplicacao');
                $itens[] = [
                    'aba' => $aba, 'linha' => $l, 'nome' => mb_substr($nome, 0, 150),
                    'marca' => $marcaFinal ? mb_substr(trim($marcaFinal), 0, 60) : null,
                    'referencia' => $referencia !== '' ? mb_substr($referencia, 0, 60) : null,
                    'aplicacao' => $aplicacao !== '' && ! in_array(mb_strtoupper($aplicacao), ['TDS', 'TODOS'], true) ? mb_substr($aplicacao, 0, 190) : null,
                    'categoria' => $categoria,
                    'unidade' => $unidade,
                    'preco' => self::valor($val('venda')),
                    'custo' => self::valor($val('custo')),
                    'quantidade' => is_numeric(str_replace(',', '.', $qtd)) ? (float) str_replace(',', '.', $qtd) : null,
                    'tem' => mb_strtolower($qtd) === 'ok',
                ];
            }
        }

        return $itens;
    }

    /**
     * Aplica na oficina atual (Tenant). Devolve o resumo.
     *
     * @return array{criados:int, atualizados:int, com_saldo:int, saldo_mantido:list<string>, sem_preco:int, itens:list<array>}
     */
    public static function aplicar(array $itens, ?float $ok = null, string $origem = 'Planilha de estoque'): array
    {
        $r = ['criados' => 0, 'atualizados' => 0, 'com_saldo' => 0, 'saldo_mantido' => [], 'sem_preco' => 0, 'itens' => []];
        $chave = fn (?string $v) => $v === null ? '' : preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(\Illuminate\Support\Str::ascii($v)));

        $produtos = Produto::query()->get(['id', 'nome', 'codigo', 'referencia_fabricante', 'marca', 'aplicacao', 'categoria_id', 'estoque', 'unidade']);
        $porRef = [];
        $porNome = [];
        foreach ($produtos as $p) {
            foreach ([$p->referencia_fabricante, $p->codigo] as $ref) {
                if (($k = $chave($ref)) !== '' && strlen($k) >= 4) {
                    $porRef[$k] ??= $p;
                }
            }
            $porNome[$chave($p->nome)] ??= $p;
        }
        $categorias = [];

        DB::transaction(function () use ($itens, $ok, $origem, &$r, $chave, &$porRef, &$porNome, &$categorias) {
            foreach ($itens as $it) {
                $catId = $categorias[$it['categoria']] ??= Categoria::firstOrCreate(['nome' => $it['categoria']], ['ativo' => true])->id;
                $p = ($it['referencia'] && strlen($chave($it['referencia'])) >= 4 ? ($porRef[$chave($it['referencia'])] ?? null) : null)
                    ?? ($porNome[$chave($it['nome'])] ?? null);

                $dados = array_filter([
                    'preco_centavos' => $it['preco'],
                    'custo_centavos' => $it['custo'],
                ], fn ($v) => $v !== null);
                if ($it['preco'] === null) {
                    $r['sem_preco']++;
                }

                if ($p) {
                    $p = Produto::find($p->id);
                    // Mesma peça repetida na planilha para outro carro: junta a aplicação.
                    if ($it['aplicacao'] && filled($p->aplicacao) && ! str_contains(mb_strtoupper($p->aplicacao), mb_strtoupper($it['aplicacao']))) {
                        $dados['aplicacao'] = mb_substr($p->aplicacao.', '.$it['aplicacao'], 0, 190);
                    }
                    foreach (['marca' => $it['marca'], 'referencia_fabricante' => $it['referencia'], 'aplicacao' => $it['aplicacao']] as $campo => $v) {
                        if ($v !== null && blank($p->{$campo})) {
                            $dados[$campo] = $v;
                        }
                    }
                    if (! $p->categoria_id) {
                        $dados['categoria_id'] = $catId;
                    }
                    $p->update($dados);
                    $r['atualizados']++;
                    $acao = 'atualizado';
                } else {
                    $p = Produto::create($dados + ['nome' => $it['nome'], 'marca' => $it['marca'], 'referencia_fabricante' => $it['referencia'],
                        'aplicacao' => $it['aplicacao'], 'categoria_id' => $catId, 'unidade' => $it['unidade'], 'ativo' => true]);
                    $r['criados']++;
                    $acao = 'criado';
                    if ($it['referencia'] && strlen($chave($it['referencia'])) >= 4) {
                        $porRef[$chave($it['referencia'])] = $p;
                    }
                    $porNome[$chave($it['nome'])] = $p;
                }

                $qtd = $it['quantidade'] ?? ($it['tem'] && $ok ? $ok : null);
                if ($qtd !== null && $qtd > 0) {
                    if ((float) $p->fresh()->estoque === 0.0) {
                        $p->movimentar($qtd, 'entrada', 'ajuste', null, $it['custo'], $origem);
                        $r['com_saldo']++;
                    } else {
                        $r['saldo_mantido'][] = $p->nome.' (sistema '.Produto::formatarQtd((float) $p->fresh()->estoque).', planilha '.Produto::formatarQtd($qtd).')';
                    }
                }
                $r['itens'][] = $it + ['acao' => $acao, 'produto_id' => $p->id];
            }
        });

        return $r;
    }

    private static function valor(?string $v): ?int
    {
        $v = trim((string) $v);
        if ($v === '' || ! preg_match('/\d/', $v)) {
            return null;
        }
        // "R$ 31,70" (texto) ou 31.7 (número do Excel)
        $c = str_contains($v, ',') || str_contains($v, 'R$') ? Dinheiro::paraCentavos($v) : (int) round(((float) $v) * 100);

        return $c > 0 ? $c : null;
    }

    private static function titulo(string $t): string
    {
        $t = trim(preg_replace('/\s+/', ' ', $t));

        $t = mb_strtolower($t);

        return mb_substr(mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1), 0, 60);
    }
}
