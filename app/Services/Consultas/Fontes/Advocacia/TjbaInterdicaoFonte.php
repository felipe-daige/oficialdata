<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão de Interdição / Curatela de 1º grau (`modeloCertidao` `10`) — **só PF**.
 *
 * Mede a capacidade civil da pessoa, que é o que interessa antes de um negócio assinado por ela.
 * Medida em 2026-09-17: 0,1 s, relação própria (`viewCertidaoCuratelaList`).
 */
class TjbaInterdicaoFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_interdicao';
    }

    protected function modelo(): string
    {
        return '';
    }

    protected function modeloPf(): ?string
    {
        return '10';
    }

    protected function instancia(): string
    {
        return 'primeiro_grau';
    }

    protected function objeto(): string
    {
        return 'interdição e curatela';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/INTERDI..O\s*\/\s*CURATELA/u';
    }
}
