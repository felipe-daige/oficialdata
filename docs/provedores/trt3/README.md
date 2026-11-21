---
status: pendente
atualizado: 2026-11-13
owner: OficialData
tags: [judicial, tribunal, trt3]
---

# TRT3 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md) · [Smokes](smokes.md)

Ramo: **Trabalhista**. Recorte territorial para organizar o trabalho: **MG**.

## Onde retomar

🔴 **Processos: sem fonte (13/11/2026).** É um dos 2 TRTs fora da família `trtN_pje_consulta_api_*` (os outros 22 rodam por número desde 03/09). Motivo medido em 03/09: `405` do CloudFront em `/consultaprocessual/` **e** em todo `/pje-consulta-api/`; `/pjekz/` responde `200` e `pje-comum-api` dá `404` (host vivo, rota errada). A rota da consulta mora noutro lugar. **Remedido em 13/11/2026 (GETs públicos, R$ 0):** o `405` é o **desafio "Human Verification" do AWS WAF** (página com `awsWafCookieDomainList`, exige JavaScript) — direto **e** pelo residencial, em `pje.trt3.jus.br` e `pje-consulta.trt3.jus.br`. Não é rota errada nem bloqueio de IP: falta o cookie `aws-waf-token`. **Navegador honesto medido em 13/11/2026: NÃO passa.** A página é a ação **CAPTCHA** do WAF (`captcha.js` + `captcha-container`, grade de imagens), não o desafio silencioso do TRT12. O Chrome ganha o `aws-waf-token`, mas a API segue em `405`, e a rota `/aws-waf/token` do `rpa-tjes` devolve `CAPTCHA_VISIVEL`. Único lever restante: voucher do 2Captcha `AmazonTask` (já usado na CEAT, `ceat/comum.js::passarAwsDoCorpo`), pago, exige OK. Ver [TRT12 — AWS WAF](../trt12/pje-consulta-aws-waf.md). `pjekz` responde `200` mas é o PJe logado. Também não há segunda porta: `dadosbasicos` de outro TRT resolve o número, mas a ficha volta `404`. `trt_processos` (InfoSimples) também não cobre: o TRT3 não existe no catálogo dela.

🟢 **Certidão CEAT: coberta pelo nosso caminho** — física por `ceat_trt_direta` no sistema legado `certidao.trt3.jus.br` (captcha de imagem de 5 caracteres, OCR erra cerca de 2 em 4 e o auto-retry cobre); digital por `ceat_trt_digital_direta` (app de certidões do PJe). A CEAT é a busca por CPF/CNPJ que existe na Justiça do Trabalho: lista as ações do documento no tribunal.

⚠️ Busca de processos por CPF/CNPJ nos TRTs (`consultaterceiros`) exige login de advogado; sem ele a descoberta por documento é a CEAT. Contrato e medições: [proxy residencial e os 24 TRTs](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md) §5–§6 · [CEAT direta](../../plataforma/camada-consultas/ceat-trt-direta.md).

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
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

- 2026-11-13 — Chrome honesto medido: a borda é CAPTCHA de imagem do AWS WAF, não desafio silencioso; sem saída grátis.
- 2026-11-13 — Voucher pago AmazonTask (2Captcha, via `passarAws` da CEAT, residencial pela mesma sessão) medido com OK do Felipe: 3 vouchers, 2 aplicados (`submitCaptcha` ok) e a página voltou ao CAPTCHA; API `405`. Sem caminho hoje.

- 2026-11-13 — Remedição: `405` = desafio JS do AWS WAF em qualquer egresso; precisa de `aws-waf-token`.

- 2026-11-13 — Corrigido "nenhuma fonte": CEAT coberta pelo caminho próprio; processos seguem fora da família PJe por bloqueio de rota medido em 03/09.

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
