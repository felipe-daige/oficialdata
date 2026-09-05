---
status: concluido
atualizado: 2026-08-02
owner: Felipe
tags: [verticais, advocacia, feats, digest-e-alertas]
---

# Digest de alertas + notificação de alteração cadastral

> **Status:** F1–F6 entregues (F1–F3/F6 em 2026-08-01, F4 e F5 em 2026-08-02) — **fechada**
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)
> **Desbloqueou:** [agenda-de-prazos.md](agenda-de-prazos.md) · [vigilancia-da-parte.md](vigilancia-da-parte.md)

## Contexto

O próprio código declara o buraco, em `NotificadorMovimentacoes`:

> A agregação "um e-mail por cliente por dia" é papel do digest, não deste serviço; **enquanto o
> digest não existir, cada processo CRÍTICO gera seu próprio e-mail.**

Com carteira de 200 processos monitorados, isso é uma caixa de entrada inutilizável. E caixa
inutilizável não é incômodo — é **canal silenciado**, que é o mesmo que prazo perdido. A regra do
filtro por tier foi desenhada justamente para não queimar o canal; o e-mail solto por processo
desfaz esse cuidado no volume.

Segundo buraco: **alteração cadastral não notifica nada.** A trilha `processo_alteracoes` (entregue
2026-08-01) detecta mudança de vara, juiz, classe e valor — e ninguém é avisado. Redistribuição de
competência é fato processual relevante e o e-SAJ frequentemente **não** publica movimentação
correspondente; foi por isso que a tabela existe.

## Estado atual

**Entregue em 2026-08-01.** O alerta na Central continua sendo **um por processo** (é o que faz o
card ser acionável); o agrupamento acontece na **entrega**.

⚠️ **Achado que quase deixou a feature inerte:** `AlertaCentralService` **não era singleton**, e o
buffer `$coleta` é estado de instância. Quem abria a janela de agrupamento e quem registrava o
alerta (`NotificadorMovimentacoes`) recebiam objetos **diferentes** — o agrupamento não acontecia e
a carteira voltava a mandar um e-mail por processo, **em silêncio**. O `recalcular` já assumia reuso
de instância no próprio comentário; o `singleton` em `AppServiceProvider` só tornou a premissa
verdadeira. Pego por teste, não por revisão.

## Plano de fases

- [x] **F1 — digest diário por usuário** (`monitoramento:digest`, 18h). Entrega a severidade
      **baixa** que antes só existia na Central e nunca chegava a ninguém. Agrupa por **cliente**;
      processo monitorado por número avulso cai num balde nomeado ("Sem cliente vinculado") em vez
      de sumir do e-mail. Usuário sem novidade **não** recebe nada — e-mail diário vazio é o jeito
      mais rápido de ensinar alguém a filtrar sua mensagem. `--dry-run` não envia nem marca.
      Fim de tarde e não manhã: é resumo do que aconteceu, não pauta do dia.
- [x] **F2 — crítico continua imediato, mas agrupado por execução.**
      `AlertaCentralService::agruparEnvios()` abre a janela; a varredura a usa **por usuário**.
      Uma passada com 40 processos críticos vira **1 e-mail**, não 40 — e 1 crítico sozinho
      continua saindo como e-mail rico, não como digest. A janela **não aninha**: abrir uma segunda
      dentro de outra descarregaria a coleta da primeira no meio do caminho.
- [x] **F3 — alteração cadastral notifica** (`NotificadorAlteracoes`).
      `ProcessoAlteracao::CAMPOS_URGENTES` = `foro` e `vara` → **alta** (competência: mudou onde se
      peticiona e se conta prazo); juiz, classe, assunto, valor e partes → **baixa** (digest).
      Não é lista de "importante × sem importância" — é de "o advogado precisa saber HOJE".
      Coluna `notificada_em` em `processo_alteracoes` (delta aplicado à mão em prod).
      ⚠️ O `dedup_extra` inclui o **ID da maior alteração**: sem ele, a SEGUNDA mudança do mesmo
      processo casaria no hash da primeira e seria engolida — perda silenciosa.
- [x] **F4 — preferências por usuário.** Além do toggle `alertas_monitoramento`, o usuário escolhe
      a **cadência** em `users.alertas_monitoramento_cadencia` (delta aplicado à mão em prod):
      `imediato` (default — prazo/decisão na hora, o resto no digest das 18h), `diario` (nada sai
      na hora; tudo no digest, e a lista mostra a severidade REAL de cada item) e `semanal` (o
      digest diário o pula e a fila inteira sai na segunda). O gate fica no `AlertaCentralService`
      e sai **sem marcar `notificado_em`** — a marca é o que tiraria o alerta da fila do digest, e
      marcá-la ali faria a novidade sumir dos dois canais. Valor fora do vocabulário degrada para
      `imediato`, nunca para silêncio. ⚠️ O aviso de **véspera de prazo ignora a cadência**: a data
      já está marcada e não volta — perder um prazo é pior que um e-mail fora do ritmo pedido.
- [x] **F5 — resumo semanal por cliente.** `monitoramento:resumo-semanal` (segunda 07:00), para
      quem está na cadência `semanal`. Um bloco por cliente, com a severidade real e o **link do
      dossiê em PDF daquela parte** — a chave canônica do acervo (`cliente:5`/`participante:12`),
      a mesma que o relatório em lote aceita. Parte fora do cadastro cai no balde nomeado e fica
      **sem** link: um dossiê que devolve 404 é pior que link nenhum. Cadência guardada por
      `users.ultimo_resumo_monitoramento_em` (âncora própria, separada de `ultimo_resumo_em`) —
      rodar duas vezes na mesma semana não reenvia.
- [x] **F6 — deduplicação entre canais.** `notificado_em` é a guarda: o que saiu como imediato já
      está marcado e não pode voltar no digest. Marca-se **antes** de enviar — se o mailer falhar,
      o pior caso é um digest a menos, nunca o mesmo resumo dois dias seguidos.
- [x] **F7 — o e-mail aterrissa no PROCESSO.** O alerta de monitoramento guarda `processo_id` em
      `alertas.detalhes` (a tabela não tem coluna própria; `registrarAlertaMonitoramento` recebe do
      `NotificadorMovimentacoes` e do `NotificadorAlteracoes`), e é isso que endereça o aviso.
      Antes o botão levava a `/app/processos/acervo` — uma listagem de 82 linhas — depois de o
      e-mail ter NOMEADO o número: a busca que o aviso existia para poupar, cobrada de volta na
      chegada. Agora: **cada item da lista é link** para o seu processo (`Blocos::listaAlertas`
      aceita `url` opcional; sublinhado explícito e cor de texto normal, porque cliente de e-mail
      que ignora `<a>` sem estilo pinta de azul e um azul só naquela linha lê como erro de render),
      e o **botão principal** segue a ordem de precisão: um único processo citado ⇒ a tela dele;
      vários com prazo amanhã ⇒ a agenda; o resto ⇒ o acervo. O aviso imediato
      (`AlertaImediatoNotification`) faz o mesmo — alerta de processo abre o processo, não a ficha
      do alerta, que só repete o que o e-mail já disse; o fecho acompanha o botão em vez de mandar
      o leitor para a central na mesma frase. Alerta gravado antes desta feature não tem
      `processo_id` e fica **sem** link, nunca com link quebrado — mesma regra do dossiê na F5.

## Testes

`tests/Feature/Monitoramento/DigestEAlteracoesTest.php` — 37 testes / 114 asserções.

- [x] Digest agrupa por cliente e nomeia quem não tem parte no cadastro.
- [x] O que já saiu como imediato **não** repete no digest do mesmo dia.
- [x] `RUIDO` continua sem notificar (regressão do filtro por tier).
- [x] Alteração de vara gera alerta ALTO; alteração de valor entra como baixa (digest).
- [x] Alteração notificada sai da fila e não repete; **segunda** alteração gera aviso próprio.
- [x] Alteração de processos distintos não colide.
- [x] 40 críticos numa passada → 1 e-mail; 1 crítico → e-mail rico, não digest.
- [x] A janela de agrupamento não aninha.
- [x] Usuário sem novidade **não** recebe digest; `--dry-run` não envia nem marca.
- [x] Toggle do usuário respeitado, sem vazar entre contas.
- [x] Falha no envio não desfaz captura já paga: movimentações e alertas seguem no banco, o
      comando não morre no meio (não derruba o digest dos usuários seguintes do loop) e o alerta
      fica marcado — pior caso é um digest a menos, nunca o mesmo resumo dois dias seguidos.
- [x] Falha no envio do resumo semanal **não avança a âncora** — a semana seguinte não parte de uma
      janela que o usuário nunca recebeu.
- [x] Cadência `diario` segura o crítico sem marcar `notificado_em`; o digest o entrega com a
      severidade real e o rodapé deixa de prometer aviso na hora.
- [x] Cadência `semanal` não recebe o digest diário nem da severidade baixa, e a fila fica intacta.
- [x] Cadência inválida degrada para `imediato` em vez de silenciar.
- [x] Resumo semanal agrupa por cliente, leva o dossiê pela chave canônica e não reenvia na mesma
      semana; `--dry-run` não envia nem move a âncora.
- [x] A tela de notificações oferece a cadência e recusa valor fora do vocabulário (422).
- [x] Véspera de prazo entra no digest, não repete e ignora processo fora do monitoramento.
- [x] Quem está na cadência `semanal` ainda recebe a véspera, declarada como exceção no rodapé.

## Decisões já tomadas

- **Um alerta por PROCESSO** continua sendo a granularidade da Central (mantém o card acionável e
  evita colisão de dedup entre processos irmãos). O digest agrega **na entrega**, não na origem.
- **Ruído nunca notifica** — 47% do corpus. Fica na trilha e sai da fila marcado.
- **Canal silenciado é prazo perdido.** É o critério que decide qualquer dúvida de volume aqui:
  na dúvida, menos e-mail e mais agrupamento, nunca o contrário.

## Decisões em aberto

- ~~Horário do digest~~ — **decidido: 18h**. Fim de tarde e não manhã porque é resumo do que
  aconteceu, não pauta do dia: quem precisava agir hoje já foi avisado na hora.
- Canal além de e-mail (WhatsApp existe na infra da VPS, via Evolution API) — fora de escopo aqui,
  mas o digest deve nascer agnóstico de canal.

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F4 e F5 entregues.** Cadência por usuário (`imediato`/`diario`/`semanal`) com
  gate no `AlertaCentralService`, fila do digest recortada por cadência em SQL, e
  `monitoramento:resumo-semanal` com dossiê por cliente. O digest passou a carregar a severidade
  real de cada item — na cadência diária ele entrega o que era imediato, e pintar um prazo como
  "risco baixo" apagaria a única pista de urgência do e-mail. Entrou junto o **aviso de véspera**
  da [agenda-de-prazos.md](agenda-de-prazos.md) (F5 de lá), que viaja no mesmo e-mail.
- 2026-08-01 — **F1–F3 e F6 entregues; F4 parcial.** `agruparEnvios` no `AlertaCentralService`
  (+ o serviço virou **singleton**, sem o que o agrupamento era inerte), varredura agrupando por
  usuário, `NotificadorAlteracoes`, coluna `processo_alteracoes.notificada_em`, comando
  `monitoramento:digest` às 18h e `MonitoramentoDigestNotification`. Validado em prod: alteração
  de vara semeada em processo real gerou alerta ALTO com "Vara Única → 9ª Vara Cível" e a ressalva
  de data de detecção; seed removido por ID. Suíte Feature: **2558✓ / 17144 asserções**
  (3 falhas alheias, em consultas/certidões/palette, que falham isoladas e não tocam alerta).
