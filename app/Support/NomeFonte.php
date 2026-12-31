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

    /** Nome curto, para frase e lista apertada. O que não está aqui e não é tribunal usa o rótulo inteiro. */
    private const CURTOS = [
        'cadastro' => 'Receita Federal', 'cadastro_pf' => 'Receita Federal', 'participacao_societaria' => 'Participação em Empresas',
        'pgfn_devedores' => 'Dívida Ativa da União', 'cadin_nacional' => 'CADIN Nacional', 'cndt' => 'Débitos Trabalhistas',
        'ceis' => 'Empresas Inidôneas (CEIS)', 'cnep' => 'Empresas Punidas (CNEP)', 'cepim' => 'Entidades (CEPIM)',
        'ceaf' => 'Expulsos (CEAF)', 'leniencia' => 'Acordos de Leniência', 'improbidade' => 'Improbidade (CNJ)',
        'tcu_cnp' => 'Processos no TCU', 'tcu_cni_inidoneo' => 'Inidôneos no TCU', 'tcu_cni_inabilitado' => 'Inabilitados no TCU',
        'tcu_contas_irregulares' => 'Contas Julgadas (TCU)', 'sit_trabalho_escravo' => 'Trabalho Escravo',
        'ofac_sancoes' => 'Lista dos Estados Unidos', 'onu_sancoes' => 'Nações Unidas', 'ue_sancoes' => 'União Europeia', 'uk_sancoes' => 'Reino Unido',
        'icij_offshore_leaks' => 'Offshore Leaks', 'pep_cgu' => 'Cargos Públicos (CGU)',
        'credito_score_pf' => 'Score de Crédito', 'credito_score_pj' => 'Score de Crédito', 'serasa' => 'Serasa', 'renda_presumida' => 'Renda Presumida',
    ];

    /** Tribunais com mais de um sistema no mesmo grau: sem o sistema, duas fontes teriam o mesmo nome. */
    private const DOIS_SISTEMAS = ['tjac', 'tjba', 'tjms'];

    public static function curto(?string $chave): string
    {
        $chave = trim((string) $chave);
        if (isset(self::CURTOS[$chave])) {
            return self::CURTOS[$chave];
        }
        if (preg_match('/^(?:ceat_trt_(digital_)?nacional_(trt\d+)|pdpj_processos_(stj|stf|tst|tse|stm))$/', $chave, $m) === 1) {
            // A certidão física do TRT fala dos processos que ainda não eram eletrônicos.
            return mb_strtoupper(($m[2] ?? '') ?: $m[3]).(($m[2] ?? '') !== '' && $m[1] === '' ? ', Processos Antigos' : '');
        }
        if (preg_match('/^(?:pdpj_processos_)?(tj[a-z]{2,3}|trf\d)(?:_(esaj|saj|pje|eproc|projudi))?.*?(?:_(primeiro|segundo)_grau|_g([12]))?$/', $chave, $m) !== 1 || str_starts_with($chave, 'certidao')) {
            return self::de($chave);
        }
        $grau = ['primeiro' => ', 1º Grau', 'segundo' => ', 2º Grau', '1' => ', 1º Grau', '2' => ', 2º Grau'][($m[3] ?? '') ?: ($m[4] ?? '')] ?? '';
        $sistema = in_array($m[1], self::DOIS_SISTEMAS, true) ? ['esaj' => ', e-SAJ', 'saj' => ', SAJ', 'pje' => ', PJe', 'eproc' => ', eproc', 'projudi' => ', Projudi'][$m[2] ?? ''] ?? '' : '';

        // O TRF2 tem um sistema por estado no mesmo grau.
        $secao = preg_match('/^trf2_eproc_(rj|es)_/', $chave, $uf) === 1 ? ' '.mb_strtoupper($uf[1]) : '';

        return (str_starts_with($m[1], 'trf') ? 'Justiça Federal, ' : '').mb_strtoupper($m[1]).$secao.$grau.$sistema;
    }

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
