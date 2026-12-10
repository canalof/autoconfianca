@if (session('ok'))
    {{-- Aviso de sucesso no canto da tela; some sozinho (menos quando traz um link para copiar). --}}
    <div class="fixed right-4 top-16 z-50 flex max-w-md items-start gap-3 rounded-xl border border-[#b7dcc6] bg-white px-4 py-3 text-[15px] text-[#185c35] shadow-lg transition-all duration-300 lg:top-20" role="status" data-toast @if (! str_contains((string) session('ok'), 'http')) data-toast-sumir @endif>
        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#e6f4ec] text-ok"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12l5 5L19 7"/></svg></span>
        <span class="min-w-0 flex-1 break-words pt-0.5 text-texto">{{ session('ok') }}</span>
        <button type="button" class="rounded p-0.5 text-suave hover:text-texto" aria-label="Fechar aviso" data-toast-fechar><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
        <span class="absolute inset-x-3 bottom-0 h-0.5 origin-left rounded bg-ok/60" data-toast-barra></span>
    </div>
@endif
@if (session('erro'))
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-[#ecc3bf] bg-[#fcf0ef] px-4 py-3 text-[15px] text-[#8c241d]" role="alert">
        <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
        <span>{{ session('erro') }}</span>
    </div>
@endif
@if ($errors->any() || session('duplicados'))
    {{-- Formulário voltou sem salvar: avisa no alto e leva até o primeiro ponto a corrigir (app.js, data-ir-erro). --}}
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-[#ecc3bf] bg-[#fcf0ef] px-4 py-3 text-[15px] text-[#8c241d]" role="alert" data-ir-erro>
        <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
        <div>
            <strong>Ainda não foi salvo.</strong>
            @if (session('duplicados'))
                Já existe um cadastro parecido (aviso amarelo abaixo). Se for outro, marque <strong>"É outro cadastro, salvar mesmo assim"</strong> e salve de novo.
            @else
                Corrija {{ $errors->count() === 1 ? 'o campo marcado' : 'os campos marcados' }} em vermelho e salve de novo:
                <ul class="mt-1 list-disc pl-5">@foreach (collect($errors->all())->unique()->take(5) as $m)<li>{{ $m }}</li>@endforeach</ul>
            @endif
        </div>
    </div>
@endif
