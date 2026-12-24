<?php

namespace App\Support\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\EspecificacaoCertidaoIptuPorCidade;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Support\CorCategoria;
use App\Support\IconeCategoria;

/**
 * Categoria de cada API na documentação (`/docs` e `/documentacao`, 23/11/2026).
 *
 * 🔴 A taxonomia é a da tela de consultas (`advocacia.grupos`), com rótulo, ordem, ícone e cor
 * de lá. Categoria própria da API faria a mesma fonte ter dois nomes em duas telas — e quem
 * integra costuma ter comprado a consulta pela tela antes.
 *
 * A spec fala a chave do caminho que RODA (`certidao_trf3_direta`), e o grupo lista a chave
 * VENDIDA (`certidao_trf3`). O par já existe em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`;
 * inverter aquele mapa evita uma segunda lista que esqueceria a próxima fonte direta.
 */
class CategoriaApi
{
    public const OUTRAS = 'outras';

    /**
     * Abre a página (Felipe, 11/11/2026): a cadeia do registro de imóveis, na ordem de uso.
     * A ordem sai de `api.onr_taxas`, que já é quem define as três.
     */
    public const DESTAQUE = 'imoveis_registro';

    /** Título do destaque na página de documentação, que mistura cartório, IPTU e processos. */
    public const DESTAQUE_ROTULO = 'Em destaque';

    /**
     * O que entra no destaque da página além do registro de imóveis (Felipe, 30/11/2026): um card só
     * de IPTU, o endpoint geral, e a busca nacional de processos. Nesta ordem.
     */
    private const DESTAQUE_EXTRA = ['certidao-iptu', EspecificacaoBuscaProcessualNacional::SLUG];

    /**
     * APIs do grupo de imóveis que NÃO entram no destaque da documentação, e a seção onde ficam. O
     * destaque é curadoria (RI Digital, IPTU e busca); o AVCB do imóvel fica em licenças, ao lado do
     * AVCB por CNPJ (07/12/2026). Só a vitrine: no guia de preços ele segue na área do imóvel.
     */
    private const FORA_DO_DESTAQUE = [
        'avcb-imovel-sp' => 'societaria_licencas',
        // Situação fiscal do imóvel: junto das certidões fiscais e dos endpoints de IPTU por cidade.
        'situacao-fiscal-imovel' => 'fiscal',
    ];

    /**
     * O destaque da documentação em subgrupos, no caminho de uso do registro de imóveis (Felipe, 09/12/2026): encontrar os
     * imóveis, ler e certificar a matrícula, acompanhar e registrar; depois IPTU e processos, e por fim as demais certidões
     * ({@see SUBGRUPO_RESTO}). Até 08/12 IPTU e busca nacional abriam o destaque (decisão de 02/12/2026): voltar é mover a linha.
     */
    private const SUBGRUPOS_DESTAQUE = [
        'Encontre os imóveis de uma pessoa' => ['pesquisa-previa-bens', 'pesquisa-previa-nacional', 'pesquisa-qualificada'],
        'Leia e certifique a matrícula' => ['visualizacao-matricula', 'certidao-inteiro-teor', 'certidao-cadeia-dominial'],
        'Acompanhe e registre' => ['monitor-registral', 'protocolo-eletronico'],
        'IPTU e processos' => ['certidao-iptu', EspecificacaoBuscaProcessualNacional::SLUG],
    ];

    /** O que o destaque tem e nenhum subgrupo nomeia: as certidões por tipo e o que entrar depois. */
    public const SUBGRUPO_RESTO = 'Mais certidões do registro de imóveis';

    /**
     * Fechadas que o card mostra como "Beta" (Felipe, 02/12/2026: só o desenho). A porta continua
     * fechada e o filtro segue contando como em desenvolvimento.
     */
    public const SELO_BETA_FECHADA = [EspecificacaoBuscaProcessualNacional::SLUG];

    /**
     * Specs sem chave de fonte (orquestram várias fontes), pelo slug. Hoje só a busca nacional,
     * que varre os tribunais da pesquisa processual.
     */
    private const SEM_CHAVE = [
        'busca-processual-nacional' => 'processual',
        'kyc-empresa' => 'fiscal',
    ];

    public static function chaveGrupoDe(EspecificacaoApi $spec): string
    {
        $chave = (string) $spec->chaveFonte();
        if ($chave === '') {
            return self::SEM_CHAVE[$spec->slug()] ?? self::OUTRAS;
        }

        // A chave como veio PRIMEIRO: há direta listada no próprio grupo (`tjsp_esaj_primeiro_grau`
        // em processual), e trocá-la pela base antes a mandaria para "Outras".
        $base = array_flip(CaminhoDiretoResolver::CAMINHOS_DIRETOS)[$chave] ?? $chave;
        foreach (array_unique([$chave, $base]) as $candidata) {
            foreach ((array) config('advocacia.grupos', []) as $grupo => $definicao) {
                if (in_array($candidata, (array) ($definicao['fontes'] ?? []), true)) {
                    return (string) $grupo;
                }
            }
        }

        return self::OUTRAS;
    }

    /**
     * Seções da página, já na ordem de exibição e só com grupos que têm API.
     *
     * `$vitrine` monta o destaque da documentação ({@see DESTAQUE_EXTRA}); sem ele, é a classificação
     * pura, que o guia de preços usa (nele o IPTU continua na área do imóvel, decisão de 29/11/2026).
     *
     * @param  array<string, EspecificacaoApi>  $specs  slug => spec
     * @return array<string, array{label: string, icone: string, cor: string, destaque: bool, specs: array<string, EspecificacaoApi>}>
     */
    public static function secoes(array $specs, bool $vitrine = false): array
    {
        $porGrupo = [];
        foreach ($specs as $slug => $spec) {
            $grupo = match (true) {
                $vitrine && in_array($slug, self::DESTAQUE_EXTRA, true) => self::DESTAQUE,
                $vitrine && isset(self::FORA_DO_DESTAQUE[$slug]) => self::FORA_DO_DESTAQUE[$slug],
                // Um card de IPTU no destaque: os endpoints por cidade vão para as certidões fiscais.
                $vitrine && $spec instanceof EspecificacaoCertidaoIptuPorCidade => 'fiscal',
                default => self::chaveGrupoDe($spec),
            };
            $porGrupo[$grupo][$slug] = $spec;
        }

        $grupos = (array) config('advocacia.grupos', []);
        $ordem = array_unique([self::DESTAQUE, ...array_keys($grupos), self::OUTRAS]);

        $secoes = [];
        foreach ($ordem as $chave) {
            if (empty($porGrupo[$chave])) {
                continue;
            }
            $secoes[$chave] = [
                'label' => match (true) {
                    $chave === self::OUTRAS => 'Outras',
                    $vitrine && $chave === self::DESTAQUE => self::DESTAQUE_ROTULO,
                    default => (string) ($grupos[$chave]['label'] ?? $chave),
                },
                'icone' => IconeCategoria::de($chave),
                'cor' => CorCategoria::de($chave),
                'destaque' => $chave === self::DESTAQUE,
                'specs' => $chave === self::DESTAQUE
                    ? ($vitrine ? array_merge(...array_values(self::subgruposDestaque($porGrupo[$chave]))) : self::naOrdemDeUso($porGrupo[$chave]))
                    : self::abertasPrimeiro($porGrupo[$chave]),
                // Só na documentação: os blocos do destaque, cada um com o seu título.
                'subgrupos' => $vitrine && $chave === self::DESTAQUE ? self::subgruposDestaque($porGrupo[$chave]) : [],
            ];
        }

        return $secoes;
    }

    /** @param array<string, EspecificacaoApi> $specs */
    private static function abertasPrimeiro(array $specs): array
    {
        uasort($specs, fn (EspecificacaoApi $a, EspecificacaoApi $b) => $b->integravel() <=> $a->integravel()
            ?: strcasecmp($a->nome(), $b->nome()));

        return $specs;
    }

    /**
     * Os subgrupos do destaque, na ordem de {@see SUBGRUPOS_DESTAQUE}; o resto, abertas antes das fechadas, de A a Z.
     *
     * @param  array<string, EspecificacaoApi>  $specs
     * @return array<string, array<string, EspecificacaoApi>>
     */
    private static function subgruposDestaque(array $specs): array
    {
        $saida = [];
        foreach (self::SUBGRUPOS_DESTAQUE as $rotulo => $slugs) {
            $bloco = array_intersect_key(array_replace(array_flip($slugs), $specs), array_flip($slugs), $specs);
            if ($bloco !== []) {
                $saida[$rotulo] = $bloco;
            }
        }
        $resto = array_diff_key($specs, ...array_values($saida));
        if ($resto !== []) {
            $saida[self::SUBGRUPO_RESTO] = self::abertasPrimeiro($resto);
        }

        return $saida;
    }

    /** @param array<string, EspecificacaoApi> $specs */
    private static function naOrdemDeUso(array $specs): array
    {
        $cadeia = array_keys((array) config('api.onr_taxas', []));
        // Fora da documentação, a seção do registro de imóveis abre pela cadeia do cartório.
        $posicao = array_flip([...$cadeia, ...self::DESTAQUE_EXTRA]);
        $de = fn (EspecificacaoApi $s): int => $posicao[(string) $s->chaveFonte()] ?? $posicao[$s->slug()] ?? PHP_INT_MAX;
        // Extras e cadeia (na ordem acima), as demais abertas e, por último, as em desenvolvimento.
        uasort($specs, fn (EspecificacaoApi $a, EspecificacaoApi $b) => $de($a) <=> $de($b)
            ?: $b->integravel() <=> $a->integravel()
            ?: strcasecmp($a->nome(), $b->nome()));

        return $specs;
    }
}
