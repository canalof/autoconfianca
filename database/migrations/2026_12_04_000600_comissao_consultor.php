<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('comissao_pecas_percentual', 5, 2)->default(0)->after('comissao_percentual');
            $table->decimal('comissao_consultor_percentual', 5, 2)->default(0)->after('comissao_pecas_percentual');
        });
        // Uma OS pode gerar comissão de serviços, de peças e de consultor para a mesma pessoa.
        Schema::table('comissoes', function (Blueprint $table) {
            $table->string('papel', 20)->default('servicos')->after('user_id');
        });
        Schema::table('comissoes', function (Blueprint $table) {
            $table->unique(['ordem_servico_id', 'user_id', 'papel']);
        });
        Schema::table('comissoes', function (Blueprint $table) {
            $table->dropUnique(['ordem_servico_id', 'user_id']);
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('comissoes')->where('papel', '<>', 'servicos')->delete();
        Schema::table('comissoes', function (Blueprint $table) {
            $table->unique(['ordem_servico_id', 'user_id']);
        });
        Schema::table('comissoes', function (Blueprint $table) {
            $table->dropUnique(['ordem_servico_id', 'user_id', 'papel']);
            $table->dropColumn('papel');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['comissao_pecas_percentual', 'comissao_consultor_percentual']);
        });
    }
};
