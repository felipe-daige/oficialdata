<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão de Inventário / Arrolamento de 1º grau (`modeloCertidao` `3`) — **só PF**.
 *
 * O rol de modelos muda com o tipo de pessoa: `3` só aparece quando se escolhe Pessoa Física, e
 * para PJ o mesmo número é outra coisa. Por isso `modelo()` devolve vazio — `aceitaPessoa()` deriva
 * disso e a fonte não chega a aparecer para empresa.
 *
 * Medido em 2026-09-17: responde em 0,1 s e popula relação PRÓPRIA (`viewCertidaoInventarioList`),
 * o que prova que o modelo é honrado — diferente do juizado de PJ, que ignora o seu.
 */
class TjbaInventarioFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_inventario';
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
        return 'primeiro_grau';
    }

    protected function objeto(): string
    {
        return 'inventário e arrolamento';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/INVENT.RIO\s*.\s*ARROLAMENTO/u';
    }
}
