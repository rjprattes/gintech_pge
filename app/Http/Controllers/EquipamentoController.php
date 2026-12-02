<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\Movimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EquipamentoController extends Controller
{
    // 1. LISTAR EQUIPAMENTOS (COM FILTROS E ESPECIFICAÇÕES)
    public function index(Request $request)
    {
        $perPage = $request->query('per_page', 15);

        $query = Equipamento::with(['organizacao', 'especificacao', 'monitores']);

        // Busca por Nome / Modelo ou Hostname no mesmo campo
        if ($request->filled('nome')) {
            $termo = $request->nome;
            $query->where(function ($q) use ($termo) {
                $q->where('nome', 'like', "%{$termo}%")
                  ->orWhere('hostname', 'like', "%{$termo}%");
            });
        }

        // Filtro por Nº Patrimônio (principal)
        if ($request->filled('numero_patrimonio')) {
            $query->where('numero_patrimonio', 'like', '%' . $request->numero_patrimonio . '%');
        }

        // Filtro por Nº Série / Service Tag
        if ($request->filled('numero_serie')) {
            $query->where('numero_serie', 'like', '%' . $request->numero_serie . '%');
        }

        // Filtro por Tipo
        if ($request->filled('tipo')) {
            $query->where('tipo', 'like', '%' . $request->tipo . '%');
        }

        // Filtro por Setor
        if ($request->filled('setor')) {
            $query->where('setor', 'like', '%' . $request->setor . '%');
        }

        // Filtro por Status (exato)
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $paginacao = $query->orderBy('id', 'desc')->paginate($perPage);

        // Totais globais para a Dashboard Lateral
        $totalGeral = Equipamento::count();
        $totalAtivos = Equipamento::where('status', 'Ativo')->count();
        $totalManutencao = Equipamento::where('status', 'Em Manutenção')->count();
        $totalTransferidos = Equipamento::where('status', 'Transferido')->count();

        return response()->json([
            'paginacao' => $paginacao,
            'resumo' => [
                'total' => $totalGeral,
                'ativos' => $totalAtivos,
                'manutencao' => $totalManutencao,
                'transferidos' => $totalTransferidos,
            ]
        ], 200);
    }

    // 2. EXIBIR DETALHES DE UM EQUIPAMENTO ESPECÍFICO
    public function show($id)
    {
        $equipamento = Equipamento::with(['organizacao', 'especificacao', 'monitores'])->find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        return response()->json($equipamento, 200);
    }

    // 3. CADASTRAR NOVO EQUIPAMENTO COM HISTÓRICO
    public function store(Request $request)
    {
        $dados = $request->validate([
            'nome'              => 'required|string|max:255',
            'hostname'          => 'nullable|string|max:255|unique:equipamentos,hostname',
            'numero_patrimonio' => 'nullable|string|max:255|unique:equipamentos,numero_patrimonio',
            'numero_serie'      => 'nullable|string|max:255|unique:equipamentos,numero_serie',
            'tipo'              => 'required|string|max:255',
            'status'            => 'sometimes|string|max:255',
            'setor'             => 'nullable|string|max:255',
            'organizacao_id'    => 'required|exists:organizacoes,id',
        ]);

        DB::beginTransaction();
        try {
            $equipamento = Equipamento::create($dados);

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => 1,
                'cadastrador_id'        => 1,
                'solicitante_id'        => 1,
                'status'                => 'Finalizado',
                'data_disponibilizacao' => now()->toDateString(),
                'hora_disponibilizacao' => now()->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamento->id,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Equipamento e histórico cadastrados com sucesso!',
                'equipamento' => $equipamento
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao salvar o equipamento e o histórico.',
                'erro' => $e->getMessage()
            ], 500);
        }
    }

    // 4. ATUALIZAR UM EQUIPAMENTO COM HISTÓRICO
    public function update(Request $request, $id)
    {
        $equipamento = Equipamento::find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        $dados = $request->validate([
            'nome'              => 'sometimes|required|string|max:255',
            'hostname'          => 'sometimes|nullable|string|max:255|unique:equipamentos,hostname,' . $id,
            'numero_patrimonio' => 'sometimes|nullable|string|max:255|unique:equipamentos,numero_patrimonio,' . $id,
            'numero_serie'      => 'sometimes|nullable|string|max:255|unique:equipamentos,numero_serie,' . $id,
            'tipo'              => 'sometimes|required|string|max:255',
            'status'            => 'sometimes|required|string|max:255',
            'setor'             => 'sometimes|nullable|string|max:255',
            'organizacao_id'    => 'sometimes|required|exists:organizacoes,id',
        ]);

        DB::beginTransaction();
        try {
            $equipamento->update($dados);

            $tipoMovimentacaoId = 1;
            if ($request->status === 'Em Manutenção') {
                $tipoMovimentacaoId = 2;
            } elseif ($request->status === 'Inativo') {
                $tipoMovimentacaoId = 3;
            }

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoMovimentacaoId,
                'cadastrador_id'        => 1,
                'solicitante_id'        => 1,
                'status'                => 'Finalizado',
                'data_disponibilizacao' => now()->toDateString(),
                'hora_disponibilizacao' => now()->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamento->id,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Equipamento atualizado e histórico registrado com sucesso!',
                'equipamento' => $equipamento->load(['especificacao', 'monitores'])
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao atualizar o equipamento e registrar o histórico.',
                'erro' => $e->getMessage()
            ], 500);
        }
    }

    // 5. APAGAR UM EQUIPAMENTO
    public function destroy($id)
    {
        $equipamento = Equipamento::find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        $equipamento->delete();

        return response()->json([
            'message' => 'Equipamento removido com sucesso!'
        ], 200);
    }
}