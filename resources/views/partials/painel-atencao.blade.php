{{-- Lista "Pendências de hoje" do início (usa $atencao, $svg e $corAt do painel). --}}
<section class="card px-5 py-4" aria-label="Pendências de hoje">
    <div class="flex items-center gap-2"><h2>Pendências de hoje</h2>@if ($atencao->isNotEmpty())<span class="rounded-full bg-sinal px-2 text-xs font-bold leading-5 text-white">{{ $atencao->count() }}</span>@endif</div>
    @forelse ($atencao as [$icone, $cor, $titulo, $sub, $link, $acao])
        <a href="{{ $link }}" @class(['group flex items-center gap-3 py-3', 'border-t border-[#f1f4f8]' => ! $loop->first])>
            <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $corAt[$cor] }}">{!! $svg($icone, 'h-[18px] w-[18px]') !!}</span>
            <span class="min-w-0 flex-1"><span class="block truncate text-[14px] font-semibold">{{ $titulo }}</span><span class="block truncate text-[12.5px] text-suave">{{ $sub }}</span></span>
            <span class="shrink-0 text-[12.5px] font-semibold text-marca group-hover:underline">{{ $acao }} →</span>
        </a>
    @empty
        <div class="flex items-center gap-3 py-6 text-suave"><span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-[#ecfdf5] text-[#059669]">{!! $svg('ok', 'h-[18px] w-[18px]') !!}</span>Tudo em dia por aqui.</div>
    @endforelse
</section>
