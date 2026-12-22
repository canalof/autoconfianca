@php use App\Support\Dinheiro; use App\Support\Documento; @endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Cronograma {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }} · {{ $empresa->nome_fantasia }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 10mm; }
        @media print { .nao-imprimir { display: none !important; } body { background: #fff; } .folha { box-shadow: none; border: 0; padding: 0; } tr { page-break-inside: avoid; } }
        body { font-size: 12px; }
    </style>
</head>
<body class="bg-fundo">
    <div class="nao-imprimir mx-auto flex max-w-[210mm] gap-2 px-4 py-4">
        <button onclick="window.print()" class="btn-primario">Imprimir</button>
        <a href="{{ request()->fullUrlWithQuery(['imprimir' => null]) }}" class="btn">Voltar</a>
    </div>
    <main class="folha mx-auto mb-10 max-w-[210mm] border border-linha bg-white p-[10mm]">
        <header class="mb-3 flex items-start justify-between gap-6 border-b-2 border-asfalto pb-2">
            <div>
                <div class="text-lg font-bold">{{ $empresa->nome_fantasia }}</div>
                <div class="text-suave">{{ $empresa->razao_social }}{{ $empresa->cnpj ? ' · CNPJ '.Documento::formatar($empresa->cnpj) : '' }}</div>
            </div>
            <div class="text-right">
                <div class="text-base font-bold">Cronograma de {{ ['ambos' => 'pagamentos e recebimentos', 'receber' => 'recebimentos', 'pagar' => 'pagamentos'][$tipo] }}</div>
                <div>{{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }} · {{ ['abertas' => 'em aberto', 'pagas' => 'já pagas/recebidas', 'todas' => 'todas'][$situacao] }}{{ $busca ? ' · "'.$busca.'"' : '' }}</div>
            </div>
        </header>
        @include('financeiro._cronograma-tabela', ['imprimir' => true])
        <div class="mt-3 flex justify-end gap-6 border-t-2 border-asfalto pt-2 text-[13px]">
            @if ($tipo !== 'pagar')<div>A receber: <strong>{{ Dinheiro::formatar($totalReceber) }}</strong></div>@endif
            @if ($tipo !== 'receber')<div>A pagar: <strong>{{ Dinheiro::formatar($totalPagar) }}</strong></div>@endif
            @if ($tipo === 'ambos')<div>Diferença: <strong>{{ Dinheiro::formatar($totalReceber - $totalPagar) }}</strong></div>@endif
        </div>
        <p class="mt-4 text-[10px] text-suave">Emitido em {{ now()->format('d/m/Y H:i') }} por {{ auth()->user()->name }}.</p>
    </main>
</body>
</html>
