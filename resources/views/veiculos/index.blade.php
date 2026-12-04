<x-app titulo="Veículos">
    <x-titulo titulo="Veículos" icone="M5 16h14l-1.5-5.5A2 2 0 0 0 15.6 9H8.4a2 2 0 0 0-1.9 1.5zM7 16v2M17 16v2M7.5 13h.01M16.5 13h.01">
        @can('veiculos.editar')
            <a href="{{ route('exportar.cadastro', 'veiculos') }}" class="btn">Exportar</a>
            <a href="{{ route('recepcao') }}" class="btn">Buscar pela placa</a>
            <a href="{{ route('veiculos.create') }}" class="btn-primario">+ Novo veículo</a>
        @endcan
    </x-titulo>

    <form class="card mb-4 flex flex-wrap gap-2 p-4" role="search">
        <label class="sr-only" for="busca">Buscar veículo</label>
        <input id="busca" name="busca" value="{{ $busca }}" class="input max-w-md" placeholder="Placa, modelo, marca ou nome do dono">
        <button class="btn">Buscar</button>
        @if ($busca)<a href="{{ route('veiculos.index') }}" class="btn">Limpar</a>@endif
    </form>

    <div class="card overflow-x-auto">
        <table class="tabela">
            <thead><tr><th>Placa</th><th>Veículo</th><th class="hidden md:table-cell">Dono</th><th class="text-right">Km</th></tr></thead>
            <tbody>
            @forelse ($veiculos as $v)
                <tr>
                    <td class="w-32"><a href="{{ route('veiculos.show', $v) }}"><x-placa :placa="$v->placa" /></a></td>
                    <td><a class="font-semibold hover:underline" href="{{ route('veiculos.show', $v) }}">{{ $v->descricao() ?: 'Modelo não informado' }}</a><div class="text-sm text-suave md:hidden">{{ $v->cliente?->nome }}</div></td>
                    <td class="hidden md:table-cell">{{ $v->cliente?->nome ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right">{{ $v->km_atual ? number_format($v->km_atual, 0, ',', '.') : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-10 text-center text-suave">
                    @if ($busca) Nenhum veículo encontrado para “{{ $busca }}”. @else Nenhum veículo cadastrado ainda. @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $veiculos->links() }}
    </div>
</x-app>
