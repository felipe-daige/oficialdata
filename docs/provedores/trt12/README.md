---
status: pendente
atualizado: 2026-11-13
owner: OficialData
tags: [judicial, tribunal, trt12]
---

# TRT12 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md) · [Smokes](smokes.md)

Ramo: **Trabalhista**. Recorte territorial para organizar o trabalho: **SC**.

## Onde retomar

✅ **Processos: no ar desde 13/11/2026 (smoke real 25 s, gate aberto).** O `403` da API era o **AWS WAF** (desafio JS silencioso), não regra de caminho. O token sai do Chrome honesto do nó `rpa-tjes` e é **preso ao IP**: o Laravel usa token + a mesma sessão residencial nas três chamadas. Fontes `trt12_pje_consulta_api_{primeiro,segundo}_grau` registradas, liberadas em `$fontesPublicasValidadas`. Contrato e medições: [pje-consulta-aws-waf.md](pje-consulta-aws-waf.md). `trt_processos` (InfoSimples) segue só nas regiões de `ADVOCACIA_TRT_REGIOES_PROVADAS` (hoje `2`).

🟢 **Certidão CEAT: coberta pelo nosso caminho** — física e digital pelo app de certidões do PJe (`ceat_trt_direta`, estratégia `pje`, e `ceat_trt_digital_direta`) — a CEAT oficial do TRT12 é o próprio app. A CEAT é a busca por CPF/CNPJ que existe na Justiça do Trabalho: lista as ações do documento no tribunal.

⚠️ Busca de processos por CPF/CNPJ nos TRTs (`consultaterceiros`) exige login de advogado; sem ele a descoberta por documento é a CEAT. Contrato e medições: [proxy residencial e os 24 TRTs](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md) §5–§6 · [CEAT direta](../../plataforma/camada-consultas/ceat-trt-direta.md).

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Consulta processual atrás do AWS WAF](pje-consulta-aws-waf.md): borda, passaporte preso ao IP, rota do nó e pendências.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [Contrato compartilhado PJe/TRTs e medições históricas](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-11-13 — Navegador honesto + residencial passa a borda (AWS WAF Challenge); token preso ao IP; passaporte + rota `/aws-waf/token` + fontes implementados.
- 2026-11-13 — Nó `rpa-tjes` na imagem `tjes-waf-a`; o WAF exigia também client hints (`sec-ch-ua`, `Sec-Fetch-*`) além de token+IP; smoke `0001082-19.2026.5.12.0027` = sucesso em 25,3 s (1 captcha PJe); gate aberto.

- 2026-11-13 — Remedição: residencial abre a página, API segue `403` do CloudFront; mesmo caminho de API dos demais TRTs.

- 2026-11-13 — Corrigido "nenhuma fonte": CEAT coberta pelo caminho próprio; processos seguem fora da família PJe por bloqueio de rota medido em 03/09.

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
