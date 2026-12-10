<?php

namespace Tests\Feature;

use App\Models\Caixa;
use App\Models\Cliente;
use App\Models\ContaReceber;
use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\ModoOs;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormasPagamentoTest extends TestCase
{
    use RefreshDatabase;

    private function osAberta($u, int $valorCentavos): OrdemServico
    {
        Empresa::whereKey($u->empresa_id)->update(['os_simples' => true]);
        ModoOs::limpar();
        $v = Tenant::com($u->empresa_id, function () {
            $c = Cliente::create(['nome' => 'Cliente']);

            return Veiculo::create(['placa' => 'ABC1D23', 'modelo' => 'Onix', 'cliente_id' => $c->id]);
        });
        $this->actingAs($u)->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'km_entrada' => '1', 'defeito_relatado' => 'x']);
        $os = Tenant::com($u->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Serviço', 'quantidade' => '1', 'valor' => number_format($valorCentavos / 100, 2, ',', '.')]);

        return $os;
    }

    public function test_cadastrar_e_usar_formas_da_oficina_com_desconto_e_cartao_d1(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->actingAs($dono)->get('/formas-pagamento')->assertOk()->assertSee('Nova forma de pagamento');
        $this->post('/formas-pagamento', ['nome' => 'Mercado Pago = Visa (Crédito)', 'tipo' => 'credito', 'dias_para_receber' => 1])->assertSessionHasNoErrors();
        $this->post('/formas-pagamento', ['nome' => 'Desconto', 'tipo' => 'abatimento'])->assertSessionHasNoErrors();
        $this->post('/formas-pagamento', ['nome' => 'Desconto', 'tipo' => 'pix'])->assertSessionHasErrors('nome');
        [$visa, $desc] = Tenant::com($dono->empresa_id, fn () => [FormaPagamento::where('tipo', 'credito')->first(), FormaPagamento::where('tipo', 'abatimento')->first()]);

        $os = $this->osAberta($dono, 100000);
        $this->get("/os/{$os->id}")->assertSee('Mercado Pago = Visa (Crédito)')->assertSee('data-tipo="credito"', false);

        $this->post("/os/{$os->id}/receber", ['entregar' => '1', 'pagamentos' => [
            ['forma' => 'f:'.$visa->id, 'valor' => '900,00', 'parcelas' => 3],
            ['forma' => 'f:'.$desc->id, 'valor' => '100,00'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('ok');

        Tenant::usar($dono->empresa_id);
        $contas = ContaReceber::withoutGlobalScopes()->where('ordem_servico_id', $os->id)->orderBy('id')->get();
        $cartao = $contas->where('forma', 'credito');
        $this->assertCount(3, $cartao);
        $this->assertSame(90000, (int) $cartao->sum('valor_centavos'));
        $this->assertTrue($cartao->every(fn ($c) => $c->status === 'aberta' && $c->vencimento->isSameDay(today()->addDay())));
        $abat = $contas->firstWhere('forma', 'abatimento');
        $this->assertSame('recebida', $abat->status);
        $this->assertSame('Desconto', $abat->nomeForma());
        $this->assertSame(StatusOs::Entregue, $os->fresh()->status);
        $this->get("/os/{$os->id}/imprimir")->assertSee('Mercado Pago = Visa (Crédito)')->assertSee('Desconto');
        // desconto não entra como recebido no painel
        $this->get('/')->assertSee('Recebido × pago no mês');
    }

    public function test_dinheiro_vai_para_o_caixa_e_isolamento(): void
    {
        $dono = $this->novaEmpresa('A');
        $din = Tenant::com($dono->empresa_id, fn () => FormaPagamento::create(['nome' => 'Dinheiro', 'tipo' => 'dinheiro']));
        $os = $this->osAberta($dono, 5000);
        Tenant::com($dono->empresa_id, fn () => Caixa::create(['user_id' => $dono->id, 'aberto_em' => now(), 'saldo_inicial_centavos' => 0]));
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'f:'.$din->id, 'valor' => '50,00']]])->assertSessionHasNoErrors();
        $this->assertSame(1, Tenant::com($dono->empresa_id, fn () => \App\Models\CaixaMovimento::where('forma', 'dinheiro')->count()));

        // forma de outra empresa não vale aqui, e a tela/edição de outra empresa é bloqueada
        $outro = $this->novaEmpresa('B');
        $os2 = $this->osAberta($outro, 5000);
        $this->post("/os/{$os2->id}/receber", ['pagamentos' => [['forma' => 'f:'.$din->id, 'valor' => '50,00']]])->assertSessionHas('erro');
        $this->put("/formas-pagamento/{$din->id}", ['nome' => 'X', 'tipo' => 'pix'])->assertNotFound();
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->get('/formas-pagamento')->assertForbidden();
    }

    public function test_os_reaberta_recebe_no_credito_parcelado_e_entrega(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->actingAs($dono)->post('/formas-pagamento', ['nome' => 'Mercado Pago = Mastercard (Crédito)', 'tipo' => 'credito', 'dias_para_receber' => 30, 'parcelas_mensais' => 1])->assertSessionHasNoErrors();
        $mc = Tenant::com($dono->empresa_id, fn () => FormaPagamento::where('tipo', 'credito')->first());
        $os = $this->osAberta($dono, 362960);
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'aberto', 'valor' => '3.629,60']], 'entregar' => 1])->assertSessionHasNoErrors();
        $this->post("/os/{$os->id}/acao/ajustar", ['motivo' => 'Cliente vai pagar no cartão'])->assertSessionHas('ok');
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'f:'.$mc->id, 'valor' => '3.629,60', 'parcelas' => 10]], 'entregar' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(StatusOs::Entregue, Tenant::com($dono->empresa_id, fn () => $os->fresh()->status));
        // O texto da parcela cabe na coluna (no MySQL, parcela(10) derrubava "10x no cartão")
        $this->assertGreaterThanOrEqual(mb_strlen('24x no cartão'), $this->tamanhoColuna('contas_receber', 'parcela'));
    }

    private function tamanhoColuna(string $tabela, string $coluna): int
    {
        $sql = \Illuminate\Support\Facades\DB::selectOne("select sql from sqlite_master where type = 'table' and name = ?", [$tabela])->sql;
        preg_match('/"'.$coluna.'" varchar(?:\((\d+)\))?/', $sql, $m);

        return isset($m[1]) ? (int) $m[1] : PHP_INT_MAX;
    }
}
