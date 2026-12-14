<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamentos', function (Blueprint $table) {
            if (!Schema::hasColumn('equipamentos', 'categoria')) {
                $table->string('categoria', 50)->nullable()->after('tipo');
            }

            if (!Schema::hasColumn('equipamentos', 'quantidade')) {
                $table->unsignedInteger('quantidade')->default(1)->after('setor');
            }

            if (!Schema::hasColumn('equipamentos', 'detalhes_almoxarifado')) {
                $table->json('detalhes_almoxarifado')->nullable()->after('quantidade');
            }
        });

        Schema::table('movimentacoes', function (Blueprint $table) {
            if (!Schema::hasColumn('movimentacoes', 'solicitante_email')) {
                $table->string('solicitante_email')->nullable()->after('solicitante_nome');
            }
        });
    }

    public function down(): void
    {
        Schema::table('equipamentos', function (Blueprint $table) {
            $colunas = array_filter(
                ['categoria', 'quantidade', 'detalhes_almoxarifado'],
                fn ($col) => Schema::hasColumn('equipamentos', $col)
            );
            if (!empty($colunas)) {
                $table->dropColumn($colunas);
            }
        });

        Schema::table('movimentacoes', function (Blueprint $table) {
            if (Schema::hasColumn('movimentacoes', 'solicitante_email')) {
                $table->dropColumn('solicitante_email');
            }
        });
    }
};
