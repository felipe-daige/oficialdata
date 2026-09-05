---
status: em-andamento
atualizado: 2026-09-01
owner: OficialData
tags: [provedor, cndt, tst, rpa, catalogo]
---

# CNDT/TST — catálogo

> **Localizar e precificar. NUNCA inferir contrato daqui** — o contrato medido está em
> [`README.md`](README.md) e em [`../../plataforma/rpa/cndt-tst.md`](../../plataforma/rpa/cndt-tst.md).

## O que a origem serve

| Serviço | Origem | Entrega | Custo na origem |
|---|---|---|---|
| Emissão de CNDT (Certidão Negativa de Débitos Trabalhistas) | `cndt-certidao.tst.jus.br` (TST) — página web, sem API B2B, sem login | PDF (iText, ~86 KB): brasão em JPEG + texto num stream `FlateDecode`. Título = veredito; traz nº, expedição, validade (180 dias) | **R$ 0,00** — emissão gratuita e pública (Lei 12.440/2011 + Ato 01/2022 CGJT) |

Três desfechos legais, todos como PDF: `NEGATIVA`, `POSITIVA COM EFEITOS DE NEGATIVA` (débito
garantido/suspenso — **regular**), `POSITIVA` (débito exigível — **não** regular). Medido só o
`NEGATIVA` (2026-09-01); os outros dois exigem alvo com débito trabalhista conhecido.

## Custo real de operar (não é da origem)

| Item | Valor | Nota |
|---|---|---|
| OCR do captcha — CapSolver `ImageToTextTask` | ~US$ 0,001/solve | **~25% de acerto** na 1ª no captcha do TST (medido 8 solves, 2026-09-01) |
| OCR do captcha — 2Captcha `ImageToTextTask` | ~R$ 0,015/solve | ~100% amostral (1 solve), ~5 s de latência. **Recomendado** (`RPA_CNDT_OCR_PROVIDER=2captcha`) |
| Proxy BR | — | **não é requisito** (egress direto medido, F1) |

## Preço ao cliente

`config('consultas.fontes.cndt')` = **R$ 0,40** (env `CONSULTA_CREDITOS_CNDT`). Cobre OCR + margem —
não o dado. Hoje esse valor é o repasse da revenda InfoSimples (~R$ 0,24); com o RPA próprio passa a
cobrir o solve + a automação. Reprecificar quando o custo real de solve estiver consolidado (decisão
em aberto #3 do SDD).

## Escopo

Uma chave `cndt` só, servindo a escada fiscal do contador **e** o catálogo à la carte da advocacia.
Slug InfoSimples `tribunal/tst/cndt` continua válido enquanto `CONSULTAS_CNDT_PROVIDER=infosimples`.
