<x-app titulo="Clientes">
    <x-titulo titulo="Clientes" :sub="number_format($clientes->total(), 0, ',', '.').' '.($clientes->total() === 1 ? 'cliente' : 'clientes').($clientes->total() === 1 ? ($busca ? ' encontrado' : ' cadastrado') : ($busca ? ' encontrados' : ' cadastrados'))" icone="M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21c0-4 4-6 8-6s8 2 8 6">
        @can('clientes.editar')<a href="{{ route('importar', 'clientes') }}" class="btn">Importar</a>@endcan
        @can('clientes.editar')<a href="{{ route('exportar.cadastro', 'clientes') }}" class="btn">Exportar</a>@endcan
        @can('clientes.editar')<a href="{{ route('clientes.create') }}" class="btn-primario">+ Novo cliente</a>@endcan
    </x-titulo>

    <form class="card mb-4 flex flex-wrap gap-2 p-4" role="search">
        <label class="sr-only" for="busca">Buscar cliente</label>
        <input id="busca" name="busca" value="{{ $busca }}" class="input max-w-md" placeholder="Nome, CPF/CNPJ, telefone ou e-mail">
        <button class="btn">Buscar</button>
        @if ($busca)<a href="{{ route('clientes.index') }}" class="btn">Limpar</a>@endif
    </form>

    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th>Cliente</th><th class="hidden md:table-cell">CPF/CNPJ</th><th>Telefone</th><th class="hidden sm:table-cell">Cidade</th><th class="text-center">Carros</th><th class="text-right">Ações</th></tr></thead>
            <tbody>
            @php
                $cores = ['bg-marca-claro text-marca', 'bg-[#e6f4ec] text-ok', 'bg-[#fff3d6] text-[#a35d00]', 'bg-[#f1ecfb] text-[#6b3fc4]', 'bg-[#fcecea] text-erro', 'bg-[#e5f3f6] text-[#0b6b80]'];
            @endphp
            @forelse ($clientes as $c)
                @php
                    $partes = preg_split('/\s+/', trim($c->nome));
                    $iniciais = mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
                    $fone = $c->whatsapp ?: $c->telefone;
                    $zap = preg_replace('/\D/', '', (string) $fone);
                    $zap = strlen($zap) >= 10 ? (strlen($zap) <= 11 ? '55'.$zap : $zap) : null;
                @endphp
                <tr>
                    <td>
                        <a class="flex items-center gap-3" href="{{ route('clientes.show', $c) }}">
                            <span class="avatar {{ $cores[$c->id % count($cores)] }}">{{ $iniciais }}</span>
                            <span class="min-w-0"><span class="block truncate font-semibold hover:underline">{{ $c->nome }}</span>@if ($c->email)<span class="block truncate text-xs text-suave">{{ $c->email }}</span>@endif</span>
                        </a>
                    </td>
                    <td class="hidden whitespace-nowrap text-suave md:table-cell">{{ $c->documentoFormatado() }}</td>
                    <td class="whitespace-nowrap">{{ $fone ? \App\Support\Telefone::formatar($fone) : '—' }}</td>
                    <td class="hidden text-suave sm:table-cell">{{ $c->cidade }}</td>
                    <td class="text-center">@if ($c->veiculos_count)<span class="inline-flex min-w-7 items-center justify-center gap-1 rounded-full bg-marca-claro px-2 py-0.5 text-xs font-bold text-marca">{{ $c->veiculos_count }}</span>@else<span class="text-suave">—</span>@endif</td>
                    <td>
                        <div class="flex justify-end gap-1">
                            @if ($zap)<a href="https://wa.me/{{ $zap }}" target="_blank" rel="noopener" class="acao-icone hover:border-ok hover:text-ok" title="WhatsApp" aria-label="WhatsApp de {{ $c->nome }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12z"/></svg></a>@endif
                            <a href="{{ route('clientes.show', $c) }}" class="acao-icone" title="Ver ficha" aria-label="Ver ficha de {{ $c->nome }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></a>
                            @can('clientes.editar')<a href="{{ route('clientes.edit', $c) }}" class="acao-icone" title="Editar" aria-label="Editar cliente {{ $c->nome }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>@endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">
                    @if ($busca)
                        <x-vazio :titulo="'Nenhum cliente encontrado para “'.$busca.'”'" texto="Confira a grafia ou busque pelo telefone ou CPF."><a href="{{ route('clientes.index') }}" class="btn">Limpar busca</a></x-vazio>
                    @else
                        <x-vazio titulo="Nenhum cliente ainda" texto="Cadastre o primeiro cliente ou importe a lista do sistema antigo." icone="M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21c0-4 4-6 8-6s8 2 8 6">@can('clientes.editar')<a href="{{ route('clientes.create') }}" class="btn-primario">Cadastrar o primeiro</a>@endcan</x-vazio>
                    @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $clientes->links() }}
    </div>
</x-app>
