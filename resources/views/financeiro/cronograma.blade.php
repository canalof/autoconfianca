@php use App\Support\Dinheiro; @endphp
<x-app titulo="Cronograma de pagamentos e recebimentos">
    <x-titulo titulo="Cronograma de pagamentos e recebimentos" sub="Tudo o que vence no período, dia a dia: o que recebe dos clientes e o que paga aos fornecedores." icone="M8 7V3m8 4V3M3 11h18M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z" cor="bg-[#e5f3f6] text-[#0b6b80]">
        <a href="{{ request()->fullUrlWithQuery(['imprimir' => 1]) }}" target="_blank" class="btn-primario">Imprimir</a>
        <a href="{{ route('fluxo.index') }}" class="btn">Fluxo de caixa</a>
    </x-titulo>

    <form class="filtros items-end">
        <label class="campo"><span>De</span><input type="date" name="de" value="{{ $de->toDateString() }}" class="input"></label>
        <label class="campo"><span>Até</span><input type="date" name="ate" value="{{ $ate->toDateString() }}" class="input"></label>
        <label class="campo"><span>Mostrar</span><select name="tipo" class="input">
            @foreach (['ambos' => 'Pagamentos e recebimentos', 'receber' => 'Só recebimentos', 'pagar' => 'Só pagamentos'] as $v => $r)<option value="{{ $v }}" @selected($tipo === $v)>{{ $r }}</option>@endforeach
        </select></label>
        <label class="campo"><span>Situação</span><select name="situacao" class="input">
            @foreach (['abertas' => 'Em aberto', 'pagas' => 'Já pagas / recebidas', 'todas' => 'Todas'] as $v => $r)<option value="{{ $v }}" @selected($situacao === $v)>{{ $r }}</option>@endforeach
        </select></label>
        <label class="campo"><span>Buscar</span><input name="busca" value="{{ $busca }}" class="input" placeholder="Cliente, fornecedor, descrição ou documento"></label>
        <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" name="vencidas" value="1" @checked($vencidas)> Incluir vencidas antes do período</label>
        <div class="flex items-end gap-2">
            <button class="btn-primario">Ver</button>
            <a href="{{ route('cronograma.index', ['de' => now()->startOfMonth()->addMonth()->toDateString(), 'ate' => now()->addMonth()->endOfMonth()->toDateString()]) }}" class="btn">Próximo mês</a>
        </div>
    </form>

    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <div class="card card-corpo"><div class="text-sm text-suave">A receber no período</div><div class="mt-1 text-2xl font-bold text-ok">{{ Dinheiro::formatar($totalReceber) }}</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">A pagar no período</div><div class="mt-1 text-2xl font-bold text-erro">{{ Dinheiro::formatar($totalPagar) }}</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">Diferença</div><div @class(['mt-1 text-2xl font-bold', 'text-erro' => $totalReceber - $totalPagar < 0])>{{ Dinheiro::formatar($totalReceber - $totalPagar) }}</div><div class="text-sm text-suave">{{ $quantidade }} {{ $quantidade === 1 ? 'conta' : 'contas' }}</div></div>
    </div>

    <div class="card overflow-x-auto">@include('financeiro._cronograma-tabela')</div>
    <p class="mt-3 text-sm text-suave">Dica: para imprimir as parcelas de uma conta só (ex.: um fornecedor ou um cartão), escreva o nome em <strong>Buscar</strong>, escolha "Todas" em Situação e clique em <strong>Imprimir</strong>.</p>
</x-app>
