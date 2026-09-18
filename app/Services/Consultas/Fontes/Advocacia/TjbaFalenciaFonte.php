<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão de Recuperação Judicial, Falência e Concordata de 1º grau (`modeloCertidao` `4`).
 *
 * 🔴 **Não confundir com "Insolvência" (`modeloCertidao` `5`), e não vender as duas.** O rol de
 * modelos muda conforme o tipo de pessoa: escolhendo Jurídica, o portal oferece `4` (Recup.
 * Judicial/Falência/Concordata) e `5` (Insolvência) — mas medidos no mesmo alvo em 2026-09-17, os
 * dois devolveram **a mesma e única ocorrência** (processo `80008796320228050201`, Recuperação
 * Judicial, Porto Seguro). Para PJ eles respondem a mesma pergunta, e oferecer os dois seria
 * cobrar duas vezes pela mesma resposta. O `5` fica de fora do catálogo de propósito.
 */
class TjbaFalenciaFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_falencia';
    }

    protected function modelo(): string
    {
        return '4';
    }

    /**
     * Para PF o produto é o mesmo e o modelo é outro: `5` (Insolvência). O portal separa assim
     * porque empresa "quebra" e pessoa fica "insolvente" — a pergunta do comprador é a mesma.
     * Medido em 2026-09-17: `4` não existe no rol de PF, e `5` responde na lista cível.
     */
    protected function modeloPf(): ?string
    {
        return '5';
    }

    protected function instancia(): string
    {
        return 'primeiro_grau';
    }

    protected function objeto(): string
    {
        return 'recuperação judicial, falência e concordata';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return $pf ? '/INSOLV.NCIA CIVIL/u' : '/CONCORDATA, FAL.NCIA/u';
    }
}
