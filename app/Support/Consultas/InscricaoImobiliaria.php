<?php

namespace App\Support\Consultas;

/**
 * Inscrição imobiliária (o número do carnê do IPTU) como a prefeitura de cada SISTEMA a recebe.
 *
 * A numeração é local: cada sistema tem o seu formato, e o contribuinte a escreve com pontos,
 * espaços ou traço. Normalizar aqui, por sistema, deixa a fonte recusar um formato impossível
 * ANTES de gastar captcha e sem cobrar, e entrega ao driver o valor exatamente como o campo da
 * origem espera. Medido em 27/11/2026: `docs/provedores/prefeituras/sp-certidao-imovel.md` e
 * `pbh-cnd-online.md`.
 */
final class InscricaoImobiliaria
{
    /**
     * Valor pronto para a origem, ou `null` quando o formato não serve àquele sistema.
     *
     * - `sp_certidao_anonima`: SQL, 11 dígitos (setor 3, quadra 3, lote 4, dígito 1), com o dígito
     *   conferido: o formulário recusa dígito errado antes de emitir, e a recusa gastaria captcha.
     * - `pbh_cnd_online`: índice cadastral `122085 005 0018` na máscara do campo
     *   (`122.085 .005 .001.8`, medido). O índice com letra (`121374A027 0028`, visto em edital da
     *   PBH) põe a letra na casa do espaço (`121.374A.027 .002.8`), lido do JavaScript do portal
     *   (`maskIndiceCadastral`) e ainda NÃO emitido de verdade.
     * - `rio_certidao_fiscal`: 7 dígitos + dígito verificador, enviados como 8 dígitos (zero à
     *   esquerda incluído, como o portal recebeu em 30/11/2026). O dígito é o Luhn (módulo 10),
     *   que bate nas quatro inscrições reais vistas; o portal só recusa o dígito errado DEPOIS do
     *   captcha ("Inscrição Imobiliária Inválida!", medido).
     * - `cetil_cidadao`: número do cadastro, só dígitos e sem o dígito verificador (`106964-0` vira
     *   `106964`, como o campo do portal pede); com letra não roda.
     * - `campinas_certidoes_web`: código cartográfico, 17 dígitos, devolvido com os pontos da máscara.
     * - `ecidade_matricula` (Niterói): matrícula municipal, só dígitos (até 10): o portal diz que não
     *   confere quando o número vai com hífen ou ponto (`126462-1`), e acha `1264621`.
     * - `siap_egov`: só dígitos (até 25), com os zeros à esquerda: Nilópolis acha `00430694` e não acha
     *   `430694` (medido em 01/12/2026).
     * - `dsf_siat` (Sorocaba): só dígitos (até 20); o portal acha com e sem a máscara.
     * - `vitoria_tributario`: inscrição FISCAL, inteiro até 2147483647 (a imobiliária com pontos é recusada).
     * - `thema_grp` (Mauá): só dígitos; o driver divide pelos campos da tela (setor, quadra, lote).
     * - `stm_sao_luis`: só dígitos (até 17, a inscrição nova).
     * - Demais (Tributos Web): espaços colapsados e aparados, como o portal recebe.
     */
    public static function normalizar(string $sistema, string $bruta): ?string
    {
        $limpa = trim(preg_replace('/\s+/', ' ', $bruta) ?? '');

        if ($limpa === '') {
            return null;
        }

        return match ($sistema) {
            'sp_certidao_anonima' => self::sql($limpa),
            'pbh_cnd_online' => self::indicePbh($limpa),
            'rio_certidao_fiscal' => self::inscricaoRio($limpa),
            'ecidade_matricula' => self::matricula($limpa),
            'cetil_cidadao' => self::cadastroCetil($limpa),
            'campinas_certidoes_web' => self::cartograficoCampinas($limpa),
            'siap_egov' => self::digitos($limpa, 25),
            'dsf_siat' => self::digitos($limpa, 20),
            'thema_grp' => self::digitos($limpa, 20),
            'stm_sao_luis' => self::digitos($limpa, 17),
            'vitoria_tributario' => self::inscricaoFiscalVitoria($limpa),
            default => $limpa,
        };
    }

    /**
     * Código cartográfico de Campinas: 17 dígitos (folha 4, parâmetro 2, quadra 2, lote 4, bloco 5),
     * enviado na máscara do campo (`3412.53.33.0266.01001`): só dígitos dá "não localizado" (medido em
     * 01/12/2026).
     */
    private static function cartograficoCampinas(string $valor): ?string
    {
        if (preg_match('/^[\d.\-\s]+$/', $valor) !== 1) {
            return null;
        }

        $d = preg_replace('/\D/', '', $valor) ?? '';

        if (strlen($d) !== 17 || ltrim($d, '0') === '') {
            return null;
        }

        return substr($d, 0, 4).'.'.substr($d, 4, 2).'.'.substr($d, 6, 2).'.'.substr($d, 8, 4).'.'.substr($d, 12, 5);
    }

    /**
     * Código do imóvel (o número do cadastro no carnê), nas cidades marcadas com
     * `'identificador' => 'codigo'` no mapa: a tela da prefeitura não aceita a inscrição (21 do
     * Betha, Itapeva e Embu-Guaçu no Conam, medido em 30/11/2026). Só dígitos, dentro do inteiro que
     * o portal Betha aceita. Com pontos ou letra é a inscrição: juntar os grupos daria outro número.
     */
    public static function codigo(string $bruta): ?string
    {
        $limpa = trim($bruta);

        return preg_match('/^\d{1,10}$/', $limpa) === 1 && (int) $limpa >= 1 && (int) $limpa <= 2147483647 ? $limpa : null;
    }

    /** Cadastro do Cetil: o dígito verificador depois do hífen sai; o resto tem de ser dígito. */
    private static function cadastroCetil(string $valor): ?string
    {
        $semDigito = preg_replace('/-\d$/', '', trim($valor)) ?? '';
        $digitos = preg_replace('/[.\s]/', '', $semDigito) ?? '';

        return preg_match('/^\d{1,12}$/', $digitos) === 1 && ltrim($digitos, '0') !== '' ? $digitos : null;
    }

    /**
     * Inscrição FISCAL de Vitória: o servidor a lê como Int32 ("Value was either too large or too small for
     * an Int32", medido em 01/12/2026). A inscrição imobiliária com pontos (`07.01.103.0159.004`) é outro
     * número e não serve.
     */
    private static function inscricaoFiscalVitoria(string $valor): ?string
    {
        if (preg_match('/^\d{2}\.\d{2}\.\d{3}\.\d{4}\.\d{3}$/', $valor) === 1) {
            return null;
        }

        $digitos = self::digitos($valor, 10);

        return $digitos !== null && (int) $digitos <= 2147483647 ? ltrim($digitos, '0') : null;
    }

    /** Pontuação e espaço saem; o resto tem de ser dígito, com os zeros à esquerda preservados. */
    private static function digitos(string $valor, int $max): ?string
    {
        if (preg_match('/^[\d.\-\/\s]+$/', $valor) !== 1) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return strlen($digitos) <= $max && ltrim($digitos, '0') !== '' ? $digitos : null;
    }

    /** Matrícula do e-Cidade: pontos, hífen, barra e espaço saem; o resto tem de ser dígito. */
    private static function matricula(string $valor): ?string
    {
        if (preg_match('/^[\d.\-\/\s]+$/', $valor) !== 1) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return preg_match('/^\d{1,10}$/', $digitos) === 1 && ltrim($digitos, '0') !== '' ? $digitos : null;
    }

    private static function sql(string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        // Traço comum, meia-risca ou travessão: quem copia o SQL de um PDF traz qualquer um deles.
        if (strlen($digitos) !== 11 || preg_match('/^[\d.\s\-–—]+$/u', $valor) !== 1) {
            return null;
        }

        return in_array((int) $digitos[10], self::digitosSql(substr($digitos, 0, 10)), true) ? $digitos : null;
    }

    /**
     * Dígito(s) aceitos para os 10 primeiros dígitos do SQL: soma com pesos 0 a 9 da esquerda para
     * a direita, resto por 11. Deduzida em 28/11/2026 de três SQLs reais (um emitido, dois de
     * editais) e confirmada no formulário do DUC, que recusou `001.071.0393-2` e aceitou
     * `001.071.9999-8`. Nenhum SQL real visto tem resto 10: até medir, aceita 0 e 1, porque recusar
     * um SQL válido tira a certidão de quem tem direito a ela.
     *
     * @return list<int>
     */
    private static function digitosSql(string $base): array
    {
        $resto = 0;

        foreach (str_split($base) as $peso => $digito) {
            $resto += $peso * (int) $digito;
        }

        $resto %= 11;

        return $resto === 10 ? [0, 1] : [$resto];
    }

    private static function inscricaoRio(string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        if (preg_match('/^[\d.\s\-–—]+$/u', $valor) !== 1 || strlen($digitos) < 2 || strlen($digitos) > 8) {
            return null;
        }

        $digitos = str_pad($digitos, 8, '0', STR_PAD_LEFT);

        return self::luhnValido($digitos) ? $digitos : null;
    }

    private static function luhnValido(string $digitos): bool
    {
        $soma = 0;

        foreach (array_reverse(str_split($digitos)) as $posicao => $digito) {
            $valor = (int) $digito * ($posicao % 2 === 1 ? 2 : 1);
            $soma += $valor > 9 ? $valor - 9 : $valor;
        }

        return $soma % 10 === 0;
    }

    private static function indicePbh(string $valor): ?string
    {
        $compacto = strtoupper(preg_replace('/[\s.\-]/', '', $valor) ?? '');

        if (preg_match('/^(\d{6})([A-Z]?)(\d{3})([A-Z]?)(\d{4})$/', $compacto, $m) !== 1) {
            return null;
        }

        // Duas casas de letra (depois do 6º e do 9º dígito): vazias, viram espaço, como a máscara
        // `maskIndiceCadastral` do próprio portal escreve.
        $casa = static fn (string $letra): string => $letra === '' ? ' ' : $letra;

        return substr($m[1], 0, 3).'.'.substr($m[1], 3).$casa($m[2]).'.'.$m[3].$casa($m[4])
            .'.'.substr($m[5], 0, 3).'.'.substr($m[5], 3);
    }
}
