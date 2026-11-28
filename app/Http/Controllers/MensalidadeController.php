<?php

namespace App\Http\Controllers;

use App\Services\SoftMax\Mensalidade;
use Illuminate\Http\Request;

class MensalidadeController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Mensalidade::podeVer($request->user()), 403);

        return view('mensalidade.index', ['dados' => Mensalidade::situacao(atualizar: true)]);
    }

    public function informar(Request $request, int $fatura)
    {
        abort_unless(Mensalidade::podeVer($request->user()), 403);

        return Mensalidade::informar($fatura)
            ? back()->with('ok', 'Obrigado! Assim que o Pix for conferido, a fatura sai daqui.')
            : back()->with('erro', 'Não foi possível avisar agora. Tente de novo em alguns minutos.');
    }
}
