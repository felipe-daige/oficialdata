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
 * Produto sem taxa decidida (monitor registral, e-protocolo, pesquisa prévia nacional, CNIB) fica
 * fora: o card segue "Sob consulta" até o Felipe decidir o preço. Ver feedback "preço na tela:
 * medir antes".
 */
final class PrecoPrevistoOnr
{
    /** chave da fonte em breve => [chave da taxa em {@see PrecoOnr}, serviço em {@see TabelaPublicaOnr}] */
    private const TAXA_DE = [
        'registradores_pesquisa_qualificada' => ['pesquisa_previa_bens', 'pesquisa_qualificada'],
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
     * @return array{taxa: float, emolumento_min: float, uf_min: string, emolumento_max: float, uf_max: string, a_partir_de: float, texto: string}|null
     */
    public static function paraVitrine(string $chave, ?int $userId): ?array
    {
        [$taxaDe, $servico] = self::TAXA_DE[$chave] ?? [null, null];
        $valores = $servico === null ? [] : TabelaPublicaOnr::valores($servico);
        if ($valores === []) {
            return null;
        }

        $min = min($valores);
        $max = max($valores);
        $ufMin = (string) array_search($min, $valores, true);
        $ufMax = (string) array_search($max, $valores, true);
        $alvo = $userId !== null ? ['user_id' => $userId] : [];
        $preco = PrecoOnr::detalhar($taxaDe, $min, 0.0, $alvo);
        $taxa = (float) $preco['taxa_servico'];
        // Certidão orçada pelo cartório leva a taxa da cadeia (regra aprovada em 01/12/2026).
        $orcados = $taxaDe === 'registradores_certidao' ? TabelaPublicaOnr::orcadosDepois($servico) : [];
        $avisoOrcado = $orcados === [] ? '' : ' Onde o cartório calcula o valor depois do pedido ('.implode(', ', $orcados)
            .'), a taxa é de '.Dinheiro::brl((float) PrecoOnr::detalhar(PrecoOnr::CADEIA, 0.0, 0.0, $alvo)['taxa_servico']).'.';

        return [
            'taxa' => $taxa,
            'emolumento_min' => $min,
            'uf_min' => $ufMin,
            'emolumento_max' => $max,
            'uf_max' => $ufMax,
            'a_partir_de' => (float) $preco['total'],
            'texto' => 'Taxa de '.Dinheiro::brl($taxa).' mais o valor do cartório, de '.Dinheiro::brl($min)
                .' ('.$ufMin.') a '.Dinheiro::brl($max).' ('.$ufMax.') na tabela pública do registro de imóveis, '
                .'medida em '.TabelaPublicaOnr::MEDIDO_EM.'.'.$avisoOrcado.' O valor final sai na cotação, antes de cobrar.',
        ];
    }

    /**
     * Taxa da requisição na API (o emolumento é à parte): avulso e assinante Integrador.
     *
     * @return array{avulso: float, assinante: float}|null
     */
    public static function paraApi(string $chave): ?array
    {
        $taxaDe = self::TAXA_DE[$chave][0] ?? null;
        $assinante = $taxaDe === null ? null : config("planos.integradores.integrador.taxas.{$taxaDe}");
        if ($taxaDe === null || ! is_numeric($assinante) || PrecoOnr::taxaAvulsaApi($taxaDe) <= 0) {
            return null;
        }

        return ['avulso' => PrecoOnr::taxaAvulsaApi($taxaDe), 'assinante' => (float) $assinante];
    }
}
