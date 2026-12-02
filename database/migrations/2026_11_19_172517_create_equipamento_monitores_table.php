<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipamento_monitores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipamento_id')
                  ->constrained('equipamentos')
                  ->onDelete('cascade');

            $table->unsignedTinyInteger('posicao')->default(1); // 1, 2 ou 3
            $table->string('fabricante')->nullable();
            $table->string('modelo')->nullable();
            $table->string('numero_serie')->nullable();
            $table->string('raw_info')->nullable(); // Texto original do CSV para auditoria
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipamento_monitores');
    }
};