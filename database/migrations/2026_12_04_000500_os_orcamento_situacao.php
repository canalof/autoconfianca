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
            $table->string('orcamento_situacao', 20)->nullable()->after('balcao');
        });
        // Agora o orçamento fica separado no modo simples. As OS que já estavam abertas
        // como orçamento antes disso continuam "em aberto", como a equipe já via.
        $empresas = DB::table('empresas')->where('os_simples', true)->pluck('id');
        DB::table('ordens_servico')->whereIn('empresa_id', $empresas)->whereIn('status', ['orcamento', 'aguardando'])
            ->update(['status' => 'em_servico', 'iniciado_em' => DB::raw('COALESCE(iniciado_em, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('ordens_servico', function (Blueprint $table) {
            $table->dropColumn('orcamento_situacao');
        });
    }
};
