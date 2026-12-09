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

    /** Formato da v3 (exemplo da documentação, valores fictícios). */
    private function resposta(array $dados = [], bool $erro = false, string $msg = 'Consulta efetuada com sucesso'): array
    {
        return ['basico' => ['error' => $erro, 'message' => $erro ? $msg : '', 'dados' => $erro ? [] : array_merge([
            'marcamodelo' => 'VW/CROSSFOX', 'mensagemRetorno' => 'Sem erros.', 'modelo' => 'CROSSFOX', 'marca' => 'VW', 'cor' => 'PRATA',
            'ano' => '2007', 'anoModelo' => '2008', 'municipio' => 'Cidade Teste', 'uf' => 'RS', 'combustivel' => 'Alcool / Gasolina',
            'cmt' => 'exemplo',
        ], $dados)], 'error' => $erro, 'message' => $msg];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['placa.provedor' => 'apiplacas', 'placa.apiplacas.token' => 'token-ficticio', 'placa.apiplacas.url' => 'https://wdapi2.com.br/v3']);
    }

    public function test_le_a_resposta_v3_com_token_no_cabecalho(): void
    {
        Http::fake(['wdapi2.com.br/v3/basico/ABC1D23' => Http::response($this->resposta())]);
        $p = app(ProvedorPlaca::class);
        $this->assertInstanceOf(ApiPlacas::class, $p);
        $d = $p->consultar('ABC1D23');

        $this->assertSame('Vw', $d->marca);
        $this->assertSame('Crossfox', $d->modelo);
        $this->assertSame('VW/CROSSFOX', $d->versao);
        $this->assertSame(2007, $d->anoFabricacao);
        $this->assertSame(2008, $d->anoModelo);
        $this->assertSame('Prata', $d->cor);
        $this->assertSame('Alcool / Gasolina', $d->combustivel);
        $this->assertSame('RS', $d->uf);
        $this->assertFalse($d->rouboFurto);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer token-ficticio') && ! str_contains($r->url(), 'token-ficticio'));
    }

    public function test_endereco_antigo_sem_v3_continua_funcionando(): void
    {
        config(['placa.apiplacas.url' => 'https://wdapi2.com.br']);
        Http::fake(['wdapi2.com.br/v3/basico/*' => Http::response($this->resposta())]);
        $this->assertSame('Crossfox', app(ProvedorPlaca::class)->consultar('ABC1D23')->modelo);
    }

    public function test_nao_encontrado_e_erros(): void
    {
        Http::fake([
            'wdapi2.com.br/v3/basico/NAO1E23' => Http::response($this->resposta([], true, 'Placa não encontrada'), 200),
            'wdapi2.com.br/v3/basico/TOK1E23' => Http::response('Token Invalido', 403),
            'wdapi2.com.br/v3/basico/SAL1D23' => Http::response($this->resposta([], true, 'Sem saldo de créditos'), 200),
        ]);
        $p = app(ProvedorPlaca::class);
        $this->assertNull($p->consultar('NAO1E23'));

        try {
            $p->consultar('TOK1E23');
            $this->fail('deveria falhar');
        } catch (ConsultaPlacaIndisponivel $e) {
            $this->assertStringContainsString('Chave da API Placas', $e->getMessage());
            $this->assertStringContainsString('Token Invalido', $e->getMessage());
            $this->assertStringNotContainsString('token-ficticio', $e->getMessage());
        }
        $this->expectExceptionMessage('créditos');
        $p->consultar('SAL1D23');
    }

    public function test_recepcao_mostra_dados_e_cadastro_ja_vem_preenchido_sem_pagar_duas_vezes(): void
    {
        Http::fake(['wdapi2.com.br/v3/basico/*' => Http::response($this->resposta())]);
        $u = $this->novaEmpresa();
        $this->actingAs($u)->getJson(route('recepcao.buscar', ['placa' => 'abc-1d23']))
            ->assertOk()->assertJsonPath('status', 'novo')->assertSee('Vw Crossfox', false);
        $this->actingAs($u)->get(route('veiculos.create', ['placa' => 'ABC1D23']))
            ->assertOk()->assertSee('value="Crossfox"', false)->assertSee('value="Prata"', false);

        Http::assertSentCount(1);
        $this->assertSame(1, Tenant::com($u->empresa_id, fn () => PlacaConsulta::count()));
    }

    public function test_servico_fora_do_ar_nao_trava_a_recepcao(): void
    {
        Http::fake(['wdapi2.com.br/v3/basico/*' => Http::response('erro', 500)]);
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
        Http::fake(['wdapi2.com.br/v3/basico/ABC1D23' => Http::response($this->resposta())]);

        $this->artisan('autoconfianca:placa-configurar', ['--sem-cache' => true])
            ->expectsQuestion('Cole o token da API Placas (ele não aparece na tela) e aperte Enter', 'novo-token-ficticio')
            ->expectsQuestion('Quanto custa cada consulta? (ex.: R$ 0,03; Enter mantém 0 centavo(s))', 'R$ 0,35')
            ->expectsQuestion('Placa de um carro real para testar agora (gasta 1 consulta; Enter para pular)', 'abc1d23')
            ->expectsOutputToContain('Funcionou: Vw Crossfox 2008 Prata')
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
