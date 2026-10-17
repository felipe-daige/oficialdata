---
status: em-andamento
atualizado: 2026-10-17
owner: Felipe
tags: [produtos, consulta-cnpj, monitoramento-continuo, certidoes, vencimento]
---

# Renovação automática de certidões + aba Vencimentos

Spec de 2026-10-14, desenhada com o Felipe.

## Estado (revisado em 2026-10-17)

Auditoria encontrou quatro bugs de mensagem/estado, corrigidos em 17/10 junto da agenda CRF e
recuperação de avisos. [Implementação e validação](renovacao-avisos.md#correções-e-apresentação-objetiva--17102026).
Permanece pendente o e2e com execução real no worker até recebimento nos dois canais.

- [x] Coluna `modo` (prod via ALTER), agenda, liga/desliga, executor horário em expediente, alertas
      `certidao_renovada`/`certidao_renovacao_pausada`, supressões, resumo das 18h + WhatsApp, aba
      Vencimentos, botão no resultado, painel do monitoramento — tudo com teste.
- [x] **Flag `CERTIDOES_RENOVACAO_HABILITADA` ligada para clientes desde 15/10.** Config resolvida
      no app em 17/10: `true`; WhatsApp também habilitado. O estado antigo de piloto foi superado.
- [x] e2e pago em prod (conta do Felipe, 14/10): guarda "já renovada", emissão nova (CRF, lote 946),
      duas etapas (TJMS, lote 948 → pedido 94 baixado em 6 min), inelegível, resumo por e-mail.
- [ ] e2e do agendador ao vivo: 15/10 10:05 SP (assinatura 107, TJMS criminal).
- [x] Conferência visual (Chrome headless, claro/escuro, desktop/celular): aba, lote (mesa de
      análise), painel, modal e e-mail do resumo.

⚠️ **Assinaturas de teste ligadas na conta do Felipe (user 1):** 105 (STJ, 07/01/2027), 106 (CRF Banco
do Brasil, 06/11), 107 (TJMS criminal, 15/10), 108 (TJMS cível, 06/11). Renovam e cobram de verdade
até alguém desligar.

⚠️ **O controle mora no CORPO do card, não no resumo.** A vista "mesa de análise" do resultado
(`public/js/consulta-mesa.js`) descarta o resumo quando ele não tem formulário — o botão sumia com JS
ligado (8 controles sem JS, 0 com JS, lote 941).

## Objetivo

O cliente não quer ser **lembrado** de que a certidão vai vencer. Quer que ela **continue válida**.
Duas peças:

1. **Aba Vencimentos** em Consultas: toda certidão já consultada, a mais recente por alvo × tipo,
   ordenada pelo vencimento.
2. **Botão "Renovar automaticamente"** no resultado da consulta e em cada linha da aba. Ele cria um
   monitoramento daquela fonte para aquele alvo, agendado pelo vencimento: o sistema reemite antes
   de a certidão vencer e avisa **só no dia em que a renovação roda**, já com o resultado.

Requisitos ditos pelo Felipe:

- sem spam e sem flood: se forem muitas renovações, **um e-mail só**;
- a renovação roda **antes** do vencimento, com folga (opção B): prazo típico de emissão da fonte
  + 3 dias;
- sempre em **dia útil e horário comercial**.

## O que já existe, e por que não basta

| Peça | Hoje | Lacuna |
|---|---|---|
| `certidoes` | guarda a mais recente por `(user_id, alvo_documento, tipo)`, com `valida_ate` | nenhuma tela lista os vencimentos (`AtalhosCarteira` só mostra o recorte de 15 dias na etapa 1) |
| Alerta `certidao_vencendo` (detectores 3c/3d do `AlertaCentralService`) | escada 15/7/1 antes e +1/+7/+15 depois, configurável no perfil | só **avisa**; o e-mail só sai para as visões `contador` e `imobiliaria` (`CatalogoAlertas`), e o advogado fica só com a Central; não manda WhatsApp |
| `MonitoramentoAssinatura` à la carte | alvo + `fontes` + `proxima_execucao_em` + executor diário + freio de consumo + pausa sem saldo + retry + digest às 18h | só repete por frequência fixa (`frequencia_dias`); não sabe ler a validade da certidão |

Decisão: **não criar um subsistema novo.** A renovação é um **modo** da assinatura de monitoramento
que já existe. O motor de disparo, a cobrança, o estorno, o freio e o digest são reaproveitados.

## Dados

`monitoramento_assinaturas.modo` — `varchar(20) NOT NULL DEFAULT 'frequencia'`, com os valores
`frequencia` (tudo o que existe hoje) e `vencimento`.

- Editar `2026_01_14_000003_create_monitoramento_assinaturas_table.php` (regra do projeto: nunca
  migration nova). Em prod, aplicar à mão:
  `ALTER TABLE monitoramento_assinaturas ADD COLUMN modo varchar(20) NOT NULL DEFAULT 'frequencia';`
- Atualizar `docs/plataforma/schema.md` no mesmo commit.
- No modo `vencimento`: `fontes` tem **exatamente uma** chave, `frequencia_dias` é ignorado e
  `proxima_execucao_em` sai da regra de agenda abaixo.
- **Unicidade por código, não por banco:** no máximo uma assinatura `vencimento` não cancelada por
  `(user_id, alvo, chave)`. As uniques da tabela usam `plano_id`, que é NULL no à la carte, e em
  Postgres `NULL != NULL`.
- 🔴 **`ContratarRecorrencia` faz merge na assinatura viva do alvo.** Esse merge passa a procurar
  **só `modo = 'frequencia'`**. Sem isso, contratar um monitoramento mensal do mesmo CNPJ fundiria
  as fontes dentro da assinatura de renovação, e vice-versa.

## Elegibilidade

Uma certidão pode ter renovação automática quando:

1. tem `valida_ate`, **ou** tem apontamento e data de emissão (ver "Com apontamento");
2. o tipo não está em `certidoes.alvo_proprio` (inteiro teor pede matrícula, cartório e município,
   que a assinatura não guarda);
3. não é `FonteSemVeredito` (registro, marca, parcela não é certidão que se renova);
4. `CatalogoFontesAvulsas::motivoNaoMonitoravel($tipo, $tipoPessoa)` devolve `null`. Isso já cobre
   `requer_dados`, `indisponivel` e `sensivel`. Fonte sensível fica de fora nesta versão.

Fonte única: `RenovacaoCertidao::motivoInelegivel(Certidao): ?string`. A aba e o botão leem dela.
Fonte inelegível mostra o motivo escrito, nunca um botão cinza mudo.

Status com apontamento **é elegível**, mas não renova pelo vencimento: vira **acompanhar até
regularizar** (seção abaixo). Ordem das checagens: sem veredito → sem data-alvo → alvo próprio →
catálogo.

## Quando a renovação roda

`AgendaRenovacao::proximaExecucao(Certidao $certidao): CarbonImmutable` (retorno em UTC).

1. **Antecedência em dias úteis:**
   - **CRF FGTS regular:** primeiro dia útil **após** vencer (`antecedencia_por_fonte.crf_fgts=-1`),
     pois a origem devolve a certidão atual enquanto vigente. A exceção é explícita no modal e painel;
   - fonte instantânea: **3**;
   - fonte assíncrona (`FonteDuasEtapas` ou `FonteEntregaEmail`): **8** (prazo de até 5 dias úteis
     + 3);
   - override por chave em `config('certidoes.renovacao.antecedencia_dias_uteis.<chave>')`.
2. **Teto:** a antecedência, em dias corridos, nunca passa de **25% da validade** da certidão
   atual (`valida_ate − emitida_em`). Sem o teto, uma certidão judicial de 30 dias com 8 dias úteis
   de antecedência seria renovada a cada ~19 dias. Sem `emitida_em`, não aplica teto.
3. **Data:** `valida_ate` menos a antecedência, contando **para trás** só dias úteis.
4. **Horário:** 10:00 em `America/Sao_Paulo`.
5. **Expediente** = `ExpedienteCartorio::de(config('certidoes.renovacao.expediente'))`: seg–sex,
   09:00–17:00 SP, feriados nacionais (fixos e móveis), que esse helper já calcula. Não escrever um
   segundo calendário.
6. **Data já passada** (o cliente liga a renovação numa certidão que vence amanhã): o próximo
   horário útil a partir de agora, com no mínimo 1 h de folga.

### Com apontamento: acompanhar até regularizar (decisão de 2026-10-15)

O Felipe definiu: o resultado importa, não só a fonte, e a regra vale para todas. Uma CNDT
positiva vale 180 dias, mas o cliente quer saber quando a empresa regulariza, não esperar 6 meses.
Uma CND Estadual recusada nem tem validade.

- **Quem decide é o resultado:** `RenovacaoCertidao::temApontamento()` (classificador canônico
  `CertidaoBadge`). "Positiva", "Irregular" do CRF e "Devedor" entram. "Positiva com efeitos de
  negativa" é regular e renova pelo vencimento.
- **Data:** emissão + `certidoes.renovacao.acompanhamento_dias` (30) corridos, no primeiro dia útil
  a partir dali, às 10:00 SP. **Nunca depois** da data que o vencimento daria: certidão curta
  continua renovando antes de vencer.
- **Sem validade:** com apontamento e `emitida_em`, é elegível. Sem apontamento e sem validade,
  continua `sem_validade`.
- **Troca sozinha:** a agenda lê o status da certidão em mãos. Quando a consulta seguinte sai sem
  apontamento, o `CertidaoRegistro` reagenda pela regra do vencimento, e nada muda na assinatura
  (o `modo` continua `vencimento`).
- **Certidão em mãos** (`certidaoDa`/`estadosDoLote`) = a **emitida por último**. Empate: a de
  validade maior. Antes era a de validade maior, e a positiva nova perderia para a negativa antiga.
- **Textos:** botão "Acompanhar até regularizar" / "Consultaria em dd/mm"; ligado "Acompanhamento
  ligado · próxima consulta em dd/mm". No resumo: "segue com apontamento" (alta), "regularizada"
  (baixa, pelo status anterior via `getPrevious()`) ou "renovada".
- **Aba Vencimentos:** a com apontamento sem validade aparece no fim, com "sem validade · com
  apontamento". Os filtros de prazo não a mostram.

### Sem emissão: acompanhar até emitir (decisão de 2026-10-15)

A origem respondeu e **não emitiu** (INDETERMINADO — o `611` da CND Federal, "informações
insuficientes para emitir pela internet"). Em 30 dias, 13 de 44 CND Federal deram isso (8 alvos).
Vale para qualquer fonte, exceto certidão judicial de duas etapas (lá o INDETERMINADO é pedido que
o tribunal não concluiu, já estornado: motivo `pedido`).

- **Não grava em `certidoes`.** A tabela é "certidão de fato emitida" e tem ~40 leitores (dossiê,
  reuso de certidão vigente, relatórios). A assinatura nasce **sem certidão em mãos**: mesmo `modo`
  (`vencimento`), uma fonte, o alvo do resultado. `certidaoDa()` nulo = acompanhar até emitir.
- **Botão:** no card do resultado, quando o bloco é INDETERMINADO e o produto não tem certidão em
  mãos para o alvo. O `ref` do controle é `resultado:chave`; `POST /app/consultas/renovacao` com
  `resultado_id` + `chave`, e o servidor relê o status gravado (`motivoInelegivelEmissao`) — o
  botão não decide nada. Com certidão em mãos, delega ao `ligar()` de sempre.
- **Destaque (pedido do Felipe):** faixa com a frase do que acontece e botão **sólido**
  ("Acompanhar até emitir", "Primeira tentativa em dd/mm"), empilhada sempre — na mesa de análise
  a coluna é estreita até no desktop. Mesmo desenho para "Acompanhar até regularizar". A aba
  Vencimentos usa a versão compacta (`compacto`).
- **Agenda:** `AgendaRenovacao::proximaTentativaEmissao()` = agora + 30 dias, primeiro dia útil,
  10:00 SP. Depois de cada tentativa, +30 (não o "próximo dia útil" do retry: quem destrava a
  emissão é o contribuinte, e tentar amanhã pagaria a mesma recusa).
- **Fim:** na 3ª tentativa sem emitir, pausa (`falhas`) com "Paramos de tentar emitir a {fonte} de
  {alvo}". Quando a certidão sai, o `CertidaoRegistro` cria a linha, o `aoRegistrar()` acha a
  assinatura (alvo + chave) e reagenda pelo vencimento — ou pelo acompanhamento, se sair com
  apontamento. O resumo diz "emitida" (`wasRecentlyCreated`).
- **Comprovante NOSSO, só quando não há documento da origem:** o que o provedor manda no
  INDETERMINADO é, em geral, um arquivo "sintetizado" dele ("Este é um arquivo de visualização de
  consulta sintetizado", "API: Receita Federal / PGFN"), que expunha o provedor e parecia erro
  nosso. O `arquivar(recusarSintetizado: true)` descarta esse arquivo sem gravar
  (`ComprovanteArquivador::MARCA_SINTETIZADO`), e o `arquivarSemEmissao()` gera
  `reports.consulta-evidencia` com veredito **"Sem emissão"**, a mensagem literal da origem e o
  "O que fazer" do card (`ResultadoDetalhePresenter::notaSemEmissao`). 🔴 **Documento da origem
  FICA:** dos 47 INDETERMINADO medidos em 2026-10-15, 14 tinham a tela do órgão ou a certidão do
  robô (TJSP, TRF, MPSP, PGE-SP, Caixa, CGU). A 1ª versão trocava tudo pelo nosso e foi corrigida
  na mesma noite, antes de afetar consulta real. Duas etapas fica de fora
  (`pedeComprovanteSemEmissao`).
- 🔴 **INDETERMINADO não quer dizer sempre "o órgão recusou".** Três travas, as mesmas no card
  (botão), no motor e no backfill: (1) a fonte **emite certidão** (`FonteDocumentoVigente` +
  `documentoComVigencia()`, o gate de `certidoes`; busca de processos diz INDETERMINADO para "não
  dá para afirmar"); (2) a **origem respondeu** (`_fontes_meta.status` = `indeterminado` ou
  `sucesso`; `retry`/`fatal` é falha nossa sem cobrança, como "a emissão direta na Receita não
  concluiu desta vez"); (3) o bloco **não traz código nem validade** (há robô de 2026-09-04
  gravado INDETERMINADO com a certidão em mãos). `RenovacaoCertidao::blocoSemEmissao()`,
  `origemRespondeu()`, `fonteEmiteCertidao()`.
- **Antigos:** `php artisan comprovantes:sem-emissao [--force] [--resultado=ID]` aplica a mesma
  regra. Simula por padrão; o sintetizado vai para `comprovantes-substituidos/` (fora de Meus
  Arquivos e da cota, sem apagar) e o caminho fica em `comprovante_provedor_arquivo`.

## Execução

- O `monitoramento:executar-pendentes` das 04:00 **ignora** o modo `vencimento`.
- Agenda nova: `monitoramento:executar-pendentes --modo=vencimento`, de hora em hora, seg–sex,
  09:00–17:00 SP. O comando também confere `ExpedienteCartorio::aberto(now())`: em feriado, sai
  sem fazer nada. Os retries do modo `vencimento` rodam nesta mesma execução, então também ficam
  no horário comercial.
- **Guardas antes de cobrar, nesta ordem:**
  1. **Já renovada:** se a `certidoes` atual já empurra a próxima data para o futuro (o cliente
     reemitiu à mão), reagenda e **não cobra**;
  2. **Pedido aberto:** se há um `CertidaoPedido` aberto do mesmo `(user, alvo, tipo)`, adia 1 dia
     útil. Sem isso o retry pediria a mesma certidão duas vezes;
  3. **Freio de consumo:** adia, como já faz hoje;
  4. **Saldo insuficiente:** pausa com motivo `saldo` e vira um item no resumo do dia, **sem**
     e-mail imediato (ver "Avisos").
- O disparo usa `DispararConsultaMonitoramento`, com o lote marcado com a origem nova
  `TelaOrigemConsulta::RENOVACAO_CERTIDAO = 'renovacao_certidao'`. **Essa origem é o único gate**
  das supressões abaixo.
- **Rede de segurança:** logo depois do disparo, `proxima_execucao_em` vai para o próximo dia útil
  às 10:00. Se a renovação falhar, o retry já está agendado.
- 🔴 **Quem reagenda de verdade é o escritor de `certidoes`.** Quando `CertidaoRegistro` grava uma
  certidão nova com `valida_ate`, ele procura a assinatura `vencimento` ativa daquele
  `(user, alvo, tipo)` e recalcula `proxima_execucao_em`. É o único ponto que cobre os três
  caminhos (certidão instantânea, duas etapas e por e-mail) e a reemissão manual. Antes de
  implementar, **varrer todos os escritores** de `certidoes` (`CertidaoPedidoService`,
  `certidoes:vincular-orfaos` etc.): cada um precisa passar por esse gancho.

## Falhas, saldo e cancelamento

- Ciclo com erro, ou certidão não emitida (`INDETERMINADO`, `NAO_ENCONTRADA`, `INDISPONIVEL`):
  o retry é a rede de segurança do dia útil seguinte. A pipeline estorna a fonte fatal, como sempre.
- **3 ciclos seguidos sem certidão nova** → pausa com motivo `falhas` e um item no resumo:
  "Não conseguimos renovar {certidão} de {alvo}. A atual vence em dd/mm." A contagem sai das
  `monitoramento_consultas` com erro desde a última renovação bem-sucedida, sem coluna nova.
- Pausada ou cancelada, os alertas `certidao_vencendo` daquela certidão **voltam** (a supressão só
  vale com a renovação ativa).
- Desligar = `cancelar()`. Não estorna nada, porque nada foi cobrado adiantado.

## Avisos (sem spam, sem flood)

> Desde 2026-10-16: aviso **antes** (3 dias, no resumo, com falta de saldo) e **depois de toda
> execução** (inclusive sem emissão, mesma certidão e falha), em
> [`renovacao-avisos.md`](renovacao-avisos.md).

Regra: resumo diário às 18h, **1 e-mail e 1 WhatsApp por usuário na rodada**, quando houver
resultados, pausa ou previsão. O WhatsApp deduplica por usuário e data. Recuperação de envio falho
recoloca o aviso na fila; `notificado_em` não comprova recebimento.

- O resultado de cada renovação vira um `Alerta` do tipo novo `certidao_renovada`, categoria
  `monitoramento`. Ele entra no `CatalogoAlertas` servindo **todas** as visões: é serviço
  contratado, e não inferência nossa. Severidade `alta` quando sai `Positiva` ou na pausa por
  falha; `baixa` no resto (isso ordena a Central, não toca campainha).
- `AlertaCentralService::notificarSeRelevante` **nunca** manda e-mail imediato de
  `certidao_renovada`. Sai cedo **sem marcar `notificado_em`**, o mesmo padrão da cadência e da
  visão, para o alerta continuar na fila do digest.
- **E-mail:** o `monitoramento:digest` das 18:00 SP passa a incluir os `certidao_renovada`
  pendentes, de qualquer severidade, numa seção **"Certidões renovadas"**. Positivas e falhas vêm
  no topo. Cada item traz alvo, certidão, situação, nova validade, link do PDF (Meus Arquivos) e
  link da aba Vencimentos. É o **mesmo** e-mail das outras novidades do monitoramento, não um
  segundo.
- **WhatsApp:** o `MonitoramentoDigestNotification` ganha `WhatsappChannel` **só quando** o resumo
  tem eventos ou previsões de certidão. É uma mensagem curta, sem emoji, com tópicos por certidão:
  "{N} certidões renovadas hoje, 1 com apontamento. Detalhes no e-mail e em {url}."
  Dedup por usuário + data.
- Preferências respeitadas: `alertas_monitoramento` (e-mail) e `whatsapp_avisos` (WhatsApp).
- PDF da fonte vai **anexo nos dois canais quando há apontamento ou regularização**, desde
  17/10/2026. Um documento original ou pacote único identificado; teto de 15 MB/40 documentos,
  com fallback pelos links. [Contrato](renovacao-avisos.md#comprovantes-anexos--17102026).

### Supressões (sem aviso duplicado)

Quando o lote tem origem `renovacao_certidao`:

| Caminho que hoje avisaria | O que acontece |
|---|---|
| `AvaliarMudancaSituacao` (piorou, melhorou, pendências, `certidaoVencendo`, `fonteMudou`) | não notifica; o `certidao_renovada` já carrega o resultado |
| `CertidaoPedidoService` → `CertidaoProntaNotification` / `CertidaoLoteProntoNotification` (e-mail + WhatsApp imediatos da certidão de duas etapas) | não notifica; a conclusão gera o `certidao_renovada` do dia em que ficou pronta |
| `AvisoConsultaConcluidaService` (kit por e-mail, opt-in) | não envia |
| `MonitoramentoNotifier::assinaturaPausadaSemSaldo` (e-mail imediato) | vira item do resumo |
| Detectores 3c/3d (`certidao_vencendo`) | ignoram o `(user, alvo, tipo)` com renovação ativa |

## Interface

Toda tela nova valida tema claro e escuro, desktop e celular (preferência permanente).

### Botão no resultado

Em `consulta/partials/detalhe-blocos.blade.php`, no bloco de certidão que tem Validade:

- **elegível e desligada:** botão "Renovar automaticamente";
- **ligada:** chip "Renovação automática · próxima em dd/mm" + "Desligar";
- **inelegível:** nada no bloco (o motivo aparece na aba).

O modal de confirmação mostra a fonte, o alvo, a data prevista (já em dia útil), o custo de cada
renovação ("dentro da sua cota" quando é cortesia; senão o valor da tabela de hoje, com o aviso de
que vale a tabela do dia da renovação) e a frase "Avisamos só no dia da renovação, num resumo
único por e-mail e WhatsApp." Ligar **não cobra**.

### Aba Vencimentos

- Rota `GET /app/consultas/vencimentos` (`app.consulta.vencimentos`). Em `AbasConta`, família
  `consultas`: Nova consulta · Histórico · **Vencimentos** · Monitoramento.
- Dados: `certidoes` do dono da conta com `valida_ate`, menos `FonteSemVeredito`. A tabela já é a
  mais recente por alvo × tipo, então não precisa de `DISTINCT`.
- Colunas: Alvo (nome + documento formatado) · Certidão · Situação (`CertidaoBadge`) · Emitida ·
  Válida até · Dias (vencida em destaque) · Renovação (liga/desliga, ou o motivo de não poder) ·
  PDF.
- Filtros: Todas · Vencem em 15 dias · Vencidas · Com renovação ligada. Busca por alvo. Ordenada
  por `valida_ate` crescente. Paginação sem reload (padrão `clearance-notas.js`).
- Endpoints compartilhados com o botão:
  - `POST /app/consultas/renovacao` (`certidao_id`) liga;
  - `DELETE /app/consultas/renovacao/{assinatura}` desliga.

  Os dois são escopados à conta e passam pelo mesmo gate de permissão de contratar monitoramento,
  porque gastam saldo. Rota nova exige `route:cache`.

### Painel `/app/monitoramento`

As renovações do mesmo alvo saem numa ficha só, "Certidões que renovamos", uma linha por certidão
(`MonitoramentoController::fichasDaCarteira`). Cada linha diz o que fazemos com ela, pela mesma
certidão que o executor lê (`certidaoDa`): "Renova antes de vencer · vence em", "Acompanha até
regularizar" ou "Tenta emitir de novo", com a próxima data, o preço e o próprio ⋮ (pausar,
reativar, desligar). O ⋮ da ficha age em todas. Os contadores do topo contam fichas; custo e
próxima data seguem por assinatura. O monitoramento por frequência do mesmo alvo fica na ficha dele.
Editar frequência não se aplica.

## Cobrança

A mesma do monitoramento à la carte: `custoCiclo()` → `CatalogoFontesAvulsas::precificar([chave],
user)`. Dentro da cota é cortesia, acima dela vale o preço do plano, e acordo personalizado e
emolumento seguem as regras vigentes. O débito acontece no disparo e o estorno fica com a pipeline.
Nenhuma regra de preço nova.

## Testes (Pest, TDD)

- `AgendaRenovacao`: instantânea 3 dias úteis; assíncrona 8; override por config; teto de 25%;
  vencimento na segunda cai para a quarta anterior; feriado móvel; data passada cai no próximo
  horário útil; resultado em UTC equivalente às 10:00 SP.
- Elegibilidade: os 4 critérios, um teste de cada lado da fronteira.
- Executor: o das 04:00 ignora `vencimento`; o horário fora do expediente e o feriado não disparam;
  as 4 guardas (já renovada não cobra, pedido aberto adia, freio adia, sem saldo pausa sem e-mail
  imediato).
- Reagendamento: `CertidaoRegistro` com validade nova move `proxima_execucao_em`; a reemissão
  manual também move.
- `ContratarRecorrencia` não funde dentro de assinatura `vencimento`.
- 3 falhas seguidas pausam com `falhas`, e o alerta `certidao_vencendo` volta.
- Avisos: 5 renovações no mesmo dia = **1** digest e **1** WhatsApp; `certidao_renovada` nunca sai
  imediato; cada supressão da tabela é testada com o lote `renovacao_certidao` e com um lote
  normal (o normal continua avisando).
- Aba: escopo da conta (membro vê as do dono, outra conta não vê nada), filtros, ordem, inelegível
  mostra o motivo.
- Quebrar de propósito e ver vermelho antes de aceitar verde (memória
  `feedback_assercao_que_nao_pode_falhar`).

## Fora de escopo (v1)

- Ligar renovação em massa na aba.
- Antecedência escolhida por certidão.
- Relatório analítico anexo; o comprovante da fonte entrou no escopo em 17/10, conforme regra acima.
- Fonte que pede dado extra do alvo (inteiro teor, matrícula) e fonte sensível.

## Riscos

- **Certidão de validade curta custa mais.** Renovar antes do vencimento encurta o ciclo. O teto
  de 25% limita o custo a cerca de 1,3× numa certidão de 30 dias.
- **Roteamento muda o custo.** Fonte com caminho próprio que depende de sessão (eproc via gov.br)
  sai pela revenda paga quando a sessão cai. A renovação segue o roteamento normal, sem regra
  própria.
- **Tabela vazia em prod.** `monitoramento_assinaturas` tem 0 linhas hoje: o modo novo é o
  primeiro uso real do executor. Fazer um e2e com o worker antes de anunciar.

## Log de progresso

- 2026-10-17 — Comprovantes da fonte anexados ao resumo de apontamento/regularização por
  e-mail e WhatsApp; pacote único com índice, snapshot do evento e fallback por links.
- 2026-10-17 — Correções autorizadas: mudança de situação independente da validade, pausa efetiva
  e motivo visível, limpeza de previsões, agenda CRF após vencer, recuperação da fila e mensagens
  compactas; testes e revisão visual em `renovacao-avisos.md`.
- 2026-10-17 — Auditoria conferiu flags/agenda e fluxo de mensagens: 240 testes existentes
  aprovados, 1 expectativa antiga e 4 bugs reproduzidos; entrega reaberta para os ajustes em
  `renovacao-avisos.md`, sem alterar o comportamento de produção.
- 2026-10-14 — Spec desenhada com o Felipe: renovar (não só avisar), opção B de antecedência, dia
  útil e horário comercial, um e-mail por dia, sem flood.
- 2026-10-14 — Implementado em 10 commits (`40b51187`..`43872ae`), atrás da flag desligada. Testes:
  `tests/Feature/Monitoramento/{RenovacaoModo,AgendaRenovacao,RenovacaoCertidao,RenovacaoAlertas,ExecutarRenovacao,RenovacaoSupressoes,RenovacaoDigest,VencimentosTela,RenovacaoNoResultado}Test.php`
  (banco próprio `tests/phpunit-renovacao.xml`). O executor horário já está no agendador de prod e
  roda vazio enquanto ninguém ligar renovação. Falta: e2e pago, conferência visual e ligar a flag.
- 2026-10-14 — Revisão final da branch (`ab00e4a7`): corrigida a cobrança em laço quando a origem
  devolve a MESMA certidão (2ª via da CND Federal/TJDFT/CRF) — só conta como renovada a certidão
  que empurra a data-alvo; contador de tentativas com marco próprio (`tentativas_desde`, ALTER em
  prod). Também: chave vendida × `_direta`, reativar pelo painel, pausa fora do "renovada",
  apontamento pelo classificador canônico. **Decisões abertas para o Felipe antes de ligar:**
  (1) a renovação cobra o preço de FORA da cota — o monitoramento inteiro nunca passou pela
  franquia; (2) origem que só reemite DEPOIS do vencimento gasta 3 tentativas e pausa —
  definir `antecedencia_por_fonte` (ex.: 0) para essas fontes.
- 2026-10-14 — e2e pago e conferência visual (ver Estado). Corrigido no caminho: texto do extrato
  ("Renovação automática — {certidão} de {alvo}"), aba em cartões no celular, `min-h-[44px]` que não
  existia no CSS compilado, texto "intervalo mais curto" no painel, botão sumindo na mesa de análise
  (movido para o corpo do card). Botão redesenhado no padrão do "Cotar monitoramento" (azul-claro com
  ícone + "Renovaria em dd/mm"; ligada = faixa verde; pausada = faixa âmbar com motivo e Religar).
  Os endpoints de ligar/desligar devolvem o HTML do partial — o JS não repete o desenho. WhatsApp do
  resumo não testado ao vivo: o telefone da conta do Felipe é fixo e o canal só envia para celular.
- 2026-10-15 — Certidão com apontamento passa a **acompanhar até regularizar** (consulta a cada 30
  dias da emissão; ao regularizar, volta à renovação pelo vencimento), pelo resultado e para
  qualquer fonte, com ou sem validade. Motivo: CNDT positiva do lote 947 só renovaria em 07/04/2027.
  Teste: `tests/Feature/Monitoramento/RenovacaoApontamentoTest.php`.
- 2026-10-15 — **Acompanhar até emitir** (INDETERMINADO, qualquer fonte menos duas etapas):
  assinatura sem certidão em mãos, tentativa a cada 30 dias, pausa na 3ª; botão em faixa de
  destaque com botão sólido no card. Comprovante do INDETERMINADO passa a ser NOSSO ("Sem
  emissão" + o que fazer), no lugar do arquivo sintetizado do provedor. Teste:
  `tests/Feature/Monitoramento/RenovacaoSemEmissaoTest.php`.
- 2026-10-15 — Corrigido: o comprovante nosso só substitui o arquivo sintetizado do provedor ou a
  falta de arquivo; documento da origem fica. Backfill `comprovantes:sem-emissao` para os antigos.
- 2026-10-15 — Travas do "sem emissão" (fonte de certidão, origem respondeu, bloco sem código nem
  validade) depois de medir os 47 INDETERMINADO de prod: o backfill caiu de 32 para 18 (16 CND
  Federal com o sintetizado + 2 TRF que o CJF disse não gerar).
- 2026-10-15 — Agendador ao vivo: 10h05 renovou a 107 sozinho (débito único, pedido baixado,
  próxima em 09/11). Achado e corrigido: a janela 09h–17h estava em UTC (`between()` antes de
  `timezone()`), então rodava 06h–13h de SP e nunca às 14h, 15h e 16h. Nada rodou fora de hora,
  porque o comando confere o expediente antes. Teste no `RenovacaoModoTest`.
- 2026-10-15 — e2e pago dos fluxos novos (lote 947, AGIL): ligar pelos endpoints não cobra; CNDT
  positiva (109, lote 960) e CND Estadual positiva sem validade (111, lote 961) reconsultadas,
  seguem positivas, próxima em 16/11, um aviso "segue com apontamento" cada; CND Federal 611 (110,
  lote 959) tentou emitir, voltou sem emissão, cobrou R$ 0,98, sem aviso, próxima em 16/11; pausa
  da emissão testada sem custo (limite baixado na execução) com aviso "Paramos de tentar emitir".
  Visual claro/escuro, desktop/celular: card (mesa), modal, aba, painel, e-mail e PDF sem emissão.
  Corrigido no caminho: resumo chamava acompanhamento de "renovada" (`350c17eb`), regular que volta
  positiva dizia "segue com apontamento", modal prometia aviso em toda tentativa (`cadadc69`).
- 2026-10-15 — **Ligada para clientes** (default de `CERTIDOES_RENOVACAO_HABILITADA` = `true`,
  `config:cache` em app/scheduler/workers e restart dos workers), com OK do Felipe depois de todos
  os casos passarem. Seguem abertas as decisões de produto listadas acima.
- 2026-10-16 — Painel: uma ficha por empresa para as renovações, uma linha por certidão com o que
  fazemos com ela (renovar, acompanhar até regularizar, tentar emitir) e ações próprias. Antes saía
  uma ficha por assinatura: três da mesma empresa, cada uma com "1 item" e o mesmo texto genérico.
- 2026-10-16 — e2e manual adiantado (lotes 979–981) mostrou execuções que cobram sem avisar e a
  CRF devolvendo a mesma certidão antes de vencer. Spec do aviso antes/depois em
  [`renovacao-avisos.md`](renovacao-avisos.md); decisão da CRF pendente.
- 2026-10-16 — Avisos antes e depois implementados ([`renovacao-avisos.md`](renovacao-avisos.md)).
  A mesma certidão devolvida deixou de virar "renovada" (alerta 1388).
