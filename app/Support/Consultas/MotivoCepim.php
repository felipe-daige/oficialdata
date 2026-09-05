<?php

namespace App\Support\Consultas;

use App\Support\TextoOficial;

/**
 * Motivo do impedimento no CEPIM (Portal da Transparência/CGU), em português de gente.
 *
 * ## Por que é tabela e não algoritmo
 *
 * O campo é um **vocabulário fechado truncado em ~45 caracteres** por um cadastro de largura fixa.
 * Medido em 2026-09-04 sobre **600 registros** da API oficial (40 páginas, sem filtro de alvo):
 * **21 valores distintos**, com a cauda já achatada em ocorrência única. Não é texto livre.
 *
 * Por ser enumeração, a tabela é EXATA — não é chute de acento. E resolve o que algoritmo nenhum
 * resolveria, porque a informação foi cortada na origem e só o vocabulário a devolve:
 *
 *   IRREGULARIDADE NA EXECUCAO FIS. E FINANCEIRA   → ... física e financeira
 *   DESCUMPRIMENTO DE CLAUSULA/CONDICAO DO INSTR.  → ... do instrumento
 *   UTILIZOU OS RECURSOS EM DESACORDO C/PROG TRAB  → ... com o programa de trabalho
 *
 * ## A regra do desconhecido
 *
 * Motivo fora do mapa NÃO é inventado: cai no {@see TextoOficial::sentenca()}, que só arruma caixa
 * e acento de dicionário. Quem vir um motivo estranho na tela está vendo o que a CGU mandou — e o
 * caminho de deixá-lo bonito é medir de novo e acrescentar a linha aqui. Mesma regra do
 * {@see \App\Support\Parentesco}.
 *
 * A contagem entre colchetes é a frequência na amostra de 600 — serve para saber o que dói primeiro
 * quando a CGU mudar o vocabulário.
 */
final class MotivoCepim
{
    /**
     * Chave = valor CRU da CGU, exatamente como vem no campo `motivo`.
     *
     * @var array<string, string>
     */
    private const MAPA = [
        // [143]
        'INSTAURACAO DE TOMADA DE CONTAS ESPECIAL' => 'Instauração de tomada de contas especial',
        // [105]
        'NAO APRESENTACAO DA PRESTACAO DE CONTAS' => 'Não apresentação da prestação de contas',
        // [76] — único que a origem já manda acentuado.
        'MOTIVO NÃO ESPECIFICADO' => 'Motivo não especificado',
        // [70]
        'NAO APRESENTACAO DE DOCUMENTACAO COMPLEMENTAR' => 'Não apresentação de documentação complementar',
        // [56]
        'IRREGULARIDADE NA EXECUCAO FINANCEIRA' => 'Irregularidade na execução financeira',
        // [30] — `FIS.` é truncamento de `FÍSICA`.
        'IRREGULARIDADE NA EXECUCAO FIS. E FINANCEIRA' => 'Irregularidade na execução física e financeira',
        // [25]
        'ATRASO NA ENTREGA DA PRESTACAO DE CONTAS' => 'Atraso na entrega da prestação de contas',
        // [22]
        'NAO EXECUTOU TOTALMENTE O OBJETO PACTUADO' => 'Não executou totalmente o objeto pactuado',
        // [21]
        'INSCRICAO POR DECISAO DO T.C.U.' => 'Inscrição por decisão do TCU',
        // [14]
        'TEVE A PRESTACAO DE CONTAS IMPUGNADA' => 'Teve a prestação de contas impugnada',
        // [10] — `INSTR.` é truncamento de `INSTRUMENTO`.
        'DESCUMPRIMENTO DE CLAUSULA/CONDICAO DO INSTR.' => 'Descumprimento de cláusula ou condição do instrumento',
        // [8]
        'IRREGULARIDADE NA EXECUCAO FISICA DO OBJETO' => 'Irregularidade na execução física do objeto',
        // [6]
        'ATRASO NA DEVOLUCAO DE RECURSOS' => 'Atraso na devolução de recursos',
        // [3]
        'NAO APRESENTOU O RELATORIO FISICO-FINANCEIRO' => 'Não apresentou o relatório físico-financeiro',
        // [2]
        'DESCUMPRIMENTO DE PRECEITOS DA LEI NR.8666/93' => 'Descumprimento de preceitos da Lei 8.666/93',
        // [2]
        'NAO CUMPRIU COM OS RECURSOS DA CONTRAPARTIDA' => 'Não cumpriu com os recursos da contrapartida',
        // [2] — `C/PROG TRAB` é truncamento de `COM O PROGRAMA DE TRABALHO`.
        'UTILIZOU OS RECURSOS EM DESACORDO C/PROG TRAB' => 'Utilizou os recursos em desacordo com o programa de trabalho',
        // [2]
        'DESVIOU A FINALIDADE DO OBJETO' => 'Desviou a finalidade do objeto',
        // [1]
        'APRESENTOU DOCUMENTACAO COMPLEMENTAR' => 'Apresentou documentação complementar',
        // [1]
        'NAO EXECUTOU PARCIALMENTE O OBJETO PACTUADO' => 'Não executou parcialmente o objeto pactuado',
        // [1]
        'PENDENTE DE CLASSIFICACAO DE MOTIVO' => 'Pendente de classificação de motivo',
    ];

    /** Quantos motivos a tabela cobre — lido pelo teste que trava a medição de 2026-09-04. */
    public static function total(): int
    {
        return count(self::MAPA);
    }

    public static function rotulo(?string $bruto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $bruto) ?? '');

        if ($texto === '') {
            return null;
        }

        return self::MAPA[mb_strtoupper($texto)] ?? TextoOficial::sentenca($texto);
    }
}
