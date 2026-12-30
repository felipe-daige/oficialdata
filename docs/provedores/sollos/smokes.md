---
status: em-andamento
atualizado: 2026-12-23
owner: Felipe
tags: [provedor, sollos, smoke, ledger]
---

# Smokes pagos — Sollos Consultas

Ledger **append-only** do que já foi provado com dinheiro. Linha nova ao fim, nunca reescrever
linha antiga: impede pagar duas vezes pela mesma pergunta.

Não guardar aqui resposta bruta, CPF, nome, endereço ou telefone de alvo. O JSON cru vai para
`assets-privados/smokes/sollos-<consulta>-<data>/`; aqui sobe só o **fato observado**.

## Smoke de protestos — executado em 2026-10-07 (resumo no fim do ledger)

Objetivo: entender a resposta de protesto antes de escolher qual das quatro variantes vira fonte.

1. Passo 0 grátis (contrato §6): `GET /consultas` → ids reais das variantes de protesto.
2. **Provedor 01** (#40 PJ, R$ 0,28) com um CNPJ que certamente tem protesto (Banco do Brasil) e
   (#39 PF, R$ 0,28) com o CPF do dono da conta (provável nada consta). Mede: formato, completude
   (cartório, UF, valor, data, credor), tempo, síncrono × assíncrono, e se o nada consta é cobrado.
3. Só se o 01 vier pobre: **New** (#143/#142), **Provedor 02** (#36/#35) e **+ Informações**
   (#60/#53) no mesmo CNPJ, para comparar campo a campo. Rodada completa ≈ R$ 5.
4. Conferir o total em `/consultas/faturamento` no mesmo dia.

## Ledger

| Data | Consulta (#/id) | Alvo | HTTP / status | Tempo | Custo | Fato observado | Dump |
|---|---|---|---|---|---|---|---|
| 2026-10-07 | login + `GET /consultas` (passo 0) | — | 200 / 200 | — | R$ 0,00 | 74 consultas; `#` = `id`; `parametros` e `produtos` por consulta | `assets-privados/smokes/sollos-catalogo-20261007/consultas.json` |
| 2026-10-07 | #40 protesto Provedor 01 PJ | CNPJ com protesto conhecido (Direct Data: 5 títulos em 03/09) | 200 / success | 8,6 s síncrono | R$ 0,28 | **7 títulos, R$ 72.273,71, 2 cartórios de Maceió** (nome, endereço, telefone, cód. IBGE). Por título: valor e `temAnuencia`; **datas "NAO DIVULGADO"; apresentante/cedente vazios** | `sollos-protestos-20261007/40-*.json` |
| 2026-10-07 | #39 protesto Provedor 01 PF | CPF do dono da conta | 200 / success | 4,0 s | R$ 0,28 | nada consta: `protestoresumo.totalocorrencias = 0`, `protesto: []`. **Nada consta É cobrado** (confirmado no `/faturamento`) | `.../39-*.json` |
| 2026-10-07 | #186 protesto IEPTB PJ | mesmo CNPJ | 500 / `success: false` | 27,7 s | **R$ 0,00** | "Não foi possível concluir esta consulta no momento". **Erro não é cobrado** (`nao_cobradas.com_erro = 1`). Sem retry (regra) | `.../186-*.json` |
| 2026-10-07 | #217 protesto completo + data | mesmo CNPJ (`cpfCnpj`) | 200 / success | 10,5 s | R$ 1,80 | **mesmos 7 títulos e mesmo total**, agora com `data_protesto` por título (02/10/2025 a 25/09/2026). Os 2 títulos a mais que a Direct Data são de 23/09 e 25/09 — posteriores à consulta dela, então as fontes batem. `data_vencimento` = `data_protesto` em todos (suspeito: cópia). Credor vazio também aqui | `.../217-*.json` |

### Conclusão do smoke de protestos (2026-10-07, custo total R$ 2,36 conferido no `/faturamento`)

- **#40/#39 (R$ 0,28)** é suficiente para contagem, valor e cartório — serve ao semáforo e à
  consulta avulsa barata. **Sem datas.**
- **#217 (R$ 1,80)** é o mesmo conjunto com a data de cada protesto. Para relatório pago (R1,
  Inquilino, R2) a data importa (protesto de ontem ≠ de 2019): usar o #217 ali.
- **Nenhuma variante traz o credor/apresentante.** Não prometer "quem protestou" no produto.
- Sem comprovante/PDF: o comprovante é sintético nosso, com selo de base agregada (não cartório).
- **#186 (IEPTB, R$ 2,00) falhou** — reavaliar só se o #217 divergir de algum caso real.
- Cobrança: `success` é cobrado mesmo com nada consta; `failed` não.
| 2026-10-07 | `consulta:smoke-fonte protestos_resumo` e `protestos` (fontes do sistema) | mesmo CNPJ do smoke anterior | 200 / success | — | R$ 2,08 | ponta a ponta pelo provider e pelas fontes: resumo 7 títulos sem data, completo 7 títulos com data, `billable: true`, preço 0,28 / 1,80 | `storage/app/smoke-sollos/` |
| 2026-10-07 | #139 Localiza Bens Móveis | CNPJ do smoke de protestos | 200 / success | 14,2 s | R$ 4,90 | `{"veiculos": []}` | `sollos-fase-a-20261007/139-pj.json` |
| 2026-10-07 | #139 Localiza Bens Móveis | CPF do dono (4 veículos no nosso acervo, Direct Data/placa) | 200 / success | 13,7 s | R$ 4,90 | `veiculos: []` | `.../139-pf-dono.json` |
| 2026-10-07 | #139 Localiza Bens Móveis | CPF de terceiro com Mercedes C180 2016 achado pela Direct Data em 27/08 | 200 / success | — | R$ 4,90 | `veiculos: []` — **3 de 3 vazios em alvos com veículo conhecido: fonte suspeita, não vender** | `.../139-pf-terceiro.json` |
| 2026-10-07 | #59 CADIN Nacional PJ | CNPJ do smoke de protestos | 200 / success | 1,2 s | R$ 0,19 | `dados.divida_ativa` = `total` + por origem (`sida`, `fgts`, `previdencia`, `bb`, `bacen`, `anm`) + `detalhes[]` (data, valor, observações com nº de inscrição, situação, origem). **R$ 1.108.735,45 (SIDA, parcelada no SISPAR) onde a nossa `pgfn_devedores` (posição 06/2026) diz Negativa.** Vem junto o cadastro RFB completo + QSA | `.../59-pj.json` |
| 2026-10-07 | #52 CADIN Nacional PF | CPF do dono | 200 / success | 0,7 s | R$ 0,19 | `divida_ativa.total = 0`. Vem junto cadastro PF completo: nome, nascimento, pais, RG, endereço, telefones, empresas relacionadas — **dado pessoal de terceiro: gate de finalidade** | `.../52-pf-dono.json` |
| 2026-10-07 | #104 Processos Básico PJ | CNPJ do smoke de protestos | 200 / success | 2,9 s | R$ 0,50 | `total_active/passive = 0`, listas vazias | `.../104-pj.json` |
| 2026-10-07 | #103 Processos Básico PF | CPF do dono | 200 / success | 1,2 s | R$ 0,50 | zero | `.../103-pf-dono.json` |
| 2026-10-07 | #104 Processos Básico PJ | Banco do Brasil | 200 / success | 6,7 s | R$ 0,50 | **zero processos para o BB** (o R1 achou 448 só no TJSP 1º grau): **fonte suspeita, não vender** | `.../104-pj-bb.json` |

### Conclusão da Fase A (2026-10-07, faturamento do dia R$ 21,02 incluindo os protestos; Fase A = R$ 16,58)

- **CADIN (#52/#59): aprovado.** Formato rico e acha dívida que a nossa base PGFN não acha.
- **Veículos (#139): reprovado por ora.** Vazio em 4 alvos (3 com veículo conhecido; o 4º, CPF indicado pelo Felipe, também vazio). Perguntar à Sollos
  qual a origem, a cobertura e se precisa de outro parâmetro. Não gastar mais até a resposta.
- **Processos nacional (#103/#104): reprovado por ora.** Zero para o Banco do Brasil. Mesma pergunta.
- Os quatro vazios foram `success: true` e **cobrados** — fonte que responde vazio custa igual.
| 2026-10-07 | #139 Localiza Bens Móveis | CPF indicado pelo Felipe | 200 / success | — | R$ 4,90 | `veiculos: []` — 4º vazio seguido | `sollos-fase-a-20261007/139-pf-terceiro-2.json` |
| 2026-10-07 | `consulta:smoke-fonte cadin_nacional --cnpj=…` (fonte do sistema, #59) | CNPJ do smoke de protestos | 200 / success | — | R$ 0,19 | ponta a ponta pela `CadinNacionalFonte`: Positiva, R$ 1.108.735,45 só em SIDA, 1 inscrição (4342403846605, SISPAR, em juízo NAO), `billable: true`, preço 0,19; bloco sem dado cadastral | `storage/app/smoke-sollos/cadin-59-pj-20261007.json` |

## Smoke de crédito — 2026-10-07 (spec [`credito-avulsas.md`](credito-avulsas.md), Fase A)

Uma vez cada, sem retry; JSON cru em `assets-privados/smokes/sollos-credito-20261007/` antes da análise.
Alvos: CPF do dono da conta e o CNPJ dos smokes de protesto/CADIN (7 protestos e dívida ativa conhecidos).

| Data | Consulta (#/id) | Alvo | HTTP / status | Tempo | Custo | Fato observado | Dump |
|---|---|---|---|---|---|---|---|
| 2026-10-07 | #88 BVS Define Risco Positivo + Score PJ | CNPJ dos smokes de protesto | 200 / success | 3,9 s síncrono | R$ 1,29 | `score.valor = 595` (número, sem faixa); `registroCredito` no layout SCPC `NET-xxx`: `NET-300-TOT-DEBITOS` (1 débito, R$ 55.722,47, prim./últ. 07/09/2026) + `NET-301-RELACAO-DEB` como **objeto** (informante financeira, data do débito, data de disponibilização, praça "SCPC SAO PAULO", UF). **`NET-146-TIT-PROT` vazio apesar dos 7 protestos conhecidos** — não prometer protesto. Vem junto síntese RFB com sócios e contatos (descartada) e `decisaoNegociarCliente: false` (não usado) | `88-pj.json` |
| 2026-10-07 | #62 CCF PJ | mesmo CNPJ | 500 / `success: false` | 13,0 s | R$ 0,00 | "Não foi possível concluir esta consulta no momento" | `62-pj.json` |
| 2026-10-07 | #119 Quod Cadastral PJ | mesmo CNPJ | 200 / success | 1,4 s | R$ 0,79 | `ReportPJResponseEx.Response.Records.ReportPJOutput[0].BestInfo`: razão, fantasia, `CompanyStatus`, fundação, endereço + 5 no histórico, telefones e e-mails com `DateLastSeen`; `Partner` com sócios (CPF, %, desde quando) | `119-pj.json` |
| 2026-10-07 | #57 Define Limite Premium + Restrições dos Sócios PJ | mesmo CNPJ | 500 / `success: false` | 0,9 s | R$ 0,00 | mesmo erro genérico | `57-pj.json` |
| 2026-10-07 | #49 SCPC Net + Protesto + Score PF | CPF do dono | 200 / success | 2,8 s | R$ 0,89 | `score.valor = "371"` (**string**), `score.mensagem = "REGULAR"`; `credito` sem `NET-300`/`NET-301` (nada consta) e `NET-146-TIT-PROT` vazio; `SINTESE-PF` com nome, CPF, nascimento (descartados) | `49-pf.json` |
| 2026-10-07 | #55 CCF PF | CPF do dono | 500 / `success: false` | 2,1 s | R$ 0,00 | mesmo erro genérico | `55-pf.json` |
| 2026-10-07 | #83 Classe Econômica e Renda PF | CPF do dono | 200 / success | 0,7 s | R$ 0,12 | **vazio:** `renda_presumida: null`, `renda_familiar: 0`, `classe_economica: "X"`, só `fonte_renda` preenchido; vem junto síntese (nome, RG, sexo) | `83-pf.json` |
| 2026-10-07 | #118 Quod Cadastral PF | CPF do dono | 200 / success | 0,7 s | R$ 0,59 | `QuodReportResponseEx...Record[0].BestInfo`: `CPFStatus`, nome + histórico, `DOB`, idade, gênero, endereço/telefone/e-mail com `DateLastSeen`; `EnterpriseData.Partnerships` (empresas do titular) | `118-pf.json` |
| 2026-10-07 | `consulta:smoke-fonte credito_score_pf` (fonte do sistema, #49) | CPF do dono | 200 / success | — | R$ 0,89 | ponta a ponta pela `CreditoScorePfFonte`: Negativa, score 371 "Regular", `billable: true`, preço 0,89; bloco sem dado cadastral | `smoke-fonte-credito_score_pf.txt` |

### Conclusão do smoke de crédito (2026-10-07, R$ 4,57 conferido no `/faturamento` do dia UTC 2026-10-08: #49 ×2, #88, #118, #119, #83; `nao_cobradas.com_erro` = 4, os três acima + o #186 da manhã)

- **No ar:** `credito_score_pf` (#49), `credito_score_pj` (#88), `cadastro_quod` (#118/#119).
- **Não construídas:** `cheque_sem_fundo` (#55/#62) e `restricoes_socios_pj` (#57) — erro 500 da
  origem, formato desconhecido; `renda_presumida` (#83) — resposta vazia num CPF ativo e sócio de
  empresa. Perguntar à Sollos antes de gastar de novo (a CCF falhou nas duas pontas, PF e PJ).
- O #88 não trouxe protesto para um CNPJ com 7 protestos: a `NET-146` não é fonte de protesto.
| 2026-10-07 | #83 Classe Econômica e Renda PF | CPF de terceiro indicado pelo Felipe | 200 / success | 1,1 s | R$ 0,12 | **vazio de novo:** `renda_presumida: null`, `renda_familiar: "0"`, `classe_economica: "X"`, só `fonte_renda` ("AUTÔNOMO"). 2 de 2 vazios — **fonte suspeita, não vender**; perguntar à Sollos | `sollos-credito-20261007/83-pf-terceiro.json` |
| 2026-10-07 | #83 Classe Econômica e Renda PF | 2º CPF de terceiro indicado pelo Felipe | 200 / success | 1,0 s | R$ 0,12 | **com dado:** `classe_economica: "A"`, `renda_presumida: "28161"`, `renda_familiar: "65908"` (strings, reais sem centavos), `fonte_renda`, `profissao` preenchida. 1 de 3 com dado — a base cobre parte dos CPFs; vazio = classe `X` + renda nula, e é cobrado | `sollos-credito-20261007/83-pf-terceiro-2.json` |
| 2026-10-07 | `consulta:smoke-fonte renda_presumida` (fonte do sistema, #83) | 2º CPF de terceiro (o com dado) | 200 / success | — | R$ 0,12 | ponta a ponta pela `RendaPresumidaFonte`: Positiva, classe A, rendas em reais, `billable: true`, preço 0,12; sem `sintese` no bloco | `sollos-credito-20261007/smoke-fonte-renda_presumida.txt` |

### R4 — relatório do inquilino, pedido #4 (2026-10-08)

| Data | Chamada | Alvo | HTTP / status | Tempo | Custo | Observado | Arquivo |
|---|---|---|---|---|---|---|---|
| 2026-10-08 | #118 Quod Cadastral PF (`cadastro_quod`, lote 872) | CPF do dono | 200 / success | lote 2 s | R$ 0,59 | identificação: nome e nascimento lidos e conferidos na Receita | — |
| 2026-10-08 | #49 Score PF (`credito_score_pf`, lote 874) | CPF do dono | 200 / success | lote 47 s (5 fontes) | R$ 0,89 | Negativa, score 371 "Regular" — igual ao de 2026-10-07 | — |
| 2026-10-08 | #83 Renda PF (`renda_presumida`, lote 874) | CPF do dono | 200 / success | idem | R$ 0,12 | vazio de novo (sem renda estimada) | — |
| 2026-10-08 | resumo de protestos (`protestos_resumo`, lote 874) | CPF do dono | 200 / success | idem | R$ 0,28 | Negativa; protesto com datas não pedido | — |
| 2026-10-08 | CADIN Nacional (`cadin_nacional`, lote 874) | CPF do dono | 200 / success | idem | R$ 0,19 | Negativa | — |


## Verificação local para a spec do Completo — 2026-10-08

Leitura do catálogo runtime, sem executar `consultar()`: `credito_score_pf`, `credito_score_pj`,
`renda_presumida` e `cadastro_quod` com classes registradas e disponíveis; `cheque_sem_fundo` e
`restricoes_socios_pj` sem classe/disponibilidade. `CustoFonte::de`: R$ 0,89 / R$ 1,29 /
R$ 0,12 / R$ 0,79 (Quod conserva a tabela pelo maior custo, não o custo real de PF).
Nenhuma chamada ao provedor, nenhum consumo/custo pago novo e nenhuma nova homologação externa.
Provas de resposta permanecem nos smokes datados acima. Produto apenas especificado em
[`R1 §4.4`](../../produtos/relatorios/r1-pessoa-empresa.md).

## Validação local — R1 Completo (2026-10-08, sem consumo)

- Fixtures existentes reutilizadas, score zero preservado no normalizer e distinto de ausente; R1 Completo consome as chaves já publicadas. 173 testes/767 asserções de relatórios + score, PDFs PF/PJ e visual claro/escuro aprovados. **R$ 0,00 de novas chamadas: nenhum smoke externo feito.** As provas pagas anteriores permanecem as mesmas; isto não é homologação adicional da origem.

## 2026-10-14 — Apresentação de CADIN no relatório (sem chamada paga)

Pedido HIDRATOP #7, fonte `cadin_nacional`: resposta já armazenada com uma inscrição, total R$ 6.011,53, situação “Em cobrança”. Tela e PDF destacam o achado e mantêm origem agregada privada; lista PGFN negativa não prova parcelamento. Regressão sintética e revisão do PDF local registradas no README de Relatórios. Custo incremental de provedor/IA nesta revisão: R$ 0; nenhuma nova consulta ou homologação do endpoint.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/sollos-catalogo-20261007` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/sollos-catalogo-20261007`.
- `assets-privados/smokes/sollos-credito-20261007` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/sollos-credito-20261007`.

## 2026-11-11 — #39 (protestos resumo PF) DESATIVADA na nossa conta · R$ 0,00 de origem

Lote **#1110**, chamada da API pela conta 115 (L.M. Corretora), alvo CPF do cliente dela.
`POST /consultas/executar/39` → **HTTP 400** com `resultados.error = "Esta consulta está
desativada."`. Nada cobrado pela Sollos (`billable: false`; `provedor_custos` sem linha nova) —
**R$ 0,00 de custo de origem nesta descoberta**, que é por isso que ela cabe aqui sem autorização
de gasto.

O que a medição provou, além do estado da #39:

- o `400` da Sollos **não é sempre sobre o alvo**. Era classificado como `erro_participante` (não
  estorna) e o cliente pagou R$ 1,49 pela nossa configuração. Contrato corrigido no
  [README §5](README.md#5-códigos-e-cobrança);
- a **#40 (PJ)** não foi retestada nesta data. A última prova dela é o `200` de 08/10/2026.

Nenhuma chamada paga foi feita para confirmar a #40 — fazê-lo custaria R$ 0,28 e depende de
autorização.

## 2026-11-11 (2º) — a #40 (PJ) TAMBÉM está desativada · R$ 0,00 de origem

Smoke autorizado pelo Felipe no mesmo dia, uma chamada, alvo **CNPJ da casa**
(`63112970000107`): `POST /consultas/executar/40` → `{"message":"Esta consulta está desativada."}`,
**HTTP 400**. Custo real: **R$ 0,00** (a Sollos não cobra erro) — a autorização previa R$ 0,28 e
nada foi gasto.

🔴 **`protestos_resumo` está morta nos DOIS caminhos**: #39 (PF) e #40 (PJ). A última prova positiva
da #40 é o `200` de 08/10/2026, então o desligamento é posterior a essa data e não tem aviso nosso.
A irmã **#217** (`protestos`, R$ 1,80, COM datas) **não foi testada** — custaria R$ 1,80 e exige
autorização própria; sua última prova é o `200` de 20/10/2026.

Confirmado na mesma corrida que a classificação nova está em produção: a resposta voltou como
`fatal` (estornável) com a mensagem da origem preservada, em vez do `erro_participante` que retinha
o dinheiro.

**Impacto além da API:** o R1/R4 compõem o pedido com `protestos_resumo` e só acionam a irmã com
datas quando o resumo dá POSITIVA (`ExecutarRelatorioInquilino::processos`,
`RelatorioPedidoService`). Com o resumo morto, o relatório cobra a linha (hoje estornada) e **nunca
chega à #217** — nenhum protesto é verificado. Decisão pendente: pausar `protestos_resumo` por env,
trocar a composição do relatório pela irmã, ou religar no painel da Sollos.

### Fechamento e o que o catálogo da conta provou (de graça)

`GET /consultas` — **gratuito** (§4 do contrato) e decisivo: a conta lista **72** consultas e
**nem a #39 nem a #40 estão nela**. A irmã **#217** está, com
`status: em_producao`, `price: 1.8`, `parametros: ["cpfCnpj"]`, sem limite diário ou mensal. Não
era instabilidade: as duas do resumo saíram do nosso contrato.

🔴 **Lição para a próxima:** antes de pagar para descobrir se uma consulta da Sollos morreu,
perguntar ao catálogo. Custaria R$ 0,00 e teria respondido pelas duas de uma vez — a sondagem paga
da #40 só confirmou o que a lista já dizia.

`protestos_resumo` ficou **fechada à mão** (`IntegracaoStatus` `manutencao`, `origem: manual`) em
11/11/2026, com a mensagem apontando a consulta completa. Fechamento por linha de admin e não por
`CONSULTAS_FONTES_PAUSADAS`: não mexe no `.env`, não exige `config:cache` nem restart de worker,
vale também para o insumo gratuito, e reabre em `/app/admin/fontes` quando a origem religar.
Conferido depois de fechar: fora de `chavesDisponiveis()` (logo, 602 na API e card fora da vitrine,
sem cobrar), com a irmã `protestos` ainda dentro.


### Decisão tomada em 11/11/2026 (Felipe): a irmã #217 entra DIRETO no R1/R4

A pendência de cima está fechada, e não foi nenhuma das três saídas que ela listava: em vez de
pausar por env ou esperar a Sollos religar, `relatorios.composicao.protestos` virou **cadeia de
reserva** — `protestos` → `protestos_resumo` → `cenprot_sp_protestos` —, e a primeira disponível
entra. Hoje é a **#217** (R$ 1,80 de custo, COM a data de cada título), em CPF e CNPJ, no R1, no
Completo e no R4.

- **O que isso custa:** +R$ 1,52 por alvo limpo, que antes a cascata economizava. O que se compra
  com isso é um laudo que não omite o tema: com o resumo morto, a cascata não acionava nada e o
  protesto saía do relatório **sem cobrar e sem declarar**.
- **A cascata não morreu, ficou dormente.** `GerarRelatorioJob` (~linhas 468–477) segue guardada por
  `algumLoteTem('protestos_resumo')`: como o lote principal não leva mais o resumo, ela não dispara
  — ninguém paga a de datas duas vezes. Se a Sollos religar #39/#40, basta reordenar a cadeia.
- **A API não encadeia** (decisão de 08/11, intacta): quem paga decide gastar. E a
  `protestos-resumo` foi **fechada como endpoint** no mesmo dia (`integravel() = false`): card
  publicado com o motivo, rota fora, igual a ES/PR/PI na CND estadual.
- Prova: `tests/Feature/Relatorios/ComposicaoEssencialTest.php` (cadeia, reserva e a cortada
  declarada quando nenhuma está de pé), `RelatorioInquilinoTest`, `ProtestoNoRelatorioTest` (só a de
  datas no lote → uma linha e um gatilho) e `tests/Feature/Api/ProtestosApiTest.php`.

### Estorno do lote #1110 — R$ 1,49 devolvidos em 11/11/2026 13:00

O lote que descobriu o desligamento cobrou antes de a classificação ser corrigida. Devolvido à conta
656 (`credit_transactions` #1439, `consulta_refund`, `source_id = 1110`, saldo depois R$ 93,78) e
comunicado ao integrador por WhatsApp no mesmo dia. ⚠️ O estorno saiu por script, **sem linha em
`admin_action_logs`** — estorno de dinheiro deve sair pelo painel, que grava ator e motivo.


## 2026-11-11 (3º) — #217 (protestos com data) devolvendo `500` na origem · R$ 0,00 de origem

Quem achou foi o integrador da conta 656: lote **#1131** (API, `/v1/consultas/protestos`, CPF, 22:15
SP) fechou com `615` e a mensagem `provedor (produto): passo 1 voltou sem resposta.`

| Quando (SP) | Chamada | Alvo | Resposta | Tempo | Custo |
|---|---|---|---|---|---|
| 22:15–22:16 | #217, 3 tentativas do lote #1131 (`query_execution` 604053/604054) | CPF do cliente | HTTP `500`, `success: false` | ~28 s cada | R$ 0,00 |
| 23:34 | #217, smoke autorizado pelo Felipe (`query_execution` 604138) | CNPJ da casa | HTTP `500`, `status: completed`, `success: false`, `resultados.error` = mesma mensagem | 28,2 s | R$ 0,00 |

- **Não é o alvo nem o contrato:** CPF e CNPJ falham igual, com 1h20 de intervalo, e o
  `GET /consultas` (grátis) segue listando a #217 `em_producao`. O erro é do produto
  `protesto-data-completo` dentro da Sollos. Último `200` nosso na #217: 20/10/2026.
- **Faturamento conferido** (`GET /consultas/faturamento`, grátis): as chamadas aparecem em
  `nao_cobradas.com_erro`, nada cobrado.
- **Dinheiro do cliente:** o `500` é `retry`, então os R$ 4,49 ficaram RETIDOS na pendência #95
  (não estornados, ao contrário do que o cliente entendeu). Estornados em 11/11 23:33 SP por
  decisão do Felipe (`credit_transactions` #1455, saldo depois R$ 91,14). ⚠️ De novo por script
  (`PendenciaService::estornar`), sem linha em `admin_action_logs`.
- 🔴 **Pendente:** chamado na Sollos (mensagem a enviar em 12/11). A fonte foi fechada à mão no
  mesmo dia, ver abaixo.

### Mesmo dia, 23:38 SP — #216 (protesto nacional exclusivo, sem data) também falha · R$ 0,00

Smoke autorizado pelo Felipe para achar substituta provisória da #217. CNPJ da casa, HTTP `500` em
4,3 s (`query_execution` 604140): `Erro ao criar uma atividade. [...] [ERRO] VERIFIQUE O DOCUMENTO E
TESTE NOVAMENTE`. Erro diferente do da #217, não cobrado. Não serve de reserva como está; não
testadas: #142/#143 (bureau) e #35/#36 (provedor 02).

**`protestos` fechada à mão** no mesmo horário (`IntegracaoStatus` `manutencao`, `origem: manual`,
via `IntegracaoStatusEditor`): fora de `chavesDisponiveis()`. Com ela e a resumida fechadas, a
cadeia do R1/R4 cai em `cenprot_sp_protestos`. Reabrir só depois de um smoke `200`.

## 2026-11-13 — #217 e #216 seguem fora; #39/#40 seguem fora do catálogo · R$ 0,00 de origem

Conferência pedida pelo Felipe. Antes, de graça: `GET /consultas` com 72 consultas, sem #39/#40,
#216/#217 `em_producao` (não prova nada, a #217 já aparecia assim com `500`); `GET /consultas/logs`
sem execução de protesto desde os smokes de 11/11. Depois, smokes autorizados pelo Felipe, CNPJ da
casa, `{"cpfCnpj": "63112970000107"}`:

| Quando (SP) | Chamada | Resposta | Tempo | Custo |
|---|---|---|---|---|
| 15:51:09 | #217 (`query_execution` 617609) | HTTP `500`, `success: false`, `resultados.error` = `timeout of 10000ms exceeded` | 10,4 s | R$ 0,00 |
| 15:51:13 | #216 (`query_execution` 617611) | HTTP `500`, `success: false`, mesmo `[ERRO] VERIFIQUE O DOCUMENTO E TESTE NOVAMENTE` de 11/11 | 4,2 s | R$ 0,00 |

- A #217 **mudou de erro**: antes era 28 s sem resposta, agora um timeout de 10 s da própria
  Sollos com o produto dela. Segue quebrada do lado deles.
- `protestos` e `protestos_resumo` seguem fechadas à mão (`manutencao`). Nada reaberto.

## 2026-12-07 — #217 voltou: `200`, nada consta · R$ 1,80 de origem

Smoke autorizado pelo Felipe (para o Kit da escritura da Ficha, que lista protestos do vendedor).
CNPJ da casa, `{"cpfCnpj": "63112970000107"}`, às 12:31:10 SP, `query_execution` 752483:

| Chamada | Resposta | Tempo | Custo |
|---|---|---|---|
| #217 `PROTESTO NACIONAL COMPLETO + DATA` | `success: true`, `product_name: protesto-data-completo`, `num_protestos: 0`, `valor_total: "0,00"`, `dados: []` | 0,8 s (397 ms na origem) | R$ 1,80 |

- O resultado foi lido de graça depois, em `GET /consultas/resultado/{query_execution}` (devolve o
  `response` completo da execução, sem cobrar). Serve para conferir um smoke sem repetir a chamada.
- **`protestos` reaberta** às 12:3x SP pelo `IntegracaoStatusEditor::automatizar` (volta ao breaker
  automático, `operacional`), cumprindo o critério escrito no fechamento de 11/11. `protestos_resumo`
  (#39/#40 fora do contrato) e `cenprot_sp_protestos` (InfoSimples sem saldo) seguem fechadas.
- O status mora num memo estático por processo (`FonteSaudeService::$memoEstados`): worker de pé
  só vê a reabertura depois de `queue:restart`.

## 2026-12-16 — preço do Quod no Investigação Ilimitado

Regressão no app-test do piso de fonte sensível de R$ 1,00 para o cadastro Quod avulso. Nenhum ato ou custo de Sollos.

## 19/12/2026 — Registro de validação local do quadro

Somente dados sintéticos de CPF e CNPJ em `QuodNoQuadroTest`. Nenhuma chamada à Sollos ou cobrança. A validação cobre a leitura de resultados salvos e não altera a homologação do provedor.

## 19/12/2026 — Histórico do piloto

Regressão local em `EstudioTest` com lote sintético sem lista de fontes e com o bloco `cadastro_quod`. A ficha reconheceu a origem. Sem chamada ao provedor e sem cobrança.

## 2026-12-20 — Situação do CPF

Teste local com dados sintéticos em `CardInvestigativaCpfTest` e `FichaPessoaTest`. A consulta privada não classifica o CPF. Sem chamada externa ou cobrança.

## 20/12/2026 — Retirada definitiva dos IDs 39 e 40

Validação **local**, com HTTP simulado e banco de teste. Os dois IDs e os slugs antigos
foram recusados sem envio nem cobrança. A consulta #217 preservou `cpfCnpj`, datas, valor e
cartório na resposta de teste. Pedidos R1 e R4 com resumo positivo gravado não abriram outra
consulta. O titular manteve acesso ao comprovante do lote histórico e outra conta recebeu 404.
Nenhuma consulta real, custo R$ 0,00. Esta verificação não mede disponibilidade da origem.

## 20/12/2026 — Leitura de saúde dos protestos nacionais com data

O GET gratuito de saúde da Ficha mostrou `protestos` operacional sob controle automático, com
aviso de erro HTTP 500 de 11/11 e `desde` de 12/11. Os registros existentes indicavam retorno de
manutenção para operacional em 07/12 e sucesso em 18/12. O [contrato de saúde](../../plataforma/api/relatorios.md#saúde-das-fontes)
passa a omitir os campos do incidente encerrado. A verificação usou a leitura já disponível
e testes locais. Nenhuma nova chamada à Sollos ou emissão. Custo adicional de R$ 0,00.

## 21/12/2026 — Nacional com datas como única opção

Testes locais de composição, saúde da API e históricos confirmaram que R1 e R4 dependem da #217 para protestos e não recorrem à [consulta paulista](../cenprot/smokes.md). Nenhuma chamada ao fornecedor ou emissão. Custo R$ 0,00.

## 23/12/2026: processos PF (#19) e Quod Restritivo + Ações PJ (#34)

Chamadas autorizadas pelo Felipe, para o KYC de empresa. Custo total R$ 5,09.

| Data | Consulta (#/id) | Alvo | HTTP / status | Tempo | Custo | Fato observado | Dump |
|---|---|---|---|---|---|---|---|
| 2026-12-23 | #19 Processos Judiciais Completo PF | CPF com 1 processo no TJCE | 200 / success | 1,3 s | R$ 1,40 | resposta com totais e listas de processos ativos e passivos | `assets-privados/sollos-processos-pf-20261223/` |
| 2026-12-23 | #19 Processos Judiciais Completo PF | CPF com 2 processos no TJSP | 200 / success | 0,8 s | R$ 1,40 | **a Sollos não trouxe os 2 processos conhecidos** | `assets-privados/sollos-processos-pf-20261223/` |
| 2026-12-23 | #19 Processos Judiciais Completo PF | CPF do dono | 200 / success | 0,7 s | R$ 1,40 | resposta no mesmo formato | `assets-privados/sollos-processos-pf-20261223/` |
| 2026-12-23 | #34 Quod Restritivo + Ações PJ | CNPJ do Banco do Brasil | 200 / success | 24,3 s | R$ 0,89 | 970 ações, 3 falências, 9 negativações (R$ 558 mil) e bloco CCF (nada consta); 520 KB | `assets-privados/sollos-processos-pf-20261223/` |
| 29/12/2026 | #128 Serasa PF | CPF do dono | 200 / success | 9,1 s | R$ 4,90 | Nada consta, score 585 | `_referencias/sollos-serasa-spc-20261229/` |
| 29/12/2026 | #149 Serasa PJ | CNPJ sem restrição | 200 / success | 9 s | R$ 5,49 | Sem restrições, score 363 | `_referencias/sollos-serasa-spc-20261229/` |
| 29/12/2026 | #149 Serasa PJ | CNPJ com dívida conhecida | 200 / success | 8,8 s | R$ 5,49 | Score 2, 2 REFIN e 4 protestos, valores arredondados. Ficaram de fora 2 dívidas vistas apenas na Boa Vista. Cobertura do SPC não comprovada. | `_referencias/sollos-serasa-spc-20261229/` |
