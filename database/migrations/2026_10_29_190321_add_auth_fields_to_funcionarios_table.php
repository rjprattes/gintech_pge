<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::table('funcionarios', function (Blueprint $table) {
            // Só cria o CPF se ele não existir
            if (!Schema::hasColumn('funcionarios', 'cpf')) {
                $table->string('cpf')->unique()->nullable()->after('nome');
            }
            
            // Só cria a senha se ela não existir
            if (!Schema::hasColumn('funcionarios', 'senha')) {
                $table->string('senha')->nullable()->after('cpf');
            }
            
            // Só cria o perfil_id e a chave estrangeira se não existirem
            if (!Schema::hasColumn('funcionarios', 'perfil_id')) {
                $table->unsignedBigInteger('perfil_id')->default(2)->after('senha');
                $table->foreign('perfil_id')->references('id')->on('perfis_acesso');
            }
        });
    }

    public function down()
    {
        Schema::table('funcionarios', function (Blueprint $table) {
            $table->dropForeign(['perfil_id']);
            $table->dropColumn(['cpf', 'senha', 'perfil_id']);
        });
    }
};
