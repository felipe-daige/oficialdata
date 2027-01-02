---
status: em-andamento
atualizado: 2026-12-30
owner: OficialData
tags: [plataforma, design-system]
---

## Janelas e confirmação do sistema

- [x] 28/12/2026 | Uma medida por tipo de janela em todas as telas, variando só pelo aparelho.

| Janela | Medida |
|---|---|
| Pequena: aviso, confirmação, formulário curto | 480 px. `<x-modal>`, `<x-modal-painel>` (padrão) e `.mc-caixa--centro` |
| Média: formulário, cobertura, escolha | 720 px. `<x-modal-painel tamanho="media">` |
| Grande: tabela, documento, comparação | 1200 px. `<x-modal-painel tamanho="grande">` |
| Gaveta lateral | 560 px no Estúdio, no Admin e em Processos. A `.larga` do Admin segue em 760 px |

No celular o `x-modal-painel` é folha na largura toda. O componente só aceita os três tamanhos: não há largura livre.

**Confirmação:** `public/js/confirmar.js` no lugar do `confirm()` do navegador. Em script, `await confirmarAcao("Pergunta? Consequência.", "Nome da Ação")`. Na tela, `data-confirmar="Pergunta? Consequência."` no formulário ou no botão, com `data-confirmar-acao` quando o texto do botão não basta e `{campo}` para mostrar o valor preenchido. O botão repete a ação e fica vermelho quando ela apaga ou encerra algo; nesse caso o foco começa em Cancelar. `tests/Frontend/confirmar.test.mjs` recusa `confirm()` novo.

## Padrão do Sistema no Estúdio

- [x] 28/12/2026 | Filtros de largura e tema nos testes de navegador do Estúdio.

Para rodar só o Quadro de 390 px no escuro, use `ESTUDIO_LARGURA=390 ESTUDIO_TEMA=escuro node tests/Browser/estudio-quadro.mjs`. As duas variáveis são opcionais e aceitam listas, como `390,1440` e `claro,escuro`. Também valem `light` e `dark`. Sem filtros, os testes seguem a ordem original. Cenários fixos e sequências que dependem da troca de tema rodam por inteiro. O teste avisa quando ignora um filtro sem laço aplicável e falha com os valores disponíveis quando o filtro elimina todos os cenários do laço em todo o arquivo.

- [x] 27/12/2026 | Componentes em `public/css/estudio-base.css`. Amostra local interativa da folha e prova dos dois temas em `tests/Browser/estudio-padrao.mjs`.
- [x] 28/12/2026 | Filtros de Monitoramento, Documentos, Relatórios e Quadro do Caso e abas de Movimentações e do detalhe do processo usam `.odPilulas` e `.odAbas`. O efeito do mouse mora só no padrão.
- [x] 28/12/2026 | Campo, cor e efeito únicos em todo o Estúdio. As sete paletas locais (Pessoas, Consultas, Ficha, Processos, Quadro e gavetas de alvo) foram apagadas e tudo herda `estudio-base.css`; o escuro é grafite em todas as telas.
- [x] 30/12/2026 | Ícone de Consultar: `consultar` (lupa sobre a base) no botão com a fonte já definida, da linha ao rodapé do pedido (`rodapePedidoEstudio`). `busca` (lupa simples) no menu e em toda referência a Consultas, como Nova Consulta e Ver Consultas. `buscaMais` saiu.
- [x] 30/12/2026 | Selo em lista fica no meio da coluna, em tela e em PDF, com o título da coluna também no meio. Tabela usa `text-center` no `th` e no `td`. Linha do Admin usa `.adm-selo` (coluna de largura fixa). Linha do Estúdio usa grade com coluna fixa e `justify-self: center`. Etiqueta colada ao nome (Grupo, Trial, Dono) faz parte do nome e não vira coluna.
- [x] 30/12/2026 | O selo do cabeçalho e as linhas internas de toda gaveta usam `categoriasEstudio.icone`. `EstudioGaveta.abrir({ selo })` recebe o nome da categoria (nomes antigos valem por apelido) ou um nó pronto (avatar, logo de órgão). No Blade, `data-relevo="nome"`. Traço fino fica só em ação (setas, fechar, menu) e em aviso com cor de severidade.
- [x] 28/12/2026 | Ícone de categoria: `categoriasEstudio.icone(chave)` (`.odCategoria`, 40 px, "Pingo em 3D") é o único pacote. Menu de três pontos: `acoesEstudio.montar(nome, itens)` (`.odAcoes`), que já fecha sozinho, lista ao lado do botão no computador e folha no celular.

| Uso | Contrato |
|---|---|
| Ações | `.odBotao` secundário, `.principal` para a ação principal, `.perigo` para remoção confirmada, `.icone` com nome acessível e `.odLink` com seta. Preço em `.odBotaoPreco` após o texto. Altura mínima 44 px, 48 px até 720 px, raio 12 px, borda 1,5 px. |
| Troca de vista | `nav.odAbas > a.odAba` com ícone e `aria-current="page"` na atual. Traço de 3 px. Em um tablist use `aria-selected`; em botões que trocam a vista, `aria-pressed`. Ao passar o mouse, texto e ícone azuis e traço cinza. No celular, ícones à esquerda e rolagem horizontal. A Ficha usa `.odAbas.colunas` com colunas iguais, ícones acima e contador no canto. |
| Filtro ou valor | `.odPilulas > button.odPilula`, seleção por `aria-pressed`, com `.odPilulasRotulo` para Mostrar. Ícone para tipos e número em texto simples. Em links, `aria-current="true"`. No celular quebram linha, sem filtro escondido. Ao passar o mouse, fundo cinza; a escolhida não muda. |
| Escolha e entrada | `.odOpcao` com role radio em radiogroup e `button.odChave` com role switch usam `aria-checked`. `.odCampo` aceita `aria-invalid`. O controlador da tela atualiza os atributos e trata o teclado. |
| Marcar | O círculo `.odMarca` é o único seletor do Estúdio, em checkbox, radio e dentro de botão com `aria-pressed`; o `.odOpcao` já traz o dele. Gira ao marcar e mostra traço no checkbox parcial. A tela só escolhe o tamanho, em `--marca`: 32 a 34 px em lista de consultas, 24 a 26 px no resto. Lista que se redesenha no clique chama `movimentoEstudio.girar(marca)`. Liga e desliga que vale na hora usa `.odChave`. |
| Movimento | `movimentoEstudio` (`estudio-identidade.js`) tem um movimento de cada, e nenhuma tela escreve o seu: `voar(origem, destino, quantos)` leva a logo ou o avatar da linha até o botão que soma, e pingos da marca quando são vários; `onda(marcas)` gira as bolas uma depois da outra ao marcar várias; `correr(caixa, chave)` corre o preço do valor anterior ao novo; `carimbar(el, motivo)` bate o motivo no `.odCarimbo` do pedido; `guardar(fotos, destino)` põe na pasta e `reacomodar(medir)` sobe quem ficou; `acender(el)` acende o radar do que passou a ser acompanhado. O estado muda antes do desenho, e com menos movimento pedido no aparelho nada roda. |
| Campo | Regra única em `estudio-identidade.css`, a folha que também chega ao Shadow DOM de Consultas. Vale para todo `input`, `select` e `textarea` sem classe nenhuma: 44 px (48 no celular), raio 12, borda 1,5 px em `--campo-borda`, letra 16, seta própria no `select`. Com ícone, envolva em `.lookup`, `.field` ou `.qbox`. Não redefina campo na tela. Só o campo grande, ação principal da tela, usa `.campoGrande` e estilo próprio. |
| Encaixe de canto | Botão ou ícone encostado no canto de uma caixa arredondada acompanha a curva: raio de dentro = raio de fora menos a folga, com a mesma folga em cima, embaixo e no lado. Caixa de raio 16 usa folga 4 e botão de raio 12 (campo grande, aviso da tela, faixa dos Casos). Com folga de 10 px ou mais as curvas não se comparam e valem os raios padrão. |
| Efeito do mouse | Fundo `--icone-fundo` e borda `--line`; a cor do texto não muda. Botão principal vai a `--acao-hover`, link recebe sublinhado, campo só troca a borda. Azul suave é do item escolhido, que não muda com o mouse. |
| Foco e toque | Contorno `2px solid var(--blue)`; no campo, borda azul com halo `--pale`. Ao apertar, botão recua para 97%. |
| Destaque de linha | Ao passar o mouse, a linha inteira recebe `--icone-fundo`, com o botão ou atalho vizinho dentro. Declare o `:hover` na linha e deixe o link principal transparente, porque o `a:hover` e o `button:hover` de `estudio-base.css` pintariam só um pedaço. A ação vizinha mantém um realce próprio. Azul suave fica para o item escolhido. |
| Estado e origem | `.odChip` com `ok`, `atencao`, `erro` ou `neutro`. `.odContador` indica novidade. Use `.odLogo` com `--logo` (32 px por padrão) para a marca oficial em branco nos dois temas. Reaproveite a marca da fonte em `orgaos.por_fonte`, com miniatura quando disponível. |
| Celular | `.odBarraCelular` fixa com a ação principal e Mais Ações. Reserve espaço ao fim do conteúdo. Mais Ações é sempre `acoesEstudio.montar(nome, itens)`: caixa no computador, folha no celular. Escape, toque fora, o X ou arraste de 48 px para baixo pelo título fecham a folha. Dentro da gaveta a caixa abre para cima e o Escape fecha só o menu. Entrada em `--mov-medio` (caixa) e `--mov-lento` (folha), saída em `--mov-saida`. |
| Letras | Archivo. Tela `--studio-title` 28/22, `--od-numero` 32/28, `--od-bloco` 18, `--od-dado` e `--od-texto` 16, `--od-apoio` 14 px. Pesos 400, 600 e 700, com 500 na aba e pílula em repouso e 600 nas escolhidas. |
| Movimento | `--mov-rapido` 120 ms para toque, `--mov-medio` 200 ms para seleção, `--mov-lento` 280 ms para entrada, `--mov-saida` 180 ms e `--mov-curva`. Durações zeradas com movimento reduzido. |

- [x] 27/12/2026 | Início, Casos, Resumo, Consultas, Processos, gavetas e Admin novo adotam a família od nos controles de ação e seleção.
- [x] 28/12/2026 | Topo dos painéis no celular: o principal com `.principalEmbaixo` (Monitoramento e Planos) desce para a barra fixa de baixo, a busca sai do topo, o título fica inteiro e o painel reserva o espaço do botão no fim. O esqueleto repete as medidas da tela pronta: título do serviço de Consultas com 16 px e o círculo de concluir do Início com as classes do botão real (`odBotao icone`).

### Acesso a consultas restritas

`acessoRestrito(oferta)` no Estúdio e `<x-acesso-restrito>` no Blade recebem o estado e o link de `FonteSensivel`. O selo neutro leva cadeado e a ação secundária **Pedir Acesso** leva o WhatsApp, em verde suave e com o ícone de linha fina (`window.iconeWhatsapp`, 24 px). A ação abre em outra aba, tem nome acessível com o nome da consulta e área de toque de 44 px, ou 48 px no celular. A oferta aparece na mesma lista com um contêiner de leitura, com o link de acesso no lugar do preço.

No Início e nos cartões de Relatórios, a consulta fechada continua clicável. O toque abre `conhecerConsulta(chave, oferta)` (`estudio-navegacao.js`): o que a consulta entrega e, no rodapé, **Pedir Acesso**.

### Avisos, listas vazias e valores

- [x] 28/12/2026 | `avisoEstudio` informa conclusão, falha ou andamento. O aviso fica no rodapé no computador e abaixo do topo no celular. Conclusão expira em cinco segundos, ou sete com Desfazer. Falha usa `role="alert"` e oferece Fechar. Andamento permanece até a resposta.
- [x] 28/12/2026 | `vazioEstudio` e `<od-vazio>` usam o mesmo conteúdo e a classe `.odVazio`. Filtro sem resultados oferece Limpar Filtros. Falha oferece Tentar de Novo com a mesma busca. O ícone vem de `categoriasEstudio`.
- [x] 28/12/2026 | `moedaEstudio.formatarReais` e `moedaEstudio.formatarCentavos` usam a mesma formatação. O espaço após R$ não permite quebra. Preço zero é Grátis, e saldo ou gasto zero continua em moeda. Preço mínimo usa A Partir de e mensalidade usa por Mês.
- [x] 29/12/2026 | `identidadeEstudio.iniciais` dá o primeiro e o último nome da pessoa e as duas primeiras palavras da empresa. `identidadeEstudio.letras` monta o avatar com elas, ou com o ícone quando falta o nome.
- [x] 29/12/2026 | `.odAvatar` é o único avatar: redondo na pessoa, canto arredondado na empresa. Três tamanhos: 24 px (`mini`), 40 px e 64 px (`grande`). A tela decide só a posição.
- [x] 29/12/2026 | `dataEstudio.quando` escreve data de lista (Hoje, Ontem, 26/12 às 14:30). `dataEstudio.dia` escreve data de documento e prova (26/12/2026). As duas usam o fuso de São Paulo.
- [x] 29/12/2026 | Botão leva maiúscula em cada palavra principal: Tentar de Novo, Limpar Filtros, Novo Compromisso. Lista vazia dentro de cartão usa `vazioEstudio` sem frase, que fica curta.
- [x] 30/12/2026 | Lista de fichas: `fichasEstudio` (`estudio-fichas.js`) guarda a lista de Pessoas e Empresas, a busca, a gaveta de escolher e quem está sem CPF. A marcação é `<x-estudio.fichas />` e a folha é `estudio-catalogo.css`, dentro de um Shadow DOM. Consultas e Relatórios usam a mesma peça; cada tela só diz a linha de apoio da ficha (`apoio`) e o que fazer quando a escolha muda (`aoMudar`). Tela nova que escolhe fichas usa esta, não faz outra.
- [x] 29/12/2026 | Selo único de resultado: `SeloResultado` (PHP) decide estado, número, palavra e ícone. `seloResultado` (JS) e `<x-estudio.selo>` (Blade) desenham `.odSelo`. Verde nada consta, azul achou, âmbar pede atenção, cinza sem resposta, girando consultando, tracejado falta consultar. Vermelho (`rs`) só no Admin, para falha, e em Restrição Encontrada, nos Relatórios.
- [x] 01/01/2027 | A mesma resposta tem sempre a mesma palavra, cor e ícone. `seloResultado` decide pela palavra, mesmo que a tela peça outra cor: Negativa vira **Nada Consta** verde, Positiva é âmbar, Sem Resposta é cinza. Certidão vencida continua verde: o prazo fica no texto ao lado. Nenhuma tela muda tamanho, ícone ou borda do selo; a lista dá a coluna fixa (`.fqSelo` na ficha) e ele fica no centro.
- [x] 01/01/2027 | Estado de uma consulta é selo (`seloResultado`). Resumo de várias é texto, com sinal antes quando tem cor: a cor nunca diz o estado sozinha.
- [x] 01/01/2027 | Linha selecionável não muda de tamanho ao marcar: nada some, entra ou troca de fonte. O apoio tem uma linha só, e a lista longa vira "Nascimento, Mãe e Mais 5".
- [x] 01/01/2027 | Um seletor só: o círculo que gira da gaveta chegou a Consultas, Fichas, Relatórios, Monitoramento, Processos, Pastas, Cálculos, Acervo, Dossiê e Adicionar Alvo. Os quadrados saíram. Prova em `tests/Browser/estudio-padrao.mjs`.
- [x] 01/01/2027 | Seis movimentos com uma peça só (`movimentoEstudio`), em Consultas, Fichas, gavetas, Relatórios, Acompanhamento, Alertas e Processos. Saíram os controles próprios de Relatórios (chave e motivos), Como Foi o Contato, Situação do Caso, Períodos do Imóvel, Frequência, Completar Ficha, Comprovantes, filtro de sanções e troca de pessoa: todos usam `.odPilula`, `.odOpcao`, `.odChave`, `.odAba` ou `.odMarca`. `estudio-padrao.mjs` recusa botão de escolha fora dessas peças.
- [x] 01/01/2027 | Selo **Pausada**: a consulta que não dá para pedir agora tem um selo só, `seloPausada()` (`estudio-identidade.js`), âmbar com o ícone de pausa. `fontePausada(estado)` responde por `indisponivel` e `manutencao`. Nenhuma tela escreve Indisponível ou Em Manutenção no lugar do preço. Indisponível fica só para o resultado de uma consulta que a origem não respondeu.
- [x] 01/01/2027 | O cliente não vê o nome de quem nos fornece o dado: a consulta se chama pelo que entrega (Renda Presumida, Endereços e Telefones).
- [x] 29/12/2026 | Ícones: `iconeEstudio(nome)` (`estudio-navegacao.js`) é a lista única, com apelidos para os nomes do servidor. Tela não traz desenho próprio.
- [x] 01/01/2027 | Largura da tela: toda tela do Estúdio usa `--studio-width` (2400 px, em `estudio-base.css`) e a margem `--studio-x`, alinhada ao cabeçalho. Até 2400 px o conteúdo ocupa a tela; acima disso, fica no centro. Tela nova não cria teto próprio. Espaço que sobra vira coluna: o catálogo de Consultas passa a duas quando a lista tem 1000 px. Texto corrido e formulário mantêm a largura de leitura. Prova: `tests/Browser/estudio-largura.mjs`, de 320 a 3440 px.
- [x] 29/12/2026 | Escala: letras 14, 16, 18, 22, 28 e 32 px; pesos 400, 500, 600 e 700; cantos 4, 8, 12, 16 e 999 px; sombra de cartão `--shadow`; larguras 380, 480, 620, 760, 820, 960, 1180 e 1280 px. Cor fixa só em arte, logo e gráfico. Exceção: a resposta do Conhecer, com 44 px no computador, e as cores do palco dela, que têm nome num bloco só de `estudio-conhecer.css`.

## Minha Conta no Estúdio

As cinco abas usam a navegação do Padrão do Sistema e mostram o ícone ao lado do rótulo, em uma linha que rola no celular. Os dados pessoais, a equipe e o saldo usam cartões de linhas com rótulo acima do valor. A edição usa a gaveta menor, com os campos e botões compartilhados.

As etapas de depósito usam pílulas para os valores prontos, opções em cartão para a forma de pagamento e barra fixa no celular.

- [x] 28/12/2026 | Perfil: selos do topo com a primeira palavra no celular (o resto fica para o leitor de tela), chip de estado na linha ("Travado", "Confirmado", "Verificado") antes do botão no computador e embaixo do dado no celular, onde a linha perde o ícone e o nome da empresa corta com reticências. O selo "CPF Conferido na Receita" só repete conferência gravada (resultado `cadastro_pf` da própria conta, mesmo CPF e nome, situação regular); nunca consulta. Sem data gravada, a senha não mostra "Trocada em". Aparelhos com resumo na linha ("Este Chrome no Windows e um iPhone").
- [x] 28/12/2026 | Saldo: gaveta de depósito com a trilha de 3 barras (Valor, Pagamento, Pronto; a atual e as anteriores azuis) e rodapé fixo com Cancelar ou Voltar mais o principal ("Pagar R$ 100,00"); toda gaveta do Saldo tem Cancelar. Cota com o relógio do Estúdio (`od-relogio-cota`); plano com "Fora da Cota" (`MatrizPlanos::cobrancaConsultas`) e "Renova em" (`FranquiaConsumo::renova_em`); cartão com bandeira e final, sem validade (o Asaas não a devolve e o contrato proíbe guardá-la); extrato com o meio do depósito e as linhas cobertas pela cota ("Cota do Dia"), que no celular perdem o ícone e põem a data embaixo.

A conversa de suporte usa os mesmos campos, botões e chips de estado nas gavetas do Estúdio e do admin. As vistas Abertos e Resolvidos usam pílulas.

### Ficha da Pessoa

O cartão de identificação termina em abas de vista. As pílulas com o rótulo **Mostrar** ficam junto à busca e filtram o conteúdo da aba Ficha. **Completar Ficha** usa o botão principal, com a estimativa de cota em `.odBotaoPreco`. A cotação na gaveta confirma o consumo. No celular, o mesmo botão vai para a barra fixa e **Nova Consulta** passa para **Mais Ações**. Fonte fora do ar sem resposta anterior aparece uma vez só, no bloco fechado **Fora do Ar**, e nunca se repete no Histórico. A fonte fora do ar que não tem linha própria na ficha entra no bloco como link, e não quebra mais a ficha.

### Pessoas

O campo único (60 px, 56 no celular) busca nas fichas. Um CPF ou CNPJ novo vira o cartão tracejado com **Investigar**, o único principal da tela, e Enter abre a ficha que já existe. A faixa **Sua Empresa** vem antes da grade, com Na Receita, Certidões, Processos e Acompanhando; ela conta e filtra como as outras fichas. A grade usa colunas de 340 px no mínimo, e todo cartão tem a mesma largura e altura: nome em uma linha, duas linhas de achados reservadas e rodapé fixo com data, casos e Abrir Ficha. Um selo só por cartão (Novidades vence Descoberta). Achado de um órgão leva `.odLogo` de 24 px; o que junta fontes (Processos, Certidões, Nada Consta) leva ícone. O servidor manda o texto curto (`ListaCasosEstudio::cartoesPessoas`), sem número inventado. No celular o achado é texto com ícone, só o alerta tem fundo âmbar, e a novidade vira número no avatar. As pílulas de tipo têm ícone; Investigadas, não (`tests/Browser/estudio-pessoas.mjs`).

- [x] 28/12/2026 | **Investigadas** abre com quem foi consultado, cadastrado, incluído manualmente, escolhido como alvo, tem processo, acompanhamento ativo ou é Sua Empresa. Uma descoberta no quadro, sozinha, fica em **Só Ligadas**. A busca troca a primeira pílula por **Todas** e alcança os dois grupos. Os filtros de tipo e novidades contam no universo da primeira pílula. Só Ligadas aparece quando há resultado.
- Com vínculos, **Ver Ligados** ocupa 44 px de altura e substitui Abrir Ficha no rodapé, inclusive em Sua Empresa. A data fica sem hora e o espaço de Sem caso desaparece. O restante do cartão abre a ficha. `LigadosDaPessoa` orienta o texto do vínculo. A empresa encontrada pelo sócio exibe “João é Sócio”.
- A gaveta larga abre com o nome de quem trouxe as pessoas. Cada linha de 72 px abre uma ficha. Família, Sociedade, Bens e Contatos e Outros Vínculos recebem cada pessoa uma vez, nessa ordem de preferência. Até 20, todos os grupos abrem com duas linhas e **Ver os N**. Acima disso, há busca, o maior grupo abre com três linhas e **Ver Mais 20** amplia a lista.
- Na Ficha, a procedência vem entre a identificação e o resumo. As datas seguem o horário de São Paulo. O atalho abre **Origens** na própria ficha. Sua Empresa dispensa o bloco.

Desde 28/12/2026, a dívida ativa leva o total que a própria fonte gravou (`valor_total` ou `total_divida`), compacto: "R$ 48 mil em Dívida Ativa"; sem total, só "Dívida Ativa". Ficha só com o cadastro, ou sem leitura, mostra o chip azul forte **Completar Ficha** entre os achados, por cima do link do cartão, e abre o Completar Ficha daquela pessoa (com o caso, quando ela está em um só). **Ver Exemplo** fica ao lado do texto do campo só com a lista vazia (ou só Sua Empresa): preenche um CPF de exemplo, mostra o convite com "Exemplo." e o Investigar desligado. As novidades por ficha ficam um minuto em cache por quem vê, refeitas quando a carteira ou as leituras mudam (`MonitoramentoEstudio::porDocumento`).

Em 320 px o topo fica como no desenho do celular: a busca global e a ação secundária (`.studioOpcional`, Todos os pedidos) saem, e o Voltar não fica coberto. No celular, os separadores do menu lateral têm 4 px, e a lista cabe sem rolar em 390 × 844. Esperas com a altura do conteúdo real: o seletor de Estado da Pesquisa Prévia tem 44 px fixos e o cartão do Histórico reserva a borda de 1 px do link do resultado.

## Linhas de Dado, Cartões e Chips do Estúdio

- [x] Os três formatos ficam em `public/css/estudio-base.css`. Nasceram no Resumo do Caso, tela apagada em 01/01/2027, e valem para as outras.

| Formato | Acima de 720 px | Até 720 px |
|---|---|---|
| Linha de dado (`.odLinha`) | 72 px de altura. Ícone de 32 px, rótulo de 220 px, fato e detalhe em duas linhas, meta de 240 px em duas linhas e seta de 18 px. A Conclusão e o Rastro empilham título e detalhe. Quando o espaço útil é de até 760 px, a pergunta também fica acima do fato. | 72 px para título, detalhe e meta. Perguntas com quatro linhas de rótulo, fato, detalhe e meta medem 96 px. A meta começa pelos selos. |
| Cartão lado a lado (`.odCartao`) | Números com 88 px e valores em dinheiro com R$ e centavos. Na linha do tempo, os cartões compartilham as faixas de data, título e fonte. Colunas de mesma largura. | A Linha do Tempo passa para uma coluna e usa 72 px por fato, com uma linha para o título. |
| Chip (`.odChip`, `.odGradeChips`) | 44 px de altura em colunas iguais de pelo menos 220 px (270 px no Resumo com o selo Novo), limitadas à largura disponível. | Uma coluna quando só cabe um chip. |

- [x] Desde 27/12/2026 vale a regra **sem reticência e sem bolinha dentro do card, com texto escrito para caber**. A regra inclui os chips e a gaveta.

Escreva a prévia em Title Case com informações completas. Use até 30 caracteres para o fato e o título da Conclusão, 38 para o detalhe, 22 para a origem e 32 para o título da Linha do Tempo em até duas linhas. No Rastro, use primeiro nome e sobrenome quando couberem em 16 caracteres. No celular o título da Linha do Tempo ocupa uma linha. Confira os limites em pixels com a fonte carregada.

Monte o detalhe com informações completas e pare antes da primeira que exceda o limite. Preserve datas, valores e identificadores como unidades. O endereço mostra bairro e cidade/UF. Mantenha o original nos campos com sufixo `_completo` ou `_completa`, na gaveta ou no editor. A classe `.odReticencias` serve de proteção para um dado imprevisto. Reserve a faixa somente quando algum registro do bloco a usa.

Exiba até dois selos com fundo e intervalo de 6 px, pela ordem Novo, Sem Resposta, Indício e Busca Parcial. Com fonte e data no celular, exiba um selo e agrupe os demais em `+N`, com texto inteiro no `title` e na gaveta. Nos chips de 44 px, reserve pelo menos 270 px por coluna quando houver espaço. Use a pílula Novo e conserve o alerta âmbar de Sem Resposta com texto acessível.
A Linha do Tempo indica o tom pela borda esquerda de 3 px em `var(--t-ponto)` nos dois temas. Os cartões compartilham as alturas das faixas de título e fonte.
As linhas de bens, respostas e fontes da gaveta medem 72 px, com duas linhas reservadas para texto.

## Nomes de Pessoas e Empresas

- [x] Em 25/12/2026, o Estúdio e os PDFs de investigação passaram a aplicar Capital Case aos nomes de pessoas físicas. Razões sociais conservam a caixa, os acentos e a pontuação publicados pela origem, com os espaços normalizados.
- Passe o documento, o tipo ou a chave do nó a `nomeEstudio()` no navegador e a `TextoOficial::nomeEntidade()` no PHP. Inclua o CNPJ alfanumérico. Títulos, órgãos, fontes e demais rótulos seguem sua formatação habitual.

## Rodapé de preço do Estúdio

- [x] O total aparece na ação. A faixa acima dela aceita até dois campos ou um aviso âmbar. O valor zero aparece como **Na Cota**. O Estúdio conserva o botão original e seus eventos.

Carregue `public/js/estudio-rodape-preco.js` e `public/css/estudio-gaveta.css` também no catálogo isolado. `window.rodapePrecoEstudio(estado)` devolve o elemento pronto para `gaveta.pe`. Quem chama calcula o preço, define textos, valida a ação e trata os cliques. Exemplo para Acompanhar com os valores já formatados pelo chamador.

```js
gaveta.pe(rodapePrecoEstudio({
  campos: [{ rotulo: "Saldo Depois", valor: saldoDepois }, { rotulo: "Prazo", valor: prazo }],
  principal: confirmar,
  secundaria: cancelar,
}));
```

`principal` e `secundaria` recebem botões ou links. O segundo é opcional. Um campo pode trazer `incluido: true` para o estado verde e `cota: { livres, limite, uso }` para a barra. `uso` conta as unidades deste pedido. Com movimento reduzido, a marca fica estática. `aviso: { titulo, detalhe }` substitui os campos e aceita texto ou nó no detalhe. Passe textos simples, sem HTML.

`public/js/estudio-pedido.js` adapta os orçamentos de consulta à apresentação. `custo` e `saldo` são centavos. Omitir o custo indica que a cotação ainda depende de dados. `previa` identifica ações de navegação que ainda levam à revisão. O servidor sempre decide se o envio pode prosseguir.

## Identificação de fichas no Estúdio

- [x] 21/12/2026 | As miniaturas de pessoa física usam a silhueta em círculo e as de empresa usam o prédio em quadrado arredondado. As duas usam o mesmo azul suave.

No topo da ficha, o avatar grande usa as iniciais do nome da pessoa ou o prédio da empresa. Se faltam letras para identificar a pessoa, a silhueta continua disponível. O CPF ou CNPJ permanece em texto, com um botão de cópia identificado para leitores de tela.

`estudio-base.css` fornece `--icone-bloco` e `--icone-bloco-fundo` para avatares, categorias e seções. `--icone` e `--icone-fundo` destacam menos os detalhes das linhas, fontes, chips e botões secundários. Ações, foco e seleção conservam o azul forte. Verde, âmbar e vermelho indicam estados. Ilustrações e selos das gavetas conservam suas cores.

Use `identidadeEstudio.tipo(tipo, documento)` e `identidadeEstudio.avatar(tipo)` de `public/js/estudio-identidade.js`. O documento da ficha tem prioridade sobre o tipo de um nó provisório. A identificação aceita CPF e CNPJ, inclusive alfanumérico, sem gravar o documento no ícone. Nomes e sufixos isolados não determinam o tipo. Um grupo conserva o símbolo coletivo e uma busca sem identificação conserva o marcador de busca.

O CSS de `public/css/estudio-identidade.css` é compartilhado com a árvore isolada de Consultas. Cada tela define as dimensões da miniatura e mantém nome e documento em texto ao lado dela. Ícones decorativos ficam ocultos para leitores de tela. Marcas de fontes, tribunais, arquivos e pastas mantêm o significado original.

Log 20/12/2026 — Os testes de `tests/Frontend/estudio-identidade.test.mjs` e `tests/Browser/estudio*.mjs` cobrem os dois símbolos, nomes ausentes, homônimos e fichas carregadas sob demanda.

## Nomes e documentos no Estúdio

- [x] 20/12/2026 — Nos Estúdios de Investigação e Processos, nomes de pessoas e empresas,
  títulos de casos e documentos e rótulos seguem a mesma grafia. Exemplos incluem **Marina
  da Costa Prado**, **Horizonte Logística LTDA**, **Pessoa ou Empresa** e **Tipo de Documento**.
  Conectivos internos ficam em minúsculas.

Use `tituloEstudio(valor)` de `public/js/estudio-titulos.js` antes do escape de HTML.
Nos painéis Blade, marque com `data-titulo-estudio`
apenas elementos de texto simples. O painel aplica a regra também ao abrir cartões de
documentos carregados sob demanda. Preserve a grafia de siglas, identificadores, arquivos
enviados, mensagens e conteúdo oficial. Campos de entrada, busca, agrupamento, gravação e
exportação continuam usando os valores originais.

Log 20/12/2026 — A regra fica restrita aos scripts e painéis do Estúdio. Testes de grafia
em `tests/Frontend/estudio-titulos.test.mjs` e de navegação em `tests/Browser/estudio*.mjs`.

## Selo de cota por fonte

- [x] 24/12/2026: o selo de consumo é uma peça só em toda tela logada: Topo, barra do Estúdio, Saldo, Consultas, Processos, Clara e Relatórios. Pílula de 32 px, texto de 14 px, ícone à esquerda, a palavra e, depois de um divisor, o contador **usadas/total** da cota daquela linha ("Na Cota | 18/75", "Grátis | 3/15", "Cartório | 1/3"). O texto inteiro ("18 de 75 Usadas Hoje", o peso por alvo, o bloco de tribunais) vai no `title` e no `aria-label`. Sem limite: "Grátis | Ilimitado". Preço pago não leva contador.
- [x] Cores: azul abaixo de 80% usado, âmbar a partir de 80%, cinza com relógio quando acaba ("Cota do Dia Acabou", "Grátis Volta Amanhã"); aí a linha mostra o preço ao lado. O anel enche com a fração **usada**. Sem verde. Claro e escuro por `light-dark()`; a barra do Estúdio, azul-escura nos dois temas, usa a paleta escura.
- [x] Os números vêm só do servidor (`ContadorCota`, `FranquiaConsumo`, cotação). Sem limite conhecido, o selo mostra só a palavra, sem contador inventado. Kit só leva contador quando todas as fontes dele usam a mesma cota.

Use `<x-selo-consumo :cota="$cota" />` no Blade (`tipo` cota, cartorio, gratis, ilimitado ou pago; `palavra` troca o rótulo, como "Consultas" no Topo) e `window.seloConsumo({ tipo, usado, limite, diaria, trial })` ou `window.seloCota(cota)` em JavaScript. `seloCota` junta o preço quando a cota acabou; `{ precoNoBotao: valor }` evita repetir o preço do botão vizinho e `{ curto: true }` tira "Ilimitado" e o período nos botões estreitos. O JS está em `public/js/consulta-cota.js` e o CSS em `public/css/consulta-cota.css`, carregados no layout logado, nas páginas próprias do Estúdio e na árvore isolada do catálogo. O catálogo geral usa `<x-consultas.contador-cota>`, que acrescenta a dica de renovação e regras.

Para decidir quando exibir preço, emolumentos ou limite do teste, siga o [consumo nas telas](../camada-consultas/cota-diaria.md#consumo-nas-telas). O resumo do pedido usa o valor da cotação.

## Campo "Motivo da consulta" (finalidade LGPD): 26/11/2026, atalhos em 15/12/2026

Pedidos do Felipe: o contador do mínimo em todo campo de finalidade (26/11) e, depois, o campo igual em toda tela com
atalhos de motivo onde quer que se digite um (15/12). É uma peça só, `public/js/finalidade-contador.js` +
`public/css/finalidade-contador.css`, carregada no layout logado e no da Ficha, delegada no documento e num
`MutationObserver`: vale para carga direta, modal, SPA e campo criado depois (cartões da Clara, canvas). **Tela nova não
monta contador nem atalho próprio.**

De cima para baixo, sempre: rótulo, ajuda (quando há), campo, contador, atalhos.

- **Rótulo:** "Motivo da consulta". Só muda o que está sendo feito: "Motivo da investigação" (vale para ela inteira),
  "Motivo do cadastro" (Processos) e "Motivo do pedido" (Ficha). Ajuda: "Descreva para que você precisa destes dados."
  Placeholder: "Escreva ou use um atalho abaixo". Não usar "Finalidade" em rótulo.
- **Atalhos:** lista em `advocacia.sensivel.atalhos` (Ficha: `atalhos_ficha`), entregue por `App\Support\MotivoAtalhos` no
  `<script type="application/json" id="motivo-atalhos-dados">` (partial `partials.motivo-atalhos`). Rótulo de uma palavra
  sempre que der: com o nome comprido eles ocupavam 320 px de altura no celular, e agora 120 px. O texto passa do mínimo
  sozinho; o que termina em "nº " deixa o cursor no ponto de completar.
- **"Último: ..."** é o primeiro botão: o último `consulta_lotes.sensivel_finalidade` da própria pessoa, quando não é um
  dos atalhos e passa do mínimo. Lido na carga da página (o SPA mantém o da carga). A Ficha não tem.
- **Clique:** escreve o texto e dispara `input` e `change`, como digitação. Troca só campo vazio ou texto que veio de outro
  atalho: nunca apaga o que a pessoa escreveu. O botão do texto atual fica marcado (`aria-pressed`).
- **Quem ganha:** `data-finalidade-min` explícito, ou `name`/`id`/atributo `data-*` com "finalidade" (fora "imovel", que
  é escolha e não texto). Campo sem nome nem id (os da Clara) declara `data-finalidade-min`.
- **O mínimo:** `data-finalidade-min`, `data-minimo`, `data-min` ou `minlength` do campo; senão o `data-finalidade-min` do
  container; senão a meta `finalidade-min` (`advocacia.sensivel.finalidade_min`). Conta o texto aparado, como o servidor.
- **Valor trocado por código** (reset ao abrir modal, rascunho) não dispara evento: chamar
  `window.campoMotivo.atualizar(campo)` depois.
- **Fica de fora** (`data-sem-contador` + `data-sem-atalhos`): a certidão assistida do TJGO, onde o campo descreve o
  pedido. Os "motivo" do admin (justificativa interna) não são este campo.
- 🔴 Dados em `@json` só por variável: a diretiva parte a expressão na vírgula, e `@json(f($a, $b))` perde o escape de
  `<` em silêncio. O teste do `</script>` em `MotivoAtalhosTest` pegou.

Testes: `tests/Frontend/finalidade-contador.test.mjs` (formatos reais de campo, atalhos, 1440/390, claro/escuro),
`tests/Frontend/consulta-consultar-apos-dados.test.mjs` (atalho até a consulta), os cartões da Clara em
`tests/Frontend/assistente-*.test.mjs`, `tests/Feature/Plataforma/FinalidadeContadorTest.php` e `MotivoAtalhosTest.php`.

Log 15/12/2026: 26 campos e mais de 10 rótulos diferentes unificados; saíram os dois "Comece por" de Consultas, o segundo contador
("Motivo preenchido") e o contador próprio da Investigação. Conferido em Consultas, Investigação, Processos, Relatórios e
Ficha renderizados da branch, 1440/390, claro/escuro.

## Miniaturas de logos de órgão — 16/11/2026

- **TST e CNDT (30/12/2026):** `tst.png` tinha 48 px e o símbolo fora do centro. Foi refeito do vetor oficial (`justica-trabalho.svg`) em 512 px, centralizado, com miniatura e versão de PDF.
- [x] Logo exibido a ≤ 64 px passa por `App\Support\LogoMiniatura::caminho()`, que serve
  `public/images/orgaos/mini/<mesmo caminho>.webp` (lado maior ≥ 128 px, altura ≥ 80 px, nunca
  ampliado) e cai no original quando não há miniatura. Usado em `x-icone-fonte`, `x-logo-tribunal`,
  catálogo de consultas, cards de CND por UF e índice da documentação da API. Página de contrato e
  PDF seguem com o original.
- Medido: 134 logos de 31,6 MB → 1,4 MB; imagens do `/documentacao` 11,1 MB → 382 KB.
- **Logo em PDF (25/11/2026):** `App\Support\LogoPdf::doArquivo` (o `dataUri($sigla)` e o `_logo-tribunal` saíram com o PDF antigo da busca nacional em 23/12/2026). Usa
  `public/images/orgaos/pdf/<arquivo>.jpg` (128 px, fundo da marca achatado, mesmo recorte do `simbolo_largura`),
  porque o GD da imagem não lê WEBP. Gerar com Pillow no host; SVG passa antes pelo `chromium --headless` do host.
  Sem arquivo, a seção sai sem logo; `LogoTribunalNoPdfTest` acusa tribunal da busca nacional que ficou sem.
- **Logo de qualquer órgão em PDF (28/11/2026):** `LogoPdf::doArquivo($logo)` pelo caminho do original
  (`orgaos.marcas`, `EspecificacaoApi::orgao()`). Toda marca, tribunal e bandeira de estado tem a versão
  `orgaos/pdf/` (128 px quadrado, recortada pelo alfa, ~112 px úteis, fundo da marca); `LogosFontesTest`
  acusa logo nova sem ela e API aberta sem logo.
- **Auditoria das logos (28/11/2026):** 12 fontes de tribunal da vitrine (TJAP, TJBA carteira, TJCE,
  TJMA, TJPA, TJPE, TJRO, TJRR) e 11 APIs abertas saíam sem logo por falta de linha em `por_fonte`;
  as 83 chaves de TRT (processos e CEAT) ganharam a marca `justica_trabalho` por laço no topo do config. Logos oficiais no lugar
  de brasão/bandeira de estado: TJAL e TJMS (já estavam no bucket `tribunais`), TJAP, TJRO e TJRR
  (cabeçalho dos portais) e JUCESP. TJPR e TJAL/TJRR são marcas BRANCAS e levam `logo_fundo`. Seguem
  com o brasão do estado, por falta de marca própria baixável (WAF ou marca = brasão): TJES, TJGO,
  TJMA, TJMT, TJPA, TJPB, TJPE, TJPI, TJTO. Sem marca de propósito: CND estadual/municipal
  multi-origem, bureaus privados, CCC e registro de imóveis na tela (`MarcaOrgaoCoberturaTest`).
- **Brasão de prefeitura (08/12/2026):** a certidão de IPTU por cidade leva o brasão do acervo
  `resources/data/marcas-cnd.json` (`MarcaCnd::municipio`), com procedência do Wikimedia Commons
  (Wikidata P94 pelo código IBGE) e sha256. Todo município do acervo tem a versão `orgaos/pdf/`;
  `LogosFontesTest` acusa brasão sem ela e IPTU por cidade aberto sem brasão. Multi-origem
  (CND estadual unificada, CND municipal, IPTU geral, situação fiscal) segue com a placa.
- **Logo novo:** sem miniatura ele funciona (original). Para gerar: PNG/JPG com Pillow no host
  (`thumbnail` pela regra acima, WEBP q90, só se ficar < 80% do original); SVG rasterizado no Chrome
  do `oficialdata-rpa-1` (`img.decode()` + canvas, perfil em `/tmp`, saída copiada com `docker cp`
  DO contêiner — nunca PARA caminho montado). `public/images` é `:ro` nos contêineres do app.

## Lista de órgãos nos PDFs — 31/10/2026

- [x] `reports.partials._lista-orgaos` é o componente compartilhado da proposta API para listas
  de fontes: logo local embutido, nome, uma descrição por recorte e referência à direita
  (preço ou estado). Design aprovado a partir de “Em desenvolvimento”, também aplicado ao
  catálogo de certidões judiciais e consultas processuais.
- Entrada `itens`: `nome`, `orgao`, `logo` data URI ou nulo, `descricoes` (lista), `referencia`
  e `nota` opcional. CSS incluído uma vez; corpo de 10,5 pt, apoio de 9 pt, linha com borda
  discreta, largura do logo de 28 px e referência de 112 px na célula, conforme dompdf.
- Estado comercial, preço e escopo vêm do consumidor; o componente não infere disponibilidade.
  Documento de impressão claro, sem alteração nas telas web ou nos temas da aplicação.

Log 31/10/2026 — Lista única extraída para reutilização, preservando o padrão visual aprovado;
catálogo completo e evidências registrados na [API](../api/README.md#proposta-consultei-e-taxas-avulsas--31102026).
Log 23/12/2026 | O partial ficou sem chamador desde o Guia das APIs (28/11), que lista os órgãos com
`api_docs.partials.guia._orgao-linha`, e foi apagado na limpeza dos PDFs ([pdf.md](../pdf.md#o-que-ficou-em-reports)).

## Acompanhamento processual canônico — 25/10/2026

- [x] Busca por documento/parte, CNJ, colagem, OAB e vigilância usam `<x-processos.acompanhamento>` + `public/js/processos-acompanhamento.js` + `public/css/processos-acompanhamento.css`. O componente é a única casca; listas, dinheiro e transporte pertencem aos consumidores. Contrato e limites em [progresso-card.md](progresso-card.md#processos--rede-oficial-canônica-25102026).

Log 25/10/2026 — Rede Oficial promovida a padrão processual por solicitação do usuário; validação nos dois temas, desktop/celular, estados parciais e histórico SPA registrada no [produto](../../produtos/monitoramento-processos/README.md#acompanhamento-canônico--25102026).


# Design System — DANFE Modernizado

## Admin canônico — 19/10/2026

- Navegação: `x-admin.abas` + `x-admin.icone`, alimentados por `AdminNav`; Comunicação usa o mesmo renderer e mantém os atributos de navegação SPA. Abas com ícones20px, alvo46px, agrupamento com borda/raio12px e estado ativo suave; celular em duas colunas, sem cortar rótulos.
- Ações: `data-admin-button="primary|secondary|danger|quiet|icon"` no elemento nativo `button` ou `a`. Uma regra em `public/css/admin-console.css` controla geometria, cores e estados, inclusive fragmentos e strings JS. Primário usa `--ui-action-solido` com branco; destrutivo usa tokens vermelhos. Sem cor/padding local novo. Preservar `type`, `name`, `value`, bindings, confirmação e autorização.
- Texto: listagens dispensam blocos introdutórios repetidos; título acessível `data-admin-title`/`sr-only` e ajuda nativa recolhida `x-admin.ajuda`. Manter identidade de pessoa/item em fichas/editores e texto que informa erro, impacto ou confirmação. Nunca ocultar todos os parágrafos por CSS.
- Validação e evidências: [README do admin](../../produtos/admin/README.md#navegação-e-ações-canônicas--19102026). Estados de seleção, cards de métricas e botões que abrem seletores mantêm os componentes próprios; não converter um card em botão regular.

Log19/10/2026 — Contrato único de abas e ações administrativas, com ajuda contextual e redução dos títulos introdutórios.

## Comunicação — 19/10/2026

- [x] Orientação posterior: retirados os quatro blocos de título e descrição; a faixa agora reúne apenas abas e ações (CSV). Acessibilidade mantém nome da seção em `aria-label`; busca no celular e controles dos dois temas preservados.

- [x] `x-comunicacao.pagina` centraliza cabeçalho, ações e abas de WhatsApp, Clientes novos, Funil e Novidades. Cartões e formulários reutilizam tokens claro/escuro; navegação com ícones20px, controles44px e campos16px. [Contrato e validação](../perfil-marketing.md#estrutura-compartilhada-de-comunicação--19102026).

Log: 19/10/2026 — Estrutura visual canônica aplicada às quatro telas de Comunicação e à navegação da ficha individual.

## Console administrativo — 18/10/2026

- [x] Lista/contexto em Contas, Operação, Comercial e Fontes; retorno móvel à lista, estados vazios/erro/carregamento, confirmação de trial e busca com teclado. CSS restrito a `.admin-console-shell`/`.admin-page`, tokens dos dois temas, Inter, piso de 14 px, campos de 16 px e controles de 44 px.
- [x] Indicadores clicáveis no topo da Central, por orientação posterior do usuário; acesso rápido com destino e descrição. Marketing usa prioridades de retorno e contexto do contato. Contraste do texto medido sobre a composição real dos fundos em 14 amostras de página/tema, com reflow em 720 px (equivalente a 200% de 1440 px); matriz de seis larguras nos dois temas.

Log 18/10/2026 — Revisão visual e funcional do console; evidências e limites no [README do admin](../../produtos/admin/README.md). Headless não substitui ensaio em aparelho físico.

## Painel de entrada da plataforma — 18/10/2026

- [x] Login usa `landing_page/partials/auth-aside-plataforma.blade.php` e `public/css/plataforma-login.css`, com variáveis locais `--pl-*`, SVG adaptado ao tema e texto “Mais contexto. Mais clareza para decidir.”. Estilos restritos à lateral, fonte herdada e texto de apoio a partir de 14 px. Abaixo de 1024 px a lateral é ocultada; marca e formulário continuam visíveis. Cadastro/recuperação/convite conservam `auth-aside`; API conserva seu próprio painel.
- [x] Dez cenários Chromium em 320–1440 px × claro/escuro, sem overflow/erros JS; contraste da lateral ≥4,5:1, foco/hover, alternância, formulário simulado e revisão das capturas aprovados. 12 regressões existentes/76 asserções e Pint passaram. Evidências em `assets-privados/plataforma-login-20261018/`; limite: navegador headless, sem aparelho físico.

Log: 18/10/2026 — Lateral do login com documento/lupa/acompanhamento e texto próprio da plataforma, adaptados aos dois temas.

## Texto de apoio e contraste — 16/10/2026

- [x] Medido na vigilância: no tema claro, `--ui-text-muted` (#6b7280) dá **4,39:1 sobre `--ui-canvas`** e **4,44:1 sobre `--ui-tint-action-bg`** (item atual, opção marcada) — abaixo de 4,5:1. Texto de apoio de 14–16 px nesses fundos usa `--ui-text-soft`; muted só sobre `--ui-surface` (4,83:1). Escuro passa nos dois. Rodapé de ações `position: sticky` reserva a própria altura com `scroll-padding-bottom` no documento, senão o foco por Tab para atrás dele. [Registro](../../verticais/advocacia/feats/vigilancia-da-parte.md#atualização-vigente--16102026--tela-redesenhada).

Log: 16/10/2026 — Regra de texto de apoio sobre canvas/seleção e de foco sob rodapé preso, a partir da revisão final da vigilância.

## Leitura dos PDFs — 14/10/2026

- [x] PDFs do produto: corpo 11 pt, tabelas 10 pt, apoio a partir de 9 pt; impressão clara, identidade e cores semânticas preservadas. [Inventário, evidências e limites](../../produtos/relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


Todas as views da área autenticada (`resources/views/autenticado/`) seguem o padrão visual "DANFE Modernizado" — inspirado no layout formal de documentos fiscais brasileiros (DANFE/NF-e). Público-alvo: contadores e analistas fiscais que esperam uma interface sóbria e profissional.

## Telas de erro — 4xx e 5xx (2026-10-11)

- [x] Redesign de 401, 402, 403, 404, 429, 500 e 503: cartão com borda azul, ícone contextual, Inter, texto principal de 16 px e ações de pelo menos 48 px.
- [x] Até duas ações principais por estado; 500/503 usam “Tentar novamente” e “Voltar ao início”, com suporte em link de apoio. Ícone de recarga circular com 20 px e traço de 2 px. Sem nome da marca repetido junto da logo ou no rodapé.
- [x] Validação no Chromium em 390/1440 px, claro/escuro: contraste mínimo 4,5:1, foco/hover, recarga e alternância/persistência de tema; 12 testes existentes de contato/permissão aprovados (31 asserções).

As views em `resources/views/errors/` continuam independentes do Vite, de layouts e de componentes Blade. CSS e controle de tema são autocontidos; a preferência usa `oficialdata-theme` e respeita o sistema quando não há escolha salva. 500/503 renderizam sem banco, autenticação ou sessão, confirmado com serviços indisponíveis no render. 403 preserva mensagem do gate, destinos autorizados e saída por logout quando não há contexto; 404 preserva o retorno por conta/visitante. 429/503 mantêm `Retry-After` quando informado.

## Marca Pingo do i: Archivo e cores (2026-12-25)

- [x] Archivo substitui a Inter em toda a interface web (era Inter desde 2026-10-03). É a letra do logo.
- [x] Cores do design system da marca nos tokens antigos: `--ui-*` (`resources/css/dark-theme.css`), variáveis do Estúdio (`public/css/estudio-base.css`), menu lateral (`--sb-cor-*` e `#rail`), cabeçalho e home públicos. Claro: fundo #F4F6F9, tinta #0E1A2B, ação #1A4FD0. Escuro grafite: fundo #0A0E14, folha #121821, ação #2F5FE0, link #8DB0FF. Âmbar (#BD7B00 / #FFB61E) só no pingo e em destaque.
- [x] Logo: símbolo do pingo (bloco com o i vazado e pingo âmbar) em SVG embutido no `x-brand-lockup`, com o bloco em `currentColor` (tinta no claro, #E9EEF5 sobre fundo escuro) e o pingo em `--marca-pingo-cor`; nome em Archivo 800. Favicon e `oficialdata-icon-*.png` refeitos; `oficialdata-symbol-white.png` é o bloco claro para fundo escuro.
- Fonte do design system da marca: `/var/www/trabalho/_referencias/design-system-oficialdata/` (local).

A fonte canônica é **Archivo**, declarada em `--font-sans` em `resources/css/app.css`.
Telas novas herdam a família; CSS específico usa `var(--font-sans)`, sem cravar outra sans.
O arquivo variável (100 a 900, latin e latin-ext) fica em `public/css/fonts/`, com licença SIL OFL;
`public/css/tipografia.css` declara as duas faixas, com `font-display: swap`, e entra no bundle Vite.
`estudio-base.css` declara as mesmas faces para as telas do Estúdio.
As telas de erro carregam essa folha diretamente, sem depender do manifest nem de banco.

Pesos: 400 para leitura, 500 para ações, 600 para destaques e 700 para títulos.
Permanecem os tamanhos abaixo: piso de 14 px e conteúdo principal de 16 px.
Tabelas usam números tabulares; valores fora delas podem usar `tabular-nums`.
Não reduzir o texto para fazê-lo caber: ajustar a caixa e permitir quebra onde necessário.

Exceções intencionais: Fraunces nos títulos editoriais públicos, Plex Serif na documentação
pública de API, monoespaçadas em código e identificadores técnicos, e tipografia do logotipo.
PDFs e e-mails mantêm famílias compatíveis com seus renderizadores (DejaVu / fontes de sistema).
Nos PDFs compartilhados, a escala de impressão usa corpo de 11 pt, tabelas de 10 pt e apoio de
9 pt; CPF/CNPJ usam máscara canônica e não quebram. Contrato: `docs/produtos/relatorios-pdf/pdf-executivo-redesign.md`.
Gráficos herdam a família da tela; textos do mapa de investigação usam Archivo.

## Piso de legibilidade — 14 px em todo texto de leitura (2026-09-05)

O usuário aprovou o dossiê e o acervo de Bens (`resources/views/autenticado/bens/`) e pediu a
mesma tipografia e organização em **todas as telas web**. A migração foi executada e medida.

**Escala obrigatória** (vale para Blade, CSS compartilhado, `<style>` inline e HTML montado em JS):

| Papel | Tamanho |
|---|---|
| Rótulo, apoio, nota, badge, ação textual, cabeçalho de tabela | `text-sm` (14 px) — **piso absoluto** |
| Valor principal, nome, conteúdo importante | `text-base` (16 px) |
| Título de seção / card | `text-base font-semibold text-gray-900`; `text-lg` em bloco grande |
| Título de página | `text-xl sm:text-2xl font-bold text-gray-900` |

**Regras que saíram da migração e passam a valer para código novo:**

1. **Nada abaixo de 14 px.** Não usar `text-xs`, `text-[NNpx]` arbitrário, `font-size` menor que
   `14px`/`0.875rem`, nem `em` fracionário que caia abaixo disso. Tamanho arbitrário inédito
   também some do bundle sem `npm run build`.
2. **Sem `uppercase tracking-wide/wider/widest` em rótulo, cabeçalho, badge ou título.** Caixa
   alta espremida é o que fazia 14 px parecer 10 px. O texto vai capitalizado normalmente.
3. **`text-gray-400` não é cor de texto** (2,5:1 em fundo branco). Apoio é `text-gray-500`;
   rótulo/cabeçalho é `text-gray-600`; valor é `text-gray-900`. Em `<svg>` decorativo, `text-gray-400` continua válido.
4. **Aumentar fonte exige rever a caixa**: altura fixa, `truncate`, `nowrap`, `leading-none`,
   `min-width` de pílula, coluna de gráfico e badge sobre ícone crescem junto. Nome relevante
   quebra linha (`break-words`), não trunca.
5. **Cabeçalho de tabela** é `bg-gray-50 px-4 py-3 text-left text-sm font-semibold text-gray-600`;
   **badge** é `whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold` + `style="background-color:#hex"`.

### Sidebar — navegação é conteúdo, não apoio (2026-09-05)

Nome de tela no menu é o **conteúdo** da sidebar, não legenda: vai em **16 px**, como o valor
principal em Bens. Ficam em 16 px `.sidebar__item`, `.sidebar__group-trigger`,
`.sidebar__user-trigger`, `.sidebar__user-menu-item`, `.sidebar__section-title`,
`.sidebar__user-name`, `.sidebar__user-role` (plano · saldo) e `.sidebar__logout-btn`.
Ícones do menu acompanham o rótulo: **20 px** (`w-5 h-5`) em item, chevron de seção/grupo,
menu do usuário e botão Sair.

**Largura 320 px e item de 36 px (2026-09-05).** A sidebar tinha 476 px de rolagem em uma tela de
900 px de altura (medido com as seções no estado inicial). Duas mudanças, nesta ordem de efeito:

| Mudança | Rolagem |
|---|---|
| antes (256 px, item de 42 px) | 476 px |
| 320 px + chips em uma linha | 412 px |
| **+ item de 36 px** (padding vertical 8 → 5 px, letra intacta em 16 px) | **290 px** |

Alargar sai de graça no desktop: a **pegada** da sidebar é 64 px e quem cresce no hover é
`.sidebar__panel`, que flutua sobre o conteúdo (`--sb-largura`). Quem paga a largura é só o drawer
mobile, por isso `width: min(320px, 88vw)` — em viewport de 320 px ele para em 282 px.

Quem corta rolagem de verdade é a altura do item, não a largura: são 34 itens, e cada 6 px de item
vira ~200 px de rolagem. Em `(pointer: coarse)` o item volta a `min-height: 44px` — densidade de
ponteiro fino não vale para dedo (medido: 36 px no desktop, 44 px em 390 px).

Ficam em 14 px, por medição e não por gosto:

- **Chips de visão** (`.sidebar__visao-btn`). Os três ficam **lado a lado**, em colunas iguais de
  96 px — isso só é honesto porque a faixa tem 320 px ("Advogado" pede 80 px de texto; em 256 px
  cortava até em 14 px). Abaixo de 360 px de viewport a sidebar encolhe para 88vw, o chip cai para
  83 px e a faixa volta a `flex-wrap` em duas linhas: palavra inteira vale mais que uma linha a
  menos. No **rail** de 64 px vale `nowrap` — lá o chip é só ícone e empilhar triplicaria a faixa.
- **Contador do item** (`.sidebar__item-badge-count`), pílula de 20 px ancorada no canto do ícone
  (`top: 4px; left: 22px`, recalculado quando o ícone foi de 16 para 20 px).
- **Iniciais do avatar** e `.sidebar__section-hint` (texto de apoio da seção).

O estado **rail** (recolhido) só existe sob `@media (hover: hover)`, que o Chromium headless não
reporta — não dá para medi-lo pelo caminho da §*Como conferir*. Conferir no navegador de verdade.

### Piso ≠ hierarquia: a promoção do conteúdo a 16 px (2026-09-05)

A primeira passada só **levantou o piso**: tudo que estava em 9–13 px foi para 14 px. Medido nas
telas de lista, mais da metade do texto estava abaixo do piso — `/app/dashboard` 55 de 108,
`/app/processos` 72 de 124, `/app/monitoramento` 79 de 133 — e depois dela, zero.

**Mas piso não é hierarquia.** Com tudo em 14 px a tela lê "pequena e uniforme": em
`/app/processos` o número CNJ, o valor da causa e a classe processual ficaram no piso, quando em
Bens o equivalente (identificação do bem) é 16 px. A segunda passada promove **conteúdo** a 16 px:

| Papel | Tamanho | Exemplo em `/app/processos` |
|---|---|---|
| Identidade da linha | `text-base` | nome das partes, número CNJ |
| Valor | `text-base` | valor da causa |
| Conteúdo descritivo | `text-base` | classe processual, vara, último movimento |
| Rótulo, apoio, data secundária, badge | `text-sm` | "monitorados", data do movimento, prazo |

Custo medido antes de aplicar: a página cresce entre **1,6 % e 9,8 %** — o texto vive em cards que
já têm respiro, então subir 2 px não empurra a página proporcionalmente.

**Correção em 2026-09-06:** o catálogo usa agora `min-height:216px` e categoria sem compressão
ou truncamento, permitindo crescer com o conteúdo para evitar o corte vertical de “Pessoa física”.

**Histórico da medição anterior (superado pela correção acima):** no catálogo de `/app/consultas` o card tinha altura fixa de 216 px (a grade
alinha a linha inteira). Com o nome em 16 px, 8 dos 124 nomes deixam de caber em duas linhas. Duas
saídas foram medidas e **descartadas**: subir o clamp para três linhas não renderiza a terceira
(a altura é fixa), e esticar o card para 236 px custa +620 px de página **sem tirar nenhum nome do
corte** — a folga vai para os outros slots. Ficou em 216 px; o nome inteiro segue no tooltip.

### Contrato do card retrátil (2026-09-05)

O card retrátil existe em **quatro** lugares: o componente `x-card-retratil` e três cópias
montadas em JavaScript — `alertas/central`, `monitoramento/historico` e `consulta-fontes.js` —
que só existem porque o conteúdo delas chega por `fetch` e não passa pelo Blade.

As quatro renderizam o mesmo toggle:

| Peça | Contrato |
|---|---|
| Rótulo | `[data-toggle-ver]`, **"Ver detalhes" / "Ocultar detalhes"**, `text-sm font-semibold` |
| Visibilidade do rótulo | **sempre visível** — nunca `hidden sm:inline` |
| Seta | `.detalhe-chevron`, `w-4 h-4`, gira 90° para indicar o estado |
| Corpo | nasce com `hidden`; `aria-expanded` acompanha |

Três regras que saíram de defeito real:

1. **O verbo é "detalhes", não "tudo".** "Ver tudo" também nomeia outra função — o *clamp* de
   altura de `consulta/lote` ("Ver tudo / Ver menos", que revela o resto de um texto cortado, sem
   abrir card nenhum). Dois comportamentos com o mesmo nome ensinam errado; deixe aquele em paz.
2. **O rótulo não some no celular.** As cópias em JS usavam `hidden sm:inline`: abaixo de 640 px
   sobrava só a seta, e ação importante sem nome é proibida neste design system.
3. **A seta é estado, não enfeite.** `risk-score.js` e `consulta/lote` procuram `.detalhe-chevron`
   pela classe — removê-la quebra o toggle deles em silêncio.

4. **O header quebra linha; o título tem piso de 200px.** O título é um item `flex-1`, e sem
   piso ele encolhe até sumir: com badge longo ("Fornecedor e cliente") em 390px sobravam ~110px,
   e "Relacionamento" — palavra única, sem ponto de quebra — TRANSBORDAVA por baixo do badge.
   Com `flex-wrap` + `min-w-[200px]`, badge e "Ver detalhes" descem para a segunda linha em vez
   de espremer o assunto do card; no desktop nada muda. `break-words` no título cobre a palavra
   que ainda assim não couber. Vale para qualquer card com badge de rótulo por extenso — e o DS
   proíbe encurtar o rótulo no celular, então a saída tem de ser de layout.

**Como isto quebrou:** o commit `7361effd` tirou a seta e trocou o verbo **só no componente**.
As três cópias seguiram no vocabulário antigo e **quatro testes ficaram vermelhos** sem que
ninguém corrigisse. `CardRetratilTest` agora lê as três cópias em disco e falha se o contrato
divergir de novo — mexer no rótulo ou na seta é mexer nos quatro lugares e nos testes juntos.

### Expandir a sidebar só estica para o lado (2026-09-05)

Regra de movimento do rail: **nada muda de tamanho ao passar o mouse — só a largura cresce.**
Nenhuma altura, nenhum padding vertical, nenhum ícone e nenhuma linha do menu se desloca.

O que foi medido antes (rail de 64 px → painel de 320 px) e corrigido:

| Sintoma | Causa | Correção |
|---|---|---|
| chip de visão crescia 32 → 36 px | altura vinha do conteúdo (ícone × texto) | `height: 36px` fixo na regra base — `items-stretch` não estica item de altura explícita |
| faixa 49 → 53 px, e o menu inteiro descia 4 px | consequência do chip | idem |
| pico de 18 px no 1º quadro | ícone e rótulo visíveis juntos por um instante | caixa fixa absorve qualquer conteúdo |
| chip ativo caía 39 → 18 px e só então crescia | vizinhos voltavam com `flex-grow` trocado de uma vez | `flex-grow` **animado** (é `<number>`, interpola) na curva do painel |
| chip ativo caía 31 → 28 px | `border-width` não interpola em hairline: pula 0 → 1 px | borda fica sempre em 1 px; anima-se `border-color` |
| chip ativo perdia 8 px quando os vizinhos voltavam | `gap` aparecia de uma vez | `gap` animado na curva do painel |

**A regra que ficou:** o que muda de caixa (chip, faixa, padding, borda, gap) anda no **relógio do
painel** — `170ms cubic-bezier(0.2, 0, 0, 1) 80ms` abrindo, `160ms cubic-bezier(0.4, 0, 1, 1) 170ms`
fechando — e **não** em `--sb-trans`, que é o relógio do *texto* e corre antes de propósito. Relógios
diferentes na mesma caixa é o que produz mergulho: a peça engorda antes de o painel ter espaço.

⚠️ Tempo escrito à mão não lê `--sb-trans`, então **não** é desligado pelo bloco de
`prefers-reduced-motion` que zera aquelas variáveis. As transições da faixa e do chip estão listadas
lá explicitamente; qualquer transição nova com tempo literal precisa entrar na mesma lista.

**Como medir isto** (o headless não reporta `(hover: hover)`, então a media query do rail nunca casa):
publicar a página com o CSS **inline** (`<link>` de outra origem torna `cssRules` ilegível), copiar as
regras de dentro do `@media … (hover: hover)` para uma folha sem a condição, alternar
`.sidebar--teclado` — que segue o mesmo caminho do `:hover` — e amostrar de 16 em 16 ms. O teste é:
toda altura com **um único valor**, todo `top` com **um único valor**, e nenhuma largura andando na
contramão nem ao abrir nem ao fechar.

**Exceções deliberadas, medidas e aceitas** (só estas ficam abaixo de 14 px):

- `resources/views/components/marca-fonte.blade.php` — placa de sigla da fonte. É **logotipo**
  desenhado em CSS, `aria-hidden`, com o corpo calculado para preencher um quadrado fixo
  (`$fator` por nº de letras). Aumentar a letra desmonta a marca; o nome da fonte está ao lado.
- **Lockup da marca** — `.brand-lockup__tagline` (0,6rem) e `.sidebar__brand-text` em
  `resources/css/app.css`. É o wordmark, não texto de leitura; mexer nele muda a marca.
- `resources/views/**/*-pdf.blade.php`, `resources/views/reports/`, `resources/views/emails/` e
  `resources/views/vendor/mail/` — renderer próprio (dompdf/e-mail), fora da escala web.

**Como conferir** (o método que validou esta migração, reaproveitável):

```bash
# 1. render das rotas pelo kernel HTTP, sem login e sem chamada paga
docker exec -i oficialdata-app-1 php < render-legib.php     # grava /tmp/legib_<rota>.html
# 2. build ANTES de medir — o hash do CSS muda e o HTML velho aponta para asset removido
npm run build
# 3. medir no Chromium: sonda `.text-sm` deve dar 14px (senão a folha não carregou),
#    depois varrer todo elemento com texto próprio e font-size < 14px, claro e escuro
node ~/tools/cdp.js --url=file://<html> --width=1440 --eval=medir-legib.js
```

**Regra geral:** NUNCA usar classes Tailwind de cor para backgrounds de badges (ex: `bg-indigo-700`). Tailwind CSS v4 compila para `oklch()` via CSS variables, que pode não renderizar em todos os browsers. Usar **sempre `style="background-color: #hex"` inline** para cores de destaque.

**Cor da marca (logo):** navy `#1e4679`. É a cor do wordmark “OficialData” e da caixa que recebe o
símbolo branco no header, sidebar, autenticação, e-mails e PDFs. O padrão visual dos PDFs gerados
(dompdf) vive em
[`../../produtos/relatorios-pdf/pdf-executivo-redesign.md`](../../produtos/relatorios-pdf/pdf-executivo-redesign.md),
não aqui (web ≠ print; dompdf não roda Tailwind).

### Cor de AÇÃO — navy, não slate (2026-08-16)

O mesmo `#1e4679` passou a ser a cor do que o usuário **aciona ou selecionou**. Antes disso a ação
usava `#1f2937`/`#111827` (dois escuros diferentes na mesma tela, aliás), e ao lado da logo o slate
lia como preto sujo em vez de cor.

| Superfície | Cor |
|---|---|
| Botão primário (`Executar`, `Continuar`, `Salvar`) | `#1e4679` inline + `hover:opacity-90` |
| Item ATIVO da sidebar — faixa `inset 3px` e ícone | `#1e4679` (`resources/css/app.css`, vale para **todas** as views) |
| Passo ativo de trilha, página ativa da paginação | `#1e4679` |
| Card/linha selecionada | borda 1px `#1e4679` + fundo `#f5f9fd` + selo de check `#1e4679` |
| **Chip de filtro ativo** | pastel: fundo `#dbeafe`, texto `#1d4ed8`, borda `#93c5fd` |

O chip foge do sólido de propósito: a faixa de filtros fica **acima** do conteúdo e, em bloco
escuro, pesa mais que o catálogo que ela filtra.

**Selecionado não se anuncia com anel grosso.** `box-shadow` de 2px em volta de 12 cards ao mesmo
tempo pesa mais que o conteúdo deles e faz o card parecer erro de validação. O sinal forte é o
**selo**; com ele, a borda pode ser de 1px. E controle de seleção (checkbox) desenhado em todo card
— marcado ou não — é ruído: quando o card inteiro é `<label>`, o input vive em `visually-hidden`
(clip, nunca `display:none` — ele precisa continuar focável e anunciado) e só o **resultado**
aparece.

`#1f2937` continua válido como **superfície escura estrutural e texto forte** — deixou de ser sinal
de ação. Implementação de referência: `resources/views/autenticado/consulta/fontes.blade.php` +
`public/js/consulta-fontes.js` (constantes `COR_ACAO*` no topo do init).

### Tema claro e escuro (2026-09-03)

**Validação obrigatória de UI (preferência permanente, 2026-10-05):** toda alteração visual feita por qualquer agente deve ser revisada em light mode e dark mode, em desktop e celular, incluindo contraste, superfícies, CTAs, campos, hover, foco, desabilitado e alternância persistente. Build/testes de HTML não substituem a revisão no navegador; se ela não puder ser feita, declarar a limitação. Regra também registrada em `AGENTS.md` e `CLAUDE.md`.

O tema é transversal aos shells público, autenticado, autenticação, documentação da API, reaceite
e erros. O modo claro mantém a pintura histórica; o escuro usa os tokens `--ui-*` definidos em
`resources/css/dark-theme.css`, com superfícies neutras em camadas, alinhadas à documentação da API — nunca inversão automática
nem preto puro.

- [x] 2026-10-03 — Paleta escura unificada: canvas `#10161b`, superfície `#171f26`, superfície
  secundária `#1e282f`; sidebar e site público consomem os mesmos tokens. A marca segue azul.
- Texto de ação usa `--ui-action`; **fundo de ação com texto branco** usa `--ui-action-solido`
  (inclusive em CSS local de modais, catálogo, investigação e tour). Hover sólido usa
  `--ui-action-hover`. Não usar a cor clara de link como fundo de botão com texto branco.
- [x] 2026-10-03 — Modo escuro liberado para todos os usuários e visitantes, em qualquer host,
  independente de plano ou perfil. `theme-head` resolve preferência salva/sistema antes da pintura;
  `theme-toggle` sempre oferece a alternância.
- Validação em 2026-10-03: dashboard, clientes, processos, cálculos e perfil renderizados a
  1440 e 390 px, sem overflow horizontal; contraste AA medido em ações, hover e textos de apoio,
  alternância persistida no navegador e 10 testes de `ThemeTest`/`LogoTribunalTemaEscuroTest` aprovados.

- `resources/views/partials/theme-head.blade.php` resolve a preferência **antes do CSS**, evitando
  clarão claro na primeira pintura. Sem escolha manual, respeita `prefers-color-scheme`.
- `public/js/theme.js` é o controlador único. Persiste `light|dark` em
  `localStorage['oficialdata-theme']`, sincroniza abas do navegador e controles injetados pela SPA,
  e publica `oficialdata:themechange` para componentes gráficos que precisem reagir.
- `<x-theme-toggle>` é o único botão canônico. Ele aparece na topbar (desktop/mobile) e no perfil;
  todos refletem e alteram a mesma preferência. Não há alternador na sidebar nem no dashboard.
- Componentes continuam usando o vocabulário existente (`bg-white`, `text-gray-*`, `border-*`,
  `.auth-control` e tokens `--od-*`). O tema escuro remapeia esse vocabulário; não se cria uma
  árvore paralela de views ou classes por página.
- PDFs e relatórios de impressão permanecem claros: são documentos, não superfícies da aplicação.
- 🔴 **Regra de cor inline (`[style*=...]`) começa por `[data-tema-escuro]`, nunca por
  `[data-theme="dark"]` (09/12/2026).** O navegador testa cada `[style*=]` em todo elemento; o atributo
  de presença, que só existe no escuro, deixa o tema claro descartá-las pelo filtro de ancestrais.
  Na etapa de fontes da consulta, o recálculo de estilo caiu de 1,3–1,8 s para 0,3–0,9 s e, com o
  observador da pílula de rolagem restrito aos modais, a carga em CPU 4× mais lenta de 10–18 s para
  ~6 s; claro e escuro, 1440 e 390 px, saíram idênticos pixel a pixel. `theme-head` e `theme.js`
  ligam o atributo (o `theme.js` espelha qualquer troca de `data-theme`).

## Assinatura canônica da marca

- Componente web: `resources/views/components/brand-lockup.blade.php`.
- Símbolo recortado: `public/binary_files/logo/oficialdata-symbol-white.png`.
- Arquivo original preservado: `public/binary_files/logo/oficialdata-mark-master.jpg`.
- Ícones quadrados para favicon/metadata: `oficialdata-icon-256.png` e
  `oficialdata-icon-512.png`.
- O lockup é sempre **símbolo branco dentro da caixa navy + wordmark OficialData**. A escala pode
  mudar por contexto (`xs`, `sm`, `md`, `lg`), mas a geometria do símbolo não pode ser redesenhada,
  esticada nem recomposta.
- Header público, footer, sidebar, topbar mobile e autenticação usam esse mesmo componente. E-mail
  e PDF repetem a composição dentro das limitações do renderer.

## Padrões em arquivo próprio

O README cobre a regra geral; estes sete tratam de um padrão específico, com o detalhe que
inflaria este arquivo. **Todos são normativos** — não são histórico.

| Padrão | Doc | Cobre |
|---|---|---|
| **Card retrátil** de certidões/fontes | [`card-retratil.md`](card-retratil.md) | Componente único: colapsado por padrão, badge de status no header, corpo por `onclick` inline (cache-robusto), modal de comprovante |
| **Cards cadastrais universais** | [`cards-cadastrais-universais.md`](cards-cadastrais-universais.md) | Cliente e Participante com a mesma anatomia de ficha |
| **Controles autenticados** | [`controles-autenticados.md`](controles-autenticados.md) | Botões, inputs e ações padronizados na área logada |
| **Filtros em mobile** | [`filtros-mobile.md`](filtros-mobile.md) | Comportamento responsivo do bloco de filtros |
| **Movimento** | [`movimento.md`](movimento.md) | Esqueleto, carregamento adiado, entrada/saída e progresso. Portão de frequência, tokens de duração e curva, e o que deliberadamente NÃO anima |
| **Cartão de espera** de job assíncrono | [`progresso-card.md`](progresso-card.md) | Componente único da pergunta "já chegou?": tarja de estado, contador de unidades, barra, chips do que está rodando, achados e ações do desfecho. Exceção aprovada: lote de consultas usa Rede Oficial (ver doc da feature). Serve clearance, importação EFD/XML, canvas, drawer e vigilância — e a fronteira com `<x-status-carregando>`, `<x-progresso>` e a trilha de etapas |
| **Previews de histórico** | [`previews-de-historico.md`](previews-de-historico.md) | A linha fechada de um histórico é um preview reconhecível, não um identificador técnico. Vale para Consulta CNPJ, Importações, Clearance em lote e Busca avulsa |

> Decisões visuais **da sidebar** não ficam aqui — vivem em
> [`../sidebar.md`](../sidebar.md), junto da arquitetura de informação do componente.

## Página

| Elemento | Classe/Estilo |
|----------|--------------|
| Fundo da página | `bg-gray-100 min-h-screen` |
| Container | `w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8` |
| Título da página | `text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide` |
| Subtítulo | `text-xs text-gray-500` |

**Por que largura total (2026-08-16).** O container era `max-w-7xl mx-auto` até a sidebar virar rail
retrátil ([`../sidebar.md`](../sidebar.md)): os 192px que o rail devolve ao recolher viravam margem
morta em vez de conteúdo. O respiro agora vem só do padding. As telas de cadastro herdam o container
do componente `<x-cockpit.layout>`, não da view.

**Exceção — largura de leitura não é largura de tela.** Formulário de coluna única e página de
mensagem continuam centrados no `max-w-*` que já tinham: `usuario/configuracoes` e
`admin/kits-editar` (`3xl`), `admin/planos-editar` (`4xl`), `admin/usuarios/edit` (`5xl`),
`admin/usuarios/create` (`7xl`), `sem-acesso` (`3xl`). Os dois
formulários de cadastro que herdam `<x-cockpit.layout>` (`clientes/novo`,
`monitoramento/novo-participante`) reimpõem o limite pela `class` do componente. Tela larga com card
esticado se resolve **acrescentando coluna** à grade (`xl:grid-cols-4`), nunca voltando a limitar o
container.

⚠️ **Barra fixa não é container de página.** `position: fixed` resolve contra a viewport, não contra
o shell, então uma barra em `w-full` começa em x=0 — debaixo do rail de 64px, que está no fluxo
(`.sidebar` é `sticky`). As barras de lote (`processos/acervo`, `alertas/central`) e a de salvar do
`admin/planos-editar` continuam **centradas** por isso. Efeito colateral conhecido e aceito: uma
barra centrada na viewport fica ~32px à esquerda do conteúdo, que é centrado no shell. Alinhar de
verdade pede `padding-left` só a partir de 768px — regra de CSS nova, logo rebuild do Tailwind.

## Blocos / Seções

| Elemento | Classe/Estilo |
|----------|--------------|
| Container do bloco | `bg-white rounded border border-gray-300 overflow-hidden` |
| Header do bloco | `bg-gray-50 px-4 py-2 border-b border-gray-200` |
| Label do header | `text-[10px] font-semibold text-gray-500 uppercase tracking-widest` |
| Contagem (badge no header) | `text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded` |

### Faixa NAVY no cabeçalho da tela (2026-09-02)

Uma tela cujo cabeçalho é `bg-gray-50` como qualquer outro bloco não tem âncora: o assunto da
página pesa o mesmo que um card de canto, e a leitura vira pilha de caixas brancas. Medido em
`processos/index` (11 superfícies brancas, navy usado 3× em 488 linhas) e `processos/show`
(14 brancas, **zero** navy — a tela nunca tinha sido migrada para a cor de ação de 2026-08-16).

**O cabeçalho da tela — e só ele — usa faixa `#1e4679` sólida.** Os blocos internos seguem com
`bg-gray-50`; se todos virassem navy, nenhum seria âncora de nada.

| Sobre a faixa navy | Cor |
|---|---|
| Título | branco |
| Texto de apoio | `#bfd4ec` |
| Link no texto de apoio | `#e8f0f9` |
| **Ação principal** | fundo `#ffffff`, texto `#1e4679` |
| **Ação secundária** | fundo `rgba(255,255,255,0.12)`, borda `rgba(255,255,255,0.45)`, texto branco |

🔴 **A hierarquia dos botões INVERTE sobre o navy.** Botão sólido escuro (`#1e4679`, o primário
padrão) desaparece contra a própria faixa — o que mais contrasta ali é o branco.

⚠️ **Peso de fonte de botão `.auth-control` vai no `style`, não em `font-bold`.** A regra global
`.auth-ui .auth-control` declara `font-weight: 500` e vence a classe utilitária: o botão não fica
mais forte e nada acusa.

### Modal: um esqueleto só, em toda tela (2026-09-02)

Todo modal que pede uma decisão tem a MESMA anatomia, e ela não é negociável por tela:

1. **faixa navy** com título (e subtítulo) — a mesma faixa do cabeçalho da página, para o modal ler
   como continuação dela e não como caixa de sistema;
2. **corpo rolável** — a única parte que cresce;
3. **rodapé fixo** com o compromisso (o que se paga) e as ações.

No celular a caixa é uma **folha**: encosta na base, ocupa a largura inteira e arredonda só o topo.
Com margem dos quatro lados sobravam 358px de conteúdo, e o polegar alcança a base melhor que o
topo flutuante. Do `sm` para cima volta a ser modal centralizado.

O que isso conserta, medido nos modais de `/app/processos`: sem altura máxima nem área rolável, o
conteúdo passava da viewport do celular e o rodapé — onde ficam o custo e o botão que executa —
saía da tela sem jeito de alcançar.

| Peça | Componente |
|---|---|
| Esqueleto do modal | `<x-modal-painel id titulo subtitulo tamanho z fechar fechar-id fundo :esc-externo>` (slots `titulo`, `subtitulo`, `chip`, `corpo`, `rodape`); `fundo` = `true` (padrão) · `"confirma"` · `false` |
| Botão do rodapé | `<x-botao-modal variante="principal\|saida\|perigo\|perigo-saida" tipo href>` |
| Fileira do rodapé | `<x-acoes-modal fechar\|fechar-id rotulo-cancelar>` |
| Botão na faixa navy | `<x-botao-faixa variante="principal\|secundaria" href>` |
| Gatilho da cobertura | `<x-botao-cobertura acao :compacto>` |
| Modal de cobertura | `<x-modal-cobertura id :tribunais titulo plano variante>` |
| Faixa de cobertura + limite | `<x-faixa-cobertura :tribunais acao>` |

**Abrir e fechar passam por `window.modalPainel(id, bool)`** (definido pelo `x-modal-painel`), nunca
por `classList` na mão: ele trava o scroll do corpo, centraliza sobre a ÁREA DE CONTEÚDO (a sidebar
ocupa 256px à esquerda no desktop, então "centro da viewport" cai torto) e devolve o scroll só
quando NENHUM outro painel continua aberto — os modais se abrem por dentro uns dos outros.

**"↓ Role para ver mais" é de TODO modal, e o contrato é um atributo:** `data-mp-corpo` na área
rolável. O `x-modal-rolagem` (no layout autenticado, no `x-modal-painel` e no leitor legal) injeta a
pílula + degradê e acende quando há conteúdo abaixo — vale para modal Blade e para modal montado em
JS (`monitorar-do-card.js`). 🔴 O indicador é irmão ABSOLUTO da área, com `top` = borda de baixo
dela; nunca `sticky` dentro do corpo — o `padding` do corpo o descolava 16px do rodapé. Não
desenhar aviso próprio por tela (o da janela de dados do alvo da consulta foi removido).
Rodapé `sticky` DENTRO da área rolável (total + botões) leva `data-mp-rodape`: a pílula e o degradê
sobem para a borda de cima dele — na borda do corpo caíam por baixo do card (2026-11-20).

#### Contrato de fechamento — três portas (2026-10-27, pedido do Felipe)

Toda caixa que o usuário consegue abrir, ele fecha por **X, clique no fundo e Esc**, e as três
fazem a mesma coisa: desistir, sem efeito colateral. Antes disso 34 pontos passavam
`:fundo="false"` e prendiam o usuário na caixa — o argumento era a ambiguidade entre "cancelei" e
"cliquei fora sem querer". Ele caiu por um motivo simples: **o fundo nunca CONFIRMA nada, só
desiste**, e desistir é a saída segura. Fechar por engano custa um reabrir; ficar preso numa folha
de celular, onde o X está no topo e o polegar na base, custa mais.

| `fundo` | Comportamento | Onde usar |
|---|---|---|
| **`true`** (padrão, omitir) | Clique no fundo fecha, igual ao X | Tudo, **inclusive confirmação destrutiva**: excluir, estornar, parar monitoramento, cancelar assinatura |
| **`fundo="confirma"`** | 1º clique mostra a faixa âmbar "Fechar agora descarta o que você preencheu", 2º fecha; qualquer clique DENTRO desarma, e o aviso some sozinho em 6s | Só formulário com dado já digitado — documento, senha, lista colada, número de processo |
| **`:fundo="false"`** | Ignora o clique | Só o painel que traz `onclick` PRÓPRIO no bag: os 6 de cobertura, que precisam de `stopPropagation` por abrirem sobre outro modal (e que **fecham no fundo** pelo handler deles) |

**Quem não tem controlador próprio mas tem `fechar-id`, o fundo e o Esc CLICAM no X** — aquele id
é o do próprio botão X, e o JS da tela já pendurou nele a limpeza (devolver scroll, zerar estado,
resolver a promessa do importador EFD). Chamar `modalPainel()` cru pularia tudo isso.

Independente do fundo, o **peso visual fica no botão que PRESERVA**: excluir sai em contorno
(`perigo-saida`), manter é a navy sólida que ocupa a linha.

⚠️ **Modal montado à mão reusa os mesmos helpers.** `window.modalPainelFundoArmado(caixa)` e
`window.modalPainelFundoDesarmar(caixa)` são globais do `x-modal-painel`; a caixa marca o cartão com
`data-mp-caixa` e a faixa com `data-mp-aviso-fundo` (atributo `hidden`, nunca a classe). Referência:
`#modal-corrigir-cpf` em `consulta/fontes.blade.php`.

⚠️ **`form=` para o submit.** Corpo e rodapé são divs IRMÃS no esqueleto: um `<form>` não pode abrir
no corpo e fechar no rodapé. O botão fica no rodapé e alcança o formulário pelo atributo `form` do
HTML5.

⚠️ **Botão do rodapé esconde por `style.display`, não pela classe `hidden`.** `x-botao-modal`
declara `inline-flex`, e no CSS buildado o `.inline-flex` vem DEPOIS do `.hidden` — a classe sozinha
não esconde nada, e falha em silêncio.
Vale para **qualquer** elemento com utilitária de display, não só botão: o spinner do
`#modal-alvo-assoc` tinha `hidden inline-block` e girou em todo estado até 2026-09-17
(`.inline-block` também vem depois de `.hidden`). Travado em `PortasDeEntradaTest`.

**A linha aprovada tem componente: `x-estilo-modal` (2026-09-17).** A faixa navy de título grande,
o X de 44px, a ausência de rolagem interna, a fileira do rodapé e o passo numerado são regras de UM
arquivo (`resources/views/components/estilo-modal.blade.php`), ligadas pelo atributo
`data-modal-linha` no painel. Os modais de `/app/processos` ainda repetem essas regras por `id` —
migrar quando um deles for mexido. ⚠️ **Tag de componente não se escreve com `<` `>` em comentário
nenhum** (Blade OU CSS): o compilador casa a tag por regex antes do comentário, abre um componente
sem fechamento e a view inteira morre em "unexpected end of file" — custou uma tela de erro em
produção nesta mesma sessão.

**Modal de formulário não rola por dentro (2026-09-17, pedido do Felipe).** Quando o conteúdo cabe
em duas colunas, cabe na altura — e quando não cabe (celular, notebook baixo) quem rola é o FUNDO,
com o card inteiro descendo junto: `#modal-x { overflow-y: auto }` + caixa com `max-height: none` e
`margin: auto` (centraliza quando cabe, encosta no topo quando não). Referência:
`consulta/partials/_modal-alvo-assoc.blade.php`.

### Selo de estado sobre fundo escuro (2026-09-02)

Pílula sólida colorida não funciona sobre a faixa navy, e as duas tentativas erradas foram feitas
antes de acertar: o verde escuro (`#047857`) **sumiu** no navy, e o verde claro que o substituiu
virou doce chapado, fora do DANFE sóbrio.

**O que resolve é inverter quem carrega a cor:** ponto sólido de 6px + texto claro + fundo
translúcido `rgba(255,255,255,0.12)` com borda tênue. O olho acha o ponto de longe e nada disputa
com o assunto da tela.

Em fundo CLARO o mesmo selo usa a versão pastel — ex.: fundo `#ecfdf5`, texto `#065f46`, borda
`#a7f3d0`, ponto `#10b981`.

### Ação destrutiva não ocupa o canto nobre de linha de lista (2026-09-02)

`processos` mostrava "Parar de monitorar" em **toda** linha monitorada, na mesma posição em que as
linhas não-monitoradas põem o botão de assinar. Numa carteira monitorada, a ação mais repetida da
tela passava a ser desligar o produto, e o canto que deveria confirmar "está coberto" oferecia o
contrário.

⚠️ A versão anterior já tinha reconhecido o problema e resolvido **só apagando a cor** — mantendo a
posição. Meia correção: peso visual baixo não muda o fato de a ação destrutiva ser a única oferta
daquele canto.

**Regra:** o canto de ação de uma linha de lista mostra o ESTADO quando o item já está no estado
final; a ação destrutiva vive na tela de detalhe, onde o modal explica o que se perde e o que
acontece com o que já foi pago.

### Atalhos do dashboard (2026-08-21)

Grade de atalhos não é lista de botões desabilitados. Até 2026-08-21 os quatro atalhos do dashboard
eram retângulos vazios (`border-gray-300` + `text-gray-700`) e, ao lado dos KPIs, liam como campo
inativo. O padrão agora é **cartão**: tile de ícone 32px (`#eaf1fa` com traço `#1e4679`, que inverte
para navy sólido no hover), rótulo `text-sm font-semibold` em `#111827`, seta à direita (escondida
abaixo de `sm`) e altura mínima de 58px. O **primeiro** atalho de cada visão é o sólido navy — é a
ação principal daquela persona, e sem ele os quatro pesam igual.

Hover, tile e altura vivem num `<style>` do próprio partial
(`autenticado/dashboard/partials/atalhos.blade.php`): seriam classes Tailwind **novas**, e classe
nova só existe depois de `npm run build`.

## KPIs (Resumo Fiscal)

| Elemento | Classe/Estilo |
|----------|--------------|
| Grid | `grid grid-cols-2 lg:grid-cols-N divide-x divide-gray-200` |
| Label do KPI | `text-[10px] font-semibold text-gray-400 uppercase tracking-wide` |
| Valor do KPI | `text-lg font-bold text-gray-900` (NUNCA usar cores vibrantes) |
| Sub-valor (ex: R$) | `text-[11px] text-gray-500` |

## Dados descritivos padronizados

Para comparar cadastros lado a lado sem cards de alturas inconsistentes, usar os componentes:

| Componente | Papel |
|---|---|
| `<x-dados-tabela>` | Renderer universal de `label`/`valor` em células DANFE. Usa `<dl>` semanticamente, exibe `—` para ausências e aceita `mono`, `full` e `title`. |
| `<x-parte-operacao-card>` | Envelope fixo para Cliente/Participante: header, nome em até duas linhas, uma faixa de status, tabela universal e rodapé para o cadastro completo. |
| `ParteOperacaoPresenter` | Fonte única do contrato de campos, formatação e links de Cliente/Participante; também aceita fallback documental quando ainda não há perfil cadastral. |

- Entidades comparadas devem receber **a mesma quantidade de campos, na mesma ordem**.
- Há dois contratos oficiais: `completo` (nove campos, para página de detalhe) e `compacto`
  (quatro campos, para drill-down e expansíveis). Não criar um terceiro conjunto ad hoc na Blade.
- Células regulares têm altura `h-14`; célula de largura total tem `h-16`. Texto excedente usa
  line clamp e pode preservar o valor completo em `title`.
- O grid externo usa `items-stretch`, mas não cria vazio arbitrário: os componentes têm o mesmo
  contrato estrutural e valores ausentes ocupam sua célula com `—`.
- Nome, descrição/nome fantasia, situação e rodapé possuem slots de altura fixa. Sem cadastro, o
  card continua íntegro e mostra `Perfil cadastral não disponível`, sem produzir link vazio.
- Dados de volume variável (certidões, alertas, itens, eventos e vínculos) ficam fora desses cards,
  em bloco próprio. Dossiês completos, tabelas, filtros e KPIs não usam este componente.
- Cores de status e papel continuam em `style="background-color: #hex"`, conforme a regra de badges.

## Resultado de consulta: ficha de leitura

Resultado pago atende primeiro quem precisa interpretar e provar o achado — especialmente advocacia
e imobiliárias —, não quem conhece o schema do provider. O padrão de `/app/consulta/lote/{id}` é:

1. achado em linguagem direta, sem título auxiliar;
2. fonte oficial e estado por extenso;
3. data da consulta e identificação do alvo;
4. limitações de interpretação;
5. dados enviados à fonte;
6. comprovante oficial.

- Desktop e mobile usam o mesmo markup. Não manter tabela desktop + ficha mobile com informações
  divergentes.
- Resultado único nasce aberto. Lista com vários alvos recolhe o detalhe de cada ficha e usa ação
  textual `Ver resultado completo`; chevron sozinho não comunica a tarefa.
- Texto e metadados usam no mínimo 14 px, conforme o piso de legibilidade.
- Status visível usa palavra inteira (`Nenhum resultado`, `Não concluída`, `Indisponível`), não
  abreviação como `S/DADO`, `N/C` ou `INDISP.`.
- O resumo não exibe situação cadastral. Regime tributário, quando disponível para PJ, e data da
  consulta ficam em uma linha flexível de metadados, sem coluna lateral ou divisória no celular.
- `Ver comprovante oficial` é ação primária sólida `#1e4679`, com texto branco, 40 px no desktop e
  44 px no mobile. Fica uma única vez na ficha principal; resultado aberto não repete a ação dentro
  da fonte. No celular, PDF abre no visualizador nativo.
- Card retrátil usa título em 14 px e ação textual `Ver detalhes` / `Ocultar detalhes`; não depende
  de seta pequena para explicar abertura.

- [x] 2026-09-22 — Resumo da consulta compactado: sem título auxiliar/situação cadastral, data em linha e espaçamento vertical reduzido; sinalizações preservadas.

- [x] 2026-09-22 — Cabeçalho do lote compacto: título e contexto em linha flexível, contagem textual ("1 cliente consultado"), Exportar sem largura total no celular e margens reduzidas.

## Filtros

| Elemento | Classe/Estilo |
|----------|--------------|
| Labels | `text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1` |
| Inputs/Selects | `border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400` |
| Botão primário | `bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium` |
| Botão secundário | `bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded` |

### 🔴 `<input type="date">` mostra o formato do NAVEGADOR, não o do documento (2026-08-31)

O Chrome monta o `dd/mm/aaaa` do date picker pela **língua da interface dele** e ignora o
`lang="pt-BR"` — medido em headless nos dois lugares possíveis, no `<html>` e no próprio `<input>`:
os três casos renderizaram `mm/dd/yyyy`. Num navegador em inglês (ou num celular com sistema em
inglês), o campo pede a data **americana** a um brasileiro.

Não é cosmético. Quem digita `03/09` querendo 3 de setembro grava 9 de março, e:

- em campo de **validade** o registro nasce com prazo errado (foi como apareceu, no token de API);
- em **filtro de período** a tela devolve um recorte silenciosamente errado — e relatório de
  período errado é o que o cliente leva para a contabilidade dele.

**Padrão para campo de data novo:** `<input type="text">` com `inputmode="numeric"`,
`placeholder="DD/MM/AAAA"` e máscara no cliente; no servidor, `App\Support\DataBr::parse`, que lê
`d/m/Y` **e** ISO (então `curl`, teste e requisição antiga não param). Valor de `old()` volta pelo
`DataBr::formatar`, senão a submissão recusada devolve ISO dentro do campo mascarado. Data ilegível
vira **erro de validação**, nunca `null` — normalizar em silêncio emitiria "sem prazo" para quem
pediu prazo. Implementação de referência: `autenticado/apis/tokens.blade.php` +
`ApiTokenController::store`.

⚠️ **Dívida conhecida:** restam **24 `<input type="date">` em 13 telas** (filtros de `/app/notas`,
`/app/clearance/notas`, `/app/clearance/historico-notas`, `/app/bi/cruzamentos`,
`/app/bi/catalogo-itens`, `/app/consulta/historico`, 4 telas de `admin/`, além de
`clientes/novo`, `investigacao` e `atualizacao-judicial/editor`). Todas com o mesmo defeito.

### Tamanho canônico dos controles autenticados

- Ações regulares usam `.auth-control`: **40 px** no desktop e **44 px** no mobile.
- `<select>` dentro de `.auth-ui` herda as mesmas alturas, fonte e alinhamento — **enquanto não
  declarar o próprio tamanho** (ver a regra abaixo).
- Paginação, botões de ícone e microações internas de tabelas são controles densos e ficam fora de `.auth-control`.
- A raiz `#app` do layout autenticado carrega `.auth-ui`; o contrato não afeta a landing pública.

### Barra de próximos passos

Telas de resultado ou detalhe com várias decisões usam `<x-proximos-passos>`. A barra distribui
as ações em uma coluna no celular, duas no tablet e fila horizontal apenas no desktop largo. A
ação principal usa o navy `#1e4679`; ações permanentes usam o slot `perigo`, abaixo de um divisor,
e nunca disputam a mesma hierarquia das ações de continuidade. Status e badges informativos
permanecem no cabeçalho da tela.

### `<select>` num formulário: quem declarou, manda (2026-08-20)

🔴 **Campo novo nasce com as MESMAS utilities dos campos que dividem a linha com ele.** É só isso —
não há helper de JS, classe especial nem ajuste inline a lembrar. O que segue explica por que a
regra precisa existir, para ninguém "consertar" o CSS de volta.

O bloco "Controles autenticados" (`resources/css/app.css`) mora **fora de `@layer`** para vencer
combinações antigas de `py-*`, e por isso vencia também o select que divide linha com `<input>` num
formulário. Medido em 2026-08-20 no card do alvo de `/app/consultas`: select **40px/14px/500**
contra inputs **32px/12px/400**, com as MESMAS classes escritas na Blade. Aparecia em qualquer
formulário compacto, e ficava óbvio quando o select era o único campo da linha (a "UF da consulta"
com a Pesquisa Prévia de bens marcada).

O critério agora é o que o autor do campo declarou, propriedade a propriedade:

| Propriedade | Canônica quando… | Do autor quando… |
|---|---|---|
| altura / padding vertical | o select não declara `py-*` | declara `py-*` |
| fonte (tamanho, altura de linha, peso) | não declara `text-xs\|sm\|base\|lg` nem `text-[NNpx]` | declara |

As duas condições são independentes de propósito: um select que só declara `py-1.5` cairia para os
**16px do `<body>`** se a tipografia saísse junto — pior que o desvio original.

**A barra de filtros (`[data-mobile-filters]`) fica FORA disso** e continua 100% canônica: lá o
`<input>` também é forçado a 40px, e soltar só o select criaria o desvio inverso (42 × 40) em toda
tela com filtro.

**Todo `<select>` da área autenticada usa `appearance: none` + seta em SVG.** Não é estética: com a
aparência nativa o Chrome **ignora `line-height`** (computa `normal`), e o select fica 1–2px mais
baixo que o input de classes idênticas — 31 × 32 no campo compacto, 40 × 42 no filtro de 13px.
Medido com `appearance: none`: 42 × 42. Sem a seta desenhada o campo perderia o indicador e viraria
uma caixa que parece aceitar digitação. O `padding-right` da seta é da regra, não do autor.

Auditoria (headless, 1440px, 10 telas): `/app/notas`, `/app/clearance/notas`, `/app/monitoramento`,
`/app/catalogo`, `/app/bi/cruzamentos`, `/app/score-risco`, `/app/consulta/historico` e
`/app/arquivos` ficaram sem divergência entre select e input da mesma linha.

### Raio canônico — dois valores, e só dois

| Superfície | Raio | Como se escreve |
|---|---|---|
| **Ações e campos** (`button`, `a`-botão, `input` de texto, `select`, `textarea`) | **8 px** | continua-se escrevendo `rounded` na Blade — o CSS eleva |
| **Estrutura**: blocos, headers, células, badges, KPIs | **4 px** | `rounded` |
| **Link que é card** (`<a>` envolvendo `div`/`p`/`dl`/título) | **4 px** | `rounded` — é estrutura, não ação |
| Controles **densos**: paginação, microações de tabela, chips | **4 px** | `rounded` + `text-[10px]` ou `py-0.5` |
| `checkbox` / `radio` | quadrado | inalterados — raio grande faz checkbox parecer radio |
| Pílulas e avatares | `rounded-full` | explícito, nunca alterado |

Origem: os cards **Histórico** e **Saldo** do header de `/app/consultas` nasceram com `rounded-lg`
enquanto o resto do app usava `rounded`. O raio maior venceu para o que é **clicável**; o corpo
documental (DANFE) segue em 4 px — arredondar tabela e badge transformaria o documento fiscal em
cartãozinho.

**Não escrever `rounded-lg` em botão novo.** O contrato mora numa regra única em
`resources/css/app.css` (bloco "Raio canônico dos controles autenticados", fora de `@layer`):

```css
.auth-ui :is(button, a, select, textarea, input:not([type="checkbox"]):not([type="radio"]))
    [class~="rounded"]:not([class*="rounded-"])
    :not([class~="py-0.5"]):not([class~="text-[10px]"])
    :not(:has(> :is(div, p, dl, table, ul, ol, h1, h2, h3, h4))) { border-radius: 0.5rem }
```

- `[class~="rounded"]` casa o token **exato** — quem escolheu `rounded-full`/`rounded-xl` fica intacto;
- `:not([class*="rounded-"])` protege combinações do tipo `rounded rounded-t-none`;
- `:not(:has(> bloco))` separa botão de card: **`<a>` não diz o que é, o conteúdo diz**. Botão
  embrulha inline (texto, `span`, `svg`); card embrulha bloco. Sem isso os avisos de
  `/app/clearance/alertas` — que usam a própria classe de bloco do DS dentro de um link —
  viravam cartões de 8 px.

**Densidade se mede por `text-[10px]` ou `py-0.5`, nunca por `text-[11px]`/`py-1.5`.** Neste DS
11 px uppercase é tipografia de botão regular (ver o contrato de tamanho acima). A paginação segue
protegida porque combina os dois sinais: `px-3 py-1.5 text-[10px]`.

Como a regra é CSS e não marcação, ela também alcança botão montado em string de JS
(`public/js/*.js`) — não há nada a replicar view a view. Para conferir uma tela nova, meça o
`border-radius` computado no DOM em vez de olhar o print: foi assim que apareceram os card-links de
8 px e os checkboxes arredondados, invisíveis em revisão a olho.

### Comportamento responsivo dos filtros

- O container do filtro usa `data-mobile-filters`. O script global `public/js/mobile-filters.js` cria, abaixo de 768 px, uma gaveta **Filtros** fechada por padrão e reinicializa o comportamento após navegação SPA.
- No desktop o toggle mobile fica oculto e o DOM mantém o layout original (`display: contents`). Apenas a seção **Filtros avançados** da própria view permanece retrátil.
- A listagem de notas já possui toggle próprio e usa `data-mobile-filters-native` junto de `data-mobile-filters` para receber somente o contrato de toque.
- Campos mobile têm pelo menos 44 px e fonte de 16 px (evita zoom automático no iOS). Pares de ações usam `mobile-filter-actions`; filtros segmentados usam `mobile-filter-scroll`.
- Filtros com muitas dimensões deixam busca/contexto principal visíveis no desktop e movem dimensões secundárias para `<details>` com o label **Filtros avançados**.

## Carregamento (spinner + dim) — padrão único

Toda tela que recarrega conteúdo via AJAX (filtro, troca de aba, pivot) usa o mesmo par:
**pill com spinner** no header + **escurecimento das regiões que realmente recarregam**.
Nunca só um texto pequeno "Atualizando" — não lê como carregamento.

**Markup** (`resources/views/components/status-carregando.blade.php`):

```blade
{{-- 1. no header da tela --}}
<x-status-carregando />

{{-- 2. nas regiões que a requisição re-renderiza --}}
<div data-carregando class="bg-white rounded border border-gray-300">…</div>
```

**JS** (`public/js/status-carregando.js`, carregado pelo layout autenticado):

```js
const ui = window.StatusCarregando.criar(root);                    // alvos: [data-carregando]
const ui = window.StatusCarregando.criar(root, '.bi-tab-content'); // ou por seletor

ui.iniciar();                          // spinner + dim
ui.sucesso();                          // "Atualizado", some em 1400ms
ui.erro('Não foi possível atualizar'); // vermelho, permanece
ui.status(texto, tipo); ui.carregando(bool); // primitivas (controle fino de abort)
```

Regras duras:

- **Só marcar com `data-carregando` o que de fato recarrega.** Escurecer bloco estático
  (atalhos, atividade recente) é feedback mentiroso.
- **Dim aplicado por estilo inline**, não por classe Tailwind — o helper mexe em
  `opacity`/`pointer-events`/`aria-busy`.
- **Requisição abortada/superada não apaga o status**: quem assumiu a carga é quem fecha.
  Sem isso, filtro trocado duas vezes rápido apaga o spinner com a segunda carga em voo.
- **1ª carga com skeleton não leva dim** (`comStatus(fn, { dim: false })` no dashboard de
  notas): skeleton escurecido vira ruído. Dim é pra quando há dado velho na tela.
- **Nunca escrever a tag `x-status-carregando` dentro de comentário JS em `.blade.php`** —
  o Blade compila tag de componente até dentro de comentário e quebra o compile.

Telas no padrão: `/app/dashboard`, `/app/notas/dashboard`, `/app/bi/dashboard`.

### Arquivo enviando ou sendo lido: `<x-arquivo-andamento>` (2026-12-15)

Uma folha animada só para todo envio, processamento e download de arquivo (Felipe, 15/12/2026), na OficialData e na
Ficha. Modos: `enviar` (enche), `ler` (faixa passa) e `baixar` (seta desce até a bandeja).

**Em uso:** campo de arquivo (Ficha; e-Protocolo e anexos da usucapião na OficialData), "Lendo o PDF" e "Estamos lendo
a matrícula" (Ficha), janela de espera dos downloads (`resources/js/downloads.js`, toda a OficialData) e o envio de
Meus Arquivos (`Downloads.begin(botao, { modo: 'enviar', titulo, texto })`).

**Campo de arquivo:** `<x-campo-arquivo rotulo url chave codigo nome dica aceita="pdf|pdf,jpg" :obrigatorio>` +
`public/js/campo-arquivo.js`. Formulário montado no JavaScript: `CampoArquivo.montar(onde, { rotulo, url, chave,
aceita, limiteMb, obrigatorio, aoMudar(codigo, nome) })`, a partir do `<template data-campo-arquivo-modelo>` do layout
autenticado; `CampoArquivo.pronto(raiz)` antes de enviar o formulário. Cores da Ficha (`.a`) ou da OficialData
(`--ui-*`), com o mesmo CSS (`public/css/arquivo-andamento.css`). Mudar `downloads.js`/`downloads.css` pede
`npm run build`.

```blade
<link rel="stylesheet" href="{{ asset('css/arquivo-andamento.css') }}">   {{-- a tela carrega --}}
<x-arquivo-andamento />                          {{-- enviar: a folha enche --}}
<x-arquivo-andamento modo="ler" :tamanho="84" /> {{-- ler: a faixa passa e as linhas acendem --}}
```

- O quanto já subiu vem de `--aa-progresso` (0 a 1) no elemento ou num pai. Progresso real pede `XMLHttpRequest`:
  `fetch` não conta envio. Modelo pronto em `public/js/ficha-campo-pdf.js`. Subiu tudo: troque `data-modo` para `ler`.
- Cores: `color` (traço) e `--aa-cor` (o que acende). Movimento reduzido mostra a folha parada.
- É enfeite (`aria-hidden`): o texto ao lado, num `role="status"`, é quem conta o andamento.
- **Só para espera de minutos feita por nós.** Pedido parado em cartório por horas não leva animação: prometeria um
  trabalho que não está acontecendo. E a tela não recarrega de tempos em tempos, senão a animação pisca do começo.

### Filtro sem botão "Filtrar"

Tela com filtro AJAX aplica **na mudança do controle**, com debounce curto (250 ms) — não
tem botão "Filtrar". O dashboard de notas foi convertido em 2026-07-29 (botão removido).
Requisitos que vêm junto:

- **debounce** pra agrupar mexidas em sequência (competência inicial + final) numa requisição;
- **descarte de resposta velha** (contador de sequência ou `AbortController`) — sem isso a
  resposta lenta de um filtro antigo pinta dado errado por cima do novo;
- **spinner + dim** conforme acima, senão a tela parece não ter reagido ao filtro.

## Tabela Desktop

| Elemento | Classe/Estilo |
|----------|--------------|
| thead tr | `border-b border-gray-300` |
| th | `px-3 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50` |
| tbody | `divide-y divide-gray-100` |
| tr hover | `hover:bg-gray-50/50 transition-colors` |
| Texto principal | `text-sm text-gray-700` |
| Valor monetário | `text-sm font-semibold text-gray-900 text-right font-mono` |

## Badges — Cores Inline (hex obrigatório)

**IMPORTANTE:** Sempre usar `style="background-color: #hex"` + classe `text-white`. Nunca usar classes Tailwind de cor de fundo para badges.

```html
<span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
      style="background-color: #HEX">LABEL</span>
```

| Categoria | Variante | Cor hex |
|-----------|----------|---------|
| **Origem** | EFD | `#4338ca` (indigo-700) |
| **Origem** | XML | `#0f766e` (teal-700) |
| **Tipo operação** | Entrada | `#047857` (emerald-700) |
| **Tipo operação** | Saída | `#d97706` (amber-600) |
| **Modelo** | NF-e, CT-e, etc. | `#374151` (gray-700) |
| **Status** | OK | `#047857` (emerald-700) |
| **Status** | Divergente | `#d97706` (amber-600) |
| **Status** | Sem Mov. / Inativo | `#9ca3af` (gray-400) |
| **Código** | NCM, CFOP | `#4338ca` (indigo-700) |
| **Quantidade** | Contagem numérica | `#374151` (gray-700) |

## Paginação

| Elemento | Classe/Estilo |
|----------|--------------|
| Container | `border-t border-gray-300 px-4 py-3` |
| Info "Mostrando X–Y de Z" | `text-[10px] text-gray-500 uppercase tracking-wide` |
| Botão normal | `px-3 py-1.5 text-[10px] text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50` |
| Botão ativo | `text-[10px] font-bold text-white rounded` + `style="background-color: #1f2937"` |
| Botão disabled | `text-[10px] text-gray-400 bg-gray-100 border border-gray-200 rounded` |

## Mobile Cards

| Elemento | Classe/Estilo |
|----------|--------------|
| Container | `divide-y divide-gray-100` dentro do bloco branco |
| Card | `px-4 py-3` |
| Labels | `text-[10px] text-gray-400 uppercase` |
| Badges | Mesmos inline hex do desktop |
| Links de ação | `text-xs text-gray-600 hover:text-gray-900 hover:underline` |

### `.tabela-cards` — reflow automático de tabela em cards (preferido para listas)

Utilitário global em `resources/css/app.css` (fora do `@layer`, em `@media (max-width: 767px)`).
Abaixo de 768px cada `<tr>` vira um card e cada `<td>` uma linha rótulo→valor; no desktop a tabela
é idêntica ao normal. **Não duplica marcação** — mantém o mesmo DOM, então o JS de seleção/ordenação
e os testes de conteúdo continuam intactos (preferir a este padrão sobre marcação dupla
`hidden md:block` / `md:hidden` quando a tabela tem interação ou muitas colunas).

Uso:
1. adicionar a classe `tabela-cards` na `<table>`;
2. em cada `<td>` que deva exibir rótulo no card, colocar `data-label="Nome da coluna"` (o rótulo
   pode ser dinâmico, ex.: `data-label="{{ $formatarChave($header) }}"`);
3. deixar sem `data-label` a 1ª célula (vira título do card), checkbox, ações e `colspan` de estado
   vazio — essas ficam empilhadas sem rótulo.

O utilitário neutraliza larguras fixas de coluna (`w-40`, `max-w-[180px]`) no mobile. Requer
`npm run build` só na 1ª vez (o CSS já está no bundle). Tabelas financeiras densas (matrizes de
apuração) **não** usam este padrão — ficam em `overflow-x-auto` com scroll horizontal limpo.

🔴 **Célula com mais de um filho (corrigido em 2026-11-11).** No card a `<td data-label>` é uma linha
flex: `::before` com o rótulo à esquerda e os filhos da célula à direita. Até 11/11 os filhos levavam
`min-width: 0`, que os deixa encolher **abaixo do próprio min-content** — com dois filhos (valor +
sub-linha) a sub-linha virava uma coluna de poucos pixels e a palavra quebrava no meio: a chave
`processos_tjsp` saía *"proce / ssos_tj / sp"* na tela de perguntas derivadas. Hoje a célula tem
`flex-wrap` e os filhos usam `min-width: auto` + `margin-left: auto` + `overflow-wrap: break-word`:
quem não couber ao lado do rótulo cai inteiro para a linha de baixo, encostado à direita, e a quebra
dentro da palavra só acontece quando nem a linha inteira comporta (chave de acesso de 44 dígitos).

⚠️ **Não pôr piso em `rem`** (`min-width: 7rem` e parentes) nem `flex: 1 1 auto` nesses filhos: as duas
variantes foram medidas no mesmo dia e esticavam os chips curtos de estado (`EFD`, `NF-e`, `Saída`,
`Autorizada` em `/app/clearance/notas`) em barras de borda a borda.

## Links e Interações

| Elemento | Classe/Estilo |
|----------|--------------|
| Link em tabela | `text-gray-900 hover:text-gray-600 hover:underline` |
| Link de navegação | `text-gray-600 hover:text-gray-900 hover:underline` |
| Expand button | `text-gray-400 hover:text-gray-700 transition-colors` |

## Gerar relatório: botão único + modal canônico

**Padrão canônico (desde 2026-07-08; modal novo em 2026-12-23).** Toda tela com export usa **um** botão
`Gerar relatório` que abre um `x-modal-painel` (faixa azul, folha de baixo no celular). Nunca botões de
formato soltos. Telas: resultado do lote, Alertas, trilha da Equipe (atividade e membro), Clientes,
Participantes e Privacidade.

**Fluxo:** o modal mostra a miniatura do arquivo (capa do relatório ou planilha) com um selo do que sai
("1 PDF", "ZIP com 11 PDFs", "Planilha Excel"), os formatos como cartões de escolha e, quando vale, o
interruptor **Proteger com senha**. Quem baixa é o botão do rodapé. Os estados moram no próprio modal:
`escolha` → `gerando` (download direto) → `pronto` (fecha sozinho) · `fila` (resposta 202, arquivo grande)
→ `pronto em Meus Arquivos` · `erro` (com "Tentar de novo"). Animações param com `prefers-reduced-motion`.

### Componentes

| Componente | Papel |
|---|---|
| `<x-export-menu id titulo descricao senha>` | Botão `.auth-control` + `x-modal-painel`. `titulo` é o objeto ("Clientes"), `descricao` vira o subtítulo curto. `senha` liga o interruptor (some se o cartão marcado não aceita senha). Estado em `window.ExportMenu` (script inline, `@once`). |
| `<x-export-option format …>` | Um cartão. `format` = `pdf`\|`xlsx`\|`csv`\|`json`. `descricao` = uma frase curta do que vem dentro. `chip`, `acao`, `acao-pronta` trocam os rótulos padrão; `senha` aceita a senha do modal; `bloqueado` mostra o cartão tracejado que leva a Planos (formato fora do plano: item que explica vira caminho de upgrade); `situacao` = URL JSON do arquivo montado na fila. |

Com um cartão só (lote), a lista some e fica a ilustração.

### Dois modos de download do `<x-export-option>`

| Modo | Props | Quando |
|---|---|---|
| **GET** (iframe) | `path`, `query`, `extras`, `cliente-select` | Escopo vem dos filtros da tela (Alertas, trilha, lote, Privacidade). |
| **POST `ids[]`** | `post-path`, `ids-fn`, `vazio-msg` | Escopo é a **seleção** da grade. `ids-fn` = nome de `window.<fn>()` que devolve os ids. |

- Os dois passam por `window.Downloads` (`resources/js/downloads.js`) com `janela: false`: a trava e o
  cookie `od_download_<token>` (middleware `SinalizarDownload`) continuam, e o andamento aparece no modal
  em vez da janela global. `onAviso` recebe a resposta da fila e `onErro` o motivo, no lugar do toast.
- **Senha:** o interruptor lembra a escolha (`localStorage['od-export-senha']`), mostra o documento da
  empresa própria (`SenhaPdf::documento()`) com "Copiar", e sem CNPJ fica desligado com o aviso "Sem CNPJ
  da empresa, sai sem senha." e o atalho "Cadastrar".
- **ZIP do lote:** `Resultado::agendar` grava `relatorio.feitos/total` a cada PDF; a rota
  `GET /app/consulta/lote/{id}/baixar/situacao` devolve `{status, feitos, total, senha}`. O modal e o
  botão da tela contam "Gerando 4 de 11" e viram "Baixar ZIP" quando fica pronto, inclusive depois de
  navegar e voltar.
- Interação por onclick inline e `window.ExportMenu` inline: imune ao cache de 1 h dos `public/js/*`.
- **Ícone e tinta por formato** (hex inline): PDF folha `#b91c1c`, XLSX grade `#047857`, CSV linhas
  `#1d4ed8`, JSON chaves `#6d28d9`. Rótulos curtos: PDF, Excel, CSV, JSON.

> **Armadilha Blade (design system de componentes):** nunca escrever uma tag `<x-algo>` **literal** em
> comentário (`//`, `{{-- --}}`, dentro de `@php`/`<script>`) — o Blade a compila como componente real e
> quebra a view. `compileString()` não detecta; o gate é **compilar + `php -l` + render HTTP**. Grep de
> defesa: `grep -rn "//.*<x-" resources/views/`.

## Sidebar — Arquitetura da informação

A sidebar autenticada segue cinco domínios, nesta ordem:

- `Painel`: visão geral, arquivos e status operacional; Alertas permanece como ação fixa da marca.
- `Consultas`: produtos transversais — consulta avulsa e monitoramento recorrente de CNPJ.
- `Direito`: monitoramento processual, acervo, prazos, vigilância, cálculos e cobertura de tribunais.
- `Fiscal`: notas, importações, Clearance e Inteligência Fiscal (BI, resumo e score).
- `Cadastros`: empresa, clientes e participantes.

`Direito` é expansível e nasce aberto para advogado; `Fiscal` nasce aberto para contador; a visão
imobiliária começa com os dois blocos especializados recolhidos. Isso é empacotamento visual, não
permissão: deep links autoabrem a seção e nenhum destino é removido. Ao criar uma tela, primeiro
definir seu domínio; não promover fluxos internos a seções ou wrappers intermediários.

## Gráficos (ApexCharts)

| Elemento | Valor |
|----------|-------|
| Cor de barras (série única) | `#374151` (gray-700) |
| Grid | `borderColor: '#e5e7eb'` (gray-200) |
| Donut (multi-categoria) | `['#374151','#047857','#d97706','#dc2626','#7c3aed','#0891b2','#ea580c','#65a30d','#db2777','#4f46e5']` |
| Labels de gráfico | `text-[10px] font-semibold text-gray-400 uppercase tracking-wide` |

## Alertas

| Elemento | Classe/Estilo |
|----------|--------------|
| Container | `bg-white rounded border border-gray-300 p-4` |
| Borda lateral colorida | `border-l-4` + cor contextual (danger: `border-l-red-500`, warning: `border-l-amber-500`, info: `border-l-blue-500`) |
| Texto | `text-sm text-gray-700` |

## Views já convertidas (referência)

- `autenticado/importacao/efd-nota.blade.php` — detalhe da nota fiscal
- `autenticado/notas-fiscais/index.blade.php` — listagem de notas
- `autenticado/catalogo/index.blade.php` — catálogo de produtos
- `autenticado/bi/index.blade.php` + `public/js/bi.js` — BI Fiscal dashboard
- `autenticado/dashboard/index.blade.php` — Dashboard principal
- `autenticado/clearance/index.blade.php` — Clearance Dashboard
- `autenticado/clearance/notas.blade.php` + `public/js/clearance-notas.js` — Clearance Verificar Notas
- `autenticado/clearance/buscar.blade.php` + `public/js/clearance-buscar.js` — Busca avulsa de DF-e
- `autenticado/resumo-fiscal/index.blade.php` — Resumo Fiscal

**Padrão de exportação (botão único → modal)** aplicado em: BI Fiscal, Catálogo de Itens, Resumo Fiscal,
Alertas (central), Clientes, Participantes e Clearance (resultado do lote). Componentes: `resources/views/components/export-menu.blade.php`,
`export-option.blade.php`, `export-grupo.blade.php`.

- [x] Rótulo vigente: **Gerar relatório**, também nos botões avulsos CSV/Excel/PNG. `export-menu` normaliza rótulos/títulos legados e aceita slot `icone`. Preservar formatos, filtros, seleção e senha; não perguntar vertical na consulta PDF, que segue a visão ativa e os dados aplicáveis existentes.

## Views pendentes de conversão

Não há uma frente ampla de conversão aberta. A dívida visual autenticada foi fechada em
2026-04-15; novas entradas aqui exigem regressão específica reproduzida, não uma varredura genérica.

## Log de progresso

- 2026-12-28 | Pessoas agrupa vínculos por partida e a Ficha apresenta a origem abaixo da identidade.

- 2026-12-28: Quadro, painéis e telas da investigação usam os botões `od*`; no celular, Histórico e Todos os pedidos viram botão só de ícone para o título da tela não cortar.
- 2026-12-25: Favicon legível em aba escura. `x-favicon` (SVG que acompanha o tema do navegador + PNG de 32 px) em todas as telas; haste do i preenchida nos `oficialdata-icon-*.png`, que era vazada e sumia no escuro; ícones da raiz trocados para o Pingo do i.
- 2026-12-25: Marca Pingo do i nas telas. Archivo no lugar da Inter, cores do design system da marca nos tokens antigos (claro e escuro grafite), símbolo novo no lockup, favicon e menus. PDFs seguem com suas famílias.

- 22/12/2026 | Componente de preço compartilhado nas gavetas, com botões, aviso e barra da cota.

- 20/12/2026 — Compartilhado o selo de cota nas listas e ofertas de consulta, com leitura em claro e escuro.

- 2026-12-15: campo de arquivo único (`x-campo-arquivo`) na OficialData (e-Protocolo, usucapião) e na Ficha; folha `baixar` na janela de download e `enviar` em Meus Arquivos.
- 2026-12-15: `<x-arquivo-andamento>`, a folha animada de envio e leitura de arquivo. Conferida em claro e escuro, 1100 e 390 px.

- 2026-12-09 — O alternador global revela o novo tema em 400 ms a partir do centro do botão. Movimento reduzido, navegadores sem View Transitions e sincronização automática aplicam o tema imediatamente.

- 2026-11-20 — `x-modal-rolagem` aceita `data-mp-rodape`: pílula sobe acima do rodapé fixo; aplicado ao drawer da investigação completa. Revisão em página isolada 1280/390 px claro/escuro.

- 2026-10-14 — “Gerar relatório” padronizado; botão/modal compartilhado revistos em lista/ficha de cliente e resultado, desktop/celular claro/escuro com teclado/hover e sem overflow. [Evidências](../../produtos/consulta-cnpj/resultado-mesa-editorial.md#prévia-do-documento-e-perfil-automático--14102026).

- 2026-10-11 — Telas 4xx/5xx redesenhadas, ações redundantes removidas, recarga com seta circular e marca sem texto repetido; revisão desktop/celular claro/escuro e testes de contato/permissão aprovados.

- 2026-10-07 — Rede Oficial aprovada para lote de consultas, com Inter, ambos os temas, teclado e movimento reduzido; exceção documentada em progresso-card.md.

- [x] 2026-10-05 — Landing e páginas públicas usam tokens de tema nos estilos locais de Preços, Dúvidas, Soluções, Conteúdos e Sobre; CTAs azuis com texto branco, cookies, links legais e formulário de remoção acompanham o modo escuro. Revisão light/dark em 1440/390 px, foco de teclado, FAQ e persistência do tema; build, Pint e 64 testes/874 asserções aprovados.

- 2026-10-04 — `/precos` e rodapé público padronizados em Inter, incluindo preços e nomes dos planos; travessão dos cards mantido.

- 2026-10-03 — Modo escuro liberado para todos: removido gate de admin/host da API no prepaint e no alternador; preferência e sincronização continuam centralizadas.

- 2026-10-03 — Preferência por Inter e leitura fácil registrada em `AGENTS.md` e `CLAUDE.md` para próximas tarefas; PDFs permanecem fora da migração web.

- 2026-10-03 — Modo escuro alinhado aos neutros da API: superfícies, sidebar, bordas, texto de ação, foco e tabelas; corrigidos seletor de visão claro e fundos sólidos em modais, catálogo, investigação e tour. Corrigida a descrição do gate e dos locais do alternador conforme o código atual.
- 2026-10-03 — Inter padronizada na interface web, login, site público, documentação de API e erros, com arquivos locais normal/itálico, números tabulares em tabelas e exceções editoriais/documentais explícitas.

- 2026-09-30 — Indicador "↓ Role para ver mais" extraído para `x-modal-rolagem` (contrato `data-mp-corpo`), colado no rodapé (âncora fora da área rolável) e estendido a cobertura, investigação, admin, leitor legal e monitorar-do-card; a consulta perdeu o aviso próprio.
- 2026-09-30 — Aviso flutuante (`showToast`, `public/js/toast.js`) redesenhado: cartão na cor da superfície (claro/escuro), ícone SVG em círculo suave na cor do tipo, X discreto e barra de tempo restante que pausa com o mouse em cima. Pilha abaixo da topbar (72px) e largura cheia no celular. Saiu a cor Tailwind de fundo (`bg-blue-500` etc.). O estilo é injetado pelo próprio `toast.js`, então os 4 layouts que o carregam (área logada, login, landing, legado) mudam juntos. API inalterada: `showToast(msg, tipo, duração)`.
- 2026-09-29 — Cabeçalho de modal virou peça única: `x-modal-cabecalho` (+ `x-modal-cabecalho-estilos` para markup montado à mão, classes `.mc-*`). Usam: `x-modal-painel`, `x-modal`, admin (confirmar ação, anonimizar), `consulta/fontes` (corrigir CPF, excluir plano, sem alvo, aviso), `consulta/nova` (carrossel), expansão de páginas, exclusão de arquivo, checkout aprovado; investigação e `modal-cobertura` alinhados por CSS. Fora de propósito: overlay de download, preview/leitor legal, Ctrl+K, cookies, tooltip do lote e paywall do BI.
- 2026-09-29 — `x-modal-painel` ganhou o cabeçalho do "Cotar monitoramento" em TODO modal (título 18/20px, X de 44px com borda, alça no celular, cantos 16/12px; `rotulo` opcional em caixa-alta acima do título); `x-modal` segue o mesmo cabeçalho. Novo `x-icone-fonte` (logo do órgão/placa de sigla do catálogo) no slot `icone` do `x-card-retratil`, usado nos cards de fonte do resultado; nesses cards o título passou a texto cheio e todo card com resposta nasce aberto. Card de identificação do alvo: status subiu para a linha do tipo e o resumo textual + regime/consultado em saíram.
- 2026-09-09 — Removido o badge de status durante a espera em consultas, Clearance e detalhes de importação EFD/XML; o cartão de progresso continua acompanhando a operação.

- 2026-09-07 — O card **Relacionamento & Movimentação Fiscal** de `/app/consulta/lote/{id}` passou
  a usar o `<x-card-retratil>`, o mesmo envelope das fontes que ficam logo acima dele. Era um
  `<details>` próprio com "Ver movimentação ⌄" (seta em caractere, sem `.detalhe-chevron`) — a 5ª
  cópia do padrão retrátil e a única fora do contrato de toggle. Junto: paleta `slate-*` → `gray-*`
  (o tema escuro remapeia as duas, mas o DS tem uma só), rótulos saíram de `text-slate-400` (2,5:1)
  para `text-gray-600`, cabeçalho de tabela virou `bg-gray-50 text-sm font-semibold text-gray-600`,
  raio de estrutura voltou a 4px, o bloco de Crédito tributário ganhou o recuo que não tinha (nascia
  encostado na borda do card) e a cor do papel da contraparte virou token `--ui-tint-*-text` — o
  teal de "Cliente" em hex fixo dava ~2,4:1 no tema escuro. E **sem nota no acervo o card inteiro
  some**: "sem movimentação" não é achado, é caixa vazia ocupando a dobra logo abaixo da fonte que
  o cliente acabou de pagar. O silêncio já valia para alvo PF; passou a valer sempre, e a regra é
  da própria partial — tela nova que incluir o card não precisa lembrar de barrar.
- 2026-09-03 — `/app/suporte` ganhou cabeçalho navy, formulário com hierarquia e estados de campo
  acessíveis, contexto de erro legível e cards laterais de canais e orientação responsiva.
- 2026-09-03 — Tema claro/escuro global com prepaint sem flash, preferência persistente,
  sincronização entre sidebar/dashboard/perfil e cobertura dos shells público e autenticado.
- 2026-08-31 — Criado `<x-proximos-passos>` e aplicado a resultados de consulta/clearance,
  perfis de cliente/participante e detalhes de importação EFD/XML. Ações destrutivas passaram a
  ter faixa separada.
- 2026-08-30 — Ficha responsiva de resultado substituiu tabela desktop + ficha mobile; tipografia
  de leitura subiu para 14 px, estados ficaram por extenso, chevrons deram lugar a ações textuais e
  comprovante oficial virou botão primário navy com alvo de toque móvel.

- 2026-08-20 — `<select>` parou de ser forçado ao tamanho canônico quando declara o próprio `py-*`
  + tamanho de fonte, e toda a área autenticada passou a desenhar a seta com `appearance: none`
  (única forma de o select respeitar `line-height` e casar com o input ao lado). Helper
  `alinharSelectComInputs()` de `public/js/consulta-fontes.js` removido; 4 selects de
  `/app/consultas` alinhados ao campo de busca. Ver "quem declarou, manda".
- 2026-08-16 — Documentado o lockup OficialData compartilhado e corrigido o estado da conversão
  visual autenticada.


## Log — máscaras e validação de formulários (2026-10-12)

- [x] Máscaras compartilhadas em `public/js/mascaras-formulario.js`, carregadas pelos layouts público, auth e autenticado: telefone, CPF, CNPJ alfanumérico, CEP e OAB; campos dinâmicos/SPA, digitação, colagem e autofill. Campos livres preservam texto livre.
- [x] `TelefoneBr` aplicado ao cadastro (etapas e envio), perfil, admin, clientes, participantes e edição da investigação: DDD existente, fixo de 10 dígitos ou celular de 11 começando com 9; aceita +55 completo, sem adivinhar dígitos. CEP manual validado nesses cadastros. Dados importados mantêm contrato próprio.
- [x] Cadastro no Chromium em 390/1440 px, claro/escuro: máscaras, foco e ausência de overflow; colagem +55, DDD 55, edição no meio, excesso de dígitos e inputs dinâmicos. Testes: `TelefoneCadastroTest`, `TelefoneFormularioTest`, `TelefoneBrTest` e `mascaras-formulario.test.mjs`. Revisão visual concentrada no cadastro; demais telas não tiveram revisão visual individual.
- 2026-10-12 — Fechada a falha que aceitava telefone apenas como texto; cadastro preexistente inválido não foi corrigido por inferência.
