@php use App\Models\FormaPagamento; @endphp
<x-app titulo="Formas de pagamento">
    <h1>Formas de pagamento</h1>
    <p class="mb-5 max-w-3xl text-suave">São as opções que aparecem ao <strong>Fechar O.S.</strong> O <strong>tipo</strong> diz o que o sistema faz: dinheiro entra no caixa; cartão, Pix e transferência contam como recebidos; boleto, a prazo e pagamento em aberto viram conta a receber; "sem entrada de dinheiro" (desconto, garantia, uso interno) fecha a OS sem contar como recebido.</p>

    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th class="w-16">Ordem</th><th>Nome</th><th>Tipo</th><th>Cartão: recebe em</th><th>Ativa</th><th></th></tr></thead>
            <tbody>
            @foreach ($formas as $f)
                <tr @class(['opacity-60' => ! $f->ativo])>
                    <td colspan="6" class="p-0">
                        <form method="post" action="{{ route('formas.update', $f) }}" class="grid items-center gap-2 px-3 py-2 sm:grid-cols-[64px_1.6fr_1.4fr_150px_70px_auto]">
                            @csrf @method('PUT')
                            <input name="ordem" type="number" min="0" max="999" value="{{ $f->ordem }}" class="input py-1.5" aria-label="Ordem">
                            <input name="nome" value="{{ $f->nome }}" maxlength="60" class="input py-1.5" required aria-label="Nome">
                            <select name="tipo" class="input py-1.5" aria-label="Tipo">@foreach (FormaPagamento::TIPOS as $v => $r)<option value="{{ $v }}" @selected($f->tipo === $v)>{{ $r }}</option>@endforeach</select>
                            <label class="flex items-center gap-1 text-sm"><input name="dias_para_receber" type="number" min="0" max="120" value="{{ $f->dias_para_receber }}" class="input w-16 py-1.5" aria-label="Dias para receber"> dias</label>
                            <label class="flex items-center gap-1 text-sm"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($f->ativo) class="h-4 w-4 accent-asfalto"> sim</label>
                            <button class="btn btn-sm">Salvar</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-sm text-suave">"Cartão: recebe em" vale só para débito e crédito: 0 = conta como recebido na hora; 1 = a maquininha paga no dia seguinte (vira conta a receber para dar baixa quando o dinheiro cair).</p>

    <section class="card card-corpo mt-6 max-w-3xl">
        <h2 class="mb-3">Nova forma de pagamento</h2>
        <form method="post" action="{{ route('formas.store') }}" class="grid gap-3 sm:grid-cols-6">
            @csrf
            <x-campo nome="nome" rotulo="Nome" required placeholder="Ex.: Mercado Pago = Visa (Crédito)" class="sm:col-span-3" maxlength="60" />
            <label class="campo sm:col-span-3"><span>Tipo</span><select name="tipo" class="input">@foreach (FormaPagamento::TIPOS as $v => $r)<option value="{{ $v }}">{{ $r }}</option>@endforeach</select></label>
            <x-campo nome="dias_para_receber" rotulo="Cartão: recebe em (dias)" tipo="number" min="0" max="120" valor="0" class="sm:col-span-2" />
            <div class="flex items-end sm:col-span-2"><button class="btn-primario">Criar forma</button></div>
        </form>
    </section>
</x-app>
