---
status: concluido
atualizado: 2026-10-16
owner: Claude
tags: [api, tokens, seguranca, tela, design]
---

# Tela de tokens da API — ver o token de novo

> **16/10/2026 — Webhook Em breve:** desativado por decisão do usuário, inclusive nos testes.
> A tela não oferece endereço, formulário ou segredo; gestão retorna `503`, despacho e envio
> bloqueados por `WebhookApiService::ativo()` / `api.webhook.ativo = false`. O acompanhamento
> permanece pelo protocolo. As referências ao webhook abaixo registram a implementação dormente.

> Especificação do redesenho de `/app/apis/tokens`. Decisão do Felipe em 2026-10-15: **o dono
> pode ver e copiar o token de novo**, confirmando a senha (opção A). Mockups aprovados no canvas
> "Tokens da API — redesenho" (claro, escuro, celular, confirmar senha, novo token, token criado).

## 1. O que muda e por quê

**Pedido:** refazer a tela e poder visualizar o token depois de emitido.

**Hoje:** o banco guarda só o SHA-256 (`personal_access_tokens.token`). O texto aparece uma vez,
por flash, e depois não existe em lugar nenhum. Perdeu, emite outro.

**Depois:** o banco guarda também uma cópia **cifrada** do token (`token_cifrado`, cast
`encrypted` do Laravel, chave `APP_KEY`). O dono vê ou copia o token quando quiser, depois de
confirmar a senha.

### Modelo de risco — antes × depois

| | Antes | Depois |
|---|---|---|
| Dump do banco sozinho | não autentica | não autentica (cópia cifrada) |
| Dump + `.env` (`APP_KEY`) | não autentica | **autentica todos os tokens** |
| Sessão do dono roubada | não vê token | precisa da senha para ver |
| Alguém olhando a tela | vê só na emissão | vê enquanto revelado (30 s) |

O ganho de conveniência custa o segundo item. Mitigações obrigatórias:

1. **Senha a cada 15 minutos** para mostrar ou copiar (`api.tokens.confirmacao_senha_segundos = 900`).
2. **O texto nunca vem no HTML da página.** Só chega por `POST` explícito, resposta `no-store`
   (já garantido pelo `RespostaParcialNaoArmazenavel`).
3. **Some sozinho em 30 s** (`api.tokens.visualizacao_segundos = 30`), no cliente.
4. **Cada visualização ou cópia vai para a trilha** (`account_activity_logs`, aba Atividade).
5. **Throttle** de 6 tentativas/minuto por usuário na rota (força bruta de senha).
6. **Impersonação não vê:** a rota é `POST` e o `ImpersonacaoReadOnly` já recusa com `403`; e o
   admin não sabe a senha do cliente.

## 2. Backend

### 2.1 Dados

- `personal_access_tokens.token_cifrado text NULL` — editar a migration
  `2026_08_21_000001_create_personal_access_tokens_table.php` (regra: nunca migration nova).
  Em prod: `ALTER TABLE personal_access_tokens ADD COLUMN token_cifrado text NULL;` **na primeira
  tarefa**, antes de qualquer código que escreva nela (a working tree é a produção).
- `ApiToken`: cast `token_cifrado => encrypted`, em `$hidden` (nunca sai num `toArray()`/JSON), e
  `revelavel(): bool` (`token_cifrado !== null`).
- `TokenApiService::emitir` grava `token_cifrado = $corpo` no mesmo `forceFill` de
  `prefixo`/`ultimos4`.
- **Tokens já emitidos ficam não-reveláveis** (só existe o hash). Em prod são 2 (conferido em
  2026-10-15). A tela avisa e oferece emitir um substituto.
- `APP_KEY` girada sem `APP_PREVIOUS_KEYS`: `DecryptException` vira "não-revelável", nunca `500`.

### 2.2 Confirmação de senha

Classe nova `App\Support\ConfirmacaoSenha` (não existe fluxo de reconfirmação no app hoje):

- `valida(Request): bool` — `session('auth.password_confirmed_at')` dentro da janela. Mesma
  chave de sessão do `RequirePassword` do Laravel, para um `password.confirm` futuro reaproveitar.
- `confirmar(Request, string $senha): bool` — `Hash::check` contra `Auth::user()->password`
  (o **ator**, não o dono); grava o timestamp se bater.

### 2.3 Rotas

| Rota | Nome | Faz |
|---|---|---|
| `POST app/apis/tokens/{token}/revelar` | `app.apis.tokens.revelar` | devolve o texto do token |
| `POST app/apis/webhook/segredo/revelar` | `app.apis.webhook.segredo.revelar` | devolve o segredo do webhook |

Ambas: `throttle:6,1`, mesmo gate do resto da tela (`isOwner()` + `AcessoApi`). Corpo:
`{ senha?: string, modo: "mostrar" | "copiar" }`.

**Ordem de avaliação e respostas (JSON):**

1. não autenticado → `401`; não é dono ou sem acesso à API → `403`
2. token de outra conta ou inexistente → `404` (não `422`: não confirmar que o id existe)
3. não-revelável (sem `token_cifrado`, ou falha ao decifrar) → `409 {revelavel: false, mensagem}`
4. confirmação vencida e sem `senha` → `428 {precisa_senha: true}`
5. senha errada → `422 {errors: {senha: ["Senha incorreta."]}}`
6. ok → trilha + `200 {texto, ocultar_em_segundos: 30}`

O segredo do webhook já é guardado em claro (`$hidden` no model, decisão de §4.4 do padrão), então
não muda nada no armazenamento: só ganha a mesma rota com confirmação e trilha. Sem webhook
configurado → `404`.

### 2.4 Trilha

`TrilhaConta` ganha `api_token_visualizado` ("Viu token de API") e
`api_webhook_segredo_visualizado` ("Viu segredo do webhook"), grupo EQUIPE. `detalhes`:
`{nome, mascarado, modo}` — **nunca o texto**.

## 3. Tela

Ordem de cima para baixo, igual aos mockups:

1. **Abas "Minha conta"** (inalteradas) e **cabeçalho**: título "Tokens da API", contador
   `N de 20 tokens`, link "Documentação" e botão primário **Novo token**.
2. **Tokens ativos** — um card por token (partial novo `apis/partials/token-card.blade.php`):
   nome, selo de estado, "Criado por X em D", botão Revogar; campo mono com
   `prefixo••••ultimos4` + **Copiar** (o **Mostrar/Ocultar** saiu em 2026-10-16); abaixo, "Pode chamar" (nomes,
   nunca slug cru), Último uso, Validade.
   - Selo: `Ativo` (verde) · `Expira em N dias` quando ≤ 30 (âmbar) · `Sem prazo` (âmbar) ·
     `Expirado` (vermelho).
   - Revelado: campo em `--ui-tint-action-*`, texto completo, legenda "Some sozinho em 30 s. A
     visualização fica registrada em Atividade."
   - Não-revelável: botões desabilitados + aviso âmbar com link "Emitir um substituto".
   - Vazio: estado vazio com o CTA "Emitir o primeiro token".
3. **Coluna lateral** (empilha no celular):
   - **Testar um token**: `<select>` de tokens, `curl` com o token mascarado (ou completo se
     revelado), botão "Copiar comando" que passa pelo mesmo `revelar` com `modo=copiar`.
   - **Webhook de conclusão**: endereço só leitura + "Editar endereço" (abre o formulário atual
     no lugar); segredo só com Copiar; "Gerar novo segredo" com confirmação (`data-confirmar`) (envia
     `girar_segredo=1` para a rota existente).
4. **Consumo pela API**: os 4 totais numa faixa logo abaixo do cabeçalho (sem uso: uma linha); embaixo, só o detalhe — barras em "Por API" + "Últimas chamadas".

**Painéis:**

- **Novo token** — `x-modal-painel` (folha no celular; o esqueleto canônico do DS para modal de decisão, no lugar da gaveta lateral do mockup) com o formulário atual (nome, validade com atalhos, cards de
  API, "Em construção" recolhido). Abre por `onclick` inline. Reabre já no render do servidor
  quando houver erro em `nome`/`escopos`/`expira_em` (sem pisca-fecha).
- **Confirmar senha** — modal `<x-modal>`; abre quando o `revelar` devolve `428`, reenvia com a
  senha e completa a ação pedida (mostrar ou copiar). Foco no campo; Esc fecha.
- **Token criado** — modal que abre sozinho quando há o flash `api_token_novo`: token completo
  (sem botão Ocultar: fechar o modal oculta), "Copiar token" primário, cabeçalho `Authorization: Bearer od_…` e aviso de que dá para ver de
  novo com a senha.

**Regras de implementação da tela:**

- Script inline da própria view (é renderizado a cada navegação, imune ao cache de `/js/`), com
  guarda de reentrada e listeners em `document` registrados em `window._cleanupFunctions`.
- O texto revelado vive só no DOM do card; `setTimeout` de 30 s remascara; navegar para fora
  limpa (cleanup).
- Copiar **não** desenha o token na tela: busca o texto e manda direto para o clipboard.
- Cores só por `var(--ui-*)`; selos com cor inline (regra DANFE). Validar **claro e escuro, desktop
  e celular** antes de concluir.

## 4. Fora do escopo

- **Coluna "Token" em Últimas chamadas** (estava no mockup como sugestão): `consulta_lotes` não
  guarda qual token fez a chamada. Exige coluna nova e escrita no `ExecutarConsultaController` —
  fica para uma tarefa própria.
- Revelar tokens já emitidos (impossível: só há hash).
- Consumo por token.

## 5. Testes

`tests/Feature/Api/RevelarTokenApiTest.php` (novo, `-c phpunit-api.xml`) e ajuste de
`TelaTokensApiTest.php`:

- emitir grava `token_cifrado`, que decifra para o mesmo texto que autentica em `GET /v1/token`;
  `token_cifrado` não aparece em `toArray()`.
- `revelar`: `428` sem senha; `422` senha errada; `200` com senha certa; segunda chamada dentro de
  15 min dispensa senha; depois da janela volta a `428`.
- `404` para token de outra conta; `403` para membro não-dono e para conta sem acesso à API;
  `409` para token sem `token_cifrado` e para cifra inválida.
- `403` durante impersonação; `429` depois de 6 tentativas.
- trilha registrada com `modo`, sem o texto do token.
- segredo do webhook: mesmos casos principais.
- tela: HTML inicial **não** contém o texto do token nem o segredo; contém o aviso de
  não-revelável para token legado; modal "Token criado" aparece com o flash.

## 6. Documentos que mudam no mesmo commit

- `padrao-de-implementacao.md` §1.1 (tabela da tela e do componente: "uma vez" deixa de valer).
- `../schema.md`, linha de `personal_access_tokens` (coluna nova).
- Docblocks: migration, `ApiToken`, `ApiTokenController`, `segredo-revelavel`.
- `README.md` deste diretório: linha nesta tabela de documentos + 1 linha no Log.
- `CLAUDE.md`, seção da API pública ("segredo em claro exibido **uma vez**").

## 7. Aceite

- Dono confirma a senha, vê o token completo, e ele some em 30 s; copiar funciona sem desenhar.
- Os 2 tokens existentes aparecem como não-reveláveis, com o caminho para substituir.
- Suíte da API verde; Pint limpo; tela conferida em claro/escuro × desktop/celular.

## 8. Editar as APIs de um token — 2026-10-16 (SUPERADO no mesmo dia)

> 🧊 Removido horas depois: desde 2026-10-16 todo token nasce com `consultas:todas` e chama toda API
> aberta (`EscoposApi::todas()`/`permite()`); não há mais escolha nem edição de APIs. Token antigo de
> escopo único segue aceito para a fonte dele. O texto abaixo é histórico.

Pedido do primeiro integrador ("Vamos integrar no mesmo Token?") e do Felipe, ao abrir a CNDT:
API nova entra no token que o ERP já usa, sem trocar o segredo.

- **Rota:** `PATCH /app/apis/tokens/{token}/escopos` (`app.apis.tokens.escopos`) →
  `ApiTokenController::escopos` → `TokenApiService::alterarEscopos`.
- **Travas da emissão:** só o dono, acesso à API vigente, token da conta (senão erro, sem
  confirmar que o id existe), só API com endpoint, nunca vazio, nunca `*`. Senha **não** é pedida —
  igual a emitir: o segredo não aparece e o ato vai para a trilha (`api_token_escopos_alterados`,
  com `antes`/`depois`).
- **API que fechou depois da emissão** continua no token enquanto o dono não a desmarcar: vai
  como campo oculto e o serviço aceita o que o token já tinha. Salvar outra mudança não corta a
  integração.
- **Tela:** botão "Editar APIs" no cartão, modal `modal-escopos-{id}` com as caixas da emissão
  (partial `apis/partials/escopos-escolha`, `data-escopos-grupo` isola "Marcar todas"/contagem por
  formulário). Erro volta no bag `escoposToken` + flash `tk_escopos_abrir` e reabre o modal DELE.
- **Testes:** `tests/Feature/Api/EscoposTokenApiTest.php` (10). Claro/escuro × desktop/celular
  conferidos em Chrome headless.

## Log

- 2026-10-16 — [x] Editar as APIs de um token existente sem trocar o segredo (§8).
- 2026-10-15 — Especificação escrita depois da aprovação dos mockups (opção A).
- 2026-10-16 — Implementado: cópia cifrada, rotas de revelar (token e webhook), tela em cards com modais. Desvios: modal-painel no lugar da gaveta; sem Ocultar no token criado. 35 testes da tela/revelar verdes; 2 falhas de preço na suíte da API vêm de arquivos alterados por outras sessões.
- 2026-10-16 — Botão **Mostrar** removido do campo do token e do segredo do webhook (`campo-revelavel`), pedido do Felipe: fica só **Copiar**. O texto só aparece se o navegador recusar a cópia (30 s, para copiar à mão). O `modo=mostrar` da rota segue aceito, sem botão que o chame.
- 2026-10-16 — Consumo subiu para uma faixa no topo (4 totais + "Ver chamadas" até o detalhe); sem uso, uma linha só e sem card vazio embaixo. Pedido do Felipe: no fim da tela ele ficava escondido.
