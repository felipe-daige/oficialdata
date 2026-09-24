<?php

namespace App\Services\Correcao;

/**
 * Presets de sentença: montam a timeline de fases do regime personalizado a
 * partir de "contra quem é a ação", com os marcos legais nas datas certas.
 * Fonte única dos marcos — o frontend só preenche o editor de fases a partir
 * daqui (template editável: quem calcula confere com a sentença e ajusta).
 */
class PresetSentenca
{
    /** EC 113/2021: SELIC única (correção + juros numa taxa só) a partir desta data. */
    public const EC_113 = '2021-12-09';

    /**
     * Início dos juros pela série da poupança do BCB (SGS 196, 1º dado em 06/2012). A MP 567 (Lei
     * 12.703) mudou a regra em 04/05/2012, mas a regra nova só difere com SELIC ≤ 8,5% a.a. — em
     * maio/2012 a SELIC era 9% e a poupança ainda rendia 0,5% a.m. Cortar aqui dá o mesmo número
     * e não pede à série um mês que ela não tem (o fator usa o mês ANTERIOR como base).
     */
    public const POUPANCA_SERIE = '2012-06-01';

    /** Lei 14.905/2024: IPCA + Taxa Legal como regra supletiva a partir desta data (art. 406 CC). */
    public const LEI_14905 = '2024-08-30';

    /** Tema 810 STF (RE 870.947): fim da TR como correção contra a Fazenda. */
    public const TEMA_810 = '2015-03-26';

    /**
     * Fases no formato do formulário (mesmo shape validado em `fases.*`).
     *
     * @param  array{indice?:string}  $params  índice da 1ª fase, quando a sentença fixar outro
     * @return array<int,array<string,mixed>>
     */
    public static function fases(string $preset, array $params = []): array
    {
        return match ($preset) {
            // Contra particular: a EC 113 é regra da FAZENDA e não entra aqui (ponto (b) da auditoria
            // de 2026-09-24). Até a Lei 14.905, índice da sentença + 1% a.m. (art. 406 CC + art. 161
            // §1º CTN); dali em diante IPCA + Taxa Legal.
            'particular' => [
                [
                    'data_inicio' => null,
                    'indice' => $params['indice'] ?? 'ipca',
                    'juros_taxa_mensal' => (float) ($params['juros_taxa_mensal'] ?? 1.0),
                    'juros_composto' => false,
                    'juros_indice' => null,
                    'rotulo' => CatalogoIndices::rotulo($params['indice'] ?? 'ipca').' + '.self::pct($params['juros_taxa_mensal'] ?? 1.0).' ao mês',
                ],
                [
                    'data_inicio' => self::LEI_14905,
                    'indice' => 'ipca',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => 'taxa_legal',
                    'rotulo' => 'a partir de 30/08/2024, IPCA (IBGE) + Taxa Legal (Lei 14.905)',
                ],
            ],
            'fazenda' => [
                [
                    'data_inicio' => null,
                    'indice' => $params['indice'] ?? 'tr',
                    'juros_taxa_mensal' => 0.5,
                    'juros_composto' => false,
                    'juros_indice' => null,
                    // Poupança antiga, art. 1º-F da Lei 9.494/97.
                    'rotulo' => 'TR + 0,5% ao mês',
                ],
                [
                    'data_inicio' => self::POUPANCA_SERIE,
                    'indice' => $params['indice'] ?? 'tr',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    // Só os juros da poupança: a TR já corrige esta fase (ponto (d) da auditoria).
                    'juros_indice' => 'poupanca_juros',
                    'rotulo' => 'a partir de 06/2012, TR + juros da poupança',
                ],
                [
                    'data_inicio' => self::TEMA_810,
                    'indice' => 'ipcae',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => 'poupanca_juros',
                    'rotulo' => 'a partir de 26/03/2015, IPCA-E (IBGE) + juros da poupança (Tema 810)',
                ],
                [
                    'data_inicio' => self::EC_113,
                    'indice' => 'selic',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => null,
                    'rotulo' => 'a partir de 09/12/2021, SELIC (EC 113)',
                ],
            ],
            default => throw new \InvalidArgumentException("Preset desconhecido: {$preset}"),
        };
    }

    /** Leitura das fases em uma frase — é o texto da etapa 5 do assistente. */
    public static function descricao(string $preset, array $params = []): string
    {
        return implode('; ', array_column(self::fases($preset, $params), 'rotulo')).'.';
    }

    private static function pct(float|int|string $taxa): string
    {
        return rtrim(rtrim(number_format((float) $taxa, 2, ',', ''), '0'), ',').'%';
    }

    /** @return array<string,array<int,array<string,mixed>>> mapa preset => fases */
    public static function todos(): array
    {
        return [
            'particular' => self::fases('particular'),
            'fazenda' => self::fases('fazenda'),
        ];
    }
}
