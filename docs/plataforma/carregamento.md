---
status: em-andamento
atualizado: 2026-12-10
owner: Claude
tags: [plataforma, performance, spa, assets]
---

# Carregamento da área logada

O que cada tela autenticada paga antes do primeiro pixel, e o que já foi tirado do caminho.
Esqueleto de navegação é outro assunto e vive em [`spa.md`](spa.md); aqui é o peso e o momento
de cada byte.

## Medição de 27/10/2026 (antes da fase 1)

| O quê | Quanto | Onde |
|---|---|---|
| JS global por rota autenticada | **381 KB** em 24 arquivos | head de `autenticado/layouts/app.blade.php` |
| CSS global por rota autenticada | 73 KB em 6 arquivos | idem |
| `defer`/`async` em `<script src>` de view | **0** de 122 | `resources/views/` |
| ApexCharts síncrono | 509 KB em 4 views | alertas, painel do contador, BI, dashboard de notas |
| Leaflet no head | ~160 KB, **0 consumidores** | `unpkg.com`, toda rota autenticada |
| Swiper no head | ~170 KB, **markup inexistente** | `cdn.jsdelivr.net`, toda rota autenticada |
| `public/js` cru (fora do Vite) | 4,5 MB | maior: `investigacao.js` 804 KB |
| `public/css` cru | 1,9 MB | maior: `home-ferramentas.css` 97 KB |
| Inter variável normal + itálica | 344 + 379 KB | `public/css/tipografia.css`, sem `preload` |
| Cache de `/js` e `/css` | `1h, must-revalidate` | 24 revalidações por sessão nova |
| Compressão | gzip 6 dinâmico, sem pré-compressão | brotli não existe no nginx da imagem |
| `loading="lazy"` em `<img>` | 9 de 62 | |
| `content-visibility` | 2 arquivos CSS | 86 views têm `<tbody>` em laço |
| `x-bloco-adiado` / `x-esqueleto` | **0 usos** | componentes prontos desde a camada de movimento |

O esqueleto de NAVEGAÇÃO já estava bom e não mudou: espera de 180 ms, piso de 320 ms e handoff
do `#app` antes do swap (`resources/js/spa.js`, seção 5), mais o prefetch no hover.

## Fase 1 — entregue em 27/10/2026

### 1. Leaflet fora do layout

`L.map`, `L.tileLayer`, `L.marker` e `window.L` não aparecem em `app/`, `resources/` nem
`public/`: CSS e JS carregavam em toda tela sem um consumidor. Mapa novo carrega por
`carregarBiblioteca()`, dentro do bloco que o desenha.

### 2. Swiper fora do layout

Um único `new Swiper` no código (`public/js/consulta-lote.js`, modal de planos do lote), e o
markup que ele procura (`#swiper-planos-lote`, `#modal-planos-carousel-lote`) não existe em view
nenhuma — o caminho morria no `if (!modalPlanosLote) return`. Carrossel novo carrega sob demanda.

### 3. ApexCharts fora do caminho crítico

`<script src="/js/apexcharts.min.js">` síncrono virou `@include('partials.apexcharts-adiado')`
nas quatro views. O include injeta a tag (download começa na mesma hora, sem segurar o parser) e
reaproveita a promessa de `window.carregarBiblioteca()`, em `public/js/layout.js`.

Isso é seguro porque os quatro consumidores já esperavam a biblioteca chegar depois — na
navegação por SPA o script sempre foi assíncrono: `dashboard.js` (20 × 150 ms), `bi.js`
(10 × 300 ms), `notas/dashboard` (`esperarApex`, 40 × 100 ms) e `alertas/central` (50 × 100 ms).
O esqueleto do gráfico (`data-esqueleto-grafico`, desenhado pelo `motion.js`) cobre a espera.

### 6. Cache imutável por versão de URL

Toda citação a `/js` e `/css` nas views passou a levar `?v={{ filemtime(...) }}` — faltava em
`tipografia.css` (8 telas), `clearance.js` (2) e `risk-score.js` (1). Com isso o nginx distingue
os dois casos por um `map $arg_v`:

- URL **com** `?v=` → `public, max-age=31536000, immutable` (zero revalidação);
- URL **sem** `?v=` (fonte citada de dentro do CSS, link solto) → `public, max-age=3600, must-revalidate`.

A versão continua sendo o `filemtime`, então salvar o arquivo no host já invalida o cache de
todo mundo. É o que torna o `immutable` seguro numa working tree que é a produção.

### 7. Pré-compressão do `public/build/`

`gzip_static on` **só** no `location /build/`: o nome do arquivo carrega o hash do conteúdo, então
`.gz` defasado é impossível. `npm run build` agora termina em `node scripts/comprimir-build.mjs`,
que gera `.gz` nível 9 (medido: 426,8 KB → 85,5 KB, 80% menor) e apaga os órfãos. Conferido em
produção: `app-DSC3DI8K.css` sai com `Content-Encoding: gzip` e 58 KB no fio, e o conteúdo
descomprimido bate byte a byte com o original.

Em `public/js` e `public/css` a compressão **continua dinâmica**: sessões editam esses arquivos
direto na produção, e um `.gz` velho serviria código antigo em silêncio.

🔴 **Brotli não entrou:** o nginx da imagem do app (1.26.3) não tem o módulo
(`nginx -V` lista `--with-http_gzip_static_module`, nada de brotli). Exige rebuild da imagem.

### 10. Primeiro bloco adiado de verdade

`x-bloco-adiado` + `x-esqueleto` existiam sem nenhum uso. A **atividade recente** do painel
(três consultas, abaixo da dobra nas três visões) passou a ser buscada quando o bloco chega a
400 px da dobra:

- `partials/atividade.blade.php` manda só a moldura e o `x-bloco-adiado`;
- `partials/atividade-lista.blade.php` é o miolo;
- `GET /app/dashboard/atividade` (`DashboardController::atividade`) devolve **o miolo**, nunca a
  página — layout completo ali aninharia header dentro do card;
- `atividadeRecente` saiu do `$data` do painel.

Testes: `tests/Feature/DashboardAtividadeAdiadaTest.php` (moldura sem as linhas, miolo sem
`<html>`, conta alheia, visitante).

**Saiu em 10/12/2026** junto com o painel (`?painel=1`): a tela inicial nova não tem bloco de
atividade, e a rota, as duas views e o teste foram apagados. `x-bloco-adiado` segue disponível.

## Onde o nginx mora de verdade

O servidor roda **dentro** do `oficialdata-app-1` (`fastcgi_pass 127.0.0.1:9000`), lendo
`/etc/nginx/sites-available/default`. A imagem herda esse arquivo de outra imagem
(`COPY --from=antiga` em `docker/app/Dockerfile.php8336`): o `docker/nginx/default.conf` do
repositório era documentação de um nginx avulso que ninguém sobe.

Desde 27/10/2026 o arquivo do repositório é **bind-mount** no serviço `app`, então um recreate não
desfaz mais a configuração. Aplicação sem downtime, depois de editar:

```bash
docker exec oficialdata-app-1 cp /etc/nginx/sites-available/default /etc/nginx/sites-available/default.bak-$(date +%Y%m%d)
docker cp docker/nginx/default.conf oficialdata-app-1:/etc/nginx/sites-available/default
docker exec oficialdata-app-1 nginx -t && docker exec oficialdata-app-1 nginx -s reload
docker exec oficialdata-app-1 sh -c 'curl -sI "http://127.0.0.1/js/layout.js?v=1" | grep -i cache-control'
```

⚠️ Bind de ARQUIVO: save atômico no host troca o inode. Depois de editar com ferramenta que
reescreve o arquivo, `docker compose up -d --force-recreate app`.

🔴 **Todo recreate do `app` zera `bootstrap/cache/`** (o diretório mora na imagem, não no host):
rodar `php artisan config:cache` e `route:cache` como `www-data` logo em seguida, senão cada
requisição relê `config/` e `routes/`. Conferido no recreate de 27/10/2026, que aplicou o bind:
`nginx -t` ok, `/login` 200, `?v=` imutável e `/build/` em `Content-Encoding: gzip`.

## Ícone gigante piscando antes da tela — corrigido em 27/10/2026

**Sintoma relatado:** por alguns milissegundos um ícone enorme aparece e some antes da página
montar, na área logada comum e no console do admin.

**Causa medida** (Chrome real, folha de estilo servida com 600 ms de atraso — o harness
reproduziu o caso isolado): um `<svg viewBox="0 0 24 24">` **sem `width`/`height`**, cujo tamanho
só existe numa folha de estilo, é pintado a **884×884 px** e só depois encolhe para os 16–20 px da
regra. O `viewBox` sozinho não dá tamanho — dá proporção.

Três caminhos de pintura, medidos um a um:

| Onde o `<link rel="stylesheet">` está | Pinta sem estilo? |
|---|---|
| `<head>` | não — bloqueia a pintura |
| corpo, **antes** do markup (`sidebar.css`) | não — o parser do Chrome segura ali |
| corpo, **depois** do markup (`admin-console.css`, `app.blade.php` perto do `</body>`) | **sim** — tudo acima já pintou |
| injetado por `app.innerHTML` no swap do SPA | **sim** — `<link>` por innerHTML não segura nada |

Os dois últimos são os reais. O do admin é o mais visível: `admin-console.css:4` dimensiona
`[data-admin-tab] > svg` e a folha é a penúltima linha do `<body>`, então toda abertura de tela do
console com F5 mostrava os ícones das abas gigantes. No SPA o mesmo acontece em qualquer das views
que trazem o próprio CSS no corpo.

**Por que apareceu agora:** latente desde sempre, exposto pela fase 1. Leaflet e Swiper eram
`<script src>` síncronos no `<head>` e seguravam o parser por centenas de milissegundos — tempo de
sobra para o CSS do corpo chegar antes do primeiro paint. Sem eles o corpo pinta imediatamente.

**Correção, em duas camadas:**

1. **Dimensão intrínseca no markup** — 67 `<svg>` ganharam `width`/`height` iguais ao valor da
   regra CSS correspondente. É a rede: sem folha nenhuma o ícone já nasce do tamanho certo. O CSS
   continua autoritativo (`width="99"` com `.a{width:20px}` renderiza 20 — conferido), então nada
   muda visualmente em claro ou escuro, desktop ou celular. Mesmo padrão que `x-brand-lockup` já
   usava para o PNG da marca.
2. **`_aquecerEstilos()` no `spa.js`** — ao receber o HTML (na navegação e no prefetch de hover),
   o SPA extrai os `href` de `<link rel="stylesheet">` e pede cada um por `rel="preload"` **antes**
   do swap. O `<link>` real continua onde a view o pôs: mover para o `<head>` inverteria a
   precedência entre o CSS da view e o do layout, e não é o que se quer. O que muda é só o tempo
   de resposta, que passa a vir do cache.

**Guarda:** `tests/Unit/IconeDimensaoIntrinsecaTest.php` varre `resources/views/`, cruza a classe
de cada `<svg>` sem dimensão com as classes dimensionadas por folha que **não** está no `<head>`,
e falha listando os arquivos. Tem canário embutido — se o detector parar de reconhecer um caso
ruim conhecido, o teste acusa antes de virar sempre-verde.

**O que sobra:** mover `colaboracao.css`, `tour-guiado.css` e `admin-console.css` do fim do
`<body>` para o `<head>` acabaria com o resto do FOUC daquelas telas (cor, espaçamento), mas
inverte a precedência contra o CSS das views e pede passe visual próprio. Ficou para a fase 2,
junto do item 15.

## Fase 2 — medido, decidido, não feito

| # | Técnica | Por que ficou |
|---|---|---|
| 4 | `defer` nos 122 `<script src>` de view | precisa varrer quem depende de global criado por script inline anterior |
| 5 | Quebrar os 24 globais por rota/interação (~145 KB) | cada um tem um motivo escrito no layout; mover exige ler caso a caso |
| 8 | Minificar `public/js` e `public/css` | saída precisa ir para diretório próprio: esses arquivos são editados direto em produção |
| 9 | `preload` da Inter e corte/subset da itálica (379 KB) | decidir onde o app usa itálico de verdade |
| 11 | Esqueleto no swap parcial (`navegarLista`, abas) no lugar do spinner | |
| 12 | Forma do esqueleto declarada pelo destino | hoje é regex de caminho em `spa.js`; rota nova de painel nasce com forma errada |
| 13 | Esqueleto espelhado do último paint (`_historyCache`) | |
| 14 | `content-visibility: auto` nas listas longas | medir a altura real da linha antes |
| 15 | `width`/`height` e `lazy` nas imagens que faltam | |
| 16–20 | Speculation Rules, prefetch do 1º item, `requestIdleCallback`, pausar SSE em aba oculta, `priority: 'low'` no prefetch | |
| — | **Brotli** | exige módulo no nginx da imagem do app |
