---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjma, pje, smokes]
---

# TJMA — ledger de provas

[Visão geral](README.md)

Ledger append-only. Consulta pública gratuita: nenhuma chamada paga, nenhum captcha resolvido.

## 2026-11-14 — PJe 1.x por documento, egresso de produção (R$ 0,00)

Tela da consulta pública igual à do TJCE (`fPP:dpDec:documentoParte`, data de autuação), captcha
carregado e desligado (`executarReCaptcha(){ if (false) …}`). Documento sempre formatado.

| Grau | Alvo | Resultado |
|---|---|---|
| 1º grau | CNPJ `00.000.000/0001-91` (Banco do Brasil) | 30 linhas com o aviso de corte; 1º processo `0001719-89.1985.8.10.0001`; 8,2 s |
| 2º grau | CNPJ `00.000.000/0001-91` (Banco do Brasil) | 30 linhas com o aviso de corte; 4,0 s. Pelo provider, com partição: 134 processos em 12 buscas, 13 períodos pendentes declarados, 3 fichas abertas, 47,8 s |
| 1º grau | CPF em laço fechado | processo `0000008-22.1987.8.10.0052` → CPF da parte → 1 processo, ele; 5,8 s |
| 2º grau | CPF em laço fechado | processo `0000002-40.1990.8.10.0139` → CPF da parte → 1 processo, ele; 3,0 s |

**Laço fechado de CPF:** processo tirado da relação do Banco do Brasil → ficha pública → CPF de uma
parte que não é advogado (a ficha publica o documento) → busca por esse CPF no mesmo grau devolve o
mesmo processo. CPFs não registrados aqui.

Por número: `0001719-89.1985.8.10.0001` no 1º grau abriu a ficha com 88 movimentações e os dois polos.
