<?php

namespace App\Http\Controllers;

use App\Models\FormaPagamento;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Ajustes → Formas de pagamento (as que aparecem ao receber a OS). */
class FormaPagamentoController extends Controller
{
    public function index()
    {
        $this->authorize('empresa.configurar');

        return view('formas.index', ['formas' => FormaPagamento::orderBy('ordem')->orderBy('nome')->get()]);
    }

    public function store(Request $request)
    {
        $this->authorize('empresa.configurar');
        $dados = $this->validar($request);
        $dados['ordem'] = (int) FormaPagamento::max('ordem') + 1;
        FormaPagamento::create($dados);

        return back()->with('ok', 'Forma de pagamento criada.');
    }

    public function update(Request $request, FormaPagamento $forma)
    {
        $this->authorize('empresa.configurar');
        $forma->update($this->validar($request, $forma));

        return back()->with('ok', 'Forma de pagamento salva.');
    }

    private function validar(Request $request, ?FormaPagamento $forma = null): array
    {
        $request->merge(['nome' => trim(preg_replace('/\s+/', ' ', (string) $request->input('nome')))]);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:60', Rule::unique('formas_pagamento', 'nome')->where('empresa_id', Tenant::id())->ignore($forma?->id)],
            'tipo' => ['required', Rule::in(array_keys(FormaPagamento::TIPOS))],
            'dias_para_receber' => ['nullable', 'integer', 'min:0', 'max:120'],
            'ordem' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['nome.unique' => 'Já existe uma forma com esse nome.']);
        $dados['dias_para_receber'] = in_array($dados['tipo'], ['debito', 'credito'], true) ? (int) ($dados['dias_para_receber'] ?? 0) : 0;
        $dados['parcelas_mensais'] = $request->boolean('parcelas_mensais');
        $dados['ativo'] = $request->has('ativo') ? $request->boolean('ativo') : true;
        if (($dados['ordem'] ?? null) === null) {
            unset($dados['ordem']);
        }

        return $dados;
    }
}
