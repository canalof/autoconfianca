@php use App\Support\Dinheiro; $imprimir = $imprimir ?? false; @endphp
{{-- Tabela do cronograma: dia a dia, recebimentos (+) e pagamentos (−), subtotal de cada dia. --}}
<table class="{{ $imprimir ? 'w-full border-collapse text-[12px] [&_td]:px-1.5 [&_th]:px-1.5 [&_td:first-child]:pl-0' : 'tabela' }}">
    <thead>
        <tr class="{{ $imprimir ? 'border-b-2 border-asfalto text-left' : '' }}">
            <th class="py-1">Vencimento</th><th>Tipo</th><th>Cliente / fornecedor</th><th>Descrição</th><th>Parcela</th><th class="text-right">Valor</th><th>Situação</th>
        </tr>
    </thead>
    <tbody>
    @forelse ($dias as $dia => $linhas)
        @foreach ($linhas as $l)
            <tr class="{{ $imprimir ? 'border-b border-linha align-top' : '' }}">
                <td class="whitespace-nowrap py-1">@if ($loop->first)<strong>{{ $l['vencimento']->format('d/m/Y') }}</strong> <span class="text-suave">{{ ucfirst($l['vencimento']->translatedFormat('D')) }}</span>@endif</td>
                <td class="whitespace-nowrap"><span @class(['font-semibold', 'text-ok' => $l['tipo'] === 'receber', 'text-erro' => $l['tipo'] === 'pagar'])>{{ $l['tipo'] === 'receber' ? 'Receber' : 'Pagar' }}</span></td>
                <td>{{ $l['pessoa'] ?? '—' }}</td>
                <td>@if (! $imprimir)<a href="{{ $l['url'] }}" class="hover:underline">{{ $l['descricao'] }}</a>@else{{ $l['descricao'] }}@endif @if ($l['documento'])<span class="text-suave">· doc. {{ $l['documento'] }}</span>@endif</td>
                <td class="whitespace-nowrap">{{ $l['parcela'] ?? '' }}</td>
                <td class="whitespace-nowrap text-right font-semibold">{{ $l['tipo'] === 'pagar' ? '− ' : '' }}{{ Dinheiro::formatar($l['valor']) }}</td>
                <td class="whitespace-nowrap">@if ($l['quitada'])<span class="text-ok">{{ $l['tipo'] === 'receber' ? 'Recebida' : 'Paga' }}{{ $l['quitada_em'] ? ' '.$l['quitada_em']->format('d/m') : '' }}</span>@elseif ($l['vencimento']->lt(today()))<span class="text-erro">Vencida</span>@else Em aberto @endif</td>
            </tr>
        @endforeach
        @php $e = $linhas->where('tipo', 'receber')->sum('valor'); $s = $linhas->where('tipo', 'pagar')->sum('valor'); @endphp
        <tr class="{{ $imprimir ? 'border-b-2 border-linha bg-[#f6f7f9]' : 'bg-[#fafbfc]' }}">
            <td colspan="5" class="py-1 text-right text-suave">Total do dia {{ \Illuminate\Support\Carbon::parse($dia)->format('d/m') }}@if ($e) · recebe {{ Dinheiro::formatar($e) }}@endif @if ($s) · paga {{ Dinheiro::formatar($s) }}@endif</td>
            <td class="whitespace-nowrap text-right font-bold">{{ Dinheiro::formatar($e - $s) }}</td><td></td>
        </tr>
    @empty
        <tr><td colspan="7" class="py-6 text-center text-suave">Nenhuma conta no período com esses filtros.</td></tr>
    @endforelse
    </tbody>
</table>
