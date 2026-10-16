---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, trf1, pje, smokes]
---

# TRF1 — ledger de provas (append-only)

[Visão geral](README.md) · [Contrato do PJe 1.x](pje-consulta-publica.md)

Todas as provas abaixo custaram R$ 0 (consulta pública sem captcha). CPF de pessoa física não é
registrado aqui.

## 2026-10-16 — sonda (madrugada, R$ 0)

- PJe 1.x (Seam/RichFaces 3.3.3) nos dois graus; hCaptcha presente e desligado (`if (false)`).
- IPv6 do host → página "PJe indisponível" (1.984 b); IPv4 responde.
- `actionUrl` do A4J com `\x2D` no `jsessionid`: sem decodificar, `400` da borda.
- Conjunto mínimo de campos montado à mão → zero resultados; campos lidos do `fPP` → resposta real.
- Teto 30, os mais antigos, sem paginador; filtro de data de autuação vale e o teto vale depois dele.
- Bisseção por data, Energisa MT (`03.467.321/0001-99`), 1980–2026, 1º grau: **321 processos
  distintos em 33 buscas, 410 s**, nenhum dia saturado (antes: 30). INSS: 30 num único dia (parcial).

## 2026-10-16 — capturas e falha diurna (10:42–10:50, R$ 0)

| Busca | Resultado |
|---|---|
| 1º grau, CNPJ Energisa, setembro/2026 | "Falha na transação" (`dao.sgbd.error`) em ~60 s, 2 de 2 |
| 1º grau, CNPJ Energisa, sem data | idem, ~61 s |
| 1º grau, CPF sem processo | vazio legítimo ("Sua pesquisa não encontrou…"), 15 s |
| 2º grau, CNPJ Energisa, 2026 | 15 processos, 2 s |
| Número (1º e 2º grau) | < 1 s |

A falha devolve a mesma tabela vazia do vazio legítimo, só que sem a frase — por isso o provider só
afirma zero com a frase.

## 2026-10-16 — prova técnica pelo provider (`Trf1PjeProvider`, 11:2x–11:41, R$ 0)

| Caso | Resultado |
|---|---|
| Número 2º grau `1004895-11.2026.4.01.0000` (agravo, originário `.0000`) | `sucesso` em 1 s: grau 2, 21 movimentações (slider, 2 páginas), polos ativo/passivo |
| Número 1º grau `1080004-50.2025.4.01.3400` (ação popular) | 1ª leitura `retry` (bug: Datascroller volta sem o total — consertado em `0cbd426a`); 2ª leitura `retry` por lentidão da origem (ficha ganhou 3 tentativas em `33fc622b`); depois `sucesso` em 47 s e em 9 s: 125 movimentações (9 páginas), partes 28/45, MPF em outros interessados |
| CPF de parte autora da mesma ação (controle positivo) | `sucesso` em 1 s: relação com `1080004-50.2025.4.01.3400`, grau 1, 2 buscas |
| CNPJ Energisa, dia (11:36) | `sucesso` parcial em 278 s, 32 buscas: **278 processos no 2º grau** (partição além do teto); 1º grau inteiro pendente (3× "Falha na transação"), declarado no aviso de relação parcial |
| Filtro OAB (medido, não vendido) | SP141621 → 1 (o esperado); MG56543 no 2º grau → 30 (teto); `MG56543-A` (com a letra) → zero nos dois graus |

Pendente: repetir o CNPJ Energisa de madrugada para provar o 1º grau grande pelo provider (a sonda
já provou a bisseção no 1º grau: 321 em 33 buscas).
