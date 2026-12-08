<?php

namespace App\Support\Api;

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;

/**
 * As APIs ABERTAS agrupadas como a documentação as mostra (`CategoriaApi::secoes`), com o par de
 * preço de cada uma. Fonte única do Guia das APIs (`GuiaApisPdf`), o PDF canônico da API: uma API
 * aberta amanhã entra nele sem ninguém escrever lista.
 *
 * Preço: Padrão e Atacado da escada de volume da vitrine (`PrecoVitrineApi::de`). Quando a vitrine não
 * publica par (cadeia dominial, que é orçada pelo cartório), cai na taxa de cartório quando há
 * uma, senão no menor preço de tabela da spec, marcado "a partir de".
 *
 * Órgão: o mesmo de `EspecificacaoApi::orgao()` (marca de `config/orgaos.php`), que o guia mostra
 * com a logo de `orgaos/pdf/`. {@see grupos()} junta as APIs de um mesmo órgão.
 */
final class CatalogoGuiaApis
{
    /**
     * @return array<string, array{label: string, apis: list<array{slug: string, nome: string, avulso: ?float, atacado: ?float, emolumento: bool, a_partir: bool, beta: bool, orgao: string, sigla: ?string, logo: ?string}>}>
     */
    public static function secoes(): array
    {
        $abertas = [];
        foreach (app(CatalogoApisProprias::class)->publicas() as $spec) {
            if ($spec->integravel()) {
                $abertas[$spec->slug()] = $spec;
            }
        }

        $out = [];
        foreach (CategoriaApi::secoes($abertas) as $chave => $secao) {
            $apis = array_values(array_map(self::linha(...), $secao['specs']));
            $out[$chave] = ['label' => (string) $secao['label'], 'apis' => $apis];
        }

        return $out;
    }

    /**
     * Quantas APIs custam cada par de preço, do mais comum ao mais raro (cartório à parte).
     *
     * @param  array<string, array{label: string, apis: list<array<string, mixed>>}>  $secoes
     * @return list<array{avulso: float, atacado: float, total: int, nomes: list<string>}>
     */
    public static function faixas(array $secoes): array
    {
        $faixas = [];
        foreach ($secoes as $secao) {
            foreach ($secao['apis'] as $api) {
                if ($api['emolumento'] || $api['avulso'] === null || $api['atacado'] === null || $api['a_partir']) {
                    continue;
                }
                $chave = number_format($api['avulso'], 2, '.', '').'|'.number_format((float) $api['atacado'], 2, '.', '');
                $faixas[$chave] ??= ['avulso' => $api['avulso'], 'volume' => (float) ($api['volume'] ?? $api['avulso']), 'atacado' => (float) $api['atacado'], 'total' => 0, 'nomes' => []];
                $faixas[$chave]['total']++;
                $faixas[$chave]['nomes'][] = $api['nome'];
            }
        }
        usort($faixas, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $faixas;
    }

    /**
     * As APIs de uma família juntas por órgão, na ordem da sigla: o guia mostra a logo uma vez e as
     * consultas embaixo. Órgão com sigla (TJMG, TRF6) agrupa pela sigla, porque a mesma casa aparece
     * com nomes ligeiramente diferentes conforme a spec; o nome da consulta perde a sigla repetida.
     *
     * @param  list<array<string, mixed>>  $apis
     * @return list<array{sigla: ?string, nome: string, logo: ?string, apis: list<array<string, mixed>>}>
     */
    public static function grupos(array $apis): array
    {
        $grupos = [];
        foreach ($apis as $api) {
            $chave = $api['sigla'] ?? $api['orgao'];
            $grupos[$chave] ??= ['sigla' => $api['sigla'], 'nome' => $api['orgao'], 'logo' => $api['logo'], 'apis' => []];
            $grupos[$chave]['logo'] ??= $api['logo'];
            $grupos[$chave]['apis'][] = ['nome_curto' => self::semSigla((string) $api['nome'], $api['sigla'])] + $api;
        }
        uasort($grupos, fn ($a, $b) => strcoll((string) ($a['sigla'] ?? $a['nome']), (string) ($b['sigla'] ?? $b['nome'])));

        return array_values($grupos);
    }

    /** "Processos judiciais: TJMG 1º grau" no grupo TJMG vira "Processos judiciais: 1º grau". */
    private static function semSigla(string $nome, ?string $sigla): string
    {
        if ($sigla === null || ! preg_match('/^(TJ|TRF|TRT)/', $sigla)) {
            return $nome;
        }
        $curto = trim((string) preg_replace('/\s*\b'.preg_quote($sigla, '/').'\b\s*/u', ' ', $nome));
        $curto = (string) preg_replace(['/\s+([,:])/u', '/[:,]\s*$/u', '/:\s*,/u', '/\s{2,}/u'], ['$1', '', ':', ' '], $curto);

        return $curto !== '' ? $curto : $nome;
    }

    /** @return array{nome: string, sigla: ?string, logo: ?string} */
    private static function orgao(EspecificacaoApi $spec): array
    {
        $orgao = $spec->orgao();
        $nome = trim((string) $orgao['nome']);
        $sigla = null;
        if (preg_match('/\(([^()]+)\)\s*$/u', $nome, $m)) {
            $sigla = trim($m[1]);
            $nome = trim(mb_substr($nome, 0, mb_strlen($nome) - mb_strlen($m[0])));
        } elseif (mb_strlen($nome) <= 12) {
            $sigla = $nome;
        }

        return ['nome' => $nome, 'sigla' => $sigla, 'logo' => $orgao['logo']];
    }

    /** @return array{slug: string, nome: string, avulso: ?float, atacado: ?float, emolumento: bool, a_partir: bool, beta: bool, orgao: string, sigla: ?string, logo: ?string} */
    private static function linha(EspecificacaoApi $spec): array
    {
        $par = PrecoVitrineApi::de($spec);
        $chave = (string) $spec->chaveFonte();
        $orgao = self::orgao($spec);
        $base = [
            'slug' => $spec->slug(),
            'nome' => $spec->nome(),
            'beta' => $spec->estado() === 'beta',
            'orgao' => $orgao['nome'],
            'sigla' => $orgao['sigla'],
            'logo' => $orgao['logo'],
        ];

        if ($par !== null) {
            return $base + ['avulso' => $par['avulso'], 'volume' => $par['escada']['volume'] ?? null, 'atacado' => $par['atacado'], 'emolumento' => $par['emolumento'], 'a_partir' => false];
        }

        // Cadeia dominial: sem escada na vitrine, mas com a taxa da família por `PrecoOnr`.
        if (in_array($chave, PrecoOnr::FONTES_COM_TAXA, true)) {
            return $base + [
                'avulso' => PrecoOnr::taxaAvulsaApi($chave) ?: PrecoOnr::taxaAvulsaApi('registradores_certidao'),
                'volume' => PrecoOnr::taxaDaFaixa($chave, 'volume') ?? PrecoOnr::taxaDaFaixa('registradores_certidao', 'volume'),
                'atacado' => PrecoOnr::taxaDaFaixa($chave, 'atacado') ?? PrecoOnr::taxaDaFaixa('registradores_certidao', 'atacado'),
                'emolumento' => true,
                'a_partir' => false,
            ];
        }

        // Preço por UF (CND estadual unificada): "desde", no Padrão e no Atacado, pelo mesmo cálculo
        // da fatura (`FaixaPrecoApi`) em cada UF que a spec publica.
        $tabela = array_filter($spec->precos(), fn ($p) => is_numeric($p) && $p > 0);
        $atacados = [];
        $volumes = [];
        foreach (array_keys($tabela) as $uf) {
            try {
                $escadaUf = FaixaPrecoApi::escada($chave, ['uf' => $uf, 'canal' => MargemOnrResolver::CANAL_API]);
                $volumes[] = $escadaUf['volume'];
                $atacados[] = $escadaUf['atacado'];
            } catch (\LogicException) {
                // UF sem faixa: fica de fora do "desde".
            }
        }

        return $base + [
            'avulso' => $tabela === [] ? null : (float) min($tabela),
            'volume' => $volumes === [] ? null : (float) min($volumes),
            'atacado' => $atacados === [] ? null : (float) min($atacados),
            'emolumento' => false,
            'a_partir' => $tabela !== [] && min($tabela) !== max($tabela),
        ];
    }
}
