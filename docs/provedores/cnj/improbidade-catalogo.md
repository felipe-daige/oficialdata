---
status: em-andamento
atualizado: 2026-09-03
owner: OficialData
tags: [provedor, cnj, improbidade, catalogo]
---

# CNJ Improbidade — catálogo e precificação

**Origem:** `www.cnj.jus.br/improbidade_adm/consultar_requerido.php`

## O que localiza

Condenações cíveis por ato de improbidade + inelegibilidade (Lei 8.429/92 e Lei Complementar 64) por CPF/CNPJ, com trânsito em julgado.

Aceita **busca por documento** (CPF/CNPJ com busca por data + nome) ou **busca por nome** (sem filtro de pessoa, retorna múltiplos álbuns).

⚠️ Não confundir com:
- **Lista de inidôneos (TCU)** — entidade que já sofreu punição administrativa
- **CEIS/CNEP (CGU)** — sanções por corrupção e negatividade fiscal
- **Improbidade não transitada** — acórdão ainda em fase de recurso

## Precificação

| Item | Valor |
|---|---|
| **Emolumento da origem** | R$ 0,00 (pública, sem taxa) |
| **Custo operacional** | ~R$ 0,01/consulta (2Captcha reCAPTCHA v2) + automação + arquivamento |
| **Preço OficialData** | R$ 1,00 (integrado em planos de advocacia) |

**Margem:** ~R$ 0,75 (viável com volume).

## Disponibilidade

- Pública, sem restrição de IP ou conta
- Aberta 24h (sem manutenção observada)
- HTTP puro (sem chromium, sem wait de javascript)
- Resposta: ~90 s (muito do tempo é reCAPTCHA)

---

**Contrato operacional:** [`improbidade.md`](improbidade.md)
**Ledger de smokes:** [`./smokes.md`](improbidade-smokes.md)
