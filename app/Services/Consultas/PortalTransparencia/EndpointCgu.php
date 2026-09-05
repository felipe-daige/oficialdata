<?php

namespace App\Services\Consultas\PortalTransparencia;

/**
 * Slug InfoSimples → endpoint da API oficial da CGU. Fonte única do mapa medido em 2026-09-03
 * (spec §3). 🔴 O param do alvo NÃO é o mesmo nos 4: CEIS/CNEP usam `codigoSancionado`,
 * CEPIM/leniência usam `cnpjSancionado`. Param errado é IGNORADO em silêncio pela API e devolve a
 * primeira página GLOBAL do acervo — por isso este mapa é exato e obrigatório.
 */
enum EndpointCgu: string
{
    case CEIS = 'portal-transparencia/ceis';
    case CNEP = 'portal-transparencia/cnep';
    case CEPIM = 'portal-transparencia/cepim';
    case LENIENCIA = 'portal-transparencia/leniencia';

    public static function deSlug(string $slug): ?self
    {
        return self::tryFrom($slug);
    }

    /** Path relativo a `…/api-de-dados`. */
    public function path(): string
    {
        return match ($this) {
            self::CEIS => 'ceis',
            self::CNEP => 'cnep',
            self::CEPIM => 'cepim',
            self::LENIENCIA => 'acordos-leniencia',
        };
    }

    /** Nome EXATO do parâmetro de query do documento do alvo. */
    public function paramAlvo(): string
    {
        return match ($this) {
            self::CEIS, self::CNEP => 'codigoSancionado',
            self::CEPIM, self::LENIENCIA => 'cnpjSancionado',
        };
    }

    /** CEIS/CNEP indexam por CPF e CNPJ; CEPIM/leniência são CNPJ-only. */
    public function aceitaCpf(): bool
    {
        return $this === self::CEIS || $this === self::CNEP;
    }

    /** @return 'ceis_cnep'|'cepim'|'leniencia' */
    public function familia(): string
    {
        return match ($this) {
            self::CEIS, self::CNEP => 'ceis_cnep',
            self::CEPIM => 'cepim',
            self::LENIENCIA => 'leniencia',
        };
    }

    /** Chave da Fonte correspondente (para custo/observabilidade). */
    public function chaveFonte(): string
    {
        return match ($this) {
            self::CEIS => 'ceis',
            self::CNEP => 'cnep',
            self::CEPIM => 'cepim',
            self::LENIENCIA => 'leniencia',
        };
    }
}
