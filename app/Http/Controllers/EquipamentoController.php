<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\EquipamentoEspecificacao;
use App\Models\EquipamentoMonitor;
use App\Models\Movimentacao;
use App\Models\TipoMovimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EquipamentoController extends Controller
{
    private function normalizarCamposUnicos(Request $request): void
    {
        $merge = [];
        foreach (['hostname', 'numero_patrimonio', 'numero_serie'] as $campo) {
            if ($request->has($campo)) {
                $valor = $request->input($campo);
                if (is_string($valor)) {
                    $valor = trim($valor);
                    $merge[$campo] = $valor === '' ? null : $valor;
                }
            }
        }
        if (!empty($merge)) {
            $request->merge($merge);
        }
    }

    private function inferirCategoria(?string $categoria, string $tipo): string
    {
        $validas = ['computador', 'monitor', 'periferico', 'rede_impressao', 'outro'];
        if ($categoria && in_array($categoria, $validas, true)) {
            return $categoria;
        }

        $t = mb_strtolower(trim($tipo));
        if (preg_match('/notebook|desktop|computador|workstation|servidor|mini\s*pc|all-in-one|\bpc\b|cpu/u', $t)) {
            return 'computador';
        }
        if (preg_match('/monitor|tela|display/u', $t)) {
            return 'monitor';
        }
        if (preg_match('/impressora|scanner|multifuncional|switch|roteador|access\s*point|telefone|rede|modem/u', $t)) {
            return 'rede_impressao';
        }
        if (preg_match('/mouse|teclado|headset|fone|webcam|dock|carregador|fonte|cabo|adaptador|hub|suporte|nobreak|estabilizador|perif/u', $t)) {
            return 'periferico';
        }

        return 'outro';
    }

    private function limparDetalhes(?array $detalhes): ?array
    {
        if (!$detalhes || !is_array($detalhes)) {
            return null;
        }

        $limpos = [];
        foreach ($detalhes as $chave => $valor) {
            if (is_string($valor)) {
                $valor = trim($valor);
            }
            if ($valor !== null && $valor !== '') {
                $limpos[$chave] = $valor;
            }
        }

        return empty($limpos) ? null : $limpos;
    }

    /**
     * Aplica restrições de visibilidade por nível de acesso e opcionalmente oculta listas pesadas na listagem.
     * - endereco_ip / ip_rede: exclusivo Master (Nível 100)
     * - softwares_instalados: exclusivo Admin (99) e Master (100)
     * - perifericos_conectados: Operador, Admin e Master (carregado sob demanda em show())
     */
    private function ocultarCamposRestritos(Request $request, $equipamentos, bool $ocultarListasPesadas = false): void
    {
        $ehMaster = (bool) $request->user()?->isMaster();
        $ehAdminOuSuperior = (bool) $request->user()?->isAdminOuSuperior();

        $lista = $equipamentos instanceof Equipamento ? [$equipamentos] : $equipamentos;
        foreach ($lista as $eq) {
            if (!($eq instanceof Equipamento)) {
                continue;
            }

            $camposOcultosEsp = [];
            if (!$ehMaster) {
                $camposOcultosEsp[] = 'endereco_ip';
            }
            if (!$ehAdminOuSuperior || $ocultarListasPesadas) {
                $camposOcultosEsp[] = 'softwares_instalados';
            }
            if ($ocultarListasPesadas) {
                $camposOcultosEsp[] = 'perifericos_conectados';
            }

            if (!empty($camposOcultosEsp)) {
                $eq->especificacao?->makeHidden($camposOcultosEsp);
            }

            if (!$ehMaster && is_array($eq->detalhes_almoxarifado) && array_key_exists('ip_rede', $eq->detalhes_almoxarifado)) {
                $detalhes = $eq->detalhes_almoxarifado;
                unset($detalhes['ip_rede']);
                $eq->setAttribute('detalhes_almoxarifado', empty($detalhes) ? null : $detalhes);
            }
        }
    }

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
                  ->orWhere('numero_serie', 'like', "%{$termo}%")
                  ->orWhere('tipo', 'like', "%{$termo}%");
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

        // Filtro por Categoria (opcional)
        if ($request->filled('categoria')) {
            $query->where('categoria', $request->categoria);
        }

        // Filtro por Aba (todos | computadores | perifericos)
        $aba = strtolower(trim((string) $request->query('aba', 'todos')));
        $tiposComputador = ['Desktop', 'Notebook', 'Computador', 'Mini PC', 'Workstation', 'All-in-One', 'Servidor', 'Máquina Virtual'];
        if ($aba === 'computadores') {
            $query->where(function ($q) use ($tiposComputador) {
                $q->where('categoria', 'computador')
                  ->orWhere(function ($sub) use ($tiposComputador) {
                      $sub->whereNull('categoria')
                          ->whereIn('tipo', $tiposComputador);
                  });
            });
        } elseif ($aba === 'perifericos') {
            $query->where(function ($q) use ($tiposComputador) {
                $q->whereIn('categoria', ['periferico', 'rede_impressao', 'monitor', 'outro'])
                  ->orWhere(function ($sub) use ($tiposComputador) {
                      $sub->whereNull('categoria')
                          ->whereNotIn('tipo', $tiposComputador);
                  });
            });
        }

        // Filtro por Servidor / Usuário vinculado (nome, login ou e-mail)
        if ($request->filled('usuario')) {
            $termoUsuario = $request->usuario;
            $query->whereHas('especificacao', function ($q) use ($termoUsuario) {
                $q->where('usuario_nome', 'like', "%{$termoUsuario}%")
                  ->orWhere('usuario_login', 'like', "%{$termoUsuario}%")
                  ->orWhere('usuario_email', 'like', "%{$termoUsuario}%");
            });
        }

        // Filtro por Setor (correspondência exata para não misturar siglas como PP e PPE/PPJ)
        if ($request->filled('setor')) {
            $setorFiltro = trim((string) $request->setor);
            if ($setorFiltro === '__sem_setor__') {
                $query->where(function ($q) {
                    $q->whereNull('setor')->orWhere('setor', '');
                });
            } else {
                $query->where('setor', $setorFiltro);
            }
        }

        // Filtro por Status (exato)
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $paginacao = $query->orderBy('id', 'desc')->paginate($perPage);
        $this->ocultarCamposRestritos($request, $paginacao->items(), true);

        // Totais globais para a Dashboard Lateral e Abas de Categoria
        $totalGeral = Equipamento::count();
        $totalAtivos = Equipamento::where('status', 'Ativo')->count();
        $totalManutencao = Equipamento::where('status', 'Em Manutenção')->count();
        $totalTransferidos = Equipamento::where('status', 'Transferido')->count();
        $totalEstoque = Equipamento::where('status', 'Em Estoque')->count();
        $totalInativos = Equipamento::where('status', 'Inativo')->count();

        $totalComputadores = Equipamento::where(function ($q) use ($tiposComputador) {
            $q->where('categoria', 'computador')
              ->orWhere(function ($sub) use ($tiposComputador) {
                  $sub->whereNull('categoria')->whereIn('tipo', $tiposComputador);
              });
        })->count();

        $totalPerifericosAlmox = max(0, $totalGeral - $totalComputadores);

        $totalMonitoresExternos = EquipamentoMonitor::where('eh_tela_integrada', false)
            ->whereHas('equipamento', function ($q) {
                $q->whereRaw('LOWER(tipo) IN (?, ?)', ['desktop', 'notebook']);
            })
            ->count();

        // Tipos distintos cadastrados na base para popular o seletor de filtro
        $tiposDisponiveis = Equipamento::query()
            ->whereNotNull('tipo')
            ->where('tipo', '!=', '')
            ->distinct()
            ->orderBy('tipo')
            ->pluck('tipo');

        // Setores distintos com contagem de itens para o separador/filtro de setores
        $setoresDisponiveis = Equipamento::query()
            ->whereNotNull('setor')
            ->where('setor', '!=', '')
            ->selectRaw('setor as nome, COUNT(*) as total')
            ->groupBy('setor')
            ->orderBy('setor')
            ->get()
            ->map(fn ($s) => [
                'nome'  => trim((string) $s->nome),
                'total' => (int) $s->total,
            ])
            ->values();

        return response()->json([
            'paginacao' => $paginacao,
            'tipos' => $tiposDisponiveis,
            'setores' => $setoresDisponiveis,
            'contagens_abas' => [
                'todos'              => $totalGeral,
                'computadores'       => $totalComputadores,
                'monitores_desktops' => $totalMonitoresExternos,
                'perifericos'        => $totalPerifericosAlmox,
            ],
            'resumo' => [
                'total'        => $totalGeral,
                'ativos'       => $totalAtivos,
                'manutencao'   => $totalManutencao,
                'transferidos' => $totalTransferidos,
                'estoque'      => $totalEstoque,
                'inativos'     => $totalInativos,
            ]
        ], 200);
    }

    // 1.5. LISTAR MONITORES CONECTADOS (DESKTOPS E NOTEBOOKS, SEPARANDO EXTERNOS VS TELA INTEGRADA)
    public function monitoresDesktops(Request $request)
    {
        $perPage = max(5, min(100, (int) $request->query('per_page', 15)));
        $busca = trim((string) $request->query('busca', ''));
        $setorFiltro = trim((string) $request->query('setor', ''));
        $qtdFiltro = trim((string) $request->query('qtd_monitores', ''));
        $tipoEquipamento = strtolower(trim((string) $request->query('tipo_equipamento', 'todos')));
        $origemTela = strtolower(trim((string) $request->query('origem_tela', 'externos')));

        if (!in_array($tipoEquipamento, ['todos', 'desktop', 'notebook'], true)) {
            $tipoEquipamento = 'todos';
        }
        if (!in_array($origemTela, ['externos', 'integrada', 'todos'], true)) {
            $origemTela = 'externos';
        }

        // Calcula contagens globais de Desktops e Notebooks (separando externos de telas integradas)
        $maquinas = Equipamento::withCount([
            'monitores as monitores_externos_count' => fn ($q) => $q->where('eh_tela_integrada', false),
            'monitores as telas_integradas_count'   => fn ($q) => $q->where('eh_tela_integrada', true),
        ])
            ->whereRaw('LOWER(tipo) IN (?, ?)', ['desktop', 'notebook'])
            ->get(['id', 'tipo', 'setor']);

        $externosPorMaquina = [];
        $totaisPorMaquina = [];
        $setoresSet = [];
        $resumo = [
            'total_monitores'              => 0,
            'monitores_desktops'           => 0,
            'monitores_notebooks_externos' => 0,
            'telas_integradas_notebooks'   => 0,
            'total_desktops'               => 0,
            'desktops_com_1'               => 0,
            'desktops_com_2'               => 0,
            'desktops_com_3_mais'          => 0,
            'desktops_sem_monitor'         => 0,
            'total_notebooks'              => 0,
            'notebooks_com_externo'        => 0,
        ];

        foreach ($maquinas as $m) {
            $ext = (int) $m->monitores_externos_count;
            $int = (int) $m->telas_integradas_count;
            $externosPorMaquina[$m->id] = $ext;
            $totaisPorMaquina[$m->id] = $ext + $int;
            $ehDesktop = strtolower((string) $m->tipo) === 'desktop';

            $resumo['total_monitores'] += $ext;

            if ($ehDesktop) {
                $resumo['total_desktops']++;
                $resumo['monitores_desktops'] += $ext;
                if ($ext === 0) {
                    $resumo['desktops_sem_monitor']++;
                } elseif ($ext === 1) {
                    $resumo['desktops_com_1']++;
                } elseif ($ext === 2) {
                    $resumo['desktops_com_2']++;
                } else {
                    $resumo['desktops_com_3_mais']++;
                }
            } else {
                $resumo['total_notebooks']++;
                $resumo['monitores_notebooks_externos'] += $ext;
                $resumo['telas_integradas_notebooks'] += $int;
                if ($ext > 0) {
                    $resumo['notebooks_com_externo']++;
                }
            }

            if ($m->setor && ($ext > 0 || $int > 0)) {
                $setoresSet[trim($m->setor)] = true;
            }
        }

        $query = EquipamentoMonitor::with(['equipamento.especificacao'])
            ->whereHas('equipamento', function ($q) use ($setorFiltro, $tipoEquipamento) {
                if ($tipoEquipamento === 'desktop') {
                    $q->whereRaw('LOWER(tipo) = ?', ['desktop']);
                } elseif ($tipoEquipamento === 'notebook') {
                    $q->whereRaw('LOWER(tipo) = ?', ['notebook']);
                } else {
                    $q->whereRaw('LOWER(tipo) IN (?, ?)', ['desktop', 'notebook']);
                }

                if ($setorFiltro !== '') {
                    $q->where('setor', $setorFiltro);
                }
            });

        if ($origemTela === 'externos') {
            $query->where('eh_tela_integrada', false);
        } elseif ($origemTela === 'integrada') {
            $query->where('eh_tela_integrada', true);
        }

        if ($qtdFiltro !== '') {
            $idsFiltrados = [];
            foreach ($externosPorMaquina as $eqId => $qtd) {
                if ($qtdFiltro === '1' && $qtd === 1) {
                    $idsFiltrados[] = $eqId;
                } elseif ($qtdFiltro === '2' && $qtd === 2) {
                    $idsFiltrados[] = $eqId;
                } elseif ($qtdFiltro === '3+' && $qtd >= 3) {
                    $idsFiltrados[] = $eqId;
                }
            }
            $query->whereIn('equipamento_id', empty($idsFiltrados) ? [0] : $idsFiltrados);
        }

        if ($busca !== '') {
            $query->where(function ($q) use ($busca) {
                $q->where('fabricante', 'like', "%{$busca}%")
                  ->orWhere('modelo', 'like', "%{$busca}%")
                  ->orWhere('numero_serie', 'like', "%{$busca}%")
                  ->orWhereHas('equipamento', function ($eq) use ($busca) {
                      $eq->where('hostname', 'like', "%{$busca}%")
                         ->orWhere('nome', 'like', "%{$busca}%")
                         ->orWhere('numero_patrimonio', 'like', "%{$busca}%")
                         ->orWhere('setor', 'like', "%{$busca}%")
                         ->orWhereHas('especificacao', function ($esp) use ($busca) {
                             $esp->where('usuario_nome', 'like', "%{$busca}%")
                                 ->orWhere('usuario_login', 'like', "%{$busca}%");
                         });
                  });
            });
        }

        $paginacao = $query
            ->orderBy('eh_tela_integrada', 'asc')
            ->orderBy('equipamento_id', 'desc')
            ->orderBy('posicao', 'asc')
            ->paginate($perPage);

        $itensFormatados = $paginacao->getCollection()->map(function (EquipamentoMonitor $mon) use ($externosPorMaquina, $totaisPorMaquina) {
            $eq = $mon->equipamento;
            return [
                'id'                      => $mon->id,
                'posicao'                 => $mon->posicao,
                'eh_tela_integrada'       => (bool) $mon->eh_tela_integrada,
                'fabricante'              => $mon->fabricante,
                'modelo'                  => $mon->modelo,
                'numero_serie'            => $mon->numero_serie,
                'total_monitores_desktop' => $externosPorMaquina[$mon->equipamento_id] ?? 0,
                'total_telas_maquina'     => $totaisPorMaquina[$mon->equipamento_id] ?? 1,
                'desktop'                 => $eq ? [
                    'id'                => $eq->id,
                    'hostname'          => $eq->hostname,
                    'nome'              => $eq->nome,
                    'tipo'              => $eq->tipo,
                    'numero_patrimonio' => $eq->numero_patrimonio,
                    'setor'             => $eq->setor,
                    'status'            => $eq->status,
                    'usuario_nome'      => $eq->especificacao?->usuario_nome,
                    'usuario_login'     => $eq->especificacao?->usuario_login,
                ] : null,
            ];
        })->values();

        $setores = array_keys($setoresSet);
        sort($setores, SORT_NATURAL | SORT_FLAG_CASE);

        return response()->json([
            'resumo'    => $resumo,
            'setores'   => $setores,
            'paginacao' => [
                'data'         => $itensFormatados,
                'current_page' => $paginacao->currentPage(),
                'last_page'    => $paginacao->lastPage(),
                'per_page'     => $paginacao->perPage(),
                'total'        => $paginacao->total(),
            ],
        ], 200);
    }

    // 2. EXIBIR DETALHES DE UM EQUIPAMENTO ESPECÍFICO
    public function show(Request $request, $id)
    {
        $equipamento = Equipamento::with(['organizacao', 'especificacao', 'monitores'])->find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        $this->ocultarCamposRestritos($request, $equipamento);

        return response()->json($equipamento, 200);
    }

    // 3. CADASTRAR NOVO EQUIPAMENTO / ITEM DE ALMOXARIFADO (RESTRITO A ADMIN)
    public function store(Request $request)
    {
        $this->normalizarCamposUnicos($request);

        $dados = $request->validate([
            'nome'                            => 'required|string|max:255',
            'hostname'                        => 'nullable|string|max:255|unique:equipamentos,hostname',
            'numero_patrimonio'               => 'nullable|string|max:255|unique:equipamentos,numero_patrimonio',
            'numero_serie'                    => 'nullable|string|max:255|unique:equipamentos,numero_serie',
            'tipo'                            => 'required|string|max:255',
            'categoria'                       => 'nullable|in:computador,monitor,periferico,rede_impressao,outro',
            'status'                          => 'sometimes|string|max:255',
            'setor'                           => 'nullable|string|max:255',
            'quantidade'                      => 'nullable|integer|min:1|max:9999',
            'organizacao_id'                  => 'required|exists:organizacoes,id',
            'detalhes_almoxarifado'           => 'nullable|array',
            'detalhes_almoxarifado.*'         => 'nullable|string|max:1000',
            'especificacao'                   => 'nullable|array',
            'especificacao.fabricante_modelo' => 'nullable|string|max:255',
            'especificacao.processador'       => 'nullable|string|max:255',
            'especificacao.ram_total'         => 'nullable|string|max:255',
            'especificacao.discos_fisicos'    => 'nullable|string|max:255',
            'motivo'                          => 'nullable|string|max:2000',
        ], [
            'nome.required'             => 'Informe o nome ou modelo do equipamento/item.',
            'tipo.required'             => 'Selecione ou informe o tipo do item.',
            'hostname.unique'           => 'Já existe um equipamento cadastrado com este Hostname.',
            'numero_patrimonio.unique'  => 'Já existe um equipamento cadastrado com este Nº de Patrimônio.',
            'numero_serie.unique'       => 'Já existe um equipamento cadastrado com este Nº de Série.',
        ]);

        $categoria = $this->inferirCategoria($dados['categoria'] ?? null, $dados['tipo']);
        $temIdentificadorIndividual = !empty($dados['numero_patrimonio']) || !empty($dados['numero_serie']);
        $quantidade = $temIdentificadorIndividual ? 1 : (int) ($dados['quantidade'] ?? 1);
        $detalhes = $this->limparDetalhes($dados['detalhes_almoxarifado'] ?? null);

        $statusInicial = !empty($dados['status']) ? trim($dados['status']) : 'Em Estoque';
        $setorInicial = !empty($dados['setor']) ? trim($dados['setor']) : 'Almoxarifado';

        DB::beginTransaction();
        try {
            $equipamento = Equipamento::create([
                'nome'                  => trim($dados['nome']),
                'hostname'              => $dados['hostname'] ?? null,
                'numero_patrimonio'     => $dados['numero_patrimonio'] ?? null,
                'numero_serie'          => $dados['numero_serie'] ?? null,
                'tipo'                  => trim($dados['tipo']),
                'categoria'             => $categoria,
                'status'                => $statusInicial,
                'setor'                 => $setorInicial,
                'quantidade'            => $quantidade,
                'detalhes_almoxarifado' => $detalhes,
                'organizacao_id'        => $dados['organizacao_id'],
            ]);

            $espInput = $dados['especificacao'] ?? [];
            $dadosEspecificacao = array_filter([
                'fabricante_modelo' => isset($espInput['fabricante_modelo']) ? trim((string) $espInput['fabricante_modelo']) : null,
                'processador'       => isset($espInput['processador']) ? trim((string) $espInput['processador']) : null,
                'ram_total'         => isset($espInput['ram_total']) ? trim((string) $espInput['ram_total']) : null,
                'discos_fisicos'    => isset($espInput['discos_fisicos']) ? trim((string) $espInput['discos_fisicos']) : null,
            ], fn ($v) => $v !== null && $v !== '');

            if (!empty($dadosEspecificacao)) {
                EquipamentoEspecificacao::create(array_merge(
                    ['equipamento_id' => $equipamento->id],
                    $dadosEspecificacao
                ));
            }

            $tipoCadastro = TipoMovimentacao::firstOrCreate(['nome' => 'Cadastro Inicial']);
            $cadastradorId = $request->user()?->id ?? 1;
            $agora = now();

            $motivoPadrao = $quantidade > 1
                ? "Lote cadastrado no almoxarifado ({$quantidade} unidades — aguardando alocação)."
                : 'Item cadastrado no almoxarifado (aguardando alocação).';

            $movimentacao = Movimentacao::create([
                'tipo_movimentacao_id'  => $tipoCadastro->id,
                'cadastrador_id'        => $cadastradorId,
                'solicitante_id'        => null,
                'solicitante_nome'      => null,
                'solicitante_email'     => null,
                'setor_destino'         => $equipamento->setor,
                'status'                => 'Finalizado',
                'status_novo'           => $equipamento->status,
                'motivo'                => !empty($dados['motivo']) ? trim($dados['motivo']) : $motivoPadrao,
                'data_disponibilizacao' => $agora->toDateString(),
                'hora_disponibilizacao' => $agora->toTimeString(),
                'data_entrega'          => $agora->toDateString(),
                'hora_entrega'          => $agora->toTimeString(),
            ]);

            $movimentacao->itens()->create([
                'equipamento_id' => $equipamento->id,
                'quantidade'     => $equipamento->quantidade,
            ]);

            DB::commit();

            return response()->json([
                'message'     => 'Equipamento e histórico cadastrados com sucesso!',
                'equipamento' => $equipamento->load(['organizacao', 'especificacao', 'monitores']),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao salvar o equipamento e o histórico.',
                'erro'    => $e->getMessage()
            ], 500);
        }
    }

    // 4. ATUALIZAR DADOS CADASTRAIS DE UM EQUIPAMENTO (STATUS E SETOR VIA MOVIMENTAÇÕES)
    public function update(Request $request, $id)
    {
        $equipamento = Equipamento::with('especificacao')->find($id);

        if (!$equipamento) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        $this->normalizarCamposUnicos($request);

        $dados = $request->validate([
            'nome'                            => 'sometimes|required|string|max:255',
            'hostname'                        => 'sometimes|nullable|string|max:255|unique:equipamentos,hostname,' . $id,
            'numero_patrimonio'               => 'sometimes|nullable|string|max:255|unique:equipamentos,numero_patrimonio,' . $id,
            'numero_serie'                    => 'sometimes|nullable|string|max:255|unique:equipamentos,numero_serie,' . $id,
            'tipo'                            => 'sometimes|required|string|max:255',
            'categoria'                       => 'sometimes|nullable|in:computador,monitor,periferico,rede_impressao,outro',
            'quantidade'                      => 'sometimes|nullable|integer|min:1|max:9999',
            'organizacao_id'                  => 'sometimes|required|exists:organizacoes,id',
            'detalhes_almoxarifado'           => 'sometimes|nullable|array',
            'detalhes_almoxarifado.*'         => 'nullable|string|max:1000',
            'especificacao'                   => 'sometimes|nullable|array',
            'especificacao.fabricante_modelo' => 'nullable|string|max:255',
            'especificacao.processador'       => 'nullable|string|max:255',
            'especificacao.ram_total'         => 'nullable|string|max:255',
            'especificacao.discos_fisicos'    => 'nullable|string|max:255',
        ], [
            'hostname.unique'          => 'Já existe um equipamento cadastrado com este Hostname.',
            'numero_patrimonio.unique' => 'Já existe um equipamento cadastrado com este Nº de Patrimônio.',
            'numero_serie.unique'      => 'Já existe um equipamento cadastrado com este Nº de Série.',
        ]);

        DB::beginTransaction();
        try {
            $camposEquipamento = array_intersect_key($dados, array_flip([
                'nome', 'hostname', 'numero_patrimonio', 'numero_serie', 'tipo', 'categoria', 'quantidade', 'organizacao_id'
            ]));

            if (array_key_exists('detalhes_almoxarifado', $dados)) {
                $camposEquipamento['detalhes_almoxarifado'] = $this->limparDetalhes($dados['detalhes_almoxarifado']);
            }

            if (isset($camposEquipamento['tipo']) || array_key_exists('categoria', $camposEquipamento)) {
                $camposEquipamento['categoria'] = $this->inferirCategoria(
                    $camposEquipamento['categoria'] ?? $equipamento->categoria,
                    $camposEquipamento['tipo'] ?? $equipamento->tipo
                );
            }

            $equipamento->fill($camposEquipamento);

            // Regra híbrida: itens com patrimônio ou série são sempre individuais (quantidade = 1)
            if (!empty($equipamento->numero_patrimonio) || !empty($equipamento->numero_serie)) {
                $equipamento->quantidade = 1;
            } elseif (empty($equipamento->quantidade) || $equipamento->quantidade < 1) {
                $equipamento->quantidade = 1;
            }

            $alterados = array_keys($equipamento->getDirty());
            $equipamento->save();

            // Atualização opcional de especificações técnicas
            $atualizouEsp = false;
            $payloadEsp = [];

            if (array_key_exists('especificacao', $dados) && is_array($dados['especificacao'])) {
                foreach (['fabricante_modelo', 'processador', 'ram_total', 'discos_fisicos'] as $campoEsp) {
                    if (array_key_exists($campoEsp, $dados['especificacao'])) {
                        $val = trim((string) ($dados['especificacao'][$campoEsp] ?? ''));
                        $payloadEsp[$campoEsp] = $val === '' ? null : $val;
                    }
                }
            }

            if (!empty($payloadEsp)) {
                $esp = $equipamento->especificacao ?: new EquipamentoEspecificacao(['equipamento_id' => $equipamento->id]);
                $esp->fill($payloadEsp);
                $espDirty = array_keys($esp->getDirty());
                if (!empty($espDirty)) {
                    $esp->save();
                    $atualizouEsp = true;
                    $alterados = array_values(array_unique(array_merge($alterados, $espDirty)));
                }
            }

            if (!empty($alterados) || $atualizouEsp) {
                $tipoEdicao = TipoMovimentacao::firstOrCreate(['nome' => 'Edição Cadastral']);
                $cadastradorId = $request->user()?->id ?? 1;
                $agora = now();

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
                    'data_disponibilizacao' => $agora->toDateString(),
                    'hora_disponibilizacao' => $agora->toTimeString(),
                    'data_entrega'          => $agora->toDateString(),
                    'hora_entrega'          => $agora->toTimeString(),
                ]);

                $movimentacao->itens()->create([
                    'equipamento_id' => $equipamento->id,
                    'quantidade'     => $equipamento->quantidade ?? 1,
                ]);
            }

            DB::commit();

            $equipamentoAtualizado = $equipamento->fresh(['organizacao', 'especificacao', 'monitores']);
            $this->ocultarCamposRestritos($request, $equipamentoAtualizado);

            return response()->json([
                'message'     => 'Dados cadastrais atualizados com sucesso!',
                'equipamento' => $equipamentoAtualizado
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao atualizar o equipamento e registrar o histórico.',
                'erro'    => $e->getMessage()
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
                'quantidade'     => $equipamento->quantidade ?? 1,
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
                'erro'    => $e->getMessage()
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
                'quantidade'     => $equipamento->quantidade ?? 1,
            ]);

            DB::commit();

            return response()->json([
                'message'     => 'Equipamento restaurado com sucesso!',
                'equipamento' => $equipamento->fresh(['organizacao', 'especificacao', 'monitores'])
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erro ao restaurar o equipamento.',
                'erro'    => $e->getMessage()
            ], 500);
        }
    }
}
