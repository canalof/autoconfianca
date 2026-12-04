<?php

namespace App\Http\Controllers;

use App\Models\OrdemServico;
use App\Services\Os\PosVenda;
use App\Services\WhatsApp\WhatsApp;
use App\Support\StatusOs;

class PosVendaController extends Controller
{
    public function index(WhatsApp $whatsapp)
    {
        $this->authorize('agenda.ver');
        $empresa = auth()->user()->empresa;

        return view('pos-venda.index', [
            'empresa' => $empresa,
            'automatico' => $whatsapp->disponivel($empresa),
            'pendentes' => PosVenda::pendentes($empresa),
            'enviados' => OrdemServico::with(['cliente', 'veiculo'])->whereNotNull('posvenda_enviado_em')->latest('posvenda_enviado_em')->limit(20)->get(),
        ]);
    }

    public function enviado(OrdemServico $os)
    {
        $this->authorize('agenda.editar');
        abort_unless($os->status === StatusOs::Entregue, 403);
        $os->forceFill(['posvenda_enviado_em' => now()])->saveQuietly();
        $os->registrar('Pós-venda enviado ao cliente');

        return back()->with('ok', 'Pós-venda marcado como enviado.');
    }
}
