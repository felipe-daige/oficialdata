---
status: concluido
atualizado: 2026-10-24
owner: Felipe
tags: [produtos, monitoramento-processos, cnj, lote, gaveta, drawer]
---

# Colar vários números CNJ — conferência ao vivo no drawer

> Pedido do Felipe em 2026-10-24: "como melhorar o Colar vários processos". Três caminhos em
> mockup (drawer com conferência ao vivo, tela larga em duas colunas, três passos) e seis detalhes;
> escolhida a **opção A** com os detalhes **1, 2, 3 e 5**.
> Mockups (canvas privado do Felipe): https://claude.ai/artifact/CmY7pokeTk8Pza8g5AcVRd —
> quadros "0 · Hoje", "A · Drawer com conferência ao vivo", "A · celular" e "Detalhes".
> Spec-mãe (contrato, dinheiro, gaveta): [colar-varios-cnj.md](colar-varios-cnj.md). Depois de
> confirmar: [colar-varios-cnj-acompanhamento.md](colar-varios-cnj-acompanhamento.md).

## Por quê

O drawer funcionava, mas fazia o advogado trabalhar pela tela:

- conferir era um clique a mais, e qualquer letra mudada apagava o resultado;
- o resultado ficava abaixo de gaveta, cliente e frequência ("Role para revisar");
- quatro caixas `<details>` iguais em texto corrido; "Já no acervo" misturava o que só entra na
  gaveta (R$ 0) com o que religa e cobra;
- o número com erro só aparecia no fim e não se corrigia ali; repetidos sumiam calados;
- o total vinha sem a conta, o botão principal quebrava em duas linhas, e sem saldo ele só ficava
  cinza;
- digitar o nome de uma gaveta existente juntava as listas sem avisar;
- fechar o drawer ou ir recarregar o saldo perdia a lista colada.

## Decisões

| Decisão | Origem |
|---|---|
| Opção A: o drawer fica, a conferência roda sozinha e cada número ganha uma etiqueta | Felipe |
| Detalhe 1: corrigir ou tirar o número com erro na própria linha | Felipe |
| Detalhe 2: saldo curto diz quanto falta; a lista fica guardada enquanto recarrega | Felipe |
| Detalhe 3: gaveta como busca entre as existentes, dizendo se é nova ou se junta | Felipe |
| Detalhe 5: fechar sem querer não perde a lista (rascunho no navegador) | Felipe |
| "Escolher quais buscar agora" (no saldo curto) **não entra**: a regra "nunca ligar pela metade" da spec-mãe segue | Quem desenhou, conservador |
| Arrastar planilha (4) e avisar quando terminar (6) ficam no backlog | Felipe escolheu 1, 2, 3 e 5 |
| A recarga mínima é R$ 100: o aviso mostra "Faltam R$ X" e o mínimo, não "Recarregar R$ X" | Medido em 24/10/2026 (`PricingCatalogService::getMinimumDeposit`) |

## Comportamento

### Conferir sozinho

- **Colar** (`inputType = insertFromPaste`) confere na hora. **Digitar** confere depois de uma pausa
  (~1 s). Só o vazio não vai ao servidor.
- Resposta de um texto que já mudou é descartada (geração), como antes. O campo **não trava**
  durante a conferência — travar interrompia quem digita.
- Mudar a frequência reconfere (a estimativa mensal depende dela). Mudar o cliente não muda o preço:
  só atualiza o que vai na confirmação.
- Falha de rede ou 422 mostra o aviso e o botão "Conferir de novo".

### Lista com etiquetas

- O campo tem duas faces: o **texto** (para colar e editar) e a **lista conferida**. Colar mostra a
  lista na hora; digitar mostra a lista quando o campo perde o foco (não troca a face no meio da
  digitação). "Editar a lista" volta ao texto.
- O JS repete o fatiamento do `NumeroCnj::extrairTodos` só para casar cada pedaço do texto com o
  item do servidor; **quem decide é o servidor**. Pedaço que o servidor ignorou (CPF, CNPJ,
  telefone) não vira linha; item do servidor que nenhum pedaço casou entra no fim (nada some).
- Toda linha mostra o **tribunal em coluna própria** (com erro, "—": o número não diz o tribunal) e,
  acima da barra, o **resumo por tribunal** ("Tribunais: TJBA 7 · TRF1 4 · TJPR 1 · fora"), sem
  repetidos nem números com erro.
- Etiquetas em português de cliente (retorno do Felipe em 24/10/2026: "religa" não se entendia e os
  tribunais não apareciam numa lista de 12 do TRF1/TRF4/TJBA): `Novo · vamos buscar`, `Volta a ser
  monitorado` (já está no acervo com o monitoramento desligado), `Já monitorado · sem custo`, `Fora da
  cobertura` + motivo, `Número com erro`, `Repetido do #N`. Curtas para caber numa linha; o valor fica
  no rodapé. No celular, a versão curta (`Novo`, `Volta a monitorar`, `Já monitorado`, `Fora`, `Erro`).
- **Logos dos tribunais** (pedido do Felipe, 24/10/2026): placa da marca ao lado da sigla em cada linha
  e em cada item do resumo por tribunal; também nos cartões do mapa e nas linhas da tela de
  acompanhamento. Arquivos locais de `config/orgaos.php` (os mesmos do catálogo e da vigilância), pela
  regra única `App\Support\LogoTribunal` (o `<x-logo-tribunal>` passou a usá-la): `orgaos.tribunais`
  vence `orgaos.marcas`; TRT sem marca própria usa o símbolo da Justiça do Trabalho; TRF1–4, o da
  Justiça Federal. Os 58 tribunais do mapa CNJ têm logo. Decorativa (`alt=""`): a sigla vem escrita ao
  lado. Placa com o fundo da marca e `data-logo-tribunal` (relevo no tema escuro, `dark-theme.css`).
- O servidor diz em `le_agora` quem é lido na confirmação (novo e religado sem histórico). Quando
  ninguém é lido agora (todos já no acervo com histórico), o botão diz "Voltar a monitorar N
  processos" — nunca "Buscar" — e o aviso de demora some.
- O que precisa de atenção (erro, fora da cobertura) sobe para o topo; o resto segue a ordem colada.
- Barra proporcional + filtros com contagem: Entram · No acervo · Fora da cobertura · Com erro ·
  Repetidos.

### Corrigir na linha (detalhe 1)

- "Corrigir" troca o número por um campo; "Conferir" substitui aquele pedaço no texto e reconfere.
  "Tirar" apaga o pedaço (a linha inteira, se ela só tinha ele).
- **Não sugerimos o número certo:** o erro pode estar em qualquer dígito, e um palpite com DV válido
  monitoraria o processo de outra pessoa — e cobraria por ele.

### Opções recolhidas

- Gaveta, cliente e frequência viram uma linha-resumo com "Alterar"; os campos são os mesmos (ids
  inalterados).

### Gaveta nova ou existente (detalhe 3)

- O campo da gaveta é uma busca (combobox ARIA) entre as gavetas da conta, com a contagem de
  processos. Embaixo, a verdade sobre o nome digitado: "Gaveta nova" ou "Já existe, com N processos:
  os da lista entram junto". O casamento é **exato** (aparado), o mesmo do `ProcessoGaveta::paraNome`.
- As gavetas chegam pela view (`gavetasLote`, escopadas pelo dono), em painel, acervo, busca e tela
  da colagem.

### Rodapé e saldo (detalhe 2)

- "N processos (X novos + Y religados)" à esquerda, "R$ T agora" à direita; embaixo, a estimativa
  mensal e quantos já monitorados entram sem custo. Um botão só, em uma linha: "Buscar e monitorar N
  processos" com o valor numa etiqueta. Antes de conferir ele aparece desabilitado.
- Embaixo do botão: "Leva de 10 a 30 min e segue sozinha. Você acompanha numa tela própria."
- Saldo da conta curto: "Faltam R$ X", "Total R$ T · saldo R$ S", a recarga mínima quando X for menor
  que ela e, **só para o dono**, "Recarregar saldo" + "A lista fica guardada". Cota do membro: a
  mensagem de hoje, sem link. O servidor devolve `saldo_falta`, `saldo_atual` e `recarga_minima`
  apenas quando o motivo é o saldo da conta.

### Rascunho (detalhe 5)

- Texto, gaveta, cliente e frequência ficam no `localStorage` do navegador, por conta e por pessoa
  (`data-rascunho-chave`), enquanto há texto. Abrir o drawer vazio com rascunho mostra "Você tem uma
  lista não confirmada · N números · colada <quando>" com Continuar e Descartar. Confirmar com
  sucesso apaga o rascunho. Rascunho com mais de 7 dias é descartado. Toda leitura e escrita em
  `try/catch`: sem storage, o drawer funciona sem rascunho.

## Restrições

- Conferir e confirmar **não mudam de contrato** (só ganham os três campos de saldo). Cobrança,
  estorno, jobs e a tela de acompanhamento ficam como estão.
- Texto do usuário e do servidor entram por `textContent`, nunca `innerHTML`.
- Cores por token `--ui-*` (claro e escuro), Inter, piso de 14 px, alvo de toque ≥ 44 px.
- Listeners em `window._cleanupFunctions`; o script continua abrindo por delegação.
- Validar claro e escuro, 1440 e 390 px, antes de concluir.

## Fora do escopo

- Escolher só parte da lista quando o saldo não cobre.
- Arrastar planilha ou PDF (fase 2 da spec-mãe) e avisar quando a busca termina (backlog).
- Tela larga (B) e passo a passo (C).

## Como ficou (24/10/2026)

- **Front:** `public/js/processos-lote-cnj.js` reescrito sobre o mesmo contrato (ids, delegação,
  `window.LoteCnj.abrir/contar`, navegação para `acompanhamento_url`). Novos `fatiar` e `montarLinhas`
  (expostos em `window.LoteCnj` para teste). Abrir já com texto (colagem no campo de busca) confere
  sozinho. Colar com a lista à mostra acrescenta ao texto.
- **Markup:** `resources/views/autenticado/processos/_modal-lote-cnj.blade.php` — `#lote-cnj-linhas`
  (lista), `#lote-cnj-editar`, `#lote-cnj-rascunho*`, `#lote-cnj-opcoes-resumo` + `#lote-cnj-alterar`,
  combobox `#lote-cnj-gaveta` / `#lote-cnj-gavetas` / `#lote-cnj-gaveta-dica`, `#lote-cnj-prazo` e
  `#lote-cnj-dados` (`data-gavetas`, `data-rascunho-chave` = `dono:ator`). "Conferir lista" virou
  "Conferir de novo", visível só depois de uma falha. Estilos no próprio partial, só tokens.
- **Servidor:** `LoteColadoCnj::conferir()` devolve `saldo_falta`, `saldo_atual` e `recarga_minima`
  quando o motivo é o saldo da conta, e `le_agora` em cada item. `ProcessoGaveta::paraDrawer()` alimenta `gavetasLote` em
  `ProcessosController::dadosComuns()` (painel, acervo, busca) e em `ProcessoColagensController::show()`.
- **Testes:** `LoteColadoCnjTest` (+1, saldo curto), `GavetaAcervoTest` (+1, gavetas no drawer em três
  telas, sem as de outra conta), `tests/Frontend/processos-lote-cnj.test.mjs` (27: colar × digitar,
  faces, repetidos, CPF ignorado, corrigir/tirar, frequência × cliente, rascunho com e sem storage,
  gaveta exata) e `colar-varios-cnj-visual.test.mjs` refeito para o fluxo novo (colar, filtro "Com
  erro", correção, foco/hover, gaveta nova × existente, rascunho, saldo curto). Visual claro/escuro,
  1440 e 390 px, sem overflow: `assets-privados/colar-varios-cnj-conferencia-20261024/`.
- **Ajustes da validação visual:** só o número em fonte mono (o resto em Inter); "Corrigir/Tirar"
  agrupados à direita; a gaveta ocupa mais espaço no resumo; no celular o botão principal perde a
  etiqueta de preço (o valor está logo acima) para caber numa linha.
- **Não provado:** uma colagem real de usuário em produção; contraste numérico (WCAG) não medido,
  conferido a olho nos dois temas.

Log 24/10/2026 — Opção A + detalhes 1, 2, 3 e 5 entregues; sem chamada paga.
Log 24/10/2026 — Logos dos tribunais no drawer e no acompanhamento (`LogoTribunal`, `data-logos`, retrato com `logos`); +5 PHP unit, +1 PHP feature, +1 node.
Log 24/10/2026 — Tribunal em toda linha + resumo por tribunal; "religa" virou "Volta a ser monitorado"; `le_agora` evita prometer busca a quem só volta a ser monitorado (29 testes node, +1 PHP).
