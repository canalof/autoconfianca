<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// NFS-e no padrão nacional (obrigatório para o Simples): código de tributação nacional (6 dígitos) e NBS opcional.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $t) {
            $t->boolean('nfse_nacional')->default(false);
            $t->string('codigo_tributacao_nacional', 6)->nullable();
            $t->string('codigo_nbs', 9)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn(['nfse_nacional', 'codigo_tributacao_nacional', 'codigo_nbs']));
    }
};
