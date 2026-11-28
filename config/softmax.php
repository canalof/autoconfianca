<?php

return [
    // Mensalidade do sistema, cobrada pela SoftMax (Pix). Sem token, nada aparece.
    // O token é gerado em softmaxbr.com.br/admin/mensalidades.php.
    'url' => rtrim((string) env('SOFTMAX_URL', 'https://softmaxbr.com.br'), '/'),
    'token' => env('SOFTMAX_TOKEN'),
    // Empresa que vê a mensalidade (padrão: a primeira cadastrada, que é a oficina).
    'empresa_id' => env('SOFTMAX_EMPRESA_ID'),
    // Aviso na tela a partir de quantos dias antes do vencimento.
    'avisar_dias_antes' => (int) env('SOFTMAX_AVISAR_DIAS', 5),
];
