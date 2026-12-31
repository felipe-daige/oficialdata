<?php

namespace App\Services\Consultas\SefazDf;

use App\Support\Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Negativa C/PJ, finalidade21, contrato do original medido em03/11/2026. */
final class CertidaoDfDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        $identificado = preg_match('/CNPJ:\s*([\d.\/-]+)/i', $t, $alvo)
            && str_contains($t, 'FINALIDADE: Junto ao GDF');
        // A leitura por streams intercala valores antes dos rótulos das colunas.
        // Aceitar apenas a sequência exata medida no original, sem CNPJ solto no rodapé.
        // Entre o CNPJ e os rótulos vem a cidade: "NAO CADASTRADO" ou, para contribuinte
        // com cadastro no DF, o nome dela (medido em 21/12/2026). Sem dois-pontos nem dígitos.
        if (! $identificado) {
            $identificado = preg_match('/Junto ao GDF\s+([\d.\/-]+)\s+[A-Z][A-Z .\'-]{0,59}\s+CIDADE:\s+CNPJ:\s+CF\/DF:\s+FINALIDADE:/', $t, $alvo) === 1;
        }
        if (! str_contains($t, 'GOVERNO DO DISTRITO FEDERAL') || ! str_contains($t, 'SUBSECRETARIA DA RECEITA')
            || ! str_contains($t, 'CERTIDAO NEGATIVA DE DEBITOS') || preg_match('/\bPOSITIVA\b/i', $t)
            || ! preg_match('/CERTIDAO\s+N[^:]*:\s*(\d{10,30})/i', $t, $codigo)
            || ! $identificado || Documento::normalizar($alvo[1]) !== $documento
            || ! str_contains($t, 'tributos de competencia do Distrito Federal, inclusive os relativos a Divida Ativa')
            || ! str_contains($t, 'Fica ressalvado o direito de a Fazenda Publica do Distrito Federal cobrar')
            || ! preg_match('/emitida via internet em (\d{2}\/\d{2}\/\d{4}) as (\d{2}:\d{2}:\d{2})/i', $t, $data)
            || ! preg_match('/Valida ate (\d{1,2}) de ([a-z]+) de (\d{4})/i', $t, $validade)) {
            return null;
        }
        $mes = array_search(strtolower($validade[2]), ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho',
            'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'], true);
        if ($mes === false || ! checkdate($mes + 1, (int) $validade[1], (int) $validade[3])) {
            return null;
        }
        try {
            $emissao = Carbon::createFromFormat('!d/m/Y H:i:s', $data[1].' '.$data[2], 'America/Sao_Paulo');
            $fim = sprintf('%04d-%02d-%02d', $validade[3], $mes + 1, $validade[1]);
            if ($emissao->format('d/m/Y H:i:s') !== $data[1].' '.$data[2] || $fim < $emissao->toDateString()) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        // Endereço e cidade também podem dizer "NAO CADASTRADO" mesmo sem a ressalva do CNPJ.
        $semInscricaoAtiva = str_contains($t, 'CNPJ nao cadastrado no Distrito Federal');

        return ['documento' => $documento, 'situacao' => 'NEGATIVA', 'situacao_origem' => 'NEGATIVA',
            'certidao_codigo' => $codigo[1], 'data_emissao' => $emissao->toDateString(), 'data_validade' => $fim,
            'validade_calculada' => false, 'sem_inscricao_ativa' => $semInscricaoAtiva,
            'identidade_pdf_conferida' => true, 'escopo' => 'tributos_distritais_inclusive_divida_ativa_finalidade_junto_gdf',
            'observacao_origem' => 'Finalidade: Junto ao GDF. '
                .($semInscricaoAtiva ? 'CNPJ não cadastrado no Distrito Federal. ' : '')
                .'Abrange tributos distritais inclusive dívida ativa, com ressalva de cobrança futura. Datas e número extraídos do PDF original.',
        ];
    }
}
