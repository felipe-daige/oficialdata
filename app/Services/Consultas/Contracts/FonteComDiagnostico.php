<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que reinterpreta algum código de erro da origem — o mesmo número significa coisas
 * diferentes em origens diferentes, e só a fonte sabe o que ele quer dizer NELA.
 *
 * Interface ORTOGONAL a `Fonte`, no padrão de `FontePaginada`/`FonteDuasEtapas`/`FonteEntregaEmail`:
 * quem não implementa continua caindo no diagnóstico GLOBAL (`DiagnosticoFonteResolver`), sem
 * mudar uma vírgula do que já rendereiza. Só implementa quem tem divergência real para declarar.
 *
 * Caso que originou (smoke pago de 2026-07-30, `receita-federal/nirf`, R$ 0,26): o `620` no GOV.BR
 * é "autorize este serviço uma vez no gov.br" (ação que existe e resolve); o `620` da Receita, na
 * certidão de imóvel rural, é "não tenho dados suficientes sobre este imóvel" (não existe portal
 * nenhum para autorizar). O texto global mandava o cliente resolver o que não tinha solução —
 * depois de pagar.
 *
 * DIVISÃO DE RESPONSABILIDADE (decidida em 2026-07-30, docs/plataforma/camada-consultas/diagnostico-por-fonte.md):
 *
 * - `normalizar()` decide o **ESTADO** (é ele que persiste o bloco em `resultado_dados`, alimenta
 *   `certidoes`/score/badge e roda uma vez, com o raw inteiro em mãos);
 * - `diagnosticoDe()` decide o **TEXTO e a AÇÃO** do card de falha, na leitura, a partir do
 *   registro fino que sobrou em `_fontes_erro` (`{origem, codigo, status, tentativas}`).
 *
 * Diagnóstico NUNCA vira veredito: recusa da origem não é apontamento contra o alvo (foi o bug do
 * `certidao_tcu` e o do falso "nada consta"). O card segue `erro_integracao`.
 */
interface FonteComDiagnostico
{
    /**
     * Como ESTA fonte interpreta um código de erro da origem. `null` = "use o diagnóstico global"
     * (é o retorno certo para todo código que a origem usa com o sentido padrão).
     *
     * Regras de redação (mesmas do diagnóstico global):
     * 1. primeiro DE QUEM é o problema, depois se adianta repetir;
     * 2. `606/607/608/619/620` são BILLABLE — nunca sugerir repetição que falharia igual;
     * 3. a mensagem literal da origem continua visível no card: o texto contextualiza, não substitui.
     *
     * `$raw` tem DUAS procedências, e ambas são "o que se sabe da falha neste ponto":
     *
     * - **na execução** — a resposta bruta do provedor, com `errors[]`. Algumas origens mudam o
     *   sentido do mesmo código pela mensagem (o `620` de autorização pendente do GOV.BR só se
     *   distingue assim);
     * - **na renderização do card** — o registro fino de `_fontes_erro`
     *   (`{origem, codigo, status, tentativas, reconciliado?}`), desde 2026-08-21. Antes chegava
     *   VAZIO, o que impedia qualquer override de variar com o que já se descobriu depois da
     *   chamada: era o caso do `605` do cartório, onde `reconciliado` é a diferença entre "o pedido
     *   pode ter sido registrado" e "conferimos na origem e não foi".
     *
     * As duas nunca têm as mesmas chaves, então um override que leia `errors[]` continua caindo em
     * `null` na renderização — exatamente como antes. **Override que dependa de `$raw` devolve
     * `null` quando a chave que ele precisa não vier**, caindo no global em vez de afirmar o que
     * não sabe.
     *
     * @param  int  $codigo  código do provedor (faixa 600–622 no InfoSimples)
     * @param  array<string, mixed>  $raw  resposta bruta, quando disponível
     * @return array{
     *     rotulo: string,            // título curto do card (badge)
     *     texto: string,             // o que aconteceu + de quem é a ação
     *     reconsulta_util?: bool,    // sobrescreve consultas.retry; ausente = mantém o global
     *     responsavel?: string,      // origem|usuario|plataforma|provedor
     * }|null
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array;
}
