<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAEmpresa;
use App\Support\Dinheiro;
use App\Support\StatusOs;
use App\Support\Tenant;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrdemServico extends Model
{
    /** Garantia padrão da oficina (6 meses). Dá para mudar em cada OS. */
    public const GARANTIA_PADRAO = 180;

    use Auditavel, PertenceAEmpresa, SoftDeletes;

    protected $table = 'ordens_servico';

    protected $fillable = [
        'veiculo_id', 'cliente_id', 'consultor_id', 'mecanico_id', 'km_entrada', 'combustivel',
        'defeito_relatado', 'diagnostico', 'observacoes', 'checklist', 'desconto_centavos',
        'previsao_entrega', 'garantia_dias', 'origem', 'balcao', 'orcamento_situacao', 'rapido', 'placa_avulsa', 'nome_avulso',
    ];

    /** "Pesquisa" do sistema antigo: de onde veio o cliente. */
    public const ORIGENS = ['Já é cliente', 'Indicação', 'Passou em frente', 'Google', 'Instagram', 'Facebook', 'WhatsApp', 'Site', 'Compra coletiva', 'Outros'];

    public function totalPorTipo(string $tipo): int
    {
        return (int) $this->itens->where('situacao', '!=', 'recusado')->where('tipo', $tipo)->sum('total_centavos');
    }

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'status' => StatusOs::class,
            'checklist' => 'array',
            'previsao_entrega' => 'datetime',
            'enviado_em' => 'datetime',
            'aprovado_em' => 'datetime',
            'iniciado_em' => 'datetime',
            'balcao' => 'boolean',
            'rapido' => 'boolean',
            'concluido_em' => 'datetime',
            'entregue_em' => 'datetime',
            'posvenda_enviado_em' => 'datetime',
            'cancelado_em' => 'datetime',
            'recebido_em' => 'datetime',
            'km_entrada' => 'integer',
            'combustivel' => 'integer',
            'desconto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'garantia_dias' => 'integer',
            'versao' => 'integer',
            'token_expira_em' => 'datetime',
        ];
    }

    // ---------- Relações ----------

    public function veiculo(): BelongsTo
    {
        // Venda balcão não tem carro: um veículo "vazio" evita erro nas telas.
        return $this->belongsTo(Veiculo::class)->withTrashed()->withDefault(['placa' => '', 'modelo' => 'Venda balcão']);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    public function consultor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consultor_id');
    }

    public function mecanico(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mecanico_id');
    }

    public function itens(): HasMany
    {
        return $this->hasMany(OrdemServicoItem::class)->orderBy('id');
    }

    public function laudo(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrdemServicoLaudo::class);
    }

    public function comprasPendentes(): HasMany
    {
        return $this->hasMany(OsCompraPendente::class);
    }

    public function terceirizados(): HasMany
    {
        return $this->hasMany(OsTerceirizado::class);
    }

    public function trocaOleo(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OsTrocaOleo::class);
    }

    public function garantias(): HasMany
    {
        return $this->hasMany(OrdemServicoGarantia::class)->latest('id');
    }

    public function inspecoes(): HasMany
    {
        return $this->hasMany(OrdemServicoInspecao::class);
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(OrdemServicoFoto::class)->orderBy('id');
    }

    public function aceites(): HasMany
    {
        return $this->hasMany(OrcamentoAceite::class)->orderByDesc('id');
    }

    public static function validadeDias(): int
    {
        return (int) (Empresa::whereKey(Tenant::id())->value('orcamento_validade_dias') ?: 15);
    }

    /** Link do cliente ainda vale? */
    public function linkValido(): bool
    {
        return $this->status !== StatusOs::Cancelada && (! $this->token_expira_em || $this->token_expira_em->isFuture());
    }

    /** Gera um link novo de forma serializada com a aprovação pública. */
    public function novoLink(): void
    {
        DB::transaction(function () {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->token = Str::random(40);
            $atual->token_expira_em = now()->addDays(static::validadeDias());
            $atual->saveQuietly();
            $atual->registrar('Novo link do orçamento gerado (o anterior foi desativado)');
        }, 3);
        $this->refresh();
    }

    /** Itens ou valores mudaram: aceite anterior não vale para a versão nova. */
    public function alterouOrcamento(): void
    {
        $this->versao = (int) $this->versao + 1;
        if ($this->token_expira_em && $this->token_expira_em->isPast() && $this->status->noPatio()) {
            $this->token_expira_em = now()->addDays(static::validadeDias());
        }
        $this->saveQuietly();
    }

    public function contasReceber(): HasMany
    {
        return $this->hasMany(ContaReceber::class)->orderBy('vencimento');
    }

    /** Cobranças que valem (em aberto ou recebidas): estornadas e canceladas ficam fora. */
    public function cobrancasValendo(): HasMany
    {
        return $this->contasReceber()->whereIn('status', ['aberta', 'recebida']);
    }

    public function notas(): HasMany
    {
        return $this->hasMany(NotaFiscal::class)->orderByDesc('id');
    }

    public function mensagens(): HasMany
    {
        return $this->hasMany(OsMensagem::class);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(OrdemServicoEvento::class)->orderByDesc('id');
    }

    // ---------- Abertura ----------

    /** Abre uma OS com o próximo número da empresa. */
    /** Venda balcão: sem veículo; o cliente é opcional. Chamado dentro da transação de abrir(). */
    private static function abrirBalcao(array $dados): self
    {
        $os = new static(array_intersect_key($dados, array_flip(['cliente_id', 'consultor_id', 'mecanico_id', 'observacoes', 'origem', 'rapido', 'placa_avulsa', 'nome_avulso'])));
        $os->balcao = true;
        $os->numero = ((int) static::withTrashed()->max('numero')) + 1;
        $os->status = StatusOs::EmServico;
        $os->iniciado_em = now();
        $os->garantia_dias = $dados['garantia_dias'] ?? self::GARANTIA_PADRAO;
        $os->token = Str::random(40);
        $os->token_expira_em = now()->addDays(static::validadeDias());
        $os->save();
        $os->registrar($os->rapido ? 'Serviço rápido aberto' : 'Venda balcão aberta');

        return $os;
    }

    /** Placa para mostrar: a do veículo cadastrado ou a escrita no serviço rápido. */
    public function placaMostrar(): ?string
    {
        return $this->veiculo?->placa ?: $this->placa_avulsa;
    }

    /** "Venda balcão", "Serviço rápido" ou null (OS normal). */
    public function tipoBalcao(): ?string
    {
        return $this->balcao ? ($this->rapido ? 'Serviço rápido' : 'Venda balcão') : null;
    }

    public const SITUACOES_ORCAMENTO = ['aguardando' => 'Aguardando cliente', 'enviado' => 'Enviado ao cliente', 'aprovado' => 'Aprovado', 'reprovado' => 'Não aprovado'];

    /** Orçamento separado (modo simples) vira OS: passa a "em aberto" com os mesmos itens. */
    public function gerarOs(): void
    {
        DB::transaction(function () {
            $atual = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $atual->exigir(StatusOs::orcamentos(), 'Este orçamento já virou OS ou foi encerrado.');
            $atual->itens()->where('situacao', 'pendente')->update(['situacao' => 'aprovado']);
            $atual->orcamento_situacao = 'aprovado';
            $atual->iniciado_em ??= now();
            $atual->save();
            $atual->mudar(StatusOs::EmServico, 'Orçamento virou O.S.');
            $this->refresh();
        });
    }

    public static function abrir(array $dados): self
    {
        return DB::transaction(function () use ($dados) {
            // Serializa a numeração inclusive quando a empresa ainda não possui OS.
            // lockForUpdate() sobre MAX(numero) não bloqueia uma linha inexistente.
            $empresaId = Tenant::id();
            if (! $empresaId || ! Empresa::whereKey($empresaId)->lockForUpdate()->exists()) {
                throw new DomainException('Empresa não encontrada para abertura da OS.');
            }
            if (! empty($dados['balcao'])) {
                return static::abrirBalcao($dados);
            }
            // A transferência de propriedade bloqueia a linha do veículo.
            // Usar o mesmo bloqueio impede abrir OS com o antigo proprietário
            // quando a transferência foi confirmada em outra requisição.
            $veiculo = Veiculo::whereKey($dados['veiculo_id'] ?? null)->lockForUpdate()->first();
            if (! $veiculo) {
                throw new DomainException('Veículo não encontrado nesta oficina.');
            }
            if (array_key_exists('cliente_id', $dados)
                && (int) $dados['cliente_id'] !== (int) $veiculo->cliente_id) {
                throw new DomainException('O proprietário do veículo mudou. Atualize a página antes de abrir a OS.');
            }
            $dados['cliente_id'] = $veiculo->cliente_id;
            $ultimo = static::withTrashed()->max('numero');
            $os = new static($dados);
            $os->numero = ((int) $ultimo) + 1;
            // OS simples começa em aberto; "Abrir orçamento" começa como orçamento separado.
            $simples = \App\Support\ModoOs::simples() && empty($dados['orcamento']);
            $os->status = $simples ? StatusOs::EmServico : StatusOs::Orcamento;
            if ($simples) {
                $os->iniciado_em = now();
            } elseif (! empty($dados['orcamento'])) {
                $os->orcamento_situacao = 'aguardando';
            }
            $os->token = Str::random(40);
            $os->token_expira_em = now()->addDays(static::validadeDias());
            $os->save();
            $os->registrar(empty($dados['orcamento']) ? 'OS aberta' : 'Orçamento aberto');

            if ($os->km_entrada && $os->veiculo && $os->km_entrada > (int) $os->veiculo->km_atual) {
                $os->veiculo->update(['km_atual' => $os->km_entrada]);
            }

            return $os;
        });
    }

    /**
     * Encontra a OS pelo link enviado ao cliente (página pública, sem login).
     * Único lugar onde se busca fora da empresa atual: o token é aleatório e único.
     * Define a empresa da OS para o resto da requisição.
     */
    public static function porToken(string $token): ?self
    {
        if (strlen($token) < 32) {
            return null;
        }
        $os = static::withoutGlobalScope('empresa')->where('token', $token)->first();
        if ($os) {
            Tenant::usar($os->empresa_id);
        }

        return $os;
    }

    // ---------- Valores ----------

    public function recalcular(): void
    {
        $soma = (int) $this->itens()->where('situacao', '<>', 'recusado')->sum('total_centavos');
        $this->desconto_centavos = min((int) $this->desconto_centavos, $soma);
        $this->total_centavos = $soma - $this->desconto_centavos;
        $this->saveQuietly();
    }

    public function subtotal(): int
    {
        return (int) $this->itens->where('situacao', '<>', 'recusado')->sum('total_centavos');
    }

    public function totalFormatado(): string
    {
        return Dinheiro::formatar($this->total_centavos);
    }

    public function temPendentes(): bool
    {
        return $this->itens()->where('situacao', 'pendente')->exists();
    }

    // ---------- Andamento ----------

    public function registrar(string $descricao): void
    {
        $this->eventos()->create(['descricao' => $descricao, 'user_id' => auth()->id(), 'created_at' => now()]);
    }

    private function exigir(array $permitidos, string $mensagem): void
    {
        if (! in_array($this->status, $permitidos, true)) {
            throw new DomainException($mensagem);
        }
    }

    private function mudar(StatusOs $novo, string $evento, array $extra = []): void
    {
        foreach ($extra as $k => $v) {
            $this->{$k} = $v;
        }
        $this->status = $novo;
        $this->save();
        $this->registrar($evento);
    }

    /** Orçamento enviado ao cliente (pelo WhatsApp ou link). */
    public function marcarEnviado(): void
    {
        DB::transaction(function () {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir(
                [StatusOs::Orcamento, StatusOs::Aguardando, StatusOs::Aprovada, StatusOs::EmServico],
                'Esta OS não aceita novo envio de orçamento.'
            );
            if (! $atual->itens()->exists()) {
                throw new DomainException('Adicione pelo menos um serviço ou peça antes de enviar o orçamento.');
            }
            $atual->enviado_em = now();
            if ($atual->status === StatusOs::Orcamento) {
                $atual->mudar(StatusOs::Aguardando, 'Orçamento enviado ao cliente');
            } else {
                $atual->save();
                $atual->registrar('Itens adicionais enviados ao cliente');
            }
        }, 3);
        $this->refresh();
    }

    /**
     * Aprova os itens pendentes escolhidos e recusa os demais pendentes.
     *
     * @param  list<int>|null  $aprovados  null = aprovar todos os pendentes
     */
    public function aprovar(?array $aprovados, string $quem, ?string $ip = null, string $canal = 'balcao', ?string $navegador = null, ?int $versaoVista = null, ?string $tokenUsado = null): void
    {
        // É essencial bloquear a OS ANTES de validar versão, token, status e itens.
        // Edição de itens, rotação de link e aprovação usam o mesmo bloqueio.
        DB::transaction(function () use ($aprovados, $quem, $ip, $canal, $navegador, $versaoVista, $tokenUsado) {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($tokenUsado !== null && (! hash_equals((string) $atual->token, $tokenUsado) || ! $atual->linkValido())) {
                throw new DomainException('Este link não está mais válido. Solicite um novo link à oficina.');
            }
            if ($versaoVista !== null && $versaoVista !== (int) $atual->versao) {
                throw new DomainException('O orçamento foi alterado pela oficina depois que você abriu esta página. Atualize a página e confira de novo.');
            }
            $atual->exigir([StatusOs::Orcamento, StatusOs::Aguardando, StatusOs::Aprovada, StatusOs::EmServico], 'Esta OS não está aberta para aprovação.');
            $pendentes = $atual->itens()->where('situacao', 'pendente')->lockForUpdate()->get();
            if ($pendentes->isEmpty()) {
                throw new DomainException('Não há itens esperando aprovação. Atualize a página antes de tentar novamente.');
            }
            // Um ID inexistente/pertencente a outra OS não pode ser interpretado
            // silenciosamente como recusa de todos os itens válidos.
            if ($aprovados !== null && $aprovados !== []) {
                $idsPendentes = $pendentes->pluck('id')->map(fn ($id) => (int) $id)->all();
                if (array_diff(array_unique($aprovados), $idsPendentes) !== []) {
                    throw new DomainException('A seleção contém itens que não estão pendentes neste orçamento. Atualize a página.');
                }
            }
            $sim = $nao = 0;
            $snapshot = [];
            foreach ($pendentes as $item) {
                $ok = $aprovados === null || in_array($item->id, $aprovados, true);
                $item->update(['situacao' => $ok ? 'aprovado' : 'recusado']);
                $ok ? $sim++ : $nao++;
                $snapshot[] = ['id' => $item->id, 'descricao' => $item->descricao, 'tipo' => $item->tipo, 'quantidade' => (string) $item->quantidade, 'valor_unitario_centavos' => $item->valor_unitario_centavos, 'total_centavos' => $item->total_centavos, 'decisao' => $ok ? 'aprovado' : 'recusado'];
            }
            $atual->recalcular();

            $quando = now();
            $nomeLimpo = mb_substr($quem, 0, 120);
            OrcamentoAceite::create([
                'ordem_servico_id' => $atual->id, 'user_id' => auth()->id(), 'versao' => (int) $atual->versao, 'canal' => $canal,
                'nome' => $nomeLimpo, 'ip' => $ip, 'navegador' => $navegador ? mb_substr($navegador, 0, 255) : null,
                'itens' => $snapshot, 'total_centavos' => $atual->total_centavos,
                'hash' => OrcamentoAceite::calcularHash($atual->id, (int) $atual->versao, $nomeLimpo, $snapshot, $atual->total_centavos, $quando->toIso8601String()),
                'created_at' => $quando,
            ]);

            $texto = $sim === 0
                ? "Orçamento recusado por {$quem}"
                : "Aprovado por {$quem}: {$sim} ".($sim === 1 ? 'item' : 'itens').($nao ? ", {$nao} recusado(s)" : '');

            $atual->aprovado_em = now();
            $atual->aprovado_por = mb_substr($quem, 0, 120);
            $atual->aprovado_ip = $ip;

            if (in_array($atual->status, [StatusOs::Orcamento, StatusOs::Aguardando], true)) {
                $atual->mudar($sim ? StatusOs::Aprovada : StatusOs::Orcamento, $texto);
            } else {
                $atual->save();
                $atual->registrar($texto);
            }
        }, 3);
        $this->refresh();
    }

    public function iniciar(): void
    {
        DB::transaction(function () {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir([StatusOs::Aprovada], 'Só dá para começar o serviço depois da aprovação.');
            $atual->mudar(StatusOs::EmServico, 'Serviço iniciado', ['iniciado_em' => now()]);
        }, 3);
        $this->refresh();
    }

    public function concluir(): void
    {
        DB::transaction(function () {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir([StatusOs::EmServico, StatusOs::Aprovada], 'O serviço precisa estar aprovado ou em andamento.');
            if ($atual->temPendentes()) {
                throw new DomainException('Há itens esperando aprovação do cliente. Aprove ou remova antes de concluir.');
            }
            $atual->mudar(StatusOs::Pronta, 'Carro pronto para retirar', ['concluido_em' => now()]);
        }, 3);
        $this->refresh();
    }

    /**
     * Corrige quando o carro entrou e o km daquela visita (vale em qualquer situação, até entregue).
     * Cada OS guarda o seu km; o km do veículo só sobe (nunca volta por causa de uma correção).
     */
    public function corrigirEntrada(\Carbon\CarbonInterface $entrada, ?int $km, ?string $motivo = null): void
    {
        if ($entrada->isFuture()) {
            throw new DomainException('A data de entrada não pode ser no futuro.');
        }
        foreach (['concluido_em' => 'fechada', 'entregue_em' => 'entregue'] as $campo => $nome) {
            if ($this->$campo && $entrada->gt($this->$campo)) {
                throw new DomainException('A entrada não pode ser depois de quando a OS foi '.$nome.' ('.$this->$campo->format('d/m/Y H:i').').');
            }
        }
        DB::transaction(function () use ($entrada, $km, $motivo) {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $mudou = [];
            if (! $atual->created_at->equalTo($entrada)) {
                $mudou[] = 'entrada de '.$atual->created_at->format('d/m/Y H:i').' para '.$entrada->format('d/m/Y H:i');
                $atual->created_at = $entrada;
            }
            if ($km !== null && (int) $atual->km_entrada !== $km) {
                $mudou[] = 'km de '.($atual->km_entrada ? number_format($atual->km_entrada, 0, ',', '.') : '—').' para '.number_format($km, 0, ',', '.');
                $atual->km_entrada = $km;
                if ($atual->veiculo && $km > (int) $atual->veiculo->km_atual) {
                    $atual->veiculo->update(['km_atual' => $km]);
                }
            }
            if ($mudou) {
                $atual->save();
                $atual->registrar('Entrada corrigida: '.implode('; ', $mudou).($motivo ? ' ('.$motivo.')' : '').'.');
            }
        }, 3);
        $this->refresh();
    }

    /**
     * Fechou a OS com algo errado (faltou peça, valor errado): volta para "Em aberto" para mexer nos itens.
     * Se já foi entregue, desfaz a entrega (peças voltam ao estoque). Se já foi recebida, estorna o recebimento
     * (o caixa registra a saída) para receber de novo com o valor certo. Tudo fica no histórico.
     */
    public function voltarParaServico(string $motivo): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 3) {
            throw new DomainException('Diga o que precisa arrumar.');
        }
        DB::transaction(function () use ($motivo) {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir([StatusOs::Pronta, StatusOs::Entregue], 'Esta OS já está aberta.');
            if ($atual->notas()->whereIn('status', ['autorizada', 'processando'])->where('ambiente', 'producao')->exists()) {
                throw new DomainException('Esta OS tem nota fiscal emitida. Cancele a nota antes de reabrir.');
            }
            if ($atual->status === StatusOs::Entregue) {
                if (Comissao::where('ordem_servico_id', $atual->id)->whereNotNull('paga_em')->exists()) {
                    throw new DomainException('A comissão desta OS já foi paga. Não dá para reabrir.');
                }
                $atual->reabrir('para ajuste: '.$motivo);
                $atual->refresh();
            }
            if ($atual->recebido_em !== null || $atual->cobrancasValendo()->exists()) {
                $atual->estornarRecebimentos('Reaberta para ajuste: '.$motivo);
                $atual->recebido_em = null;
            }
            $atual->mudar(StatusOs::EmServico, 'OS reaberta para ajuste: '.mb_substr($motivo, 0, 200), ['concluido_em' => null]);
        }, 3);
        $this->refresh();
    }

    /** Estorna o que foi recebido desta OS (o caixa registra a saída) e cancela as contas em aberto. */
    private function estornarRecebimentos(string $motivo): void
    {
        $fin = app(\App\Services\Financeiro\Financeiro::class);
        foreach ($this->contasReceber()->get() as $conta) {
            $cx = $conta->forma_recebida === 'dinheiro' ? \App\Models\Caixa::whereNull('fechado_em')->latest('id')->first() : null;
            $semCaixa = $conta->forma_recebida === 'dinheiro' && (! $cx || $cx->dinheiroEsperado() < $conta->valor_centavos);
            if ($conta->status === 'recebida' && $conta->forma_recebida !== 'abatimento' && ! $semCaixa) {
                $fin->estornarRecebimento($conta, $motivo);
            } elseif ($semCaixa && $conta->status === 'recebida') {
                // Caixa já fechado: não dá para lançar a saída nele. Fica anotado no histórico da OS.
                $conta->update(['status' => 'estornada']);
                $this->registrar('Recebimento em dinheiro de '.\App\Support\Dinheiro::formatar($conta->valor_centavos).' anulado sem saída no caixa (caixa fechado ou sem esse dinheiro). '.$motivo);
            } elseif (in_array($conta->status, ['aberta', 'recebida'], true)) {
                $conta->update(['status' => 'estornada']);
            }
        }
    }

    public function entregar(): void
    {
        // O estado precisa ser conferido DEPOIS do bloqueio, não na instância
        // carregada pelo route model binding: duas entregas simultâneas não
        // podem gerar duas baixas, comissões ou lembretes.
        DB::transaction(function () {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir([StatusOs::Pronta], 'Marque o carro como pronto antes de entregar.');
            if ($atual->total_centavos > 0 && ! $atual->recebido_em) {
                throw new DomainException('Registre o pagamento antes de entregar (pode ser "a prazo").');
            }
            app(\App\Services\Cnh\VerificationService::class)->concluirRetirada($atual);
            $atual->mudar(StatusOs::Entregue, 'Carro entregue ao cliente', ['entregue_em' => now()]);
            app(\App\Services\Os\AoEntregar::class)->executar($atual);
        });
        $this->refresh();
    }

    /** Valor dos serviços aprovados, já com a parte proporcional do desconto. */
    public function valorServicos(): int
    {
        return $this->valorPorTipo('servico');
    }

    public function valorPecas(): int
    {
        return $this->valorPorTipo('peca');
    }

    private function valorPorTipo(string $tipo): int
    {
        $itens = $this->itens()->where('situacao', 'aprovado')->get();
        $sub = (int) $itens->sum('total_centavos');
        if ($sub === 0) {
            return 0;
        }
        $parte = (int) $itens->where('tipo', $tipo)->sum('total_centavos');

        return (int) round($parte * $this->total_centavos / $sub);
    }

    public function cancelar(string $motivo): void
    {
        DB::transaction(function () use ($motivo) {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir([StatusOs::Orcamento, StatusOs::Aguardando, StatusOs::Aprovada, StatusOs::EmServico, StatusOs::Pronta], 'Esta OS já foi encerrada.');
            if ($atual->recebido_em !== null || $atual->cobrancasValendo()->exists()) {
                throw new DomainException('Esta OS já possui cobrança ou recebimento. Regularize os títulos e estornos antes de cancelar.');
            }
            $atual->mudar(StatusOs::Cancelada, 'OS cancelada: '.$motivo, [
                'cancelado_em' => now(),
                'motivo_cancelamento' => mb_substr($motivo, 0, 255),
                'token' => Str::random(40),
            ]);
        }, 3);
        $this->refresh();
    }

    /**
     * Desfaz a entrega (ex.: cliente voltou com problema antes de sair, entrega registrada por engano).
     * Devolve as peças ao estoque e retira comissões ainda não pagas. O pagamento continua registrado.
     */
    public function reabrir(string $motivo): void
    {
        DB::transaction(function () use ($motivo) {
            // Serializa reabertura com entrega e outras reaberturas.
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $atual->exigir([StatusOs::Entregue], 'Só é possível reabrir uma OS entregue.');
            foreach ($atual->itens()->where('estoque_baixado', true)->with('produto')->get() as $item) {
                if (! $item->produto) {
                    throw new DomainException('Peça vinculada à OS não encontrada para estorno.');
                }
                $item->produto->movimentar((float) $item->quantidade, 'entrada', 'os', $atual->id, $item->produto->custo_centavos, 'Reabertura da OS '.$atual->numeroFormatado());
                $item->update(['estoque_baixado' => false]);
            }
            Comissao::where('ordem_servico_id', $atual->id)->whereNull('paga_em')->delete();
            Lembrete::where('ordem_servico_id', $atual->id)->where('status', 'pendente')->update(['status' => 'descartado']);
            $atual->mudar(StatusOs::Pronta, 'OS reaberta: '.mb_substr($motivo, 0, 200), ['entregue_em' => null]);
        });
        $this->refresh();
    }

    /**
     * Exclui uma OS lançada por engano ou de teste (inclusive venda balcão já entregue):
     * devolve as peças ao estoque, estorna os recebimentos (o caixa registra a saída),
     * cancela as contas em aberto, retira comissões não pagas e tira a OS das listas.
     * O número não é reaproveitado e tudo fica no histórico.
     */
    public function excluir(string $motivo): void
    {
        if (mb_strlen(trim($motivo)) < 5) {
            throw new DomainException('Explique o motivo da exclusão.');
        }
        DB::transaction(function () use ($motivo) {
            $atual = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            // Nota de demonstração ou homologação não tem valor fiscal: não impede.
            if ($atual->notas()->whereIn('status', ['autorizada', 'processando'])->where('ambiente', 'producao')->exists()) {
                throw new DomainException('Esta OS tem nota fiscal emitida. Cancele a nota antes de excluir.');
            }
            if (Comissao::where('ordem_servico_id', $atual->id)->whereNotNull('paga_em')->exists()) {
                throw new DomainException('A comissão desta OS já foi paga. Não dá para excluir.');
            }
            foreach ($atual->itens()->where('estoque_baixado', true)->with('produto')->get() as $item) {
                if ($item->produto) {
                    $item->produto->movimentar((float) $item->quantidade, 'entrada', 'os', $atual->id, $item->produto->custo_centavos, 'Exclusão da OS '.$atual->numeroFormatado());
                }
                $item->update(['estoque_baixado' => false]);
            }
            $atual->estornarRecebimentos('Exclusão da OS: '.$motivo);
            Comissao::where('ordem_servico_id', $atual->id)->whereNull('paga_em')->delete();
            Lembrete::where('ordem_servico_id', $atual->id)->where('status', 'pendente')->update(['status' => 'descartado']);
            $atual->registrar('OS excluída: '.mb_substr($motivo, 0, 200));
            $atual->forceFill(['motivo_cancelamento' => mb_substr('Excluída: '.$motivo, 0, 255), 'token' => Str::random(40)])->save();
            $atual->delete();
        }, 3);
    }

    // ---------- Apoio ----------

    public function numeroFormatado(): string
    {
        return str_pad((string) $this->numero, 5, '0', STR_PAD_LEFT);
    }

    public function linkAprovacao(): string
    {
        return route('orcamento.ver', $this->token);
    }

    public function garantiaAte(): ?\Carbon\CarbonInterface
    {
        return $this->entregue_em && $this->garantia_dias ? $this->entregue_em->copy()->addDays($this->garantia_dias) : null;
    }

    public function scopeBusca(Builder $q, ?string $termo): Builder
    {
        $termo = trim((string) $termo);
        if ($termo === '') {
            return $q;
        }
        $placa = \App\Support\Placa::normalizar($termo);

        return $q->where(function (Builder $w) use ($termo, $placa) {
            if (ctype_digit($termo)) {
                $w->orWhere('numero', (int) $termo);
            }
            $w->orWhereHas('veiculo', fn ($v) => $v->whereIn('placa', \App\Support\Placa::valida($placa) ? \App\Support\Placa::equivalentes($placa) : [$placa])->orWhere('placa', 'like', $placa.'%'))
                ->orWhereHas('cliente', fn ($c) => $c->where('nome', 'like', '%'.$termo.'%'));
        });
    }
}
