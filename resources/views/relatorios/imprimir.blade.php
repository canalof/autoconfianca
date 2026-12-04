<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $rel['titulo'] }} · {{ $rel['periodo'] }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 12mm; }
        @media print { .nao-imprimir { display: none !important; } body { background: #fff; } .folha { border: 0; padding: 0; } }
        body { font-size: 12px; }
        .rel td, .rel th { padding: 3px 6px; border-bottom: 1px solid #e5e1da; text-align: left; }
        .rel td:last-child, .rel th:last-child { text-align: right; white-space: nowrap; }
        .rel tfoot td { font-weight: 700; border-top: 2px solid #2b2f33; }
    </style>
</head>
<body class="bg-fundo">
    <div class="nao-imprimir mx-auto flex max-w-[210mm] gap-2 px-4 py-4">
        <button onclick="window.print()" class="btn-primario">Imprimir ou salvar PDF</button>
        <a href="{{ request()->fullUrlWithQuery(['formato' => 'excel']) }}" class="btn">Baixar Excel</a>
        <a href="{{ route('relatorios.index') }}" class="btn">Voltar</a>
    </div>
    <main class="folha mx-auto mb-10 max-w-[210mm] border border-linha bg-white p-[12mm]">
        <header class="mb-4 flex items-end justify-between border-b-2 border-asfalto pb-2">
            <div>
                <div class="text-lg font-bold">{{ $empresa->nome_fantasia }}</div>
                <div class="text-base font-semibold">{{ $rel['titulo'] }}</div>
            </div>
            <div class="text-right text-suave">Período: <strong class="text-asfalto">{{ $rel['periodo'] }}</strong><br>Emitido em {{ now()->format('d/m/Y H:i') }}</div>
        </header>

        @if ($rel['resumo'])
            <div class="mb-4 grid grid-cols-3 gap-2">
                @foreach ($rel['resumo'] as [$rot, $val])
                    <div class="border border-linha px-2 py-1"><div class="text-suave">{{ $rot }}</div><div class="text-base font-semibold">{{ $val }}</div></div>
                @endforeach
            </div>
        @endif

        @foreach ($rel['secoes'] as [$titulo, $cab, $linhas, $total])
            @if ($titulo !== '')<h2 class="mt-4 mb-1 font-semibold">{{ $titulo }}</h2>@endif
            <table class="rel w-full">
                <thead><tr>@foreach ($cab as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($linhas as $l)
                        <tr>@foreach ($l as $v)<td>{{ $v }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($cab) }}" class="text-suave" style="text-align:left">Nada no período.</td></tr>
                    @endforelse
                </tbody>
                @if ($total)<tfoot><tr>@foreach ($total as $v)<td>{{ $v }}</td>@endforeach</tr></tfoot>@endif
            </table>
        @endforeach
    </main>
</body>
</html>
