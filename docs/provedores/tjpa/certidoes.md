---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjpa, certidao, contrato]
---

# TJPA — portal de certidões: contrato medido

[Visão geral](README.md) · [Fontes](fontes.md) · [Estados](../tribunais/estados.md)

> **Medido em 02–03/11/2026 por leitura (Chrome honesto + bundle + GET público). Custo R$ 0,00,
> nenhuma emissão.** Contrato de transporte e inventário, não prova de emissão.

## 1. A revenda vê um pedaço pequeno da origem

A InfoSimples revende `tribunal/tjpa/cert-criminal`, e a doc pública dela descreve **só criminal,
só PF**, exigindo `rg` + `orgao_emissor_rg` + `uf_emissor_rg` + `nome_mae` + `endereco` — campos
que não derivam do documento e quase nunca estão no cadastro.

A origem faz **muito** mais. É o §2.1 de
[`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md)
outra vez: ausência de slug é ausência de revenda, não de origem.

## 2. O canal

`https://portal-certidao.tjpa.jus.br/` — SPA Angular, **200 em 0,37 s**, sem login na entrada.
Versão declarada no rodapé: 25/09/2026. Não é linkado no HTML estático do portal institucional:
foi preciso renderizar `www.tjpa.jus.br/PortalExterno/` para achar.

## 2.1 🔴 O fluxo tem DUAS telas, e a de emissão não é a porta

Medido em 03/11 e **corrige a leitura da véspera**: `/emissao-certidaoCnpj` é a tela de
**conferência**, não a de entrada. Aberta direto, ela vem vazia e com o campo de CNPJ
**`disabled`** — nada é digitável ali, e qualquer robô que comece por essa rota trava em silêncio.

| Etapa | Rota | O que tem |
|---|---|---|
| **1 — porta** | `/solicitacao-certidao` | escolha CPF ⁄ CNPJ, campo **Número do Documento** (+ data de nascimento quando CPF), **hCaptcha**, botão **Pesquisar** |
| **2 — conferência e emissão** | `/emissao-certidaoCnpj` (PJ) ou `/emissao-certidao` (PF) | dados já preenchidos pela etapa 1, **documento travado**, selects de **Natureza** e **Tipo**, botão **Emitir Certidão** |

🔴 **O hCaptcha existe e está na etapa 1**, não no submit: a tela traz `h-captcha-response` (e um
`g-recaptcha-response` ao lado). O sitekey do bundle é `249c0bf6-bf70-4726-9b98-c4b83a30561e`.
Isso **derruba a leitura de 02/11** de que não haveria captcha — não havia *nas telas de emissão*,
porque o captcha é cobrado antes. Custo por certidão: **1 hCaptcha**, e o CapSolver só o resolve
**com proxy**, com o token amarrado ao IP ([[project-captcha-corrida-nao-cascata]]).

⚠️ **Ressalva da própria origem, para o card:** *"Caso o sistema apresente divergência em dados
cadastrais do CPF/CNPJ em relação aos dados em nossa base de dados processuais, será necessário
dirigir ao Fórum mais próximo, munido de cópia e original de comprovante de residência e documento
de identificação com foto."* Ou seja, divergência cadastral derruba a emissão online — e é um
desfecho a distinguir de "tem processo".

## 3. Catálogo, por GET público (medido 03/11/2026)

`GET /api/portalcertidao/dadosbasicos/naturezacertidao` → 200 em 0,13 s:

| id | natureza |
|---|---|
| 1 | Cível |
| 2 | Criminal |
| 3 | Eleitoral |
| 4 | Atividade Jurídica |

`GET /api/portalcertidao/dadosbasicos/tipocertidao?idPapelUsuario=0` → cada tipo traz
`naturezaCertidaoDto` e `grupo`:

| id | tipo | natureza |
|---|---|---|
| 2 | Distribuição de **INTERDIÇÃO** | Cível |
| 3 | Distribuição de **INVENTÁRIO** | Cível |
| 4 | Distribuição de **FALÊNCIA E RECUPERAÇÃO JUDICIAL** | Cível |
| 5 | Distribuição de **FEITOS DE FAMÍLIA** | Cível |
| 7 | Criminal de distribuição de feitos (jurisdicionado) | Criminal |
| 8 | Criminal **negativa** | Criminal |
| 11 | Judicial criminal | Criminal |
| 6 | **FAC** — folha de antecedentes criminais | Criminal |
| 25 | Para fins **eleitorais** | Eleitoral |
| 22 | Exercício de atividade jurídica | Atividade Jurídica (do advogado, fora do dossiê) |

Os recortes cíveis — interdição, inventário, falência e família — são exatamente os que o dossiê
usa. O leque é mais largo que o do TJBA.

## 3.1 A API inteira, extraída do bundle (03/11/2026) — 33 endpoints

Base `/api/portalcertidao/`. Os que interessam ao dossiê:

| Endpoint | Papel |
|---|---|
| **`dadosusuario/validar-hcaptcha`** | 🔴 valida o hCaptcha **num endpoint próprio**, como o `/captcha/validar` do TJPE — a tela troca o token do widget por um aval do servidor antes de pesquisar |
| `certidaoCivel` · `certidaoCriminal` · `certidaoEleitoral` | emissão por natureza |
| `certidaoCartorioProtesto` · `cartorio-protesto` | ⚠️ **certidão de cartório de protesto pelo TJPA** — fora do inventário de certidão judicial, mas é fonte vendável e ninguém tinha visto |
| `certidaoProcesso` | certidão por processo |
| `certidaoAdvocacial` | do advogado (fora do dossiê) |
| `dadosbasicos/{naturezacertidao,tipocertidao,modelocertidao,tipodocumento}` | catálogos, abertos a GET |
| `protocolo/{novo,movimento,pendencia,finalizacao,manifestacao,com-documentos}` | trilha de análise assíncrona |
| `*Interna`, `analistas/*`, `dashboard/supervisor`, `filtros/*`, `dadosusuario/autenticar` | área interna do tribunal, não nossa |

A existência de `certidaoCivel`, `certidaoCriminal` e `certidaoEleitoral` separados bate com as
naturezas do catálogo, e `protocolo/novo` confirma que parte do fluxo é assíncrona.

## 3.2 🟢 O PORTÃO ABRE — provado em 03/11/2026, 1 solve

A pergunta que decidia a viabilidade do PA era se a origem aceita um token de **solver**. Aceita:

```
POST /api/portalcertidao/dadosusuario/validar-hcaptcha
{"token": "<token do 2Captcha>"}

→ 200 {"success":true,"hostname":"tjpa.jus.br","credit":false,
       "score":null,"challenge_ts":"2026-11-03T05:50:57.000000Z","error-codes":null}
```

Detalhes que valem contrato:

- **O campo é `token`, não `response`.** Com `{"response": …}` a origem devolve **400** e
  `error-codes: ["missing-input-response"]` — o mesmo erro do corpo vazio, o que engana: parece
  token ausente, e é só nome de campo errado.
- **O endpoint é repasse do siteverify do hCaptcha** (devolve o envelope cru: `hostname`, `credit`,
  `score`, `challenge_ts`, `error-codes`).
- `score: null` → hCaptcha **clássico**, não Enterprise. Sem score para nos reprovar.
- 🟢 **O token NÃO é amarrado ao nosso IP.** O solve foi pedido ao 2Captcha declarando o proxy
  residencial, mas a validação partiu do **datacenter** (`179.199.144.223`) e passou mesmo assim —
  o TJPA não envia `remoteip` ao siteverify. **O robô do PA não precisa de egresso residencial**,
  ao contrário da cicatriz do CJE/TJRJ ([[project-captcha-corrida-nao-cascata]]), que vale para o
  Rio e não se generaliza.
- Tempo do solve: **29 s**, token de ~2,2–2,5 mil caracteres.

Ambiente da SPA, do próprio bundle: `endpointBff:"/api"`, `exigirCaptcha:true`,
`hcaptchaSiteKey:"249c0bf6-bf70-4726-9b98-c4b83a30561e"`.

## 3.3 🎯 O FLUXO COMPLETO, capturado em 03/11/2026 — sem emitir nada

Dirigi a tela com o captcha já resolvido e **abortei o POST de emissão na saída**: a requisição foi
montada pela própria página e registrada aqui, e nunca chegou ao tribunal.

### Como a etapa 1 realmente funciona (e não é o que parecia)

🔴 **A pesquisa não consulta nada.** O botão `Pesquisar` **não faz chamada de rede**: ele só navega,
levando o documento no `history.state` — medido: `{"data":{"numCNPJ":"63112970000107"}}`. Para PJ o
tribunal **não busca a Receita**: a razão social chega vazia e é **digitada pelo solicitante** (daí
os campos editáveis na conferência). O `consultarCertidaoExistente` → `mni/receitafederal` do bundle
não entra neste caminho.

🔴 **Nenhum `validar-hcaptcha` disparou.** O hCaptcha da etapa 1 é barreira **de tela**; o portão de
servidor que medimos no §3.2 existe, mas a página não o chama nesse ponto.

### Pré-checagem — grátis, sem captcha, sem auth

```
GET /api/portalcertidao/protocolo/validar-criacao?nrDocSolicitante={doc}&idTipoCertidao={id}
→ 200 {"data":{"bloqueado":false,"idProtocolo":null,"message":null}}
```
É o **equivalente do `DUPLICATA_NA_ORIGEM`**: diz se já há protocolo para aquele documento e tipo,
**antes** de gastar. Medido em 0,19 s para os tipos 4 e 1, com o CNPJ da casa.

### Emissão — o corpo exato

```
POST /api/portalcertidao/certidaoCivel
{"nomePessoa":"F. D. D. SERVICOS LTDA","tipoDocumento":"CNPJ","documento":"63112970000107",
 "endereco":"não informado","nmMaeSolicitante":"","nmPaiSolicitante":"","idTipoCertidao":4,
 "nomeFantasia":"","idEstadoCivil":1,"idNacionalidade":1,"tpParticipacao":1,
 "segredo":false,"arquivado":false,"idModeloCertidao":1}
```

Detalhes que só a captura dá:
- `endereco` vai como **`"não informado"`** quando vazio — string literal, não nulo.
- Campos de PF (`nmMaeSolicitante`, `nmPaiSolicitante`, `nomeFantasia`) viajam **vazios** no PJ.
- `idEstadoCivil: 1`, `idNacionalidade: 1`, `tpParticipacao: 1`, `idModeloCertidao: 1` são
  **defaults** que a tela manda sempre.
- ⚠️ **Não há token de captcha no CORPO.** Os cabeçalhos desta requisição não foram registrados —
  **confirmar antes de afirmar que a emissão é livre de captcha.** Se for, o custo por certidão do
  PA cai para **R$ 0,00**.

### Tipos oferecidos ao PJ cível — são dois

O catálogo tem dez, mas a tela de PJ cível só oferece **"CERTIDÃO DE DISTRIBUIÇÃO DE FALÊNCIA E
RECUPERAÇÃO JUDICIAL"** (`idTipoCertidao: 4`) e **"CERTIDÃO DE DISTRIBUIÇÃO DE FEITOS CÍVEIS"**.
E a natureza, para PJ, é só **Cível ou Criminal** — o bundle filtra `id === 1 || id === 2`.

### A receita de automação que funcionou

🔴 **Injetar o token na textarea não dirige o form; substituir o widget, sim.** O que passou:
bloquear `hcaptcha.com` por interceptação e instalar, com `evaluateOnNewDocument`, um stub de
`window.hcaptcha` cujo `render()` chama `opts.callback(token)` com um token **real** de solver.
Aí o Angular registra, o botão vale de verdade e a tela navega.

⚠️ E escolher `p-dropdown` **por rótulo, nunca por índice**: o de Tipo só popula depois que a
Natureza é escolhida, e por índice eu peguei o mesmo dropdown duas vezes.

## 3.4 🟢 EMISSÃO REAL — autorizada por Felipe em 03/11/2026, alvo nosso, 1 chamada

```
POST /api/portalcertidao/certidaoCivel        (idTipoCertidao 4 — falência e recuperação judicial)
→ 200 {"data":{"cdTpCertidao":"1","endereco":"não informado","idSolicitacao":487297,
       "mensagem":"Processo(s) encontrado(s). A solicitação para este tipo de certidão
                   passará por análise.","erro":1.0}}
```

### 🟢 A emissão NÃO exige captcha — custo de solver ZERO

Os cabeçalhos da requisição, registrados: `content-type`, `accept`, `origin`, `referer`,
`user-agent`, `sec-ch-ua*` e um **`cookie`** de sessão/afinidade (mais os do Google Analytics).
**Nenhum token de captcha, em nenhum cabeçalho nem no corpo.**

O hCaptcha da etapa 1 é barreira **de tela**, e só. Quem chega à conferência com o cookie de sessão
emite sem pagar solver. **Custo por certidão no PA: R$ 0,00** — nem provedor, nem solver, nem
(pelo que a tela declara) custas.

### 🟢 E a origem DISTINGUE recusa-por-processo de recusa-por-erro

É o ponto em que o PA se separa do PE. A resposta traz **`erro: 1.0`** e a mensagem textual
**"Processo(s) encontrado(s)"**, e a tela seguinte (`/informacao-analise`) diz:

> Certidão não pode ser gerada automaticamente. Mas não se preocupe! Você pode solicitar a emissão
> da certidão de forma gratuita através da Central de Certidão do Tribunal.
> **Prazo: 5 dias úteis para análise.**

Ou seja, o desfecho é **nomeado**: não é um `false` mudo de 17 bytes como o de Pernambuco. Com um
desfecho nomeado, a trava do §5 de
[`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md)
é satisfeita e o **nível B fica viável** — desde que se confirme que um alvo limpo recebe o
documento na hora (nível A), o que ainda não foi medido.

⚠️ **Não se conclua daqui que a casa tem processo no Pará.** O tribunal não valida a razão social
contra a Receita (§3.3): ela é digitada e viaja no corpo, então o casamento pode ser **nominal**,
e `F. D. D. SERVICOS LTDA` é nome genérico. O mesmo risco de homonímia do TJRS.

### O passo que NÃO foi dado

A tela oferece **"Protocolar Solicitação"**, que abre o pedido na Central de Certidão para análise
humana (provável `POST protocolo/novo`). **Não cliquei** — protocolar é ato, e a autorização era de
uma emissão. Fica como próximo passo, se interessar a trilha assíncrona.

`idSolicitacao: 487297` identifica esta tentativa na origem.

## 4. Os dois formulários

### PJ — `/emissao-certidaoCnpj` 🟢 o caminho barato

⚠️ Chega preenchida pela etapa 1; **o campo de CNPJ vem `disabled`** (é `p-inputmask` dentro de
`P-INPUTMASK`, com o atributo `disabled` no próprio input).

| Campo | `formcontrolname` | Obrigatório |
|---|---|---|
| CNPJ | (input sem `fc`, **travado**) | vem da etapa 1 |
| Razão Social | `razaoSocial` | ✅ |
| Nome Fantasia | `nomeFantasia` | — |
| Endereço | `endereco` | — |
| Natureza da Certidão | select | ✅ |
| Tipo de Certidão | select | ✅ |

**Só CNPJ e razão social.** Os dois derivam da cadastral gratuita, então a fonte roda para
qualquer CNPJ — sem a parede de RG/filiação que mata o PF.

### PF — `/emissao-certidao` ⚠️ pesado

`cpf`, `nomePessoa` ✅, `nomeMae` ✅, data de nascimento ✅, naturalidade ✅, estado civil ✅,
nacionalidade ✅; `nomePai`, `possuiFantasia`/`nomeFantasia`, `numCEP` e `endereco` opcionais.

Mesma parede do TJPE e da revenda: nome da mãe, nascimento, naturalidade e estado civil não
derivam do documento. **PJ primeiro; PF só com perfil durável enriquecido.**

## 5. O que ainda NÃO se sabe

- **Se um alvo LIMPO recebe o PDF na hora** (nível A). O nosso caiu em "processo encontrado", que
  prova a distinção mas não prova a entrega. Falta um alvo nosso sem histórico no PA.
- O que o PDF traz e qual a ressalva do documento — só com uma emissão que conclua.
- A granularidade (estadual ou por comarca).
- Se cobra, e se é estadual ou por comarca.
- Se é síncrono: a existência de `/acompanhar-analise` e `/documentos-analise` sugere que **parte**
  das modalidades passa por análise humana.
- A ressalva — o que a certidão não cobre. Obrigatória antes de qualquer card.

## 6. Próximo passo

O contrato está completo o bastante para escrever a fonte: pré-checagem grátis, corpo exato da
emissão, catálogo, naturezas e tipos por pessoa. **Falta uma emissão autorizada em alvo nosso**,
que responde de uma vez: se há captcha no envio, se cobra, qual o prazo, o que o PDF traz e qual a
ressalva. Antes dela, nada vira fonte.

## 6.1 🔴 Por que a tela não submeteu, e a lição que fica

> ⚠️ **Superado pela §9 (03/11, mais tarde).** O contorno proposto aqui — *stub* do
> `window.hcaptcha` com um token COMPRADO — deixou de existir no mesmo dia: CapSolver e
> 2Captcha tiraram o hCaptcha do catálogo. O caminho que funciona não compra token: vence o
> desafio na própria aba. Leia a §9 antes de agir por esta seção.

Em 03/11 o ciclo da etapa 1 foi até o fim **menos o submit**: ponte residencial de pé (egresso
confirmado), toggle CNPJ clicado, máscara aceita na primeira tentativa, 2Captcha devolveu o token
de hCaptcha (2.476 caracteres), token injetado nas duas textareas (`h-captcha-response` e
`g-recaptcha-response`) e o botão **Pesquisar habilitou**. O clique, porém, **não disparou
requisição nenhuma** ao portal.

**Escrever o token na textarea não dirige um formulário Angular.** O componente escuta o
*callback* do widget do hCaptcha, não o valor do campo; o `input`/`change` que disparei atualiza o
DOM e nada mais, e o form continua inválido por dentro mesmo com o botão pintado de habilitado.
Vale para qualquer SPA com captcha: ou se aciona o callback do widget, ou se fala com a API por
baixo. Aqui o caminho por baixo existe e tem nome: `validar-hcaptcha`.

⚠️ **Custo desta lição: 1 solve de hCaptcha (~R$ 0,02).** Nenhuma emissão, nenhuma pesquisa
chegou ao tribunal.

⚠️ Dois aprendizados de automação que já custaram execuções aqui:
1. **O host se chama `portal-certidao`**, então filtrar requisição por "certidao" na URL inteira
   casa todo POST do site — na primeira tentativa isso abortou as chamadas de boot e quebrou a
   página. Filtrar pelo *path*, e armar o gatilho só depois do clique.
2. **Começar pela rota de emissão não funciona**: ela vem com o documento travado.


## 7. Dados reais da pessoa física — revisão de 31/12/2026

Na medição de 03/11, a tela recusou nome, nome da mãe, data de nascimento e estado civil
vazios. Naturalidade e nacionalidade já vinham preenchidas com **Pará** e **BRASIL**.
Esses valores descrevem a tela inicial. Só os dados declarados pelo solicitante identificam
a pessoa para a emissão.

| Pessoa | Requisitos de alvo |
|---|---|
| **PJ** | CNPJ numérico (`documento`) e `razao_social` da cadastral. |
| **PF** | CPF (`documento`), `nome`, `nome_mae`, `birthdate`, `estado_civil`, `nacionalidade` e `uf_nascimento`. |

Para CPF, informe a sigla da UF de nascimento, mesmo para quem nasceu no Pará. A UF do
imóvel e a do domicílio são independentes. A consulta aceita `Brasileira` ou `Brasileiro`,
independentemente da caixa. Faltam medições das opções para outras nacionalidades.

## 8. Estado ao fechar a frente — 03/11/2026

| Peça | Situação |
|---|---|
| Canal e fluxo de duas telas | ✅ medido |
| Catálogo: 4 naturezas, 10 tipos | ✅ por GET público |
| API: 33 endpoints | ✅ extraída |
| Pré-checagem `validar-criacao` | ✅ grátis, sem captcha, sem auth |
| Corpo exato da emissão | ✅ capturado |
| Emissão real | ✅ feita em alvo nosso, autorizada |
| **Custo por certidão** | ✅ **R$ 0,00** — emissão não leva captcha |
| **Distingue processo de erro** | ✅ desfecho **nomeado**, com mensagem e prazo |
| **Portão automatizado (hCaptcha)** | ✅ **vencido na nossa aba**, 2 rodadas, 85 s, R$ 0,049 (§9) |
| **Dropdowns de Natureza e Tipo** | ✅ abrem pelo rótulo interno `.p-dropdown-label` (§9.4) |
| **Nível A (PDF na hora)** | ✅ **PROVADO** — PDF com fé pública baixado na emissão (§10) |
| **Ressalva do documento** | ✅ capturada, 6 itens (§10.4) |
| **Granularidade** | ✅ **ESTADUAL**, 1º e 2º graus — não é por comarca (§10.3) |
| Porte para produção (módulo RPA + `resolverCoordenadas`) | ❌ só existe como rascunho de sessão |

**O que falta é um alvo limpo.** Não é incerteza de viabilidade: é uma emissão a mais, em CPF ou
CNPJ nosso sem histórico no Pará, que fecha nível A, ressalva e granularidade de uma vez.

## 9. 🟢 O PORTÃO AUTOMATIZADO — hCaptcha vencido na nossa aba (03/11/2026)

Esta seção substitui o §6.1. Lá a conclusão era "injetar token em textarea não dirige form
Angular", e o contorno proposto era um *stub* do `window.hcaptcha` com um token COMPRADO. Esse
caminho **morreu no mesmo dia**: CapSolver e 2Captcha tiraram o hCaptcha do catálogo, e a conta só
alcança um endpoint legado sem fila atrás. O caminho que funciona não compra token nenhum.

### 9.1 O desafio do TJPA não é a grade da JUCER

| | JUCER / gov.br | **TJPA** |
|---|---|---|
| DOM do desafio | 9 × `.task-image` em `.task-grid` | **um `canvas` 500×470**, zero `.task-image` |
| Resposta | índices de ladrilho | **lista de coordenadas** |
| Tarefa no 2Captcha | `GridTask` | **`CoordinatesTask`** |

🔴 Reusar o módulo da JUCER aqui devolve *"o hCaptcha não abriu desafio"* **com o desafio aberto na
tela** — ele procura ladrilhos que não existem. Medido às 19:41.

### 9.2 Girar é de graça; classificar é pago

O widget tem `.refresh.button` (35×35, ao lado do `info`). Censo de **8 giros gratuitos**:

| Enunciado | Frequência | Tratável pelo trabalhador? |
|---|---|---|
| "Por favor, clique nos elementos que são idênticos" | 3/8 | ✅ sim — é com ele que vencemos |
| "Clique em todos os laços fechados" | 3/8 | ⚠️ aceitável |
| "Clique no ícone que é diferente" | 1/8 | ✅ sim, **1 clique só** |
| "Clique no número que pertence a este grupo: 789" | 1/8 | ❌ **variante adversária** |

A adversária é uma foto coberta por barras verticais com dígitos escondidos. A corrida das 19:45
caiu nela e pagou **4 classificações sem vencer**. Recarregar até cair num enunciado tratável custa
**R$ 0,00**; pagar na adversária custa R$ 0,024 e ainda erra. **Ler o enunciado antes de pagar é a
economia mais barata deste contrato.**

### 9.3 As quatro armadilhas, todas pagas

1. 🔴 **Piso de bytes não basta — o sinal é HASH ESTÁVEL.** O canvas chega a 112 kB antes de
   completar, estabiliza em ~207 kB por volta de **2,4 s**, e **cai para 6-7 kB** em repintura
   periódica. Um piso de 40 kB deixa passar o quadro pela metade: a corrida das 19:46 pagou um
   recorte com o terço direito EM BRANCO. A guarda certa é **o mesmo hash visto duas vezes**, e
   não em quadros vizinhos — a repintura separa dois quadros bons com um ruim no meio, e exigir
   vizinhança nunca converge.
2. 🔴 **A assinatura da rodada é a IMAGEM, não o enunciado.** O mesmo texto se repete entre
   rodadas (o "789" veio 4 vezes seguidas), então detectar rodada nova por texto trava 40 s por
   volta esperando uma mudança que não vem.
3. 🔴 **`maxClicks` importa.** "Clique no ícone que é diferente" tem UMA resposta; sem o limite o
   trabalhador devolveu 2 e 3 pontos e derrubou a rodada.
4. 🔴 **O clique é `page.mouse` com jitter, em coordenada de página.** Evento sintético não carrega
   `isTrusted`, que é o que o hCaptcha pontua.

### 9.4 Os dropdowns cederam: é o RÓTULO INTERNO

O que não abria com clique na borda direita abre no `.p-dropdown-label` — o `span` do texto dentro
do componente. Cinco estratégias foram testadas em ordem; a primeira venceu nos dois dropdowns:

| Estratégia | Natureza | Tipo |
|---|---|---|
| **`.p-dropdown-label` (rótulo interno)** | 🟢 abriu | 🟢 abriu |
| `.p-dropdown-trigger` (seta) | não chegou a ser necessária | idem |

⚠️ **Correção do §3:** ao PJ a origem oferece **2 naturezas, não 4** — `Cível` e `Criminal`.
`Eleitoral` e `Atividade Jurídica` estão no catálogo geral mas não no formulário de CNPJ. Em
`Cível`, os tipos de PJ são 2: `CERTIDÃO DE DISTRIBUIÇÃO DE FALÊNCIA E RECUPERAÇÃO JUDICIAL` e
`CERTIDÃO DE DISTRIBUIÇÃO DE FEITOS CÍVEIS`.

### 9.5 Desempenho e custo, medidos

| | Medido |
|---|---|
| Rodadas por portão | **2** (duas corridas limpas) |
| Tempo do portão | **85 s** ponta a ponta, da abertura ao token |
| Classificação | 16-18 s por rodada |
| Token | 2.236 e 2.635 caracteres, nascido na NOSSA aba |
| **Custo por classificação** | **USD 0,0045 = R$ 0,024** (saldo 2Captcha antes/depois) |
| **Custo por portão** | **USD 0,009 = R$ 0,049** |
| Classificação que falha | **não é cobrada** |

Como a emissão em si não leva captcha (§3.4), **R$ 0,049 é o custo total de solver por certidão**,
e ele cai ainda mais se a mesma sessão emitir mais de uma.

### 9.6 Receita, em ordem

1. `/solicitacao-certidao`, escolher CPF/CNPJ.
2. Documento tecla a tecla, **1º caractere sozinho + pausa** (`p-inputmask` perde a primeira).
3. Clicar o **quadrado** da caixa do hCaptcha, 20 px da borda do iframe `frame=checkbox`.
4. Ler o enunciado; **recarregar de graça** enquanto for a variante adversária.
5. Esperar **hash estável** do canvas; recortar.
6. `CoordinatesTask` com o enunciado em `comment` e `maxClicks` quando o enunciado for singular.
7. Clicar as coordenadas com jitter, `page.mouse`; enviar pelo `.button-submit`.
8. Desfecho por **token** (`textarea[name=h-captcha-response]`), **hash novo** = outra rodada, ou
   **opacidade de `.display-error`** = recusa.
9. `Pesquisar` → conferência; razão social; dropdowns pelo **rótulo interno**.

Implementação de referência: `tjpa-portao.mjs` + `tjpa-conferencia.mjs` (rascunho de sessão);
a porta para produção é um módulo irmão de `docker/rpa/src/jucer/desafio.js` e um
`TwoCaptcha::resolverCoordenadas`, que ainda não existe.

## 10. 🟢 NÍVEL A PROVADO — certidão com fé pública, na hora, R$ 0,00 (03/11/2026)

Autorização ampla de emissão dada por Felipe no mesmo dia; alvo **nosso** (CNPJ 63112970000107).
A pergunta aberta desde o §8 era: *um alvo LIMPO recebe o PDF na hora?* **Recebe.**

O alvo limpo não precisou de CPF: o **mesmo CNPJ na natureza CRIMINAL** é limpo, enquanto na Cível
havia processo. Um documento, duas naturezas, os dois desfechos.

### 10.1 A resposta da origem

```json
{"data":{"id":375418,"cdTpCertidao":"8","titulo":"CERTIDÃO JUDICIAL CRIMINAL NEGATIVA",
 "nomePessoa":"F. D. D. SERVICOS LTDA","documento":"63112970000107","tipoDocumento":"CNPJ",
 "dataEmissao":"03/11/2026","horaEmissao":"20:36:37","dataValidade":"03/12/2026",
 "codigoValidacao":"202600377548","idSolicitacao":488144,"idTipoCertidaoFinal":8,
 "idModeloCertidao":1,"mensagem":"Certidão emitida com sucesso",
 "loginResponsavel":"via internet","erro":0.0}}
```

🔴 **`erro` é o discriminador, e agora tem os dois valores medidos:**

| `erro` | Significado | Entrega |
|---|---|---|
| **`0.0`** | nada consta | **PDF na hora** + `codigoValidacao` + validade |
| `1.0` | processo encontrado | mensagem nomeada + prazo de 5 dias úteis, sem PDF |

🔴 **O tipo pedido é um GRUPO; quem decide o tipo FINAL é a origem.** Pedimos `CERTIDÃO JUDICIAL
CRIMINAL` (id 11, grupo 8) e voltou `idTipoCertidaoFinal: 8` — `CERTIDÃO JUDICIAL CRIMINAL
NEGATIVA`. Positiva × negativa se resolve no servidor, que é exatamente o que uma fonte de
certidão precisa: não cabe ao robô decidir o veredito.

### 10.2 O documento

PDF de 304 kB **baixado automaticamente pelo navegador** no instante da emissão
(`Certidao_<nome>.pdf`), 1 página, com brasão, `PODER JUDICIÁRIO · TRIBUNAL DE JUSTIÇA DO ESTADO
DO PARÁ`, QR code e código de controle.

Texto do veredito, literal:

> CERTIFICAMOS, na forma da lei, que, consultando os sistemas processuais do Tribunal de Justiça
> do Estado do Pará, até a presente data, **NÃO CONSTA** condenação com trânsito em julgado em
> nome de: **F. D. D. SERVICOS LTDA**, inscrito no CNPJ sob no **63.112.970/0001-07**.

### 10.3 🟢 Granularidade: ESTADUAL, não por comarca

Observação (d), literal — e é a resposta que faltava:

> Esta certidão alcança os registros do **1º e 2º graus de jurisdição, juizados especiais
> criminais, justiça militar e execuções penais**, com abrangência em **todo o Estado do Pará** e
> tem validade em **todo território nacional**, ressalvada a obrigatoriedade do destinatário
> conferir os documentos informados, bem como confirmar a autenticidade da certidão no Portal de
> Internet da Justiça Estadual.

Diferente do TJRJ, **não é por comarca**: uma emissão cobre o estado inteiro, nos dois graus. Não
há `ComarcaCje` a construir aqui.

### 10.4 Ressalvas para o card e para a ficha — o que a certidão NÃO cobre

1. **É de condenação com trânsito em julgado**, na criminal — não de processo em curso. Dizer
   "nada consta" sem esta qualificação é vender mais do que o documento entrega.
2. **O destinatário é obrigado a conferir** os documentos informados e a autenticidade (obs. d).
3. **Busca por nome quando o documento não é informado** (obs. b) é responsabilidade do
   solicitante. Não é o nosso caso — sempre mandamos CPF/CNPJ —, mas precisa estar na ficha.
4. **Autenticidade verificável por 30 dias** (obs. a), e a **validade é de 30 dias**
   (03/11 → 03/12). Entra na renovação automática com essa janela.
5. **Proibida a emissão para menores de idade**, dito no rodapé do próprio documento.
6. A gratuidade é do documento, não nossa cortesia: obs. (c), *"expedida gratuitamente e nos
   termos das Resoluções n. 121/2010-CNJ, n. 665/25-CNJ e Resolução 013/2026 do TJPA"*.

### 10.5 Catálogo final de tipos, com natureza e grupo

| id | Tipo | Natureza | grupo |
|---|---|---|---|
| 1 | CERTIDÃO DE DISTRIBUIÇÃO DE FEITOS CÍVEIS | Cível | 1 |
| 2 | CERTIDÃO DE DISTRIBUIÇÃO DE INTERDIÇÃO | Cível | 2 |
| 3 | CERTIDÃO DE DISTRIBUIÇÃO DE INVENTÁRIO | Cível | 3 |
| 4 | CERTIDÃO DE DISTRIBUIÇÃO DE FALÊNCIA E RECUPERAÇÃO JUDICIAL | Cível | 4 |
| 5 | CERTIDÃO DE DISTRIBUIÇÃO DE FEITOS DE FAMÍLIA | Cível | 5 |
| 6 | FOLHA DE ANTECEDENTES CRIMINAIS — FAC | Criminal | 6 |
| 7 | CERTIDÃO JUDICIAL CRIMINAL DE DISTRIBUIÇÃO DE FEITOS SOLICITADA PELO JURISDICIONADO | Criminal | 7 |
| 8 | **CERTIDÃO JUDICIAL CRIMINAL NEGATIVA** | Criminal | 8 |
| 11 | CERTIDÃO JUDICIAL CRIMINAL | Criminal | 8 |
| 22 | CERTIDÃO JUDICIAL DE EXERCÍCIO DE ATIVIDADE JURÍDICA | Atividade Jurídica | 22 |
| 25 | CERTIDÃO JUDICIAL PARA FINS ELEITORAIS | Eleitoral | 25 |

Os ids **8 e 11 dividem o grupo 8** — é esse par que mostra o mecanismo: pede-se o 11, recebe-se
o 8 ou o seu oposto, conforme o que a base disser.

## 11. O caminho em PRODUÇÃO — peças escritas em 03/11/2026

O rascunho de sessão virou código. Nada disso está no ar ainda: ver §11.3.

### 11.1 As peças

| Peça | Arquivo | O que é |
|---|---|---|
| Driver genérico do hCaptcha de canvas | `docker/rpa/src/hcaptcha-canvas.js` | irmão de `jucer/desafio.js`, para a forma que é `canvas` + coordenadas |
| Fluxo do TJPA | `docker/rpa/src/tjpa/certidao.js` | sessão de 5 etapas, conferência, dropdowns, captura do PDF |
| Trava de ato | `docker/rpa/src/config.js` → `tjpa.permitirEmissao` | `RPA_TJPA_PERMITIR_EMISSAO`, **desligada por padrão** |
| Rotas | `docker/rpa/src/servidor.js` | 6 rotas em fila `tjpa` própria |
| Classificador | `TwoCaptcha::resolverCoordenadas` | `CoordinatesTask`, irmão de `classificarGrade` |
| Cliente | `RpaClient::tjpaCertidao*` | 6 métodos |
| Orquestração | `App\Services\Tjpa\TjpaCertidaoService` | o laço do captcha e o `finally` que devolve a aba |
| Teste | `tests/Unit/Advocacia/TjpaCertidaoServiceTest.php` | 6 casos, 18 asserções |

### 11.2 Por que o driver de canvas é um arquivo à parte

Porque a origem escolhe a forma, e as duas convivem na casa:

| | `jucer/desafio.js` | `hcaptcha-canvas.js` |
|---|---|---|
| DOM | 9 × `.task-image` | um `canvas` |
| Resposta | índices 1-based | pontos `{x,y}` |
| Tarefa | `GridTask` | `CoordinatesTask` |

Apontar um para o outro devolve *"o hCaptcha não abriu desafio"* com o desafio aberto na tela — o
sintoma é idêntico ao de widget que não carregou, e foi o que custou a primeira corrida.

### 11.3 🔴 O que falta para ligar, e o custo disso

1. **O robô da certidão é o `rpa-tjpa`, o mesmo da consulta processual.** `docker/rpa/src/` só passa
   a valer depois de publicar a imagem de `docker/rpa/Dockerfile.tjpa` com tag nova e recriar esse nó.
   Ele não guarda login, então recriá-lo não afeta o gov.br. O `rpa-1` não tem as rotas
   `/tjpa/certidao/*` e não precisa ser recriado. `RpaClient::baseUrlDe()` faz o roteamento.
2. **A fonte `certidao_tjpa_civel` está no catálogo e no Kit da escritura do PA.** Ela pede
   Cível, tipo 1 (Distribuição de Feitos Cíveis). Para CPF exige nome, nome da mãe, nascimento
   (`birthdate` na aplicação), estado civil, nacionalidade e UF de nascimento. O robô seleciona
   o estado civil e confere o rótulo antes de emitir. A ausência da opção interrompe a emissão.
   Os rótulos medidos na conferência PF são CASADO, SOLTEIRO, DIVORCIADO, UNIÃO ESTÁVEL, SEPARADO,
   VIÚVO e NÃO INFORMADO ([smokes](smokes.md)). No Kit, Separado judicialmente corresponde a
   SEPARADO. A fonte exige uma declaração real, portanto NÃO INFORMADO é recusado.
   Para CNPJ exige razão social. O valor de tabela é R$ 1,00
   (`CONSULTA_CREDITOS_CERTIDAO_TJPA_CIVEL`). O custo de referência é R$ 0,05 pelo portão antes
   da emissão (§9.5).
3. **As duas travas começam fechadas.** `ADVOCACIA_CERTIDAO_TJPA_CIVEL_HABILITADA` libera a fonte
   no catálogo e no Kit. No PA, além de nome, CPF e nascimento, o Kit pede `nome_mae`,
   `estado_civil`, `nacionalidade` e `uf_nascimento` de cada vendedor pessoa física.
   `RPA_TJPA_PERMITIR_EMISSAO` autoriza o ato no robô `rpa-tjpa`. A API `certidao-tjpa-civel` fica fechada
   na tabela de tribunais até prova real.
4. **Retornos.** Com `erro: 0`, só vale negativa com PDF legível que confirme tipo, nome,
   CPF/CNPJ e nada consta. Com `erro: 1`, o TJPA informa processo encontrado e prazo de
   5 dias úteis para análise. O cliente recebe essa informação e a orientação de protocolar na
   Central de Certidão. A tentativa registrada em §3.4 parou antes de protocolar. O que chega
   depois do prazo e como retirar o documento seguem sem medição. Outros erros, timeout ou
   PDF divergente deixam a certidão indisponível e devolvem o valor.
5. **Naturalidade e nacionalidade no CPF.** A validação recusa UF ausente ou inválida e
   nacionalidade ausente ou diferente da brasileira antes do pedido, sem cobrança. O serviço
   converte a sigla pelo mapa `Uf::nome` e envia o nome completo ao robô. Na conferência, o robô
   seleciona a opção exata de naturalidade, inclusive para Pará, relê a seleção e exige que a
   nacionalidade exibida seja **BRASIL**. Campo ausente ou ambíguo, opção indisponível ou
   leitura divergente interrompe o fluxo antes do clique em Emitir. O serviço descarta a sessão
   e a consulta é estornável. Falta conferir os seletores, as opções das UFs, o POST de emissão
   PF do tipo 1 e os dados impressos no PDF.

A prova de PDF em §10 é criminal. O PDF negativo cível do tipo 1, o alcance que ele declara e
o fluxo de emissão PF e PJ no tipo 1 ainda precisam de prova real. Latência ponta a ponta e
capacidade por hora da cível também não foram medidas.

## Log

- 2026-12-31 — A cível PF e o Kit do PA passaram a exigir nacionalidade brasileira e UF de nascimento. O robô seleciona a naturalidade por extenso e confere os dois campos antes de emitir. Revisão local, sem chamada ao TJPA.

- 2026-12-31 — Estado civil real tornou-se obrigatório na cível PF e no Kit do PA. A seleção usa os rótulos medidos na ficha e para se a opção não estiver disponível. Sem nova chamada à origem.

- 2026-12-31 — **Negativa cível de CPF emitida e lida.** Felipe emitiu a dele pelo navegador. O texto traz
  nacionalidade, filiação, nascimento e naturalidade entre o nome e o CPF, e o leitor a recusava. Agora ele
  confere nome, CPF, nascimento e naturalidade. Validade de 90 dias, 1º e 2º graus, juizados e justiça militar.
  - **Tela `/emissao-complemento`**, só na cível do tipo 1 (CPF e CNPJ): parte (Réu 1, Autor 2, Ambos 3),
    arquivados e segredo de justiça. "Emitir" só abre essa tela; quem pede é "Gerar Certidão". O robô marca Réu,
    Não e Não, e confere o pedido enviado. **O PDF não imprime esse escopo.**
  - "Solicitação em andamento" para o mesmo documento interrompe a emissão.
  - No CPF, os campos ficam abaixo da dobra e o clique caía fora da janela (a falha de 03/11). O robô rola até
    o campo. Estado Civil vazio mostra "--" e passou a ser achado pelo controle.
  - Ensaio com pessoa fictícia na tela real, com o envio barrado no navegador: o pedido saiu completo e certo.
  - 🔴 **O captcha não passou** na tentativa do robô: 2 rodadas e parou, com enunciados que não tratamos
    (arrastar pares, seguir animal em movimento, item que se transforma). Taxa de sucesso não medida. Sem isso,
    não ligar o PA.

- 2026-12-31 — A certidão passa a rodar no nó `rpa-tjpa`. O pedido ia para o `rpa-1`, que não tem a rota.

- 2026-12-31 — Cível tipo 1 registrada atrás de travas fechadas, com conferência de PDF e retorno de análise. Incluída só no Kit da escritura do PA entre as composições de relatório. Sem novas chamadas à origem.

- 2026-11-03 (7ª parte) — **Porte para produção escrito**: driver genérico de hCaptcha de
  canvas, módulo do TJPA com as 5 etapas, trava de ato, 6 rotas, `resolverCoordenadas`,
  cliente, orquestração e 6 testes (18 asserções, verde, e provadas quebrando de propósito).
  🔴 **Nada no ar**: o código de RPA está na imagem, e recriar o `rpa-1` mata a sessão do
  gov.br — a janela é decisão do Felipe. Custo R$ 0,00. §11.

- 2026-11-03 (6ª parte) — 🟢 **NÍVEL A PROVADO.** `CERTIDÃO JUDICIAL CRIMINAL NEGATIVA` do
  nosso CNPJ emitida às 20:36:37, **PDF de 304 kB baixado na hora**, código de controle
  `202600377548`, validade 30 dias. `erro: 0.0` contra o `erro: 1.0` da Cível fecha o
  discriminador. Abrangência **estadual**, 1º e 2º graus — não é por comarca. Ressalvas
  capturadas literalmente. 2 rodadas de solver (R$ 0,05); a origem cobra R$ 0,00. §10.

- 2026-11-03 (5ª parte) — 🟢 **Portão automatizado ponta a ponta, sem comprar token.** O
  desafio do TJPA é `canvas` + coordenadas (`CoordinatesTask`), não a grade da JUCER.
  Girar o desafio é grátis e a origem serve 4 enunciados, um deles adversário — ler antes
  de pagar é a economia do contrato. Custo medido: **USD 0,0045/classificação, USD 0,009
  por portão**. Dropdowns cederam pelo rótulo interno. **Nenhuma emissão**: o POST de
  emissão foi abortado por trava nas duas corridas. Total do dia em solver: R$ 0,28. §9.

- 2026-11-03 (7ª parte) — Validadores do PF medidos: obrigatórios são nome, **mãe**, **nascimento**
  e estado civil; naturalidade e nacionalidade vêm por default — **corrige** o que ficou escrito em
  02/11. Decisão do Felipe, conferida no painel da InfoSimples: a revenda exige o mesmo, é padrão
  de mercado, e **nossa fonte vai exigir também**. Frente encerrada com nível A em aberto.
- 2026-11-03 (6ª parte) — 🟢 **Emissão real autorizada, alvo nosso.** A emissão **não exige
  captcha** (cabeçalhos registrados: só cookie de sessão) → custo R$ 0,00. E a origem **distingue**:
  devolveu `erro: 1.0` com "Processo(s) encontrado(s)" e mandou para análise de 5 dias úteis, em vez
  do `false` mudo do PE. `idSolicitacao 487297`. Não cliquei "Protocolar Solicitação".
- 2026-11-03 (5ª parte) — 🎯 **Fluxo completo capturado sem emitir**: POST de emissão abortado na
  saída entrega o corpo exato de `certidaoCivel`; achada a pré-checagem grátis
  `protocolo/validar-criacao`; provado que a pesquisa **não faz chamada de rede** e que o PJ **não
  consulta a Receita**. Receita de automação: stub de `window.hcaptcha`. ~R$ 0,10 de solver.
- 2026-11-03 (4ª parte) — 🟢 **Portão provado**: a origem aceita token de solver em
  `validar-hcaptcha` (campo `token`, não `response`), hCaptcha clássico sem score, e **sem exigir
  egresso residencial** — validou do datacenter. 1 solve, 29 s, ~R$ 0,02.
- 2026-11-03 (3ª parte) — API inteira extraída (33 endpoints), com `dadosusuario/validar-hcaptcha`
  e os de emissão por natureza; achado de brinde: `certidaoCartorioProtesto`. Ciclo da etapa 1
  executado até o submit, que **não disparou**: injetar token em textarea não dirige form Angular.
  ~R$ 0,02 de solver, nenhuma emissão.
- 2026-11-03 (2ª parte) — Fluxo real mapeado: são **duas telas**, e a porta é
  `/solicitacao-certidao`, com documento + **hCaptcha**; a de emissão é conferência e traz o
  documento `disabled`. **Corrige a leitura de que não haveria captcha** — ele é cobrado antes.
  Ressalva oficial sobre divergência cadastral capturada. Custo R$ 0,00.
- 2026-11-03 — Catálogo completo por GET público (4 naturezas, 10 tipos) e os dois formulários
  lidos campo a campo. PJ pede só CNPJ + razão social. Custo R$ 0,00.
- 2026-11-02 — Canal localizado e inventário de rotas extraído do bundle; hCaptcha identificado
  no bundle. Custo R$ 0,00.
