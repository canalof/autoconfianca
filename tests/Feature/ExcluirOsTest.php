<?php

namespace Tests\Feature;

use App\Models\Comissao;
use App\Models\ContaReceber;
use App\Models\OrdemServico;
use App\Models\Produto;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExcluirOsTest extends TestCase
{
    use RefreshDatabase;

    private function vendaEntregue($dono): array
    {
        $p = Tenant::com($dono->empresa_id, function () {
            $p = Produto::create(['nome' => 'Palheta', 'unidade' => 'UN', 'preco_centavos' => 5000]);
            $p->movimentar(5, 'entrada', 'manual', null, 2000, 'teste');

            return $p;
        });
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $p->id, 'quantidade' => '2', 'valor' => '50,00']);
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '100,00']], 'entregar' => '1'])->assertSessionHasNoErrors();

        return [$os, $p];
    }

    public function test_excluir_venda_balcao_entregue_devolve_estoque_e_estorna(): void
    {
        $dono = $this->novaEmpresa('A');
        [$os, $p] = $this->vendaEntregue($dono);
        $this->assertEquals(3, (float) Tenant::com($dono->empresa_id, fn () => $p->fresh()->estoque));

        $this->get("/os/{$os->id}")->assertSee('Excluir venda balcão');
        $this->post("/os/{$os->id}/acao/excluir", ['motivo' => 'ok'])->assertSessionHas('erro');
        $this->post("/os/{$os->id}/acao/excluir", ['motivo' => 'Venda de teste'])->assertRedirect(route('os.index'))->assertSessionHas('ok');

        Tenant::com($dono->empresa_id, function () use ($os, $p) {
            $this->assertEquals(5, (float) $p->fresh()->estoque);
            $this->assertNull(OrdemServico::find($os->id));
            $this->assertSame(['estornada'], ContaReceber::where('ordem_servico_id', $os->id)->pluck('status')->unique()->values()->all());
        });
        $this->get("/os/{$os->id}")->assertNotFound();
        $this->get('/relatorios/fechamento')->assertDontSee('100,00');
    }

    public function test_nao_exclui_com_comissao_paga_e_respeita_permissao_e_empresa(): void
    {
        $dono = $this->novaEmpresa('A');
        [$os] = $this->vendaEntregue($dono);
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->post("/os/{$os->id}/acao/excluir", ['motivo' => 'Venda de teste'])->assertForbidden();
        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->post("/os/{$os->id}/acao/excluir", ['motivo' => 'Venda de teste'])->assertNotFound();

        Tenant::com($dono->empresa_id, fn () => Comissao::create(['user_id' => $dono->id, 'papel' => 'consultor', 'ordem_servico_id' => $os->id, 'base_centavos' => 100, 'percentual' => 1, 'valor_centavos' => 1, 'competencia' => today()->startOfMonth(), 'paga_em' => now()]));
        $this->actingAs($dono)->post("/os/{$os->id}/acao/excluir", ['motivo' => 'Venda de teste'])->assertSessionHas('erro');
        $this->assertNotNull(Tenant::com($dono->empresa_id, fn () => OrdemServico::find($os->id)));
    }

    public function test_exclui_com_nota_de_demonstracao_e_dinheiro_com_caixa_fechado(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->actingAs($dono)->post('/caixa/abrir', ['saldo_inicial' => '0,00']);
        $this->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Teste', 'quantidade' => '1', 'valor' => '30,00']);
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'dinheiro', 'valor' => '30,00']], 'entregar' => '1'])->assertSessionHasNoErrors();
        Tenant::com($dono->empresa_id, function () use ($os) {
            \App\Models\NotaFiscal::create(['ordem_servico_id' => $os->id, 'referencia' => 'teste-demo', 'tipo' => 'nfce', 'provedor' => 'demonstracao', 'ambiente' => 'demonstracao', 'status' => 'autorizada', 'valor_centavos' => 3000]);
            \App\Models\Caixa::query()->update(['fechado_em' => now()]);
        });

        $this->post("/os/{$os->id}/acao/excluir", ['motivo' => 'Venda de teste'])->assertRedirect(route('os.index'));
        $this->assertNull(Tenant::com($dono->empresa_id, fn () => OrdemServico::find($os->id)));
    }

    public function test_erro_aparece_junto_do_botao_excluir(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        Tenant::com($dono->empresa_id, fn () => \App\Models\NotaFiscal::create(['ordem_servico_id' => $os->id, 'referencia' => 'teste-real', 'tipo' => 'nfce', 'provedor' => 'focus', 'ambiente' => 'producao', 'status' => 'autorizada', 'valor_centavos' => 3000]));
        $this->post("/os/{$os->id}/acao/excluir", ['motivo' => 'Venda de teste'])->assertRedirect(route('os.show', $os).'#excluir-os');
        $this->get("/os/{$os->id}")->assertSee('Cancele a nota antes de excluir');
    }
}
