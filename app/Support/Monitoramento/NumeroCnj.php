<?php

namespace App\Support\Monitoramento;

/**
 * Acha um número de processo CNJ dentro de um texto livre — a linha de uma lista de card.
 *
 * Existe para o botão "Monitorar" dos cards de resultado
 * (docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md): as listas do presenter são
 * TEXTO ("Processo: X · Classe: Y"), e o número precisa sair estruturado do presenter, nunca de
 * regex no Blade.
 *
 * 🔴 O dígito verificador (módulo 97, Res. CNJ 65/2008) é conferido de propósito. Linha de card
 * carrega muito número comprido — matrícula, inscrição, protocolo — e 20 dígitos que não são
 * processo virariam um botão que oferece monitorar lixo. Processo do TCU (`015.398/2002-5`) não é
 * CNJ e fica sem botão até existir origem para ele.
 */
final class NumeroCnj
{
    /**
     * Formatado (`NNNNNNN-DD.AAAA.J.TR.OOOO`) ou cru (20 dígitos), nunca fatia de número maior.
     */
    private const PADRAO = '/(?<![\d.\-\/])(\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4})(?![\d\-\/]|\.\d)/';

    /** A máscara CNJ completa, em qualquer ponto do pedaço: quem a digitou quis um processo. */
    private const MASCARA = '/\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}/';

    /** Primeiro número CNJ válido do texto, só dígitos; null quando não há. */
    public static function extrair(?string $texto): ?string
    {
        if ($texto === null || $texto === '' || ! preg_match_all(self::PADRAO, $texto, $achados)) {
            return null;
        }

        foreach ($achados[1] as $candidato) {
            $digitos = preg_replace('/\D/', '', $candidato) ?? '';

            if (strlen($digitos) === 20 && self::dvValido($digitos)) {
                return $digitos;
            }
        }

        return null;
    }

    /**
     * Todos os números CNJ de um texto colado (Bloco de Notas, Word, Excel).
     * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md.
     *
     * Separa por espaço, quebra de linha, vírgula e ponto e vírgula (NBSP e tab viram espaço antes),
     * tira a pontuação das bordas de cada pedaço (bullet, parênteses) e confere os dígitos. Um pedaço
     * que não é CNJ de DV válido só vai para `invalidos` (como foi colado, para não sumir em silêncio)
     * quando PARECE um número de processo digitado errado: de 18 a 22 dígitos (um ou dois a mais ou a
     * menos que os 20), ou a máscara `NNNNNNN-DD.AAAA.J.TR.OOOO` com DV errado. O resto é ignorado:
     * a lista colada do escritório traz CPF, CNPJ e telefone ao lado dos números, e chamá-los de
     * "número com erro de digitação" assustava sem motivo (revisão de 2026-10-21; antes, 10+ dígitos
     * já era inválido).
     *
     * @return array{numeros: list<string>, invalidos: list<string>}
     */
    public static function extrairTodos(string $texto): array
    {
        $texto = str_replace(["\u{00A0}", "\t"], ' ', $texto);
        $numeros = [];
        $invalidos = [];

        foreach (preg_split('/[\s,;]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pedaco) {
            $pedaco = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $pedaco) ?? '';
            $digitos = preg_replace('/\D/', '', $pedaco) ?? '';

            if (strlen($digitos) === 20 && self::dvValido($digitos)) {
                $numeros[$digitos] = $digitos;

                continue;
            }

            $quaseCnj = strlen($digitos) >= 18 && strlen($digitos) <= 22;
            if ($quaseCnj || preg_match(self::MASCARA, $pedaco) === 1) {
                $invalidos[$pedaco] = $pedaco;
            }
        }

        return ['numeros' => array_values($numeros), 'invalidos' => array_values($invalidos)];
    }

    /**
     * Valor do campo `Processo:` de uma linha de card, quando não é CNJ (ex.: TCU `015.398/2002-5`).
     *
     * Só o rótulo exato — "Processo" como PRIMEIRA palavra do campo — para não pegar "Nº do
     * processo administrativo" ou texto corrido. Null quando não há o campo.
     */
    public static function rotulado(?string $texto): ?string
    {
        if ($texto === null || ! preg_match('/(?:^|\s[·;]\s)Processo:\s*([^·;]+?)\s*(?=\s[·;]\s|$)/u', $texto, $m)) {
            return null;
        }

        $valor = trim($m[1]);

        return preg_match('/\d/', $valor) ? mb_substr($valor, 0, 40) : null;
    }

    /**
     * O que o PRÓPRIO número diz do processo — mesmo onde não há cobertura.
     *
     * O número CNJ carrega justiça (`J`), tribunal (`TR`), ano e unidade de origem (`OOOO`); o do TCU
     * carrega o ano. Mostrar isso no modal de "ainda não cobrimos" é o que deixa o cliente decidir se
     * pede a cobertura, em vez de olhar um número mudo.
     *
     * @return list<array{rotulo:string,valor:string}>
     */
    public static function identificar(string $numero): array
    {
        $d = preg_replace('/\D/', '', $numero) ?? '';

        if (strlen($d) === 20 && self::dvValido($d)) {
            $segmento = $d[13].'.'.substr($d, 14, 2);
            $origem = substr($d, 16, 4);

            return array_values(array_filter([
                ['rotulo' => 'Justiça', 'valor' => self::JUSTICAS[$d[13]] ?? 'Não identificada'],
                ['rotulo' => 'Tribunal', 'valor' => TribunalCnj::sigla($segmento)],
                ['rotulo' => 'Estado / jurisdição', 'valor' => TribunalCnj::descricao($segmento)],
                ['rotulo' => 'Ano de ajuizamento', 'valor' => substr($d, 9, 4)],
                // `0000` é a competência originária do próprio tribunal (ação que nasce no 2º grau).
                ['rotulo' => 'Unidade de origem', 'valor' => $origem === '0000' ? 'Competência originária do tribunal' : 'Código '.$origem],
            ]));
        }

        // TCU: `NNN.NNN/AAAA-D` (ex.: 015.398/2002-5, lista de contas irregulares).
        if (preg_match('/^\d{3}\.\d{3}\/(\d{4})-\d$/', trim($numero), $m)) {
            return [
                ['rotulo' => 'Órgão', 'valor' => 'TCU — Tribunal de Contas da União'],
                ['rotulo' => 'Natureza', 'valor' => 'Processo administrativo de controle externo (não é judicial)'],
                ['rotulo' => 'Ano de autuação', 'valor' => $m[1]],
            ];
        }

        return [['rotulo' => 'Órgão', 'valor' => 'Não identificado pelo número']];
    }

    /** Segmento `J` do número CNJ (Res. CNJ 65/2008, art. 1º, § 4º). */
    private const JUSTICAS = [
        '1' => 'Supremo Tribunal Federal',
        '2' => 'Conselho Nacional de Justiça',
        '3' => 'Superior Tribunal de Justiça',
        '4' => 'Justiça Federal',
        '5' => 'Justiça do Trabalho',
        '6' => 'Justiça Eleitoral',
        '7' => 'Justiça Militar da União',
        '8' => 'Justiça Estadual',
        '9' => 'Justiça Militar Estadual',
    ];

    /** DV = 98 − (NNNNNNN AAAA J TR OOOO 00 mod 97). */
    public static function dvValido(string $digitos): bool
    {
        if (! preg_match('/^\d{20}$/', $digitos)) {
            return false;
        }

        $base = substr($digitos, 0, 7).substr($digitos, 9, 11).'00';
        $resto = 0;

        foreach (str_split($base) as $c) {
            $resto = ($resto * 10 + (int) $c) % 97;
        }

        return str_pad((string) (98 - $resto), 2, '0', STR_PAD_LEFT) === substr($digitos, 7, 2);
    }
}
