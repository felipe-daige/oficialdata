---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjro, pje, smokes]
---

# TJRO — ledger de provas

[Visão geral](README.md)

Ledger append-only. Consulta pública gratuita: nenhuma chamada paga, nenhum captcha resolvido.

## 2026-11-14 — PJe 1.x por documento, egresso de produção (R$ 0,00)

Tela da consulta pública igual à do TJCE (`fPP:dpDec:documentoParte`, data de autuação), captcha
carregado e desligado (`executarReCaptcha(){ if (false) …}`). Documento sempre formatado.

| Grau | Alvo | Resultado |
|---|---|---|
| 1º grau | CNPJ `00.000.000/0001-91` (Banco do Brasil) | 30 linhas com o aviso de corte, mas **144,5 s numa única busca** (GET ~20 s + POST ~2 min); antes disso, `503` alternado com `200` |
| 2º grau | CNPJ `00.000.000/0001-91` (Banco do Brasil) | 30 linhas com o aviso de corte; 1º processo `0080003-19.1997.8.22.0014`; 8,3 s |
| 1º grau | CPF | não medido: grau fica só por número |
| 2º grau | CPF em laço fechado | processo `0080003-19.1997.8.22.0014` → CPF da parte → 1 processo, ele; 2,4 s |

**Laço fechado de CPF:** processo tirado da relação do Banco do Brasil → ficha pública → CPF de uma
parte que não é advogado (a ficha publica o documento) → busca por esse CPF no mesmo grau devolve o
mesmo processo. CPFs não registrados aqui.

Por número: `0052050-80.1997.8.22.0014` no 1º grau abriu a ficha com os dois polos. Pelo provider, a busca do Banco do Brasil no 1º grau terminou em `retry` após 207 s.
