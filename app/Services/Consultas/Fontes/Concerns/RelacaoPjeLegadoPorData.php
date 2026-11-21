<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Card da busca por documento no PJe 1.x: a origem mostra 30 por busca e o provider divide o período
 * de autuação ({@see \App\Services\Consultas\Providers\PjeLegadoDocumentoProvider}). O que não coube
 * fica dito no card com o período, nunca como "nada consta". Extraído do TJCE em 14/11/2026.
 */
trait RelacaoPjeLegadoPorData
{
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);
        $relacao = $raw['data'][0] ?? [];

        if (($relacao['relacao_truncada'] ?? false) && isset($out[$this->chave()])) {
            $out[$this->chave()]['mensagem'] = trim(($out[$this->chave()]['mensagem'] ?? '').' '
                .$this->avisoDoCorte((array) ($relacao['periodos_pendentes'] ?? [])));
            $out[$this->chave()]['relacao_limitada'] = true;
        }

        return $out;
    }

    /**
     * Quanto falta e onde. A fatia que nem dividida coube, ou que não chegou a ser pesquisada, fica
     * dita aqui com o período.
     *
     * @param  list<array<string, mixed>>  $pendentes
     */
    private function avisoDoCorte(array $pendentes): string
    {
        $faltam = 0;
        $janelas = [];
        foreach ($pendentes as $fatia) {
            $janelas[] = $this->dataBr((string) ($fatia['de'] ?? '')).' a '.$this->dataBr((string) ($fatia['ate'] ?? ''));
            if (($fatia['motivo'] ?? '') === 'contado') {
                $faltam++;
            }
        }

        return 'Lista incompleta: a consulta pública do PJe '.$this->estadoPorExtenso().' mostra no máximo 30 processos por '
            .'busca, e '.count($janelas).' período(s) de autuação não puderam ser conferidos por inteiro ('
            .implode('; ', array_slice($janelas, 0, 5)).(count($janelas) > 5 ? '; …' : '').').'
            .($faltam > 0 ? ' Em '.$faltam.' deles a própria origem avisou que há mais de 30 processos no mesmo dia.' : '')
            .' Os processos listados são reais.';
    }

    private function dataBr(string $data): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $data;
    }
}
