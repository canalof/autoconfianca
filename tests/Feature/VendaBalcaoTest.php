<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdemServico;
use App\Models\Produto;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendaBalcaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_venda_balcao_sem_carro_lanca_peca_recebe_e_entrega(): void
    {
        $dono = $this->novaEmpresa('A');
        $p = Tenant::com($dono->empresa_id, function () {
            $p = Produto::create(['nome' => 'Lâmpada H4', 'unidade' => 'UN', 'preco_centavos' => 2500]);
            $p->movimentar(10, 'entrada', 'manual', null, 1000, 'teste');

            return $p;
        });

        $this->actingAs($dono)->get('/os')->assertSee('Venda balcão');
        $this->post('/os/balcao')->assertRedirect();
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->assertTrue($os->balcao);
        $this->assertNull($os->veiculo_id);
        $this->assertSame(StatusOs::EmServico, $os->status);

        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $p->id, 'quantidade' => '2', 'valor' => '25,00'])->assertSessionHasNoErrors();
        $this->get("/os/{$os->id}")->assertOk()->assertSee('Venda balcão')->assertSee('Balcão');
        $this->get('/os?visao=todas')->assertOk()->assertSee('Balcão');
        $this->get('/os')->assertOk();
        $this->get("/os/{$os->id}/imprimir")->assertOk();

        $this->post("/os/{$os->id}/acao/concluir")->assertSessionHas('ok');
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '50,00']], 'entregar' => '1'])->assertSessionHasNoErrors()->assertSessionHas('ok');

        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::find($os->id));
        $this->assertSame(StatusOs::Entregue, $os->status);
        $this->assertEquals(8, (float) Tenant::com($dono->empresa_id, fn () => $p->fresh()->estoque));
    }

    public function test_balcao_com_cliente_permissao_e_isolamento(): void
    {
        $dono = $this->novaEmpresa('A');
        $c = Tenant::com($dono->empresa_id, fn () => Cliente::create(['nome' => 'Cliente Balcão']));
        $this->actingAs($dono)->post('/os/balcao', ['cliente_id' => $c->id])->assertRedirect();
        $this->assertSame($c->id, Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->value('cliente_id')));

        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->post('/os/balcao')->assertForbidden();

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->post('/os/balcao', ['cliente_id' => $c->id])->assertSessionHasErrors('cliente_id');
    }
}
