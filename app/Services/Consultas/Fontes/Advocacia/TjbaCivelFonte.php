<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão Cível de 1º grau (`modeloCertidao` `1`).
 *
 * É a certidão que o portal rotula *"Certidão Cível"* e a única do 1º grau que aceita escolher o
 * polo — por isso `tipoParticipacao` existe e por isso esta é a fonte que mais sente o `504`.
 *
 * ⚠️ **É a mais pesada da família, e por larga margem.** Medida em 2026-09-17: alvo pequeno volta
 * em 0,3 s; a COELBA em polo passivo devolveu **15.423 processos em 40 s**, e nos dois polos
 * estourou o gateway. A degradação de polo do `TjbaCertidoesProvider` existe por causa dela.
 */
class TjbaCivelFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_civel';
    }

    protected function modelo(): string
    {
        return '1';
    }

    protected function instancia(): string
    {
        return 'primeiro_grau';
    }

    protected function objeto(): string
    {
        return 'ações cíveis';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/A..ES C.VEIS\s*.\s*1. GRAU/u';
    }
}
