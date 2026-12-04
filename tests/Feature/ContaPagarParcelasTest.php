<?php

namespace Tests\Feature;

use App\Models\ContaPagar;
use App\Models\Fornecedor;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContaPagarParcelasTest extends TestCase
{
    use RefreshDatabase;

    public function test_boleto_parcelado_com_datas_e_valores_editados(): void
    {
        $dono = $this->novaEmpresa('A');
        $forn = Tenant::com($dono->empresa_id, fn () => Fornecedor::create(['nome' => 'Auto Peças Rocha']));

        $this->actingAs($dono)->get('/financeiro/pagar')->assertSee('Dividir em parcelas');
        $this->post('/financeiro/pagar', [
            'descricao' => 'NF 123', 'categoria' => 'Peças e fornecedores', 'fornecedor_id' => $forn->id, 'documento' => '123',
            'valor' => '1.000,00', 'vencimento' => '2027-01-10',
            'parcelas' => [
                ['vencimento' => '2027-01-10', 'valor' => '300,00'],
                ['vencimento' => '2027-02-15', 'valor' => '350,00'],
                ['vencimento' => '2027-03-10', 'valor' => '350,00'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('ok', '3 parcelas lançadas.');

        $contas = Tenant::com($dono->empresa_id, fn () => ContaPagar::withoutGlobalScopes()->where('empresa_id', $dono->empresa_id)->orderBy('vencimento')->get());
        $this->assertSame([30000, 35000, 35000], $contas->pluck('valor_centavos')->all());
        $this->assertSame('2027-02-15', $contas[1]->vencimento->format('Y-m-d'));
        $this->assertSame('NF 123 (2/3)', $contas[1]->descricao);
        $this->assertSame($forn->id, $contas[2]->fornecedor_id);

        // alterar uma parcela em aberto
        $this->put("/financeiro/pagar/{$contas[1]->id}", ['vencimento' => '2027-02-20', 'valor' => '360,50'])->assertSessionHas('ok');
        $c = $contas[1]->fresh();
        $this->assertSame(36050, $c->valor_centavos);
        $this->assertSame('2027-02-20', $c->vencimento->format('Y-m-d'));
    }

    public function test_parcela_invalida_paga_permissao_e_isolamento(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->actingAs($dono)->post('/financeiro/pagar', [
            'descricao' => 'X', 'categoria' => 'Peças e fornecedores', 'valor' => '100,00', 'vencimento' => '2027-01-10',
            'parcelas' => [['vencimento' => '2027-01-10', 'valor' => '100,00'], ['vencimento' => '', 'valor' => '0']],
        ])->assertSessionHasErrors();
        $this->assertSame(0, ContaPagar::withoutGlobalScopes()->count());

        $conta = Tenant::com($dono->empresa_id, fn () => ContaPagar::create(['categoria' => 'Peças e fornecedores', 'descricao' => 'Y', 'valor_centavos' => 5000, 'vencimento' => '2027-01-10', 'status' => 'paga']));
        $this->put("/financeiro/pagar/{$conta->id}", ['vencimento' => '2027-01-11', 'valor' => '10,00'])->assertSessionHas('erro');

        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->put("/financeiro/pagar/{$conta->id}", ['vencimento' => '2027-01-11', 'valor' => '10,00'])->assertForbidden();

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->put("/financeiro/pagar/{$conta->id}", ['vencimento' => '2027-01-11', 'valor' => '10,00'])->assertNotFound();
    }
}
