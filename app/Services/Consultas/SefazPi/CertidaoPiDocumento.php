<?php

namespace App\Services\Consultas\SefazPi;

use App\Services\Consultas\Pdf\TextoPdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Lê o PDF original da SEFAZ-PI. O veredito vem do título impresso. */
final class CertidaoPiDocumento
{
    public static function dePdf(string $pdf, string $documento): array
    {
        // No original do SIAT, o extrator nativo lê a assinatura e embaralha o corpo.
        $texto = TextoPdf::poppler($pdf);

        return self::deTexto($texto !== '' ? $texto : TextoPdf::identityH($pdf, true), $documento);
    }

    public static function deTexto(string $texto, string $documento): array
    {
        $t = strtoupper(preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '');
        preg_match('/\bCPF\s*\/\s*CNPJ\s*:\s*([\d.\/-]{11,18})(?![\d.\/-])/', $t, $doc);
        preg_match('/\bNUMERO\s*:\s*(\d{8,20})\b/', $t, $numero);
        preg_match('/\bCODIGO DE AUTENTICACAO\s*:\s*([0-9A-F]{8}(?:-[0-9A-F]{4}){3}-[0-9A-F]{12})\b/', $t, $codigo);
        preg_match('/\bEMITIDA (?:VIA INTERNET )?EM\s+(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})\b/', $t, $emissao);
        preg_match('/\bVALIDA ATE\s+(\d{2}\/\d{2}\/\d{4})\b/', $t, $validade);
        $emitida = self::data($emissao[1] ?? null, 'd/m/Y H:i:s');
        $vence = self::data($validade[1] ?? null, 'd/m/Y');

        $situacao = match (true) {
            preg_match('/\bCERTIDAO POSITIVA(?: DE DEBITOS)? COM EFEITOS? DE NEGATIVA\b/', $t) === 1 => 'POSITIVA COM EFEITOS DE NEGATIVA',
            preg_match('/\bCERTIDAO POSITIVA\b/', $t) === 1 => 'POSITIVA',
            preg_match('/\bCERTIDAO NEGATIVA DE DEBITOS\b/', $t) === 1 => 'NEGATIVA',
            default => 'INDETERMINADO',
        };

        return [
            'situacao' => $situacao,
            'identidade_pdf_conferida' => isset($doc[1]) && preg_replace('/\D/', '', $doc[1]) === $documento,
            'certidao_codigo' => $numero[1] ?? null,
            'autenticacao' => $codigo[1] ?? null,
            'data_emissao' => $emitida?->toDateString(),
            'data_emissao_origem_original' => $emitida ? $emissao[1] : null,
            'data_validade' => $vence && (! $emitida || $vence->toDateString() >= $emitida->toDateString()) ? $vence->toDateString() : null,
            'validade_calculada' => false,
        ];
    }

    private static function data(?string $valor, string $formato): ?Carbon
    {
        if ($valor === null) {
            return null;
        }

        try {
            $data = Carbon::createFromFormat('!'.$formato, $valor, 'America/Sao_Paulo');

            return $data && $data->format($formato) === $valor ? $data : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
