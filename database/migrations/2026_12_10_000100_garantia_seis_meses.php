<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Garantia padrão passa de 90 dias para 6 meses (180 dias). OS ainda não entregues que estavam no padrão antigo
// acompanham; as já entregues ficam como foram combinadas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordens_servico', fn (Blueprint $t) => $t->unsignedSmallInteger('garantia_dias')->default(180)->change());
        DB::table('ordens_servico')->whereNotIn('status', ['entregue', 'cancelada'])->where('garantia_dias', 90)->update(['garantia_dias' => 180]);
    }

    public function down(): void
    {
        Schema::table('ordens_servico', fn (Blueprint $t) => $t->unsignedSmallInteger('garantia_dias')->default(90)->change());
        DB::table('ordens_servico')->whereNotIn('status', ['entregue', 'cancelada'])->where('garantia_dias', 180)->update(['garantia_dias' => 90]);
    }
};
