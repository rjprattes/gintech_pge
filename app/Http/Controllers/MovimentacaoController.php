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
     * Retorna listas de sugestões (setores, solicitantes e categorias) para o formulário.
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

        $setores = $setoresEquipamentos
            ->merge($setoresMovimentacoes)
            ->map(fn ($s) => trim($s))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $solicitantesAd = EquipamentoEspecificacao::query()
            ->whereNotNull('usuario_nome')
            ->where('usuario_nome', '!=', '')
            ->distinct()
            ->pluck('usuario_nome');

        $solicitantesFunc = Funcionario::query()
            ->whereNotNull('nome')
            ->where('nome', '!=', '')
            ->distinct()
            ->pluck('nome');

        $solicitantesMov = Movimentacao::query()
            ->whereNotNull('solicitante_nome')
            ->where('solicitante_nome', '!=', '')
            ->distinct()
            ->pluck('solicitante_nome');

        $solicitantes = $solicitantesAd
            ->merge($solicitantesFunc)
            ->merge($solicitantesMov)
            ->map(fn ($n) => trim($n))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return response()->json([
            'setores' => $setores,
            'solicitantes' => $solicitantes,
            'categorias_manutencao' => [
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
     * Registra uma nova movimentação categorizada e efetiva a atualização do equipamento.
     */
    public function store(Request $request)
    {
        $dados = $request->validate([
            'equipamento_id'       => 'required|integer|exists:equipamentos,id',
            'tipo'                 => 'required|in:transferencia,manutencao,retorno,baixa',
            'setor_destino'        => 'nullable|string|max:255|required_if:tipo,transferencia',
            'solicitante_nome'     => 'nullable|string|max:255',
            'categoria'            => 'nullable|string|max:255|required_if:tipo,manutencao,baixa',
            'motivo'               => 'nullable|string|max:2000',
            'status_transferencia' => 'nullable|in:Transferido,Ativo',
        ], [
            'equipamento_id.required'   => 'Selecione um equipamento.',
            'tipo.required'             => 'Selecione o tipo de movimentação.',
            'setor_destino.required_if' => 'Informe o setor de destino para a transferência.',
            'categoria.required_if'     => 'Selecione a categoria ou motivo da movimentação.',
        ]);

        DB::beginTransaction();
        try {
            $equipamento = Equipamento::lockForUpdate()->findOrFail($dados['equipamento_id']);

            $setorOrigem = $equipamento->setor;
            $statusAnterior = $equipamento->status;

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

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoMovimentacao->id,
                'cadastrador_id'        => $cadastradorId,
                'solicitante_id'        => null,
                'solicitante_nome'      => !empty($dados['solicitante_nome']) ? trim($dados['solicitante_nome']) : null,
                'setor_origem'          => $setorOrigem,
                'setor_destino'         => $novoSetor,
                'status'                => 'Finalizado',
                'status_anterior'       => $statusAnterior,
                'status_novo'           => $novoStatus,
                'categoria'             => !empty($dados['categoria']) ? trim($dados['categoria']) : null,
                'motivo'                => !empty($dados['motivo']) ? trim($dados['motivo']) : null,
                'data_disponibilizacao' => $agora->toDateString(),
                'hora_disponibilizacao' => $agora->toTimeString(),
                'data_entrega'          => $agora->toDateString(),
                'hora_entrega'          => $agora->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamento->id,
                'quantidade'     => 1,
            ]);

            $equipamento->update([
                'status' => $novoStatus,
                'setor'  => $novoSetor,
            ]);

            DB::commit();

            return response()->json([
                'message'      => 'Movimentação registrada com sucesso!',
                'movimentacao' => $movimentacao->load(['tipo', 'cadastrador']),
                'equipamento'  => $equipamento->fresh(['organizacao', 'especificacao', 'monitores']),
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
