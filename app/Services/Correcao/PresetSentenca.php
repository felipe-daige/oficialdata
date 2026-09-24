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
     * MP 567 (Lei 12.703/2012): poupança passa a render 70% da SELIC quando ela for ≤ 8,5% a.a. A
     * série do BCB (SGS 196) só existe daqui em diante; antes, os juros eram 0,5% a.m. fixos.
     */
    public const POUPANCA_NOVA = '2012-05-04';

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
            'particular' => [
                [
                    'data_inicio' => null,
                    'indice' => $params['indice'] ?? 'igpm',
                    'juros_taxa_mensal' => 1.0,
                    'juros_composto' => false,
                    'juros_indice' => null,
                    'rotulo' => 'Índice da sentença + 1% a.m.',
                ],
                [
                    'data_inicio' => self::EC_113,
                    'indice' => 'selic',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => null,
                    'rotulo' => '09/12/2021 — EC 113: SELIC única',
                ],
            ],
            'fazenda' => [
                [
                    'data_inicio' => null,
                    'indice' => $params['indice'] ?? 'tr',
                    'juros_taxa_mensal' => 0.5,
                    'juros_composto' => false,
                    'juros_indice' => null,
                    'rotulo' => 'TR + 0,5% a.m. (poupança antiga, art. 1º-F da Lei 9.494/97)',
                ],
                [
                    'data_inicio' => self::POUPANCA_NOVA,
                    'indice' => $params['indice'] ?? 'tr',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => 'poupanca',
                    'rotulo' => '04/05/2012 — Lei 12.703: TR + juros da poupança',
                ],
                [
                    'data_inicio' => self::TEMA_810,
                    'indice' => 'ipcae',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => 'poupanca',
                    'rotulo' => '26/03/2015 — Tema 810: IPCA-E + poupança',
                ],
                [
                    'data_inicio' => self::EC_113,
                    'indice' => 'selic',
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                    'juros_indice' => null,
                    'rotulo' => '09/12/2021 — EC 113: SELIC única',
                ],
            ],
            default => throw new \InvalidArgumentException("Preset desconhecido: {$preset}"),
        };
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
