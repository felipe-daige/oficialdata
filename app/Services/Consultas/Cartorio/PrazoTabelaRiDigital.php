<?php

namespace App\Services\Consultas\Cartorio;

/**
 * Converte a coluna "Prazo de Resposta" da `ConsultaTaxas` em minutos ÚTEIS.
 *
 * O prazo é publicado POR TIPO E POR VIA DE BUSCA, na mesma linha em que já lemos o valor — medido
 * em Taquaritinga/SP 1º RI (2026-08-13), 49 linhas, duas unidades:
 *
 *   Matrícula - Inteiro Teor | Matrícula | 4 HORA(S) ÚTIL(EIS) | R$ 76,98
 *   Matrícula - Inteiro Teor | Endereço  | 5 DIA(S) ÚTIL(EIS)  | R$ 76,98
 *   Documento Arquivado      | Matrícula | 5 DIA(S) ÚTIL(EIS)  | R$ 76,98
 *
 * 🔴 Existe porque a tela prometia "4 horas úteis" FIXO para qualquer cartório e qualquer tipo. Os
 * 4 h valem para o inteiro teor pedido por matrícula em Taquaritinga; `Documento Arquivado` é 5
 * dias no mesmo cartório. Prometer 4 h num pedido de 5 dias faz o cliente pedir de novo no dia
 * seguinte achando que travou — e o segundo pedido é outro emolumento de R$ 76,98 não estornável.
 *
 * Desconhecido devolve `null` de propósito: quem chama cai no prazo publicado em config. Chutar
 * aqui seria prometer data de entrega a partir de texto que ninguém mediu.
 */
class PrazoTabelaRiDigital
{
    /**
     * @param  int  $minutosPorDiaUtil  quanto vale um "dia útil" no expediente da origem
     *                                  ({@see ExpedienteCartorio::minutosPorDiaUtil()})
     */
    public static function minutosUteis(?string $texto, int $minutosPorDiaUtil): ?int
    {
        $texto = trim((string) $texto);

        if ($texto === '' || preg_match('/(\d+)/', $texto, $m) !== 1) {
            return null;
        }

        $quantidade = (int) $m[1];

        if ($quantidade <= 0) {
            return null;
        }

        // Sem acento e em minúscula: a página escreve "ÚTIL(EIS)" e "DIA(S)" em caixa alta, mas o
        // que discrimina a unidade é só "hora"/"dia".
        $normalizado = strtr(mb_strtolower($texto), ['á' => 'a', 'ú' => 'u', 'í' => 'i', 'ó' => 'o', 'é' => 'e']);

        if (str_contains($normalizado, 'hora')) {
            return $quantidade * 60;
        }

        if (str_contains($normalizado, 'dia')) {
            return $quantidade * max(1, $minutosPorDiaUtil);
        }

        return null;
    }

    /**
     * A célula é um prazo? Serve para achar a coluna pelo CONTEÚDO, não pelo índice.
     *
     * 🔴 Medido: linhas sem a célula de prazo existem na mesma tabela
     * (`Convenção de Condomínio | Nº do Registro do Livro 3 | R$ 76,98`, `Ações Reipersecutórias`,
     * `Ônus Reais`). Lendo a 3ª coluna às cegas, essas linhas devolveriam o VALOR como prazo.
     */
    public static function ehPrazo(string $celula): bool
    {
        return preg_match('/\d+\s*(hora|dia)/iu', $celula) === 1;
    }
}
