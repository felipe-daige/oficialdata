---
status: em-andamento
atualizado: 2026-10-17
owner: Felipe
tags: [produtos, consulta-cnpj, monitoramento-continuo, certidoes, vencimento, avisos]
---

# Renovação de certidões: aviso antes e depois de cada execução

Complementa [`renovacao-certidoes.md`](renovacao-certidoes.md), seção "Avisos".

## Dados e datas sem preços — 17/10/2026

- [x] Por solicitação do usuário, os resumos de certidões no e-mail e WhatsApp omitem preço por
  consulta/renovação, menção a gratuidade/tabela, valor faltante e frase de estorno. A projeção
  remove os trechos financeiros também dos avisos antigos registrados na Central; mantém nomes,
  resultados, datas e orientação para retomar quando há bloqueio, sem alterar cobrança ou saldo.
- [x] Vencimentos agrupa a data e o prazo relativo na mesma linha, tanto na tabela como no cartão
  de celular: `03/10/2026 venceu há 14 dias`. Sem reduzir o tamanho do texto.
- [x] 44 testes / 152 asserções de digest e anexos e Pint aprovados. Prévia Chromium em
  1440/390/320 px, claro/escuro: data/prazo lado a lado, sem overflow, modal e troca de tema
  funcionais; e-mail/WhatsApp sem valores. Capturas revisadas no diretório de evidências abaixo.
  Nenhuma consulta externa ou mensagem real disparada pela validação.

## Comprovantes anexos — 17/10/2026

- [x] Autorizado pelo usuário: enviar o **PDF/comprovante da fonte** no e-mail e no WhatsApp
  quando há apontamento ou mudança para regularizada. Primeira emissão positiva, novo
  apontamento e acompanhamento que continua positivo também levam o documento disponível.
- [x] Um comprovante: envia os bytes originais, com nome da certidão e do alvo. Dois ou mais:
  **um único PDF**, índice por empresa/pessoa, certidão e resultado, seguido das cópias completas.
  O pacote informa que os originais permanecem em Meus Arquivos para conferir assinatura e
  autenticidade. Não é o relatório analítico do produto e não modifica os arquivos originais.
- [x] `RenovacaoCertidao::avisarRenovada` congela `detalhes.arquivo_path` no evento. A notificação
  serializa a referência, sem reler a certidão atual ao enviar: uma reconsulta posterior não
  pode trocar o documento do apontamento. Alertas antigos sem essa referência seguem pelos links;
  não há reenvio retroativo nem consulta para obter outro documento.
- [x] `AnexosCertidoes::preparar` valida conta e prefixo `comprovantes/{user_id}/`, bloqueia
  travessia/symlink externo, valida PDF pelo poppler, deduplica arquivos e limita a 40 documentos
  e 15 MB. Arquivo ausente/inválido é omitido; limite ou falha da junção degrada para links,
  preservando o resumo. Não envia só a capa quando a junção falha.
- [x] Pacote em `comprovantes/{user_id}/resumos/{hash}.pdf`, privado e reutilizado pelos dois
  canais, com hash de conteúdo/identificação e lock. E-mail anexa como PDF; WhatsApp usa
  documento com o resumo como legenda. Uma mensagem na rodada, sem disparo por certidão.
- [x] Textos objetivos: “Comprovante da fonte em anexo.” ou “N comprovantes da fonte em um PDF
  anexo.”, somente quando há anexo preparado. Previsão, falha, pausa e negativa renovada sem
  mudança de situação não disparam envio de documento antigo.
- [x] Testes com PDFs sintéticos: bytes originais, regularização, pacote/páginas, dedup,
  isolamento entre contas, paths inválidos, tamanho, snapshot após reconsulta, serialização
  e payload de documento no WhatsApp. Sem mensagens reais ou consultas externas.
- [x] Regressão: 208 testes / 594 asserções aprovados; depois, suíte final de anexos ampliada
  para 17 testes / 53 asserções, também aprovada. Pint aprovado nos cinco arquivos PHP alterados.
- [x] Regressão: 208 testes / 594 asserções aprovados; depois, suíte final de anexos ampliada
  para 17 testes / 53 asserções, também aprovada. Pint aprovado nos cinco arquivos PHP alterados.
- [x] Prévia Chromium: e-mail com anexo anunciado em 1440/390 px, claro/escuro, contraste e
  overflow; índice do pacote rasterizado e revisado. Evidências no diretório visual existente
  `storage/app/evidencias-frontend/certidoes-resumo-20261017/` (`comprovantes.pdf`,
  `indice-comprovantes.png`, e-mails e `whatsapp.txt`). E-mail mantém tema claro por contrato.
- [x] Aplicação reconhece a classe e o poppler; workers recarregados graciosamente e ativos.
  Mudança vale para os próximos eventos com referência do arquivo. Nenhum envio real foi
  forçado durante a validação; recebimento depende dos canais e preferências já existentes.

## Correções e apresentação objetiva — 17/10/2026

- [x] Mudança entre regular e com apontamento avisa mesmo sem mudar a validade ou avançar a
  agenda. Código novo comprovado também identifica nova emissão; segunda via idêntica não zera tentativas.
- [x] Motivo da pausa e próxima ação aparecem no e-mail e WhatsApp. Na terceira tentativa sem
  certidão nova, a assinatura pausa no fechamento, no mesmo aviso do desfecho, sem duplicata.
- [x] Antes do resumo, previstas canceladas, pausadas, reagendadas ou executadas são resolvidas.
  Aviso antigo de saldo/teto também sai se o bloqueio deixou de existir ou virou o dia.
- [x] CRF FGTS regular: primeira tentativa no primeiro dia útil **após** o vencimento;
  `antecedencia_por_fonte.crf_fgts=-1`. A guarda do executor recalcula assinaturas já existentes
  antes de cobrar. Modal, painel e mensagens explicam a exceção, sem prometer vigência contínua.
- [x] Marca de notificação e enfileiramento na mesma transação da fila database. Falha definitiva
  de envio devolve alertas ativos à fila do resumo; dedup do WhatsApp é liberada se o dispatch ou
  o job falhar. Isso permite retomar; não constitui confirmação de leitura/recebimento.
- [x] O executor preserva a próxima agenda quando o worker conclui antes do retorno do disparo.
- [x] Cartões de e-mail: situação em 14 px, certidão/alvo em 16 px e uma descrição curta com
  resultado, motivo e próxima ação. Cor verde para entrega, âmbar para apontamento/pausa,
  cinza para consulta sem documento novo e azul para previsão. Todas as saídas escapam HTML.
- [x] WhatsApp: seções **Hoje** e **Próximos dias**, identidade em negrito e uma linha curta de
  resultado/ação, até dez itens por seção. Assunto e contagens separam renovada, regularizada,
  novo apontamento, mesma certidão e falha. Assunto longo cai na contagem de atualizações.
- [x] Prévia visual sem envio: `tests/Frontend/certidoes-resumo.test.mjs`, fixture em transação
  revertida no banco `oficialdata_test_renovacao`. Chromium em 1440/390 px, claro/escuro: e-mail,
  Vencimentos, modal, troca de tema, hover/foco e Escape; sem overflow, cartões com piso 14 px.
  Evidências em `storage/app/evidencias-frontend/certidoes-resumo-20261017/`.
- [x] Regressão PHP: 304 testes / 959 asserções aprovados; verificação final de contagens e
  correções: 10 testes / 22 asserções (inclui um cenário novo após a regressão), Pint aprovado.
  Casos cobrem renovação, alertas, digest processual, duas etapas, ingestão e WhatsApp.
  Contraste dos cartões e CTA ≥ 4,5:1 nas prévias; e-mail mantém tema claro por contrato.
- [x] Aplicado em produção: config recarregada no app, scheduler e quatro workers; restart
  gracioso da fila concluído, containers ativos e override CRF `-1` conferido. Nenhum resumo,
  WhatsApp ou consulta disparado manualmente; o fluxo segue a agenda e as preferências existentes.

Exemplo de WhatsApp:

```text
• CNDT · ACME LTDA
  Renovada. Resultado: Negativa. Válida até 12/04/2027. Próxima renovação: 07/04/2027.

• CND Federal · ACME LTDA
  Acompanhamento pausado. Faltou saldo. Adicione saldo e religue o acompanhamento.
```

## Auditoria de código e mensagens — 17/10/2026

Achados iniciais, preservados como contexto da correção acima.

- [x] Rotas, comandos, flags do app e agenda do scheduler conferidos em execução, somente leitura:
  renovação e WhatsApp habilitados; executor horário no minuto 05, seg–sex, janela 09h–17h SP;
  previstas às 17h50 e resumo às 18h. Nenhuma consulta externa ou mensagem disparada pela auditoria.
- [x] Suíte principal: **165 testes / 472 asserções aprovados**. Complemento de vencimentos,
  duas etapas, ingestão e WhatsApp: **70 aprovados e 1 falha** (277 asserções no total).
  A falha é uma expectativa antiga em `CertidaoPedido2EtapasTest.php:567`: espera `Positiva`
  só por `nada_consta=false`, sem texto; `VereditoNadaConsta` exige evidência e devolve
  `INDETERMINADO`. Seus **5 testes / 13 asserções** passaram. Não é prova de falha do tribunal.
- [x] **Corrigido — mudança de situação podia desaparecer:** `RenovacaoCertidao::certidaoNova` só considerava
  validade alterada (ou emissão alterada quando não há validade). Reprodução com negativa →
  positiva, código e emissão novos, mesma validade: o registro fica positivo, mas o aviso sai
  `mesma_certidao`, severidade baixa, em vez de `apontamento_novo`. `aoRegistrar` também só
  notifica se a data-alvo for futura. Separar mudança de situação de avanço da agenda.
- [x] **Corrigido — pausa sem motivo nos canais:** `avisarPausa` gravava a razão em `descricao`, mas
  `MonitoramentoDigestNotification::acrescentarRenovacao` só inclui a descrição nos três
  desfechos sem certidão nova. E-mail e WhatsApp mostram “Não renovamos…” sem “Faltou saldo”
  nem o motivo das falhas ou a orientação para retomar. Reproduzido nos dois canais renderizados.
- [x] **Corrigido — previsão cancelada ainda era enviada:** a limpeza de previstas só olhava a data passada,
  não cancelamento, pausa, reagendamento ou execução já concluída. Reprodução: gerar prevista,
  desligar, recalcular previstas e rodar digest → envia a previsão da assinatura cancelada.
- [x] **Corrigido — aviso anunciava pausa antes do estado:** `AvisosRenovacao::depois` dizia “a renovação fica
  pausada” na terceira tentativa, mas não pausa. O executor só faz isso na próxima data;
  até lá segue ativa, pode receber previsão e mantém a supressão do vencimento. Sem certidão
  em mãos, a próxima data pode estar a 30 dias. Reprodução confirma mensagem de pausa + estado ativo.
- [x] **Corrigido — CRF estava sem regra específica:** `antecedencia_por_fonte=[]` no runtime. Mantida a
  decisão pendente abaixo; não houve nova consulta à CAIXA nem alteração de fonte/cobrança.
- [x] **Recuperação corrigida — entrega não é confirmada:** o digest marcava `notificado_em` antes de enfileirar. Uma falha
  de enfileiramento deixa o alerta consumido; falha definitiva dos jobs também não o reabre.
  O canal WhatsApp usa dedup de 7 dias antes do dispatch. São limites de confiabilidade visíveis
  no código, não uma falha de transporte provocada nesta auditoria.

As **quatro reproduções novas falharam nas expectativas corretas**, confirmando os quatro bugs
acima, sem mudar a função de produção. Script e saída preservados em
`assets-privados/auditoria-certidoes-20261017/` (`AuditoriaCertidoes20261017Test.php` e
`reproducoes.txt`), fora da suíte e do versionamento. Para repetir, copiar o script temporariamente
para `tests/Feature/Monitoramento/` e rodar com `-c tests/phpunit-renovacao.xml`, sem outra sessão
usando o mesmo banco. Usa dados sintéticos, `Notification::fake()` e `Http::preventStrayRequests()`.

O resumo é dirigido ao **dono da conta** (`User::find(user_id)`), não automaticamente ao cliente
consultado ou a todos os membros. `alertas_monitoramento=false` suprime ambos os canais e consome
a fila; `whatsapp_avisos`, celular válido e o gate Evolution são requisitos adicionais do WhatsApp.
Na auditoria inicial o PDF era apenas linkado; a regra de anexos acima substitui esse comportamento
nos eventos de apontamento e regularização. A entrega assíncrona avulsa usa sua própria notificação.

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
      (assinatura 114) estava em 28/10; a regra de 17/10 passa a recalcular antes de cobrar.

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
  `valida_ate` mudou, ou código conhecido mudou para outro; sem validade, `emitida_em` mudou.
  Mudança entre regular e com apontamento notifica independentemente dessa regra e da agenda.
  Mais estrita que "emissão ou validade":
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

## CRF — pendência resolvida em 17/10/2026

A correção autorizada pelo usuário adotou o primeiro dia útil após o vencimento. A escolha abaixo
registra a pendência anterior; não é mais decisão aberta. Sem nova consulta à origem nesta sessão.

- **CRF só sai nova depois de vencer.** Provado em 16/10: renovar antes devolveu a mesma CRF, de
  05/10 até 03/11.
  - Efeito: com 3 dias úteis de antecedência, a assinatura 114 cobra em 28, 29 e 30/10 e pausa
    com "a origem não emitiu", que é falso.
  - Proposta: renovar a CRF no 1º dia útil DEPOIS do vencimento. Hoje `antecedencia_por_fonte`
    tem piso 1 e só anda para trás (`AgendaRenovacao::antecedenciaDiasUteis`), então precisa
    aceitar "depois".
  - Em 17/10 foi aplicada a correção de agenda, com teste de feriado e fim de semana.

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

- 2026-10-17 — Comprovantes da fonte anexados nos dois canais para apontamento/regularização;
  snapshot por evento, pacote identificado, limites e isolamento, sem envio retroativo.
- 2026-10-17 — Corrigidos os quatro bugs, agenda CRF e recuperação de avisos; cartões compactos
  no e-mail e tópicos objetivos no WhatsApp, com regressões e revisão visual sem envio.
- 2026-10-17 — Auditoria do fluxo e das mensagens: 240 testes existentes aprovados, 1 expectativa
  antiga incompatível com o normalizador e 4 bugs reproduzidos; flags/agenda conferidas sem consultas
  externas ou envio. Pendências registradas acima; comportamento de produção preservado.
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
