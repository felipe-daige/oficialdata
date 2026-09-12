---
status: concluido
atualizado: 2026-08-10
owner: OficialData
tags: [verticais, advocacia, expansao-endpoints-sp-brasil]
---

# Expansão de endpoints — cobertura Brasil e São Paulo

> **Status:** F1 CONCLUÍDA e no ar (PF+PJ). **F2 CONCLUÍDA no que cabia nela (2026-07-29):** as duas
> CGU CNC + CEPIM/leniência/CEAF no ar, smoke feito e gate ligado; os 4 slugs restantes da fase não
> partem de documento e migraram para a F4. **F3 ABERTA (2026-07-29):** TCE-SP apenados em código,
> gated aguardando smoke, `antecedentes-criminais/sp` e `junta-comercial/sp/ficha` em código. **A
> JUCESP exige login — e isso NÃO a manda para a F6:** roda com a credencial de sistema, como o
> SIGEF. Demais fases abertas.
> **Pai:** [`README.md`](README.md) — arquitetura, gates e o rito de plugar fonte.
> **Contratos:** [`fontes.md`](fontes.md) e [`../../provedores/infosimples/`](../../provedores/infosimples/README.md).
> **Precede:** [`../../plataforma/camada-consultas/fontes-pf-govbr-lgpd.md`](../../plataforma/camada-consultas/fontes-pf-govbr-lgpd.md) §6
> (trilhas A–F). Esta spec consome aquelas trilhas; não as substitui.

Consolida as duas linhas de backlog que tratavam do mesmo assunto — "Expansão das consultas avulsas"
(verticais SP) e "Consulta processual — TJSP" — num plano único, ordenado por **cobertura dividida
por bloqueio**.

## Critério de ordenação

Uma fonte entra antes de outra quando cobre mais território por menos trabalho:

1. **Desbloqueada** — só falta código e smoke. Nada de credencial, habilitação de conta ou UX nova.
2. **Cobertura** — 1 classe que atende o Brasil inteiro vale mais que 27 classes por UF.
3. **Volume** — não havendo unificada, São Paulo primeiro. TJSP sozinho é cerca de um quarto do
   judiciário do país.

Fonte bloqueada por terceiro (habilitação InfoSimples, credencial do usuário, autorização GOV.BR)
não entra na fila de código: vira card "em manutenção" via `advocacia.catalogo_fontes` e espera.

## Premissas corrigidas antes de começar

Cinco caminhos que parecem óbvios e não são. Estão aqui para não serem redescobertos:

- **`tribunal/trt/processo` (unificada, 24 TRTs) não aceita CPF/CNPJ** — só `grau` +
  `numero_processo`. É drill-down por processo, não busca por parte. Trabalhista por parte continua
  sendo `ceat_trt`. Não é a "vitória nacional barata" que aparenta.
- **TRT15 já está implementado.** `CeatTrtFonte` resolve SP por município: os 46 da
  `SP_TRT2_MUNICIPIOS` vão para o TRT2, todo o resto do estado para o TRT15. Não há gap de interior
  paulista a fechar.
- **`tribunal/trf/cert-unificada` já cobre TRF1–6.** Os `trf{n}/certidao` individuais são
  redundantes — não implementar.
- **`diario-oficial/sp/valor-venal` é veículo (IPVA)**, não imóvel. Valor venal de imóvel em SP é
  `pref/sp/sao-paulo/valor-ref`, já implementado. O ramo por placa de
  `pref/sp/sao-paulo/divida-ativa` também é trânsito.
- **`registradores/{info-conta,matric/lista}` são gestão da própria conta** (saldo, meus pedidos),
  não investigação de parte. Não plugar. O que interessa do ARISP é `matric/pedido` +
  `certid/pedido`.

## Fases

### F1 — TJSP processual — ✅ CONCLUÍDA (PF+PJ no ar)

Consulta processual por parte, **single-call e sem credencial** — é família diferente da certidão
TJSP em duas etapas, que exige GOV.BR (essa é a F5).

- [x] `tribunal/tjsp/primeiro-grau` → `TjspPrimeiroGrauFonte` (`tjsp_primeiro_grau`).
- [x] `tribunal/tjsp/segundo-grau` → `TjspSegundoGrauFonte` (`tjsp_segundo_grau`).
- [x] Base comum `TjspProcessosFonteBase` (paginação + relação escalar), registro no
      `FonteRegistry`, `config/consultas.php`, `config/advocacia.php`, presenter e 8 testes de
      unidade. Suíte do vertical verde (488 testes).
- [x] **Smokes pagos autorizados (R$ 1,20 no total, 6 chamadas a R$ 0,20 — duas foram
      re-execuções para ler trechos diferentes da mesma saída, evitáveis).** Os dois endpoints
      fecharam com `200` de relação PREENCHIDA — não é o caso do `trf2_processos`, que só produziu
      "nada consta" e por isso segue fechado.
- [ ] `tribunal/tjsp/colegio-recursal` — **decidido não implementar agora**: os params publicados
      não incluem `cnpj` (só `cpf`), então é caso de uso de PF, não do vertical PJ atual. Contrato
      registrado em `../infosimples/README.md`.
- [x] **Gate LIGADO em produção (2026-07-28), apenas PJ.**
      `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS += tjsp_primeiro_grau,tjsp_segundo_grau`; `config:cache`
      nos três containers + restart de worker e scheduler; vitrine confirma ATIVA a R$ 1,00 nos
      três. `advocacia.fontes_pf_liberadas` NÃO foi tocada.
- [x] **PF liberada (2026-07-28) e PROVADA no uso real (2026-07-29).** O smoke com o CPF de teste
      tinha dado `612`, o que deixava aberta a hipótese de o e-SAJ não indexar CPF de parte; o
      Felipe liberou assim mesmo para testar pela tela. O **lote 271** (CPF) fechou a questão:
      `200` com 4 processos. Não há falso negativo por não-indexação no 1º grau. O 2º grau ainda
      não teve `200` em CPF — sem urgência, o mecanismo é o mesmo.

Reusa `FonteListaInfoSimples` + `CertidaoBadge` — nenhuma UI nova. Fan-out por `Bus::batch`.

**O que o smoke derrubou da premissa desta fase:**

- **O TJSP pagina de verdade** (25/página; a operadora testada tinha 40 páginas). A trait
  `RelacaoProcessualCompleta` continua aplicada, mas nunca morde com página de 25 — quem resolve é
  a política de página 1 + `tem_mais_paginas`. `total_registros` conta só a página trazida e a
  mensagem diz "pelo menos N": afirmar "25 processos" para quem tem ~1.000 seria vender um número
  falso.
- **`lista_processos` do 2º grau é lista de números soltos, não de objetos.** O normalizador
  genérico devolvia 24 registros vazios; corrigido na base, com teste de regressão.
- **1º e 2º grau são acervos separados de fato** — o CNPJ com 40 páginas no 1º grau deu `612` no
  2º. Vender só um dos dois entrega meia resposta.
- **O detalhe que vem no 2º grau não é o primeiro da lista** — gravado como `processo_detalhado`,
  sem prometer ordem.

**Follow-up RESOLVIDO (2026-07-29): paginação sob demanda entregue.** O card do resultado passou a
oferecer as páginas restantes a **R$ 0,50 cada**, com quantidade escolhida pelo usuário (teto de 40
por execução). A contagem de páginas só existe DEPOIS da 1ª chamada, então a oferta não podia viver
no formulário — vive no resultado. `ExpansaoPaginasService` + `ExpandirPaginasJob` +
`ConsultaPaginasController`; interface `FontePaginada`. Validado com dinheiro real em produção
(R$ 3,50, lotes 272/273): merge, dedup por número de processo (140/140 únicos), saldo e fechamento
do lote conferidos. Spec: [`../../plataforma/camada-consultas/paginacao-sob-demanda.md`](../../plataforma/camada-consultas/paginacao-sob-demanda.md).

### F2 — Nacional barato (1 classe = país inteiro) — EM ANDAMENTO

Fontes sem credencial, sem UF, sem código de entrada. Cada uma é uma classe e cobre o Brasil.

- [x] `cgu/cnc-tipo1` — **NO AR (2026-07-29), PF+PJ, R$ 2,00.** Certidão Negativa Correcional de
      entes privados: consolida CEIS, CEPIM, CNEP, CGU-PJ e ePAD em **uma** chamada. Smokes: `200`
      a R$ 0,24 no CNPJ e nos 2 CPFs, PDF, validade 30 dias, as **mesmas 5 bases** em PF e PJ.
- [x] `cgu/cnc-tipo2` — **NO AR (2026-07-29), PF-only, R$ 2,00.** Agentes públicos: CGU-PAD, ePAD e
      Banco de Sanções (3 bases). PF por CONTRATO da origem, não por gate: o endpoint não publica
      `cnpj`. Smoke `200` em 2 CPFs a R$ 0,24.
      ⚠️ **`612` aqui NÃO é "nada consta"** — o nada consta vem dentro do `200`, em
      `bases_dados_consultas[].situacao`. Aplicar a analogia das fontes de lista entregaria certidão
      verde sobre alvo que a CGU nunca verificou.
- [x] `portal-transparencia/cepim` — **NO AR (2026-07-29), PJ, R$ 1,00** (`CepimFonte`). Entidades
      privadas impedidas. Smoke `612` billable (R$ 0,24) com comprovante — param `cnpj` certo.
- [x] `portal-transparencia/leniencia` — **NO AR (2026-07-29), PJ, R$ 1,00** (`LenienciaFonte`).
      Acordos de leniência. Smoke **`200`** (R$ 0,24) na Novonor/ex-Odebrecht — é o caminho POSITIVO
      que o `trf2_processos` nunca teve. Fechou o contrato da família (abaixo).
- [x] `portal-transparencia/ceaf` — **NO AR (2026-07-29), PF, R$ 1,00** (`CeafFonte`, **PF-only por
      natureza da base**: expulsão recai sobre servidor, não sobre CNPJ — `aceitaPessoa()` é fixo e
      NÃO usa `tiposPessoaComPfValidado()`). Smoke: 1ª tentativa `600` **não billable**, repetição
      `612` billable. `600` é instabilidade, o auto-retry cobre.
- [x] **Smoke das 3 — FEITO em 2026-07-29.** 3 chamadas, R$ 0,72 (o `600` não foi cobrado). Gate
      ligado (`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS += cepim,leniencia,ceaf`), `config:cache` +
      `route:cache` nos três containers, worker e scheduler reiniciados. Vitrine: 48 → **51
      disponíveis**.
- [ ] `inpi/marcas` e `inpi/patentes` — ⚠️ **não são busca por titular.** `inpi_marcas_titular`
      (já no ar) é o endpoint que aceita `cpf`/`cnpj`; estes dois provavelmente partem de
      **processo/marca**, o que não cabe no picker atual (alvo = documento). **Movidos de fato para
      o bucket da F4** (entrada não-documento), não são fonte de lote como as outras.
- [ ] `cnj/serventias-extrajudiciais` + `cnj/serventias-extrajud-lista` — descobre o cartório
      competente. **Mesmo problema:** a entrada é localidade/cartório, não CPF/CNPJ. Continua sendo
      a peça que dá sentido à F4, e depende da mesma UX.

**Consequência:** a F2 **não fecha por código**. Os 3 do Portal da Transparência eram as únicas
fontes da fase que partem de documento; as outras 4 dependem da UX de entrada não-documento da F4.
Com o smoke dos 3 feito em 2026-07-29, a F2 está concluída no que era possível concluir nela.

> **Atualização 2026-09-03 — CEIS, CNEP, CEPIM e acordos de leniência migraram para provider nativo**
> (`PortalTransparenciaProvider`, API oficial de dados abertos da CGU): grátis (custo de provedor
> R$ 0), paginação de verdade sem o truncamento de 15 registros da revenda InfoSimples, sem fallback.
> Flip per-fonte (`CONSULTAS_{CEIS,CNEP,CEPIM,LENIENCIA}_PROVIDER`, default `infosimples`), pendente
> de go-live. **CEAF continua na InfoSimples.** O shape descrito abaixo é o da **revenda** e vale só
> enquanto o flip for `infosimples`; o shape oficial da CGU está em
> [`../../provedores/portal-transparencia/README.md`](../../provedores/portal-transparencia/README.md)
> §4 e na spec `docs/superpowers/specs/2026-09-03-portal-transparencia-nativo-design.md` §3.

#### Contrato da família Portal da Transparência (fechado no smoke de 2026-07-29)

O `200` da leniência derrubou a suposição de partida. **`data[0]` não é envelope — é o próprio
registro da sanção:**

```
data[0] = {cnpj, nome, orgao_sancionador, motivo, convenio, uf, sancoes, site_receipt}
sancoes = ["3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013"]   // lista de ESCALARES
```

Quem sancionou, por quê e sob qual convênio ficam **no nível de cima**; a relação carrega só a
etiqueta do tipo. Como `FonteListaInfoSimples` guarda apenas os itens da relação, o cliente pagaria
R$ 1,00 para ver `3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013` e nada mais.

- **`Concerns\SancaoPortalTransparencia`** faz o merge do contexto em cada registro. Só no veredito
  **POSITIVO**: em `Negativa` não há registro onde carimbar, e em `INDETERMINADO` a origem não
  respondeu a relação — carimbar ali sugeriria conteúdo que não existe. Campo do próprio registro
  vence o contexto, para o dia em que a origem detalhar por item.
- **O presenter descarta chave sem rótulo.** `orgao_sancionador`, `motivo` e `convenio` entraram no
  mapa de `ResultadoDetalhePresenter::blocoConsultaPublica()` — sem isso o dado ficaria persistido e
  invisível na tela. Vale para qualquer campo novo de fonte de lista.
- **`chavesLista()` começa por `sancoes` nas três** (era hedge, com `impedimentos`/`acordos`/
  `expulsoes` na frente). As candidatas antigas continuam atrás.
- **`camposResumo()` segue vazio de propósito** — agora por motivo confirmado, não por precaução: a
  relação é lista de escalares, e o que qualifica vem do merge. `array_intersect_key` zeraria cada
  registro.
- **O portal indexa por documento — provado.** O `<title>` do comprovante do `200` é
  `Sanções Aplicadas - Cadastro ACORDOS-LENIENCIA - CNPJ: 05144757000172`: página de DETALHE, não
  de busca. As três são o mesmo formulário "Consulta de Sanções" do portal, então o `612` de
  CEPIM/CEAF é ausência real de registro, não o risco de não-indexação que fez reverter o
  `trf2_processos`.
- ⚠️ **Achado em aberto: o comprovante do `612` desta família é fraco.** O HTML salvo é a página de
  busca — o portal renderiza o resultado por AJAX, então não há tabela vazia no arquivo. A evidência
  sintética (`ComprovanteArquivador::arquivarEvidenciaNadaConsta`) **não dispara**, porque a origem
  mandou URL. Quem paga um "nada consta" aqui recebe um print que não prova o nada consta. Não
  bloqueia a venda (o veredito é correto), mas é dívida de evidência.
- **`consulta:smoke-fonte` agora imprime quantas entradas o `data` traz.** Os normalizadores leem só
  a `[0]`; origem que paginasse por registro subcontaria em silêncio — o mesmo erro do falso "nada
  consta", e o smoke é a única chance de ver isso sem pagar de novo.
- ✅ **Risco residual CORRIGIDO em 2026-07-29, antes do smoke.** Se nenhuma candidata casasse e o
  `200` não trouxesse `total`, a base devolvia `total = 0` → **`Negativa`** → certificava como limpo
  quem tem apontamento (bug do `certidao_tcu` espelhado). Agora chave ausente sem nenhum sinal da
  origem vira **`INDETERMINADO`**. Vale para as **14** fontes de lista com veredito próprio, não só
  para estas 3 — regra e tabela de decisão em [`README.md`](README.md) § "Relação AUSENTE não é
  relação vazia". Consequência para o smoke: se a chave estiver errada, o resultado aparece como
  "não conclui" em vez de mentir "nada consta".

**Decisão comercial (F2) — RESOLVIDA em 2026-07-29: opção (a).** A CNC vale **R$ 2,00**, contra
R$ 1,00 das listas avulsas. Não é canibalização: são produtos diferentes. A CNC é **documento
oponível** com código de controle, validade de 30 dias e comprovante — entra na tabela `certidoes`,
nos alertas de vencimento e na re-emissão em 1 clique. `ceis`/`cnep` são consulta, entregam print.
O custo InfoSimples é o mesmo R$ 0,24 nos dois; o que muda é o que o cliente recebe.

### F3 — São Paulo sem credencial — ✅ CONCLUÍDA (2026-07-30)

**Nenhum item de CÓDIGO em aberto.** Todos os slugs da fase têm classe escrita, contrato colado e
destino decidido. Os 3 resíduos NÃO dependem de programação: `anvisa_empresa` espera a origem voltar
(reteste grátis, 4 `615` até agora), `antecedentes_sp` espera um RG paulista ou a expedição de uma CIN
para o primeiro `200`, e `jucesp_nire_socio` está dormente por decisão (5 zeros medidos).

**Placar (2026-07-30, fim do dia):** **9 classes novas escritas** e **6 VENDENDO**
(`cenprot_sp_protestos`, `jucesp_ficha` + botão do NIRE, `pm_sp_licenca_bombeiros`,
`tce_sp_apenados`, `jucesp_completa`, `sivisa_sp`). **Nenhum slug da fase segue sem contrato** — os 3
que faltavam foram colados em 2026-07-30 e renderam 2 classes (as duas com smoke `200` e **no ar no
mesmo dia**) e 1 recusa técnica (`junta-comercial/sp/nire` não aceita documento: é busca por
atributo, vai para a F4). Os 3 que continuam gated estão parados por motivos diferentes e nenhum é
código: `anvisa_empresa` espera a origem voltar, `antecedentes_sp` espera um RG paulista e
`jucesp_nire_socio` foi **morto por medição** (5 zeros). `anvisa/empresas` entrou na fase sem estar no
plano original: apareceu ao investigar o SIVISA e, por aceitar CNPJ direto, custou menos que os slugs
de endereço.

**Vitrine ao fim da fase (medida, não estimada):** 78 chaves, **57 vendendo** · 18 em manutenção ·
3 indisponíveis na origem.
**O `tce_sp_apenados` fechou: smoke positivo, 2 bugs corrigidos e gate LIGADO** — são **4 VENDENDO**.
O achado da base de lista foi o mais caro da fase e é o terceiro falso "nada consta" da mesma
família.

- [x] `tce/sp/certidao-apenados` — **CÓDIGO ENTREGUE 2026-07-29** (`TceSpApenadosFonte`, PJ, 11
      testes), a partir da **página do painel colada** — nenhuma chamada externa. Complementa o TCU
      nas licitações estaduais e municipais paulistas. Nasce gated.
      - **`tipo_certidao` é o eixo do produto:** um valor = impedimentos de licitação/contrato/
        chamamento/celebração de parceria (é o da diligência), o outro = impedimentos de repasse.
        **Uma chamada atende UM tipo.** O exemplo do painel mostra os dois arrays juntos, mas o param
        existe para escolher — vender os dois seriam 2 chamadas pagas, mesma regra da paginação sob
        demanda. Env: `ADVOCACIA_TCE_SP_TIPO_CERTIDAO`. `chavesLista()` lê as duas chaves, então
        trocar o tipo não exige código.
      - 🔴 **O painel MENTE sobre qual valor é qual, e o smoke provou (ver item do smoke abaixo):
        `2` = licitação, `1` = repasse.** O default nasceu `1` acreditando no painel, ou seja
        perguntava sobre repasse e responderia "nada consta" para empresa impedida de licitar.
        Default corrigido para `2`.
      - ⚠️ **`nada_consta` é boolean NATIVO da origem — e flag não é veredito** (lição do
        `mte_certidao_debitos`). Cruzamento assimétrico: item presente vence a flag (`Positiva`);
        flag `true` sem item é resposta (`Negativa`, e a flag entra em `chavesSinalRelacao()`); flag
        **`false` sem nenhum item vira `INDETERMINADO`** — a origem diz que consta e não mostra o
        quê, então não dá para acusar sem apontamento nem certificar limpo contra a própria flag.
      - ⚠️ **Único slug do vertical com preço adicional: R$ 0,24 + R$ 0,04 = R$ 0,28.** Venda segue
        R$ 1,00. `611` e `612` são billable no exemplo do painel.
      - 10 rótulos novos no presenter (`nome_beneficiario`, `orgao_apenador`, `tipo_apenacao`,
        `data_transito_julgado`, …) — sem eles a linha do impedimento sairia vazia.
- [x] **Smoke do TCE-SP FEITO 2026-07-30 — 2 chamadas, R$ 0,56, e achou DOIS bugs.** Alvo positivo
      saiu de graça do acervo, como previsto: `51.093.616/0001-95`, com impedimento de licitar
      **vigente e publicado** pelo TCE-SP (Art. 156 III da Lei 14.133/21, 06/10/2025→06/10/2028).
      - 🔴 **`tipo_certidao` está INVERTIDO em relação ao painel.** `tipo=1` devolveu certidão de
        *impedimentos de repasse* com `nada_consta = true`; `tipo=2` devolveu "CONSTA(M) …
        IMPEDIMENTO(S) DE LICITAÇÃO/CONTRATO/CHAMAMENTO PÚBLICO/CELEBRAÇÃO DE PARCERIA" com o
        apontamento listado. Default virou `2`. Sem o smoke, a fonte teria vendido a pergunta errada
        e absolvido quem está impedido — falso "nada consta" pago, o defeito de
        [`README.md`](README.md) § "Relação AUSENTE não é relação vazia" outra vez.
      - 🔴 **A chave do array também é invertida:** em `tipo=2` o registro veio dentro de
        `impedimentos_repasse`. **O nome da chave não diz o tipo do apontamento** — o veredito tem de
        depender de HAVER registro, não de acertar o balde. Ler as duas chaves (que já era o desenho)
        foi o que salvou.
      - 🔴 **Bug na BASE de lista, não só nesta fonte:** `FonteListaInfoSimples::mapearSucesso()`
        parava na primeira chave **presente** de `chavesLista()`, e a origem devolve **todas** as
        chaves, enchendo só uma. Com `impedimentos_licitacao_… = []` vindo primeiro, o registro do
        impedimento era descartado e o veredito saía `Negativa`. Agora vence a primeira chave
        **NÃO-VAZIA**, com fallback para a primeira presente quando todas vêm vazias (relação
        respondida e vazia ≠ relação ausente, que `relacaoAusente()` já barra antes). **Afeta as 9
        fontes com `chavesLista()` multi-chave** (`ceis`, `cnep`, `cepim`, `leniencia`, `ceaf`,
        `improbidade`, `falencias`, `protestos`, `tce_sp_apenados`) — nas de nomes alternativos o
        risco só não apareceu porque a origem manda uma chave só.
      - Veredito final do alvo: **Positiva**, 1 impedimento, com `site_receipt` (PDF do TCE-SP).
      - ✅ **NO AR (2026-07-30).** Gate ligado no `.env` (inode 385209 preservado, `claude:www-data`
        640 intactos), `config:cache` em app/worker/scheduler e restart dos dois processos longos.
        Conferido dentro do container: `pronta = true`, `pausada = false`, `tipo_certidao = 2`.
- [x] `antecedentes-criminais/sp` — **CÓDIGO ENTREGUE 2026-07-29** (`AntecedentesSpFonte`, PF, 11
      testes), a partir da página do painel colada. Fonte **sensível**: `fontes_sensiveis` +
      safeguard LGPD (finalidade ≥ 10 caracteres, 422 sem ela). Nasce gated duas vezes — gate global
      e `ADVOCACIA_ANTECEDENTES_SP_HABILITADO`.
      - ⚠️ **A premissa "quase cópia da `antecedentes_pf`" estava ERRADA, e o contrato provou.** A
        federal aceita o CPF puro; **SP exige o DOCUMENTO DE IDENTIDADE** — `rg` + `rg_digito` +
        `rg_expedicao`, **ou** `cin_cpf` (o número do CPF, que é a CIN) + `cin_expedicao`. Data de
        expedição não se deriva do CPF: é dado que só quem tem o documento em mão informa. Mais
        `genero` obrigatório (`MASCULINO`/`FEMININO`, grafia exata).
      - **Consequência de PRODUTO:** serve a caso em que o titular ENTREGA os documentos — admissão,
        locação, cadastro de inquilino (encaixa no Kit 2 de [`../imobiliaria/`](../imobiliaria.md)) —
        e **não** à investigação de um terceiro, que é o uso típico do vertical advocacia.
      - **Escopo real:** não foi só 1 classe. Precisou de campo novo no formulário (o primeiro
        `<select>` da ficha PF — gênero de texto livre erraria e `611` é billable), validação no
        controller, repasse no alvo e no contexto de retry. O trio `nome`/`birthdate`/`genero` entrou
        em `requisitos_pf`; o documento é um **OU exclusivo** que a lista de requisitos (que é um E)
        não expressa, então `aplicavelPara()` valida o ramo e `motivoIndisponivel()` explica qual
        preencher.
      - **Minimização (LGPD art. 6º III):** RG e datas de expedição **não** vão para o perfil durável
        por CPF (`priv_cpf_cadastro`) — ficam no alvo do lote e no contexto de retry, mesmo escopo e
        retenção da filiação que já era gravada ali. Guardar RG de terceiro entre consultas seria
        exposição sem ganho.
      - ⚠️ **`conseguiu_emitir_certidao_negativa: false` não é "Positiva".** No exemplo do painel ele
        vem com `atestado_codigo`, `emissao_datahora` e `mensagem` **todos vazios** — é falha de
        emissão. Sem o código do atestado o veredito é INDETERMINADO, mesma regra do
        `pref/sp/sao-paulo/iptu` e do `PgeSpCndtFonte`. **A grafia da resposta POSITIVA (com
        antecedentes) segue desconhecida** até o primeiro smoke: a classe nunca afirma "consta" por
        conta própria.
      - Preflight de nascimento extraído para `Concerns\PreflightNascimento` e compartilhado com a
        federal — era código privado duplicado, e duas fontes com a mesma pergunta precisam da mesma
        resposta.
      - 🔴 **SMOKE 2026-07-30: RG de FORA de São Paulo é RECUSADO.** RG `2410267` da SEJUSP/MS, com
        nome oficial, nascimento, filiação e gênero corretos, devolveu **`607` billable (R$ 0,24)**:
        `errors: ["Os parâmetros 'rg' e 'rg_digito' informados são inválidos."]`. **Dois splits do mesmo
        número foram testados — `241026`+`7` e `2410267`+`0` — com resposta IDÊNTICA (R$ 0,48): não é
        o dígito, é o RG. Não gastar mais em combinações.** A SSP-SP valida o RG
        contra o próprio registro (formato paulista, 8 dígitos + dígito), então **o atestado exige RG
        emitido em SP** — ou o ramo **CIN**, que é documento NACIONAL e usa o número do CPF, sem
        dígito. Mitigação já existente: `607` é `fatal` e `fatal` é estornável
        (`ResultadoFonte::ehFalhaEstornavel`), então o cliente não paga; o custo de R$ 0,24 é nosso.
        Por isso a especificidade do card passou a dizer "exige RG paulista ou CIN" **antes** do
        clique. O `--genero/--rg/--rg-digito/--rg-expedicao/--cin-expedicao` entrou no
        `consulta:smoke-fonte`.
      - ⏸️ **Gate NÃO ligado.** O Felipe autorizou ligar "se funcionar com 200", e não funcionou: o
        único documento disponível para teste é de outro estado. Para fechar: um RG paulista (de
        cliente real, escolha dele) ou a data de expedição de uma CIN.
- [x] `cenprot-sp/protestos` — **CÓDIGO ENTREGUE 2026-07-30** (`CenprotSpProtestosFonte`, PF+PJ, 10
      testes), da página do painel colada. **Não herda a restrição do `ieptb/protestos`:** são origens
      distintas (`protestosp.com.br` × IEPTB nacional), e esta está de pé — 90,8% no snapshot do
      painel, contra o IEPTB pausado. Não são substitutas: o IEPTB volta e cobre o país, esta cobre SP.
      - ⚠️ **`cartorios` é MAPA por UF, não lista** — cada UF tem a lista de cartórios, e cada cartório
        a sua lista `protestos`. `FonteListaInfoSimples` contaria **1 registro por UF**: "1" para quem
        tem 12 títulos em 3 cartórios paulistas. Daí o achatamento próprio (1 linha por cartório) e o
        veredito vindo de `quantidade_titulos`, a contagem da origem.
      - ⚠️ **`retornou_todos_os_protestos_do_site: false` = relação INCOMPLETA.** Afirmar "constam 2"
        quando o site tinha mais é subcontar dívida. Nesse caso a mensagem diz "pelo menos N" e o card
        recebe `relacao_completa = false` — mesma disciplina do `RelacaoProcessualCompleta`.
      - Valores: guardamos só o float. `valor_string` chega como `"R$ 15.057,99"` e o de quitação como
        `"-------"`; há teste varrendo o bloco serializado para garantir que nada formatado vaze.
      - `valor_cancelamento` e `valor_quitacao` são preservados: é o custo de limpar o protesto, o
        número que o advogado usa para negociar.
      - 9 rótulos novos no presenter (comarca, cidade, bairro, endereço, telefone, código, títulos,
        valor) — sem eles a linha do cartório sairia quase vazia.
- [x] **NO AR (2026-07-30), PF+PJ, R$ 1,00 — smoke fechou os DOIS caminhos** (2 chamadas, R$ 0,52):
      - **PJ `200` POSITIVO** na Usina Conquista do Pontal (alvo escolhido de graça do acervo: já tinha
        CND federal e estadual positivas, ou seja, dívida reconhecida). **3 títulos protestados em 2
        cartórios, R$ 30.588,83**, com `valor_cancelamento` por título. O achatamento do mapa por UF
        fez o certo: 2 cartórios, não "1 registro".
      - **PF `612`** com a melhor mensagem que uma origem já devolveu aqui: *"Não constam protestos nos
        cartórios participantes, cuja **abrangência em SP é de 100%**"*. A própria origem declara
        cobertura total do estado — é o que faz o `612` valer como "nada consta" de verdade.
      - **Sem `603`:** o nosso token TEM autorização. A dúvida herdada do `ieptb/protestos` está
        respondida.
      - ⚠️ **Origem LENTA:** o painel media 68,8s, mas a chamada PF passou de 120s e teria virado `605`
        (timeout **cobrado**, sem entregar). Entrou em `timeout_por_slug` com 240s e em `fontes_lentas`
        para o aviso na tela — mesmo tratamento do `ibama/autuacoes`.
      - Gate ligado no `.env` (inode preservado), `config:cache` nos três containers, worker e
        scheduler reiniciados. Vitrine: 51 → **52 disponíveis**.
- [x] `pm/sp/licenca-bombeiros` — **NO AR (2026-07-30), PJ, R$ 1,00** (`PmSpLicencaBombeirosFonte`,
      5 testes). **Smoke `200`, R$ 0,20:** AVCB **Vigente nº 792146**, ocupação "Serviço profissional
      (D - 1)", Itaim Bibi — e o endereço veio da consulta cadastral GRÁTIS, provando a arquitetura
      sem UI. Os params saíram exatamente como o formulário da origem indicava (logradouro sem o
      número + número separado), o que valida a inferência feita de graça em vez de por tentativa.
      Polimento que só o dado real revelou: `numero_licensa` vem prefixado ("Nº 792146") e o card já
      rotula "Licença nº" — o prefixo é removido. O levantamento confirmou: a entrada é `endereco` + `municipio` + `numero` (ou o nº da
      licença), **sem CPF/CNPJ** — a licença é do IMÓVEL.
      - **Mas funciona sem campo novo na tela.** O endereço vem da consulta cadastral GRÁTIS
        (minhareceita) que roda antes no mesmo lote: `ProcessarConsultaJob` passou a injetar
        `logradouro` (com o tipo, "AVENIDA PAULISTA") e `numero_endereco` no alvo, ao lado de UF e
        município, que já eram injetados. Também entraram no contexto de retry.
      - **Ambiguidade do contrato resolvida DE GRAÇA**, inspecionando o formulário da origem
        (`pesquisaravcblogradouro.aspx`): os campos são `txtLogradouroPesquisa` (nome do logradouro) e
        `txtNumero` (número do imóvel) — mais **captcha**, que a InfoSimples resolve. O exemplo do
        painel mostrava `endereco` como string formatada completa e um `numero` de 10 dígitos, ambos
        placeholders que levariam a param errado (R$ 0,20 por tentativa).
      - Fonte de **DADO**: a exigência de AVCB depende da ocupação e da área do imóvel, que não estão
        no nosso alcance. Entrega a `situacao` da licença; o juízo de "devia ter e não tem" é do
        usuário. Ausência **não** vira irregularidade.
      - Grafia da origem preservada: `numero_licensa`, com "s".
- [x] `anvisa/empresas` — **CÓDIGO ENTREGUE 2026-07-30** (`AnvisaEmpresaFonte`, PJ, 5 testes), **gated
      porque a ORIGEM está fora do ar.** Dois smokes na Raia Drogasil devolveram `615` ("site de origem
      indisponível") **não billable** (`price 0.0`) — custou R$ 0. O site também responde `403` a
      requisição direta nossa. `615` é classe `retry`, então o job já retentaria sozinho e o valor é
      estornável; ainda assim o gate fica fechado até um `200` confirmar o shape. Retestar é grátis.
      - 🔁 **Reteste 2026-07-30 (3º smoke): ainda `615`, `billable: false`, `price 0.0` — R$ 0.**
        `code_message`: *"O site ou aplicativo de origem parece estar indisponível."*, `errors: []`,
        `data[0]` vazio. Mesmo alvo dos dois primeiros. Gate segue fechado; retestar continua grátis,
        então isso vira rotina, não bloqueio.
      Não
      estava na fase original; entrou porque é **federal e aceita `cnpj` direto** (param obrigatório
      único), então roda sem UX nova — ao contrário do SIVISA e do bombeiros.
      - Autorização de Funcionamento (AFE): `autorizacoes[]` com `empresa{}` + `autorizacao{}`,
        incluindo `atividades_classes[]` (grupos com lista dentro), achatado em texto legível.
      - Fonte de **DADO**: não ter AFE não é irregularidade — a maioria das empresas não precisa. O
        achado é o inverso: atuar em atividade regulada sem autorização ativa. Cruzar com o CNAE do
        cadastro é leitura do usuário, então nenhum veredito é inventado.
      - 🔴 `representantes_tecnicos`/`representantes_legais` vieram VAZIOS no exemplo — shape
        desconhecido, e é exatamente onde o `cutis` da JUCESP se escondia. Allowlist aplicada
        (`nome`, `cargo`, `conselho`, `registro`, `uf`), com teste provando que `cpf` e `raca` são
        descartados.
- [x] `junta-comercial/sp/ficha` — **CÓDIGO ENTREGUE 2026-07-29** (`JucespFichaFonte`, PJ, 10
      testes), da página do painel colada. Quadro societário com participação de cada sócio: é o que
      abre a árvore de alvos (sócio PF vira alvo PF, sócio PJ vira alvo PJ).
      - **A dúvida da fase está RESPONDIDA: a JUCESP EXIGE login.** `login_cpf` + `login_senha`
        (GOV.BR) ou `pkcs12_cert` + `pkcs12_pass` (A1). Mas isso **não** a manda para a F6: roda
        agora com a credencial de SISTEMA, igual a `sigef_parcelas` e `receita_situacao_fiscal`.
        Quando a custódia de A1 por usuário existir, a trait devolve o cert e a classe não muda.
      - **Fonte de DADO, não certidão** (`FonteDadosInfoSimples`, `status_consulta`): quadro
        societário não tem veredito — ausência de registro não é regularidade, presença de sócio não
        é pendência.
      - 🔴 **LGPD, o achado do contrato: o payload traz `cutis` (cor da pele) de cada sócio.** É
        origem racial (art. 5º II), dado SENSÍVEL, e não serve a nada na diligência societária. Junto
        vêm `rg_rne` e o endereço RESIDENCIAL, e o campo `texto` repete tudo em prosa. A classe
        persiste uma **allowlist** e descarta `cutis` e `texto` — dado sensível que não é gravado não
        precisa de base legal, DPIA nem retenção. Dois testes seguram isso, um deles varrendo o bloco
        serializado inteiro.
      - `Concerns\CredencialGovBr` extraída de `FonteGovBrInfoSimples`: aquela base estende a de
        CERTIDÃO e esta fonte é de DADO, então a credencial (e a detecção do `620` de primeira
        autorização) virou trait em vez de duplicata.
      - ⚠️ `header.price` do exemplo vem `"0.00001"` — implausível para o padrão da casa
        (R$ 0,20–0,28). Tratado como placeholder; custo real sai do smoke.
      - NIRE vem em DOIS lugares que **divergem** no exemplo (raiz `35111111111`, `empresa`
        `11111111111`); o da raiz é o da ficha, o outro fica como `nire_empresa`.
- [x] `junta-comercial/sp/completa` — **CÓDIGO ENTREGUE 2026-07-30** (`JucespCompletaFonte`, PJ, 9
      testes), do contrato colado. É a `jucesp_ficha` **mais o histórico**: `arquivamentos[]` com
      `numdoc`, `sessao` e `eventos[]` tipificados (`admissao`, `retirada`,
      `redistribuicao-capital`, `alteracao-endereco-sede`, …) + `procuradores[]` +
      `empresa.data_emissao`. Nasce gated. **Preço: R$ 1,00** — nasceu R$ 1,50 pela lógica da CGU CNC
      (produto diferente, preço próprio), mas a simples saiu da vitrine no mesmo dia e esta virou a
      única porta de entrada da JUCESP: subir o piso cobraria a mais por um degrau que o cliente não
      pode escolher. Custo real R$ 0,26.
      - **O histórico é o produto, não um "a mais".** A ficha simples responde "quem é sócio hoje";
        esta responde **"quem ERA e em que data saiu"**. Numa execução, a data da retirada do sócio é
        o que separa fraude à execução de saída regular — e redistribuição de capital antes da dívida
        é o mesmo raciocínio. Nenhuma outra fonte do vertical datava isso.
      - 🔴 **LGPD: o `cutis` está em TRÊS lugares aqui, não em um.** `participantes[]`,
        `procuradores[]` **e** `arquivamentos[].eventos[].campos_extraidos` — o exemplo do painel
        mostra `"cutis": "BRANCA"` dentro de um evento de alteração cadastral. Uma segunda classe com
        a sua própria cópia da allowlist era o caminho mais curto para vazar o campo justamente na
        fonte nova, então a allowlist (e o descarte do `texto` bruto, que repete tudo em prosa)
        subiu para `JucespFonteBase`, herdada pelas duas. Teste varre o bloco serializado inteiro.
      - **`camposDeFicha()` ampliado:** ficha que veio só com histórico (sem quadro societário) É
        entrega nesta fonte — o arquivamento é o dado exclusivo dela. Na simples, o mesmo payload
        continua sendo "sem ficha" → `INDETERMINADO`.
      - **"Último ato" não é o último item do array.** A origem devolve em ordem cronológica no
        exemplo, mas ordem não é contrato; a data sai de `DataBr::parse` (a sessão vem `d/m/Y` e o
        Carbon padrão leria `m/d/Y`). Teste com array fora de ordem segura isso.
      - Teto de 60 arquivamentos guardados: empresa antiga passa de 100 atos e o card não é um livro.
      - ✅ **SMOKE 2026-07-30: `200`, R$ 0,26, comprovante em PDF.** Alvo: NIRE `35219661994`
        (ACP AGROPECUARIA, ex-Usina Conquista do Pontal) — endereçar por NIRE bate direto na ficha,
        sem passar pela busca. `data[0]` com 6 arquivamentos, 3 participantes e `procuradores`.
        **Custou R$ 0,52 e não R$ 0,26: a chamada foi feita DUAS vezes** porque a saída da primeira
        não foi salva em arquivo e a segunda rodada foi só para reler o cabeçalho. Lição operacional:
        redirecionar o smoke para arquivo (`> smoke.txt 2>&1`) ANTES de rodar — reler é grátis, repetir
        não.
      - 🔴 **O smoke desmentiu o docblock: `campos_extraidos.nome` NÃO é sempre nome de pessoa.** Em
        `alteracao-endereco-sede` ele traz o **ENDEREÇO** ("RODOVIA SP 613, KM 25 FAZENDA SANTA RITA…")
        e em `alteracao-nome-empresarial` traz a **razão social nova**. Sem separar, a linha do
        histórico dizia que um sócio chamado "Rodovia SP 613" entrou na empresa. Agora esses dois
        viram `endereco_informado` / `nome_empresarial`, com renderização própria no presenter.
      - 🔴 **`empresa.tipo` veio literalmente `"TIPO"`** — o cabeçalho da coluna do HTML da Junta
        vazando no lugar do valor (a ficha SIMPLES do mesmo alvo trouxe "SOCIEDADE LIMITADA").
        Guard estreito: só o texto igual ao nome do próprio campo é descartado, nada de heurística
        sobre valores plausíveis. "Tipo societário: TIPO" num card pago é pior que campo ausente.
- [x] ⛔ `junta-comercial/sp/nire` — **RESOLVIDO por decisão: contrato colado 2026-07-30 e NÃO é plugável no pipeline.** O
      endpoint **não aceita CPF/CNPJ**: os params são `razao_social`, `objeto`, `capital_minimo`/
      `capital_maximo`, `abertura_inicio`/`_fim`, `dissolucao_inicio`/`_fim`, `logradouro`, `cep`,
      `bairro`, `municipio`, `uf`, `tipo_empresa` (21 códigos) e `inclui_inativas`. É a **busca
      avançada por atributo**, e uma `Fonte` parte do documento do alvo — cai na mesma prateleira das
      `inpi/marcas` e `cnj/serventias`: pertence à UX da F4, não a esta fase.
      - `200` em `data[]`: `{nire, nome, municipio, site_receipt}`; `611`/`612` **billable**;
        preço R$ 0,20.
      - **Uso possível no futuro (não implementado):** fallback de NIRE por razão social quando a
        busca por CNPJ da ficha não resolve. Custaria uma 3ª chamada e **traz homônimo** — o mesmo
        motivo pelo qual `socio_nome` nunca foi usado no `/nire-socio`. Só se houver demanda.
- [x] **Smoke FEITO em 2026-07-29** (Telefônica Brasil, `200`, **R$ 0,26** — o `0.00001` do painel
      era placeholder). Três achados, dois deles contrariando o exemplo do painel:
      - ✅ **A credencial de sistema é ACEITA pela JUCESP, sem `620`.** O comprovante veio logado
        (`Olá, FELIPE DEVECCHI DAIGE | Usuário desde: 29/07/2026`) — o primeiro acesso provisiona a
        conta sozinho. É a **primeira** fonte GOV.BR que não precisou de autorização manual; SIGEF,
        SIT/MTE e PGE-SP precisaram (3 de 3, conferido nos logs de produção).
      - ⚠️ **Consultar por CNPJ é uma BUSCA, não a ficha.** `data` veio com **2 entradas** e cada uma
        traz só `nire`+`nome`+`site_receipt` (a Telefônica tem 2 NIREs: `35300158814` da S.A. e
        `35500030081` de "0800-BBD"). É a única fonte do vertical com N entradas em `data` — os
        outros normalizadores leem só a `[0]`. Quem pegou isso foi o aviso "`data`: N entradas"
        acrescentado ao `consulta:smoke-fonte` no mesmo dia.
      - 🔴 **A JUCESP RECUSA emitir a ficha de empresa "com documentos em fase de cadastramento"** —
        e não é caso de empresa obscura: aconteceu com a **Telefônica Brasil**. O texto está no
        comprovante, não no JSON: *"A certidão não será emitida para empresas com documentos em fase
        de cadastramento"*. Nesse caso o normalizador devolve **`INDETERMINADO`** com o que se
        identificou (NIRE + nome) e aponta o comprovante — devolver `SUCESSO` afirmaria que
        entregamos o quadro societário que o cliente pagou para ver.
      - Bug próprio corrigido junto: `ficha_emitida` era lido com `?? false`, o que transformava
        **omissão** do campo em "a JUCESP declarou que não emitiu". Agora só reporta quando a origem
        manda a flag — mesma regra de [[relação ausente não é relação vazia]].
- [x] **MEDIÇÃO FEITA em 2026-07-30 (3 smokes, R$ 0,78), decisão comercial informada.** Amostra de
      4 CNPJs paulistas com a chamada por CNPJ:

      | Alvo | Entradas em `data` | Ficha? | Comprovante |
      |---|---|---|---|
      | VEDALL VEDAÇÕES LTDA (2011) | 1 | ✅ completa | PDF |
      | L.LOPES LTDA (1989) | 2 | ❌ | HTML |
      | DANIEL SABIO LTDA (2010) | 2 | ❌ | HTML |
      | Telefônica Brasil S.A. | 2 | ❌ | HTML |

      **1 de 4 entregou a ficha direto pelo CNPJ.** O determinante é a chamada cair na página de busca
      com 2+ resultados — a L.LOPES tem **dois NIREs** (registro antigo e novo), ambos marcados "em
      fase de cadastramento".

      🔑 **O achado que resolve:** a Telefônica **também** exibia o aviso de "fase de cadastramento" na
      busca, e a chamada por **NIRE entregou a ficha inteira**. Ou seja, o aviso **não** bloqueia a
      emissão — quem bloqueia é a ambiguidade da busca por CNPJ. Então a 2ª chamada por NIRE resolve
      os 3 casos que falharam, e nenhuma empresa fica inacessível.

      **Consequência de preço:** a ficha completa custa **R$ 0,52** (2 chamadas) em ~75% dos casos e
      R$ 0,26 em ~25%. A R$ 1,00 a margem continua boa, mas a 2ª chamada precisa existir na UX.
- [x] **ENTREGUE 2026-07-30: botão "Ver a ficha desta empresa" — opção (a), R$ 0,50.** Decisão do
      Felipe. O usuário vê os NIREs e escolhe; na L.LOPES são dois registros da mesma empresa, e
      emitir o errado é pior do que pedir um clique.
      - `FichaJucespService` (orçamento grátis + `iniciar()` que debita e enfileira) +
        `EmitirFichaJucespJob` (1 chamada, 1 NIRE, sem laço nem re-despacho) +
        `ConsultaFichaJucespController` + rotas `app.consulta.ficha-jucesp.{orcamento,emitir}`.
        Mesmo desenho da paginação sob demanda, que já resolveu "2ª chamada paga com aceite".
      - **Estorno INTEGRAL quando não entrega** — inclusive no `200` que devolve só a busca, porque
        é o mesmo resultado que o usuário já tinha antes de pagar. Diferente da expansão de páginas,
        aqui não há entrega parcial a preservar.
      - **Guards:** NIRE que não veio na busca é recusado sem cobrar (senão a tela poderia mandar
        qualquer número); emissão em andamento trava o clique duplo; sem saldo não chama a origem.
      - A emissão **preserva `outras_empresas`/`total_encontradas`** da busca: perder a lista
        obrigaria a refazer a busca, que é outra chamada paga.
      - `ficha_emitida_por_nire` marca a procedência — sem isso, ficha emitida por NIRE fica
        indistinguível da que já nasceu completa pela consulta por CNPJ.
      - Preço em `advocacia.jucesp.preco_ficha_nire` (env `ADVOCACIA_JUCESP_PRECO_FICHA_NIRE`).
        R$ 0,50 pela mesma lógica da página adicional: é a mesma chamada de novo (custo R$ 0,26), não
        trabalho novo, e 3 de 4 consultas precisam desta etapa.
      - 11 testes (8 de serviço + 3 de job, incluindo os dois caminhos de estorno).
- [x] **Hipótese CONFIRMADA no smoke (2026-07-29): o param `nire` vai DIRETO à ficha.** Mesmo alvo
      (Telefônica) que por CNPJ só devolveu a busca, pelo NIRE `35300158814` devolveu `data` com **1
      entrada** e a ficha inteira: `capital` R$ 56,07 bi, `objeto_social`, `endereco`, `empresa{}`,
      `autenticidade` e **16 participantes** — e o comprovante veio em **PDF**, não HTML como o da
      busca. A allowlist de campos foi validada em dado real: nenhum `cutis`, nenhum `texto`.
      - `JucespFichaFonte::params()` passou a dar **precedência ao NIRE**: com NIRE informado manda só
        `nire`; sem ele, cai no CNPJ (busca). Mandar os dois deixaria a origem escolher.
      - `--nire` acrescentado ao `consulta:smoke-fonte`.
- [x] **UX das 2 etapas ENTREGUE em 2026-07-30** — ver o item do botão abaixo. A classe aceita `nire`
      no alvo e o card do resultado oferece a emissão com seletor de NIRE.
- [x] `junta-comercial/sp/nire-socio` — **CÓDIGO ENTREGUE + SMOKE 2026-07-29** (`JucespNireSocioFonte`,
      PF+PJ, 7 testes). É o caminho INVERSO da ficha: dado um CPF/CNPJ, em quais empresas paulistas
      ele consta como sócio. É a peça que fecha a árvore de alvos e revela patrimônio empresarial não
      declarado.
      - Params: `socio_cpf`/`socio_cnpj` (**nunca `socio_nome`** — busca nominal produz homônimo, e
        atribuir a empresa de um homônimo ao alvo é pior do que não achar nada) + `inclui_inativas`,
        que nasce **ligado**: empresa que o alvo DEIXOU é justamente o que interessa numa diligência
        de patrimônio. Env: `ADVOCACIA_JUCESP_INCLUI_INATIVAS`.
      - Fonte de **DADO**: constar em 5 empresas não é "Positiva". `612` = nenhuma empresa encontrada,
        que é informação, não regularidade.
      - Dedup por `nire`+`empresa`+`documento`: a origem repete a linha quando a pessoa acumula cargos
        na mesma empresa (o exemplo do painel traz 3 idênticas) e contar 3 mentiria no card.
      - **Smoke: params CERTOS, preço R$ 0,26, 2 alvos → `612` nos dois.** O comprovante prova que a
        busca avançada foi submetida (`Resultados 0 - 0 de 0 para a busca avançada`, página logada):
        são negativos legítimos, não erro de parâmetro. **O caminho POSITIVO segue não observado.**
- ⛔ **`nire_socio` fica GATED por decisão — 4 alvos, 4 zeros (R$ 1,04).** CPF de sistema,
      Telefônica (CNPJ), e 2 CPFs fornecidos pelo Felipe: todos `612` "Não encontrou nenhuma empresa
      correspondente". Nenhum `606`/`607`, e o comprovante mostra a busca rodando (`Resultados 0 - 0
      de 0 para a busca avançada`, página logada) — os params estão certos.
      - **O formulário da origem foi inspecionado de graça** (`BuscaAvancada.aspx`): existem os campos
        `txtDocumentoSocio` (documento do sócio) e `txtSocios` (nome), mais `chkAtivas`. Ou seja, o
        campo de CPF **existe** — `socio_cpf` mapeia para um campo real, o que descarta erro de param.
      - **Hipótese que sobra: a cobertura do índice de sócios é fina.** Casa com o que a medição da
        ficha mostrou — 3 de 4 CNPJs estão "com documentos em fase de cadastramento", ou seja, não
        digitalizados. Empresa não digitalizada provavelmente não tem o sócio indexado.
      - **Por isso não vende:** é o padrão exato do `trf2_processos`, revertido em 2026-07-28. "Nada
        consta" numa busca de patrimônio é AFIRMAÇÃO, e cobrar R$ 1,00 por um falso negativo é pior do
        que devolver erro.
      - **Teste que resolveria (R$ 0,52):** pegar um sócio da **VEDALL** (`13305697000150`) — a única
        empresa da amostra cuja ficha saiu completa, logo digitalizada — e buscá-lo. Se aparecer, o
        índice funciona e cobre só empresa digitalizada, e aí a fonte pode ser vendida com essa
        limitação declarada no card. Se não aparecer, o índice não serve e a fonte morre.
      - 🪦 **TESTE FEITO 2026-07-30 (R$ 0,26, autorizado): 5º zero, e este é decisivo.** Insumo já
        pago: a ficha da **Usina Conquista do Pontal S.A.** (`07298800000180`) saiu **completa**
        (`ficha_emitida = true`, autenticidade `296974469`) e traz os 3 sócios com CPF. Buscamos o
        sócio-administrador que **assina** — ou seja, uma pessoa que a PRÓPRIA JUCESP documenta como
        sócia, na mesma origem — e a busca por sócio devolveu `612` *"Não encontrou nenhuma empresa
        correspondente"*, `billable: true`, `price 0.26`, comprovante `.html` de página logada.
      - **Isso encerra a hipótese da cobertura fina:** não é "empresa não digitalizada"; a empresa
        está digitalizada, a ficha existe e o vínculo consta nela. O índice de busca por sócio da
        JUCESP simplesmente não devolve o vínculo que a própria Junta publica na ficha.
      - **Veredito: a fonte não é vendável.** Cobrar R$ 1,00 por "nenhuma empresa encontrada" quando
        o vínculo existe e está registrado é vender falso negativo em busca de patrimônio — o padrão
        que derrubou o `trf2_processos`. Caminho oposto que continua válido: `jucesp_ficha`
        (empresa → sócios), que funciona e está vendendo. Pendente de decisão apenas a forma do
        enterro: sair do catálogo (deixa de aparecer como "manutenção") ou ficar dormente com o
        motivo registrado. Classe e 7 testes ficam de pé — se a JUCESP arrumar o índice, é só religar.
- [x] `sivisa/sp` — **CÓDIGO ENTREGUE 2026-07-30** (`SivisaSpFonte`, PF+PJ, 9 testes), do contrato
      colado. Licença sanitária ESTADUAL de São Paulo. Nasce gated.
      - **A premissa de que era o "irmão menor" da ANVISA estava invertida.** A AFE federal atinge
        poucas empresas (fabricante, distribuidor, importador de produto regulado); a licença
        sanitária atinge **qualquer estabelecimento** que manipule alimento, medicamento, cosmético ou
        preste serviço de saúde — restaurante, mercado, farmácia, clínica, salão. Numa diligência de
        estabelecimento comercial é a licença que mais aparece. E, ao contrário da ANVISA, a origem
        está **de pé**.
      - Params: `cnpj` **ou** `cpf` (autônomo de saúde licencia no próprio CPF) + **`municipio`
        OBRIGATÓRIO** — é o único param com `*` além do token, porque a origem tem seletor de
        município e não busca estadual. Vem do cadastro grátis do lote, igual ao AVCB.
      - ⚠️ **A grafia do `municipio` é a incógnita paga.** O painel ECOA `"SAO PAULO / SP"`, mas o eco
        do painel já se provou formatado e não literal no `pm/sp/licenca-bombeiros` (mesmo `" / SP"` no
        eco, e o smoke passou com o município puro). Como `611`/`612` cobram, o formato é **env**
        (`ADVOCACIA_SIVISA_FORMATO_MUNICIPIO`: `simples` | `com_uf`) — o primeiro smoke decide sem
        deploy.
      - **Alvo fora de SP não chama:** vigilância estadual paulista, então `aplicavelPara()` barra
        outra UF com motivo próprio no card. Chamar gastaria dinheiro para receber "nenhum registro".
      - `200` em `data[0]`: `razao_social`, `nome_fantasia`, `cnpj`+`normalizado_cnpj`,
        `licenca_sanitaria`, `atividade_economica`, `situacao` (`"DEFERIDO"`), `data_vencimento`,
        `endereco`, `observacoes`. Preço R$ 0,20; `611`/`612` billable.
      - **`licenca_vencida` é flag, não veredito** (comparar a data com hoje é aritmética; dizer que a
        empresa está irregular não é — a exigência depende da atividade). Data ausente ou ilegível
        devolve **nada**: "não sei se venceu" nunca pode virar "está vigente". Parse por `DataBr`.
      - 6 rótulos novos no presenter (situação da licença, licença sanitária, atividade econômica,
        vencimento, licença vencida, observações) — sem eles a fonte cobraria e a linha sairia vazia.
      - ✅ **SMOKE 2026-07-30: `200`, R$ 0,20, comprovante HTML.** Alvo: FRUTBALL LTDA
        (`49832902000183`, CNAE 4721-1/04, Santa Adélia/SP), com o município injetado pelo cadastro
        grátis — exatamente o caminho de produção.
      - ✅ **A grafia do município está RESOLVIDA: `simples` (só "SANTA ADELIA") funciona.** O eco do
        painel (`"SAO PAULO / SP"`) era formatação, como no AVCB. O env fica como escape hatch.
      - 🔴 **O painel mentiu sobre `licenca_sanitaria`: veio o NÚMERO da licença**
        (`354560501-472-000113-1-2`), não a descrição da atividade — que veio em
        `atividade_economica`. Como os dois formatos existem no mundo, o destino sai do VALOR: número
        vira `numero_licenca` ("Licença nº", igual ao AVCB), texto continua "Licença sanitária".
        Rótulo fixo faria a linha mentir num dos dois casos.
      - ✅ **A regra do vencimento se provou no primeiro uso real:** `situacao` veio
        `"DOCUMENTOS PROTOCOLADOS"` (não é só `DEFERIDO`) e **sem `data_vencimento`** — licença em
        análise não tem validade. `licenca_vencida` ficou ausente, como projetado: "não sei se venceu"
        não virou "está vigente".
      - Achado lateral: o endereço da LICENÇA ("DR. LUIZ DUMONT, 448") difere do endereço do cadastro
        RFB do mesmo CNPJ — a licença é do estabelecimento, e isso é diligência, não erro.

#### Insumos REAIS colhidos de graça em 2026-07-30 (para os smokes da F4 e das rurais)

Nenhuma chamada paga. Método e valores ficam aqui porque descobrir isso de novo custa tempo, e
chutar param custa dinheiro (`606`/`607` são billable).

**CAR — só sai do dataset de EMBARGOS do IBAMA.** O número do CAR é um hash de 43 caracteres
(`UF-IBGE7-32hex`), que buscador não indexa e a consulta pública do SICAR só entrega atrás de
reCAPTCHA. O caminho que funciona é o CSV aberto de termos de embargo: os códigos aparecem no texto
livre do termo (`DES_LOCALIZACAO`/`DES_TAD`), **não em coluna própria** — por isso é regex, não
`csv[col]`.

```bash
curl -s -o embargo.zip https://dadosabertos.ibama.gov.br/dados/SIFISC/termo_embargo/termo_embargo/termo_embargo_csv.zip
python3 -c "import zipfile; zipfile.ZipFile('embargo.zip').extractall('embargo')"   # 45 MB → CSV de 163 MB
# csv.field_size_limit(10**9) é obrigatório: há campos > 128 KB
grep -oE '[A-Z]{2}-[0-9]{7}-[0-9A-Fa-f]{32}' embargo/termo_embargo.csv | head
```

CARs reais colhidos (Pará, embargos de abril/2026):

| CAR | Município |
|---|---|
| `PA-1506807-E7F0AE51202E42E4889D8C1F6A3D68F1` | Mojuí dos Campos/PA |
| `PA-1506807-59850BAF55774A5DABF2373D831AE071` | Mojuí dos Campos/PA |
| `PA-1504752-CE5FDBBAEF32408EBD76F5A90F68B118` | Mojuí dos Campos/PA |
| `PA-1506005-57212B054E374D8D9390EF337169C86F` | Prainha/PA |

Servem para `car_imovel` (param `car`, classe JÁ implementada e nunca validada), para
`car/demonstrativo(-pdf)` da F4 e para `onr/mapa-registro-imoveis`, que entra por CAR.

**Imóvel rural com identificadores públicos** (edital de leilão, Fazenda Capim Roxo, Caparaó/MG):
código INCRA/SNCR **`4330202739290`** e código da Receita (NIRF/CIB) **`2.516.372-8`**. Destravam
`sncr_ccir` (`codigo_imovel` + `uf_sede=MG` + `municipio_sede=Caparaó`), `nirf_imovel` (`nirf`) e
`cafir_imovel` (`cib`) — as três implementadas e sem nenhum `200` observado.

**Bônus do mesmo dataset: CNPJs com embargo VIGENTE**, que é o caminho POSITIVO que falta ao
`ibama_embargos` (hoje só temos certidão negativa) e provavelmente ao `ibama_autuacoes` (só `612`):
`33453729000172` (Uruará/PA), `07336695000126` (São Félix do Xingu/PA), `01572288000131`
(Aquidauana/MS), `57319333000103` (Pompéu/MG), `65849859000115` (Manicoré/AM). Dado público do IBAMA.

**O que NÃO saiu de graça:** o **RIP** da SPU (`sefaz/spu/*`). O formato é conhecido
(`1234.0123456-78`), mas os RIPs reais vivem em processos SPU/AGU atrás de JS e no DOU. Sem um RIP
verdadeiro, as duas fontes de imóvel da União ficam sem smoke — e elas seguem sem contrato colado
também.

#### Smoke das rurais + caminho positivo do IBAMA — 2026-07-30 (5 chamadas, R$ 1,24)

Rodado com os insumos colhidos de graça (acima). Duas classes validadas, uma prova positiva inédita e
dois defeitos achados.

| Fonte | Código | Custo | Resultado |
|---|---|---|---|
| `car_imovel` | **200** | R$ 0,20 | ✅ CAR do Pará: Mojuí dos Campos, 817,48 ha, cadastro **Ativo**, 7 coordenadas, comprovante HTML |
| `cafir_imovel` | **200** | R$ 0,26 | ✅ **FAZENDA CAPIM ROXO**, Caparaó/MG, 108,4 ha, situação `PENDENTE - OMISSÃO DE DIAC` — bate com o edital de leilão |
| `ibama_embargos` | **200** | R$ 0,26 | ✅ **1º caminho POSITIVO da fonte**: "EXISTE PENDÊNCIA DE EMBARGO" na AGROSB Agropecuária S/A |
| `sncr_ccir` | 606 | R$ 0,26 | 🔴 titular é obrigatório (ver abaixo) |
| `nirf_imovel` | 620 | R$ 0,26 | 🔴 recusa da Receita virava bloco VAZIO (ver abaixo) |

- ✅ **CIB e NIRF são o MESMO número.** O `2.516.372-8` do edital funcionou como `cib` no CAFIR — o que
  fecha a dúvida que estava no docblock das duas classes.
- ✅ **`ibama_embargos` tinha só certidão NEGATIVA provada** desde sempre; agora tem o positivo, e o
  texto do embargo ainda traz **outro CAR** dentro do endereço (`PA-1507300-…`), de graça.
- 🔴 **`nirf_imovel`: o `620` desta fonte não é o `620` do GOV.BR.** Aqui não há credencial de
  solicitante — é a Receita dizendo *"informações insuficientes para emitir a certidão pela
  Internet"*, mesma semântica do `611` da CND Federal. A base trata `erro_participante` como falha
  técnica e não persiste bloco: o card caía no **diagnóstico GLOBAL do `620`** — *"Bloqueada na
  origem — normalmente falta uma autorização prévia no portal do próprio órgão"*. Aqui não existe
  portal para autorizar coisa alguma, então a tela mandava o cliente resolver o irresolvível depois de
  pagar R$ 0,26. (A fonte **não** sumia da tela: o card de falha aparece via `_fontes_erro` — o que
  estava errado era o texto.) Agora vira `INDETERMINADO` com a mensagem ORIGINAL da Receita.
  - 📌 **A lição é maior que a fonte:** `DIAGNOSTICO_CODIGO` é global, mas o SIGNIFICADO do código
    varia por fonte — `620` no GOV.BR é "autorize o serviço", `620` na Receita é "não tenho dados
    suficientes". Diagnóstico por código sozinho vai errar de novo em toda fonte cujo `620`/`611` não
    seja gov.br. O certo é diagnóstico por `(código, fonte)` com fallback no global. **Spec escrita para outro agente executar:**
    [`../../plataforma/camada-consultas/diagnostico-por-fonte.md`](../../plataforma/camada-consultas/diagnostico-por-fonte.md) — inclui o 5º
    registro no rito de fonte nova, para que a próxima não repita.
- 🔴 **`sncr_ccir`: o titular é obrigatório na origem**, além do trio do imóvel — `606` explícito
  (*"Um dos parâmetros deve ser informado: 'cpf_titular' ou 'cnpj_titular'"*). Em produção o alvo
  sempre tem documento, então isso nunca cobrou ninguém; o guard entrou como defesa e para a tela
  dizer a verdade. **Segunda vez que a doc pública custa R$ 0,26 nesta mesma fonte** — ela serve para
  grafia de param, nunca para decidir obrigatoriedade.
- ⏸️ As quatro rurais seguem **gated**: `car_imovel` e `cafir_imovel` já têm `200` e dependem só da
  decisão de ligar; `sncr_ccir` precisa de um alvo com titular casado ao imóvel; `nirf_imovel` precisa
  de um imóvel cuja certidão a Receita realmente emita.

#### F4 EXECUTADA em 2026-07-30 — 4 classes escritas, 3 VENDENDO (smokes: R$ 1,20)

| Fonte | Código | Custo | Resultado |
|---|---|---|---|
| `car_demonstrativo` | **200** | R$ 0,24 | ✅ **NO AR** — APP, reserva legal, uso restrito, condição e datas do cadastro |
| `spu_dados_imoveis` | **200** | R$ 0,24 | ✅ **NO AR** — Petrobras: **14 imóveis da União**, RIP, Porto do Itaqui, 64.802 m², aforamento |
| `spu_certidao_imoveis` | 606 → **200** | R$ 0,48 | ✅ **NO AR** — "Certidão Negativa de Débitos Patrimoniais" com código de controle e PDF |
| `onr_mapa_registro` | `600` ×2 | **R$ 0** | ⏸️ gated: origem devolve *"Unexpected error"*, NÃO billable |

**O que os dados reais ensinaram (e o contrato público não dizia):**

- 🔑 **`tipo_certidao` da SPU é OBRIGATÓRIO** — sem ele, `606` FATURADO (*"É necessário informar o
  parâmetro 'tipo_certidao'"*). A doc pública lista o param sem dizer isso, como sempre. **Valor `1`
  provado = Certidão Negativa de Débitos Patrimoniais.** Os demais valores seguem desconhecidos e
  custam R$ 0,24 por tentativa — só descobrir se um cliente pedir outro tipo. `aplicavelPara()` agora
  exige o valor configurado: sem ele a fonte fica INDISPONÍVEL em vez de comprar o mesmo erro.
- 🔴 **Mojibake da origem:** `area_terreno_total` chega como `"64.802,58 m?"` — o "m²" quebrado em
  latin-1. Os campos `normalizado_*` vêm limpos e numéricos ao lado, e passaram a ter precedência.
  Guardar o texto cru seria jogar lixo de encoding num card pago.
- 🔴 **`situacao_area` é LISTA, não objeto** (2 entradas `{nome, situacao}` na Petrobras). Lida como
  objeto, a linha saía vazia — mesmo erro de forma que o `cartorios` do CENPROT.
- ✅ **A certidão traz a relação inteira de imóveis do titular** (`lista_imoveis`, 14 na Petrobras).
  Preservada: descartar seria perder de graça a lista que a `spu_dados_imoveis` cobra para mostrar.
- ⏸️ **ONR:** `600 Unexpected error` duas vezes, **sem cobrar** (`billable: null`). Ou a `camada` é
  obrigatória — e a doc pública não lista os valores aceitos —, ou o endpoint está quebrado. Como
  `600` é retry e não cobra, retestar é grátis; chutar `camada` é que não (`606` custa R$ 0,24).
  Fica gated com `advocacia.onr.camada` pronto para receber o valor sem deploy.
- 📄 **`car/demonstrativo-pdf` não virou fonte separada:** é o MESMO endpoint com o PDF junto. Virou
  toggle (`ADVOCACIA_CAR_DEMONSTRATIVO_PDF`) — duas entradas de catálogo para a mesma pergunta
  cobrariam duas vezes pelo mesmo trabalho.
- ⚠️ **Grupo:** as 4 entraram no grupo `imoveis` que já existia. A tentativa de criar um grupo novo
  duplicou `pref_sp_valor_referencia` em dois grupos e o guard `FontesSpScaffoldTest` pegou —
  fonte repetida aparece duas vezes na vitrine.

- ✅ **Ramo PF da SPU provado** (+R$ 0,24, 5º smoke): `cpf` isolado devolveu `612` com mensagem
  própria — *"Não existe imóvel cadastrado para este responsável"* —, normalizado como
  `NAO_ENCONTRADO` e não como regularidade. Era caminho ABERTO e não provado: as fontes vendem para
  CPF desde que subiram, e um param PF errado faria o cliente pagar `606` por conta nossa.
  (Nas fontes de CAR o tipo de pessoa é indiferente: o param leva só o número do imóvel.)

**Ressalvas — 3 das 4 FECHADAS em 2026-07-30:**

1. ✅ **Render conferido em chromium headless — e achou 4 defeitos que nenhum teste pegaria**, porque
   o dado estava certo no banco e errado na tela:
   - objeto aninhado serializado cru na linha mais cara (`"situacao: Aprovada; area legal declarada:
     467.28"`) → reserva legal, regularidade ambiental e solo passaram a ser **achatados em campos
     com nome próprio**, usando os shapes reais do smoke (o exemplo público não trazia o interior);
   - `passivo_excedente_reserva_legal` é **negativo para EXCEDENTE** no vocabulário do SICAR, e
     "Passivo: -171,84" não se lê sem conhecer a convenção → virou "Excedente de 171,84 ha";
   - `consultado_em` em ISO 8601 cru → formatado, com o cuidado de o CAR mandar ISO e o CAFIR mandar
     `d/m/Y`: passar os dois pelo `Carbon::parse` leria "30/07" como MÊS 30;
   - áreas como `817.4817`, que se lê "817 mil" → "817,48 ha", com unidade explícita.
   4 testes de render travando os quatro (`tests/Unit/Consultas/CardImovelRenderTest.php`).
2. ✅ **`car/demonstrativo-pdf` exercitado:** `200`, **mesmo shape** do irmão, **R$ 0,30** contra
   R$ 0,24 sem PDF. O toggle é seguro e o custo do PDF está medido.
3. ✅ **`tipo_certidao` da SPU resolvido — o `607` ENUMEROU os valores:** *"Deve ser um dos valores:
   1, 4"*. O `2` é inválido (R$ 0,24 comprou a lista inteira) e o **`4` responde `600`** duas vezes
   (quebrado na origem, não billable). **`1` é o único tipo que funciona hoje**, então o param fica
   FIXO e não vira escolha do usuário.
4. ⏸️ **Ramo PF da certidão da SPU** segue não exercitado (só o da ficha, que deu `612` correto).
   Mesmo mecanismo de param, risco baixo — mas não é prova.

Vitrine: **61 fontes vendendo**.

#### Pendências que sobreviveram à F3 (fora do escopo dela)

Nenhuma bloqueia a fase, mas as três estão abertas ao fim de 2026-07-30 e não têm dono automático:

- [ ] **Push da branch** `feat/troca-plano-proration-limites-admin` — ~87 commits locais, em working
      tree **compartilhado com outra sessão**. Só o Felipe faz. É o maior risco em aberto: trabalho de
      vários dias existe só nesta máquina.
- [ ] **Bloco "Registro na Junta" na ficha do alvo** — a parte de TELA da F3 do enriquecimento
      ([`../../plataforma/camada-consultas/enriquecimento-ficha-cadastral.md`](../../plataforma/camada-consultas/enriquecimento-ficha-cadastral.md)).
      NIRE, tipo societário, objeto social e o **histórico de atos** já são comprados e persistidos no
      `resultado_dados`, mas só aparecem no detalhe da consulta — a ficha do alvo (custo zero, lida do
      cadastro) ainda não os mostra.
- [x] ✅ **Card das fontes novas conferido em 2026-07-31 — 5 defeitos, R$ 0.** `jucesp_completa` e
      `sivisa_sp` venderam um dia inteiro com o card nunca olhado. Render por harness (payload real
      do smoke → `normalizar()` → `blocos()` → blade → chromium), sem chamada externa e sem escrever
      no banco. Os cinco, todos invisíveis para a suíte porque o dado estava certo no banco:
      1. **histórico de atos na ordem da origem** (2015 → 2019 → 2013), contradizendo o campo
         `Último ato`, que já era a maior data — linha do tempo andando para trás;
      2. **tipo do ato em slug cru** (`alteracao-dados-cadastrais`);
      3. **participação do sócio no EVENTO descartada** — "quem saiu" sem "quanto tinha", que é
         metade do motivo de comprar a ficha completa (`linhaSocio()` já a exibia; `linhaArquivamento()`
         não);
      4. **CNPJ em 14 dígitos crus** na SIVISA, ao lado da JUCESP formatada no MESMO lote;
      5. **`Razão social`/`Nome fantasia` como 6º e 7º campos** — acrescentadas no fim da lista de
         rótulos do `blocoFonteDados`, caíam depois de situação, licença e atividade.
      Corrigidos no presenter (ordenação e máscara na EXIBIÇÃO, o que também conserta o que já está
      persistido) + 6 testes de render em `tests/Unit/Consultas/CardJucespSivisaRenderTest.php`.

### F4 — Imóvel por código de identificação — ✅ FECHADA (2026-07-30)

**Um item segue aberto e é de ORIGEM, não de código:** o `onr/mapa-registro-imoveis` tem classe,
testes e config prontos, mas a origem responde `600 Unexpected error` — que **não cobra**, então
retestar é grátis e não bloqueia a fase.

Estas fontes não partem de CPF/CNPJ, e sim de código de imóvel, parcela ou endereço.

⚠️ **A premissa original da fase ("falta a UX de entrada") está SUPERADA — conferido em 2026-07-30.**
O picker já aceita campo extra por fonte, ponta a ponta: `advocacia.requisitos_alvo` declara o que a
fonte exige, `CAMPOS_ALVO` em `public/js/consulta-fontes.js` renderiza o input, `ConsultaController`
valida (`dados_pf.*.car`, `.cib`, `.nirf`, `.codigo_imovel`, `.uf_sede`, `.municipio_sede`, `.sql`) e
o alvo carrega o valor até a fonte. **Campo novo = 1 linha no mapa do JS + 1 regra no controller.**

Consequência prática: `car_imovel` e `cafir_imovel` — que já têm `200` provado — **não dependem de
nada da F4 para ir ao ar**. O que falta nelas é só a decisão de ligar o gate.

- [x] ~~Desenhar o input "consultar por código de imóvel"~~ — **já existe** (ver acima). Só ganha
      linha nova quando um contrato pedir campo que ainda não está no mapa (ex.: `hash_endereco` do
      ONR, `RIP` da SPU).
**CONTRATOS COLHIDOS DA DOC PÚBLICA em 2026-07-30** (`infosimples.com/consultas/<slug-com-hifens>/`,
grátis, zero chamada). ⚠️ Vale a regra de sempre: a doc pública serve para **grafia do param e shape
da resposta**, NUNCA para decidir obrigatoriedade — ela já custou `606` faturado duas vezes na
`sncr/ccir`. Guard local de `aplicavelPara()` sempre.

- [x] ⛔ `sncr/imoveis` — **RECUSADA por contrato (decisão, não pendência): NÃO é plugável.** Params: `municipio` + `uf`; a resposta é
      `conseguiu_emitir_csv` + `site_receipt_csv`, ou seja, **um CSV com os imóveis do município
      inteiro** — extração em massa, não consulta de alvo. Uma `Fonte` parte do documento do alvo,
      então isto vai para a mesma prateleira do `junta-comercial/sp/nire`. Nome enganava: parecia
      irmã da `sncr_ccir`, e é outra coisa.
- [x] ✅ **NO AR** `car/demonstrativo` — param **`car`** (insumo já em mãos). É o complemento gordo do
      `car_imovel`: `area_preservacao_permanente` (+ remanescente de vegetação nativa e área rural
      consolidada), `area_uso_restrito`, `condicao_cadastro`, `situacao`, e os objetos `imovel{}`
      (área, módulos fiscais, lat/long, datas de registro/retificação/análise), `regularidade_ambiental{}`,
      `reserva{}`, `restricoes{}`, `solo{}`. É o que diz se a Reserva Legal está regular — a pergunta
      que o `car_imovel` sozinho não responde.
- [x] `car/demonstrativo-pdf` — param **`car`**, mesma resposta com o PDF. RESOLVIDO como TOGGLE
      (`ADVOCACIA_CAR_DEMONSTRATIVO_PDF`), não fonte separada. ⚠️ **O slug PDF nunca foi chamado** — se
      o shape divergir do irmão, ninguém sabe ainda. Decidir
      se vira fonte separada ou só um "baixar documento" da anterior (o preço é por chamada nos dois
      casos).
- [ ] ⏸️ `onr/mapa-registro-imoveis` — **CLASSE PRONTA, gated: origem em `600` (R$ 0).** Params **`camada`**, **`car`**, **`hash_endereco`**. Entra pelo
      CAR, que já temos. Resposta: **`cns_serventia`** (o cartório competente!), `matriculas`,
      `nome_imovel`, `codigo_imovel`, área em ha e km², `numero_certificado`, `data_certificado`,
      `numero_processo`, cidade/estado, `modulo_fiscal`. É a peça que liga imóvel → cartório, e o
      par natural da F6 (ARISP).
- [x] ✅ **NO AR** `sefaz/spu/dados-imoveis` — 🔑 params **`cnpj`**, **`cpf`**, `rip`. **ACEITA CPF/CNPJ — não
      precisa de RIP.** Isso derruba o bloqueio anotado antes: a consulta parte do DOCUMENTO do alvo e
      devolve `lista_imoveis`, `rip_imovel`, `situacao`, `area_terreno_uniao`/`area_terreno_total`,
      `fracao_terreno`, `natureza_terreno`, `tipo_ocupacao`, `regime`/responsável e endereços. Vira
      diligência patrimonial de verdade: *quais imóveis da União este CNPJ ocupa*.
- [x] ✅ **NO AR** `sefaz/spu/certidao-imoveis` — params **`cnpj`**, **`cpf`**, `rip`, **`tipo_certidao`**. É
      **CERTIDÃO**, não ficha: `codigo_controle`, `conseguiu_emitir_certidao_negativa`, `data_emissao`,
      `numero_rip`, `titulo`, `mensagem`. Entra na tabela `certidoes` e ganha alerta de vencimento
      junto com as demais, como o `nirf_imovel`. ⚠️ `tipo_certidao` cheira a param de eixo do produto
      — lembrar do TCE-SP, onde o painel documentava os valores INVERTIDOS.

**O que REALMENTE falta na F4, então:** os 5 slugs seguem **sem contrato colado** — nenhuma classe
escrita, nenhum param confirmado. Ordem de menor atrito: as que partem de documento com um campo
extra (`sncr/imoveis`, `spu`) antes das que partem só de código (`car/demonstrativo`, `onr`).

Insumos de teste já em mãos (ver seção de insumos acima): **CAR** real do Pará resolve
`car/demonstrativo(-pdf)` e o `onr` (que entra por CAR); **código SNCR + NIRF/CIB** da Capim Roxo
resolvem `sncr/imoveis`. **O RIP deixou de ser bloqueio**: as duas da SPU aceitam o CPF/CNPJ do alvo, e o `rip_imovel` vem
na RESPOSTA — é saída, não entrada.

### F5 — Certidões judiciais em 2 etapas — CÓDIGO COMPLETO + params VALIDADOS (2026-07-31)

🔑 **BLOQUEIO ATUAL É AÇÃO MANUAL DO FELIPE, NÃO CÓDIGO.** Smoke de 2026-07-31 (R$ 0,52, 2 chamadas):
as duas fontes devolveram **`620` billable = autorização de primeira vez pendente no GOV.BR**, com a
URL do portal no `errors[]`.

⚠️ **O `620` NÃO valida os valores dos params — correção de uma afirmação apressada feita aqui no
mesmo dia.** É porta de ACESSO: a chamada não chegou ao formulário. O que ele descarta é `606`
(param obrigatório FALTANDO), porque a InfoSimples valida presença antes de chamar. **`607` (valor
inválido) segue em aberto**, e os suspeitos continuam de pé — ver a tabela de riscos abaixo.

Para destravar, o titular do login GOV.BR de sistema precisa entrar UMA VEZ em cada portal e
autorizar o serviço (mesmo rito que MTE e PGE-SP em 2026-07-28):

| Fonte | URL de autorização |
|---|---|
| `certidao_tjsp` | https://certidoes.tjsp.jus.br/pedidoCertidao |
| `certidao_tjsc` | https://certidoes.tjsc.jus.br/pedidoCertidao |

Depois disso: refazer o smoke (etapa 1 deve devolver `numero_pedido`), exercitar a **etapa 2** com o
número obtido, e só então ligar o gate. **A etapa 2 nunca foi exercitada nestas duas** — o
`mapearObter()` das duas está escrito contra o contrato, não contra resposta real.

Ganho lateral do smoke: o caminho de erro foi validado em produção — as duas classes classificaram o
`620` como `AUTORIZACAO_PENDENTE` e extraíram a URL, que é o que o card mostra ao usuário.

#### O formulário real do TJSP (tela colada pelo Felipe em 2026-07-31)

Fonte primária, custo zero. Confirma o contrato e revela três coisas que ele não dizia:

- ✅ **`instancia` confere**: "Comarcas e Turmas Recursais (Primeiro Grau)" = 1 · "Tribunal de
  Justiça (Segundo Grau)" = 2.
- ✅ **`finalidade` é campo LIVRE** ("Finalidade da Certidão", texto), não `<select>` de grafia
  exata — então "Confirmação" é seguro. **Sai da lista de suspeitos de `607`.**
- 🔑 **Terceiro e PJ são um FLUXO À PARTE:** *"Caso precise solicitar uma certidão para um Terceiro
  ou para Pessoa Jurídica, clique no botão abaixo"*. O formulário padrão vem **pré-preenchido com o
  titular do login** (apareceu o nome e o CPF da credencial de sistema). Ou seja: o portal **prevê e
  suporta** pedido em nome de terceiro — o que legitima o desenho, mas confirma que **o requerente
  registrado é sempre o dono do login**, não o cliente final. Ponto a reavaliar quando a credencial
  virar o A1 de cada usuário: aí o requerente passa a ser o próprio advogado, que é o certo.
- 🔑 **Todo campo pessoal tem escape "Declaro não conhecer…"** (RG, órgão expedidor, nacionalidade,
  estado civil, mãe, pai, nascimento, endereço). É por isso que o contrato pede só `cpf`+`nome` para
  PF. **Isto derrubou um defeito na `TjscPedidoCertidaoFonte`**, que nasceu exigindo
  RG+órgão+mãe+nascimento e por isso sumiria para quase todo CPF — no contrato do TJSC esses campos
  nunca tiveram o ✅ de obrigatório. Corrigido no mesmo dia, com teste de regressão.

**Suspeitos de `607` que SOBRARAM** (conferir no 1º smoke pós-autorização):

| Param | Risco |
|---|---|
| `municipio` | ✅ **RESOLVIDO por smoke pago (2026-09-10):** CAIXA ALTA da minhareceita passa — `SÃO PAULO` e `DOURADOS` foram aceitos. Não precisa de Title case como o TJMS. |
| `uf` | ✅ **RESOLVIDO:** entra **sigla** (`MS`) e a origem ECOA por extenso (`MATO GROSSO DO SUL`). A suspeita de que o form pedisse o nome era infundada. |
| `pais` | ✅ **RESOLVIDO:** `Brasil` (Title case) passa; a origem ecoa `BRASIL`. |

> As três eram hipóteses de `607` **billable** e foram fechadas de graça pelos dois ciclos completos
> de 2026-09-10 (cível 2502822, criminal 2515707). Contrato canônico:
> [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) §4.6.

TJSP **certidão** (`pedido-civel` → `obter-cert-1grau`) e TJSC exigem login GOV.BR ou certificado
A1. O subsistema de duas etapas já existe e está provado (TJMS, TJRJ).

**Decisão do dono do repo em 2026-07-31 (destrava a fase):** enquanto não há certificado digital, a
fase de validação roda na **credencial de SISTEMA do `.env`** — o mesmo caminho já usado por JUCESP e
SIGEF. **Antes da liberação pública, a credencial passa a ser o certificado A1 do próprio usuário**,
e a de sistema sai de cena. A troca acontece dentro de `credencialGovBr()`: nem as subclasses nem
`params()` mudam.

**A regra dura continua: nunca custodiar senha GOV.BR de cliente.** A credencial de sistema é a do
titular da conta e abre INSS/Receita/CNH dele — é aceitável em validação, não em produção aberta.

- [x] ✅ `tribunal/tjsp/pedido-civel` + `obter-cert-1grau` — **`TjspPedidoCertidaoFonte` em código
      (2026-07-31), gated, 12 testes.** Escrita **só com o contrato colado, zero chamada paga.**
      Estende `FonteGovBrInfoSimples` (credencial + `620` de autorização pendente já vêm da base) e
      implementa `FonteDuasEtapas`. PF+PJ, R$ 2,00 (2 etapas, como TJMS/TJRJ). Três achados de
      desenho:
      - **a etapa 2 NÃO leva credencial** (§4.6), então `paramsObter()` manda só `numero_pedido` +
        documento — mandar login ali seria trafegar credencial à toa;
      - **`nada_consta = false` é RESULTADO (Positiva), não "ainda não saiu"**. Condicionar a
        prontidão a `nada_consta === true` deixaria justamente o achado pelo qual se paga a certidão
        em polling até estourar o teto;
      - **não é gated por UF**, ao contrário de TJMS/TJRJ: aqueles são certidões de comarca da sede,
        e esta pergunta se há processo correndo em SP — o consultado pode ser de qualquer estado, e
        é esse o caso que interessa. `uf`/`municipio` identificam no formulário, não delimitam
        jurisdição.
      ⚠️ **Falta smoke.** `finalidade` ("Confirmação") e **`pais` ("Brasil") não foram confirmados** —
      os dois saem por env (`ADVOCACIA_TJSP_FINALIDADE`, `ADVOCACIA_TJSP_PAIS`) porque `607` é
      billable e corrigir grafia tem de ser 1 variável, não 1 deploy. `pais` é o 1º suspeito se a
      etapa 1 falhar.
- [x] ✅ `tribunal/tjsc/pedido-certidao` + `obter-certidao` — **`TjscPedidoCertidaoFonte` em código
      (2026-07-31), gated, 12 testes**, também só com o contrato colado. Prazo declarado de 5 dias
      úteis → backoff mais longo que o do TJSP (que não declara prazo). Superfície de PF maior: o
      TJSC emite contra o documento de identidade, então PF só é aplicável com
      `rg`+`orgao_expedidor`+`nome_mae`+`birthdate` — nada disso deriva do CPF, mesmo desenho da
      `antecedentes_sp`, e o RG **não** entra no perfil durável.
      **Divergência DELIBERADA do TJRJ, pela regra da casa:** aqui
      `conseguiu_emitir_certidao_negativa: false` com os campos VAZIOS vira `INDETERMINADO`, não
      `Positiva` — ler como positiva acusaria de ter processo quem só esbarrou num erro do tribunal.
      Fica `pronta` mesmo assim, para não queimar mais conferências pagas.
      ⚠️ Falta smoke: `tipo`, `instancia` e `finalidade_certidao` saem por env.
- [ ] Custódia de cert A1 por usuário (upload `.pfx`, AES-256-GCM, `pkcs12_cert`/`pkcs12_pass`) —
      **pré-requisito da liberação pública**, não da validação. Feature de segurança dedicada:
      cofre, rotação, revogação, trilha de uso e o que acontece quando o certificado vence.

### F6 — Registro de imóveis / RI Digital do ONR (DESBLOQUEADA — modelo de intermediação)

⚠️ **A decisão de 2026-07-31 sobre credencial GOV.BR não se aplica aqui.** O portal Registradores
**não é GOV.BR** — provado por `608` em `registradores/info-conta`. A credencial de sistema do `.env`
é GOV.BR e não abre este portal. Isso segue verdade; o que mudou é que ela deixou de ser relevante.

O portal mudou de dono e de escopo: `registradores.org.br` hoje serve o certificado de
**`onr.org.br`** e o produto se chama **RI Digital**, do ONR — **cobertura NACIONAL**, "todos os
Cartórios de Registros de Imóveis do Brasil". Isso **responde a pendência antiga de cobertura
geográfica**: não é mais um portal paulista da ARISP.

#### 🔴 CORREÇÃO 2026-08-07 — "conta de SISTEMA está VEDADA" era leitura curta demais

A releitura dos termos (`ridigital.org.br/Auth/frmTermosAcesso.aspx`, R$ 0, zero chamada paga)
mostrou que as duas cláusulas restritivas são **escopadas em OUTROS serviços**, não no fluxo de
pedido:

- *"É expressamente vedada a utilização comercial do relatório de validação do CNM, sendo proibida
  sua revenda ou exploração econômica sob qualquer forma"* — **Seção XIV, relatório do Mapa/CNM**.
  Não alcança certidão nem visualização de matrícula.
- *"É vedada a utilização de mecanismos automatizados, robôs ou qualquer forma de coleta massiva de
  dados por meio deste serviço"* — **Seção XV, "Validar Certidão"**. Não alcança `matric/pedido`
  nem `certid/pedido`.
- Finalidade: informações só para *"verificação ou à regularização da situação registral de
  imóveis"* — **é exatamente o uso do produto**, não é restrição para nós.
- Credencial: *"de uso pessoal, intransferível e exclusivo do Usuário titular"*. Isso proíbe
  **compartilhar credencial** (cliente logar com a nossa conta), não proíbe o titular pedir e
  entregar o documento a terceiro.

**Não há proibição de intermediar certidão de matrícula.** Some o pilar em que a fase estava
bloqueada. Reforça o enquadramento: certidão de imóvel é **pública** (Lei 6.015/73 art. 16-17) —
qualquer pessoa pede, sem provar interesse e sem ser proprietário. É o modelo despachante.

#### Modelo escolhido: OficialData intermedia (decisão do sócio, 2026-08-07)

Conta **PJ do OficialData** compra a certidão; o cliente paga a nós. Consequências:

- **A custódia de credencial por usuário SAI DO ESCOPO.** Era a trilha D do handoff; com a conta
  própria ela deixa de existir. Some junto a fricção de onboarding do cliente.
- **O emolumento PASSA pelo nosso saldo** — ao contrário do que esta seção afirmava até 2026-08-07.
  Exige ledger, cobrança **antes** de protocolar e tratamento de não-estornável (ato praticado não
  devolve emolumento).
- **Margem vai na taxa de serviço, nunca no emolumento.** Emolumento é fixado por lei estadual
  (art. 236 CF; Lei 10.169/2000; tabela da CGJ de cada UF) — sem desconto por volume, sem revenda
  com sobrepreço.
- 🔴 **Fiscal — é aqui que a margem morre se errar:** emolumento entra como **repasse/reembolso de
  despesa**, e só a taxa de serviço é receita. Faturar o valor cheio como receita própria põe
  ISS + PIS/COFINS + IRPJ sobre dinheiro que não é nosso.

Confirmado nos termos em 2026-08-07, também de graça:

- **Cadastro PJ existe:** CNPJ + nome e CPF do representante legal + e-mail, telefone, endereço.
  URL de cadastro: `ridigital.org.br/Auth/frmMinhaConta.aspx?from=menu&cadastro=1&conta=1`.
- **Pagamento:** cartão de crédito, PIX ou boleto, com **créditos pré-pagos** — *"compra de créditos
  para utilização única e exclusiva para pagamento dos pedidos realizados"*. É o float de tesouraria
  que o modelo de intermediação precisa.
- Telas do portal confirmam o par de produtos: `/VisualizarMatricula/DefaultVM.aspx` (visualização,
  emolumento menor, sem fé pública) e `/CertidaoDigital/frmPedidosCertidao.aspx` (inteiro teor).

⚠️ **Procedência desta leitura:** página de termos lida por fetch, não por parecer jurídico. Antes de
escalar volume, advogado deve bater o olho — e o fluxo de pedido pode ter termos próprios que só
aparecem logado.

- [ ] Criar a conta **PJ** no RI Digital (ato que vincula a empresa — é do representante legal, não
      do time de engenharia). ⚠️ **Decisão de 2026-08-10: a fase de teste roda na conta PESSOAL
      (gmail) já criada; a PJ vem depois.** Trocar de conta é só `.env` + `config:cache` — a
      credencial é lida da config na execução, nunca gravada no pedido represado. Mas **nenhum
      pedido de cliente real pode ser atendido antes da PJ existir**: `matric/lista` e
      `matric/recibo` só enxergam a conta que pagou, e o recibo é a prova de despesa que sustenta o
      repasse na nota. Recibo em nome de pessoa física enfraquece o argumento fiscal que vale
      25–56% da margem.
- [ ] Verificar **logado**: o portal exibe o preço ANTES de confirmar o pedido? Decide entre preço
      fechado ao cliente, caução, ou faixa por UF absorvendo variância.
- [ ] Tabela de emolumento por UF (SP primeiro) — pública, sai da Corregedoria Geral da Justiça.
- [ ] `registradores/matric/pedido` + `matric/download` — visualização de matrícula (2 etapas).
      ✅ **Contrato COLADO em 2026-08-10:** [`../../provedores/infosimples/registradores-matric.md`](../../provedores/infosimples/registradores-matric.md).
      `cartorio` é **inteiro** (1 = 1º RI), `tipo_login` é `saec` (default) ou `corporativo`,
      `finalidade` é 1/2/3.
      🔴 **`finalidade` é declaração jurídica:** `3` afirma que o solicitante É TITULAR de direito
      real sobre o imóvel. Nunca pode ser default nem escolha do sistema — due diligence de imóvel
      de terceiro é `2`. Padrão em `consultas.registradores.finalidade_padrao`.
      ⚠️ `tipo_login=corporativo` (a conta PJ) **apaga o saldo do `info-conta`** — some a consulta
      barata de crédito e só se descobre o fim ao tentar gastar.
      ⚠️ `matric/pedido` mede **155,3 s** > timeout 120 s do provider → `timeout_por_slug` próprio.
      ⚠️ **Idempotência é bug de dinheiro:** retry cego protocola 2× e paga emolumento 2×;
      reconciliar contra `matric/lista` antes de criar pedido novo.
- [x] ✅ **Fila de crédito ENTREGUE (2026-08-10, 9 testes):** `provedor_pedidos_represados` +
      `SaldoProvedorDetector` + `FilaCreditoService` + executor por provedor + avisos ao admin e ao
      cliente + `/app/admin/fila-credito` com botão que despacha `ProcessarFilaCreditoJob`.
      Genérica por provedor desde o início — InfoSimples reusa sem tocar na fila.
- [ ] `registradores/certid/pedido` + `certid/download` — certidão digital / ônus reais.
- [x] ✅ **Cobertura geográfica RESOLVIDA (2026-07-31, R$ 0):** é **NACIONAL**. O portal se apresenta
      como RI Digital do ONR, cobrindo "todos os Cartórios de Registros de Imóveis do Brasil", e
      `registradores.org.br` serve o certificado de `onr.org.br`. O rótulo "ARISP" da InfoSimples
      está defasado — a ARISP era a origem paulista, e o ONR a sucedeu por força da Lei 13.465.
- [x] ✅ **Habilitação InfoSimples NÃO é necessária (2026-08-07, R$ 0):** nenhum dos 8 slugs de
      `registradores/` está marcado 🔒 no catálogo, e o `608` de `info-conta` prova que a chamada
      chega à origem — falta de acesso pararia antes, em `603`.

### F7 — Imóvel urbano da Prefeitura de SP (bloqueada: habilitação + login)

Contrato **já levantado** em [`fontes.md`](fontes.md) § "Imóvel em São Paulo", com as armadilhas
mapeadas. Falta habilitação da conta InfoSimples (603) e credencial de login da Prefeitura.

- [ ] `pref/sp/sao-paulo/dados-imovel` — ficha cadastral. **`contribuintes[].cpf` é PII**: exige
      finalidade e retenção definidas antes de persistir, e mascaramento em log.
- [ ] `pref/sp/sao-paulo/iptu` — é **certidão**, não ficha: `FonteCertidaoInfoSimples`, alimenta
      `certidoes` e os alertas de vencimento.
- [ ] `pref/sp/sao-paulo/debitos-iptu`.
- [ ] `pref/sp/sao-paulo/iptu2via` — emite instrumento de pagamento (código de barras + PIX);
      tratar como documento, não como consulta.

Armadilha que vale repetir: **o SQL do imóvel é um identificador de 11 dígitos com três nomes de
parâmetro** (`cadastro_imovel`, `sql`, `numero_contribuinte`), e `normalizado_sql` vem invertido
entre endpoints — normalizar do lado do OficialData, nunca usar como identidade.

## Fora de escopo (decisão, não esquecimento)

Não implementar sem cliente pagante que peça a UF nominalmente:

- TJs dos outros 25 estados, um por um.
- TRT1–24 individuais (o CEAT já resolve por UF/município) e as variantes `ceat-digital`.
- MPT por UF — a `mpt/cnf/unificada` já cobre PRT1–24.
- As cerca de 80 prefeituras `pref/{uf}/{cidade}/cnd` fora do mapa atual.
- `sefaz/{uf}/*` — a unificada `sefaz/certidao-debitos` já resolve.
- DETRAN, veículos, concessionárias de energia/saneamento.

## Rito por fonte

Vale integralmente o de [`README.md`](README.md) § "Plugar uma fonte nova" — classe, registro no
`FonteRegistry`, `config/consultas.php`, `config/advocacia.php`, presenter se necessário, testes,
gate. Nada aqui o dispensa. Dois pontos que esta expansão estressa mais que as anteriores:

- **Contrato antes da classe.** `slug`, parâmetro com a grafia exata, chaves de `data[0]` no `200`,
  comportamento em 611/612, `header.billable`, `header.price`, e se o comprovante é PDF ou HTML.
  Sem isso a fonte não sai de `pronta() = false`. Origem do contrato, nesta ordem: doc pública →
  página do painel colada em `docs/infosimples/` → smoke autorizado. **606, 607, 608 e 620 são
  billable**: descobrir parâmetro na tentativa custa R$ 0,20–0,26 por erro.
- **`aceitaPessoa()` fixo.** Fonte nova declara `['PF','PJ']` (ou o que o smoke cobriu).
  `tiposPessoaComPfValidado()` é o gate de ramo-PF de fonte PJ pré-existente — confundir os dois faz
  a fonte sumir do catálogo.

## Frontend: os 4 registros que uma fonte nova precisa (regra dura)

Aprendido caro no **lote 275 (2026-07-30)**: 10 fontes foram escritas, registradas, precificadas,
gated corretamente, cobertas por 662 testes — e **não apareciam na tela**. CEPIM, leniência e CEAF
ficaram mais de um dia à venda cobrando e guardando o dado sem entregá-lo. A suíte era verde porque
testava normalizador, gate, preço, params e estorno; nada testava o caminho até o pixel.

Fonte nova só está entregue quando existe nos **quatro** registros do `ResultadoDetalhePresenter`:

| # | Registro | O que quebra sem ele |
|---|---|---|
| 1 | `ORDEM` | O card **não renderiza**. O loop percorre só essa constante e descarta chave desconhecida em silêncio. |
| 2 | arm do `match` em `blocos()` | O card sai, mas pelo builder errado. As 5 fontes de lista caíam em `blocoCertidao` (default), que renderiza badge + situação e **descarta `registros`** — card sem os apontamentos pagos. |
| 3 | `SIGLAS` (veredito) ou `SIGLAS_DADOS` (dado) | A coluna CERTIDÕES da linha mostra `—`. A linha nega a consulta que o card mostra. |
| 4 | bucket `dados` do `analiseLote()` | A "Análise da Consulta" fica **vazia** e o texto diz "N sem fontes de regularidade" para quem acabou de pagar. |

Guards que agora quebram a suíte se o passo 1 ou 2 for esquecido:
`tests/Unit/Advocacia/TodaFonteRenderizavelTest.php` (o `FonteRegistry` é a autoridade sobre a
`ORDEM`) e `tests/Feature/Consultas/FontesNovasRenderizamCardTest.php` (o payload atravessa
`normalizar()` → banco → `blocos()` e o dado específico tem de aparecer no card).

**Fonte de DADO ≠ fonte de veredito.** JUCESP, ANVISA, AVCB, CCM e situação fiscal entregam
cadastro, não regularidade:

- chip **neutro** (`#0f766e` + `ℹ`), nunca verde — verde afirmaria uma regularidade que uma ficha
  societária não atesta;
- bucket próprio `dados` no rollup por CNPJ e coluna própria ("Consultada") na tabela por fonte;
- `INDISPONIVEL` **não** conta como consultada (gate de saúde da origem: não rodou, não cobrou);
- `NAO_ENCONTRADO` **conta** — a ausência de cadastro é o achado, e foi cobrada.

**Payload aninhado precisa de formatador próprio.** `textoRegistro()` serializa mapa como
`"cpf: ...; nome: ...; assina: Sim"`. Saiu em produção no dado mais caro do card (quadro societário
da JUCESP). Regras que ficaram: mapa (`documentos`) vira **itens rotulados**, não lista de valores
soltos; endereço passa por `endereco()`; a moeda `"$"` da JUCESP é **real**, não dólar.

## Testes

- `tests/Unit/Advocacia/` — normalização por fonte: lista cheia, lista vazia, 611 e 612. Sem
  chamada externa.
- **Renderização** — `TodaFonteRenderizavelTest` + `FontesNovasRenderizamCardTest` (acima). Fonte
  nova invisível quebra a suíte.
- **Olhar a tela.** Antes de dizer "entregue", buscar a página pelo nginx+FPM com sessão real e
  renderizar o HTML no chromium headless. As três camadas do lote 275 só apareceram assim; as duas
  primeiras eu tinha "provado" por inspeção de código, e a terceira foi a screenshot que denunciou.
- `tests/Feature/Advocacia/` — só quando a fase tocar controller (F4 toca: input novo).
- Gate: teste que prova que fonte fora de `fontes_publicas_liberadas` não aparece no catálogo e não
  gera débito.
- Rodar no container de teste, que é quem tem as devDependencies:
  ```bash
  docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Advocacia tests/Feature/Advocacia'
  docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint <arquivos>'
  ```

## Decisões em aberto

1. **CNC consolidada × fontes individuais** (F2) — canibalização de R$ 2,00 por lote contra vender
   três chamadas onde a origem oferece uma. Precisa do Felipe.
2. ~~**Teto de registros no TJSP** (F1)~~ — **RESOLVIDO pelo smoke (2026-07-28)**: o TJSP pagina de
   verdade (25/página). Vale a política de página 1 + `tem_mais_paginas`; o teto da trait fica
   inerte. O que sobrou é decisão de produto: expor paginação sob demanda (R$ 0,20 por página).
3. **Retenção da ficha de imóvel** (F7) — `dados-imovel` expõe CPF do proprietário; falta definir
   finalidade e prazo, nos moldes do que `advocacia.sensivel` já faz para dado criminal.
4. **Cobertura do ARISP** (F6) — paulista ou nacional; depende da página do painel.
5. **Ordem entre F2 e F3** — F2 cobre mais território, F3 vende melhor para o escritório paulista.

## Log

- 2026-08-07 — **F6 DESBLOQUEADA: "conta de sistema vedada" estava errado, e o modelo virou
  INTERMEDIAÇÃO.** Releitura dos termos do RI Digital (R$ 0, zero chamada) mostrou que as duas
  cláusulas restritivas são **escopadas em outros serviços**: a proibição de revenda é do
  **relatório de validação do CNM** (Seção XIV) e a de robôs é do **"Validar Certidão"** (Seção XV).
  Nenhuma alcança `matric/pedido` nem `certid/pedido`. A cláusula de credencial *"pessoal,
  intransferível e exclusivo do Usuário titular"* proíbe **compartilhar** login, não proíbe o
  titular pedir em nome de terceiro — que é o modelo despachante, e certidão de imóvel é **pública**
  (Lei 6.015/73 art. 16-17: qualquer um pede, sem provar interesse). **Decisão do sócio:** OficialData
  compra com conta PJ própria e revende. Três efeitos de desenho: (1) a **custódia de credencial por
  usuário sai do escopo** — era a trilha D, e com ela some a fricção de onboarding; (2) o emolumento
  **passa a transitar pelo nosso saldo**, exigindo ledger, cobrança antes de protocolar e tratamento
  de não-estornável (ato praticado não devolve emolumento); (3) 🔴 **fiscal:** emolumento é
  **repasse/reembolso**, só a taxa de serviço é receita — faturar o cheio como receita põe
  ISS+PIS/COFINS+IRPJ sobre dinheiro de terceiro e come a margem. Confirmado junto, de graça:
  cadastro **PJ existe** (CNPJ + CPF/nome do representante legal), pagamento por cartão/PIX/boleto
  com **créditos pré-pagos** (o float que o modelo precisa), e habilitação InfoSimples **não é
  necessária** (nenhum dos 8 slugs marcado 🔒; o `608` de `info-conta` prova que a chamada chega à
  origem — falta de acesso pararia em `603`). Prioridade declarada: altíssima. Pendências, todas
  dependentes da conta criada: preço exibido antes de confirmar? tabela de emolumento por UF?
  ⚠️ leitura de termos por fetch, não parecer jurídico — advogado antes de escalar volume.
- 2026-07-31 — **Certidões de 2 etapas DESLIGADAS e o buraco do estorno fechado (Fase 1).** A pedido
  do dono, as 5 fontes de 2 etapas saíram do catálogo (vitrine 61 → 60). Motivo: `falhar()` só
  mudava o estado — a etapa 1 cobra no fechamento do lote (devolve `sucesso`, "em andamento") e, se o
  tribunal nunca emitisse, o cliente ficava **sem a certidão e sem o dinheiro**. Não era hipótese:
  o pedido 2 do lote 267 morreu hoje às 09:10 depois de queimar 6 conferências pagas.
  **Achado no caminho:** o `certidao_tjms` **ignorava o gate** — `FonteCertidaoInfoSimples` não chama
  `validadaParaPublico()`, então bastava o token do provedor para vender, mesmo fora de
  `fontes_publicas_liberadas`. Só apareceu porque as outras 4 foram desligadas e ele sobrou. Fonte de
  2 etapas fora do gate é pior que fonte comum: cobra na etapa 1 e falha dias depois.
  **Estorno implementado no `falhar()`**, que é o ponto por onde TODO caminho de morte passa
  (inclusive o teto de conferências). Idempotente pela própria trilha
  (`source_type`+`source_id`+`type` em `saldo_transacoes`), **sem coluna nova** — o sweep roda
  everyMinute e dois passes não podem pagar duas vezes. Não estorna pedido sem lote: sem lote não
  houve cobrança. Valor = `CatalogoFontesAvulsas::precoDe()`, não número fixo. 5 testes.
  **A tese que ficou:** exceção não é o problema — o problema era o pior caso doer no cliente. Com o
  estorno, origem fora do ar, tribunal que não emite e mensagem que muda de texto passam todos a
  terminar em "espera e recebe de volta".
  📌 **Pendente de decisão do dono:** 3 pedidos já falharam sem estorno (#1 lote 266, #2 lote 267,
  #5 lote 270), **R$ 5,00 no total**, todos em contas internas. O backfill é manual e não foi feito.
- 2026-07-31 (12:40, sexta, HORÁRIO COMERCIAL) — **A hipótese do "origem dorme de madrugada" está
  DESCARTADA, e ela era premissa de duas frentes.** O `consulta:probe-dados-imovel` deu o **4º `609`
  seguido** (R$ 0) e a etapa 2 do TJSP deu `609` no mesmo horário. Nenhuma das duas é questão de
  hora — as origens não respondem.
  **F7:** insistir no probe não responde mais a F0 nº1. Sobraram dois caminhos, nenhum de código e
  ambos R$ 0: colar a página do painel InfoSimples do `pref/sp/sao-paulo/dados-imovel` (pode
  declarar exigência de titularidade) ou perguntar ao suporte se a credencial precisa ser do
  proprietário. A instrução antiga "refazer em horário comercial" foi CUMPRIDA e não resolveu —
  corrigida no docblock do comando.
  **F5:** a etapa 2 do TJSP acumula `609`, `605`, `609` — três tentativas, zero resposta, R$ 0. O
  `mapearObter()` de lá segue sem sucesso observado.
- 2026-07-31 — **Etapa 2 exercitada de novo: o fix do `620` se confirmou vivo e o TJSP entrou em
  `timeout_por_slug`.** TJSC devolveu o MESMO `620` "em processamento" (R$ 0,20) ~1h depois do
  pedido — coerente com o SLA de 5 dias úteis, e agora tratado como conferência, não como falha.
  **TJSP devolveu `605` (timeout, NÃO billable, R$ 0)**: o `obter-cert-1grau` estoura o timeout
  default, enquanto a etapa 1 do mesmo tribunal responde normal — é o download que é lento. Entrou
  em `timeout_por_slug` (300s) e em `fontes_lentas`, no mesmo padrão do `cenprot-sp/protestos`.
  `605` não cobra, mas queima uma conferência do backoff sem entregar nada.
  ⚠️ **A etapa 2 do TJSP segue SEM sucesso observado** — `mapearObter()` de lá continua escrito
  contra o contrato, não contra resposta real. É o último item aberto antes de ligar o gate.
- 2026-07-31 — **Trilha de e-mail: allowlist de remetentes corrigida com remetentes MEDIDOS.** Os
  avisos dos dois pedidos chegaram na caixa de sistema (`eproc@tjsp.jus.br` 04:02, `no-reply@
  tjsc.jus.br` 04:03) e **caíam em quarentena por `remetente_nao_permitido`** — o `.env` não trazia
  `CERTIDOES_INBOX_REMETENTES`, então valia o default (CJF + TRF1-6). Isso também respondeu a dúvida
  do dono: **o param `email` FUNCIONA** — o tribunal manda para o endereço que a gente informa, não
  para o e-mail da conta GOV.BR (o Gmail dele recebeu foi o pedido MANUAL que ele mesmo preencheu,
  outro número). Agora a allowlist tem `tjsp/tjsc/tjrj/tjms.jus.br`; TJSP e TJSC por MEDIÇÃO, os
  outros dois por pendência registrada. **Achado extra:** `esaj@tjms.jus.br` e `saj-envio@tjms.jus.br`
  já vinham sendo descartados desde 28/07, um deles com assunto "Entrega de Certidão" — sem perda de
  cliente (não havia `CertidaoPedido` para eles, eram smokes), mas o TJMS é fonte NO AR e a próxima
  entrega real seria jogada fora. Depois do fix os dois e-mails passam a `sem_match`, que é o
  correto: o smoke não persiste pedido, então não há o que casar.
- 2026-07-31 — **F5: autorização feita, etapa 1 `200` NAS DUAS, e a etapa 2 achou o bug que valia a
  fase.** Depois de o Felipe autorizar os dois portais no GOV.BR, a etapa 1 passou: TJSP pedido
  **2134909**, TJSC pedido **7244736** (R$ 0,26 cada). **Os 3 suspeitos de `607` estavam certos:**
  `municipio` em CAIXA ALTA, `uf` em sigla (o portal traduz para o nome do estado sozinho) e
  `pais='Brasil'`. Nada a ajustar.
  🔴 **A etapa 2 do TJSC devolveu `620` billable (R$ 0,20) com "O seu pedido está em processamento.
  Aguarde o prazo informado"** — ou seja, "ainda não ficou pronto" vem como ERRO, não como `200` de
  campos vazios. Nenhuma das duas classes sobrescrevia `etapa2AindaProcessando()` (default `false`),
  então o `CertidaoPedidoService` marcaria **FALHA TERMINAL** no primeiro poll: o cliente pagaria o
  pedido e nunca receberia a certidão que o tribunal emite dias depois. Corrigido nas duas, com match
  pela MENSAGEM (todo `620` como "aguarde" faria o pedido pollar até o teto contra erro real) e 3
  testes de regressão. No TJSP é PRECAUÇÃO, não observação — a etapa 2 de lá deu `609` (origem fora,
  04:05) e segue não exercitada.
  Corrigido junto um defeito próprio: a `TjscPedidoCertidaoFonte` nasceu exigindo RG + órgão
  expedidor + mãe + nascimento para PF, campos que **não têm o ✅ de obrigatório** no contrato — a
  tela real do eSAJ tem "Declaro não conhecer…" para cada um. Como está, a fonte sumiria para quase
  todo CPF. Suíte verde (1.222 testes / 5.520 asserções).
- 2026-07-31 — **Smoke da F5 (R$ 0,52): params CERTOS, bloqueio é autorização manual no GOV.BR.** As
  duas fontes devolveram `620` billable com a URL do portal no `errors[]` — **nenhum `606`/`607`**,
  então `pais` (TJSP) e `tipo`/`instancia`/`finalidade_certidao` (TJSC), que eram os suspeitos,
  estão corretos. Falta o titular do login entrar uma vez em
  `certidoes.tjsp.jus.br/pedidoCertidao` e `certidoes.tjsc.jus.br/pedidoCertidao` e autorizar —
  mesmo rito de MTE e PGE-SP. Ganho lateral: o caminho de erro foi validado em PRODUÇÃO, as duas
  classes classificaram como `AUTORIZACAO_PENDENTE` e extraíram a URL. **A etapa 2 segue não
  exercitada** nas duas. Alvo do smoke: o CNPJ da empresa própria do dono da conta — a etapa 1
  protocola pedido REAL no tribunal, então não se testa com CNPJ de terceiro.
- 2026-07-31 — **F6: termos do portal lidos (R$ 0) e CONTA DE SISTEMA ESTÁ VEDADA.** Dois achados.
  (1) **Cobertura resolvida: é NACIONAL** — `registradores.org.br` serve certificado de `onr.org.br`,
  o produto é o **RI Digital do ONR** e cobre "todos os Cartórios de Registros de Imóveis do Brasil".
  O rótulo "ARISP" da InfoSimples está defasado. (2) Os termos dizem que login e senha são **"de uso
  pessoal, intransferível e exclusivo do Usuário"** e que ele é **"o único e exclusivo responsável
  por todas as ações"** — o modelo de uma conta nossa atendendo todos os clientes contraria isso
  diretamente. Vale o mesmo desenho do A1: conta de DEV para construir a integração, conta do
  próprio usuário em produção. Terceiro achado, que muda precificação: **o ONR não cobra nada** — o
  que se paga são emolumentos do cartório, na conta do usuário. O documento **não passa pelo nosso
  saldo**, ao contrário de todas as outras fontes; aqui se cobra orquestração, não o documento.
- 2026-07-31 — **F5 destravada por decisão e TJSP entregue em código, zero chamada paga.** A decisão
  do dono: credencial de SISTEMA do `.env` na fase de validação; **certificado A1 do próprio usuário
  antes da liberação pública**. Isso vale para as origens **GOV.BR** — e **não** destrava a F6, cujo
  portal (Registradores) não é GOV.BR, provado por `608`. `TjspPedidoCertidaoFonte` (PF+PJ, R$ 2,00,
  gated, 12 testes) estende `FonteGovBrInfoSimples` e implementa `FonteDuasEtapas`. O que o contrato
  mudou no desenho: **a etapa 2 não leva credencial**; **`nada_consta = false` é Positiva, não "ainda
  não saiu"** (condicionar a prontidão a `true` deixaria o resultado positivo em polling até o teto);
  e a fonte **não é gated por UF**, porque pergunta por processo em SP, não por comarca de sede.
  `finalidade` e **`pais`** seguem NÃO confirmados e saem por env — `607` é billable. O **TJSC** veio
  junto (`TjscPedidoCertidaoFonte`, 12 testes), fechando o CÓDIGO da F5: SLA de 5 dias úteis, PF
  contra documento de identidade (RG + órgão + mãe + nascimento, como a `antecedentes_sp`) e uma
  divergência deliberada do TJRJ — `conseguiu_emitir_certidao_negativa: false` com campos vazios é
  `INDETERMINADO`, não `Positiva`, porque falha de emissão do tribunal não pode virar acusação.
  Suíte verde (1.219 testes / 5.512 asserções); `config:cache` + `route:cache` nos três containers;
  gate conferido dentro do container (as duas `pronta = false`, fora do catálogo vendável).
- 2026-07-31 — **Card da `jucesp_completa` e da `sivisa_sp` olhado pela primeira vez: 5 defeitos,
  custo R$ 0.** As duas venderam um dia inteiro sem ninguém ver o card. Nenhum teste pegaria — o
  dado estava certo no banco e errado na tela: histórico de atos na ordem da origem (2015, 2019,
  2013) contradizendo o próprio campo `Último ato`; tipo do ato em slug cru; **participação do sócio
  no evento descartada** (a linha dizia quem saiu, não quanto tinha — que é metade do motivo de
  comprar a ficha completa); CNPJ em 14 dígitos crus na SIVISA ao lado da JUCESP formatada no mesmo
  lote; e `Razão social`/`Nome fantasia` como 6º/7º campos, porque rótulo novo era acrescentado no
  FIM da lista do `blocoFonteDados` — o nome da empresa vinha depois de situação, licença e
  atividade. Ordenação e máscara foram para a EXIBIÇÃO, não para o normalizador: conserta também os
  resultados já persistidos. 6 testes novos; suíte verde (1.195 testes / 5.373 asserções).
  **Rito que se confirma: harness de render (payload do smoke → `normalizar()` → `blocos()` → blade
  → chromium) acha o que a suíte não vê, e não custa chamada externa nem escreve no banco.**
- 2026-07-31 — **3ª rodada do `consulta:probe-dados-imovel`: `609` de novo, R$ 0** (01:50 SP, mesma
  janela de madrugada das duas anteriores). A F0 nº1 do vertical imobiliária segue **sem resposta** —
  e o informativo continua sendo o que NÃO veio: sem `603` e sem `608`. Refazer em horário comercial;
  `609` não é billable, então o reteste é grátis.
- 2026-07-30 — **`jucesp_completa` e `sivisa_sp` NO AR, as duas a R$ 1,00.** Gate ligado no `.env`
  (inode 385209 preservado), `config:cache` nos três containers, worker e scheduler reiniciados,
  catálogo conferido dentro do container. Vitrine: **57 fontes vendendo** (78 na tela: 18 em
  manutenção, 3 indisponíveis na origem).
- 2026-07-30 — **Smokes das duas fontes novas: `200` nas duas, e cada uma desmentiu o painel num
  ponto.** JUCESP completa (R$ 0,26/chamada): `campos_extraidos.nome` **não é sempre pessoa** — em
  evento de endereço ele traz o ENDEREÇO e em evento de razão social traz o NOME EMPRESARIAL, o que
  fazia o histórico anunciar um sócio chamado "Rodovia SP 613"; e `empresa.tipo` veio literalmente
  `"TIPO"` (rótulo da coluna vazando). SIVISA (R$ 0,20): `licenca_sanitaria` traz o **número** da
  licença, não a atividade, e a situação real foi `DOCUMENTOS PROTOCOLADOS` **sem vencimento** — a
  regra de não afirmar vigência sem data se provou no primeiro uso. **Grafia do município resolvida:
  município puro funciona.** Custo do dia nas duas: R$ 0,72, sendo **R$ 0,26 desperdiçados por rodar o
  smoke da JUCESP duas vezes** (saída não salva em arquivo). 3 testes de regressão novos; suíte verde
  (824 testes / 4.006 asserções).
- 2026-07-30 — **3 contratos colados fecham a F3 no que dependia de doc: 2 classes novas e 1 recusa.**
  `junta-comercial/sp/completa` (`JucespCompletaFonte`, R$ 1,00, 9 testes) traz o **histórico de atos**
  da Junta — quem era sócio e **em que data saiu**, que é o dado que separa fraude à execução de saída
  regular, e que nenhuma outra fonte datava. O `cutis` aparece em TRÊS lugares nela (sócios,
  procuradores e dentro de cada evento de arquivamento), então a allowlist LGPD subiu para
  `JucespFonteBase` — uma segunda cópia era o caminho mais curto para vazar o campo na fonte nova.
  `sivisa/sp` (`SivisaSpFonte`, R$ 1,00, 9 testes) inverteu a premissa da fase: não é o irmão menor da
  ANVISA, é a licença que **mais** aparece (todo restaurante, mercado, farmácia e clínica precisa) e a
  origem está de pé — com `municipio` obrigatório e grafia por env, porque `611`/`612` cobram.
  ⛔ `junta-comercial/sp/nire` **não é plugável**: não aceita CPF/CNPJ, é busca por atributo (razão
  social, capital, endereço) e pertence à UX da F4. Grupo novo na tela, `societaria_licencas`: com as
  duas, o grupo fiscal chegava a 16 fontes misturando certidão de débito com licença de funcionamento.
  Suíte verde (821 testes / 3.992 asserções). Ambas gated, esperando smoke.
- 2026-07-30 — **`nire_socio` decidida por medição: não é vendável (R$ 0,26, 5º zero).** O teste usou
  insumo já pago — a ficha COMPLETA da Usina Conquista do Pontal traz os 3 sócios com CPF — e buscou o
  sócio-administrador que assina. A JUCESP devolveu "não encontrou nenhuma empresa correspondente"
  para uma pessoa que ela mesma documenta como sócia na ficha da mesma empresa. Cai a hipótese de
  "cobertura fina por falta de digitalização": o índice de busca por sócio não devolve nem o vínculo
  publicado na própria ficha. Falta só decidir a forma do enterro (sair do catálogo × ficar dormente).
- 2026-07-30 — **ANVISA retestada de graça: origem ainda fora** (3º smoke, `615` não billable,
  R$ 0). Gate fechado sem custo — o reteste é a rotina certa aqui, porque `615` nunca cobra.
- 2026-07-30 — **Smoke do TCE-SP: 2 chamadas (R$ 0,56), 2 bugs, e um deles na BASE de lista.** Alvo
  positivo de graça do acervo (`51.093.616/0001-95`, impedimento de licitar vigente). (1) **`tipo_certidao`
  é invertido em relação ao painel** — `1` é repasse, `2` é licitação; o default `1` perguntava a
  coisa errada e devolveria "Negativa" para empresa impedida. (2) **A chave do array também inverte**
  (o registro de licitação veio em `impedimentos_repasse`), então o veredito não pode depender do
  balde. (3) **`FonteListaInfoSimples` parava na primeira chave PRESENTE de `chavesLista()`** e a
  origem manda todas, enchendo uma: a chave vazia vencia e o apontamento era descartado. Agora vence a
  primeira **não-vazia**, com fallback para a presente quando todas vêm vazias — **afeta as 9 fontes
  multi-chave**. Suíte Advocacia + Consultas verde (800 testes / 3.918 asserções) + 3 regressões
  novas. **Gate LIGADO no mesmo dia** (`.env` com inode preservado, `config:cache` nos três
  containers, worker e scheduler reiniciados, `pronta = true` conferido no container): o
  `tce_sp_apenados` passou a vender a R$ 1,00 sobre custo real de R$ 0,28.
- 2026-07-30 — **Botão "Ver a ficha desta empresa" entregue** (R$ 0,50, opção (a)). A 2ª chamada da
  JUCESP virou ação explícita no card, no padrão da paginação sob demanda: serviço + job + controller
  + rotas + UI com seletor de NIRE. Estorno integral quando a origem não entrega — incluindo o `200`
  que devolve só a busca. Guards contra NIRE forjado, clique duplo e saldo curto. 11 testes.
- 2026-07-30 — **CENPROT-SP NO AR (PF+PJ).** Smoke fechou os dois caminhos por R$ 0,52: PJ `200` com 3
  protestos reais (R$ 30,6 mil, 2 cartórios) e PF `612` com a origem declarando **100% de abrangência
  em SP** — o que dá peso ao "nada consta". Nenhum `603`: o token tem acesso. Origem mais lenta que o
  painel indicava (>120s na PF), então entrou em `timeout_por_slug` (240s) e `fontes_lentas` para não
  virar `605` cobrado.
- 2026-07-30 — **Antecedentes SP: RG de outro estado é recusado (`607` billable).** O RG paulista (ou
  a CIN, que é nacional) é requisito de fato, não detalhe — registrado no card antes do clique. `fatal`
  é estornável, então o cliente não paga o erro; nós pagamos R$ 0,24. Gate segue DESLIGADO.
- 2026-07-30 — **AVCB dos Bombeiros e ficha da JUCESP NO AR; ANVISA barrada pela própria origem.**
  Smoke do AVCB: `200` a R$ 0,20, licença vigente, endereço vindo do cadastro grátis — a aposta de
  "funciona sem campo novo na tela" se confirmou em produção. ANVISA: 2× `615` não billable (site
  fora, e responde 403 até direto) — gate fechado, reteste grátis. Ficha da JUCESP liberada com o
  botão do NIRE. Vitrine 52 → **54 disponíveis**. Ajuste no `consulta:smoke-fonte`: o
  `--com-cadastro` não injetava o endereço e por isso não reproduzia produção.
- 2026-07-30 — **F3: CENPROT-SP em código** (`CenprotSpProtestosFonte`, gated, 10 testes). Não herda a
  restrição do `ieptb/protestos`: origens distintas, e esta está de pé enquanto o IEPTB segue pausado.
  Achado estrutural: **`cartorios` é mapa por UF**, então a base de lista contaria 1 registro por UF —
  achatado para 1 linha por cartório, veredito por `quantidade_titulos`. E
  `retornou_todos_os_protestos_do_site: false` é relação incompleta: a mensagem passa a dizer "pelo
  menos N", porque afirmar o número exato subcontaria dívida.
- 2026-07-30 — **JUCESP medida (3 smokes, R$ 0,78): 1 de 4 CNPJs entrega a ficha direto.** O bloqueio
  é a busca por CNPJ com 2+ resultados, não o aviso de "fase de cadastramento" — a Telefônica exibia o
  aviso e a chamada por NIRE entregou a ficha inteira. Logo a 2ª chamada resolve todos os casos, e a
  ficha completa custa R$ 0,52 em ~75% das vezes. Falta decidir como cobrar a 2ª etapa.
- 2026-07-29 — **F3: ficha da JUCESP em código** (`JucespFichaFonte`, gated, 10 testes). Responde a
  dúvida da fase: **a JUCESP exige login** (GOV.BR ou A1) — mas roda com a credencial de sistema, como
  o SIGEF, então não migra para a F6 — e o **smoke confirmou: credencial ACEITA, sem `620`, R$ 0,26**
  (o `0.00001` do painel era placeholder). Fonte de DADO (`status_consulta`), não certidão. Achado
  grande do smoke: **por CNPJ a origem faz BUSCA** (N entradas em `data`, única fonte assim) e
  **recusa emitir a ficha de empresa "com documentos em fase de cadastramento"** — aconteceu com a
  Telefônica Brasil, e nesse caso o veredito é INDETERMINADO, não SUCESSO. 🔴 **Achado de
  LGPD: o payload traz `cutis` (cor da pele) de cada sócio** — origem racial, art. 5º II, inútil na
  diligência. A classe persiste allowlist e descarta `cutis` e o `texto` bruto que o repetiria; 2
  testes seguram, um varrendo o bloco serializado. `Concerns\CredencialGovBr` extraída de
  `FonteGovBrInfoSimples` (aquela base é de certidão; esta fonte é de dado).
- 2026-07-29 — **F3: antecedentes SP em código** (`AntecedentesSpFonte`, sensível, gated, 11 testes),
  também só com a página do painel. **A premissa da fase estava errada:** não é cópia da federal — SP
  emite contra o DOCUMENTO DE IDENTIDADE (RG + dígito + expedição, ou expedição da CIN) e exige
  `genero`, nada disso derivável do CPF. Escopo real incluiu o primeiro `<select>` da ficha PF,
  validação no controller, repasse no alvo e no contexto de retry. RG **não** entra no perfil durável
  (minimização). `conseguiu_emitir_certidao_negativa: false` com campos vazios é falha de emissão, não
  "Positiva" — e a grafia do POSITIVO segue desconhecida até o smoke. Preflight de nascimento virou
  `Concerns\PreflightNascimento`, compartilhado com a federal.
- 2026-07-29 — **F3 aberta: TCE-SP apenados em código** (`TceSpApenadosFonte`, gated, 11 testes),
  escrita **só com a página do painel** — zero chamada paga. Dois achados que mudaram o desenho:
  `tipo_certidao` faz 1 chamada cobrir 1 tipo (licitação × repasse), então virou config em vez de
  fan-out; e `nada_consta` é boolean nativo, tratado como FLAG e não como veredito — `false` sem
  apontamento é `INDETERMINADO`. É o único slug do vertical com preço adicional (R$ 0,28 real).
  Suíte Advocacia + Consultas verde (598 testes / 3.041 asserções).
- 2026-07-29 — **F2 fechada: CEPIM, leniência e CEAF NO AR.** Smoke pago (3 chamadas, R$ 0,72 — o
  `600` do CEAF não foi cobrado): leniência `200` na Novonor (caminho positivo), CEPIM e CEAF `612`
  billable com comprovante. O `200` derrubou a suposição de que `data[0]` fosse envelope: é o
  próprio registro, e `sancoes` é lista de escalares com só a etiqueta do tipo — daí a trait
  `Concerns\SancaoPortalTransparencia` (merge do contexto no registro, só em veredito positivo) e 3
  rótulos novos no presenter, sem os quais o dado ficaria persistido e invisível. `<title>` do
  comprovante do `200` prova que o portal indexa por documento, então o `612` das outras duas é
  ausência real — não o risco que fez reverter o `trf2_processos`. Gate ligado no `.env` (inode
  preservado), `config:cache` + `route:cache` nos três containers, worker e scheduler reiniciados;
  vitrine 48 → 51 disponíveis. Dívida anotada: o comprovante do `612` desta família é a página de
  busca (resultado é AJAX) e a evidência sintética não dispara porque a origem manda URL.
- 2026-07-29 — **falso "nada consta" corrigido nas 14 fontes de lista.** `200` sem a relação de
  registros e sem nenhum campo de sinal da origem passa a ser `INDETERMINADO` em vez de `Negativa`.
  `FonteListaInfoSimples::relacaoAusente()` + `chavesSinalRelacao()`; guard explícito nos 13
  `mapearSucesso()` próprios (PGFN, OFAC, ONU, ICIJ, CVM, MP-SP, INPI, IBAMA autuações, CNJ SEEU,
  PGE-SP, CADIN SP, dívida ativa SP, TJSP) e sinal declarado em `ProtestosFonte`. 34 testes de
  regressão cobrindo as 14; suíte Advocacia + Consultas verde (584 testes / 2.985 asserções).
  Regra canônica em [`README.md`](README.md).
- 2026-07-29 — **F2: as 3 fontes do Portal da Transparência entregues em código** (`CepimFonte`,
  `LenienciaFonte`, `CeafFonte`), registradas no `FonteRegistry`, com `config/consultas.php` +
  `config/advocacia.php` e 17 testes de unidade. Suíte do vertical verde (361 testes / 2.226
  asserções). Todas gated — falta smoke. Nenhuma chamada paga foi feita. Descoberto no caminho que
  **a F2 não fecha por código**: `inpi/marcas`, `inpi/patentes` e as 2 de `cnj/serventias` não
  partem de documento e pertencem à UX da F4. Registrado também o risco latente da base de lista
  (chave ausente lida como "nada consta").
- 2026-07-29 — **F2 aberta: as duas CGU CNC no ar.** `cgu/cnc-tipo1` (PF+PJ) e `cgu/cnc-tipo2`
  (PF-only por contrato) a R$ 2,00, com base comum `CguCncFonteBase`. 5 smokes pagos (R$ 1,20):
  todos `200` a R$ 0,24, PDF, validade 30 dias. Decisão comercial fechada na opção (a) — certidão
  premium, listas individuais mantidas. Descoberto no caminho que **certidão consolidada não é
  fonte de lista**: o `certidao_tcu` contava as 4 bases verificadas como apontamentos e devolvia
  **Positiva em toda consulta** (fonte paga e LIGADA). Corrigido com a trait `BasesConsultadas`
  (3 estados) + backfill dos 2 resultados do acervo.
- 2026-07-29 — **F1 fechada com paginação sob demanda** (R$ 0,50/página, validada com dinheiro real
  em produção) e **PF provada no lote 271**.
- 2026-07-29 — **saúde da origem virou gate.** Snapshot do painel cruzado com o que está no ar:
  `certidao_tjrj` pausada (era vendável a R$ 2,00 com a origem fora), 5 TRTs indisponíveis (7 UFs),
  7 municípios com slug REMOVIDO do catálogo tirados do mapa de CND (devolviam `602` fatal) e 6
  bloqueados por pausa, timeout de 300s para `ibama/autuacoes` (média real 212,9s estourava os
  120s do default).
- 2026-07-28 — **F1 no ar para PJ.** Gate ligado no `.env` (inode preservado), `config:cache` em
  app/worker/scheduler e restart dos dois processos longos; as duas fontes aparecem ATIVAS a
  R$ 1,00. PF ficou de fora: o smoke com o CPF de teste deu `612` (nada consta) — 7ª chamada paga,
  total R$ 1,40.
- 2026-07-28 — **F1 entregue em código**: `TjspPrimeiroGrauFonte`, `TjspSegundoGrauFonte` e a base
  comum `TjspProcessosFonteBase`, com 8 testes de unidade e a suíte do vertical verde. Cinco smokes
  pagos (6 chamadas, R$ 1,20) confirmaram `200` com relação preenchida nos dois endpoints, `header.price`
  R$ 0,20 e comprovante `.html`. Ambas nascem gated; falta apenas a decisão de ligar o gate para
  PJ. O comando `consulta:smoke-fonte` passou a imprimir as chaves/amostra dos itens de cada lista
  do `data[0]` — foi a ausência disso que fez a lista escalar do 2º grau passar despercebida.
- 2026-07-28 — spec criada a partir da varredura de `docs/infosimples/README.md` e do
  dump oficial, cruzada com as 55 classes já existentes em `Fontes/Advocacia/`. Consolida as linhas
  de backlog "Expansão das consultas avulsas" (verticais SP) e "Consulta processual — TJSP".
  Nenhuma chamada paga foi feita para produzi-la.
- 2026-07-30 — **F4 fechada em código e os 3 bugs de tela do lote 275.** Entraram `cenprot-sp/protestos`
  (mapa de cartórios por UF), `anvisa/empresas` (AFE), `pm/sp/licenca-bombeiros` (AVCB por ENDEREÇO,
  alimentado pelo cadastro grátis do lote) e o botão de 2ª chamada da ficha JUCESP por NIRE.
  Descoberto e corrigido no caminho que **fonte nova precisa de 4 registros no presenter** (ver seção
  "Frontend") — 10 fontes estavam invisíveis, 3 delas vendendo. Junto veio o acabamento da tela do
  lote: `Produto` removido do resumo operacional (na consulta à la carte não existe produto — exibia
  "Sem plano / Grátis" em lote pago), `Cliente` promovido para a 2ª coluna com nome truncado + link
  para a ficha e **derivado dos alvos** (`consulta_lotes.cliente_id` é null na à la carte; o vínculo
  vem de `consulta_resultados.cliente_id` ou do `participante.cliente_id`), `Participantes` virou
  `Documentos consultados` (o alvo pode ser CPF), badge de status suprimido em lote finalizado e
  `Relacionamento & Movimentação Fiscal` virou `<details>` **fechado** com hint de totais — o painel
  empurrava o card da fonte paga para fora da tela.
