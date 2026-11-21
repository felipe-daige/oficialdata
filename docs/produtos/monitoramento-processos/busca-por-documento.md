---
status: concluido
atualizado: 2026-10-15
owner: OficialData
tags: [produtos, monitoramento-processos, busca-por-documento]
---

# Busca de processos por CPF/CNPJ

> **Status:** entregue 2026-08-01
> **Tela:** `/app/processos`
> **Spec-mãe:** [`README.md`](README.md)

## Problema

O monitoramento nasceu endereçado por **número CNJ**: o usuário cola o número, a gente confere a
cobertura e liga. Isso serve a quem tem o número na mão — mas o escritório que acabou de fechar com
um cliente não tem 30 números, tem **um CNPJ**. Cadastrar a carteira dele significava colar 30
números à mão, um por vez, cada um num modal.

A ironia é que o motor já fazia o caminho inverso internamente: a `VarreduraProcessos` agrupa por
parte e consulta **por documento** porque uma chamada cobre até 25 processos pelo preço de uma que
cobre 1. O que faltava era expor isso na entrada.

## Interface atual (2026-10-15)

Entrada inline na home com reconhecimento de CPF/CNPJ/CNJ. CPF/CNPJ abre diretamente a revisão
lateral de 580 px, compartilhada com o acervo e ocupando a tela no celular: identificação no
topo, fontes/graus em lista única, seleção e preço efetivo no rodapé fixo. Só o corpo rola.
Os números representam fontes/graus, sem tratá-los como tribunais distintos. O acervo mantém a
busca única anterior para entrada e OAB. Histórico de buscas vem dos lotes reais da conta.
Cadastro e finalidade continuam condicionais; CPF/CNPJ não ativa monitoramento. CNJ usa outro
drawer, com pasta obrigatória, frequência e aceite explícito de busca e monitoramento.

A lista segue a sigla do tribunal em ordem natural e o grau (1º antes do 2º), mantendo cada
tribunal junto. TJs ficam em ordem alfabética, seguidos dos TRFs por região. A ordem usa metadados
da fonte, não a posição no catálogo nem o texto do nome comercial.

O filtro de nome/sigla ignora acentos e caixa; “Somente selecionados” apenas recorta a lista.
Nenhum filtro visual altera seleção, persistência, total ou fontes enviadas. O status informa
selecionados fora do filtro. “Todos os tribunais compatíveis” inclui também os resultados ocultos
pelo filtro. Incompatibilidade CPF/CNPJ continua removendo a fonte da seleção/cobrança.
Ao reabrir, filtros visuais são limpos e exclusões salvas são restauradas.

## O que foi feito

Um segundo caminho para o mesmo destino, na mesma tela:

```
Buscar por CPF/CNPJ  →  consulta paga ao tribunal  →  /app/processos?alvo=cliente:12
                                                       (acervo recortado pela parte)
                                                       ↓
                                            seleção múltipla + "Monitorar selecionados"
```

### A busca NÃO tem endpoint próprio

É uma consulta à la carte comum — `POST /app/consulta/nova/alvo/resolver` seguido de
`POST /app/consulta/nova/fontes/executar`, os mesmos que o painel de consulta usa. A decisão é
deliberada: é chamada paga ao provedor, e um segundo caminho de cobrança seria a pior duplicação
possível do sistema. De quebra, tudo que já existe vem junto — débito de saldo, throttle,
`ConsultaLote`, comprovante, retry, e a persistência no acervo (`ProcessarConsultaJob` já grava em
`processos`/`processo_movimentacoes` quando a fonte é `FonteProcessual`).

Do lado do monitoramento só entraram duas rotas, e nenhuma delas cobra pela consulta:

| Rota | Papel |
|---|---|
| `GET /app/processos/busca/{loteId}` | espera do lote (a tela não tem SSE) + `tem_mais_paginas` |
| `POST /app/processos/monitorar-lote` | liga N processos de uma vez |

### Preço: o produto cobra por PROCESSO, e a busca é caução

O usuário paga **por processo monitorado** (R$ 15/14/13/12 conforme a faixa). A busca não é uma
segunda fonte de receita — é uma chamada paga ao tribunal que precisa ser coberta.

Ela é cobrada na hora e **devolvida ao saldo quando o usuário monitora o primeiro processo daquela
parte** (`AbatimentoBusca`). Quem converte não paga pela descoberta; quem só olha, paga.

> 🔴 **Preço corrigido em 11/11/2026.** O "R$ 1,00 por tribunal/grau" deste texto não valia mais:
> desde 06/10 o tribunal saía a R$ 3,90 no Gratuito (`preco_gratuito_por_categoria.processos`), e
> os 39 tribunais somavam R$ 152,10. A regra nova (preço único, atrás de
> `advocacia.busca_processual.preco_unico`) é R$ 0,25 por tribunal, piso de R$ 1,00 **por busca**
> para quem não assina e **1 busca = 1 da cota**: [preco-unico-busca-processual.md](preco-unico-busca-processual.md).
> O abatimento passa a devolver o total da busca (`precificar`), não a soma dos unitários.

Por que não simplesmente dar a busca de graça:

1. **custo sem teto** — a descoberta custa proporcional ao litígio do alvo, não ao que o usuário
   vai comprar. Um alvo tipo Vivo tem 40 páginas ≈ R$ 10 de custo InfoSimples num clique;
2. **canibalização** — a MESMA chamada é vendida a R$ 1,00 no painel à la carte
   (`tjsp_primeiro_grau`). Porta grátis ao lado da paga esvazia a paga.

E por que o preço aqui é o mesmo do `/app/consultas` (e não um valor próprio, tipo R$ 5): é
a mesma chamada, o mesmo endpoint e a mesma persistência no acervo. Dois preços para o mesmo
produto criariam arbitragem — o usuário busca pela porta barata e volta para `/app/processos` com
os processos já no acervo, e o preço maior só pegaria quem não sabe. Um degrau mais caro só se
justifica comprando algo diferente (ex.: todas as páginas em vez da primeira).

Na interface os dois compromissos ficam separados: "gastei R$ 2" e "assinei R$ 375/mês" são
decisões de ordens de grandeza diferentes para ficarem implícitas na mesma frase.

#### Regras do abatimento

- **uma vez por PARTE**, não por lote. A segunda busca do mesmo CNPJ é atualização, não
  descoberta — abatê-la de novo devolveria dinheiro por uma chamada que custou de verdade, e
  bastaria repetir a busca para zerar a conta;
- **só a fração processual do lote.** Um lote pode misturar certidões e relação de processos;
  devolver o total abateria o que não tem a ver com descobrir processo;
- **nunca acima do compromisso assumido** (`ativados × unitário`). Sem esse teto, uma busca cara
  com uma ativação viraria torneira de saldo;
- **o vínculo vem do banco, não da tela.** `consulta_resultados` carrega o alvo de cada linha;
  aceitar um id de lote vindo do frontend deixaria o usuário apontar para qualquer lote seu;
- a idempotência é a própria transação de crédito (`credit_transactions.source` apontando para a
  parte) — **sem coluna nova**;
- roda dentro de `ativar()`, não do lote: quem clica "Monitorar" numa linha da listagem também
  recebe.

## Decisões que não são óbvias

### O saldo é conferido pelo TOTAL, não por unidade

`ativar()` confere uma unidade por vez. Num lote de 25 isso ligaria 18 e recusaria 7 no meio,
entregando ao usuário uma carteira que ele não escolheu — num produto de prazo, é ele descobrir
depois que metade dos processos não está sendo acompanhada. `ativarVarios()` confere o total antes
de ligar qualquer coisa: ou cabe tudo, ou não começa.

### O unitário cotado é o da faixa RESULTANTE

Quem sobe de 8 para 33 processos entra na faixa de R$ 13. Cotar R$ 15 na barra pediria dinheiro
que a fatura não vai cobrar. `PrecoMonitoramento::unitario($atuais + $novos)` — e o mesmo cálculo
roda no JS só para INFORMAR; quem cobra é o servidor, que devolve o unitário aplicado.

### Falha individual não aborta o lote

Numa relação de 25 processos da mesma parte, um em tribunal descoberto não pode impedir os outros
24. Ele volta em `falhas[]` com o motivo, e a tela mostra quais ficaram de fora — sair da tela
achando que assinou todos seria pior que a falha.

### O recorte por parte viaja na query

`?alvo=participante:12` / `?alvo=cliente:5`, com escopo do dono (alvo de outra conta simplesmente
não filtra, e não vaza o nome). Ele sobrevive à **paginação** e ao **submit do formulário de
filtros** (hidden `alvo`) — perder o recorte na página 2 devolveria o acervo inteiro com cara de
filtrado, e o usuário concluiria que aqueles processos são todos daquela parte.

### Fonte que não atende o tipo de pessoa some da lista

O gate de PF é por fonte (`ADVOCACIA_FONTES_PF_LIBERADAS`) e uma origem pode ser pausada a
qualquer momento. Quando nada atende o documento digitado, a tela diz a verdade
("ainda não buscamos por CPF nesses tribunais") em vez de "escolha ao menos um tribunal" — que
culparia o usuário por um limite nosso.

## Limite conhecido: a página 1

O TJSP devolve **25 processos por página** e cada página adicional é uma chamada cobrada. A busca
traz só a primeira. `statusBusca` expõe `tem_mais_paginas` lendo o resultado já persistido (a
pergunta "veio tudo?" não pode custar dinheiro), e o fluxo de expansão sob demanda já existe em
`ExpansaoPaginasService`.

~~**Pendente:** ligar o aviso de continuação na aterrissagem da busca.~~ **Fechado em 2026-08-01**
por [`acervo-por-cliente.md`](acervo-por-cliente.md): na visão por cliente cada parte com relação
incompleta mostra quantas páginas faltam e oferece a compra pelo fluxo pago de sempre
(`ExpansaoPaginasService`), com o preço exato e o modal de confirmação.

## Revisão do modal — 2026-09-05

Três coisas mudaram; as duas primeiras eram custo real, a terceira era leitura.

- **Marcar/desmarcar todos** (`#check-todas-fontes`, com `indeterminate` na seleção parcial). A
  lista nasce inteira marcada e **hoje tem 17 tribunais**: quem queria um só desmarcava 16 na mão, e
  quem desmarcou demais não tinha volta em um clique. O comando age só sobre as linhas **visíveis**
  — linha escondida é fonte que não atende o tipo de pessoa digitado, e marcá-la faria o rodapé
  cobrar um tribunal que nunca seria consultado.
- **A parte é identificada enquanto se digita** (`#identidade-busca`), como em `/app/consultas`.
  Duas leituras gratuitas, disparadas 350ms depois de o documento fechar 11/14 dígitos:
  `POST /app/consulta/nova/alvo/resolver` **sem `associacao`** é peek (o servidor devolve
  `requer_associacao` e não cria nada — conferido: o CNPJ do smoke não virou participante nem
  cliente), e `POST /app/consulta/nova/alvo/prefill` traz a razão social pela Minha Receita.
  Conserta dois buracos: a busca era chamada **paga** disparada sabendo apenas 14 dígitos (um
  dígito trocado só aparecia na tela de resultado vazia, com o dinheiro gasto), e descobrir que o
  documento não estava cadastrado exigia clicar em "Buscar", tomar o erro e clicar de novo — agora
  o bloco de arquivamento já abre com o nome preenchido. O prefill **nunca sobrescreve** o que o
  usuário digitou, e a descoberta **paga** de CPF não é oferecida aqui: quem quer aquilo passa pelo
  painel de consulta, que cobra explicitamente.
- **A lista virou uma caixa com divisórias** (`.odf-fontes`), com o comando "todos" no topo e as
  fontes num corpo de altura máxima que rola sozinho (`overscroll-behavior: contain`). Em lista
  corrida os 17 tribunais ocupam ~750px, empurram o campo do documento e o rodapé com o custo para
  fora do enquadramento — e o próprio atalho para não percorrer tudo saía de cena junto. A faixa de
  esmaecimento no pé só entra quando a lista **de fato** transborda; em plano com poucas fontes ela
  anunciaria conteúdo que não existe. O marcado se distingue do hover pela barra à esquerda
  (`box-shadow: inset`), não só pelo fundo tingido.

## A seleção de tribunais sobrevive à reabertura — 2026-09-06

**O lote #591 cobrou uma busca em 17 tribunais que o usuário achou que eram 2.** O log guarda a
seleção crua do POST (`fontes_marcadas`), e ela já vinha com os 17: quem mandou tudo foi o
navegador, não o backend.

O que acontecia: `abrirModal()` zerava `fontesTocadas` a cada abertura, e o `atualizar()` seguinte
remarcava a lista inteira (`filtrarPorTipoPessoa`). O argumento era que "o desmarque da busca
anterior não é escolha desta" — mas o efeito medido foi o contrário. Como o SPA refaz o DOM ao
trocar de tela, desmarcar 15 tribunais numa abertura, navegar e voltar significava buscar nos 17,
**sem aviso e cobrando**. A reconstrução da sessão real: a última abertura do modal durou 10s
(23:49:29 → 23:49:39, tempo de digitar o CNPJ, esperar a identificação e escolher onde arquivar) —
não houve desmarque nenhum nela; os desmarques foram nas aberturas de 23:46 e 23:48.

E era invisível porque a lista **rola**: caixa de 272px para 765px de conteúdo, ou seja **3 das 17
linhas na tela** quando o bloco de associação está aberto — e as duas primeiras são justamente TJSP
1º e 2º grau, que estavam marcadas.

Duas correções:

- **A escolha é restaurada a cada abertura**, de `localStorage['processos:busca:tribunais-fora']`.
  🔴 O que se guarda são as **exclusões**, não os marcados: o padrão do produto é o acervo inteiro
  da parte, então tribunal novo no catálogo tem de entrar marcado — com a lista de marcados ele
  ficaria de fora em silêncio por não constar de uma escolha antiga. Só as linhas **visíveis**
  entram no registro (linha escondida foi desmarcada pelo filtro de tipo de pessoa, não pelo
  usuário). Quem nunca desmarcou nada (`null`, não `[]`) continua abrindo com tudo marcado.
- **O botão diz o número**: `Buscar em 17 tribunais · R$ 0,24` no lugar de "Buscar processos", que
  saía idêntico com 2 e com 17. Com a lista rolando e o rodapé abaixo da dobra, o rótulo do botão é
  o último lugar onde o tamanho do que se compra ainda aparece. Sem preço quando o total é R$ 0,00
  (fonte inclusa no plano) — uma coluna de zeros lê como preço faltando.

⚠️ O `beforeEach` do teste liberava `tjsp_primeiro_grau` — a revenda InfoSimples que **saiu da
prateleira** quando o 1º grau do TJSP virou RPA nosso (`tjsp_esaj_primeiro_grau`). Com a chave
morta, o TJSP simplesmente não renderizava e duas asserções do modal batiam num HTML sem ele.
Corrigido junto.

## A parte sai da BASE, não da memória do usuário — 2026-09-16

O passo 1 era um campo cego de 14 dígitos. Mas o caso comum da busca não é um CNPJ solto: é **"os
processos do meu cliente"** — e para endereçá-lo o usuário tinha de sair do modal, abrir
`/app/clientes` e copiar o documento de alguém que já está cadastrado nesta mesma conta.

O campo virou **combobox**: aceita nome OU documento, e lista a base enquanto se digita —
**empresa própria primeiro, depois clientes, depois participantes**. Escolher uma linha escreve o
documento no campo, e daí em diante o fluxo é exatamente o de quem digitou (identificação, ficha
"Na sua base", cobrança). Quem digita um CPF/CNPJ que **não** está cadastrado cai no mesmo bloco de
arquivamento de sempre, finalidade LGPD incluída — a lista só diz isso em uma linha, porque lista
vazia em cima de um fluxo que continua lê como "não achei, desista".

🔴 **A lista vem dos endpoints do painel de consulta** (`GET /app/consulta/nova/clientes` e
`/nova/participantes`), não de rota nova — a mesma razão pela qual a busca paga reusa
`alvo/resolver` + `fontes/executar`: uma segunda listagem de alvos divergiria da primeira no dia em
que uma das duas ganhasse um filtro. O acoplamento é trancado por
`tests/Feature/Monitoramento/BuscaAlvosDaBaseTest.php`, porque um gate novo naquele grupo de rotas
deixaria o seletor vazio **sem erro visível**: a lista simplesmente não abriria, e o usuário
concluiria que a carteira dele sumiu.

### O que a linha mostra, e o que ela não mostra

Duas alturas: **nome** (com realce do trecho digitado) e uma linha de apoio com
`documento · rótulo · vínculo`. O rótulo da empresa própria é **"Sua empresa"**, nunca "Cliente" —
ela É o dono da conta, e chamá-la de cliente faz o usuário procurar quem seria esse cliente
(mesma decisão do seletor de `/app/consultas`).

Fica **de fora** o que o seletor de `/app/consultas` carrega: badge de risco, resumo de movimentação
fiscal, selo de investigação, "tornar cliente". Lá a decisão é *o que consultar*; aqui a parte já
está escolhida e o que se decide é *em qual tribunal* — os badges só disputariam espaço com o nome
nos 300px da coluna.

### Detalhes que já quebraram alguma coisa

- **Documento repetido entre as duas listas vira UMA linha.** O mesmo CNPJ cadastrado como cliente
  *e* como participante são dois cadastros, mas uma parte só — e a busca é endereçada pelo
  documento, então a segunda linha dispararia a consulta paga idêntica. O cliente vence.
- **A máscara só roda quando o campo parece documento.** `aplicarMascara` reformata a partir dos
  dígitos do campo: rodá-la sobre um nome apagaria as letras. Pelo mesmo motivo
  `ligarBackspaceDeMascara` ganhou um gate opcional (`quando`) — sem ele, corrigir uma letra de
  "VIVO SA" comia o caractere anterior e reformatava o resto.
- **Sem `inputmode="numeric"`.** O teclado numérico do celular não tem letras, e procurar por nome
  virou o caminho principal. `font-mono` também saiu do HTML: o JS a liga só quando o conteúdo é
  documento, porque razão social em monoespaçada quebra em três linhas na coluna de 300px.
- **Esc com a lista aberta fecha só a lista.** O listener mora no campo (descendente do modal) e usa
  `stopPropagation`, senão os handlers de `document` — o desta tela e o do `x-modal-painel` —
  fechariam o modal inteiro e jogariam fora o documento já digitado.
- **A primeira página não sobrevive entre aberturas.** A carteira pode ter crescido desde a busca
  anterior; o cache só vale enquanto o modal está aberto.

## Testes

`tests/Feature/Monitoramento/BuscaAlvosDaBaseTest.php` — 5 casos do seletor de alvos: as duas
listas respondem ao usuário do monitoramento, a empresa própria vem marcada no endpoint de clientes
(e ausente no de participantes), o participante traz o vínculo com o cliente, o termo filtra as
duas, alvo de outra conta nunca vaza, e o modal renderiza os dois ids de que o `processos.js`
depende (`input-documento-busca`, `alvos-busca`) — ele desiste em silêncio se faltarem.

`tests/Feature/Monitoramento/BuscaPorDocumentoTest.php` — 24 casos (2026-09-05: + comando de
marcar/desmarcar todos, + ficha de identificação da parte). Os 19 originais: saldo total, faixa resultante,
já monitorado, falha parcial, escopo do dono nos vínculos e no filtro, sobrevivência do recorte à
paginação e ao Filtrar, oferta na tela, escopo do status, e as seis regras do abatimento (uma vez
por parte, sem busca não abate, só a fração processual, teto do compromisso, busca de outra parte,
processo avulso).

Verificação de interface: screenshots (listagem recortada, barra de lote com 2 selecionados, modal
de busca) e harness dirigido por eventos cobrindo os 6 estados do modal e a máscara CNJ.

Log 15/10/2026 — Redesign de entrada/revisão e resultados parciais entregue; seleção e preço preservados, validação e ressalvas no [README](README.md#redesign-da-busca--entregue-em-15102026).
