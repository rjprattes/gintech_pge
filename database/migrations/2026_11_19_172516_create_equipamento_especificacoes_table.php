<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipamento_especificacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipamento_id')
                  ->unique()
                  ->constrained('equipamentos')
                  ->onDelete('cascade');

            // Hardware
            $table->string('fabricante_modelo')->nullable();
            $table->string('bios')->nullable();
            $table->string('processador')->nullable();
            $table->string('ram_total')->nullable();
            $table->text('slots_memoria')->nullable();
            $table->text('placas_video')->nullable();
            $table->text('discos_fisicos')->nullable();
            $table->text('particoes_logicas')->nullable();

            // Contexto AD / Último Usuário
            $table->string('dominio_ad')->nullable();
            $table->string('usuario_login')->nullable();
            $table->string('usuario_nome')->nullable();
            $table->string('usuario_email')->nullable();
            $table->string('usuario_cargo')->nullable();

            // Metadados da Coleta
            $table->string('diretorio_arquivo')->nullable();
            $table->dateTime('data_coleta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipamento_especificacoes');
    }
};