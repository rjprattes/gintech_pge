<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\Movimentacao;
use App\Models\TipoMovimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EquipamentoController extends Controller
{
    // 1. LISTAR EQUIPAMENTOS (COM FILTROS E ESPECIFICAÇÕES)
    public function index(Request $request)
    {
        $perPage = $request->query('per_page', 15);

        $query = Equipamento::with(['organizacao', 'especificacao', 'monitores']);

        // Busca unificada (Nome, Hostname, Patrimônio ou Série) para seletores rápidos
        if ($request->filled('busca')) {
            $termo = $request->busca;
            $query->where(function ($q) use ($termo) {
                $q->where('nome', 'like', "%{$termo}%")
                  ->orWhere('hostname', 'like', "%{$termo}%")
                  ->orWhere('numero_patrimonio', 'like', "%{$termo}%")
                  ->orWhere('numero_serie', 'like', "%{$termo}%");
            });
        }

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

        // Filtro por Tipo (exato, vindo do seletor dinâmico)
        if ($request->filled('tipo')) {
            $query->where('tipo', $request->tipo);
        }

        // Filtro por Servidor / Usuário vinculado (nome ou login do AD)
        if ($request->filled('usuario')) {
            $termoUsuario = $request->usuario;
            $query->whereHas('especificacao', function ($q) use ($termoUsuario) {
                $q->where('usuario_nome', 'like', "%{$termoUsuario}%")
                  ->orWhere('usuario_login', 'like', "%{$termoUsuario}%");
            });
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

        // Tipos distintos cadastrados na base para popular o seletor de filtro
        $tiposDisponiveis = Equipamento::query()
            ->whereNotNull('tipo')
            ->where('tipo', '!=', '')
            ->distinct()
            ->orderBy('tipo')
            ->pluck('tipo');

        return response()->json([
            'paginacao' => $paginacao,
            'tipos' => $tiposDisponiveis,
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
            $tipoCadastro = TipoMovimentacao::firstOrCreate(['nome' => 'Cadastro Inicial']);
            $cadastradorId = $request->user()?->id ?? 1;

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoCadastro->id,
                'cadastrador_id'        => $cadastradorId,
                'solicitante_id'        => null,
                'setor_destino'         => $equipamento->setor,
                'status'                => 'Finalizado',
                'status_novo'           => $equipamento->status ?? 'Ativo',
                'motivo'                => 'Equipamento cadastrado no inventário.',
                'data_disponibilizacao' => now()->toDateString(),
                'hora_disponibilizacao' => now()->toTimeString(),
                'data_entrega'          => now()->toDateString(),
                'hora_entrega'          => now()->toTimeString(),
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

    // 4. ATUALIZAR DADOS CADASTRAIS DE UM EQUIPAMENTO (STATUS E SETOR VIA MOVIMENTAÇÕES)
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
            'organizacao_id'    => 'sometimes|required|exists:organizacoes,id',
        ]);

        DB::beginTransaction();
        try {
            $equipamento->fill($dados);
            $alterados = array_keys($equipamento->getDirty());
            $equipamento->save();

            if (!empty($alterados)) {
                $tipoEdicao = TipoMovimentacao::firstOrCreate(['nome' => 'Edição Cadastral']);
                $cadastradorId = $request->user()?->id ?? 1;

                $movimentacao = Movimentacao::create([
                    'tipo_movimentacao_id'  => $tipoEdicao->id,
                    'cadastrador_id'        => $cadastradorId,
                    'solicitante_id'        => null,
                    'setor_origem'          => $equipamento->setor,
                    'setor_destino'         => $equipamento->setor,
                    'status'                => 'Finalizado',
                    'status_anterior'       => $equipamento->status,
                    'status_novo'           => $equipamento->status,
                    'motivo'                => 'Campos atualizados: ' . implode(', ', $alterados),
                    'data_disponibilizacao' => now()->toDateString(),
                    'hora_disponibilizacao' => now()->toTimeString(),
                    'data_entrega'          => now()->toDateString(),
                    'hora_entrega'          => now()->toTimeString(),
                ]);

                $movimentacao->itens()->create([
                    'equipamento_id' => $equipamento->id,
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'Dados cadastrais atualizados com sucesso!',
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

    // 5. EXCLUIR UM EQUIPAMENTO (SOFT DELETE COM HISTÓRICO)
    public function destroy(Request $request, $id)
    {
        $equipamento = Equipamento::find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        $dados = $request->validate([
            'motivo' => 'nullable|string|max:1000',
        ]);

        DB::beginTransaction();
        try {
            $tipoExclusao = TipoMovimentacao::firstOrCreate(['nome' => 'Exclusão']);
            $cadastradorId = $request->user()?->id ?? 1;
            $agora = now();

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoExclusao->id,
                'cadastrador_id'        => $cadastradorId,
                'solicitante_id'        => null,
                'setor_origem'          => $equipamento->setor,
                'setor_destino'         => $equipamento->setor,
                'status'                => 'Finalizado',
                'status_anterior'       => $equipamento->status,
                'status_novo'           => 'Excluído',
                'motivo'                => !empty($dados['motivo'])
                    ? trim($dados['motivo'])
                    : 'Equipamento excluído do inventário (exclusão reversível).',
                'data_disponibilizacao' => $agora->toDateString(),
                'hora_disponibilizacao' => $agora->toTimeString(),
                'data_entrega'          => $agora->toDateString(),
                'hora_entrega'          => $agora->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamento->id,
                'quantidade'     => 1,
            ]);

            $equipamento->delete();

            DB::commit();

            return response()->json([
                'message' => 'Equipamento excluído com sucesso! A exclusão pode ser revertida nos Logs de Auditoria.'
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao excluir o equipamento e registrar o histórico.',
                'erro' => $e->getMessage()
            ], 500);
        }
    }

    // 6. RESTAURAR UM EQUIPAMENTO EXCLUÍDO (REVERTER SOFT DELETE)
    public function restore(Request $request, $id)
    {
        $equipamento = Equipamento::withTrashed()->find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        if (!$equipamento->trashed()) {
            return response()->json(['message' => 'Este equipamento já está ativo no inventário.'], 422);
        }

        $dados = $request->validate([
            'motivo' => 'nullable|string|max:1000',
        ]);

        DB::beginTransaction();
        try {
            $equipamento->restore();

            $tipoRestauracao = TipoMovimentacao::firstOrCreate(['nome' => 'Restauração']);
            $cadastradorId = $request->user()?->id ?? 1;
            $agora = now();

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoRestauracao->id,
                'cadastrador_id'        => $cadastradorId,
                'solicitante_id'        => null,
                'setor_origem'          => $equipamento->setor,
                'setor_destino'         => $equipamento->setor,
                'status'                => 'Finalizado',
                'status_anterior'       => 'Excluído',
                'status_novo'           => $equipamento->status,
                'motivo'                => !empty($dados['motivo'])
                    ? trim($dados['motivo'])
                    : 'Exclusão revertida pelo administrador.',
                'data_disponibilizacao' => $agora->toDateString(),
                'hora_disponibilizacao' => $agora->toTimeString(),
                'data_entrega'          => $agora->toDateString(),
                'hora_entrega'          => $agora->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamento->id,
                'quantidade'     => 1,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Equipamento restaurado com sucesso!',
                'equipamento' => $equipamento->fresh(['organizacao', 'especificacao', 'monitores'])
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao restaurar o equipamento.',
                'erro' => $e->getMessage()
            ], 500);
        }
    }
}