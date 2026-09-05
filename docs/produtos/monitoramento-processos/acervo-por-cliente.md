---
status: concluido
atualizado: 2026-08-18
owner: OficialData
tags: [produtos, monitoramento-processos, acervo-por-cliente]
---

# Acervo em tela própria + leitura por cliente

> **Status:** entregue 2026-08-01
> **Telas:** `/app/processos` (painel) · `/app/processos/acervo` (acervo)
> **Spec-mãe:** [`README.md`](README.md) · relacionada: [`busca-por-documento.md`](busca-por-documento.md)

## Hierarquia visual do grupo — 2026-08-18

O agrupamento estava correto e ilegível: cabeçalho do cliente e processos dele eram **os dois
brancos, na mesma margem esquerda e no mesmo corpo de texto**. Com um grupo aberto, a linha
seguinte podia ser mais um processo daquele cliente ou já o próximo cliente — e nada na tela
dizia qual. A seta que anunciava "isto abre" era um `▸` de 11px em `text-gray-400`.

- [x] **O grupo virou bloco.** Cabeçalho e corpo compartilham o cinza `#f3f4f6`; dentro do corpo
  cada processo é um **cartão branco** (`border border-gray-200 rounded`), recuado, com um
  **trilho vertical** ligando os cartões ao cabeçalho. Branco passou a significar "processo".
- [x] **Fronteira entre grupos** explícita: `border-top` `#d1d5db` entre um grupo e o próximo
  (`divide-gray-300` não existe no CSS compilado — cor inline).
- [x] **Cabeçalho legível:** seta em SVG de 14px num alvo de 20px (rotaciona 90° ao abrir),
  **iniciais** da parte em bloco de 34px como âncora de varredura, nome em `text-base font-bold`
  (era `text-sm`), documento **formatado** (`App\Support\Cnpj|Cpf::formatar`) em `text-xs`.
- [x] **Cabeçalho de 3 linhas para 2:** "N processos ainda não monitorados" saiu do parágrafo
  próprio e entrou na linha do documento.
- [x] **Fim do grupo dito em palavras:** rodapé "Fim dos N processos de {parte}" + link
  "Abrir só esta parte" (`?alvo=`) — com 25 cartões abertos, a borda inferior sozinha chega longe
  demais do nome para significar alguma coisa.
- [x] A oferta de páginas restantes ganhou o mesmo cinza do cabeçalho: ela é do **cliente**, e em
  branco flutuava entre o cabeçalho e o primeiro processo.

- [x] **A lista plana recebeu o mesmo cartão** (`/app/processos/acervo?modo=lista` e o bloco
  "Em monitoramento" do painel, que compartilham o partial). Uma linha do acervo carrega prazo,
  badges, título, contexto e rodapé de movimentação — o filete `divide-gray-200` de 1px não dizia
  onde uma acabava, e o rodapé âmbar de um processo parecia cabeçalho do seguinte. Agora a lista é
  uma bandeja cinza `#f3f4f6` com um cartão branco por processo, nas duas densidades.

**Contrato novo com o JS:** o corpo do grupo tem um `[data-grupo-slot]` — `ligarGruposClientes`
preenche o SLOT, não o corpo. Um `innerHTML` no pai varreria o rodapé de fechamento, que só o
servidor sabe montar (nome e contagem do grupo não viajam no partial da lista).

Suíte `tests/Feature/Monitoramento`: **600 passando (2997 asserções)**.

## Correção 2026-08-04 — nome de pessoa física

- [x] Centralizar em `Cliente::nomeExibicao()` a identidade exibida: PF usa `nome`; PJ usa
  `razao_social`, com fallback seguro para cadastros incompletos.
- [x] Usar o nome canônico tanto no agrupamento por cliente quanto na coluna `Parte` da lista.
- [x] Cobrir cliente PF com `nome` preenchido e `razao_social` nula nos dois modos do acervo.
- [x] Executar o teste focado do acervo no container: **19 testes / 75 asserções**.

Antes da correção, processos com `cliente_id` válido apareciam como `Sem vínculo` quando o cliente
era PF: o agrupador e a linha carregavam somente `razao_social`, campo que corretamente fica vazio
nesse tipo de cadastro. O vínculo nunca esteve ausente; apenas o nome era resolvido pelo campo
errado.

## Problema

`/app/processos` respondia duas perguntas na mesma tela e não respondia bem nenhuma:

1. **"como está minha carteira e quanto ela custa"** — resumo, faixa de preço, saldo;
2. **"onde está o processo do cliente X"** — a listagem, com filtros e paginação.

A segunda é longa por natureza. Empilhada abaixo da primeira, ela empurrava resumo, próxima faixa
e as duas portas de entrada (colar CNJ / buscar por documento) para fora da primeira tela — que é
exatamente onde a decisão de gastar acontece.

E o próprio acervo estava **jogado**: cada linha era uma pilha de parágrafos soltos — número,
badges, classe, e uma frase única com foro, parte e contagem separados por `·`. Tudo com o mesmo
peso visual, nada com rótulo, e nenhuma coluna alinhada entre uma linha e a seguinte.

Por fim, o acervo só sabia listar **processo**. Advogado não pensa o próprio trabalho por número de
processo — pensa por cliente ("o que está acontecendo com a Acme"). Uma lista plana de 130 números
CNJ nunca respondeu isso.

## O que foi feito

### 1. O acervo virou tela

| Rota | Papel |
|---|---|
| `GET /app/processos` | painel: carteira, custo, saldo, faixa, portas de entrada |
| `GET /app/processos/acervo` | acervo: filtros + listagem (2 modos) + paginação + ação em lote |
| `GET /app/processos/grupo` | os processos de UMA parte, em HTML, para o grupo expandir |

O painel **não lista processo nenhum** — se listasse, as duas telas responderiam à mesma pergunta e
a separação não teria feito nada. Na sidebar `Processos` virou grupo (`Painel · Acervo · Tribunais
atendidos`); a aterrissagem da busca por documento passou a ser `/app/processos/acervo?alvo=…`,
porque o que o usuário acabou de comprar é uma relação de processos.

### 2. A linha do acervo ganhou estrutura

Três zonas com papéis distintos, em vez de parágrafos empilhados:

```
☐  1001234-55.2024.8.26.0100  [MONITORADO] [3 NOVAS]        [Parar de monitorar]   ← cabeçalho
   Execução Fiscal · ICMS                                                          ← título
   ┌──────────┬─────────────┬────────────┬───────────────┬──────────────────┐
   │ TRIBUNAL │ FORO / VARA │ PARTE      │ MOVIMENTAÇÕES │ VERIFICADO EM    │      ← dados
   │ 8.26     │ Foro de …   │ ACME LTDA  │ 12            │ 31/07/2026 14:20 │
   └──────────┴─────────────┴────────────┴───────────────┴──────────────────┘
   ── ÚLTIMA MOVIMENTAÇÃO ──────────────────────────────────────────────────────   ← rodapé
   12/07 [Andamento] Juntada de petição…
```

A faixa de dados é a tabela descritiva do DANFE: **rótulo em cima do valor**, ausência vira `—`
(buraco marcado preserva o alinhamento entre linhas e diz que o dado não veio, não que não existe),
e todas as linhas do acervo alinham na mesma grade. `Verificado em` é dado novo — num produto de
prazo, "quando foi a última vez que olhamos" vale mais que metade do resto.

O rodapé da última movimentação ganhou rótulo: sem ele o texto parecia uma segunda descrição do
processo.

### 3. Alternador `Por cliente` / `Lista`

**A visão por cliente é o DEFAULT desde 2026-08-03.** Uma lista plana de números CNJ não diz de quem
é nada, e o acervo de um escritório mistura dezenas de clientes: quem chega com um número na mão usa
a **busca**, que é caminho direto; quem chega sem nada pensa em nome. `?modo=lista` volta à lista
plana — o parâmetro que viaja na URL é o **não-default**, senão toda URL do acervo nasceria suja.

`$alvo` (recorte por parte) força a lista plana independente do modo pedido: ali já existe UM grupo
só, e agrupar de novo devolveria uma árvore de um galho. O botão "Ver por cliente" saiu do painel —
virou o mesmo destino de "Abrir o acervo".

```
┌ ACERVO   [Por cliente][Lista]                                    14 partes ┐
│ ▸ ACME COMERCIO LTDA          [2 NOVAS] [5 monitorados] [8 processos]      │
│   12.345.678/0001-90                                                        │
│   3 processos ainda não monitorados                                         │
│   ⚠ O tribunal indicou 3 página(s) … [Buscar 3 página(s) — R$ 1,50]        │
│ ▸ Sem vínculo                                          [4 processos]        │
└────────────────────────────────────────────────────────────────────────────┘
```

A linha fechada responde sem abrir: quantos processos, quantos já pagos, quantas movimentações ele
ainda não viu, e **quantos ficaram fora do monitoramento** (sem essa linha, um grupo com 8
processos e 2 monitorados parece resolvido).

## Decisões que não são óbvias

### A identidade do grupo é a mesma chave do recorte `?alvo=`

`participante` vence `cliente` — a mesma precedência que a linha do processo já usava para exibir a
parte. Divergir aqui faria o link do grupo devolver um conjunto **diferente do que o próprio grupo
contou**.

Processo sem vínculo é a **ausência** de parte, não uma parte de id vazio: ele tem sentinela
própria (`grupo=sem-vinculo`), porque alvo em branco no endpoint devolveria o acervo INTEIRO
achando que o recorte não se aplicava. `-id` no `coalesce` dá a cada processo avulso um grupo
próprio na contagem de "partes com novidade" — somá-los faria 30 processos soltos aparecerem como
um cliente só.

### A paginação é de PARTES, não de processos

Paginar processos e agrupar depois cortaria um cliente ao meio entre a página 1 e a 2, e o total do
grupo mentiria. Na visão agrupada o rodapé diz `N parte(s) · M processo(s)` — dizer "132 processos"
ao lado de 14 linhas faria o usuário achar que a tela perdeu 118.

### Abrir um grupo NUNCA custa dinheiro

`/app/processos/grupo` é leitura de banco pura, como `statusBusca`. Quem cobra é o botão de páginas
restantes, que tem modal de confirmação próprio. A carga é sob demanda (uma requisição por grupo,
só na primeira abertura) porque renderizar os processos de 25 clientes de saída seria trazer o
acervo inteiro para mostrar 25 linhas.

Os filtros da tela **viajam para dentro do grupo**. Sem isso o grupo abriria um conjunto diferente
do que o badge contou, e o usuário veria 8 processos numa linha que diz 3.

### O recorte por parte desliga o agrupamento

`?alvo=cliente:5` já É um grupo só — agrupar de novo devolveria uma árvore de um galho.

### A oferta de páginas restantes é a mesma compra do detalhe da consulta

Isto fecha o **pendente** declarado em [`busca-por-documento.md`](busca-por-documento.md): o dado
`tem_mais_paginas` chegava ao frontend, mas a tela não o exibia — e carteira com mais de 25
processos no mesmo tribunal é justamente a que mais vale.

O caminho é o de sempre (`ExpansaoPaginasService` → `POST /app/consulta/resultado/{id}/paginas/{fonte}`),
com o modal de confirmação mostrando a conta fechada. Para não haver duas cópias da conta que o
usuário confere antes de aceitar um débito, o motor e a caixa de oferta viraram partials
compartilhados:

- `autenticado/consulta/partials/_expansao-paginas.blade.php` — funções globais + modal (`@once`);
- `autenticado/consulta/partials/_expansao-paginas-oferta.blade.php` — a caixa âmbar com o seletor
  de quantidade (`$expIntro` deixa cada tela escrever a própria frase).

`detalhe-blocos.blade.php` passou a consumir os dois.

A leitura de "há mais páginas?" sai do resultado **já persistido** — a pergunta "veio tudo?" não
pode custar dinheiro —, é escopada pelo `user_id` do **lote** (não pelo `cliente_id` solto da
linha), e uma expansão em andamento troca a oferta por um aviso, para não virar segundo débito pelo
mesmo trabalho.

### A barra de lote deduz a parte da SELEÇÃO

Na visão por cliente a seleção pode cruzar grupos. Quando não há recorte `?alvo=`, o vínculo sai dos
próprios checkboxes (`data-parte-tipo` / `data-parte-id`); seleção **mista** ou com processo sem
vínculo manda `null`. Mandar o cliente do primeiro marcado vincularia os outros à parte errada — e
vínculo errado num produto de prazo faz o aviso chegar ao advogado errado. O servidor só preenche
vínculo vazio (`??=`), então `null` nunca desfaz o que já existe.

## Arquivos

| Arquivo | Papel |
|---|---|
| `app/Services/Monitoramento/AcervoAgrupado.php` | agregação por parte + oferta de páginas do grupo |
| `app/Http/Controllers/Dashboard/ProcessosController.php` | `index` (painel), `acervo`, `grupo`, `listagemFiltrada` |
| `resources/views/autenticado/processos/acervo.blade.php` | a tela nova |
| `.../processos/_linha-processo.blade.php` | a linha reestruturada |
| `.../processos/_lista-processos.blade.php` | as linhas (lista plana **e** grupo expandido) |
| `.../processos/_grupos-clientes.blade.php` | uma linha por parte |
| `.../processos/_modais.blade.php` | os dois modais, compartilhados por painel e acervo |
| `public/js/processos.js` | `ligarGruposClientes` + `alvoDaSelecao` |

## Testes

`tests/Feature/Monitoramento/AcervoPorClienteTest.php` — 19 casos: painel não lista processo, dados
rotulados na linha, agrupamento com os três contadores (ruído e movimentação já vista **não** contam
como novidade), precedência participante > cliente, grupo sem vínculo, escopo do dono no
agrupamento, filtro valendo para badge e conteúdo do grupo, recorte desligando o agrupamento,
endpoint do grupo (feliz, alvo ausente, alvo alheio, sem vínculo, busca viajando junto), nome de PF
sem razão social e a oferta de páginas (aparece, some quando a relação está completa, não vaza
entre contas).

`ProcessosTelaTest` e `BuscaPorDocumentoTest` tiveram as asserções de **listagem** reapontadas para
`/app/processos/acervo`; as de modal seguem no painel, que também os renderiza.

Suíte `tests/Feature/Monitoramento` + `tests/Feature/Consultas`: **438 passando (2423 asserções)**.

## Pendente

- Validação manual com a massa real (escritório com dezenas de partes) — sobretudo o custo da
  agregação com muitos grupos e a oferta de páginas em alvo com relação longa.
- ~~Verificação de interface: screenshots dos dois modos e do grupo aberto.~~ Feita em
  2026-08-18 (render headless da massa real, 82 processos em 5 partes) — foi ela que expôs o
  branco-sobre-branco corrigido acima.
