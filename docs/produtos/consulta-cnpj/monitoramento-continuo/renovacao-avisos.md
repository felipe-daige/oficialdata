---
status: em-andamento
atualizado: 2026-10-16
owner: Felipe
tags: [produtos, consulta-cnpj, monitoramento-continuo, certidoes, vencimento, avisos]
---

# Renovação de certidões: aviso antes e depois de cada execução

Complementa [`renovacao-certidoes.md`](renovacao-certidoes.md), seção "Avisos".

## Estado (2026-10-16)

- [x] Depois: todo lote de renovação que termina sem certidão nova avisa (`nao_emitida_ainda`,
      `mesma_certidao`, `falhou`), um aviso por lote.
- [x] Bug do alerta 1388 corrigido: a mesma certidão devolvida nunca vira "renovada".
- [x] Antes: `monitoramento:renovacoes-previstas` às 17:50 SP, 3 dias antes, e um alerta por usuário
      quando o saldo ou o teto de consumo não cobre a soma das previstas.
- [x] Resumo das 18h: rótulos novos, bloco "Próximas renovações", assunto, botão e WhatsApp.
- [x] Testes: `tests/Feature/Monitoramento/RenovacaoAvisosTest.php` (19) e
      `RenovacaoDigestTest.php` (+9), banco próprio `tests/phpunit-renovacao.xml`.
- [x] E-mail conferido em desktop e celular. O layout trava o tema claro (`color-scheme: only
      light`), então no escuro o cliente que respeita mostra igual; a inversão do app do Gmail não
      dá para simular aqui.
- [x] e2e em prod (16/10, sem chamada paga): aviso do lote 979 (alerta 1391, "ainda não emitida"),
      prevista da assinatura 114 (alerta 1392) e resumo do user 1 enviado pelo worker. O alerta 1388
      ("renovada" falso, anterior ao fix) foi marcado `resolvido`.
- [ ] **Pendente: e2e de uma renovação real.** Ver um lote de renovação rodar pelo executor e fechar
      no worker, gerar o aviso (renovada, mesma certidão ou ainda não emitida) e chegar no resumo
      das 18h por e-mail e WhatsApp em tópicos. A primeira que roda sozinha é a CRF da AGIL
      (assinatura 114) em 28/10, que depende da decisão da CRF abaixo.

## Decisão (Felipe, 2026-10-16)

- **Depois, sempre.** Toda execução gera aviso, inclusive "a origem não emitiu", "devolveu a mesma
  certidão" e "falhou". O cliente pagou R$ 0,98; cobrar sem dizer nada parece que nada aconteceu.
- **Antes, leve.** 3 dias antes, uma linha no resumo: "Vamos renovar a CRF da AGIL em 28/10, por
  R$ 0,98". Destaque quando **faltar saldo** — é o ganho real: hoje a renovação só pausa por
  saldo no dia, já perto do vencimento.
- **Canal:** só o resumo diário das 18h (e-mail + WhatsApp para celular). Nunca mensagem avulsa
  por certidão: quem tem 50 certidões recebe 1 mensagem por dia, não 100.

## Como era antes (conferido no código em 2026-10-16, antes da implementação)

- Avisos que existiam:
  - `RenovacaoCertidao::avisarRenovada`, chamado por `aoRegistrar` (em `CertidaoRegistro.php:86`);
  - `RenovacaoCertidao::avisarPausa`, chamado pelo `ExecutarRenovacao`.
  - Tipos `certidao_renovada` e `certidao_renovacao_pausada`, ambos só no resumo diário.
  - `detalhes.evento` ∈ `emitida · apontamento · apontamento_novo · regularizada · renovada ·
    nao_renovada · nao_emitida`.
- Resumo diário: `monitoramento:digest` às 18:00 SP (`routes/console.php:134`), executado por
  `EnviarDigestMonitoramentoCommand`. A montagem do resumo da renovação mora em
  `MonitoramentoDigestNotification`:
  - `acrescentarRenovacao`: rótulo por evento;
  - `assuntoRenovacoes`: assunto;
  - `soRenovacao` + `resumoRenovacoes()`: frase do WhatsApp.
- **Execuções que cobravam e ficavam caladas:**
  1. **Acompanhar até emitir com nova recusa da origem** (INDETERMINADO). O `tentarEmitir` cobra e
     reagenda para +30 dias, sem aviso até emitir ou pausar na 3ª tentativa. Provado em 16/10 no
     lote 979: R$ 0,98 cobrado, nenhum alerta.
  2. **Origem devolve a mesma certidão** (CRF, 2ª via da CND Federal, TJDFT). O `aoRegistrar` sai
     cedo quando a data-alvo não andou. Sem aviso; retry no próximo dia útil; pausa na 3ª.
  3. **Falha da fonte** (indisponível ou erro, valor estornado). Sem aviso até a pausa.
- Não existia aviso antes.

## Implementação

- **`App\Support\Monitoramento\AvisosRenovacao`** mora o aviso antes e o depois.
- **Depois (`avisarDesfecho(loteId)`):**
  - chamado por `FecharLoteService::fechar`, pelo fim do pedido de duas etapas
    (`CertidaoPedidoService`: conclusão, falha e `naoEmitidaPelaOrigem`) e pelo fim da pendência
    retida (`PendenciaService`: entregue e estornada). Todos best-effort, depois do dinheiro;
  - espera enquanto o lote tiver pedido aberto ou pendência aguardando;
  - não repete: procura `certidao_renovada` com `detalhes.consulta_lote_id` do lote, que o
    `avisarRenovada` passou a gravar;
  - o desfecho sai do bloco do produto no resultado (chave vendida ou a que rodou): status emitido
    = mesma certidão; INDETERMINADO com resposta da origem = ainda não emitida; o resto = falhou.
    "O valor voltou ao saldo" só quando há `consulta_refund` do lote, do pedido ou da pendência;
  - **última tentativa:** se a assinatura já fez `max_tentativas`, o texto diz que paramos, em vez
    de prometer outra tentativa (a próxima execução pausa). Assinatura pausada ou cancelada não
    ganha a frase da próxima tentativa.
- **Regra de "certidão nova"** (`RenovacaoCertidao::certidaoNova`): primeira do produto, ou
  `valida_ate` mudou; sem validade, `emitida_em` mudou. Mais estrita que "emissão ou validade":
  origem sem `emissao_data` grava a data da consulta, e a mesma certidão mudaria de emissão todo dia.
- **Antes (`avisarPrevistas`):**
  - tipo novo `certidao_renovacao_prevista` (`TIPOS_ALERTA`, nunca e-mail imediato,
    `CatalogoAlertas` nas três visões);
  - `detalhes.evento` = `prevista`, `falta_saldo` ou `teto`; o de saldo/teto tem dedup por
    usuário + dia, então se repete enquanto faltar;
  - ação pela mesma escolha do painel (`RenovacaoCertidao::acaoPara`, que o
    `MonitoramentoController` passou a usar);
  - prevista cuja data passou vira `resolvido`, para não ficar na Central.
- **Resumo:** nos três desfechos novos o item mostra a frase inteira (descrição), não só o título.
  Falta de saldo vem no topo das próximas, dá o assunto e o botão "Adicionar saldo" (`/app/saldo`).

## Desenho

### Depois: toda execução avisa

- **Ponto único:** o fechamento de um lote de renovação (`consulta_lotes.origem =
  TelaOrigemConsulta::RENOVACAO_CERTIDAO`). Candidato: `FecharLoteService::fechar()`. Conferir
  também o fechamento das fontes de duas etapas (`CertidaoPedidoService::concluir`).
  - Se esse lote já gravou alerta de renovação (via `aoRegistrar`), não faz nada.
  - Senão, grava um `certidao_renovada` com o desfecho.

| Desfecho | `evento` novo | Texto (exemplo) |
|---|---|---|
| Origem respondeu sem emitir | `nao_emitida_ainda` | "A Receita ainda não emitiu a CND Federal de AGIL LTDA. Tentamos de novo em 16/11." |
| Mesma certidão devolvida | `mesma_certidao` | "A Caixa devolveu a mesma CRF FGTS de AGIL LTDA, que vale até 03/11. Tentamos de novo em 29/10." |
| Falha nossa ou da origem, com estorno | `falhou` | "Não conseguimos consultar a CNDT de AGIL LTDA hoje e o valor voltou ao saldo. Tentamos de novo em 17/10." |

- **Dedup** por lote (`dedup_extra` com o `consulta_lote_id`): uma execução, um aviso.
- **Severidade** `baixa`: a pausa continua sendo o aviso `alta`.
- **Resumo:**
  - rótulos novos em `acrescentarRenovacao`: "Ainda não emitida", "Mesma certidão",
    "Não consultada, tentamos de novo";
  - os três entram no assunto e no `resumoRenovacoes()`;
  - os testes do resumo (`RenovacaoDigestTest`) precisam cobrir os rótulos.
- **Bug a corrigir junto:** o `aoRegistrar` chama de renovada qualquer certidão com data-alvo no
  futuro. Numa execução adiantada a data-alvo já estava no futuro, então a MESMA CRF virou
  "renovada": foi o alerta 1388, de 16/10. A regra certa é: renovada só se `emitida_em` ou
  `valida_ate` mudou em relação a antes do `updateOrCreate` (`getPrevious()`).

### Antes: 3 dias, no resumo

- **Gerador:** comando diário novo (ex.: `monitoramento:renovacoes-previstas`), agendado antes do
  resumo (ex.: 17:50 SP).
  - Grava `certidao_renovacao_prevista` para cada assinatura `modo = vencimento` ativa com
    `proxima_execucao_em` nos próximos 3 dias corridos.
  - Dedup por assinatura + data prevista: não repete nos 3 dias, e se reagendar avisa de novo.
- **Texto por caso**, usando a mesma escolha de ação do painel (`MonitoramentoController::linhaDeRenovacao`):
  - renovar: "Vamos renovar a CRF FGTS de AGIL LTDA em 28/10, por R$ 0,98."
  - regularizar: "Vamos consultar de novo a CNDT de AGIL LTDA em 16/11, por R$ 0,98."
  - emitir: "Vamos tentar emitir de novo a CND Federal de AGIL LTDA em 16/11, por R$ 0,98."
- **Saldo:**
  - soma do custo de todas as previstas do usuário na janela;
  - se `saldo < soma`: UM alerta `alta` por usuário, "Faltam R$ X no saldo para as renovações
    previstas até dd/mm. Sem saldo, a renovação pausa.";
  - avaliar também o freio de consumo (`monitoramentoCapEstourado`).
- **Resumo:**
  - bloco "Próximas renovações", separado dos resultados;
  - o assunto não pode dizer "renovada" por causa de uma prevista;
  - um dia só com previstas também manda resumo, porque esse é o aviso.
- **Data:** `proxima_execucao_em` já é a data real (10h SP, dia útil). Mostrar em SP.

## Fora de escopo

- Mensagem avulsa por certidão.
- WhatsApp para telefone fixo: o `WhatsappChannel` só manda para celular.

## Pendente relacionado (sem decisão)

- **CRF só sai nova depois de vencer.** Provado em 16/10: renovar antes devolveu a mesma CRF, de
  05/10 até 03/11.
  - Efeito: com 3 dias úteis de antecedência, a assinatura 114 cobra em 28, 29 e 30/10 e pausa
    com "a origem não emitiu", que é falso.
  - Proposta: renovar a CRF no 1º dia útil DEPOIS do vencimento. Hoje `antecedencia_por_fonte`
    tem piso 1 e só anda para trás (`AgendaRenovacao::antecedenciaDiasUteis`), então precisa
    aceitar "depois".
  - O Felipe ainda não escolheu entre corrigir e desligar a renovação da CRF. **Decidir antes
    de 28/10.**

## Testes (Pest, TDD: escrever antes, ver vermelho)

- Lote de renovação fechado sem certidão nova (INDETERMINADO) → 1 alerta `nao_emitida_ainda` com
  a próxima data. Fechado de novo → não duplica.
- Mesma certidão devolvida → `mesma_certidao`, nunca "renovada", também com a execução adiantada.
- Falha com estorno → `falhou`.
- Renovação que emitiu → só o aviso de hoje (`avisarRenovada`), sem duplicar.
- Previstas: 3 dias antes cria 1 por assinatura; no dia seguinte não repete; reagendada repete.
  Pausada ou cancelada não avisa.
- Saldo insuficiente para a soma → 1 alerta por usuário com o valor que falta; saldo suficiente → nenhum.
- Resumo: rótulos novos; assunto só com previstas; WhatsApp com `resumoRenovacoes()` cobrindo os
  eventos novos.

## Log de progresso

- 2026-10-16 — Spec aprovada pelo Felipe.
- 2026-10-16 — Implementado com TDD (aviso depois, bug do 1388, previstas às 17:50, resumo). Workers
  reiniciados.
- 2026-10-16 — e2e em prod sem chamada paga: avisos 1391 e 1392 gravados e resumo enviado pelo worker
  (e-mail em 4 s; WhatsApp não sai porque o telefone da conta é fixo). Alerta 1388 resolvido.
- 2026-10-16 — WhatsApp do resumo em tópicos, a pedido do Felipe: linha de contagem, depois
  "*Hoje*" e "*Próximos dias*" com uma linha por certidão (o mesmo texto do e-mail), até 10 por
  seção. Telefone da conta trocado para celular e WhatsApp entregue (DELIVERY_ACK).
- 2026-10-16 — Anotado como pendente o e2e de uma renovação real (lote fechando no worker até o
  WhatsApp), a pedido do Felipe.

## Estado do e2e em 16/10, para retomar

- Conta user 1, cliente 572 (AGIL LTDA). Assinaturas ativas:
  - 112 · CND Federal · acompanhar até emitir · próxima 16/11
  - 113 · CNDT · positiva · próxima 16/11
  - 114 · CRF · regular · próxima 28/10 ← vai bater no problema da CRF
- **Adiantadas às 10h37 de 16/10:**
  - lotes 979, 980 e 981, com cobrança de R$ 0,98 cada (transações 905–907);
  - a 113 e a 114 dispararam pulando só a guarda "já renovada" do `ExecutarRenovacao`, com o
    `DispararConsultaMonitoramento` chamado direto.
- **Resumo das 18h de 16/10:**
  - alerta 1387 (CNDT segue com apontamento), correto;
  - alerta 1388 (CRF "renovada"), falso, efeito do adiantamento (ver bug acima);
  - o lote 979 fica sem aviso: é o caso 1 das execuções caladas.
- WhatsApp não chega ao Felipe: o telefone da conta é fixo (11 51…). Trocar para celular em Minha conta.
- O painel agrupa as renovações numa ficha por empresa desde `6a1d220d`.
