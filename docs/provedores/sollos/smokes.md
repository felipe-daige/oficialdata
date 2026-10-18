---
status: pendente
atualizado: 2026-10-14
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
