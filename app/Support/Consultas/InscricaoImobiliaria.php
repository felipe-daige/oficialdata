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
     * - `sp_certidao_anonima`: SQL, 11 dígitos (setor 3, quadra 3, lote 4, dígito 1).
     * - `pbh_cnd_online`: índice cadastral `122085 005 0018` na máscara do campo
     *   (`122.085 .005 .001.8`, medido). O índice com letra (`121374A027 0028`, visto em edital da
     *   PBH) põe a letra na casa do espaço (`121.374A.027 .002.8`), lido do JavaScript do portal
     *   (`maskIndiceCadastral`) e ainda NÃO emitido de verdade.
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
            default => $limpa,
        };
    }

    private static function sql(string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        // Traço comum, meia-risca ou travessão: quem copia o SQL de um PDF traz qualquer um deles.
        return strlen($digitos) === 11 && preg_match('/^[\d.\s\-–—]+$/u', $valor) === 1 ? $digitos : null;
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
