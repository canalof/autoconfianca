@php
    use App\Models\ContaReceber;
    use App\Services\Financeiro\Financeiro;
    use App\Support\Dinheiro;
    $aberta = $conta->status === 'aberta';
    $podeEditar = $aberta && auth()->user()->can('financeiro.editar');
    $statusRotulo = ['aberta' => 'Em aberto', 'recebida' => 'Recebida', 'estornada' => 'Estornada', 'cancelada' => 'Cancelada'][$conta->status] ?? $conta->status;
    $rotulosCampo = ['descricao' => 'Descrição', 'valor_centavos' => 'Valor', 'vencimento' => 'Vencimento', 'status' => 'Situação', 'recebido_em' => 'Recebido em', 'forma_recebida' => 'Forma recebida', 'documento' => 'Nº docto', 'tipo_documento' => 'Tipo docto', 'categoria' => 'Plano de contas', 'observacao' => 'Observação', 'codigo_barras' => 'Cód. barra', 'emitido_em' => 'Emissão'];
@endphp
<x-app :titulo="'Conta a receber #'.$conta->id">
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_230px]">
        <div class="space-y-4">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-xl">Conta a receber #{{ $conta->id }}</h1>
                <span @class(['rotulo', 'border-[#b7dcc6] bg-[#e6f4ec] text-ok' => $conta->status === 'recebida', 'border-[#ecc3bf] bg-[#fcecea] text-erro' => $conta->vencida(), 'border-linha text-suave' => ! $conta->vencida() && $conta->status !== 'recebida'])>{{ $conta->vencida() ? 'Vencida' : $statusRotulo }}</span>
                @if ($conta->parcela)<span class="text-suave">Parcela <strong class="text-texto">{{ $conta->parcela }}</strong></span>@endif
            </div>

            <form id="form-conta" method="post" action="{{ route('receber.update', $conta) }}">
                @csrf @method('put')
                <fieldset class="quadro" @disabled(! $podeEditar)>
                    <legend>Dados do documento</legend>
                    <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-12">
                        <div class="campo sm:col-span-2"><span>Código</span><div class="input bg-fundo">{{ $conta->id }}</div></div>
                        <div class="campo sm:col-span-10"><span>Cliente</span><div class="input bg-fundo">@if ($conta->cliente)<a href="{{ route('clientes.show', $conta->cliente) }}" class="hover:underline">{{ $conta->cliente->nome }}</a>@else — sem cliente — @endif</div></div>
                        <label class="campo sm:col-span-12"><span>Descrição</span><textarea name="descricao" rows="2" class="input" maxlength="200" required>{{ old('descricao', $conta->descricao) }}</textarea></label>
                        <label class="campo sm:col-span-4"><span>Tipo docto</span>
                            <select name="tipo_documento" class="input"><option value="">—</option>@foreach (ContaReceber::TIPOS_DOCUMENTO as $v => $r)<option value="{{ $v }}" @selected(old('tipo_documento', $conta->tipo_documento) === $v)>{{ $r }}</option>@endforeach</select>
                        </label>
                        <x-campo nome="documento" rotulo="Nº do docto" :valor="$conta->documento" class="sm:col-span-2" />
                        <x-campo nome="vencimento" rotulo="Vencimento" tipo="date" :valor="$conta->vencimento->toDateString()" required class="sm:col-span-3" />
                        <x-campo nome="valor" rotulo="Valor lançamento" mascara="dinheiro" inputmode="decimal" :valor="Dinheiro::campo($conta->valor_centavos)" required class="sm:col-span-3 [&_input]:text-right" />
                        <x-campo nome="codigo_barras" rotulo="Cód. barra" :valor="$conta->codigo_barras" class="sm:col-span-6" />
                        <x-campo nome="emitido_em" rotulo="Dt. emissão" tipo="date" :valor="$conta->emitido_em?->toDateString()" class="sm:col-span-3" />
                        <div class="campo sm:col-span-3"><span>Lançada em</span><div class="input bg-fundo">{{ $conta->created_at?->format('d/m/Y') }}</div></div>
                    </div>
                </fieldset>

                <fieldset class="quadro mt-4" @disabled(! $podeEditar)>
                    <legend>Classificação</legend>
                    <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-12">
                        <label class="campo sm:col-span-6"><span>Plano de contas</span>
                            <select name="categoria" class="input"><option value="">—</option>@foreach (ContaReceber::CATEGORIAS as $v => $r)<option value="{{ $v }}" @selected(old('categoria', $conta->categoria) === $v)>{{ $r }}</option>@endforeach @if ($conta->categoria && ! isset(ContaReceber::CATEGORIAS[$conta->categoria]))<option value="{{ $conta->categoria }}" selected>{{ $conta->categoria }}</option>@endif</select>
                        </label>
                        <label class="campo sm:col-span-6"><span>Forma prevista</span>
                            <select name="forma_pagamento_id" class="input"><option value="">A combinar</option>@foreach ($formas as $fp)<option value="{{ $fp->id }}" @selected((int) old('forma_pagamento_id', $conta->forma_pagamento_id) === $fp->id)>{{ $fp->nome }}</option>@endforeach</select>
                        </label>
                        <label class="campo sm:col-span-12"><span>Observação</span><textarea name="observacao" rows="2" class="input" maxlength="2000">{{ old('observacao', $conta->observacao) }}</textarea></label>
                    </div>
                </fieldset>
            </form>

            <fieldset class="quadro">
                <legend>Dados do recebimento</legend>
                @if ($conta->status === 'recebida' || $conta->status === 'estornada')
                    <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-12">
                        <div class="campo sm:col-span-4"><span>Forma de recebimento</span><div class="input bg-fundo">{{ Financeiro::FORMAS[$conta->forma_recebida] ?? $conta->forma_recebida ?? '—' }}</div></div>
                        <div class="campo sm:col-span-4"><span>Data de recebimento</span><div class="input bg-fundo">{{ $conta->recebido_em?->format('d/m/Y H:i') ?? '—' }}</div></div>
                        <div class="campo sm:col-span-4"><span>Valor recebido</span><div class="input bg-fundo text-right font-semibold">{{ Dinheiro::formatar($conta->valor_centavos) }}</div></div>
                    </div>
                    @if ($conta->status === 'recebida')
                        @can('financeiro.editar')
                            <form method="post" action="{{ route('receber.estornar', $conta) }}" class="mt-3 flex flex-wrap items-end gap-2" data-confirmar="Estornar o recebimento de {{ Dinheiro::formatar($conta->valor_centavos) }}?">
                                @csrf
                                <label class="campo min-w-60 flex-1"><span>Motivo do estorno</span><input name="motivo" class="input" required minlength="3" maxlength="200"></label>
                                <button class="btn btn-perigo">Estornar recebimento</button>
                            </form>
                        @endcan
                    @endif
                @elseif ($aberta)
                    @can('caixa.operar')
                        <form method="post" action="{{ route('receber.receber', $conta) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            <label class="campo w-56"><span>Forma de recebimento</span>
                                <select name="forma" class="input" required>@foreach (Financeiro::IMEDIATAS as $f)<option value="{{ $f }}" @selected($conta->formaPagamento?->tipo === $f)>{{ Financeiro::FORMAS[$f] }}</option>@endforeach</select>
                            </label>
                            <div class="campo w-40"><span>Valor recebido</span><div class="input bg-fundo text-right font-semibold">{{ Dinheiro::formatar($conta->valor_centavos) }}</div></div>
                            <button class="btn-primario">Receber</button>
                        </form>
                        <p class="mt-2 text-xs text-suave">Entra no caixa de hoje. Recebeu valor diferente? Corrija o "Valor lançamento" acima e salve antes.</p>
                    @else
                        <p class="text-suave">Em aberto. Quem opera o caixa registra o recebimento.</p>
                    @endcan
                    @if (\App\Services\Financeiro\Cobranca::cobravel($conta) && ($linkCobrar = $conta->cliente->linkWhatsapp(\App\Services\Financeiro\Cobranca::texto($conta, auth()->user()->empresa))))
                        <a href="{{ $linkCobrar }}" target="_blank" rel="noopener" class="btn mt-3">Cobrar pelo WhatsApp</a>
                    @endif
                @else
                    <p class="text-suave">Conta cancelada.</p>
                @endif
            </fieldset>

            {{-- Abas de baixo, como no sistema antigo --}}
            <nav class="flex flex-wrap gap-1 border-b border-linha text-sm font-semibold" aria-label="Seções da conta">
                <a href="#aba-parcelas" class="rounded-t-md border border-b-0 border-linha bg-white px-3 py-1.5">Parcelas ({{ $parcelas->count() }})</a>
                <a href="#aba-historico" class="rounded-t-md border border-b-0 border-linha bg-fundo px-3 py-1.5 text-suave hover:text-texto">Histórico</a>
                <a href="#aba-origem" class="rounded-t-md border border-b-0 border-linha bg-fundo px-3 py-1.5 text-suave hover:text-texto">Origem</a>
            </nav>

            <fieldset class="quadro scroll-mt-20" id="aba-parcelas">
                <legend>Parcelas</legend>
                <div class="overflow-x-auto">
                    <table class="tabela">
                        <thead><tr><th>Código</th><th>Parcela</th><th>Vencimento</th><th class="text-right">Valor</th><th>Recebido em</th><th class="text-right">Valor recebido</th><th>Recebida?</th></tr></thead>
                        <tbody>
                        @foreach ($parcelas as $p)
                            <tr @class(['bg-marca-claro/40 font-semibold' => $p->id === $conta->id])>
                                <td><a href="{{ route('receber.show', $p) }}" class="text-marca hover:underline">{{ $p->id }}</a></td>
                                <td>{{ $p->parcela ?? '1/1' }}</td>
                                <td class="whitespace-nowrap">{{ $p->vencimento->format('d/m/Y') }}</td>
                                <td class="whitespace-nowrap text-right">{{ Dinheiro::formatar($p->valor_centavos) }}</td>
                                <td class="whitespace-nowrap">{{ $p->status === 'recebida' ? $p->recebido_em?->format('d/m/Y') : '' }}</td>
                                <td class="whitespace-nowrap text-right">{{ Dinheiro::formatar($p->status === 'recebida' ? $p->valor_centavos : 0) }}</td>
                                <td>{{ ['recebida' => 'Sim', 'aberta' => 'Não', 'cancelada' => 'Cancelada', 'estornada' => 'Estornada'][$p->status] ?? $p->status }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr class="font-semibold"><td colspan="3" class="px-4 py-2.5 text-right">Total:</td><td class="whitespace-nowrap px-4 py-2.5 text-right">{{ Dinheiro::formatar($parcelas->whereNotIn('status', ['cancelada'])->sum('valor_centavos')) }}</td><td></td><td class="whitespace-nowrap px-4 py-2.5 text-right">{{ Dinheiro::formatar($parcelas->where('status', 'recebida')->sum('valor_centavos')) }}</td><td></td></tr></tfoot>
                    </table>
                </div>
            </fieldset>

            <fieldset class="quadro scroll-mt-20" id="aba-historico">
                <legend>Histórico</legend>
                <ul class="space-y-1.5 text-sm">
                    @forelse ($historico as $h)
                        <li><span class="text-suave">{{ $h->created_at->format('d/m/Y H:i') }} · {{ $h->usuario?->name ?? 'Sistema' }}</span> —
                            {{ $h->acao === 'criou' ? 'lançou a conta' : 'alterou '.collect(array_keys($h->depois ?? []))->map(fn ($k) => $rotulosCampo[$k] ?? null)->filter()->unique()->join(', ') }}</li>
                    @empty
                        <li class="text-suave">Sem alterações registradas.</li>
                    @endforelse
                </ul>
            </fieldset>

            <fieldset class="quadro scroll-mt-20" id="aba-origem">
                <legend>Origem</legend>
                <p class="text-[15px]">
                    @if ($conta->ordemServico)
                        <a href="{{ route('os.show', $conta->ordemServico) }}" class="font-semibold text-marca hover:underline">OS {{ $conta->ordemServico->numeroFormatado() }}</a>
                    @elseif (str_contains($conta->descricao, '[OI '))
                        Importada do Oficina Inteligente.
                    @else
                        Lançamento manual.
                    @endif
                </p>
            </fieldset>
        </div>

        <aside class="space-y-4 lg:pt-11">
            <fieldset class="quadro">
                <legend>Relatórios</legend>
                <a href="{{ route('receber.imprimir', $conta) }}" target="_blank" class="btn w-full">Imprimir</a>
            </fieldset>
            <fieldset class="quadro">
                <legend>Opções</legend>
                <div class="grid gap-2">
                    @if ($podeEditar)<button form="form-conta" class="btn-primario w-full">Salvar conta</button>@endif
                    <a href="#aba-parcelas" class="btn w-full">Parcelas</a>
                    @can('financeiro.editar')<a href="{{ route('receber.create') }}" class="btn-sinal w-full">Novo lançamento</a>@endcan
                    @if ($podeEditar)
                        <form method="post" action="{{ route('receber.cancelar', $conta) }}" data-confirmar="Cancelar esta conta de {{ Dinheiro::formatar($conta->valor_centavos) }}? Ela sai das contas em aberto.">@csrf<button class="btn btn-perigo w-full">Excluir (cancelar)</button></form>
                    @endif
                    <a href="{{ route('receber.index') }}" class="btn w-full">Voltar à lista</a>
                </div>
            </fieldset>
            <fieldset class="quadro">
                <legend>Conta recebida?</legend>
                <p class="text-[15px] font-semibold">{{ $conta->status === 'recebida' ? 'Sim' : 'Não' }}</p>
            </fieldset>
        </aside>
    </div>
</x-app>
