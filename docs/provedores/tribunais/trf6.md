---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trf6]
---

# TRF6 — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **MG**.

## Onde retomar

Dois graus do eproc registrados e prontos nesta leitura; 2º grau homologado em 05/10 com teto de relação declarado. Certidões possuem fontes separadas. Minas Gerais pertence a esta região, não ao escopo atual do TRF1.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_trf6_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CivelFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_trf6_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CriminalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_trf6_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CivelDiretaFonte.php) | `rpa_trf6` | Certidão | sim | — | — / — / — |
| [certidao_trf6_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CriminalDiretaFonte.php) | `rpa_trf6` | Certidão | sim | — | — / — / — |
| [certidao_trf6_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6EleitoralFonte.php) | `rpa_trf6` | Certidão | sim | — | — / — / — |
| [trf6_eproc_processos](../../../app/Services/Consultas/Fontes/Advocacia/Trf6EprocProcessosFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / não |
| [trf6_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf6EprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

## Contratos, provas e contexto

- [trf6-eproc — contrato](../trf6-eproc/README.md) · [smokes](../trf6-eproc/smokes.md)
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
