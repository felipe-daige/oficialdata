<?php

namespace App\Services\Api\BuscaNacional;

use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\Uf;
use Illuminate\Support\Facades\Cache;

/**
 * Onde a busca processual nacional pesquisa, por estado e por tipo de documento — o mapa e a tabela
 * da página da documentação (pedido do Felipe, 12/11/2026).
 *
 * 🔴 O dado sai da MESMA composição que o aceite e o orçamento usam
 * (`EspecificacaoBuscaProcessualNacional::fontesPara`), menos `api.busca_nacional.fontes_fora`. Uma
 * lista escrita à mão na página prometeria tribunal que a busca não roda — ou esconderia um que
 * entrou. O usuário `0` dá a visão de cliente: o catálogo não libera nada por conta aqui.
 *
 * Federal pinta a REGIÃO (`TribunalCnj::ufs`: TRF4 → PR, SC, RS), e o TRF aparece na tabela em
 * cada UF que alcança, porque a pergunta de quem lê é "o estado do meu cliente entra?". A cor
 * `estadual` vence `federal` na mesma UF: o TJ é o acervo maior.
 *
 * Cache de 10 min: a composição custa ~0,5 s (avalia a prova de cada fonte) e a página é pública.
 * Tirar ou devolver um tribunal em `fontes_fora` muda a chave e aparece na hora.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md.
 */
class CoberturaBuscaNacional
{
    private const TIPOS = ['PJ', 'PF'];

    public const ROTULO_CEAT = 'CEAT Digital';

    /** TRT pesquisado só pela CEAT do acervo físico (16/11/2026). */
    public const ROTULO_CEAT_FISICA = 'CEAT física';

    /** TRT pesquisado pelas duas: o acervo do PJe e o anterior a ele. */
    public const ROTULO_CEAT_AMBAS = 'CEAT Digital e física';

    public function __construct(private readonly ComposicaoVarreduraJudicial $composicao) {}

    /**
     * @return array{
     *     tipos: array<string, array{ufs: array<string, string>, pesquisas: int, tribunais: int, estados: int}>,
     *     linhas: list<array{uf: string, estado: string, tribunal: string, esfera: string, PJ: ?string, PF: ?string, fora: bool}>
     * }
     */
    public function montar(): array
    {
        $fora = array_values((array) config('api.busca_nacional.fontes_fora', []));
        sort($fora);

        return Cache::remember(
            'api:busca-nacional:cobertura:v7:'.md5(implode(',', $fora).'|'.implode(',', $this->regioesCeat($fora)).'|'.implode(',', $this->regioesCeatFisica($fora))),
            600,
            fn () => $this->calcular($fora),
        );
    }

    /** @param list<string> $fora */
    private function calcular(array $fora): array
    {
        // [uf][segmento] => ['PJ' => [graus], 'PF' => [graus], 'fora' => bool]
        $mapa = [];
        $tipos = [];

        foreach (self::TIPOS as $tipo) {
            // Por FONTE, não por grau: é o que a lista `tribunais` da resposta traz (TJGO 1º e 2º = 1).
            $pesquisas = 0;
            // Tribunais DIFERENTES (20/11/2026): o card dizia "97 tribunais" e eram 97 pesquisas — o TJBA
            // sozinho tem seis (sistema × grau), e a CEAT digital e a física do mesmo TRT são duas.
            $segmentos = [];
            foreach ((array) ($this->composicao->paraPessoa($tipo, 0, $fora)['cobertura'] ?? []) as $linha) {
                $foraDaBusca = in_array((string) $linha['chave'], $fora, true);
                $graus = array_map('intval', (array) ($linha['graus'] ?? []));
                if (! $foraDaBusca) {
                    $pesquisas++;
                    foreach ((array) ($linha['tribunais'] ?? []) as $segmento) {
                        $segmentos[(string) $segmento] = true;
                    }
                }

                // A fonte que declara escopo no catálogo pinta só ele: o TRF2 1º grau é uma SEÇÃO por
                // fonte (JFRJ), e o segmento `4.02` pintaria o ES que a busca não pesquisa (16/11/2026).
                $escopo = (array) config('advocacia.catalogo_fontes.'.$linha['chave'].'.uf_escopo', []);

                foreach ((array) ($linha['tribunais'] ?? []) as $segmento) {
                    $segmento = (string) $segmento;
                    $ufs = TribunalCnj::ufs($segmento);
                    foreach ($escopo === [] ? $ufs : array_intersect($ufs, $escopo) as $uf) {
                        $celula = &$mapa[$uf][$segmento];
                        $celula ??= ['PJ' => [], 'PF' => [], 'fora' => false];
                        if ($foraDaBusca) {
                            $celula['fora'] = true;
                        } else {
                            $celula[$tipo] = array_values(array_unique(array_merge($celula[$tipo], $graus)));
                        }
                        unset($celula);
                    }
                }
            }
            // CEAT Digital (13/11/2026): uma pesquisa por região, nas UFs que o TRT cobre. Entra na
            // tabela, não pinta o mapa — o mapa diz onde há TJ ou TRF.
            foreach ($this->regioesCeat($fora) as $trt) {
                $pesquisas++;
                $segmento = '5.'.str_pad((string) $trt, 2, '0', STR_PAD_LEFT);
                $segmentos[$segmento] = true;
                foreach ($this->ufsDoTrt($trt) as $uf) {
                    $celula = &$mapa[$uf][$segmento];
                    $celula ??= ['PJ' => [], 'PF' => [], 'fora' => false, 'ceat' => true];
                    $celula[$tipo] = [0];
                    unset($celula);
                }
            }
            // CEAT física (16/11/2026): mesma linha do TRT, marcada para o rótulo dizer qual acervo.
            foreach ($this->regioesCeatFisica($fora) as $trt) {
                $pesquisas++;
                $segmento = '5.'.str_pad((string) $trt, 2, '0', STR_PAD_LEFT);
                $segmentos[$segmento] = true;
                foreach ($this->ufsDoTrt($trt) as $uf) {
                    $celula = &$mapa[$uf][$segmento];
                    $celula ??= ['PJ' => [], 'PF' => [], 'fora' => false, 'ceat' => true];
                    $celula['fisica'] = true;
                    $celula[$tipo] = [0];
                    unset($celula);
                }
            }
            $tipos[$tipo] = ['pesquisas' => $pesquisas, 'tribunais' => count($segmentos)];
        }

        ksort($mapa);
        $linhas = [];
        foreach (self::TIPOS as $tipo) {
            $tipos[$tipo]['ufs'] = [];
        }

        foreach ($mapa as $uf => $porTribunal) {
            // TJ (e TJM, `9.`) antes do TRF dentro da UF.
            $estadual = fn (string $s) => str_starts_with($s, '8.') || str_starts_with($s, '9.');
            uksort($porTribunal, fn ($a, $b) => [! $estadual($a), $a] <=> [! $estadual($b), $b]);
            foreach ($porTribunal as $segmento => $celula) {
                $ceat = (bool) ($celula['ceat'] ?? false);
                $rotuloCeat = $this->rotuloCeat($celula, $fora, (int) substr($segmento, 2));
                $esfera = match (true) {
                    $ceat => 'trabalhista',
                    $estadual($segmento) => 'estadual',
                    default => 'federal',
                };
                $algum = $celula['PJ'] !== [] || $celula['PF'] !== [];
                $linhas[] = [
                    'uf' => $uf,
                    'estado' => Uf::nome($uf),
                    'tribunal' => $ceat ? 'TRT'.(int) substr($segmento, 2) : TribunalCnj::sigla($segmento),
                    'esfera' => $esfera,
                    'PJ' => $ceat ? ($celula['PJ'] !== [] ? $rotuloCeat : null) : $this->rotuloGraus($celula['PJ']),
                    'PF' => $ceat ? ($celula['PF'] !== [] ? $rotuloCeat : null) : $this->rotuloGraus($celula['PF']),
                    // Fora só quando NADA do tribunal roda: o TJBA perdeu o Projudi, mas segue com SAJ e PJe.
                    'fora' => $celula['fora'] && ! $algum,
                ];

                foreach (self::TIPOS as $tipo) {
                    if (! $ceat && $celula[$tipo] !== [] && ($tipos[$tipo]['ufs'][$uf] ?? null) !== 'estadual') {
                        $tipos[$tipo]['ufs'][$uf] = $esfera;
                    }
                }
            }
        }

        foreach (self::TIPOS as $tipo) {
            ksort($tipos[$tipo]['ufs']);
            $tipos[$tipo] = [
                'ufs' => $tipos[$tipo]['ufs'],
                'pesquisas' => $tipos[$tipo]['pesquisas'],
                'tribunais' => $tipos[$tipo]['tribunais'],
                'estados' => count($tipos[$tipo]['ufs']),
            ];
        }

        return ['tipos' => $tipos, 'linhas' => $linhas];
    }

    /**
     * Regiões da CEAT Digital que a busca consulta: as mesmas de `fontesPara` (chave ligada, gate da
     * direta, menos `fontes_fora`).
     *
     * @param  list<string>  $fora
     * @return list<int>
     */
    private function regioesCeat(array $fora): array
    {
        if (! config('api.busca_nacional.ceat_digital', false)) {
            return [];
        }
        $registry = app(\App\Services\Consultas\FonteRegistry::class);

        return array_values(array_map(
            fn (string $chave) => (int) substr($chave, strlen(\App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte::PREFIXO)),
            array_filter(
                \App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte::chaves(),
                fn (string $chave) => ! in_array($chave, $fora, true) && ($registry->get($chave)?->pronta() ?? false),
            ),
        ));
    }

    /**
     * Regiões da CEAT física que a busca consulta: as mesmas de `fontesPara` (chave ligada, gate da
     * `ceat_trt_direta`, menos `fontes_fora`). O caminho por TRT a matriz decide no aceite.
     *
     * @param  list<string>  $fora
     * @return list<int>
     */
    private function regioesCeatFisica(array $fora): array
    {
        if (! config('api.busca_nacional.ceat_fisica', false)) {
            return [];
        }
        $registry = app(\App\Services\Consultas\FonteRegistry::class);
        $prefixo = \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte::PREFIXO;

        return array_values(array_map(
            fn (string $chave) => (int) substr($chave, strlen($prefixo)),
            array_filter(
                \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte::chaves(),
                fn (string $chave) => ! in_array($chave, $fora, true)
                    && ($registry->get($chave)?->pronta() ?? false)
                    && $registry->get($chave)->temCaminhoProprio(),
            ),
        ));
    }

    /**
     * @param  array<string, mixed>  $celula
     * @param  list<string>  $fora
     */
    private function rotuloCeat(array $celula, array $fora, int $trt): string
    {
        if (! ($celula['fisica'] ?? false)) {
            return self::ROTULO_CEAT;
        }

        return in_array($trt, $this->regioesCeat($fora), true) ? self::ROTULO_CEAT_AMBAS : self::ROTULO_CEAT_FISICA;
    }

    /**
     * UFs da região; SP tem duas (TRT2 capital e Grande SP, TRT15 interior). Público para a tela da
     * busca na plataforma ({@see PainelBuscaNacional}) pôr a CEAT no quadrado certo.
     *
     * @return list<string>
     */
    public static function ufsDoTrt(int $trt): array
    {
        $ufs = array_keys(array_filter(\App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte::UF_TRT, fn ($n) => (int) $n === $trt));

        return in_array($trt, [2, 15], true) ? array_values(array_unique([...$ufs, 'SP'])) : $ufs;
    }

    /** @param list<int> $graus */
    private function rotuloGraus(array $graus): ?string
    {
        if ($graus === []) {
            return null;
        }
        sort($graus);

        return implode(' e ', array_map(fn (int $g) => $g.'º', $graus)).' grau';
    }
}
