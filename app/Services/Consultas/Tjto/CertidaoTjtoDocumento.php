<?php

namespace App\Services\Consultas\Tjto;

use App\Services\Consultas\Dto\TjtoCertidaoResultadoV1;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;

/** Contrato de PDFs automáticos reais: docs/provedores/tjto/certidoes.md. */
final class CertidaoTjtoDocumento
{
    private const TITULOS = [
        'AÇÕES E EXECUÇÕES CÍVEIS' => 'civel',
        'AÇÕES E EXECUÇÕES CRIMINAIS' => 'criminal',
        'AÇÕES E EXECUÇÕES CÍVEIS, CRIMINAIS E JUSTIÇA MILITAR' => 'geral',
        'AÇÕES E EXECUÇÕES CÍVEIS E CRIMINAIS' => 'geral',
        'FALÊNCIA, RECUPERAÇÃO JUDICIAL E/OU RECUPERAÇÃO EXTRAJUDICIAL' => 'falencia',
        'AÇÕES DE EXECUÇÕES FISCAIS' => 'execucao_fiscal',
        'AÇÕES DE TUTELA E CURATELA' => 'tutela_curatela',
    ];

    public static function de(string $pdf): TjtoCertidaoResultadoV1
    {
        return self::texto(str_starts_with($pdf, '%PDF-') ? TextoPdf::identityH($pdf) : '');
    }

    public static function texto(string $texto): TjtoCertidaoResultadoV1
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $texto));
        $titulo = preg_match('/^([12])[ªa] INSTÂNCIA CERTIDÃO DE DISTRIBUIÇÃO (.+?) N\. ([a-f0-9]{8})\b/u', $t, $m);
        $tipo = $titulo ? (self::TITULOS[$m[2]] ?? null) : null;
        $corpo = preg_match('/CERTIFICAMOS, na forma da lei, que, consultando o sistema processual abaixo indicado, NÃO CONSTAM,.*?contra:\s*(.+?)\s+(CPF|CNPJ) n\.\s*([\d.\/-]+)/u', $t, $alvo);
        $emissao = preg_match('/Certidão emitida em: (\d{2}\/\d{2}\/\d{4}), às (\d{2}:\d{2}:\d{2}) \(data e hora de Brasília\)/u', $t, $data);
        $validade = preg_match('/Válida por (\d+) \(/u', $t, $dias);
        // O contrato positivo/com rol manual não foi capturado: não inferir pelo rol ou rodapé.
        $origem = str_contains($t, 'Tribunal de Justiça do Estado do Tocantins')
            && str_contains($t, 'Consulta pública realizada no sistema e-Proc');

        return new TjtoCertidaoResultadoV1(
            $corpo ? Documento::normalizar($alvo[3]) : null,
            $titulo ? (int) $m[1] : null,
            $tipo,
            $titulo ? $m[3] : null,
            $emissao ? $data[1].' '.$data[2] : null,
            $validade ? (int) $dias[1] : null,
            $tipo !== null && $corpo && $emissao && $origem && $validade ? 'NEGATIVA' : null,
        );
    }
}
