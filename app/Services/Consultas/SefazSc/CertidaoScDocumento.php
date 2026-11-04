<?php

namespace App\Services\Consultas\SefazSc;

use Illuminate\Support\Str;

/** Negativa medida de solicitante sem inscrição ICMS/SC; não amplia para outros órgãos. */
final class CertidaoScDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/^\d{14}$/', $documento)
            || ! str_contains($t, 'ESTADO DE SANTA CATARINA') || ! str_contains($t, 'SECRETARIA DE ESTADO DA FAZENDA')
            || ! str_contains($t, 'CERTIDAO NEGATIVA DE DEBITOS ESTADUAIS')
            || ! str_contains($t, 'Solicitante sem inscricao no Cadastro de Contribuintes do ICMS/SC')
            || ! str_contains($t, 'nao constam, na presente data, pendencias')
            || ! str_contains($t, 'tributos, divida ativa e demais debitos administrados pela Secretaria de Estado da Fazenda')
            || ! preg_match('/CNPJ\/CPF:\s*([\d.\/-]+)/', $t, $alvo)
            || preg_replace('/\D/', '', $alvo[1]) !== $documento
            || ! preg_match('/Nome \(razao social\):\s*(.*?) CNPJ\/CPF:/', $t, $nome) || trim($nome[1]) === ''
            || ! preg_match('/Numero da certidao:\s*(\d{12,20})/', $t, $codigo)
            || ! preg_match('/Data de emissao:\s*(\d{2}\/\d{2}\/\d{4}) \d{2}:\d{2}:\d{2}/', $t, $emissao)
            || ! preg_match('/Validade \(Lei n[^)]*\):\s*(\d{2}\/\d{2}\/\d{4})/', $t, $validade)) {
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

        return ['documento' => $documento, 'razao_social' => trim($nome[1]), 'situacao' => 'NEGATIVA',
            'certidao_codigo' => $codigo[1], 'data_emissao' => $inicio, 'data_validade' => $fim,
            'validade_calculada' => false, 'solicitante_sem_inscricao_icms_sc' => true,
            'escopo' => 'sefaz_sc_tributos_divida_ativa_demais_debitos_administrados_sefaz'];
    }
}
