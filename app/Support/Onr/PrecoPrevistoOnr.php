<?php

namespace App\Support\Onr;

use App\Support\Consultas\PrecoOnr;
use App\Support\Dinheiro;

/**
 * Preço PREVISTO dos produtos do RI Digital ainda "em breve" (Felipe, 02/12/2026: o card mostra o
 * preço mesmo antes de abrir).
 *
 * 🔴 Nada aqui cobra. É vitrine, e só publica número com as duas metades conhecidas:
 *  - a TAXA já decidida para a família do produto ({@see self::TAXA_DE}), lida de {@see PrecoOnr}
 *    para o plano de quem vê, exatamente como o pedido real a calcula na cotação;
 *  - o emolumento MEDIDO na tabela pública do ONR ({@see TabelaPublicaOnr}, um cartório por estado,
 *    com a data da medição). "A partir de" usa o menor valor medido.
 * Sem medição do cartório (pesquisa prévia nacional, protocolo eletrônico) o card mostra só a taxa e diz
 * que o valor do cartório vem depois do pedido. Ver feedback "preço na tela: medir antes".
 */
final class PrecoPrevistoOnr
{
    /**
     * chave => [chave da taxa em {@see PrecoOnr} (null = consulta comum, sem cartório), serviço em
     * {@see TabelaPublicaOnr} (null = valor do cartório não medido: só se informa depois do pedido)].
     * Família aprovada pelo Felipe em 01/12 e 02/12/2026: pesquisas = taxa da prévia, por pedido; certidão
     * e monitor = taxa do inteiro teor; protocolo eletrônico (o cartório calcula) = taxa da cadeia; CNIB =
     * consulta comum.
     */
    private const TAXA_DE = [
        'registradores_pesquisa_qualificada' => ['pesquisa_previa_bens', 'pesquisa_qualificada'],
        'pesquisa_previa_nacional' => ['pesquisa_previa_bens', null],
        'registradores_monitor_registral' => ['registradores_certidao', 'monitor_registral'],
        'registradores_eprotocolo' => [PrecoOnr::CADEIA, null],
        'cnib_indisponibilidade' => [null, null],
        'registradores_certidao_onus' => ['registradores_certidao', 'certidao_onus'],
        'registradores_certidao_vintenaria' => ['registradores_certidao', 'certidao_vintenaria'],
        'registradores_certidao_transcricao' => ['registradores_certidao', 'certidao_transcricao'],
        'registradores_documento_arquivado' => ['registradores_certidao', 'certidao_documento_arquivado'],
        'registradores_certidao_propriedade' => ['registradores_certidao', 'certidao_propriedade'],
        'registradores_certidao_pacto' => ['registradores_certidao', 'certidao_pacto'],
        'registradores_certidao_condominio' => ['registradores_certidao', 'certidao_condominio'],
        'registradores_certidao_livro3_garantias' => ['registradores_certidao', 'certidao_livro3_garantias'],
        'registradores_certidao_livro3_auxiliar' => ['registradores_certidao', 'certidao_livro3_auxiliar'],
        'registradores_certidao_agronegocio' => ['registradores_certidao', 'certidao_agronegocio'],
        'registradores_certidao_quesitos' => ['registradores_certidao', 'certidao_quesitos'],
        'registradores_certidao_negativa_penhor' => ['registradores_certidao', 'certidao_negativa_penhor'],
        'registradores_certidao_usucapiao' => ['registradores_certidao', 'certidao_usucapiao'],
        'registradores_certidao_situacao_juridica' => ['registradores_certidao', 'certidao_situacao_juridica'],
    ];

    /**
     * Família da taxa de uma fonte do cartório: a própria, nas quatro com taxa nas tabelas
     * ({@see PrecoOnr::FONTES_COM_TAXA}); a mãe, nas demais do ONR. `null` = não é cartório, ou é
     * consulta comum (CNIB). Fonte única das tabelas públicas por tipo (08/12/2026).
     */
    public static function familiaDe(string $chave): ?string
    {
        if (in_array($chave, PrecoOnr::FONTES_COM_TAXA, true)) {
            return $chave;
        }

        return self::TAXA_DE[$chave][0] ?? null;
    }

    /** Certidão por tipo do RI Digital (ônus, vintenária, usucapião...): a tabela pública as conta juntas. */
    public static function ehCertidaoPorTipo(string $chave): bool
    {
        return str_starts_with((string) (self::TAXA_DE[$chave][1] ?? ''), 'certidao_');
    }

    /**
     * `taxa` é o NOSSO preço (o que o card mostra); `cartorio` diz se há valor de cartório por cima, que
     * só se conhece depois do pedido. `a_partir_de` soma o menor valor medido, quando há medição.
     * `$aberta` = já à venda pela tela própria: o texto não promete o que ainda não existe.
     *
     * `$condicoes` guarda a condição de cada taxa enquanto UM catálogo é montado: ela só depende da taxa e
     * do usuário, e relê conta e plano no banco. Sem isso os 18 cards faziam 126 leituras por abertura de
     * `/app/processos` (03/12/2026). É do chamador, nunca estática: o próximo render relê o plano.
     *
     * @param  array<string, array<string, mixed>>  $condicoes
     * @return array{taxa: float, cartorio: bool, emolumento_min: ?float, uf_min: ?string, emolumento_max: ?float, uf_max: ?string, a_partir_de: float, texto: string}|null
     */
    public static function paraVitrine(string $chave, ?int $userId, bool $aberta = false, array &$condicoes = []): ?array
    {
        if (! array_key_exists($chave, self::TAXA_DE)) {
            return null;
        }
        [$taxaDe, $servico] = self::TAXA_DE[$chave];

        if ($taxaDe === null) {
            $preco = (float) config('advocacia.preco_gratuito_por_categoria.simples', 2.99);

            return ['taxa' => $preco, 'cartorio' => false, 'emolumento_min' => null, 'uf_min' => null,
                'emolumento_max' => null, 'uf_max' => null, 'a_partir_de' => $preco,
                'texto' => 'Consulta comum, sem valor de cartório: gasta 1 da cota do plano ou custa '.Dinheiro::brl($preco).' avulsa.'];
        }

        $valores = $servico === null ? [] : TabelaPublicaOnr::valores($servico);
        $min = $valores === [] ? null : min($valores);
        $max = $valores === [] ? null : max($valores);
        $ufMin = $min === null ? null : (string) array_search($min, $valores, true);
        $ufMax = $max === null ? null : (string) array_search($max, $valores, true);
        $alvo = $userId !== null ? ['user_id' => $userId] : [];
        $condicoes[$taxaDe] ??= PrecoOnr::condicao($taxaDe, $alvo);
        $preco = PrecoOnr::detalhar($taxaDe, $min ?? 0.0, 0.0, $alvo, $condicoes[$taxaDe]);
        $taxa = (float) $preco['taxa_servico'];

        $texto = 'Taxa de '.Dinheiro::brl($taxa).($taxaDe === 'pesquisa_previa_bens' ? ' por pedido' : '').' mais '
            .match (true) {
                $chave === 'pesquisa_previa_nacional' => 'o valor dos cartórios de cada estado, informado após o pedido.',
                $chave === 'registradores_eprotocolo' => 'a prenotação do cartório, que você vê antes de pagar; as custas do registro o cartório calcula depois da análise.',
                $taxaDe === PrecoOnr::CADEIA => 'o emolumento do registro, calculado pelo cartório e informado após o pedido.',
                default => 'o valor do cartório, informado após o pedido.',
            };
        if ($min !== null) {
            $texto .= ' Na tabela pública do registro de imóveis, medida em '.TabelaPublicaOnr::MEDIDO_EM.', o cartório vai de '
                .Dinheiro::brl($min).' ('.$ufMin.') a '.Dinheiro::brl($max).' ('.$ufMax.').';
        }
        // Certidão orçada pelo cartório leva a taxa da cadeia (regra aprovada em 01/12/2026).
        $orcados = $taxaDe === 'registradores_certidao' && $servico !== null && str_starts_with($servico, 'certidao_')
            ? TabelaPublicaOnr::orcadosDepois($servico) : [];
        if ($orcados !== [] && $aberta) {
            // À venda só no valor fixo: o fluxo orçado pelo cartório (F2b) ainda não existe.
            $texto .= ' Onde o cartório calcula o valor depois do pedido ('.implode(', ', $orcados).'), ainda não atendemos: a tela avisa e nada é cobrado.';
        } elseif ($orcados !== []) {
            $condicoes[PrecoOnr::CADEIA] ??= PrecoOnr::condicao(PrecoOnr::CADEIA, $alvo);
            $texto .= ' Onde o cartório calcula o valor depois do pedido ('.implode(', ', $orcados).'), a taxa é de '
                .Dinheiro::brl((float) PrecoOnr::detalhar(PrecoOnr::CADEIA, 0.0, 0.0, $alvo, $condicoes[PrecoOnr::CADEIA])['taxa_servico']).'.';
        }

        return [
            'taxa' => $taxa,
            'cartorio' => true,
            'emolumento_min' => $min,
            'uf_min' => $ufMin,
            'emolumento_max' => $max,
            'uf_max' => $ufMax,
            'a_partir_de' => (float) $preco['total'],
            'texto' => $texto.' Você vê o total antes de pagar.',
        ];
    }

    /**
     * Escada de volume da requisição na API (07/12/2026): cartório pela família da taxa, com o
     * emolumento à parte; a consulta comum (CNIB) na escada das consultas de caminho nosso.
     * Mesmo formato de {@see \App\Support\Api\PrecoVitrineApi::de()}.
     */
    public static function paraApi(string $chave): ?array
    {
        if (! array_key_exists($chave, self::TAXA_DE)) {
            return null;
        }
        $taxaDe = self::TAXA_DE[$chave][0];
        if ($taxaDe === null) {
            return \App\Support\Api\PrecoVitrineApi::daConsulta(\App\Support\Api\FaixaPrecoApi::escadaDaBase('base_033'));
        }

        return \App\Support\Api\PrecoVitrineApi::doCartorio($taxaDe);
    }
}
