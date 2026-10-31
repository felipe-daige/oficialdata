---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, origem, sefaz-mt, cnd-estadual, caminho-proprio]
---

# SEFAZ-MT — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [CND estadual](certidao-debitos.md): contrato do servlet público medido em 30/10/2026, incluindo o gate de captcha que abre de graça.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Nenhuma emissão ainda.**

## Contrato e autoridade

Origem institucional: Secretaria de Estado de Fazenda de Mato Grosso, servlet GeneXus
(`www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto`). A chave comercial continua
**`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto, o preço ou a cota.

Provider no registry: `sefaz_mt_cnd` (gratuito; `billable: false`, `price: 0`). Fonte:
`CndEstadualDiretaMtFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=MT`, quando o gate está aberto.

🟢 **A melhor UF com captcha, e a única que sai de graça.** O portal fica atrás de um gate que, no
navegador, roda Cloudflare Turnstile e cai para reCAPTCHA v3 — os dois pagos. O mesmo serviço aceita
**Altcha**, que é prova de trabalho: a origem manda um desafio assinado e quem resolve é a nossa CPU,
em ~100 ms. Medido e provado em 30/10/2026.

🔴 **Gate `cnd_estadual_direta_mt` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

## Próximos passos e manutenção

- [x] Contrato do servlet e do gate mapeado por GET público (30/10/2026).
- [x] ✅ **O gate abre em HTTP puro**: `validate` com `provider: altcha` respondeu `{"valid":true}` e liberou o formulário real — R$ 0, sem emissão, com OK do Felipe.
- [x] Fonte, provider, ramo no resolver, gate fechado e 20 testes offline (30/10/2026).
- [ ] 🔴 **Primeiro ato: autorizado em 30/10 e NÃO concretizado.** As duas tentativas pararam no gate, com o ASM recusando o desafio (`Request Rejected`/`429`) para o cliente HTTP da aplicação, enquanto o `curl` do mesmo contêiner recebia `200`. Nada foi emitido, R$ 0. Ver [ledger](smokes.md); **a investigação seguinte toca contorno de verificação de bot e depende do Felipe**.
- [ ] Repetir o ato UMA vez, sem sondar o endpoint antes: separa limite de taxa de assinatura de pedido.
- [ ] Conferir as expressões de leitura do PDF contra o documento real — **são hipótese**, e em GO, BA e MS as três primeiras tentativas estavam erradas.
- [ ] Parametrizar o tempo em `consultas.tempos_fontes.cnd_estadual.sefaz_mt_cnd`.
- [ ] Medir os desfechos **Positiva** e **restritivo**.

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público e **um** POST autorizado, só no
  gate de captcha (R$ 0, sem emissão e sem documento no corpo), que provou o caminho gratuito. Código
  do caminho próprio escrito com o gate FECHADO. Nenhuma certidão emitida, nenhum preço, cota ou
  disponibilidade alterados.
