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

    public function test_imprime_conta_com_todas_as_parcelas_a_pagar_e_a_receber(): void
    {
        $u = $this->novaEmpresa();
        [$p2, $r1] = Tenant::com($u->empresa_id, function () {
            foreach ([1, 2, 3] as $n) {
                $c = ContaPagar::create(['categoria' => 'Aluguel', 'descricao' => "CARTÃO FICTÍCIO [OI-P 21{$n}0 {$n}/3]", 'valor_centavos' => 79130, 'vencimento' => "2026-1{$n}-12", 'status' => $n === 1 ? 'paga' : 'aberta', 'pago_em' => $n === 1 ? now() : null, 'forma_paga' => $n === 1 ? 'pix' : null]);
                $n === 2 && $p2 = $c;
            }
            ContaPagar::create(['categoria' => 'Outros', 'descricao' => 'OUTRA CONTA FICTÍCIA [OI-P 9999 1/3]', 'valor_centavos' => 100, 'vencimento' => '2026-12-01', 'status' => 'aberta']);
            $r1 = ContaReceber::create(['descricao' => 'Acordo fictício', 'parcela' => '1/2', 'grupo' => 'g-ficticio', 'valor_centavos' => 20000, 'vencimento' => '2026-12-10', 'status' => 'aberta', 'forma' => 'aberto']);
            ContaReceber::create(['descricao' => 'Acordo fictício', 'parcela' => '2/2', 'grupo' => 'g-ficticio', 'valor_centavos' => 20000, 'vencimento' => '2027-01-10', 'status' => 'aberta', 'forma' => 'aberto']);

            return [$p2, $r1];
        });

        $this->actingAs($u)->get("/financeiro/pagar/{$p2->id}/imprimir")->assertOk()
            ->assertSee('Contas a Pagar')->assertSee('CARTÃO FICTÍCIO')->assertSee('2/3')->assertSee('3/3')
            ->assertSee('R$ 1.582,60')->assertDontSee('OUTRA CONTA FICTÍCIA')->assertDontSee('[OI-P');
        $this->get("/financeiro/receber/{$r1->id}/imprimir")->assertOk()
            ->assertSee('Contas a Receber')->assertSee('1/2')->assertSee('2/2')->assertSee('R$ 400,00');
        $this->get('/financeiro/pagar')->assertSee(route('pagar.imprimir', $p2), false);

        // Conta a receber que veio do Oficina Inteligente ("[OI 2438 1/2]", sem grupo): junta as parcelas pela marca
        $oi = Tenant::com($u->empresa_id, function () {
            $a = ContaReceber::create(['descricao' => 'Serviço fictício [OI 2438 1/2]', 'parcela' => '1/2', 'valor_centavos' => 1000, 'vencimento' => '2026-12-10', 'status' => 'aberta', 'forma' => 'aberto']);
            ContaReceber::create(['descricao' => 'Serviço fictício [OI 2439 2/2]', 'parcela' => '2/2', 'valor_centavos' => 1000, 'vencimento' => '2027-01-10', 'status' => 'aberta', 'forma' => 'aberto']);

            return $a;
        });
        $this->get("/financeiro/receber/{$oi->id}/imprimir")->assertOk()->assertSee('2/2')->assertSee('R$ 20,00')->assertDontSee('[OI 2438');

        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->get("/financeiro/pagar/{$p2->id}/imprimir")->assertNotFound();
        $this->get("/financeiro/receber/{$r1->id}/imprimir")->assertNotFound();
    }

    public function test_depois_de_lancar_conta_a_pagar_aparece_o_botao_de_imprimir(): void
    {
        $u = $this->novaEmpresa();
        $this->actingAs($u)->from('/financeiro/pagar')->post('/financeiro/pagar', ['categoria' => 'Aluguel', 'descricao' => 'Aluguel fictício', 'valor' => '1.000,00', 'vencimento' => '2027-01-05', 'repetir' => 3])
            ->assertSessionHas('imprimir_conta');
        $id = session('imprimir_conta');
        $this->get('/financeiro/pagar')->assertSee('Imprimir conta lançada')->assertSee(route('pagar.imprimir', $id), false);
        $this->get("/financeiro/pagar/{$id}/imprimir")->assertOk()->assertSee('1/3')->assertSee('3/3')->assertSee('R$ 3.000,00');

        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->get("/financeiro/pagar/{$id}/imprimir")->assertNotFound();
    }
}
