<?php

namespace App\Services\Rfb;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Leitura da lista curada `cnpj_indexavel` (banco `rfb`) para o sitemap de empresas.
 *
 * Tudo aqui degrada para "lista vazia": o banco `rfb` é opcional por construção (não existe no
 * ambiente de teste, some se a carga nunca rodou), e um sitemap vazio é inofensivo — um 500 no
 * sitemap faz o Search Console acusar erro na propriedade inteira.
 */
class CnpjIndexavel
{
    public function disponivel(): bool
    {
        return Cache::remember(SincronizacaoCnpjIndexavel::CACHE_DISPONIVEL, now()->addMinutes(10), function () {
            try {
                return DB::connection('rfb')->selectOne(
                    "select to_regclass('public.".SincronizacaoCnpjIndexavel::VIEW."') is not null as existe",
                )->existe === true;
            } catch (\Throwable) {
                return false;
            }
        });
    }

    public function total(): int
    {
        return $this->disponivel()
            ? (int) DB::connection('rfb')->table(SincronizacaoCnpjIndexavel::VIEW)->count()
            : 0;
    }

    /** @return list<string> CNPJs da página, na ordem de relevância (maior capital primeiro) */
    public function pagina(int $pagina, int $tamanho): array
    {
        if (! $this->disponivel() || $pagina < 1) {
            return [];
        }

        $inicio = ($pagina - 1) * $tamanho;

        return DB::connection('rfb')->table(SincronizacaoCnpjIndexavel::VIEW)
            ->whereBetween('posicao', [$inicio + 1, $inicio + $tamanho])
            ->orderBy('posicao')
            ->pluck('cnpj')
            ->map(fn ($cnpj) => trim((string) $cnpj))
            ->all();
    }

    /** Fim da carga publicada — é o `lastmod` honesto: o dado foi renovado nesse dia. */
    public function publicadaEm(): ?CarbonImmutable
    {
        if (! $this->disponivel()) {
            return null;
        }

        $tabela = app(SincronizacaoCnpjIndexavel::class)->tabelaPublicada();
        $fim = $tabela === null ? null : DB::connection('rfb')->table('rfb_carga')
            ->where('tabela', $tabela)
            ->whereNotNull('terminada_em')
            ->orderByDesc('id')
            ->value('terminada_em');

        return $fim === null ? null : CarbonImmutable::parse($fim);
    }
}
