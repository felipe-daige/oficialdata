---
status: concluido
atualizado: 2026-10-20
owner: Felipe
tags: [monitoramento-processos, cadastros, exclusao, schema]
---

# O que sobrevive quando um cliente ou participante é excluído

Pergunta de origem (2026-09-07): *"quando eu apago um cliente ou participante tudo dele some? até os
processos buscados?"* — e a intuição seguinte, de que **deveria** sumir tudo.

A resposta é não, e a razão é dinheiro: parte do que pende do cadastro é **entrega paga**, com o
débito já registrado em `saldo_transacoes` / `provedor_custos`. Apagar a entrega deixando a cobrança
destrói a contrapartida de uma venda.

## A regra

| | O que acontece | Por quê |
|---|---|---|
| **Cadastro** (o `cliente`/`participante`) | apagado | é o que o usuário pediu |
| **O que só existe com ele** — assinatura de monitoramento, vigilância de parte, grupo, score | apagado (CASCADE) | contrato ou derivado; score é recalculável |
| **O que foi pago e entregue** — processos, movimentações, certidões, pedidos, bens | **preservado** | ver abaixo |
| **Acervo fiscal** (`efd_importacoes` e toda a árvore EFD) | apagado (CASCADE) | é a escrita fiscal *da empresa*, não uma compra — segue a empresa, inteira |

O código já tinha tomado essa decisão em três lugares antes desta task: `certidoes`,
`certidao_pedidos` e `bens_encontrados` são `nullOnDelete` **e** guardam `alvo_tipo`/`alvo_documento`
por valor. Sobreviver sem a identidade do alvo seria sobreviver ilegível.

## Processo: dormência, não lixeira

`processos.arquivado_em` (2026-09-07). Ao excluir o cadastro dono, o processo é **arquivado**:

- some do acervo (scope **global** em `Processo::booted()`);
- sai da fila de varredura e da de cobrança — `monitorado = false`, `proxima_varredura_em = null`;
- continua alcançável pelo endereço dele (`/app/processos/{id}`), para link antigo de e-mail e PDF
  não virar 404;
- volta sozinho ao acervo se uma busca viva o reencontrar (`PersistenciaProcessos::gravarUm` e
  `MonitorarProcessoService` zeram `arquivado_em`);
- é listável de propósito com `?arquivados=1`.

**Por que não apagar** — as duas medições que decidiram:

1. **`processo_movimentacoes` cascateia de `processos`**: eram 7.287 movimentações em 1.268
   processos, acumuladas varredura a varredura, cada uma cobrada. Apagar o processo e reencontrá-lo
   depois não devolve o histórico: `firstOrNew` recria a linha **vazia** e a varredura cobra de novo.
2. **O vínculo processo↔parte é "quem achou primeiro", não posse.** `PersistenciaProcessos::gravarUm`
   preenche com `??=`, e a unique é `(user_id, numero_cnj)` — um processo por conta. O mesmo CNJ pode
   interessar a **dois** cadastros do usuário; apagar pelo dono nominal levaria junto o do outro.

E o peso está do lado do cliente: **1.262 dos 1.268 processos** apontam para `cliente_id`, só 6 para
`participante_id`. Excluir uma pasta apagaria centenas de processos de uma vez.

🔴 **Quem usa `firstOrNew` em `processos` PRECISA de `comArquivados()`.** O scope global esconde a
linha dormente, então sem ele o `firstOrNew` não a encontra, tenta INSERT e estoura a unique
`(user_id, numero_cnj)` — a varredura quebrando num processo que o usuário nem vê.

## Excluir o processo pelo usuário (2026-10-20)

O usuário exclui um ou mais processos na barra de seleção do acervo (`#barra-lote-excluir`) ou um
processo na ficha (`data-excluir-processo`); os dois confirmam no `_modal-excluir-processos` e chamam
`POST /app/processos/excluir` (`ids[]`, até 200), que roda `ExcluirProcessos`. Cliente continua sendo
excluído só pelo perfil dele.

- **Mesma dormência, não `delete`:** `arquivado_em` (preservado se já existia) + `excluido_em`,
  `monitorado = false`, `proxima_varredura_em = null`; se estava monitorado, `monitorado_ate` e
  `monitoramento_pausado_motivo = manual`, como o `desativar`. Movimentações ficam.
- **Busca passiva não ressuscita:** `PersistenciaProcessos::gravarUm` só zera `arquivado_em` quando
  `excluido_em` é nulo. Busca por documento, OAB ou vigilância segue gravando o dado pago, mas o
  homônimo excluído não volta ao acervo.
- **Volta só pelo número:** `MonitorarProcessoService::ativar` zera `arquivado_em` e `excluido_em`.
- **Seleção do acervo marca só não monitorado** (a barra nasceu para "Monitorar selecionados");
  processo monitorado se exclui pela ficha, cujo modal avisa que o monitoramento para.
- **Agenda e painel do advogado** fazem join cru em `processos`, fora do scope global: ganharam
  `whereNull('processos.arquivado_em')`, o que também tira de lá o prazo de processo arquivado pela
  exclusão do cadastro (antes vazava).
- Testes: `tests/Feature/Monitoramento/ExcluirProcessosTest.php`.

## Consulta paga: órfã, mas legível

`consulta_resultados` era `cascadeOnDelete` — o **único** artefato pago que morria com o cadastro,
ao contrário das certidões e bens nascidos do mesmo lote. Passou a `nullOnDelete`, e ganhou
`alvo_tipo`/`alvo_documento` (o mesmo par das irmãs), carimbados em `PersistenciaCnpj::linhaDoAlvo()`.
Recorte: `ConsultaResultado::orfaos()`.

Backfill de 2026-09-07: 253/253 linhas existentes receberam a identidade do alvo.

## Acervo fiscal: segue a empresa, inteiro

`efd_importacoes.cliente_id` era `nullOnDelete` enquanto `efd_notas.cliente_id` é `cascadeOnDelete`.
A importação sobrevivia órfã declarando no `resumo_final` um total de notas que o CASCADE já tinha
apagado — a tela lia "3.482 notas" com zero no banco — e o `arquivo_base64` guardava o SPED de uma
empresa que não existe mais. Passou a `cascadeOnDelete` (2026-09-07).

A direção é essa e não a oposta (fazer as notas sobreviverem) porque `efd_notas.cliente_id` é
**NOT NULL**, e as uniques de `efd_notas` e `efd_catalogo_itens` **incluem `cliente_id`**: com NULL
o Postgres deixa de deduplicar, e a nota órfã sairia de toda query por cliente **continuando a
somar** nos totais por usuário. Seria trocar uma inconsistência visível por uma muda.

A importação já era a raiz CASCADE de toda a árvore EFD (`efd_notas`, `efd_apuracoes_*`,
`efd_catalogo_itens`, `efd_estoque`, `efd_retencoes_fonte`, `efd_divergencias` cascateiam do
`importacao_id`), então o que mudou foi fechar a última porta — não abrir uma nova.

**O XML fica como está e é coerente:** `xml_importacoes.cliente_id`, `xml_notas.cliente_id` e
`xml_notas.importacao_xml_id` são todos `nullOnDelete` — o acervo XML inteiro orfana junto, sem
ninguém declarando o que não existe. A divergência de filosofia entre EFD (segue a empresa) e XML
(orfana) é real, mas nenhum dos dois lados mente sobre o próprio conteúdo.

## Log de progresso

- 2026-09-07 — `efd_importacoes.cliente_id` vira `cascadeOnDelete`: a importação deixa de
  sobreviver declarando notas apagadas. +1 teste.
- 2026-09-07 — `processos.arquivado_em` + scope global + `ArquivarProcessosDoAlvo`, chamado por
  `ClienteController::destroy`, `ParticipanteController::destroy` e `bulkExcluir`.
  `consulta_resultados` vira `nullOnDelete` com identidade do alvo por valor (253 backfilladas).
  6 testes em `tests/Feature/Cadastro/ExclusaoPreservaEntregaTest.php`.
- 2026-10-20 — Exclusão de processo pelo usuário (acervo em lote + ficha): `processos.excluido_em`,
  `ExcluirProcessos`, busca passiva não ressuscita, agenda/painel filtram arquivados. 8 testes em
  `ExcluirProcessosTest.php`. Delta em prod: `ALTER TABLE processos ADD COLUMN excluido_em`.
- 2026-10-20 — Carteira por cliente do acervo contava processo excluído/arquivado (`AcervoAgrupado`
  agregava por `getQuery()`, que larga o scope global; trocado por `toBase()`). Cliente com tudo
  excluído seguia na carteira com "5 processos". +1 teste em `ExcluirProcessosTest.php`.
- 2026-10-20 — Tela de OAB: carteira, total e contagem por estado também passam a esconder
  processo excluído/arquivado (`OabController`). +1 teste em `OabTelaTest.php`.
