@php use App\Support\Dinheiro; use App\Models\PedidoCompra; @endphp
<x-app titulo="Pedidos de compra">
    <x-titulo titulo="Pedidos de compra" sub="Pedidos feitos aos fornecedores." icone="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0" cor="bg-[#fff3d6] text-[#a35d00]">
        <a href="{{ route('estoque.analise') }}" class="btn-primario">+ Novo pela sugestão de compra</a>
    </x-titulo>
    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th>Pedido</th><th>Fornecedor</th><th class="text-center">Itens</th><th>Situação</th><th class="hidden sm:table-cell">Data</th><th class="text-right">Total</th></tr></thead>
            <tbody>
            @forelse ($pedidos as $p)
                <tr>
                    <td><a href="{{ route('pedidos-compra.show', $p) }}" class="font-semibold hover:underline">{{ $p->numeroFormatado() }}</a></td>
                    <td>{{ $p->fornecedor?->nome ?? 'Sem fornecedor' }}</td>
                    <td class="text-center">{{ $p->itens_count }}</td>
                    <td><span class="rotulo {{ $p->cor() }}">{{ PedidoCompra::STATUS[$p->status] }}</span></td>
                    <td class="hidden text-suave sm:table-cell">{{ $p->created_at->format('d/m/Y') }}</td>
                    <td class="text-right font-semibold">{{ Dinheiro::formatar($p->total_centavos) }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-vazio titulo="Nenhum pedido ainda" texto="Abra a análise de estoque, marque o que precisa comprar e crie o pedido." icone="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0"><a href="{{ route('estoque.analise') }}" class="btn-primario">Ver sugestão de compra</a></x-vazio></td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $pedidos->links() }}
    </div>
</x-app>
