<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Serviço rápido: OS sem cadastro de cliente/veículo, só com placa e nome escritos. */
    public function up(): void
    {
        Schema::table('ordens_servico', function (Blueprint $table) {
            $table->boolean('rapido')->default(false)->after('balcao');
            $table->string('placa_avulsa', 7)->nullable()->after('rapido');
            $table->string('nome_avulso', 120)->nullable()->after('placa_avulsa');
        });
    }

    public function down(): void
    {
        Schema::table('ordens_servico', function (Blueprint $table) {
            $table->dropColumn(['rapido', 'placa_avulsa', 'nome_avulso']);
        });
    }
};
