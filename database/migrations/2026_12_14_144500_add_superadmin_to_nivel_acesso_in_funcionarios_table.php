<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE funcionarios MODIFY COLUMN nivel_acesso ENUM('superadmin', 'admin', 'operador') NOT NULL DEFAULT 'operador'");
    }

    public function down(): void
    {
        DB::table('funcionarios')
            ->where('nivel_acesso', 'superadmin')
            ->update(['nivel_acesso' => 'admin']);

        DB::statement("ALTER TABLE funcionarios MODIFY COLUMN nivel_acesso ENUM('admin', 'operador') NOT NULL DEFAULT 'operador'");
    }
};
