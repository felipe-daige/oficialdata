<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSE — eproc oficial (1º grau), só pela saída residencial. Único sistema do tribunal: não disputa
 * número com ninguém. O 2º grau não existe aqui de propósito — o eproc dele não tem acervo.
 * Medição: docs/provedores/tjse/eproc-smokes.md. Gate `EPROC_TJSE_1G_HABILITADO`.
 */
class TjseEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjse_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjse';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Sergipe';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.25'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
