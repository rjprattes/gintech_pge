<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chamados', function (Blueprint $table) {
            $table->id();
            $table->string('numero_protocolo', 30)->unique();
            $table->foreignId('aberto_por_id')->constrained('funcionarios')->restrictOnDelete();
            $table->foreignId('atendido_por_id')->nullable()->constrained('funcionarios')->nullOnDelete();
            $table->foreignId('equipamento_id')->nullable()->constrained('equipamentos')->nullOnDelete();

            // Dados do solicitante (auto-preenchidos via AD / cadastro)
            $table->string('solicitante_nome');
            $table->string('solicitante_email')->nullable();
            $table->string('solicitante_cargo')->nullable();
            $table->string('setor_origem')->nullable()->index();
            $table->string('setor_destino')->nullable();

            // Detalhes do pedido
            $table->string('tipo_solicitacao', 80)->index();
            $table->json('itens_solicitados'); // [{ item, categoria, quantidade }]
            $table->text('motivo');
            $table->enum('prioridade', ['Normal', 'Urgente'])->default('Normal')->index();
            $table->enum('status', ['Aberto', 'Em Atendimento', 'Concluído', 'Cancelado'])->default('Aberto')->index();

            // Resolução
            $table->text('observacao_resolucao')->nullable();
            $table->timestamp('iniciado_em')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('notificacao_preferencias', function (Blueprint $table) {
            $table->boolean('notificar_novo_chamado')->default(true)->after('notificar_troca_monitor');
        });
    }

    public function down(): void
    {
        Schema::table('notificacao_preferencias', function (Blueprint $table) {
            $table->dropColumn('notificar_novo_chamado');
        });

        Schema::dropIfExists('chamados');
    }
};
