---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, trf6]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRF6 — memória de cobertura

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`.

Cinco chaves cível/criminal/eleitoral, com caminhos alternativos. Própria consulta PJe e eproc: negativa exige ambos e positivo conhecido persiste diante de falha do outro. Revenda antiga é PJe, sem somar como cobertura integral. Eleitoral PF-only tem finalidade própria; prazo de autenticação de 90 dias não inventa validade da certidão.

Prova revisada: Eleitoral PF com folhas PJe/eproc negativa declarada em 29/09/2026. Não promover essa prova às naturezas cível/criminal PF sem seus PDFs.

Referências: `CertidaoTrf6DiretaFonteBase`/`CertidaoTrf6EleitoralFonte` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Os dois graus eproc declaram PF e têm provas históricas por CNPJ/número; positivo CPF não localizado nos registros examinados. Herança entre as filhas não homologa automaticamente o outro grau. PJe, legado físico e certidões são recortes independentes.

Referências: [contrato eproc](eproc.md) e [ledger](eproc-smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **MG**.

## Onde retomar

**Certidões PJ — revisão 01/11/2026:** próprias cível/criminal unem os dois portais
PJe/eproc; revenda histórica atende PJe. Portal faltante/ilegível impede negativa integral;
positivo de uma porta permanece declarado. Identidade e natureza são conferidas, e os 90 dias
do código de autenticidade não são validade da certidão. Código base
`CertidaoTrf6DiretaFonteBase`; provas no [ledger](smokes.md). Não contar caminho direto
e chave comercial como duas fontes de cobertura nem emitir os dois por padrão.

**Kit CNPJ, 01/11/2026:** primeiro grau também é candidato, a partir da prova documental
histórica registrada na implementação `Trf6EprocProcessosFonte` (61 registros); referência no
[ledger](eproc-smokes.md). Não usar a prova de 1.000 do segundo grau para atribuir teto ao primeiro.
Contrato compartilhado eproc, catálogo da conta e limites de cada grau permanecem obrigatórios.
Não houve nova consulta externa ou validação criminal nesta revisão.

Dois graus do eproc registrados e prontos nesta leitura; 2º grau homologado em 05/10 com teto de relação declarado. Certidões possuem fontes separadas. Minas Gerais pertence a esta região, não ao escopo atual do TRF1.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [trf6-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] Portal eproc com `navegador_honesto` habilitado e fonte liberada bloqueia por transporte parado; recuperação só reabre bloqueio da vigilância.

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.

## Revalidação operacional — 20/10/2026

Entrada do2º grau revalidada pelo caminho Laravel/fila/Chrome: HTTP200, formulário e campo de número presentes; sessão temporária fechada. Sem busca, solver ou emissão. Prova de entrada, não homologação integral nova; ledger em eproc-smokes.md.
