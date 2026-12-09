<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\Placa;
use Illuminate\Http\Request;

/** Busca do topo: placa, nome, telefone, CPF/CNPJ, número da OS, peça do estoque ou serviço do catálogo. */
class BuscaController extends Controller
{
    public function __invoke(Request $request)
    {
        $termo = trim((string) $request->query('q'));
        $usuario = $request->user();
        abort_unless($usuario->can('veiculos.ver') || $usuario->can('clientes.ver') || $usuario->can('os.ver') || $usuario->can('estoque.ver'), 403);
        if (mb_strlen($termo) < 2) {
            return view('busca', ['termo' => $termo, 'veiculos' => collect(), 'clientes' => collect(), 'ordens' => collect(), 'produtos' => collect(), 'servicos' => collect()]);
        }

        $veiculos = $usuario->can('veiculos.ver') ? Veiculo::with('cliente')->busca($termo)->orderBy('placa')->limit(15)->get() : collect();
        $clientes = $usuario->can('clientes.ver') ? Cliente::busca($termo)->orderBy('nome')->limit(15)->get() : collect();
        $ordens = collect();
        if ($usuario->can('os.ver') && ctype_digit(ltrim($termo, '#'))) {
            $ordens = OrdemServico::with(['veiculo', 'cliente'])->where('numero', (int) ltrim($termo, '#'))->limit(5)->get();
        }

        // Peças do estoque (só ativas) e serviços do catálogo.
        $produtos = $usuario->can('estoque.ver')
            ? \App\Models\Produto::where('ativo', true)->busca($termo)->orderByDesc('estoque')->orderBy('nome')->limit(20)->get()
            : collect();
        $servicos = $usuario->can('os.ver')
            ? \App\Models\Servico::where('ativo', true)->where('nome', 'like', '%'.$termo.'%')->orderBy('nome')->limit(10)->get()
            : collect();

        // Placa digitada inteira e só um carro: vai direto para ele.
        if (Placa::valida(Placa::normalizar($termo)) && $veiculos->count() === 1 && $clientes->isEmpty() && $ordens->isEmpty() && $produtos->isEmpty()) {
            return redirect()->route('veiculos.show', $veiculos->first());
        }
        if ($ordens->count() === 1 && $veiculos->isEmpty() && $clientes->isEmpty() && $produtos->isEmpty()) {
            return redirect()->route('os.show', $ordens->first());
        }

        return view('busca', compact('termo', 'veiculos', 'clientes', 'ordens', 'produtos', 'servicos'));
    }
}
