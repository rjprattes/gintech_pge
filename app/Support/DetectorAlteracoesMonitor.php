<?php

namespace App\Support;

class DetectorAlteracoesMonitor
{
    /**
     * Compara os monitores anteriores e novos de uma máquina e retorna os eventos detectados:
     * - Alteração de Ordem (mesmo monitor mudou de posição)
     * - Troca de Monitor (monitor diferente assumiu a mesma posição)
     * - Monitor Conectado (novo monitor adicionado)
     * - Monitor Removido (monitor desconectado)
     *
     * @param array<int, array{posicao: int, eh_tela_integrada: bool, fabricante: ?string, modelo: ?string, numero_serie: ?string}> $anteriores
     * @param array<int, array{posicao: int, eh_tela_integrada: bool, fabricante: ?string, modelo: ?string, numero_serie: ?string}> $novos
     * @return array<int, array{
     *     tipo_evento: string,
     *     posicao_anterior: ?int,
     *     posicao_nova: ?int,
     *     monitor_anterior: ?array,
     *     monitor_novo: ?array,
     *     detalhes: string
     * }>
     */
    public static function detectar(array $anteriores, array $novos): array
    {
        $antPool = [];
        foreach ($anteriores as $idx => $m) {
            $norm = self::normalizar($m);
            $antPool[$idx] = [
                'data' => $norm,
                'sig'  => self::assinatura($norm),
            ];
        }

        $novPool = [];
        foreach ($novos as $idx => $m) {
            $norm = self::normalizar($m);
            $novPool[$idx] = [
                'data' => $norm,
                'sig'  => self::assinatura($norm),
            ];
        }

        // 1. Casamento exato (mesma assinatura E mesma posição -> inalterado)
        foreach ($antPool as $aIdx => $ant) {
            foreach ($novPool as $nIdx => $nov) {
                if ($ant['sig'] === $nov['sig'] && $ant['data']['posicao'] === $nov['data']['posicao']) {
                    unset($antPool[$aIdx], $novPool[$nIdx]);
                    break;
                }
            }
        }

        $eventos = [];

        // 2. Alteração de Ordem (mesma assinatura em posição diferente)
        foreach ($antPool as $aIdx => $ant) {
            foreach ($novPool as $nIdx => $nov) {
                if ($ant['sig'] === $nov['sig']) {
                    $posAnt = $ant['data']['posicao'];
                    $posNov = $nov['data']['posicao'];
                    $rotulo = self::rotuloMonitor($nov['data']);

                    $eventos[] = [
                        'tipo_evento'      => 'Alteração de Ordem',
                        'posicao_anterior' => $posAnt,
                        'posicao_nova'     => $posNov,
                        'monitor_anterior' => $ant['data'],
                        'monitor_novo'     => $nov['data'],
                        'detalhes'         => "{$rotulo} mudou da Posição {$posAnt} para a Posição {$posNov}.",
                    ];

                    unset($antPool[$aIdx], $novPool[$nIdx]);
                    break;
                }
            }
        }

        // 3. Troca de Monitor (monitor diferente ocupou a mesma posição)
        foreach ($antPool as $aIdx => $ant) {
            foreach ($novPool as $nIdx => $nov) {
                if ($ant['data']['posicao'] === $nov['data']['posicao']) {
                    $pos = $nov['data']['posicao'];
                    $rotAnt = self::rotuloMonitor($ant['data']);
                    $rotNov = self::rotuloMonitor($nov['data']);

                    $eventos[] = [
                        'tipo_evento'      => 'Troca de Monitor',
                        'posicao_anterior' => $pos,
                        'posicao_nova'     => $pos,
                        'monitor_anterior' => $ant['data'],
                        'monitor_novo'     => $nov['data'],
                        'detalhes'         => "Posição {$pos}: {$rotAnt} substituído por {$rotNov}.",
                    ];

                    unset($antPool[$aIdx], $novPool[$nIdx]);
                    break;
                }
            }
        }

        // 4. Monitores Conectados (restantes em novos)
        foreach ($novPool as $nov) {
            $pos = $nov['data']['posicao'];
            $rotulo = self::rotuloMonitor($nov['data']);

            $eventos[] = [
                'tipo_evento'      => 'Monitor Conectado',
                'posicao_anterior' => null,
                'posicao_nova'     => $pos,
                'monitor_anterior' => null,
                'monitor_novo'     => $nov['data'],
                'detalhes'         => "{$rotulo} conectado na Posição {$pos}.",
            ];
        }

        // 5. Monitores Removidos (restantes em anteriores)
        foreach ($antPool as $ant) {
            $pos = $ant['data']['posicao'];
            $rotulo = self::rotuloMonitor($ant['data']);

            $eventos[] = [
                'tipo_evento'      => 'Monitor Removido',
                'posicao_anterior' => $pos,
                'posicao_nova'     => null,
                'monitor_anterior' => $ant['data'],
                'monitor_novo'     => null,
                'detalhes'         => "{$rotulo} removido da Posição {$pos}.",
            ];
        }

        return $eventos;
    }

    public static function serialValido(?string $serial): bool
    {
        $s = trim((string) $serial);
        if ($s === '' || $s === '0') {
            return false;
        }
        return !in_array(mb_strtoupper($s), ['N/A', 'NA', '-', 'NONE', 'DEFAULT', '00000000'], true);
    }

    private static function normalizar(array $m): array
    {
        return [
            'posicao'           => (int) ($m['posicao'] ?? 1),
            'eh_tela_integrada' => (bool) ($m['eh_tela_integrada'] ?? false),
            'fabricante'        => isset($m['fabricante']) && trim((string) $m['fabricante']) !== '' ? trim((string) $m['fabricante']) : null,
            'modelo'            => isset($m['modelo']) && trim((string) $m['modelo']) !== '' ? trim((string) $m['modelo']) : null,
            'numero_serie'      => isset($m['numero_serie']) && trim((string) $m['numero_serie']) !== '' ? trim((string) $m['numero_serie']) : null,
        ];
    }

    private static function assinatura(array $m): string
    {
        if (self::serialValido($m['numero_serie'])) {
            return 'S:' . mb_strtoupper($m['numero_serie']);
        }

        return 'M:' . mb_strtoupper(
            ($m['fabricante'] ?? '') . '|' . ($m['modelo'] ?? '') . '|' . ($m['eh_tela_integrada'] ? '1' : '0')
        );
    }

    public static function rotuloMonitor(array $m): string
    {
        $tipo = !empty($m['eh_tela_integrada']) ? 'Tela Integrada' : 'Monitor';
        $nome = trim(($m['fabricante'] ? $m['fabricante'] . ' ' : '') . ($m['modelo'] ?? ''));
        if ($nome === '') {
            $nome = $tipo;
        }
        if (self::serialValido($m['numero_serie'] ?? null)) {
            return "{$nome} (Serial: {$m['numero_serie']})";
        }
        return $nome;
    }
}
