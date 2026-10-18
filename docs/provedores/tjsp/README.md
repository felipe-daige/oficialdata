---
status: em-andamento
atualizado: 2026-10-17
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJSP — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SP**.

## Implementação da descoberta — 17/10/2026

**Lote 1 em andamento; lotes 2 e 3 ainda não homologados.** O motor novo está protegido por
`VIGILANCIA_TJSP_MOTOR=false`; envio externo tem gate independente
`VIGILANCIA_TJSP_ALERTAS=false`. Nenhum gate foi ativado nesta etapa. A vigilância vigente
ainda usa o caminho anterior enquanto estes gates estiverem desligados.

- [x] Consulta explícita de `cpopg`, `cposg` e `cposgcr`, relação separada das fichas;
  mapa de desfecho/paginação por acervo na mescla legada, inclusive falha de uma das portas.
- [x] `EnumerarRelacaoTjsp` e `tjsp:enumerar-relacao`: orçamento de 1–10 páginas por invocação,
  checkpoints atômicos, trava do portal/executante, duas passagens, comparação de ordem/totais,
  registros repetidos, teto1000 exclusivo de cpopg e tratamento de documento não indexado.
  Recusa solver/proxy tarifado. Relação conferida não significa cobertura integral.
- [x] Motor `VigilanciaTjsp` com retomada durável por acervo e orçamento da vigilância;
  índice local consultado mesmo com falha/vazio das portas e-SAJ. Datas de tentativa,
  conclusão válida e conclusão de todos os acervos distintas; acesso documental eproc não
  homologado continua explícito e impede conclusão integral.
- [x] `processo_documentos` distingue a identidade de cada documento da pasta da capa;
  `vigilancia_execucoes`/`vigilancia_descobertas` delimitam a execução, parte, fonte e grau.
  `processo_vinculos` foi conferida: liga processo a processo (apenso), não comporta este vínculo.
  Linha de base, histórico, recurso e migração têm eventos distintos. “Contra” exige documento
  integral associado a papel passivo; recorrente/recorrido não provam réu na ação original.
- [ ] Encerrar medições de alto volume das Câmaras/Colégio, revalidar cpopg/teto/filtros,
  controle PF e zero inicial; nenhuma configuração de teto novo foi inferida.
- [ ] Instalar delta em produção e ativar motor após auditoria; UI/indicadores, concorrência
  real entre workers, complemento nominal completo e conferência assíncrona ainda pendentes.
- [ ] Lote 2: eproc CNJ/documento por instância, continuação do índice e calendário dia×grau.
- [ ] Lote 3: comparação manual completa e piloto isolado com baseline + dois ciclos reais,
  incluindo distribuição nova observada e latência até aviso interceptado.

Medição real já obtida: Colégio/USP, 81 registros em quatro páginas, duas passagens idênticas;
pedir página5 publica novamente página4. O enumerador aceita esse clamp apenas quando a página
publicada, todos os registros e os totais coincidem com a última página conhecida. Câmaras/INSS
declaram495 e já apresentam repetição entre páginas: a travessia continua com ressalva explícita.
Teto de 2º grau continua **não medido**. Segunda medição concluída: Câmaras/USP200 estável em
duas passagens; Câmaras/INSS495 parcial (494/495 registros distintos nas passagens). Banco do
Brasil iniciado em zero respondeu com401/17 páginas na primeira leitura, contrariando tratar a
cegueira histórica como permanente; PF de controle também positivo. `cpopg` recusou temporariamente
a leitura INSS, sem negativa. Provas e custos no [ledger](smokes.md).

**Contrato e comandos:** [fontes](fontes.md#descoberta-com-cursores-por-acervo--17102026).
`tjsp:estrutura-vigilancia` mostra o delta aditivo da migration existente; sem `--aplicar` não
executa DDL. Prévia no banco `oficialdata` conferida: três tabelas novas e quatro timestamps
nullable, sem reescrita de colunas ou remoção de dados. Delta instalado apenas em
`oficialdata_test`; produção permanece sem esse delta. [Schema](../../plataforma/schema.md).

Log 17/10/2026 — Lote1 iniciou implementação de enumeração/execução/vínculos, testes isolados e
medições gratuitas de controles institucionais; homologação integral e ativação permanecem abertas,
sem mensagem ao contato, emissão, contratação dos seis alvos ou gasto de solver/proxy.

## Onde retomar

Separar e-SAJ, eproc por sessão, índice nominal de distribuições e certidões. Índice diário não é todo o acervo antigo; migração pode conservar o CNJ e congelar o histórico no sistema antigo. Não usar a OAB pessoal do Felipe. Decisão de unificar cards é de produto, não autorização para alterar a UI nesta organização.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidoes-distribuicao-tjsp.md](../../verticais/advocacia/certidoes-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [eproc-distribuicao-tjsp.md](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Sessão de certidões eproc no vigia compartilhado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão de certidões eproc no vigia compartilhado revisado com implementação e produção; evidências e limites no ledger do órgão.
