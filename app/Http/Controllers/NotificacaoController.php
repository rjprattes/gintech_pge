<?php

namespace App\Http\Controllers;

use App\Models\Chamado;
use App\Models\EquipamentoAcessoLog;
use App\Models\EquipamentoMonitorLog;
use App\Models\NotificacaoLeitura;
use App\Models\NotificacaoPreferencia;
use Illuminate\Http\Request;

class NotificacaoController extends Controller
{
    /**
     * Lista notificações ativas (Novos Acessos + Alterações de Monitores) e preferências do Admin logado.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $ehAdminOuMaster = $user->isAdminOuSuperior();
        $pref = $this->obterPreferencias($user->id);

        if (!$pref->ativo) {
            return response()->json([
                'total_nao_lidas' => 0,
                'notificacoes'    => [],
                'preferencias'    => $this->formatarPreferencias($pref),
            ], 200);
        }

        $limiteData = $pref->expirar_apos_horas
            ? now()->subHours((int) $pref->expirar_apos_horas)
            : null;

        // Mapa de leituras/dispensas deste usuário
        $leituras = NotificacaoLeitura::where('funcionario_id', $user->id)->get();
        $mapaLeituras = [];
        foreach ($leituras as $l) {
            $mapaLeituras[$l->origem . ':' . $l->referencia_id] = $l;
        }

        $itens = [];

        // 1. Novos Acessos (exclusivo Admin e Master)
        if ($ehAdminOuMaster && $pref->notificar_novo_acesso) {
            $queryAcessos = EquipamentoAcessoLog::with('equipamento:id,hostname,nome,setor')
                ->where('tipo_evento', 'Novo Acesso')
                ->whereHas('equipamento');

            if ($limiteData) {
                $queryAcessos->where('created_at', '>=', $limiteData);
            }

            $acessos = $queryAcessos
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(40)
                ->get();

            foreach ($acessos as $acesso) {
                $chave = 'acesso:' . $acesso->id;
                $leitura = $mapaLeituras[$chave] ?? null;
                if ($leitura && $leitura->dispensada) {
                    continue;
                }

                $lida = ($leitura && $leitura->lida_em !== null)
                    || ($pref->marcado_tudo_lido_em && $acesso->created_at && $acesso->created_at->lte($pref->marcado_tudo_lido_em));

                $eq = $acesso->equipamento;
                $maquina = $eq?->hostname ?: ($eq?->nome ?: 'Equipamento');
                $quem = $acesso->usuario_nome ?: ($acesso->usuario_login ?: 'Usuário');

                $itens[] = [
                    'chave'          => $chave,
                    'origem'         => 'acesso',
                    'referencia_id'  => $acesso->id,
                    'equipamento_id' => $acesso->equipamento_id,
                    'maquina'        => $maquina,
                    'setor'          => $eq?->setor,
                    'tipo_evento'    => $acesso->tipo_evento,
                    'titulo'         => "Novo acesso em {$maquina}",
                    'descricao'      => "{$quem}" . ($acesso->usuario_login && $acesso->usuario_nome ? " ({$acesso->usuario_login})" : '') . ' acessou esta estação (usuário principal preservado).',
                    'aba_destino'    => 'acessos',
                    'ocorrido_em'    => ($acesso->data_coleta ?: $acesso->created_at)?->toIso8601String(),
                    'detectado_em'   => $acesso->created_at?->toIso8601String(),
                    'lida'           => (bool) $lida,
                ];
            }
        }

        // 2. Alterações / Movimentações de Monitores (exclusivo Admin e Master)
        if ($ehAdminOuMaster && $pref->notificar_troca_monitor) {
            $queryMonitores = EquipamentoMonitorLog::with('equipamento:id,hostname,nome,setor')
                ->whereHas('equipamento');

            if ($limiteData) {
                $queryMonitores->where('created_at', '>=', $limiteData);
            }

            $monitores = $queryMonitores
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(40)
                ->get();

            foreach ($monitores as $mon) {
                $chave = 'monitor:' . $mon->id;
                $leitura = $mapaLeituras[$chave] ?? null;
                if ($leitura && $leitura->dispensada) {
                    continue;
                }

                $lida = ($leitura && $leitura->lida_em !== null)
                    || ($pref->marcado_tudo_lido_em && $mon->created_at && $mon->created_at->lte($pref->marcado_tudo_lido_em));

                $eq = $mon->equipamento;
                $maquina = $eq?->hostname ?: ($eq?->nome ?: 'Equipamento');

                $itens[] = [
                    'chave'          => $chave,
                    'origem'         => 'monitor',
                    'referencia_id'  => $mon->id,
                    'equipamento_id' => $mon->equipamento_id,
                    'maquina'        => $maquina,
                    'setor'          => $eq?->setor,
                    'tipo_evento'    => $mon->tipo_evento,
                    'titulo'         => "{$mon->tipo_evento} em {$maquina}",
                    'descricao'      => $mon->detalhes ?: 'Alteração de monitor detectada na coleta.',
                    'aba_destino'    => 'monitores',
                    'ocorrido_em'    => ($mon->data_coleta ?: $mon->created_at)?->toIso8601String(),
                    'detectado_em'   => $mon->created_at?->toIso8601String(),
                    'lida'           => (bool) $lida,
                ];
            }
        }

        // 3. Novos Chamados abertos
        if ($pref->notificar_novo_chamado) {
            $queryChamados = Chamado::whereIn('status', ['Aberto', 'Em Atendimento']);

            if ($limiteData) {
                $queryChamados->where('created_at', '>=', $limiteData);
            }

            $chamados = $queryChamados
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(40)
                ->get();

            foreach ($chamados as $ch) {
                $chave = 'chamado:' . $ch->id;
                $leitura = $mapaLeituras[$chave] ?? null;
                if ($leitura && $leitura->dispensada) {
                    continue;
                }

                $lida = ($leitura && $leitura->lida_em !== null)
                    || ($pref->marcado_tudo_lido_em && $ch->created_at && $ch->created_at->lte($pref->marcado_tudo_lido_em));

                $resumoItens = collect($ch->itens_solicitados ?? [])
                    ->map(fn ($i) => ($i['quantidade'] ?? 1) . 'x ' . ($i['item'] ?? 'Item'))
                    ->implode(', ');

                $itens[] = [
                    'chave'          => $chave,
                    'origem'         => 'chamado',
                    'referencia_id'  => $ch->id,
                    'equipamento_id' => $ch->equipamento_id,
                    'maquina'        => $ch->numero_protocolo,
                    'setor'          => $ch->setor_origem,
                    'tipo_evento'    => $ch->prioridade === 'Urgente' ? 'Chamado Urgente' : 'Novo Chamado',
                    'titulo'         => "{$ch->numero_protocolo} • {$ch->solicitante_nome}",
                    'descricao'      => "{$ch->tipo_solicitacao}" . ($resumoItens ? " ({$resumoItens})" : ''),
                    'aba_destino'    => 'chamados',
                    'ocorrido_em'    => $ch->created_at?->toIso8601String(),
                    'detectado_em'   => $ch->created_at?->toIso8601String(),
                    'lida'           => (bool) $lida,
                ];
            }
        }

        // Ordena do mais recente detectado para o mais antigo
        usort($itens, function (array $a, array $b) {
            return strcmp((string) ($b['detectado_em'] ?? ''), (string) ($a['detectado_em'] ?? ''));
        });

        $itens = array_slice($itens, 0, 50);
        $totalNaoLidas = count(array_filter($itens, fn ($i) => !$i['lida']));

        return response()->json([
            'total_nao_lidas' => $totalNaoLidas,
            'notificacoes'    => $itens,
            'preferencias'    => $this->formatarPreferencias($pref),
        ], 200);
    }

    /**
     * Atualiza as preferências de notificação do Admin logado.
     */
    public function atualizarPreferencias(Request $request)
    {
        $dados = $request->validate([
            'ativo'                   => 'sometimes|boolean',
            'notificar_novo_acesso'   => 'sometimes|boolean',
            'notificar_troca_monitor' => 'sometimes|boolean',
            'notificar_novo_chamado'  => 'sometimes|boolean',
            'expirar_apos_horas'      => 'nullable|integer|min:1|max:8760',
            'toast_ativo'             => 'sometimes|boolean',
            'toast_duracao_segundos'  => 'sometimes|integer|min:0|max:120',
        ]);

        $pref = $this->obterPreferencias($request->user()->id);
        $pref->fill($dados);
        $pref->save();

        return response()->json([
            'message'      => 'Preferências de notificação atualizadas com sucesso!',
            'preferencias' => $this->formatarPreferencias($pref),
        ], 200);
    }

    /**
     * Marca uma notificação específica como lida ou dispensada.
     */
    public function marcarLida(Request $request)
    {
        $dados = $request->validate([
            'origem'        => 'required|in:acesso,monitor,chamado',
            'referencia_id' => 'required|integer|min:1',
            'dispensar'     => 'sometimes|boolean',
        ]);

        if (!$request->user()->isAdminOuSuperior() && $dados['origem'] !== 'chamado') {
            return response()->json(['message' => 'Acesso negado para este tipo de notificação.'], 403);
        }

        $dispensar = (bool) ($dados['dispensar'] ?? false);

        NotificacaoLeitura::updateOrCreate(
            [
                'funcionario_id' => $request->user()->id,
                'origem'         => $dados['origem'],
                'referencia_id'  => $dados['referencia_id'],
            ],
            [
                'lida_em'    => now(),
                'dispensada' => $dispensar,
            ]
        );

        return response()->json([
            'message' => $dispensar ? 'Notificação dispensada.' : 'Notificação marcada como lida.',
        ], 200);
    }

    /**
     * Marca todas as notificações atuais do Admin logado como lidas.
     */
    public function marcarTodasLidas(Request $request)
    {
        $pref = $this->obterPreferencias($request->user()->id);
        $pref->update([
            'marcado_tudo_lido_em' => now(),
        ]);

        return response()->json([
            'message'      => 'Todas as notificações foram marcadas como lidas.',
            'preferencias' => $this->formatarPreferencias($pref),
        ], 200);
    }

    private function obterPreferencias(int $funcionarioId): NotificacaoPreferencia
    {
        return NotificacaoPreferencia::firstOrCreate(
            ['funcionario_id' => $funcionarioId],
            [
                'ativo'                   => true,
                'notificar_novo_acesso'   => true,
                'notificar_troca_monitor' => true,
                'notificar_novo_chamado'  => true,
                'expirar_apos_horas'      => 168,
                'toast_ativo'             => true,
                'toast_duracao_segundos'  => 10,
            ]
        );
    }

    private function formatarPreferencias(NotificacaoPreferencia $pref): array
    {
        return [
            'ativo'                   => (bool) $pref->ativo,
            'notificar_novo_acesso'   => (bool) $pref->notificar_novo_acesso,
            'notificar_troca_monitor' => (bool) $pref->notificar_troca_monitor,
            'notificar_novo_chamado'  => (bool) ($pref->notificar_novo_chamado ?? true),
            'expirar_apos_horas'      => $pref->expirar_apos_horas,
            'toast_ativo'             => (bool) $pref->toast_ativo,
            'toast_duracao_segundos'  => (int) $pref->toast_duracao_segundos,
            'marcado_tudo_lido_em'    => $pref->marcado_tudo_lido_em?->toIso8601String(),
        ];
    }
}
