<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OsFiltrosOrigemTest extends TestCase
{
    use RefreshDatabase;

    private function os($u, string $placa, string $cliente, string $doc, string $modelo, array $extra = []): OrdemServico
    {
        $v = Tenant::com($u->empresa_id, function () use ($placa, $cliente, $doc, $modelo) {
            $c = Cliente::create(['nome' => $cliente, 'cpf_cnpj' => $doc]);

            return Veiculo::create(['placa' => $placa, 'modelo' => $modelo, 'chassi' => '9BWZZZ'.$placa, 'cliente_id' => $c->id]);
        });
        $this->actingAs($u)->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'km_entrada' => '1000'] + $extra)->assertSessionHasNoErrors();

        return Tenant::com($u->empresa_id, fn () => OrdemServico::latest('id')->first());
    }

    public function test_origem_executor_percentuais_e_filtros_da_lista(): void
    {
        $dono = $this->novaEmpresa('A');
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $a = $this->os($dono, 'ABC1D23', 'Maria Souza', '12345678909', 'Onix', ['origem' => 'Indicação', 'mecanico_id' => $mec->id]);
        $this->os($dono, 'XYZ9A87', 'João Lima', '98765432100', 'Toro', ['origem' => 'Google']);
        $this->assertSame('Indicação', $a->origem);
        $this->post('/os', ['veiculo_id' => $a->veiculo_id, 'origem' => 'Rádio'])->assertSessionHasErrors('origem');

        $this->post("/os/{$a->id}/itens", ['tipo' => 'servico', 'descricao' => 'Mão de obra', 'quantidade' => '1', 'valor' => '300,00', 'mecanico_id' => $mec->id]);
        $this->post("/os/{$a->id}/itens", ['tipo' => 'peca', 'descricao' => 'Filtro', 'quantidade' => '1', 'valor' => '100,00']);
        $this->assertSame($mec->id, Tenant::com($dono->empresa_id, fn () => $a->itens()->where('tipo', 'servico')->value('mecanico_id')));
        $this->get("/os/{$a->id}")->assertSee('Como conheceu')->assertSee('Indicação')->assertSee('(25%)')->assertSee('(75%)')->assertSee('Histórico placa');

        $lista = fn (array $q) => $this->get('/os?'.http_build_query(['visao' => 'todas'] + $q))->assertOk();
        $lista(['origem' => 'Indicação'])->assertSee('Maria Souza')->assertDontSee('João Lima');
        $lista(['documento' => '987.654'])->assertSee('João Lima')->assertDontSee('Maria Souza');
        $lista(['veiculo' => 'toro'])->assertSee('João Lima')->assertDontSee('Maria Souza');
        $lista(['responsavel' => $mec->id])->assertSee('Maria Souza')->assertDontSee('João Lima');
        $lista(['situacao' => 'finalizadas'])->assertDontSee('Maria Souza');
        $lista(['de' => now()->addDay()->format('Y-m-d')])->assertSee('Nenhuma OS encontrada');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/os?visao=todas&origem=Indicação')->assertDontSee('Maria Souza');
    }
}
