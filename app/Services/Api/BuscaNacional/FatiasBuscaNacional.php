<?php

namespace App\Services\Api\BuscaNacional;

use App\Services\Consultas\FonteRegistry;

/**
 * Fatias da busca processual nacional: as fontes agrupadas por SISTEMA (`provider()`).
 *
 * 🔴 Existe porque a busca não cabe num job só. O motor roda as fontes do alvo em sequência com teto
 * de 900 s (`retry_after` 1000 − 100), e lotes de 14 tribunais já levaram de 78 s a 1.084 s em
 * produção. Cada fatia vira um job da MESMA cadeia (sequencial, não paralela): a gravação do
 * resultado (`PersistenciaCnpj::gravar`) lê e regrava a linha do alvo sem trava, então duas fatias
 * do mesmo alvo em paralelo apagariam o bloco uma da outra.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §5.
 */
final class FatiasBuscaNacional
{
    /**
     * @param  list<string>  $fontes
     * @return list<list<string>> na ordem da primeira ocorrência de cada sistema (a CEAT em pedaços); nunca vazia
     */
    public static function de(array $fontes): array
    {
        $registry = app(FonteRegistry::class);
        $grupos = [];

        foreach ($fontes as $chave) {
            $provider = (string) ($registry->get($chave)?->provider() ?? $chave);
            // Os graus do TJBA têm captcha e teto de tempo próprios, mesmo no provider 2.x.
            $grupo = str_starts_with($chave, 'tjba_pje_') ? 'tjba_pje' : $provider;
            $grupos[$grupo][] = $chave;
        }

        // CEAT Digital (13/11/2026): as 24 regiões são o mesmo sistema, mas 24 emissões de 9–29 s
        // num job só passariam do teto de 900 s. Vão em pedaços de `ceat_por_fatia`.
        $fatias = [];
        // A física (16/11/2026) é mais lenta — robô, residencial, WAF — e vai em pedaços menores.
        $porFatia = [
            'pje_certidoes' => max(1, (int) config('api.busca_nacional.ceat_por_fatia', 8)),
            'ceat_direta' => max(1, (int) config('api.busca_nacional.ceat_fisica_por_fatia', 2)),
            // Um grau do PJe do TJBA já leva até ~850 s (partição por data, captcha por busca): os dois
            // no mesmo job passavam do `retry_after` e a fila reentregava a fatia (lote 1170, 23/11/2026).
            'tjba_pje' => 1,
        ];
        foreach ($grupos as $provider => $chaves) {
            $tamanho = $porFatia[$provider] ?? null;
            foreach ($tamanho !== null ? array_chunk($chaves, $tamanho) : [$chaves] as $pedaco) {
                $fatias[] = $pedaco;
            }
        }

        return $fatias;
    }
}
