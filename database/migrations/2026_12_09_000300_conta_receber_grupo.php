<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Parcelas lançadas juntas ficam no mesmo grupo (aba "Parcelas" da conta). */
    public function up(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->string('grupo', 26)->nullable()->after('parcela');
            $table->index(['empresa_id', 'grupo']);
        });
    }

    public function down(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->dropIndex(['empresa_id', 'grupo']);
            $table->dropColumn('grupo');
        });
    }
};
