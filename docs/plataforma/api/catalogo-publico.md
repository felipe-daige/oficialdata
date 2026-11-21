---
status: em-andamento
atualizado: 2026-11-10
owner: OficialData
tags: [api, catalogo, vitrine, publico, integracao, prospeccao]
---

# Catálogo público de integração — `/apis`

> Tela pública que apresenta as 88 consultas publicadas **como contrato de integração**: órgão de
> origem com site oficial, parâmetros, comportamento, preço e códigos de retorno.
>
> **Consome:** [`padrao-de-implementacao.md`](padrao-de-implementacao.md) (as decisões de produto ainda
> abertas) · [`../rpa/contrato-fonte-comercial.md`](../rpa/contrato-fonte-comercial.md) (o que uma
> fonte precisa declarar para ser vendável por API).

## Contexto

### Por que existe

O Felipe quer que os RPAs nasçam vendáveis e que a documentação chegue no nível da InfoSimples —
site da fonte, códigos, tudo. Esta tela é a primeira peça: existe **antes** da API, de propósito.

Ela força o que a spec pedia. Enquanto a doc é escrita à mão, ela diverge do código na semana
seguinte; derivada do catálogo, ela é o próprio catálogo. Fonte nova aparece publicada sem ninguém
lembrar de escrever nada.

### 🔴 A tela não pode prometer o que não dá para comprar

A disponibilidade é derivada de `EspecificacaoApi::integravel()`: o aviso informa quantas
consultas têm endpoint. As demais continuam identificadas como consultas pela interface.
O CTA “Acessar portal da API” no hero leva ao portal público em `api.oficialdata.com.br/docs`,
usando `Marca::urlApi('/docs')`, sem exigir login para ler a documentação.

## Estado atual

- [x] 14/10/2026: `/apis` inclui **Criar token** ao lado do portal; a casca de `api.oficialdata.com.br` abre diretamente `https://oficialdata.com.br/app/apis/tokens`. Visitante sem sessão segue para login, preservando o destino. Links públicos sem `data-link`; desktop/celular claro/escuro e foco/hover revisados, sem emissão automática.

| Camada | Artefato |
|---|---|
| Rotas | `routes/web.php` — `GET /apis` (`apis`) e `GET /apis/{chave}` (`apis.fonte`), `chave` em `[a-z0-9_]+` |
| Controller | `app/Http/Controllers/Landing/CatalogoApiController.php` |
| Serviço | `app/Services/Publico/CatalogoApiService.php` |
| Views | `resources/views/landing_page/paginas/{apis,api-fonte}.blade.php` |
| Estilos | `resources/css/public-site.css` — bloco `od-api*` (exige `npm run build`) |
| Site do órgão | `config/orgaos.php` — chave `site` nas 51 marcas |
| Navegação | header (desktop + mobile) e rodapé de `layouts/public.blade.php` |

**Medido em 2026-08-21:** 88 consultas publicadas, 65 disponíveis, 36 órgãos, 69 fontes com site
oficial (19 sem marca mapeada em `orgaos.por_fonte` — a página omite o link em vez de chutar).

**Atualizado em 2026-08-26:** as 51 marcas cobrem as **95 fontes do catálogo** — nenhuma cai mais no
monograma, e nenhuma fica sem link de site oficial. Ver
[a regra do slot](#marca-do-órgão-o-slot-é-quadrado-e-tem-44px) abaixo.

### 🔴 O caminho é `/apis`, não `/api`

`routes/api.php` já ocupa o prefixo `/api/*`. Uma rota web ali competiria com as rotas de API de
verdade no dia em que elas existirem.

### Marca do órgão: o slot é quadrado e tem 44px

Três telas desenham a mesma marca em caixa **quadrada**: o card do catálogo autenticado (44px), a
grade de `/apis` (38px) e o hero de `/apis/{chave}` (58px). A imagem entra com `object-fit: contain`
e 4px de padding, então uma marca de proporção `R` chega à tela com **`36/R` px de altura**.

| Proporção | Altura no card | Leitura |
|---|---|---|
| 1:1 | 36px | nítida |
| 2:1 | 18px | ainda lê |
| 2,5:1 | 14px | limite |
| 4:1 | 9px | borrão |
| 6:1 | 6px | mancha |

🔴 **Por isso o ativo local é o SÍMBOLO, nunca o lockup.** O nome do órgão já vem escrito ao lado, em
texto — a imagem não precisa repetir a sigla. Em 2026-08-26 seis marcas foram recortadas por esta
régua (STJ, CVM, INCRA, CAIXA, CGU, MTE); antes disso, sete cards do catálogo exibiam um borrão
horizontal de menos de 14px.

**Órgão federal sem marca própria legível fica com a assinatura `gov.br`** (`images/orgaos/govbr.png`)
— é a que o portal dele de fato exibe. Vale hoje para CARF, COMPROT/Fazenda, SICAR, SPU, MTE e CGU.
Não é preguiça: esses órgãos não publicam símbolo autônomo, e a alternativa era o borrão.

**Fonte multi-origem leva a marca da casa** (`images/orgaos/oficialdata.png`): a CND Estadual sai de
27 SEFAZ, a Municipal de qualquer prefeitura e a Análise Fiscal é derivada. Não existe brasão que
sirva para as 27 origens ao mesmo tempo, e o monograma lia como "card sem marca".

**Origem atrás de WAF não impede a marca.** CETESB, TJMG, MP-SP e CENPROT bloqueiam download direto;
o ativo veio do Wikimedia Commons ou de captura do cabeçalho renderizado. `referencia_url` registra
a procedência do ARQUIVO (licenciamento, interno); `site` é a página oficial, exposta ao usuário.

### A regra que governa esta tela

> **Nada é recalculado aqui.** Tudo o que decide *existe / está disponível / quanto custa* vem de
> `CatalogoFontesAvulsas::grupos()` — o **mesmo gate que a venda usa**.

O `CatalogoApiService` só acrescenta o que a vitrine não usa: site oficial do órgão, procedência
(própria × revendida), comportamento lido dos marcadores, parâmetros de entrada e o catálogo de
códigos. Os números do topo derivam da mesma lista que a página renderiza.

### Comportamento sai dos marcadores, por `instanceof`

As cláusulas de comportamento são lidas dos 12 marker interfaces que a classe da fonte implementa
(`FonteNaoIdempotente`, `FontePrecoDinamico`, `FonteEsperaCurta`, …), **nunca de uma lista
paralela**. Fonte nova que implemente um marcador aparece documentada sem declaração extra em lugar
nenhum — e uma lista paralela seria mais uma coisa capaz de divergir em silêncio.

Cada cláusula tem `nivel` (`critico`/`atencao`/`info`) e a ordenação põe `critico` primeiro: o que
muda a decisão de integrar não pode ficar abaixo do que é informativo.

### Procedência: quem EXECUTA a consulta (10/11/2026)

O cartão marca com o selo **Fornecedor externo** a consulta que não roda por caminho nosso, e o
tooltip do selo diz a frase inteira: *"Consulta realizada por um fornecedor externo à
OficialData."* É a mesma informação que a Direct Data publica no catálogo dela, e existe pelo mesmo
motivo: de quem é o SLA, de quem é o formato que pode mudar sem aviso, de quem é a conta que fatura.
O nome da consulta ganhou tooltip com o nome completo, porque ele agora corta em duas linhas no
cartão.

| Camada | Artefato |
|---|---|
| Classificação | `app/Support/ProcedenciaFonte.php` — única lista de providers externos |
| Peça visual | `resources/views/components/selo-fornecedor-externo.blade.php` |
| Estilo | `resources/css/public-site.css` (bloco "Procedência", exige `npm run build`) e `public/css/api-documentacao.css` |
| Consumidores | `/apis` (cartão e ficha da fonte) e o catálogo do portal (`resources/views/api_docs/index.blade.php`) |
| Testes | `tests/Unit/Support/ProcedenciaFonteTest.php` · `tests/Feature/CatalogoApiProcedenciaTest.php` |

**Onde fica (11/11/2026, decisão do Felipe):** no **canto do rodapé**, à direita — em `/apis`
empilhado sobre o chip de estado (`.od-api-card__canto`), no portal logo acima da linha do rodapé
(`align-self: flex-end`). Visual branco com borda fina cinza, peso normal, para não competir com os
chips de comportamento ao lado.

🔴 **Não vai na linha do órgão, e não vai dentro do rodapé do portal — as duas foram tentadas e
medidas.** Na linha do órgão o selo tirava ~140px do título e o nome da consulta passava a cortar já
na primeira linha ("Cadastro e situação do…"). Dentro do rodapé do portal, preço + selo + "Ver
contrato" + beta somam ~360px numa caixa de 330px e a linha quebrava em duas.

🔴 **O selo lê o caminho EFETIVO, pelo `CaminhoDiretoResolver`, nunca o `provider()` declarado.**
A primeira versão lia o declarado e errou três cartões, medidos em 10/11/2026:
`registradores_certidao` e `registradores_matricula` declaram `infosimples` e rodam no robô nosso do
RI Digital desde 19/10/2026 — o catálogo atribuía à InfoSimples justamente as duas consultas que a
memória do ONR manda não atribuir a ela; e `cnd_estadual` é **uma chave com dois caminhos**, então
`cnd-estadual-mg` (SEFAZ nossa pelo canal API) aparecia como revenda ao lado de `cnd-estadual-pa`,
que é revenda de verdade. Por isso o alvo importa: `uf` escolhe o portal e `canal` escolhe o produto
— é o mesmo motivo pelo qual [`FaixaPrecoApi`](precos-por-faixa-e-protestos.md) precifica por UF.

⚠️ **Procedência não é faixa de preço.** `FaixaPrecoApi` classifica o mesmo `provider()` em faixas
de CUSTO e o docblock dela proíbe publicar aquilo; procedência nasceu para ser publicada. As duas
listas existem separadas porque `rpa_onr` é provedor **pago** (emolumento) e, ao mesmo tempo,
caminho **nosso**: decidir o selo pela faixa marcaria o RPA do ONR como fornecedor externo.

Provider desconhecido cai em "integração própria" para não derrubar uma página pública — e quem
fecha o buraco é o teste: todo provider de `api.provedores_pagos` precisa estar classificado como
externo ou em `ProcedenciaFonte::PROPRIOS_PAGOS`, senão a suíte falha.

**Medido em 10/11/2026:** 252 consultas no catálogo, **76 com selo** (74 InfoSimples + Sollos +
`minhareceita`); no portal da API, **13 dos 26 endpoints**.

### Endpoint do cartão: uma linha, e quem encolhe é o prefixo (10/11/2026)

No catálogo do portal o caminho (`POST /v1/consultas/{slug}`) **não quebra linha**. Medido: a
1440px a caixa tem 329px e `POST /v1/consultas/processos-tjmg-primeiro-grau` pede 395px — 13 dos 53
cartões viravam duas linhas, e a 390px, 16. Com 14px de piso tipográfico e três colunas, o texto
simplesmente não cabe; a saída foi escolher **o que** se corta.

Corta-se o **prefixo**, nunca o fim: `text-overflow: ellipsis` no elemento inteiro comeria o slug,
que é a única parte que identifica a fonte. O `<p>` virou flex com duas peças —
`.api-ref-endpoint__inicio` (método + caminho sem o último segmento) encolhe com reticências, e
`.api-ref-endpoint__fim` (o slug) tem `flex: none`. Em tela larga nada é cortado; apertado, sai
`POST /v1/…/processos-tjmg-primeiro-grau`. O caminho completo está no `data-od-tip` do próprio
`<p>` — por isso ele **não** leva `overflow: hidden`, que recortaria o `::after` do tooltip.

Conferido a 1440 / 1250 / 1000 / 390px: zero cartões em duas linhas, zero slugs cortados, sem
overflow horizontal no cartão nem no documento.

### `site` ≠ `referencia_url`

`config/orgaos.php` ganhou `site` — a página oficial do órgão, **exposta** ao usuário. Em 24 das 36
marcas o `referencia_url` já apontava para lá e parecia servir; nas outras 12 ele aponta para o
Wikimedia Commons, porque é a procedência do arquivo de **logo**, para licenciamento. Publicar
aquilo como "site da fonte" mandaria o cliente para uma página de licença de imagem.

## Fluxos

1. **Índice** (`/apis`) — hero com números e aviso de estágio, barra sticky com busca e filtro por
   esfera, cards agrupados por categoria, tabela global de códigos, CTA.
2. **Filtro por tipo de documento** — `?pessoa=pf|pj`, servidor. Valor inválido cai no catálogo
   inteiro, nunca em lista vazia: query mal digitada não pode parecer "não há fonte nenhuma".
3. **Busca e filtro por esfera** — cliente, progressivos. Sem JS a lista inteira continua na tela;
   o índice de busca é montado no servidor já sem acento, em `data-indice`.
4. **Página da fonte** (`/apis/{chave}`) — ficha, parâmetros, comportamento, ressalvas e códigos.
   Chave desconhecida é 404: não existe "quase existe".

**Não redireciona quem está logado**, ao contrário das páginas de venda e como a consulta pública de
CNPJ. É material de referência técnica — quem já é cliente é justamente quem mais relê esta página
enquanto escreve a integração.

## Gaps

- 🔴 **Não há latência publicada.** Nada mede duração de consulta hoje, então "tempo médio" — que a
  InfoSimples publica por endpoint — não existe. É item da Fase 9 do playbook: medir no primeiro
  lote real e declarar no manifesto.
- 🔴 **Não há campos de RESPOSTA na doc.** `Fonte::normalizar()` devolve `array` cru: sem DTO tipado
  não há schema para publicar. É o bloqueio nº 1 do
  [`contrato-fonte-comercial.md`](../rpa/contrato-fonte-comercial.md).
- **Não há exemplo de request/response.** Depende do mesmo DTO.
- **79 das 88 fontes aparecem a R$ 1,00**, que é o `advocacia.preco_fonte_default`. É o mesmo preço
  que a vitrine já publica, então não há exposição nova — mas preço de API não precisa ser o preço
  da tela, e isso é decisão comercial pendente.
- ~~19 fontes sem site oficial~~ ✅ **fechado em 2026-08-26** — as 95 fontes têm marca mapeada.
- Sem `sitemap`/`llms.txt` atualizados para as novas URLs.

## Testes

Conferido em 2026-08-21, contra a produção:

| O quê | Resultado |
|---|---|
| `GET /apis` · `GET /apis/{chave}` | 200 |
| `GET /apis/nao_existe` | 404 |
| `?pessoa=pf` | 200, catálogo filtrado |
| Overflow horizontal a 390px (índice e detalhe) | `scrollWidth == clientWidth`, sem overflow |
| Header a 1024 / 1280 / 1440px com o link novo | 71px, sem quebra de linha |
| 88 cards no DOM a 390px | ok |

Conferido em 2026-11-10, na produção, com Chrome headless (`prefers-color-scheme` emulado e
`availableHoverTypes` forçado, porque headless reporta `hover: none` e a regra de toque esconde o
tooltip):

| O quê | Resultado |
|---|---|
| `/apis` claro e escuro, 1440px · `/docs` claro e escuro | selo e tooltip legíveis nos quatro |
| `/apis` a 390px | sem overflow; tooltip oculto por `@media (hover: none)` |
| Contraste do tooltip no escuro | 🔴 **defeito achado e corrigido**: `color: #ffffff` fixo com `background: var(--od-ink)` — no escuro o token vira o texto CLARO e a bolha ficava branca com letra branca. Par invertido (`--od-ink` / `--od-paper`) |
| Cartões com selo | `/apis` 76 de 252 · `/docs` 13 de 26 |
| `cnd-estadual-mg`, `certidao-inteiro-teor`, `visualizacao-matricula` | sem selo (caminho nosso) |
| `cnd-estadual-pa` | com selo (revenda) |

⚠️ **Armadilha de ambiente encontrada no caminho:** renderizar a view por `artisan tinker` compila o
Blade como **root** dentro do container, e o `www-data` não consegue reescrever o arquivo depois —
a página passa a dar **500 `Permission denied`** enquanto o `tinker` continua devolvendo 200. O
sintoma acusa o código e o defeito é de dono de arquivo. Conferir com
`find storage/framework/views -user root` e apagar os compilados órfãos.

## Decisões

| Data | Decisão | Por quê |
|---|---|---|
| 2026-08-21 | Caminho `/apis` | `/api/*` é de `routes/api.php`; colisão futura garantida |
| 2026-08-21 | Deriva de `CatalogoFontesAvulsas`, não de tabela própria | Contagem de vitrine tem que derivar do gate de venda (Fase 7) |
| 2026-08-21 | Comportamento por `instanceof`, não por lista | Fonte nova nasce documentada sem declaração extra |
| 2026-08-21 | Aviso de estágio acima da lista, nenhuma fonte "integrável" | A API não existe; anunciar porta que não abre é o defeito da Fase 7 |
| 2026-08-21 | `site` novo em vez de reusar `referencia_url` | 12 marcas apontam para licença de logo no Wikimedia |
| 2026-08-21 | Página pública, sem redirect de logado | Referência técnica, como `/consulta` |
| 2026-11-10 | Selo de fornecedor externo + tooltip, igual ao que a Direct Data publica | Procedência muda a decisão de integrar; o integrador tem direito de saber de quem é o SLA |
| 2026-11-10 | Selo lê o caminho efetivo (`CaminhoDiretoResolver`), não o `provider()` declarado | O declarado é o pior caminho: errava as duas do RI Digital e a CND estadual de MG |
| 2026-11-10 | `minhareceita` leva selo, com rótulo próprio ("Base pública aberta") | A base é aberta e grátis, mas quem responde é terceiro — "integração própria" ali seria falso |
| 2026-11-10 | Tooltip só no hover; a frase inteira em texto na página da fonte | Toque não tem hover, e o selo não pode ser o único lugar onde a informação está |

## Log

- 2026-11-11 — [x] Selo de procedência movido para o canto do rodapé (à direita) nos dois
  catálogos, com acabamento branco de borda fina. Duas posições foram descartadas por medição: na
  linha do órgão cortava o nome da consulta; dentro do rodapé do portal quebrava a linha em duas.

- 2026-11-10 — [x] Endpoint do cartão do portal em uma linha só: o prefixo encolhe com reticências
  e o slug fica inteiro (`.api-ref-endpoint__inicio` / `__fim`), com o caminho completo no tooltip.
  Antes, `overflow-wrap: anywhere` partia o caminho no meio em 13 cartões a 1440px e 16 a 390px.

- 2026-11-10 — [x] Procedência publicada: selo **Fornecedor externo** com tooltip no cartão de
  `/apis` e no do portal da API, tooltip com o nome completo da consulta e a frase em texto na ficha
  da fonte. Classificação única em `App\Support\ProcedenciaFonte`, lendo o caminho efetivo pelo
  `CaminhoDiretoResolver` (três cartões estavam errados pelo `provider()` declarado). Claro/escuro e
  desktop/celular conferidos em headless; corrigido o tooltip invisível no tema escuro.

- 2026-10-14 — [x] Atalho Criar token no hero público e destino direto na documentação API; visitante segue para login. Chromium desktop/celular claro/escuro, foco e hover aprovados, sem emitir credenciais.

- **2026-08-21** — Tela criada e no ar: `/apis` e `/apis/{chave}`, serviço, views, CSS `od-api*`,
  `site` nas 36 marcas de órgão, link no header (desktop + mobile) e no rodapé. Conferida a 1440px
  e 390px. Nenhuma rota de API de consulta foi criada — a página documenta o que existe hoje e diz
  na cara que a integração está em construção.
