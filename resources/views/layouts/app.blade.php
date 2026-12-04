<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $titulo ?? config('oficina.nome') }} · {{ auth()->user()->empresa->nome_fantasia }}</title>
    <link rel="icon" href="/sistema/favicon.svg" type="image/svg+xml">
    @include('partials.pwa')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
@php
    // [rota, rótulo, ícone, permissão, módulo opcional, outras rotas que acendem o item]. Grupos ficam recolhidos fora do item ativo.
    $areaAtual = \App\Support\Area::atual() ?? 'oficina';
    $areasUsuario = \App\Support\Area::disponiveis(auth()->user());
    $iconeCarro = 'M5 16h14l-1.5-5.5A2 2 0 0 0 15.6 9H8.4a2 2 0 0 0-1.9 1.5zM7 16v2M17 16v2M7.5 13h.01M16.5 13h.01';
    $dinheiro = [
        ['caixa.index', 'Caixa', 'M3 7h18v12H3zM3 11h18M7 15h3', 'caixa.operar', null],
        ['receber.index', 'Contas a receber', 'M12 3v18M17 8l-5-5-5 5', 'financeiro.ver', null],
        ['pagar.index', 'Contas a pagar', 'M12 21V3M7 16l5 5 5-5', 'financeiro.ver', null],
        ['relatorio.index', 'Resumo do mês', 'M4 20V10M10 20V4M16 20v-7M22 20H2', 'financeiro.ver', null],
        ['dre.index', 'Resultado (DRE)', 'M4 20V10M10 20V4M16 20v-7M22 20H2', 'financeiro.ver', null],
        ['fluxo.index', 'Fluxo de caixa', 'M3 17l6-6 4 4 8-8M14 7h7v7', 'financeiro.ver', null],
        ['relatorios.index', 'Relatórios', 'M6 9V3h12v6M6 18H4a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1h-2M6 14h12v7H6z', 'financeiro.ver', null, 'relatorios.*'],
        ['bancos.index', 'Bancos', 'M3 9l9-5 9 5M4 20h16M6 10v7M12 10v7M18 10v7', 'financeiro.ver', 'bancos'],
        ['pix.index', 'Pix', 'M12 3l9 9-9 9-9-9zM8 12h8', 'financeiro.ver', 'bancos'],
    ];
    $ajustes = [
        ['empresa.edit', 'Empresa e módulos', 'M4 21V5l8-2 8 2v16M9 21v-4h6v4M8 9h.01M12 9h.01M16 9h.01M8 13h.01M12 13h.01M16 13h.01', 'empresa.configurar', null],
        ['formas.index', 'Formas de pagamento', 'M3 7h18v12H3zM3 11h18M7 15h4', 'empresa.configurar', null],
        ['usuarios.index', 'Usuários', 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20c0-3 3-5 6-5s6 2 6 5M17 11a3 3 0 0 0 0-6M21 20c0-2-1.5-4-4-4.7', 'usuarios.gerenciar', null],
        ['cnh.integracoes.index', 'Integrações de CNH', 'M8 12h8M10 8l2-2a4 4 0 0 1 6 6l-2 2M14 16l-2 2a4 4 0 0 1-6-6l2-2', 'empresa.configurar', 'condutores'],
        ...(\App\Services\SoftMax\Mensalidade::podeVer(auth()->user()) ? [['mensalidade.index', 'Mensalidade do sistema', 'M3 7h18v12H3zM3 11h18M7 15h3M16 15h2', 'empresa.configurar', null]] : []),
    ];
    $menu = $areaAtual === 'locadora' ? [
        null => [
            ['locadora.painel', 'Início', 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z', 'locacao.ver', null],
            ['locacao.index', 'Contratos', 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 12h6M9 16h4', 'locacao.ver', null],
            ['locadora.frota.index', 'Frota', $iconeCarro, 'locacao.ver', null],
            ['locadora.multas.index', 'Multas', 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z', 'locacao.ver', null],
            ['clientes.index', 'Clientes', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21c0-4 4-6 8-6s8 2 8 6', 'clientes.ver', null],
            ['mobilidade.index', 'Condutores e CNH', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM9 21l3-3 3 3M12 18v-3', 'mobilidade.ver', 'condutores', 'cnh.index'],
            ['mobilidade.documentos', 'Modelos de contrato', 'M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M8 13h8M8 17h5', 'locacao.editar', null],
        ],
        'Dinheiro da locadora' => $dinheiro,
        'Ajustes' => $ajustes,
    ] : [
        null => [
            ['painel', 'Início', 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z', null, null],
            ['recepcao', 'Recepção', 'M4 7h16M4 12h16M4 17h10', 'veiculos.ver', null],
            ['os.index', 'Ordens de serviço', 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 12h6M9 16h4', 'os.ver', null],
            ['agenda.index', 'Agenda', 'M7 3v4M17 3v4M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z', 'agenda.ver', null, 'lembretes*'],
            ['pos-venda.index', 'Pós-venda', 'M20 6L9 17l-5-5', 'agenda.ver', null],
            ['whatsapp.index', 'WhatsApp', 'M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12zM9 9.5c0 3 2.5 5.5 5.5 5.5l1.2-1.4-2-1-.8.8a4 4 0 0 1-2.3-2.3l.8-.8-1-2z', 'agenda.editar', null],
            ['clientes.index', 'Clientes', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21c0-4 4-6 8-6s8 2 8 6', 'clientes.ver', null],
            ['veiculos.index', 'Veículos', 'M5 16h14l-1.5-5.5A2 2 0 0 0 15.6 9H8.4a2 2 0 0 0-1.9 1.5zM7 16v2M17 16v2M7.5 13h.01M16.5 13h.01', 'veiculos.ver', null],
        ],
        'Estoque' => [
            ['produtos.index', 'Produtos', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8', 'estoque.ver', null],
            ['balancos.index', 'Balanço de estoque', 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9', 'estoque.ver', null],
            ['estoque.analise', 'Análise e sugestão de compra', 'M4 20V10M10 20V4M16 20v-7M22 20H2', 'estoque.ver', null],
            ['pedidos-compra.index', 'Pedidos de compra', 'M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0', 'estoque.ver', null, 'pedidos-compra.*'],
            ['compras.index', 'Notas de compra', 'M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M8 13h8M8 17h5', 'estoque.ver', null],
            ['fornecedores.index', 'Fornecedores', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z', 'estoque.ver', null],
            ['servicos.index', 'Catálogo de serviços', 'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18v3h3l6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z', 'os.ver', null],
        ],
        'Dinheiro' => [
            ...$dinheiro,
            ['comissoes.index', 'Comissões', 'M19 5L5 19M6.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM17.5 20a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'comissoes.ver', 'comissoes'],
            ['notas.index', 'Notas fiscais', 'M6 2h9l5 5v15H6zM14 2v6h6M9 13h6M9 17h6M9 9h2', 'notas.emitir', 'fiscal'],
        ],
        'Retirada' => [
            ['mobilidade.index', 'Condutores e retirada', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM9 21l3-3 3 3M12 18v-3', 'mobilidade.ver', 'condutores'],
        ],
        'Ajustes' => $ajustes,
    ];
@endphp
<div class="lg:flex">
    {{-- No celular/tablet: menu lateral que abre pelo ☰. No computador: barra de cima (abaixo). --}}
    <aside class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-asfalto text-[#c5ced6] transition-transform lg:hidden [.menu-aberto_&]:translate-x-0" aria-label="Menu principal">
        <div class="shrink-0 border-b border-asfalto-2 px-5 pb-4 pt-5">
            <a href="{{ route('painel') }}" class="block w-fit" aria-label="{{ config('oficina.nome') }} — início">
                <img src="/sistema/marca-branco.svg" width="176" height="50" alt="{{ config('oficina.nome') }}" class="h-auto w-[176px]">
            </a>
            <div class="mt-2.5 max-w-[176px] truncate text-[11px] font-semibold uppercase tracking-[0.14em] text-[#8d9aa6]">{{ $areaAtual === 'locadora' ? 'Locadora' : 'Oficina' }} · {{ config('oficina.endereco.cidade') }}</div>
        </div>
        @if (auth()->user()->can('veiculos.ver') || auth()->user()->can('clientes.ver'))
            <form method="get" action="{{ route('buscar') }}" class="mx-3 mt-3" role="search">
                <input type="search" name="q" value="{{ request()->routeIs('buscar') ? request('q') : '' }}" placeholder="Placa, nome ou nº da OS" aria-label="Buscar placa, cliente ou OS" class="w-full rounded-md border border-asfalto-2 bg-asfalto-2 px-3 py-2 text-sm text-white placeholder:text-[#8d9aa6] focus:border-marca focus:outline-none">
            </form>
        @endif
        @if (count($areasUsuario) > 1)
            <form method="post" action="{{ route('area.trocar') }}" class="mx-3 mt-3 grid grid-cols-2 gap-1 rounded-lg bg-asfalto-2 p-1" aria-label="Área do sistema">
                @csrf
                @foreach ($areasUsuario as $a)
                    <button name="area" value="{{ $a }}" @class(['rounded-md px-2 py-1.5 text-sm font-semibold', 'bg-marca text-white' => $a === $areaAtual, 'text-[#c5ced6] hover:text-white' => $a !== $areaAtual]) @if($a === $areaAtual) aria-pressed="true" @endif>{{ \App\Support\Area::ROTULOS[$a] }}</button>
                @endforeach
            </form>
        @endif
        <nav class="min-h-0 flex-1 overflow-y-auto p-3">
            @foreach ($menu as $grupo => $itens)
                @php
                    $empresaMenu = auth()->user()->empresa;
                    $visiveis = collect($itens)->filter(fn ($i) => (! $i[3] || auth()->user()->can($i[3])) && (! ($i[4] ?? null) || $empresaMenu?->temModulo($i[4])));
                    $ativoEm = fn ($i) => request()->routeIs(str_replace('.index', '', $i[0]).'*') || request()->routeIs($i[0]) || (($i[5] ?? null) && request()->routeIs($i[5]));
                    $grupoAtivo = $visiveis->contains(fn ($i) => $ativoEm($i));
                @endphp
                @continue($visiveis->isEmpty())
                @if ($grupo)<details class="group/menu mt-2" @if ($grupoAtivo) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-md px-3 py-2 text-xs font-semibold uppercase tracking-wide text-[#8d9aa6] hover:text-white">{{ $grupo }}<svg class="h-4 w-4 transition-transform group-open/menu:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></summary>
                @endif
                @foreach ($visiveis as $item)
                    @php [$rota, $rotulo, $icone] = $item; $ativo = $ativoEm($item); @endphp
                    <a href="{{ route($rota) }}" @class([
                        'relative mb-0.5 flex items-center gap-3 rounded-md px-3 py-2 text-[15px] font-medium hover:bg-asfalto-2 hover:text-white',
                        'bg-marca text-white hover:bg-marca before:absolute before:left-0 before:top-2 before:bottom-2 before:w-1 before:rounded-r before:bg-sinal' => $ativo,
                    ]) @if($ativo) aria-current="page" @endif>
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone }}"/></svg>
                        {{ $rotulo }}
                    </a>
                @endforeach
                @if ($grupo)</details>@endif
            @endforeach
        </nav>
        <div class="shrink-0 border-t border-asfalto-2 p-4 text-sm">
            <div class="truncate font-semibold text-white">{{ auth()->user()->name }}</div>
            <div class="text-xs text-[#8d9aa6]">{{ auth()->user()->perfil->rotulo() }}</div>
            @if (config('oficina.webmail') && auth()->user()->can('clientes.editar'))
                <a href="{{ config('oficina.webmail') }}" target="_blank" rel="noopener" class="mt-3 flex items-center gap-2 rounded-md border border-asfalto-2 px-3 py-2 hover:border-[#8d9aa6] hover:text-white">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 6h18v12H3zM3 7l9 6 9-6"/></svg>
                    E-mail da oficina
                </a>
            @endif
            <div class="mt-3 flex gap-4">
                <a href="{{ route('tutorial') }}" class="hover:text-white">Ajuda</a>
                <a href="{{ route('senha') }}" class="hover:text-white">Senha</a>
                <a href="{{ route('seguranca') }}" class="hover:text-white">Segurança</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="hover:text-white">Sair</button></form>
            </div>
        </div>
    </aside>
    <div class="fixed inset-0 z-30 hidden bg-black/40 [.menu-aberto_&]:block lg:hidden" data-menu-abrir></div>

    <div class="min-w-0 flex-1">
        @php
            // Barra de cima (computador), como no sistema antigo: menus com submenus, busca à direita.
            $empresaTopo = auth()->user()->empresa;
            $visiveisTopo = fn ($itens) => collect($itens)->filter(fn ($i) => (! $i[3] || auth()->user()->can($i[3])) && (! ($i[4] ?? null) || $empresaTopo?->temModulo($i[4])));
            $ativoTopo = fn ($i) => request()->routeIs(str_replace('.index', '', $i[0]).'*') || request()->routeIs($i[0]) || (($i[5] ?? null) && request()->routeIs($i[5]));
            $principais = $visiveisTopo($menu[null] ?? $menu[''] ?? []);
            $inicioTopo = $principais->first();
            $gruposTopo = collect([$areaAtual === 'locadora' ? 'Locadora' : 'Atendimento' => $principais->slice(1)])
                ->merge(collect($menu)->except(['', 'Ajustes'])->mapWithKeys(fn ($itens, $g) => [($g === 'Dinheiro' ? 'Financeiro' : $g) => $visiveisTopo($itens)]))
                ->filter(fn ($itens) => $itens->isNotEmpty());
            $ajustesTopo = $visiveisTopo($menu['Ajustes'] ?? []);
        @endphp
        <header class="sticky top-0 z-30 hidden h-14 items-center gap-1 border-b-[3px] border-sinal bg-gradient-to-r from-asfalto via-marca-2 to-marca px-4 text-[15px] text-white shadow-md lg:flex" data-menu-topo>
            <a href="{{ route($areaAtual === 'locadora' ? 'locadora.painel' : 'painel') }}" class="mr-3 shrink-0" aria-label="{{ config('oficina.nome') }} — início">
                <img src="/sistema/marca-branco.svg" width="132" height="38" alt="{{ config('oficina.nome') }}" class="h-9 w-auto">
            </a>
            @if ($inicioTopo)
                <a href="{{ route($inicioTopo[0]) }}" @class(['rounded px-3 py-1.5 font-medium hover:bg-white/15', 'bg-white/20' => $ativoTopo($inicioTopo)])>Visão geral</a>
            @endif
            @foreach ($gruposTopo as $grupo => $itens)
                @php $ativoGrupo = $itens->contains(fn ($i) => $ativoTopo($i)); @endphp
                <div class="group relative">
                    <button type="button" @class(['flex items-center gap-1 rounded px-3 py-1.5 font-medium hover:bg-white/15', 'bg-white/20' => $ativoGrupo]) aria-haspopup="true">
                        {{ $grupo }}<svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div class="invisible absolute left-0 top-full z-40 min-w-56 pt-1 opacity-0 group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                        <div class="rounded-md border border-linha bg-white py-1 text-texto shadow-lg">
                            @foreach ($itens as $item)
                                <a href="{{ route($item[0]) }}" @class(['flex items-center gap-2.5 px-3 py-2 text-[15px] hover:bg-marca-claro', 'font-semibold text-marca' => $ativoTopo($item)])>
                                    <svg class="h-4 w-4 shrink-0 text-suave" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item[2] }}"/></svg>{{ $item[1] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="ml-auto flex items-center gap-2">
                @if (auth()->user()->can('veiculos.ver') || auth()->user()->can('clientes.ver'))
                    <form method="get" action="{{ route('buscar') }}" role="search">
                        <input type="search" name="q" value="{{ request()->routeIs('buscar') ? request('q') : '' }}" placeholder="Digite placa ou nome" aria-label="Buscar placa, cliente ou OS" class="w-52 rounded border-0 bg-white px-3 py-1.5 text-sm text-texto placeholder:text-suave focus:outline-2 focus:outline-sinal xl:w-64">
                    </form>
                @endif
                @if (count($areasUsuario) > 1)
                    <form method="post" action="{{ route('area.trocar') }}" class="flex rounded bg-white/15 p-0.5 text-sm" aria-label="Área do sistema">
                        @csrf
                        @foreach ($areasUsuario as $a)
                            <button name="area" value="{{ $a }}" @class(['rounded px-2 py-1 font-semibold', 'bg-white text-marca' => $a === $areaAtual]) @if($a === $areaAtual) aria-pressed="true" @endif>{{ \App\Support\Area::ROTULOS[$a] }}</button>
                        @endforeach
                    </form>
                @endif
                @if ($areaAtual === 'locadora')
                    @can('locacao.editar')<a href="{{ route('locacao.novo') }}" class="btn-sinal btn-sm">Novo contrato</a>@endcan
                @else
                    @can('os.editar')<a href="{{ route('recepcao') }}" class="btn-sinal btn-sm">Recepção</a>@endcan
                @endif
                <div class="group relative">
                    <button type="button" class="flex items-center gap-1 rounded px-2 py-1.5 text-sm font-semibold hover:bg-white/15" aria-haspopup="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                        <span class="max-w-32 truncate">{{ explode(' ', auth()->user()->name)[0] }}</span>
                    </button>
                    <div class="invisible absolute right-0 top-full z-40 min-w-60 pt-1 opacity-0 group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                        <div class="rounded-md border border-linha bg-white py-1 text-[15px] text-texto shadow-lg">
                            <div class="border-b border-linha px-3 py-2"><div class="truncate font-semibold">{{ auth()->user()->name }}</div><div class="text-xs text-suave">{{ auth()->user()->perfil->rotulo() }}</div></div>
                            @foreach ($ajustesTopo as $item)
                                <a href="{{ route($item[0]) }}" class="block px-3 py-2 hover:bg-marca-claro">{{ $item[1] }}</a>
                            @endforeach
                            @if (config('oficina.webmail') && auth()->user()->can('clientes.editar'))
                                <a href="{{ config('oficina.webmail') }}" target="_blank" rel="noopener" class="block px-3 py-2 hover:bg-marca-claro">E-mail da oficina</a>
                            @endif
                            <a href="{{ route('tutorial') }}" class="block px-3 py-2 hover:bg-marca-claro">Ajuda</a>
                            <a href="{{ route('senha') }}" class="block px-3 py-2 hover:bg-marca-claro">Senha</a>
                            <a href="{{ route('seguranca') }}" class="block px-3 py-2 hover:bg-marca-claro">Segurança</a>
                            <form method="post" action="{{ route('logout') }}" class="border-t border-linha">@csrf<button class="block w-full px-3 py-2 text-left hover:bg-marca-claro">Sair</button></form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-linha bg-white px-4 lg:hidden">
            <button class="rounded-md p-2 hover:bg-fundo" data-menu-abrir aria-label="Abrir menu">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <img src="/sistema/marca-cor.svg" alt="{{ config('oficina.nome') }}" class="h-8 w-auto text-asfalto">
            @if ($areaAtual === 'locadora') <span class="text-sm font-normal text-suave">Locadora</span>@endif
            @if (auth()->user()->can('veiculos.ver') || auth()->user()->can('clientes.ver'))
                <a href="{{ route('buscar') }}" class="ml-auto rounded-md p-2 hover:bg-fundo" aria-label="Buscar"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></a>
            @endif
            @if ($areaAtual === 'locadora')
                @can('locacao.editar')<a href="{{ route('locacao.novo') }}" class="btn-sinal btn-sm ml-auto">Novo contrato</a>@endcan
            @else
                @can('os.editar')<a href="{{ route('recepcao') }}" class="btn-sinal btn-sm">Recepção</a>@endcan
            @endif
        </header>
        <main class="mx-auto max-w-[1400px] px-4 py-6 lg:px-6 lg:py-5">
            @include('partials.mensalidade')
            @include('partials.flash')
            @isset($slot)
                {{ $slot }}
            @else
                @yield('content')
            @endisset
        </main>
    </div>
</div>
</body>
</html>
