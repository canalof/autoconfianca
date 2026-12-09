<?php

namespace App\Http\Controllers;

use App\Services\Placa\ConsultaPlaca;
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

    public function buscar(Request $request, ConsultaPlaca $consulta)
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

        // Fora do cadastro: primeiro o histórico do próprio sistema (OS antigas importadas);
        // depois a consulta externa (API Placas), que guarda o resultado por 30 dias.
        $anterior = HistoricoOsAnterior::whereIn('placa', Placa::equivalentes($placa))->orderByDesc('data')->orderByDesc('numero')->first();
        [$dados, $aviso] = [null, null];
        if ($request->user()->can('placa.consultar') && app(\App\Services\Placa\ProvedorPlaca::class)->nome() !== 'desligada') {
            try {
                $dados = $consulta->buscar($placa)['dados'];
                $aviso = $dados?->rouboFurto ? 'Atenção: a consulta indica registro de roubo ou furto para esta placa.' : null;
            } catch (ConsultaPlacaIndisponivel $e) {
                $aviso = $e->getMessage().' Preencha marca e modelo à mão.';
            }
        }

        return response()->json([
            'status' => 'novo',
            'html' => view('recepcao._novo', ['placa' => $placa, 'anterior' => $anterior, 'dados' => $dados, 'aviso' => $aviso])->render(),
        ]);
    }
}
