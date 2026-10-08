---
status: em-andamento
atualizado: 2026-09-09
owner: Felipe
tags: [verticais, imobiliaria, due-diligence, imovel, sao-paulo, geosampa]
---

# Anexo I — DO IMÓVEL: o checklist do cliente, linha a linha

> **O que é:** um cliente mandou a planilha `Lista Padrão Imóvel Urbano SP.xlsx` — o checklist real
> que o escritório dele preenche numa due diligence de imóvel urbano na capital. Este doc rastreia
> **cada linha do Anexo I contra o que a plataforma entrega**, e é a lista de trabalho da frente.
> **Onde mora o contrato das origens:** [`../../plataforma/rpa/geosampa.md`](../../provedores/prefeitura-sp/geosampa.md).
> **Onde mora o ICP e os kits:** [`README.md`](README.md).
> **Irmã:** [`anexo-antecessores-sp.md`](anexo-antecessores-sp.md) — a planilha
> `Lista Padrão Antecessor(es) SP.xlsx`, sobre o VENDEDOR, com o mesmo rastreio linha a linha
> (60 de 86 linhas entregam em 2026-09-09).

## Placar

**11 das 19 linhas** de "Certidão / Documento" do Anexo I, mais a seção *DADOS DO REGISTRO* e o
valor de referência do ITBI.

🔴 **A contagem mudou em 2026-09-09 porque a planilha ORIGINAL foi lida, e não o resumo deste doc.**
Duas correções:

1. **A46 (SVMA) estava marcada ❌ e já estava NO AR** — `svma_certidao_ambiental`, construída no
   mesmo dia, cujo docblock cita a linha do checklist ao pé da letra. O doc não foi atualizado junto.
2. **São 19 linhas de certidão, não 18** (6 fiscais + 6 de tombamento/desapropriação + 3 ambientais
   + 4 de edificação).

⚠️ **E a seção *DADOS DO REGISTRO* tem 14 itens, não 2.** Cadeia dominial, área do terreno, área
construída, proprietários tabulares, gravames, ano de abertura — **todos saem da matrícula que já
vendemos**, e a própria planilha os qualifica com "conforme matrícula". Contá-los como 2 subestima o
que a plataforma entrega naquela seção.

⚠️ **A décima (A52) está CONSTRUÍDA e ainda não vendida.** O código está no ar e testado, mas
`pronta()` é `false` até o smoke com um CNO real — o card aparece cinza, não é selecionável e não
pode gerar débito. Contar como entregue antes do smoke é o erro que este doc já cometeu uma vez.

⚠️ **Erro antigo, mantido como aviso:** durante a sessão de 2026-09-09 o placar chegou a ser dito
como "11 de 18" somando matrícula e inteiro teor às linhas de certidão — misturando duas seções da
planilha. Contar as seções separadamente continua sendo a regra.

## 🟢🟢 O BLOCO DO DUC CAIU (2026-09-13) — e era falso bloqueio

**Medido pelo dono do produto, logado com o próprio CPF, contra imóvel de TERCEIRO.**

O DUC é o **Demonstrativo Unificado do Contribuinte**, da Secretaria Municipal da Fazenda. Exige
login gov.br — mas o login é **identificação, não titularidade**:

> *"selecione um dos imóveis vinculados ao seu CPF / CNPJ **ou informe o nº do SQL (código do
> contribuinte) na caixa de texto abaixo**"* — texto da própria Central de Certidões

🔴 **Prova, não indício:** com o CPF `084.***.***-78` logado, o SQL `00904606074`
(**AV PAULISTA, 1111** — sem nenhum vínculo com o consulente) devolveu o detalhamento completo.

### A porta, e ela é barata

```
GET https://duc.prefeitura.sp.gov.br/portal/forms/frm014_ConsultaSQL.aspx?doc=<SQL de 11 dígitos>
```

🔴 **O SQL vai na QUERY STRING de um GET.** Uma sessão autenticada + um GET por imóvel — não há
formulário, POST, nem captcha no caminho. É o alvo de automação mais barato desta vertical inteira.

O `frm014` devolve, numa página só:

| Bloco | Serve a |
|---|---|
| SQL, endereço e CEP | conferência |
| **Situação Cadastral do imóvel** (ex.: *"SQL cancelado"*) + **SQL ascendente** | 🟢 achado fora da planilha — diz que o lote foi unificado/desmembrado |
| **IPTU** — débitos, com "Detalhar" por parcela | **A29 / A30** |
| Contribuição de Melhoria | A29/A30 |
| **Autos de Infração do ISS da Construção Civil** | 🟢 fora da planilha |
| **Notificação de Lançamento do ISS da Construção Civil** | 🟢 fora da planilha |

### O que a Central de Certidões oferece

| Certidão | Chave | Linha |
|---|---|---|
| Conjunta de Débitos de Tributos **Mobiliários** | CPF/CNPJ raiz | — |
| **Certidões informativas e tributárias imobiliárias** | **SQL** | **A26 · A29** |
| Imobiliária de **Rol Nominal** (todos os imóveis do CPF/CNPJ) | CPF/CNPJ | 🟢 fora da planilha |
| **Recolhimento de ITBI** | **SQL** | 🟢 fora da planilha — *o vendedor pagou o ITBI da aquisição dele?* |

### 🟢 O CARDÁPIO COMPLETO da Central de Certidões (prints de 2026-09-13)

Com um **SQL de terceiro** digitado (`009.047.0166-2`, AV PAULISTA 1106, ATIVO), a Central abre
**quatro blocos**, todos operáveis:

| Bloco | Chave | Botões | Linha da planilha |
|---|---|---|---|
| **Certidão Conjunta de Débitos de Tributos Imobiliários** — *inscritos e não inscritos em Dívida Ativa* | **SQL** | `Emitir Certidão` · `Solicitar Certidão` | 🎯 **A29** |
| **Certidão Imobiliária Informativa** — *"informações contidas no Cadastro Imobiliário Fiscal… não abrange débitos"*, com link **"Certidão de Dados Cadastrais do Imóvel"** | **SQL** | `Emitir certidão informativa` | 🎯 **A27** (e candidata a A26) |
| **Certidão Imobiliária de Rol Nominal** — *"todos os imóveis cadastrados na Prefeitura, relacionados ao CPF ou CNPJ, por responsabilidade tributária"* | CPF/CNPJ | `Certidão de Rol Nominal` | 🟢 fora da planilha |
| **Certidão de Recolhimento ITBI** — *"certifica o recolhimento do ITBI para os imóveis negociados"* | **SQL** (campo próprio) | `Emitir Certidão` | 🟢 fora da planilha |

Estado do imóvel de terceiro: **"Situação regular para emissão da certidão tributária imobiliária"**.

🔴 **`Emitir` × `Solicitar` é síncrono × assíncrono.** Imóvel regular emite na hora; com pendência
vai para **análise**, que tem protocolo e acompanhamento (a Central fala em *"solicitações de análise
de pendências… validade, status dos pedidos"*). As duas metades já têm máquina nossa: fonte síncrona
comum e o relógio de expediente + painel das fontes assíncronas.

#### 🎯 A27 estava resolvida e ninguém tinha lido a própria planilha

O texto-modelo da linha A27 (e da A28) diz, com todas as letras:

> *"R$ [X] (exercício [AAAA]), conforme **Certidão de Dados Cadastrais** / Folha de Rosto IPTU ou
> Notificação de Lançamento - IPTU, emitida em [-] pela Prefeitura de [-]."*

E a **Certidão de Dados Cadastrais do Imóvel** é exatamente o que o bloco *Imobiliária Informativa*
emite, por SQL, para terceiros. **O cliente nomeou o documento na planilha, e a gente marcou a linha
como "❌ DUC com login" sem procurar.**

⚠️ **A26 (Histórico de Contribuinte) continua NÃO confirmada.** A Informativa certifica *cadastro*,
não *histórico*. É a única linha do bloco que ainda precisa de um clique para decidir.

⚠️ **Rol Nominal parece ser a exceção titularidade:** não tem campo de CPF/CNPJ na tela — usa o do
logado. Se for isso, ele serve ao **Anexo III** (patrimônio do antecessor) só com procuração. **Não
testado.**

### 🔴 DUAS CORREÇÕES neste doc, e a segunda é grande

**1. A50 e A51 NUNCA foram do DUC.** Este doc dizia *"documento é do DUC (login)"* para Histórico de
Edificação e Habite-se. **Errado:** o DUC é da **Fazenda**, e aqueles são documentos de **obra e
urbanismo** (SMUL). Eles não aparecem em lugar nenhum do portal. A50/A51 — e A53, que deriva delas —
continuam sem caminho, mas por outro motivo, e o portal certo **ainda não foi mapeado**.

**2. A29/A30 ganharam uma SEGUNDA ROTA.** Estavam 🟡 porque o portal `iptu.prefeitura.sp.gov.br`
*"não responde a ninguém"*. O DUC entrega a mesma informação por outro caminho, atrás de login.
⚠️ Não confundir os dois portais — o bloqueio medido era de um, e a saída é pelo outro.

### O que muda no placar

| | Antes | Depois |
|---|---|---|
| ❌/🟡 por "credencial do DUC" | A26, A27, A50, A51, A53 (**5**) | **A26/A27 destravam**; A50/A51/A53 saem para outra frente |
| A29/A30 | 🟡 origem morta | 🟡 **rota alternativa achada** |

**Pendente de um clique:** entrar com um SQL na Central de Certidões e listar QUAIS certidões
aparecem — é isso que confirma A26 e diz onde está o valor venal (A27).

## O quadro

| # | O que a planilha pede | Estado | Fonte / motivo |
|---|---|---|---|
| A8–A10 | Matrícula (visualização) | ✅ | `registradores_matricula` — R$ 12,84 |
| A8–A10 | Certidão de inteiro teor | ✅ | `registradores_certidao` — R$ 96,83 |
| A26 | Certidão de Histórico de Contribuinte | ❌ | portal **DUC**, com login gov.br/Senhaweb |
| A27 | Valor Venal (IPTU) | ❌ | DUC com login — **não confundir com A28**, que é o ITBI |
| A28 | Valor Venal de Referência (ITBI) | ✅ | `pref_sp_valor_referencia` — R$ 1,00 |
| A29 | Certidão de Débitos de Tributos Imobiliários | 🟡 | contrato **fechado**; a origem não responde a ninguém — ver §pendências |
| A30 | Extrato de Débitos de Tributos Imobiliários | 🟡 | idem A29 |
| A31 | Multas Administrativas / UNAI | ✅ | `pref_sp_multas_unai` — **no ar**, R$ 18,25 (taxa R$ 14,60/lauda + margem) |
| A35 | IPHAN (tombamento federal) | ✅ | `geosampa_tombamento` |
| A36 | CONPRESP + CONDEPHAAT | ✅ | `geosampa_tombamento` — contorna o Imperva do portal estadual |
| A37 | Desapropriação (DESAP) | ✅ | `geosampa_desapropriacao` |
| A38 | Melhoramento Viário | ✅ | `geosampa_melhoramento_viario` |
| A39 | Desapropriação pelo Metrô | ✅¹ | `geosampa_metro_cptm` |
| A40 | Desapropriação pela CPTM | ✅¹ | `geosampa_metro_cptm` |
| A44 | GeoSampa (restrições do terreno) | ✅ | `geosampa_geotecnico` |
| A45 | CETESB (áreas contaminadas) | ✅ | `geosampa_areas_contaminadas` — **por imóvel**, não por nome |
| A46 | SVMA — autos de infração e denúncias | ✅ | `svma_certidao_ambiental` — **já no ar**, atendimento assistido |
| A50 | Certidão de Histórico de Edificação | ❌ | documento é do DUC (login) |
| A51 | Habite-se / Regularidade da Edificação | ❌ | idem A50 |
| A52 | CND do INSS da obra (CNO) | 🟡 | `cnd_obra` — **construída em 2026-09-09**, gateada até o smoke com CNO real |

¹ **A39/A40 entregam TRIAGEM, não o ofício.** A planilha pede *"protocolo nº"* do Metrô e da CPTM;
a camada municipal diz se vale abrir o requerimento. A ressalva vai em toda resposta, inclusive na
negativa. Ver `geosampa.md` §4f.

## Além da planilha: 3 camadas que o checklist não pede (2026-09-09)

A varredura das 477 camadas do WFS, feita para medir A31 e A46, achou perguntas que a planilha do
cliente **não faz** e que pesam tanto quanto as que ela faz. Duas entraram no ar:

| Fonte | Pergunta | Estado |
|---|---|---|
| `geosampa_imovel_notificado` | O imóvel foi notificado por descumprir a **função social** (PEUC)? | ✅ no ar |
| `geosampa_vegetacao_significativa` | O lote tem vegetação protegida mapeada? | ✅ no ar |
| `geosampa_tca` | Há **Termo de Compromisso Ambiental** pendente sobre o lote? | ✅ no ar |

🔴 **A do PEUC é a mais grave da família inteira.** Notificado, o proprietário tem prazo para dar
uso ao imóvel; descumprido, entra **IPTU progressivo no tempo** (a alíquota sobe a cada ano até o
teto legal) e, esgotado o prazo, o Município pode **desapropriar pagando em títulos da dívida
pública**. A obrigação é *propter rem*: **acompanha o imóvel**. O smoke saiu com um caso didático —
`005.082.0042`, **Av. da Liberdade 338**, 1.630 m² não edificados, IPTU progressivo **já aplicado**.

🔴 **A TCA ficou gateada por horas, e o motivo virou a descoberta mais útil da leva:** o índice
espacial daquela camada **não responde a POLÍGONO contra polígono**. Medido no mesmo lote
(186.006.3274, sob o centroide de uma TCA):

| consulta | resultado |
|---|---|
| `INTERSECTS` com ponto da própria feição | 0 |
| `DWITHIN` com o POLÍGONO do lote, 0,5 m e 50 m | 0 |
| `DWITHIN` com o CENTROIDE do lote, 0,5 m | **2** |
| `BBOX` da envoltória do lote | **5** |

Com `dwithin` ela dizia "não incide" sobre lote coberto por TCA — o falso negativo que esta família
existe para não cometer. Trocado o filtro para `bbox`, o controle positivo fechou: **6 TCAs** no lote
da R. dos Piemonteses, todas da mesma incorporadora, com 150 e 35 árvores cortadas contra 349 e 131
de plantio devido.

⚠️ **A envoltória sobre-seleciona** (pode trazer TCA de terreno vizinho) e nunca perde — o lado
seguro num passivo que acompanha o imóvel. Por isso o texto dela diz **"pode incidir"** e manda
confirmar na SVMA, nunca "incide". Travado em teste.

💡 **A lição vale para a família inteira:** o defeito de geometria destas camadas tem GRAUS. Não
basta perguntar "responde a `INTERSECTS`?" — há camada que responde a ponto e não a polígono. O
controle positivo tem de ser um lote REALMENTE coberto pela feição, e não um lote vizinho de um
vértice dela; foi esse erro de amostragem que me fez achar, por um tempo, que a fonte estava certa
e a camada vazia.

**Armadilhas medidas, para não refazer:**
- `imovel_notificado` casa por `cd_sql_imovel_notificado`, que guarda o SQL **sem o dígito** (10
  caracteres). Mandar 11 devolve zero — e zero aqui viraria "não notificado".
- `vegetacao_significativa` chama a coluna do lote de `cd_lote_fiscal`, **não** `cd_lote`. Reusar o
  filtro da irmã devolve erro do GeoServer, que chega como falha e parece "nada consta".
- `termo_compromisso_ambiental` tem o mesmo defeito de geometria da área contaminada: `INTERSECTS`
  devolve **0 até para um ponto tirado da própria feição**; só `DWITHIN` acha.

## As 6 fontes construídas em 2026-09-08/09

Todas sobre o **WFS aberto do GeoSampa**, todas por **SQL do imóvel**, todas **R$ 0 de provedor**,
todas fontes de DADO (sem veredito) com a ressalva de que não substituem a certidão:

`geosampa_melhoramento_viario` · `geosampa_tombamento` · `geosampa_areas_contaminadas` ·
`geosampa_geotecnico` · `geosampa_desapropriacao` · `geosampa_metro_cptm`

Uma peça de infraestrutura (`GeoSampaProvider`) paga as seis; fonte nova na família é **1 linha no
mapa `CAMADAS` + 1 classe `Fonte` + o rito**.

## O que falta — 9 linhas, 4 bloqueios

Nem toda linha aberta está aberta pelo mesmo motivo, e a diferença decide o que fazer com cada uma.

| Bloqueio | Linhas | O que é | Sai um dia? |
|---|---|---|---|
| **Origem não responde** | A29, A30 | Débitos e extrato de tributos imobiliários | ✅ contrato e OCR prontos; sai no dia em que o portal voltar |
| **Login gov.br / Senhaweb (DUC)** | A26, A27, A50, A51 | Histórico de contribuinte, valor venal do IPTU, histórico de edificação, Habite-se | ⚠️ só com credencial DO CLIENTE, ou atendimento assistido |
| ~~sem bloqueio~~ | ~~A31~~ | ✅ **ENTREGUE em 2026-09-09** — construída e precificada no mesmo dia | |
| **Falta o SMOKE, não o código** | A52 | CND do INSS da obra (CNO) | 🟡 **construída**; abre no dia em que um CNO real provar o fluxo ponta a ponta |

🔴 **`iptu.prefeitura.sp.gov.br/login` NÃO exige login** — o nome da rota engana. A tela pede só o
número do IPTU e um captcha de 4 dígitos, e foi isso que reclassificou A29/A30 de "precisa de
credencial" para "só falta a origem responder". Quem exige credencial é o **DUC**
(`duc.prefeitura.sp.gov.br`), que é outro portal e responde por A26, A27, A50 e A51.

⚠️ **A27 (valor venal do IPTU) é a mais confundida com A28**, que já está ✅. São coisas diferentes:
A28 é o **valor de referência do ITBI** (`pref_sp_valor_referencia`, R$ 1,00, no ar); A27 é o valor
venal da planta genérica, que sai do DUC com login.

**Ordem sugerida quando a frente voltar:** ~~A31~~ (entregue) → **smoke da A52** (depende de um CNO
real e do egresso do robô) → A29/A30 (esperar a origem) → o bloco do DUC (decisão de produto sobre
credencial do cliente, não engenharia).

## Pendências, por dificuldade

**1. O bloco do portal de IPTU (A26, A27, A29, A30, A31)** — o mais valioso do que resta, porque
débito de IPTU é dívida *propter rem*: acompanha o imóvel e cai no colo do comprador.

- ✅ O portal de débitos (A29/A30) **não exige login**, o contrato está fechado em `geosampa.md`
  §6b (`Code` é o `CaptchaToken`) e o OCR acertou 5 de 5 em 2026-09-09.
- 🔴 **A consulta não responde a ninguém — nem a IP limpo com navegador real.** O dono do produto
  abriu o portal na conexão residencial dele e recebeu **"Tente novamente"**; do WSL da mesma máquina
  o `POST` resetou 5 de 5 e o `GET` trouxe o desafio TSPD de 47 KB. **Não é o nosso egresso.**
- ⛔ **Nada a comprar.** A leitura da manhã dizia que faltava "uma saída limpa" e estava errada:
  proxy, VPS ou instância nova **não resolveriam**. Ficam medidos e descartados — Webshare (10 IPs
  free, 6 países, todos recebem o desafio), IPRoyal (`403` do próprio proxy para `.gov.br`),
  Proxyrack e Bright Data (bloqueiam domínio governamental por política).
- 📋 **Derrubadas por medição:** método, cookie `TSPD_101`, corpo/token, perfil do navegador,
  HTTP/2, User-Agent, sorteio probabilístico e reputação de IP. A tabela completa está em
  `geosampa.md` §6b, para ninguém refazer.
- ⚠️ **Os resets são intermitentes** — medição única não vale aqui, tem de repetir.
- 🩺 **Canário barato, quando quiser reavaliar:** pedir a alguém em conexão comum que abra
  `https://iptu.prefeitura.sp.gov.br/` e faça uma consulta. Voltando os débitos, a fonte sai no mesmo
  dia: contrato, OCR e cliente já estão prontos.
- 🚫 **Não pedir liberação dos slugs 🔒 à InfoSimples** — decisão do dono do produto
  ([[feedback-construir-nunca-pedir-liberacao]]).

**2. A31 (UNAI — multas administrativas) — 🟢 CONTRATO MEDIDO em 2026-09-09, R$ 0.** É a
`svma_certidao_ambiental` outra vez, com outro balcão:

| Peça | UNAI (A31) | SVMA (A46, já no ar) |
|---|---|---|
| Documento | Certidão de Auto de Multa (e Extrato, sem fé pública) | Certidão Ambiental |
| Entrada | **Código de Contribuinte do IPTU** (o nosso SQL) | IPTU ou matrícula (SQL) |
| Quem emite | **a Subprefeitura do imóvel** | SVMA/CFA |
| Como se pede | Portal SP156 (ou presencial) | Portal SP156 |
| Prazo | **30 dias corridos** | análise humana em 3 setores |
| Taxa | por página impressa, tabela pública | boleto |

🔴 **UNAI = "Unificação de Cadastramento de Infrações"**, na Secretaria da Fazenda — responde por
multa de muro, calçada, limpeza e obra, POR CÓDIGO DE CONTRIBUINTE. É dívida que acompanha o imóvel,
como o IPTU.

✅ **Quem emite é a subprefeitura, e nós conseguimos derivá-la**: a camada `geoportal:subprefeitura`
do WFS que já usamos resolve SQL → subprefeitura, de graça. O operador não precisa adivinhar o
balcão.

⚠️ Não há porta automática — como na SVMA, o desfecho é **atendimento assistido**
([[project-atendimento-assistido]]), não "não temos".

✅ **CONSTRUÍDA em 2026-09-09** como `pref_sp_multas_unai`, no molde exato da
`svma_certidao_ambiental`: mesmo portal, mesma chave, mesmo bloco `EM_EMISSAO`, mesma trilha de
e-mail. 7 testes.

✅ **PREÇO ACHADO em 2026-09-09, e a fonte entrou no ar: R$ 18,25** (taxa R$ 14,60 + margem).

O valor é o item **`10.1.5.`** — *"Certidões em geral - por lauda"*, código **SAF 8295** — da Tabela
de Preços Públicos da Prefeitura, lido na planilha oficial da Secretaria da Fazenda. É a família
`10.1.x` que a carta de serviços da UNAI cita como `010.01.05`, e bate com o que ela descreve:
cobrança **por página impressa**.

⚠️ **É o preço de UMA lauda.** Imóvel com muitos autos gera certidão maior e sai mais caro — a
diferença é repasse, quem fica com ela é o município. Se certidão de várias laudas virar comum, quem
sobe é a taxa em `advocacia.unai.taxa_reais`, não a margem.

🔴 **O gate de preço continua de pé:** com `taxa_reais` em `0`, `pronta()` volta a `false` sozinha,
mesmo com a chave entre as liberadas. Se a Prefeitura reajustar e ninguém perceber, o erro passa a
ser de VALOR — não de vender sem saber o custo.

⚠️ **Vitrine: grupo "Passivo e insolvência"**, não "Ambiental" nem "Imóveis". Multa administrativa
(muro, calçada, limpeza, obra) é dívida do CONTRIBUINTE cobrada pela prefeitura — o mesmo lugar da
`pref_sp_divida_ativa` e do `pref_sp_cadin`, movidos por essa razão em 2026-08-26.

⚠️ **A planilha pede certidão E extrato na mesma linha.** Esta fonte entrega a **certidão**, que é a
que instrui escritura; o extrato tem a mesma informação, não tem fé pública e sai mais rápido. Se
virar produto, é outra chave e mais barata.

**3. A50/A51 (edificação) e A26 (histórico de contribuinte)** — o documento sai do DUC, que exige
gov.br/Senhaweb. Aqui credencial é obstáculo real, não suposição.

**4. A52 (CND de obra/CNO) — 🟡 CONSTRUÍDA em 2026-09-09, falta o smoke.** A fonte é `cnd_obra`,
sai da **mesma SPA** que o robô da `cnd_federal` já vence e reusa captcha, sessão, ordem
consultar-antes-de-emitir e download do PDF. Contrato em
[`../../plataforma/rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md) § "A MESMA SPA emite
CERTIDÃO DE OBRA".

- ⚠️ **O que falta é um CNO REAL.** Não temos nenhum: ele não sai do SQL, da matrícula nem do CNPJ
  do incorporador — quem o tem é o responsável pela obra. **Pedir um ao escritório é o próximo
  passo**, e é ele que destrava `pronta()`.
- ⚠️ **O robô ainda não está em produção, e é de propósito.** `app/` e `config/` são bind-mount, mas
  `docker/rpa/src` vem da IMAGEM — o contêiner de RPA só conhece `PJ` e `PF` até o rebuild (com tag
  NOVA). Como a fonte está gateada, ninguém alcança esse caminho; o rebuild anda junto com o smoke.
- 🔴 **A entrada da fonte é a OBRA, não o consulente.** O alvo do lote segue sendo o CPF/CNPJ de
  quem consulta; o par CNO + aferição endereça a consulta, como o SQL endereça o GeoSampa. Sem CNO
  a fonte fica INDISPONÍVEL — não chama a origem e não cobra.
- ⚠️ **A aferição é opcional para nós e obrigatória para a origem.** O padrão é `000`, que é o
  próprio placeholder da tela da Receita. Exigi-la deixaria indisponível a consulta de quem só tem
  o CNO — o caso comum de quem compra.
- 🔴 **O DV do CNO não é o mod-11 de CPF/CNPJ** (pesos `[7,4,1,8,5,2,1,6,3,7,4]`, e o fechamento
  mistura dezena com unidade da soma). Portado do bundle da origem e conferido contra ela em 200
  números, nos dois lados (`App\Support\Cno` e `public/js/campos-consulta.js`). Ele é a única
  peneira barata que existe aqui: sem o DV, um dígito trocado só aparece **depois** de dezenas de
  minutos de robô contra o captcha, para a Receita responder "não cadastrado" no fim.
- 🔴 **`000000000000` passa no DV da origem** (soma zero → DV zero) e é recusado por nós de
  propósito — o caminho não é hipotético: a normalização completa com zeros à esquerda, então
  digitar um único `0` chegaria lá.

## Decisões que valem para a frente inteira

- 🔴 **Camada é DADO, nunca certidão.** A Prefeitura publica o mapa como dado aberto **e** vende a
  certidão no balcão; só a segunda tem fé pública. Todo texto afirma "consta / não consta segundo a
  base cartográfica do Município" e diz que **não substitui** a certidão. Travado em teste nas 6.
- 🔴 **Fonte de imóvel não tem veredito.** Tombamento, unidade geotécnica e área de influência não
  são irregularidade de ninguém — são atributos do bem. Todas entram em `FonteSemVeredito`.
- ⚠️ **Cobertura é do município de São Paulo.** Imóvel de outra cidade não tem SQL: a fonte fica
  INDISPONÍVEL, nunca devolve zero — zero aqui seria "nada consta" falso.
- 🔴 **A A52 é a exceção às duas regras acima, e por isso vale dizer:** ela é CERTIDÃO (fé pública,
  com código de autenticidade), tem VEREDITO e é FEDERAL — o CNO é cadastro da Receita, então a obra
  pode estar em qualquer município do país. As seis do GeoSampa são dado cartográfico paulistano.
- 🔴 **Veredito de obra não é veredito de quem consulta.** A `cnd_obra` fica FORA da régua de
  regularidade do alvo (`CERTIDOES_BADGE`, que alimenta o `situacaoGeral` do monitoramento): quem
  consulta costuma ser o COMPRADOR, e marcá-lo de irregular porque a construção que ele investiga
  tem débito seria a mesma família de bug do `certidao_tcu`. Travado em teste.

## Log de progresso

- 2026-09-09 (TCA destravada) — o "não incide" que a segurava era **defeito de filtro**, não
  resposta da base: o índice espacial da camada não responde a polígono contra polígono (`DWITHIN`
  com o polígono do lote dá 0 até a 50 m; `BBOX` da envoltória dá 5, no MESMO lote). Filtro trocado
  para `bbox`, controle positivo fechado com 6 TCAs, e o texto passou a dizer "pode incidir" porque
  a envoltória sobre-seleciona. **As 3 camadas da leva estão no ar.**
- 2026-09-09 (3 camadas fora da planilha, R$ 0) — a varredura feita para medir A31/A46 achou
  `imovel_notificado` (PEUC), `vegetacao_significativa` e `termo_compromisso_ambiental`. **Duas no
  ar** com smoke real e controle positivo nomeado; a TCA **gateada** porque só o negativo fechou.
  Entram dois modos de filtro novos no `GeoSampaProvider` (`sql_concatenado` e `sql_lote_fiscal`) —
  a grafia da coluna do lote MUDA entre camadas da mesma casa, e usar a errada parece "nada consta".
  11 testes novos.
- 2026-09-09 (leitura da planilha ORIGINAL, R$ 0) — **A46 já estava entregue e o doc dizia ❌.** A
  `svma_certidao_ambiental` ("Certidão Ambiental — multas e denúncias (SVMA-SP)") responde à linha
  com o nome que a planilha usa, está vendável, e ninguém atualizou este quadro. Junto: a planilha
  tem **19** linhas de certidão (não 18) e a seção de registro tem **14** itens (não 2), quase todos
  atendidos pela matrícula que já vendemos. 🟢 **A31 (UNAI) saiu de "sem caminho" para "é construir"**:
  Certidão de Auto de Multa, pelo SP156, chaveada pelo Código de Contribuinte, emitida pela
  subprefeitura — que a camada `geoportal:subprefeitura` nos dá de graça. Molde idêntico ao da SVMA.
  ⚠️ Varredura do WFS (477 camadas) confirmou que **A31 e A46 não têm camada** — a entrega das duas
  é por certidão, não por mapa. Achadas de passagem, e fora da planilha: `imovel_notificado`
  (Função Social/PEUC), `GEOSAMPA_termo_compromisso_ambiental` e `vegetacao_significativa`.
- 2026-09-09 (A52 CONSTRUÍDA, R$ 0) — a fonte `cnd_obra` está no ar, **gateada até o smoke**. Uma
  classe `Fonte` + o mapa `TIPOS` no robô que já existia: a SPA passou a atender três alvos
  (`PJ` · `PF` · `OBRA`) em vez de dois, e captcha, sessão, ordem consultar→emitir e download do PDF
  não foram tocados. Entram junto `App\Support\Cno` (DV portado da origem, conferido em 200
  números contra ela) e o gêmeo dele na tela. **O que falta é um CNO real** — sem ele o smoke não
  acontece, e sem o smoke `pronta()` fica `false`. ⚠️ Achado do porte: `000000000000` passa no DV da
  própria Receita; nós recusamos.
- 2026-09-09 (recon A52, R$ 0) — **a Certidão de Obra sai da MESMA SPA da `cnd_federal`.** Rota
  `#/home/cno`, campo `niContribuinte` idêntico ao que o robô já preenche, mesmo hCaptcha, mesmos
  botões Consultar/Emitir; muda só `tipoContribuinte:'OBRA'` e o campo extra `afericao` (3 dígitos).
  Contrato completo em [`../../plataforma/rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md)
  § "A MESMA SPA emite CERTIDÃO DE OBRA". ⚠️ A entrada é o número do CNO, que **não derivamos** —
  confirmar com o escritório que eles o têm.
- 2026-09-09 (2ª remedição) — a trava de A29/A30 **não é o nosso IP**, como a entrada anterior dizia.
  Provado pelo caminho mais barato e que faltava: o dono do produto tentou do navegador dele, em
  conexão residencial, e a consulta deu "Tente novamente". Oito hipóteses caíram por medição.
  **Nenhum gasto de infra se justifica** — o item fica parado, com contrato e OCR prontos.
- 2026-09-09 — A39/A40 (Metrô/CPTM) entregues como triagem; as 3 camadas antes servidas por `bbox`
  promovidas a `dwithin` (precisas). Recon do portal de IPTU: contrato inteiro, OCR provado, POST
  travado no `TSPD_101`. Conecta gov.br descartado (é governo-para-governo). Este doc criado, e o
  `imobiliaria.md` virou diretório para recebê-lo.
- 2026-09-08 — 5 fontes no ar (A38, A35+A36, A45, A44, A37) a partir da descoberta do WFS aberto do
  GeoSampa. Anexo saiu de 2 para 9 linhas de certidão cobertas.
