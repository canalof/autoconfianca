@props(['titulo', 'sub' => null, 'icone' => null, 'cor' => 'bg-marca-claro text-marca'])
{{-- Título de página com ícone em círculo e uma linha de resumo. Botões entram no slot. --}}
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-3">
        @if ($icone)
            <span class="icone-bola h-12 w-12 {{ $cor }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone }}"/></svg></span>
        @endif
        <div>
            <h1>{{ $titulo }}</h1>
            @if ($sub)<p class="text-sm text-suave">{{ $sub }}</p>@endif
        </div>
    </div>
    @if (trim($slot) !== '')<div class="flex flex-wrap gap-2">{{ $slot }}</div>@endif
</div>
