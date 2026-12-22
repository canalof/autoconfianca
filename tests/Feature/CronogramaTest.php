<?php

namespace Tests\Feature;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\Empresa;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cronograma de pagamentos e recebimentos (tela e impressão) e texto padrão dos orçamentos. */
class CronogramaTest extends TestCase
{
    use RefreshDatabase;

    public function test_cronograma_lista_o_periodo_dia_a_dia_filtra_e_imprime(): void
    {
        $this->travelTo('2026-12-22 10:00:00');
        $u = $this->novaEmpresa();
        Tenant::com($u->empresa_id, function () {
            ContaReceber::create(['descricao' => 'OS 00099 fictícia', 'valor_centavos' => 50000, 'vencimento' => '2026-12-23', 'status' => 'aberta', 'forma' => 'aberto']);
            ContaPagar::create(['categoria' => 'outros', 'descricao' => 'Cartão fictício [OI-P 2118 3/15]', 'documento' => 'FAT-1', 'valor_centavos' => 30000, 'vencimento' => '2026-12-23', 'status' => 'aberta']);
            ContaPagar::create(['categoria' => 'outros', 'descricao' => 'Aluguel fictício', 'valor_centavos' => 90000, 'vencimento' => '2027-01-10', 'status' => 'aberta']);
            ContaPagar::create(['categoria' => 'outros', 'descricao' => 'Já paga fictícia', 'valor_centavos' => 1000, 'vencimento' => '2026-12-05', 'status' => 'paga', 'pago_em' => now()]);
        });

        $this->actingAs($u)->get('/financeiro/cronograma')->assertOk()
            ->assertSee('OS 00099 fictícia')->assertSee('Cartão fictício')->assertSee('3/15')
            ->assertDontSee('[OI-P 2118 3/15]')->assertDontSee('Aluguel fictício')->assertDontSee('Já paga fictícia')
            ->assertSee('R$ 500,00')->assertSee('R$ 300,00')->assertSee('R$ 200,00');

        $this->get('/financeiro/cronograma?de=2026-12-01&ate=2027-01-31&tipo=pagar&situacao=todas')->assertOk()
            ->assertSee('Aluguel fictício')->assertSee('Já paga fictícia')->assertDontSee('OS 00099 fictícia');

        $this->get('/financeiro/cronograma?busca=cart%C3%A3o&imprimir=1')->assertOk()
            ->assertSee('Cronograma de pagamentos e recebimentos')->assertSee('Cartão fictício')->assertDontSee('OS 00099 fictícia');

        // Outra oficina não vê as contas desta
        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->get('/financeiro/cronograma?de=2026-12-01&ate=2027-01-31&situacao=todas')->assertOk()
            ->assertDontSee('Cartão fictício')->assertDontSee('OS 00099 fictícia');
    }

    public function test_texto_padrao_sai_no_orcamento_impresso_enquanto_a_os_esta_aberta(): void
    {
        $u = $this->novaEmpresa();
        Empresa::whereKey($u->empresa_id)->first()->update(['orcamento_observacoes' => "Este orçamento é válido por 10 dias.\nObservação: mão de obra com peças da oficina."]);
        $cliente = $this->actingAs($u)->post('/clientes', ['nome' => 'Cliente Fictício', 'tipo_pessoa' => 'PF']);
        $this->post('/os/balcao');
        $os = Tenant::com($u->empresa_id, fn () => \App\Models\OrdemServico::latest('id')->firstOrFail());
        $this->get("/os/{$os->id}/imprimir")->assertOk()->assertSee('Este orçamento é válido por 10 dias.')->assertSee('mão de obra com peças da oficina');

        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->post('/os/balcao');
        $os2 = Tenant::com($outro->empresa_id, fn () => \App\Models\OrdemServico::latest('id')->firstOrFail());
        $this->get("/os/{$os2->id}/imprimir")->assertOk()->assertDontSee('Este orçamento é válido por 10 dias.');
    }
}
