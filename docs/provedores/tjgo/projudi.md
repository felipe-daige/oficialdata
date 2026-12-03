---
status: em-andamento
atualizado: 2026-12-03
owner: OficialData
tags: [provedor, tjgo, projudi, processos]
---

> **Memória do tribunal:** [TJGO](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJGO — Projudi, consulta pública "Pública processual"

**Histórico da rodada consentida (08/10/2026):** CPF/CNPJ/OAB medidos com quatro tarefas/R$ 0,12
estimados autorizados; nenhum arquivado encontrado nos recortes. Provider final em
`carteira_oab=true` medido nas páginas 41–44/129, 58 CNJs adicionais; teto de produção 40
preservado. [Ledger e limites](projudi-smokes.md#2026-10-08--buscas-consentidas-e-paginas-41-a-44).
Na ficha, excluir o fieldset `id="stjstf"` da leitura de campos: seu `Status=Sucesso/Falha`
descreve envio STJ/STF, não situação dos autos. Não substituir silêncio processual pelo
status desse bloco. Correção confirmada em duas respostas reais e regressão Ativo/Arquivado.

<a id="ampliacao-gratuita--contratos-e-limites-verificados-em-08102026"></a>

## Ampliação gratuita — contratos e limites verificados em 08/10/2026

Esta rodada não repetiu smokes pagos anteriores nem ampliou sua homologação. Matriz de sistemas,
URLs e teste pendente por módulo: [ficha TJGO](README.md#ampliacao-processual-gratuita--08102026).
Provas novas: [ledger](projudi-smokes.md#2026-10-08--ampliacao-processual-sem-gastos).

**Arquivados digitais:** GETs diretos atuais dos tipos 24 e 1 retornaram 200, sem proxy/login.
Tipo 24 não contém `ProcessoStatus`; tipo 1 traz `ProcessoStatus=Ativo`,
`ProcessoStatusCodigo=0` e `Id_ProcessoStatusCodigo` vazio. `camposOab()` já limpa os três;
busca por parte não envia status. Não há filtro adicional a remover nem chave nova a criar.
Capturas anteriores examinadas de ficha/número/OAB têm status Ativo, sem positivo arquivado.
Essa ausência de prova inicial foi superada para **ficha por CNJ** pela seção posterior;
**descoberta por parte/OAB de arquivados não homologada** nesta tarefa. Movimento de arquivamento, baixa,
trânsito em julgado ou arquivo local não substituem `Status=Arquivado` na origem.

**NATWEB:** `spg`, `ssg`, `stj` e arquivo físico têm proibição expressa de automação;
nenhuma pesquisa foi submetida neles. Descarte usa `GET /ssg/Consulta_Opcoes_Descarte.php`,
`opc=oab`, `numroab`, `siglaoab`, `numrproc=8090000` (JS com campos numéricos ocultos vazios),
`numrinter=0000`, `ultisn=00000000`, `nomepessoa` vazio e `B1=Consultar`.
Número/nome são ocultos; não homologar como critérios porque há JS de validação.
Resposta da amostra: HTML ISO-8859-1, OAB/UF refletidas, `omensagem = 'CONSULTA NEGATIVA'`,
tabela Processo/Feito/Autor/Réu sem linhas. Prova só o desfecho da amostra, não “nada consta no TJGO”.
Sonda anterior com `opc` numérica incompatível devolveu **200/0 bytes**: indeterminada, nunca
negativa. Sem parser/fonte registrada: falta positivo e contrato de ficha/páginas/atos/sigilo.

**SEEU existente:** `CnjSeeuProcessosFonte`, chave `cnj_seeu_processos`, provider `infosimples`,
slug `cnj/seeu/processos`, sem substituição própria em `CaminhoDiretoResolver`.
Pronta exige pré-requisitos InfoSimples, allowlist `advocacia.fontes_publicas_liberadas` e
`advocacia.fontes_sensiveis.cnj_seeu_processos` (`ADVOCACIA_CNJ_SEEU_PROCESSOS_HABILITADO`).
Runtime: gate sensível **false**, `pronta()` **false**. Finalidade/acesso/retenção seguem os gates
existentes, sem alteração. Parâmetros preparados: exatamente CPF ou CNPJ; nome/mãe/número são
modos do painel do fornecedor, não do fluxo implementado. Sem OAB homologada;
`aceitaNumeroProcesso=false`; `grausAtendidos=[1]` pelos números anteriormente medidos;
`tribunaisAtendidos=[]` evita roteamento falso de tribunal inteiro. Mantém `FonteProcessual`.

Sem `FontePaginada`/fan-out. `lista_max_registros_processual` (default 200) corta apenas resumo
`registros`; total é de itens **recebidos**, não total nacional/GO. `registrosDe` entrega lista raw
válida ao acervo. Detalhe de `primeiro_processo` não se atribui aos demais; `movimentacoesDe=[]`.
Comprovantes de revenda: `site_receipt`/`site_receipts`, não obtidos nesta rodada. Limites da
revenda não provam os limites de todas as funcionalidades públicas do SEEU.

**Correção defensiva de 08/10:** lista/texto/itens malformados, registro sem número, lista mista
ou detalhe sem conteúdo reconhecido ficam INDETERMINADOS, sem `nada_consta=true` e sem acervo
parcial. Lista explicitamente vazia válida e 612 mantêm o contrato anterior; 611 segue
INDETERMINADO. `registros_truncados` e mensagem explicitam corte local do resumo preservando
total recebido. Gates/preços/provider/roteamento preservados; testes sintéticos, não homologação GO.

Consulta pública indicada no login: GET retornou **405 Human Verification/AWS WAF**. Não é
consulta vazia, erro de método homologado ou prova de acesso exclusivamente autenticado.
Nenhuma credencial usada. Revenda tem referência **R$ 0,24/chamada** em config/ledger de 10/09;
não é cotação atual nem autorização. Eventual teste pago exige tarifa vigente/autorização
específica: uma consulta a alvo conhecido com execução GO para medir relação, identidade,
juízo/grau e comprovante. Isso não homologa ficha/páginas/atos de todos os itens.
Nesta tarefa, zero chamadas faturáveis.

**EXECPENWEB:** entrada histórica `index2.jsp` (login, 200), link público
`BuscaProcesso?PaginaAtual=4` abre a pesquisa comum Projudi, sem sistema público distinto.
Determinação institucional fixa migração/baixa para SEEU em 31/01/2022; não prova migração
integral, ausência de resíduo ou histórico autenticado. Não logar/criar fonte duplicada
nem contar cálculos extintos como processos novos.

> 🟢 **NO AR desde 2026-09-22.** `PROJUDI_TJGO_HABILITADO=true`, mesmo preço da família
> Projudi/eproc (decisão do Felipe). Gaps abaixo continuam abertos — não são bloqueio de venda,
> são o que falta para a fonte ficar completa.

Contrato medido do IP de produção (residencial), 2026-09-22. Contraparte da [ficha
TJPR](../tjpr/scmpp.md) — mesmo software de origem (Projudi), instalação diferente: o TJGO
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

Esta seção descreve o caminho digital Projudi. O portal também lista acervos físicos e administrativos; o inventário completo e suas lacunas estão na [ficha do tribunal](README.md).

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
| `ProcessoNumero` | CNJ **com máscara** ou curto `5119738-92`, confirmados em 08/10; dígitos puros falharam na amostra; resposta é ficha direta |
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
data, usuário). Duas amostras em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-projudi-fichas/` (fora do git: têm CPF).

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

**Homologação posterior (2026-09-23):** o reuso de sessão/token foi confirmado nas páginas 2–6,
com 15 processos novos por página. Após preservar as faixas de sessão, as páginas 1–4 entregaram
60/60 fichas e magistrados, inclusive após espera de seis minutos. Ver o ledger
[de 2026-09-23](projudi-smokes.md). A fixture de página 2 continua sintética; não confundir
a origem da fixture com a prova operacional posterior.

🔴 **Bug achado de brinde:** o provider nunca declarava `pagina_atual`/`paginas` no raw — sem eles
o `mapearSucesso()` herdado nunca calculava `tem_mais_paginas` de verdade, então o botão de
expandir página nunca aparecia pra ninguém em TJGO, nem na página 1 (BB tem 1.945 páginas e o
cliente não tinha como pedir a 2ª). Corrigido junto.

## Resposta — nada consta

`var mensagemErro = 'Nenhum Processo foi localizado.';` — string JS exata, é o único marcador
confiável (a página não muda de título nem de shape de outro jeito visível).

## Gaps (2026-09-22)

1. ~~Número funciona na origem, mas o conector precisa correção~~ **Corrigido em 08/10/2026.**
   `params()` preserva o número; o provider formata 20 dígitos como CNJ e trata a ficha direta,
   conferindo que pertence ao pedido (curto compara sequência/DV, completando zeros do DV).
   Número isolado devolve uma ficha/uma página; smoke final com dígitos puros positivo.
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
   token na página 2+ confirmado ao vivo em 2026-09-23, conforme o ledger.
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

## Contratos adicionais implementados em 08/10/2026

`TjgoProjudiProcessosFonte` sobrescreve `params()`/`aplicavelPara()`: aceita número,
documento, nome explícito ou fallback de nome/razão social quando não há outro critério, e OAB.
O provider usa um único critério por consulta: número → documento → OAB → nome. Número é
formatado antes do POST; não usar os dígitos puros na origem. Documento numérico deve ter
11/14 posições; CNPJ alfanumérico não é aceito silenciosamente nem convertido em outro alvo.

Nome: `NomeParte`, `PesquisarNomeExato=false`, positivo real. Registros levam
`busca_nominal=true` e `identidade_confirmada=false`, inclusive em página reaproveitada.
CPF: zeros preservados; teste do POST e positivo real PF homologados. CPF autorizado retornou
3 processos, incluindo o CNJ público de controle, com fichas completas; ver ledger.

OAB: GET `/BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=1`, sessão própria, POST apenas
campos desse formulário com `PaginaAtual=2`, `imgSubmeter=Buscar`, token e critérios OAB.
Não enviar `BuscaPublica`/`TipoConsultaProcesso=24` nem campos da busca de parte.

- Entrada completa `GO47081A`, `47081A/GO`, `OAB/GO 47081-A` ou `GO27024S`.
- `OabNumero`, `OabComplemento=N/A/B/S`, `OabUf` (**ID numérico** lido das opções em runtime,
  GO=1 na medição), `SituacaoAdvogadoProcesso=3` (ativo/inativo).
- Status e serventia vazios para não limitar aos ativos. Omitir complemento na origem
  retornou erro; agora a entrada sem letra é recusada antes do captcha. Não inferir A/N/S.
- Relação contém números curtos e até DV com uma posição (`5286076-7`). A ficha confirma
  `5286076-07.2022.8.09.0051`. IDs opacos dos links mudam entre telas: não comparar ID de
  uma tela com outro como se fosse chave estável; conferir número sequência/DV ou CNJ completo.
- Linhas acompanhadas de `segredojus<ID>` são contadas como restritas e não abertas. Se
  só há restritos, normalizer não emite negativa/nada consta. Falha de ficha pública necessária
  para completar CNJ é `retry`, não ausência nem gravação de identificador curto.
- Página seguinte GET `PaginaAtual=2&Paginacao=true&PosicaoPaginaAtual=N&PassoBusca=1`, sessão
  e token reaproveitados; nova sessão só quando a origem esquece a anterior. Cache separa OAB,
  nome, documento e número. Apenas sucesso guarda sessão de busca nova.
- CNJs repetidos pela origem são deduplicados na página; `registros_duplicados` informa o corte.

Smoke completo OAB: 13 CNJs públicos e 2 restritos, página seguinte 15 linhas/14 CNJs únicos,
sem captcha novo. Outra inscrição trouxe relação diferente (130 páginas na primeira medição).
As fichas públicas atuais não expõem o advogado; consulta por inscrição não é validação civil.

**Monitoramento genérico — atualização posterior em 08/10:** cadastro preserva complemento em coluna própria; `Oab::completa()` compõe a inscrição para DJEN/carteira GO. `Oab::de()` mantém o contrato sem letra nos conectores ainda não homologados para complemento. Carteira GO só consulta com letra explícita, em etapas de quatro páginas e checkpoint transacional, teto 40. Cobertura parcial por inscrição, graus por ficha e restritos separados; sem letra permanece apenas DJEN. Código/regressões implementados; homologação nova da carteira ao vivo pendente. [Ficha](README.md#cadastro-e-carteira-oab--08102026).

Comando: `php artisan projudi:smoke-tjgo --oab=GO47081A`, além de documento/`--processo`/`--nome`.
Custos dos smokes e ressalvas no ledger. Certidões permanecem em outra frente; contratos
preliminares na [ficha TJGO](README.md), GET não é emissão.

## Arquivado digital — prova positiva posterior em 08/10/2026

A afirmação anterior de ausência de amostra arquivada foi superada pela
[prova posterior](projudi-smokes.md#2026-10-08--positivo-arquivado-digital-e-alternativas-seeu-sem-gastos):
GET público por CNJ conhecido devolveu ficha real `Status=Arquivado`, sem segredo, com
160 eventos. Parser e fonte reais conferiram identidade, grau e preservação da situação
em `extras`. Provider final posteriormente comprovado e revalidado na retomada gratuita;
acesso sem captcha nesta amostra não autoriza prometer esse comportamento para outros números.
Ainda falta confrontar descoberta por parte/OAB.

Consulta Criminal PDPJ é alternativa autenticada na aplicação examinada (Keycloak
`login-required`); entrada HTTP 200 não comprova consulta anônima. SEEU Integra
consulta pública continua em WAF 405 na medição direta. Nenhuma fonte nova liberada.


## Pesquisas de atos independentes — 08/10/2026

`ConsultaJurisprudencia` e `ConsultaPublicacao` são formulários próprios, distintos de
`BuscaProcesso`. Inventário inicial: GETs diretos 200 e Turnstile observados, sem submissão. Não presumir que
`ProjudiTjgoFichaParser` lê seus resultados nem que o acervo de publicações é idêntico ao DJEN.
Campos/cortes, SDM2 e consulta PROAD separados no [inventário atual](README.md#acervos-de-atos-e-administrativo--verificacao-gratuita-em-08102026).
Publicações por CNJ e paginação foram comprovadas posteriormente na seção abaixo. Jurisprudência,
originais e ausência real seguem pendentes; nenhuma chave comercial/provider/gate novo criado.


<a id="ficha-publica-direta-por-cnj--08102026"></a>

## Ficha pública direta por CNJ — 08/10/2026

Mesmo `ProjudiTjgoProvider`, fonte/chave `tjgo_projudi_processos`, sem criar acervo ou card:
quando `PROJUDI_TJGO_NUMERO_DIRETO=true` (default), CNJ completo TJGO ou número abreviado/página 1 tenta
`GET /BuscaProcesso?PaginaAtual=2&ProcessoNumero=<CNJ formatado>` pelo ponto auxiliar
`tjgo_ficha_publica_numero`. Exige gate geral e saída principal disponível; não amplia `pronta()`
para descoberta sem residencial. Sobreposição/recusa no ponto direto impede essa tentativa.
Não usar proxy pago nela, não seguir redirecionamento, não chamar solver.

HTTP 2xx só é aceito com ficha do mesmo CNJ, `Segredo de Justiça=Não`, situação preenchida,
grau 1/2 e movimentações. Parser lê `segredo_justica`; preserva status/grau/eventos. Resultado
padrão `data[0].processos`, uma ficha, `consulta_numero_direta=true`, custo provedor zero;
HTML da origem em `paginas[]` com URL/método/parâmetros/HTTP/bytes/hash. A primeira versão não
consultava magistrados; complemento posterior pelas operações XML 74/77 descrito abaixo.
Inteiro teor/documentos e dados
restritos não são prometidos. Custo zero do provider não redefine o preço comercial.

Formulário, sigilo Sim/ausente, CNJ divergente, grau/eventos ausentes, redirect/403 ou falha
não confirmam ausência. Fluxo normal continua a consulta contratada por captcha/residencial;
`somente_gratuito=true` é opção interna de smoke que retorna retry antes de fallback/custo.
Número curto compara sequência e DV ao CNJ completo da ficha, com zeros canônicos. Relações
por parte/OAB/nome continuam exigindo captcha/residencial. No enriquecimento das linhas públicas,
sem solicitação de Responsáveis tenta-se primeiro a ficha gratuita; com Responsáveis preserva-se
o fluxo de sessão e usa-se GET como último recurso apenas se ele não confirmar a ficha.
O GET não fornece o magistrado da tela separada. Linhas marcadas `ficha_restrita` são excluídas
antes desse enriquecimento. Ficha arquivada por
número não homologa descoberta da carteira de arquivados.

Provas reais: arquivado `5255279-33.2021.8.09.0035` (grau 1, 160/160 eventos normalizados) e
ativo `7085858-12.2011.8.09.0051` (grau 2, 301/301). Sem persistência de clientes/processos;
[evidências](projudi-smokes.md#2026-10-08--provider-final-por-cnj-sem-captcha-ou-proxy).


## Contexto de carteira OAB — validação de 08/10/2026

A carteira envia `carteira_oab=true` à fonte/provider apenas quando a busca contém OAB.
Esse contexto prioriza a ficha pública por número e preserva CNJ completo, grau da ficha,
situação e todos os eventos. Não consulta a página opcional de responsáveis. A consulta
avulsa mantém sua configuração anterior de juiz/relator; não há mudança global de config,
preço ou gate. O contexto segue também na página reaproveitada da sessão.

Prova de regressão: duas páginas no mesmo provider com responsáveis habilitados em config,
CNJs confirmados sem seleção POST de ficha; chamada avulsa seguinte mantém a tentativa por
sessão. Testes de carteira em banco exclusivo verificaram checkpoint, retry, limite e
preservação de fichas/monitoramento: 15 testes/81 asserções. Provider/ficha/fonte: 55/264.
Pint dos cinco arquivos passou. A prova real pela fila fica no [ledger](projudi-smokes.md).

**Descoberta de arquivados por nome não homologada:** controle público arquivado acessível
por CNJ foi pesquisado pelo nome publicado no polo passivo, no provider real. As três páginas
anunciadas entregaram 40 fichas públicas ativas e nenhuma ficha do controle arquivado.
Um captcha, sessão reaproveitada nas páginas seguintes, sem débito/persistência de clientes.
A relação nominal não confirma identidade nem ausência de arquivados. O resultado contradiz
qualquer promessa de que uma busca por nome já descobre todos os arquivados; a ficha por CNJ
permanece comprovada. FAQ orienta limpar status, mas essa orientação e campos vazios não
substituem um positivo real de descoberta. CPF/OAB arquivados permanecem sem prova positiva.

<a id="publicacoes-por-cnj--get-gratuito-comprovado-em-08102026"></a>

## Publicações por CNJ — GET gratuito comprovado em 08/10/2026

Origem `https://projudi.tjgo.jus.br/ConsultaPublicacao`, distinta da ficha processual e do DJEN.
Contrato medido: GET com `PaginaAtual=2`, `PosicaoPaginaAtual=<página menos 1>`,
`tipoConsulta=campo`, `ProcessoNumero=<CNJ pontuado>` e `Localizar=Consultar`.
Sem login, solver, cookie de sessão contratado ou proxy pago. Controles: ativo
`7085858-12.2011.8.09.0051`, 15 + 1 atos/duas páginas; arquivado
`5255279-33.2021.8.09.0035`, oito atos/uma página. São 24 IDs únicos nas respectivas relações,
não prova de integralidade histórica, de recebimento pelo advogado ou de presença no DJEN.

Implementação técnica: `PublicacoesTjgoTransporte` e `PublicacoesTjgoParser` em
`app/Services/Consultas/Tjgo/`; comando `tjgo:publicacoes-smoke <CNJ> --pagina=1`.
O ponto auxiliar de egresso `tjgo_publicacoes_cnj` declara `projudi`; saída bloqueada ou
configurada com proxy resulta inconclusiva sem rede. Não aciona fallback pago, saldo ou
persistência. A etapa inicial foi técnica/CLI; entrega posterior na ficha descrita abaixo,
sem nova fonte/card/API comercial. Custo técnico zero não redefine preço processual.

Parser aceita exclusivamente relação não vazia com formulário refletindo CNJ/página,
CNJ de cada item igual ao pedido, ID numérico sem duplicata, unidade/magistrado/tipo/data
e texto presentes. Data conserva a grafia da origem, sem inferência de fuso. HTML ISO-8859-1
é convertido e os acentos protegidos contra o meta antigo. Paginação usa `submitForm(N)`
zero-indexado. Retorno `confirmado` contém `texto_relacao` e `originais_obtidos=false`.
Formulário vazio, erro/captcha, metadados inválidos, HTTP não 2xx ou CNJ divergente retornam
`inconclusivo`, nunca negativa nem lista parcial confirmada.

**Originais não homologados:** GET `PaginaAtual=1&Id_Arquivo=<ID>` para dois atos retornou
formulário HTML 200, sem PDF. O JavaScript de download exige POST e token captcha; não foi
executado com solver. Não anunciar PDF/original ou inteiro teor integral por este coletor.
Pesquisa nominal em publicações retornou 13 atos de outros CNJs e não encontrou o arquivado
de controle; critério/identidade não homologados. Jurisprudência por CNJ/termo ICMS, GET e POST
sem token, só devolveu formulário; resultado inconclusivo, não ausência de decisões.

32 testes/467 asserções (incluindo egresso) e Pint/cinco arquivos aprovados. Provas no
[ledger](projudi-smokes.md#2026-10-08--publicacoes-por-cnj-sem-captcha-ou-custo).

### Entrega na ficha do processo — 08/10/2026

`GET /app/processos/{id}/publicacoes-tjgo?pagina=N`, controller single-action
`TjgoPublicacoesController`, rota autenticada com throttle 20/minuto. Busca processo da mesma
conta (`user_id=Auth::id()`), inclusive arquivado, valida segmento TJGO e página positiva;
CNJ vem exclusivamente do registro. Sem alvo arbitrário, busca automática na abertura,
fan-out, fallback pago, débito ou persistência. HTML parcial escapado por Blade; não expõe
HTML bruto/evidência/parâmetros internos. Cache privado `no-store`.

Ficha `/app/processos/{id}` inclui seção independente “Publicações do TJGO” por CNJ,
botão sob demanda e navegação de páginas. Texto pode ser expandido por ato; não é integrado
à timeline de movimentações nem ao DJEN. Inconclusivo e falha conservam mensagem explícita
de que não provam ausência. Nenhum card/fonte/gate/preço novo; complemento sem cobrança adicional.
Parte do texto real já vem sem separadores na relação da origem. Parser conserva quebras
estruturais quando presentes e não inventa parágrafos ausentes ou formatação do original.

Controller com origem real: página 2/2, um ato, HTTP 200; saldo e atributos da ficha idênticos,
zero transações antes/depois em banco exclusivo. Entrega: seis testes/24 asserções;
entrega/parser/egresso finais: 39/493. Pint quatro arquivos. Ficha completa renderizada em
banco exclusivo, Chromium desktop 1440/celular 390 nos temas claro/escuro; botão real de
tema, foco, carregamento/desabilitado, paginação e falhas conferidos, sem overflow ou erros JS.
Fetch no navegador foi interceptado com HTML de respostas reais preservadas, sem gastos;
smoke separado do controller foi à origem real. Não confundir essas duas provas.

<a id="webservices-publicos-oficiais--08102026"></a>

## Webservices públicos oficiais — 08/10/2026

[Contrato institucional](https://transparencia.tjgo.jus.br/ti-comunicacoes/acesso-automatizado)
publica serviços Projudi para automação, por GET em `/ServicosPublicos`. Página atual usa
SPA; GET direto devolveu shell, conteúdo contratual foi lido na versão indexada pública.
Operações documentadas e efetivamente positivas em dois controles:

| Operação | Parâmetros exatos medidos | Resposta real |
|---|---|---|
| 74 — dados | `PaginaAtual=2`, `PosicaoPaginaAtual=0`, `a=5255279-33.2021` ou `7085858-12.2011` | `resposta versao=1 operacao=74`, um `processos/dadosProcesso`; CNJ completo, ID/hash, `segredoJustica=Não`, status Arquivado/Ativo |
| 75 — movimentos | `PaginaAtual=3`, `a=<idProcesso>`, `b=<hashProcesso>` devolvidos pela 74 | `situacao=OK`, `mensagem/lista/Movimentacao`; 160 no arquivado/1º e 301 no ativo/2º, iguais às contagens de ficha anteriores |
| 77 — responsáveis | `PaginaAtual=6`, mesmos `a`/`b` | `responsaveis/responsavel`: dois no arquivado (Juiz/MP), um no ativo (Relator). `advogados/advogado`: sete/seis registros |
| 76 — pendências, medição posterior | `PaginaAtual=4`, mesmos `a`/`b` | Ativo: cinco pendências, zero conclusões/audiências. Arquivado: três listas vazias. Sem integração comercial desses campos |

XML real declara `iso-8859-1`, embora o exemplo institucional declare UTF-8. Parser XML nativo
respeita o encoding. Sem login, token, solver ou proxy; HTTP 200 nas seis chamadas. Não
generalizar essas quatro operações a serviços não documentados ou recortes não medidos.
Não há busca por CPF/OAB/nome documentada nestas operações; não resolve descoberta de arquivados,
carteira integral, inteiro teor ou autorização de acesso a segredo de justiça.

`ResponsaveisPublicosTjgo` integra somente 74/77 como complemento opcional da ficha gratuita
já validada por número, no `ProjudiTjgoProvider` existente. Usa o gate existente
`abrir_responsaveis`; no contexto de carteira continua dispensado. Exige um único CNJ exato,
segredo Não, status, ID/hash numéricos e envelopes/versão corretos. Recusa DTD/entidades,
formulário, outro processo, sigilo, bloqueio ou proxy antes de consultar responsáveis.
Nome vem do cargo institucional: relator ou juiz/magistrado, sem confundir MP/juiz leigo.
Serviço opcional limita cada request a 15 s, sem retry/fallback pago; falha não invalida ficha
confirmada e não gera ausência. Egresso auxiliar `tjgo_servicos_publicos` declara `projudi`,
mas aceita exclusivamente saída direta. Provas XML escapadas em `<pre>` acompanham a ficha.

Provider final/config real: arquivado com juiz, grau 1/160 eventos; ativo com relator,
grau 2/301 eventos; três provas por controle, custo zero, sem persistência/débito de clientes.
Normalização pela fonte comercial existente preservou juiz/relator nos respectivos registros,
sem nova consulta externa. Nomes em UTF-8 válidos, sem mojibake na prova final.
Mesmo contrato de fonte/normalizer/gates/preço; sem alteração de UI. 66 testes/611 asserções,
Pint quatro arquivos. [Ledger](projudi-smokes.md#2026-10-08--webservices-oficiais-e-responsaveis-gratuitos).

POST de download conforme JavaScript (`PaginaAtual=1&Id_Arquivo=<ID>&g-recaptcha-response=`),
sem solver e com sessão pública, devolveu formulário HTML 200 para ato ativo e arquivado;
nenhum original/PDF. Confirma limite gratuito dos downloads, não ausência de documentos.

Operação 76 real: `pendenciaTipo`, `responsavel`, `dataInicio`, `dataFim`, `dataLimite`,
`liberadoAte`, `status`; registros incluem Liberação de Acesso, Aguardando Leitura e
Aguardando Decurso de Prazo. Datas são estados publicados; não calcular prazo jurídico,
presumir intimação do usuário, liberar inteiro teor ou gerar alerta com base apenas nesses
nomes. Ainda sem parser/normalizer/entrega desses campos. Vazio no arquivado é recorte desse
processo/operação, não negativa geral de pendências ou de histórico.

<a id="editoriais-oficiais--api-publica-verificada-em-08102026"></a>

## Editoriais oficiais — API pública verificada em 08/10/2026

O shell SPA do portal não era prova de ausência do contrato. O JavaScript público
`/assets/index-BaIVSKCQ.js` referencia `https://transparencia-api.tjgo.jus.br` e as rotas
abaixo; GETs diretos sem auth/solver/proxy retornaram JSON 200. Não foi adivinhado endpoint
privado. [Ledger](projudi-smokes.md#2026-10-08--retomada-gratuita-matriz-e-editoriais).

| GET público | Params e envelope medidos | Prova / limite |
|---|---|---|
| `/api/v1/tecnologia_informacao_comunicacao/acesso_automatizado` | Sem params. `data.textoExplicativo`, `data.apisFornecidas[]`, `lastUpdatedAt`; cada serviço traz `codigo`, `parametros`, `xmlResposta`, `urlCompleta` | Quatro operações, exatamente 74/75/76/77. O contrato atual não documenta descoberta por CPF/CNPJ/OAB nem download de documentos |
| `/api/v1/revista_goiana_jurisprudencia` | `page=1&perPage=12`; JS também declara `nome`/`ano`, não exercitados. `data[]`, `meta.{totalItems,totalPages,currentPage,perPage}`, `lastUpdatedAt`; itens `nome`, `ano`, `edicao`, `arquivoUrl`, `secoes[]` | Dez itens recebidos/anunciados, uma página, anos 2016–2025; revista 2025 / edição 64 tem 18 seções catalogadas. Não significa todos os julgados desses anos |
| `/api/v1/jurisprudencia/informativos_jurisprudencia` | `page=1&perPage=12&ano=2026`; JS também declara `mes`, não exercitado. Mesmo envelope; itens `ano`, `mes`, `arquivoPdfUrl`, `arquivoWordUrl` | Nove itens recebidos/anunciados, janeiro–setembro de 2026, uma página; somente o PDF de setembro foi baixado. DOCX não conferido |

Downloads exclusivamente das URLs devolvidas pela API no host institucional
`dg-transparencia-admin-prd.s3.tjgo.jus.br`: revista 2025 **200/application/pdf/%PDF**,
5.802.689 bytes/404 páginas; informativo setembro/2026 **200/application/pdf/%PDF**,
5.821.800 bytes/140 páginas. `pdfinfo` e texto extraído da capa/sumário confirmaram os
documentos; revista 2025 foi produzida em fevereiro2026, informativo setembro em outubro2026.
Ano editorial não deve ser confundido com data do arquivo. A revista oficial 2022,
obtida por link público `docs.tjgo.jus.br/institucional/ccs/REVISTAJURISPRUDENCIA-2022.pdf`,
também foi conferida: 200/PDF, 4.418.887 bytes/396 páginas.

São PDFs oficiais de **publicações editoriais**, não originais processuais individuais,
prova de integralidade de jurisprudência ou solução para `Id_Arquivo` das publicações Projudi.
Há ementas/textos selecionados; preservar edição/proveniência numa futura integração.
Sem conector, registro comercial, ingestão de base, embeddings ou entrega nova de produto.

**Originais Projudi:** JS público `abrirArquivo` usa POST com `Id_Arquivo` e token
`g-recaptcha-response`; `consultaTextoFormatado` usa POST
`ConsultaJurisprudencia?AJAX=ajax&PaginaAtual=6`, `arquivos` como array JSON e o mesmo
campo de token. Essa formatação não é download PDF. Nenhuma dessas operações com token
foi exercitada nesta retomada. Formulário atual 200 não homologa pesquisa/negativa.

**SEEU:** além do host atual, a URL `seeu-consulta-pub.pje.jus.br` publicada em edital
oficial do TJGO foi medida diretamente: ambos 405/2.087 bytes, Human Verification/AWS WAF.
Sem login, resolução/contorno de desafio ou positivo GO. Gate sensível e `pronta()` false
reconfirmados; não generalizar bloqueio desta saída para todo acesso humano ao sistema.

**Carteira:** quatro entradas cache encontradas estavam expiradas; nenhuma sessão válida
para retomada garantidamente gratuita. Código em `CarteiraTribunalOab::daFonteTjgo` mantém
teto 40/checkpoint transacional e recusa `limitada=true`. Não executar job de novo supondo
que páginas anteriores dispensam captcha, nem retirar o teto para homologar a integralidade.
Novo gasto exige autorização específica; R$ 0,06 anteriores não foram usados.

Chrome em perfil novo/saída direta também mediu SEEU 405/tela Human Verification, sem
formulário processual, e publicações 200 com token ainda vazio após 15 segundos. Sem interação
com desafios, solver ou submissão/download. Isso limita esta tentativa, não todo navegador
humano ou outra saída permitida. Evidências no ledger da retomada.

<a id="documentos-publicos-pela-ficha--08102026"></a>

## Documentos públicos pela ficha — 08/10/2026

**Prova nova gratuita por caminho público diferente do download `ConsultaPublicacao`.**
HTML da ficha obtido por `BuscaProcesso?PaginaAtual=2&ProcessoNumero=<CNJ>` expõe links
`buscarArquivosMovimentacaoJSON(<id opaco>, 'BuscaProcesso', 'Id_MovimentacaoArquivo', 6, 'false')`.
JS referenciado pela própria ficha: `/js/buscarArquivos.js`. Não construir/enumerar IDs.

1. Em sessão anônima direta da ficha, GET
   `MovimentacaoArquivo?AJAX=ajax&PaginaAtual=8&Id_Movimentacao=<id do link>`.
   JSON real vem em **ISO-8859-1**, não presumir UTF-8 só porque é JSON. Uma decisão foi
   medida em cada controle, cada resposta com uma entrada.
2. Campos: `id`, `id_arquivo`, `nome_arquivo`, `id_arquivo_tipo`, `arquivo_tipo`,
   `usuario_assinador`, `AcessoUsuario`, `AcessoArquivo`, `valido`, `hash`, `recibo`,
   `codigo_temp`. Amostras: `AcessoArquivo="1"` (Público no JS), `AcessoUsuario="2"`,
   `valido="true"`, `recibo="true"`, `codigo_temp=""`.
   O renderer só habilita links quando `AcessoUsuario >= AcessoArquivo`; a sonda restringiu
   adicionalmente a arquivo Público/válido. Não consultar arquivo bloqueado/normal ou
   elevar/modificar permissões; nome/id/hash não provam acesso.
3. Link comum gerado pelo JS: GET
   `BuscaProcesso?PaginaAtual=6&Id_MovimentacaoArquivo=<id>&hash=<hash>&id_proc=<valor do DOM>`.
   Nos HTMLs anônimos não havia `#id_proc`; o JS compõe literalmente `id_proc=undefined`,
   usado assim na sonda. Retorna o HTML do documento (`online.html`), sem selo/código.
4. Botão de selo habilitado pelo JS para `recibo="true"`/`codigo_temp == 0` (inclui vazio):
   mesmos `PaginaAtual=6`, `Id_MovimentacaoArquivo` e `hash`, mais
   `CodigoVerificacao=true&numero_arquivo=1`, sem `id_proc`. Retornou **PDF real** com
   código/localizador, CNJ, movimento, data de assinatura/publicação e indicação de páginas.
5. Botão de recibo: mesmos params básicos, `recibo=true`, sem `id_proc`. Retornou
   `Recibo/Projudi`, DER CMS/PKCS#7, não PDF. Recibo encapsula formato Projudi com CMS do
   documento original; auditoria offline extraiu ambos sem executar HTML/JS.

| Controle / ato correlacionado | HTML original | PDF com selo | Recibo |
|---|---|---|---|
| Arquivado/1º, mov 126, decisão 19/01/2026 10:16:25, publicação 495415097 | 200/text/html, 14.350 bytes | 200/application/pdf/%PDF, 13.626 bytes/2 páginas | 200/Recibo/Projudi, 22.648 bytes |
| Ativo/2º, mov 290, monocrática 07/09/2026 15:33:31, publicação 558916425 | 200/text/html, 87.604 bytes | 200/application/pdf/%PDF, 68.112 bytes/11 páginas | 200/Recibo/Projudi, 96.167 bytes |

`pdfinfo`/texto conferiram CNJ e data. CMS externo e interno passaram `openssl cms -verify
-inform DER -noverify`; payload HTML interno é byte a byte igual ao HTML público baixado.
Texto desse HTML coincide com a relação de publicações após decodificar entidades/remover
tags e ignorar caixa, espaços e pontuação. Não confundir essa comparação normalizada com
igualdade binária; a igualdade binária foi entre HTML público e payload assinado.

**Limites:** `-noverify` não verifica confiança da cadeia/revogação; não conceder garantia
jurídica a partir da integridade técnica. Somente duas decisões públicas e seus links reais
medidos, sem cobertura de todos os arquivos/atos, sigilo, negativos ou downloads pela pesquisa
de jurisprudência. PDF gerado com selo não é o formato original assinado: original é HTML
encapsulado no recibo. Download `ConsultaPublicacao` continua sem token positivo.
Nenhum conector/fonte/card/preço ou entrega de documentos no produto criado nesta investigação.
Prova e scripts no [ledger](projudi-smokes.md#2026-10-08--documentos-publicos-pela-ficha-sem-custo).

<a id="descoberta-arquivada--revisao-de-09102026"></a>

## Descoberta arquivada — revisão de 09/10/2026

GETs diretos gratuitos dos formulários 24/1 voltaram 200 (35.402/36.731 bytes).
Tipo 24 não contém status dos autos; tipo 1 traz `ProcessoStatus=Ativo`,
`ProcessoStatusCodigo=0`, `Id_ProcessoStatusCodigo` vazio. `camposOab()` limpa os três e
`SituacaoAdvogadoProcesso=3` significa exatamente **Ativo ou Inativo**, condição do vínculo
advogado/processo, distinta do status dos autos. A [FAQ oficial](https://www.tjgo.jus.br/index.php/sic/faq-perguntas-frequentes-informacoes-sobre-servicos-judiciarios-sic)
orienta remover o status para consultar arquivados; isso já ocorre no conector.
Não há evidência de filtro ativo indevido a corrigir nesta revisão.

Tipo 24 carrega `QuantidadeRegistrosPagina` vazio e uma única definição JS de
`AjusteQuantidadeDeProcessoPorPagina`, que atribui 500 se um componente estiver marcado.
Não há chamada/controle visível correspondente no HTML medido. Tipo 1 não contém esse
campo/função. **500 não é tamanho de página homologado**: não enviar esse valor nem inferir
que reduz o acervo sem resposta real autorizada. Não foi identificado parâmetro explícito
de ordenação nestes formulários; ordem da relação não comprova cronologia ou priorização
de ativos. Paginação segue `PosicaoPaginaAtual`, base zero, 15 linhas medidas/página;
contagens 1.955/9 pertencem à rodada anterior, não a nova busca de 09/10.

Runtime consultado: nenhuma entrada `tjgo_projudi:sessao:*` preservada no cache. Rodada
consentida anterior usou cache `array`, cuja sessão não sobrevive ao processo terminado.
Não há retomada comprovadamente gratuita; não disparar busca completa/solver supondo reuso.
`somente_gratuito=true` interrompe antes do reuso das sessões: destina-se à ficha por CNJ,
não é modo gratuito de descoberta/paginação. Auditoria usou esse parâmetro e solver que
lança exceção em qualquer tentativa; nenhum captcha comprado.

Dois arquivados retornaram sucesso por CNJ e XML 74/77, custo zero. PJ: vínculo FK na
conta/documento cadastral conferidos, nome de parte coincide após normalização explícita
acentos/pontuação/espaços/caixa; documento exato não publicado na resposta. OAB: número e
complemento confirmados em `oabMatricula`; UF não explícita no XML 77. Não inferir identidade
civil/UF dessa resposta isolada. Provas privadas; sem documentos pessoais nos docs/fixtures.

Descoberta permanece não homologada. Próximo teste proposto, sem autorização ainda: OAB
do controle, uma tarefa de solver até R$ 0,03 estimados, páginas 1–9, ambos os estados do
vínculo e status dos autos vazio, teto de uma tarefa/sem retry pago. Nenhuma mudança no
provider, normalizer, fila/teto, gate/preço ou UI desta revisão. [Decisão e matriz](README.md#decisao-da-etapa--09102026).

### Seleção de controles e teste preparado — 09/10/2026

Não identificar TJGO com `LIKE %809%`: normalizar os 20 dígitos do CNJ e conferir
`substr($cnj, 13, 3) === '809'` (índice zero: justiça 8, tribunal 09). A seleção antiga
incluiu quatro controles de outro tribunal: não eram quatro inconclusivos GO. Seus retornos
não homologam nem refutam TJGO. Dos 19 controles anteriores, 15 são GO: 14 Ativo/um Arquivado.
Runtime da conta 1: 30 autos GO, 15 vínculos a documentos PJ e nenhum PF; cinco resultados
históricos TJGO para dois CNPJs consentidos, nenhum CPF. Isso limita os controles disponíveis,
não a cobertura externa do tribunal. Metadados antigos de uma página sem ficha não provam
integralidade; nenhuma seleção mais recente de controle PF arquivado foi comprovada.

Script privado `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-controles-atual-20261009/oab-9paginas-preparado.php`:
sem argumento de execução autorizada, somente valida critério/config e encerra antes da rede.
Execução proposta isola cache array, limita nove páginas/uma tarefa, não grava cliente/fila
nem altera teto 40; middleware impede a reabertura da busca pelo proxy após a primeira página,
antes de fallback. Segunda tarefa lança exceção. Sintaxe PHP e modo sem rede aprovados;
**nenhuma busca paga executada** e isso não constitui homologação da descoberta.

## Pesquisa de jurisprudência — contrato positivo em 10/10/2026

Usuário aprovou custos para continuar. Entrada `GET ConsultaJurisprudencia?PaginaAtual=1`,
mesma sessão residencial do ponto `tjgo_projudi_processos`, sitekey lido do form,
Turnstile no campo `g-recaptcha-response`. POST da própria origem com `PaginaAtual=2`,
`PosicaoPaginaAtual=0`, `Texto=ICMS`, número/serventia/usuário/datas vazios,
`Id_Instancia=0`, `Id_Area=0`, `Id_ServentiaSubTipo=0`, `Localizar=Consultar`.
Resposta positiva: dez blocos `conteudoTexto ementa`, cada um com CNJ, órgão,
magistrado, data de julgamento e link `abrirArquivo('ConsultaJurisprudencia', '<ID>')`.
313 páginas anunciadas; `PosicaoPaginaAtual=1` reusa token/jar, trouxe dez ementas.
Não homologar filtros não exercitados, todos os graus, total histórico ou integralidade.

JS público `/js/ConsultaJurisprudencia.js?v=0.0.7` gera POST para
`ConsultaJurisprudencia?PaginaAtual=1&Id_Arquivo=<ID do link>&g-recaptcha-response=<token>`.
Um link real retornou PDF HTTP200/70.962 bytes/16 páginas, CNJ do primeiro resultado
confirmado no texto. Não enumerar IDs, retornar HTML como PDF nem tratar links como garantia
prévia de acesso. Consulta por CNJ de controle retornou zero ementas; sem negativa histórica.
Pesquisa/download comprovados tecnicamente, ainda sem conector/entrega de jurisprudência no produto.

OAB do arquivado: páginas 1–9 em duas sessões autorizadas entregaram 101 públicos únicos,
todos Ativo/25 linhas restritas excluídas, sem controle. Filtros limpos preservados;
descoberta arquivada não homologada, snapshot único não comprovado. Custo novo total da
rodada: quatro tarefas/R$ 0,12 estimados de solver. Provas/ledger no diretório do tribunal.

<a id="entrega-de-documentos-na-ficha--10102026"></a>

## Entrega de documentos na ficha — 10/10/2026

GET autenticado `/app/processos/{id}/documentos-tjgo` lista as movimentações com links públicos reais; `?movimento=<ID confirmado>` lista somente arquivos válidos/liberados. GET `/app/processos/{id}/documento-tjgo?movimento=<ID>&arquivo=<ID>&formato=pdf|html|recibo` reabre ficha/lista e confere propriedade do processo, CNJ GO, sigilo e permissões antes do download. IDs nunca enumerados; hash/usuário interno não enviados à view. Throttles 20/10 por minuto.

Sem solver, proxy pago, cobrança, persistência ou consulta automática ao abrir a ficha. PDF exige tipo/cabeçalho real; CMS exige envelope medido. Original HTML aceita exclusivamente redirecionamento HTTPS institucional `projudi-AAAA-prd.s3.tjgo.jus.br`, caminho medido, sem segundo redirect; baixado como anexo com `nosniff`/CSP sandbox, sem executar HTML. Respostas privadas/no-store. Falha503 não é ausência documental.

Serviço positivo em dois controles/três formatos e PDF real pelo controller; 31 testes/94 asserções. Interface revisada nos dois temas/desktop/celular usando parciais reais e respostas sintéticas. Sem garantia de todos os arquivos, cadeia/revogação, documentos restritos, originais PROAD ou jurisprudência integrada. [Provas](projudi-smokes.md#2026-10-10--entrega-documental-publica-sem-custo).

<a id="descoberta-explicita-de-arquivados--10102026"></a>

## Descoberta explícita de arquivados — 10/10/2026

`status_processo=arquivado` implementado no provider e transmitido por `TjgoProjudiProcessosFonte::params` para documento/OAB. Critério distinto, sessão/cache separados da busca sem filtro. Não unir silenciosamente resultados, repetir cobrança ou alterar teto/checkpoints da fila. Nome/número com filtro são recusados antes da rede.

Antes do solver, mesma sessão residencial lê `/ProcessoStatus?AJAX=ajax&Passo=1&PaginaAtual=2&nomeBusca1=Arquivado&PosicaoPaginaAtual=0&tempFluxo1=undefined&tempFluxo2=undefined`. JSON real: Arquivado id2/desc2=1; provisório id4/desc2=3. O parâmetro é **desc2**, obtido em runtime por rótulo exato e único, não o ID. Ausência/ambiguidade/falha encerra antes do captcha. POST mantém o critério consentido e acrescenta `ProcessoStatus=Arquivado`, `ProcessoStatusCodigo=<desc2>`.

OAB completa: 14/14 páginas na mesma sessão, 151 CNJs públicos únicos, 53 restritos excluídos, zero fichas truncadas; 133 fichas atualmente Arquivado/18 em outros estados, controle conhecido recuperado na página2. Não forçar Arquivado a todos: a consulta da origem também trouxe fichas atualmente ativas. É integralidade desse recorte anunciado, não de toda carteira/acervo.

CNPJ consentido: primeira página/5.418 anunciadas, 15 arquivados públicos confirmados por fichas, incluindo controle selecionado/confirmado antes da repetição pelo provider final. Relação traz `<font color="red"> (ARQUIVADO) </font>` após o CNJ; parser anterior descartava todas essas linhas. Corrigido para aceitar essa anotação exata sem atribuir status por conta própria. Reparse gratuito confirmou 15/15 por CNJ; nova busca do provider confirmou controle. Documento não exposto independentemente na ficha: vínculo pela busca consentida/cadastro, sem inferir identidade civil apenas de nome.

122 testes/628 asserções e Pint. Provas privadas/ledger. Carteira automática padrão mantém filtro vazio; critério novo não foi acrescentado à UI/API pública nem às fases/checkpoints da fila. Integração automática de ambos os recortes e CPF arquivado com controle positivo continuam pendentes. Custos aprovados; nenhuma fonte/card/gate/preço novo.

CPF cadastrado consentido também testado com critério explícito: vazio nessa consulta, sem controle positivo PF ou negativa histórica. Formatos públicos sem recibo e sem original HTML reconhecido não recebem link HTML presumido; a view informa formato ainda indisponível.

## Consulta de teste admin — 11/10/2026

GET `/app/admin/tjgo` sem chamada à origem; POST `/app/admin/tjgo/consultar` restrito por EnsureAdmin, CSRF e throttle6/min. Campos `tipo=oab|documento`, `alvo`, `recorte=padrao|arquivado`, `pagina=1..40`. OAB validada UF+número+N/A/B/S, documento com dígitos verificadores. `AdminTjgoTesteController` chama provider existente; sem gravar acervo/saldo, fila ou expor hash/IDinterno/evidência. Lista filtra restritos/fichas rasas; JSON privado/no-store. Arquivados é critério explícito; não agrega silenciosamente busca padrão. Paginação pode reutilizar sessão ou gerar nova despesa, estimativa exibida. Endpoint interno do admin com sessão, não API comercial por token.

49 testes/225 asserções e Pint; formulário real/CSS/JS com respostas sintéticas revisado em claro/escuro e desktop/celular. Provas no ledger. Jurisprudência fora desta etapa.

Teste admin relatado em12/10: padrão e arquivados devolveram recortes distintos; situação qualificada de arquivamento e grau2 preservados. Página2 arquivada mostrou estimativa de solverR$0,03: sinal de nova tarefa segundo provider, não prova reuso gratuito nem explica sozinho a expiração/fallback. Sem novo diagnóstico de sessão ou alteração de critérios nesta conferência.

### Consulta sequencial admin — 13/10/2026

Botão todas usa o mesmo POSTpor página e critérios congelados durante execução. Sempre inicia1, atémin(total,40), intervalo mínimo11s entre inícios para throttle6/min. Exige sucesso/página exata/total inteiro/lista/restritos inteiros/zero truncadas; falha encerra sem retries automáticos e preserva resultados. Total alterado encerra/pede reinício, sem certificar snapshot. Acumula CNJs únicos/custo positivo reportado; não renderiza HTML da origem. Parar aguarda resposta atual; Continuar retoma próxima página na mesma tela. Trocar alvo/recorte ou execução anterior de página única inicia outra sequência. Navegação para fora interrompe após pedido em andamento, sem continuar coleta em segundo plano. Memória somente da tela, não checkpoint persistido. Mantidos teto/fila/gates/preços/JSON/admin/CSRF, sem importação automática.

## Integração da carteira e API — 13/10/2026

`CarteiraTribunalOab` usa `monitoramento_oab.tjgo_incluir_arquivados` (padrão true; env `TJGO_CARTEIRA_INCLUIR_ARQUIVADOS`). Checkpoint `carteira_tjgo` versão2 inicia em arquivados, muda para padrão página1 após concluir o primeiro recorte e conclui apenas após ambos. Estado por recorte guarda total/página/restritos. Quatro páginas por execução e teto conjunto40; total alterado, ficha truncada, número inválido/outro tribunal ou falha preservam vínculos recebidos e não carimbam conclusão. Deduplicação por conta/CNJ sem substituir metadados existentes. Checkpoint anterior reinicia recortes sem apagar vínculos. Não homologa carteiras acima do teto nem acesso a linhas restritas.

(Superado em 03/12/2026 pelas APIs por grau, `EspecificacaoProcessosTjgoBase`.) `EspecificacaoProcessosTjgo` registrava `processos-tjgo` no catálogo integrável, beta, mesma chave `tjgo_projudi_processos`. `POST /v1/orcamento/processos-tjgo` estima; `POST /v1/consultas/processos-tjgo` devolve202/protocolo, exige Bearer/escopo, conta liberada e Idempotency-Key; acompanhamento pelo GET genérico. `cpf_cnpj` válido obrigatório, `pagina` opcional1–40/padrão1 e `status_processo` opcional `arquivado`. Uma página por chamada, cobrança comum da fonte/conta; sem varredura automática, OAB ou CNJ neste contrato de API. Controllers validam recorte/página antes dos efeitos; fila recebe os mesmos campos. Documentação em `/app/apis/processos-tjgo`.

SEEU é origem nacional separada: [contrato público observado](../cnj/README.md#consulta-publica-seeu--13102026). PJ1 em PJD exigiu Número do Requerimento (Guia) após POST real/reCAPTCHA; resposta não é certidão nem prova pagamento. Seis negativas automáticas permanecem a entrega comprovada; guia/atendimento/PDF PJ1 ainda precisam de homologação.

- [x] Carteira com ambos os recortes e API por documento implementadas/testadas.
- [ ] Smoke autenticado da execução API em produção, carteira ao vivo da inscrição própria e controle positivo arquivado PF.
- [ ] Conector público SEEU, ficha/atos/permissões e certidões dependentes de guia; jurisprudência fora desta etapa.

Log13/10/2026: carteira/API entregues com limites; investigação SEEU e exigência de guia PJ1 registradas no ledger, sem concluir toda a cobertura.


### Continuação além de40 — atualização posterior em13/10/2026

O coletor de carteira TJGO não aplica mais `MAX_PAGINAS=40`: cada job processa até quatro páginas e agenda continuação até o total anunciado de cada recorte. Checkpoints `limitada=true` retomam exatamente a próxima página registrada, sem apagar vínculos ou reiniciar recortes já concluídos. Total alterado interrompe antes de gravar a página; modo padrão agora também exige total estável. Falha/truncamento/sigilo continuam sem concluir. A constante40 segue exclusiva dos outros coletores; contratos API/admin não foram ampliados nesta alteração.

21 testes/136 asserções passaram; percurso acima de40 e retomada comprovados com respostas simuladas. A remoção do teto não homologa snapshot integral, origem real ou importação em produção. Provas e pendências na ficha; custo novoR$0.


## Carteira pela fila: completo e travessia acima de 40 — 14/10/2026

Contrato do coletor vigente mantido: dois recortes, quatro páginas por job, sem interrupção fixa de 40; total estável obrigatório em cada recorte e checkpoint transacional. `BuscarCarteiraOabJob` foi executado por `queue:work database --once` com continuação real, código final e origem real. Isolamento em banco exclusivo; entitlement aberto somente no ensaio para o administrador copiado, não concede benefício ou altera plano em produção.

GO72924A (controle histórico, não inscrição do usuário): 23 páginas (14 arquivadas+9 padrão), 252 CNJs únicos/78 linhas restritas; checkpoint final concluído/última busca preenchida. Dois Turnstile/R$ 0,06 estimados. Mesmo recorte do replay histórico, agora verificado pela origem/fila.

GO47081A (controle público de alto volume, não inscrição do usuário): 52 páginas arquivadas/1.516 anunciadas, 723 vínculos/57 restritas, uma tarefa/R$ 0,03 estimados. Operador encerrou apenas o job pendente no banco exclusivo após o limite do ensaio; produto sem teto e carteira não concluída. Novo processo/fila retomou exatamente 53–56: 60 CNJs adicionais, 783 vínculos, próxima57, zero falhas; uma tarefa/R$ 0,03 estimados. Sessão cacheada em array não sobrevive ao processo: captcha novo esperado nessa retomada; checkpoint de banco sobreviveu. Não chamar o recorte grande de carteira completa nem reiniciar silenciosamente seu snapshot.

Provas por página/recorte, checkpoint/filas e manifest final em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-fechamento-20261014/{carteira-completa,carteira-acima40,carteira-retomada}/`. Nenhum vínculo OAB em produção, identidade civil presumida ou débito de cliente. CPF positivo permanece sem controle vinculado; fonte/consulta/API e suas faixas próprias preservadas.

## Ficha única por documento — 14/10/2026

O POST por CPF com apenas um resultado pode devolver diretamente a ficha, sem tabela de relação. O provider anteriormente reconhecia esse formato somente para número e devolvia retry na busca documental. Agora aceita ficha direta por CPF/CNPJ na página1, exigindo CNJ completo TJGO, declaração explícita de acesso público, situação, grau1/2 e movimentos. Sigilo, campos insuficientes ou ficha única repetida em página superior continuam retry, sem acervo parcial. Consulta por número mantém a conferência do CNJ solicitado; nomes e OAB não ganharam modalidade nova.

A ficha conserva a situação atual publicada, inclusive Ativo quando a busca usa critério arquivado; não converter o filtro em status dos autos. Página única informa `paginas=1`, zero restritos/truncadas e evidencia o POST documental. Vínculo demonstrado pelo critério de consulta, sem afirmar validação cadastral independente de identidade civil.

CPF informado pelo usuário: recorte arquivado vazio; busca padrão retornou uma ficha pública Ativo, sem positivo arquivado. Execução final do provider corrigido confirmou CNJ, polos, grau e movimentos. Provas mascaradas e ledger nesta pasta do tribunal; 83 testes/407 asserções e Pint aprovados. Sem alteração de UI, oferta, cadastro de cliente ou importação em produção.


## Consulta por grau — 03/12/2026

Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º grau, cada uma cobrada; no TJGO, abrindo
todas as fichas. Venda na tela e na API por `tjgo_projudi_processos_primeiro_grau` e `tjgo_projudi_processos_segundo_grau` (`processos-tjgo-primeiro-grau`,
`processos-tjgo-segundo-grau`; a `processos-tjgo` saiu, só a conta admin a chamava). A combinada
`tjgo_projudi_processos` segue como motor interno: monitoramento, vigilância, carteira OAB, relatórios
e busca nacional, numa chamada.

- Slugs `projudi_tjgo/tjgo/primeiro-grau` e `/segundo-grau`; sem sufixo é a combinada.
- A relação não marca instância. A página N do grau é a N-ésima **janela fixa** de `janela_por_grau`
  páginas da relação (padrão 10, 150 processos; `PROJUDI_TJGO_JANELA_POR_GRAU`).
- **Ficha de todas as linhas pela rota pública por número** (`GET BuscaProcesso?PaginaAtual=2&ProcessoNumero=`),
  em rodadas de 5, sem captcha e sem proxy: 15 de 17 em 3,1 s, contra ~25 s por 15 no residencial. A ficha
  que ela não abre vai pelo residencial até `fichas_residenciais_por_janela` (8); acima disso a linha sai
  sem grau, contada em `processos_sem_grau` e dita no card. Motivo do teto: 127 a 287 KB por ficha, com
  proxy a ~R$ 38/GB; 60 fichas custariam ~R$ 0,50, mais que o preço da API.
- Juiz e relator pelo `ResponsaveisPublicosTjgo` (R$ 0), só de quem é entregue.
- **Pertencimento:** no TJGO o recurso corre nos autos de origem, com o mesmo número. 2º grau = está no
  tribunal, já foi julgado lá ou tem recurso distribuído a órgão dele. 1º grau = tudo que nasceu em comarca
  ou juizado, inclusive o que está na Turma Recursal; só a originária do tribunal fica de fora. O processo
  que subiu aparece nos dois: deixá-lo em um só daria falso "nada consta" no outro.
- A leitura fica guardada por `sessao_ttl_min` (15 min) para o **outro** grau: as duas consultas pagam um
  captcha, inclusive no nada consta, e as duas levam a evidência da origem (o job arquiva a página como prova).
  O mesmo grau pedido de novo lê a origem de novo.
- Nenhum do grau e ficha sem abrir = `retry`, sem cobrar; nenhum do grau com mais páginas = `Indeterminado`.

- [x] Prova em produção das duas consultas, com e sem processo, com OK do Felipe (03/12/2026, 2 Turnstiles,
  R$ 0,06): [ledger](projudi-smokes.md).

## Complemento autenticado PDPJ — 15/10/2026

Acesso humano gov.br/certificado concluído. O controle público Projudi `5582515-22.2022.8.09.0011` foi consultado no portal PDPJ geral: total1, TJGO, sigilo0,157 movimentos. A medição não compara integralidade entre origens nem muda o roteamento Projudi existente. Consulta criminal abriu formulário SEEU autenticado, sem consulta documental. Contrato próprio, caminho correto de entrada, encadeamento e pendências ficam no [CNJ](../cnj/README.md#pdpjjusbr-autenticado--15102026); não duplicar provider/card TJGO. [Ledger](projudi-smokes.md#2026-10-15--controle-tjgo-no-pdpj-autenticado).
