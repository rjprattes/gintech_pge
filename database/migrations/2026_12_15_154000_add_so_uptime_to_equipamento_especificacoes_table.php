<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            if (!Schema::hasColumn('equipamento_especificacoes', 'sistema_operacional')) {
                $table->string('sistema_operacional', 255)->nullable()->after('fabricante_modelo');
            }

            if (!Schema::hasColumn('equipamento_especificacoes', 'ultimo_boot')) {
                $table->dateTime('ultimo_boot')->nullable()->after('sistema_operacional');
            }

            if (!Schema::hasColumn('equipamento_especificacoes', 'uptime_minutos')) {
                $table->unsignedInteger('uptime_minutos')->nullable()->after('ultimo_boot');
            }
        });
    }

    public function down(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            $colunas = array_filter(
                ['sistema_operacional', 'ultimo_boot', 'uptime_minutos'],
                fn ($col) => Schema::hasColumn('equipamento_especificacoes', $col)
            );
            if (!empty($colunas)) {
                $table->dropColumn($colunas);
            }
        });
    }
};
