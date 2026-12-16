<?php

namespace App\Services\Consultas\SefazSp;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * SIDEB: a data do PDF é conferida com o contexto do próprio download.
 *
 * O formato da data impressa MUDOU: em 02/11/2026 o PDF trazia mês/dia (`11/02/2026` para o link
 * `dataEmissao=02/11/2026`); em 08/12/2026, tanto no CNPJ quanto no CPF, traz dia/mês, igual ao link.
 * Nenhum dos dois é adivinhado: vale o que casar com o instante do link, e o formato fica registrado.
 */
class CertidaoSpDocumento
{
    public const SITUACAO_CPEN = 'POSITIVA COM EFEITO DE NEGATIVA';

    public const RESULTADO_CPEN = 'PositivaComEfeitoNegativo';

    public static function dataOrigem(mixed $origem): ?Carbon
    {
        if (! is_string($origem)) {
            return null;
        }

        try {
            $data = Carbon::createFromFormat('!d/m/Y H:i:s', $origem, 'America/Sao_Paulo');

            return $data && $data->format('d/m/Y H:i:s') === $origem ? $data : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function deTexto(string $texto, string $documento, array $contexto = []): ?array
    {
        $texto = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        // CNPJ: o PDF imprime só a base (`CNPJ: 63.112.970`). CPF (desde 08/12/2026): os 11 dígitos.
        $cpf = preg_match('/^\d{11}$/', $documento) === 1;
        $base = $cpf ? $documento : substr($documento, 0, 8);
        $cpen = ($contexto['resultado_origem'] ?? null) === self::RESULTADO_CPEN;
        $titulo = $cpen
            ? '/CERTIDAO POSITIVA (?:DE DEBITOS )?(?:COM EFEITOS? DE NEGATIVA|DE EFEITO NEGATIVO)(?: DE DEBITOS)?/i'
            : '/CERTIDAO NEGATIVA DE DEBITOS RELATIVOS AOS TRIBUTOS ESTADUAIS E A DIVIDA ATIVA DO ESTADO DE SAO PAULO/';
        preg_match('/\b(90|180)\s*(?:\([a-z\s]+\)\s*)?dias,?\s+contados da data (?:de sua expedicao|de sua emissao)\b/i', $texto, $dias);
        $prazo = isset($dias[1]) ? (int) $dias[1] : null;
        if (! preg_match('/^(\d{11}|\d{14})$/', $documento)
            || ($contexto['documento_base_origem'] ?? null) !== $base
            || ! preg_match($titulo, $texto)
            || ! preg_match($cpf ? '/CPF:\s*([\d.\-]+)/i' : '/CNPJ:\s*([\d.]+)/i', $texto, $impresso)
            || preg_replace('/\D/', '', $impresso[1]) !== $base
            || ! preg_match('/Certidao n(?:o|[º°])?/i', $texto)
            || ($cpen
                ? ! preg_match('/\b(?:SFP|SEFAZ)\b/i', $texto) || ! preg_match('/\bPGE\b/i', $texto) || ! preg_match('/Estado de Sao Paulo/i', $texto)
                : ! preg_match('/nao constam pendencias/i', $texto) || ! str_contains($texto, '(SFP)') || ! str_contains($texto, '(PGE)'))
            || ((! $cpen || ! $cpf) && ! str_contains($texto, 'matriz e suas filiais'))
            || (! $cpen && $prazo !== 90)) {
            return null;
        }

        preg_match_all('/\b[A-F0-9]{13}\b/i', $texto, $codigos);
        $codigos = array_values(array_unique($codigos[0]));
        preg_match_all('/\b\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}:\d{2}\b/', $texto, $datas);
        $datas = array_values(array_unique($datas[0]));
        if (count($codigos) !== 1 || count($datas) !== 1) {
            return null;
        }

        $original = $datas[0];
        $origem = $contexto['data_emissao_origem'] ?? null;
        $data = self::dataOrigem($origem);
        if ($data === null) {
            return null;
        }

        // O link usa dia/mês. O original pode imprimir dia/mês ou mês/dia.
        $formato = match ($original) {
            $origem => 'd/m/Y H:i:s',
            $data->format('m/d/Y H:i:s') => 'm/d/Y H:i:s',
            default => null,
        };
        if ($formato === null) {
            return null;
        }

        return [
            'documento' => $documento, 'documento_base' => $base,
            'situacao' => $cpen ? self::SITUACAO_CPEN : 'NEGATIVA', 'certidao_codigo' => strtoupper($codigos[0]),
            'data_emissao' => $data->toDateString(),
            'data_validade' => $prazo === null ? null : $data->copy()->addDays($prazo)->toDateString(),
            'data_emissao_pdf_original' => $original,
            'data_emissao_origem_original' => $origem,
            'data_pdf_formato' => $formato,
            'data_conferida_com_origem' => true,
            'prazo_validade_dias' => $prazo, 'validade_calculada' => $prazo !== null,
            'escopo' => 'tributos_estaduais_e_divida_ativa',
            'abrange_matriz_filiais' => ! $cpen || ! $cpf,
            'observacao_origem' => $formato === 'm/d/Y H:i:s'
                ? 'O PDF apresenta a data no formato mês/dia/ano, conferida com o campo dataEmissao do portal. O arquivo original foi preservado.'
                : 'Data do PDF conferida com o campo dataEmissao do portal. O arquivo original foi preservado.',
        ];
    }
}
