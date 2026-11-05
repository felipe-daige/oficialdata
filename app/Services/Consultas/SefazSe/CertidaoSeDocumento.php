<?php

namespace App\Services\Consultas\SefazSe;

use Illuminate\Support\Str;

/** Família própria PJ não cadastrado medida; sem inferir cobertura PGE ou razão social. */
final class CertidaoSeDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if ($documento !== '63112970000107'
            || ! preg_match('/Certidao Negativa de Debitos Estaduais N\.\s*(\d+)\s*\/\s*(20\d{2})/', $t, $numero)
            || ! preg_match('/Identificacao do Solicitante:\s*(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})/', $t, $alvo)
            || preg_replace('/\D/', '', $alvo[1]) !== $documento
            || ! str_contains($t, 'nao existem debitos contra o portador do Cadastro de Pessoa Juridica '.$alvo[1])
            || ! str_contains($t, 'referente a impostos, taxas ou multas administrativas')
            || ! str_contains($t, 'nao esta inscrito no Cadastro de Contribuintes do Estado de Sergipe')
            || ! str_contains($t, 'ressalvado a Fazenda Publica o direito de cobrar quaisquer dividas que venham a ser apuradas')
            || ! str_contains($t, 'valida por 30 (trinta) dias')
            || ! preg_match('/presente certidao emitida em (\d{2}\/\d{2}\/\d{4}) as (\d{2}:\d{2}:\d{2}), valida ate (\d{2}\/\d{2}\/\d{4})/', $t, $datas)
            || ! preg_match('/Autenticacao:\s*(\d{8}[A-Z]{6})\b/', $t, $codigo)) {
            return null;
        }
        $inicio = \DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $datas[1].' '.$datas[2], new \DateTimeZone('America/Sao_Paulo'));
        $fim = \DateTimeImmutable::createFromFormat('!d/m/Y', $datas[3]);
        if (! $inicio || ! $fim || $inicio->format('d/m/Y H:i:s') !== $datas[1].' '.$datas[2]
            || $fim->format('d/m/Y') !== $datas[3] || $inicio->format('Y') !== $numero[2]
            || $inicio->modify('+30 days')->format('Y-m-d') !== $fim->format('Y-m-d')
            || $inicio->format('Ymd') !== substr($codigo[1], 0, 8)) {
            return null;
        }

        return ['documento' => $documento, 'situacao' => 'NEGATIVA', 'certidao_codigo' => $codigo[1],
            'numero_certidao' => $numero[1].'/'.$numero[2], 'data_emissao' => $inicio->format('Y-m-d'),
            'data_emissao_hora_origem' => $inicio->format(\DateTimeInterface::ATOM), 'data_validade' => $fim->format('Y-m-d'),
            'validade_calculada' => false, 'nao_inscrito_cadastro_estadual' => true, 'razao_social_no_pdf' => false,
            'escopo' => 'sefaz_se_impostos_taxas_multas_administrativas_pj_nao_cadastrada',
            'escopo_literal' => 'Negativa de débitos estaduais referentes a impostos, taxas ou multas administrativas. Solicitante não inscrito no cadastro de contribuintes de Sergipe; ressalvado o direito de cobrar dívidas apuradas posteriormente.'];
    }
}
