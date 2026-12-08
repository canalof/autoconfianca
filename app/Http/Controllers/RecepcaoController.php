<?php

namespace App\Http\Controllers;

use App\Models\Veiculo;
use App\Models\HistoricoOsAnterior;
use App\Services\Placa\ConsultaPlacaIndisponivel;
use App\Support\Placa;
use Illuminate\Http\Request;

/**
 * Recepção: o carro chega, a placa é lida ou digitada e a tela mostra
 * a ficha do veículo (se já cadastrado) ou os dados vindos da consulta (se novo).
 */
class RecepcaoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('veiculos.ver');

        return view('recepcao.index', ['placa' => Placa::normalizar($request->query('placa'))]);
    }

    public function buscar(Request $request)
    {
        $this->authorize('veiculos.ver');
        $placa = Placa::normalizar($request->query('placa'));

        if (! Placa::valida($placa)) {
            return response()->json(['status' => 'invalida', 'mensagem' => 'Placa inválida. Use o formato ABC1234 ou ABC1D23.'], 422);
        }

        $veiculo = Veiculo::porPlaca($placa);
        if ($veiculo) {
            $veiculo->load(['cliente', 'donos.cliente']);

            return response()->json([
                'status' => 'cadastrado',
                'html' => view('recepcao._ficha', ['veiculo' => $veiculo])->render(),
            ]);
        }

        // Sem consulta externa: placa que não está no cadastro só é reconhecida pelo
        // histórico do próprio sistema (OS antigas importadas). Senão, cadastro à mão.
        $anterior = HistoricoOsAnterior::whereIn('placa', Placa::equivalentes($placa))->orderByDesc('data')->orderByDesc('numero')->first();

        return response()->json([
            'status' => 'novo',
            'html' => view('recepcao._novo', ['placa' => $placa, 'anterior' => $anterior])->render(),
        ]);
    }
}
