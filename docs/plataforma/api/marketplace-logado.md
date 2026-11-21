---
status: em-andamento
atualizado: 2026-10-20
owner: OficialData
tags: [api, marketplace, documentacao, area-logada, onr, pesquisa-previa, rpa, catalogo]
---

# Marketplace das APIs próprias — `/app/apis`

> Área logada. Lista as APIs que são **nossas ponta a ponta** e serve a documentação de cada uma.
>
> **2026-08-29: são 14.** O catálogo saiu de uma spec para quatorze — as duas certidões do TJMG, as
> duas CNDs diretas (SEFAZ-MG e prefeitura), as três ambientais (CETESB licenciamento, áreas
> contaminadas e SIAM-MG), a participação societária do dump da RFB e as cinco investigativas da
> ponte de Telegram, além da Pesquisa Prévia que já existia. **Treze são CARD, não endpoint.**
>
> **Consome:** [`../rpa/contrato-fonte-comercial.md`](../rpa/contrato-fonte-comercial.md) (o que uma
> fonte declara para ser vendável) · [`catalogo-publico.md`](catalogo-publico.md) (a vitrine pública
> `/apis`, que é outra coisa).

## Contexto

### Por que existe, e por que antes do endpoint

A tela nasce **antes** da API de propósito. O contrato documentado **é a especificação contra a qual
a API vai ser construída**; escrever a doc depois é exatamente como ela passa a divergir do código —
foi o motivo de descartar L5-Swagger no
[`padrao-de-implementacao.md`](padrao-de-implementacao.md).

Publicar treze cards antes dos treze endpoints é a mesma aposta, agora deliberada: o card é
**prospecção**. Ele mede que integração o cliente pede antes de existir obra, e o que ele mostra já
é o contrato — quando o endpoint abrir, nada acima muda.

### 🔴 Card publicado ≠ endpoint no ar

As rotas de consulta são geradas **uma por slug, a partir do catálogo** (`routes/api_publica.php`).
Isso significa que o catálogo **é o roteador** — e, até 2026-08-29, registrar uma spec para publicar
um card ligava junto `POST /v1/consultas/{slug}`, que **cobra**.

A separação é `EspecificacaoApi::integravel()`, que nasce `false` em `EspecificacaoApiBase`:

| Eixo | Método | O que responde |
|---|---|---|
| Publicação | `estado()` | o que o CARD promete ao comprador (`em-construcao` / `beta` / `disponivel`) |
| Roteamento | `integravel()` | se existe endpoint atendendo o slug HOJE |

Duas trancas, pelo mesmo motivo das duas travas de protocolo do ONR e do TJMG: `routes/api_publica.php`
não gera rota para spec não integrável, e o controller confere de novo — rota cacheada por
`route:cache` sobrevive a um deploy que mude o estado da spec, e a segunda tranca fecha essa janela.

### Marketplace ≠ catálogo público

| | `/apis` (público) | `/app/apis` (logado) |
|---|---|---|
| Quem vê | qualquer um | cliente logado |
| O que lista | as 88 consultas do catálogo, revendidas inclusive | só o que é **nosso** ponta a ponta |
| Para que serve | vitrine e prospecção | documentação de integração |
| Contagens atuais | derivadas do catálogo público | derivadas das specs, separadas por `integravel()` |

🔴 **Revendida não entra no marketplace.** 83 das 93 fontes são InfoSimples por baixo. Expor aquilo
como "nossa API" é vender intermediação no contrato de outro — o cliente compara e vai direto na
origem. A tela dizia isso no bloco "Por que só uma", que é renderizado apenas com 3 cards ou menos
(`@if ($total <= 3)`) — com 14 ele some sozinho, como o autor previu: explicação de escassez ao lado
de quatorze cartões vira contradição. O mesmo vale para os limiares da toolbar, que a 14 já ligam a
busca (`>= 6`) e o filtro por órgão (`>= 3 órgãos`), e mantêm os chips de estado desligados enquanto
todas as specs compartilham o mesmo `estado()`.

## Estado atual

### Exemplos automáticos — 16/10/2026

- [x] Painel das APIs abertas oferece **Node.js**, **PHP/Laravel** e **Resposta**. O código usa
  o ID interno do ERP para gerar/guardar a chave automaticamente, preserva pedidos após timeout
  e passa a GET pelo protocolo. Render compartilhado no host público e na área logada.
- [x] Guia/CNDT/Postman explicam a proteção sem exigir cópia de UUID. Contrato do header e cobrança
  preservados; detalhes e limites de persistência no [README](README.md#integração-com-chave-automática--16102026).

### Acesso ao token e preços — atualizado em 16/10/2026

- [x] APIs abertas: Pesquisa Prévia, Visualização de Matrícula, Processos TJGO e as duas do CAR (`car-imovel`, `car-demonstrativo`, 2026-10-20, R$ 2,99). Inteiro Teor e CNDT são restritos a admin e aparecem Em breve para clientes. Disponibilidade vem de `integravel()` e `CatalogoApisProprias::abertaPara()`; rota existente não comprova liberação pública. Preço publicado deriva da spec e da conta.
- [x] Doc de API com **um preço só** (jurisdição `BR`: CAR, CNDT, TJGO) mostra "Preço · por consulta", sem "a partir de… varia por UF" nem a grade de dispersão e o texto de emolumento, que são do repasse de cartório (2026-10-20). Conferido em claro/escuro × desktop/celular na doc pública.

- [x] Cabeçalho destaca **Criar token** para responsável liberado sem credencial ativa e **Gerenciar tokens** quando já existe. `/app/apis/tokens` usa `data-link`, sem emissão automática; membros são orientados a pedir ao responsável, e liberação pendente leva ao suporte.
- [x] Acesso exige somente liberação manual (`AcessoApi`), sem plano ou depósito mínimo; piloto conserva apenas sua taxa ONR. Cota ordinária vale também na API; dentro dela cartório cobra emolumento + taxa do degrau do plano (2026-10-27). Parte nossa, quando cobrada, tem piso de R$ 0,30, preservando sensíveis/acordos. Limites vêm de `api.rate_limit` e `api.em_voo`; orçamento/acompanhamento não cobram. Token novo chama todas as APIs abertas (`consultas:todas`), preservando tokens antigos por fonte.
- [x] Preços da conta responsável, inclusive para membros. Matrícula/inteiro teor mostram **a partir de** mesmo com uma referência nacional; Pesquisa Prévia mantém preço por UF. Grupos disponíveis/em preparação vêm de `integravel()`.
- [x] Testes de acesso, depósito, piloto e membros e revisão Chromium desktop/celular claro/escuro, foco/hover, filtros, tema e SPA/Voltar aprovados. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/apis-marketplace-20261014/`; prévias autenticadas de leitura, sem criar token ou consulta paga.

| Camada | Artefato |
|---|---|
| Rotas | `routes/web.php` — `GET /app/apis` (`app.apis.index`) e `GET /app/apis/{slug}` (`app.apis.doc`) |
| Controller | `app/Http/Controllers/Dashboard/ApiMarketplaceController.php` |
| Interface | `app/Services/Api/Contracts/EspecificacaoApi.php` |
| Base das specs | `app/Services/Api/EspecificacaoApiBase.php` (`versao`, `metodo`, `caminho`, `orgao`, `precos`, `limites`, `notaSensivel`) |
| Spec da ONR | `app/Services/Api/EspecificacaoPesquisaPreviaBens.php` |
| Specs novas (13) | `app/Services/Api/Especificacao{CertidaoTjmgCivel,CertidaoTjmgCriminal,CndEstadualDiretaMg,CndMunicipalDireta,CetesbLicenciamento,CetesbAreasContaminadas,SiamProcessos,ParticipacaoSocietaria,InvestigativaCpf,BuscaCpfPorNome,TitularTelefone,TitularEmail,ConfirmacaoVeicular}.php` |
| Bases intermediárias | `EspecificacaoCertidaoTjmg.php` (as duas naturezas) e `EspecificacaoSkynetBase.php` (as cinco da ponte) |
| Registro | `app/Services/Api/CatalogoApisProprias.php` |
| Testes | `tests/Feature/Api/CatalogoApisPropriasTest.php` (7 casos, 248 asserções) |
| Formatador | `app/Support/TextoDoc.php` (`formatar()` e `temAlerta()`) |
| Views | `resources/views/autenticado/apis/{index,doc}.blade.php` |
| Marca da fonte | `public/images/orgaos/onr.svg` + `config/orgaos.php` (`marcas.onr`) |
| Sidebar | item **APIs** em CONSULTAS, com selo `Breve` |

### 🔴 A spec é a fonte única

Nenhum texto de contrato mora no Blade. Marketplace, página de doc e — quando existir — o OpenAPI
saem da `EspecificacaoApi`. A view só apresenta.

**API nova = uma classe implementando `EspecificacaoApi` + uma linha em
`CatalogoApisProprias::ESPECIFICACOES`.** Nada mais muda: nem view, nem controller, nem rota.

### O que a spec da ONR declara

Medido em 2026-08-21, tudo derivado de código ou config:

- **6 parâmetros** de entrada, incluindo `idempotency_key` **obrigatória** e `timeout` até 180 s
- **28 entradas** de resposta documentadas, com marcação de quais podem ser `null`. Na tela são
  **26 linhas em 3 blocos**: `imoveis[]` e `cobertura` são PREFIXO de outras entradas, então viram
  cabeçalho do bloco em vez de linha solta (ver §A tabela de campos é agrupada)
- **9 notas** de "antes de começar", em três níveis (`critico`/`atencao`/`info`)
- **Preço por UF** vindo de `precoPara()` — o **mesmo método que a venda usa**, nunca uma tabela
  paralela; 26 UFs vendáveis, MA fora. **Os valores dependem do tier de assinatura de quem
  olha** — ver a seção abaixo; não há número de preço fixado neste doc de propósito
- **Cobertura** de `config('rpa.onr.cobertura_por_uf')`: 27 UFs, 3.567 cartórios, 85 indisponíveis,
  medida em 19/08/2026
- **Limites**: p50 de 72 s (lote 351), p95 **não medido**, teto de ~50 pedidos/hora, timeout 180 s

🔴 **`latencia_p95_s` é `null` e a tela escreve "não medido".** Um p95 chutado vira SLA que ninguém
verificou. Onde não medimos, dizemos que não medimos.

### 🔴 Preço é por TIER de quem está olhando

Em 2026-08-21, no mesmo dia, `2704c333` trocou a margem fixa do ONR por **margem por tier de
assinatura** (`MargemOnrResolver`: Corporativo 5% · Escritório 10% · Equipe 15% · demais 25%).

Isso quebrou uma premissa da tela sem quebrar nada visivelmente: `precos()` era chamado **sem
contexto**, e `MargemOnrResolver::paraAlvo` sem `user_id` devolve `PADRAO_PCT` — 25%, o tier mais
caro. Ou seja: um cliente Corporativo abria a documentação da própria conta e via o preço do plano
mais caro.

Conservador do lado certo (nunca subvende), mas errado numa página da **área logada**, onde se sabe
exatamente quem está olhando. Corrigido:

- `EspecificacaoApi::precos(array $contexto = [])` passou a receber contexto;
- o controller injeta `['user_id' => Auth::id()]` nas duas telas;
- as views usam o preço vindo do controller e **nunca** recalculam sem contexto;
- a tela declara "estes são os preços da sua conta", senão quem troca de plano acha que a doc
  estava errada.

Medido depois do ajuste: sem contexto SP = R$ 10,00 e RJ = R$ 153,00; para um usuário de margem 5%,
SP = R$ 8,00 e RJ = R$ 129,00.

**A lição vale para toda spec futura:** número de preço escrito em texto vira mentira no dia em que
a regra de preço muda. O título da nota "Uma UF por pedido, e o preço varia N×" passou a **derivar**
de `precos()` — ele dizia "16×" e teria continuado dizendo, com a tabela certa logo abaixo
contradizendo.

### As nove notas são o diferencial

Cada uma saiu de um incidente com valor em reais, e nenhuma existe na doc de concorrente:

| Nota | Nível | O que evita |
|---|---|---|
| Repetir custa dinheiro de verdade | crítico | retry automático de cliente pagando o emolumento duas vezes |
| Uma UF por pedido, e o preço varia 16× | crítico | varredura nacional disparada sem orçar |
| Negativa provisória não é "nada consta" | crítico | laudo de ausência sobre busca que a origem não fechou |
| Confira quem foi pesquisado | atenção | busca inteira invalidada por nome/documento divergente |
| Matrícula nula não é ausência de imóvel | atenção | ler "matrícula não informada" como "não achou" |
| Finalidade é declaração legal | atenção | declaração falsa em nome do cliente ao marcar `3` |
| Resultado é indício, não titularidade | info | vender indício como confirmação de propriedade |
| Alcance temporal | info | esperar registro anterior a 01/01/1976 |
| Comprovante nos dois desfechos | info | — |

### `TextoDoc` — por que existe

As specs são escritas no dialeto dos docblocks do projeto: crase para identificador, 🔴 para "isto
custa dinheiro". Cru na tela isso quebra de dois jeitos, ambos medidos em 2026-08-21:

1. a crase aparece literalmente e `idempotency_key` vira ruído;
2. **🔴 cai fora da fonte da área logada e renderiza como tofu (□).**

`TextoDoc::formatar()` escapa o HTML primeiro, converte crase em `<code>` e transforma o 🔴 inicial
num selo "Atenção:". Escapar antes de injetar marcação não é zelo: é o que evita injeção no dia em
que uma spec for gerada a partir de dado externo.

### A tabela de campos é agrupada (2026-08-21)

`camposResposta()` continua **plano** — é o contrato, e o docblock dele diz por quê. Quem monta a
árvore é a view: um caminho que é PREFIXO de outros (`imoveis[]`, `cobertura`) vira **cabeçalho de
bloco**, o resto vira linha dentro dele. Agrupar não acrescenta verdade nenhuma; só deixa de
esconder a que já estava escrita no `caminho`.

O que a seção ganhou junto:

| Peça | Por que existe |
|---|---|
| Prefixo em cinza, folha em negrito (`cobertura.` + **`leitura_parcial`**) | 26 linhas repetindo o prefixo inteiro em peso igual — o olho lia o mesmo texto 7 vezes antes de chegar ao nome |
| Linha tingida de âmbar onde a descrição abre com 🔴 | são os campos que custam dinheiro se lidos errado, e o "Atenção:" no meio do parágrafo não se enxerga rolando |
| `null` como chip na coluna de tipo | era subtexto cinza de 10px; é informação de contrato, não nota de rodapé |
| Âncora por campo (`#campo-cobertura-leitura-parcial`) + botão *copiar* | dá para mandar o link de UM campo para o integrador |
| Filtro client-side com contagem | a página tem ~15.000px; achar `leitura_parcial` era rolagem |
| Contagem por bloco no cabeçalho | 13 · 6 · 7 |

🔴 **O marcador 🔴 tem um dono só.** Quem decide se um texto é alerta é `TextoDoc::temAlerta()`, não
um `str_starts_with` repetido no Blade — senão o dia em que o marcador mudar a tela para de destacar
sem ninguém perceber. Pelo mesmo motivo o contador do filtro conta **linhas** (26) e não entradas da
spec (28): os dois cabeçalhos de bloco não são linha, e somá-los fazia o número do título discordar
do badge assim que alguém digitasse e apagasse.

⚠️ **Esconder linha usa `style.display`, nunca o atributo `hidden`.** O `[hidden]` do preflight do
Tailwind v4 vem dentro de `:where()` (especificidade 0) e qualquer utilitário o vence.

### A marca do ONR é vetorial (2026-08-21)

O `images/orgaos/onr.png` era o **favicon de 32×32** do site do ONR. No slot de 48px do hero ele
subia 1,5× e chegava borrado. Hoje é `onr.svg`: o símbolo do lockup oficial
(`onr.org.br/…/2021/07/Logo_branco.svg`) recolorido para o navy da marca — `#0B1C48`, amostrado do
ícone de 270px deles.

- É o **símbolo**, não o lockup. O slot é quadrado em todas as superfícies (card do marketplace,
  hero da doc), e um lockup de 4:1 encolheria a ~12px de altura ali dentro. O nome do órgão já vem
  escrito ao lado.
- O `viewBox` é o retângulo dos quatro círculos centrado num quadrado — sem isso o `object-contain`
  do slot deixa o símbolo colado no topo.
- `referencia_url` de `marcas.onr` aponta para o **arquivo**, não para a home: o campo é
  procedência de licenciamento, não site do órgão (é o que o cabeçalho do `config/orgaos.php` já
  mandava, e a entrada do ONR era uma das que repetiam a home nos dois campos).

## Fluxos

1. `/app/apis` — aviso de estágio acima de tudo, três contadores, um card por API, e o bloco
   "Por que só uma" explicando a ausência das outras 87 (some acima de 3 cards). O card leva `data-link`: sem ele a sidebar
   entrava pelo SPA e o card saía por recarga inteira.
2. `/app/apis/{slug}` — índice, visão geral com selo de estado e barra de endpoint copiável, notas,
   requisição com `curl`, resposta com JSON real, tabela de campos agrupada e filtrável, códigos de
   erro com estorno, preço por UF, limites, versionamento.
3. O índice tem **duas formas, mesma lista**: coluna fixa (`lg:sticky`, `top: 72px` — a topbar é
   `sticky top-0` com 56px) no desktop e **faixa rolável de chips** no celular, onde empilhado ele
   media ~600px e engolia a primeira tela antes do título da API. A seção em leitura se marca
   sozinha (`IntersectionObserver`).
4. Slug desconhecido é **404**. Não existe "quase publicada".

## Gaps

- 🔴 **A API não existe.** Sem endpoint, sem token, sem rate limit, sem cobrança por chamada. A tela
  documenta o contrato; construí-lo é a frente seguinte.
- 🔴 **A `idempotency_key` documentada não é a implementada.** A doc a descreve como parâmetro do CLIENTE (que é o correto para API); hoje `PesquisaPreviaPedido::chaveIdempotencia` a deriva no servidor a partir de `(user, documento, uf, referência)`, sem componente de tempo — o que **impede repesquisa legítima do mesmo alvo**. Resolução em [`padrao-de-implementacao.md`](padrao-de-implementacao.md) §3.2.
- **`latencia_p95_s` não medida** — nada mede duração de consulta hoje.
- **`site_receipts[]` está no exemplo mas o formato da URL não está fechado** (assinada? expira?).
- **Sem playground.** A InfoSimples tem; depende do endpoint existir.
- **Sem OpenAPI.** A spec já tem a forma para gerá-lo, mas o gerador não foi escrito.
- **Sem página de autenticação.** "Bearer SEU_TOKEN" aparece no exemplo e não há tela que emita um.

## Testes

Conferido em 2026-08-21, contra a produção, com sessão real:

| O quê | Resultado |
|---|---|
| `GET /app/apis` · `GET /app/apis/pesquisa-previa-bens` | 200 |
| Slug inexistente | 404 |
| Sem sessão | redireciona para `/login` |
| Overflow horizontal a 390px, nas duas telas | `scrollWidth == clientWidth` |
| Sidebar com o item novo, 1440px | sem quebra |
| Pint | PASS, 6 arquivos |

Reconferido em 2026-08-21 depois do redesenho, headless com sessão real:

| O quê | Resultado |
|---|---|
| `GET /app/apis` · doc · slug inexistente | 200 · 200 · 404 |
| Filtro de campos: vazio · `cobertura` · `cartorio` · `zzz` | 26 linhas/3 blocos · 7/1 · 3/2 · 0/0 com a linha "nenhum campo casa" |
| Contagem do badge acompanha o filtro e volta a 26 ao limpar | sim |
| Âncora `#campo-cobertura-leitura-parcial` existe no DOM | sim |
| Navegação SPA `/app/apis` → doc: filtro e índice religam | sim (`data-link` no card) |
| Overflow horizontal a 390px e 1440px | `scrollWidth == clientWidth` nos dois |
| Pint | PASS, 3 arquivos |

⚠️ Mesma armadilha do `/apis`: renderizar view por `artisan tinker` compila o Blade como **root** no
container e o `www-data` passa a dar **500 Permission denied** — enquanto o tinker segue devolvendo
200. Conferir com `find storage/framework/views -user root`.

## Decisões

| Data | Decisão | Por quê |
|---|---|---|
| 2026-08-21 | Tela antes do endpoint | O contrato documentado é a spec da construção; doc escrita depois diverge |
| 2026-08-21 | Só APIs próprias no marketplace | Revender contrato de terceiro por API não é produto |
| 2026-08-21 | `EspecificacaoApi` como fonte única | API nova = 1 classe + 1 linha; view não muda |
| 2026-08-21 | Preço vem de `precoPara()` | Tabela paralela divergiria, e o cliente veria na doc valor diferente da fatura |
| 2026-08-21 | `null` explícito para o que não foi medido | p95 chutado vira SLA não verificado |
| 2026-08-21 | `precos()` recebe contexto do comprador | Margem virou por tier; sem `user_id` a doc mostrava o tier mais caro a quem paga menos |
| 2026-08-21 | Item na seção CONSULTAS, selo `Breve` | É a mesma capacidade por outra porta; o selo declara o estado do produto, admin inclusive |
| 2026-08-21 | Tabela de campos agrupada por prefixo, na VIEW | A árvore já está no `caminho`; montá-la é apresentação, e mexer no contrato para isso seria mudar a spec por causa da tela |
| 2026-08-21 | `cobertura` ganhou linha própria na spec | `imoveis[]` tinha e ela não; o bloco que sustenta o laudo abria sem dizer o que era |
| 2026-08-21 | Nota é cartão branco com faixa de nível, não caixa tingida | Três notas críticas seguidas em vermelho sobre vermelho viram um muro; destaque some quando tudo é destaque |
| 2026-08-21 | Só a coluna ESTORNA é colorida | Vermelho ali é "esta falha fica com o seu dinheiro". Pintar RETENTA na mesma escala diria que `fatal` não retentar é ruim — é a decisão certa para defeito que não se cura sozinho |
| 2026-08-21 | Índice vira faixa de chips no celular | Empilhado media ~600px antes do título; nada é escondido, os nove destinos continuam ali deitados |
| 2026-08-21 | Marca do órgão em SVG | O PNG era o favicon 32×32 e subia 1,5× no hero |

## Log

- 2026-10-16 — Exemplos executáveis de backend substituem a chave manual no painel; geração, persistência e repetição verificadas sem rede. Webhook mantido em breve.

- 2026-10-14 — [x] Por orientação do Felipe, retirada da tarifa padrão do TJGO e das APIs em preparação da apresentação, documentação e PDF; somente os três serviços registrais publicam preço. Oito testes e revisão claro/escuro desktop/celular aprovados; cobrança não alterada.

- 2026-10-14 — [x] Acesso ao token destacado, preços e limites por conta, depósitos/piloto/membros e documentos desde; testes e Chromium desktop/celular claro/escuro com SPA/Voltar aprovados, sem consulta paga.

- **2026-09-01** — `EspecificacaoCndt` entra no catálogo (grupo "certidões: origem gratuita"),
  como CARD (`integravel()` = false — sem endpoint, sem cobrança). Passa no teste da revenda: o TST
  não tem API, então não há base URL para o cliente trocar. Os metadados (nome, órgão, jurisdição
  `['BR']`, latência p50 = 13 s medida) derivam de `CndtFonte::manifesto()` — fonte única. Exemplo
  de resposta = a fixture única `tests/Fixtures/Consultas/cndt-v1-exemplo.json` (smoke real, nº
  73893848/2026). Ver [`../rpa/cndt-tst.md`](../../provedores/tst/cndt-tst.md) §6.5.
- **2026-08-21** — Redesenho da página de doc. Campos agrupados em blocos (`data[]` · `imoveis[]` ·
  `cobertura`) com prefixo esmaecido, chip de `null`, linha em âmbar onde há alerta, âncora e
  *copiar* por campo, e filtro com contagem; `TextoDoc::temAlerta()` como dono único do marcador.
  Notas viraram cartão branco com faixa de nível. Hero ganhou selo de estado e barra de endpoint
  copiável. Índice virou coluna fixa no desktop e faixa de chips no celular, com a seção em leitura
  marcada por `IntersectionObserver`. Preço marca a UF mais barata e a mais cara. `cobertura` ganhou
  descrição própria na spec (27 → 28 entradas, 26 linhas). Marca do ONR migrada para
  `onr.svg`. `data-link` no card do marketplace.
- **2026-08-21** — Marketplace e documentação no ar. Interface `EspecificacaoApi`, spec da Pesquisa
  Prévia (6 parâmetros, 27 campos, 9 notas, 26 UFs de preço), registro, controller, duas views,
  `TextoDoc`, item de sidebar. Conferido a 1440px e 390px. **Nenhuma rota de API criada.**
- **2026-08-21 (depois)** — `2704c333` trocou a margem do ONR por tier de assinatura. `precos()` ganhou `$contexto`, o controller injeta `user_id`, as views deixaram de recalcular e a nota de dispersão passou a derivar da tabela em vez de trazer valor escrito à mão.

## Pedido de liberação pelo cliente (2026-11-12)

A tela dizia "Peça a liberação da sua conta" sem botão algum. Agora o dono pede em `POST /app/apis/acesso`
(botão da tela) ou pelo assistente (`pedir_acesso_api` → `POST /app/assistente/api/confirmar`); os dois passam por
`App\Services\Api\PedidoAcessoApi::registrar`, que grava `accounts.api_pedida_em`/`api_pedida_por` e despacha
`AvisarPedidoAcessoApiAdminJob` (WhatsApp de `trial.aviso_admin_whatsapp`). Um pedido por conta; a liberação segue
manual em `AdminAcaoService::definirAcessoApi`, e a ficha do usuário mostra "Pedido pelo cliente em …".
