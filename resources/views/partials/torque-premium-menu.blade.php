@php
    $todos = collect($menu)->flatMap(fn ($itens) => $itens)->keyBy(0);
    $grupos = [
        'Vendas' => ['Pessoa' => ['clientes.index'], 'Operações' => ['recepcao','os.index','servicos.index'], 'Agenda' => ['agenda.index'], 'Cadastros' => ['veiculos.index','mobilidade.index'], 'Fiscal' => ['notas.index']],
        'Estoque' => ['Cadastros' => ['produtos.index','fornecedores.index'], 'Operações' => ['balancos.index','pedidos-compra.index','compras.index'], 'Análise' => ['estoque.analise']],
        'Financeiro' => ['Operações' => ['caixa.index','receber.index','pagar.index'], 'Cadastros' => ['bancos.index','pix.index','formas.index'], 'Relatórios' => ['cronograma.index','fluxo.index']],
        'Funcionários' => ['Equipe' => ['usuarios.index','comissoes.index']],
        'Marketing' => ['Relacionamento' => ['pos-venda.index','whatsapp.index']],
        'Resultados' => ['Relatórios' => ['relatorio.index','dre.index','relatorios.index']],
        'Ajustes' => ['Configurações' => ['tema', 'empresa.edit','cnh.integracoes.index','mensalidade.index']],
    ];
    $usadas = collect($grupos)->flatMap(fn ($g) => collect($g)->flatten())->all();
    $grupos['Ajustes']['Outros acessos'] = $todos->keys()->reject(fn ($r) => in_array($r, $usadas) || $r === 'painel')->all();
@endphp
<header class="tc-header hidden lg:flex">
    <a href="{{ route('painel') }}" class="tc-brand" aria-label="{{ config('oficina.nome') }} — início"><img src="/sistema/marca-branco.svg" width="150" height="43" alt="{{ config('oficina.nome') }}"></a>
    <nav class="tc-nav" aria-label="Menu principal">
        <a href="{{ route('painel') }}">Visão Geral</a>
        @foreach ($grupos as $grupo => $colunas)
            @php $colunas = collect($colunas)->map(fn ($rotas) => $visiveisMenu(collect($rotas)->map(fn ($r) => $todos->get($r))->filter()->all()))->filter(fn ($c) => $c->isNotEmpty()); @endphp
            @continue($colunas->isEmpty())
            <details name="tc-menu" class="tc-dropdown">
                <summary>{{ $grupo }}</summary>
                <div class="tc-mega">
                    @foreach ($colunas as $nome => $itens)
                        <section><h2>{{ $nome }}</h2>
                        @foreach ($itens as $item)
                            <a href="{{ route($item[0]) }}" @if($ativoEm($item)) aria-current="page" @endif>{{ $item[1] }}</a>
                        @endforeach
                        </section>
                    @endforeach
                </div>
            </details>
        @endforeach
    </nav>
    @if (auth()->user()->can('veiculos.ver') || auth()->user()->can('clientes.ver'))
        <form action="{{ route('buscar') }}" method="get" role="search"><input name="q" type="search" value="{{ request()->routeIs('buscar') ? request('q') : '' }}" placeholder="Buscar placa, cliente ou OS" aria-label="Buscar placa ou nome" data-busca-geral></form>
    @endif
    <a href="{{ route('tema') }}" class="tc-tema" title="Trocar o tema da tela">Tema</a>
    @can('os.editar')<a href="{{ route('recepcao') }}" class="tc-receber">Receber carro</a>@endcan
    <details name="tc-menu" class="tc-dropdown tc-account"><summary>{{ auth()->user()->empresa->nome_fantasia }}</summary><div class="tc-mega">
        <section><h2>Conta</h2><a href="{{ route('tutorial') }}">Ajuda</a><a href="{{ route('senha') }}">Senha</a><a href="{{ route('seguranca') }}">Segurança</a><a href="{{ route('tema') }}">Tema da tela</a>
        @if(config('oficina.webmail') && auth()->user()->can('clientes.editar'))<a href="{{ config('oficina.webmail') }}" target="_blank" rel="noopener">E-mail da oficina</a>@endif
        <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sair</button></form></section>
        @if(count($areasUsuario)>1)<section><h2>Área</h2><form method="post" action="{{ route('area.trocar') }}">@csrf @foreach($areasUsuario as $a)<button name="area" value="{{ $a }}">{{ \App\Support\Area::ROTULOS[$a] }}</button>@endforeach</form></section>@endif
        @can('os.editar')<section><h2>Balcão</h2><form method="post" action="{{ route('os.balcao') }}">@csrf<button>Venda balcão</button></form><a href="{{ route('recepcao') }}">Receber carro</a></section>@endcan
    </div></details>
</header>
