---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, origem, sefaz-go, cnd-estadual, caminho-proprio]
---

# SEFAZ-GO (Economia/GO) — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [CND estadual (Certidão de Débitos)](certidao-debitos.md): contrato do portal público medido em 30/10/2026 por GET, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Vazio: nenhuma emissão foi feita.**

## Contrato e autoridade

A origem institucional é a Secretaria da Economia de Goiás (o portal segue em
`www.sefaz.go.gov.br`). A chave comercial continua **`cnd_estadual`** — o caminho próprio troca o
executor, nunca o produto, o preço ou a cota.

Provider declarado no registry: `sefaz_go_certidao` (gratuito; `billable: false`, `price: 0.0`).
Fonte: `CndEstadualDiretaGoFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=GO`, quando o gate está aberto.

🔴 **Gate `cnd_estadual_direta_go` nasce FECHADO** (linha comentada em
`config/advocacia.php`). Enquanto estiver fechado, GO sai pela InfoSimples
(`sefaz/go/certidao-debitos`, ~R$ 0,24) e as classes não rodam.

## Próximos passos e manutenção

- [x] Contrato do formulário, campos com grafia exata e envelope de erro medidos por GET (30/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e testes offline (30/10/2026).
- [ ] **Primeiro ato autorizado pelo Felipe**: emitir uma certidão (alvo próprio) e medir desfecho, PDF e tempo.
- [ ] Conferir as expressões de leitura do PDF contra o documento real e ajustar `rawPdf()`.
- [ ] Medir o desfecho de alvo SEM cadastro em GO e o restritivo real (hoje `restrita_regex` é hipótese).
- [ ] Parametrizar o tempo em `consultas.tempos_fontes.cnd_estadual.sefaz_go_certidao`.
- [ ] Comparar o ESCOPO do documento (tipo 01, Dívida Ativa) com o que a revenda entrega para GO **antes** de abrir o gate.
- [ ] Decidir o uso da conferência pública (`validar.asp`) como releitura idempotente, sem reemitir.

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público (R$ 0, sem POST, sem emissão)
  e o código do caminho próprio escrito com o gate fechado. Nenhuma certidão emitida, nenhum preço,
  cota ou disponibilidade alterados.
