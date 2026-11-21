---
status: pendente
atualizado: 2026-10-27
owner: felipe
tags: [seguranca, cadastro, anti-abuse, turnstile, captcha]
---

# Cadastro — proteção anti-abuse com Cloudflare Turnstile

**Esta é uma SPEC de implementação para um agente de contexto zero.** Leia `CLAUDE.md` e
`docs/README.md` antes. A working tree **É produção** — edite por trecho, nunca reescreva arquivo
inteiro, commit só dos próprios caminhos. Ao concluir, atualize o frontmatter (`status`), marque os
checkboxes e registre 1 linha no Log.

## Por quê (intenção)

Incidente 2026-10-20 (`docs/operacao/incidente-2026-10-20-conta-maliciosa-636.md`): conta criada com
e-mail descartável virou vetor de ataque (webhooks forjados, zip slip, varredura de admin). O
cadastro hoje só tem **rate-limit** (`throttle:10,10,signup` em `routes/web.php`) — não barra a
primeira conta, só volume. Turnstile exige prova de humano **antes** do servidor aceitar o `POST`,
encarecendo criação automatizada de contas.

## Decisão de provedor (chamada minha, não acordada com o Felipe)

**Cloudflare Turnstile.** Grátis e ilimitado, invisível na maioria dos casos (sem "clique nos
semáforos"), privacy-friendly, e o projeto já lida com Turnstile em outro contexto (canário TRF4,
`CanariosHttpPublicos`). Alternativas descartadas: reCAPTCHA v3 (manda dado pro Google), hCaptcha
(mostra puzzle com mais frequência).

## Objetivos

- `POST /cadastro` recusado quando o token Turnstile falta ou é inválido.
- **Fail-closed quando ligado:** com o recurso ativo e `secret` vazio ou erro de rede, o cadastro é
  recusado (nunca bypass silencioso) e o erro é logado/alertado.
- **Gate de config** pra ligar/desligar sem deploy e manter `app-test`/local sem chaves.
- Validável em **light e dark mode, desktop e celular** (preferência permanente do usuário, 2026-10-05).

## Não-objetivos (fora desta spec)

- Blocklist de e-mail descartável (`mailto.plus` etc.) — **task separada**, é o filtro mais barato e
  deve vir junto no roadmap, mas não aqui.
- CAPTCHA no `/login` — o mesmo mecanismo serve depois; não implementar agora.
- Honeypot / qualquer retaliação — proibido (ver [[feedback_sem_hack_back_retaliacao]]).

## Anti-objetivos (fracasso mesmo "funcionando")

- Travar cadastro de usuário real por chave mal configurada **sem** ninguém perceber.
- Bypass silencioso (recurso "ligado" mas verificação não roda) — pior que desligado, dá falsa segurança.
- Quebrar o submit AJAX de 2 etapas do formulário atual.

---

## Estado atual do cadastro (o que o builder encontra)

- Rota: `routes/web.php` → `Route::post('/cadastro', [AuthController::class, 'signup'])->middleware('throttle:10,10,signup')->name('signup.post')`. **Reaproveitar esta rota — não criar rota nova** (sem `route:cache` necessário).
- Controller: `App\Http\Controllers\Auth\AuthController::signup()`. Faz `personaDoPedido()`, monta regras v1/v2, `$request->validate(...)`, cria user. Erros saem por `ValidationException` → resposta JSON `{ok:false, errors:{...}}` pra AJAX (`$request->wantsJson()`/`ajax()`) ou `back()->withErrors()->withInput()` no full-page.
- View: `resources/views/landing_page/auth/criar-conta.blade.php`. Form `id="signup-form"`, `method=POST`, `action="{{ route('signup.post') }}"`, `novalidate`, 2 fases:
  - `data-fase="1"` (`data-etapa-servidor="conta"`): nome, email, telefone, senha. Botão `[data-fase-avancar]` "Continuar".
  - `data-fase="2"` (`data-etapa-servidor="perfil"`): CPF, CNPJ, OAB, origem, leitura dos termos, e o **submit final** `button#signup-submit-btn`.
  - `<input type="hidden" name="form_versao" value="2">`. Alerta de erro em `div#signup-alert`.
- JS: `public/js/criar-conta.js` (init `initCriarConta`, carregado pelo SPA via `resources/js/spa.js` entry `cadastro: '/js/criar-conta.js'`). **Confirmar no arquivo** se o submit é `fetch` (AJAX) — é o padrão da tela (usa `#signup-alert` + resposta JSON). O token Turnstile precisa ir **no corpo** desse `fetch`.
- `App\Http\Middleware\SecurityHeaders` **de propósito NÃO define Content-Security-Policy** → o script do Cloudflare carrega sem ajuste. ⚠️ Se um dia alguém adicionar CSP, terá que liberar `challenges.cloudflare.com` em `script-src` e `frame-src`.

---

## Implementação

### 1. Config + segredos

Adicionar bloco em `config/services.php` (padrão do bloco `asaas`):

```php
'turnstile' => [
    'enabled'  => env('TURNSTILE_ENABLED', false),
    'sitekey'  => env('TURNSTILE_SITEKEY'),      // público, vai no HTML
    'secret'   => env('TURNSTILE_SECRET'),       // server-side, NUNCA no HTML
    'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    'timeout'  => (int) env('TURNSTILE_TIMEOUT', 5),
],
```

`.env` de produção (chaves obtidas no painel Cloudflare → Turnstile → novo widget):
```
TURNSTILE_ENABLED=true
TURNSTILE_SITEKEY=0x...
TURNSTILE_SECRET=0x...
```

🔴 **NÃO editar `.env` com a ferramenta Edit/Write** — troca o dono e derruba o FPM em crash-loop
(ver [[feedback_env_edit_tool_quebra_permissao]], [[feedback_env_perms_fpm]]). Editar preservando
`root:www-data 640`. Depois de mexer em `config/services.php` **ou** `.env`:
`config:cache` como `www-data` em **app, worker e scheduler**, seguido IMEDIATAMENTE de
`queue:restart` (ver [[feedback_env_bindmount_e_config_cache_danger]], [[feedback_worker_e_container_recreate]]).
`app-test`: `TURNSTILE_ENABLED=false` no `environment` do serviço (nunca chamar o Cloudflare em teste).

### 2. Serviço de verificação (injetável, testável)

Criar `App\Services\Seguranca\TurnstileVerifier` (classe single-responsibility; se preferir, interface
+ impl Http, pra bind trocável no teste — segue o padrão de [[feedback_consulta_provider_binding]]):

- Método `verificar(?string $token, ?string $ip): bool`.
- Se `config('services.turnstile.enabled')` **false** → retorna `true` (recurso desligado, cadastro
  passa como hoje).
- Se **enabled** e `secret` vazio → retorna `false` **e loga erro** (fail-closed, nunca bypass).
- POST `verify_url` com `secret`, `response=$token`, `remoteip=$ip`, timeout `config(...timeout)`.
  Sucesso = corpo `success === true`. (Opcional: conferir `action`/`hostname`.)
- Erro de rede/timeout → `false` + log/alerta (`AlertaCentralService`, singleton — ver
  [[feedback_alerta_central_singleton]]). Fail-closed assumido; documentar o trade-off (queda do
  Cloudflare bloqueia cadastro até normalizar).

### 3. Hook no controller

No **topo** de `AuthController::signup()`, antes de `personaDoPedido()` e de qualquer escrita:

```php
if (! app(\App\Services\Seguranca\TurnstileVerifier::class)
        ->verificar($request->input('cf-turnstile-response'), $request->ip())) {
    throw \Illuminate\Validation\ValidationException::withMessages([
        'turnstile' => 'Confirme que você não é um robô e tente de novo.',
    ]);
}
```

Jogar via `ValidationException` faz o erro percorrer o pipeline que já existe (JSON pra AJAX e
`#signup-alert`; `withErrors` no full-page) sem código novo de resposta. **Manter o `throttle` na
rota** — defesa em camadas.

### 4. Frontend (Blade + JS)

- Script no layout da página de cadastro (uma vez): `<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>`.
- Widget na **fase 2** (`data-fase="2"`), perto do `#signup-submit-btn`:
  `<div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.sitekey') }}" data-theme="auto" data-callback="..." data-expired-callback="..."></div>`
  Só renderizar o widget quando `config('services.turnstile.enabled')` for true (senão o `div` fica
  inerte / não incluir).
- `public/js/criar-conta.js`: o token (`cf-turnstile-response`, injetado pelo widget num input oculto
  dentro do form, ou capturado pelo `data-callback`) precisa entrar no corpo do `fetch` do submit.
  Token Turnstile é **single-use e expira (~300s)**: a fase 2 é alcançada depois da fase 1, então
  tratar `data-expired-callback` reexecutando/`turnstile.reset()`. Tailwind classe nova exige
  `npm run build` (ver [[feedback_tailwind_classe_nova_exige_build]]); a classe `cf-turnstile` é do
  Cloudflare, não precisa de build, mas qualquer wrapper estilizado seu, sim.
- **Validar em light e dark, desktop e celular.** `data-theme="auto"` segue o tema; conferir contraste
  do widget e da mensagem de erro nos dois. Sem navegador, registrar a limitação (ver
  [[reference_validacao_visual_headless]]).

### 5. Testes (Pest, `app-test`)

Rodar em `oficialdata-app-test-1` (ver `CLAUDE.md`). `TURNSTILE_ENABLED=false` por padrão no serviço;
os testes forçam o cenário via `config()->set(...)` + bind de um `TurnstileVerifier` fake (não bater
no Cloudflare).

- Feature `tests/Feature/Auth/CadastroTurnstileTest.php`:
  - recurso ligado + token válido (fake retorna true) → cadastro cria user (`302`/JSON ok).
  - recurso ligado + token inválido/ausente (fake false) → `422`, **nenhum user criado** (assert no banco).
  - recurso desligado → cadastro cria user sem token (comportamento atual preservado).
- Unit `tests/Unit/Seguranca/TurnstileVerifierTest.php`: parsing de `success:true/false`, `enabled=false`→true, `enabled=true`+`secret` vazio→false, timeout→false. Usar `Http::fake()`.
- 🔴 Asserção de "não criou user" não pode passar por engano — quebrar de propósito uma vez pra provar que pega (ver [[feedback_assercao_que_nao_pode_falhar]]).

### 6. Deploy (ordem)

1. Editar `config/services.php` (bind-mount, reflete no save) + `.env` (preservando dono/perm).
2. `config:cache` (www-data) em app+worker+scheduler → `queue:restart` imediatamente depois.
3. `npm run build` se tocou CSS/Tailwind.
4. `view:clear` (blade mudou).
5. **Sem** `route:cache` (rota reaproveitada). **Sem** migration (não há mudança de schema).
6. Smoke: carregar `/cadastro` logado-fora, ver o widget; tentar `POST /cadastro` sem token via `curl` → esperar `422`.

---

## O que fica a cargo do builder

- Confirmar no `criar-conta.js` se o submit é `fetch` e onde injetar o token (provável: input oculto
  preenchido pelo `data-callback`, já que o form é serializado).
- Decidir interface vs. classe concreta pro `TurnstileVerifier` (preferir interface só se o teste
  pedir bind; senão classe concreta basta).
- Texto exato da mensagem de erro e microcópia ao lado do widget.
- Se renderiza o widget explicitamente (`turnstile.render()`) ao entrar na fase 2 ou deixa auto-render
  com `data-appearance`.

## Checklist

- [ ] `config/services.php` bloco `turnstile`
- [ ] `.env` prod com chaves (perm preservada) + `config:cache` + `queue:restart`
- [ ] `app-test` com `TURNSTILE_ENABLED=false`
- [ ] `TurnstileVerifier` + fail-closed + log/alerta
- [ ] Hook no topo de `signup()` via `ValidationException`
- [ ] Widget na fase 2 + script Cloudflare + token no submit + expiry
- [ ] Light/dark + desktop/celular validados
- [ ] Testes feature + unit (com asserção quebrada de propósito uma vez)
- [ ] Smoke `curl` → `422` sem token
- [ ] Frontmatter `status`, checkboxes e Log atualizados no mesmo commit

## Log de progresso

- 2026-10-27 — Spec criada a partir do incidente 2026-10-20. `status: pendente`.
