<?php

namespace App\Services\Relatorios;

use Illuminate\Support\Str;

/**
 * Acha ação de despejo/cobrança de aluguel nos registros processuais e diz em que polo o pretendente
 * está (§4.3 de docs/produtos/relatorios/r4-inquilino.md).
 *
 * Locação = classe ou assunto com um dos trechos de `relatorios.inquilino.detector_locacao`.
 *
 * Polo: os rótulos vêm da ORIGEM e mudam com a classe (`Reqdo`, `Apelado`, `Executado`, `Réu`...).
 * Ordem de leitura: `parte_consultada_polo` → `parte_consultada` ("Polo: Nome") → `polo` → `partes`
 * (texto "Rótulo: Nome; Rótulo: Nome" ou lista), procurando o segmento com o nome do alvo. Sem
 * rótulo legível o polo fica `null` — o parecer trata como "verificar", nunca como réu.
 */
class DetectorLocacao
{
    private const PASSIVOS = ['reu', 're ', 'requerid', 'reqdo', 'reqda', 'executad', 'exectd', 'exectda', 'apelad', 'agravad',
        'recorrid', 'embargad', 'impetrad', 'demandad', 'reclamad', 'passivo', 'locatari', 'inquilin'];

    private const ATIVOS = ['autor', 'requerente', 'reqte', 'exequente', 'exeqte', 'apelante', 'agravante', 'recorrente',
        'embargante', 'impetrante', 'demandante', 'reclamante', 'ativo', 'locador'];

    /** @return array{locacao: bool, polo: 'passivo'|'ativo'|null} */
    public function classificar(array $registro, string $nomeAlvo): array
    {
        $texto = $this->normalizar(($registro['classe'] ?? '').' '.($registro['assunto'] ?? ''));
        $locacao = false;
        foreach ((array) config('relatorios.inquilino.detector_locacao', []) as $trecho) {
            if ($trecho !== '' && str_contains($texto, (string) $trecho)) {
                $locacao = true;
                break;
            }
        }

        return ['locacao' => $locacao, 'polo' => $this->polo($registro, $nomeAlvo)];
    }

    /**
     * @param  list<array>  $registros
     * @return array{locacao_reu: list<array>, locacao_sem_polo: list<array>, outros_reu: int}
     */
    public function resumir(array $registros, string $nomeAlvo): array
    {
        $saida = ['locacao_reu' => [], 'locacao_sem_polo' => [], 'outros_reu' => 0];
        foreach ($registros as $registro) {
            $c = $this->classificar((array) $registro, $nomeAlvo);
            if ($c['locacao'] && $c['polo'] === 'passivo') {
                $saida['locacao_reu'][] = $registro;
            } elseif ($c['locacao'] && $c['polo'] === null) {
                $saida['locacao_sem_polo'][] = $registro;
            } elseif (! $c['locacao'] && $c['polo'] !== 'ativo') {
                $saida['outros_reu']++;
            }
        }

        return $saida;
    }

    private function polo(array $r, string $nomeAlvo): ?string
    {
        if (filled($r['parte_consultada_polo'] ?? null)) {
            return $this->rotuloParaPolo((string) $r['parte_consultada_polo']);
        }
        $consultada = (string) ($r['parte_consultada'] ?? '');
        if (str_contains($consultada, ':')) {
            return $this->rotuloParaPolo(Str::before($consultada, ':'));
        }
        if (filled($r['polo'] ?? null) && is_string($r['polo'])) {
            return $this->rotuloParaPolo($r['polo']);
        }

        $nome = $this->normalizar($nomeAlvo);
        if ($nome === '') {
            return null;
        }
        $partes = $r['partes'] ?? null;
        if (is_array($partes)) {
            foreach ($partes as $p) {
                if (is_array($p) && str_contains($this->normalizar((string) ($p['nome'] ?? '')), $nome)) {
                    return $this->rotuloParaPolo((string) ($p['polo'] ?? $p['papel'] ?? ''));
                }
            }

            return null;
        }
        foreach (preg_split('/;/', (string) $partes) ?: [] as $segmento) {
            if (str_contains($segmento, ':') && str_contains($this->normalizar(Str::after($segmento, ':')), $nome)) {
                return $this->rotuloParaPolo(Str::before($segmento, ':'));
            }
        }

        return null;
    }

    private function rotuloParaPolo(string $rotulo): ?string
    {
        $r = $this->normalizar($rotulo).' ';
        foreach (self::ATIVOS as $a) {
            if (str_starts_with($r, $a)) {
                return 'ativo';
            }
        }
        foreach (self::PASSIVOS as $p) {
            if (str_starts_with($r, $p)) {
                return 'passivo';
            }
        }

        return null;
    }

    private function normalizar(string $texto): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($texto))));
    }
}
