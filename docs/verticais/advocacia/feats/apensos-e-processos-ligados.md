---
status: concluido
atualizado: 2026-09-16
owner: Felipe
tags: [verticais, advocacia, feats, apensos-e-processos-ligados]
---

# Apensos e processos ligados

> **Status:** F1–F7 entregues (F1–F5 em 2026-08-01, F6 em 2026-08-02, F7 em 2026-09-10) — **fechada**
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

A resposta paga do e-SAJ traz **dois** campos de vínculo entre processos, e o OficialData descarta os
dois:

| campo | forma | preenchido no corpus |
|---|---|---|
| `apensos` | lista de objetos | 9/201 |
| `apensado` | string com UM número | 4/201 |

Shape real (fixtures pagas de 2026-07-31):

```json
"apensos": [
  {
    "numero": "1016759-92.2023.8.26.0009",
    "classe": "Procedimento Comum Cível",
    "apensamento": "15/03/2024",
    "motivo": "Conforme item 1 da r. decisão de fls. 63."
  }
]
```

```json
"apensado": "1016759-92.2023.8.26.0009"
```

**O vínculo é recíproco e o corpus prova**: `1001136-51.2024.8.26.0009` tem `1016759-92.2023.8.26.0009`
em `apensos`, e `1016759-92.2023.8.26.0009` tem `1001136-51.2024.8.26.0009` em `apensado`. As duas
pontas chegam pela mesma consulta — não há chamada extra para descobrir a relação.

## Por que isso importa (e é o item mais grave da auditoria)

Monitorar o principal e **não** o apenso é **cobertura falsa**. O advogado paga R$ 15/mês achando
que está coberto naquele feito; a decisão sai no apenso e o alerta nunca chega. O produto não erra
por omissão da fonte — a fonte contou, e nós jogamos fora.

Não é hipótese: apenso costuma ser exatamente onde a coisa acontece (cumprimento de sentença,
tutela cautelar antecedente, embargos). As três classes que aparecem no corpus são essas.

## Estado atual

**Correção de 2026-08-01:** a captura **já existe** — `ProcessosDeRelacaoSimples::chavesExtras()` já
lista `apensos` e `apensado`. Em produção: **7 processos com `apensos` e 5 com `apensado`** de 50.
Amostra real do acervo (execução da pena com 4 apensos, embargos apensados à execução fiscal):

```
0008040-08.2024.8.26.0041 → 4 apensos (Execução da Pena, "Soma de penas.")
0013931-30.2000.8.26.0565 → Embargos à Execução Fiscal + Embargos de Terceiro
1000336-85.2020.8.26.0357 → apensado a 1002285-81.2019.8.26.0357
```

- Dado presente em `processos.extras`, **não consumido por nada**.
- `processos` não tem tabela de relação processo↔processo.
- A tela `/app/processos/{id}` não mostra nada sobre vínculo.

## Plano de fases

- [x] **F1 — capturar.** Já feito pela captura genérica (`chavesExtras()`), sem custo externo.
- [x] **F2 — normalizar em tabela própria.** `processo_vinculos` (`processo_id`, `numero_cnj` do
      ligado, `tipo` = `apenso`|`apensado_a`, `classe`, `vinculado_em`, `motivo`,
      `processo_ligado_id` nullable) + model `ProcessoVinculo` + `VinculosProcesso::sincronizar()`.
      A coluna nullable é o que liga as duas pontas **quando o outro processo também está no
      acervo** — e continua servindo quando não está.
- [x] **F3 — bloco "Processos ligados"** (`_vinculos.blade.php`) no detalhe, com classe, data do
      apensamento e motivo. Ligado que está no acervo vira link; ligado de fora mostra o número e
      o estado.
- [x] **F4 — botão `Monitorar também`** no ligado não monitorado. Reusa o `data-monitorar` da
      listagem — um caminho de cobrança só: **R$ 15/mês incremental por apenso**.
- [x] **F5 — aviso de cobertura falsa** (`Processo::apensosDescobertos()`): processo monitorado
      com apenso **não** monitorado exibe faixa âmbar. É o oposto de vender silêncio — declara o
      buraco em vez de deixar o usuário descobrir na perda de prazo.
- [x] **F6 — apenso na linha do tempo.** O apensamento tem data própria (`apensamento`) e é fato
      processual: entra como evento do grupo `alteracao` via `LinhaDoTempoProcesso`. O bloco
      "Processos ligados" mostra o ESTADO; a trilha mostra o FATO, no dia em que os autos passaram
      a correr juntos. Vínculo **sem data não vira evento** — a ponta inversa (`apensado`) chega da
      fonte sem `apensamento`, e datá-la pela captura poria o fato no dia errado.
- [x] **F7 — o vínculo na CONSULTA avulsa** (2026-09-10). Tudo acima vale para o acervo; quem faz
      uma consulta avulsa e não monitora o processo não via nada. `EsajProcessosFonteBase::linha()`
      montava o card com nove campos e descartava `apensos`, `apensado` e `processo_principal` —
      os três passam a sair na linha, com rótulo em `colunasComprovante()` (PDF) e no mapa do
      `ResultadoDetalhePresenter` (card). Zero chamada nova: o dado já vinha na mesma leitura.
- [x] **F8 — trilha que a origem NÃO serviu deixa de virar "zero"** (2026-09-10). Achado ao validar
      a F7 em produção (lote 618): o mesmo processo que na véspera veio com 92 movimentações voltou
      numa ficha de 59 KB (contra 163 KB), boa em partes/apensos/valor e **sem nenhuma âncora de
      movimentação**. `ProcessoParser` declara o caso em `janela_movimentacoes = 'nao_servida'`
      (mesmo campo que o eproc já usa para a janela rasa) e `linha()` troca a contagem pela frase
      *"não servidas pela origem nesta consulta"*, sem `ultima_movimentacao` vazia. Fixture real:
      `tests/Fixtures/Esaj/tjsp_cpopg_ficha_sem_movimentacoes.html`.

## Testes

`tests/Feature/Monitoramento/VinculosENumerosTest.php` — 20 testes / 62 asserções.

- [x] `apensos` e `apensado` do shape REAL viram vínculo, com classe, motivo e data.
- [x] Reciprocidade: gravar as duas pontas liga `processo_ligado_id` nos dois sentidos.
- [x] Ligado fora do acervo fica com `processo_ligado_id` nulo e não vira `Processo` fantasma.
- [x] Faixa de cobertura falsa só com o principal monitorado e o ligado não.
- [x] Revarredura não duplica vínculo; vínculo omitido pela fonte **não** é apagado.
- [x] Apensamento vira evento datado da trilha, no grupo `alteracao` e na contagem do chip.
- [x] Ponta inversa muda o título, não o grupo; apensamento **sem data** não entra na trilha.
- [x] Monitorar o apenso cria assinatura PRÓPRIA e entra na conta da carteira pelo unitário da
      faixa — não reusa a assinatura do principal. O teste também crava que o aviso de cobertura
      falsa **some na hora**, que foi onde apareceu o bug abaixo.

## Decisões já tomadas

- **Vínculo é dado, não inferência.** Só entra o que a fonte declarou. Não deduzir apensamento por
  proximidade de número, de partes ou de vara — erraria em silêncio.
- **Apenso é assinatura própria.** Um processo = uma linha = uma assinatura (regra já vigente em
  `processos`). Apenso monitorado "de graça junto" quebraria a unidade de cobrança e faria o
  produto vender vigilância que não precifica.

- **Vínculo é campo DA linha, nunca linha nova** (F7). `total_registros` é o que a origem indexou
  pelo documento do alvo; apenso é o que lemos na ficha, e o alvo pode nem ser parte dele — num
  Incidente de Desconsideração de Personalidade Jurídica o polo passivo típico são os sócios.
  Somar os dois afirmaria sobre o alvo o que a fonte não afirmou, que é o erro do `certidao_tcu`.
- **A contagem vem antes da lista** no valor (`3 (numero — classe; …)`): o campo é truncado no
  mesmo teto do `ultima_movimentacao`, e com a contagem no fim o corte esconderia quantos são. O
  separador interno é `; ` porque `_registro-estruturado.blade.php` quebra a linha do card em ` · `.

- **`0` é afirmação, ausência não é** (F8). Lista vazia de movimentações tem duas causas — o feito
  não tem atos, ou a origem não serviu a tabela — e do vazio não se deduz qual. A âncora que decide
  "não veio" é a MESMA de `movimentacoes()` (`tabelaTodasMovimentacoes`, `tabelaUltimasMovimentacoes`,
  `movimentacaoProcesso`): quem decide "de onde ler" e quem decide "não veio" têm de ser o mesmo
  código, senão divergem no dia em que o portal mudar de layout.

## Decisões em aberto

- **O acervo grava a declaração mas ainda não a MOSTRA** (F8). `extras.janela_movimentacoes` chega
  a `processos` pela `chavesExtras()`, mas nada renderiza no caso de zero movimentações:
  `Processo::historicoTruncado()` e `LinhaDoTempoProcesso::horizonte()` exigem **pelo menos uma**
  movimentação para provar o corte (a prova é "o ato mais antigo é posterior à distribuição"), e
  aqui não há nenhuma — justamente o caso mais grave. ⚠️ **Não reusar `historicoTruncado()`**: ele
  liga o bloco "Histórico completo", que oferece a **chave do eproc** — credencial que não compra
  nada num processo do e-SAJ, como o próprio comentário da blade declara. O acervo precisa de um
  aviso PRÓPRIO ("esta captura não trouxe a trilha"), com ação própria.
- **`incidentes` fica de fora, e é uma escolha.** A ficha do e-SAJ tem um segundo bloco —
  "Incidentes, ações incidentais, recursos e execuções de sentenças" — que o `ProcessoParser` já lê
  e que **nem o acervo nem a consulta consomem**: `VinculosProcesso` só converte `apensos`,
  `apensado` e `outros_numeros`. Medido na ficha do lote 603 (`1008315-79.2019.8.26.0019`): 3
  apensos e 3 incidentes, união de **4 números distintos** — o `0003219-61.2023.8.26.0019`
  (cumprimento de sentença) existe SÓ em `incidentes` e hoje é invisível nos dois produtos, e o
  IDPJ `0004942-81.2024.8.26.0019` existe só em `apensos`. Incluir incidente como vínculo é decisão
  de MODELO (apensamento é junção física dos autos; incidente é feito derivado), não um campo a
  mais — e mexeria em `ProcessoVinculo`, na tela do acervo e na cobrança de "monitorar também".

- Monitorar o principal deve **oferecer** o apenso no mesmo modal (com o preço somado), ou só
  depois, no detalhe? Oferecer no ato é honesto sobre a cobertura, mas mexe no fluxo de compra.
- Apenso de tribunal **não coberto** (o corpus tem número de TJPR em `outros_numeros`): mostrar como
  ligado e explicar que não dá para monitorar, ou omitir? Preferência atual: mostrar e explicar.

## Log de progresso

- 2026-09-10 — **F8 entregue**, achada ao validar a F7 em produção. Ver a fase acima. Corrigi na
  entrega uma afirmação minha que estava errada: eu disse que a trilha vazia dispararia 92 alertas
  na revarredura. Não dispara — `PersistenciaProcessos` silencia por `linha_de_base` (zero
  movimentações conhecidas) e de novo pelo gate de `monitorado`. O dano real é outro e continua
  valendo: o card afirma zero e a trilha do acervo fica muda.

- 2026-09-10 — **F7 entregue.** Achado ao conferir o lote 603 (TJSP 1º grau, CNPJ
  23.813.778/0001-15): a ficha trazia 3 apensos, um deles **Incidente de Desconsideração de
  Personalidade Jurídica**, e o card da consulta não citava nenhum — o parser lia, `linha()`
  descartava. Os três vínculos passam a sair na linha e no comprovante. 3 testes novos em
  `tests/Unit/Advocacia/EsajProcessosFonteTest.php`. Ficou registrado acima o gap de `incidentes`.

- 2026-09-16 — 🔴 **O botão `Monitorar também` criava o apenso SEM PASTA — e era a única porta que
  ainda fazia isso.** Ele reusa o `data-monitorar` (F4, acima), cujo POST manda só `numero` e
  `preco_confirmado`; o backend aceitava `cliente_id`/`participante_id` nulos e gravava com `??=`.
  Medido em produção no dia 10/09: **3 dos 5 processos monitorados** de uma conta ficaram órfãos, e
  os três eram apensos do MESMO pai, que estava na pasta do participante 6225. Sem pasta,
  `Processo::chaveDeVarredura()` manda o processo para `avulso{id}` — quatro chamadas pagas por
  ciclo onde uma bastava, e os três sumidos de toda tela que agrupa por cliente.
  Conserto: `App\Services\Monitoramento\ParteDoProcesso` **herda a pasta do processo principal**
  quando o número consultado é apenso de algo que já está no acervo (o `processo_id` do vínculo,
  com escopo do dono). O card de apensos não precisou de uma linha de front — a dedução é do
  servidor. Regressão fixada em `VinculosENumerosTest` ("monitorar o APENSO…") e em
  `tests/Feature/Monitoramento/ParteObrigatoriaTest.php`.

- 2026-08-03 — 🔴 **Bug encontrado ao fechar a cobertura de teste: monitorar o apenso não fechava o
  aviso.** `apensosDescobertos()` olha `ligado?->monitorado`, e o `ligado` só existe depois que
  `processo_ligado_id` é preenchido — o que só acontecia na PERSISTÊNCIA, após a varredura, que é
  assíncrona e nem dispara para processo que já tem histórico. Resultado: o usuário clicava
  "Monitorar também", pagava, e a faixa âmbar continuava dizendo "1 apenso está fora do
  monitoramento". `MonitorarProcessoService::ativar()` passou a chamar
  `VinculosProcesso::religarPendentes()` logo após salvar.

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F6 entregue.** `LinhaDoTempoProcesso::apensamentos()` — o vínculo passou a ser
  lido também como fato datado. Achado: a ponta inversa (`apensado`) vem da fonte **sem data**, e
  como a trilha descarta evento sem data ela simplesmente não aparece lá — o bloco de vínculos
  segue mostrando o vínculo. Omitir é melhor que datar pelo dia da captura.
- 2026-08-01 — **F1–F5 entregues.** Tabela `processo_vinculos` (delta aplicado à mão em prod),
  religação das duas pontas, bloco no detalhe com aviso de cobertura falsa e botão de monitorar.
  Backfill do acervo existente: **21 vínculos** (16 `apenso` + 5 `apensado_a`), 4 já ligados a
  processo do acervo. 13 testes em `tests/Feature/Monitoramento/VinculosENumerosTest.php`.
