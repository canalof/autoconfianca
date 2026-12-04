<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->unsignedTinyInteger('posvenda_dias')->default(3)->after('orcamento_validade_dias');
        });
        Schema::table('ordens_servico', function (Blueprint $table) {
            $table->dateTime('posvenda_enviado_em')->nullable()->after('entregue_em');
        });
    }

    public function down(): void
    {
        Schema::table('ordens_servico', fn (Blueprint $t) => $t->dropColumn('posvenda_enviado_em'));
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('posvenda_dias'));
    }
};
