<x-app titulo="Recepção">
    <section class="card overflow-hidden">
        <div class="bg-asfalto px-6 py-8 text-white sm:px-10">
            <h1 class="text-white">Receber um carro</h1>
            <p class="mt-1 text-[#a9b6c1]">Se o veículo já passou pela oficina, busque pela placa. Para um cliente novo, você também pode começar pelo cadastro da pessoa.</p>

            <form data-recepcao action="{{ route('recepcao.buscar') }}" class="mt-6 flex flex-wrap items-end gap-4" autocomplete="off">
                <label class="block">
                    <span class="sr-only">Placa do veículo</span>
                    <span class="placa w-[300px] max-w-full shadow-[0_10px_30px_-12px_rgba(0,0,0,.6)]">
                        <span class="placa-faixa h-6 text-[11px]"><span>BR</span><span>BRASIL</span><span>MERCOSUL</span></span>
                        <input name="placa" value="{{ $placa }}" data-mascara="placa" maxlength="8" inputmode="text" autocapitalize="characters" spellcheck="false"
                               placeholder="ABC1D23" aria-describedby="status-placa"
                               class="placa-numero w-full bg-white py-2 text-[54px] uppercase outline-none placeholder:text-[#cfd5db] focus:bg-[#fffbea]">
                    </span>
                </label>
                <button class="btn-sinal px-6 py-3.5 text-base">Buscar placa</button>
                <label class="btn cursor-pointer focus-within:ring-2 focus-within:ring-sinal">
                    <input type="file" accept="image/*" capture="environment" class="sr-only" data-foto-placa aria-label="Fotografar placa">
                    Fotografar placa
                </label>
            </form>
            <p class="mt-2 text-sm text-[#d6dde3]">Aproxime a câmera até a placa preencher a foto e confira a leitura antes de buscar.</p>
            <p id="status-placa" class="mt-3 min-h-6 text-[15px] text-[#d6dde3]" data-recepcao-status aria-live="polite"></p>
            @can('clientes.editar')
                <div class="mt-4 border-t border-asfalto-3 pt-4">
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('clientes.create') }}" class="btn">Cadastrar novo cliente</a>
                        @can('os.editar')<form method="post" action="{{ route('os.balcao') }}">@csrf<button class="btn">Venda balcão (sem carro)</button></form>@endcan
                    </div>
                    <p class="mt-2 text-sm text-[#d6dde3]">A placa é informada depois, no cadastro do veículo. Venda balcão é para vender peça sem o carro na oficina.</p>
                </div>
            @endcan
            @can('os.editar')
                <details id="servico-rapido" class="mt-4 rounded-md border border-asfalto-3 bg-white/5 p-4" @if ($errors->has('servico')) open @endif>
                    <summary class="cursor-pointer text-base font-semibold">Serviço rápido (sem cadastro)</summary>
                    <p class="mt-1 text-sm text-[#d6dde3]">Para serviço que passa rápido: não precisa cadastrar cliente nem carro. Placa e nome são opcionais.</p>
                    <form method="post" action="{{ route('os.rapido') }}" class="mt-3 grid gap-3 sm:grid-cols-[120px_1fr_2fr_130px_auto] sm:items-end">
                        @csrf
                        <label class="campo"><span class="text-[#d6dde3]">Placa</span><input name="placa" value="{{ old('placa') }}" class="input uppercase" maxlength="8" placeholder="ABC1D23" autocomplete="off"></label>
                        <label class="campo"><span class="text-[#d6dde3]">Nome</span><input name="nome" value="{{ old('nome') }}" class="input" maxlength="120" placeholder="Opcional"></label>
                        <label class="campo"><span class="text-[#d6dde3]">Serviço</span><input name="servico" value="{{ old('servico') }}" class="input @error('servico') input-erro @enderror" maxlength="200" required placeholder="Ex.: Calibrar pneus, trocar lâmpada"></label>
                        <label class="campo"><span class="text-[#d6dde3]">Valor</span><input name="valor" value="{{ old('valor') }}" class="input text-right" data-mascara="dinheiro" inputmode="decimal" placeholder="0,00"></label>
                        <button class="btn-sinal">Abrir serviço rápido</button>
                    </form>
                    @error('servico')<p class="erro-msg">{{ $message }}</p>@enderror
                    @error('placa')<p class="erro-msg">{{ $message }}</p>@enderror
                </details>
            @endcan
        </div>
    </section>

    <div class="mt-6" data-recepcao-saida></div>
</x-app>
