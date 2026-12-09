<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tema da tela escolhido por cada pessoa: padrao (menu lateral), classico ou premium (menu em cima). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('tema', 12)->default('padrao')->after('perfil');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tema');
        });
    }
};
