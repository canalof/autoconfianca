<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordens_servico', function (Blueprint $table) {
            // Venda balcão: peça vendida sem carro na oficina (como "Venda Balcão?" do sistema antigo).
            $table->boolean('balcao')->default(false)->after('origem');
            $table->unsignedBigInteger('veiculo_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('ordens_servico')->whereNull('veiculo_id')->exists()) {
            throw new RuntimeException('Há vendas balcão sem veículo; não dá para voltar a exigir veículo.');
        }
        Schema::table('ordens_servico', function (Blueprint $table) {
            $table->unsignedBigInteger('veiculo_id')->nullable(false)->change();
            $table->dropColumn('balcao');
        });
    }
};
