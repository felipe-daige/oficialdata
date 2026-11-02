<?php

namespace App\Services\Consultas\SefazPb;

use App\Support\Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Contrato REGULAR sem inscrição ativa medido em02/11; não herdar escopo de AP. */
class CertidaoPbDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $t = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! str_contains($t, 'GOVERNO DO ESTADO DA PARAIBA')
            || ! str_contains($t, 'SECRETARIA DE ESTADO DA FAZENDA')
            || ! preg_match('/CODIGO:\s*([A-F0-9]{4}(?:\.[A-F0-9]{4}){3})\b/i', $t, $codigo)
            || ! preg_match('/CNPJ\/CPF:\s*([\d.\/-]+)/i', $t, $alvo)
            || Documento::normalizar($alvo[1]) !== $documento
            || ! preg_match('/Emitida no dia\s*(\d{2}\/\d{2}\/\d{4})\s*as\s*(\d{2}:\d{2}:\d{2})/i', $t, $data)
            || ! preg_match('/esta em situacao REGULAR perante a Fazenda Publica Estadual/i', $t)
            || preg_match('/\b(?:IRREGULAR|POSITIVA|NEGATIVA COM EFEITO)\b/i', $t)
            || ! str_contains($t, 'debitos fiscais administrativos definitivamente constituidos e inscritos em Divida Ativa')
            || ! str_contains($t, 'nao pertence a contribuinte com inscricao ativa')
            || ! str_contains($t, 'nao compreende debitos cuja exigibilidade esteja suspensa')
            || ! preg_match('/valida por 60\s*\(sessenta\) dias/i', $t)
            || ! str_contains($t, 'Invalida para licitacao')
            || ! str_contains($t, 'se o requerente supracitado estiver localizado no estado da Paraiba')
            || ! str_contains($t, 'regioes metropolitanas no estado da Paraiba')
            || ! str_contains($t, 'apresentacao conjunta do cartao de inscricao no CPF ou no CNPJ')) {
            return null;
        }

        try {
            $emissao = Carbon::createFromFormat('!d/m/Y H:i:s', $data[1].' '.$data[2], 'America/Sao_Paulo');
            if ($emissao->format('d/m/Y H:i:s') !== $data[1].' '.$data[2]) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return ['documento' => $documento, 'situacao' => 'NEGATIVA', 'situacao_origem' => 'REGULAR',
            'certidao_codigo' => strtoupper($codigo[1]), 'autenticacao' => strtoupper($codigo[1]),
            'data_emissao' => $emissao->toDateString(), 'data_validade' => $emissao->copy()->addDays(60)->toDateString(),
            'validade_calculada' => true, 'prazo_validade_dias' => 60, 'sem_inscricao_ativa' => true,
            'escopo' => 'debitos_fiscais_administrativos_definitivos_e_divida_ativa',
            'observacao_origem' => 'A origem declara situação REGULAR e ausência de inscrição ativa. Não compreende débitos com exigibilidade suspensa e não impede cobrança futura. Contém restrição de licitação para requerente localizado na Paraíba, nos fornecimentos/serviços descritos no original, com ressalva para transporte metropolitano urbano. Válida com apresentação conjunta do cartão CPF/CNPJ da Receita Federal.',
        ];
    }
}
