@props(['titulo', 'texto' => null, 'icone' => 'M21 21l-4.3-4.3M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14z'])
{{-- Tela vazia com desenho e, no slot, o botão para começar. --}}
<div class="flex flex-col items-center px-6 py-12 text-center">
    <div class="relative mb-4">
        <span class="absolute inset-0 -m-3 rounded-full border-2 border-dashed border-[#cbd5e1]"></span>
        <span class="relative inline-flex h-16 w-16 items-center justify-center rounded-full bg-gradient-to-br from-marca-claro to-white text-marca shadow-sm">
            <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone }}"/></svg>
        </span>
        <span class="absolute -right-2 -top-1 h-3 w-3 rounded-full bg-sinal"></span>
    </div>
    <p class="text-lg font-semibold">{{ $titulo }}</p>
    @if ($texto)<p class="mt-1 max-w-md text-suave">{{ $texto }}</p>@endif
    @if (trim($slot) !== '')<div class="mt-4 flex flex-wrap justify-center gap-2">{{ $slot }}</div>@endif
</div>
