<?php

namespace App\Services\Consultas\SefazAm;

use Illuminate\Support\Str;

/** A negativa HTML e sua impressão devem declarar o mesmo alvo, controle, datas e escopo. */
final class CertidaoAmDocumento
{
    public static function deHtml(string $html, string $documento): ?array
    {
        $utf8 = mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
        $utf8 = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', ' ', $utf8) ?? '';

        return self::deTexto(html_entity_decode(strip_tags($utf8), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $documento);
    }

    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! str_contains($t, 'CERTIDAO NEGATIVA DE DEBITOS')
            || ! preg_match('/Certidao\s+N[º°o]?\s*:\s*(\d+)/iu', $t, $codigo)
            || ! preg_match('/CNPJ:\s*(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})/i', $t, $alvo)
            || preg_replace('/\D/', '', $alvo[1]) !== $documento
            || ! str_contains($t, 'SEFAZ') || ! str_contains($t, 'Divida Ativa do Estado')
            || ! str_contains($t, 'PGE') || ! str_contains($t, 'nao foram identificados debitos fiscais em atraso')
            || ! preg_match('/Data:\s*(\d{2}\/\d{2}\/\d{4})/', $t, $emissao)
            || ! preg_match('/Valida ate:\s*(\d{2}\/\d{2}\/\d{4})/', $t, $validade)) {
            return null;
        }
        $data = static function (string $v): ?string {
            $d = \DateTimeImmutable::createFromFormat('!d/m/Y', $v);

            return $d && $d->format('d/m/Y') === $v ? $d->format('Y-m-d') : null;
        };
        $inicio = $data($emissao[1]);
        $fim = $data($validade[1]);
        if ($inicio === null || $fim === null || $fim < $inicio) {
            return null;
        }

        return ['documento' => $documento, 'situacao' => 'NEGATIVA', 'certidao_codigo' => $codigo[1],
            'data_emissao' => $inicio, 'data_validade' => $fim, 'validade_calculada' => false,
            'escopo' => 'sefaz_e_divida_ativa_pge_debitos_fiscais_em_atraso'];
    }
}
