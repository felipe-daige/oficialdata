---
status: pendente
atualizado: 2026-11-03
owner: OficialData
tags: [judicial, tribunal, tjpa]
---

# TJPA — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Sem fonte específica identificada **no código** — conferido em 02/11/2026.

⚠️ Ausência de fonte não é ausência de origem: no mesmo dia o canal próprio de certidões foi
localizado e inventariado ([certidoes.md](certidoes.md)), com PF e PJ, quatro competências e
emissão da positiva. A revenda `tribunal/tjpa/cert-criminal` cobre só criminal e só PF.

**Requisitos de alvo decididos em 03/11/2026**, para quando a fonte for escrita:

| Pessoa | Exige |
|---|---|
| PJ | `documento` + `razao_social` (ambos da cadastral gratuita) — roda para qualquer CNPJ |
| PF | `documento` + `nome` + `nome_mae` + `data_nascimento` |

A exigência de mãe e nascimento no PF é **padrão de mercado** — a revenda da InfoSimples
(`tribunal/tjpa/cert-criminal`) pede o mesmo, conferido no painel pelo Felipe. Não é limitação
nossa nem da origem.

Fontes nacionais não são automaticamente homologação local.
