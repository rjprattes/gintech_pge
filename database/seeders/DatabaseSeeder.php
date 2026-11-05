<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Organização (PGE-ES)
        DB::table('organizacoes')->updateOrInsert(
            ['id' => 1],
            [
                'nome_fantasia' => 'PGE-ES', 
                'razao_social' => 'Procuradoria Geral do Estado do Espírito Santo', 
                'cnpj' => '27471167000135', 
                'created_at' => now(), 
                'updated_at' => now()
            ]
        );

        // 2. Unidade (Sede)
        DB::table('unidades')->updateOrInsert(
            ['id' => 1],
            [
                'organizacao_id' => 1, 
                'nome' => 'Sede PGE', 
                'tipo' => 'Matriz', 
                'created_at' => now(), 
                'updated_at' => now()
            ]
        );

        // 3. Perfis de Acesso
        DB::table('perfis_acesso')->updateOrInsert(['id' => 1], ['nome' => 'Administrador', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('perfis_acesso')->updateOrInsert(['id' => 2], ['nome' => 'Operador', 'created_at' => now(), 'updated_at' => now()]);

        // 4. Funcionário Administrador (Com senha Criptografada)
        DB::table('funcionarios')->updateOrInsert(
            ['cpf' => '12345678900'],
            [
                'unidade_id' => 1,
                'nome' => 'Administrador do Sistema',
                'senha' => Hash::make('admin123'), // O Laravel transforma isto na Hash do Bcrypt!
                'perfil_id' => 1,
                'tipo_usuario' => 'TI',
                'situacao' => 'ativo',
                'email' => 'admin@pge.es.gov.br',
                'nivel_acesso' => 'admin',
                'created_at' => now(),
                'updated_at' => now()
            ]
        );
        // 5. Funcionário Operador (Nível 2)
        DB::table('funcionarios')->updateOrInsert(
            ['cpf' => '98765432100'], // Um CPF diferente para o operador
            [
                'unidade_id' => 1,
                'nome' => 'Operador do Sistema',
                'senha' => Hash::make('operador123'), // Senha criptografada
                'perfil_id' => 2, // 2 = Operador
                'tipo_usuario' => 'PGE',
                'situacao' => 'ativo',
                'email' => 'operador@pge.es.gov.br',
                'nivel_acesso' => 'operador', // Mantendo a compatibilidade do sistema
                'created_at' => now(),
                'updated_at' => now()
            ]
        );

        // 6. Tipos de Movimentação (Sincronizados com os Status dos Equipamentos)
        DB::table('tipos_movimentacao')->updateOrInsert(
            ['id' => 1], 
            ['nome' => 'Ativo', 'created_at' => now(), 'updated_at' => now()]
        );
        
        DB::table('tipos_movimentacao')->updateOrInsert(
            ['id' => 2], 
            ['nome' => 'Manutenção', 'created_at' => now(), 'updated_at' => now()]
        );
        
        DB::table('tipos_movimentacao')->updateOrInsert(
            ['id' => 3], 
            ['nome' => 'Inativo', 'created_at' => now(), 'updated_at' => now()]
        );

        DB::table('tipos_movimentacao')->updateOrInsert(
            ['id' => 4], 
            ['nome' => 'Transferido', 'created_at' => now(), 'updated_at' => now()]
        );
    }
}