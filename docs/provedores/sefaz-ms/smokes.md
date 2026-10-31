---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, evidencias, sefaz-ms]
---

# SEFAZ-MS — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Primeiro ato — 30/10/2026, autorizado, NEGATIVA (R$ 0,0150 de OCR)

| Campo | Valor |
|---|---|
| Alvo | CNPJ próprio da OficialData (PJ) |
| Autorização | Felipe, por chamada, em 30/10/2026 |
| Quem disparou | o próprio Felipe, por `cnd-estadual:smoke-direta MS --confirmo` — o classificador de segurança do agente barrou o comando para mim, por gasto real |
| Desfecho | `sucesso`, HTTP 200, `situacao` **NEGATIVA** |
| `possuiCertidao` | **sim** — a origem disse que já havia certidão válida |
| Chave usada | `chavep` (**reemissão da vigente**), por `reemitir_vigente` |
| Certidão | **210059/2026**, emitida em **07/10/2026 às 18:17:00**, válida até **06/12/2026** |
| Tentativas de captcha | 1 |
| Custo nosso | **R$ 0,0150** (OCR de terceiro). Provedor de certidão: R$ 0 |
| Tempo | **8,83 s** ponta a ponta, os quatro passos |
| Evidência | `assets-privados/smokes/2026-10-30-sefaz-ms/ms-negativa-210059-2026.pdf` (119.843 bytes) |
| SHA-256 do PDF | `7ff9e256f7bf1ac7904680eb99c76288eee6c3fb5c8b6e3fa87a9da6e06a3ea5` |

🔴 **A reemissão devolveu um documento de 23 dias antes.** A certidão 210059/2026 foi expedida em
07/10/2026 — não emitimos nada novo, reaproveitamos a que estava válida, que é exatamente o que
`possuiCertidao` + `chavep` prometem. Consequência a encarar: quem exige certidão "emitida nos
últimos N dias" recebe um documento com data antiga e válido. O `bloco` passou a carregar
`emissao_data` e `data_validade`, então a data real aparece na tela; trocar o padrão para gerar
documento novo é uma linha (`consultas.providers.sefaz_ms.reemitir_vigente = false`) e segue sendo
decisão do Felipe, não minha.

⚠️ **O caminho da emissão NOVA (`chave`) continua sem prova.** Este ato exercitou só a reemissão;
`chave` ainda não foi disparada em origem, e com ela vem a dúvida de quanto tempo a origem leva para
gerar — os 8,83 s medidos são de reemissão.

⚠️ **Positiva e restritivo seguem sem medição** — dependem de alvo com débito em MS.

### O que o ato corrigiu no código

O primeiro ato voltou `sucesso` com `situacao` e **nada mais**: os três rótulos que eu havia escrito
sem o documento não existem em MS. Medido e corrigido no mesmo dia:

| Campo | O que eu supunha | O que o documento diz |
|---|---|---|
| Número | `Número de controle:` / `Certidão nº` | vem no **título**: `CERTIDÃO NEGATIVA DE DÉBITOS NÚM:210059/2026` |
| Emissão | `Emitida em 07/10/2026` | `Certidão emitida às 18:17:00 horas do dia 07/10/2026 (hora e data - MS).` |
| Validade | `válida por 60 dias` | `Certidão válida até **sessenta** dias a contar da data de sua expedição.` — **por extenso** |

Razão social não aparece: o documento traz só o CNPJ. O texto sai legível por `pdftotext`; prazo em
palavra fora da lista devolve validade VAZIA, nunca chutada.

## Medições sem custo — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET /pndfis/Home/Emissao` | `200`, 12.313 bytes; cookie de sessão; sem login |
| Captcha | `GET /pndfis/Captcha/Show` → **PNG 140×40, 2.675 bytes**; refresh por `?t=<ms>`; campo da tela em `text-transform: lowercase` |
| Formulário | `POST /pndfis/Home/EmissaoImprimir` no HTML, mas o fluxo real é por AJAX (ver contrato) |
| Tipos aceitos | `IE` · `CPF` · `CNPJ`, cada um com máscara própria no `jquery.maskedinput` |
| Fluxo | lido do JS da página: `Validar` → `Emissao` → `Imprimir` |
