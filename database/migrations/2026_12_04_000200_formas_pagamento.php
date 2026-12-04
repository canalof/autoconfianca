<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formas_pagamento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('nome', 60);
            // Como o sistema trata: dinheiro, pix, debito, credito, transferencia, boleto, prazo, aberto, abatimento.
            $table->string('tipo', 20);
            // Cartão: 0 = conta como recebido na hora; N = vira conta a receber para daqui N dias.
            $table->unsignedSmallInteger('dias_para_receber')->default(0);
            $table->boolean('parcelas_mensais')->default(false);
            $table->boolean('ativo')->default(true);
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->timestamps();
            $table->unique(['empresa_id', 'nome']);
        });
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->foreignId('forma_pagamento_id')->nullable()->after('forma')->constrained('formas_pagamento')->nullOnDelete();
        });

        // A oficina atual vem do Oficina Inteligente: começa com as formas que ela já usa.
        $padrao = [
            ['Dinheiro', 'dinheiro'], ['PIX', 'pix'],
            ['Mercado Pago = Visa (Débito)', 'debito'], ['Mercado Pago = Visa (Crédito)', 'credito'],
            ['Mercado Pago = Mastercard (Débito)', 'debito'], ['Mercado Pago = Mastercard (Crédito)', 'credito'],
            ['Mercado Pago = Elo (Débito)', 'debito'], ['Mercado Pago = Elo (Crédito)', 'credito'],
            ['Mercado Pago = Amex', 'credito'], ['Mercado Pago = Hipercard', 'credito'],
            ['Transferência bancária', 'transferencia'], ['Boleto bancário', 'boleto'], ['Cheque', 'prazo'],
            ['Pagamento em aberto', 'aberto'], ['Locadora', 'prazo'], ['WG Rent a Car', 'prazo'],
            ['Desconto', 'abatimento'], ['Garantia', 'abatimento'], ['Uso interno', 'abatimento'],
            ['Consumo próprio', 'abatimento'], ['Abatimento em serviços', 'abatimento'], ['Crédito em haver', 'abatimento'],
        ];
        foreach (DB::table('empresas')->pluck('id') as $empresa) {
            foreach ($padrao as $i => [$nome, $tipo]) {
                DB::table('formas_pagamento')->insert(['empresa_id' => $empresa, 'nome' => $nome, 'tipo' => $tipo, 'ordem' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forma_pagamento_id');
        });
        Schema::dropIfExists('formas_pagamento');
    }
};
