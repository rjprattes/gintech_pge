<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\LogAtividade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PerfilController extends Controller
{
    /**
     * Retorna os dados do usuário autenticado e as máquinas vinculadas a ele pelo inventário AD.
     */
    public function show(Request $request)
    {
        $funcionario = $request->user()->load('unidade');

        $email = trim((string) ($funcionario->email ?? ''));
        $nome = trim((string) ($funcionario->nome ?? ''));

        $maquinas = collect();

        if ($email !== '' || $nome !== '') {
            $maquinas = Equipamento::with(['especificacao', 'monitores'])
                ->whereHas('especificacao', function ($q) use ($email, $nome) {
                    $q->where(function ($sub) use ($email, $nome) {
                        if ($email !== '') {
                            $sub->whereRaw('LOWER(usuario_email) = ?', [mb_strtolower($email)]);
                        }
                        if ($nome !== '') {
                            if ($email !== '') {
                                $sub->orWhereRaw('LOWER(usuario_nome) = ?', [mb_strtolower($nome)]);
                            } else {
                                $sub->whereRaw('LOWER(usuario_nome) = ?', [mb_strtolower($nome)]);
                            }
                        }
                    });
                })
                ->orderByRaw('COALESCE(hostname, nome)')
                ->get();

            $maquinas->each(function (Equipamento $eq) use ($funcionario) {
                $ocultarEsp = [];
                if (!$funcionario->isMaster()) {
                    $ocultarEsp[] = 'endereco_ip';
                }
                if (!$funcionario->isAdminOuSuperior()) {
                    $ocultarEsp[] = 'softwares_instalados';
                }
                if (!empty($ocultarEsp)) {
                    $eq->especificacao?->makeHidden($ocultarEsp);
                }
                if (!$funcionario->isMaster() && is_array($eq->detalhes_almoxarifado) && array_key_exists('ip_rede', $eq->detalhes_almoxarifado)) {
                    $det = $eq->detalhes_almoxarifado;
                    unset($det['ip_rede']);
                    $eq->setAttribute('detalhes_almoxarifado', empty($det) ? null : $det);
                }
            });
        }

        $sessoesAtivas = $funcionario->tokens()->count();

        // Prioriza o cargo cadastrado manualmente no funcionário; se vazio, busca automaticamente da coleta do AD
        $cargoResolvido = trim((string) ($funcionario->cargo ?? ''));
        if ($cargoResolvido === '' || strtoupper($cargoResolvido) === 'N/A') {
            $cargoAd = $maquinas
                ->map(fn (Equipamento $eq) => trim((string) ($eq->especificacao?->usuario_cargo ?? '')))
                ->first(fn (string $c) => $c !== '' && strtoupper($c) !== 'N/A');
            $cargoResolvido = $cargoAd ?: null;
        }

        return response()->json([
            'perfil' => [
                'id'           => $funcionario->id,
                'nome'         => $funcionario->nome,
                'cpf'          => $funcionario->cpf,
                'email'        => $funcionario->email,
                'setor'        => $funcionario->setor,
                'cargo'        => $cargoResolvido,
                'unidade'      => $funcionario->unidade?->nome,
                'tipo_usuario' => $funcionario->tipo_usuario,
                'nivel_acesso' => $funcionario->nivel_acesso,
                'situacao'     => $funcionario->situacao,
                'created_at'   => $funcionario->created_at,
            ],
            'sessoes_ativas' => $sessoesAtivas,
            'maquinas'       => $maquinas,
        ], 200);
    }

    /**
     * Permite ao próprio usuário autenticado alterar sua senha de acesso.
     */
    public function alterarSenha(Request $request)
    {
        $funcionario = $request->user();

        $dados = $request->validate([
            'senha_atual'            => 'required|string',
            'nova_senha'             => 'required|string|min:6|max:100|confirmed|different:senha_atual',
            'revogar_outras_sessoes' => 'sometimes|boolean',
        ], [
            'senha_atual.required' => 'Informe sua senha atual.',
            'nova_senha.required'  => 'Informe a nova senha.',
            'nova_senha.min'       => 'A nova senha deve ter no mínimo 6 caracteres.',
            'nova_senha.confirmed' => 'A confirmação da nova senha não confere.',
            'nova_senha.different' => 'A nova senha deve ser diferente da senha atual.',
        ]);

        if (!Hash::check($dados['senha_atual'], $funcionario->senha)) {
            return response()->json([
                'message' => 'A senha atual informada está incorreta.',
            ], 422);
        }

        $funcionario->update([
            'senha' => Hash::make($dados['nova_senha']),
        ]);

        $revogarOutras = $dados['revogar_outras_sessoes'] ?? true;
        $outrasEncerradas = 0;

        if ($revogarOutras) {
            $tokenAtualId = $funcionario->currentAccessToken()?->id;
            $outrasEncerradas = $funcionario->tokens()
                ->when($tokenAtualId, fn ($q) => $q->where('id', '!=', $tokenAtualId))
                ->delete();
        }

        $ip = $request->ip() ?: 'IP não identificado';
        $detalhesLog = "Usuário {$funcionario->nome} alterou a própria senha pelo Meu Perfil (IP: {$ip}).";
        if ($outrasEncerradas > 0) {
            $detalhesLog .= " {$outrasEncerradas} outra(s) sessão(ões) encerrada(s).";
        }
        LogAtividade::create([
            'funcionario_ti_id' => $funcionario->id,
            'tipo_acao'         => 'Alteração de Senha',
            'detalhes'          => $detalhesLog,
        ]);

        $msg = 'Sua senha foi alterada com sucesso!';
        if ($outrasEncerradas > 0) {
            $msg .= " {$outrasEncerradas} outra(s) sessão(ões) ativa(s) foram encerradas.";
        }

        return response()->json([
            'message'        => $msg,
            'sessoes_ativas' => $funcionario->tokens()->count(),
        ], 200);
    }
}
