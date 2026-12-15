---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, sefaz-pi, cnd-estadual, catalogo]
---

# SEFAZ-PI: catálogo operacional

[Contrato](README.md) · [Medições](smokes.md)

| Chave | Origem institucional | Executor na web com gate fechado | Caminho próprio |
|---|---|---|---|
| `cnd_estadual`, `uf=PI` | Secretaria da Fazenda do Piauí | InfoSimples em duas etapas (`CndEstadualPiFonte`) | `sefaz_pi_certidao`, nó CJF porta 3032, gate `cnd_estadual_direta_pi` fechado |

O endpoint por UF `cnd-estadual-pi` usa a base de caminho próprio e fica em manutenção
para admin enquanto o gate comercial estiver fechado. O custo externo do caminho próprio
vem do reCAPTCHA pago, registrado nas [medições](smokes.md).

Pedidos em duas etapas já protocolados pela InfoSimples mantêm a conferência no executor original.
