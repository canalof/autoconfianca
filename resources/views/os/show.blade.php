@php
    use App\Support\StatusOs;
    use App\Support\Dinheiro;
    use App\Support\Checklist;
    $st = $os->status;
    $etapas = [StatusOs::Orcamento, StatusOs::Aguardando, StatusOs::Aprovada, StatusOs::EmServico, StatusOs::Pronta, StatusOs::Entregue];
    $posicao = array_search($st, $etapas, true);
    $pendentes = $os->itens->where('situacao', 'pendente');
    $podeEditar = auth()->user()->can('os.editar');
    $podeExecutar = auth()->user()->can('os.executar');
    $whats = $os->cliente?->aceita_whatsapp ? $os->cliente->linkWhatsapp() : null;
    $avarias = Checklist::avarias($os->checklist);
    $simples = \App\Support\ModoOs::simples();
    $aberta = in_array($st, StatusOs::emAberto(), true);
    $orcSimples = $simples && in_array($st, StatusOs::orcamentos(), true);
    // Fechar O.S. = concluir + receber (+ entregar) num passo só, como no sistema antigo.
    $podeFechar = $simples && $aberta && $pendentes->isEmpty() && $os->itens->isNotEmpty();
    $mostrarPagamento = ($st === StatusOs::Pronta || ($podeFechar && in_array($st, [StatusOs::Aprovada, StatusOs::EmServico], true)))
        && ! $os->recebido_em && $os->total_centavos > 0 && auth()->user()->can('caixa.operar');
@endphp
<x-app :titulo="'OS '.$os->numeroFormatado()">
    {{-- Cabeçalho --}}
    {{-- Cabeçalho em quadro de campos, como na OS do sistema antigo --}}
    <div id="resumo-os" class="card mb-4 scroll-mt-24 border-t-4 border-t-sinal">
        <div class="flex flex-wrap items-center gap-3 border-b border-linha px-4 py-3">
            <h1 class="text-xl">{{ $os->tipoBalcao() ?? ($orcSimples ? 'Orçamento' : 'Ordem de serviço') }} {{ $os->numeroFormatado() }}</h1>
            @if (($os->rapido || $os->balcao) && ! $os->cliente && ($os->placa_avulsa || $os->nome_avulso))<span class="flex items-center gap-2 text-[15px]">@if ($os->placa_avulsa)<x-placa :placa="$os->placa_avulsa" />@endif {{ $os->nome_avulso }} <span class="text-xs text-suave">sem cadastro</span></span>@endif
            <span class="rotulo {{ $st->cor() }}">{{ $st->rotulo() }}</span>
            <div class="ml-auto flex flex-wrap gap-1.5 [&>*]:btn-sm">
                @if ($os->veiculo->exists)<a href="{{ route('veiculos.show', $os->veiculo) }}" class="btn btn-sm">Histórico placa</a>@endif
                @if ($os->cliente)<a href="{{ route('clientes.show', $os->cliente) }}" class="btn btn-sm">Histórico cliente</a>@endif
                <a href="{{ route('os.imprimir', $os) }}" target="_blank" class="btn btn-sm">Imprimir O.S.</a>
                @if ($whats)<a href="{{ $whats }}" target="_blank" rel="noopener" class="btn btn-sm">WhatsApp</a>@endif
                <details class="relative">
                    <summary class="btn btn-sm cursor-pointer list-none">Mais opções</summary>
                    <div class="absolute right-0 z-20 mt-1 grid min-w-48 rounded-md border border-linha bg-white py-1 text-[15px] shadow-lg [&>a]:px-3 [&>a]:py-2 [&>a:hover]:bg-marca-claro">
                        <a href="#conversa-interna">Conversa interna</a>
                        @can('mobilidade.ver')<a href="{{ route('mobilidade.index', ['os' => $os->id]) }}">Retirada</a>@endcan
                        @can('locacao.ver')<a href="{{ route('locacao.index', ['os' => $os->id]) }}">Carro reserva</a>@endcan
                        @can('clientes.editar')@if ($os->cliente)<a href="{{ route('clientes.show', $os->cliente) }}#portal-cliente">Portal do cliente</a>@endif @endcan
                        @can('auditoria.ver')<a href="{{ route('historico', ['os', $os->id]) }}">Ver alterações</a>@endcan
                        @can('os.cancelar')<a href="#excluir-os" class="text-erro" onclick="document.querySelector('[data-aba-botao=historico]')?.click(); document.getElementById('excluir-os').open = true;">Excluir</a>@endcan
                    </div>
                </details>
                @if ($podeEditar && $st->noPatio())<a href="{{ route('os.edit', $os) }}" class="btn btn-sm">Editar OS</a>@endif
            </div>
        </div>
        @php
            $icOs = [
                'carro' => 'M5 16h14l-1.5-5.5A2 2 0 0 0 15.6 9H8.4a2 2 0 0 0-1.9 1.5zM7 16v2M17 16v2',
                'km' => 'M12 14l4-4M3.3 17a9 9 0 1 1 17.4 0',
                'ano' => 'M7 3v4M17 3v4M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z',
                'cliente' => 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21c0-4 4-6 8-6s8 2 8 6',
                'chave' => 'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
                'origem' => 'M12 2l3 7h7l-5.5 4 2 7L12 16l-6.5 4 2-7L2 9h7z',
                'inicio' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
                'previsao' => 'M20 6L9 17l-5-5',
                'fone' => 'M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z',
            ];
            $campo = fn ($ic) => '<svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$icOs[$ic].'"/></svg>';
            $atrasada = $os->previsao_entrega && $os->previsao_entrega->isPast() && $st->noPatio() && $st !== StatusOs::Pronta;
            $pecasOs = (int) $os->itens->where('tipo', 'peca')->where('situacao', '<>', 'recusado')->sum('total_centavos');
            $servicosOs = (int) $os->itens->where('tipo', 'servico')->where('situacao', '<>', 'recusado')->sum('total_centavos');
        @endphp
        <div class="flex flex-col lg:flex-row">
            <div class="flex min-w-0 items-center gap-4 border-b border-linha px-4 py-3 lg:max-w-[40%] lg:border-b-0 lg:border-r">
                <div class="shrink-0"><x-placa :placa="$os->veiculo->placa" tamanho="md" /></div>
                <div class="min-w-0">
                    <div class="text-lg font-semibold leading-tight">@if ($os->veiculo->exists)<a href="{{ route('veiculos.show', $os->veiculo) }}" class="hover:underline">{{ $os->veiculo->descricao() ?: 'Modelo não informado' }}</a>@else Venda balcão @endif</div>
                    <div class="text-sm text-suave">{{ $os->veiculo->exists ? 'Ano '.($os->veiculo->ano_modelo ?: ($os->veiculo->ano_fabricacao ?: '—')).' · '.($os->km_entrada ? number_format($os->km_entrada, 0, ',', '.').' km' : 'km não informado') : 'Sem carro na oficina' }}</div>
                </div>
            </div>
            <dl class="grid min-w-0 flex-1 grid-cols-2 gap-x-4 gap-y-2 px-4 py-3 text-[15px] sm:grid-cols-3 [&_dt]:flex [&_dt]:items-center [&_dt]:gap-1 [&_dt]:text-xs [&_dt]:text-suave [&_dd]:font-medium">
                <div class="col-span-2 sm:col-span-1"><dt>{!! $campo('cliente') !!} Cliente</dt><dd class="truncate">@if ($os->cliente)<a href="{{ route('clientes.show', $os->cliente) }}" class="hover:underline">{{ $os->cliente->nome }}</a>@elseif ($os->balcao || $os->rapido)
                    @can('os.editar')
                        <form method="post" action="{{ route('os.acao', [$os, 'nome-cliente']) }}" class="flex gap-1">@csrf
                            <input name="nome" value="{{ $os->nome_avulso }}" maxlength="120" placeholder="Nome do cliente" class="input min-w-0 py-1 text-sm" aria-label="Nome do cliente">
                            <button class="btn btn-sm shrink-0">Salvar</button>
                        </form>
                    @else {{ $os->nome_avulso ?: '—' }} @endcan
                @else — @endif</dd></div>
                <div><dt>{!! $campo('fone') !!} Telefone</dt><dd>{{ $os->cliente ? (\App\Support\Telefone::formatar($os->cliente->whatsapp ?: $os->cliente->telefone) ?: '—') : '—' }}</dd></div>
                <div><dt>{!! $campo('chave') !!} Responsável</dt><dd class="truncate">{{ $os->mecanico?->name ?? 'A definir' }}</dd></div>
                <div><dt>{!! $campo('inicio') !!} Início</dt><dd>{{ $os->created_at->format('d/m/Y H:i') }} <span class="text-xs font-normal text-suave">({{ $os->created_at->diffForHumans(null, true) }})</span>@can('os.editar') <a href="#corrigir-entrada" class="text-xs font-normal text-marca underline">corrigir</a>@endcan</dd></div>
                <div><dt>{!! $campo('previsao') !!} Previsão</dt><dd @class(['text-erro' => $atrasada])>{{ $os->previsao_entrega?->format('d/m/Y H:i') ?? 'A definir' }}@if ($atrasada) <span class="rotulo ml-1 border-[#ecc3bf] bg-[#fcecea] text-erro">atrasada</span>@endif</dd></div>
                <div><dt>{!! $campo('origem') !!} Como conheceu</dt><dd>{{ $os->origem ?? '—' }}</dd></div>
                @if ($os->cliente?->documentoFormatado())<div class="col-span-2 sm:col-span-3"><dt>CPF/CNPJ</dt><dd class="font-normal text-suave">{{ $os->cliente->documentoFormatado() }}</dd></div>@endif
            </dl>
            <div class="flex min-w-[220px] flex-col justify-center gap-1 rounded-b-xl bg-gradient-to-br from-marca-2 to-marca px-5 py-4 text-white lg:rounded-r-xl lg:rounded-bl-none">
                <div class="text-xs uppercase tracking-wide text-white/75">Total da OS</div>
                <div class="text-3xl font-bold">{{ $os->totalFormatado() }}</div>
                <div class="text-sm text-white/80">Peças {{ Dinheiro::formatar($pecasOs) }} · Serviços {{ Dinheiro::formatar($servicosOs) }}</div>
                @if ($os->recebido_em)
                    @php $aReceber = (int) $os->contasReceber->where('status', 'aberta')->sum('valor_centavos'); @endphp
                    <span class="mt-1 w-fit rounded-full bg-white/20 px-2 py-0.5 text-xs font-semibold">{{ $aReceber > 0 ? 'A receber '.Dinheiro::formatar($aReceber) : 'Pago em '.$os->recebido_em->format('d/m') }}</span>
                @endif
            </div>
        </div>
    </div>


    {{-- Trilha de etapas --}}
    @if ($st !== StatusOs::Cancelada && $simples)
        @php $passo = $aberta ? 0 : ($st === StatusOs::Pronta ? 1 : 2); @endphp
        <ol class="mb-6 grid grid-cols-3 gap-x-2 text-xs sm:text-sm" aria-label="Situação da OS">
            @foreach (['Em aberto', 'Fechada', 'Finalizada (entregue)'] as $i => $nome)
                <li class="min-w-0" @if($i === $passo) aria-current="step" @endif>
                    <div @class(['h-1.5 rounded-full', 'bg-asfalto' => $i < $passo, 'bg-sinal' => $i === $passo, 'bg-linha' => $i > $passo])></div>
                    <div @class(['mt-1.5', 'font-semibold text-texto' => $i === $passo, 'text-suave' => $i !== $passo])>{{ $nome }}</div>
                </li>
            @endforeach
        </ol>
    @elseif ($st !== StatusOs::Cancelada)
        <ol class="mb-6 grid grid-cols-3 gap-x-2 gap-y-3 text-xs sm:grid-cols-6 sm:text-sm" aria-label="Etapas da OS">
            @foreach ($etapas as $i => $e)
                <li class="min-w-0" @if($i === $posicao) aria-current="step" @endif>
                    <div @class(['h-1.5 rounded-full', 'bg-asfalto' => $i < $posicao, 'bg-sinal' => $i === $posicao, 'bg-linha' => $i > $posicao])></div>
                    <div @class(['mt-1.5', 'font-semibold text-texto' => $i === $posicao, 'text-suave' => $i !== $posicao])>{{ $e === StatusOs::Pronta ? 'Pronta' : $e->rotulo() }}</div>
                </li>
            @endforeach
        </ol>
    @else
        <div class="mb-6 rounded-md border border-[#ecc3bf] bg-[#fcf0ef] px-4 py-3 text-[15px] text-[#8c241d]">
            Cancelada em {{ $os->cancelado_em?->format('d/m/Y H:i') }}. Motivo: {{ $os->motivo_cancelamento }}
        </div>
    @endif

    {{-- Próximo passo --}}
    @if ($st->noPatio())
        <section id="proximo-passo" class="card mb-6 scroll-mt-24 border-l-4 border-l-sinal">
            <div class="flex flex-wrap items-center gap-4 px-5 py-4">
                <div class="min-w-0 flex-1">
                    <div class="text-sm text-suave">Próximo passo</div>
                    <div class="text-lg font-semibold">
                        @if ($orcSimples)
                            {{ $os->itens->isEmpty() ? 'Montar o orçamento' : 'Orçamento: quando o cliente aprovar, clique em Gerar O.S.' }}
                        @elseif ($simples && $aberta)
                            {{ $os->itens->isEmpty() ? 'Lançar as peças e os serviços' : 'OS em aberto: ao terminar, clique em Fechar O.S.' }}
                        @else
                        @switch($st)
                            @case(StatusOs::Orcamento) {{ $os->itens->isEmpty() ? 'Montar o orçamento' : 'Enviar o orçamento para o cliente aprovar' }} @break
                            @case(StatusOs::Aguardando) Esperando o cliente aprovar @break
                            @case(StatusOs::Aprovada) {{ $pendentes->count() ? 'Itens adicionais esperando aprovação' : 'Começar o serviço' }} @break
                            @case(StatusOs::EmServico) {{ $pendentes->count() ? 'Itens adicionais esperando aprovação' : 'Terminar o serviço e marcar como pronto' }} @break
                            @case(StatusOs::Pronta) {{ $os->recebido_em || ! $os->total_centavos ? 'Entregar o carro ao cliente' : 'Receber o pagamento e entregar' }} @break
                        @endswitch
                        @endif
                    </div>
                    @if ($st === StatusOs::Aguardando && $os->enviado_em)
                        <div class="text-sm text-suave">Enviado {{ $os->enviado_em->diffForHumans() }}</div>
                    @endif
                    @if ($pendentes->isNotEmpty() && $os->token_expira_em)
                        <div @class(['text-sm', 'text-erro font-semibold' => ! $os->linkValido(), 'text-suave' => $os->linkValido()])>{{ $os->linkValido() ? 'Link do cliente válido até '.$os->token_expira_em->format('d/m/Y') : 'O link do cliente expirou. Gere um novo.' }}</div>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($orcSimples && $podeEditar)
                        @if ($os->itens->isNotEmpty())
                            <form method="post" action="{{ route('os.acao', [$os, 'gerar-os']) }}" data-confirmar="Transformar este orçamento em O.S.? Os itens continuam iguais.">@csrf<button class="btn-primario">Gerar O.S.</button></form>
                            @if ($whats)
                                <form method="post" action="{{ route('os.acao', [$os, 'enviar']) }}" target="_blank">@csrf <input type="hidden" name="whatsapp" value="1"><button class="btn" data-recarregar>Enviar pelo WhatsApp</button></form>
                            @endif
                        @endif
                        <form method="post" action="{{ route('os.acao', [$os, 'situacao-orcamento']) }}" class="flex items-center gap-1">
                            @csrf
                            <select name="situacao" class="input py-1.5" aria-label="Situação do orçamento" onchange="this.form.submit()">
                                @foreach (\App\Models\OrdemServico::SITUACOES_ORCAMENTO as $v => $r)<option value="{{ $v }}" @selected(($os->orcamento_situacao ?? 'aguardando') === $v)>{{ $r }}</option>@endforeach
                            </select>
                        </form>
                    @endif
                    @if ($mostrarPagamento && $aberta)
                        <a href="#pagamento" class="btn-primario">Fechar O.S.</a>
                    @elseif ($podeFechar && $os->total_centavos === 0 && $podeExecutar)
                        <form method="post" action="{{ route('os.acao', [$os, 'concluir']) }}">@csrf<button class="btn-primario">Fechar O.S.</button></form>
                    @endif
                    @if ($podeEditar && $os->itens->isNotEmpty() && $pendentes->isNotEmpty() && in_array($st, [StatusOs::Orcamento, StatusOs::Aguardando, StatusOs::Aprovada, StatusOs::EmServico], true))
                        @if ($whats)
                            <form method="post" action="{{ route('os.acao', [$os, 'enviar']) }}" target="_blank">
                                @csrf <input type="hidden" name="whatsapp" value="1">
                                <button class="btn-primario" data-recarregar>{{ $os->enviado_em ? 'Reenviar pelo WhatsApp' : 'Enviar pelo WhatsApp' }}</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('os.acao', [$os, 'enviar']) }}">
                                @csrf <button class="btn-primario">Gerar link para o cliente</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('os.acao', [$os, 'aprovar-tudo']) }}" data-confirmar="Registrar que o cliente aprovou todos os itens pendentes (no balcão ou por telefone)?">@csrf<button class="btn">Cliente já aprovou</button></form>
                        @if ($podeExecutar && in_array($st, [StatusOs::Orcamento, StatusOs::Aguardando, StatusOs::Aprovada], true))
                            <form method="post" action="{{ route('os.acao', [$os, 'ja-feito']) }}" data-confirmar="Lançar como serviço já feito? Os itens ficam aprovados e a OS vai direto para Pronta.">@csrf<button class="btn">Serviço já feito</button></form>
                        @endif
                        <button type="button" class="btn" data-copiar="{{ $os->linkAprovacao() }}">Copiar link</button>
                        <form method="post" action="{{ route('os.acao', [$os, 'novo-link']) }}" data-confirmar="Gerar um link novo? O link enviado antes deixa de funcionar.">@csrf<button class="btn btn-sm text-suave" title="Desativa o link anterior">Novo link</button></form>
                    @endif
                    @if ($st === StatusOs::Aprovada && $pendentes->isEmpty() && $podeExecutar && ! $simples)
                        <form method="post" action="{{ route('os.acao', [$os, 'iniciar']) }}">@csrf<button class="btn-primario">Iniciar serviço</button></form>
                    @endif
                    @if (in_array($st, [StatusOs::Aprovada, StatusOs::EmServico], true) && $pendentes->isEmpty() && $podeExecutar && ! ($simples && $os->itens->isEmpty()))
                        <form method="post" action="{{ route('os.acao', [$os, 'concluir']) }}">@csrf<button @class(['btn-primario' => $st === StatusOs::EmServico && ! $mostrarPagamento, 'btn' => $st !== StatusOs::EmServico || $mostrarPagamento])>{{ $simples ? 'Serviço terminado (receber depois)' : 'Marcar como pronto' }}</button></form>
                    @endif
                    @if ($st === StatusOs::Pronta && ! $os->recebido_em && $os->total_centavos > 0 && auth()->user()->can('caixa.operar'))
                        <a href="#pagamento" class="btn-primario">Receber e entregar</a>
                    @endif
                    @if ($st === StatusOs::Pronta && $podeEditar && ($os->recebido_em || $os->total_centavos === 0))
                        <form method="post" action="{{ route('os.acao', [$os, 'entregar']) }}" data-confirmar="Confirmar a entrega do carro? A garantia começa a contar hoje.">@csrf<button class="btn-primario">Entregar carro</button></form>
                    @endif
                    @if ($st === StatusOs::Pronta && $podeEditar)
                        <details class="relative">
                            <summary class="btn cursor-pointer list-none">Reabrir para ajustar</summary>
                            <form method="post" action="{{ route('os.acao', [$os, 'ajustar']) }}" class="absolute right-0 z-20 mt-2 w-72 space-y-2 rounded-lg border border-linha bg-white p-3 shadow-lg">
                                @csrf
                                <label class="campo"><span>O que precisa arrumar?</span><input name="motivo" class="input" required minlength="3" maxlength="200" placeholder="Ex.: faltou lançar uma peça"></label>
                                @if ($os->recebido_em)<p class="text-xs text-suave">O recebimento é estornado (sai do caixa) e você recebe de novo com o valor certo.</p>@endif
                                <button class="btn-primario w-full">Reabrir O.S.</button>
                            </form>
                        </details>
                    @endif
                    @if ($st === StatusOs::Pronta && $podeEditar)
                        @if ($whats)<a href="{{ $os->cliente->linkWhatsapp('Olá, '.explode(' ', $os->cliente->nome)[0].'! Seu '.$os->veiculo->descricao().' ('.$os->veiculo->placaFormatada().') está pronto para retirar. Total: '.$os->totalFormatado().'. '.auth()->user()->empresa->nome_fantasia) }}" target="_blank" rel="noopener" class="btn">Avisar pelo WhatsApp</a>@endif
                    @endif
                </div>
            </div>
        </section>
    @elseif ($st === StatusOs::Entregue)
        <section class="card card-corpo mb-6 text-[15px]">
            Entregue em <strong>{{ $os->entregue_em->format('d/m/Y H:i') }}</strong>.
            @if ($os->garantiaAte()) Garantia de {{ $os->garantia_dias }} dias, até <strong>{{ $os->garantiaAte()->format('d/m/Y') }}</strong>. @endif
            @if ($podeEditar)
                <details class="mt-3">
                    <summary class="btn btn-sm cursor-pointer list-none inline-flex">Reabrir para ajustar</summary>
                    <form method="post" action="{{ route('os.acao', [$os, 'ajustar']) }}" class="mt-2 max-w-md space-y-2" data-confirmar="Reabrir esta OS? As peças voltam ao estoque e o recebimento é estornado (sai do caixa). Depois é só fechar e receber de novo.">
                        @csrf
                        <label class="campo"><span>O que precisa arrumar?</span><input name="motivo" class="input" required minlength="3" maxlength="200" placeholder="Ex.: valor da peça errado"></label>
                        <button class="btn-primario">Reabrir O.S.</button>
                    </form>
                </details>
            @endif
        </section>
    @endif

    <nav aria-label="Abas da ordem de serviço" class="sticky top-14 z-10 mb-4 flex gap-1 overflow-x-auto border-b border-linha bg-fundo pt-1 lg:top-12 [&>*]:shrink-0" data-abas-barra>
        @foreach (['pecas' => $simples ? 'Peças e serviços' : 'Orçamento', 'pagamentos' => 'Pagamentos', 'entrada' => 'Entrada e inspeção', 'fotos' => 'Fotos ('.$os->fotos->count().')', 'compras' => 'Compras e garantias', 'historico' => 'Histórico e mais'] as $aba => $nomeAba)
            <a href="#aba-{{ $aba }}" data-aba-botao="{{ $aba }}" class="-mb-px rounded-t-md border border-transparent px-4 py-2 text-[15px] font-medium text-suave hover:text-texto aria-[current=page]:border-linha aria-[current=page]:border-b-white aria-[current=page]:bg-white aria-[current=page]:text-texto">{{ $nomeAba }}</a>
        @endforeach
    </nav>

    {{-- Abas como no sistema antigo (o JS mostra uma por vez; sem JS aparece tudo). --}}
    <div class="space-y-6" data-abas-os>
        <div class="min-w-0 space-y-6">
            {{-- Itens --}}
            <section class="card scroll-mt-24" id="itens" data-aba="pecas">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-linha px-5 py-4">
                    <h2>Serviços e peças</h2>
                    @if ($pendentes->isNotEmpty() && $podeEditar)
                        <span class="text-sm text-suave">Marque o que o cliente aprovou por telefone ou no balcão</span>
                    @endif
                </div>

                @if ($os->itens->isEmpty())
                    <p class="px-5 py-8 text-center text-suave">Nenhum item ainda. Adicione abaixo os serviços e peças do orçamento.</p>
                @else
                    <form method="post" action="{{ route('os.acao', [$os, 'aprovar']) }}" id="form-aprovar">@csrf</form>
                    <div class="overflow-x-auto">
                        <table class="tabela">
                            <thead><tr>
                                @if ($pendentes->isNotEmpty() && $podeEditar)<th class="w-10"><span class="sr-only">Aprovar</span></th>@endif
                                <th>Descrição</th><th class="text-right">Qtd</th><th class="hidden text-right sm:table-cell">Unitário</th><th class="text-right">Total</th><th class="w-10"><span class="sr-only">Remover</span></th>
                            </tr></thead>
                            <tbody>
                            @foreach ($os->itens as $item)
                                <tr @class(['opacity-55' => $item->situacao === 'recusado'])>
                                    @if ($pendentes->isNotEmpty() && $podeEditar)
                                        <td>@if ($item->situacao === 'pendente')<input type="checkbox" name="itens[]" value="{{ $item->id }}" form="form-aprovar" class="h-5 w-5 accent-asfalto" checked aria-label="Aprovar {{ $item->descricao }}">@endif</td>
                                    @endif
                                    <td @class(['border-l-4', 'border-l-[#e0a100]' => $item->tipo === 'peca', 'border-l-marca' => $item->tipo !== 'peca'])>
                                        <div class="flex items-start gap-2.5">
                                        <span @class(['mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md', 'bg-[#fff3d6] text-[#a35d00]' => $item->tipo === 'peca', 'bg-marca-claro text-marca' => $item->tipo !== 'peca']) title="{{ $item->tipo === 'peca' ? 'Peça' : 'Serviço' }}">
                                            @if ($item->tipo === 'peca')<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/></svg>@else<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/></svg>@endif
                                        </span>
                                        <div class="min-w-0 flex-1">
                                        <div @class(['font-medium', 'line-through' => $item->situacao === 'recusado'])>{{ $item->descricao }}</div>
                                        @if ($podeEditar && $st->aceitaItens() && $item->situacao !== 'recusado')
                                            <details class="mt-1">
                                                <summary class="cursor-pointer text-xs font-semibold text-asfalto-3">Corrigir</summary>
                                                <form method="post" action="{{ route('os.itens.update', [$os, $item]) }}" class="mt-2 grid gap-2 sm:grid-cols-[1fr_70px_110px]">
                                                    @csrf @method('put')
                                                    <input name="descricao" value="{{ $item->descricao }}" class="input py-1.5 text-sm" required maxlength="200" aria-label="Descrição">
                                                    <input name="quantidade" value="{{ $item->quantidadeFormatada() }}" class="input py-1.5 text-right text-sm" inputmode="decimal" required aria-label="Quantidade">
                                                    <input name="valor" value="{{ Dinheiro::campo($item->valor_unitario_centavos) }}" class="input py-1.5 text-right text-sm" data-mascara="dinheiro" inputmode="decimal" required aria-label="Valor unitário">
                                                    @unless ($item->produto_id)<select name="tipo" class="input py-1.5 text-sm" aria-label="Tipo"><option value="servico" @selected($item->tipo === 'servico')>Serviço</option><option value="peca" @selected($item->tipo === 'peca')>Peça</option></select>@endunless
                                                    <select name="mecanico_id" class="input py-1.5 text-sm sm:col-span-2" aria-label="Mecânico do item"><option value="">Mecânico da OS</option>@foreach($mecanicos as $m)<option value="{{ $m->id }}" @selected($item->mecanico_id === $m->id)>{{ $m->name }}</option>@endforeach</select>
                                                    <button class="btn btn-sm">Salvar</button>
                                                    @if ($item->situacao === 'aprovado')<p class="text-xs text-suave sm:col-span-3">Mudar quantidade ou valor de item aprovado manda de novo para aprovação.</p>@endif
                                                </form>
                                            </details>
                                        @endif
                                        <div class="text-xs text-suave">
                                            {{ $item->tipo === 'peca' ? 'Peça' : 'Serviço' }}
                                            · @if($item->situacao === 'aprovado')<span class="text-ok">aprovado</span>@elseif($item->situacao === 'recusado')<span class="text-erro">recusado pelo cliente</span>@else<span class="text-sinal-escuro">aguardando aprovação</span>@endif
                                            @if ($item->mecanico_id && $item->mecanico) · {{ $item->mecanico->name }}@endif
                                        </div>
                                        </div>
                                        </div>
                                    </td>
                                    <td class="text-right">{{ $item->quantidadeFormatada() }}</td>
                                    <td class="hidden whitespace-nowrap text-right sm:table-cell">{{ Dinheiro::formatar($item->valor_unitario_centavos) }}</td>
                                    <td class="whitespace-nowrap text-right font-semibold">{{ Dinheiro::formatar($item->total_centavos) }}</td>
                                    <td class="text-right">
                                        @if ($podeEditar && $st->aceitaItens() && ($item->situacao !== 'aprovado' || auth()->user()->can('os.cancelar')))
                                            <form method="post" action="{{ route('os.itens.destroy', [$os, $item]) }}" data-confirmar="Remover {{ $item->descricao }}?">
                                                @csrf @method('delete')
                                                <button class="rounded p-1 text-suave hover:bg-[#fcf0ef] hover:text-erro" aria-label="Remover {{ $item->descricao }}">
                                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-wrap items-end justify-between gap-4 border-t border-linha px-5 py-4">
                        <div>
                            @if ($pendentes->isNotEmpty() && $podeEditar)
                                <button form="form-aprovar" class="btn btn-sm">Registrar aprovação dos marcados</button>
                                <p class="mt-1 text-xs text-suave">Os não marcados ficam como recusados.</p>
                            @endif
                        </div>
                        <dl class="min-w-[220px] space-y-1 text-[15px]">
                            @php $tPecas = $os->totalPorTipo('peca'); $tServ = $os->totalPorTipo('servico'); $tBase = max(1, $tPecas + $tServ); @endphp
                            <div class="flex justify-between gap-6 text-sm"><dt class="text-suave">Peças</dt><dd>{{ Dinheiro::formatar($tPecas) }} <span class="text-suave">({{ number_format($tPecas / $tBase * 100, 0) }}%)</span></dd></div>
                            <div class="flex justify-between gap-6 text-sm"><dt class="text-suave">Serviços</dt><dd>{{ Dinheiro::formatar($tServ) }} <span class="text-suave">({{ number_format($tServ / $tBase * 100, 0) }}%)</span></dd></div>
                            <div class="flex justify-between gap-6"><dt class="text-suave">Subtotal</dt><dd>{{ Dinheiro::formatar($os->subtotal()) }}</dd></div>
                            @if ($os->desconto_centavos || ($podeEditar && $st->noPatio()))
                                <div class="flex items-center justify-between gap-6">
                                    <dt class="text-suave">Desconto</dt>
                                    <dd>
                                        @if ($podeEditar && $st->noPatio())
                                            <form method="post" action="{{ route('os.desconto', $os) }}" class="flex items-center gap-1">
                                                @csrf @method('put')
                                                <label class="sr-only" for="desconto">Desconto em reais</label>
                                                <input id="desconto" name="desconto" value="{{ Dinheiro::campo($os->desconto_centavos) }}" data-mascara="dinheiro" inputmode="decimal" class="input w-24 px-2 py-1 text-right text-sm">
                                                <button class="btn btn-sm px-2">OK</button>
                                            </form>
                                        @else
                                            − {{ Dinheiro::formatar($os->desconto_centavos) }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                            <div class="flex justify-between gap-6 border-t border-linha pt-1 text-lg font-semibold"><dt>Total</dt><dd>{{ $os->totalFormatado() }}</dd></div>
                        </dl>
                    </div>
                @endif

                @if ($podeEditar && $st->aceitaItens())
                    @if ($modelosOs->isNotEmpty())
                        <details class="border-t border-linha px-5 py-4">
                            <summary class="cursor-pointer font-semibold">Aplicar modelo de OS</summary>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($modelosOs as $modelo)
                                    <form method="post" action="{{ route('os.modelo.aplicar', [$os, $modelo]) }}" data-confirmar="Adicionar os itens do modelo {{ $modelo->nome }} ao orçamento?">
                                        @csrf
                                        <button class="btn btn-sm">{{ $modelo->nome }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </details>
                    @endif
                    <form id="adicionar-item" method="post" action="{{ route('os.itens.store', $os) }}" class="scroll-mt-16 border-t border-linha bg-[#fafbfc] px-5 py-4" data-item-form>
                        @csrf
                        <div class="mb-3 flex flex-wrap items-center gap-3">
                            <span class="text-sm font-semibold">Adicionar</span>
                            <div class="inline-flex overflow-hidden rounded-md border border-[#c9cfd6] text-sm">
                                @foreach (['servico' => 'Serviço', 'peca' => 'Peça'] as $v => $r)
                                    <label class="cursor-pointer border-r border-[#c9cfd6] last:border-r-0">
                                        <input type="radio" name="tipo" value="{{ $v }}" class="peer sr-only" @checked(old('tipo', 'servico') === $v)>
                                        <span class="block bg-white px-3 py-1.5 font-medium peer-checked:bg-asfalto peer-checked:text-white peer-focus-visible:outline-3 peer-focus-visible:outline-sinal">{{ $r }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if (! $simples && $st !== StatusOs::Orcamento && $st !== StatusOs::Aguardando)
                                <span class="text-xs text-suave">Itens novos precisam de aprovação do cliente</span>
                            @endif
                        </div>
                        <label class="campo mb-3 max-w-md" data-so-servico><span>Do catálogo</span>
                            <select name="servico_id" class="input" data-catalogo>
                                <option value="">Escrever à mão</option>
                                @foreach ($servicos->groupBy(fn ($s) => $s->categoria?->nome ?? 'Sem categoria')->sortKeys() as $categoria => $listaServicos)
                                    <optgroup label="{{ $categoria }}">
                                        @foreach ($listaServicos as $s)
                                            <option value="{{ $s->id }}" data-preco="{{ Dinheiro::campo($s->preco_centavos) }}" data-nome="{{ $s->nome }}">{{ $s->nome }} · {{ Dinheiro::formatar($s->preco_centavos) }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </label>
                        <div class="mb-3 max-w-xl" data-so-peca hidden>
                        <label class="campo mb-2"><span>Buscar no estoque</span>
                            <input type="search" class="input" data-estoque-busca placeholder="Nome da peça, carro (ex.: Onix) ou código" autocomplete="off">
                        </label>
                        <label class="campo"><span>Do estoque <small class="text-suave" data-estoque-contagem></small></span>
                            <select name="produto_id" class="input" data-estoque>
                                <option value="">Peça fora do estoque (escrever à mão)</option>
                                @foreach ($produtos as $p)
                                    <option value="{{ $p->id }}" data-preco="{{ Dinheiro::campo($p->preco_centavos) }}" data-nome="{{ $p->nome }}" data-busca="{{ collect([$p->nome, $p->aplicacao, $p->codigo, $p->referencia_fabricante, $p->codigo_barras, $p->grupo_equivalencia, ($codigosFornecedor ?? collect())[$p->id] ?? null])->filter()->join(' ') }}">{{ $p->nome }}{{ $p->aplicacao ? ' ('.\Illuminate\Support\Str::limit($p->aplicacao, 40).')' : '' }} · {{ Dinheiro::formatar($p->preco_centavos) }} · disponível {{ \App\Models\Produto::formatarQtd(round((float) $p->estoque - (float) ($reservados[$p->id] ?? 0), 3)) }} {{ $p->unidade }}</option>
                                @endforeach
                            </select>
                        </label>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-[1fr_80px_130px_160px_auto] sm:items-end">
                            <label class="campo"><span>Descrição</span>
                                <input name="descricao" value="{{ old('descricao') }}" class="input @error('descricao') input-erro @enderror" placeholder="Ex.: Pastilha de freio dianteira" maxlength="200">
                            </label>
                            <label class="campo"><span>Qtd</span>
                                <input name="quantidade" value="{{ old('quantidade', '1') }}" class="input text-right" inputmode="decimal">
                            </label>
                            <label class="campo"><span>Valor unitário</span>
                                <input name="valor" value="{{ old('valor') }}" class="input text-right @error('valor') input-erro @enderror" data-mascara="dinheiro" inputmode="decimal" placeholder="0,00">
                            </label>
                            <label class="campo"><span>Executor</span>
                                <select name="mecanico_id" class="input"><option value="">Responsável da OS</option>@foreach($mecanicos as $m)<option value="{{ $m->id }}" @selected((int) old('mecanico_id') === $m->id)>{{ $m->name }}</option>@endforeach</select>
                            </label>
                            <button class="btn-primario">Adicionar</button>
                        </div>
                        @foreach (['descricao', 'quantidade', 'valor', 'tipo'] as $campo)
                            @error($campo)<p class="erro-msg">{{ $message }}</p>@enderror
                        @endforeach
                        @if ($servicos->isEmpty() && auth()->user()->can('servicos.gerenciar'))
                            <p class="mt-2 text-xs text-suave">Dica: cadastre os serviços mais comuns no <a href="{{ route('servicos.index') }}" class="underline">catálogo</a> para montar orçamentos mais rápido.</p>
                        @endif
                    </form>
                @endif
            </section>

            {{-- Pagamento --}}
            @if ($mostrarPagamento)
                @php
                    $formas = \App\Services\Financeiro\Financeiro::FORMAS;
                    // Formas cadastradas pela oficina (como no sistema antigo); sem cadastro, usa as padrão.
                    $cadastradas = \App\Models\FormaPagamento::ativas();
                    $padraoForma = $cadastradas->firstWhere('tipo', 'pix') ?? $cadastradas->first();
                @endphp
                <section class="card border-2 border-asfalto" id="pagamento" data-aba="pagamentos">
                    <div class="border-b border-linha px-5 py-4">
                        <h2>{{ $simples && $aberta ? 'Fechar O.S. · ' : '' }}Receber {{ $os->totalFormatado() }}</h2>
                        <p class="text-sm text-suave">Pode dividir em até 3 formas (ex.: parte no PIX e o resto em Desconto). Boleto, a prazo e pagamento em aberto viram contas a receber.@unless($caixaAberto) <strong>O caixa está fechado:</strong> dinheiro só depois de abrir.@endunless</p>
                    </div>
                    @php
                        $avisosFechar = array_values(array_filter([
                            $os->veiculo->exists && ! $os->km_entrada ? 'Km do carro não foi informado.' : null,
                            ! $os->mecanico_id && ! $os->balcao ? 'Responsável pelo serviço está "a definir".' : null,
                            ! $os->cliente_id ? 'OS sem cliente cadastrado: pagamento em aberto não terá para quem cobrar.' : null,
                        ]));
                    @endphp
                    <form method="post" action="{{ route('os.receber', $os) }}" class="space-y-3 px-5 py-4" data-pagamento="{{ $os->total_centavos }}" data-conferir data-avisos='@json($avisosFechar)' data-titulo-conferir="{{ $simples && $aberta ? 'Conferir antes de fechar' : 'Conferir o pagamento' }}">
                        @csrf
                        @for ($i = 0; $i < 3; $i++)
                            <div class="grid items-end gap-2 sm:grid-cols-[1.3fr_1fr_90px_1.2fr]" data-linha @if($i > 0 && ! old('pagamentos.'.$i.'.valor')) hidden @endif>
                                <label class="campo"><span>Forma</span>
                                    <select name="pagamentos[{{ $i }}][forma]" class="input" data-forma>
                                        @if ($cadastradas->isNotEmpty())
                                            @foreach ($cadastradas as $fp)<option value="f:{{ $fp->id }}" data-tipo="{{ $fp->tipo }}" @selected(old('pagamentos.'.$i.'.forma', $i === 0 ? 'f:'.$padraoForma->id : '') === 'f:'.$fp->id)>{{ $fp->nome }}</option>@endforeach
                                        @else
                                            @foreach ($formas as $v => $r)@continue($v === 'transferencia')<option value="{{ $v }}" @selected(old('pagamentos.'.$i.'.forma', $i === 0 ? 'pix' : 'dinheiro') === $v)>{{ $r }}</option>@endforeach
                                        @endif
                                    </select>
                                </label>
                                <label class="campo"><span>Valor</span><input name="pagamentos[{{ $i }}][valor]" class="input text-right" data-mascara="dinheiro" inputmode="decimal" value="{{ old('pagamentos.'.$i.'.valor', $i === 0 ? Dinheiro::campo($os->total_centavos) : '') }}" data-valor></label>
                                <label class="campo" data-parcelas><span>Parcelas</span><input name="pagamentos[{{ $i }}][parcelas]" type="number" min="1" max="24" value="{{ old('pagamentos.'.$i.'.parcelas', 1) }}" class="input"></label>
                                <label class="campo" data-vencimento><span>1º vencimento</span><input name="pagamentos[{{ $i }}][vencimento]" type="date" value="{{ old('pagamentos.'.$i.'.vencimento', today()->addDays(30)->toDateString()) }}" class="input"></label>
                            </div>
                        @endfor
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                            <button type="button" class="text-sm font-semibold text-asfalto-3 hover:underline" data-mais-forma>+ dividir em outra forma</button>
                            <span class="text-sm" data-restante></span>
                        </div>
                        <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" name="entregar" value="1" checked class="h-5 w-5 accent-asfalto"> Entregar o carro agora</label>
                        <button class="btn-primario px-6 py-3 text-base">{{ $simples && $aberta ? 'Fechar O.S.' : 'Registrar pagamento' }}</button>
                    </form>
                    <dialog class="m-auto w-[min(30rem,calc(100vw-2rem))] rounded-xl border border-linha p-0 shadow-xl backdrop:bg-black/40" data-conferir-dialogo>
                        <div class="space-y-3 p-5">
                            <h2 data-conferir-titulo>Conferir</h2>
                            <dl class="space-y-1 text-[15px]" data-conferir-linhas></dl>
                            <ul class="space-y-1 rounded-lg bg-[#fffbeb] p-3 text-sm text-[#92400e]" data-conferir-avisos hidden></ul>
                            <div class="flex flex-wrap justify-end gap-2 pt-1">
                                <button type="button" class="btn" data-conferir-voltar>Voltar e corrigir</button>
                                <button type="button" class="btn-primario" data-conferir-ok>Confirmar</button>
                            </div>
                        </div>
                    </dialog>
                </section>
            @endif

            @if ($os->contasReceber->isNotEmpty())
                <section class="card card-corpo" data-aba="pagamentos">
                    <h2 class="mb-3">Pagamento</h2>
                    <ul class="space-y-1 text-[15px]">
                        @foreach ($os->contasReceber->sortBy(fn ($c) => in_array($c->status, ['estornada', 'cancelada'], true)) as $cr)
                            <li @class(['flex flex-wrap justify-between gap-3', 'text-suave line-through' => in_array($cr->status, ['estornada', 'cancelada'], true)])>
                                <span>{{ $cr->nomeForma() }}{{ $cr->parcela ? ' · '.$cr->parcela : '' }}</span>
                                <span>{{ Dinheiro::formatar($cr->valor_centavos) }} · @if(in_array($cr->status, ['estornada', 'cancelada'], true))<span class="no-underline">{{ $cr->status === 'estornada' ? 'estornado' : 'cancelado' }}</span>@elseif($cr->status === 'recebida')<span class="text-ok">recebido</span>@else<span @class(['text-erro' => $cr->vencida(), 'text-sinal-escuro' => ! $cr->vencida()])>vence {{ $cr->vencimento->format('d/m/Y') }}</span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($os->aceites->isNotEmpty())
                <section class="card card-corpo" data-aba="pecas">
                    <h2 class="mb-1">Aprovações registradas</h2>
                    <p class="mb-3 text-sm text-suave">Cópia do que foi aprovado em cada momento, com data, origem e versão do orçamento.</p>
                    <ul class="space-y-3 text-[15px]">
                        @foreach ($os->aceites as $a)
                            <li class="rounded-md border border-linha px-3 py-2">
                                <div class="flex flex-wrap justify-between gap-2">
                                    <span class="font-semibold">{{ $a->nome }}</span>
                                    <span class="text-sm text-suave">{{ $a->created_at->format('d/m/Y H:i') }} · {{ $a->canal === 'link' ? 'pelo link'.($a->ip ? ' · IP '.$a->ip : '') : 'no balcão/telefone' }} · versão {{ $a->versao }}</span>
                                </div>
                                <div class="mt-1 text-sm">
                                    @foreach ($a->itens as $i)
                                        <span @class(['mr-2 inline-block', 'text-ok' => $i['decisao'] === 'aprovado', 'text-suave line-through' => $i['decisao'] !== 'aprovado'])>{{ $i['descricao'] }} ({{ Dinheiro::formatar($i['total_centavos']) }})</span>
                                    @endforeach
                                </div>
                                @unless ($a->integro())<p class="mt-1 text-sm font-semibold text-erro">Atenção: este registro foi alterado fora do sistema.</p>@endunless
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @can('financeiro.ver')
                @php
                    $custoPecas = (int) $os->itens->where('situacao', 'aprovado')->where('tipo', 'peca')->sum(fn ($i) => (int) round((float) $i->quantidade * (int) ($i->produto?->custo_centavos ?? 0)));
                    $semCusto = $os->itens->where('situacao', 'aprovado')->where('tipo', 'peca')->contains(fn ($i) => ! $i->produto || ! $i->produto->custo_centavos);
                @endphp
                @if ($os->itens->where('situacao', 'aprovado')->isNotEmpty())
                    <section class="card card-corpo" data-aba="pecas">
                        <h2 class="mb-2">Margem desta OS</h2>
                        <dl class="grid grid-cols-3 gap-3 text-[15px]">
                            <div><dt class="text-sm text-suave">Total</dt><dd class="font-semibold">{{ $os->totalFormatado() }}</dd></div>
                            <div><dt class="text-sm text-suave">Custo das peças</dt><dd class="font-semibold">{{ Dinheiro::formatar($custoPecas) }}</dd></div>
                            <div><dt class="text-sm text-suave">Margem bruta</dt><dd class="font-semibold">{{ Dinheiro::formatar($os->total_centavos - $custoPecas) }}@if($os->total_centavos) <span class="text-sm font-normal text-suave">({{ number_format(($os->total_centavos - $custoPecas) / $os->total_centavos * 100, 0) }}%)</span>@endif</dd></div>
                        </dl>
                        @if ($semCusto)<p class="mt-2 text-xs text-suave">Há peça sem custo cadastrado; a margem real é menor.</p>@endif
                    </section>
                @endif
            @endcan

            {{-- Notas fiscais --}}
            @if ($os->recebido_em && auth()->user()->can('notas.emitir') && $st !== StatusOs::Cancelada)
                @php $temServ = $os->itens->where('situacao', 'aprovado')->where('tipo', 'servico')->isNotEmpty(); @endphp
                @php $temPeca = $os->itens->where('situacao', 'aprovado')->where('tipo', 'peca')->isNotEmpty(); @endphp
                @php $ativa = fn ($t) => $os->notas->where('tipo', $t)->whereIn('status', ['processando', 'autorizada'])->isNotEmpty(); @endphp
                <section class="card" id="notas" data-aba="pagamentos">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-linha px-5 py-4">
                        <h2>Notas fiscais</h2>
                        <div class="flex flex-wrap gap-2">
                            @if ($temServ && ! $ativa('nfse'))<form method="post" action="{{ route('notas.emitir', [$os, 'nfse']) }}">@csrf<button class="btn btn-sm">Emitir NFS-e (serviços)</button></form>@endif
                            @if ($temPeca && ! $ativa('nfce') && ! $ativa('nfe'))
                                <form method="post" action="{{ route('notas.emitir', [$os, 'nfce']) }}">@csrf<button class="btn btn-sm">Emitir NFC-e (peças)</button></form>
                                <form method="post" action="{{ route('notas.emitir', [$os, 'nfe']) }}">@csrf<button class="btn btn-sm" title="Para empresa que pede NF-e">NF-e (peças, empresa)</button></form>
                            @endif
                        </div>
                    </div>
                    @if ($os->notas->isEmpty())
                        <p class="px-5 py-5 text-sm text-suave">Nenhuma nota emitida.@if(! auth()->user()->empresa->fiscal_token) Sem token da Focus NFe, as notas saem em modo demonstração.@endif</p>
                    @else
                        <ul class="divide-y divide-linha">@include('notas._lista', ['notas' => $os->notas])</ul>
                    @endif
                </section>
            @endif

            {{-- Fotos --}}
            <div data-aba="entrada">@include('os._form-inspecao')</div>
            @if ($consultasCnh->isNotEmpty())
                <section class="card card-corpo" data-aba="entrada">
                    <h2>Consultas de CNH vinculadas à OS</h2>
                    <p class="text-sm text-suave">Evidências de homologação. Consulte os detalhes no cadastro do condutor.</p>
                    @foreach ($consultasCnh as $consulta)
                        <p class="mt-2 text-sm"><a class="underline" href="{{ route('mobilidade.condutor.show', ['condutor' => $consulta->condutor_id, 'os' => $os->id]) }}">{{ $consulta->created_at->format('d/m/Y H:i') }} · {{ \App\Services\Cnh\CatalogoCnh::FORNECEDORES[$consulta->provedor][0] }} · {{ $consulta->status }}</a></p>
                    @endforeach
                </section>
            @endif
            <div data-aba="entrada">@include('os._laudo-form')</div>
            <div data-aba="compras">@include('os._operacao')</div>
            <div data-aba="compras">@include('os._garantias')</div>
            <section class="card scroll-mt-24" id="fotos" data-aba="fotos">
                <div class="flex items-center justify-between border-b border-linha px-5 py-4">
                    <h2>Fotos ({{ $os->fotos->count() }})</h2>
                    <span class="text-sm text-suave">O cliente vê as fotos no link do orçamento</span>
                </div>
                @if ($os->fotos->isNotEmpty())
                    <div class="grid grid-cols-2 gap-3 p-5 sm:grid-cols-3">
                        @foreach ($os->fotos as $f)
                            <figure class="group relative overflow-hidden rounded-md border border-linha">
                                <a href="{{ route('os.fotos.show', [$os, $f]) }}" target="_blank"><img src="{{ route('os.fotos.show', [$os, $f]) }}" alt="{{ $f->legenda ?: 'Foto da OS' }}" loading="lazy" class="aspect-[4/3] w-full object-cover"></a>
                                @if ($f->legenda)<figcaption class="truncate px-2 py-1 text-xs text-suave">{{ $f->legenda }}</figcaption>@endif
                                @if ($podeExecutar && $st->noPatio())
                                    <form method="post" action="{{ route('os.fotos.destroy', [$os, $f]) }}" class="absolute right-1 top-1" data-confirmar="Remover esta foto?">
                                        @csrf @method('delete')
                                        <button class="rounded bg-white/90 p-1 text-erro shadow-sm" aria-label="Remover foto"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
                                    </form>
                                @endif
                            </figure>
                        @endforeach
                    </div>
                @endif
                @if ($podeExecutar && $st->noPatio())
                    <form method="post" action="{{ route('os.fotos.store', $os) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 border-t border-linha px-5 py-4">
                        @csrf
                        <label class="campo min-w-[200px] flex-1"><span>Fotos (pode escolher várias)</span>
                            <input type="file" name="fotos[]" accept="image/*" capture="environment" multiple class="input py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:bg-asfalto file:px-3 file:py-1 file:text-white">
                        </label>
                        <label class="campo min-w-[180px] flex-1"><span>Legenda (opcional)</span>
                            <input name="legenda" class="input" placeholder="Ex.: pastilha gasta" maxlength="160">
                        </label>
                        <button class="btn">Enviar fotos</button>
                        @error('fotos')<p class="erro-msg w-full">{{ $message }}</p>@enderror
                        @error('fotos.*')<p class="erro-msg w-full">{{ $message }}</p>@enderror
                    </form>
                @endif
            </section>
        </div>

        <div class="min-w-0 space-y-6">
            <section class="card card-corpo" data-aba="entrada">
                <h2 class="mb-3">Entrada</h2>
                <dl class="space-y-2 text-[15px]">
                    <div class="flex justify-between gap-4"><dt class="text-suave">Aberta em</dt><dd>{{ $os->created_at->format('d/m/Y H:i') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-suave">Km</dt><dd>{{ $os->km_entrada ? number_format($os->km_entrada, 0, ',', '.') : '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-suave">Combustível</dt><dd>{{ $os->combustivel !== null ? Checklist::COMBUSTIVEL[$os->combustivel] : '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-suave">Previsão</dt><dd>{{ $os->previsao_entrega?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-suave">Atendido por</dt><dd class="truncate">{{ $os->consultor?->name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-suave">Garantia</dt><dd>{{ $os->garantia_dias }} dias</dd></div>
                </dl>
                @can('os.editar')
                    <details class="mt-3 scroll-mt-24" id="corrigir-entrada">
                        <summary class="cursor-pointer text-sm font-medium text-marca">Corrigir data de entrada ou km</summary>
                        <form method="post" action="{{ route('os.acao', [$os, 'corrigir-entrada']) }}" class="mt-2 grid gap-3 sm:grid-cols-2">
                            @csrf
                            <x-campo nome="entrada_em" rotulo="Carro entrou em" tipo="datetime-local" :valor="$os->created_at->format('Y-m-d\TH:i')" />
                            <x-campo nome="km_entrada" rotulo="Km no painel" :valor="$os->km_entrada ? number_format($os->km_entrada, 0, ',', '.') : ''" mascara="km" inputmode="numeric" />
                            <div class="sm:col-span-2"><button class="btn">Salvar correção</button></div>
                        </form>
                    </details>
                @endcan
                @if ($os->defeito_relatado)
                    <h3 class="mt-4 text-sm font-semibold text-suave">Relato do cliente</h3>
                    <p class="mt-1 whitespace-pre-line text-[15px]">{{ $os->defeito_relatado }}</p>
                @endif
                @if ($os->checklist)
                    <h3 class="mt-4 text-sm font-semibold text-suave">Checklist</h3>
                    @if ($avarias)
                        <ul class="mt-1 space-y-1 text-[15px]">
                            @foreach ($avarias as $a)
                                <li><span class="font-medium text-erro">{{ $a['rotulo'] }}</span>{{ $a['obs'] ? ': '.$a['obs'] : '' }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-1 text-[15px]">Sem avarias registradas ({{ count($os->checklist) }} itens conferidos).</p>
                    @endif
                @endif
                @if ($os->observacoes)
                    <h3 class="mt-4 text-sm font-semibold text-suave">Observações internas</h3>
                    <p class="mt-1 whitespace-pre-line text-[15px]">{{ $os->observacoes }}</p>
                @endif
            </section>

            <section class="card card-corpo" data-aba="entrada">
                <h2 class="mb-3">Diagnóstico</h2>
                @if ($podeExecutar && $st->noPatio())
                    <form method="post" action="{{ route('os.diagnostico', $os) }}" class="space-y-3">
                        @csrf @method('put')
                        <label class="campo"><span>Mecânico</span>
                            <select name="mecanico_id" class="input">
                                <option value="">Não definido</option>
                                @foreach ($mecanicos as $m)
                                    <option value="{{ $m->id }}" @selected($os->mecanico_id === $m->id)>{{ $m->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="campo"><span>O que foi encontrado</span>
                            <textarea name="diagnostico" rows="4" class="input" placeholder="Ex.: disco de freio empenado, pastilhas no limite">{{ old('diagnostico', $os->diagnostico) }}</textarea>
                        </label>
                        <button class="btn btn-sm">Salvar diagnóstico</button>
                    </form>
                @else
                    <p class="text-[15px]">Mecânico: {{ $os->mecanico?->name ?? '—' }}</p>
                    <p class="mt-2 whitespace-pre-line text-[15px]">{{ $os->diagnostico ?: 'Sem diagnóstico registrado.' }}</p>
                @endif
            </section>

            <section class="card card-corpo" data-aba="historico">
                <h2 id="historico-os" class="mb-3 scroll-mt-24">Histórico</h2>
                <ol class="space-y-3 text-[15px]">
                    @foreach ($os->eventos as $ev)
                        <li class="relative pl-4 before:absolute before:left-0 before:top-2 before:h-1.5 before:w-1.5 before:rounded-full before:bg-asfalto-3">
                            <div>{{ $ev->descricao }}</div>
                            <div class="text-xs text-suave">{{ $ev->created_at->format('d/m H:i') }}{{ $ev->user ? ' · '.$ev->user->name : '' }}</div>
                        </li>
                    @endforeach
                </ol>
            </section>

            @if ($outras->isNotEmpty())
                <section class="card card-corpo" data-aba="historico">
                    <h2 class="mb-3">Outras OS deste carro</h2>
                    <ul class="space-y-2 text-[15px]">
                        @foreach ($outras as $o)
                            <li class="flex justify-between gap-3">
                                <a href="{{ route('os.show', $o) }}" class="font-medium hover:underline">{{ $o->numeroFormatado() }} · {{ $o->created_at->format('d/m/Y') }}</a>
                                <span class="text-suave">{{ $o->status->rotulo() }}</span>
                            </li>
                            @php $recusados = $o->itens->where('situacao', 'recusado'); @endphp
                            @if ($recusados->isNotEmpty())
                                <li class="-mt-1 text-sm text-suave">Recusado: {{ $recusados->pluck('descricao')->join(', ') }}</li>
                            @endif
                            @foreach ($o->inspecoes as $inspecao)
                                @if ($inspecao->revisar_em || $inspecao->revisar_km || $recusados->contains('id', $inspecao->item_id))
                                    <li class="text-sm text-suave">Revisar {{ $inspecao->componente }}{{ $inspecao->revisar_em ? ' em '.$inspecao->revisar_em->format('d/m/Y') : '' }}{{ $inspecao->revisar_km ? ' aos '.number_format($inspecao->revisar_km, 0, ',', '.').' km' : '' }}</li>
                                @endif
                            @endforeach
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($st === StatusOs::Entregue && auth()->user()->can('os.cancelar'))
                <details class="card card-corpo" data-aba="historico">
                    <summary class="cursor-pointer text-[15px] font-semibold">Reabrir OS</summary>
                    <p class="mt-2 text-sm text-suave">Volta para "Pronta", devolve as peças ao estoque e retira comissões ainda não pagas. O pagamento continua registrado.</p>
                    <form method="post" action="{{ route('os.acao', [$os, 'reabrir']) }}" class="mt-3 space-y-3" data-confirmar="Reabrir esta OS?">
                        @csrf
                        <label class="campo"><span>Motivo</span><input name="motivo" class="input" required maxlength="200"></label>
                        <button class="btn btn-sm">Reabrir OS</button>
                    </form>
                </details>
            @endif

            @if ($st->noPatio() && auth()->user()->can('os.cancelar'))
                <details class="card card-corpo" data-aba="historico">
                    <summary class="cursor-pointer text-[15px] font-semibold text-erro">Cancelar OS</summary>
                    <form method="post" action="{{ route('os.acao', [$os, 'cancelar']) }}" class="mt-3 space-y-3" data-confirmar="Cancelar esta OS?">
                        @csrf
                        <label class="campo"><span>Motivo</span><input name="motivo" class="input" required maxlength="255" placeholder="Ex.: cliente desistiu"></label>
                        <button class="btn-perigo btn-sm">Cancelar OS</button>
                    </form>
                </details>
            @endif
            @can('os.cancelar')
                <details class="card card-corpo" data-aba="historico" id="excluir-os" @if (session('erro_excluir')) open @endif>
                    <summary class="cursor-pointer text-[15px] font-semibold text-erro">Excluir {{ $os->balcao ? 'venda balcão' : 'OS' }} (lançada por engano ou teste)</summary>
                    <form method="post" action="{{ route('os.acao', [$os, 'excluir']) }}" class="mt-3 space-y-3" data-confirmar="Excluir {{ $os->balcao ? 'esta venda balcão' : 'esta OS' }}? As peças voltam ao estoque, os recebimentos são estornados e ela some das listas.">
                        @csrf
                        @if (session('erro_excluir'))<p class="rounded-lg border border-[#ecc3bf] bg-[#fcf0ef] px-3 py-2 text-sm font-semibold text-erro">{{ session('erro') }}</p>@endif
                        <p class="text-sm text-suave">As peças voltam ao estoque, os pagamentos são estornados (dinheiro precisa do caixa aberto) e ela sai das listas e dos relatórios. Fica registrada no histórico.</p>
                        <label class="campo"><span>Motivo</span><input name="motivo" class="input" required minlength="5" maxlength="200" placeholder="Ex.: venda de teste"></label>
                        <button class="btn-perigo btn-sm">Excluir</button>
                    </form>
                </details>
            @endcan
        </div>
    </div>
    <div data-aba="historico" data-aba-grupo>@include('os._conversa')</div>
</x-app>
