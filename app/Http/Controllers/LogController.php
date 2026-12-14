<?php

namespace App\Http\Controllers;

use App\Models\LogAtividade;
use App\Models\Movimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LogController extends Controller
{
    private function formatarMovimentacao(Movimentacao $m): array
    {
        return [
            'uid'               => 'mov-' . $m->id,
            'id'                => $m->id,
            'origem'            => 'equipamento',
            'created_at'        => $m->created_at?->toIso8601String(),
            'tipo'              => $m->tipo ? ['id' => $m->tipo->id, 'nome' => $m->tipo->nome] : null,
            'motivo'            => $m->motivo,
            'detalhes'          => $m->motivo,
            'cadastrador'       => $m->cadastrador ? [
                'id'           => $m->cadastrador->id,
                'nome'         => $m->cadastrador->nome,
                'nivel_acesso' => $m->cadastrador->nivel_acesso,
            ] : null,
            'solicitante_nome'  => $m->solicitante_nome,
            'solicitante_email' => $m->solicitante_email,
            'setor_origem'      => $m->setor_origem,
            'setor_destino'     => $m->setor_destino,
            'itens'             => $m->itens,
        ];
    }

    private function formatarAtividade(LogAtividade $a): array
    {
        return [
            'uid'         => 'sys-' . $a->id,
            'id'          => $a->id,
            'origem'      => 'sistema',
            'created_at'  => $a->created_at?->toIso8601String(),
            'tipo'        => ['nome' => $a->tipo_acao],
            'motivo'      => $a->detalhes,
            'detalhes'    => $a->detalhes,
            'cadastrador' => $a->autor ? [
                'id'           => $a->autor->id,
                'nome'         => $a->autor->nome,
                'nivel_acesso' => $a->autor->nivel_acesso,
            ] : null,
            'itens'       => [],
        ];
    }

    public function index(Request $request)
    {
        $categoria = $request->query('categoria', 'todos');
        if (!in_array($categoria, ['todos', 'equipamentos', 'sistema'], true)) {
            $categoria = 'todos';
        }

        $perPage = max(5, min(100, (int) $request->query('per_page', 20)));
        $page = max(1, (int) $request->query('page', 1));

        $totalEquipamentos = Movimentacao::count();
        $totalSistema = LogAtividade::count();
        $totais = [
            'todos'        => $totalEquipamentos + $totalSistema,
            'equipamentos' => $totalEquipamentos,
            'sistema'      => $totalSistema,
        ];

        if ($categoria === 'equipamentos') {
            $paginacao = Movimentacao::with(['tipo', 'cadastrador', 'itens.equipamento'])
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);

            $data = $paginacao->getCollection()->map(fn (Movimentacao $m) => $this->formatarMovimentacao($m))->values();

            return response()->json([
                'data'         => $data,
                'current_page' => $paginacao->currentPage(),
                'last_page'    => $paginacao->lastPage(),
                'per_page'     => $paginacao->perPage(),
                'total'        => $paginacao->total(),
                'categoria'    => $categoria,
                'totais'       => $totais,
            ], 200);
        }

        if ($categoria === 'sistema') {
            $paginacao = LogAtividade::with('autor')
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);

            $data = $paginacao->getCollection()->map(fn (LogAtividade $a) => $this->formatarAtividade($a))->values();

            return response()->json([
                'data'         => $data,
                'current_page' => $paginacao->currentPage(),
                'last_page'    => $paginacao->lastPage(),
                'per_page'     => $paginacao->perPage(),
                'total'        => $paginacao->total(),
                'categoria'    => $categoria,
                'totais'       => $totais,
            ], 200);
        }

        // Categoria 'todos': união cronológica em SQL + hidratação apenas da página atual
        $total = $totais['todos'];
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $offset = ($page - 1) * $perPage;

        $qMov = DB::table('movimentacoes')
            ->whereNull('deleted_at')
            ->selectRaw("id, created_at, 'equipamento' as origem");

        $qSys = DB::table('logs_atividade')
            ->selectRaw("id, created_at, 'sistema' as origem");

        $linhas = DB::query()
            ->fromSub($qMov->unionAll($qSys), 'auditoria_unificada')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($perPage)
            ->get();

        $movIds = $linhas->where('origem', 'equipamento')->pluck('id')->all();
        $sysIds = $linhas->where('origem', 'sistema')->pluck('id')->all();

        $movs = !empty($movIds)
            ? Movimentacao::with(['tipo', 'cadastrador', 'itens.equipamento'])
                ->whereIn('id', $movIds)
                ->get()
                ->keyBy('id')
            : collect();

        $atividades = !empty($sysIds)
            ? LogAtividade::with('autor')
                ->whereIn('id', $sysIds)
                ->get()
                ->keyBy('id')
            : collect();

        $data = [];
        foreach ($linhas as $linha) {
            if ($linha->origem === 'equipamento' && isset($movs[$linha->id])) {
                $data[] = $this->formatarMovimentacao($movs[$linha->id]);
            } elseif ($linha->origem === 'sistema' && isset($atividades[$linha->id])) {
                $data[] = $this->formatarAtividade($atividades[$linha->id]);
            }
        }

        return response()->json([
            'data'         => $data,
            'current_page' => $page,
            'last_page'    => $lastPage,
            'per_page'     => $perPage,
            'total'        => $total,
            'categoria'    => $categoria,
            'totais'       => $totais,
        ], 200);
    }
}
