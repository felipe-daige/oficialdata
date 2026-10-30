---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, origem, sefaz-ms, cnd-estadual, caminho-proprio]
---

# SEFAZ-MS — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [CND estadual (Certidão Tributária)](certidao-debitos.md): contrato do PNDFIS público medido em 30/10/2026, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Vazio: nenhuma emissão foi feita.**

## Contrato e autoridade

Origem institucional: Secretaria de Estado de Fazenda de MS, sistema **PNDFIS**
(`servicos.efazenda.ms.gov.br/pndfis`). A chave comercial continua **`cnd_estadual`** — o caminho
próprio troca o executor, nunca o produto, o preço ou a cota.

Provider no registry: `sefaz_ms_pndfis` (sem repasse ao cliente; `billable: false`, `price` = o que
o OCR custou). Fonte: `CndEstadualDiretaMsFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=MS`, quando o gate está aberto.

🔴 **Gate `cnd_estadual_direta_ms` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

⚠️ **É a primeira UF própria que CUSTA**: o captcha de imagem é resolvido por OCR comprado
(~R$ 0,01–0,02 por tentativa) — ainda ~16× mais barato que os ~R$ 0,24 da revenda.

## Próximos passos e manutenção

- [x] Contrato dos 4 passos, campos e dedup da origem mapeados por GET + leitura do JS (30/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e 13 testes offline (30/10/2026).
- [ ] 🔴 **Primeiro ato**: bloqueado em 30/10 pelo classificador do agente (gasta OCR pago) — depende de liberação do Felipe.
- [ ] Conferir as expressões de leitura do PDF contra o documento real (rótulos são hipótese).
- [ ] Medir a taxa de acerto do OCR nesse captcha e o custo médio por certidão.
- [ ] Parametrizar o tempo em `consultas.tempos_fontes.cnd_estadual.sefaz_ms_pndfis`.
- [ ] Medir os desfechos **Positiva** e **restritivo**.

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público (R$ 0, sem emissão) e o código
  do caminho próprio escrito com o gate fechado. Nenhuma certidão emitida, nenhum preço, cota ou
  disponibilidade alterados.
