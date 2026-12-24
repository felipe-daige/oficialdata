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
    // CEAF: 5ª fonte da família, migrada em 2026-09-04 (ficou de fora da leva original). Param
    // e shape confirmados no OpenAPI oficial + recon SEM filtro (nunca com CPF de terceiro):
    // `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md` §6.
    case CEAF = 'portal-transparencia/ceaf';
    case GARANTIA_SAFRA = 'portal-transparencia/garantia-safra';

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
            self::CEAF => 'ceaf',
            self::GARANTIA_SAFRA => 'safra-codigo-por-cpf-ou-nis',
        };
    }

    /** Nome EXATO do parâmetro de query do documento do alvo. */
    public function paramAlvo(): string
    {
        return match ($this) {
            self::CEIS, self::CNEP => 'codigoSancionado',
            self::CEPIM, self::LENIENCIA => 'cnpjSancionado',
            self::CEAF => 'cpfSancionado',
            self::GARANTIA_SAFRA => 'codigo',
        };
    }

    /** CEAF e Garantia-Safra consultam apenas pessoas físicas. */
    public function aceitaCpf(): bool
    {
        return $this === self::CEIS || $this === self::CNEP || $this->apenasCpf();
    }

    /**
     * CEAF cadastra SERVIDOR (pessoa física) — CNPJ nunca é alvo válido, o oposto de CEPIM/
     * leniência (CNPJ-only). Sem isto, um CNPJ de 14 dígitos passaria batido pelo guard de
     * `aceitaCpf()` (que só sabe dizer "aceita PF também", não "só aceita PF").
     */
    public function apenasCpf(): bool
    {
        return $this === self::CEAF || $this === self::GARANTIA_SAFRA;
    }

    /** @return 'ceis_cnep'|'cepim'|'leniencia'|'ceaf'|'garantia_safra' */
    public function familia(): string
    {
        return match ($this) {
            self::CEIS, self::CNEP => 'ceis_cnep',
            self::CEPIM => 'cepim',
            self::LENIENCIA => 'leniencia',
            self::CEAF => 'ceaf',
            self::GARANTIA_SAFRA => 'garantia_safra',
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
            self::CEAF => 'ceaf',
            self::GARANTIA_SAFRA => 'garantia_safra',
        };
    }
}
