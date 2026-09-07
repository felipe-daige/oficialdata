---
status: concluido
atualizado: 2026-09-07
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
| **Acervo fiscal** (`efd_notas` e derivados) | apagado (CASCADE) | é a escrita fiscal *da empresa*, não uma compra — segue a empresa |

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

## Consulta paga: órfã, mas legível

`consulta_resultados` era `cascadeOnDelete` — o **único** artefato pago que morria com o cadastro,
ao contrário das certidões e bens nascidos do mesmo lote. Passou a `nullOnDelete`, e ganhou
`alvo_tipo`/`alvo_documento` (o mesmo par das irmãs), carimbados em `PersistenciaCnpj::linhaDoAlvo()`.
Recorte: `ConsultaResultado::orfaos()`.

Backfill de 2026-09-07: 253/253 linhas existentes receberam a identidade do alvo.

## O que ficou de fora, e por quê

**`efd_notas.cliente_id` continua CASCADE.** A dívida detectada era outra: `efd_importacoes` é
`nullOnDelete`, então a importação sobrevive declarando no `resumo_final` notas que já não existem.
O alinhamento na direção "notas sobrevivem" foi descartado — a coluna é `NOT NULL`, e as uniques de
`efd_notas`/`efd_catalogo_itens` incluem `cliente_id`: com NULL o Postgres deixa de deduplicar, e a
nota órfã sairia de toda query por cliente continuando a somar nos totais por usuário. Fica como
task: fazer `efd_importacoes` (e `xml_importacoes`) seguirem as notas.

## Log de progresso

- 2026-09-07 — `processos.arquivado_em` + scope global + `ArquivarProcessosDoAlvo`, chamado por
  `ClienteController::destroy`, `ParticipanteController::destroy` e `bulkExcluir`.
  `consulta_resultados` vira `nullOnDelete` com identidade do alvo por valor (253 backfilladas).
  6 testes em `tests/Feature/Cadastro/ExclusaoPreservaEntregaTest.php`.
