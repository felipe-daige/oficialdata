---
status: em-andamento
atualizado: 2026-09-21
owner: OficialData
tags: [provedor, tjpr, catalogo]
---

# Catálogo SCMPP

| Fonte | Serviço | Entrada |
|---|---|---|
| `tjpr_scmpp_primeiro_grau` | `projudiIntercomunicacaoWebService222` | Número CNJ |
| `tjpr_scmpp_segundo_grau` | `projudiIntercomunicacaoWebService2G222` | Número CNJ |

Base: `https://projudi.tjpr.jus.br/projudi_consulta/webservices/`. Registradas e **desligadas** até homologação. Custo externo configurado R$ 0,00; confirmar condições do credenciamento. Venda segue `PrecoMonitoramento`. Contrato no [README](README.md).

## Consulta pública do Projudi (a que descobre por CPF/CNPJ)

| Fonte | Grau | Endereçamento | Custo | Estado |
|---|---|---|---|---|
| `tjpr_projudi_primeiro_grau` | 1º | CPF/CNPJ, nome ou número CNJ | 1 token reCAPTCHA (~R$ 0,03) via residencial | homologado, gate OFF |
| `tjpr_projudi_segundo_grau` | 2º | idem | idem | homologado, gate OFF |

reCAPTCHA Enterprise por score → **exige saída residencial** (sem ela, `pronta()=false`). Preço de
venda pela escada da família (R$ 1,00; Corporativo R$ 0). Vitrine só após conferência — ver [README](README.md).
