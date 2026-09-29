---
status: concluido
atualizado: 2026-09-28
owner: OficialData
tags: [verticais, advocacia]
---

# Vertical Advocacia — como funciona

Documentação **operacional** do vertical advocacia: como a consulta à la carte funciona, como as
fontes são plugadas, ligadas e desligadas, e o que quebra quando se erra.

**Não é roadmap.** O que ainda não existe vive em [`../../backlog.md`](../../backlog.md).

- [`certidoes.md`](certidoes.md) — certidões: registro canônico, validade, alertas e as duas
  trilhas assíncronas (polling e e-mail).
- [`fontes.md`](fontes.md) — inventário vivo das fontes + os contratos por fonte que custam
  dinheiro quando errados.
- [`expansao-endpoints-sp-brasil.md`](expansao-endpoints-sp-brasil.md) — **spec de implementação**
  das próximas fontes (F1 TJSP processual → F7 imóvel urbano SP), ordenada por cobertura ÷ bloqueio.
  É a exceção ao "não é roadmap" acima: plano de fases, com o que está bloqueado por terceiro.

## Documentos neste diretório

> Índice revisado em 2026-08-15 contra o código. Os cinco handoffs de certidão e matrícula
> foram apagados em 2026-08-21 depois de concluídos — o estado vivo está em `certidoes.md`,
> `fontes.md` e nas memories do projeto.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md) | **NO AR desde 2026-08-30, e 100% NOSSA desde 2026-09-12.** 🟢 Protocolo E conferência saem pelo SAJ lido por nós — PJ e **PF** —, com ~R$ 0,01 de captcha no pedido e **R$ 0,00** por conferência (a revenda cobrava R$ 0,24 + R$ 0,20). O TJMS foi liberado e vende pela primeira vez, pelo mesmo SAJ. As 5 certidões de distribuição do TJSP (falências · inventários · cível · criminal · execução penal) por uma família de endpoints que **não exige GOV.BR** e cuja etapa 2 funciona — as 5 protocoladas e baixadas na primeira conferência, com o PDF de cada uma conferido contra o modelo pedido. ⚠️ **A `certidao_tjsp` VOLTOU à vitrine em 2026-09-10** — esta
linha dizia que ela tinha saído, e isso deixou de valer: as duas famílias vendem lado a lado porque
respondem por acervos diferentes (SAJ × eproc), e o tribunal manda somar. O smoke (~R$ 2,92) desmentiu 3 declarações do painel sobre params de PF e expôs um bug nosso que fazia toda fonte de 2 etapas de pessoa física falhar depois de paga |
| ⏳ `pendente` | [`certidoes-distribuicao-nacional.md`](certidoes-distribuicao-nacional.md) | **Cobertura das 27 UFs** — demanda Brasil Salomão. Levantamento de 2026-09-14 com evidência datada por afirmação, as 6 famílias de origem, o nível B (veredito sem documento) e a ordem de construção pelas praças do cliente (RJ → DF → BA) |
| ✅ `concluido` | [`certidoes-distribuicao-tjal.md`](certidoes-distribuicao-tjal.md) | **AL vendendo desde 2026-09-12** — as 3 primeiras certidões que nascem sem revenda a substituir (cível, criminal, falência), sobre a base e-SAJ que já estava de pé. 3 PDFs reais com fé pública no mesmo dia, e as 4 grafias do TJAL que silenciavam campos do parser |
| ⏳ `em-andamento` | [`certidoes-distribuicao-tjms.md`](certidoes-distribuicao-tjms.md) | **Só o cível (modelo 91) vende** — revenda + caminho próprio, entregue ponta a ponta em 2026-09-11. Os outros 4 modelos (criminal, falências, crime militar, inventários) foram medidos por GET grátis em 2026-09-22 mas nunca protocolados; achado que o inventário do TJMS aceita CNPJ, ao contrário do gêmeo PF-only do TJSP |
| ⏳ `pendente` | [`certidoes-distribuicao-tjpr.md`](certidoes-distribuicao-tjpr.md) | **SPEC, nada construído.** O PR tem DUAS origens: 2º grau é do TJPR e é estadual (só cível × criminal); 1º grau é do **Ofício do Distribuidor de cada comarca** — e é lá que moram falência, inventário e família. **As duas cobram**, e a guia aceita PIX. Fecha o gap "PR — 1º grau não verificado" do levantamento nacional |
| ⏳ `em-andamento` | [`certidoes-govbr-eproc.md`](certidoes-govbr-eproc.md) | **2026-09-19: sessão persistida construída e instalada.** Login humano via VNC, importação CDP/jar e manutenção a cada 20 minutos; jars separados por tribunal. A medição do TJSP fechou (1 h rolante); falta importar sessão NOVA e validar TJSC autenticado. A conta já é a pessoal do dono na revenda. Conferência TJSP própria entregue; protocolo das quatro continua pela InfoSimples |
| ✅ `concluido` | [`backlog-cobertura-vitrine.md`](backlog-cobertura-vitrine.md) | Cobertura declarada antes do pagamento. **Zerado em 2026-08-27**: o último item (`protestos`/IEPTB) foi ao ar pela Direct Data, e lá a cobertura vem auto-declarada por UF na própria resposta |
| ⏳ `pendente` | [`certidao-tjmg-rupe.md`](certidao-tjmg-rupe.md) | **SDD** da certidão cível/criminal do TJMG pelo portal RUPE — o único caminho conhecido para a estadual de MG, que não existe em fornecedor nenhum. **F0 decidida e F1–F3 entregues em 2026-08-27** (rol das 298 comarcas, reCAPTCHA v3, 3 rotas de RPA com trava dupla). A fonte ainda não existe, e o gate da F3 — 1 pedido real protocolado — segue aberto |
| ⏳ `pendente` | [`backlog-fontes-assincronas.md`](backlog-fontes-assincronas.md) | Levar o relógio de expediente às demais fontes assíncronas. Feito só em `registradores_certidao` |
| ⏳ `pendente` | [`conferencia-tribunais.md`](conferencia-tribunais.md) | **Protocolo para provar que o que vendemos é o que o tribunal diz.** 16 fontes de tribunal com leitura própria; só o TJSP passou por conferência de perto (e 3 dos 5 desfechos estavam errados). Em produção, 9 delas nunca devolveram um único processo. Sondas de 2026-09-10 mostram que nenhuma está cega — e que alvo único é canário mentiroso |
| ✅ `concluido` | [`certidoes.md`](certidoes.md) | Do pedido ao PDF: registro canônico, validade, alertas, trilhas assíncronas |
| ✅ `concluido` | [`fontes.md`](fontes.md) | Inventário e contratos por fonte — o que custa dinheiro quando erra |
| ✅ `concluido` | [`revisao-migracao-dominio-2026-08-14.md`](revisao-migracao-dominio-2026-08-14.md) | Seis achados na migração `fiscaldock.com.br` → `oficialdata.com.br`. **Cinco fechados em `cde58a81`**; o #4 (bind de arquivo do `robots.txt`) fica aberto por decisão |

## Modelo comercial

**Preço por fonte é o primitivo.** Não existe plano no vertical advocacia — nenhuma fonte é
bloqueada por tier, e o Free compra qualquer uma delas.

⚠️ **Desde 2026-08-17 o plano de assinatura MEXE no preço** (não no acesso): a capability
`desconto_pct` do tier (5% Profissional → 25% Enterprise) é aplicada em
`CatalogoFontesAvulsas::precificar()`, por cima do desconto do kit. **Não incide em fonte de
repasse** (`FontePrecoDinamico`: matrícula e certidão de inteiro teor), onde o valor é emolumento
de cartório. Detalhe em [`comercial/precos-planos/README.md`](../../comercial/precos-planos/README.md).

🔴 **Todo preço de custo ou grátis lê o plano CONTRATADO, nunca o do trial**
(`EntitlementService::planoContratado`, desde 2026-09-28): margem ONR, `planoAoCusto`, fontes
inclusas, escada `precos_por_plano`, varredura e franquias. Preço de tabela com margem
(`desconto_pct`, `preco_avulsa_infosimples`) continua o do Corporativo no trial. O trial resolve `enterprise` em
`planFor()`, e o Corporativo tem margem 0: de 2026-09-11 a 2026-09-28 conta em trial comprou
pesquisa prévia e matrícula pelo emolumento puro (lotes 630, 654, 789 — R$ 12,07 abaixo dos 25%).
Trial ganha os recursos do Corporativo, não o preço de custo dele.

🔴 **Desde 2026-08-22, as fontes avulsas InfoSimples têm PREÇO FIXO por plano, que SUBSTITUI
`desconto_pct` só nessa categoria** (todos os 6 tiers levam valor explícito, inclusive Pro — o
desconto de 5% dele deixa de valer aqui): Corporativo R$0,40 · Escritório R$0,60 · Equipe R$0,80 ·
demais planos R$1,00 (piso cheio). Capability `preco_avulsa_infosimples`
(`SubscriptionPlan.capabilities`), resolvida por `PrecoAvulsaInfosimplesResolver` (mirror de
`MargemOnrResolver`), editável em `/app/admin/planos`. Exclusões: fonte de repasse
(`FontePrecoDinamico`, mesma regra do `desconto_pct`), `vinculos_societarios` (provedor Direct
Data, não InfoSimples — custo real R$1,84) e `cadastro` (minhareceita, sempre grátis — não é
InfoSimples e não pode virar fonte paga). Lista em `config('advocacia.preco_plano_excecoes')`.

🔴 **Desde 2026-08-23 o plano pode INCLUIR uma fonte (R$ 0), por chave** — capability
`fontes_inclusas`, resolvida por `FontesInclusasResolver` e aplicada em
`CatalogoFontesAvulsas::precoDe()`, onde vence preço fixo, `fonte_precos` e tabela. Hoje só o
**Corporativo** (`enterprise`) inclui fontes: `participacao_societaria` e, desde 2026-09-01, as
cinco fontes Telegram/Skynet (`investigativa_cpf`, `busca_cpf_por_nome`, `titular_telefone`,
`titular_email`, `confirmacao_veicular`). A inclusão Skynet vale também nos atalhos da Investigação,
não só na vitrine; nos demais planos elas seguem a R$ 1,00. Precisou ser eixo próprio porque
`preco_avulsa_infosimples` é UM número para a categoria: zerá-lo daria TODAS as avulsas de graça.
**Fonte de repasse
(`FontePrecoDinamico`) é recusada mesmo se alguém a listar** — emolumento de cartório incluso sairia
do nosso caixa a cada pedido. A vitrine e o canvas dizem **"Incluso"** (com o preço de tabela
riscado), nunca "Grátis": grátis é característica da fonte (`cadastro`), incluso é vantagem do
tier — e some junto com a assinatura.

🔴 **Kit deixou de descontar fonte elegível ao preço fixo (2026-08-22, decisão de produto).** O
kit reflete a SOMA do que o comprador já paga avulso — não é desconto por cima do preço do plano.
`CatalogoFontesAvulsas::precosComKit()` pula o % e o rateio do preço fixo do kit para toda fonte
elegível (o preço dela É o unitário do plano, ponto); só a exceção da seleção (`vinculos_societarios`,
repasse ONR) segue elegível ao desconto de kit. Na prática, kit 100% InfoSimples vira passe-livre:
o preço do "kit" é a soma dos unitários do plano do comprador, igual à soma avulsa. Teto de custo
medido no catálogo: R$0,30 (R$0,40 no topo é margem mínima de 25%).

- **Lote** = alvo(s) + lista explícita de fontes. Preço = soma. `consulta_lotes.plano_id` fica
  `null` e a seleção vai em `fontes_selecionadas` (jsonb) — é isso que
  `ConsultaLote::ehAvulsoPorFontes()` discrimina.
- **Kit** = preset nomeado de seleção com desconto. É **dado** (`consulta_kits`: nome, slug,
  `fontes` jsonb, `desconto_percentual`), não plano nem entidade de billing. CRUD em
  `/app/admin/kits`. Clicar preenche os checkboxes; o usuário ajusta; o preço recalcula.
  `CatalogoFontesAvulsas::precificar()` é a autoridade — desconto aplicado **por fonte**, e o kit
  só casa com **seleção exata**.
- **`persona`** (`users.persona`: `empresa|contador|advogado`) dirige sidebar, labels e landing.
  **Nunca é gate de compra** — a rota é acessível a todos, o que muda é o empacotamento.
- A **escada fiscal do contador** (R$ 0/3/4/5 por CNPJ, `PlanoCatalog`) é um mundo separado e
  segue intocada.

**Preço de venda ≠ custo.** Venda em `config/advocacia.php` (`preco_fonte_default`, default
R$ 1,00; override por fonte em `precos`, editável no admin via `fonte_precos`). Custo InfoSimples
em `consultas.fontes.*` — é o que o `FecharLoteService` usa no estorno. `ProcessarConsultaJob`
recebe `precosVenda` para que a falha estornável devolva **o que foi cobrado**, não o custo interno.

## Arquitetura

Tudo roda na camada de consultas do Laravel (`app/Services/Consultas/`). Não há n8n em nenhum ponto.

```
seleção de fontes → ConsultaController::executarFontes
  → debita saldo → ConsultaLote (plano_id null + fontes_selecionadas)
  → Bus::batch de ProcessarConsultaJob (1 job por alvo × fonte, fila database, worker)
      → ThrottleProvider::aguardar('infosimples')  (1 req/s, herdado por construção)
      → Fonte::params() → InfoSimplesProvider → Fonte::normalizar()
      → ComprovanteArquivador (PDF/HTML → Meus Arquivos) + CertidaoRegistro
  → FecharLoteService (fecha lote + estorno preciso por fonte fatal)
```

**`Fonte` = 1 chamada.** Contrato em `app/Services/Consultas/Contracts/Fonte.php`: `chave()`,
`slug()`, `params()`, `normalizar()`, `pronta()`, `aceitaPessoa()`, `custoCreditos()`. Fonte que
precisaria de N chamadas não vira uma classe composta — vira N fontes, e o `Bus::batch` paraleliza.

### Bases (escolher pela forma da resposta, não pelo assunto)

| Base | Quando | Saída |
|---|---|---|
| `FonteListaInfoSimples` | lista de apontamentos (sanções, devedores, processos, CDAs) | veredito `Negativa`/`Positiva` + `registros[]` + `total_registros` |
| `FonteCertidaoInfoSimples` | certidão com PDF | veredito + comprovante |
| `FonteDadosInfoSimples` | ficha/valor, sem veredito (imóvel, CCM) | dado estruturado |
| `FonteGovBrInfoSimples` | exige `login_cpf`/`login_senha` | idem, com credencial |

Três interfaces ortogonais, para quem não resolve em 1 chamada:

- **`FonteDuasEtapas`** — protocolo + polling (`slugObter`, `extrairCorrelacao`, `paramsObter`,
  `mapearObter`, prazos). Referência: `TjmsPedidoFonte`.
- **`FonteEntregaEmail`** — a origem entrega só por e-mail. Referência: `CertidaoTrfFonte`.
- **`FontePaginada`** — a origem devolve a relação em páginas e **cada página é chamada paga**.
  `params()` honra `$alvo['pagina']`; o bloco expõe `pagina_atual`, `total_paginas` e
  `tem_mais_paginas`. Referência: `TjspProcessosFonteBase`. A consulta traz **só a página 1**;
  buscar o resto é ação explícita do usuário — ver "Paginação sob demanda" abaixo.

As duas primeiras em [`certidoes.md`](certidoes.md).

### ⚠️ Relação AUSENTE não é relação vazia

Simétrico do erro acima, e mais caro. Em fonte de lista, `200` com o array de registros **presente e
vazio** é resposta — "nada consta", `Negativa`. `200` **sem** o array é ausência de resposta, e
tratar os dois como iguais faz a fonte **certificar como limpo quem tem apontamento**. Se lá o
`certidao_tcu` acusava todo alvo, aqui a chave errada absolve todo alvo — numa fonte paga, o
segundo é pior, porque o cliente leva certidão verde e não reclama.

Corrigido em 2026-07-29 nas **14** fontes de lista que decidiam veredito próprio, via
`FonteListaInfoSimples::relacaoAusente()`:

| Situação no `data[0]` | Veredito |
|---|---|
| array de registros presente, com itens | `Positiva` |
| array presente e **vazio** | `Negativa` |
| array ausente, mas **campo de sinal presente** (contagem, total, flag da origem) | decide pelo sinal |
| array ausente **e** nenhum sinal | **`INDETERMINADO`** — "não é possível afirmar que nada consta" |

**Sinal é PRESENÇA do campo, não valor numérico.** `total_divida: "0,00"` (string pt-BR) e
`possui_inqueritos: false` são respostas legítimas de alvo limpo — `is_numeric` reprovaria a
primeira e indeterminaria um alvo que a origem respondeu. Fonte que usa a base declara os sinais em
`chavesSinalRelacao()` (default `['total']`; `ProtestosFonte` acrescenta `quantidade_titulos`);
fonte com `mapearSucesso()` próprio chama `relacaoAusente()` na primeira linha, passando as chaves.

`PrefSpCadinFonte` é o único caso com sinal textual: `mensagem` chega nas duas respostas, então
presença não discrimina — vale só quando o texto é reconhecidamente `nada consta`, mesma assimetria
da trait. Texto desconhecido ("Sistema em manutenção") **não absolve**.

O `612` continua sendo `Negativa` por contrato (§ regras duras nº 4) — o guard só vale no `200`.

### 🔴 Payload que traz dado sensível não pedido

A origem manda o que ela quer, não o que a gente pediu. A ficha da JUCESP
(`junta-comercial/sp/ficha`, contrato colado em 2026-07-29) devolve, por sócio:

```
campos_extraidos = {nome, cpf, cnpj, nire, nacionalidade, rg_rne, documento,
                    cutis, situacao, assina, endereco, participacao{}}
texto            = a cláusula inteira em prosa, com tudo isso de novo
```

**`cutis` é cor da pele** — origem racial, dado pessoal **sensível** do art. 5º II — e não tem uso
nenhum numa diligência societária. Junto vêm `rg_rne` e o endereço **residencial** do sócio.

**Regra: normalizador de fonte usa allowlist, nunca blocklist.** Campo que a origem inventar fica de
fora até alguém decidir que serve para algo — o inverso obriga a adivinhar hoje o que a origem vai
mandar amanhã. E o campo de **texto bruto** da origem (`texto`, `descricao_completa`, a cláusula
inteira) fica fora junto: ele reintroduz em prosa o que a allowlist tirou do estruturado.

Dado sensível que **não é gravado** não precisa de base legal, de DPIA, de retenção nem de
anonimização depois. É a defesa mais barata que existe, e só funciona antes do primeiro `INSERT`.
`JucespFichaFonteTest` tem dois testes disso, um deles varrendo o bloco serializado inteiro à procura
da palavra — não só a ausência da chave.

Isto é diferente do gate de `fontes_sensiveis` (antecedentes, mandado, execução penal): lá o dado
sensível **é** o produto e a defesa é consentimento/finalidade declarada. Aqui ele vem de carona, e a
defesa é descartar.

### ⚠️ O contexto do apontamento pode não estar no registro

Achado do smoke de `portal-transparencia/leniencia` (2026-07-29): nem toda fonte de lista devolve um
envelope com a relação dentro. Nessa família, **o `data[0]` É o registro** —
`{cnpj, nome, orgao_sancionador, motivo, convenio, uf, sancoes}` — e a relação (`sancoes`) carrega
só a etiqueta do tipo, como escalar. Quem sancionou e por quê ficam no nível de cima.

Como `FonteListaInfoSimples` persiste apenas os itens da relação, o cliente paga R$ 1,00 e recebe
`3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013` sem órgão nem motivo. `Concerns\SancaoPortalTransparencia`
faz o merge, e **só no veredito `Positiva`**: em `Negativa` não há registro onde carimbar, em
`INDETERMINADO` a origem não respondeu a relação e carimbar sugeriria conteúdo inexistente. Campo do
próprio registro vence o contexto.

**Regra que vale para qualquer campo novo:** `ResultadoDetalhePresenter::blocoConsultaPublica()`
monta a linha percorrendo um mapa de rótulos e **descarta chave sem rótulo**. Campo persistido sem
entrada nesse mapa é campo invisível — pago e não entregue.

**Teto de registros:** `FonteListaInfoSimples::maxRegistros()` = 20, pensado para lista de sanção.
Quando a origem devolve a relação **inteira numa chamada** (processos, CDAs), usar a trait
`Concerns\RelacaoProcessualCompleta` (200, `consultas.lista_max_registros_processual`). O teto corta
só o resumo exibido/persistido — `total_registros` continua honesto.

### ⚠️ Certidão CONSOLIDADA não é fonte de lista

`cgu/cnc-tipo1`, `cgu/cnc-tipo2` e `tcu/consolidada-pj` devolvem uma lista de **bases consultadas**
— uma entrada por cadastro verificado, cada uma com o próprio resultado — e **não** uma lista de
apontamentos. Usar `FonteListaInfoSimples` aqui conta as bases como se fossem ocorrências.

Foi o bug do `certidao_tcu`, corrigido em 2026-07-29: com as 4 bases limpas o normalizer lia
"4 registros" e devolvia **Positiva**. Toda consulta da fonte acusava o alvo — 100% de falso
positivo numa fonte paga e ligada.

Use `FonteCertidaoInfoSimples` + a trait **`Concerns\BasesConsultadas`**, que classifica em
**três** estados, com assimetria deliberada:

| Texto da base | Estado | Efeito |
|---|---|---|
| contém `nada consta` | limpa | — |
| contém `consta` | apontamento | **Positiva** |
| qualquer outra coisa | **não classificada** | **não acusa ninguém** |

Só o reconhecidamente limpo conta como limpo. Texto desconhecido **não vira apontamento** — uma
base que responde "Indisponível" acusaria um alvo inocente. Pior caso: "não conclui". Nunca
"acusa quem está limpo" nem "certifica sancionado como limpo". As não classificadas ficam em
`bases_nao_classificadas`, à vista na UI — é assim que a grafia real chega da produção sem custar
chamada de descoberta.

Campo do resultado por fonte: **`situacao`** na CGU, **`resultado_consulta`** no TCU.

### Paginação sob demanda (R$ 0,50/página)

A contagem de páginas **só existe depois da primeira chamada**, então "trazer tudo" nunca pode ser
oferecido no formulário de consulta — a oferta vive no card do resultado.

`ExpansaoPaginasService` orça e cobra; `ExpandirPaginasJob` executa. Duas defesas de dinheiro:
o **servidor recalcula preço e quantidade** no aceite (o número que o cliente manda é pedido, não
autoridade) e **página já coletada é pulada antes de qualquer chamada externa**. Chunk de 8 por
execução por causa do `retry_after=90` da fila — sem isso o job repetiria chamadas pagas.
Config em `advocacia.paginacao`. Spec: [`../../plataforma/camada-consultas/paginacao-sob-demanda.md`](../../plataforma/camada-consultas/paginacao-sob-demanda.md).

### Vitrine

`CatalogoFontesAvulsas` monta o seletor de fontes de `/app/consultas` (endpoints `/app/consulta/nova/fontes/*`): grupos, preço, atributos e etapas do
strip SSE. `em_manutencao` é literalmente `! $fonte->pronta()` — fonte não-pronta aparece cinza,
não é selecionável e **não pode gerar débito**.

**A tela é uma trilha de 3 etapas (2026-08-16).** `1` catálogo → `2` alvos e campos → `3` revisão e
Executar. O passo é estado do DOM (`data-etapa` no `#consulta-fontes-container`), **não rota**: a
seleção inteira vive em memória (checkboxes + o mapa `alvos` do JS) e trocar de URL a perderia. O
que mudou de forma, e por quê:

| Antes | Agora | Motivo |
|---|---|---|
| Catálogo dentro do `#modal-consultas` | Etapa 1, na página | O modal era um segundo lugar para a mesma decisão; morreu junto com `abrirModal`/`Aplicar seleção` |
| Accordion por grupo (`details.grupo-consultas`) | Grade **plana e paginada**: 12 por página no desktop (4 × 3), 6 no mobile (1 × 6) | Com a categoria virando chip de filtro, o accordion repetia o recorte e brigava com a paginação; no celular a página curta evita uma rolagem de 12 cards |
| `<select>` de categoria | Faixa de chips com contagem viva; rolagem horizontal no mobile | O select escondia quantas famílias existem e quantas consultas cada uma tem; a faixa não cria overflow na página |
| Kits/presets em duas listas densas | Faixa de pílulas rolável acima dos filtros | Como bloco de listas o atalho tomava ~300px e empurrava o produto para baixo da dobra |
| Monograma em todos os cards | **Marca institucional local em 68 das 85 fontes**; monograma nas 17 restantes | `config/orgaos.php` centraliza 36 marcas versionadas e reutilizáveis. Fonte multi-origem ou sem ativo confiável mantém o fallback; não há hotlink em tela de venda |
| 35 de 85 fontes com `descricao` | **85 de 85** | Card sem descrição é card que não vende. O texto saiu do docblock da própria classe `Fonte` (autoridade do contrato), não de release note de fornecedor |
| Ordem do config, grupo a grupo | **Vendável primeiro** (`disponivel` → `indisponivel` → `manutencao`), ordenação estável dentro de cada faixa | Numa grade paginada a ordem decide se a página 1 é vitrine ou sala de espera. Hoje: 63 vendáveis nas páginas 1–5, as 22 paradas no fim |
| `R$ 1,00 por alvo` em cinza | `**R$ 1,00**/alvo` | O número é o que o olho procura ao varrer a grade. `/alvo` e não `/consulta`: a mesma consulta é cobrada UMA VEZ POR ALVO, e "/consulta" prometeria preço fechado |
| Ação em slate `#1f2937` | **Navy `#1e4679`** (botão, passo ativo, paginação, card selecionado) + chip de filtro em pastel | É a tela de referência da [cor de ação](../../plataforma/design-system/README.md#cor-de-ação--navy-não-slate-2026-08-16) do design system |
| Checkbox visível em todo card | **Selo** de check só no marcado; input em `visually-hidden` | Controle desenhado 12× na grade era ruído — o card inteiro é `<label>`. **O input não pode sair do DOM**: `input[name="fontes[]"]:checked` é a fonte da seleção para preço, payload e gate da trilha |
| Trilha em faixa horizontal no topo | **Coluna à direita** (`lg:w-56`, `sticky`) + barra de progresso acima do formulário | Horizontal custava ~72px de altura e era a primeira coisa lida, sendo navegação. À direita porque a sidebar do produto já ocupa a esquerda. No mobile volta a ser faixa (`order-first`) |
| — | Contador com UI **distinta** da trilha: título, `Etapa N de 3`, barra | A trilha navega (clicável), o contador informa progresso. Mesmo desenho nos dois faria o usuário procurar qual responde ao clique |

Invariantes que a trilha **não** afrouxou: o gate de avançar é o mesmo do Executar (fontes → alvos
→ dados PF → finalidade sensível), só repartido entre os passos; `data-filtrado` (passa no filtro) é
distinto de estar na página, então **"selecionar todas" vale para o filtro inteiro** e trocar de
página **nunca desmarca**; preço e disponibilidade continuam autoritativos no
`CatalogoFontesAvulsas`/`FonteRegistry`, o front só apresenta.

No breakpoint de 640 px, a paginação troca a janela numérica por `Anterior · página N de M ·
Próxima`, os cards deixam a altura fixa (uma coluna não precisa alinhar vizinhos), o resumo e as
ações da trilha empilham com alvos de toque de 40 px e a transição entre etapas desconta a topbar
sticky. Rotação preserva o primeiro card visível e a navegação continua sem desmarcar seleções.

## Gates — como uma fonte fica visível

`pronta()` é a única chave. A base já compõe: InfoSimples ligado + token + não-pausada. As classes
do vertical acrescentam `&& $this->validadaParaPublico()`.

| Gate | Onde | Efeito |
|---|---|---|
| `CONSULTAS_INFOSIMPLES_ATIVO` + `INFOSIMPLES_TOKEN` | `.env` | mestre da camada inteira |
| `advocacia.fontes_publicas_liberadas` | `$fontesPublicasValidadas` (baked em `config/advocacia.php`) **+** CSV `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` | libera a fonte na vitrine (PJ) |
| `advocacia.fontes_pf_liberadas` | CSV `ADVOCACIA_FONTES_PF_LIBERADAS` | libera **CPF** naquela fonte, via `tiposPessoaComPfValidado()` |
| `advocacia.fontes_sensiveis` | flags próprias por fonte | exige **finalidade** declarada a cada consulta — ver LGPD abaixo |
| `advocacia.fontes_liberacao_por_conta` | CSV `ADVOCACIA_FONTES_LIBERACAO_POR_CONTA` (default: as 5 do Telegram) | 🔴 eixo **separado** do de cima: só roda na CONTA habilitada pelo admin (`App\Support\FonteSensivel`). Critério é a **origem** do dado, não a natureza — fonte de agregador sem contrato/DPA entra; certidão criminal da InfoSimples não, porque tem contrato e já exige finalidade |
| `consultas.fontes_pausadas` | CSV `CONSULTAS_FONTES_PAUSADAS` | InfoSimples pausou o endpoint na origem; some da tela sem mexer em código |
| `consultas.ceat.trts_indisponiveis` | CSV `CONSULTA_CEAT_TRTS_INDISPONIVEIS` | TRT fora do ar → a UF fica INDISPONÍVEL **sem cobrar** (≠ `SEM_CEAT`, que é ausência permanente de endpoint) |
| `consultas.cnd_municipal.slugs_indisponiveis` | CSV `CONSULTA_CND_MUNICIPAL_INDISPONIVEIS` | município mapeado mas fora do ar → some da vitrine de cobertura e não cobra |

**Os três últimos são estado da ORIGEM, não decisão nossa.** Mudam por env, sem deploy, e existem
porque endpoint fora do ar cobrado é pior que endpoint ausente. Estado do momento:
[`../../provedores/infosimples/`](../../provedores/infosimples/README.md) §6.

**Ligar uma fonte** = acrescentar a chave em `fontes_publicas_liberadas`. Depois:

```bash
# .env é bind mount de ARQUIVO: NUNCA editar com save atômico (troca o inode, o container
# para de ver a mudança sem erro nenhum). Reescrever preservando inode:
cat /tmp/env.novo > /var/www/html/.env    # e conferir: stat -c '%i %U:%G %a' .env

docker compose restart worker             # processo longo, tem config em memória
docker exec -u www-data -e HOME=/tmp oficialdata-scheduler-1 php artisan config:cache
docker compose restart scheduler          # só o scheduler mantém bootstrap/cache/config.php
```

`app` lê o `.env` a cada request e não precisa de nada. Conferir sempre nos três:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
\$f = app(App\Services\Consultas\FonteRegistry::class)->get('CHAVE');
echo (\$f->pronta()?'SIM':'NAO').' | '.implode('+', \$f->aceitaPessoa());"
```

**PJ e PF são gates separados de propósito.** Uma fonte cuja origem indexa por CPF e CNPJ, mas
que só teve smoke de CNPJ, declara `aceitaPessoa()` via `tiposPessoaComPfValidado()` — assim ligar
a fonte não vende junto um caminho PF nunca observado.

## CPF como sujeito

O motor deixou de ser CNPJ-only. Não há entidade PF nova e nenhuma migration foi criada: o alvo
canônico é **`documento` + `tipo_pessoa`**, com aliases `cpf`/`cnpj` só para retrocompatibilidade
das fontes.

- `Participante.documento` aceita 11 ou 14 dígitos e deriva `tipo_documento`; `Cliente` já tinha
  `documento` + `tipo_pessoa`; `certidoes.alvo_documento` comporta os dois.
- `FonteInfoSimplesBase::params()` monta `cpf` ou `cnpj` conforme `tipo_pessoa` — nenhuma classe
  precisa saber do branch.
- `FonteRegistry::fontesDe()` filtra por tipo de pessoa; a tela mostra a **interseção** e desmarca
  combinações incompatíveis. Lote misto PF/PJ só passa quando todas as fontes atendem os dois.
- CPF passa por validação de dígito verificador (`App\Support\Cpf`) **antes** de qualquer débito.
- Metadados exigidos pelo provedor (nascimento, filiação, UF de nascimento) viajam no payload e o
  mínimo fica em `_alvo_contexto`, para o `RetryConsultaService` reproduzir a consulta.
- O que é próprio de empresa (ficha fiscal, EFD, score) continua PJ-only.
- Cadastro CNPJ grátis só é injetado em alvos PJ. **PF nunca recebe chamada paga sem seleção
  explícita.**
- O provider loga apenas os 4 últimos dígitos do CPF.

### Dado sensível (LGPD)

`antecedentes_pf`, `mandado_prisao` e `cnj_seeu_processos` exigem, antes de rodar, **declaração de
finalidade** (≥ 10 caracteres) persistida na trilha de auditoria em `consulta_lotes`. Base legal do
vertical: exercício regular de direitos em processo — LGPD art. 11, II, "d" (o titular é terceiro,
consentimento é inviável). Config em `advocacia.sensivel`; retenção em
`ADVOCACIA_SENSIVEL_RETENCAO_DIAS`. Sem finalidade o controller devolve 422.

## Plugar uma fonte nova

Referência de código: `app/Services/Consultas/Fontes/Advocacia/PgfnDevedoresFonte.php`. A
normalização mora **dentro** da classe, em `mapearSucesso(array $data)`. Nenhuma migration nova.

1. **Classe** em `app/Services/Consultas/Fontes/Advocacia/{Nome}Fonte.php`, estendendo a base certa.
   Nasce com `pronta()` gateado por `validadaParaPublico()`.
2. **Registro** no array do singleton `FonteRegistry`, em `app/Providers/AppServiceProvider.php`.
3. **`config/consultas.php`** — `fonte_nome`, `fonte_etapa` (reusar um grupo existente) e
   `fontes` (custo interno, env-overridável).
4. **`config/advocacia.php`** — `catalogo_fontes['{chave}'] => ['tipos_pessoa' => [...], 'descricao' => '…']`
   + o grupo da vitrine. **`descricao` é obrigatória** (as 85 fontes têm, desde 2026-08-16): é o
   corpo do card, tem ~115 caracteres úteis (clamp de 2 linhas; o resto vai para o tooltip) e sai
   do **docblock da própria classe** — o que a origem responde, não o que o fornecedor promete.
5. **Presenter** (`ResultadoDetalhePresenter`) — `ORDEM`, `ORGAO` e a lista de siglas **CERTA**:
   `SIGLAS` é só para fonte de **regularidade** (tem veredito); fonte de **DADO** vai em
   `SIGLAS_DADOS` **e** em `SEM_VEREDITO` (badge `null`), senão o `CertidaoBadge` não acha `status`,
   devolve cinza e a tela anuncia "nunca rodou" num lote que entregou (relato do lote 372). Fonte
   cujo valor é a QUANTIDADE entra também em `CONTAGEM_STRIP`, para o chip dizer "54 processos" em
   vez de "Consultada" — sem isso um lote com 54 e outro com 0 saem com a mesma etiqueta. Idem
   **sempre que o registro tiver campo cuja grafia ainda não está no mapa de rótulos de
   `blocoConsultaPublica()`**: chave sem rótulo é descartada e o campo pago fica invisível.
6. **Diagnóstico próprio** — ao ler o contrato da origem no painel, conferir a tabela de códigos:
   se `611`, `612`, `620`, `606` ou `607` significarem **nesta origem** algo diferente do global,
   implementar `Contracts\FonteComDiagnostico::diagnosticoDe()` na classe. Se significarem o mesmo,
   **não implementar nada** — o global cobre. Custou dinheiro descobrir isso: o `620` do
   `receita-federal/nirf` é "a Receita não tem dados suficientes", e o texto global mandava o
   cliente autorizar num portal que não existe. Spec: [`../../plataforma/camada-consultas/diagnostico-por-fonte.md`](../../plataforma/camada-consultas/diagnostico-por-fonte.md).
7. **Comprovante, quando a origem não emite documento** — origem pública raspada (CETESB, SIAM/MG)
   responde uma TELA e nada mais: sem `site_receipt`, a consulta que ENTREGA fica sem papel enquanto
   o "nada consta" sai com PDF pela evidência sintética. A fonte implementa
   `Contracts\FonteSemComprovanteDaOrigem::colunasComprovante()` (chave do registro => rótulo) e o
   `ProcessarConsultaJob` gera o comprovante nos **dois** desfechos, antes da evidência genérica. O
   teto de linhas é `consultas.comprovantes.max_registros` (400) e o corte é declarado no papel.
   Rótulo do arquivo entra em `ComprovanteArquivador::ROTULOS_FONTE` — sem isso vira Title Case da
   chave ("Siam Processos"). Se a origem for RASPADA por HTTP, o provider ainda coleta as páginas
   pelo trait `Providers\Concerns\ColetaPaginasDaOrigem`: o comprovante ganha a **procedência**
   (URL, params, HTTP, SHA-256 dos bytes) e a **imagem da tela**, renderizada do arquivo pelo
   `CapturarTelaOrigemJob`. Sem isso o papel é a OficialData afirmando um resultado; com isso é
   "este endereço, nesta hora, devolveu estes bytes".
8. **Testes** — `tests/Unit/Advocacia/` (normalização: lista cheia, vazia, 611, 612) e feature se
   tocar controller.
9. **Gate** — só depois do smoke, e só para o tipo de pessoa que o smoke cobriu.

**Antes de escrever a classe** é preciso o contrato: `slug`, param exato **com a grafia**, chaves
de `data[0]` no `200`, comportamento em 611/612, `header.billable`, `header.price`, e se o
comprovante é PDF ou HTML. Sem isso a fonte não sai de `pronta() = false`.

## Regras duras

1. **Nenhuma chamada paga de descoberta.** Param sai de doc pública, de página do painel colada em
   `docs/infosimples/`, ou de smoke autorizado pelo Felipe. **606 e 607 são billable** — descobrir
   param na marra custa R$ 0,20–0,26 por tentativa errada.
2. **Smoke com alvo escolhido, nunca às cegas.** Alvo que se sabe positivo sai de graça do próprio
   banco (ex.: participante com `cnd_estadual = Positiva` para dívida ativa estadual). Smoke em CNPJ
   aleatório volta 612 e queima dinheiro sem fechar o contrato.
3. **`611` = `INDETERMINADO`**, nunca "irregular" — significa que a origem não tem dado suficiente.
   Preservar a mensagem de `errors[]`.
4. **`612` em fonte de lista = "nada consta" = `Negativa`.** É resposta boa, não neutro.
5. **`600`/`615` = `retry`** (instabilidade da origem, geralmente free). **`603`** = serviço restrito,
   exige habilitação da conta InfoSimples. **`620`** é billable e costuma ser erro permanente da
   origem — cobra e não entrega.
6. **Comprovante expira.** `site_receipt` é URL assinada temporária e pode ser `.html`, não só PDF.
   O `ComprovanteArquivador` baixa na hora; não guardar só a URL. ⚠️ **URL presente ≠ evidência
   válida:** quando a origem renderiza o resultado por AJAX (família Portal da Transparência), o HTML
   salvo do `612` é a **página de busca** e não prova o nada consta — e a evidência sintética não
   dispara justamente porque veio URL. Conferir o que o print mostra depois do primeiro smoke.
7. **Fonte sem o dado de entrada → `INDISPONIVEL` sem cobrar.** Nunca chutar (CEAT sem município em
   SP, CND Municipal em cidade sem endpoint, CCM sem inscrição).
8. **Working tree compartilhado** com outras sessões: commit por **pathspec**, nunca `-A` ou `.`.
9. **Testes e lint no container de teste**, que tem as devDependencies:
   ```bash
   docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Advocacia tests/Feature/Advocacia'
   docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint <arquivos>'
   ```
10. **Artisan sempre como `www-data`** (`-u www-data -e HOME=/tmp`) — como root deixa view compilada
    root-owned e o PHP-FPM para de compilar blade em produção.

## Mapa de código

| Caminho | Papel |
|---|---|
| `app/Services/Consultas/Contracts/` | `Fonte`, `FonteDuasEtapas`, `FonteEntregaEmail`, `FontePaginada`, `ConsultaProvider` |
| `app/Services/Consultas/Fontes/` | bases (`FonteInfoSimplesBase` + as 4) e as 6 fontes fiscais |
| `app/Services/Consultas/Fontes/Advocacia/` | uma classe por fonte do vertical |
| `app/Services/Consultas/Fontes/Concerns/` | traits transversais (`RelacaoProcessualCompleta`, `BasesConsultadas`, `SancaoPortalTransparencia`, `PreflightNascimento`, `CredencialGovBr`) |
| `app/Services/Consultas/ExpansaoPaginasService.php` + `app/Jobs/ExpandirPaginasJob.php` | paginação sob demanda (orçamento, cobrança, merge com dedup) |
| `app/Services/Consultas/Inbox/` | `ImapInboxReader`, `CertidaoEmailIngestor` |
| `app/Services/Advocacia/CatalogoFontesAvulsas.php` | vitrine, preço, kits, etapas |
| `app/Jobs/ProcessarConsultaJob.php` | execução por fonte, throttle, arquivamento, registro |
| `app/Services/Consultas/FecharLoteService.php` | fechamento do lote e estorno |
| `config/advocacia.php` | gates, preços de venda, catálogo, LGPD |
| `config/orgaos.php` + `public/images/orgaos/` | identidade institucional local dos cards e procedência editorial |
| `config/consultas.php` | custo interno, nomes, etapas, pausas, tetos |
| `tests/{Unit,Feature}/Advocacia/` | suíte do vertical |

## Comandos

```bash
# contrato cru de UMA fonte, sem cobrar saldo nem persistir (a chamada externa é paga)
php artisan consulta:smoke-fonte {chave} --cnpj=... | --cpf=... [--com-cadastro] [--force]

php artisan certidoes:verificar-pedidos   # polling da etapa 2 (scheduler)
php artisan certidoes:ler-inbox           # ingestão IMAP (scheduler, 5 min)
php artisan alertas:recalcular            # inclui o detector de certidão vencendo (scheduler 06:00)
```

## Log de progresso

- **2026-09-28:** 🔴 Trial deixou de herdar preço de custo/grátis do Corporativo — margem ONR,
  `planoAoCusto`, fontes inclusas, escada por plano, varredura e franquias passam por
  `planoContratado()`. Varredura: 3 lotes afetados (630, 654, 789), R$ 12,07 a menos, não cobrados.
  Cenprot Nacional + RI Digital passam a exigir o 1º depósito (`ExigeDeposito`).

- **2026-09-22:** Vitrine ganhou o estado **`em_breve`** ("Em breve", selo índigo) para fonte sem
  classe no `FonteRegistry` — antes caía em "Em manutenção", igual a fonte com integração pronta
  esperando gate. Em `/app/consultas?roadmap=1` ("Ver o que vem por aí") elas abrem a grade, antes
  das vendáveis. `StatusIntegracoesService` trata `em_breve` como `manutencao`/em desenvolvimento.

- **2026-09-22:** 🟢 **TJGO Projudi — GO-LIVE.** `PROJUDI_TJGO_HABILITADO=true`, preço decidido
  pelo Felipe ("o mesmo preço dos demais" — mesma escada de `tjpr_projudi_primeiro_grau`/eproc:
  enterprise R$0, corporativo R$0,20, escritório R$0,30, profissional R$0,50, essencial R$0,60).
  `config:cache` em app+3 workers+scheduler, containers recriados para pegar o `.env` novo
  (bind-mount de arquivo prende o inode). Confirmado em produção: `pronta()=true`,
  `selecionavel=true`, marca do TJGO no card. Segue sem canário próprio (gap documentado).

- **2026-09-22:** **`MarcaOrgaoCoberturaTest` fechado.** 3 fontes de 21/09 sem marca por esquecimento
  de wiring (`trf6_eproc_processos`, `tjpr_projudi_primeiro_grau`, `tjpr_projudi_segundo_grau` —
  asset já existia, faltava a linha em `orgaos.por_fonte`/`orgaos.marcas.tjpr`) mais os 4 cards
  novos de TJGO/TJMT desta sessão (sem asset nenhum). Corrigido: `tjpr` reusa
  `images/orgaos/tjpr.png` (já servia o bucket `tribunais` do modal de cobertura, só faltava o
  bucket `marcas` da vitrine); `tjgo`/`tjmt` ganharam brasão do ESTADO (não do tribunal — mesmo
  critério do TJAL/TJMS), baixados do Wikimedia Commons e **verificados visualmente antes de
  ligar** (lição do incidente CNJ/Consejo, 2026-09-03): `images/orgaos/tjgo.svg` (62 KB, vetorial)
  e `images/orgaos/tjmt.png` (thumbnail 330px do arquivo original de 1 MB — a versão SVG do acervo
  tinha traçado ruim, categoria própria no Commons para isso).

- **2026-09-22:** **TJGO — fonte processual construída e medida em produção** (`tjgo_projudi_processos`,
  CNJ `8.09`). O mapa de sistemas (2026-09-02) classificava o TJGO como "Projudi, pior alvo — login
  na landing, nenhum link de busca". Leitura incompleta: ao lado dos 3 forms de login há um link
  solto, público, `BuscaProcesso?TipoConsultaProcesso=24` ("Pública processual", 1º e 2º grau
  juntos — a origem não marca instância por linha). `ProjudiTjgoProvider` +
  `ProjudiTjgoResultadoParser`, TDD com fixtures reais (Banco do Brasil: 15 processos, página 1 de
  1.945; CNPJ-teste sem processo: "Nenhum Processo foi localizado."), 4 smokes pagos (~R$ 0,12 em
  Turnstile via CapSolver/residencial) confirmando a classe de produção ponta a ponta. Gap aberto:
  busca por número de processo não confirmada (formato testado sem máscara falhou), ficha e página
  2+ não implementadas, sem canário próprio. **Código liberado, deploy OFF**
  (`PROJUDI_TJGO_HABILITADO=false` — falta preço por plano, decisão comercial). Ver
  [docs/provedores/tjgo-projudi/README.md](../../provedores/tjgo-projudi/README.md).

- **2026-09-22:** **TJMT — 3 cards nascem DIRETO em manutenção** (`certidao_tjmt_civel`,
  `certidao_tjmt_criminal`, `tjmt_processos`), sem classe `Fonte`. Sondado antes de construir:
  `pje.tjmt.jus.br` redireciona para `consultaprocessual.tjmt.jus.br`, que devolve página de
  manutenção — incidente de segurança no tribunal ("medida preventiva e de contenção", credenciais
  redefinidas), não instabilidade pontual. Sem e-SAJ nem eproc no TJMT (DNS vazio); a InfoSimples só
  cataloga a certidão de 1º grau (`tribunal/tjmt/primeiro-grau-pf`, PF, criminal/cível por
  `tipo_certidao`), sem pesquisa processual nenhuma. Nenhum smoke pago possível enquanto o portal
  não voltar — os três ficam só como metadado de vitrine (`config/advocacia.php`
  `catalogo_fontes`/`esferas`/grupos `judicial` e `processual`) até dar para medir o contrato.

- **2026-09-19:** sessão humana eproc persistida e manutenção de 20 minutos instaladas; ativação
  depende de login novo. As quatro fontes continuam protocolando pela revenda; runbook no doc do alvo.

- **2026-09-17:** **rodapé do card da vitrine mostra UM chip, sempre** — o resto vai para o `+N`.
  Com teto de 2 os dois truncavam juntos ("Complementa a cív…" + "Sem eproc e 2º g…" + "+1", card de
  falências do TJAL). Auditoria dos 58 cards com 2+ chips: o vencedor é o maior `peso`, e cinco
  ganhavam errado — `peso` 4 em "Sem eproc e 2º grau" (3 TJAL), "Só condenação final" (TJAL
  criminal), "Complementa a do SAJ" (`certidao_tjsp`, caía em `PESO_NOTA`) e "Não é a certidão"
  (`obito_registro`); `CPF indisponível` passou a perder o empate para o requisito declarado.
  Travado em `tests/Unit/Advocacia/ChipUnicoVitrineTest.php` (render).
- **2026-09-01:** catálogo de consultas e superfícies da Investigação passaram a compartilhar a
  apresentação do preço do plano: tabela riscada + preço efetivo quando houver redução, e
  **Incluso** quando o preço efetivo for zero.
- **2026-09-01:** as cinco fontes Telegram/Skynet passaram a ser inclusas (R$ 0,00) no Corporativo
  em vitrine, orçamento e atalhos da Investigação. Fora do `enterprise`, permanecem a R$ 1,00.
- **2026-08-22:** preço fixo por plano nas fontes avulsas InfoSimples (`preco_avulsa_infosimples`,
  `PrecoAvulsaInfosimplesResolver`) — substitui `desconto_pct` só nessa categoria (Corporativo
  R$0,40 → demais R$1,00). Kit deixou de descontar fonte elegível — passa a refletir a soma do que
  o comprador já paga avulso (`precosComKit()`). Exclui repasse ONR, `vinculos_societarios` e
  `cadastro` (grátis, achado corrigindo o teste `ConsultaAvulsaFontesTest` durante a implementação).
  Ver seção "Modelo comercial" acima.
- **2026-08-16:** fluxo mobile de `/app/consultas` validado em 390 px e 320 px sem overflow:
  6 cards por página, categorias roláveis, stepper compacto, paginação de toque e barra de ação
  responsiva com safe area.
- **2026-08-16:** vitrine passou a exibir 36 marcas institucionais locais em 68 fontes, com
  monograma seguro nas 17 multi-origem/sem ativo confiável e teste de integridade dos assets.
- **2026-09-03:** **a marca do `cnj` era de OUTRO PAÍS.** `images/orgaos/cnj.svg` trazia o selo
  azul-e-dourado do *Consejo Nacional de la Judicatura* — órgão de língua espanhola colhido por
  homonímia de sigla — e servia três fontes (`improbidade`, `mandado_prisao`, `cnj_seeu_processos`).
  Substituída pelo monograma do pacote oficial do CNJ brasileiro (`logo-cnj-2023.zip` de
  `cnj.jus.br/sobre-o-cnj/logotipos-e-marcas/`, versão preta para fundo claro), vetorial, com o
  texto do lockup removido porque a marca cheia é 3,58:1 e o slot é quadrado (574 KB → 3,7 KB).
  🔴 O teste de integridade cobre "o arquivo EXISTE", não "é do órgão certo" — a conferência de
  identidade é humana, e sigla brasileira colide com órgão estrangeiro mais do que parece.
- **2026-08-19:** **pesquisa processual deixou de falar como certidão.** O usuário 533 comprou
  `tjsp_primeiro_grau` (lote 324) esperando a certidão do TJSP e recebeu o espelho da tela do e-SAJ
  — que é o que a fonte entrega. Quatro superfícies diziam "certidão" sobre ela: o grupo
  `Consultas processuais` ao lado de `Certidões judiciais`, o badge `Regular`, o chip `Negativa` na
  fita da tabela e o botão `Ver comprovante`.

  Agora, na **vitrine** (`/app/consultas`): grupo **`Pesquisa processual`**; chip
  **`Não é certidão`** em `PESO_ACAO`, que garante o 1º slot do rodapé do card — com peso empatado
  ele perdia a vaga para `CPF indisponível` e caía no `+N`, que é `span` e não abre nada; e teto de
  **1 chip** nas fontes do grupo, porque com dois os dois truncavam ("Não é certid…") e o aviso
  virava reticências. Na **etapa 3**, a última tela antes do débito, um bloco âmbar NOMEIA as
  pesquisas marcadas e explica o que elas não são; cada chip da revisão repete
  `· pesquisa, não certidão`. No **resultado**: badge e fita com o ACHADO (`Sem processos` /
  `3 processos`, só quando a consulta concluiu — `Indeterminada` fica como está), botão
  **`Ver espelho da consulta`** e nota azul no card.

  **O preço NÃO é o canal de aviso.** Baixar a pesquisa para R$ 0,50 foi tentado e revertido no
  mesmo dia: quem lê "R$ 0,50" conclui "é mais barato", não "isto não é certidão". Pesquisa e
  certidão de 1 chamada seguem em R$ 1,00, e há teste travando isso para ninguém "consertar" a
  clareza mexendo na tabela de preços de novo.

  Cor e `estado` do badge não mudaram: `analiseLote`/Score leem o `hex`. O chip, os rótulos e a
  flag `data-pesquisa-processual` do checkbox derivam de `advocacia.grupos.processual.fontes` —
  lista única, para fonte processual nova nascer avisada. Junto, `certidao_tjsp` entrou no grupo
  `judicial` **em manutenção** com o motivo escrito: sem aparecer, quem procurava a certidão do
  TJSP não achava nada com esse nome e comprava a pesquisa no lugar.

## Referências

- [`../../provedores/infosimples/`](../../provedores/infosimples/README.md) — **fonte canônica dos contratos**: params
  com grafia exata, códigos de erro, preço real, serviços restritos. Ler antes de abrir o painel.
- [`../../provedores/infosimples/`](../../provedores/infosimples/README.md)
  — páginas do painel para tribunais.
- [`../../backlog.md`](../../backlog.md) — o que ainda não existe.
