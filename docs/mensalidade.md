# Mensalidade do sistema (SoftMax)

A SoftMax cobra a mensalidade do sistema por Pix. O dono da oficina vê:

- um **aviso** no topo das telas a partir de 5 dias antes do vencimento (`SOFTMAX_AVISAR_DIAS`), em vermelho quando vence;
- o item **Mensalidade do sistema** em Ajustes, com QR Code, Pix copia e cola, botão **Já paguei** e as mensalidades pagas.

Ligar: no `.env` do servidor, `SOFTMAX_URL=https://softmaxbr.com.br` e `SOFTMAX_TOKEN=<token do cliente na SoftMax>`, depois `php artisan config:cache`. Sem token, nada aparece e o sistema não consulta a SoftMax.

Só o perfil Dono da empresa titular (a primeira cadastrada, ou `SOFTMAX_EMPRESA_ID`) vê. A consulta fica em cache por 30 minutos (10 minutos se a SoftMax não responder) e nunca trava as telas: sem resposta, o aviso some. A baixa do pagamento é feita na SoftMax (`/admin/mensalidades.php`).

Código: `App\Services\SoftMax\Mensalidade`, `MensalidadeController`, `partials/mensalidade.blade.php`. Testes: `MensalidadeSoftMaxTest`.

A faixa de aviso no topo vem ligada; para desligar, `SOFTMAX_AVISO=false` no `.env`.
