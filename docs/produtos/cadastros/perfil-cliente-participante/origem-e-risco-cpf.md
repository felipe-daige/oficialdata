---
status: concluido
atualizado: 2026-07-13
owner: Codex
tags: [produtos, cadastros, perfil-cliente-participante, origem-e-risco-cpf]
---

# Origem derivada e risco de crédito para CPF

> **Status:** concluído em 2026-07-13
> **Owner:** Codex
> **Backlog:** [`../../../backlog.md`](../../../backlog.md), concluído em 2026-07-13

## Contexto

A ficha `/app/participante/{id}` ainda lia `participantes.origem_tipo` diretamente, embora a
listagem já derive a origem pelo vínculo real com `importacao_efd_id`. Como o n8n não preenche
`origem_tipo` para participantes extraídos do SPED, a ficha convertia `null` em "Manual".

O participante 1544 reproduz o problema: é um CPF vinculado à importação EFD PIS/COFINS 19,
tem movimentação EFD e `origem_tipo = null`, mas a ficha mostrava "Manual".

O dossiê também fabricava `score_total = 0` e `classificacao = medio` quando não existia
consulta. Para CPF isso é especialmente incorreto: o Score Fiscal usa situação cadastral e
certidões de CNPJ, enquanto notas fiscais demonstram movimentação comercial, não adimplemento,
atrasos, renda, restrições ou capacidade de pagamento.

## Estado atual / Arquitetura

- `ParticipanteOrigem` é a fonte única de origem derivada para listagem, ficha e Score de Risco.
- `RiscoCreditoCpfService` expõe o contrato explícito de não avaliação e preserva a movimentação
  apenas como evidência comercial.
- Builders de dossiê e XLSX distinguem CPF de CNPJ e não criam score na ausência de fonte.
- `/app/score-fiscal` mantém a carteira fiscal de CNPJs e mostra CPFs em seção própria de risco de
  crédito, sem misturar os dois produtos.

## Fluxos

### Origem

1. Vínculo com `importacao_efd_id` vence `origem_tipo` legado.
2. O tipo canônico da importação define `EFD ICMS/IPI` ou `EFD PIS/COFINS`.
3. O nome do arquivo vem de `efd_importacoes.filename`, com fallback para `origem_ref.arquivo`.
4. Apenas `origem_tipo = MANUAL` sem vínculo de importação pode aparecer como cadastro manual.

### Risco por tipo de documento

- CNPJ: mantém Score Fiscal de regularidade, calculado a partir das fontes efetivamente
  consultadas.
- CPF: usa o contexto próprio "Risco de crédito". Sem fonte de bureau/comportamento de pagamento,
  o resultado é `score_total = null` e `classificacao = nao_avaliado`.
- Movimentação EFD continua visível como evidência comercial, mas não entra numa nota de crédito.
- A interface não oferece Consulta de CNPJ para CPF.

## Gaps / Plano de fases

- [x] Fase 1: centralizar a derivação de origem e aplicar na ficha e no Score de Risco.
- [x] Fase 2: remover todos os fallbacks que fabricam "Médio" sem fonte avaliada.
- [x] Fase 3: adaptar dossiê PDF/XLSX e ficha web para o contexto CPF.
- [x] Fase 4: listar CPFs em seção própria do Score de Risco, sem misturar com CNPJs não consultados.
- [x] Fase 5: cobrir regressões e validar no container.

## Testes

- Participante EFD com `origem_tipo = null` exibe tipo e arquivo da importação, nunca "Manual".
- Dossiê de CPF sem consulta mostra "Risco de crédito" e "Não avaliado", sem score numérico.
- XLSX de CPF segue a mesma semântica do PDF.
- Score de Risco lista CPF em seção própria e a página de detalhe não oferece Consulta CNPJ.
- `ConsultaResultado` vazio retorna score não avaliado.

## Decisões já tomadas

- 2026-07-13 — Não derivar risco de crédito de quantidade/valor de notas. Sem dados de pagamento
  ou bureau, qualquer faixa baixo/médio/alto seria uma inferência não suportada.
- 2026-07-13 — Não persistir score sintético para CPF em `participante_scores`; o contrato explícito
  de não avaliação deixa a integração futura com uma fonte de crédito sem migração conceitual.

## Decisões em aberto

- Escolha futura da fonte autorizada para risco de crédito de CPF e definição dos campos de
  consentimento/base legal necessários antes de consultar ou persistir dados de bureau.

## Log de progresso

- 2026-07-13 — Reprodução confirmada no participante 1544 e causas isoladas.
- 2026-07-13 — Origem centralizada e aplicada nas fichas, listagens e páginas de risco.
- 2026-07-13 — Contexto CPF entregue em web, PDF e XLSX; score sintético "Médio" removido.
- 2026-07-13 — Validação concluída: 122 testes, 469 asserções, views compiladas e Pint verde.
