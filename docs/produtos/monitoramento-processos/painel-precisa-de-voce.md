---
status: concluido
atualizado: 2026-09-28
owner: Felipe
tags: [produtos, monitoramento-processos, painel-precisa-de-voce]
---

# Painel `/app/processos` — "o que precisa de você"

> **Status:** ✅ entregue em 2026-08-10; acervo alinhado em 2026-08-11 (código + 11 testes). Falta validação manual em produção.
> **Owner:** Felipe
> **Telas:** `/app/processos` (painel) · `/app/processos/acervo` (listagem) · `/app/prazos` (agenda)

## Apresentação atual (2026-09-28)

- [x] 2026-09-28 — Segunda redução: aviso de processos fora do monitoramento em uma linha; partes e compromissos sem acompanhamento saíram do painel, assim como o subtítulo do cabeçalho. “Precisa de você” aparece apenas para prazos, pausas ou movimentações acompanhadas.

- [x] Resumo em uma linha com monitorados, movimentações não vistas e acesso ao acervo.
- [x] Prazos e pausas continuam abertos; movimentações não lidas ficam em seção expansível.
- [x] Carteira usa a densidade compacta compartilhada, sem alterar a apresentação do acervo.
- [x] Gastos, estimativa e saldo ficam em “Custos e saldo”, recolhido inicialmente. Saldo insuficiente mantém aviso visível.
- [x] Removidos textos repetidos e preço genérico por verificação; a cobertura informa o preço por tribunal.

As seções seguintes registram o desenho anterior e suas decisões de domínio; o layout vigente é o descrito acima.

## O problema

A tela renderizada com a massa real (82 processos no acervo, 3 monitorados) tinha **~350px de
conteúdo numa janela de 1400px**. O conteúdo próprio dela era: 4 tiles, a faixa de preço e um botão
para o acervo.

Três defeitos, em ordem de gravidade:

1. **Não mostrava um processo sequer.** A tela chamada "Processos Monitorados" não listava os
   monitorados — o produto pago era invisível na sua própria página.
2. **Repetia o acervo em números.** "82 processos conhecidos, 3 em monitoramento" aparecia no bloco
   Acervo E nos tiles 1 e 4; "R$ 15,00 por processo/mês" aparecia nos tiles 1 e 3.
3. **Calava sobre o que apodrece.** Prazo correndo, movimentação não lida e processo que movimentou
   sem assinatura só existiam na OUTRA tela — inclusive o banner âmbar "3 processos movimentaram e
   você não está acompanhando", que é o gancho comercial do produto e morava no acervo.

O painel era, na prática, um roteador com quatro números.

## A decisão

O painel abre pelo que **exige ação**, na ordem em que a informação apodrece. Não vira acervo: teto
fixo por bloco, sem busca, sem filtro, sem paginação. "Onde está o processo do cliente X" continua
sendo pergunta do acervo.

```
Faixa de resumo (1 linha: monitorados/custo · não vistas · saldo · acervo)

PRECISA DE VOCÊ
  ⛔ pausa do monitoramento          (vermelho — silêncio indistinguível de "nada aconteceu")
  ⏱ prazos em aberto                 (só de processo COBERTO, 1 linha por processo)
  ○ movimentações que você não viu   (só de processo monitorado, com o teor)
  ⚠ movimentou e você não acompanha  (contagem + quebra por PARTE + atalho que pré-marca)
  · nota discreta dos compromissos fora do monitoramento

EM MONITORAMENTO (teto 8)            ← mesmo partial da lista do acervo

faixa de preço + Abrir o acervo (N)
```

### Por que nesta ordem

Prazo é irreversível; movimentação não lida custa o dia de trabalho; a oferta comercial espera. A
faixa de preço **desceu** para o rodapé: no topo ela disputava atenção com prazo correndo, e
desconto nunca foi mais urgente que perder um prazo. Continua antes de qualquer momento de
adicionar processo — desconto que só aparece na fatura não vende nada.

### O que a trava comercial impede aqui

- **Prazo de processo sem assinatura não entra na lista**, só na contagem. A data do prazo é
  exatamente o que a trava esconde (mesma regra de `_linha-processo`, que suprime o badge quando há
  novidade travada). A agenda completa continua mostrando esses itens **com ressalva de cobertura** —
  o painel só não os usa como chamariz de urgência.
- **Teor de movimentação travada nunca vai ao DOM.** A fila de "não vistas" é restrita a processo
  monitorado; o conjunto travado tem bloco próprio, que conta e oferece sem contar o que aconteceu.

### Fontes únicas reusadas (nada de segunda leitura)

| Bloco | Fonte |
|---|---|
| Prazos | `AgendaPrazos::montar()` — a mesma de `/app/prazos` |
| Lista de monitorados | `pagina()` + `_lista-processos` + `_linha-processo` — os mesmos do acervo |
| Oferta / travados | `ProcessosController::somenteTravados()`, extraído do filtro `?filtro=travados` |
| Quebra por parte | `AcervoAgrupado::paginar()` — mesma chave `participante:12`/`cliente:5` |
| Nome da parte | `Processo::nomeDaParte()` (novo) — antes era `instanceof` copiado em cada view |

## O bloco de ação, segunda passada (2026-08-10)

O primeiro corte usou a receita óbvia de "atenção": moldura `#fde68a` + faixa `#fffbeb`. Errado por
três motivos, todos visíveis só no render:

- **A moldura envolvia o card inteiro** — inclusive a oferta comercial e a nota de rodapé, que não
  são alerta. Tudo dentro passava a ler como aviso.
- **`#fffbeb` sobre o cinza da página não lê como urgência**, lê como post-it colado no card.
- **Quatro quentes empilhados** (creme, título `#92400e`, badge `#b91c1c`, botão `#b45309`): nada
  ganha, porque tudo grita.

Agora o sinal é um **filete de 4px na borda esquerda** do card (o recurso que a linha do acervo já
usa) e o interior fica neutro. O quente sobra para o que varia.

### Prazo: a distância substituiu o selo

Cada linha trazia `PRAZO EM CURSO` **e** `Prazo começa a correr` — as duas constantes em 100% das
linhas, ocupando o lugar mais nobre para não distinguir nada. É a mesma regra que matou a faixa de
6 colunas do acervo: **rótulo só se paga quando o valor varia**. Pior, o vermelho repetido treina o
olho a ignorar exatamente o alarme que importa.

No lugar entrou a distância em dias (`começou hoje` · `há 1 dia` · `há 7 dias` · `amanhã` ·
`em 6 dias`), colorida pelo estado, com a data completa em mono ao lado. Num prazo comum de 5 a 15
dias, "há 2 dias" e "há 9 dias" são decisões opostas — e era o único dado da linha que ninguém
mostrava. O texto restante passou a ser só a via da intimação (DJE × decurso no portal), que é o que
explica a data; em audiência, o tipo dela.

`distanciaEmDias()` calcula no controller de propósito: `diffInDays` do Carbon 3 devolve **float com
sinal**, conta fácil de escrever errada e que sumiria dentro de um `@if` da blade.

⚠️ **Achado colateral:** `border-l-[3px]` (classe arbitrária inédita) **não pinta nada** — não sai no
CSS buildado e falha em silêncio. Confirmado com
`grep -F 'border-l-[3px]' public/build/assets/app-*.css`. `border-l-4` existe porque já era usada.

⚠️ **Falso verde:** a asserção `assertSee('Prazo em curso')` continuou passando depois que o selo
saiu — o texto sobrevive no `title=` do badge da linha do acervo, logo abaixo na mesma página. Sonda
de bloco tem de casar com algo exclusivo dele.

### O mesmo tratamento no acervo (2026-08-11)

O painel e `/app/processos/acervo` dividem a linha do processo, então metade do trabalho já valia
para os dois. O resto foi:

- **Banner "movimentaram e você não está acompanhando":** mesma troca de moldura âmbar + fundo creme
  por filete esquerdo com interior branco. A moldura pintava de "aviso" o botão e o texto de preço,
  que são oferta, não alerta.
- **Badge da linha:** `PRAZO DESDE 03/08/2026` → `PRAZO HÁ 8 DIAS` + a data em mono ao lado. Dentro
  do selo, a data dobrava a largura dele e competia com o número CNJ, que é o outro mono da linha.
- **`App\Support\PrazoRelativo` virou a fonte única do vocabulário.** Era o defeito de fundo: a
  linha aparece DENTRO do painel, e cada superfície tinha a própria gramática para o mesmo prazo —
  "há 7 dias" no bloco de cima e "PRAZO DESDE 03/08/2026" no card logo abaixo.

⚠️ **`array_replace`, não `+`:** a união de arrays preserva a chave da ESQUERDA, e `cor` já vinha do
`AgendaPrazos` (âmbar). Com `+`, o vermelho de "em curso" nunca chegaria à tela — e em silêncio.

## Detalhes que só apareceram no render

- **Dois prazos do mesmo processo viravam duas linhas** e o painel repetia o mesmo CNJ em sequência,
  empurrando os outros clientes para fora do teto. A unidade de ação aqui é o **processo** (abrir e
  despachar), não o compromisso — `unique('processo_id')`. Na agenda a unidade continua sendo a data.
- **Formato de data divergente na mesma tela:** o bloco de prazos escrevia `05/08` e o card logo
  abaixo `05/08/2026`. A data é sempre `d/m/Y`, em mono — igual à linha de movimentações, que é lida
  na mesma varredura vertical.
- **"Prazos e audiências" colidia com o item de menu** que leva a `/app/prazos`. Virou "Prazos em
  aberto": este bloco é o recorte da carteira coberta, não a agenda inteira.
- **`Dinheiro::brl()` usa NBSP** entre "R$" e o número. Teste que compara contra `'R$ 120,00'` com
  espaço comum falha por um caractere invisível — asserção passou a chamar o helper.
- **Contar linha por texto não funciona:** "Prazo em curso" também vive em `title=` da linha do
  acervo. O `<li>` do bloco carrega `data-prazo-painel="{id}"` e é por ele que o teste conta.

## Testes

`tests/Feature/Monitoramento/PainelPrecisaDeVoceTest.php` — 11 testes. Cobrem a fronteira comercial
(prazo e teor travados fora), a deduplicação por processo, a quebra por parte, a pausa, os dois
estados vazios e a presença do badge de prazo da listagem dentro do painel.

Dois testes existentes mudaram de contrato:

- `AcervoPorClienteTest` — "o painel não lista processo" virou "o painel mostra a carteira
  MONITORADA, não o acervo" (processo não monitorado continua fora).
- `PrecoMonitoramentoTest` — asserção de dinheiro pelo helper, por causa do NBSP.

## Pendente

- Validação manual em produção com a carteira real.
- Avaliar mover a faixa de resumo para dentro do cabeçalho quando a carteira for grande (hoje ela
  ocupa uma linha inteira para 4 números).
