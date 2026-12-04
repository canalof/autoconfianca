@php use App\Support\Dinheiro; @endphp
<x-app titulo="Fluxo de caixa">
    <x-titulo titulo="Fluxo de caixa" sub="O que vai entrar e sair nos próximos dias, pelas contas a receber e a pagar em aberto." icone="M3 17l6-6 4 4 8-8M14 7h7v7" cor="bg-[#e5f3f6] text-[#0b6b80]">
        <a href="{{ route('dre.index') }}" class="btn">Resultado (DRE)</a>
    </x-titulo>

    <form class="filtros items-end">
        <label class="campo"><span>Período</span><select name="dias" class="input">@foreach ([7, 15, 30, 60, 90] as $d)<option value="{{ $d }}" @selected($d === $dias)>Próximos {{ $d }} dias</option>@endforeach</select></label>
        <label class="campo"><span>Saldo de hoje (caixa + banco)</span><input name="saldo" value="{{ Dinheiro::campo($saldoInicial) }}" data-mascara="dinheiro" inputmode="decimal" class="input"></label>
        <div class="flex items-end"><button class="btn-primario">Ver</button></div>
    </form>

    <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card card-corpo"><div class="text-sm text-suave">Vai entrar</div><div class="mt-1 text-2xl font-bold text-ok">{{ Dinheiro::formatar($totalEntra) }}</div>@if ($vencRec)<div class="text-sm text-erro">+ {{ Dinheiro::formatar($vencRec) }} já vencido</div>@endif</div>
        <div class="card card-corpo"><div class="text-sm text-suave">Vai sair</div><div class="mt-1 text-2xl font-bold text-erro">{{ Dinheiro::formatar($totalSai) }}</div>@if ($vencPag)<div class="text-sm text-erro">+ {{ Dinheiro::formatar($vencPag) }} já vencido</div>@endif</div>
        <div class="card card-corpo"><div class="text-sm text-suave">Saldo no fim do período</div><div @class(['mt-1 text-2xl font-bold', 'text-erro' => $saldoFinal < 0])>{{ Dinheiro::formatar($saldoFinal) }}</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">Dia mais apertado</div>@if ($menor)<div @class(['mt-1 text-2xl font-bold', 'text-erro' => $menor['saldo'] < 0])>{{ Dinheiro::formatar($menor['saldo']) }}</div><div class="text-sm text-suave">em {{ $menor['data']->format('d/m') }}</div>@else<div class="mt-1 text-2xl font-bold">—</div>@endif</div>
    </div>

    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th>Dia</th><th>Entra</th><th>Sai</th><th class="text-right">Entradas</th><th class="text-right">Saídas</th><th class="text-right">Saldo</th></tr></thead>
            <tbody>
            @forelse ($linhas as $l)
                <tr>
                    <td class="whitespace-nowrap"><div class="font-semibold">{{ $l['data']->format('d/m') }}</div><div class="text-xs text-suave">{{ ucfirst($l['data']->translatedFormat('D')) }}</div></td>
                    <td class="text-sm">@foreach ($l['entra'] as $c)<div class="truncate">{{ $c->cliente?->nome ?? $c->descricao }} <span class="text-suave">{{ Dinheiro::formatar($c->valor_centavos) }}</span></div>@endforeach</td>
                    <td class="text-sm">@foreach ($l['sai'] as $c)<div class="truncate">{{ $c->descricao }}@if ($c->fornecedor) · {{ $c->fornecedor->nome }}@endif <span class="text-suave">{{ Dinheiro::formatar($c->valor_centavos) }}</span></div>@endforeach</td>
                    <td class="whitespace-nowrap text-right text-ok">{{ $l['e'] ? Dinheiro::formatar($l['e']) : '' }}</td>
                    <td class="whitespace-nowrap text-right text-erro">{{ $l['s'] ? Dinheiro::formatar($l['s']) : '' }}</td>
                    <td @class(['whitespace-nowrap text-right font-semibold', 'text-erro' => $l['saldo'] < 0])>{{ Dinheiro::formatar($l['saldo']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-vazio titulo="Nada previsto no período" texto="Não há contas a receber nem a pagar em aberto nestes dias." icone="M20 6L9 17l-5-5" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-sm text-suave">Contas já vencidas não entram no saldo do período: cobre ou pague e elas aparecem como recebidas ou pagas.</p>
</x-app>
