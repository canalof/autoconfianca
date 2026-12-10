@php $interno = ! empty($mostrarCliente); @endphp
@if ($historico->isNotEmpty())
    <details class="border-t border-linha px-4 py-3">
        <summary class="cursor-pointer font-medium">Serviços no sistema anterior ({{ $historico->count() }})</summary>
        <div class="mt-2 space-y-3">
            @foreach ($historico as $h)
                <div class="border-b border-linha pb-2 last:border-b-0">
                    <div class="flex flex-wrap justify-between gap-2 text-sm">
                        <span class="font-medium">{{ $h->data->format('d/m/Y') }} · OS {{ $h->numero }}@if ($interno && $h->cliente_nome) · {{ $h->cliente_nome }}@endif{{ $h->km ? ' · '.number_format($h->km, 0, ',', '.').' km' : '' }}</span>
                        <span class="text-suave">{{ \App\Support\Dinheiro::formatar($h->total_centavos) }}</span>
                    </div>
                    <p class="mt-1 text-sm text-suave">{{ collect($h->itens)->pluck('descricao')->filter()->join(', ') }}</p>
                    @if ($interno)
                        @if ($h->pagamentos)
                            <p class="mt-1 text-xs text-suave">Pagamento: {{ collect($h->pagamentos)->map(fn ($p) => ($p['forma'] ?? '—').(isset($p['valor_centavos']) ? ' '.\App\Support\Dinheiro::formatar($p['valor_centavos']) : ''))->join(' · ') }}</p>
                        @endif
                        @if ($h->observacao)<p class="mt-1 whitespace-pre-line text-xs text-suave">Obs.: {{ $h->observacao }}</p>@endif
                        @if ($h->responsavel)<p class="mt-0.5 text-xs text-suave">Responsável: {{ $h->responsavel }}</p>@endif
                    @endif
                </div>
            @endforeach
        </div>
    </details>
@endif
