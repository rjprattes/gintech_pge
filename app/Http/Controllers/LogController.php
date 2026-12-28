<?php

namespace App\Http\Controllers;

use App\Models\LogAtividade;
use App\Models\Movimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LogController extends Controller
{
    /**
     * Remove referências de endereço IP dos detalhes do log quando o usuário não for Master (Nível 100).
     * O IP permanece salvo integralmente no banco para auditoria do Nível 100.
     */
    private function sanitizarDetalhesParaPerfil(?string $texto, bool $ehMaster): ?string
    {
        if ($ehMaster || $texto === null || $texto === '') {
            return $texto;
        }

        // 1) Remove "(IP: ...)" completo (inclui IPv4 com pontos, IPv6 ou texto)
        $limpo = preg_replace('/\s*\(\s*IP:\s*[^)\r\n]+\)/iu', '', $texto);

        // 2) Remove " — IP: 10.182.x.x" ou " - IP: ::1" ou " — IP: IP não identificado" preservando ponto final da frase
        $limpo = preg_replace('/\s*[—–-]\s*IP:\s*(?:[0-9]{1,3}(?:\.[0-9]{1,3}){3}|[0-9a-fA-F:]{2,}|[^.,;)\r\n]+)/iu', '', (string) $limpo);

        // 3) Fallback para qualquer outra ocorrência de "IP: ..."
        $limpo = preg_replace('/\s*\bIP:\s*(?:[0-9]{1,3}(?:\.[0-9]{1,3}){3}|[0-9a-fA-F:]{2,}|[^\s.,;)\r\n]+)/iu', '', (string) $limpo);

        $limpo = preg_replace('/\s{2,}/', ' ', (string) $limpo);
        $limpo = preg_replace('/\s+([.,;])/', '$1', (string) $limpo);
        $limpo = preg_replace('/\.{2,}/', '.', (string) $limpo);

        return trim((string) $limpo);
    }

    private function formatarMovimentacao(Movimentacao $m, bool $ehMaster): array
    {
        if (!$ehMaster) {
            $m->itens->each(function ($item) {
                $eq = $item->equipamento;
                if ($eq && is_array($eq->detalhes_almoxarifado) && array_key_exists('ip_rede', $eq->detalhes_almoxarifado)) {
                    $det = $eq->detalhes_almoxarifado;
                    unset($det['ip_rede']);
                    $eq->setAttribute('detalhes_almoxarifado', empty($det) ? null : $det);
                }
            });
        }

        $motivo = $this->sanitizarDetalhesParaPerfil($m->motivo, $ehMaster);

        return [
            'uid'               => 'mov-' . $m->id,
            'id'                => $m->id,
            'origem'            => 'equipamento',
            'created_at'        => $m->created_at?->toIso8601String(),
            'tipo'              => $m->tipo ? ['id' => $m->tipo->id, 'nome' => $m->tipo->nome] : null,
            'motivo'            => $motivo,
            'detalhes'          => $motivo,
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

    private function formatarAtividade(LogAtividade $a, bool $ehMaster): array
    {
        $detalhes = $this->sanitizarDetalhesParaPerfil($a->detalhes, $ehMaster);

        return [
            'uid'         => 'sys-' . $a->id,
            'id'          => $a->id,
            'origem'      => 'sistema',
            'created_at'  => $a->created_at?->toIso8601String(),
            'tipo'        => ['nome' => $a->tipo_acao],
            'motivo'      => $detalhes,
            'detalhes'    => $detalhes,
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
        $ehMaster = (bool) $request->user()?->isMaster();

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

            $data = $paginacao->getCollection()->map(fn (Movimentacao $m) => $this->formatarMovimentacao($m, $ehMaster))->values();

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

            $data = $paginacao->getCollection()->map(fn (LogAtividade $a) => $this->formatarAtividade($a, $ehMaster))->values();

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
                $data[] = $this->formatarMovimentacao($movs[$linha->id], $ehMaster);
            } elseif ($linha->origem === 'sistema' && isset($atividades[$linha->id])) {
                $data[] = $this->formatarAtividade($atividades[$linha->id], $ehMaster);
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
