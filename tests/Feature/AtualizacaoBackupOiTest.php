<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\HistoricoOsAnterior;
use App\Models\Produto;
use App\Models\Veiculo;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Backup em planilha única, com dados fictícios montados aqui (nada de cliente real no repositório). */
class AtualizacaoBackupOiTest extends TestCase
{
    use RefreshDatabase;

    private string $arquivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arquivo = sys_get_temp_dir().'/backup-oi-'.uniqid().'.xlsx';
    }

    protected function tearDown(): void
    {
        @unlink($this->arquivo);
        parent::tearDown();
    }

    /** @param array<string, array<int, array>> $abas */
    private function xlsx(array $abas): void
    {
        $col = function (int $i) {
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
                $s = chr(65 + ($i - 1) % 26).$s;
            }

            return $s;
        };
        $z = new ZipArchive;
        $z->open($this->arquivo, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $sheets = $rels = '';
        $n = 0;
        foreach ($abas as $nome => $linhas) {
            $n++;
            $sheets .= "<sheet name=\"{$nome}\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
            $rows = '';
            foreach ($linhas as $k => $l) {
                $r = $k + 1;
                $cells = '';
                foreach (array_values($l) as $i => $v) {
                    if ($v === null) {
                        continue;
                    }
                    $cells .= is_int($v) || is_float($v)
                        ? "<c r=\"{$col($i)}{$r}\"><v>{$v}</v></c>"
                        : "<c r=\"{$col($i)}{$r}\" t=\"inlineStr\"><is><t>".htmlspecialchars((string) $v, ENT_XML1).'</t></is></c>';
                }
                $rows .= "<row r=\"{$r}\">{$cells}</row>";
            }
            $z->addFromString("xl/worksheets/sheet{$n}.xml", '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>');
        }
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheets.'</sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        $z->close();
    }

    private function montar(): void
    {
        $cabPessoa = ['codigo_antigo', 'nome', 'razao_social', 'apelido', 'tipo', 'pessoa', 'ativo', 'cpf_cnpj', 'rg_ie', 'data_nascimento', 'sexo', 'celular', 'telefone1', 'telefone2', 'telefone3', 'telefone4', 'email', 'site', 'cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf', 'contatos', 'observacao', 'data_cadastro'];
        $pessoa = fn ($cod, $nome, $cel, $email = null, $cidade = null) => [$cod, $nome, null, null, 'Cliente', 'F', 'Sim', null, null, null, null, $cel, null, null, null, null, $email, null, null, null, null, null, null, $cidade, null, null, null, '01/12/2026'];
        $cabTitulo = ['Código', 'Parc', 'Plano de Conta', 'Cliente/Fornecedor', 'Descrição', 'Nº Doc.', 'Tipo', 'Previsão'];
        $this->xlsx([
            'Resumo' => [['Aba', 'Registros']],
            'Clientes' => [
                $cabPessoa,
                $pessoa('900', 'JOÃO TESTE', '(19) 90000-0000', 'joao@exemplo.com', 'Campinas'),
                $pessoa('950', 'CLIENTE NOVO FICTÍCIO', '(19) 98888-7777'),
            ],
            'Fornecedores' => [$cabPessoa, $pessoa('500', 'AUTOPEÇAS EXEMPLO', '(19) 3333-4444')],
            'Produtos' => [
                ['DescricaoDoGrupo', 'Codigo', 'Descricao', 'Aplicacao', 'Estoque', 'PrecoDeVenda', 'PrecoDeVendaTotal', 'PrecoDeCompra', 'PrecoDeCompraTotal', 'PrecoDeCusto', 'PrecoDeCustoTotal', 'NCM', 'ANP', 'Unidade', 'ICMS', 'Referencia', 'CodigoDeBarra', 'Endereco', 'ConsumoMensal', 'OrigemDaMercadoria', 'Ativo', 'RegraDeEmissao', 'Marca'],
                ['FREIO', '100     ', 'NOME DO ANTIGO', 'ONIX', -3, 999, 0, 50, 0, 50, 0, '87083090', null, 'JG', 18, 'REF-NOVA', null, null, 0, '0', 'Sim', null, 'MARCA X'],
                ['FILTROS', '300', 'PRODUTO NOVO FICTÍCIO', null, 0, 25, 0, 12.5, 0, 11, 0, '84212300', null, 'PÇ', 18, null, null, null, 0, '0', 'Sim', null, null],
            ],
            'OS_Itens' => [
                ['OS', 'Data OS', 'Cliente', 'Pesquisa', 'Responsável', 'Placa', 'Veículo', 'Finalizada em', 'Status', 'Data do Faturamento', 'Código', 'Descrição do Produto/Serviço', 'Grupo', 'Área', 'RS Venda Unitário', 'Qtd', 'R$ Total', 'RS Custo Unitário', 'R$ Total Custo', 'Executor'],
                [20, 46360, 'CLIENTE NOVO FICTÍCIO', 'Indicação', 'MECÂNICO', 'ABC1D23', 'ONIX', 46360.5, 'Finalizada', 46360, 'M1', 'MAO DE OBRA', 'MAO DE OBRA', 'MAO DE OBRA', 100, 1, 100, 0, 0, null],
                [21, 46361, 'CLIENTE NOVO FICTÍCIO', 'Indicação', 'MECÂNICO', 'XYZ9K88', 'GOL', 46361.5, 'Finalizada', 46361, 'M1', 'MAO DE OBRA', 'MAO DE OBRA', 'MAO DE OBRA', 80, 1, 80, 0, 0, null],
            ],
            'Contas_a_Receber' => [
                array_merge($cabTitulo, ['Vl. a Receber', 'Status', 'Dt. Recbto', 'Vl. Recebido']),
                ['77', '1/2', 'PAGAMENTO EM ABERTO', 'JOÃO TESTE', 'PAGAMENTO EM ABERTO', null, 'LCTO', '2026-12-10 00:00:00', 500.5, 'REC', '2026-12-03 00:00:00', 500.5],
                ['80', '1/1', 'PAGAMENTO EM ABERTO', 'CLIENTE NOVO FICTÍCIO', 'COBALT', null, 'LCTO', '2026-12-20 00:00:00', 300, 'AND', null, 0],
                ['81', '1/1', 'PAGAMENTO EM ABERTO', 'CLIENTE NOVO FICTÍCIO', 'JÁ PAGO', null, 'LCTO', '2026-11-20 00:00:00', 50, 'REC', '2026-11-20 00:00:00', 50],
            ],
            'Contas_a_Pagar' => [
                array_merge($cabTitulo, ['Vl. a Pagar', 'Status', 'Dt. Pgto', 'Vl. Pago']),
                ['300', '1/1', 'Aluguel', 'AUTOPEÇAS EXEMPLO', 'ALUGUEL', null, 'LCTO', '2026-12-05 00:00:00', 1000, 'PAG', '2026-12-05 00:00:00', 1000],
                ['301', '1/2', 'Auto Peça', 'AUTOPEÇAS EXEMPLO', 'BOLETO NOVO', 'NF 9', 'LCTO', '2027-01-05 00:00:00', 250, 'AND', null, 0],
            ],
        ]);
    }

    public function test_atualiza_so_acrescentando_e_sem_sobrescrever_o_que_a_equipe_mudou(): void
    {
        $dono = $this->novaEmpresa('AutoConfiança');
        // O que já está no sistema (importação anterior + correções da equipe).
        Tenant::com($dono->empresa_id, function () {
            $joao = Cliente::create(['nome' => 'João Teste (corrigido)', 'codigo_anterior' => '900', 'whatsapp' => '(19) 91111-2222']);
            $maria = Cliente::create(['nome' => 'Maria Dona Atual']);
            Veiculo::create(['placa' => 'ABC1D23', 'modelo' => 'Onix', 'cliente_id' => $maria->id]);
            Produto::create(['codigo' => '100', 'nome' => 'PASTILHA (nome ajustado)', 'preco_centavos' => 15000, 'custo_centavos' => 0, 'unidade' => 'JG']);
            ContaReceber::create(['cliente_id' => $joao->id, 'descricao' => 'Título do Oficina Inteligente [OI 77 1/2]', 'parcela' => '1/2', 'valor_centavos' => 50050, 'vencimento' => '2026-12-10', 'forma' => 'prazo', 'status' => 'aberta']);
            ContaPagar::create(['descricao' => 'ALUGUEL [OI-P 300 1/1]', 'categoria' => 'Aluguel', 'valor_centavos' => 100000, 'vencimento' => '2026-12-05', 'status' => 'aberta', 'area' => 'oficina']);
        });
        $this->montar();

        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->arquivo, '--simular' => true])->assertSuccessful();
        $this->assertSame(2, Tenant::com($dono->empresa_id, fn () => Cliente::count()), 'Simular não grava.');

        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->arquivo])->assertSuccessful();
        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->arquivo])->assertSuccessful(); // de novo: não duplica

        Tenant::usar($dono->empresa_id);
        // Clientes: o existente mantém o que a equipe mudou, só ganha o que estava vazio.
        $this->assertSame(3, Cliente::count());
        $joao = Cliente::where('codigo_anterior', '900')->first();
        $this->assertSame(['João Teste (corrigido)', '(19) 91111-2222', 'joao@exemplo.com', 'Campinas'], [$joao->nome, $joao->whatsapp, $joao->email, $joao->cidade]);
        $this->assertNotNull(Cliente::where('codigo_anterior', '950')->first());

        // Produtos: nome e preço da equipe ficam; custo vazio e referência são preenchidos; o novo entra; saldo não.
        $p = Produto::where('codigo', '100')->first();
        $this->assertSame(['PASTILHA (nome ajustado)', 15000, 5000, 'REF-NOVA'], [$p->nome, $p->preco_centavos, $p->custo_centavos, $p->referencia_fabricante]);
        $this->assertEquals(0, $p->estoque);
        $this->assertSame(2, Produto::count());

        // OS: entram no histórico; carro com dono continua com ele; carro novo fica com o cliente da OS.
        $this->assertSame(2, HistoricoOsAnterior::count());
        $this->assertSame('Maria Dona Atual', Veiculo::where('placa', 'ABC1D23')->first()->cliente->nome);
        $this->assertSame('CLIENTE NOVO FICTÍCIO', Veiculo::where('placa', 'XYZ9K88')->first()->cliente->nome);

        // Contas: baixa do que foi pago/recebido no antigo; novas em aberto entram; recebida antiga não vira dívida.
        $this->assertSame('recebida', ContaReceber::where('descricao', 'like', '%[OI 77 1/2]%')->value('status'));
        $this->assertSame('aberta', ContaReceber::where('descricao', 'like', '%[OI 80 1/1]%')->value('status'));
        $this->assertFalse(ContaReceber::where('descricao', 'like', '%[OI 81 1/1]%')->exists());
        $this->assertSame(1, ContaReceber::where('descricao', 'like', '%[OI 80%')->count());
        $this->assertSame('paga', ContaPagar::where('descricao', 'like', '%[OI-P 300 1/1]%')->value('status'));
        $nova = ContaPagar::where('descricao', 'like', '%[OI-P 301 1/2]%')->first();
        $this->assertSame(['aberta', 25000, 'Peças e fornecedores'], [$nova->status, $nova->valor_centavos, $nova->categoria]);
        $this->assertSame(1, ContaPagar::where('descricao', 'like', '%[OI-P 301%')->count());
    }

    public function test_atualizacao_grava_so_na_primeira_empresa(): void
    {
        $oficina = $this->novaEmpresa('AutoConfiança');
        $outra = $this->novaEmpresa('Outra');
        $this->montar();
        $this->artisan('autoconfianca:atualizar', ['arquivo' => $this->arquivo])->assertSuccessful();
        $this->assertSame(0, Tenant::com($outra->empresa_id, fn () => Cliente::count()));
        $this->assertSame(2, Tenant::com($oficina->empresa_id, fn () => Cliente::count()));
    }

    public function test_arquivo_inexistente(): void
    {
        $this->novaEmpresa('AutoConfiança');
        $this->artisan('autoconfianca:atualizar', ['arquivo' => '/nao/existe.xlsx'])->assertFailed();
    }
}
