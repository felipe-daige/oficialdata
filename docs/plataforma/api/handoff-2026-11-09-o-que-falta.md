---
status: em-andamento
atualizado: 2026-11-10
owner: Felipe
tags: [api, handoff, preco, protestos, pendencias]
---

# O que falta na frente de preço e APIs — handoff de 09/11/2026

> Escrito para quem pegar esta frente num chat novo. O que já foi entregue está em
> [`precos-por-faixa-e-protestos.md`](precos-por-faixa-e-protestos.md); aqui fica só o que falta,
> com o estado medido de cada coisa e o porquê de cada decisão pendente.
>
> 🔴 **Compromisso com data:** em 09/11 foi dito ao integrador da LM Corretora (conversa 85,
> mensagens 1238/1239/1240) que CND Estadual MG, TJMG, TRF6 eproc e Devedores PGFN estariam
> disponíveis na API **até 10/11/2026**. É o único prazo prometido a cliente nesta frente.
>
> ✅ **CUMPRIDO no próprio 09/11, antes do prazo.** As quatro estão abertas, mais a criminal do TJMG
> e a CND municipal (esta nunca foi prometida). Falta o aviso a ele — a mensagem diz "eu te aviso
> aqui assim que cada uma subir", e nenhum texto foi enviado nesta sessão.

## 1. Estado de hoje, em uma tabela

| Item | Estado |
|---|---|
| Faixas de preço (0,19 assinante / 0,33 avulso · 0,39 / 0,66 revenda) | ✅ no ar |
| Taxa do documento oficial da origem, R$ 0,10, igual nos dois degraus | ✅ no ar |
| `protestos-resumo` R$ 1,49 e `protestos` R$ 4,49 | `protestos` ✅ no ar, 401 na porta · 🔴 `protestos-resumo` FECHADA em 11/11/2026 (Sollos desativou #39/#40; rota devolve 404, card segue com o motivo) |
| Conta 115 (LM Corretora) com API liberada | ✅ `api_liberada_em` 09/11, log 139 |
| Suíte da API (`phpunit-api.xml`) | ~~506 passam, 1 falha~~ → **511 passam, 0 falhas** (§2.3 item 4 fechou a antiga; §2.4 reparou a que as aberturas quebraram) |
| APIs abertas a cliente | **26** (eram 15 em 09/11, 6 em 27/10), ver §2.4 e §2.5 |
| Suíte principal (Advocacia+Planos+Consultas+Unit) | **254 falhas**, nenhuma desta frente (ver §5) |

## 2. As quatro APIs prometidas para 10/11 — ESTADO EM 09/11, FIM DO DIA

> ⚠️ **Esta seção é o estado do MEIO do dia 09/11 e ficou vencida no mesmo dia.** O desfecho está no
> §2.4: cinco das seis specs abriram a cliente, e só `cnd-estadual-mg` segue `somenteAdmin()` — não
> por falta de prova, mas porque ela foi SUPERADA pela `cnd-estadual` unificada (§2.1), que atende MG
> pelo mesmo caminho próprio. Leia o §2.4 antes de agir sobre o que está abaixo.
>
> As seis specs estão **publicadas e roteadas**, como `somenteAdmin()`: a rota existe para a conta de
> admin provar a porta, e o cliente vê "em breve" e toma 404. Conferido em produção, `POST` sem token
> devolvendo `401` nas seis: `cnd-estadual-mg`, `certidao-tjmg-civel`, `certidao-tjmg-criminal`,
> `processos-tjmg-primeiro-grau`, `processos-trf6-primeiro-grau`, `devedores-pgfn`.
>
> 🔴 **Falta só virar `integravel()`**, e isso é uma linha por spec — depois do smoke pago autorizado
> por chamada. A ordem é essa de propósito: o smoke precisa da rota de pé, e abrir a porta antes de
> provar a porta era o que a regra de autorização existe para impedir.
>
> **Decisão tomada no caminho:** o TJMG saiu por `tjmg_eproc_primeiro_grau`, não por
> `tjmg_pje_processos`. Não era escolha aberta: o PJe 1.x declara `aceitaBuscaPorDocumento() = false`
> (a relação por CPF/CNPJ dele para em 30, os mais antigos) e toda API de consulta endereça o alvo
> por documento. O PJe segue no produto para busca por NÚMERO, que é a do monitoramento.
>
> **Slug com grau no nome** (`processos-tjmg-primeiro-grau`, não `processos-tjmg`): é a convenção do
> `EspecificacaoEsajProcessos::slug()`, e o 2º grau existe nos dois tribunais (`tjmg_eproc_segundo_grau`
> e `trf6_eproc_segundo_grau`, as duas `pronta`). Um slug sem grau prometeria o tribunal inteiro.
> **Pendente de decisão:** publicar também o 2º grau dos dois — é uma classe irmã cada, sem motor novo.
>
> **Base nova no código:** `EspecificacaoEprocProcessos` (herda da do e-SAJ, porque a FONTE herda —
> mesmo envelope) traz o que é do eproc: prazo escrito no evento e teto da origem, publicado só
> quando medido. TJMG declara 1.000; TRF6 devolve `null` e a nota não sai, em vez de anunciar um teto
> que ninguém conferiu naquela origem.

## 2.2 🔴 DECISÃO NOVA: o gate do documento não vale para a CND estadual, e 22 testes dependem disso

Achado no smoke de 09/11/2026, protocolo 1098: `POST /v1/consultas/cnd-estadual` com `uf = MG` e
**sem** `documento_oficial` devolveu `200` **com `documento_url`** e a certidão da SEFAZ-MG arquivada.
Pelo §3.4 de `precos-por-faixa-e-protestos.md` não deveria.

**Causa, medida:** aquela fonte não roda a instância do registro. O `CaminhoDiretoResolver` devolve o
DECORATOR `CndEstadualApiFonte` por cima dela, e decorator não herda interface do embrulhado:

| instância | implementa `FonteDocumentoOficialDaOrigem` |
|---|---|
| `CndEstadualFonte` (registro) | **true** |
| `CndEstadualApiFonte` (o que a API roda) | **false** |

`taxaDoDocumento()` resolve pela CHAVE no registro e por isso acerta (R$ 0,10);
`arquivaDocumento()` testa a INSTÂNCIA e por isso erra. O efeito é dinheiro nos dois sentidos: o PDF
sai sem ter sido comprado (e ocupa armazenamento da conta do cliente), e a taxa de R$ 0,10 fica
inalcançável naquela fonte, porque ninguém paga pelo que já recebe.

🔴 **A entrega de ontem ficou "verde" por causa disso.** O contrato foi aplicado à CND estadual no
papel, e o decorator o neutralizou em silêncio.

**O conserto foi escrito, validado e REVERTIDO no mesmo dia.** Resolver o marcador pela chave no
registro (imune a qualquer decorator) funciona — teste quebrado de propósito para provar que ele
pega —, mas derruba **22 asserções vivas** de `CndEstadualApiTest`, que afirmam `comprovante_arquivo`
presente e `documento_url` baixável sem o parâmetro. Não há conserto sem decidir qual é a verdade:

1. **CND estadual segue a regra.** Os 22 casos passam a mandar `documento_oficial`, e quem não
   pedir deixa de receber o PDF. É o §3.4 valendo para todos.
2. **CND estadual é exceção escrita.** Tira-se o marcador de `CndEstadualFonte` e de
   `cnd_estadual_direta_mg`, e a doc para de prometer uma taxa que não se cobra.

Hoje o estado é incoerente: o registro cobra, os testes entregam de graça, a produção entrega de
graça. Enquanto não houver decisão, a produção segue como está — mudar o que o cliente recebe na
véspera de uma integração é pior do que a incoerência. A razão está escrita no corpo de
`FaixaPrecoApi::arquivaDocumento()`.

⚠️ **Consequência:** o caminho pago do documento (`documento_oficial`) continua **sem prova em fonte
real**. A tentativa na `certidao-tjmg-civel` (protocolo 1096) era o segundo pedido do MESMO documento
em minutos e travou no RUPE: `601` depois de 20 minutos, com estorno.

## 2.3 ✅ As quatro decisões do Felipe, aplicadas em 09/11/2026

Respostas dele, na ordem em que foram dadas, e o que cada uma virou no código:

### 1. Documento oficial: vale a REGRA — *"a ideia dos 10 centavos é ganharmos dinheiro mesmo"*

- `FaixaPrecoApi::arquivaDocumento()` resolve o marcador **pela chave no registro**, não só pela
  instância: imuniza contra o decorator `CndEstadualApiFonte` e contra os futuros.
- As **23 asserções** de `CndEstadualApiTest` que afirmavam o documento entregue sem o parâmetro
  passaram a mandar `documento_oficial => true`. Elas codificavam o defeito, não um contrato — só
  os casos que exercitam arquivamento foram tocados, um por um.
- Teste de regressão em `DocumentoOficialTest` usa o decorator DE VERDADE, pelo resolver, e foi
  validado quebrando o conserto de propósito antes de confiar nele.
- Consequência ao cliente: quem não pedir o documento deixa de recebê-lo, e quem pedir paga R$ 0,10.

### 2. Preço da CND estadual na API: faixa PRÓPRIA, R$ 0,33 / R$ 0,19

`api.faixa_propria_chaves => ['cnd_estadual']`, lida em `FaixaPrecoApi::de()` **antes** do provider.
A chave declara `infosimples`, mas pela API o pior caminho não acontece: a recusa defensiva de
`CndEstadualApiIndisponivelFonte` garante que só caminho nosso roda. Cobrar faixa de revenda ali era
cobrar um risco que este canal não corre. ⚠️ O preço do assinante (R$ 0,19) fica abaixo do custo
DECLARADO (R$ 0,28), de propósito: aquele é o custo da revenda, inalcançável aqui.

### 4. Corporativo não entra por R$ 0,00 — entra por preço de revenda

A gratuidade do Corporativo vem da **cortesia**, não de `fontes_inclusas` (que no `enterprise` está
vazia). Cortesia agora **degrada para `custo`** em fonte cujo caminho próprio cobre só parte do país
— `advocacia.fontes_custo_parcial_por_uf => ['cnd_estadual', 'cnd_municipal']`, lida no mesmo `match`
de `AcordoComercial` que já degradava o emolumento, pelo mesmo motivo: fora da UF coberta existe
fatura de terceiro.

🟢 **Isto fechou a falha do §4**, vermelha desde antes desta frente. E ao fechá-la apareceu a que
estava escondida atrás dela: `protestos_resumo` custa R$ 0,28 e o Corporativo paga R$ 0,40 (piso de
tier) — **acima** do custo, sem perda. Protestos tem preço DECIDIDO, então saiu de `chavesProprias()`
no teste, como `FontePrecoDinamico` já saía.

### 3. Certidão criminal do TJMG: na FAIXA, R$ 0,33 / R$ 0,19

Aprovado pelo Felipe depois dos números: **nosso custo é R$ 0** (RUPE gratuito, nenhum captcha
medido para a certidão — o R$ 0,06 que existe é do eproc de processos, outra fonte), a InfoSimples
**não vende** certidão do TJMG, os comparáveis judiciais dela custam R$ 0,20 a R$ 0,24, e o modal
público da Direct Data é R$ 0,36.

O R$ 1,00 nunca foi decisão: nem a cível nem a criminal têm preço em `advocacia.precos`, e o piso de
fonte sensível preservava o `preco_fonte_default` — mesma origem e mesmo robô da cível, que já saía
a R$ 0,33.

`api.faixa_vence_piso_sensivel => ['certidao_tjmg_criminal']`, lida por
`CatalogoFontesAvulsas::pisoSensivelVale()`. 🔴 **O piso é testado em TRÊS pontos** (`precoDe()`,
`precificar()` e `comPisoDaApi()`) e o helper existe para que eles continuem concordando sem repetir
a lista — foi por não ver os três que a primeira tentativa mudou só um e o preço seguiu em R$ 1,00.

⚠️ **Vale só para o canal API.** Na tela a criminal segue em R$ 9,90 e a cível em R$ 4,90; baixá-las
é outra decisão. E as cinco investigativas seguem em R$ 1,00 — ali o custo é real, e há teste
guardando essa metade (validado quebrando a exceção de propósito).

### 5. PGFN: não há dump novo

`ultimoTrimestre()` devolve `2026_trimestre_02`, o mesmo que está carregado. O 3º trimestre não
existe no portal da PGFN em 09/11. O atraso é da origem, não nosso — o texto de venda é "retrato de
06/2026, o mais recente publicado". `posicao` vem em `MM/AAAA`, não ISO; spec corrigida.

🟢 **Suíte da API: 511 passando, ZERO falhas** (antes: 507 e 1). É a primeira vez nesta frente que
ela fecha limpa.

## 2.1 🔴 A CND Estadual MG não abre pelo slug que este handoff indicou

**Medido em 09/11/2026, no smoke.** `POST /v1/consultas/cnd-estadual-mg` devolveu `602` sem cobrar,
com a mensagem genérica de indisponível — e a causa não é pausa, breaker nem credencial:

- `cnd_estadual_direta_mg` **não está em `CatalogoFontesAvulsas::chavesDisponiveis()`** (209 chaves;
  as outras cinco desta frente estão). A `AplicabilidadeMatriz` recusa toda chave fora dessa lista.
- Não é bug: aquela chave é **caminho direto**, não produto. Quem a seleciona é o
  `CaminhoDiretoResolver`, quando alguém pede `cnd_estadual` com `uf = MG`.
- Prova do caminho certo: com chave `cnd_estadual`, `uf = MG` e canal `api`, a matriz roda **sem
  nenhuma exclusão**, e `CaminhoDiretoResolver::efetiva()` devolve instância com
  `chave() = cnd_estadual_direta_mg`, `pronta() = true`. A `AplicabilidadeMatriz` já tem um ramo
  escrito para esse caso (`$chave === 'cnd_estadual' && canal === 'api'`).

Ou seja: **a API que entrega a CND de Minas pelo nosso caminho é a genérica `cnd-estadual`, com
`uf`**, não um slug só de MG. Também há um segundo defeito no slug de MG: a spec publica apenas
`cpf_cnpj`, sem `uf`, então nem haveria como o cliente endereçar a UF que a fonte exige.

Três saídas, e a escolha é comercial:

1. **Abrir `cnd-estadual` (recomendada).** MG sai pelo nosso caminho na hora. Abre junto as outras
   16 UFs da `jurisdicao()`, que saem por revenda na faixa R$ 0,39/0,66 — e por isso **depende da
   decisão do §4**, que é a mesma pergunta vista de outro ângulo.
2. Tornar `cnd_estadual_direta_mg` chave vendável, pondo-a na vitrine. Muda também o que a TELA
   oferece, criando uma fonte "CND MG" ao lado da "CND Estadual".
3. Dar à spec um jeito de FIXAR campo de alvo (`uf = MG`) sem pedir ao cliente. Hoje não existe
   esse gancho — `montarAlvo()` só injeta `canal` e `user_id`. É máquina nova, não conserto.

~~Até a decisão, `cnd-estadual-mg` fica publicada como `somenteAdmin()`, respondendo `602` sem
cobrar.~~ 🧊 **Decidido em 10/11/2026: `cnd-estadual-mg` ABRIU**, e com ele a família inteira por UF.
Ver §2.5.

## 2.4 ✅ As três últimas abriram em 09/11, e duas delas constavam como FALHA de smoke

Fechou em **15 APIs abertas a cliente** (eram 12 à tarde, 6 em 27/10). As três: `certidao-tjmg-criminal`,
`processos-trf6-primeiro-grau` e `cnd-municipal-direta`. `POST` sem token devolvendo `401` nas três,
em produção, depois de `route:cache` e do restart dos quatro workers (3 da tela + `worker-api`).

### TRF6 — a causa não era o F5, era a nossa allowlist

Este handoff registrava "TRF6, barrado pelo F5". O F5/Shape existe, está medido e é por isso que o
portal exige navegador honesto — mas não era ele que derrubava a consulta. A fonte respondia `retry`
("o eproc não respondeu ao formulário") em 100% das corridas e **nunca teve uma linha em
`provedor_custos`**, desde que nasceu.

A causa: `HOSTS_PERMITIDOS` em `docker/rpa/ferramentas/eproc-transporte-atendente.mjs` não listava
`eproc1g.trf6.jus.br`. O `config/consultas.php` já declarava `navegador_honesto` para este grau;
a ponte recusava o host com "destino recusado", `NavegadorTransporte::requisitar()` devolvia `null` e
`EprocProvider::formulario()` virava `null`. **Transporte declarado num lado e recusado no outro** —
e o sintoma era indistinguível de origem fora do ar.

Medição que separou os dois: o mesmo `GET` do formulário com User-Agent de Chrome devolve `200` com
7.489 bytes do desafio F5 (`window["bobcmn"]`, cookies `TSPD`); com User-Agent de `curl`, `200` com
~58 KB e `divInfraCaptcha` ×5. Os dois nós do balanceador se comportam igual.

Depois da correção: relação por CNPJ próprio completou em `nao_encontrado`/`Negativa`, e a leitura
por número no `6024237-62.2025.4.06.3800` veio `Positiva` com **96 movimentações**, classe, vara,
juiz, valor e última movimentação do próprio dia. Custo: 3 tokens de captcha, R$ 0,045 no total.

🔴 **A correção está em DOIS lugares porque o `/app` do `rpa-1` vem da IMAGEM, não da working tree.**
O arquivo do repositório foi corrigido (vale no próximo build) e o do contêiner foi corrigido em
memória de disco, com restart só do processo atendente — **não** do contêiner, que levaria embora os
logins gov.br (memory `project-rpa-imagem-diverge-working-tree`). Quem reconstruir a imagem herda a
correção; quem recriar o contêiner antes disso, não.

### Criminal do TJMG — o título do PDF, que era o que faltava

Não repetiu o `615`. Ato real no CPF do dono, comarca de Belo Horizonte: solicitação
**202611090036457575**, liberada 09/11 às 22:33, válida até 07/02/2027, título
**"CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"** — e o normalizador leu `Negativa` com código de
autenticidade, validade e comarca. 475 s em três etapas, **R$ 0,00 de origem** (sem RUPE, sem
captcha), o que confirma por medição a decisão de preço do §2.3 item 3.

Repare no escopo: a criminal do TJMG cobre **execução penal** no mesmo documento. É mais do que o
nome promete, e vale dizer na venda.

### CND municipal — aberta com um município, e dizendo isso

Porta provada hoje com o CNPJ próprio: `200` em 63,6 s, `nao_encontrado` com a mensagem da origem
"CNPJ NÃO LOCALIZADO", R$ 0,00 (nem solver). A **emissão** não pode ser provada com alvo próprio
nesta fonte — só emite quem tem cadastro no município —, e segue provada pela medição de 27/08
(certidões 50423/50424, empresa de Piumhi, PDF real). Pedir um alvo de Piumhi hoje seria consultar
terceiro, que é o que a regra do alvo próprio proíbe.

### O teste que guardava a lista quebrou duas vezes no mesmo dia, e virou derivado

`CatalogoApisPropriasTest` tem a lista LITERAL dos slugs abertos, de propósito. Além de atualizá-la,
dois testes vizinhos usavam um slug ESCRITO como exemplo de "card sem endpoint" — e o exemplo era
`certidao-tjmg-civel` (abriu de manhã), trocado por `cnd-municipal-direta` (abriu à noite). Agora o
exemplo é **derivado** de `roteavel()`, com helper `cardSemEndpoint()` que estoura se todas as specs
tiverem endpoint. A asserção tem dentes comprovados: ela falhou com `200 is identical to 404` no
instante em que o slug abriu.

⚠️ **O que NÃO foi feito:** o E2E pela porta da API com token real nas três. A prova aqui é da FONTE
e da porta respondendo `401`; emitir um token de cliente para fechar o `202` → `200` precisa de
autorização e não foi feito nesta sessão.

## 2.0 A lista original das quatro

Duas são um flag; duas e meia são classe nova. Nenhuma precisa de código de motor: as fontes já
rodam na plataforma.

### 2.1 Flag apenas (`integravel()` passa a `true`)

| Slug | Fonte | Provider | Preço que sairá |
|---|---|---|---|
| `cnd-estadual-mg` | `cnd_estadual_direta_mg` | `sefaz_mg_cdt` (nosso) | 0,33 avulso · 0,19 assinante · +0,10 com PDF |
| `certidao-tjmg-civel` | `certidao_tjmg_civel` | `rpa_tjmg` (nosso) | idem |
| `certidao-tjmg-criminal` | `certidao_tjmg_criminal` | `rpa_tjmg` (nosso) | ~~**R$ 1,00**~~ → **faixa, 0,33/0,19** (decisão do Felipe em 09/11, §2.3 item 3) |

⚠️ ~~A criminal custa mais que a cível por ser sensível~~ — **decidido em 09/11**: ela sai na faixa,
como a cível, via `api.faixa_vence_piso_sensivel`. O piso de sensível continua valendo para as cinco
investigativas, onde o custo é real. Sensível ela segue sendo; o que mudou foi só o número.

🔴 Antes de ligar cada uma: **smoke pago com autorização do Felipe por chamada**, alvo próprio
(CNPJ 63112970000107 ou o CPF do dono), e linha no `smokes.md` do provedor. O que o smoke precisa
provar é a porta da API, não a fonte: `POST /v1/consultas/<slug>` com token, `202`, depois o
protocolo entregando `200` com o bloco v1 e, se pedido, `documento_url` baixável.

### 2.2 Classe nova (`EspecificacaoApi` + 1 linha no `CatalogoApisProprias`)

| Slug sugerido | Fonte existente | Observação |
|---|---|---|
| `processos-tjmg` | `tjmg_pje_processos` (R$ 0) **ou** `tjmg_eproc_primeiro_grau` (R$ 0,015) | 🔴 **Decidir qual.** São acervos diferentes; o cliente pediu "TJMG" sem qualificar. O e-SAJ não atende MG. |
| `processos-trf6` | `trf6_eproc_processos` | Caminho nosso, R$ 0,015 de proxy |
| `devedores-pgfn` | `pgfn_devedores` | Base própria de dados abertos, custo R$ 0 |

Molde pronto: `EspecificacaoProtestosResumo` é o exemplo mais recente e mais próximo (fonte de
dados, sem documento da origem). Copiar a forma, não o conteúdo.

🔴 ~~Toda API aberta que aceita CPF precisa publicar o parâmetro `finalidade`~~ — **instrução morta
desde 09/11/2026**, no mesmo dia em que foi escrita. O Felipe mandou retirar `finalidade` de todo
endpoint: o parâmetro não existe mais em spec nenhuma, e os dois `422` que o exigiam (cadastro de PF
nova e fonte sensível por chamada) saíram do `ExecutarConsultaController`. **API nova não publica o
campo** — e o `CatalogoApisPropriasTest` hoje quebra se alguém o publicar. Detalhe da remoção e o
que se perdeu com ela: `README.md` desta pasta, seção de 09/11.

E a lista de slugs abertos é asserção explícita em
`tests/Feature/Api/CatalogoApisPropriasTest.php` (`pesquisa prévia, visualização, inteiro teor, CAR
e TJGO estão abertas`): acrescentar cada slug novo lá, na ordem do catálogo.

### 2.3 O que NÃO foi prometido

CND Municipal não entrou na PROMESSA: o caminho próprio (`webcidadao`) atende **só Piumhi/MG**, e a
mensagem ao cliente foi escrita sem citar municipal justamente por isso — omissão deliberada, não
esquecimento.

✅ **Ainda assim ela ABRIU em 09/11** (§2.4), com a cobertura publicada como o que é: um município.
O parâmetro `municipio` é obrigatório e cidade fora da lista é recusada na entrada, sem cobrar — foi
isso que tornou honesto abrir uma API de uma cidade só. Continuar fechada também seria defensável;
o que não seria é abrir dizendo "CND Municipal" e deixar o cliente supor cobertura nacional.

## 2.5 ✅ 10/11 — CNDT aberta e a CND estadual ganhou um endpoint por UF

Pedido do Felipe: *"abre cndt e cnd cria um endpoint pra cada UF, abre todos e documenta certinho"*.
Fechou em **18 APIs abertas** (eram 15). As três novas: `cndt`, `cnd-estadual-mg`, `cnd-estadual-rs`.

**CNDT — era doc mentindo sobre código.** `review-cndt-gate-api.md` registrava a decisão de abrir em
16/10/2026 e `cndt.md` publicava "§API pública — ABERTA em 2026-10-16 (beta)", mas
`EspecificacaoCndt` seguiu 25 dias com `somenteAdmin(): true`: a rota existia só para admin e o
cliente que lesse a página levava **404**. Conferido no dia da abertura, não herdado do doc:
`pronta()` true, provider `rpa_cndt` (faixa própria), `precoCobreCusto()` true, 14/14 emissões em 14
dias. Os três docs foram corrigidos junto da linha de código.

**CND estadual — 17 endpoints, 2 vendidos, e por que não 27.** Medido antes de escrever código: o
ramo de API do `CaminhoDiretoResolver` mapeia 17 UFs, e das 17 só MG e RS têm o gate liberado. As
outras 15 estão comentadas em `advocacia.fontes_publicas_liberadas` por decisão registrada (*"a
virada é conjunta, de todas as CND estaduais de uma vez"*, Felipe 30/10/2026), e nove delas nunca
emitiram ato real. As 10 UFs restantes (AC ES PA PR PE PI RJ RN RO TO) não têm caminho nosso neste
canal e devolvem `602` sem cobrar — este canal nunca revende, então não ganharam endpoint.

🔴 **Duas alavancas ficaram com o Felipe — e ele acionou AS DUAS no mesmo dia:**

1. **MT**: *"essa mt ai voce pode abrir se funciona"*. Funcionou depois de um conserto — a primeira
   tentativa devolveu `retry` em 0,47 s **com o requerimento já aberto na origem** porque a tela de
   espera passou a vir sem `url=` no `meta refresh`. Corrigido, saiu a CND **0065762225**, negativa,
   30,65 s, R$ 0 de origem. Gate descomentado, endpoint aberto.
2. **As 10 UFs sem caminho nosso**: *"permito ... as 10 UF sem caminho"*. A sondagem paga do mesmo
   dia aprovou **sete** (AC PA PE RJ RN RO TO) e reprovou três (ES `615` pausado no provedor, PR
   `609`, PI `609` na chamada de uma etapa). Só as sete entraram em venda, na faixa de revenda.

Estado final do dia, com tudo o que isso exigiu: [`cnd-estadual.md` §2026-11-10, fim do dia](cnd-estadual.md).

Detalhe de implementação, os sete mapas consertados, o contrato dos endpoints e os 11 testes novos:
[`cnd-estadual.md` §2026-11-10](cnd-estadual.md).

## 3. Os 7 dias de condição de assinante para a conta 115

Prometido na mensagem 1240: quando as quatro subirem, a conta recebe **7 dias com a condição
completa de assinante, sem assinar o plano** — consulta a R$ 0,19 **e** taxa de cartório de
assinante (2,90 / 3,90 / 4,90).

O que existe e o que falta:

- **Cartório: já dá para fazer hoje, sem código.** `planos.onr.taxas_por_conta` aceita exceção por
  conta (as contas 101 e 86 já estão lá). Basta a entrada da conta 115 com 2,90/3,90/4,90.
  ⚠️ Aquele mapa **não tem validade**: entra e fica. Um prazo de 7 dias precisa de data, ou de
  alguém para retirar na mão.
- **Consulta: falta implementar.** O degrau hoje lê o plano contratado
  (`FaixaPrecoApi::ehAssinanteIntegrador`, categoria `integrador`). Para honrar a promessa é preciso
  uma exceção por conta com vigência, algo como `api.condicao_integrador_contas` => `[115 => '2026-11-17']`,
  lida no mesmo ponto. Uma chave, um `if`, um teste.
- **Decidir onde o prazo mora.** Sugestão: uma só chave, com data, cobrindo consulta E cartório,
  para não haver duas verdades sobre quando o benefício acaba.

## 4. A única falha da suíte da API

`tests/Feature/Api/PrecoCanalApiTest.php:50` — "Corporativo paga o custo do provedor atual na tela".

Para `cnd_estadual`, a tela do Corporativo devolve **R$ 0,00** e o teste espera o custo do provedor,
**R$ 0,28**. É TELA, não API: as duas edições de preço desta frente são gateadas por canal, então
não há caminho de código daqui até lá — a falha é anterior a esta frente.

🔴 Vale decisão porque é dinheiro: `cnd_estadual_direta_mg` está em `fontes_inclusas` do plano (grátis
de propósito, robô nosso), mas a chave GENÉRICA `cnd_estadual` sai pela InfoSimples fora de MG, a
R$ 0,2232 por chamada. Se o Corporativo está levando a genérica a R$ 0,00 em qualquer UF, pagamos o
provedor e não cobramos. Confirmar se é intencional; se não for, a correção é na resolução de
`inclusaNoPlano` para chave com caminho direto parcial.

## 5. A suíte principal (254 falhas) — o que é e o que não é

Nenhuma menciona o código desta frente (conferido por grep em todo o output). São decisões já
tomadas que nunca chegaram aos testes:

| Causa | Onde bate | Já corrigido |
|---|---|---|
| Desconto de plano 20/40/60/80 → **15/30/50/80** (14/10) | `PrecoProtestosPorPlanoTest`, `EscadaPrecoFontePlanoTest`, `PrecoDinamicoNoCatalogoTest`, `EscadaOrdinarias20261009Test`, `PlanosViewTest` | 2 arquivos |
| Cartório **extraordinário** + taxas por degrau 6/8/10 · 4/5/7 · 2,90/3,90/4,90 (31/10) | `PrecoOnrTest`, `RiDigital*`, `RegistradoresSemReteste`, `LoteReservaFranquia` | não |
| Taxa de cartório da API 10/15/20 → **9,90/14,90/19,90** (31/10) | `OrcamentoApiTest`, `ConsultaApiTest`, `OnboardingParceiroTest` | sim |
| `MultipleRecordsFoundException` em `RiDigitalPedidoCertidaoTest` | 13 casos | não, causa não investigada |

O método que funcionou: abrir o `git diff` do config, achar o comentário que data a decisão, e
corrigir o número do teste citando a data. **Não** inverter a ordem (mudar o código para caber no
teste) sem conferir a decisão: em todos os casos até agora o código estava certo.

## 6. Pendências menores, por ordem de dor

1. **`api:conferir-faixa-preco` não existe.** `FaixaPrecoApi::precoCobreCusto()` só roda em teste,
   contra o custo DECLARADO. O cruzamento com o histórico real de `provedor_custos` precisa de um
   comando que rode onde o histórico existe (produção). Sem ele, a guarda não vigia nada no ar.
2. **`documento_url` do render sintético.** Sem o parâmetro, o documento oficial é descartado, mas
   as evidências sintéticas (`arquivarSemEmissao`, `arquivarEvidenciaNadaConsta`) continuam gravando
   e o `documento_url` aparece apontando para o NOSSO render. Não é dinheiro perdido; é a §3.4 da
   spec dizendo uma coisa que o código não faz.
3. **Taxa de R$ 0,10 sem estorno próprio** no desfecho `200` sem documento (o `611`/
   `SemDireitoCertidao`): cobra a taxa e não devolve só ela. Desfecho fatal estorna tudo.
4. **Acordo `preco_ao_custo` fora da lista de exceções da faixa** (`CatalogoFontesAvulsas`, bloco do
   canal). Hoje a faixa está acima do preço-de-custo de toda fonte publicada, então ninguém perde;
   é a mesma classe das três exceções que existem.
5. **PyMuPDF falta na imagem `oficialdata:dev-amd64`** do runner de teste. A produção tem
   (`app-1` ✅, `worker-api-1` ❌, mas o download roda no app). Sem ela os testes de entrega de
   documento de cartório pulam a asserção (`runnerTemPyMuPdf()` em `InteiroTeorProprioTest`).

## 7. Rito de deploy desta frente

Código entra por bind-mount; config e rotas, não. Depois de mexer em `config/api.php` ou publicar
slug novo:

```bash
for c in app-1 worker-1 worker-2 worker-3 worker-api-1 scheduler-1; do
  docker exec -u www-data -e HOME=/tmp oficialdata-$c php artisan config:cache
done
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan route:cache
docker restart oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3 oficialdata-worker-api-1
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://api.oficialdata.com.br/v1/consultas/<slug>  # espera 401
```

🔴 **Slug novo NÃO aparece sem `route:cache`** — as rotas de consulta são por slug. Medido em 09/11:
`protestos` respondia 404 até o cache ser refeito, com o catálogo já publicado.

🔴 **Worker guarda o código na memória:** mudança em job exige `docker restart`, não só
`queue:restart`.

## 8. Regras desta casa que valeram aqui

- **Nenhum agente commita** (06/11). Tudo acima está na working tree, sem commit.
- **Teste pago só com OK do Felipe, por chamada.** Alvo é sempre nosso.
- **Fornecedor não se declara ao cliente** (09/11): nem doc, nem payload, nem erro. A classificação
  própria/revenda é interna, e é ela que impede vender abaixo do custo.
- Preço vive em config, nunca em código.

## Log de progresso

- 2026-11-09 (fim do dia) — As seis specs publicadas e roteadas como `somenteAdmin()`, 401 conferido
  nas seis em produção; `route:cache` refeito e os quatro workers reciclados. TJMG decidido pelo
  eproc (o PJe não aceita busca por documento). Base `EspecificacaoEprocProcessos` criada. Falta
  virar `integravel()` depois do smoke autorizado por chamada. **`finalidade` removida da API
  inteira** no mesmo dia, por decisão do Felipe: parâmetro fora de 16 specs, os dois `422` fora do
  `ExecutarConsultaController`, testes invertidos, suíte da API em 507 passando e 1 falha (a
  pré-existente do §4). Nada commitado.
- 2026-11-09 — Handoff escrito. Enviadas ao integrador as mensagens 1238/1239/1240 com o prazo de
  10/11 para as quatro APIs e a promessa dos 7 dias de condição de assinante.
