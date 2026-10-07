---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjto]
---

# TJTO — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **TO**.

## Onde retomar

**Frente atual: certidões.** Eproc 1º/2º e SPROC cível PJ têm homologação registrada em 06/10. SPROC exige razão social + CNPJ publicado; não oferece acompanhamento após migração. SEEU (WAF) e SICAP judicial (porta não localizada) ficam pendentes, sem retomar antes das certidões salvo orientação do usuário.

Não há fonte de certidão TJTO identificada no registry desta leitura. Próxima Fase 1: separar emissão automática e manual, tipos cível/criminal/falência, graus, PF/PJ, autenticação, custo, prazo e PDF verificável. A [página oficial de certidões](https://www.tjto.jus.br/servicos/certidoes) é ponto de investigação; não equivale a integração pronta. Não foi feita nova emissão nesta organização.

Preservar Chrome `tjsp-eproc-processos` e rpa-1; não usar OAB pessoal do Felipe. Consulta pública não cobre segredo de justiça. **Cobertura integral não comprovada.**

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjto_sproc_historico](../../../app/Services/Consultas/Fontes/Advocacia/TjtoSprocHistoricoFonte.php) | `tjto_sproc` | Processos / descoberta | sim | — | não / não / não |
| [tjto_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjtoEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjto_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjtoEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

## Contratos, provas e contexto

- [tjto-sproc — contrato](../tjto-sproc/README.md) · [smokes](../tjto-sproc/smokes.md)
- [tjto-eproc — contrato](../tjto-eproc/README.md) · [smokes](../tjto-eproc/smokes.md)
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
