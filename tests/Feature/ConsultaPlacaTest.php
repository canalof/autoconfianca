<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\PlacaConsulta;
use App\Models\Veiculo;
use App\Services\Placa\ConsultaDePlacaNet;
use App\Services\Placa\ConsultaPlacaIndisponivel;
use App\Services\Placa\ProvedorPlaca;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ConsultaPlacaTest extends TestCase
{
    use RefreshDatabase;

    private function usarApiReal(): void
    {
        config(['placa.provedor' => 'consultadeplaca', 'placa.consultadeplaca.chave' => 'chave-teste']);
        $this->app->forgetInstance(ProvedorPlaca::class);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function respostaEncontrada(): array
    {
        return [
            'result' => 'found',
            'vehicle' => [
                'brand' => 'VOLKSWAGEN', 'model' => 'GOL', 'version' => '1.0 MPI', 'manufacture_year' => 2018, 'model_year' => '2019',
                'color' => 'PRATA', 'fuel' => 'FLEX', 'city' => 'CAMPINAS', 'state' => 'sp', 'theft' => false,
                'fipe' => ['code' => '005340-6', 'amount' => '48900.00'],
            ],
        ];
    }

    public function test_placa_ja_cadastrada_abre_a_ficha_sem_gastar_consulta(): void
    {
        $this->usarApiReal();
        Http::fake();
        $u = $this->novaEmpresa();
        Tenant::com($u->empresa_id, function () {
            $c = Cliente::create(['nome' => 'Mariana']);
            Veiculo::create(['placa' => 'FTR4E21', 'modelo' => 'HB20', 'cliente_id' => $c->id]);
        });

        // digitada no formato antigo equivalente
        $this->actingAs($u)->getJson('/recepcao/placa?placa=ftr-4421')
            ->assertOk()->assertJson(['status' => 'cadastrado'])
            ->assertJsonPath('html', fn ($h) => str_contains($h, 'Mariana'));

        Http::assertNothingSent();
    }

    public function test_placa_invalida(): void
    {
        $this->actingAs($this->novaEmpresa())->getJson('/recepcao/placa?placa=XX12')
            ->assertStatus(422)->assertJson(['status' => 'invalida']);
    }

    public function test_dados_mapeados_do_provedor(): void
    {
        $this->usarApiReal();
        Http::fake(['consultadeplaca.net/*' => Http::response($this->respostaEncontrada(), 201)]);

        $d = $this->app->make(ConsultaDePlacaNet::class, ['chave' => 'x', 'url' => 'https://consultadeplaca.net/api/v1', 'custoCentavos' => 7])
            ->consultar('BRA2E19');

        $this->assertSame('Volkswagen', $d->marca);
        $this->assertSame('Gol', $d->modelo);
        $this->assertSame(2019, $d->anoModelo);
        $this->assertSame('SP', $d->uf);
        $this->assertSame(4890000, $d->fipeValorCentavos);
    }

    public function test_quem_nao_tem_permissao_nao_gasta_consulta(): void
    {
        $this->usarApiReal();
        Http::fake();
        $dono = $this->novaEmpresa();
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);

        $this->actingAs($mec)->getJson('/recepcao/placa?placa=BRA2E19')->assertOk()->assertJson(['status' => 'novo']);
        Http::assertNothingSent();
    }

    public function test_falha_de_conexao_vira_aviso_amigavel(): void
    {
        $this->usarApiReal();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->expectException(ConsultaPlacaIndisponivel::class);
        $this->app->make(ConsultaDePlacaNet::class, ['chave' => 'x', 'url' => 'https://consultadeplaca.net/api/v1', 'custoCentavos' => 7])
            ->consultar('BRA2E19');
    }

    public function test_sem_consulta_externa_ligada_recepcao_usa_so_o_historico_do_sistema(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $this->app->bind(\App\Services\Placa\ProvedorPlaca::class, fn () => new \App\Services\Placa\PlacaDesligada);
        $u = $this->novaEmpresa();
        \App\Support\Tenant::com($u->empresa_id, fn () => \App\Models\HistoricoOsAnterior::create(['numero' => 1500, 'data' => '2025-03-10', 'cliente_nome' => 'CLIENTE ANTIGO', 'placa' => 'BRA2E19', 'veiculo' => 'ONIX LT', 'status' => 'Finalizada', 'total_centavos' => 10000, 'itens' => []]));

        $html = $this->actingAs($u)->getJson('/recepcao/placa?placa=BRA2E19')->assertOk()->assertJsonPath('status', 'novo')->json('html');
        $this->assertStringContainsString('ONIX LT', $html);
        $this->assertStringContainsString('OS 1500', $html);
        $this->assertSame(0, \App\Support\Tenant::com($u->empresa_id, fn () => PlacaConsulta::count()));
        $this->get('/veiculos/create?placa=BRA2E19')->assertOk()->assertSee('ONIX LT');

        $html = $this->getJson('/recepcao/placa?placa=QWE1R23')->assertOk()->json('html');
        $this->assertStringContainsString('Placa nova', $html);
        $this->assertStringContainsString('Primeira visita', $html);

        $outra = $this->novaEmpresa('Outra');
        $html = $this->actingAs($outra)->getJson('/recepcao/placa?placa=BRA2E19')->assertOk()->json('html');
        $this->assertStringNotContainsString('ONIX LT', $html);
    }
}
