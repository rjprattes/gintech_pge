<?php

namespace App\Console\Commands;

use App\Support\ClassificadorPerifericos;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;

class SincronizarInventario extends Command
{
    protected $signature = 'gintech:sincronizar-inventario
                            {--pasta= : Pasta (rede ou local) contendo os arquivos .txt de inventário}
                            {--saida=storage/app/inventario_consolidado.csv : Caminho do CSV consolidado de saída}
                            {--apenas-csv : Apenas gera o CSV consolidado sem importar para o banco}';

    protected $description = 'Extrai os arquivos .txt mais atuais do inventário, substitui o CSV consolidado e sincroniza o banco de dados.';

    public function handle(): int
    {
        $pasta = $this->option('pasta') ?: env('GINTECH_INVENTARIO_PASTA');

        if (empty($pasta)) {
            $this->error('Pasta de inventário não configurada. Defina GINTECH_INVENTARIO_PASTA no .env ou passe --pasta="..."');
            return Command::FAILURE;
        }

        if (!is_dir($pasta) || !is_readable($pasta)) {
            $this->error("Pasta de inventário inacessível: {$pasta}");
            return Command::FAILURE;
        }

        $caminhoSaida = $this->resolverCaminho((string) $this->option('saida'));
        $dirSaida = dirname($caminhoSaida);
        if (!is_dir($dirSaida)) {
            mkdir($dirSaida, 0775, true);
        }

        $this->info("Lendo arquivos .txt em: {$pasta}");
        $arquivos = $this->listarArquivosTxt($pasta);

        if (empty($arquivos)) {
            $this->error("Nenhum arquivo .txt encontrado em: {$pasta}");
            return Command::FAILURE;
        }

        $registros = [];
        $falhasLeitura = 0;

        foreach ($arquivos as $arquivo) {
            try {
                $registros[] = $this->extrairArquivo($arquivo);
            } catch (\Throwable $e) {
                $falhasLeitura++;
                $this->warn("Falha ao ler {$arquivo}: " . $e->getMessage());
            }
        }

        if (empty($registros)) {
            $this->error('Nenhum arquivo pôde ser processado. O CSV anterior foi preservado.');
            return Command::FAILURE;
        }

        // Cria colunas dinâmicas (Monitor_1, Monitor_2, ...) conforme o máximo encontrado
        // e separa os arrays detalhados de periféricos/softwares para gravação em JSON auxiliar
        $maxMonitores = 0;
        foreach ($registros as $r) {
            $qtd = count($r['_monitores_lista']);
            if ($qtd > $maxMonitores) {
                $maxMonitores = $qtd;
            }
        }

        $detalhesPorMaquina = [];
        foreach ($registros as &$r) {
            $lista = $r['_monitores_lista'];
            $perifericosLista = $r['_perifericos_lista'];
            $softwaresLista = $r['_softwares_lista'];
            unset($r['_monitores_lista'], $r['_perifericos_lista'], $r['_softwares_lista']);

            $detalhesPorMaquina[$r['Maquina']] = [
                'perifericos' => $perifericosLista,
                'softwares'   => $softwaresLista,
            ];

            for ($i = 1; $i <= $maxMonitores; $i++) {
                $r["Monitor_{$i}"] = $lista[$i - 1] ?? '';
            }
        }
        unset($r);

        $colunas = array_keys($registros[0]);

        // Gravação atômica via arquivo temporário para nunca corromper o CSV atual
        $arquivoTmp = $caminhoSaida . '.tmp';
        $fp = fopen($arquivoTmp, 'w');
        if ($fp === false) {
            $this->error("Não foi possível criar o arquivo temporário: {$arquivoTmp}");
            return Command::FAILURE;
        }

        // UTF-8 com BOM e separador ';' garantem abertura direta no Excel em PT-BR
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, $colunas, ';', '"', '');

        foreach ($registros as $registro) {
            $linha = [];
            foreach ($colunas as $col) {
                $linha[] = $registro[$col] ?? '';
            }
            fputcsv($fp, $linha, ';', '"', '');
        }
        fclose($fp);

        // Substitui o CSV final com segurança (compatível com Windows)
        if (!@rename($arquivoTmp, $caminhoSaida)) {
            if (!@copy($arquivoTmp, $caminhoSaida)) {
                @unlink($arquivoTmp);
                $this->error("Não foi possível substituir o arquivo: {$caminhoSaida}");
                return Command::FAILURE;
            }
            @unlink($arquivoTmp);
        }

        // Gravação atômica do JSON auxiliar com periféricos e softwares detalhados (mantém o CSV limpo para Excel)
        $caminhoDetalhes = $this->resolverCaminho('storage/app/inventario_detalhes.json');
        $detalhesTmp = $caminhoDetalhes . '.tmp';
        $jsonDetalhes = json_encode($detalhesPorMaquina, JSON_UNESCAPED_UNICODE);
        if ($jsonDetalhes !== false && @file_put_contents($detalhesTmp, $jsonDetalhes) !== false) {
            if (!@rename($detalhesTmp, $caminhoDetalhes)) {
                @copy($detalhesTmp, $caminhoDetalhes);
                @unlink($detalhesTmp);
            }
        }

        $totalProcessados = count($registros);
        $this->info("CSV consolidado atualizado! {$totalProcessados} arquivo(s) processado(s) (falhas de leitura: {$falhasLeitura}) -> {$caminhoSaida}");

        if ($this->option('apenas-csv')) {
            return Command::SUCCESS;
        }

        return $this->call('gintech:importar-inventario', [
            'arquivo'    => $caminhoSaida,
            '--detalhes' => $caminhoDetalhes,
        ]);
    }

    /**
     * Lista recursivamente todos os arquivos .txt ordenados pelo caminho.
     *
     * @return array<int, string>
     */
    private function listarArquivosTxt(string $pasta): array
    {
        $arquivos = [];
        $dirIterator = new RecursiveDirectoryIterator(
            $pasta,
            FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO
        );
        $iterator = new RecursiveIteratorIterator(
            $dirIterator,
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD
        );

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile() && strtolower($fileInfo->getExtension()) === 'txt') {
                $arquivos[] = $fileInfo->getPathname();
            }
        }

        sort($arquivos, SORT_NATURAL | SORT_FLAG_CASE);
        return $arquivos;
    }

    /**
     * Lê o arquivo tratando codificações comuns geradas no Windows/PowerShell.
     */
    private function lerTexto(string $caminho): string
    {
        $raw = @file_get_contents($caminho);
        if ($raw === false) {
            throw new \RuntimeException('Não foi possível ler o arquivo.');
        }

        if (str_starts_with($raw, "\xFF\xFE")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($raw, "\xFE\xFF")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        if (str_contains(substr($raw, 0, 200), "\x00")) {
            return mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            return substr($raw, 3);
        }
        if (mb_check_encoding($raw, 'UTF-8')) {
            return $raw;
        }

        return mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    /**
     * Extrai os campos estruturados do .txt de inventário (espelhando o parser original).
     *
     * @return array<string, mixed>
     */
    private function extrairArquivo(string $caminho): array
    {
        $texto = $this->lerTexto($caminho);
        $linhas = preg_split("/\r\n|\n|\r/", $texto) ?: [];

        $cabecalho = [];
        $secoes = ['1' => [], '2' => [], '3' => [], '4' => [], '5' => []];
        $monitores = [];
        $perifericosBrutos = [];
        $softwaresBrutos = [];

        $secaoAtual = null;
        $chaveAtual = null;
        $maquina = pathinfo($caminho, PATHINFO_FILENAME);

        foreach ($linhas as $linha) {
            $linhaStrip = trim($linha);
            if ($linhaStrip === '' || str_starts_with($linhaStrip, '=')) {
                continue;
            }

            // Nome da máquina no cabeçalho
            if (preg_match('/INVENTARIO DE HARDWARE, REDE E PERIFERICOS\s*-\s*(.+)/i', $linhaStrip, $m)) {
                $maquina = trim($m[1]);
                continue;
            }

            // Identifica início de tópico: ex. [3. HARDWARE & PROCESSAMENTO]
            if (preg_match('/^\[(\d+)\./', $linhaStrip, $m)) {
                $secaoAtual = $m[1];
                $chaveAtual = null;
                continue;
            }

            // Dados do topo (antes do tópico 1)
            if ($secaoAtual === null) {
                if (str_contains($linha, ':')) {
                    [$chave, $valor] = explode(':', $linha, 2);
                    $cabecalho[trim($chave)] = trim($valor);
                }
                continue;
            }

            // Tópicos 1, 3 e 4 (campos chave: valor e listas com "-")
            if (isset($secoes[$secaoAtual])) {
                if (str_starts_with($linhaStrip, '-')) {
                    $item = trim(substr($linhaStrip, 1));
                    if ($chaveAtual !== null) {
                        $secoes[$secaoAtual][$chaveAtual][] = $item;
                    }
                } elseif (str_contains($linha, ':')) {
                    [$chave, $valor] = explode(':', $linha, 2);
                    $chaveAtual = trim($chave);
                    $valor = trim($valor);
                    $secoes[$secaoAtual][$chaveAtual] ??= [];
                    if ($valor !== '') {
                        $secoes[$secaoAtual][$chaveAtual][] = $valor;
                    }
                }
                continue;
            }

            // Tópico 6 (Monitores)
            if ($secaoAtual === '6') {
                $item = str_starts_with($linhaStrip, '-')
                    ? trim(substr($linhaStrip, 1))
                    : $linhaStrip;
                $monitores[] = $item;
                continue;
            }

            // Tópico 8 (Periféricos Conectados)
            if ($secaoAtual === '8') {
                $item = str_starts_with($linhaStrip, '-')
                    ? trim(substr($linhaStrip, 1))
                    : $linhaStrip;
                if ($item !== '' && stripos($item, 'nenhum periferico') === false) {
                    $perifericosBrutos[] = $item;
                }
                continue;
            }

            // Tópico 9 (Softwares Instalados)
            if ($secaoAtual === '9') {
                $item = str_starts_with($linhaStrip, '-')
                    ? trim(substr($linhaStrip, 1))
                    : $linhaStrip;
                if ($item !== '' && stripos($item, 'nenhum software') === false) {
                    $softwaresBrutos[] = $item;
                }
            }
        }

        $perifericos = $this->parsePerifericos($perifericosBrutos);
        $softwares = $this->parseSoftwares($softwaresBrutos);

        $pegar = static function (string $secao, string $chave) use ($secoes): string {
            $valores = $secoes[$secao][$chave] ?? [];
            return implode(' ; ', $valores);
        };

        // Extrai Sistema Operacional, Último Boot e Uptime do tópico 2 ([2. SISTEMA OPERACIONAL])
        $soSistema = $pegar('2', 'Sistema');
        $ultimoBootBruto = $pegar('2', 'Ultimo Boot');
        $soUltimoBoot = '';
        $soUptime = '';
        if ($ultimoBootBruto !== '') {
            if (preg_match('/(\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}:\d{2})/', $ultimoBootBruto, $mBoot)) {
                $soUltimoBoot = trim($mBoot[1]);
            }
            if (preg_match('/Uptime:\s*([^)]+)/i', $ultimoBootBruto, $mUp)) {
                $soUptime = trim($mUp[1]);
            }
        }

        // Extrai IPs dos adaptadores ativos no tópico 5 ([5. REDE & CONECTIVIDADE])
        $ipsEncontrados = [];
        foreach (($secoes['5']['Adaptadores Ativos'] ?? []) as $linhaAdaptador) {
            if (preg_match('/\bIP:\s*([^|\r\n]+)/i', $linhaAdaptador, $mIp)) {
                $bruto = trim($mIp[1]);
                foreach (preg_split('/\s*,\s*/', $bruto) ?: [] as $ip) {
                    $ip = trim($ip);
                    if ($ip !== '' && strtoupper($ip) !== 'N/A' && $ip !== '-') {
                        $ipsEncontrados[] = $ip;
                    }
                }
            }
        }
        $ipsEncontrados = array_values(array_unique($ipsEncontrados));
        $redeIp = implode(' ; ', $ipsEncontrados);

        $diretorioPai = dirname($caminho);
        $realPai = realpath($diretorioPai);

        return [
            // Identificação e Origem
            'Maquina'                 => $maquina,
            'Diretorio_Arquivo'       => $realPai !== false ? $realPai : $diretorioPai,
            'Data_Coleta'             => $cabecalho['Data/Hora da Coleta'] ?? '',
            'Dominio_AD'              => $cabecalho['Dominio / LogonSrv'] ?? '',
            // Tópico 1 - Usuário Atual & Active Directory
            'Usuario_Login'           => $pegar('1', 'Login'),
            'Usuario_Nome'            => $pegar('1', 'Nome Completo'),
            'Usuario_Email'           => $pegar('1', 'E-mail'),
            'Usuario_Setor'           => $pegar('1', 'Setor / Lotacao'),
            'Usuario_Cargo'           => $pegar('1', 'Cargo'),
            // Tópico 2 - Sistema Operacional & Uptime
            'SO_Sistema'              => $soSistema,
            'SO_Ultimo_Boot'          => $soUltimoBoot,
            'SO_Uptime'               => $soUptime,
            // Tópico 3 - Hardware & Processamento
            'HW_Fabricante_Modelo'    => $pegar('3', 'Fabricante / Modelo'),
            'HW_Service_Tag_Serial'   => $pegar('3', 'Service Tag / Serial'),
            'HW_BIOS'                 => $pegar('3', 'Versao da BIOS'),
            'HW_Processador'          => $pegar('3', 'Processador'),
            'HW_RAM_Total'            => $pegar('3', 'Memoria RAM Total'),
            'HW_Slots_Memoria'        => $pegar('3', 'Slots de Memoria'),
            'HW_Placas_Video'         => $pegar('3', 'Placa(s) de Video'),
            // Tópico 4 - Armazenamento
            'Armaz_Discos_Fisicos'    => $pegar('4', 'Discos Fisicos'),
            'Armaz_Particoes_Logicas' => $pegar('4', 'Particoes Logicas'),
            // Tópico 5 - Rede & Conectividade
            'Rede_IP'                 => $redeIp,
            // Tópico 6 - Monitores Conectados
            'Monitores_Qtd'           => count($monitores),
            // Tópicos 8 e 9 - Contagens no CSV + listas detalhadas no JSON auxiliar
            'Perifericos_Qtd'         => ClassificadorPerifericos::contarPerifericosReais($perifericos),
            'Softwares_Qtd'           => count($softwares),
            '_monitores_lista'        => $monitores,
            '_perifericos_lista'      => $perifericos,
            '_softwares_lista'        => $softwares,
        ];
    }

    /**
     * Estrutura, classifica e consolida periféricos do tópico 8 (ex.: "[Camera] USB2.0 PC CAMERA (Status: OK)").
     *
     * @param array<int, string> $linhas
     * @return array<int, array{categoria: string, categoria_amigavel: string, grupo: string, nome: string, status: ?string, quantidade: int}>
     */
    private function parsePerifericos(array $linhas): array
    {
        $brutos = [];
        foreach ($linhas as $linha) {
            $categoria = 'Outro';
            $nome = $linha;
            $status = null;

            if (preg_match('/^\[([^\]]+)\]\s*(.+?)(?:\s*\(Status:\s*([^)]+)\))?$/i', $linha, $m)) {
                $categoria = trim($m[1]);
                $nome = trim($m[2]);
                $status = isset($m[3]) ? trim($m[3]) : null;
            }

            $brutos[] = [
                'categoria'  => $categoria,
                'nome'       => $nome,
                'status'     => $status,
                'quantidade' => 1,
            ];
        }

        return ClassificadorPerifericos::classificarLista($brutos);
    }

    /**
     * Estrutura softwares do tópico 9 (ex.: "7-Zip 24.07 (x64) | Versao: 24.07 | Fabricante: Igor Pavlov").
     *
     * @param array<int, string> $linhas
     * @return array<int, array{nome: string, versao: ?string, fabricante: ?string}>
     */
    private function parseSoftwares(array $linhas): array
    {
        $lista = [];
        $vistos = [];

        foreach ($linhas as $linha) {
            $partes = array_map('trim', explode('|', $linha));
            $nome = $partes[0] ?? '';
            if ($nome === '') {
                continue;
            }

            $versao = null;
            $fabricante = null;

            foreach (array_slice($partes, 1) as $parte) {
                if (preg_match('/^Vers(?:a|ã)o:\s*(.+)$/iu', $parte, $m)) {
                    $v = trim($m[1]);
                    $versao = ($v !== '' && strtoupper($v) !== 'N/A') ? $v : null;
                } elseif (preg_match('/^Fabricante:\s*(.+)$/iu', $parte, $m)) {
                    $f = trim($m[1]);
                    $fabricante = ($f !== '' && strtoupper($f) !== 'N/A') ? $f : null;
                }
            }

            $chave = mb_strtolower($nome . '|' . ($versao ?? ''));
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;

            $lista[] = [
                'nome'       => $nome,
                'versao'     => $versao,
                'fabricante' => $fabricante,
            ];
        }

        return $lista;
    }

    private function resolverCaminho(string $caminho): string
    {
        if (preg_match('/^([a-zA-Z]:[\\\\\/]|[\\\\\/]{2}|\/)/', $caminho)) {
            return $caminho;
        }

        return base_path($caminho);
    }
}
