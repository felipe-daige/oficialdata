---
status: em-andamento
atualizado: 2026-10-14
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

## Log

- 2026-10-14 — [x] Atalho Criar token no hero público e destino direto na documentação API; visitante segue para login. Chromium desktop/celular claro/escuro, foco e hover aprovados, sem emitir credenciais.

- **2026-08-21** — Tela criada e no ar: `/apis` e `/apis/{chave}`, serviço, views, CSS `od-api*`,
  `site` nas 36 marcas de órgão, link no header (desktop + mobile) e no rodapé. Conferida a 1440px
  e 390px. Nenhuma rota de API de consulta foi criada — a página documenta o que existe hoje e diz
  na cara que a integração está em construção.
