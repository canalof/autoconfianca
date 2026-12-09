<?php

namespace App\Services\Placa;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Provedor API Placas (apiplacas.com.br, servidor wdapi2.com.br).
 *
 * GET {url}/consulta/{placa}/{token} e devolve JSON com MARCA, MODELO, ano, anoModelo, cor,
 * municipio, uf, situacao, extra{...} e fipe{dados:[...]}. "codigoRetorno" = "0" é sucesso.
 * O token vai no caminho da URL: nunca registrar a URL em log nem em mensagem de erro.
 * A leitura dos campos é tolerante (maiúsculas/minúsculas e campos ausentes), porque o
 * formato varia entre planos. Conferir com: php artisan autoconfianca:placa-testar ABC1D23
 */
class ApiPlacas implements ProvedorPlaca
{
    public function __construct(
        private readonly string $token,
        private readonly string $url = 'https://wdapi2.com.br',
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
        $j = $this->chamar($placa);
        if ($j === null) {
            return null;
        }

        $extra = is_array($j['extra'] ?? null) ? $j['extra'] : [];
        $pega = function (array $chaves) use ($j, $extra) {
            foreach ($chaves as $c) {
                foreach ([$j, $extra] as $fonte) {
                    foreach ([$c, strtoupper($c), strtolower($c)] as $k) {
                        if (isset($fonte[$k]) && is_scalar($fonte[$k]) && trim((string) $fonte[$k]) !== '') {
                            return trim((string) $fonte[$k]);
                        }
                    }
                }
            }

            return null;
        };

        $fipe = $this->melhorFipe($j['fipe']['dados'] ?? ($j['fipe'] ?? []));
        $situacao = mb_strtolower((string) $pega(['situacao']));

        return new DadosVeiculo(
            placa: $placa,
            marca: $this->texto($pega(['MARCA', 'marca'])),
            modelo: $this->texto($pega(['SUBMODELO', 'MODELO', 'modelo'])),
            versao: $this->texto($pega(['VERSAO', 'versao', 'MODELO']), false),
            anoFabricacao: $this->int($pega(['ano', 'ano_fabricacao', 'anoFabricacao'])),
            anoModelo: $this->int($pega(['anoModelo', 'ano_modelo'])),
            cor: $this->texto($pega(['cor'])),
            combustivel: $this->texto($pega(['combustivel'])),
            fipeCodigo: $fipe['codigo_fipe'] ?? null,
            fipeValorCentavos: $this->centavos($fipe['texto_valor'] ?? null),
            municipio: $this->texto($pega(['municipio'])),
            uf: ($uf = $pega(['uf'])) ? strtoupper($uf) : null,
            rouboFurto: str_contains($situacao, 'roubo') || str_contains($situacao, 'furto'),
        );
    }

    /** Resposta crua (para o comando de teste). Null = placa sem dados. */
    public function chamar(string $placa): ?array
    {
        try {
            $resp = Http::acceptJson()->timeout(20)->connectTimeout(8)
                ->get(rtrim($this->url, '/').'/consulta/'.rawurlencode($placa).'/'.rawurlencode($this->token));
        } catch (ConnectionException) {
            throw new ConsultaPlacaIndisponivel('Sem conexão com o serviço de placas.');
        }

        $j = $resp->json();
        $codigo = (string) ($j['codigoRetorno'] ?? '');
        $mensagem = trim((string) ($j['mensagemRetorno'] ?? $j['message'] ?? $j['mensagem'] ?? $j['erro'] ?? $j['error'] ?? ''));

        if ($resp->status() === 404 || $resp->status() === 406 || $this->semDados($mensagem)) {
            return null;
        }
        if (! $resp->successful() || ($codigo !== '' && $codigo !== '0')) {
            $msg = match (true) {
                in_array($resp->status(), [401, 403], true) || str_contains(mb_strtolower($mensagem), 'token') => 'Chave da API Placas inválida ou bloqueada. Confira a configuração.',
                $resp->status() === 402 || str_contains(mb_strtolower($mensagem), 'saldo') || str_contains(mb_strtolower($mensagem), 'crédito') => 'Os créditos da API Placas acabaram. Recarregue a conta.',
                $resp->status() === 429 => 'Muitas consultas seguidas. Tente de novo em alguns segundos.',
                default => 'Serviço de placas indisponível'.($mensagem !== '' ? ': '.mb_substr($mensagem, 0, 120) : ' (erro '.$resp->status().')').'.',
            };
            // Detalhe da resposta para conferência (sem o token).
            $detalhe = trim(str_replace($this->token, '***', $mensagem !== '' ? $mensagem : mb_substr(strip_tags((string) $resp->body()), 0, 160)));
            throw new ConsultaPlacaIndisponivel($msg.' [resposta '.$resp->status().($detalhe !== '' ? ': '.$detalhe : '').']');
        }

        return is_array($j) && ($j['MARCA'] ?? $j['marca'] ?? $j['MODELO'] ?? $j['modelo'] ?? null) ? $j : null;
    }

    private function semDados(string $mensagem): bool
    {
        $m = mb_strtolower($mensagem);

        return $m !== '' && (str_contains($m, 'não encontrad') || str_contains($m, 'nao encontrad') || str_contains($m, 'placa inválida') || str_contains($m, 'placa invalida'));
    }

    /** A API pode trazer várias opções da FIPE: usa a de maior "score". */
    private function melhorFipe($dados): array
    {
        if (! is_array($dados) || $dados === []) {
            return [];
        }
        if (isset($dados['codigo_fipe'])) {
            return $dados;
        }
        usort($dados, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        return is_array($dados[0] ?? null) ? $dados[0] : [];
    }

    private function centavos($texto): ?int
    {
        if ($texto === null || $texto === '') {
            return null;
        }
        $n = preg_replace('/[^\d,]/', '', (string) $texto);
        $n = str_replace(',', '.', $n);

        return is_numeric($n) ? (int) round(((float) $n) * 100) : null;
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
