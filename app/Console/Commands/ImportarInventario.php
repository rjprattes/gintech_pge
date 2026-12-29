<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Equipamento;
use App\Models\EquipamentoAcessoLog;
use App\Models\EquipamentoEspecificacao;
use App\Models\EquipamentoMonitor;
use App\Models\EquipamentoMonitorLog;
use App\Models\Movimentacao;
use App\Models\TipoMovimentacao;
use App\Support\ClassificadorPerifericos;
use App\Support\DetectorAlteracoesMonitor;

class ImportarInventario extends Command
{
    protected $signature = 'gintech:importar-inventario
                            {arquivo=storage/app/inventario_consolidado.csv}
                            {--detalhes=storage/app/inventario_detalhes.json : JSON auxiliar com periféricos e softwares detalhados}';
    protected $description = 'Importa e atualiza equipamentos, especificações de hardware, periféricos, softwares e monitores.';

    public function handle()
    {
        $caminhoArg = $this->argument('arquivo');
        $caminho = $this->resolverCaminho($caminhoArg);

        if (!file_exists($caminho)) {
            $this->error("Arquivo não encontrado em: {$caminho}");
            return Command::FAILURE;
        }

        $handle = fopen($caminho, 'r');
        if ($handle === false) {
            $this->error("Não foi possível abrir o arquivo.");
            return Command::FAILURE;
        }

        // Lê o cabeçalho usando ';' como delimitador
        $cabecalho = fgetcsv($handle, 0, ';');
        if (!$cabecalho) {
            $this->error("CSV vazio ou inválido.");
            fclose($handle);
            return Command::FAILURE;
        }

        // Remove o BOM UTF-8 (ï»¿) da primeira coluna se existir
        $cabecalho[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cabecalho[0]);
        $cabecalho = array_map('trim', $cabecalho);

        // Descobre dinamicamente todas as colunas Monitor_1, Monitor_2, ...
        $colunasMonitores = [];
        foreach ($cabecalho as $col) {
            if (preg_match('/^Monitor_(\d+)$/i', $col, $m)) {
                $colunasMonitores[(int) $m[1]] = $col;
            }
        }
        ksort($colunasMonitores);

        // Carrega JSON auxiliar de periféricos e softwares detalhados (se disponível)
        $detalhesPorMaquina = [];
        $caminhoDetalhes = $this->resolverCaminho((string) $this->option('detalhes'));
        if (file_exists($caminhoDetalhes)) {
            $jsonRaw = @file_get_contents($caminhoDetalhes);
            $decoded = $jsonRaw !== false ? json_decode($jsonRaw, true) : null;
            if (is_array($decoded)) {
                $detalhesPorMaquina = $decoded;
            }
        }

        $criados = 0;
        $atualizados = 0;
        $vinculadosCascata = 0;
        $ignoradosExcluidos = 0;
        $acessosRegistrados = 0;
        $alteracoesMonitores = 0;
        $erros = 0;

        $this->info("Iniciando importação de: {$caminho}");

        while (($linha = fgetcsv($handle, 0, ';')) !== false) {
            if (count($linha) !== count($cabecalho)) {
                $erros++;
                continue;
            }

            $row = array_combine($cabecalho, array_map('trim', $linha));
            $hostname = $row['Maquina'] ?? null;

            if (empty($hostname)) {
                $erros++;
                continue;
            }

            DB::beginTransaction();
            try {
                // 1. Limpeza de campos
                $fabricanteModelo = $this->limparValor($row['HW_Fabricante_Modelo'] ?? null);
                $serial = $this->limparSerial($row['HW_Service_Tag_Serial'] ?? null);
                $setor = $this->limparSetor($row['Usuario_Setor'] ?? null);
                $tipo = $this->inferirTipo($fabricanteModelo);
                $nome = $fabricanteModelo ?: $hostname;
                $patrimonio = $this->extrairPatrimonio($hostname);

                // 2. Busca em cascata (incluindo SoftDelete): hostname -> numero_serie -> numero_patrimonio
                // Evita duplicação e erros de UNIQUE quando o item foi cadastrado manualmente no almoxarifado
                // sem hostname ou após formatação/renomeação da máquina.
                $origemVinculo = 'hostname';
                $equipamento = Equipamento::withTrashed()
                    ->where('hostname', $hostname)
                    ->first();

                if (!$equipamento && $serial) {
                    $equipamento = Equipamento::withTrashed()
                        ->where('numero_serie', $serial)
                        ->first();
                    if ($equipamento) {
                        $origemVinculo = 'numero_serie';
                    }
                }

                if (!$equipamento && $patrimonio) {
                    $equipamento = Equipamento::withTrashed()
                        ->where('numero_patrimonio', $patrimonio)
                        ->first();
                    if ($equipamento) {
                        $origemVinculo = 'numero_patrimonio';
                    }
                }

                if ($equipamento && $equipamento->trashed()) {
                    // Respeita a exclusão lógica realizada por um administrador
                    DB::rollBack();
                    $ignoradosExcluidos++;
                    continue;
                }

                $ehNovoEquipamento = !$equipamento;

                if ($equipamento) {
                    $hostnameAnterior = $equipamento->hostname;

                    // Proteção extra contra colisão de UNIQUE com outro registro diferente
                    $serialSeguro = $equipamento->numero_serie;
                    if ($serial && $serial !== $equipamento->numero_serie) {
                        $serialEmUso = Equipamento::withTrashed()
                            ->where('numero_serie', $serial)
                            ->where('id', '!=', $equipamento->id)
                            ->exists();
                        if (!$serialEmUso) {
                            $serialSeguro = $serial;
                        }
                    }

                    $patrimonioSeguro = $equipamento->numero_patrimonio;
                    if (!$patrimonioSeguro && $patrimonio) {
                        $patrimonioEmUso = Equipamento::withTrashed()
                            ->where('numero_patrimonio', $patrimonio)
                            ->where('id', '!=', $equipamento->id)
                            ->exists();
                        if (!$patrimonioEmUso) {
                            $patrimonioSeguro = $patrimonio;
                        }
                    }

                    // Atualiza dados técnicos/cadastrais preservando status, setor e patrimônio já definidos manualmente
                    $equipamento->update([
                        'hostname'          => $hostname,
                        'nome'              => $nome,
                        'numero_serie'      => $serialSeguro,
                        'tipo'              => $tipo,
                        'categoria'         => $equipamento->categoria ?: 'computador',
                        'setor'             => $equipamento->setor ?: $setor,
                        'numero_patrimonio' => $patrimonioSeguro,
                    ]);

                    // Se vinculou um cadastro manual (almoxarifado) ou renomeado via Service Tag / Patrimônio, audita no histórico
                    if ($origemVinculo !== 'hostname' && $hostnameAnterior !== $hostname) {
                        $vinculadosCascata++;
                        $tipoVinculo = TipoMovimentacao::firstOrCreate(['nome' => 'Vínculo Automático AD']);
                        $agora = now();
                        $descAnterior = $hostnameAnterior
                            ? "hostname atualizado de '{$hostnameAnterior}' para '{$hostname}'"
                            : "hostname '{$hostname}' vinculado ao cadastro do almoxarifado";

                        $mov = Movimentacao::create([
                            'tipo_movimentacao_id'  => $tipoVinculo->id,
                            'cadastrador_id'        => 1,
                            'solicitante_id'        => null,
                            'setor_origem'          => $equipamento->setor,
                            'setor_destino'         => $equipamento->setor,
                            'status'                => 'Finalizado',
                            'status_anterior'       => $equipamento->status,
                            'status_novo'           => $equipamento->status,
                            'motivo'                => "Coleta AD localizou equipamento por {$origemVinculo}: {$descAnterior}.",
                            'data_disponibilizacao' => $agora->toDateString(),
                            'hora_disponibilizacao' => $agora->toTimeString(),
                            'data_entrega'          => $agora->toDateString(),
                            'hora_entrega'          => $agora->toTimeString(),
                        ]);

                        $mov->itens()->create([
                            'equipamento_id' => $equipamento->id,
                            'quantidade'     => $equipamento->quantidade ?? 1,
                        ]);
                    }

                    $atualizados++;
                } else {
                    $equipamento = Equipamento::create([
                        'hostname'          => $hostname,
                        'nome'              => $nome,
                        'numero_serie'      => $serial,
                        'tipo'              => $tipo,
                        'categoria'         => 'computador',
                        'status'            => 'Ativo',
                        'setor'             => $setor,
                        'numero_patrimonio' => $patrimonio,
                        'quantidade'        => 1,
                        'organizacao_id'    => 1,
                    ]);
                    $criados++;
                }

                // 3. Cria ou atualiza as Especificações Técnicas (1:1), preservando o Usuário Principal
                $dataColeta = $this->parseData($row['Data_Coleta'] ?? null);
                $ultimoBoot = $this->parseData($row['SO_Ultimo_Boot'] ?? null);
                $uptimeMinutos = $this->parseUptimeMinutos($row['SO_Uptime'] ?? null, $ultimoBoot, $dataColeta);

                $loginColetado = $this->limparValor($row['Usuario_Login'] ?? null);
                $nomeColetado = $this->limparValor($row['Usuario_Nome'] ?? null);
                $emailColetado = $this->limparValor($row['Usuario_Email'] ?? null);
                $cargoColetado = $this->limparValor($row['Usuario_Cargo'] ?? null);

                $especificacaoAtual = EquipamentoEspecificacao::where('equipamento_id', $equipamento->id)->first();
                $temPrincipal = $especificacaoAtual && ($especificacaoAtual->usuario_login || $especificacaoAtual->usuario_nome);
                $temUsuarioColetado = (bool) ($loginColetado || $nomeColetado);

                if (!$temPrincipal) {
                    // Primeiro vínculo da máquina assume como Usuário Principal
                    $principalLogin = $loginColetado;
                    $principalNome = $nomeColetado;
                    $principalEmail = $emailColetado;
                    $principalCargo = $cargoColetado;
                } elseif ($temUsuarioColetado && $this->mesmoUsuario($especificacaoAtual, $loginColetado, $nomeColetado, $emailColetado)) {
                    // Mesmo usuário principal: mantém titular e completa dados ausentes do AD
                    $principalLogin = $especificacaoAtual->usuario_login ?: $loginColetado;
                    $principalNome = $especificacaoAtual->usuario_nome ?: $nomeColetado;
                    $principalEmail = $especificacaoAtual->usuario_email ?: $emailColetado;
                    $principalCargo = $cargoColetado ?: $especificacaoAtual->usuario_cargo;
                } else {
                    // Outro usuário logou (ou coleta sem usuário): PRESERVA o Usuário Principal intacto!
                    $principalLogin = $especificacaoAtual->usuario_login;
                    $principalNome = $especificacaoAtual->usuario_nome;
                    $principalEmail = $especificacaoAtual->usuario_email;
                    $principalCargo = $especificacaoAtual->usuario_cargo;
                }

                $payloadEspecificacao = [
                    'fabricante_modelo'   => $fabricanteModelo,
                    'sistema_operacional' => $this->limparValor($row['SO_Sistema'] ?? null),
                    'ultimo_boot'         => $ultimoBoot,
                    'uptime_minutos'      => $uptimeMinutos,
                    'bios'                => $this->limparValor($row['HW_BIOS'] ?? null),
                    'processador'         => $this->limparValor($row['HW_Processador'] ?? null),
                    'ram_total'           => $this->limparValor($row['HW_RAM_Total'] ?? null),
                    'slots_memoria'       => $this->limparValor($row['HW_Slots_Memoria'] ?? null),
                    'placas_video'        => $this->limparValor($row['HW_Placas_Video'] ?? null),
                    'discos_fisicos'      => $this->limparValor($row['Armaz_Discos_Fisicos'] ?? null),
                    'particoes_logicas'   => $this->limparValor($row['Armaz_Particoes_Logicas'] ?? null),
                    'dominio_ad'          => $this->limparValor($row['Dominio_AD'] ?? null),
                    'endereco_ip'         => $this->limparValor($row['Rede_IP'] ?? null),
                    'usuario_login'       => $principalLogin,
                    'usuario_nome'        => $principalNome,
                    'usuario_email'       => $principalEmail,
                    'usuario_cargo'       => $principalCargo,
                    'diretorio_arquivo'   => $this->limparValor($row['Diretorio_Arquivo'] ?? null),
                    'data_coleta'         => $dataColeta,
                ];

                if ($temUsuarioColetado) {
                    $payloadEspecificacao['ultimo_acesso_login'] = $loginColetado;
                    $payloadEspecificacao['ultimo_acesso_nome'] = $nomeColetado;
                    $payloadEspecificacao['ultimo_acesso_email'] = $emailColetado;
                    $payloadEspecificacao['ultimo_acesso_cargo'] = $cargoColetado;
                    $payloadEspecificacao['ultimo_acesso_em'] = $dataColeta ?: now();
                }

                if (array_key_exists($hostname, $detalhesPorMaquina)) {
                    $det = $detalhesPorMaquina[$hostname];
                    $perifericosBrutos = is_array($det['perifericos'] ?? null) ? $det['perifericos'] : [];
                    $payloadEspecificacao['perifericos_conectados'] = ClassificadorPerifericos::classificarLista($perifericosBrutos);
                    $payloadEspecificacao['softwares_instalados'] = is_array($det['softwares'] ?? null) ? $det['softwares'] : [];
                }

                $especificacaoSalva = EquipamentoEspecificacao::updateOrCreate(
                    ['equipamento_id' => $equipamento->id],
                    $payloadEspecificacao
                );

                // 3.5. Registra histórico de acessos da máquina (sem duplicar a mesma coleta/usuário)
                if ($temUsuarioColetado) {
                    $ehPrincipalAtual = $this->mesmoUsuario($especificacaoSalva, $loginColetado, $nomeColetado, $emailColetado);
                    if ($this->registrarAcessoMaquina(
                        $equipamento->id,
                        $loginColetado,
                        $nomeColetado,
                        $emailColetado,
                        $cargoColetado,
                        $ehPrincipalAtual,
                        $principalNome ?: $principalLogin,
                        $dataColeta
                    )) {
                        $acessosRegistrados++;
                    }
                }

                // 4. Compara e atualiza os Monitores (detectando troca, alteração de ordem, conexão e remoção)
                $monitoresAnteriores = $equipamento->monitores()
                    ->orderBy('posicao')
                    ->get()
                    ->map(fn ($m) => [
                        'posicao'           => (int) $m->posicao,
                        'eh_tela_integrada' => (bool) $m->eh_tela_integrada,
                        'fabricante'        => $m->fabricante,
                        'modelo'            => $m->modelo,
                        'numero_serie'      => $m->numero_serie,
                    ])
                    ->values()
                    ->all();

                $monitoresNovos = [];
                foreach ($colunasMonitores as $posicao => $coluna) {
                    $rawMonitor = $row[$coluna] ?? '';
                    if ($this->monitorValido($rawMonitor)) {
                        $parsed = $this->parseMonitor($rawMonitor);
                        $ehTelaIntegrada = $this->ehTelaIntegradaNotebook($tipo, $parsed);
                        $monitoresNovos[] = [
                            'posicao'           => (int) $posicao,
                            'eh_tela_integrada' => $ehTelaIntegrada,
                            'fabricante'        => $parsed['fabricante'],
                            'modelo'            => $parsed['modelo'] ?: ($ehTelaIntegrada ? 'Tela Integrada do Notebook' : null),
                            'numero_serie'      => $parsed['serial'],
                            'raw_info'          => $rawMonitor,
                        ];
                    }
                }

                if (!$ehNovoEquipamento && $especificacaoAtual !== null) {
                    $eventosMonitores = DetectorAlteracoesMonitor::detectar($monitoresAnteriores, $monitoresNovos);
                    foreach ($eventosMonitores as $ev) {
                        $equipRelacionadoId = null;
                        $detalhesEvento = $ev['detalhes'];

                        // Se conectou ou trocou por um monitor com serial válido, verifica se veio de outra máquina
                        $serialNovo = $ev['monitor_novo']['numero_serie'] ?? null;
                        if (in_array($ev['tipo_evento'], ['Monitor Conectado', 'Troca de Monitor'], true)
                            && DetectorAlteracoesMonitor::serialValido($serialNovo)
                        ) {
                            $origemOutroPc = EquipamentoMonitor::with('equipamento:id,hostname,nome')
                                ->where('numero_serie', $serialNovo)
                                ->where('equipamento_id', '!=', $equipamento->id)
                                ->first();
                            if ($origemOutroPc && $origemOutroPc->equipamento) {
                                $equipRelacionadoId = $origemOutroPc->equipamento->id;
                                $nomeOutro = $origemOutroPc->equipamento->hostname ?: $origemOutroPc->equipamento->nome;
                                $detalhesEvento .= " (Serial também vinculado à máquina {$nomeOutro}).";
                            }
                        }

                        EquipamentoMonitorLog::create([
                            'equipamento_id'             => $equipamento->id,
                            'tipo_evento'                => $ev['tipo_evento'],
                            'posicao_anterior'           => $ev['posicao_anterior'],
                            'posicao_nova'               => $ev['posicao_nova'],
                            'monitor_anterior'           => $ev['monitor_anterior'],
                            'monitor_novo'               => $ev['monitor_novo'],
                            'equipamento_relacionado_id' => $equipRelacionadoId,
                            'detalhes'                   => $detalhesEvento,
                            'data_coleta'                => $dataColeta ?: now(),
                        ]);
                        $alteracoesMonitores++;
                    }
                }

                $equipamento->monitores()->delete();

                foreach ($monitoresNovos as $monNovo) {
                    EquipamentoMonitor::create([
                        'equipamento_id'    => $equipamento->id,
                        'posicao'           => $monNovo['posicao'],
                        'eh_tela_integrada' => $monNovo['eh_tela_integrada'],
                        'fabricante'        => $monNovo['fabricante'],
                        'modelo'            => $monNovo['modelo'],
                        'numero_serie'      => $monNovo['numero_serie'],
                        'raw_info'          => $monNovo['raw_info'],
                    ]);
                }

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                $erros++;
                $this->warn("Erro na máquina {$hostname}: " . $e->getMessage());
            }
        }

        fclose($handle);

        $this->info(
            "Importação concluída! Novos: {$criados} | Atualizados: {$atualizados} (vínculos em cascata: {$vinculadosCascata}) | Acessos registrados: {$acessosRegistrados} | Alterações de monitores: {$alteracoesMonitores} | Ignorados (excluídos): {$ignoradosExcluidos} | Erros: {$erros}"
        );

        return Command::SUCCESS;
    }

    private function resolverCaminho(string $caminho): string
    {
        // Aceita tanto caminho absoluto (Windows/UNC/Unix) quanto relativo à raiz do projeto
        if (preg_match('/^([a-zA-Z]:[\\\\\/]|[\\\\\/]{2}|\/)/', $caminho)) {
            return $caminho;
        }

        return base_path($caminho);
    }

    private function limparValor(?string $valor): ?string
    {
        if ($valor === null) return null;
        $valor = trim($valor);
        if ($valor === '' || $valor === '-' || strtoupper($valor) === 'N/A') {
            return null;
        }
        return $valor;
    }

    private function limparSerial(?string $serial): ?string
    {
        $serial = $this->limparValor($serial);
        if (!$serial) return null;

        // Ignora placeholders genéricos de placas-mãe
        if (stripos($serial, 'To be filled') !== false || stripos($serial, 'Default string') !== false) {
            return null;
        }
        return $serial;
    }

    private function limparSetor(?string $setor): ?string
    {
        $setor = $this->limparValor($setor);
        if (!$setor) return null;

        // Remove tudo a partir do '|' (ex: "PFI - Procuradoria Fiscal | N/A" -> "PFI - Procuradoria Fiscal")
        $partes = explode('|', $setor);
        return trim($partes[0]);
    }

    private function inferirTipo(?string $modelo): string
    {
        if (!$modelo) return 'Computador';

        $m = strtolower($modelo);
        if (str_contains($m, 'latitude') || str_contains($m, 'elitebook') || str_contains($m, '550xda') || str_contains($m, 'book')) {
            return 'Notebook';
        }
        if (str_contains($m, 'vmware') || str_contains($m, 'virtual')) {
            return 'Máquina Virtual';
        }
        return 'Desktop';
    }

    private function parseData(?string $data): ?string
    {
        if (empty($data)) return null;
        try {
            return Carbon::createFromFormat('d/m/Y H:i:s', $data)->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    private function parseUptimeMinutos(?string $uptimeTexto, ?string $ultimoBoot, ?string $dataColeta): ?int
    {
        $texto = $this->limparValor($uptimeTexto);
        if ($texto !== null) {
            $dias = 0;
            $horas = 0;
            $minutos = 0;
            $casou = false;

            if (preg_match('/(\d+)\s*d/i', $texto, $m)) {
                $dias = (int) $m[1];
                $casou = true;
            }
            if (preg_match('/(\d+)\s*h/i', $texto, $m)) {
                $horas = (int) $m[1];
                $casou = true;
            }
            if (preg_match('/(\d+)\s*m/i', $texto, $m)) {
                $minutos = (int) $m[1];
                $casou = true;
            }

            if ($casou) {
                return ($dias * 1440) + ($horas * 60) + $minutos;
            }
        }

        if ($ultimoBoot && $dataColeta) {
            try {
                $boot = Carbon::parse($ultimoBoot);
                $coleta = Carbon::parse($dataColeta);
                if ($coleta->greaterThanOrEqualTo($boot)) {
                    return (int) $boot->diffInMinutes($coleta);
                }
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }

    private function monitorValido(?string $raw): bool
    {
        if (empty($raw)) return false;
        if (stripos($raw, 'Nao foi possivel ler EDID') !== false) return false;
        return true;
    }

    private function parseMonitor(string $raw): array
    {
        $resultado = ['fabricante' => null, 'modelo' => null, 'serial' => null];

        // Padrão: "Fabricante: DEL | Modelo: DELL P2317H | Serial: DCHJ688S56TB"
        if (preg_match('/Fabricante:\s*([^|]+)/i', $raw, $m)) {
            $resultado['fabricante'] = trim($m[1]);
        }
        if (preg_match('/Modelo:\s*([^|]+)/i', $raw, $m)) {
            $resultado['modelo'] = trim($m[1]);
        }
        if (preg_match('/Serial:\s*(.+)$/i', $raw, $m)) {
            $serial = trim($m[1]);
            $resultado['serial'] = $serial !== '' ? $serial : null;
        }

        if ($resultado['modelo'] === '') {
            $resultado['modelo'] = null;
        }
        if ($resultado['fabricante'] === '') {
            $resultado['fabricante'] = null;
        }

        return $resultado;
    }

    /**
     * Identifica se o EDID coletado corresponde ao painel interno (tela própria) de um Notebook.
     * Painéis OEM internos (BOE, CMN, AUO, LGD, CSO, IVO, SHP, SDC, INX, etc.) em notebooks
     * normalmente vêm sem nome de modelo comercial e com serial '0' ou vazio.
     */
    private function ehTelaIntegradaNotebook(string $tipoEquipamento, array $parsed): bool
    {
        if (mb_strtolower(trim($tipoEquipamento)) !== 'notebook') {
            return false;
        }

        $fabricante = strtoupper(trim((string) ($parsed['fabricante'] ?? '')));
        $modelo = trim((string) ($parsed['modelo'] ?? ''));
        $serial = trim((string) ($parsed['serial'] ?? ''));

        $semModelo = $modelo === '' || strtoupper($modelo) === 'N/A';
        $serialGenerico = $serial === '' || $serial === '0' || strtoupper($serial) === 'N/A';

        $fabricantesPainelInterno = [
            'BOE', 'CMN', 'AUO', 'LGD', 'CSO', 'IVO', 'SHP', 'SDC', 'INX', 'NCP', 'SEC', 'KDC', 'APP',
        ];

        // Fabricante típico de painel LCD interno de notebook com modelo vazio ou serial genérico
        if (in_array($fabricante, $fabricantesPainelInterno, true) && ($semModelo || $serialGenerico)) {
            return true;
        }

        // Fallback: qualquer tela em notebook sem modelo comercial e sem serial real
        if ($semModelo && $serialGenerico) {
            return true;
        }

        return false;
    }

    private function extrairPatrimonio(string $hostname): ?string
    {
        if (preg_match('/(\d{4,5})$/', trim($hostname), $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * Verifica se o usuário coletado no AD corresponde ao mesmo Usuário Principal salvo na especificação.
     */
    private function mesmoUsuario(
        ?EquipamentoEspecificacao $especificacao,
        ?string $login,
        ?string $nome,
        ?string $email
    ): bool {
        if (!$especificacao) {
            return false;
        }

        $pLogin = mb_strtolower(trim((string) ($especificacao->usuario_login ?? '')));
        $cLogin = mb_strtolower(trim((string) ($login ?? '')));
        if ($pLogin !== '' && $cLogin !== '') {
            return $pLogin === $cLogin;
        }

        $pEmail = mb_strtolower(trim((string) ($especificacao->usuario_email ?? '')));
        $cEmail = mb_strtolower(trim((string) ($email ?? '')));
        if ($pEmail !== '' && $cEmail !== '') {
            return $pEmail === $cEmail;
        }

        $pNome = mb_strtolower(trim((string) ($especificacao->usuario_nome ?? '')));
        $cNome = mb_strtolower(trim((string) ($nome ?? '')));
        if ($pNome !== '' && $cNome !== '') {
            return $pNome === $cNome;
        }

        return false;
    }

    /**
     * Grava o histórico de acessos na máquina evitando duplicatas para o mesmo login/coleta.
     */
    private function registrarAcessoMaquina(
        int $equipamentoId,
        ?string $login,
        ?string $nome,
        ?string $email,
        ?string $cargo,
        bool $ehPrincipal,
        ?string $principalRotulo,
        $dataColeta
    ): bool {
        $loginNorm = mb_strtolower(trim((string) ($login ?? '')));
        $nomeNorm = mb_strtolower(trim((string) ($nome ?? '')));

        $ultimoLog = EquipamentoAcessoLog::where('equipamento_id', $equipamentoId)
            ->orderByDesc('id')
            ->first();

        // 1. Primeiro registro de acesso desta máquina (carga inicial ou máquina nova)
        if (!$ultimoLog) {
            EquipamentoAcessoLog::create([
                'equipamento_id'       => $equipamentoId,
                'usuario_login'        => $login,
                'usuario_nome'         => $nome,
                'usuario_email'        => $email,
                'usuario_cargo'        => $cargo,
                'tipo_evento'          => 'Acesso Inicial',
                'eh_usuario_principal' => $ehPrincipal,
                'origem'               => 'inventario_ad',
                'observacao'           => $ehPrincipal
                    ? 'Usuário principal registrado a partir da coleta AD.'
                    : 'Primeiro acesso detectado via coleta AD.',
                'data_coleta'          => $dataColeta ?: now(),
            ]);
            return true;
        }

        $ultimoLoginNorm = mb_strtolower(trim((string) ($ultimoLog->usuario_login ?? '')));
        $ultimoNomeNorm = mb_strtolower(trim((string) ($ultimoLog->usuario_nome ?? '')));
        $mesmoDoUltimo = ($loginNorm !== '' && $ultimoLoginNorm !== '')
            ? ($loginNorm === $ultimoLoginNorm)
            : ($nomeNorm !== '' && $nomeNorm === $ultimoNomeNorm);

        $dataColetaStr = $dataColeta ? Carbon::parse($dataColeta)->format('Y-m-d H:i:s') : null;
        $ultimoDataStr = $ultimoLog->data_coleta ? $ultimoLog->data_coleta->format('Y-m-d H:i:s') : null;

        // Se é o mesmo usuário do último log: evita poluir em reimportações a cada 4h.
        // Atualiza apenas a data_coleta se o mesmo acesso foi reconfirmado depois.
        if ($mesmoDoUltimo) {
            if ($dataColetaStr && (!$ultimoDataStr || $dataColetaStr > $ultimoDataStr)) {
                $ultimoLog->update(['data_coleta' => $dataColeta]);
            }
            return false;
        }

        // Evita duplicar exatamente o mesmo evento (equipamento + login + data_coleta)
        if ($dataColetaStr) {
            $jaRegistrado = EquipamentoAcessoLog::where('equipamento_id', $equipamentoId)
                ->where('data_coleta', $dataColetaStr)
                ->where(function ($q) use ($login, $nome) {
                    if ($login) {
                        $q->whereRaw('LOWER(usuario_login) = ?', [mb_strtolower($login)]);
                    } elseif ($nome) {
                        $q->whereRaw('LOWER(usuario_nome) = ?', [mb_strtolower($nome)]);
                    }
                })
                ->exists();
            if ($jaRegistrado) {
                return false;
            }
        }

        $tipoEvento = $ehPrincipal ? 'Retorno do Principal' : 'Novo Acesso';
        $observacao = $ehPrincipal
            ? 'Usuário principal retomou o acesso nesta estação.'
            : 'Acesso diferente do usuário principal (' . ($principalRotulo ?: 'não definido') . '). Principal preservado.';

        EquipamentoAcessoLog::create([
            'equipamento_id'       => $equipamentoId,
            'usuario_login'        => $login,
            'usuario_nome'         => $nome,
            'usuario_email'        => $email,
            'usuario_cargo'        => $cargo,
            'tipo_evento'          => $tipoEvento,
            'eh_usuario_principal' => $ehPrincipal,
            'origem'               => 'inventario_ad',
            'observacao'           => $observacao,
            'data_coleta'          => $dataColeta ?: now(),
        ]);

        return true;
    }
}
