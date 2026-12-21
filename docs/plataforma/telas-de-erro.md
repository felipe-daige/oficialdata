---
status: concluido
atualizado: 2026-12-21
owner: felipe
tags: [ui, erros, design-system, favicon]
---

# Telas de erro

Toda resposta de erro que o usuário **vê como página** sai com a cara do OficialData. Antes desta
frente só o 403 tinha view própria: os demais caíam no HTML do vendor (fundo branco, "Not Found" /
"Server Error" solto, sem saída, sem `<link rel="icon">` — a aba puxava o `/favicon.ico` da raiz e
exibia o ícone legado).

| Código | View | Estado |
|---|---|---|
| 401 | `errors/401.blade.php` | no ar. Atende só o `abort(401)` de **página** — o download do dossiê (`InvestigacaoController::dossieBaixar`). O `response('Não autenticado', 401)` de AJAX devolve texto puro e não passa por aqui; o `AuthenticationException` de rota web é redirecionado para o login |
| 402 | `errors/402.blade.php` | no ar. 402 aqui significa uma coisa só: **saldo insuficiente**. Hoje o `InvestigacaoController` responde JSON; a view cobre o dia em que um GET abortar 402 |
| 403 | `errors/403.blade.php` | no ar desde 2026-08-25. Lista o que o acesso abre. Regra e contexto em [`multiusuario.md`](multiusuario.md#sem-beco-de-403) |
| 404 | `errors/404.blade.php` | no ar |
| 419 | — | **não tem view**: o `render()` do `bootstrap/app.php` redireciona para `/login` (web) ou devolve JSON com token novo (AJAX) |
| 429 | `errors/429.blade.php` | no ar. A mais provável de aparecer para usuário legítimo — os `throttle:` de `routes/web.php` cobrem login, cadastro, etapa do funil, consulta pública e export |
| 500 | `errors/500.blade.php` | no ar |
| 503 | `errors/503.blade.php` | no ar. Manutenção (`php artisan down`) |

O Laravel escolhe `errors/{código}.blade.php` sozinho quando o arquivo existe e `APP_DEBUG=false`
(é o caso em produção). Não há nada a registrar em rota, provider ou handler: **criar o arquivo é a
instalação inteira.** View ausente → `vendor/.../errors/minimal.blade.php`.

## Regras duras

### 1 · Diretiva Blade dentro de COMENTÁRIO também é compilada

Custou uma rodada inteira: o docblock dizia *"nada de `@extends`, componente ou `@vite`"* — e o
Blade compilou aquele `@vite` do comentário, matando a view com

```
Too few arguments to function Illuminate\Foundation\Vite::__invoke(), 0 passed
```

O resultado é o pior possível: a tela cai no HTML do Symfony e **parece** que a view nem existe. O
compilador varre o arquivo cru; comentário `@php`, comentário `{{-- --}}`, comentário de CSS dentro
de `<style>` — não importa. Nunca escrever o nome de uma diretiva com `@` numa tela de erro: em
prosa, escrever "bundle do Vite" e "extends de layout". Irmã da armadilha de
[[feedback-blade-verificar-com-php-l]] — e note que `php -l` no compilado **passa**: o erro é de
runtime, não de sintaxe. Só renderizar de verdade pega.

### 2 · Toda tela de erro declara o próprio favicon

```blade
<link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
```

Tela de erro não estende layout nenhum, então é a única superfície HTML da casa que dependia do
fallback do navegador para `/favicon.ico` — e é lá que o ícone legado aparecia. Os ícones da raiz
(`favicon.ico`, `favicon-16x16.png`, `favicon-32x32.png`, `apple-touch-icon.png`) hoje são
bind-mount no `docker-compose.yml` e já são a marca certa, mas o `<link>` explícito é o que torna a
aba correta **independente** de cache do navegador e de `public/` não ser montado.

### 3 · O 500 e o 503 rodam com o app já quebrado

Se o render deles estourar, o Laravel cai no `minimal.blade.php` do vendor e o usuário vê
exatamente a tela branca que a página existe para eliminar. Proibido nessas duas:

- `auth()` e `session()` — `SESSION_DRIVER=database`, e banco fora do ar é a causa mais comum de
  500: consultar a sessão dispararia a MESMA exceção;
- query, model, `AccountContext`, `route()` por nome, extends de layout, componente Blade e
  qualquer coisa que leia o manifest do Vite (manifest ausente é, ele próprio, causa de 500).

Além de `config()`, `asset()` e caminhos literais, a verificação do contato usa somente o
caminho da requisição em `NavegacaoPublica::emConsultaCnpj()`. Ela independe de rota nomeada,
sessão, banco e do carregamento do menu. Se a verificação falhar, as telas 500 e 503 omitem
o atalho e seguem com as ações de recuperação.

"Recarregar" é `location.reload()` no cliente, sem PHP. Por isso o botão de tela inicial do 500
aponta para `/app/dashboard` fixo — a página não tem como saber se há sessão, e quem não estiver
logado cai no login, que é o destino certo mesmo.

401, 402, 403, 404 e 429 rodam com o app **saudável**: podem ler sessão e `AccountContext` — mas
dentro de `rescue()`, porque um 404 disparado fora de `/app` não tem contexto de conta resolvido.

## Visual — DANFE Modernizado, em CSS inline

As sete seguem a anatomia de `autenticado/sem-acesso.blade.php`, que é a página-mensagem canônica
do [design system](design-system/README.md):

| Peça | Valor |
|---|---|
| Fundo da página | `#f3f4f6` (gray-100), coluna de leitura `max-width: 768px` |
| Marca | lockup do topo — símbolo branco em caixa `#14294a` + wordmark mono `#1e4679` |
| Cartão | branco, borda `#e5e7eb`, raio 8px, sombra `shadow-sm` |
| Hero | `#0b1f3a`; olho `12px bold uppercase` em `rgba(255,255,255,.65)`, título 24px, lead 14px em `rgba(255,255,255,.8)` |
| Faixa de instrução | `border-left: 4px #b45309` sobre `#fffbeb`, textos `#78350f` / `#92400e` — o âmbar de atenção de [[project-cor-ambar-atencao-token]] |
| Bloco de dado | borda `#e5e7eb`, rótulo `11px bold uppercase` em `#9ca3af` |
| Botão primário | `#1e4679` (cor de AÇÃO do design system), secundário branco com borda `#d1d5db` |

**O CSS é inline e duplicado nas sete, de propósito.** Não é `<link>` para o bundle porque a regra 3
proíbe: o manifest do Vite é uma das causas de 500, e uma tela de erro não pode depender da coisa
que pode estar quebrada. Layout Blade compartilhado tem o mesmo problema — é mais uma peça que pode
faltar na hora errada, e a hora errada é exatamente quando a tela aparece. **Mexeu no visual de
uma, mexa nas outras seis.**

⚠️ **Ordem da cascata:** `.cartao__corpo > * + * { margin-top: 20px }` fica no FIM da folha. `.nota`,
`.bloco` e `.aviso` zeram a própria margem e, declaradas depois, venciam o seletor por ordem — foi
o que comeu o respiro entre os botões e a nota de rodapé.

## Conteúdo

Erro não é beco: cada tela sai com destino, e cada uma responde a pergunta de dinheiro quando ela
existe.

- **401** — o arquivo não foi perdido, continua em Meus Arquivos, e baixar de novo não cobra.
- **402** — a operação não rodou e **nada foi cobrado**: não há estorno a esperar.
- **404** — imprime o endereço pedido (para conferir o link antigo) e oferece, com sessão, atalhos
  para Consultas · Processos · Notas fiscais · Clientes.
- **429** — mostra o `Retry-After` real do `ThrottleRequests` em vez de mandar adivinhar, e avisa
  que repetir errado **estende** a espera. Nunca recarrega sozinho: retry automático em tela de 429
  vira loop que renova o balde a cada batida.
- **500** — assume a culpa ("não foi você"), diz que a falha ficou registrada e responde o que o
  cliente pagante pergunta primeiro: **cobrança sem entrega é estornada** quando o lote fecha
  (`FecharLoteService`).
- **503** — consulta na fila não é perdida, retoma quando o worker volta; usa o `Retry-After` do
  `artisan down --retry=N` quando existe.

- [x] Na consulta pública de CNPJ, os erros 404, 429, 500 e 503 omitem o WhatsApp para evitar
  que o visitante confunda a plataforma com a empresa pesquisada. Nas demais páginas vale o
  canal de cada erro.

| Tela | Canal | Por quê |
|---|---|---|
| 401 · 402 · 404 · 503 | `support.comercial_whatsapp_url` / `support.comercial_label` | Acesso, saldo, endereço errado e manutenção: conversa de atendimento, não depuração |
| 429 · 500 | `support.whatsapp_url` / `support.contact_label` | Quebrou do nosso lado — é o caso que existe para tocar o celular do plantão técnico |

Regra e mapa completo em [`canais-de-contato.md`](canais-de-contato.md).

## Como verificar sem quebrar a produção

O handler renderiza a view sem precisar de uma exceção real na rota. **Conferir a string
`OficialData` na saída** — é o que separa a nossa tela do fallback do Symfony:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php -r '
require "/var/www/html/vendor/autoload.php";
$app = require "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$casos = [
  "401" => new Symfony\Component\HttpKernel\Exception\HttpException(401),
  "402" => new Symfony\Component\HttpKernel\Exception\HttpException(402),
  "404" => new Symfony\Component\HttpKernel\Exception\NotFoundHttpException(),
  "429" => new Illuminate\Http\Exceptions\ThrottleRequestsException("", null, ["Retry-After" => 47]),
  "500" => new RuntimeException("boom"),
  "503" => new Symfony\Component\HttpKernel\Exception\HttpException(503, "", null, ["Retry-After" => 300]),
];
foreach ($casos as $code => $e) {
    $req = Illuminate\Http\Request::create("https://oficialdata.com.br/app/consultas");
    $app->instance("request", $req);
    $c = $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->render($req, $e)->getContent();
    echo $code."=".(str_contains($c, "OficialData") ? "ok" : "FALLBACK")." ";
}
'
```

O 403 precisa de `AccountContext` no container para render completo — instanciar à mão
(`new AccountContext($ator, $dono, $account, $membership)`) e dar `$app->instance()`. Para o 404 ao
vivo basta `curl` numa rota inexistente dentro do container.

Depois **olhar o PNG** (chromium headless), nunca só o HTML — ver
[[feedback-renderizar-antes-de-entregar-ui]]. Ao gerar o screenshot a partir de `file://`, trocar o
host do `asset()` por caminho local, senão o símbolo da marca não carrega e a folha parece quebrada
sem estar.

## Log de progresso

- 2026-12-21 — A consulta pública de CNPJ omite o link de contato também em erros de rota, limite, servidor ou indisponibilidade.

- 2026-10-03 — As sete telas usam Inter via `css/tipografia.css`, com fallback de sistema; continuam independentes do bundle/manifest do Vite.

- 2026-08-31 — as 7 views no ar (401, 402, 403, 404, 429, 500, 503), refeitas no DANFE Modernizado
  com CSS autocontido; favicon explícito em todas; 500 e 503 blindados contra sessão/banco/manifest.
  Verificadas por handler real + screenshot. Pendente: nada — 419 é redirect por decisão.
