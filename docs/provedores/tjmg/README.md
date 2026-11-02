---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjmg]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJMG — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MG**.

## Onde retomar

Eproc 1º/2º e certidões RUPE têm caminhos distintos. Documentos antigos que dizem que a fonte RUPE não existe divergem das classes de certidão registradas nesta leitura; conferir classe/config e provas antes de reabrir implementação.

**Dois sistemas processuais no 1º grau (23/10/2026):** o TJMG migra o PJe para o eproc comarca a comarca, com o mesmo número `5…`. O `5…` que não migrou só existe no PJe, lido por número pela `tjmg_pje_processos`; o resto fica com o eproc. Contrato e roteamento em [pje.md](pje.md). Eproc lendo por número um `5…` migrado provado em 23/10 ([ledger](smokes.md)). Pendente: 2º grau do PJe (não medido) e atos iguais no mesmo dia, que a gravação junta.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [PJe 1.x por número](pje.md): contrato da consulta pública do PJe e o roteamento PJe × eproc.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidao-tjmg-rupe.md](../../verticais/advocacia/certidao-tjmg-rupe.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- [x] 2026-10-25 — Leitor compartilhado reconhece `ativo/passivo` do PJe e separa advogados/documentos; partes recuperadas na apresentação sem reconsulta. Ficha destaca logo/localização e distingue PJe/eproc, inclusive migração. Contrato em [pje.md](pje.md); conferência local no [ledger](smokes.md).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- [x] 2026-10-27 — 11403 e 11404 migraram para o eproc em 24/10; lidos pelos dois sistemas no mesmo dia, geraram 4 e-mails falsos de "Mudança de vara" e 79 atos antigos como novidade. Atos corrigidos para histórico, troca de sistema deixou de alertar ([ledger](smokes.md)).
- [x] 2026-10-27 — Leitura no eproc apagava `extras.migrado_para` (id 11391, 26/10) e a varredura seguinte voltaria ao PJe; marca preservada em `PersistenciaProcessos` e devolvida ao 11391 ([ledger](smokes.md)).
- 2026-10-23 — PJe do TJMG volta só por número (`tjmg_pje_processos`): três `5…` monitorados desde 21/09 nunca liam andamento pelo eproc. Frase de migração do PJe reconhecida; medição gratuita no [ledger](smokes.md).

## CPF liberado no eproc de 1º grau — 02/11/2026

`tjmg_eproc_primeiro_grau` passou a atender **CPF** na varredura judicial
(`varredura_judicial.fontes`), por positivo em laço fechado: a busca pelo documento de uma parte do
nosso próprio acervo devolveu os mesmos 8 autos que já tínhamos lido por outro caminho. O 2º grau
**não** foi liberado — com o mesmo CPF deu vazio, e grau não herda prova do outro.
[Provas e custo](smokes.md#2026-11-02--positivo-por-cpf-no-eproc-de-1º-grau-em-laço-fechado).
Limite do grau (teto de 1.000, PJe não migrado e sistema clássico fora) não mudou.
