<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            $table->string('ultimo_acesso_login')->nullable()->after('usuario_cargo');
            $table->string('ultimo_acesso_nome')->nullable()->after('ultimo_acesso_login');
            $table->string('ultimo_acesso_email')->nullable()->after('ultimo_acesso_nome');
            $table->string('ultimo_acesso_cargo')->nullable()->after('ultimo_acesso_email');
            $table->timestamp('ultimo_acesso_em')->nullable()->after('ultimo_acesso_cargo');
        });

        Schema::create('equipamento_acesso_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipamento_id')->constrained('equipamentos')->cascadeOnDelete();
            $table->string('usuario_login')->nullable()->index();
            $table->string('usuario_nome')->nullable();
            $table->string('usuario_email')->nullable();
            $table->string('usuario_cargo')->nullable();
            $table->string('tipo_evento', 50); // Acesso Inicial, Novo Acesso, Retorno do Principal, Troca de Principal, Vínculo por Movimentação
            $table->boolean('eh_usuario_principal')->default(false);
            $table->string('origem', 30)->default('inventario_ad'); // inventario_ad, manual, movimentacao
            $table->string('observacao', 500)->nullable();
            $table->foreignId('registrado_por_id')->nullable()->constrained('funcionarios')->nullOnDelete();
            $table->timestamp('data_coleta')->nullable()->index();
            $table->timestamps();

            $table->index(['equipamento_id', 'created_at']);
            $table->index(['equipamento_id', 'data_coleta']);
        });

        Schema::create('equipamento_monitor_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipamento_id')->constrained('equipamentos')->cascadeOnDelete();
            $table->string('tipo_evento', 50); // Troca de Monitor, Alteração de Ordem, Monitor Conectado, Monitor Removido
            $table->unsignedTinyInteger('posicao_anterior')->nullable();
            $table->unsignedTinyInteger('posicao_nova')->nullable();
            $table->json('monitor_anterior')->nullable();
            $table->json('monitor_novo')->nullable();
            $table->foreignId('equipamento_relacionado_id')->nullable()->constrained('equipamentos')->nullOnDelete();
            $table->text('detalhes')->nullable();
            $table->timestamp('data_coleta')->nullable()->index();
            $table->timestamps();

            $table->index(['equipamento_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipamento_monitor_logs');
        Schema::dropIfExists('equipamento_acesso_logs');

        Schema::table('equipamento_especificacoes', function (Blueprint $table) {
            $table->dropColumn([
                'ultimo_acesso_login',
                'ultimo_acesso_nome',
                'ultimo_acesso_email',
                'ultimo_acesso_cargo',
                'ultimo_acesso_em',
            ]);
        });
    }
};
