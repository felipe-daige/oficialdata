---
status: em-andamento
atualizado: 2026-11-03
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

- ⚠️ **Se a emissão exige captcha.** O corpo não leva token; os cabeçalhos não foram registrados.
  É a única pergunta que separa o PA de custar R$ 0,00 por certidão.
- Se cobra custas, a granularidade, o prazo e a ressalva do documento — nada disso se sabe sem
  **uma emissão autorizada**.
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

## Log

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
