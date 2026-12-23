<?php

namespace App\Support;

use App\Support\Consultas\FontesRetiradas;

/**
 * Nome humano de uma fonte de consulta. Fonte única de `consultas.fonte_nome`, com uma garantia
 * que o `config(..., $chave)` espalhado pelo código não dava: **a chave crua nunca chega ao
 * usuário**.
 *
 * 🔴 Por que existe: 36 pontos repetiam `config("consultas.fonte_nome.{$chave}", $chave)`, e o
 * fallback era a PRÓPRIA CHAVE. Bastava o rótulo faltar — fonte nova, ou config cache velho no
 * worker, que foi o caso em 2026-08-30 — para um e-mail de cliente dizer
 * "certidao_tjsp_falencias" no lugar de "Certidão de Falências e Recuperações (TJSP)".
 * O rótulo continua vindo do config; o que muda é o que acontece quando ele não está lá.
 *
 * ⚠️ O inverso (rótulo → chave, em `ConsultaReportService`) lê o ARRAY do config, não este helper:
 * humanização não é reversível, e uma coluna de export tem de casar com a chave exata.
 */
final class NomeFonte
{
    /** Siglas que a humanização escreve em CAIXA ALTA — minúsculas soariam a erro de digitação. */
    private const SIGLAS = [
        'tjsp', 'tjms', 'tjrj', 'tjsc', 'tjmg', 'tjmt', 'tjgo', 'trf', 'trf3', 'trf6', 'trt', 'tst', 'stj', 'tcu',
        'cnd', 'cndt', 'fgts', 'cpf', 'cnpj', 'pf', 'pj', 'mpf', 'mpt', 'cgu', 'cnc', 'cnj', 'rfb',
        'pgfn', 'sefaz', 'mg', 'sp', 'rj', 'ms', 'sc', 'ro', 'es', 'df', 'onr', 'incra', 'sigef',
        'inpi', 'ibama', 'car', 'spu', 'cvm', 'cade', 'bcb', 'ofac', 'icij', 'seeu', 'siam', 'rupe',
        'cetesb', 'jucesp', 'cadin', 'ceat', 'ceis', 'cnep', 'cepim', 'ceaf', 'iptu', 'im', 'ie',
    ];

    /** Rótulo do config; na ausência, a chave humanizada — nunca a chave crua. */
    public static function de(?string $chave): string
    {
        $chave = trim((string) $chave);
        if ($chave === '') {
            return 'Consulta';
        }

        $historico = FontesRetiradas::nomeHistorico($chave);
        if ($historico !== null) {
            return $historico;
        }

        $rotulo = config("consultas.fonte_nome.{$chave}");

        return filled($rotulo) ? (string) $rotulo : self::humanizar($chave);
    }

    /**
     * `certidao_tjsp_falencias` → `Certidão TJSP Falencias`. Não é o rótulo comercial (esse mora no
     * config, e é o que deve existir); é a rede que impede um identificador interno de aparecer
     * numa tela ou num e-mail.
     */
    private static function humanizar(string $chave): string
    {
        // camelCase também vira palavra: chave de payload/JS (`pesquisaPreviaBens`) chega assim, e
        // sem isto o fallback devolvia "Pesquisapreviabens" — ilegível do mesmo jeito que a chave.
        $chave = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $chave) ?? $chave;

        $palavras = array_filter(explode('_', str_replace('-', '_', $chave)));

        $palavras = array_map(function (string $palavra): string {
            if (in_array($palavra, self::SIGLAS, true)) {
                return mb_strtoupper($palavra);
            }

            return mb_convert_case($palavra, MB_CASE_TITLE, 'UTF-8');
        }, $palavras);

        // A palavra mais comum do catálogo, e a única que o acento faz falta.
        return str_replace('Certidao', 'Certidão', implode(' ', $palavras));
    }
}
