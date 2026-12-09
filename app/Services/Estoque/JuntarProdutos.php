<?php

namespace App\Services\Estoque;

use App\Models\ModeloOs;
use App\Models\OrdemServicoItem;
use App\Models\Produto;
use App\Models\ProdutoFornecedorCodigo;
use App\Support\StatusOs;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mesma peça cadastrada mais de uma vez (ex.: uma para cada ano do carro): junta num cadastro só.
 *
 * O cadastro que fica mantém preço e nome; recebe o saldo, a aplicação dos carros e o que estiver vazio.
 * O que sai não é apagado: fica inativo, com saldo zerado pelo estoque (histórico preservado) e com
 * nota de para onde foi. OS ainda abertas, códigos de fornecedor e modelos de OS passam a usar o que fica.
 */
class JuntarProdutos
{
    /** Cadastros ativos com a mesma referência do fabricante (e mesma marca, quando as duas têm). */
    public static function repetidosDe(Produto $produto): Collection
    {
        $ref = self::chave($produto->referencia_fabricante);
        if (strlen($ref) < 4) {
            return collect();
        }

        return Produto::where('ativo', true)->whereKeyNot($produto->id)->whereNotNull('referencia_fabricante')->get()
            ->filter(fn ($p) => self::chave($p->referencia_fabricante) === $ref
                && (! $produto->marcaNome() || ! $p->marcaNome() || self::chave($p->marcaNome()) === self::chave($produto->marcaNome())))
            ->values();
    }

    public static function juntar(Produto $fica, Produto $sai): Produto
    {
        if ($fica->id === $sai->id) {
            throw new DomainException('Escolha dois cadastros diferentes.');
        }

        return DB::transaction(function () use ($fica, $sai) {
            $fica = Produto::whereKey($fica->id)->lockForUpdate()->firstOrFail();
            $sai = Produto::whereKey($sai->id)->lockForUpdate()->firstOrFail();
            if (! $sai->ativo) {
                throw new DomainException('Esse cadastro já está inativo.');
            }
            if ($fica->unidade && $sai->unidade && $fica->unidade !== $sai->unidade) {
                throw new DomainException('As unidades são diferentes ('.$fica->unidade.' e '.$sai->unidade.'). Acerte a unidade antes de juntar.');
            }

            // Saldo: sai de um e entra no outro, cada lado com seu histórico.
            $saldo = round((float) $sai->estoque, 3);
            $nota = 'Cadastro juntado: '.$sai->nome.' (#'.$sai->id.') → #'.$fica->id;
            if ($saldo != 0.0) {
                try {
                    $sai->movimentar(-$saldo, $saldo > 0 ? 'saida' : 'entrada', 'ajuste', null, null, $nota);
                    $fica->movimentar($saldo, $saldo > 0 ? 'entrada' : 'saida', 'ajuste', null, $saldo > 0 && $sai->custo_centavos ? (int) $sai->custo_centavos : null, $nota);
                } catch (DomainException $e) {
                    throw new DomainException('Não deu para passar o saldo ('.Produto::formatarQtd($saldo).'): '.$e->getMessage().' Acerte o saldo no balanço e tente de novo.');
                }
                $fica->refresh();
            }

            // Aplicação: soma os carros sem repetir; campos vazios do que fica são completados.
            $aplicacao = collect(preg_split('/\s*[;\/]\s*|\s*,\s+/', trim(($fica->aplicacao ?? '').' ; '.($sai->aplicacao ?? ''))))
                ->map(fn ($a) => trim($a))->filter()->unique(fn ($a) => Str::lower(Str::ascii($a)))->join(' / ');
            $completar = ['aplicacao' => Str::limit($aplicacao, 250, '')];
            foreach (['codigo_barras', 'ncm', 'localizacao', 'categoria_id', 'fabricante_id', 'fornecedor_id', 'marca', 'grupo_equivalencia', 'codigo'] as $campo) {
                if (blank($fica->{$campo}) && filled($sai->{$campo})) {
                    $completar[$campo] = $sai->{$campo};
                }
            }
            if (! $fica->preco_centavos && $sai->preco_centavos) {
                $completar['preco_centavos'] = $sai->preco_centavos;
            }
            if ((float) $fica->estoque_minimo < (float) $sai->estoque_minimo) {
                $completar['estoque_minimo'] = $sai->estoque_minimo;
            }
            $fica->update($completar);

            // OS que ainda não foram entregues passam a usar o cadastro que fica (reserva e baixa certas).
            $abertas = array_map(fn ($s) => $s->value, array_filter(StatusOs::cases(), fn ($s) => $s->aceitaItens()));
            OrdemServicoItem::where('produto_id', $sai->id)
                ->whereHas('ordemServico', fn ($q) => $q->whereIn('status', $abertas))
                ->update(['produto_id' => $fica->id]);
            ProdutoFornecedorCodigo::where('produto_id', $sai->id)->update(['produto_id' => $fica->id]);
            ModeloOs::get()->each(function ($m) use ($fica, $sai) {
                $ids = array_map('intval', $m->produto_ids ?? []);
                if (in_array($sai->id, $ids, true)) {
                    $m->update(['produto_ids' => array_values(array_unique(array_map(fn ($i) => $i === $sai->id ? $fica->id : $i, $ids)))]);
                }
            });

            $sai->update(['ativo' => false, 'aplicacao' => Str::limit('Juntado em #'.$fica->id.' ('.$fica->nome.'). '.($sai->aplicacao ?? ''), 250, '')]);

            return $fica->refresh();
        }, 3);
    }

    private static function chave(?string $texto): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii((string) $texto)));
    }
}
