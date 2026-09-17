<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRJ · Certidão de distribuição de **Ações Fazendárias** pelo CJE (competência `AF`).
 *
 * É a certidão que mostra execução fiscal contra a parte — o que a cível e a de falência não cobrem.
 *
 * 🔴 **O menu do portal promete "Dívida Ativa Federal"; o DOCUMENTO não.** A certidão real
 * (`2026.6936770.818-1`, Petrópolis, 2026-09-17) lista oito incisos, e os de dívida ativa são
 * *"do Estado do Rio de Janeiro"* e *"dos Municípios"* — dívida ativa da União corre na Justiça
 * Federal, não neste tribunal. Vale o que o documento diz: repetir a promessa do menu no card
 * venderia uma cobertura que a certidão não tem.
 *
 * 🔴 **Na Capital o modelo é `AFCapitalPessoa`, não `AFCapital`** — aquele é a certidão de
 * **IMÓVEIS**, e o portal aceita os dois sem reclamar até o Resumo. É a única competência com a
 * tela `/SelecionarTipo` ("Pessoa Física / Jurídica" × "Imóveis") no caminho, e é por isso que
 * `competenciaCapital()` existe na base.
 *
 * ⚠️ A finalidade é lista própria: 13 no interior (`16` *Concorrência e Licitação* é a genérica) e
 * a de 68 da Capital, onde se usa `177`, de mesmo nome.
 */
class TjrjFazendariaDiretaFonte extends TjrjDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrj_fazendaria';
    }

    protected function competencia(): string
    {
        return 'AF';
    }

    /** Ver o 🔴 do docblock: na Capital, pessoa é `AFCapitalPessoa`; `AFCapital` é imóveis. */
    protected function competenciaCapital(): string
    {
        return 'AFCapitalPessoa';
    }

    protected function finalidadeInterior(): string
    {
        return (string) config('advocacia.tjrj.finalidade_fazendaria_interior', '16');
    }

    protected function finalidadeCapital(): string
    {
        return (string) config('advocacia.tjrj.finalidade_fazendaria_capital', '177');
    }

    protected function objeto(): string
    {
        return 'ações fazendárias — execuções fiscais e dívida ativa do Estado do Rio e dos municípios';
    }

    /** O PDF real declara **`Modelo Fazendário`** no cabeçalho (`2026.6936770.818-1`, 2026-09-17). */
    protected function natureza(): string
    {
        return '/^Fazend/iu';
    }
}
