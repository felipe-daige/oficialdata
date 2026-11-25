<?php

namespace App\Support\Monitoramento;

/**
 * Nome legível de um segmento `J.TR` do número CNJ (`NNNNNNN-DD.AAAA.J.TR.OOOO`).
 *
 * Existe porque o `TribunalRouter` fala em segmentos (`8.26`) e a tela precisa falar em tribunais
 * (`TJSP · São Paulo`). Antes esse mapa morava dentro do blade da cobertura — dado em view, que
 * nenhum outro consumidor conseguia reaproveitar e nenhum teste alcançava.
 *
 * ## Por que o mapa não é o CNJ inteiro
 *
 * Ele cobre o que a cobertura pode ALCANÇAR: os tribunais com endpoint no catálogo InfoSimples,
 * mais aqueles cujo código se deriva sem ambiguidade do próprio nome.
 *
 * - **Justiça do Trabalho e Federal:** completas. O `TR` é o número da região (TRT2 → `5.02`,
 *   TRF3 → `4.03`), então não há o que errar. Estão aqui inclusive os que faltam no catálogo
 *   (TRT3, TRT23, TRF4) — nomear é independente de atender, e a lacuna pode fechar.
 * - **Justiça Estadual:** os 27, completos desde 2026-09-01. Até então só os 7 com endpoint no
 *   catálogo estavam aqui, porque o `TR` estadual segue uma ordem tabelada pelo CNJ que **não é
 *   estritamente alfabética** (`8.25` é SE e `8.26` é SP) e preencher de memória poria um nome de
 *   estado ERRADO justamente na página cujo propósito é ser honesta.
 *
 *   🔴 **As 20 linhas novas não foram lembradas, foram MEDIDAS.** O DJEN (`comunicaapi.pje.jus.br`)
 *   devolve `siglaTribunal` ao lado do número CNJ da comunicação, então o par sigla↔`J.TR` sai por
 *   leitura de dado real: 5 comunicações por tribunal, na mesma data, todas concordando entre si
 *   (`distintos=1` em 20 de 20) e nenhuma colidindo com as 7 linhas que já existiam — incluindo o
 *   `8.25`=SE que o parágrafo acima citava como armadilha. Repetir a medição é uma requisição
 *   gratuita por tribunal.
 *
 *   Segmento fora do mapa continua degradando para rótulo neutro: falha visível e inofensiva.
 *
 * Tribunal novo implementado → acrescentar a linha aqui no mesmo commit da `Fonte`.
 */
class TribunalCnj
{
    /**
     * `J.TR` => [sigla, jurisdição].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const MAPA = [
        // Justiça Estadual (J=8) — os 27, DERIVADOS DE EVIDÊNCIA em 2026-09-01. Ver docblock.
        '8.01' => ['TJAC', 'Acre'],
        '8.02' => ['TJAL', 'Alagoas'],
        '8.03' => ['TJAP', 'Amapá'],
        '8.04' => ['TJAM', 'Amazonas'],
        '8.05' => ['TJBA', 'Bahia'],
        '8.06' => ['TJCE', 'Ceará'],
        '8.07' => ['TJDFT', 'Distrito Federal e Territórios'],
        '8.08' => ['TJES', 'Espírito Santo'],
        '8.09' => ['TJGO', 'Goiás'],
        '8.10' => ['TJMA', 'Maranhão'],
        '8.11' => ['TJMT', 'Mato Grosso'],
        '8.12' => ['TJMS', 'Mato Grosso do Sul'],
        '8.13' => ['TJMG', 'Minas Gerais'],
        '8.14' => ['TJPA', 'Pará'],
        '8.15' => ['TJPB', 'Paraíba'],
        '8.16' => ['TJPR', 'Paraná'],
        '8.17' => ['TJPE', 'Pernambuco'],
        '8.18' => ['TJPI', 'Piauí'],
        '8.19' => ['TJRJ', 'Rio de Janeiro'],
        '8.20' => ['TJRN', 'Rio Grande do Norte'],
        '8.21' => ['TJRS', 'Rio Grande do Sul'],
        '8.22' => ['TJRO', 'Rondônia'],
        '8.23' => ['TJRR', 'Roraima'],
        '8.24' => ['TJSC', 'Santa Catarina'],
        '8.25' => ['TJSE', 'Sergipe'],
        '8.26' => ['TJSP', 'São Paulo'],
        '8.27' => ['TJTO', 'Tocantins'],

        // Justiça Federal (J=4) — TR = número da região. TRF4 não tem endpoint no catálogo.
        '4.01' => ['TRF1', 'Federal: 1ª Região'],
        '4.02' => ['TRF2', 'Federal: RJ e ES'],
        '4.03' => ['TRF3', 'Federal: SP e MS'],
        '4.04' => ['TRF4', 'Federal: RS, SC e PR'],
        '4.05' => ['TRF5', 'Federal: 5ª Região (Nordeste)'],
        '4.06' => ['TRF6', 'Federal: MG'],

        // Justiça do Trabalho (J=5) — TR = número da região. TRT3 e TRT23 não têm endpoint.
        '5.01' => ['TRT1', 'Trabalho: Rio de Janeiro'],
        '5.02' => ['TRT2', 'Trabalho: São Paulo (capital e Grande SP)'],
        '5.03' => ['TRT3', 'Trabalho: Minas Gerais'],
        '5.04' => ['TRT4', 'Trabalho: Rio Grande do Sul'],
        '5.05' => ['TRT5', 'Trabalho: Bahia'],
        '5.06' => ['TRT6', 'Trabalho: Pernambuco'],
        '5.07' => ['TRT7', 'Trabalho: Ceará'],
        '5.08' => ['TRT8', 'Trabalho: Pará e Amapá'],
        '5.09' => ['TRT9', 'Trabalho: Paraná'],
        '5.10' => ['TRT10', 'Trabalho: Distrito Federal e Tocantins'],
        '5.11' => ['TRT11', 'Trabalho: Amazonas e Roraima'],
        '5.12' => ['TRT12', 'Trabalho: Santa Catarina'],
        '5.13' => ['TRT13', 'Trabalho: Paraíba'],
        '5.14' => ['TRT14', 'Trabalho: Rondônia e Acre'],
        '5.15' => ['TRT15', 'Trabalho: interior de São Paulo (Campinas)'],
        '5.16' => ['TRT16', 'Trabalho: Maranhão'],
        '5.17' => ['TRT17', 'Trabalho: Espírito Santo'],
        '5.18' => ['TRT18', 'Trabalho: Goiás'],
        '5.19' => ['TRT19', 'Trabalho: Alagoas'],
        '5.20' => ['TRT20', 'Trabalho: Sergipe'],
        '5.21' => ['TRT21', 'Trabalho: Rio Grande do Norte'],
        '5.22' => ['TRT22', 'Trabalho: Piauí'],
        '5.23' => ['TRT23', 'Trabalho: Mato Grosso'],
        '5.24' => ['TRT24', 'Trabalho: Mato Grosso do Sul'],

        // Superior Tribunal de Justiça (J=3, TR=00). Entrou na busca nacional pelo PDPJ em 18/11/2026
        // sem esta linha, e a resposta da API dizia `"tribunal": "3.00"` (corrigido em 20/11/2026).
        // Sem UF: tribunal nacional, não pinta o mapa de cobertura.
        '3.00' => ['STJ', 'Superior Tribunal de Justiça'],

        // Justiça Eleitoral (J=6) — só o TSE. Os TREs têm o mesmo problema de ordem dos estaduais
        // e nenhum endpoint no catálogo.
        '6.00' => ['TSE', 'Eleitoral: Tribunal Superior'],

        // Justiça Militar estadual (J=9): só os três estados com TJM próprio. O `TR` é o mesmo da
        // Justiça Estadual — MEDIDO em 21/11/2026 pelo PDPJ: 100/100 números `9.26` no TJMSP, com
        // tramitação `TJMSP` (idem `9.13` TJMMG e `9.21` TJMRS). docs/provedores/cnj/smokes.md.
        '9.13' => ['TJMMG', 'Militar: Minas Gerais'],
        '9.21' => ['TJMRS', 'Militar: Rio Grande do Sul'],
        '9.26' => ['TJMSP', 'Militar: São Paulo'],
    ];

    /** Sigla do tribunal, ou o próprio segmento quando não catalogado. */
    public static function sigla(string $segmento): string
    {
        return self::MAPA[$segmento][0] ?? $segmento;
    }

    /** Siglas do mesmo mapa usado para resolver o índice DataJud de um número. */
    public static function siglas(): array
    {
        return array_values(array_unique(array_column(self::MAPA, 0)));
    }

    /** Jurisdição do tribunal, ou rótulo neutro quando não catalogado. */
    public static function descricao(string $segmento): string
    {
        return self::MAPA[$segmento][1] ?? 'Tribunal não catalogado';
    }

    /**
     * Rótulo das instâncias atendidas — `[1, 2]` vira `1ª e 2ª instância`.
     *
     * A tela precisa disso porque a cobertura é contada por TRIBUNAL, mas o que se vende é a
     * CHAMADA: no TJSP, 1º e 2º grau são acervos separados, dois endpoints e duas cobranças.
     * Mostrar só "1 tribunal" faz a oferta parecer metade do que é.
     *
     * @param  list<int>  $graus
     */
    public static function instancias(array $graus): string
    {
        $graus = array_values(array_unique(array_map('intval', $graus)));
        sort($graus);

        if ($graus === []) {
            return '';
        }

        $rotulos = array_map(fn (int $g) => $g.'ª', $graus);
        $ultimo = array_pop($rotulos);

        return ($rotulos === [] ? $ultimo : implode(', ', $rotulos).' e '.$ultimo).' instância';
    }

    /**
     * Composição das regiões federais vigente desde a instalação do TRF6 (2022): MG saiu do TRF1.
     *
     * @var array<string, list<string>>
     */
    private const REGIOES_FEDERAIS = [
        '4.01' => ['AC', 'AM', 'AP', 'BA', 'DF', 'GO', 'MA', 'MT', 'PA', 'PI', 'RO', 'RR', 'TO'],
        '4.02' => ['ES', 'RJ'],
        '4.03' => ['MS', 'SP'],
        '4.04' => ['PR', 'RS', 'SC'],
        '4.05' => ['AL', 'CE', 'PB', 'PE', 'RN', 'SE'],
        '4.06' => ['MG'],
    ];

    /**
     * UFs alcançadas pela jurisdição do tribunal — o mapa da cobertura pinta por estado.
     *
     * Estadual: a UF da própria sigla (TJDFT → DF); militar estadual idem (TJMSP → SP). Federal: a
     * região inteira. Trabalho e Eleitoral
     * voltam vazios: a vigilância, único consumidor, só busca por documento em TJ e TRF.
     *
     * @return list<string>
     */
    public static function ufs(string $segmento): array
    {
        if (str_starts_with($segmento, '8.')) {
            $sigla = self::MAPA[$segmento][0] ?? null;

            return $sigla === null ? [] : [$sigla === 'TJDFT' ? 'DF' : substr($sigla, 2)];
        }
        if (str_starts_with($segmento, '9.')) {
            $sigla = self::MAPA[$segmento][0] ?? null;

            return $sigla === null ? [] : [substr($sigla, 3)];
        }

        return self::REGIOES_FEDERAIS[$segmento] ?? [];
    }
}
