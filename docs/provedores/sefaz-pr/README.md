---
status: congelado
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, origem, sefaz-pr, cnd-estadual, caminho-proprio]
---

# SEFA-PR — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional](catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual](certidao-debitos.md): contrato da API JSON medido em 31/10/2026, só por GET público.
- [Smokes](smokes.md): ledger append-only de atos na origem. 🟡 **Certidão emitida em 31/10/2026, sem o PDF.**

## Contrato e autoridade

Origem institucional: Secretaria de Estado da Fazenda do Paraná, portal **CDW**
(`cdwfazenda.paas.pr.gov.br/cdwportal`), SPA Vue sobre API JSON. A chave comercial continua
**`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto, o preço ou a cota.

Provider no registry: `sefaz_pr_cnd`. Fonte: `CndEstadualDiretaPrFonte`, **fora do `FonteRegistry`**
— quem a devolve é o `CaminhoDiretoResolver::efetiva()` para alvo `uf=PR`, com o gate aberto.

🟢 **A melhor API de UF nenhuma.** JSON de ponta a ponta com envelope `ack`, dedup por **booleano**
em vez de tela intermediária, endpoint próprio para o desfecho Positiva, e `429` com
`x-ratelimit-reset` — a origem **diz** a cadência em vez de nos deixar adivinhar, ao contrário de MT.

🔴 **E o captcha mais caro do catálogo: reCAPTCHA Enterprise v3, por score** (~R$ 0,02 o token,
contra ~R$ 0,24 da revenda). O shell SPA não mostra captcha porque ele é invisível.

🟢 **O token sai sem proxy, e a origem ACEITA** — medido no ato de 31/10/2026, de primeira. A
exigência de saída residencial que eu havia escrito era extrapolação do Projudi do TJPR (`.jus.br`),
e caiu.

🔴 **Mas a certidão veio sem o PDF**, e isso segura o gate: `certidaoExportar` não aceita o
`numeroCertidao`, e as datas têm outro nome na resposta. Falta **um** ato para fechar — o provider
já guarda o objeto da origem em disco para que esse ato resolva sem adivinhação.

⛔ **A frente do PR está CONGELADA desde 31/10/2026.** No terceiro ato a origem devolveu `403`
dizendo que *"seu computador ou rede pode estar enviando consultas automatizadas"* — a recusa
antiautomação, em palavras. Dois atos passaram, o terceiro não. Continuar exigiria ajustar cadência,
variar token ou trocar egresso **para passar de uma recusa explícita**, o que é burlar a verificação
em vez de cumpri-la. Decisão de seguir ou não é do Felipe; o caminho recomendado é **pedir acesso à
SEFA-PR** ou **seguir na revenda**. Ver [ledger](smokes.md).

🔴 **Gate `cnd_estadual_direta_pr` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

## Próximos passos e manutenção

- [x] Contrato da API mapeado por GET público em bundle JS (31/10/2026), R$ 0, nenhum POST.
- [x] Faixa de custo decidida: solucionador pago cabe, porque o ato sai abaixo da revenda (regra de 31/10/2026).
- [x] `CapSolver::resolverRecaptchaV3Enterprise` criado, com saída residencial obrigatória.
- [x] Fonte, provider, ramo no resolver, gate fechado e **24 testes offline** (31/10/2026).
- [x] 🟡 **Primeiro ato em 31/10/2026** (executado pelo Felipe): certidão NEGATIVA nº 40727028-20, 8,5 s, R$ 0,0200, token aceito sem proxy e de primeira — ver [ledger](smokes.md).
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_pr_cnd` (8,5 s, 1 amostra).
- [x] Datas resolvidas contra o objeto real (`emissao`/`validade`, ISO 8601, lidas no fuso de São Paulo).
- [ ] ⛔ **CONGELADO: o PDF segue sem vir e a origem passou a recusar o acesso como automatizado.** Não há próximo ato planejado.
- [ ] Exercitar o caminho **assíncrono** (`tokenRequisicao` + polling): o ato de 31/10 saiu síncrono e aquele ramo nunca rodou contra a origem.
- [ ] Medir os desfechos **Positiva** (que tem endpoint próprio, `certidaoPositivaAutomatica`) e **restritivo**.

## Log

- 2026-10-31 — Revisão do risco indicado na frente AC: fonte implementa `FonteNaoIdempotente`.
  Teste do job real com transporte/solver falsos confirma uma tentativa e um token, sem pendência,
  após 403 ou resposta perdida. 32 testes/99 asserções no arquivo PR. Nenhum ato/gate alterado.

- 2026-10-31 — 🟡 **PR emitiu, mas sem o documento.** Certidão 40727028-20, NEGATIVA, 8,5 s,
  R$ 0,0200, com o token aceito **sem proxy** — o que derrubou a exigência de saída residencial que
  eu havia extrapolado do TJPR. Faltam o PDF (o `certidaoExportar` não aceita o número da certidão)
  e as datas (nomes reais desconhecidos). Gate FECHADO, e agora por um motivo concreto: certidão sem
  PDF não é entrega.
- 2026-10-31 — Diretório aberto. API mapeada por GET público em bundle JS, sem um POST: o "sem
  captcha visível" que a spec afirmava era falso — é reCAPTCHA **Enterprise v3 invisível**. Caminho
  próprio escrito com o gate FECHADO: provider, fonte, ramo do resolver, método novo de solver
  Enterprise v3 e 20 testes sem rede. **Nenhuma certidão emitida**, nenhum preço, cota ou
  disponibilidade alterados.
