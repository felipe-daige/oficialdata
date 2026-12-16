<?php

namespace App\Services\Consultas\SefazPe;

use App\Services\Consultas\Pdf\TextoPdf;
use Illuminate\Support\Str;

final class CertidaoPeDocumento
{
    public static function dePdf(string $pdf, string $documento): ?array
    {
        return self::deTexto(TextoPdf::poppler($pdf), $documento)
            ?? self::deTexto(TextoPdf::identityH($pdf, true), $documento);
    }

    public static function deTexto(string $texto, string $documento): ?array
    {
        $original = preg_replace('/\s+/u', ' ', $texto) ?? '';
        $texto = strtoupper(Str::ascii($original));
        if (! preg_match('/\bCERTIDAO (DE REGULARIDADE FISCAL|(?:NEGATIVA|POSITIVA) DE DEBITOS FISCAIS)\b/', $texto, $titulo)
            || $titulo[1] !== 'DE REGULARIDADE FISCAL'
            || ! preg_match('/\b(?:CPF\s*\/\s*CNPJ|CNPJ\s*\/\s*CPF|CNPJ|CPF)(?:\s+DO CONTRIBUINTE)?\s*:?\s*([\d.\/-]{11,18})(?![\d.\/-])/', $texto, $alvo)
            || preg_replace('/\D/', '', $alvo[1]) !== $documento) {
            return null;
        }

        $situacao = match (true) {
            preg_match('/\b(?:CERTIDAO|SITUACAO(?: FISCAL)?:?)\s+POSITIVA(?: DE DEBITOS(?: FISCAIS)?)? COM EFEITOS? DE NEGATIVA\b/', $texto) === 1 => 'POSITIVA COM EFEITOS DE NEGATIVA',
            preg_match('/\b(?:CERTIDAO|SITUACAO(?: FISCAL)?:?)\s+POSITIVA\b/', $texto) === 1 => 'POSITIVA',
            preg_match('/\b(?:CERTIDAO|SITUACAO(?: FISCAL)?:?)\s+NEGATIVA\b/', $texto) === 1,
            preg_match('/\b(?:SITUACAO REGULAR PERANTE A FAZENDA PUBLICA ESTADUAL|NAO (?:CONSTAM|EXISTEM|POSSUI) (?:PENDENCIAS|DEBITOS|IRREGULARIDADES))\b/', $texto) === 1 => 'NEGATIVA',
            default => null,
        };
        if ($situacao === null) {
            return null;
        }

        preg_match('/\b(?:DATA DE EMISSAO|EMITID[AO] EM|EMISSAO)\s*:?\s*(\d{2}\/\d{2}\/\d{4})\b/', $texto, $emissao);
        preg_match('/\b(?:VALIDA ATE|VALIDADE(?: ATE)?)\s*:?\s*(\d{2}\/\d{2}\/\d{4})\b/', $texto, $validade);
        preg_match('/\b(?:NUMERO(?: DA CERTIDAO)?|CODIGO DE CONTROLE)\s*:\s*([0-9][0-9.\/-]{3,39})\b/', $texto, $codigo);
        preg_match('/\bCODIGO DE AUTENTICACAO\s*:\s*([0-9A-Z.-]{4,80})\b/', $texto, $autenticacao);
        $emitida = self::data($emissao[1] ?? null);
        $vence = self::data($validade[1] ?? null);
        preg_match('/\b(?:(?<negativa>inválida|não (?:é )?válida|não se destina|não serve)\s+(?:para\s+)?|(?:válida para|pode ser utilizada (?:para|em)|serve para)\s+)(?:fins de\s+)?licitaç(?:ão|ões)\b[^.!?]{0,350}[.!?]?/iu', $original, $declaracao);
        $textoLicitacao = $declaracao[0] ?? null;
        $negativa = ! empty($declaracao['negativa']);
        $condicional = $textoLicitacao !== null
            && preg_match('/\b(?:NO QUE SE REFERE|QUANDO|APENAS|SOMENTE|SE|CASO|EXCETO)\b/', strtoupper(Str::ascii($textoLicitacao))) === 1;
        $licitacao = $textoLicitacao === null || $condicional ? null : ! $negativa;

        return [
            'situacao' => $situacao,
            'identidade_pdf_conferida' => true,
            'escopo' => 'regularidade_fiscal',
            'certidao_codigo' => $codigo[1] ?? null,
            'autenticacao' => $autenticacao[1] ?? null,
            'data_emissao' => $emitida,
            'data_validade' => $vence && ($emitida === null || $vence >= $emitida) ? $vence : null,
            'validade_calculada' => false,
            'ressalva_licitacao' => $condicional || $negativa ? $textoLicitacao : null,
            'valida_licitacao' => $licitacao,
            'invalida_licitacao' => $licitacao === null ? null : ! $licitacao,
        ];
    }

    private static function data(?string $data): ?string
    {
        if ($data === null) {
            return null;
        }

        $lida = \DateTimeImmutable::createFromFormat('!d/m/Y', $data);

        return $lida && $lida->format('d/m/Y') === $data ? $lida->format('Y-m-d') : null;
    }
}
