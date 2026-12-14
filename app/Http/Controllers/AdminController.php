<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\Funcionario;
use App\Models\LogAtividade;
use App\Models\Movimentacao;
use App\Models\TipoMovimentacao;
use App\Models\Unidade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    /**
     * Lista usuários/acessos com métricas de atividade, sessões ativas e KPIs gerais.
     */
    public function usuarios(Request $request)
    {
        $query = Funcionario::with('unidade')
            ->withCount([
                'movimentacoesCadastradas as total_acoes',
                'tokens as sessoes_ativas',
            ])
            ->withMax('tokens as ultimo_acesso', 'last_used_at')
            ->withMax('movimentacoesCadastradas as ultima_acao', 'created_at');

        if ($request->filled('busca')) {
            $termo = trim($request->busca);
            $somenteDigitos = preg_replace('/\D+/', '', $termo);

            $query->where(function ($q) use ($termo, $somenteDigitos) {
                $q->where('nome', 'like', "%{$termo}%")
                  ->orWhere('email', 'like', "%{$termo}%")
                  ->orWhere('setor', 'like', "%{$termo}%")
                  ->orWhere('cpf', 'like', "%{$termo}%");

                if ($somenteDigitos !== '') {
                    $q->orWhere('cpf', 'like', "%{$somenteDigitos}%");
                }
            });
        }

        if ($request->filled('nivel_acesso')) {
            $query->where('nivel_acesso', $request->nivel_acesso);
        }

        if ($request->filled('situacao')) {
            $query->where('situacao', $request->situacao);
        }

        $usuarios = $query
            ->orderByRaw("CASE WHEN nivel_acesso = 'superadmin' THEN 0 WHEN nivel_acesso = 'admin' THEN 1 ELSE 2 END")
            ->orderBy('nome')
            ->get();

        // KPIs gerais de controle
        $totalUsuarios = Funcionario::count();
        $ativos = Funcionario::where('situacao', 'ativo')->count();
        $bloqueadosInativos = $totalUsuarios - $ativos;
        $masters = Funcionario::where('nivel_acesso', 'superadmin')->count();
        $admins = Funcionario::whereIn('nivel_acesso', ['admin', 'superadmin'])->count();
        $operadores = Funcionario::where('nivel_acesso', 'operador')->count();
        $sessoesAtivas = DB::table('personal_access_tokens')
            ->where('tokenable_type', Funcionario::class)
            ->count();
        $acoes30Dias = Movimentacao::where('created_at', '>=', now()->subDays(30))->count();

        $unidades = Unidade::orderBy('nome')->get(['id', 'nome', 'tipo']);

        $setores = Equipamento::query()
            ->whereNotNull('setor')
            ->where('setor', '!=', '')
            ->distinct()
            ->pluck('setor')
            ->merge(
                Movimentacao::query()
                    ->whereNotNull('setor_destino')
                    ->where('setor_destino', '!=', '')
                    ->distinct()
                    ->pluck('setor_destino')
            )
            ->merge(
                Funcionario::query()
                    ->whereNotNull('setor')
                    ->where('setor', '!=', '')
                    ->distinct()
                    ->pluck('setor')
            )
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '' && strtoupper($s) !== 'N/A')
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return response()->json([
            'usuarios' => $usuarios,
            'unidades' => $unidades,
            'setores'  => $setores,
            'resumo' => [
                'total_usuarios'      => $totalUsuarios,
                'ativos'              => $ativos,
                'bloqueados_inativos' => $bloqueadosInativos,
                'masters'             => $masters,
                'admins'              => $admins,
                'operadores'          => $operadores,
                'sessoes_ativas'      => $sessoesAtivas,
                'acoes_30_dias'       => $acoes30Dias,
            ],
        ], 200);
    }

    /**
     * Cria um novo acesso/usuário no sistema.
     */
    public function criarUsuario(Request $request)
    {
        $request->merge([
            'cpf' => preg_replace('/\D+/', '', (string) $request->input('cpf', '')),
            'email' => $request->filled('email') ? trim((string) $request->input('email')) : null,
        ]);

        $dados = $request->validate([
            'nome'         => 'required|string|max:255',
            'cpf'          => [
                'required',
                'digits:11',
                'unique:funcionarios,cpf',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (!$this->cpfValido((string) $value)) {
                        $fail('O CPF informado é inválido. Verifique os dígitos.');
                    }
                },
            ],
            'email'        => 'nullable|email|max:255|unique:funcionarios,email',
            'unidade_id'   => 'nullable|integer|exists:unidades,id',
            'setor'        => 'nullable|string|max:255',
            'tipo_usuario' => 'required|in:PGE,TI',
            'nivel_acesso' => 'required|in:admin,operador',
            'situacao'     => 'required|in:ativo,inativo,admitido,bloqueado',
            'senha'        => 'required|string|min:6|max:100',
        ], [
            'cpf.digits'     => 'O CPF deve conter exatamente 11 dígitos numéricos.',
            'cpf.unique'     => 'Já existe um usuário cadastrado com este CPF.',
            'email.unique'   => 'Já existe um usuário cadastrado com este e-mail.',
            'senha.min'      => 'A senha deve ter no mínimo 6 caracteres.',
            'unidade_id.exists' => 'Selecione uma unidade válida.',
        ]);

        $unidadeId = $dados['unidade_id'] ?? Unidade::value('id') ?? 1;
        $perfilId = $this->resolverPerfilId($dados['nivel_acesso']);

        $funcionario = Funcionario::create([
            'nome'         => trim($dados['nome']),
            'cpf'          => $dados['cpf'],
            'email'        => $dados['email'],
            'unidade_id'   => $unidadeId,
            'setor'        => !empty($dados['setor']) ? trim($dados['setor']) : null,
            'tipo_usuario' => $dados['tipo_usuario'],
            'nivel_acesso' => $dados['nivel_acesso'],
            'perfil_id'    => $perfilId,
            'situacao'     => $dados['situacao'],
            'senha'        => Hash::make($dados['senha']),
        ]);

        if ($request->user()) {
            $setorInfo = $funcionario->setor ? ", setor: {$funcionario->setor}" : '';
            LogAtividade::create([
                'funcionario_ti_id' => $request->user()->id,
                'tipo_acao'         => 'Criação de Usuário',
                'detalhes'          => "Criou o acesso de {$funcionario->nome} (perfil: {$funcionario->nivel_acesso}, situação: {$funcionario->situacao}{$setorInfo}).",
            ]);
        }

        return response()->json([
            'message' => 'Usuário criado com sucesso!',
            'usuario' => $funcionario->load('unidade'),
        ], 201);
    }

    /**
     * Atualiza dados cadastrais, perfil de acesso e situação de um usuário.
     */
    public function atualizarUsuario(Request $request, $id)
    {
        $funcionario = Funcionario::find($id);

        if (!$funcionario) {
            return response()->json(['message' => 'Usuário não encontrado.'], 404);
        }

        if ($request->has('cpf')) {
            $request->merge([
                'cpf' => preg_replace('/\D+/', '', (string) $request->input('cpf', '')),
            ]);
        }
        if ($request->has('email')) {
            $request->merge([
                'email' => $request->filled('email') ? trim((string) $request->input('email')) : null,
            ]);
        }

        $dados = $request->validate([
            'nome'         => 'sometimes|required|string|max:255',
            'cpf'          => [
                'sometimes',
                'required',
                'digits:11',
                'unique:funcionarios,cpf,' . $id,
                function (string $attribute, mixed $value, \Closure $fail) use ($funcionario) {
                    $novoCpf = (string) $value;
                    // Permite manter um CPF legado já existente caso o admin esteja editando apenas outros campos
                    if ($novoCpf !== (string) $funcionario->cpf && !$this->cpfValido($novoCpf)) {
                        $fail('O CPF informado é inválido. Verifique os dígitos.');
                    }
                },
            ],
            'email'        => 'sometimes|nullable|email|max:255|unique:funcionarios,email,' . $id,
            'unidade_id'   => 'sometimes|nullable|integer|exists:unidades,id',
            'setor'        => 'sometimes|nullable|string|max:255',
            'tipo_usuario' => 'sometimes|required|in:PGE,TI',
            'nivel_acesso' => 'sometimes|required|in:admin,operador',
            'situacao'     => 'sometimes|required|in:ativo,inativo,admitido,bloqueado',
        ], [
            'cpf.digits'   => 'O CPF deve conter exatamente 11 dígitos numéricos.',
            'cpf.unique'   => 'Já existe outro usuário cadastrado com este CPF.',
            'email.unique' => 'Já existe outro usuário cadastrado com este e-mail.',
        ]);

        $usuarioLogado = $request->user();

        // Blindagem Break-Glass: nenhum admin comum pode alterar uma conta Master (Nível 100)
        if ($funcionario->isMaster() && (!$usuarioLogado || !$usuarioLogado->isMaster())) {
            return response()->json([
                'message' => 'Conta protegida (Master — Nível 100). Administradores não possuem autoridade sobre este acesso.',
            ], 403);
        }

        // Mesmo o próprio Master não pode rebaixar ou bloquear sua conta pela tela web (gerido via CLI)
        if ($funcionario->isMaster()) {
            unset($dados['nivel_acesso']);
            if (isset($dados['situacao']) && $dados['situacao'] !== 'ativo') {
                return response()->json([
                    'message' => 'A situação da conta Master (Nível 100) só pode ser alterada pelo terminal do servidor.',
                ], 422);
            }
        }

        $novoNivel = $dados['nivel_acesso'] ?? $funcionario->nivel_acesso;
        $novaSituacao = $dados['situacao'] ?? $funcionario->situacao;

        // Impede auto-rebaixamento ou auto-bloqueio do administrador logado
        if ($usuarioLogado && (int) $usuarioLogado->id === (int) $funcionario->id) {
            if (!in_array($novoNivel, ['admin', 'superadmin'], true)) {
                return response()->json([
                    'message' => 'Você não pode remover seu próprio privilégio de administrador.',
                ], 422);
            }
            if ($novaSituacao !== 'ativo') {
                return response()->json([
                    'message' => 'Você não pode bloquear ou inativar sua própria conta.',
                ], 422);
            }
        }

        // Impede deixar o sistema sem nenhum administrador ativo
        if (
            $funcionario->isAdminOuSuperior()
            && $funcionario->situacao === 'ativo'
            && (!in_array($novoNivel, ['admin', 'superadmin'], true) || $novaSituacao !== 'ativo')
        ) {
            $outrosAdminsAtivos = Funcionario::where('id', '!=', $funcionario->id)
                ->whereIn('nivel_acesso', ['admin', 'superadmin'])
                ->where('situacao', 'ativo')
                ->count();

            if ($outrosAdminsAtivos === 0) {
                return response()->json([
                    'message' => 'Não é possível remover ou bloquear o último administrador ativo do sistema.',
                ], 422);
            }
        }

        DB::beginTransaction();
        try {
            if (isset($dados['nome'])) {
                $dados['nome'] = trim($dados['nome']);
            }
            if (array_key_exists('setor', $dados)) {
                $dados['setor'] = !empty($dados['setor']) ? trim((string) $dados['setor']) : null;
            }
            if (array_key_exists('unidade_id', $dados) && empty($dados['unidade_id'])) {
                unset($dados['unidade_id']);
            }
            if (isset($dados['nivel_acesso'])) {
                $dados['perfil_id'] = $this->resolverPerfilId($dados['nivel_acesso']);
            }

            $funcionario->fill($dados);
            $camposAlterados = array_values(array_diff(array_keys($funcionario->getDirty()), ['perfil_id']));
            $funcionario->save();

            $tokensRevogados = 0;
            if ($novaSituacao !== 'ativo') {
                $tokensRevogados = $funcionario->tokens()->delete();
            }

            if ($usuarioLogado && (!empty($camposAlterados) || $tokensRevogados > 0)) {
                $listaCampos = !empty($camposAlterados) ? implode(', ', $camposAlterados) : 'situação';
                $detalhesEdicao = "Atualizou o cadastro de {$funcionario->nome} (campos: {$listaCampos}; perfil: {$funcionario->nivel_acesso}; situação: {$funcionario->situacao}).";
                if ($tokensRevogados > 0) {
                    $detalhesEdicao .= " {$tokensRevogados} sessão(ões) encerrada(s).";
                }
                LogAtividade::create([
                    'funcionario_ti_id' => $usuarioLogado->id,
                    'tipo_acao'         => 'Edição de Usuário',
                    'detalhes'          => $detalhesEdicao,
                ]);
            }

            DB::commit();

            $msg = 'Usuário atualizado com sucesso!';
            if ($tokensRevogados > 0) {
                $msg .= " {$tokensRevogados} sessão(ões) ativa(s) foram encerradas.";
            }

            return response()->json([
                'message' => $msg,
                'usuario' => $funcionario->fresh('unidade'),
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao atualizar usuário.',
                'erro'    => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Redefine a senha de um usuário e opcionalmente encerra sessões ativas.
     */
    public function redefinirSenha(Request $request, $id)
    {
        $funcionario = Funcionario::find($id);

        if (!$funcionario) {
            return response()->json(['message' => 'Usuário não encontrado.'], 404);
        }

        if ($funcionario->isMaster() && (!$request->user() || !$request->user()->isMaster())) {
            return response()->json([
                'message' => 'Conta protegida (Master — Nível 100). Administradores não possuem autoridade para redefinir esta senha.',
            ], 403);
        }

        $dados = $request->validate([
            'senha'           => 'required|string|min:6|max:100',
            'revogar_sessoes' => 'sometimes|boolean',
        ], [
            'senha.min' => 'A nova senha deve ter no mínimo 6 caracteres.',
        ]);

        $funcionario->update([
            'senha' => Hash::make($dados['senha']),
        ]);

        $revogar = $dados['revogar_sessoes'] ?? true;
        $tokensRevogados = 0;

        if ($revogar) {
            $usuarioLogado = $request->user();
            if ($usuarioLogado && (int) $usuarioLogado->id === (int) $funcionario->id) {
                // Mantém apenas o token da sessão atual se o admin redefinir a própria senha
                $tokenAtualId = $usuarioLogado->currentAccessToken()?->id;
                $tokensRevogados = $funcionario->tokens()
                    ->when($tokenAtualId, fn ($q) => $q->where('id', '!=', $tokenAtualId))
                    ->delete();
            } else {
                $tokensRevogados = $funcionario->tokens()->delete();
            }
        }

        if ($request->user()) {
            $detalhesSenha = "Redefiniu a senha de {$funcionario->nome} pelo Painel Admin.";
            if ($tokensRevogados > 0) {
                $detalhesSenha .= " {$tokensRevogados} sessão(ões) encerrada(s).";
            }
            LogAtividade::create([
                'funcionario_ti_id' => $request->user()->id,
                'tipo_acao'         => 'Redefinição de Senha',
                'detalhes'          => $detalhesSenha,
            ]);
        }

        return response()->json([
            'message' => 'Senha redefinida com sucesso!' . ($tokensRevogados > 0 ? " {$tokensRevogados} sessão(ões) encerrada(s)." : ''),
        ], 200);
    }

    /**
     * Revoga todos os tokens ativos (Sanctum) de um usuário.
     */
    public function revogarSessoes(Request $request, $id)
    {
        $funcionario = Funcionario::find($id);

        if (!$funcionario) {
            return response()->json(['message' => 'Usuário não encontrado.'], 404);
        }

        $usuarioLogado = $request->user();

        if ($funcionario->isMaster() && (!$usuarioLogado || !$usuarioLogado->isMaster())) {
            return response()->json([
                'message' => 'Conta protegida (Master — Nível 100). Administradores não possuem autoridade para revogar sessões deste acesso.',
            ], 403);
        }

        if ($usuarioLogado && (int) $usuarioLogado->id === (int) $funcionario->id) {
            $tokenAtualId = $usuarioLogado->currentAccessToken()?->id;
            $removidos = $funcionario->tokens()
                ->when($tokenAtualId, fn ($q) => $q->where('id', '!=', $tokenAtualId))
                ->delete();

            if ($removidos > 0) {
                LogAtividade::create([
                    'funcionario_ti_id' => $usuarioLogado->id,
                    'tipo_acao'         => 'Revogação de Sessões',
                    'detalhes'          => "Encerrou {$removidos} outra(s) sessão(ões) ativa(s) da própria conta.",
                ]);
            }

            return response()->json([
                'message' => $removidos > 0
                    ? "{$removidos} outra(s) sessão(ões) sua(s) encerrada(s)."
                    : 'Você não possui outras sessões ativas além da atual.',
            ], 200);
        }

        $removidos = $funcionario->tokens()->delete();

        if ($usuarioLogado && $removidos > 0) {
            LogAtividade::create([
                'funcionario_ti_id' => $usuarioLogado->id,
                'tipo_acao'         => 'Revogação de Sessões',
                'detalhes'          => "Encerrou {$removidos} sessão(ões) ativa(s) de {$funcionario->nome}.",
            ]);
        }

        return response()->json([
            'message' => $removidos > 0
                ? "{$removidos} sessão(ões) ativa(s) encerrada(s) para {$funcionario->nome}."
                : "{$funcionario->nome} não possuía sessões ativas.",
        ], 200);
    }

    /**
     * Retorna histórico detalhado de ações realizadas por (ou solicitadas por) um usuário específico.
     */
    public function atividadesUsuario($id)
    {
        $funcionario = Funcionario::with('unidade')->find($id);

        if (!$funcionario) {
            return response()->json(['message' => 'Usuário não encontrado.'], 404);
        }

        $atividades = Movimentacao::with(['tipo', 'cadastrador', 'solicitante', 'itens.equipamento'])
            ->where(function ($q) use ($funcionario) {
                $q->where('cadastrador_id', $funcionario->id)
                  ->orWhere('solicitante_id', $funcionario->id)
                  ->orWhere('solicitante_nome', $funcionario->nome);
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get();

        $totalExecutadas = Movimentacao::where('cadastrador_id', $funcionario->id)->count();
        $totalSolicitadas = Movimentacao::where(function ($q) use ($funcionario) {
            $q->where('solicitante_id', $funcionario->id)
              ->orWhere('solicitante_nome', $funcionario->nome);
        })->count();

        $porTipo = Movimentacao::join('tipos_movimentacao', 'tipos_movimentacao.id', '=', 'movimentacoes.tipo_movimentacao_id')
            ->where('movimentacoes.cadastrador_id', $funcionario->id)
            ->select('tipos_movimentacao.nome as tipo', DB::raw('COUNT(*) as total'))
            ->groupBy('tipos_movimentacao.nome')
            ->orderByDesc('total')
            ->get();

        return response()->json([
            'usuario'        => $funcionario,
            'resumo_usuario' => [
                'total_executadas'  => $totalExecutadas,
                'total_solicitadas' => $totalSolicitadas,
                'por_tipo'          => $porTipo,
            ],
            'atividades'     => $atividades,
        ], 200);
    }

    /**
     * Visão geral filtrável de todas as atividades, movimentações e solicitações do sistema.
     */
    public function atividades(Request $request)
    {
        $perPage = min(max((int) $request->query('per_page', 20), 5), 100);

        $query = Movimentacao::with(['tipo', 'cadastrador', 'solicitante', 'itens.equipamento']);

        if ($request->filled('usuario_id')) {
            $query->where('cadastrador_id', (int) $request->usuario_id);
        }

        if ($request->filled('solicitante')) {
            $termoSolic = trim($request->solicitante);
            $query->where(function ($q) use ($termoSolic) {
                $q->where('solicitante_nome', 'like', "%{$termoSolic}%")
                  ->orWhereHas('solicitante', function ($qs) use ($termoSolic) {
                      $qs->where('nome', 'like', "%{$termoSolic}%");
                  });
            });
        }

        if ($request->filled('tipo_id')) {
            $query->where('tipo_movimentacao_id', (int) $request->tipo_id);
        }

        if ($request->filled('equipamento')) {
            $termoEq = trim($request->equipamento);
            $query->whereHas('itens.equipamento', function ($qe) use ($termoEq) {
                $qe->withTrashed()->where(function ($sub) use ($termoEq) {
                    $sub->where('hostname', 'like', "%{$termoEq}%")
                        ->orWhere('nome', 'like', "%{$termoEq}%")
                        ->orWhere('numero_patrimonio', 'like', "%{$termoEq}%");
                });
            });
        }

        if ($request->filled('data_inicio')) {
            $query->whereDate('created_at', '>=', $request->data_inicio);
        }

        if ($request->filled('data_fim')) {
            $query->whereDate('created_at', '<=', $request->data_fim);
        }

        $paginacao = $query
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        // Rankings resumidos para controle gerencial
        $topOperadores = Movimentacao::join('funcionarios', 'funcionarios.id', '=', 'movimentacoes.cadastrador_id')
            ->select('funcionarios.id', 'funcionarios.nome', 'funcionarios.nivel_acesso', DB::raw('COUNT(movimentacoes.id) as total'))
            ->groupBy('funcionarios.id', 'funcionarios.nome', 'funcionarios.nivel_acesso')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $topSolicitantes = Movimentacao::whereNotNull('solicitante_nome')
            ->where('solicitante_nome', '!=', '')
            ->select('solicitante_nome as nome', DB::raw('COUNT(*) as total'))
            ->groupBy('solicitante_nome')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $usuariosLista = Funcionario::orderBy('nome')->get(['id', 'nome', 'nivel_acesso']);
        $tiposLista = TipoMovimentacao::orderBy('nome')->get(['id', 'nome']);

        return response()->json([
            'paginacao' => $paginacao,
            'destaques' => [
                'top_operadores'   => $topOperadores,
                'top_solicitantes' => $topSolicitantes,
            ],
            'filtros_opcoes' => [
                'usuarios' => $usuariosLista,
                'tipos'    => $tiposLista,
            ],
        ], 200);
    }

    /**
     * Valida CPF brasileiro (11 dígitos, bloqueio de sequências repetidas e dígitos verificadores módulo 11).
     */
    private function cpfValido(string $cpf): bool
    {
        $cpf = preg_replace('/\D+/', '', $cpf);

        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $cpf[$i] * (($t + 1) - $i);
            }
            $digito = ((10 * $soma) % 11) % 10;
            if ((int) $cpf[$t] !== $digito) {
                return false;
            }
        }

        return true;
    }

    /**
     * Garante sincronia de perfil_id com nivel_acesso na tabela perfis_acesso.
     */
    private function resolverPerfilId(string $nivelAcesso): int
    {
        $desejado = in_array($nivelAcesso, ['admin', 'superadmin'], true) ? 1 : 2;
        if (DB::table('perfis_acesso')->where('id', $desejado)->exists()) {
            return $desejado;
        }

        $primeiro = DB::table('perfis_acesso')->value('id');
        return $primeiro ? (int) $primeiro : $desejado;
    }
}
