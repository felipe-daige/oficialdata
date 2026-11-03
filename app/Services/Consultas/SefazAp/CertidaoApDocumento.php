<?php

namespace App\Services\Consultas\SefazAp;

use App\Support\Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Somente o desfecho medido. Desconhecido/restritivo nunca é classificado como débito. */
class CertidaoApDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $texto = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/CERTIDAO NEGATIVA DE DEBITOS RELATIVOS AOS TRIBUTOS ESTADUAIS E DE DIVIDA ATIVA DO ESTADO/i', $texto)
            || ! preg_match('/CNPJ\s*\/\s*CPF\s*:\s*([\d.\/-]+)/i', $texto, $alvo)
            || Documento::normalizar($alvo[1]) !== $documento
            || ! preg_match('/Codigo de controle da certidao\s*:\s*([A-F0-9]{4}(?:\.[A-F0-9]{4}){3})\b/i', $texto, $controle)
            || ! preg_match('/Emitida\s+a\s+(\d{2}:\d{2}:\d{2})\s+do dia\s+(\d{2}\/\d{2}\/\d{4})/i', $texto, $emissao)
            || ! preg_match('/valida por\s+(\d+)\s*(?:\([^)]*\))?\s*dias/i', $texto, $validade)) {
            return null;
        }

        try {
            $data = Carbon::createFromFormat('!d/m/Y H:i:s', $emissao[2].' '.$emissao[1], 'America/Sao_Paulo');
            if ($data->format('d/m/Y H:i:s') !== $emissao[2].' '.$emissao[1] || (int) $validade[1] < 1) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        $observacoes = [];
        if (stripos($texto, 'Invalida para licitacao') !== false) {
            $observacoes[] = 'O documento contém ressalva sobre uso em licitação e requerente localizado no Amapá; confira o original.';
        }
        if (stripos($texto, 'apresentacao conjunta do cartao de inscricao') !== false) {
            $observacoes[] = 'A validade exige apresentação conjunta do cartão de inscrição no CPF ou CNPJ da Receita Federal.';
        }

        return [
            'documento' => $documento,
            'situacao' => 'NEGATIVA',
            // O documento traz código de controle, não um número separado de certidão.
            'certidao_codigo' => strtoupper($controle[1]),
            'autenticacao' => strtoupper($controle[1]),
            'data_emissao' => $data->toDateString(),
            'data_validade' => $data->copy()->addDays((int) $validade[1])->toDateString(),
            'validade_calculada' => true,
            'situacao_origem' => 'NEGATIVA',
            'escopo' => 'tributos_estaduais_e_divida_ativa_sefaz_pge_sate',
            'validade_dias' => (int) $validade[1],
            'observacao_origem' => implode(' ', $observacoes) ?: null,
        ];
    }
}
