<?php

namespace App\Services\Consultas\SefazCe;

use Illuminate\Support\Str;

/** Contrato da negativa CADINE; nome mascarado não vira razão social presumida. */
final class CertidaoCeDocumento
{
    public static function deHtml(string $html, string $documento): ?array
    {
        $html = preg_replace('~<!--[\s\S]*?-->|<(script|style)\b[^>]*>.*?</\1>~is', ' ', $html) ?? '';
        $html = preg_replace('~<[^>]+>~', ' ', $html) ?? '';

        return self::deTexto(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $documento);
    }

    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/^\d{14}$/', $documento)
            || ! preg_match('/Certidao Negativa de Debitos Estaduais\s+(\d{10,24})/i', $t, $codigo)
            || ! preg_match('/CNPJ\s*\/\s*CPF:\s*([\d.\/-]+)/i', $t, $alvo)
            || preg_replace('/[.\/-]/', '', $alvo[1]) !== $documento
            || ! str_contains($t, 'Procuradoria Geral do Estado') || ! str_contains($t, 'CADINE')
            || ! str_contains($t, 'verificou-se nada existir') || ! str_contains($t, 'www.sefaz.ce.gov.br')
            || ! preg_match('/EMITIDA VIA INTERNET EM\s*(\d{2})\s*\/\s*(\d{2})\s*\/\s*(\d{4})/i', $t, $emissao)
            || ! preg_match('/VALIDA ATE\s*(\d{2})\/(\d{2})\/(\d{4})/i', $t, $validade)) {
            return null;
        }
        $data = static function (array $v): ?string {
            $s = "$v[1]/$v[2]/$v[3]";
            $d = \DateTimeImmutable::createFromFormat('!d/m/Y', $s);

            return $d && $d->format('d/m/Y') === $s ? $d->format('Y-m-d') : null;
        };
        $inicio = $data($emissao);
        $fim = $data($validade);
        if ($inicio === null || $fim === null || $fim < $inicio) {
            return null;
        }

        return ['documento' => $documento, 'situacao' => 'NEGATIVA', 'certidao_codigo' => $codigo[1],
            'data_emissao' => $inicio, 'data_validade' => $fim, 'validade_calculada' => false,
            'escopo' => 'cadine_fazenda_publica_estadual'];
    }
}
