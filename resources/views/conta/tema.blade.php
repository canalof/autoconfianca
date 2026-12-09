@php use App\Models\User; $atual = auth()->user()->temaTela(); @endphp
<x-app titulo="Tema da tela">
    <x-titulo titulo="Tema da tela" sub="Só muda a aparência no computador. As telas, os botões e as regras continuam os mesmos." icone="M12 3a9 9 0 1 0 9 9c0-1.7-1.3-3-3-3h-1.5a1.5 1.5 0 0 1 0-3H18a3 3 0 0 0 0-6z" cor="bg-[#eff6ff] text-[#2563eb]" />

    <form method="post" action="{{ route('tema.salvar') }}" class="grid gap-4 md:grid-cols-3">
        @csrf
        @foreach ([
            'padrao' => ['Menu na lateral, escuro. É o visual de hoje.', 'bg-asfalto', 'bg-[#f1f4f9]'],
            'classico' => ['Menu azul em cima com submenus, tabelas e quadros como no sistema antigo (Oficina Inteligente).', 'bg-[#2188bf]', 'bg-[#f5f2ed]'],
            'premium' => ['Menu em cima, azul-marinho, com visual moderno e o Início em quadros.', 'bg-[#142a43]', 'bg-[#f2f5f9]'],
        ] as $tema => [$texto, $corMenu, $corFundo])
            <label @class(['card card-corpo cursor-pointer space-y-3 border-2 transition', 'border-marca' => $atual === $tema, 'border-transparent hover:border-linha' => $atual !== $tema])>
                <div class="flex h-24 overflow-hidden rounded-lg border border-linha {{ $corFundo }}" aria-hidden="true">
                    @if ($tema === 'padrao')
                        <div class="w-1/4 {{ $corMenu }}"></div><div class="flex-1 p-2"><div class="h-3 w-2/3 rounded bg-white"></div><div class="mt-2 grid grid-cols-3 gap-1"><div class="h-8 rounded bg-white"></div><div class="h-8 rounded bg-white"></div><div class="h-8 rounded bg-white"></div></div></div>
                    @else
                        <div class="flex w-full flex-col"><div class="h-5 {{ $corMenu }}"></div><div class="grid flex-1 grid-cols-3 gap-1 p-2"><div class="rounded bg-white"></div><div class="rounded bg-white"></div><div class="rounded bg-white"></div></div></div>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <input type="radio" name="tema" value="{{ $tema }}" class="h-4 w-4 accent-marca" @checked($atual === $tema)>
                    <span class="font-semibold">{{ User::TEMAS[$tema] }}</span>
                </div>
                <p class="text-sm text-suave">{{ $texto }}</p>
            </label>
        @endforeach
        <div class="md:col-span-3"><button class="btn-primario">Usar este tema</button></div>
    </form>
    <p class="mt-4 text-sm text-suave">Cada pessoa escolhe o seu. No celular e na área Locadora o menu continua na lateral.</p>
</x-app>
