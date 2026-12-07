<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimentacoes', function (Blueprint $table) {
            $table->unsignedBigInteger('solicitante_id')->nullable()->change();

            if (!Schema::hasColumn('movimentacoes', 'solicitante_nome')) {
                $table->string('solicitante_nome')->nullable()->after('solicitante_id');
            }
            if (!Schema::hasColumn('movimentacoes', 'setor_origem')) {
                $table->string('setor_origem')->nullable()->after('cadastrador_id');
            }
            if (!Schema::hasColumn('movimentacoes', 'setor_destino')) {
                $table->string('setor_destino')->nullable()->after('setor_origem');
            }
            if (!Schema::hasColumn('movimentacoes', 'status_anterior')) {
                $table->string('status_anterior')->nullable()->after('status');
            }
            if (!Schema::hasColumn('movimentacoes', 'status_novo')) {
                $table->string('status_novo')->nullable()->after('status_anterior');
            }
            if (!Schema::hasColumn('movimentacoes', 'categoria')) {
                $table->string('categoria')->nullable()->after('status_novo');
            }
            if (!Schema::hasColumn('movimentacoes', 'motivo')) {
                $table->text('motivo')->nullable()->after('categoria');
            }
        });
    }

    public function down(): void
    {
        Schema::table('movimentacoes', function (Blueprint $table) {
            $table->dropColumn([
                'solicitante_nome',
                'setor_origem',
                'setor_destino',
                'status_anterior',
                'status_novo',
                'categoria',
                'motivo',
            ]);
        });
    }
};
