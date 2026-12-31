---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [judicial, tribunal, tjse]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJSE — memória de cobertura

## CPF liberado no eproc de 1º grau — 02/11/2026

`tjse_eproc_primeiro_grau` passou a atender **CPF** por laço fechado: a busca devolveu o mesmo auto
publicado no DJEN (1ª Vara Cível e Criminal). O sistema próprio de 2º grau continua fora.
[Provas](eproc-smokes.md#2026-11-02--positivo-por-cpf-no-eproc-de-1º-grau-em-laço-fechado).

## Revisão processual PF para o kit — 01/11/2026

Fonte eproc 1º aceita PF, mas as provas examinadas são CNPJ/OAB/número. Positivo CPF não localizado; não estender resultados ao 2º grau nem a processos restritos. Host de download, sessão e captcha permanecem requisitos próprios, sem novo teste nesta revisão.

Referências: [contrato eproc](eproc.md) e [ledger](eproc-smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SE**.

## Onde retomar

Eproc de 1º grau tem contrato próprio. O censo não comprovou acervo eproc de 2º grau; não criar fonte gêmea por suposição. Sistema próprio/legado e certidões exigem medição específica.

## Documentos neste diretório

- [Certidão de distribuição cível para PF e PJ](certidoes.md) — medição por leitura de 31/12/2026.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjse-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
