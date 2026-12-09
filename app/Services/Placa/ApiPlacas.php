<?php

namespace App\Services\Placa;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Provedor API Placas (apiplacas.com.br), API v3.
 *
 * GET {url}/basico/{placa} com "Authorization: Bearer <token>" (o token nunca vai na URL).
 * Resposta: {"basico": {"error": false, "dados": {marca, modelo, marcamodelo, cor, ano, anoModelo,
 * combustivel, municipio, uf, ...}}, "error": false, "message": "..."}.
 * Conferir com: php artisan autoconfianca:placa-testar ABC1D23
 */
class ApiPlacas implements ProvedorPlaca
{
    public function __construct(
        private readonly string $token,
        private readonly string $url = 'https://wdapi2.com.br/v3',
        private readonly int $custo = 0,
    ) {}

    public function nome(): string
    {
        return 'apiplacas';
    }

    public function custoCentavos(): int
    {
        return $this->custo;
    }

    public function consultar(string $placa): ?DadosVeiculo
    {
        $d = $this->chamar($placa);
        if ($d === null) {
            return null;
        }
        $pega = function (array $chaves) use ($d) {
            foreach ($chaves as $c) {
                if (isset($d[$c]) && is_scalar($d[$c]) && trim((string) $d[$c]) !== '' && mb_strtolower(trim((string) $d[$c])) !== 'exemplo') {
                    return trim((string) $d[$c]);
                }
            }

            return null;
        };
        $situacao = mb_strtolower((string) $pega(['situacao', 'restricao']));

        return new DadosVeiculo(
            placa: $placa,
            marca: $this->texto($pega(['marca'])),
            modelo: $this->texto($pega(['modelo'])),
            versao: $this->texto($pega(['versao', 'marcamodelo']), false),
            anoFabricacao: $this->int($pega(['ano', 'anoFabricacao'])),
            anoModelo: $this->int($pega(['anoModelo', 'ano_modelo'])),
            cor: $this->texto($pega(['cor'])),
            combustivel: $this->texto($pega(['combustivel'])),
            municipio: $this->texto($pega(['municipio'])),
            uf: ($uf = $pega(['uf'])) ? strtoupper($uf) : null,
            rouboFurto: str_contains($situacao, 'roubo') || str_contains($situacao, 'furto'),
        );
    }

    /** "dados" da consulta básica. Null = placa sem dados. */
    public function chamar(string $placa): ?array
    {
        $base = rtrim($this->url, '/');
        if (! preg_match('#/v\d+$#', $base)) {
            $base .= '/v3'; // .env antigo com só o domínio
        }

        try {
            $resp = Http::withToken($this->token)->acceptJson()->timeout(20)->connectTimeout(8)
                ->get($base.'/basico/'.rawurlencode($placa));
        } catch (ConnectionException) {
            throw new ConsultaPlacaIndisponivel('Sem conexão com o serviço de placas.');
        }

        $j = $resp->json();
        $bloco = is_array($j['basico'] ?? null) ? $j['basico'] : (is_array($j) ? $j : []);
        $mensagem = trim((string) ($bloco['message'] ?? $j['message'] ?? $bloco['dados']['mensagemRetorno'] ?? $j['mensagemRetorno'] ?? $j['erro'] ?? ''));
        $erro = (bool) ($bloco['error'] ?? $j['error'] ?? false);

        if ($resp->status() === 404 || $this->semDados($mensagem)) {
            return null;
        }
        if (! $resp->successful() || $erro) {
            $m = mb_strtolower($mensagem);
            $msg = match (true) {
                in_array($resp->status(), [401, 403], true) || str_contains($m, 'token') => 'Chave da API Placas inválida ou bloqueada. Confira a configuração.',
                $resp->status() === 402 || str_contains($m, 'saldo') || str_contains($m, 'crédito') || str_contains($m, 'credito') => 'Os créditos da API Placas acabaram. Recarregue a conta.',
                $resp->status() === 429 => 'Muitas consultas seguidas. Tente de novo em alguns segundos.',
                default => 'Serviço de placas indisponível.',
            };
            $detalhe = trim(str_replace($this->token, '***', $mensagem !== '' ? $mensagem : mb_substr(strip_tags((string) $resp->body()), 0, 160)));
            throw new ConsultaPlacaIndisponivel($msg.' [resposta '.$resp->status().($detalhe !== '' ? ': '.$detalhe : '').']');
        }

        $dados = $bloco['dados'] ?? null;

        return is_array($dados) && (($dados['marca'] ?? null) || ($dados['modelo'] ?? null)) ? $dados : null;
    }

    private function semDados(string $mensagem): bool
    {
        $m = mb_strtolower($mensagem);

        return $m !== '' && (str_contains($m, 'não encontrad') || str_contains($m, 'nao encontrad') || str_contains($m, 'placa inválida') || str_contains($m, 'placa invalida'));
    }



    private function texto(?string $v, bool $titulo = true): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }

        return $titulo ? mb_convert_case(mb_strtolower($v), MB_CASE_TITLE) : $v;
    }

    private function int($v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }
}
