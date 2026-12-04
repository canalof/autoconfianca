<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListasFiltrosTest extends TestCase
{
    use RefreshDatabase;

    public function test_filtros_de_produtos_e_financeiro(): void
    {
        $dono = $this->novaEmpresa('A');
        Tenant::com($dono->empresa_id, function () {
            $rocha = Fornecedor::create(['nome' => 'Rocha']);
            Produto::create(['nome' => 'Vela NGK', 'unidade' => 'UN', 'fornecedor_id' => $rocha->id, 'localizacao' => 'B3', 'referencia_fabricante' => 'BKR6']);
            Produto::create(['nome' => 'Filtro de ar', 'unidade' => 'UN', 'localizacao' => 'A1']);
            $c = Cliente::create(['nome' => 'Maria Souza']);
            ContaReceber::create(['cliente_id' => $c->id, 'descricao' => 'OS 1', 'valor_centavos' => 10000, 'vencimento' => today(), 'forma' => 'aberto']);
            ContaReceber::create(['descricao' => 'Outra', 'valor_centavos' => 5000, 'vencimento' => today()->addDays(40), 'forma' => 'prazo']);
            ContaPagar::create(['categoria' => 'Aluguel', 'descricao' => 'Aluguel do galpão', 'documento' => 'DOC9', 'valor_centavos' => 200000, 'vencimento' => today()->addDays(3)]);
            ContaPagar::create(['categoria' => 'Outros', 'descricao' => 'Provedor Zeta', 'valor_centavos' => 10000, 'vencimento' => today()->addDays(20)]);

            return $rocha;
        });
        $rocha = Tenant::com($dono->empresa_id, fn () => Fornecedor::first());

        $this->actingAs($dono)->get('/produtos?fornecedor='.$rocha->id)->assertSee('Vela NGK')->assertDontSee('Filtro de ar')->assertSee('BKR6');
        $this->get('/produtos?local=A1')->assertSee('Filtro de ar')->assertDontSee('Vela NGK');

        $this->get('/financeiro/receber?periodo=hoje')->assertSee('Maria Souza')->assertDontSee('Outra')->assertSee('R$ 100,00', false);
        $this->get('/financeiro/receber?busca=maria')->assertSee('Maria Souza')->assertDontSee('Outra');
        $this->get('/financeiro/pagar?periodo=semana')->assertSee('Aluguel do galpão')->assertDontSee('Provedor Zeta');
        $this->get('/financeiro/pagar?busca=DOC9')->assertSee('Aluguel do galpão')->assertDontSee('Provedor Zeta');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/financeiro/receber?busca=maria')->assertDontSee('Maria Souza');
        $this->get('/produtos?fornecedor='.$rocha->id)->assertDontSee('Vela NGK');
    }
}
