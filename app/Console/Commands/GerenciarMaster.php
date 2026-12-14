<?php

namespace App\Console\Commands;

use App\Models\Funcionario;
use App\Models\LogAtividade;
use App\Models\Unidade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class GerenciarMaster extends Command
{
    protected $signature = 'gintech:master
                            {acao? : Ação desejada: listar, criar, promover, senha ou desbloquear}
                            {--cpf= : CPF (11 dígitos) da conta Master}
                            {--nome= : Nome completo da nova conta Master}
                            {--email= : E-mail institucional (opcional)}
                            {--setor=GIN : Setor da conta Master}';

    protected $description = 'Gerencia contas Master / Break-Glass (Nível 100 — superadmin) exclusivamente via servidor.';

    public function handle(): int
    {
        $acao = strtolower((string) ($this->argument('acao') ?? ''));

        if ($acao === '') {
            $acao = $this->choice(
                'Selecione a operação para o acesso Master / Break-Glass (Nível 100)',
                ['listar', 'criar', 'promover', 'senha', 'desbloquear'],
                0
            );
        }

        return match ($acao) {
            'listar'      => $this->listarMasters(),
            'criar'       => $this->criarMaster(),
            'promover'    => $this->promoverExistente(),
            'senha'       => $this->redefinirSenhaMaster(),
            'desbloquear' => $this->desbloquearMaster(),
            default       => $this->acaoInvalida($acao),
        };
    }

    private function acaoInvalida(string $acao): int
    {
        $this->error("Ação inválida: '{$acao}'. Use: listar, criar, promover, senha ou desbloquear.");
        return Command::FAILURE;
    }

    private function listarMasters(): int
    {
        $masters = Funcionario::where('nivel_acesso', 'superadmin')
            ->orderBy('nome')
            ->get(['id', 'nome', 'cpf', 'email', 'setor', 'situacao', 'created_at']);

        if ($masters->isEmpty()) {
            $this->warn('Nenhuma conta Master / Break-Glass (Nível 100) cadastrada até o momento.');
            $this->line('Use: php artisan gintech:master criar   ou   php artisan gintech:master promover');
            return Command::SUCCESS;
        }

        $this->table(
            ['ID', 'Nome', 'CPF', 'E-mail', 'Setor', 'Situação'],
            $masters->map(fn (Funcionario $f) => [
                $f->id,
                $f->nome,
                $f->cpf,
                $f->email ?: '—',
                $f->setor ?: '—',
                $f->situacao,
            ])->all()
        );

        return Command::SUCCESS;
    }

    private function criarMaster(): int
    {
        $nome = trim((string) ($this->option('nome') ?: $this->ask('Nome completo da conta Master (ex.: Master Break-Glass GIN)')));
        if ($nome === '') {
            $this->error('O nome é obrigatório.');
            return Command::FAILURE;
        }

        $cpfRaw = (string) ($this->option('cpf') ?: $this->ask('CPF de login (11 dígitos numéricos)'));
        $cpf = preg_replace('/\D+/', '', $cpfRaw);
        if (strlen($cpf) !== 11) {
            $this->error('O CPF deve conter exatamente 11 dígitos numéricos.');
            return Command::FAILURE;
        }

        if (Funcionario::where('cpf', $cpf)->exists()) {
            $this->error("Já existe um usuário com o CPF {$cpf}. Use 'php artisan gintech:master promover --cpf={$cpf}' para promovê-lo.");
            return Command::FAILURE;
        }

        $email = $this->option('email');
        if ($email === null) {
            $email = $this->ask('E-mail institucional (opcional — pressione Enter para deixar vazio)', '');
        }
        $email = trim((string) $email) ?: null;

        if ($email && Funcionario::where('email', $email)->exists()) {
            $this->error("Já existe um usuário cadastrado com o e-mail {$email}.");
            return Command::FAILURE;
        }

        $setor = trim((string) ($this->option('setor') ?: 'GIN')) ?: 'GIN';

        $senha = $this->solicitarSenhaConfirmada();
        if ($senha === null) {
            return Command::FAILURE;
        }

        $unidadeId = Unidade::value('id') ?? 1;
        $perfilId = DB::table('perfis_acesso')->where('id', 1)->exists()
            ? 1
            : (int) (DB::table('perfis_acesso')->value('id') ?? 1);

        $master = Funcionario::create([
            'nome'         => $nome,
            'cpf'          => $cpf,
            'email'        => $email,
            'unidade_id'   => $unidadeId,
            'setor'        => $setor,
            'tipo_usuario' => 'TI',
            'nivel_acesso' => 'superadmin',
            'perfil_id'    => $perfilId,
            'situacao'     => 'ativo',
            'senha'        => Hash::make($senha),
        ]);

        LogAtividade::create([
            'funcionario_ti_id' => $master->id,
            'tipo_acao'         => 'Gestão Master (Nível 100)',
            'detalhes'          => "Conta Master / Break-Glass criada via terminal do servidor: {$master->nome} (CPF: {$master->cpf}).",
        ]);

        $this->info("Conta Master / Break-Glass (Nível 100) criada com sucesso!");
        $this->line("ID: {$master->id} | Nome: {$master->nome} | CPF: {$master->cpf}");
        return Command::SUCCESS;
    }

    private function promoverExistente(): int
    {
        $cpfRaw = (string) ($this->option('cpf') ?: $this->ask('CPF (11 dígitos) do usuário a promover para Nível 100'));
        $cpf = preg_replace('/\D+/', '', $cpfRaw);

        $funcionario = Funcionario::where('cpf', $cpf)->first();
        if (!$funcionario) {
            $this->error("Nenhum usuário encontrado com o CPF {$cpf}.");
            return Command::FAILURE;
        }

        if ($funcionario->isMaster()) {
            $this->info("{$funcionario->nome} já possui acesso Master (Nível 100).");
            return Command::SUCCESS;
        }

        if (!$this->confirm("Confirmar promoção de {$funcionario->nome} ({$funcionario->nivel_acesso}) para Master / Break-Glass (Nível 100)?")) {
            $this->warn('Operação cancelada.');
            return Command::SUCCESS;
        }

        $nivelAnterior = $funcionario->nivel_acesso;
        $funcionario->update([
            'nivel_acesso' => 'superadmin',
            'situacao'     => 'ativo',
        ]);

        LogAtividade::create([
            'funcionario_ti_id' => $funcionario->id,
            'tipo_acao'         => 'Gestão Master (Nível 100)',
            'detalhes'          => "Usuário {$funcionario->nome} promovido de '{$nivelAnterior}' para Master / Break-Glass (Nível 100) via terminal do servidor.",
        ]);

        $this->info("{$funcionario->nome} promovido para Master / Break-Glass (Nível 100) com sucesso!");
        return Command::SUCCESS;
    }

    private function redefinirSenhaMaster(): int
    {
        $master = $this->localizarMaster();
        if (!$master) {
            return Command::FAILURE;
        }

        $senha = $this->solicitarSenhaConfirmada();
        if ($senha === null) {
            return Command::FAILURE;
        }

        $master->update([
            'senha'    => Hash::make($senha),
            'situacao' => 'ativo',
        ]);
        $revogados = $master->tokens()->delete();

        LogAtividade::create([
            'funcionario_ti_id' => $master->id,
            'tipo_acao'         => 'Gestão Master (Nível 100)',
            'detalhes'          => "Senha da conta Master {$master->nome} redefinida via terminal do servidor ({$revogados} sessão(ões) revogada(s)).",
        ]);

        $this->info("Senha de {$master->nome} redefinida e {$revogados} sessão(ões) ativa(s) revogada(s).");
        return Command::SUCCESS;
    }

    private function desbloquearMaster(): int
    {
        $master = $this->localizarMaster();
        if (!$master) {
            return Command::FAILURE;
        }

        $master->update(['situacao' => 'ativo']);

        LogAtividade::create([
            'funcionario_ti_id' => $master->id,
            'tipo_acao'         => 'Gestão Master (Nível 100)',
            'detalhes'          => "Conta Master {$master->nome} reativada/desbloqueada via terminal do servidor.",
        ]);

        $this->info("Conta Master {$master->nome} está ativa e desbloqueada.");
        return Command::SUCCESS;
    }

    private function localizarMaster(): ?Funcionario
    {
        $cpfOpt = $this->option('cpf');
        if ($cpfOpt) {
            $cpf = preg_replace('/\D+/', '', (string) $cpfOpt);
            $master = Funcionario::where('cpf', $cpf)->where('nivel_acesso', 'superadmin')->first();
            if (!$master) {
                $this->error("Nenhuma conta Master encontrada com o CPF {$cpf}.");
            }
            return $master;
        }

        $masters = Funcionario::where('nivel_acesso', 'superadmin')->orderBy('nome')->get();
        if ($masters->isEmpty()) {
            $this->error('Nenhuma conta Master (Nível 100) cadastrada.');
            return null;
        }
        if ($masters->count() === 1) {
            return $masters->first();
        }

        $opcoes = $masters->mapWithKeys(fn (Funcionario $m) => [$m->cpf => "{$m->nome} (CPF: {$m->cpf})"])->all();
        $escolhido = $this->choice('Selecione a conta Master', array_values($opcoes));
        $cpf = array_search($escolhido, $opcoes, true);

        return $masters->firstWhere('cpf', $cpf);
    }

    private function solicitarSenhaConfirmada(): ?string
    {
        $senha = (string) $this->secret('Informe a senha (mínimo 8 caracteres recomendado, mínimo 6 obrigatório)');
        if (strlen($senha) < 6) {
            $this->error('A senha deve ter no mínimo 6 caracteres.');
            return null;
        }

        $confirmacao = (string) $this->secret('Confirme a senha');
        if ($senha !== $confirmacao) {
            $this->error('As senhas não conferem.');
            return null;
        }

        return $senha;
    }
}
