<?php

namespace App\Support\Ficha;

/**
 * O que cada ficha confere no CPF/CNPJ de cada pessoa, em palavras simples (entrega 1 da ficha da
 * pessoa, 11/12/2026). Cada item guarda as chaves de fonte que promete, e o teste
 * `ConsultasPessoaFichaTest` confere essas chaves contra a composição real do relatório
 * (`config/relatorios.php`, `ComposicaoImovel`, `ComposicaoInquilino`): a ficha não promete o que
 * não consulta.
 *
 * Além das chaves de fonte, três símbolos valem por UF: `tj_processos` (processos por documento no
 * TJ), `tj_certidao_civel` (certidão cível do TJ) e `trf_processos` (processos na Justiça Federal,
 * só nos estados de `relatorios.trf_processos`, por isso o texto diz "nos estados atendidos").
 */
final class ConsultasPessoaFicha
{
    public const RESUMO = 'O que conferimos no CPF/CNPJ';

    public const NOTA = 'Se uma fonte estiver fora do ar no dia, ela sai na ficha como não consultada.';

    /** @return list<array{quem: string, itens: list<array{texto: string, fontes: list<string>}>}> */
    public static function de(string $slug): array
    {
        return self::todas()[$slug] ?? [];
    }

    /** @return array<string, list<array{quem: string, itens: list<array{texto: string, fontes: list<string>}>}>> */
    public static function todas(): array
    {
        $grupo = fn (string $quem, array $itens) => [
            'quem' => $quem,
            'itens' => array_map(fn (array $i) => ['texto' => $i[0], 'fontes' => $i[1]], $itens),
        ];
        $processosTjTrf = 'Processos no Tribunal de Justiça e, nos estados atendidos, na Justiça Federal';

        return [
            'posso-comprar' => [
                $grupo('O vendedor', [
                    ['Processos no Tribunal de Justiça do estado do imóvel e do domicílio', ['tj_processos']],
                    ['Processos na Justiça Federal, nos estados atendidos', ['trf_processos']],
                    ['Protestos em cartório', ['protestos']],
                    ['Dívida com a União e CADIN', ['pgfn_devedores', 'cadin_nacional']],
                    ['Certidões trabalhista, cível e da Justiça Federal', ['cndt', 'tj_certidao_civel', 'certidao_trf']],
                    ['Débitos com a Receita Federal e com o estado', ['cnd_federal', 'cnd_estadual']],
                    ['Sanções do governo e listas internacionais', ['ceis', 'cnep', 'improbidade', 'ofac_sancoes', 'onu_sancoes']],
                ]),
                $grupo('Donos dos últimos 5 anos, até 2', [
                    [$processosTjTrf, ['tj_processos', 'trf_processos']],
                    ['Protestos em cartório', ['protestos_resumo']],
                ]),
            ],
            'kit-da-escritura' => [
                $grupo('Cada vendedor', [
                    ['Certidão trabalhista', ['cndt']],
                    ['Certidão cível do Tribunal de Justiça, no estado do imóvel e no do domicílio', ['tj_certidao_civel']],
                    ['Certidão da Justiça Federal', ['certidao_trf']],
                    ['Protestos em cartório', ['protestos']],
                    ['Débitos com a Receita Federal, se for empresa', ['cnd_federal']],
                ]),
            ],
            'posso-alugar' => [
                $grupo('O inquilino', [
                    ['Score de crédito e renda presumida', ['credito_score_pf', 'renda_presumida']],
                    ['Protestos em cartório', ['protestos']],
                    ['Dívida com a União e CADIN', ['pgfn_devedores', 'cadin_nacional']],
                    ['Processos no Tribunal de Justiça, como despejo', ['tj_processos']],
                    ['Certidão cível do Tribunal de Justiça', ['tj_certidao_civel']],
                ]),
                $grupo('O fiador, se houver', [
                    ['As mesmas consultas do inquilino', ['credito_score_pf', 'tj_processos']],
                    ['A matrícula do imóvel dele', ['registradores_matricula']],
                ]),
            ],
            'pronto-para-anunciar' => [
                $grupo('O dono', [
                    [$processosTjTrf, ['tj_processos', 'trf_processos']],
                    ['Protestos em cartório', ['protestos_resumo']],
                ]),
            ],
            'imoveis-da-pessoa' => [
                $grupo('A pessoa', [
                    ['Cartórios de imóveis dos estados escolhidos', ['pesquisa_previa_bens']],
                    ['Imóveis da União e terras rurais', ['spu_dados_imoveis', 'sigef_parcelas']],
                    ['Valores a receber e marcas registradas', ['bcb_valores_receber', 'inpi_marcas_titular']],
                    ['Empresas em que é sócia', ['participacao_societaria']],
                    ['Dívida com a União', ['pgfn_devedores']],
                ]),
            ],
            'vigia-ate-a-escritura' => [
                $grupo('O vendedor, toda semana', [
                    ['Processos novos no Tribunal de Justiça e, nos estados atendidos, na Justiça Federal', ['tj_processos', 'trf_processos']],
                    ['Protestos novos', ['protestos']],
                ]),
            ],
        ];
    }
}
