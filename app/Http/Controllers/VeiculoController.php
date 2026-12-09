<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Veiculo;
use App\Models\VeiculoDono;
use App\Support\Placa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VeiculoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('veiculos.ver');
        $busca = $request->query('busca');

        return view('veiculos.index', [
            'veiculos' => Veiculo::busca($busca)->with('cliente')->orderBy('placa')->paginate(20)->withQueryString(),
            'busca' => $busca,
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('veiculos.editar');
        $placa = Placa::normalizar($request->query('placa'));
        $veiculo = new Veiculo(['placa' => $placa, 'cliente_id' => $request->query('cliente_id')]);

        // Preenche pela consulta de placa (reaproveita a da recepção, sem novo custo);
        // sem ela, usa o modelo que aparece nas OS antigas desta placa.
        if ($placa && Placa::valida($placa)) {
            $dados = null;
            if ($request->user()->can('placa.consultar') && app(\App\Services\Placa\ProvedorPlaca::class)->nome() !== 'desligada') {
                try {
                    $dados = app(\App\Services\Placa\ConsultaPlaca::class)->buscar($placa)['dados'];
                } catch (\App\Services\Placa\ConsultaPlacaIndisponivel) {
                }
            }
            if ($dados) {
                $veiculo->fill($dados->paraVeiculo());
            } elseif ($h = \App\Models\HistoricoOsAnterior::whereIn('placa', Placa::equivalentes($placa))->whereNotNull('veiculo')->orderByDesc('data')->first()) {
                $veiculo->modelo = $h->veiculo;
            }
        }

        return view('veiculos.form', ['veiculo' => $veiculo, 'clientes' => $this->clientes()]);
    }

    public function store(Request $request)
    {
        $this->authorize('veiculos.editar');
        $dados = $this->validar($request);

        $veiculo = DB::transaction(function () use ($dados) {
            $v = Veiculo::create($dados);
            if ($v->cliente_id) {
                VeiculoDono::create(['veiculo_id' => $v->id, 'cliente_id' => $v->cliente_id, 'inicio' => now()->toDateString()]);
            }

            return $v;
        });

        return redirect()->route('veiculos.show', $veiculo)->with('ok', 'Veículo '.$veiculo->placaFormatada().' cadastrado.');
    }

    public function show(Veiculo $veiculo)
    {
        $this->authorize('veiculos.ver');
        $veiculo->load(['cliente', 'donos.cliente']);

        return view('veiculos.show', [
            'veiculo' => $veiculo,
            'clientes' => $this->clientes(),
            'trocasOleo' => $veiculo->ordens()->where('status', \App\Support\StatusOs::Entregue)
                ->whereHas('trocaOleo')->with('trocaOleo')->limit(10)->get(),
        ]);
    }

    public function edit(Veiculo $veiculo)
    {
        $this->authorize('veiculos.editar');

        return view('veiculos.form', ['veiculo' => $veiculo, 'clientes' => $this->clientes()]);
    }

    public function update(Request $request, Veiculo $veiculo)
    {
        $this->authorize('veiculos.editar');
        $dados = $this->validar($request, $veiculo);
        // Campo ausente significa "manter proprietário"; somente null
        // explícito, após validação, solicita deixar o veículo sem dono.
        $donoInformado = array_key_exists('cliente_id', $dados);
        $novoDono = $dados['cliente_id'] ?? null;
        unset($dados['cliente_id']);

        DB::transaction(function () use ($veiculo, $dados, $novoDono, $donoInformado) {
            $atual = Veiculo::whereKey($veiculo->getKey())->lockForUpdate()->firstOrFail();
            $atual->update($dados);
            if ($donoInformado && (int) $novoDono !== (int) $atual->cliente_id) {
                $atual->transferirPara($novoDono ? Cliente::findOrFail($novoDono) : null);
            }
        }, 3);

        return redirect()->route('veiculos.show', $veiculo)->with('ok', 'Veículo atualizado.');
    }

    public function transferir(Request $request, Veiculo $veiculo)
    {
        $this->authorize('veiculos.editar');
        $dados = $request->validate([
            'cliente_id' => ['required', Rule::exists('clientes', 'id')->where('empresa_id', \App\Support\Tenant::id())->whereNull('deleted_at')],
        ], [], ['cliente_id' => 'novo dono']);

        $novo = Cliente::findOrFail($dados['cliente_id']);
        if ($novo->id === $veiculo->cliente_id) {
            return back()->with('erro', 'Este cliente já é o dono do veículo.');
        }
        $veiculo->transferirPara($novo);

        return back()->with('ok', 'Veículo transferido para '.$novo->nome.'. O histórico do dono anterior foi mantido.');
    }

    public function destroy(Veiculo $veiculo)
    {
        $this->authorize('veiculos.excluir');
        $veiculo->delete();

        return redirect()->route('veiculos.index')->with('ok', 'Veículo excluído.');
    }

    private function clientes()
    {
        return Cliente::orderBy('nome')->get(['id', 'nome', 'cpf_cnpj']);
    }

    private function validar(Request $request, ?Veiculo $veiculo = null): array
    {
        $request->merge([
            'placa' => Placa::normalizar($request->input('placa')),
            'chassi' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('chassi'))) ?: null,
            'km_atual' => preg_replace('/\D/', '', (string) $request->input('km_atual')) ?: null,
        ]);

        $dados = $request->validate([
            'placa' => [
                'required',
                function ($attr, $valor, $fail) {
                    if (! Placa::valida($valor)) {
                        $fail('Placa inválida. Use o formato ABC1234 ou ABC1D23.');
                    }
                },
                function ($attr, $valor, $fail) use ($veiculo) {
                    $existe = Veiculo::whereIn('placa', Placa::equivalentes($valor))
                        ->when($veiculo, fn ($q) => $q->where('id', '<>', $veiculo->id))->first();
                    if ($existe) {
                        $fail('A placa '.$existe->placaFormatada().' já está cadastrada.');
                    }
                },
            ],
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('empresa_id', \App\Support\Tenant::id())->whereNull('deleted_at')],
            'marca' => ['nullable', 'string', 'max:60'],
            'modelo' => ['required', 'string', 'max:80'],
            'versao' => ['nullable', 'string', 'max:120'],
            'ano_fabricacao' => ['nullable', 'integer', 'between:1950,'.(now()->year + 1)],
            'ano_modelo' => ['nullable', 'integer', 'between:1950,'.(now()->year + 2)],
            'cor' => ['nullable', 'string', 'max:30'],
            'combustivel' => ['nullable', 'string', 'max:30'],
            'chassi' => ['nullable', 'string', 'size:17'],
            'renavam' => ['nullable', function ($a, $v, $fail) {
                if ($v && ! \App\Support\Renavam::valido($v)) {
                    $fail('Renavam inválido. Confira os 11 números do documento do carro.');
                }
            }],
            'motor' => ['nullable', 'string', 'max:40'],
            'km_atual' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'fipe_codigo' => ['nullable', 'string', 'max:12'],
            'fipe_valor_centavos' => ['nullable', 'integer', 'min:0'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ], [], ['cliente_id' => 'cliente', 'ano_fabricacao' => 'ano de fabricação', 'ano_modelo' => 'ano do modelo', 'km_atual' => 'km atual']);

        return $dados;
    }
}
