<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP — 2º grau, lido direto do e-SAJ público (`esaj.tjsp.jus.br/cposg`), R$ 0,00.
 *
 * Gêmea gratuita de `TjspSegundoGrauFonte` (InfoSimples, R$ 0,20), e o outro acervo do mesmo
 * portal: `cposg` é um sistema separado do `cpopg`, com URL, campos e paginação próprios — por
 * isso é uma classe irmã e não um parâmetro.
 *
 * ## Medido em 2026-09-01 — o smoke que autoriza esta classe a existir
 *
 * `curl` puro do próprio `app-1` (host alemão), sem proxy, sem login e sem captcha, no
 * `2210819-07.2025.8.26.0000` e no `2045349-55.2024.8.26.0000`: `200`, ficha com número, classe,
 * assunto, seção, órgão julgador, relator, valor da ação, partes e advogados.
 *
 * ## As três diferenças que custaram tentativa (não redescobrir)
 *
 * 1. 🔴 **Os campos do formulário têm OUTROS nomes.** O `cpopg` prefixa com `dadosConsulta.`; aqui
 *    é `dePesquisaNuUnificado`/`dePesquisa`, mais `localPesquisa.cdLocal=-1` (o combo "todos os
 *    foros"). Mandar o conjunto do 1º grau devolve o formulário de volta com `200` — parece
 *    resposta e não é. Tratado em `EsajProvider::buscarPorNumero`.
 * 2. 🔴 **A ficha vem SEM movimentação nenhuma.** O portal carrega os atos por AJAX, de 5 em 5,
 *    em `carregarMovimentacoesAjax.do?cdProcesso=…&cursor=…`, e cada página só entrega o cursor da
 *    seguinte. Ficha com 0 atos, 4 páginas, 19 atos no processo medido. Parar na primeira página
 *    devolveria exatamente a janela de 5 da fonte paga. Tratado em
 *    `EsajProvider::comMovimentacoesDoSegundoGrau`.
 * 3. 🔴 **A origem INDEXA por documento — quem não lia era o nosso parser.** Este item dizia o
 *    contrário e mantinha `aceitaBuscaPorDocumento()` em `false`; corrigido em 2026-09-06, e o
 *    docblock só alcançou o código em 2026-09-08 (auditoria do lote 570). A medição de 2026-09-01
 *    usou o `02558157000162`, que tem 1.000 processos no 1º grau e **nenhum** em 2ª instância: um
 *    alvo negativo virou uma afirmação sobre o índice. O defeito real era o regex de
 *    `ProcessoParser::itensDaRelacao` exigindo `processo.foro`, que a 2ª instância não tem — a
 *    página chegava certa, com 493 processos declarados, e casávamos 0 de 25 âncoras.
 *
 *    Refeito com o `29979036000140` (alvo que a fonte PAGA já achara, lote 585): o `cposg` declara
 *    **493 processos** contra os 125 da paga, a R$ 0,00 e ~0,1 s. Por isso `tjsp_segundo_grau`
 *    saiu da prateleira e este card é o do 2º grau — ver `$fontesPesquisaProcessual` em
 *    `config/advocacia.php`.
 *
 *    ⚠️ Conferido de novo em 2026-09-08 com o CPF `89795237853`: `200` em 1 s, **1 processo**
 *    (Agravo de Instrumento `2149311-60.2025.8.26.0000`) — o mesmo alvo em que a fonte paga gastou
 *    18 tentativas e estornou sem entregar nada.
 *
 * O nome do campo muda, o resto não: o mesmo `ProcessoParser` lê a ficha, porque `relator` e
 * `órgão julgador` entram como candidatos de `juiz` e `vara`.
 */
class TjspEsajSegundoGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjsp_esaj_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de São Paulo';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual de São Paulo. */
    public function tribunaisAtendidos(): array
    {
        return ['8.26'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }

    /**
     * ✅ `true` desde 2026-09-06 — **correção de uma medição, não mudança de contrato da origem**.
     *
     * Esta função devolvia `false` porque em 2026-09-01 o `cposg` respondeu "Não existem
     * informações disponíveis" a `cbPesquisa=DOCPARTE` com o CNPJ `02558157000162`. A medição
     * estava certa e a CONCLUSÃO estava errada: aquele CNPJ tem 1.000 processos no `cpopg` e
     * nenhum em 2ª instância — ter muita coisa no 1º grau não implica ter recurso. Um único alvo
     * negativo virou "a origem não indexa por documento".
     *
     * Refeito em 2026-09-06 com o `29979036000140`, escolhido justamente por ser um alvo que a
     * fonte PAGA já havia encontrado (lote 585, 24 registros): o `cposg` devolveu **493 processos
     * encontrados** e 25 âncoras na página 1. O índice sempre existiu — quem não lia era o nosso
     * `ProcessoParser`, que exigia `processo.foro` na âncora (2ª instância não tem foro) e
     * procurava o total num `id` que só o 1º grau publica.
     *
     * Comparação com a paga no mesmo documento: 493 processos contra 125 (5 páginas × 25),
     * R$ 0,00 contra R$ 0,20 por página, ~0,1 s contra ~3,5 s — e sem o `609` que trava por alvo.
     *
     * ⚠️ A lição que fica no lugar da regra antiga: **negativo em um alvo não mede um índice.**
     * Para declarar que uma origem não indexa por documento, o alvo do teste precisa ser um que
     * comprovadamente TEM acervo naquele grau.
     *
     * 🔴 **CORRIGIDO em 2026-09-11 o que estes docblocks diziam sobre o `02558157000162`.**
     *
     * Ele aparece acima como "alvo com 1.000 processos no 1º grau e NENHUM em 2ª instância", o que
     * sustentava tanto a medição de 2026-09-01 quanto o "vazio honesto" da conferência #2. As duas
     * coisas eram o mesmo defeito da ORIGEM: o `cposg` não acha parte por documento começado em
     * **zero** — medido em 9 CNPJs (Banco do Brasil, Telefônica, TIM, Ambev, B3, PagSeguro, Gol,
     * Azul, Banco Pan), em qualquer grafia, contra 9 controles sem zero que respondem normalmente.
     * De quebra: aquele CNPJ é da **Telefônica**, não do Bradesco.
     *
     * Quem trata isso é `EsajProvider::cegoParaZeroAEsquerda()`, com alvo de controle, devolvendo
     * INDETERMINADO em vez de "nada consta". Ver `docs/verticais/advocacia/conferencia-tribunais.md`.
     */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }
}
