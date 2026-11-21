---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, trf3]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRF3 — memória de cobertura

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF no caminho proprio; nome no contrato nominal da revenda`.

Cível/criminal/eleitoral são tipos distintos da região SP/MS; marcos históricos por seção/grau vêm do PDF. Revenda nominal está pausada no recorte e o resolver pode escolher a direta documental. Eleitoral é PF-only e atesta potencial de inelegibilidade, não ausência de qualquer processo/condenação.

Prova revisada: Eleitoral PF negativa declarada na implementação de 29/09/2026. Essa prova não comprova PF cível/criminal, positivo ou carteira integral. Conferir artefato específico antes de ampliar homologação.

Referências: `CertidaoTrf3Fonte`/`CertidaoTrf3DiretaFonte`/`CertidaoTrf3EleitoralFonte` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **MS, SP**.

## Onde retomar

**Processos PJe 1º grau NO AR para CNPJ — 15/11/2026:** `trf3_pje_primeiro_grau` (PJe 1.x em `pje1g.trf3.jus.br/pje`,
captcha desligado) pela ponte `pje-transporte` (Chrome honesto do `rpa-1`; o Akamai só aceita navegador). Rajada
derruba (403 após ~3 pesquisas seguidas), então: UMA pesquisa por consulta (até 30; acima, lista incompleta) e
trava de 90 s entre consultas no sistema inteiro. CPF fora (a ficha mascara o documento das partes, sem laço
fechado). Ponte: `docker/rpa/ferramentas/pje-transporte.sh`; religador do host com a entrada desde 16/11.
**2º grau NO AR para CNPJ (16/11/2026):** `trf3_pje_segundo_grau` pela API PJe 2.x (`pje2g-consultapublica`), mesma
ponte; teto 300 por busca, uma busca e uma ficha por consulta, 2 s entre chamadas, trava de 90 s. O monitoramento passa
do 1º para o 2º grau desde 16/11 (o roteador liga as duas famílias de PJe nossas) ([ledger](smokes.md)).

**Certidões PJ — revisão 01/11/2026:** chave cível `certidao_trf3` e caminho
`certidao_trf3_direta`; criminal própria `certidao_trf3_criminal`. Provider `rpa_trf3`,
base da direta e leitor conferem natureza/documento. Abrangência e marcos históricos vêm
do PDF: SP/MS e 2º grau possuem datas próprias. Não equivale a busca de todos os processos
ativos e restritos. Eleitoral é PF, fora desta etapa. Provas no [ledger](smokes.md).

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
