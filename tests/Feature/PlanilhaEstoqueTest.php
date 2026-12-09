<?php

namespace Tests\Feature;

use App\Models\Produto;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Planilha de estoque no formato da oficina, montada aqui com dados fictícios. */
class PlanilhaEstoqueTest extends TestCase
{
    use RefreshDatabase;

    private string $arquivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arquivo = sys_get_temp_dir().'/estoque-'.uniqid().'.xlsx';
        $this->xlsx([
            'PNEU' => [
                3 => [1 => 13, 7 => 14],
                4 => [1 => 'MEDIDA', 2 => 'MARCA', 3 => 'VENDER', 4 => 'PAGOU', 5 => 'QUANTIDADE', 7 => 'MEDIDA', 8 => 'MARCA', 9 => 'VENDER', 10 => 'PAGOU', 11 => 'QUANTIDADE'],
                5 => [1 => '175/70 R13', 2 => 'MARCA PNEU A', 3 => 325, 4 => 249.9, 5 => 0, 7 => '175/65 R14', 8 => 'MARCA PNEU B', 9 => 389, 10 => 'R$ 294,05', 11 => 4],
            ],
            'FILTROS' => [
                1 => [1 => 'FILTRO DE ÓLEO ', 8 => 'FILTRO DE AR DO MOTOR'],
                3 => [1 => 'MARCA', 2 => 'REFERENCIA', 3 => 'VENDA', 4 => 'CUSTO', 5 => 'GUTO (30%)', 6 => 'CARRO', 8 => 'MARCA', 9 => 'REFERENCIA', 10 => 'VENDA', 11 => 'CUSTO', 12 => 'GUTO (30%)', 13 => 'CARRO'],
                4 => [1 => 'FABR X', 2 => 'REF 001', 3 => 'R$ 31,70', 4 => 'R$ 19,00', 5 => 24.7, 6 => 'CARRO UM', 8 => 'FABR Y', 9 => 'AR 100', 10 => 60, 11 => 30.52, 13 => 'CARRO DOIS'],
                5 => [1 => 'FABR X', 2 => 'REF 001', 3 => 28, 4 => 15, 6 => 'CARRO TRES'],
            ],
            'ÓLEOS' => [
                1 => [2 => 'ÓLEO DE MOTOR', 10 => 'ÓLEO DE CÂMBIO'],
                3 => [2 => 'MARCA', 3 => 'VENDA', 4 => 'CUSTO', 5 => 'GUTO (30%)', 6 => 'QUANT.', 10 => 'MARCA', 11 => 'VENDA', 12 => 'CUSTO', 13 => 'GUTO (30%)', 14 => 'PRODUTO', 15 => 'VEICULO', 16 => 'QUANT.'],
                4 => [2 => 'MARCAOLEO', 10 => 'FAB C', 11 => 'R$ 100,00', 12 => 'R$ 58,45', 14 => 'TRANSM. CVT', 15 => 'CARRO QUATRO'],
                5 => [2 => 'MAR. 5W30 TESTE', 3 => 83, 4 => 36.52, 6 => 'ok'],
                6 => [2 => 'MAR. 10W40 SEM PRECO'],
                7 => [2 => 'OUTRAMARCA 0W30', 3 => 126, 4 => 62.9, 10 => 'SANGRIA'],
                9 => [10 => 'MARCA', 11 => 'VENDA', 12 => 'CUSTO', 13 => 'GUTO (30%)', 14 => 'PRODUTO', 15 => 'VEICULO', 16 => 'QUANT.'],
                10 => [10 => 'FAB D', 11 => 42, 12 => 21.1],
            ],
            'PEÇAS' => [
                1 => [1 => 'PEÇAS', 2 => 'VENDA', 3 => 'CUSTO', 4 => 'CARRO', 6 => 'LAMPÂDA', 7 => 'VENDA', 8 => 'CUSTO', 9 => 'GUTO (30%)'],
                2 => [1 => 'ARRUELA TESTE', 2 => 3.5, 3 => 0.58, 4 => 'CARRO CINCO', 6 => 'LAMPADA TESTE H7', 8 => 27.48],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->arquivo);
        parent::tearDown();
    }

    public function test_le_os_blocos_de_cada_aba(): void
    {
        $itens = collect(\App\Services\Importacao\PlanilhaEstoque::ler($this->arquivo))->keyBy('nome');

        $this->assertSame(32500, $itens['PNEU 175/70 R13 MARCA PNEU A']['preco']);
        $this->assertSame(29405, $itens['PNEU 175/65 R14 MARCA PNEU B']['custo']);
        $this->assertSame(4.0, $itens['PNEU 175/65 R14 MARCA PNEU B']['quantidade']);
        $this->assertSame('Filtro de óleo', $itens['FILTRO DE ÓLEO FABR X REF 001']['categoria']);
        $this->assertSame('Filtro de ar do motor', $itens['FILTRO DE AR DO MOTOR FABR Y AR 100']['categoria']);
        $this->assertSame('MARCAOLEO', $itens['ÓLEO MOTOR MAR. 5W30 TESTE']['marca']);
        $this->assertTrue($itens['ÓLEO MOTOR MAR. 5W30 TESTE']['tem']);
        $this->assertSame('L', $itens['ÓLEO MOTOR MAR. 5W30 TESTE']['unidade']);
        $this->assertNull($itens['ÓLEO MOTOR MAR. 10W40 SEM PRECO']['preco']);
        $this->assertSame('OUTRAMARCA', $itens['ÓLEO MOTOR OUTRAMARCA 0W30']['marca']);
        $this->assertSame('CARRO QUATRO', $itens['TRANSM. CVT FAB C']['aplicacao']);
        $this->assertSame('Fluido de freio', $itens['FLUIDO DE FREIO FAB D']['categoria']);
        $this->assertSame('Lâmpadas', $itens['LAMPADA TESTE H7']['categoria']);
        $this->assertSame('Peças', $itens['ARRUELA TESTE']['categoria']);
        $this->assertArrayNotHasKey('MARCAOLEO', $itens->all());
    }

    public function test_importa_atualiza_existente_e_so_da_saldo_a_quem_tem_zero(): void
    {
        $u = $this->novaEmpresa();
        $existente = Tenant::com($u->empresa_id, function () {
            $p = Produto::create(['nome' => 'FILTRO OLEO ANTIGO', 'referencia_fabricante' => 'REF-001', 'preco_centavos' => 1000, 'custo_centavos' => 500, 'ativo' => true]);
            $pneu = Produto::create(['nome' => 'PNEU 175/65 R14 MARCA PNEU B', 'preco_centavos' => 100, 'ativo' => true]);
            $pneu->movimentar(2, 'entrada', 'ajuste', null, null, 'teste');

            return $p;
        });

        $this->artisan('autoconfianca:importar-estoque', ['arquivo' => $this->arquivo, '--simular' => true])->assertSuccessful();
        $this->assertSame(2, Tenant::com($u->empresa_id, fn () => Produto::count()));

        $this->artisan('autoconfianca:importar-estoque', ['arquivo' => $this->arquivo, '--ok' => '1'])
            ->expectsOutputToContain('Saldo NÃO alterado')->assertSuccessful();

        Tenant::com($u->empresa_id, function () use ($existente) {
            $p = $existente->fresh();
            $this->assertSame('FILTRO OLEO ANTIGO', $p->nome); // nome não muda
            $this->assertSame(2800, $p->preco_centavos); // preço da planilha (última linha repetida)
            $this->assertSame('CARRO UM, CARRO TRES', $p->aplicacao);
            $this->assertSame(1, Produto::where('referencia_fabricante', 'REF 001')->orWhere('referencia_fabricante', 'REF-001')->count());

            $this->assertSame(2.0, (float) Produto::where('nome', 'PNEU 175/65 R14 MARCA PNEU B')->first()->estoque); // tinha saldo: mantido
            $this->assertSame(0.0, (float) Produto::where('nome', 'PNEU 175/70 R13 MARCA PNEU A')->first()->estoque);
            $this->assertSame(1.0, (float) Produto::where('nome', 'ÓLEO MOTOR MAR. 5W30 TESTE')->first()->estoque); // "ok" com --ok=1
            $oleo = Produto::where('nome', 'ÓLEO MOTOR MAR. 5W30 TESTE')->first();
            $this->assertSame('L', $oleo->unidade);
            $this->assertSame(8300, $oleo->preco_centavos);
            $this->assertNotNull($oleo->categoria_id);
        });
    }

    public function test_importa_so_na_oficina_escolhida(): void
    {
        $a = $this->novaEmpresa('A');
        $b = $this->novaEmpresa('B');
        $this->artisan('autoconfianca:importar-estoque', ['arquivo' => $this->arquivo, '--empresa' => $b->empresa_id])->assertSuccessful();
        $this->assertSame(0, Tenant::com($a->empresa_id, fn () => Produto::count()));
        $this->assertGreaterThan(10, Tenant::com($b->empresa_id, fn () => Produto::count()));
    }

    /** @param array<string, array<int, array<int, mixed>>> $abas */
    private function xlsx(array $abas): void
    {
        $letra = function (int $n) {
            $s = '';
            while ($n > 0) {
                $m = ($n - 1) % 26;
                $s = chr(65 + $m).$s;
                $n = intdiv($n - 1, 26);
            }

            return $s;
        };
        $z = new ZipArchive;
        $z->open($this->arquivo, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $sheets = '';
        $rels = '';
        $i = 0;
        foreach ($abas as $nome => $linhas) {
            $i++;
            $rows = '';
            foreach ($linhas as $r => $cols) {
                $cells = '';
                foreach ($cols as $c => $v) {
                    $ref = $letra($c).$r;
                    $cells .= is_int($v) || is_float($v)
                        ? "<c r=\"{$ref}\"><v>{$v}</v></c>"
                        : "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>".htmlspecialchars((string) $v, ENT_XML1).'</t></is></c>';
                }
                $rows .= "<row r=\"{$r}\">{$cells}</row>";
            }
            $z->addFromString("xl/worksheets/sheet{$i}.xml", '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>');
            $sheets .= '<sheet name="'.htmlspecialchars($nome, ENT_XML1).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheets.'</sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        $z->close();
    }
}
