<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            // OS do jeito do Oficina Inteligente: em aberto → fechada, sem etapa de aprovação do cliente.
            $table->boolean('os_simples')->default(false)->after('estoque_negativo');
        });
        // A oficina que já usa o sistema vem do Oficina Inteligente: liga para ela.
        DB::table('empresas')->update(['os_simples' => true]);
    }

    public function down(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropColumn('os_simples');
        });
    }
};
