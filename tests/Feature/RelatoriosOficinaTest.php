<?php

namespace Tests\Feature;

use App\Models\OrdemServico;
use App\Models\Produto;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelatoriosOficinaTest extends TestCase
{
    use RefreshDatabase;

    private function vendaEntregue($dono): void
    {
        $p = Tenant::com($dono->empresa_id, function () {
            $p = Produto::create(['nome' => 'Filtro de óleo teste', 'unidade' => 'UN', 'preco_centavos' => 3000]);
            $p->movimentar(5, 'entrada', 'manual', null, 1000, 'teste');

            return $p;
        });
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $p->id, 'quantidade' => '1', 'valor' => '30,00']);
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '30,00']], 'entregar' => '1'])->assertSessionHasNoErrors();
    }

    public function test_relatorios_imprimem_e_baixam_excel(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->vendaEntregue($dono);
        $this->get('/relatorios')->assertOk()->assertSee('Fechamento diário');

        foreach (['fechamento', 'os', 'pagamentos', 'grupos', 'participacao'] as $tipo) {
            $this->get("/relatorios/{$tipo}")->assertOk()->assertSee('30,00');
            $csv = $this->get("/relatorios/{$tipo}?formato=excel")->assertOk()->streamedContent();
            $this->assertStringContainsString('30,00', $csv);
        }
        $this->get('/relatorios/fechamento')->assertSee('Pix');
        $this->get('/relatorios/grupos')->assertSee('Sem grupo');
        $this->get('/relatorios/nada')->assertNotFound();
        $this->get('/relatorios/participacao')->assertOk()->assertSee('Sem responsável');
    }

    public function test_participacao_calcula_comissao_pelo_percentual(): void
    {
        $dono = $this->novaEmpresa('A');
        $mec = $this->usuarioNaMesmaEmpresa($dono, \App\Support\Perfil::Mecanico);
        $mec->forceFill(['comissao_percentual' => 10, 'name' => 'Mecânico Teste'])->save();
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Mão de obra', 'quantidade' => '1', 'valor' => '100,00', 'mecanico_id' => $mec->id])->assertSessionHasNoErrors();
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '100,00']], 'entregar' => '1'])->assertSessionHasNoErrors();

        $this->get('/relatorios/participacao')->assertOk()->assertSee('Mecânico Teste')->assertSee('serv. 10%')->assertSee('10,00');
    }

    public function test_relatorio_isolado_por_empresa_e_permissao(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->vendaEntregue($dono);

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/relatorios/fechamento')->assertOk()->assertDontSee('30,00');

        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->get('/relatorios/fechamento')->assertForbidden();
    }
}
