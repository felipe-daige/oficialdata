---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, origem, sefaz-ba, cnd-estadual, caminho-proprio]
---

# SEFAZ-BA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [CND estadual (Certidão Negativa de Débitos Tributários)](certidao-debitos.md): contrato do DSCRE público medido em 30/10/2026 por GET, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Vazio: nenhuma emissão foi feita.**

## Contrato e autoridade

Origem institucional: Secretaria da Fazenda do Estado da Bahia, sistema **DSCRE**
(`servicos.sefaz.ba.gov.br/sistemas/DSCRE`), módulo `/Modulos/Publico/`. A chave comercial continua
**`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto, o preço ou a cota.

Provider declarado no registry: `sefaz_ba_dscre` (gratuito; `billable: false`, `price: 0.0`).
Fonte: `CndEstadualDiretaBaFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=BA`, quando o gate está aberto.

🔴 **Gate `cnd_estadual_direta_ba` nasce FECHADO** (linha comentada em `config/advocacia.php`).
Enquanto estiver fechado, a BA sai pela InfoSimples (`sefaz/ba/certidao-debitos`, ~R$ 0,24).

⚠️ Não confundir com as **certidões judiciais** do TJBA (`tjba_certidoes`, `tjba_saj`), que são de
outro órgão e seguem seu próprio contrato.

## Próximos passos e manutenção

- [x] Formulário WebForms, campos com grafia exata e transporte medidos por GET (30/10/2026).
- [x] Texto e campos do documento lidos de uma certidão pública real (27/01/2025) e cobertos por teste.
- [x] Fonte, provider, ramo no resolver, gate fechado e testes offline (30/10/2026).
- [ ] **Primeiro ato autorizado pelo Felipe**: emitir uma certidão (alvo próprio) e medir desfecho, PDF e tempo.
- [ ] Medir o desfecho de alvo sem inscrição na BA e o restritivo real (hoje `restrita_regex` é hipótese).
- [ ] Parametrizar o tempo em `consultas.tempos_fontes.cnd_estadual.sefaz_ba_dscre`.
- [ ] Decidir se a Inscrição Estadual entra como parâmetro de alvo (o portal aceita os três).
- [ ] Avaliar a conferência pública de autenticidade como releitura, sem reemitir.

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público (R$ 0, sem POST, sem emissão)
  e o código do caminho próprio escrito com o gate fechado. Nenhuma certidão emitida, nenhum preço,
  cota ou disponibilidade alterados.
