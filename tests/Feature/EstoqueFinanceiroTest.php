<?php

namespace Tests\Feature;

use App\Models\Caixa;
use App\Models\Cliente;
use App\Models\Comissao;
use App\Models\Compra;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\Fornecedor;
use App\Models\Lembrete;
use App\Models\OrdemServico;
use App\Models\Produto;
use App\Models\Servico;
use App\Models\User;
use App\Models\Veiculo;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EstoqueFinanceiroTest extends TestCase
{
    use RefreshDatabase;

    private function xml(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('nota.xml', file_get_contents(base_path('tests/Fixtures/nfe-compra.xml')));
    }

    private function em(User $u, callable $fn): mixed
    {
        return Tenant::com($u->empresa_id, $fn);
    }

    /** OS pronta com 1 serviço (R$ 100) e 2 unidades de uma peça do estoque (R$ 50 cada). */
    private function osPronta(User $u): OrdemServico
    {
        [$v, $p, $s] = $this->em($u, function () {
            $c = Cliente::create(['nome' => 'Ana Lima', 'cpf_cnpj' => '52998224725', 'whatsapp' => '(19) 99999-1111']);
            $v = Veiculo::create(['placa' => 'ABC1D23', 'modelo' => 'Onix', 'cliente_id' => $c->id, 'km_atual' => 30000]);
            $p = Produto::create(['nome' => 'Filtro de óleo', 'ncm' => '84212300', 'preco_centavos' => 5000, 'custo_centavos' => 2000, 'estoque_minimo' => 1]);
            $p->movimentar(5, 'entrada', 'manual');
            $s = Servico::create(['nome' => 'Troca de óleo', 'preco_centavos' => 10000, 'revisao_meses' => 6, 'revisao_km' => 10000]);

            return [$v, $p, $s];
        });
        $mec = $this->usuarioNaMesmaEmpresa($u, Perfil::Mecanico);
        $mec->update(['comissao_percentual' => 10]);

        $this->actingAs($u)->post('/os', ['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'km_entrada' => '31000', 'mecanico_id' => $mec->id]);
        $os = $this->em($u, fn () => OrdemServico::latest('id')->first());
        $this->post("/os/{$os->id}/itens", ['tipo' => 'servico', 'servico_id' => $s->id, 'quantidade' => 1, 'valor' => '']);
        $this->post("/os/{$os->id}/itens", ['tipo' => 'peca', 'produto_id' => $p->id, 'quantidade' => 2, 'valor' => '']);
        $os = $this->em($u, fn () => OrdemServico::with('itens')->find($os->id));
        $this->post("/os/{$os->id}/acao/aprovar", ['itens' => $os->itens->pluck('id')->all()]);
        $this->post("/os/{$os->id}/acao/iniciar");
        $this->post("/os/{$os->id}/acao/concluir");

        return $this->em($u, fn () => OrdemServico::with('itens')->find($os->id));
    }

    // ---------- Estoque e compras ----------

    public function test_importa_xml_reconhece_e_lanca_estoque_e_contas_a_pagar(): void
    {
        Storage::fake('local');
        $u = $this->novaEmpresa();
        $existente = $this->em($u, fn () => Produto::create(['nome' => 'Pastilha HB20', 'codigo_barras' => '7891234567895', 'preco_centavos' => 18900]));

        $this->actingAs($u)->post('/compras', ['xml' => $this->xml()])->assertRedirect();
        $compra = $this->em($u, fn () => Compra::with('itens', 'fornecedor')->first());

        $this->assertSame('4521', $compra->numero);
        $this->assertSame('rascunho', $compra->status);
        $this->assertSame(102800, $compra->total_centavos);
        $this->assertSame('11444777000161', $compra->fornecedor->cpf_cnpj);
        $this->assertSame($existente->id, $compra->itens[0]->produto_id, 'reconhece pelo código de barras');
        $this->assertNull($compra->itens[1]->produto_id);
        $this->assertNull($compra->itens[1]->codigo_barras, 'SEM GTIN não é código de barras');
        Storage::disk('local')->assertExists($compra->xml_caminho);

        $this->post("/compras/{$compra->id}/lancar", [
            'produto' => [$compra->itens[0]->id => $existente->id, $compra->itens[1]->id => 'novo'],
            'preco' => [$compra->itens[1]->id => '45,00'],
        ])->assertSessionHasNoErrors();

        $this->em($u, function () use ($existente, $compra) {
            $this->assertSame(4.0, (float) $existente->fresh()->estoque);
            $this->assertSame(9800, $existente->fresh()->custo_centavos);
            $oleo = Produto::where('nome', 'OLEO MOTOR 5W30 SINT 1L')->first();
            $this->assertSame(24.0, (float) $oleo->estoque);
            $this->assertSame(4500, $oleo->preco_centavos);
            $this->assertSame('27101932', $oleo->ncm);
            $this->assertSame([51400, 51400], ContaPagar::orderBy('vencimento')->pluck('valor_centavos')->all());
            $this->assertSame('lancada', $compra->fresh()->status);
        });

        // mesma nota de novo: recusada
        $this->post('/compras', ['xml' => $this->xml()])->assertSessionHas('erro');
        // não lança duas vezes
        $this->post("/compras/{$compra->id}/lancar")->assertSessionHas('erro');
    }

    public function test_aprende_o_codigo_do_fornecedor_para_a_proxima_nota(): void
    {
        Storage::fake('local');
        $u = $this->novaEmpresa();
        $this->actingAs($u)->post('/compras', ['xml' => $this->xml()]);
        $compra = $this->em($u, fn () => Compra::with('itens')->first());
        $this->post("/compras/{$compra->id}/lancar");

        // segunda nota do mesmo fornecedor, outra chave
        $xml2 = str_replace(['45211000045210', '<nNF>4521'], ['45221000045229', '<nNF>4522'], file_get_contents(base_path('tests/Fixtures/nfe-compra.xml')));
        $this->post('/compras', ['xml' => UploadedFile::fake()->createWithContent('n2.xml', $xml2)]);
        $nova = $this->em($u, fn () => Compra::with('itens')->latest('id')->first());

        $this->assertNotNull($nova->itens[1]->produto_id, 'o óleo agora é reconhecido pelo código do fornecedor');
        $this->assertSame($this->em($u, fn () => $compra->fresh()->itens[1]->produto_id), $nova->itens[1]->produto_id);
    }

    public function test_xml_invalido_mostra_erro_amigavel(): void
    {
        $u = $this->novaEmpresa();
        $this->actingAs($u)->post('/compras', ['xml' => UploadedFile::fake()->createWithContent('x.xml', '<html>não é nota</html>')])
            ->assertSessionHas('erro', 'Este XML não é de uma NF-e.');
    }

    public function test_contagem_de_inventario_ajusta_o_saldo(): void
    {
        $u = $this->novaEmpresa();
        $p = $this->em($u, fn () => Produto::create(['nome' => 'Fluido', 'estoque_minimo' => 3]));
        $this->actingAs($u)->post("/produtos/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => '10', 'observacao' => 'Compra no balcão']);
        $this->post("/produtos/{$p->id}/movimentar", ['tipo' => 'contagem', 'quantidade' => '7', 'observacao' => 'Inventário mensal']);

        $this->em($u, function () use ($p) {
            $p = $p->fresh();
            $this->assertSame(7.0, (float) $p->estoque);
            $this->assertSame([-3.0, 10.0], $p->movimentos->pluck('quantidade')->map(fn ($q) => (float) $q)->all());
            $this->assertFalse($p->noMinimo());
            $this->assertSame(0, Produto::abaixoDoMinimo()->count());
        });
        $this->post("/produtos/{$p->id}/movimentar", ['tipo' => 'perda', 'quantidade' => '4', 'observacao' => 'Embalagem furada']);
        $this->assertSame(1, $this->em($u, fn () => Produto::abaixoDoMinimo()->count()));
    }

    // ---------- Pagamento, entrega, comissão, lembrete ----------

    public function test_entrega_baixa_estoque_gera_comissao_e_lembrete(): void
    {
        $u = $this->novaEmpresa();
        $os = $this->osPronta($u);
        $this->assertSame(20000, $os->total_centavos);

        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '200,00']], 'entregar' => 1])->assertSessionHasNoErrors();

        $this->em($u, function () use ($os) {
            $os = $os->fresh();
            $this->assertSame(StatusOs::Entregue, $os->status);
            $this->assertSame(3.0, (float) Produto::first()->estoque);
            $this->assertTrue($os->itens()->where('tipo', 'peca')->first()->estoque_baixado);

            $c = Comissao::first();
            $this->assertSame(10000, $c->base_centavos);
            $this->assertSame(1000, $c->valor_centavos);

            $l = Lembrete::first();
            $this->assertSame('Troca de óleo', $l->descricao);
            $this->assertSame(today()->addMonths(6)->toDateString(), $l->data_prevista->toDateString());
            $this->assertSame(41000, $l->km_previsto);
            $this->assertSame(['recebida'], ContaReceber::pluck('status')->all());
        });
    }

    public function test_lembrete_nasce_pelos_itens_da_os_mesmo_sem_o_servico_do_catalogo(): void
    {
        $u = $this->novaEmpresa();
        $this->artisan('autoconfianca:servicos-padrao')->assertSuccessful();
        $os = $this->osPronta($u); // serviço "Troca de óleo" (6 meses) + peça "Filtro de óleo"
        $this->em($u, fn () => $os->itens()->create(['tipo' => 'servico', 'descricao' => 'ALINHAMENTO + BALANCEAMENTO', 'quantidade' => 1,
            'valor_unitario_centavos' => 0, 'situacao' => 'aprovado']));
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '200,00']], 'entregar' => 1])->assertSessionHasNoErrors();

        $nomes = $this->em($u, fn () => Lembrete::orderBy('descricao')->pluck('descricao')->all());
        // "Troca de óleo" do catálogo já cobre o filtro de óleo; o alinhamento foi reconhecido pela descrição
        $this->assertSame(['Alinhamento e balanceamento', 'Troca de óleo'], $nomes);
        $this->assertSame(today()->addMonths(6)->toDateString(), $this->em($u, fn () => Lembrete::where('descricao', 'Alinhamento e balanceamento')->value('data_prevista'))->toDateString());

        $outra = $this->novaEmpresa('Outra');
        $this->assertSame(0, $this->em($outra, fn () => Lembrete::count()));
    }

    public function test_pagamento_dividido_com_parcelas_e_exigencia_do_caixa_para_dinheiro(): void
    {
        $u = $this->novaEmpresa();
        $os = $this->osPronta($u);

        // soma errada
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '150,00']]])->assertSessionHas('erro');
        // dinheiro sem caixa aberto
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'dinheiro', 'valor' => '200,00']]])->assertSessionHas('erro', 'Abra o caixa para receber em dinheiro.');

        $this->post('/caixa/abrir', ['troco' => '50,00']);
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [
            ['forma' => 'dinheiro', 'valor' => '50,00'],
            ['forma' => 'prazo', 'valor' => '150,00', 'parcelas' => 3, 'vencimento' => '2026-12-10'],
        ]])->assertSessionHasNoErrors();

        $this->em($u, function () {
            $abertas = ContaReceber::where('status', 'aberta')->orderBy('vencimento')->get();
            $this->assertSame([5000, 5000, 5000], $abertas->pluck('valor_centavos')->all());
            $this->assertSame(['2026-12-10', '2027-01-10', '2027-02-10'], $abertas->map(fn ($c) => $c->vencimento->toDateString())->all());
            $this->assertSame(['1/3', '2/3', '3/3'], $abertas->pluck('parcela')->all());
            $this->assertSame(10000, Caixa::aberto()->dinheiroEsperado());
        });

        // não recebe duas vezes
        $this->post("/os/{$os->id}/receber", ['pagamentos' => [['forma' => 'pix', 'valor' => '200,00']]])->assertSessionHas('erro');

        // recebe uma parcela depois, no pix
        $parcela = $this->em($u, fn () => ContaReceber::where('status', 'aberta')->orderBy('vencimento')->first());
        $this->post("/financeiro/receber/{$parcela->id}/receber", ['forma' => 'pix'])->assertSessionHasNoErrors();
        $this->assertSame('recebida', $this->em($u, fn () => $parcela->fresh()->status));
    }

    public function test_caixa_sangria_pagamento_e_fechamento_com_diferenca(): void
    {
        $u = $this->novaEmpresa();
        $this->actingAs($u)->post('/caixa/abrir', ['troco' => '100,00']);
        $this->post('/caixa/movimento', ['tipo' => 'sangria', 'valor' => '500,00', 'descricao' => 'banco'])->assertSessionHas('erro');
        $this->post('/caixa/movimento', ['tipo' => 'suprimento', 'valor' => '50,00', 'descricao' => 'troco']);
        $this->post('/caixa/movimento', ['tipo' => 'sangria', 'valor' => '30,00', 'descricao' => 'café']);

        $conta = $this->em($u, fn () => ContaPagar::create(['categoria' => 'Outros', 'descricao' => 'Gás', 'valor_centavos' => 2000, 'vencimento' => today()]));
        $this->post("/financeiro/pagar/{$conta->id}/pagar", ['forma' => 'dinheiro'])->assertSessionHasNoErrors();
        $this->assertSame(10000, $this->em($u, fn () => Caixa::aberto()->dinheiroEsperado())); // 100 + 50 - 30 - 20

        $this->post('/caixa/fechar', ['contado' => '95,00'])->assertSessionHas('erro', 'Caixa fechado com diferença de R$ 5,00 a menos.');
        $this->em($u, function () {
            $this->assertNull(Caixa::aberto());
            $c = Caixa::first();
            $this->assertSame([10000, 9500], [$c->dinheiro_esperado_centavos, $c->dinheiro_contado_centavos]);
        });
    }

    public function test_conta_fixa_repetida_por_meses(): void
    {
        $u = $this->novaEmpresa();
        $this->actingAs($u)->post('/financeiro/pagar', ['descricao' => 'Aluguel', 'categoria' => 'Aluguel', 'valor' => '3.500,00', 'vencimento' => '2026-11-10', 'repetir' => 3])->assertSessionHasNoErrors();
        $this->assertSame(['Aluguel (1/3)', 'Aluguel (2/3)', 'Aluguel (3/3)'], $this->em($u, fn () => ContaPagar::orderBy('vencimento')->pluck('descricao')->all()));
    }

    // ---------- Permissões e isolamento ----------

    public function test_permissoes_dos_novos_modulos(): void
    {
        $dono = $this->novaEmpresa();
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $estoq = $this->usuarioNaMesmaEmpresa($dono, Perfil::Estoquista);
        $caixa = $this->usuarioNaMesmaEmpresa($dono, Perfil::Caixa);

        $this->actingAs($mec);
        $this->get('/produtos')->assertOk();
        $this->get('/caixa')->assertForbidden();
        $this->get('/financeiro/receber')->assertForbidden();
        $this->get('/notas')->assertForbidden();
        $this->post('/compras', [])->assertForbidden();

        $this->actingAs($estoq);
        $this->get('/compras')->assertOk();
        $this->get('/caixa')->assertForbidden();

        $this->actingAs($caixa);
        $this->get('/caixa')->assertOk();
        $this->get('/financeiro/pagar')->assertOk();
        $this->get('/financeiro/comissoes')->assertForbidden();
        $this->get('/produtos/create')->assertForbidden();
    }

    public function test_dados_de_outra_empresa_nao_aparecem(): void
    {
        Storage::fake('local');
        $a = $this->novaEmpresa('A');
        $b = $this->novaEmpresa('B');
        $this->actingAs($b)->post('/compras', ['xml' => $this->xml()]);
        $compraB = $this->em($b, fn () => Compra::first());
        $prodB = $this->em($b, fn () => Produto::create(['nome' => 'Peça da B']));
        $contaB = $this->em($b, fn () => ContaPagar::create(['categoria' => 'Outros', 'descricao' => 'Da B', 'valor_centavos' => 100, 'vencimento' => today()]));

        $this->actingAs($a);
        $this->get("/compras/{$compraB->id}")->assertNotFound();
        $this->get("/produtos/{$prodB->id}")->assertNotFound();
        $this->post("/financeiro/pagar/{$contaB->id}/pagar", ['forma' => 'pix'])->assertNotFound();
        $this->get('/produtos')->assertDontSee('Peça da B');
        $this->get('/financeiro/pagar')->assertDontSee('Da B');

        // A pode importar a mesma nota (é outra empresa)
        $this->post('/compras', ['xml' => $this->xml()])->assertSessionMissing('erro');
        $this->assertSame(1, $this->em($a, fn () => Fornecedor::count()));
    }

    public function test_telas_abrem(): void
    {
        $u = $this->novaEmpresa();
        $os = $this->osPronta($u);
        $p = $this->em($u, fn () => Produto::first());
        foreach (['/', "/os/{$os->id}", '/produtos', '/produtos/create', "/produtos/{$p->id}", "/produtos/{$p->id}/edit", '/fornecedores', '/fornecedores/create', '/compras',
            '/caixa', '/financeiro/receber', '/financeiro/receber?filtro=vencidas', '/financeiro/pagar', '/financeiro/comissoes', '/financeiro/resumo', '/notas', '/agenda', '/lembretes', '/empresa', '/servicos'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/os/{$os->id}")->assertSee('Receber '.$os->totalFormatado());
    }

    public function test_filtro_mostra_peca_com_mesma_referencia_cadastrada_mais_de_uma_vez(): void
    {
        $u = $this->novaEmpresa();
        \App\Support\Tenant::com($u->empresa_id, function () {
            \App\Models\Produto::create(['nome' => 'VELA TESTE', 'referencia_fabricante' => 'REF-T1', 'aplicacao' => 'CARRO UM 2014', 'ativo' => true]);
            \App\Models\Produto::create(['nome' => 'VELA TESTE', 'referencia_fabricante' => 'REF-T1', 'aplicacao' => 'CARRO UM 2015', 'ativo' => true]);
            \App\Models\Produto::create(['nome' => 'FILTRO UNICO TESTE', 'referencia_fabricante' => 'REF-U9', 'ativo' => true]);
        });
        $outro = $this->novaEmpresa('Outra');
        \App\Support\Tenant::com($outro->empresa_id, fn () => \App\Models\Produto::create(['nome' => 'FILTRO UNICO TESTE', 'referencia_fabricante' => 'REF-U9', 'ativo' => true]));

        $this->actingAs($u)->get('/produtos?filtro=repetidos')->assertOk()->assertSee('CARRO UM 2014')->assertSee('CARRO UM 2015')->assertDontSee('FILTRO UNICO TESTE');
    }

    public function test_juntar_cadastros_repetidos_passa_saldo_aplicacao_e_os_aberta(): void
    {
        $u = $this->novaEmpresa();
        [$fica, $sai, $os] = \App\Support\Tenant::com($u->empresa_id, function () {
            $fica = \App\Models\Produto::create(['nome' => 'VELA DE IGNIÇÃO', 'marca' => 'MARCA V', 'referencia_fabricante' => 'LZ-TESTE1', 'aplicacao' => 'CARRO X 1.6 2014', 'preco_centavos' => 20260, 'unidade' => 'JG', 'ativo' => true]);
            $sai = \App\Models\Produto::create(['nome' => 'VELA DE IGNIÇÃO', 'marca' => 'Marca V', 'referencia_fabricante' => 'lzteste1', 'aplicacao' => 'CARRO X 1.6 2015', 'preco_centavos' => 21000, 'unidade' => 'JG', 'localizacao' => 'B3', 'ativo' => true]);
            $sai->movimentar(2, 'entrada', 'ajuste', null, null, 'teste');
            $cli = \App\Models\Cliente::create(['nome' => 'Cliente Teste']);
            $v = \App\Models\Veiculo::create(['cliente_id' => $cli->id, 'placa' => 'TST1A23', 'modelo' => 'Carro X']);
            $os = \App\Models\OrdemServico::abrir(['veiculo_id' => $v->id, 'cliente_id' => $cli->id]);
            $os->itens()->create(['tipo' => 'peca', 'produto_id' => $sai->id, 'descricao' => 'VELA', 'quantidade' => 1, 'valor_unitario_centavos' => 21000]);

            return [$fica, $sai, $os];
        });

        $this->actingAs($u)->get(route('produtos.show', $fica))->assertOk()->assertSee('Mesma peça cadastrada mais de uma vez')->assertSee('CARRO X 1.6 2015');
        $this->post(route('produtos.juntar', $fica), ['outro_id' => $sai->id])->assertRedirect(route('produtos.show', $fica));

        $fica->refresh();
        $sai->refresh();
        $this->assertSame(2.0, (float) $fica->estoque);
        $this->assertSame(0.0, (float) $sai->estoque);
        $this->assertFalse($sai->ativo);
        $this->assertSame(20260, $fica->preco_centavos);
        $this->assertSame('CARRO X 1.6 2014 / CARRO X 1.6 2015', $fica->aplicacao);
        $this->assertSame('B3', $fica->localizacao);
        $this->assertSame($fica->id, \App\Support\Tenant::com($u->empresa_id, fn () => $os->itens()->first()->produto_id));

        // Outra oficina não junta cadastro desta.
        $outro = $this->novaEmpresa('Outra');
        $p = \App\Support\Tenant::com($outro->empresa_id, fn () => \App\Models\Produto::create(['nome' => 'X', 'ativo' => true]));
        $this->actingAs($outro)->post(route('produtos.juntar', $p), ['outro_id' => $fica->id])->assertSessionHasErrors('outro_id');
        $this->actingAs($outro)->get(route('produtos.show', $fica))->assertNotFound();
    }

    public function test_conta_a_receber_parcelada_vira_cronograma_de_parcelas(): void
    {
        $u = $this->novaEmpresa();
        $cli = \App\Support\Tenant::com($u->empresa_id, fn () => \App\Models\Cliente::create(['nome' => 'Cliente Parcelado Teste']));
        $this->actingAs($u)->get(route('receber.create'))->assertOk()->assertSee('Montar parcelas')->assertSee('Dados do recebimento');
        $this->post(route('receber.store'), [
            'cliente_id' => $cli->id, 'descricao' => 'Acordo teste', 'valor' => '20,00', 'vencimento' => '2026-12-10',
            'tipo_documento' => 'promissoria', 'documento' => 'NP-77', 'categoria' => 'acordo', 'emitido_em' => '2026-12-09',
            'parcelas' => [['vencimento' => '2026-12-10', 'valor' => '10,00'], ['vencimento' => '2027-01-11', 'valor' => '10,00']],
        ])->assertRedirect()->assertSessionHas('ok', fn ($m) => str_contains($m, '2 parcelas'));

        $contas = \App\Support\Tenant::com($u->empresa_id, fn () => \App\Models\ContaReceber::orderBy('vencimento')->get());
        $this->assertSame([['1/2', 1000, '2026-12-10'], ['2/2', 1000, '2027-01-11']], $contas->map(fn ($c) => [$c->parcela, $c->valor_centavos, $c->vencimento->toDateString()])->all());
        $this->assertSame(['promissoria', 'NP-77', 'acordo', '2026-12-09'], [$contas[0]->tipo_documento, $contas[0]->documento, $contas[0]->categoria, $contas[0]->emitido_em->toDateString()]);
        $this->get(route('receber.index'))->assertOk()->assertSee('Acordo teste · 1/2 · doc. NP-77');

        // Ficha da conta: dados do documento, aba de parcelas com as duas, e alteração enquanto aberta.
        $this->assertSame($contas[0]->grupo, $contas[1]->grupo);
        $this->get(route('receber.show', $contas[1]))->assertOk()->assertSee('Dados do documento')->assertSee('2027')->assertSee('Parcelas (2)')->assertSee('Cliente Parcelado Teste');
        $this->put(route('receber.update', $contas[1]), ['descricao' => 'Acordo teste', 'valor' => '12,50', 'vencimento' => '2027-01-15'])->assertSessionHas('ok');
        $this->assertSame([1250, '2027-01-15'], [$contas[1]->fresh()->valor_centavos, $contas[1]->fresh()->vencimento->toDateString()]);

        // À vista e já pago no Pix: entra recebida.
        $this->post(route('receber.store'), ['descricao' => 'Serviço pago', 'valor' => '50,00', 'vencimento' => today()->toDateString(), 'ja_recebido' => '1', 'forma_recebida' => 'pix'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'recebido'));
        $this->assertSame('recebida', \App\Support\Tenant::com($u->empresa_id, fn () => \App\Models\ContaReceber::where('descricao', 'Serviço pago')->value('status')));

        // Cliente de outra oficina não é aceito.
        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->post(route('receber.store'), ['cliente_id' => $cli->id, 'descricao' => 'X', 'valor' => '20,00', 'vencimento' => '2026-12-10',
            'parcelas' => [['vencimento' => '2026-12-10', 'valor' => '10,00'], ['vencimento' => '2027-01-11', 'valor' => '10,00']]])->assertSessionHasErrors('cliente_id');
        $this->assertSame(0, \App\Support\Tenant::com($outro->empresa_id, fn () => \App\Models\ContaReceber::count()));
        $this->get(route('receber.show', $contas[0]))->assertNotFound();
        $this->put(route('receber.update', $contas[0]), ['descricao' => 'X', 'valor' => '1,00', 'vencimento' => '2027-01-15'])->assertNotFound();
    }
}
