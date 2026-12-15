<?php

namespace App\Support\Ficha;

/**
 * O que cada ficha confere no CPF/CNPJ de cada pessoa, em palavras simples (entrega 1 da ficha da
 * pessoa, 11/12/2026). Cada item guarda as chaves de fonte que promete, e o teste
 * `ConsultasPessoaFichaTest` confere essas chaves contra a composição real do relatório
 * (`config/relatorios.php`, `ComposicaoImovel`, `ComposicaoInquilino`): a ficha não promete o que
 * não consulta.
 *
 * Cada elemento de `fontes` é uma chave, um símbolo por UF (`tj_processos`, processos por documento
 * no TJ; `tj_certidao_civel`, certidão cível do TJ; `trf_processos`, processos na Justiça Federal)
 * ou uma lista de alternativas (uma por tipo de pessoa, como o score PF e o PJ). O teste exige
 * "se for empresa" ou "se for pessoa física" quando o elemento só vale para um tipo, e "nos
 * estados atendidos" quando falta em algum estado em que a ficha é vendida.
 */
final class ConsultasPessoaFicha
{
    public const RESUMO = 'O que conferimos no CPF/CNPJ';

    public const NOTA = 'Se uma fonte estiver fora do ar no dia, ela sai na ficha como não consultada.';

    /** @return list<array{quem: string, itens: list<array{texto: string, fontes: list<string|list<string>>}>}> */
    public static function de(string $slug): array
    {
        return self::todas()[$slug] ?? [];
    }

    /** @return array<string, list<array{quem: string, itens: list<array{texto: string, fontes: list<string|list<string>>}>}>> */
    public static function todas(): array
    {
        $grupo = fn (string $quem, array $itens) => [
            'quem' => $quem,
            'itens' => array_map(fn (array $i) => ['texto' => $i[0], 'fontes' => $i[1]], $itens),
        ];
        $processos = 'Processos no Tribunal de Justiça e na Justiça Federal, nos estados atendidos';
        $civel = 'Certidão cível do Tribunal de Justiça, nos estados atendidos';
        $vendedor = [
            [$processos, ['tj_processos', 'trf_processos']],
            ['Protestos em cartório', ['protestos']],
            ['Dívida com a União e CADIN', ['pgfn_devedores', 'cadin_nacional']],
            ['Certidões trabalhista e da Justiça Federal', ['cndt', 'certidao_trf']],
            [$civel, ['tj_certidao_civel']],
            ['Débitos com a Receita Federal e com o estado', ['cnd_federal', 'cnd_estadual']],
            ['Sanções do governo e listas internacionais', ['ceis', 'cnep', 'improbidade', 'ofac_sancoes', 'onu_sancoes']],
        ];

        return [
            'posso-comprar' => [
                $grupo('O vendedor', $vendedor),
                // Co-dono e cônjuge em comunhão que a leitura acha (14/12/2026): o mesmo pacote do vendedor.
                $grupo('Outros donos e o cônjuge que a matrícula mostrar, até 3', $vendedor),
                $grupo('Donos dos últimos 5 anos, até 2', [
                    [$processos, ['tj_processos', 'trf_processos']],
                    ['Protestos em cartório', ['protestos']],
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
                // Achados na leitura do inteiro teor (14/12/2026): certidões só no estado do imóvel.
                $grupo('Outros donos e o cônjuge que a matrícula mostrar, até 3', [
                    ['Certidão trabalhista', ['cndt']],
                    ['Certidão cível do Tribunal de Justiça, no estado do imóvel', ['tj_certidao_civel']],
                    ['Certidão da Justiça Federal', ['certidao_trf']],
                    ['Protestos em cartório', ['protestos']],
                    ['Débitos com a Receita Federal, se for empresa', ['cnd_federal']],
                ]),
            ],
            'posso-alugar' => [
                $grupo('O inquilino', [
                    ['Score de crédito', [['credito_score_pf', 'credito_score_pj']]],
                    ['Renda presumida, se for pessoa física', ['renda_presumida']],
                    ['Protestos em cartório', ['protestos']],
                    ['Dívida com a União e CADIN', ['pgfn_devedores', 'cadin_nacional']],
                    ['Processos no Tribunal de Justiça, como despejo, nos estados atendidos', ['tj_processos']],
                    [$civel, ['tj_certidao_civel']],
                ]),
                $grupo('O fiador, se houver', [
                    ['As mesmas consultas do inquilino', [['credito_score_pf', 'credito_score_pj']]],
                    ['A matrícula do imóvel dele', ['registradores_matricula']],
                ]),
                // O cônjuge do fiador e os outros donos do imóvel dele (14/12/2026): o pacote do vendedor do Posso comprar?.
                $grupo('O cônjuge do fiador e os outros donos do imóvel dele, até 3', $vendedor),
            ],
            'pronto-para-anunciar' => [
                $grupo('O dono', [
                    [$processos, ['tj_processos', 'trf_processos']],
                    ['Protestos em cartório', ['protestos']],
                ]),
                $grupo('Outros donos e o cônjuge que a matrícula mostrar, até 3', [
                    [$processos, ['tj_processos', 'trf_processos']],
                    ['Protestos em cartório', ['protestos']],
                ]),
            ],
            'imoveis-da-pessoa' => [
                $grupo('A pessoa', [
                    ['Cartórios de imóveis dos estados escolhidos', ['pesquisa_previa_bens']],
                    ['Imóveis da União e terras rurais', ['spu_dados_imoveis', 'sigef_parcelas']],
                    ['Valores a receber, se for pessoa física', ['bcb_valores_receber']],
                    ['Marcas registradas', ['inpi_marcas_titular']],
                    ['Empresas em que é sócia', ['participacao_societaria']],
                    ['Dívida com a União', ['pgfn_devedores']],
                ]),
            ],
            'vigia-ate-a-escritura' => [
                $grupo('O vendedor, toda semana', [
                    ['Processos novos no Tribunal de Justiça e na Justiça Federal, nos estados atendidos', ['tj_processos', 'trf_processos']],
                    ['Protestos novos', ['protestos']],
                ]),
                // Decisão do Felipe (14/12/2026): os achados no começo e na véspera, não toda semana.
                $grupo('Outros donos e o cônjuge que a matrícula mostrar, até 3, no começo e na véspera', [
                    ['Processos novos no Tribunal de Justiça e na Justiça Federal, nos estados atendidos', ['tj_processos', 'trf_processos']],
                    ['Protestos novos', ['protestos']],
                ]),
            ],
        ];
    }
}
