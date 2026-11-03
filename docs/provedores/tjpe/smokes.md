---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, evidencias, tjpe]
---

# TJPE — provas e smokes

[Visão geral](README.md) · [Contrato das certidões](certidoes.md)

Ledger append-only. Acrescentar, sem reescrever entradas anteriores: data, operação e escopo,
resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-02 — localização do canal e leitura de contrato (R$ 0,00)

Operação: leitura. `GET` público no app de certidões e download do bundle da SPA. **Nenhuma
emissão, nenhum documento de terceiro, nenhum captcha resolvido, nenhum gasto.**

| Chamada | Resultado | Tempo |
|---|---|---|
| `GET https://certidoesunificadas.app.tjpe.jus.br/` | 200, 12.828 bytes, Angular | 0,20 s |
| `GET /runtime.*.js` + 18 chunks | 200 | — |
| `GET /v1/publico/naturezas` | 200, 4 naturezas (TODAS, CIVEIS, EXECUCAO FISCAL, EXECUCAO EXTRAJUDICIAL) | 0,18 s |
| `POST /v1/publico/captcha/solicitar` | 200, PNG 160×50 / ~5,4 KB / 6 caracteres, validade ~5 min | 0,15 s |
| `GET /v1/publico/captcha` (sem sufixo) | 404 `application/problem+json` — revela backend **JHipster** | 0,14 s |

Achado: 12 endpoints de emissão, dos quais **8 vendáveis** (4 cíveis por grau/pessoa, 2 de
licitação PJ, 2 criminais), sem login e sem certificado. Contrato em [certidoes.md](certidoes.md).

Limitações desta medição: contrato de **transporte**, não de conteúdo. Não prova emissão, não
prova o corpo de cada `POST`, não prova granularidade, polo, positiva/negativa nem custo. Leitura
de formulário não homologa fonte.

Custo de origem: R$ 0,00. Solver: R$ 0,00 (nenhum captcha enviado).
