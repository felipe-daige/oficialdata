---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [judicial, tribunal, tjdft]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJDFT — memória de cobertura

## CPF liberado no PJe de 1º grau — 02/11/2026

`tjdft_pje_primeiro_grau` passou a atender **CPF** por laço fechado: a busca devolveu o mesmo auto
publicado no DJEN (Vara Cível de Planaltina). O 2º grau deu vazio com o mesmo CPF e segue só CNPJ.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-no-pje-de-1º-grau-em-laço-fechado). Teto por busca e
janelas de data continuam valendo.

## Revisão processual PF para o kit — 01/11/2026

PJe 1º/2º declaram entrada CPF/CNPJ, mas os positivos de prova examinados são PJ; PF positivo permanece por localizar. Teto e janelas da relação não autorizam inferir carteira integral. Certidões NUCER PJ/passivo são contratos separados e não liberam PF por inferência.

Referências: classes `TjdftPjePrimeiroGrauFonte`/`TjdftPjeSegundoGrauFonte` e [ledger](smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **DF**.

## Onde retomar

### Certidões do dossiê CNPJ — revisão 01/11/2026

As quatro fontes `certidao_tjdft_{civel,falencia,criminal,especial}` usam NUCER, provider
`tjdft_certidoes`, slug `tjdft-certidoes/emitir`. Contrato em `TjdftDistribuicaoFonteBase`:
PJ, Distrito Federal, 1ª/2ª instâncias, **somente polo passivo**. Certidão não comprova
ausência de ações em que a empresa é autora. Validação compara natureza/documento; distingue
negativa, positiva e positiva com efeitos de negativa. PF não está habilitada neste recorte.
Preço e gates permanecem por fonte/conta. Revisão e provas históricas no [ledger](smokes.md).

### Contrato do recorte CNPJ para o kit — 01/11/2026

`tjdft_pje_primeiro_grau` e `tjdft_pje_segundo_grau` usam `pje_consulta_publica`, slugs
`pje-consulta-publica/tjdft/primeiro-grau` e `pje-consulta-publica/tjdft/segundo-grau`.
API REST pública por grau, `GET /v1/processos` com `documento`, `page` e `size`; envelope
`result[]`, `messages[]`, `pageInfo`. Teto medido de 2.000 por busca, com tratamento de
janelas por data; histórico e recente podem continuar parciais. Relação malformada vira retry.
Ficha e polos têm disponibilidade própria; nunca preencher a participação por suposição.

As provas CNPJ por grau estão referenciadas no [ledger](smokes.md). Recursos podem manter o
CNJ da origem: deduplicar o número no dossiê sem apagar grau ou origem. Ambos são candidatos
do kit desabilitado, sujeitos ao catálogo por conta. Não é cobertura criminal integral nem
revalidação externa atual. Contrato anterior detalhado:
[PJe público 2.x](../../plataforma/rpa/pje-consulta-publica-v2.md).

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

## Contrato defensivo PJe público — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

`PjeConsultaPublicaProvider` agora exige `result` como lista de linhas com `numeroProcesso`: null, texto, objeto e linhas de erro viram retry, nunca ausência de processos. Negativa explícita de lista vazia preservada. Testes simulados, sem consultar processo ou alterar cobertura/gates dos dois graus.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: contrato defensivo pje público revisado com implementação e produção; evidências e limites no ledger do órgão.
