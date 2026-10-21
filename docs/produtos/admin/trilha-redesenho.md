---
status: concluido
atualizado: 2026-10-21
owner: Felipe
tags: [produtos, admin, trilha, design]
---

# Trilha de consultas — redesenho da tela (`/app/admin/consultas`)

Desenho aprovado pelo Felipe em 21/10/2026 e entregue no mesmo dia (plano: `docs/superpowers/plans/2026-10-21-trilha-redesenho.md`, local). Depois da aprovação, o Felipe pediu: alvo sem destaque, quem pediu e a tela primeiro, e "quem fez" em toda lista — feito (`AutoriaMonitoramento`). Maquete clicável (dados inventados):
<https://claude.ai/artifact/UD18aEuNF87ofgKA6CE9kz> — telas "Aba Pedidos — computador",
"Aba Processos e OAB — computador" e "Aba Pedidos — celular". Estado vivo da trilha:
[README do admin § Trilha de consultas por usuário](README.md#trilha-de-consultas-por-usuário).

## Por quê

O Felipe abre a trilha para responder, nas palavras dele: **ver as últimas consultas feitas,
quais consultas monitoradas existem e quando foram executadas** — e, de cada uma, **se deu certo
ou errado, o tempo de processamento, quem consultou, quanto nos custou e quanto cobramos**.

Os números de cima "estão até bons". O problema é a organização: listas demais, e cada pedido
ocupa meia tela porque a coluna "Horários e tempos" despeja o tempo de cada fonte dentro da linha
(Início / Pedido / Resultado: não medido / Repasse: não medido / horário, repetido por fonte).

## Objetivos

1. Cada aba tem **uma lista só**, de uma unidade só.
2. Cada linha da lista responde as cinco perguntas sem abrir nada: resultado, tempo, quem,
   custo, cobrado (e margem nos pedidos).
3. Linha de **altura fixa e previsível**; o detalhe (fontes de um pedido, verificações de um
   monitoramento) mora no **expandir**, nunca na linha.
4. Tempo é **um número**; a sequência de etapas fica no detalhe e no `title`.
5. Monitorados: **em monitoramento primeiro**, com início e encerramento à vista.

## Não objetivos

- Mudar regras de dinheiro (custo, cobrado, bônus, receita, margem, uso interno), de situação
  (ativo/pausado/encerrado) ou de quem é o dono do pedido. Tudo isso já vale e fica como está.
- Mudar filtros que existem (pessoa e escopo, fonte, resultado, código, período, busca, tipo,
  situação, sem cliente). Só a arrumação deles muda.
- Criar aba nova ou juntar abas.

## Anti-objetivos (falha mesmo que funcione)

- **Mexer no visual das abas.** O Felipe pediu explicitamente: os botões das abas (Pedidos,
  Certidões monitoradas, Processos e OAB monitorados, Fora de pedido + contador) ficam como estão
  hoje, no componente `x-admin.abas`. A maquete desenha abas diferentes só por ser maquete.
- Voltar a ter duas listas na mesma aba (ex.: monitoramentos + verificações; assinaturas +
  disparos).
- Linha de pedido que cresce com o número de fontes.
- Esconder "não medido" atrás de um zero: custo/tempo não medido segue escrito como tal (regra
  do README: zero inventado mente).

## Restrições

- **Parte da reorganização em abas ainda não commitada** (outra sessão, 20/10, parada desde 17:46):
  `AdminTrilhaConsultasController` com `?aba=`, `_situacoes.blade.php`, `_tempos.blade.php`,
  `TrilhaAbasTest`, mudanças em `TrilhaConsultasService`/`TrilhaExecucoesService`/
  `TrilhaMonitoramentoService` e nos testes da trilha. Felipe confirmou (21/10) que esse trabalho
  é dele e que o redesenho parte dele. Commitar esse estado primeiro, como está, antes de mexer.
- Working tree é a produção e tem outras sessões: editar por trecho, commitar só os próprios
  caminhos (CLAUDE.md).
- Design system DANFE: selo com cor por `style` (tokens `--ui-tint-*`), nunca classe Tailwind de
  cor; Inter; texto ≥ 14 px (13 px só em legenda secundária, como hoje); validar **claro e
  escuro, computador e celular** antes de concluir.
- Celular: o padrão da casa é `tabela-cards` (a linha vira cartão rótulo/valor). Onde o cartão
  desenhado (bloco de destaque + 4 números embaixo) não couber no `tabela-cards`, CSS próprio em
  `public/css/` — classe Tailwind nova exige `npm run build`.
- Nenhuma migration nova: coluna nova vai no bloco idempotente da migration existente +
  `ALTER TABLE` à mão em prod, no mesmo commit (`docs/plataforma/schema.md` junto).
- SPA: listeners em `window._cleanupFunctions`; links da trilha com `data-link` são `/app/*`.

## A tela — comum a todas as abas

De cima para baixo:

1. **Abas** — inalteradas.
2. **Cartões de números** da aba (grade que quebra em 2 colunas no celular). Os valores são os
   que a aba já calcula hoje; só saem da frase corrida e viram cartões (rótulo, número grande,
   uma linha de apoio).
3. **Filtros numa faixa só**, com "Mais filtros" para o que é raro (código; na aba Pedidos,
   também resultado se não couber). O seletor de situação dos monitorados vira um filtro da
   faixa, não um seletor solto acima da lista.
4. **A lista da aba**, com cabeçalho curto ("Pedidos · mais recentes primeiro") e paginação.

"Horários de Brasília" vira uma legenda pequena ao lado do título.

## Aba Pedidos

**Cartões:** Pedidos (alvos embaixo) · Custo provedor · Cobrado (bônus embaixo) · Receita ·
Margem · Uso interno (aviso "N pedidos sem custo medido" embaixo, em âmbar, quando houver).
Fonte: `TrilhaConsultasService::resumo()`.

**Em andamento:** faixa verde acima da lista com os pedidos abertos (`emAndamento()`), um por
item: nº, fonte ou "aguardando o cartório", alvo, há quanto tempo. Some quando não há nenhum.

**Linha do pedido** (colunas, nesta ordem):

| Coluna | Conteúdo | De onde vem hoje |
|---|---|---|
| ▸ | botão de abrir (`aria-expanded`) | já existe |
| Quando | hora em destaque, data embaixo | criação do lote |
| Pedido | alvo (razão social ou "N alvos") · documento · "#nº · N fontes · via canal" | cabeçalho do lote |
| Quem pediu | nome; embaixo "dono da conta", "membro · conta de X" ou "conta interna" | autoria do lote |
| Resultado | selos por desfecho ("11 sucesso", "3 nada consta", "1 recusa"…) | quebra por desfecho |
| Tempo | **um número**: do início do pedido até o último resultado entregue; embaixo uma legenda curta ("a fonte mais lenta", "esperou o cartório", "resultado não medido") | tempos assíncronos; sem eles, `duracao_ms` do lote |
| Custo | valor ou "não medido" | `custo` / `custo_medido` |
| Cobrado | valor; embaixo "pago com bônus" ou "estornado" quando for o caso | `cobrado`, bônus |
| Margem | valor (verde ≥ 0, vermelho < 0) ou "interno" | `margem` |

**Expandir o pedido → tabela das fontes** (uma linha por fonte × alvo):
Fonte (nome + chave em mono) · Alvo · Resultado (selo) · Código · **Tempo** · Custo · Cobrado.

O **Tempo da fonte** é um número só, com uma legenda de uma linha embaixo:
`pedido 38 s · resultado não medido`, `pedido 13 s · cartório 53 min · entrega < 1 s`. A
sequência completa (Início → pedido → resultado → entregue, com horários) vai no `title` da
célula. Some a coluna "Horários e tempos" da linha do pedido e o bloco de etapas empilhado
(`_tempos.blade.php` deixa de ser renderizado na linha; o dado continua vindo de
`temposAssincronos()`).

Pedido com muitas fontes: mostra as primeiras e "Ver as outras N fontes" — o corte é do builder.

## Aba Certidões monitoradas

Hoje: lista de assinaturas **e** uma segunda lista de disparos. Passa a ser **uma lista**:

- **Cartões:** em monitoramento · pausadas · encerradas · disparos no período · cobrado.
- **Linha = assinatura** (em monitoramento primeiro, como hoje): Situação · Alvo (com tipo:
  cliente/participante/grupo) · Conta · O que monitora (fontes ou plano + "renova antes de
  vencer"/"a cada N dias") · Início · Encerramento (aproximado com `≈`, como hoje) · Último
  disparo (data + resultado) · Cobrado.
- **Expandir → disparos daquela assinatura** (`monitoramento_consultas.assinatura_id` →
  `consulta_lote_id`): Quando · Resultado (selos) · Tempo · Custo · Cobrado · link "ver fontes"
  que abre o lote na aba (o link direto por lote já existe e já cai nesta aba).
- **Filtros do disparo** (resultado, código, fonte, período) recortam os disparos: a lista mostra
  só as assinaturas com algum disparo que passe, e a expansão só esses disparos. *(Decisão minha:
  nenhum filtro existente se perde ao sumir a segunda lista.)*
- **Disparo sem assinatura** (lote de monitoramento que não liga a nenhuma assinatura — 1 de 44
  em prod, 21/10) vai numa última linha "Disparos sem assinatura", expansível como as outras.
  *(Decisão minha: sem ela esse lote sumiria da tela.)*

## Aba Processos e OAB monitorados

Hoje: lista de monitoramentos **e** lista "Verificações do monitoramento". Passa a ser **uma**:

- **Cartões:** em monitoramento (com "N processos · N partes · N OAB") · pausados · encerrados ·
  verificações no período (com novidade embaixo) · sem resposta · cobrado líquido (custo embaixo).
- **Linha = monitoramento** (`TrilhaMonitoramentoService::monitoramentos()`, já ordenado):
  Situação · Alvo (CNJ em mono; legenda "Processo · TRF1/PJe", "Parte · TJSP · 1º grau",
  "OAB · DJEN") · Conta · Início · Encerramento ("em andamento", ou "sem saldo · desde" no
  pausado) · Última verificação (data + selo do resultado + "N no período") · Cobrado (com o
  motivo embaixo: "incluso no plano", "por verificação", "mensalidade").
- **Expandir → verificações daquele alvo** (`monitoramento_execucoes` por `tipo` + `alvo_id`),
  as mais recentes primeiro: Quando · Fonte · Resultado (selo) · Tempo · Custo · Cobrado (com
  motivo e estorno). Rodapé "Ver todas as N verificações deste alvo" quando houver mais.
- O resumo de dinheiro que hoje fica no cabeçalho das verificações vai para os cartões.

**Tempo da verificação — dado novo.** `monitoramento_execucoes` não guarda duração. Acrescentar
`duracao_ms` (nullable) e gravar em `RegistroExecucaoMonitoramento` a partir de quem chama
(`VarreduraProcessos::varrerGrupo`, `VigilanciaPartes::executar`, `VarreduraOab::janela`),
medindo da primeira chamada à origem até o resultado. Linhas antigas: "—". *(Decisão minha:
o Felipe pediu tempo de processamento em tudo, e é o único lugar onde ele não existe.)*

**Custo da verificação:** onde o ledger permite ligar a chamada ao alvo sem chute, mostrar; senão
"—". Mesma regra de não inventar do resto da trilha.

## Aba Fora de pedido

Já é uma lista só. Recebe o mesmo tratamento: cartões (chamadas · custo · sem cliente em
vermelho) no lugar da frase do cabeçalho, filtros na faixa, linha de altura fixa.

## Celular

Lista vira cartões (maquete "Aba Pedidos — celular"): linha 1 "#nº · quando · via canal" e a
seta; alvo em destaque; "quem · N fontes"; selos de resultado; embaixo uma grade de 4 números
(Tempo · Custo · Cobrado · Margem). Tocar abre as fontes empilhadas (nome + selo; "tempo ·
etapas"; "custo · cobrado · código"). Abas como estão hoje no celular. Monitorados seguem o mesmo
cartão com Situação · Início · Encerramento · Cobrado na grade.

## Fica com quem constrói

- Corte de "Ver as outras N fontes / verificações" e se o "ver todas" abre inline ou filtra.
- Se a expansão das verificações e dos disparos carrega junto com a página ou sob demanda
  (hoje as fontes dos lotes da página vêm todas de uma vez; manter o padrão se o volume deixar).
- Classes e CSS exatos, desde que respeitem as restrições.
- Ajuste dos testes existentes da trilha (`AdminTrilhaConsultasTest`, `TrilhaAbasTest`,
  `TrilhaMonitoramentoTest`, `TrilhaExecucoesTest`) ao novo HTML.
