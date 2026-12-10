<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\HistoricoOsAnterior;
use App\Models\Produto;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Exportação nova do Oficina Inteligente (.xls que na verdade é HTML), montada aqui com dados fictícios. */
class ExportacaoOficinaInteligenteTest extends TestCase
{
    use RefreshDatabase;

    private string $pasta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pasta = sys_get_temp_dir().'/exportacao-'.uniqid();
        mkdir($this->pasta);
        $this->arquivo('ExportacaoProduto_1', ['Código do Produto', 'Descrição do Produto', 'Grupo do Produto', 'Unidade', 'Estoque', 'Estoque Ideal', 'Preço de Compra', 'Preço de Venda', 'Preço de Custo', 'NCM', 'Referência', 'Aplicação', 'Marca', 'Ativo', 'Fornecedor'],
            [['P-001', 'PASTILHA TESTE', 'FREIO', 'JG', '-2', '3', '50,0000', '120,0000', '55,0000', '87083090', 'REF1', 'CARRO TESTE', 'MARCA T', 'Sim', 'FORNECEDOR TESTE']]);
        $this->arquivo('ExportacaoCliente_1', ['Codigo', 'Nome', 'CPF/CNPJ', 'Telefone 1', 'Telefone 5', 'Cidade', 'Estado', 'Data Do Cadastro'],
            [['900001', 'CLIENTE EXPORTACAO TESTE', '', '(19) 99999-0001', '', 'CIDADE T', 'SP', '01/12/2026 10:00:00'],
             ['900002', 'CLIENTE CELULAR NO CINCO', '', '', '(19) 98888-0002', '', '', '02/12/2026 10:00:00']]);
        $this->arquivo('ExportacaoFornecedor_1', ['Codigo', 'Nome', 'CPF/CNPJ'], [['800001', 'FORNECEDOR TESTE', '']]);
        $this->arquivo('ExportacaoOS_1', ['Data da OS', 'Código da OS', 'Status da OS', 'Cliente', 'Placa', 'Veículo', 'Ano do Veículo', 'Hodômetro do Veículo', 'Motorização', 'Cor', 'Chassi', 'Responsável', 'Observação', 'Data de Término da OS'],
            [['05/12/2026 00:00:00', '9001', 'Fechada', 'CLIENTE EXPORTACAO TESTE', 'TST1E23', 'CARRO TESTE', '2013/2014', '85.400', '1.6', 'AZUL', '9BWTESTE0000000001', 'MECANICO T', 'Barulho na frente', '06/12/2026 00:00:00'],
             ['06/12/2026 00:00:00', '9002', 'Aberta', 'CLIENTE EXPORTACAO TESTE', '', '', '', '', '', '', '', '', '', '']]);
        $this->arquivo('ExportacaoOSItem_1', ['Data da OS', 'Código da OS', 'Código do Produto/Serviço', 'Descrição do Produto/Serviço', 'Preço de Venda', 'Quantidade', 'Executor'],
            [['05/12/2026', '9001', 'P-001', 'PASTILHA TESTE', '120,0000', '2', ''], ['05/12/2026', '9001', 'S-1', 'MAO DE OBRA', '80,0000', '1', 'MECANICO T']]);
        $this->arquivo('ExportacaoOSPagamento_1', ['Data da OS', 'Código da OS', 'Nº da Parcela', 'Forma de Pagto', 'Data de Vencimento', 'Valor da Parcela'],
            [['05/12/2026', '9001', '1', 'PIX', '05/12/2026', '320']]);
        $this->arquivo('ExportacaoOrcamento_1', ['Data do Orçamento', 'Código do Orçamento', 'Status do Orçamento', 'Cliente', 'Placa', 'Veículo', 'Responsável', 'Observação'],
            [['01/12/2026 00:00:00', '501', 'Enviado', 'CLIENTE EXPORTACAO TESTE', 'TST1E23', 'CARRO TESTE', 'MECANICO T', '']]);
        $this->arquivo('ExportacaoOrcamentoItem_1', ['Código do Orçamento', 'Código do Produto/Serviço', 'Descrição do Produto/Serviço', 'Preço de Venda', 'Quantidade', 'Executor', 'Aprovado'],
            [['501', 'S-2', 'ALINHAMENTO TESTE', '90', '1', '', 'Sim']]);
        $this->arquivo('ExportacaoContaReceber_1', ['Codigo', 'Parcela', 'Nome do Cliente', 'Descrição da Conta', 'Dt. de Vencimento', 'Valor do Documento', 'Data de Recebimento', 'Descrição Plano de Conta', 'Status'],
            [['7001', "'1/2", 'CLIENTE EXPORTACAO TESTE', 'PAGAMENTO EM ABERTO', '10/12/2026 00:00:00', '100', '', 'Serviços', 'AND'],
             ['7001', "'2/2", 'CLIENTE EXPORTACAO TESTE', 'PAGAMENTO EM ABERTO', '10/01/2027 00:00:00', '100', '01/12/2026 00:00:00', 'Serviços', 'REC']]);
        $this->arquivo('ExportacaoContaPagar_1', ['Codigo', 'Parcela', 'Nome do Fornecedor', 'Descrição da Conta', 'Dt. de Vencimento', 'Nº do Documento', 'Valor do Documento', 'Data de Pagamento', 'Valor Pago', 'Descrição Plano de Conta', 'Status', 'Forma De Pagamento'],
            [['6001', "'1/1", 'FORNECEDOR TESTE', 'PEÇAS', '08/12/2026 00:00:00', 'NF1', '275,6', '08/12/2026 00:00:00', '275,6', 'Estoque oficina', 'PAG', 'Pix'],
             ['6002', "'1/1", 'FORNECEDOR TESTE', 'ALUGUEL', '20/12/2026 00:00:00', '', '1000', '', '', 'Aluguel', 'ATR', '']]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->pasta.'/*') ?: []);
        @rmdir($this->pasta);
        parent::tearDown();
    }

    public function test_atualiza_pela_exportacao_sem_duplicar_e_so_na_primeira_oficina(): void
    {
        $u = $this->novaEmpresa();
        // Cliente que já existe (mesmo código antigo) não é duplicado nem tem o nome trocado.
        Tenant::com($u->empresa_id, fn () => Cliente::create(['nome' => 'Nome corrigido pela equipe', 'codigo_anterior' => '900001']));

        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->pasta, '--simular' => true])->assertSuccessful();
        $this->assertSame(0, Tenant::com($u->empresa_id, fn () => Produto::count()));

        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->pasta])->assertSuccessful();
        Tenant::com($u->empresa_id, function () {
            $p = Produto::where('codigo', 'P-001')->firstOrFail();
            $this->assertSame([12000, 5500, 'CARRO TESTE', 0.0], [$p->preco_centavos, $p->custo_centavos, $p->aplicacao, (float) $p->estoque]);
            $this->assertSame('Nome corrigido pela equipe', Cliente::where('codigo_anterior', '900001')->value('nome'));
            $os = HistoricoOsAnterior::where('numero', 9001)->firstOrFail();
            $this->assertSame([32000, 'TST1E23', 2], [$os->total_centavos, $os->placa, count($os->itens)]);
            $this->assertSame([], HistoricoOsAnterior::where('numero', 9002)->firstOrFail()->itens);
            $this->assertSame(1, ContaReceber::count()); // a recebida não entra
            $this->assertStringContainsString('[OI 7001 1/2]', ContaReceber::first()->descricao);
            $this->assertSame(['paga', 'aberta'], ContaPagar::orderBy('vencimento')->pluck('status')->all());
            $this->assertSame('pix', ContaPagar::where('status', 'paga')->value('forma_paga'));
            // Celular que vem no "Telefone 5" vira o WhatsApp do cliente novo.
            $this->assertSame('19988880002', preg_replace('/\D/', '', (string) Cliente::where('codigo_anterior', '900002')->value('whatsapp')));
            // Fornecedor e estoque ideal do produto.
            $this->assertNotNull($p->fresh()->fornecedor_id);
            $this->assertSame(3.0, (float) $p->fresh()->estoque_minimo);
            // Detalhes e pagamento da OS antiga, e dados do carro completados.
            $this->assertSame([85400, 'AZUL', 'PIX'], [$os->km, $os->cor, $os->pagamentos[0]['forma']]);
            $this->assertSame('MECANICO T', $os->itens[1]['executor']);
            $v = \App\Models\Veiculo::where('placa', 'TST1E23')->firstOrFail();
            $this->assertSame([85400, 'AZUL', 2013, 2014, '9BWTESTE0000000001'], [$v->km_atual, $v->cor, (int) $v->ano_fabricacao, (int) $v->ano_modelo, $v->chassi]);
            // Orçamento antigo.
            $orc = \App\Models\HistoricoOrcamentoAnterior::where('numero', 501)->firstOrFail();
            $this->assertSame([9000, $v->id, 'Sim'], [$orc->total_centavos, $orc->veiculo_id, $orc->itens[0]['aprovado']]);
        });

        // Rodar de novo não duplica nada.
        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->pasta])->assertSuccessful();
        Tenant::com($u->empresa_id, function () {
            $this->assertSame([1, 2, 2, 1, 2, 1], [Produto::count(), Cliente::count(), HistoricoOsAnterior::count(), ContaReceber::count(), ContaPagar::count(), \App\Models\HistoricoOrcamentoAnterior::count()]);
        });

        // Segunda oficina não recebe nada.
        $outra = $this->novaEmpresa('Outra');
        $this->assertSame(0, Tenant::com($outra->empresa_id, fn () => Produto::count() + Cliente::count() + ContaPagar::count() + \App\Models\HistoricoOrcamentoAnterior::count()));
    }

    /** @param list<string> $cabecalho @param list<list<string>> $linhas */
    private function arquivo(string $nome, array $cabecalho, array $linhas): void
    {
        $tr = fn (array $c, string $tag) => '<tr>'.implode('', array_map(fn ($v) => "<{$tag}>".htmlspecialchars($v)."</{$tag}>", $c)).'</tr>';
        $html = '<form method="post" action="./x.aspx"><div><table><tr><td>menu</td></tr></table><table>'.$tr($cabecalho, 'th')
            .implode('', array_map(fn ($l) => $tr($l, 'td'), $linhas)).'</table></div></form>';
        file_put_contents("{$this->pasta}/{$nome}.xls", $html);
    }
}
