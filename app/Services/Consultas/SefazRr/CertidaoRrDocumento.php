<?php

namespace App\Services\Consultas\SefazRr;

use Illuminate\Support\Str;

/** Família negativa medida: tributos/obrigações SEFAZ-RR, dados informados pelo solicitante. */
final class CertidaoRrDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/^\d{14}$/', $documento)
            || ! str_contains($t, 'Estado de Roraima') || ! str_contains($t, 'Secretaria de Estado da Fazenda')
            || ! str_contains($t, 'CERTIDAO NEGATIVA DE OBRIGACOES E DEBITOS TRIBUTARIOS - CND')
            || ! str_contains($t, 'nao foram identificadas pendencias')
            || ! str_contains($t, 'tributos/obrigacoes administradas pela Secretaria de Estado da Fazenda')
            || ! str_contains($t, 'nao abrange debitos ainda nao processados')
            || ! str_contains($t, 'titularidade ser conferida pelo interessado e destinatario')
            || ! preg_match('/(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})\s+(.+?)\s+E certificado/', $t, $alvo)
            || preg_replace('/\D/', '', $alvo[1]) !== $documento || trim($alvo[2]) === ''
            || ! preg_match('/Codigo de Autenticacao:\s*([A-F0-9]{6})\b/', $t, $codigo)
            || ! preg_match('/Data de emissao:\s*(\d{2}\/\d{2}\/\d{4})/', $t, $emissao)
            || ! preg_match('/Validade:\s*(\d{2}\/\d{2}\/\d{4})/', $t, $validade)) {
            return null;
        }
        $data = static function (string $s): ?string {
            $d = \DateTimeImmutable::createFromFormat('!d/m/Y', $s);

            return $d && $d->format('d/m/Y') === $s ? $d->format('Y-m-d') : null;
        };
        $inicio = $data($emissao[1]);
        $fim = $data($validade[1]);
        if ($inicio === null || $fim === null || $fim < $inicio) {
            return null;
        }

        return ['documento' => $documento, 'razao_social' => trim($alvo[2]), 'situacao' => 'NEGATIVA',
            'certidao_codigo' => $codigo[1], 'data_emissao' => $inicio, 'data_validade' => $fim,
            'validade_calculada' => false, 'identificacao_informada_pelo_solicitante' => true,
            'escopo' => 'sefaz_rr_tributos_obrigacoes_administrados_sefaz_sem_debitos_nao_processados'];
    }
}
