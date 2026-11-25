<?php

namespace App\Support\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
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

    /**
     * Specs sem chave de fonte (orquestram várias fontes), pelo slug. Hoje só a busca nacional,
     * que varre os tribunais da pesquisa processual.
     */
    private const SEM_CHAVE = [
        'busca-processual-nacional' => 'processual',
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
     * @param  array<string, EspecificacaoApi>  $specs  slug => spec
     * @return array<string, array{label: string, icone: string, cor: string, destaque: bool, specs: array<string, EspecificacaoApi>}>
     */
    public static function secoes(array $specs): array
    {
        $porGrupo = [];
        foreach ($specs as $slug => $spec) {
            $porGrupo[self::chaveGrupoDe($spec)][$slug] = $spec;
        }

        $grupos = (array) config('advocacia.grupos', []);
        $ordem = array_unique([self::DESTAQUE, ...array_keys($grupos), self::OUTRAS]);

        $secoes = [];
        foreach ($ordem as $chave) {
            if (empty($porGrupo[$chave])) {
                continue;
            }
            $secoes[$chave] = [
                'label' => $chave === self::OUTRAS ? 'Outras' : (string) ($grupos[$chave]['label'] ?? $chave),
                'icone' => IconeCategoria::de($chave),
                'cor' => CorCategoria::de($chave),
                'destaque' => $chave === self::DESTAQUE,
                'specs' => $chave === self::DESTAQUE
                    ? self::naOrdemDeUso($porGrupo[$chave])
                    : self::abertasPrimeiro($porGrupo[$chave]),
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

    /** @param array<string, EspecificacaoApi> $specs */
    private static function naOrdemDeUso(array $specs): array
    {
        $posicao = array_flip(array_keys((array) config('api.onr_taxas', [])));
        uasort($specs, fn (EspecificacaoApi $a, EspecificacaoApi $b) => ($posicao[$a->chaveFonte()] ?? PHP_INT_MAX) <=> ($posicao[$b->chaveFonte()] ?? PHP_INT_MAX)
            ?: strcasecmp($a->nome(), $b->nome()));

        return $specs;
    }
}
