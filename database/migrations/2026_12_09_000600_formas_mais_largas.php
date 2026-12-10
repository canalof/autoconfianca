<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** "transferencia" tem 13 letras e não cabia nas colunas de forma (12) no MySQL. */
    public function up(): void
    {
        Schema::table('caixa_movimentos', fn (Blueprint $t) => $t->string('forma', 20)->change());
        Schema::table('contas_receber', function (Blueprint $t) {
            $t->string('forma', 20)->change();
            $t->string('forma_recebida', 20)->nullable()->change();
        });
        Schema::table('contas_pagar', fn (Blueprint $t) => $t->string('forma_paga', 20)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('caixa_movimentos', fn (Blueprint $t) => $t->string('forma', 12)->change());
        Schema::table('contas_receber', function (Blueprint $t) {
            $t->string('forma', 12)->change();
            $t->string('forma_recebida', 12)->nullable()->change();
        });
        Schema::table('contas_pagar', fn (Blueprint $t) => $t->string('forma_paga', 12)->nullable()->change());
    }
};
