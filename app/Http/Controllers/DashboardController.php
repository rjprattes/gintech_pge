<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\Movimentacao;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Retorna indicadores agregados e um resumo demonstrativo das últimas movimentações.
     */
    public function index()
    {
        $total = Equipamento::count();
        $ativos = Equipamento::where('status', 'Ativo')->count();
        $manutencao = Equipamento::where('status', 'Em Manutenção')->count();
        $transferidos = Equipamento::where('status', 'Transferido')->count();
        $inativos = max(0, $total - $ativos - $manutencao - $transferidos);

        $porTipo = Equipamento::query()
            ->select('tipo', DB::raw('COUNT(*) as total'))
            ->whereNotNull('tipo')
            ->where('tipo', '!=', '')
            ->groupBy('tipo')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'tipo'  => $row->tipo,
                'total' => (int) $row->total,
            ])
            ->values();

        $topSetores = Equipamento::query()
            ->select('setor', DB::raw('COUNT(*) as total'))
            ->whereNotNull('setor')
            ->where('setor', '!=', '')
            ->groupBy('setor')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($row) => [
                'setor' => $row->setor,
                'total' => (int) $row->total,
            ])
            ->values();

        // Resumo demonstrativo sem detalhes sensíveis (motivos/laudos/auditores ficam em /logs-auditoria)
        $ultimasMovimentacoes = Movimentacao::with(['tipo', 'itens.equipamento'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit(8)
            ->get()
            ->map(function ($mov) {
                $primeiroItem = $mov->itens->first();
                $eq = $primeiroItem?->equipamento;

                return [
                    'id'            => $mov->id,
                    'tipo'          => $mov->tipo?->nome ?? 'Registro',
                    'equipamento'   => $eq ? ($eq->hostname ?: $eq->nome) : 'Equipamento #' . ($primeiroItem?->equipamento_id ?? $mov->id),
                    'patrimonio'    => $eq?->numero_patrimonio,
                    'setor_origem'  => $mov->setor_origem,
                    'setor_destino' => $mov->setor_destino,
                    'status_novo'   => $mov->status_novo,
                    'data'          => $mov->created_at,
                ];
            })
            ->values();

        return response()->json([
            'resumo' => [
                'total'        => $total,
                'ativos'       => $ativos,
                'manutencao'   => $manutencao,
                'transferidos' => $transferidos,
                'inativos'     => $inativos,
            ],
            'por_tipo'              => $porTipo,
            'top_setores'           => $topSetores,
            'ultimas_movimentacoes' => $ultimasMovimentacoes,
        ], 200);
    }
}
