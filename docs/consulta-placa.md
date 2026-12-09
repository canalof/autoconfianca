# Consulta de placa (API Placas)

Provedor em produção: **API Placas** (apiplacas.com.br, servidor `wdapi2.com.br/v3`, token no cabeçalho Bearer), classe `Services/Placa/ApiPlacas`.

## Como funciona

1. Recepção: placa já cadastrada abre a ficha, sem consulta.
2. Placa fora do cadastro: consulta a API Placas e mostra marca, modelo, anos, cor, combustível, cidade e alerta de roubo/furto.
   Se o serviço falhar, a recepção segue normal com aviso para preencher à mão. O histórico das OS antigas continua aparecendo.
3. O cadastro do carro (`veiculos.create?placa=`) já vem preenchido com a mesma consulta (reaproveitada por 30 dias, sem pagar de novo).
4. Toda consulta fica em `placa_consultas` (com custo), para o relatório de gastos. Só perfis com `placa.consultar` consultam.

## Ligar (jeito fácil)

```bash
cd /var/www/autoconfianca && sudo -u $(stat -c %U .env) php artisan autoconfianca:placa-configurar
```
Pede o token (não aparece na tela), o custo por consulta e, se quiser, uma placa para testar. Grava no `.env`
(guarda cópia do anterior), recarrega a configuração e já fica valendo.

## Configuração manual (só no .env do servidor; nunca no Git)

```
PLACA_PROVEDOR=apiplacas
APIPLACAS_TOKEN=<token da conta>
APIPLACAS_URL=https://wdapi2.com.br/v3
APIPLACAS_CUSTO_CENTAVOS=<custo por consulta, em centavos>
```

Depois: `php artisan config:cache`. Conferir: `php artisan autoconfianca:placas-conferir` e
`php artisan autoconfianca:placa-testar ABC1D23` (mostra o que a API devolveu, sem gravar nada).

Sem token, em produção a consulta fica desligada (`PlacaDesligada`) e nada é inventado.
