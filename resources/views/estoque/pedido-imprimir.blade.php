@php use App\Support\Dinheiro; use App\Models\Produto; @endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>Pedido de compra {{ $pedido->numeroFormatado() }}</title>
    @vite(['resources/css/app.css'])
    <style>@page { size: A4; margin: 12mm; } @media print { .nao-imprimir { display: none !important; } body { background: #fff; } .folha { border: 0; padding: 0; } } body { font-size: 13px; } .rel td, .rel th { padding: 4px 6px; border-bottom: 1px solid #e5e1da; text-align: left; } .rel .n { text-align: right; }</style>
</head>
<body class="bg-fundo">
    <div class="nao-imprimir mx-auto flex max-w-[210mm] gap-2 px-4 py-4"><button onclick="window.print()" class="btn-primario">Imprimir ou salvar PDF</button><a href="{{ route('pedidos-compra.show', $pedido) }}" class="btn">Voltar</a></div>
    <main class="folha mx-auto mb-10 max-w-[210mm] border border-linha bg-white p-[12mm]">
        <header class="mb-4 flex items-end justify-between border-b-2 border-asfalto pb-2">
            <div><div class="text-lg font-bold">{{ $empresa->nome_fantasia }}</div><div class="text-base font-semibold">Pedido de compra {{ $pedido->numeroFormatado() }}</div></div>
            <div class="text-right text-suave">Data: {{ $pedido->created_at->format('d/m/Y') }}<br>Fornecedor: <strong class="text-asfalto">{{ $pedido->fornecedor?->nome ?? '—' }}</strong></div>
        </header>
        <table class="rel w-full">
            <thead><tr><th>Código</th><th>Referência</th><th>Produto</th><th class="n">Qtd</th><th class="n">Custo</th><th class="n">Total</th></tr></thead>
            <tbody>
            @foreach ($pedido->itens as $i)
                <tr><td>{{ $i->produto->codigo }}</td><td>{{ $i->produto->referencia_fabricante }}</td><td>{{ $i->produto->nome }}</td><td class="n">{{ Produto::formatarQtd($i->quantidade) }}</td><td class="n">{{ Dinheiro::formatar($i->custo_centavos) }}</td><td class="n">{{ Dinheiro::formatar((int) round((float) $i->quantidade * $i->custo_centavos)) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="5" class="n font-bold">Total</td><td class="n font-bold">{{ Dinheiro::formatar($pedido->total_centavos) }}</td></tr></tfoot>
        </table>
        @if ($pedido->observacoes)<p class="mt-4"><strong>Observações:</strong> {{ $pedido->observacoes }}</p>@endif
    </main>
</body>
</html>
