<?php

namespace App\Services\Importacao;

use App\Models\Caixa;
use App\Support\LeitorXlsx;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Planilha de fechamento de caixa feita à mão: blocos "FECHAMENTO - dd/mm" lado a lado,
 * com Cartão, Dinheiro e Pix (coluna Valor) e as saídas escritas ("50,00 uber").
 *
 * Cada dia vira um caixa já fechado, com um recebimento por forma e as saídas como pagamento
 * em dinheiro. Dia que já tem caixa no sistema, hoje e dias futuros ficam de fora.
 */
class PlanilhaFechamento
{
    /** Cartão vem somado (débito e crédito juntos): entra como crédito, com aviso na descrição. */
    private const FORMAS = ['cartao' => 'credito', 'dinheiro' => 'dinheiro', 'pix' => 'pix'];

    /**
     * @return list<array{data: string, valores: array<string,int>, saidas: list<array{valor:int, descricao:string}>, total_planilha: ?int}>
     */
    public static function ler(string $arquivo, ?Carbon $hoje = null): array
    {
        $hoje ??= today();
        $dias = [];
        foreach (LeitorXlsx::abas($arquivo) as $aba) {
            $grade = LeitorXlsx::grade($arquivo, $aba);
            foreach ($grade as $linha => $celulas) {
                foreach ($celulas as $col => $texto) {
                    if (! preg_match('/FECHAMENTO\s*-\s*(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?/iu', $texto, $m)) {
                        continue;
                    }
                    $data = self::data((int) $m[1], (int) $m[2], $m[3] ?? null, $hoje);
                    if (! $data) {
                        continue;
                    }
                    $dia = ['data' => $data, 'valores' => [], 'saidas' => [], 'total_planilha' => null];
                    for ($l = $linha + 1; $l <= $linha + 12; $l++) {
                        $rotulo = self::chave($grade[$l][$col] ?? '');
                        if ($rotulo === 'total') {
                            $dia['total_planilha'] = self::centavos($grade[$l][$col + 1] ?? null);
                            break;
                        }
                        if (str_starts_with($rotulo, 'fechamento')) {
                            break;
                        }
                        if (isset(self::FORMAS[$rotulo]) && ($v = self::centavos($grade[$l][$col + 1] ?? null)) > 0) {
                            $forma = self::FORMAS[$rotulo];
                            $dia['valores'][$forma] = ($dia['valores'][$forma] ?? 0) + $v;
                        }
                        if (($s = trim((string) ($grade[$l][$col + 2] ?? ''))) !== '' && self::chave($s) !== 'saida') {
                            $saida = self::saida($s);
                            if ($saida) {
                                $dia['saidas'][] = $saida;
                            }
                        }
                    }
                    $dias[$data] = $dia;
                }
            }
        }
        ksort($dias);

        return array_values($dias);
    }

    /**
     * @return array{criados: list<string>, pulados: list<string>}
     */
    public static function aplicar(array $dias, string $origem, ?Carbon $hoje = null): array
    {
        $hoje ??= today();
        $criados = [];
        $pulados = [];
        foreach ($dias as $d) {
            $data = Carbon::parse($d['data']);
            $rotulo = $data->format('d/m/Y');
            if ($d['valores'] === [] && $d['saidas'] === []) {
                continue; // dia vazio na planilha (ainda não chegou)
            }
            if ($data->gte($hoje)) {
                $pulados[] = $rotulo.': hoje ou depois (feche pelo sistema)';

                continue;
            }
            if (Caixa::whereDate('aberto_em', $data->toDateString())->exists()) {
                $pulados[] = $rotulo.': já tem caixa no sistema';

                continue;
            }
            $caixa = Caixa::create([
                'aberto_em' => $data->copy()->setTime(8, 0), 'fechado_em' => $data->copy()->setTime(18, 0),
                'saldo_inicial_centavos' => 0, 'observacao' => Str::limit('Importado de '.$origem, 250),
            ]);
            $quando = $data->copy()->setTime(18, 0);
            foreach ($d['valores'] as $forma => $valor) {
                $caixa->movimentos()->create([
                    'tipo' => 'recebimento', 'forma' => $forma, 'valor_centavos' => $valor, 'created_at' => $quando,
                    'descricao' => $forma === 'credito' ? 'Cartão do dia (débito e crédito juntos, planilha)' : 'Recebido no dia (planilha)',
                ]);
            }
            foreach ($d['saidas'] as $s) {
                $caixa->movimentos()->create([
                    'tipo' => 'pagamento', 'forma' => 'dinheiro', 'valor_centavos' => $s['valor'], 'created_at' => $quando,
                    'descricao' => Str::limit('Saída: '.$s['descricao'].' (planilha)', 200),
                ]);
            }
            $esperado = $caixa->dinheiroEsperado();
            $caixa->forceFill(['dinheiro_esperado_centavos' => $esperado, 'dinheiro_contado_centavos' => $esperado])->save();
            $criados[] = $rotulo;
        }

        return compact('criados', 'pulados');
    }

    private static function data(int $dia, int $mes, ?string $ano, Carbon $hoje): ?string
    {
        if ($ano !== null) {
            $ano = strlen($ano) === 2 ? 2000 + (int) $ano : (int) $ano;
        } else {
            // Sem ano: o ano atual, a não ser que o mês esteja muito à frente (dezembro lido em janeiro).
            $ano = $hoje->year - ($mes > $hoje->month + 1 ? 1 : 0);
        }

        return checkdate($mes, $dia, $ano) ? sprintf('%04d-%02d-%02d', $ano, $mes, $dia) : null;
    }

    private static function chave(string $texto): string
    {
        return rtrim(Str::lower(Str::ascii(trim($texto))), ': ');
    }

    /** "6564.98" (número da planilha) ou "1.234,56" (texto) → centavos. */
    private static function centavos(?string $v): int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return 0;
        }
        if (is_numeric($v)) {
            return (int) round((float) $v * 100);
        }
        $v = preg_replace('/[^\d,.\-]/', '', $v);
        if (str_contains($v, ',')) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        }

        return is_numeric($v) ? (int) round((float) $v * 100) : 0;
    }

    /** "50,00 uber" → 5000 + "uber". */
    private static function saida(string $texto): ?array
    {
        if (is_numeric($texto)) {
            return (float) $texto > 0 ? ['valor' => (int) round((float) $texto * 100), 'descricao' => 'sem descrição'] : null;
        }
        if (! preg_match('/(\d[\d.]*(?:,\d{1,2})?)/', $texto, $m)) {
            return null;
        }
        $valor = self::centavos($m[1]);
        $descricao = trim(str_replace($m[1], '', $texto), " -:R$\t") ?: 'sem descrição';

        return $valor > 0 ? ['valor' => $valor, 'descricao' => $descricao] : null;
    }
}
