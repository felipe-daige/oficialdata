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
            // TJAC (21/09/2026, `0001014-41.2021.8.01.0014`): "passará a tramitar no sistema eproc da
            // Justiça Estadual do Acre" — sem o "eletronicamente" do TJSP, e o padrão de cima não casava.
            '/passar[áa]\s+a\s+tramitar\s+no\s+sistema\s+eproc/iu',
            // TJMG, no PJe (2026-10-23, `5003496-19.2025.8.13.0460`, ato de 06/07/2026): a frase não
            // nomeia o destino, e o destino do PJe do TJMG é o eproc — o tribunal migra comarca a
            // comarca com o mesmo número. Quem lê esta trilha é `TjmgPjeProcessosFonte`.
            '/Migrada\s+a\s+tramita[çc][ãa]o\s+do\s+processo\s+do\s+sistema\s+eletr[ôo]nico\s+origin[áa]rio\s+para\s+o\s+outro\s+sistema\s+eletr[ôo]nico/iu',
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
     * O destino é lido por nós?
     *
     * TJSP: pela porta eproc do próprio e-SAJ (`EsajProvider::porNumeroNoEproc`). Os demais: por uma
     * fonte do sistema de destino VENDÁVEL no mesmo tribunal (TJAC/TJMS → eproc, 2026-10-01) — com
     * ela desligada o processo segue pausado como `migrado`, sem cobrar.
     */
    public static function temPortaDeDestino(?string $tribunal, string $sistema): bool
    {
        if ($sistema === 'eproc' && $tribunal === '8.26') {
            return true;
        }

        return $tribunal !== null && app(\App\Services\Monitoramento\TribunalRouter::class)->temFonteDoSistema($tribunal, $sistema);
    }
}
