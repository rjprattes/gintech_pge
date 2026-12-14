<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\EquipamentoEspecificacao;
use App\Models\Funcionario;
use App\Models\Movimentacao;
use App\Models\TipoMovimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MovimentacaoController extends Controller
{
    /**
     * Retorna listas de sugestões (setores, solicitantes detalhados e categorias) para os formulários.
     */
    public function opcoes()
    {
        $setoresEquipamentos = Equipamento::query()
            ->whereNotNull('setor')
            ->where('setor', '!=', '')
            ->distinct()
            ->pluck('setor');

        $setoresMovimentacoes = Movimentacao::query()
            ->whereNotNull('setor_destino')
            ->where('setor_destino', '!=', '')
            ->distinct()
            ->pluck('setor_destino');

        $setoresFuncionarios = Funcionario::query()
            ->whereNotNull('setor')
            ->where('setor', '!=', '')
            ->distinct()
            ->pluck('setor');

        $setores = collect(['Almoxarifado'])
            ->merge($setoresEquipamentos)
            ->merge($setoresMovimentacoes)
            ->merge($setoresFuncionarios)
            ->map(fn ($s) => trim($s))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Solicitantes detalhados (priorizando cadastro de funcionários e complementando com AD)
        $mapaSolicitantes = [];

        $funcionarios = Funcionario::query()
            ->whereNotNull('nome')
            ->where('nome', '!=', '')
            ->orderBy('nome')
            ->get(['nome', 'email', 'setor']);

        foreach ($funcionarios as $f) {
            $nome = trim($f->nome);
            $email = trim((string) ($f->email ?? ''));
            $chave = $email !== '' ? 'e:' . mb_strtolower($email) : 'n:' . mb_strtolower($nome);
            $mapaSolicitantes[$chave] = [
                'nome'  => $nome,
                'email' => $email !== '' ? $email : null,
                'setor' => $f->setor ? trim($f->setor) : null,
            ];
        }

        $adRegistros = EquipamentoEspecificacao::with('equipamento:id,setor')
            ->whereNotNull('usuario_nome')
            ->where('usuario_nome', '!=', '')
            ->get(['equipamento_id', 'usuario_nome', 'usuario_email']);

        foreach ($adRegistros as $ad) {
            $nome = trim($ad->usuario_nome);
            $email = trim((string) ($ad->usuario_email ?? ''));
            $chaveEmail = $email !== '' ? 'e:' . mb_strtolower($email) : null;
            $chaveNome = 'n:' . mb_strtolower($nome);

            if ($chaveEmail && isset($mapaSolicitantes[$chaveEmail])) {
                continue;
            }
            // Evita duplicar pessoa já listada com o mesmo nome
            $jaExisteNome = false;
            foreach ($mapaSolicitantes as $k => $item) {
                if (mb_strtolower($item['nome']) === mb_strtolower($nome)) {
                    if (empty($item['email']) && $email !== '') {
                        $mapaSolicitantes[$k]['email'] = $email;
                    }
                    $jaExisteNome = true;
                    break;
                }
            }
            if ($jaExisteNome) {
                continue;
            }

            $mapaSolicitantes[$chaveEmail ?? $chaveNome] = [
                'nome'  => $nome,
                'email' => $email !== '' ? $email : null,
                'setor' => $ad->equipamento?->setor ? trim($ad->equipamento->setor) : null,
            ];
        }

        $solicitantesDetalhados = collect(array_values($mapaSolicitantes))
            ->sortBy(fn ($item) => mb_strtolower($item['nome']))
            ->values();

        $solicitantesMov = Movimentacao::query()
            ->whereNotNull('solicitante_nome')
            ->where('solicitante_nome', '!=', '')
            ->distinct()
            ->pluck('solicitante_nome');

        $solicitantes = $solicitantesDetalhados
            ->pluck('nome')
            ->merge($solicitantesMov)
            ->map(fn ($n) => trim($n))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return response()->json([
            'setores'                 => $setores,
            'solicitantes'            => $solicitantes,
            'solicitantes_detalhados' => $solicitantesDetalhados,
            'categorias_manutencao'   => [
                'Hardware',
                'Software / SO',
                'Rede / Conectividade',
                'Periférico',
                'Preventiva / Limpeza',
                'Outro',
            ],
            'motivos_baixa' => [
                'Obsoleto',
                'Defeito Irreparável',
                'Extravio / Furto',
                'Recolhimento / Doação',
                'Outro',
            ],
        ], 200);
    }

    /**
     * Registra uma nova movimentação categorizada, efetiva a atualização do equipamento
     * (incluindo baixa parcial de lotes no almoxarifado) e vincula o solicitante/e-mail.
     */
    public function store(Request $request)
    {
        if ($request->has('solicitante_email') && is_string($request->input('solicitante_email'))) {
            $email = trim($request->input('solicitante_email'));
            $request->merge(['solicitante_email' => $email === '' ? null : $email]);
        }

        $dados = $request->validate([
            'equipamento_id'        => 'required|integer|exists:equipamentos,id',
            'tipo'                  => 'required|in:transferencia,manutencao,retorno,baixa',
            'setor_destino'         => 'nullable|string|max:255|required_if:tipo,transferencia',
            'solicitante_nome'      => 'nullable|string|max:255',
            'solicitante_email'     => 'nullable|email|max:255',
            'categoria'             => 'nullable|string|max:255|required_if:tipo,manutencao,baixa',
            'motivo'                => 'nullable|string|max:2000',
            'status_transferencia'  => 'nullable|in:Transferido,Ativo,Em Estoque',
            'quantidade'            => 'nullable|integer|min:1|max:9999',
            'atualizar_responsavel' => 'sometimes|boolean',
        ], [
            'equipamento_id.required'   => 'Selecione um equipamento.',
            'tipo.required'             => 'Selecione o tipo de movimentação.',
            'setor_destino.required_if' => 'Informe o setor de destino para a transferência.',
            'categoria.required_if'     => 'Selecione a categoria ou motivo da movimentação.',
            'solicitante_email.email'   => 'Informe um e-mail válido para o solicitante.',
        ]);

        // Resolve vínculo do solicitante com funcionários ou AD
        $solicitanteNome = trim((string) ($dados['solicitante_nome'] ?? ''));
        $solicitanteEmail = trim((string) ($dados['solicitante_email'] ?? ''));
        $funcionarioSolicitante = null;

        if ($solicitanteEmail !== '') {
            $funcionarioSolicitante = Funcionario::whereRaw('LOWER(email) = ?', [mb_strtolower($solicitanteEmail)])->first();
        }
        if (!$funcionarioSolicitante && $solicitanteNome !== '') {
            $funcionarioSolicitante = Funcionario::whereRaw('LOWER(nome) = ?', [mb_strtolower($solicitanteNome)])->first();
        }
        if ($solicitanteNome === '' && $funcionarioSolicitante) {
            $solicitanteNome = $funcionarioSolicitante->nome;
        }
        if ($solicitanteEmail === '' && $funcionarioSolicitante?->email) {
            $solicitanteEmail = $funcionarioSolicitante->email;
        }

        $solicitanteNomeFinal = $solicitanteNome !== '' ? $solicitanteNome : null;
        $solicitanteEmailFinal = $solicitanteEmail !== '' ? $solicitanteEmail : null;

        DB::beginTransaction();
        try {
            $equipamento = Equipamento::lockForUpdate()->findOrFail($dados['equipamento_id']);

            $setorOrigem = $equipamento->setor;
            $statusAnterior = $equipamento->status;
            $quantidadeAtual = max(1, (int) ($equipamento->quantidade ?? 1));
            $ehLoteAlmoxarifado = $quantidadeAtual > 1
                && empty($equipamento->numero_patrimonio)
                && empty($equipamento->numero_serie);

            $qtdSolicitada = isset($dados['quantidade']) ? (int) $dados['quantidade'] : ($ehLoteAlmoxarifado ? 1 : $quantidadeAtual);

            if ($ehLoteAlmoxarifado && $qtdSolicitada > $quantidadeAtual) {
                DB::rollBack();
                return response()->json([
                    'message' => "Quantidade solicitada ({$qtdSolicitada}) excede o estoque disponível ({$quantidadeAtual}).",
                ], 422);
            }

            switch ($dados['tipo']) {
                case 'transferencia':
                    $nomeTipo = 'Transferência';
                    $novoStatus = $dados['status_transferencia'] ?? 'Transferido';
                    $novoSetor = trim($dados['setor_destino']);
                    break;

                case 'manutencao':
                    $nomeTipo = 'Manutenção';
                    $novoStatus = 'Em Manutenção';
                    $novoSetor = $equipamento->setor;
                    break;

                case 'retorno':
                    $nomeTipo = 'Retorno / Reativação';
                    $novoStatus = 'Ativo';
                    $novoSetor = !empty($dados['setor_destino'])
                        ? trim($dados['setor_destino'])
                        : $equipamento->setor;
                    break;

                case 'baixa':
                    $nomeTipo = 'Baixa / Inativação';
                    $novoStatus = 'Inativo';
                    $novoSetor = $equipamento->setor;
                    break;
            }

            $tipoMovimentacao = TipoMovimentacao::firstOrCreate(['nome' => $nomeTipo]);
            $cadastradorId = $request->user()?->id ?? 1;
            $agora = now();
            $atualizarResponsavel = ($dados['atualizar_responsavel'] ?? true)
                && in_array($dados['tipo'], ['transferencia', 'retorno'], true)
                && ($solicitanteNomeFinal !== null || $solicitanteEmailFinal !== null);

            $ehDesmembramentoLote = $ehLoteAlmoxarifado
                && in_array($dados['tipo'], ['transferencia', 'retorno', 'baixa'], true)
                && $qtdSolicitada < $quantidadeAtual;

            $equipamentoAlvo = $equipamento;
            $motivoFinal = !empty($dados['motivo']) ? trim($dados['motivo']) : null;

            if ($ehDesmembramentoLote) {
                // Abate o estoque do lote original e cria registro separado para a quantidade movimentada/entregue
                $restante = $quantidadeAtual - $qtdSolicitada;
                $equipamento->update(['quantidade' => $restante]);

                $equipamentoAlvo = Equipamento::create([
                    'nome'                  => $equipamento->nome,
                    'hostname'              => null,
                    'numero_patrimonio'     => null,
                    'numero_serie'          => null,
                    'tipo'                  => $equipamento->tipo,
                    'categoria'             => $equipamento->categoria,
                    'status'                => $novoStatus,
                    'setor'                 => $novoSetor,
                    'quantidade'            => $qtdSolicitada,
                    'detalhes_almoxarifado' => $equipamento->detalhes_almoxarifado,
                    'organizacao_id'        => $equipamento->organizacao_id,
                ]);

                $notaLote = "Retirado {$qtdSolicitada} un. do lote em estoque (saldo restante: {$restante} un.).";
                $motivoFinal = $motivoFinal ? "{$motivoFinal} — {$notaLote}" : $notaLote;
            } else {
                $equipamento->update([
                    'status' => $novoStatus,
                    'setor'  => $novoSetor,
                ]);
            }

            if ($atualizarResponsavel && $novoStatus !== 'Em Estoque') {
                $esp = EquipamentoEspecificacao::firstOrNew(['equipamento_id' => $equipamentoAlvo->id]);
                if ($solicitanteNomeFinal !== null) {
                    $esp->usuario_nome = $solicitanteNomeFinal;
                }
                if ($solicitanteEmailFinal !== null) {
                    $esp->usuario_email = $solicitanteEmailFinal;
                }
                $esp->save();
            } elseif ($novoStatus === 'Em Estoque') {
                // Devolvido ao estoque do almoxarifado: desvincula responsável anterior
                $esp = EquipamentoEspecificacao::where('equipamento_id', $equipamentoAlvo->id)->first();
                if ($esp) {
                    $esp->update([
                        'usuario_nome'  => null,
                        'usuario_email' => null,
                    ]);
                }
            }

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoMovimentacao->id,
                'cadastrador_id'        => $cadastradorId,
                'solicitante_id'        => $funcionarioSolicitante?->id,
                'solicitante_nome'      => $solicitanteNomeFinal,
                'solicitante_email'     => $solicitanteEmailFinal,
                'setor_origem'          => $setorOrigem,
                'setor_destino'         => $novoSetor,
                'status'                => 'Finalizado',
                'status_anterior'       => $statusAnterior,
                'status_novo'           => $novoStatus,
                'categoria'             => !empty($dados['categoria']) ? trim($dados['categoria']) : null,
                'motivo'                => $motivoFinal,
                'data_disponibilizacao' => $agora->toDateString(),
                'hora_disponibilizacao' => $agora->toTimeString(),
                'data_entrega'          => $agora->toDateString(),
                'hora_entrega'          => $agora->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamentoAlvo->id,
                'quantidade'     => $ehDesmembramentoLote ? $qtdSolicitada : $quantidadeAtual,
            ]);

            DB::commit();

            $equipamentoResposta = $equipamentoAlvo->fresh(['organizacao', 'especificacao', 'monitores']);
            if (!$request->user()?->isMaster() && $equipamentoResposta) {
                $equipamentoResposta->especificacao?->makeHidden(['endereco_ip']);
                if (is_array($equipamentoResposta->detalhes_almoxarifado) && array_key_exists('ip_rede', $equipamentoResposta->detalhes_almoxarifado)) {
                    $det = $equipamentoResposta->detalhes_almoxarifado;
                    unset($det['ip_rede']);
                    $equipamentoResposta->setAttribute('detalhes_almoxarifado', empty($det) ? null : $det);
                }
            }

            return response()->json([
                'message'      => $ehDesmembramentoLote
                    ? "Movimentação registrada! {$qtdSolicitada} un. entregue(s) e {$equipamento->quantidade} un. mantida(s) em estoque."
                    : 'Movimentação registrada com sucesso!',
                'movimentacao' => $movimentacao->load(['tipo', 'cadastrador']),
                'equipamento'  => $equipamentoResposta,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao registrar a movimentação.',
                'erro'    => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Lista o histórico cronológico de movimentações de um equipamento específico.
     */
    public function porEquipamento($id)
    {
        $equipamento = Equipamento::find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        $movimentacoes = Movimentacao::with(['tipo', 'cadastrador', 'solicitante'])
            ->whereHas('itens', function ($q) use ($id) {
                $q->where('equipamento_id', $id);
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'equipamento'   => $equipamento,
            'movimentacoes' => $movimentacoes,
        ], 200);
    }
}
