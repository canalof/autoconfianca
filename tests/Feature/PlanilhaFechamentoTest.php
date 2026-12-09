<?php

namespace Tests\Feature;

use App\Models\Caixa;
use App\Models\CaixaMovimento;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Planilha de fechamento de caixa feita à mão, montada aqui com valores fictícios. */
class PlanilhaFechamentoTest extends TestCase
{
    use RefreshDatabase;

    private string $arquivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 15:00:00');
        $this->arquivo = sys_get_temp_dir().'/fechamento-'.uniqid().'.xlsx';
        $bloco = fn (string $titulo, $cartao, $dinheiro, $pix, $saida = null) => [$titulo, ['Formas de Pagamento', 'Valor', 'Saida'],
            ['Cartão ', $cartao, $saida], ['Dinheiro', $dinheiro], ['Pix', $pix], ['TOTAL:', (float) ($cartao ?? 0) + (float) ($dinheiro ?? 0) + (float) ($pix ?? 0)]];
        $linhas = [];
        foreach ([[1, $bloco('FECHAMENTO - 01/12', 100.5, 20, 30, '10,00 lanche')], [5, $bloco('FECHAMENTO - 02/12', 50, null, null)],
            [9, $bloco('FECHAMENTO - 08/12', 10, null, null)], [13, $bloco('FECHAMENTO - 09/12', null, 7, null)]] as [$col, $b]) {
            foreach ($b as $i => $l) {
                foreach ((array) $l as $j => $v) {
                    if ($v !== null) {
                        $linhas[1 + $i][$col + $j] = $v;
                    }
                }
            }
        }
        $linhas[8] = [1 => 'FECHAMENTO - 20/12', 2 => 'Valor'];
        $this->xlsx(['Página1' => $linhas]);
    }

    protected function tearDown(): void
    {
        @unlink($this->arquivo);
        parent::tearDown();
    }

    public function test_cada_dia_vira_caixa_fechado_e_pula_hoje_e_dia_que_ja_tem_caixa(): void
    {
        $u = $this->novaEmpresa();
        Tenant::com($u->empresa_id, fn () => Caixa::create(['aberto_em' => '2026-12-08 08:00:00', 'fechado_em' => '2026-12-08 18:00:00', 'saldo_inicial_centavos' => 0]));

        $this->artisan('autoconfianca:importar-fechamento', ['arquivo' => $this->arquivo, '--simular' => true])->assertSuccessful();
        $this->assertSame(1, Tenant::com($u->empresa_id, fn () => Caixa::count()));

        $this->artisan('autoconfianca:importar-fechamento', ['arquivo' => $this->arquivo])
            ->expectsOutputToContain('Pulado 08/12/2026: já tem caixa')->expectsOutputToContain('Pulado 09/12/2026: hoje')->assertSuccessful();

        Tenant::com($u->empresa_id, function () {
            $this->assertSame(3, Caixa::count());
            $dia1 = Caixa::whereDate('aberto_em', '2026-12-01')->firstOrFail();
            $this->assertNotNull($dia1->fechado_em);
            $this->assertSame(['credito' => 10050, 'dinheiro' => 2000, 'pix' => 3000], collect($dia1->recebidoPorForma())->sortKeys()->all());
            $this->assertSame(1000, (int) CaixaMovimento::where('caixa_id', $dia1->id)->where('tipo', 'pagamento')->value('valor_centavos'));
            $this->assertSame(1000, $dia1->dinheiro_esperado_centavos);
            $this->assertSame(5000, (int) CaixaMovimento::where('caixa_id', Caixa::whereDate('aberto_em', '2026-12-02')->value('id'))->sum('valor_centavos'));
        });

        // Lista de caixas anteriores mostra o total por forma.
        $this->actingAs($u)->get('/caixa')->assertOk()->assertSee('R$ 100,50')->assertSee('R$ 150,50')->assertSee('da planilha');

        // Rodar de novo não duplica.
        $this->artisan('autoconfianca:importar-fechamento', ['arquivo' => $this->arquivo])->assertSuccessful();
        $this->assertSame(3, Tenant::com($u->empresa_id, fn () => Caixa::count()));
    }

    public function test_ate_limita_os_dias_importados(): void
    {
        $u = $this->novaEmpresa();
        $this->artisan('autoconfianca:importar-fechamento', ['arquivo' => $this->arquivo, '--ate' => '01/12/2026'])->assertSuccessful();
        $this->assertSame(['2026-12-01'], Tenant::com($u->empresa_id, fn () => Caixa::orderBy('aberto_em')->get()->map(fn ($c) => $c->aberto_em->toDateString())->all()));
        $this->artisan('autoconfianca:importar-fechamento', ['arquivo' => $this->arquivo, '--ate' => '2026-12-01'])->assertFailed();
    }

    public function test_importa_so_na_oficina_escolhida(): void
    {
        $a = $this->novaEmpresa('A');
        $b = $this->novaEmpresa('B');
        $this->artisan('autoconfianca:importar-fechamento', ['arquivo' => $this->arquivo, '--empresa' => $b->empresa_id])->assertSuccessful();
        $this->assertSame(0, Tenant::com($a->empresa_id, fn () => Caixa::count()));
        $this->assertSame(3, Tenant::com($b->empresa_id, fn () => Caixa::count()));
        $this->actingAs($a)->get('/caixa')->assertOk()->assertDontSee('planilha de fechamento');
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
