<?php

namespace App\Support\Monitoramento;

/**
 * Reconhece, na trilha do e-SAJ, o ato que diz "este processo foi para outro sistema".
 *
 * 🔴 Medido em 2026-10-01: o tribunal migra o processo com o MESMO número e o e-SAJ continua
 * achando-o — só que a trilha congela. TJSP → eproc ("passará a tramitar eletronicamente no
 * Sistema Eproc … sob o número 10034807520248260115"); TJCE → PJe ("Migração SAJ PJe Migrado para
 * o PJe"). Nada falha, e o monitoramento cobrava por "nada de novo".
 *
 * Casamento pela FRASE inteira, nunca pela palavra solta: "Eproc" aparece em atos comuns de
 * processo nativo (ex.: "Intimação eletrônica - Expedida/Certificada - Eproc").
 * Estudo: docs/produtos/monitoramento-processos/estudo-cobertura-e-fila.md §achado 2.
 */
final class MigracaoDeSistema
{
    /** @var array<string, list<string>> sistema de destino => padrões */
    private const PADROES = [
        'eproc' => [
            '/passar[áa]\s+a\s+tramitar\s+eletronicamente\s+no\s+Sistema\s+Eproc/iu',
            '/Remetidos\s+os\s+autos\s+em\s+raz[ãa]o\s+de\s+migra[çc][ãa]o\s+para\s+outro\s+sistema.*eproc/isu',
        ],
        'pje' => [
            '/Migrad[oa]\s+para\s+o\s+PJe/iu',
            '/Migra[çc][ãa]o\s+SAJ\s+PJe/iu',
        ],
    ];

    /**
     * @param  list<string|array{texto?: string, movimento?: string, data?: string}>  $movimentacoes
     * @return array{sistema: string, data: ?string}|null
     */
    public static function detectar(array $movimentacoes): ?array
    {
        foreach ($movimentacoes as $mov) {
            $texto = is_array($mov) ? (string) ($mov['texto'] ?? $mov['movimento'] ?? '') : (string) $mov;

            foreach (self::PADROES as $sistema => $padroes) {
                foreach ($padroes as $padrao) {
                    if (preg_match($padrao, $texto) === 1) {
                        return ['sistema' => $sistema, 'data' => is_array($mov) ? ($mov['data'] ?? null) : null];
                    }
                }
            }
        }

        return null;
    }

    /**
     * O destino é lido por nós? Só a porta eproc do TJSP existe hoje (`EsajProvider::porNumeroNoEproc`).
     */
    public static function temPortaDeDestino(?string $tribunal, string $sistema): bool
    {
        return $sistema === 'eproc' && $tribunal === '8.26';
    }
}
