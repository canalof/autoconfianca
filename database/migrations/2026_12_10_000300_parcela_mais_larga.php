<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "10x no cartão" (13 caracteres) não cabia em parcela(10) e derrubava o recebimento no crédito parcelado.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['contas_receber', 'contas_pagar'] as $tabela) {
            if (Schema::hasColumn($tabela, 'parcela')) {
                Schema::table($tabela, fn (Blueprint $t) => $t->string('parcela', 30)->nullable()->change());
            }
        }
    }

    public function down(): void
    {
        foreach (['contas_receber', 'contas_pagar'] as $tabela) {
            if (Schema::hasColumn($tabela, 'parcela')) {
                Schema::table($tabela, fn (Blueprint $t) => $t->string('parcela', 10)->nullable()->change());
            }
        }
    }
};
