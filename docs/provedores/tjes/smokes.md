---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [judicial, tribunal, tjes, smokes]
---

# TJES — ledger de provas

[Visão geral](README.md) · [Fontes](fontes.md)

Append-only. Alvo de ato real é sempre **nosso** (CNPJ da OficialData / CPF do dono).
Nenhuma linha aqui gastou emolumento ou chamada de provedor: a certidão do TJES é **gratuita**.

## 2026-11-05 — transporte

| Alvo | Transporte | Resultado |
|---|---|---|
| `api.ipify.org` (controle) | Chrome honesto + residencial BR | `200`, IP residencial brasileiro — ferramenta OK |
| `www.tjes.jus.br` | Chrome honesto + residencial BR | `200`, título `TJES »`, 15,9 s, 5,9 MB (768 KB abortando imagem/CSS/fonte/mídia) |
| `sistemas.tjes.jus.br` | Chrome honesto + residencial BR | `200` |
| `pje.tjes.jus.br/pje/ConsultaPublica/listView.seam` | idem | `300` → `portaldeservicos.pdpj.jus.br/consulta` → SSO gov.br (JUSBR) |
| `pje.tjes.jus.br/pje/login.seam` | idem | `Human Verification` |
| `sistemas.tjes.jus.br/ejud/` | idem | `200` → `autenticacao02.tjes.jus.br` (CPF + senha) |

Custo: **R$ 0,00** de provedor. Único consumo: banda do proxy residencial (ordem de 1 MB no total).

## 2026-11-05 — emissões reais (alvo: nosso CNPJ, PJ)

| Nº da certidão | Grau / natureza | Veredito | Tempo | PDF |
|---|---|---|---|---|
| 2026626306 | 1ª instância · Todas (exceto família) | NADA CONSTA | 40,0 s | — (primeira emissão, antes de guardar o PDF) |
| 2026626318 | 1ª instância · Todas (exceto família) | NADA CONSTA | 44,5 s | `assets-privados/tjes/tjes-1g-todas.pdf` |
| 2026626319 | 2ª instância · Cível | NADA CONSTA | 11,5 s | `assets-privados/tjes/tjes-2g-civel.pdf` |
| 2026626321 | 2ª instância · Criminal | NADA CONSTA | 11,6 s | `assets-privados/tjes/tjes-2g-criminal.pdf` |

Bases que a certidão declara ter consultado: **E-Jud, SIEP, PROJUDI e PJe-1G**. Validade 30 dias.
A 1ª instância é ~4× mais lenta que a 2ª — a primeira emissão de uma janela paga o aquecimento.

**Não provado:** veredito POSITIVO (nosso alvo não tem processo no ES) e qualquer emissão de **PF**
(o formulário exige Nome da Mãe).
