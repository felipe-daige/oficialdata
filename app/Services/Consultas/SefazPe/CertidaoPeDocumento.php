<?php

namespace App\Services\Consultas\SefazPe;

use App\Support\Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Só a negativa de dívida ativa não inscrito medida em01/11/2026; não equivale à GCC. */
class CertidaoPeDocumento
{
    public static function deTexto(string $texto, string $documento): ?array
    {
        $texto = preg_replace('/\s+/u', ' ', Str::ascii($texto)) ?? '';
        if (! preg_match('/CERTIDAO NEGATIVA DE DEBITOS FISCAIS/i', $texto)
            || ! preg_match('/Numero:\s*(\d{4}\.\d{12}-\d{2})\b/i', $texto, $numero)
            || ! preg_match('/CNPJ:\s*([\d.\/-]+)/i', $texto, $alvo)
            || Documento::normalizar($alvo[1]) !== $documento
            // iText/RReport escreve datas em outro stream: o leitor interno as devolve
            // antes do label de emissão e depois da frase ARE; poppler preserva o layout.
            || ! preg_match('/(?|Data de Emissao:\s*(\d{2}\/\d{2}\/\d{4})|(\d{2}\/\d{2}\/\d{4})\s*Data de Emissao:)/i', $texto, $emissao)
            || ! preg_match('/(?|Certidao e valida ate\s*(\d{2}\/\d{2}\/\d{4})|Certidao e valida ate\s*,\s*devendo ser confirmada a sua autenticidade atraves do servico "ARE\s+VIRTUAL" do Site www\.sefaz\.pe\.gov\.br\.\s*(\d{2}\/\d{2}\/\d{4}))/i', $texto, $validade)
            || ! preg_match('/nao possui debitos em situacao irregular inscritos na Divida Ativa do Estado de Pernambuco/i', $texto)
            || ! preg_match('/nao pertence a contribuinte com inscricao ativa/i', $texto)
            || ! preg_match('/Invalida para Licitacao Publica/i', $texto)
            || ! str_contains($texto, 'Certidao de Regularidade Fiscal')) {
            return null;
        }

        try {
            $data = Carbon::createFromFormat('!d/m/Y', $emissao[1], 'America/Sao_Paulo');
            $fim = Carbon::createFromFormat('!d/m/Y', $validade[1], 'America/Sao_Paulo');
            if ($data->format('d/m/Y') !== $emissao[1] || $fim->format('d/m/Y') !== $validade[1]
                || $fim->lt($data) || ! str_starts_with($numero[1], $data->format('Y').'.')) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return [
            'documento' => $documento,
            'situacao' => 'NEGATIVA',
            'certidao_codigo' => $numero[1],
            'data_emissao' => $data->toDateString(),
            'data_validade' => $fim->toDateString(),
            'escopo' => 'divida_ativa',
            'invalida_licitacao' => true,
            'sem_inscricao_ativa' => true,
            'observacao_origem' => 'Inválida para Licitação Pública. Para licitação, o documento indicado pela origem é a Certidão de Regularidade Fiscal. O alvo não tem inscrição ativa no cadastro estadual. A certidão não compreende débitos com exigibilidade suspensa e não impede cobrança futura.',
        ];
    }
}
