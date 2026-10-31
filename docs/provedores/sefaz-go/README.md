---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, origem, sefaz-go, cnd-estadual, caminho-proprio]
---

# SEFAZ-GO (Economia/GO) — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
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
- [x] **1º ato autorizado pelo Felipe** (30/10/2026): certidão NEGATIVA 77359855 no nosso CNPJ, 1,14 s, R$ 0 — [ledger](smokes.md).
- [x] Expressões de leitura do PDF conferidas contra o documento real e ajustadas no `rawPdf()`.
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_go_certidao`.
- [x] Escopo do documento resolvido pelo próprio texto: é a prova de regularidade estadual do art. 68, III, da Lei 14.133/2021, válida para matriz e filiais.
- [ ] 🔴 **Decidir a abertura do gate** — o desfecho negativo está provado; Positiva e restritivo não.
- [ ] Medir o desfecho **Positiva** (alvo com débito inscrito em GO) e o restritivo real (hoje `restrita_regex` é hipótese).
- [ ] Medir a emissão pelo caminho COM confirmação de nome, cronometrada.
- [x] Conferência pública medida (30/10): `validar.asp` com `Certidao.Numero` devolve "AUTENTICA", título, emissão e 120 dias, R$ 0 e sem emitir.
- [ ] Decidir se o provider passa a USAR a conferência como releitura idempotente (hoje só está documentada).

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público, o código do caminho próprio
  com o gate fechado e, no mesmo dia, o **1º ato autorizado**: certidão negativa 77359855 no nosso
  CNPJ, 1,14 s, R$ 0, com o parser ajustado ao documento real. Gate segue fechado; nenhum preço,
  cota ou disponibilidade alterados.
