<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamentos', function (Blueprint $table) {
            if (!Schema::hasColumn('equipamentos', 'numero_patrimonio')) {
                $table->string('numero_patrimonio')->unique()->nullable()->after('numero_serie');
            }

            if (!Schema::hasColumn('equipamentos', 'hostname')) {
                $table->string('hostname')->unique()->nullable()->after('nome');
            }

            if (!Schema::hasColumn('equipamentos', 'setor')) {
                $table->string('setor')->nullable()->after('status');
            }

            // Permite nulo caso algum equipamento não tenha Service Tag lido
            $table->string('numero_serie')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('equipamentos', function (Blueprint $table) {
            $table->dropColumn(['numero_patrimonio', 'hostname', 'setor']);
        });
    }
};