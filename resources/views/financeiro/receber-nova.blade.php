@php use App\Models\ContaReceber; use App\Services\Financeiro\Financeiro; @endphp
<x-app titulo="Lançamento de contas a receber">
    <form method="post" action="{{ route('receber.store') }}" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_230px]" data-lancamento-receber>
        @csrf
        <div class="space-y-4">
            <h1 class="text-xl">Lançamento de contas a receber</h1>

            {{-- Dados do documento --}}
            <fieldset class="quadro">
                <legend>Dados do documento</legend>
                <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-12">
                    <label class="campo sm:col-span-12"><span>Cliente</span>
                        <div class="flex gap-2">
                            <input type="search" class="input w-48 shrink-0" placeholder="Digite para achar…" data-filtrar-select="cliente_id" aria-label="Procurar cliente" autocomplete="off">
                            <select name="cliente_id" class="input min-w-0 flex-1 @error('cliente_id') input-erro @enderror"><option value="">— sem cliente —</option>@foreach ($clientes as $cl)<option value="{{ $cl->id }}" @selected((int) old('cliente_id') === $cl->id)>{{ $cl->nome }}</option>@endforeach</select>
                        </div>
                        @error('cliente_id')<p class="erro-msg">{{ $message }}</p>@enderror
                    </label>
                    <label class="campo sm:col-span-12"><span>Descrição</span>
                        <textarea name="descricao" rows="2" class="input @error('descricao') input-erro @enderror" maxlength="200" required placeholder="Ex.: Acordo do serviço de motor">{{ old('descricao') }}</textarea>
                        @error('descricao')<p class="erro-msg">{{ $message }}</p>@enderror
                    </label>
                    <label class="campo sm:col-span-4"><span>Tipo docto</span>
                        <select name="tipo_documento" class="input"><option value="">—</option>@foreach (ContaReceber::TIPOS_DOCUMENTO as $v => $r)<option value="{{ $v }}" @selected(old('tipo_documento', 'os') === $v)>{{ $r }}</option>@endforeach</select>
                    </label>
                    <x-campo nome="documento" rotulo="Nº do docto" class="sm:col-span-2" />
                    <x-campo nome="os_numero" rotulo="Nº da OS" inputmode="numeric" class="sm:col-span-2" placeholder="opcional" />
                    <x-campo nome="vencimento" rotulo="Vencimento" tipo="date" required class="sm:col-span-2" />
                    <x-campo nome="valor" rotulo="Valor lançamento" mascara="dinheiro" inputmode="decimal" required class="sm:col-span-2 [&_input]:text-right" />
                    <x-campo nome="codigo_barras" rotulo="Cód. barra" inputmode="numeric" class="sm:col-span-6" />
                    <x-campo nome="emitido_em" rotulo="Dt. emissão" tipo="date" :valor="old('emitido_em', today()->toDateString())" class="sm:col-span-6" />
                </div>
            </fieldset>

            {{-- Classificação --}}
            <fieldset class="quadro">
                <legend>Classificação</legend>
                <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-12">
                    <label class="campo sm:col-span-6"><span>Plano de contas</span>
                        <select name="categoria" class="input"><option value="">Selecione…</option>@foreach (ContaReceber::CATEGORIAS as $v => $r)<option value="{{ $v }}" @selected(old('categoria', 'servicos') === $v)>{{ $r }}</option>@endforeach</select>
                    </label>
                    <label class="campo sm:col-span-6"><span>Forma prevista</span>
                        <select name="forma_pagamento_id" class="input"><option value="">A combinar</option>@foreach ($formas as $fp)<option value="{{ $fp->id }}" @selected((int) old('forma_pagamento_id') === $fp->id)>{{ $fp->nome }}</option>@endforeach</select>
                    </label>
                </div>
            </fieldset>

            {{-- Dados do recebimento --}}
            <fieldset class="quadro">
                <legend>Dados do recebimento</legend>
                <div class="grid gap-x-4 gap-y-2.5 sm:grid-cols-12">
                    <label class="campo sm:col-span-4"><span>Forma de recebimento</span>
                        <select name="forma_recebida" class="input @error('forma_recebida') input-erro @enderror" data-forma-recebida><option value="">Selecione…</option>@foreach (Financeiro::IMEDIATAS as $f)<option value="{{ $f }}" @selected(old('forma_recebida') === $f)>{{ Financeiro::FORMAS[$f] }}</option>@endforeach</select>
                        @error('forma_recebida')<p class="erro-msg">{{ $message }}</p>@enderror
                    </label>
                    <div class="campo sm:col-span-8"><span>&nbsp;</span><p class="text-sm text-suave">Preencha só se o cliente já pagou: o valor à vista (ou a 1ª parcela) entra recebido no caixa de hoje. Dinheiro precisa do caixa aberto.</p></div>
                    <label class="campo sm:col-span-12"><span>Observação</span><textarea name="observacao" rows="2" class="input" maxlength="2000">{{ old('observacao') }}</textarea></label>
                </div>
            </fieldset>

            {{-- Parcelas (cronograma) --}}
            <fieldset class="quadro" id="parcelas" data-parcelar>
                <legend>Parcelas</legend>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="campo w-28"><span>Parcelas</span><input type="number" min="1" max="48" value="1" class="input text-center" data-parcelar-qtd></label>
                    <label class="campo w-44"><span>A cada</span><select class="input" data-parcelar-intervalo><option value="mes">mês (mesmo dia)</option><option value="30">30 dias</option><option value="28">28 dias</option><option value="15">15 dias</option><option value="7">7 dias</option></select></label>
                    <button type="button" class="btn" data-parcelar-gerar>Montar parcelas</button>
                </div>
                <p class="mt-1 text-xs text-suave">Divide o valor do lançamento a partir do vencimento. Dá para mudar a data e o valor de cada parcela antes de salvar. Com 1 parcela, fica à vista.</p>
                <div class="mt-3 space-y-2" data-parcelar-lista></div>
                <p class="mt-2 text-sm" data-parcelar-soma></p>
                @foreach ($errors->keys() as $k)@if (str_starts_with($k, 'parcelas_ok'))<p class="erro-msg">{{ $errors->first($k) }}</p>@break @endif @endforeach
            </fieldset>
        </div>

        {{-- Coluna da direita, como no sistema antigo --}}
        <aside class="space-y-4 lg:pt-11">
            <fieldset class="quadro">
                <legend>Opções</legend>
                <div class="grid gap-2">
                    <button class="btn-primario w-full justify-center">Salvar conta</button>
                    <a href="#parcelas" class="btn w-full justify-center" data-ir-parcelas>Parcelas</a>
                    <a href="{{ route('receber.index') }}" class="btn w-full justify-center">Cancelar</a>
                </div>
            </fieldset>
            <fieldset class="quadro">
                <legend>Conta recebida?</legend>
                <div class="flex gap-4 text-[15px]">
                    <label class="flex items-center gap-1.5"><input type="radio" name="ja_recebido" value="1" class="accent-asfalto" @checked(old('ja_recebido') === '1')> Sim</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="ja_recebido" value="0" class="accent-asfalto" @checked(old('ja_recebido', '0') !== '1')> Não</label>
                </div>
                <p class="mt-1 text-xs text-suave">"Sim" pede a forma de recebimento.</p>
            </fieldset>
        </aside>
    </form>
</x-app>
