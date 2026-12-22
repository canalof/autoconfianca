<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Texto padrão que sai em todo orçamento (impressão e link do cliente): validade, mão de obra com peça do cliente etc.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->text('orcamento_observacoes')->nullable());
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('orcamento_observacoes'));
    }
};
