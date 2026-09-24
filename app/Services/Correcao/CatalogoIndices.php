<?php

namespace App\Services\Correcao;

/**
 * Fonte única do que cada índice É e de onde vem o número — o que a tela, a memória de cálculo,
 * o PDF e o Excel mostram ao usuário. Os slugs espelham o `RepositorioIndices`.
 *
 * `fonte` = quem calcula e publica o índice (é o que se cita na petição). `obtido` = de onde o
 * sistema baixa a série, que nem sempre é a fonte (o IPEADATA republica séries de IBGE, FGV e BCB).
 */
final class CatalogoIndices
{
    private const INDICES = [
        'ipca' => ['sigla' => 'IPCA', 'fonte' => 'IBGE',
            'nome' => 'Índice Nacional de Preços ao Consumidor Amplo',
            'obtido' => 'SIDRA/IBGE, tabela 1737 (número-índice, base dez/1993 = 100)'],
        'ipcae' => ['sigla' => 'IPCA-E', 'fonte' => 'IBGE',
            'nome' => 'Índice Nacional de Preços ao Consumidor Amplo Especial (IPCA-15)',
            'obtido' => 'IPEADATA, série PRECOS12_IPCA15G12'],
        'inpc' => ['sigla' => 'INPC', 'fonte' => 'IBGE',
            'nome' => 'Índice Nacional de Preços ao Consumidor',
            'obtido' => 'IPEADATA, série PRECOS12_INPC12'],
        'igpm' => ['sigla' => 'IGP-M', 'fonte' => 'FGV',
            'nome' => 'Índice Geral de Preços do Mercado (FGV/IBRE)',
            'obtido' => 'IPEADATA, série IGP12_IGPM12'],
        'igpdi' => ['sigla' => 'IGP-DI', 'fonte' => 'FGV',
            'nome' => 'Índice Geral de Preços – Disponibilidade Interna (FGV/IBRE)',
            'obtido' => 'IPEADATA, série IGP12_IGPDI12'],
        'inccdi' => ['sigla' => 'INCC-DI', 'fonte' => 'FGV',
            'nome' => 'Índice Nacional de Custo da Construção (FGV/IBRE)',
            'obtido' => 'IPEADATA, série IGP12_INCC12'],
        'selic' => ['sigla' => 'SELIC', 'fonte' => 'BCB',
            'nome' => 'Taxa referencial do Sistema Especial de Liquidação e de Custódia',
            'obtido' => 'IPEADATA, série BM12_TJOVER12'],
        'poupanca' => ['sigla' => 'Poupança', 'fonte' => 'BCB',
            'nome' => 'Rendimento da caderneta de poupança',
            'obtido' => 'Banco Central, SGS série 196'],
        'tr' => ['sigla' => 'TR', 'fonte' => 'BCB',
            'nome' => 'Taxa Referencial',
            'obtido' => 'Banco Central, SGS série 7811 (TR do 1º dia do mês)'],
        'cdi' => ['sigla' => 'CDI', 'fonte' => 'B3',
            'nome' => 'Certificado de Depósito Interbancário',
            'obtido' => 'Banco Central, SGS série 4391'],
        'tjlp' => ['sigla' => 'TJLP', 'fonte' => 'BCB',
            'nome' => 'Taxa de Juros de Longo Prazo',
            'obtido' => 'Banco Central, SGS série 7828'],
        'taxa_legal' => ['sigla' => 'Taxa Legal', 'fonte' => 'BCB',
            'nome' => 'Taxa legal do art. 406, §1º, do Código Civil (Lei 14.905/2024; metodologia da Res. CMN 5.171/2024)',
            'obtido' => 'Banco Central, SGS série 29543'],
    ];

    /** @return array<string,array{sigla:string,fonte:string,nome:string,obtido:string}> */
    public static function todos(): array
    {
        return self::INDICES;
    }

    /** "IPCA (IBGE)" — sigla + quem publica. Slug desconhecido volta em caixa alta. */
    public static function rotulo(string $slug): string
    {
        $i = self::INDICES[$slug] ?? null;

        return $i ? "{$i['sigla']} ({$i['fonte']})" : strtoupper($slug);
    }

    /** Linha de citação para a memória de cálculo. */
    public static function citacao(string $slug): string
    {
        $i = self::INDICES[$slug];

        $por = ['IBGE' => 'pelo IBGE', 'FGV' => 'pela FGV', 'BCB' => 'pelo Banco Central', 'B3' => 'pela B3'][$i['fonte']];
        // Concorda com o NOME por extenso: "Taxa Referencial…, publicada"; "Índice…, publicado".
        $publicado = str_starts_with($i['nome'], 'Taxa') ? 'publicada' : 'publicado';

        return "{$i['sigla']} — {$i['nome']}, {$publicado} {$por}. Série obtida em {$i['obtido']}.";
    }

    /**
     * Slugs cujos índices aparecem nos rótulos da memória, na ordem do catálogo. A sigla casa
     * como palavra inteira, e hífen conta como parte dela: "IPCA-E" não cita o IPCA.
     *
     * @param  array<int,string|null>  $rotulos
     * @return array<int,string>
     */
    public static function citadosEm(array $rotulos): array
    {
        $texto = implode(' | ', array_filter($rotulos));

        return array_values(array_filter(
            array_keys(self::INDICES),
            fn ($slug) => preg_match('/(?<![\w-])'.preg_quote(self::INDICES[$slug]['sigla'], '/').'(?![\w-])/u', $texto) === 1,
        ));
    }
}
