<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mais dados do Oficina Inteligente: detalhes e pagamentos das OS antigas e os orçamentos antigos.
     * Tudo só para consulta.
     */
    public function up(): void
    {
        Schema::table('historico_os_anteriores', function (Blueprint $t) {
            $t->unsignedInteger('km')->nullable()->after('veiculo');
            $t->string('chassi', 30)->nullable()->after('km');
            $t->string('cor', 30)->nullable()->after('chassi');
            $t->string('ano', 12)->nullable()->after('cor');
            $t->string('motor', 40)->nullable()->after('ano');
            $t->text('observacao')->nullable()->after('status');
            $t->date('finalizada_em')->nullable()->after('observacao');
            $t->json('pagamentos')->nullable()->after('itens');
        });

        Schema::create('historico_orcamentos_anteriores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $t->foreignId('veiculo_id')->nullable()->constrained('veiculos')->nullOnDelete();
            $t->unsignedInteger('numero');
            $t->date('data');
            $t->string('status', 30)->nullable();
            $t->string('cliente_nome', 150)->nullable();
            $t->string('placa', 8)->nullable();
            $t->string('veiculo', 80)->nullable();
            $t->string('responsavel', 80)->nullable();
            $t->text('observacao')->nullable();
            $t->date('finalizado_em')->nullable();
            $t->unsignedBigInteger('total_centavos')->default(0);
            $t->json('itens');
            $t->timestamps();
            $t->unique(['empresa_id', 'numero']);
            $t->index(['empresa_id', 'veiculo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historico_orcamentos_anteriores');
        Schema::table('historico_os_anteriores', function (Blueprint $t) {
            $t->dropColumn(['km', 'chassi', 'cor', 'ano', 'motor', 'observacao', 'finalizada_em', 'pagamentos']);
        });
    }
};
