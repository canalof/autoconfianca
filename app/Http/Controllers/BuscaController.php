<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\Placa;
use Illuminate\Http\Request;

/** Busca do topo: placa, nome, telefone, CPF/CNPJ ou número da OS. */
class BuscaController extends Controller
{
    public function __invoke(Request $request)
    {
        $termo = trim((string) $request->query('q'));
        $usuario = $request->user();
        abort_unless($usuario->can('veiculos.ver') || $usuario->can('clientes.ver') || $usuario->can('os.ver'), 403);
        if (mb_strlen($termo) < 2) {
            return view('busca', ['termo' => $termo, 'veiculos' => collect(), 'clientes' => collect(), 'ordens' => collect()]);
        }

        $veiculos = $usuario->can('veiculos.ver') ? Veiculo::with('cliente')->busca($termo)->orderBy('placa')->limit(15)->get() : collect();
        $clientes = $usuario->can('clientes.ver') ? Cliente::busca($termo)->orderBy('nome')->limit(15)->get() : collect();
        $ordens = collect();
        if ($usuario->can('os.ver') && ctype_digit(ltrim($termo, '#'))) {
            $ordens = OrdemServico::with(['veiculo', 'cliente'])->where('numero', (int) ltrim($termo, '#'))->limit(5)->get();
        }

        // Placa digitada inteira e só um carro: vai direto para ele.
        if (Placa::valida(Placa::normalizar($termo)) && $veiculos->count() === 1 && $clientes->isEmpty() && $ordens->isEmpty()) {
            return redirect()->route('veiculos.show', $veiculos->first());
        }
        if ($ordens->count() === 1 && $veiculos->isEmpty() && $clientes->isEmpty()) {
            return redirect()->route('os.show', $ordens->first());
        }

        return view('busca', compact('termo', 'veiculos', 'clientes', 'ordens'));
    }
}
