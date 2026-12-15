---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, sefaz-pi, cnd-estadual, catalogo]
---

# SEFAZ-PI: catálogo operacional

[Contrato](README.md) · [Medições](smokes.md)

| Chave | Origem institucional | Executor na web e na API | Caminho próprio |
|---|---|---|---|
| `cnd_estadual`, `uf=PI` | Secretaria da Fazenda do Piauí | `sefaz_pi_certidao`, nó CJF porta 3032 | Gate `cnd_estadual_direta_pi` aberto em 15/12/2026 para CNPJ e CPF |

O endpoint por UF `cnd-estadual-pi` e a consulta unificada para `uf=PI` usam a faixa própria.
O custo externo vem do reCAPTCHA pago, registrado nas [medições](smokes.md).

Pedidos em duas etapas já protocolados pela InfoSimples mantêm a conferência no executor original.
