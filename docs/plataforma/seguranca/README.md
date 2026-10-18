---
status: concluido
atualizado: 2026-10-18
owner: OficialData
tags: [plataforma, seguranca]
---

# Auditoria de Segurança — Autenticação e Superfície Web

## Senha inicial na entrada API — 18/10/2026

- [x] Conclusão da senha inicial aceita retorno somente para a passagem canônica da API, reconstruída por `PortalApi::entradaAposPendencia()`; domínio/caminho conferidos e destino filtrado. O estado é renovado em `/entrar`; demais destinos continuam descartados em favor da primeira tela permitida. Rotação de sessão/CSRF/senha e revogação de outras sessões preservadas. Gates com sessão prévia guardam o retorno antes da pendência.
- [x] 93 testes/614 asserções de portal, destinos, segurança, senha inicial e termos aprovados; Pint aprovado. Inclui visitante e sessões nos dois espaços, senha/termos/ambos e recusa de destinos externos. [Contrato completo](../api/area-isolada.md#retorno-à-api-depois-de-senha-e-termos--18102026).

Log: 18/10/2026 — Senha obrigatória concluída pela entrada API retorna ao portal, preservando gates e renovando a passagem.

**Data:** 2026-06-03
**Escopo:** tela de login, signup, logout, sessão, middleware de auth, rotas API (token), logging, CSRF.
**Status:** correções aplicadas e testadas (suíte `tests/Feature/AuthSecurityTest.php`, 9 testes / 32 asserções, verdes).

> **Duas ressalvas do cabeçalho envelheceram (2026-08-15):** o "**nada commitado**" não vale mais —
> `tests/Feature/AuthSecurityTest.php` está rastreado no git. E `docs/` deixou de ser 100%
> gitignored na reorganização de 2026-08-15: `plataforma/`, `provedores/`, `produtos/`,
> `verticais/`, `README.md` e `backlog.md` são **versionados** por negação explícita no
> `.gitignore`. Este arquivo está entre eles.

> ⚠️ **Deploy:** `bootstrap/` e `tests/` **não são volume-mounted** (ver memory `feedback_bootstrap_nao_montado`). Mudanças em `bootstrap/app.php` e no middleware só vão a prod no **rebuild da imagem**. No dev usamos `docker cp` para refletir. `app/`, `routes/`, `resources/`, `public/js` refletem via mount.

---

**Data:** 2026-06-03
**Escopo:** tela de login, signup, logout, sessão, middleware de auth, rotas API (token), logging, CSRF.
**Status:** correções aplicadas e testadas (suíte `tests/Feature/AuthSecurityTest.php`, 9 testes / 32 asserções, verdes).

> **Duas ressalvas do cabeçalho envelheceram (2026-08-15):** o "**nada commitado**" não vale mais —
> `tests/Feature/AuthSecurityTest.php` está rastreado no git. E `docs/` deixou de ser 100%
> gitignored na reorganização de 2026-08-15: `plataforma/`, `provedores/`, `produtos/`,
> `verticais/`, `README.md` e `backlog.md` são **versionados** por negação explícita no
> `.gitignore`. Este arquivo está entre eles.

> ⚠️ **Deploy:** `bootstrap/` e `tests/` **não são volume-mounted** (ver memory `feedback_bootstrap_nao_montado`). Mudanças em `bootstrap/app.php` e no middleware só vão a prod no **rebuild da imagem**. No dev usamos `docker cp` para refletir. `app/`, `routes/`, `resources/`, `public/js` refletem via mount.

---

## Achados e correções

Severidade: 🔴 crítico · 🟠 médio · 🟡 baixo/hardening

### 🔴 1. Vazamento do token de API em resposta 401
- **Onde:** `DataReceiverController::unauthorizedResponse`
- **Causa:** a resposta JSON de 401 incluía `debug.expected_prefix` (8 primeiros chars do token real) + `expected_length`.
- **Impacto:** atacante não autenticado coletava prefixo + tamanho do token a cada 401.
- **Fix:** diagnóstico só no log server-side; resposta ao cliente sem `debug`.
- **Teste:** `401 de API nao vaza prefixo nem tamanho do token esperado`.

### 🔴 2. `/api/health` público vazava token/ambiente
- **Onde:** `DataReceiverController::health`
- **Causa:** retornava `token_prefix`, `token_length`, `raw_length`, `php_version`, `laravel_env` sem auth.
- **Impacto:** reconhecimento + parte do token expostos na internet.
- **Fix:** corpo enxuto — só `status`, `api_token_configured`, `timestamp`.
- **Teste:** `health endpoint nao expoe token, php_version nem ambiente`.

### 🔴 3. Sem rate limit no login/signup
- **Onde:** `routes/web.php`
- **Causa:** `POST /login` e `POST /cadastro` (à época `/criar-conta`) sem `throttle`.
- **Impacto:** força bruta de senha ilimitada; abuso de criação de trial para acumular saldo promocional.
- **Fix:** `throttle:5,1` no login, `throttle:5,10` no signup. **Revisto em 2026-08-18** (ver §11): hoje é `throttle:10,1,login` e `throttle:10,10,signup` — com prefixo, e com teto maior porque o balde é por IP e escritório inteiro sai por um NAT só.
- **Teste:** `login aplica rate limit apos 10 tentativas`. Verificado: throttle não contamina a suíte (sem 429 em outros testes).

### 🔴 4. Senha do signup logada em texto puro
- **Onde:** `LogHttpRequests::$sensitiveFields`
- **Causa:** lista de sanitização só tinha termos em inglês; signup usa o campo `senha` (pt-BR) → não casava.
- **Impacto:** senha em texto puro no `laravel.log`.
- **Fix:** adicionado `senha` (cobre `senha`, `nova_senha`, `senha_atual` via `str_contains`).

### 🟠 5. Session fixation
- **Onde:** `AuthController::login`
- **Causa:** sem `session()->regenerate()` após `Auth::attempt`.
- **Impacto:** ID de sessão pré-login persistia → fixação de sessão.
- **Fix:** `regenerate()` após autenticar.
- **Teste:** `login regenera a sessao apos autenticar (anti session-fixation)`.

### 🟠 6. Logs de debug com PII/enumeração
- **Onde:** `AuthController::login` (e `[DEBUG]` em `bootstrap/app.php`)
- **Causa:** logava email, `password_length`, `user_exists`/`user_id` em toda tentativa.
- **Impacto:** PII em log + enumeração de contas via log.
- **Fix:** removidos; login bem-sucedido loga só `user_id`.

### 🟠 7. Enumeração de usuários no signup
- **Onde:** `AuthController::detectSignupConflict`
- **Causa:** 4 mensagens distintas revelavam se email/telefone/CPF-CNPJ já existiam.
- **Impacto:** enumeração de base de clientes.
- **Fix:** mensagem única e genérica.
- **Teste:** `conflito de signup usa mensagem generica (anti-enumeracao)`.

### 🟠 8. Política de senha fraca
- **Onde:** `AuthController::signup`
- **Causa:** só `min:8`.
- **Fix:** `Password::min(8)->letters()->numbers()->uncompromised()` (HIBP via k-anonymity, falha-aberta segura).
- **Teste:** `signup rejeita senha fraca sem letras+numeros`.
- **Nota:** `uncompromised()` faz chamada HTTP à HIBP no cadastro; remover `->uncompromised()` se não quiser a dependência externa.

### 🟠 9. Prefixo do token esperado escrito em log
- **Onde:** `DataReceiverController::validateToken`
- **Causa:** `Log::warning` gravava `expected_prefix` (8 chars do token real).
- **Fix:** log só com `received_length` + `expected_configured` (sem material do segredo).

### 🟡 10. Ausência de cabeçalhos de segurança
- **Onde:** toda resposta (não havia nenhum header).
- **Impacto:** clickjacking na tela de login (UI-redress), MIME-sniffing, vazamento de referrer.
- **Fix:** novo middleware `SecurityHeaders` (global): `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), payment=()`, `Strict-Transport-Security` sob HTTPS. **Sem CSP** (quebraria scripts inline + CDNs leaflet/unpkg/jsdelivr/swiper).
- **Teste:** `respostas trazem cabecalhos de seguranca`. Smoke test live: `/login` 200 com headers.

---

### 🔴 11. `throttle` sem prefixo = UM balde por IP para o site inteiro (2026-08-18)

- **Onde:** `routes/web.php`, todas as rotas com `throttle:N,M`.
- **Causa:** `ThrottleRequests::resolveRequestSignature()` monta a chave como `sha1(dominio|IP)` —
  **sem a rota** — e o prefixo (3º argumento de `throttle:N,M,prefixo`) é `''` por padrão. Resultado:
  as 19 rotas com `throttle` compartilhavam **um único contador por IP**, cada uma lendo esse mesmo
  contador contra o **seu** teto. Quem enche é a rota de teto alto, quem paga é a de teto baixo.
- **Impacto:** o visitante levava `429` no **cadastro e no login sem ter tentado nenhuma vez**. O
  wizard de `/cadastro` bate em `/cadastro/etapa` (teto 40) e `/cadastro/validar-etapa` (teto 20) a
  cada passo, e o modal de termos em `/legal/{doc}/conteudo` (teto 60) — o contador passava de 5
  antes do primeiro envio, e o `POST /cadastro` (teto 5) via o balde estourado. Evidência em prod:
  IP `189.33.66.207` em 2026-08-18, `429` em `/cadastro` às 16:12 e em `/login` às 16:13 **sem
  nenhum POST anterior** no `laravel.log`. A janela de decaimento também era da **primeira** rota a
  tocar o balde, então um passo do wizard prendia o login por 10 minutos.
- **Fix:** prefixo próprio em cada uma das 19 rotas (`throttle:10,1,login`,
  `throttle:10,10,signup`, `throttle:60,1,legal-conteudo`, …). Contadores envenenados apagados da
  tabela `cache` (32 linhas, chaves sha1 de 40 hex + `:timer`).
- **Teste:** `balde do throttle e por rota, nao global por IP` (`tests/Feature/AuthSecurityTest.php`).
- **Regra:** **rota nova com `throttle` leva prefixo, sempre.** Sem ele a rota não tem limite
  próprio — ela empresta o do site inteiro.

## Feature acoplada: auto-recuperação de CSRF (419)

**Bug latente descoberto:** o render callback de `TokenMismatchException` em `bootstrap/app.php` era **código morto** — no Laravel 11+, `prepareException()` converte para `HttpException(419)` ANTES dos callbacks. O usuário sempre via o 419 cru `{"message":"CSRF token mismatch."}`.

**Correção + feature (opção escolhida pelo usuário):**
- **Backend** (`bootstrap/app.php`): callback agora casa por `HttpException` + `getStatusCode() === 419`. AJAX/JSON → 419 com `csrf_token` novo; web → redirect `/login`.
- **Frontend** (`public/js/csrf-recovery.js`, carregado cedo em `layouts/app.blade.php`): interceptor de `window.fetch` que, no 419, lê o token novo (corpo ou `/api/csrf-token`), atualiza a `<meta>` e **refaz a requisição uma vez**. 2º 419 → `/login`. Exclui `/login` e `/logout`.
- **Testes:** `csrf mismatch em AJAX retorna 419 JSON com token novo`, `csrf mismatch em requisicao web normal redireciona para login`.

---

## Config de produção (verificada, OK)
`APP_ENV=production`, `APP_DEBUG=false`, `session.secure=true`, `session.http_only=true`, `session.same_site=lax`. `.env.example` agora documenta `SESSION_SECURE_COOKIE`.

## Já corretos antes da auditoria
Token de API com `hash_equals` (timing-safe); CSRF ativo nas rotas web; senhas em bcrypt; `User`/`Cliente` sem mass-assignment (arrays explícitos).

---

## Arquivos tocados (nenhum commitado)
- `app/Http/Controllers/Auth/AuthController.php`
- `app/Http/Controllers/Api/DataReceiverController.php`
- `app/Http/Middleware/LogHttpRequests.php`
- `app/Http/Middleware/SecurityHeaders.php` *(novo)*
- `bootstrap/app.php`
- `routes/web.php`
- `resources/views/layouts/app.blade.php`
- `public/js/csrf-recovery.js` *(novo)*
- `.env.example`
- `tests/Feature/AuthSecurityTest.php` *(novo)*

## Pendências / sugestões (não bloqueantes)
- Revisar `RelatorioCompletoController` e `ConsultaController` no mesmo nível (token/auth duplo, logging de `request->all()`).
- Avaliar CSP com nonce (exige tirar scripts inline) — fora de escopo agora.
- Considerar `email_verified_at` / verificação de email no signup (hoje não há).
- Histórico: a suíte completa tem ~223 falhas **pré-existentes** do estado WIP da branch (domínios não relacionados), não introduzidas por esta auditoria.


### Troca obrigatória da senha inicial (2026-09-24)

`users.password_change_required` (boolean, padrão false, fora de `$fillable`) é ativado
administrativamente para quem recebe senha temporária. Login encaminha à tela
`/trocar-senha-inicial`; `RequirePasswordChange`, antes de `ResolveAccountContext`, bloqueia
GET e escrita do app, inclusive AJAX, até a troca. Opera sobre o ator, nunca o dono herdado.
A tela usa o layout de autenticação, exige a senha atual e uma nova senha diferente com a
política de recuperação. Salva hash e desativa a exigência na mesma transação, rotaciona
remember token e sessão, revoga outras sessões e tokens de recuperação e registra a ação
na trilha da conta. Impersonação não pode concluir a troca. Recuperação de senha não remove
a exigência: a troca inicial continua pendente. Contas sem a flag preservam o fluxo atual.

Aplicação em banco existente: adicionar somente a coluna booleana com default false;
não reexecutar a migration de criação de usuários. Testes: `InitialPasswordTest`.


## Log — máscaras e validação de formulários (2026-10-12)

- [x] Máscaras compartilhadas em `public/js/mascaras-formulario.js`, carregadas pelos layouts público, auth e autenticado: telefone, CPF, CNPJ alfanumérico, CEP e OAB; campos dinâmicos/SPA, digitação, colagem e autofill. Campos livres preservam texto livre.
- [x] `TelefoneBr` aplicado ao cadastro (etapas e envio), perfil, admin, clientes, participantes e edição da investigação: DDD existente, fixo de 10 dígitos ou celular de 11 começando com 9; aceita +55 completo, sem adivinhar dígitos. CEP manual validado nesses cadastros. Dados importados mantêm contrato próprio.
- [x] Cadastro no Chromium em 390/1440 px, claro/escuro: máscaras, foco e ausência de overflow; colagem +55, DDD 55, edição no meio, excesso de dígitos e inputs dinâmicos. Testes: `TelefoneCadastroTest`, `TelefoneFormularioTest`, `TelefoneBrTest` e `mascaras-formulario.test.mjs`. Revisão visual concentrada no cadastro; demais telas não tiveram revisão visual individual.
- 2026-10-12 — Fechada a falha que aceitava telefone apenas como texto; cadastro preexistente inválido não foi corrigido por inferência.
