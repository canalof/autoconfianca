<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('rascunho');
            $table->text('observacoes')->nullable();
            $table->unsignedBigInteger('total_centavos')->default(0);
            $table->dateTime('enviado_em')->nullable();
            $table->dateTime('recebido_em')->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'numero']);
        });
        Schema::create('pedido_compra_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pedido_compra_id')->constrained('pedidos_compra')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->decimal('quantidade', 12, 3);
            $table->unsignedInteger('custo_centavos')->default(0);
            $table->timestamps();
            $table->unique(['pedido_compra_id', 'produto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_compra_itens');
        Schema::dropIfExists('pedidos_compra');
    }
};
