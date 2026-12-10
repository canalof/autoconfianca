# Importação do Oficina Inteligente

O Oficina Inteligente não tem backup: os dados saem pelos relatórios. Use a exportação de 26/11/2026 (ou uma nova, com os mesmos nomes de arquivo).

**Os dados dos clientes nunca vão para o GitHub.** Copie os arquivos direto para o servidor (WinSCP ou `scp`) numa pasta fora do sistema, por exemplo `/root/importacao/`.

## Arquivos

| Arquivo | Vai para |
|---|---|
| `Estoque_Completo_*.xlsx` | Produtos (código, nome, aplicação no campo próprio, grupo como categoria, marca, referência, NCM, unidade, custo, preço) |
| `Clientes_*.xlsx` | Clientes (com o código antigo, para casar com as OS) |
| `Fornecedores_*.xlsx` | Fornecedores |
| `Contas_a_Receber_Em_Aberto_*.xlsx` | Contas a receber em aberto |
| `Contas_a_Pagar_*.xlsx` | Contas a pagar, pagas e em aberto (só um arquivo na pasta) |
| `OS_com_Itens_*.xlsx` (pasta separada) | Veículos (pela placa) e histórico das OS antigas |

Os relatórios de OS vieram em `.xls`. Converta antes (no servidor, com o LibreOffice instalado):

```bash
cd /root/importacao/os && soffice --headless --convert-to xlsx *.xls
```

## Rodar

Primeiro simule (não grava nada, só mostra os totais e gera os relatórios):

```bash
cd /var/www/autoconfianca
php artisan autoconfianca:importar /root/importacao --os=/root/importacao/os --simular
```

Se estiver tudo certo, rode de verdade (sem `--simular`). Pode rodar de novo depois, com uma exportação mais nova: produtos casam pelo código, clientes e fornecedores pelo código antigo, OS pelo número e títulos pelo código + parcela. Nada é duplicado.

Na exportação de 26/11/2026: 4.366 produtos, 872 clientes, 156 fornecedores, 665 veículos, 1.528 OS antigas e 14 títulos.

Na exportação de 27/11/2026 (segunda rodada, só OS e contas a pagar): OS de abr/2025 a nov/2026 (2.187 no histórico, 870 veículos) e 1.910 contas a pagar (251 em aberto, R$ 309.638,17).

### Contas a pagar

Vêm do relatório **Financeiro > Relatórios > Contas a Pagar e Pagas por Data** (em Excel, no máximo 90 dias por vez), juntados num arquivo só com o cabeçalho na linha 1: `Código do Título`, `Parcela`, `Plano de Conta`, `Fornecedor`, `Descrição`, `Nº Documento`, `Vencimento/Previsão`, `Valor (R$)`, `Status` (PAG, AND, ATR), `Data Pagamento`, `Valor Pago (R$)`.

- Casam pelo código + parcela, gravados na descrição como `[OI-P 123 1/3]`. Rodar de novo não duplica.
- PAG entra como paga, com a data do pagamento; AND e ATR entram em aberto. Tudo na área Oficina.
- O plano de contas antigo vira uma categoria do sistema (`OficinaInteligente::categoriaPagar`) e fica escrito na descrição.
- Faturas de cartão vêm com valor previsto zero: se pagas, entram com o valor pago; se em aberto, não entram (relatório `conta_pagar_sem_valor`).

## Atualizar com a exportação nova (arquivos Exportacao*.xls)

O Oficina Inteligente passou a exportar em arquivos `ExportacaoProduto_*.xls`, `ExportacaoCliente_*`, `ExportacaoFornecedor_*`, `ExportacaoOS_*` + `ExportacaoOSItem_*`, `ExportacaoContaReceber_*` e `ExportacaoContaPagar_*` (o .xls é uma página HTML; `Support/LeitorExportacaoOi` lê). Coloque todos numa pasta no servidor e passe a **pasta** para o mesmo comando de atualização:

```bash
cd /var/www/autoconfianca
sudo -u $(stat -c %U .env) php artisan autoconfianca:atualizar /root/exportacao --simular
sudo -u $(stat -c %U .env) php artisan autoconfianca:atualizar /root/exportacao
```

As regras são as mesmas da planilha única (abaixo): só acrescenta, não sobrescreve, nada duplica. Além do que a planilha única traz, a exportação nova acrescenta:

- OS antigas com km, chassi, cor, ano, motor, observação, data de término, executor de cada item e **como foi paga** (`ExportacaoOSPagamento`); os carros têm cor, chassi, motor, ano e km completados onde estiverem vazios.
- **Orçamentos antigos** (`ExportacaoOrcamento` + `ExportacaoOrcamentoItem`) na tabela `historico_orcamentos_anteriores`, com o status e quais itens foram aprovados. Aparecem na ficha do veículo.
- Fornecedor de cada produto (pelo nome) e estoque ideal como estoque mínimo.
- Celular que vem no "Telefone 5" vira o WhatsApp.
- Forma de pagamento das contas pagas; nº, tipo e emissão do documento nas contas a receber.

Não usados: entradas de nota (13 notas, sem número nem chave), funcionários (já cadastrados como usuários) e a origem da mercadoria (todos "0 - Nacional"). Orçamentos, entradas de nota e funcionários da exportação não são usados. O estoque da exportação continua sem saldo positivo (todos zerados ou negativos), então saldo não é importado. Apague a pasta do servidor depois.

## Atualizar com um backup mais novo (planilha única)

Quando vier um backup novo do sistema antigo numa planilha só (`dados_sistema_antigo.xlsx`, com as abas Produtos, Clientes, Fornecedores, OS_Itens, Contas_a_Receber e Contas_a_Pagar), use o comando de **atualização**. Ele só acrescenta:

- Cliente, fornecedor, produto, veículo, OS e conta que ainda não existem entram.
- O que já existe **não é sobrescrito**: só campos vazios são preenchidos (ex.: e-mail, custo, referência). Nome, preço, telefone e o que a equipe corrigiu ficam como estão.
- Carro que já tem dono no sistema continua com ele.
- Conta a pagar/receber importada antes que foi paga ou recebida no sistema antigo depois recebe baixa aqui (sem mexer no caixa). Lista em `baixado_pelo_sistema_antigo.csv`.
- Conta já recebida no antigo que nunca foi importada não entra (não é dívida).
- Saldo de estoque continua não sendo importado.

```bash
cd /var/www/autoconfianca
sudo -u www-data php artisan autoconfianca:atualizar /root/importacao/dados_sistema_antigo.xlsx --simular
sudo -u www-data php artisan autoconfianca:atualizar /root/importacao/dados_sistema_antigo.xlsx
```

A simulação mostra, para cada tipo, quantos havia antes, quantos ficam depois e quantos são novos. Pode rodar de novo com outro backup: nada duplica.

Os arquivos `importar_clientes.csv` e `importar_produtos.csv` que vêm junto **não** devem ser usados na tela de importação: eles não têm o código antigo e duplicariam o que já está no sistema.

## O que NÃO é importado, de propósito

- **Saldo do estoque.** No sistema antigo nenhum produto tinha saldo positivo (2.437 zerados e 1.929 negativos). Todos entram com saldo zero. No primeiro dia, faça a contagem em **Balanço de estoque**, no menu do sistema (dá para lançar por planilha).
- **OS antigas como OS do sistema.** Elas ficam como histórico só para consulta: aparecem na ficha do veículo (todas) e na área do cliente (só as do próprio cliente; o cliente não vê serviços de um dono anterior do carro).

## Relatórios para conferir

Ficam em `storage/app/importacao/<data>/` (abrem no Excel):

| Relatório | O que fazer |
|---|---|
| `placa_com_mais_de_um_dono.csv` | O carro ficou com o dono da OS mais recente. Confira se foi venda do carro ou erro de digitação. |
| `os_sem_cliente_no_cadastro.csv` | OS cujo cliente não foi achado pelo nome (ou o nome se repete no cadastro). A OS fica no histórico do veículo, sem cliente. |
| `documento_invalido.csv` | CPF/CNPJ inválido ou repetido: o cliente entra sem documento. |
| `ncm_invalido.csv` | NCM sem 8 dígitos: o produto entra sem NCM. Precisa corrigir antes de emitir nota. |
| `titulo_sem_cliente.csv` | Título sem cliente achado: entra com o nome na descrição. |
| `conta_pagar_sem_fornecedor.csv` | Conta a pagar sem fornecedor achado pelo nome: entra com o nome na descrição. |
| `conta_pagar_sem_valor.csv` | Fatura em aberto com valor zero no sistema antigo: não entra. Lance quando a fatura chegar. |

Na exportação de 26/11/2026: 21 placas com mais de um dono, 13 OS sem cliente, nenhum NCM ou documento inválido.

## Separar a aplicação do nome (produtos importados antes de 02/12/2026)

Importações antigas colavam a aplicação no nome ("PASTILHA - ONIX"). Para separar sem mexer em mais nada (só altera produto cujo nome ainda está exatamente nesse formato):

```
php artisan autoconfianca:separar-aplicacao /root/importacao/Estoque_Completo_AAAA-MM-DD.xlsx --simular
php artisan autoconfianca:separar-aplicacao /root/importacao/Estoque_Completo_AAAA-MM-DD.xlsx
```

## Planilha de estoque da oficina (ESTOQUE.xlsx)

Abas PNEU, FILTROS, ÓLEOS e PEÇAS, com blocos lado a lado. Comando:

```bash
sudo -u $(stat -c %U .env) php artisan autoconfianca:importar-estoque /tmp/ESTOQUE.xlsx --simular
sudo -u $(stat -c %U .env) php artisan autoconfianca:importar-estoque /tmp/ESTOQUE.xlsx --ok=1
```

- Preço de venda e custo da planilha passam a valer. Produto já cadastrado (mesma referência, código ou nome) não muda de nome; só completa marca, referência, aplicação e categoria vazias.
- Peça repetida para outro carro (mesma referência) vira um produto só, com as aplicações somadas.
- Quantidade só entra em produto com saldo zero (pneus têm número). "ok" = tem, sem contar: com `--ok=1` recebe 1 unidade; o balanço acerta depois.
- Coluna "GUTO (30%)" é ignorada. Óleo de motor fica em litro (L).
- O arquivo é dado real: não entra no repositório. Apague do /tmp depois.

## Planilha de fechamento de caixa (feita à mão)

`php artisan autoconfianca:importar-fechamento /tmp/FECHAMENTO_DE_CAIXA.xlsx --ate=03/12/2026 --simular` (o `--ate` é opcional e limita o último dia) mostra dia a dia (cartão, dinheiro, pix, total e se bate com o TOTAL da planilha). Sem `--simular`, cada dia vira um caixa já fechado em Financeiro > Caixa:

- um recebimento por forma; cartão vem somado (débito e crédito juntos) e entra como crédito, com isso escrito na descrição;
- a coluna Saída ("50,00 uber") vira pagamento em dinheiro;
- dia que já tem caixa no sistema, hoje e dias futuros ficam de fora; rodar de novo não duplica;
- bloco sem "FECHAMENTO - dd/mm" no título é ignorado.

Apague a planilha do servidor depois (dados reais não ficam guardados).
