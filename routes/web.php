<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\CaixaController;
use App\Http\Controllers\ComissaoController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\ContaPagarController;
use App\Http\Controllers\ContaReceberController;
use App\Http\Controllers\FornecedorController;
use App\Http\Controllers\LembreteController;
use App\Http\Controllers\NotaFiscalController;
use App\Http\Controllers\ProdutoController;
use App\Http\Controllers\RecebimentoController;
use App\Http\Controllers\RelatorioController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\OrcamentoPublicoController;
use App\Http\Controllers\OrdemServicoController;
use App\Http\Controllers\OrdemServicoFotoController;
use App\Http\Controllers\OrdemServicoItemController;
use App\Http\Controllers\PainelController;
use App\Http\Controllers\RecepcaoController;
use App\Http\Controllers\ServicoController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VeiculoController;
use Illuminate\Support\Facades\Route;

Route::view('/instalar', 'instalar')->name('instalar');

// Site público
// O site público agora é estático na raiz do domínio; esta rota só redireciona para ele.
Route::get('/institucional', [\App\Http\Controllers\SiteController::class, 'inicio'])->name('site.inicio');
Route::get('/servicos/{slug}', [\App\Http\Controllers\SiteController::class, 'servico'])->name('site.servico');
Route::get('/sitemap.xml', [\App\Http\Controllers\SiteController::class, 'sitemap'])->name('site.sitemap');
Route::get('/robots.txt', [\App\Http\Controllers\SiteController::class, 'robots'])->name('site.robots');

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [AuthController::class, 'form'])->name('login');
    Route::post('/entrar', [AuthController::class, 'entrar'])->middleware('throttle:login')->name('login.entrar');
    Route::get('/entrar/codigo', [\App\Http\Controllers\DoisFatoresController::class, 'form'])->name('login.codigo');
    Route::post('/entrar/codigo', [\App\Http\Controllers\DoisFatoresController::class, 'verificar'])->middleware('throttle:login')->name('login.codigo.verificar');
    Route::get('/esqueci-senha', [\App\Http\Controllers\RecuperarSenhaController::class, 'form'])->name('password.request');
    Route::post('/esqueci-senha', [\App\Http\Controllers\RecuperarSenhaController::class, 'enviar'])->middleware('throttle:login')->name('password.email');
    Route::get('/redefinir-senha/{token}', [\App\Http\Controllers\RecuperarSenhaController::class, 'redefinirForm'])->name('password.reset');
    Route::post('/redefinir-senha', [\App\Http\Controllers\RecuperarSenhaController::class, 'redefinir'])->middleware('throttle:login')->name('password.update');
});

// Área do cliente: celular + código pelo WhatsApp, depois abre o portal do cliente
Route::prefix('area-do-cliente')->name('cliente.')->controller(\App\Http\Controllers\AreaClienteController::class)->group(function () {
    Route::get('/', 'entrarForm')->name('inicio');
    Route::get('/entrar', 'entrarForm')->name('entrar');
    Route::post('/entrar', 'enviarCodigo')->middleware('throttle:cliente-codigo')->name('codigo.enviar');
    Route::get('/codigo', 'codigoForm')->name('codigo');
    Route::post('/codigo', 'verificar')->middleware('throttle:cliente-verificar')->name('codigo.verificar');
    Route::get('/escolher', 'escolherForm')->name('escolher');
    Route::post('/escolher', 'escolher')->name('escolher.salvar');
    Route::post('/sair', 'sair')->name('sair');
});

Route::get('/cliente/{token}', [\App\Http\Controllers\PortalClienteController::class, 'ver'])->middleware('throttle:orcamento')->name('portal.ver');
// Webhook da Evolution API (WhatsApp): sem login e sem CSRF, protegido por token; ver EvolutionWebhookController.
Route::post('/webhook/evolution', \App\Http\Controllers\EvolutionWebhookController::class)->middleware('throttle:webhook-evolution')->name('webhook.evolution');
Route::post('/webhooks/evolution', \App\Http\Controllers\EvolutionWebhookController::class)->middleware('throttle:webhook-evolution');
// Pedido de agendamento do site institucional (estático): sem login e sem CSRF; ver AgendamentoSiteController.
Route::post('/agendar', \App\Http\Controllers\AgendamentoSiteController::class)->middleware('throttle:agendar-site')->name('site.agendar');
Route::post('/cliente/{token}/agendamento', [\App\Http\Controllers\PortalClienteController::class, 'solicitar'])->middleware('throttle:orcamento')->name('portal.solicitar');
Route::post('/cliente/{token}/agendamento/{solicitacao}/responder', [\App\Http\Controllers\PortalClienteController::class, 'responderProposta'])->whereNumber('solicitacao')->middleware('throttle:orcamento')->name('portal.proposta.responder');

// Orçamento que o cliente abre pelo link do WhatsApp (sem login)
Route::middleware('throttle:orcamento')->group(function () {
    Route::get('/orcamento/{token}', [OrcamentoPublicoController::class, 'ver'])->name('orcamento.ver');
    Route::post('/orcamento/{token}', [OrcamentoPublicoController::class, 'aprovar'])->middleware('throttle:orcamento-aprovar')->name('orcamento.aprovar');
    Route::get('/orcamento/{token}/foto/{foto}', [OrcamentoPublicoController::class, 'foto'])->whereNumber('foto')->name('orcamento.foto');
});

Route::middleware('auth')->group(function () {
    Route::get('/whatsapp', [\App\Http\Controllers\WhatsappController::class, 'index'])->name('whatsapp.index');
    Route::get('/mensalidade', [\App\Http\Controllers\MensalidadeController::class, 'index'])->name('mensalidade.index');
    Route::post('/mensalidade/{fatura}/paguei', [\App\Http\Controllers\MensalidadeController::class, 'informar'])->whereNumber('fatura')->middleware('throttle:10,1')->name('mensalidade.informar');
    Route::get('/whatsapp/conectar', [\App\Http\Controllers\WhatsappController::class, 'conectar'])->name('whatsapp.conectar');
    Route::post('/whatsapp/teste', [\App\Http\Controllers\WhatsappController::class, 'teste'])->middleware('throttle:10,1')->name('whatsapp.teste');
    Route::get('/whatsapp/conectar/qr', [\App\Http\Controllers\WhatsappController::class, 'qr'])->middleware('throttle:60,1')->name('whatsapp.qr');
    Route::get('/financeiro/pix', [\App\Http\Controllers\PixController::class, 'index'])->middleware('modulo:bancos')->name('pix.index');
    Route::post('/financeiro/pix', [\App\Http\Controllers\PixController::class, 'store'])->middleware('throttle:10,1')->middleware('modulo:bancos')->name('pix.store');
    Route::post('/financeiro/pix/{cobranca}/cancelar-rascunho', [\App\Http\Controllers\PixController::class, 'cancelarRascunho'])->middleware('throttle:10,1')->middleware('modulo:bancos')->name('pix.cancelar-rascunho');
    Route::post('/financeiro/pix/{cobranca}/confirmar-manual', [\App\Http\Controllers\PixController::class, 'confirmarManual'])->middleware('throttle:10,1')->middleware('modulo:bancos')->name('pix.confirmar-manual');
    Route::get('/financeiro/bancos', [\App\Http\Controllers\BancoController::class, 'index'])->middleware('modulo:bancos')->name('bancos.index');
    Route::post('/financeiro/bancos', [\App\Http\Controllers\BancoController::class, 'store'])->middleware('modulo:bancos')->name('bancos.store');
    Route::put('/financeiro/bancos/{conta}/pix', [\App\Http\Controllers\BancoController::class, 'configurarPix'])->middleware('modulo:bancos')->name('bancos.pix');
    Route::post('/financeiro/bancos/{conta}/movimentos', [\App\Http\Controllers\BancoController::class, 'movimento'])->middleware('modulo:bancos')->name('bancos.movimento');
    Route::post('/financeiro/bancos/{conta}/importar-ofx', [\App\Http\Controllers\BancoController::class, 'importarOfx'])->middleware('modulo:bancos')->name('bancos.importar.ofx');
    Route::post('/financeiro/bancos/movimentos/{movimento}/conciliar', [\App\Http\Controllers\BancoController::class, 'conciliar'])->middleware('modulo:bancos')->name('bancos.conciliar');
    Route::post('/financeiro/bancos/movimentos/{movimento}/desfazer', [\App\Http\Controllers\BancoController::class, 'desfazerConciliacao'])->middleware('modulo:bancos')->name('bancos.desfazer');
    Route::post('/financeiro/bancos/{conta}/importar-csv', [\App\Http\Controllers\BancoController::class, 'importarCsv'])->middleware('modulo:bancos')->name('bancos.importar');

    Route::post('/sair', [AuthController::class, 'sair'])->name('logout');
    Route::get('/', PainelController::class)->name('painel');
    Route::post('/area', \App\Http\Controllers\AreaController::class)->name('area.trocar');

    // Locadora: área separada da oficina (painel, frota, multas; contratos em /locacao).
    Route::prefix('locadora')->name('locadora.')->controller(\App\Http\Controllers\LocadoraController::class)->group(function () {
        Route::get('/', 'painel')->name('painel');
        Route::get('/frota', 'frota')->name('frota.index');
        Route::get('/frota/novo', 'frotaForm')->name('frota.create');
        Route::post('/frota', 'salvarFrota')->name('frota.store');
        Route::get('/frota/{frota}/editar', 'frotaForm')->name('frota.edit');
        Route::put('/frota/{frota}', 'salvarFrota')->name('frota.update');
        Route::get('/frota/{frota}/foto', 'foto')->name('frota.foto');
        Route::post('/frota/{frota}/oficina', 'paraOficina')->name('frota.oficina');
        Route::get('/multas', 'multas')->name('multas.index');
        Route::post('/multas', 'salvarMulta')->name('multas.store');
        Route::put('/multas/{multa}/situacao', 'situacaoMulta')->name('multas.situacao');
        Route::post('/multas/{multa}/cobrar', 'cobrarMulta')->name('multas.cobrar');
    });

    // Recepção por placa
    Route::get('/recepcao', [RecepcaoController::class, 'index'])->name('recepcao');
    Route::get('/buscar', \App\Http\Controllers\BuscaController::class)->name('buscar');
    Route::post('/produtos/{produto}/juntar', [\App\Http\Controllers\ProdutoController::class, 'juntar'])->name('produtos.juntar');
    Route::post('/os/rapido', [\App\Http\Controllers\OrdemServicoController::class, 'rapido'])->name('os.rapido');
    Route::post('/os/balcao', [\App\Http\Controllers\OrdemServicoController::class, 'balcao'])->name('os.balcao');
    Route::view('/tutorial', 'tutorial')->name('tutorial');
    Route::get('/condutores/cnh', [\App\Http\Controllers\ConferenciaCnhController::class, 'index'])->middleware('modulo:condutores')->name('cnh.index');
    Route::prefix('configuracoes/integracoes/cnh')->name('cnh.integracoes.')->middleware('modulo:condutores')->group(function () {
        Route::get('/', [\App\Http\Controllers\CnhIntegracaoController::class, 'index'])->name('index');
        Route::put('/retencao', [\App\Http\Controllers\CnhIntegracaoController::class, 'salvarRetencao'])->name('retencao');
        Route::put('/{provedor}', [\App\Http\Controllers\CnhIntegracaoController::class, 'salvar'])->name('salvar');
        Route::post('/{provedor}/testar', [\App\Http\Controllers\CnhIntegracaoController::class, 'testar'])->middleware('throttle:5,1')->name('testar');
        Route::post('/{provedor}/estado', [\App\Http\Controllers\CnhIntegracaoController::class, 'estado'])->name('estado');
    });
    Route::post('/condutores/cnh', [\App\Http\Controllers\ConferenciaCnhController::class, 'store'])->middleware('modulo:condutores')->middleware('throttle:20,1')->name('cnh.store');
    Route::post('/condutores/cnh/consultar', [\App\Http\Controllers\ConferenciaCnhController::class, 'consultar'])->middleware('modulo:condutores')->middleware('throttle:5,1')->name('cnh.consultar');
    Route::prefix('mobilidade')->name('mobilidade.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MobilidadeController::class, 'index'])->name('index');
        Route::post('/condutores', [\App\Http\Controllers\MobilidadeController::class, 'condutor'])->name('condutor.store');
        Route::get('/condutores/{condutor}', [\App\Http\Controllers\MobilidadeController::class, 'mostrarCondutor'])->name('condutor.show');
        Route::put('/condutores/{condutor}', [\App\Http\Controllers\MobilidadeController::class, 'condutor'])->name('condutor.update');
        Route::post('/condutores/{condutor}/verificar', [\App\Http\Controllers\MobilidadeController::class, 'verificar'])->name('condutor.verificar');
        Route::post('/condutores/{condutor}/consultar', [\App\Http\Controllers\CnhConsultaController::class, 'store'])->middleware('throttle:5,1')->name('condutor.consultar');
        Route::post('/os/{os}/retirada', [\App\Http\Controllers\MobilidadeController::class, 'retirada'])->name('retirada.store');
        Route::put('/politica', [\App\Http\Controllers\MobilidadeController::class, 'politica'])->name('politica');
        Route::get('/documentos', [\App\Http\Controllers\MobilidadeDocumentoController::class, 'index'])->name('documentos');
        Route::put('/modelos/{tipo}', [\App\Http\Controllers\MobilidadeDocumentoController::class, 'modelo'])->name('modelo');
        Route::post('/documentos', [\App\Http\Controllers\MobilidadeDocumentoController::class, 'gerar'])->name('documento.gerar');
        Route::get('/documentos/{documento}', [\App\Http\Controllers\MobilidadeDocumentoController::class, 'mostrar'])->name('documento');
        Route::post('/fotos', [\App\Http\Controllers\MobilidadeDocumentoController::class, 'anexar'])->name('foto.store');
        Route::get('/fotos/{foto}', [\App\Http\Controllers\MobilidadeDocumentoController::class, 'foto'])->name('foto');
    });
    // Locação (módulo ligado por empresa): carro reserva ligado à OS e aluguel sem OS.
    Route::prefix('locacao')->name('locacao.')->group(function () {
        Route::get('/', [\App\Http\Controllers\LocacaoController::class, 'index'])->name('index');
        Route::get('/novo', [\App\Http\Controllers\LocacaoController::class, 'novo'])->name('novo');
        Route::get('/contratos/{reserva}', [\App\Http\Controllers\LocacaoController::class, 'mostrar'])->name('contrato');
        Route::post('/frota', [\App\Http\Controllers\LocacaoController::class, 'frota'])->name('frota.store');
        Route::put('/frota/{frota}', [\App\Http\Controllers\LocacaoController::class, 'frota'])->name('frota.update');
        Route::post('/reservas', [\App\Http\Controllers\LocacaoController::class, 'reservar'])->name('reserva.store');
        Route::post('/reservas/{reserva}/{acao}', [\App\Http\Controllers\LocacaoController::class, 'movimentar'])
            ->whereIn('acao', ['entregar', 'devolver', 'prorrogar', 'cancelar'])->name('reserva.acao');
    });
    Route::get('/recepcao/placa', [RecepcaoController::class, 'buscar'])->middleware('throttle:placa')->name('recepcao.buscar');

    Route::resource('clientes', ClienteController::class);
    Route::post('/clientes/{cliente}/portal', [\App\Http\Controllers\PortalClienteController::class, 'gerar'])->name('clientes.portal');
    Route::delete('/clientes/{cliente}/portal', [\App\Http\Controllers\PortalClienteController::class, 'revogar'])->name('clientes.portal.revogar');
    Route::get('/financeiro/exportar/{tipo}', \App\Http\Controllers\ExportacaoController::class)->whereIn('tipo', ['os', 'receber', 'pagar'])->name('exportar');

    Route::get('/veiculos/{veiculo}/historico-manutencao', \App\Http\Controllers\HistoricoManutencaoController::class)->name('veiculos.historico-manutencao');
    Route::get('/veiculos/{veiculo}/historico-manutencao.csv', [\App\Http\Controllers\HistoricoManutencaoController::class, 'exportarCsv'])->middleware('throttle:30,1')->name('veiculos.historico-manutencao.csv');
    Route::get('/veiculos/{veiculo}/autocenter', [\App\Http\Controllers\AutocenterServicoController::class, 'index'])->name('veiculos.autocenter.index');
    Route::post('/veiculos/{veiculo}/autocenter', [\App\Http\Controllers\AutocenterServicoController::class, 'store'])->middleware('throttle:30,1')->name('veiculos.autocenter.store');
    Route::get('/veiculos/{veiculo}/pneus', [\App\Http\Controllers\PneuInspecaoController::class, 'index'])->name('veiculos.pneus.index');
    Route::post('/veiculos/{veiculo}/pneus', [\App\Http\Controllers\PneuInspecaoController::class, 'store'])->middleware('throttle:30,1')->name('veiculos.pneus.store');
    Route::resource('veiculos', VeiculoController::class);
    Route::post('/veiculos/{veiculo}/transferir', [VeiculoController::class, 'transferir'])->name('veiculos.transferir');

    // Ordens de serviço
    Route::resource('os', OrdemServicoController::class)->parameters(['os' => 'os'])->except(['destroy']);
    Route::post('/os/{os}/acao/{acao}', [OrdemServicoController::class, 'acao'])->whereIn('acao', ['enviar', 'aprovar', 'aprovar-tudo', 'ja-feito', 'iniciar', 'concluir', 'entregar', 'cancelar', 'novo-link', 'reabrir', 'ajustar', 'corrigir-entrada', 'nome-cliente', 'gerar-os', 'situacao-orcamento', 'excluir'])->name('os.acao');
    Route::put('/os/{os}/diagnostico', [OrdemServicoController::class, 'diagnostico'])->name('os.diagnostico');
    Route::put('/os/{os}/desconto', [OrdemServicoController::class, 'desconto'])->name('os.desconto');
    Route::get('/os/{os}/imprimir', [OrdemServicoController::class, 'imprimir'])->name('os.imprimir');
    Route::post('/os/{os}/conversa', [\App\Http\Controllers\OsMensagemController::class, 'store'])->middleware('throttle:30,1')->name('os.mensagens.store');
    Route::post('/os/{os}/itens', [OrdemServicoItemController::class, 'store'])->name('os.itens.store');
    Route::post('/os/{os}/modelos/{modelo}', [\App\Http\Controllers\ModeloOsController::class, 'aplicar'])->name('os.modelo.aplicar');
    Route::put('/os/{os}/itens/{item}', [OrdemServicoItemController::class, 'update'])->name('os.itens.update');
    Route::delete('/os/{os}/itens/{item}', [OrdemServicoItemController::class, 'destroy'])->name('os.itens.destroy');
    Route::post('/os/{os}/fotos', [OrdemServicoFotoController::class, 'store'])->name('os.fotos.store');
    Route::post('/os/{os}/inspecao', [\App\Http\Controllers\OrdemServicoInspecaoController::class, 'store'])->name('os.inspecao.store');
    Route::put('/os/{os}/laudo-alinhamento', [\App\Http\Controllers\OrdemServicoLaudoController::class, 'update'])->name('os.laudo.update');
    Route::put('/os/{os}/compra-peca', [\App\Http\Controllers\OsOperacaoController::class, 'compra'])->name('os.compra-peca');
    Route::get('/os/{os}/compra-peca/{item}', [\App\Http\Controllers\OsOperacaoController::class, 'pedido'])->whereNumber('item')->name('os.pedido-peca');
    Route::post('/os/{os}/terceirizados', [\App\Http\Controllers\OsOperacaoController::class, 'terceirizar'])->name('os.terceirizados.store');
    Route::put('/os/{os}/terceirizados/{terceirizado}', [\App\Http\Controllers\OsOperacaoController::class, 'atualizarTerceirizado'])->name('os.terceirizados.update');
    Route::put('/os/{os}/troca-oleo', [\App\Http\Controllers\OsOperacaoController::class, 'trocaOleo'])->name('os.troca-oleo');
    Route::post('/os/{os}/inspecao/{inspecao}/lembrete', [\App\Http\Controllers\OrdemServicoInspecaoController::class, 'lembrar'])->name('os.inspecao.lembrete');
    Route::post('/os/{os}/garantias', [\App\Http\Controllers\OrdemServicoGarantiaController::class, 'store'])->name('os.garantias.store');
    Route::get('/clientes/{cliente}/extrato-frota', [\App\Http\Controllers\ClienteController::class, 'extratoFrota'])->name('clientes.extrato-frota');
    Route::put('/os/{os}/garantias/{garantia}', [\App\Http\Controllers\OrdemServicoGarantiaController::class, 'update'])->name('os.garantias.update');
    Route::post('/os/{os}/garantias/{garantia}/retorno', [\App\Http\Controllers\OrdemServicoGarantiaController::class, 'retorno'])->name('os.garantias.retorno');
    Route::get('/os/{os}/fotos/{foto}', [OrdemServicoFotoController::class, 'show'])->name('os.fotos.show');
    Route::delete('/os/{os}/fotos/{foto}', [OrdemServicoFotoController::class, 'destroy'])->name('os.fotos.destroy');

    Route::get('/historico/{tipo}/{id}', \App\Http\Controllers\HistoricoController::class)->whereNumber('id')->name('historico');
    Route::get('/cadastros/{tipo}', [\App\Http\Controllers\CadastroAuxiliarController::class, 'index'])->whereIn('tipo', ['categorias', 'fabricantes', 'categorias-servico'])->name('auxiliar.index');
    Route::post('/cadastros/{tipo}', [\App\Http\Controllers\CadastroAuxiliarController::class, 'store'])->whereIn('tipo', ['categorias', 'fabricantes', 'categorias-servico'])->name('auxiliar.store');
    Route::put('/cadastros/{tipo}/{id}', [\App\Http\Controllers\CadastroAuxiliarController::class, 'update'])->whereIn('tipo', ['categorias', 'fabricantes', 'categorias-servico'])->whereNumber('id')->name('auxiliar.update');
    Route::get('/importar/{tipo}', [\App\Http\Controllers\ImportacaoController::class, 'form'])->whereIn('tipo', ['clientes', 'produtos'])->name('importar');
    Route::get('/importar/{tipo}/modelo', [\App\Http\Controllers\ImportacaoController::class, 'modelo'])->whereIn('tipo', ['clientes', 'produtos'])->name('importar.modelo');
    Route::post('/importar/{tipo}', [\App\Http\Controllers\ImportacaoController::class, 'importar'])->whereIn('tipo', ['clientes', 'produtos'])->middleware('throttle:10,1')->name('importar.enviar');
    Route::get('/exportar/{tipo}', [\App\Http\Controllers\ImportacaoController::class, 'exportar'])->whereIn('tipo', ['clientes', 'veiculos', 'produtos', 'fornecedores'])->name('exportar.cadastro');

    Route::resource('servicos', ServicoController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('/modelos-os', [\App\Http\Controllers\ModeloOsController::class, 'index'])->name('modelos-os.index');
    Route::post('/modelos-os', [\App\Http\Controllers\ModeloOsController::class, 'store'])->name('modelos-os.store');
    Route::put('/modelos-os/{modelo}', [\App\Http\Controllers\ModeloOsController::class, 'update'])->name('modelos-os.update');

    // Estoque e compras
    Route::prefix('estoque/balanco')->name('balancos.')->controller(\App\Http\Controllers\BalancoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/novo', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('/planilha', 'planilha')->name('planilha');
        Route::post('/planilha', 'receberPlanilha')->middleware('throttle:10,1')->name('planilha.enviar');
        Route::get('/{balanco}', 'show')->whereNumber('balanco')->name('show');
    });
    Route::resource('produtos', ProdutoController::class);
    Route::post('/produtos/{produto}/movimentar', [ProdutoController::class, 'movimentar'])->name('produtos.movimentar');
    Route::resource('fornecedores', FornecedorController::class)->parameters(['fornecedores' => 'fornecedor'])->except(['show', 'destroy']);
    Route::get('/estoque/analise', [\App\Http\Controllers\PedidoCompraController::class, 'analise'])->name('estoque.analise');
    Route::get('/pedidos-compra', [\App\Http\Controllers\PedidoCompraController::class, 'index'])->name('pedidos-compra.index');
    Route::post('/pedidos-compra', [\App\Http\Controllers\PedidoCompraController::class, 'store'])->name('pedidos-compra.store');
    Route::get('/pedidos-compra/{pedido}', [\App\Http\Controllers\PedidoCompraController::class, 'show'])->name('pedidos-compra.show');
    Route::get('/pedidos-compra/{pedido}/imprimir', [\App\Http\Controllers\PedidoCompraController::class, 'imprimir'])->name('pedidos-compra.imprimir');
    Route::put('/pedidos-compra/{pedido}', [\App\Http\Controllers\PedidoCompraController::class, 'update'])->name('pedidos-compra.update');
    Route::post('/pedidos-compra/{pedido}/{acao}', [\App\Http\Controllers\PedidoCompraController::class, 'acao'])->whereIn('acao', ['enviado', 'cancelar', 'receber'])->name('pedidos-compra.acao');
    Route::resource('compras', CompraController::class)->only(['index', 'store', 'show', 'destroy']);
    Route::post('/compras/{compra}/lancar', [CompraController::class, 'lancar'])->name('compras.lancar');
    Route::get('/compras/{compra}/xml', [CompraController::class, 'xml'])->name('compras.xml');

    // Caixa e financeiro
    Route::get('/caixa', [CaixaController::class, 'index'])->name('caixa.index');
    Route::get('/caixa/{caixa}', [CaixaController::class, 'show'])->name('caixa.show');
    Route::post('/caixa/abrir', [CaixaController::class, 'abrir'])->name('caixa.abrir');
    Route::post('/caixa/movimento', [CaixaController::class, 'movimento'])->name('caixa.movimento');
    Route::post('/caixa/fechar', [CaixaController::class, 'fechar'])->name('caixa.fechar');
    Route::post('/os/{os}/receber', [RecebimentoController::class, 'store'])->name('os.receber');
    Route::get('/financeiro/receber', [ContaReceberController::class, 'index'])->name('receber.index');
    Route::get('/financeiro/receber/nova', [ContaReceberController::class, 'create'])->name('receber.create');
    Route::get('/financeiro/receber/{conta}', [ContaReceberController::class, 'show'])->whereNumber('conta')->name('receber.show');
    Route::put('/financeiro/receber/{conta}', [ContaReceberController::class, 'update'])->whereNumber('conta')->name('receber.update');
    Route::post('/financeiro/receber', [ContaReceberController::class, 'store'])->name('receber.store');
    Route::post('/financeiro/receber/{conta}/receber', [ContaReceberController::class, 'receber'])->name('receber.receber');
    Route::post('/financeiro/receber/cobranca-automatica', [ContaReceberController::class, 'cobrancaAutomatica'])->name('receber.cobranca-automatica');
    Route::post('/financeiro/receber/{conta}/estornar', [ContaReceberController::class, 'estornar'])->name('receber.estornar');
    Route::post('/financeiro/receber/{conta}/cancelar', [ContaReceberController::class, 'cancelar'])->name('receber.cancelar');
    Route::get('/financeiro/pagar', [ContaPagarController::class, 'index'])->name('pagar.index');
    Route::get('/financeiro/pagar/{conta}/imprimir', [\App\Http\Controllers\ContaImpressaoController::class, 'pagar'])->whereNumber('conta')->name('pagar.imprimir');
    Route::get('/financeiro/receber/{conta}/imprimir', [\App\Http\Controllers\ContaImpressaoController::class, 'receber'])->whereNumber('conta')->name('receber.imprimir');
    Route::post('/financeiro/pagar', [ContaPagarController::class, 'store'])->name('pagar.store');
    Route::put('/financeiro/pagar/{conta}', [ContaPagarController::class, 'update'])->name('pagar.update');
    Route::post('/financeiro/pagar/{conta}/pagar', [ContaPagarController::class, 'pagar'])->name('pagar.pagar');
    Route::post('/financeiro/pagar/{conta}/cancelar', [ContaPagarController::class, 'cancelar'])->name('pagar.cancelar');
    Route::get('/financeiro/comissoes', [ComissaoController::class, 'index'])->name('comissoes.index');
    Route::post('/financeiro/comissoes/pagar', [ComissaoController::class, 'pagar'])->name('comissoes.pagar');
    Route::get('/financeiro/resumo', [RelatorioController::class, 'index'])->name('relatorio.index');
    Route::get('/financeiro/dre', [\App\Http\Controllers\DreController::class, 'index'])->name('dre.index');
    Route::get('/financeiro/cronograma', \App\Http\Controllers\CronogramaController::class)->name('cronograma.index');
    Route::get('/financeiro/fluxo', [\App\Http\Controllers\DreController::class, 'fluxo'])->name('fluxo.index');
    Route::get('/relatorios', [\App\Http\Controllers\RelatoriosOficinaController::class, 'index'])->name('relatorios.index');
    Route::get('/relatorios/{tipo}', [\App\Http\Controllers\RelatoriosOficinaController::class, 'show'])->name('relatorios.show');

    // Notas fiscais
    Route::get('/notas', [NotaFiscalController::class, 'index'])->name('notas.index');
    Route::post('/os/{os}/notas/{tipo}', [NotaFiscalController::class, 'emitir'])->whereIn('tipo', ['nfse', 'nfce', 'nfe'])->name('notas.emitir');
    Route::post('/notas/{nota}/atualizar', [NotaFiscalController::class, 'atualizar'])->name('notas.atualizar');
    Route::post('/notas/{nota}/cancelar', [NotaFiscalController::class, 'cancelar'])->name('notas.cancelar');

    // Agenda e lembretes
    Route::get('/agenda', [AgendaController::class, 'index'])->name('agenda.index');
    Route::post('/agenda', [AgendaController::class, 'store'])->name('agenda.store');
    Route::post('/agenda/solicitacoes/{solicitacao}', [AgendaController::class, 'responder'])->name('agenda.solicitacoes.responder');
    Route::post('/agenda/{agendamento}/os', [AgendaController::class, 'abrirOs'])->name('agenda.abrir-os');
    Route::put('/agenda/{agendamento}', [AgendaController::class, 'update'])->name('agenda.update');
    Route::delete('/agenda/{agendamento}', [AgendaController::class, 'destroy'])->name('agenda.destroy');
    Route::get('/lembretes', [LembreteController::class, 'index'])->name('lembretes.index');
    Route::get('/pos-venda', [\App\Http\Controllers\PosVendaController::class, 'index'])->name('pos-venda.index');
    Route::post('/pos-venda/{os}/enviado', [\App\Http\Controllers\PosVendaController::class, 'enviado'])->name('pos-venda.enviado');
    Route::post('/lembretes/{lembrete}/enviar', [LembreteController::class, 'enviar'])->name('lembretes.enviar');
    Route::post('/lembretes/{lembrete}/confirmar-manual', [LembreteController::class, 'confirmarEnvioManual'])->name('lembretes.confirmar-manual');
    Route::post('/lembretes/{lembrete}/descartar', [LembreteController::class, 'descartar'])->name('lembretes.descartar');

    Route::middleware('can:usuarios.gerenciar')->group(function () {
        Route::resource('usuarios', UsuarioController::class)->except(['show', 'destroy']);
    });

    Route::middleware('can:empresa.configurar')->group(function () {
        Route::get('/empresa', [EmpresaController::class, 'edit'])->name('empresa.edit');
        Route::get('/formas-pagamento', [\App\Http\Controllers\FormaPagamentoController::class, 'index'])->name('formas.index');
        Route::post('/formas-pagamento', [\App\Http\Controllers\FormaPagamentoController::class, 'store'])->name('formas.store');
        Route::put('/formas-pagamento/{forma}', [\App\Http\Controllers\FormaPagamentoController::class, 'update'])->name('formas.update');
        Route::put('/empresa', [EmpresaController::class, 'update'])->name('empresa.update');
    });

    Route::get('/conta/seguranca', [\App\Http\Controllers\DoisFatoresController::class, 'seguranca'])->name('seguranca');
    Route::post('/conta/seguranca/ativar', [\App\Http\Controllers\DoisFatoresController::class, 'ativar'])->middleware('throttle:10,1')->name('seguranca.ativar');
    Route::post('/conta/seguranca/desativar', [\App\Http\Controllers\DoisFatoresController::class, 'desativar'])->name('seguranca.desativar');
    Route::get('/conta/senha', [AuthController::class, 'senhaForm'])->name('senha');
    Route::get('/conta/tema', fn () => view('conta.tema'))->name('tema');
    Route::post('/conta/tema', function (\Illuminate\Http\Request $request) {
        $dados = $request->validate(['tema' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Models\User::TEMAS))]]);
        $request->user()->forceFill(['tema' => $dados['tema']])->save();

        return redirect()->route('painel')->with('ok', 'Tema trocado para '.\App\Models\User::TEMAS[$dados['tema']].'.');
    })->name('tema.salvar');
    Route::put('/conta/senha', [AuthController::class, 'senhaSalvar'])->name('senha.salvar');
});
