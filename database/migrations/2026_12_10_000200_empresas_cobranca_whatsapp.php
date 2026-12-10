<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Opção da oficina: cobrar pelo WhatsApp automático o que ficou a receber (no vencimento e 3 dias depois).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->boolean('cobranca_whatsapp')->default(false));
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('cobranca_whatsapp'));
    }
};
