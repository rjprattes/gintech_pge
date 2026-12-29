<?php

namespace App\Http\Controllers;

use App\Models\Chamado;
use App\Models\Equipamento;
use App\Models\EquipamentoEspecificacao;
use App\Models\Funcionario;
use App\Models\LogAtividade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChamadoController extends Controller
{
    /**
     * Retorna solicitantes (Nome + E-mail + Cargo/Função + Setor + máquinas vinculadas),
     * setores e catálogo de itens para o formulário de abertura de chamados.
     */
    public function opcoes()
    {
        $mapaSolicitantes = [];

        // 1. Funcionários cadastrados no sistema
        $funcionarios = Funcionario::query()
            ->whereNotNull('nome')
            ->where('nome', '!=', '')
            ->orderBy('nome')
            ->get(['nome', 'email', 'setor', 'cargo']);

        foreach ($funcionarios as $f) {
            $nome = trim($f->nome);
            $email = trim((string) ($f->email ?? ''));
            $chave = $email !== '' ? 'e:' . mb_strtolower($email) : 'n:' . mb_strtolower($nome);

            $mapaSolicitantes[$chave] = [
                'nome'         => $nome,
                'email'        => $email !== '' ? $email : null,
                'cargo'        => $f->cargo ? trim($f->cargo) : null,
                'setor'        => $f->setor ? trim($f->setor) : null,
                'equipamentos' => [],
            ];
        }

        // 2. Complementa com dados reais do AD em equipamento_especificacoes (cargo, e-mail, setor e máquinas)
        $adRegistros = EquipamentoEspecificacao::with('equipamento:id,hostname,nome,tipo,setor,numero_patrimonio')
            ->whereNotNull('usuario_nome')
            ->where('usuario_nome', '!=', '')
            ->get(['equipamento_id', 'usuario_nome', 'usuario_email', 'usuario_cargo', 'usuario_login']);

        foreach ($adRegistros as $ad) {
            $nome = trim($ad->usuario_nome);
            $email = trim((string) ($ad->usuario_email ?? ''));
            $cargo = $ad->usuario_cargo ? trim($ad->usuario_cargo) : null;
            $setor = $ad->equipamento?->setor ? trim($ad->equipamento->setor) : null;

            $chaveAlvo = null;
            if ($email !== '' && isset($mapaSolicitantes['e:' . mb_strtolower($email)])) {
                $chaveAlvo = 'e:' . mb_strtolower($email);
            } else {
                foreach ($mapaSolicitantes as $k => $item) {
                    if (mb_strtolower($item['nome']) === mb_strtolower($nome)) {
                        $chaveAlvo = $k;
                        break;
                    }
                }
            }

            if ($chaveAlvo === null) {
                $chaveAlvo = $email !== '' ? 'e:' . mb_strtolower($email) : 'n:' . mb_strtolower($nome);
                $mapaSolicitantes[$chaveAlvo] = [
                    'nome'         => $nome,
                    'email'        => $email !== '' ? $email : null,
                    'cargo'        => $cargo,
                    'setor'        => $setor,
                    'equipamentos' => [],
                ];
            } else {
                if (empty($mapaSolicitantes[$chaveAlvo]['email']) && $email !== '') {
                    $mapaSolicitantes[$chaveAlvo]['email'] = $email;
                }
                if (empty($mapaSolicitantes[$chaveAlvo]['cargo']) && $cargo) {
                    $mapaSolicitantes[$chaveAlvo]['cargo'] = $cargo;
                }
                if (empty($mapaSolicitantes[$chaveAlvo]['setor']) && $setor) {
                    $mapaSolicitantes[$chaveAlvo]['setor'] = $setor;
                }
            }

            if ($ad->equipamento) {
                $jaTemEq = collect($mapaSolicitantes[$chaveAlvo]['equipamentos'])
                    ->contains(fn ($e) => $e['id'] === $ad->equipamento->id);
                if (!$jaTemEq) {
                    $mapaSolicitantes[$chaveAlvo]['equipamentos'][] = [
                        'id'                => $ad->equipamento->id,
                        'hostname'          => $ad->equipamento->hostname,
                        'nome'              => $ad->equipamento->nome,
                        'tipo'              => $ad->equipamento->tipo,
                        'numero_patrimonio' => $ad->equipamento->numero_patrimonio,
                    ];
                }
            }
        }

        $solicitantes = collect(array_values($mapaSolicitantes))
            ->sortBy(fn ($s) => mb_strtolower($s['nome']))
            ->values();

        // Setores distintos
        $setores = collect(['Almoxarifado'])
            ->merge(Equipamento::whereNotNull('setor')->where('setor', '!=', '')->distinct()->pluck('setor'))
            ->merge(Funcionario::whereNotNull('setor')->where('setor', '!=', '')->distinct()->pluck('setor'))
            ->merge(Chamado::whereNotNull('setor_origem')->where('setor_origem', '!=', '')->distinct()->pluck('setor_origem'))
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Catálogo de itens (combina tipos reais da base + itens padrão de almoxarifado/periféricos)
        $itensPadrao = [
            'Desktop',
            'Notebook',
            'Monitor',
            'Teclado',
            'Mouse',
            'Kit Teclado e Mouse',
            'Headset',
            'Webcam',
            'Dock Station',
            'Carregador / Fonte',
            'Cabo / Adaptador',
            'Hub USB',
            'Suporte de Monitor',
            'Leitor de Token / SmartCard',
            'Leitor Biométrico',
            'Impressora / Scanner',
            'Nobreak',
            'Estabilizador',
            'Outro',
        ];

        $tiposBase = Equipamento::whereNotNull('tipo')
            ->where('tipo', '!=', '')
            ->distinct()
            ->pluck('tipo');

        $itensCatalogo = collect($itensPadrao)
            ->merge($tiposBase)
            ->map(fn ($i) => trim((string) $i))
            ->filter()
            ->unique(fn ($i) => mb_strtolower($i))
            ->sort()
            ->values();

        return response()->json([
            'solicitantes'      => $solicitantes,
            'setores'           => $setores,
            'itens_catalogo'    => $itensCatalogo,
            'tipos_solicitacao' => [
                'Solicitação de Equipamento / Periférico',
                'Transferência de Setor',
                'Troca / Substituição',
                'Manutenção / Defeito',
                'Devolução ao Almoxarifado',
            ],
        ], 200);
    }

    /**
     * Lista chamados paginados com filtros e resumo por status.
     */
    public function index(Request $request)
    {
        $perPage = (int) $request->query('per_page', 15);
        $perPage = max(5, min($perPage, 100));

        $query = Chamado::with([
            'abertoPor:id,nome',
            'atendidoPor:id,nome',
            'equipamento:id,hostname,nome,numero_patrimonio,tipo,setor',
        ]);

        if ($request->filled('busca')) {
            $termo = trim((string) $request->busca);
            $query->where(function ($q) use ($termo) {
                $q->where('numero_protocolo', 'like', "%{$termo}%")
                  ->orWhere('solicitante_nome', 'like', "%{$termo}%")
                  ->orWhere('solicitante_email', 'like', "%{$termo}%")
                  ->orWhere('solicitante_cargo', 'like', "%{$termo}%")
                  ->orWhere('motivo', 'like', "%{$termo}%")
                  ->orWhere('itens_solicitados', 'like', "%{$termo}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('setor')) {
            $setor = trim((string) $request->setor);
            $query->where(function ($q) use ($setor) {
                $q->where('setor_origem', $setor)
                  ->orWhere('setor_destino', $setor);
            });
        }

        if ($request->filled('tipo_solicitacao')) {
            $query->where('tipo_solicitacao', $request->tipo_solicitacao);
        }

        if ($request->filled('prioridade')) {
            $query->where('prioridade', $request->prioridade);
        }

        $paginacao = $query
            ->orderByRaw("CASE WHEN status = 'Aberto' THEN 0 WHEN status = 'Em Atendimento' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE WHEN prioridade = 'Urgente' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $resumo = [
            'total'            => Chamado::count(),
            'abertos'          => Chamado::where('status', 'Aberto')->count(),
            'em_atendimento'   => Chamado::where('status', 'Em Atendimento')->count(),
            'concluidos'       => Chamado::where('status', 'Concluído')->count(),
            'cancelados'       => Chamado::where('status', 'Cancelado')->count(),
            'urgentes_abertos' => Chamado::where('prioridade', 'Urgente')
                ->whereIn('status', ['Aberto', 'Em Atendimento'])
                ->count(),
        ];

        $setoresComChamados = Chamado::query()
            ->whereNotNull('setor_origem')
            ->where('setor_origem', '!=', '')
            ->selectRaw('setor_origem as nome, COUNT(*) as total')
            ->groupBy('setor_origem')
            ->orderBy('setor_origem')
            ->get()
            ->map(fn ($s) => [
                'nome'  => trim((string) $s->nome),
                'total' => (int) $s->total,
            ])
            ->values();

        return response()->json([
            'paginacao' => $paginacao,
            'resumo'    => $resumo,
            'setores'   => $setoresComChamados,
        ], 200);
    }

    /**
     * Registra um novo chamado / solicitação de equipamento ou mudança.
     */
    public function store(Request $request)
    {
        $dados = $request->validate([
            'solicitante_nome'               => 'required|string|max:255',
            'solicitante_email'              => 'nullable|email|max:255',
            'solicitante_cargo'              => 'nullable|string|max:255',
            'setor_origem'                   => 'nullable|string|max:255',
            'setor_destino'                  => 'nullable|string|max:255',
            'tipo_solicitacao'               => 'required|string|max:80',
            'equipamento_id'                 => 'nullable|integer|exists:equipamentos,id',
            'itens_solicitados'              => 'required|array|min:1',
            'itens_solicitados.*.item'       => 'required|string|max:150',
            'itens_solicitados.*.quantidade' => 'required|integer|min:1|max:500',
            'itens_solicitados.*.detalhe'    => 'nullable|string|max:255',
            'motivo'                         => 'required|string|max:2000',
            'prioridade'                     => 'nullable|in:Normal,Urgente',
        ]);

        $itensLimpos = [];
        foreach ($dados['itens_solicitados'] as $it) {
            $itensLimpos[] = [
                'item'       => trim($it['item']),
                'quantidade' => (int) $it['quantidade'],
                'detalhe'    => !empty($it['detalhe']) ? trim($it['detalhe']) : null,
            ];
        }

        DB::beginTransaction();
        try {
            $ano = now()->format('Y');
            $ultimoId = (int) Chamado::max('id') + 1;
            $protocolo = sprintf('CH-%s-%04d', $ano, $ultimoId);
            while (Chamado::where('numero_protocolo', $protocolo)->exists()) {
                $ultimoId++;
                $protocolo = sprintf('CH-%s-%04d', $ano, $ultimoId);
            }

            $chamado = Chamado::create([
                'numero_protocolo'  => $protocolo,
                'aberto_por_id'     => $request->user()->id,
                'equipamento_id'    => $dados['equipamento_id'] ?? null,
                'solicitante_nome'  => trim($dados['solicitante_nome']),
                'solicitante_email' => !empty($dados['solicitante_email']) ? trim($dados['solicitante_email']) : null,
                'solicitante_cargo' => !empty($dados['solicitante_cargo']) ? trim($dados['solicitante_cargo']) : null,
                'setor_origem'      => !empty($dados['setor_origem']) ? trim($dados['setor_origem']) : null,
                'setor_destino'     => !empty($dados['setor_destino']) ? trim($dados['setor_destino']) : null,
                'tipo_solicitacao'  => trim($dados['tipo_solicitacao']),
                'itens_solicitados' => $itensLimpos,
                'motivo'            => trim($dados['motivo']),
                'prioridade'        => $dados['prioridade'] ?? 'Normal',
                'status'            => 'Aberto',
            ]);

            $resumoItens = collect($itensLimpos)
                ->map(fn ($i) => "{$i['quantidade']}x {$i['item']}")
                ->implode(', ');

            LogAtividade::create([
                'funcionario_id' => $request->user()->id,
                'acao'           => 'Abertura de Chamado',
                'detalhes'       => "Chamado {$protocolo} ({$chamado->tipo_solicitacao}) aberto para {$chamado->solicitante_nome}"
                    . ($chamado->setor_origem ? " ({$chamado->setor_origem})" : '')
                    . " — Itens: {$resumoItens}.",
                'ip'             => $request->ip(),
            ]);

            DB::commit();

            return response()->json([
                'message' => "Chamado {$protocolo} registrado com sucesso!",
                'chamado' => $chamado->load(['abertoPor:id,nome', 'atendidoPor:id,nome', 'equipamento:id,hostname,nome,numero_patrimonio,tipo,setor']),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao registrar o chamado.',
                'erro'    => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Atualiza o status de atendimento de um chamado (Assumir, Concluir, Reabrir ou Cancelar).
     */
    public function atualizarStatus(Request $request, $id)
    {
        $chamado = Chamado::find($id);
        if (!$chamado) {
            return response()->json(['message' => 'Chamado não encontrado.'], 404);
        }

        $dados = $request->validate([
            'status'               => 'required|in:Aberto,Em Atendimento,Concluído,Cancelado',
            'observacao_resolucao' => 'nullable|string|max:2000',
        ]);

        $statusAnterior = $chamado->status;
        $novoStatus = $dados['status'];

        DB::beginTransaction();
        try {
            $payload = [
                'status' => $novoStatus,
            ];

            if (array_key_exists('observacao_resolucao', $dados) && $dados['observacao_resolucao'] !== null) {
                $payload['observacao_resolucao'] = trim($dados['observacao_resolucao']) ?: null;
            }

            if ($novoStatus === 'Em Atendimento') {
                $payload['atendido_por_id'] = $request->user()->id;
                if (!$chamado->iniciado_em) {
                    $payload['iniciado_em'] = now();
                }
            } elseif ($novoStatus === 'Concluído' || $novoStatus === 'Cancelado') {
                $payload['atendido_por_id'] = $chamado->atendido_por_id ?: $request->user()->id;
                $payload['concluido_em'] = now();
            } elseif ($novoStatus === 'Aberto') {
                $payload['concluido_em'] = null;
            }

            $chamado->update($payload);

            LogAtividade::create([
                'funcionario_id' => $request->user()->id,
                'acao'           => 'Atualização de Chamado',
                'detalhes'       => "Chamado {$chamado->numero_protocolo}: status alterado de {$statusAnterior} para {$novoStatus}"
                    . (!empty($payload['observacao_resolucao']) ? " — Obs.: {$payload['observacao_resolucao']}" : '.'),
                'ip'             => $request->ip(),
            ]);

            DB::commit();

            return response()->json([
                'message' => "Chamado {$chamado->numero_protocolo} atualizado para \"{$novoStatus}\".",
                'chamado' => $chamado->fresh(['abertoPor:id,nome', 'atendidoPor:id,nome', 'equipamento:id,hostname,nome,numero_patrimonio,tipo,setor']),
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao atualizar o status do chamado.',
                'erro'    => $e->getMessage(),
            ], 500);
        }
    }
}
