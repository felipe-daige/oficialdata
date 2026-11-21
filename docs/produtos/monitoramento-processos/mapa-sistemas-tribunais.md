---
status: em-andamento
atualizado: 2026-10-06
owner: OficialData
tags: [monitoramento-processos, cobertura, eproc, pje, projudi, esaj, expansao]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

> ⚠️ **Desatualizado em 2026-10-01** — o registry tem 34 tribunais e 67 destinos tribunal+grau vendáveis (21 TRTs, TJSC, TJDFT, TJPR, TJGO, TRF6…). Estado medido: [`estudo-cobertura-e-fila.md`](estudo-cobertura-e-fila.md).

# Mapa de sistemas dos tribunais — o que cada TJ realmente roda

> Levantado em 2026-09-02. Existe para que a próxima expansão comece de um MAPA e não de uma
> tentativa. Todo número aqui é medido; onde não medi, está escrito que não medi.

## O método, que vale mais que a tabela

**O campo `link` de cada registro do DJEN é o permalink da origem.** Puxar 250 registros por
`siglaTribunal` e contar o hostname responde, sem chute e sem varredura, a pergunta que decide
tudo: *qual sistema este tribunal usa HOJE?*

```bash
curl -s -x "$PX" "https://comunicaapi.pje.jus.br/api/v1/comunicacao?siglaTribunal=TJRS&itensPorPagina=250" \
  | python3 -c "import json,sys,collections;from urllib.parse import urlparse; \
      d=json.load(sys.stdin); \
      print(collections.Counter(urlparse(i['link']).netloc for i in d['items'] if i.get('link')))"
```

Foi assim que caíram duas suposições caras: o TJAM não é e-SAJ (é Projudi), e o TJSP já publica
mais pelo eproc que pelo e-SAJ. Nenhuma das duas apareceria numa varredura de hostname.

⚠️ `count` da API **satura em 10000** e não é o total. O filtro `siglaTribunal` funciona (conferido:
40/40 no tribunal certo), mas quem ler `count` como volume vai reportar número inventado.

## Censo SAJ — 2026-10-01 (remedido)

Pergunta: quantos TJs ainda rodam e-SAJ, e quantas portas SAJ existem que não lemos?

**Método:** (1) permalinks do DJEN, 3 dias × 100 por TJ nos 27 estaduais; (2) DNS público de
`esaj.`/`saj.`/`consultasaj.tj{uf}.jus.br`; (3) `open.do` de 22 cadernos (`cpopg`, `cpopg1-6`,
`cposg`, `cposg1-6`, `cposg5`, `cposgcr`, …) em cada host vivo, do IP de produção e da saída residencial.

| TJ | portas SAJ vivas | lemos | onde nasce a publicação NOVA (DJEN) |
|---|---|---|---|
| TJSP | `cpopg` · `cposg` · `cposgcr` | as 3 | e-SAJ 199 · eproc 97 |
| TJMS | `cpopg5` · `cposg5` | as 2 | e-SAJ 149 · eproc 131 |
| TJAL | `cpopg` · `cposg5` (www2) | as 2 | e-SAJ 240 · eproc 11 |
| TJCE | `cpopg` · `cposg5` | as 2 | PJe 274 · e-SAJ 26 |
| TJAC | `cpopg` · `cposg5` | as 2 | **eproc 235 · e-SAJ 0** |
| TJAM | `cpopg` · `cposgcr` (consultasaj) | as 2 | **Projudi 150 · e-SAJ 0** |

- **13 portas SAJ públicas nos 6 TJs, e as 13 estão no código.** Nenhum outro TJ expõe consulta SAJ.
- **TJRN** tem `esaj.tjrn.jus.br` vivo atrás do Akamai: `403 Access Denied` em todo caminho, do
  datacenter E da residencial. Hoje publica 100% pelo PJe — se houver acervo legado, é ali. Medir
  com Chrome honesto antes de concluir.
- Descartados: `esaj.tjrj` é a Escola da Magistratura; `saj.tjrr` é o sistema de arrecadação
  (custas); `saj.tjgo` responde `410`; `esaj.tjba` não responde.
- 🔴 **O SAJ encolhe:** TJAC e TJAM já não publicam nada novo no e-SAJ (o que lemos lá é legado), o
  TJCE publica 91% pelo PJe, TJMS e TJSP estão ao meio com o eproc.
- O que o SAJ oferece e não usamos: busca por **nome da parte** (`NMPARTE`) e **nome do advogado**
  (`NMADVOGADO`), **carta precatória** (`PRECATORIA`), **CDA** (`NUMCDA`) e **delegacia** (`DOCDELEG`)
  no 1º grau. Hoje usamos `NUMPROC`, `DOCPARTE` e `NUMOAB`.

## O censo (250 registros por tribunal, 2026-09-02)

| família | tribunais (nº de publicações no host) |
|---|---|
| **eproc** (10) | TJAC 242 · TJTO 224 · TJSE 211 · TJMS 173 · TJSC 145 · **TJSP 144** · TJRS 142 · TJAL 49 · TJMG 38 · TJRJ 23 |
| **PJe** (15) | TJAP · TJDFT · TJES · TJMA · TJMT · TJPA · TJPB · TJPI · TJRN · TJRO (250 cada) · TJPE 249 · TJCE 205 · TJBA 125 · TJRJ 45 · TJMG 9 |
| **Projudi** (4) | TJGO 250 · TJPR 250 · TJBA 125 · TJAM 124 |
| **e-SAJ** (4 com publicação) | TJAL 201 · TJSP 95 · TJMS 68 · TJCE 45 |
| **proprietário** (4) | TJMG `www4/juridico/sf/*.jsp` 191 · TJRJ `gedcacheweb` 100 · TJSE `tjnet/*.wsp` 33 · TJPE 1 |

Os totais somam mais que 27 porque **tribunal grande roda dois sistemas ao mesmo tempo**. Essa é a
informação mais importante da tabela, e não a contagem.

## 🔴 O e-SAJ está encolhendo debaixo do produto

O TJSP publica **144 em `eproc1g` contra 95 em `esaj`**. A migração já é maioria no nosso maior
tribunal. TJMS: 173 contra 68. TJAL: 49 contra 201.

Processo que migra para o eproc **some da trilha e-SAJ em silêncio** — sem erro, sem exceção, só
um "não existe" que parece resposta. O TJSP já tem a segunda porta (`consulta_unificada`) por
causa disso; TJAL, TJMS e TJCE **não têm**, e ninguém mediu quanto do acervo deles já foi.

Isto não é um item de expansão. É dívida sobre cobertura que já vendemos.

## eproc — a maior alavanca que sobrou

O formulário público do eproc indexa por **CPF/CNPJ e por OAB**, mais do que o e-SAJ entrega:

```
txtNumProcesso · txtCpfCnpj · txtStrOAB · txtStrParte · txtNumChave
```

Todos com `txtInfraCaptcha` — o captcha clássico do eproc/SEI, que o `CapSolver::resolverImagem`
(`ImageToTextTask`) já sabe resolver, e que o 2Captcha resolve por ~R$ 0,015.

| destino | resposta em 2026-09-02 | o que falta |
|---|---|---|
| **TJAC** 1g e 2g | `eproc1g/2g.tjac.jus.br/eproc` | ativo (2026-10-01) |
| ~~**TJSC** 1g e 2g~~ | `eprocwebcon.tjsc.jus.br/consulta{1,2}g` | ✅ **NO AR 2026-09-20**, Turnstile ([tjsc-eproc](../../provedores/tjsc/eproc.md)) |
| ~~**TJMG** 1g~~ | `eproc-consulta-publica-1g.tjmg.jus.br/eproc` | ✅ **NO AR 2026-09-14, nos DOIS graus** (ver abaixo) |
| ~~**TJRJ** 1g e 2g~~ | `eproc1g.tjrj.jus.br/eproc` · `eproc2g-cp.tjrj.jus.br/eproc` | ✅ **NO AR 2026-09-17, nos DOIS graus** — Turnstile; 1º grau direto (1 de 3 nós atende), 2º grau no host `-cp` e só pela saída residencial ([eproc direto](eproc-direto.md)) |
| **TRF6** 1g e 2g | `eproc1g/2g.trf6.jus.br/eproc` | 1º grau ✅ no ar (o PJe saiu em 2026-09-14); 2º grau com formulário idêntico e **sem smoke** — config declarada, fonte não nasce |
| **STM** | `eproc1g.stm.jus.br/eproc_1g_prod` | construir |
| **TJMMG** | `eproc.tjmmg.jus.br/eproc1g` | construir |
| **TJMRS** 1g e 2g | `eproc1g/2g.tjmrs.jus.br/eproc` | construir |
| TJSE | ~~`405` quer POST~~ — remedido 2026-10-01: o `405` é desafio do AWS WAF ao datacenter; pela residencial o `eproc1g` dá `302` fixo para `eproc1g-down.tjse.jus.br`, formulário com Turnstile, 1º grau positivo ([spec](eproc-expansao-2026-10.md#fase-1--resultado-2026-10-01)) | ativo em 2026-10-01 (só 1º grau) |
| TJTO | busca pública virou `tjto@md_tjto_consulta_publica/listar` e exige login gov.br nos dois graus (2026-10-01, [spec](eproc-expansao-2026-10.md#fase-1--resultado-2026-10-01)); `processo_consulta_publica` dá `404` | fora da família anônima |
| **TJMS** | ✅ **DESTRAVADO 2026-09-02** por proxy residencial: `200` de 42.133 b com `txtCpfCnpj`, `txtStrOAB`, `txtInfraCaptcha` | ativo nos dois graus (2026-10-01) |
| **TJAL** | `/eproc/` devolve `400` do SSO (`broker/eproc-tjal/login`). Não é WAF: **não há consulta pública** | fechado por login |
| **TJRS** | só a `acao=processo_consulta_publica` dá `403` de 9 b (`cloudflare`), inclusive de Chromium com UA real; as outras `acao` dão `302` p/ Keycloak | busca pública por parte fechada |
| TRF2 (jfrj, jfes) | `200` com formulário, **sem busca por documento** | ver nota abaixo |
| TRF4 (jfpr, jfrs, jfsc) | `200` em `/eprocV2`, **sem nenhum campo de busca** | remedir |

### Próximos do eproc (ranking de 2026-10-01)

Depois de TJAC/TJMS/TJSE ([spec](eproc-expansao-2026-10.md)), ordenado por processo novo que hoje
ESCAPA da busca por CPF/CNPJ, não por facilidade:

| # | destino | por quê | o que falta medir |
|---|---|---|---|
| 1 | **TRF4** (PR/RS/SC + TRF) | Justiça Federal de 3 estados. ✅ **Medido 2026-10-01:** o eproc não busca por parte, mas o portal `consulta.trf4.jus.br` busca por CPF/CNPJ, OAB e número, Turnstile aceito do nosso IP, ficha com prazo ([trf4-consulta](../../provedores/trf4/consulta.md)) | ✅ **NO AR 2026-10-01** (`trf4_processos_{primeiro,segundo}_grau`); PR/SC por documento só alcançam o legado |
| 2 | **TJSP eproc por parte** | 🔴 Não há busca pública por parte (a consulta pública vira `consulta_unificada`, só número) e o login é conta do eproc, sem gov.br. ✅ **2026-10-02: índice da Lista de Distribuição pública, por NOME** ([eproc-distribuicao-tjsp](eproc-distribuicao-tjsp.md)) | processo novo coberto desde o início da coleta; acervo antigo por documento segue sem caminho |
| 3 | **TRF6 2º grau** | ✅ medido e ligado em 2026-10-05; F5 exige Chrome honesto, HTTP com cookie não basta | INSS 1.000 (teto), número com 16 eventos; [contrato e smokes](../../provedores/trf6/eproc.md) |
| 4 | **TJTO** | ~270 publicações/3 dias no eproc | gov.br encadeado; número/CNPJ positivos nos dois graus, contrato próprio e sessão com reentrada — [provedor](../../provedores/tjto/eproc.md) |
| 5 | **TJRS** | ~155 publicações/3 dias | `403` também em Chrome honesto, spawn + connect sem stealth, nos dois graus (05/10); [prova](../../provedores/tjrs/eproc-smokes.md). Tentativas encerradas, gates false |
| 6 | STM, TJMMG, TJMRS | justiça militar, volume pequeno | formulário padrão `/eproc*`; baratos, baixo retorno |

Fora: **TJAL** (consulta pública fechada por login), **TJSE 2º grau** (sem acervo no eproc).

**TRF2 voltou à fila (remedido em 2026-10-07):** o formulário TEM busca por CPF/CNPJ (rádio PF/PJ +
campo, que a sonda de 2026-09-02 não viu) e por OAB; os nomes de campo são sorteados a cada carga,
casáveis pelo rótulo; três hosts (`eproc-consulta.jfrj`, `.jfes`, `.trf2`) abrem do datacenter com
Turnstile. Seção pelo número: origem `51…` RJ, `50…` ES. [Spec](eproc-trf2.md).

🔴 **Correção de 2026-09-02:** o TJSC esteve anotado aqui como "bot defense F5/Shape, muro real".
Errado. O `bobcmn`/`TSPD` aparece na RAIZ do host; o caminho `/consulta1g/...` serve o formulário
completo (52 KB, `txtCpfCnpj`, `txtStrOAB`, `txtInfraCaptcha`). Mais um caso de veto tirado do
lugar errado do mesmo host.

🔴 **E o HOST também muda: o de login não é o da consulta pública.** No TJRJ, `eproc2g` (login) dá
`403` à consulta pública e `eproc2g-cp` a serve. Medir o host errado produz a mesma resposta de uma
origem fechada — foi assim que o 2º grau do Rio quase ficou de fora.

⚠️ **O prefixo do app muda por instalação, e o permalink do DJEN entrega qual é:** `/eproc`,
`/eproc1g`, `/eprocV2`, `/eproc_1g_prod`, `/eprocV2_prod_1grau`, `/consulta1g`. Testar só `/eproc`
produz `404` em cinco tribunais que estão de pé.

🔴 **TRF2 randomiza os nomes dos campos a cada render** — `txtNum6976c84b410d3a5d038d2d9d9d8c86`,
`txtStr8f6fc1e176162552c9dd7b9d0ce4dd`. Quem mapear campo por nome fixo quebra na primeira
consulta; ali é preciso casar pelo rótulo.

⚠️ **`403` e `405` não são veto** — são as duas assinaturas de medição incompleta que este produto
já pagou três vezes (ver `esaj-direto.md` §os três vetos que caíram). Só o TJSC tem defesa que
merece a palavra "bloqueado".

### Os federais e trabalhistas — censo que faltava (2026-09-02)

| tribunal | sistema | host |
|---|---|---|
| **os 24 TRTs** | PJe | `pje.trt<N>.jus.br` — **padrão uniforme, sem exceção** |
| TRF1 · TRF3 · TRF5 | PJe | `pje1g/pje2g.trf<N>.jus.br` |
| **TRF2 · TRF4 · TRF6** | **eproc** | TRF2 e TRF4 nos hosts das SEÇÕES (`jfrj`, `jfes`, `jfpr`, `jfrs`, `jfsc`) |
| TST | PJe + próprio | `pje.tst.jus.br` (213) e `consultaprocessual.tst.jus.br` (37) |
| STJ | próprio | `processo.stj.jus.br` |
| STM | eproc | `eproc1g/2g.stm.jus.br` |
| TSE | PJe | `pje.tse.jus.br` |
| TJMSP | PJe | `pje.tjmsp` + `pje2grau.tjmsp` |
| TJMMG · TJMRS | eproc | — |

🔴 **Os 24 TRTs no mesmo motor e no mesmo padrão de host é a maior expansão por unidade de esforço
que existe no mapa.** Já rodamos PJe em 5 tribunais.

✅ **DESTRAVADO 2026-09-02 por proxy residencial.** O `403` era WAF por ASN de datacenter. A API
pública é `/pje-consulta-api/api` (bundle Angular idêntico byte a byte em TRT2 e TRT12: um alvo,
24 instalações). `dadosbasicos` respondeu em **22 dos 24**; ficha inteira provada em TRT2, TRT15
(1º grau) e TRT4 (2º grau, 64 eventos). Aberto: **TRT3** (CAPTCHA de imagem do AWS WAF, nem voucher pago abriu). **TRT12** entrou em
13/11/2026 pelo passaporte AWS WAF (token preso ao IP + client hints). Receita completa em
[`proxy-residencial-e-os-24-trts.md`](proxy-residencial-e-os-24-trts.md).

🔴 **E o TRF6 está no motor errado:** entregamos por PJe, mas ele publica 232 de 250 no
`eproc1g.trf6.jus.br` — cujo formulário público indexa por CPF/CNPJ **e por OAB**.

### TRF4 — o item que o backlog dava por resolvido

`eproc.trf4.jus.br/eproc2trf4/externo_controlador.php?acao=processo_consulta_publica` responde
`200` com **zero referência a captcha** — o que confirma o "sem captcha" anotado no backlog. Mas a
página **não traz os campos de busca**: só `hdnInfraPrefixoCookie` e afins. O formulário está em
outro lugar. Não estava pronto; estava meio medido.

## Projudi — o pior alvo, e agora com número

| tribunal | landing | o que tem |
|---|---|---|
| TJGO | `200`, 110 KB | campo `nomeBusca`, **e login** — ⚠️ leitura incompleta, ver abaixo |
| TJPR · TJBA · TJAM | `200`, 1,9–3,2 KB | frame montado por JS, **nenhum link em HTML** |

Três dos quatro nem expõem o caminho da consulta no HTML. Confirma a posição de último da fila —
mas TJPR e TJGO são acervos grandes, e TJAM é o único caminho para o 1º grau do Amazonas, onde
nosso e-SAJ devolve 8 processos para um réu que tem 1.857 no 2º grau.

🔴 **A linha do TJGO estava incompleta, não errada — corrigido em 2026-09-22.** A landing tem sim
forms de login (`formLogin`, `LogOnCorporativo`, `LoginCertificado`), e a leitura de 2026-09-02
parou aí. Mas ao lado deles há um link solto e público, sem passar por nenhum login:
`./BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24` ("Pública processual", título "Consultar
Processos de 1º e 2º grau"). Contrato medido, fonte construída — ver
[docs/provedores/tjgo/projudi.md](../../provedores/tjgo/projudi.md). TJPR e TJBA
seguem com a leitura antiga (frame montado por JS): não foram resondados.

## Ordem sugerida, por retorno medido

0. ~~**eproc no TJMG**~~ — ✅ **FEITO em 2026-09-14**, 1º e 2º grau. Do IP de produção, SEM proxy
   (0,13 s no formulário): 1.000 processos por CNPJ em cada grau — e o 1.000 é TETO, que o portal
   escreve na página; 824 dos 1.000 são de 2023-2025, ao contrário dos "30 mais antigos" do PJe.
   Fichas com a trilha inteira (64 e 135 eventos, do 1 ao último) e o **prazo declarado no evento**,
   que fechou o §1 de [`lacunas-cobertura.md`](lacunas-cobertura.md). O 2º grau entrou com acervo
   MEDIDO, não com "portal que responde".

   No mesmo dia saíram do projeto as cinco leituras pelo PJe (TJMG, TJMA, TJPE, TRF1, TRF6) — a
   decisão é "só fonte oficial rica: e-SAJ e eproc". **TJMA, TJPE e TRF1 ficaram sem cobertura
   nenhuma**, e é onde esta lista deve recomeçar: os três rodam PJe, e o eproc não os atende.

1. **A segunda porta do eproc em TJAL, TJMS e TJCE.** Não é tribunal novo: é tapar a fuga do que já
   vendemos. O TJSP já tem o padrão pronto para copiar.
2. **eproc em ~~TJMG~~, ~~TJRJ~~ e TJAC** — TJMG no ar em 2026-09-14 e TJRJ (1º grau) em 2026-09-17; resta o TJAC. Os três respondem `200` com formulário completo. Trazem
   trilha, ficha, **e descoberta por OAB**, que hoje não existe em nenhuma fonte nossa.
3. **PJe nos 10 que faltam da família** (TJAP, TJDFT, TJES, TJMT, TJPA, TJPB, TJPI, TJRN, TJRO,
   TJBA). O motor existe e roda em 5; cada novo é config + família de captcha. ⚠️ Herda o corte em
   15 movimentos e a ausência de 2ª instância — serve alerta, não histórico.
4. **TJSE por POST** e **TJTO por outra saída** — dois `remedir` baratos.
5. **Projudi** por último.

## O que este mapa NÃO responde

- **Volume por tribunal.** Saber que o TJRS roda eproc não diz quantos clientes nossos litigam lá.
  A fila acima é por custo de construção, não por demanda medida.
- **Se o `403` é do IP ou do país.** Todos os testes saíram do mesmo proxy BR. Um `403` que cai com
  outra saída BR é um problema; um que não cai é outro.
- **Quanto de trilha o eproc entrega.** A porta pública do eproc do TJSP dá **10 eventos e para**
  (`esaj-direto.md` §muro dos 10 eventos). Presumir que as outras dão o processo inteiro repetiria
  o erro que a janela de 15 do PJe já custou.

### Atualização da expansão — 2026-10-01

2026-10-01 — Fase 3: cinco fontes eproc TJAC/TJMS (1º/2º) e TJSE (1º) homologadas por número/CNPJ e ativadas a pedido do usuário; 27 testes/147 asserções, prazos extraídos, catálogo e roteamento conferidos. Cards e-SAJ/eproc separados; TJSE 2º segue fora. Gates no .env, caches recarregados e PIDs dos três workers renovados. As prioridades históricas acima ficam superadas para esses três destinos.

## TJTO além do eproc — Fase 1 em 2026-10-06

**Cobertura integral não homologada.** Eproc 1º/2º ativo não equivale a todos os acervos.
A [página oficial de certidões](https://www.tjto.jus.br/servicos/certidoes)
cita **EPROC, SPROC, SEEU e SICAP**, o último nas certidões de 2º grau. Certidões automáticas
pesquisam apenas eproc; certidões manuais abrangem os quatro. Essa afirmação não comprova
acesso automatizado, relação completa nem monitoramento dos outros três.

| Acervo | Prova de 06/10 | Situação |
|---|---|---|
| eproc 1º/2º | Atendente autenticado nos dois graus às 13:44 UTC, com reentrada automática | Entregue no escopo público medido; sessão continua necessária |
| SPROC | Link oficial no [Portal TIC](https://www.tjto.jus.br/tic); consulta pública HTTP sem login encontrada dentro do logon | [Conector histórico cível PJ ativo](../../provedores/tjto/sproc.md) |
| SEEU | HTTP 405 AWS WAF no host principal e em `seeuintegra`; Chrome honesto direto e residencial chegou ao desafio visual | Bloqueado nesta medição: dois vouchers AWS não abriram o formulário |
| SICAP judicial | Citado oficialmente para 2º grau, sem porta de consulta localizada; hostname presumido `sicap.tjto.jus.br` não resolveu | Não homologado; DNS negativo não prova extinção do acervo |

SPROC: entrada oficial `http://sproc.tjto.jus.br/sprocinter/paginas/`; link público
`/SPROCNEWCONSULTAS/sprocprincipal.htm`. HTTPS falhou na negociação TLS, HTTP respondeu 200.
A busca `Juridico/ResConProcParte_Certidao.asp`, GET com `TXT_NOMEPARTE`, `TXT_NOMEUND`,
`TXT_CODUND`, `natureza`, devolveu **119 cadastros de partes** para o nome INSTITUTO NACIONAL
DO SEGURO SOCIAL (100 na primeira página), não 119 processos. Cadastro `1645185`, CNPJ
`29.979.036/0538-56`, declarou **209 processos**; isso não identifica a matriz pesquisada no
eproc. Amostra `2009.0005.5892-8/0`: ficha pública com **22 movimentações**, incluindo baixa
por digitalização, **sem CNJ de destino**. Formulário por número aceita protocolo antigo
`TXT_NUMERO`/`TXT_NANT`, recurso `TXT_RECURSO`, e `CMB_NUMMOV=99` para todas as movimentações.
Não fabricar CNJ nem transformar nome em confirmação documental; paginação completa foi homologada na entrega SPROC abaixo;
mapeamento protocolo antigo → processo eproc permanece pendente.

SEEU: consulta `https://seeu.pje.jus.br/seeu/processo/consultaPublica.do?actionType=iniciar`.
Chrome descartável via spawn + puppeteer.connect, sem stealth: HTTP405/“Human Verification”;
“Iniciar” abriu captcha visual. Pela saída residencial, dois `AmazonTask` devolveram vouchers
aceitos por `submitCaptcha`, mas o reload conservou o desafio (13:44 UTC). Não houve consulta
processual, débito de cliente ou chamada InfoSimples; custo dos dois vouchers não reconciliado.
A fonte existente `CnjSeeuProcessosFonte` não é entrega TJTO: só pesquisa documento, não atende
número, `tribunaisAtendidos()` vazio e gate específico desligado. Não ligar esse índice nacional
como porta genérica `8.27`: execução penal é uma fração do tribunal.

Provas HTML/PNG privadas: `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjto-integral-20261006/`. Chrome compartilhado
`tjsp-eproc-processos` e rpa-1 preservados; somente Chromes próprios descartáveis encerrados.
Nenhuma implementação ou gate adicional publicado antes de contrato positivo. Próximas provas:
SEEU positivo por número/documento; vínculo legado SPROC/CNJ e paginação; localização do SICAP
judicial (não confundir com SICAP-LCO do TCE). Processos não públicos dependem de autorização
específica e não entram na promessa de consulta pública integral.

### Entrega SPROC posterior à Fase 1 — 2026-10-06

Fonte `tjto_sproc_historico` ativa por env: CNPJ exato + razão social, histórico cível PJ.
INSS matriz: 372 processos nas 19 páginas; primeira ficha 43 atos, protocolo direto 22 atos.
Histórico sem acompanhamento e sem CNJ inventado. SEEU/SICAP continuam sem homologação.
Contrato e ledger: [SPROC](../../provedores/tjto/sproc.md).
