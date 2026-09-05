<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que declara o PRÓPRIO grupo, sigla e nome de origem — em vez de deixá-los espalhados em
 * listas paralelas indexadas por chave.
 *
 * ## Por que existe
 *
 * Até 2026-09-02, uma fonte processual nova precisava ser citada em OITO lugares: os portais em
 * `consultas.providers`, a classe, o registro no `AppServiceProvider`, `$fontesPublicasValidadas`,
 * `$fontesPesquisaProcessual`, `consultas.fonte_etapa` e três arrays do
 * `ResultadoDetalhePresenter` (bloco, sigla, nome por extenso). Listas paralelas divergem, e aqui
 * a divergência é visível para o cliente:
 *
 * 🔴 **As três fontes e-SAJ estavam fora de `consultas.fonte_etapa`** e caíam no default
 * `'cadastrais'`. São processuais. O grupo errado tira delas o chip "Não é certidão" — o mesmo
 * chip que existe porque o usuário 533 comprou pesquisa processual achando que levava certidão.
 *
 * 🔴 **E fora de `$fontesPesquisaProcessual`**, que é de onde saem o rótulo e o preço do grupo.
 *
 * Quem implementa este contrato passa a ser a ÚNICA verdade sobre si mesma; as listas viram
 * fallback para as fontes que ainda não o implementam. Ver `App\Support\Consultas\MetadadosFonte`,
 * que é o resolvedor que os leitores chamam.
 *
 * ⚠️ **Config continua vencendo.** `MetadadosFonte` lê `consultas.fonte_etapa` ANTES de perguntar à
 * fonte, porque config é editável sem deploy e é assim que se corrige um grupo errado às pressas.
 * A fonte é a resposta quando ninguém sobrescreveu — não um valor imutável.
 */
interface FonteAutoDescrita
{
    /** Grupo da vitrine/etapa (`consultas.fonte_etapa`), ex.: `processual`. */
    public function grupoDaVitrine(): string;

    /** Sigla curta do chip de resultado, ex.: `TJCE-1`. */
    public function siglaCurta(): string;

    /** Origem por extenso, como frase, ex.: `O Tribunal de Justiça do Ceará (TJCE)`. */
    public function origemPorExtenso(): string;
}
