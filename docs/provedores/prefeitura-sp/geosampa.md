---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [plataforma, geosampa, imovel, sao-paulo, wfs, due-diligence]
---

# GeoSampa — o dado do IMÓVEL da Prefeitura de São Paulo, em WFS aberto

> **Primeira fonte NO AR desde 2026-09-08**, como `geosampa_melhoramento_viario`.
> Tudo abaixo foi MEDIDO contra a origem real, **custo R$ 0,00** — a página vale como contrato da
> origem, não como plano.
> **Não é RPA**, como a [CETESB](../cetesb/cetesb-areas-contaminadas.md) e o [SIAM/MG](../semad-mg/siam-mg.md): o
> GeoServer do município responde a `curl` simples.
> Contexto do pedido: a planilha **Lista Padrão Imóvel Urbano SP** de um cliente (Anexo I – DO
> IMÓVEL), cujas 18 linhas a plataforma cobria em 2 quando o levantamento começou. O checklist
> linha a linha, o placar e as pendências estão em
> [`../../verticais/imobiliaria/anexo-imovel-sp.md`](../../verticais/imobiliaria/anexo-imovel-sp.md)
> — **este doc aqui é o contrato da ORIGEM**, não a lista de trabalho.

## 1. O achado — dois muros, e só um deles é muro

Os portais **interativos** da Prodam-SP ficam atrás de **F5 TSPD com desafio de imagem**. Medido em
2026-09-08 com `curl` e com o Chrome honesto do contêiner de RPA:

| Host | `curl` | Chrome honesto amd64 |
|---|---|---|
| `iptu.prefeitura.sp.gov.br` | desafio | **passa** — form de IPTU + captcha de 4 dígitos limpos |
| `duc.prefeitura.sp.gov.br` | desafio | **passa** — Senhaweb, exige gov.br |
| `geosampa.prefeitura.sp.gov.br` | desafio | **passa** — o mapa |
| `itbi.prefeitura.sp.gov.br` | desafio | (não medido) |
| **`wfs.geosampa.prefeitura.sp.gov.br`** | **200** | — |
| **`metadados.geosampa.prefeitura.sp.gov.br`** | **200** | — |

🔴 **Os subdomínios de DADO estão FORA do TSPD.** É a diferença que decide a arquitetura inteira:
o que se responde por camada não precisa de navegador, de captcha nem de solver. Não trocar a URL
base do provider pela do portal.

🔴 **O cookie do navegador NÃO transfere.** Peguei os `TS*` do Chrome que passou e refiz a chamada
com `fetch` cru, mesmo UA: **voltou o desafio**. É a mesma lição do par CGU/TCU (mesmo cookie,
`curl` 405 e chromium 200) — onde o TSPD estiver, o navegador é obrigatório do começo ao fim.

⚠️ Dois falsos alarmes que custaram tempo e não eram da origem: `prefeitura.sp.gov.br` devolve
**403 sem `User-Agent`** de browser, e os hosts da Prodam servem **cadeia de certificado
incompleta** (`UNABLE_TO_VERIFY_LEAF_SIGNATURE` no `curl` e no `undici`). Nenhum dos dois é
bloqueio — ver [[feedback-culpar-infra-antes-de-olhar-o-codigo]].

## 2. Contrato da origem

```
http://wfs.geosampa.prefeitura.sp.gov.br/geoserver/geoportal/wfs
```

- **GeoServer, WFS 2.0.0**, `outputFormat=application/json`, `cql_filter`. Sem token, sem login.
- **478 `typeNames`** publicados no `GetCapabilities`.
- Catálogo de metadados à parte, em **GeoNetwork** (`metadados.geosampa…/geonetwork`), com **621
  registros** e API REST (`/srv/eng/q?_content_type=json`) — é ali que se descobre qual camada
  responde a qual pergunta, de graça.
- **SRC é SIRGAS 2000 / UTM 23S** (métrico), não WGS84: as coordenadas são da ordem de
  `332969 / 7395409`. Tratar como lat/long põe o ponto no oceano.

### Armadilhas medidas

1. 🔴 **A coluna de geometria não se chama `geom`.** É `ge_poligono` (ou `ge_multipoligono`), e
   `geom` devolve `Illegal property name` **dentro de um `200`**. Por isso a coluna é declarada no
   mapa `CAMADAS` do provider, e não adivinhada.
2. 🔴 **O SQL mora em colunas SEPARADAS e zero-padded** — `cd_setor_fiscal(3)`,
   `cd_quadra_fiscal(3)`, `cd_lote(4)`. Filtrar pelos 11 dígitos juntos casa **ZERO**.
3. 🔴 **`cd_digito_sql` vem `null`** nos lotes medidos: o dígito verificador não entra no filtro,
   ou um lote existente viraria "não encontrado".
4. 🔴 **`ows:ExceptionReport` chega dentro de um `200`.** É `retry`, jamais ausência.

## 3. A camada do lote é a porta de tudo

`geoportal:lote_cidadao` tem **1.687.751 lotes** com setor/quadra/lote, logradouro, número, área de
terreno e área construída. Toda consulta espacial deste provider são **duas chamadas, ambas
gratuitas**:

1. `lote_cidadao` filtrado pelo SQL → a **geometria** do lote;
2. a camada do assunto filtrada por **`INTERSECTS`** naquela geometria.

`INTERSECTS` e não `WITHIN`: melhoramento viário atinge a **faixa** do lote, não o lote inteiro —
exigir contenção total deixaria de fora justamente o caso que interessa.

📌 Isso também resolve **endereço → SQL**, que
[`../../verticais/imobiliaria/README.md`](../../verticais/imobiliaria/README.md) registrava como muro duro
("não existe endpoint endereço → SQL"). A afirmação valia para a InfoSimples; a base municipal
está aberta.

## 4. Fonte no ar — `geosampa_melhoramento_viario`

Camada `geoportal:geoconvias_lei_melhoramento_vigente` (**3.594 leis**). Responde a pergunta da
*Certidão de Melhoramento Viário* (linha A38 do Anexo I): **o lote é atingido por plano de
melhoramento viário aprovado por lei?**

**Smoke real de 2026-09-08, custo R$ 0,00, os três desfechos:**

| SQL | Desfecho | O que voltou |
|---|---|---|
| `001.001.0002` | `sucesso` | **INCIDE** — `DECRETO LEI 105/1941`, tipo Viário, classe T1070, folha 3225 |
| `099.024.0025` | `nao_encontrado` | **não incide** |
| `999.999.9999` | `erro_participante` | lote fora da base — **estorna** |

🔴 **`erro_participante`, e não `indeterminado`, para lote fora da base.** `indeterminado` está em
`DesfechoLoteResolver::META_ENTREGUE` e **cobra**; aqui não se respondeu nada sobre imóvel nenhum.
SQL de outro município ou digitado errado tem de devolver o dinheiro.

### Lote grande: a envoltória, e por que ela é segura

🔴 **O filtro espacial vai na URL e o WAF da PRODAM RECUSA POST** ("Requisicao Bloqueada", medido).
Não há para onde escapar do limite de ~8 KB de URL. O lote mediano gasta **270 bytes** de WKT e o
p99 gasta 870 — mas gleba e terreno industrial estouram: o pior lote da base (SQL `133.290.0005`,
211 mil m²) tem **1.483 vértices e 50 KB**, e a origem derrubava a conexão (`cURL error 56`).

Duas defesas, nesta ordem:

1. **Coordenadas arredondadas a 2 casas.** Em UTM a unidade é o metro, então isto é precisão de
   centímetro — muito além da acurácia cadastral — e encolhe a string ~35%.
2. **Acima de 6.000 bytes, cai para a ENVOLTÓRIA** (bounding box, 5 pontos).

🔴 **A degradação erra numa direção só, e é isso que a torna aceitável.** A envoltória CONTÉM o
lote, então:

| Resultado com envoltória | O que se pode afirmar |
|---|---|
| **zero** | "não incide" — **EXATO**: nada atinge a envoltória ⇒ nada atinge o lote |
| **N > 0** | "**pode** incidir" — marcado `precisao: aproximada`, com a ressalva no texto |

Simplificar o polígono para DENTRO seria o oposto: produziria falso NEGATIVO, dizendo "não incide"
sobre imóvel atingido. Num parecer de escritura é o erro que não se pode cometer. Travado em teste.

## 4b. Fonte no ar — `geosampa_tombamento`

Quatro camadas numa consulta: `patrimonio_cultural_bem_tombado` (**6.346**) mais as três áreas
envoltórias — CONPRESP (566), CONDEPHAAT (177) e IPHAN (10). Responde de uma vez as **duas** linhas
que a planilha separa: **A35** (IPHAN federal) e **A36** (CONPRESP municipal + CONDEPHAAT estadual).

Uma fonte só, e não duas, porque `bem_tombado` traz as resoluções dos três órgãos na MESMA feição:
dividir faria as duas repetirem a consulta e rachar a resposta ao meio.

🔴 **Uma chamada POR camada.** `typeNames=a,b` é recusado pelo WAF ("Requisicao Bloqueada").

### As duas armadilhas que custaram o resultado errado no primeiro smoke

**1. `"não consta"` é uma STRING, não `null`.** `tx_resolucao_condephaat: 'não consta'` significa
NÃO tombado por aquele órgão. Tratar campo não-vazio como "tem resolução" acusaria todo imóvel
tombado por um órgão de estar tombado pelos três — e o parecer exigiria anuência estadual e federal
que ninguém precisa.

**2. 🔴 Bem tombado que ENCOSTA no lote não torna o lote tombado.** O primeiro smoke devolveu
`tombado = true` para o lote comum `001.001.0002` por causa das **LUMINÁRIAS ORNAMENTAIS DA
LIGHT** — 1.772 feições de poste ornamental tombado que intersectam calçada e lote de meia São
Paulo. O parecer diria "o imóvel é tombado" quando o tombado é o poste na frente dele.

O discriminador está no próprio dado: a feição do bem tombado carrega **o SQL dela**
(`cd_setor_fiscal` + `cd_quadra_fiscal` + `cd_lote`). As luminárias vêm com esses campos **vazios**;
o prédio Z8-200 vem com `018/064/0017`, o SQL exato do lote consultado.

| SQL da feição | Rótulo | Conta como tombado? |
|---|---|---|
| igual ao do lote consultado | `Bem tombado` | **sim** |
| vazio, ou de outro lote | `Bem tombado nas proximidades` | **não** — aparece, informa, não vira veredito |

⚠️ A comparação usa os **10 primeiros dígitos** (setor+quadra+lote), sem o dígito verificador:
`cd_digito_sql` vem `null` na camada de lotes, e exigi-lo faria o casamento falhar sempre —
trocando o falso positivo por um falso negativo, que é pior.

**Smoke real de 2026-09-08, custo R$ 0,00:**

| SQL | Resultado |
|---|---|
| `018.064.0017` | **tombado + envoltória** (CONPRESP, CONDEPHAAT) — ZEPEC-097, nível P2/P3, RES. 22/16 |
| `001.001.0002` | **não tombado**, com 6 bens tombados na vizinhança sinalizados |
| `099.024.0025` | nada consta |

## 4c. Fonte no ar — `geosampa_areas_contaminadas`

Responde a linha **A45**: *"o Imóvel não consta na relação de áreas contaminadas ou sob
investigação"*. Duas camadas: `area_contaminada_reabilitada_svma` (797, cadastro da ÁREA com
contaminante e classificação) e `GEOSAMPA_area_contaminada_sigac` (**18.165**, o PROCESSO
administrativo por lote).

🔴 **É a irmã ESPACIAL da `cetesb_areas_contaminadas`, e responde outra pergunta.** Aquela casa por
NOME no DataGEO estadual e devolve indício; esta responde sobre o LOTE. Numa compra e venda é a
segunda que decide, porque a responsabilidade por área contaminada acompanha o **imóvel**, não quem
o vendeu. As duas convivem: a estadual cobre São Paulo inteiro e pega passivo do vendedor em
qualquer cidade; esta é da capital e é sobre o bem.

🔴 **`in_ativo` separa processo VIVO de encerrado.** Imóvel com processo encerrado foi investigado e
liberado; somá-lo ao passivo diria que um terreno reabilitado continua sob investigação. O
histórico continua aparecendo — importa à due diligence — mas não conta como passivo de hoje.

### 🔴 O defeito da origem: `INTERSECTS` devolve ZERO onde `BBOX` acha

Medido em 2026-09-08, e é a armadilha mais perigosa desta família porque **falha em silêncio**:

| Camada | `INTERSECTS` | `BBOX` | `DWITHIN(POINT)` | `DWITHIN(POLYGON)` |
|---|---|---|---|---|
| `lote_cidadao` | ✅ | ✅ | ✅ | ✅ |
| `patrimonio_cultural_bem_tombado` | ✅ | ✅ | ✅ | ✅ |
| `carta_geotecnica`, `solo_mole` | ✅ | — | — | — |
| **`GEOSAMPA_area_contaminada_sigac`** | **0** | ✅ | ✅ | **0** |
| **`area_contaminada_reabilitada_svma`** | **0** | ✅ | ✅ | — |
| **`area_risco_geologico`** | **0** | ✅ | ✅ | — |

O zero vem dentro de um `200`, **inclusive para um ponto tirado da própria feição** — é
indistinguível de "nada consta". Foi assim que o primeiro smoke desta fonte devolveu "sem passivo"
para um lote que tem processo SIGAC ativo. Ver [[project-fix-escrita-sem-leitura]]: a falha da
leitura é MUDA.

**Por isso o modo do filtro é DECLARADO por camada** (`filtro` no mapa `CAMADAS`), nunca deduzido
em execução:

- **`espacial`** — `INTERSECTS` com o polígono do lote. O caminho exato, onde funciona.
- **`sql`** — casa pelos atributos `cd_setor_fiscal`/`cd_quadra_fiscal`/`cd_lote` **da própria
  camada**. É o modo do SIGAC, e não é remendo: o processo foi cadastrado CONTRA o lote, então o
  atributo é mais autoritativo que qualquer sobreposição de polígono — e de quebra escapa do
  defeito.
- **`dwithin`** — `DWITHIN` com o polígono do lote e tolerância de **0,5 m**. É o modo da SVMA e de
  toda camada cujo `INTERSECTS` não responde: **preciso**, não aproximado. Provado com controle
  positivo em cada uma (2026-09-08): a área da Av. das Nações Unidas casa o lote 087.430.0000.
- **`bbox`** — envoltória contra envoltória. Último recurso, hoje **sem uso**. 🔴 **Inaceitável em
  camada de feição grande:** a `area_influencia_metro` tem uma feição de **34 km × 21 km**, cuja
  caixa cobre São Paulo inteira — ali o `bbox` acusaria todo imóvel da cidade. Medir o tamanho das
  feições antes de escolher esse modo.

**Smoke real de 2026-09-08, custo R$ 0,00:**

| SQL | Resultado |
|---|---|
| `118.357.0011` | **passivo ATIVO** — processo SIGAC, atividade potencial |
| `099.024.0025` | sem passivo, **com 1 processo ENCERRADO** sinalizado no histórico |
| `001.001.0002` | nada consta |

## 4d. Fonte no ar — `geosampa_geotecnico`

Responde a linha **A44**: *"não foram identificadas restrições ambientais relevantes / o Imóvel se
situa em área de [unidade geotécnica, várzea, APP…]"*. Três camadas: `carta_geotecnica` (61),
`solo_mole` (75) e `area_risco_geologico` (**1.402**, filtro `bbox` — mesmo defeito das camadas de
contaminação).

🔴 **A unidade geotécnica é CARACTERIZAÇÃO, não restrição.** Todo lote coberto tem uma; contá-la
faria a fonte dizer que todo imóvel de São Paulo tem problema geotécnico. O que ela entrega é o
contexto — "colinas, alta aptidão" contra "planície aluvionar" — e é isso que o parecer cita.
Restrição são **solo mole** e **área de risco**.

🔴 **E a ausência dela também não é "sem restrição".** Medido: a carta **não cobre o município
inteiro** (2 de 3 pontos distantes sem cobertura). Quando ela não responde, o texto diz isso —
silêncio de origem parcial não pode virar atestado.

🔴 **A escala de risco é R1..R4** (baixo, médio, alto, muito alto), e `AREA ENCERRADA` /
`AREA EM MONITORAMENTO` **não são risco vivo** — mesma armadilha do `in_ativo` do SIGAC. O grau vai
traduzido: `r3` sozinho não diz nada a quem lê o parecer.

🔴 **Lote que cruza mais de uma unidade reporta TODAS.** Medido: o lote `001.001.0002` cruza a **I**
(sedimento aluvial de planície, a que pesa numa fundação) e a **IV**. Reportar só a primeira
esconderia metade do terreno — e qual metade dependeria da ordem em que a origem devolveu.

## 4e. Fonte no ar — `geosampa_desapropriacao`

Responde a linha **A37**: *"não consta decreto declarando o Imóvel de utilidade pública ou de
interesse social"*. Três camadas do acervo PIDE: `planta_dup_dis_pd` (8.739),
`planta_expropriatoria_pd` (24.485) e `planta_expropriatoria_indireta_pd` (1.471, filtro `bbox`).

### 🔴 A armadilha: `dt_vigencia_dispositivo_legal` NÃO é a caducidade

Li o campo como validade e a primeira versão da fonte acusou **3 de 3 lotes** de estarem sob
desapropriação ativa — com decretos de **1917, 1941 e 1951**. Medindo o campo de verdade:

- em **3.605 de 3.786** registros a "vigência" cai no **mesmo ano** do decreto;
- em **116 de 144** ela é **idêntica** à `dt_publicacao_decreto` (Decreto 1294/1951 → pub.
  10/03/1951, vig. 10/03/1951).

É a **entrada em vigor**. A origem não publica quando o decreto caduca.

**A caducidade virou inferência LEGAL a partir do ANO do decreto** — 5 anos, art. 10 do DL
3.365/41 (conservador: interesse social caduca em 2 anos pela Lei 4.132/62, e o prazo maior erra
para mais, que é o lado seguro). O texto diz de onde vem a conclusão: *a origem informa o decreto,
a caducidade é lida da lei*.

⚠️ **`an_dispositivo_legal` é sujo** — traz `2` e `5705` entre os 8.065 preenchidos. Ano fora de
1900..hoje+1 é descartado, e a linha cai em **indefinida**, que conta como potencial (errar para
menos aqui tiraria do comprador a única pista que ele tinha).

**Smoke real de 2026-09-08, depois da correção:**

| SQL | Resultado |
|---|---|
| `089.529.0001` | 1 sem ano utilizável (potencial) + **6 fora do prazo** no histórico |
| `001.001.0002` | 1 sem ano utilizável + 2 fora do prazo |
| `099.024.0025` | **nada em vigor** — 3 fora do prazo, só histórico |

Antes da correção os três diziam "desapropriação ativa".

## 4f. Fonte no ar — `geosampa_metro_cptm`

Responde **A39** (Metrô) e **A40** (CPTM). Quatro camadas: `area_influencia_metro` (4),
`area_influencia_trem` (12), `linha_metro_projetada` (20) e `linha_trem_projetada` (5).

🔴 **A planilha pede um PROTOCOLO, e a camada não o entrega.** O anexo diz *"conforme consulta feita
no portal do GOV.BR, protocolo nº [-]"*: quem responde com fé é o Metrô e a CPTM, por requerimento,
em dias. Esta consulta é a **TRIAGEM** que diz se vale abrir o requerimento — e a ressalva vai em
toda resposta, **inclusive na negativa**, senão um "nada consta" dispensaria o ofício que o parecer
exige. É a ressalva mais forte da família: aqui nem certidão municipal existe para comparar.

🔴 **Nenhuma camada por `bbox`, e a medição diz por quê.** A `area_influencia_metro` tem uma feição
de **34 km × 21 km**; as linhas são `ge_linha`, cuja caixa em diagonal cobre meia cidade. Todas vão
por `dwithin`.

### O `tx_aviso` É o produto

As feições carregam o texto que a origem quer exibido, e ele **diz a quem recorrer**:

> *"O terreno/imóvel pesquisado encontra-se dentro da área de influência do empreendimento da
> **Linha 6** de Metrô de São Paulo. Solicitamos que sua consulta seja formalizada pelo canal oficial
> da **Concessionária Linha Universidade**, pelo telefone 0800 … e-mail atendimento@linhauni.com.br"*

Ou seja: para a Linha 6 o caminho **não** é o GOV.BR que o anexo presume — é a concessionária.
Descartar esse texto deixaria o comprador com o problema e sem a porta, então ele vai no resumo
(só o texto longo; rótulo genérico de camada não é orientação). A CPTM traz o link do Território
Ferroviário.

⚠️ **Cobertura ampla é fato, não ruído.** As áreas de influência somam ~10% (Metrô) e ~17% (CPTM)
do município, cada uma com uma feição grande e várias faixas estreitas. Estar dentro significa que a
companhia tem interesse ali e precisa ser consultada — é uma afirmação verdadeira, ainda que larga.
Por isso a fonte separa **traçado projetado** (onde a desapropriação ainda vai acontecer, e vem
primeiro na frase) de **faixa de influência** (que já existe).

**Smoke real de 2026-09-08:** lote `308.126.0001` → atravessado pelo traçado da **LINHA 6 - LARANJA**
projetada, com a orientação da concessionária no resumo.

## 5. As duas regras duras desta família

🔴 **Dado, nunca certidão.** A Prefeitura publica a camada como dado aberto **e** emite a certidão
correspondente no balcão — só a segunda tem fé pública. O texto afirma *"incide / não incide,
segundo a base cartográfica do Município"* e diz explicitamente que **não substitui** a certidão.
Chamar de "negativa" um casamento espacial é a classe de erro do `certidao_tcu` (2026-07-29), com
o agravante de que aqui o estrago sairia num parecer de escritura. Travado em teste.

🔴 **Fonte de DADO: sem veredito.** `status_consulta`, jamais Positiva/Negativa — está em
`FonteSemVeredito` e em `SIGLAS_DADOS`. Uma lei de melhoramento incidente **não é irregularidade
do proprietário**: é restrição do imóvel, e pintá-la de vermelho no dossiê acusaria de pendência
quem não tem nenhuma.

⚠️ **Cobertura: município de São Paulo, e só.** Imóvel de outra cidade não tem SQL e a fonte fica
INDISPONÍVEL — nunca devolve zero, que aqui seria "nada consta" falso sobre desapropriação viária.

## 6. O que a mesma peça já destrava

Camadas confirmadas no `GetCapabilities`, todas do Anexo I, todas reusando o passo 1 acima:

| Linha do Anexo | Camada | Estado |
|---|---|---|
| A38 Melhoramento viário | `geoconvias_lei_melhoramento_vigente` | ✅ **no ar** |
| A35 + A36 Tombamento | `bem_tombado` + as 3 envoltórias (CONPRESP, CONDEPHAAT, IPHAN) | ✅ **no ar** — `geosampa_tombamento`, e o CONDEPHAAT aqui **contorna o Imperva** do portal estadual |
| A45 Contaminação | `area_contaminada_reabilitada_svma` + `..._sigac` | ✅ **no ar** — `geosampa_areas_contaminadas`, por IMÓVEL (a da CETESB casa por nome) |
| A44 Geotécnico | `carta_geotecnica` + `solo_mole` + `area_risco_geologico` | ✅ **no ar** — `geosampa_geotecnico` |
| A37 Desapropriação | `planta_dup_dis_pd` + expropriatória + indireta | ✅ **no ar** — `geosampa_desapropriacao` |
| A39 + A40 Metrô/CPTM | área de influência + linhas projetadas | ✅ **no ar** — `geosampa_metro_cptm` (triagem, não ofício) |
| A50/A51 Edificação | `edificacao` | parcial — o **documento** (Habite-se) é do DUC, que exige gov.br |

**Fonte nova nesta família = 1 linha em `GeoSampaProvider::CAMADAS` + 1 classe `Fonte` + o rito.**
O provider e o passo do lote já estão pagos.

## 6b. Portal do IPTU (A29/A30) — contrato inteiro, e a consulta não responde a ninguém

Contrato medido em 2026-09-09, custo ~US$ 0,01 em OCR. **Três boas notícias e uma parede que NÃO é
nossa.**

**1. NÃO exige login.** O `iptu.prefeitura.sp.gov.br` (Consulta de Débitos e Emissão de boleto) pede
só o **número do IPTU** e um captcha. Isso reclassifica A29/A30: elas não dependem de credencial do
proprietário, ao contrário do que o `dados-imovel` da InfoSimples sugeria.

**2. A API é um par de endpoints, e o contrato está fechado:**

```
GET  /apis/api/iptu/captcha    → { ImageBase64, ImageExtension:"jpeg", AudioBase64,
                                   AudioFileName, Code, Message }
POST /apis/api/iptu/consultar  → { "Sql":"11632800453",
                                   "CaptchaToken": <o Code acima>,
                                   "CaptchaValue": "4949" }
```

🔴 **`Code` É o `CaptchaToken`** — conferido contra o corpo que o próprio app emite no clique. O
`Sql` são os mesmos 11 dígitos das fontes GeoSampa, **com o dígito verificador** (`cd_digito_sql` do
`lote_cidadao`, presente em 1.623.341 lotes). A resposta traz o captcha também em **áudio**, plano B
de acessibilidade para OCR.

**3. O OCR resolve.** 4 dígitos limpos, `ImageToTextTask` do CapSolver: 4 de 4 em 2026-09-09
(`4949`, `6598`, `9155`, `9725`, `5512`), cada um conferido contra o PNG. Nada a ver com os ~25% do
captcha do TST.

### 🔴 A parede: a consulta não responde nem para quem tem IP limpo e navegador real

Medido com o dono do produto no navegador dele, em conexão residencial: o portal responde
**"Tente novamente"**. E do WSL da mesma máquina:

| Requisição, do IP residencial limpo | resultado |
|---|---|
| `POST /apis/api/iptu/consultar` (token e OCR válidos) | **reset**, 5 tentativas de 5 |
| `GET /apis/api/iptu/consultar` | **200 com 47 KB** — o desafio TSPD |

Ou seja: **pessoa real, máquina de casa, navegador de verdade — e a consulta não sai.** Isso é o que
decide, e nenhuma compra de egresso mudaria.

**Hipóteses derrubadas por medição, uma a uma** (para ninguém refazer):

| Hipótese | Como caiu |
|---|---|
| "a borda recusa o método POST" | `POST` com corpo `{}` responde 200 |
| "o cookie `TSPD_101` mata a ação" | `/consultar` reseta com jar vazio e sem o cookie |
| "é o corpo / o token com `+` ou `/`" | todas as variantes de corpo responderam igual |
| "é o perfil do navegador" | receita honesta e stealth dão o mesmo |
| "é HTTP/2" | o servidor só negocia 1.1 (ALPN não acorda h2) |
| "é a User-Agent" | 6 UAs diferentes, incluindo a do check-host: idêntico |
| "o desafio é probabilístico" | 20 GETs seguidos, 20 desafios |
| **"é o nosso IP que está marcado"** | **o IP residencial limpo recebe o mesmo desafio** |

⚠️ **A anomalia que sobra, e que NÃO justifica gasto:** os nós do check-host recebem `405` no
`GET /consultar` de forma consistente, enquanto todo o resto — nossa VPS, 10 proxies Webshare em 6
países e a conexão residencial do dono — recebe o desafio. Não é UA, não é protocolo e não é sorteio;
segue sem explicação. **Não usar esse `405` como prova de "egresso limpo": foi exatamente o que me
levou a conclusão errada.**

⚠️ **Resets são INTERMITENTES.** Numa janela de minutos, `POST` resetou 5/5 do IP residencial e
respondeu 10/10 daqui; noutra, o inverso. Medição única aqui não vale — repetir.

🔴 Registro de método: foi a **terceira** parede desta frente atribuída ao lugar errado. Antes de
recomendar compra de proxy ou VPS, o controle decisivo é **pedir a um humano com IP limpo e
navegador real que abra a tela** — custa zero e responde o que nenhuma sonda nossa responde. Ver
[[feedback-culpar-infra-antes-de-olhar-o-codigo]].

## 6c. O Conecta gov.br não é a porta (medido, para não se tentar de novo)

O catálogo oficial de APIs governamentais (`gov.br/conecta/catalogo`) tem **96 APIs**, e **9 delas
casam com fontes que hoje pagamos ou construímos com robô**:

| API do Conecta | Nossa fonte hoje |
|---|---|
| `antecedentes-criminais` (SINIC/PF) | `antecedentes_pf` |
| `consulta-divida-ativa-da-uniao` | `pgfn_devedores` |
| `api-cadin-consulta-contratante` | CADIN |
| `consulta-cnpj` | `cadastro` |
| `consulta-sicar-cpf-cnpj`, `api-sicar-demonstrativo`, `sicar-imovel` | `car_imovel`, `car_demonstrativo` |
| `sncr-sistema-nacional-de-cadastro-rural` | `sncr_ccir` |
| `sigef-geo` | `sigef_parcelas` |
| `wsdenatran` | veicular (hoje Direct Data, R$ 4,90) |

🔴 **E nenhuma delas serve.** A página de adesão diz, com todas as letras: *"Para órgão Público
Federal e Estadual, siga as instruções de adesão"*. O Conecta é **governo-para-governo**; empresa
privada não adere. Medido em 2026-09-09.

Fica registrado justamente porque a lista é tentadora: quem topar com ela de novo já sabe que a
parede não é técnica, é de elegibilidade.

⚠️ O portal de dados abertos da PMSP (`dados.prefeitura.sp.gov.br`, CKAN com API aberta e
funcionando) **não publica cadastro de IPTU nem valor venal** — conferido com `package_search` em
`valor venal`, `cadastro iptu`, `contribuinte` e `planta generica`: zero datasets. A camada `IPTU`
existe no catálogo do GeoNetwork, mas é de **integração interna** e não é servida pelo WFS.

## 7. O que continua fora

- **A26 Histórico de Contribuinte e A27 Valor Venal do IPTU** — portal **DUC**, atrás do TSPD **e**
  de login gov.br/Senhaweb. O Chrome honesto passa o TSPD; a credencial é outro problema. 🔴 Não
  confundir com o portal `iptu`, cuja rota se chama `/login` mas **não pede credencial nenhuma**.
- **A31 Multas administrativas (UNAI) e A46 autos de infração da SVMA** — nunca medidos. Recon é
  grátis e ainda não foi feito; não afirmar que estão fechadas.
- **A29/A30 Débitos de IPTU** — contrato **fechado** e OCR provado (§6b), mas a consulta **não
  responde nem para IP residencial limpo com navegador real** (medido com o dono do produto). Não é
  o nosso egresso: comprar proxy ou VPS não resolveria. Fica **parado**, com canário barato — quando
  `POST /consultar` parar de resetar de uma conexão comum, a fonte sai no mesmo dia. Existem slugs
  InfoSimples (`pref/sp/sao-paulo/iptu`, `/debitos-iptu`) mas estão 🔒 restritos, e a decisão do dono
  do produto (2026-09-08) é **construir; pedir liberação só em último caso**.
- **A52 CND de obra (CNO)** — sem camada; é a mesma casa do robô que já roda em
  [`cnd-federal.md`](../receita-federal/cnd-federal.md).

## Log de progresso

- 2026-09-09 (2ª remedição, a que vale) — **a parede do IPTU não é o nosso IP.** A leitura da manhã
  ("egresso marcado", a partir do `405` que os nós do check-host recebem) foi derrubada pelo teste
  que faltava: o dono do produto abriu o portal em conexão residencial, com navegador real, e recebeu
  **"Tente novamente"**; do WSL dele o `POST` resetou 5/5 e o `GET` trouxe o desafio de 47 KB. Também
  caíram método, cookie, corpo, perfil de navegador, HTTP/2, User-Agent e sorteio. Fica a anomalia sem
  explicação do check-host (405 consistente) — que **não** serve de prova de egresso limpo. Nenhuma
  compra de proxy/VPS foi feita, e nenhuma se justifica.
- 2026-09-09 — `geosampa_metro_cptm` no ar (A39+A40). Medida a área das feições ANTES de escolher o
  filtro: a de influência do Metrô tem 34 km × 21 km, e o `bbox` ali acusaria a cidade inteira. Isso
  levou ao modo `dwithin`, e as três camadas que já tinham sido entregues em `bbox`
  (SVMA, risco geológico, expropriatória indireta) foram **promovidas a `dwithin`** — precisas, com
  controle positivo em cada uma.
- 2026-09-08 — `geosampa_desapropriacao` no ar (A37). O smoke pegou o erro de leitura do campo de
  vigência (é entrada em vigor, não caducidade) — a fonte acusava 3 de 3 lotes com decretos de 1917.
  Caducidade virou inferência legal pelo ano (art. 10 do DL 3.365/41).
- 2026-09-08 — `geosampa_geotecnico` no ar (A44). A unidade da carta é caracterização, não
  restrição; a carta não cobre a cidade inteira; `AREA ENCERRADA` não é risco vivo; e lote que cruza
  duas unidades reporta as duas (o 001.001.0002 cruza I e IV).
- 2026-09-08 — `geosampa_areas_contaminadas` no ar (A45), por IMÓVEL. O primeiro smoke devolveu
  "sem passivo" para um lote com SIGAC ativo: o `INTERSECTS` dessas duas camadas devolve **0 dentro
  de um `200`**. Provider ganhou os modos `sql` e `bbox` declarados por camada.
- 2026-09-08 — `geosampa_tombamento` no ar: 4 camadas numa consulta, A35 e A36 juntas. O provider
  passou a aceitar LISTA de camadas por slug (é o que as próximas fontes reusam). O primeiro smoke
  achou o falso positivo das luminárias da Light — corrigido comparando o SQL da própria feição.
- 2026-09-08 (mesma sessão, revisão antes de copiar o padrão) — **bug achado e corrigido antes de
  virar 6 fontes:** o WKT do lote ia inteiro na URL e glebas derrubavam a conexão. Medida a
  distribuição real (mediana 270 B, pior caso 50 KB), provado que o WAF recusa POST, e implementadas
  as duas defesas (arredondamento + envoltória com marca de aproximação). 11 testes.


## Vigilância periódica sem sessão — 16/10/2026

GeoSampa: 21 camadas, incluindo lote compartilhado, cada uma com identidade e sinal separados. Os contratos vêm do mesmo mapa usado pelo provider; conferem nome da camada, geometria e colunas SQL quando exigidas. `DescribeFeatureType` não consulta imóvel. Schema aprovado não comprova a semântica dos filtros espaciais nem incidência em um alvo.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`. Evidência privada: `assets-privados/saude-canarios-publicos-20261016/`.
