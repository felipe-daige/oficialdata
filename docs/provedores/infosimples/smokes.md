---
status: em-andamento
atualizado: 2026-09-05
owner: Claude
tags: [infosimples, provedor, smoke, pago, ledger]
---

# InfoSimples — ledger de smokes pagos

> **Append-only.** Toda chamada paga de descoberta entra aqui com data, escopo, resultado e custo.
> Contrato: [`README.md`](README.md). Catálogo de slugs: [`catalogo.md`](catalogo.md).
>
> **Antes de rodar um smoke:** salve a saída em arquivo (`comando > smoke.txt 2>&1`). Reler é
> grátis; repetir cobra outra chamada.
>
> **Total declarado até 2026-09-05: R$ 13,76** em 13 rodadas com custo registrado (soma da coluna
> Gasto). Não é o extrato — rodadas com `—` e chamadas não billable não entram.


Só respostas com `header.billable=true` entram. A conciliação definitiva é o extrato da InfoSimples.

| Data | Escopo | Chamadas / resultado | Gasto |
|---|---|---|---|
| 2026-07-23/24 | Fontes PF nativas (21 fontes) | params confirmados; `612` tratado como Negativa onde cabe | — |
| 2026-07-27 | Verticais SP, 1ª rodada (13 endpoints billable) | CCM `200`; MTE `620`; SIT `612`; CADIN `612`; MP-SP `612`; PGE-SP dívida `612`; PGE-SP CNDT `620`; CARF `612`; CADE `200` (6 processos); CVM `612`; SEEU `612`; OFAC `200` (4); ONU `200` (2); ICIJ `200` (1). `pref/sp/divida-ativa` e COMPROT: `600`/`615` **não billable** | R$ 2,96 |
| 2026-07-27 | Rodada positiva dirigida | CVM `200` e CARF `200` por número público; SIT `200` por CNPJ do cadastro do MTE; MP-SP 3×`612`; CADIN 3×`612` | R$ 1,92 |
| 2026-07-27 | CCM CNPJ | `200`, ficha completa, PDF arquivado | R$ 0,20 |
| 2026-07-28 | TJSP 1º e 2º grau | 6 chamadas, `200` com relação preenchida nos dois; **2 foram re-execuções evitáveis** | R$ 1,20 |
| 2026-07-28 | TJSP PF (CPF de teste) | `612` — não provava não-indexação; provado depois pelo lote 271 (`200`, 4 processos) | R$ 0,20 |
| 2026-07-29 | `cgu/cnc-tipo1` | 1 chamada, CNPJ próprio do dono da conta: `200`, 5 bases "Nada Consta", certidão emitida com PDF e validade de 30 dias. **`header.price` real = R$ 0,24** (o exemplo do painel dizia `0.00002`) | R$ 0,24 |
| 2026-07-29 | `cgu/cnc-tipo2` | 2 chamadas (dois CPFs autorizados): ambas `200`, 3 bases (CGU-PAD, ePAD, Banco de Sanções) "Nada Consta", PDF e validade de 30 dias. Mesmo preço da tipo1 | R$ 0,48 |
| 2026-07-31 | `tjsp/pedido-civel` + `tjsc/pedido-certidao` (F5) | 2 chamadas, **`620` billable nas duas** = autorização de 1ª vez pendente no GOV.BR, com a URL do portal em `errors[]`. ⚠️ **`620` é porta de ACESSO e NÃO valida valor de param** — descarta só o `606` (presença, validada antes da chamada); **`607` segue em aberto** (suspeitos: `municipio`, `uf`, `pais`). Alvo: CNPJ da empresa própria do dono — a etapa 1 protocola pedido REAL no tribunal. ⚠️ **Diagnóstico superado em 2026-08-02** — ver linha abaixo | R$ 0,52 |
| 2026-08-02 | `tjsc/pedido-certidao` + `tjsp/pedido-civel` — **reteste do `620`** | Mesmo alvo (`63112970000107`, `--com-cadastro`). **TJSC `200`** (`numero_pedido: 7253495`, `tipo_certidao`, `cpf_cnpj` só a RAIZ `63112970`, `site_receipt` `.html`) ⇒ credencial GOV.BR de sistema **funciona**, `607` descartado, params fechados. **TJSP `620` de DUPLICIDADE**, não de autorização: "Já existe(m) pedido(s)… Aguarde o processamento do pedido atual" ⇒ o pedido de 07-31 seguia pendente 2 dias depois, e `obter-cert-1grau` está INDISPONÍVEL na origem. 🔴 **Os dois pedidos ficaram ÓRFÃOS** (smoke não grava `certidao_pedidos`) | R$ 0,52 |
| 2026-08-02 | `tjms/pedido-cert` — 4 tentativas | **4× `615` seguidos**, `billable: false`, R$ 0,00. Params corretos (`comarca: "Dourados"`, `modelo: "WEB - Ação Cível"`, alvo MS/Dourados) — é a origem fora, não a chamada. O `200` de 2026-07-22 segue valendo como prova de contrato | R$ 0,00 |
| 2026-07-31 | `tjsp/primeiro-grau` — **paginação e movimentações** (monitoramento processual) | 9 chamadas no alvo `02558157000162` (Vivo, 40 páginas): págs. 1, 2, 40, repetição de 1 e 2 ~40 min depois, págs. 3-5, e 1 por `processo`. Corpus congelado em `tests/Fixtures/Consultas/`. Achados no bloco abaixo | R$ 1,80 |
| 2026-08-15 | **SIGEF: cadeia descoberta → detalhe** (`incra/sigef/parcelas` + `incra/sigef/detalhes-parcela`) | Alvo rural REAL do acervo (RIO CORRENTE AGRICOLA S/A, `14972350000124`). Parcelas: `200`, **94 parcelas**, 10 na pág. 1 de 10. Detalhe por UUID: `200`, cartório+município+UF+matrícula+situação. Ver conclusões abaixo | R$ 0,60 |
| 2026-08-15 | `inpi/marcas-titular` (alvo com acervo grande) | Petrobras `33000167000101`: `200`, **1.022 marcas**, 20 na pág. 1 de 52. Provou o caminho POSITIVO do `PatrimonioService` (o negativo já tinha dado de produção) | R$ 0,20 |
| 2026-08-21 | `registradores/matric/lista` — reconciliação do lote #354 | `200` em 2,07 s. **A lista vem ANINHADA em `data[0].pedidos[]`**, ao lado de `informacoes_conta` (que traz `normalizado_creditos: 152.26` — saldo do portal pelo mesmo preço do `info-conta`). Só 2 pedidos na conta, ambos de 11/08 em Taquaritinga-SP: **o pedido do lote #354 (Dourados/MS, 21/08) NÃO foi protocolado** — o `605` de timeout não gastou emolumento e o estorno de R$ 43,00 estava certo. Forma do item: `protocolo`, `data` (d/m/Y), `matricula`, `cartorio` (rótulo `01º - TAQUARITINGA - SP`), `valor_total` + `normalizado_valor_total`. **Não cobre `certid/*`** (reconfirmado). | R$ 0,20 |

Teto autorizado da rodada SP: R$ 10,00 — **R$ 5,08 consumidos**, saldo R$ 4,92.
(A rodada de monitoramento processual, R$ 1,80, foi autorizada à parte.)

### `tribunal/tjsp/primeiro-grau` — paginação instável e janela de movimentações

Medido em 2026-07-31 com 9 chamadas pagas. Vale para qualquer consumidor da fonte, não só o
monitoramento — spec do produto em [`../../produtos/monitoramento-processos/`](../../produtos/monitoramento-processos/README.md).

**1. `ultimas_movimentacoes` tem teto fixo de 5.** Em 70 processos distintos, todos vieram com 5.
Cada item é `{data: "dd/mm/yyyy", movimento: "texto"}` e o texto carrega o **teor do ato**
(`Teor do ato: ...` em 29 dos 350 registros) e a **data futura de publicação**
(`Data da Publicação: dd/mm/aaaa` em 38). Datas em `dd/mm/yyyy` ⇒ `DataBr::parse`.

**2. Consultar por `processo` NÃO amplia a janela.** O param filtra corretamente (devolve 1
processo, `paginas: 1`, mesmo preço R$ 0,20) mas **ainda só 5 movimentações**. Não existe consulta
profunda nesse endpoint — quem precisa de histórico completo tem de acumular por varredura própria.
O param foi plumbado em `TjspProcessosFonteBase::params()` (`chaveParamProcesso()`; o 2º grau usa
`numero_processo`).

**3. A relação não é ordenada por movimentação.** É ordenada por `distribuicao` ascendente. A
página 1 continha o processo que se movimentou naquele mesmo dia **e** 15 parados havia 10 meses.
Ler só a página 1 para detectar mudança produz falso negativo.

**4. A paginação é INSTÁVEL — rows empatadas embaralham entre requisições.** No alvo medido, 32 de
50 registros compartilham exatamente `24/09/2025 às 01:39 - Direcionada` (redistribuição em massa).
Efeitos medidos:

- **duplicata entre páginas adjacentes:** pág. 1 ∩ pág. 2 = 5 processos; pág. 2 ∩ pág. 3 = 3.
  Não-adjacentes não se cruzam;
- **cobertura de um bloco contíguo:** págs. 1-5 = 125 slots ⇒ **117 processos distintos, 6% de
  perda**. Duplicata é inofensiva (dedup por número); a omissão equivalente é **silenciosa**;
- **o prefixo de chave única é estável, o bloco empatado não:** repetindo a pág. 1 depois de ~40
  min, as 7 primeiras posições vieram idênticas e as 5 substituições ocorreram **todas** dentro do
  bloco `24/09/2025 às 01:39`. A pág. 2 manteve o conjunto e trocou a ordem.

**Consequência para qualquer feature que enumere acervo:** `paginas × 25` é teto, não contagem;
uma varredura isolada **não** enumera tudo; a fonte de verdade é a **união acumulada** de números
distintos entre varreduras, que só cresce. Nunca excluir processo por ausência numa varredura.

**Como não desperdiçar:** salvar a saída completa do smoke em arquivo antes de ler. Re-executar a
mesma chamada para ler outro trecho da resposta é dinheiro jogado fora — aconteceu duas vezes no
TJSP.

**Pendências operacionais dos smokes:**

## Pendências levantadas pelos smokes

1. Autorizar manualmente no GOV.BR o **MTE** e a **PGE-SP** para o login configurado (autorizações
   independentes) antes de repetir smoke de cada certidão.
2. OFAC/ONU/ICIJ foram liberadas sem inferir `min_score`: todo resultado é hipótese que exige
   revisão humana. Antes de uso decisório, definir limiar e política de homônimos.
3. Concluir DPIA/RIPD, acesso e retenção antes de qualquer liberação do **SEEU**.
4. Criar inputs próprios antes de usar dívida ativa municipal (placa/SQL), COMPROT (período) ou
   CADE (processo/documento) — não adaptar esses endpoints ao formulário CPF/CNPJ.
5. Não retentar COMPROT enquanto o provedor não retirar a pausa. No CADIN, encaminhar ao suporte o
   alvo que repete `600`.
6. `consulta:smoke-fonte` ainda **não** aceita placa/SQL/processo/período e **não arquiva
   comprovantes** — não repetir chamada paga só para recuperar URL de recibo.
7. Validar o fallback de arquivamento **HTML** observado no comprovante da CVM.

---


## 2026-08-15 — SIGEF, o que a chamada real ensinou

Custou **R$ 0,60** (2 chamadas) e derrubou quatro suposições. Preço real medido: **`header.price`
= R$ 0,30** nas duas — acima da faixa R$ 0,20–0,26 que os docs vinham repetindo.

1. ✅ **`codigo_parcela` (UUID) existe mesmo** — `dca4a53a-236c-439e-aaa6-d2bb66a5e179`. A cadeia
   `parcelas → detalhes-parcela → matric/pedido` está provada, não inferida.

2. 🔴 **A `matricula` da DESCOBERTA vem suja: `"4528 (1 de 12)"`.** No detalhe vem limpa (`"4528"`).
   Quem alimentar `registradores/matric/pedido` com o valor da descoberta manda um número que a
   validação recusa — ou, pior, que o cartório não reconhece. **A matrícula utilizável é a do
   detalhe.** Isso sozinho justifica o endpoint de detalhe, além do município/UF.

3. 🔴 **`registro_situacao = "Não confirmado"` na PRIMEIRA parcela real testada.**
   `situacao_parcela` = *"Certificada - Sem Confirmação de Registro em Cartório"*. Ou seja: o caso
   que o guard foi escrito para pegar não é raro — apareceu de cara. Vender a matrícula sem essa
   ressalva faria o cliente gastar emolumento (R$ 31+) num documento que pode não corresponder à
   parcela.

4. 🔴 **Detentor vem MASCARADO**: `nome: "XXXXXXRRENTE AGRICOXXXXXX"`,
   `cpf_cnpj: "**.*72.350/0001**"`. Mesma família do CNPJ mascarado do clearance
   ([[project-clearance-cnpj-mascarado]]). Não é lixo de parsing — é máscara da origem. A tela não
   pode exibir esse nome como se fosse a razão social; quem identifica o alvo é o documento
   consultado, não o campo `detentor`.

5. A parcela de um alvo de **MS** está em **MT (Itiquira)** — a fonte é nacional de fato, e o
   município do imóvel não segue a sede do detentor. Não presumir UF do alvo.

Confirmou também as 3 correções do mesmo dia em `SigefParcelasFonte`: `total_registros` = **94**
(antes reportaria 10, o tamanho do corte), `tem_mais_paginas: true` com `total_paginas: 10`, e
`nome` preenchendo a descrição (`"Fazenda Rio Corrente - GLEBA A"`).

## 2026-09-05 — CND Federal: o que a revenda entrega quando o robô não entrega

**Motivo:** os lotes #568/#569 (2026-09-04) tiveram a `cnd_federal` em `retry` — o nó de RPA amd64
ficou inalcançável. Pergunta do Felipe: *"consulta na InfoSimples, vê se sai algo"* — ou seja, o
robô falhou por acaso, ou aqueles alvos não têm certidão emitível?

**Instrumento:** `consulta:smoke-fonte cnd_federal --cpf=… --birthdate=… --force --dump=…`
(`FonteRegistry` direto, sem passar pelo `CaminhoDiretoResolver` — vai à revenda de propósito).

| Alvo | CPF | code | Desfecho | Gasto |
|---|---|---|---|---|
| Alison Woiand (lote #568) | `086.744.419-39` | `611` | INDETERMINADO — "informações insuficientes para emitir pela Internet" | R$ 0,30 |
| Leandro Mussi (lote #569) | `158.206.068-17` | `200` | **Positiva com efeitos de negativa** (REGULAR), certidão `8237.580D.3235.3E80`, validade 20/02/2027 | R$ 0,30 |

**Total: R$ 0,60.** Nada cobrado do cliente, nada persistido.

### Achados

- 🔴 **A revenda NÃO é um caminho melhor — é o mesmo caminho.** No alvo do #568 ela devolve o
  mesmo `611` que o robô traduz como `SemDireitoCertidao`: a Receita não emite pela internet para
  aquele CPF, por caminho nenhum. O `INDETERMINADO` que o cliente viu na tela estava CERTO, e o
  estorno também.
- ⚠️ **Mas no #569 sairia certidão.** Ali o robô falhou por infraestrutura (nó amd64 mudo), não por
  recusa da origem — e, **sem fallback** (decisão de 2026-09-04), o cliente ficou sem um documento
  que existe e é obtível por R$ 0,30. É o preço concreto da independência do provedor: **1 em 2**
  nesta amostra. Amostra pequena; serve para dimensionar, não para reverter a decisão.
- ⚠️ **PF exige `birthdate`** — sem ele a fonte nem sai (`aplicavelPara` barra antes, sem cobrar).
  A data mora no `_alvo_contexto` do resultado persistido.
- ⚠️ `611` é **billable**: a origem cobra para dizer que não consegue emitir.

## 2026-08-31 (3ª rodada) — CAR provado, ONR mapa quebrado na origem, e o CAR veio do MapBiomas

**Onde achei número de CAR real, de graça:** a plataforma pública do **MapBiomas Alerta** publica o
laudo de cada alerta com o CAR sobreposto **na própria URL**
(`/alerta/612986/car/MG-3103405-4266D811310B4471B6F18330051D1255`). SICAR, `registrorural.com.br` e
`dadosabertos.ibama.gov.br` responderam 403/500 a IP de datacenter — a URL do laudo não.

| # | Slug | CAR | code | Resultado | R$ |
|---|---|---|---|---|---|
| 1 | `car/imovel` | MG-3103405-4266D…1255 | **200** | Araçuaí/MG · 684,5179 ha · Imóvel Rural · **Ativo** · 15 vértices | 0,20 |
| 2 | `car/demonstrativo` | idem | **200** | + APP, reserva legal, uso restrito, solo, `condicao_cadastro: Aguardando análise`, retificação 27/12/2022 | 0,24 |
| 3 | `onr/mapa-registro-imoveis` | idem | **600** | *"Unexpected error"* — **`price: null`, NÃO faturado** | 0,00 |
| 4 | `onr/mapa-registro-imoveis` | PA-1505486-E86A…CE47 | **600** | mesmo erro com outro CAR | 0,00 |

**Total: R$ 0,44.**

✅ **`car_imovel` e `car_demonstrativo` deixaram de ser "vendendo sem prova"** — as duas já estavam
liberadas desde antes desta sessão e nunca tinham visto um `200`.

🔴 **`onr/mapa-registro-imoveis` está QUEBRADA na origem, não nos params.** `600` com `price: null`
em dois CARs diferentes e de UFs diferentes: param inválido devolveria `606`/`607` faturado, e a
automação sequer chegou a rodar. Fica FORA da vitrine — e o motivo agora está medido, não suposto.

🔴 **Continua sem caminho: `cafir_imovel` e `nirf_imovel`** — entram por **CIB/NIRF**, que é dado da
Receita e não aparece em nenhuma das respostas que já compramos (nem no CCIR, nem no demonstrativo
do CAR). `cafir_imovel` segue **vendendo sem prova**; `nirf_imovel` segue fora da vitrine.

**Cadeia acesa em produção:** consulta real `sigef_detalhes_parcela` (lote 476, user 1, R$ 0,40)
gravou `codigo_imovel: 0000357789400` no bem *Fazenda Rio Corrente - GLEBA A*. A oferta **CCIR**
agora aparece no dossiê e no canvas com prefill `codigo_imovel` + `uf_sede=MT` — e sem município,
como projetado.

## 2026-08-31 (2ª rodada) — Valor de Referência de SP provado com SQL achado em edital público

**Objetivo:** liberar `pref_sp_valor_referencia`, que exigia o `sql` (11 dígitos) e nunca tinha um
número real para provar. O SQL não vem de fonte nossa: é dado do IMÓVEL, e quem o tem é o dono.

**Onde achei sem gastar:** edital de leilão eletrônico publicado (imóvel na cidade de São Paulo,
11º RI). Editais de praça imprimem "Contribuinte: 000.000.0000-0" — que é o SQL com máscara.

| # | Slug | `sql` | code | Resultado | R$ |
|---|---|---|---|---|---|
| 1 | `pref/sp/sao-paulo/valor-ref` | 16315800067 | **612** | *"Número de cadastro inexistente em 31/08/2026. Favor informar o número de cadastro do imóvel existente à época da transação"* — SQL do mesmo edital, mas extinto/renumerado | 0,20 |
| 2 | `pref/sp/sao-paulo/valor-ref` | 16315801111 | **200** | R ELOI EPPINGER 314 ap 04 · **R$ 231.313,00** | 0,20 |

**Total: R$ 0,40.** Mais 1 consulta real (lote 474, user 1, R$ 0,40 do saldo) para o histórico.

⚠️ **`612` aqui não é "imóvel sem valor": é SQL que não existe NA DATA.** A origem consulta o
cadastro vigente em `data_consulta`, e imóvel desmembrado/unificado some do cadastro antigo. A
mensagem da origem já orienta o caminho (informar o SQL vigente à época) e viaja inteira para a
tela.

🔴 **Defeito NOSSO corrigido junto:** o card mostrava endereço e nada mais — `valor_referencia` e
`sql` não tinham linha no `ResultadoDetalhePresenter`. O valor **É** a consulta. Mesma família do
defeito do CCIR, na mesma sessão.

### O que continua fechado, e por quê

`onr_mapa_registro` (CAR) e `nirf_imovel` (NIRF/CIB) precisam de identificador do IMÓVEL que
nenhuma fonte nossa descobre, e a busca pública falhou: `registrorural.com.br` devolve **403** e o
`dadosabertos.ibama.gov.br` bloqueia IP de datacenter. O CCIR provado nesta sessão **não** traz CAR
nem NIRF — só o código SNCR. O número virá do cliente (recibo do SICAR, carnê do ITR) ou de uma
rodada com proxy BR. ⚠️ Note que `car_imovel`, `car_demonstrativo` e `cafir_imovel` **já estão
liberadas e vendendo sem smoke** — dívida anterior a esta sessão, que este parágrafo registra.

## 2026-08-31 — SNCR/CCIR provado: 12 chamadas, R$ 3,40, e a natureza jurídica que ninguém documentou

**Objetivo:** liberar `sncr_ccir`, que estava no catálogo desde sempre exigindo
`codigo_imovel` + `uf_sede` + `municipio_sede` e **sem nenhuma porta de entrada** — o código do
imóvel no SNCR não é o `codigo_parcela` do SIGEF nem a matrícula, e ninguém o digita de cabeça.

**Encadeamento provado:** `sigef_parcelas` → `sigef_detalhes_parcela` (publica
`area_georreferenciada.codigo_imovel`) → `sncr_ccir`.

| # | Slug | Alvo | code | Resultado | R$ |
|---|---|---|---|---|---|
| 1 | `incra/sigef/detalhes-parcela` | Rio Corrente, GLEBA A | 200 | `codigo_imovel` **0000357789400**, Itiquira/MT | 0,30 |
| 2 | `sncr/ccir` | idem, só `cnpj_titular` | **606** | *"O campo 'natureza_juridica' é obrigatório para pesquisa usando o parâmetro 'cnpj'"* | 0,26 |
| 3 | `sncr/ccir` | `natureza_juridica: Pessoa Jurídica` | **612** | *"A 'natureza_juridica' informada ('PESSOA JURIDICA') não está disponível no site"* | 0,26 |
| 4 | `sncr/ccir` | `natureza_juridica: Sociedade Anônima Fechada` | **620** | *"O CCIR não poderá ser emitido. Imóvel não está ativo."* — params ACEITOS | 0,26 |
| 5 | `incra/sigef/detalhes-parcela` | Rio Corrente, GLEBA B | 200 | MESMO `codigo_imovel`: as 12 glebas são um imóvel só | 0,30 |
| 6 | `incra/sigef/parcelas` | INPASA | 612 | sem parcelas certificadas | 0,30 |
| 7 | `incra/sigef/parcelas` | IACO Agrícola | 200 | 11 parcelas | 0,30 |
| 8 | `incra/sigef/detalhes-parcela` | IACO, Fazenda Ribeirão | 200 | `codigo_imovel` 9090500010748, Costa Rica/MS | 0,30 |
| 9 | `sncr/ccir` | IACO | **608** | *"Dados informados divergentes com o cadastro"* | 0,26 |
| 10 | `incra/sigef/parcelas` | Rio Corrente, `pagina=3` | 200 | 20 parcelas, **11 matrículas diferentes** — outras fazendas do mesmo titular | 0,30 |
| 11 | `incra/sigef/detalhes-parcela` | Fazenda Esperança | 200 | `codigo_imovel` 9080700001756, Sonora/MS | 0,30 |
| 12 | `sncr/ccir` | Fazenda Esperança | **200** | CCIR inteiro: Fazenda Sonora Estancia, 15.979,5893 ha, Grande Propriedade Produtiva, **Quitado**, 28 matrículas, PDF | 0,26 |

**Total: R$ 3,40.** Mais 1 consulta REAL (lote 459, user 1, R$ 0,40 debitados do saldo dele) para
deixar o resultado no histórico — mesma resposta, agora com comprovante e trilha.

### 🔴 `natureza_juridica` é a natureza jurídica da RECEITA, não "PF ou PJ"

O param é o `<select id="selectNaturezaJuridica">` do SNCR, e ele tem **96 opções** — a tabela de
natureza jurídica da RFB ("Sociedade Anônima Fechada", "Empresário (Individual)", "Cooperativa"…).
A doc pública da InfoSimples lista o param e **não diz nada disso**; o valor tem de bater com o
termo do site, e termo errado é `612` FATURADO.

Como se descobriu **sem gastar mais**: o `site_receipt` do erro é o HTML da própria página de
origem. Baixá-lo é grátis, e as 96 `<option>` estão lá. Fica a receita: **em `606`/`612` de param
recusado, leia o `site_receipt` antes de tentar outro valor.**

Consequências no código (`SncrCcirFonte`):
- PJ → a natureza vem do alvo (`ProcessarConsultaJob` já injeta `natureza_juridica` depois do
  `cadastro` gratuito), com o código numérico aparado ("2054 - X" → "X"). Sem ela, `aplicavelPara()`
  recusa: PJ sem natureza é `606` pago;
- PF → `Produtor Rural (Pessoa Física)`, a **única** opção de pessoa física do select (não existe
  "Pessoa Física" solta). Derivado, nunca perguntado.

### O que o `200` ensinou sobre a resposta

- **A resposta é um PDF lido por extrator, e ele derrama a página inteira em alguns campos**:
  `nacionalidade` veio com "BRASILEIRA" + 900 caracteres de rodapé legal;
  `numero_autenticidade` com o número certo + "COMPLEMENTAR - PÁG.: 2 / 2…". Cada campo derramado
  é recortado pelo que deveria conter; o que não casa vira `null`.
- **As matrículas vêm em COLUNAS PARALELAS** (`matricula_transcricao`, `uf_municipio_cartorio`,
  `cns_oficio`, `data_registro`, `registro`, `livro_ficha`, `area`), cada uma uma string de valores
  separados por espaço. Zipadas viram a tabela de registros do imóvel (28 linhas neste alvo).
  🔴 Só zipa com **contagens iguais** — alinhar colunas de tamanhos diferentes casaria a matrícula
  de um registro com a área de outro.
- `area_certificada = 0,0000` em imóvel de 15 mil ha **não é falha de leitura**: é o INCRA dizendo
  que nada ali tem georreferenciamento certificado.
- **`municipio_sede` é o do IMÓVEL, não o do cartório.** O `608` do item 9 é exatamente essa
  divergência. Por isso a oferta do dossiê/canvas manda `codigo_imovel` + `uf_sede` e **deixa o
  município em branco**, com ressalva.

### Defeito NOSSO que só a chamada real expôs

O card do cliente saiu com **duas linhas** ("Status da consulta" e "Consultado em") sobre uma
consulta que trouxe 15.979 ha, classificação fundiária e 28 matrículas: o normalizador aninhava
tudo em `dados.imovel.*` e o `ResultadoDetalhePresenter` lê `dados.<campo>` escalar. Achatado, mais
lista própria para as matrículas. É o mesmo defeito de [[project-fonte-dado-sem-veredito]] — e ele
volta toda vez que uma fonte nova inventa um shape só dela.

## 2026-08-30 — TJSP, a família `pedido-certidao`: 5 certidões provadas e 3 mentiras do painel

**~R$ 2,92** — 8 chamadas de etapa 1 (`header.price` medido: **R$ 0,24** cada, não R$ 0,20) e
5 de etapa 2 (R$ 0,20 de tabela). Alvos: `63112970000107` (empresa própria, PJ) e `08403652178`
(PF do dono). Saídas em `assets-privados/smokes/2026-08-30-tjsp-distribuicao/`.

**Resultado: a família inteira FUNCIONA.** Os 5 pedidos protocolaram e a etapa 2 baixou o PDF **na
primeira conferência** — certidões `4276280` (falências) · `4276284` (cível) · `4276313` (execução
penal) · `4276314` (inventários) · `4276315` (criminal), todas NEGATIVAS, com fé pública e código de
autenticação. O contraste com a família velha é o ponto: `obter-cert-1grau` cobra o pedido e nunca
entrega; esta entregou 5 de 5 em minutos, e **sem GOV.BR nem A1**.

### 🔴 Três exigências que o painel declara como opcionais — e são obrigatórias, `606` BILLABLE

Cada uma custou uma chamada para descobrir. O painel lista `rg`/`cin` como "PF, opcional" e amarra
`genero`/`nome_mae` ao modelo 6. A origem diz outra coisa:

| Erro medido | O que o painel dizia | Regra real |
|---|---|---|
| *"O parâmetro 'rg' não pode ser vazio caso o parâmetro 'cpf' seja preenchido."* | `rg`/`cin` opcionais | **`rg` OU `cin` em toda PF** |
| *"O parâmetro 'genero' não pode ser vazio caso 'modelo' seja 1, 2, 4 ou 5 para PF."* | `genero` só no modelo 6 | **`genero` em toda PF** — a mensagem disparou no modelo **7**, que ela nem lista (e cita o `5`, que o painel dá como inexistente) |
| *"O parâmetro 'nome_mae' não pode ser vazio caso 'modelo' seja 6 ou 7."* | `nome_mae` só no modelo 6 | **`nome_mae` nos modelos 6 E 7** |

Consequência de produto: `TjspDistribuicaoFonteBase::faltandoPf()` barra o alvo incompleto **antes**
da chamada — sem isso, todo cliente PF sem RG no cadastro pagaria R$ 2,00 por uma recusa. E o que o
cadastro tiver de `nome_mae`/`birthdate` vai junto em qualquer modelo: descobrir a próxima exigência
custa R$ 0,24 por tentativa.

### 🟢 O que o PDF ensinou (e o payload não diz)

- **`certidao_tjsp_civel` (modelo 4) CONTÉM os modelos 1 e 2.** O documento declara pesquisar
  *"AÇÕES CÍVEIS, FAMÍLIA E SUCESSÕES, FALÊNCIAS, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E
  EXTRAJUDICIAIS, EXECUÇÕES FISCAIS E JUIZADOS ESPECIAIS CÍVEIS"*. As específicas só valem à parte
  quando o destinatário as exige pelo nome — o chip da vitrine passou a dizer isso, senão o
  comprador leva três e paga R$ 6,00 pelo alcance de uma.
- **A natureza bate com o `modelo` nos 5.** Conferido abrindo cada PDF, que é a única forma: a
  etapa 2 **não devolve `tipo_certidao`**. Falências → "PEDIDOS DE FALÊNCIA, CONCORDATAS…";
  inventários → "INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS"; execução penal → "EXECUÇÕES CRIMINAIS";
  criminal → "AÇÕES CRIMINAIS".
- **`normalized_pedido_data` NÃO é ISO** — veio `30/08/2026`, igual ao `pedido_data`. Quem confiar
  no nome do campo manda BR na etapa 2 e leva `607`.
- **O eco do e-mail chama-se `email`**, não `email_envio` (o nome do param de entrada).
- **"Esta certidão é sem custas"** — o TJSP não cobra emolumento. Todo o preço é da automação.
- A certidão de falências avisa: *"Necessário complementar com a certidão Comarcas e Turmas
  Recursais (Primeiro Grau) Cível"* — é a que a família velha emitia, e é o argumento para não
  aposentar a busca processual do TJSP junto com ela.

### 🔴 Dois defeitos NOSSOS que só uma chamada real expõe

1. **`CertidaoPedidoService` montava o alvo da etapa 2 como `['cnpj' => $documento]`, cravado.**
   Todo pedido de PESSOA FÍSICA mandava o CPF no param `cnpj` → *"O parâmetro 'cnpj' é inválido"*,
   com o pedido já protocolado e pago. Ficou dormente enquanto só havia fontes PJ de 2 etapas
   (TJMS, TJRJ, TRF3, ONR). Corrigido na fonte única: o tipo sai do documento (11 dígitos = CPF).
2. **O worker de longa duração não conhecia as fontes novas** e falhou 4 pedidos com "Fonte de 2
   etapas indisponível". `queue:restart` resolveu — é o aviso do `CLAUDE.md`, e vale para todo
   deploy de fonte nova.
