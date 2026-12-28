---
status: em-andamento
atualizado: 2026-12-28
owner: Felipe
tags: [produtos, monitoramento-processos]
---

## Estúdio de Processos

- [x] 28/12/2026 | Carregamento sem pulo no celular. O cartão da carteira tem altura fixa (partes em até duas linhas, tribunal encurtado antes do CNJ, no máximo dois selos de origem e "+N", último ato numa linha). A agenda reserva a linha de cada compromisso com a altura do botão de concluir e a espera usa o mesmo controle de páginas, inerte. Em Movimentações, a ação de prazo fica sozinha na primeira linha. A entrada pelo menu do Estúdio desenha as abas, os botões e o concluir de hoje.

- [x] 27/12/2026 | Ações, filtros e escala tipográfica seguem o Padrão do Sistema do Estúdio.

- [x] 24/12/2026 | Carteira por pessoa. A carteira guarda o que a consulta acha; seguir é escolha. "Todos" mostra o total e quantos estão em Seguindo, "Avulsos" virou "Sem Pasta" e o título diz "N processos, M Seguindo". O seletor tem a seção Pessoas (cliente ou participante com processo visível, o mesmo documento vira uma pessoa só, oito à vista e "Ver Todas", "Sem Pessoa" no fim); o filtro `pessoa` (`cliente:ID`, `participante:ID` ou `nenhuma`) é conferido contra a conta. A ficha da pessoa nasce sozinha quando o processo é criado ligado a cliente ou participante de documento válido, ou ganha esse vínculo (consulta, vínculo manual, carteira da OAB, monitorar por número; eventos `created`/`updated` do `Processo`, depois do commit, chamando `AcervoInvestigativo::registrarParteDoProcesso`, origem `processo`), e "Abrir Ficha" leva a ela. Os processos antigos entram por `AcervoInvestigativo::preencherFichasDaCarteira($conta)`, idempotente.

- [x] 22/12/2026 | A carteira mostra tribunal e número separados por vírgula. As inscrições da movimentação ficam em linhas próprias. A agenda identifica compromissos sem hora marcada.

Log 22/12/2026 | A revisão dos separadores inclui a visão geral, a carteira, as movimentações, os prazos, os alertas, a trilha e o quadro, nos dois temas.

- [x] 22/12/2026 | O Quadro abre a gaveta larga ao lado do mapa. No celular ela sobe pela base da tela. Trilha, Docs, Notas, Prazos e Ficha ficam em uma linha, com acesso à página completa no rodapé.

Log 22/12/2026 — Ao ler um ato ou abrir um formulário, o painel dá lugar à gaveta menor. Fechar restaura a aba e a posição no processo. Esc no painel devolve o foco ao cartão e retira o número do processo do endereço.

- [x] 22/12/2026 | Ver um Item reúne detalhes e seletores. Registrar atende aos formulários, filtros e confirmações. Começar abre uma pasta nova ou uma inscrição da OAB.

Log 22/12/2026 — Processos usa os selos e os botões dos modos do Estúdio. O teste cobre concluir um compromisso, salvar uma anotação, cancelar a exclusão e criar uma pasta.

- [x] 22/12/2026 | As janelas de Processos usam a gaveta menor do Estúdio. O corpo rola e o botão de envio permanece no rodapé, ligado ao formulário. Erros do servidor aparecem junto aos campos.

Log 22/12/2026 — A escolha de quadros usa lista e prévia em sequência. Voltar mantém a busca. A navegação pelo teclado, o foco nos formulários e os filtros usam o mesmo componente da ficha.

- [x] 21/12/2026 | **Adicionar por CNJ** e **Verificar cobertura e preço** da busca sem resultado abrem [Adicionar Alvo](../investigacao/README.md#adicionar-alvo) no tipo Processo. A prévia explica o número. Só a confirmação com nome da pasta e valor chama [lote-cnj](colar-varios-cnj.md). Se a cópia automática falhar, a gaveta mantém o número selecionado para copiar.

- [x] 20/12/2026 — Alertas, responsáveis e quadros seguem a [identificação de fichas do Estúdio](../../plataforma/design-system/README.md#identificação-de-fichas-no-estúdio) em celular e desktop. A inscrição da OAB identifica uma pessoa mesmo quando o nome do titular está ausente.

Log 20/12/2026 — Os grupos do quadro só recebem o tipo do cadastro vinculado quando o nome corresponde e o tipo é consistente. Outros polos e homônimos ambíguos conservam o marcador de quadro. Alertas continua exibindo apenas o final do documento.

- [x] 20/12/2026 — **OAB e Alertas**, carteira, quadros e fichas seguem o [padrão de nomes e documentos](../../plataforma/design-system/README.md#nomes-e-documentos-no-estúdio) para titulares, partes, clientes e responsáveis.

Log 20/12/2026 — Duas vigilâncias com o mesmo nome exibido e finais de CPF diferentes mantêm seus filtros separados. O número da inscrição, o texto dos atos e as chaves de agrupamento são preservados.

- [x] 20/12/2026 — Em **OAB e alertas**, a tabela vira cartões quando a área útil tem até 700 px. Cada grupo mostra quantos acompanhamentos estão ativos, pausados ou encerrados. **Configurar avisos** abre as preferências gerais. O cadastro de OAB continua no Estúdio e os links de gestão abrem **Minhas OABs** ou **Vigilância de partes**.

Log 20/12/2026 — A lista mostra os estados escolhidos para a OAB ou o tribunal e o grau da vigilância, com apenas o final do CPF ou CNPJ. O total abre a carteira pelo vínculo da inscrição ou da vigilância e distingue partes homônimas no mesmo tribunal e grau.

- [x] 20/12/2026 — **OAB e alertas** fica junto de **Quadro** em todas as telas do Estúdio de Processos. O sino e o texto permanecem visíveis enquanto as demais abas rolam. Até 374 px o rótulo é **Alertas**. No painel e no Acervo, quem tem acesso ao Estúdio pode abrir `/app/processos/studio#alertas` direto pela barra de abas.

Log 20/12/2026 — Conferidos o acesso por teclado e toque, a volta para Prazos e os temas claro e escuro. O link do painel e do Acervo abre a página completa. As demais abas preservam a navegação SPA.

- [x] 20/12/2026 — O topo de Processos indica a seção à esquerda, como em **Início › Processos › Prazos**, e mantém **Buscar processos** e o tema à direita. A busca e a trilha oferecem retorno à tela anterior. As abas rolam na horizontal em telas estreitas e **OAB e alertas** fica acessível ao lado delas.

Log 20/12/2026 — **Início** volta à entrada do Estúdio e **Processos** abre a visão geral do módulo. Busca e trilha preservam o histórico de navegação.

Log 20/12/2026 — Conferidos busca, volta, carteira, trilha, prazos e OAB em seis tamanhos nos dois temas, inclusive em 1.024 × 575.

- [x] 20/12/2026 — Processos conserva 1.580 px de largura máxima. A carteira adapta as colunas à largura disponível depois de fixar o menu.

Log 20/12/2026 — Verificadas a carteira e a agenda com menu fixo em cinco larguras de notebook.

- [x] 20/12/2026 — A visão geral abre com “Processos” e atalhos para itens não lidos e compromissos de hoje quando houver. Minha carteira mantém a contagem.

Log de 20/12/2026 — Visão geral, carteira, agenda e OAB usam as margens do Estúdio. A agenda mantém o aviso de prazos.

- [x] 20/12/2026 — A carteira, a agenda, a caixa, a trilha, os documentos e os quadros usam o [seletor compartilhado](../../plataforma/sidebar.md#navegação-do-estúdio).

Log 20/12/2026 — Validados o total de páginas da caixa, a troca de página no seletor de quadros e o cabeçalho com tema.

- [x] 20/12/2026 — No quadro de Processos, clicar fora do painel lateral fecha a trilha. A seleção de outro processo e o arraste do quadro continuam disponíveis.

Log de 20/12/2026 — Regressão do Estúdio de Processos em seis tamanhos nos temas claro e escuro.

- [x] 20/12/2026 — A rota `/app/processos/studio` abre o piloto para o titular administrador com acesso a Processos. O menu do Estúdio, a barra lateral administrativa, o topo de Processos e o Ctrl+K abrem a tela. O painel atual permanece acessível.
- [x] 20/12/2026 — Quadros da carteira permite escolher a parte, conferir os processos e abrir o painel no quadro ou a trilha completa. A aba OAB e alertas fica no topo de Processos e mantém o endereço `#alertas`.
- [x] 20/12/2026 — O Estúdio mantém a sigla junto à marca do tribunal e identifica as origens por texto e ícone. Os cartões do quadro destacam a primeira parte do polo oposto quando o polo do nome central é conhecido. O painel lateral preserva a identificação dos dois polos.

A carteira envia apenas as marcas dos tribunais presentes, com o recorte de `LogoTribunal` e as imagens locais de `LogoMiniatura`. Uma marca ausente ou indisponível dá lugar ao ícone de tribunal. A [marca oficial da OAB](https://www.oab.org.br/institucionalinstituicao/marcaoficial) usa o [arquivo da OAB Nacional](https://s.oab.org.br/imagens/marcas-oab/oab/positiva/2x/oab-nc.png) salvo em `public/images/orgaos/oab-nacional.png`. Ela identifica a inscrição. O canal de publicação continua identificado como DJEN.

O seletor de quadros reúne o cadastro vinculado e as partes dos polos ativo e passivo identificados por `PolosProcesso`. A apresentação usa `TextoOficial` para nomes em caixa alta, `PolosDoCabecalho` para separar o papel processual e `TextoProcessual` para encurtar a classe, o assunto e a unidade sem alterar o cadastro. Cada processo aparece uma vez por nome, mesmo se o nome se repetir no mesmo polo. Quando faltam cadastro e polos, o CNJ identifica o quadro individual. A classe ou o tribunal dão o título. A busca por parte, CNJ, tribunal, classe, assunto ou unidade abrange toda a carteira. Em Lista, ela fica restrita ao quadro aberto. Cada painel mostra até 30 itens por página. Detalhes exibe os nomes completos, o assunto e as origens disponíveis.

Log 20/12/2026 — O seletor e a lista compartilham a prévia dos processos. Links diretos para `#quadro` e `#alertas` funcionam também ao mudar de endereço na mesma aba. O teste `tests/Browser/estudio-processos.mjs` cobre busca, painéis, abertura de trilha e acesso à OAB nos dois temas.

A Visão geral mostra a agenda, a próxima providência e até cinco atos para ler. No computador, a altura disponível define quantos itens cabem na carteira e nas listas da agenda. O quadro agrupa nomes da carteira para investigação. A coincidência de nomes precisa de conferência. O painel lateral e o endereço `#trilha/{id}` usam a mesma trilha com abas de atos, documentos, anotações, prazos e dados.

A carteira mantém os vínculos de `processo_pasta_itens`. Mover a partir de uma pasta solta só esse vínculo. Em Todos, quem está em uma pasta troca de pasta e quem já está em várias recebe mais uma. Avulsos remove os vínculos das pastas da conta. Excluir uma pasta preserva processos, prazos e monitoramentos. A ficha de origens distingue OAB, descoberta por vigilância, vigilância vinculada à parte no mesmo tribunal e grau, correspondência por nome e identificação por documento ou CNJ. As tabelas da descoberta são opcionais.

A caixa unifica as publicações do DJEN e movimentações visíveis do tribunal. Publicações repetidas em duas OABs têm uma entrada por processo e ID nacional. A trilha também exibe o histórico e os atos internos. A leitura explícita prevalece sobre a visita ao processo e não altera o envio de avisos. `AtosEstudio` aplica a mesma trava comercial de `LinhaDoTempoProcesso` ao resumo, ao detalhe e à associação de um ato com uma nota ou compromisso. A página de atos tem cem itens. O texto integral é carregado quando aberto. Busca e filtros da caixa e da trilha atuam antes da paginação, sobre todas as prévias visíveis. A trilha também pesquisa o texto das anotações vinculadas. A ficha atual continua disponível para os demais serviços e marcos do processo.

A agenda separa as datas de `AgendaPrazos` dos compromissos manuais. O início de prazo e a audiência informados pelo tribunal são de leitura. A equipe pode criar compromissos, remarcar por arraste com confirmação, concluir e desfazer. Datas e horas manuais usam São Paulo e ficam no Estúdio. A agenda externa `.ics` e o cálculo dos prazos oficiais não mudaram.

A busca local usa apenas o acervo. Nome ou documento seguem pelo formulário existente de seleção de fontes e cotação, com preenchimento de uso único na sessão. O CNJ passa por `verificar-cobertura` e confirmação antes de `monitorar`. OAB usa o cadastro existente e seus limites. Alterações de cobertura, vigilância e canais de aviso usam as telas de gestão atuais. Abrir o Estúdio não agenda consulta nem faz cobrança.

### Leitura paginada de Processos

- [x] 20/12/2026 — A abertura transfere a equipe elegível, os indicadores, o destaque, até cinco atos, as contagens da semana, a página do dia e a próxima providência. Só seguem os cabeçalhos dos processos que aparecem nesses itens. O código da trilha, da carteira, da caixa, da agenda e do quadro é carregado por seção.

A entrada e as leituras a seguir exigem o titular administrador da conta com a permissão de Processos. As respostas são privadas e não usam o cache HTTP. Os caminhos abaixo são relativos a `/app/processos/studio`. As consultas POST enviam filtros e identificadores no corpo. Elas fazem somente leituras locais.

| Leitura | Conteúdo |
|---|---|
| `GET /resumo` | Atualiza os indicadores e o recorte inicial depois de uma alteração. |
| `POST /carteira` | Processos e últimas movimentações da página, totais, pastas e tipos de origem. Para distinguir CPF de CNPJ no filtro de origem, basta o comprimento do documento. As páginas seguintes dispensam os totais globais e o seletor de processo dispensa os atos. |
| `GET /filtros` e `GET /fontes` | Opções disponíveis na conta e acompanhamentos em páginas de 25, com contagens sobre todos os vínculos. O ID positivo identifica a OAB e o negativo identifica a vigilância. A vigilância exibe apenas o fim do documento. Cada página de OAB obtém os totais de vínculos visíveis em uma agregação. Cada página de partes reúne as descobertas com os vínculos por cadastro, tribunal e grau sem contar duas vezes o mesmo processo. |
| `GET /atos` e `POST /atos` | Consulta de ato, caixa ou trilha. O contexto traz os vínculos dos atos exibidos. A deduplicação do DJEN e a trava comercial valem antes da busca e da paginação. |
| `GET /{processo}/detalhes` | Anotações e compromissos em páginas independentes de 20. Com `ato`, a resposta contém o documento escolhido, o ato anterior visível e os vínculos daquela movimentação. |
| `GET /agenda` e `GET /{processo}/compromissos/{id}` | Resumo, calendário, semana de até 70 itens por página e lista do mês. A observação é lida na abertura do compromisso. Datas do tribunal conservam os identificadores da agenda. |
| `POST /quadro` | Seis processos por página do quadro. Os grupos e a lista de processos paginam separadamente. Abrir uma seleção pelo ID localiza a página mesmo quando o cartão ainda não chegou ao navegador. |

O navegador identifica processos pelo ID persistido, inclusive na seleção entre páginas e ao voltar de um link direto. A referência de uma movimentação inclui o processo. Cada leitura pode ser reutilizada em até 20 segundos, com limite de 12 respostas. Alterações invalidam essas páginas. Ao trocar de seção, a resposta antiga perde o direito de substituir o conteúdo. A falha de uma leitura oferece uma nova tentativa na seção afetada.

### Medição da abertura

Amostras sintéticas em banco isolado com 4, 100 e 1.000 processos. Cada processo recebeu quatro movimentações, uma anotação e um compromisso. O conjunto inclui pastas, favoritos, OAB e atos históricos. As duas versões usam a interface de OAB e alertas do #649. Cada célula é a mediana de sete rodadas com o cache da aplicação limpo ou em repetição imediata.

O tempo de PHP inclui SQL. O pico é o aumento de memória durante a requisição. Os tamanhos são anteriores à compressão. O Chromium local reproduziu as respostas com a duração medida no Laravel. A cada rodada alternou-se a versão inicial, limpando o cache HTTP e os dados locais antes da abertura fria. As colunas JS e Uso medem o tempo de script e a estimativa de tempo até a primeira providência ou movimentação visível em 1.440 px.


| Tela | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) | JS (ms) | Uso (ms) |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| Processos | 4 | frio | 42 → 39 | 41,5 → 40,1 | 461 → 444 | 22,7 → 9,0 | 82,5 → 53,5 | 706,0 → 704,7 |
| Processos | 4 | quente | 39 → 31 | 35,5 → 27,4 | 461 → 418 | 22,7 → 9,0 | 18,9 → 18,1 | 308,9 → 420,1 |
| Processos | 100 | frio | 42 → 39 | 105,9 → 71,4 | 1688 → 451 | 294,0 → 10,5 | 49,8 → 34,1 | 907,3 → 706,2 |
| Processos | 100 | quente | 39 → 31 | 74,0 → 49,6 | 1688 → 425 | 294,0 → 10,5 | 83,3 → 42,1 | 504,1 → 419,5 |
| Processos | 1000 | frio | 42 → 39 | 319,9 → 67,1 | 14311 → 464 | 2277,7 → 13,4 | 150,7 → 30,4 | 1516,6 → 927,1 |
| Processos | 1000 | quente | 39 → 31 | 293,7 → 51,8 | 14311 → 438 | 2277,7 → 13,4 | 88,1 → 19,2 | 952,5 → 538,7 |

Leituras das seções na primeira versão paginada. As medições seguintes de Carteira e Fontes ficam na seção sobre o filtro de origem. Atos e Trilha conservam o GET legado de 100 itens. As outras leituras foram criadas nesta etapa e os pares mostram cache frio / quente. A primeira página da carteira inclui totais e pastas. A próxima solicita só os processos. A amostra com quatro processos repete a primeira página sem os totais.

| Leitura | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) |
|---|---:|---|---:|---:|---:|---:|
| Atos | 4 | frio | 9 | 12,8 → 14,2 | 138 → 145 | 8,4 → 6,9 |
| Atos | 4 | quente | 9 | 11,2 → 12,0 | 138 → 145 | 8,4 → 6,9 |
| Atos | 100 | frio | 9 | 24,8 → 25,6 | 362 → 371 | 69,4 → 57,6 |
| Atos | 100 | quente | 9 | 22,4 → 20,3 | 362 → 371 | 69,4 → 57,6 |
| Atos | 1000 | frio | 9 | 33,4 → 33,6 | 368 → 377 | 69,7 → 58,0 |
| Atos | 1000 | quente | 9 | 30,9 → 31,8 | 369 → 377 | 69,7 → 58,0 |
| Trilha | 4 | frio | 10 | 15,6 → 14,1 | 134 → 138 | 2,8 → 2,3 |
| Trilha | 4 | quente | 10 | 15,3 → 12,1 | 134 → 138 | 2,8 → 2,3 |
| Trilha | 100 | frio | 10 | 23,6 → 24,2 | 134 → 138 | 2,8 → 2,3 |
| Trilha | 100 | quente | 10 | 22,6 → 16,8 | 134 → 138 | 2,8 → 2,3 |
| Trilha | 1000 | frio | 10 | 15,4 → 19,6 | 134 → 138 | 2,8 → 2,4 |
| Trilha | 1000 | quente | 10 | 13,6 → 15,1 | 134 → 138 | 2,8 → 2,4 |
| Carteira | 4 | frio / quente | 30 | 35,4 / 29,1 | 248 | 5,2 |
| Carteira | 100 | frio / quente | 30 | 57,0 / 53,0 | 566 | 24,7 |
| Carteira | 1000 | frio / quente | 32 | 83,4 / 83,9 | 3529 | 24,8 |
| Carteira sem totais | 4 | frio / quente | 20 | 23,8 / 22,9 | 222 | 5,1 |
| Carteira sem totais | 100 | frio / quente | 20 | 27,6 / 23,4 | 396 | 24,6 |
| Carteira sem totais | 1000 | frio / quente | 20 | 41,4 / 35,3 | 442 | 24,7 |
| Detalhes | 4 | frio / quente | 24 | 27,2 / 26,2 | 185 | 2,2 |
| Detalhes | 100 | frio / quente | 24 | 24,1 / 21,1 | 185 | 2,2 |
| Detalhes | 1000 | frio / quente | 24 | 28,3 / 22,8 | 185 | 2,2 |
| Caixa com contexto | 4 | frio / quente | 21 | 55,2 / 37,2 | 217 | 9,7 |
| Caixa com contexto | 100 | frio / quente | 21 | 37,2 / 35,8 | 708 | 83,0 |
| Caixa com contexto | 1000 | frio / quente | 21 | 59,5 / 59,8 | 1280 | 111,4 |
| Agenda mensal | 4 | frio / quente | 11 | 37,9 / 48,4 | 154 | 1,9 |
| Agenda mensal | 100 | frio / quente | 11 | 16,3 / 15,9 | 343 | 13,6 |
| Agenda mensal | 1000 | frio / quente | 11 | 25,6 / 23,8 | 461 | 21,0 |
| Fontes | 4 | frio / quente | 15 | 20,5 / 18,4 | 151 / 152 | 0,2 |
| Fontes | 100 | frio / quente | 15 | 18,8 / 19,0 | 555 | 0,2 |
| Fontes | 1000 | frio / quente | 17 | 54,6 / 50,5 | 3519 | 0,2 |
| Quadro de Processos | 4 | frio / quente | 19 | 24,3 / 21,8 | 203 | 1,8 |
| Quadro de Processos | 100 | frio / quente | 19 | 31,1 / 29,1 | 604 | 3,0 |
| Quadro de Processos | 1000 | frio / quente | 23 | 124,2 / 140,9 | 2522 | 7,9 |

Com 1.000 processos, o HTML inicial encolheu de 2.332.409 para 13.679 bytes (−99,4%). O pico adicional com cache quente caiu de 14.311 para 438 KiB (−96,9%) e o tempo do servidor passou de 293,7 para 51,8 ms (−82,4%). Na primeira visita, o JS e o CSS somaram 218.276 bytes em vez de 351.648. As leituras de detalhe reservam o teor dos atos e as observações da agenda para quando a pessoa os abre.

O tempo até uso variou bastante no servidor compartilhado. A tabela principal usa a segunda série. A tabela abaixo preserva as medianas de duas séries completas, com sete pares por cenário. A primeira série antecede a divisão final dos estilos. A segunda já tem os estilos por seção. No porte pequeno, houve alta de 88,1% a frio na primeira série e de 36,0% a quente na segunda. No médio, as duas séries melhoraram e ficaram abaixo da meta de 40%. No grande, a redução foi de 67,3% e 62,4% na primeira e de 38,9% e 43,4% na segunda, a frio e a quente.

| Processos | Cache | Uso na 1ª série (ms) | Uso na 2ª série (ms) |
|---:|---|---:|---:|
| 4 | frio | 239,5 → 450,5 | 706,0 → 704,7 |
| 4 | quente | 265,6 → 185,8 | 308,9 → 420,1 |
| 100 | frio | 345,9 → 240,2 | 907,3 → 706,2 |
| 100 | quente | 212,9 → 189,2 | 504,1 → 419,5 |
| 1000 | frio | 754,7 → 246,6 | 1516,6 → 927,1 |
| 1000 | quente | 648,4 → 244,0 | 952,5 → 538,7 |

Uma tentativa adicional foi interrompida com carga do host acima de 70 em quatro CPUs. As amostras desse conjunto incompleto ficaram separadas das séries completas.

#### Nova leitura de Fontes e do filtro de origem

A primeira implementação paginada ainda carregava os cadastros para descobrir os tipos de origem. A atual consulta as chaves das partes vinculadas à conta e o comprimento do documento, com precedência do participante. O filtro completo continua usando os nomes de exibição. A página de OAB carrega somente as inscrições daquela página e conta os processos visíveis em lote.

Os tempos da tabela abaixo registram a primeira implementação e uma medição posterior com carga média de um minuto entre 60 e 88 no host de quatro CPUs. O segundo teste rodou com prioridade reduzida. Cada par de tempos mostra o cache frio e o quente. As condições de CPU diferentes impedem atribuir a variação desses tempos à mudança de código.

| Leitura | Porte | 1ª implementação (ms) | Sob carga alta (ms) | SQL | Pico quente (KiB) |
|---|---:|---:|---:|---:|---:|
| Fontes | 4 | 20,5 / 18,4 | 192,7 / 210,4 | 15 → 11 | 152 → 133 |
| Carteira | 4 | 35,4 / 29,1 | 878,2 / 682,8 | 30 → 30 | 248 → 238 |
| Fontes | 100 | 18,8 / 19,0 | 92,9 / 188,8 | 15 → 11 | 555 → 133 |
| Carteira | 100 | 57,0 / 53,0 | 700,1 / 818,7 | 30 → 30 | 566 → 410 |
| Fontes | 1000 | 54,6 / 50,5 | 292,9 / 197,8 | 17 → 11 | 3519 → 133 |
| Carteira | 1000 | 83,4 / 83,9 | 1409,2 / 1208,1 | 32 → 32 | 3529 → 614 |

Com 1.000 processos, o pico adicional diminuiu 82,6% na primeira página da carteira e 96,2% nas inscrições. Os tamanhos de resposta dos dois recortes permaneceram iguais.

Para validar as leituras, a suíte do Estúdio de Processos usa dados sintéticos no PostgreSQL da worktree com HTTP externo bloqueado. Os cenários cobrem autorização, filtros, seleção entre páginas, isolamento por titular, segunda página das fontes, vínculos por parte, DJEN, datas e edição. O Playwright usa respostas sintéticas locais e verifica a navegação, o retorno, os temas claro e escuro, o compartilhamento das requisições em curso e a recuperação de falhas.

### Atualização do banco do Estúdio

- [x] A instalação padrão inclui pastas, marcas, anotações, compromissos e avisos por canal. Também cria os campos de retomada do TJMT, de certidão e de cobrança por verificação.

Log 22/12/2026 | Os instaladores antigos foram retirados. A descoberta TJSP mantém sua instalação opcional.

A migration `2026_07_31_000003_create_processos_tables.php` cria `processo_pastas.cor` com a pasta. Ela também cria as três tabelas do [Estúdio](../../plataforma/schema.md#monitoramento-processual). As quatro tabelas de descoberta TJSP são opcionais e ficam no comando `tjsp:estrutura-vigilancia`. Em base já migrada, preserve o histórico e evite reexecutar `up()` ou `down()` da migration completa.

A suíte `tests/Feature/Processos/EstudioProcessosTest.php` verifica isolamento, cobertura, paginação, origens, deduplicação, pastas, notas, agenda, busca e acesso conforme a conta.

## Preço único da busca processual — 11/11/2026

- [x] Fase A no código, atrás de `advocacia.busca_processual.preco_unico` (env `BUSCA_PROCESSUAL_PRECO_UNICO`): R$ 0,25 por tribunal, piso por busca, 1 busca = 1 da cota, relatório judicial sem taxa e com a cota, vigilância e abatimento pela mesma regra.
- [x] Flag ligada em produção em 11/11/2026, com OK do Felipe (`BUSCA_PROCESSUAL_PRECO_UNICO=true` no `.env`; neutralizada no `app-test`).
- [ ] Fase B: busca nacional na API (R$ 3,90 / R$ 2,90).

Log 11/11/2026 — Fase A entregue desligada; testes novos e regressão no [spec](preco-unico-busca-processual.md), com a medição antes/depois em contas reais (só leitura).
Log 11/11/2026 — Flag ligada: `config:cache` em app, 5 workers e scheduler, 5 workers com PID novo; ao vivo, 39 tribunais no Gratuito = R$ 9,90, 1 tribunal = R$ 1,00, `tjsp_primeiro_grau` (InfoSimples) segue R$ 3,90. Visual da busca e do relatório em 1440/390, claro/escuro, sem overflow.

## Avisos personalizados do acompanhamento — 08/11/2026

- [x] Acesso pelo botão **Configurar avisos** no topo do painel Processos, com navegação SPA.

Log 09/11/2026 — Botão de avisos publicado no painel; Chromium com Blade real e dados sintéticos em 1440/390 px, claro/escuro, destino, foco e hover conferidos, sem overflow. Capturas de revisão em `/tmp/avisos-botao-visual/`; sem envio externo.

- [x] Especificação implementável de categorias, canais/cadência, regras por processo/cliente/pasta, equipe, confiança e prévia local: [avisos-personalizados.md](avisos-personalizados.md).
- [x] F1 no código: categorias, opt-in individual/WhatsApp, exceção por processo, ledger por canal, prévia local e contexto do ato.
- [x] F2 no código: herança cliente/pasta, conflito explícito, acesso por membro, tarefa pelo fluxo existente e confiança da última resposta útil.
- [x] Rotas publicadas; views limpas; três workers de fila recarregados com troca de PID conferida. Ativação segue individual, sem destinatários ativos.
- [x] 17/11/2026 — Primeira entrega real a optante (conta 1, WhatsApp): entrega 4 aceita e `delivery_ack` do aparelho na mensagem 1377. E-mail ainda sem prova equivalente; aceite do transportador sozinho não prova entrega.

Log 17/11/2026 — Padrão "Automático" passa a depender da categoria (`ResolverRegraAvisoProcessual::automatico`, fonte única da tela e do envio): intimações/prazos, decisões, audiências e constrições saem na hora no WhatsApp (com opt-in) e no e-mail (se a cadência geral for "imediato"); encerramentos e demais novidades ficam no resumo do e-mail e desligados no WhatsApp. Texto do aviso: sigla do tribunal via `TribunalCnj::sigla` (era o segmento `8.13`) e ato com maiúscula. Telas `/app/processos/avisos` e `/app/perfil/configuracoes` refeitas com ícones e tokens de tema; opção de herança mostra entre parênteses o que faz. Navegador 1440/390 claro/escuro aprovado nas duas (`tests/Frontend/configuracoes-notificacoes.test.mjs` novo); 51 testes de avisos/digest e 70 de preferências passaram. Primeiro envio real a optante provado: conta 1, WhatsApp, `delivery_ack` em 2 s (mensagem 1377).

Log 08/11/2026 — Delta aditivo de quatro tabelas instalado em produção, 0 destinatários ativos e dry-run de despacho 0; 61 testes/200 asserções do núcleo e legado passaram sem envio externo. Visual Chromium 1440/390 claro/escuro, teclado, tema, POST conjunto e troca de escopo, sem overflow/erro JS; evidências em `assets-privados/avisos-processuais-20261108/`. Fixture sintética e headless, sem login/envio real. Detalhes e limites na [spec](avisos-personalizados.md).

## Monitoramento por processo/mês — 31/10/2026

### Relatório da busca judicial — 01/11/2026

- [x] `relatorio-lote.pdf?alvo=cliente:ID&busca=LOTE` reutiliza o PDF existente, mas exige lote
  da conta e alvo correspondente; aplica o mesmo recorte da tela, conserva cobertura/ressalvas
  persistidas e sinaliza reconstrução por janela quando não há vínculo exato.
- [x] Acesso ao PDF na tela de resultados; limite de 40 processos informado antes do download
  e no documento. Relatório sem `busca` mantém o comportamento do acervo.
- [x] Volumes acessíveis via `volume=N`, 40 processos em ordem de número, com anterior/próximo;
  teste com 41 processos confirma que o segundo volume não repete os primeiros e volume inválido é 404.
- [x] PDF com 35 fontes e limites contratados renderizado em 12 páginas; extração confirma todos
  os escopos/ocorrências e inspeção visual não encontrou cortes nas páginas intermediárias.
  Situação e participação ausentes são explícitas; dados atuais do acervo são datados na emissão.
- [ ] Recortes do acervo durante atualizações simultâneas não são snapshots imutáveis; a cobertura
  contratada e as respostas de cada fonte permanecem preservadas no lote.

Log 01/11/2026 — Teste com PDF real confirma recorte e isolamento de conta/alvo (9 asserções);
21 regressões do relatório compartilhado passaram (60 asserções). Link revisado no navegador
em 1440/390 px × claro/escuro, sem rede externa. Isso não conclui o dossiê completo.

- [x] Unidade trocada de verificação para **processo/mês** em toda a escada: R$ 1,10 · 1,05 · 0,95 ·
  0,80 · 0,65, com **5/15/40/100 processos inclusos** nos pagos. Regra, medição e o bug que zerava a
  cota estão na §Cobrança.
- [x] Freio novo: `ORCAMENTO_LEITURA_MES` (R$ 0,42/processo/mês) decide a cadência no lugar do teto
  fixo de 4 dias, lendo o custo da FATURA de captcha (R$ 0,06) e não a estimativa do ledger (R$ 0,02).
- [x] Landing (`/precos`, `/solucoes/advogados`) e vitrine passam a ler o catálogo de planos por
  `escadaPorProcessoMes()`; anunciavam "R$ 0,60 / verificação", válido para um plano só.
- [x] Botão de monitorar mostra as vagas restantes da cota (`57 de 100`) e avisa quando ela enche,
  no ponto em que a decisão é tomada. Largura medida em 390 px com a fonte real.

### Pendências desta frente — 31/10/2026

- [ ] **Commit não feito.** Tudo está aplicado na working tree (que É produção) e no banco, mas fora
  do git: outra sessão estava editando `EscadaPlanos`, `config/planos.php` e `MatrizPlanos` na frente
  de "cartório fora da cota", e separar os hunks teria risco de levar o trabalho dela pela metade.
  Arquivos desta frente: `PrecoMonitoramento`, `EscadaPlanos`, `MatrizPlanos`, `config/planos.php`,
  `config/ofertas.php`, `SubscriptionPlanSeeder`, `tests/Pest.php`, o componente
  `processos/botao-monitorar`, as views `landing_page/paginas/precos`,
  `landing_page/solucoes/advogados`, `autenticado/processos/index` e 10 arquivos de teste.
- [ ] **Decisão do Felipe: acordos personalizados** herdaram a mensalidade do Comercial (ver a
  §correção no doc comercial). Travar ou deixar?
- [ ] **Decisão do Felipe: `fontes_inclusas` do Comercial está morta** pela mesma linha que zerava a
  cota de processos — `EscadaPlanos::capabilities()` a sobrescreve com `[]`. 1 conta exposta. O teste
  `EscadaComercial2026Test > fontes_inclusas desceu para o 1.200` está VERMELHO por isso, e é
  vermelho legítimo: aponta defeito real, não regressão desta frente.
- [ ] **Decisão do Felipe: `advocacia.custo_proprio.tjba_pje_*` = R$ 0,40** contra R$ 0,04 que o robô
  gasta (`consultas.providers.tjba_pje.custo_captcha`, confirmado em 49 leituras do caixa). Um zero a
  mais, que infla o preço "ao custo" e o piso da API.
- [ ] Dar cota de processos ao Brasil Salomão, se for a intenção (hoje o acordo escreve 0).

**Vermelhos PREEXISTENTES encontrados nesta frente e não causados por ela** (números e textos de
outras frentes; listados para não serem confundidos com regressão): `PlanosViewTest` (5, cotas de
consulta e copy de 14/10), `ContratarNaConsultaTest` (3, preço de fonte por categoria e flag
`parcial`), `LandingSolutionsViewTest > imobiliária` (texto "RI Digital/ONR" que não existe em view
nenhuma), `MonitorarDoCardTest > TCU` (`support.whatsapp_url` vazio), `FreioConsumoV2Test` (spy),
`BuscaPorDocumentoTest` (2), `AssinaturaAlaCarteTest` (2, preço de certidão R$ 4,90 por categoria).

## Vigilância por certidão CEAT — 28/10/2026

- [x] Contrato `FonteCertidaoPorParte` nas quatro CEATs; ciclo restrito à `ceat_trt_direta`,
  sem revenda automática, paginação, busca de ficha ou emolumento. Não altera cards/cobertura da
  busca processual nem adiciona destinos à tela; o mecanismo aceita `TRT2|1`, `TRT15|1` etc.
  nos endpoints de contratação/prévia. A CEAT digital conserva seu acervo distinto e não é fallback.
- [x] Cada destino reserva uma unidade de `partes`, inclusive TRT2/TRT15 separados. Custo
  conservador de R$ 0,015 em `advocacia.custo_maximo`, teto R$ 0,08. Vitrine usa
  `precos_robo_proprio` existente; CEAT conserva ciclo mensal, sem criar preço/cadência.
- [x] Estado durável `vigilancias_parte.certidao_estado` (veredito, conjunto CNJ, versão),
  diff e alerta atômicos: novos números com regional/grau, positiva sem número e baixa.
  Indeterminado/erro/regional divergente preservam o último estado válido. A lista é limitada
  pelo normalizador existente (até 500 números na direta); isto não prova cobertura integral.
- [x] UF e município em SP continuam obrigatórios antes da assinatura, reserva ou débito;
  regional contratado é explícito e não é substituído pelo regional da sede. Homônimos são excluídos.
- [x] Em 28/10/2026, a instalação de `vigilancias_parte.certidao_estado` em produção preservou as 10 linhas existentes. O `information_schema` confirmou o tipo `jsonb` anulável. `config:cache` nos seis containers e `queue:restart` com a troca de
  PID conferida no `docker top` — o sinal sozinho já falhou em silêncio antes. Verificado em produção:
  `TRT2` e `TRT15` devolvem `cobreDestinoPorDocumento = true` e custo de R$ 0,015 por varredura.
- [x] Cadência de **15 dias** no ar em 28/10/2026: `precos[15] = 1.50` e
  `precos_robo_proprio[15] = 0.75`, duas varreduras no mês, rótulo "a cada 15 dias" pelo default do
  `match`. As tabelas por plano seguem com a chave 1 só — cadência lenta não tem degrau por plano,
  e por isso são DUAS tabelas e não quatro.

🔴 **60 dias continua fora, e o motivo é um defeito de preço, não falta de decisão:**
`VigilanciaPartes::verificacoesNoMes()` devolve `int`, e `max(1, (int) floor(30 / 60))` dá **1** — 60
dias seria precificado e exibido como mensal, dois meses de serviço pelo preço de um, com a tela
prometendo uma varredura que não acontece. Entrar exige trocar aquele retorno para float e ajustar
os três pontos que multiplicam por ele. O teste que guarda isso é "cadência sem preço na tabela é
recusada em vez de cobrar a vizinha", que usava 15 dias como exemplo até a quinzenal ganhar preço e
agora usa 60. [Contrato e ledger](../../provedores/justica-trabalho/README.md).

Log 28/10/2026 — TDD RED→GREEN do mecanismo CEAT com provider simulado e rede bloqueada;
17 testes CEAT/67 asserções e 51 regressões de contratação/cobrança/normalização aprovados, sem chamada paga. Sem alteração de interface;
nenhum ciclo real ou homologação de origem executado. Delta de schema entregue, não aplicado em produção.

## Cards, Pasta e Cliente — correções de 27/10/2026

- [x] Seletor Pasta mostra, junto ao nome de cada pasta já vinculada, **Abrir pasta** e **Desvincular**, removendo somente o vínculo do processo selecionado e preservando a pasta. Teclado alcança os atalhos e Esc fecha.

Log 27/10/2026 — Atalhos da pasta atual: quatro cenários Chromium com dados sintéticos e rede simulada (1440/390 px, claro/escuro), abertura, payload de desvínculo e teclado aprovados; capturas em `assets-privados/pasta-atalhos-20261027/`. Revisão visual desktop claro/celular escuro. Limite: componente isolado; Docker indisponível no sandbox, sem validação integrada de backend nesta rodada.

- [x] Área livre dos cards de prazo/novidade do painel e das prévias abre a ficha pelo SPA, preservando controles e seleção de texto. Pasta carrega seu próprio CSS pelo componente, inclusive no painel e na busca. Essas telas agora incluem o modal de Cliente; X e Esc funcionam, sugestão de vínculo aparece quando disponível e o texto diferencia cliente de pasta. A caixa de entrada mostra “Clique para ver a cobertura”.

Log 27/10/2026 — 28 testes/129 asserções de pasta e vínculo aprovados; Chromium com Blade real e rede simulada: painel/carteira clicáveis, criar/adicionar pasta e abrir/fechar/vincular cliente em 1440/390 px, claro/escuro. Regressão do acervo Sem pasta: 8/8 cenários. Evidências em `assets-privados/processos-card-20261027/`; sem escrita de produção ou chamada paga.

## Linha clicável e atalhos canônicos Pasta/Cliente — 27/10/2026

- [x] Clicar em qualquer ponto livre da linha abre o processo; Pasta (em toda linha, marcando onde já está) e Cliente (sem cliente) visíveis em acervo, painel e busca. Detalhe em [acervo-por-cliente.md](acervo-por-cliente.md).

Log 27/10/2026 — Componente `x-processos.seletor-pasta`; `AdicionarAPastaTest` 9/9, visual 8/8.

## Sem pasta: guardar na pasta pela linha, pela seleção ou pelo recorte — 27/10/2026

- [x] Ícone tracejado no "Sem pasta"; botão Pasta em cada linha, checkbox em todas (inclusive monitoradas), "Adicionar os N a uma pasta" e "Adicionar à pasta" na barra, com seletor que cria pasta pelo nome e aviso com Desfazer. Detalhe em [acervo-por-cliente.md](acervo-por-cliente.md).

Log 27/10/2026 — Rotas `pastas/adicionar` e `pastas/{id}/remover`; `AdicionarAPastaTest` 9/9 e visual Chromium 8/8 (claro/escuro, desktop/celular).

## Acervo abre por pasta; renomear/excluir na lista — 27/10/2026

- [x] Sem `modo`, `/app/processos/acervo` abre **Por pasta** quando a conta tem pasta (sem pasta, ou com `?alvo=`, segue por cliente). Cada linha da lista de pastas ganhou **Renomear** e **Excluir** à vista, editando na própria linha. Detalhe em [acervo-por-cliente.md](acervo-por-cliente.md).

Log 27/10/2026 — Padrão por pasta e ações na lista; 3 testes novos em `PastaAcervoTest`, visual Chromium claro/escuro desktop/celular aprovado.

## Orçamento de tempo por lote da varredura — 27/10/2026

- [x] `VarrerLoteMonitoradoJob` passa a ler grupo a grupo, cobrando cada processo logo antes de ler o grupo dele, e não começa grupo novo depois de 300 s: o resto segue num job de continuação, sem cobrança e com a marca de despacho mantida. Antes o lote inteiro era cobrado no início, e o job morto em 900 s deixava cobrado quem não foi lido. Conta do limite e caso real em [fila-varredura.md](fila-varredura.md).

Log 27/10/2026 — Dois testes novos em `FilaVarreduraTest` (lote normal e pré-pago); fila, pré-pago e lote colado: 53/53.

## Troca de sistema não vira alerta — 27/10/2026

- [x] Leitura por um SISTEMA diferente do da leitura anterior (`SistemaProcessual::daFonte` da `fonte_chave` gravada × da fonte de agora; PJe → eproc, e-SAJ → PJe, DCP → eproc) não gera `processo_alteracoes`, grava como histórico o ato com data até a última conhecida e não declara lacuna. Cada sistema escreve a mesma ficha do seu jeito ("Juízo da 1ª Vara…" × "1ª Vara…", "[CÍVEL] EXECUÇÃO FISCAL (1116)" × "EXECUÇÃO FISCAL", ato do PJe reescrito no eproc como "Juntado(a) - … - ID no PJe"), e o diff mandava "Mudança de vara" por e-mail e devolvia o processo inteiro como novidade. Mesma régua de "outra instância", que já pulava o diff. 1º e 2º grau do mesmo sistema não contam como troca. Preço aceito: mudança real de vara no exato dia da troca de sistema passa sem alerta. Caso real (11403/11404, 4 e-mails falsos) e correção do dado: [ledger TJMG](../../provedores/tjmg/smokes.md).

Log 27/10/2026 — Teste novo em `TjmgPjeEprocTest` (12/12). Mesmos 123 arquivos da rodada da marca de migração: as mesmas 64 falhas da linha de base, nenhuma nova. Workers reciclados (PIDs novos conferidos).

## Marca de migração sobrevive à leitura no destino — 27/10/2026

- [x] `PersistenciaProcessos` preserva `extras.migrado_para`/`migrado_em` quando a ficha regrava `extras`, como já fazia com `graus_lidos`. Sem isto a primeira leitura no sistema de destino apagava a marca e a varredura seguinte voltava ao de origem, de trilha congelada — uma verificação perdida a cada duas. Vale para todo migrado (e-SAJ → eproc e PJe → eproc do TJMG). Caso real e correção do dado: [ledger TJMG](../../provedores/tjmg/smokes.md).

Log 27/10/2026 — Teste novo em `TjmgPjeEprocTest` (11/11). Vizinhança (Monitoramento + testes de persistência/migração, 125 arquivos): falhas de preço/vigilância/textos de painel já conhecidas da linha de base; `VinculosENumerosTest` passa inteiro isolado (28/28). Mudança é no-op para processo sem a marca.

## Ficha redesenhada — 26/10/2026

Prévias A (dossiê), C (capa) e D (caixa de movimentações) comparadas num canvas; aprovada a combinação **A + teor da D + resumo da C** (Felipe, 25/10/2026).

- [x] **Cabeçalho único** (`show.blade.php`, `.pf-cab` em `processo-ficha.css`): número com botão de copiar, classe/assunto/área, polos principais (`polo` ativo × passivo de `PolosProcesso`, com "+ N partes" levando ao bloco Partes), último ato publicado, selos de estado + tribunal + sistema (texto revisto em 26/10, item abaixo), e a linha "onde tramita" (comarca, vara, juiz/colegiado/controle quando a origem publica). Sai a faixa navy, o bloco de localização separado e a seção "Onde tramita" da lateral — o tribunal aparecia três vezes.
- [x] **Faixa de prazo** acima da trilha: a publicação com `prazo_inicio_em` na janela da agenda (14 dias para trás), dia de São Paulo, rótulo de `App\Support\PrazoRelativo` (o mesmo do acervo e do painel). Mostra o INÍCIO da contagem, nunca vencimento; "Ver na linha do tempo" filtra Prazos e decisões, "Agenda de prazos" leva a `/app/prazos`. Ato atrás da trava comercial não vira faixa.
- [x] **Trilha leve**: linha sem cartão; cartão tingido de borda inteira só para novo, marco do acompanhamento e trava. Tipo vira rótulo neutro (a cor fica no ponto). Teor longo abre na própria linha em painel largo, com **Copiar teor** e **Abrir no tribunal**. Os primeiros 15 eventos aparecem e o resto fica em **Mostrar mais N eventos**; escolher um tipo mostra todos daquele tipo, e a trava nunca recolhe.
- [x] **Lateral em blocos sempre abertos** — Partes, Monitoramento (frequência, preço, fonte oficial e **Parar de monitorar**), Ferramentas (calculadoras, cálculos salvos, relatório PDF) e Cadastro/Sem pasta; recolhíveis só Histórico completo (eproc) e Processos ligados (abre sozinho com apenso sem monitoramento). Nota "serviço auxiliar" virou rodapé e Excluir processo, link discreto.
- [x] **Celular**: trilha antes da ficha, com quatro atalhos (Partes, Monitoramento, Ferramentas, Cadastro) logo acima dela; número a 18 px (16 px abaixo de 360 px) e números do cabeçalho em duas colunas.
- [x] `botao-consultar-agora` redesenhado para fundo claro (sólido quando monitorado, contorno quando não); `botao-monitorar` sólido usa `--ui-action-solido` (no escuro, `--ui-action` é azul-claro e o texto branco sumia). Removido o include duplicado de publicações do TJGO, que desenhava a seção duas vezes.
- [x] Frequência em vigor no próprio rótulo do automático ("Automático (semanal)"); o `processos.js` refaz o rótulo com a frequência que `alterarPeriodo` devolve.
- [x] **Texto do cabeçalho (26/10/2026)**: classe e área › assunto como sobretítulo do número, sem caixa alta nem códigos do CNJ (`TextoProcessual::classe/ramo/assunto`, texto cru no `title`). Um lado por coluna (`PolosDoCabecalho`): papel escrito em cima ("Embargante", via `PolosProcesso::papelLegivel`, ou o papel entre parênteses no nome no PJe), parte do cadastro na frente, "+ N outros" e advogados do lado sem repetir, com a OAB separada (`TextoProcessual::advogado` → "OAB/SP 229.234"). Onde tramita numa linha (logo, sistema, comarca · vara sem "Juízo da" nem a comarca repetida, `TextoProcessual::vara`), juiz em caixa normal; último andamento com data e "há N dias" no rótulo e o texto do tribunal embaixo (sai a nota "Resumo montado…"). Selo Monitorado/Pausado foi para junto dos botões. Bloco Partes da lateral com papel por extenso e um advogado por linha. Ícones de traço fino só ao lado de texto. Testes em `CabecalhoProcessoTest` e `FichaProcessoRedesenhoTest`.
- [x] **Celular (26/10/2026)**: "Verificar agora" e "Abrir no tribunal" (só ícone) numa barra fixa no rodapé abaixo de 640 px, mesmo padrão do perfil executivo; o selo Monitorado/Pausado sobe para a linha do tribunal (`data-estado-celular`). Classe e assunto em linhas próprias; última e próxima verificação numa linha (`data-processo-verificacao`); valor corrigido vira linha que abre ao toque (`data-processo-valor-celular`, base e botão dentro). Faixa de prazo com ícone ao lado do título, teor em duas linhas com "ver mais", aviso sempre à vista e botões lado a lado. Conversar/Criar tarefa saem do topo abaixo de 1024 px e vão para o atalho **Equipe** (mesmo portão `tarefas`). Colunas das partes passam a depender da largura do cabeçalho (container query), não da tela: no tablet com menu aberto o traço do segundo lado sobrava. Medido a 390 px: a trilha começa em 1.383 px (era 1.764). Prints em `assets-privados/processo-ficha-cabecalho-20261026/`.
- [ ] Busca no teor da trilha (estava nas prévias; sem backend).

Log 26/10/2026 — Ficha redesenhada. `FichaProcessoRedesenhoTest` (10 testes) + 20 arquivos da tela/acervo: nenhuma falha nova contra a linha de base medida antes da mudança (25 falhas de preço/vigilância/textos de painel; as 3 do `AcervoPorClienteTest` repetem sem a mudança, por patch reverso; 2 só aparecem na rodada conjunta e passam isoladas). Chrome headless com Blade real e dados sintéticos no banco de teste da tarefa, rede interceptada e sem chamada externa: 1440/390/320 px, claro/escuro, teor aberto, "Mostrar mais" e filtros, sem overflow nem erro JS. Evidências em `assets-privados/processo-ficha-redesenho-20261026/`; limite: navegador headless, sem aparelho físico.

## Sistemas dos tribunais na ficha e na cobertura — 25/10/2026

Para o cliente, a "fonte" de um processo é o **sistema do tribunal** (PJe, eproc, e-SAJ, Projudi, DCP, Apolo, SPROC, SEEU), com o logo dele. 🔴 Nunca o fornecedor: a gêmea paga do TJSP aparece como e-SAJ, igual à direta (decisão do Felipe, 25/10/2026).

- [x] Regra única fonte → sistema em `App\Support\Monitoramento\SistemaProcessual` (provider, chave das revendidas, `FonteReconheceNumero::sistema()` e o `sistema_origem` gravado no processo; TJMT declara PJe, Apolo e Projudi). Rótulo, logo, placa e procedência em `config('orgaos.sistemas')`; logos recortados dos portais oficiais em `public/images/orgaos/sistemas/`. `PortalProcessualOficial` passou a usar a mesma regra. Teste-guarda: toda fonte processual com movimentações nasce com sistema conhecido.
- [x] Ficha: selo do sistema na localização e bloco **Fonte oficial consultada** dentro de Verificação (monitorado, exceto migrado): sistema principal com os graus lidos, o outro grau quando existe (`outroGrau`) e os sistemas procurados quando o principal não localiza (`outrosSistemas`), via `App\Services\Monitoramento\FontesDoProcesso`, sem chamar origem. Listagem do painel/acervo: selo compacto na coluna Tribunal (some no celular, como a comarca).
- [x] Modal de cobertura (`x-modal-cobertura`, variante densa, usada por painel, acervo e vigilância): grupos Justiça Estadual/Federal/Trabalho com cabeçalho fixo na rolagem, selos sistema × instâncias por tribunal (`coberturaDetalhada()[].sistemas`), filtro por sistema com logo e contagem, busca também pelo nome do sistema. Celular: linha vira cartão (tribunal e valor no topo, selos embaixo) e filtros numa faixa com rolagem lateral. Busca por CPF/CNPJ agrupada por tribunal (43 linhas → 19): quando a classificação muda entre sistemas, ela vai no selo ("PJe 1ª instância · À parte").

- [x] Selos uniformes: toda marca na mesma moldura branca 48×24 (PJe e e-SAJ em versão positiva, branco trocado pela cor da marca), ícone neutro de tribunal para quem não tem logo, nome com largura mínima e, no modal, selos empilhados com a mesma largura. Filtros do modal usam a mesma moldura.

Log 25/10/2026 — `SistemaProcessualTest` (35 testes) + `CoberturaTribunaisTest`, `PartesPjeLegadoTest` e `ProcessosTelaTest`: 77 passando. Suíte de Monitoramento tem 26 falhas de preço/vigilância que se repetem com a mudança desfeita (contraprova por patch reverso), fora do escopo. Chrome headless com HTML real do admin: painel, acervo, ficha (TJBA: PJe + Projudi/eproc) e vigilância, 1440/390, claro/escuro; evidências em `assets-privados/sistemas-tribunais-20261025/`. `config:cache` em app/workers/scheduler e workers reciclados (PIDs novos conferidos).

## Retomada de coletas e alertas — 25/10/2026

- [x] Checkpoint e continuação por fonte/alvo, sem repetir cobrança da mesma execução; alcance e provas por tribunal ficam na [ficha TJMT](../../provedores/tjmt/README.md#pendências-do-monitoramento--auditoria-de-25102026).
- [x] Notificador distingue cada rodada de movimentações na chave de deduplicação: a segunda novidade do mesmo processo gera novo alerta, enquanto reler os mesmos atos continua idempotente. Cadências imediata/diária preservadas.

Log25/10/2026 — Retomada, cancelamento e isolamento do desfecho corrigidos; cadeia HTTP→persistência→alerta validada em banco exclusivo com canais interceptados, sem envio externo por pedido do usuário. Tela OAB revista em1440/390/320, claro/escuro e alternância, sem overflow/erro JS; evidências em `assets-privados/tjmt-monitoramento-20261025/`.

## Partes e localização na ficha — 25/10/2026

- [x] Leitor compartilhado de polos reconhece `ativo/passivo`, separa nomes de documentos/advogados do PJe 1.x e restaura a coluna de partes/contra e o preenchimento dos cálculos com os dados salvos. Provas e limites por tribunal nas fichas [TJMG](../../provedores/tjmg/README.md), [TJCE](../../provedores/tjce/README.md) e [TRF1](../../provedores/trf1/README.md).
- [x] Bloco junto ao cabeçalho mostra logo, tribunal, sistema, grau, comarca/foro, vara/órgão e acesso ao portal público conhecido. Origem vem da fonte salva/migração declarada, sem depender do gate comercial; sistema desconhecido é explícito. Link abre em outra aba, sem navegação SPA ou consulta automática.
- [x] 16 testes/212 asserções, Pint e build aprovados. Chromium em 24 cenários (quatro origens × 1440/390/320 × claro/escuro), revisão visual, foco/hover/alternância, contraste mínimo 8,16:1 no bloco novo, sem overflow/erro JS. HTML sintético, banco exclusivo e rede interceptada; evidências em `assets-privados/partes-localizacao-20261025/`.

Log 25/10/2026 — Partes do PJe corrigidas e localização destacada na ficha. Suíte ampliada de partes/vigilância: 19 falhas fora do escopo, também reproduzidas com o leitor anterior (preços/cadências); a contraprova teve ainda seis falhas transitórias de render durante edição concorrente de CSS da ficha. Sem chamada externa, débito ou regravação de processo.

## Ficha lateral compacta — 25/10/2026

> Substituída pela [ficha redesenhada de 26/10/2026](#ficha-redesenhada--26102026): os blocos principais ficaram sempre abertos e a trilha passou a vir antes da ficha no celular.

- [x] Detalhe de qualquer processo com seções nativas expansíveis, uma aberta por vez; verificação aberta inicialmente quando monitorado e total de partes/processos ligados/cálculos no título. Apensos sem monitoramento conservam aviso visível com a seção fechada.
- [x] Desktop: lateral acompanha a linha do tempo abaixo da topbar, limitada à altura disponível; listas extensas rolam dentro da seção e telas baixas têm rolagem de segurança na própria lateral. Celular: seções compactas antes da trilha, seguindo a rolagem normal. Dados, preços, links e confirmações preservados.

Log 25/10/2026 — Lateral compactada em `show.blade.php` e `processo-ficha.css`; 22 cenários Chromium com Blade real, dados sintéticos em transação revertida e rede interceptada, incluindo 26 partes, 45 movimentos, apensos, cálculo, histórico truncado e processo sem monitoramento. Claro/escuro em 1440/1024/390/320 px (também desktop de 640 px de altura), teclado, foco, hover, alternância de tema, rolagem e ausência de overflow/erros JS aprovados; Pint passou. Evidências em `assets-privados/processo-ficha-20261025/`; limite: navegador headless, sem aparelho físico ou consulta real.

## Pastas e três visões do acervo — 25/10/2026

- [x] Cabeçalho **Acervo · Por pasta · Por cliente · Por processo** canônico em `x-processos.acervo-visoes`, com CSS próprio, estado ativo protegido da sidebar e estilos comuns carregados nas três visões. Seleção local de cliente acompanha os links; retorno SPA de snapshot sem scripts religa o cadastro e respostas abandonadas não alteram o histórico. [Contrato e provas](acervo-por-cliente.md#seletor-canônico-e-retorno-spa--25102026).
- [x] Pasta aberta é o chip ativo da fileira de pastas (27/10/2026; antes, faixa própria com quatro botões): **⋯** guarda **Ver última busca**, **Renomear** (no lugar do nome) e **Excluir pasta**, com aviso de preservação dos processos; **×** sai da pasta e remove só o recorte. Menu fecha por Esc/clique externo e devolve o foco ao ⋯; no celular abre sob a fileira.
- [x] Acervo com **Por pasta**, **Por cliente** e **Por processo**. Pastas têm contagem, abertura e retorno; “Sem pasta” conserva o acesso aos processos ainda não organizados. Filtros, seleção, vínculos e isolamento por conta preservados.
- [x] Nomenclatura migrada em telas, formulários, colagem/acompanhamento, classes, relações, rotas, scripts, testes e contratos vivos: `ProcessoPasta`, `processo_pastas`, `processo_pasta_itens`, `pasta_id`/`pasta_nome`, `?pasta=` e `/app/processos/pastas/{id}`.
- [x] A renomeação em produção preservou **1 pasta, 41 vínculos e 1 colagem**. A instalação limpa já cria as tabelas e colunas com o nome atual. Links e pedidos anteriores continuam compatíveis.

Log 25/10/2026 — “Gaveta” substituída por “pasta” no acervo, incluindo estrutura do banco; três visões entregues. Validação e limites no [contrato do acervo](acervo-por-cliente.md#pastas-e-visões--25102026).

Log 25/10/2026 — Seletor do Acervo extraído para componente único; corrigidas perda da parte ao trocar de visão, estilos ausentes e reinicialização no histórico SPA. Revisão Chromium claro/escuro em desktop/celular e regressões de pastas aprovadas; detalhes e limites no contrato.

Log 25/10/2026 — Saída da pasta promovida a botão visível no topo; 15 testes/87 asserções e revisão Chromium em quatro larguras, claro/escuro, com retorno por SPA aprovados.

Log 25/10/2026 — Ações da pasta separadas dos atalhos; 20 testes/106 asserções, suíte Node de ciclo SPA e Pint aprovados. Chromium em 1440/1024/390/320 px, claro/escuro, com cancelamento de exclusão, edição/erro recuperável, foco, menu, tema e retorno SPA; capturas em `assets-privados/acervo-acoes-20261025/`. Dados sintéticos e rede interceptada, sem exclusão ou consulta real; limite: navegador headless.

## Acompanhamento canônico — 25/10/2026

- [x] Se a leitura do andamento da busca por documento recebe HTTP 401, o aviso para entrar de novo continua visível até em 320 px. Os demais textos de apoio mantêm a apresentação compacta no celular.
- [x] Rede Oficial aprovada aplicada a documento/parte, CNJ, lista colada, OAB e primeira busca da vigilância: um `<x-processos.acompanhamento>`, um renderer `ProcessosAcompanhamento` e um molde para criação após a confirmação. Transportes, cobrança e listas específicas preservados.
- [x] Centro identifica documento/processo/pasta/OAB/partes; fontes por chave (incluindo graus), logos institucionais, seis cartões por página, inspeção por teclado, progresso medido e desfechos distinguem resposta, vazio, parcial e ausência de resposta. Quando o contrato só informa contagem agregada (OAB/vigilância), a etapa permanece neutra: término não prova resposta de cada tribunal.
- [x] Polling para no desfecho; retorno pelo histórico religa a busca e descarta o renderer antigo. Falhas de sessão/conexão na OAB têm saída explícita; interrupção da vigilância não anuncia conclusão.
- [x] 39 testes PHP/143 asserções, seis suítes Node, Pint e 40 cenários Chromium (cinco fluxos × 1440/1024/390/320 × claro/escuro), além de quatro retornos SPA. HTML real, banco exclusivo, rede interceptada; sem consultas ou contratação reais. Evidências: `assets-privados/processos-canonico-20261025/`. Protocolo/contrato compartilhado no [design system](../../plataforma/design-system/progresso-card.md#processos--rede-oficial-canônica-25102026).

Log 25/10/2026 — Acompanhamento processual unificado após aprovação da prévia; fontes e motores preservados. A regressão ampliada também encontrou três expectativas anteriores incompatíveis com a tabela atual/atributos `data-lote` do modal de vinculação (`RedesignProcessosTest` e `EsperaForaDoModalTest`); não são usadas para afirmar aprovação integral dessas duas suítes.


Log 25/10/2026 — Limpeza após a integração: removidos o mockup público/privado e as cópias temporárias da sessão; componente, testes, logos e evidências finais preservados.


## Resultados da busca em tabela — 25/10/2026

Mockup "Resultados da busca ideal" aprovado pelo Felipe (mesmo canvas do painel).

- [x] Relação na tabela do acervo (`_tabela-processos`): a parte buscada vira a coluna "Contra";
  relatório em PDF virou ícone por linha; monitorar com preço na linha e a barra de seleção embaixo
  (agora com `flex-wrap`, que faltava a 390 px).
- [x] **Novo no acervo** = processo com `primeira_vez_em` depois que o lote abriu: selo "Novo" e
  vem primeiro. Pílulas `?recorte=novos|nao_monitorados|monitorados` contadas sobre a relação
  inteira; o poll do fragmento herda o recorte da URL.
- [x] Cabeçalho à esquerda ("← Processos", comprovante, parte e quando encerrou); as etapas só
  enquanto a busca roda.
- [ ] Etiquetas compactas de fonte com a busca encerrada (mockup): **não aplicadas**. Outra sessão
  padronizou o progresso no acompanhamento "Rede Oficial" (`x-processos.acompanhamento`, cbb5e822)
  e reescreveu `_progresso-busca`; a decisão entre os dois fica com o Felipe.
- Log: 2026-10-25 — Busca em tabela. RedesignProcessosTest/EsperaForaDoModalTest/AcervoPorClienteTest
  verdes salvo as falhas anteriores; teste de navegador do redesenho não roda hoje porque o banco
  `oficialdata_test` não tem `processo_pastas` (migration de outra sessão); validação por Chrome
  headless 1440/1024/390 claro/escuro com busca de exemplo em transação revertida.

## Painel em tabela — 25/10/2026

Mockup "Painel ideal" aprovado pelo Felipe (canvas https://claude.ai/artifact/PMiSJEC3LrqnSAGxim3ndZ).

- [x] Topo: "Processos" + monitorados/última varredura e, abaixo, a caixa única "Adicionar
  processos" do acervo (`x-processos.caixa-adicionar`, 27/10/2026; antes busca à direita com os
  links "Colar vários números" e "Tribunais e cobertura"). Os quatro atalhos saíram: as abas de
  cima já levam ao acervo, prazos e vigilância.
- [x] Avisos de pausa (vermelho) e de saldo (âmbar) em faixa com ação; três números clicáveis:
  prazos em aberto, novidades não vistas, movimentaram sem acompanhamento.
- [x] "Precisa de você" diz QUAL processo: etiqueta, distância do prazo (cor por token, legível no
  escuro), classe · assunto, número, tribunal/comarca (`processosDaAgenda` no controller).
  Novidades não lidas no mesmo cartão, com a etiqueta do tipo; "Nada exige sua atenção agora" vazio.
- [x] "Em monitoramento" na tabela do acervo (`_tabela-processos`), quem mexeu por último primeiro
  (ordem `movimentacao`, agora pela data que a linha mostra); buscas recentes e custos lado a lado.
- Log: 2026-10-25 — Painel redesenhado. 27 testes do painel/busca verdes (inclui o "Precisa de
  você", que falhava antes); teste de navegador do painel em 1440/1024/390 claro/escuro, salvo a
  asserção do cliente pré-selecionado no modal de CNJ, que falha desde 1619c03f (21/10, "Sem
  cliente" passou a ser o padrão).

## Acervo em tabela — 25/10/2026

- [x] Lista plana do acervo vira tabela de uma linha por processo, com cor só na etiqueta do tipo da
  movimentação, faixas de recência e avisos ditos uma vez. [acervo-por-cliente.md](acervo-por-cliente.md#lista-em-tabela--25102026).

Log 25/10/2026 — Acervo em tabela (`?modo=lista`); 46 testes novos, visual claro/escuro 1440/1024/390/320.
Log 25/10/2026 — Busca em tabela: novos no acervo primeiro, recortes por monitoramento, coluna "Contra" e PDF por linha.
Log 25/10/2026 — Painel redesenhado: busca inline, números do que pede ação, "Precisa de você" com o processo e carteira em tabela.
Log 25/10/2026 — Por cliente em tabela: carteira por quem mexeu, cliente aberto com coluna "Contra" e faixas de recência. [acervo-por-cliente.md](acervo-por-cliente.md#por-cliente-em-tabela--25102026).

## Colar vários números CNJ — 21/10/2026

- [x] Colar até 100 CNJ, conferir sem cobrar, confirmar uma vez e achar tudo numa pasta do acervo;
  cliente opcional. Contrato e dinheiro em [colar-varios-cnj.md](colar-varios-cnj.md).
- [x] Tela própria de acompanhamento da lista colada, estilo Rede Oficial (`/app/processos/listas/{id}`),
  com o botão grande para a pasta ao concluir. [colar-varios-cnj-acompanhamento.md](colar-varios-cnj-acompanhamento.md).
- [x] Drawer com conferência ao vivo: etiqueta por número, corrigir na linha, pasta nova × existente,
  "Faltam R$ X" e rascunho no navegador. [colar-varios-cnj-conferencia.md](colar-varios-cnj-conferencia.md).

Log 21/10/2026 — Lote colado de CNJ entregue (pasta, pré-pago com devolução pelo valor guardado, drawer); 82 testes PHP, 30 node, validação visual claro/escuro.
Log 24/10/2026 — Acompanhamento do lote colado em tela própria (registro `processo_colagens`, mapa de tribunais, "Não entraram", link na pasta); drawer só navega.
Log 24/10/2026 — Drawer do lote colado com conferência ao vivo (opção A + detalhes 1, 2, 3 e 5); 27 testes node, +2 PHP, visual claro/escuro 1440/390.
Log 24/10/2026 — Pendências do acompanhamento resolvidas: cache lido de uma vez, nota do rodapé por estado, dia na linha do tempo, `down()` da migration; testes de membro e ponta a ponta.
Log 23/10/2026 — Revisão final do lote colado: vincular por recorte respeita a pasta, pré-pago no banco (`processos.prepago_valor`) consumido pela cobrança, trilha da devolução, CPF/CNPJ não viram inválido, drawer que não para ao fechar; visual de foco/hover/estado final.

## Excluir processo do acervo — 20/10/2026

- [x] Excluir um ou vários processos pela barra de seleção do acervo e um pela ficha, com modal de
  confirmação. Dormência com `excluido_em` (linha do tempo paga fica), busca passiva não devolve,
  monitorar pelo número traz de volta. Cliente segue excluído só pelo perfil. Contrato em
  [exclusao-do-cadastro.md](exclusao-do-cadastro.md#excluir-o-processo-pelo-usuário-2026-10-20).
- [x] Chrome headless 1440/390, claro/escuro, ficha e acervo reais renderizados como admin em
  transação revertida, XHR abortados: modal abre, Esc fecha, sem overflow; barra do acervo ganhou
  `flex-wrap` (a 390 px o quarto controle saía da tela). Prints descartados (dados reais).

Log 20/10/2026 — Exclusão de processo pelo usuário; 8 testes/34 asserções, Pint; delta
`processos.excluido_em` aplicado em prod.

## Radar de distribuição — 19/10/2026

- [x] Processo novo do eproc do TJSP por tema (classe/assunto) e região (localidade/órgão), só admin
  em teste. Contrato, limites e pendências em [radar-distribuicao/](../radar-distribuicao/README.md).

## Cobrança da vigilância por verificação — 18/10/2026

- [x] Decisão do usuário: **toda verificação de uma nova vigilância custa o mesmo que a consulta
  avulsa daquele tribunal/grau para a conta**, com descontos/acordos do catálogo, em todas as
  frequências. Não há mês inteiro de consultas por R$1. A frequência só agenda a consulta.
- [x] `cobranca_por_verificacao` distingue o contrato novo dos mensais anteriores; defaultfalse
  preserva os existentes. `preco_mensal` é projeção no modo novo, sem abrir `cobrado_ate`.
  `precosLegados()` conserva a tabela mensal, inclusive ao alterar frequência de contrato antigo.
- [x] Prévia confirma unitário, valor da primeira rodada e estimativa mensal; confirmação revalida
  os preços. Combinações semanais incluídas mantêm a franquia; saldo insuficiente pausa a leitura.
  Uma reserva sob lock exclui a cobrança concorrente de job/scheduler. Continuação da mesma
  execução TJSP/documento não abre outra cobrança. Índice complementar não duplica o preço.
- [x] A migration cria `cobranca_por_verificacao` com valor inicial `false`. A contratação determina o modo de cobrança. A descoberta TJSP permanece independente.
- [x] Ativado em produção em18/10: coluna adicionada pelo delta mínimo, novas contratações
  por uso confirmadas. Hash dos dez contratos anteriores idêntico antes/depois; todos false.
  Workers recarregados por `queue:restart`, sem interromper jobs ou reiniciar o RPA.
- [x]21 testes/119 asserções financeiros/contratação e Pint10 arquivos aprovados. Nova validação
  força o banco exclusivo `oficialdata_test_vigilancia_preco_20261018` via configuração PHPUnit
  temporária; a config versionada força `oficialdata_test` e sobrescreve `DB_DATABASE` do shell.
  Regressão ampla:95 aprovados/18 falhas; as mesmas18 reproduzidas com classes anteriores
  carregadas de cópias temporárias, sem restaurar a working tree. Expectativas antigas de preço,
  relatórios e cards ficam fora desta mudança.
- [x] Chromium:1440/1024/390/320, claro/escuro, contratação por Vigilância e Acervo, falhas,
  aceite, reenvio/recibo e alternância; revisão visual dos dois temas em desktop/celular.
  Fixtures sintéticos em transação revertida, rede interceptada, sem consulta ou cobrança real.
  Provas: `assets-privados/vigilancia-cobranca-20261018/`.

TJSP sem assinatura: R$3,90 por documento/grau **por verificação**; seis documentos nos dois
graus são R$46,80 por rodada. Quatro rodadas custam R$187,20; cinco R$234. São projeções,
não mensalidade fixa. Acompanhamento de movimentações de um CNJ permanece produto separado.

Log18/10/2026 — Cobrança por uso implementada após confirmação explícita do usuário; contratos
mensais anteriores preservados;21 testes/119 asserções, Pint e revisão visual aprovados.
Delta de produção aplicado e preço R$3,90/verificação confirmado por leitura, sem contratação,
consulta externa ou mensagem ao cliente.

## Retorno pelo SPA — 18/10/2026

- [x] Complemento: Prazos usa `public/js/prazos.js` para religar calendário/filtros no histórico; Vigilância conserva seu `initVigilancia` idempotente no retorno pelo histórico. Entrada de Processos/Prazos/Vigilância passou a fade de 160 ms, com restauração imediata do histórico e movimento reduzido preservado. Regressão da agenda aprovada em 1440/390 claro/escuro (inclui calendário, detalhes, confirmação/409 e ICS); vigilância em 1440/1024/390/320 claro/escuro. Validação transversal e limites no [contrato SPA](../../plataforma/spa.md#áreas-de-uso-frequente--18102026).

Log 18/10/2026 — Agenda e vigilância integradas ao contrato explícito de reinicialização SPA; transições das áreas processuais simplificadas sem alterar consultas ou cobrança.

- [x] Busca automática e módulo de processos reinicializam em `spa:navegou`, inclusive quando o histórico restaura conteúdo atualizado sem scripts. Guardas nos nós preservam um único conjunto de eventos e polling por visita.
- [x] Listener da chave eproc restrito à página ativa: visitas anteriores não abrem o modal novamente nem modificam campos de fichas desmontadas.
- [x] Chromium em 1440/390 px e claro/escuro: entrada, reentrada, Back/Forward, snapshot atualizado, busca, fechamento de modal, parada/retomada do progresso e reentrada na ficha. HTML Blade e bundle reais, dados sintéticos em transação revertida no banco de testes e rede interceptada; nenhuma consulta paga ou sessão autenticada de produção usada.

Regressão: `node tests/Frontend/processos-spa.test.mjs`, com `PROCESSOS_FIXTURE` apontando para o JSON gerado por `tests/Frontend/fixtures/processos-redesign.php` no banco isolado `oficialdata_test`. Evidências em `assets-privados/processos-spa-20261018/`. Contraprova sem os novos listeners, apenas no transporte simulado, reproduz a busca inoperante após Back. As quatro suítes Node de busca, documento, confirmação e progresso também passam.

Log 18/10/2026 — Corrigidas reinicialização no histórico SPA e acumulação de listeners eproc, com validação funcional e visual nos dois temas e tamanhos de tela.

Regressão ampliada aprovada: `processos-redesign.test.mjs` em 1440/390 px claro/escuro (16 grupos de verificações), incluindo orçamento com cota e resposta antiga, confirmação bloqueada em erro, seleção/foco, término do polling, sessão expirada, resultados vazios e linha de base CNJ. Relatório em `assets-privados/processos-spa-20261018/regressao/validacao.json`.

## Descoberta TJSP com execução delimitada — 17/10/2026

- [x] Novo motor preparado sob gates desligados: checkpoints por acervo, vínculo por documento
  e descobertas por execução; linha de base e eventos distintos, sem seleção global de IDs para
  alertas. O delta de schema foi instalado somente no banco de teste; produção segue no motor
  vigente. Contrato, testes reais/simulados e dependências vivem na
  [ficha TJSP](../../provedores/tjsp/README.md#implementação-da-descoberta--17102026).
- [x] Desfechos TJSP por acervo e confirmação por documento revisados em desktop/celular
  claro/escuro; cache independente e decisão humana protegida contra ficha tardia.
- [ ] Ativação, identidade documental eproc e piloto ponta a ponta; baseline gratuita real
  coletada em18/10 e duas observações19/20 programadas, sem homologação antecipada.

Log 17/10/2026 — Implementação inicial da execução TJSP testada isoladamente e medições gratuitas
iniciadas; nenhuma ampliação comercial de cobertura ou ativação de envio externo.

- [x]18/10/2026 — Lote2 TJSP: continuação nominal por grau, calendário explícito de coleta,
  conferência por documento/execução e decisão humana independente.37 testes/195 asserções;
  dependências externas e gates desligados na [ficha canônica](../../provedores/tjsp/README.md#lote2--índice-conferência-e-acesso-eproc-em18102026).

Log18/10/2026 — Lote3 TJSP:53 testes/295 asserções, UI em oito combinações, concorrência isolada
e baseline USP81; observações gratuitas19/20 às09h35 programadas. Dependências e limites na
[ficha TJSP](../../provedores/tjsp/README.md#lote3--auditoria-e-observação-limitada-em18102026),
sem ativar motor, alterar preço, contratar alvos de cliente ou enviar aviso externo.

## Polimento da vigilância — 16/10/2026

- [x] Cabeçalho compacto nas etapas, proteção contra reinício acidental da seleção, lista móvel de clientes com altura limitada e revisão com linguagem direta. Datas de varredura rotuladas como última tentativa, pois o motor também as grava quando nenhuma fonte responde.

Log 16/10/2026 — Revisão da carteira e contratação aprovada; detalhes e validação em `docs/verticais/advocacia/feats/vigilancia-da-parte.md`. Evidências em `assets-privados/vigilancia-polimento-20261016/`.
- [x] Revisão final: foco por Tab não fica atrás do rodapé preso, lista móvel devolve a rolagem à página, contraste AA no tema claro e desfecho da primeira busca sem afirmar sucesso. Distinção entre tentativa sem resposta e verificação concluída continua pendente no motor.

Log 16/10/2026 — Revisão final da vigilância; detalhes na doc da feature, evidências em `assets-privados/vigilancia-revisao-final-20261016/`.

## Compactação do acervo — 16/10/2026

- [x] Carteira lateral compactada, aviso redundante de não monitorados retirado apenas da navegação, lista com altura limitada e rolagem; resumo com colunas alinhadas e números em pt-BR. No celular, seletor substitui efetivamente a lista, corrigindo precedência do CSS antigo.

Log 16/10/2026 — Chromium com Blade atual e dados sintéticos ampliados: desktop 1440 e celular 390, claro/escuro, sem overflow horizontal. Capturas antes/depois em `assets-privados/acervo-revisao-20261016/`; não é captura da sessão autenticada de produção. Sem chamadas externas.

## Acervo híbrido A — implementado em 16/10/2026

- [x] Direção visual aprovada: carteira lateral de clientes/partes e cadastro em três etapas na área principal.
- [x] [Acervo híbrido A](acervo-hibrido-a.md#entrega-e-validação--16102026): carteira lateral, seletor móvel, resumo paginado e cadastro de uma parte em três etapas inline; filtros e ações do acervo preservados.
- [x] Revisão por token no servidor, aceite, revalidação de cota/preço e recibo para reconciliar envio incerto; vigilância da parte e monitoramento de movimentos continuam separados.
- [x] 35 testes/319 asserções, Pint, build e Chromium em 1440/1024/390/320 px claro/escuro; evidências e 12 expectativas legadas de texto/preço documentadas na spec, com contraprova das classes anteriores.

Log 15/10/2026 — Spec solicitada para outro agente executar; somente documentação preparada, sem implementação. Referência visual e critérios de aceite estão na spec.

Log 16/10/2026 — Híbrido A implementado com prévia autoritativa e reconciliação de envio; validação funcional/visual e limites registrados na spec e em `assets-privados/acervo-hibrido-a-20261015/`.

## Redesign da agenda de prazos — 15/10/2026

- [x] Referência aprovada aplicada a `/app/prazos`: cabeçalho compacto sem KPIs, lista por dia, seleção e detalhes laterais; tela inteira no celular, Inter e tokens claro/escuro. Sidebar/topbar preservadas, calendário anterior e preferência de visão mantidos.
- [x] Busca, tipos, mês, eventos anteriores, impressão e cópia de CNJ preservados. A tela declara a janela real de 14 dias anteriores + 90 seguintes; não afirma que datas passadas estejam em curso, vencidas ou concluídas, nem acrescenta horários ou cálculo de prazo.
- [x] Monitoramento usa prévia e ativação existentes, com frequência e preço efetivo por mês/verificação do serviço vigente; aceite explícito inclusive a custo zero. Mudança de preço exige nova conferência. ICS em duas etapas, com confirmação própria de substituição/revogação, erros inline e entitlement existente.
- [x] Regressões PHP e Chromium desktop/celular claro/escuro, incluindo foco, teclado, rolagem, falhas, SPA e impressão; dados sintéticos em transação revertida e rede interceptada, sem chamadas pagas.

Contrato, arquivos e evidências: [agenda de prazos](../../verticais/advocacia/feats/agenda-de-prazos.md#redesign-vigente--15102026). Capturas e relatório em `assets-privados/prazos-redesign-20261015/`.

Log 15/10/2026 — Redesign aprovado da agenda implementado com detalhes responsivos e conexão ICS guiada; datas e contratos comerciais preservados.

### Polimento pontual da agenda — 15/10/2026

- [x] Detalhes com espaçamento menor entre data, cliente, evento e processo, preservando corpo rolável e rodapé fixo. Cópia junto ao CNJ, fora do botão de seleção, com feedback visual e anúncio acessível.
- [x] Topo móvel com mês, busca e alternância próximos; impressão no menu de ações secundárias, acessível por teclado/Escape. Setas discretas aparecem quando há filtros fora da área visível; permitem chegar a Eventos anteriores e retornar a Todos.
- [x] Configuração vira a etapa “Confirmar monitoramento”, com cliente/CNJ/classe compactos, frequência e valor efetivo destacados. “Voltar aos detalhes” conserva seleção e formulário; recalcular após divergência de preço conserva a frequência, mas exige nova confirmação. Contratos, cobrança, permissões, cores, agrupamento diário e shell preservados, sem KPIs.
- [x] Google Agenda, Outlook e Apple identificados por logos locais em `public/images/calendarios/`; outro aplicativo usa símbolo de calendário. Sem requisição externa para carregar as marcas. Google: [ativo gstatic](https://ssl.gstatic.com/calendar/images/dynamiclogo_2020q4/calendar_31_2x.png); Apple e Outlook: SVGs do [Simple Icons 11.15.0](https://www.npmjs.com/package/simple-icons/v/11.15.0), com cores aplicadas localmente.

Validação: 40 testes PHP/228 asserções de agenda/ICS/confirmação no banco exclusivo `oficialdata_test_prazos`; Chromium desktop e celular, claro/escuro, teclado, foco, cópia independente, rolagem, ida/volta da confirmação, frequência após 409, assinatura, permissões, SPA e impressão. Fixtures sintéticos em transação revertida e toda a rede do navegador interceptada: nenhuma ativação real nem chamada paga. Capturas e `validacao.json` em `assets-privados/prazos-polimento-20261015/`. Executar o teste existente com `PRAZOS_FIXTURE=/tmp/prazos-polimento-fixture.json` e `PRAZOS_CAPTURAS=/var/www/html/assets-privados/prazos-polimento-20261015` após gerar o fixture isolado. Os estilos/scripts públicos têm versão por `filemtime`; este polimento não altera o bundle Vite.

Log 15/10/2026 — Polimento pontual entregue com detalhes compactos, cópia próxima, topo/abas móveis, confirmação reversível e logos dos calendários; evidências de revisão no diretório acima.

## Desempenho de abertura — 15/10/2026

- [x] Leituras repetidas de conta, plano contratado/efetivo e cotas reaproveitadas somente na mesma request GET de processos, por usuário. Estado nos atributos da request, sem cache persistente: nova navegação relê; POSTs de orçamento, reserva e cobrança e os demais produtos preservam a leitura atual.
- [x] Paginação do acervo conta apenas as chaves dos grupos, sem repetir as subconsultas de movimentações/alterações. A ordenação e os totais dos grupos continuam no agregado original. Campos internos e fontes sem páginas adicionais não consultam acordo/teto por item.

Medição pelo controller + render AJAX do mesmo acervo real, com chamadas HTTP bloqueadas e transação revertida (inclusive o carimbo de leitura da ficha). Não mede rede/navegador nem é promessa de SLA:

| Tela | Antes | Depois | Queries antes → depois |
|---|---:|---:|---:|
| Painel | 7,886 s | 0,645 s | 7.452 → 71 |
| Acervo por cliente | 11,421 s | 1,164 s | 10.678 → 38 |
| Ficha do processo | 0,231 s | 0,083 s | 235 → 29 |

Contraprova por render direto sem reaproveitamento: painel 8,681 s/6.563 queries; acervo 9,487 s/6.466 queries (já com as otimizações de contagem/paginação). Medições resumidas em `assets-privados/processos-performance-20261015/medicoes.json`; markup/CSS preservados.

Validação principal: 83 testes/497 asserções, cobrindo nova request/POST, isolamento por usuário, troca de plano/cota, orçamento, painel, acervo, cobertura e expansão de páginas; Pint. O teste de performance limita o total de queries do render e verifica zero queries nas releituras de conta/plano/cota na mesma página. Rodada ampliada legada: 63 aprovados/10 divergências de expectativas de texto do painel e preços/franquias; esses testes antigos não foram reescritos nesta correção. Nenhuma chamada paga ou migration.

Log 15/10/2026 — Corrigida abertura lenta por milhares de leituras repetidas e trabalho desnecessário na paginação; medições reais e regressões registradas.

Log 03/12/2026: o reaproveitamento passa a valer também no `GET /app/consultas` (só essa URL; subrotas e POST seguem relendo). No teste com plano Essencial a tela foi de 870 para 173 consultas ao banco; `LeituraProcessosTest` limita a 250 e compara o catálogo da tela com o cálculo sem reaproveitamento em três planos.


## Cobertura da busca e cota ordinária — 15/10/2026

- [x] Botão “Ver tribunais e cobertura” com ícone, borda, hover/foco e toque mínimo de 44 px. Abre a cobertura da busca CPF/CNPJ, derivada das mesmas fontes do seletor, com instâncias e classificação `EscadaPlanos::ordinaria`; monitoramento tem cobertura e preço próprios, com unidade dinâmica correta e frequência contratada explícita.
- [x] Cota disponível aparece antes da lista. Ordinárias usam uma unidade por fonte × documento; fontes à parte/excedentes usam saldo. Não prometer inclusão ilimitada nem herdar o preço recorrente do monitoramento. A contagem é de fontes, sem apresentar graus como tribunais distintos.
- [x] Revisão usa `/app/consulta/nova/fontes/calcular-custo` com documento/tipo e fontes selecionadas para aplicar a mesma franquia do motor. Não reserva unidades nem executa consulta; confirmação aguarda valor válido, resposta antiga é ignorada, falha bloqueia e permite recalcular. Preços nas linhas são identificados como valores fora da cota.

Validação: 48 testes PHP/218 asserções (cobertura, orçamento com cota disponível/esgotada, redesign, busca e painel), suítes Node de busca/seleção, máscaras, confirmação e progresso; Pint, build e Chromium desktop/celular claro/escuro. Cenários de cota parcial, falha/recuperação e resposta atrasada com rede interceptada. Evidências em `assets-privados/processos-redesign-20261015/cobertura/`; sem consultas pagas nem mudança da regra de cobrança.

Log 15/10/2026 — Separada cobertura da busca dos preços recorrentes do monitoramento; revisão passou a aplicar cota pelo orçamento oficial.


## Refinamento visual e campo automático — 15/10/2026

- [x] [Prévia aprovada](../../../assets-privados/processos-redesign-20261015/proposta-refinamento-processos.png) aplicada: entrada e atalhos compactos, atenção com movimentações abertas, monitoramentos antes das buscas recentes. Sidebar e topbar preservadas.
- [x] Cartões do painel e da busca destacam classe/CNJ, partes e última movimentação; pasta, foro/vara, valor e distribuição seguem acessíveis em “Dados do acervo”. Abrir, monitorar com confirmação, relatório, seleção e paginação preservados. Acervo mantém a apresentação anterior.
- [x] Progresso recolhe respostas concluídas e esperas adicionais; fonte ativa, parciais e falhas permanecem visíveis. “Ver todas as fontes” é expansível por teclado e não refaz consultas. Resumo mostra processos disponíveis, fontes que responderam e fontes sem resposta; não chama fontes/graus de tribunais distintos.
- [x] Campo universal automático, recomendado ao usuário: CPF com 11 posições, CNPJ com 14 (inclusive letras), CNJ entre 15–20 e OAB com UF. Formatos intermediários numéricos ficam neutros quando ambíguos; não truncar CNJ em 11/14 dígitos. Preserva zeros, correção/caret/seleção, Backspace e composição; digitar não envia consulta. OAB mantém o gate e o fluxo existentes.
- [x] Indicador de rolagem do drawer fica junto ao rodapé, condicionado a conteúdo abaixo, sem pílula cobrindo os campos. Claro/escuro e desktop/celular revistos com dados sintéticos e rede interceptada; nenhuma chamada paga.

Validação: `busca-processos.test.mjs` cobre os quatro formatos, continuidade do CNJ, caracteres/zeros, caret, Backspace e composição; 15 cenários de máscara e quatro suítes Node aprovados. 81 testes PHP/273 asserções de `RedesignProcessosTest`, `ProcessosTelaTest`, `BuscaUnicaTest`, `EsperaForaDoModalTest` e `BuscaComExpansaoTest`; Pint e build. Chromium em 1440/1024/390/320 px, claro/escuro, expansão das fontes, campos, drawers, seleção/foco, vazio/erro, sessão e ciclo SPA. Capturas e relatório em `assets-privados/processos-redesign-20261015/refinamento/`.

Log 15/10/2026 — Refinamento da prévia aprovado implementado com máscara automática dos quatro tipos, cartões mais diretos e progresso recolhível; contratos de consulta/monitoramento preservados.



## Redesign da busca — entregue em 15/10/2026

**Estado vigente: implementado e validado.** Esta seção substitui o estado de preparação do
handoff abaixo. A feature geral continua `em-andamento` pelas demais frentes do produto.

- [x] Busca inline “CPF, CNPJ ou número CNJ”, reconhecimento automático e cobertura; quatro
  atalhos com destinos reais. Buscas recentes vêm dos lotes processuais da conta no banco.
- [x] Revisão em drawer de 580 px, ocupando a tela no celular, com foco contido, Escape e retorno
  ao controle de origem. CPF/CNPJ conserva cadastro, finalidade, exclusões, compatibilidade e
  preço efetivo; CNJ conserva pasta obrigatória, frequência e aceite “Buscar e monitorar”.
- [x] Progresso por chave, a partir da execução e dos resultados persistidos do lote: aguardando,
  consultando, resposta recebida, vazio, parcial, erro, indisponível e sem atualização. Término
  e resposta bem-sucedida têm contadores distintos; encerramento não pinta todas as fontes de verde.
- [x] Resultados parciais autenticados em `?fragmento=processos`; status traz versão do recorte.
  Atualiza só a lista quando muda, conservando seleção, foco e paginação. A relação normalizada
  de CNJs prova o vínculo com o lote, inclusive processos conhecidos; sem relação suficiente,
  mantém a janela do lote/expansões e informa a limitação de buscas simultâneas.
- [x] Linha de base CNJ mantém desfecho explícito e recarga protegida, inclusive sem movimentos;
  leitura cancelada ao sair via SPA, reentrada inicializada e falhas de sessão legíveis.
- [x] Regressões, build e revisão Chromium em 1440/1024/390/320 px, claro/escuro; entrada,
  drawers, parcial/final, falha parcial, sessão expirada e linha de base CNJ. Rede interceptada,
  fixtures em transação revertida no `oficialdata_test`, nenhuma consulta paga.

**Artefatos:** `ResultadoBuscaProcessos`, extensão somente de leitura do `ProcessosController`,
`processos-redesign.css`, `_progresso-busca`, `_resultados-busca` e ajustes locais nos JS existentes.
Relatório individual usa a rota PDF existente; seleção múltipla, comprovante/retry e expansão
paga continuam nos caminhos do produto.

**Validação reproduzível:** `tests/Feature/Monitoramento/RedesignProcessosTest.php` e os arquivos
de regressão listados no handoff; quatro arquivos Node de busca/seleção/progresso/confirmação;
`tests/Frontend/processos-redesign.test.mjs` (Playwright em `video/node_modules/playwright`).
Capturas e relatório: `assets-privados/processos-redesign-20261015/validacao.json`.
A rodada PHP de 108 cenários teve 107 aprovados e uma divergência já presente na baseline:
`BuscaPorDocumentoTest`, “só a parte processual”: abatimento esperado R$ 1,00, atual R$ 3,90.
O redesign não altera esse contrato comercial. A revisão de aparência usa respostas sintéticas;
a disponibilidade e o tempo de resposta dos tribunais não foram homologados nesta tarefa.

Log 15/10/2026 — Híbrido 1+4 implementado: entrada, revisão lateral, progresso persistido e
resultados parciais; cobrança preservada, validação funcional/visual registrada no diretório acima.


## Redesign aprovado — handoff para Sol High — 15/10/2026

**Estado: design aprovado, implementação pendente.** O usuário pediu redesenho integral da
entrada `/app/processos`, busca CPF/CNPJ, busca CNJ e processamento; aprovou a imagem híbrida
das opções 1 e 4 e disse “gostei demais vamos implementar”. Em seguida pediu preparar tudo
para executar com **Sol High**. Não pedir aprovação do design novamente. Esta etapa entregou
somente o plano e a referência; nenhum código da aplicação foi alterado, nenhum teste funcional
executado e nenhuma consulta externa disparada. Ao retomar, implementar até validar a entrega.

**Referência visual aprovada:** [híbrido 1 + 4](../../../assets-privados/processos-redesign-20261015/hibrido-aprovado.png).
Abrir a imagem com o visualizador antes de implementar e comparar capturas com ela ao terminar.
Original preservado em `/root/.codex/generated_images/01a14124-df16-75a0-94d2-2467b4be8d63/exec-32b86c0e-7feb-478a-bb4b-c1294b20471b.png`.
O ativo privado não é versionado; o caminho no workspace é a cópia para continuidade local.

### Direção de interface e limites da imagem

> **Substituída em 25/10/2026** pelo [painel em tabela](#painel-em-tabela--25102026): título
> "Processos" com a busca inline ao lado, sem os quatro atalhos. Os ids da busca e o modal único
> continuam os descritos abaixo.

- **Entrada:** busca grande e central, imediatamente acessível, título “Qual processo você quer
  encontrar?”, campo único “CPF, CNPJ ou número CNJ”, botão “Continuar”, identificação automática
  e link “Ver cobertura”. Não abrir um modal intermediário só para digitar. Não duplicar o campo
  na topbar. Sem autofocus que abra teclado no celular.
- **Quatro atalhos visíveis:** “Meu acervo”, “Monitoramentos”, “Prazos”, “Buscas recentes”, com
  ícone e uma linha explicativa. Desktop em quatro colunas; celular em duas, com alvos de toque
  de pelo menos 44 px. Cada um precisa de destino real. Acervo usa a rota existente; Prazos usa
  `/app/prazos`; Monitoramentos pode levar à seção real da própria página, com foco adequado.
  Não confundir monitoramento individual com vigilância da parte. Buscas recentes deve listar
  lotes processuais reais da conta, com links de retomada, e ter estado vazio; não inventar
  histórico nem usar exclusivamente localStorage como fonte de verdade.
- **Abaixo:** “Precisa de atenção”, prazos/movimentações e monitoramentos reais. Preservar dados,
  estados e ações úteis do painel; reorganizar hierarquia sem amputar funcionalidades.
- **Revisão:** drawer lateral direito, aproximadamente 520–600 px no desktop, tela inteira no
  celular. Cabeçalho com título e fechar; corpo com uma rolagem; rodapé fixo com resumo e CTA.
  Fundo, bordas e texto seguem tokens dos temas. Campo reconhecido, possibilidade de corrigir,
  tribunais/graus compatíveis, filtro, seleção, cadastro/vínculo e preço efetivo antes de enviar.
- **Processamento:** página de destino com título, alvo, passos Busca → Revisão → Resultados,
  cartão amplo com andamento por tribunal/fonte/grau, estados escritos além das cores, contagem
  real e lista parcial. Manter contexto do alvo e acesso ao resultado sem esperar o último órgão.
  Para CNJ, adaptar à linha de base de um processo; não inventar três tribunais.
- **Resultados:** cartões legíveis com CNJ, classe, partes e última movimentação, acesso à ficha,
  monitorar com confirmação e relatório pelos caminhos existentes. Preservar seleção múltipla,
  paginação, comprovante/retry e compra explícita de páginas adicionais.
- **Estilo:** Inter; textos auxiliares ≥14 px e conteúdo/campos 16 px; navy e superfícies leves,
  respiro, contraste claro/escuro. Usar tokens existentes e background inline para badges.
  Escopar CSS ao produto, sem redesenhar sidebar/topbar global nem o componente de progresso de
  todos os outros produtos. A imagem é referência de composição, não fonte de regras comerciais.
- **Corrigir as simplificações do mockup:** números, nomes e tribunais são ilustrativos; não
  cravar cobertura/preço/contagem. Na imagem o cliente aparece opcional, mas **CNJ hoje exige
  pasta e ativa monitoramento**. Nesse caminho manter obrigação, frequência, custo e CTA
  explícito “Buscar e monitorar”. Não transformar o POST de monitoramento em busca silenciosa.
  CPF/CNPJ não deve ativar monitoramento automaticamente. Não prometer prazo de retorno ou
  cobertura nacional completa. Se contar fontes/graus, não rotular como tribunais distintos.

### Artefatos conferidos e mapa para implementação

`artisan route:list --path=app/processos --except-vendor` conferido em 15/10/2026: 26 rotas.
Arquivos abaixo existem e foram lidos nos trechos relevantes. Revalidar ao retomar, pois esta
working tree é produção e tem sessões simultâneas. Os docs de 2026-08/09 contêm histórico;
o código atual prevalece sobre diagramas antigos de URL, preços e comportamento.

| Arquivo | Responsabilidade / pontos de atenção |
|---|---|
| `resources/views/autenticado/processos/index.blade.php` | Entrada atual: faixa navy, ações, atenção, carteira. Nova busca/atalhos entram aqui. |
| `resources/views/components/processos/acoes-cabecalho.blade.php` | Compartilhado com acervo; modal de busca única e botões ocultos `btn-buscar-documento` / `btn-novo-processo`. Evitar IDs duplicados ao pôr busca inline. |
| `public/js/busca-processos.js` | `reconhecer`, `seguirPara`, `iniciarBuscaProcessos`; reconhece CPF/CNPJ numérico/alfanumérico/CNJ/OAB. Hoje fecha modal único, clica botão oculto e preenche o segundo modal. Preservar OAB/gate e compatibilidade com acervo, mas retirar essa experiência intermediária da home. |
| `resources/views/autenticado/processos/_modais.blade.php` | Conteúdo atual dos dois formulários; converter apresentação em drawer mantendo regras/contratos. CNJ tem pasta obrigatória, frequência e custo. |
| `public/js/processos.js` | `initProcessosPage`, `ligarBuscaPorDocumento` (~1841), identificação/cadastro, filtros, totais, exclusões persistidas, envio, seleção e ações. Preferir refatoração localizada, não reescrita indiscriminada de ~2.800 linhas. |
| `resources/views/autenticado/processos/busca.blade.php` | Destino CPF/CNPJ. Hoje esconde lista até `$concluido`, apesar de o controller já consultar processos durante o andamento. |
| `resources/views/autenticado/processos/_banner-progresso.blade.php` | Adaptador de `x-progresso-card`; usado também em index/show/acervo. Novo visual deve preservar ou adaptar consumidores conscientemente. |
| `resources/views/autenticado/processos/show.blade.php` | Destino CNJ; nova experiência de linha de base deve aparecer aqui sem quebrar ficha e ações. |
| `resources/views/autenticado/processos/_lista-processos.blade.php` e `_linha-processo.blade.php` | Relação/ações compartilhadas; reutilizar comportamento e seleção, revisar impacto no acervo se alterar visual. |
| `app/Http/Controllers/Dashboard/ProcessosController.php` | `index` (~88), `busca` (~287), `statusBusca` (~1717), `fontesDoLote` (~1755), `progressoDoLote`, `statusLinhaDeBase`. Possível extensão somente de leitura para histórico/estados/parciais. |
| `resources/views/components/modal-painel.blade.php` | Conferir contrato de foco, Escape e scroll antes de reaproveitar no drawer; não alterar globalmente sem necessidade. |
| `resources/views/autenticado/relatorios/index.blade.php` e `autenticado/investigacao/index.blade.php` | Referências de entrada simples já aprovadas pelo usuário; consultas também têm busca central. |

**Contratos que precisam continuar funcionando:**

1. CPF/CNPJ usa `POST /app/consulta/nova/alvo/resolver`, prefill e
   `POST /app/consulta/nova/fontes/executar`; não criar segundo motor de cobrança. Após sucesso,
   ir a `/app/processos/busca/{loteId}` com contexto `alvo`/`tab` quando existente.
2. CNJ verifica `POST /app/processos/verificar-cobertura` e envia
   `POST /app/processos/monitorar` com `numero`, `cliente_id`, `periodo`; destino é a ficha.
   Não omitir confirmação do monitoramento/custo. Fechar drawer depois do aceite do servidor.
3. Poll CPF/CNPJ é `GET /app/processos/busca/{loteId}/status`; CNJ usa
   `/app/processos/status?ids=...` e/ou status individual. Espera é leitura de banco/cache;
   não fazer consulta externa para atualizar progresso.
4. Seleção de fontes guarda EXCLUSÕES em `processos:busca:tribunais-fora`. Filtro textual e
   “Somente selecionados” não podem mudar total ou payload. Incompatibilidade PF/PJ remove
   fonte da seleção. Manter grafia, identificação e normalização de CNPJ alfanumérico.
5. Identificação/cadastro, finalidade quando exigida, vínculo por conta, saldo/franquia,
   frequência, monitoramento em lote, expansão paga e OAB devem continuar nos fluxos atuais.

### Ponto crítico: progresso verdadeiro e resultados parciais

**Não basta trocar o HTML do spinner.** `statusBusca` hoje retorna `fontes` com chave/nome/sigla,
progresso da fonte atual no cache, desfecho do lote e `encontrados` que conta TODO o acervo da
parte. Isso não prova quantos processos esta consulta devolveu nem o sucesso individual de cada
fonte. `renderEtapasBusca`/`renderStrip` hoje inferem sequência pela fonte/índice. Não usar essa
inferência para pintar tudo de verde ou declarar ausência em fonte que falhou.

- Montar estados por fonte a partir dos resultados persistidos do lote e do estado atual do
  job/cache, com fallback honesto “Aguardando”/“Sem atualização”. Verificar envelope e semântica
  no código real antes de definir sucesso/ausência/falha/indisponibilidade. Separar concluída com
  retorno de concluída sem processos, parcial e erro; contar término e sucesso distintamente.
- A lista de fontes vem do lote efetivamente solicitado, não da seleção atual no navegador.
  Vincular por chave, não índice: cadastro grátis/ordenação do job podem mudar os índices.
- `busca()` já recorta por alvo/conta e por janelas `ultima_vez_visto_em` do lote/expansões, com
  teto `processado_em`; preservar esse recorte. Não vender como relação exata se buscas
  concorrentes contaminarem a janela; preferir vínculo comprovado aos resultados do lote quando
  disponível. Testar consulta repetida que retorna processos já existentes (delta do acervo ≠
  resultados da consulta). Não usar `statusBusca.encontrados` como contagem de achados do lote.
- Expor/renderizar parciais autenticadas reutilizando consulta/partial existente. Pode estender
  resposta de status ou criar modo de fragmento explícito; SPA também usa AJAX, portanto
  `$request->ajax()` sozinho não distingue poll de navegação. Não copiar HTML de página inteira
  a cada tick, não recriar handlers e não perder seleção/foco/rolagem. Atualizar somente com
  versão alterada; respeitar paginação e evitar regressão causada por resposta antiga.
- Cancelar timers/requests ao sair via SPA; proteger reentrada, duplo clique e respostas de
  identificação/cobertura fora de ordem. Fechar/reabrir drawer restaura escolhas corretamente.
  HTTP 401/403/404, rede indisponível, cache expirado e terminal de erro precisam de saída legível.
- CNJ termina por desfecho explícito do job, inclusive sucesso com zero movimentações. Preservar
  proteção de `recarregarUmaVez` e atualização de uma nova consulta na mesma sessão. Não encerrar
  só porque o cadastro foi parcialmente gravado. Não anunciar estorno sem prova do backend.

### Sequência de execução e critérios de aceite

- [x] Design híbrido aprovado e referência copiada para o workspace.
- [x] Rotas/artefatos principais verificados; divergências importantes do mockup identificadas.
- [ ] **1 — Baseline:** reler `docs/README.md`, este plano, design system, `busca-por-documento.md`,
  `espera-fora-do-modal.md`; inspecionar git diff dos caminhos, contratos e testes. Salvar baseline
  somente para comparação, nunca restaurar arquivos inteiros sobre trabalho concorrente.
- [ ] **2 — Entrada e drawer:** implementar busca inline e atalhos, revisão CPF/CNPJ/CNJ,
  acessibilidade e responsividade; preservar acervo/OAB e apresentar custo/compromisso reais.
- [ ] **3 — Progresso/parciais:** implementar dados de estado confiáveis, timeline e lista parcial
  CPF/CNPJ; adaptar linha de base CNJ; resultado final, filtros, paginação e expansão preservados.
- [ ] **4 — Regressões:** executar testes relevantes e acrescentar testes comportamentais de
  isolamento, cobrança/payload, estados/parciais e ciclo SPA onde falta cobertura.
- [ ] **5 — Visual:** Chromium em 1440/1024/390/320 px, claro/escuro, dados sintéticos e rede
  interceptada; conferir início, ambos os drawers, processamento/parcial/final/vazio/erro,
  muitos tribunais, nome longo, foco/hover/desabilitado, Escape/Tab, retorno de foco, tema e
  ausência de overflow. Comparar capturas com referência, ajustar, registrar limites reais.
- [ ] **6 — Registro e entrega:** atualizar este estado e docs de fluxo que divergirem, uma linha
  no backlog, registrar testes/capturas e commitar somente hunks próprios. Relatar resultado e
  limitações. Não concluir apenas com CSS novo e formulário antigo escondido atrás de modais.

Testes existentes para baseline/regressão (executar conforme o trecho alterado):

```bash
node --test tests/Frontend/busca-processos.test.mjs tests/Frontend/processos-busca-documento.test.mjs tests/Frontend/processos-progresso.test.mjs tests/Frontend/processos-confirmacao.test.mjs
docker exec oficialdata-app-test-1 ./vendor/bin/pest tests/Feature/Monitoramento/ProcessosTelaTest.php tests/Feature/Monitoramento/BuscaUnicaTest.php tests/Feature/Monitoramento/BuscaPorDocumentoTest.php tests/Feature/Monitoramento/BuscaAlvosDaBaseTest.php tests/Feature/Monitoramento/EsperaForaDoModalTest.php tests/Feature/Monitoramento/BuscaComExpansaoTest.php tests/Feature/Monitoramento/AcervoPorClienteTest.php tests/Feature/Monitoramento/VinculosENumerosTest.php
```

Conferir ambiente de testes isolado antes de rodar; nunca preparar fixtures na base de produção.
Pint somente nos PHP alterados; `node --check` nos JS. Rodar build se mudar bundle/classes que
dependem dele; não presumir Node compatível com Vite 7. Para navegador, aproveitar padrão de
`tests/Frontend/consulta-mesa.test.mjs`: Blade/layout real renderizado com fixture em banco de
teste e requests interceptados. O script aponta para `video-demo/node_modules/playwright`;
**disponibilidade de Playwright não foi verificada nesta etapa**, localizar instalação atual.
Capturas em `assets-privados/processos-redesign-20261015/`; binários nunca em `docs/`.

**Segurança da working tree:** havia centenas de alterações de outras sessões. Em leitura de
15/10, os principais index/busca/_modais/JS/controller estavam limpos; `processos/oab.blade.php`
já estava modificado por terceiros, assim como este README e backlog. Relê-los antes de editar;
usar patches localizados. Não usar restore/reset/stash global nem `git add .`. Não editar vendor,
não criar migrations, não disparar chamadas pagas para validar aparência. Esta tarefa não
autoriza alterar cobertura, fonte, fornecedor, preço, franquia ou contrato de monitoramento.

Log: 15/10/2026 — Híbrido 1+4 aprovado; handoff solicitado para Sol High, com imagem, mapa do
código, cuidados comerciais/progresso e roteiro de validação. Implementação ainda não iniciada.

## Atualização vigente — 09/10/2026

- [x] Contador de vagas semanais da conta no painel de contratação, no modal e na opção “Semanal · a cada 7 dias”; consulta `FranquiaPartes`, compartilhada com membros. Limites mantidos1/2/3/5/10. Nenhuma alteração em cobertura ou cobrança das outras frequências.

- [x] Planos novos não incluem processos individuais de terceiros. OABs1/3/5/10; Empresarial/Parceiro15. Vigilância por parte possui combinações semanais1/2/3/5/10 nas fontes elegíveis, conta cliente×tribunal×grau. `FranquiaPartes` soma custos dos portais, tetoR$ 0,08/tentativa, intervalo≥7 dias (inclusive virada do ciclo), máximo6/ciclo/combinação com capglobal. Coluna`vigilancias_parte.inclusa_plano` congela inclusão; perda de direito pausa sem débito automático. Fora da cota, tabela paga com piso de todos os custos do destino. Trial manual7 dias também participa; histórico antigo preservado.


> **Organização judicial (07/10/2026):** trabalhar pelo [índice por estado](../../provedores/tribunais/estados.md), que leva à memória de cada tribunal. A frente atual e as pendências ficam no índice e na ficha do tribunal. Contratos e smokes continuam nos provedores de cada sistema.

# Monitoramento de movimentações processuais

## Leitura dos PDFs — 14/10/2026

- [x] PDF individual/lote: valor da ação e débito salvo na abertura, eventos e procedência; índice com número CNJ legível. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


- [x] 2026-10-13 — Carteira TJGO agrega arquivados/padrão com retomada/deduplicação; limites na [memória do tribunal](../../provedores/tjgo/projudi.md#integracao-da-carteira-e-api--13102026).19 testes/107 asserções e replay transacional revertido com respostas reais; UI OAB revisada nos dois temas/desktop/celular. Log13/10/2026: checkpoint versão2 e limite conjunto entregues; carteira atual ao vivo da inscrição própria pendente.

- [x] 2026-10-11 — Usuário 1 alterado de `imediato` para `diario`, por solicitação: DJEN e demais alertas de monitoramento aguardam o resumo único das 18h (America/Sao_Paulo), inclusive prazos/decisões. Preferência relida em produção, sem e-mails imediatos pendentes na fila; dry-run encontrou 1 alerta para o resumo. Sete testes/19 asserções de cadência e gravação aprovados, sem envio manual.

Log 11/10/2026: excesso de avisos explicado pela cadência `imediato` ainda persistida; aplicada a preferência diária existente à conta 1 e corrigida a pendência documental do digest já implementado.

- [x] 2026-10-08 — Consulta administrativa TJGO por número ligada ao acervo, sem cobrança
  adicional; escopo e prova exclusivamente no [contrato PROAD](../../provedores/tjgo/proad.md).

- [x] 2026-10-08 — Publicações TJGO na ficha do processo, sob demanda/paginadas e sem cobrança
  adicional; escopo e prova mantidos exclusivamente na [ficha TJGO](../../provedores/tjgo/README.md#publicacoes-por-cnj--prova-gratuita-em-08102026).
  39 testes/493 asserções, controller/origem real sem débito, revisão visual desktop/celular
  em claro/escuro com alternância. Originais e demais pendências continuam na memória do tribunal.

Log 08/10/2026: seção independente de publicações TJGO entregue na ficha; propriedade da conta,
paginação, leitura segura e limites conferidos, sem mistura com timeline ou alteração de fonte.

- [x] 2026-10-04 — O card compacto “Seu plano” mostra vagas disponíveis de monitoramento sem deslocar o painel.

## Bahia — carteira OAB pela Militância e pelo PJe

- [x] 20/12/2026 — A OAB do Jurídico e o monitoramento compartilham a [busca no PJe do TJBA](../../provedores/tjba/sistemas.md#carteira-oab-no-pje-2x). O PJe só acrescenta processos cuja ficha confirme a inscrição.

Log 20/12/2026 — A fila retoma a Militância por lotes e o progresso distingue os dois graus do PJe. Uma leitura parcial identifica os graus pendentes e preserva os vínculos confirmados.

Log 20/12/2026 — A paginação e a navegação pelo teclado no celular mantêm a ordem da carteira quando o PJe entra na busca. Cada sistema e grau do TJBA tem uma chave própria.

- 2026-10-04 — Busca de outras vias públicas: pautas eproc por OAB/vara e sessões acessíveis, apenas vazios nos recortes testados; SAIPRO403/404. Sem fonte adicional homologada, investigação não comprova carteira integral.

- 2026-10-04 — Solicitação de integração oficial enviada à SETIM por autorização do usuário; SMTP confirmou aceite. Aguarda resposta em contato@oficialdata.com.br, cobertura integral ainda pendente.

- [x] Importação OAB Projudi valida relação integral, total exato, CNJs únicos e segmento TJBA antes de vincular. Captura real BA60205 atende 575/575 únicos; truncamento/contagem/duplicação/outro tribunal rejeitados nos testes. Carteira/jobs: 18 testes/61 asserções.

- [x] Falha/`retry` do Projudi na carteira OAB não carimba conclusão: vínculos positivos permanecem, outros portais são consultados e a exceção sobe ao job para nova tentativa. Regressões de carteira/jobs: 14 testes/45 asserções, Pint aprovado.

- [x] Reconsulta real da carteira somente por CNJ, sem URL fornecida: dois processos com registros de origem/recurso localizados na ficha de origem, 126/120 eventos. Novos processos da carteira continuam exigindo ativação do acompanhamento; importação não altera essa escolha.

- [x] Modelo recuperação/falência 4 positivo por CNPJ Friggoms: 2 linhas/1 CNJ, também contido na lista cível (sem ganho adicional provado nesse exemplo). Fonte `tjba_carteira_falencias_cnpj` registrada/ativa para consulta e vigilância PJ de primeiro grau; deduplicação e escopo preservados, sem movimentos. Capturas reais e regressões: 71 testes/318 asserções.
- [ ] Insolvência modelo 5 somente vazio; não ativada sem positivo. Carteira documental exclui baixa definitiva/segredo/juizados e pode atrasar até 48 horas (Provimento 11/2025); aviso incluído nos resultados, cobertura integral ainda não comprovada.


- [x] Descoberta CNPJ adicional investigada: certidão INSS primeiro grau retorna 24.412 CNJs únicos (24.439 linhas), todos com documento exato. Modo interno `tjba-certidoes/carteira` valida/deduplica sem PDF ou movimentos. Certidões vazias de juizado/segundo não provam ausência. Provider 7 testes/28 asserções.
- [x] Fonte `tjba_carteira_cnpj` ativa na consulta e vigilância: lista adicional PJ de primeiro grau, cadastro confirmado, sem movimentos, falha do principal não bloqueia os outros acervos TJBA; CPF não é enviado a essa origem. Preserva fichas existentes. Captura real 24.412 CNJs normalizada abaixo de 256 MB; integração/provider 13 testes/64 asserções.
- [ ] Carteira integral CPF/CNPJ ainda sem prova; Suíte PartesEVigilancia auditada: cobertura isolada do catálogo e calendário estabilizado; 72 testes aprovados/250 asserções e seis expectativas comerciais antigas ainda pendentes, separadas dos fluxos TJBA aprovados.

- [x] Localização automática por CNJ via API oficial → ficha pública Projudi: seis processos reais, 616 eventos; conector final por número sozinho confirmado com 126 eventos, sem captcha. Gate `TJBA_PROJUDI_LOCALIZAR_FICHA_API`, CNJ estrito, recursais não convertidos. Projudi/roteamento 17 testes/60 asserções.

- [x] Integração automática à carteira, coleção validada antes da transação; preserva ficha existente e monitoramento, deixa sistema/grau desconhecidos nulos, vínculos idempotentes e origem DJEN+tribunal. Falha não marca conclusão; cobertura BA parcial. Leitor e integração: 10 testes/47 asserções, Pint aprovado.
- [x] Gate publicado no app, três workers e scheduler; fila reiniciada graciosamente. Runtime confirmou Militância ativa e cobertura BA parcial. Busca desde 1900 reconfirmou 3.841 CNJs/15.598 atuações em 16 páginas.
- [ ] Resolver sistema/grau dos novos CNJs e homologar carteira integral CPF/CNPJ e acompanhamento de todos os acervos.
- [x] Grau desconhecido TJBA: alternativas após ausência confirmada incluem PJe 1º/2º, sem repetir fonte nem consultar SAJ histórico. Grau explícito conserva restrição. Projudi/roteamento: 15 testes/51 asserções.
- [x] Teste ponta a ponta da varredura com respostas simuladas: ausência no primeiro grau, ficha no segundo, persistência de grau/fonte/ato histórico e proveniência Militância. Exceção na alternativa interrompe o fluxo; status da tentativa anterior não é reutilizado. Varredura: 25 testes/90 asserções.

## Bahia — Projudi integrado em 2026-10-04

- [x] Terceira amostra origem/recursal: CNJ 00367753520198050001, 126 eventos nas duas fichas, descrição/data idênticas e sequência contínua. Bootstrap público completo necessário. Homologação geral do acervo recursal continua pendente.

- [x] Investigação sem advogado BA: pauta pública com 21 recursos; duas fichas recursais abertas sem login, com 81/140 eventos idênticos aos históricos de origem, lidos pelo parser atual. API unificada falha para OAB positiva; DataJud não descobre por documento/OAB.

- [x] Provider/fonte/registry/resolver/catálogo/preço/marca/presenter/comando integrados para primeiro grau.
- [x] Gate Projudi ativo; config publicada no app, três workers e scheduler; reinício gracioso da fila emitido e runtime confirmou fonte pronta/roteador/provider.
- [x] 106 testes/347 asserções: TJBA, Projudi, varredura, persistência e OAB; Pint e diff-check concluídos. Fonte final independente do PJe reconferida em 12 testes/39 asserções.
- [x] Conector final comprovado na origem: INSS 5 processos; BA60205 sem complemento 575 CNJs em 21 páginas; número 0011261-07.2024.8.05.0001 com 112 eventos, também confirmados manualmente pelo usuário.
- [x] Busca nominal Projudi publicada no app/workers/scheduler: INSS 63/63 CNJs únicos em três páginas; candidatos sem identidade confirmada e aviso de homônimos. Testes Projudi: 14/49; conjunto TJBA/varredura/persistência/OAB: 116/369; Pint aprovado.
- [x] Persistência preserva identidade não confirmada na completação/varredura por CNJ; leitura do processo não comprova vínculo documental. Teste cobre manutenção da hipótese e confirmação posterior por busca documental; persistência 30 testes/97 asserções, Pint aprovado.
- [x] Filtros e contagem estáveis, CNJs únicos, sequência de eventos contínua; falha não vira ausência nem carteira parcial aceita.
- [x] Monitoramento preserva origem Projudi; relação sem ficha não cobre eventos; ausência por número consulta todos os acervos atuais alternativos.
- [ ] Carteira integral TJBA: descoberta PJe bloqueada, Projudi público força ATIVO, sigilosos sem credencial disponível; CPF positivo, descoberta integral recursal Projudi e porta pública eproc 2º pendentes.

A descoberta percorre toda relação, detalha até três fichas e encaminha as demais ao job existente
de completação pelo endereço público, sem novo captcha. Acompanha os monitorados por número.
Observações públicas embutidas no HTML são preservadas no teor: captura real com 112 eventos
 e 16 observações, inclusive enriquecimento de atos já salvos sem alertas/duplicação. Não
 equivale à entrega de todos os anexos ou de conteúdo não publicado no HTML.

## Bahia — PJe validado em 2026-10-04

- [x] PJe 1º e 2º graus implementados para consulta/acompanhamento por número; fichas reais
  integralmente paginadas (44/16 movimentos), fonte → resolver → normalizador comprovados.
- [x] Gate ativo; app, três workers e scheduler atualizados. Runtime confirmou Bahia nos dois graus
  e PJe fora da descoberta por documento/OAB. Catálogo e ressalvas declaram consulta por número.
- [x] Descoberta ampla bloqueada: o paginador nativo do TJBA rejeita o captcha na página 2 e
  mistura a listagem geral. CPF/CNPJ, nome e OAB não vendidos pelo PJe, sem cobrança nessa tentativa.
- [ ] Descoberta PJe por parte/OAB, CPF positivo e OAB positiva: aguardar pesquisa filtrada confiável.

Eproc 1º e histórico SAJ 1º/2º continuam ativos; SAJ fora do acompanhamento. Cobertura atual
não equivale a carteira completa nem a todos os acervos do TJBA. Projudi primeiro grau integrado.
Contrato e evidências: [provedor TJBA](../../provedores/tjba/sistemas.md).

- [x] 2026-10-01 — Grupo Jurídico com Processos, Prazos e audiências e Vigilância diretos; as quatro abas processuais permanecem para navegação interna, com URLs e Ctrl+K preservados.

> **Status:** em andamento — painel, acervo e cobertura implementados; os planos históricos abaixo não representam o estado completo atual.
> **Owner:** Felipe
> **Backlog:** adicionar entrada em `docs/backlog.md`

## Correção da integração em 2026-09-21

- [x] Lote 700: ambos os graus falharam antes da chamada externa porque `ProjudiPublicoProvider` não implementava `ConsultaProvider`. Interface e `nome()` adicionados; teste de regressão cobre `ProviderResolver` → `ProviderObservado`, caminho usado pelos jobs. Lote original sem cobrança e sem consulta ao TJPR.

## Ajustes recentes de interface

- [x] 2026-09-21 — Logos dos modais padronizadas em quadrados de 40px; TJPR, TJSC e TJAL exibem apenas o símbolo por janela CSS curada, preservando arquivos originais e proporções.

- [x] 2026-09-21 — Logos locais nos modais de cobertura, busca por documento e seleção da vigilância, com componente compartilhado também nas coberturas TRF/CEAT. SVG ou imagens com resolução superior ao tamanho exibido; TRTs usam símbolo nacional da Justiça do Trabalho. TJAL/TJMS usam marcas oficiais no lugar de símbolos estaduais; procedência em `config/orgaos.php`.

- [x] 2026-09-21 — Cobertura dos tribunais em lista compacta com instâncias e valores alinhados, siglas em ordem natural (regiões numéricas), busca preservada e linhas responsivas.

- [x] 2026-09-21 — Modal da chave eproc com identificação destacada, campo em card próprio, orientações resumidas, aviso contextual de substituição/remoção e resultado acessível; ações no rodapé fixo.

- [x] 2026-09-21 — Lista da busca por documento ordenada pela sigla do tribunal e pelo grau:
  1º e 2º juntos, TJs em ordem alfabética e TRFs por região. Ordem independente do catálogo
  e dos nomes comerciais; compartilhada por painel e acervo.

- [x] 2026-09-21 — Busca por CPF/CNPJ com janela de até 1120 px, identificação no topo,
  tribunais em linhas e total/ação no rodapé fixo. Filtros por nome/sigla e somente selecionados
  afetam só a visualização; fontes ocultas pelo filtro continuam no total e envio. Seleção salva
  e compatibilidade PF/PJ preservadas. Mesmo componente no painel e acervo.

- [x] 2026-09-20 — **Ampliação RS/SC/PR implementada com gates desligados:** quatro fontes eproc
  nos dois graus de RS/SC e duas fontes SCMPP/Projudi por número no PR. Reutilizam roteamento,
  persistência e varredura. Corrigidos uso da chave opcional no eproc, consulta por número quando
  há chave no grupo, identificação do processo retornado e declaração de histórico incompleto.
  Fallback HTTP alternativo no SC; portal assistido nos três estados. **Não está liberado para
  produção:** RS segue em 403; SC tem número/CNPJ positivos com Turnstile e aguarda CPF/acompanhamento; PR recusa acesso anônimo previsto no §5º. Sem PJe,
  DataJud ou DJEN na ampliação. [RS](../../provedores/tjrs/eproc.md),
  [SC](../../provedores/tjsc/eproc.md), [PR](../../provedores/tjpr/scmpp.md).
- [ ] Homologar RS/SC com respostas reais nos dois graus e PR após esclarecer acesso anônimo com SETI; só então
  ativar a cobertura. Testes simulados não autorizam anunciar histórico integral ou cobertura real.

- [x] 2026-09-19 — **Colégio Recursal do TJSP (`cposgcr`) entrou como segunda porta do 2º grau
  e-SAJ**, junto do `cposg` (Câmaras) — acervo separado, também indexado por documento, com
  interseção zero medida (INSS: 495 × 2 processos). Roda sempre na página 1 da busca por
  documento, não só quando a porta principal diz vazio. `TribunalRouter` segue com uma fonte por
  tribunal+grau — `cposgcr` é chamada de dentro do `tjsp_esaj_segundo_grau`, não fonte nova.
  Detalhe, gap de paginação e testes: [e-SAJ direto](esaj-direto.md#colégio-recursal-do-tjsp-cposgcr--segunda-porta-do-2º-grau-2026-09-19).

- [x] 2026-09-17 — **Cobertura estadual foi de 7 para 8 tribunais: TJRJ entrou pelo eproc, nos DOIS graus** (o 2º pelo host de consulta pública `eproc2g-cp`, só pela saída residencial). Busca por número e por CPF/CNPJ, trilha completa e prazo declarado no evento. A instalação exigiu três chaves novas no `EprocProvider` — Turnstile, fixar o único nó do balanceador que atende e sessão com captcha para abrir ficha — e as duas revendas do TJRJ saíram da prateleira. E2E real: R$ 0,01 por busca ([eproc direto](eproc-direto.md#tjrj--a-instalação-que-mudou-três-regras-da-família-2026-09-17)).

- [x] 2026-09-16 — 🔴 **Processo não nasce mais sem pasta.** `App\Services\Monitoramento\ParteDoProcesso`
  virou a decisão única de cliente/participante na criação: parte escolhida (id de outra conta agora
  é **422**, não mais zerado em silêncio) → pasta do processo **principal** quando é apenso →
  empresa própria → recusa. O que motivou: 3 dos 5 processos monitorados de uma conta estavam sem
  pasta, todos apensos do mesmo pai, e sem pasta cada um vira uma chamada paga própria
  (`chaveDeVarredura()` → `avulso{id}`). O modal perdeu a opção "Sem vínculo"; o grupo "Sem vínculo"
  do acervo sobrevive como **balde de conserto**, com a ação `Vincular` em cada linha órfã e
  sugestão pronta. Sem backfill automático, de propósito — ver
  [acervo por cliente](acervo-por-cliente.md#sem-vínculo-virou-balde-de-conserto-2026-09-16) e
  [apensos](../../verticais/advocacia/feats/apensos-e-processos-ligados.md).

- [x] 2026-09-15 — **Cobertura estadual foi de 6 para 7 tribunais: TJMG entrou pelo eproc**, 1º e 2º grau, com busca por parte e trilha completa. No mesmo dia as 5 leituras pelo PJe saíram do projeto, e com elas TJMA, TJPE e TRF1 ficaram sem cobertura — a família e-SAJ/eproc não os atende. A agenda de prazos passou a funcionar fora do e-SAJ: o eproc declara a data inicial no próprio evento ([eproc direto](eproc-direto.md), [lacunas §1](lacunas-cobertura.md)).

- [x] 2026-09-10 — Atualização após “Monitorar também” identifica o resultado da consulta, permitindo novas atualizações do mesmo processo na mesma aba sem loop de recarga; 6 testes JavaScript passaram, incluindo marca antiga de sessão.

- [x] 2026-09-10 — Processos ligados: ficha existente abre sem nova consulta/cobrança; consulta em andamento mantém o cartão padrão mesmo após gravar o cadastro, e a conclusão atualiza a ficha também quando retorna zero movimentações. Validação: 68 testes de espera/vínculos e 4 testes JavaScript; nenhuma chamada paga.

- [x] 2026-09-09 — Seletores de clientes nas buscas por CNJ e CPF/CNPJ usam `Cliente::nomeExibicao()` com os campos de PF/PJ carregados e ordenação pelo rótulo; cadastros sem nome exibem documento formatado (ou ID). Corrigidas opções em branco para PF. `ProcessosTelaTest`: 22 testes, 94 asserções, incluindo renderização nos dois seletores do painel/acervo e isolamento entre contas.

- [x] 2026-09-09 — “Escolher partes e tribunais” segue os modais de cobertura e busca: largura de 960 px, cabeçalho destacado, frequência e seleções numeradas, partes na lateral, tribunais em cards com preço e resumo no rodapé fixo. Celular mantém abas e rolagem única; nomes completos, foco visível e filtro com rótulo acessível.

  Validação: Blade renderizado como `www-data` com dados fictícios; Chromium em 320, 390, 640, 768 e 1440 px, claro/escuro, sem overflow horizontal e com rodapé visível. Abas, seleção, frequência e fechamento passaram sem erro JavaScript. `PartesEVigilanciaTest`: 30 passaram e 48 falharam, incluindo ausência de `vigilancias_parte`/`participantes.documento` no banco de testes e expectativa de preço divergente; suíte não está verde.

- [x] 2026-09-08 — Histórico inicial e ampliação do histórico separados de novidades por `processo_movimentacoes.historica`; badges, filtros, painel, trava e linha do tempo usam a mesma classificação. Badge âmbar conta todos os processos sem monitoramento; [detalhes e validação](acervo-por-cliente.md#historico-e-novidades).

- [x] 2026-09-08 — Clientes do acervo em lista com divisórias, identificação e avisos à esquerda, métricas alinhadas e ação à direita; layout responsivo, sem espaço reservado para avisos ausentes; [detalhes](acervo-por-cliente.md).

- [x] 2026-09-07 — Acervo redesenhado com grade inicial de clientes na largura inteira, painel aberto somente após seleção e retorno à grade; busca e paginação dentro do cliente (15 processos, acesso além dos 200), filtros e página retomados ao selecionar novamente e cards com partes, identificação e movimentação expansível; [estado e validação](acervo-por-cliente.md).

- [x] 2026-09-07 — Cobertura da vigilância exibe preço unitário por varredura e tribunal/grau via PrecoMonitoramento::anotarCobertura, conforme o plano do usuário, sem multiplicação pela frequência mensal.

- [x] 2026-09-07 — Cadastro na busca compactado: documento novo usa o nome editável sem ficha duplicada, aviso repetido removido, espaçamentos menores e custo alinhado à contagem em card lateral compacto.

- [x] 2026-09-06 — Busca por CPF/CNPJ: a seleção de tribunais deixou de ser descartada a cada abertura do modal (`localStorage['processos:busca:tribunais-fora']`, guardando as exclusões) e o botão passou a dizer `Buscar em N tribunais · R$ X,XX`. O lote #591 saiu nos 17 tribunais com o usuário achando que marcara 2 — ver [`busca-por-documento.md`](busca-por-documento.md).

- [x] 2026-09-07 — Botão de entrada e modal por CNJ renomeados para “Buscar por número CNJ”, com identificação em card, título destacado, custo por verificação em card e ação explícita “Buscar e monitorar”.

- [x] 2026-09-07 — Busca por CPF/CNPJ compartilhada pelo painel e acervo: modal de 960 px, identificação lateral, tribunais em cards com seleção e preços, custo em card na coluna esquerda e ação no rodapé; celular em coluna única, seguindo Cobertura e limites.

- [x] 2026-09-06 — Restaurada largura do redesign (modal 960 px, lateral 240 px); textos de funcionamento e limites encurtados em processos/acervo e vigilância, mantendo ressalvas e regras de cobrança. Lateral sem rolagem própria.

- [x] 2026-09-06 — Corrigido 500 do modal causado por cache Blade gerado como root. Propriedade de `storage/framework/views` restaurada para `www-data`; executar cache de views com `docker exec --user www-data oficialdata-app-1 php artisan view:cache`. Renderização real como www-data e 7 testes de cobertura validados.

- [x] 2026-09-06 — Contexto da cobertura em coluna mais larga, tipografia de 14 px e espaçamentos compactos, sem rolagem própria. Somente o catálogo rola no desktop; celular mantém fluxo único.

- [x] 2026-09-06 — Redesign do modal de cobertura: painel lateral com total e limites, catálogo em cards com preços por grau, busca local por sigla/estado sem distinção de acentos, resultado vazio e rodapé fixo. Layout de uma coluna no celular, cores dos temas claro/escuro.

- [x] 2026-09-06 — Modal compartilhado de cobertura no painel, acervo e vigilância: título com hierarquia própria, contagem junto da lista, largura de 768 px no desktop, descrição e instâncias sem truncamento no celular e ressalva com borda âmbar. Build e compilação Blade concluídos; `CoberturaTribunaisTest`: 7 testes, 24 asserções.

## Página pública de Processos

- [x] ~~`/solucoes/monitoramento` mantém a URL existente e usa `resources/views/landing_page/solucoes/processos.blade.php`~~ Desde 10/12/2026 a URL redireciona (301) para `/advocacia` e a view foi apagada; o catálogo público nomeia a entrada do menu como **Processos**. Header e rodapé permanecem compartilhados.
- [x] Demonstração fictícia com contexto do caso, três movimentações selecionáveis por rádio nativo e teor/contexto adjacente no celular; CSS isolado em `.od-processos`, em `public/css/solucoes-processos.css`.
- [x] Busca, acompanhamento periódico, publicações DJEN, vigilância e agenda distinguidos. Datas de movimentação não representam vencimentos; agenda indica início do prazo, sem prometer cálculo jurídico. Preços/cotas remetem à página canônica e à prévia autenticada, sem valores duplicados.
- [x] Vídeo de 44s integrado em 2026-10-06 antes do caso interativo, substituindo a seção descritiva. Cena de agenda corrigida em `video-demo/src/ProcessosCommercial.tsx`: audiência fictícia de conciliação, não vencimento. Desktop/mobile e posters versionados vêm de `DemonstracoesPublicas`; controles nativos, sem autoplay, preload none, moldura reta e troca responsiva em `public/js/solucoes-processos.js`. Condições recolhidas mantêm distinção de DJEN/tribunal/início de prazo. Build/Pint e 11 testes/132 asserções passaram; vídeos de 44,04s decodificados integralmente e reprodução validada na URL real em 1440/900/390/320 px, claro/escuro. Screenshots revisadas, sem overflow ou erros JS; teclado e alternância de tema conferidos. Mobile em emulação.
- [x] Build aprovado; 24 testes públicos passaram. ProcessosTela/AgendaPrazos: 50 testes/252 asserções passaram isoladamente; a primeira execução combinada apresentou 38 falhas, incluindo tabela `whatsapp_agentes` ausente, não reproduzidas na repetição. Chromium na URL real em 1440/900/390/320 px claro/escuro: screenshots revisadas, seleção, teclado/foco, tema e ausência de overflow/erros JS. Mobile em emulação, sem aparelho físico.

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`acervo-por-cliente.md`](acervo-por-cliente.md) | Acervo em tela própria + leitura por cliente |
| ✅ `concluido` | [`busca-por-documento.md`](busca-por-documento.md) | Busca de processos por CPF/CNPJ |
| ⏳ `em-andamento` | [`eproc-direto.md`](eproc-direto.md) | TRF6, TJMG e TJRJ operacionais; RS/SC implementados, aguardando homologação |
| ✅ `concluido` | [`espera-fora-do-modal.md`](espera-fora-do-modal.md) | A espera sai do modal |
| ✅ `concluido` | [`colar-varios-cnj-acompanhamento.md`](colar-varios-cnj-acompanhamento.md) | Tela própria de acompanhamento do lote colado, estilo Rede Oficial (entregue em 2026-10-24) |
| ✅ `concluido` | [`colar-varios-cnj-conferencia.md`](colar-varios-cnj-conferencia.md) | Drawer do lote colado com conferência ao vivo, correção na linha, pasta existente e rascunho (entregue em 2026-10-24) |
| ✅ `concluido` | [`linha-do-tempo.md`](linha-do-tempo.md) | Linha do tempo do processo (`/app/processos/{id}`) |
| 🟡 `em-andamento` | [`monitorar-a-partir-do-card.md`](monitorar-a-partir-do-card.md) | Botão "Monitorar" nos processos listados nos cards de consulta (processo e/ou vigilância, cobertura pelo `TribunalRouter`) |
| ✅ `concluido` | [`painel-precisa-de-voce.md`](painel-precisa-de-voce.md) | Painel `/app/processos` — "o que precisa de você" |
| ✅ `concluido` | [`estudo-cobertura-e-fila.md`](estudo-cobertura-e-fila.md) | Estudo de 2026-10-01: cobertura, busca (número/CPF/OAB), frescor, custo e fila por sistema |
| ⏳ `em-andamento` | [`fila-varredura.md`](fila-varredura.md) | Redesenho da fila da varredura (despacho por origem, vencimento espalhado, prioridade, medidor) |
| ⏸️ `pendente` | [`eproc-expansao-2026-10.md`](eproc-expansao-2026-10.md) | Spec para outro agente: eproc do TJAC, TJMS e TJSE (roteamento por número), TJTO a investigar |
| ⏸️ `pendente` | [`eproc-trf2.md`](eproc-trf2.md) | Spec para outro agente: eproc do TRF2 (JFRJ, JFES, 2º grau), campos sorteados, seção pelo número |

## Contexto

### Expansão Bahia — descoberta em 2026-10-03

- [x] Investigar eproc/e-SAJ com smokes reais, comparar com SP e registrar contrato/custo.
- [x] Implementar/ativar eproc 1º e histórico SAJ 1º/2º, com eixo nominal e comando de quatro eixos.
- [ ] Comprovar CPF positivo e CNPJ positivo no legado com alvo autorizado; medir longevidade de ficha eproc.

[Contrato, matriz e plano de implementação TJBA](../../provedores/tjba/sistemas.md),
[smokes](../../provedores/tjba/smokes.md).

| Porta | Evidência medida | Consequência |
|---|---|---|
| eproc 1º grau | CNPJ 34 processos, OAB 2, número 1; nome exige selecionar pessoa; ficha com 29/29 eventos, até 17/09/2026 | Motor atual reutilizável, três fichas fora da sessão sem novo captcha (29/9/1 eventos); nome implementado; CPF fornecido vazio, positivo pendente |
| e-SAJ direto | timeout direto e 502 via ISP com controles positivos | Não depender deste HTML para a entrega |
| API oficial, SAJPG/SAJSG | número/nome/OAB positivos; fichas 82/296 movimentos, antigos (até 2020) | Adapter ativo nos dois graus, somente histórico; fora do acompanhamento e da persistência no acervo atual |
| eproc 2º grau | porta não localizada | Não anunciar cobertura |

Implantação eproc gradativa: não declarar cobertura estadual integral. Treze captchas medidos,
US$ 0,0715 total (13 tarefas); custo estimado local R$ 0,04/tentativa. Gates publicados, nenhum
processo persistido ou cliente debitado. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-20261003/`.

Feature pedida por sócio: avisar o cliente quando um processo dele se mexe. O produto atual já
monitora **regularidade** (certidões, situação cadastral) via `MonitoramentoAssinatura`; falta
monitorar **andamento processual**.

Decisão tomada em 2026-07-31, depois de medir as alternativas: **fonte única InfoSimples**, via
`tjsp_primeiro_grau` (e irmãs processuais). Ver [Alternativas descartadas](#alternativas-descartadas).

## Base de evidência — smokes pagos (2026-07-31)

Nove chamadas reais, R$ 1,80 no total, alvo `02558157000162` (Telefônica Brasil / Vivo — litigante
massivo, escolhido porque smoke que só produz "nada consta" não valida fonte de lista).

| # | chamada | resultado |
|---|---|---|
| 1 | `tjsp_primeiro_grau` pág. 1 | `200`, 25 processos, `paginas: 40` |
| 2 | idem pág. 40 | `200`, 25 processos — distribuições mais **antigas** (2018) |
| 3 | idem pág. 2 | `200`, 25 processos — **5 repetidos da pág. 1** |
| 4-5 | repetição das págs. 1 e 2, ~40 min depois | conjunto da pág. 1 **mudou**; da pág. 2 manteve-se, com ordem trocada |
| 6-8 | págs. 3, 4, 5 | bloco contíguo para medir cobertura real |
| 9 | pág. 1 com `processo=0041913-62.2006.8.26.0224` | `200`, 1 processo, `paginas: 1`, **ainda 5 movimentações** |

Corpus resultante: **70 processos distintos, 350 movimentações, 95 rótulos distintos.**
JSON cru preservado (`tjsp_p{1,2,40}.json`) — reler é grátis, repetir custa outra consulta.

O comando ganhou `--dump=` e `--pagina=` para isso (`ConsultaSmokeFonteCommand`): o sumário só
imprimia as *chaves* do 1º item, e coleção aninhada e ordem só se leem no cru.

## Contrato da fonte

`data[0]`: `pagina_atual`, `paginas`, `processos[]`, `site_receipt`.

Cada item de `processos[]` traz o núcleo identificador (`processo`, `classe`, `assunto`, `foro`,
`vara`, `juiz`, `distribuicao`, `valor_acao`, polos conforme a classe) mais as coleções aninhadas
`ultimas_movimentacoes`, `peticoes_diversas`, `incidentes`, `apensos`, `audiencias`,
`historico_classes`.

```json
"ultimas_movimentacoes": [
  {"data": "31/07/2026", "movimento": "Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026"},
  {"data": "30/07/2026", "movimento": "Remetido ao DJE Relação: 0567/2026 Teor do ato: Vistos. Cuida-se de embargos..."}
]
```

O texto carrega o **teor do ato**, não só o rótulo.

⚠️ `TjspPrimeiroGrauFonte::camposResumo()` **descarta `ultimas_movimentacoes` hoje** — decisão
explícita do MVP ("ninguém pediu andamento ainda"). É o primeiro ponto a mudar.

## Os três achados que definem o desenho

### 1. A janela é de exatamente 5 movimentações

Todos os processos vieram com 5. É teto fixo, não "as que houver". Não é problema de **acurácia** —
o conteúdo é exato, com data e teor — é de **profundidade**, e ela dói em dois momentos distintos.

**Momento 1 — primeira captura.** Só existem as 5 últimas, sempre. Quanto de história isso cobre,
medido em 147 processos com janela cheia:

| | span das 5 |
|---|---|
| mínimo | 0 dias |
| p10 | 6 dias |
| **mediana** | **72 dias** |
| p90 | 469 dias |
| máximo | 622 dias |

O histórico profundo **não existe nesta fonte**. Ele se acumula das nossas varreduras em diante —
com uma exceção valiosa, `peticoes_diversas` (ver "Coleções que já pagamos" abaixo).

**Momento 2 — entre varreduras.** Só se perde com mais de 5 movimentações entre duas checagens.
Máximo de movimentações num mesmo dia, por processo:

| no mesmo dia | processos |
|---|---|
| 1 | 16 |
| 2 | 87 |
| 3 | 41 |
| 4 | 2 |
| **5** | **1** |

**1 de 147 (0,7%)** chegou a 5 num único dia. Com varredura diária o risco de perda é ~1%, só nos
picos — e quando ocorre, é **detectado** (ver "Regra da lacuna").

**Por que a cadência diária é requisito, com número:**

| janela cobre menos de | processos |
|---|---|
| 1 dia | 1% |
| 3 dias | 5% |
| **7 dias** | **11%** |
| 30 dias | 38% |

Semanal perderia movimentação em 11% dos processos; mensal, em 38%. Diária é correção, não preço.

### 2. A relação não é ordenada por movimentação

Medido: ordenação por movimentação recente = `False`. A página 1 contém simultaneamente o processo
que mexeu **hoje** (posição 2) e 15 parados desde 24/09/2025. Processo que movimenta **não sobe** —
a chave de ordenação dele não mudou.

**Consequência:** ler só a página 1 vende falso negativo. É defeito de correção, não de custo.

### 3. A paginação é INSTÁVEL — o achado mais grave

5 dos 25 processos da página 2 **também aparecem na página 1**:

```
1003643-47.2024.8.26.0344   pos p1: 6   pos p2: 5
1005214-53.2024.8.26.0344   pos p1: 7   pos p2: 6
1505899-42.2020.8.26.0344   pos p1: 3   pos p2: 7
1505903-79.2020.8.26.0344   pos p1: 4   pos p2: 8
1508120-61.2021.8.26.0344   pos p1: 5   pos p2: 9
```

50 slots lidos → **45 processos distintos**.

Causa: empate massivo na chave de ordenação. 32 dos 50 registros compartilham exatamente
`24/09/2025 às 01:39 - Direcionada` (evento de redistribuição em massa), 15 compartilham
`18/07/2025 às 01:41`. Ordenação com empate e sem critério de desempate produz fronteira de página
não-determinística entre requisições.

**Quantificado (5 chamadas adicionais):**

| medição | resultado |
|---|---|
| duplicata entre páginas adjacentes | pág. 1 ∩ 2 = 5 · pág. 2 ∩ 3 = 3 · não-adjacentes = 0 |
| cobertura do bloco contíguo págs. 1-5 | 125 slots ⇒ **117 distintos — 6% de perda** |
| repetição da mesma página ~40 min depois | pág. 1 **trocou 5 dos 25**; pág. 2 manteve o conjunto e trocou a ordem |
| onde a troca ocorre | as 7 primeiras posições (chave única) vieram **idênticas**; as 5 substituições foram **todas** dentro do bloco empatado `24/09/2025 às 01:39` |

Ou seja: o prefixo de chave única é estável; **o bloco empatado embaralha**. A instabilidade é
localizada, não caótica — mas basta para produzir omissão.

**Consequências duras:**

- varrer as N páginas **não garante** enumerar todos os processos — duplicata é inofensiva
  (dedup por número), **omissão é silenciosa**;
- **não existe "página estável" por processo** — a ideia de varredura escalonada por página (varrer
  as quentes todo dia, as frias semanalmente) está **morta**;
- `paginas × 25` é estimativa superior, não contagem. A contagem real é a união dos números
  distintos vistos, e ela **converge** ao longo das varreduras — não fecha numa só.

Adicionalmente, a ordenação também não é monotônica entre páginas (`p1.max <= p2.min` = `False`),
embora a página 40 seja claramente a das distribuições mais antigas (2018). A hipótese de usar a
última página como detector barato de processo novo **não se sustenta**.

## Arquitetura

### Princípio

Monitora-se **documento**, não processo. O alvo da assinatura segue sendo participante/cliente —
que `MonitoramentoAssinatura` já suporta. Não nasce tipo de alvo novo. O processo é *resultado* do
monitoramento, não entrada dele.

Isso também é o que garante **completude**: a fonte enumera o acervo. Push de tribunal e cadastro
manual dependem de alguém lembrar de cadastrar — falso negativo silencioso.

### Dados

Duas tabelas novas, **dentro de migration existente** (regra do projeto: nunca criar migration nova).

**`processos`**
`user_id`, `participante_id`/`cliente_id`, `fonte_chave`, `numero_cnj`, `tribunal`, `grau`,
`classe`, `assunto`, `foro`, `vara`, `juiz`, `valor_acao`, `polos` jsonb, `distribuicao_em`,
`primeira_vez_em`, `ultima_vez_visto_em`, `ultima_verificacao_em`, `ativo`.
UNIQUE `(user_id, numero_cnj)`.

Sem `pagina_origem` — a página não é estável (achado 3).

`ultima_vez_visto_em` existe por causa da omissão silenciosa: processo não visto numa varredura
**não é excluído**, só fica com a data velha. Some por K varreduras seguidas ⇒ sinaliza (encerrado
ou omitido), nunca apaga.

**`processo_movimentacoes`**
`processo_id`, `data`, `texto`, `hash`, `tier`, `detectada_em`, `notificada_em`.
UNIQUE `(processo_id, data, hash)`.

Trade-off do hash: duas movimentações idênticas no mesmo dia colapsam em uma. Perda mínima, e a
idempotência é obrigatória — com paginação instável o mesmo processo aparece 2x na mesma varredura.

### Captura

`ultimas_movimentacoes` entra em `camposResumo()`. `ProcessarConsultaJob` e
`TjspProcessosFonteBase::params()` **já aceitam `pagina`** no alvo — o pipeline não muda.

`PersistenciaProcessos` extrai processos + movimentações do resultado normalizado.

#### Coleções que já pagamos e hoje descartamos

Medido no corpus (147 processos). Tudo isto vem **na mesma chamada de R$ 0,20** e é jogado fora
pelo `camposResumo()` atual:

| coleção | preenchimento | itens | conteúdo |
|---|---|---|---|
| **`peticoes_diversas`** | **147/147** | **7.735** | `{data, tipo}` — ~53 por processo |
| `historico_classes` | 12/147 | 29 | `{data, tipo, classe, area, motivo}` |
| `apensos` | 6/147 | 6 | vínculo entre processos |
| `audiencias` | 1/147 | 1 | `{data, audiencia, situacao, quantidade_pessoas}` |
| `incidentes` | 0/147 | 0 | — |

`peticoes_diversas` é o achado que compensa a rasura da janela de 5: é **histórico profundo,
datado, de graça**. A timeline nasce rasa em movimentações e rica em petições.

`audiencias` tem preenchimento baixo **nesta** carteira porque é quase toda execução fiscal —
numa carteira de litígio é o "quando" que o advogado mais quer. Capturar mesmo assim.

### Diff

`MovimentacaoDiffService`: recebe as 5 movimentações, insere as inéditas, devolve as novas.

- datas vêm `dd/mm/yyyy` ⇒ **`DataBr::parse`**, nunca `Carbon::parse` (lê como `m/d/Y` e vira falso
  positivo — ver memory `project-databr-parse-icone-painel`);
- **salvaguarda da janela de 5:** se as 5 vierem *todas* mais novas que a última conhecida,
  houve perda no meio. Marca o processo como `possivel_lacuna`.

⚠️ **Não existe remédio para a lacuna.** Medido: consultar por `processo` devolve 1 processo,
`paginas: 1` — e **ainda 5 movimentações**. A janela é do endpoint, não do modo de consulta. Não há
"consulta profunda" a oferecer. A lacuna só se **previne**, encurtando o intervalo: alvo que
lacunou entra em varredura diária compulsória, e a UI marca o buraco na timeline em vez de fingir
que a série é contínua.

### Varredura

Escalonamento por página está descartado (achado 3). O que sobra e é sólido: **varredura completa,
com frequência modulada pelo calor do ALVO** (não da página).

- alvo com movimentação recente ⇒ varredura diária
- alvo seco ⇒ backoff 1 → 2 → 4 dias, **teto 4**

Teto 4 e não 7 porque um processo dormente pode acordar e queimar as 5 vagas em 2 dias.

Cobertura converge entre varreduras: um processo omitido hoje reaparece amanhã, porque a omissão
vem do embaralhamento do bloco empatado e não de um ponto cego fixo. A **fonte de verdade é a união
acumulada** de números distintos, que só cresce — nunca uma varredura isolada. Isso precisa estar
escrito no termo: a garantia é de convergência, não de completude instantânea.

Custo por varredura = R$ 0,20 × `paginas`.

### Modo processo-a-processo (carteira grande)

Medido: `processo=NNN` devolve 1 processo, `paginas: 1`, mesmo preço R$ 0,20.

Para carteira grande isso vira o modo **melhor**, não só o mais barato: R$ 0,20 por processo
selecionado, **sem paginação e portanto sem omissão** — cobertura garantida nos que importam.

> Carteira de 1.000 processos: varredura completa custa R$ 8,00/dia e entrega ~94% por passada.
> Vinte processos selecionados custam R$ 4,00/dia e entregam 100% deles.

A UI oferece os dois: "monitorar a carteira toda" (convergente) ou "monitorar estes N processos"
(exato). Cliente de 1 página não vê essa escolha — para ele a varredura já é exata.

### Cobertura — não é nacional

Contado no catálogo (`docs/infosimples.md`): **41 endpoints de processo**, só o TSE restrito.

| segmento | cobertura |
|---|---|
| **Trabalho** | 22 de 24 TRTs — faltam TRT3 (MG) e TRT23 (MT) |
| **Federal** | 5 de 6 TRFs — ⚠️ **TRF4 não existe** (RS/SC/PR) |
| **Estadual** | **7 de 27** — SP, RJ, MG, RS, PR, SC, BA |
| **Superiores** | **nenhum** — STJ só tem certidão negativa; STF e TST, nada |

Os 7 estaduais são os de maior litigância do país, mas 20 estados ficam de fora — e não é questão
de implementar: **não existem no catálogo da InfoSimples**.

**Consequências obrigatórias:**

1. **Nunca anunciar "cobertura nacional".** Página de cobertura honesta, com a lista.
2. **Checar cobertura antes de cobrar.** O número CNJ diz o tribunal (`J.TR`); o `TribunalRouter`
   responde "monitoramos" ou "ainda não". Cobrar R$ 15/mês por processo que não se consegue
   consultar é o pior defeito possível do produto.
3. **DJEN (fase 2) é o que fecha o nacional.** É alimentado por todos os tribunais. Não cobre toda
   movimentação, mas cobre o tier CRÍTICO — o prazo — em qualquer lugar do país. Esse passou a ser
   o argumento mais forte pró-DJEN, acima do custo.

Expansão de tribunais é **trabalho separado, de outro agente** — spec e divisão de
responsabilidade em [`expansao-tribunais.md`](expansao-tribunais.md).

> 🔴 **A tabela acima descreve o CATÁLOGO PAGO, e ele deixou de ser o único caminho em 2026-09-01.**
> O TJSP passou a ser lido DIRETO do portal público, por R$ 0,00, nos **dois graus**, entregando
> **mais** que o endpoint pago (105 movimentações contra 5, com o teor dos atos), e o TJAL entrou
> como cobertura NOVA — Alagoas não existe no catálogo da InfoSimples. É a execução do "a alavanca
> é a FONTE, não a etiqueta" da §Cobrança, pelo caminho da raspagem própria.
>
> | | grátis | InfoSimples |
> |---|---|---|
> | TJSP 1º grau (`cpopg`) | ✅ R$ 0,00 | R$ 0,20 |
> | TJSP 2º grau (`cposg`) | ✅ R$ 0,00 | R$ 0,20 |
> | acervo do eproc (`4xxxxxx`, 34% dos ativos) | ✅ ~R$ 0,01 | **`612`, nada, cobra** |
> | segredo de justiça (21%) | parede declarada | **registro vazio, `200`, cobra** |
> | busca por CPF/CNPJ da parte | ✅ 1º grau (2º grau não indexa) | ✅ |
>
> Censo de 99 processos reais, arquitetura, as armadilhas e as próximas famílias (PJe, eproc,
> Projudi) em [`esaj-direto.md`](esaj-direto.md). Para conferir uma consulta sem gastar nada:
> `php artisan esaj:smoke <numero>`.

### Cobrança

🔴 **Vigente desde 31/10/2026: por PROCESSO/MÊS, com cota inclusa no plano.** Decisão do Felipe,
depois de a medição mostrar que a unidade — não o número — era o erro. A §"CORREÇÃO 2026-08-19" mais
abaixo já tinha chegado nessa conclusão ("~4x acima do varejo e ~15x acima do atacado no diário") e
a unidade ficou por verificação mais 2 meses.

| plano | processos inclusos | processo a mais, por mês |
|---|---|---|
| Gratuito | — | R$ 1,10 |
| Essencial | 5 | R$ 1,05 |
| Profissional | 15 | R$ 0,95 |
| Escritório | 40 | R$ 0,80 |
| Comercial | 100 | R$ 0,65 |

**O preço sai de uma regra, não de escolha a dedo:** `(custo + margem do degrau) / 0,85`,
arredondado para cima de 5 em 5 centavos, com a margem de tabela (R$ 0,50) levando o desconto da
escada — **15/30/50/80%, o mesmo** que já vale para consulta fora da cota e relatório
(`planos.escada.*.desconto`). O cru dá R$ 1,0941 · 1,0059 · 0,9176 · 0,80 · 0,6235. Escolher o
número à mão aqui criaria a quarta tabela paralela de preço, que é o defeito que esta frente veio
apagar.

A cota mora em **`planos.escada.*.processos`** (5/15/40/100) e o preço do excedente na capability
`preco_mensal_processo` de cada plano. As ofertas de topo (Empresarial R$ 1.299, Parceiro R$ 699)
ficaram em 150, acima do Comercial, como as 480 ordinárias já ficam acima das 320 dele — **inferido
da escada, não aprovado nominalmente**.

🔴 **O bug que escondia a cota.** `EscadaPlanos::capabilities()` escrevia
`'processos_monitorados_inclusos' => 0` e isso entra por `array_replace` no seeder, **por cima** do
10/25/60/150 que cada plano declarava. Resultado: produção com **0 processos inclusos nos quatro
planos pagos** e toda verificação cobrada, enquanto o seeder e a vitrine diziam o contrário. A
suíte `FranquiaProcessosExcedenteTest` estava vermelha por isso. ⚠️ **A MESMA linha ainda zera
`fontes_inclusas`**, então a gratuidade de fontes que o seeder dá ao Comercial continua morta — 1
conta exposta, não corrigido aqui porque dar gratuidade de ~20 fontes é decisão comercial.

#### O freio que sustenta o preço: orçamento de leitura

`PrecoMonitoramento::ORCAMENTO_LEITURA_MES` = **R$ 0,42** por processo/mês. Sai do degrau mais
barato (Comercial R$ 0,65 − 15% de impostos = R$ 0,55, menos os 20% de margem mínima), e vale igual
em todo plano de propósito: se variasse por degrau, o Comercial venderia abaixo do custo justo onde
o Gratuito teria lucro.

`frequenciaMinimaDias()` deriva a cadência daquele orçamento, em vez do teto fixo de 4 dias que
vigorava: cabe na cadência de teto (5,25 leituras/mês) → piso 1, e o motor pode acelerar até diário
na movimentação; não cabe → o piso sobe até caber, e aí **vence a movimentação**.

🔴 **Custo medido na FATURA, não no ledger.** `provedor_custos` grava ESTIMATIVA para robô próprio
(R$ 0,01–0,015/leitura); a fatura de captcha medida em 06/10 diz **R$ 0,06**
(`advocacia.custo_medido_captcha`, 1,4 captcha/consulta a R$ 0,042) — 4× mais. Por isso
`custoDeLeitura()` existe separado de `custoDaFonte()`: aquela tabela decide só o RITMO, nunca preço,
gratuidade ou "ao custo" (promovê-la a `custo_proprio` segue decisão comercial pendente).

**Medições de 31/10/2026** (90 dias, `provedor_custos` origem `monitoramento`):

- 343 leituras, R$ 6,91 no ledger, média estimada R$ 0,0201 — **3 leituras (1%) em provedor pago**
- 288 leituras em 30 dias para 83 processos = **3,5 leituras por processo/mês**
- cadência real: **75 dos 83 processos a cada 4 dias**, 6 em diário, 2 em 2 dias
- custo real por processo/mês: **R$ 0,21 hoje**, R$ 0,32 no regime estável, R$ 1,26 se fosse diário
  contínuo — mais que qualquer mensalidade da escada, e é por isso que "varre todo dia, sempre" não
  é promessa que este preço possa fazer
- ⚠️ `advocacia.custo_proprio.tjba_pje_*` declara **R$ 0,40**, mas o provider gasta R$ 0,04
  (`consultas.providers.tjba_pje.custo_captcha`) e o caixa pagou exatamente isso em 49 leituras:
  **um zero a mais**, que infla o "ao custo" e o piso da API. Não corrigido — é preço.

**Contador da cota no botão (31/10/2026).** `x-processos.botao-monitorar` mostra as vagas restantes
onde a decisão é tomada: `Monitorar grátis · 57 de 100` com vaga, `Monitorar grátis (57)` na linha da
tabela do acervo (frase inteira não cabe; preço e cota vão no `title`) e
`Monitorar · R$ 1,05/mês · cota cheia` quando esgota — o ponto é o cliente ver o momento em que o
próximo processo passa a custar ANTES do clique. Plano sem cota (Gratuito) não ganha contador:
ausência de capability não vira "0 de 0", a mesma defesa de `fontesInclusas()`.

⚠️ A contagem sai de `FranquiaConsumo::paraUsuario()`, que memoiza por request
(`LeituraProcessos`), e TODO uso do componente está em rota `/app/processos*` — o escopo daquele
memo. Usar o componente fora dessas rotas reintroduz uma contagem de processos por botão
renderizado. Medido: os rótulos cabem em tela de 390px (pior caso 324 px de 358 px úteis, com a
Inter real) e o botão não tem `nowrap`, então em 360px ele quebra em duas linhas em vez de vazar.

🔴 **A cota de processos se declara em UM lugar: `planos.escada.*.processos`.** `EscadaPlanos::capabilities()`
entra por `array_replace` no fim de `SubscriptionPlanSeeder::definitions()`, então qualquer
`processos_monitorados_inclusos` escrito no bloco do plano é número MORTO — foi assim que
10/25/60/150 ficou no seeder enquanto a produção rodava com 0. Os blocos dos quatro pagos foram
limpos em 31/10; `preco_mensal_processo` continua no bloco porque não passa por aquele replace.

⚠️ **Rodar o seeder é seguro** (conferido em 31/10): os literais de cota dos blocos são todos
sobrescritos pela escada do config, e banco e `definitions()` concordam — consultas 15/35/100/320,
processos 5/15/40/100.

**Onde o preço aparece:** `escadaPorProcessoMes()` serve a landing (`/precos` e
`/solucoes/advogados`) lendo o catálogo de planos. Até 31/10 as duas páginas anunciavam "R$ 0,60 /
verificação de processo" e "cerca de R$ 18 por mês" a partir de
`monitoramento_processos.preco.por_varredura` — um número que valia só para o Escritório, com o
Essencial 67% acima dele.

---

#### Histórico — unidade por verificação (18/08 a 31/10/2026)

**Redefinido em 2026-08-18: R$ 0,60 por VERIFICAÇÃO de processo.** Preço único, sem faixa de
volume. Fonte única: `PrecoMonitoramento` + `config/monitoramento_processos.php` (config, e não
constante, porque o preço é hipótese comercial até haver cliente pagante — ajustar não deve exigir
deploy).

🔴 **Preço por USUÁRIO virou escada FIXA por plano em 2026-08-22 — o parágrafo acima descreve só o
preço de TABELA, que sobrou como referência.** 3ª aplicação do mesmo padrão de `margem_onr_pct`
(repasse ONR) e `preco_avulsa_infosimples` (InfoSimples avulsa): a capability
`preco_varredura_processo` (lida por `EntitlementService::precoVarreduraProcesso` e
`PrecoMonitoramento::porVarreduraDe`) SUBSTITUI o `desconto_pct` do tier nesta cobrança, não soma
com ele. MESMA escada da InfoSimples avulsa, por `codigo`:

| `codigo` | nome exibido | preço/varredura |
|---|---|---|
| `enterprise` | Corporativo | R$ 0,40 |
| `corporativo` | Escritório | R$ 0,60 |
| `escritorio` | Equipe | R$ 0,80 |
| `profissional` / `essencial` / `free` | Pro / Essencial / Gratuito | R$ 1,00 |

Custo real segue R$ 0,20/varredura — margem de 50% a 80% em todo degrau. `Processo::PRECO_VARREDURA`
e `porVarredura()` (config `por_varredura`, R$ 0,60) continuam existindo, mas só como preço de
TABELA/referência — não são mais o valor debitado. Editável em `/app/admin/planos` (campo "Preço
varredura processo").

> 🔴 **A unidade mudou de MÊS para VERIFICAÇÃO.** Até 2026-08-17 vigorava mensalidade regressiva de
> R$ 15 / 14 / 13 / 12 por processo/mês, cobrada por ciclo em `cobrado_ate`. Quem ler doc, código ou
> teste antigo vai encontrar "ciclo", "mês pago" e "faixa de volume" — nada disso existe mais no
> monitoramento de processo. A **vigilância da parte continua mensal**, mas com o valor definido
> pela CADÊNCIA desde 2026-08-18 (R$ 7 todo dia · R$ 3 a cada 3 dias · R$ 2 por semana · R$ 1,50 a
> cada 15 dias, desde 28/10/2026 · R$ 1 por mês) — e é por isso que `CobrancaMonitoramento` tem dois
> regimes na mesma classe.

**Por que a unidade mudou.** A mensalidade não era comparável com número nenhum em tela e obrigava
o cliente a apostar um mês inteiro para descobrir o preço. Cobrar por verificação diz o que o
produto faz — uma consulta paga ao tribunal — e cadência mais lenta custa menos de verdade.
**Unidade confirmada em 2026-08-19**, com o benchmark corrigido abaixo.

🔴 **CORREÇÃO 2026-08-19.** Este parágrafo dizia "o concorrente cobra R$ 0,80 por processo
verificado, ficamos 25% abaixo". Errado: o R$ 0,80 sai da tabela de API da **Judit**, na linha
*Monitoramento Processual*, cuja unidade é **por processo, POR MÊS, com atualização diária inclusa**
(R$ 1,50 no compromisso de R$ 1 mil/mês · R$ 0,68 no de R$ 20 mil · R$ 0,45 no de R$ 35 mil).
Na mesma unidade, por processo/mês no ritmo diário (21 dias úteis):

| | R$/processo/mês |
|---|---|
| **nós** (R$ 0,60/verificação) | **R$ 12,60** — R$ 9,45 no plano de topo |
| Escavador (varejo: 3 / 10 / 20 processos por R$ 9,90 / 29,90 / 49,90) | R$ 2,50 – 3,30 |
| Judit plataforma (R$ 39,90 / 89,90 / 249,90 por 8 / 20 / 59) | R$ 4,24 – 4,99 |
| Judit API (atacado) | R$ 0,45 – 1,50 |
| Jusfy (R$ 47 – 227/mês, ilimitado) | tende a zero |

Não estamos abaixo do mercado: estamos ~4x acima do varejo e ~15x acima do atacado no diário. Só a
cadência semanal (R$ 1,35 – 1,80/mês) fica competitiva.

⚠️ **A alavanca é a FONTE, não a etiqueta.** A Judit revende consulta por R$ 0,07–0,25 e a nossa
custa R$ 0,20 (InfoSimples): quem cobra R$ 2/processo/mês tem raspagem própria ou lê o DataJud/DJEN
do CNJ, que é público, com custo marginal perto de zero. Baixar o preço sem trocar a origem do dado
é vender abaixo do custo.

**Margem.** Custo real: R$ 0,20 por chamada ao provedor.

| cenário | recebe | custa | margem |
|---|---|---|---|
| 1 processo, 1 chamada (pior caso) | R$ 0,60 | R$ 0,20 | **66%** |
| 25 processos da mesma parte, 1 chamada | R$ 15,00 | R$ 0,20 | 98% |

O agrupamento (`VarreduraProcessos`: uma consulta por documento cobre até 25 processos da mesma
parte) deixou de ser aposta e virou margem limpa — antes o desconto de volume era uma **aposta** na
correlação entre carteira grande e carteira concentrada, e o piso de R$ 12 existia para sobreviver
ao pior caso. Com preço por verificação não há pior caso: a unidade cobrada acompanha a unidade
consumida.

Regras de implementação:

- **Cobrança e varredura são a mesma lista.** `VarrerProcessosMonitoradosCommand` seleciona os
  vencidos, cobra cada um e varre só quem pagou. O passe separado que cobrava o ciclo mensal de até
  500 processos por tick não existe mais — cobrar quem não vai ser consultado nesta rodada é debitar
  por serviço não prestado.
- **Só `COBRADO` autoriza chamar o tribunal.** `cobrarProcesso` devolve também `AGENDADA`,
  `SEM_SALDO`, `SEM_COBERTURA` e `INATIVO`, e nenhum deles libera consulta. No modelo mensal
  `VIGENTE` liberava, porque a consulta já estava paga; hoje não existe consulta paga adiantada.
- **A reserva é `proxima_varredura_em`, não `cobrado_ate`.** Quem cobra grava a data 15 minutos à
  frente ANTES de debitar; o concorrente encontra a reserva e devolve `AGENDADA` sem cobrar de
  novo. É isso que mantém job imediato × scheduler idempotentes. ⚠️ A coluna `processos.cobrado_ate`
  ficou **sem uso** — não é lida nem escrita (segue viva para `vigilancias_parte`).
- **Estorno automático quando a verificação cobrada não entrega.** `VarreduraProcessos::estornar()`
  devolve o valor nos dois desfechos sem nenhuma resposta do tribunal: fonte fora do ar e
  `respostas === 0`. Tipo de lançamento `monitoramento_processo_refund`, grupo `processos` no
  extrato. Resposta parcial **não** estorna — o alvo que não veio na paginação tem o fallback por
  número, e grupo que recebeu dados foi atendido. No modelo mensal esse risco não existia: a
  mensalidade absorvia a tentativa perdida e ainda compensava esticando `cobrado_ate` em um dia.
- **Processo vindo da busca por documento não é cobrado na ativação.** `VarrerProcessosJob` faz a
  partição ANTES da cobrança: quem já tem linha de base não será consultado, logo não paga. Antes a
  ordem era a inversa (cobrava todos, depois decidia quem consultar), o que abria o mês que o
  processo ia consumir — com preço por verificação, seria débito por consulta que nunca acontece.
- **Gate de saldo na ativação é UMA verificação**, não a projeção do mês: exigir 30 adiantadas
  recusaria quem tem saldo para começar, e o produto pausa sozinho, sem dívida, se o saldo acabar
  depois.
- **O desconto do plano de assinatura multiplica o preço** *(2026-08-17)*. A capability
  `desconto_pct` do tier (0 / 0 / 5 / 12 / 18 / 25 na escada free → enterprise) incide sobre o
  unitário: Enterprise paga 0,60 × 0,75 = **R$ 0,45** por verificação. `porVarreduraDe()` já devolve
  com desconto; `porVarredura()` é a tabela crua, usada só para exibir.
  🔴 **Varredura só em DIA ÚTIL** *(2026-08-19)*. `App\Support\Monitoramento\CalendarioForense`
  empurra `proxima_varredura_em` que cair em sábado, domingo ou feriado nacional para o próximo dia
  útil (empurra, nunca pula). O tribunal não distribui e o DJE não publica nesses dias, então a
  verificação devolveria a resposta do dia anterior — e aqui a cobrança é POR VERIFICAÇÃO, então
  quem pagava por ela era o cliente: o ritmo diário caiu de ~R$ 18,00 para ~R$ 12,60/mês. Desligável
  por `MONITORAMENTO_SO_DIA_UTIL=false`; feriado local entra em `MONITORAMENTO_FERIADOS_EXTRA`.
  Recesso forense (art. 220 CPC) **não** entra: prazo não corre, mas distribuição acontece.

  🔴 **A vigilância da parte NÃO desconta** *(desde 2026-08-18)*. Com a tabela por cadência
  (R$ 7/3/2/1) a margem virou ~R$ 1,00/mês por assinatura: os 25% do tier de topo levariam a diária
  a R$ 5,25 contra custo real de R$ 6,00. `cobrarVigilancia` debita `preco_mensal` limpo — a coluna
  guarda o preço cravado na compra, e quem troca de ritmo usa `alterarCadencia`, que reescreve o
  valor sem refazer o ciclo já pago.

#### O período virou preço — duas consequências

⚠️ **A cadência adaptativa passou a decidir a fatura.** No modo automático o motor afrouxa
1 → 2 → 4 dias quando nada se move (`MonitorarProcessoService::agendarProxima`). Enquanto o preço
era mensal, essa economia ficava com a casa e a conta do cliente não mudava. Agora vai para o
cliente: um processo dormente cai sozinho de ~R$ 18 para ~R$ 4,50 no mês.

Isso é bom para os dois lados, mas significa que **quem escolhe quantas cobranças acontecem é o
motor**. Daí a regra dura de UI: nenhuma tela promete valor mensal fechado. Toda projeção é marcada
`≈` e "no ritmo atual", e `PrecoMonitoramento` batiza os métodos com `Estimado` para não deixar
dúvida sobre o que é número certo (`porVarreduraDe`) e o que é estimativa (`mensalEstimadoDe`,
`mensalEstimadoPorProcesso`).

⚠️ **O argumento de `Processo::PERIODOS` inverteu.** Quinzenal (25% de risco) e mensal (38%) foram
removidos em 2026-07-31 com o argumento "o preço é o mesmo em qualquer período, então intervalo
longo troca risco por NADA". Esse argumento morreu — semanal custa 1/7 do diário. **A remoção
continua de pé pelo outro motivo**, que nunca dependeu do preço: o dano não é proporcional ao
percentual; o cliente não sente "38%", sente uma intimação perdida. Com desconto real por trás, a
opção seria pior que antes, porque ganharia cara de boa ideia.

Pela mesma razão o `<details>` do modal de período mudou de lado: dizia "intervalo maior **não**
reduz o preço" e agora diz que reduz — esconder isso seria vender caro por omissão —, mas anuncia a
economia e o risco no mesmo fôlego, senão vira cupom para perder prazo.

**Instrumentar desde o dia 1:** chamadas por processo por mês. É o número que diz quanto o
agrupamento está de fato rendendo, e aparece na primeira semana de uso real.

A unidade de CUSTO continua sendo o alvo consultado, não o processo:

```
custo = R$ 0,20 × alvos consultados × dias  →  R$ 6,00/mês por alvo checado diariamente
```

Um "alvo" é uma parte (traz até 25 processos) **ou** um processo avulso. Carteira concentrada dilui
(Vivo: 1.000 processos em 40 alvos ⇒ R$ 0,24/processo); carteira fragmentada não (50 processos de 30
clientes ⇒ 30 alvos ⇒ R$ 3,60/processo). Com o preço por verificação essa dispersão deixou de ser
risco de margem — ela é repassada, porque o cliente com carteira fragmentada consome mais
verificações.

Duas alavancas seguem reduzindo o custo:

1. **Agrupar por parte automaticamente.** O usuário pensa em processos; o motor escolhe a chamada
   mais barata que os cobre. 50 processos de 30 partes ⇒ 30 chamadas, não 50.
2. **Cadência adaptativa.** Só 5% dos processos têm janela menor que 3 dias. Quente diário, frio a
   cada 3 dias. ⚠️ Esta agora reduz também a RECEITA — ver acima.

⚠️ O benchmark externo foi levantado em 2026-08-19 (Judit, Escavador, Jusfy, Judit plataforma) e
está na §Cobrança. Ele mede PREÇO DE TABELA publicado, não o que um escritório real paga; e as
páginas do Escavador e do comparativo do TrackJud responderam 403, então aqueles números vieram de
resultado de busca, não da fonte. Confirmar antes de virar argumento comercial.

### Alerta

Detector `processo_movimentado` no `AlertaCentralService`. Classificação em 3 tiers — spec completa
em **[`filtro-movimentacoes.md`](filtro-movimentacoes.md)**.

- e-mail imediato só para tier CRÍTICO
- RELEVANTE entra no digest diário e no `ResumoSemanalService`
- RUÍDO nunca notifica, só aparece na timeline

Disparo sempre **depois** do `DB::transaction` retornar e em try/catch próprio (memory
`project-emails-transacionais`).

#### Gate de cobertura — só processo assinado gera aviso

**Regra dura (2026-08-06): `PersistenciaProcessos::gravar()` não notifica processo com
`monitorado = false`.** Vale para os três caminhos que persistem acervo — varredura do
monitoramento, vigilância da parte e consulta avulsa à la carte.

Existe porque **a chamada é por PARTE e a resposta traz até 25 processos dela**. Um processo pago
arrasta os irmãos da mesma parte no mesmo tribunal pelo mesmo preço, e sem o gate todos eles
notificavam. Medido em produção antes do fix: **5 dos 8 alertas de monitoramento já emitidos eram
de processo sem assinatura** — 62% do canal era ruído que ninguém comprou. Caso que abriu a
investigação: `1044270-58.2025.8.26.0506` (`monitorado = false`, `cobrado_ate` nulo) mandou "Dados
do processo mudaram" na varredura das 6h porque um irmão do cliente 423 estava monitorado.

O que o gate NÃO faz: parar de gravar. O dado já foi pago naquela resposta, é o acervo do usuário e
continua aparecendo na tela com o destaque de novidade (que compara `detectada_em` com
`processos.visto_em`, a leitura do usuário — nunca com `notificada_em`, o aviso do robô). O gate
corta o **aviso ativo**, que é a única coisa que a assinatura vende.

Processo sem assinatura tem a fila de pendência **drenada** (`silenciar()`), não deixada aberta:
pendência é reavaliada em toda captura, então a fila cresceria para sempre — e o dia em que o
usuário assinasse, a primeira varredura despejaria o histórico inteiro como alerta. É o mesmo
despejo que a linha de base evita.

#### Trava comercial — o produto é UM processo

**Regra dura (2026-08-06): em processo sem assinatura, movimentação e alteração que chegaram DEPOIS
da descoberta não têm o teor exibido.** O gate acima cortou o e-mail; esta trava corta a tela.

Sem ela o dado de carona competia com a coisa vendida: quem assina 3 processos lia a movimentação
dos 29 que vêm no mesmo pacote e não tinha motivo para assinar o resto. Medido no acervo de
produção: **82 processos, 3 pagos, 79 não** — e 3 dos não pagos já haviam recebido 12 movimentações
de graça.

A fronteira é a DESCOBERTA, não a assinatura: o que veio na busca continua aberto (o usuário pagou
por aquela chamada); o que chega por varredura é o que a assinatura vende.

- **Fonte única da regra:** `ProcessoMovimentacao::aposDescoberta()` (por objeto, para a trilha) e
  `scopeAposDescoberta()` (SQL correlacionado, para os contadores da listagem). Mudança tem de tocar
  as duas.
- **Tolerância de 5 minutos** (`TOLERANCIA_DESCOBERTA_MINUTOS`): `gravarUm()` estampa
  `primeira_vez_em = now()` antes de percorrer as movimentações, e cada uma chama `now()` de novo —
  um `>` cru marcaria a linha de base inteira como novidade posterior. A captura seguinte é diária
  no mínimo, então não há falso negativo.
- **RUÍDO não trava.** A oferta não pode prometer "Remetidos os Autos para o Cartório Distribuidor".
- **O que fica grátis:** existência do processo, classe, vara, foro, juiz, partes e tudo que veio na
  descoberta. É a vitrine, e é ela que faz o usuário descobrir o que vale assinar. Esconder o acervo
  foi considerado e descartado: não economiza nada (o dado já veio pago) e mata o gancho de venda.

**Onde a trava aparece:**

| Superfície | O que faz |
|---|---|
| Linha do tempo | Um cartão só (`tipo = travado`), datado no ATO mais recente, com a contagem, a existência de prazo (nunca a data) e o botão. Absorve a ressalva da carona e **suprime a trava** — dois cards vermelhos com dois botões para a mesma compra era ruído auto-infligido. |
| Rodapé da linha do acervo | A oferta **ocupa o lugar** de "Última movimentação". Renderizar `$ultima` ali anulava a trava inteira: cadeado no cabeçalho e o teor do ato dois centímetros abaixo. |
| Badge da linha | `travadas_count` (vermelho `#b91c1c`), **no lugar** de "N novas" — os dois contariam o mesmo fato com palavras diferentes. Não zera na visita, só na assinatura. |
| Grupo do cliente | Conta PROCESSOS sem acompanhamento, não movimentações: a assinatura é por processo. |
| Banner do acervo | `totaisTopo['travados']` + atalho para o recorte `?filtro=travados`. |

**Atalho de assinatura em lote:** o banner leva ao recorte e o JS **pré-marca** os checkboxes
(`data-travadas` na própria linha, contado na mesma query). A barra do rodapé que já existia mostra
o total ao vivo com o preço da faixa resultante, o usuário desmarca e confirma. Nunca assina direto:
dois cliques virando R$ 180/mês recorrentes é a receita do estorno.

`data-filtro` é renderizado pelo SERVIDOR (não `window.location.search`): na navegação SPA o init da
página pode rodar antes do `pushState`, e a seleção chegaria vazia justamente na vez em que o usuário
clicou na oferta.

⚠️ **Dois contadores foram consertados junto**, porque o dreno do gate preenche `notificada_em` em
todo processo sem assinatura e os dois liam essa coluna: o filtro `movimentados` ("Com novidade")
ficava vazio e `totaisTopo['nao_vistas']` caía para perto de zero. Ambos agora medem contra
`visto_em`. **Não voltar a usar `notificada_em` como proxy de "novo".**

⚠️ **Emoji não serve de ícone aqui.** O `🔒` dos badges saiu como tofu (□) no render de verificação —
é SVG inline. Ver memory `feedback-renderizar-antes-de-entregar-ui`.

#### Carona ≠ cobertura

Processo sem assinatura que cai na chamada de um irmão monitorado é **lido de carona**:
`ultima_verificacao_em` avança, movimentação nova entra, a trilha continua andando. Na tela isso é
indistinguível de cobertura — e não é: a leitura morre no dia em que o irmão deixar de ser
monitorado, sem aviso nenhum.

`Processo::lidoDeCarona()` responde isso, e a tela declara em dois lugares: a trava da linha do
tempo vira **"Daqui em diante é carona, não cobertura"** (badge `Sem alerta próprio`) e o rodapé da
trilha para de afirmar "nada foi acrescentado depois dessa data", que é falso na carona. Mesma
regra de honestidade do `apensosDescobertos()`.

`Processo::chaveDeVarredura()` é a fonte ÚNICA do agrupamento — `(usuário, parte, tribunal, grau)`.
`VarreduraProcessos::agrupar()` monta os lotes por ela e `lidoDeCarona()` a usa para saber quem
mais entra na mesma chamada; duas cópias divergiriam e a divergência apareceria como cobertura
falsa. **`grau` entrou na chave em 2026-08-06**: a Fonte é escolhida por `grausAtendidos()` e tem
slug fixo (`tribunal/tjsp/primeiro-grau`), então num grupo misto o grau do primeiro processo
escolhia a fonte de todos — o de 2º grau nunca vinha na resposta, caía no fallback por número e era
reconsultado no acervo ERRADO. Uma chamada paga por varredura que não podia achar nada, para
sempre, num processo cuja cobertura o cliente pagou.

#### Gatilho e conteúdo são independentes

Decisão de 2026-07-31, depois de considerar e descartar "notificar sempre as 5 últimas":

- **gatilho = diff.** Só notifica quando aparece movimentação inédita.
- **conteúdo = as 5, com as novas destacadas.** Custo zero (já vêm na resposta) e o advogado lê a
  nova em contexto sem abrir nada.

Notificar sempre as 5 quebra porque a mediana do span é **72 dias**: processo parado mandaria as
mesmas 5 todo dia, 30 e-mails idênticos por mês. Canal silenciado é prazo perdido — a regra
destruiria o sinal que pretende entregar.

A promessa ao usuário ("mostramos sempre as 5 últimas") continua verdadeira: ela vale para a **tela**.
O lugar do "sempre disponível" é a timeline, não a caixa de entrada.

Granularidade: **um e-mail por cliente por dia**, agrupando os processos que se moveram — nunca um
e-mail por processo.

#### Regra da lacuna

O aviso de possível perda dispara **apenas quando as 5 são inéditas**, nunca em diff parcial:

| das 5, quantas são novas | âncora com o conhecido | avisa? |
|---|---|---|
| 1 a 4 | ≥1 movimentação já conhecida | **não** — continuidade provada |
| 5 | nenhuma | **sim** — pode ter caído uma 6ª pela janela |

Diff parcial prova continuidade; avisar ali seria alarme falso em toda notificação, o mesmo erro de
"sempre mandar as 5". Medido: dispara em ~1% dos processos com cadência diária — raro, logo crível.

⚠️ **Primeira captura não é lacuna.** As 5 são inéditas por definição; é linha de base. Mensagem
distinta, exibida uma vez ("o histórico anterior não é fornecido por esta fonte").

O buraco é **datável** — entre a última movimentação conhecida e a mais antiga das 5 novas:

> ⚠️ Pode ter havido movimentação entre **12/07** e **29/07** que não conseguimos listar — esta
> fonte devolve apenas as 5 últimas.

Fica marcado na timeline também, não só no e-mail. Buraco declarado permanece declarado.

### UI

`/app/processos` com listagem e timeline por processo. Bloco no dossiê do participante. Item na
sidebar CONSULTAS + `PaletteRegistry` com o mesmo gate.

Badge explícito de **monitoramento PAUSADO** quando o saldo acaba, com aviso antes da pausa —
pausa silenciosa em produto de prazo é o risco jurídico do negócio. Termo deixando claro que o
serviço é auxiliar e não substitui o diário oficial.

#### A linha do acervo — reforma de 2026-08-06

**A faixa rotulada de 6 colunas morreu. Não recriar.** Ela dava nome a cada dado e alinhava tudo numa
grade, mas as medições do acervo real condenaram 4 das 6 colunas:

| Coluna | Medição | Destino |
|---|---|---|
| `Tribunal` | **1 valor distinto em 82 processos** (100% `8.26`) | removida — já está dentro do número CNJ ao lado |
| `Área` | 98% `Cível` | só quando o **filtro por área está ativo** |
| `Verificado em` | mesmo timestamp em toda linha (varredura roda em lote) | uma linha no topo; na linha, só quando **diverge** |
| `Movimentações` | número sem função decisória | removida |
| `Foro / vara` + `Parte` | variam de verdade | viraram **linha de texto** |

Custavam ~35% da altura da linha para dizer o que era igual em tudo; com ~200px × 25, a página tinha
5.000px de rolagem. **Regra: rótulo só se paga quando o valor varia.**

Tentativa descartada para a área: "mostrar quando o acervo tem mais de uma". O acervo medido tem 2
áreas distintas mas 98% de um valor só, então a regra reimprimia `Cível` em 24 das 25 linhas — a
coluna morta voltando por outra porta.

**O PRAZO subiu para o cabeçalho da linha**, antes de qualquer outro badge. Era a informação mais
cara do produto morando no rodapé cinza: 60 dos 82 processos têm prazo, e um deles anunciava
"Prazo a partir de 05/08" no dia 06 — prazo correndo sussurrando. Dois estados: `Prazo desde`
(vermelho `#b91c1c`, já corre) e `Prazo em` (âmbar `#b45309`, futuro).

⚠️ **O badge de prazo tem JANELA: `AgendaPrazos::DIAS_ATRAS`.** `max(prazo_inicio_em)` devolve o mais
recente conhecido, que pode ser de meses atrás — e prazo processual dura 5 a 15 dias. Sem a janela a
tela mostrava "PRAZO DESDE 08/06" em vermelho no dia 06/08: alarme sobre algo encerrado há dois
meses, que é a fadiga que faz o usuário parar de ler os badges vermelhos que importam. **Reusar a
constante da agenda, nunca um número próprio** — duas definições fariam as telas discordarem sobre o
que está em curso.

⚠️ **Prazo nunca aparece em processo TRAVADO:** a data do prazo é exatamente o que a trava comercial
esconde.

Outras três correções da mesma reforma:

- **Última movimentação virou uma LINHA** (data · ponto do tier · texto), sem faixa cinza nem rótulo.
  O bloco com fundo próprio fazia cada processo parecer DOIS itens — 25 linhas viravam 50 blocos
  visuais. O badge de prazo que vinha por aqui saiu: com o prazo no cabeçalho, ele imprimia a mesma
  data duas vezes na mesma linha.
- **Ordenação explícita** (`?ordem=`): `utilidade` (padrão, o que a tela sempre fez) · `prazo` ·
  `movimentacao` · `valor`. A ordem por utilidade era invisível E inegociável. Valor forjado degrada
  para o padrão. `NULLS LAST` explícito nas duas ordenações por subquery — no PostgreSQL o default de
  `DESC` é `NULLS FIRST`, e sem isso a ordenação por prazo encheria a primeira página de processos
  sem prazo. Desempate final por `id` em TODA ordenação: sem chave estável, duas páginas do mesmo
  filtro repetem ou perdem linhas.
- **Densidade `compacto`/`detalhado`**, lembrada na **sessão** (`processos.densidade`). Sessão e não
  query string: é preferência do usuário, não recorte do conteúdo — carregar `densidade=` em todo
  link sujaria paginação e histórico do SPA, e bastaria um link sem o parâmetro para a lista voltar
  sozinha ao outro modo.
- **Peso das ações:** `Parar de monitorar` é destrutivo e ocupava a mesma posição de destaque em que
  as outras linhas põem o botão escuro de assinar. Continua no mesmo lugar (mover machucaria a
  descoberta) mas em corpo menor e cinza claro.

⚠️ `prazosPorProcesso()` usa `get()` + `mapWithKeys`, **nunca `pluck('prazo', 'processo_id')`**: o
`pluck` do query builder reescreve o `select` com as duas colunas pedidas e descarta o
`max(prazo_inicio_em) as prazo` do `selectRaw` — a coleção voltava vazia e o badge simplesmente não
aparecia, sem erro nenhum.

⚠️ **Texto de badge e frase testável numa expressão só.** Rótulo e data em duas linhas de blade
herdam o newline da indentação no meio da frase: `Prazo em 11/08/2026` deixa de existir como string
contígua, atrapalha leitor de tela e some do Ctrl+F. Aconteceu duas vezes nesta feature.

#### Parar de monitorar (modal, 2026-08-03)

Era um `confirm()` nativo ("Parar de monitorar este processo? O histórico já coletado continua
disponível.") e errava as três coisas que decidem o clique:

1. **não dizia QUAL processo** — numa listagem de 25 linhas, "este processo" é indistinguível entre
   a linha certa e a de cima, e o erro só aparece semanas depois, como silêncio;
2. **respondia o medo errado** — quem para um monitoramento arrisca a movimentação FUTURA, não a
   passada; garantir o histórico não é a informação que falta;
3. **não falava de dinheiro** — quanto este processo vinha custando, e o que exatamente para de ser
   cobrado.

O modal (`resources/views/autenticado/processos/_modal-parar-monitoramento.blade.php`, incluído
pelo painel, pelo acervo e pelo detalhe — o detalhe não pode incluir `_modais`, que exige variáveis
do acervo) mostra, nesta ordem: identidade do processo → o que PARA (âmbar) → o que FICA →
vigilância da parte, se houver → cobrança, colada nos botões. O botão sólido é **Manter
monitorado**: em produto de prazo, o peso visual vai para o clique que continua protegendo.

⚠️ **Duas seções do modal morreram em 2026-08-18** com o preço por verificação: a perda de faixa de
volume (não há faixa — tirar um processo não encarece os outros) e o aviso de ciclo já pago (não há
ciclo — parar interrompe a cobrança na hora, sem resíduo). O elemento `#parar-faixa` segue no blade
escondido pelo JS, para não quebrar quem tiver HTML em cache.

Os números vêm todos de `GET /app/processos/{id}/desmonitorar/previa`
(`ProcessosController::previaDesmonitorar`) — leitura pura de banco, sem custo, pela mesma regra do
precheck do clearance. Nada disso existe no DOM da linha clicada: o ritmo de verificação e o gasto
estimado deste processo (`frequencia_dias`, `preco_varredura`, `mensal_estimado`) só existem no
servidor. Prévia que falha cai no `confirm()` antigo — a prévia é conveniência, e ninguém pode ficar
preso pagando por um processo que não quer mais.

**O que `desativar()` garante** (`PararMonitoramentoTest`): `monitorado = false`,
`proxima_varredura_em = null`, `monitoramento_pausado_motivo = 'manual'`. Com isso o scheduler não
o alcança (`vencidos()` filtra `monitorado`), o `VarrerProcessosJob` o descarta e
`CobrancaMonitoramento::cobrarProcesso` devolve `INATIVO` mesmo se chamado direto. O acervo fica.

⚠️ A promessa do modal sobre religar MUDOU em 2026-08-18. Era "o ciclo já pago vale até tal dia,
religar não cobra de novo"; hoje é mais simples e mais honesta: **religar não cobra nada por si**, e
a próxima cobrança acontece na próxima verificação de verdade.

## Alternativas descartadas

| fonte | por que não |
|---|---|
| **DataJud (CNJ)** | Tem todas as movimentações e é grátis, mas a carga é em lote e irregular. Medido em 2026-07-31: TJSP e TRF4 5 dias de atraso, TJRS/TJRJ 6, TJMS 8, **TRT2 15**. Sem partes, sem teor. Serve para histórico, não para alerta. |
| **MNI (webservice oficial)** | `consultarProcesso` é o jeito "certo", mas 4 endpoints probados devolveram 404 / 302 / 403 / timeout. Exige convênio e credencial por tribunal. Projeto de integração institucional, não de produto. |
| **DJEN / API Comunica** | Grátis, mesmo dia, tem partes e teor, é a fonte legal do prazo. Mas publica só **comunicação** (citação/intimação) — não publica juntada, conclusos, despacho interno. E o host de produção é geobloqueado do VPS atual (Hetzner/Nuremberg): `403 blocked access from your country`. **Fase 2**, quando houver saída BR. |
| **Push nativo do tribunal** (e-SAJ Push, PJe Push) | Grátis e por movimentação, mas é opt-in processo a processo feito por humano ⇒ falso negativo silencioso; o e-mail fica na conta do advogado; sem histórico; N parsers que quebram calados; o tribunal se declara "meramente informativo". Serve como acelerador opcional sobre o polling, nunca como fundação. |
| **Agregadores** (Judit, Escavador, Codilo) | Resolveram o problema (90+ tribunais, webhook), mas preço não é público — `api.escavador.com/servicos` devolve 403 sem sessão. **Pendente: pedir cotação** para usar como piso de comparação. |

## Fases

- [x] **F0 — costura com a expansão de tribunais** *(2026-07-31)*. Interface
      `App\Services\Consultas\Contracts\FonteProcessual` criada e implementada por
      `TjspProcessosFonteBase` (+ `grausAtendidos()` nos dois graus). O monitoramento não conhece
      tribunal nenhum: fala só por este contrato, e tribunal novo entra registrando a fonte no
      `AppServiceProvider`. Param `processo` plumbado e provado por smoke. 12 testes verdes,
      suíte advocacia inteira verde (550 / 2933).
- [x] **F1 — captura e persistência** *(2026-07-31)*. Migration `2026_07_31_000003_create_processos_tables`
      (arquivo novo autorizado pelo dono); models `Processo` (com `normalizarNumero`,
      `tribunalDoNumero`, `formatarNumero`) e `ProcessoMovimentacao` (`hashDe`, constantes de tier);
      `PersistenciaProcessos` agnóstico de tribunal; trait `ProcessosDeRelacaoSimples` com
      `registrosDe()`/`dadosProcessoDe()` para o caso comum; enganche no `ProcessarConsultaJob`
      (mesmo padrão lateral de `FonteDuasEtapas`/`FonteEntregaEmail`, em try/catch — falha nunca
      derruba a consulta); `ultimas_movimentacoes` no `camposResumo()`. **8 testes contra as
      fixtures pagas**, suíte advocacia verde (427).
- [x] **F2 — diff, classificador e alerta** *(2026-07-31)*.
  - `ClassificadorMovimentacao`: rótulo normalizado por corte em separadores, casamento por
    PREFIXO (nunca substring — `suspensao do prazo` ≠ `processo suspenso`), 3 tiers, fail-open com
    fila de triagem, extração de `Data da Publicação` e `Relação:`. Medido no corpus de 1.005
    movimentações: **47% ruído · 31% crítico · 21% relevante, zero rótulos desconhecidos**.
  - Tabela `movimentacao_rotulos` + model com override cacheado e invalidação no save.
  - `NotificadorMovimentacoes`: agrupa o par DJE/Certidão pela `Relação:` (1 alerta, não 2),
    ruído sai da fila sem avisar, prazo futuro vai no título, lacuna declarada na descrição.
    Alerta `processo_movimentado` (alta) / `processo_movimentado_informativo` (baixa) via
    `AlertaCentralService::registrarAlertaMonitoramento` — tipo novo não exige tocar em mais nada.
  - **Linha de base ≠ processo novo** (bug pego em teste): o silêncio da primeira captura amarra
    em "não havia movimentação conhecida", não em "o processo é novo". No monitoramento por número
    o usuário cadastra o processo ANTES da varredura — amarrar em `$novo` faria cada cadastro
    manual despejar 5 alertas, e a primeira varredura da Vivo, 1.000.
  - [x] E-mail do digest implementado: `EnviarDigestMonitoramentoCommand` agrupa os alertas em um e-mail por usuário, com grupos por cliente, diariamente às 18h de São Paulo. Cadência `diario` inclui todas as severidades; `imediato` mantém alta/média na hora e baixa no resumo. Existência, agendamento e testes reconferidos em 2026-10-11.
- [x] **F3 — assinatura, varredura e cobrança** *(2026-07-31)*.
  - `TribunalRouter`: resolve `J.TR` → fonte varrendo o registry atrás de `FonteProcessual`.
    **Sem mapa hardcoded** — tribunal novo entra registrando a fonte. `cobre()` e
    `motivoNaoCobre()` bloqueiam a venda antes de cobrar por tribunal descoberto.
  - Assinatura mora no próprio `processos` (`monitorado`, `frequencia_dias`,
    `proxima_varredura_em`, `cobrado_ate`): 1 processo = 1 unidade de cobrança = 1 linha; tabela
    de junção não representaria nada a mais.
  - `VarreduraProcessos`: **agrupa por (usuário, parte, tribunal)** — 25 processos do mesmo CNPJ
    viram 1 chamada. Processo sem parte cai no modo por número (cobertura exata, sem paginação).
    Alvo monitorado que não apareceu na varredura por documento tem **fallback por número** —
    é a defesa contra os ~6% de omissão da paginação instável.
  - Cadência adaptativa 1 → 2 → 4 dias (teto `FREQUENCIA_MAX_DIAS`), volta a diário ao primeiro
    sinal de movimentação; **lacuna força diário**, já que consulta profunda não existe.
  - **Período escolhido pelo cliente** *(2026-07-31)*: `frequencia_escolhida` (null = automático)
    com as opções de `Processo::PERIODOS` — **diário (recomendado), 2 dias, 3 dias, semanal**.
    Escolha **desliga o backoff**: respeitar o pedido é o ponto de existir a opção. Trocar aplica
    na hora, não no ciclo seguinte.
    - **O risco de cada período aparece na tela**, e é MEDIDO no corpus (fração cujas 5 últimas
      movimentações cobrem menos que o intervalo): 1d→1% · 2d→3% · 3d→5% · **7d→11%**.
    - ⚠️ **Quinzenal (25%) e mensal (38%) foram cortados** na mesma sessão em que nasceram. Com
      preço único, escolher intervalo longo troca risco por **nada** — só escolheria quem não leu o
      aviso. E o dano não é proporcional ao percentual: o cliente não sente "38%", sente uma
      intimação perdida. Oferecer opção que quebra a promessa do produto e se defender com nota de
      rodapé é armadilha, não escolha informada. Teto de risco do catálogo: **11%**.
    - O motivo legítimo da opção é **controle** (previsibilidade: "verifica toda segunda"), não
      economia. Monitoramento barato de processo dormente seria outro produto, com outra promessa
      e outro preço — não uma linha escondida num `<select>`.
    - **Preço não muda com o período** (R$ 15 sempre), e a tela diz isso — senão o usuário escolhe
      o intervalo maior achando que economiza e só aumenta o próprio risco.
    - **Período retirado do catálogo degrada para automático** (`periodoFixadoPeloCliente()` exige
      valor ainda válido): quem escolheu mensal não fica preso ao período de maior risco que o
      produto não oferece mais.
    - **Lacuna sobrepõe a escolha** e força diário, mas `frequencia_escolhida` é preservada e volta
      a valer; a tela explica a substituição em vez de deixar o seletor mentindo.
  - `VarrerProcessosJob` cobra e traz a linha de base sem esperar o scheduler. ⚠️ Processo já
    trazido pela busca **não é cobrado** (revisto em 2026-08-18): ele não será consultado, e cobrar
    sem consultar é débito por serviço não prestado. Antes o job cobrava o ciclo mensal dele.
  - `monitoramento:varrer-processos` (scheduler **hourly**, `withoutOverlapping`) cobra e varre a
    MESMA lista de vencidos. Saldo insuficiente **pausa, não cancela**; fonte gated não cobra e não
    chama o provider. Pausa por `saldo` e por `cobertura` são repescadas pelo próprio comando (D+1)
    — excluí-las prenderia o processo para sempre, agora que não há passe de cobrança separado.
  - O débito roda **fora** da transação do lock, depois de a reserva de `proxima_varredura_em`
    estar gravada: `SaldoService::deduct` dispara efeitos que assumem estar depois do commit (auto
    top-up, aviso de saldo baixo com marcador em **cache**, que não faz rollback). Débito recusado
    desfaz a reserva e pausa por saldo. Idempotência continua na reserva, não no lock do débito.
  - **Não há proration porque não há mês**: parar de monitorar interrompe a cobrança na hora, e
    nada fica pendurado. A pergunta que a versão mensal precisava responder ("perco o mês pago?")
    deixou de existir.
  - **Não passa pelo `ProcessarConsultaJob`**: ele assume alvo com documento e é código
    compartilhado com produção e com a expansão de tribunais. O caminho direto é mais simples e
    não arrisca o pipeline de consulta CNPJ.
- [x] **F4 — UI** *(2026-07-31)*. `ProcessosController` + 6 rotas; `/app/processos` (fila de
      trabalho), `/app/processos/{id}` (timeline). A cobertura deixou de ser rota em 2026-09-01: virou o modal
      `Tribunais atendidos` (`<x-modal-cobertura>`) dentro de `/app/processos`. Sidebar em CONSULTAS
      + 2 entradas no `PaletteRegistry`. Blades validadas com `php -l` e **renderizadas em
      chromium headless antes de entregar** — o screenshot pegou 3 defeitos que o teste não pega:
  - a listagem ordenava por data e enterrava os monitorados ⇒ passou a ordenar por **utilidade**
    (novidade não vista → monitorado → resto);
  - a movimentação em destaque era **ruído** ("Remetidos os Autos para o Cartório Distribuidor")
    ⇒ passa a preferir a mais recente que **não** seja ruído, e só cai no ruído se não houver
    outra. 47% do corpus é ruído: sem isso a tela sugeria que nada relevante aconteceu;
  - teor de decisão com 300+ palavras dominava a tela ⇒ `<details>` com "Ler o teor completo".
  - Badge de **PAUSADO** (saldo/cobertura), lacuna declarada com datas, e o disclaimer de serviço
    auxiliar em toda página.
- [x] **F4b — faixas de volume** *(2026-07-31)*, ~~15 / 14 / 13 / 12 por processo/mês~~
      **REVERTIDA em 2026-08-18**. `PrecoMonitoramento` continua sendo a fonte única do preço, mas
      não há mais escada: R$ 0,60 por verificação, igual para qualquer carteira. O banner de
      próxima faixa na listagem, a tabela de faixas no modal e o aviso de perda de faixa na prévia
      de desmonitorar foram removidos junto. Ver §Cobrança.
- [x] **F4d — preço por verificação** *(2026-08-18, unidade confirmada em 2026-08-19)*. Troca da
      unidade cobrada (mês → varredura). A justificativa original — "bater com o concorrente, que
      cobra R$ 0,80 por processo verificado" — estava errada na leitura do benchmark (aquele preço é
      por processo/mês); a unidade foi mantida assim mesmo, porque é a que corresponde ao nosso
      custo real (uma chamada paga por consulta). Ver a correção na §Cobrança. Inclui o estorno
      automático da verificação cobrada que não entregou, a inversão da ordem
      partição/cobrança no `VarrerProcessosJob`, e a fusão dos dois passes do comando de varredura.
      `processos.cobrado_ate` ficou sem uso. Ver §Cobrança.
- [x] **F4e — preço fixo por plano** *(2026-08-22)*. Preço por USUÁRIO deixou de ser
      `desconto_pct` sobre o preço de tabela e virou capability fixa `preco_varredura_processo`
      (mesma escada da InfoSimples avulsa: Corporativo R$0,40 · Escritório R$0,60 · Equipe R$0,80 ·
      demais R$1,00). 3ª aplicação do mesmo padrão (`margem_onr_pct`, `preco_avulsa_infosimples`).
      `porVarredura()`/`Processo::PRECO_VARREDURA` (R$0,60) viraram só preço de TABELA/referência —
      não são mais o valor debitado. Ver §Cobrança.
- [x] **F4c — aviso de saldo antes da pausa** *(2026-07-31)*. Resolvido de forma **GLOBAL**, não
      por produto: `SaldoBaixoNotifier` roda em `SaldoService::deduct` (ao lado do auto top-up),
      que é o único ponto por onde todo consumo passa — consulta CNPJ, clearance, monitoramento
      contínuo e monitoramento de processos. Um aviso por produto seria inconsistente entre eles e
      envelheceria a cada produto novo.
  - **Base em consumo, não em valor fixo**: média de débitos dos últimos 30 dias ⇒ "seu saldo dá
    para ~N dias". R$ 50 é folga para quem gasta R$ 20/mês e véspera de pane para quem gasta
    R$ 600 — o número acionável é dias, não reais.
  - Degraus 15 / 7 / 3 dias (severidade baixa/média/alta), com **throttle de 7 dias por degrau**:
    um lote de 40 notas gera UM aviso, não 40. Degrau mais grave reavalia e **escala o mesmo
    alerta** (o upsert do `AlertaCentralService` é por `(user, tipo)`) — dois avisos de saldo
    simultâneos seriam ruído.
  - **Recarga resolve o alerta e destrava os degraus.** Sem isso o throttle faria um novo período
    de saldo baixo passar mudo, e o segundo susto é pior que o primeiro.
  - Saldo **zerado** não entra aqui: cada produto já pausa e sinaliza. Este notificador cobre só o
    que antecede a pausa.
  - Falha no aviso **nunca derruba o débito** (captura `Throwable`) — o dinheiro já saiu e a
    operação do usuário está em curso. Testado com a central de alertas fora do ar.
- [x] **F5 — fila de triagem de rótulos** *(2026-07-31)*. `/app/admin/movimentacao-rotulos`
      (`EnsureAdmin`), aba própria no nav do admin com badge de pendentes.
  - Ordena **desconhecidos primeiro**, e dentro deles por ocorrências — rótulo visto 500 vezes
    classificado errado polui 500 alertas.
  - Mostra o `exemplo_texto` sob cada rótulo: o rótulo sozinho raramente diz se o ato gera prazo.
  - Classificar **reclassifica o histórico** já gravado com aquele rótulo. Deixar o passado errado
    manteria a timeline poluída, e no sentido inverso movimentação crítica presa em ruído nunca
    teria virado alerta.
  - "Voltar ao padrão" apaga o override e devolve ao seed — desfazer sem precisar adivinhar qual
    era a classificação original.
  - Toda triagem entra no `AdminActionLog` com de/para e quantas movimentações foram afetadas.
- [ ] **F6 — outras fontes processuais.** TJSP 2º grau (⚠️ `lista_processos[]` é lista de STRINGS e
      `movimentacoes[]` só vem do drill, que não corresponde ao item 0), TRF2/TRF5, e os slugs
      `tribunal/*/processo` de R$ 0,04.

F1 + F2 já entregam produto vendável para cliente de 1 página, que é a maioria.

## Testes

- unit do classificador de tier contra o corpus real dos 350 movimentos (fixture do smoke)
- unit do diff: idempotência com o mesmo processo aparecendo 2x na mesma varredura
- unit do `DataBr::parse` em `dd/mm/yyyy` ambíguo (ex.: `03/08/2026`)
- feature: varredura que omite um processo não o exclui, só não atualiza `ultima_vez_visto_em`
- feature: 5 movimentações todas inéditas ⇒ marca `possivel_lacuna`
- feature: assinatura pausada por saldo não silencia o badge

## Decisões em aberto

1. **Preço por porte** — faixas concretas por número de páginas. Depende da cotação dos agregadores.
2. **Teto de páginas por assinatura** — aceitar carteira de 40 páginas ou exigir plano específico?
3. ~~**Consulta por número de processo**~~ ✅ **RESOLVIDO 2026-07-31.** Param plumbado em
   `TjspProcessosFonteBase::params()` via `chaveParamProcesso()` (2º grau usa `numero_processo`) e
   validado em smoke: filtra certo, `paginas: 1`, R$ 0,20 — mas **não amplia a janela de 5**. Serve
   ao modo processo-a-processo, não à consulta profunda (que não existe).
4. **Saída BR** para destravar o DJEN na fase 2 (~R$ 20–40/mês fixos).

## Riscos

- **Omissão silenciosa da paginação instável.** Mitigado por convergência entre varreduras e por
  nunca excluir processo não-visto. Precisa estar no termo.
- **Rótulo novo não classificado.** Mitigado por fail-open (default alerta) + fila de triagem.
- **Pausa por saldo em produto de prazo.** Aviso antes, badge explícito, termo.
- **Deploy:** rota nova referenciada na sidebar derruba a área logada inteira em 500 se faltar
  `route:cache` (memory `feedback-deploy-route-cache`).

## Acompanha o processo entre os graus — 16/10/2026

- [x] Varredura por número lê o outro grau do mesmo tribunal e sistema (`TribunalRouter::outroGrau`) e troca a capa quando ele tem ato mais recente — recurso e volta (`VarreduraProcessos::acompanharOutroGrau`). Origem gratuita: toda varredura; com custo ou grupo por documento: só com sinal de remessa/recurso nos 5 últimos atos. Primeira leitura do outro grau num processo já monitorado: atos com mais de 15 dias viram histórico e vai um aviso "agora tramita no Nº grau"; recém-monitorado faz linha de base nos dois graus. Prova ao vivo: TRT23 `0000985-02.2024.5.23.0021` (`docs/provedores/trt23/smokes.md`).
- [x] 1ª varredura de processo com várias instâncias na mesma resposta (TJMT) não alerta atos antigos (`36d84c7d`).

## Sistema e grau pelo número — 20/10/2026

Teste da conta u583 (19/10): 11 de 24 processos terminaram em "o tribunal não respondeu".

- [x] TJBA: eproc reconhece só `5…`; `80…` vai ao PJe. Alternativas que não reconhecem o número ficam por último em `TribunalRouter::outrosSistemas` — o `retry` do eproc encerrava a cadeia. Prova: [smokes TJBA](../../provedores/tjba/smokes.md#2026-10-19--roteamento-por-número-u583).
- [x] Origem `0000` sem grau informado lê o 2º grau (`Processo::grauDoNumero`).
- [x] Tribunal que responde sem o número encerra a espera como `nao_localizado` ("O tribunal não localizou este processo"), não como sem resposta; estorno igual.
- [x] 27/10: tribunal que disse "não tenho" (pelo CNPJ ou num sistema) e falhou na leitura do número encerra como `sem_leitura` ("O tribunal não abriu este processo", pode estar em outro sistema). O desfecho segue `sem_resposta`, com `detalhes.tribunal_respondeu`; a lista colada e a trilha admin trocam o texto. Sem resposta deixou de ser "Tribunal fora do ar" na colagem; isso fica só para a fonte desligada.
- [ ] Revisão visual do banner `nao_localizado` nos dois temas, desktop e celular.
- [x] TJMT 17039 (`1009473-81.2023.8.11.0041`): DV válido, `nao_encontrado` na consulta pública do TJMT e ausente do DataJud (processo de 2023) — não é falha nossa; passa a aparecer como "não localizado".

## Log de progresso

- 28/12/2026 | Esqueleto de Processos sem salto em 1440 e 390 px nos dois temas: carteira, pasta, agenda, movimentações, anotações e entrada pelo menu (`tests/Browser/estudio-esqueleto.mjs`, áreas `carteira,agenda,atos,entrada`).
- 24/12/2026 | Carteira, quadro, pastas e mudanças leem a pessoa (`pessoa_id`): documento e PF/PJ vêm da ficha (participante antes do cliente). O nome segue o cadastro e, sem ele, a ficha. Processo sem cadastro entra na pessoa pelo cadastro da ficha (ficha sem cadastro segue em Sem Pessoa).
- 24/12/2026 | Ficha automática em todo vínculo do processo, não só na consulta: o gancho saiu de `PersistenciaProcessos` para os eventos do modelo `Processo`.
- 24/12/2026 | Carteira por pessoa: cadastro sem nome usa o nome da ficha do mesmo documento (na conta 1, o grupo de 192 processos aparecia como "Nome não informado").
- 24/12/2026 | Carteira por pessoa: grupos e filtro por pessoa, contadores Todos/Seguindo/Sem Pasta/Sem Pessoa, ficha criada com o vínculo do processo e preenchimento dos processos antigos. Esqueleto da seção Pessoas e do topo filtrado sem salto em 1440 e 390 px nos dois temas.
- 24/12/2026 | Esqueleto no Início do Estúdio (volta de outra aba, outro dia, entrada pelo menu) e nas gavetas de Compromisso, formulário, Documento, Ato de Origem e Cobertura. A gaveta abre com o título real e troca só o corpo; erro fica dentro dela com Tentar novamente.
- 21/12/2026 | Sessão expirada na busca por documento. O teste de navegador confere o texto inteiro e a largura da página em 1440, 1024, 390 e 320 px nos dois temas.
- 21/12/2026 | A carteira usa a gaveta compartilhada para incluir por CNJ, com preço e estimativa mensal separados.

- 2026-12-20 — A abertura do Estúdio traz só o recorte da Visão geral. Carteira, agenda, fontes, caixa, trilha e quadro têm leituras por ID e por página. A seleção de processos e as contagens atravessam as páginas.
- 2026-12-20 — Marcas e ícones de origem no Estúdio de Processos. Cobertura de imagens ausentes, isolamento entre contas, temas claro e escuro e telas de celular e computador.
- 2026-12-20 — Estúdio de Processos integrado à carteira, DJEN, agenda e quadro no piloto administrativo. Delta validado na base isolada.

- 2026-10-27 — Mensagem de falha honesta: o eproc respondia "nada consta" ao CNPJ e `retry` ao número de outro sistema, e a tela dizia "o tribunal não respondeu" (e a colagem, "fora do ar"), com o tribunal no ar (u583, 20–23/10). Agora: ficha "O tribunal não abriu este processo", colagem "Tribunal não abriu o processo · pode estar em outro sistema do tribunal", trilha admin "tribunal respondeu, processo não aberto"; sem resposta de verdade continua "não respondeu"; "fora do ar" só para fonte desligada. Testes em `NumeroForaDoSistemaTest`, `AcompanhamentoColagemTest` e `TrilhaMonitoramentoTest`; revisão visual nos dois temas, desktop e celular.
- 2026-10-27 — Painel com a mesma caixa única do acervo: componente `x-processos.caixa-adicionar` e CSS `processos-caixa.css` compartilhados; os links "Colar vários números" e "Tribunais e cobertura" saíram do painel. Testes em `BuscaUnicaTest` (painel e acervo) e `ProcessosTelaTest`.
- 2026-10-27 — Topo do acervo enxuto: uma caixa e um botão ("Adicionar processos") no lugar de Monitorar parte / Cobertura / Buscar processos / Colar vários números; a caixa reconhece CNJ, CPF/CNPJ, OAB, lista colada e número PROAD do TJGO (vai para a consulta grátis). Pasta aberta virou o chip ativo da fileira de pastas (⋯ e ×). "Buscar em todo o acervo" virou "Filtrar o acervo". Testes em `BuscaUnicaTest`, `PastaAcervoTest`, `ProcessosTelaTest`, `busca-processos.test.mjs` e `processos-pastas.test.mjs`.
- 2026-10-26 — Acervo mais recente primeiro em lista, pasta e cliente: novidade (ato ou alteração) no topo pelo sim/não, depois o último andamento mais recente; pastas pelo andamento mais recente. Ver `acervo-por-cliente.md`.
- 2026-10-26 — Lista colada: processos do último andamento mais recente para o mais antigo, com "último andamento há X" na linha. Testes em `AcompanhamentoColagemTest` e `processos-colagem.test.mjs`.
- 2026-10-26 — Ficha no celular: ações em barra fixa no rodapé, valor corrigido e verificações compactos, faixa de prazo encurtada e atalho Equipe; a trilha sobe de 1.764 para 1.383 px a 390 px. Testes em `FichaProcessoRedesenhoTest`.
- 2026-10-26 — Cabeçalho da ficha: classe/assunto limpos, um lado por coluna com papel escrito e advogados com OAB separada, onde tramita numa linha, último andamento com data no rótulo; nomes de parte, juiz e advogado sem caixa alta. Testes em `CabecalhoProcessoTest`.
- 2026-10-25 — Sistema do tribunal (PJe, eproc, e-SAJ, Projudi...) com logo na ficha, na listagem e no modal de cobertura, que passa a agrupar por justiça e filtrar por sistema; regra única em `SistemaProcessual`. Testes em `SistemaProcessualTest`.
- 2026-10-24 — TJCE: o `3…` passa a ser lido no PJe por número, 1º e 2º grau (`tjce_pje_*`), com o recurso acompanhado na mesma passada; o `0…` migrado sai do e-SAJ pela frase "Migrado para o PJe" e deixa de pausar. Base comum com o TJMG (`PjeLegadoPorNumeroProvider`). Contrato em `docs/provedores/tjce/pje.md`; testes em `TjcePjeEsajTest` e `TjcePjeProviderTest`.
- 2026-10-23 — TJRJ: o `0…` anterior ao eproc passa a ser lido no sistema antigo (DCP) por número (`tjrj_dcp_processos`), pela API pública da Consulta Processual; a `ordem` do ato separa atos iguais no mesmo dia. Contrato em `docs/provedores/tjrj/dcp.md`; testes em `TjrjDcpEprocTest` e `TjrjDcpProviderTest`.
- 2026-10-23 — TJMG: o `5…` que não migrou para o eproc passa a ser lido no PJe por número (`tjmg_pje_processos`); migrado detectado pela frase do PJe e roteado ao eproc. Contrato em `docs/provedores/tjmg/pje.md`; testes em `TjmgPjeEprocTest` e `TjmgPjeProviderTest`.
- 2026-10-20 — Carteira por cliente do acervo deixa de contar processo excluído/arquivado (`AcervoAgrupado` usava `getQuery()` e perdia o scope global); +1 teste em `ExcluirProcessosTest`.
- 2026-10-20 — Roteamento por número no TJBA, grau pela origem `0000` e desfecho "não localizado" na varredura; testes em `NumeroForaDoSistemaTest`.
- 2026-10-19 — Radar de distribuição (processo novo por tema e região, eproc TJSP) no ar só para admin ([doc](../radar-distribuicao/README.md)).
- 2026-10-16 — Monitoramento acompanha o processo entre os graus (recurso e volta) e não alerta atos antigos de instâncias múltiplas na 1ª varredura; testes de varredura/persistência e prova ao vivo no TRT23.
- 2026-10-08 — Consulta administrativa TJGO autenticada entregue; controller real sem débito/persistência judicial, 34 testes/474 asserções e revisão visual desktop/celular nos dois temas.

- 2026-10-06 — Vídeo próprio desktop/mobile com cena de audiência corrigida substitui textos da página pública; condições recolhidas, linha do tempo preservada e reprodução/temas validados.

- 2026-10-06 — Página pública de Processos com caso fictício e linha do tempo interativa, condições verificadas no código e revisão visual responsiva nos dois temas; preservada a URL `/solucoes/monitoramento`.

- 2026-10-05 — Detalhe do processo oferece conversas e criação opcional de tarefa; data de entrega interna não é prazo judicial; [contrato](../colaboracao.md).

- 2026-10-04 — Resumo de franquia em faixa compacta no painel de processos, focado nas vagas disponíveis e com acesso às condições do plano.

- 2026-10-04 — Ata PDF Projudi integrada: extrator distingue TrueType simples de um byte de Type0/Identity-H de dois. Captura real confirma CNJ/corpo; testes PDF/Projudi/persistência 63/227 aprovados, Pint aprovado. PDFs com extração insuficiente continuam pendentes, sem promessa de anexos integrais.

- 2026-10-04 — Documentos HTML públicos do Projudi integrados: ficha real 112 eventos/5 links, 4 documentos com CNJ exato lidos no teor, ata PDF pendente por extração ilegível. Extras/avisos preservam pendências, enriquecimento conserva identidade do ato. 78 testes/278 asserções, Pint aprovado; gate HTML ativo, até 20 documentos/consulta. Anexos integrais ainda não homologados.

- 2026-10-04 — Lacuna das observações Projudi resolvida: 112 eventos/16 observações públicas da ficha real preservados no teor. Corrigido enriquecimento tardio que era ignorado pelo hash conhecido; mesmos hashes/contagem, sem falsos alertas. 77 testes/269 asserções com captura real, Pint aprovado; anexos/conteúdo não publicado ainda não homologados.

- 2026-10-04 — Recuperação/falência por CNPJ integrada com modelo 4 positivo Friggoms, 2 linhas/1 CNJ também presente no cível; nenhum ganho adicional medido. Fonte complementar ativa em consulta/vigilância, deduplica entre listas e nunca serve movimentos/número. 71 testes/318 asserções incluindo capturas reais, Pint aprovado. Insolvência INSS vazia não homologada para descoberta; resultados explicitam baixa definitiva/defasagem até 48 horas.

- 2026-10-04 — Corrigido contrato da certidão cível de segundo grau: portal oferece polo, conector omitia; INSS sem polo 400/44,90 s, passivo 200/27,16 s mas vazio, sem resolver carteira. Erro 400 não declara mais falha universal. 44 testes/205 asserções e Pint aprovados. Provimento 11/2025 confirma exclusão de falência/recuperação/insolvência do modelo cível; cobertura integral segue pendente.

- 2026-10-04 — Auditoria de testes TJBA: quatro cenários de cobertura aprovados (23 asserções), conectores 69/256, captura privada INSS 24.412 CNJs reprocessada em 6/36 sem nova emissão; teste de cadência 1/8 com data fixa. Repetição isolada não reproduziu desaparecimento da tabela users. Falhas restantes de expectativas comerciais de outros serviços não alteram prova de cobertura integral, ainda pendente.

- 2026-10-04 — Descoberta CNPJ adicional ligada à consulta/vigilância: fonte PJ sem movimentos, cadastro confirmado e acervos independentes; preserva ficha rica, captura real de 24.412 CNJs validada em memória. 13 testes/64 asserções e fluxos 5/17 aprovados; suite ampla tem 10 falhas de cobertura/preços.

- 2026-10-04 — Certidões oficiais INSS reconferidas: 24.412 CNJs cíveis primeiro grau; juizados e segundo vazios não cobrem retornos positivos de outras fontes. Modo interno de descoberta positiva por CNPJ implementado com documento estrito e deduplicação, ainda fora da vigilância.

- 2026-10-04 — Homologados seis históricos reais da carteira Militância (616 eventos), localização automática da ficha Projudi por CNJ integrada e validada na origem sem captcha; cobertura integral continua sem prova.

- 2026-10-04 — Validado fluxo de carteira TJBA sem grau até persistência: preserva proveniência Militância, resolve grau 2 pela fonte da ficha e registra linha de base sem alerta falso. Exceção limpa status anterior; 25 testes/90 asserções de varredura aprovados. Validação com respostas simuladas não comprova cobertura integral na origem.

- 2026-10-04 — Corrigida busca alternativa por número TJBA com grau indefinido: inclui segundo grau PJe após ausência confirmada; falha não equivale a ausência. Homologação integral permanece pendente.

- 2026-10-04 — Militância TJBA integrada à carteira OAB e publicada: BA60205 3.841 CNJs desde 1900, 10 testes/47 asserções; preservação de fichas e cobertura parcial explícita. Sistema/grau e completude documental ainda pendentes.

- 2026-10-04 — Militância homologada pelo leitor novo: 15.598 atuações/3.841 CNJs/16 páginas, 575/575 Projudi presentes e 3.266 adicionais; 2.702 com arquivamento informado. Referência R1 preservada. Serviço/CLI implementados, 5 testes/21 asserções e Pint aprovados; vínculo automático na carteira OAB ainda pendente.

- 2026-10-04 — API pública da Certidão de Militância localizada: OAB BA60205 com 15.598 linhas de atuação, incluindo arquivados; coleta paginada em curso (não é número final de processos únicos). Corrigida repetição de consulta/captcha no fluxo OAB quando o conector já retorna relação integral; 3 testes/9 asserções e Pint aprovados.

- 2026-10-04 — Localizados webservices MNI oficiais PJe 1º/2º; WSDL 1º timeout e 2º 403. Decreto 367/2025 art. 26 restringe novas integrações MNI de comunicações nos legados; sem concluir vedação de consultas. Solicitação de canal/cobertura/credenciamento preparada no contrato TJBA, ainda não enviada.

- 2026-10-04 — Corrigida perda de eventos Projudi com mesma data/descrição pela sequência oficial; exemplos reais 81→76 e 140→134 no hash legado. Recuperação histórica não gera alerta falso; 69 testes/228 asserções, Pint aprovado. Porta PJe CCM também truncou CNPJ/OAB (aviso de 30), descartada para carteira integral.

- 2026-10-04 — Corrigida perda da hipótese nominal ao completar/varrer por CNJ; 30 testes/97 asserções de persistência aprovados e workers receberam restart gracioso. Pesquisa localizou porta pública PJe CCM com reCAPTCHA (contrato diferente de Tencent); sem homologação de consulta/carteira ainda.

- 2026-10-04 — Busca por nome no Projudi implementada e comprovada ponta a ponta com INSS (63 CNJs/3 páginas/um captcha), filtro estável e identidade não confirmada. Testes 14/49 e Pint aprovados; resultado nominal não é carteira comprovada do CNPJ.

- 2026-10-04 — Rota recursal pública correta `DadosRecurso?codRecurso=` localizada em intimação oficial; dois exemplos com 81/140 eventos contínuos e idênticos à ficha de origem pelo parser de produção. Descoberta integral recursal ainda pendente; corrigida ressalva antiga de Projudi não integrado.

- 2026-10-04 — Pesquisa sem credencial: API unificada 204 para OAB de 575 processos, 108 movimentos distintos versus 112 eventos; DataJud 109 movimentos. Pauta pública da Primeira Turma com 21 recursos comprovada; ficha/carteira recursal pendentes.

- 2026-10-04 — Projudi publicado com 5/575 processos e 112 eventos reais, 106 testes/347 asserções; completação gratuita, origem preservada e fallback entre sistemas atuais. Relação sem ficha encaminhada à leitura por número; carteira integral mantém restrições externas.

- 2026-10-04 — Revisão de completude: homônimo SP com prefixo/região coincidentes permanece provável; PJe lê acima de mil eventos e rejeita total instável (43 testes/151 asserções). Janela diária INSS ainda bate teto 50; Projudi provou 575/575 processos de OAB suplementar e ficha 112/112 eventos no recorte ATIVO, ainda sem integração. Sem conta autenticada disponível; carteira integral CPF/CNPJ/OAB não comprovada.

- 2026-10-04 — PJe TJBA 1º/2º ativos por número, 44/16 movimentos comprovados e 70 testes/233 asserções; descoberta bloqueada por falha da paginação nativa, sem vender carteira parcial.

- 2026-10-03 — Investigação TJBA concluída: eproc número/CNPJ/OAB/nome positivos e 29/29 eventos; API oficial consulta legado SAJ, frescor pendente; contrato, custo e implementação propostos (ver Contexto).

- 2026-10-02 — TJSP eproc pelo nome da parte: índice diário da Lista de Distribuição pública (~11 mil processos/dia no 1º grau), fonte `tjsp_eproc_distribuicao` no ar e lida pela vigilância ([doc](eproc-distribuicao-tjsp.md)).

- 2026-10-01 — TRF4 no ar pela Consulta Processual Unificada (`consulta.trf4.jus.br`): número nas três seções e no TRF, CPF/CNPJ no 1º e 2º grau; no PR e em SC a busca por documento só alcança processos antigos. TJSP: eproc sem busca pública por parte ([provedor](../../provedores/trf4/consulta.md)).

- [x] 2026-10-01 — Fase 3: cinco fontes eproc TJAC/TJMS (1º/2º) e TJSE (1º) homologadas por número/CNPJ e ativadas a pedido do usuário; 27 testes/147 asserções, prazos extraídos, catálogo e roteamento conferidos. Cards e-SAJ/eproc separados; TJSE 2º segue fora. Gates no .env, caches recarregados e PIDs dos três workers renovados.

- 2026-10-01 — Expansão eproc, Fase 2 ([spec](eproc-expansao-2026-10.md#fase-2--resultado-2026-10-01)): 5 fontes eproc (TJAC 1º/2º, TJMS 1º/2º, TJSE 1º) registradas e DESLIGADAS; `TribunalRouter` escolhe e-SAJ × eproc pelo número (`FonteReconheceNumero`), varredura tenta o outro sistema antes de aceitar "não localizado", vigilância lê os dois acervos, `MigracaoDeSistema` reconhece o TJAC. 26 testes com HTML real.

- 2026-10-01 — Expansão eproc, Fase 1 medida ([spec](eproc-expansao-2026-10.md#fase-1--resultado-2026-10-01)): TJAC direto/imagem, TJMS e TJSE só pela residencial (TJMS 2º e TJSE em hosts `-download`/`-down` por `302` fixo), teto 1.000 nos três 1º graus, TJSE 2º sem acervo, `MigracaoDeSistema` cego à frase do TJAC, TJTO atrás de gov.br. ~R$ 0,29 em captcha.

- 2026-10-01 — Fila da varredura redesenhada ([spec](fila-varredura.md)): o comando despacha `VarrerLoteMonitoradoJob` por origem na fila `monitoramento` (cobrança dentro do job, uma origem por vez), vencimento espalhado em 03:00–06:00 SP por processo, prazo aberto fura a fila, atraso medido em `Cache monitoramento:fila:ultima`.

- 2026-10-01 — Processo que MIGROU de sistema (e-SAJ → eproc/PJe, mesmo número) é detectado pela frase do tribunal (`MigracaoDeSistema`): TJSP → eproc passa a ser lido pela porta eproc, por número; destino que não lemos pausa como `migrado`, sem cobrar, com selo na tela. No acervo: 1 TJSP monitorado e 19 TJCE.

- 2026-10-01 — 🔴 Cota de processos cobra só o EXCEDENTE: os N monitorados mais antigos são os inclusos (antes, 19 num plano de 18 pagavam os 19, e 18 também), e a franquia passou a valer antes da escada por fonte — com a escada na frente nenhum tribunal de robô próprio respeitava a cota. TJPR fora do monitoramento (Projudi sem movimentações); DJEN/digest/resumos no relógio de SP.

- 2026-10-01 — 🔴 TJSP 1º grau: trilha sob demanda (`carregarMovimentacoesAjax.do`) voltou a ser lida — o monitoramento do TJSP gravou zero movimentações por ~1 dia ([e-SAJ direto](esaj-direto.md)).

- 2026-10-01 — Estudo de cobertura e fila ([estudo](estudo-cobertura-e-fila.md)): 🔴 TJSP e-SAJ sem trilha desde 01/10 (movimentações via `carregarMovimentacoesAjax.do`); TJPR sem movimentação; TRT é a ficha mais rica; DataJud atrasa até 388 dias; fila ociosa (29 processos), desenho por origem proposto.

- 2026-10-01 — Feedback da sidebar: Prazos e Vigilância voltam ao acesso direto, em grupo Jurídico discreto.

- 2026-10-01 — Navegação processual consolidada em um item da sidebar e quatro abas (`AbasConta`).

- 2026-09-30 — [x] `/app/oab` paginada: publicações de 15 em 15 e processos encontrados de 20 em 20 (`pi`/`pc` independentes, página além do fim cai na última), troca só da lista clicada sem recarregar, total real no cabeçalho. Antes as listas paravam calado em 100/500.

- 2026-09-30 — [x] "Consultar agora" na tela de todo processo (ao lado do Monitorar; "Verificar agora" quando monitorado): consulta única com preço no botão, estorno se o tribunal não responder, só acompanha se já há varredura em curso e reserva `proxima_varredura_em` para o agendador não cobrar junto. Tribunal não atendido: botão desabilitado com motivo + portal.

- 2026-09-30 — [x] OAB: aviso de publicação sem resumo substituído por checagem de cobertura e atalho ao detalhe do processo, com preço por verificação e portal oficial quando indisponível.

- 2026-09-30 — [x] Remoção da OAB pergunta se deve também encerrar os acompanhamentos dos processos associados; padrão mantém, acervo/histórico preservados, operação transacional e limitada à própria conta.

- 2026-09-30 — [x] OAB: resumo estruturado de atos explícitos substitui o trecho cortado; leitura expandida do formato paulista separa classe, assunto, partes, despacho e advogados. Sem extração segura, preserva a publicação completa.

- 2026-09-30 — [x] Data e badge de tipo das publicações OAB aumentados de 14 para 16 px, com mais espaço horizontal no badge.

- 2026-09-30 — [x] Publicações OAB: prévia curta do teor, ficha recolhida de relator/partes/advogados e tribunal com logo oficial abaixo da data; cabeçalhos não reconhecidos preservam o texto integral.

- 2026-09-30 — [x] Tela OAB reorganizada com resumo, leitura expandida e tipografia responsiva; limpeza de CSS/HTML do DJEN corrigida, inclusive na exibição do legado. Ver `djen-monitoramento-por-oab.md`.

- 2026-09-29 — Monitoramento por OAB (F3) no ar: `/app/oab` com cadastro de OAB, histórico e varredura do DJEN, alerta por processo, carteira pela busca por OAB nos tribunais e cobertura por estado. Sem cobrança nem teto. Aguardando teste do Felipe. Ver [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md).

- 2026-09-29 — Busca por OAB (3º eixo) no `EsajProvider`/`EprocProvider` + `App\Support\Oab`; fonte repassa só onde medido (TJSP 1º/2º, TJCE, TJAC, TJAL, TJMG, TJSC, TJRJ 1º). Smoke TJSP 155, TJCE 27, TJSC 1.000. Falta F3 (alvo OAB na tela). Ver [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md).

- 2026-09-29 — Medição DJEN × acervo por OAB (4 OABs reais + censo de busca por OAB nos tribunais): ilimitado por OAB é vendável como alerta de intimações, não como carteira completa; consultar com prefixo da UF. Detalhe: [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md#acervo-por-oab--medição-de-2026-09-29-veredito-sobre-ilimitado-por-oab).

- 2026-09-29 — Botão "Monitorar" nos processos listados nos cards de consulta: número CNJ estruturado no presenter, prévia `POST /app/processos/opcoes-do-card` (processo + vigilância), confirmação pelas rotas de sempre. Spec: [`monitorar-a-partir-do-card.md`](monitorar-a-partir-do-card.md).

- 2026-09-25 — TJSP eproc (consulta unificada) voltou a abrir: sem o proxy da Oracle, sai pelo residencial com sessão pegajosa. Processo 215 relido com foro Matão; 2 testes novos em `EsajCoberturaTjspTest`.

- 2026-09-21 — Logos quadradas de tamanho uniforme em todos os modais que usam `logo-tribunal`.

- 2026-09-21 — Identidade dos tribunais padronizada nos modais com logos locais e proporção preservada.

- 2026-09-21 — Modal compartilhado de cobertura: cards substituídos por linhas e ordenação natural por sigla.

- 2026-09-21 — Ordenação da busca por documento passou a usar tribunal/grau declarados pelas fontes,
  substituindo a sequência de inclusão no catálogo; teste de ordenação atualizado para painel e acervo.

- 2026-09-21 — Redesign da busca por documento: 22 testes de tela (95 asserções), 3 regressões
  JavaScript de filtros/cobrança e build passaram. Chromium: 320/390/768/1440 px, claro/escuro,
  sem overflow horizontal e com total/ação visíveis; envio interceptado comprovou seleção fora
  do filtro. Suíte de confirmação mantém 4 falhas preexistentes, reproduzidas no HEAD anterior.
  Nenhuma consulta paga.

- 2026-09-20 — Ampliação Sul implementada e não ativada: 99 testes (75 de fontes/motor e 24 de interface/varredura) passaram, Pint e sintaxe JavaScript conferidos; PR aguarda credencial, RS/SC aguardam desbloqueio/homologação, sem consultas pagas.

- 2026-09-10 — Trava de recarga da trilha passou de marca permanente por processo para versão do resultado; conferidos os vínculos 2712/2713 do processo 2711, com consultas concluídas sem movimentações.

- 2026-09-10 — Corrigida a espera no detalhe de processos ligados: conclusão sem movimentações atualiza a ficha automaticamente; abrir acervo pronto não consulta novamente.

- 2026-09-20 — Contraprova Sul: corrigida sonda TJSC sem User-Agent, Turnstile identificado; RS 403 e autenticação exigida nos dois SOAP do PR reproduzidos. Ver ledgers dos provedores.

- [x] 2026-09-20 — TJSC: POST Turnstile e sessão HTTP homologados por número/CNPJ nos dois graus; 1.000 registros por relação, fichas amostradas com 69/59 eventos, parcialidade preservada. Testes de cookie incluem domínio, caminho, HTTPS e renovação. Gates desligados até CPF/acompanhamento; evidências e estimativa de custo no ledger TJSC.

- 2026-09-20 — Correção TJSC validada com 74 testes de regressão e Pint; nove soluções Turnstile na homologação (estimativa R$ 0,09, sem débito de cliente). SCMPP passa a descartar complementos conforme §6º.

- 2026-09-20 — TJSC: CPF autorizado retornou nenhum registro nos dois graus; reconhecido marcador real de resposta vazia com 23 testes aprovados. Falta ocorrência positiva por CPF e acompanhamento recorrente; gates desligados.

- [x] 2026-09-21 — Filtro de tribunal visível no acervo geral e por cliente, com opções da conta e seleção preservada na paginação e navegação local.

- 2026-10-03 — TJBA integrado/ativo: eproc 1º com nome em duas etapas e histórico SAJ 1º/2º via API oficial; legado bloqueado no acompanhamento, acervo atual protegido; CPF/CNPJ positivos pendentes.

- [x] 2026-10-05 — TRF6 2º grau medido, integrado e ligado: INSS 1.000 (teto declarado), número com 16 eventos e prazo; Chrome honesto sem conta, fixtures reais, testes e PIDs renovados ([contrato](../../provedores/trf6/eproc.md)).

- [x] 2026-10-06 — TJTO 1º/2º medidos e integrados com sessão gov.br encadeada, fixtures reais, gates e reentrada; TJRS 403 também em Chrome honesto nos dois graus, prova registrada e frente encerrada.

## TJTO — cobertura integral em avaliação (2026-10-06)

- [x] Eproc 1º/2º permanece autenticado; inventário oficial ampliado para SPROC, SEEU e SICAP judicial.
- [x] Fase 1 SPROC: consulta pública nominal e ficha real com 22 movimentos; número antigo sem CNJ, vínculo com eproc pendente.
- [ ] SEEU positivo por número/documento: AWS WAF persistiu em Chrome honesto direto/residencial após dois vouchers. Fonte nacional existente não acompanha por número.
- [x] SPROC histórico cível PJ paginado, confirmado por CNPJ, ativo por env; sem acompanhamento do protocolo antigo.
- [ ] Correspondência SPROC/CNJ e acesso SICAP: ainda não homologados.

Log: 2026-10-06 — Não declarar TJTO integral; três acervos adicionais documentados com provas e impedimentos no [contrato TJTO](../../provedores/tjto/eproc.md#tjto-além-do-eproc--fase-1-em-2026-10-06).

- 2026-10-06 — [SPROC TJTO](../../provedores/tjto/sproc.md) publicado: 372 processos confirmados, 43/22 movimentos nos smokes, 23 testes/173 asserções, workers renovados; SEEU/SICAP pendentes.

- [x] 2026-10-07 — Organização judicial por estado e tribunal concluída: 27 UFs, fichas individuais, fontes locais conferidas e memórias redirecionadas ([entrada](../../provedores/tribunais/estados.md)); homologação das fontes continua independente.

- [x] 2026-10-08 — [TJGO](../../provedores/tjgo/README.md): buscas de processos corrigidas e OAB completa integrada no provider; carteira genérica exclui TJGO por não guardar complemento N/A/B/S, preservando DJEN sem prometer cobertura integral.


## Inscrição complementar OAB — 08/10/2026

- [x] Cadastro/rotulagem/máscara preservam a letra; DJEN confere destinatário exato. Carteira GO por etapas com checkpoint, graus reais e limite parcial explícito. [Contrato do produto](djen-monitoramento-por-oab.md#complemento-da-inscricao-e-carteira-retomavel--08102026).
- [ ] Homologar integração ao vivo da carteira GO; a pendência judicial e suas provas ficam na [ficha do tribunal](../../provedores/tjgo/README.md#cadastro-e-carteira-oab--08102026).

Log: 2026-10-08 — Complemento OAB e carteira GO retomável entregues no código/schema/UI, com testes e revisão visual; nenhuma nova consulta paga nesta etapa.

- 2026-10-08 — Leitura TJGO por CNJ ganhou tentativa pública direta homologada e evidência estruturada, preservando fallback contratado e preços; limites/provas na [ficha TJGO](../../provedores/tjgo/README.md#ficha-publica-por-cnj--08102026).

### Log de 09/10/2026
- 2026-10-09 — Planos novos não incluem processos individuais de terceiros.

- [x] 2026-10-09 — Vigilância de partes: contador de vagas disponíveis da conta no painel, modal e opção semanal (a cada 7 dias), via `FranquiaPartes`; conta inclui membros, sem contar canceladas ou pagas. Revisão desktop/celular nos dois temas aprovada e teste de isolamento/contagem passou.

- [x] 2026-10-10 — Documentos públicos TJGO sob demanda na ficha, com downloads PDF/HTML/CMS e isolamento por conta; 31 testes/94 asserções, Pint, PDF real sem débito e revisão visual das parciais em desktop/celular claro/escuro. Escopo/provas exclusivamente na [ficha do tribunal](../../provedores/tjgo/README.md#documentos-publicos-entregues-na-ficha--10102026).

Log 10/10/2026: seleção de movimento e download público TJGO entregues sem consulta automática ou cobrança adicional, com acesso revalidado na origem.

Verificação final TJGO em10/10: 122 testes/628 asserções, Pint e estados documentais revisados em desktop/celular nos dois temas; formatos não reconhecidos ficam explicitamente indisponíveis. Cobertura e pendências permanecem somente na memória do tribunal.


- [x] 2026-10-13 — Continuação TJGO além de40 páginas implementada/testada; texto OAB revisado em desktop/celular claro/escuro. Log:21 testes/136 asserções; homologação real e escopo na [ficha TJGO](../../provedores/tjgo/README.md#continuação-da-carteira-além-de-40--13102026).

- [x] 2026-10-14 — Persistência SEEU conserva sequência de eventos distintos no mesmo dia/texto e exclui invalidados da trilha; regressão e replay real sem duplicação. Cobertura e dependências exclusivamente na [ficha TJGO](../../provedores/tjgo/README.md#homologação-real-de-carteira-e-seeu--14102026) e no [contrato CNJ](../../provedores/cnj/README.md#seeu-público-próprio-por-cnj--14102026).


## Cálculos vinculados ao processo — 27/10/2026

- [x] Entradas da ficha usam assistentes de atualização e cumprimento de sentença; criação sem `fluxo` também abre atualização. Removido o atalho do resultado para o editor anterior.
- [x] Retorno aguarda o autosave e permanece na calculadora se salvar falhar; vínculo por CNJ normalizado e usuário preservado ao reabrir. Custos salvos também aparecem na ficha, com rota própria.
- Atualização iniciada pela ficha sugere valor da causa/data de distribuição e começa sem juros; cumprimento exige os valores da condenação informados pelo usuário. Recuperação de rascunho tem prioridade sobre sugestões.
- [x] Removidos a view, o JavaScript e o inicializador SPA do editor anterior; novos rascunhos desse editor são recusados. Memórias importadas sem respostas ficam disponíveis para leitura/exportação sem alterar os parâmetros originais. Contagem de produção em 27/10: zero memórias concluídas e zero rascunhos do editor retirado; um rascunho do assistente sem resultado.

Log 2026-10-27 — Corrigido percurso processo → assistente/custo → salvar → processo; regressão por conta e revisão de partials em Chromium em 16 cenários (390/1440 px, claro/escuro, três calculadoras e memória registrada), incluindo foco e alternância. Build Vite, Pint, quatro suítes Node e regressões PHP aprovados. Sem consultas pagas; não equivale a sessão autenticada real.
