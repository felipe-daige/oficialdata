<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão Criminal dos Juizados Especiais (`modeloCertidao` `2`) — **só PF**.
 *
 * 🔴 **PJ fica de fora por DEFEITO da origem, não por falta de modelo.** No ramo de pessoa
 * jurídica o `modeloCertidao` é IGNORADO: medido em 2026-09-17 no mesmo alvo e polo, cível e
 * criminal devolveram os MESMOS 5.310 processos, todos cíveis, sempre em `viewCertidaoCivelList`.
 * Vender aquilo como certidão criminal acusaria de crime quem só tem ação de consumo.
 *
 * 🟢 **Em PF o defeito não aparece:** a resposta vem em `viewCertidaoCriminalList` e a cível vem em
 * `viewCertidaoCivelList` — campos distintos, modelo honrado. ⚠️ Provado sobre alvo LIMPO (as duas
 * relações vazias): o que está medido é que o ramo mira o campo certo, não que popule certo um alvo
 * com processos. Fica em janela de admin com as demais.
 */
class TjbaJuizadoCriminalFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_juizado_criminal';
    }

    protected function modelo(): string
    {
        return '';
    }

    protected function modeloPf(): ?string
    {
        return '2';
    }

    protected function instancia(): string
    {
        return 'juizado';
    }

    protected function objeto(): string
    {
        return 'ações criminais nos Juizados Especiais';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/A..ES CRIMINAIS\s*.\s*JUIZADOS ESPECIAIS/u';
    }
}
