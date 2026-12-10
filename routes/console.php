<?php

use App\Models\Categoria;
use App\Models\CategoriaServico;
use App\Models\Empresa;
use App\Models\Loja;
use App\Models\User;
use App\Support\Documento;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

/*
 * Cria um cliente novo do sistema (empresa + loja matriz + usuário dono).
 * Uso: php artisan torque:empresa "Autocenter Silva" dono@autocentersilva.com.br --cnpj=11222333000181 --nome="José Silva"
 */
Artisan::command('torque:empresa {nome_fantasia} {email} {--cnpj=} {--nome=Responsável} {--senha=}', function () {
    $email = strtolower($this->argument('email'));
    if (User::where('email', $email)->exists()) {
        $this->error("Já existe usuário com o e-mail {$email}.");

        return 1;
    }
    $cnpj = Documento::normalizar($this->option('cnpj')) ?: null;
    if ($cnpj && ! Documento::cnpjValido($cnpj)) {
        $this->error('CNPJ inválido.');

        return 1;
    }
    $senha = $this->option('senha') ?: Str::password(12, symbols: false);

    DB::transaction(function () use ($cnpj, $email, $senha) {
        $empresa = Empresa::create([
            'nome_fantasia' => $this->argument('nome_fantasia'), 'cnpj' => $cnpj,
            'assinatura_status' => 'ativa',
        ]);
        Categoria::criarPadroes($empresa->id);
        CategoriaServico::criarPadroes($empresa->id);
        Tenant::com($empresa->id, function () use ($empresa, $email, $senha) {
            $loja = Loja::create(['nome' => 'Matriz', 'cnpj' => $empresa->cnpj]);
            User::create([
                'empresa_id' => $empresa->id, 'loja_id' => $loja->id, 'name' => $this->option('nome'),
                'email' => $email, 'perfil' => Perfil::Dono, 'ativo' => true, 'password' => $senha,
            ]);
        });
        $this->info("Empresa criada (id {$empresa->id}).");
    });

    $this->line("Login: {$email}");
    $this->line("Senha: {$senha}");
    $this->comment('Peça para trocar a senha no primeiro acesso (menu Trocar senha).');

    return 0;
})->purpose('Cria uma empresa cliente com o usuário dono');

/*
 * Atualiza notas fiscais que ainda estão processando na prefeitura/SEFAZ.
 */
Artisan::command('torque:notas', function (\App\Services\Fiscal\NotasFiscais $servico) {
    $n = 0;
    foreach (Empresa::where('ativo', true)->pluck('id') as $empresaId) {
        Tenant::com($empresaId, function () use ($servico, &$n) {
            foreach (\App\Models\NotaFiscal::where('status', 'processando')->where('created_at', '>', now()->subDays(3))->get() as $nota) {
                $servico->atualizar($nota);
                $n++;
            }
        });
    }
    $this->info("{$n} nota(s) consultada(s).");
})->purpose('Consulta as notas fiscais em processamento');

/*
 * Envia lembretes de revisão e confirmações de agenda pelo WhatsApp automático (Evolution API).
 * Só age nas empresas com instância configurada.
 */
Artisan::command('torque:lembretes', function (\App\Services\WhatsApp\WhatsApp $whatsapp) {
    $enviados = 0;
    foreach (Empresa::where('ativo', true)->whereNotNull('whatsapp_instancia')->get() as $empresa) {
        if (! $whatsapp->disponivel($empresa)) {
            continue;
        }
        Tenant::com($empresa->id, function () use ($empresa, $whatsapp, &$enviados) {
            $enviados += app(\App\Services\WhatsApp\EnvioLembretes::class)->executar($empresa);
            $amanha = \App\Models\Agendamento::with('cliente')->whereBetween('inicio', [today()->addDay(), today()->addDay()->endOfDay()])
                ->whereIn('status', ['agendado', 'confirmado'])->whereNull('lembrete_enviado_em')->get();
            foreach ($amanha as $a) {
                if ($a->cliente && ! $a->cliente->aceita_whatsapp) {
                    continue; // cliente pediu para não receber
                }
                $txt = 'Olá, '.explode(' ', trim($a->nome))[0].'! Lembrando do seu horário amanhã às '.$a->inicio->format('H:i')
                    .' na '.$empresa->nome_fantasia.' ('.$a->servico.'). Pode confirmar respondendo SIM. Se precisar remarcar, é só responder.';
                if ($whatsapp->enviar($empresa, $a->telefone ?: ($a->cliente?->whatsapp ?: $a->cliente?->telefone), $txt, 'agenda_vespera', $a->id)) {
                    $a->update(['lembrete_enviado_em' => now()]);
                    $enviados++;
                }
            }
            // Cobrança do que ficou a receber (se a oficina ligou)
            $enviados += app(\App\Services\Financeiro\Cobranca::class)->executar($empresa, $whatsapp);
            // Pós-venda: "como ficou o carro?" alguns dias depois da entrega
            $enviados += app(\App\Services\Os\PosVenda::class)->executar($empresa, $whatsapp);
            // Nova tentativa das que falharam nas últimas 24 h (até 3 tentativas)
            $enviados += $whatsapp->reenviarFalhas($empresa);
        });
    }
    $this->info("{$enviados} mensagem(ns) enviada(s).");
})->purpose('Envia lembretes de revisão e de agenda pelo WhatsApp');

/*
 * Backup do banco (MySQL via mysqldump ou cópia do SQLite) em storage/app/backups, guardando os 30 mais recentes.
 */
Artisan::command('torque:backup {--manter=30}', function () {
    $pasta = storage_path('app/backups');
    @mkdir($pasta, 0750, true);
    $nome = $pasta.'/torque-'.now()->format('Y-m-d-His');
    $con = config('database.default');
    $cfg = config("database.connections.{$con}");
    if ($cfg['driver'] === 'sqlite') {
        copy($cfg['database'], $nome.'.sqlite');
        $arquivo = $nome.'.sqlite';
    } else {
        $arquivo = $nome.'.sql.gz';
        $cmd = sprintf('MYSQL_PWD=%s mysqldump --single-transaction --routines --no-tablespaces -h %s -P %s -u %s %s | gzip > %s',
            escapeshellarg((string) $cfg['password']), escapeshellarg((string) $cfg['host']), escapeshellarg((string) $cfg['port']),
            escapeshellarg((string) $cfg['username']), escapeshellarg((string) $cfg['database']), escapeshellarg($arquivo));
        $saida = null;
        $codigo = 0;
        exec($cmd, $saida, $codigo);
        if ($codigo !== 0 || ! filesize($arquivo)) {
            $this->error('Falha no mysqldump. Confira se ele está instalado no servidor.');

            return 1;
        }
    }
    $todos = glob($pasta.'/torque-*');
    rsort($todos);
    foreach (array_slice($todos, (int) $this->option('manter')) as $velho) {
        unlink($velho);
    }
    $this->info('Backup: '.$arquivo.' ('.round(filesize($arquivo) / 1024).' KB)');

    return 0;
})->purpose('Faz backup do banco de dados');

/*
 * Desliga a verificação em duas etapas de um usuário que perdeu o celular e os códigos de recuperação.
 */
Artisan::command('torque:desativar-2-etapas {email}', function () {
    $u = User::where('email', strtolower($this->argument('email')))->first();
    if (! $u) {
        $this->error('Usuário não encontrado.');

        return 1;
    }
    $u->forceFill(['dois_fatores_segredo' => null, 'dois_fatores_ativo_em' => null, 'dois_fatores_recuperacao' => null])->save();
    \Illuminate\Support\Facades\Log::warning('2 etapas desativadas pelo servidor', ['user' => $u->id]);
    $this->info('Verificação em duas etapas desativada. No próximo acesso, ele configura de novo.');

    return 0;
})->purpose('Desativa a verificação em duas etapas de um usuário');

Artisan::command('torque:cnh-expurgar {--empresa= : Processa apenas a empresa informada} {--apply : Executa as exclusões (sem esta opção apenas simula)} {--aplicar-limite-tecnico : Permite usar o limite técnico em empresa sem política definida}', function (\App\Services\Cnh\ExpurgoCnh $expurgo) {
    // F-247-04/TORQUE-CNH-249: o expurgo permanece desligado por padrão. A chave
    // CNH_EXPURGO_ATIVO=true só deve ser ligada depois da política aprovada; sem
    // ela, nem a simulação executa.
    if (! config('cnh.expurgo_ativo', false)) {
        $this->line('Expurgo desativado nesta etapa (CNH_EXPURGO_ATIVO=false): nada foi expurgado.');

        return 0;
    }

    $empresa = $this->option('empresa');
    if ($empresa !== null && (! ctype_digit((string) $empresa) || ! Empresa::whereKey((int) $empresa)->exists())) {
        $this->error("Empresa {$empresa} não encontrada. Nada foi expurgado.");

        return 1;
    }

    $aplicar = (bool) $this->option('apply');
    $resultado = $expurgo->executar(
        $aplicar,
        $empresa === null ? null : (int) $empresa,
        (bool) $this->option('aplicar-limite-tecnico')
    );

    foreach ($resultado['empresas'] as $linha) {
        $rotulo = sprintf('Empresa %d (%s)', $linha['empresa_id'], $linha['nome']);
        if ($linha['motivo'] === 'politica_nao_definida') {
            $this->line("{$rotulo}: política de retenção não definida; nada foi expurgado. Use --aplicar-limite-tecnico para aplicar o limite técnico de {$linha['dias']} dia(s).");

            continue;
        }
        $this->line(sprintf(
            '%s: retenção %d dia(s) [origem: %s]; corte %s; antigos %d (elegíveis %d, preservados %d); recentes %d; removidos %d [%s]',
            $rotulo,
            $linha['dias'],
            $linha['origem'],
            $linha['limite'],
            $linha['antigos'],
            $linha['elegiveis'],
            $linha['preservados'],
            $linha['recentes'],
            $linha['removidos'],
            $linha['situacao']
        ));
    }

    if ($aplicar) {
        $this->info("Expurgo aplicado: {$resultado['removidos']} registro(s) removido(s).");
    } else {
        $this->info("Expurgo em simulação: {$resultado['elegiveis']} registro(s) elegível(is); nada foi excluído. Use --apply para executar.");
    }

    return 0;
})->purpose('Expurga evidências de consulta conforme o prazo de retenção de cada empresa');

/*
 * Autoteste do módulo CNH: ambiente, catálogo, cinco dimensões e adaptadores.
 * Não usa rede real (preventStrayRequests) e não grava no banco.
 */
Artisan::command('torque:cnh-autoteste', function () {
    $falhas = 0;
    $checar = function (bool $ok, string $descricao) use (&$falhas) {
        $this->line(($ok ? 'PASS  ' : 'FAIL  ').$descricao);
        $falhas += $ok ? 0 : 1;
    };

    Http::preventStrayRequests();

    $catalogo = app(\App\Services\Cnh\CatalogoCnh::class);
    $avaliacao = app(\App\Services\Cnh\AvaliacaoCnh::class);
    $senatran = app(\App\Services\Cnh\SenatranProvider::class);
    $ambienteOriginal = config('cnh.ambiente');

    $this->line('Ambiente configurado: '.config('cnh.ambiente'));
    foreach (array_keys(\App\Services\Cnh\CatalogoCnh::FORNECEDORES) as $codigo) {
        $this->line(sprintf('  %-12s %s', $codigo, $catalogo->implementado($codigo) ? 'conector implementado' : 'pendente (sem conector)'));
    }
    $checar($catalogo->implementado('senatran') && $catalogo->implementado('vio_serpro'), 'Catálogo marca senatran e vio_serpro como implementados');
    $checar(! $catalogo->implementado('minha_cnh') && ! $catalogo->implementado('vio_privado'), 'Catálogo não anuncia conector inexistente');

    $completo = ['categoria' => 'B', 'validade' => now()->addYear()->format('Y-m-d'), 'situacao' => 'Ativa', 'impedimentos' => 0];
    $producao = $avaliacao->avaliar('senatran', $completo, ['ambiente' => 'producao', 'autenticidade' => 'oficial', 'categorias_veiculo' => ['B']]);
    $checar($producao['liberacao'] === 'producao' && $producao['autenticidade'] === 'oficial' && $producao['resultado'] === 'conferido', 'SENATRAN em produção com dados completos libera a operação');
    $homolog = $avaliacao->avaliar('senatran', $completo, ['ambiente' => 'homologacao', 'autenticidade' => 'oficial', 'categorias_veiculo' => ['B']]);
    $checar($homolog['liberacao'] === 'homologacao' && $homolog['autenticidade'] === 'oficial_homologacao', 'SENATRAN em homologação não libera a operação');
    $vencida = $avaliacao->avaliar('senatran', ['categoria' => 'B', 'validade' => now()->subDay()->format('Y-m-d'), 'situacao' => 'Ativa', 'impedimentos' => 0], ['ambiente' => 'producao', 'categorias_veiculo' => ['B']]);
    $checar($vencida['resultado'] === 'divergente' && $vencida['liberacao'] === 'nao_liberado', 'Validade vencida gera divergência e bloqueia');
    $categoria = $avaliacao->avaliar('senatran', $completo, ['ambiente' => 'producao', 'categorias_veiculo' => ['C']]);
    $checar($categoria['resultado'] === 'divergente', 'Categoria incompatível gera divergência');
    $impedido = $avaliacao->avaliar('senatran', ['categoria' => 'B', 'validade' => now()->addYear()->format('Y-m-d'), 'situacao' => 'Ativa', 'impedimentos' => 2], ['ambiente' => 'producao']);
    $checar($impedido['resultado'] === 'divergente', 'Impedimentos geram divergência');
    $documental = $avaliacao->avaliar('vio_serpro', ['documento_teste' => 'CNH Digital'], ['ambiente' => 'homologacao']);
    $checar($documental['autenticidade'] === 'documental' && $documental['liberacao'] !== 'producao', 'Leitura documental não é tratada como autenticidade oficial');

    // F-247-01: a oficialidade vem do adaptador, nunca do nome do fornecedor.
    $checar(app(\App\Services\Cnh\SenatranByok::class)->autenticidade() === 'oficial', 'Adaptador SENATRAN declara autenticidade oficial');
    $checar(app(\App\Services\Cnh\VioByok::class)->autenticidade() === 'documental', 'Adaptador Vio declara autenticidade documental');
    $checar($catalogo->fonte('senatran') === 'oficial', 'Catálogo reconhece somente SENATRAN como fonte oficial');
    $checar($catalogo->fonte('minha_cnh') === 'documental' && $catalogo->fonte('vio_privado') === 'documental', 'Fornecedores sem conector nunca são oficiais');
    $minhaCnh = $avaliacao->avaliar('minha_cnh', $completo, ['ambiente' => 'producao', 'autenticidade' => 'oficial', 'categorias_veiculo' => ['B']]);
    $checar($minhaCnh['autenticidade'] !== 'oficial' && $minhaCnh['liberacao'] !== 'producao', 'minha_cnh não consegue declarar autenticidade oficial');
    $vioPrivado = $avaliacao->avaliar('vio_privado', ['documento_teste' => 'CNH Digital'], ['ambiente' => 'producao', 'autenticidade' => 'oficial']);
    $checar($vioPrivado['autenticidade'] === 'documental' && $vioPrivado['liberacao'] !== 'producao', 'vio_privado não consegue declarar autenticidade oficial');
    $vioOficial = $avaliacao->avaliar('vio_serpro', ['documento_teste' => 'CNH Digital'], ['ambiente' => 'producao', 'autenticidade' => 'oficial']);
    $checar($vioOficial['autenticidade'] === 'documental' && $vioOficial['liberacao'] !== 'producao', 'vio_serpro rebaixa declaração oficial para documental');
    $declaracaoInvalida = $avaliacao->avaliar('senatran', $completo, ['ambiente' => 'producao', 'autenticidade' => 'oficial_falso', 'categorias_veiculo' => ['B']]);
    $checar($declaracaoInvalida['autenticidade'] !== 'oficial' && $declaracaoInvalida['liberacao'] !== 'producao', 'Declaração de autenticidade desconhecida é fail-closed');
    $checar(array_keys($producao['dimensoes']) === array_keys(\App\Services\Cnh\AvaliacaoCnh::DIMENSOES), 'Avaliação devolve as cinco dimensões na ordem esperada');

    $urlProducao = trim((string) config('cnh.endpoints.senatran.producao'));
    config(['cnh.ambiente' => 'producao']);
    if ($urlProducao === '') {
        $recusou = null;
        try {
            $senatran->consultar(['certificado' => '/dev/null', 'chave' => '/dev/null', 'cpf_operador' => '52998224725'], '52998224725', '12345678901');
        } catch (\DomainException $erro) {
            $recusou = $erro->getMessage();
        }
        $checar(is_string($recusou) && str_contains($recusou, 'não está configurado'), 'Sem CNH_SENATRAN_URL_PRODUCAO a consulta é recusada antes de qualquer envio');
        $checar(Http::recorded()->count() === 0, 'Nenhuma requisição HTTP foi enviada na recusa por falta de endpoint');
    } else {
        $checar($senatran->endpoint('producao') === rtrim($urlProducao, '/'), 'CNH_SENATRAN_URL_PRODUCAO configurada e resolvida');
    }
    config(['cnh.ambiente' => $ambienteOriginal]);

    $endpoint = '';
    try {
        $endpoint = $senatran->endpoint('homologacao');
        $checar(true, 'Endpoint de homologação da SENATRAN resolvido: '.$endpoint);
    } catch (\DomainException $erro) {
        $checar(false, 'Endpoint de homologação da SENATRAN: '.$erro->getMessage());
    }

    $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = $chave ? openssl_csr_new(['commonName' => 'autoteste.torque.local'], $chave, ['digest_alg' => 'sha256']) : false;
    $cert = $csr ? openssl_csr_sign($csr, null, $chave, 1, ['digest_alg' => 'sha256']) : false;
    $pemCert = '';
    $pemKey = '';
    $gerou = $cert && openssl_x509_export($cert, $pemCert) && openssl_pkey_export($chave, $pemKey);
    $checar((bool) $gerou, 'Certificado e chave de teste gerados em memória');

    if ($gerou && $endpoint !== '') {
        Http::fake([$endpoint.'/v1/condutores/*' => Http::response(['condutores' => [[
            'categoriaAtual' => 'B', 'dataValidadeCnh' => now()->addYear()->format('Y-m-d'),
            'descricaoSituacaoCnh' => 'Ativa', 'quantidadeOcorrenciasImpedimentos' => 0,
        ]]], 200)]);
        try {
            $bruto = app(\App\Services\Cnh\SenatranByok::class)->consultar(
                ['certificado_pem' => $pemCert, 'chave_pem' => $pemKey, 'cpf_operador' => '52998224725'],
                ['cpf' => '52998224725', 'registro' => '12345678901']
            );
            $av = $avaliacao->avaliar('senatran', $bruto, ['ambiente' => $bruto['ambiente'] ?? null, 'categorias_veiculo' => ['B']]);
            $checar($bruto['categoria'] === 'B' && $bruto['ambiente'] === 'homologacao', 'Adaptador SENATRAN interpreta a resposta simulada');
            $checar($av['resultado'] === 'conferido' && $av['liberacao'] === 'homologacao', 'Resposta simulada confere, mas continua sem liberar em homologação');
        } catch (\Throwable $erro) {
            $checar(false, 'Adaptador SENATRAN: '.get_class($erro).' - '.$erro->getMessage());
        }
    }

    $vioBase = '';
    try {
        $vioBase = app(\App\Services\Cnh\VioByok::class)->baseUrl('homologacao');
        $checar(true, 'Endpoint do SERPRO/Vio resolvido: '.$vioBase);
    } catch (\DomainException $erro) {
        $checar(false, 'Endpoint do SERPRO/Vio: '.$erro->getMessage());
    }
    if ($vioBase !== '') {
        Http::fake([
            $vioBase.(string) config('cnh.endpoints.vio.token', '/token') => Http::response(['access_token' => 'token-de-teste'], 200),
            $vioBase.(string) config('cnh.endpoints.vio.decode', '/viodec-trial/v1/decode') => Http::response(['template' => ['name' => 'CNH Digital']], 200),
        ]);
        try {
            $brutoVio = app(\App\Services\Cnh\VioByok::class)->consultar(['consumer_key' => 'chave', 'consumer_secret' => 'segredo'], ['qr' => 'BINARIO-DE-TESTE']);
            $avVio = $avaliacao->avaliar('vio_serpro', $brutoVio, ['ambiente' => $brutoVio['ambiente'] ?? null]);
            $checar($brutoVio['documento_teste'] === 'CNH Digital', 'Adaptador Vio autentica e decodifica com resposta simulada');
            $checar($avVio['autenticidade'] === 'documental' && $avVio['liberacao'] !== 'producao', 'Vio nunca libera operação de produção');
        } catch (\Throwable $erro) {
            $checar(false, 'Adaptador Vio: '.get_class($erro).' - '.$erro->getMessage());
        }
    }

    config(['cnh.ambiente' => $ambienteOriginal]);
    $this->newLine();
    if ($falhas === 0) {
        $this->info('AUTOTESTE CNH: PASS - nenhuma consulta real, nenhuma escrita no banco.');

        return 0;
    }
    $this->error('AUTOTESTE CNH: '.$falhas.' falha(s).');

    return 1;
})->purpose('Autoteste do módulo CNH: ambiente, catálogo, dimensões e adaptadores (sem rede real e sem escrita no banco)');

Schedule::command('torque:cnh-expurgar')->dailyAt('03:25')->withoutOverlapping();
Schedule::command('torque:backup')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('torque:notas')->everyFiveMinutes()->withoutOverlapping();
// Em segundo plano: com a pausa entre mensagens o envio leva minutos e não pode travar as outras tarefas
Schedule::command('torque:lembretes')->dailyAt('09:00')->withoutOverlapping()->runInBackground();

/*
 * Importa a exportação do Oficina Inteligente (veja docs/importacao-oficina-inteligente.md).
 * --simular roda tudo e desfaz no final, só para ver os totais e os relatórios.
 */
Artisan::command('autoconfianca:importar {pasta : pasta com Estoque_Completo, Clientes, Fornecedores, Contas_a_Receber e Contas_a_Pagar (.xlsx)} {--os= : pasta com os OS_com_Itens_*.xlsx} {--simular}', function () {
    $pasta = rtrim($this->argument('pasta'), '/');
    $achar = function (string $dir, string $prefixo): ?string {
        $xlsx = glob("{$dir}/{$prefixo}*.xlsx") ?: [];
        if (! $xlsx && glob("{$dir}/{$prefixo}*.xls")) {
            $this->error("{$prefixo}: o arquivo está em .xls. Converta para .xlsx (veja a documentação) e rode de novo.");
        }

        return $xlsx[0] ?? null;
    };
    $empresa = Empresa::query()->orderBy('id')->first();
    if (! $empresa) {
        $this->error('Crie a empresa antes (php artisan torque:empresa ...).');

        return 1;
    }
    $osArquivos = [];
    if ($dirOs = $this->option('os')) {
        $osArquivos = glob(rtrim($dirOs, '/').'/OS_com_Itens*.xlsx') ?: [];
        if (! $osArquivos) {
            $this->error('Nenhum OS_com_Itens*.xlsx em '.$dirOs.(glob(rtrim($dirOs, '/').'/OS_com_Itens*.xls') ? ' (há arquivos .xls: converta para .xlsx).' : '.'));

            return 1;
        }
    }
    $imp = new \App\Services\Importacao\OficinaInteligente;
    $simular = (bool) $this->option('simular');

    try {
        Tenant::com($empresa->id, function () use ($imp, $achar, $pasta, $osArquivos, $simular) {
            DB::beginTransaction();
            foreach (['produtos' => 'Estoque_Completo', 'clientes' => 'Clientes', 'fornecedores' => 'Fornecedores'] as $metodo => $prefixo) {
                if ($arq = $achar($pasta, $prefixo)) {
                    $this->line("Importando {$metodo}…");
                    $imp->{$metodo}($arq);
                }
            }
            if ($osArquivos) {
                $this->line('Importando OS antigas e veículos ('.count($osArquivos).' arquivos)…');
                $imp->ordensDeServico($osArquivos);
            }
            if ($arq = $achar($pasta, 'Contas_a_Receber')) {
                $this->line('Importando contas a receber…');
                $imp->contasAReceber($arq);
            }
            if ($arq = $achar($pasta, 'Contas_a_Pagar')) {
                $this->line('Importando contas a pagar…');
                $imp->contasAPagar($arq);
            }
            $simular ? DB::rollBack() : DB::commit();
        });
    } catch (\Throwable $e) {
        DB::rollBack();
        $this->error('Nada foi gravado. Erro: '.$e->getMessage());

        return 1;
    }

    $this->newLine();
    $this->info($simular ? 'SIMULAÇÃO: nada foi gravado.' : 'Importação concluída.');
    foreach ($imp->totais as $k => $v) {
        $this->line(str_pad($k, 18).$v);
    }
    $dir = storage_path('app/importacao/'.now()->format('Y-m-d_His'));
    @mkdir($dir, 0750, true);
    $this->newLine();
    $this->line('Relatórios para conferir (em '.$dir.'):');
    foreach ($imp->relatorios as $nome => $linhas) {
        $f = fopen("{$dir}/{$nome}.csv", 'w');
        fwrite($f, "\xEF\xBB\xBF");
        foreach ($linhas as $l) {
            fputcsv($f, $l, ';');
        }
        fclose($f);
        $this->line(str_pad($nome, 28).(count($linhas) - 1).' linha(s)');
    }

    return 0;
})->purpose('Importa produtos, clientes, fornecedores, veículos, OS antigas, contas a receber e contas a pagar do Oficina Inteligente');

/*
 * Atualiza com um backup mais novo do Oficina Inteligente em planilha única (abas Produtos, Clientes,
 * Fornecedores, OS_Itens, Contas_a_Receber, Contas_a_Pagar). Só ACRESCENTA: o que já existe no
 * sistema não é sobrescrito (só campos vazios são preenchidos) e carro com dono continua com ele.
 * Contas que foram pagas/recebidas no antigo depois da importação recebem baixa aqui (sem caixa).
 */
/*
 * Confere a consulta de placa: qual provedor está ativo e quais carros foram cadastrados
 * com dados inventados pelo modo de demonstração (marca/modelo iguais aos da resposta falsa).
 */
Artisan::command('autoconfianca:placas-conferir', function () {
    $provedor = app(\App\Services\Placa\ProvedorPlaca::class)->nome();
    $temChave = filled(config('placa.apiplacas.token')) || filled(config('placa.consultadeplaca.chave'));
    $this->line('Provedor configurado: '.config('placa.provedor').' | chave preenchida: '.($temChave ? 'sim' : 'não').' | em uso: '.$provedor);
    $empresa = Empresa::query()->orderBy('id')->first();
    Tenant::com($empresa->id, function () {
        $demo = \App\Models\PlacaConsulta::where('provedor', 'demonstracao')->where('status', 'encontrado')->get(['placa', 'resposta', 'created_at']);
        $this->line('Consultas feitas no modo demonstração (dados inventados): '.$demo->count());
        $suspeitos = [];
        foreach ($demo as $c) {
            foreach (\App\Models\Veiculo::whereIn('placa', \App\Support\Placa::equivalentes($c->placa))->withCount('ordens')->get() as $v) {
                if (mb_strtolower((string) $v->modelo) === mb_strtolower((string) ($c->resposta['modelo'] ?? '#'))) {
                    $suspeitos[$v->id] = [$v->placaFormatada(), trim($v->marca.' '.$v->modelo.' '.$v->ano_modelo), $v->created_at->format('d/m/Y'), $v->ordens_count];
                }
            }
        }
        if (! $suspeitos) {
            $this->info('Nenhum carro cadastrado com dados da demonstração.');

            return;
        }
        $this->warn(count($suspeitos).' carro(s) com marca/modelo vindos da demonstração (conferir e corrigir no cadastro):');
        $this->table(['Placa', 'Cadastrado como', 'Cadastro', 'OS'], array_values($suspeitos));
    });
})->purpose('Mostra o provedor da consulta de placa e os carros cadastrados com dados de demonstração');

/*
 * Liga a consulta de placa pela API Placas: pede só o token (não aparece na tela),
 * grava no .env, recarrega a configuração e, se quiser, testa uma placa.
 * Rodar com o dono do .env:  sudo -u $(stat -c %U .env) php artisan autoconfianca:placa-configurar
 */
Artisan::command('autoconfianca:placa-configurar {--sem-cache} {--url= : endereço da API, se o painel da API Placas indicar outro}', function () {
    $arquivo = $this->laravel->environmentFilePath();
    if (! is_file($arquivo) || ! is_writable($arquivo)) {
        $this->error('Não consigo gravar em '.$arquivo.'. Rode com o dono do arquivo: sudo -u $(stat -c %U .env) php artisan autoconfianca:placa-configurar');

        return 1;
    }
    $token = trim((string) $this->secret('Cole o token da API Placas (ele não aparece na tela) e aperte Enter'));
    if ($token === '' || preg_match('/\s/', $token)) {
        $this->error('Token vazio ou com espaço. Nada foi alterado.');

        return 1;
    }
    $custoAtual = (int) config('placa.apiplacas.custo_centavos', 0);
    $custo = $this->ask('Quanto custa cada consulta? (ex.: R$ 0,03; Enter mantém '.$custoAtual.' centavo(s))', (string) $custoAtual);
    // Aceita "35", "0,35" ou "R$ 0,35": com vírgula/ponto é valor em reais.
    $custo = trim((string) $custo);
    if (preg_match('/[,.]/', $custo)) {
        $custo = (int) round(((float) str_replace(',', '.', preg_replace('/[^\d,.]/', '', $custo))) * 100);
    } else {
        $custo = ctype_digit(preg_replace('/\D/', '', $custo)) && preg_replace('/\D/', '', $custo) !== '' ? (int) preg_replace('/\D/', '', $custo) : $custoAtual;
    }

    $env = file_get_contents($arquivo);
    copy($arquivo, $arquivo.'.antes-placa-'.date('YmdHis'));
    foreach (['PLACA_PROVEDOR' => 'apiplacas', 'APIPLACAS_TOKEN' => $token, 'APIPLACAS_URL' => $this->option('url') ?: (config('placa.apiplacas.url') ?: 'https://wdapi2.com.br/v3'), 'APIPLACAS_CUSTO_CENTAVOS' => (string) $custo] as $chave => $valor) {
        $linha = $chave.'='.$valor;
        $env = preg_match('/^'.$chave.'=.*$/m', $env)
            ? preg_replace('/^'.$chave.'=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $linha), $env)
            : rtrim($env)."\n".$linha."\n";
    }
    file_put_contents($arquivo, $env);
    $this->line('Token com '.strlen($token).' caracteres, terminando em ...'.substr($token, -4).'. Custo gravado: '.$custo.' centavo(s).');
    $this->info('Token gravado no .env (cópia do .env anterior ao lado, com final .antes-placa-...).');

    if (! $this->option('sem-cache')) {
        $this->call('config:cache');
    }

    $placa = trim((string) $this->ask('Placa de um carro real para testar agora (gasta 1 consulta; Enter para pular)', ''));
    if ($placa !== '') {
        $provedor = new \App\Services\Placa\ApiPlacas($token, $this->option('url') ?: (config('placa.apiplacas.url') ?: 'https://wdapi2.com.br/v3'), $custo);
        try {
            $d = $provedor->consultar(\App\Support\Placa::normalizar($placa));
            $d ? $this->info('Funcionou: '.trim($d->marca.' '.$d->modelo.' '.$d->anoModelo.' '.$d->cor)) : $this->warn('A API respondeu, mas não achou essa placa.');
        } catch (\App\Services\Placa\ConsultaPlacaIndisponivel $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }
    $this->info('Pronto. A recepção já consulta pela API Placas.');
})->purpose('Liga a consulta de placa pela API Placas pedindo só o token');

/*
 * Importa a planilha de estoque da oficina (abas PNEU, FILTROS, ÓLEOS, PEÇAS).
 * Preço e custo da planilha valem; produto já cadastrado só completa campos vazios; quantidade só entra
 * em produto com saldo zero. --ok=1 dá 1 unidade aos itens marcados "ok" (tem, sem contar).
 * Sempre rode antes com --simular.
 */
Artisan::command('autoconfianca:importar-estoque {arquivo} {--ok= : quantidade para itens marcados "ok"} {--simular} {--empresa=}', function () {
    $arquivo = $this->argument('arquivo');
    if (! is_file($arquivo)) {
        $this->error('Arquivo não encontrado: '.$arquivo);

        return 1;
    }
    $empresa = $this->option('empresa') ? \App\Models\Empresa::find($this->option('empresa')) : \App\Models\Empresa::orderBy('id')->first();
    if (! $empresa) {
        $this->error('Oficina não encontrada.');

        return 1;
    }
    $itens = \App\Services\Importacao\PlanilhaEstoque::ler($arquivo);
    $this->info(count($itens).' itens lidos da planilha para '.($empresa->nome_fantasia ?: $empresa->razao_social).'.');
    $ok = $this->option('ok') !== null ? (float) str_replace(',', '.', $this->option('ok')) : null;

    \Illuminate\Support\Facades\DB::beginTransaction();
    try {
        $r = \App\Support\Tenant::com($empresa->id, fn () => \App\Services\Importacao\PlanilhaEstoque::aplicar($itens, $ok, 'Planilha de estoque ('.basename($arquivo).')'));
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\DB::rollBack();
        $this->error('Nada foi gravado: '.$e->getMessage());

        return 1;
    }
    $this->option('simular') ? \Illuminate\Support\Facades\DB::rollBack() : \Illuminate\Support\Facades\DB::commit();

    $porCategoria = collect($r['itens'])->groupBy('categoria')->map(fn ($g, $c) => [$c, $g->where('acao', 'criado')->count(), $g->where('acao', 'atualizado')->count()])->values()->all();
    $this->table(['Categoria', 'Novos', 'Já existiam (preço atualizado)'], $porCategoria);
    $this->line('Produtos novos: '.$r['criados'].' · atualizados: '.$r['atualizados'].' · receberam saldo: '.$r['com_saldo'].' · sem preço de venda na planilha: '.$r['sem_preco']);
    if ($r['saldo_mantido']) {
        $this->warn('Saldo NÃO alterado (o sistema já tinha quantidade):');
        foreach ($r['saldo_mantido'] as $m) {
            $this->line('  - '.$m);
        }
    }
    $this->{$this->option('simular') ? 'warn' : 'info'}($this->option('simular') ? 'SIMULAÇÃO: nada foi gravado. Rode sem --simular para valer.' : 'Pronto. Confira em Estoque > Produtos.');
})->purpose('Importa a planilha de estoque (pneus, filtros, óleos, peças)');

Artisan::command('autoconfianca:importar-fechamento {arquivo} {--ate= : último dia a importar (dd/mm/aaaa)} {--simular} {--empresa=}', function () {
    $arquivo = $this->argument('arquivo');
    if (! is_file($arquivo)) {
        $this->error('Arquivo não encontrado: '.$arquivo);

        return 1;
    }
    $empresa = $this->option('empresa') ? \App\Models\Empresa::find($this->option('empresa')) : \App\Models\Empresa::orderBy('id')->first();
    if (! $empresa) {
        $this->error('Oficina não encontrada.');

        return 1;
    }
    $dias = \App\Services\Importacao\PlanilhaFechamento::ler($arquivo);
    if ($this->option('ate')) {
        try {
            $ate = \Carbon\Carbon::createFromFormat('d/m/Y', $this->option('ate'))->toDateString();
        } catch (\Throwable) {
            $this->error('Data inválida em --ate. Use dd/mm/aaaa.');

            return 1;
        }
        $dias = array_values(array_filter($dias, fn ($d) => $d['data'] <= $ate));
    }
    $reais = fn ($c) => \App\Support\Dinheiro::formatar($c);
    $linhas = [];
    foreach ($dias as $d) {
        if ($d['valores'] === [] && $d['saidas'] === []) {
            continue;
        }
        $soma = array_sum($d['valores']);
        $linhas[] = [\Carbon\Carbon::parse($d['data'])->format('d/m/Y'), $reais($d['valores']['credito'] ?? 0), $reais($d['valores']['dinheiro'] ?? 0), $reais($d['valores']['pix'] ?? 0),
            $reais($soma), $d['total_planilha'] !== null && $d['total_planilha'] !== $soma ? 'planilha diz '.$reais($d['total_planilha']) : 'ok',
            collect($d['saidas'])->map(fn ($s) => $reais($s['valor']).' '.$s['descricao'])->join('; ')];
    }
    $this->info(count($linhas).' dias com valores na planilha de '.($empresa->nome_fantasia ?: $empresa->razao_social).'.');
    $this->table(['Dia', 'Cartão', 'Dinheiro', 'Pix', 'Total', 'Confere', 'Saídas'], $linhas);

    \Illuminate\Support\Facades\DB::beginTransaction();
    try {
        $r = \App\Support\Tenant::com($empresa->id, fn () => \App\Services\Importacao\PlanilhaFechamento::aplicar($dias, 'planilha de fechamento ('.basename($arquivo).')'));
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\DB::rollBack();
        $this->error('Nada foi gravado: '.$e->getMessage());

        return 1;
    }
    $this->option('simular') ? \Illuminate\Support\Facades\DB::rollBack() : \Illuminate\Support\Facades\DB::commit();
    $this->line('Caixas fechados criados: '.count($r['criados']));
    foreach ($r['pulados'] as $p) {
        $this->warn('Pulado '.$p);
    }
    $this->{$this->option('simular') ? 'warn' : 'info'}($this->option('simular') ? 'SIMULAÇÃO: nada foi gravado. Rode sem --simular para valer.' : 'Pronto. Confira em Financeiro > Caixa.');
})->purpose('Importa a planilha de fechamento de caixa feita à mão (um caixa fechado por dia)');

/* Testa a consulta de placa com o provedor configurado (mostra o que veio, sem cadastrar nada). */
Artisan::command('autoconfianca:placa-testar {placa}', function () {
    $placa = \App\Support\Placa::normalizar($this->argument('placa'));
    $provedor = app(\App\Services\Placa\ProvedorPlaca::class);
    $this->line('Provedor em uso: '.$provedor->nome());
    try {
        $d = $provedor->consultar($placa);
    } catch (\App\Services\Placa\ConsultaPlacaIndisponivel $e) {
        $this->error($e->getMessage());

        return 1;
    }
    if (! $d) {
        $this->warn('Placa sem dados no provedor.');

        return 0;
    }
    $this->table(['Campo', 'Valor'], collect($d->toArray())->map(fn ($v, $k) => [$k, is_bool($v) ? ($v ? 'sim' : 'não') : (string) $v])->values()->all());
    $this->line('Esta consulta não foi gravada no sistema (só teste).');
})->purpose('Testa a consulta de placa com o provedor configurado');

Artisan::command('autoconfianca:atualizar {arquivo : planilha .xlsx do backup ou pasta com a exportação (Exportacao*.xls)} {--simular}', function () {
    $arquivo = $this->argument('arquivo');
    if (! is_file($arquivo) && ! is_dir($arquivo)) {
        $this->error("Arquivo não encontrado: {$arquivo}");

        return 1;
    }
    $empresa = Empresa::query()->orderBy('id')->first();
    if (! $empresa) {
        $this->error('Crie a empresa antes (php artisan torque:empresa ...).');

        return 1;
    }
    $imp = new \App\Services\Importacao\OficinaInteligente;
    $imp->preservar = true;
    $simular = (bool) $this->option('simular');
    $antes = Tenant::com($empresa->id, fn () => [
        'clientes' => \App\Models\Cliente::count(), 'produtos' => \App\Models\Produto::count(), 'fornecedores' => \App\Models\Fornecedor::count(),
        'veiculos' => \App\Models\Veiculo::count(), 'os_anteriores' => \App\Models\HistoricoOsAnterior::count(),
        'contas_a_pagar' => \App\Models\ContaPagar::count(), 'contas_a_receber' => \App\Models\ContaReceber::count(),
    ]);
    $depois = [];
    try {
        Tenant::com($empresa->id, function () use ($imp, $arquivo, $simular, &$depois) {
            DB::beginTransaction();
            $this->line('Lendo o backup…');
            is_dir($arquivo) ? $imp->exportacao($arquivo) : $imp->planilhaUnica($arquivo);
            $depois = [
                'clientes' => \App\Models\Cliente::count(), 'produtos' => \App\Models\Produto::count(), 'fornecedores' => \App\Models\Fornecedor::count(),
                'veiculos' => \App\Models\Veiculo::count(), 'os_anteriores' => \App\Models\HistoricoOsAnterior::count(),
                'contas_a_pagar' => \App\Models\ContaPagar::count(), 'contas_a_receber' => \App\Models\ContaReceber::count(),
            ];
            $simular ? DB::rollBack() : DB::commit();
        });
    } catch (\Throwable $e) {
        DB::rollBack();
        $this->error('Nada foi gravado. Erro: '.$e->getMessage());

        return 1;
    }

    $this->newLine();
    $this->info($simular ? 'SIMULAÇÃO: nada foi gravado.' : 'Atualização concluída.');
    $this->line(str_pad('', 18).str_pad('antes', 10).str_pad('depois', 10).'novos');
    foreach ($antes as $k => $v) {
        $this->line(str_pad($k, 18).str_pad((string) $v, 10).str_pad((string) ($depois[$k] ?? $v), 10).'+'.(($depois[$k] ?? $v) - $v));
    }
    foreach ($imp->totais as $k => $v) {
        $this->line(str_pad($k, 18).$v);
    }
    $dir = storage_path('app/importacao/'.now()->format('Y-m-d_His').'-atualizacao');
    @mkdir($dir, 0750, true);
    $this->newLine();
    $this->line('Relatórios para conferir (em '.$dir.'):');
    foreach ($imp->relatorios as $nome => $linhas) {
        $f = fopen("{$dir}/{$nome}.csv", 'w');
        fwrite($f, "\xEF\xBB\xBF");
        foreach ($linhas as $l) {
            fputcsv($f, $l, ';');
        }
        fclose($f);
        $this->line(str_pad($nome, 28).(count($linhas) - 1).' linha(s)');
    }

    return 0;
})->purpose('Atualiza com um backup mais novo do Oficina Inteligente (planilha única), sem sobrescrever o que já existe');

/*
 * Catálogo de serviços de manutenção periódica com prazo (troca de óleo, revisão, filtros...).
 * Só cria o que falta e preenche prazo vazio; não mexe em preço nem em prazo já preenchido.
 */
Artisan::command('autoconfianca:servicos-padrao', function () {
    $empresa = Empresa::query()->orderBy('id')->first();
    if (! $empresa) {
        $this->error('Crie a empresa antes (php artisan torque:empresa ...).');

        return 1;
    }
    $r = Tenant::com($empresa->id, fn () => app(\App\Services\Lembretes\Revisoes::class)->servicosPadrao());
    $this->info(count($r['criados']).' serviço(s) criado(s)'.($r['criados'] ? ': '.implode(', ', $r['criados']) : '').'.');
    if ($r['prazos']) {
        $this->line('Prazo preenchido em: '.implode(', ', $r['prazos']).'.');
    }
    $this->line('Confira preços e prazos em Catálogo de serviços.');

    return 0;
})->purpose('Cadastra os serviços de manutenção periódica com prazo de revisão');

/*
 * Lembretes de revisão a partir das OS antigas do Oficina Inteligente (para o dono atual de cada carro).
 * --simular mostra os totais e gera o relatório sem gravar.
 */
Artisan::command('autoconfianca:lembretes-historico {--simular}', function () {
    $empresa = Empresa::query()->orderBy('id')->first();
    if (! $empresa) {
        $this->error('Crie a empresa antes (php artisan torque:empresa ...).');

        return 1;
    }
    $simular = (bool) $this->option('simular');
    $r = Tenant::com($empresa->id, function () use ($simular) {
        DB::beginTransaction();
        try {
            $r = app(\App\Services\Lembretes\Revisoes::class)->lembretesDoHistorico();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $simular ? DB::rollBack() : DB::commit();

        return $r;
    });
    if ($r['sem_catalogo']) {
        $this->warn('Sem prazo no catálogo (rode autoconfianca:servicos-padrao): '.implode(', ', $r['sem_catalogo']));
    }
    $this->info(($simular ? 'SIMULAÇÃO: nada foi gravado. ' : '').$r['criados'].' lembrete(s) '.($simular ? 'seriam criados' : 'criados').'.');
    foreach ($r['por_servico'] as $nome => $n) {
        $this->line(str_pad($nome, 38).$n);
    }
    $cota = max(1, (int) config('whatsapp.lembretes_atrasados_por_dia', 20));
    $this->newLine();
    $this->line("Atrasados (venceram nos últimos ".\App\Services\WhatsApp\EnvioLembretes::DIAS_ATRASO_MAX." dias): {$r['atrasados']}  → saem {$cota} por dia, uns ".(int) ceil($r['atrasados'] / $cota).' dia(s)');
    $this->line("Vencem nos próximos 30 dias: {$r['proximos_30']}  → saem 7 dias antes de vencer");
    $this->line("Depois: {$r['depois']}");
    $this->line("Ignorados: {$r['ignorados_antigos']} vencidos há mais de ".\App\Services\WhatsApp\EnvioLembretes::DIAS_ATRASO_MAX." dias, {$r['ignorados_dono']} de carros que mudaram de dono ou sem dono no cadastro");
    $dir = storage_path('app/importacao/'.now()->format('Y-m-d_His'));
    @mkdir($dir, 0750, true);
    $f = fopen("{$dir}/lembretes_historico.csv", 'w');
    fwrite($f, "\xEF\xBB\xBF");
    foreach ($r['linhas'] as $l) {
        fputcsv($f, $l, ';');
    }
    fclose($f);
    $this->line('Lista completa: '.$dir.'/lembretes_historico.csv');

    return 0;
})->purpose('Cria lembretes de revisão/troca de óleo a partir das OS antigas do Oficina Inteligente');

/*
 * Confere a cada 10 minutos se o celular da oficina está conectado na Evolution.
 * Desconectado: aparece um aviso no painel. Ao reconectar: reenvia o que falhou nas últimas 24 h.
 * (Com o webhook ligado, a Evolution também avisa na hora pelo evento connection.update.)
 */
Artisan::command('torque:whatsapp-estado', function (\App\Services\WhatsApp\WhatsApp $whatsapp) {
    foreach (Empresa::where('ativo', true)->whereNotNull('whatsapp_instancia')->get() as $empresa) {
        $estado = $whatsapp->estado($empresa);
        if ($estado === null) {
            continue; // Evolution não respondeu: não muda o que se sabia
        }
        Tenant::com($empresa->id, function () use ($empresa, $estado, $whatsapp) {
            $antes = $empresa->whatsapp_estado;
            $empresa->forceFill(['whatsapp_estado' => $estado, 'whatsapp_estado_em' => now()])->save();
            if ($estado === 'open' && $antes && $antes !== 'open') {
                $whatsapp->reenviarFalhas($empresa, 24, 5);
            }
            if ($estado !== 'open' && $antes !== $estado) {
                \Illuminate\Support\Facades\Log::warning('WhatsApp da oficina desconectado', ['empresa' => $empresa->id, 'estado' => $estado]);
            }
        });
        $this->line("{$empresa->nome_fantasia}: {$estado}");
    }
})->purpose('Confere se o WhatsApp da oficina está conectado na Evolution');

Schedule::command('torque:whatsapp-estado')->everyTenMinutes()->withoutOverlapping();

Artisan::command('autoconfianca:separar-aplicacao {arquivo : Estoque_Completo_*.xlsx do Oficina Inteligente} {--simular}', function () {
    // Produtos importados antes tinham a aplicação colada no nome ("PASTILHA - ONIX").
    // Só mexe no produto cujo nome ainda é exatamente "Descrição - Aplicação".
    $empresa = Empresa::query()->orderBy('id')->first();
    $arquivo = $this->argument('arquivo');
    if (! $empresa || ! is_file($arquivo)) {
        $this->error('Empresa ou arquivo não encontrado.');

        return 1;
    }
    $n = Tenant::com($empresa->id, function () use ($arquivo) {
        $n = 0;
        foreach (\App\Support\LeitorXlsx::linhas($arquivo) as $l) {
            $codigo = trim((string) ($l['Codigo'] ?? ''));
            $nome = trim((string) ($l['Descricao'] ?? ''));
            $aplicacao = trim((string) ($l['Aplicacao'] ?? ''));
            if ($codigo === '' || $nome === '' || $aplicacao === '') {
                continue;
            }
            $p = \App\Models\Produto::where('codigo', $codigo)->first();
            if (! $p || $p->nome !== mb_substr("{$nome} - {$aplicacao}", 0, 150)) {
                continue;
            }
            $n++;
            if (! $this->option('simular')) {
                $p->update(['nome' => mb_substr($nome, 0, 150), 'aplicacao' => mb_substr($aplicacao, 0, 255)]);
            }
        }

        return $n;
    });
    $this->info(($this->option('simular') ? 'Seriam ajustados: ' : 'Produtos ajustados: ').$n);

    return 0;
})->purpose('Separa a aplicação do nome nos produtos já importados do Oficina Inteligente');

Artisan::command('autoconfianca:gerar-codigos {--simular}', function () {
    $empresa = Empresa::query()->orderBy('id')->first();
    $n = Tenant::com($empresa->id, function () {
        $sem = \App\Models\Produto::where(fn ($q) => $q->whereNull('codigo')->orWhere('codigo', ''))->orderBy('id')->get();
        if (! $this->option('simular')) {
            foreach ($sem as $p) {
                $p->update(['codigo' => \App\Models\Produto::proximoCodigo()]);
                $this->line($p->codigo.'  '.$p->nome);
            }
        }

        return $sem->count();
    });
    $this->info(($this->option('simular') ? 'Produtos sem código: ' : 'Códigos gerados: ').$n);

    return 0;
})->purpose('Dá o próximo código interno aos produtos que estão sem código');

Artisan::command('autoconfianca:marcas-para-fabricantes {--simular}', function () {
    // Produtos importados guardam a marca só como texto; passa para o cadastro de Fabricantes.
    $empresa = Empresa::query()->orderBy('id')->first();
    $r = Tenant::com($empresa->id, function () {
        $produtos = \App\Models\Produto::withTrashed()->whereNull('fabricante_id')->whereNotNull('marca')->where('marca', '!=', '')->get(['id', 'marca']);
        $marcas = $produtos->pluck('marca')->map(fn ($m) => trim($m))->unique(fn ($m) => mb_strtolower($m));
        if (! $this->option('simular')) {
            $ids = [];
            foreach ($marcas as $m) {
                $ids[mb_strtolower($m)] = \App\Models\Fabricante::whereRaw('LOWER(nome) = ?', [mb_strtolower($m)])->value('id')
                    ?? \App\Models\Fabricante::create(['nome' => mb_substr($m, 0, 80), 'ativo' => true])->id;
            }
            foreach ($produtos->groupBy(fn ($p) => mb_strtolower(trim($p->marca))) as $chave => $grupo) {
                \App\Models\Produto::withTrashed()->whereIn('id', $grupo->pluck('id'))->update(['fabricante_id' => $ids[$chave]]);
            }
        }

        return [$produtos->count(), $marcas->count()];
    });
    $this->info(($this->option('simular') ? 'Seriam ligados: ' : 'Ligados: ')."{$r[0]} produto(s) a {$r[1]} fabricante(s).");

    return 0;
})->purpose('Liga a marca (texto) dos produtos importados ao cadastro de Fabricantes');
