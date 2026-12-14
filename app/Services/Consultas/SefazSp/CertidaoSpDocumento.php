<?php

namespace App\Services\Consultas\SefazSp;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * SIDEB: negativa consolidada medida; a data do PDF exige contexto do próprio download.
 *
 * O formato da data impressa MUDOU: em 02/11/2026 o PDF trazia mês/dia (`11/02/2026` para o link
 * `dataEmissao=02/11/2026`); em 08/12/2026, tanto no CNPJ quanto no CPF, traz dia/mês, igual ao link.
 * Nenhum dos dois é adivinhado: vale o que casar com o instante do link, e o formato fica registrado.
 */
class CertidaoSpDocumento
{
    public static function deTexto(string $texto, string $documento, array $contexto = []): ?array
    {
        $texto = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        // CNPJ: o PDF imprime só a base (`CNPJ: 63.112.970`). CPF (desde 08/12/2026): os 11 dígitos.
        $cpf = preg_match('/^\d{11}$/', $documento) === 1;
        $base = $cpf ? $documento : substr($documento, 0, 8);
        if (! preg_match('/^(\d{11}|\d{14})$/', $documento)
            || ($contexto['documento_base_origem'] ?? null) !== $base
            || ! str_contains($texto, 'CERTIDAO NEGATIVA DE DEBITOS RELATIVOS AOS TRIBUTOS ESTADUAIS E A DIVIDA ATIVA DO ESTADO DE SAO PAULO')
            || ! preg_match($cpf ? '/CPF:\s*([\d.\-]+)/i' : '/CNPJ:\s*([\d.]+)/i', $texto, $impresso)
            || preg_replace('/\D/', '', $impresso[1]) !== $base
            || ! preg_match('/Certidao n(?:o|[º°])?/i', $texto)
            || ! preg_match('/nao constam pendencias/i', $texto)
            || ! str_contains($texto, '(SFP)') || ! str_contains($texto, '(PGE)')
            || ! str_contains($texto, 'matriz e suas filiais')
            || ! preg_match('/90 dias, contados da data de sua expedicao/i', $texto)) {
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
        $origem = $contexto['data_emissao_origem'] ?? '';
        if (! is_string($origem)) {
            return null;
        }

        try {
            // O link `dataEmissao` é sempre dd/MM. O PDF vale se o MESMO instante estiver impresso em
            // dd/MM (desde 12/2026) ou em MM/dd (medido em 11/2026). Sem par, nada de veredito ou vencimento.
            $data = Carbon::createFromFormat('!d/m/Y H:i:s', $origem, 'America/Sao_Paulo');
            if ($data->format('d/m/Y H:i:s') !== $origem) {
                return null;
            }
            $formato = match (true) {
                $original === $origem => 'd/m/Y H:i:s',
                $original === $data->format('m/d/Y H:i:s') => 'm/d/Y H:i:s',
                default => null,
            };
            if ($formato === null) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return [
            'documento' => $documento, 'documento_base' => $base,
            'situacao' => 'NEGATIVA', 'certidao_codigo' => strtoupper($codigos[0]),
            'data_emissao' => $data->toDateString(),
            'data_validade' => $data->copy()->addDays(90)->toDateString(),
            'data_emissao_pdf_original' => $original,
            'data_emissao_origem_original' => $origem,
            'data_pdf_formato' => $formato,
            'data_conferida_com_origem' => true,
            'prazo_validade_dias' => 90, 'validade_calculada' => true,
            'escopo' => 'tributos_estaduais_e_divida_ativa',
            'abrange_matriz_filiais' => true,
            'observacao_origem' => $formato === 'm/d/Y H:i:s'
                ? 'O PDF apresenta a data no formato mês/dia/ano, conferida com o campo dataEmissao do portal. O arquivo original foi preservado.'
                : 'Data do PDF conferida com o campo dataEmissao do portal. O arquivo original foi preservado.',
        ];
    }
}
