<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ContaReceber;
use App\Models\Empresa;
use App\Models\OrcamentoAceite;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\ModoOs;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OsSimplesTest extends TestCase
{
    use RefreshDatabase;

    private function empresaSimples(): \App\Models\User
    {
        $dono = $this->novaEmpresa('Simples');
        Empresa::whereKey($dono->empresa_id)->update(['os_simples' => true]);
        ModoOs::limpar();

        return $dono;
    }

    private function abrirOs($u): OrdemServico
    {
        $v = Tenant::com($u->empresa_id, function () {
            $c = Cliente::create(['nome' => 'Cliente', 'whatsapp' => '19988887777']);

            return Veiculo::create(['placa' => 'ABC1D23', 'modelo' => 'Onix', 'marca' => 'Chevrolet', 'cliente_id' => $c->id]);
        });
        $this->actingAs($u)->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'km_entrada' => '10.000', 'defeito_relatado' => 'Revisão'])->assertRedirect();

        return Tenant::com($u->empresa_id, fn () => OrdemServico::latest('id')->first());
    }

    public function test_os_simples_abre_em_aberto_item_entra_aprovado_e_fechar_recebe_e_entrega(): void
    {
        $dono = $this->empresaSimples();
        $os = $this->abrirOs($dono);
        $this->assertSame(StatusOs::EmServico, $os->status);

        $this->get("/os/{$os->id}")->assertSee('Em aberto')->assertSee('Lançar as peças e os serviços')->assertDontSee('Aguardando aprovação');
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Troca de óleo', 'quantidade' => '1', 'valor' => '150,00'])->assertSessionHasNoErrors();

        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::with('itens')->find($os->id));
        $this->assertSame('aprovado', $os->itens[0]->situacao);
        $this->assertSame(0, Tenant::com($dono->empresa_id, fn () => OrcamentoAceite::count()));

        // corrigir o valor não volta para aprovação
        $this->put("/os/{$os->id}/itens/{$os->itens[0]->id}", ['descricao' => 'Troca de óleo', 'quantidade' => '1', 'valor' => '160,00'])->assertSessionHas('ok');
        $this->assertSame('aprovado', $os->itens[0]->fresh()->situacao);

        $this->get("/os/{$os->id}")->assertSee('Fechar O.S.')->assertDontSee('Gerar link para o cliente');
        $this->get('/os')->assertSee('Em aberto');

        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '160,00']], 'entregar' => '1'])->assertSessionHasNoErrors()->assertSessionHas('ok');

        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::find($os->id));
        $this->assertSame(StatusOs::Entregue, $os->status);
        $this->assertSame(16000, (int) Tenant::com($dono->empresa_id, fn () => ContaReceber::withoutGlobalScopes()->where('ordem_servico_id', $os->id)->sum('valor_centavos')));
        $this->get("/os/{$os->id}")->assertSee('Finalizada');
    }

    public function test_mecanico_nao_fecha_com_pagamento_e_outra_empresa_segue_com_aprovacao(): void
    {
        $dono = $this->empresaSimples();
        $os = $this->abrirOs($dono);
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Alinhamento', 'quantidade' => '1', 'valor' => '80,00']);
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '80,00']]])->assertForbidden();
        $this->get("/os/{$os->id}")->assertSee('Serviço terminado');

        // empresa sem o modo simples continua com orçamento e aprovação
        $outro = $this->novaEmpresa('Normal');
        ModoOs::limpar();
        $os2 = $this->abrirOs($outro);
        $this->assertSame(StatusOs::Orcamento, $os2->status);
        $this->post("/os/{$os2->id}/itens", ['tipo' => 'servico', 'descricao' => 'Alinhamento', 'quantidade' => '1', 'valor' => '80,00']);
        $this->assertSame('pendente', Tenant::com($outro->empresa_id, fn () => OrdemServico::with('itens')->find($os2->id)->itens[0]->situacao));
        $this->actingAs($outro)->get("/os/{$os->id}")->assertNotFound();
    }
}
