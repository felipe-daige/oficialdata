---
status: em-andamento
atualizado: 2026-12-03
owner: OficialData
tags: [judicial, tribunal, tjce]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJCE — memória de cobertura

## 1º grau partido entre e-SAJ e PJe — 02/11/2026

Dois processos da **mesma vara** de Fortaleza: o de 2026 respondeu pelo PJe, o de 2012 pelo e-SAJ.
A leitura por número cobre os dois (o roteador troca de sistema); a **descoberta por documento**
cobre só o e-SAJ, porque o PJe do CE não declara busca por documento. É a explicação do vazio de PF
no 1º grau — alcance de base, não defeito de leitor.

Declarado no `limite` do kit e no card, com nota âmbar "Sem o acervo do PJe". **Fechado em 13/11/2026:**
o PJe do 1º grau ganhou busca por CPF/CNPJ (card próprio e varredura), e o e-SAJ do 1º grau ficou
registrado como sem PF por limitação da origem. [Contrato](pje.md#busca-por-documento-1º-grau--13112026).
[Medição](smokes.md#2026-11-02--1º-grau-partido-entre-e-saj-e-pje-descoberta-só-no-e-saj-medição).

## CPF liberado no 2º grau; 1º grau segue sem prova — 02/11/2026

`tjce_esaj_segundo_grau` passou a atender **CPF** (1 auto). 🔴 O **1º grau continua só CNPJ**: dois
alvos deram vazio, um deles com processo ativo em Vara Cível de Fortaleza publicado no DJEN sob
numeração de Núcleo de Justiça 4.0 — suspeita de acervo fora do índice do e-SAJ de 1º grau, que
precisa ser medida antes de qualquer liberação.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-no-2º-grau-1º-grau-segue-sem-prova).

## Revisão processual PF para o kit — 01/11/2026

Revisão das duas filhas e-SAJ e das provas referenciadas encontrou positivos CNPJ e leitura por número, sem positivo CPF localizado nesta rodada. Capacidade compartilhada PF não é homologação do filtro nesse grau. Não confundir a fonte PJe com e-SAJ nem positiva cível com criminal integral.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md) e classes por grau. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **CE**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

**Dois sistemas processuais (24/10/2026):** o PJe numera `3…` (1º e 2º grau) e recebe do e-SAJ o `0…` migrado com o mesmo número; o e-SAJ fica com o `0…`. O PJe é lido por número pelas `tjce_pje_primeiro_grau`/`tjce_pje_segundo_grau`; o migrado sai do e-SAJ pela frase "Migrado para o PJe". Contrato, censo e a proteção contra rajada em [pje.md](pje.md).

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [PJe 1.x por número](pje.md): contrato da consulta pública do PJe e o roteamento PJe × e-SAJ.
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

- 2026-12-03 — **PDPJ combinada ao lado do e-SAJ e do PJe** no modal "Buscar processos" e na busca nacional ([regra](../tjmg/README.md#log)). Medição R$ 0: um CNPJ lido em 20/11 pelas três fontes próprias deu 9 processos; a PDPJ trouxe 6 que elas não têm, 4 agravos `3…` do PJe do 2º grau (a própria só lê por número) e 2 de distribuição cancelada. A própria tem 1 que a PDPJ não tem: as duas se completam.
- [x] 2026-10-25 — Leitor compartilhado reconhece `ativo/passivo` do PJe e separa advogados/documentos; ficha destaca logo, localização e portal do grau/sistema salvo. Contrato em [pje.md](pje.md); conferência local no [ledger](smokes.md), sem reconsulta.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-24 — PJe por número, 1º e 2º grau (`tjce_pje_*`): o `3036376-49.2024`, monitorado desde 21/09 e "não localizado" no e-SAJ, passa a ser lido no PJe com a apelação no 2º grau. Medição gratuita no [ledger](smokes.md).
- 2026-11-22: API: `processos-tjce-primeiro-grau` (e-SAJ, aberta 21/11) e `processos-tjce-pje-primeiro-grau` (PJe, aberta 22/11; Petrobras 131) levam o aviso "O 1º grau do Ceará tem dois sistemas", cada uma apontando a outra: o `3…` só está no PJe, o `0…` não migrado só no e-SAJ, o migrado nas duas com o mesmo número.

## Auditoria do kit CNPJ — 01/11/2026

CNPJ positivo e-SAJ 1º (665) e 2º (431).
Referência e limites registrados no [ledger](smokes.md#2026-11-01--auditoria-documental-do-kit-cnpj).
Não homologa CPF ou criminal; sem consulta nova e sem mudança das fontes avulsas.
