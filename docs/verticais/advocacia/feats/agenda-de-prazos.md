---
status: concluido
atualizado: 2026-10-18
owner: Felipe
tags: [verticais, advocacia, feats, agenda-de-prazos]
---

- [x] 18/10/2026 — Calendário/filtros extraídos para `public/js/prazos.js` reinicializável por raiz `data-spa-init`, preservando detalhes/ICS e cópia pública. Entrada de 160 ms, histórico imediato e movimento reduzido; regressão 1440/390 claro/escuro aprovada. [Registro e evidências](../../../plataforma/spa.md#áreas-de-uso-frequente--18102026).

# Agenda de prazos + feed .ics

> **Status:** F1–F7 e redesign entregues (2026-10-15) — **fechada**
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)
> **Depende de:** [digest-e-alertas.md](digest-e-alertas.md)

## Contexto

O contexto e as fases de agosto abaixo são históricos. O contrato vigente da apresentação é a seção seguinte; em particular, a agenda informa **inícios**, sem determinar vencimento ou continuidade de prazo.

## Redesign vigente — 15/10/2026

- [x] Composição visual aprovada aplicada somente ao conteúdo: lista por dia como padrão, cabeçalho sem KPIs, busca por cliente/processo, tipos e navegação mensal. A preferência existente Calendário/Lista continua válida.
- [x] Linha selecionada abre data, cliente, evento, CNJ, classe e origem **quando sustentada pelo dado existente**. Nenhum teor integral foi adicionado à ilha JSON; não inventar trecho da movimentação, horário ou origem de audiência. Painel lateral no desktop, tela inteira no celular, foco contido em modal móvel, Escape, retorno ao disparador e rolagem com ações acessíveis.
- [x] Eventos anteriores continuam no recorte real de **14 dias anteriores e 90 seguintes**. O mês não permite navegar fora dessa janela. “Em curso” saiu da apresentação: a data de início não prova que o prazo ainda esteja correndo. Sem estados inferidos de vencido/concluído, cálculo jurídico ou alteração dos eventos ICS.
- [x] Monitorar usa `POST /app/processos/verificar-cobertura` e `POST /app/processos/monitorar`: preço e unidade do `PrecoMonitoramento`, frequência de `Processo::PERIODOS`/piso do serviço, vínculo existente e aceite explícito até quando gratuito. A prévia ganhou `monitoramento.{preco,unidade,frequencia_minima_dias}`; `preco_monitoramento_confirmado` é opcional e recusa divergência com 409, além do guard avulso existente. Nenhum preço, fonte ou regra comercial foi alterado.
- [x] ICS: escolher Google/Outlook/Apple/outro → instruções e assinatura por URL; gerar é ação explícita. Substituir/revogar têm confirmação curta própria, sem `confirm()`/`alert()`. Erro conserva endereço; plano sem `agenda_ics` continua sem gerar/publicar feed. Não prometer remoção imediata de cópias já salvas em aplicativos externos.
- [x] Impressão usa a lista com o recorte selecionado e abre o conteúdo de Eventos anteriores; endereço de assinatura não vai ao papel. Navegação SPA desmonta listeners/trava de foco e ignora prévias abandonadas.

Instruções de conexão conferidas nos guias oficiais: [Google Agenda](https://support.google.com/calendar/answer/37100), [Outlook](https://support.microsoft.com/pt-br/office/importar-ou-assinar-um-calend%C3%A1rio-no-outlook-com-ou-no-outlook-na-web-cff1429c-5af6-41ec-a5b4-74f2c278e98c), [Apple](https://support.apple.com/pt-pt/102301). A atualização é controlada pelo aplicativo, sem intervalo prometido.

**Arquivos da entrega:** `PrazosController.php`, trechos de prévia/aceite em `ProcessosController.php`, comentário de janela em `AgendaPrazos.php`; `processos/prazos.blade.php`, `_prazo-linha.blade.php`, `_prazos-paineis.blade.php`; `public/css/prazos.css`, `public/js/prazos-paineis.js`; regressões `AgendaPrazosTest.php`, `ConfirmacaoMonitoramentoTest.php` e `tests/Frontend/{prazos-redesign.test.mjs,fixtures/prazos-redesign.php}`. Documentação nesta ficha, README do produto e uma linha no backlog.

**Verificações e capturas:** build Vite, Pint e 40 testes PHP/228 asserções de agenda/ICS/confirmação aprovados. Chromium em 1536/1440/1024/390/320 px, claro/escuro: lista, seleção, calendário, filtros, janela, foco/Tab/Escape, rolagem, assinatura, confirmação e falha 409; cenários complementares de mensalidade, gratuidade, sessão, conexão, permissões, vazio, impressão e SPA. As respostas do navegador são sintéticas e interceptadas; não houve consulta paga, envio ou ativação real. Isso não homologa disponibilidade dos tribunais nem a sincronização por aplicativos externos/aparelhos físicos.

Evidências em `assets-privados/prazos-redesign-20261015/`: `validacao.json`, `pauta.pdf`, `agenda-*`, `detalhes-*`, `monitoramento-*`, `calendario-*`, `anteriores-*`, `permissao-*`, `vazio-*`, `falha-conexao-*`, `sessao-expirada-*`. O fixture exige `APP_ENV=testing` e o banco exclusivo `oficialdata_test_prazos`, com transação revertida; gerar seu JSON com o container de teste em `/tmp/prazos-fixture.json` antes de executar `node tests/Frontend/prazos-redesign.test.mjs`. A rodada inicial encontrou concorrência no banco compartilhado; as provas acima são da rodada isolada.

Log 15/10/2026 — Redesign aprovado entregue: detalhes responsivos, conexão em duas etapas e confirmação de monitoramento pelo contrato vigente; anterioridade tratada como data, sem inferência jurídica.

- [x] Polimento posterior do redesign: detalhes compactos, cópia junto ao CNJ, menu de impressão, abas com indicação bidirecional de rolagem, etapa própria de confirmação com retorno preservando frequência e logos locais dos calendários. [Registro e evidências no README do produto](../../../produtos/monitoramento-processos/README.md#polimento-pontual-da-agenda--15102026); regras comerciais e contratos preservados.

## Contexto original — agosto de 2026

O classificador já extrai `prazo_inicio_em` do teor do ato (`Data da Publicação: dd/mm/aaaa`,
presente em **38 dos 350** movimentos do corpus). Esse dado tem uma propriedade rara: é **futuro** em
relação à movimentação — dá para avisar **antes** de o prazo começar a correr.

Hoje ele vira só um badge na linha do tempo. O advogado precisa abrir processo por processo para
saber o que vence na semana.

Além dele, `audiencias` traz data marcada (1/201 no corpus — raro no TJSP de execução fiscal, mas
existe e é o compromisso mais caro de perder).

## O salto de produto

Hoje o OficialData é **um site que o advogado visita**. Com agenda + feed de calendário, vira **uma
coisa que aparece na agenda dele** — sem login, sem visitar, no mesmo lugar onde ele já organiza o
dia. É a diferença entre ferramenta e infraestrutura, e não custa nada de provedor externo.

## Estado atual

**Entregue em 2026-08-02.** `/app/prazos` + feed `.ics` público por token opaco.

## Plano de fases

- [x] **F1 — painel `/app/prazos`** (`AgendaPrazos`), agrupado por semana e ordenado por data.
      Janela: 90 dias à frente e **14 para trás** — prazo iniciado anteontem ainda está correndo e
      é o que não se pode perder de vista; sai marcado "Em curso", não escondido.
- [x] **F2 — audiências na mesma agenda**, com badge próprio. Audiência `Realizada`, `Cancelada`
      ou `Redesignada` **não** entra: agenda que lista o que passou vira lista de ruído (a linha do
      tempo já mostra o histórico).
- [x] **F3 — feed `.ics`** em `GET /agenda/{token}.ics`, público e sem sessão (quem busca é o robô
      do Google/Outlook). `App\Support\IcsFeed` escrito à mão: o que importa não é cobertura do
      RFC 5545, é **CRLF**, **escape de vírgula/ponto-e-vírgula** e **dobra em 75 octetos sem
      partir multibyte** — exatamente onde implementação caseira quebra e o cliente descarta o
      calendário inteiro em silêncio. Evento é de DIA INTEIRO: a fonte dá a data, nunca a hora, e
      inventar 09:00 seria fingir precisão num compromisso de prazo. `UID` estável (`prazo-{id}` /
      `audiencia-{processo}-{i}`) — sem ele o calendário duplica a cada sync.
- [x] **F4 — revogar/rotacionar** (`POST`/`DELETE /app/prazos/token`). Rotacionar invalida a
      assinatura anterior, com confirmação explícita: o efeito acontece num aparelho que o usuário
      não está olhando.
- [x] **F5 — alerta de véspera.** `AgendaPrazos::vesperas()` + digest das 18h: prazo que começa a
      correr AMANHÃ vai no e-mail do dia, e é motivo suficiente para enviá-lo mesmo num dia sem
      novidade nenhuma — é justamente o dia em que o silêncio custa caro. Um dia de antecedência e
      não três: a publicação é conhecida com pouca folga, e antecipar mais avisaria sobre prazo que
      ainda pode mudar. Guarda própria (`processo_movimentacoes.vespera_avisada_em`, delta aplicado
      à mão em prod) — a movimentação já foi notificada quando chegou, e reusar `notificada_em`
      faria um aviso engolir o outro. Só processo **monitorado** gera véspera.

- [x] **F5.1 — de quem é o prazo, e o que a agenda NÃO está vendo** (2026-08-03). Dois defeitos da
      mesma tela, achados quando `/app/prazos` apareceu vazia com prazos reais no acervo.
      1. **A agenda não dizia de quem era o compromisso.** Listava número CNJ, e o advogado lê a
         agenda pensando em cliente: uma lista de números obriga a abrir processo por processo só
         para se localizar — o trabalho que esta tela existe para eliminar. O nome da parte virou o
         texto principal, com ação e número abaixo. Precedência cliente > participante >
         `Sem cliente vinculado`, a MESMA de `MonitoramentoDigestNotification::nomeDaParte`:
         divergir faria tela e e-mail nomearem donos diferentes para o mesmo prazo. Resolvido em
         `montar()` (duas queries para a agenda inteira) e não no `select` de cada fonte, que
         exigiria duas implementações do mesmo COALESCE — uma em SQL, outra sobre jsonb.
      2. **Metade da agenda estava congelada e a tela não dizia.** Processo fora do monitoramento
         não é relido: os compromissos são os do snapshot da busca e prazo novo nunca chega.
         **Decisão: mostrar tudo, não gatear** — o dado já foi pago na busca, e gatear esvaziaria a
         tela de todos os usuários (75 processos em produção, zero monitorados). Mas cada item viaja
         declarado: banner com a contagem de PROCESSOS descobertos (dois prazos do mesmo feito são
         uma lacuna só), faixa e selo na linha, e a data da última leitura. Vermelho
         `LinhaDoTempoProcesso::COR_TRAVA` — a mesma falta relatada em duas telas, e âmbar diria
         "confira isto" quando o certo é "a trilha está interrompida".
      A ressalva viaja também na `DESCRIPTION` do `.ics`, onde importa mais: o evento vai parar num
      aplicativo de terceiro, onde ninguém viu de onde veio. Omitir o não monitorado em silêncio
      seria pior — sumiria do calendário sem o advogado saber por quê.
      **Pull mostra tudo, push só o monitorado:** `vesperas()` segue filtrando `monitorado`, porque
      e-mail é promessa de cobertura e só se promete o que se está lendo todo dia.
      `origem()` substituiu o `rotulo` cru no detalhe — o rótulo é chave de classificação
      (minúsculo, sem acento, 150 caracteres) e na certidão de não leitura era um blob que tomava a
      linha inteira sem explicar a data a ninguém. Ver
      [`../../../produtos/monitoramento-processos/filtro-movimentacoes.md`](../../../produtos/monitoramento-processos/filtro-movimentacoes.md)
      para as duas vias de `prazo_inicio_em`.

- [x] **F6 — calendário do mês e âncora no hoje** (2026-08-03). A lista crescente abria pelo
      PASSADO: a janela guarda 14 dias para trás de propósito, e em ordem de data isso empurrava o
      próximo compromisso — a única pergunta que traz o advogado aqui — para depois de uma rolagem
      inteira. Três mudanças, nesta ordem de importância:
      1. **Resumo no topo** (`AgendaPrazos::resumo()`): próximo compromisso em palavra ("hoje",
         "amanhã", "em 5 dias") + esta semana + próximos 30 dias + em curso.
      2. **O passado saiu da lista principal** para um `<details>` retrátil ACIMA dela
         (`N prazos já em curso — começaram nos últimos 14 dias e ainda correm`). Continua na tela;
         deixa de liderar. Fechado tem cara de linha clicável e diz o que guarda — chevron sozinho
         não é affordance.
      3. **Calendário do mês** como visão padrão, montado no cliente a partir de uma ilha
         `application/json` (a janela inteira já veio na requisição; trocar de mês não custa ida ao
         servidor). Dia com compromisso mostra chips com o NOME DA PARTE (o advogado reconhece
         cliente, não CNJ) e abre um painel de detalhe DENTRO da própria semana, não no fim do mês.
         Abre já expandido no próximo compromisso — ou, se não há nada à frente, no último que
         começou. No celular os chips viram pontos coloridos: é o que sustenta o "bater o olho" em
         360px. Alternância Calendário/Lista guardada em `localStorage`; sem JS a lista
         server-side continua sendo a tela, e agenda vazia fica na lista (é ela que explica de
         onde os prazos vêm).
      CSS próprio prefixado `pz-` dentro da view, não utilitário novo do Tailwind: classe inédita
      numa blade não sai no CSS servido até rodar `npm run build` e quebraria em silêncio no
      deploy. A linha do compromisso virou o partial `_prazo-linha.blade.php` — a lista e o bloco
      "em curso" mostram o mesmo item, e duplicar a marcação faria o selo de cobertura divergir
      entre eles.

- [x] **F7 — a agenda que dá para operar** (2026-08-03). O F6 respondeu "o que vem primeiro"; o
      que faltava era **recortar**: com 90 dias de janela, "o que tem do fulano" e "o que tem esta
      semana" custavam abrir processo por processo. Tudo no cliente — a janela inteira já veio na
      requisição — e **um recorte só para as duas visões**: calendário e lista filtrados de formas
      diferentes seriam duas respostas para a mesma pergunta.
      1. **Busca + filtro** (`#pz-barra`): texto (cliente, número, ação, classe — sem acento nos
         dois lados, exigir a grafia do dado é jogar contra o usuário), chips de tipo e chip de
         cobertura. Os chips de tipo **são** a legenda do calendário; a legenda passiva saiu, era a
         mesma distinção duas vezes. Clicar num tipo com os dois ligados **isola** aquele tipo (um
         clique para "só audiências") e nunca leva ao estado que não mostra nada. A lista
         server-side filtra por `data-*` no `<li>` — `[hidden]` **não vence** a classe `flex`, daí
         a regra `[data-pz-item][hidden] { display: none !important }`.
      2. **Os tiles do resumo viram filtro de período** (esta semana / 30 dias / em curso), com
         funil discreto no canto: o número sozinho responde "quantos" e deixa o usuário sem
         caminho para o "quais". O tile do próximo compromisso não filtra — **leva** até ele.
      3. **Filtrar salta e abre**: o calendário vai para o mês do primeiro resultado e já expande
         o dia. Buscar um cliente e receber um grid com dois quadradinhos marcados é obrigar a
         caçar no mês o que a busca acabou de achar.
      4. **Teclado no grid**: setas andam de dia (e viram o mês na borda), `Enter` abre, `Esc`
         fecha, `/` cai na busca. O `/` mora no `document` com flag global — com nada focado o
         evento nasce no `body` e não passa pela página, e sem a flag o SPA empilharia um listener
         por navegação.
      5. **Copiar o número do processo** na linha e no cartão: é o dado que sai daqui para o
         sistema do tribunal, e selecionar 25 dígitos com o dedo é onde o advogado erra.
      6. **Assinar o calendário em um clique**: botões Google Agenda (`cid=webcal://…`) e
         `webcal://` para Outlook/Apple, mais "Copiar". "Assinar por URL" está três menus abaixo
         nos dois aplicativos — era ali que a feature morria. Os `href` são montados em JS a partir
         do endereço atual, então a tela **sem token continua sem conter `/agenda/`** (cravado em
         teste).
      7. **Imprimir a pauta** (`@media print`): sai a lista, sem controles, sem o endereço do feed;
         o bloco retrátil "em curso" é forçado aberto (inclusive no `Ctrl+P`, que não passa pelo
         botão) — seção fechada imprimiria em branco e o advogado só descobriria na mesa da
         audiência.
      8. **Legibilidade do grid**: o chip usa **duas linhas** quando o dia tem até dois
         compromissos e o nome perde só o sufixo societário ("Comercial Aurora Di…" não identifica
         cliente nenhum); fundo tingido por tipo, porque a barra de 3px some na varredura de um mês
         inteiro. A animação do painel foi para a classe `.pz-anima` — o painel é redesenhado a
         cada tecla da busca e piscava. **No celular, sem preferência gravada, a tela abre na
         lista**: 7 colunas em 360px dão 45px por dia, onde texto nenhum sobrevive.
      ⚠️ O Tailwind v4 **não** devolve `cursor: pointer` ao `<button>` — sem a regra explícita,
      tile, chip e cópia ficam com a seta de texto e não parecem clicáveis.

## Segurança — não improvisar

O feed é **acessado sem sessão** (é o cliente de calendário que busca). Isso muda o padrão de
segurança do resto do app e precisa ser tratado com cuidado:

- [x] Token **opaco**: `Str::random(48)` (~285 bits), sem relação com o `user_id`. Token de
  tamanho diferente nem chega ao banco — consultar por lixo é trabalho gratuito para quem varre.
- [x] **Somente leitura** e escopo mínimo: rótulo do ato, número do processo e data. Teor completo
  e valor da causa **não** saem (cravado em teste) — o feed atravessa serviço de terceiro.
- [x] Revogável e **não indexável** (`X-Robots-Tag: noindex, nofollow` + `Cache-Control: no-store`).
- [x] Rate limit `throttle:60,1`.
- [x] Token inválido devolve **404 seco**, sem distinguir "não existe" de "revogado" — distinguir
  entregaria de graça um oráculo de enumeração.
- ⚠️ O token é guardado **em claro**, não como hash: o usuário precisa recuperar a URL para assinar
  num segundo aparelho, e hash-at-rest exigiria rotacionar (quebrando o primeiro). Aceitável porque
  o feed expõe um SUBCONJUNTO do que a mesma linha já contém — diferente de `account_invitations`,
  cujo token concede escrita e por isso é hasheado.

## Testes

`tests/Feature/Monitoramento/AgendaPrazosTest.php` — 28 testes / 155 asserções.

- [x] Prazo futuro entra; prazo antigo sai; prazo recém-iniciado **continua**.
- [x] Audiência marcada entra; realizada/cancelada não. Duas audiências do mesmo processo têm UID
      distinto. Data ilegível não quebra a agenda.
- [x] `.ics` com estrutura mínima, CRLF, escape e dobra em 75 octetos sem partir multibyte.
- [x] `UID` estável entre duas requisições (não duplica no sync).
- [x] Token inválido, curto ou revogado devolve 404; rotacionar invalida o anterior.
- [x] Feed não exige sessão e **não vaza** teor completo nem valor da causa.
- [x] Usuário sem prazo recebe calendário vazio válido, não erro.
- [x] Token opaco: não contém o id e não colide entre usuários.
- [x] A agenda nunca mistura processo de outro usuário.
- [x] Véspera: prazo que começa amanhã vira digest mesmo num dia sem novidade nenhuma; não repete
      se o comando rodar de novo; prazo de depois de amanhã ainda não é véspera; processo fora do
      monitoramento não gera aviso. (Em `DigestEAlteracoesTest.php`, onde vive o comando.)
- [x] O passado sai da lista principal e vira bloco próprio **sem sumir da agenda** (o total da
      tela não muda); o resumo aponta o próximo compromisso; o calendário recebe a janela INTEIRA
      (grid com buraco seria a tela mentindo sobre o que já foi lido) e **não carrega o teor do
      ato** — a ilha de dados vai inteira para o HTML; sem nada à frente, o foco é o último
      compromisso que começou.

## Decisões já tomadas

- **Prazo é derivado, não oficial.** A tela e o `.ics` declaram: serviço auxiliar, não substitui o
  Diário de Justiça, não é aviso oficial de prazo. Mesma ressalva que já está no rodapé do processo
  — em agenda ela é ainda mais necessária, porque o evento sai do contexto do produto.
- **`prazo_inicio_em` é quando o prazo COMEÇA**, não quando vence. Nomear como "vencimento" seria
  erro material com consequência real. O evento diz "prazo começa a correr".

## Decisões em aberto

- Contar o prazo final (5 dias? 15? úteis?) exige regra por tipo de ato e por rito — é outro
  produto, com risco jurídico próprio. Fase 1 mostra **o início**, que é o que a fonte sustenta.
- Uma agenda por usuário ou uma por cliente (escritório que quer dar acesso ao cliente final)?

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F5 entregue.** `AgendaPrazos::vesperas()` + o digest das 18h, com guarda própria
  em `processo_movimentacoes.vespera_avisada_em`. Decisão registrada: a véspera **ignora a cadência
  de alertas** do usuário (feature 9, F4) — quem pediu resumo semanal ainda assim é avisado no dia,
  porque a data já está marcada e não volta. O e-mail declara "INÍCIO da contagem, não vencimento".
- 2026-08-02 — **F1–F4 entregues.** `AgendaPrazos` + `IcsFeed` + `/app/prazos` + feed público por
  token opaco, com revogação e rotação. Validado em prod: feed real devolve `text/calendar` com
  `X-Robots-Tag: noindex`, VEVENT de dia inteiro e maior linha em exatos 75 octetos.
  20 testes em `tests/Feature/Monitoramento/AgendaPrazosTest.php`.
