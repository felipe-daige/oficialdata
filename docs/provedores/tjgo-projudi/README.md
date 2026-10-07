---
status: em-andamento
atualizado: 2026-09-22
owner: OficialData
tags: [provedor, tjgo, projudi, processos]
---

> **Memória do tribunal:** [TJGO](../tribunais/tjgo.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJGO — Projudi, consulta pública "Pública processual"

> 🟢 **NO AR desde 2026-09-22.** `PROJUDI_TJGO_HABILITADO=true`, mesmo preço da família
> Projudi/eproc (decisão do Felipe). Gaps abaixo continuam abertos — não são bloqueio de venda,
> são o que falta para a fonte ficar completa.

Contrato medido do IP de produção (residencial), 2026-09-22. Contraparte da [ficha
TJPR](../tjpr-scmpp/README.md) — mesmo software de origem (Projudi), instalação diferente: o TJGO
roda Projudi "de fábrica", não o fork SCMPP do TJPR, e nada do parser/provider de lá se reaproveita
além do contrato acima (`data[0].processos[]`).

## Achado (2026-09-22)

`docs/produtos/monitoramento-processos/mapa-sistemas-tribunais.md` classificava o TJGO como
"Projudi, o pior alvo": landing com formulário de LOGIN visível, e nenhum link de busca no HTML —
leitura de 2026-09-02. **Estava incompleta, não errada:** a landing (`projudi.tjgo.jus.br/`, 110 KB,
bate com a medição antiga) tem sim os três forms de login (`formLogin`, `LogOnCorporativo`,
`LoginCertificado`) — E, ao lado, um link solto `Pública processual` que não passa por nenhum:

```
<a href="./BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24" title="Consultar Processos de 1º e 2º grau">
  Pública processual
</a>
```

Sem e-SAJ nem eproc no TJGO (DNS vazio em `esaj.`/`eproc*.tjgo.jus.br`) — este é o único caminho.

## Entrada

`GET https://projudi.tjgo.jus.br/BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24` — sem login,
200/35 KB. Devolve o formulário com os campos de busca e o widget do Turnstile.

🔴 **A busca é ÚNICA para 1º e 2º grau.** O próprio título do link diz "Consultar Processos de 1º
e 2º grau" — não é um parâmetro a mais, é o desenho: a relação devolvida não marca a instância por
linha, e o formulário não tem seletor de grau. Diferente do TJPR (duas fontes, um caderno cada),
o TJGO é UMA fonte só (`tjgo_projudi_processos`), `grausAtendidos() => [1, 2]`.

## Formulário (`name="Formulario"`, `action="BuscaProcesso"`, POST)

| Campo | Uso |
|---|---|
| `ProcessoNumero` | número do processo — **formato não confirmado** (só testado dígitos puros, sem sucesso; ver §Gaps) |
| `NomeParte` | busca por nome (aceita `PesquisarNomeExato=true/false`) |
| `CpfCnpjParte` | **campo provado** — busca por documento, com ou sem máscara |
| `Inquerito` | número de inquérito/TCO — não exercitado |
| `PaginaAtual`, `PaginaAnterior`, `TipoConsultaProcesso=24`, `BuscaPublica=1`, `ServletRedirect=null`, `QuantidadeRegistrosPagina` | estado do wizard — copiar os valores de hidden fields da página do formulário |
| `g-recaptcha-response` | **nome herdado do reCAPTCHA, mas o valor é o token do Turnstile** — não confundir com o `cf-turnstile-response` de outros tribunais |
| `imgSubmeter=Buscar` | nome do botão de submit, precisa ir no corpo |

## Captcha — Cloudflare Turnstile

Sitekey lido do HTML (`sitekey: "0x4AAAAAABeYdOewv6AT0dzB"`, campo JS, não `data-sitekey` de atributo)
— **ler da página em runtime**, nunca hardcode-first (a origem pode trocar sem aviso, mesma lição do
TJSP). Resolvido com `CapSolver::resolverTurnstile()` **pela saída residencial** — padrão seguro por
default (é o que o TJSP exige; o TJGO não foi medido sem proxy, e gastar um token só para descobrir
não compensa o R$ 0,03). Token vai no campo `g-recaptcha-response` do POST, não em cabeçalho.

## Resposta — relação (sucesso)

`<table id="Tabela" class="Tabela"><thead>Número|Partes|Distribuição|Selecionar</thead>
<tbody id="tabListaProcesso">`, uma `<tr class="TabelaLinha{1,2}">` por processo:

- **Número**: CNJ puro em `<td>`.
- **Partes**: `<div class='coluna15'><b>RÓTULO</b></div><div class='coluna80'>NOME</div>` repetido
  por polo. Rótulo lido da origem (`Polo Ativo`/`Polo Passivo` medidos) — o parser é agnóstico,
  mesma garantia do TJPR: nunca inventa polo.
- **Distribuição**: `d/m/Y H:i:s` — formato brasileiro, **não ISO** (diferente do TJPR). Convertido
  por regex própria, nunca `Carbon::parse` solto.
- **Selecionar**: botão com `onclick="AlterarValue('Id_Processo','<id>')"` — abre a FICHA por POST,
  não GET simples. O parser guarda o id em `id_processo` (ver §Ficha do processo).

Sem coluna de classe/assunto na relação — moram na ficha.

## Ficha do processo (medida 2026-09-22, 15/15 abertas)

`POST /BuscaProcesso` com o `Formulario` da relação: `PaginaAtual=-1`, `Id_Processo=<id>`,
`PassoBusca=1`, `TipoConsulta=null`, `ServletRedirect=null`, `TituloDaPagina=Consulta Todos
Processos`, `g-recaptcha-response=<token da busca>`. **Reusa o jar + token da busca** — 15 fichas
abertas com 1 Turnstile, todas `200`, `<title>Dados Processo</title>`, 127–287 KB (a maior parte é
menu, script e a trilha inteira de movimentações). ISO-8859-1, como a relação.

Rótulo/valor em texto corrido (`Serventia`, `Classe`, `Assunto(s)`, `Valor da Causa`, `Processo
Originário`, `Fase Processual`, `Dt. Distribuição`, `Segredo de Justiça`, `Dt. Trânsito em
Julgado`, `Status`, `Prioridade`, `Efeito Suspensivo`, `Julgado 2º Grau`, `Custas`) + polos com
rótulo de papel (`Polo Ativo | Exequente`) + `const advogadosProcesso = [...]` em JS (nome, OAB — e
`usuarioAdvogado` com o **CPF do advogado**: não persistir) + eventos numerados (nº, movimentação,
data, usuário). Duas amostras em `assets-privados/tjgo-projudi-fichas/` (fora do git: têm CPF).

🔴 **Grau no TJGO é FASE do mesmo processo, não outro processo.** O recurso é autuado DENTRO dos
autos de origem, mesmo número CNJ, e só aparece como movimentação (`Recurso Autuado` → `Recurso
Distribuído: 10ª Câmara Cível (Normal) - Distribuído para: <desembargador>`). Não há ficha, número
nem linha própria do recurso — por isso a relação não separa grau. A ficha dá dois sinais:

- `Julgado 2º Grau` (`Sim`/`Não`) — **já passou** pelo tribunal. Medido `Sim` num processo que
  voltou à vara (Silvânia, apelação na 10ª Câmara Cível em 2025).
- **Bloco "Dados Recurso"** — só existe enquanto o recurso corre. 🔴 **A `Serventia` NÃO vira a
  Câmara** (hipótese derrubada em 2026-09-22 na busca do Estado de Goiás, `7085858-12.2011` e
  `7026923-13.2010`): a ficha ganha, ANTES dos dados da ação, `Serventia Recurso` (`3ª Câmara
  Cível`), `Data Autuação`, classe/assunto/polos do recurso (`Apelante`/`Apelado`), e o campo antigo
  passa a se chamar `Serventia Origem`. Classe e assunto aparecem duas vezes: 1ª = recurso, 2ª =
  ação. A primeira versão do parser procurava só `Serventia` e devolvia esses processos sem grau e
  sem vara.
- `Serventia` (sem bloco de recurso) — vara/juizado onde os autos estão: 1º grau.

Consequência para produto: "consulta de 2º grau" separada, como no TJPR, não existe no TJGO. O
que se entrega é a marcação POR PROCESSO.

🟢 **Implementado e NO AR em 2026-09-22** (`config:cache` em app/worker/scheduler + `queue:restart`, PIDs dos 3 workers conferidos novos). `ProjudiTjgoProvider::comFichas()` abre a ficha de cada linha
(teto `max_fichas = 15`, uma página inteira; `pausa_ms = 350`; desliga com
`PROJUDI_TJGO_ABRIR_FICHAS=false`) e `ProjudiTjgoResultadoParser::ficha()` lê:

| Chave no registro | De onde |
|---|---|
| `grau` | `Serventia Recurso` presente → `2`. Senão `grauDaServentia(Serventia)`: Câmara/Desembargador/Órgão Especial/Seção/Pleno/Presidência → `2`; Vara/Juizado/UJS/Juízo/CEJUSC/Comarca **ou qualquer serventia com a comarca na frente** (`Goiânia - Central de … RPVs`) → `1`; Turma Recursal e nome desconhecido → **ausente** |
| `serventia_origem`, `recurso_autuado_em`, `classe_origem` | só no 2º grau: `Serventia Origem`, `Data Autuação`, 2ª `Classe` (a `classe` do registro é a do recurso) |
| `julgado_segundo_grau` | campo `Julgado 2º Grau` (`Sim`/`Não`) |
| `recursos[]` | movimentações `Recurso Distribuído` (órgão, relator, data) + `Recurso Autuado` (classe) |
| `classe`, `assunto` | folha da árvore (`… -> Execução Fiscal` → `Execução Fiscal`) |
| `foro`, `vara` | `Serventia`/`Serventia Origem` partida no primeiro ` - `; no 2º grau `vara` = `Serventia Recurso` (onde os autos ESTÃO) e `foro` segue a comarca de origem |
| `valor_acao`/`valor_causa`, `data_distribuicao`, `situacao`, `fase_processual`, `area` | rótulos homônimos |
| `ultimas_movimentacoes[]` | tabela de eventos inteira, `{data, movimento: "Título — complemento", evento}` |
| `juiz` / `relator` | **não está na ficha** — página "Responsáveis pelo Processo" (ver abaixo) |

### Juiz e relator — "Responsáveis pelo Processo" (medido 2026-09-22)

A ficha não traz magistrado. Ele mora no botão `inputResponsaveis` da própria ficha: `POST
/BuscaProcesso` com o form dela (`PaginaAtual=-4`, `PassoBusca=1`, `PassoEditar=-1` e o
`CodigoHashEOutros` que a ficha carregou), mesma sessão, sem captcha, ~27 KB. Tabela
`#Responsaveis` (Cargo | Nome | Serventia do Cargo):

- 1º grau: cargo `Juiz` — **ou `Magistrado UPJ`** nas unidades de processamento conjunto (2 de 13 no
  Estado de Goiás; a 1ª versão só aceitava `Juiz` e os deixava sem magistrado). Ao lado vem o
  `Ministério Público`, que não é magistrado.
- 2º grau: cargo `… Câmara / Desembargador - Relator`, e o NOME já diz a substituição
  (`Sebastião José de Assis Neto substituindo SERGIO BRITO TEIXEIRA E SILVA`) — vai inteiro.

Página que volta **sem a tabela** é pedida de novo uma vez (medido: 1 de 15 veio assim). Liga com
`PROJUDI_TJGO_ABRIR_RESPONSAVEIS` (default `true`). Card: coluna `Juiz` no 1º grau, `Relator` no
2º; acervo: coluna `juiz` nos dois, como as outras fontes de 2º grau. Fixtures
`tjgo_projudi_responsaveis_{1grau,2grau,upj}.html` são recortes reais só da tabela.

Linha sem ficha (teto, falha, ou ficha de OUTRO número — nunca colada) sai `leitura_rasa`.
`TjgoProjudiProcessosFonte` grava `grau` só quando a ficha declarou (🔴 antes o trait gravava
`grausAtendidos()[0] = 1` em TODO processo do TJGO), leva `julgado_segundo_grau`/`recursos`/
`fase_processual` para `extras`, e o card ganha a coluna **Instância** (`2º grau — 10ª Câmara
Cível` · `1º grau · já julgado no 2º grau` · `1º grau · recurso (Apelação Cível) distribuído em
dd/mm/aaaa — <órgão>` · `1º grau`). Testes: `ProjudiTjgoFichaParserTest`, `ProjudiTjgoProviderTest`,
`TjgoProjudiFonteTest`. Fixtures `tjgo_projudi_ficha_{1grau,julgado_2grau,camara}.html` são
capturas reais sanitizadas (sem CPF de advogado, nome de PF nem coluna de servidor).

## Paginação

`<div id="Paginacao">` com links `onclick="buscaPublica(N)"` por página (15 processos/página) — 0
indexado (`buscaPublica(1)` é a página rotulada "2", `buscaPublica(1944)` é "Última" → 1945
páginas). `buscaPublica()` faz um novo **GET** reaproveitando `$("#g-recaptcha-response").val()`
do DOM — o próprio JS da origem reusa o token, não resolve um novo por página.

🟢 **Implementado em 2026-09-22 via `FontePaginada`** (herdado de `EsajProcessosFonteBase` —
`TjgoProjudiProcessosFonte` não declara nada extra, `ExpansaoPaginasService` funciona de graça).
Página N>1 refaz login+formulário+Turnstile (não dá pra pular: token vem de lá) e, com o MESMO
jar+token que a busca da página 1 acabou de usar, faz o GET de `buscaPublica(N-1)`. Cobra 1
Turnstile por expansão (mesmo custo da busca normal), nunca fan-out automático.

⚠️ **Reuso do token na página 2+ NÃO confirmado ao vivo.** O TJGO estava fora do ar (504/timeout
em 3 IPs residenciais diferentes) no dia da implementação — a suíte cobre o fluxo com fixture
sintética (`tests/Fixtures/Consultas/tjgo_projudi_pagina2_sintetica.html`, estrutura da fixture
real com número/Id_Processo trocados, **não é captura ao vivo**). Se a primeira expansão real em
produção devolver "resposta inesperada da origem", é o reuso falhando — precisa medir se a origem
aceita um solve novo por página em vez de reusar. Ver `docs/provedores/tjgo-projudi/smokes.md`
(tentativa de 2026-09-22, origem fora do ar, R$ 0 gasto).

🔴 **Bug achado de brinde:** o provider nunca declarava `pagina_atual`/`paginas` no raw — sem eles
o `mapearSucesso()` herdado nunca calculava `tem_mais_paginas` de verdade, então o botão de
expandir página nunca aparecia pra ninguém em TJGO, nem na página 1 (BB tem 1.945 páginas e o
cliente não tinha como pedir a 2ª). Corrigido junto.

## Resposta — nada consta

`var mensagemErro = 'Nenhum Processo foi localizado.';` — string JS exata, é o único marcador
confiável (a página não muda de título nem de shape de outro jeito visível).

## Gaps (2026-09-22)

1. **Busca por número (`ProcessoNumero`) não confirmada.** Testada com dígitos puros
   (`preg_replace('/\D/', '', ...)`, mesmo padrão do CPF/CNPJ) e devolveu nem relação nem "nada
   consta" — resposta que o provider trata como `retry`, sem cobrar de novo. Pode precisar do
   número COM máscara (o campo tem `DigitarNumeroProcesso.js`, sugerindo auto-formatação). Não
   remedido: gastar mais um Turnstile só para adivinhar formato não valia o custo nesta rodada.
2. ~~Ficha não implementada~~ ✅ **Implementada e medida nos dois graus em 2026-09-22** (ver
   §Ficha do processo). ⚠️ **Custo em tempo — resolvido em 2026-09-23.** Em fila, 15 fichas +
   15 "Responsáveis" levavam ~100–230 s por página: o TJGO leva ~2,6 s para COMEÇAR a responder
   cada pedido (medido: landing 3,5 s · form 2,6 s · captcha 3,3 s · busca 9,4 s · ficha 3,4–5,1 s ·
   "Responsáveis" ~2,5 s). Hoje as fichas saem em **5 faixas paralelas, cada uma com sessão
   própria** (`fichas_paralelas`): 25 s para as 15, 15/15 fichas e 15/15 magistrados, sem captcha a
   mais — sessão nova abre a ficha só com `Id_Processo` + o token da busca. 🔴 Paralelo na MESMA
   sessão não serve: o "Responsáveis" mostra o último processo aberto na sessão (15/15 trocados); a
   resposta é conferida pelo `Id_Processo` do link da página.
3. ~~Página 2+ não implementada~~ ✅ **Implementada em 2026-09-22** — ver §Paginação. Em 2026-09-23
   a oferta foi para o topo da tela da busca ("o tribunal tem 1.946 páginas… até 15 cada"), a página
   comprada passou a entrar no acervo, `paginasPorChamada() = 15` (a base e-SAJ dizia 25) e o job de
   expansão roda 5 páginas por execução (cada página TJGO ~45 s com as fichas em faixas).
   🟢 **Sessão da busca reaproveitada entre páginas (2026-09-23).** Página N>1 usa o mesmo jar, o
   mesmo token e o mesmo IP residencial da busca (guardados em cache por `sessao_ttl_min = 15`):
   sem página inicial, sem formulário, **sem captcha** — página ~30 s. Medido: páginas 2–6 com 15
   processos novos cada, ~8 s só a relação. 🔴 **O token vence em ~5 min** e, depois disso, faixa
   NOVA não abre ficha (volta o formulário de busca) — faixa já validada e a sessão principal
   seguem abrindo. Por isso as 5 faixas são guardadas junto da sessão, e ficha que nenhuma faixa
   abre é tentada por último na sessão principal (ficha → "Responsáveis" em sequência). Sessão que a
   origem esqueceu cai no fluxo completo, com captcha novo, sem falha para o cliente. Reuso de
   token na página 2+ ainda não confirmado ao vivo (TJGO fora do ar no dia).
4. **Sem canário/breaker.** O TJPR tem `consulta:canario-projudi` (hourly) religando/desligando a
   fonte pela saúde do pool residencial. O TJGO não tem — `pronta()` cai only quando a residencial
   inteira está desligada, sem sensor de taxa de recusa do PRÓPRIO Turnstile do TJGO.

## Como consumir

`ProjudiTjgoProvider` (`app/Services/Consultas/Providers/ProjudiTjgoProvider.php`) +
`ProjudiTjgoResultadoParser` (`app/Services/Consultas/Projudi/`) + fonte única
`TjgoProjudiProcessosFonte` (`tjgo_projudi_processos`, CNJ `8.09`). Smoke:
`php artisan projudi:smoke-tjgo <documento|--processo=|--nome=>` — não cobra, não persiste, gasta
um Turnstile real.

Config: `consultas.providers.projudi_tjgo` (`PROJUDI_TJGO_HABILITADO=true` desde 2026-09-22).
Preço: `advocacia.precos_por_plano.tjgo_projudi_processos`, mesma escada da família Projudi/eproc.
Pendência: canário próprio (gap 4) — hoje a fonte só sai do ar se a residencial inteira cair, sem
sensor de taxa de recusa do Turnstile do TJGO especificamente.
