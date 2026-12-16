<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Dto\RespostaProvider;
use DateTimeImmutable;

/** Planeja as buscas por autuação em largura. A origem conta linhas e a entrega é por CNJ. */
final class PjeParticaoPorAutuacao
{
    /**
     * Faixa maior que isto não se parte ao meio: separa-se primeiro o trecho recente. O acervo do PJe se
     * concentra nos últimos anos, e a metade de 1900 a 2026 gastava captcha em décadas vazias.
     */
    private const FAIXA_LONGA_ANOS = 20;

    private const TRECHO_RECENTE_ANOS = 5;

    /**
     * @param  list<array{de: string, ate: string, filtrar: bool}>  $periodos
     * @param  callable(list<array>): list<array|RespostaProvider|null>  $buscarLote  null quando o prazo acaba antes do GET
     */
    public function executar(array $periodos, int $orcamento, int $paralelo, ?float $prazo, callable $buscarLote): array
    {
        $nos = $fila = $pesquisadas = $evidencias = [];
        $erro = null;
        $respondidos = 0;
        foreach ($periodos as $periodo) {
            $fila[] = $this->enfileirar($nos, $periodo);
        }
        $raizes = $fila;

        while ($fila !== [] && $orcamento > 0 && ($prazo === null || microtime(true) < $prazo)) {
            usort($fila, fn (int $a, int $b) => strcmp($nos[$b]['ate'], $nos[$a]['ate']));
            $nivel = $fila;
            $fila = [];
            while ($nivel !== [] && $orcamento > 0 && ($prazo === null || microtime(true) < $prazo)) {
                $lote = array_splice($nivel, 0, min($paralelo, $orcamento));
                $orcamento -= count($lote);
                $respostas = $buscarLote(array_map(fn (int $id) => $nos[$id], $lote));
                foreach ($lote as $i => $id) {
                    $resposta = $respostas[$i] ?? null;
                    if ($resposta === null) {
                        continue;
                    }

                    $nos[$id]['resposta'] = $resposta;
                    $evidencias = array_merge($evidencias, $resposta instanceof RespostaProvider ? $resposta->paginas : $resposta['evidencias']);
                    $pesquisadas[] = [
                        'de' => $nos[$id]['filtrar'] ? $nos[$id]['de'] : null,
                        'ate' => $nos[$id]['filtrar'] ? $nos[$id]['ate'] : null,
                    ] + ($resposta instanceof RespostaProvider
                        ? ['status' => $resposta->status]
                        : ['status' => $resposta['incompleta'] ? 'parcial' : 'completa', 'declarados' => $resposta['declarados'],
                            'processos' => count($resposta['linhas']), 'limitada' => $resposta['cortada']]);

                    if ($resposta instanceof RespostaProvider) {
                        $erro = $resposta;
                    } else {
                        $respondidos++;
                        $this->dividir($nos, $fila, $id);
                    }
                    $this->reverMetadeAntiga($nos, $fila, $id);
                }
            }
        }

        $linhas = $pendentes = [];
        foreach ($raizes as $id) {
            [$registros, $faltam] = $this->coletar($nos, $id);
            $linhas += $registros;
            array_push($pendentes, ...$faltam);
        }
        $primeira = count($raizes) === 1 ? $nos[$raizes[0]]['resposta'] : null;

        return [
            'linhas' => array_values($linhas),
            'evidencias' => $evidencias,
            'periodos_pendentes' => $pendentes,
            'relacao_raiz' => is_array($primeira) ? ['declarados' => $primeira['declarados'], 'limitada' => $primeira['cortada']] : null,
            'faixas_pesquisadas' => $pesquisadas,
            'respondidos' => $respondidos,
            'erro' => $erro,
        ];
    }

    private function enfileirar(array &$nos, array $periodo, ?int $pai = null): int
    {
        $nos[] = $periodo + ['pai' => $pai, 'resposta' => null, 'filhos' => [], 'dispensada' => false];

        return array_key_last($nos);
    }

    private function dividir(array &$nos, array &$fila, int $id): void
    {
        $no = $nos[$id];
        $resposta = $no['resposta'];
        if (! $resposta['incompleta'] || $no['de'] === $no['ate']) {
            return;
        }

        $inicio = new DateTimeImmutable($no['de']);
        $fim = new DateTimeImmutable($no['ate']);
        $meio = $inicio->diff($fim)->y >= self::FAIXA_LONGA_ANOS
            ? $fim->modify('-'.self::TRECHO_RECENTE_ANOS.' years')
            : $inicio->modify('+'.intdiv((int) $inicio->diff($fim)->days, 2).' days');
        $recente = $this->enfileirar($nos, [
            'de' => $meio->modify('+1 day')->format('Y-m-d'), 'ate' => $no['ate'], 'filtrar' => true,
        ], $id);
        $antiga = $this->enfileirar($nos, [
            'de' => $no['de'], 'ate' => $meio->format('Y-m-d'), 'filtrar' => true,
        ], $id);
        $nos[$id]['filhos'] = [$recente, $antiga];

        $fila[] = $recente;
        if ($resposta['cortada']) {
            $fila[] = $antiga; // O contador cortado em 50 é piso. As duas metades precisam de busca.
        }
    }

    private function reverMetadeAntiga(array &$nos, array &$fila, int $id): void
    {
        $pai = $nos[$id]['pai'];
        if ($pai === null || $nos[$pai]['filhos'][0] !== $id || $nos[$pai]['resposta']['cortada']) {
            return;
        }

        $irma = $nos[$pai]['filhos'][1];
        $recente = $nos[$id]['resposta'];
        $anterior = $nos[$pai]['resposta'];
        // Contagem exata do pai e metade recente completa. A união por CNJ precisa provar todos
        // os registros declarados. Com autuações repetindo CNJ, a conta pode não fechar.
        $fecha = is_array($recente) && ! $recente['incompleta']
            && count($this->porCnj($anterior['linhas']) + $this->porCnj($recente['linhas'])) === $anterior['declarados'];
        if ($fecha) {
            $nos[$irma]['dispensada'] = true;
        } else {
            $fila[] = $irma;
        }
    }

    /** @return array{array, list<array>} */
    private function coletar(array $nos, int $id): array
    {
        $no = $nos[$id];
        $resposta = $no['resposta'];
        $resultado = is_array($resposta) ? $this->porCnj($resposta['linhas']) : [];
        if ($no['dispensada'] || (is_array($resposta) && ! $resposta['incompleta'])) {
            return [$resultado, []];
        }
        if ($no['filhos'] === []) {
            return [$resultado, [$this->pendente($no)]];
        }

        [$recentes, $faltamRecentes] = $this->coletar($nos, $no['filhos'][0]);
        [$antigas, $faltamAntigas] = $this->coletar($nos, $no['filhos'][1]);
        $filhos = $recentes + $antigas;
        $pendentes = array_merge($faltamRecentes, $faltamAntigas);

        if ($pendentes === [] && ! $nos[$no['filhos'][1]]['dispensada']) {
            // Faixas fechadas devem cobrir os CNJs do pai. Duas metades idênticas em uma relação
            // cortada também não comprovam a leitura dos filtros.
            $divergiu = array_diff_key($resultado, $filhos) !== []
                || (! $resposta['cortada'] && count($filhos) > $resposta['declarados'])
                || ($resposta['cortada'] && $recentes !== [] && count($recentes) === count($antigas)
                    && array_diff_key($recentes, $antigas) === []);
            if ($divergiu) {
                $pendentes[] = $this->pendente($no);
            }
        }

        return [$filhos + $resultado, $pendentes];
    }

    private function porCnj(array $linhas): array
    {
        return array_column($linhas, null, 'numeroProcesso');
    }

    private function pendente(array $no): array
    {
        $r = $no['resposta'];

        return [
            'de' => $no['de'],
            'ate' => $no['ate'],
            'declarados' => is_array($r) ? $r['declarados'] : null,
            'entregues' => is_array($r) ? count($r['linhas']) : 0,
            'limitada' => is_array($r) ? $r['cortada'] : null,
            'motivo' => match (true) {
                is_array($r) && $no['de'] === $no['ate'] && ! $r['cortada'] => 'falhou',
                is_array($r) => 'contado',
                $r instanceof RespostaProvider => 'falhou',
                default => 'nao_pesquisado',
            },
        ];
    }
}
