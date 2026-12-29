<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            if (!Schema::hasColumn('equipamento_especificacoes', 'perifericos_conectados')) {
                $table->json('perifericos_conectados')->nullable()->after('particoes_logicas');
            }

            if (!Schema::hasColumn('equipamento_especificacoes', 'softwares_instalados')) {
                $table->json('softwares_instalados')->nullable()->after('perifericos_conectados');
            }
        });
    }

    public function down(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            $colunas = array_filter(
                ['perifericos_conectados', 'softwares_instalados'],
                fn ($col) => Schema::hasColumn('equipamento_especificacoes', $col)
            );
            if (!empty($colunas)) {
                $table->dropColumn($colunas);
            }
        });
    }
};
