---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjsc, catalogo]
---

# Catálogo TJSC/eproc

| Fonte | Grau | Portal público |
|---|---|---|
| `tjsc_eproc_primeiro_grau` | 1º | `eprocwebcon.tjsc.jus.br/consulta1g` |
| `tjsc_eproc_segundo_grau` | 2º | `eprocwebcon.tjsc.jus.br/consulta2g` |

Número CNJ e CPF/CNPJ pelo motor compartilhado, **CNPJ e número com ficha/eventos homologados nos dois graus; CPF pendente**. Custo: origem R$ 0,00 + `EPROC_TJSC_CUSTO_CAPTCHA` por solução Turnstile (estimativa configurada R$ 0,01, ainda não conciliada com extrato); tentativas de fallback somadas. Venda segue família eproc. [Contrato](README.md).
