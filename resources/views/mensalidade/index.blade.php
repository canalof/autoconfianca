<x-app titulo="Mensalidade do sistema">
    <h1 class="mb-1">Mensalidade do sistema</h1>
    <p class="mb-5 text-suave">Pagamento do sistema para a SoftMax. Pague pelo Pix e clique em "Já paguei": a fatura sai daqui depois que o pagamento for conferido.</p>

    @if ($dados === null)
        <div class="card card-corpo text-suave">Não foi possível consultar a mensalidade agora. Tente de novo em alguns minutos.</div>
    @else
        @forelse ($dados['abertas'] as $fatura)
            @php
                $vence = \Carbon\CarbonImmutable::parse($fatura['vencimento']);
                $valor = \App\Services\SoftMax\Mensalidade::reais((int) $fatura['valor_centavos']);
            @endphp
            <div class="card mb-4">
                <div class="card-corpo flex flex-col gap-5 sm:flex-row">
                    @if ($fatura['pix'])
                        <canvas data-qrcode="{{ $fatura['pix'] }}" width="200" height="200" class="self-center rounded border border-linha bg-white p-2" aria-label="QR Code do Pix"></canvas>
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-semibold">{{ $fatura['descricao'] }}</h2>
                            @if ($fatura['atrasada'])
                                <span class="rounded-full bg-[#fcf0ef] px-2 py-0.5 text-sm font-semibold text-[#8c241d]">Vencida</span>
                            @elseif ($fatura['situacao'] === 'informada')
                                <span class="rounded-full bg-[#eef4fb] px-2 py-0.5 text-sm font-semibold text-marca">Pagamento informado</span>
                            @endif
                        </div>
                        <div class="mt-1 text-2xl font-bold">{{ $valor }}</div>
                        @if (count($fatura['itens'] ?? []) > 1)
                            <ul class="mt-1 text-[15px] text-suave">
                                @foreach ($fatura['itens'] as $item)
                                    <li class="flex max-w-sm justify-between gap-4"><span>{{ $item['descricao'] }}</span><span>{{ \App\Services\SoftMax\Mensalidade::reais((int) $item['valor_centavos']) }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="text-suave">Vencimento {{ $vence->format('d/m/Y') }}@if (! empty($dados['recebedor'])) · Recebedor: {{ $dados['recebedor'] }}@endif</div>

                        @if ($fatura['situacao'] === 'informada' && ! $fatura['atrasada'])
                            <p class="mt-4 text-suave">Você avisou que pagou. Assim que o Pix for conferido, esta fatura sai daqui.</p>
                        @elseif ($fatura['pix'])
                            <label class="mt-4 block text-sm font-semibold" for="pix-{{ $fatura['id'] }}">Pix copia e cola</label>
                            <div class="mt-1 flex flex-col gap-2 sm:flex-row">
                                <input id="pix-{{ $fatura['id'] }}" class="input font-mono text-sm" readonly value="{{ $fatura['pix'] }}" onclick="this.select()">
                                <button type="button" class="btn shrink-0" data-copiar="{{ $fatura['pix'] }}" data-copiado="Pix copiado">Copiar Pix</button>
                            </div>
                            @if ($fatura['situacao'] === 'aberta')
                                <form method="post" action="{{ route('mensalidade.informar', $fatura['id']) }}" class="mt-4">@csrf
                                    <button class="btn-primario">Já paguei</button>
                                </form>
                            @endif
                        @else
                            <p class="mt-4 text-suave">O Pix desta fatura ainda não está disponível. Fale com a SoftMax.</p>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="card card-corpo">Nenhuma mensalidade em aberto. Obrigado!</div>
        @endforelse

        @if (! empty($dados['pagas']))
            <h2 class="mb-2 mt-8 text-lg font-semibold">Pagas</h2>
            <div class="card overflow-x-auto">
                <table class="w-full text-left text-[15px]">
                    <thead class="text-sm text-suave"><tr><th class="px-4 py-2">Mês</th><th class="px-4 py-2">Valor</th><th class="px-4 py-2">Pago em</th></tr></thead>
                    <tbody>
                    @foreach ($dados['pagas'] as $paga)
                        <tr class="border-t border-linha">
                            <td class="px-4 py-2">{{ $paga['descricao'] }}</td>
                            <td class="px-4 py-2">{{ \App\Services\SoftMax\Mensalidade::reais((int) $paga['valor_centavos']) }}</td>
                            <td class="px-4 py-2">{{ $paga['pago_em'] ? \Carbon\CarbonImmutable::parse($paga['pago_em'])->format('d/m/Y') : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</x-app>
