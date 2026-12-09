<?php

namespace Tests\Feature;

use App\Models\PlacaConsulta;
use App\Services\Placa\ApiPlacas;
use App\Services\Placa\ConsultaPlacaIndisponivel;
use App\Services\Placa\ProvedorPlaca;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** API Placas (apiplacas.com.br): sempre com Http::fake e dados fictícios. */
class ApiPlacasTest extends TestCase
{
    use RefreshDatabase;

    private function resposta(array $extra = []): array
    {
        return array_merge([
            'MARCA' => 'VW', 'MODELO' => 'GOL 1.6', 'SUBMODELO' => 'GOL', 'VERSAO' => 'POWER 1.6 MI TOTAL FLEX 8V 4P',
            'ano' => '2010', 'anoModelo' => '2011', 'cor' => 'Prata', 'municipio' => 'Cidade Teste', 'uf' => 'SP',
            'situacao' => 'Sem restrição', 'codigoRetorno' => '0', 'mensagemRetorno' => 'Sem erros.',
            'extra' => ['combustivel' => 'Alcool / Gasolina'],
            'fipe' => ['dados' => [
                ['codigo_fipe' => '000000-1', 'texto_valor' => 'R$ 18.000,00', 'score' => 40],
                ['codigo_fipe' => '005340-6', 'texto_valor' => 'R$ 21.345,00', 'score' => 100],
            ]],
        ], $extra);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['placa.provedor' => 'apiplacas', 'placa.apiplacas.token' => 'token-ficticio', 'placa.apiplacas.url' => 'https://wdapi2.com.br']);
    }

    public function test_le_a_resposta_e_usa_a_fipe_de_maior_score(): void
    {
        Http::fake(['wdapi2.com.br/consulta/ABC1D23/token-ficticio' => Http::response($this->resposta())]);
        $p = app(ProvedorPlaca::class);
        $this->assertInstanceOf(ApiPlacas::class, $p);
        $d = $p->consultar('ABC1D23');

        $this->assertSame('Vw', $d->marca);
        $this->assertSame('Gol', $d->modelo);
        $this->assertSame('POWER 1.6 MI TOTAL FLEX 8V 4P', $d->versao);
        $this->assertSame(2010, $d->anoFabricacao);
        $this->assertSame(2011, $d->anoModelo);
        $this->assertSame('Prata', $d->cor);
        $this->assertSame('Alcool / Gasolina', $d->combustivel);
        $this->assertSame('005340-6', $d->fipeCodigo);
        $this->assertSame(2134500, $d->fipeValorCentavos);
        $this->assertFalse($d->rouboFurto);
    }

    public function test_roubo_furto_nao_encontrado_e_erros(): void
    {
        Http::fake([
            'wdapi2.com.br/consulta/ROU1B23/*' => Http::response($this->resposta(['situacao' => 'Roubo/Furto'])),
            'wdapi2.com.br/consulta/NAO1E23/*' => Http::response(['codigoRetorno' => '1', 'mensagemRetorno' => 'Placa não encontrada.'], 200),
            'wdapi2.com.br/consulta/TOK1E23/*' => Http::response(['message' => 'Token inválido'], 401),
            'wdapi2.com.br/consulta/SAL1D23/*' => Http::response(['message' => 'Sem saldo'], 402),
        ]);
        $p = app(ProvedorPlaca::class);
        $this->assertTrue($p->consultar('ROU1B23')->rouboFurto);
        $this->assertNull($p->consultar('NAO1E23'));

        try {
            $p->consultar('TOK1E23');
            $this->fail('deveria falhar');
        } catch (ConsultaPlacaIndisponivel $e) {
            $this->assertStringContainsString('Chave da API Placas', $e->getMessage());
            $this->assertStringNotContainsString('token-ficticio', $e->getMessage());
        }
        $this->expectExceptionMessage('créditos');
        $p->consultar('SAL1D23');
    }

    public function test_recepcao_mostra_dados_e_cadastro_ja_vem_preenchido_sem_pagar_duas_vezes(): void
    {
        Http::fake(['wdapi2.com.br/consulta/*' => Http::response($this->resposta())]);
        $u = $this->novaEmpresa();
        $this->actingAs($u)->getJson(route('recepcao.buscar', ['placa' => 'abc-1d23']))
            ->assertOk()->assertJsonPath('status', 'novo')->assertSee('Vw Gol', false);
        $this->actingAs($u)->get(route('veiculos.create', ['placa' => 'ABC1D23']))
            ->assertOk()->assertSee('value="Gol"', false)->assertSee('value="Prata"', false);

        Http::assertSentCount(1);
        $this->assertSame(1, Tenant::com($u->empresa_id, fn () => PlacaConsulta::count()));
    }

    public function test_servico_fora_do_ar_nao_trava_a_recepcao(): void
    {
        Http::fake(['wdapi2.com.br/consulta/*' => Http::response('erro', 500)]);
        $u = $this->novaEmpresa();
        $html = $this->actingAs($u)->getJson(route('recepcao.buscar', ['placa' => 'ABC1D23']))
            ->assertOk()->assertJsonPath('status', 'novo')->json('html');
        $this->assertStringContainsString('à mão', $html);
    }

    public function test_comando_pede_so_o_token_e_grava_no_env(): void
    {
        $dir = sys_get_temp_dir().'/env-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/.env', "APP_NAME=Teste\nPLACA_PROVEDOR=demonstracao\nAPIPLACAS_TOKEN=\n");
        $this->app->useEnvironmentPath($dir);
        Http::fake(['wdapi2.com.br/consulta/ABC1D23/novo-token-ficticio' => Http::response($this->resposta())]);

        $this->artisan('autoconfianca:placa-configurar', ['--sem-cache' => true])
            ->expectsQuestion('Cole o token da API Placas (ele não aparece na tela) e aperte Enter', 'novo-token-ficticio')
            ->expectsQuestion('Quanto custa cada consulta, em centavos? (ex.: 35 para R$ 0,35; Enter mantém 0)', '35')
            ->expectsQuestion('Placa de um carro real para testar agora (gasta 1 consulta; Enter para pular)', 'abc1d23')
            ->expectsOutputToContain('Funcionou: Vw Gol 2011 Prata')
            ->assertSuccessful();

        $env = file_get_contents($dir.'/.env');
        $this->assertStringContainsString("PLACA_PROVEDOR=apiplacas\n", $env);
        $this->assertStringContainsString("APIPLACAS_TOKEN=novo-token-ficticio\n", $env);
        $this->assertStringContainsString('APIPLACAS_CUSTO_CENTAVOS=35', $env);
        $this->assertStringContainsString('APP_NAME=Teste', $env);
        $this->assertNotEmpty(glob($dir.'/.env.antes-placa-*'));
    }

    public function test_comando_recusa_token_vazio_sem_mexer_no_env(): void
    {
        $dir = sys_get_temp_dir().'/env-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/.env', "PLACA_PROVEDOR=demonstracao\n");
        $this->app->useEnvironmentPath($dir);
        $this->artisan('autoconfianca:placa-configurar', ['--sem-cache' => true])
            ->expectsQuestion('Cole o token da API Placas (ele não aparece na tela) e aperte Enter', '')
            ->assertFailed();
        $this->assertSame("PLACA_PROVEDOR=demonstracao\n", file_get_contents($dir.'/.env'));
    }
}
