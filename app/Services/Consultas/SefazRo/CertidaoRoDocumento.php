<?php

namespace App\Services\Consultas\SefazRo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * SEFIN-RO: certidão negativa em HTML (certidaoNegativaResultado.jsp), medida em 09/12/2026 no CNPJ da
 * casa. Só a negativa do próprio alvo vira dado; qualquer outro texto devolve null (retry sem veredito).
 */
class CertidaoRoDocumento
{
    public static function deHtml(string $html, string $documento): ?array
    {
        $texto = html_entity_decode(strip_tags(preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::deTexto($texto, $documento);
    }

    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/^(\d{11}|\d{14})$/', $documento)
            || ! str_contains($t, 'CERTIDAO NEGATIVA DE TRIBUTOS ESTADUAIS')
            || ! preg_match('/NAO CONSTAM debitos/i', $t)
            || ! preg_match('/Certidao Numero:?\s*(\d{8,20})/i', $t, $numero)
            || ! preg_match('/Codigo de Controle:?\s*(\d{4,20})/i', $t, $controle)
            || ! preg_match('/CNPJ\/CPF:?\s*([\d.\/-]{11,18})/i', $t, $doc)
            || preg_replace('/\D/', '', $doc[1]) !== $documento
            || ! preg_match('/Emitida em\.*:?\s*(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})/i', $t, $emitida)
            || ! preg_match('/Validade\.*:?\s*(\d{2}\/\d{2}\/\d{4})/i', $t, $validade)) {
            return null;
        }
        try {
            $emissao = Carbon::createFromFormat('!d/m/Y H:i:s', $emitida[1], 'America/Porto_Velho');
            $vence = Carbon::createFromFormat('!d/m/Y', $validade[1], 'America/Porto_Velho');
            if ($emissao->format('d/m/Y H:i:s') !== $emitida[1] || $vence->format('d/m/Y') !== $validade[1] || $vence->lt($emissao->copy()->startOfDay())) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return [
            'documento' => $documento, 'situacao' => 'NEGATIVA',
            'certidao_codigo' => $numero[1], 'codigo_controle' => $controle[1],
            'data_emissao' => $emissao->toDateString(), 'data_validade' => $vence->toDateString(),
            'data_emissao_origem_original' => $emitida[1], 'validade_calculada' => false,
            'escopo' => 'tributos_estaduais_e_divida_ativa_tributaria',
            'observacao_origem' => 'Certidão em HTML oficial da SEFIN-RO, preservado; o PDF é impressão derivada desse original.',
        ];
    }
}
