---
status: concluido
atualizado: 2026-09-17
owner: Felipe / Claude
tags: [plataforma, camada-consultas, criar-alvo-avulso]
---

# Criar alvo de consulta na hora (CPF/CNPJ fora do sistema)

> **Status:** F1–F9 concluídas (2026-09-05). Backend + UI com preenchimento assistido e proteção
> contra cobrança duplicada.
>
> ✅ **As duas pendências do cabeçalho fecharam — conferido em 2026-08-15:** o código **está
> commitado** (`38a5a326` e a série `b143b67..faa2eb9`), e o **ALTER de produção foi aplicado** —
> `priv_cpf_cadastro` tem as 5 colunas do F6 (`birthdate`, `nome_mae`, `nome_pai`, `uf_nascimento`,
> `titulo_eleitoral`) mais `nome_oficial`. Segue aberta apenas a **revisão de retenção LGPD** do
> perfil PF durável, que é decisão de política, não de código.
> **Owner:** Felipe / Claude
> **Backlog:** adicionar linha em `docs/backlog.md`

## Contexto

Na motivação original, a consulta avulsa (`/app/consultas`, `ConsultaController::fontesIndex` +
`executarFontes`) só aceitava **alvos que já existiam** no sistema. O fluxo atual acrescenta o
documento novo no próprio picker, resolve a associação e cria o `Participante`/`Cliente` antes de
executar, sem exigir passagem por outra tela.

O `executarFontes` já aceita **campos PF ad-hoc** (`dados_pf.*`: nome, birthdate, nome_mae,
nome_pai, uf_nascimento, titulo_eleitoral, ano) — mas só para IDs de participante/cliente que já
existem. A peça que falta é: **digitar um documento novo + criar a entidade + escolher a
associação, tudo antes de disparar a consulta.**

Precedente direto: o **clearance busca avulsa** já resolve exatamente esse shape para NF-e/CT-e —
auto-cadastra participantes das contrapartes, classifica cliente×participante, integra o
`CnpjMascaradoResolver` (guard 422 + front). Esta feature porta o mesmo padrão para a consulta de
CNPJ/CPF. Reusar, não reinventar.

## Decisões já tomadas (Felipe, 2026-07-23)

1. **Se o documento JÁ existe** (como participante OU cliente do usuário) → **não cria duplicata**;
   ignora a criação e carrega/exibe os dados que já existem. (Casa com a invariante de identidade.)
2. **Escolha de associação é OBRIGATÓRIA antes da consulta** — sem default. O usuário precisa
   escolher explicitamente entre as 3 opções abaixo antes de o botão de consultar liberar.
3. As 3 opções de associação para um alvo NOVO:
   - **(a)** Participante da **empresa-própria** do usuário
   - **(b)** Participante de um **cliente escolhido** (dropdown dos clientes do usuário)
   - **(c)** Tornar o documento um **Cliente** (empresa gerida)

## Regras duras que o fluxo tem que respeitar (não regredir)

1. **Invariante de identidade escopada por MOVIMENTO** ([[project-identidade-cliente-participante-movimento]],
   commit `719b3fa`, `database/sql/identidade_cliente_participante.sql`). No mesmo usuário, um
   documento é cliente OU participante — mas participante COM movimento sobrevive e carimba
   `contraparte_cliente_id`. O fluxo de criação **não** pode deixar o usuário criar o mesmo
   documento como cliente E participante em telas separadas e delegar ao trigger a consolidação
   silenciosa. Escolha (c) "virar cliente" de um documento que já é participante COM nota = a nota
   sobrevive (movimento) e o participante NÃO é apagado; escolha (c) de um participante SÓ cadastro
   = consolida. O modal deve refletir o que vai acontecer, não surpreender.
2. **CNPJ mascarado NUNCA vira Participante/Cliente** (regra dura do clearance —
   `CnpjMascaradoResolver::estaMascarado`: 14 dígitos, prefixo `00000`, DV inválido). Documento
   mascarado digitado → recusa a criação (422), como o guard da classificação de partes já faz.
3. **LGPD para alvo PF.** Criar cadastro de PF e rodar fontes sensíveis (antecedentes, mandado de
   prisão) exige base legal — o gate `advocacia.fontes_sensiveis` já trava a EXECUÇÃO; a CRIAÇÃO do
   registro PF com esses dados precisa do mesmo cuidado (finalidade + retenção).
4. **Consulta PF sem cadastro continua existindo** (`../advocacia/README.md`, seção "CPF como sujeito": alvo PF podia rodar
   como `consulta_resultado` avulso sem virar entidade). Esta feature ADICIONA o caminho "criar +
   associar"; não remove o caminho rápido sem cadastro. As duas coexistem — a criação é opção
   deliberada, não obrigatória para toda consulta PF.

## Fluxos

### Fluxo A — documento novo, criar + associar
1. Usuário digita CPF/CNPJ no picker de alvos.
2. Front normaliza e checa: **já existe** como participante/cliente do usuário?
   - **Sim** → não cria; carrega a entidade existente, exibe os dados, segue para seleção de fontes.
   - **Não** → segue ao passo 3.
3. Guard de máscara: documento mascarado → bloqueia com mensagem (não cria).
4. **Modal de associação (obrigatório):** (a) participante da empresa-própria · (b) participante de
   um cliente escolhido · (c) tornar cliente. O nome também é obrigatório. Para CNPJ, a Minha
   Receita tenta preencher a razão social gratuitamente; para CPF, o perfil da conta é relido e,
   se estiver vazio, a consulta privada paga é apenas oferecida. Sem escolha e nome, o botão fica
   travado.
5. Criação conforme a escolha, respeitando a invariante (ver regra dura 1). Persistir os campos
   confirmados pelo usuário no modal.
6. Segue para o fluxo normal de seleção de fontes + `executarFontes` com o ID recém-criado.

### Fluxo B — documento já existente
Ignora criação, carrega a entidade, exibe dados atuais, vai direto pra seleção de fontes.

## Estado atual / Arquitetura (o que reusar)
- Picker: `ConsultaController::getParticipantes` (filtro `tipo_documento=PF|PJ`), `nova/clientes`.
- Execução: `executarFontes` (valida IDs, monta alvo, debita, `Bus::batch`). Já aceita `dados_pf.*`.
- Auto-cadastro + classificação: padrão do clearance busca avulsa
  (`docs/clearance/busca-avulsa-precheck-classificacao.md`) — auto-cadastro de participante,
  bloco "Organize sua carteira", criação de cliente com dados SEFAZ, guard de máscara.
- Máscara: `App\Services\Clearance\CnpjMascaradoResolver`.
- Empresa-própria: `EnsureEmpresaPropriaExists` (o cliente `is_empresa_propria` já existe por user).

## Decisões de escopo (Felipe, 2026-07-24)
- **(c) "tornar Cliente" vale PF e PJ** (CPF como pessoa gerida também).
- **(b) associa a UM cliente** (não vários). Multi-arquivamento colide com o schema: `participantes`
  é `unique(user_id, documento)` com `cliente_id` único e **não há pivot** participante↔cliente; o
  app inteiro lê `cliente_id` como valor único. Multi-cliente já emerge do MOVIMENTO
  (`efd_notas.contraparte_cliente_id`), não do cadastro. Pivot N:N ficou como task separada.
- **Enriquecimento cadastral:** o POST de criação continua sem chamada externa. Antes dele, o modal
  pode preencher CNPJ pela ficha pública gratuita e só consulta CPF após aceite explícito, preço
  visível e finalidade LGPD.

## Gaps / Plano de fases
- [x] **F1 — Endpoint de resolução/criação de alvo.** `POST /app/consulta/nova/alvo/resolver`
  (`ConsultaController::resolverAlvo`): documento + `nome?` + `associacao?` + `cliente_id?`. Fluxo B
  (existe) carrega e devolve `{status:existente, tipo, id}`; Fluxo A sem associação devolve
  `{status:novo, requer_associacao}` (peek), com associação cria e devolve `{status:criado, tipo, id}`.
  Guarda DV CPF (`Cpf::valido`) + CNPJ (`Cnpj::valido`, novo) + máscara (`CnpjMascaradoResolver`, 422)
  + invariante (não duplica) + ownership do `cliente_id` (403). 12 testes verdes
  (`tests/Feature/Consultas/ResolverAlvoAvulsoTest.php`).
- [x] **F2 — UI do picker.** Linha "Consultar novo CPF/CNPJ" aparece no fim da lista quando o termo
  é um documento (11/14 dígitos) fora da base (`consulta-fontes.js` `linhaAdicionarNovo`). Peek →
  existente entra direto na seleção; novo abre `#modal-alvo-assoc` (radio própria/cliente/novo_cliente;
  (b) mostra dropdown de clientes; nome opcional; confirmar travado até a escolha). `fontes.blade.php`.
- [x] **F3 — Integração com executarFontes.** Alvo resolvido/criado entra em `alvos{}` com o mesmo
  shape do picker; o submit mapeia por `tipo` (`participante`→participante_ids, `cliente`→cliente_ids,
  linha 1034). Nada especial no backend — é um ID normal.
- [x] **F4 — Caminho (c) sobre participante existente.** `resolverAlvo` com `associacao=novo_cliente`
  sobre documento que já é participante PROMOVE a Cliente. A invariante roda nos triggers
  (`clientes_identidade_exclusiva_merge` → `oficialdata_consolidar_participante_cliente`): participante
  SÓ cadastro consolida (linha vira cliente), participante COM movimento (efd_notas/xml_notas)
  sobrevive e o vínculo é carimbado em `efd_notas.contraparte_cliente_id`. Resposta traz `consolidado`
  (bool) + `mensagem`. **UI:** botão "Tornar cliente" nas linhas de participante do picker
  (`linhaAdicionarNovo`/`linhaResultado`) → abre o `#modal-alvo-assoc` em **modo promover** (esconde
  a/b/c, mostra nota consolida/convive, confirma `novo_cliente`); no sucesso refresca a lista + informa
  o resultado. Testes: consolida + convive + (F5) promoção PF sem finalidade barrada.
- [x] **F5 — LGPD PF.** Criar um alvo **PF** (participante OU cliente, em qualquer associação, inclusive
  a promoção F4) exige **declaração de finalidade** — pessoa física é dado pessoal (LGPD). Guard
  `guardFinalidadePf` (mín. `advocacia.sensivel.finalidade_min`=10 chars, 422 `requer_finalidade_pf` +
  `base_legal`); a finalidade + base legal + timestamp viram trilha em `origem_ref.lgpd` da entidade
  criada (`origemRefAlvo`). PJ (dado empresarial) não exige. UI: textarea de finalidade no
  `#modal-alvo-assoc` aparece só p/ PF e trava o confirmar até ≥10 chars. Reusa o vocabulário do gate
  de fonte sensível. 5 testes (PF sem finalidade 422 nas 3 associações + trilha gravada + PJ dispensa).
- [x] **F6 — Identidade PF durável (prefill "valida se já existe").** Cada fonte só pede o campo PF
  que ela exige (já era: `*` por fonte selecionada) E que ainda não é conhecido. Fonte do "já existe" =
  **perfil durável por CPF** (decisão do Felipe: opção B, padrão da IM — resolve 1×, nunca re-pede):
  - Schema: 5 colunas em `priv_cpf_cadastro` (`birthdate`, `nome_mae`, `nome_pai`, `uf_nascimento`,
    `titulo_eleitoral`) — store GLOBAL por CPF (dado intrínseco, não por-user), fora do wipe LGPD
    per-user (como o endereço que já morava lá).
  - `PrivCpfDataService::lembrarIdentidade` (upsert `COALESCE(EXCLUDED, tabela)` — **o valor NOVO
    vence**, vazio preserva o guardado; ver 2026-08-22 no Log) +
    `identidadeConhecida` (leitura p/ prefill). Hook em `executarFontes` persiste o que o usuário
    digitou. Endpoint `GET /app/consulta/nova/perfil-pf?documento=` devolve o conhecido.
  - Frontend: ao adicionar um alvo PF (busca OU doc-novo), `seedPerfilPf` busca e prefilla os campos
    vazios do chip — os que já se sabe não voltam a ser pedidos. 7 testes.
  - **⚠️ LGPD:** o perfil grava dado pessoal (nascimento/filiação/título) de forma durável e global
    por CPF. Consistente com o `priv_cpf_cadastro` que já guardava nome+endereço, mas revisar retenção/
    base legal antes de escalar — hoje herda o gate de finalidade da execução de fonte sensível.
  - **PROD:** aplicar o mesmo `ALTER TABLE priv_cpf_cadastro ADD COLUMN ...` (5 colunas) no banco de
    produção — a migration foi editada (só pega em DB novo); dev e test já receberam o ALTER.
- [x] **F8 — O perfil PF aprende com a CONSULTA, não só com o formulário.** Até 2026-08-29 o
  `priv_cpf_cadastro` só era escrito pelo que o usuário DIGITAVA (`executarFontes`,
  `perfilPfSalvar`) e pelas três descobertas por nome/semente. Fonte paga que DEVOLVE identidade não
  ensinava nada: `investigativa_cpf` traz nascimento, mãe, pai e título eleitoral — os 4 campos do
  F6 — e morriam no `resultado_dados`. O cliente pagava a ficha, via a data na tela e a fonte
  seguinte pedia "informe a data de nascimento". Agora `FecharLoteService::lembrarIdentidadePf()`
  colhe pelo mapa `IDENTIDADE_PF_POR_FONTE` (fonte → campo do perfil ↔ chave do bloco), ao lado do
  score e dos bens: derivado, try/catch próprio, fora da transação monetária, e vale também no
  settlement da reconsulta (`persistirScores` é o mesmo ponto).
  - 🔴 **Colheita só preenche buraco.** O `COALESCE` é "novo vence" (2026-08-22) porque os
    chamadores eram input do usuário; a origem investigativa não tem fé pública, e deixá-la derrubar
    um `nome_mae` corrigido à mão devolveria o `608` FATURADO que a correção existia para evitar. O
    que já está guardado é lido antes e vence.
  - `nome` fica **fora**: `nome_oficial` é da Receita e já é escrito pelo `ProcessarConsultaJob`
    (`registrarNomeOficial`), que é quem tem autoridade para sobrescrever.
  - ⚠️ Só a chave da **raiz** do bloco. `obito_parentescos` devolve `data_nascimento` do titular na
    raiz E de cada parente dentro de `registros` — confundir os dois gravaria a data da mãe no
    perfil do filho.
  - Data passa por `DataInformada::normalizar()` (aceita o `d/m/Y` da origem, recusa data
    inexistente e fora da janela civil): dado podre guardado aqui viraria `608` na próxima fonte que
    o reusasse. 6 testes (`tests/Feature/Consultas/ColheitaIdentidadePfTest.php`).
- [x] **F7 — Sincronização consciente da ficha PF.** No autosave, nome divergente exibe uma opção
  marcada para atualizar a ficha selecionada, sempre por `user_id` + tipo + id + CPF atual; em
  Participante, `razao_social` e `nome_fantasia` permanecem iguais. O CPF tem rota e modal separados:
  `POST /app/consulta/nova/alvo/corrigir-cpf` aceita somente alvo com origem
  `consulta_alvo_avulso`, CPF válido e livre na conta, antes de qualquer dependência operacional.
  Perfil privado do CPF antigo não migra. Com histórico, a única saída segura é cadastrar o CPF
  correto como novo alvo. Actions: `AtualizarNomeAlvoPf` e `CorrigirDocumentoAlvoPf`.
- [x] **F9 — Nome assistido no modal, sem compra automática nem cobrança duplicada.**
  `POST /app/consulta/nova/alvo/prefill` preenche CNPJ pela Minha Receita e, em CPF, só relê o
  perfil privado; se faltar nome, devolve a oferta e o preço atual de `investigativa_cpf` sem
  chamar a origem. `POST /app/consulta/nova/alvo/descobrir-cpf` exige clique, finalidade e chave
  idempotente. A resposta fica no `PreconsultaCpfStore` sob token opaco escopado à conta + CPF +
  aba; preview e execução zeram a fonte já paga, e `ProcessarConsultaJob` consome a mesma resposta
  pelo pipeline normal sem segunda chamada. Sete testes em
  `tests/Feature/Consultas/PreenchimentoNomeAlvoTest.php`.

## Testes
- Documento novo PJ → cria participante da própria / de cliente / vira cliente (3 caminhos).
- Documento já existente → não duplica, carrega existente.
- CNPJ mascarado → 422, não cria.
- CPF/CNPJ com DV inválido → 422.
- Alvo novo sem escolha de associação → 422 (obrigatória).
- Caminho (c) sobre participante COM nota → participante sobrevive (movimento), vira também cliente.
- Alvo PF criado → `dados_pf` persistem; fonte sensível segue travada pelo gate.

## Decisões em aberto
- ~~(b) associa a 1 ou N clientes?~~ → **1** (schema não comporta N sem pivot; ver Decisões de escopo).
- ~~(c) alvo PF vira cliente?~~ → **sim, PF e PJ**.
- ~~Cobrar cadastral PF na criação?~~ → **nunca automaticamente**; o modal apenas oferece a busca
  privada, com preço e aceite explícito. PJ usa a ficha pública gratuita.
- Pivot participante↔cliente (multi-arquivamento) — só se aparecer demanda real; refactor transversal.

## Log de progresso
- 2026-09-17 — **Janela "Dados que estas consultas pedem" na mesma linha.** `#modal-alvo-dados`
  também virou `x-modal-painel` + `x-estilo-modal`: o ASSUNTO passou a ser a pessoa (nome no título
  de 24px, documento e PF/PJ no chip da faixa), o propósito e o progresso foram para o subtítulo, e
  o rodapé virou a fileira canônica com o "Falta preencher" colado no botão. Duas coisas novas no
  corpo: a linha **"Pedido por &lt;consulta&gt;"** (a janela cobrava um campo sem dizer qual consulta
  o exige) e affordance de verdade no "Outros dados da pessoa" — era texto em negrito, virou linha de
  contorno com chevron e `aria-expanded`. O corpo continua sendo o card MOVIDO da lista.
- 2026-09-17 — **Modal redesenhado + vínculo com padrão.** `#modal-alvo-assoc` virou partial único
  (`consulta/partials/_modal-alvo-assoc.blade.php`; a cópia inline do `fontes.blade.php` saiu) no
  esqueleto `<x-modal-painel>`, na linha dos modais de `/app/processos`: duas colunas (1 Quem é ·
  2 Como guardar · 3 Finalidade PF com os chips `EXEMPLOS_FINALIDADE`), **sem rolagem interna** (rola
  o fundo) e por token no dark mode. Spinner do prefill girava em todo estado — `.inline-block` vence
  `.hidden` no CSS buildado; agora `style.display`. **Decisão do Felipe:** em toda tela o vínculo
  nasce com "Salvar como Cliente" primeiro e marcado (`VinculoParticipante::padrao()`), rótulos
  reescritos com verbo. ⚠️ Contraria a task "Alvo de consulta não pode virar Cliente por atrito"
  (`docs/backlog.md`): risco aceito, ver `plataforma/identidade/README.md`.
- 2026-09-05 — **F9 entregue:** modal preenche a razão social do CNPJ gratuitamente, relê nome de
  CPF já conhecido e oferece a descoberta privada com preço por plano. Resposta paga é
  reaproveitada no lote por token opaco, sem segunda cobrança/chamada; token cru nunca vira dado
  persistido do alvo. Endurecimento no mesmo dia: spinner/`aria-live` em cada operação, bloqueio de
  fechamento durante a compra, cache do token na aba, preservação de nome digitado, throttle por
  endpoint, lock natural conta+CPF e recálculo obrigatório quando o token expira.
- 2026-08-29 — **F8 entregue: a consulta paga passou a ensinar o perfil durável.** Ver F8 acima. O
  consumidor imediato é o canvas de investigação, onde o card `Ficha da pessoa` (`cadastro_pf`, que
  exige `birthdate` por contrato de `receita-federal/cpf`) pedia uma data que o acervo do cliente já
  tinha. Junto, dois vazamentos no mesmo dado: a data digitada na abertura de `/app/investigacao` era
  descartada em quatro dos cinco caminhos de `GuardarRaizComoCliente` e também na recusa 422 do
  controller (que nem chega na action), e a prévia não devolvia o nascimento conhecido — o campo
  abria vazio. Detalhe em `docs/produtos/investigacao/README.md`.
- 2026-08-23 — **F7 entregue.** Nome real informado na ficha pode atualizar Cliente/Participante
  mediante checkbox explícito; correção de CPF ganhou confirmação própria e trava server-side de
  ownership, origem, DV, duplicidade e histórico. 48 testes direcionados / 163 asserções verdes.
- 2026-07-23 — desenho aprovado (escolha obrigatória; existente não duplica); spec criado.
- 2026-07-24 — **F1+F2+F3 entregues** (não commitado). Endpoint `resolverAlvo` + `Cnpj::valido` +
  linha "consultar novo" na lista + modal de associação; alvo criado flui pro `executarFontes` como
  id normal. 12 testes verdes, Pint limpo, route:cache refeito. Escopo travado: (b)=1 cliente,
  (c)=PF+PJ, sem cadastral na criação. Faltam F4 (tornar-cliente de participante existente) e F5
  (finalidade na criação PF). Fixes de UI no mesmo painel: lista "Ver todos" mais alta
  (`max-h-72`→`max-h-[32rem]`) + badge **Cliente** (indigo) nas linhas de cliente.
- 2026-07-24 — **F4 backend entregue** (não commitado). `resolverAlvo` promove participante existente
  a Cliente com `associacao=novo_cliente`; invariante automática nos triggers (consolida cadastro-only,
  carimba contraparte no participante com movimento). Resposta com `consolidado`+`mensagem`. 14 testes
  verdes no total. Falta só a UI de disparo (gestão de carteira, fora deste fluxo).
- 2026-07-24 — **F6 identidade PF durável entregue** (não commitado). Decisão: opção B (perfil por CPF,
  padrão IM). 5 colunas em `priv_cpf_cadastro` (ALTER aplicado em dev+test; PROD pendente) +
  `PrivCpfDataService::lembrarIdentidade`/`identidadeConhecida` + hook no `executarFontes` + endpoint
  `perfil-pf` + `seedPerfilPf` no front (prefilla campo vazio ao adicionar alvo PF). 7 testes (21 total).
  Cada fonte só pede o que exige E ainda não se sabe. ⚠️ revisar retenção/base legal LGPD antes de escalar.
- 2026-07-24 — **F4 e F5 fechados** (não commitado). F4: botão "Tornar cliente" no picker abre o modal
  em modo promover (esconde a/b/c, nota consolida/convive, refresca lista). F5: criar alvo PF exige
  finalidade (guard `guardFinalidadePf` + trilha `origem_ref.lgpd`; textarea PF no modal). Suíte
  ResolverAlvo 19 + PerfilPf 7 = **26 verdes**, Pint limpo. **TODAS as fases F1–F6 concluídas.**
- 2026-08-22 — 🔴 **O perfil durável congelava a primeira data e cobrava por ela** (lote #356, fonte
  `cadastro_pf`, `608` faturado: *"Data de nascimento informada 02/08/2026 está divergente da
  constante na base da Receita Federal"*). Duas causas somadas:
  1. **`before_or_equal:today` não valida data.** `<input type="date">` vale uma data COMPLETA no
     primeiro dígito do ano, e o `change` do browser dispara ali — `0002-04-08` é passado, passava
     na validação e ia para a origem. **6 das 7 linhas** de `priv_cpf_cadastro` com nascimento
     estavam podres (4 com ano `0001`/`0002`, 2 com a data de criação do registro).
  2. **`COALESCE(tabela, EXCLUDED)` tornava o primeiro valor IMUTÁVEL.** O usuário corrigia na
     ficha, o back ignorava e reenviava o valor podre — toda consulta futura daquele CPF falhava
     `608`, que é billable. `registrarNomeOficial` tinha o mesmo COALESCE no nascimento: o dado da
     própria Receita não conseguia corrigir o perfil que mais precisava dele.

  **Correção:** `App\Support\DataInformada` (janela civil 1900-01-01 → hoje, round-trip contra data
  inexistente) vira fonte única — validação do `perfilPfSalvar`/`executarFontes` (nascimento e
  expedição de RG/CIN), normalização no `lembrarIdentidade`, filtro na leitura do prefill e no
  contexto reaproveitado pelo "Consultar novamente". COALESCE invertido: novo vence, vazio preserva;
  nascimento da RFB sobrescreve o digitado. Gêmeo no front (`consulta-fontes.js`: `min`/`max` no
  campo e autosave que não sobe data fora da janela). 6 linhas de produção nulificadas.
  **Testes:** 5 (`DataInformadaTest`) + 23 (`PerfilPfDuravelTest`, 4 novos) verdes.
