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
        $this->arquivo('ExportacaoProduto_1', ['Código do Produto', 'Descrição do Produto', 'Grupo do Produto', 'Unidade', 'Estoque', 'Preço de Compra', 'Preço de Venda', 'Preço de Custo', 'NCM', 'Referência', 'Aplicação', 'Marca', 'Ativo'],
            [['P-001', 'PASTILHA TESTE', 'FREIO', 'JG', '-2', '50,0000', '120,0000', '55,0000', '87083090', 'REF1', 'CARRO TESTE', 'MARCA T', 'Sim']]);
        $this->arquivo('ExportacaoCliente_1', ['Codigo', 'Nome', 'CPF/CNPJ', 'Telefone 1', 'Cidade', 'Estado', 'Data Do Cadastro'],
            [['900001', 'CLIENTE EXPORTACAO TESTE', '', '(19) 99999-0001', 'CIDADE T', 'SP', '01/12/2026 10:00:00']]);
        $this->arquivo('ExportacaoFornecedor_1', ['Codigo', 'Nome', 'CPF/CNPJ'], [['800001', 'FORNECEDOR TESTE', '']]);
        $this->arquivo('ExportacaoOS_1', ['Data da OS', 'Código da OS', 'Status da OS', 'Cliente', 'Placa', 'Veículo', 'Responsável'],
            [['05/12/2026 00:00:00', '9001', 'Fechada', 'CLIENTE EXPORTACAO TESTE', 'TST1E23', 'CARRO TESTE', 'MECANICO T'],
             ['06/12/2026 00:00:00', '9002', 'Aberta', 'CLIENTE EXPORTACAO TESTE', '', '', '']]);
        $this->arquivo('ExportacaoOSItem_1', ['Data da OS', 'Código da OS', 'Código do Produto/Serviço', 'Descrição do Produto/Serviço', 'Preço de Venda', 'Quantidade', 'Executor'],
            [['05/12/2026', '9001', 'P-001', 'PASTILHA TESTE', '120,0000', '2', ''], ['05/12/2026', '9001', 'S-1', 'MAO DE OBRA', '80,0000', '1', '']]);
        $this->arquivo('ExportacaoContaReceber_1', ['Codigo', 'Parcela', 'Nome do Cliente', 'Descrição da Conta', 'Dt. de Vencimento', 'Valor do Documento', 'Data de Recebimento', 'Descrição Plano de Conta', 'Status'],
            [['7001', "'1/2", 'CLIENTE EXPORTACAO TESTE', 'PAGAMENTO EM ABERTO', '10/12/2026 00:00:00', '100', '', 'Serviços', 'AND'],
             ['7001', "'2/2", 'CLIENTE EXPORTACAO TESTE', 'PAGAMENTO EM ABERTO', '10/01/2027 00:00:00', '100', '01/12/2026 00:00:00', 'Serviços', 'REC']]);
        $this->arquivo('ExportacaoContaPagar_1', ['Codigo', 'Parcela', 'Nome do Fornecedor', 'Descrição da Conta', 'Dt. de Vencimento', 'Nº do Documento', 'Valor do Documento', 'Data de Pagamento', 'Valor Pago', 'Descrição Plano de Conta', 'Status'],
            [['6001', "'1/1", 'FORNECEDOR TESTE', 'PEÇAS', '08/12/2026 00:00:00', 'NF1', '275,6', '08/12/2026 00:00:00', '275,6', 'Estoque oficina', 'PAG'],
             ['6002', "'1/1", 'FORNECEDOR TESTE', 'ALUGUEL', '20/12/2026 00:00:00', '', '1000', '', '', 'Aluguel', 'ATR']]);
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
            $this->assertSame(['Nome corrigido pela equipe'], Cliente::pluck('nome')->all());
            $os = HistoricoOsAnterior::where('numero', 9001)->firstOrFail();
            $this->assertSame([32000, 'TST1E23', 2], [$os->total_centavos, $os->placa, count($os->itens)]);
            $this->assertSame([], HistoricoOsAnterior::where('numero', 9002)->firstOrFail()->itens);
            $this->assertSame(1, ContaReceber::count()); // a recebida não entra
            $this->assertStringContainsString('[OI 7001 1/2]', ContaReceber::first()->descricao);
            $this->assertSame(['paga', 'aberta'], ContaPagar::orderBy('vencimento')->pluck('status')->all());
        });

        // Rodar de novo não duplica nada.
        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->pasta])->assertSuccessful();
        Tenant::com($u->empresa_id, function () {
            $this->assertSame([1, 1, 2, 1, 2], [Produto::count(), Cliente::count(), HistoricoOsAnterior::count(), ContaReceber::count(), ContaPagar::count()]);
        });

        // Segunda oficina não recebe nada.
        $outra = $this->novaEmpresa('Outra');
        $this->assertSame(0, Tenant::com($outra->empresa_id, fn () => Produto::count() + Cliente::count() + ContaPagar::count()));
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
