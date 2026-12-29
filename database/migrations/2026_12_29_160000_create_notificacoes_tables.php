<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificacao_preferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('funcionario_id')->unique()->constrained('funcionarios')->cascadeOnDelete();
            $table->boolean('ativo')->default(true);
            $table->boolean('notificar_novo_acesso')->default(true);
            $table->boolean('notificar_troca_monitor')->default(true);
            $table->unsignedInteger('expirar_apos_horas')->nullable()->default(168); // 7 dias por padrão; null = nunca expira
            $table->boolean('toast_ativo')->default(true);
            $table->unsignedSmallInteger('toast_duracao_segundos')->default(10); // 0 = até fechar manualmente
            $table->timestamp('marcado_tudo_lido_em')->nullable();
            $table->timestamps();
        });

        Schema::create('notificacao_leituras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('funcionario_id')->constrained('funcionarios')->cascadeOnDelete();
            $table->string('origem', 20); // 'acesso' | 'monitor'
            $table->unsignedBigInteger('referencia_id');
            $table->timestamp('lida_em')->nullable();
            $table->boolean('dispensada')->default(false);
            $table->timestamps();

            $table->unique(['funcionario_id', 'origem', 'referencia_id'], 'notificacao_leitura_unica');
            $table->index(['funcionario_id', 'dispensada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificacao_leituras');
        Schema::dropIfExists('notificacao_preferencias');
    }
};
