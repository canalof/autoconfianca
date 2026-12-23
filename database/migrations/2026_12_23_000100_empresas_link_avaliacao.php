<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Link para o cliente avaliar a oficina no Google; vai no fim da mensagem de pós-venda.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->string('link_avaliacao', 255)->nullable());
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('link_avaliacao'));
    }
};
