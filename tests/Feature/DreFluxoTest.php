<?php

namespace Tests\Feature;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\OrdemServico;
use App\Models\Produto;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DreFluxoTest extends TestCase
{
    use RefreshDatabase;

    public function test_dre_mostra_receita_custo_despesa_e_resultado(): void
    {
        $dono = $this->novaEmpresa('A');
        $p = Tenant::com($dono->empresa_id, function () {
            $p = Produto::create(['nome' => 'Filtro', 'unidade' => 'UN', 'preco_centavos' => 5000]);
            $p->movimentar(10, 'entrada', 'manual', null, 2000, 'teste');
            ContaPagar::create(['descricao' => 'Aluguel', 'categoria' => 'Aluguel', 'valor_centavos' => 10000, 'vencimento' => today(), 'status' => 'aberta']);
            ContaPagar::create(['descricao' => 'Compra de peças', 'categoria' => 'Peças e fornecedores', 'valor_centavos' => 7000, 'vencimento' => today(), 'status' => 'aberta']);

            return $p;
        });
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $p->id, 'quantidade' => '2', 'valor' => '50,00']);
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Troca', 'quantidade' => '1', 'valor' => '100,00']);
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '200,00']], 'entregar' => '1'])->assertSessionHasNoErrors();

        // Receita 200; custo 2 x 20 = 40; despesas: aluguel 100 (compra de peças fica fora) => resultado 60.
        $this->get('/financeiro/dre')->assertOk()
            ->assertSee('Receita de peças')->assertSee('40,00')->assertSee('(−) Aluguel')
            ->assertSee('Compras de peças (vão para o estoque)')->assertSee('R$ 60,00');
        $this->get('/financeiro/dre?regime=caixa')->assertOk()->assertSee('Recebido das OS')->assertSee('200,00');
        $this->get('/financeiro/dre?ano=abc')->assertOk();

        $this->get('/financeiro/fluxo?saldo=1.000,00')->assertOk()->assertSee('Aluguel')->assertSee('R$ 830,00');
    }

    public function test_dre_isolado_e_restrito(): void
    {
        $dono = $this->novaEmpresa('A');
        Tenant::com($dono->empresa_id, fn () => ContaReceber::create(['descricao' => 'Venda de sucata', 'forma' => 'pix', 'valor_centavos' => 12345, 'vencimento' => today(), 'status' => 'aberta']));
        $this->actingAs($dono)->get('/financeiro/fluxo')->assertSee('Venda de sucata');
        $this->get('/financeiro/dre')->assertSee('123,45');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/financeiro/fluxo')->assertOk()->assertDontSee('Venda de sucata');
        $this->get('/financeiro/dre')->assertOk()->assertDontSee('123,45');

        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->get('/financeiro/dre')->assertForbidden();
        $this->get('/financeiro/fluxo')->assertForbidden();
    }
}
