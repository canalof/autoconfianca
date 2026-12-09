<?php

return [
    // apiplacas | consultadeplaca | demonstracao (só fora de produção)
    'provedor' => env('PLACA_PROVEDOR', 'demonstracao'),

    // Reaproveita uma consulta bem-sucedida da mesma placa por este número de dias (sem custo)
    'reuso_dias' => (int) env('PLACA_REUSO_DIAS', 30),

    // API Placas (apiplacas.com.br). Token só no .env do servidor.
    'apiplacas' => [
        'token' => env('APIPLACAS_TOKEN'),
        'url' => env('APIPLACAS_URL', 'https://wdapi2.com.br/v3'),
        'custo_centavos' => (int) env('APIPLACAS_CUSTO_CENTAVOS', 0),
    ],

    'consultadeplaca' => [
        'chave' => env('PLACA_API_KEY'),
        'url' => env('PLACA_API_URL', 'https://consultadeplaca.net/api/v1'),
        'custo_centavos' => (int) env('PLACA_CUSTO_CENTAVOS', 7),
    ],
];
