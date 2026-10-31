---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, origem, sefaz-pr, cnd-estadual, caminho-proprio]
---

# SEFA-PR — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional](catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual](certidao-debitos.md): contrato da API JSON medido em 31/10/2026, só por GET público.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Nenhuma emissão ainda.**

## Contrato e autoridade

Origem institucional: Secretaria de Estado da Fazenda do Paraná, portal **CDW**
(`cdwfazenda.paas.pr.gov.br/cdwportal`), SPA Vue sobre API JSON. A chave comercial continua
**`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto, o preço ou a cota.

Provider no registry: `sefaz_pr_cnd`. Fonte: `CndEstadualDiretaPrFonte`, **fora do `FonteRegistry`**
— quem a devolve é o `CaminhoDiretoResolver::efetiva()` para alvo `uf=PR`, com o gate aberto.

🟢 **A melhor API de UF nenhuma.** JSON de ponta a ponta com envelope `ack`, dedup por **booleano**
em vez de tela intermediária, endpoint próprio para o desfecho Positiva, e `429` com
`x-ratelimit-reset` — a origem **diz** a cadência em vez de nos deixar adivinhar, ao contrário de MT.

🔴 **E o captcha mais caro do catálogo: reCAPTCHA Enterprise v3, por score.** O shell SPA não mostra
captcha porque ele é invisível. **Exige saída residencial**: do IP de datacenter o token é bem
formado e reprovado, porque o `createAssessment` da origem julga a reputação do egresso — lição
medida no Projudi do TJPR, o **mesmo estado**. Custo ~R$ 0,02 o token, contra ~R$ 0,24 da revenda.

🔴 **Gate `cnd_estadual_direta_pr` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

## Próximos passos e manutenção

- [x] Contrato da API mapeado por GET público em bundle JS (31/10/2026), R$ 0, nenhum POST.
- [x] Faixa de custo decidida: solucionador pago cabe, porque o ato sai abaixo da revenda (regra de 31/10/2026).
- [x] `CapSolver::resolverRecaptchaV3Enterprise` criado, com saída residencial obrigatória.
- [x] Fonte, provider, ramo no resolver, gate fechado e **20 testes offline** (31/10/2026).
- [ ] 🔴 **Primeiro ato: não feito.** Falta o OK do Felipe por chamada. Sem ele não há desfecho, PDF, tempo nem taxa de aceitação do token.
- [ ] Confirmar as HIPÓTESES do contrato no 1º ato: os valores de `tipoCertidao`, qual id o `certidaoExportar/{id}/arquivo` espera, e a regex do restritivo.
- [ ] Parametrizar o tempo em `consultas.tempos_fontes.cnd_estadual.sefaz_pr_cnd`.
- [ ] Medir os desfechos **Positiva** (que tem endpoint próprio, `certidaoPositivaAutomatica`) e **restritivo**.

## Log

- 2026-10-31 — Diretório aberto. API mapeada por GET público em bundle JS, sem um POST: o "sem
  captcha visível" que a spec afirmava era falso — é reCAPTCHA **Enterprise v3 invisível**. Caminho
  próprio escrito com o gate FECHADO: provider, fonte, ramo do resolver, método novo de solver
  Enterprise v3 e 20 testes sem rede. **Nenhuma certidão emitida**, nenhum preço, cota ou
  disponibilidade alterados.
