<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Dados do documento na conta a receber (como no lançamento do sistema antigo). */
    public function up(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->string('tipo_documento', 20)->nullable()->after('parcela');
            $table->string('documento', 40)->nullable()->after('tipo_documento');
            $table->date('emitido_em')->nullable()->after('documento');
            $table->string('codigo_barras', 60)->nullable()->after('emitido_em');
            $table->text('observacao')->nullable()->after('codigo_barras');
        });
    }

    public function down(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->dropColumn(['tipo_documento', 'documento', 'emitido_em', 'codigo_barras', 'observacao']);
        });
    }
};
