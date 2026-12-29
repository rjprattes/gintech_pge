<?php

namespace App\Support;

class ClassificadorPerifericos
{
    /**
     * Classifica, normaliza e consolida (deduplicando perfis Bluetooth duplicados)
     * a lista de periféricos coletados no tópico 8 do inventário.
     *
     * Grupos retornados:
     * - 'periferico' : Periféricos físicos externos e Bluetooth pareados
     * - 'rede'       : Impressoras e scanners de rede / WSD
     * - 'integrado'  : Hardware embutido na máquina ou no monitor (câmera/áudio/touchpad/adaptador BT)
     * - 'sistema'    : Drivers virtuais, enumeradores e entradas genéricas do Windows
     *
     * @param array<int, array<string, mixed>> $itens
     * @return array<int, array{
     *     categoria: string,
     *     categoria_amigavel: string,
     *     grupo: string,
     *     nome: string,
     *     status: ?string,
     *     quantidade: int
     * }>
     */
    public static function classificarLista(array $itens): array
    {
        // 1ª passagem: identifica nomes-base de dispositivos Bluetooth pareados nesta máquina
        // para consolidar os 3~4 perfis que o Windows cria (Avrcp, Hands-Free, A2DP SNK, -LE, duplicata MEDIA).
        $bluetoothBases = [];
        foreach ($itens as $item) {
            $cat = trim((string) ($item['categoria'] ?? 'Outro'));
            $nome = trim((string) ($item['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }

            if (strcasecmp($cat, 'Bluetooth') === 0) {
                if (self::ehSistemaBluetooth($nome) || self::ehAdaptadorBluetoothIntegrado($nome) || self::ehImpressoraRede($nome)) {
                    continue;
                }
                $base = self::normalizarNomeBluetooth($nome);
                if ($base !== '') {
                    $bluetoothBases[mb_strtolower($base)] = $base;
                }
            } elseif (strcasecmp($cat, 'MEDIA') === 0) {
                if (self::ehPerfilAudioBluetooth($nome)) {
                    $base = self::normalizarNomeBluetooth($nome);
                    if ($base !== '') {
                        $bluetoothBases[mb_strtolower($base)] = $base;
                    }
                }
            }
        }

        // 2ª passagem: classifica e consolida
        $consolidados = [];
        foreach ($itens as $item) {
            $catOriginal = trim((string) ($item['categoria'] ?? 'Outro'));
            $nomeOriginal = trim((string) ($item['nome'] ?? ''));
            if ($nomeOriginal === '') {
                continue;
            }

            $status = isset($item['status']) && trim((string) $item['status']) !== ''
                ? trim((string) $item['status'])
                : null;
            $quantidade = max(1, (int) ($item['quantidade'] ?? 1));

            [$grupo, $categoriaAmigavel, $nomeFinal, $ehConsolidadoBt] = self::classificarItem(
                $catOriginal,
                $nomeOriginal,
                $bluetoothBases
            );

            $chave = mb_strtolower($grupo . '|' . $categoriaAmigavel . '|' . $nomeFinal);

            if (!isset($consolidados[$chave])) {
                $consolidados[$chave] = [
                    'categoria'          => $catOriginal,
                    'categoria_amigavel' => $categoriaAmigavel,
                    'grupo'              => $grupo,
                    'nome'               => $nomeFinal,
                    'status'             => $status,
                    'quantidade'         => $ehConsolidadoBt ? 1 : $quantidade,
                ];
            } else {
                // Para dispositivos Bluetooth consolidados de múltiplos perfis (Avrcp/Hands-Free/MEDIA),
                // trata-se do mesmo aparelho físico (mantém quantidade = 1).
                if (!$ehConsolidadoBt) {
                    $consolidados[$chave]['quantidade'] += $quantidade;
                }
                // Prioriza status OK se algum perfil estiver OK
                if ($consolidados[$chave]['status'] !== 'OK' && $status === 'OK') {
                    $consolidados[$chave]['status'] = 'OK';
                }
            }
        }

        // Ordena: periferico -> rede -> integrado -> sistema, depois por categoria amigável e nome
        $ordemGrupo = [
            'periferico' => 1,
            'rede'       => 2,
            'integrado'  => 3,
            'sistema'    => 4,
        ];

        $lista = array_values($consolidados);
        usort($lista, function (array $a, array $b) use ($ordemGrupo) {
            $ga = $ordemGrupo[$a['grupo']] ?? 9;
            $gb = $ordemGrupo[$b['grupo']] ?? 9;
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }

            $cmpCat = strcasecmp($a['categoria_amigavel'], $b['categoria_amigavel']);
            if ($cmpCat !== 0) {
                return $cmpCat;
            }

            return strcasecmp($a['nome'], $b['nome']);
        });

        return $lista;
    }

    /**
     * Conta apenas periféricos físicos / Bluetooth pareados (grupo 'periferico').
     *
     * @param array<int, array<string, mixed>> $listaClassificada
     */
    public static function contarPerifericosReais(array $listaClassificada): int
    {
        $total = 0;
        foreach ($listaClassificada as $item) {
            if (($item['grupo'] ?? '') === 'periferico') {
                $total += max(1, (int) ($item['quantidade'] ?? 1));
            }
        }
        return $total;
    }

    /**
     * @param array<string, string> $bluetoothBases
     * @return array{0: string, 1: string, 2: string, 3: bool} [grupo, categoria_amigavel, nome_final, eh_consolidado_bt]
     */
    private static function classificarItem(string $categoria, string $nome, array $bluetoothBases): array
    {
        $catLower = mb_strtolower($categoria);
        $nomeLower = mb_strtolower($nome);

        // 1. Impressoras e scanners de rede / WSD (podem aparecer em Image ou Bluetooth)
        if (self::ehImpressoraRede($nome)) {
            return ['rede', 'Impressora / Rede', $nome, false];
        }

        // 2. Categoria Bluetooth
        if ($catLower === 'bluetooth') {
            if (self::ehSistemaBluetooth($nome)) {
                return ['sistema', 'Driver Bluetooth', $nome, false];
            }
            if (self::ehAdaptadorBluetoothIntegrado($nome)) {
                return ['integrado', 'Adaptador Bluetooth', $nome, false];
            }

            $base = self::normalizarNomeBluetooth($nome);
            $nomeFinal = $bluetoothBases[mb_strtolower($base)] ?? ($base !== '' ? $base : $nome);
            return ['periferico', 'Bluetooth', $nomeFinal, true];
        }

        // 3. Categoria Image (scanners USB locais vs webcams vs multifuncionais de rede)
        if ($catLower === 'image') {
            if (preg_match('/lifecam|webcam|camera/iu', $nome)) {
                return ['periferico', 'Webcam / Câmera', $nome, false];
            }
            if (preg_match('/kodak|scanner|flatbed|fujitsu|plustek|canon\s+dr|fi-\d/iu', $nome) && !preg_match('/wsd/iu', $nome)) {
                return ['periferico', 'Scanner', $nome, false];
            }
            return ['rede', 'Impressora / Rede', $nome, false];
        }

        // 4. Categoria Camera
        if ($catLower === 'camera') {
            if (preg_match('/^(camo|obs virtual|snap camera|manycam|droidcam|iriun|nvidia broadcast)/iu', $nome)) {
                return ['sistema', 'Câmera Virtual', $nome, false];
            }
            if (preg_match('/integrated\s+(ir|rgb)?\s*(camera|webcam)|hp\s+hd\s+(camera|webcam)|hd\s+user\s+facing|built-?in|easycamera|surface\s+camera/iu', $nome)) {
                return ['integrado', 'Câmera Integrada', $nome, false];
            }
            return ['periferico', 'Webcam / Câmera', $nome, false];
        }

        // 5. Categoria SmartCardReader
        if ($catLower === 'smartcardreader') {
            if (preg_match('/aladdin\s+(ifd|vr)\s+handler|rainbow\s+ikey\s+(enumerator|virtual\s+reader)|virtual\s+reader|vr\s+handler|ifd\s+handler|enumerator/iu', $nome)) {
                return ['sistema', 'Driver de Token', $nome, false];
            }
            return ['periferico', 'Token / SmartCard', $nome, false];
        }

        // 6. Categoria USB
        if ($catLower === 'usb') {
            if (preg_match('/roteador\s+(host|raiz)\s+usb|controlador\s+host|host\s+controller|root\s+hub|composite\s+device/iu', $nome)) {
                return ['sistema', 'Controlador USB', $nome, false];
            }
            if (preg_match('/dispositivo\s+usb\s+desconhecido|unknown\s+usb\s+device/iu', $nome)) {
                return ['sistema', 'Erro / Porta USB', $nome, false];
            }
            if (preg_match('/^generic(\s+superspeed)?\s+usb\s+hub$/iu', $nome)) {
                return ['integrado', 'Hub USB / Monitor', $nome, false];
            }
            if (preg_match('/biomini|suprema|fingerprint|biometr|nitgen|futronic|digitalpersona/iu', $nome)) {
                return ['periferico', 'Leitor Biométrico', $nome, false];
            }
            if (preg_match('/token|etoken|safenet|epass|watchdata|smart\s*card/iu', $nome)) {
                return ['periferico', 'Token / SmartCard', $nome, false];
            }
            if (preg_match('/mass\s+storage|armazenamento\s+em\s+massa/iu', $nome)) {
                return ['periferico', 'Armazenamento USB', $nome, false];
            }
            if (preg_match('/meetup|rally|conferencecam|group\s+camera/iu', $nome)) {
                return ['periferico', 'Videoconferência', $nome, false];
            }
            return ['periferico', 'Periférico USB', $nome, false];
        }

        // 7. Categoria MEDIA
        if ($catLower === 'media') {
            if (preg_match('/proxy\s+de\s+servi[çc]o\s+de\s+stream|microsoft\s+streaming|^(camo|vb-?audio|virtual\s+audio|steam\s+streaming|nvidia\s+broadcast)/iu', $nome)) {
                return ['sistema', 'Áudio Virtual / Sistema', $nome, false];
            }

            if (preg_match(
                '/realtek|conexant|amd\s+(high\s+definition|streaming)\s+audio|nvidia\s+high\s+definition\s+audio|[áa]udio\s+intel.*para\s+telas|hd\s+audio\s+driver\s+for\s+display|dispositivo\s+de\s+high\s+definition\s+audio|high\s+definition\s+audio\s+device|tecnologia\s+intel.*smart\s+sound|intel.*smart\s+sound|thinkvision\s+t24v|^(t24v-30)$/iu',
                $nome
            )) {
                return ['integrado', 'Áudio Integrado', $nome, false];
            }

            // Perfis de áudio Bluetooth (Hands-Free, A2DP SNK) ou nome idêntico a aparelho Bluetooth pareado
            $baseBt = self::normalizarNomeBluetooth($nome);
            $baseBtLower = mb_strtolower($baseBt);
            if (self::ehPerfilAudioBluetooth($nome) || isset($bluetoothBases[$baseBtLower]) || isset($bluetoothBases[$nomeLower])) {
                $nomeFinal = $bluetoothBases[$baseBtLower] ?? $bluetoothBases[$nomeLower] ?? ($baseBt !== '' ? $baseBt : $nome);
                return ['periferico', 'Bluetooth', $nomeFinal, true];
            }

            // Fones Bluetooth que às vezes aparecem somente em MEDIA
            if (preg_match('/\b(w\d+bt|bt\b|buds|airpods|jbl\s+(tune|wave|clip|go|charge)|soundcore|quietcomfort|hands-free)/iu', $nome)) {
                return ['periferico', 'Bluetooth', $baseBt !== '' ? $baseBt : $nome, true];
            }

            if (preg_match('/conferencecam|rally|meetup|group\s+speakerphone/iu', $nome)) {
                return ['periferico', 'Videoconferência', $nome, false];
            }

            if (preg_match('/lifecam|usb\s*2\.?0\s*camera|webcam/iu', $nome)) {
                return ['periferico', 'Webcam / Câmera', $nome, false];
            }

            return ['periferico', 'Headset / Áudio', $nome, false];
        }

        // 8. Categoria HIDClass
        if ($catLower === 'hidclass') {
            if (preg_match('/touch\s*pad|teclado\s+sens[íi]vel\s+ao\s+toque|touch\s*screen|synaptics|elan\s+input/iu', $nome)) {
                return ['integrado', 'Touchpad / Tela Integrada', $nome, false];
            }

            if (preg_match('/headset/iu', $nome)) {
                return ['periferico', 'Headset / Áudio', $nome, false];
            }

            if (preg_match('/logitech|logi\s+rally|razer|corsair|hyperx|microsoft\s+(mouse|keyboard|ergonomic)|dell\s+(mouse|keyboard)|jabra|plantronics|poly/iu', $nome)) {
                return ['periferico', 'Teclado / Mouse / Controle', $nome, false];
            }

            if (preg_match(
                '/dispositivo\s+de\s+entrada\s+usb|hid-compliant|compat[íi]vel\s+com\s+hid|hid\s+(event\s+filter|pci\s+minidriver|i2c)|dispositivo\s+hid|microsoft\s+input\s+configuration|dispositivo\s+de\s+controle\s+de\s+dispositivo\s+port[áa]til|hp\s+wireless\s+button/iu',
                $nome
            )) {
                return ['sistema', 'Driver HID / Sistema', $nome, false];
            }

            return ['sistema', 'Driver HID / Sistema', $nome, false];
        }

        // Fallback seguro
        return ['periferico', $categoria !== '' ? $categoria : 'Periférico', $nome, false];
    }

    private static function ehSistemaBluetooth(string $nome): bool
    {
        return (bool) preg_match(
            '/enumerador\s+(le\s+)?bluetooth|rfcomm\s+protocol|^(servi[çc]o|perfil\s+de\s+(acesso|atributo))\b|bluetooth\s+le\s+generic/iu',
            $nome
        );
    }

    private static function ehAdaptadorBluetoothIntegrado(string $nome): bool
    {
        return (bool) preg_match(
            '/intel\(r\)\s+wireless\s+bluetooth|generic\s+bluetooth\s+(adapter|radio)|realtek\s+bluetooth|qualcomm.*bluetooth|mediatek.*bluetooth/iu',
            $nome
        );
    }

    private static function ehPerfilAudioBluetooth(string $nome): bool
    {
        return (bool) preg_match(
            '/(transporte\s+de\s+avrcp|hands-free(\s+hf\s+audio)?|a2dp\s+snk)\s*$/iu',
            $nome
        );
    }

    private static function normalizarNomeBluetooth(string $nome): string
    {
        $limpo = trim($nome);
        // Remove sufixos que o Windows anexa ao mesmo aparelho Bluetooth (com ou sem espaço antes)
        $limpo = preg_replace('/\s*Transporte\s+de\s+Avrcp\s*$/iu', '', $limpo) ?? $limpo;
        $limpo = preg_replace('/\s+Hands-Free(?:\s+HF\s+Audio)?\s*$/iu', '', $limpo) ?? $limpo;
        $limpo = preg_replace('/\s+A2DP\s+SNK\s*$/iu', '', $limpo) ?? $limpo;
        $limpo = preg_replace('/-LE\s*$/iu', '', $limpo) ?? $limpo;

        return trim(preg_replace('/\s{2,}/u', ' ', $limpo) ?? $limpo);
    }

    private static function ehImpressoraRede(string $nome): bool
    {
        return (bool) preg_match(
            '/kyocera|ecosys|epson\s*(wf-|l\d|\d{5,})|epson[0-9a-f]{6}|brother\s+(dcp|mfc|hl)|deskjet|laserjet|hp\s+lj\d|dispositivo\s+wsd\s+scan|\bwf-[mc]\d+|\b(psa|pep|ppe|pca|bib)-\w+-\d+/iu',
            $nome
        );
    }
}
