<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão Eleitoral de 2º grau (`modeloCertidao` `3`) — **só PF**.
 *
 * ⚠️ Some do `<select>` no instante em que se escolhe Pessoa Jurídica, o que foi conferido no DOM
 * antes de a fonte existir. Medida em 2026-09-17: 1,6 s, e o 2º grau não publica relação de
 * processos (ver `TjbaDistribuicaoFonteBase::divergencia()`).
 */
class TjbaEleitoralSegundoGrauFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_eleitoral_2g';
    }

    protected function modelo(): string
    {
        return '';
    }

    protected function modeloPf(): ?string
    {
        return '3';
    }

    protected function instancia(): string
    {
        return 'segundo_grau';
    }

    protected function objeto(): string
    {
        return 'matéria eleitoral em 2º grau';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/PARA FINS ELEITORAIS/u';
    }
}
