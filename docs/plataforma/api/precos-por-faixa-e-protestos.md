---
status: em-andamento
atualizado: 2026-11-09
owner: Felipe
tags: [api, preco, protestos, documento, design]
---

# Preço por faixa na API própria + as duas APIs de protestos

> **Design aprovado em 08/11/2026** na conversa com o Felipe. Decisões dele estão marcadas como
> decisão; o que foi minha escolha está marcado **(minha call)**. Preço e posicionamento foram
> fechados contra medição, não contra lembrança — as medições estão no corpo.

## 1. Intenção e por quê

Um integrador real pediu a API (LM Corretora, conta 115, dono `user 656`) e listou seis fontes —
**CND Estadual MG, TJMG, TRF6 eproc, Devedores PGFN, Protestos e CND Municipal**;
**nenhuma das seis está aberta** hoje (`integravel()` devolve `true` para apenas 6 APIs: as 3 do
registro de imóveis, TJGO e as 2 do CAR). Duas das seis — protestos — a gente tem com margem
grande e o concorrente de catálogo cobra 2 a 4× mais. Isso virou duas frentes:

1. **Vender protestos pela API**, em duas portas (sem data e com data).
2. **Arrumar o preço da API inteira**, que hoje é um piso único de R$ 0,30 (`api.preco_consulta`)
   mais exceção manual por fonte — estrutura que não distingue o que nos custa R$ 0,015 do que nos
   custa R$ 0,26, e por isso ou deixa dinheiro na mesa ou vende abaixo do custo.

### O mercado, medido

| Concorrente | Piso | Preço modal | Documento |
|---|---|---|---|
| **Direct Data** (catálogo V5.8, 30/10/2026, público) | R$ 0,16 | **R$ 0,36** (95 das ~130 linhas de preço) | flag `GERARCOMPROVANTE`, **sem sobretaxa publicada** |
| **InfoSimples** (o que ela cobra de NÓS, 943 chamadas em 90 dias) | R$ 0,15 | médio R$ 0,2366, teto R$ 0,30 | `site_receipts[]` incluso |

⚠️ O número da InfoSimples é **custo nosso**, com nosso volume — a tabela dela para um cliente novo
é igual ou mais alta. O comparável público que o cliente lê é o R$ 0,36 da Direct Data.

### Protestos: onde está o dinheiro

| | Nosso custo | Direct Data (público) |
|---|---|---|
| resumo / básica (sem data) | R$ 0,28 (Sollos #39/#40) | **R$ 2,95** |
| — (intermediária deles) | — | R$ 3,50 |
| com data, por cartório | R$ 1,80 (Sollos #217) | **R$ 8,10** |

A "IEPTB Completa" deles descreve exatamente a nossa `protestos`: detalhe por cartório (nome,
endereço, telefone, cidade, UF), quantidade e valor total por cartório, data e valor de cada título,
matriz e filiais no CNPJ.

## 2. Goals, non-goals, anti-goals

**Goals**

- Duas APIs de protestos abertas a cliente, com payload completo.
- Uma estrutura de preço por **faixa** que se explique em uma frase e proteja o caixa.
- Documento oficial como **parâmetro** pago, nas fontes em que ele existe.

**Non-goals**

- Cascata (resumo → com data) no servidor da API. Fica só nos relatórios, como está.
- Mexer na cobrança da tela/área logada. Este design é do canal API.
- Histórico/retenção de documento não pedido.

**Anti-goals** (fracasso mesmo funcionando)

- Vender qualquer fonte **abaixo do custo real** do caminho que roda.
- Encadear chamadas por conta própria e gastar dinheiro que o integrador não pediu.
- Entregar documento gerado por nós com a palavra "oficial" quando a origem não emitiu documento.

## 3. Decisões

### 3.1 Cascata de protestos: fica no sistema, não entra na API — decisão

🔴 **Superado em 11/11/2026 do lado do sistema: a cascata está DORMENTE e o R1/R4 rodam a de datas
direto.** A Sollos desativou as consultas de resumo (#39 PF e #40 PJ) no nosso contrato, então
`relatorios.composicao.protestos` passou a ser a cadeia `protestos` → `protestos_resumo` →
`cenprot_sp_protestos`: a primeira disponível entra, e hoje é a COM data (R$ 1,80 de custo). O código
da cascata continua em `GerarRelatorioJob` (linhas ~468–477) guardado por
`algumLoteTem('protestos_resumo')` — ele volta a valer sozinho se a Sollos religar os ids. A decisão
abaixo, de **não** encadear na API, segue valendo.

Como era até 10/11: o R1/Essencial e o Inquilino rodavam `protestos_resumo` na etapa principal e
**só** acrescentavam a irmã `protestos` quando o resumo dava `POSITIVA`, via
`Composicao*::protestosComDatas()` (chave em `relatorios.composicao.protestos_datas`). O motivo está
medido no docblock de `ProtestosResumoFonte`: **a Sollos cobra o nada consta**, então rodar a de
R$ 1,80 à toa era dinheiro fora — R$ 1,52 por alvo limpo, que hoje se paga para não entregar laudo
sem o tema.

Na API não se repete isso: **quem decide gastar é o integrador**. Encadear por dentro transformaria
uma chamada de R$ 1,49 em R$ 5,98 sem pedido, e ele perderia a capacidade de orçar. A documentação
pública explica o padrão ("chame a resumo; se vier positivo, chame a com data") e para aí.

Não extrair framework de pipeline: a decisão é 3 linhas e tem um consumidor. Se aparecer o segundo,
vira helper de ~10 linhas. **(minha call)**

### 3.2 Duas `EspecificacaoApi` novas — decisão

| Slug da API | Fonte | Custo | **Preço** | `integravel()` |
|---|---|---|---|---|
| `protestos-resumo` | `protestos_resumo` (Sollos #39 PF / #40 PJ) | R$ 0,28 | **R$ 1,49** | 🔴 `false` desde 11/11/2026 — a Sollos desativou #39/#40 no nosso contrato (`400 "Esta consulta está desativada."`, lote #1110). Card publicado, endpoint fechado; o preço fica escrito para o dia em que voltar |
| `protestos` | `protestos` (Sollos #217) | R$ 1,80 | **R$ 4,49** | `true` |

- Payload **completo** — somos provedor de dados: quantidade, valor total, títulos com valor,
  cartórios com nome/endereço/telefone/cidade/UF e, na segunda, `data_protesto` por título.
- **Nenhuma das duas tem documento**: as duas implementam `FonteSemComprovanteDaOrigem` (a Sollos
  devolve só dados). O comprovante nosso continua saindo incluso e **sem taxa**. Não chamar de
  "oficial" em lugar nenhum — a certidão de protesto se pede no cartório indicado.
- `data_vencimento` volta igual a `data_protesto` na origem (medido): não publicar as duas.
- Nenhuma variante informa credor/apresentante (campos vazios, medido): não prometer "quem
  protestou".
- As duas estão em `advocacia.fontes_exigem_deposito`. **Isso continua valendo no canal API**
  **(minha call)** — é a mesma conta PJ e o mesmo risco de inadimplência que motivou a regra.

### 3.3 Preço por faixa — decisão

Preço único é impossível por aritmética: a R$ 0,25 flat, fonte de revenda dá prejuízo (custo médio
0,2366; menos ~15% de imposto sobram 0,2125). A faixa é conta, não marketing.

| Faixa | **Preço** | + documento oficial | Quem entra |
|---|---|---|---|
| **Própria** | **R$ 0,19** | R$ 0,29 | caminho 100% nosso, etapa única: eproc (TJMG, TRF6), certidões dos nossos robôs, PGFN base própria, CNDT robô, processos, **CAR** |
| **Revenda** | **R$ 0,39** | R$ 0,49 | o que sai por provedor pago: CND estadual/municipal nas UFs sem robô, Cenprot, **CAFIR** |
| **Preço próprio** | 1,49 / 4,49 | — | `protestos-resumo` / `protestos` |
| **Emolumento** | repasse + margem | incluso (é o produto) | as 3 do registro de imóveis |

Racional, para quem for mexer depois:

- **R$ 0,19 já ganha a comparação real** (R$ 0,36 público da Direct Data, −47%) com 13× o custo.
  Descer a R$ 0,14 não ganha venda nova e joga fora 26% da receita da faixa mais usada.
- **R$ 0,29 com documento** fica 19% abaixo deles **e entrega mais**: o PDF deles é render próprio,
  o nosso é o arquivo da origem (§3.5).
- **R$ 0,39 na revenda** protege o caixa: líquido de imposto são R$ 0,33 contra custo de até R$ 0,30.
- **Protestos é a maior margem absoluta**: R$ 4,49 contra R$ 8,10 deles economiza 45% para o cliente
  e deixa ~R$ 2,02 líquidos por chamada.

Frase comercial aprovada: *"fontes próprias a R$ 0,19, certidões com o PDF do próprio tribunal a
R$ 0,29, protestos nacionais com data a R$ 4,49 — metade do que a Direct Data cobra."*

#### CAR e CAFIR entram no preço novo — decisão, com ressalva medida

- `car_imovel` (provider `sicar_wfs`) e `car_demonstrativo` (provider `sicar_demonstrativo`) custam
  **R$ 0** → faixa própria, **R$ 0,19**. Hoje estão em `api.precos_por_fonte` a R$ 2,99 (decisão de
  20/10): é corte de 94%. **Conferido: nenhum cliente paga esse preço** — `provedor_custos` tem 1
  chamada `interno_legado` de cada e zero de origem `api`. Não há contrato a honrar.
- `cafir_imovel` sai por **InfoSimples, custo R$ 0,26** → faixa de **revenda, R$ 0,39**. A R$ 0,19
  perderia R$ 0,07 por chamada. Se um dia virar caminho próprio, muda de faixa junto com o custo.

### 3.4 Documento oficial é parâmetro, e sem ele não se guarda nada — decisão

- O cliente **pede** o documento na chamada da consulta (parâmetro). Sem o parâmetro: não arquiva,
  não ocupa armazenamento da conta, não fica PDF de terceiro guardado sem venda (também melhor para
  LGPD), e `documento_url` **não aparece** na resposta.
- **Nunca base64.** A resposta leva `documento_url` apontando para
  `GET /v1/consultas/{protocolo}/documento` — contrato que já existe e já é assim; `comprovante_arquivo`
  nunca vai no payload. O download permanece **grátis e sem ida à origem** (releitura de disco).
- Consequências a documentar na doc pública: quem errou o parâmetro **paga consulta nova**, e a
  certidão nova sai com **data nova** (importa para juntada em processo).
- Nada disso muda a área logada: lá o comprovante continua sendo arquivado como hoje.

Medido na Direct Data em 08/11 (smoke pago autorizado, 2 chamadas, alvo CNPJ próprio): o desenho
deles é idêntico — `GERARCOMPROVANTE` default `Desabilitar`, e `/api/Historico?Extensao=pdf` devolve
`404` para a chamada feita sem o flag. **Pedir o documento depois é impossível lá também.**
Ledger: [`../../provedores/directdata/smokes.md`](../../provedores/directdata/smokes.md), seção 2026-11-08.

### 3.5 Taxa de R$ 0,10 só onde o documento é da ORIGEM — decisão

Três grupos, e o critério é quem emitiu o arquivo:

| Grupo | Marcação hoje | Taxa |
|---|---|---|
| Sem documento da origem (protestos, investigativas, CETESB, SIAM…) | `FonteSemComprovanteDaOrigem` | **nenhuma** — o comprovante é nosso e vai incluso |
| **Documento da origem, que não é a compra** (certidão TJMG, TRF6, CND MG, CND municipal) | **não existe marcador** | **R$ 0,10** |
| Documento É a compra (matrícula, inteiro teor, pesquisa prévia) | `FonteDocumentoEntrega` | nenhuma — já está no emolumento |

O grupo do meio precisa de **contrato novo** (marcador, sem método), não de array de chaves. É a
razão escrita nos dois contratos vizinhos: lista em outro arquivo envelhece calada e a próxima fonte
nasce no grupo errado. Nome sugerido: `FonteDocumentoOficialDaOrigem` **(minha call — o nome é do
builder)**.

🔴 **O que "oficial" significa aqui, e é diferencial de venda:** a Direct Data devolve um
**render próprio** (`Producer: OpenPDF 2.4.0`, gerado no mesmo segundo da chamada), que reproduz o
texto da certidão com número e instrução de conferir autenticidade no portal. Nós arquivamos **o PDF
que o órgão emitiu**. A doc pública pode dizer isso; não pode dizer o contrário.

### 3.6 O piso desce, mas com guarda de custo — decisão

`api.preco_consulta` sai de R$ 0,30 para **R$ 0,19**, e isso só é seguro com a guarda abaixo.

🔴 **A guarda NÃO pode usar `CustoFonte::de()`.** Medido em 08/11: `CustoFonte::de('cnd_estadual')`
devolve **R$ 0,00** porque a chave tem caminho direto liberado (`cnd_estadual_direta_mg`) e o
resolver assume que o direto cobre a fonte toda — mas ele cobre **só MG**. Nas outras UFs a chamada
sai pela InfoSimples e custou R$ 0,2232 em 65 chamadas em 60 dias. Mesma armadilha em
`cnd_municipal`, cujo caminho próprio (`webcidadao`) atende **só Piumhi/MG**.

Regra: **fonte cujo custo depende de UF/município precifica pelo PIOR caminho** (revenda), e a
verificação de "preço ≥ custo" se faz contra o **máximo real de `provedor_custos`** nos últimos 90
dias, não contra `CustoFonte`. Teste automatizado que falhe quando uma fonte aberta ficar abaixo
disso. **(minha call — a forma do teste é do builder.)**

## 4. Restrições que já existem e valem aqui

Do [`padrao-de-implementacao.md`](padrao-de-implementacao.md) e do `CLAUDE.md` — não reinventar:

- **API nova = 1 `EspecificacaoApi` + 1 linha no `CatalogoApisProprias`.** O catálogo É o roteador;
  `integravel()` nasce `false` e é ele que abre a porta.
- **Escopo por fonte** (`consultas:{slug}`), derivado de `EscoposApi`, nunca lista à mão. Token sem
  escolha (`consultas:todas`) alcança toda API aberta.
- **Rota nova exige `php artisan route:cache`**; `bootstrap/app.php` é bind de arquivo.
- **Lote da API roda na fila `api`**, consumida só por `worker-api`. Código/config novo exige
  `docker restart oficialdata-worker-api-1` junto dos outros workers.
- **Testes da API em banco próprio:** `./vendor/bin/pest -c phpunit-api.xml`.
- **Nenhuma chamada paga em teste** (três camadas: `app-test` sem credencial e sem rota ao robô,
  `TestCase` com `rpa.token` falso, autorização por arquivo).
- **Documentação pública não cita `Idempotency-Key`.**
- Preço vive em **config** (`api.preco_consulta`, `api.precos_por_fonte`), nunca em código.

## 5. O que fica para quem implementar

- Nome e local do contrato marcador do §3.5; forma do teste de guarda do §3.6.
- Nome exato do parâmetro de documento na requisição e sua grafia na doc pública.
- Chaves de config das faixas (própria/revenda) — faixa pode ser derivada do provider da fonte ou
  declarada; quem implementa escolhe, desde que **uma fonte nova não nasça na faixa errada em
  silêncio**.
- Texto da doc pública das duas APIs de protestos, incluindo o padrão de cascata do cliente.
- Ordem de entrega sugerida: faixas + guarda primeiro (mexe no que já vende), protestos depois.

## 6. Pendência externa, sem bloqueio

O **preço do comprovante na Direct Data** segue desconhecido: não está no catálogo V5.8 (3.965
linhas, zero menção), nem no site, nem no OpenAPI, e `metaDados` não tem campo de custo (não existe
endpoint de saldo nos 160 do spec). Só o extrato do painel autenticado responde — as duas
`consultaUid` do smoke de 08/11 isolam a comparação. Se aparecer sobretaxa, é uma linha de config
daqui.

## Estado da implementação — 09/11/2026

Decisões que vieram da conversa depois do design e que valem como contrato:

- **Dentro da cota o documento oficial é GRÁTIS.** A cota zera a célula inteira; não há marca nem
  valor congelado como no cartório. Assinante com token leva o PDF arquivado sem pagar os R$ 0,10.
- **Fornecedor não se declara ao cliente.** Nem na doc, nem no payload, nem em mensagem de erro;
  campo de resposta que identifique o provedor é removido no normalizador da fonte. A classificação
  própria/revenda é interna — é ela que impede vender abaixo do custo. O que não se escreve é copy
  afirmando integração própria na origem onde não há.
- 🔴 **`api.preco_consulta` deixou de existir.** Ela era preço de consulta, piso de canal E piso da
  nossa taxa no ato de cartório ao mesmo tempo. Virou três chaves: `api.faixa_propria` (R$ 0,19),
  `api.preco_revenda` (R$ 0,39) e `api.piso_taxa_cartorio` (R$ 0,30, **inalterado** — descê-lo junto
  derrubaria 37% da taxa de cartório de quem paga ao custo, o que não foi decidido).
- **A faixa é o PREÇO do canal, não um piso** — a tabela da tela não vaza mais para a API. Exceção:
  preço decidido para aquela conta (`preco_negociado`, `taxa_integrador`, `taxa_do_plano`) continua
  soberano e ali a faixa volta a ser só piso, senão um acordo fixo de R$ 1,25 passaria a cobrar
  R$ 0,19 porque o canal mudou de preço.

Entregue e verde:

- [x] **Faixa por provider** — `App\Support\Api\FaixaPrecoApi` (`de`, `precoDe`, `precoCobreCusto`),
  ligada nos dois pontos de `CatalogoFontesAvulsas`. Provider não classificado **estoura**.
  `tests/Feature/Api/FaixaPrecoApiTest.php` e `PrecoPorFaixaTest.php`.
- [x] **Guarda de custo** contra o custo declarado (`advocacia.custo_provedor`, ou `custoCreditos()`
  sem linha na tabela), só para provider que fatura. ⚠️ O cruzamento com o histórico real de
  `provedor_custos` **não** roda em teste (o banco do `phpunit-api` nasce vazio) — fica pendente o
  comando de produção `api:conferir-faixa-preco`.
- [x] **CAR na faixa própria** (saiu de `api.precos_por_fonte`, era R$ 2,99) e **CAFIR na revenda**
  (InfoSimples, custo R$ 0,26 — a R$ 0,19 daria prejuízo).
- [x] **Contrato `FonteDocumentoOficialDaOrigem`** nas certidões TJMG, TRF6 direta, CND estadual
  (direta de MG e a genérica) e CND municipal (direta e a genérica) e na CNDT.
- [x] **Parâmetro `documento_oficial`** nos dois controllers, no bloco decidido pelo SERVIDOR, com a
  taxa de R$ 0,10 e o gate de arquivamento em `ProcessarConsultaJob::consultarFonte`.
- [x] **`documento_oficial` na DOC de toda API do grupo** (07/12/2026). Até ali só a CND estadual por
  UF o publicava; as demais arquivavam só com ele e a página não o citava. Hoje sai da fonte
  (`EspecificacaoApiBase::comDocumentoOficial`), guardado por `DocumentoOficialTest`.

🔴 **O que falta está em [`handoff-2026-11-09-o-que-falta.md`](handoff-2026-11-09-o-que-falta.md)**, com o prazo de 10/11 prometido ao integrador.

Pendente (lista antiga): a doc pública e o deploy
([plano](../../superpowers/plans/2026-11-08-api-faixas-preco-e-protestos.md), tasks 4 a 6).

⚠️ **Falha de suíte que não é desta frente:** `InteiroTeorProprioTest:149`,
`ProtocoloCaminhoDiretoApiTest:173` e `ConsultaApiTest:574` batem `422` por uma guarda nova e não
commitada no `ConsultaDocumentoController` ("O documento precisa estar arquivado para entrega sem
identificação do requerente"), de outra sessão. `PrecoCanalApiTest:50` é teste de TELA e as duas
edições de preço são gateadas por canal.

## Log de progresso

- 2026-11-09 — Faixas, guarda de custo, contrato do documento oficial e parâmetro de R$ 0,10
  implementados e verdes; `api.preco_consulta` dividida em três chaves. Protestos e doc pública
  seguem pendentes. Nada commitado (regra de 06/11).
- 2026-11-08 — Design fechado com o Felipe: faixas R$ 0,19 / R$ 0,39, documento oficial +R$ 0,10,
  protestos R$ 1,49 / R$ 4,49, CAR para R$ 0,19 e CAFIR para R$ 0,39, cascata só no sistema.
  Smoke pago na Direct Data autorizado e registrado no ledger do provedor. Nada implementado ainda.
