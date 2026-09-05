---
status: em-andamento
atualizado: 2026-08-03
owner: Felipe
tags: [verticais, advocacia, feats]
---

# Feats do vertical advocacia — em andamento

> **Status:** em andamento — aberto em 2026-08-01
> **Owner:** Felipe
> **Backlog:** entrada de Monitoramento de movimentações processuais em [`../../../backlog.md`](../../../backlog.md)

## O que é este diretório

Pasta **temporária**. Cada `.md` aqui é uma feature em andamento do vertical advocacia, aberta a
partir da auditoria de 2026-08-01 sobre o que a fonte já entrega e o produto ainda não usa.

Quando as features fecharem, o conteúdo é **absorvido em `docs/advocacia/`** e este diretório é
apagado. Não criar aqui nada que já seja doc estável — isso vai direto para `advocacia/`.

## De onde vieram

Auditoria do corpus pago de 2026-07-31 (**201 registros** das fixtures `tjsp_primeiro_grau_*.json`)
contra o que a tela e o motor consomem hoje. Taxa de preenchimento real por campo:

| campo | preenchido | hoje |
|---|---|---|
| `peticoes_diversas` | 201/201 | na trilha ✅ |
| `ultimas_movimentacoes` | 201/201 | na trilha ✅ |
| `area` | 201/201 | **descartado** |
| `controle` | 201/201 | **descartado** |
| `historico_classes` | 16/201 | na trilha ✅ |
| `outros_numeros` | 10/201 | **descartado** |
| `apensos` | 9/201 | **descartado** |
| `apensado` | 4/201 | **descartado** |
| `audiencias` | 1/201 | na trilha ✅ |
| `incidentes` | 0/201 | vazio no TJSP |

## As features

| # | Feature | Custo externo | Receita nova | Status |
|---|---|---|---|---|
| 1 | [Apensos e processos ligados](apensos-e-processos-ligados.md) | **zero** (dado já pago) | **sim** — R$ 15/mês por apenso | ✅ F1–F6 — fechada |
| 2 | [Busca por numeração antiga](busca-por-numeracao-antiga.md) | zero | não (corrige falha de busca) | ✅ F1–F5 — fechada |
| 3 | [Área e controle no acervo](area-e-controle.md) | zero | não | ✅ F1–F4 · F5 **adiada** (2 áreas no acervo) |
| 4 | [Cálculo judicial a partir do processo](calculo-judicial-no-processo.md) | zero | não (retenção) | ✅ F1–F5 — fechada |
| 5 | [Agenda de prazos + feed .ics](agenda-de-prazos.md) | zero | não (retenção forte) | ✅ F1–F5 — fechada |
| 6 | [Partes acionáveis](partes-do-processo.md) | pago sob demanda | **sim** — upsell no contexto | ✅ F1–F4 · F5 **fase de risco**, fora de escopo |
| 7 | [Relatório PDF do processo](relatorio-pdf-do-processo.md) | zero | indireto (entregável ao cliente final) | ✅ F1–F5 — fechada |
| 8 | [Vigilância da parte](vigilancia-da-parte.md) | pago recorrente | **sim** — R$ 7·6·5 (dia útil, por plano) / 3 / 2 / 1 por parte/mês | ✅ F1–F14 — fechada, **venda LIGADA** |
| 9 | [Digest e alertas](digest-e-alertas.md) | zero | não (pré-requisito de escala) | ✅ F1–F6 — fechada |

**As 9 features estão fechadas** (2026-08-03). As duas fases não entregues (3-F5 e 6-F5) estão
adiadas **por decisão registrada**, não por falta de trabalho: a primeira porque o acervo real tem
duas áreas, a segunda porque resolver documento a partir do nome é fase de risco que o próprio
plano manda deixar por último "ou não entrar".

**Para apagar este diretório** falta só o passo previsto na abertura: absorver o conteúdo em
`docs/advocacia/`. Nenhum código depende disso.

## Ordem de execução

Decidida por dependência técnica e por custo/benefício, não por valor isolado:

1. ~~**1, 2, 3**~~ — ✅ **entregues em 2026-08-01**, no mesmo passe de persistência. Achado que
   encurtou o trabalho: `ProcessosDeRelacaoSimples::chavesExtras()` **já capturava** os cinco campos
   (`apensos`, `apensado`, `outros_numeros`, `area`, `controle`) — o dado estava em produção,
   parado em `extras`. Faltava só consumir.
2. ~~**4, 7**~~ — ✅ **entregues em 2026-08-01.** Achado que mudou o desenho: os 50 processos de
   produção estão vinculados ao **participante**, nenhum ao cliente — o PDF em lote passou a usar a
   chave canônica de parte (`participante:12`/`cliente:5`) em vez de `?cliente=`, que nunca
   dispararia.
3. ~~**9**~~ — ✅ **entregue em 2026-08-01.** Achado: `AlertaCentralService` não era singleton e o
   buffer de agrupamento é estado de instância — a feature teria ficado **inerte em silêncio**.
4. ~~**5**~~ — ✅ **entregue em 2026-08-02.**
5. ~~**6, 8**~~ — ✅ **entregues em 2026-08-02**, com a venda da 8 **desligada** até o preço ser
   fechado (`VIGILANCIA_PARTE_HABILITADA=false`).
6. ~~**acabamento**~~ — ✅ **2026-08-02.** As fases finais que cada feature havia deixado para trás
   (1-F6, 2-F5, 3-F3, 5-F5, 6-F4, 7-F3, 9-F4 e 9-F5). Achado que ordenou o trabalho: **9-F4 e 9-F5
   são a mesma feature** — não dá para oferecer a cadência "semanal" sem existir um resumo semanal
   para entregá-la, então as duas saíram no mesmo passe.

## Decisões já tomadas

- **2026-08-01 — Cobertura estadual fica como está.** São 7 dos 27 tribunais estaduais. A expansão
  para outros estados é decisão do usuário e acontece depois; **nenhuma feature aqui pode assumir
  cobertura nacional**. Onde a promessa ao usuário depender de cobertura (feature 8, vigilância da
  parte), a tela declara o alcance real no ato da compra — vender silêncio sobre cobertura é o que
  transforma limite conhecido em reclamação.
- **2026-08-01 — Diretório temporário.** Ao fechar, tudo é centralizado em `docs/advocacia/` e
  `docs/advocacia/feats/` é apagado.

## Log de progresso

- 2026-08-03 — **extrato mensal da vigilância (8-F7) + as 9 lacunas de teste que restavam.**
  🔴 **Bug achado ao fechar a cobertura:** monitorar o apenso pelo botão não fechava o aviso de
  cobertura falsa — o vínculo só era religado na varredura (assíncrona, e nem dispara para processo
  com histórico), então o usuário pagava e a faixa âmbar continuava acusando o buraco.
  `MonitorarProcessoService::ativar()` passou a religar na hora.
  ⚠️ **Premissa errada corrigida num doc:** o item "sem entitlement de export, 403" pedia um
  comportamento que o código deliberadamente não tem — `:export` sem formato passa, porque PDF é
  universal e os tiers de entrada (Gratuito e Essencial) recebem com marca d'água. O teste crava o real; um 403 ali seria a regressão.
- 2026-08-19 — **feature 8: varredura só em dia útil, e a diária ganhou degrau por plano.** Fim de
  semana e feriado eram chamada paga com resposta idêntica à do dia anterior — ~9 das 30 varreduras
  mensais da diária. Custo caiu para R$ 4,20 e a folga virou preço: R$ 7 · R$ 6 (Pro) · R$ 5 do
  Equipe (R$ 799) para cima. O calendário (`CalendarioForense`) vale também para o monitoramento de
  processo, onde a economia vai direto para a fatura do cliente.

- 2026-08-18 — **feature 8 reprecificada: o preço virou a CADÊNCIA** (R$ 7 todo dia · R$ 3 a cada
  3 dias · R$ 2 por semana · R$ 1 por mês, por parte e por tribunal+grau). O R$ 49 fixo cobrava o
  mesmo de quem aceitava olhar 1x por mês e, multiplicado por tribunal+grau, virava R$ 294 na compra
  normal (3 tribunais × 2 graus). Margem de ~R$ 1,00/mês por assinatura, o que **desligou o desconto
  de plano** neste produto — 25% na diária dariam R$ 5,25 contra custo de R$ 6,00.

- 2026-08-03 — **feature 8 fechada: R$ 49/parte/mês, venda LIGADA.** O preço saiu do custo real
  (R$ 0,20/chamada × 30 = R$ 6/mês ⇒ margem 88%) e do posicionamento — acima dos R$ 15 do
  monitoramento de processo, porque é a pergunta mais cara. R$ 49 e não os R$ 29 de partida porque
  a margem que importa é a de **3 páginas** (63% × 38%): é ela que deixa a decisão sobre parte
  grande livre do preço. Deltas de schema aplicados em prod no mesmo dia.
  ⚠️ **Com a venda ligada, os dois testes pendentes da 8 viraram obrigatórios** e foram fechados —
  detecção de processo novo e o caminho que cobra. Testar depois de ligar seria cobrir código que
  já está debitando saldo.

- 2026-08-02 — **acabamento das 8 features abertas.** Apenso vira evento datado da trilha,
  numeração de outro tribunal ganha a sigla do tribunal, área entra na linha do acervo, véspera de
  prazo entra no digest, "Consultar esta parte" só com documento completo, o PDF passa a trazer o
  **débito do cálculo salvo** (com juros/multa/honorários) acima da prévia, e o alerta ganha
  **cadência por usuário** (`imediato`/`diario`/`semanal`) com o **resumo semanal por cliente** que
  a cadência semanal exige — cada bloco com o link do dossiê em PDF daquela parte.
  🔴 **Achado ao ligar as duas pontas do digest:** o gate de cadência não pode marcar
  `notificado_em` ao segurar o e-mail imediato. A marca é o que tira o alerta da fila do digest —
  marcá-la ali faria a novidade sumir dos DOIS canais, que é exatamente o modo de falha silenciosa
  que a feature 9 existe para eliminar.
  🔴 **Segundo achado:** a memória do cálculo de atualização vivia como método privado do
  `AtualizacaoJudicialController`. O PDF precisava do mesmo número; foi extraída para
  `App\Services\Correcao\MemoriaAtualizacao` em vez de recalculada — dois lugares apurando juros
  por conta própria divergiriam justamente no valor que o escritório manda ao cliente final.
  ⚠️ **Deltas a aplicar em prod no deploy:** `processo_movimentacoes.vespera_avisada_em` (+ índice),
  `users.alertas_monitoramento_cadencia` e `users.ultimo_resumo_monitoramento_em`.
- 2026-08-01 — auditoria do corpus e abertura dos 9 docs.
- 2026-08-02 — **blocos 4 e 5 (features 5, 6 e 8) entregues.** Agenda de prazos com feed `.ics`
  assinável por token opaco (revogável, sem sessão, escopo mínimo), partes com nome separado dos
  advogados e link para a ficha quando o match é único, e vigilância de partes com motor completo —
  **venda desligada até o preço ser fechado**. 44 testes novos; Feature: **2609✓ / 17333 asserções**.
  🔴 **Achado durante a feature 8:** `ConsultaProvider` não tinha binding no container, e por isso
  `monitoramento:varrer-processos` **falhava toda hora no scheduler desde 2026-08-01** (29 falhas
  nos logs) — o produto pago de monitoramento não varria nem cobrava nada. Corrigido.
- 2026-08-01 — **bloco 3 (feature 9) entregue.** Digest diário às 18h entregando a severidade baixa
  que só existia na Central, agrupamento de envio por usuário na varredura (40 críticos = 1 e-mail,
  não 40) e notificação de alteração cadastral com competência (`foro`/`vara`) acordando na hora e
  o resto no digest. `AlertaCentralService` virou **singleton** — sem isso o agrupamento não
  acontecia e ninguém perceberia. 15 testes; Feature: **2558✓ / 17144 asserções**.
- 2026-08-01 — **bloco 2 (features 4 e 7) entregue.** Prévia do valor da causa corrigido no
  cabeçalho do processo (correção pura, sem juros), prefill das duas calculadoras por `?processo=`,
  "Cálculos deste processo" casando por dígitos, link inverso, e relatório PDF individual + em lote
  por parte, com recorte por grupo/período e a ressalva no rodapé de todas as páginas. Validado com
  dado real: R$ 121.599,00 (2020) → R$ 175.184,84; lote de 25 processos em 66 páginas.
  Suíte Monitoramento: **295 testes / 1878 asserções** (com o smoke).
- 2026-08-01 — **bloco 1 (features 1, 2 e 3) entregue.** `processo_vinculos` + `area` +
  `numeros_alternativos`/`numeros_busca` (deltas aplicados à mão em prod), bloco "Processos
  ligados" com aviso de cobertura falsa, filtro por área e busca por numeração antiga. Backfill do
  acervo: 21 vínculos, 20 processos com numeração alternativa, 48 Cível + 2 Criminal.
  Suíte Monitoramento: **262 testes / 1779 asserções**.
