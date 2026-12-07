@php use App\Support\Dinheiro; @endphp
<x-app titulo="Resultado (DRE)">
    @php
        $meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
        $v = fn ($c) => $c === 0 ? '—' : number_format($c / 100, 2, ',', '.');
        $res = collect($linhas)->firstWhere(2, 'resultado')[1];
    @endphp
    <x-titulo :titulo="$regime === 'caixa' ? 'Regime de caixa '.$ano : 'Resultado do ano (DRE) '.$ano" :sub="$regime === 'caixa' ? 'O que entrou e saiu de dinheiro de verdade, mês a mês.' : 'O que a oficina vendeu, quanto custou e quanto sobrou, mês a mês.'" icone="M4 20V10M10 20V4M16 20v-7M22 20H2" cor="bg-[#f1ecfb] text-[#6b3fc4]">
        <a href="{{ route('fluxo.index') }}" class="btn">Fluxo de caixa</a>
    </x-titulo>

    <form class="filtros items-end">
        <label class="campo"><span>Ano</span><select name="ano" class="input">@foreach (range(now()->year, now()->year - 4) as $a)<option @selected($a === $ano)>{{ $a }}</option>@endforeach</select></label>
        <label class="campo lg:col-span-2"><span>Visão</span><select name="regime" class="input"><option value="competencia">Competência (DRE): pela entrega da OS e vencimento das contas</option><option value="caixa" @selected($regime === 'caixa')>Caixa: pelo dia em que recebeu ou pagou</option></select></label>
        <div class="flex items-end"><button class="btn-primario">Ver</button></div>
    </form>

    <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card card-corpo"><div class="text-sm text-suave">{{ $regime === 'caixa' ? 'Saldo do ano' : 'Resultado do ano' }}</div><div @class(['mt-1 text-2xl font-bold', 'text-ok' => array_sum($res) >= 0, 'text-erro' => array_sum($res) < 0])>{{ Dinheiro::formatar(array_sum($res)) }}</div></div>
        <div class="card card-corpo"><div class="text-sm text-suave">{{ $regime === 'caixa' ? 'Saldo' : 'Resultado' }} de {{ $meses[$mesAtual - 1] }}</div><div @class(['mt-1 text-2xl font-bold', 'text-ok' => $res[$mesAtual] >= 0, 'text-erro' => $res[$mesAtual] < 0])>{{ Dinheiro::formatar($res[$mesAtual]) }}</div></div>
        @if ($margem !== null)
            <div class="card card-corpo"><div class="text-sm text-suave">Margem depois de peças e comissões</div><div class="mt-1 text-2xl font-bold">{{ number_format($margem * 100, 1, ',', '.') }}%</div></div>
            <div class="card card-corpo"><div class="text-sm text-suave">Ponto de equilíbrio por mês</div><div class="mt-1 text-2xl font-bold">{{ $equilibrio ? Dinheiro::formatar($equilibrio) : '—' }}</div><div class="text-sm text-suave">Faturamento para cobrir as despesas (média {{ Dinheiro::formatar($despesaMedia) }}/mês)</div></div>
        @endif
    </div>

    <div class="card overflow-x-auto">
        <table class="tabela text-[13px]">
            <thead><tr><th class="sticky left-0 z-10 bg-marca-claro">Descrição</th>@foreach ($meses as $i => $m)<th @class(['text-right', 'bg-[#dfe8f8]' => $i + 1 === $mesAtual])>{{ $m }}</th>@endforeach<th class="text-right">Total</th></tr></thead>
            <tbody>
            @foreach ($linhas as [$nome, $valores, $tipo])
                @php $total = array_sum($valores); @endphp
                <tr @class([
                    'font-semibold' => in_array($tipo, ['total', 'subtotal', 'resultado'], true),
                    '[&>td]:!bg-[#f1f5f9]' => in_array($tipo, ['total', 'subtotal'], true),
                    '[&>td]:!bg-marca-claro text-[14px]' => $tipo === 'resultado',
                ])>
                    <td @class(['sticky left-0 z-10 whitespace-nowrap bg-white', 'pl-6 text-suave' => in_array($tipo, ['despesa', 'custo'], true)])>{{ $nome }}</td>
                    @foreach (range(1, 12) as $m)
                        <td @class(['whitespace-nowrap text-right', 'text-erro' => $tipo === 'resultado' && $valores[$m] < 0, 'text-ok' => $tipo === 'resultado' && $valores[$m] > 0])>{{ $v($valores[$m]) }}</td>
                    @endforeach
                    <td @class(['whitespace-nowrap text-right font-semibold', 'text-erro' => $tipo === 'resultado' && $total < 0, 'text-ok' => $tipo === 'resultado' && $total > 0])>{{ $v($total) }}</td>
                </tr>
            @endforeach
            @if ($compras)
                <tr class="text-suave"><td class="sticky left-0 z-10 whitespace-nowrap bg-white">Compras de peças (vão para o estoque)</td>@foreach (range(1, 12) as $m)<td class="text-right">{{ $v($compras[$m]) }}</td>@endforeach<td class="text-right">{{ $v(array_sum($compras)) }}</td></tr>
            @endif
            </tbody>
        </table>
    </div>
    @if ($regime === 'competencia')
        <p class="mt-3 text-sm text-suave">A compra de peças não entra como despesa: ela vai para o estoque e vira custo quando a peça é vendida na OS (pelo custo médio). Contas a pagar entram pelo mês de vencimento, na categoria escolhida.@if ($semCusto) {{ $semCusto }} peça(s) lançada(s) sem cadastro no estoque ficaram sem custo.@endif</p>
    @endif
</x-app>
