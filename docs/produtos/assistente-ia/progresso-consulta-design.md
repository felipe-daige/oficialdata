---
status: concluido
atualizado: 2026-11-20
owner: OficialData
tags: [produtos, assistente, consulta, progresso]
---

# Clara — progresso da consulta dentro do chat

Desenho aprovado pelo Felipe em 20/11/2026 (ideia A do canvas "Clara — progresso da consulta no chat").

## Por quê

Depois de "Confirmar e consultar", o cartão do chat mostrava só `Consulta #N · Consultando as fontes…`
e um link. Quem consulta não via nada andar e não sabia se a consulta tinha travado. O pedido: uma
linha do tempo, ou algo que mostre o status, "bom e bonito".

## Objetivos

- **Linha do tempo por fonte** no próprio cartão:
  - status de cada fonte: na fila, consultando, concluída, não concluída, aguardando emissão;
  - barra de progresso e tempo decorrido;
  - aviso de origem lenta.
- **Na conclusão, no mesmo cartão:**
  - veredito de cada fonte (a mesma leitura do e-mail de conclusão);
  - "Baixar PDF" quando há documento arquivado;
  - "Ver resultado completo".
- **Conversa reaberta** remonta o cartão no estado atual e volta a acompanhar se a consulta ainda roda.

## Fora do escopo

- **Sem SSE novo.** O polling que o cartão já faz basta (4 s, depois 15 s).
- **Sem turno da Clara comentando o resultado:** seria uma chamada paga ao modelo, e o cartão já diz o veredito.
- **Sem miniatura da tela do lote nem iframe:** pesa, aperta no celular e duplica a tela.

## O que seria fracasso

- **Dar fonte por concluída pela POSIÇÃO.** A lista do job não é `fontes_selecionadas`, porque o cadastro entra na frente em PJ e a ordem segue a etapa. O estado vem do que foi gravado, por chave.
- **Prometer "sem cobrança" numa fonte que falhou.** Há falha cobrável (606/607); o texto é só "não concluída".
- **Linkar a URL da origem.** Ela expira. Só o comprovante ARQUIVADO vira link.

## Abordagens consideradas

| | Ideia | Por que não / por que sim |
|---|---|---|
| **A** | Linha do tempo por fonte (**escolhida**) | Mostra o que importa (qual fonte, em que pé, o veredito) sem sair do chat |
| B | Barra compacta com chips | Cabe pouco: o aviso de origem lenta e o veredito não têm onde morar |
| C | Miniatura da tela do lote | Pesada, apertada no celular, duplica a tela |
| D | Feed de eventos + Clara comenta | O comentário custa um turno pago; o feed vira ruído em consulta de 1 fonte |

## Desenho

- **Dado por fonte: `RedeOficialPresenter`** (o mesmo retrato da "rede oficial" da tela do lote, só leitura, nenhuma origem tocada).
  - Ele já dá `estado`, `desfecho`, `label`, `em`, `aviso` e `ressalva`.
  - Ganha dois campos aditivos:
    - `veredito`: o status cru do bloco;
    - `documento`: a chave do bloco com comprovante arquivado.
  - A tela do lote ignora os dois.
- **`CestaConsulta::situacao()`** passa a devolver:
  - os horários `iniciado_em`, `encerrado_em` e `agora`;
  - o alvo;
  - `fontes[]`, com a leitura de `VereditoFonte::linha`, o selo de `VereditoFonte::badge` (`null` nas fontes sem veredito) e a `pdf_url` da rota `app.consulta.comprovante`.
  - Os campos de hoje continuam.
- **No `assistente.js`, o `lotePintado`:**
  - desenha a linha do tempo;
  - busca a situação logo após confirmar e repete enquanto `em_andamento`;
  - faz o relógio andar por segundo entre uma busca e outra;
  - troca o título do cartão para "Consulta #N em andamento" e depois "concluída".
  - Os timers entram na limpeza do SPA.
- **Selo do veredito:** cor por `background-color` inline (regra do DS).
- **CSS** em `public/css/assistente.css`, com as variáveis do tema, para o claro e o escuro.
