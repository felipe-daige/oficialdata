<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;

/**
 * A planilha da busca processual nacional, do mesmo resultado que a tela mostra. O PDF é o Resultado
 * da consulta ({@see \App\Support\Pdf\Resultado}), com o mapa das UFs na página 1.
 */
class RelatorioBuscaNacional
{
    public function __construct(private readonly ResultadoBuscaNacional $resultado) {}

    /**
     * Na ordem dos tribunais da tela; dentro de cada um, do ano mais novo ao mais antigo.
     *
     * @param  array<string, mixed>  $r
     * @return list<array<string, mixed>>
     */
    public function ordenados(array $r): array
    {
        $ordem = array_flip(array_column($r['tribunais'], 'sigla'));
        $processos = $r['processos'];
        usort($processos, fn (array $a, array $b) => ($ordem[$a['sigla']] <=> $ordem[$b['sigla']])
            ?: ($b['ano'] <=> $a['ano']) ?: strcmp((string) $a['numero'], (string) $b['numero']));

        return $processos;
    }

    /** @return array{0: list<string>, 1: list<list<string>>} colunas e linhas da planilha, todos os processos */
    public function planilha(ConsultaLote $lote): array
    {
        $r = $this->resultado->montar($lote);
        $tribunais = array_column($r['tribunais'], null, 'sigla');

        return [
            ['Processo', 'Tribunal', 'Justiça', 'UF', 'Ano', 'Classe', 'Assunto', 'Vara ou órgão', 'Distribuição', 'No BNDT'],
            array_map(fn (array $p) => [
                (string) ($p['numero'] ?? ''), $p['sigla'], ResultadoBuscaNacional::ESFERAS[$tribunais[$p['sigla']]['esfera']] ?? '',
                (string) ($tribunais[$p['sigla']]['uf'] ?? ''), (string) ($p['ano'] ?? ''), (string) $p['classe'], (string) $p['assunto'],
                (string) $p['orgao'], (string) $p['distribuicao'], $p['bndt'] ? 'sim' : '',
            ], $this->ordenados($r)),
        ];
    }
}
