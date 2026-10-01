---
status: em-andamento
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, tjac, smokes]
---

# Evidência operacional — TJAC eproc

Ledger append-only.

## 2026-10-01 — Fase 1 da [expansão](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md)

Sonda `assets-privados/smokes/eproc-expansao-20261001/smoke.php` pelo `EprocProvider` real, gate e
portal ligados **só na memória** do processo (config de produção intacta), `max_fichas=1`, UA Chrome
141 da config. Nada persistido, nenhum débito de cliente. HTML de cada resposta + `result.json` em
`assets-privados/smokes/eproc-expansao-20261001/artefatos/`.

| chamada | alvo | resposta da origem | custo |
|---|---|---|---|
| GET formulário 1º/2º, dc e residencial | — | `200` ~60 KB, `divInfraCaptcha` com imagem PNG, `hdnInfraPrefixoCookie=TJAC_Eproc_` | R$ 0 |
| CNPJ INSS 1º | `29979036000140` | **1.000** processos, *"Serão listados apenas os 1000 primeiros registros"*; 1ª ficha `5000408-25.2025` 36 eventos 1–36, prazo declarado, 3 docs públicos; 1.000/1.000 com autor e réu | 1 imagem, R$ 0,015 |
| CNPJ INSS 2º (1ª) | idem | `retry` — "Código da imagem (captcha) incorreto." | 1 imagem, R$ 0,015 |
| CNPJ INSS 2º (2ª) | idem | 1 processo — origem vai direto à ficha (`5000043-92.2026`, Apelação, 1 evento) | 1 imagem, R$ 0,015 |
| CNPJ BB 2º | `00000000000191` | 114 processos, 113 com autor/réu; ficha 26 eventos 1–26, 7 prazos declarados | 1 imagem, R$ 0,015 |
| OAB 1º | `AC003793` | **1.000** (teto), 1.000 `5…`; ficha 35 de 38 eventos (`eventos_publicos_parciais`) | 1 imagem, R$ 0,015 |
| Número 1º (migrado) | `0001014-41.2021.8.01.0014` | ficha, **111 eventos 1–111**, 13 docs públicos; o mesmo número no e-SAJ (grátis) traz 107 movimentações e a frase de migração de 21/09/2026 | 1 imagem, R$ 0,015 |
| Número 2º | `5001565-02.2026.8.01.0000` | Precatório, 3 eventos 1–3 | 1 imagem, R$ 0,015 |
| Ficha pelo `hash` fora da sessão | `5000034-39.2026.8.01.0012` (linha 500 da relação INSS) | `200`, capa + eventos, sem formulário | R$ 0 |
| Documento público | evento 110 do migrado | `200` HTML do documento, sem captcha | R$ 0 |
