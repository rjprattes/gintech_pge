<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Equipamento;
use App\Models\EquipamentoEspecificacao;
use App\Models\EquipamentoMonitor;
use App\Models\Movimentacao;
use App\Models\TipoMovimentacao;

class ImportarInventario extends Command
{
    protected $signature = 'gintech:importar-inventario {arquivo=storage/app/inventario_consolidado.csv}';
    protected $description = 'Importa e atualiza equipamentos, especificações de hardware e monitores a partir do CSV consolidado.';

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

        $criados = 0;
        $atualizados = 0;
        $vinculadosCascata = 0;
        $ignoradosExcluidos = 0;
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

                // 3. Cria ou atualiza as Especificações Técnicas (1:1)
                $dataColeta = $this->parseData($row['Data_Coleta'] ?? null);
                $ultimoBoot = $this->parseData($row['SO_Ultimo_Boot'] ?? null);
                $uptimeMinutos = $this->parseUptimeMinutos($row['SO_Uptime'] ?? null, $ultimoBoot, $dataColeta);

                EquipamentoEspecificacao::updateOrCreate(
                    ['equipamento_id' => $equipamento->id],
                    [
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
                        'usuario_login'       => $this->limparValor($row['Usuario_Login'] ?? null),
                        'usuario_nome'        => $this->limparValor($row['Usuario_Nome'] ?? null),
                        'usuario_email'       => $this->limparValor($row['Usuario_Email'] ?? null),
                        'usuario_cargo'       => $this->limparValor($row['Usuario_Cargo'] ?? null),
                        'diretorio_arquivo'   => $this->limparValor($row['Diretorio_Arquivo'] ?? null),
                        'data_coleta'         => $dataColeta,
                    ]
                );

                // 4. Atualiza os Monitores (limpa os antigos da máquina e insere os válidos da coleta)
                $equipamento->monitores()->delete();

                foreach ($colunasMonitores as $posicao => $coluna) {
                    $rawMonitor = $row[$coluna] ?? '';
                    if ($this->monitorValido($rawMonitor)) {
                        $parsed = $this->parseMonitor($rawMonitor);
                        EquipamentoMonitor::create([
                            'equipamento_id' => $equipamento->id,
                            'posicao'        => $posicao,
                            'fabricante'     => $parsed['fabricante'],
                            'modelo'         => $parsed['modelo'],
                            'numero_serie'   => $parsed['serial'],
                            'raw_info'       => $rawMonitor,
                        ]);
                    }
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
            "Importação concluída! Novos: {$criados} | Atualizados: {$atualizados} (vínculos em cascata: {$vinculadosCascata}) | Ignorados (excluídos): {$ignoradosExcluidos} | Erros: {$erros}"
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
            $resultado['serial'] = trim($m[1]);
        }

        return $resultado;
    }

    private function extrairPatrimonio(string $hostname): ?string
    {
        if (preg_match('/(\d{4,5})$/', trim($hostname), $matches)) {
            return $matches[1];
        }
        return null;
    }
}
