@php use App\Models\ContaReceber; use App\Services\Financeiro\Financeiro; @endphp
<x-app titulo="Nova conta a receber">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1>Nova conta a receber</h1>
            <p class="text-suave">À vista ou parcelada. No parcelado, o sistema monta o cronograma e você confere cada parcela antes de lançar.</p>
        </div>
        <a href="{{ route('receber.index') }}" class="btn">Voltar</a>
    </div>

    <form method="post" action="{{ route('receber.store') }}" class="grid max-w-4xl gap-5">
        @csrf
        <section class="card card-corpo">
            <h2 class="mb-3">Dados do documento</h2>
            <div class="grid gap-3 sm:grid-cols-6">
                <label class="campo sm:col-span-4"><span>Cliente</span>
                    <select name="cliente_id" class="input @error('cliente_id') input-erro @enderror"><option value="">— sem cliente —</option>@foreach ($clientes as $cl)<option value="{{ $cl->id }}" @selected((int) old('cliente_id') === $cl->id)>{{ $cl->nome }}</option>@endforeach</select>
                    @error('cliente_id')<p class="erro-msg">{{ $message }}</p>@enderror
                </label>
                <x-campo nome="os_numero" rotulo="Nº da OS (opcional)" inputmode="numeric" placeholder="Ex.: 12" class="sm:col-span-2" ajuda="Liga a conta à OS e ao cliente dela" />
                <x-campo nome="descricao" rotulo="Descrição" required placeholder="Ex.: Acordo do serviço de motor" class="sm:col-span-6" />
                <label class="campo sm:col-span-2"><span>Tipo de documento</span>
                    <select name="tipo_documento" class="input"><option value="">—</option>@foreach (ContaReceber::TIPOS_DOCUMENTO as $v => $r)<option value="{{ $v }}" @selected(old('tipo_documento') === $v)>{{ $r }}</option>@endforeach</select>
                </label>
                <x-campo nome="documento" rotulo="Nº do documento" class="sm:col-span-2" placeholder="Ex.: cheque 000123" />
                <x-campo nome="emitido_em" rotulo="Data de emissão" tipo="date" :valor="old('emitido_em', today()->toDateString())" class="sm:col-span-2" />
                <label class="campo sm:col-span-3"><span>Plano de contas</span>
                    <select name="categoria" class="input"><option value="">—</option>@foreach (ContaReceber::CATEGORIAS as $v => $r)<option value="{{ $v }}" @selected(old('categoria') === $v)>{{ $r }}</option>@endforeach</select>
                </label>
                <label class="campo sm:col-span-3"><span>Forma prevista</span>
                    <select name="forma_pagamento_id" class="input"><option value="">A combinar</option>@foreach ($formas as $fp)<option value="{{ $fp->id }}" @selected((int) old('forma_pagamento_id') === $fp->id)>{{ $fp->nome }}</option>@endforeach</select>
                </label>
                <x-campo nome="codigo_barras" rotulo="Código de barras (boleto)" class="sm:col-span-6" inputmode="numeric" />
            </div>
        </section>

        <section class="card card-corpo">
            <h2 class="mb-3">Valor e parcelas</h2>
            <div class="grid gap-3 sm:grid-cols-6">
                <x-campo nome="valor" rotulo="Valor total (R$)" mascara="dinheiro" inputmode="decimal" required class="sm:col-span-2" />
                <x-campo nome="vencimento" rotulo="Vencimento (1ª parcela)" tipo="date" required class="sm:col-span-2" />
                <div class="rounded border border-linha p-3 sm:col-span-6" data-parcelar>
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="campo w-32"><span>Parcelas</span><input type="number" min="1" max="48" value="1" class="input" data-parcelar-qtd></label>
                        <label class="campo w-44"><span>A cada</span><select class="input" data-parcelar-intervalo><option value="mes">mês (mesmo dia)</option><option value="30">30 dias</option><option value="28">28 dias</option><option value="15">15 dias</option><option value="7">7 dias</option></select></label>
                        <button type="button" class="btn" data-parcelar-gerar>Montar cronograma</button>
                    </div>
                    <p class="mt-1 text-xs text-suave">Divide o total e mostra cada parcela com data e valor. Dá para mudar qualquer uma antes de lançar. Com 1 parcela, fica à vista.</p>
                    <div class="mt-3 space-y-2" data-parcelar-lista></div>
                    <p class="mt-2 text-sm" data-parcelar-soma></p>
                </div>
            </div>
            @error('parcelas_ok')<p class="erro-msg">{{ $message }}</p>@enderror
            @foreach ($errors->keys() as $k)@if (str_starts_with($k, 'parcelas_ok.'))<p class="erro-msg">{{ $errors->first($k) }}</p>@break @endif @endforeach
        </section>

        <section class="card card-corpo">
            <h2 class="mb-3">Recebimento</h2>
            <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" name="ja_recebido" value="1" class="h-4 w-4 accent-asfalto" @checked(old('ja_recebido'))> O cliente já pagou (o valor à vista ou a 1ª parcela)</label>
            <label class="campo mt-3 max-w-xs"><span>Recebido em</span>
                <select name="forma_recebida" class="input @error('forma_recebida') input-erro @enderror"><option value="">—</option>@foreach (Financeiro::IMEDIATAS as $f)<option value="{{ $f }}" @selected(old('forma_recebida') === $f)>{{ Financeiro::FORMAS[$f] }}</option>@endforeach</select>
                @error('forma_recebida')<p class="erro-msg">{{ $message }}</p>@enderror
            </label>
            <p class="mt-1 text-xs text-suave">Entra no caixa de hoje. Dinheiro precisa do caixa aberto.</p>
            <label class="campo mt-4"><span>Observação</span><textarea name="observacao" rows="2" class="input" maxlength="2000">{{ old('observacao') }}</textarea></label>
        </section>

        <div class="flex gap-2"><button class="btn-primario">Lançar conta</button><a href="{{ route('receber.index') }}" class="btn">Cancelar</a></div>
    </form>
</x-app>
