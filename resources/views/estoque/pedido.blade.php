@php use App\Support\Dinheiro; use App\Models\PedidoCompra; use App\Models\Produto; @endphp
<x-app :titulo="'Pedido de compra '.$pedido->numeroFormatado()">
    @php
        $edita = $pedido->editavel() && auth()->user()->can('compras.lancar');
        $fone = preg_replace('/\D/', '', (string) $pedido->fornecedor?->telefone);
        $zap = strlen($fone) >= 10 ? 'https://wa.me/'.(strlen($fone) <= 11 ? '55'.$fone : $fone).'?text='.rawurlencode($mensagem) : null;
    @endphp
    <x-titulo :titulo="'Pedido de compra '.$pedido->numeroFormatado()" :sub="($pedido->fornecedor?->nome ?? 'Sem fornecedor').' · criado em '.$pedido->created_at->format('d/m/Y').($pedido->user ? ' por '.$pedido->user->name : '')" icone="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0" cor="bg-[#fff3d6] text-[#a35d00]">
        <span class="rotulo self-center {{ $pedido->cor() }}">{{ PedidoCompra::STATUS[$pedido->status] }}</span>
        <a href="{{ route('pedidos-compra.imprimir', $pedido) }}" target="_blank" class="btn">Imprimir</a>
        @if ($zap)<a href="{{ $zap }}" target="_blank" rel="noopener" class="btn">Enviar pelo WhatsApp</a>@endif
        @if ($edita && $pedido->status === 'rascunho')<form method="post" action="{{ route('pedidos-compra.acao', [$pedido, 'enviado']) }}">@csrf<button class="btn-primario">Marcar como enviado</button></form>@endif
    </x-titulo>

    <form method="post" action="{{ route('pedidos-compra.update', $pedido) }}" class="card mb-5">
        @csrf @method('put')
        @if ($edita)
            <div class="grid gap-3 border-b border-linha p-4 sm:grid-cols-2">
                <label class="campo"><span>Fornecedor</span><select name="fornecedor_id" class="input"><option value="">Sem fornecedor</option>@foreach ($fornecedores as $f)<option value="{{ $f->id }}" @selected($pedido->fornecedor_id === $f->id)>{{ $f->nome }}</option>@endforeach</select></label>
                <label class="campo"><span>Observações para o fornecedor</span><input name="observacoes" value="{{ $pedido->observacoes }}" class="input" maxlength="2000"></label>
            </div>
        @endif
        <div class="overflow-x-auto">
            <table class="tabela">
                <thead><tr><th>Produto</th><th class="text-right">Estoque</th><th class="text-right">Quantidade</th><th class="text-right">Custo unitário</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                @forelse ($pedido->itens as $i)
                    <tr>
                        <td><div class="font-semibold">{{ $i->produto->nome }}</div><div class="text-xs text-suave">{{ collect([$i->produto->codigo, $i->produto->referencia_fabricante ? 'ref. '.$i->produto->referencia_fabricante : null])->filter()->join(' · ') }}</div></td>
                        <td class="text-right text-suave">{{ Produto::formatarQtd($i->produto->estoque) }}</td>
                        <td class="text-right">@if ($edita)<input name="itens[{{ $i->id }}][quantidade]" value="{{ rtrim(rtrim(number_format((float) $i->quantidade, 3, '.', ''), '0'), '.') }}" class="input ml-auto w-24 py-1 text-right text-sm" inputmode="decimal" aria-label="Quantidade">@else{{ Produto::formatarQtd($i->quantidade) }}@endif</td>
                        <td class="text-right">@if ($edita)<input name="itens[{{ $i->id }}][custo]" value="{{ Dinheiro::campo($i->custo_centavos) }}" data-mascara="dinheiro" class="input ml-auto w-28 py-1 text-right text-sm" inputmode="decimal" aria-label="Custo unitário">@else{{ Dinheiro::formatar($i->custo_centavos) }}@endif</td>
                        <td class="whitespace-nowrap text-right font-semibold">{{ Dinheiro::formatar((int) round((float) $i->quantidade * $i->custo_centavos)) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-suave">Nenhum item. Adicione abaixo.</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr><td colspan="4" class="text-right font-semibold">Total</td><td class="whitespace-nowrap text-right text-lg font-bold">{{ Dinheiro::formatar($pedido->total_centavos) }}</td></tr></tfoot>
            </table>
        </div>
        @if ($edita)
            <div class="flex flex-wrap items-end gap-3 border-t border-linha p-4">
                <label class="campo min-w-60 flex-1"><span>Adicionar produto (código, referência ou nome)</span><input name="novo_produto" class="input" placeholder="Ex.: 10003168 ou pastilha onix"></label>
                <label class="campo w-28"><span>Quantidade</span><input name="nova_quantidade" value="1" class="input" inputmode="decimal"></label>
                <button class="btn-primario">Salvar pedido</button>
                <p class="w-full text-xs text-suave">Para tirar um item, deixe a quantidade em 0 e salve.</p>
            </div>
        @endif
    </form>

    @if ($edita)
        <div class="grid gap-4 lg:grid-cols-2">
            <form method="post" action="{{ route('pedidos-compra.acao', [$pedido, 'receber']) }}" class="card card-corpo space-y-3" data-confirmar="Confirmar o recebimento deste pedido?">
                @csrf
                <h2>Chegou a mercadoria</h2>
                <label class="flex items-start gap-2"><input type="radio" name="entrada" value="nota" checked class="mt-1"> <span><strong>Vou dar entrada pela nota (XML)</strong><br><span class="text-sm text-suave">Só marca o pedido como recebido. A entrada no estoque é feita em Notas de compra.</span></span></label>
                <label class="flex items-start gap-2"><input type="radio" name="entrada" value="pedido" class="mt-1"> <span><strong>Dar entrada no estoque agora</strong><br><span class="text-sm text-suave">Usa as quantidades e custos do pedido (para compra sem nota).</span></span></label>
                <label class="flex items-center gap-2"><input type="checkbox" name="lancar_conta" value="1"> Lançar {{ Dinheiro::formatar($pedido->total_centavos) }} em contas a pagar</label>
                <label class="campo max-w-xs"><span>Vencimento</span><input type="date" name="vencimento" class="input" value="{{ today()->addDays(30)->toDateString() }}"></label>
                <button class="btn-primario">Confirmar recebimento</button>
            </form>
            <form method="post" action="{{ route('pedidos-compra.acao', [$pedido, 'cancelar']) }}" class="card card-corpo self-start" data-confirmar="Cancelar este pedido?">
                @csrf
                <h2>Cancelar pedido</h2>
                <p class="mb-3 text-sm text-suave">O fornecedor não vai entregar ou o pedido foi feito errado.</p>
                <button class="btn-perigo">Cancelar pedido</button>
            </form>
        </div>
    @endif
</x-app>
