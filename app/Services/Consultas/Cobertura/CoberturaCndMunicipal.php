<?php

namespace App\Services\Consultas\Cobertura;

use App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;
use App\Services\Consultas\Fontes\CndMunicipalFonte;

/**
 * Cobertura da CND Municipal COMO O COMPRADOR A ENXERGA: uma lista só, com os dois caminhos de
 * execução dentro dela.
 *
 * Por que existe: o produto é "certidão de débitos da prefeitura de X". Quem executa — o provedor
 * (InfoSimples, 72 municípios) ou a integração própria da prefeitura (WebCidadão, hoje só
 * Piumhi/MG) — é cadeia de suprimento nossa, não decisão de compra. Enquanto foram dois cards, a
 * pergunta que traz o usuário à vitrine ("a minha cidade entra?") exigia conferir duas listas, e
 * nenhum dos dois cards mostrava a sua.
 *
 * 🔴 As duas listas são DISJUNTAS por construção: o caminho direto só é raspado para município que
 * o provedor não cobre. `sobreposicao()` mede isso a cada render em vez de confiar na regra — no
 * dia em que o provedor incluir uma cidade que já temos direto, o painel precisa contar UMA, e a
 * ordem de preferência (direta ganha) deixa de ser hipótese.
 *
 * 🔴 A cobertura de PF é OUTRA, e muito menor: só 3 dos 72 endpoints do provedor têm `cpf` no
 * contrato (`consultas.cnd_municipal.slugs_pf`), enquanto o caminho direto aceita CPF em toda a
 * sua cobertura. Por isso `porUf()` recebe o tipo de pessoa e o painel tem abas — é a mesma
 * divergência que fez o painel do ONR nascer com "visualização × certidão".
 *
 * Nenhum número aqui é digitado: tudo sai de `CndMunicipalFonte::coberturaPorUf()` e
 * `CndMunicipalDiretaFonte::coberturaPorUf()`, as mesmas funções que os `aplicavelPara()` das duas
 * fontes consultam para decidir se rodam. Painel e motor não podem divergir.
 */
class CoberturaCndMunicipal
{
    /** Executado pelo provedor (InfoSimples). */
    public const ORIGEM_PROVEDOR = 'provedor';

    /** Executado pela nossa integração no sistema da própria prefeitura (WebCidadão). */
    public const ORIGEM_DIRETA = 'direta';

    /**
     * Municípios por UF, já fundidos e ordenados, prontos para exibir.
     *
     * Cada item: `cidade`, `estado` (`disponivel|fora_do_ar|requer_im`), `origem`, `pf` (o
     * município aceita CPF).
     *
     * @param  string|null  $tipoPessoa  'PF' filtra para os municípios que aceitam CPF; null|'PJ'
     *                                   devolve a cobertura inteira.
     * @return array<string, list<array{cidade: string, estado: string, origem: string, pf: bool}>>
     */
    public static function porUf(?string $tipoPessoa = null): array
    {
        static $memo = [];

        $chave = strtoupper((string) $tipoPessoa) === 'PF' ? 'PF' : 'TODOS';

        if (isset($memo[$chave])) {
            return $memo[$chave];
        }

        $porUf = [];

        foreach (CndMunicipalFonte::coberturaPorUf() as $uf => $cidades) {
            foreach ($cidades as $item) {
                $porUf[$uf][static::normalizar($item['cidade'])] = [
                    'cidade' => $item['cidade'],
                    'estado' => (string) $item['estado'],
                    'origem' => static::ORIGEM_PROVEDOR,
                    'pf' => (bool) ($item['pf'] ?? false),
                ];
            }
        }

        // O caminho DIRETO entra depois e SOBRESCREVE: se um dia a mesma cidade existir nos dois,
        // quem responde é a integração própria (sem custo de provedor, sem gate de CPF por slug),
        // e é a linha dela que o painel deve mostrar.
        foreach (CndMunicipalDiretaFonte::coberturaPorUf() as $uf => $cidades) {
            foreach ($cidades as $cidade) {
                $porUf[$uf][static::normalizar($cidade)] = [
                    'cidade' => $cidade,
                    'estado' => 'disponivel',
                    'origem' => static::ORIGEM_DIRETA,
                    'pf' => true,
                ];
            }
        }

        if ($chave === 'PF') {
            foreach ($porUf as $uf => $cidades) {
                $porUf[$uf] = array_filter($cidades, fn ($c) => $c['pf']);

                if ($porUf[$uf] === []) {
                    unset($porUf[$uf]);
                }
            }
        }

        ksort($porUf);

        foreach ($porUf as $uf => $cidades) {
            $cidades = array_values($cidades);
            usort($cidades, fn ($a, $b) => strcmp($a['cidade'], $b['cidade']));
            $porUf[$uf] = $cidades;
        }

        return $memo[$chave] = $porUf;
    }

    /**
     * Os números do cabeçalho e dos chips. Todos CONTADOS da lista fundida — nenhum é constante,
     * porque município novo entra por config e um número congelado envelheceria no primeiro.
     *
     * @return array{municipios: int, ufs: int, provedor: int, direta: int, fora_do_ar: int,
     *               requer_im: int, pf: int, pf_ufs: int, sobreposicao: list<string>}
     */
    public static function resumo(): array
    {
        $todos = collect(static::porUf())->flatten(1);
        $pf = collect(static::porUf('PF'));

        return [
            'municipios' => $todos->count(),
            'ufs' => count(static::porUf()),
            'provedor' => $todos->where('origem', static::ORIGEM_PROVEDOR)->count(),
            'direta' => $todos->where('origem', static::ORIGEM_DIRETA)->count(),
            'fora_do_ar' => $todos->where('estado', 'fora_do_ar')->count(),
            'requer_im' => $todos->where('estado', 'requer_im')->count(),
            'pf' => $pf->flatten(1)->count(),
            'pf_ufs' => $pf->count(),
            'sobreposicao' => static::sobreposicao(),
        ];
    }

    /**
     * Municípios que os DOIS caminhos alcançam (`["Piumhi/MG"]` se um dia acontecer).
     *
     * Hoje é vazio e a expectativa é que continue: o caminho direto só é raspado onde o provedor
     * não vai. Medir em vez de assumir é o que faz o painel continuar honesto sem ninguém lembrar
     * de revisá-lo — se a lista deixar de ser vazia, `porUf()` já resolve pela direta e este
     * método é o que denuncia que passamos a pagar duas vezes pela mesma cidade.
     *
     * @return list<string>
     */
    public static function sobreposicao(): array
    {
        $doProvedor = [];

        foreach (CndMunicipalFonte::coberturaPorUf() as $uf => $cidades) {
            foreach ($cidades as $item) {
                $doProvedor[$uf.':'.static::normalizar($item['cidade'])] = true;
            }
        }

        $comuns = [];

        foreach (CndMunicipalDiretaFonte::coberturaPorUf() as $uf => $cidades) {
            foreach ($cidades as $cidade) {
                if (isset($doProvedor[$uf.':'.static::normalizar($cidade)])) {
                    $comuns[] = $cidade.'/'.$uf;
                }
            }
        }

        sort($comuns);

        return $comuns;
    }

    /** Mesma normalização das duas fontes, para os mapas casarem ("São Paulo" → "sao-paulo"). */
    private static function normalizar(string $cidade): string
    {
        return CndMunicipalDiretaFonte::normalizarCidade($cidade);
    }
}
