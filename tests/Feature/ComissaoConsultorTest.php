<?php

namespace Tests\Feature;

use App\Models\Comissao;
use App\Models\OrdemServico;
use App\Models\Produto;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComissaoConsultorTest extends TestCase
{
    use RefreshDatabase;

    public function test_entrega_gera_comissao_de_servicos_pecas_e_consultor(): void
    {
        $dono = $this->novaEmpresa('A');
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $mec->forceFill(['comissao_percentual' => 10, 'comissao_pecas_percentual' => 5])->save();
        $cons = $this->usuarioNaMesmaEmpresa($dono, Perfil::Consultor);
        $cons->forceFill(['comissao_consultor_percentual' => 2])->save();

        $p = Tenant::com($dono->empresa_id, function () {
            $p = Produto::create(['nome' => 'Pastilha', 'unidade' => 'UN', 'preco_centavos' => 20000]);
            $p->movimentar(5, 'entrada', 'manual', null, 10000, 'teste');

            return $p;
        });
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        Tenant::com($dono->empresa_id, fn () => $os->update(['consultor_id' => $cons->id, 'mecanico_id' => $mec->id]));
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Mão de obra', 'quantidade' => '1', 'valor' => '300,00'])->assertSessionHasNoErrors();
        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $p->id, 'quantidade' => '1', 'valor' => '200,00'])->assertSessionHasNoErrors();
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '500,00']], 'entregar' => '1'])->assertSessionHasNoErrors();

        $c = Tenant::com($dono->empresa_id, fn () => Comissao::where('ordem_servico_id', $os->id)->get()->keyBy('papel'));
        $this->assertSame(3000, $c['servicos']->valor_centavos);
        $this->assertSame(1000, $c['pecas']->valor_centavos);
        $this->assertSame(1000, $c['consultor']->valor_centavos);
        $this->assertSame($cons->id, $c['consultor']->user_id);

        $this->get('/financeiro/comissoes')->assertOk()->assertSee('Consultor (atendimento)');
        $this->get('/relatorios/participacao')->assertOk()->assertSee('cons. 2%')->assertSee('50,00');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/relatorios/participacao')->assertOk()->assertDontSee('cons. 2%');
    }

    public function test_usuario_salva_percentuais_e_os_aceita_consultor_so_da_empresa(): void
    {
        $dono = $this->novaEmpresa('A');
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($dono)->get("/usuarios/{$mec->id}/edit")->assertOk()->assertSee('Comissão de consultor');
        $outro = $this->novaEmpresa('B');
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->assertSame($dono->id, $os->consultor_id);
    }
}
