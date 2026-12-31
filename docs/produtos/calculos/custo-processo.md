---
status: concluido
atualizado: 2026-10-09
owner: OficialData
tags: [produtos, calculos, custo-processo]
---

# Cálculo de Custo de Processo

- [x] 2026-10-09 — Identificação ampliada fora da grade e separada dos valores; revisão e validação no [README](README.md#downloads-e-juntada--2026-10-09).

- [x] 2026-10-09 — PDF compacto: identificação tabular, reembolso junto da apuração e fluxo mensal com dois meses por linha; escala e validação no [README](README.md#downloads-e-juntada--2026-10-09).

Estima **quanto o escritório vai gastar** para tocar um processo ao longo de um período.
Serve à decisão de aceitar (ou não) uma causa, e ao dimensionamento do que ela consome.

Calculadora **irmã e independente** da [Atualização de Débito Judicial](atualizacao-judicial.md).
As duas respondem a perguntas diferentes e **nenhum total cruza de uma para a outra**:

| Calculadora | Pergunta | Resultado |
|---|---|---|
| Atualização de Débito Judicial | Quanto vale **hoje** um valor de outra data? | Valor atualizado + juros + multa + honorários |
| Custo de Processo | Quanto **eu gasto** para tocar o processo? | Custo total no período + custo líquido |

Honorários (quanto **cobrar**) é uma terceira calculadora, ainda não construída. O slot já
aparece desabilitado no seletor de "Novo cálculo" para o usuário saber que está vindo.

## A decisão de produto que define o escopo

**A calculadora não infere nada sobre o escritório do usuário.**

Não existe aqui taxa de ocupação, hora faturável vs. hora trabalhada, rateio automático de
overhead, nem custo-hora derivado de salário + encargos. Esses números dependem da realidade de
cada banca e a calculadora não tem como saber quais são.

O contrato é: **a tela fornece os campos, o usuário informa quanto custa cada coisa, o motor
multiplica pelo tempo.** O único ajuste de proporção é `alocacao_pct`, e ele é um botão explícito
do usuário — não uma suposição do sistema.

Isso é o que mantém `valor_unit_cents` sempre como **entrada**, nunca como campo derivado, e o
que impede o catálogo de sugerir preços.

## O modelo

Duas entradas globais (período e multiplicadores de tempo) e uma lista de linhas de custo.

### Período

| Campo | Papel | Padrão |
|---|---|---|
| `duracao_meses` | Por quantos meses o processo será tocado | 12 |
| `dias_uteis_mes` | Converte horas *por dia* em horas no mês | 21 |
| `semanas_mes` | Converte horas *por semana* em horas no mês | 4,33 (52 ÷ 12) |

Os multiplicadores ficam **visíveis e editáveis na tela**, por decisão deliberada: são premissa,
não regra. Escondidos, o total não fecharia com a conta de cabeça do usuário e o número perderia
serventia.

### Os três tipos de linha

| Tipo | `valor_unit_cents` é | Conta |
|---|---|---|
| `hora` | R$ por hora | `pessoas × horas × ocorrências × R$/h` |
| `recorrente` | R$ por mês | `quantidade × R$/mês × meses` |
| `avulso` | R$ por unidade | `quantidade × R$` |

`ocorrências` sai da **frequência**, que só existe no tipo `hora`:

| Frequência | Ocorrências no período |
|---|---|
| `dia` | `dias_uteis_mes × meses` |
| `semana` | `semanas_mes × meses` |
| `mes` | `meses` |
| `total` | `1` — esforço fechado, não multiplica por nada |

`total` é o que permite lançar "30 h para redigir a inicial" sem que virem 30 h × 24 meses.

### Recorte do período

Cada linha tem `mes_inicio` (padrão 1) e `meses` (padrão: até o fim). O perito que atua 2 meses
não é cobrado pelos 48 do processo.

Duas normalizações, ambas com aviso na saída (`avisos[]` + `recortado: true`) em vez de silêncio:

- `mes_inicio` além do período **gruda no último mês** — zerar a linha faria o custo sumir da
  tela sem o usuário perceber.
- `meses` que estoura o período é **cortado no que resta**.

### Alocação e reembolso

- `alocacao_pct` (0–100, padrão 100) — quanto **deste** custo é **deste** processo. A saída
  expõe `bruto_cents` e `total_cents` lado a lado, então a conta continua auditável.
- `reembolsavel` (bool) — a linha **continua somando no total** (o dinheiro sai do caixa na
  hora) mas é descontada no `custo_liquido_cents`. Somar total + reembolsável seria contar duas
  vezes; o PDF diz isso explicitamente.

## Saída do motor

`MotorCustoProcesso::calcular()` devolve:

| Chave | O que é |
|---|---|
| `linhas[]` | Cada linha com `bruto_cents`, `total_cents`, `horas_totais`, `meses_efetivos`, `recortado` e `detalhe` |
| `detalhe` | A multiplicação **por extenso** — é o que separa "confie no total" de "confira o total" |
| `por_categoria[]` | Soma e percentual por categoria |
| `total_cents` | Custo total no período |
| `total_reembolsavel_cents` | Recorte do total que volta do cliente |
| `custo_liquido_cents` | `total − reembolsável` |
| `media_mensal_cents` | Média (não parcela — ver `fluxo_mensal`) |
| `fluxo_mensal[]` | Quando o dinheiro sai, mês a mês, com acumulado |
| `avisos[]` | Linhas que foram recortadas pelo período |

### Arredondamento

Dinheiro é **inteiro em centavos**. Os multiplicadores de tempo são float (4,33 não é inteiro),
então **cada linha arredonda uma única vez, no fim**, e o total é a soma de linhas já
arredondadas. Assim o que a tela mostra linha a linha fecha exatamente com o rodapé.

No `fluxo_mensal`, a sobra da divisão inteira entre os meses vai no **primeiro mês** em vez de
sumir — sem isso a soma do fluxo não bateria com o total. Cravado em teste.

## Arquitetura

| Camada | Arquivo |
|---|---|
| Motor | `app/Services/CustoProcesso/MotorCustoProcesso.php` |
| Catálogo de linhas | `app/Services/CustoProcesso/CatalogoCustoProcesso.php` |
| Export XLSX | `app/Services/CustoProcesso/Export/CustoProcessoXlsxBuilder.php` |
| Models | `app/Models/CalculoCustoProcesso.php`, `app/Models/ItemCustoProcesso.php` |
| Validação | `app/Http/Requests/SalvarCalculoCustoProcessoRequest.php` |
| Controller | `app/Http/Controllers/Dashboard/CustoProcessoController.php` |
| Editor | `resources/views/autenticado/custo-processo/editor.blade.php` |
| "Como funciona" | `resources/views/autenticado/custo-processo/partials/como-funciona.blade.php` |
| PDF | `App\Support\Pdf\Calculo::custo` + `resources/views/pdf/calculo/custo.blade.php` (ver `docs/plataforma/pdf.md`, Peça Jurídica) |
| Front | `public/js/custo-processo.js` |
| Migration | `database/migrations/2026_07_31_000002_create_custo_processo_tables.php` |

Rotas sob `/app/custo-processo`, nomes `app.custo-processo.*` — sem `index`, que é a listagem
compartilhada. **Sem gate de entitlement e sem débito de saldo**: a conta é aritmética pura, sem
nenhum provedor externo envolvido.

### Decisões que espelham a calculadora irmã

- **Sem route-model binding.** Este repo não tem global scope de tenant; `CalculoCustoProcesso
  $calculo` na assinatura resolveria por ID puro e serviria o cálculo de outra conta. O escopo
  por `user_id` é explícito, via `scopeDoUsuario`.
- **`user_id` fora do `$fillable`** nos dois models: o dono vem do usuário autenticado, nunca do
  payload.
- **Itens substituídos inteiros no update** — a tela manda sempre a lista completa; casar linha
  a linha só criaria caminho para órfão.
- **Export recusa cálculo vazio** (422). A tela desabilita os botões; a guarda no controller
  fecha o caminho por teclado, replay de request ou script.

### Divergência deliberada

O pai guarda **snapshot** de `total_cents` e `total_reembolsavel_cents`, o que a calculadora
irmã não faz. Lá o cálculo depende de série de índice externa e um snapshot envelheceria; aqui é
aritmética pura sobre dados próprios, então a listagem pode mostrar o total sem rodar o motor por
linha. O snapshot é **sempre recalculado a partir do payload validado** — nunca aceito da tela,
que poderia forjá-lo.

## Front

- [x] Editor em três etapas: período e identificação → custos → revisão.
- Navegação livre pelas etapas, com retorno preservando os campos, foco no título e indicação da etapa atual. Cálculos concluídos reabrem na revisão; rascunhos retomam a etapa salva.
- Resumo ao vivo acompanha o preenchimento. Cada tipo de custo explica sua multiplicação; período do item, participação e reembolso ficam em um bloco expansível.
- Revisão explica total, líquido e média mensal e conclui automaticamente o cálculo quando válido. Nome é opcional (título automático); “Salvar agora” repete a tentativa.
- Export fica bloqueado desde a edição (inclusive no debounce) e após falha de prévia, até uma resposta válida.


`public/js/custo-processo.js`, JS puro sem framework nem build (mesmo padrão dos demais bundles
de página). Registrado em `resources/js/spa.js` no mapa `_spaScriptInitializers`.

Invariante do arquivo: **o total nunca é calculado no front.** Toda soma vem do motor via
`/previa`; o JS só desenha. Duplicar a aritmética no JS criaria duas verdades — e a que o usuário
exporta seria a do PHP.

Linhas de custo são **cards, não linhas de tabela**: são 11 campos por linha e uma tabela com 11
colunas não cabe em viewport nenhum sem virar rolagem horizontal ilegível.

## Listagem e criação

Esta calculadora **não tem listagem própria**. Os cálculos salvos aparecem em `/app/calculos`
junto com os das demais, e `/app/custo-processo` redireciona para lá já filtrado. A criação passa
pelo modal seletor. Os dois estão documentados no [README da área](README.md).

## Testes

2026-10-02: controller de custo aprovado na suíte completa; autosave também validado no navegador, incluindo falha de rede e retomada após F5. Detalhes no [README](README.md#testes).

Histórico da validação em 2026-10-01: 46 testes / 153 assertions passaram com renderização AJAX (cópia temporária da suíte, removida após execução). A suíte original teve 6 falhas de renderização do layout pela ausência de `trial_qualificacoes` no banco isolado `oficialdata_test_calculos`; 40 testes passaram. Sintaxe JavaScript validada com `node --check`.

| Arquivo | Cobre |
|---|---|
| `tests/Unit/CustoProcesso/MotorCustoProcessoTest.php` | Frequências, recorte de período, alocação, reembolso, agregações, arredondamento, bordas |
| `tests/Feature/CustoProcesso/CustoProcessoControllerTest.php` | Persistência, snapshot de totais, escopo de conta (IDOR), validação, exports, telas |

Os números do teste de motor são conferíveis à mão de propósito: se um quebrar, dá para refazer
a multiplicação no papel e saber de que lado está o erro.

Dois testes travam a documentação da tela contra drift: o "Como funciona" lê os rótulos de
`MotorCustoProcesso::TIPO_LABEL` e a contagem de `CatalogoCustoProcesso::todos()`, e o teste
verifica que o texto renderizado bate com as classes. Se o motor ganhar um tipo ou o catálogo uma
linha e o texto não acompanhar, o teste cai — em vez de a documentação envelhecer calada.

## Escopo — o que fica de fora

- **Não é proposta de honorário.** Não sugere preço nem margem.
- Não calcula risco de sucumbência, probabilidade de êxito nem valor da causa.
- Não corrige valores no tempo: R$ 1,00 no mês 1 e no mês 40 somam igual. Para isso existe a
  Atualização de Débito Judicial.
- A qualidade da estimativa é a qualidade das premissas que o usuário informou.

## Log de progresso

- 2026-10-01 — Editor em etapas alinhado ao assistente de cálculos, com orientações contextuais, campos rotulados e revisão dos custos.

- [x] 2026-10-02 — Rascunho durante preenchimento e conclusão automática na revisão, sem duplicar. Banner mobile compacto e “Como funciona” recolhido apenas na revisão.
