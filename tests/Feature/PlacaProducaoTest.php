<?php

namespace Tests\Feature;

use App\Models\PlacaConsulta;
use App\Models\Veiculo;
use App\Services\Placa\ConsultaPlaca;
use App\Services\Placa\PlacaDemonstracao;
use App\Services\Placa\PlacaDesligada;
use App\Services\Placa\ProvedorPlaca;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlacaProducaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_em_producao_sem_chave_nao_inventa_carro(): void
    {
        $this->app['env'] = 'production';
        config(['placa.provedor' => 'demonstracao', 'placa.consultadeplaca.chave' => null]);
        $this->assertInstanceOf(PlacaDesligada::class, app(ProvedorPlaca::class));

        $dono = $this->novaEmpresa();
        $html = $this->actingAs($dono)->getJson('/recepcao/placa?placa=ABC1D23')->assertOk()->assertJsonPath('status', 'novo')->json('html');
        $this->assertStringContainsString('não está ligada', $html);
        foreach (['Volkswagen', 'Corolla', 'Strada', 'Onix', 'HB20', 'Kwid', 'Renegade', 'Civic'] as $falso) {
            $this->assertStringNotContainsString($falso, $html);
        }
        $this->assertSame(0, Tenant::com($dono->empresa_id, fn () => PlacaConsulta::count()));
    }

    public function test_fora_de_producao_continua_a_demonstracao(): void
    {
        config(['placa.provedor' => 'demonstracao', 'placa.consultadeplaca.chave' => null]);
        $this->assertInstanceOf(PlacaDemonstracao::class, app(ProvedorPlaca::class));
    }

    public function test_resposta_inventada_guardada_nao_e_reaproveitada_por_outro_provedor(): void
    {
        $dono = $this->novaEmpresa();
        Tenant::com($dono->empresa_id, fn () => PlacaConsulta::create(['user_id' => $dono->id, 'placa' => 'ABC1D23', 'provedor' => 'demonstracao', 'status' => 'encontrado', 'resposta' => ['placa' => 'ABC1D23', 'marca' => 'Toyota', 'modelo' => 'Corolla'], 'custo_centavos' => 0]));
        $this->actingAs($dono);
        $this->expectException(\App\Services\Placa\ConsultaPlacaIndisponivel::class);
        Tenant::com($dono->empresa_id, fn () => (new ConsultaPlaca(new PlacaDesligada))->buscar('ABC1D23'));
    }

    public function test_comando_aponta_carro_cadastrado_com_dado_inventado(): void
    {
        $dono = $this->novaEmpresa();
        Tenant::com($dono->empresa_id, function () use ($dono) {
            PlacaConsulta::create(['user_id' => $dono->id, 'placa' => 'ABC1D23', 'provedor' => 'demonstracao', 'status' => 'encontrado', 'resposta' => ['placa' => 'ABC1D23', 'marca' => 'Toyota', 'modelo' => 'Corolla'], 'custo_centavos' => 0]);
            Veiculo::create(['placa' => 'ABC1D23', 'marca' => 'Toyota', 'modelo' => 'Corolla']);
            Veiculo::create(['placa' => 'XYZ9K88', 'marca' => 'Fiat', 'modelo' => 'Toro']);
        });
        $this->artisan('autoconfianca:placas-conferir')->expectsOutputToContain('1 carro(s)')->assertSuccessful();
    }
}
