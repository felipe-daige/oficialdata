<?php

namespace App\Support\Onr;

/**
 * Retrato da tabela PÚBLICA de valores do registro de imóveis (`ConsultaTaxas` do RI Digital), para
 * os produtos que ainda não vendemos. Medido sem login e sem custo, um cartório por estado.
 *
 * 🔴 É amostra, não cobertura: um cartório por UF (o 1º da lista na capital; fora dela quando a capital não
 * oferece o serviço, ver `amostra`). Emolumento do cartório, sem taxa nossa. Não serve para cobrar:
 * quem for vender cota o cartório do pedido. `0,00` na origem é valor desconhecido, nunca grátis.
 *
 * Método e leitura: docs/provedores/onr/produtos-novos.md.
 */
final class TabelaPublicaOnr
{
    public const MEDIDO_EM = '30/11/2026';

    /** O cartório informa o valor depois do pedido, em até 24 horas do expediente. */
    private const CALCULO = 'calculo';

    /** O tipo existe na tabela, mas o cartório da amostra não oferece. */
    private const INATIVO = 'inativo';

    /** A tabela trouxe 0,00. */
    private const SEM_VALOR = 'sem_valor';

    /**
     * UF ausente da lista = o serviço não aparece na tabela para aquele estado ou cartório.
     *
     * @var array<string, array{prazo: string|null, amostra: array<string, string>, ufs: array<string, float|string>}>
     */
    private const SERVICOS = [
        'pesquisa_qualificada' => [
            'prazo' => null,
            'amostra' => ['MA' => 'Paço do Lumiar', 'RN' => 'Acari'],
            'ufs' => [
                'AC' => 9.60,
                'AL' => 45.29,
                'AM' => 51.34,
                'AP' => 36.60,
                'BA' => 39.58,
                'CE' => 12.75,
                'DF' => 12.90,
                'ES' => 8.42,
                'GO' => 28.81,
                'MA' => self::SEM_VALOR,
                'MG' => 14.16,
                'MS' => 17.47,
                'MT' => 24.98,
                'PA' => 17.83,
                'PB' => 47.81,
                'PE' => 6.24,
                'PI' => 31.50,
                'PR' => 15.84,
                'RJ' => 52.18,
                'RN' => 19.48,
                'RO' => 12.45,
                'RR' => 10.96,
                'RS' => 29.02,
                'SC' => 11.73,
                'SE' => 24.43,
                'SP' => 7.62,
                'TO' => 17.58,
            ],
        ],
        'monitor_registral' => [
            'prazo' => null,
            'amostra' => ['AC' => 'Assis Brasil', 'AM' => 'Itacoatiara', 'BA' => 'Brumado', 'CE' => 'Catarina', 'GO' => 'Perolândia', 'MS' => 'Anaurilândia', 'MT' => 'Alta Floresta', 'PE' => 'Brejinho'],
            'ufs' => [
                'AC' => 105.64,
                'AM' => 296.04,
                'BA' => 237.56,
                'CE' => self::SEM_VALOR,
                'DF' => 88.56,
                'ES' => 16.84,
                'GO' => 278.22,
                'MG' => 84.98,
                'MS' => 87.86,
                'MT' => 149.90,
                'PA' => 135.82,
                'PB' => 361.80,
                'PE' => self::SEM_VALOR,
                'PI' => 32.02,
                'PR' => 160.26,
                'RJ' => 104.36,
                'RO' => 82.28,
                'RS' => 169.24,
                'SC' => 70.40,
                'SE' => 146.60,
                'SP' => 15.24,
            ],
        ],
        'certidao_onus' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => 127.22,
                'AP' => self::INATIVO,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'ES' => 96.06,
                'GO' => self::INATIVO,
                'MA' => self::CALCULO,
                'MS' => 57.57,
                'MT' => 74.95,
                'PA' => self::INATIVO,
                'PB' => 180.90,
                'PE' => 62.52,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => self::INATIVO,
                'RN' => 209.65,
                'RO' => 41.14,
                'RR' => self::CALCULO,
                'RS' => self::INATIVO,
                'SC' => self::INATIVO,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_vintenaria' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => 185.80,
                'AL' => 181.12,
                'AM' => 127.22,
                'AP' => self::CALCULO,
                'BA' => 178.18,
                'CE' => self::CALCULO,
                'ES' => self::CALCULO,
                'GO' => self::CALCULO,
                'MA' => self::CALCULO,
                'MG' => self::INATIVO,
                'MS' => self::CALCULO,
                'MT' => 74.95,
                'PA' => self::INATIVO,
                'PB' => 180.90,
                'PE' => self::INATIVO,
                'PI' => 51.98,
                'PR' => self::CALCULO,
                'RJ' => self::INATIVO,
                'RN' => self::CALCULO,
                'RO' => self::CALCULO,
                'RR' => self::CALCULO,
                'RS' => self::CALCULO,
                'SC' => self::CALCULO,
                'SE' => self::CALCULO,
                'SP' => self::CALCULO,
                'TO' => 60.58,
            ],
        ],
        'certidao_transcricao' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => 293.04,
                'AP' => 109.77,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'DF' => 44.28,
                'ES' => 96.06,
                'GO' => 139.93,
                'MA' => self::CALCULO,
                'MG' => 42.49,
                'MS' => 57.57,
                'MT' => 74.95,
                'PA' => 199.94,
                'PB' => 180.90,
                'PE' => 62.52,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => 193.54,
                'RN' => 143.64,
                'RO' => 41.14,
                'RR' => self::CALCULO,
                'RS' => 84.62,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_documento_arquivado' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => self::CALCULO,
                'AP' => 31.36,
                'BA' => self::CALCULO,
                'CE' => self::CALCULO,
                'ES' => self::CALCULO,
                'GO' => self::CALCULO,
                'MA' => self::CALCULO,
                'MG' => 66.30,
                'MS' => 57.57,
                'MT' => self::CALCULO,
                'PA' => self::CALCULO,
                'PB' => 180.90,
                'PE' => self::INATIVO,
                'PI' => self::INATIVO,
                'PR' => 80.13,
                'RJ' => self::CALCULO,
                'RN' => self::INATIVO,
                'RO' => self::CALCULO,
                'RR' => self::CALCULO,
                'RS' => self::CALCULO,
                'SC' => self::CALCULO,
                'SE' => self::CALCULO,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_propriedade' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => 116.76,
                'AM' => 71.71,
                'AP' => 52.29,
                'BA' => 39.58,
                'CE' => self::CALCULO,
                'DF' => 44.28,
                'ES' => 96.06,
                'GO' => 139.93,
                'MA' => self::CALCULO,
                'MG' => 66.30,
                'MS' => self::CALCULO,
                'MT' => 74.95,
                'PA' => 67.91,
                'PB' => 180.90,
                'PE' => 62.52,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => 193.54,
                'RN' => self::CALCULO,
                'RO' => self::CALCULO,
                'RR' => self::CALCULO,
                'RS' => self::CALCULO,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_pacto' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::CALCULO,
                'AM' => 127.22,
                'AP' => 109.77,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'DF' => 44.28,
                'ES' => 96.06,
                'GO' => 139.93,
                'MA' => self::CALCULO,
                'MS' => 57.57,
                'MT' => 74.95,
                'PA' => 67.91,
                'PB' => 180.90,
                'PE' => 62.52,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => 193.54,
                'RN' => 129.16,
                'RO' => 41.14,
                'RR' => self::CALCULO,
                'RS' => 84.62,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_condominio' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => 127.22,
                'AP' => self::INATIVO,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'DF' => 44.28,
                'ES' => 96.06,
                'GO' => 139.93,
                'MA' => self::CALCULO,
                'MS' => 57.57,
                'MT' => 74.95,
                'PA' => self::CALCULO,
                'PB' => 180.90,
                'PE' => self::INATIVO,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => 193.54,
                'RN' => self::INATIVO,
                'RO' => 41.14,
                'RR' => self::CALCULO,
                'RS' => 84.62,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_livro3_garantias' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => 127.22,
                'AP' => 65.35,
                'BA' => self::CALCULO,
                'CE' => self::CALCULO,
                'DF' => 44.28,
                'ES' => 96.06,
                'GO' => self::CALCULO,
                'MA' => self::CALCULO,
                'MS' => self::INATIVO,
                'MT' => self::CALCULO,
                'PA' => self::INATIVO,
                'PB' => self::INATIVO,
                'PE' => self::INATIVO,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => 193.54,
                'RN' => 129.16,
                'RO' => 41.14,
                'RR' => self::CALCULO,
                'RS' => 84.62,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_livro3_auxiliar' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => 127.22,
                'AP' => 65.35,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'DF' => 44.28,
                'ES' => 96.06,
                'GO' => self::CALCULO,
                'MA' => self::CALCULO,
                'MG' => 66.30,
                'MS' => 57.57,
                'MT' => self::CALCULO,
                'PA' => 67.91,
                'PB' => self::INATIVO,
                'PE' => self::INATIVO,
                'PI' => 51.98,
                'PR' => 80.13,
                'RJ' => 193.54,
                'RN' => 129.16,
                'RO' => 41.14,
                'RR' => self::CALCULO,
                'RS' => 84.62,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => 76.54,
                'TO' => 60.58,
            ],
        ],
        'certidao_agronegocio' => [
            'prazo' => null,
            'amostra' => [],
            'ufs' => [
                'AC' => 118.10,
                'AP' => 109.77,
                'BA' => self::CALCULO,
                'CE' => self::CALCULO,
                'ES' => 95.22,
                'GO' => 139.93,
                'MS' => self::CALCULO,
                'MT' => self::CALCULO,
                'PB' => 180.90,
                'PE' => self::INATIVO,
                'PI' => self::INATIVO,
                'RJ' => self::INATIVO,
                'RN' => 175.82,
                'RS' => self::CALCULO,
                'SE' => 76.42,
                'SP' => self::CALCULO,
                'TO' => 60.58,
            ],
        ],
        'certidao_quesitos' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => 293.04,
                'AP' => self::INATIVO,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'ES' => self::INATIVO,
                'GO' => 139.93,
                'MA' => self::CALCULO,
                'MG' => 66.30,
                'MS' => self::INATIVO,
                'MT' => self::CALCULO,
                'PA' => 124.03,
                'PB' => self::INATIVO,
                'PE' => self::INATIVO,
                'PI' => self::INATIVO,
                'PR' => self::INATIVO,
                'RJ' => self::INATIVO,
                'RN' => self::INATIVO,
                'RO' => self::INATIVO,
                'RR' => self::INATIVO,
                'RS' => self::CALCULO,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => self::INATIVO,
                'TO' => 60.58,
            ],
        ],
        'certidao_negativa_penhor' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => self::INATIVO,
                'AP' => self::INATIVO,
                'BA' => 118.78,
                'ES' => self::INATIVO,
                'GO' => self::INATIVO,
                'MA' => self::CALCULO,
                'MS' => self::INATIVO,
                'MT' => self::INATIVO,
                'PA' => self::INATIVO,
                'PB' => self::INATIVO,
                'PE' => self::INATIVO,
                'PI' => self::INATIVO,
                'PR' => self::INATIVO,
                'RJ' => self::INATIVO,
                'RN' => self::INATIVO,
                'RS' => 84.62,
                'SC' => 35.20,
                'SE' => 76.42,
                'SP' => self::INATIVO,
                'TO' => 60.58,
            ],
        ],
        'certidao_usucapiao' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AC' => self::CALCULO,
                'AL' => self::INATIVO,
                'AM' => self::INATIVO,
                'AP' => self::INATIVO,
                'BA' => 118.78,
                'CE' => self::CALCULO,
                'ES' => self::CALCULO,
                'GO' => self::CALCULO,
                'MA' => self::CALCULO,
                'MG' => self::INATIVO,
                'MT' => self::INATIVO,
                'PA' => self::CALCULO,
                'PB' => self::INATIVO,
                'PE' => self::INATIVO,
                'PI' => self::INATIVO,
                'PR' => self::INATIVO,
                'RJ' => self::INATIVO,
                'RN' => self::INATIVO,
                'RS' => 84.62,
                'SC' => 105.59,
                'SE' => self::INATIVO,
                'SP' => self::INATIVO,
                'TO' => 60.58,
            ],
        ],
        'certidao_situacao_juridica' => [
            'prazo' => '5 dias úteis',
            'amostra' => [],
            'ufs' => [
                'AL' => self::INATIVO,
                'CE' => self::CALCULO,
                'ES' => self::INATIVO,
                'GO' => self::INATIVO,
                'MA' => self::CALCULO,
                'MG' => self::INATIVO,
                'MS' => 87.05,
                'MT' => self::INATIVO,
                'PA' => 199.94,
                'PB' => self::INATIVO,
                'PE' => self::INATIVO,
                'PI' => self::INATIVO,
                'RJ' => self::INATIVO,
                'SC' => 72.80,
                'SP' => self::INATIVO,
                'TO' => 60.58,
            ],
        ],
    ];

    /**
     * Valores publicados por UF (só os números; cálculo, inativo e sem valor ficam de fora).
     *
     * @return array<string, float>
     */
    public static function valores(string $servico): array
    {
        return array_filter((array) (self::SERVICOS[$servico]['ufs'] ?? []), 'is_float');
    }

    /**
     * UFs em que o cartório informa o valor depois do pedido.
     *
     * @return list<string>
     */
    public static function orcadosDepois(string $servico): array
    {
        return array_keys((array) (self::SERVICOS[$servico]['ufs'] ?? []), self::CALCULO, true);
    }

    /**
     * Frases prontas para a doc. Null quando o serviço não está no levantamento.
     *
     * @return list<string>|null
     */
    public static function frases(string $servico): ?array
    {
        $dados = self::SERVICOS[$servico] ?? null;
        if ($dados === null) {
            return null;
        }

        $brl = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');
        $valores = array_filter($dados['ufs'], 'is_float');
        $com = fn (string $situacao): string => implode(', ', array_keys($dados['ufs'], $situacao, true));
        $frases = [];

        if ($valores !== []) {
            $minimo = min($valores);
            $maximo = max($valores);
            $frases[] = 'De '.$brl($minimo).' ('.array_search($minimo, $valores, true).') a '
                .$brl($maximo).' ('.array_search($maximo, $valores, true).'), em '.count($valores).' estados com valor publicado.';
            $frases[] = implode(' · ', array_map(fn (string $uf, float $v): string => $uf.' '.$brl($v), array_keys($valores), $valores)).'.';
        }
        if ($dados['prazo'] !== null) {
            $frases[] = 'Prazo publicado pelo cartório: '.$dados['prazo'].'. É o teto publicado, não uma medição nossa.';
        }
        if (($ufs = $com(self::CALCULO)) !== '') {
            $frases[] = 'O cartório informa o valor depois do pedido, em até 24 horas do expediente: '.$ufs.'.';
        }
        if (($ufs = $com(self::INATIVO)) !== '') {
            $frases[] = 'Não oferecido pelo cartório consultado: '.$ufs.'.';
        }
        if (($ufs = $com(self::SEM_VALOR)) !== '') {
            $frases[] = 'Sem valor publicado: '.$ufs.'.';
        }
        if (($fora = array_diff(self::UFS, array_keys($dados['ufs']))) !== []) {
            $frases[] = 'Fora da tabela na consulta: '.implode(', ', $fora).'.';
        }
        if ($dados['amostra'] !== []) {
            $frases[] = 'Amostra fora da capital: '.implode(', ', array_map(fn (string $uf, string $c): string => $uf.' ('.$c.')', array_keys($dados['amostra']), $dados['amostra'])).'.';
        }

        return $frases;
    }

    private const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR',
        'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];
}
