---
status: concluido
atualizado: 2026-07-31
owner: OficialData
tags: [produtos, score-fiscal, credito-reforma-fundamentacao-legal]
---

# Score de Crédito IBS/CBS — Fundamentação Legal e Fontes

> Documento-companheiro de [credito-reforma.md](credito-reforma.md) (a spec de *como funciona*).
> Aqui está **a base legal** e **a orientação/fontes** usadas para modelar a aplicação da
> Reforma Tributária ao crédito. Serve para o contador/jurídico **auditar a interpretação**,
> não só os números.
>
> **Separação importante:** este doc distingue, em cada ponto, **o que é texto de lei** (citável)
> de **o que é premissa de modelagem do produto** (parametrizável, NÃO é lei). Onde houver dúvida
> de número de artigo, o texto oficial prevalece — link na seção Fontes.

---

## 1. Hierarquia normativa aplicável

| Norma | Papel |
|---|---|
| **EC 132/2023** | Emenda constitucional que cria a Reforma Tributária do consumo (IBS + CBS + IS) e manteve o Simples Nacional como regime favorecido |
| **LC 214/2025** | Lei Complementar que **regulamenta** IBS, CBS e IS — é a fonte central deste produto |
| **LC 225/2026** | Define **devedor contumaz** (usada na sinalização de recolhimento incerto) |
| **LC 227/2026** (ex-PLP 108/24, sancionada 13/jan/2026) | Institui o **Comitê Gestor do IBS** (CG-IBS), regras de contencioso/ITCMD e **altera a LC 214/2025**. ⚠️ Impacto pontual sobre os arts. de crédito (27/47/48) deve ser conferido no texto consolidado antes de citar número de artigo |
| **Decreto 12.955/2026** (30/abr/2026) | **Regulamento da CBS** (RFB) — detalha split payment (escalonado/opcional, 12 arranjos de pagamento) e a apropriação de crédito (operação tributada + doc. fiscal idôneo + extinção do débito). **Não fixa alíquotas** |
| **Resolução CG-IBS nº 6/2026** (30/abr/2026) | **Regulamento do IBS** — contraparte do Decreto 12.955 no lado do IBS |

Texto oficial da LC 214/2025: https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp214.htm
Texto oficial da LC 227/2026: https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp227.htm

> **Nota (jul/2026):** os regulamentos infralegais **deixaram de estar "em construção"** — foram
> publicados em 30/abr/2026 (Decreto 12.955/2026 para a CBS; Resolução CG-IBS nº 6/2026 para o
> IBS). Eles **confirmam** a modelagem deste produto: o regulamento condiciona a apropriação do
> crédito a (1) operação anterior tributada, (2) documento fiscal idôneo e (3) **extinção do débito
> correspondente** — exatamente a Regra 1 (seção 2). O split payment, mecanismo que satisfaz o
> requisito (3), foi regulamentado como **escalonado e a princípio opcional**, sem data única de
> aplicação universal — reforçando por que o produto trata recolhimento como **flag**, não desconto
> em R$. As **alíquotas continuam fora dos regulamentos** (fixadas por Resolução do Senado).

---

## 2. Regra 1 — Crédito condicionado à extinção do débito (o coração da mudança)

**O que diz a lei (LC 214/2025):**

- **Art. 47** — o contribuinte sujeito ao **regime regular** pode apropriar créditos de IBS e CBS
  quando ocorrer a **extinção dos débitos** (por qualquer modalidade do art. 27), relativos às
  operações em que seja **adquirente**.
- **Art. 27** — modalidades de extinção do débito que habilitam o crédito:
  1. compensação com créditos de IBS/CBS do contribuinte;
  2. **pagamento pelo contribuinte** (fornecedor);
  3. **recolhimento na liquidação financeira da operação** — *split payment*;
  4. **recolhimento pelo adquirente**;
  5. pagamento por responsável legal.
- **Art. 48** — a exigência de extinção é **dispensada** para apropriar o crédito **quando NÃO
  aplicado** o split payment (art. 27, III) nem o recolhimento pelo adquirente (art. 27, IV).

**Leitura prática (a nuance que importa):** a regra "só credita se foi recolhido" **não é
universal**. Ela "morde" principalmente nas operações com **split payment** ou **recolhimento pelo
adquirente**. Fora dessas hipóteses, o art. 48 dispensa a comprovação e o crédito é permitido.

**Como o produto trata isso:** por isso o recolhimento entra como **sinalização** ("recolhimento
incerto"), não como desconto em R$. O risco de recolhimento é mais material a partir de **2027**,
quando o split payment passa a operar. Ver seção 3.6 da spec.

---

## 3. Regra 2 — O regime do fornecedor determina quanto crédito ele gera

**O que diz a lei / regulamentação (LC 214/2025, capítulo do Simples Nacional):**

O optante do Simples Nacional tem **duas opções** quanto a IBS/CBS (escolha semestral):

| Opção | Como recolhe IBS/CBS | Crédito que transfere ao cliente (regime regular) |
|---|---|---|
| **Regime unificado** (dentro do DAS) | alíquota reduzida do Simples, dentro da guia única | **Reduzido** — limitado ao valor embutido no DAS |
| **Regime híbrido** (IBS/CBS fora do DAS) | alíquotas do regime regular, não-cumulativo | **Integral** — destaca o imposto cheio na nota |

- **Regime Normal** (Lucro Real/Presumido): não-cumulatividade plena → transfere **crédito integral**.
- **MEI**: não destaca IBS/CBS no formato que gera crédito → **não gera crédito** ao adquirente.

> **Premissa de modelagem (NÃO é lei):** o produto usa um **fator** por regime. Regime Normal =
> 1,0; MEI = 0,0; Simples **unificado** (sem opção pelo híbrido) = **0,15** (estimativa do crédito
> embutido no DAS — a lei limita o crédito ao IBS/CBS pago no DAS, "menor que a alíquota cheia";
> ~3,5–4% da receita / IVA pleno ~28% ≈ 0,15 — estimativa do contador, varia por Anexo/faixa). O **0,15 é parâmetro**,
> não número da lei — vive em `config('reforma.fator_simples_sem_opcao')`, revisto conforme a
> regulamentação fechar o percentual. Simples **com** opção pelo híbrido → fator 1,0 (mas **sem
> fonte de dado da opção semestral hoje**, todo Simples cai no fator reduzido).

---

## 4. Regra 3 — Split payment garante a extinção (art. 27, III)

O split payment separa o imposto no momento da liquidação financeira e o recolhe direto ao fisco —
é uma das modalidades de extinção do art. 27. Estreia **2027**, de forma escalonada e a princípio
opcional, restrito a operações entre empresas. Quando aplicado, a extinção do art. 47 fica
automaticamente satisfeita → crédito liberado. É a fonte de dado que, no futuro, fecha a lacuna de
"recolhimento confirmado" hoje inexistente.

---

## 5. Regra 4 — Devedor contumaz (LC 225/2026)

Reforça o risco de não-recolhimento. Define como devedor contumaz, cumulativamente, a PJ que: tem
débitos federais ≥ R$ 15 milhões; dívida ativa superior a 100% do patrimônio líquido; e inadimplência
em 4+ períodos de apuração. Fornecedor nessa condição → recolhimento incerto → **flag** no produto
(não desconto em R$).

---

## 6. Linha do tempo da transição (para datar a alíquota de referência)

| Período | Estado |
|---|---|
| 2026 | Fase de teste (IBS/CBS em alíquotas simbólicas; NF-e já com campos IBS/CBS) |
| 2027 | CBS plena; início do split payment |
| 2029–2032 | IBS em transição (substituição gradual de ICMS/ISS) |
| 2033 | Fim de ICMS/ISS; IBS/CBS plenos |

> **Alíquota de referência do IVA pleno = ~28%** — estimativa de trabalho (orientação do contador;
> o IVA tem variação). A **trava legal mínima** da soma IBS+CBS é 26,5% (LC 214/2025 art. 18;
> estimativa oficial do Min. Fazenda: IBS 17,7% + CBS 8,8%). A definitiva é fixada/revisada
> anualmente por Resolução do Senado (cálculo do TCU). Tabela por ano de transição em
> `aliquotas_por_fase` (premissa derivada: CBS 8,8% + IBS rampando). Parametrizável em
> `config('reforma.aliquota_referencia')`; na transição, usar a alíquota da fase. Serve para
> **dimensionar risco**, não para apurar imposto.

---

## 7. Mapa: regra legal → modelagem no produto

| Regra legal | Base | Como o produto aplica | Onde no código |
|---|---|---|---|
| Crédito do adquirente exige extinção do débito | LC 214/2025 art. 47 + 27 | Recolhimento vira **flag** "incerto", não R$ | `RiskScoreService` (overlay) + spec §3.6 |
| Condição dispensada fora de split/adquirente | LC 214/2025 art. 48 | Por isso não descontamos o recolhimento em R$ | spec §7 (limitação 1) |
| Regime do fornecedor define o crédito | LC 214/2025 (cap. Simples) + EC 132/2023 | **Fator por regime** (1,0 / 0,15 / 0,0) | `fatorCreditoRegime()` |
| Simples híbrido transfere crédito integral | LC 214/2025 (cap. Simples) | Fator 1,0 quando há opção — ⚠️ **não implementado** (sem fonte da opção) | `fatorCreditoRegime()` |
| Split payment como extinção | LC 214/2025 art. 27, III | Fonte futura de "recolhimento confirmado" | spec §7 (limitação 1) |
| Devedor contumaz | LC 225/2026 | Flag de recolhimento incerto | spec §3.6 |

---

## 8. O que é lei × o que é premissa nossa (resumo para o auditor)

**É lei (citável, conferível no Planalto):**
- Crédito condicionado à extinção do débito (art. 47 + art. 27), com dispensa do art. 48.
- Simples com regime unificado (crédito reduzido) vs. híbrido (crédito integral), escolha semestral.
- MEI não gera crédito ao adquirente nos termos que geram não-cumulatividade.
- Devedor contumaz (LC 225/2026).

**É premissa de modelagem (parametrizável, NÃO é lei) — pode mudar:**
- Fator do Simples unificado = **0,15** (crédito embutido no DAS; varia por Anexo/faixa).
- Alíquota de referência (IVA pleno) = **~28%** (estimativa de trabalho — orientação do contador; IVA varia. Trava legal mínima 26,5%, LC 214/2025 art. 18; IBS 17,7% + CBS 8,8%) + tabela por ano de transição.
- Tratar recolhimento como **flag**, não como desconto em R$ (escolha de produto, alinhada ao art. 48).

---

## 9. Fontes / orientação usada

Pesquisa que embasou a interpretação (além do texto oficial da LC 214/2025):

| Fonte | O que embasa |
|---|---|
| [LC 214/2025 — Planalto (texto oficial)](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp214.htm) | Arts. 27, 47, 48 — extinção e crédito |
| [LC 227/2026 — Planalto (texto oficial)](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp227.htm) | Comitê Gestor do IBS; alterações na LC 214/2025 |
| [Regulamentos IBS/CBS publicados 30/abr/2026 — Cescon Barrieu](https://cesconbarrieu.com.br/publicados-os-regulamentos-do-ibs-e-cbs-alguns-pontos-relevantes/) | Crédito condicionado (operação tributada + doc. idôneo + extinção); alíquotas fora do regulamento |
| [Decreto 12.955/2026 e o split payment — Radar da Reforma](https://radardareformatributaria.com/decreto-12955-2026-cbs-split-payment-o-que-muda/) | Split payment escalonado/opcional; 12 arranjos de pagamento |
| [Direito ao crédito de IBS e CBS — Conjur](https://www.conjur.com.br/2026-mai-18/direito-ao-credito-de-ibs-e-cbs-no-contexto-da-reforma-tributaria/) | Condicionamento do crédito; regime regular |
| [O efetivo recolhimento como condição para creditamento — NetCPA](https://netcpa.com.br/colunas/o-efetivo-recolhimento-como-condicao-para-creditamento-do-ibs-e-da-cbs/24030) | Recolhimento como condição do crédito |
| [Regulamento IBS/CBS — Ministério da Fazenda](https://www.gov.br/fazenda/pt-br/assuntos/noticias/2026/abril/regulamento-detalha-as-regras-que-apresentam-sistema-mais-simples-transparente-e-previsivel-para-cidadaos-e-empresas) | Regras gerais do regulamento |
| [Como o split payment vai funcionar — Finsiders](https://finsidersbrasil.com.br/regulamentacao/split-payment-2027-regulamento-cbs-ibs-reforma-tributaria/) | Split payment 2027, escalonado/opcional |
| [Crédito IBS/CBS no Simples Nacional — Conjur](https://www.conjur.com.br/2026-jun-09/o-direito-ao-credito-do-ibs-cbs-nas-autuacoes-das-empresas-enquadradas-no-simples-nacional/) | Crédito gerado pelo Simples |
| [Regime híbrido do Simples — Escola Superior](https://escolasuperioresn.com.br/regime-hibrido-simples-nacional-ibs-cbs/) | Opção unificado × híbrido, escolha semestral |
| [Devedor contumaz LC 225/2026 — Barbieri Advogados](https://www.barbieriadvogados.com/devedor-contumaz/) | Critérios cumulativos do devedor contumaz |

---

## 10. Disclaimer

Este documento é **modelagem de produto para sinalização de risco**, não parecer jurídico nem
orientação fiscal. Os números de artigo devem ser conferidos no texto oficial consolidado da LC
214/2025 (regulamentação ainda em evolução). As premissas (fator do Simples, alíquota de referência)
são parametrizáveis e devem ser revisadas com a regulamentação infralegal e com o contador
responsável. O produto **prevê risco de crédito**; não substitui a apuração fiscal.
