<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            if (!Schema::hasColumn('equipamento_especificacoes', 'endereco_ip')) {
                $table->string('endereco_ip', 255)->nullable()->after('dominio_ad');
            }
        });
    }

    public function down(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            if (Schema::hasColumn('equipamento_especificacoes', 'endereco_ip')) {
                $table->dropColumn('endereco_ip');
            }
        });
    }
};
