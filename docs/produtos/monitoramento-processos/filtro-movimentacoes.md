---
status: concluido
atualizado: 2026-08-03
owner: OficialData
tags: [produtos, monitoramento-processos, filtro-movimentacoes]
---

# Filtro de movimentações — classificação em tiers

> Irmão de [`README.md`](README.md). Spec do que acorda o cliente, do que só entra no resumo e do
> que nunca aparece como aviso.

## Por que o filtro é o coração da feature

O corpus real (350 movimentações de 70 processos do TJSP, smoke pago de 2026-07-31) tem **43% de
ruído puro**. Alertar em tudo transforma o produto em spam e o advogado desliga a notificação — e
aí ele perde o prazo *por causa* do seu produto.

Alertar de menos é pior. Perder uma intimação é dano ao cliente final.

Então o filtro não é cosmético: é o que separa produto de prazo de gerador de e-mail.

## Princípio arquitetural: fail-open

**O default é notificar.** Só o ruído explicitamente reconhecido é silenciado.

A razão está no corpus: **86 rótulos distintos** em 350 registros, de **um único tribunal**, e
**57 deles aparecem uma única vez**. A cauda é longa e é exatamente onde mora o que importa —
`Trânsito em Julgado`, `Indeferido o pedido`, `Decurso de Prazo`, `Processo Suspenso por Decisão
Judicial`, `Recebidos os Autos do Tribunal`, todos com 1 ocorrência.

Consequências:

1. **Nunca usar whitelist.** Whitelist derruba a cauda em silêncio. Blacklist erra alertando demais,
   que é o erro recuperável.
2. **Nunca classificar por frequência.** Raro ≠ irrelevante. Rótulo de 1 ocorrência pode ser o
   trânsito em julgado.
3. **Rótulo desconhecido alerta**, e entra numa fila de triagem no admin (`movimentacao_rotulos`,
   com contador). O admin promove ou rebaixa. O sistema aprende sem nunca ter ficado cego.
4. **CRÍTICO vence RUÍDO.** Se um texto casa com os dois padrões, prevalece o crítico. Impede que um
   regex de ruído largo demais engula algo importante.

## Os três tiers

Distribuição **medida** sobre o corpus inteiro (1.005 movimentações das 9 fixtures pagas), com o
classificador implementado:

| tier | ação | volume | % |
|---|---|---|---|
| **CRÍTICO** | e-mail imediato, no mesmo dia | 316 | 31% |
| **RELEVANTE** | digest diário + resumo semanal | 214 | 21% |
| **RUÍDO** | só timeline, nunca notifica | 475 | 47% |

**Zero rótulos desconhecidos** — o seed cobre 100% do vocabulário do TJSP observado. Tribunal novo
trará vocabulário novo, e é o fail-open que segura o intervalo.

Sinais extraídos no mesmo passe: **110** movimentações com `Data da Publicação` (o aviso que chega
antes do prazo correr) e **191** com `Relação:` (chave de agrupamento do par DJE).

Os testes travam a calibragem em faixas (ruído 30–55%, crítico 20–50%): padrão novo que engula
demais faz o ruído estourar; padrão que suma transforma o e-mail imediato em metralhadora.

### CRÍTICO — gera prazo ou encerra fase

| padrão | ocorrências |
|---|---|
| `Certidão de Publicação Expedida` | 38 |
| `Remetido ao DJE` (+ `para Republicação`) | 30 |
| `Decisão` / `Decisão de 2ª Instância` / `Proferidas Outras Decisões` / `Indeferido o pedido` | 13 |
| `Proferido Despacho` (+ `de Mero Expediente`) | 6 |
| `Ato Ordinatório - Intimação - Portal` / `- DJE` | 6 |
| `Extinto o Processo sem Resolução do Mérito` | 5 |
| `Arquivado Definitivamente` | 5 |
| `Decurso de Prazo` | 3 |
| `Trânsito em Julgado` / `Certidão de Trânsito em Julgado ... Expedida` | 3 |
| `Processo Suspenso ou Sobrestado por Decisão Judicial` / `por IRDR` | 2 |
| `Início da Execução Juntado` | 2 |
| `Recebidos os Autos do Tribunal de Justiça` | 1 |

### RELEVANTE — informa, não acorda

`Conclusos para Despacho` (8) · `Conclusos para Decisão` (7) · `Arquivado Provisoriamente` (9) ·
`Petição Juntada` (~12) · `Pedido de Habilitação Juntado` (~10) · `Certidão de Cartório Expedida`
(~10) · `Contrarrazões Juntada` (4) · `Ofício Juntado` (4) · `Documento Juntado` (3) ·
`Mensagem Eletrônica (e-mail) Juntada` (3) · `Remetidos os Autos para o Tribunal de Justiça/Colégio
Recursal` (3) · `Apensado ao processo` (1) · `Realizado cálculo de custas` (1) ·
`Certidão de Objeto e Pé Expedida` (1)

`Conclusos` merece nota: não gera prazo, mas antecipa decisão. É o sinal mais útil do tier — vale
destaque visual na timeline.

### RUÍDO — nunca notifica

| padrão | ocorrências | por quê |
|---|---|---|
| `Redistribuído por Direcionamento` | 48 | o próprio texto diz *"movimentação exclusiva do distribuidor"* |
| `Remetidos os Autos para o Cartório Distribuidor Local para Redistribuição` | 48 | par interno da anterior |
| `Suspensão do Prazo` | 16 | manutenção da tabela de feriados: *"Prazo ... alterado para 23/11/2032 devido à alteração da tabela de feriados"* |
| `Tema 51 - IRDR ...` / `Tema S1264 ...` | 14 | etiqueta temática, não ato |
| `Certidão de Não Consulta ao Teor da Informação` | 9 | contabilidade interna de prazo |
| `Autos no Prazo` | 8 | estado, não evento |
| `Certidão de Remessa da Intimação Para o Portal Eletrônico Expedida` | 6 | certidão interna de remessa; a intimação real vem no par DJE |

⚠️ **`Suspensão do Prazo` (ruído) ≠ `Processo Suspenso ou Sobrestado por Decisão Judicial`
(crítico).** Prefixos parecidos, significados opostos. O casamento precisa ser por prefixo
normalizado ancorado, nunca por `LIKE '%suspens%'`.

## Regras de implementação

### 1. Casar por prefixo normalizado, não por igualdade

O rótulo vem colado ao detalhe variável. Normalizar (colapsar espaços, remover acento, minúsculas)
e cortar no primeiro separador conhecido:

```
 Relação:  |  Teor do ato:  |  Certidão -  |  Prazo referente  |  Vistos.
 Nº do documento  |  Documento:  |  Nº Protocolo:  |  Intime-se
```

Foi assim que 350 textos colapsaram em 86 rótulos.

### 2. Agrupar o par do mesmo ato

`Remetido ao DJE` (dia X) e `Certidão de Publicação Expedida` (dia X+1) são **o mesmo ato**, ligados
pelo mesmo número de `Relação:`. Alertar duas vezes é ruído auto-infligido.

Agrupar por `(processo, relacao)` e notificar uma vez, preferindo a `Certidão de Publicação` —
porque é ela que carrega a data que inicia o prazo.

### 3. Extrair os sinais estruturados

Estão no texto, medidos no corpus:

| sinal | ocorrências | destino |
|---|---|---|
| `Data da Publicação: dd/mm/aaaa` | 38 | `prazo_inicio_em` — é a data que conta prazo, e vem **antes** de acontecer (visto: movimentação de 31/07 com publicação em 03/08) |
| `Teor do ato: ...` | 29 | corpo da decisão, guardar separado do rótulo |
| `Nº Protocolo:` + `Tipo da Petição:` | ~26 | metadado da petição |
| `Relação: NNNN/AAAA` | 67 | chave de agrupamento do par (regra 2) |

O `Data da Publicação` futuro é o achado mais valioso do corpus: dá para avisar o advogado **antes**
de o prazo começar a correr.

⚠️ Datas em `dd/mm/yyyy` ⇒ **`DataBr::parse`**. `Carbon::parse('03/08/2026')` lê como 8 de março.

#### `prazo_inicio_em` tem DUAS vias, não uma (2026-08-03)

O DJE não é o único caminho de intimação. Na **intimação pelo portal eletrônico** o prazo começa por
**decurso da leitura**: a parte é intimada no portal e, se não consulta o teor em 10 dias corridos, a
intimação é havida por realizada no termo do prazo (Lei 11.419/2006, art. 5º, §3º). O e-SAJ registra
esse termo com a `Certidão de Não Consulta ao Teor da Informação — Contagem de Prazo do Ato`,
expedida **no próprio dia** em que o decêndio se esgota.

| via | âncora no texto | data do prazo | permite véspera? |
|---|---|---|---|
| Publicação no DJE | `Data da Publicação: dd/mm/aaaa` | a data anunciada, **futura** | sim |
| Decurso da leitura | `contagem de prazo do ato` | a data da **própria movimentação** | não — o termo já se esgotou |

Publicação **vence** quando as duas expressões aparecem no mesmo texto: é a data anunciada.
`ClassificadorMovimentacao::dataInicioPrazo()` é a fonte única dessa precedência, e
`AgendaPrazos::origem()` a espelha para dizer na tela por qual via a parte foi intimada — divergir
faria o rótulo mentir sobre a origem da data.

**O que NÃO casa, de propósito:**
- `Certidão de Remessa da Intimação para o Portal Eletrônico` — apenas ABRE o decêndio (14 no
  corpus). Virar compromisso poria na agenda uma data em que nada começa.
- `Decurso de Prazo` — ali o prazo **terminou**.

> ⚠️ **Movimentação que gera prazo é CRÍTICA por construção.** O prefixo
> `certidao de nao consulta ao teor da informacao` está em `RUIDO`, então antes desta regra a
> movimentação que INICIA o prazo era a única classificada como administrativa: aparecia na agenda
> e **nunca notificava**. `tier()` promove qualquer movimentação com `prazo_inicio_em` — abaixo do
> override do admin, que continua podendo silenciar. A promoção acontece **depois** de
> `registrarDesconhecido()`: rótulo inédito que gera prazo é o pior candidato possível a ficar fora
> da fila de triagem, porque o override prometido como escape hatch não se aplica a um rótulo que o
> admin nunca vê.

**Backfill:** `monitoramento:reclassificar-movimentacoes [--dry-run] [--user=]` reprocessa o texto já
persistido — custo zero de fonte paga. `notificada_em` e `vespera_avisada_em` ficam **intocados**:
reclassificar não pode reabrir aviso já recebido nem disparar e-mail retroativo. Rodado em produção
em 2026-08-03 (23 movimentações, todas `RUIDO` → `CRITICO` com prazo).

### 4. Override por usuário

O advogado pode silenciar um rótulo na conta dele. Preferência de usuário, nunca reclassificação
global — o que é ruído para um é sinal para outro.

### 5. Fila de triagem

Tabela `movimentacao_rotulos`: `rotulo`, `tier`, `origem` (`triagem` | `desconhecido`),
`exemplo_texto`, `visto_count`, `primeiro_visto_em`.

Rótulo inédito nasce `desconhecido` + tier `RELEVANTE` (fail-open), notifica no digest e aparece no
admin para classificação. Nada fica cego enquanto espera triagem.

**O seed vive em PHP, não na tabela** (`ClassificadorMovimentacao::CRITICO/RELEVANTE/RUIDO`): é
regra de negócio, precisa existir em banco recém-criado sem depender de `db:seed`, e é testável.
A tabela guarda só o que o admin reclassificou (`triagem`, que **vence** o seed) e o que chegou
desconhecido. Ordem de resolução: override do admin → seed → fail-open.

Isso é o que mantém a expansão de tribunais desacoplada: vocabulário novo entra sozinho na fila,
sem deploy do time de monitoramento.

⚠️ O override é cacheado por 5 min (uma varredura de 40 páginas são ~5.000 classificações; uma
query por item derrubaria a varredura). O cache é invalidado no `saved`/`deleted` do model — sem
isso o admin reclassificaria na tela e acharia o botão quebrado.

## Testes

O corpus dos 350 movimentos vira **fixture congelada** — é a suíte de regressão do classificador.

- todo rótulo do seed cai no tier esperado
- rótulo inédito cai em `RELEVANTE` + `desconhecido`, nunca em `RUÍDO`
- `Suspensão do Prazo` ⇒ RUÍDO **e** `Processo Suspenso ... por Decisão Judicial` ⇒ CRÍTICO
- texto que casa ruído + crítico ⇒ CRÍTICO
- par `Remetido ao DJE` + `Certidão de Publicação` com a mesma `Relação:` ⇒ 1 notificação
- `Data da Publicação` futura extraída como `prazo_inicio_em`
- `DataBr::parse` em data ambígua (`03/08/2026`)

## Limites conhecidos

- **Corpus de um tribunal só.** 86 rótulos são o vocabulário do e-SAJ/TJSP. TRF, TRT e PJe têm
  vocabulário próprio — cada fonte nova exige seu seed, colhido do primeiro lote real. O fail-open
  cobre o intervalo.
- **Classe processual muda o peso.** `Arquivado Definitivamente` numa execução fiscal é rotina; num
  processo de conhecimento é o fim. Ponderar por `classe` fica para depois de haver uso real.
- **O tier não é conselho jurídico.** CRÍTICO significa "olhe isto hoje", não "há prazo correndo".
  O termo precisa dizer isso.
