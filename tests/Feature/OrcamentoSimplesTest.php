<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\ModoOs;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrcamentoSimplesTest extends TestCase
{
    use RefreshDatabase;

    private function empresaSimples(string $nome = 'Simples'): \App\Models\User
    {
        $dono = $this->novaEmpresa($nome);
        Empresa::whereKey($dono->empresa_id)->update(['os_simples' => true]);
        ModoOs::limpar();

        return $dono;
    }

    private function veiculo($u): Veiculo
    {
        return Tenant::com($u->empresa_id, function () {
            $c = Cliente::create(['nome' => 'Cliente Orçamento']);

            return Veiculo::create(['placa' => 'ORC1A23', 'modelo' => 'Onix', 'cliente_id' => $c->id]);
        });
    }

    public function test_orcamento_separado_vira_os_com_gerar_os(): void
    {
        $dono = $this->empresaSimples();
        $v = $this->veiculo($dono);
        $this->actingAs($dono)->get("/os/create?veiculo_id={$v->id}")->assertSee('Abrir só orçamento');
        $this->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'orcamento' => '1'])->assertRedirect();
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->assertSame(StatusOs::Orcamento, $os->status);
        $this->assertSame('aguardando', $os->orcamento_situacao);

        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Troca de pastilhas', 'quantidade' => '1', 'valor' => '200,00'])->assertSessionHasNoErrors();
        $this->get("/os/{$os->id}")->assertSee('Gerar O.S.')->assertSee('Orçamento')->assertDontSee('Fechar O.S.');
        $this->get('/os')->assertSee('Orçamento');
        $this->get('/os?visao=todas&situacao=orcamentos')->assertSee('ORC');
        $this->get('/os?visao=todas&situacao=abertas')->assertDontSee('ORC');

        $this->post("/os/{$os->id}/acao/situacao-orcamento", ['situacao' => 'enviado'])->assertSessionHasNoErrors()->assertSessionMissing('erro')->assertSessionHas('ok');
        $this->assertSame('enviado', Tenant::com($dono->empresa_id, fn () => $os->fresh()->orcamento_situacao));
        $this->post("/os/{$os->id}/acao/situacao-orcamento", ['situacao' => 'qualquer'])->assertSessionHas('erro');

        $this->post("/os/{$os->id}/acao/gerar-os")->assertSessionHas('ok');
        $os = Tenant::com($dono->empresa_id, fn () => $os->fresh());
        $this->assertSame(StatusOs::EmServico, $os->status);
        $this->assertSame(20000, $os->total_centavos);
        $this->get("/os/{$os->id}")->assertSee('Fechar O.S.');
        $this->post("/os/{$os->id}/acao/gerar-os")->assertSessionHas('erro');
    }

    public function test_gerar_os_permissao_e_isolamento(): void
    {
        $dono = $this->empresaSimples();
        $v = $this->veiculo($dono);
        $this->actingAs($dono)->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'orcamento' => '1']);
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());

        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->assertContains($this->actingAs($mec)->post("/os/{$os->id}/acao/gerar-os")->status(), [403, 404]);

        $outro = $this->empresaSimples('Outra');
        $this->actingAs($outro)->post("/os/{$os->id}/acao/gerar-os")->assertNotFound();
        $this->assertSame(StatusOs::Orcamento, Tenant::com($dono->empresa_id, fn () => $os->fresh()->status));
    }
}
