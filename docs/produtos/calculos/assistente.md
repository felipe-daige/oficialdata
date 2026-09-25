---
status: concluido
atualizado: 2026-09-25
owner: Felipe
tags: [produtos, calculos, assistente, cumprimento-de-sentenca]
---

# Assistente de cálculo — cumprimento de sentença e atualização simples

> Parte da área **Cálculos** ([README.md](README.md)). Reaproveita o motor da
> [Atualização de Débito Judicial](atualizacao-judicial.md) — não é calculadora nova, é uma
> porta nova para a mesma conta.

## Por que existe

Crítica de cliente (2026-09-24), sobre `/app/atualizacao-judicial/novo`:

1. **Informação demais na tela.** Quatro seções de formulário, cinco regimes lado a lado, timeline
   de fases, tabela de lançamentos, multa, dois honorários, prévia com dois blocos e um "Como
   funciona" de 17 KB — tudo ao mesmo tempo. No Jusfy a mesma conta é um passo a passo que pede
   uma informação por vez.
2. **Não achou como fazer cálculo de sentença.** O caminho existia (botões "Particular / Fazenda
   Pública" dentro de "Regime de correção", que só preenchem as fases do Personalizado), mas nada
   na tela o anunciava. E o modal "Novo cálculo" oferece "Atualização de débito", não o nome que o
   advogado procura.

Diretriz do Felipe: **didático, simples, sem poluição — nunca.**

## Escopo desta parte

Este doc cobre a **parte 1 de 3**. As outras duas têm spec própria quando começarem:

| # | Parte | Estado |
|---|---|---|
| 1 | **Assistente** — fluxo em etapas (cumprimento de sentença + atualização simples), resultado limpo, editor atual vira modo avançado, ajustes no motor | este doc |
| 2 | **Marcos na linha do tempo** — classificador de citação / sentença / trânsito em julgado / intimação para pagamento (art. 523) nas movimentações + "Marcar como…" manual, salvo no processo; o manual vence o automático | pendente |
| 3 | **Ponte** — assistente aberto a partir do processo já chega com as datas dos marcos, cada uma dizendo de onde veio | pendente (depende de 1 e 2) |

Por que a parte 2 existe: a movimentação não traz código TPU do CNJ, só texto. Medido no acervo
de produção em 2026-09-24 (3.697 processos com movimentação): trânsito em julgado é texto
padronizado com data (852 processos); citação é média ("confirmada" vale, "determinada/expedida"
não — 1.034 processos); sentença é ruidosa ("conclusos p/ sentença", "extinto"… — 510); intimação
do 523 quase não aparece (10). Daí a marcação manual na própria linha do tempo.

**Fora do escopo:** prazo de 15 dias do 523 na `/app/prazos`; regime "Tema 810" com 1% a.m.
(ponto (c) da auditoria — o assistente não o usa e mexer nele muda cálculos salvos no avançado;
vai para o backlog); calculadora de Honorários.

## 1. Porta de entrada

O modal "Novo cálculo" (`partials/modal-novo-calculo.blade.php`) passa a ter três cartões com
nome de gente:

| Cartão | Linha de apoio | Destino |
|---|---|---|
| **Cumprimento de sentença** | Valor da condenação com correção, juros, multa e honorários do art. 523 | assistente, fluxo `sentenca` |
| **Atualizar um valor** | Quanto vale hoje um valor de outra data | assistente, fluxo `atualizacao` |
| **Custo do processo** | (inalterado) | `/app/custo-processo/novo` |

O `PaletteRegistry` (Ctrl+K) ganha "Cumprimento de sentença" apontando para o fluxo `sentenca`.

## 2. As etapas

Revisto em 2026-09-25 (pedido do Felipe: etapas mais enxutas). Uma **tela por assunto**, não uma
pergunta por tela: sentença caiu de 7 para 4 etapas, atualização de 4 para 2. Passos no topo
(`N. Nome` + resumo da resposta embaixo; os já respondidos voltam por clique — substituíram os
chips), **Voltar** / **Continuar**, no máximo uma frase de ajuda por bloco.

### Fluxo `sentenca` — 4 etapas (`partes`, `condenacao`, `correcao`, `honorarios`)

| # | Tela | Campos | Ajuda |
|---|---|---|---|
| 1 | Quem são as partes? | autor · réu · número · cliente (todos opcionais, só identificam o PDF) + **o réu é** Particular / Fazenda Pública (obrigatório) | Define as regras legais de correção e juros |
| 2 | Qual a condenação? | tipo (dano moral · material · contrato/outro) + valor + corrige desde · **juros desde** citação / evento / outra + data | Súm. 362 / 43 conforme o tipo; art. 405 CC × Súm. 54 |
| 3 | Qual índice e taxa de juros? | "Padrão legal" (recomendado, frase do §5) · "Os que a sentença fixou" → índice + taxa + virada legal | — |
| 4 | Há honorários de sucumbência? | não · percentual · valor fixo + **checkbox** "Réu intimado e não pagou em 15 dias" → data da intimação | Soma multa 10% + honorários 10% (art. 523 §1º) |
| ✓ | Resultado | §3 | |

- **Art. 523 deixou de ser etapa** — é o caso menos comum; virou checkbox desmarcado por padrão no
  fim da etapa 4 (`intimado_523: false` no estado inicial).
- **A busca "É de um processo do seu acervo?" foi removida** (e com ela a rota
  `GET /app/atualizacao-judicial/processos`). A identificação é a padrão do cálculo, digitada na
  etapa 1. `?processo=` continua pré-preenchendo partes, número, cliente e a sugestão de valor da
  causa (só sugestão — "é o valor pedido, não o da condenação").

### Fluxo `atualizacao` — 2 etapas (`valor`, `indices`)

1. Valor · data do valor · atualizar até (padrão: hoje).
2. Índice (padrão IPCA; comuns + "outros") · juros: sem / com % ao mês (+ desde, padrão = data do valor).

Identificação (partes, número, cliente) fica recolhida no resultado: "Identificação no PDF (opcional)".

### Regras de tela (o que mantém a tela limpa)

- **Sem total ao vivo durante as perguntas.** O número só aparece no resultado. A prévia não é
  chamada até a última etapa.
- **Título sugerido** ("Cumprimento de sentença — {autor} × {réu}", ou a data sem partes),
  editável no resultado.
- **Validação por etapa:** "Continuar" só habilita com a etapa válida; mensagem em uma linha.
- Opções em cartão com estado marcado por `:has(input:checked)` — CSS local no blade (sem classe
  Tailwind nova, sem rebuild).
- **"Como funciona"** (o partial de 17 KB) sai do topo. Vira "Como chegamos nesse número" no
  resultado.
- Design system DANFE, texto sem emoji (memória `feedback_tom_mensagens_cliente`).

## 3. Resultado

Revisto em 2026-09-25 (crítica do Felipe: "tela de resultado muito ruim"; copy para advogado).

```
← Voltar para as respostas

Cumprimento de sentença — Maria Souza × Banco X           (título editável)
Processo 0801234-56.2023.8.12.0001

TOTAL DO DÉBITO
R$ 107.744,87
atualizado até [25/09/2026]
Índices oficiais publicados até 08/2026. Os meses posteriores entram assim que divulgados.
[■■■■■■■■■■■■■■■■■■■■■|■■■|■■■■■■|■■■■■■■]   barra de composição

■ Principal                        R$ 50.000,00   Condenação; correção desde 10/03/2023
■ Correção monetária               R$  8.152,89   Fator acumulado 1,163058
■ Juros de mora                    R$ 21.658,13   Desde 14/11/2022
Débito atualizado (principal corrigido + juros)   R$ 79.811,02
■ Multa de 10%                     R$  7.981,10   Art. 523, §1º, CPC
■ Honorários advocatícios de 10%   R$  7.981,10   Fase de cumprimento
■ Honorários sucumbenciais         R$ 11.971,65   15% sobre o débito atualizado
═══════════════════════════════════════════════
Total do débito                    R$ 107.744,87

[Salvar cálculo | Salvar alterações]  [Baixar PDF]  [Planilha Excel]

Parâmetros do cálculo            (cada linha com "Alterar" → volta à etapa)
  Executado · Condenação · Correção desde (Súm. 362/43) · Juros de mora desde (art. 405 CC /
  Súm. 54) · Correção e juros · Honorários sucumbenciais · Art. 523, §1º, CPC

▸ Memória de cálculo  (frase do regime + por lançamento: trechos de índice com fator acumulado)

Precisa lançar parcelas, abater pagamentos parciais ou definir fases de índice? Abrir no modo avançado
[Voltar]
```

- **Voltar sempre disponível no resultado**: link no topo e a barra de navegação de baixo (só
  com Voltar; o Continuar some). Ambos voltam à última etapa. Substituiu o "Editar respostas".
- Linha com valor zero não aparece; o subtotal "Débito atualizado" só quando há acréscimo.
- 🔴 **A frase de índice/juros NÃO vem do `regime_label` do motor**: no padrão legal o
  `AssistenteSentenca` monta fases com `regime = personalizado`, e o motor devolve "Personalizado —
  definidos pelo usuário", que é falso para quem escolheu o padrão legal. A frase sai do preset
  (`descricoes[reu]`) ou das respostas (`fraseIndices()` no JS).
- `defasado`/`corrigido_ate` do motor aparecem embaixo do total.
- Ressalvas só quando existem, uma linha cada (`avisos` do motor).
- Copy em registro jurídico: exequente/executado, termo inicial, súmulas e artigos citados junto da
  escolha. Texto sem emoji.
- PDF/Excel: os mesmos exports; a memória técnica completa continua no PDF.
- **Salvar** usa o título sugerido quando vazio. Botão diz "Salvar cálculo" (novo) ou "Salvar
  alterações" (já salvo).

## 4. Persistência e reabertura

Coluna nova **`calculos_atualizacao.respostas_assistente`** (`jsonb`, nullable). Regra do repo:
**editar a migration existente** de `calculos_atualizacao` e aplicar o `ALTER TABLE` à mão em prod
**na primeira task** (working tree é produção); registrar em `docs/plataforma/schema.md` no mesmo
commit.

Formato:

```json
{ "versao": 1, "fluxo": "sentenca", "etapa": "resultado", "respostas": { "reu": "particular", "valor_cents": 5000000, ... } }
```

| Cálculo | Abre em |
|---|---|
| com `respostas_assistente` | Resultado (com "Editar respostas" → assistente preenchido) |
| sem (antigos, ou editados no avançado) | Modo avançado, como hoje |

- **Salvar pelo modo avançado grava `respostas_assistente = null`.** O cálculo passou a ter o que
  o assistente não representa (fases manuais, créditos, custas). Antes de abrir o avançado a
  partir do resultado, a tela avisa: "Ao editar em detalhe, este cálculo passa a abrir sempre no
  modo avançado."
- `versao` existe para que uma mudança futura no formato das respostas não quebre cálculo salvo:
  versão desconhecida abre no avançado.
- Rascunho local (`localStorage`, já existente): passa a guardar também fluxo + etapa atual. F5 no
  meio do assistente volta à mesma pergunta.

## 5. Onde a conta é montada — `AssistenteSentenca`

As respostas viram payload **no PHP**: `App\Services\Correcao\AssistenteSentenca::payload(array
$respostas): array` devolve exatamente o payload que o editor avançado envia hoje (lançamentos,
regime, fases, multa, honorários, `data_correcao`).

- `previa`, `store`, `update` e os exports aceitam `respostas_assistente`. Quando presente, o
  controller **deriva** o payload dela e **ignora** os campos de cálculo enviados (convenção:
  campo derivado nunca é aceito da tela). Título, partes, número e cliente continuam vindo do
  formulário.
- Validação das respostas em `SalvarCalculoAtualizacaoRequest` (regras condicionais por `fluxo`),
  com a mesma regra de escopo de `cliente_id`.
- O JS do assistente **não calcula nada** e não conhece regra jurídica: só coleta respostas,
  chama `previa` no resultado e desenha.

Mapeamento (`sentenca`):

| Resposta | Vira |
|---|---|
| valor + data (etapa 2) | 1 lançamento `debito`, `data` = data escolhida |
| juros desde (etapa 2) | `data_inicio_juros` do lançamento |
| réu (etapa 1) + "padrão legal" (etapa 3) | `regime = personalizado` + fases de `PresetSentenca` (§6) |
| etapa 3 "sentença fixou" | `regime = personalizado`, fase com o índice e a taxa informados. Segue a sub-pergunta "Aplicar a virada legal a partir de {data}?" (padrão **Sim**): particular → Lei 14.905 em 30/08/2024 (IPCA + Taxa Legal); Fazenda → EC 113 em 09/12/2021 (SELIC). "Não" = índice e taxa da sentença até o fim |
| checkbox art. 523 (etapa 4) | `multa_pct = 10`, `multa_sobre_juros = true`, `pct_cumprimento = 10` |
| sucumbência (etapa 4) | `tipo_sucumbenciais` + `pct_sucumbenciais` / `sucumbenciais_fixo_cents` |
| (fixo) | `honorarios_sobre_multa = false`; contratados zerados; `data_correcao` = hoje |

Frase do "padrão legal" na etapa 3, gerada a partir das fases (nunca texto solto):
- Particular: "Índice da sentença (padrão IPCA) + 1% ao mês; a partir de 30/08/2024, IPCA + Taxa
  Legal (Lei 14.905)."
- Fazenda: "TR + poupança até 25/03/2015; IPCA-E + poupança até 08/12/2021; SELIC a partir de
  09/12/2021 (EC 113)."

## 6. Mudanças no motor

Todas **aditivas** — o modo avançado segue funcionando e o significado dos campos existentes não
muda.

1. **Verba `cumprimento` (art. 523 §1º).** Terceiro honorário, percentual, independente dos
   outros dois (nenhum entra na base do outro). Campos `pct_cumprimento` (default 0 no avançado,
   10 no assistente) e `cumprimento_cents` na memória. Base = `max(0, principal)` — **sem** a
   sucumbência e **sem** a multa (decisões i e ii abaixo).
2. **`total_devido_cents`** = principal + multa + custas + sucumbenciais + cumprimento. É o
   número grande do resultado. **`total_geral_cents` não muda** (continua sem honorários; PDF e
   goldens dependem dele). Contratados ficam fora do total devido — são despesa do cliente com o
   próprio advogado, não dívida do réu.
3. **Preset particular (ponto (b) da auditoria).** Passa a ser: fase 1 = índice da sentença
   (padrão IPCA) + 1% a.m.; fase 2 a partir de **30/08/2024** = IPCA + juros **Taxa Legal**. Sai a
   EC 113 deste preset (é regra da Fazenda). Para isso o Personalizado aceita
   `juros_indice = taxa_legal`: **soma simples** das taxas mensais oficiais (SGS 29543, pro rata
   die no mês parcial), com o mesmo fallback e aviso do `RegimeTaxaLegal`. A soma sai do
   `RegimeTaxaLegal` para uma peça compartilhada (ex.: `TaxaLegalMensal`) usada pelos dois — sem
   duplicar a conta. `SalvarCalculoAtualizacaoRequest` aceita `taxa_legal` em `fases.*.juros_indice`.
4. **Preset Fazenda (ponto (d)).** Na fase "TR + poupança", os juros usam a poupança **sem a TR**
   (fator mensal da poupança ÷ fator da TR do mesmo mês), via `juros_indice = poupanca_juros`. A
   série 196 já inclui a TR; com o índice TR na mesma fase, a TR era contada duas vezes.
   `poupanca` puro continua existindo para quem monta fase à mão.

### Decisões jurídicas confirmadas (Felipe, 2026-09-24)

- **(i)** Multa e honorários do 523 incidem sobre o débito **sem** os honorários de sucumbência;
  a sucumbência soma à parte.
- **(ii)** Honorários do 523 **não** incidem sobre a multa de 10%.
- **(iv)** Sentença com índice/juros próprios: a virada legal (Lei 14.905 no particular, EC 113 na
  Fazenda) é uma pergunta, com padrão Sim — há quem sustente que o título vale até o fim.
- **(iii)** Os goldens dos presets mudam com os itens 3 e 4. Cada número novo é **recalculado à
  parte**, direto das séries brutas do SIDRA e do SGS (como na auditoria de 2026-09-24), antes de
  ser aceito no teste.

## 7. Modo avançado

É o `editor.blade.php` atual, com dois cortes:
- "Como funciona" sai do topo → link.
- A seção "Preencher pelas fases da sentença — contra quem é a ação?" sai (o assistente é essa
  porta agora).

Ganha, no bloco de honorários, a verba "Honorários do cumprimento (art. 523)" e, na prévia, a
linha "Total devido". Rotas, controller, `previa`, exports e rascunho: inalterados.

## 8. Arquivos previstos

| Camada | Arquivo |
|---|---|
| Regra | `app/Services/Correcao/AssistenteSentenca.php` (novo) · `TaxaLegalMensal.php` (novo) · `PresetSentenca.php` · `MotorAtualizacaoJudicial.php` · `Regime/RegimePersonalizado.php` · `Regime/RegimeTaxaLegal.php` |
| HTTP | `AtualizacaoJudicialController.php` · `SalvarCalculoAtualizacaoRequest.php` · model `CalculoAtualizacao` (cast) |
| Banco | migration existente de `calculos_atualizacao` + ALTER manual em prod · `docs/plataforma/schema.md` |
| Tela | `resources/views/autenticado/atualizacao-judicial/assistente.blade.php` (novo) · `editor.blade.php` · `partials/modal-novo-calculo.blade.php` · `pdf/memoria.blade.php` · Excel builder |
| JS | `public/js/calculo-assistente.js` (novo, `window.initCalculoAssistente`, trava de idempotência, bloco de boot, registrado no `spa.js`) · `public/js/atualizacao-judicial.js` |
| Rotas | `/app/atualizacao-judicial/novo?fluxo=sentenca\|atualizacao` (literal antes de `/{calculo}`); `route:cache` em app-1 |
| Atalho | `app/Support/PaletteRegistry.php` |

A URL `/app/atualizacao-judicial/novo` sem `fluxo` continua abrindo o modo avançado (links
existentes, inclusive o "Atualizar este valor" do processo, até a parte 3).

## 9. Testes

- **Unit `AssistenteSentenca`:** cada combinação de respostas → payload esperado (particular ×
  Fazenda; dano moral × material × contrato; padrão legal × índice da sentença; 523 sim × não;
  sucumbência % × fixo × não; fluxo `atualizacao`).
- **Motor:** verba `cumprimento` (base sem multa e sem sucumbência), `total_devido_cents`,
  `juros_indice = taxa_legal` na fase (bate com `RegimeTaxaLegal` no mesmo período),
  `poupanca_juros` (TR não conta duas vezes), goldens novos conferidos à parte.
- **Feature:** `previa`/`store`/exports com `respostas_assistente` (payload derivado vence o
  enviado); reabertura no resultado × no avançado; salvar pelo avançado zera as respostas;
  `versao` desconhecida abre no avançado; escopo por usuário e anti-IDOR de `cliente_id`;
  cálculos antigos abrem intactos; `/novo` sem `fluxo` segue no avançado.
- **Tela, em Chrome real:** cumprimento de sentença de ponta a ponta, F5 no meio (volta à etapa),
  chips voltando à etapa, PDF exportado.

Suíte: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Correcao tests/Feature/Correcao'`.

## Log de progresso

- 2026-09-24 — spec aprovada em conversa (fluxo C: cumprimento com e sem 523; editor atual vira
  avançado; decisões i/ii/iii confirmadas). Partes 2 e 3 decididas, sem spec ainda.
- 2026-09-24 — **Parte 1 entregue.** Motor: verba `cumprimento` + `total_devido_cents`;
  `TaxaLegalMensal` (peça única da Taxa Legal); `juros_indice` `taxa_legal` e `poupanca_juros` no
  Personalizado; presets corrigidos. `AssistenteSentenca` + request que deriva o payload; tela
  `assistente.blade.php` + `public/js/calculo-assistente.js`; modal com 3 cartões; Ctrl+K; editor sem o
  bloco de presets. Suíte do módulo 177/177 (banco próprio `tests/phpunit-calculos.xml` — o
  `oficialdata_test` é disputado por outras sessões). Tela percorrida em Chrome headless real
  (32 verificações: travas por etapa, chips, F5, total = soma das linhas, payload).
- **Diferenças em relação ao desenho acima, decididas na implementação:**
  - `poupanca_juros` vale nas fases TR **e** IPCA-E do preset Fazenda (a série 196 leva a TR para
    dentro dos juros nas duas), não só na fase TR.
  - **Juros anteriores à data de correção passaram a contar** no Personalizado: dano moral corrige
    desde o arbitramento (Súm. 362) e rende juros desde a citação/evento (Súm. 54, art. 405 CC). O
    trecho anterior rende juros sobre o valor nominal, sem correção. Antes esse trecho sumia calado —
    era justamente o caso central do assistente. Os outros regimes (Taxa Legal, Tema 810, SELIC,
    IPCA) ainda cortam na data-base. ⚠️ Cálculo salvo no Personalizado com "juros desde" anterior à
    data-base muda de valor ao reabrir.
  - "Editar em detalhe" exige o cálculo salvo (o avançado abre o mesmo id).
- Pendências: trilha da topbar ignora `?fluxo=` (as três portas mostram "Cumprimento de sentença" —
  conserto é URL própria por fluxo); validar com login real no navegador; partes 2 e 3.
