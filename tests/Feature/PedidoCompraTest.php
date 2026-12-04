<?php

namespace Tests\Feature;

use App\Models\ContaPagar;
use App\Models\Fornecedor;
use App\Models\OrdemServico;
use App\Models\PedidoCompra;
use App\Models\Produto;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PedidoCompraTest extends TestCase
{
    use RefreshDatabase;

    private function cenario($dono): array
    {
        return Tenant::com($dono->empresa_id, function () {
            $f1 = Fornecedor::create(['nome' => 'Distribuidora Um', 'telefone' => '19999991111']);
            $f2 = Fornecedor::create(['nome' => 'Autopeças Dois']);
            $vende = Produto::create(['nome' => 'Óleo 5W30', 'unidade' => 'LT', 'preco_centavos' => 4000, 'estoque_minimo' => 10, 'fornecedor_id' => $f1->id]);
            $vende->movimentar(12, 'entrada', 'manual', null, 2000, 'teste');
            $parado = Produto::create(['nome' => 'Farol Gol G3', 'unidade' => 'UN', 'preco_centavos' => 30000, 'fornecedor_id' => $f2->id]);
            $parado->movimentar(2, 'entrada', 'manual', null, 15000, 'teste');

            return [$vende, $parado, $f1, $f2];
        });
    }

    public function test_analise_mostra_curva_sugestao_e_parados_e_cria_pedidos_por_fornecedor(): void
    {
        $dono = $this->novaEmpresa('A');
        [$vende, $parado] = $this->cenario($dono);
        $this->actingAs($dono)->post('/os/balcao');
        $os = Tenant::com($dono->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $vende->id, 'quantidade' => '8', 'valor' => '40,00']);
        $this->post("/os/{$os->id}/acao/concluir");
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '320,00']], 'entregar' => '1'])->assertSessionHasNoErrors();

        // Estoque 4, mínimo 10 => sugestão 6 (média 8 em 90 dias x 30 = 2,7 < mínimo).
        $this->get('/estoque/analise')->assertOk()->assertSee('Óleo 5W30')->assertDontSee('Farol Gol G3');
        $this->get('/estoque/analise?ver=parados')->assertOk()->assertSee('Farol Gol G3');
        $this->get('/estoque/analise?ver=A')->assertOk()->assertSee('Óleo 5W30');

        $this->post('/pedidos-compra', ['itens' => [
            ['produto_id' => $vende->id, 'marcado' => '1', 'quantidade' => '6'],
            ['produto_id' => $parado->id, 'marcado' => '1', 'quantidade' => '1'],
        ]])->assertRedirect(route('pedidos-compra.index'));
        $pedidos = Tenant::com($dono->empresa_id, fn () => PedidoCompra::with('itens')->orderBy('numero')->get());
        $this->assertCount(2, $pedidos);
        $this->assertSame(12000, $pedidos[0]->total_centavos);

        $this->get("/pedidos-compra/{$pedidos[0]->id}")->assertOk()->assertSee('Enviar pelo WhatsApp')->assertSee('120,00');
        $this->get("/pedidos-compra/{$pedidos[0]->id}/imprimir")->assertOk();
        $this->put("/pedidos-compra/{$pedidos[0]->id}", ['itens' => [$pedidos[0]->itens[0]->id => ['quantidade' => '10', 'custo' => '21,00']], 'novo_produto' => 'Farol', 'nova_quantidade' => '1'])->assertSessionHas('ok');
        $p0 = Tenant::com($dono->empresa_id, fn () => $pedidos[0]->fresh('itens'));
        $this->assertCount(2, $p0->itens);
        $this->assertSame(21000 + 15000, $p0->total_centavos);

        $this->post("/pedidos-compra/{$p0->id}/enviado")->assertSessionHas('ok');
        $this->post("/pedidos-compra/{$p0->id}/receber", ['entrada' => 'pedido', 'lancar_conta' => '1', 'vencimento' => today()->addDays(30)->toDateString()])->assertSessionHas('ok');
        $this->assertEquals(14, (float) Tenant::com($dono->empresa_id, fn () => $vende->fresh()->estoque));
        $this->assertSame(36000, Tenant::com($dono->empresa_id, fn () => ContaPagar::where('descricao', 'like', 'Pedido de compra%')->value('valor_centavos')));
        $this->post("/pedidos-compra/{$p0->id}/receber", ['entrada' => 'pedido'])->assertForbidden();

        // Recebido pela nota: não mexe no estoque.
        $this->post("/pedidos-compra/{$pedidos[1]->id}/receber", ['entrada' => 'nota'])->assertSessionHas('ok');
        $this->assertEquals(3, (float) Tenant::com($dono->empresa_id, fn () => $parado->fresh()->estoque)); // 2 + 1 do primeiro pedido
    }

    public function test_pedido_isolado_e_permissao(): void
    {
        $dono = $this->novaEmpresa('A');
        [$vende] = $this->cenario($dono);
        $this->actingAs($dono)->post('/pedidos-compra', ['itens' => [['produto_id' => $vende->id, 'marcado' => '1', 'quantidade' => '2']]]);
        $pedido = Tenant::com($dono->empresa_id, fn () => PedidoCompra::first());

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get("/pedidos-compra/{$pedido->id}")->assertNotFound();
        $this->post('/pedidos-compra', ['itens' => [['produto_id' => $vende->id, 'marcado' => '1', 'quantidade' => '2']]])->assertSessionHasErrors();
        $this->get('/estoque/analise')->assertOk()->assertDontSee('Óleo 5W30');

        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->post("/pedidos-compra/{$pedido->id}/cancelar")->assertForbidden();
    }
}
