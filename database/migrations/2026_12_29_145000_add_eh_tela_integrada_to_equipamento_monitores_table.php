<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamento_monitores', function (Blueprint $table) {
            if (!Schema::hasColumn('equipamento_monitores', 'eh_tela_integrada')) {
                $table->boolean('eh_tela_integrada')->default(false)->after('posicao');
            }
        });
    }

    public function down(): void
    {
        Schema::table('equipamento_monitores', function (Blueprint $table) {
            if (Schema::hasColumn('equipamento_monitores', 'eh_tela_integrada')) {
                $table->dropColumn('eh_tela_integrada');
            }
        });
    }
};
