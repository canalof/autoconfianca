<?php

namespace App\Services\Placa;

/**
 * Sem chave do provedor em produção: a consulta automática fica desligada.
 * Antes caía no provedor de demonstração, que inventa marca e modelo para qualquer placa
 * (o "carro errado" que aparecia na Recepção).
 */
class PlacaDesligada implements ProvedorPlaca
{
    public function nome(): string
    {
        return 'desligada';
    }

    public function custoCentavos(): int
    {
        return 0;
    }

    public function consultar(string $placa): ?DadosVeiculo
    {
        throw new ConsultaPlacaIndisponivel('A consulta automática de placa não está ligada.');
    }
}
