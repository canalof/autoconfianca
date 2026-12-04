<x-app titulo="Relatórios">
    @php
        $hoje = today()->toDateString();
        $inicioMes = today()->startOfMonth()->toDateString();
        $lista = [
            'fechamento' => ['Conferir o dia: o que entrou por forma de pagamento, OS entregues, lançamentos a prazo e contas pagas.', $hoje, $hoje],
            'os' => ['Lista de OS por data de abertura, entrega ou previsão. Pode filtrar só as abertas e por cliente.', $inicioMes, $hoje],
            'pagamentos' => ['OS entregues no período e como cada uma foi paga, com o total por forma de pagamento.', $inicioMes, $hoje],
            'grupos' => ['Peças vendidas por grupo e por marca, e serviços feitos, nas OS entregues no período.', $inicioMes, $hoje],
            'participacao' => ['Quanto cada pessoa fez nas OS fechadas no período, como mecânico (serviços e peças) e como consultor, com a comissão pelos percentuais do usuário.', $inicioMes, $hoje],
        ];
    @endphp
    <div class="mb-4">
        <h1 class="text-xl">Relatórios</h1>
        <p class="text-sm text-suave">Escolha o período e clique em Imprimir (dá para salvar em PDF na janela de impressão) ou em Baixar Excel.</p>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
        @foreach (\App\Http\Controllers\RelatoriosOficinaController::TIPOS as $tipo => [$nome, $perm])
            @can($perm)
                <form method="get" action="{{ route('relatorios.show', $tipo) }}" target="_blank" class="card card-corpo space-y-3">
                    <div>
                        <h2 class="font-semibold">{{ $nome }}</h2>
                        <p class="text-sm text-suave">{{ $lista[$tipo][0] }}</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="text-sm">De<input type="date" name="de" value="{{ $lista[$tipo][1] }}" class="input mt-1 block py-1.5"></label>
                        <label class="text-sm">Até<input type="date" name="ate" value="{{ $lista[$tipo][2] }}" class="input mt-1 block py-1.5"></label>
                        @if ($tipo === 'os')
                            <label class="text-sm">Data de<select name="data" class="input mt-1 block py-1.5"><option value="created_at">Abertura</option><option value="entregue_em">Entrega</option><option value="previsao_entrega">Previsão</option></select></label>
                            <label class="text-sm">Cliente<input name="cliente" class="input mt-1 block py-1.5" placeholder="Nome"></label>
                            <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="abertas" value="1"> Só abertas</label>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <button class="btn-primario">Imprimir</button>
                        <button name="formato" value="excel" class="btn">Baixar Excel</button>
                    </div>
                </form>
            @endcan
        @endforeach
    </div>
</x-app>
