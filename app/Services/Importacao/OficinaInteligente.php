<?php

namespace App\Services\Importacao;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\Fornecedor;
use App\Models\HistoricoOrcamentoAnterior;
use App\Models\HistoricoOsAnterior;
use App\Models\Produto;
use App\Models\Veiculo;
use App\Support\Documento;
use App\Support\LeitorExportacaoOi;
use App\Support\LeitorXlsx;
use App\Support\Placa;
use Illuminate\Support\Str;

/**
 * Importa a exportação do Oficina Inteligente (planilhas .xlsx) para a empresa atual (Tenant).
 * Pode ser rodada mais de uma vez: produtos casam pelo código, clientes e fornecedores pelo
 * código do sistema anterior, OS antigas pelo número e títulos pelo código + parcela.
 * O saldo de estoque NÃO é importado (no sistema antigo estava zerado ou negativo):
 * a oficina faz a contagem pelo Balanço de estoque.
 */
class OficinaInteligente
{
    /** Relatórios para conferência: nome do arquivo => linhas (a primeira é o cabeçalho). */
    public array $relatorios = [
        'ncm_invalido' => [['codigo', 'produto', 'ncm_no_sistema_antigo']],
        'documento_invalido' => [['tipo', 'codigo_anterior', 'nome', 'documento']],
        'placa_com_mais_de_um_dono' => [['placa', 'donos_nas_os', 'dono_escolhido']],
        'os_sem_cliente_no_cadastro' => [['os', 'data', 'cliente_na_os', 'placa', 'motivo']],
        'titulo_sem_cliente' => [['titulo', 'parcela', 'cliente', 'valor']],
        'conta_pagar_sem_fornecedor' => [['titulo', 'parcela', 'fornecedor', 'valor']],
        'conta_pagar_sem_valor' => [['titulo', 'parcela', 'fornecedor', 'descricao', 'vencimento']],
        'baixado_pelo_sistema_antigo' => [['tipo', 'titulo', 'parcela', 'valor', 'data']],
    ];

    public array $totais = [];

    /**
     * Atualização (rodar de novo com dados mais novos): o que já existe no sistema não é
     * sobrescrito, só os campos vazios são preenchidos. Assim nada que a equipe corrigiu se perde.
     */
    public bool $preservar = false;

    /** Campos que nunca são trocados numa atualização, nem se estiverem vazios. */
    private const NUNCA_NA_ATUALIZACAO = ['ativo', 'tipo_pessoa', 'nome'];

    public function produtos(string|iterable $arquivo): void
    {
        $cat = [];
        $c = $a = 0;
        foreach (self::fonte($arquivo) as $l) {
            $codigo = trim((string) ($l['Codigo'] ?? ''));
            $nome = trim((string) ($l['Descricao'] ?? ''));
            if ($codigo === '' || $nome === '') {
                continue;
            }
            $aplicacao = trim((string) ($l['Aplicacao'] ?? ''));
            $ncm = preg_replace('/\D/', '', (string) ($l['NCM'] ?? ''));
            if ($ncm !== '' && strlen($ncm) !== 8) {
                $this->relatorios['ncm_invalido'][] = [$codigo, $nome, $l['NCM']];
                $ncm = '';
            }
            $grupo = trim((string) ($l['DescricaoDoGrupo'] ?? ''));
            if ($grupo !== '' && ! isset($cat[$grupo])) {
                $cat[$grupo] = Categoria::firstOrCreate(['nome' => mb_substr($grupo, 0, 80)], ['ativo' => true])->id;
            }
            $custo = self::centavos($l['PrecoDeCusto'] ?? null) ?: self::centavos($l['PrecoDeCompra'] ?? null);
            $dados = [
                'nome' => mb_substr($nome, 0, 150),
                'aplicacao' => $aplicacao !== '' ? mb_substr($aplicacao, 0, 255) : null,
                'categoria_id' => $cat[$grupo] ?? null,
                'marca' => self::texto($l['Marca'] ?? null, 60),
                'fabricante_id' => ($m = self::texto($l['Marca'] ?? null, 80)) ? \App\Models\Fabricante::firstOrCreate(['nome' => $m], ['ativo' => true])->id : null,
                'referencia_fabricante' => self::texto($l['Referencia'] ?? null, 40),
                'codigo_barras' => ($b = preg_replace('/\D/', '', (string) ($l['CodigoDeBarra'] ?? ''))) !== '' && strlen($b) <= 14 ? $b : null,
                'unidade' => mb_substr(mb_strtoupper(trim((string) ($l['Unidade'] ?? ''))) ?: 'UN', 0, 6),
                'ncm' => $ncm ?: null,
                'localizacao' => self::texto($l['Endereco'] ?? null, 40),
                'custo_centavos' => $custo,
                'preco_centavos' => self::centavos($l['PrecoDeVenda'] ?? null),
                'ativo' => mb_strtolower((string) ($l['Ativo'] ?? 'sim')) !== 'não',
            ];
            $p = Produto::where('codigo', $codigo)->first();
            if ($p) {
                $this->atualizar($p, $dados);
                $a++;
            } else {
                Produto::create($dados + ['codigo' => mb_substr($codigo, 0, 30)]);
                $c++;
            }
        }
        $this->totais['produtos'] = "{$c} criados, {$a} atualizados (saldo não importado)";
    }

    public function clientes(string|iterable $arquivo): void
    {
        $c = $a = 0;
        foreach (self::fonte($arquivo) as $l) {
            $codigo = trim((string) ($l['Código'] ?? ''));
            $nome = trim((string) ($l['Nome/Fantasia'] ?? ''));
            if ($codigo === '' || $nome === '') {
                continue;
            }
            $doc = $this->documento('cliente', $codigo, $nome, $l['CPF/CNPJ'] ?? null);
            $obs = array_filter([
                ($r = trim((string) ($l['Razão Social'] ?? ''))) !== '' && $r !== $nome ? "Razão social: {$r}" : null,
                ($ap = trim((string) ($l['Apelido'] ?? ''))) !== '' ? "Apelido: {$ap}" : null,
                ($t = self::texto($l['Telefone 2'] ?? null, 20)) ? "Outro telefone: {$t}" : null,
                ($oe = trim((string) ($l['Outros endereços'] ?? ''))) !== '' ? "Outros endereços: {$oe}" : null,
                trim((string) ($l['Observação'] ?? '')) ?: null,
                "Cadastro no Oficina Inteligente: {$codigo}".(($d = LeitorXlsx::data($l['Data de Cadastro'] ?? null)) ? ' (desde '.date('d/m/Y', strtotime($d)).')' : ''),
            ]);
            $email = mb_strtolower(trim((string) ($l['E-mail'] ?? '')));
            $dados = [
                'nome' => mb_substr($nome, 0, 150),
                'tipo_pessoa' => $doc ? Documento::tipo($doc) : (mb_strtoupper(trim((string) ($l['Tipo (F/J)'] ?? 'F'))) === 'J' ? 'PJ' : 'PF'),
                'cpf_cnpj' => $doc,
                'ie' => self::texto($l['RG/Inscrição Estadual'] ?? null, 20),
                'whatsapp' => self::texto($l['Celular/WhatsApp'] ?? null, 20),
                'telefone' => self::texto($l['Telefone 1'] ?? null, 20) ?? self::texto($l['Telefone 3'] ?? null, 20),
                'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                'cep' => ($cep = preg_replace('/\D/', '', (string) ($l['CEP'] ?? ''))) !== '' ? substr($cep, 0, 8) : null,
                'logradouro' => self::texto($l['Logradouro'] ?? null, 150),
                'numero' => self::texto($l['Número'] ?? null, 20),
                'complemento' => self::texto($l['Complemento'] ?? null, 80),
                'bairro' => self::texto($l['Bairro'] ?? null, 80),
                'cidade' => self::texto($l['Cidade'] ?? null, 80),
                'uf' => ($uf = mb_strtoupper(trim((string) ($l['UF'] ?? '')))) !== '' ? mb_substr($uf, 0, 2) : null,
                'nascimento' => LeitorXlsx::data($l['Data de Nascimento'] ?? null),
                'observacoes' => implode("\n", $obs),
            ];
            $existente = Cliente::where('codigo_anterior', $codigo)->first();
            if ($doc && Cliente::where('cpf_cnpj', $doc)->when($existente, fn ($q) => $q->whereKeyNot($existente->id))->exists()) {
                $this->relatorios['documento_invalido'][] = ['cliente (documento repetido)', $codigo, $nome, $doc];
                $dados['cpf_cnpj'] = null;
            }
            if ($existente) {
                $this->atualizar($existente, $dados);
                $a++;
            } else {
                Cliente::create($dados + ['codigo_anterior' => $codigo]);
                $c++;
            }
        }
        $this->totais['clientes'] = "{$c} criados, {$a} atualizados";
    }

    public function fornecedores(string|iterable $arquivo): void
    {
        $c = $a = 0;
        foreach (self::fonte($arquivo) as $l) {
            $codigo = trim((string) ($l['Código'] ?? ''));
            $nome = trim((string) ($l['Nome/Fantasia'] ?? ''));
            if ($codigo === '' || $nome === '') {
                continue;
            }
            $doc = $this->documento('fornecedor', $codigo, $nome, $l['CPF/CNPJ'] ?? null);
            $existente = Fornecedor::where('codigo_anterior', $codigo)->first();
            if ($doc && Fornecedor::where('cpf_cnpj', $doc)->when($existente, fn ($q) => $q->whereKeyNot($existente->id))->exists()) {
                $this->relatorios['documento_invalido'][] = ['fornecedor (documento repetido)', $codigo, $nome, $doc];
                $doc = null;
            }
            $email = mb_strtolower(trim((string) ($l['E-mail'] ?? '')));
            $dados = [
                'nome' => mb_substr($nome, 0, 150), 'cpf_cnpj' => $doc,
                'telefone' => self::texto($l['Celular/WhatsApp'] ?? null, 20) ?? self::texto($l['Telefone 1'] ?? null, 20),
                'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                'cidade' => self::texto($l['Cidade'] ?? null, 80),
                'uf' => ($uf = mb_strtoupper(trim((string) ($l['UF'] ?? '')))) !== '' ? mb_substr($uf, 0, 2) : null,
                'observacoes' => trim(implode("\n", array_filter([trim((string) ($l['Observação'] ?? '')) ?: null, "Cadastro no Oficina Inteligente: {$codigo}"]))),
            ];
            if ($existente) {
                $this->atualizar($existente, $dados);
                $a++;
            } else {
                Fornecedor::create($dados + ['codigo_anterior' => $codigo]);
                $c++;
            }
        }
        $this->totais['fornecedores'] = "{$c} criados, {$a} atualizados";
    }

    /**
     * OS com itens (um ou mais arquivos .xlsx, cabeçalho na linha 3): cria os veículos pela placa,
     * liga ao dono da OS mais recente e guarda cada OS no histórico.
     *
     * @param  string[]  $arquivos
     */
    public function ordensDeServico(array $arquivos, ?iterable $linhas = null): void
    {
        $os = [];
        $fontes = $linhas !== null ? [$linhas] : array_map(fn ($a) => LeitorXlsx::linhas($a, 3), $arquivos);
        foreach ($fontes as $fonte) {
            foreach ($fonte as $l) {
                $l = array_combine(array_map(fn ($k) => preg_replace('/\s+/', ' ', (string) $k), array_keys($l)), $l);
                $n = (int) ($l['OS'] ?? 0);
                if ($n <= 0) {
                    continue;
                }
                $os[$n] ??= [
                    'numero' => $n, 'data' => LeitorXlsx::data($l['Data OS'] ?? null), 'cliente' => trim((string) ($l['Cliente'] ?? '')),
                    'placa' => Placa::normalizar($l['Placa'] ?? null), 'veiculo' => self::texto($l['Veículo'] ?? null, 80),
                    'responsavel' => self::texto($l['Responsável'] ?? null, 80), 'status' => self::texto($l['Status'] ?? null, 20), 'itens' => [],
                    'extra' => $l['_extra'] ?? [],
                ];
                if (trim((string) ($l['Código'] ?? '')) === '' && trim((string) ($l['Descrição do Produto/Serviço'] ?? '')) === '') {
                    continue; // OS sem itens (exportação nova): só o cabeçalho
                }
                $os[$n]['itens'][] = [
                    'codigo' => trim((string) ($l['Código'] ?? '')), 'descricao' => trim((string) ($l['Descrição do Produto/Serviço'] ?? '')),
                    'grupo' => trim((string) ($l['Grupo'] ?? '')), 'quantidade' => (float) ($l['Qtd'] ?? 0),
                    'unitario_centavos' => self::centavos($l['RS Venda Unitário'] ?? null), 'total_centavos' => self::centavos($l['R$ Total'] ?? null),
                ] + (trim((string) ($l['Executor'] ?? '')) !== '' ? ['executor' => trim((string) $l['Executor'])] : []);
            }
        }
        ksort($os);
        usort($os, fn ($x, $y) => [$x['data'], $x['numero']] <=> [$y['data'], $y['numero']]);

        $porNome = Cliente::get(['id', 'nome'])->groupBy(fn ($c) => self::chaveNome($c->nome));
        $donos = [];
        $h = 0;
        foreach ($os as $o) {
            $candidatos = $porNome->get(self::chaveNome($o['cliente']));
            $clienteId = $candidatos && $candidatos->count() === 1 ? $candidatos->first()->id : null;
            if (! $clienteId) {
                $this->relatorios['os_sem_cliente_no_cadastro'][] = [$o['numero'], $o['data'], $o['cliente'], $o['placa'],
                    $candidatos ? 'nome repetido no cadastro' : 'nome não encontrado no cadastro'];
            }
            $veiculoId = null;
            if (Placa::valida($o['placa'])) {
                $v = Veiculo::where('placa', $o['placa'])->first()
                    ?? Veiculo::create(['placa' => $o['placa'], 'modelo' => $o['veiculo'], 'cliente_id' => $clienteId,
                        'observacoes' => 'Criado a partir das OS do Oficina Inteligente.']);
                if ($clienteId) {
                    $donos[$o['placa']][$clienteId] = $o['cliente'];
                    // Na atualização, carro que já tem dono no sistema novo continua com ele.
                    if ($v->cliente_id !== $clienteId && ! ($this->preservar && $v->cliente_id)) {
                        $v->update(['cliente_id' => $clienteId]); // a OS mais recente define o dono atual
                    }
                }
                if (! $v->modelo && $o['veiculo']) {
                    $v->update(['modelo' => $o['veiculo']]);
                }
                // Exportação nova: cor, chassi, motor e ano completam o que estiver vazio; km fica o maior.
                $e = $o['extra'];
                if ($e) {
                    [$fab, $mod] = self::anos($e['ano'] ?? null);
                    $completar = array_filter(['cor' => $e['cor'] ?? null, 'chassi' => $e['chassi'] ?? null, 'motor' => $e['motor'] ?? null,
                        'ano_fabricacao' => $fab, 'ano_modelo' => $mod], fn ($x, $k) => $x && blank($v->getAttribute($k)), ARRAY_FILTER_USE_BOTH);
                    if (($e['km'] ?? 0) > (int) $v->km_atual) {
                        $completar['km_atual'] = $e['km'];
                    }
                    if ($completar) {
                        $v->update($completar);
                    }
                }
                $veiculoId = $v->id;
            }
            HistoricoOsAnterior::updateOrCreate(['numero' => $o['numero']], [
                'data' => $o['data'] ?? today()->toDateString(), 'cliente_id' => $clienteId, 'veiculo_id' => $veiculoId,
                'cliente_nome' => mb_substr($o['cliente'], 0, 150), 'placa' => $o['placa'] ?: null, 'veiculo' => $o['veiculo'],
                'responsavel' => $o['responsavel'], 'status' => $o['status'], 'itens' => $o['itens'],
                'total_centavos' => array_sum(array_column($o['itens'], 'total_centavos')),
            ] + array_intersect_key($o['extra'], array_flip(['km', 'chassi', 'cor', 'ano', 'motor', 'observacao', 'finalizada_em', 'pagamentos'])));
            $h++;
        }
        foreach ($donos as $placa => $lista) {
            if (count($lista) > 1) {
                $atual = Veiculo::where('placa', $placa)->first()?->cliente?->nome;
                $this->relatorios['placa_com_mais_de_um_dono'][] = [Placa::formatar($placa), implode(' | ', $lista), $atual];
            }
        }
        $this->totais['os_anteriores'] = "{$h} OS no histórico, ".Veiculo::count().' veículos';
    }

    public function contasAReceber(string|iterable $arquivo): void
    {
        $porNome = Cliente::get(['id', 'nome'])->groupBy(fn ($c) => self::chaveNome($c->nome));
        $c = $baixadas = 0;
        foreach (self::fonte($arquivo) as $l) {
            $titulo = trim((string) ($l['Código do Título'] ?? ''));
            $valor = self::centavos($l['Valor (R$)'] ?? null);
            if ($titulo === '' || $valor <= 0) {
                continue;
            }
            $parcela = trim((string) ($l['Parcela'] ?? ''));
            $marca = "[OI {$titulo} {$parcela}]";
            $recebida = mb_strtoupper(trim((string) ($l['Status'] ?? ''))) === 'REC';
            if ($existente = ContaReceber::where('descricao', 'like', "%{$marca}%")->first()) {
                // Recebida no sistema antigo depois da importação: dá baixa aqui também (sem mexer no caixa).
                if ($recebida && $existente->status === 'aberta') {
                    $quando = LeitorXlsx::data($l['Data Recebimento'] ?? null) ?? today()->toDateString();
                    $existente->update(['status' => 'recebida', 'recebido_em' => $quando.' 12:00:00', 'forma_recebida' => $existente->forma ?: 'prazo']);
                    $this->relatorios['baixado_pelo_sistema_antigo'][] = ['receber', $titulo, $parcela, number_format($valor / 100, 2, ',', ''), $quando];
                    $baixadas++;
                }

                continue;
            }
            if ($recebida) {
                continue; // já recebida no antigo e nunca importada: não é dívida de ninguém
            }
            $nome = trim((string) ($l['Cliente'] ?? ''));
            $cands = $porNome->get(self::chaveNome($nome));
            $clienteId = $cands && $cands->count() === 1 ? $cands->first()->id : null;
            if (! $clienteId) {
                $this->relatorios['titulo_sem_cliente'][] = [$titulo, $parcela, $nome, number_format($valor / 100, 2, ',', '')];
            }
            $desc = trim((string) ($l['Descrição'] ?? ''));
            $os = trim((string) ($l['OS (extraída da descrição)'] ?? ''));
            ContaReceber::create([
                'cliente_id' => $clienteId,
                'descricao' => mb_substr(trim(($desc !== '' && $desc !== 'PAGAMENTO EM ABERTO' ? $desc : 'Título do Oficina Inteligente').($os ? " (OS {$os})" : '').($clienteId ? '' : " · {$nome}")." {$marca}"), 0, 200),
                'parcela' => $parcela !== '' ? mb_substr($parcela, 0, 10) : null,
                'valor_centavos' => $valor,
                'vencimento' => LeitorXlsx::data($l['Vencimento'] ?? null) ?? today()->toDateString(),
                'forma' => 'prazo', // no sistema antigo: OS/RCB (tipo de lançamento, não forma de pagamento)
                'status' => 'aberta',
                'documento' => self::texto($l['Nº Documento'] ?? null, 40),
                'emitido_em' => LeitorXlsx::data($l['Emissão'] ?? null),
                'tipo_documento' => isset($l['Tipo Documento']) ? self::tipoDocumentoReceber((string) $l['Tipo Documento']) : null,
            ]);
            $c++;
        }
        $this->totais['contas_a_receber'] = "{$c} títulos lançados".($baixadas ? ", {$baixadas} baixados (recebidos no antigo)" : '');
    }

    /**
     * Contas a pagar (pagas e em aberto). Casam pelo código do título + parcela, gravados na
     * descrição como "[OI-P 123 1/3]". Pagas entram como pagas, com a data do pagamento.
     * O plano de contas antigo vira uma das categorias do sistema e fica escrito na descrição.
     */
    public function contasAPagar(string|iterable $arquivo): void
    {
        $porNome = Fornecedor::get(['id', 'nome'])->groupBy(fn ($f) => self::chaveNome($f->nome));
        $abertas = $pagas = $baixadas = 0;
        foreach (self::fonte($arquivo) as $l) {
            $titulo = trim((string) ($l['Código do Título'] ?? ''));
            if ($titulo === '') {
                continue;
            }
            $parcela = trim((string) ($l['Parcela'] ?? ''));
            $paga = mb_strtoupper(trim((string) ($l['Status'] ?? ''))) === 'PAG';
            // Faturas de cartão vêm com valor previsto zero; quando pagas, vale o valor pago.
            $valor = self::centavos($l['Valor (R$)'] ?? null) ?: ($paga ? self::centavos($l['Valor Pago (R$)'] ?? null) : 0);
            if ($valor <= 0) {
                $this->relatorios['conta_pagar_sem_valor'][] = [$titulo, $parcela, $l['Fornecedor'] ?? '', $l['Descrição'] ?? '', $l['Vencimento/Previsão'] ?? ''];

                continue;
            }
            $marca = "[OI-P {$titulo} {$parcela}]";
            if ($existente = ContaPagar::where('descricao', 'like', "%{$marca}%")->first()) {
                // Paga no sistema antigo depois da importação: dá baixa aqui também (sem mexer no caixa).
                if ($paga && $existente->status === 'aberta') {
                    $quando = LeitorXlsx::data($l['Data Pagamento'] ?? null) ?? today()->toDateString();
                    $existente->update(['status' => 'paga', 'pago_em' => $quando.' 12:00:00', 'forma_paga' => $existente->forma_paga ?: self::formaPaga((string) ($l['Forma'] ?? ''))]);
                    $this->relatorios['baixado_pelo_sistema_antigo'][] = ['pagar', $titulo, $parcela, number_format($valor / 100, 2, ',', ''), $quando];
                    $baixadas++;
                }

                continue;
            }
            $nome = trim((string) ($l['Fornecedor'] ?? ''));
            $cands = $nome !== '' ? $porNome->get(self::chaveNome($nome)) : null;
            $fornecedorId = $cands && $cands->count() === 1 ? $cands->first()->id : null;
            if (! $fornecedorId && $nome !== '') {
                $this->relatorios['conta_pagar_sem_fornecedor'][] = [$titulo, $parcela, $nome, number_format($valor / 100, 2, ',', '')];
            }
            $plano = trim((string) ($l['Plano de Conta'] ?? ''));
            $desc = trim((string) ($l['Descrição'] ?? ''));
            $texto = implode(' · ', array_filter([
                $desc !== '' ? $desc : 'Conta do Oficina Inteligente',
                $plano !== '' && mb_strtoupper($plano) !== mb_strtoupper($desc) ? $plano : null,
                $fornecedorId ? null : ($nome ?: null),
            ]));
            $vencimento = LeitorXlsx::data($l['Vencimento/Previsão'] ?? null) ?? today()->toDateString();
            ContaPagar::create([
                'fornecedor_id' => $fornecedorId,
                'categoria' => self::categoriaPagar($plano),
                'descricao' => mb_substr(mb_substr($texto, 0, 200 - mb_strlen($marca) - 1).' '.$marca, 0, 200),
                'documento' => self::texto($l['Nº Documento'] ?? null, 40),
                'valor_centavos' => $valor,
                'vencimento' => $vencimento,
                'status' => $paga ? 'paga' : 'aberta',
                'pago_em' => $paga ? (LeitorXlsx::data($l['Data Pagamento'] ?? null) ?? $vencimento).' 12:00:00' : null,
                'forma_paga' => $paga ? self::formaPaga((string) ($l['Forma'] ?? '')) : null,
                'area' => 'oficina',
            ]);
            $paga ? $pagas++ : $abertas++;
        }
        $this->totais['contas_a_pagar'] = "{$abertas} em aberto e {$pagas} pagas lançadas".($baixadas ? ", {$baixadas} baixadas (pagas no antigo)" : '');
    }

    /** Fornecedor de cada produto (pelo nome) e estoque ideal → mínimo, só onde estiver vazio. */
    public function fornecedorDosProdutos(iterable $linhas): void
    {
        $porNome = Fornecedor::get(['id', 'nome'])->groupBy(fn ($f) => self::chaveNome($f->nome));
        $n = 0;
        foreach ($linhas as $l) {
            $codigo = trim((string) ($l['Código do Produto'] ?? ''));
            $nome = trim((string) ($l['Fornecedor'] ?? ''));
            $ideal = (float) str_replace(',', '.', (string) ($l['Estoque Ideal'] ?? '0'));
            if ($codigo === '' || ($nome === '' && $ideal <= 0)) {
                continue;
            }
            $p = Produto::where('codigo', $codigo)->first();
            if (! $p) {
                continue;
            }
            $cands = $nome !== '' ? $porNome->get(self::chaveNome($nome)) : null;
            $dados = array_filter([
                'fornecedor_id' => ! $p->fornecedor_id && $cands && $cands->count() === 1 ? $cands->first()->id : null,
                'estoque_minimo' => $ideal > 0 && (float) $p->estoque_minimo <= 0 ? $ideal : null,
            ]);
            if ($dados) {
                $p->update($dados);
                $n++;
            }
        }
        $this->totais['produtos_fornecedor'] = "{$n} produtos com fornecedor ou estoque mínimo preenchido";
    }

    /** Orçamentos do sistema antigo (com itens e se cada um foi aprovado), só para consulta. */
    public function orcamentosAnteriores(iterable $cabecalhos, iterable $linhasItens): void
    {
        $itens = [];
        foreach ($linhasItens as $i) {
            $unit = self::centavos($i['Preço de Venda'] ?? null);
            $qtd = (float) str_replace(',', '.', (string) ($i['Quantidade'] ?? '0'));
            $itens[(int) ($i['Código do Orçamento'] ?? 0)][] = array_filter([
                'codigo' => trim((string) ($i['Código do Produto/Serviço'] ?? '')), 'descricao' => trim((string) ($i['Descrição do Produto/Serviço'] ?? '')),
                'quantidade' => $qtd, 'unitario_centavos' => $unit, 'total_centavos' => (int) round($unit * $qtd),
                'executor' => trim((string) ($i['Executor'] ?? '')), 'aprovado' => trim((string) ($i['Aprovado'] ?? '')),
            ], fn ($x) => $x !== '' && $x !== null);
        }
        $porNome = Cliente::get(['id', 'nome'])->groupBy(fn ($c) => self::chaveNome($c->nome));
        $n = 0;
        foreach ($cabecalhos as $o) {
            $num = (int) ($o['Código do Orçamento'] ?? 0);
            if ($num <= 0) {
                continue;
            }
            $cands = $porNome->get(self::chaveNome((string) ($o['Cliente'] ?? '')));
            $placa = Placa::normalizar($o['Placa'] ?? null);
            $lista = $itens[$num] ?? [];
            HistoricoOrcamentoAnterior::updateOrCreate(['numero' => $num], [
                'data' => LeitorXlsx::data($o['Data do Orçamento'] ?? null) ?? today()->toDateString(),
                'status' => self::texto($o['Status do Orçamento'] ?? null, 30), 'cliente_nome' => self::texto($o['Cliente'] ?? null, 150),
                'cliente_id' => $cands && $cands->count() === 1 ? $cands->first()->id : null,
                'placa' => $placa ?: null, 'veiculo_id' => Placa::valida($placa) ? Veiculo::where('placa', $placa)->value('id') : null,
                'veiculo' => self::texto($o['Veículo'] ?? null, 80), 'responsavel' => self::texto($o['Responsável'] ?? null, 80),
                'observacao' => trim(implode("\n", array_filter([trim((string) ($o['Observação'] ?? '')), trim((string) ($o['Observação Interna'] ?? ''))]))) ?: null,
                'finalizado_em' => LeitorXlsx::data($o['Data de Finalização'] ?? null),
                'itens' => $lista, 'total_centavos' => array_sum(array_column($lista, 'total_centavos')),
            ]);
            $n++;
        }
        $this->totais['orcamentos_anteriores'] = "{$n} orçamentos no histórico";
    }

    /** "2013/2014", "2014" ou vazio → [fabricação, modelo]. */
    private static function anos(?string $texto): array
    {
        preg_match_all('/\b(19[5-9]\d|20\d\d)\b/', (string) $texto, $m);
        $a = array_map('intval', $m[1]);

        return [$a[0] ?? null, $a[1] ?? ($a[0] ?? null)];
    }

    /** Forma de pagamento do sistema antigo → forma do sistema (contas pagas). */
    private static function formaPaga(string $forma): ?string
    {
        $f = mb_strtolower(Str::ascii(trim($forma)));

        return match (true) {
            $f === '' => null,
            str_contains($f, 'pix') => 'pix',
            str_contains($f, 'dinheiro') => 'dinheiro',
            str_contains($f, 'debito automatico'), str_contains($f, 'internet'), str_contains($f, 'transfer'), str_contains($f, 'boleto') => 'transferencia',
            str_contains($f, 'debito') => 'debito',
            str_contains($f, 'credito'), str_contains($f, 'cartao') => 'credito',
            default => 'transferencia',
        };
    }

    private static function tipoDocumentoReceber(string $tipo): ?string
    {
        $t = mb_strtolower(Str::ascii($tipo));

        return match (true) {
            $t === '' => null,
            str_contains($t, 'ordem') || $t === 'os' => 'os',
            str_contains($t, 'boleto') => 'boleto',
            str_contains($t, 'cheque') => 'cheque',
            str_contains($t, 'promiss') => 'promissoria',
            str_contains($t, 'carne') => 'carne',
            str_contains($t, 'cart') => 'cartao',
            str_contains($t, 'duplicata') => 'duplicata',
            default => 'outros',
        };
    }

    /** Plano de contas do Oficina Inteligente → categoria de ContaPagar::CATEGORIAS. */
    public static function categoriaPagar(string $plano): string
    {
        $p = mb_strtolower(Str::ascii($plano));
        $regras = [
            'Frota: IPVA, licenciamento e seguro' => ['ipva', 'licenciamento', 'seguro de veiculo', 'dpvat'],
            'Frota: financiamento' => ['financiamento', 'consorcio'],
            'Multas de trânsito' => ['multa de veiculo'],
            'Frota: manutenção' => ['veiculo da empresa', 'manutencao do veiculo'],
            'Salários' => ['salario', '13', 'ferias', 'fgts', 'inss', 'rescisao', 'vale', 'hora extra', 'pro-labore', 'adiantamento', 'funcionario', 'cesta', 'plano de saude', 'exame', 'uniforme', 'participacao'],
            'Impostos' => ['das/', 'simples', 'darf', 'iss', 'iptu', 'iof', 'contribuicao sindical'],
            'Aluguel' => ['aluguel'],
            'Energia e água' => ['energia', 'agua'],
            'Internet e telefone' => ['internet', 'telefone', 'provedor', 'tv a cabo'],
            'Ferramentas e equipamentos' => ['ferramenta', 'maquina', 'equipamento', 'computador', 'moveis'],
            'Sistemas e serviços' => ['sistema', 'software', 'contador', 'consultoria', 'google', 'sms', 'advogado', 'alarme', 'propaganda', 'grafica', 'prestacao de servico', 'tarifa', 'taxa de adm', 'taxa de ant'],
            'Peças e fornecedores' => ['peca', 'distribuidor', 'concessionaria', 'estoque', 'frete', 'transportador', 'acacia', 'fatura'],
        ];
        foreach ($regras as $categoria => $palavras) {
            foreach ($palavras as $w) {
                if (str_contains($p, $w)) {
                    return $categoria;
                }
            }
        }

        return 'Outros';
    }

    private function atualizar(\Illuminate\Database\Eloquent\Model $m, array $dados): void
    {
        if (! $this->preservar) {
            $m->update($dados);

            return;
        }
        $vazio = fn ($k, $v) => $v === null || $v === '' || (str_ends_with($k, '_centavos') && (int) $v === 0);
        $novos = array_filter($dados, fn ($v, $k) => ! in_array($k, self::NUNCA_NA_ATUALIZACAO, true) && $vazio($k, $m->getAttribute($k)) && ! $vazio($k, $v), ARRAY_FILTER_USE_BOTH);
        if ($novos) {
            $m->update($novos);
        }
    }

    private static function fonte(string|iterable $arquivo): iterable
    {
        return is_string($arquivo) ? LeitorXlsx::linhas($arquivo) : $arquivo;
    }

    /**
     * Backup em planilha única (abas Produtos, Clientes, Fornecedores, OS_Itens, Contas_a_Receber
     * e Contas_a_Pagar, cabeçalho na linha 1). Converte os nomes das colunas para os dos
     * relatórios do sistema antigo e usa a mesma importação.
     */
    public function planilhaUnica(string $arquivo): void
    {
        $mapa = fn (string $aba, array $de) => (function () use ($arquivo, $aba, $de) {
            foreach (LeitorXlsx::linhas($arquivo, 1, $aba) as $l) {
                $out = $l;
                foreach ($de as $novo => $velho) {
                    $out[$novo] = $l[$velho] ?? null;
                }
                yield $out;
            }
        })();
        $pessoa = ['Código' => 'codigo_antigo', 'Nome/Fantasia' => 'nome', 'Razão Social' => 'razao_social', 'Apelido' => 'apelido',
            'Tipo (F/J)' => 'pessoa', 'CPF/CNPJ' => 'cpf_cnpj', 'RG/Inscrição Estadual' => 'rg_ie', 'Data de Nascimento' => 'data_nascimento',
            'Celular/WhatsApp' => 'celular', 'Telefone 1' => 'telefone1', 'Telefone 2' => 'telefone2', 'Telefone 3' => 'telefone3',
            'E-mail' => 'email', 'CEP' => 'cep', 'Logradouro' => 'logradouro', 'Número' => 'numero', 'Complemento' => 'complemento',
            'Bairro' => 'bairro', 'Cidade' => 'cidade', 'UF' => 'uf', 'Observação' => 'observacao', 'Data de Cadastro' => 'data_cadastro'];
        $titulo = ['Código do Título' => 'Código', 'Parcela' => 'Parc', 'Descrição' => 'Descrição', 'Plano de Conta' => 'Plano de Conta', 'Status' => 'Status'];

        $this->produtos(LeitorXlsx::linhas($arquivo, 1, 'Produtos'));
        $this->clientes($mapa('Clientes', $pessoa));
        $this->fornecedores($mapa('Fornecedores', $pessoa));
        $this->ordensDeServico([], LeitorXlsx::linhas($arquivo, 1, 'OS_Itens'));
        $this->contasAReceber($mapa('Contas_a_Receber', $titulo + ['Cliente' => 'Cliente/Fornecedor', 'Valor (R$)' => 'Vl. a Receber', 'Vencimento' => 'Previsão', 'Data Recebimento' => 'Dt. Recbto']));
        $this->contasAPagar($mapa('Contas_a_Pagar', $titulo + ['Fornecedor' => 'Cliente/Fornecedor', 'Nº Documento' => 'Nº Doc.', 'Valor (R$)' => 'Vl. a Pagar',
            'Vencimento/Previsão' => 'Previsão', 'Data Pagamento' => 'Dt. Pgto', 'Valor Pago (R$)' => 'Vl. Pago']));
    }

    /**
     * Pasta com a exportação do Oficina Inteligente (ExportacaoProduto_*.xls, ExportacaoCliente_*,
     * ExportacaoFornecedor_*, ExportacaoOS_* + ExportacaoOSItem_*, ExportacaoContaReceber_*,
     * ExportacaoContaPagar_*). Traduz as colunas para as dos relatórios e usa a mesma importação.
     */
    public function exportacao(string $pasta): void
    {
        $arquivo = function (string $prefixo) use ($pasta): ?string {
            $achados = glob(rtrim($pasta, '/')."/*{$prefixo}*.xls") ?: [];
            usort($achados, fn ($a, $b) => filemtime($b) <=> filemtime($a));

            return $achados[0] ?? null;
        };
        $ler = fn (?string $f) => $f ? LeitorExportacaoOi::linhas($f) : [];
        $traduzir = fn (iterable $linhas, array $de) => (function () use ($linhas, $de) {
            foreach ($linhas as $l) {
                $out = [];
                foreach ($de as $novo => $velho) {
                    $out[$novo] = $l[$velho] ?? null;
                }
                yield $out;
            }
        })();
        // Pessoas: na exportação o celular costuma vir no "Telefone 5"; o primeiro que tiver vira o WhatsApp.
        $pessoas = fn (iterable $linhas) => (function () use ($linhas) {
            foreach ($linhas as $l) {
                $fones = array_values(array_filter(array_map(fn ($k) => trim((string) ($l[$k] ?? '')), ['Telefone 5', 'Telefone 1', 'Telefone 2', 'Telefone 3', 'Telefone 4'])));
                yield ['Código' => $l['Codigo'] ?? null, 'Nome/Fantasia' => $l['Nome'] ?? null, 'Razão Social' => $l['Razão Social'] ?? null,
                    'CPF/CNPJ' => $l['CPF/CNPJ'] ?? null, 'RG/Inscrição Estadual' => $l['RG/IE'] ?? null, 'Data de Nascimento' => $l['Dt. Nascimento'] ?? null,
                    'Celular/WhatsApp' => $fones[0] ?? null, 'Telefone 1' => $fones[1] ?? null, 'Telefone 2' => $fones[2] ?? null,
                    'E-mail' => $l['e-mail'] ?? null, 'CEP' => $l['CEP'] ?? null, 'Logradouro' => $l['Endereço'] ?? null, 'Bairro' => $l['Bairro'] ?? null,
                    'Cidade' => $l['Cidade'] ?? null, 'UF' => $l['Estado'] ?? null, 'Observação' => $l['Observação'] ?? null, 'Data de Cadastro' => $l['Data Do Cadastro'] ?? null];
            }
        })();
        $faltando = array_filter(['ExportacaoProduto', 'ExportacaoCliente', 'ExportacaoFornecedor', 'ExportacaoOS_', 'ExportacaoOSItem', 'ExportacaoContaReceber', 'ExportacaoContaPagar'], fn ($p) => ! $arquivo($p));
        if ($faltando) {
            $this->totais['arquivos_faltando'] = implode(', ', $faltando).' (essas partes não foram atualizadas)';
        }

        if ($f = $arquivo('ExportacaoProduto')) {
            $this->produtos($traduzir($ler($f), ['Codigo' => 'Código do Produto', 'Descricao' => 'Descrição do Produto', 'Aplicacao' => 'Aplicação',
                'NCM' => 'NCM', 'DescricaoDoGrupo' => 'Grupo do Produto', 'PrecoDeCusto' => 'Preço de Custo', 'PrecoDeCompra' => 'Preço de Compra',
                'Marca' => 'Marca', 'Referencia' => 'Referência', 'CodigoDeBarra' => 'Código de Barra', 'Unidade' => 'Unidade',
                'Endereco' => 'Endereço', 'PrecoDeVenda' => 'Preço de Venda', 'Ativo' => 'Ativo']));
        }
        if ($f = $arquivo('ExportacaoCliente')) {
            $this->clientes($pessoas($ler($f)));
        }
        if ($f = $arquivo('ExportacaoFornecedor')) {
            $this->fornecedores($pessoas($ler($f)));
        }
        if ($f = $arquivo('ExportacaoProduto')) {
            $this->fornecedorDosProdutos($ler($f));
        }
        if (($f = $arquivo('ExportacaoOS_')) && ($fi = $arquivo('ExportacaoOSItem'))) {
            $itens = [];
            foreach ($ler($fi) as $i) {
                $itens[(int) ($i['Código da OS'] ?? 0)][] = $i;
            }
            $pagamentos = [];
            if ($fp = $arquivo('ExportacaoOSPagamento')) {
                foreach ($ler($fp) as $pg) {
                    $pagamentos[(int) ($pg['Código da OS'] ?? 0)][] = array_filter([
                        'parcela' => trim((string) ($pg['Nº da Parcela'] ?? '')), 'forma' => trim(preg_replace('/\s+/', ' ', (string) ($pg['Forma de Pagto'] ?? ''))),
                        'vencimento' => LeitorXlsx::data($pg['Data de Vencimento'] ?? null), 'valor_centavos' => self::centavos($pg['Valor da Parcela'] ?? null),
                    ], fn ($x) => $x !== null && $x !== '');
                }
            }
            $linhas = (function () use ($ler, $f, $itens, $pagamentos) {
                foreach ($ler($f) as $o) {
                    $n = (int) ($o['Código da OS'] ?? 0);
                    $km = (int) preg_replace('/\D/', '', (string) ($o['Hodômetro do Veículo'] ?? ''));
                    $extra = array_filter([
                        'km' => $km > 0 && $km < 3000000 ? $km : null, 'chassi' => self::texto($o['Chassi'] ?? null, 30), 'cor' => self::texto($o['Cor'] ?? null, 30),
                        'ano' => self::texto($o['Ano do Veículo'] ?? null, 12), 'motor' => self::texto($o['Motorização'] ?? null, 40),
                        'observacao' => trim(implode("\n", array_filter([trim((string) ($o['Observação'] ?? '')), trim((string) ($o['Observação Interna'] ?? ''))]))) ?: null,
                        'finalizada_em' => LeitorXlsx::data($o['Data de Término da OS'] ?? null), 'pagamentos' => $pagamentos[$n] ?? null,
                    ], fn ($x) => $x !== null && $x !== '');
                    $cab = ['OS' => $n, 'Data OS' => $o['Data da OS'] ?? null, 'Cliente' => $o['Cliente'] ?? '', 'Placa' => $o['Placa'] ?? '',
                        'Veículo' => $o['Veículo'] ?? '', 'Responsável' => $o['Responsável'] ?? '', 'Status' => $o['Status da OS'] ?? '', '_extra' => $extra];
                    if (empty($itens[$n])) {
                        yield $cab;

                        continue;
                    }
                    foreach ($itens[$n] as $i) {
                        $unit = self::centavos($i['Preço de Venda'] ?? null);
                        $qtd = (float) str_replace(',', '.', (string) ($i['Quantidade'] ?? '0'));
                        yield $cab + ['Código' => $i['Código do Produto/Serviço'] ?? '', 'Descrição do Produto/Serviço' => $i['Descrição do Produto/Serviço'] ?? '',
                            'Qtd' => $qtd, 'RS Venda Unitário' => $unit / 100, 'R$ Total' => round($unit * $qtd) / 100, 'Executor' => $i['Executor'] ?? ''];
                    }
                }
            })();
            $this->ordensDeServico([], $linhas);
        }
        if (($f = $arquivo('ExportacaoOrcamento_')) && ($fi = $arquivo('ExportacaoOrcamentoItem'))) {
            $this->orcamentosAnteriores($ler($f), $ler($fi));
        }
        $titulo = ['Código do Título' => 'Codigo', 'Parcela' => 'Parcela', 'Descrição' => 'Descrição da Conta', 'Plano de Conta' => 'Descrição Plano de Conta', 'Status' => 'Status',
            'Nº Documento' => 'Nº do Documento', 'Emissão' => 'Data de Emissão', 'Tipo Documento' => 'Tipo Documento'];
        if ($f = $arquivo('ExportacaoContaReceber')) {
            $this->contasAReceber($traduzir($ler($f), $titulo + ['Cliente' => 'Nome do Cliente', 'Valor (R$)' => 'Valor do Documento',
                'Vencimento' => 'Dt. de Vencimento', 'Data Recebimento' => 'Data de Recebimento', 'Forma' => 'Forma De Recebimento']));
        }
        if ($f = $arquivo('ExportacaoContaPagar')) {
            $this->contasAPagar($traduzir($ler($f), $titulo + ['Fornecedor' => 'Nome do Fornecedor', 'Nº Documento' => 'Nº do Documento',
                'Valor (R$)' => 'Valor do Documento', 'Vencimento/Previsão' => 'Dt. de Vencimento', 'Data Pagamento' => 'Data de Pagamento', 'Valor Pago (R$)' => 'Valor Pago', 'Forma' => 'Forma De Pagamento']));
        }
    }

    private function documento(string $tipo, string $codigo, string $nome, ?string $doc): ?string
    {
        $d = Documento::normalizar($doc);
        if ($d === '') {
            return null;
        }
        if (! Documento::valido($d)) {
            $this->relatorios['documento_invalido'][] = [$tipo.' (inválido)', $codigo, $nome, $doc];

            return null;
        }

        return $d;
    }

    public static function centavos(mixed $v): int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return 0;
        }

        return is_numeric($v) ? (int) round(((float) $v) * 100) : \App\Support\Dinheiro::paraCentavos($v);
    }

    private static function texto(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    public static function chaveNome(?string $nome): string
    {
        return preg_replace('/\s+/', ' ', mb_strtoupper(trim(Str::ascii((string) $nome))));
    }
}
