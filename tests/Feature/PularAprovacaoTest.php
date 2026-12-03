<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrcamentoAceite;
use App\Models\OrdemServico;
use App\Models\Produto;
use App\Models\User;
use App\Models\Veiculo;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PularAprovacaoTest extends TestCase
{
    use RefreshDatabase;

    private function osComItem(User $u): OrdemServico
    {
        $v = Tenant::com($u->empresa_id, function () {
            $c = Cliente::create(['nome' => 'Cliente Teste', 'whatsapp' => '(19) 99876-5432']);

            return Veiculo::create(['placa' => 'ABC1D23', 'modelo' => 'Duster', 'marca' => 'Renault', 'cliente_id' => $c->id, 'km_atual' => 50000]);
        });
        $this->actingAs($u)->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'km_entrada' => '50.000', 'defeito_relatado' => 'Revisão'])->assertRedirect();
        $os = Tenant::com($u->empresa_id, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'descricao' => 'Troca de óleo', 'quantidade' => '1', 'valor' => '120,00'])->assertSessionHasNoErrors();

        return $os;
    }

    private function recarregar(OrdemServico $os): OrdemServico
    {
        return Tenant::com($os->empresa_id, fn () => OrdemServico::with('itens')->find($os->id));
    }

    public function test_cliente_ja_aprovou_pula_o_link(): void
    {
        $dono = $this->novaEmpresa();
        $os = $this->osComItem($dono);

        $this->actingAs($dono)->get("/os/{$os->id}")->assertSee('Cliente já aprovou')->assertSee('Serviço já feito');
        $this->post("/os/{$os->id}/acao/aprovar-tudo")->assertSessionHas('ok');

        $os = $this->recarregar($os);
        $this->assertSame(StatusOs::Aprovada, $os->status);
        $this->assertSame('aprovado', $os->itens[0]->situacao);
        $aceite = Tenant::com($dono->empresa_id, fn () => OrcamentoAceite::where('ordem_servico_id', $os->id)->first());
        $this->assertSame('balcao', $aceite->canal);
    }

    public function test_servico_ja_feito_vai_direto_para_pronta(): void
    {
        $dono = $this->novaEmpresa();
        $os = $this->osComItem($dono);

        $this->actingAs($dono)->post("/os/{$os->id}/acao/ja-feito")->assertSessionHas('ok');

        $os = $this->recarregar($os);
        $this->assertSame(StatusOs::Pronta, $os->status);
        $this->assertSame('aprovado', $os->itens[0]->situacao);
        $this->assertSame(12000, $os->total_centavos);
    }

    public function test_permissoes_e_isolamento(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->osComItem($dono);
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->post("/os/{$os->id}/acao/aprovar-tudo")->assertForbidden();
        $this->actingAs($mec)->post("/os/{$os->id}/acao/ja-feito")->assertForbidden();

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->post("/os/{$os->id}/acao/ja-feito")->assertNotFound();
        $this->assertSame(StatusOs::Orcamento, $this->recarregar($os)->status);
    }

    public function test_produto_com_aplicacao_e_busca(): void
    {
        $dono = $this->novaEmpresa('A');
        $this->actingAs($dono)->post('/produtos', ['nome' => 'Filtro de óleo', 'aplicacao' => 'Duster 1.6, Sandero', 'unidade' => 'UN', 'preco' => '35,00'])->assertSessionHasNoErrors();
        $this->get('/produtos?busca=Sandero')->assertSee('Filtro de óleo')->assertSee('Duster 1.6, Sandero');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/produtos?busca=Sandero')->assertDontSee('Filtro de óleo');
        $this->assertSame('Duster 1.6, Sandero', Tenant::com($dono->empresa_id, fn () => Produto::first()->aplicacao));
    }

    public function test_codigo_automatico_e_fabricante_categoria_digitados(): void
    {
        $dono = $this->novaEmpresa('A');
        Tenant::com($dono->empresa_id, fn () => Produto::create(['codigo' => '41', 'nome' => 'Antigo', 'unidade' => 'UN']));
        $this->actingAs($dono)->get('/produtos/create')->assertSee('Automático: 42');

        $this->post('/produtos', ['nome' => 'Vela', 'codigo' => '', 'fabricante_nome' => 'NGK', 'categoria_nome' => 'Ignição', 'unidade' => 'UN'])->assertSessionHasNoErrors();
        $this->post('/produtos', ['nome' => 'Vela 2', 'fabricante_nome' => 'ngk ', 'categoria_nome' => '', 'unidade' => 'UN'])->assertSessionHasNoErrors();

        Tenant::usar($dono->empresa_id);
        $vela = Produto::where('nome', 'Vela')->first();
        $this->assertSame('42', $vela->codigo);
        $this->assertSame('NGK', $vela->fabricante->nome);
        $this->assertSame('Ignição', $vela->categoria->nome);
        $vela2 = Produto::where('nome', 'Vela 2')->first();
        $this->assertSame('43', $vela2->codigo);
        $this->assertSame($vela->fabricante_id, $vela2->fabricante_id);
        $this->assertNull($vela2->categoria_id);

        // outra empresa não enxerga nem reaproveita o fabricante
        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/produtos/create')->assertSee('Automático: 1')->assertDontSee('NGK');
        $this->post('/produtos', ['nome' => 'Vela', 'fabricante_nome' => 'NGK', 'unidade' => 'UN'])->assertSessionHasNoErrors();
        Tenant::usar($outro->empresa_id);
        $this->assertNotSame($vela->fabricante_id, Produto::first()->fabricante_id);
    }

    public function test_comando_gera_codigo_para_produtos_sem_codigo(): void
    {
        $dono = $this->novaEmpresa('A');
        Tenant::com($dono->empresa_id, function () {
            Produto::create(['codigo' => '7', 'nome' => 'Com código', 'unidade' => 'UN']);
            $p = Produto::create(['nome' => 'Lâmpada', 'unidade' => 'UN']);
            $this->assertSame('8', $p->codigo, 'Criado sem código já recebe o próximo.');
            Produto::whereKey($p->id)->update(['codigo' => null]);
        });

        $this->artisan('autoconfianca:gerar-codigos')->assertSuccessful();

        $this->assertSame('8', Tenant::com($dono->empresa_id, fn () => Produto::where('nome', 'Lâmpada')->value('codigo')));
    }

    public function test_impressao_mostra_forma_de_pagamento(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->osComItem($dono); // R$ 120,00
        $this->actingAs($dono)->post("/os/{$os->id}/acao/ja-feito");
        $this->get("/os/{$os->id}/imprimir")->assertSee('a combinar na retirada');

        $this->post("/os/{$os->id}/receber", ['pagamentos' => [
            ['forma' => 'pix', 'valor' => '20,00'],
            ['forma' => 'prazo', 'valor' => '100,00', 'parcelas' => 2, 'vencimento' => now()->addMonth()->format('Y-m-d')],
        ]])->assertSessionHasNoErrors();

        $this->get("/os/{$os->id}/imprimir")->assertOk()
            ->assertSee('Forma de pagamento')->assertSee('Pix')->assertSee('R$ 20,00', false)
            ->assertSee('A prazo (fiado)')->assertSee('em 2x')->assertSee('R$ 100,00', false)
            ->assertDontSee('a combinar na retirada');
    }

    public function test_corrigir_tipo_do_item_sem_voltar_para_aprovacao(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->osComItem($dono);
        $this->actingAs($dono)->post("/os/{$os->id}/acao/aprovar-tudo");
        $item = $this->recarregar($os)->itens[0];

        $this->put("/os/{$os->id}/itens/{$item->id}", ['descricao' => 'Troca de óleo', 'quantidade' => '1', 'valor' => '120,00', 'tipo' => 'peca'])->assertSessionHas('ok');

        $item = $this->recarregar($os)->itens[0];
        $this->assertSame('peca', $item->tipo);
        $this->assertSame('aprovado', $item->situacao);
        $this->assertSame(StatusOs::Aprovada, $this->recarregar($os)->status);

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->put("/os/{$os->id}/itens/{$item->id}", ['descricao' => 'x', 'quantidade' => '1', 'valor' => '1', 'tipo' => 'servico'])->assertNotFound();
    }

    public function test_os_busca_peca_por_aplicacao_e_mostra_disponivel(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->osComItem($dono);
        Tenant::com($dono->empresa_id, fn () => Produto::create(['nome' => 'FILTRO AR', 'aplicacao' => 'Onix 1.0', 'codigo' => '555', 'unidade' => 'UN', 'preco_centavos' => 3240])->forceFill(['estoque' => 5])->save());

        $this->actingAs($dono)->get("/os/{$os->id}")->assertOk()
            ->assertSee('Buscar no estoque')
            ->assertSee('data-busca="FILTRO AR Onix 1.0 555"', false)
            ->assertSee('FILTRO AR (Onix 1.0)')
            ->assertSee('disponível 5 UN');
    }

    public function test_pagamento_em_aberto_vira_conta_a_receber_e_permite_entregar(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->osComItem($dono);
        $this->actingAs($dono)->post("/os/{$os->id}/acao/ja-feito");
        $this->get("/os/{$os->id}")->assertSee('Pagamento em aberto');

        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'aberto', 'valor' => '120,00', 'parcelas' => 5]]])->assertSessionHasNoErrors();

        $contas = Tenant::com($dono->empresa_id, fn () => \App\Models\ContaReceber::withoutGlobalScope('area')->where('ordem_servico_id', $os->id)->get());
        $this->assertCount(1, $contas);
        $this->assertSame('aberto', $contas[0]->forma);
        $this->assertSame(12000, $contas[0]->valor_centavos);
        $this->assertNull($contas[0]->recebido_em);
        $this->assertTrue($contas[0]->vencimento->isToday());

        $this->get("/os/{$os->id}/imprimir")->assertSee('Pagamento em aberto');
        $this->post("/os/{$os->id}/acao/entregar")->assertSessionHas('ok');
        $this->assertSame(StatusOs::Entregue, $this->recarregar($os)->status);
    }

    public function test_fornecedor_no_produto_e_marca_importada_vira_fabricante(): void
    {
        $dono = $this->novaEmpresa('A');
        [$forn, $p] = Tenant::com($dono->empresa_id, fn () => [
            \App\Models\Fornecedor::create(['nome' => 'AUTO PEÇAS ROCHA']),
            Produto::create(['nome' => 'CABO DE VELA', 'marca' => 'NGK', 'unidade' => 'JG']),
        ]);

        $this->actingAs($dono)->get("/produtos/{$p->id}/edit")->assertSee('AUTO PEÇAS ROCHA')->assertSee('value="NGK"', false);
        $this->put("/produtos/{$p->id}", ['nome' => 'CABO DE VELA', 'fornecedor_id' => $forn->id, 'unidade' => 'JG', 'fabricante_nome' => 'NGK'])->assertSessionHasNoErrors();
        $this->get("/produtos/{$p->id}")->assertSee('Fornecedor: AUTO PEÇAS ROCHA');

        // fornecedor de outra empresa é recusado
        $outro = $this->novaEmpresa('B');
        $fornB = Tenant::com($outro->empresa_id, fn () => \App\Models\Fornecedor::create(['nome' => 'OUTRO']));
        $this->actingAs($dono)->put("/produtos/{$p->id}", ['nome' => 'CABO DE VELA', 'fornecedor_id' => $fornB->id, 'unidade' => 'JG'])->assertSessionHasErrors('fornecedor_id');

        // comando liga marca de texto a fabricante
        $q = Tenant::com($dono->empresa_id, fn () => Produto::create(['nome' => 'VELA', 'marca' => 'ngk', 'unidade' => 'UN']));
        $this->artisan('autoconfianca:marcas-para-fabricantes')->assertSuccessful();
        Tenant::usar($dono->empresa_id);
        $this->assertSame('NGK', $q->fresh()->fabricante->nome);
        $this->assertSame(1, \App\Models\Fabricante::where('nome', 'like', 'ngk')->count());
    }
}
