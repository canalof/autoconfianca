<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produtos', function (Blueprint $table) {
            // Carros em que a peça serve (ex.: "Duster", "Onix 1.0 2016 a 2019", "Todos").
            $table->string('aplicacao', 255)->nullable()->after('nome');
        });
    }

    public function down(): void
    {
        Schema::table('produtos', function (Blueprint $table) {
            $table->dropColumn('aplicacao');
        });
    }
};
