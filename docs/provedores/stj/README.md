---
status: em-andamento
atualizado: 2026-11-18
owner: OficialData
tags: [judicial, tribunal, stj]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# STJ — memória de cobertura

## 🟢 Processos por CPF/CNPJ pelo PDPJ — 18/11/2026

`pdpj_processos_stj`: base nacional do CNJ filtrada pelo JTR 300, sessão gov.br do `:90`, R$ 0. O processo vem com
o número e a sigla da ORIGEM (TJ/TRF); a capa mostrada é a tramitação no STJ (grau 3). Controle com 160.442,
nosso CNPJ negativo, CPF em laço fechado. Só capa e último ato; entra na busca nacional e na varredura.
[Ledger](../cnj/smokes.md#2026-11-18--pdpj-stj-pela-tramitação-e-o-mapa-dos-33-tribunais).

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`.

Certidão do STJ, não carteira nacional. Conferir identidade no documento e validade declarada de 90 dias; chave comercial e caminho próprio são um produto.

Prova revisada: Implementação direta declara PF/PJ provadas em 28/09/2026 e negativas/positivas sem discriminar o cruzamento pessoa × veredito. Não atribuir positivo específico PF sem localizar o artefato.

Referências: [ledger](smokes.md) e `CertidaoStjDiretaFonte`. Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Superior / nacional**. Recorte territorial para organizar o trabalho: **Nacional**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

### Certidão complementar ao dossiê CNPJ — revisão 01/11/2026

Chave comercial `certidao_stj`, caminho próprio condicional `certidao_stj_direta`, provider
`stj_certidoes`, slug `stj-certidoes/emitir`. O provider envia `parteCNPJ` e tipo PJ ao
formulário público `processo.stj.jus.br/processo/certidao/emitir`; devolve PDF, código,
emissão, documento certificado e processos eventualmente listados. Validade medida de 90 dias.
Documento certificado divergente do solicitado ou veredito ilegível é indeterminado.

Positiva não equivale a condenação e negativa não encerra a busca processual. É certidão do
STJ, sem promessa de todos os tribunais/acervos. Código e PDF do comprovante devem acompanhar
o dossiê; preço vem da chave comercial e orçamento vigente da conta. Provas no [ledger](smokes.md).
Não contar revenda e execução própria como fontes independentes nem emitir ambas por padrão.

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
