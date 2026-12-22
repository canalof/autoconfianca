@php use App\Support\Dinheiro; use App\Support\Documento; $receber = $tipo === 'receber'; @endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $receber ? 'Conta a receber' : 'Conta a pagar' }} #{{ $conta->id }} · {{ $empresa->nome_fantasia }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 10mm; }
        @media print { .nao-imprimir { display: none !important; } body { background: #fff; } .folha { border: 0; padding: 0; } tr { page-break-inside: avoid; } }
        body { font-size: 12px; }
        .bloco { border: 1px solid #d8dde3; border-radius: 4px; margin-top: 8px; }
        .bloco > h2 { background: #eef1f4; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; padding: 3px 8px; }
        .grade { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 4px 12px; padding: 6px 8px; }
        .grade dt { color: #6b7280; font-size: 10px; }
        .grade dd { font-weight: 600; min-height: 14px; }
        .parcelas td, .parcelas th { padding: 3px 6px; }
    </style>
</head>
<body class="bg-fundo">
    <div class="nao-imprimir mx-auto flex max-w-[210mm] gap-2 px-4 py-4">
        <button onclick="window.print()" class="btn-primario">Imprimir</button>
        <a href="{{ $receber ? route('receber.show', $conta) : route('pagar.index') }}" class="btn">Voltar</a>
    </div>
    <main class="folha mx-auto mb-10 max-w-[210mm] border border-linha bg-white p-[10mm]">
        <header class="flex items-start justify-between gap-6 border-b-2 border-asfalto pb-2">
            <div>
                <div class="text-lg font-bold">{{ $empresa->nome_fantasia }}</div>
                <div class="text-suave">{{ $empresa->razao_social }}{{ $empresa->cnpj ? ' · CNPJ '.Documento::formatar($empresa->cnpj) : '' }}</div>
            </div>
            <div class="text-right">
                <div class="text-xl font-bold">{{ $receber ? 'Contas a Receber' : 'Contas a Pagar' }}</div>
                <div>Código <strong>{{ $conta->id }}</strong> · Parcela <strong>{{ $parcelaDaConta }}</strong></div>
            </div>
        </header>

        <section class="bloco">
            <h2>Dados do documento</h2>
            <dl class="grade">
                <div class="col-span-2"><dt>{{ $receber ? 'Cliente' : 'Fornecedor' }}</dt><dd>{{ $pessoa ?? '—' }}</dd></div>
                <div><dt>CPF/CNPJ</dt><dd>{{ $documentoPessoa ? Documento::formatar($documentoPessoa) : '' }}</dd></div>
                <div><dt>Nº do docto</dt><dd>{{ $conta->documento }}</dd></div>
                <div class="col-span-2"><dt>Descrição</dt><dd>{{ \App\Http\Controllers\ContaImpressaoController::base((string) $conta->descricao) }}</dd></div>
                <div><dt>Tipo docto</dt><dd>{{ $receber ? (\App\Models\ContaReceber::TIPOS_DOCUMENTO[$conta->tipo_documento] ?? '') : '' }}</dd></div>
                <div><dt>Vencimento</dt><dd>{{ $conta->vencimento->format('d/m/Y') }}</dd></div>
                <div><dt>Valor</dt><dd>{{ Dinheiro::formatar($conta->valor_centavos) }}</dd></div>
                <div><dt>Dt. emissão</dt><dd>{{ ($receber && $conta->emitido_em) ? $conta->emitido_em->format('d/m/Y') : '' }}</dd></div>
                <div><dt>Lançada em</dt><dd>{{ $conta->created_at?->format('d/m/Y') }}</dd></div>
                <div><dt>Plano de contas</dt><dd>{{ $receber ? (\App\Models\ContaReceber::CATEGORIAS[$conta->categoria] ?? $conta->categoria) : $conta->categoria }}</dd></div>
                @if ($receber && $conta->codigo_barras)<div class="col-span-4"><dt>Cód. barras</dt><dd>{{ $conta->codigo_barras }}</dd></div>@endif
                @if ($receber && $conta->observacao)<div class="col-span-4"><dt>Observação</dt><dd class="font-normal">{{ $conta->observacao }}</dd></div>@endif
            </dl>
        </section>

        <section class="bloco">
            <h2>Dados do {{ $receber ? 'recebimento' : 'pagamento' }}</h2>
            @php $q = in_array($conta->status, ['recebida', 'paga'], true); $em = $conta->recebido_em ?? $conta->pago_em ?? null; $forma = $conta->forma_recebida ?? $conta->forma_paga ?? null; @endphp
            <dl class="grade">
                <div><dt>{{ $receber ? 'Recebida?' : 'Paga?' }}</dt><dd>{{ $q ? 'SIM' : (in_array($conta->status, ['cancelada', 'estornada'], true) ? ucfirst($conta->status) : 'NÃO') }}</dd></div>
                <div><dt>Data</dt><dd>{{ $q && $em ? $em->format('d/m/Y') : '' }}</dd></div>
                <div><dt>Forma</dt><dd>{{ $q ? ($forma ? ucfirst(str_replace('_', ' ', $forma)) : '') : '' }}</dd></div>
                <div><dt>Valor {{ $receber ? 'recebido' : 'pago' }}</dt><dd>{{ $q ? Dinheiro::formatar($conta->valor_centavos) : '' }}</dd></div>
            </dl>
        </section>

        <section class="bloco">
            <h2>Parcelas</h2>
            <table class="parcelas w-full border-collapse">
                <thead><tr class="border-b border-linha text-left text-[11px] text-suave"><th>Código</th><th>Pcl</th><th>Descrição</th><th>Vencimento</th><th class="text-right">Valor</th><th>Dt. {{ $receber ? 'receb.' : 'pagto.' }}</th><th class="text-right">Vl. {{ $receber ? 'recebido' : 'pago' }}</th><th>{{ $receber ? 'Receb.?' : 'Pago?' }}</th></tr></thead>
                <tbody>
                @foreach ($linhas as $l)
                    <tr @class(['border-b border-linha', 'font-semibold bg-[#f6f7f9]' => $l['conta']->is($conta), 'text-suave line-through' => in_array($l['conta']->status, ['cancelada', 'estornada'], true)])>
                        <td>{{ $l['conta']->id }}</td>
                        <td>{{ $l['parcela'] }}</td>
                        <td>{{ $l['descricao'] }}</td>
                        <td>{{ $l['conta']->vencimento->format('d/m/Y') }}</td>
                        <td class="text-right">{{ Dinheiro::formatar($l['conta']->valor_centavos) }}</td>
                        <td>{{ $l['quitada'] && $l['quitada_em'] ? $l['quitada_em']->format('d/m/Y') : '' }}</td>
                        <td class="text-right">{{ $l['quitada'] ? Dinheiro::formatar($l['conta']->valor_centavos) : '' }}</td>
                        <td>{{ $l['quitada'] ? 'Sim' : 'Não' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="flex justify-end gap-6 border-t-2 border-asfalto px-2 py-1.5 text-[13px]">
                <div>Total {{ $receber ? 'a receber' : 'a pagar' }}: <strong>{{ Dinheiro::formatar($totalAberto) }}</strong></div>
                <div>{{ $receber ? 'Recebido' : 'Pago' }}: <strong>{{ Dinheiro::formatar($totalQuitado) }}</strong></div>
            </div>
        </section>
        <p class="mt-4 text-[10px] text-suave">Emitido em {{ now()->format('d/m/Y H:i') }} por {{ auth()->user()->name }}.</p>
    </main>
</body>
</html>
