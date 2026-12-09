<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuscaEPainelTest extends TestCase
{
    use RefreshDatabase;

    private function carro($u, string $placa, string $nome): Veiculo
    {
        return Tenant::com($u->empresa_id, function () use ($placa, $nome) {
            $c = Cliente::create(['nome' => $nome, 'whatsapp' => '19988887777']);

            return Veiculo::create(['placa' => $placa, 'modelo' => 'Toro', 'marca' => 'Fiat', 'cliente_id' => $c->id]);
        });
    }

    public function test_busca_por_placa_com_letra_o_vai_direto_para_o_carro_e_por_nome_lista(): void
    {
        $dono = $this->novaEmpresa('A');
        $v = $this->carro($dono, 'PSS0A65', 'Fulano de Tal');
        $this->carro($dono, 'ABC1D23', 'Fulana Souza');

        $this->actingAs($dono)->get('/')->assertSee('Placa, nome ou nº da OS');
        $this->get('/buscar?q=pssoa65')->assertRedirect(route('veiculos.show', $v));
        $this->get('/buscar?q=Fula')->assertOk()->assertSee('Fulano de Tal')->assertSee('Fulana Souza');
        $this->get('/buscar?q=zzzz')->assertOk()->assertSee('Nada encontrado');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/buscar?q=Fula')->assertOk()->assertDontSee('Fulano de Tal');
        $this->get('/buscar?q=PSS0A65')->assertOk()->assertSee('Nada encontrado');
    }

    public function test_painel_mostra_vendas_do_mes_e_responsaveis_so_para_quem_ve_financeiro(): void
    {
        $dono = $this->novaEmpresa('A');
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $v = $this->carro($dono, 'ABC1234', 'Cliente');
        Tenant::com($dono->empresa_id, function () use ($v, $mec) {
            $os = OrdemServico::abrir(['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'km_entrada' => 1, 'mecanico_id' => $mec->id]);
            $os->itens()->create(['tipo' => 'servico', 'descricao' => 'Mão de obra', 'quantidade' => 1, 'valor_unitario_centavos' => 20000, 'situacao' => 'aprovado']);
            $os->itens()->create(['tipo' => 'peca', 'descricao' => 'Filtro', 'quantidade' => 2, 'valor_unitario_centavos' => 3000, 'situacao' => 'aprovado']);
            $os->forceFill(['status' => StatusOs::Entregue->value, 'entregue_em' => now(), 'total_centavos' => 26000])->save();
        });

        $this->actingAs($dono)->get('/')->assertOk()
            ->assertSee('Ticket médio')->assertSee('R$ 260,00', false)
            ->assertSee('Serviços R$ 200,00', false)->assertSee('Peças R$ 60,00', false)
            ->assertSee('Vendas por responsável')->assertSee($mec->name);

        $this->actingAs($mec)->get('/')->assertOk()->assertDontSee('Ticket médio')->assertDontSee('Vendas por responsável');
    }

    public function test_busca_do_topo_acha_pecas_do_estoque_e_servicos_so_da_propria_oficina(): void
    {
        $u = $this->novaEmpresa();
        \App\Support\Tenant::com($u->empresa_id, function () {
            $p = \App\Models\Produto::create(['nome' => 'ÓLEO MOTOR TESTE 5W30', 'marca' => 'MARCATESTE', 'referencia_fabricante' => 'REFX 123', 'preco_centavos' => 8300, 'unidade' => 'L', 'ativo' => true]);
            $p->movimentar(2, 'entrada', 'ajuste', null, null, 'teste');
            \App\Models\Produto::create(['nome' => 'ÓLEO MOTOR TESTE INATIVO', 'ativo' => false]);
            \App\Models\Servico::create(['nome' => 'Troca de óleo teste', 'preco_centavos' => 5000, 'ativo' => true]);
        });

        $this->actingAs($u)->get('/buscar?q=MOTOR TESTE')->assertOk()->assertSee('ÓLEO MOTOR TESTE 5W30')->assertSee('2 L')->assertSee('R$ 83,00')
            ->assertDontSee('TESTE INATIVO');
        $this->get('/buscar?q=REFX')->assertOk()->assertSee('ÓLEO MOTOR TESTE 5W30');
        $this->get('/buscar?q=óleo teste')->assertOk()->assertSee('Troca de óleo teste');

        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->get('/buscar?q=MOTOR TESTE')->assertOk()->assertDontSee('ÓLEO MOTOR TESTE 5W30');
    }
}
