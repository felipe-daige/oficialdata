---
status: em-andamento
atualizado: 2027-01-02
owner: OficialData
tags: [produtos, investigacao, busca-de-bens, advocacia]
---

# Canvas de investigação — a rede de um CPF/CNPJ

## Minha Conta

- [x] 02/01/2027 | **Dívidas da ficha: total, Nada Consta e curva.** O CADIN entra no total quando a dívida ativa deu Nada Consta; senão fica fora e a linha avisa. Com dívida ativa e protesto juntos não há total único, porque o protesto sem credor pode ser a mesma dívida. A gaveta de fonte com Nada Consta ou Sem Resposta tem a mesma ordem de quem tem registro, em todas as categorias. Como Cresceu fica à vista, em uma faixa baixa depois da lista.
- [x] 02/01/2027 | **O que falta aparece uma vez só.** O bloco **Todas as Consultas** repetia, em cada assunto e na tela **Falta Consultar**, as mesmas fontes que já estavam na lista com círculos. Agora a escolha é só na gaveta do assunto ou na lista por categoria. O assunto que já tem consulta mostra **Consultas Feitas**, com a data, o resultado e **Atualizar**. Em Processos, os atalhos por Justiça e por assunto ficam em **Escolher por Justiça**. Tocar em **Situação do CPF**, **Situação do CNPJ** ou **Óbito** ainda não consultado abre a gaveta de Identidade inteira (`conferirRegistro`), só com a fonte tocada marcada.
- [x] 02/01/2027 | **Gaveta única para cada fonte de dívida da ficha.** Abre com o total, a quantidade e o período. Cada registro cabe em uma linha: sem credor, o protesto aparece pelo dia e pela cidade. Avisa quando os valores são iguais e quando o CADIN Nacional pode repetir a Dívida com a União. Traz o próximo passo. `abrirDivida` em `estudio-ficha-risco.js`.
- [x] 02/01/2027 | **A gaveta do score explica a base.** Diz o risco, quantos pontos faltam para a próxima faixa, as negativações que aquela base trouxe, as outras bases e o próximo passo. O botão leva ao teste de aluguel. Substitui a **Score por Base**, que só repetia a barra (`abrirScore` em `estudio-ficha-credito.js`).
- [x] 02/01/2027 | **Boa Vista, Serasa e Quod viram Bureau de Crédito.** Esfera `bureau` em `EsferaFonte`. Continuam fora das páginas e peças públicas, como a esfera `privada`, que fica só com as fontes de localização.
- [x] 02/01/2027 | **Garantia-Safra em Bens,** junto das fontes rurais, com o nome **Garantia-Safra (Benefício Rural)**. Não mede crédito nem renda: indica trabalho no campo e o município.
- [x] 02/01/2027 | **A Justiça consultada e sem processo também abre na ficha.** Com vários tribunais e nenhum processo, a linha (Justiça Federal com TRF3 e TRF6) não respondia ao toque. Agora lista cada consulta por tribunal e grau, e cada uma abre o painel curto da fonte, com a data, o comprovante e Consultar de Novo. Com uma consulta só, abre direto nela.
- [x] 02/01/2027 | **Cada bloco de dívida diz de qual consulta veio.** Abaixo do cabeçalho: nome da consulta, órgão, dia e comprovante, quando há. A lista de fontes ganhou o título **Todas as Consultas**. O Próximo Passo dos protestos diz quem avisou, que a busca é na CENPROT e o preço.
- [x] 02/01/2027 | **A gaveta de processo no Quadro do caso e no Conhecer, e Falta Consultar no fim da lista.** `processoGaveta.daCarteira({ ids, id })` abre o processo da Carteira nos Alertas e no Quadro, com leitura, logo e tarefa num lugar só; sem acesso a Processos a função não existe e o link de sempre continua. No Quadro, Ver Processo abre por cima do painel e Voltar cai no mesmo painel. No Conhecer, o achado de tribunal (`processo: true`) lê `GET /app/relatorios/{id}/gaveta-processo?chave=`, montado das respostas gravadas do próprio relatório, com o mesmo lado e o CPF de terceiro mascarado; Ver a Fonte e Ver Comprovante ficam nas ações, e a volta cai no processo em que a pessoa parou. Processo do TCU segue na gaveta antiga; PDF e API não mudam. Na ficha, a lista inteira e sem filtro termina em Falta Consultar, a mesma peça da categoria, que abre a escolha sem cobrar.
- [x] 02/01/2027 | **Dívidas do resultado em um bloco por fonte.** O cabeçalho, com letra maior que as linhas, diz o nome da fonte, o que ela reúne, quantos registros e o total. Cada registro traz tudo na própria linha; só abre o item com mais de um. Protesto sem o nome do cartório aparece pela data e cidade. Débito da União e do Estado aparece pelo tributo. Fonte sem valor fica depois das que têm total. `listaDividas` em `estudio-resultados.js`.
- [x] 02/01/2027 | **CADIN de São Paulo.** O estadual (`sefaz_sp_cadin`) saiu de venda: só existia pela InfoSimples, que está sem saldo. A falha antiga dele não aparece mais na ficha nem no resultado. O municipal (`pref_sp_cadin`) mostra a quantidade de pendências por órgão e onde regularizar, no lugar de **Não Informado**. A Prefeitura não publica valor nem data. Um não substitui o outro: cada um cobre o próprio ente.
- [x] 02/01/2027 | **A linha de uma fonte na ficha abre aquela fonte.** Antes, abria o resumo da consulta inteira. **Nada Consta** e **Sem Resposta** abrem um painel curto com a resposta, a data, o comprovante e a nova consulta com preço. **Ver Consulta Completa** leva ao resumo antigo. Fonte com registro abre no detalhe dela. Vale para todas as categorias.
- [x] 02/01/2027 | **A mesma gaveta de processo na Carteira e nos Alertas, com dois atalhos.** `processoGaveta.abrirProcesso({ ids, id, ler })` abre um processo direto e anda pelos vizinhos da página (`GET /app/processos/studio/{processo}/gaveta`). O bloco Seu Acompanhamento traz próximo prazo, responsável, anotação e novidades. Ato que a conta não pode ler segue escondido (`ProcessoMovimentacao::visiveisNoEstudio`, a mesma regra da lista de atos). Na Carteira e na busca o nome abre a gaveta; Abrir Trilha e Abrir Processo levam à página completa. Nos Alertas, a linha de processo vira Ver Processo e não marca o alerta como visto. Depois de acompanhar, Próximo Passo oferece Avisar de Processo Novo (vigilância da parte pelas rotas que já existiam, com prévia e aceite antes de cobrar, dispensa de 30 dias). Contra Quem abre Adicionar Alvo com o nome: `contrapartes` só vem quando a origem separa os nomes com segurança, e nome igual nunca é tratado como a mesma pessoa.
- [x] 02/01/2027 | **Assunto anterior na ficha.** No pé de cada assunto há Anterior e Próximo, no computador e no celular (`pfVizinhos`, em `estudio-perfil.js`). Antes só havia Próximo, e só no celular. O primeiro assunto não tem anterior. No último, o celular volta à lista.
- [x] 02/01/2027 | **[Contatos](contatos-ficha.md).** Tela e gavetas novas no ar, com aviso e atalho do contato que também é de outra ficha.
- [x] 02/01/2027 | **[Crédito e Renda](credito-renda-ficha.md).** A aba mostra a zona do score em três cores, testa aluguel ou parcela contra a renda e leva a fiador, processos e bens. Cada negativação abre com prazo de saída, bases e os processos do mesmo credor.
- [x] 02/01/2027 | **Consultar Agora e Escolher Vários na gaveta de processo.** O processo que veio só com número e partes oferece a consulta avulsa daquele número (`POST /app/processos/consultar-numero`, preço conferido na mesma conta que debita, segundo toque para cobrar) e mostra a espera real e os detalhes na mesma gaveta. Sem leitura, não localizado, tribunal fora ou consulta interrompida: o valor volta ao saldo, e a tela só diz isso quando o estorno aconteceu (`progresso.estornado`). O processo consultado entra na Carteira sem acompanhamento. Na lista, Escolher Vários usa o lote colado de CNJ (`lote-cnj/conferir` e `lote-cnj`): total de agora, estimativa do mês e quem fica fora antes de confirmar, em uma pasta "Processos de {nome}". `ProcessosDaPessoa` completa os itens com o que a Carteira da conta já leu, para a ficha e a lista contarem igual; o padrão `ativo = true` da tabela não conta como Em Andamento (`extras.situacao_tribunal`). O botão azul em link deixou de ficar cinza com o mouse em cima.
- [x] 02/01/2027 | **Gaveta única de processo, na ficha e no Resultado.** As linhas por lado e por Justiça abrem a lista (busca, filtros, ordem e 12 por vez), e cada processo abre ali mesmo, com Anterior e Próximo, dedo para o lado no celular e setas no teclado. Quando o tribunal só deu número e partes, a gaveta diz "Detalhes Não Consultados". Acompanhar mostra o preço do servidor e só contrata no segundo toque. Um leitor só (`ProcessosDaPessoa`) alimenta a contagem da ficha (`LeituraDaFicha`) e a lista, para as duas nunca discordarem; situação que não é andamento nem baixa (Suspenso, Julgado) fica sem selo. "MOVIMENTO" do eproc do TJMG e "Tramitação prioritária" do TJSP contam como Em Andamento em todo lugar (`ResultadoFonte::ativo`). A peça `estudio-processo-gaveta.js` não conhece a tela que a chama: **Carteira, Alertas, Quadro e Conhecer vêm depois**, com o bloco do acompanhamento. Toda gaveta de grupo e item da ficha ganhou o ícone da categoria ou a logo. Rotas em POST porque a busca leva nome de pessoa. Teste: `tests/Browser/estudio-processo-gaveta.mjs`.
- [x] 02/01/2027 | **Endereço em partes no resultado da consulta**, no cadastro do CNPJ, na ficha da Junta e no titular do telefone (`itensEndereco`, em `ResultadoDetalhePresenter`). Texto que não dá para separar fica inteiro.
- [x] 02/01/2027 | **Bens começa por Imóveis por Estado.** Na ficha e no quadro do caso ela é a primeira da categoria, com o selo Recomendada até a primeira pesquisa, e segue desmarcada porque cobra o cartório. Áreas Contaminadas (CETESB) saiu da categoria: é risco de um endereço, não bem da pessoa, e fica só no Catálogo.
- [x] 02/01/2027 | **Endereço em partes também na Sede da empresa** (Identidade) e na lista de imóveis do IPTU e da União. Com divergência entre fontes, a sede continua em uma linha, porque a escolha é entre textos inteiros.
- [x] 01/01/2027 | **Bens em linha e menos desenho.** Cada imóvel é uma linha com um selo (Com Penhora, Ler Matrícula, Sem Penhora); na gaveta ficam a conclusão em uma frase, o cartão com o desenho, os ônus pelo nome, a dívida garantida, o botão do próximo passo (Ler Matrícula com preço ou Abrir Imóvel), o motivo quando não dá para consultar e Anterior e Próximo. Matrícula de mais de 30 dias avisa a idade. A gaveta também oferece as consultas daquele imóvel, com preço, da mesma lista da página dele (`ImovelEstudio::pagina`): matrícula, certidão, IPTU, Receita, riscos do terreno em São Paulo e as rurais. O código do cartório (CNS) vira número e cidade por `ServentiaPorCns`; nome com dois números diferentes não fecha o cartório. Imóvel da União não pede matrícula, e a cidade dele sai do começo do RIP (`MunicipiosIbge::doRip`, tabela TOM da Receita). Processos começa pelo lado da pessoa, e cada Justiça diz em quantos ela é ré, com o total de apoio. As barras e pontos coloridos de Vínculos, Processos e Histórico viraram ícones. No computador, Todas as Consultas saiu do fim das categorias e está em Mais Ações; no celular continua no fim, porque a categoria não tem esse menu.
- [x] 01/01/2027 | **Encontrar Dados já salva na ficha.** O nome e o nascimento achados pelo CPF entram na ficha sem pedir confirmação. Se a gravação falhar, os campos ficam preenchidos com **Salvar**, sem nova cobrança. Pelo nome, a escolha da pessoa continua, por causa dos homônimos. `estudio-ficha-identidade.js`.
- [x] 01/01/2027 | **Ficha sem repetição.** O score aparece uma vez, com logo, número, faixa e barra, acima das negativações. O dado que diverge leva o selo no próprio campo e vem primeiro no grupo, sem linha duplicada no topo de Identidade. Falta Consultar vem depois do resultado, em toda categoria.
- [x] 01/01/2027 | **Logo oficial em toda linha da ficha.** Crédito, Processos, Integridade, Bens e Histórico mostram a marca do órgão (Boa Vista, Serasa, CGU, TCU, tribunais, INPI). Justiça Federal e do Trabalho usam a marca delas mesmo reunindo vários tribunais. Sem marca oficial, vale o ícone da categoria; nenhuma linha fica sem figura.
- [x] 01/01/2027 | **Cabeçalho da ficha enxuto.** Nome, documento, um aviso e as ações. O aviso diz quantos pontos pedem atenção, abre a lista deles e só ganha nome no que é grave ("Óbito e Mais 6", "CPF Suspenso e Mais 2"). O valor da dívida, a situação do CPF e o óbito saíram do topo: estão na lista e em Identidade. Anotar virou só ícone. No celular, telefone e WhatsApp foram para a barra de baixo, em toda categoria.
- [x] 01/01/2027 | **Categorias da ficha em lista, sem grade.** Os resultados de cada categoria ficam um embaixo do outro em qualquer largura (antes, no computador, dividiam a linha em dois). Em Certidões, cada uma aparece pelo nome, com logo, validade e selo, em uma coluna por situação (Positivas, Vencidas, Em Emissão, Sem Resposta, Em Dia). Até seis positivas e quatro das outras aparecem inteiras; acima disso, **Ver Todas** abre a gaveta com filtro. Peça `partes.secoes`, em `estudio-ficha-partes.js`.
- [x] 01/01/2027 | **Ficha: estado de uma consulta é selo, resumo de várias é texto.** O resumo colorido da lista de assuntos (e da linha Próximo) leva sinal, ✓ ou alerta, além da cor. O Resultado no detalhe e a marca do contato (Confirmado, Sem Resposta, Descartado) viraram selo. Marcar ou desfazer um contato redesenha a linha na hora: antes só aparecia ao reabrir a ficha.
- [x] 01/01/2027 | **Selo Recomendada com o motivo.** Uma recomendação por escolha, sempre com a razão e nunca marcando o que é pago à parte. Depósito aberto por um pedido sem saldo já vem com o menor valor pronto que o cobre (`recomendado`, em `estudio-saldo.js`); o Crédito Completo do Conhecer é recomendado só na relação Devedor; em Completar Ficha com o caso em Cobrança de Dívida, só a primeira pesquisa de imóveis ainda não feita, que segue desmarcada. Contatos e Busca Nacional trocaram a descrição pelo motivo. A regra `.recomenda` mora em `estudio-base.css`. Planos pelo uso real ficou para depois.
- [x] 01/01/2027 | **Sugestões no momento certo.** Uma por tela, ligada ao que acabou de acontecer e nunca depois de falha. Matrícula com penhora oferece a certidão com fé pública (`MatriculaLoteEstudio`, chave `pedido`); sem consulta a sugerir, o cartão **Fique de Olho** oferece acompanhar a pessoa. Todo cartão tem **Agora Não**, que o esconde por 30 dias para aquela pessoa. Quem sai para depositar volta ao pedido guardado, com o preço conferido de novo (`pedidoGuardadoEstudio`, só na memória da página). Dentro da cota, o botão não repete "pela Cota": o selo já diz. Medição em `eventos_uso`.
- [x] 01/01/2027 | **Linha de consulta com uma linha de apoio e tamanho fixo.** Nome curto e apoio sem quebrar, em todas as categorias: a fonte privada lista dois campos e quantos mais. Marcar não muda a linha: o preço fica, Já Tem e preço dividem a mesma coluna, e saiu o modo que encolhia tudo quando o rodapé avisava saldo, cota ou dado faltando. Prova: `conferirTamanhoFixo` nas cenas da gaveta e a medida de altura em `estudio-selecao.mjs`.
- [x] 01/01/2027 | **Um selo só para consulta parada: Pausada**, em Início, gaveta, Catálogo, Ficha, Veículos, Acompanhamento e Fontes dos Processos. Antes eram Em manutenção, Indisponível, Manutenção e Em Manutenção, cada tela com um desenho. Saiu também a trava do primeiro depósito, com o cadeado e a gaveta **Fazer um Depósito**, e o nome dos fornecedores nos textos da ficha.
- [x] 01/01/2027 | **Próximo Passo sem atraso.** O cartão aparece quando a oferta é confirmada, e só o preço chega depois, sob o brilho, com o botão travado. Se a cotação falhar, o botão abre o Escolher. A ficha é lida junto com o detalhe do resultado, e catálogo, endereços e cadastro são lidos uma vez para todas as sugestões. No resultado, o cartão que demora mais de meio segundo vai para o fim quando a categoria dele já está aberta na tela, para não empurrar a leitura. O brilho do selo de consumo na gaveta virou pílula, como o selo. Prova: `espera` e `formaDoSelo` em `tests/Browser/estudio-proximo-passo.mjs`.
- [x] 01/01/2027 | **Toda consulta termina no resultado completo.** Ao concluir, pela pílula ou pelo histórico, a consulta abre a tela por pessoa, com todas as fontes (`terminaNaFamilia`, em `estudio-lotes.js`). Só Matrícula e Imóvel Rural mantêm a tela própria. O CADIN entrou na leitura de dívidas (`DividaEstudio::CADIN`) e não soma duas vezes o que já está na Dívida Ativa. O Próximo Passo virou um cartão só, depois das fontes, com o que a consulta pode mostrar e o preço no botão.
- [x] 01/01/2027 | **A ficha só oferece o que se consulta pelo CPF ou CNPJ dela.** Fonte que exige dado de imóvel, veículo, telefone, e-mail ou nome (Bombeiros, IPTU, CIB, CAR, SQL, placa) sai da gaveta da categoria e das ofertas da ficha, e segue no catálogo. Regra em `fontesDoAssunto.daPessoa`: `requisitos` só com `uf` e `municipio`. Áreas Contaminadas da CETESB, que pesquisa pelo nome, fica só na ficha de empresa.
- [x] 01/01/2027 | **Falta Consultar abre a categoria inteira.** O botão de cada assunto lista todas as fontes da categoria (`fontesDoAssunto`, em `estudio-familias.js`, com a regra de `FamiliaEstudio::categoria()`), e o número dele sai da mesma lista. Vem marcado só o essencial que falta. As outras ficam à vista, desmarcadas; a já consultada aparece em **Você Já Tem**. Categoria com fontes por estado ganha o seletor de Estado. A que espera o primeiro depósito traz **Depositar**, e a fora do ar fica desligada com o motivo (`/catalogo/{id}?fechadas=1`).
- [x] 01/01/2027 | **O que falta em cada assunto da Ficha é um botão só.** As linhas soltas **Não Consultado**, com círculo na própria tela, saíram. No lugar, **Falta Consultar N** fica à vista, com as logos e os nomes, e abre a gaveta do assunto, onde ficam os círculos, o preço e a confirmação. Conta também a fonte restrita, que mostra Pedir. Situação do CPF e Óbito seguem como linhas, porque são respostas. As logos oficiais (`ctx.logo`) entram nas linhas do quadro, nas listas dos grupos, em Falta Consultar e nas fontes da gaveta de consultas.
- [x] 01/01/2027 | **Toda ficha diz o que falta e ajuda a preencher.** Ao abrir, a ficha mostra selos do que já tem e do que falta: CPF, Nome e Nascimento na pessoa, CNPJ e Razão Social na empresa (`oQueFalta`, em `estudio-alvo-ui.js`). Vale na gaveta, na Ficha Completa, no quadro do caso e na ficha só com o nome. Na empresa sem razão social, Encontrar Dados lê a Receita de graça, dentro das grátis do dia, ou a pessoa digita. Um nome que já existe nunca é trocado. Preencher não é obrigatório: a ficha continua aberta para consultar. Na Ficha Completa, o bloco aparece ao abrir e em Identidade. Fechar uma gaveta deixou de levar a ficha de volta ao topo. Testes: `estudio-ficha-identidade.mjs`, `EstudioAlvoTest` e `EstudioIdentidadeFichaTest`.
- [x] 01/01/2027 | **Valor sempre na direita e um só Pedir.** Nas gavetas de escolha, o preço ou a cota fica à direita, no meio da linha, em qualquer largura. O nome quebra linha, e o selo encurta no celular. A fonte restrita usa as mesmas colunas: cadeado no lugar do círculo e **Pedir** do tamanho do preço (`.odLinhaRestrita`, em `estudio-base.css`), também na lista de Consultas.
- [x] 01/01/2027 | **Ficha Completa também começa pelo básico.** O Comece por Aqui da gaveta aparece acima do Resumo na página (`#pfBasico`), com a mesma busca e o mesmo Salvar. Em Falta Consultar, a fonte restrita deixa de sumir: entra na própria categoria com o cadeado no lugar do círculo e **Pedir** no lugar do preço. Em Explorar por Assunto, ela ganha o mesmo botão. A regra visual é uma só: `.odLinhaPedir`, em `estudio-base.css`.
- [x] 01/01/2027 | **Certidões abre com todas as opções.** A linha da ficha pedia só a fonte mais barata, já marcada, e uma ficha sem endereço mostrava apenas a CNDT. Agora a gaveta lista as nacionais, tem o seletor de Estado, que traz as do estado e conserva o que já foi marcado, e abre sem nada marcado. Teste: `estudio-ficha-identidade.mjs`.
- [x] 01/01/2027 | **Ficha da Pessoa redesenhada.** A capa tem a mesma altura em toda ficha e traz um fato principal. Os nove assuntos mostram a resposta na própria lista (`leitura.menu`), e cada um abre com um quadro do que alerta, do que está bem e do que não foi consultado, com o círculo para marcar. Mais de cinco registros viram grupos com filtro (`estudio-ficha-partes.js`); a busca única da ficha é `estudio-ficha-busca.js`. Dado que diverge aceita a escolha da pessoa (`campos_escolhidos`, só entre os valores das fontes). A novidade se mede pela última visita e não conta anotação. Ficaram de fora: escolher a pessoa já no relatório, consultar vários vínculos de uma vez e levar a dívida para a calculadora, porque essas telas ainda não aceitam o dado. Teste: `tests/Browser/estudio-ficha-por-dentro.mjs`.
- [x] 31/12/2026 | **Ficha só com o CPF começa pelo básico.** Sem nome ou nascimento, a ficha na gaveta abre com **Comece por Aqui** (`estudio-ficha-identidade.js`). A busca de identidade preenche os campos e nada é gravado antes de **Salvar**; sem ela, oferece o cadastro do Quod pela gaveta de Consultas; sem nenhuma das duas, digitar vem primeiro. `GET` e `PATCH alvos/{pessoa}/identidade` só completam o que está vazio. O nascimento digitado passa a aparecer na ficha da conta (`IdentificacaoDaPessoa::SO_DA_FICHA`). Em Ficha Criada, o botão vira **Preencher Nome e Nascimento**. Teste: `estudio-ficha-identidade.mjs`.
- [x] 31/12/2026 | **Fonte restrita com o desenho das outras.** Em Falta Consultar, ela tem ícone, categoria e nome da fonte, com um cadeado pequeno e **Pedir** do tamanho do preço. A área de toque continua com 48 px.
- [x] 31/12/2026 | **Círculo de marcar longe do nome da fonte.** A coluna seguia fixa em 22 px com o círculo de 34 px. Agora a coluna usa o tamanho do círculo (`--marca`).
- [x] 31/12/2026 | **Saldo: valores prontos de R$ 200, R$ 500 e R$ 1.000** (eram 50, 100 e 200). Sem saldo, o rodapé do pedido mostra quanto falta e **Fazer um Depósito**: o Pix da primeira consulta foi apagado (`docs/produtos/payments.md`).
- [x] 31/12/2026 | **Checagem de Empresa agora se chama KYC e KYB** em todas as telas (Início, Relatórios, gaveta e lote), por decisão do Felipe. Só o nome mudou: rotas, chave `checagem`, preço e composição seguem iguais.
- [x] 31/12/2026 | **Consulta fechada se explica antes de pedir acesso.** No Início, Matrícula e Pesquisa Prévia sem o primeiro depósito mostram cadeado e abrem uma gaveta com o que entregam e **Fazer um Depósito**, no lugar de "indisponível". Checagem de Empresa e os Conhecer restritos abrem a mesma gaveta, com **Pedir Acesso** no rodapé; o ícone do WhatsApp saiu do cartão. Textos em `ofertas` (`estudio-navegacao.js`).
- [x] 30/12/2026 | **Saídas para a tela antiga.** Resolvem dentro do Estúdio: Certificado Digital (gaveta no Perfil, `minha-empresa/certificado` em JSON, a senha nunca volta), OAB e partes vigiadas (gavetas em `estudio-processos-fontes.js`, com `GET /app/oab/{id}` e `GET /app/vigilancia/{id}`), parar de renovar e de acompanhar no Monitoramento, extrato completo (`?linhas=`), documento do caso aberto só pelo nome (Quadro) e a consulta que falha ao abrir na gaveta (`#resultado/{id}`). Grupos do Monitoramento não vieram: nenhum foi criado. Ainda abrem a tela antiga: contratar ou trocar de plano e a revisão de consultas com campos extras no Catálogo. A lista vigiada está em `EstudioSemTelaAntigaTest`.
- [x] 31/12/2026 | **Máscara pelo tipo escolhido em Adicionar Alvo.** Tocar em CPF, CNPJ, Telefone ou Placa aplica a máscara a cada tecla (`mascarar`, em `estudio-alvo.js`) e mantém o teclado do tipo enquanto se digita. Apagar não refaz a máscara, e um nome digitado ali segue como nome. O CPF da ficha só com nome também ganhou máscara.
- [x] 31/12/2026 | **Teclado do iPhone com gaveta sobre página longa.** `estudio-navegacao.js` só devolvia a página curta ao lugar. Com uma gaveta aberta a página está travada, então agora volta para a posição de antes do teclado em qualquer altura. Falta conferir no aparelho.
- [x] 31/12/2026 | **Gaveta volta ao lugar ao fechar o teclado do iPhone.** `ajustarAltura` (`estudio-alvo-ui.js`) só encolhe a gaveta no campo do topo (`#alvoValor`, `#alvoTexto`). Nos campos do meio quem rola é o Safari; os dois juntos deixavam a gaveta presa pela metade.
- [x] 31/12/2026 | **Adicionar Alvo igual em todo lugar, e ficha sem CPF nas listas.** A gaveta aberta por `aoUsar` mostra os mesmos tipos e Colar Vários de Casos. Placa, imóvel, telefone e e-mail ficam guardados; só pessoa e empresa voltam escolhidas. `soPessoa` (matrícula) mantém CPF, CNPJ e nome, porque ali se identifica alguém já citado. `usarVarios` devolve a lista colada; o Colar Lista próprio de Consultas e Relatórios saiu. `consultas/fichas` e `lista?modo=seletor` trazem `sem_cpf`: selo Sem CPF e Informar CPF, que volta com a pessoa marcada (`abrirFichaNome({ aoConfirmar })`).
- [x] 31/12/2026 | **Pessoa nova nasce sempre em Adicionar Alvo.** Consultas, a gaveta de cada categoria, Relatórios Conhecer, Adicionar Parte (Processos) e "Informar CPF" na matrícula tinham campo próprio. Agora chamam `EstudioAlvos.abrir({ aoUsar, usar })`, e a pessoa volta escolhida, com o motivo já dado. Lugar novo que crie pessoa usa essa chamada. Fora dela: "Criar Ficha" com o número que já está na matrícula e o CPF do investigado no Quadro.
- [x] 31/12/2026 | **Teclado do iPhone nas páginas.** Onde só o `#content` rola, o Safari deixava a página deslocada ao fechar o teclado. `estudio-navegacao.js` devolve a página ao topo e marca `html.tecladoAberto`, que esconde a barra fixa da ficha. O teste simula a área visível; o teclado real só se confere no aparelho.
- [x] 31/12/2026 | **Bloco de busca diz que é busca.** "Preencher CPF e Nascimento" parecia um campo. Agora: **Não Sabe o CPF?**, "Achamos CPF e nascimento pelo nome." e o botão **Encontrar Dados**; pelo CPF, **Só Tem o CPF?**.
- [x] 31/12/2026 | **Módulo interno sempre com versão.** `partials/modulos-estudio.blade.php` publica um `importmap` com o `?v=` de cada `public/js/estudio*.js`, antes do primeiro módulo da página. Sem ele, o `import "./x.js"` ficava uma hora no cache, e após um deploy o navegador juntava arquivo novo com antigo: Pessoas mostrava "Não foi possível carregar as fichas". Página nova do Estúdio com `type="module"` inclui o partial.
- [x] 31/12/2026 | **Ficha só com o nome.** Pessoa sem CPF vira ficha com o selo **Sem CPF**, junto das outras em Pessoas, na gaveta (`estudio-ficha-nome.js`) e em `#nome/{id}`. A Identidade vem primeiro, com a busca paga por nome e os campos de CPF e Nascimento (opcional: separa homônimos na busca e entra na ficha com o CPF; o digitado ao criar já vem preenchido), e as categorias ficam travadas. A linha continua em `alvos` (tipo `nome`), porque `pessoas.documento` é obrigatório: `POST alvos/guardados/{id}/cpf` cria a ficha ou junta com a que já existe, no mesmo caso, grava `alvos.pessoa_id` e passa para o CPF o caso que nasceu do nome. Nome igual avisa antes, e **É Outra Pessoa** (`outra`) cria o homônimo. Em Outros Alvos ficam placa, telefone, e-mail e imóvel.
- [x] 31/12/2026 | **CNPJ em fonte pública não pede motivo**, na gaveta de Consultas e na Busca Nacional: vai de Escolher direto para Consultando. Continuam pedindo: qualquer CPF, fonte de `advocacia.fontes_sensiveis` e ato de cartório (`CatalogoFontesAvulsas::pedeMotivoDeEmpresa`, campo `motivo` do catálogo). O servidor recusa sozinho a Busca Nacional com CPF e a fonte sensível sem motivo.
- [x] 31/12/2026 | **Vínculo a um caso é opcional em Buscar e Adicionar Alvo.** Sem nenhum caso na conta, Conferir não fala de caso. Com casos, a caixa **Vincular esta pessoa a um caso existente** (o texto acompanha o tipo do alvo) começa desmarcada e, marcada, abre o seletor; com um caso só, ele já vem escolhido. **Sem Caso por Agora** e **Abrir um Caso Novo** saíram dessas duas origens: caso novo nasce em **Novo Caso**. Adicionar ao Caso segue igual. No campo de motivo, o contador de caracteres some quando o texto é o de um atalho e volta quando a pessoa edita.
- [x] 31/12/2026 | **Ficha na gaveta e motivo em etapa própria.** Adicionar Alvo passa por **Quem**, **Justificar** e **Conferir**: motivo lembrado pula Justificar, CNPJ e processo seguem em uma tela só. O pronto traz **Ver Ficha**, que abre a ficha na própria gaveta, com **Completar Ficha** e **Ficha Completa**. A consulta que sai dela termina em **Voltar à Ficha**, já com o resultado novo. No Acompanhamento, CPF novo passa por **Justificar** entre Adicionar e Escolher; o motivo lembrado vira uma linha com **Trocar**, que mantém ritmo, fontes e preço. Empresa segue em três etapas e **Mudar o Que Acompanhar** não mostra etapas.
- [x] 28/12/2026 | Etapa **Justificar** na gaveta de Consultas, entre Escolher e Consultando. Aparece só quando falta o motivo (ver **Justificar** em Motivo do Caso).
- [x] 28/12/2026 | Rodapé de Consultas: o contador soma a escolha e mostra um selo por cota usada (Consultas, Especiais, Crédito). No celular o botão fica em uma linha.
- [x] 27/12/2026 | Suporte no desenho aprovado: assunto em pílulas, Anexar Arquivo, conversa em balões com resposta no rodapé da gaveta e três situações na lista.
- [x] 27/12/2026 | Revisão do Suporte: a equipe vê conta, plano e nome de quem escreveu; anexo conferido também pela extensão; limites de envio separados por rota.
- [x] 27/12/2026 | Suporte mostra os atendimentos em aberto e resolvidos, com conversa e anexos privados. O contador do topo usa as respostas que aguardam a pessoa.

- [x] 27/12/2026 | Perfil no rodapé do Estúdio, com abas da conta, confirmações registradas, cota e aparelhos ativos. Sair dos Outros exige senha e usa o driver de sessão em banco.

## Início

- [x] 24/12/2026 | O Início do Estúdio cabe sem rolar de 1280x650 a 1440x900 (abaixo de 760 px de altura, duas linhas por lista). A faixa azul tem a busca de sempre (**Investigar** abre a gaveta de Adicionar) e **Voltar a** com até 3 casos abertos. Embaixo, 12 atalhos com o [selo de consumo](#gaveta-de-consultas): os 7 objetivos abrem a gaveta da família, **Pesquisa Prévia** e **Ver Matrícula** abrem as do cartório, **Checar Empresa** abre a de Relatórios (`#checagem`), **Acompanhar** abre a do Monitoramento (`#acompanhar`) e **Novo Caso** abre o fluxo de sempre. **Continuar de Onde Parou** traz os 3 casos mais recentes, com o estado. **O Que Mudou** traz as 3 últimas mudanças não vistas do Monitoramento, e cada uma abre a ficha dela (`#mudanca/{id}`). No celular: um caso e **Ver Casos**, 12 atalhos e 2 mudanças.
- [x] 24/12/2026 | Os atalhos com órgão mostram os logos oficiais (até 3) no lugar do ícone; Localizar, Acompanhar e Novo Caso ficam com o ícone. Enquanto se digita, o atalho que serve sobe com os logos na cor e o que não serve apaga com os logos em cinza, sem anel azul.
- [x] 24/12/2026 | Sem partículas na faixa (pedido do Felipe: "tava melhor sem esse efeito, deixa só a barra e os atalhos"): título e barra centrados; a busca que reconhece o tipo e acende os atalhos continua, e o motor de partículas fica só na gaveta de Adicionar.
- [x] 24/12/2026 | A Rede de Descobertas saiu do Início, com a rota `estudio/rede`, o serviço e os testes dela. Saíram também Registro de Imóveis, Consultas em Destaque e **Agora na Sua Rede**.

`GET /app/investigacao/estudio/inicio` (titular admin, `Cache-Control: private, no-store`) devolve `casos` e `voltar` pela leitura da lista de Casos, `mudancas` pelas regras do painel do Monitoramento (só as não vistas por quem olha), `atalhos`, o consumo da fonte que cada gaveta marca primeiro, e `logos`, por atalho, até 3 `{nome, logo, fundo}` das fontes que ele abre (`EstudioController::ORGAOS_DOS_ATALHOS`; a Checagem segue `ComposicaoKycEmpresa`). Só marca de `orgaos.por_fonte`: fonte de bureau não entra. Sem a Checagem liberada, `atalhos.checagem` traz o estado Restrita e o link Pedir Acesso.

Log 24/12/2026: o Novo Caso deixou a barra de cima do Início e virou um dos atalhos.

## Ficha da Pessoa

- **Log 31/12/2026.** A ficha inclui `dados.leitura` com os dados da conta já arquivados, os processos reunidos pelo número CNJ e as certidões com validade e PDF quando disponíveis.
- **Log 31/12/2026.** A ficha abre com uma capa que destaca o principal achado. No celular, a barra de baixo abre Categorias, completa a ficha ou a categoria aberta e leva às anotações. Contatos, mapa e vínculos podem ser conferidos na própria ficha, e cada fonte mantém seus valores de dívida separados.

- [x] 31/12/2026 | A Ficha leve abre no Resumo em tela larga e em categorias recolhidas no celular. O menu reúne as consultas faltantes. A busca mantém a vista anterior ao ser limpa, e a ficha preserva grupos e rolagem ao atualizar.
- **Log 31/12/2026.** `GET /app/investigacao/estudio/ficha/{id}` inclui `dados.cruzamentos` com confirmações e divergências dos resultados visíveis já lidos na conta. A consulta reversa contribui com o número consultado. Contatos e sócios em comum vêm da rede da ficha e abrem na gaveta.

- [x] 30/12/2026 | Crédito Completo na Ficha, no Quadro e nos PDFs. O resumo usa a última resposta de cada base da conta, soma cada dívida uma vez e exibe protestos à parte. Serasa e Quod de crédito aparecem apenas para admins. Completar abre a gaveta com as bases faltantes e o Próximo Passo usa o preço cotado.
- **Log 30/12/2026.** Comprovante e PDF da Ficha mostram as bases em texto, seguindo a regra comercial de marcas. O comprovante de consulta usa os dados daquele pedido e reaproveita respostas anteriores das bases que ficaram de fora.

- [x] 27/12/2026 | **Log.** A Ficha recebeu abas de vista, filtros com contagem, progresso, estimativa de cota, fontes indisponíveis recolhidas e barra de ações no celular.

## Pessoas

- [x] 30/12/2026 | **Log.** O ícone da pasta mantém a mesma orientação com a lista de casos aberta ou fechada.

- [x] 30/12/2026 | **Log.** A busca dispensa a frase de orientação. Cartões sem achados oferecem **Completar Ficha** quando não há consulta em andamento. A contagem de casos fica junto à ação do rodapé.

- [x] 28/12/2026 | **Log.** Investigadas, busca nas duas categorias, Só Ligadas e gaveta por partida. A Ficha abre com a [procedência](../../plataforma/design-system/README.md#pessoas). A lista com cartões e `GET ficha/{id}/ligados` compartilham as regras de `LigadosDaPessoa`.

- [x] 27/12/2026 | **Log.** Pessoas no Padrão do Sistema: um campo busca nas fichas e, com CPF ou CNPJ novo, oferece **Investigar** (sai Adicionar Alvo). **Sua Empresa** fica no topo (sem CNPJ do dono, vale o CPF dele) com Na Receita, Certidões, Processos e Acompanhando. Cartões de tamanho fixo com até três achados (alerta primeiro, logo do órgão), um selo e novidade do acompanhamento como selo, número no avatar do celular e filtro **Com Novidades** (`MonitoramentoEstudio::porDocumento`). Outros Alvos só para o que não tem dono.

## Piloto administrativo

- [x] 25/12/2026 | **Completar por categoria.** Cada categoria da ficha tem **Completar** no cabeçalho, que abre a gaveta com as fontes que faltam nela, inclusive as que Completar Ficha não cobre (Integridade, SIGEF, Marcas, CADIN e MTE). Resultado dos últimos 30 dias e consulta em andamento ficam fora. A pesquisa de matrículas vem desmarcada. CND Estadual e Municipal vêm marcadas só com a região de um endereço da ficha. Sem fonte disponível, o botão não aparece. No topo, os estados ficam abaixo do documento e as ações à direita, com o mesmo raio. O dado que falta (Situação do CPF, Óbito) tem contorno e lupa (`estudio-completar-ficha.mjs` e `estudio-gaveta-ficha.mjs`).
- [x] 23/12/2026 | **Completar Ficha.** O botão no topo da ficha abre o pacote de todas as famílias, já marcado com o que falta. O que foi consultado nos últimos 30 dias fica desmarcado, com a data, e pode ser atualizado. **Tudo que Falta**, **Só na Cota** e **Nenhum** marcam rápido. A pesquisa de matrículas fica à parte em **No Cartório**, desmarcada, uma UF por pedido. Um envio só, o acompanhamento do pacote e o Próximo Passo das matrículas quando o cartório responde ([gaveta](#gaveta-de-consultas)).
- [x] 23/12/2026 | **A gaveta abre na hora.** O clique numa categoria da ficha mostra a gaveta com o esqueleto da família e o rodapé de preço em barras. Ficha, catálogo, endereços e cadastro saem juntos, a lista chega com eles e o preço por último, sob brilho, com Consultar desabilitado até a cotação. As leituras ficam guardadas por pessoa por 2 minutos ([abertura](#abertura-do-acervo)).
- [x] 23/12/2026 | **PDF**, no menu da ficha, baixa a Ficha da Pessoa ou da Empresa gerada no servidor, com resumo, patrimônio, linha do tempo, fontes e os comprovantes anexados ([estrutura](../../plataforma/pdf.md#ficha-da-pessoa-e-da-empresa)). A impressão da própria tela saiu.
- [x] 22/12/2026 | O [Monitoramento](../consulta-cnpj/README.md#monitoramento-no-estúdio) mostra o limite, a previsão mensal e as mudanças da carteira. Cada aviso tem leitura por usuário.

- [x] 22/12/2026 | Após adicionar uma ficha, a gaveta pergunta **O que quer saber?**. Bens mostra **Participações Societárias**. Para imóveis de um único alvo, o CNPJ identifica a empresa e o CPF usa o campo Sexo apenas quando ficha e documento coincidem. Na ausência do campo, o título usa o primeiro nome disponível. Sem nome ou com vários alvos, usa **Imóveis Encontrados**.

- [x] 22/12/2026 | No Estúdio, cada item ocupa uma linha. Quando dois dados precisam ficar juntos, a vírgula separa as informações. A regra vale também para os exemplos, rótulos acessíveis e títulos das abas. Os documentos mascarados preservam a grafia de origem.

- [x] 22/12/2026 | Se a tabela de Emolumentos falhar, **Tentar novamente** recarrega os valores na própria gaveta. Ao trocar de página em **Escolher Ficha Existente**, a lista volta ao topo.

- [x] 22/12/2026 | Nova Investigação usa Começar. A busca aceita nome, CPF ou CNPJ e apresenta a ficha disponível na conta e os casos daquele documento.

- [x] 22/12/2026 | Anotações e Próxima Ação usam Registrar, com a situação em botões e o salvamento no pé.

- [x] 22/12/2026 | Itens do Quadro usa a gaveta menor, com busca e uma linha por resultado.

- [x] 22/12/2026 | Em **Documentos**, envio e arquivos de uma consulta abrem em **Ver um Item**. O download fica no pé quando há um arquivo aberto. No **Monitoramento**, a gaveta menor mostra os resultados por fonte e o histórico. Pausar ou retomar fica no pé, ao lado de **Mudar o Que Acompanhar**.

- [x] 22/12/2026 | Na ficha, **Nesta Ficha** usa o índice fixo quando há espaço. Em telas compactas, abre a lista de seções em **Ver um Item**. **Fontes do Nome** mostra nome, documento, origens e datas. **Registrar Tentativa** apresenta os três resultados e a anotação da ficha antes de confirmar.

- [x] 22/12/2026 | [Casos](#lista-de-casos) reúne as fontes consultadas, o último achado e a situação da pessoa raiz. O titular pode ver o que chegou desde a última abertura e concluir ou reabrir o caso pela lista.

- [x] 21/12/2026 | [Esqueletos do Estúdio](#abertura-do-acervo) em Pessoas, Ficha, Consultas, Processos, Emolumentos e nas seis páginas do menu, com prévia de arquivo em Documentos.

- [x] 21/12/2026 | Até 760 px o quadro vira uma coluna rolável. As pistas ficam junto aos contatos e as opções de consulta vêm no fim. A folha com alça ocupa metade da tela e mantém o quadro interativo. Acima de 760 px voltam a disposição salva e o zoom do quadro.

- [x] 21/12/2026 | **Falta Consultar** combina o histórico da ficha e o catálogo autorizado de Processos, Dívidas e Protestos, Certidões e Crédito e Renda. O atalho seleciona a opção de menor valor estimado para um alvo. A etapa Escolher mantém a cotação e a confirmação de sempre.

- [x] 21/12/2026 | No quadro, a gaveta reserva espaço ao lado dos cartões. A pessoa abre os assuntos, o catálogo e os comprovantes. Cada item mostra suas fontes e ações. O Caderno mantém notas, histórico e vínculos manuais. Confirmar ou descartar uma pista grava `layout.marcas` pela chave do contato compartilhado. As marcas de item continuam separadas pela chave da evidência.

- [x] 21/12/2026 | O quadro de `#caso/{id}` agrupa as evidências da pessoa aberta por assunto. Contatos repetidos contam uma vez, com a data mais recente primeiro. A posição de cada cartão é salva por pessoa e assunto em `layout.posicoes`.

- [x] 21/12/2026 | No quadro, **Consultas** usa a ficha do nó selecionado. O painel separa CPF e idade, usa a mesma capitalização dos selos da ficha e destaca os contatos em comum em âmbar.

- [x] 21/12/2026 | A [gaveta de Consultas](#gaveta-de-consultas) pode começar com uma ficha escolhida e reabrir o resultado de um lote salvo.

- [x] 21/12/2026 | A ficha traz iniciais para pessoas, prédio para empresas e botão de cópia ao lado do CPF ou CNPJ. **Nesta Ficha** destaca a seção em leitura e marca em verde os grupos com todas as consultas concluídas.

Em **Contatos**, `AcervoInvestigativo::perfil` expõe as partes reconhecidas por `EnderecoTexto::partes`. Cada endereço mostra os campos disponíveis ou o texto integral quando a separação falha. Para a gaveta, `somente_locais` continua a devolver apenas identificadores, tipo de informação, UF e data da ligação. A ficha classifica números completos como celular ou fixo quando o formato permite e identifica a fonte e a data de cada contato. O texto de cota usa o consumo e o limite que a ficha já recebeu.

O compartilhamento de um contato gera uma pista. A ficha só chama a outra pessoa de mãe ou pai se houver uma ligação de filiação informada, sem hipótese, da pessoa atual para ela. Nos demais casos, mostra apenas o nome.

- [x] 21/12/2026 | O Estúdio usa azul suave em avatares e seções e cinza nos detalhes. As cores seguem a [regra dos ícones](../../plataforma/design-system/README.md#identificação-de-fichas-no-estúdio).

- [x] 21/12/2026 | Onde Encontrar e Processos têm andamento e resultado próprios na [gaveta de Consultas](#gaveta-de-consultas).

- [x] 21/12/2026 | Os seis objetivos e os quatro destaques do Início usam a gaveta por família. A pesquisa de fichas usa a versão menor.

- [x] 21/12/2026 | A gaveta recebe quantidades por fonte, catálogo por tipo de pessoa e os contatos e processos do lote autorizado.

- [x] 21/12/2026 | A [gaveta de Consultas](#gaveta-de-consultas) reúne alvo, dados, motivo e valor cotado. Acompanha o lote com reconexão, permite voltar pela pílula e mostra o veredito de cada fonte.

- [x] 21/12/2026 — O histórico de Consultas localiza os resultados antigos da CENPROT-SP e do resumo nacional pelo nome. O catálogo oferece apenas protestos nacionais com datas.

Log 21/12/2026 — A busca preserva a conta, o nome e os links originais. A entrada direta no histórico e a navegação pela vitrine foram conferidas em celular e desktop, nos temas claro e escuro.

- [x] 20/12/2026 — Em **Nesta ficha**, **Cadastro da Empresa** usa o prédio e **Identidade e Dados Pessoais** usa a silhueta.

Log 20/12/2026 — O índice lateral e o menu do celular seguem o tipo do cabeçalho da ficha, mesmo quando o documento e o nó inicial da rede indicam tipos diferentes.

- [x] 20/12/2026 — Pessoas, Consultas, resumo, ficha e quadro seguem a [identificação de fichas do Estúdio](../../plataforma/design-system/README.md#identificação-de-fichas-no-estúdio). Nas miniaturas, a silhueta identifica uma pessoa e o prédio identifica uma empresa.

Log 20/12/2026 — A ficha lateral mantém o tipo ao carregar o nome. A seleção de várias fichas em Consultas usa o ícone de grupo. Placas, telefones e outros itens do quadro mantêm os marcadores próprios.

- [x] 20/12/2026 — [Abertura do acervo](#abertura-do-acervo) com busca em todos os casos, leitura do resumo sem grafo e módulos de quadro e perfil sob demanda. Apenas o administrador titular com acesso a Consultas pode usar as rotas.

- [x] 20/12/2026 — **Pessoas** e o seletor mostram as fichas salvas durante a sincronização. Com o acervo vazio, o primeiro lote pode aparecer antes de terminar a importação. Falhas preservam a lista e oferecem nova tentativa. O catálogo carrega ao abrir Consultas. Os exemplos ficam para a primeira prévia.

  `GET estudio/lista` aceita `modo=lista` (40 fichas), `seletor` (5 fichas) e `casos` (20 por página com `page`, até 100 na leitura anterior sem página). Sem modo, mantém a resposta conjunta. `POST estudio/sincronizar` informa `apos`, `mais` e `alterado`. Processa um bloco de até 100 resultados na abertura e até cinco blocos por continuação. O cache por conta guarda por 24 h a assinatura das versões de cada bloco no PostgreSQL. Mudanças em resultados antigos, participantes e clientes invalidam a assinatura. A gravação em lote preserva os nomes preenchidos e a identidade de cada origem.

- [x] 20/12/2026 — Início, Casos, Pessoas, Consultas, resumo, ficha e quadro seguem o [padrão de nomes e documentos](../../plataforma/design-system/README.md#nomes-e-documentos-no-estúdio). As listas dão espaço ao CPF e ao CNPJ no celular.

Log 20/12/2026 — **Nome ou Razão Social**, **Pessoa Física** e **Tipo de Documento** usam a mesma grafia nas listas e nos diálogos. A pesquisa e o cadastro conservam o valor digitado.

- [x] 21/12/2026 | No celular, **Adicionar Alvo** acompanha a área visível quando o teclado abre. Os campos de CPF e nome ficam lado a lado em modo horizontal. Só o corpo da gaveta rola. O filtro de Pessoas usa o seletor nativo com texto de 16 px. Em Casos os filtros rolam na horizontal. Ao girar o celular, a dica de busca se adapta à largura e conserva o texto digitado e o filtro escolhido.

Log 20/12/2026 — Validados em Chromium, WebKit e Firefox a busca do Início e o filtro **Pessoas físicas** em 320 px, o retorno à lista e a rotação. A simulação do teclado alterou a altura e o deslocamento de `visualViewport` e conferiu o campo em foco, as duas ações e o reenvio após erro.

- [x] 20/12/2026 — O catálogo, as consultas diretas, a ficha, as sugestões e o painel de Investigação compartilham o selo de [consumo da conta](../../plataforma/camada-consultas/cota-diaria.md#consumo-nas-telas). Os botões compactos mantêm o detalhe no nome acessível. Na revisão do Raio-X, alterar as fontes pede uma nova cotação antes de habilitar a confirmação.

Log 20/12/2026 — O seletor de fontes do quadro mostra as disponíveis primeiro em cada categoria. Os atalhos fixos da ficha mantêm sua posição e a revisão do Raio-X indica os excedentes da seleção.

- [x] 21/12/2026 | Em **Início › Pessoas**, **Adicionar Alvo** abre o tipo Pessoa. A lista vazia oferece a mesma ação e aproveita o documento da busca. O nome é opcional no CPF. No CNPJ, o cadastro busca a razão social na Receita. A ficha pode ser salva sem caso e sem pedir uma consulta paga. O link **Pessoas** no cabeçalho da ficha retorna à lista com os filtros preservados.

Log 20/12/2026 — `POST /app/investigacao/estudio/pessoas` registra a origem **Cadastro manual** na conta titular e devolve 201. Um documento repetido na conta abre a ficha existente com 200 e preserva nome, anotações e origens. Validação comum ao novo caso, inclusive para CNPJ alfanumérico.

- [x] 22/12/2026 | O [menu do Estúdio](../../plataforma/sidebar.md#navegação-do-estúdio) resume as unidades livres e o saldo do titular. **Ver por Tipo** abre as cotas por período. O anel e o resumo sinalizam os tipos com até 20% disponíveis.

- [x] 20/12/2026 — O rodapé compartilhado entre o Estúdio, Processos e os painéis separa **Meu perfil** à esquerda de **Sair** à direita.

- [x] 20/12/2026 — Início e Casos oferecem **Novo caso** no topo. O resumo volta para Casos e abre o quadro. O quadro volta ao resumo, a ficha dá acesso a Consultar e às demais ações. Em Consultas, **Histórico** abre os resultados salvos e o caminho de volta mantém a seleção e a rolagem do catálogo.

Log 20/12/2026 — Chromium em 320, 390, 820 e 1.440 px nos dois temas. Conferidos foco do novo caso, retorno do histórico sem recriar o pedido e navegação entre resumo, quadro e ficha.

- [x] 20/12/2026 — Em **Consultas**, o selo mostra o uso da conta, o limite e o período. O preço do excedente, os emolumentos ou o consumo de várias unidades por alvo acompanham o selo quando aplicáveis. A **Prévia** e o nome acessível da ação mantêm a descrição completa.

- [x] 20/12/2026 — **Todas** abre com as fontes disponíveis, primeiro os destaques e depois as demais em ordem alfabética. Seguem as fontes sob orçamento, em manutenção ou em breve. As indisponíveis ficam por último, inclusive em **Destaques**, buscas e filtros.

Log 20/12/2026 — A partir de 921 px, a lista de consultas rola independentemente das fichas. Busca, filtros e revisão permanecem visíveis. No celular a página rola com a barra de pedido fixa. Testadas a rolagem até a última fonte e a preservação da posição ao marcar fonte e ficha.

- [x] 20/12/2026 — Em `#perfil/{id}`, a ficha começa pela identificação e reúne **Mais ações** no próprio cartão. **Pessoas** continua no menu lateral. **Ficha anterior** aparece ao seguir um vínculo entre perfis.

- [x] 20/12/2026 — Acervo, catálogo, ficha e quadro usam o mesmo cabeçalho externo ao conteúdo dinâmico.

Log 20/12/2026 — O catálogo acompanha o tema da página pelo elemento raiz no Shadow DOM.

- [x] 20/12/2026 — Em Consultas, a lista de fichas recentes usa a altura livre do painel no desktop. A rolagem interna preserva os atalhos, o total e a revisão. A escolha pelo buscador ou pela lista completa traz a seleção para o topo.

Log 20/12/2026 — Chromium com 12 fichas de teste exibiu 4, 5, 6 e 8 linhas nas alturas de 720, 768, 900 e 1.080 px. A altura útil varia com o conteúdo. Seleção preservada ao redimensionar.

- [x] 20/12/2026 — As telas gerais do Estúdio usam largura máxima de 1.400 px. Consultas mantém a busca e o acesso à lista completa.

Log 20/12/2026 — Quatro fichas, total e revisão visíveis em 1.280 × 720. A rede continua usando a área disponível.

- [x] 20/12/2026 — Na lista de Casos, nomes longos ficam em até duas linhas com reticências conforme a largura disponível. A busca, o leitor de tela e a dica ao passar o mouse preservam o nome completo.

- [x] 20/12/2026 — Títulos e margens do Estúdio usam as variáveis de `estudio.css`. Casos e Pessoas dispensam as instruções fixas.

Log de 20/12/2026 — Em notebook e desktop, margens fluidas compartilhadas. A partir de 921 px o catálogo e a seleção de fichas terminam juntos. Busca, filtros e listas extensas mantêm rolagem.

- [x] 22/12/2026 | Cada linha da [lista de Casos](#lista-de-casos) oferece um próximo passo e um menu com acesso ao quadro, à ficha disponível e à conclusão ou reabertura do caso.

- [x] 20/12/2026 — [Navegação compartilhada](../../plataforma/sidebar.md#navegação-do-estúdio) e salto de página em Pessoas, seleção de fichas e histórico. A lista usa 40 pessoas e o seletor usa 5 por página.

Log 20/12/2026 — Testados o seletor no painel e na lista e a troca de tema nos dois tamanhos de dispositivo.

- [x] 20/12/2026 — Em Casos, o nome do alvo e **Abrir Caso** levam ao resumo. **Abrir quadro** abre a rede do Estúdio inclusive por nome, razão social, CPF parcial, placa, telefone ou e-mail. **Abrir ficha** aparece quando a conta já tem a ficha do documento do alvo. A identificação de um alvo provisório continua disponível por link explícito no painel da rede.

- [x] 20/12/2026 — [Documentos](../arquivos/README.md#documentos-no-estúdio) mantém as versões de um serviço sob o mesmo título e identifica cada arquivo pela marca da fonte.

Log de 20/12/2026 — Verificação do painel do TJMS/e-SAJ com dados sintéticos, sem chamada ao tribunal.

- [x] 20/12/2026 — [Documentos](../arquivos/README.md#documentos-no-estúdio) usa a mesma identificação institucional das fontes do Estúdio e separa os dados do titular dos metadados do arquivo.

Log de 20/12/2026 — Marca resolvida uma vez por fonte da página atual, sem consultar provedores.

- [x] 20/12/2026 — [Documentos](../arquivos/README.md#documentos-no-estúdio) reúne os comprovantes por consulta. Os painéis laterais de Documentos e Monitoramento fecham ao tocar no fundo. Na rede, um clique fora da ficha fecha o painel e selecionar outro nó troca a ficha.

Log de 20/12/2026 — Revisão em Chromium com dados fictícios, em desktop e celular, nos dois temas.

- [x] 20/12/2026 — [Monitoramento](../consulta-cnpj/README.md#monitoramento-no-estúdio) permite limpar busca e situação de uma vez. A estimativa mensal fica na carteira e no detalhe.

Log de 20/12/2026 | Contagem de resultados e cabeçalho fixo no painel do Monitoramento.

- [x] 20/12/2026 — [Documentos](../arquivos/README.md#documentos-no-estúdio) organiza a lista em colunas no desktop e mantém o download junto ao nome no celular.

Log de 20/12/2026 — Filtros, detalhes e envio revisados em claro e escuro com dados de teste.
- [x] 20/12/2026 — Na ficha de PF, o selo ao lado do nome abre as fontes, datas e links dos resultados arquivados que coincidem com o cabeçalho. Uma fonte recebe selo neutro, duas ou mais fontes distintas recebem o verde. Sem evidência não há selo. Dados pessoais mostra apenas nomes divergentes, com a origem de cada um.

- [x] 20/12/2026 — Parentes exibe o grau de parentesco e a origem uma vez por vínculo, preservando Indício e o acesso às evidências. Quando já há parentes e consulta concluída, Contatos e parentes abre o resultado e a opção de reconsulta com preço. A negativa nacional confirmada aparece como Sem protestos em verde.

- [x] 20/12/2026 — As marcas da ficha ocupam uma moldura de 40 × 32 px à esquerda do conteúdo, com 8 px de distância e proporção preservada. Contatos e Origens agrupam as marcas distintas em uma coluna. Os links de Dados pessoais mostram a marca ao lado do nome da fonte quando disponível.

- [x] 20/12/2026 — O selo ✓ 2 fontes indica quantas fontes distintas retornaram o mesmo valor em dados pessoais, contatos e vínculos com procedência identificada. Repetir uma consulta na mesma fonte não aumenta o total. A ficha agrupa contatos iguais e preserva endereços com complementos diferentes.

- [x] 20/12/2026 — Dados pessoais da PF agrupa por campo e valor os resultados já arquivados pela conta. Usa a última resposta concluída de cada fonte compatível com o CPF, com data da consulta e link para o lote. Combina Receita, fonte privada, nome e nascimento da Quod e estimativas de profissão e fonte de renda da Sollos. A situação do CPF permanece exclusiva da Receita. Campos que só existem no quadro ficam identificados como tais, sem atribuir data ou provedor. Valores divergentes ficam visíveis para revisão. A ficha oculta a idade quando há divergência no nascimento.
- [x] 20/12/2026 — O atalho Complementar dados pessoais sugere fontes conforme os campos ausentes e mostra os resultados anteriores, a disponibilidade e o preço, sem execução automática. A ação da Quod fica na própria linha de Endereços ou Sede, mesmo sem contatos registrados. Os atalhos complementares não somam ao progresso.
- [x] 20/12/2026 — Processos no menu do Estúdio abre a [carteira processual](../monitoramento-processos/README.md#estúdio-de-processos). Links de processo na ficha e no quadro abrem a trilha por ID em `/app/processos/studio#trilha/{id}`.

- [x] 21/12/2026 | **Consultar** no cabeçalho de Quadro, Origens e Anotações abre os seis objetivos com a pessoa escolhida. **Catálogo Completo** conserva a lista pesquisável. Cada fonte da lista, das ofertas e de **Explorar por Assunto** abre a seleção na gaveta.

- [x] 20/12/2026 — A situação do CPF ou CNPJ e o óbito (só PF) abrem atalhos com ícones. A ficha usa os resultados anteriores e o catálogo selecionável da conta. O preço aparece antes da revisão. Uma tentativa em andamento ou fonte fora da vitrine mantém a ação desabilitada. A indicação de ano de óbito na Receita é identificada separadamente da busca do registro.
- [x] 20/12/2026 — Explorar por assunto reúne fontes disponíveis sem histórico e fora dos atalhos fixos. A busca filtra grupos, fontes e órgãos. Cada grupo mostra cinco itens antes da expansão e tem contagem própria, fora do progresso da ficha. As exclusões da ficha continuam acessíveis pelo catálogo completo conforme disponibilidade.

- [x] 20/12/2026 — A ficha e o painel do Estúdio usam o selo de Consultas. `ResultadoDetalhePresenter::blocos(..., somenteClassificacao: true)` e `EstadoFonteConsulta::resultado` fornecem o texto, o estado e a cor do ponto do histórico. A apresentação preserva o estado de execução e a contagem. Consulta, reconsulta e indisponibilidade usam 40 px de altura no desktop e 44 px até 820 px.

- [x] 20/12/2026 — Situação do CPF precede Dados pessoais. Ficha e painel combinam a identidade com os dados do quadro, preservam divergências, omitem “SEM DESCRIÇÃO.” e mostram a filiação em Parentes quando já existe o vínculo direto com o mesmo nome. O botão Indisponível mantém o formato da consulta com ícone de bloqueio e sem ação.

- [x] 20/12/2026 — Documentos e Monitoramento usam as rotas de arquivos e da carteira com `?estudio=1`, a mesma checagem de titular administrador e respostas privadas. Sem o parâmetro, as telas existentes continuam disponíveis. O envio, a visualização e a exclusão de arquivos continuam nos controles originais. O Monitoramento usa as rotas de limite, pausa e retomada da carteira.

- [x] 20/12/2026 — A ficha mantém os presets por documento, mesmo sem oferta no catálogo. Apenas `cadastro_pf` informa a situação do CPF. Empresas usa `participacao_societaria` (base nacional da Receita). As fontes retiradas dos atalhos continuam no catálogo completo conforme a disponibilidade da conta e os resultados anteriores seguem no histórico.

  O índice conta fontes com ao menos um resultado `Consultado` (inclusive negativo) sobre fontes previstas. Repetições, erros, tentativas em andamento, vínculos e consultas avulsas fora dos presets não aumentam o contador. Um retorno anterior continua acessível mesmo após falha ou pausa. Ao reabrir a ficha, o catálogo da conta determina preço e ação. A ausência da fonte mostra “Indisponível”. Falha na leitura do catálogo tem aviso próprio.

  | Seção | Presets fixos |
  |---|---|
  | Onde encontrar | `cadastro_quod` |
  | Identidade ou cadastro | `cadastro_pf` (PF) ou `cadastro` (PJ) |
  | Família e relacionamentos | `investigativa_cpf` (PF) |
  | Empresas e vínculos societários | `participacao_societaria` |
  | Patrimônio e ativos | `sigef_parcelas`, `inpi_marcas_titular`, `pesquisa_previa_bens` |
  | Perfil econômico | `renda_presumida` (PF) |
  | Dívidas e restrições | `pgfn_devedores`, `cadin_nacional`, `protestos`, `credito_score_pf` ou `credito_score_pj` |
  | Regularidade fiscal e trabalhista | `cnd_federal`, `cndt`, `mte_certidao_debitos`, `cnd_estadual`, `cnd_municipal` |
  | Processos judiciais | `tjsp_eproc_distribuicao_primeiro_grau` |
  | Integridade e sanções | `improbidade`, `ceis`, `cnep`, `tcu_contas_irregulares` |
  | Outras consultas | Histórico adicional, sem presets |

- [x] 20/12/2026 — O cabeçalho mostra apenas fontes cuja última tentativa está concluída e classificada como irregular. PGFN e CADIN têm prioridade de exibição. Até três selos abrem o detalhe da consulta e os demais aparecem ao expandir a lista. O progresso considera 22 fontes para PF e 20 para PJ. Os filtros judiciais por finalidade marcam as fontes correspondentes em Processos. As sugestões de CND por endereço abrem Certidões com a UF e, se houver, o município da linha. Esses atalhos não somam novas fontes ao total. As sugestões dependem da cobertura e do catálogo da conta.


- [x] 20/12/2026 — Documentos completos da conta aparecem com pontuação na ficha, catálogo, revisão, histórico e nós do canvas. Na ficha, tocar no documento copia o valor sem pontuação. Documentos parciais na origem continuam parciais, sem inferir dígitos.

- [x] 20/12/2026 — [Consultas e histórico](#abertura-de-consultas-e-histórico) carregam só os dados visíveis na entrada. A pesquisa, os atalhos, os exemplos e o detalhe pedem os complementos quando usados.
- [x] 20/12/2026 — `#consultas/historico` preserva a seleção do catálogo. O histórico usa `POST estudio/consultas/historico` (somente leitura, busca fora da URL), com 25 resultados por página antes do filtro final de fontes. Respeita conta, retenção de lotes visíveis e catálogo. Mostra as execuções concluídas por data de Brasília e alvo, inclusive repetições, com três fontes expostas e as demais expansíveis. Busca por nome, CPF/CNPJ ou fonte, filtros de período e comprovantes. Pedidos pendentes e demais estados continuam no histórico geral.

- [x] 25/12/2026 — No histórico de Consultas, tocar no cartão abre o resultado da primeira fonte. Ficha, Pedido, Comprovante, as outras fontes e a expansão mantêm suas ações.

- [x] 20/12/2026 — A seleção de fontes atualiza os botões alterados, avisos e totais sem recriar o catálogo ou os filtros.
- [x] 20/12/2026 — No celular, Consultas mantém o acesso à lista de pessoas e empresas durante a rolagem e prioriza as fichas escolhidas ao reabrir. A prévia fictícia fica recolhida após os requisitos, com seções por registro quando necessário.

- [x] 20/12/2026 — Em Pessoas, nomes e origens longos usam reticências e a pasta acompanha a contagem na mesma linha.
- [x] 20/12/2026 — Em Pessoas, cada ficha mostra nome e CPF ou razão social e CNPJ, inclusive quando descoberta por telefone ou placa. Casos e Casos recentes destacam a placa ou o telefone de origem mesmo depois da identificação. Nas buscas por nome, o documento aparece abaixo do nome ou como CPF/CNPJ a identificar. A tarefa fica em outra linha.
- [x] 20/12/2026: Em `#consultas`, catálogo e seleção de fichas lado a lado, com barra de pedido no celular. O painel Prévia contém apenas exemplos identificados. A seleção lê `GET estudio/consultas/fichas` em páginas de 30 documentos das fichas (`pessoas`) da conta, sem a empresa própria, a de consulta ou cadastro mais recente primeiro, e mostra as fontes dos últimos 100 resultados visíveis da página, sem enviar o conteúdo bruto ao navegador. Histórico completo, resultados e comprovantes abrem as telas do produto. Combinações e seleção em lote usam a carteira existente. A gaveta encaminha pedidos que precisam do formulário completo para Consultas.

- [x] 20/12/2026 — Consultas em `#consultas` para o administrador titular. O catálogo de `GET estudio/consultas` lê disponibilidade e preços da conta. Matrícula, placa e telefone levam à cotação e confirmação pelos endpoints de [consulta por alvo](../consulta-cnpj/fluxo-por-alvo.md). Nome usa a oferta e a descoberta com preço confirmado e identificador de repetição. Os demais itens da carteira usam o motor de Fontes. Os municípios e cartórios dependem do serviço da ONR. O Estúdio usa máscaras de documento nas buscas e no novo caso, valida o formato das entradas diretas e mantém o texto livre das notas.

- [x] 19/12/2026 — Cabeçalho sem as abas duplicadas de Início, Casos e Pessoas. A navegação fica na barra lateral.

- [x] 19/12/2026 — Início, Casos e Pessoas acessíveis pela sidebar da plataforma e pela barra lateral do Estúdio.

- [x] 19/12/2026 — Casos de outros tipos abrem por **Casos → Abrir caso**. A sidebar do Estúdio não oferece uma segunda página de busca.

- [x] 19/12/2026 — Menu lateral compartilhado em Início, Casos, Pessoas e resumo. No celular, o botão de menu abre a navegação e as listas usam filtro compacto e cartões com ações diretas.

- [x] 19/12/2026 — Perfil e quadro usam o mesmo menu lateral e os mesmos indicadores de CPF, CNPJ e óbito. Origens mostra as marcas disponíveis e mantém peso normal nos dados. Preços de consulta ficam em uma linha.

- [x] 19/12/2026 — Início, Casos e Pessoas no Estúdio. **Abrir Caso** leva ao quadro em `#caso/{id}` e **Ver Ficha** ao perfil. O caso guarda próxima ação, situação e notas no painel. Adicionar uma ficha ao caderno não cria vínculo probatório. Os atalhos de cartório usam os valores de referência locais por UF e município.
- [x] 19/12/2026 — A ficha de `#perfil/{id}` usa o cabeçalho do estudo v4 e quatro abas. Ficha reúne resultados, consultas habilitadas por categoria, índice e Caderno. Quadro mostra os vínculos disponíveis e abre o quadro completo. Origens identifica dados, consultas e casos. Anotações reúne tentativas e notas privadas. O menu superior mantém acesso às consultas, impressão e acompanhamento.

- [x] 19/12/2026 — Perfil do titular administrador com índice, busca inclusive nos itens recolhidos, filtros Tudo, Resultados e Consultar, preços de vitrine e volta à ficha de origem. Em **Registrar**, a tentativa pode confirmar ou descartar o contato ou registrar ausência de resposta. O perfil guarda as últimas 50 alterações de contato com horário do servidor, inclusive tentativas repetidas. Desfazer restaura a última marca. As notas e o histórico ficam na conta em `pessoas.perfil`, separados das marcações do quadro. A cobrança continua na revisão da consulta.

- [x] 19/12/2026 — Início com seis atalhos para localização, patrimônio, dívidas, vínculos, processos e certidões. O painel lateral pede uma ficha e mostra os registros disponíveis antes de encaminhar à revisão de uma consulta.

- [x] 19/12/2026 — Ficha responsiva com atalhos de seção, datas de 16 px e ações alinhadas para copiar, confirmar ou descartar contatos.

- [x] 19/12/2026 — Perfil completo em Pessoas e no cabeçalho da ficha lateral. Acesso por `/app/investigacao/estudio#perfil/{id}` com o ID da pessoa na conta.

- [x] 19/12/2026 — Consultas, Análise e Origens com marcas institucionais, filtros e navegação até as evidências.

- [x] 19/12/2026 — Integrar navegação, Pessoas, quadro e ficha em `/app/investigacao/estudio` para o administrador titular com permissão de consultas.
- [x] 19/12/2026 — [Delta de banco](../../plataforma/schema.md) aplicado e piloto publicado no PR #567. Renderização e listagem verificadas no Laravel com contexto administrativo.
- [x] 19/12/2026 — Redesenhar o início do piloto e a ficha para grandes listas. Cobertura em `tests/Browser/estudio.mjs`.
- [ ] Antes da expansão, reconciliar o [legado](../../plataforma/identidade/pessoas.md).

### Lista de Casos

`GET estudio/lista?modo=casos&page=1` pesquisa os casos da conta. `ListaCasosEstudio` lê em lote as raízes com ficha e usa o mesmo recorte de `HistoricoPorIdentificador` e a mesma projeção de `FichaPessoa::previasConsulta` das listas de Consultas. Uma falha de reconsulta preserva a resposta concluída anterior. A lista recebe por fonte a chave, o indicador de achado, o resumo e a data. `ultimo_achado` também traz a `chave` da fonte, para o cliente achar a família por `familiaDaFonte` sem repetir o mapa no PHP. `pessoas` conta as fichas do caso em `investigacao_pessoa`, só da própria conta, num subselect da mesma leitura da página (sem consulta por caso). Casos antigos sem a raiz no pivô contam uma pessoa a menos. `AchadoEstudio` escolhe uma linha do resultado para exibição, inclusive o endereço com a data mais recente disponível. Uma certidão negativa emitida é um documento encontrado. Placas, telefones e nomes sem ficha ficam sem resultados atribuídos.

A situação obedece à ordem abaixo. As contagens incluem toda a busca, antes do filtro de situação e do recorte de 20 casos por página.

0. **Arquivado** quando `layout.arquivado` existe. O arquivado só entra no filtro **Arquivados** e não conta em nenhum outro filtro, nem em Resultado Novo ou Parado.
1. **Concluído** quando `layout.situacao` vale `concluido`.
2. **Consultando** durante um lote aberto da raiz. A resposta indica quantas fontes terminaram e quais faltam.
3. **Resultado Novo** quando há resultado da raiz posterior ao visto de quem lê (`layout.visto.{ator}`, com o `visto_em` antigo como reserva) ou já existe resultado em um caso que essa pessoa nunca abriu.
4. **Parado** após sete dias sem resultado ou edição do caso. O corte fica em `ListaCasosEstudio::DIAS_PARADO`.
5. **Em Andamento** nos demais casos.

`ordem=acao` prioriza novidades recentes, depois parados mais antigos, consultas em curso, casos em andamento e concluídos. `ordem=recentes` considera a maior data entre o último resultado e `investigacoes.updated_at`. O ID desempata.

Abrir o caso (`POST estudio/caso/{id}`) grava `investigacao_painel.layout.visto.{ator}` em UTC e cria o painel se necessário, sem apagar o visto dos outros membros; o `visto_em` antigo não é mais escrito e vale só para quem ainda não tem visto próprio. `GET estudio/caso/{id}` devolve só o nome: Adicionar Alvo o lê sem apagar o Resultado Novo. A leitura preserva a revisão e a data de edição do caso. Só o servidor escreve o marcador. `PUT estudio/caso/{id}` preserva `visto`, `visto_em`, `arquivado` e `responsavel` mesmo ao salvar o quadro inteiro. A resposta 409 indica que outra aba editou o caso.

**Segunda entrega (24/12/2026):**

- **Busca pelo que foi achado.** Com `q`, a lista mantém quem casa pelo nome, documento, placa ou telefone do caso (`casou`) e procura o resto nos resultados, na mesma leitura das prévias (`ListaCasosEstudio::buscaNosAchados`, uma coluna `busca` na mesma query): endereço (`logradouro` com número e cidade, `endereco`, `enderecos`, `contato` do tipo endereço), empresa (`razao_social`, `nome_fantasia`), CNPJ (`cnpj`, `cpf_cnpj` com 14 dígitos), placa, número de processo e matrícula. Texto procura endereço e empresa; número procura CNPJ, processo e matrícula; placa Mercosul ou antiga procura placa. O caso que entrou pelo achado mostra **Achado na Busca** no lugar do Último Achado (`achado_busca`, formatado por `AchadoEstudio::daBusca`). Medição de 24/12 na conta com mais casos (74 casos, 60 com ficha, 286 resultados), transação só de leitura: 204 ms sem busca, 303 ms com texto, 352 ms com CNPJ e 323 ms com placa, mediana de três rodadas.
- **Responsável.** `PATCH estudio/caso/{id}` com `responsavel` grava `layout.responsavel` (`id`, `por`, `em`). Sem marca, ou com quem saiu da conta, vale o titular. Só aparece com outro membro na conta: a linha mostra Responsável sob os quadradinhos, o filtro **Meus Casos** ganha contagem (`contagens.meus`) e o Resumo ganha **Definir Responsável** no menu Mais Ações.
- **Arquivar.** `PATCH estudio/caso/{id}` com `arquivado` grava ou remove `layout.arquivado` (`em`, `por`). Nada é apagado, a consulta em curso continua, o caso abre pelo link e sai de Casos Recentes. **Arquivar Caso** e **Desarquivar Caso** ficam no menu Mais Ações do Resumo, com aviso e Desfazer. No filtro Arquivados, a própria linha tem **Desarquivar**. A linha de Casos continua sem menu (#787).
- **Aviso de caso repetido.** `POST estudio/alvos/previa` devolve `caso_aberto` (o caso mais recente do mesmo documento, placa ou telefone, fora os arquivados, com o último achado). Ao abrir caso, a gaveta mostra o aviso âmbar com **Abrir Caso** e **Criar Mesmo Assim**. Criar Mesmo Assim manda `repetido` a `POST estudio/novo`, que então cria outro caso em vez de reabrir. Arquivado não conta nem para o aviso nem para reabrir.

As marcas `arquivado` e `responsavel` ficam fora da revisão do quadro, como `visto_em`: `PUT estudio/caso/{id}` as preserva, o cliente não pode enviá-las e `POST estudio/caso/{id}` não as devolve no layout.

`estudio-casos.js` apresenta uma tabela a partir de 761 px (colunas Caso, O Que Já Sabemos, Último Achado, Situação e Abrir) e um cartão por caso em telas menores. **Regra do clique (24/12/2026):** um clique em qualquer ponto da linha abre o Quadro (`#caso/{id}`), por um único `main.onclick` que ignora links, botões, campos, texto selecionado, Ctrl/Cmd/Shift e o botão do meio. A pessoa (avatar e nome num só link) abre a Ficha (`#perfil/{ficha_id}`, com o caso no `history.state`). No fim da linha fica o botão **⋯** (`aria-expanded`), que abre na própria linha a prévia (Próxima Ação e as três últimas respostas, só com o que a lista trouxe) e os botões **Abrir Resumo**, **Ver Ficha** e **Ver Quadro**. Sem ficha (placa, telefone, nome a identificar), a pessoa não é link e Ver Ficha fica apagado (`aria-disabled`, "Ainda sem ficha"). No teclado, as setas andam pelas linhas, Enter abre o Quadro, F a Ficha e R o Resumo. Pessoa física com nome mostra as iniciais (`iniciais` de `estudio-alvo-ui.js`, exposta em `window.EstudioAlvos`); um ponto azul marca Resultado Novo. Com mais de uma pessoa, o selo "+N Pessoas" abre o Quadro. Os seis quadradinhos usam `familiaDaFonte` em `estudio-familias.js` e abrem o Quadro na família (`#caso/{id}/{familia}`), inclusive Não Consultado; sem ficha não são links. O Último Achado leva o ícone da família da fonte. Na Situação, a linha de baixo diz "Falta consultar {título da família}" (a primeira sem consulta, na ordem dos quadradinhos) quando o caso tem ficha e não está Consultando, Resultado Novo nem Concluído, e "Tudo consultado" quando nada falta. No celular o toque no cartão abre o Quadro, a pessoa abre a Ficha, os quadradinhos só informam e o ⋯ fica no alto do cartão. Saíram da lista: o menu de ações (Marcar como Concluído e Reabrir ficam só no Resumo), o botão de próximo passo, o custo e a leitura do catálogo, e a consulta pela gaveta a partir da lista.

A pílula de lotes atualiza o andamento na própria linha. **Mostrar** busca a lista de novo após a conclusão, mantendo filtro e página. `/` seleciona a busca, as setas percorrem os casos e focam a linha, Enter abre o Quadro, `F` abre a Ficha da linha em foco (sem ficha, nada) e `N` inicia um caso. Nenhum atalho age dentro de um campo ou com uma gaveta aberta. O primeiro caso usa **Adicionar Alvo** e os seis objetivos do Início. Um filtro vazio oferece **Limpar Filtros**. A prévia reserva 20 linhas ou a quantidade da última resposta. O Início lê os casos por `GET estudio/inicio` (até três, pela atividade mais recente, sem arquivados) e mostra o avatar do tipo de alvo.

### Adicionar Alvo

- [x] 24/12/2026 | Com o teclado aberto no celular, o campo em foco rola inteiro para dentro do corpo da gaveta, com o anel de foco (`scroll-margin-block` de 4 px em `.alvoUnica .inp`). Antes ficava até meio pixel sob a borda.
- [x] 23/12/2026 | **Gaveta única.** Novo Caso, Buscar, Adicionar Alvo e Adicionar ao Caso abrem a mesma gaveta (desenho V3). Um campo reconhece CPF, CNPJ, nome, placa, telefone e e-mail; a grade de tipos e Colar Vários ficam embaixo quando ele está vazio.
- [x] 23/12/2026 | **Imóvel na grade.** Sete tipos em 4 + 3: CPF, CNPJ, Placa e Imóvel em cima, Telefone, E-mail e Só o Nome embaixo. Com o Imóvel escolhido, o campo vira **Matrícula do Imóvel** e a gaveta pede Estado, Cidade e Cartório pela mesma lista da consulta de matrícula, sem cotar. Cidade com um cartório só já vem com ele. **Guardar Imóvel** grava em Outros Alvos. O Novo Caso fica com seis tipos, porque o caso não nasce de um imóvel.
- [x] 23/12/2026 | **Sócios do CNPJ.** A prévia lê o quadro societário da mesma ficha pública em cache (grátis) e mostra nome, qualificação e CPF mascarado ou CNPJ. Nada é gravado na prévia nem no cadastro: a ficha da empresa já traz os sócios sozinha e registra as empresas sócias em Pessoas na abertura. O pronto cita **N Sócios na Ficha**.
- [x] 23/12/2026 | **Titular do E-mail.** `titular_email` entrou nos atalhos do Estúdio e na cotação direta (`POST /app/consultas/alvos/cotar`, `dados.email`, mesma regra do motor). A gaveta mostra **Descobrir o Titular** com o preço, como no telefone. O resultado continua indício a conferir.
- [x] 23/12/2026 | **Trocar de caso.** Em Adicionar ao Caso, o caso da tela aparece numa linha com **Trocar**, que abre o seletor das outras origens sem **Sem Caso por Agora**. O topo, o botão, o pronto e **Abrir o Caso** seguem o caso escolhido.
- [x] 22/12/2026 | **Outros Alvos** em Pessoas e os alvos do caso junto às fichas no Resumo.
- [x] 22/12/2026 | Adicionar placa, telefone, e-mail, imóvel ou nome, escolher o motivo e desfazer na própria gaveta.
- [x] 22/12/2026 | Guardar e desfazer alvos sem documento, listar por conta e vincular ou desvincular um caso.
- [x] 22/12/2026 | Gaveta média de 560 px, sem etapas e com altura pelo conteúdo. Só o corpo rola. Até 760 px, a folha respeita o teclado e o limite de 92dvh.
- [x] 22/12/2026 | Desfazer o cadastro feito no próprio caso enquanto a ficha ainda não foi usada.
- [x] 21/12/2026 | Enviar pessoa, empresa e matrícula para o formulário de Relatórios do Estúdio.
- [x] 21/12/2026 | Adicionar ao Caso no quadro, na busca sem resultados e no Resumo.
- [x] 21/12/2026 | Notificar cadastros, vínculos e exclusões confirmados e aceitar `aoUsar` para devolver a seleção.
- [x] 21/12/2026 | Reconhecedor e cinco rotas do piloto.
- [x] 21/12/2026 | Distinguir CPF e celular pela pontuação e manter os CPFs ambíguos no lote com aviso.
- [x] 21/12/2026 | Gaveta para os oito tipos, cadastro, vínculo opcional e objetivos após a inclusão de uma ficha.
- [x] 21/12/2026 | Colar Vários com texto, CSV ou TXT e conferência antes de gravar.
- [x] 21/12/2026 | Abertura no Início, em Pessoas, no seletor de Consultas, em Processos e em resultados.
- [x] 21/12/2026 | Busca nas Pessoas no cabeçalho de todo o Estúdio, com recentes e atalhos de teclado.

**Pessoas** apresenta Outros Alvos abaixo das fichas em Todos. A busca inclui o valor, o apelido, o caso e o nome do dono. O Resumo mostra os alvos daquele caso junto às pessoas e empresas. A linha reabre a gaveta de consulta com o dado preenchido. Quando o dono foi identificado, o link **Dono** abre a ficha dele.

**Dados básicos.** A prévia (`POST estudio/alvos/previa`, sem custo) diz se o CPF ou CNPJ já está nas Pessoas, a oferta da busca de identidade e da busca de CPF pelo nome, e a razão social da Receita para o CNPJ. Decisão do Felipe (23/12/2026): o CPF inteiro busca nome e nascimento sozinho só se a identidade já é conhecida ou a cota do dia cobre. A gaveta chama `POST /app/investigacao/identidade` com `preco_confirmado: 0`, e o servidor recusa com 422 se a cota não cobrir. Fora disso aparece **Preencher Nome e Nascimento** com o preço, e nada desconta sem o clique. Sem a ponte ou sem Busca de Bens liberada, não há busca nem botão. Essa busca só roda em **Conferir**, com motivo válido. O último motivo usado (`MotivoAtalhos::dados()['usado']`) pula **Justificar** e aparece numa linha com **Trocar**. Por nome, **Preencher CPF e Nascimento** usa a busca paga existente; os homônimos aparecem com iniciais, CPF e idade, e **Escolher** grava a ficha com o nome completo da busca, conferido no servidor pela seleção guardada (`selecao_token`). O nascimento digitado filtra os homônimos e só preenche o perfil que ainda não tem data.

**Novo Caso** nasce com o nome da pessoa (`nome_pessoa`) ou do alvo, sem perguntar nome de caso nem tarefa. O mesmo documento, placa, telefone, e-mail ou nome reabre o caso mais recente em vez de duplicar. Placa, telefone, e-mail e nome sem documento abrem o caso pela semente e ficam em Outros Alvos ligados a ele, na mesma transação. Depois de criar, a gaveta mostra **Já Aparece Em** com os lugares reais, **Adicionar Outro**, **Ver Ficha** (na própria gaveta) e **Abrir o Caso** quando há caso. Com `window.EstudioParticulas` presente, o topo da gaveta ganha o desenho de partículas, que recebe um sinal a cada estado.

**Adicionar** guarda o dado e o apelido opcional, montado com o que a pessoa digitar em Modelo, Dono ou Titular. Placa e telefone oferecem a consulta direta com o preço dela. Se a fonte estiver em manutenção, o cadastro continua disponível. Em um alvo repetido, a gaveta abre o registro existente e permite confirmar uma troca de caso. Só a primeira inclusão oferece **Desfazer**.

**Caso.** O quadro e o Resumo passam a identificação e o nome do caso para a gaveta. A busca sem resultados reconhece o valor e aceita Enter. Um vínculo confirmado atualiza só o caso correspondente. Após o 204 de **Desfazer**, o quadro volta a ler as fichas do caso e retira a pessoa sem recarregar a página. Se a ficha já tiver uso, o servidor responde 409 e a gaveta informa que o cadastro foi mantido.

**Busca do topo.** `Ctrl K` ou `Cmd K` abre a busca por nome ou documento. As setas percorrem as opções e `Esc` fecha. Para CPF ou CNPJ novo, `Enter` abre a gaveta preenchida, já com o caso aberto na tela escolhido. Os objetivos ficam em **Completar Ficha**, na ficha que **Ver Ficha** abre depois de criar.

**Início** abre a gaveta ao lado de “Quem você quer investigar?” e oferece a inclusão se a busca não encontrar ficha. Em **Para quem?**, a pessoa pode cadastrar o alvo agora ou manter o orçamento por documento. **Adicionar Como Alvo** identifica a origem em candidatos, parentes e empresas com documento válido. Um telefone encontrado em **Onde Encontrar** abre a consulta de titular. A [carteira](../monitoramento-processos/README.md#estúdio-de-processos) abre com Processo escolhido.

**Colar Vários de Uma Vez** aceita texto, inclusive ao colar várias linhas no campo único. O navegador lê o arquivo localmente. Em CSV, identifica a coluna de CPF ou CNPJ por cabeçalho ou conteúdo. O campo mostra os valores antes da conferência. A prévia do servidor agrupa novos, existentes, problemas com motivo e itens sem cadastro. O número que também vale como celular entra como CPF com aviso. **Corrigir Lista** retorna à entrada e seleciona o primeiro erro. Só a confirmação grava os documentos e pode ligar fichas existentes ao caso escolhido.

A gaveta de `estudio-adicionar-alvo.js` usa o reconhecedor local e confere fichas pelo seletor de Pessoas. Só o clique cadastra. Em empresa nova, a tela lê a razão social na ficha após o cadastro. **Trazer os Sócios** envia ao lote apenas os CNPJs completos da resposta. Os CPFs parciais ficam na lista. **Desfazer** só aparece na confirmação aberta e até o vencimento da assinatura.

O CNJ tem conferência sem cobrança. O botão com o valor confirma o nome da pasta e o `preco_confirmado` na carteira de Processos. Uma alteração de preço exige novo clique. Veículo, telefone, matrícula e nome abrem o atalho de consulta com os campos preenchidos. O próprio atalho pede o motivo e confirma o pedido. Em e-mail, **Consultar E-mail** procura o endereço nas consultas já feitas e nos contatos encontrados. A tela distingue a pesquisa por endereço de uma ocorrência em outro resultado.

O módulo `public/js/estudio-alvo.js` exporta `reconhecer(texto)` e `reconhecerLista(texto)`. O servidor sempre repete o reconhecimento com `ReconhecerAlvo`. Cada acerto contém `tipo` e `valor` canônico. Um erro traz `valor` e `erro` com a correção sugerida. A lista aceita quebras de linha, ponto e vírgula, vírgula e tabulação. Mantém a primeira ocorrência, inclusive entre placas equivalentes.

| Tipo | Dados para a tela |
|---|---|
| `cpf`, `cnpj` | Preservar zeros e letras do CNPJ. O CPF mascarado precisa dos 11 números antes do cadastro. |
| `processo` | CNJ de 20 dígitos conferido pelo módulo 97. `tribunal` traz a sigla ou o segmento quando não há sigla no catálogo. |
| `placa` | `formato` antigo (`antiga`) ou `mercosul`. A troca na quinta posição usa 0 a 9 e A a J. Para K a Z, `equivalente` é nulo. |
| `telefone` | DDD brasileiro e `subtipo` igual a `celular` ou `fixo`. `TelefoneBr` remove o código do país e atualiza o celular de oito dígitos. |
| `email`, `nome` | E-mail em minúsculas. Nome com pelo menos duas palavras, apenas letras e espaços. |

A pontuação define o tipo antes do cadastro. `219.000.001-72` é CPF. Parênteses no DDD, `+55` ou o traço antes dos quatro últimos dígitos indicam telefone, como em `(21) 90000-0172` e `2190000-0172`. O agrupamento por espaços também distingue `219 000 001 72` de `21 9 0000 0172`. O servidor valida os dígitos do CPF ou o DDD e o número do telefone.

Só 11 dígitos sem pontuação que passam nas duas validações, como `21900000172`, geram `ambiguo: true`, `valor` e dois `candidatos`. O reconhecimento simples preserva a escolha. O cadastro avulso exige `tipo` igual a `cpf` ou `telefone`. Sem escolha, devolve 422 com `codigo=tipo_ambiguo`.

Na conferência e na gravação do lote, o mesmo número entra como `cpf` em `novos` ou `existentes`, com `aviso` igual a “Também vale como celular”. A tela pode antecipar essa regra com `reconhecerLista(texto, { lote: true })`. A lista preserva o aviso e a posição da primeira ocorrência se o CPF aparecer com e sem máscara. Um telefone explícito com os mesmos dígitos fica em `sem_cadastro`.

**Contrato HTTP** sob `/app/investigacao/estudio`. Acesso pelo titular administrador com permissão de Consultas. As nove rotas são gratuitas. A conta vem da sessão. Um caso ou ficha de outra conta recebe 404. O limite de 500 linhas e 500 itens vale antes de retirar repetições.

| Rota | Entrada | Resposta | Pedidos por minuto |
|---|---|---|---:|
| `POST alvos/reconhecer` | `texto` | `itens` na ordem de entrada, sem gravar | 60 |
| `POST alvos` | `valor`, opcionais `tipo`, `nome` para CPF e `caso_id` | CPF/CNPJ devolve `id`, `criada` e `tipo`. 201 com `desfazer` para ficha nova ou 200 para existente | 30 |
| `POST alvos/guardados` | `tipo`, `valor`, `apelido` opcional, `caso_id` ou `finalidade` | 201 com `criado` e `desfazer` para alvo novo. 200 com o original para repetição | 30 |
| `GET alvos/guardados` | `caso_id`, `q` e `antes` opcionais | Até 40 `itens` em ordem decrescente de ID e `mais`. Passe o último ID em `antes` | 30 |
| `PATCH alvos/guardados/{alvo}/caso` | `caso_id` obrigatório, nulo para desligar | Alvo com o vínculo atual | 30 |
| `DELETE alvos/guardados/{alvo}` | `desfazer` no corpo | 204 após desfazer, 422 se o código não conferir ou expirar, 409 se o caso mudou | 30 |
| `POST alvos/lote/conferir` | `texto` | `novos`, `existentes` com ID, `invalidos` com motivo e `sem_cadastro`, sem gravar | 30 |
| `POST alvos/lote` | `texto` e `caso_id` opcional | Mesmos grupos, com IDs e `desfazer` por ficha criada. Apenas CPF e CNPJ entram no acervo | 10 |
| `DELETE alvos/{pessoa}` | `desfazer` no corpo | 204 após excluir a ficha, suas origens e o eventual vínculo de cadastro. 422 para código incorreto ou vencido. 409 para ficha em uso | 60 |

- **Cadastro avulso.** O nome de CPF vem apenas do campo opcional. Para um CNPJ novo, a [MinhaReceita](../../provedores/minhareceita/README.md#cadastro-individual-no-estúdio) preenche a razão social e devolve `socios` com `nome`, `documento_ou_mascara`, `tipo` e `qualificacao`. Nenhum sócio vira ficha. Falha mantém a ficha sem nome e retorna `aviso`. As fichas anteriores conservam o nome e as origens.
- **Processo avulso.** A resposta traz `tribunal`, `preco`, `custo_mensal_estimado`, `grupo` e `motivo` da conferência de `LoteColadoCnj`. Nenhum processo ou pasta é criado. Só [a confirmação existente](../monitoramento-processos/colar-varios-cnj.md) em `POST /app/processos/lote-cnj` com `preco_confirmado` pode cobrar.
- **Outros Alvos** ficam em `alvos`. Placa, telefone, e-mail e nome usam o reconhecedor comum. Para imóvel, `valor` reúne `uf`, `municipio`, `cartorio` e `valor` da matrícula nessa ordem. A gravação preserva o número do registro como texto. Repetir tipo e valor na conta preserva apelido, caso e motivo. O código de **Desfazer** vale 15 minutos e só o cadastro original o recebe.
- **Motivo** vem de `investigacoes.finalidade_lgpd`. Sem caso ou com um caso antigo sem finalidade, escolha Cobrança de Dívida, Localizar Parte de Processo, Análise de Risco ou Outro. Mudar o vínculo adota o motivo do novo caso quando existir. Desligar preserva o motivo.
- **Dono** vem de consulta bem-sucedida da mesma conta. O acervo usa o documento do titular da linha ou do proprietário do veículo. Um possuidor, homônimo ou contato compartilhado não comprova propriedade. Remover o alvo preserva a ficha. A lista de Pessoas com `modo=lista&outros_alvos=1` e o caso (menu **Pessoas e Alvos**) trazem a primeira página em `outros_alvos`. O seletor e os filtros de fichas mantêm a consulta simples.
- **Compatibilidade** com `POST alvos` para fichas e CNJ. Placa, telefone, e-mail e nome nessa rota devolvem 422 com `codigo=tipo_sem_cadastro` e `mensagem`. No lote, esses tipos e os processos ficam em `sem_cadastro`.
- **Reenvio e caso.** `CadastroPessoaEstudio` atende também `POST pessoas` e `POST caso/{id}/pessoas`, preservando as respostas antigas. O lote grava em uma transação, sem chamadas externas. A trava por conta e documento segue ordem fixa. O caderno recebe fichas novas e existentes uma única vez, sem criar relações no grafo.
- **Desfazer** expira ao completar 15 minutos. A assinatura identifica conta, ficha, documento, criação e, quando informado no cadastro, o caso original. A ficha avulsa deve permanecer sem caso. No cadastro dentro de um caso, só pode existir a participação nesse caso, com a origem manual de cadastro e no máximo uma origem do mesmo caso. Ser alvo principal, ter perfil editado, outra origem ou consulta, inclusive em andamento, impede a exclusão.
- **Trabalho no caso** também impede a exclusão. O servidor confere as posições do nó, dos cartões e das pessoas laterais em `investigacao_painel.layout.posicoes`. Em `marcas`, identifica a evidência pela chave da aresta e associa o contato marcado às pessoas por `investigacao_relacoes`. Essa tabela também guarda os vínculos manuais do Caderno, conferidos nas duas pontas. As chaves de pessoa são `ficha_<id>` no caderno e `pf_<CPF>` ou `pj_<CNPJ>` na rede.
- **Exclusão** bloqueia o caso e a ficha na ordem do cadastro. Na mesma transação, remove a participação, exclui a ficha e atualiza `updated_at` do caso. As origens saem pela chave estrangeira. A entrada de uma ficha no Caderno não gera evento no histórico de relações encerradas. A saída segue a mesma regra.

**Testes.** `ReconhecerAlvoTest.php` e `estudio-alvo.test.mjs` leem [a mesma tabela](../../../tests/fixtures/reconhecer-alvo.json). `EstudioAlvoTest.php` e `EstudioAlvosSemDocumentoTest.php` cobrem o contrato HTTP. `EstudioAlvoConcorrenciaTest.php` espera dois processos PHP na mesma trava do PostgreSQL antes de liberar os envios.

### Pessoa e registro da consulta

- [x] A `PontePessoaEstudio` resolve uma ficha de `pessoas` no escopo do dono de `AccountContext`. A chave da ficha e a do cadastro interno têm significados diferentes. A ponte confere o documento e a conta, usa a trava de identidade e grava uma única referência. A exclusão ou a consolidação preserva a pessoa e o histórico por documento.
- `CadastroAlvoConsulta` concentra a classificação do documento, a precedência do cliente, a identificação da raiz e a criação do cliente para a ponte e o fluxo avulso. O caso é carregado no servidor. A finalidade registrada no caso tem precedência. Quem já tem vínculo válido continua nele. O documento da raiz vira cliente e as demais pessoas entram como investigadas. Sem raiz cadastrada, o responsável é o cadastro da conta, recuperado ou criado com o CPF ou CNPJ real do titular.

- [x] `POST /app/investigacao/estudio/consultas/alvos` recebe de uma a 50 pessoas por `id` da ficha ou `documento`. Em `previa: true` a cotação só lê os cadastros. Ao confirmar, a ponte valida o caso e a pessoa da conta, grava o lote em transação e devolve `pessoa_id` para a ficha e `tipo` e `id` para o executor. A ordem da tela é preservada e a repetição do pedido usa as mesmas chaves.
- O Início, as famílias, o catálogo, a ficha, o quadro, a lista de casos e o Próximo Passo compartilham essa rota. A sugestão consulta a prévia da pessoa antes de cotar. O acompanhamento, a retomada do pacote e a reabertura pelo histórico preservam o caso quando informado. Em Relatórios, apenas a confirmação em **Pagar e gerar relatório** resolve a pessoa. Uma falha nessa etapa impede o envio do relatório.
- `PontePessoaEstudioTest` confere o resultado gravado apenas pela chave interna na ficha, no perfil, em Consultas, na lista de casos, no quadro e após a consolidação.

### Gaveta de Consultas

- [x] **Resultado do pacote.** Uma vez concluídos os lotes, o resumo separa os achados por família. Dívidas destaca o valor em aberto. Score não comprova renda. O resumo distingue a renda presumida disponível da fonte que não foi contratada. **Abrir Cada Resultado** usa os dados do próprio lote, mantém a volta ao resumo e preserva o link para a página completa. O histórico da mesma ficha e sessão recupera o pacote por qualquer um dos IDs e lê novamente as respostas. A retomada dispensa novo pedido. Vínculos e Crédito e Renda abrem as telas próprias do Estúdio com os dados do lote.

- [x] **Consultando por família.** Ficha, Consultas, casos e histórico compartilham a escolha de tela. Quando o pedido não traz uma família, a gaveta usa a que `FamiliaEstudio` informa junto a cada fonte na rede. Com várias famílias, o pacote e os lotes comuns usam a mesma sequência. A ordem do servidor escolhe a cena em destaque, que fica até a família sair da execução. As prontas aparecem com seus achados em ordem de conclusão. As que continuam em espera mantêm o selo correspondente. As telas reutilizam os desenhos de `estudio-alvo-ilustracoes.js` e respeitam a preferência por movimento reduzido.

- [x] **Consultando Crédito (30/12/2026).** Toda consulta que passa por Boa Vista, Serasa, Quod ou Protestos na família Crédito usa a mesma cena (`cenaCredito`, em `estudio-resultados.js`), com uma ou várias bases: cada base alimenta o medidor e o ponteiro assenta quando chega um score. Renda e CPF aparecem embaixo. Protestos sozinho, em Dívidas, mantém o cupom. Movimento reduzido deixa a cena parada.
- [x] **Consultando Processos.** O lote informa o andamento de cada pesquisa em `resumo.pesquisas`. O plenário usa as contagens do lote. A pilha acompanha as respostas e distingue os graus do tribunal. O rodapé mostra o total consolidado. A cena atende a categoria avulsa e o palco da sequência.

- [x] **Consultando o pacote.** A gaveta agrupa as respostas pelas chaves selecionadas de cada família e pelo lote da Busca Nacional. Aguardando retorno e emissão sobrevivem ao fim de uma etapa. O quadro recebe cada família quando pronta e Casos acompanha o pedido inteiro. Uma única pílula retoma os lotes. O navegador preserva IDs e opções, sem gravar motivo, documento ou resultados. O motivo vem do lote autorizado. Score e renda aparecem apenas quando informados pelas respectivas fontes.

- [x] **Próximo Passo.** A tabela de `estudio-proximo-passo.js` usa apenas achados do lote, confere o documento da ficha e exclui o que já consta em **Já Tem**. O resultado traz um cartão só, depois das fontes, com **O Que Pode Mostrar**, o preço no botão e **Ver Tudo Que Falta**, que abre Completar Ficha. Uma ausência confirmada pode orientar outra busca. Falhas e pendências não comprovam ausência. O atalho avulso de fonte única da ficha mantém a oferta e usa a família reconhecida para abrir o mesmo resultado na pílula e no histórico.
- **Critérios.** Contatos usa um endereço com UF visto nos 90 dias anteriores à consulta. Processos exige cobrança e polo passivo explícito. No detalhe, o papel é Polo Passivo ou Polo Ativo. Na sugestão, o CNPJ identifica a empresa. Para CPF, o campo Sexo de identidade da ficha define o pronome. Sem essa informação, o cartão usa o primeiro nome ou “a pessoa” se também faltar o nome. A certidão positiva abre os dados que identificam o processo e o comprovante disponível. Protestos mostra onde pedir a certidão e alerta sobre o custo no cartório. Bens soma as prévias dos cartórios conhecidos apenas se todas estiverem disponíveis. A confirmação de matrícula continua individual.
- [x] **Matrícula e Imóvel Rural.** Para sugerir Processos de outro titular, a leitura usa o documento completo para localizar uma ficha da conta. Só o ID segue para a gaveta. A cotação e o histórico pertencem a essa ficha, e a finalidade precisa de nova confirmação. Se houver apenas o nome, o Estúdio abre a busca para confirmar a pessoa. Quando o órgão deixa um documento rural na fila, o aviso gratuito usa o acompanhamento da própria aba. Pode ser cancelado e sobrevive à recarga sem guardar o conteúdo da resposta.
- [x] **Vínculos e Crédito e Renda.** A sugestão de abrir uma ficha exige um nome das `pistas` que corresponda a um único sócio com documento completo e válido. Só o clique abre a ficha. O cartão **Tem renda presumida** sugere **Endereços e Telefones** quando a fonte informa valor positivo ou faixa de renda. Ficam de fora zero, faixa em branco, “Sem renda” e “Não informada”. Score e classe econômica sozinhos não acionam a sugestão.
- **Confirmação.** Consultar abre Escolher com as fontes marcadas. Uma única opção disponível pode seguir pelo envio do próprio Escolher se o botão já informou o preço, houver finalidade e a nova cotação confirmar os mesmos dados e valor. Alterar a seleção ou o valor exige outro clique. A suíte `estudio-proximo-passo.mjs` usa respostas locais sem execução paga.

- [x] **Motivo primeiro.** Na barra fixa da ficha, **Nova Consulta** pergunta para que é a investigação. Os quatro cartões usam os mesmos motivos de Escolher. **Outro** abre a lista de famílias avulsas. A abertura preserva a pessoa e não cota nem envia o pedido.
- [x] **Pacote.** A fileira de motivos refaz a seleção e a cotação. O mapa `motivos` de `estudio-familias.js` usa as fontes iniciais de cada família, limitadas pelo catálogo, documento e UF. **Já Tem** deixa a família com resultado consultado fora do valor e do envio. **Pode Somar** oferece as opcionais. Em **Outro**, **Escolher Várias Famílias** começa sem seleção e pede o motivo por escrito.
- **Valor do pacote.** O contador indica famílias marcadas. A cota e o preço consideram as fontes de cada uma, sem repetir chaves compartilhadas. Mudar a UF de Bens recalcula a pesquisa de imóveis e ajusta Dívidas e Protestos. A cotação de um alvo traz `precos_por_fonte_reais` com a parcela final de cada fonte. Os avisos de cota, saldo e dados usam o formulário de Escolher. Tirar uma família exige nova cotação.
- **Envio único.** O pedido leva `finalidade_sensivel` e todas as fontes selecionadas. Com Busca Nacional e fontes comuns, a tela exibe `custo_total_reais`, confirma `total_lote_reais` no executor e omite `pedido_busca`. A gaveta acompanha os IDs do lote comum e da Busca Nacional no mesmo pedido. Se só o lote comum iniciar, a gaveta mostra o aviso da Busca Nacional e acompanha apenas o lote aberto. Testes em `estudio-motivo-primeiro.mjs` com respostas integrais de `EstudioLoteTest.php`.
- [x] **Motivo do Caso.** A ficha consulta `POST perfil/{id}` com o ID do caso selecionado. O servidor confere a conta e o vínculo pelo documento do alvo ou por `pessoa_origens` e retorna `caso` e `finalidade_lgpd` juntos. Sem seleção explícita, vale o caso mais recente do documento. A leitura `somente_locais` continua restrita aos endereços.
- [x] **Justificar.** Sem motivo respondido, Escolher só confere os dados e termina em **Continuar**. Justificar mostra os quatro motivos, o resumo do pedido com **Editar** e o botão que consulta. A cotação só sai nessa etapa, porque o servidor exige `finalidade_sensivel`. Nada vem marcado: o último motivo usado (`MotivoAtalhos`, `usado`) recebe a etiqueta **Usado por Último**. **Voltar** preserva a escolha. A etapa some, e a barra volta a três passos, quando o motivo já foi respondido: motivo do caso, **Nova Consulta**, Próximo Passo ou volta de Descobrir o Estado. Nesses casos ele aparece numa linha com **Trocar**, que abre Justificar; desistir da troca devolve o motivo anterior. **Descobrir o Estado** passa pela mesma etapa. As duas vistas ficam no mesmo `form#direct` de `estudio-consultas-diretas.js`, e `EstudioGaveta` mantém os números 0, 1 e 2 das outras etapas.
- [x] **Completar Ficha.** `montarCompletar` em `estudio-familias.js` usa o mesmo pacote com Onde Encontrar, Vínculos, Processos, Dívidas e Protestos, Certidões, Crédito e Renda e Veículos, limitados pelo catálogo, pelo documento e pela UF do endereço mais recente. Uma fonte com resultado nos últimos 30 dias sai da seleção. A família toda recente fica desmarcada com **Consultado em**. Os atalhos nunca marcam o cartório, e **Só na Cota** e **Nenhum** o desmarcam. **Só na Cota** estima cada família sozinha e a cotação da seleção confirma o valor. **No Cartório** tem uma linha por UF dos endereços da ficha (`somente_locais` traz a cidade). A UF marcada vale para o pedido inteiro, inclusive para a Dívida Ativa de SP. O motivo é o do caso ou um dos atalhos de Escolher. O botão conta fontes (**Consultar N Fontes**). O acompanhamento junta Veículos e o cartório em Bens e o Próximo Passo pede as matrículas encontradas. Testes em `estudio-completar-ficha.mjs`.
- **Nova Consulta** abre diretamente o pacote quando há finalidade. Um texto livre seleciona **Outro**, aparece no campo de motivo e deixa as famílias desmarcadas. As linhas da ficha mostram a finalidade com **Trocar**. A troca invalida a cotação anterior e só vale para o pedido aberto. Não há gravação no caso. Sem finalidade, a ficha mantém os quatro cartões e as linhas passam por **Justificar**.

- **Começar** mostra a prévia com `GET lista` e `GET ficha/{id}`. O seletor oferece casos cujo alvo é o documento informado. Sem nome, `POST novo` retoma o último caso ou cria o primeiro. Para criar outro do mesmo documento, escolha **Novo Caso** e dê um nome. Escolher um caso anterior usa `POST caso/{id}`. Criar o caso aqui, em `POST /app/investigacao` ou ao definir o documento de um alvo por nome já grava a ficha do alvo como raiz em `investigacao_pessoa`, com a origem **Busca direta**. A abertura no Estúdio só completa a rede. O Início e a lista de Casos abrem a ficha correspondente, com o resumo como alternativa se a ficha não vier na resposta. A entrada pelo Quadro e os atalhos com objetivo preservam a navegação para o quadro.
- **Registrar** mantém os dados de contato na ficha e as anotações e tarefas no caso. **Ver um Item** abre sem etapas. A busca do Quadro preserva o filtro ao voltar de um resultado ou de Adicionar ao Caso. Os testes de navegador ficam em `estudio.mjs`, `estudio-paineis.mjs`, `estudio-gaveta-ficha.mjs`, `estudio-quadro.mjs`, `estudio-alvo-caso.mjs` e `estudio-casos.mjs`.

`EstudioGaveta` serve o catálogo e o pedido. No modo flutuante o título recebe foco, Esc fecha e o foco volta ao gatilho. Até 760 px a folha tem alça e pé fixo. O modo preso reserva uma coluna sem bloquear o conteúdo ao lado. No quadro do caso, a pessoa abre **Já no Quadro** e **Falta Consultar**. O detalhe do assunto mostra a fonte e a data de cada registro. **Catálogo Completo** e **Fontes e Comprovantes** ficam na gaveta da pessoa. A seleção usa a ficha em foco e abre **Escolher** na mesma gaveta.

- **Quadro do caso** agrupa os nós ligados à pessoa por assunto e mantém todas as evidências de cada nó. A família depende de um vínculo do grafo. Uma hipótese ou o vínculo no sentido inverso não autoriza afirmar maternidade ou paternidade. O CNJ, a classe, os dados do processo e o acesso à trilha ficam no detalhe de Processos.
- **Telefones** mostra o tipo da linha no cartão e na lista da gaveta. O selo cinza respeita `meta.tipo` quando indica celular, móvel ou fixo. A Quod traz o número em `sub`. Na base privada, proprietário, comercial e referencial descrevem o vínculo. Nesses casos, com DDD, 11 dígitos com 9 na terceira posição indicam celular e 10 indicam fixo. Sem dados suficientes, o número fica sem selo de tipo. “Em Comum” mantém a cor da pista. Se houver dois selos no desktop, a data fica ao lado do número para preservar a altura do cartão.
- **Pistas** mostram o contato compartilhado e a procedência de cada lado. A marca em `layout.marcas[meio]` admite `confirmado` e `descartado`. Desfazer remove a chave. Uma pista descartada aparece em cinza só no filtro Pistas. O registro de um item usa o ID da evidência, independente da pista.
- **Posições** em `layout.posicoes` usam o ID do nó central, `<pessoa>:<assunto>` nos cartões e `<pessoa>:pessoa:<outra>` nas pessoas laterais. Em coluna, o navegador controla rolagem e pinça sem regravar as coordenadas.
- **Falta Consultar** lê `catalogo/{id}?familias=1` e o histórico da ficha. O menor preço estimado considera as fontes disponíveis para a pessoa. A pílula informa o início e o fim do lote ao quadro sem abrir outra leitura de status. Ao terminar, o quadro atualiza a rede e preserva a posição, as notas e as marcas locais.

- **Pessoa escolhida** entra por `consultarPessoa` em `estudio-familias.js`. Sem fonte nem a opção `nova`, a gaveta oferece os seis objetivos do Início. Uma fonte abre a família que a contém ou uma seleção avulsa com nome, esfera, requisitos e valor do catálogo. Fontes pedidas ficam visíveis e marcadas mesmo na reconsulta. Fontes em andamento, indisponíveis e em manutenção ficam desmarcadas e desabilitadas. A região escolhida nas CND tem prioridade sobre o cadastro. O pedido usa a cotação comum e depende da confirmação com o motivo.
- **Na ficha**, os atalhos de cadastro, óbito, Quod, parentes e complemento mostram as fontes da ação em uma seleção avulsa. O botão **Todas as Fontes** abre a etapa Escolher, com a mesma lista pesquisável do quadro. Ao escolher uma fonte, o pedido ocupa a mesma gaveta. Voltar conserva a busca e os filtros. O registro usa `PUT estudio/perfil/{id}` com a anotação, a revisão, as marcas e a tentativa da ficha. O caso aparece como contexto quando há vínculo. Fechar a gaveta após o resultado atualiza seções, índice e contadores, preservando aba, busca, rolagem e rascunho. Fechar durante a execução deixa a pílula de acompanhamento.
- **Ver Resultado** lê o status do lote e, para contatos e processos, o detalhe autorizado. Um lote concluído abre diretamente no Resultado, sem envio ou pílula nova. A falha de leitura permite tentar novamente na própria gaveta.
- **Certidões, Dívidas e Protestos, Bens, Vínculos, Crédito e Renda e Imóvel Rural** também leem o detalhe autorizado ao reabrir um resultado. Durante a consulta, a rede informa quais fontes responderam. A gaveta lê o detalhe quando muda esse conjunto e ao concluir o lote. Bens também lê o estado de manutenção no início. Matrícula aguarda a entrega do PDF.
- **Início** usa `estudio-familias.js` para ordenar opções do catálogo por objetivo e destacar uma única fonte nos atalhos. A busca de fichas abre a gaveta sem etapas. Toda gaveta tem um tamanho só: 560 px e a altura da tela no computador, a largura da folha e 92dvh até 760 px. "Menor" e "médio" só escondem as etapas, para a gaveta não encolher entre um passo e outro. A seleção por família usa a gaveta larga e troca o conteúdo no mesmo diálogo.
- **Para quem?** pesquisa o acervo local sem sincronizar cadastros ao digitar. Na ficha escolhida, o histórico oferece a consulta salva com data e link gratuito. A atualização exige marcar a fonte outra vez. A carteira e o Início usam `contextoPedido` para os requisitos, a cotação e o envio.
- **Documento novo** admite orçamento com tipo e documento antes de existir o alvo. O nome pode vir da prévia da ponte. Quando o cadastro exige um nome e a conta ainda não o conhece, o formulário pede esse dado. Apenas Consultar cria a ficha e confirma o vínculo com a finalidade informada. A recuperação de um envio comum reaproveita os identificadores e o mesmo pedido.
- **Processos** oferece a Busca Nacional quando autorizada. Na escolha de tribunais, selecioná-la desmarca os avulsos e vice-versa. O pacote pode combinar a Busca Nacional com outras famílias. Os graus seguem a cobertura por UF, a partir do endereço mais recente da ficha. Sem UF, é possível selecionar tribunais manualmente ou confirmar a consulta separada da Quod com o motivo escolhido. A descoberta devolve o controle à pessoa antes de qualquer pedido judicial. O executor nacional exige a ausência de `pedido_busca`. Se o envio for incerto, o próximo passo é conferir o histórico.
- [x] **Avisos em Escolher.** Se faltar um requisito, a própria gaveta pede os dados da fonte e indica com **Da Ficha** os valores que vieram preenchidos. Só promete guardar campos de identidade que o servidor grava. O envio depende dos campos válidos, do motivo e da cotação atual. Se faltar saldo, a gaveta mostra a diferença, oferece Pix e, quando a estimativa permitir, sugere retirar a fonte mais cara que resolve. Retirar refaz a cotação e exige confirmação. Com a cota cheia e saldo suficiente, a consulta segue pelo saldo e há um link para os planos.
- [x] **Cota esgotada.** O aviso mostra a [contagem até a renovação](../../plataforma/camada-consultas/cota-diaria.md) ou o fim do teste. Fechar ou substituir a gaveta libera o temporizador.
- [x] **[Rodapé de preço](../../plataforma/design-system/README.md#rodapé-de-preço-do-estúdio).** Consultar, atalhos de Cartório, veículo, telefone e nome, famílias, Pacote, Combinações, Imóvel Rural e a confirmação da leitura de Matrícula usam a mesma faixa. O catálogo, a descoberta de estado, Adicionar Alvo, o pedido de relatório e Próximo Passo também usam o componente. Escolher uma combinação abre **Consultas Escolhidas** com a estimativa do conjunto. A pessoa pode retirar itens e conferir o pedido antes de executar. Quando há mais de um eixo, a faixa prioriza Consultas. A barra mostra o saldo de unidades antes do pedido e destaca a parte a usar. O total do pedido fica na ação. Enquanto o valor depende do preenchimento, a faixa indica **Depende dos Dados**. Quando não há prazo informado, exibe **A Confirmar**.
- **Escolher** usa `estimarCotaConsultas` para a estimativa. O servidor decide o total e a franquia. Placa, matrícula e telefone só enviam o `cotacao_token` de `/app/consultas/alvos/cotar`. A chave de recuperação permanece em `sessionStorage` até sucesso ou recusa explícita sem execução. CPF pelo nome usa a descoberta idempotente e devolve os candidatos diretamente.
- **Carteira** resolve as fichas e os documentos colados em `/app/investigacao/estudio/consultas/alvos`. O catálogo lê máscaras e validações de `CamposConsulta` sob demanda. A seleção usa `/app/consulta/nova/fontes/calcular-custo` e `executar` com o total confirmado e o mesmo identificador nas novas tentativas. Seleção parcialmente compatível, busca nacional e requisitos sem controle disponível conservam o fluxo completo de Consultas.
- **Consultando** aparece por pelo menos 1,2 s. `estudio-lotes.js` lê `GET /app/consulta/lote/{id}/status` a cada 1,5 s. Após dois minutos, o intervalo sobe para 5 s. A leitura pausa na aba oculta e retoma ao voltar. Fechar mantém o lote na pílula da aba. O subtítulo identifica a pessoa, o documento, o telefone ou o número de fichas. A retomada guarda identificadores do lote, da ficha e do caso, título, ícone, fontes, início, família e modalidade por conta e aba. Nomes de pessoas, documentos, finalidades e resultados ficam fora dessa gravação. Quando disponível, a rede devolve o alvo na recarga. As chaves das fontes do pedido também ficam guardadas e montam a cena até o job gravar a rede. O token de envio fica separado.
- [x] **Várias em Andamento.** Uma única pílula reúne os lotes em segundo plano, inclusive resultados ainda por abrir. De duas consultas em diante ela abre a gaveta menor. Cada linha retoma o lote certo e acompanha o progresso informado, a fila, o prazo ou a conclusão pelas leituras existentes. **Ver Todas em Consultas** leva a `#consultas`.
- [x] **Fonte Fora do Ar e Resposta Parcial.** `aguardando_retorno` mostra **Na Fila** durante a execução. Se o lote fechar, o Resultado informa quantas fontes responderam. O status só informa que a tentativa é automática. O acompanhamento prossegue após fechar a gaveta e, com a resposta, a família recebe o detalhe definitivo.
- [x] **Espera Longa.** A visualização e o inteiro teor da Matrícula mostram a jornada do pedido até a Ficha e confirmam a entrega quando a fonte retorna com sucesso. As demais origens em `em_emissao` mantêm a linha do tempo. A leitura complementar de `status?espera_documentos=1` fornece o início do pedido e, quando disponível, `previsao_iso` no calendário da origem. O prazo da cotação é uma duração e só se aplica a certidões. Sem previsão, a gaveta omite a contagem. Fechar mantém o acompanhamento.
- **Reconectando** indica erro de rede ou HTTP 5xx. Só a leitura do status se repete, depois de 2 s e 4 s. Na terceira falha seguida, a gaveta aguarda 8 s e abre a página original. Em segundo plano, a pílula oferece esse destino. Uma resposta válida zera a contagem. HTTP 4xx, lote divergente e status inválido acionam o destino original imediatamente.
- [x] **Nada Encontrado.** Nas famílias sem resultado próprio, cada fonte de cada ficha precisa ter respondido com sucesso e zero achados ou `NAO_ENCONTRADO`. A gaveta usa a data da rede e oferece o comprovante arquivado indicado por `documento`. Com uma ficha vinculada a um caso, **Registrar no Caso** abre o editor de anotações do resumo. A pessoa revisa e salva o texto com a data. O editor confere a presença da ficha e preserva a nota e a revisão existentes.
- **Resultado** mostra a situação, o veredito por fonte e o link do lote. Em `ConsultaController::statusLote`, `total_resultados` conta as fichas do lote. A gaveta ignora esse campo. Um veredito negativo como `NAO_ENCONTRADO` exibe “Nada encontrado”. Uma resposta de sucesso sem quantidade exibe “Resposta recebida”.
- `RedeOficialPresenter` calcula `rede.alvos[].fontes[].quantidade` só com os blocos já lidos. A base privada soma endereços, telefones, e-mails e parentes. As demais priorizam o total inteiro, o tamanho da lista e a negativa explícita, nessa ordem. Falha, resposta indeterminada e quantidade desconhecida devolvem `null`. A gaveta agrupa a mesma fonte entre fichas e só soma quantidades inteiras explícitas. O topo mostra a soma apenas quando a consulta termina sem falha e todas as fontes têm quantidade. Se a soma for zero, a tela simples apresenta a ausência confirmada com a identificação da pessoa quando disponível. Em caso de falha, omite a contagem e orienta a conferir o pedido. Múltiplos lotes ou falha ao abrir o acompanhamento usam o destino original.
- `GET catalogo/{id}` inclui requisitos, preço, tipos, graus e UFs disponíveis. A Busca Nacional respeita `podeBuscaNacional()`, aberta a todas as contas desde 30/12/2026. O modo `familias=1` mantém Veículos em manutenção como opção desabilitada quando constar no catálogo. Antes do cadastro, `GET consultas?modo=familias&tipo_pessoa=PF` ou `PJ` lê as mesmas ofertas sem identificar o documento.
- O recorte `POST perfil/{id}` com `somente_locais: true` devolve os nós de localização ligados à raiz e as datas vistas nas arestas. Dispensa o registro de pessoas vinculadas que a abertura da ficha completa faz.
- `GET consultas/lote/{id}` exige o titular administrador, filtra por conta e envia `private, no-store`. Lê os contatos com o extrator do grafo. A Pesquisa Prévia informa matrícula e cartório, sem endereço do imóvel. O andamento e a consolidação compartilham as leituras da Busca Nacional, inclusive a deduplicação por CNJ e os processos apenas contados pela origem. Os avulsos usam a mesma projeção. A leitura dispensa acesso externo e cobrança.
- [x] `FamiliasLoteEstudio` acrescenta `certidoes`, `dividas`, `bens` e contagens ao mesmo lote. A ficha fornece a prévia e a rota autenticada do comprovante. O presenter classifica a certidão. `resumo.total_aberto` soma em centavos só os valores lidos, sem repetir subtotais. Fica nulo quando nenhum valor foi informado. Negativas provisórias da pesquisa registral não comprovam ausência. O CNS pode preencher o pedido pelo catálogo local de serventias sem atribuir uma cidade ao imóvel.
- [x] **Vínculos** lê o cadastro do CNPJ, as participações e a rede do próprio lote. Os parentes vêm apenas da Base Privada. Uma pista exige dois sócios do alvo no quadro da mesma outra empresa. Para CPF parcial, o cruzamento exige a mesma máscara e o nome completo normalizado. O nível do grafo sozinho não identifica o sócio. O resumo preserva `empresas` de Bens e conta `empresas_vinculos` separadamente. Só o clique em um documento completo abre a ficha vinculada.
- [x] **Crédito Completo (29/12/2026).** No Estúdio administrativo, a gaveta usa o histórico de \`GET ficha/{id}\` para separar o que falta de **Você Já Tem**. A cotação só inclui bases marcadas e mantém a finalidade. Quod avulsa custa R$ 2,99 provisórios. O resultado usa o total deduplicado pelo servidor e exibe protestos à parte. A lista de Consultas expande as bases do pedido.
- [x] **Crédito e Renda** lê o score separado do veredito das negativações. Escala, faixa, classe e valor presumido dependem da resposta original. A situação do CPF e o registro de óbito exigem as respectivas fontes no lote. A leitura de Vínculos e Crédito é individual para não misturar pessoas.
- `estudio-resultados.js` registra os moldes locais de `Processando` e `Resultado` com `EstudioTela.definir`. As interpolações são texto. Falha na leitura do detalhe ou molde ausente preserva o resultado genérico. Quando disponível, **Nova Consulta** atualiza o histórico da mesma pessoa e volta ao Escolher. **Abrir na Ficha** leva a `#perfil/{id}`. O corpo mantém o link para o lote completo. A entrada e a contagem acontecem uma vez e respeitam movimento reduzido.
- **Contatos** usa um radar neutro até o fim da consulta. A cronologia exige mais de uma cidade com data. “Visto em” informa a observação da fonte. Os contatos sem data vêm por último. São três por tipo, com cópia individual e expansão na gaveta. Uma negativa identifica a fonte e a data da consulta.
- [x] **Certidões** carimba cada folha quando a rede confirma a resposta e o detalhe traz o veredito. A tela destaca as positivas e separa negativas de indeterminadas. Validade, motivo e PDF só aparecem se a origem os fornecer. O pé oferece Nova Consulta e Abrir na Ficha. O comprovante é individual.
- [x] **Dívidas e Protestos** imprime uma linha por fonte respondida. O tempo mede a consulta na gaveta. Só o fim das respostas libera a soma. No resultado, a barra agrupa valores por credor e os cartões preservam cada ocorrência, inclusive as que não informam valor. Uma ausência explícita e datada na rede já permite exibir o resultado vazio.
- [x] **Bens** acende no mapa apenas as UFs com imóveis na resposta. A pesquisa prévia indica o vínculo do documento com a matrícula e exige conferir a titularidade atual. **Pedir** abre o Escolher de Ver Matrícula. Havendo várias, o seletor troca a matrícula e o cartório no formulário. A prévia de preço vem do servidor depois de validar o cartório. A cotação e a confirmação são individuais. Se o CNS não identificar a serventia, a pessoa completa os campos. Veículos em manutenção recebem um aviso.
- [x] **Matrícula do Imóvel** mantém a espera do cartório até a rede indicar o PDF definitivo. O resultado mostra a miniatura autenticada, o cartório, a data e os campos disponíveis. A leitura concluída na mesma conta acrescenta titulares, frações e ônus vigentes. **Ler a Matrícula Explicada** abre a leitura existente. Para uma nova leitura, a gaveta exige a confirmação do preço do serviço antes do único envio a `POST /app/matricula/leituras`. O acompanhamento usa GET e atualiza o detalhe ao terminar. **Abrir na Ficha** usa a ficha de origem ou a vinculada à consulta. O atalho sem ficha oferece a página do lote.
- [x] **Imóvel Rural** fica fora dos pacotes. A pessoa escolhe entre localizar parcelas no SIGEF pelo CPF ou CNPJ e informar códigos para CAR, demonstrativo, CCIR ou CAFIR. Cada preço vem da cotação. Consultar os detalhes de uma parcela exige nova confirmação. O desenho da espera é ilustrativo. No resultado, só a geometria do CAR gera o mapa. A gaveta lista cada parcela e só reúne o detalhe do SIGEF pelo mesmo identificador. O nome do titular depende de informação da fonte. **Sem Sobreposição** exige áreas explicitamente zeradas nas quatro categorias do demonstrativo. Se o lote encerrar com o CCIR na fila, a gaveta acompanha o pedido até receber o certificado.
- **Busca Nacional** mostra o progresso real, os tribunais com achados e a distribuição por ano informado, com papel e valor apenas quando explícitos e sem conflito no mesmo CNJ de um único alvo. A leitura de `consultas/lote/{id}` independe do status e respeita pelo menos cinco segundos entre inícios, incluindo a recarga e a última leitura. Os avulsos mantêm uma linha por fonte e grau durante a busca. Falhas e respostas inconclusivas ficam à parte. O total consolidado inclui processos contados sem detalhes. Só há cartões para processos listados, com os três primeiros na prévia.
- [x] O teste de Famílias só recarrega o Estúdio depois de esvaziar a gaveta. Nesse momento o resultado já visto saiu da sessão, enquanto a consulta em andamento pode ser retomada pela pílula. O intervalo entre leituras do detalhe é medido no navegador.
- **Testes de navegador** usam `tests/Feature/Investigacao/EstudioLoteTest.php` para obter os exemplos dos controllers com dados fictícios. `tests/Browser/estudio-amostras.mjs` gera os exemplos na worktree ou lê o JSON informado em `ESTUDIO_AMOSTRAS`. O navegador intercepta o envio antes do executor e acompanha os lotes de teste.

### Abertura de Consultas e histórico

A URL `#consultas/historico` pede a primeira página e as marcas que ela usa. `POST /app/investigacao/estudio/consultas/historico` inclui `indice` só quando solicitado. A pesquisa textual por fonte carrega o índice completo de nomes, grupos, tipos e marcas sob demanda, sem calcular ofertas. O mesmo conjunto de fontes visíveis alimenta a vitrine e o filtro. Ao alternar as abas de uma consulta em edição, a seleção fica preservada.

`GET /app/investigacao/estudio/consultas` mantém o contrato anterior sem parâmetros. `modo=lista` entrega a oferta e os requisitos necessários aos cartões, `modo=atalhos` calcula apenas as cinco fontes dos atalhos e `modo=indice` atende à pesquisa do histórico. O módulo dos atalhos e seus estilos chegam ao abrir a ação. Os exemplos esperam a primeira prévia. Depois que o módulo do catálogo chega, o Estúdio solicita em paralelo os estilos, as ofertas e a lista de fichas. Requisições de leitura iguais em andamento compartilham a resposta, inclusive ao sair e voltar antes do término. A tentativa seguinte a uma falha de importação usa uma nova URL para baixar o módulo. O aviso e o botão de nova tentativa ficam no centro da área de trabalho. A edição atualiza a cotação. O botão de confirmação executa somente a versão correspondente aos dados visíveis.

Na lista, o PostgreSQL projeta os campos de prévia, quantidades e indicações de comprovante. A classificação de cada fonte continua em `FichaPessoa`. O detalhe segue com a autorização da conta e o resultado completo. A vitrine usa o escopo `LeituraProcessos::durante` para reutilizar cadastros pelo ID do comprador. A cota visível vem da oferta da conta e cada orçamento continua sendo decidido pelo executor. A seleção por chave é compartilhada com a leitura de saúde dos relatórios. Os atalhos mantêm preço, marca e cota do comprador. Somente a saúde usa a projeção de disponibilidade e motivo. Não há cache persistente de preços.

<details>
<summary>Medições locais de Consultas e histórico em 20/12/2026</summary>

Sete execuções por combinação, em banco de teste da worktree, com 4, 40 e 100 casos e respectivamente 4, 120 e 500 resultados sintéticos. Medianas com cache da aplicação limpo e na repetição imediata. O tempo de PHP inclui SQL e o pico é o aumento de memória da requisição. Tamanhos sem compressão. As colunas de servidor comparam a leitura principal de cada tela, inclusive o índice de marcas na entrada direta do histórico. A primeira abertura também usa o HTML inicial e, em Consultas, a lista de fichas.

O Chromium reproduziu as respostas do Laravel em 1.440 px com a duração medida em cada rodada. A primeira interação foi estimada pela primeira pintura de um cartão de consulta ou de uma entrada do histórico. A coluna JS representa o tempo de script até esse ponto. Foram alternadas as versões, com limpeza de cache HTTP e armazenamento do navegador antes da abertura fria. As três escalas de dados compartilham a mesma quantidade de fontes disponíveis.

| Tela | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) | JS (ms) | Uso (ms) |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| Consultas | 4 | frio | 166 → 36 | 388,6 → 221,8 | 2210 → 2151 | 191,2 → 146,5 | 31,7 → 16,3 | 1133,3 → 933,0 |
| Consultas | 4 | quente | 162 → 32 | 317,9 → 219,7 | 2208 → 2148 | 191,2 → 146,5 | 26,2 → 20,4 | 831,0 → 640,0 |
| Consultas | 40 | frio | 166 → 36 | 260,8 → 216,5 | 2210 → 2151 | 191,2 → 146,5 | 32,6 → 19,3 | 1249,7 → 1215,3 |
| Consultas | 40 | quente | 162 → 32 | 273,7 → 202,6 | 2208 → 2148 | 191,2 → 146,5 | 27,4 → 24,1 | 922,8 → 949,0 |
| Consultas | 100 | frio | 166 → 36 | 665,4 → 455,3 | 2210 → 2151 | 191,2 → 146,5 | 46,1 → 40,0 | 1644,4 → 1383,5 |
| Consultas | 100 | quente | 162 → 32 | 438,7 → 406,7 | 2208 → 2148 | 191,2 → 146,5 | 42,1 → 31,9 | 1639,4 → 1090,3 |
| Histórico | 4 | frio | 82 → 15 | 345,7 → 41,1 | 1615 → 174 | 2,6 → 3,1 | 110,0 → 32,3 | 2271,7 → 620,6 |
| Histórico | 4 | quente | 78 → 15 | 366,0 → 35,7 | 1613 → 174 | 2,6 → 3,1 | 89,8 → 6,6 | 1786,5 → 448,7 |
| Histórico | 40 | frio | 82 → 15 | 232,9 → 52,1 | 1615 → 299 | 15,1 → 15,5 | 92,7 → 26,1 | 1463,9 → 692,8 |
| Histórico | 40 | quente | 78 → 15 | 217,4 → 42,5 | 1613 → 299 | 15,1 → 15,5 | 27,7 → 16,2 | 1216,0 → 344,9 |
| Histórico | 100 | frio | 82 → 15 | 526,0 → 88,5 | 1615 → 299 | 15,2 → 15,7 | 162,3 → 75,1 | 4812,5 → 1978,0 |
| Histórico | 100 | quente | 78 → 15 | 342,6 → 83,8 | 1613 → 299 | 15,2 → 15,7 | 144,4 → 59,5 | 3860,6 → 1390,6 |

Leituras complementares. A visualização dos atalhos usava a vitrine completa. As marcas da página e o índice para pesquisa textual eram baixados junto com a vitrine.

| Leitura | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) |
|---|---:|---|---:|---:|---:|---:|
| HTML inicial | 4 | frio | 153 → 39 | 197,1 → 55,2 | 782 → 372 | 7,2 → 7,4 |
| HTML inicial | 4 | quente | 134 → 20 | 143,2 → 29,2 | 782 → 372 | 7,2 → 7,4 |
| HTML inicial | 40 | frio | 153 → 39 | 105,2 → 51,4 | 782 → 372 | 7,2 → 7,4 |
| HTML inicial | 40 | quente | 134 → 20 | 87,6 → 20,7 | 782 → 372 | 7,2 → 7,4 |
| HTML inicial | 100 | frio | 153 → 39 | 101,6 → 35,5 | 782 → 372 | 7,2 → 7,4 |
| HTML inicial | 100 | quente | 134 → 20 | 82,1 → 24,2 | 782 → 372 | 7,2 → 7,4 |
| Fichas | 4 | frio | 15 → 14 | 60,5 → 40,4 | 277 → 166 | 2,1 |
| Fichas | 4 | quente | 15 → 14 | 38,3 → 39,1 | 277 → 166 | 2,1 |
| Fichas | 40 | frio | 15 → 14 | 43,6 → 38,9 | 1141 → 293 | 14,4 |
| Fichas | 40 | quente | 15 → 14 | 38,5 → 32,1 | 1141 → 293 | 14,4 |
| Fichas | 100 | frio | 15 → 14 | 89,1 → 117,2 | 1136 → 292 | 14,2 |
| Fichas | 100 | quente | 15 → 14 | 86,1 → 79,6 | 1136 → 292 | 14,2 |
| Histórico com vitrine aberta | 4 | frio | 82 → 15 | 345,7 → 21,9 | 1615 → 175 | 2,6 |
| Histórico com vitrine aberta | 4 | quente | 78 → 15 | 366,0 → 20,2 | 1613 → 175 | 2,6 |
| Histórico com vitrine aberta | 40 | frio | 82 → 15 | 232,9 → 74,2 | 1615 → 299 | 15,1 |
| Histórico com vitrine aberta | 40 | quente | 78 → 15 | 217,4 → 64,3 | 1613 → 299 | 15,1 |
| Histórico com vitrine aberta | 100 | frio | 82 → 15 | 526,0 → 63,9 | 1615 → 299 | 15,2 |
| Histórico com vitrine aberta | 100 | quente | 78 → 15 | 342,6 → 61,9 | 1613 → 299 | 15,2 |
| Filtro por fonte | 4 | frio | 82 → 15 | 303,2 → 52,9 | 1615 → 180 | 1,6 |
| Filtro por fonte | 4 | quente | 78 → 15 | 258,1 → 37,3 | 1613 → 180 | 1,6 |
| Filtro por fonte | 40 | frio | 82 → 15 | 306,6 → 77,8 | 1615 → 288 | 9,8 |
| Filtro por fonte | 40 | quente | 78 → 15 | 237,0 → 58,0 | 1613 → 288 | 9,8 |
| Filtro por fonte | 100 | frio | 82 → 15 | 444,7 → 114,5 | 1615 → 288 | 10,0 |
| Filtro por fonte | 100 | quente | 78 → 15 | 418,9 → 97,6 | 1613 → 288 | 10,0 |
| Atalhos | 4 | frio | 166 → 29 | 388,6 → 35,4 | 2210 → 224 | 191,2 → 3,0 |
| Atalhos | 4 | quente | 162 → 29 | 317,9 → 32,2 | 2208 → 224 | 191,2 → 3,0 |
| Atalhos | 40 | frio | 166 → 29 | 260,8 → 53,6 | 2210 → 224 | 191,2 → 3,0 |
| Atalhos | 40 | quente | 162 → 29 | 273,7 → 51,3 | 2208 → 224 | 191,2 → 3,0 |
| Atalhos | 100 | frio | 166 → 29 | 665,4 → 59,5 | 2210 → 224 | 191,2 → 3,0 |
| Atalhos | 100 | quente | 162 → 29 | 438,7 → 52,3 | 2208 → 224 | 191,2 → 3,0 |
| Índice da busca | 4 | frio | — → 7 | — → 20,6 | — → 562 | — → 86,4 |
| Índice da busca | 4 | quente | — → 7 | — → 16,5 | — → 562 | — → 86,4 |
| Índice da busca | 40 | frio | — → 7 | — → 33,5 | — → 562 | — → 86,4 |
| Índice da busca | 40 | quente | — → 7 | — → 31,4 | — → 562 | — → 86,4 |
| Índice da busca | 100 | frio | — → 7 | — → 36,0 | — → 562 | — → 86,4 |
| Índice da busca | 100 | quente | — → 7 | — → 30,9 | — → 562 | — → 86,4 |

Na entrada direta do histórico, a estimativa até a primeira interação caiu entre 53% e 75%. No porte maior, o pico adicional da leitura caiu de 1.613 para 299 KiB com cache quente. O resumo das marcas acrescenta cerca de 0,5 KiB à primeira página e evita requisitar toda a oferta. O contrato de detalhe continua trazendo o resultado completo quando o usuário o abre.

Em Consultas, cinco dos seis cenários melhoraram. Com 40 casos e cache quente a mediana aumentou 2,8%, dentro do limite de 5% da tela. A leitura auxiliar de fichas com 100 casos a frio passou de 89,1 para 117,2 ms. Ela ocorre em paralelo à oferta de 455,3 ms. Os quatro cenários menores dessa leitura ficaram entre 32,1 e 40,4 ms.

As medições são locais e sensíveis à disputa por CPU. Antes do reaproveitamento dos cadastros de preço, uma rodada de Consultas a frio havia registrado 1.041,3 → 1.248,1 ms com 40 casos e 1.057,1 → 1.457,7 ms com 100. Na série da tabela, o navegador excedeu 60 segundos em uma abertura do histórico da versão anterior com 100 casos. O par interrompido foi repetido. As medições completas continuam com sete observações por versão e cenário. Nenhuma chamada ao provedor foi necessária.

</details>

### Log de progresso

- [x] 02/01/2027 | **Homônimos com a data de nascimento.** Cada pessoa da lista mostra a data ao lado da idade, e o botão agora é **Escolher**. Vale em Adicionar Alvo e na ficha sem CPF.
- [x] 02/01/2027 | **Nenhuma Destas nos homônimos de Adicionar Alvo.** Se ninguém da lista é a pessoa, o botão do rodapé fecha a lista e libera digitar o CPF ou criar a ficha sem ele, sem nova busca nem custo. Antes, criar ficava travado.
- [x] 02/01/2027 | **Só Tem o CPF? em Adicionar Alvo.** O atalho segue a mesma liberação da busca pelo nome e respeita a restrição da fonte por conta.
- [x] 02/01/2027 | **Completar Bens no celular.** O preço A Partir de pode quebrar linha. O selo Recomendada fica inteiro na coluna do nome.
- 01/01/2027 | Caso sem Resumo: a tela `#resumo/{id}`, as rotas dela, `LeituraDoCaso` e `RastroDoCaso` foram apagados, e o valor da dívida saiu junto (nenhum caso o usava). O quadro ganhou Mais Ações, restritas com ícone que abrem a gaveta, as consultas da Ficha em cada categoria e gaveta que não mexe a tela. Ao abrir uma categoria pelo quadro, a gaveta lê o estado do endereço mais recente (`lerEstado`), porque a rede do caso não traz a região. Provas em `estudio-quadro.mjs`, `estudio-portas.mjs`, `estudio-casos.mjs` e `estudio-alvo-caso.mjs`.
- 2026-12-30. A vitrine autenticada mostra as consultas sem liberação com **Restrita** e **Pedir Acesso**. O controle por fonte fica em **Admin › Fontes**, com decisão auditada em `comercial_parametros` e liberação individual na ficha do cliente.

- 29/12/2026: Tarefas e Equipe abrem em uma gaveta só no Estúdio (criar, comentar, concluir; papel, acesso, limite, convite). O Histórico separa Em Andamento, Prontas e Sem Resposta e busca pelo número do pedido. O Perfil traz Seus Dados em gaveta. A Chave do Processo e os Processos Ligados ficam na aba Dados. Ainda abrem a tela antiga: certificado A1, grupos e limites do Monitoramento, renovação de certidões e contratação de Partes Vigiadas.
- 2026-12-29. Ficha, Quadro, Consultas e Resumo do Caso leem o crédito pelo mesmo contrato, com o total informado pelo bureau e distinção entre Nada Consta e Não Informado.

- 2026-12-29. Resultado (gaveta e página) com o menu de três pontos comum (`acoesEstudio`) no lugar do "Mais" próprio. Os movimentos passam a ser os da gaveta (`gaveta-surge`, `gaveta-passo`, `gaveta-veu`) com os tempos `--mov-*`; na página eles não rodavam, porque `--entra` só existe na gaveta.
- 2026-12-29. Resultado de crédito passa a mostrar as negativações do bureau (credor, valor, débito, inclusão, base), com o total no título. Antes a tela só trazia o score, e uma resposta com negativação e sem score aparecia como "Nada Consta". Contrato: `credito.negativacoes` em `FamiliasLoteEstudio`.
- 2026-12-29. Resultado da consulta em página própria: `#resultado/{id}` (ou `/{chave da pessoa}`), pelo item "Abrir em Tela Cheia" do menu Mais da gaveta ou por "Copiar Link". Mesmo código da gaveta (`estudio-resultado.js`, `lugarGaveta` e `lugarPagina`). No computador, a lista de categorias fica parada e a categoria aberta rola ao lado; abre na primeira que pede atenção, ou em Bens, ou na primeira que encontrou algo. Categoria com mais de 6 fontes ganha busca e filtro por resposta. As fontes abrem na gaveta por cima da página. Consulta em andamento segue na gaveta.
- 2026-12-29. Resultado na gaveta usa o selo único do Estúdio (`seloValor`, em `estudio-identidade.js`) na linha da categoria, nas fontes, nos itens e no detalhe. Contagem, como "1 Imóvel", vai no selo azul, como na ficha. "Em Andamento" passa a dizer "Consultando". O selo próprio da tela saiu.
- 2026-12-28. Resultado da consulta por categoria. Uma linha por categoria consultada, com o valor em texto ("R$ 1.647,06", "3 Processos", "1 de 2"), que abre no lugar com as fontes, o mapa de Bens e o Próximo Passo da categoria. "Ver as 24 Empresas" abre a lista com busca e filtros. Saíram a frase de conclusão, os quadros de Dívidas e Bens, a barra de cobertura e a lista de Pontos de Atenção. Falha ou pendência nunca vira "Nada Consta" nem "Nenhum". A linha é `categoriasEstudio.linha` (`estudio-familias.js`, classes `.odCat*` em `estudio-base.css`), a mesma da ficha.
- 28/12/2026 | Consultando Processos ganhou plenário, pilha de tribunais e total da busca, com leitura por pesquisa e retomada pela gaveta.

- 2026-12-28: Minha Conta no Estúdio fecha as lacunas do desenho. Perfil com selo do CPF só por conferência da Receita já gravada na conta, chips nas linhas e resumo dos aparelhos; Saldo com trilha e rodapé na gaveta de depósito, relógio da cota, "Fora da Cota" e "Renova em" no plano e linhas da cota no extrato ([design system](../../plataforma/design-system/README.md#minha-conta-no-estúdio)).
- 2026-12-27. Início, Casos, Resumo e Consultas usam os controles compartilhados. As abas Resumo e Quadro ganharam ícone e traço na vista ativa.

- 27/12/2026 | [x] Resumo do Caso com prévias por informação inteira, fontes curtas, selo Novo nos chips e faixa de 3 px na Linha do Tempo. A prova de navegador verifica cortes e pontos decorativos no Resumo e na gaveta nos dois temas.
- 27/12/2026 | [x] Conclusão e Rastro empilham título e detalhe na mesma coluna. Cada bloco reserva apenas as faixas que usa. Os selos têm informação própria e os cartões mostram dinheiro com R$ e centavos.
- 27/12/2026 | [x] Resumo do Caso com linhas de 72/96 px e espaço reservado para fato, detalhe, fonte e selos. Perguntas, números e títulos curtos são exibidos por inteiro. A prova visual usa o JSON gerado por Pest e verifica 1440, 768 e 390 px nos dois temas.
- 27/12/2026 | [x] Resumo do Caso com linhas de dado de 64/88 px, cartões de 88 px e chips de 44 px. A gaveta de pergunta reúne o alcance, a ação de ampliação ou a espera, e as fontes com linhas de 72 px. A prévia compacta da conclusão e da linha do tempo preserva o texto inteiro na gaveta. Medidas conferidas em `tests/Browser/estudio-resumo-uniforme.mjs`.

- 26/12/2026 | [x] O Resumo recebe `leitura.rastro`, em ordem decrescente: `{tipo, titulo, meta, quem, quando, prova, selo}`. O autor só aparece para membros atuais da conta. O histórico usa datas gravadas e as novas ações do caso ficam na retenção longa da trilha. As pessoas encontradas pela rede entram sem atribuição à pessoa que abriu a tela. O evento de matrícula usa a conclusão gravada pela leitura e o vínculo explícito com aquele caso. `pistas[].indicio` considera os apoios comerciais deste caso. Comparar Fontes mostra os apoios por pessoa, com data e acesso ao resultado quando disponível.
- 2026-12-26. Resultado por pessoa na gaveta do Estúdio. A manchete distingue pontos de atenção de bens, mostra a cobertura por fonte e atualiza a chegada de documentos com a gaveta aberta. A visão do lote permite buscar por nome ou documento e abrir o recorte de cada pessoa. As famílias são as mesmas do Consultando, e os selos são os mesmos do Resumo do Caso. Na gaveta de uma pessoa, a exportação inclui apenas o seu recorte. A página antiga tem acesso explícito com `?antiga=1`.

- 25/12/2026 | Consultando canônico com família pela rede, sequência nas gavetas e jornada do cartório da Matrícula. Os desenhos compartilhados ficam em `public/js/estudio-alvo-ilustracoes.js`. [PR #855](https://github.com/felipe-daige/oficialdata/pull/855)
- 25/12/2026 | Resumo do Caso, tela nova e portas de entrada: a tela (conclusão, perguntas com gaveta, linha do tempo, pistas, rastro e anotações) abre por Casos (⋯, **Abrir Resumo**, tecla R), pela aba **Resumo** da Ficha (com seletor quando a pessoa está em dois casos ou mais), por **Ver Resumo** em Pessoas e pelas abas Resumo e Quadro do Quadro. `estudio/lista?modo=lista` devolve `casos_lista` por pessoa, `estudio/ficha/{id}` devolve `casos` e a lista paginada de casos devolve `tarefa`. Testes em `EstudioTest.php`, `EstudioCasosTest.php` e `tests/Browser/estudio-portas.mjs`.
- 25/12/2026 | Resumo do Caso, revisão final: zero do Risco só fica verde com todas as fontes da família respondidas (conta a falha sem bloco, de `_fontes_erro`), Onde Citar diz Sem Resposta, os bens trazem `livre` e `matricula_lida`, e o ônus é um só por imóvel (matrícula, ordem do cartório e cidade).
- 25/12/2026 | Resumo do Caso, leitura no servidor: `GET estudio/resumo/{id}?leitura=1` devolve a chave `leitura` (a do [Dossiê do Caso](../../plataforma/pdf.md#dossiê-do-caso), por `LeituraDoCaso`; `null` no caso sem CPF ou CNPJ), `GET estudio/resumo/{id}/linha` traz todos os fatos e `PATCH estudio/caso/{id}` aceita `valor_divida` em centavos. As duas leituras trazem `provas` (por resultado citado, o lote que o abre e o documento de quem é). O Resultado Novo passa a ser por pessoa (`layout.visto.{ator}`, com o `visto_em` antigo como reserva). A tela nova vem em seguida. Testes em `EstudioCasosTest.php`.
- 24/12/2026 | `GET estudio/lista?modo=recentes` saiu: sem uso desde o Início novo (#807), que lê os casos por `GET estudio/inicio`. Rótulo da cota (`ContadorCota`) e textos da Clara e de Relatórios trocam " · " por vírgula.
- 24/12/2026 | Ficha, fichas da consulta e acervo leem pela pessoa (pessoa_id), com os resultados ainda filtrados pela conta do lote; depende do pessoas:absorver-legado rodado.
- 24/12/2026 | Consultas sem o quadro cru ao chegar: o catálogo vive num Shadow DOM e as folhas do `#catalogTemplate` não seguram a pintura, então por um quadro o avatar de Pessoas e Empresas, a seta e os botões apareciam enormes e sem estilo. `estudioConsultas.show` agora deixa a `.surface` com `visibility: hidden` até as folhas carregarem; os dados já começam a vir ao mesmo tempo. Teste em `tests/Browser/estudio-consultas.mjs` (segura `estudio-catalogo.css` na primeira montagem); quadros reais em 1440 e 390 px nos dois temas.
- 24/12/2026 | Casos: um clique e um destino. A linha abre o Quadro, a pessoa abre a Ficha, e Ver Ficha e Ver Quadro ficam fixos no fim; saíram o menu, o próximo passo, o custo, a leitura do catálogo e a consulta pela lista. O servidor manda `pessoas` (subselect único da página) e `ultimo_achado.chave`. Testes em `EstudioCasosTest.php` e `tests/Browser/estudio-casos.mjs`; capturas reais em 1280 e 390 px nos dois temas.
- 23/12/2026 | Nó principal do quadro com o nome da pessoa. O grafo só achava o nome no cadastro da conta (cliente ou participante) e na Receita; o nome informado na gaveta ou no cadastro avulso fica só na ficha (`pessoas.nome`), e o quadro mostrava o CPF. `AcervoInvestigativo::atualizar` agora completa com o nome da ficha a pessoa que o grafo deixou só com o documento (o documento segue embaixo), depois de gravar as relações, para não mudar a evidência já guardada. Vale para os casos antigos sem migração. A arte do Início lia `paths.pessoa` e `paths.empresa`, que saíram do mapa de ícones em 20/12, e gerava `<path d="undefined">`; ela passa a usar `identidadeEstudio.desenho()`. Testes em `EstudioTest.php` e o erro de console no `estudio-pessoas.mjs`.
- 23/12/2026 | Gaveta única de Adicionar para Novo Caso, Buscar, Adicionar Alvo e No Caso. Saem o formulário antigo de Novo Caso, os chips de motivo do cadastro avulso e o Consultar Direto da busca. Testes em `EstudioGavetaUnicaTest.php`; capturas reais em 1440 e 390 px nos dois temas com a busca paga simulada no navegador.
- 30/12/2026 | Partículas da gaveta de Adicionar mais fluidas: a troca de alvo mantém o embalo (`EMBALO`), a cena seguinte começa antes de as partículas pararem, elas se espalham sem cruzar o quadro, e balanço e transparência mudam aos poucos. Vale para todos os passos da gaveta.
- 30/12/2026 | Descobrir (nome, CPF, titular, dono) na gaveta de Adicionar ganha contorno azul, relevo e afundamento ao clicar. O nome tem ícone próprio (`nome`, em `estudio-identidade.js`), diferente do cartão do CPF.
- 23/12/2026 | Partículas da gaveta de Adicionar em `public/js/estudio-particulas.js`: `EstudioParticulas.montar(canvas)` devolve `sinal({modo, tipo, texto, nome, idades})` e `parar()`. É o porte da animação aprovada, com as cores dos tokens do Estúdio, pausa fora da tela e com a aba escondida, dpr até 2 e cena parada com movimento reduzido. Por ora só é carregado no Estúdio; a gaveta liga no PR seguinte.
- 23/12/2026 | A ficha do alvo entra no caso na criação, também pela Investigação (`POST /app/investigacao`) e pela promoção de um alvo por nome. Antes só a abertura no Estúdio gravava `investigacao_pessoa`, e 120 dos 126 casos por documento ficaram sem a pessoa. A cotação do cartório pedida pelo quadro sai depois do commit: a trava do job único no cache do Postgres abortava a abertura com 500 (caso 6, 22/12). Testes em `EstudioTest.php`.
- 23/12/2026 | Gaveta de tamanho único: as versões "menor" (420 px) e "média" tinham a altura do conteúdo e abriam como um cartão curto no alto da tela, além de mudar de tamanho entre um passo e outro. Agora todas têm 560 px e a altura da tela, como a gaveta da Ficha (`conferirGaveta` mede largura e altura em todas as suítes).
- 23/12/2026 | Completar Ficha na ficha da pessoa: botão no topo, atalhos Tudo que Falta, Só na Cota e Nenhum, bloco No Cartório desmarcado com uma UF por pedido, envio único e Próximo Passo das matrículas quando o cartório responde por último (`tests/Browser/estudio-completar-ficha.mjs`).

- 27/12/2026 | Assunto novo não cai mais em cima de um cartão arrastado no Quadro. `estudio-quadro.mjs` confere que nenhum cartão se sobrepõe.
- 27/12/2026 | Processos, Dívidas e Protestos, Certidões e Crédito e Renda chegam ao Quadro com movimento, sem pulo do enquadramento. `estudio-quadro.mjs` mede a chegada quadro a quadro.
- 27/12/2026 | A gaveta não carrega mais duas vezes em Ver Matrícula, Pesquisa Prévia e Resultado. `estudio-gaveta-uma-vez.mjs` conta as entradas do selo e do passo nos atalhos do Início com a rede lenta.
- 01/01/2027 | A espera do Quadro não desenha mais cartões em caso novo: só a pessoa no centro. `estudio-quadro.mjs` confere a primeira abertura e a volta.
- 27/12/2026 | Quadro e Resumo do Caso com abertura própria, no lugar de "Abrindo acervo…" e "Abrindo caso…". `estudio-quadro.mjs` e `estudio-resumo-uniforme.mjs` conferem a espera e a posição ao chegar o caso.
- 27/12/2026 | Esqueleto único em toda gaveta do Estúdio, Processos incluído, com o cabeçalho em barra quando o título ainda não existe. Os atalhos diretos (Matrícula, Placa, Telefone, E-mail) abriam só depois de baixar o módulo; agora abrem no clique. Saem os desenhos por tela e as esperas em texto do Quadro, da ficha e da Linha do Tempo. `estudio-gaveta-uma-vez.mjs` confere a abertura antes da rede e o cabeçalho. Largura, cabeçalho e margens são os mesmos em toda gaveta (560 px no computador, tela inteira até 760 px): saem os 440 px da Nova Consulta e o cabeçalho compacto dela, de Adicionar e de Processos.
- 23/12/2026 | Gaveta na hora: esqueleto no clique, leituras juntas e guardadas por pessoa, preço por último e `Server-Timing` nas leituras da gaveta e na cotação. Com 400 ms por leitura e o motivo do caso escolhido, a lista passou de 0,93 s para 0,52 s, o preço de 1,66 s para 0,96 s e o preço da segunda categoria da mesma pessoa de 1,20 s para 0,48 s, sem ler de novo a ficha, o catálogo nem o cadastro (`tests/Browser/estudio-gaveta-ficha.mjs`).

- 22/12/2026 | Consultas, Próximo Passo e Relatórios do Estúdio usam a ponte para confirmar o vínculo com a pessoa. A sugestão, a retomada do pacote e a reabertura de uma parcela do SIGEF mantêm o caso. Outro titular da matrícula exige confirmação própria e não herda o caso da pessoa de origem.

- 22/12/2026 | A ponte guarda o cadastro da consulta na pessoa e acompanha a consolidação pelo gatilho de identidade.

- 22/12/2026 | O Estúdio atualiza o consumo por tipo e o saldo do menu após a consulta. O painel usa o mesmo relógio da gaveta.
- 22/12/2026 | Relógio de cota nas confirmações do Estúdio com horário informado pelo servidor.

- 22/12/2026 | Rodapé de preço compartilhado. `estudio-rodape-preco.mjs` cobre as oito apresentações e a nova cotação após retirar uma fonte.

- 22/12/2026 | Próximo Passo ganhou sugestões para titulares da matrícula, documentos rurais na fila, sócios em comum e renda presumida.

- 22/12/2026 | Ver Imóvel Rural ganhou cotação por fonte, parcelas do SIGEF, mapa do CAR e atualização do CCIR na gaveta.

- 22/12/2026 | A matrícula passou a exibir o PDF e a leitura na gaveta. O teste cobre confirmação, clique duplo, retomada, estorno e isolamento entre contas.

- 22/12/2026 | Detalhes de Monitoramento com as ocorrências vistas e as ações da assinatura. A edição continua na carteira padrão até a ligação à nova contratação.

- 22/12/2026 | Monitoramento com indicadores, avisos por ocorrência, filtros e busca por nome, CPF ou CNPJ.

- 22/12/2026 | Pessoas e Resumo exibem os alvos guardados com acesso à consulta e à ficha do dono confirmado.

- 22/12/2026 | A gaveta oferece Adicionar junto à consulta e reabre a matrícula com o município e o cartório originais.

- 22/12/2026 | O Estúdio registra cinco tipos de alvo sem documento por conta e aproveita a identificação do dono nas consultas do acervo.

- 22/12/2026 | O título de imóveis distingue mulher, homem, empresa e ficha sem sexo informado. A confirmação de inclusão identifica a ficha pelo primeiro nome.

- 22/12/2026 | `estudio-componentes.mjs` verifica textos visíveis no Início, Pessoas, Ficha, Quadro, Processos, OAB e Alertas, Consultas e na gaveta de resultado.

- 22/12/2026 | O resumo do pacote abre Vínculos e Crédito e Renda com os detalhes por fonte integrados no #729.

- 22/12/2026 | Próximo Passo em cobrança distingue mulher, homem, empresa e ficha sem sexo informado. Os quatro cenários usam o documento da ficha e o valor do processo.

- 22/12/2026 | Resumo do pacote reúne os achados, a abertura de cada resultado e as sugestões de Próximo Passo na mesma gaveta.

- 22/12/2026 | Consultando acompanha as famílias do pacote na mesma gaveta, inclusive quando a Busca Nacional recebe outro ID.

- 22/12/2026 | Próximo Passo usa o histórico e a cotação de Escolher nos resultados de Onde Encontrar, Processos, Certidões, Dívidas e Protestos e Bens.

- 22/12/2026 | O detalhe autorizado do lote ganhou Vínculos e Crédito e Renda com dados por fonte, sem nova consulta ou cobrança.

- 22/12/2026 | A ficha usa o motivo do caso escolhido no pacote e nas linhas. Trocar altera apenas a consulta em edição.

- 22/12/2026 | A gaveta monta o pacote, exclui famílias já consultadas e confirma o valor da seleção em um pedido.

- 22/12/2026 | A ficha abre Nova Consulta com quatro cartões de motivo e mantém as consultas avulsas em Outro.

- 22/12/2026 | O Acervo usa o corpo da gaveta aberta para carregar Emolumentos e rolar a lista de fichas. O teste de navegador simula uma resposta 503 e confere o valor da certidão após a nova tentativa.

- 22/12/2026 | Começar mantém os campos de criação e a finalidade exigida para CPF novo. O CNPJ usa a razão social e a situação já salvas no cadastro da própria conta. A prévia não registra vínculos nem executa consultas.

- 22/12/2026 | No resumo do Caso, Registrar conserva os limites de 10.000 e 140 caracteres, a revisão e o PUT do layout. Comparar Fontes, Emolumentos e Escolher Ficha Existente usavam a mesma janela do Acervo e passam pela gaveta compartilhada.

- 22/12/2026 | No Quadro, a busca leva aos detalhes, ao histórico ou a Adicionar ao Caso. Voltar preserva a busca e Esc devolve o foco ao botão de origem.

- 22/12/2026 | Documentos e Monitoramento com conteúdo sob demanda na gaveta menor. Testes com upload, download de dois arquivos, envio único, validação e recuperação após erro.

- 22/12/2026 | Ficha com índice, fontes do nome e registro na gaveta menor. O catálogo preserva os filtros ao voltar de uma fonte. O teste de navegador verifica foco, confirmação e desfazer.

- 22/12/2026 | A pílula reúne as consultas na gaveta menor e mantém o foco durante atualizações. A suíte `estudio-consultando-estados` cobre os cinco estados e o retorno ao resultado completo.

- 22/12/2026 | A tela simples de resultado vazio diferencia resposta sem dados e quantidade desconhecida. A suíte verifica comprovante, vínculo e edição da nota no caso.

- 22/12/2026 | A gaveta acompanha a emissão de cartório. Os exemplos verificam uma certidão com previsão e uma visualização de matrícula sem prazo.

- 22/12/2026 | O Estúdio mantém a consulta parcial em acompanhamento. Os testes reproduzem o reteste com uma pendência do banco de exemplos em Processos e Certidões.

- 22/12/2026 | Escolher trata cota esgotada, saldo insuficiente e dados faltantes na própria gaveta. A suíte de Famílias cobre Pix, retirada de fonte, campos trazidos da ficha e bloqueio de envio enquanto faltam dados.

- 22/12/2026 | O rodapé de Escolher separa cota e saldo. Testes cobrem seleção mista, mais de um eixo, preço confirmado, ausência de cota e limite de altura da folha.

- 22/12/2026 | Adicionar Alvo usa o tamanho `medio`. A ficha mantém três cartões por linha e a empresa mostra quatro consultas em duas colunas. Trazer os Sócios separa as fichas novas das existentes e omite os grupos vazios.

- 24/12/2026 | [Lista de Casos](#lista-de-casos), segunda entrega: busca pelo que foi achado, Responsável e Meus Casos, Arquivar com Desfazer e aviso de caso repetido na gaveta. `EstudioCasosTest` e `EstudioGavetaUnicaTest` cobrem isolamento entre contas, uma leitura por página e as marcas preservadas ao salvar. `estudio-casos.mjs` confere os quatro itens em 390, 1280 e 1440 px nos dois temas.

- 22/12/2026 | [Lista de Casos](#lista-de-casos) com achados, situação e próximo passo. `EstudioCasosTest` cobre isolamento, consultas em lote, leitura e revisão. `estudio-casos.mjs` verifica os destinos, o teclado, a atualização por lote, os vazios e a altura da prévia nos dois temas.

- 21/12/2026 | [x] O quadro identifica celular e fixo no cartão e na gaveta de Telefones. O teste cobre também números incompletos, a prioridade da fonte e as cores nos dois temas.

- 22/12/2026 | `EstudioLoteTest` verifica os três blocos adicionais, as respostas vazias, a soma dos valores e o isolamento por conta.

- 22/12/2026 | [x] `estudio-gaveta-ficha.mjs` confere o lote de protestos reaberto pelo histórico, a fonte e a data da resposta vazia após nova tentativa, o rodapé de Dívidas e uma única gaveta aberta.

- 22/12/2026 | [x] `estudio-casos.mjs` usa o status e o detalhe dos controllers para conferir as duas leituras do lote 991, no andamento e na conclusão, inclusive na segunda página da lista.

- 22/12/2026 | `estudio-familias-telas.mjs` valida a emissão, o alerta, os links autenticados, o resultado vazio e doze certidões em dois tamanhos e temas.

- 22/12/2026 | A suíte de telas confere o primeiro subtotal, a soma final, a proporção por credor, fontes sem débito e quinze dívidas com valor ausente em uma delas.

- 22/12/2026 | Bens recebeu mapa, empresas, histórico veicular e abertura do Escolher. A suíte confere vinte imóveis, a troca de cartório, a cotação individual e a ausência de execução ao pedir.

- 21/12/2026 | Famílias aguarda o fechamento completo antes de retomar outro lote e exige uma única pílula no estado esperado. Rotas de status e de detalhe precisam corresponder ao lote em teste.

- 21/12/2026 | `estudio-esqueleto.test.mjs` verifica os tempos, erros e descartes. `tests/Browser/estudio-esqueleto.mjs` compara a altura dos blocos em 1440 e 390 px nos dois temas, com dados fictícios e respostas retidas. Confere também a abertura de Consultas em 820 px, a altura de dois resultados em 390 e 820 px e os textos visíveis das seis prévias contra as páginas renderizadas pelo Blade.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) ganhou a busca do topo, com recentes, abertura pelo teclado e acesso direto aos objetivos. Testes de navegador com rotas simuladas em dois temas e dois tamanhos de tela.

- 22/12/2026 | [Adicionar Alvo](#adicionar-alvo) permite desfazer no caso original. `EstudioAlvoTest` cobre as proteções e `estudio-alvo-caso.mjs` envia o cadastro e a exclusão ao Laravel da worktree.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) passou a preencher [Relatórios](../relatorios/README.md#relatórios-no-estúdio) com a ficha escolhida ou com os dados do cartório. O teste de navegador compara o acesso pelo Estúdio com a tela comum.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) atualiza o caso aberto. As fichas do caderno ficam selecionáveis sem criar relações na rede. A tela só retira uma ficha se o servidor confirmar a exclusão.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) emite `estudio:alvo-adicionado` e `estudio:alvo-desfeito` após a confirmação do servidor. Com `aoUsar`, devolve uma pessoa, empresa ou matrícula sem abrir consultas.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) passou a aproveitar o texto das buscas e os documentos dos resultados. A ficha parcial fica sem botão de inclusão.

- 21/12/2026 | [Colar Vários](#adicionar-alvo) na gaveta com até 500 entradas antes de retirar repetições e revisão dos quatro grupos.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) ganhou a gaveta com oito tipos. O navegador simula o cadastro, o preço do CNJ, os atalhos com motivo e o desfazer.

- 21/12/2026 | Chromium em 320, 390, 820 e 1440 px nos dois temas. O teste do quadro cobre a transição entre 760 e 761 px, pinça nativa, fechamento pela alça, troca de pessoa, filiação sem CPF e a trilha de um processo.

- 21/12/2026 | Quadro com lote fictício em segundo plano. A pílula e o cartão recebem o mesmo estado, com uma atualização do caso no fim. Movimento reduzido desativa o pulso, o traçado animado e a barra.

- 21/12/2026 | Gaveta do quadro verificada com duas pessoas, troca de assunto durante a leitura da ficha, marcas persistentes e retorno ao resumo. A busca do quadro inclui CPF, CNPJ, contatos, fontes e resultados.

- 21/12/2026 | `tests/Browser/estudio-quadro.mjs` verifica 17 endereços em um cartão, fontes repetidas, parentesco, matrícula e posição após recarregar.

- 21/12/2026 | Quadro testado com uma PF e uma PJ no mesmo caso. O navegador confere o documento escolhido, o histórico e a pista nos temas claro e escuro, em desktop e celular.

- 21/12/2026 | A ficha usa a gaveta para consultar e ler lotes. `tests/Browser/estudio-gaveta-ficha.mjs` cobre PF e PJ, seleção regional, preço, confirmação, pílula e atualização da ficha com respostas simuladas.

- 21/12/2026 | Entrada por pessoa e leitura do lote salvo. Suítes de famílias e gaveta conferidas no Chromium com dados fictícios e envio simulado.

- 21/12/2026 | Ficha com contatos por campo, data por fonte e pistas de compartilhamento. O Pest cobre a resposta de endereços e o navegador verifica as duas identidades, a filiação e as cores nos dois temas.

- 21/12/2026 | Ícones do acervo, quadro, catálogo, gavetas, Processos e painéis usam os quatro tokens de tema. Os testes comparam cores calculadas no navegador.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) respeita a pontuação de CPF e telefone, salva CPFs ambíguos no lote com aviso e permite desfazer por 15 minutos.

- 21/12/2026 | [Adicionar Alvo](#adicionar-alvo) com paridade PHP e JS, lote de 500 documentos, conferência gratuita de CNJ e desfazer condicionado ao uso da ficha. Concorrência comprovada no cadastro avulso e em lote.

- 21/12/2026 | Contatos e Processos na gaveta. Cobertos retorno pela pílula, 40 endereços, 60 processos, negativas, falhas parciais e indisponibilidade do detalhe com dados fictícios em 1440 e 390 px.

- 21/12/2026 | Início por família e pesquisa menor. Testados os dez pontos de entrada, a ficha nova, a recuperação do envio, a seleção exclusiva de tribunais e o retorno da Quod com e sem estado.

- 21/12/2026 | Servidor da gaveta por família com testes de quantidade, catálogo, isolamento por conta, andamento e paridade com o total da Busca Nacional.

- 21/12/2026 | PR #673 revisado com os tokens do design system e a reconexão. A suíte da gaveta reproduz o formato atual de `/status` sem confundir fichas com achados e cobre as quantidades previstas para o PR 2. Resultado e Falha conferidos em 1440 × 900 e 390 × 844 nos dois temas, com execução e status simulados.

- 20/12/2026 — Validados resumo, atualização de ligações, edições concorrentes, paginação e movimentação do quadro. Com 95 fichas, a abertura do quadro usou 37 consultas SQL e a leitura do resumo usou 8. [Medições e limites](#abertura-do-acervo).

- 20/12/2026 — Em `tests/Browser/estudio-selecao.mjs`, conferidos os selos nos dois temas, a cobrança após o limite e a reordenação de um destaque que ficou indisponível com a lista aberta.

- 20/12/2026 — Carga de Pessoas verificada em `EstudioTest.php` e `tests/Browser/estudio-pessoas.mjs`. Com 500 resultados e 100 casos sintéticos, a primeira página passou de 29.480 para 6.398 bytes de JSON e a segunda sincronização de 6 para 1 requisição. No Chromium, em sete aberturas alternadas por versão com respostas simuladas de 120 ms por lote e 35 ms pela lista, a mediana até a primeira ficha passou de 1.246 para 405 ms em 390 px e de 1.108 para 393 ms em 1.440 px.

- 20/12/2026 — Validada a ordem do foco do plano para o perfil e a saída. No celular, Tab após **Sair** volta ao início do menu.

- 20/12/2026 — O resumo do plano usa números alinhados e tons neutros. Em uma busca por nome simulada, só o saldo de especiais mudou, de 123 para 122. O link para o saldo funcionou por toque e teclado.

- 20/12/2026 — Conferidos o Estúdio e o painel nos dois temas. O Raio-X reserva primeiro o lote e confirma a Busca Nacional em separado. As buscas diretas devolvem o contador atualizado e recusam cobrança acima do valor confirmado.

- 20/12/2026 — Testados consumo parcial de especiais, estorno, troca de ciclo, esgotamento e limite antecipado do teste. No Comercial, as 150 especiais do ciclo são independentes das 175 consultas e dos 8 atos diários.

- 20/12/2026 — Conferidos no Chromium o acesso às ações da ficha e o retorno ao perfil de origem com a busca preservada, nos dois temas em desktop e celular.

- 20/12/2026 — Teste de Casos em Chromium com nome de 120 caracteres e busca pelo trecho oculto, nos dois temas em 320, 390, 820 e 1440 px.

- 20/12/2026 — Alinhamento e navegação verificados no Chromium em seis larguras nos temas claro e escuro, com casos sintéticos com e sem ficha.

- 20/12/2026 — Navegação de Casos verificada no Chromium com dados sintéticos nos dois temas. Pest cobre a abertura local sem criar ficha para a raiz provisória.

- 20/12/2026 — O cabeçalho reúne as fontes do nome sem repetir o campo em Dados pessoais. Divergências permanecem visíveis.

- 20/12/2026 — Removidas repetições em Parentes e corrigido o estado visual de negativas de protestos nacionais.

- 20/12/2026 — Padronizadas as marcas na ficha, incluindo Quod em Onde encontrar, Dados pessoais e Origens.

- 20/12/2026 — Endereços reúne os resultados e a consulta Quod em uma linha. O selo de coincidência também aparece nos contatos e vínculos.

- 20/12/2026 — A ficha passou a mostrar procedência, coincidências e divergências dos dados pessoais com revisão das opções para preencher lacunas.

- 20/12/2026 — Reposicionado o botão Nova consulta e verificado o acesso ao catálogo após rolar até o fim da ficha.

- 20/12/2026 — Mais consultas passou a se chamar Explorar por assunto e ganhou busca, índice e grupos expansíveis. O cabeçalho recebeu atalhos de cadastro e óbito.

- 20/12/2026 — A ficha prioriza CPF e CNPJ. Em patrimônio e regularidade, buscas com seleção territorial vêm depois das nacionais. CAR e demonstrativo ficam no catálogo completo. As pesquisas por nome da OFAC, ONU e ICIJ ficam em Mais consultas e saem da contagem.

- 20/12/2026 — Removidos onze atalhos da ficha e de Mais consultas, incluindo JUCESP, matrícula, inteiro teor, valores a receber, veículo por placa e seis fontes regionais de SP e MG.

- 20/12/2026 — Substituídos os cartões do cabeçalho por selos compactos de irregularidade, com o mesmo filtro para todas as fontes.

- 20/12/2026 — Ampliados os atalhos e validada a exibição simultânea de PGFN e CADIN irregulares em tema claro e escuro, com dados sintéticos.

- 20/12/2026 — Unificados os indicadores de resultado e as dimensões dos botões de consulta na ficha e conferidos os dois temas.

- 20/12/2026 — Revisados os estados do botão, a ordem das seções e a repetição dos campos de identidade com dados sintéticos.

- 20/12/2026 — Presets estáveis (10 PF e 8 PJ), com histórico, indisponibilidade e retorno do catálogo cobertos em `tests/Browser/estudio.mjs`.

- 20/12/2026 — Ficha, quadro e histórico reservam a situação do CPF à Receita. Fontes privadas continuam disponíveis para identidade e contatos.

- 20/12/2026 — Ajustada a lista de Pessoas com cobertura de navegador para textos longos e o alinhamento de “0 casos”.
- 20/12/2026 — Retirada a ocultação visual de CPF/CNPJ no Estúdio administrativo. Cobertura de navegador para o quadro e a cópia na ficha.

- 20/12/2026 — A prévia do histórico é projetada no PostgreSQL. A vitrine reutiliza as leituras da conta durante o cálculo das ofertas.
- 20/12/2026 — Histórico de consultas independente das fichas carregadas, com links por fonte e navegação móvel.

- 20/12/2026 — Seleção incremental em Consultas. Teste de foco e posição em `tests/Browser/estudio-selecao.mjs`.

- 20/12/2026 — Ajustados menu móvel, seleção de fichas, painéis e exemplos expansíveis do catálogo administrativo.
- 20/12/2026 — Separadas a identificação da ficha e a origem do caso. Busca por nome, título, tarefa, número, documento, placa e telefone em Casos. Consultas avulsas continuam no histórico sem criar casos automaticamente.

- 20/12/2026 — Restaurado o desenho aprovado de Consultas, com prévias, filtros, combinações e revisão por ficha.
- 20/12/2026 — A sincronização aproveita os nomes dos resultados locais e identifica titulares, proprietários e possuidores.

- 20/12/2026 — Adicionados atalhos de consulta, validação e revisão do pedido no Estúdio administrativo.

- 19/12/2026 — Removida a navegação horizontal do acervo e atualizado o teste de abertura pela sidebar.

- 19/12/2026 — Cobertura de navegação por toque a partir do resumo, quadro, perfil e listas em Chromium.

- 19/12/2026 — Centralizada a abertura de casos existentes e removida a ação duplicada para casos sem resumo.

- 19/12/2026 — Ajustes de Casos e Pessoas para telas pequenas. Teste da sidebar e dos filtros no Chromium em ambos os temas.

- 19/12/2026 — Extraído o partial `_sidebar-estudio`, incluída a marca da Quod e testados menu, Origens e preços de 320 a 1440 px no Chromium.

- 19/12/2026 — Navegação do acervo administrativo e resumo dos casos por documento. Cobertura de acesso e persistência no Pest e fluxos de seleção em `tests/Browser/estudio.mjs`.
- 19/12/2026 — Layout da ficha alinhado ao estudo v4. O primeiro contato de cada categoria aparece de imediato e os demais ficam em Ver mais. Testes de navegação e responsividade em `tests/Browser/estudio.mjs`.

- 19/12/2026 — Perfil v4 no piloto com navegação por contato compartilhado, registro de tentativas e controle de revisão. Cobertura em `EstudioTest.php` e `tests/Browser/estudio.mjs`.

- 19/12/2026 — O objetivo opcional em `#caso/{id}/{objetivo}` acompanha o CPF ou CNPJ novo ou retomado. O filtro de fontes usa o catálogo disponível para o documento e pode ser removido. Cobertura em `tests/Browser/estudio.mjs`.

- 19/12/2026 — Ficha com listas expansíveis, cidade e CEP separados do logradouro e ações compartilhadas com o painel. Quadro com lista pesquisável e zoom por gesto. Validação em 320, 390, 820 e 1440 px nos dois temas com `tests/Browser/estudio.mjs`.

19/12/2026 — O perfil lê a rede local sem criar um caso, registra a origem de documentos diretamente ligados e permite abrir o quadro. As notas e marcações do documento têm revisão própria. O PDF usa a impressão do navegador e exclui as notas. Por onde passou lista os locais observados, sem inferir deslocamentos.

19/12/2026 — Consultas lista apenas fontes selecionáveis para o documento e a conta. Favoritas guarda chaves locais por conta no navegador. Histórico abre o último resultado disponível por fonte da seleção. Origens dá acesso aos demais resultados, comprovantes e caminhos de descoberta. A marca segue o catálogo e as miniaturas locais. Onde falta uma marca, aparece um ícone. Análise separa pistas, vínculos manuais e mudanças do caso, com busca a partir de três pistas. Testes em `tests/Browser/estudio.mjs`.

19/12/2026 — A entrada permite retomar os 100 casos mais recentes por nome, documento, número e tipo. A data é a atualização do caso. O total de fichas reflete as pessoas já associadas no piloto. Outros tipos de busca continuam na entrada anterior. Em Contatos, dois telefones, um e-mail e um endereço aparecem primeiro, priorizando datas conhecidas dentro de cada grupo. A busca inclui linhas recolhidas. Vínculos separa família e empresas e destaca o papel. Bens agrupa por tipo. Justiça mostra assunto e valor quando disponíveis. Resultados com comprovante têm atalho para o arquivo. Sem dados filtra categorias vazias, sem inferir resultado negativo.

19/12/2026 — A aba Análise liga casos pelo contato compartilhado e indica quando a observação foi registrada. O quadro persiste posições, marcas, notas e relações manuais. A sincronização usa dados da conta. Uma consulta nova continua no fluxo de confirmação existente. A incorporação da Quod no grafo compartilhado também afeta o quadro anterior.

### Abertura do acervo

Cada tela do Estúdio mantém os títulos e controles e desenha os dados pendentes com `barra`, `caixa`, `linha` e `repetir` de `public/js/estudio-esqueleto.js`. `esqueletoEstudio.aguardar(bloco, promessa, { nome, desenhar, pronto, erro, atual })` anuncia a espera, chama `desenhar` aos 180 ms e mantém o desenho por pelo menos 320 ms. `atual` confere a tela e o filtro também depois do tempo mínimo. `public/css/estudio-esqueleto.css` usa as superfícies do tema e respeita a preferência de movimento reduzido, inclusive na árvore isolada de Consultas. Até 920 px, `#list` reserva sete linhas só durante a espera. No celular, as descrições fixas dos destaques determinam as quebras de linha das barras. Depois da busca, só os resultados e as bordas ocupam espaço.

O Quadro abre com a própria forma (`opening` em `estudio-quadro.js`): barra e fundo na hora, a pessoa no centro, as ligações saindo dela e os cartões que acendem quando a luz chega. Os cartões de espera (Localizar, Vínculos e Bens) só aparecem para as categorias que o caso já mostrou na sessão (`sessionStorage`, gravado em `draw`); caso novo ou ainda não aberto espera só com a pessoa. Usa a mesma moldura e o mesmo enquadramento do quadro real, então o centro não anda quando o caso chega, e os cartões reais entram em sequência (`entrar`). As consultas que faltam dependem da ficha e do catálogo da pessoa e chegam depois do quadro (`chegar`): a câmera desliza até o novo enquadramento, uma luz desce da pessoa e cada cartão acende em sequência. Mover ou ampliar durante o deslize assume a câmera na hora. O cartão arrastado fica onde a pessoa deixou, e o automático que cairia em cima dele desce até a primeira vaga livre (`arrange`). Sem movimento para quem pede movimento reduzido.

A gaveta entra uma vez só. O esqueleto é um só para todas: `gaveta.esperar({ titulo, selo, apoio, nome, voltar, ... })` abre no clique com um título em barra, quatro linhas e o botão, antes de qualquer rede ou módulo. Título e selo só são passados quando já são os finais. Sem eles, o lugar fica em barra, do mesmo tamanho, e nunca aparece um provisório que depois troca (é o caso do Resultado). `esperar` devolve a espera; `gaveta.vigente(espera)` diz se a resposta ainda interessa e `gaveta.falhar(espera, mensagem, tentar)` põe o erro e o Tentar Novamente no lugar. Quem preenche o próprio corpo usa `esqueletoEstudio.naGaveta(nome)` e chama `gaveta.chegar()` no fim. Processos usa a mesma peça em `gavetaComDado`: o que já está guardado abre pronto. As cenas do Consultando não são espera de tela e ficam fora. Toda espera leva `data-espera` (`naGaveta` e, na lista de uma busca, `fichas`). Quando `gaveta.abrir` encontra uma espera na tela, mantém o cabeçalho, o selo e os botões e troca o corpo no lugar, sem repetir as animações de entrada. Espera nova na gaveta usa essa peça, nunca um texto solto nem um desenho próprio. Ao digitar na busca de fichas, a lista anterior fica apagada até a nova chegar.

A gaveta de uma categoria (`escolher` em `estudio-familias.js`) abre no clique com o título, o ícone e o esqueleto único da gaveta. Ficha, catálogo, endereços (só Processos, Dívidas, Certidões e pacotes) e a prévia do cadastro saem juntos. A prévia vai só com o id da ficha, e o servidor tira o documento da própria conta. O módulo do pedido carrega no mesmo clique. As leituras ficam guardadas por pessoa por 2 minutos, como promessa, para dois cliques seguidos dividirem a requisição. Um envio, o fim de um lote, a aba oculta e toda invalidação do acervo descartam o que estava guardado (`api.revisao` em `estudio.js`). No formulário, a primeira cotação sai sem a espera de digitação. Enquanto ela não responde, os valores marcados e o rodapé ficam sob o brilho de `data-conferindo` e Consultar mostra **Conferindo Valor…** desabilitado. No Imóvel Rural, os preços de cada opção chegam com a gaveta aberta e a cotação da seleção espera por eles. A ficha, o catálogo, o perfil, a prévia do cadastro e `fontes/calcular-custo` respondem com `Server-Timing` (`app`, `db` e, no servidor, `total`, em ms) pelo `TempoNoServidor`, só com durações.

`estudio-esqueleto-paineis.js` usa as grades de `estudio-paineis.css` em uma árvore isolada. O clique simples em Relatórios, Documentos, Monitoramento, Tarefas, Equipe ou Planos mostra o destino imediatamente e mantém a navegação do navegador. `pageshow` restaura o cabeçalho, os controles e o menu. Só as quantidades ficam na sessão da aba. A primeira abertura estima o número de linhas pela página ou, em listas sem paginação, por uma amostra. A altura pode variar com a quantidade real, quebras de linha e ofertas disponíveis.

O quadro de Investigação e o de Processos usam a mesma geometria em `estudio.css`. A busca de nós do quadro investigativo e o motor gráfico carregam ao abrir o caso no quadro. O teste de Processos confere o posicionamento dos nós, da área de navegação e das ligações em desktop e celular. Quando a importação de um módulo falha, a ação de tentar novamente pede outra URL. A mesma página compartilha as importações em curso e as que já deram certo. A ação de retomar a abertura do catálogo continua visível com o menu lateral expandido.

A leitura de Pessoas e a sincronização em blocos seguem o contrato do PR #643.

O caso tem uma tela só, o quadro. O Resumo do Caso (`#resumo/{id}`) foi apagado em 01/01/2027: o endereço antigo cai em `#caso/{id}`, e a leitura por perguntas continua no [Dossiê do Caso](../../plataforma/pdf.md#dossiê-do-caso). Mais Ações, no topo, guarda Pessoas e Alvos, Próxima Ação, Definir Responsável, Gerar Dossiê em PDF e Arquivar Caso. No celular o Caderno também fica nesse menu. `PUT estudio/caso/{id}` recusa revisões antigas com 409, e a primeira gravação funciona se o painel ainda não existe.

Cada categoria do quadro mostra as mesmas consultas da Ficha: as duas partem de `fontesDoAssunto.essenciais` e abrem a gaveta com `fontesDoAssunto.pedido` (`estudio-familias.js`). Categoria com tudo restrito mantém o ícone, mostra **Restrita** e abre a mesma gaveta, com Pedir Acesso em cada consulta.

A gaveta entra por cima do quadro e não muda o tamanho dele: nenhum cartão sai do lugar ao abrir, trocar ou fechar. `.comGaveta` usa `overflow: clip`, porque com `hidden` o foco do título rolava a tela enquanto a gaveta ainda entrava pelo lado. Fora do quadro, `--com-barra` guarda o lugar da barra de rolagem enquanto uma gaveta está aberta.

Ao abrir o caso, `POST estudio/caso/{id}` deriva a rede local para reconciliar origens, descobertas, relações encerradas e vínculos manuais. A resposta traz as pistas e seus apoios, as fichas atuais, o histórico e as coordenadas.

O navegador mantém até 16 respostas do acervo em memória por 20 s. Descarta as cópias ao gravar, detectar mudança na sincronização, ocultar ou sair da página. Mudanças em outra janela podem demorar até a próxima leitura. As ofertas, a lista de Casos e as aberturas do resumo e do quadro ficam fora desse cache. Uma leitura já em curso atende aos pedidos idênticos. Na troca de tela, o navegador cancela os GETs antigos e ignora respostas tardias. Gravações iniciadas podem terminar. O quadro e a ficha importam o respectivo JS e CSS ao abrir. No arraste, o quadro redesenha apenas o nó e os traços ligados a ele, uma vez por quadro de animação.

<details>
<summary>Teste local com dados sintéticos em 20/12/2026</summary>

Medianas de sete execuções por combinação, antes (`54dc507a9`, Pessoas do PR #643) → depois. Valores iguais aparecem uma vez. O porte indica 4, 40 ou 100 casos, com 4, 120 ou 500 resultados, 3, 30 ou 95 fichas no caso e 4, 53 ou 183 nós. Administrador em trial, PostgreSQL de teste, sem chamadas externas. O acervo já estava sincronizado.

SQL, tempo PHP, pico adicional de memória e bytes sem compressão medem a requisição da tela. Em Perfil, a linha mede o enriquecimento. Antes, o resumo usava a leitura do quadro. O cache frio limpa o cache Laravel em memória e os recursos do navegador, mantendo o banco e o processo ativos. O quente repete a navegação. O Chromium em 1.440 px abriu HTML e JSON locais dessas requisições com o tempo individual de servidor reproduzido em cada rodada, alternando a ordem das versões. JS mede execução de scripts. Uso mede a navegação até o primeiro quadro com registros, título e botão de edição do resumo, nó raiz ou busca da ficha. A duração inclui o HTML inicial. As leituras posteriores e a conclusão da sincronização ficam fora desse indicador. O teste de Pessoas reproduziu uma sincronização sem alterações. A carga do host compartilhado afeta os tempos.

Com 100 casos e cache quente, a tela utilizável passou de 671 para 138 ms no resumo e de 720 para 191 ms no quadro. A redução superou 40% nas duas telas em cada porte e cache. O custo da atualização local de ligações continua relevante e está discriminado abaixo. O pico da rede completa permanece próximo do anterior. A paginação de Casos acrescenta uma contagem para alcançar o acervo completo.

| Tela | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) | JS (ms) | Uso (ms) |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| Casos | 4 | frio | 7 → 8 | 12,8 → 10,4 | 120 | 1,0 | 5,9 → 6,5 | 296,7 → 183,2 |
| Casos | 4 | quente | 7 → 8 | 13,8 → 10,1 | 120 | 1,0 | 5,9 → 5,1 | 218,3 → 122,7 |
| Casos | 40 | frio | 7 → 8 | 12,8 → 12,9 | 212 → 149 | 10,1 → 4,9 | 5,9 → 6,3 | 304,7 → 178,6 |
| Casos | 40 | quente | 7 → 8 | 12,8 → 10,7 | 212 → 149 | 10,1 → 4,9 | 5,1 → 6,0 | 253,8 → 127,2 |
| Casos | 100 | frio | 7 → 8 | 19,5 → 10,2 | 404 → 149 | 25,5 → 4,9 | 5,6 → 9,6 | 362,3 → 200,7 |
| Casos | 100 | quente | 7 → 8 | 20,3 → 10,7 | 404 → 149 | 25,5 → 4,9 | 5,1 → 4,8 | 275,0 → 105,5 |
| Início | 4 | frio | 7 | 10,8 → 8,5 | 120 | 1,0 → 0,7 | 6,4 → 7,0 | 337,9 → 193,3 |
| Início | 4 | quente | 7 | 14,0 → 9,0 | 120 | 1,0 → 0,7 | 6,9 → 5,2 | 231,9 → 103,1 |
| Início | 40 | frio | 7 | 10,6 → 9,2 | 120 | 1,0 → 0,7 | 6,6 → 7,6 | 304,8 → 196,4 |
| Início | 40 | quente | 7 | 10,6 → 9,6 | 120 | 1,0 → 0,7 | 5,4 → 6,4 | 230,2 → 147,1 |
| Início | 100 | frio | 7 | 10,5 → 10,4 | 120 | 1,0 → 0,7 | 20,9 → 8,5 | 372,7 → 231,7 |
| Início | 100 | quente | 7 | 11,2 → 11,3 | 120 | 1,0 → 0,7 | 6,5 → 5,2 | 224,2 → 138,7 |
| Perfil | 4 | frio | 34 → 29 | 31,4 → 21,3 | 163 | 5,3 | 8,9 → 7,3 | 402,0 → 242,6 |
| Perfil | 4 | quente | 34 → 29 | 34,5 → 21,4 | 163 | 5,3 | 7,4 → 9,5 | 266,1 → 160,6 |
| Perfil | 40 | frio | 142 → 29 | 119,0 → 49,2 | 935 | 60,9 | 10,2 → 9,4 | 435,1 → 270,1 |
| Perfil | 40 | quente | 142 → 29 | 110,8 → 40,8 | 935 | 60,9 | 8,2 → 10,6 | 391,7 → 203,1 |
| Perfil | 100 | frio | 402 → 29 | 262,7 → 58,6 | 2823 | 198,3 | 20,9 → 31,8 | 776,8 → 390,7 |
| Perfil | 100 | quente | 402 → 29 | 279,9 → 58,8 | 2823 | 198,3 | 16,4 → 16,1 | 618,9 → 286,8 |
| Pessoas | 4 | frio | 7 | 10,0 → 8,4 | 120 | 0,7 | 7,5 → 9,6 | 283,1 → 187,6 |
| Pessoas | 4 | quente | 7 | 9,4 → 8,6 | 120 | 0,7 | 7,8 → 5,9 | 225,2 → 100,3 |
| Pessoas | 40 | frio | 7 | 9,0 → 10,6 | 132 | 6,3 | 10,2 → 8,9 | 306,8 → 188,8 |
| Pessoas | 40 | quente | 7 | 9,1 → 9,6 | 132 | 6,3 | 5,2 → 6,2 | 230,6 → 116,8 |
| Pessoas | 100 | frio | 7 | 13,6 → 10,6 | 132 | 6,4 | 10,6 → 6,2 | 280,4 → 166,5 |
| Pessoas | 100 | quente | 7 | 14,3 → 11,2 | 132 | 6,4 | 5,2 → 6,8 | 216,7 → 95,6 |
| Quadro | 4 | frio | 53 → 37 | 47,8 → 25,4 | 168 → 178 | 6,0 | 6,6 → 4,4 | 281,7 → 154,4 |
| Quadro | 4 | quente | 53 → 37 | 52,5 → 25,2 | 168 → 178 | 6,0 | 6,0 → 4,1 | 252,1 → 101,9 |
| Quadro | 40 | frio | 269 → 37 | 182,9 → 51,1 | 939 | 66,4 | 8,9 → 7,0 | 419,2 → 179,2 |
| Quadro | 40 | quente | 269 → 37 | 190,2 → 45,8 | 939 | 66,4 | 4,0 → 4,6 | 392,7 → 131,0 |
| Quadro | 100 | frio | 789 → 37 | 532,9 → 63,6 | 2827 | 215,9 | 15,1 → 7,3 | 810,2 → 242,4 |
| Quadro | 100 | quente | 789 → 37 | 518,9 → 66,1 | 2827 | 215,9 | 10,8 → 5,7 | 720,4 → 190,6 |
| Resumo | 4 | frio | 53 → 8 | 47,8 → 9,3 | 168 → 120 | 6,0 → 0,3 | 7,4 → 5,7 | 425,1 → 199,3 |
| Resumo | 4 | quente | 53 → 8 | 52,5 → 8,5 | 168 → 120 | 6,0 → 0,3 | 5,2 → 9,8 | 251,5 → 142,3 |
| Resumo | 40 | frio | 269 → 8 | 182,9 → 11,2 | 939 → 120 | 66,4 → 2,2 | 5,2 → 6,2 | 453,2 → 186,6 |
| Resumo | 40 | quente | 269 → 8 | 190,2 → 9,1 | 939 → 120 | 66,4 → 2,2 | 6,1 → 4,2 | 413,6 → 100,6 |
| Resumo | 100 | frio | 789 → 8 | 532,9 → 12,7 | 2827 → 141 | 215,9 → 6,7 | 11,0 → 4,5 | 824,7 → 230,7 |
| Resumo | 100 | quente | 789 → 8 | 518,9 → 15,3 | 2827 → 141 | 215,9 → 6,7 | 8,2 → 5,2 | 671,3 → 138,1 |

Abertura comum, ficha básica e sincronizações, medidas separadamente da rota principal. A atualização de ligações só existe na nova versão.

| Leitura | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) |
|---|---:|---|---:|---:|---:|---:|
| HTML inicial | 4 | frio | 153 → 39 | 146,5 → 30,4 | 777 → 372 | 6,8 → 7,1 |
| HTML inicial | 4 | quente | 134 → 20 | 129,8 → 17,0 | 777 → 372 | 6,8 → 7,1 |
| HTML inicial | 40 | frio | 153 → 39 | 151,2 → 32,2 | 777 → 372 | 6,8 → 7,1 |
| HTML inicial | 40 | quente | 134 → 20 | 137,2 → 20,8 | 777 → 372 | 6,8 → 7,1 |
| HTML inicial | 100 | frio | 153 → 39 | 124,2 → 45,9 | 777 → 372 | 6,8 → 7,1 |
| HTML inicial | 100 | quente | 134 → 20 | 106,3 → 27,5 | 777 → 372 | 6,8 → 7,1 |
| Ficha básica | 4 | frio | 11 | 23,6 → 12,1 | 171 | 1,5 |
| Ficha básica | 4 | quente | 11 | 19,8 → 11,9 | 171 | 1,5 |
| Ficha básica | 40 | frio | 11 | 18,5 → 19,0 | 228 | 1,5 |
| Ficha básica | 40 | quente | 11 | 19,6 → 15,9 | 228 | 1,5 |
| Ficha básica | 100 | frio | 11 | 22,4 → 22,1 | 410 | 1,6 |
| Ficha básica | 100 | quente | 11 | 23,7 → 20,7 | 410 | 1,6 |
| Sincronização de Pessoas | 4 | frio | 12 | 16,9 → 12,0 | 129 | 0,0 |
| Sincronização de Pessoas | 4 | quente | 8 | 13,0 → 9,7 | 124 | 0,0 |
| Sincronização de Pessoas | 40 | frio | 12 | 26,8 → 25,4 | 838 | 0,0 |
| Sincronização de Pessoas | 40 | quente | 12 | 22,4 → 18,8 | 271 | 0,0 |
| Sincronização de Pessoas | 100 | frio | 12 | 51,4 → 59,1 | 1273 | 0,0 |
| Sincronização de Pessoas | 100 | quente | 12 | 48,6 → 55,5 | 867 | 0,0 |
| Atualizar ligações | 4 | frio | — → 35 | — → 29,5 | — → 172 | — → 1,6 |
| Atualizar ligações | 4 | quente | — → 35 | — → 32,4 | — → 172 | — → 1,6 |
| Atualizar ligações | 40 | frio | — → 35 | — → 42,9 | — → 939 | — → 5,3 |
| Atualizar ligações | 40 | quente | — → 35 | — → 44,4 | — → 939 | — → 5,3 |
| Atualizar ligações | 100 | frio | — → 35 | — → 61,6 | — → 2827 | — → 9,9 |
| Atualizar ligações | 100 | quente | — → 35 | — → 65,0 | — → 2827 | — → 9,9 |

Cobertura em `tests/Feature/Investigacao` e nos roteiros Playwright `estudio.mjs`, `estudio-investigacao.mjs`, `estudio-pessoas.mjs` e `estudio-selecao.mjs`. Verificados temas claro e escuro em desktop e celular, navegação rápida, falhas, nova tentativa, edição, foco e seleção de fichas.

</details>

## Contatos Quod no quadro — 19/12/2026

- [x] O grafo de CPF e CNPJ aproveita o último bloco salvo de `cadastro_quod` da conta. Apenas o bloco positivo gera contatos. A leitura reaproveita a busca por nível e respeita o limite de nós depois de desenhar pessoas e bens.
- [x] O card, a pasta e a lista mostram quando a Quod viu o contato. Datas inválidas ficam sem data. Cada vínculo de um contato compartilhado guarda a própria data. A fonte privada e a Quod podem sustentar uma única ligação, sempre como indício.
- [x] O endereço incompleto fica restrito ao titular. Complementos diferentes nos endereços Quod ficam separados. A prévia usa o mecanismo de mapas existente quando há cidade e número.

Log de 19/12/2026 — Projeção local de contatos Quod coberta por `tests/Feature/Investigacao/QuodNoQuadroTest.php`. Validação visual com dados sintéticos, sem reconsulta.

## Endereço mais provável e convite entre bureau e localização — 17/12/2026

- [x] No resultado da consulta de CPF, o bloco "Endereço mais provável" junta o que a busca de localização, o bureau de crédito e o dono do telefone já trouxeram para o mesmo CPF, na mesma conta, inclusive de lotes diferentes. O mesmo endereço escrito de jeitos diferentes vira um só (`EnderecoComparavel`: rua e número, cidade conferida, unidade compatível; CEP sozinho não junta, porque cidade pequena tem CEP único). A ordem é a data em que o bureau viu a pessoa ali (`visto_em`); sem data nenhuma, nenhum endereço é eleito. Leitura pura: não consulta, não cobra.
- [x] O bloco sai uma vez por resultado: no card do bureau quando ele está no lote, senão no da localização.
- [x] Convite para a fonte que falta, no card da que foi consultada: a localização chama o bureau ("Ver endereços com data") e o bureau chama a localização ("Ver mais contatos"). Só pré-marca a consulta (`/app/consultas?fonte=…&documento=…`); some se a fonte não está pronta ou se a conta ainda não pode comprá-la (`ExigeDeposito`).
- [x] Desenho da Ficha (pedido do Felipe, 17/12/2026): ícone em quadrado suave, endereço em ficha com cada dado no seu rótulo (logradouro, número, complemento, bairro, cidade, UF, CEP, por `EnderecoMaisProvavel::campos`; sem cidade nem CEP reconhecíveis, o texto inteiro num campo só), data em selo, bases como itens ("Aparece em") e os outros endereços recentes numa tabela, que vira ficha por linha no celular. O convite é uma linha com ícone e botão, como o "Consultar" da Ficha. Estilo próprio em `_endereco-estilo` (variáveis do tema, sem classe nova de Tailwind) e ícones Lucide em `_endereco-icone`.
- [x] Convite no topo do card, antes das listas, com botão cheio na cor de ação e título de ganho ("Descubra qual endereço é o mais recente", "Encontre mais endereços, telefones e parentes"); no pé do card ninguém o via (Felipe, 17/12/2026).
- [x] Convite enxuto e layout pela largura do card (18/12/2026): apoio em uma linha ("Com a data de cada endereço e aviso de óbito", "A busca de localização também traz e-mails"), botão "Ver mais contatos", ícone de 36 px. Convite e bloco trocam para o layout estreito por `@container` (largura do próprio card), não por `@media` da tela: entre 900 e 1100 px a coluna do card fica estreita e o botão cobria o texto e as letras do bloco empilhavam.
- [x] Etapa 2: kit "Endereço atualizado" (`endereco-atualizado`, localização + bureau num clique), pela soma das partes e sem desconto. No plano, cada fonte gasta a própria cota. Criado pelo `ConsultaKitSeeder` (firstOrCreate, não sobrescreve edição do admin).

Log 17/12/2026. Pedido do lead Filipe ("preciso saber o mais recente pra ver onde citar a pessoa"). Código em `app/Services/Investigacao/Cruzamento/` (`EnderecoMaisProvavel`, `EnderecoComparavel`, data do bureau no `ExtratorAtomos`) e `ResultadoDetalhePresenter::comEnderecoProvavel`. Conferido em claro e escuro, desktop e celular.

## Preço de cartório nos investigativos — 17/12/2026

- [x] Investigação 5, 15 e 50 pagam a tabela do Gratuito nos produtos do ONR. A prévia por estado dentro da cota de localização cobra só o emolumento. A prévia nacional cobra uma taxa por pedido, somada aos emolumentos de cada estado.

Log 17/12/2026. Regra aplicada na cobrança, na vitrine e na proposta comercial. A taxa vem da configuração e entra em vigor no deploy. [Grade de taxas e escopo](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2).

## Investigação 50 — decisão de 16/12/2026

- [x] O plano de R$ 199 agora se chama Investigação 50 e inclui 50 localizações por dia. A partir da 51ª, vale o preço avulso da fonte. A consulta investigativa de CPF, cuja base é R$ 19,90 (18/12/2026; era R$ 9,90), sai por R$ 5,97 com o desconto de 70%.
- [x] O código interno `investigacao_ilimitado` identifica o mesmo plano e as assinaturas ligadas a ele. O seeder publica o nome e a cota no banco após o deploy.

Log 17/12/2026. Cobrança do excedente conferida pelo fluxo de consultas com fila simulada. [Grade e passo pós-deploy](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2).

## Crédito mensal e descontos de consulta nos planos de investigação — 16/12/2026

- [x] Investigação 5, 15 e 50 incluem 10, 30 e 60 consultas de crédito por mês, incluindo o cadastro Quod para buscar o endereço mais recente disponível.
- [x] Os descontos de 30%, 50% e 70% valem para consultas fora da cota, respeitados os pisos e a regra de cartório acima. O cadastro Quod avulso no Investigação 50 sai a R$ 2,97 (base de R$ 9,90 desde 18/12/2026). Nos relatórios, valem 15%, 30% e 50%.

Log 16/12/2026. Cotas de crédito e descontos da tela publicados na vitrine e na proposta comercial. A grade, as taxas por ato e o comando de pós-deploy ficam na [cota diária](../../plataforma/camada-consultas/cota-diaria.md#investigação-08122026-fase-2).

## Pesquisa prévia na cota dos planos de investigação — 16/12/2026

- [x] No Investigação 5, 15 e 50, a pesquisa prévia de bens avulsa na tela usa uma localização e cobra só o emolumento do cartório dentro da cota. Após 5, 15 ou 50 localizações no dia, vale a taxa do Gratuito mais o emolumento.
- [x] A devolução da prévia coberta repõe a localização e o valor debitado. Visualização de matrícula e inteiro teor seguem avulsos. O relatório Busca de bens (R3) cobra à parte no pedido e, por isso, suas prévias não consomem localização.

Log 16/12/2026. Regra registrada na [cota diária](../../plataforma/camada-consultas/cota-diaria.md), com cobertura de preço, consumo e estorno no app-test.

## 🔴 Cadastro de outra conta no quadro + /grafo 3,9 s → 2,4 s — 26/10/2026

- [x] `GrafoService::cadastrosPorDocumento` filtrava `razao_social`/`qsa`/`sintegra` com OR **sem parênteses** dentro de `whereRaw`. O AND da conta e do documento pesava mais, e a condição virava "(conta E razão social) OU qsa OU (sintegra E documento)": a varredura trazia todo resultado com QSA de TODAS as contas (337 linhas, 146 alheias, ~120 ms × 8 chamadas por quadro), e o cadastro que outra conta pagou para o mesmo CNPJ entrava no quadro. Medido em produção: pelo menos as investigações #7 (dados das contas 542 e 562) e #94 (dados da conta 634) receberam cadastro alheio — dado público da RFB (razão social, QSA, telefone, endereço), mas de consulta de outra conta. Corrigido com os parênteses; varredura do código não achou outro `whereRaw` com OR solto.
- [x] Teste `não desenha no quadro o cadastro que OUTRA conta consultou para o mesmo CNPJ` (`CanvasInvestigacaoTest`), provado vermelho com o filtro antigo e verde com o novo.

Log: 26/10/2026 — `/grafo` do quadro 20: 3,9 s → 2,4 s (as 12 buscas por documento somavam ~1 s; agora ~0,25 s). Suíte 432 aprovados / as mesmas 12 falhas antigas; Pint aprovado. ⚠️ Dossiês já exportados dos quadros #7 e #94 antes desta data podem conter esse cadastro.

## Campo de placa Mercosul — 26/10/2026

- [x] Placa digitada na entrada principal reaparece como campo editável na confirmação, com faixa azul, bandeira, BR e caracteres grandes; componente/estilos compartilhados com Consulta. Placa branca nos dois temas; título, subtítulo e botão de fechar usam cores legíveis no tema claro.

Log: 26/10/2026 — Chromium com Blade real e conta sintética em 1440/390/320 px, claro/escuro: placas antiga/Mercosul, foco, fechamento e alternância de tema conferidos; rede interceptada, sem consulta ou gravação real. Capturas em `/tmp/placa-visual/`; celular emulado.

## Parentes com nome, grau e origem — 26/10/2026

- [x] Pessoa citada sem CPF (filiação ou parente, `tipo_informacao = pessoa_relacionada`) é o inverso do contato: o `rotulo` é o NOME e o `sub` é o grau. O inspetor e a lista "Relações no quadro" a tratavam como telefone e mostravam só "Mãe" / "Mãe → Mãe". Agora: título = nome, subtítulo = grau, e a ficha traz Nome · Parentesco · Parente de · CPF ("Não informado pela fonte") · Origem.
- [x] O nó leva `meta.parente_de` e `meta.origem_parente` (filiação do cadastro × possível parente da ficha investigativa). O pacote do dossiê classifica como "Pessoa relacionada (sem CPF)", não "Cadastro".
- [x] A ficha da pessoa (`FichaPessoa`) normaliza o grau com `Parentesco::rotulo`: imprimia o código da origem (`MAE`, `IRMA(O)`).

Log: 26/10/2026 — Testes novos em `FichaPessoaTest` (grau legível) e asserções de `meta` no teste de parentesco do `CanvasInvestigacaoTest`; suíte 431 aprovados / as mesmas 12 falhas antigas; `investigacao-canvas.test.mjs` verde; inspetor conferido no quadro 20 (LUCIA ELEIZABETE DEVECCHI · Mãe · parente de SAMIRA DEVECCHI DAIGE).

## Leitura do canvas — Fases 2 a 4 — 26/10/2026

- [x] Etapa 1 / F2 fatia 3: resumo na faixa do caso; `/grafo` acrescenta empresas, bens, pessoas ligadas e consultas do acervo dos documentos da rede. Pastas e folhas abertas deduplicadas por id; pessoa raiz não conta como ligada, hubs não somam consultas; truncamento identificado como rede parcial. Novidades usam `NovidadesDosCasos::para` e exibem somente cruzamento, entregue e origem; o marco continua sendo `updated_at`, sem inventar visita.
- [x] Etapa 2 / F2 fatia 1: Ficha, Relações, Acervo e Notas no mesmo inspetor, painéis preservados ao alternar, abas acessíveis por setas/Home/End e Escape devolvendo foco ao nó. Lupa preservada; fichas assíncronas vinculadas à abertura, nó e slot de resposta.
- [x] Etapa 3 / F2 fatia 2: Próximos passos no inspetor; lupa abre a mesma aba e o mesmo renderer de `/acoes`, com parâmetros, finalidade, confirmação e acompanhamento existentes. Ofertas de bens foram movidas para ela e recebem o preço efetivo da conta em `OfertasPatrimonio`, sem alterar cobrança; zero aparece como Incluso.
- [x] Etapa 4 / F3: Quadro/Lista na faixa; categorias expansíveis Empresas, Imóveis/Bens, Pessoas, Contatos e Consultas (Anotações quando existentes), deduplicadas com as pastas e filtradas pelas relações. Folha recolhida abre a ficha da pasta com foco na linha exata; folha já aberta usa sua própria ficha. Em até 620 px, Lista primeiro; preferência por conta/quadro/dispositivo com fallback de sessão. Desktop começa no Quadro.
- [x] Etapa 5 / F4a: indício tracejado pela confiança, registro/documento contínuo; declarados/manuais pontilhados e proveniência preservada. Legenda junto de Confiança, inclusive no celular. Pastas têm traço com contagem por origem/destino/grupo de filtro; vínculos individuais continuam acessíveis, sem reescrever evidência. Rótulos somente por hover/foco/seleção nos três níveis; contagens permanecem visíveis.
- [x] Etapa 6 / F4b: barra em Adicionar (nota, item manual, imagem), Organizar e Exportar; tooltip com `role=tooltip`, descrição acessível, hover/foco/Escape e limite da tela. Item anunciado como breve sai da barra; dossiê disponível conserva os mesmos atributos e fluxo. Barra móvel compacta com rolagem por toque. Notas abrem o texto e item manual abre o título, ambos no formato manual já existente.

Log: 26/10/2026 — Etapa 1: `node --check` e `node --test tests/Frontend/investigacao-canvas.test.mjs` aprovados (8 cenários, quadros 20/4, claro/escuro, 1440/390); Pint 4 arquivos; Pest 428 aprovados / mesmas 12 falhas da base 427 (1 regressão nova aprovada). Capturas revisadas, contagens sem corte no celular, faixa/ferramentas e troca de tema conferidas. Render interno com transação READ ONLY, HTTP e jobs bloqueados; navegador intercepta todas as requisições e autosaves. Sem chamada paga ou gravação real. Celular emulado; contagens de entidades limitadas à rede derivada, consultas abrangem o acervo dos documentos nela presentes.

Log: 26/10/2026 — Etapa 2: `node --check` e frontend aprovados (8 cenários, incluindo nota preservada nas abas, resposta atrasada de outro nó e Escape/foco); Pest 428 aprovados / mesmas 12 falhas. Prints dos quadros 20/4, 1440/390, claro/escuro revisados; folha móvel e alternância de tema conferidas. Nenhuma execução ou gravação real; celular emulado.

Log: 26/10/2026 — Etapa 3: `node --check`, frontend (8 cenários, campos/finalidade/confirmar, Incluso, alternância preservando formulário e resposta tardia) e Pint aprovados; Pest 429 aprovados / mesmas 12 falhas. Asserção estrutural da lupa atualizada porque agora abre a aba, preservando seleção anterior à carga e catálogo completo. Novo teste usa preço real de planos distintos, inclusive conta do bem diferente da autenticação; não força gratuidade onde o contrato exige piso. Prints dos quadros 20/4 em 1440/390, claro/escuro revisados; sem execução paga ou gravação real. Celular emulado.

Log: 26/10/2026 — Etapa 4: `node --check`, frontend (8 cenários: padrão móvel/desktop, alternância, persistência, filtros, deduplicação e mesmo inspetor) e Pint do teste aprovados; Pest 429 aprovados / mesmas 12 falhas. Asserção de string do pan ampliada para proteger também a Lista. Prints 20/4, 1440/390, claro/escuro revisados; rolagem, foco e folha móvel conferidos. Sem alterar a câmera ou abrir pastas automaticamente; nenhuma execução paga ou gravação real. Celular emulado.

Log: 26/10/2026 — Etapa 5: `node --check` e frontend aprovados (8 cenários reais mais aresta duplicada sintética para provar agregação); Pest 429 aprovados / mesmas 12 falhas. Prints 20/4, 1440/390, claro/escuro revisados; foco/hover, legenda móvel e posições invariantes conferidos. Medição de 20 trocas por cenário em frames distintos: maior mediana 1,8 ms, maior p95 3,9 ms e pico 10,5 ms. Largura zero de satélite recolhido passa a ser cache válido, evitando reflow no zoom. Nenhum fato, confiança persistida ou posição salva mudou; sem execução paga ou gravação real. Celular emulado.

Log: 26/10/2026 — Etapa 6: `node --check`, `node --test tests/Frontend/investigacao-canvas.test.mjs` (8 cenários completos) e Pint aprovados; Pest 429 aprovados / mesmas 12 falhas. Prints 20/4, 1440/390, claro/escuro, hover/foco revisados. Testes cobrem toque, nota/item sem duplicação, tooltip/Escape, saída e retorno pelo cleanup real do SPA, init idempotente, autosave da instância antiga sem ler o nome de outra página e dossiê quando disponível (só render; não gera PDF). Asserção do cleanup atualizada para manter a view fixa e exigir também abort do escopo. Revisão final exclui raiz provisória da contagem de pessoas ligadas, com regressão, sem alterar identidade. Capturas temporárias revisadas e removidas ao concluir; nenhuma execução paga ou gravação real, celular emulado.

Log: 26/10/2026 — Revisão (Claude): a raiz deixou de contar como "empresa ligada" no resumo (investigação #7, Banco do Brasil, mostrava "1 empresa" sendo ela mesma; teste novo em `ResumoDoCasoTest`); na Lista o controle de zoom some e a lista não fica sob a barra de filtros; no celular a legenda "Confiança" mostra só o título, sem espremer os chips. Pest 430 aprovados / as mesmas 12 falhas antigas; `investigacao-canvas.test.mjs` verde. ⚠️ `investigacao-ficha.test.mjs` é roteiro manual (snapshot + playwright de `video-demo/`, ausente no host) e não foi atualizado para as abas — revisar quando for rodado. ⚠️ O `/grafo` leva 6–12 s nos quadros grandes por conta de `GrafoService::montarInvestigacao` (o resumo novo soma < 15 ms) — pendência própria.

Log: 26/10/2026 — Pendências da revisão resolvidas: o `/grafo` do quadro 20 caiu de ~10,7 s para ~3,9 s (8.038 → 1.427 queries) — `OfertasPatrimonio` virou `scoped` e memoriza, por requisição, o catálogo (documento + conta) e o preço de cartório (UF + município + cartório + serviço; o emolumento não depende da matrícula); sobra ~1 s em 12 buscas de `consulta_resultados` por documento (expressão sem índice, cruzando participante e cliente). O "Quadro | Lista" não fica mais sob o inspetor aberto no desktop. `investigacao-ficha.test.mjs` passou a trocar de aba (Ficha 3 grupos; Relações; Acervo) e aceita `PLAYWRIGHT_MODULE`; não executado aqui por falta de playwright no host. ⚠️ O commit concorrente `bac71df9` desfez no git as correções de `74eb482e` (o disco seguia certo); este commit as recoloca.

## Leitura do canvas — Fase 1 — 25/10/2026

- [x] **Detalhe por zoom:** abaixo de 55%, pílula com ícone e nome curto; de 55% a menos de 90%, cabeçalho com documento e status; a partir de 90%, cartão completo. Hover e seleção revelam o cartão e os rótulos das suas arestas. Consultas realizadas viram selo `N fontes` no dono nos dois níveis reduzidos, com acesso à ficha e ao gasto existentes; satélites completos reaparecem de perto. Coordenadas e versão do layout preservadas; alturas medidas por nível e acompanhadas por `ResizeObserver`, com referências do SVG em memória para atualizar as âncoras sem reorganizar a rede.
- [x] **Alvo em destaque:** selo `Alvo`, borda de 3 px e cabeçalho maior nos níveis reduzidos, nos dois temas.
- [x] **Contato e localização:** padrão recolhido acima de 12 itens, contando o conteúdo das pastas; chip informa quantos estão ocultos. O filtro antes vivia só nesta abertura: agora a escolha explícita fica no `localStorage`, por usuário e quadro, e prevalece sobre o padrão nas recargas. Storage bloqueado mantém o funcionamento da sessão.

Log: 25/10/2026 — `node --check public/js/investigacao.js` aprovado; Pest de Investigação: 427 aprovados / 12 falhas, idênticas à execução anterior à edição e dentro da lista conhecida. Chrome headless com HTML e grafo reais via kernel como usuário 1, XHR interceptadas, quadros 20 (129 nós nesta leitura, 96 itens de contato) e 4 (37 nós), claro/escuro em 1440/390 px: início, 44%/70%/100%, seleção, hover, selo de fontes/gasto, troca de tema, foco e persistência do filtro; sem overflow nem erro JS, coordenadas preservadas e âncoras conferidas. Carga complementar derivada do quadro 20 com 150 nós: troca de nível em até 6,1 ms no JavaScript nas duas larguras. Capturas temporárias revisadas e removidas; celular emulado. Entrada, motor, indícios, identidade, máscara e preços preservados; nenhuma chamada paga ou gravação real do quadro na validação.

Log: 25/10/2026 — Fase 1.1: pílulas de 420 px com nome completo em até duas linhas, `title`/`aria-label` integrais e âncoras acompanhando largura/altura sem mover coordenadas; hover mantém a largura. Sem viewport salvo, câmera focada no alvo e dimensionada pelos vizinhos diretos visíveis, respeitando o piso existente de 10%; pan/zoom gravados preservados também no celular, e Enquadrar tudo inalterado. `node --check` aprovado; Pest 427 aprovados / mesmas 12 falhas conhecidas. Chrome com render interno/JSON reais dos quadros 20/4, claro/escuro em 1440/390 px, com/sem viewport: nomes NEUROCATH e MARILY por extenso a 42%, alvo visível no centro útil, transições/hover/seleção e âncoras conferidos, sem overflow/erro JS; origem salva 0/0/100%, raiz isolada e storage bloqueado também verificados. Quadro 20 sem viewport pode atingir 10% por dispersão dos vizinhos; câmeras antigas fora do alvo continuam preservadas. Capturas temporárias revisadas e removidas; celular emulado, sem chamadas pagas nem salvamento real do quadro.

Log: 25/10/2026 — Fase 1.2: abertura automática com piso de leitura calculado pela fonte real da pílula (`12 / 28` = 42,86% nesta revisão), alvo centralizado quando os vizinhos não cabem e aviso `+N fora da tela` junto ao zoom, contado por vizinho direto visível; clicar chama Enquadrar tudo, e pan/zoom escondem o aviso. Zoom manual até 10% e câmeras salvas preservados. `node --check` aprovado; Pest 427 aprovados / mesmas 12 falhas conhecidas. Chrome com render interno/JSON dos quadros 20/4, claro/escuro em 1440/390 px, sem viewport e com câmera salva: alvo legível, aviso/clique/foco/hover, ocultação após pan/zoom e zoom manual de 10% conferidos, sem overflow/erro JS. Capturas temporárias revisadas e removidas; celular emulado, sem chamada paga ou salvamento real do quadro.

## Entrada redesenhada: Comece por, novidades e continue de onde parou — 25/10/2026

Proposta A (busca no centro) com a faixa de novidades da proposta B, escolhidas pelo Felipe entre
três propostas desenhadas no mesmo dia.

- [x] **Comece por** virou seletor de entrada no padrão de "Outras formas de consultar" (Consultas): radiogroup com ícone e preço efetivo (CPF ou CNPJ · Nome · CPF mascarado · Telefone · Placa · E-mail). Escolher troca o campo ali mesmo (exemplo, teclado, máscara de telefone, placa em maiúsculas, ajuda e botão) — as portas pagas não abrem mais modal com campo próprio. O formato continua decidindo (§1.3): `ABC1D23` na entrada padrão muda a seleção para Placa. Porta com a origem fora do ar fica **trancada e visível** ("Indisponível agora"), não some.
- [x] Selo **"Lido como …"** dentro do campo e **linha de status** abaixo dele: diz o que acontece e quanto custa antes do clique (tabela riscada por extenso quando há desconto), e substitui a ajuda fixa, a regra da máscara e o convite "abrir só com o nome". O botão fala o caminho: `Descobrir dono · R$ 1,00`, `Descobrir titular · Incluso`, `Buscar pelo nome`. Campo vazio ou formato inválido erram na língua da entrada escolhida. Carteira não abre sozinha em telefone/placa/e-mail/máscara (no celular cobria o botão).
- [x] Faixa **Novidades nos seus casos** (`App\Services\Investigacao\NovidadesDosCasos`, só leitura, ~14 ms com 50 casos): cruzamento ativo dos últimos 30 dias que cita o alvo de um caso (e diz quando liga dois casos), certidão baixada nos últimos 7 dias, pedido aberto na origem (`certidao_pedidos` + `pesquisa_previa_pedidos`) e bem/empresa gravado depois da última alteração do quadro (margem de 10 min, janela de 14 dias). Máximo de quatro, cruzamento primeiro; sem novidade a faixa não existe. ⚠️ Não há "última visita" gravada: o marco é o `updated_at` do quadro.
- [x] **Continue de onde parou**: os três quadros mexidos por último em cartão (esquema da rede — um ponto por empresa/bem, até cinco de cada —, números, selo de novidades e "Mexido há…"), a partir de dois casos; no estreito viram faixa rolável. A tabela passa a se chamar "Todas as investigações".

Log: 25/10/2026 — 6 testes novos em `NovidadesDosCasosTest` e asserções de `AlvoPorSementeTest`/`AlvoPorNomeTest` atualizadas para o seletor e o status (verdes; seguem vermelhas, sem relação, as asserções antigas de preço 1,00 × 9,90 e de vitrine para não-admin). Chrome headless com o Blade real (render interno como admin, XHR simulados, nada consultado nem cobrado) em 1440 e 390 px, claro e escuro: placa reconhecida e maiúscula, máscara de telefone, nome sem carteira, setas no radiogroup, erro de campo vazio, sem rolagem horizontal nem erro de JS.

## Carro da placa entra em Bens — 24/10/2026

- [x] A investigação aberta por placa encontra o dono e grava o carro como bem dele (`veiculo`, fonte `confirmacao_veicular`, `REGISTRO_OFICIAL`). `/app/bens` passa a listar a pessoa e o carro; a busca acha por nome ou placa. Antes a resposta paga ficava só no cache de 10 min e o acervo não sabia de nada (investigação #99).
- [x] `VeiculoDaSemente` guarda o bloco da fonte na resolução (24 h) e grava na promoção — automática ou escolha manual. Só o alvo escolhido ganha a linha; possuidor escolhido vira `detentor`, nunca "ex-proprietário". No quadro, o ponto de partida passa a ser o card do veículo.

Log: 24/10/2026 — 3 testes novos em `AlvoPorSementeTest` (33 no arquivo, verdes); a investigação #99 recebeu o carro a partir da resposta já paga (cota, R$ 0), sem nova chamada ao bot.

## Titularidade a partir do telefone — 16/10/2026

- [x] A ficha de um telefone e cada número da pasta de telefones oferecem **Buscar titularidade**, com número canônico e documento de contexto preenchidos no fluxo de Consultas. O clique abre a revisão; preço, finalidade, permissões e execução continuam no fluxo existente. O vínculo do contexto não afirma que o telefone pertence ao alvo.

Log: 16/10/2026 — Atalho preservado em folhas soltas e pastas fechadas; regressão de agrupamento, deduplicação e PDF aprovada em 41 testes/194 asserções. Chromium com Blade real e dados sintéticos em 1440/390/320 px, claro/escuro: fichas, listas, foco, toque e navegação conferidos; capturas em `/tmp/titularidade-20261016/`. Sem chamada externa.

## Busca como foco da entrada — 15/10/2026

- [x] Cabeçalho “Investigação” e descrição longa removidos. Busca central com campo maior, label “Quem você quer investigar?”, botão “Abrir investigação” e acesso explícito à carteira; opções e preços abaixo. Sugestões e carteira funcionam por teclado e toque, sem fechamento tardio ao devolver o foco ao campo; estado acessível sincronizado. Sem foco automático ou mudança de cobrança.

Log: 15/10/2026 — Chromium com Blade/layout real e dados sintéticos em 1440/900/390/320 px, claro/escuro: primeira tela, sugestões, carteira pelo teclado, limpar, máscara, portas/modal, erro/retry, avanço e tema aprovados; sem overflow/erro JS. Três testes HTTP existentes aprovados (13 asserções). Capturas em `storage/app/arquivo-assets-20261015/historico-referencia/investigacao-busca-central-20261015/`; sem chamadas externas ou sessão real de produção. Estilos locais, sem build Vite.

## Leitura dos PDFs — 14/10/2026

- [x] Dossiê, apresentação e acervo: resultados primeiro, índice sem quebrar documento e piso de rótulos do grafo em 9 pt. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> **F1 a F8 entregues em 2026-08-23.** Rota `/app/investigacao`, gate
> `App\Support\BuscaBens::liberada()`. ⚠️ **Aberta a todos desde que `BUSCA_BENS_PUBLICA=true`
> entrou no `.env` de produção** (conferido em 2026-09-25); sem a flag, só admin. Referência de
> formato: o Mr Watson; a fluidez perseguida é a do canvas do n8n.

O produto que as telas de hoje não entregam é a **relação**. `/app/consultas` responde por fonte,
`/app/bens` responde por bem, e a ligação entre um CPF, as empresas dele e os bens dessas empresas
só existia na cabeça de quem copiava documento de uma tela para a outra. Aqui ela é o objeto na
tela: nós arrastáveis, arestas com o vínculo escrito, e de qualquer nó o caminho para consultar.

**Nada de motor novo.** O canvas é camada de apresentação sobre peças que já estavam em produção —
por isso a F1 saiu sem provedor novo, sem migration de dados e sem um segundo caminho de cobrança.

## Página pública de Investigação

- [x] ~~`/solucoes/investigacao` tem view própria (`resources/views/landing_page/solucoes/investigacao.blade.php`)~~ Desde 10/12/2026 a URL redireciona (301) para a home, que é a vitrine da investigação; a view foi apagada.
- [x] Mapa demonstrativo de cinco nós: empresa → sócia (QSA), empresa → telefone cadastral, telefone → titular, sócia → possível filho e CPF do titular → apontamento de imóvel. Telefone e parentesco convergem pelo mesmo CPF retornado no exemplo, nunca só pelo nome; identidade da sócia explicitamente conferida antes do aprofundamento. Bases privadas são indícios e o apontamento ONR não confirma propriedade. Painéis próprios para telefone, família, imóvel, sociedade e nota manual.
- [x] Seleção por radios nativos funciona por teclado/toque e sem JavaScript. CSS isolado em `.od-investigacao`, na partial `_investigacao-estilos`; mapa reorganizado verticalmente no celular, mantendo texto a partir de 14 px.
- [x] Vídeo comercial próprio, desktop/mobile, vem de `DemonstracoesPublicas`, com controles e sem autoplay. Não é o master histórico de setembro descrito ao fim deste README. Dados do exemplo e do vídeo são fictícios.
- [x] Validação em 2026-10-05: build, Pint do controller e 11 testes públicos (132 asserções); Chromium na URL real em 1440/1024/768/390/320 px, claro/escuro, screenshots revisadas, sem overflow/erros JS. Conferidos teclado, toque emulado, foco/hover, alternância de tema, CTAs e reprodução do vídeo móvel. Celular emulado; sem aparelho físico. Header, rodapé, CSS global e página de Consultas preservados.

## 1. De onde vem cada aresta

| Direção | Origem | Custo | Estado |
|---|---|---|---|
| documento → empresas | `participacao_societaria` (dump da RFB, local), já projetado em `bens_encontrados` como `Bem::TIPO_EMPRESA` | **Gratuita na plataforma**, dentro das 15 grátis por dia de quem não assina (24/12/2026) | ✅ base carregada, competência 2026-07 |
| CNPJ → sócios (QSA) | ficha cadastral da minhareceita | **R$ 0 para nós e para o cliente**, em todos os planos | ✅ |
| documento → imóvel/marca/crédito | `spu_*`, `sigef_*`, `inpi_marcas_titular`, `bcb_valores_receber`, via `bens_encontrados` | já pago | ✅ |
| documento → imóvel por titular | `pesquisa_previa_bens` (ONR) | variável por UF | fonte pronta, protocolo travado |
| imóvel conhecido → visualização / inteiro teor | `registradores_matricula` · `registradores_certidao` (RI Digital/ONR) | variável por cartório | ✅ cotação antes do protocolo |
| parcela rural detalhada → CCIR | `sncr_ccir`, ofertado a partir do `codigo_imovel` que o `sigef_detalhes_parcela` publica | R$ 1,00 | ✅ no ar desde 2026-08-31 (`200` provado). O município da sede fica em branco no prefill de propósito — o do bem é o do cartório |

Fontes e preços vivem em [`../busca-de-bens/estado-atual.md`](../busca-de-bens/estado-atual.md). O canvas
não conhece provedor: ele lê `bens_encontrados` e `consulta_resultados`.

### 1.1 O que a linha AFIRMA (revisão de 2026-08-25)

A etiqueta da linha vinha da qualificação crua, e o vínculo era `socio` para tudo que saísse do QSA.
Três correções, todas medidas nas cinco investigações em produção:

| Situação | Antes | Agora |
|---|---|---|
| QSA publica **Administrador** / Diretor / Procurador | vínculo `socio`, etiqueta "Administrador", contado como Societário | vínculo `administrador`, filtro **Administração** próprio (`Bem::vinculoPorQualificacao()`) |
| participação **encerrada** com cargo | etiqueta "Sócio-Administrador", igual à viva | etiqueta "Ex-sócio"; o cargo desce para o drawer |
| apontamento do ONR (`INDETERMINADO`) | 19 linhas escritas "Vínculo não informado" | etiqueta "Apontamento"; a frase inteira fica no drawer |

Por que a primeira importa mais que as outras duas: a Receita publica, na **mesma** lista, quem tem
cota e quem só assina pela empresa. Chamar os dois de sociedade escreve na tela uma participação no
capital que a fonte nunca afirmou — em execução, é a diferença entre penhorar cota e não ter o que
penhorar. Pelo mesmo motivo, administrador morto **não** vira espólio: `marcarEspolio()` continua
valendo só para `socio`/`ex_socio`, e agora acerta porque as duas coisas deixaram de ser a mesma.

Toda aresta passou a carregar `vinculo_rotulo`, `explicacao`, `confianca_rotulo`,
`confianca_explicacao` e `qualificacao` — é o que o painel da linha mostra ("O que esta linha
afirma", relação · qualificação publicada · confiança · fonte · período). Aresta de **proveniência**
("consultado aqui") vai com confiança `null`: ela não afirma nada sobre o alvo, e antes o payload
carimbava `INDICIO` nela. Contato e endereço, que não existem no vocabulário de bem, têm rótulo e
explicação próprios em `GrafoService::RELACOES_FORA_DO_PATRIMONIO` — antes caíam no fallback e o
telefone da empresa era explicado como "pode ser dono, ex-dono, credor ou usufrutuário".

A correção desceu para a ESCRITA em 2026-08-25: `PatrimonioService` classifica pela qualificação
(dump da RFB) e pelo cargo (`vinculos_societarios` da Direct Data) antes de gravar, então `/app/bens`
e o dossiê dizem o mesmo que o canvas. As 9 linhas de empresa já persistidas foram conferidas — todas
com qualificação "Sócio"/"Sócio-Administrador", nenhuma muda de vínculo; não houve backfill.

## 1.1 O dono da placa (2026-09-04)

Veículo com `proprietario_documento`/`possuidor_documento` em `detalhes` deixa de ser um nó de bem
mudo: o dono de hoje vira **nó de pessoa consultável**, e entra na fila da caminhada como qualquer
documento — tem bens e sociedades próprias.

🔴 **A aresta sai do CARRO, não do alvo.** O que o cadastro de veículos afirma é "esta placa é desta
pessoa"; ligar alvo → dono direto inventaria uma relação pessoal que nenhuma fonte declarou. Quem lê
o quadro precisa ver por onde a ligação passa — é o que separa linha de investigação de palpite.

Vínculo `proprietario` (proprietário) ou `detentor` (possuidor), confiança `REGISTRO_OFICIAL`. Dono
que É o próprio alvo não vira nó: já está desenhado, e o vínculo da linha do bem já o diz.

O cruzamento com o cadastro do usuário sai de `App\Services\Patrimonio\DonosDeVeiculo`, calculado
uma vez por nível da caminhada (uma query) — ver `docs/produtos/busca-de-bens/estado-atual.md` §14.

## 1.2 As buscas reversas (2026-09-04)

`titular_telefone` e `titular_email` passaram a desenhar. As duas eram lidas só pelo detalhe da
consulta; no quadro, o dinheiro gasto nelas não aparecia.

🔴 **A pessoa pende do CONTATO, nunca do alvo.** É a armadilha inteira desta fonte: a busca foi
COBRADA na ficha do alvo, mas ela não afirma que a linha é dele — responde "quem a base diz ser o
titular DESTE número". A aresta do alvo com o número é de PROVENIÊNCIA ("a consulta partiu daqui");
quem sai do contato para a pessoa é a afirmação da origem.

🔴 **O e-mail sai TRACEJADO (`hipotese`), o telefone não.** Mesma assimetria que
`ResolverAlvoPorSemente::promoveSozinha()` já escrevia: o telefone tem registro que nomeia UMA
pessoa com endereço; o e-mail tem associação sem método declarado, e o smoke de 2026-08-27 devolveu
para um endereço pessoal conhecido alguém que NÃO é o titular. Linha cheia leria como fato.

Confiança `INDICIO` nos dois — agregador privado, sem fé pública. O nó do contato usa
`idInformacao()`, então CONVERGE com o mesmo número vindo da ficha da Receita ou da investigativa:
é aí que o quadro mostra que duas coisas eram a mesma.

⚠️ **Uma entrada por CONSULTA, não por documento.** A pergunta da busca reversa é um contato, e o
mesmo alvo compra uma por número. `resultadosPorDocumento()` devolve todos os resultados; um leitor
que ficasse no mais recente (como o da ficha investigativa, que é uma por alvo) desenharia UMA e
engoliria as outras. Medido em produção 2026-09-04: o cliente 512 tinha três buscas de telefone
pagas, com três números e três titulares diferentes.

O endereço consultado do e-mail vem de `_alvo_contexto` — o bloco da fonte só guarda a lista de
candidatos. Sem âncora a fonte não desenha; inventar um endereço para pendurar as pessoas seria
pior que não desenhar.

## 1.3 Começar por telefone, placa ou e-mail (2026-09-25)

O backend de semente (`criarPorSemente`, `/alvo/resolver`, `ResolverAlvoPorSemente`) existia desde
2026-08-27 e **nenhuma investigação foi aberta por ele** — medido em produção em 2026-09-25: zero
linhas com `alvo_tipo` placa/telefone/email. Duas causas, as duas na tela:

1. **A porta não se anunciava.** O campo dizia `Nome, CPF, CNPJ ou ***123456**`.
2. **O fluxo estava desligado no navegador.** O modal mandava `nome` em vez de `semente`, escondia
   a finalidade (obrigatória para semente) e chamava `/alvo/buscar`, que recusa semente. O canvas
   também: a raiz provisória de semente dizia "começou só com o nome" e chamava a mesma rota
   errada. E "Abrir canvas" lia `(67) 99999-9999` como CPF inválido e `ABC1D23` como nome curto.

O que a tela faz agora:

| Onde | Comportamento |
|---|---|
| Campo | ⚠️ revisto em 25/10/2026 (topo deste README): seletor **Comece por** acima do campo, radiogroup com CPF ou CNPJ · Nome · CPF mascarado · Telefone · Placa · E-mail e o preço efetivo de cada (`sementesParaATela()`); porta de semente desligada fica trancada e visível. O formato digitado move a seleção (`marcarPortaAtiva` → `selecionarModo`) |
| Porta clicada | ⚠️ revisto em 25/10/2026: **troca a entrada do próprio campo** (exemplo, teclado, máscara, status e botão com preço), sem modal. O modal continua sendo a confirmação paga — abre pelo botão, lendo o campo principal. `PORTAS_MODAL` segue fornecendo dica e alerta de formato de cada entrada |
| Abrir canvas / Enter | `detectarSemente()` roda ANTES do teste de documento e abre o modal |
| Modal | finalidade visível; botão `Abrir e descobrir o dono · R$ 1,00` (ou `o titular`); `POST /app/investigacao {alvo_tipo, semente, finalidade}` → `POST /{id}/alvo/resolver` |
| Resultado | um dono → entra no quadro; vários ou confirmação pendente → lista no modal com papel (Proprietário/Possuidor), selo Empresa e o contexto (modelo/cor do carro, endereço da linha) |
| Canvas | raiz de semente tem painel próprio (`blocoDescobrirDonoDaSemente`) que chama `/alvo/resolver` |

🔴 **Placa em nome de EMPRESA não vira alvo sozinha** (`ResolverAlvoPorSemente::motivoParaConfirmar`).
Locadora, frota e financeira aparecem no registro no lugar de quem usa o carro; promover abriria a
rede da Localiza em cima de uma pergunta sobre uma pessoa. O candidato volta com `aviso` e o usuário
confirma. Telefone de empresa segue promovendo — o CNPJ é a resposta.

**O ponto de partida fica no quadro depois da promoção** (`GrafoService::adicionarPontoDePartida`).
Antes, a placa sumia no instante em que o dono era descoberto e nada dizia por que ESTA pessoa. O
tipo sai de `Investigacao::tipoDaSemente()`, que deduz pelo formato normalizado de `alvo_semente`
(sem coluna nova — promovido, o `alvo_tipo` vira `documento`). A linha sai do identificador para a
pessoa, como em §1.1/§1.2:

| Semente | Nó | Linha | Confiança |
|---|---|---|---|
| placa | o card do veículo quando ele já é bem do alvo (`idBem`), senão nó `Placa` | `dono_pela_placa` | `REGISTRO_OFICIAL` |
| telefone | `idInformacao('telefone')` — converge com o mesmo número da ficha | `titular_da_linha` | `INDICIO` |
| e-mail | `idInformacao('email')` | `cadastro_no_email`, tracejada | `INDICIO` |

O nó nunca entra numa pasta (`Telefones · 10`) e o drawer abre com "Ponto de partida" e a ressalva.
⚠️ O endereço da linha que a resolução de telefone devolve **não** é persistido — jsonb não guarda
fato — e por isso não aparece no quadro depois. O carro da placa, sim: desde 2026-10-24 ele vira
bem do dono promovido (`VeiculoDaSemente`) e o ponto de partida é o card do veículo.

⚠️ **O bot não publica data do cadastro da linha.** Não há como mostrar "desde quando"; a ressalva
de número portado/reaproveitado vai escrita no modal, no painel do canvas e na linha do quadro.

Testes: `tests/Feature/Investigacao/AlvoPorSementeTest.php` (30), com banco próprio
`tests/phpunit-investigacao.xml` → `oficialdata_test_investigacao`.

## 2. 🔴 A restrição que define a tela: o CPF do sócio vem mascarado

A Receita publica `***550179**` no lugar do CPF do sócio PF — no QSA da minhareceita e no dump da
RFB. Medido na origem em 2026-08-23 (`minhareceita.org/00000000000191`).

A rede caminha **CPF → empresa**, mas **não caminha empresa → sócio PF** sozinha. Como o canvas
trata isso, e por que assim:

- o nó de sócio PF nasce no estado **`incompleto`**: borda tracejada e chip "Sem CPF". Ele existe
  porque a **sociedade é fato**; o que não está provado é a identidade. O botão **Buscar** oferece
  somente a participação societária local compatível com máscara + nome (§10); nenhuma fonte que
  exija o CPF completo é mostrada ou executada;
- 🔴 **nó mascarado nunca vira `Participante`/`Cliente`** — mesma regra do CNPJ mascarado do
  clearance (`CnpjMascaradoResolver`);
- quando a pessoa **já está no cadastro do usuário com o MESMO nome**,
  `GrafoService::promoverMascarados()` reconhece sozinho: casamento por máscara idêntica **e** nome
  canônico idêntico (`NomeCanonico`), com **colisão degradando para não identificado** — dois
  cadastros com o mesmo nome e máscara deixam o nó incompleto em vez de escolher um;
- 🔴 **quando a máscara bate e o nome não, o canvas PERGUNTA** (`sugerirIdentidades()`, F7). Era o
  buraco que deixava a rede errada em silêncio: a mesma pessoa é `LUCIA ELIZABETE DEVECCHI` na RFB
  e `Lucia` no cadastro, e exigir nome igual mantinha o nó incompleto **para sempre — inclusive
  quando o CPF inteiro já estava desenhado no próprio quadro, como a raiz da investigação**;
- ⚠️ promover o nó **reaponta as arestas** dele (`reapontarArestas`). Sem isso o sócio identificado
  aparece solto: o card completo é desenhado, a linha continua apontando para o `masc_…` que sumiu,
  o canvas descarta a aresta órfã, e a sociedade some da tela justamente quando se sabe **mais**
  sobre a pessoa.

Sócio **PJ** não tem o problema de identidade: o QSA informa o tipo e publica o CNPJ inteiro ou
somente a raiz de 8 dígitos (`cnpj_basico`). No segundo contrato, `Cnpj::daRaiz()` recompõe a matriz
`0001` e calcula os dígitos verificadores; a cadeia holding → operacional continua exata e o nó
nunca cai no estado “Sem CPF”.

## 2.1 A sociedade é conferida contra o QSA de hoje (2026-08-24)

O dump `socios` é o retrato de uma competência fechada (hoje 2026-07) e o arquivo sai com meses de
atraso. Toda empresa pendurada num sócio mascarado passa por `GrafoService::conferirSociedadeNoQsa()`
antes de virar nó:

| QSA da empresa nesta abertura | O que o canvas faz |
|---|---|
| publica a mesma máscara + nome canônico | desenha, com `conferencia_qsa: Sociedade confirmada…` |
| publica outros sócios e não a pessoa | **descarta o nó e a aresta** — dump vencido |
| não veio, ou veio vazio | desenha com `⚠️ Não conferida` na ficha |

⚠️ Participação **encerrada** não é conferida: ela existe porque sumiu do QSA. E QSA vazio nunca
desmente — empresário individual, natureza de exterior e ficha que não chegou têm todos QSA vazio,
e apagar por silêncio é o mesmo defeito do falso "nada consta".

A conferência mede VIGÊNCIA, não identidade: as duas pontas são a mesma evidência pública (máscara +
nome), então a aresta continua `INDICIO` e ninguém é promovido por ela.

## 2.2 Óbito e espólio (2026-08-24)

Nem o dump nem o QSA dizem que o sócio morreu — a Receita mantém o falecido publicado até a empresa
alterar o contrato social. O canvas relê três blocos já persistidos
(`GrafoService::BLOCOS_OBITO`, na ordem de qualidade da resposta).
As duas fontes Direct Data foram retiradas da oferta em 2026-09-02; os blocos históricos continuam
legíveis. Para novas consultas, o painel oferece a situação do CPF e a certidão de óbito:

| Bloco | Fonte | O que devolve |
|---|---|---|
| `obito` | Óbito por CPF (Direct Data) — histórico, fora da oferta atual | `consta_obito` + a **data** do falecimento, só com o CPF |
| `obito_parentescos` | Óbito e Parentesco (Direct Data) — histórico, fora da oferta atual | a mesma resposta somada aos parentes |
| `cadastro_pf` | Situação do CPF (Receita) — fixa | `falecido` + só o **ano**, e exige data de nascimento |

O canvas apenas **relê** esses resultados de `consulta_resultados`
(`GrafoService::obitosPorDocumento()`), sem disparar consulta nem cobrar. Fonte de óbito nova entra
em `BLOCOS_OBITO` — o carimbo do nó não pode ter uma segunda lista de "quem responde isso".

🔴 **Ausência de resposta não é "estava vivo".** Consulta indisponível, alvo não encontrado ou
veredito indeterminado deixam o campo NULO, e o bloco é ignorado: quem cai aqui é lido do resultado
anterior, nunca carimbado como vivo pela fonte que não respondeu.

- nó com óbito: chip vermelho **Óbito 2019** (sem gênero — a fonte devolve a data, não o gênero) e a
  linha `Óbito` no topo da ficha. O SELO continua sendo o ANO, que é o que cabe no card; a data
  completa vai no `meta.obito` junto da origem que respondeu (`obito_data` no nó);
- arestas `socio`/`ex_socio` que saem dele ganham `· espólio` (`marcarEspolio()`, passe único
  DEPOIS de `resolverIdentidades()`, que é quando o sócio promovido reaponta as arestas dele);
- a aresta **não** enfraquece: a participação é real e vale penhora. Muda contra QUEM ela corre —
  o espólio, no inventário — não SE ela corre.

🔴 `cadastro_pf` exige **CPF + data de nascimento**. O campo passou a existir no próprio painel do
nó: `requisitos_faltantes` (novo no contrato de `/acoes`) desconta do requisito o que o perfil PF da
conta já guardou, e quando sobra só `birthdate` o canvas coleta a data ali, grava em
`/app/consulta/nova/perfil-pf` e executa. Data vazia ou futura morre no navegador — 606/607 na
InfoSimples é FATURADO. Todo o resto (RG, nome da mãe, UF da busca) continua indo ao painel.

## 2.3 Situação do CPF e renda presumida no card (2026-10-11)

- [x] O card de PF mostra o selo da situação cadastral publicada pela Receita (`cadastro_pf`), com óbito mantendo prioridade. Cancelamento não gera óbito nem espólio; a ressalva fica nos detalhes.
- [x] Renda presumida aparece entre as primeiras linhas do card; renda familiar estimada, classe econômica e fonte da renda ficam nos detalhes, com origem Sollos e aviso de estimativa sem comprovação.
- [x] Cada fonte usa seu último bloco persistido, no escopo da conta, inclusive para pessoas no limite de profundidade. A ficha privada não substitui a situação da Receita. Sem cobertura de renda mostra “Sem informação”, sem inventar zero ou reutilizar valor anterior.

`GrafoService::comResumoPf()` reaproveita `blocosPorDocumento()` e o memo de resultados por nível.
Os resumos são rederivados na abertura/recarga; não entram no layout salvo nem disparam consultas.
Validação: cinco regressões de CPF/renda/óbito aprovadas (20 asserções), Pint e sintaxe JS;
Chromium com Blade/JS reais e respostas locais em 1440/390 px, claro/escuro, incluindo contraste,
alternância de tema, ficha, óbito prioritário e renda sem cobertura. A suíte completa teve 179
aprovados e nove falhas, reproduzidas nas cópias anteriores à mudança (177 aprovados/nove falhas).

## 2.4 Ficha da pessoa investigada (2026-10-11)

- [x] Resumo no topo do painel: nome, CPF canônico, idade calculada pelo nascimento disponível e situação da Receita. Óbito explícito mantém o destaque e a proveniência; cancelamento e silêncio sobre óbito não permitem inferir falecimento ou vida.
- [x] Situação cadastral tem destaque de 18 px no resumo (CPF cancelado/regular/suspenso etc.) e o selo do mapa escreve CPF junto ao status em uma linha própria abaixo do nome/documento, sem sobreposição. Identidade, comparativo e histórico priorizam o resultado concreto (**CPF cancelado/CPF suspenso**) em vez de “Consulta positiva/negativa”; quando a fonte só publica esse indicador genérico, exibem “Situação do CPF não informada”. Renda mostra o valor presumido, com ressalva de estimativa, sem banner genérico positivo/negativo.
- [x] Cinco grupos retráteis completam o resumo: **Identidade**, **Situação do CPF**, **Renda e perfil econômico**, **Relações e patrimônio**, **Consultas e evidências**. Filiação, contatos e outros atributos persistidos ficam separados por fonte; identidade nasce aberta com os dados completos da Receita Federal (oficial) e da Fonte privada, inclusive o nome em ambas; renda aberta e comparação expandida quando há situação oficial.
- [x] O fornecedor da base investigativa é apresentado ao cliente somente como **Fonte privada** em Identidade, comparativo, proveniência, familiares e histórico. O nome técnico fica restrito à documentação e à integração.
- [x] UF de nascimento informada no cadastro e UF do endereço do cadastro aparecem no resumo, separadas das **UFs deduzidas dos endereços**. O rótulo e a explicação declaram que a pista para buscar bens vem do endereço informado pela fonte e não confirma UF de nascimento. Essas pistas são relidas dos endereços já persistidos, com município, fonte e data em Identidade; somente siglas válidas e endereços reconhecidos por `EnderecoTexto` entram. A consulta pública da Receita não retorna UF de nascimento: ausência aparece como “Não informada”. Não inferir naturalidade pelo CPF, RG, CEP ou endereço nem preencher automaticamente o recorte de uma busca paga.
- [x] **Informar/Editar UF de nascimento** fica no próprio resumo: selecionar um botão de UF deduzida do endereço ou escolher manualmente entre as 27 UFs; somente **Salvar UF de nascimento** grava. O resumo distingue “Informada manualmente pelo usuário” de “Selecionada pelo usuário a partir de um endereço”, com data. `origem_ref.identidade.uf_nascimento` em Cliente/Participante guarda UF, origem, usuário, instante e endereços usados na escolha; preserva LGPD e demais metadados. A escolha da conta prevalece sobre o perfil global, que continua recebendo a UF para prefill. O servidor relê o acervo para validar a pista, sem chamadas externas. Uma futura fonte que retorne nascimento explicitamente exigirá contrato/normalização e origem de consulta próprios; nenhuma fonte atual é apresentada como fornecedora desse campo nem o navegador pode declarar essa origem.
- [x] `FichaPessoa::paraDocumento()` relê apenas `consulta_resultados` da conta, pela `pessoa_id` da ficha do documento, inclusive resultados órfãos pelo alvo preservado. Última tentativa de cada fonte é independente: não consultado, sem informação, indisponibilidade e andamento são estados distintos. Uma fonte bem-sucedida não desaparece porque outra falhou no mesmo lote. Respostas antigas permanecem no histórico completo, com acesso ao lote por fonte.
- [x] Só a consulta da Receita informa a situação do CPF, mesmo quando uma fonte privada é mais recente. O comparativo preserva os documentos consultados e retornados, datas e evidências de cada fonte. O histórico mantém o estado da execução privada sem classificar o CPF.
- [x] Familiares são indícios da fonte privada; sociedades e bens preservam vínculo, confiança e detalhes do acervo, sem o teto de 24 bens para PF. Relações do mapa permitem abrir o nó relacionado. Os cards continuam compactos, com CPF, óbito e renda, e os grupos dão acesso aos resultados completos.
- [x] Comprovantes locais existentes abrem pela rota protegida com `preview=1`; comprovante excluído não ressuscita pela URL da origem. Arquivo ausente/código de controle não vira link. A recarga após novas consultas atualiza o painel; resposta atrasada de um painel desmontado é descartada. Falha ao carregar a ficha oferece nova leitura local.

Contrato adicional do endpoint de informações: `ficha_pessoa` (resumo, identidade por origem,
CPF consultado e retornado por fonte, situação oficial, localização por endereço, renda, óbitos e histórico sem corte).
Implementação: `app/Services/Investigacao/FichaPessoa.php`, `DossieDoNo`,
`public/js/investigacao.js` e estilos locais do canvas. Sem nova migration, consulta externa ou cobrança.

Validação: `FichaPessoaTest.php` e `EditarFichaPeloCanvasTest.php`, **26 testes/147 asserções**, HTTP externo bloqueado e banco
`oficialdata_test_investigacao`; Pint e sintaxe JS aprovados. Suíte geral: **401 aprovados/17 falhas**
na rodada de implementação; as 17 falhas foram reproduzidas com cópias anteriores de `DossieDoNo`,
Blade e JS (preços/cotas antigos, nomes de fontes e expectativas visuais já divergentes).
Chromium com layout Blade/JS reais e snapshot da investigação 81, **1440/390/320 px, claro/escuro**:
contraste mínimo 4,5:1, Inter/piso 14 px, ausência de overflow/erro JS, alternância pelo controle
oficial, teclado, expansão, comprovantes, navegação SPA/voltar, recarga e estados de dados conferidos.
Os três comprovantes da investigação 81 foram lidos do armazenamento local: PDF válido e preview
com resposta 200 pela rota protegida, sem acessar a origem. As requisições do navegador são
interceptadas localmente. Limites: celular emulado, sem aparelho
físico; o grafo da validação usa derivação local de profundidade zero, com as relações imediatas,
e os estados alternativos são simulados. Capturas em `assets-privados/investigacao-ficha-20261011/`.

Reprodução visual sem chamar provedores nem escrever o banco de produção:

```bash
docker exec -i -e INV_FICHA_ID=81 oficialdata-app-1 php /dev/stdin \
  < tests/Frontend/fixtures/investigacao-ficha.php > /tmp/investigacao-ficha-81.json
node tests/Frontend/investigacao-ficha.test.mjs /tmp/investigacao-ficha-81.json
```

O exportador bloqueia HTTP, usa cache em memória e transação `READ ONLY`; snapshots e capturas
contêm dados pessoais e permanecem fora do versionamento.

## 3. Regra de ouro do que é salvo

> **O jsonb guarda LAYOUT e ANOTAÇÃO. Nunca guarda FATO.**

`investigacoes.grafo` guarda posição, viewport, nota, nó/imagem manual, vínculos declarados pelo
usuário, elementos removidos do quadro e os ids dos nós mascarados que o usuário escolheu ampliar
(`expansoes_mascaradas`). Essa última chave é **intenção
de expansão**, não resultado: razão social, sócio, vínculo, imóvel e confiança são re-derivados a
cada abertura. Congelar fato no jsonb faria a tela desenhar como vigente uma sociedade que a
competência seguinte da RFB já desfez, sem ninguém ver o desmentido — a mesma classe de defeito do
falso "nada consta".

A trava é a validação de `InvestigacaoController::salvar()`: o POST só escreve apresentação,
anotação e decisões locais do quadro. Nós `man_…`/`img_…` podem carregar `rotulo`, `sub`, `nota`,
`tipo_manual` e o identificador opaco da imagem; relações declaradas usam exclusivamente IDs
`lnk_…`; exclusões derivadas viram lápides locais. Campo de fato que chegue no payload é descartado,
e há teste para isso.

## 4. Arquitetura entregue

| Arquivo | Papel |
|---|---|
| `app/Services/Investigacao/GrafoService.php` | `derivar()` (BFS em lote, 1 query por classe de dado por nível) · `aplicarExpansoesMascaradas()` · `adicionarConsultas()` (§14-16, com `imovelDaConsulta()` e `bensPorLoteEFonte()`) · `mesclar()` (layout sobre fato) · `aplicarIdentificacoes()` · `promoverMascarados()` · `promoverPeloQuadro()` · `sugerirIdentidades()` · `reapontarArestas()` |
| `app/Models/Investigacao.php` | `layoutPorNo()`, `viewport()` (zoom sempre em 0,10–2,5 — ver §17.9), `expansoesMascaradas()` |
| `app/Models/IdentidadeDeclarada.php` | tabela `identidades_declaradas`: a identidade do sócio mascarado declarada pelo usuário, com escopo de conta |
| `app/Http/Controllers/Dashboard/InvestigacaoController.php` | index · criar · show · grafo (JSON) · salvar · excluir · **acoes** · **expandirMascarado** · **informacoes** · **identificar** |
| `resources/views/autenticado/investigacao/{index,canvas,em-breve}.blade.php` | lista, quadro, vitrine |
| `public/js/investigacao.js` | o canvas (vanilla, sem dependência): pan/zoom, arranjo, filtros reais, nós, ações discretas, drawer e persistência versionada do layout |
| `routes/web.php` · `ModuloRotas` · `PaletteRegistry` · `sidebar.blade.php` | rota, módulo `consultas`, Ctrl+K, item em CONSULTAS com selo `Breve` |
| `app/Services/Patrimonio/OfertasPatrimonio.php` | oferta de aprofundamento por bem, com prefill — **compartilhado com o dossiê `/app/bens`** |
| `tests/Feature/Investigacao/CanvasInvestigacaoTest.php` | suíte de regressão do canvas, ações e documentos registrais |

⚠️ A tabela `investigacoes` entrou na migration **existente**
(`2026_01_30_000...consulta_resultados`, a mesma de `bens_encontrados`), que já rodou — precisou de
**DDL manual**, aplicada em 2026-08-23. Registrada em [`../plataforma/schema.md`](../plataforma/schema.md).

### Por que o canvas é vanilla e não uma biblioteca de grafo

Três decisões carregam a fluidez, e todas as três são de ~10 linhas:

1. **Um único `transform`.** O `<svg>` das arestas e o `<div>` dos nós vivem dentro do mesmo
   `.inv-world`. Pan e zoom dentro do mesmo nível mexem numa matriz só; cruzar 55%/90% troca o
   detalhe e atualiza as âncoras, sem reorganizar os nós. O pan não re-renderiza DOM.
2. **Zoom ancorado no cursor:** `pos' = cursor - (cursor - pos) * (z'/z)`.
3. **Arrastar move só o card e as arestas dele.** A posição do card divide pelo zoom, senão ele foge
   do ponteiro fora de 100%.

⚠️ **Todo CSS do canvas é CSS puro com prefixo `inv-` e mora no `<style>` da própria Blade.** Não
existe uma segunda camada que espere o carregamento para mover toolbar, busca, filtros ou nós no
DOM: a geometria medida pelo motor é a mesma que chega à tela. Classe Tailwind inédita não sai no
bundle sem `npm run build`, e `public/build/` não está no git.

⚠️ **Arranjo automático em DUAS passadas.** A altura de um card só existe depois do DOM. Na primeira
passada o arranjo usa o palpite `ALTURA_PADRAO`; sem a segunda, os nós de um mesmo nível saem
**empilhados uns por cima dos outros** (visto no render de 2026-08-23, três sócios no mesmo
retângulo).

Um nível ganha **subcolunas balanceadas** quando é a ALTURA dele que decide o zoom do “ajustar à
tela” — ver §17.1. O caso real da Investigação 4 tem 18 imóveis, além de outros nós no mesmo nível:
uma coluna única passava de três mil pixels de altura.
O arranjo relacional introduzido no v6 e preservado no layout v10 mantém a profundidade real e abre
duas faixas verticais: relações societárias acima,
patrimônio abaixo. Empresa e imóveis encontrados a partir da raiz continuam no mesmo nível lógico,
mas deixam de parecer uma sequência falsa `empresa → imóvel`; o fan-out patrimonial também não
empurra sócios e empresas correlacionadas para a direita. Dentro da faixa societária, os nós são
agrupados pela assinatura exata dos pais: empresas exclusivas de uma PF, empresas compartilhadas
por duas PFs e empresas exclusivas da outra PF formam blocos separados, em vez de serem distribuídas
por round-robin. Nenhum fato é agrupado ou escondido. A chave técnica da fonte permanece no JSON,
mas cards e dossiê usam o nome comercial de `consultas.fonte_nome`, com fallback legível para
camel/snake case.

Relações cujo destino/origem é `imovel_*` aparecem no filtro **Imóveis**, inclusive quando a ONR
corretamente grava o vínculo `INDETERMINADO`; classificar o objeto não promove o alvo a proprietário.
O card de imóvel prioriza CNS, localização, data da pesquisa e ressalvas de cobertura. O dossiê
detalha matrícula, cartório, CNS, protocolo e fonte — todos dados já persistidos, sem nova consulta.

**A ficha do CNPJ também é rede, não rodapé do card.** Telefone, e-mail e endereço da ficha
cadastral viram nós derivados próprios, ligados à empresa. O id nasce do valor: duas
empresas com o mesmo telefone, e-mail ou localização convergem no mesmo ponto e tornam a correlação
visível. Esses fatos não entram no jsonb; somente posição, ocultação e anotação atravessam a
reabertura. O layout v9 dá a esses nós o card compacto de ícone + tipo + valor e mostra o rótulo de
cada aresta numa cápsula central, com o ponto na cor da confiança. A mesma cápsula é redesenhada na
exportação PNG.

Na auditoria de 2026-08-24, entre 30 fichas históricas com razão social, todas guardavam endereço,
8 tinham telefone e **nenhuma** guardava e-mail — o normalizador antigo o descartava. O canvas
agora completa lacunas pela ficha pública autenticada da Minha Receita, preservando o snapshot já
persistido e usando um orçamento único de até `RFB_ENRIQUECIMENTO_MAX` novas chamadas por abertura;
fichas em cache não consomem o teto. Se a origem continuar sem o contato, telefone/e-mail/endereço
do dump oficial de `Estabelecimentos` preenchem a lacuna em lote; só depois o cadastro da conta
entra como fallback **DECLARADO**, com badge “informado”, nunca como registro oficial. A rota
pública continua sem expor e-mail: o corte acontece em `paraVisitante()`, na fronteira anônima, e
não mais no payload interno compartilhado com a investigação.

O SPA religa a tela por `window.initInvestigacao` — nome derivado do slug `/app/investigacao`, o que
evita tocar em `resources/js/spa.js` (que exigiria build).

## 5. O que o canvas NÃO faz

- 🔴 **Não cobra.** Consultar usa o mesmo executor à la carte de `/app/consultas?documento=…`, o
  caminho único com cotação, saldo, safeguard LGPD, throttle e estorno. Exceção temporária da
  janela admin: a raiz mascarada lê o dump local diretamente; §10 registra a trava de abertura.
- 🔴 **Não expande sozinho** — nem a expansão grátis. Um alvo com 372 participações (o perfil de
  laranja profissional, medido no dump) viraria centenas de reais num clique.
- Teto de **300 nós** e profundidade **3**; o corte é declarado no status, não escondido.
- 🔴 **Não age em lote no que custa.** A seleção múltipla do §12 move, alinha, oculta e remove — e
  só. Consultar e guardar continuam sendo clique explícito, nó a nó, pelos dois motivos acima.

## 5.1 F2 — ampliar a rede de dentro do quadro (2026-08-23)

Clicar num nó abre o **dossiê**; a lupa discreta abre um único drawer com a relação societária e
todas as demais fontes aplicáveis que o canvas oferece àquele tipo. As reticências concentram
detalhes, anotação e remoção — consultas não têm uma segunda porta escondida ali. Preço, estado da
origem e motivo de manutenção continuam saindo do `CatalogoFontesAvulsas` — número escrito na tela
diverge do cobrado no dia seguinte.

| Endpoint | O que faz | Escreve? |
|---|---|---|
| `GET /app/investigacao/{id}/acoes?documento=` | expansões aplicáveis ao nó, com preço, disponibilidade e requisitos | não |
| `GET /app/investigacao/{id}/acoes?no_id=masc_…` | única expansão aplicável à identidade provisória: empresas por máscara + nome | não |
| `POST /app/investigacao/{id}/expandir-mascarado` | escolhe rederivar aquele nó pelo snapshot local da RFB | só o **id da intenção**, nunca empresas/vínculos |
| `POST /app/investigacao/{id}/identificar` | identidade do sócio mascarado: `conferir` · `confirmar` · `recusar` · `desfazer` | só a **declaração** (§9) |

**Cada nó vê doze ações, não noventa.** `EXPANSOES` no controller tem quinze chaves porque seis
delas dependem do tipo de pessoa (`investigativa_cpf`, `cadastro_pf` e `obito` só em PF; `cadastro`,
`sintegra` e `jucesp_completa` só em PJ); o restante é participação societária, seis buscas
patrimoniais e dois documentos registrais. Pesquisa Nacional de Bens (ONR), SPU, SIGEF/INCRA, INPI e Banco Central aparecem
**à la carte**; visualização da matrícula e certidão de inteiro teor completam o fluxo ONR como
escolhas independentes. Cada ação conserva preço, gate e requisitos próprios; o pack obrigatório
`busca-de-bens` saiu somente do canvas. O resto do catálogo continua em `/app/consultas`, linkado do
próprio painel: repetir a vitrine inteira aqui seria montar um segundo checkout.

**Quem cobra continua sendo `POST /app/consulta/nova/fontes/executar`.** O canvas escolhe as chaves
e chama o MESMO endpoint do painel à la carte; nenhum débito nasce no módulo. Depois ele acompanha
o lote por polling de `/app/consulta/lote/{id}/status` e **recarrega a rede** — os nós novos vêm da
derivação, não de um parser paralelo em JavaScript.

⚠️ **A recarga espera 1,5 s depois do estado terminal, e repete 4 s adiante.** O `FecharLoteService`
marca o lote como concluído DENTRO da transação e só então projeta os bens (`persistirScores` →
`PatrimonioService::persistir`). Recarregar no milissegundo da virada pega a rede sem os nós que a
consulta acabou de comprar.

🔴 **Fonte que exige dado que o quadro não tem** (nascimento, RG, UF ou identificação registral do
imóvel) não é executada daqui: o cartão vira um caminho para o painel, que tem o formulário.
Visualização e inteiro teor exigem matrícula/CNM, número e município do cartório e UF; não são busca
reversa por CPF/CNPJ. Mandar o POST sem o campo ou reprova em `aplicavelPara()` ou vira `606`/`607`
**faturado** na origem.

**Guardar usa o `resolverAlvo` de sempre, sem o modal genérico.** A posição do nó já responde ao
vínculo: a raiz entra em `clientes`; os documentos encontrados entram em `participantes` como
`investigado` da raiz. Para CNPJ, a razão social vem da ficha pública da Minha Receita e a digitação
fica como fallback; para PF, a finalidade LGPD continua obrigatória. O servidor rederiva tudo da
investigação e ignora tentativas do payload de trocar raiz e relacionado.

## 5.2 F3 — do bem localizado para o documento que o descreve (2026-08-23)

O nó de imóvel carrega o **próximo passo vendável**, com o preço e a URL já preenchida
(matrícula · cartório · município · UF). É o atalho que fecha a cadeia:

```
pesquisa prévia / SIGEF  →  imóvel no quadro  →  matrícula no cartório certo
```

🔴 **A regra estava partida ao meio e foi extraída para `App\Services\Patrimonio\OfertasPatrimonio`.**
O catálogo das ofertas morava no `BuscaBensController`; o filtro por bem e a montagem da URL com
prefill moravam **dentro da blade** do dossiê. O canvas teria de copiar a metade que está no
template — e prefill divergente não é cosmético: manda o pedido para o cartório errado, e
emolumento pago não estorna. Hoje as duas telas leem do mesmo serviço.

⚠️ **São links para `/app/consultas`, não execução inline**, e por dois motivos concretos: a
matrícula é repasse de emolumento (o valor só existe depois de escolher a serventia) e o formulário
do imóvel é do painel.

Duas correções que só apareceram ao **olhar o render**:

- os dois botões saíam rotulados **"Ver a matrícula 45281 assim mesmo"**. A condição da ressalva era
  `prefill_imovel`, que o `sigef_detalhes_parcela` também tem — ele prometia um documento que não
  entrega. Hoje a ressalva é da matrícula, e só dela;
- o aviso vermelho do INCRA aparecia sob as duas ofertas pelo mesmo motivo. O texto virou
  `oferta['ressalva']`, emitido pelo serviço: as duas telas que vendem a oferta dizem a mesma coisa.

## 6. F4 — acabamento entregue

Nó manual com título/apoio editáveis, busca que preserva o contexto da rede e exportação PNG estão
entregues. A decisão de desenho e os limites de persistência estão em
[`f4-acabamento.md`](f4-acabamento.md).

### 6.1 Vínculos manuais, imagens e exclusão real do quadro (2026-08-23)

Qualquer par de elementos — pessoa, empresa, bem, nota ou imagem — pode ser ligado manualmente.
Cada card expõe conectores nas duas laterais: o usuário arrasta uma linha provisória, solta sobre
outro elemento e nomeia a relação, como num editor visual de fluxo. Não existe modo escondido nem
botão de seleção na toolbar; `Enter`/`Espaço` no conector oferece o equivalente por teclado. A linha
nasce tracejada e identificada como declaração do usuário; ela nunca recebe confiança/fonte de uma
relação derivada. Clicar numa linha abre seu painel: relação manual permite editar o rótulo, e
qualquer linha pode ser apagada só daquele quadro.

**Inserir imagem** aceita JPG/PNG de até 10 MB. O arquivo usa o armazenamento privado e a quota da
conta (`ArquivoUsuarioService`); o jsonb guarda apenas o identificador opaco e a apresentação do
nó. O preview continua autenticado por `/app/arquivos/{id}/preview`, e a exportação PNG incorpora a
imagem como data URL antes da rasterização. Apagar o nó do canvas não destrói o arquivo da central
`Meus Arquivos` — são duas intenções diferentes.

**Remover do quadro não apaga a origem.** Nota/imagem sai de `grafo.nos`; nó derivado ganha uma
lápide em `nos_removidos`; linha derivada ganha `arestas_removidas`; vínculo manual sai de
`arestas_manuais`. Assim o elemento não reaparece na abertura seguinte, mas cadastro, consulta e
fato de origem permanecem preservados. A remoção também elimina do quadro as linhas órfãs e pode
ser desfeita imediatamente com `Ctrl/Cmd+Z`. Para fatos derivados, também pode ser revertida depois,
inclusive após reabrir a investigação, em **Itens removidos**; conteúdo manual apagado não vira
lápide e só tem o desfazer imediato. Os rótulos da lista são rederivados da fonte vigente e nunca
congelados no jsonb. Uma nova consulta respeita a decisão local: não ressuscita o elemento
silenciosamente e avisa no card quando reencontra vínculo que continua removido. O minimapa foi
removido; enquadramento e zoom seguem na toolbar.

Associação manual tem uma saída direta: ao passar o mouse sobre a linha — ou focá-la pelo teclado —
aparece um **× no ponto médio**. O controle fica com 24 px visuais independentemente do zoom, remove
somente `arestas_manuais` e salva imediatamente; relações derivadas de fontes não exibem esse ×.

## 7. F5 — decisão no nó, dossiê no canvas (2026-08-23)

O card expõe no hover, foco ou seleção apenas duas ações circulares: **Consultas e relações** (lupa)
e **Informações** (reticências). O clique simples abre Informações; teclado (`Enter`/`Espaço`)
produz o mesmo resultado. A lupa abre um **drawer sobreposto à direita** com todas as ações
aplicáveis do canvas — relação societária, buscas patrimoniais e documentos — e preserva o caminho
único de cotação, saldo e estorno. O drawer não participa do layout: abrir “Lucia · CPF · Buscar”
não tira 320px do canvas nem desloca visualmente a rede; em tela estreita ele vira uma folha
inferior. Os cards do drawer usam as mesmas marcas institucionais locais de `/app/consultas`
(`config/orgaos.php`) e o mesmo fallback de monograma — nenhuma imagem externa ou identidade
visual paralela.

**Informações usa o mesmo drawer**, com título, documento e conteúdo do dossiê: ligações do grafo,
relação como cliente/participante, consultas já realizadas, bens encontrados, certidões emitidas e
processos/movimentações já presentes no acervo do usuário. Para CNPJ, acrescenta a ficha aberta da
RFB via Minha Receita com cache de 12 h — leitura gratuita, sem criar consulta nem cadastro. Existe
um único painel contextual por vez; trocar o nó troca o contexto sem cobrir a rede com janelas. O
estado do painel é transitório e não entra em `st.nos`, no layout salvo nem na exportação. Os
resultados permanecem dentro da execução correspondente na trilha cronológica — inclusive quando
há retry — e cada cartão continua sendo montado pelo `ResultadoDetalhePresenter`, com fatos
principais, listas, link do lote e o preview protegido de comprovante usado em Consultas.

Na expansão `participacao_societaria` de uma **PF**, o clique não executa imediatamente: antes de
qualquer cobrança, um modal mostra o nome e o CPF completos e exige duas confirmações separadas —
nome civil completo, sem abreviação, conforme documento oficial; e CPF pertencente à mesma pessoa.
O nome pode ser corrigido ali: antes da consulta, o canvas chama o endpoint canônico do perfil PF
com `atualizar_nome_ficha=true`, sincroniza a ficha Cliente/Participante e redesenha o card; o mesmo
valor segue em `dados_pf` para a busca e fica no perfil privado. A confirmação reduz erro de
cadastro e falso casamento, mas não muda o teto da fonte: como os dígitos ocultos não existem no
dump, o resultado continua `INDICIO`. Para **PJ não há modal**: o CNPJ vem completo ou como raiz de
8 dígitos calculável pela regra oficial da matriz, e o cruzamento é exato.

`GET /app/investigacao/{id}/informacoes?documento=` é leitura autenticada e limitada; ele nunca
envia o json bruto de uma fonte nem permite consultar acervo de outra conta. A única leitura fora
do acervo é a ficha cadastral pública de CNPJ, normalizada e reduzida a campos de apresentação.

## 8. F6 — guardar raiz e entidades relacionadas (2026-08-23)

O quadro tem duas classes de cadastro. A **raiz** é a pessoa ou empresa cuja diligência o usuário
abriu e escolheu guardar; ela vira `Cliente`, a entidade que organiza o caso. Os demais CPF/CNPJ
descobertos são entidades observadas e viram `Participante` dela. Essa distinção não cria papel em
`clientes`: a procedência fica em `origem_tipo=INVESTIGACAO` e no `origem_ref`.

**A porta responde por si** (mesma regra das portas de `papel`, F2 da identidade). O canvas não
pergunta mais nada sobre vínculo:

| O que | Destino | Metadado |
|---|---|---|
| alvo principal | `Cliente` | `origem_tipo=INVESTIGACAO`; sem `papel`; FK `investigacoes.alvo_cliente_id` |
| entidade relacionada | `Participante` da raiz | `papel=investigado`, `origem_tipo=INVESTIGACAO` |
| trilha | `origem_ref` | `{investigacao_id, investigacao_nome, criado_em, lgpd}` |

🔴 **Só a raiz vira Cliente.** A trava é de servidor, não de tela: com `origem=investigacao`,
`resolverAlvo` compara o documento com `investigacoes.alvo_documento`. Payload forjado não promove
um relacionado. Se a raiz já era participante, o clique a promove pelo trigger de identidade; se
um relacionado já pertence a outro cliente, o vínculo existente é preservado e a operação é
recusada. Relacionado só pode ser guardado depois da raiz.

**Nenhum RELACIONADO nasce sozinho.** Expandir a rede não cadastra ninguém: guardar um nó
descoberto é clique explícito do usuário, nó a nó. Uma rede de laranja profissional (372
participações medidas no dump) despejaria centenas de participantes de uma vez, e o teto de 300 nós
do quadro viraria teto de carteira.

🔴 **A RAIZ é a exceção, e desde 2026-08-26 ela nasce junto com o quadro** — ver §8.1. A regra
acima dizia "nada nasce sozinho" e valia para os dois; o que a motivava, porém, era só o fan-out,
que a raiz não tem: ela é UM documento, digitado de propósito por quem abriu a diligência.

**A finalidade de LGPD é da diligência, não do documento.** `POST /app/investigacao/{id}/finalidade`
declara uma vez, e cada PF guardada dali herda o texto em `origem_ref.lgpd`. `resolverAlvo` lê a
finalidade **do banco**, nunca do payload — a trilha tem de carregar o que o usuário declarou, e
não o que um cliente resolveu mandar. Declaração não se sobrescreve: rodar de novo devolve a
primeira (`ja_declarada`); trocar o motivo de uma diligência é abrir outra.

Na lista `/app/participantes`, esses alvos ganham o filtro **Investigação** e o badge leva de volta
ao quadro. Não ficam escondidos: papel e origem classificam, nunca fecham porta (regra dura nº 4 de
[`../../plataforma/identidade/README.md`](../../plataforma/identidade/README.md)).

Para CNPJ sem cadastro, `FichaCadastralPublica` consulta a Minha Receita com cache e sugere a razão
social oficial no card. O dump oficial da RFB possui razão social em `Empresas`, mas a carga local
atual importa somente `Socios*.zip`; por isso o dump local não é usado como fallback inexistente.

## 8.1 O alvo vira Cliente na ABERTURA (2026-08-26)

Até aqui, `criar()` só **ligava** um cliente que já existisse: quem investigava um documento novo
abria o quadro e o alvo não existia em lugar nenhum da conta. Guardar era um clique a mais, dentro
do canvas, que quase ninguém dava — e sem a raiz guardada o `resolverAlvo` recusa salvar qualquer
relacionado ("Guarde primeiro o alvo principal"). O caso inteiro ficava preso atrás de um passo
invisível.

Agora a abertura guarda. Quem escreve é a ação única
[`App\Actions\Investigacao\GuardarRaizComoCliente`](../../../app/Actions/Investigacao/GuardarRaizComoCliente.php),
chamada por `criar()` depois de a investigação existir.

| Alvo | O que a tela pede | De onde vem o resto |
|---|---|---|
| **CPF** | nome completo (opcional) · **finalidade LGPD**, se houver nome · nascimento (opcional, recomendado) | nada — CPF não tem cadastro público |
| **CNPJ** | nada, se a RFB publicar | `FichaCadastralPublica` (minhareceita, grátis, cache 12 h) preenche razão social, situação, natureza, porte, capital, CNAE, UF e município via `AtualizarFichaCadastralService` |

### Abrir não exige cadastro (2026-08-28)

A primeira versão desta regra **barrava** o CPF novo sem nome. Ela foi derrubada: abrir não
consulta, não cobra e não trata dado pessoal nenhum — o quadro só relê o acervo da conta e o
snapshot público da RFB. Exigir cadastro ali cobrava o preço (atrito no passo 1) por um benefício
que só aparece muito depois, e barrava justamente o caso mais comum de quem chega com uma intimação
na mão: só o documento. O caminho "quadro aberto SEM cliente, com motivo declarado" já existia e já
rodava para o CNPJ; hoje o CPF usa o mesmo.

Sobra **uma** trava, e ela é sobre o CADASTRO, não sobre a abertura: **nome digitado + finalidade
curta = 422**. Nome digitado é intenção declarada de guardar o alvo agora, e guardar PF é tratar
dado pessoal. Deixar passar abriria o quadro e engoliria o cadastro em silêncio
(`finalidade_pendente`), o que é pior que a recusa — o usuário digitou o nome justamente para
cadastrar. A tela reflete a regra: o campo de nome é **opcional**, e o campo de finalidade **só
aparece quando há nome digitado**.

| Entrada | Abre? | Cadastro |
|---|---|---|
| CPF, sem nome | sim | pendente (`nome_pendente`); o canvas marca o card da raiz com **Cadastro pendente** |
| CPF, com nome e sem finalidade | **não** — 422 `campo: finalidade` | — |
| CPF, com nome e finalidade | sim | criado |
| CPF que já é cliente/participante | sim | ligado; não pede nada (não trata dado novo) |
| CNPJ | sempre | razão social pública, ou pendente com motivo |
| CPF mascarado | sim, com nome civil | nunca vira cliente (`mascarado`) |
| só nome / razão social | sim | nunca vira cliente (`so_nome`) |

**Reabrir nunca passa a exigir nada.** A trava só vale para investigação NOVA: quem abriu antes da
regra não pode ser barrado por ela.

**O cadastro é consequência da abertura, nunca condição dela.** Quando não dá, `criar()` devolve
`cliente_motivo` e o quadro abre assim mesmo. Os cinco motivos, todos declarados como constantes na
ação: `mascarado` (a RFB publica 6 dígitos; cadastro sobre máscara não identifica ninguém) ·
`nome_pendente` (conferido ANTES de `finalidade_pendente`: sem nome não há cadastro possível, e
pedir base legal para cadastrar ninguém é frase sem saída) · `finalidade_pendente` · `ja_participante` (promover exige a checagem de movimento
que vive no `resolverAlvo` — reimplementá-la aqui seria uma segunda verdade sobre a mesma
invariante) · `teto_do_plano`.

⚠️ **A criação passa pelo chokepoint `EntitlementService::firstOrCreateClienteComCap()`**, o mesmo
do import XML e do "decidir depois". Hoje `limiteClientes()` devolve `null` (ilimitado) e ele nunca
recusa; se o teto for ligado um dia, o caso já degrada certo em vez de estourar.

### 8.1.1 Descobrir o nome a partir do CPF — a única rota paga do grupo

Quem não sabe o nome do alvo topava com um muro: o campo é obrigatório e não há cadastro público de
CPF. `POST /app/investigacao/identidade` resolve isso pelo bot (`/cpf3`) e devolve nome, nascimento
e filiação para **preencher o formulário** — não cadastra ninguém.

🔴 **Por que não é uma `Fonte` do catálogo.** A `InvestigativaCpfFonte` faz a MESMA chamada, mas o
executor canônico cobra contra um alvo já cadastrado. Aqui o alvo não existe: é o nome dele que
falta. Usar a fonte exigiria criar o cadastro anônimo primeiro, que é justamente o que a abertura
passou a recusar. É o mesmo motivo pelo qual `BuscarCpfPorNome` (§9) também debita direto.

- **Finalidade obrigatória** (`min` = `advocacia.sensivel.finalidade_min`) — é busca de dado de
  gente a partir de dado de gente, e é a MESMA finalidade que o POST de abertura grava.
- **Estorna** quando a ponte não responde: o cliente não assume o risco da origem. Sem retry
  automático — a mensagem pode ter saído.
- **Idempotente por chave**, e o retry é conferido ANTES do atalho do perfil PF. A ordem importa:
  `priv_cpf_cadastro` guarda nome, nascimento e filiação, mas **não o sexo** — consultado primeiro,
  ele faria um retry HTTP devolver uma resposta MENOR que a original.
- **Não recobra o que já se sabe.** Identidade já no perfil PF volta com `preco: 0`, mesmo sob uma
  chave de idempotência nova.

## 8.2 Começar sem documento nenhum: só o nome (2026-08-26)

A porta de entrada exigia CPF, CNPJ ou máscara. A busca-viva do campo aceita nome desde a F-porta,
mas só varre o **acervo da própria conta** — então quem chega com a intimação na mão, o nome dito no
telefone e nenhum cadastro parava ali: a lista dizia "nada casa com FULANO" e mandava colar um
documento que a pessoa não tem. Esse era o beco.

Agora a diligência abre sem documento. `investigacoes.alvo_documento` virou **nullable** (delta
aplicado em produção em 2026-08-26; a migration `2026_01_30_100000_create_consulta_resultados_table`
foi editada no mesmo commit) e `alvo_tipo` ganhou dois valores provisórios.

| `alvo_tipo` | O que é | `alvo_documento` |
|---|---|---|
| `documento` | CPF/CNPJ inteiro | preenchido |
| `cpf_mascarado` | os 6 dígitos que a RFB publica | a máscara |
| **`nome`** | só o nome de uma PESSOA | **nulo** |
| **`razao_social`** | só a razão social de uma EMPRESA | **nulo** |

🔴 **São duas constantes e não uma com um campo `tipo_pessoa` ao lado**, porque PF e PJ não
compartilham nada no caminho de resolução — e é esse caminho que a coluna precisa endereçar.

### 8.2.0 A porta: uma linha, e o resto no modal

Quando o texto digitado não é documento, tem pelo menos duas palavras e **nada na conta casa com
ele**, a busca oferece abrir assim mesmo. A oferta é **uma linha** de altura fixa:

```
Nada na sua conta casa com "Guilherme Rigonati". → Abrir diligência só com o nome
```

🔴 **A escolha inteira mora no modal `#modal-alvo-por-nome`** — pessoa × empresa, com o preço em
cada botão, mais a finalidade (pessoa) ou o aviso de cobertura parcial (empresa).

**Confirmar no modal ABRE E BUSCA, no mesmo clique (2026-08-26).** Até então o botão só criava a
diligência e mandava o usuário ao canvas, onde ele encontrava um painel com um botão para fazer a
busca que já tinha pedido — o nome digitado, o tipo escolhido e a finalidade declarada, e ainda
faltava um clique dentro de outra tela. Hoje o clique encadeia `POST /app/investigacao` →
`POST /{id}/alvo/buscar`, e o rótulo diz o que vai acontecer: **`Abrir e buscar o CPF · R$ 1,00`**
(pessoa) ou **`Abrir e procurar o CNPJ`** (empresa, grátis).

| Resultado da busca | O que a tela faz |
|---|---|
| **um só candidato** | o servidor já promoveu o alvo; o quadro abre com o documento no lugar |
| **vários** | os homônimos aparecem **no próprio modal**; escolher chama `/alvo/definir` e entra |
| **nenhum** | o erro explica, e o modal oferece `Abrir o quadro assim mesmo` |
| **origem fora / falha** | idem: a diligência JÁ existe, e esconder o link dela seria pior |

🔴 **O modal não fecha enquanto a chamada paga está no ar.** `Escape`, véu e Cancelar viram aviso.
Fechar ali tem dois desfechos e nenhum bom: ou a resposta atira o usuário para outra tela depois de
ele mandar cancelar, ou ela é descartada e o R$ 1,00 compra uma tela que ninguém viu. A bandeira cai
em `finally` — se caísse só no caminho feliz, o primeiro erro trancaria o modal para sempre.

🔴 **Com o alvo já promovido, o botão NÃO volta a clicar.** A troca de tela do SPA é assíncrona, e um
segundo clique naquela janela reabriria o fluxo inteiro: `alvo_nome_canonico` foi zerado na promoção,
o mesmo nome não reencontra este quadro, e sairiam um quadro DUPLICADO e uma segunda cobrança.

⚠️ **`base_indisponivel` não é "nada consta".** O dump da RFB fora do ar devolve zero empresas com
esse status, e a tela dizia "nada encontrado para este nome" — afirmando o que ninguém verificou. Os
dois textos são distintos no modal e no painel do canvas.

⚠️ **O preço do modal vem de `telegram.skynet.precos.nome`, não de `.cpf`.** São duas buscas
diferentes (`/nome` parte do nome, `/cpf3` parte do CPF) com chaves de preço separadas; o botão
anunciava a segunda e cobrava a primeira. Hoje o controller manda `buscaCpfPorNome` (preço + gate)
para a view, e o modal escreve os dois no dataset — o JS precisa do gate para não gastar uma ida à
rede atrás de um 503 que a tela já podia prever.

🔴 **A chave de idempotência é UMA por abertura do modal, e zera junto com o resto.** Reaproveitá-la
devolveria do cache (10 min, no servidor) o resultado do nome ANTERIOR — e o usuário abriria um
quadro com o CPF de outra pessoa. Dentro da mesma abertura ela é o contrário: repetir depois de um
erro de rede traz a mesma lista **sem cobrar de novo**.

O motivo é de layout, e é o mesmo defeito que a tela já pagou duas vezes. A primeira versão punha
tudo inline: um bloco de ~150 px que **aparecia e sumia a cada tecla** que cruzava o limiar de duas
palavras, e crescia de novo ao escolher "pessoa" (abre a finalidade) — empurrando a prévia e a lista
para baixo no meio da digitação. É a mesma classe de problema que obrigou o esqueleto da prévia a
nascer com 140 ms de atraso (§ "Esqueleto") e o menu do usuário da sidebar a virar popover
(`docs/plataforma/sidebar.md`): **crescer no fluxo rouba altura de quem está embaixo.**

⚠️ **O modal abre por CLIQUE, nunca sozinho.** Modal que aparece enquanto a pessoa digita
interrompe alguém que ainda não pediu nada — a linha convida, o clique decide. Cada abertura
recomeça do zero (tipo e finalidade zerados): o tipo escolhido da vez anterior não é resposta para
um nome novo, e finalidade sobrando na caixa viraria declaração de outra diligência.

O `Escape` é registrado **uma vez**, no sinal de limpeza do SPA, e guardado pela visibilidade do
modal — não num ciclo de `add`/`remove` por abertura, que vaza quando a navegação troca a tela com
o modal aberto (regra de `feedback_spa_listener_cleanup`).

### 8.2.1 O quadro provisório

`GrafoService::derivarSomenteNome()` desenha UMA raiz e nada mais: `estado = incompleto`,
`documento = null`, `raiz_provisoria`, `exige_confirmacao` e a marca própria **`so_nome`** — que é o
que distingue do nó mascarado. Nenhuma origem é consultada e nada é cobrado ao abrir.

A marca importa porque o drawer bifurca nela: o nó mascarado abre `blocoIdentificar` ("informe o CPF
inteiro", conferido contra os seis dígitos), e a raiz só-nome abre `blocoDescobrirAlvo`. Uma tela só
para os dois pediria o CPF inteiro justamente a quem abriu a diligência por não saber o CPF.

### 8.2.2 Descobrir o documento

`POST /app/investigacao/{id}/alvo/buscar` — dois caminhos que não se parecem:

| Alvo | Origem | Custo | Devolve |
|---|---|---|---|
| pessoa (`nome`) | bot, `/nome`, via `BuscarCpfPorNome` | `telegram.skynet.precos.nome` (R$ 1,00) | CPF, nascimento e sexo de cada homônimo |
| empresa (`razao_social`) | dump local da RFB | **R$ 0,00** | CNPJ inteiro de cada empresa com aquela razão social |

**O serviço da pessoa é o MESMO do nó mascarado**, com a máscara agora nullable: débito, estorno,
trava e idempotência num caminho só. A diferença é o filtro e **onde** a conclusão é escrita.

🔴 **Candidato ÚNICO é promovido pela própria busca (2026-08-26), e a resposta volta com `definido`**
— o mesmo payload de `/alvo/definir`, sem segunda cobrança. Vale para os dois caminhos: um CPF, um
CNPJ. Antes a lista de um item só ainda exigia um clique de confirmação: uma pergunta sem
alternativa, feita depois de a busca já ter sido paga, que deixava o quadro parado a um passo do
fim. Com **dois ou mais** candidatos nada é decidido — aí a escolha é do usuário, e ela é real.

⚠️ Os dois caminhos de escrita são o mesmo método: `InvestigacaoController::promoverAlvo()`, privado,
chamado pela rota `/alvo/definir` (depois de validar a escolha do usuário) e pela `/alvo/buscar`
(quando não há escolha a fazer). Duplicar o bloco faria a promoção automática divergir da manual
justamente no que ela tem de delicado — zerar `alvo_nome_canonico` e cadastrar o alvo como Cliente.

⚠️ **A promoção automática do nó MASCARADO é outra coisa e continua exigindo a máscara**
(`BuscarCpfPorNome::confirmar()`, que grava `IdentidadeDeclarada`): lá a chave de identidade é
`(user, máscara, nome canônico)`, e sem os seis dígitos não há o que gravar. Os dois autos não se
misturam — um promove o ALVO da diligência, o outro declara a identidade de um NÓ.

**A empresa sai do dump por um detalhe do layout da RFB:** quando o sócio é pessoa jurídica
(`ident_socio = 1`), `nome_socio` é a razão social dela e `doc_socio` é o **CNPJ inteiro**, sem
máscara. Busca reversa por nome empresarial não existe em provedor nenhum que a plataforma compra —
InfoSimples e DirectData recebem CNPJ, e o bot só resolve pessoa —, então este é o único caminho que
temos.

⚠️ **A cobertura da empresa é PARCIAL, e a resposta carrega o aviso.** Só aparece quem é sócia de
outra: holding, empresa de grupo, controladora. Empresa que não participa de ninguém não está no
arquivo de sócios, e "nada consta" ali **não** quer dizer que ela não existe.

⚠️ **Custa uma varredura.** O snapshot tem 28 M linhas / 2,76 GB e é indexado só por `doc_socio`
(`ImportadorSocios::indexar()`). Medido em produção em 2026-08-26: **2,91 s** para um nome comum.
Cabe num botão explícito com indicador de espera; **não** cabe em busca-viva por tecla. Se virar
caminho quente, o índice em `nome_socio` (~1,5 GB, mais minutos na carga mensal) entra com número de
uso na mão — não antes.

### 8.2.3 Definir o alvo

`POST /app/investigacao/{id}/alvo/definir` promove: `alvo_tipo` vira `documento`, a coluna é
preenchida, `alvo_nome_canonico` é **zerado** (com documento no lugar ele deixa de ser a chave da
linha; mantê-lo faria uma segunda abertura pelo mesmo nome cair neste quadro) e o alvo vira Cliente
pelo **mesmo** `GuardarRaizComoCliente` da abertura (§8.1).

🔴 **Anda em UM sentido só.** Investigação que já tem documento não é reapontada: o quadro inteiro —
layout, notas, vínculos manuais, consultas pagas — foi montado em cima daquele alvo, e trocá-lo por
baixo transformaria o trabalho salvo em legenda de outra pessoa. Alvo diferente é investigação
diferente. O tipo do documento também precisa casar com o do alvo: raiz de pessoa não vira CNPJ.

**Finalidade LGPD:** pessoa exige **já na abertura**, e a régua aqui é diferente da do CPF do §8.1 —
lá ela guarda o CADASTRO, aqui guarda a BUSCA. O único passo seguinte de um alvo só-nome de pessoa é
pesquisar dado pessoal a partir de dado pessoal, e a declaração é pré-requisito dele. Empresa não
pede: PJ não é titular de dado pessoal, e a busca dela é leitura de base pública local.

## 9. F7 — a identidade do sócio mascarado: sugerir, confirmar, desfazer (2026-08-23)

O quadro que motivou a fase: raiz `Lucia` → `DEVECCHI & CAMPOS LTDA` → QSA da própria empresa
devolve `LUCIA ELIZABETE DEVECCHI`, mascarada. A máscara `***400228**` é **exatamente** a do CPF da
raiz, desenhado a dois centímetros dali, e mesmo assim o nó nascia `Sem CPF` e assim ficava.

🔴 **A causa era usar o NOME como chave de identidade.** `promoverMascarados()` exigia máscara +
nome canônico idênticos contra o cadastro; o cadastro do usuário chamava a pessoa de `Lucia`.
Nenhuma quantidade de confirmação resolvia, e o botão "Conferir" — que só validava e oferecia
*guardar na base* — não tinha efeito nenhum para quem já estava na base (`guardavel: false`): daí a
sensação certeira de que **clicar não fazia nada**. Não fazia mesmo: não existia onde guardar
"este nó mascarado é este CPF".

**A identidade tem quatro caminhos, em ordem de força:**

| Caminho | Quem decide | Automático? |
|---|---|---|
| declaração do usuário (`aplicarIdentificacoes`) | quem investiga | sim, nas aberturas seguintes |
| máscara **+** nome canônico no cadastro (`promoverMascarados`) | o par, que é inequívoco | sim |
| máscara **+** CPF único já no QUADRO **+** (mesma empresa pela RFB **ou** nome compatível) (`promoverPeloQuadro`, 2026-09-25) | a evidência somada | sim, desfazível por "Não é a mesma pessoa" (grava recusa) |
| máscara bate, resto não fecha (`sugerirIdentidades`) | **ninguém** — a tela pergunta | não |

`promoverPeloQuadro` não grava nada: o nó sai com `identificacao.origem = automatica` a cada
abertura. "Mesma empresa" exige ainda o mesmo primeiro nome e a mesma marca geracional; candidato
só do cadastro (fora da rede) continua sendo pergunta. Toda fusão de identidade exibe o **nome mais
completo** das origens (`NomeCompativel::maisCompleto`) e guarda o outro em `tambem_aparece_como`;
`nome_origem` ("Nome na Receita") só recebe nome que veio do QSA.

Os candidatos vêm do **próprio quadro primeiro** (CPF inteiro já desenhado; a raiz é o caso
comum) e do cadastro depois. O nó continua `incompleto` — não consulta, não vira cadastro — e
ganha `sugestoes` + a meta `Pode ser …`, que aparece no card. O botão inline passa a dizer
**Identificar** em vez de *Informações* quando há pergunta pendente.

⚠️ **Máscara sozinha não promove.** Ela esconde 3 dígitos e o DV: vale ~1 em 1.000 — evidência forte
demais para calar, fraca demais para um quadro que decide penhora. Por isso o clique existe — e só
é dispensado quando outra prova do próprio quadro se soma a ela (`promoverPeloQuadro`, acima).

**Onde a declaração mora, e por que isso não fura a regra de ouro (§3):** na tabela
`identidades_declaradas` — chave `(user_id, máscara, nome canônico)` → CPF, com `decisao`
`confirmada`/`recusada`. O que está salvo não é o fato da origem — quem é sócio de quem — e sim a
**decisão de quem investiga**. A trava é que ela só é aplicada enquanto **a máscara publicada
continuar batendo com o CPF declarado**: um payload forjado não gruda CPF nenhum, e uma origem que
trocou de sócio faz a linha virar inerte em vez de virar verdade velha desenhada como atual.

🔴 **O escopo é a CONTA, não o quadro** — e a primeira versão errou nisso. Guardada em
`investigacoes.grafo`, a declaração morria com a investigação: excluir o quadro e reabrir o mesmo
documento obrigava a identificar a mesma pessoa de novo, e um segundo quadro (outra raiz, mesma
sócia) nunca aproveitava a resposta. Quem aquela pessoa é não depende de qual diligência está
aberta. `investigacao_id` fica como **trilha** (`nullOnDelete`): diz de onde veio, não prende.

A recusa é guardada pelo mesmo motivo: sem ela, "não é ela" duraria até a próxima abertura de
qualquer quadro. Desfazer apaga a declaração e o nó volta ao estado incompleto, com a pergunta.

⚠️ **O autosave reescreve o `grafo` inteiro** — foi o que matou a primeira versão dentro da própria
investigação (o primeiro arraste de card apagava a identificação). Hoje `salvar()` só grava layout,
e identidade nenhuma passa por ele. Há teste para as duas coisas.

Ao confirmar, o nó mascarado **funde-se** ao nó que já existia e `reapontarArestas()` leva a
sociedade junto — o par (raiz, empresa) fica com uma aresta só, e não duas. O nome que a Receita
publica sobrevive como meta `Nome na Receita`: é a única pista de que o cadastro está abreviado, e
é ele que fontes que pedem nome civil exigem. Desfazer devolve o nó ao estado incompleto.

## 10. Começar sem CPF completo: máscara + nome (2026-08-23)

A porta de entrada aceita `***123456**` (inclusive pontuada como `***.123.456-**`) **somente com o
nome civil completo**. A investigação nasce com `alvo_tipo=cpf_mascarado`; a máscara fica em
`investigacoes.alvo_documento` e o nome usado no casamento fica imutável em `alvo_nome` /
`alvo_nome_canonico`. 🔴 **Nada disso entra em `participantes.documento`.**

O grafo consulta o snapshot local da RFB por máscara + nome e desenha as empresas ativas e
encerradas. A raiz é “provisória”, sem documento consultável, e todas as arestas permanecem
`INDICIO`, mesmo depois de o usuário clicar **Confirmar como hipótese**. Esse clique grava somente
`investigacoes.alvo_confirmado_em`: significa “aceito máscara + nome como hipótese deste quadro”,
não “este é o CPF” nem “a Receita confirmou o vínculo”.

Se um CPF completo do próprio quadro/cadastro gera a mesma máscara, ele aparece como candidato —
inclusive quando o nome coincide. Nesta porta ninguém é promovido automaticamente: o usuário
confirma ou recusa. Confirmar grava a decisão em `identidades_declaradas`, reaponta as arestas e
torna o nó consultável; **ainda assim não cadastra**. Criar `Participante` continua sendo outro
clique explícito, com finalidade LGPD.

O mesmo caminho funciona quando a investigação começou por um CPF completo e encontrou um
**sócio mascarado no meio da rede**. Esse card agora tem **Buscar** e oferece somente **Empresas em
que pode ser sócio**. Antes de gravar, um modal mostra nome, máscara, competência, quantidade de
empresas e o critério do casamento; o POST exige `hipotese_confirmada=accepted`. Não existe mais a
expansão silenciosa que fazia “Sócio · desde…” parecer conclusão. O clique grava o id determinístico
do nó (`máscara + nome canônico`) em `grafo.expansoes_mascaradas` e, depois do aceite, em
`grafo.expansoes_mascaradas_confirmadas`, com teto de 20 escolhas por investigação. Essa separação
faz expansões legadas sumirem até serem revisadas no modal novo. `GrafoService` consulta o snapshot
vigente novamente e liga as empresas como `INDICIO`. Nó e ligação ficam âmbar e dizem “CPF não
confirmado”. O modal formata a competência por extenso e oferece **Informar CPF e confirmar
identidade**: esse atalho fecha a hipótese e abre, já focado, o mesmo campo canônico de identificação
do nó, cuja gravação passa por `POST /identificar` e valida o CPF contra a máscara. Se o QSA deixar de
publicar aquele nó, o id salvo fica inerte — não ressuscita empresa antiga. O autosave preserva a
chave gerida pelo servidor e ignora qualquer tentativa do navegador de inventá-la. **Nenhum
`Participante` é criado.**

O snapshot societário só contém `Socios*.zip`, portanto a raiz do CNPJ sozinha não tem razão social
nem capital. Depois do aceite, a consulta cadastral pública da Minha Receita complementa razão
social, situação, natureza jurídica, porte, capital, início, CNAE e endereço. O teto
`RFB_ENRIQUECIMENTO_MAX` limita apenas **novas chamadas HTTP por recarga**; todas as fichas do cache
compartilhado de 12 h são reaproveitadas, mesmo depois da oitava posição. Assim as recargas avançam
progressivamente pelas empresas ainda sem ficha, em vez de as mesmas oito monopolizarem o teto.
Esse dado não é salvo no `grafo` nem cria consulta; é rederivado. Se a origem pública cair, o
vínculo continua na tela como indício e a ficha declara indisponibilidade em vez de repetir o CNPJ
como se fosse nome.

✅ **DECIDIDO em 2026-08-29 (Felipe): a expansão do sócio mascarado pelo dump é GRÁTIS para todo
mundo, e continua assim depois de abrir o gate.**

A decisão estava travando a liberação do módulo, e a pergunta era legítima: a leitura direta do dump
entrega a mesma relação que a fonte `participacao_societaria` vende (R$ 1,00 · 0,80 · 0,60 por plano,
inclusa no Corporativo). O que a torna defensável é o custo: **o dump é local, a chamada externa é
zero**, e o que ele entrega é a REDE — empresa e vínculo —, não a ficha. Quem quiser razão social,
capital, situação, natureza e CNAE continua passando pelo checkout canônico, e é lá que a fonte se
paga.

⚠️ O que isso NÃO autoriza: transformar a expansão em varredura. Os tetos existentes continuam de
pé — 20 escolhas por investigação, nenhuma expansão automática, e o alvo com 372 participações (o
perfil de laranja profissional, medido no dump) segue exigindo clique a clique. Grátis é o preço,
não a ausência de limite.

## 11. A porta de entrada: buscar pelo nome e ver a rede antes de abrir (2026-08-24)

A tela de lista era um **formulário**: uma caixa de texto surda que só aceitava o documento
digitado de cor, e uma tabela que contava `nos` do jsonb. Dois defeitos de produto vinham daí.

**1. Quem sabe o nome e não o CPF ficava sem caminho.** Numa carteira com dezenas de clientes e
investigados, abrir um quadro exigia sair da tela para copiar o número em `/app/clientes`. O campo
virou um **combobox sobre o acervo da conta** (`GET /app/investigacao/busca`): nome OU documento,
com clientes, investigados e quadros já abertos na mesma lista, cada linha carregando o tamanho do
acervo daquele alvo — que é o que responde "vale abrir?". Precedência ao deduplicar: investigação
salva > cliente > investigado; o mesmo CNPJ não aparece três vezes por morar em três tabelas.
Documento colado que não existe no acervo continua abrindo, marcado como **Documento novo**.

🔴 **Máscara sai da busca antes de tudo.** A conta guarda CPF inteiro, então `***233629**` nunca
casa com um cadastro — mas os seis dígitos casariam por acidente com o **miolo** de outro CPF na
busca por documento, e a tela ofereceria a pessoa errada. O caminho da máscara é o campo de nome
civil ao lado, nunca esta lista.

**2. "Abrir canvas" era um salto no escuro.** O usuário descobria o quadro vazio depois de trocar
de tela, e a lista não ajudava a escolher entre dois alvos. `GET /app/investigacao/previa` devolve
a rede **antes** de navegar: a identidade do alvo, as cinco contagens do que o quadro vai desenhar
(empresas ligadas, bens localizados, pessoas, sócios só com máscara, contatos), a repartição dos
bens por tipo, uma **miniatura em SVG** com amostra em rodízio por classe, e os próximos passos com
o preço do mesmo catálogo de `/app/consultas`.

⚠️ **A prévia não gasta nem chamada gratuita.** `GrafoService::derivarLocal()` é a mesma caminhada
em largura de `derivar()` com orçamento **zero** de chamadas públicas novas — ficha já cacheada
continua valendo, ida síncrona à Minha Receita não acontece. Um campo que dispara rede a cada tecla
é latência garantida para quem ainda nem decidiu abrir. Nada é criado: `Investigacao::count()`
continua zero depois de uma prévia.

🔴 **A raiz mascarada é raiz.** Ela nasce `NO_INCOMPLETO` com `raiz_provisoria`, não `NO_RAIZ`.
Sem tratar isso em `resumirGrafo()`, o alvo caía na contagem de "sócios só com máscara" e a
miniatura elegia raiz a primeira empresa da amostra, invertendo a hierarquia inteira do desenho.

**A listagem passou a contar FATO, não layout.** `nos` do jsonb é posição salva: um quadro nunca
arrastado mostrava "0 nós" com 18 imóveis por trás. As linhas agora trazem **o que já tem**
(empresas · bens · consultas, de um único agrupamento com `count(*) filter (where ...)` — somar
sociedade e imóvel na mesma tabela diria "29 bens" para quem tem 8 imóveis e 21 sociedades) ao lado
de **seu trabalho** (nós arranjados, anotações, identidades confirmadas), badge de tipo, data
relativa ("há 3 dias" responde "isto está parado?"), filtro por nome/documento, chips de tipo que
se escondem quando não há nenhum daquele tipo, e quatro ordenações. Tudo no cliente: o teto é 100
investigações por usuário, e paginar no servidor custaria uma ida ao banco por tecla.

**A miniatura tem dois desenhos.** Largo: anéis concêntricos com profundidade medida sobre as
arestas da amostra, mais repulsão em eixo de menor sobreposição (sem física) para nó de nível 2
não cair em cima do pai. Estreito (< 560 px): camadas empilhadas, duas por linha — anel não cabe
em 340 px de viewBox, dois cards de 148 px em lados opostos se sobrepõem à raiz e nenhuma repulsão
resolve porque a raiz é fixa. O painel é **revelado antes de desenhar**: elemento `hidden` mede 0,
e a figura larga saía sempre, ilegível no celular.

Todo CSS da tela mora no `<style>` da própria view, com prefixo `invl-`, pelo mesmo motivo do
canvas: classe Tailwind inédita não sai no CSS servido sem `npm run build`, e `public/build/` não
está no git.

**O campo vazio folheia a carteira.** Quem não lembra o nome do cliente também não consegue
digitá-lo: uma caixa que só responde a busca obriga a pessoa a sair da tela para descobrir o que
existe. Foco no campo vazio (ou o chevron à direita) lista **todos os clientes e investigados** em
ordem alfabética, misturando as três origens antes do corte — sem isso os 60 primeiros seriam
sempre investigações e clientes, e nenhum investigado apareceria. Cada linha declara o cadastro de
onde veio (`Cliente` · `Investigado` · `Quadro aberto`), e o teto de `MAX_FOLHEAR = 60` é dito na
tela junto com o total (`mostrando 60 de 214`) — lista truncada em silêncio faz o cliente da
posição 61 virar "não existe" na cabeça de quem procurou. Folhear **não pré-seleciona** a primeira
linha: Enter numa lista aberta para olhar abriria o quadro de um alvo qualquer. O total conta
documento distinto entre as duas tabelas (`union`), porque um mesmo CNPJ pode ter migrado de
cliente para participante e somar as duas inflaria o número.

🔴 **O `<select>` da barra precisa do opt-out do design system.** `resources/css/app.css` tem o
contrato "quem declarou, manda": `.auth-ui select` é forçado a 40px/14px/500 **a menos que** o
autor declare `py-*` (altura) e um tamanho de fonte (`text-xs|sm|base|lg`). Sem as duas classes o
"Mexidas há menos tempo" saía 9px mais alto que os chips e 4px mais alto que o filtro ao lado. Com
`py-1.5 text-xs` ele sai da regra e o `.invl-select` (fora de `@layer`, portanto acima da
utilitária) manda: os três controles medem 36px.

## 12. F9 — seleção múltipla e ações de bloco (2026-08-24)

Até aqui o quadro sabia selecionar **um** nó. Arrumar um ramo de oito empresas custava oito
arrastes, e esconder um bloco de ruído não existia como gesto.

**O atalho é Shift + arrastar no fundo.** Arrastar o fundo sem modificador continua sendo o pan —
o gesto mais usado da tela, e o que não podia ser reaprendido. Shift **soma** à seleção, como em
qualquer editor visual: `Shift+clique` num card entra ou sai do bloco, e um segundo retângulo
acrescenta em vez de trocar. `Ctrl/Cmd+A` marca tudo que está visível, `Esc` limpa, `Delete`
remove o bloco inteiro.

### 12.1 A regra que segura o resto da tela

`st.selecionados` (um `Set`) passou a mandar, e `st.selecionado` virou **espelho do caso de um só
nó**: com nenhum ou com vários marcados, ele fica `null`.

| marcados | `st.selecionado` | o que a tela faz |
|---|---|---|
| nenhum | `null` | igual a antes |
| um | o id | igual a antes, byte a byte |
| vários | `null` | drawer, rastro e ações do card se calam; a barra de bloco aparece |

Os doze pontos que liam `st.selecionado` — o rastro, a classe do card, a guarda da resposta
assíncrona de `carregarAcoes`, o Delete de um nó, a restauração depois de uma consulta —
**continuaram valendo sem alteração**, porque em modo múltiplo eles veem exatamente o `null` que já
sabiam tratar. É também o que preserva de graça a regra do §7: um único painel contextual por vez.

### 12.2 🔴 O bloco só faz layout — não consulta e não guarda

A barra oferece **alinhar, distribuir, fixar/soltar, ocultar, remover do quadro e limpar**. Não
existe "consultar os 12 selecionados" nem "guardar os 12 como participante", e a ausência é
deliberada: é a mesma trava do §5. Um alvo com 372 participações — o perfil de laranja profissional
medido no dump — viraria centenas de reais num clique, e o teto de 300 nós do quadro viraria teto
de carteira. Expandir e guardar continuam sendo clique explícito, nó a nó.

Tudo que a barra faz é local, gratuito e reversível com `Ctrl/Cmd+Z`. O gesto inteiro é **um**
desfazer: `removerNo` foi partido em `retirarNoDoQuadro` (só a mutação) + `finalizarRemocao`
(redesenho, gravação e aviso), então remover N cards empilha um desfazer, redesenha uma vez e grava
uma vez — não N.

### 12.3 Ocultar ganhou escritor

`oculto` já viajava no POST, era validado no servidor e voltava em `GrafoService` — mas **nada no
cliente escrevia `true`**. O botão **Ocultar** da barra é o primeiro escritor, e o desfazer dele já
existia na toolbar: o olho "Mostrar N nós ocultos". Ocultar não é remover: não grava lápide, não
mexe em cadastro, consulta nem fato de origem. Zero trabalho de back-end, zero migration.

### 12.4 Armadilhas do retângulo

- **Coordenada.** O laço nasce em px de tela e o hit-test é em mundo (`(tela - view) / zoom`): o
  zoom mora no `transform` de `.inv-world`, não no layout. Card selecionado por **interseção** —
  encostou, entrou —, não por contenção.
- **Listeners no `window`, não `setPointerCapture`.** O arrasto sobrevive ao ponteiro sair do
  quadro, e o gesto continua reproduzível por evento sintético na verificação.
- **`preventDefault` no `pointerdown`**, senão o Chrome inicia seleção de texto no Shift+arrasto e
  o retângulo fica atrás de um bloco azul.
- **Limiar de 3px** antes de desenhar: abaixo disso o gesto ainda é um clique no fundo.
- A barra e o laço entraram na lista de seletores que impede o pan de nascer sobre controle
  sobreposto — sem isso os botões pareceriam vivos sem executar.

## 13. F10 — o catálogo inteiro dentro do quadro (2026-08-24)

Até aqui o painel do nó vendia **onze** fontes curadas (`InvestigacaoController::EXPANSOES`) e
mandava o resto para `/app/consultas` por um link. Trocar de tela para ligar uma CND custava o
quadro: quem voltava perdia o nó selecionado, a rede rolada e o zoom.

**Agora “ver catálogo” abre modal, e o catálogo é o mesmo — as ~94 fontes de `/app/consultas`**,
com preço, estado, marca do órgão, esfera e motivo de manutenção saindo do mesmo
`CatalogoFontesAvulsas`. O canvas não tem vitrine paralela: se tivesse, a tela prometeria um número
e a cobrança do dia seguinte faria outro.

### 13.1 Fixa é piso, não opção

As fontes de `EXPANSOES` chegam ao modal com `fixa: true`: **marcadas, com o checkbox travado e um
pino ao lado do nome**. Sem o ícone, um checkbox marcado que não desmarca parece bug — o pino é o
que diz "esta está aqui porque é fixa", não "porque eu escolhi". O que o usuário marca entra no
mesmo painel, abaixo das fixas, na ordem do catálogo.

Chave fixa mandada pelo navegador no POST é descartada em silêncio (ela já está no painel por
definição); chave que não existe no catálogo é recusada com 422 — o jsonb não guarda nome de fonte
inventado.

### 13.1.1 A marca do órgão em cada linha

O item do catálogo usa a MESMA peça do card do painel (`marcaAcao`): logo oficial local sobre o
monograma determinístico, com o monograma reaparecendo se a imagem falhar. Numa lista de 94 linhas
é o que deixa reconhecer a fonte antes de ler o nome. Medido em produção: **65 logos carregam, 0
quebradas, 16 caem no monograma** — as fontes sem ativo local de marca (CETESB, CAR, TJMG, CARF,
COMPROT, SEFAZ-MG, CND estadual/municipal…). Para promover qualquer uma delas basta o arquivo em
`public/images/orgaos` e uma linha em `config/orgaos.php`.

Três chaves ganharam marca que **já existia** e nunca tinha sido mapeada: `certidao_tjsp` → TJSP,
`protestos` → CENPROT (base nacional do IEPTB) e `falencias` → TST (a origem é
`tribunal/tst/banco-falencias`). O monograma também parou de virar `PC(`: pontuação é removida
antes da inicial.

### 13.2 A escolha é do CASO, não do nó

`grafo.catalogo_fontes` guarda só as chaves opcionais, e vale para a diligência inteira: a pergunta
"que fontes eu uso neste caso?" é do caso, não de cada card. O filtro por tipo de pessoa é
consequência do catálogo, não uma segunda lista — fonte só de PJ escolhida no caso simplesmente não
aparece no nó PF, **e continua salva** para os nós PJ.

Como o autosave do layout reescreve o `grafo` inteiro a cada arraste, `catalogo_fontes` entrou na
mesma regra de `expansoes_mascaradas`: é escrita só pelo `salvarCatalogo` e o `salvar` a carrega
adiante. Sem isso o primeiro arrasto apagaria a escolha, calado.

Teto de **40** fontes opcionais por investigação, no cliente e no servidor. Não é limite técnico: é
onde o painel do nó deixaria de ser decisão e viraria a vitrine inteira rolando num drawer de
380px. Quem precisa das 94 continua tendo `/app/consultas`, que é a tela feita para comprar em lote.

### 13.3 🔴 Marcar não é consultar

Escolher fonte só faz o card aparecer no painel. Nenhuma das duas rotas novas
(`GET/POST /app/investigacao/{id}/catalogo`) consulta origem, cobra ou escreve cadastro — cobrar
continua sendo o clique explícito no botão de cada card, pelo `executarFontes` de sempre.

Duas classes de fonte não executam do quadro e viram caminho para o painel, com o motivo escrito no
card:

| caso | por que | o que o card faz |
|---|---|---|
| pede dado que o quadro não tem (UF, nascimento, RG) | `aplicavelPara` reprova ou vira 606/607 FATURADO na origem | link "Informar os dados e consultar" |
| dado sensível (LGPD art. 11) | `executarFontes` exige `finalidade_sensivel`, e o campo é do painel | link "Declarar finalidade e consultar" |

## 14. F11.1 — a consulta já paga vira nó do quadro (2026-08-25)

Até aqui a consulta realizada só existia **dentro do drawer** de Informações: uma lista atrás de um
clique. O produto entrega a RELAÇÃO, e "este documento foi consultado nesta fonte, nesta data" é
relação como qualquer outra — é o que explica de onde veio o resto do desenho.

🔴 **Custo zero.** É releitura de `consulta_resultados`, que a conta já pagou: abrir o quadro não
dispara fonte, não cota emolumento e não cobra. Nenhum caminho de cobrança novo.

### 14.1 Um hub colapsado por alvo

`MAX_NOS` é teto do quadro INTEIRO e é compartilhado com as entidades. Um alvo trabalhado tem
dezenas de consultas: despejá-las soltas empurraria para fora da rede a empresa que ainda nem foi
desenhada. Então cada alvo com consultas ganha **um** nó `Consultas · N fontes`, e os cards só
aparecem quando o usuário abre.

Abrir é `POST /app/investigacao/{id}/consultas/expandir` — interruptor, não escrita irreversível: o
mesmo POST fecha. O jsonb guarda só o id do hub (`expansoes_consultas`), que é **intenção**;
fonte, data e veredito são rederivados a cada abertura, como manda a regra de ouro (§3). O id é
conferido contra o grafo DERIVADO — hub que não existe naquela investigação não vira chave salva.

Como as outras chaves geridas pelo servidor, ela é **carregada adiante** pelo `salvar()`: o autosave
troca o layout inteiro a cada arraste e fecharia sozinho o grupo que o usuário acabou de abrir.

### 14.1.1 🔴 O card é a FONTE, nunca a execução (2026-08-25)

Quinze consultas do mesmo alvo na mesma fonte continuam **um** card. `consultasPorDocumento`
deduplica por `chave`: a leitura mais nova vence (é a que vale), e as anteriores viram linhas de
`execucoes` — data, `lote_id` e veredito de cada uma, com teto em `MAX_EXECUCOES_POR_FONTE` (12).

Um card por execução seria o desenho errado por dois motivos: enterra a rede societária embaixo do
extrato do que foi comprado, e repete quinze vezes uma informação que só muda em três campos. O
quadro responde "o que já sei sobre este alvo"; o extrato mora na ficha e em `/app/consultas`.

Onde cada coisa aparece:

| Onde | O que mostra | Teto |
|---|---|---|
| Card no quadro | a fonte, com a leitura mais nova e `N execuções` | `MAX_CONSULTAS_POR_ALVO` (12) |
| Ficha do card | as execuções daquela fonte, cada uma com os dois atalhos | 12 |
| Ficha do grupo | **todas** as fontes já consultadas do alvo | sem teto |

Cada linha (do histórico e da lista do grupo) carrega **dois** atalhos: `Resultado`, que abre
`/app/consulta/lote/{lote_id}`, e `Comprovante`, que abre
`/app/consulta/resultado/{resultado_id}/comprovante/{fonte}?preview=1`. O endereçamento é por
`resultado_id`, não por lote: é o que separa a execução de terça da de quinta. O `Comprovante` só é
desenhado quando existe de verdade — `temComprovante()` confere as MESMAS duas portas do
`ConsultaComprovanteController` (arquivo local arquivado ou URL da origem), porque um botão que
leva a 404 é pior que botão nenhum.

### 14.1.2 O clique no grupo é leitura, e desenhar é um botão (2026-08-25)

O nó `Consultas` era o único card do quadro cujo clique não abria nada: disparava o toggle direto.
Como os cards nascem numa **coluna à direita de toda a rede**, em quadro grande eles nascem fora da
tela — e clicar parecia não fazer efeito nenhum.

Agora o clique abre a ficha (`blocoHubConsultas`) com a lista inteira de fontes, e desenhar no
quadro é o botão `data-inv-mostrar-consultas` lá dentro. Ao abrir, `alternarConsultas` enquadra o
grupo com `focarNo` — sem isso o botão mente sobre ter funcionado. Depois do `recarregar` a ficha é
repintada do dado novo, senão o rótulo do botão contaria o estado anterior.

Cor: consulta é **índigo** (`#eef2ff` / borda `#c7d2fe`, grupo `#e0e7ff` tracejado). Antes dividia o
cinza-quase-branco com o resto do quadro e o que já foi pago se perdia na rede. Marinho é raiz,
verde é bem, âmbar é espera de documento, azul-royal é contato — índigo estava livre.

### 14.1.3 🔴 O veredito que MUDOU entre duas execuções (2026-08-25)

Quinze execuções "Nada consta" e uma que virou "Consta" liam **idênticas**: o histórico era uma
coluna de datas com o mesmo rótulo repetido. Mudança de veredito é o único motivo real para ter
reconsultado, e é o achado do caso — tem de ser a primeira coisa visível, não algo a garimpar.

`marcarMudancaDeVeredito()` publica, por fonte e por execução, `mudou_veredito` (bool) e
`situacao_anterior` (string). A comparação roda **no fim**, num `array_map` sobre `$mapa` antes do
`return` — dentro do laço a lista `execucoes` ainda está sendo montada linha a linha, e a "execução
anterior" simplesmente não foi lida ainda.

⚠️ **Estado de espera não é veredito.** "Em emissão" virando "Consta" é a MESMA consulta terminando,
e "Consta" virando "Em emissão" é uma execução nova ainda em fila. Nenhuma das duas é notícia, então
o par é ignorado quando **qualquer um dos lados** está `aguardando` — por isso `aguardando` viaja
dentro de cada execução, e não só no card. Sem essa regra todo documento assíncrono acenderia
vermelho, e o vermelho pararia de valer.

Onde aparece: chip do card (`chipDe`), linha de meta `Veredito mudou / era X` em `perigo`, nota na
`Situação` da ficha (`blocoConsulta`), a linha marcada dentro do histórico (`historicoDaFonte`) e a
linha da fonte na ficha do grupo (`blocoHubConsultas`).

**A cor é vermelha, e o rótulo continua sendo o veredito de hoje.** O chip não vira "mudou": ele
mantém "Consta"/"Nada consta" (que precisa ler igual em `/app/consultas`) e troca só a cor para
`#991b1b`. Vermelho aqui significa *olhe esta*, não *veredito ruim* — e o que era antes fica na
linha de meta logo abaixo, porque cor que alarma sem explicar é ruído. Vermelho e não o âmbar da
espera: esperar documento e a certidão ter virado são coisas diferentes e não podem ler igual
(`.is-mudou` vs `.is-consulta-aguardando`).

### 14.1.4 Quanto já foi gasto neste alvo — e por que o número é RATEIO (2026-08-25)

O grupo dizia "12 fontes" e não dizia o preço. O preço é o número que decide a **próxima** compra,
e ele não estava em lugar nenhum do quadro.

🔴 **O custo não existe por fonte nem por resultado.** Conferido no schema: `consulta_resultados`
não tem coluna de valor; o dinheiro mora só em `consulta_lotes.creditos_cobrados`. Como um lote pode
cobrir vários participantes, atribuir o valor inteiro a um alvo **super-conta**. `gastoPorDocumento()`
divide cada lote por `total_participantes` — o mesmo rateio que a ficha do participante já fazia
(`ParticipanteController`) — e publica `rateado: true` quando algum lote foi dividido. A tela então
diz **"R$ 50,00 aprox."**, e a ficha explica o rateio em uma frase. Precisão inventada sobre dinheiro
é pior do que a aproximação declarada.

Unidade: **reais**. `creditos_cobrados` já é R$ (o `RebaseLedgerReaisCommand` rebaseou a coluna), e é
o mesmo número que `/app/consulta/nova/fontes/executar` devolve como `valor_cobrado_reais`. O rótulo
sai formatado do servidor (`R$ 50,00`): o canvas não tem formatador de moeda, e um improvisado no
cliente faria o mesmo valor ler diferente da tela de consultas.

Duas correções que o número exige para não mentir:

- **Estorno entra na conta.** `creditos_cobrados` é o débito da ABERTURA e não sabe de devolução — o
  mesmo erro que fez o lote #354 anunciar R$ 43,00 de uma consulta devolvida no mesmo minuto. O
  desconto é feito numa única consulta agregada ao ledger (`credit_transactions`, `consulta_refund`),
  e não com `custoLiquido()` lote a lote: um alvo trabalhado tem dezenas de lotes.
- **Sem `MAX_RESULTADOS_LIDOS`.** O teto de 300 corta CARDS, não dinheiro. Um total que parasse no
  tricentésimo resultado seria menor que o real, e número de dinheiro que mente para baixo é pior do
  que número nenhum.

⚠️ O gasto é do **documento**, não da lista deste grupo: cobre também a consulta que o quadro
pendurou no imóvel (§15). O dinheiro saiu do alvo de qualquer jeito.

Onde aparece: meta do hub (`Gasto neste alvo · R$ 50,00 aprox.`) e um grupo próprio na ficha
(`blocoHubConsultas`), com a contagem de lotes pagos e a frase que declara o rateio.

### 14.1.5 ⚠️ Idade da consulta — piso de atenção, nunca vencimento (2026-08-25)

"12/01/2026" é lido como recente sem esforço nenhum. Uma certidão de oito meses pode já não servir
para o uso que o cliente vai dar a ela, e o card não dizia isso.

A idade é calculada **no servidor** (`diasDesde()`): `consultado_em` chega ao cliente como texto
pt-BR, e o navegador não tem como contar dias em cima disso. Cada execução e cada fonte publica
`dias` (int), `idade` ("hoje", "há 12 dias", "há 8 meses") e `velha` (bool).

🔴 **`velha` NÃO significa vencida.** Não existe regra de validade por fonte no sistema — está no
backlog. Certidão federal, matrícula e antecedente têm prazos próprios e diferentes, e nenhum deles
é este número. O piso é único e configurável (`consultas.idade_alerta_dias`, env
`CONSULTAS_IDADE_ALERTA_DIAS`, 180 dias), e o que ele diz é *confira se ainda serve* — afirmar
vencimento seria inventar validade de documento que ninguém mediu.

**O âmbar da idade não é o âmbar da espera.** Espera de documento (`is-consulta-aguardando`) é
dinheiro parado numa fila de cartório: fundo âmbar e chip pulsando. Consulta velha
(`is-consulta-velha`) é um resultado que talvez não sirva mais: borda **pontilhada** âmbar, sem
pulso e sem trocar o fundo. E a espera **vence** — um card em fila nunca recebe as duas classes ao
mesmo tempo, senão as duas marcas leriam como uma coisa só.

### 14.1.6 🔴 Reconsultar da linha — marcar não é consultar (2026-08-25)

Repetir uma consulta exigia sair da ficha, abrir o catálogo e reachar a fonte no meio de 94 linhas.
Agora cada linha (histórico da fonte e lista do grupo) tem **Reconsultar**, ao lado de `Resultado` e
`Comprovante`.

🔴 **O botão não cobra.** Ele liga a fonte na seleção do caso e abre o painel do alvo — as três
fases (parâmetros, preço, confirmação, §13.3) continuam exatamente onde estavam. Um botão de linha
que disparasse cobrança seria a pior forma possível de gastar emolumento não estornável.

Nenhuma rota nova: reaproveita `GET/POST /app/investigacao/{id}/catalogo` e depois `abrirBusca()`.
Duas armadilhas resolvidas:

- **O payload não sabia em QUEM.** A linha sabia qual fonte e não sabia o dono: o pai do card é o
  hub, ou o imóvel (§15), nunca o alvo. `adicionarConsultas` passou a carimbar `alvo_id` em cada
  item, no hub e em cada card.
- **`salvarCatalogo` SUBSTITUI a seleção inteira.** Mandar só a chave da linha apagaria todas as
  outras fontes que a diligência já tinha ligado. Por isso o GET vem antes e o que sobe é a união.

O listener é **um só**, delegado no corpo do drawer: as fichas são repintadas por `innerHTML` a cada
abertura, e religar botão a botão a cada repintura é o caminho curto para vazar listener.

### 14.1.7 O grupo soma o que as consultas trouxeram (2026-08-25)

"Valeu a pena?" respondido sem abrir nada: o hub publica `produziu` — a **união deduplicada** dos ids
de bem de todas as fontes do grupo. Somar as listas por fonte contaria duas vezes o bem que duas
fontes alcançaram e inflaria o retorno da diligência. (O banco já ajuda:
`bens_encontrados_alvo_bem_uq` impede gravar o mesmo imóvel duas vezes para o mesmo alvo — o dedupe
aqui é cinto e suspensório.)

⚠️ **Quem conta é o cliente.** A lista sobe crua porque os nós que o usuário removeu do quadro só são
filtrados no `montarInvestigacao`, DEPOIS de o hub ser montado. `bensNoQuadro()` filtra por
`st.porId` — a mesma regra que o card já usava — e alimenta a meta do hub (`Trouxe ao quadro · 4`) e
um grupo na ficha com os bens listados um a um. Contar no servidor prometeria bem que a tela não
mostra.

### 14.2 🔴 Quem decide o que é um card é o presenter, não o jsonb

As chaves cruas de `resultado_dados` **não são fontes**. Uma consulta cadastral de CNPJ grava `qsa`,
`cnaes`, `endereco`, `situacao_cadastral`, `telefone_1` — partes da MESMA consulta. Lidas como
chaves, o quadro desenharia seis consultas que ninguém pediu e um número que não bate com o da tela
de consultas.

O card sai de `ResultadoDetalhePresenter::blocos()`, o mesmo de `/app/consultas` e do drawer: mesmo
título, mesmo veredito, mesma cor de badge. `$esperadas` vai vazio de propósito — com ele o
presenter emite card de fonte NUNCA consultada, e o quadro afirmaria consulta que não aconteceu.

**Dedupe por fonte, a mais recente vence.** Reconsultar a mesma certidão três vezes é a mesma
pergunta feita de novo, não três pontos diferentes da rede; o contador vira `repeticoes` e a trilha
cronológica completa, com retry, continua no drawer e na tela do lote.

### 14.3 A linha é PROVENIÊNCIA, não vínculo

"Foi consultado aqui" não liga duas entidades. A aresta sai cinza (`#94a3b8`), tracejada, **sem
rótulo** e com grupo de filtro próprio (`Consultas feitas`) para poder ser desligada inteira. Se
entrasse como aresta normal ela herdaria a cor da confiança, e a linha vermelha da sociedade não
conferida se perderia no meio de dezenas de linhas de consulta. Etiqueta em cada linha teria o mesmo
destino da qualificação do sócio (§ miniatura): o card já se chama pelo nome da fonte.

⚠️ A prévia da lista (`derivarLocal`) **não** passa por aqui: quem ainda não abriu o quadro não
precisa carregar a trilha de consultas. `adicionarConsultas()` roda só no `derivarInvestigacao()`.

## 15. F11.2 — o documento registral responde pelo IMÓVEL (2026-08-25)

Matrícula e inteiro teor não são fatos sobre a pessoa: são fatos sobre o BEM. Quando o contexto
persistido do pedido (`_alvo_contexto.imovel_matricula`) endereça uma matrícula que já está
desenhada, o card nasce pendurado nela — e **sai do grupo da pessoa**. A mesma consulta em dois
lugares faria o contador do hub mentir.

```
Fulano ──▶ Imóvel matrícula 173267 ──▶ [Visualização da matrícula · PDF]
   │                                └──▶ [Inteiro teor · Em emissão · previsão 26/08 às 14h]
   └──▶ Consultas · 5 fontes
```

Documento de imóvel **não fica atrás de hub**: são poucos por matrícula (teto de
`MAX_DOCUMENTOS_POR_IMOVEL`), e é exatamente o que se quer ver ao olhar o imóvel.

### 15.1 ⚠️ Matrícula sozinha não ancora

O número se repete entre serventias — "matrícula 12.345" existe em quase todo cartório do país.
Pendurar o inteiro teor do 9º RI no imóvel do 4º, **dentro do quadro que embasa uma penhora**, é o
tipo de erro que só aparece no protocolo. A regra de `imovelDaConsulta()`:

| o bem do quadro publica | ancora quando |
|---|---|
| cartório (e o pedido também) | os dígitos do cartório batem |
| só UF | a UF bate |
| nenhum dos dois | **não ancora** — fica com a pessoa, que é o vínculo de que se tem certeza |

### 15.2 Documento pago e ainda em fila

🔴 O lote da certidão de inteiro teor fecha com **sucesso** e o PDF só existe horas depois. Sem
estado próprio, o card viraria cinza de "terminou" sobre dinheiro parado numa fila de cartório — e
espera cega é o que faz o cliente pedir de novo e pagar um segundo emolumento **não estornável**.

- o card fica âmbar, com o chip pulsando, e o `sub` troca a data pela **previsão**;
- previsão, protocolo e janela de expediente saem do `acompanhamento` do
  `ResultadoDetalhePresenter` — o MESMO relógio do card de `/app/consultas`, não uma segunda regra
  de prazo;
- o **hub fechado denuncia**: `Aguardando a origem · N`. Sem essa linha, o único jeito de saber que
  há documento pago esperando seria abrir o grupo;
- a espera é lida do dado bruto (`status_consulta = EM_EMISSAO`) além do painel: o bloco do
  presenter nem sempre publica badge, e "Em emissão", "Autorizar" e "Não concluiu" dividem o mesmo
  âmbar na fita.

## 16. F11.3 — o card responde "o que eu ganhei com isso?" (2026-08-25)

Passar o mouse (ou focar) o card de consulta **acende os nós e as arestas que aquela consulta
trouxe** para o quadro, com o mesmo rastro que já existia para o nó comum. O drawer lista os mesmos
itens em "O que esta consulta trouxe".

A origem do vínculo é o banco, não o navegador: `bens_encontrados` guarda `consulta_lote_id` e
`fonte` de cada bem projetado, então o par (lote, fonte) devolve exatamente os nós daquela consulta
(`bensPorLoteEFonte()`). A alternativa considerada era o diff `vizinhosAntes` que o JS já calcula ao
executar — mas ele só existe **na aba que executou** e se perde no primeiro recarregamento; a
resposta precisa sobreviver a reabrir o quadro amanhã.

Só entram ids que ESTE quadro desenhou: a consulta pode ter trazido bem que o usuário depois
removeu, e acender um id que não existe não acende nada.

## 17. 🔴 O satélite de consulta não entra no esqueleto do arranjo (2026-08-25)

Nó de consulta é nó como qualquer outro, e por isso entrou direto no `arranjar()` — o que
**quebrou o "Reorganizar"**. Dois defeitos, os dois medidos no código do arranjo:

1. a largura de cada nível é `quantidadeFaixas * COLUNA`, e `cursorHorizontal` soma nível a nível.
   Um alvo com 12 consultas abria faixas novas e **empurrava a cadeia societária inteira para a
   direita** a cada clique no botão;
2. o card de documento pendurado num IMÓVEL caía na faixa **relacional**, enquanto o imóvel vive na
   faixa **patrimonial**, lá embaixo — a linha atravessava o quadro inteiro, exatamente o efeito
   que a separação em faixas existe para evitar.

O arranjo agora ignora `estado === 'consulta'` ao montar os níveis e ao medir o fundo da rede, e
posiciona os satélites no fim, relativos a quem os trouxe:

| satélite | onde fica |
|---|---|
| documento de imóvel | logo **abaixo** do bem, na mesma coluna, com o cursor da faixa contando com ele (senão o próximo imóvel nasce por cima do PDF do anterior) |
| grupo `Consultas` e seus cards | logo **abaixo do dono**, recuados, como sub-lista dele — ver §17.1 |

A regra em uma linha: **a leitura do que já foi consultado não pode refluir sobre a rede que ela
apenas descreve.** Ordem estável por id — "Reorganizar" é determinístico e não embaralha.

### 17.1 🔴 O "Reorganizar" foi refeito: deck junto do dono e formato de tela (layout v10, 2026-08-26)

A coluna à direita da §17 resolveu o refluxo e criou dois problemas piores, os dois medidos na
investigação 8 (29 nós, 2 grupos de consulta abertos):

1. **a certidão ficava a 2.400 px do CNPJ que ela certifica.** A linha de proveniência atravessava
   o quadro inteiro e a coluna abria mil pixels de vazio à direita; responder “o que já consultei
   desta empresa” exigia varrer a rede com o olho;
2. **o quadro só cabia a 25 % de zoom** — o piso do `ZOOM_MIN`, ou seja, nem cabia: 2.680 × 2.919 px
   num canvas de 1.268 × 816. A 25 % o texto do card deixa de existir.

Três mudanças, e as três valem para qualquer quadro:

**O deck.** Hub e cards de consulta nascem embaixo do dono (`LINHA_DECK = 64`, recuo `RECUO_DECK =
32` por nível de sub-lista). Eles não disputam coluna com sócio, contato ou imóvel: `alturaOcupada()`
soma o deck à altura do card, então o espaço já vem **reservado** na coluna e nada colide. O deck é
ancorado na posição REAL do dono, depois de `afastarDosFixos` — é assim que ele segue também o card
que a pessoa fixou à mão. Documento de imóvel entra pelo mesmo caminho (o imóvel não tem hub, o
documento pendura direto nele).

**A repartição segue o FORMATO da tela, não uma contagem.** O teto antigo era por família (6 irmãos)
e nunca disparava quando o volume estava repartido: na investigação 8 as 13 folhas de contato vinham
em famílias de 2 a 4 e o nível media 2.900 px. Agora o custo do quadro é o lado que está
restringindo o “ajustar à tela” — `max(altura, largura / PROPORCAO_ALVO)`, com `PROPORCAO_ALVO = 1.6`
—, e a busca abre mais uma subcoluna no nível mais alto **enquanto isso baixar o custo**. Quando a
largura assume, ela para sozinha. Não há constante de altura para calibrar à mão.

⚠️ **A altura de um obstáculo inclui o deck.** No arranjo parcial (expansão), `afastarDosFixos`
mede cada card por `alturaOcupada` — card MAIS deck. O deck não está na lista de obstáculos (ele é
reancorado logo depois), e medir só o card faria um nó automático pousar em cima da certidão de um
card que a pessoa fixou à mão.

⚠️ **A busca mede RODANDO a colocação, não estimando.** `simular()` devolve as coordenadas em vez de
escrever nos nós. Estimar a altura de um nível pela soma dos blocos erra por um fator de três: o que
estica um nível não é o volume dele, é o espalhamento dos pais — cada família é centrada no pai e as
que não cabem se afastam. Foi essa estimativa que deixou a investigação 5 num fio de 5.000 px.

**Cada família ocupa quantas subcolunas o TAMANHO dela pedir.** Fan-out de um pai só (18 imóveis,
20 sócios) precisa ser repartido por dentro — os irmãos são intercambiáveis e continuam sob o mesmo
pai. Nível com dezenas de famílias pequenas (17 empresas com composições societárias diferentes, na
investigação 5) não tem o que repartir por dentro: ali o que resolve é cada família INTEIRA numa
subcoluna. Os dois casos saem da mesma conta — uma **cota por coluna** (`total do nível ÷ subcolunas`)
diz quantas colunas a família pede, e ela vai para a janela CONTÍGUA menos carregada. Família nunca se
mistura com a vizinha, então nenhuma ligação nova passa por cima de card de outro pai, e a moldura
"Via Fulano" continua sendo um retângulo.

⚠️ **Isso já foi um `if` entre os dois modos, e o `if` quebrava a busca.** O modo virava quando as
subcolunas passavam do número de famílias, e num nível `[10, 1, 1]` a subida 1→2→3 não melhorava nada:
a busca desistia antes de chegar no arranjo bom, que só aparecia em 4. A cota não tem esse degrau.

`LINHA` caiu de 96 para 72 px: o piso real é 60 (32 px da barra de ações em `top: calc(100% + 9px)`
mais 19 px do kicker de origem do card seguinte), e o resto era respiro multiplicado por vinte e
cinco intervalos.

Medido nas cinco investigações em produção, com `Reorganizar` e depois `Ajustar à tela`:

| quadro | nós | antes | depois |
|---|---|---|---|
| 8 · SD Student Travel | 29 | 2.680 × 2.919 · **25 %** | 2.200 × 1.547 · **47 %** |
| 5 · Mercado Livre | 52 | fio vertical de 5.000 px · **25 %** | 3.640 × 2.205 · **33 %** |
| 4 · Lucia (18 imóveis) | 30 | — | 3.160 × 2.273 · **32 %** |
| 7 · Banco do Brasil | 44 | — | 2.680 × 1.689 · **43 %** |
| 6 · João Salomão | 5 | — | 760 × 894 · **82 %** |

⚠️ **`LAYOUT_VERSION` foi para 10, e isso descarta a coordenada salva** (nós manuais preservam a
posição, e o `fixado` de quem arrastou um card é limpo). É o comportamento de sempre da troca de
versão: coordenada da anatomia anterior é dado de apresentação, não preferência eterna. Quadro
reabre já rearranjado e salva sozinho.

### 17.2 🔴 A LINHA passou a ter regra: espinha no deck, eixo no card do meio e desvio de card (layout v11, 2026-08-26)

Três defeitos apontados na revisão do quadro 8, e os três eram da mesma família — a linha
desenhando o que o arranjo não tinha decidido:

**1. O deck lia como pilha, não como lista.** O hub ligava a cada card por uma reta quase vertical,
e a reta até o terceiro card passava por trás dos dois primeiros. Com quatro certidões sob uma
empresa eram **quatro** das sete linhas-sobre-card do quadro. Agora a ligação do deck é um
**colchete**: sai pela base do dono, desce por uma espinha no meio do recuo (`ESPINHA_DECK =
RECUO_DECK / 2`) e entra no card pela esquerda. Espinha e cards não dividem abscissa, então a linha
para o último card não encosta em nenhum dos de cima — é o desenho de árvore de arquivos, e ele
resolve alinhamento e cruzamento de uma vez.

**2. Quem mira o pai é o card do MEIO, não a caixa do bloco.** A família era centrada pela caixa,
e a caixa inclui o deck pendurado em cada irmão. Como o deck do último irmão é altura que ninguém
vê acima dele, os três filhos da raiz do quadro 8 nasciam **250 px acima** do pai e nenhuma linha
saía reta. `eixoDaFaixa()` mede a que distância do topo do bloco está o centro do irmão do meio
(com número par, o vão entre os dois centrais) e é ESSE ponto que encosta no eixo do pai. A linha
do meio fica horizontal, as de cima e de baixo saem espelhadas.

⚠️ **O nível se desloca pela mediana PONDERADA dos resíduos, não pela média.** Duas famílias que
disputam a mesma altura não podem ambas ficar no eixo. A média repartia o erro por igual e
entortava as duas: no quadro 8, o leque de 4 empresas do sócio e a única empresa que chegou pelo
telefone ficavam ambos 230 px fora. A mediana ponderada pelo número de nós zera o resíduo de quem
tem mais linhas e é o mínimo de desvio total possível — quatro linhas retas e uma torta, em vez de
cinco tortas.

> ⚠️ **Superado pelo §17.6 (2026-08-26): o desvio inteiro foi removido, a linha é sempre reta.**
> O que sobrou desta seção é a espinha do deck (item 1) e o eixo no card do meio (item 2).

**3. Linha que cruza card agora desvia.** A reta continua sendo o padrão (é a identidade do quadro,
e a maioria das ligações já estava limpa), mas quando ela **corta um card** o traçado escolhe entre
candidatas ortogonais: cotovelo pelo corredor do destino, cotovelo pelo corredor da origem e rota em
S por um **corredor livre** — uma altura em que dá para atravessar a faixa entre as duas colunas sem
tocar em card, calculada a partir dos vãos entre as linhas de cards. Vence a que menos cruza; empate,
a mais curta e com menos curvas. Vizinho na mesma coluna que teria a reta cortando quem está no meio
contorna pelo corredor lateral. Cantos arredondados (`RAIO_CANTO = 14`).

⚠️ **O card é engordado por `MARGEM_ROTA = 22` no teste de cruzamento.** Linha que passa raspando a
borda lê igual a linha que passa por trás — e é a margem que faz as dezoito linhas de um mesmo leque
escolherem o mesmo desenho, em vez de uma delas cortar a grade na diagonal só porque coube entre
dois cards.

⚠️ **A entrada é sempre pela esquerda ou pela direita, nunca por cima.** O card só tem conector
nesses dois lados (`ancoraConector`); rota que terminasse no topo deixaria a linha morrendo onde não
há nada. A candidata de entrada pelo topo chegou a existir e foi retirada por isso.

**O rótulo mudou de trecho.** Ele mora no trecho mais longo da METADE FINAL da rota, não no mais
longo de todos: numa rota desviada, o trecho mais longo costuma ser o tronco que várias linhas
dividem, e na investigação 4 os dezoito “Apontamento” empilhavam ali, um por cima do outro, longe do
imóvel que nomeiam.

**Arrastar o dono leva o deck junto.** Enquanto o deck vivia numa coluna à direita, nada tinha de
seguir ninguém; colado embaixo do dono, arrastar a empresa sozinha deixaria as certidões órfãs no
meio do quadro, presas por uma linha atravessada. O arraste agora inclui o deck de cada card
selecionado, o encaixe na grade de 8 px é calculado pelo card que a pessoa pegou e aplicado igual ao
resto (arredondar cada um por si entortava o conjunto em até 7 px), e **card de consulta nunca vira
`fixado`** — ele é posição derivada do dono, e marcá-lo faria o próximo “Reorganizar” deixar o deck
para trás.

Medido nas cinco investigações em produção (`Reorganizar` + `Ajustar à tela`), com o cruzamento
contado por segmento × card:

| quadro | nós | linhas sobre card (v10 → v11) | quadro na v11 |
|---|---|---|---|
| 8 · SD Student Travel | 29 | **7 → 0** | 2.200 × 1.605 · 46 % |
| 5 · Mercado Livre | 52 | — → **0** | 3.640 × 2.206 · 33 % |
| 4 · Lucia (18 imóveis) | 30 | — → **0** | 3.160 × 2.085 · 35 % |
| 7 · Banco do Brasil | 44 | — → **0** | 2.680 × 1.689 · 43 % |
| 6 · João Salomão | 5 | — → **0** | 760 × 894 · 82 % |

Recolher e reabrir um grupo de consultas por clique real (29 → 26 → 29 nós): zero sobreposição e
zero linha sobre card nos três estados. Arraste de card com 30 movimentos: sem erro de JS, deck
preservando o recuo de 32 px e o dono caindo na grade de 8.

⚠️ **`LAYOUT_VERSION` foi para 11** — a regra de colocação mudou, então a coordenada salva na v10 é
descartada como sempre (nó manual preserva a posição; o `fixado` de quem arrastou um card é limpo).

### 17.3 🔴 O leque virou tronco, e o desvio virou local (layout v12, 2026-08-26)

> ⚠️ **Os itens 2 e 3 desta seção foram REMOVIDOS pelo §17.6 (2026-08-26)** — não existe mais malha
> de corredores nem tronco de leque; a linha é reta. O item 1 (a faixa patrimonial andando no
> próprio ritmo) segue valendo.

A v11 tirou as linhas de cima dos cards, e sobraram três desperdícios que só aparecem em quadro
grande — os três medidos nos quadros 4, 5 e 7:

**1. A faixa patrimonial estava pagando largura na rede relacional.** O avanço de cada nível era o
MAIOR entre as subcolunas das duas faixas. Os 18 imóveis da investigação 4 abrem 5 subcolunas no
nível 1 e empurravam os contatos da empresa para **1.900 px à direita dela**: um vão vazio no meio
do quadro, atravessado por três linhas longas. As duas faixas não podem colidir — o patrimônio
começa abaixo de toda a rede —, então agora cada uma anda no seu ritmo e o bloco patrimonial só
respeita o bloco patrimonial anterior. O quadro 4 foi de 3.160 × 2.085 (35 %) para **2.712 × 1.935
(38 %)**.

**2. O desvio dava a volta no quadro.** A v11 procurava uma altura livre de ponta a ponta da
travessia, e num quadro cheio a única que existe fica acima (ou abaixo) de tudo: na investigação 7
a linha subia 900 px, atravessava o quadro inteiro pelo topo e descia — uma moldura de fios em
volta da rede. Agora existe uma **malha de corredores** (as ruas verticais no meio do vão entre
colunas e as horizontais no meio do vão entre linhas de cards) e a linha acha o menor caminho nela
por Dijkstra, com **pedágio por curva** (`PEDAGIO_CURVA = 90`) para preferir o traçado com menos
dobras. A busca roda numa JANELA da malha — as ruas entre os dois extremos, com folga de uma coluna
e duas linhas —, e só é chamada quando nem a reta nem os dois cotovelos passam.

**3. 🔴 O leque virou TRONCO — e é a mudança que mais muda a cara do quadro.** Todas as linhas de um
leque saem do mesmo ponto, então elas se cruzam entre si em diagonal: na investigação 5, os 21
vínculos de administração de três sócios viravam um emaranhado num vão de 200 px. Agora um leque
desce por um tronco dentro do vão e entra em cada card pela esquerda, como organograma. Linha de
irmã se SOBREPÕE à irmã em vez de cruzá-la.

⚠️ **Leque tem dois sentidos, e cobrir só um deixa o pior caso de fora.** O que ABRE (uma empresa e
seus vinte sócios) tronca do lado do pai; o que CONVERGE (as 41 pessoas que administram o Banco do
Brasil — cada uma com UMA aresta) tronca do lado do filho. A primeira versão só olhava o nó de
origem e por isso não mudava nada justamente no quadro 7. Cada nó recebe o seu corredor dentro do
vão, repartido de cima para baixo entre os nós da mesma coluna, e os dois sentidos usam METADES
diferentes do vão — assim um tronco nunca cai em cima do outro.

**O filho que está na altura do pai continua com a linha reta**: o tronco tem comprimento zero para
ele. É a mesma linha que o §17.2 garante para o irmão do meio.

**Rótulo de irmã não empilha em cima de irmã.** Cada irmã recebe uma fração diferente do trecho
(0,3 a 0,7, na ordem estável do id): eram oito “Diretor” um sobre o outro no quadro 7 e dezoito
“Apontamento” no tronco do quadro 4.

⚠️ **Altura se lê em LOTE, antes da primeira escrita.** `alturaDe` lê `offsetHeight` e o laço
escreve o `d` de cada linha no SVG; ler depois de escrever obriga o browser a refazer o layout na
hora, uma vez por aresta. E **durante o arraste a busca cara não roda**: vale o desvio barato, e o
traçado definitivo sai ao soltar. Medido no quadro 7 (44 nós, arrastando a raiz): `atualizarArestas`
custa **3,8 ms** de mediana e 12,5 ms de pico por movimento do ponteiro.

| quadro | nós | v11 | v12 |
|---|---|---|---|
| 4 · Lucia (18 imóveis) | 30 | 3.160 × 2.085 · 35 % | **2.712 × 1.935 · 38 %** |
| 5 · Mercado Livre | 52 | 3.640 × 2.206 · 33 % | igual — o ganho foi todo no traçado |
| 7 · Banco do Brasil | 44 | 2.680 × 1.689 · 43 % | igual — moldura de fios eliminada |
| 8 · SD Student Travel | 29 | 2.200 × 1.605 · 46 % | igual |
| 6 · João Salomão | 5 | 760 × 894 · 82 % | igual |

Zero linha sobre card nos cinco quadros, em três estados (recém-carregado, depois de `Reorganizar` e
depois de recolher/reabrir um grupo de consultas). `LAYOUT_VERSION` foi para **12**.

### 17.4 🔴 A coluna passou a olhar para os FILHOS (2026-08-26)

A colocação por famílias do §17.1 só sabe olhar para trás: ela centra cada família nos **pais** e
empurra para baixo quem não cabe. Isso deixa dois defeitos que nenhum ajuste de espaçamento
conserta, porque a informação que falta não existe no momento em que ela decide — quem tem muitos
filhos nunca descobre **onde eles couberam**, e o vão aberto por uma família que se afastou fica
aberto para sempre. É a origem das diagonais longas atravessando o quadro e do branco entre uma
coluna cheia e a vizinha vazia.

Agora, depois que a colocação decidiu quem fica em **qual coluna**, um passo de refino resolve cada
coluna inteira de uma vez: cada nó pede o centro (a mediana) dos vizinhos de **um lado só**, e sai a
colocação que menos desvia desses pedidos sem inverter a ordem vertical nem invadir o vão do
vizinho. O vão sai da conta antes, descontado de cada pedido, então "não-decrescente" e "não colide"
viram a mesma coisa, e o passo é o algoritmo de blocos adjacentes — cada nó entra e sai uma vez.

🔴 **A primeira passada olha para os FILHOS, não para os pais.** Repetir o lado dos pais só confirma
o que a colocação acabou de decidir. O lado errado custou caro nos dois quadros medidos: no da
Sollosit o arranjo ficava 3.640 px de largura contra 2.680, com a aresta mais longa em 1.936 px
contra 1.120. As passadas alternam a partir daí e **convergem em duas** nos nove quadros reais;
`PASSADAS_REFINO` fica em 4 por folga, e cai para 2 acima de 300 nós.

**Preservar a ORDEM é o que mantém a moldura "Via Fulano" um retângulo** e o resultado
determinístico — "Reorganizar" continua caindo sempre no mesmo lugar. Card fixado à mão entra como
âncora de peso alto: ele restringe os vizinhos e não sai do lugar.

⚠️ **O peso das folhas sem opinião não muda a FORMA do quadro** — quando a coluna funde num bloco
só, ele apenas translada tudo. Foi medido (0,05 contra 1: os 35 nós andaram os mesmos −438 px) e não
é constante para calibrar.

⚠️ **Duas coisas foram tentadas nesta rodada e REVERTIDAS, com medição:**

- **Pesar o custo do quadro pela área** (em vez de só o lado que decide o zoom). Com o refino no
  lugar, não muda nada em nenhum dos nove quadros — o ganho que parecia dele era do refino.
- **Recomeçar o BFS dentro de um componente desconectado**, para a ilha virar árvore em camadas como
  a rede principal. É **pior**: empilhada numa coluna só, as ligações internas medem a distância
  entre dois cards vizinhos; espalhada em camadas, cada uma passa a medir uma coluna inteira — num
  quadro com ilha de 4 nós, as três arestas internas saíram de 222/222/366 px para 480/961/966 px.
  Ilha continua numa coluna própria à direita.

Medido nos **nove quadros reais** do banco, com as posições rodadas pelo `arranjar` de verdade:

| quadro | nós | comprimento médio da aresta | maior aresta | cruzamentos | linha sobre card |
|---|---|---|---|---|---|
| 4 · Lucia | 20 | 757 → **631** | 1.542 | 6 → **1** | 20 → **14** |
| 5 · Mercado Livre | 35 | 1.095 → **1.020** | 1.928 → **1.543** | 60 → **55** | 49 → **35** |
| 7 · Banco do Brasil | 44 | 1.534 → 1.533 | 2.533 → 2.523 | 0 | 85 → **78** |
| 9 · Hidratop | 24 | 691 → **589** | 1.476 → **1.217** | 26 → **17** | 21 → 23 |
| 11 · Sollosit | 35 | 1.217 → **757** | 1.999 → **1.120** | 36 → **13** | 27 → **21** |
| 12 · Nichilas | 30 | 609 → 603 | 1.266 → **985** | 0 → 1 | 10 → **8** |
| 6 · João · 8 · SD · 10 · Usina | 5·29·6 | inalterados | | | |
| **total** | | **−10 %** | **−13 %** | **−31 %** | **−15 %** |

Área somada dos nove: **−7 %**. **Zero sobreposição de cards** em todos, antes e depois. O único
quadro que ficou com a caixa maior é o 12 (2.680 × 1.840 → 3.160 × 2.045), e em troca a aresta mais
longa dele encolheu 22 %.

⚠️ O refino roda DENTRO da `simular`, que a busca de formato chama dezenas de vezes — o custo é o
que decide `PASSADAS_REFINO`. Medido: 22 ms para 35 nós e **208 ms para 500** (contra 135 ms sem o
refino), num único `arranjar` completo.

`LAYOUT_VERSION` **não muda**: a anatomia dos nós é a mesma e a coordenada salva continua válida.
Quem quiser o arranjo novo clica em **Reorganizar**, que é a intenção explícita de refazer o quadro.

### 17.5 🔴 O rótulo encosta no CARD, não no meio do feixe (2026-08-26)

"De quem é este rótulo" era a pergunta que o quadro não respondia. A pílula do vínculo ficava no
trecho MAIS LONGO da rota — e num leque o trecho mais longo é justamente o **tronco que várias
linhas dividem**. A descrição pousava no meio do feixe, cercada de linhas que não eram a dela: no
quadro 7 os "Diretor" e "Conselheiro de Administração" se amontoavam todos junto do Banco do Brasil,
a 1.500 px da pessoa que cada um qualifica. A fração por irmã do §17.3 (0,3 a 0,7) só evitava que
uma pílula cobrisse a outra — nenhuma delas passava a apontar para a sua ligação.

**O pedaço terminal é o único que a linha não divide com ninguém**: no leque que ABRE é o ramo que
entra em cada filho, no que CONVERGE é o que sai de cada pai. A pílula encosta ali, a 10 px do card.

- **O lado é o de menos companhia**, pelo grau que o tronco já calcula (`grausPorNo`) — nenhuma
  segunda regra. Empate vai para o destino, que é como a relação se lê: o vínculo qualifica quem
  CHEGA ("Sócio-Administrador" pertence à pessoa, não à empresa de onde a linha saiu).
- **Extremo compartilhado põe as pílulas em FILA** ao longo do pedaço, na ordem estável do id. Sem
  isso, três sócios entrando na mesma empresa pelo mesmo ponto davam 46 pílulas sobre pílula no
  quadro 5.
- 🔴 **Basta o CENTRO caber no pedaço.** O ramo que entra num card mede o meio do vão entre colunas
  (100 px) e "Endereço associado" mede 122: exigir a pílula inteira reprovava **92 dos 239** rótulos,
  que caíam de volta no meio da rota — os seis "Endereço associado" do quadro 11 voltavam a empilhar
  no tronco, que é o defeito original. Deixando o centro decidir, ela no máximo cobre a **própria**
  dobra, e não o feixe de outras seis linhas.

Medido nos **nove quadros reais**, rodando o traçado de verdade (`arranjar` + `atualizarArestas`)
sobre 198 pílulas:

| | antes | depois | |
|---|---|---|---|
| pílula a mais de 320 px dos dois cards que descreve | 49 | **4** | −92 % |
| pílula sobre outra pílula | 41 | **11** | −73 % |
| pílula sobre linha de outra aresta | 494 | **201** | −59 % |
| pílula sobre card | 34 | **18** | −47 % |

O preço aceito: **14 das 198** ficam a menos de 26 px de uma dobra — a dobra da própria linha.

⚠️ **A posição na fila vira MAPA antes do laço das arestas, nunca `indexOf` dentro dele.**
`atualizarArestas` roda inteira a cada movimento do ponteiro durante o arraste; a busca linear por
aresta faria o custo virar quadrático no número de linhas.

O `ancoraDaRota` (meio do trecho mais longo, com a fração por irmã) continua vivo como último
recurso, para quando nenhum dos dois extremos comporta nem o centro da pílula — dois cards quase
encostados.

### 17.6 🔴 A rede virou RETA (2026-08-26)

O pedido veio olhando o Mr Watson: as linhas de lá são **retas**, saem do meio de um lado do card e
entram no meio do lado de frente do outro. O quadro daqui era o oposto — tronco no vão da coluna,
cotovelo pelo corredor e, em último caso, Dijkstra sobre a malha de ruas do §17.3. Aquilo tudo
servia a **um** invariante (nenhuma linha passa por trás de card) e cobrava o quadro inteiro em
ângulo reto, com a mesma ligação mudando de desenho conforme o vizinho: **1.068 dobras** nos nove
quadros, contra 22 linhas retas em 239.

Agora a reta é a única regra. Sobraram duas peças do traçado antigo:

- **`caminhoDaRota`**, que com dois pontos é a própria reta (o arredondamento de canto só age em
  rota de 3 pontos).
- **`rotaDoDeck`** (§17.2), a espinha do deck de consultas — o deck é uma **pilha sob o dono**, não
  uma rede, e a reta até o quarto item passaria por trás dos três primeiros.

Foram embora, com o código: `rotaDeLeque`, `malhaDeCorredores`, `rotaPelaMalha`, `melhorRota`,
`cruzamentosDaRota`, `segmentoCortaCard`, `comprimentoDaRota`, `ordenarUnicos`, o repartidor de
trilhas do tronco, o cache de cards/malha, o flag `arrastandoCard` e as constantes `RECUO_ROTA`,
`PEDAGIO_CURVA` e `MARGEM_ROTA`. Somando o recuo novo da pílula, o arquivo encolheu **395 linhas**. `grausPorNo` ficou: quem usa hoje é o RÓTULO
(§17.5), não o traçado.

**A pílula passou a medir o recuo até sair do CARD, não do ponto de saída.** Numa reta inclinada,
andar 70 px ao longo da linha rende pouco no eixo que importa: "Sócio-Administrador" (210 px)
encostava na borda e deitava metade de si por cima do card que nomeia — **85 das 198** pílulas,
contra 18 no traçado ortogonal, que saía sempre na perpendicular. `ancoraNoExtremo` agora recebe o
retângulo do card do extremo e avança até a pílula inteira limpar ele.

Medido nos nove quadros reais, rodando `arranjar` + `atualizarArestas` de verdade:

| | ortogonal | reta | |
|---|---|---|---|
| linhas retas (de 239) | 22 | **209** | as 30 restantes são a espinha do deck |
| dobras no quadro | 1.068 | **60** | −94 % |
| pílula sobre linha de outra aresta | 201 | **79** | −61 % |
| pílula sobre outra pílula | 11 | **1** | −91 % |
| pílula sobre card | 18 | **9** | −50 % |
| pílula em cima de uma dobra | 14 | **0** | não há dobra |
| 🔴 **linha por trás de card** | **9** | **87** | o preço |

🔴 **O preço é explícito: 87 das 239 linhas passam por trás de um card** (77 delas por mais de
120 px — não é raspão). **Todas as 87 cruzam um card de uma coluna INTERMEDIÁRIA**, nenhuma cruza
card fora do caminho: é a aresta que pula coluna encontrando quem está no meio. Concentra-se onde
o nível é repartido em subcolunas — no quadro 7 (Banco do Brasil, 41 administradores em 4
subcolunas) são 34 das 43 linhas; nos quadros pequenos, 1 ou 2.

**Se isso incomodar, o conserto é no LAYOUT, não no traçado.** Quem põe um card no meio de uma reta
é a repartição do nível em subcolunas do §17.1; um arranjo pensado para rede reta (mais folga
horizontal por subcoluna, ou irmãos ordenados para deixar corredor) tira a linha de trás do card
sem devolver o cotovelo. Reintroduzir o desvio devolve as 1.068 dobras e desfaz o pedido.

> **Foi o que se fez, no mesmo dia — ver §17.7.** O cliente devolveu o quadro chamando essas 87 de
> "bagunça", e a subcoluna que as criava passou a ser **vetada**: 108 → 7 (a contagem subiu de 87
> para 108 quando o harness passou a medir também as ligações de mesma coluna e a bater no acervo
> recarregado). O preço mudou de lado: o quadro ficou alto, não ilegível.

`LAYOUT_VERSION` **não muda** — a anatomia e as coordenadas são as mesmas; mudou só o `d` das
linhas.

### 17.7 🔴 Subcoluna que põe linha por trás de card virou VETO (2026-08-26)

O §17.6 entregou a rede reta e nomeou o preço: **108 linhas passando por trás de card**. O cliente
viu o quadro pronto e devolveu o diagnóstico certo — *"agora fica tudo uma bagunça com vários se
sobrepondo, até quando tem poucos"* — apontando a `/app/investigacao/10`, uma raiz com **cinco
filhos**, onde o telefone e a localização caíam numa coluna, o presidente e um diretor noutra, e a
linha até o segundo diretor cruzava o card do primeiro.

Categorizando as 108 no harness: **100 eram a mesma coisa** — aresta que pula coluna encontrando
quem está no meio, sempre num nível repartido em **subcolunas**. É consequência direta da linha
reta: enquanto a rota desviava, a subcoluna 1 era alcançável por cima ou por baixo; com a reta, o
único caminho até ela **passa pela subcoluna 0**.

Então a subcoluna deixou de ser uma troca livre de altura por largura:

```js
if (candidato.travessias > arranjo.travessias) { return; }
```

`travessiasDe(posicoes)` refaz o traçado de `atualizarArestas` sobre as coordenadas candidatas e
conta quantas linhas cortariam um card — incluindo o **espaço reservado do deck**, que transborda o
recuo. A comparação é com o arranjo **aceito**, não com zero: quadro que já nasce com travessia
(card fixado à mão sobre um corredor) continua podendo melhorar de formato.

**Ligação dentro da MESMA coluna ganhou a espinha.** A reta vertical entre dois vizinhos de pilha é
a figura certa; com um terceiro card no meio ela vira um risco **por dentro** dele — no quadro da
Hidratop, a linha entre o primeiro telefone e a empresa atravessava outro telefone, uma foto de
fachada e um card de empresa. `pilhaObstruida()` detecta e `rotaDeEspinha()` contorna pelo corredor
livre à direita, a mesma figura do deck (§17.2). Espinhas do mesmo corredor se afastam por
`PASSO_ESPINHA` (14 px, até 4 faixas), senão duas viram uma linha só aos olhos.

Medido nos nove quadros reais:

| | reta sem veto | com veto | |
|---|---|---|---|
| 🔴 **linha por trás de card** | **108** | **7** | −94 % |
| … com corda > 120 px | 93 | **1** | |
| … pulando coluna | 100 | **0** | era o defeito |
| … dentro da mesma coluna | 5 | **0** | virou espinha |
| … contra o deck do próprio dono | 3 | 7 | o resíduo |
| linhas retas (de 257) | 227 | 218 | as 9 viraram espinha |
| largura somada | 20.280 | 13.080 | −36 % |
| 🔴 **altura somada** | **14.296** | **27.974** | o preço |

**O resíduo são 7 grazes contra o deck de consultas do PRÓPRIO nó de origem.** O deck é indentado
32 px e mantém os 280 px de largura, então ele ultrapassa a borda direita do dono em 32 px (64 no
segundo recuo) — e a linha que sai dali descendo forte raspa essa faixa. Corda de 19 a 121 px,
sempre na margem em branco do card. Consertar de verdade é estreitar o card do deck, o que muda a
anatomia dele; não vale o troco.

🔴 **O preço, explícito: o quadro fica ALTO.** Um leque grande só cabe numa coluna. O caso extremo é
a `/app/investigacao/7` (Banco do Brasil, **41 administradores** — 33 Diretor, 7 Conselheiro,
1 Presidente): era 2.680 × 1.766 com 34 linhas cruzando card, virou **760 × 8.411** sem nenhuma.

**Medido a um zoom em que o card se LÊ (0,75), a conta é outra e quase não mudou** — o que interessa
não é a caixa do quadro, é quanto se rola para ler tudo:

| quadro | telas antes | telas depois | eixos de rolagem |
|---|---|---|---|
| 4 | 1,5 | 1,5 | só vertical |
| 5 | 2,9 | 3,5 | só vertical |
| 7 | 2,3 | 3,1 | só vertical |
| 8 | 1,6 | 2,1 | só vertical |
| 9 | 1,8 | 2,0 | só vertical |
| 11 | 3,5 | 3,9 | dois eixos |
| 12 | 3,0 | 2,7 | dois eixos |

Área a percorrer: **+15 % na média**. E a rolagem passou de **dois eixos em 6 dos 9 quadros para um
eixo em 7 dos 9** — o quadro ficou mais estreito que a tela, e ler virou descer, não varrer.

⚠️ **A pasta (§22) NÃO cobre esse caso, por decisão escrita.** `FAMILIAS_AGRUPAVEIS` recolhe
atributo (telefone, e-mail, endereço, parentesco) e imóvel; **sociedade e administração estão
explicitamente de fora** (§22.2), porque recolher um sócio esconderia a sociedade. Estender a pasta
a leque GRANDE de administração — "33 diretores" num card só, a partir de um teto alto e só para nó
de grau 1 — é a única saída que faz o quadro caber, e é decisão de produto em aberto, não dívida
técnica. Enquanto ela não existir, o quadro do BB é uma tira alta.

⚠️ **Escapatória por altura foi testada e REPROVADA.** Liberar a subcoluna quando o quadro passa de
um teto (2.500 / 3.500 / 5.000 px) devolve 20 a 85 linhas por trás de card e **não faz o quadro
caber assim mesmo**: com o teto em 5.000, o quadro 7 vai a 1.240 × 4.226 e continua exigindo o
mesmo zoom. Para um leque de 43, nenhum arranjo cabe na tela — só mostrar menos cards cabe.

`LAYOUT_VERSION` **não muda**: a anatomia é a mesma, o arranjo é que escolhe outro formato.

### 17.8 🔴 O rótulo virou uma CAMADA acima de todas as linhas (2026-08-26)

Em SVG quem manda é a ordem do documento. Com a pílula dentro do `<g>` da própria aresta, ela ficava
**sob** toda linha desenhada depois dela — e a rede reta e mais estreita do §17.7 deixou o feixe
muito mais denso: **245 pares pílula-riscada-por-linha** nos nove quadros, contra 96 antes do veto,
sendo **112 riscos que de fato aparecem** (a linha vem depois na ordem). É metade da "bagunça" que o
cliente viu.

O `#inv-edges` passou a ter dois `<g>`: **linhas embaixo, rótulos em cima**. A pílula é **irmã** da
linha, não filha, e leva a mesma classe `inv-aresta-grupo` e o mesmo `data-aresta` — os toggles de
estado (`is-rastreada`, `is-apagada`, `is-filtrada`, `is-selecionada`) varrem
`.inv-aresta-grupo` inteiro e pegam as duas peças de uma vez, então **nenhum seletor do CSS mudou**.

- Sem `tabindex`/`role` no grupo do rótulo: quem responde a clique e teclado é a linha, e um segundo
  ponto de foco pelo mesmo vínculo seria uma parada a mais no Tab por nada.
- O **×** de desfazer associação manual **fica com a linha**: ele se revela por `:hover` no grupo, e
  a pílula tem `pointer-events: none` — na camada de cima o hover nunca chegaria nele.
- A **exportação** (`arestasEmSvg`) emite todas as pílulas depois de todas as linhas, pelo mesmo
  motivo: emitir cada uma logo abaixo da sua linha faria o PNG baixado divergir da tela.

### 17.9 O piso do zoom caiu para 0,10 (2026-08-26)

Consequência direta do §17.7. Enquanto o arranjo trocava altura por subcolunas, quadro nenhum
passava de ~2.300 px e o piso de **0,25** nunca era alcançado. Com a tira alta, o **"enquadrar"**
batia no piso e devolvia um recorte centrado em vez do quadro inteiro — o gesto que existe para
responder "onde eu estou" passou a mentir justamente no quadro em que a pergunta aparece. E o
minimapa não cobre a falta: ele **foi removido**, com "enquadrar e zoom são suficientes para
orientação" escrito no lugar.

O piso agora é o do **conteúdo**, não o do texto: a 0,10 o card é uma marca de 28 px e ninguém lê
nada — é o mapa, e é para isso que se pede enquadrar. `Investigacao::viewport()` guarda o mesmo
piso; travado em 0,25 no servidor, recarregar desfazia o enquadramento.

## 18. F12 — o endereço vira imagem (2026-08-25)

O nó `Localização` mostrava uma linha de texto. Endereço é a única informação da ficha que se
**reconhece** antes de se ler, e num dossiê saber se o CNPJ funciona num prédio comercial, num
galpão ou na sala da casa de alguém muda a leitura de tudo que está em volta. Agora o card traz a
foto e o painel abre satélite, fachada e a rua arrastável.

`config/mapas.php` · `App\Support\Mapas\{PreviaLocalizacao, Geocodificador, Coordenada}` ·
`GET /app/investigacao/{id}/localizacao/{token}` · miniatura e painel em `public/js/investigacao.js`.

### 18.1 Custo: R$ 0, e o teto é o tier do Google

Nada disso passa pelo `SaldoService` — é custo nosso, não item de venda. Cabe no gratuito:
Street View metadata é ilimitado, Embed é ilimitado, Static e Geocoding dão 10k/mês cada. Com o
canvas em janela fechada (`BuscaBens::liberada()`), o volume é de dezenas por mês.
⚠️ **Ao abrir o produto, isto vira a primeira coisa a revisar**: a partir daí Static custa
~US$2/1000 e Street View ~US$7/1000, sem teto por conta.

### 18.2 São DUAS chaves, e trocar uma pela outra não é organização

| Chave | Quem chama | Trava | APIs |
|---|---|---|---|
| `MAPAS_GOOGLE_KEY_WEB` | o browser, no `<img>` | referrer `https://oficialdata.com.br/*` + assinatura | Static, Street View, Embed |
| `MAPAS_GOOGLE_KEY_SERVIDOR` | o Laravel | IP da VPS (v4 **e** v6, em CIDR) | Geocoding, Street View metadata |

🔴 **O Geocoding RECUSA chave com restrição de referrer** — `API keys with referer restrictions
cannot be used with this API`. Não é escolha nossa. Unificar as duas obriga a escolher entre deixar
a chave do HTML sem trava ou ficar sem geocodificação.

`MAPAS_GOOGLE_SIGNING_SECRET` é a segunda tranca da chave web: a assinatura cobre path + query,
então quem copiar a chave da página consegue no máximo repetir a MESMA requisição. O segredo nunca
sai do servidor — quem assina é o Laravel, o browser recebe a URL pronta. **O Embed API é a única
das três que recusa o parâmetro `signature`**; a trava dele é só o referrer, aceitável porque não
há cota a queimar.

### 18.3 🔴 A foto nunca aparece sem a data da captura

Street View é foto de quando o carro passou — de meses a uma década atrás. Sem carimbo, uma imagem
de 2019 dentro de um dossiê é lida como o imóvel de hoje e sustenta conclusão errada. Por isso
`capturada_em` viaja no MESMO array da URL (não é campo opcional que a view escolhe ignorar), o
card imprime a data sobre a miniatura e o painel a repete ao lado da legenda. Mesma decisão do
commit `621c08a9`.

### 18.4 🔴 Fachada exige coordenada precisa; satélite não

A ordem de geocodificação é BrasilAPI CEP v2 (grátis) → Google Geocoding, e ela inverte quando o
endereço tem NÚMERO: aí o Google vem primeiro, porque o CEP nunca chega à casa certa. Medido em
2026-08-24: 6 de 7 CEPs de capitais têm coordenada na BrasilAPI (Rio Branco não).

O que a precisão decide:

| `location_type` | Precisão | Satélite | Fachada |
|---|---|---|---|
| `ROOFTOP` | `rotulo` | ✅ | ✅ |
| `RANGE_INTERPOLATED` | `rua` | ✅ | ✅ |
| `GEOMETRIC_CENTER` · `APPROXIMATE` · CEP | `aproximada` | ✅ | ❌ `endereco_impreciso` |

Com o centro do CEP, o Street View devolve com a maior naturalidade a foto de uma rua qualquer do
município — e ela apareceria ao lado do nome da empresa como se fosse o endereço dela. O satélite
continua útil na mesma coordenada porque o telhado ao menos situa a quadra.

⚠️ **Sem `MAPAS_GOOGLE_KEY_SERVIDOR` preenchida, NENHUMA fachada aparece**: o geocode cai só na
BrasilAPI, cuja precisão é sempre `aproximada`.

🔴 **O CEP sai da linha de busca quando o endereço tem número.** Medido na origem em 2026-08-25:
`Av. Brig. Faria Lima, 3477, Itaim Bibi, São Paulo, SP` devolve `ROOFTOP`, e a MESMA linha com o
CEP no fim cai para `GEOMETRIC_CENTER` — o Google passa a casar a região postal em vez da casa, e
`GEOMETRIC_CENTER` é justamente a precisão que barra a fachada. Passá-lo como
`components=postal_code` derruba do mesmo jeito. Em quatro outros endereços testados (SP, Campo
Grande, Dourados, Rio Branco) tirar o CEP não piorou nada. Sem número ele volta, porque aí é ele
quem estreita a região.

⚠️ **O metadado do Street View usa a chave WEB, não a de servidor.** A de servidor é restrita ao
Geocoding — pedir Street View com ela devolve `This API key is not authorized to use this service
or API`, e a fachada sumia com a mensagem errada `sem_cobertura`. A chave web responde à chamada de
servidor porque o referrer só é cobrado nos endpoints de IMAGEM.

### 18.5 🔴 `heading`: a diferença entre a fachada e o asfalto

Sem `heading`, a Street View Static aponta a câmera na direção em que o **carro seguia** — devolve
a via à frente, não o imóvel. Medido em 2026-08-25: um panorama da Paulista sem `heading` devolveu
o **interior de um túnel**, entregue como se fosse o endereço da empresa. O rumo correto vai da
posição do PANORAMA (que o metadado devolve, e que fica na via) até a coordenada do imóvel — por
isso `metadadoFachada()` guarda `location.lat/lng` além do `pano_id`. `pitch: 8` levanta a câmera
para rua estreita com prédio alto.

⚠️ Onde há túnel sob a via, o panorama mais próximo pode ser o de DENTRO dele — `source=outdoor`
não exclui túnel. Pelo mesmo motivo, prédio recuado com entrada coberta pode devolver o panorama da
marquise em vez da fachada da rua (visto em Faria Lima 3477). Não há sinal no metadado para
detectar nenhum dos dois; é limite conhecido da origem, e o botão **Andar pela rua** é o
contrapeso — de lá o usuário caminha até o ponto certo.

**Validado em produção (2026-08-25)** com endereço real em 4 municípios: São Paulo, Campo Grande,
Dourados e Rio Branco — todos com fachada de rua legível, inclusive Rio Branco, cujo CEP não tem
coordenada na BrasilAPI.

### 18.6 A prévia é preguiçosa, e o token existe por segurança

Montar a prévia custa duas idas à rede. O canvas desenha a rede inteira de uma vez: vinte empresas
fariam quarenta chamadas síncronas antes do primeiro pixel, para prévias que ninguém abriria. Então
`preparar()` **não vai à rede** — devolve o que já estiver em cache e, para o resto, um token; a
tela troca o token pela imagem em `GET /{id}/localizacao/{token}` quando de fato mostra o nó.

🔴 **O token é a chave de cache de um endereço que o SERVIDOR leu da ficha.** Sem ele, o endpoint
seria um geocodificador aberto, pago por nós, com o texto ditado pelo navegador. A rota exige
40 hexadecimais e a investigação ser do usuário.

Estados de `fachada_ausente`, e por que são três: `pendente` (passagem só-cache, ainda não se
perguntou), `sem_cobertura` (perguntou-se e o Google nunca passou na rua), `endereco_impreciso` (a
coordenada não sustenta a foto — este tem conserto: completar o número no cadastro).

### 18.7 O dinheiro: `/app/admin/mapas`

A prévia é a única coisa da plataforma que consome API paga **sem passar pelo `SaldoService`** —
custo nosso, não item de venda. Se subir sozinha, ninguém é avisado por uma cobrança recusada: a
conta simplesmente chega. Por isso tem tela própria em **Sistema › Mapas e geolocalização**, com
tile na Visão Geral do console.

`AdminMapasController` · `App\Services\Mapas\ConsumoMapasService` · ledger em `provedor_custos`
com `provedor = 'google_maps'` e `fonte_chave` **nula** (mapa não é fonte do catálogo; preenchê-la
faria a prévia de endereço aparecer na análise de margem POR FONTE como se fosse consulta vendida).

🔴 **Tela separada de `/app/admin/provedores` de propósito.** Lá o modelo é PRÉ-PAGO: há saldo, ele é
conferido na origem, o gasto o consome. O Google é PÓS-PAGO com franquia — não há saldo a ler, há
fatura a evitar. Misturar faria a tela de caixa mentir sobre quanto ainda temos.

**O teto é freio de mão, não alarme.** Atingido, `PreviaLocalizacao::habilitada()` devolve `false`, a
prévia para de emitir imagem e o nó volta a ser texto. Fica em `habilitada()` para valer nos DOIS
caminhos (grafo e endpoint) — checar só num deles deixaria a porta lateral aberta. `0` desliga o
freio; definido em **R$ 50** em 2026-08-25.

O valor persiste em `comercial_parametros`, registrado em `ComercialParametroService::DEFAULTS` com
`grupo => GRUPO_EXTERNO`. O grupo existe por duas razões ao mesmo tempo: a chave **não cai em
`orfaos()`** (onde o admin poderia apagá-la achando que é lixo de feature morta) e **não aparece** em
`/app/admin/comercial` — dois controles para o mesmo valor divergem, como já aconteceu com a troca de
visão e o sino de alertas.

⚠️ **O teto NÃO protege contra chave roubada.** Ele conta o que o NOSSO servidor emite. A chave web é
pública por construção (vai no HTML) e o referrer se falsifica com uma linha de curl — verificado em
2026-08-25: `Referer` forjado devolve `200` sem assinatura nenhuma. Quem usa a chave direto no Google
nunca passa por nós, e o contador fica cego. A defesa real é do lado do Google: **cota por API**
(Console → APIs e serviços → Cotas) e **alerta de orçamento** (Faturamento → Orçamentos e alertas).
O teto do app é a terceira camada — impede que o uso LEGÍTIMO dispare quando o produto abrir.

**O número é estimativa, e a tela diz isso.** Duas razões independentes: o Google nunca declara preço
na resposta (≠ `header.price` da InfoSimples), e a imagem é baixada pelo NAVEGADOR — contamos a
EMISSÃO, que é o teto do que pode ter sido cobrado. Dentro da franquia, R$ 0,00 é **fato**
(`billable = false`), não arredondamento.

### 18.8 Defeitos que só a revisão pegou (2026-08-25)

- 🔴 **`Cache::remember` não guarda `null`** — relê, acha nulo e roda o callback de novo. Medido: **3
  chamadas ao Google para o mesmo endereço irresolúvel**, e seriam infinitas. Corrigido com sentinela
  (`SEM_RESULTADO`) e TTL menor no negativo (7 dias contra 180 do acerto: coordenada não envelhece,
  base de endereço melhora). ⚠️ Falha de REDE não entra na sentinela longa — cachear indisponibilidade
  por 180 dias apagaria um dado que existe.
- **Promessa compartilhada entregava a um só.** Dois nós com o mesmo endereço compartilham o token; a
  promessa gravava direto em `no.previa`, então o segundo esperava para sempre por um dado escrito no
  objeto do primeiro. Agora ela resolve COM o resultado e cada chamador grava no seu nó.
- **Escrita por nó a cada render.** O cache é `database`: o grafo gravava um token por nó em toda
  pintura, inclusive para endereço já resolvido que a tela nunca pediria de volta. Grava só quando
  ainda falta buscar algo.
- **Card redesenhado perdia a imagem em silêncio** — o `.then` escrevia no elemento capturado, já fora
  do documento. Reconsulta pelo id. Imagem que dá 404 (`return_error_code`) esconde a tira em vez de
  mostrar ícone quebrado.
- **A view admin saía como HTML cru**: o controller devolvia a parcial sem envolver em
  `autenticado.layouts.app`, o que as outras telas admin fazem. Junto: duas classes Tailwind de valor
  arbitrário não existiam no CSS compilado (`public/build/` não está no git) — viraram CSS próprio na
  view, sem depender de `npm run build`; e o seletor de mês mostrava "August de 2026" porque
  `translatedFormat` segue `app.locale`.

### 18.9 🔴 O endereço da Fonte Investigativa não tinha prévia nenhuma (2026-08-26)

Sintoma relatado no quadro 4: no MESMO canvas, o card `Endereço cadastral` da RFB mostrava a
fachada e os seis endereços da ficha investigativa mostravam **texto**.

Não era lentidão, cota nem falha do Google. `GrafoService` só monta `previa` quando a ficha traz
`endereco_partes` — as partes CRUAS, que só a RFB manda (`FichaCadastralPublica::paraGrafo`). A
Fonte Investigativa entrega o endereço numa linha só:

```
R HAYEL BON FAKER, 2277 -  - JD S PEDRO, DOURADOS-MS 79810050
```

Sem as partes, `PreviaLocalizacao::preparar()` nunca era chamada, o nó nascia sem token e
`htmlMiniaturaPrevia()` devolvia string vazia — **nunca pedia imagem nenhuma**.

`App\Support\Mapas\EnderecoTexto` desmonta essa linha (`LOGRADOURO, NÚMERO - COMPLEMENTO -
BAIRRO, MUNICÍPIO-UF CEP`), expande a abreviatura do logradouro e do bairro e devolve as mesmas
chaves que o geocodificador já entende. ⚠️ O docblock de `FichaCadastralPublica` avisa que desmontar
linha com regex erra — e continua valendo: **quem TEM as partes segue passando as partes**. Aqui o
alvo é um formato só, fixo, medido em 12 endereços de 2 fichas reais; o que não casa devolve `null`
e o card volta a ser exatamente o que era.

**A segunda função é DEDUP, e ela conserta um defeito vizinho.** O id do nó é hash do TEXTO, então
`R PONTA PORA, 615 -  - JD AMERICA, DOURADOS-MS 79824130` e `RUA PONTA PORA, 615, JARDIM AMERICA —
DOURADOS/MS — 79824130` eram **dois cards** apontando para a mesma casa — e só um deles com foto.
`idInformacao()` passou a chavear localização por `EnderecoTexto::canonico()` (CEP + número +
esqueleto do logradouro, sem acento e sem abreviatura), a mesma decisão que o telefone já tinha.
Sem CEP, o município entra na chave: "Rua das Flores, 100" existe em toda cidade do país.

⚠️ Chave nova = **id novo**: coordenada salva e lápide de remoção que apontavam para o hash antigo
ficam inertes, como sempre acontece quando a anatomia do id muda.

## 19. O painel do nó lê o TIPO DE PESSOA, e a oferta sabe o que já entregou (2026-08-25)

Dois defeitos da mesma tela, achados no caso #8 (`SD STUDENT TRAVEL LTDA`, CNPJ).

### 19.1 🔴 Requisito de PF não vale para CNPJ

O card **Valores a receber (Banco Central)** e o da **CND Federal** pediam **data de nascimento** de
um CNPJ. A causa: `CatalogoFontesAvulsas` devolve o mapa cru de `advocacia.requisitos_pf` sem olhar o
tipo do alvo, e `InvestigacaoController::acoes()` somava esse mapa para todo mundo. `/app/consultas`
sempre fez o recorte (`consulta-fontes.js`: `if (alvo.tipoPessoa === 'PF')`) — o canvas não fazia.

Hoje `requisitos_pf` só entra quando `tipo_pessoa === 'PF'`; `requisitos_alvo` e `requisitos_acao`
continuam valendo para os dois, porque a UF da Pesquisa Prévia é parâmetro comercial da busca, não
dado pessoal.

### 19.2 A abertura da PJ é fato público — a tela preenche, não pergunta

Tirado o nascimento, o BCB de PJ caía em `INDISPONÍVEL`: `BcbValoresReceberFonte::aplicavelPara()`
exige a **data de abertura**, e o cadastro local só ganha essa coluna depois de uma consulta
cadastral paga (`ProcessarConsultaJob` a propaga do `cadastro` no mesmo lote). Todo CNPJ nunca
consultado ficava fora da fonte.

A minhareceita publica a abertura de graça e o canvas **já leu a ficha** para derivar a rede. Então:

- a ficha pública passa a ser lida para **todo PJ** (era condicionada a `sintegra`/`jucesp` estarem
  no catálogo do caso — quem tirasse as duas perdia o dado);
- `data_inicio_atividade` entra no contexto de aplicabilidade **e** viaja na ação como
  `parametros_automaticos`, que o JS mescla no `dados_pf` do POST canônico;
- `ConsultaController` aceita `dados_pf.*.data_inicio_atividade` (validado por `DataInformada`) e
  usa o valor **só quando o cadastro local está vazio** — o dado que o usuário mantém continua
  vencendo.

⚠️ `parametros_automaticos` é fato **público do alvo**, nunca dado que o usuário teria de digitar.
Requisito que a pessoa responde continua sendo `requisitos_faltantes`, com campo na fase 2.

### 19.3 O botão parou de vender de novo o que já foi entregue

O rótulo era `Consultar` para sempre. O preço disso está no histórico da conta: os lotes **#376,
#377 e #378** são o MESMO CNPJ com as MESMAS oito fontes pagas em 55 minutos, e os **#369, #370 e
#371** o mesmo `cadastro` três vezes — nada na tela separava "ainda não fiz" de "já está pronto".

`InvestigacaoController::fontesJaConsultadas()` lê, por documento, o que a conta já consultou:

- a lista de fontes sai de **`consulta_lotes.fontes_selecionadas`** (o que foi PEDIDO), nunca das
  chaves de `resultado_dados` — elas misturam fonte com sub-bloco do pipeline cadastral (`qsa`,
  `endereco`) e **não têm entrada para o `cadastro`**, que grava na raiz;
- só conta resultado em `sucesso`: consulta que falhou e foi estornada não pode virar "já
  consultada", ou a tela esconderia uma entrega que o usuário ainda não teve;
- a data exibida passa por `HoraBr` (o Laravel grava em UTC; lote fechado depois das 21h sairia
  datado de amanhã).

O card então diz `Consultar novamente` — e, quando a fonte é paga, escreve que **repetir é uma nova
cobrança**. Ao fim do lote o painel relê `/acoes` sozinho: o payload guardado em `st.acoesDados` é o
de ANTES da consulta e continuaria oferecendo tudo como primeira vez.

**Caso especial `cadastro` (`ja_no_quadro`).** A rede do canvas é derivada da **mesma origem
gratuita** do `cadastro` (minhareceita): razão social e QSA aparecem no quadro antes de qualquer
consulta registrada. O botão dizia "Consultar sem custo" para algo que o usuário estava vendo. Com
ficha no quadro e nenhum lote, o card vira `Consultar novamente` com `consultada_em = null` — sem
data, porque inventá-la seria mentir — e a dica explica o que a consulta acrescenta: a versão de
hoje e o registro na conta, com comprovante.

## 20. 🔴 O sócio identificado no meio da caminhada continua sendo caminhado (2026-08-25)

Sintoma: um sócio real do acervo aparecia com **6 participações societárias em `/app/bens`** e uma
única empresa no quadro — justamente a empresa por onde ele havia entrado na rede.

Não era dado faltando. As 6 linhas estavam em `bens_encontrados` (`fonte = participacao_societaria`).
Era **ordem de execução** no `GrafoService`:

1. Quem vem do QSA nasce **mascarado** (`***036521**`, no formato que a RFB publica), com
   `documento = null`.
2. A caminhada em largura só enfileira quem tem documento — o nó mascarado nunca entrava na fila.
3. `resolverIdentidades()` rodava **uma vez, depois da caminhada inteira**. O nó virava
   `pf_…`, consultável… e **mudo**: ninguém mais leria `bensPorDocumento()` para ele.

A correção resolve a identidade **ao fim de cada nível** e devolve o documento promovido à fila,
enquanto ainda há profundidade para gastar (`resolverIdentidadesPendentes()`). O filtro por chave
`máscara|nome` — a mesma do casamento — evita repetir as 3 queries de identidade a cada nível;
chave nova, inclusive a de um homônimo com a mesma máscara, refaz a rodada.

A passada final **continua existindo**: a saída por teto (`MAX_NOS`) pula a resolução do nível, e
sem ela o sócio ficaria mascarado com as arestas apontando para um id que não existe mais.

Medido num quadro real de produção: **6 nós / 5 arestas → 29 / 29**, com as 6 sociedades dele
no nível 2 e o QSA delas no nível 3. Quando as duas pontas se encontram (a aresta do dump e a do
QSA da empresa), vence o QSA: mesma ligação, `REGISTRO_OFICIAL` em vez de indício.

## 21. O dossiê do nó: profundidade e CORRELAÇÕES (2026-08-26)

O drawer de Informações respondia "o que existe salvo sobre este documento" — certidão, consulta,
bem, processo, cada bloco por si. A pergunta que fecha diligência é outra: **o que estes registros
dizem QUANDO POSTOS LADO A LADO**. Duas empresas do alvo no mesmo endereço, o mesmo sócio em três
quadros, o mesmo imóvel apontando para dois alvos da conta, um cadastro seu no polo contrário de um
processo — nada disso está em fonte nenhuma: nasce do cruzamento, e antes só existia se alguém
abrisse quatro telas e lembrasse de comparar.

Montagem inteira em `App\Services\Investigacao\DossieDoNo`; o controller ficou com autenticação,
gate e validação do documento. Mesma rota (`GET /app/investigacao/{id}/informacoes?documento=`),
mesmas chaves de antes — o que havia continua onde estava.

🔴 **Orçamento ZERO de chamada paga.** Tudo é `select` no acervo do próprio usuário, mais a ficha
pública de CNPJ que já está no cache gratuito de 12 h. Abrir a ficha de um nó não pode cobrar, e um
dossiê que consulta origem ao abrir vira fan-out de emolumento no primeiro clique.

### 21.1 O que cada bloco passou a dizer

| Bloco | Antes | Agora |
|---|---|---|
| **Certidões** | órgão · status · "arquivo salvo" | **vale hoje?** (`Vencida há 3 dias` / `Vence hoje` / `Válida por mais N dias`, com semáforo), código de controle, **o PDF abre daqui** (Meus Arquivos) e o link da consulta que a emitiu |
| **Certidões pedidas** | não existiam na ficha | pedido em `CertidaoPedido::ABERTOS` aparece como **pedida, ainda não entregue** |
| **Processos** | número · tribunal · classe | **polo do alvo** (Executado, Requerente…), partes, valor da causa, distribuição, grau, foro/vara, área |
| **Movimentações** | 12 no total | **as 3 últimas de CADA processo** |
| **Bens** | uma linha de três palavras | fatos que a fonte publicou junto (cartório, CNS, capital, CNAE, situação, entrada na sociedade) e o **quadro societário** da empresa |
| **Consultas** | 8 últimas | 8 últimas **de N**, com o gasto rateado no alvo |
| **Identidade** | ficha só para CNPJ | **PF ganhou ficha**: nome na Receita, nascimento, nome da mãe, UF — o que a `cadastro_pf` já paga tinha e a tela não mostrava |
| **Vigilância e risco** | não existia | alertas abertos, processos monitorados, vigilância de parte e score fiscal do alvo |

⚠️ **"Sem validade declarada" não é vencimento.** Existe origem que não publica prazo; carimbar
vencida uma certidão dessas é inventar fato contra o próprio acervo — por isso o chip é cinza, e
não vermelho.

🔴 **O teto de movimentações era global**, e um processo movimentado engolia a cota inteira: dez
andamentos de uma ação e nenhum das outras onze. Agora o corte é por processo.

### 21.2 As sete correlações

Todas locais, todas sobre o acervo do próprio usuário:

| Chave | O que casa | O que ela NÃO afirma |
|---|---|---|
| `socio_recorrente` | a mesma pessoa no quadro de ≥ 2 empresas do alvo (máscara + nome canônico) | identidade — o CPF do sócio vem mascarado; afirma **repetição** |
| `endereco_societario` | ≥ 2 empresas do alvo no mesmo endereço da RFB | nada por si: contabilidade e sede compartilhada produzem o mesmo sinal |
| `bem_compartilhado` | mesmo identificador de bem em outro alvo da conta | que os registros sejam o mesmo fato — cada um mantém vínculo e confiança da sua fonte |
| `processo_compartilhado` | mesmo `numero_cnj` em outro alvo da conta | de que lado cada um está — quem responde isso é a linha "Partes" |
| `contraparte_no_acervo` | nome de outro cadastro seu **no polo** de um processo do alvo | identidade: o casamento é por nome publicado pelo tribunal, sem documento na origem |
| `contato_compartilhado` | telefone/e-mail que outro cadastro da conta também publica | patrimônio: contato repetido liga administração — contador, escritório, família |
| `janela_societaria` | entrada em sociedade a < 180 dias da distribuição de um processo do alvo | **fraude, blindagem ou intenção**. É coincidência de datas entre dois fatos públicos |

🔴 **Cada bloco termina no que ele não afirma, na própria tela** (`nao_afirma`). Correlação lida
como conclusão é o que produz petição errada, e a `janela_societaria` é a que mais convida ao erro:
ela desenha a silhueta de fraude à execução sem nenhuma prova de intenção. O texto diz isso com
todas as letras, e a palavra "fraude" só aparece na frase que a nega.

🔴 **Nenhuma máscara é completada.** O sócio recorrente é reconhecido por `máscara + nome canônico`
— o mesmo teto de `promoverMascarados()` (§2). A máscara viaja como veio: é ela que permite
reconhecer a mesma pessoa em dois quadros, e completá-la seria republicar o que o mascaramento
existe para dificultar.

### 21.3 Na tela

As correlações são o **primeiro grupo e o único aberto por padrão**: são a única coisa da ficha que
nenhuma outra tela entrega, e enterradas embaixo de seis grupos fechados ninguém as encontraria. O
resto segue a anatomia de sempre — cartões altos sob "Informações avançadas", fechados.

Três detalhes de CSS que valem para a próxima ficha: `.inv-acao-topo` é **grid de 42 px** para a
marca do órgão e espremia título com chip; `.inv-no-chip` é `position: absolute` do card da rede e
sai do fluxo dentro do drawer. Daí `.inv-ficha-topo` e `.inv-ficha-chip`. O semáforo de validade
(`.inv-validade.is-vencida|is-vencendo|is-valida|is-indefinida`) se lê antes da data.

Custo medido em produção (2026-08-26): **16 queries / 177 ms** num CPF com 19 bens e 11 consultas,
**18 / 24 ms** num CPF com 6 sociedades — a mesma ordem de grandeza de `RelacoesDoAlvo`, que faz o
lado do dossiê de `/app/bens`.

Suíte da Investigação: 148 testes / 1.133 asserções (6 novos aqui).

## 22. As folhas repetidas viram PASTA (2026-08-26)

A Fonte Investigativa (`/cpf3`) devolve, de um CPF só, dezenas de telefones, e-mails e endereços; a
pesquisa prévia do ONR devolve dezoito matrículas. Cada valor virava um card irmão do mesmo pai, e
a investigação 4 saía com **~40 folhas num nível** — o arranjo abria subcolunas até o "ajustar à
tela" cair para 32 %, e um telefone passava a ocupar a mesma área visual da empresa que decide o
caso.

🔴 **A rede desenha ENTIDADE; atributo é dossiê do dono.** Telefone, e-mail, endereço, parente e
apontamento de matrícula descrevem quem já está no quadro — não são um segundo personagem da
história. A partir de `MIN_PARA_AGRUPAR` (4) folhas da mesma família num mesmo dono, elas nascem
dentro de um card colapsado: `Telefones · 10 números`.

`GrafoService::agruparFolhas()` (último passo da derivação) · `POST /{id}/informacoes/expandir` ·
`Investigacao::expansoesInformacoes()` · `.inv-no.is-grupo` em `public/js/investigacao.js`.

### 22.1 🔴 A exceção que é o produto inteiro

**Valor com dois ou mais donos NUNCA entra numa pasta.** O mesmo telefone na mãe e no filho, o
mesmo endereço em duas empresas, é exatamente o achado que justifica existir um canvas em vez de
uma lista — recolhê-lo dentro de uma pasta apagaria a resposta. Ele continua desenhado solto, com
as duas linhas à vista, e a própria ficha da pasta diz isso ao usuário.

Por construção, não por exceção escrita à mão: **agrupa-se só o nó de GRAU 1**, e compartilhar dono
é ter grau 2. O mesmo grau protege o resto da tela de graça — sócio já expandido, imóvel com
documento registral pendurado e alvo com consultas abertas têm todos grau ≥ 2 e ficam de fora.

### 22.2 O que é agrupável, e por que pelo VÍNCULO

`FAMILIAS_AGRUPAVEIS` lista os vínculos de ATRIBUTO — telefone, e-mail, endereço e parentesco —, e
imóvel entra pelo OBJETO (a pesquisa prévia grava `INDETERMINADO` de propósito, então ler o vínculo
jogaria as 18 matrículas fora de qualquer família).

⚠️ Decidir pelo TIPO DE CARD seria o desenho errado: um sócio pendurado numa empresa só também é um
nó de pessoa de grau 1, e recolhê-lo esconderia a sociedade — o oposto do que a tela existe para
mostrar. Sociedade (`socio`), administração (`administrador`) e patrimônio não-imóvel não têm
família aqui, e por isso nunca entram numa pasta.

Ficam de fora também o card que a pessoa **fixou à mão** e o que ela **removeu do quadro**: o gesto
do usuário não é desfeito por um número.

### 22.3 A pasta MOSTRA antes de abrir

Um card escrito só "Telefones · 10" trocaria dez cards por um clique **e** dez cards. Ele traz as
três primeiras linhas de verdade, o rodapé conta o resto (`+7 · ver todos`), e a pasta de endereços
herda a miniatura do primeiro item — endereço é a única informação da ficha que se reconhece antes
de se ler (§18).

🔴 **A foto da pasta leva o selo `1 de N`.** Ela é de UM dos endereços; sem dizer qual, apresenta-se
como "o endereço desta pessoa" — o mesmo tipo de mentira silenciosa que a data da captura existe
para evitar (§18.3).

Clicar é LER: abre a ficha com a lista inteira, sem teto. Desenhar no quadro é um botão explícito lá
dentro — mesma decisão do hub de consultas (§14.1.2), e aqui ela pesa mais, porque explodir 18
matrículas é gesto caro de desfazer.

🔴 **A linha da pasta carrega a evidência MAIS FRACA dela.** Um balde de telefones pode misturar o
número publicado na Receita (cadastro oficial) com o que a base agregada associou (indício); pintar
a linha de azul-registro faria uma pasta de um dado oficial e nove pistas se apresentar inteira como
cadastro.

### 22.4 O contador dos filtros passou a contar ITENS

O chip de vínculo somava ARESTAS. Com a pasta, 17 matrículas são uma aresta só — o chip dizia
`Imóveis 2` ao lado de um card escrito `17 matrículas`, dois números da mesma coisa e um deles
falso. Agora a aresta que aponta para uma pasta vale o total dela.

Junto, dois grupos de filtro que estavam errados desde a Fonte Investigativa: `telefone_investigativo`,
`email_investigativo` e `endereco_investigativo` caíam em **Outros** (o filtro "Contato e localização"
desligava metade das linhas de contato e deixava a outra metade acesa), e filiação/parente ganharam
**Parentesco** próprio — relação entre pessoas não é contato.

⚠️ **`LAYOUT_VERSION` foi para 13, e isso descarta a coordenada salva.** As posições apontavam para
cards que agora moram dentro de um nó que não existia; sem a troca, o quadro reabria com um punhado
de posições órfãs e a rede espremida num canto. Comportamento de sempre da troca de versão (§17.1).

Medido nos quadros de produção, com `Reorganizar` + `Ajustar à tela`:

| quadro | antes | depois |
|---|---|---|
| 4 · Lucia | ~40 nós · **32 %** | 20 nós (4 pastas) · **44 %** |
| 9 · Hidratop | ~50 nós · **~30 %** | 24 nós (3 pastas) · **44 %** |

Suíte da Investigação: 201 testes / 1.431 asserções (12 novos aqui, mais 8 de `EnderecoTexto`).

⚠️ *(Histórico: o `DossieExport` foi apagado em 23/12/2026; o Dossiê do Caso desenha a rede a partir de `investigacao_relacoes`, ver [pdf.md](../../plataforma/pdf.md#dossiê-do-caso).)* **O dossiê em PDF agrupa igual.** `DossieExport` roda o mesmo `agruparFolhas()` sobre a rede
local: a figura promete ser "o quadro que o usuário arrumou", e sem isto ela sairia com as 40 folhas
que o canvas recolheu — empilhadas na coluna de órfãos do `GrafoImagem`, já que o layout salvo passou
a ter coordenada só para as pastas. Nada se perde no documento: contato, endereço e bem são conteúdo
de FICHA, e continuam impressos por extenso.

## 23. O card diz o que a consulta RESPONDEU (2026-08-27)

O quadro sabia que a fonte respondeu e qual foi o veredito — `Consta`, `Nada consta`, a data e a
idade. Não sabia **o quê**. Quantos protestos, quais placas, até quando a certidão vale, em quantos
cartórios o nome apareceu: tudo isso morava atrás de `Abrir o resultado completo`, que é outra aba,
um card por vez, toda vez. Um alvo com doze fontes custava doze abas para uma conferência de
relance.

🔴 **Releitura, custo zero, sem vocabulário paralelo.** Tudo sai do MESMO bloco que o
`ResultadoDetalhePresenter` já monta para `/app/consultas` e que a derivação já lia para descobrir a
situação do card — `GrafoService::resumoDoBloco()` só encolhe o que já estava em memória. Nenhuma
query nova, nenhuma origem chamada, nenhuma cobrança. E nenhum texto inventado aqui: "Consta" no
canvas e "Positiva" na tela de consultas seria o mesmo defeito que a fita de `certidoes()` existe
para não repetir.

| Onde | O que mostra |
|---|---|
| Card no quadro | **uma frase**, cortada em 2 linhas por CSS (`.inv-no-resumo`), com o texto inteiro no `title` |
| Ficha do card | grupo **"O que a consulta respondeu"**: a frase da origem, os pares rotulados e as primeiras linhas de cada relação |
| Ficha do grupo `Consultas` | a mesma frase em cada fonte da lista — é onde o alvo é lido inteiro, de uma vez |

**A frase é a `mensagem` da própria origem** ("Constam 4 título(s) protestado(s)", "17 matrículas em
59 cartórios consultados"). As fontes cadastrais não têm nenhuma (`cadastro_pf`,
`investigativa_cpf`, `cadastro`), e aí os dois primeiros itens preenchidos fazem o papel dela —
sem esse fallback o card mais rico do quadro seria justamente o que fica mudo.

⚠️ **Tetos, porque o resumo viaja no grafo derivado**, que sobe inteiro a cada abertura do quadro
(227 KB numa investigação de 97 nós). `MAX_ITENS_RESUMO` 8 · `MAX_LISTAS_RESUMO` 4 ·
`MAX_LINHAS_POR_LISTA` 3 · `MAX_CHARS_LINHA_RESUMO` 180, com `mb_strimwidth` (cortar por byte parte
o acento e devolve lixo ao JSON). `participacao_societaria` concatena ficha, capital, CNAE e
endereço numa linha só de ~400 caracteres — sem teto o payload do canvas viraria o extrato de
compras do cliente, que é exatamente o que o quadro não é.

Item **sem valor** não entra: o presenter publica placeholder para manter a ordem da ficha completa,
e no resumo ele viraria "Validade: —" ocupando a linha que o achado precisa. Em lista cortada a
contagem diz o tamanho real (`3 de 17`) — "3" sozinho seria uma afirmação errada sobre o achado.

O botão `Abrir o resultado completo` continua onde estava: isto responde o de relance, não substitui
a trilha.

## 24. O CPF sem nome descobre quem é, de dentro do quadro (2026-08-29)

A diligência aberta só com o documento — o caso de quem recebe uma intimação — nasce com a raiz
rotulada pelo próprio CPF. Duas consequências, as duas corrigidas aqui:

**(1) A ficha do card AFIRMAVA um nome que ninguém informou.** `linhasResumoDrawer` imprimia
`Nome da pessoa · 714.963.590-38` e, na linha seguinte, `CPF · 714.963.590-38`. O rótulo do nó cai
no `documentoFormatado` quando não há cadastro nem ficha (`GrafoService::noPessoa`), e a tabela
usava esse rótulo cru. Agora passa por `nomeDoNo()`, que devolve vazio quando o rótulo é o próprio
documento — o mesmo teste que o formulário de guardar já fazia em `precisaNome`, e que faltava
aqui. Sem nome, a linha simplesmente não existe: a ficha mostra o CPF e para.

**(2) O passo que resolve isso só existia na tela de ABERTURA.** O botão
`Não sei o nome — descobrir pelo CPF` (`/cpf3`, R$ 1,00) morava em `/app/investigacao`, e quem já
estava dentro do quadro tinha de sair, voltar à lista e reabrir para alcançá-lo. Ele passa a viver
nos dois lugares onde a pergunta aparece: na **ficha do card** (acima da tabela de identidade, cuja
primeira linha é justamente o nome) e no **painel da lupa**, imediatamente acima do campo
`Nome da pessoa` do formulário de guardar — que pede exatamente o dado que falta.

🔴 **Não é a mesma fonte do nó mascarado, e por isso não é o mesmo botão.** `busca_cpf_por_nome`
(`/nome`) parte do NOME e devolve o CPF: é o caminho do sócio que a Receita publica com seis
dígitos. Aqui o CPF é inteiro e conhecido, e o que falta é o nome — `/cpf3`. Gate e preço são
independentes (`telegram.skynet.comandos.{cpf,nome}`, `telegram.skynet.precos.{cpf,nome}`) e viajam
separados no payload do grafo (`descoberta_cpf` ao lado de `busca_cpf`): deduzir um do outro
escreveria no botão um número que não é o que sai do saldo.

| | Endpoint | Parte de | Devolve |
|---|---|---|---|
| nó mascarado | `POST /app/investigacao/{id}/buscar-cpf` | nome + máscara | candidatos com CPF |
| alvo sem nome | `POST /app/investigacao/{id}/descobrir-nome` | nó com CPF inteiro | nome, nascimento, filiação |

**O navegador só aponta o nó.** O CPF é rederivado do grafo pelo `no_id` (mesma trava do
`buscar-cpf`) — sem isso a rota seria uma busca paga por documento arbitrário. O servidor recusa
nó que já tem nome (`422`, sem chamar a origem): não há o que comprar. A finalidade LGPD é a **da
investigação**, declarada uma vez; no painel de guardar o botão reaproveita o campo do próprio
formulário, para não desenhar dois campos para a mesma declaração.

**Descobrir não cadastra ninguém.** A resposta preenche o campo, renomeia o card e — só quando o
título ainda era o documento — troca o nome da investigação, que assim deixa de se chamar pelo CPF
na lista. Guardar em Clientes continua sendo o clique explícito do formulário ao lado. O efeito
durável do dado é o perfil PF (`priv_cpf_cadastro`), que faz a segunda tentativa não cobrar de novo.

Testes: `tests/Feature/Investigacao/DescobrirIdentidadeCpfTest.php` (4 casos novos: descoberta na
raiz com troca de título, recusa sem finalidade, recusa de nó fora do quadro, recusa de nó que já
tem nome — os três últimos sem tocar no saldo).

## 25. A ficha do documento se edita no drawer, e nome solto não é identidade (2026-09-25)

**Editar a ficha pelo canvas.** O drawer **Informações** ganhou o grupo *Ficha no seu cadastro*
(`ficha_editavel` no payload do `DossieDoNo`), num espaço reservado **acima de "Relações no
quadro"** — é o próprio nó; as relações são o entorno. Recolhido por padrão; o atalho **Editar ficha
do cadastro** no menu das reticências do card abre o drawer com o grupo aberto e foco no primeiro
campo (nó sem ficha mostra "guarde o nó antes"). Campos: nome/razão, fantasia (PJ), telefone,
e-mail (só cliente), endereço completo e, para PF, nascimento, mãe e UF de nascimento. Salva por
`POST /app/investigacao/{id}/ficha` (`EditarFichaDoNo`), que grava **só as chaves recebidas** — o
formulário manda só o que mudou. 🔴 Não reusa `PUT /app/cliente|participante/{id}`: aqueles
substituem a ficha inteira e o campo ausente vira `null` (no cliente, QSA, CNAEs, capital, regime).
A edição vale para toda ficha da conta com o documento; identidade PF vai para o perfil do CPF.
Documento sem ficha devolve 422 — guardar o nó continua sendo o clique próprio (§8). Depois de
salvar, a rede é recarregada (o card lê o nome da ficha) e o drawer relê o dossiê.

**Nome oficial e nome completado.** A consulta da Receita passa a sobrescrever o nome da ficha
(regra em `docs/plataforma/camada-consultas/enriquecimento-ficha-cadastral.md`). Bot `/cpf3` e
investigativa não trocam nome, mas **completam** nome abreviado do mesmo titular
(`NomeOficialNaFicha::completar`).

**Bug do nome solto (Gabriel).** "Gabriel" digitado num formulário ficava em
`priv_cpf_cadastro.nome` e a descoberta por CPF o devolvia como "identidade já conhecida", sem
chamar o bot — e o quadro recusava "descobrir nome" porque o nó "já tinha nome".
`PrivCpfDataService::nomeConfiavel()` é a regra única: nome oficial, ou nome guardado com nome e
sobrenome. Vale para a descoberta na abertura, o prefill da consulta nova e o `descobrir-nome` do
quadro (que também troca o título da investigação quando ele era o nome abreviado).

## Log de progresso

- 02/01/2027. Crédito e Renda ganhou tela e gavetas próprias. `leitura.credito` passou a trazer `zona`, `scores`, `bases`, `itens` e `protestos`, e a lista de processos aceita o recorte `contra`.
- 01/01/2027. Confirmar uma consulta de várias famílias abre direto a cena animada, com as fontes do pedido na fila, sem passar pela lista com giros. A fonte que falhou e ainda vai ser repetida fica **Na Fila** ou **Consultando** até a última tentativa. Antes aparecia **Sem Resposta** com a pílula ainda em andamento (lote 1711, SIGEF).
- 31/12/2026. A Identidade mostra os dados digitados mesmo sem consulta. O painel preserva cada valor e sua origem, com o selo **Diverge** quando há diferença além de acentos, caixa e pontuação.

- 2026-12-31. A leitura da ficha chegou às outras telas: o Resultado mostra o lado da pessoa em cada processo, se está ativo, a emissão da certidão e o botão PDF; Alertas renova a certidão pela gaveta de consulta; Processos diz Parte Autora ou Parte Ré; e o PDF da ficha ganhou Como a Dívida Cresceu e O Que Isso Muda.
- 2026-12-30. Início no celular: só a busca e os doze atalhos, todos à vista. Saíram o Ver Mais e O Que Mudou; retomar um caso fica no Voltar a, na faixa. O botão Investigar tem 4 px de folga em toda a volta, e o canto dele acompanha o do campo.
- 2026-12-30. Perfil **Estúdio** (`users.perfil = 'estudio'`, `User::PERFIL_ESTUDIO`): abre o Estúdio e o Estúdio de Processos sem ser admin, entra nele no login e as telas antigas levam a ele (`SoEstudio`, lista fechada; `?estudio=1`, fetch e sub-rotas passam). O portão do Estúdio é `User::podeAcessarEstudio()` (admin ou este perfil). O que é só de admin dentro do Estúdio continua fechado para o perfil. Primeira conta: a de testes do Felipe (764).
- 2026-12-30. Integridade mostra cada registro (CEIS, CNEP, CEPIM, leniência, improbidade, TCU e as demais listas) na Ficha, na gaveta, na página e na folha da fonte, com vigência e fundamentação legal; as certidões consolidadas do TCU e da CGU mostram cada base. Peças: `SancaoEstudio` e `sancaoEstudio`. As linhas da gaveta saíam vazias porque o bloco salvo não traz as colunas da fonte. O detalhe de dívida, que o `EstudioController::ficha` filtrava, passa a chegar à Ficha. Teste: `tests/Browser/estudio-sancoes.mjs`.
- 2026-12-31. O bloco de preencher a ficha ficou baixo: título com preço, cota ou **Restrita** na mesma linha e o botão embaixo no celular, tudo lado a lado no computador. Saíram o ícone de brilho e as frases de apoio; o botão usa a lupa sobre a base. Liberado e restrito têm quase a mesma altura.
- 2026-12-30. Adicionar Alvo ganhou o bloco grande de preencher a ficha: **Preencher CPF e Nascimento** pelo nome e **Preencher Nome e Nascimento** pelo CPF, com um botão só e o preço ou a cota embaixo. Conta sem a busca vê o mesmo bloco antes do motivo, com **Pedir Acesso pelo WhatsApp** no lugar do botão. Com o bloco na tela, o botão do rodapé fica branco. Testes em `tests/Browser/estudio-adicionar-alvo.mjs`.
- 2026-12-30. Processos no Início nunca aparece como Restrita: categoria com a fonte do selo restrita mostra "Ver Opções" e abre as outras consultas. Teste em `tests/Browser/estudio-inicio.mjs`.
- 2026-12-30. O pedido do Catálogo termina no Estúdio: saíram a tela Completar Dados e os links para `/app/consultas`. Consulta que não aceita uma das fichas avisa quem fica de fora e o valor conta só o que vale; exclusão vinda do servidor aparece como "Fora do pedido, sem cobrança", e consulta sem nenhuma ficha possível para o pedido com o motivo. A Busca Nacional entra junto com as outras, e pedido que abre vários lotes segue no Histórico do Estúdio. Limite de 50 fichas por pedido, o mesmo de antes. Teste: `tests/Browser/estudio-catalogo-gaveta.mjs`.
- 2026-12-30. Ficha: contato partilhado mostra uma linha por pessoa ("Mesmo E-mail de ..."), cada uma com o link da própria ficha, alinhadas à esquerda; da quarta em diante, sob Ver Mais. Antes, "e mais 1" levava à ficha da primeira. Teste: `tests/Browser/estudio.mjs`.
- 2026-12-30. Planos do Estúdio sem a tela antiga: o plano atual no topo (uso, próxima cobrança, forma de pagamento), ofertas com as mesmas linhas (`MatrizPlanos::linhasEstudio`), Comparar Tudo e gaveta em etapas para assinar, trocar e cancelar (`estudio-planos.js`), sobre as rotas `/app/assinatura*` que já existiam. Cartão salvo cobra na hora; Pix, boleto e outro cartão abrem a fatura do Asaas. A regra de cobrança não mudou: na troca, os dias que faltam do plano anterior não são descontados, e a gaveta avisa. Os cards de Investigação passaram a mostrar localizações e crédito, no lugar dos textos do Gratuito. Teste: `tests/Browser/estudio-planos.mjs`.
- 29/12/2026 | A Ficha expõe os detalhes de Dívidas e Protestos e o PDF agrupa os registros por Credor ou Cartório. O comprovante de Crédito usa cinco colunas de leitura.
- 2026-12-28. Consultas: lista e painel do pedido voltam a encostar no topo e no fim da coluna. A margem de `.panel` da folha base (18 e 26 px) vazava para o catálogo desde 27/12, quando a base entrou no Shadow DOM. Teste: `tests/Browser/estudio-selecao.mjs`.
- 2026-12-28. Sem pulo no carregamento de Consultas e do Início de Processos em 390 px (título do serviço com 16 px e círculo de concluir do tamanho do botão), espera da carteira de Pessoas medida só com a lista real, e Planos com o título inteiro no celular, com Assinatura na barra fixa de baixo (`tests/Browser/estudio-esqueleto.mjs`).
- 2026-12-28. Pessoas e Ficha, lacunas do desenho: dívida com o total gravado pela fonte, Completar Ficha e vínculo no cartão, Ver Exemplo, fonte fora do ar só no bloco Fora do Ar, novidades em cache de um minuto e topo de 320 px sem a busca cobrindo o Voltar ([Pessoas](../../plataforma/design-system/README.md#pessoas)).
- 2026-12-27. [Padrão do Sistema](../../plataforma/design-system/README.md#padrão-do-sistema-no-estúdio) com controles compartilhados e acesso a Suporte pelo cabeçalho.

- 2026-12-25: Resultado da consulta abre na gaveta com endereço próprio: `#consulta/{id}` mostra a tela por pessoa sobre a tela de onde veio (entrada direta ou recarga monta o Início por baixo, e fechar volta para ela) e `#consulta/{id}/{fonte}` abre o detalhe da fonte. Pelo histórico, lote de uma pessoa e uma família abre a tela da família no endereço da fonte principal; lote em andamento segue na tela de processamento. "Ver o Resultado Completo" leva à tela por pessoa (`verConsulta`) e o link para `/app/consulta/lote/{id}` saiu da gaveta; "Abrir em Tela Cheia" usa `?antiga=1`. A mesma regra vale ao concluir ao vivo e na pílula; só o resumo do pacote visto na hora continua, com "Ver o Resultado Completo" no rodapé. Fonte sem tela de família (OFAC, Sintegra) leva à tela por pessoa, e o endereço aceita a fonte por UF (`cnd_estadual:MG`). Teste `tests/Browser/estudio-resultado-rota.mjs`.
- 2026-12-25. O cartão do histórico abre a primeira fonte também pelo cabeçalho e pelas margens. Os atalhos e as outras fontes continuam acessíveis separadamente.
- 2026-12-25: Dois bugs do Estúdio. Na gaveta do Escolher, a linha marcada sozinha (preço oculto) quebrava o nome a cada três letras: a regra `.pr[hidden] + .ck { grid-column: -2 }`, do leiaute antigo com a caixa no fim, mandava a caixa para a coluna do preço e o nome caía na de 22 px; saiu. No catálogo, com uma ficha escolhida, a consulta que nenhuma ficha aceita (só CPF para um CNPJ) não fica mais marcada: abre a troca de ficha e só entra se a nova ficha a aceitar (antes ficava marcada sozinha ao retirar a outra). Testes `incompativelNaoMarca` e `linhaMarcadaNaoEspreme` em `tests/Browser/estudio-selecao.mjs`.
- 2026-12-24: Prévia do catálogo, ajustes da revisão: com uma ficha de tipo que a fonte não aceita escolhida primeiro, a Prévia usa a primeira ficha que a fonte aceita (antes sumia); o teste de tela monta também as 85 variantes `pj`; nomes e telefones dos exemplos agora se veem fictícios (Marina Exemplo, Pedro Exemplo, DDD 00); `tituloEstudio` só escreve SE e ME em maiúsculas quando vieram assim, fecham o texto ou vêm depois da barra ("Confira se a Matrícula", não "Confira SE"); exemplos para `ambiental_documento`, `mapa_propriedade` e `garantia_safra`, que entraram no catálogo sem um.
- 2026-12-24: Início sem as partículas na faixa (pedido do Felipe): título e barra centrados; a busca que acende os atalhos continua.
- 2026-12-24: Consulta pedida pelo catálogo do Estúdio abre a mesma tela de família da Prévia (certidões, dívidas, vínculos e as demais) quando todas as fontes do pedido são de uma família só; pedido misto ou de várias fichas segue no quadro genérico. `escolherPedido` passa `familia` ao `open` (teste `pedidoLevaFamilia` em `tests/Browser/estudio-selecao.mjs`).
- 2026-12-24: Prévia do catálogo revisada: CPF, CNPJ e número de processo dos exemplos com dígito verificador errado de propósito (o `EstudioExemplosTest` trava documento ou processo que possa existir e tribunal de outra fonte), CARF, CVM, MPSP e TSE com processos do próprio órgão, faixa "Exemplo Fictício" cinza e a tela da matrícula sem pedir a miniatura na Prévia (`dados.previa`).
- 2026-12-24: Prévia do catálogo do Estúdio abre a tela real de resultado da família com dados fictícios, na gaveta do próprio catálogo, sob a faixa "Prévia do Resultado, Exemplo Fictício"; fonte sem família mostra um cartão de texto. `public/js/estudio-exemplos.js` reescrito fonte a fonte (329 entradas: processos com CNJ válido e os campos que cada tribunal traz, certidões com o desfecho que mais ensina, dívidas, bens, vínculos, crédito, contatos, matrícula, rural e 95 cartões de texto). `EstudioExemplosTest` cobra exemplo para toda fonte do catálogo; `estudio-previa.mjs` monta os 329. Tela de Certidões deixa de escrever "0 Negativas e 1 Positiva".
- 2026-12-24: Telas de resultado do Estúdio em Capital Case com siglas em maiúsculas ("Nada Encontrado", "2 Negativas e 1 Positiva", "R$ 2.492,86 em Aberto", "Score 637 e Renda de Classe B2"); `tituloEstudio` ganhou RI, OFAC, CEAT, CETESB e outras siglas, TRF3/TRT2 inteiros e "E-mail". `conferirCaixa` (tests/Browser/estudio-componentes.mjs) reprova título, rótulo, selo ou botão fora da regra nos testes das famílias.
- 2026-12-24: Estúdio de Processos com esqueleto no Início (ao voltar de outra aba, por outro dia da semana e na entrada pelo menu do Estúdio, desenhada com as folhas de Processos na árvore isolada de `estudio-esqueleto-paineis.js`) e nas gavetas que esperam dado: Compromisso, Novo e Editar Compromisso, Documento do Processo, Ato de Origem e Cobertura do Tribunal. Pulo medido de 0 px em 1440 e 390, claro e escuro (`tests/Browser/estudio-esqueleto.mjs`).
- 2026-12-23: Dossiê do Caso no lugar do dossiê exportável antigo: tela `/app/investigacao/{id}/dossie` (botão do quadro e link no Resumo do Estúdio), leitura com IA desmarcada e revisada antes do PDF, ZIP com os originais e o manifesto SHA-256. Contrato em [pdf.md](../../plataforma/pdf.md#dossiê-do-caso).
- 2026-11-26: `/app/investigacao?preparo=<token>` abre com o CPF mascarado e o nome já no campo de abertura, quando a Clara manda a pessoa para cá (`App\Services\Assistente\CpfParcial`). O token é opaco, vale 30 min e só a mesma conta o lê; vencido ou de outra conta, a tela abre vazia como sempre. Com o nome, a prévia sai sozinha. Ver [assistente](../assistente-ia/README.md).
- 2026-11-20 — Drawer da investigação completa: “Role para ver mais” acima do card de total/botões (`data-mp-rodape`), card encostado na borda sem a lista vazar por baixo e hint duplicado removido; revisão 1280/390 px claro/escuro em página isolada.

- 2026-10-14 — Cotas investigativas no canvas e cota ordinária dos jurídicos: reserva antes da chamada, estorno em falha/resposta desconhecida ou sem nome, uso justo de 50/dia no Ilimitado; regressões com ponte simulada, sem chamadas externas. Regras comerciais em `docs/comercial/precos-planos/README.md`.

- 2026-10-11 — Resultado real de CPF e renda substitui o indicador genérico positivo/negativo na Identidade, no comparativo e no histórico; 26 testes/147 asserções e revisão 1440/390/320 px claro/escuro, sem chamadas externas.
- 2026-10-11 — UF de nascimento selecionável no resumo, manual ou escolhida dos endereços, com salvamento explícito, origem/data e escolha preservada na conta; 26 testes/143 asserções e revisão 1440/390/320 px claro/escuro, sem chamadas externas ou novas tabelas.
- 2026-10-11 — Resumo e Identidade identificam a UF como deduzida do endereço da fonte, apenas pista para buscar bens, sem confirmação de nascimento; textos conferidos em desktop/celular claro/escuro, sem chamada externa.
- 2026-10-11 — UFs dos endereços arquivados destacadas como pistas patrimoniais; UF de nascimento manual e UF do endereço do cadastro visíveis separadamente. 23 testes/110 asserções de ficha e edição, revisão 1440/390/320 px claro/escuro, sem consulta externa ou alteração dos snapshots.

- 2026-10-11 — Nome do fornecedor retirado dos rótulos e da origem da ficha PF; interface exibe somente “Fonte privada”, com revisão desktop/celular claro/escuro e sem consulta externa.

- 2026-10-11 — Identidade exibe Receita e base privada; comparativo lado a lado conserva CPFs consultados/retornados, situação, datas e evidências sem alerta longo. Status ocupa linha própria no mapa, sem cobrir o nome, e positivos/negativos são explícitos por fonte. 14 testes/65 asserções e revisão 1440/390/320 px claro/escuro, sem consultas externas.

- 2026-10-11 — Ficha PF reorganizada em resumo e cinco grupos, com divergência Receita/Skynet da investigação 81, renda estimada, relações e histórico/comprovantes independentes; 9 testes/44 asserções e visual 1440/390/320 px claro/escuro aprovados, sem consulta externa ou cobrança; 17 falhas gerais reproduzidas no baseline.

- 2026-10-11 — Cards de PF mostram situação do CPF e renda presumida; detalhes preservam origem/limites e dados complementares, sem nova consulta. Cinco testes/20 asserções e revisão visual desktop/celular claro/escuro aprovados; nove falhas gerais confirmadas na versão anterior.

- 2026-10-08 — Empresas localizadas no PDF investigativo usam ficha canônica compartilhada, com fatos, vínculo, confiança, procedência e QSA armazenados; render da ficha confirmado, sem consultas novas ou mudança no canvas.

- **2026-10-08** — Drawer ganhou como fixas as 4 de crédito da Sollos (score Boa Vista PF/PJ, cadastro Quod, estimativa de renda), sensíveis e com 1º depósito; lista reordenada por pergunta (quem é → sociedades → registro PJ → crédito e renda → patrimônio) e crédito fora da prévia de 4 passos (`na_previa`); 181 testes do canvas verdes (5 vermelhos pré-existentes). Validação visual pendente.

- **2026-10-06** — Exemplo público de e-mail substituído por cruzamento telefone/familiar/imóvel, com origens, identificação por CPF e limites por relação; build e 8 testes/88 asserções, revisão visual claro/escuro em cinco larguras.

- **2026-10-05** — Página pública de Investigação ganhou composição própria, mapa fictício com origem/limites e evidência selecionável, vídeo responsivo e narrativa de análise patrimonial; build, 11 testes/132 asserções e validação visual claro/escuro em cinco larguras.

- 2026-10-05 — Toolbar do canvas oferece conversas e criação opcional de tarefa para a investigação, respeitando módulo e janela do ator; [contrato](../colaboracao.md).

- 2026-10-04 — Vitrine pública `/solucoes/investigacao` apresenta vínculos societários, busca de bens e canvas relacional, com destinos específicos no fluxograma da home.

- **2026-09-30 (guardar o titular descoberto)** — O botão "Guardar no cadastro" do detalhe da consulta, que só existia na busca por nome, agora aparece no titular do telefone, no proprietário e no possuidor da placa, nos cadastros do e-mail e nos parentes. O alvo e quem já está no cadastro não viram botão. `DocumentosNomeados` passou a aceitar os donos da placa, e `ficha()` leva para as colunas da ficha o endereço e o telefone da linha (lidos do `resultado_dados`, nunca do POST, e só na criação), com `origem_ref.descoberta` = fonte + indício + `resultado_id`. Endereço antigo entra de propósito: serve para citar e procurar bem. Teste: `tests/Feature/Consultas/GuardarTitularDescobertoTest.php`.
- **2026-09-25 (sócio identificado sozinho + rastro mãe-sócia de volta)** — Investigação 4: a CND
  Federal de 04/09 rodou o cadastro num worker que ainda recortava o bloco da Análise Fiscal e
  gravou `qsa: []` para a DEVECCHI & CAMPOS; o grafo lia o snapshot mais novo e a Lenita (mãe E
  sócia) sumiu junto com o cruzamento. `cadastrosPorDocumento()` não deixa mais `[]` apagar QSA
  publicado antes, e `comFichasPublicas()` trata QSA vazio como lacuna. Novo
  `promoverPeloQuadro()` identifica o sócio mascarado sem perguntar quando o CPF já está no quadro
  e a evidência fecha; fusões exibem o nome mais completo. Testes em `MesmaPessoaTest`,
  `CanvasInvestigacaoTest` (fixture da Lucia ganhou apelido "Beth" para seguir cobrindo a pergunta)
  e `NomeCompativelTest`.

- **2026-09-25 (abrir por telefone, placa ou e-mail de verdade)** — §1.3. O backend de semente
  existia e nunca foi usado porque o navegador mandava o campo errado para a rota errada. Tela
  ligada (modal + canvas + "Abrir canvas"), faixa **Comece por** com as 6 portas e preço, placa em
  nome de empresa pede confirmação, e o identificador de partida continua desenhado depois da
  promoção. Doc corrigido: o gate está aberto a todos pelo `.env`, não só admin. Na mesma data, as
  portas Nome/Telefone/Placa/E-mail passaram a abrir o modal com entrada própria (conferido em
  jsdom com o HTML renderizado e o JS real: porta → formato → finalidade → POSTs → candidatos).
  Também na mesma data: o `<style>` da LISTA (`index.blade.php`) saiu do fim do arquivo para antes
  da marcação — o mesmo "HTML solto que pisca" no F5 já corrigido no canvas. E celular: modal com
  altura máxima e corpo rolável (topo e botões presos; antes passava da tela e cortava os botões),
  resultado/erro rolam para a vista, portas viram faixa lateral ≤ 620px. Conferido em Chrome a
  360 e 390 px (sem rolagem lateral; modal de 16 a 724 px numa tela de 740).
  Depois, redesenho do modal de abertura (CSS no FIM do `<style>` da lista, bloco "revisão de
  2026-09-25"): ícone do cabeçalho por tipo; na porta Placa o campo vira placa Mercosul, no Telefone
  ganha `+55`; linha de status neutra/verde/âmbar; resumo "Traz / Atenção" (`RESUMO_SEMENTE`) no
  lugar do card-botão e do parágrafo; finalidade com contador; preço no rodapé ao lado da ação
  (botão só com o verbo: "Descobrir o dono", "Buscar o CPF"); candidatos com selo PF/PJ, etiquetas
  de papel e "Empresa", ficha do veículo com mini-placa; estado `.is-escolhendo` esconde resumo,
  finalidade e botão de busca depois do resultado pago. Vindo do campo principal, o dado aparece uma
  vez só. Conferido em Chrome: desktop, 390 px e tema escuro.

- **2026-09-25 (barra do caso dentro do quadro)** — o card "Caso em investigação" acima do canvas
  virou faixa translúcida (`backdrop-filter`) no topo do próprio `.inv-canvas`: voltar · nome
  editável · documento/status, com a busca na mesma linha. A rede ganha ~74px de altura; toolbar,
  barra de bloco e removidos nascem abaixo via `--inv-casebar-h`; pan/pinça ignoram a faixa e
  `ajustarATela()` centraliza na área abaixo dela. Continua visível em tela inteira. Kicker
  "Caso em investigação" virou `aria-label`. Teste: `CanvasInvestigacaoTest` (barra do caso).
  Mesmo dia: o `<style>` da view saiu do FIM do arquivo para ANTES da marcação — no F5 o navegador
  pintava faixa/toolbar/busca crus enquanto o resto da página chegava (o "HTML solto que pisca").
  E o init rodava 2× no F5 (script no `DOMContentLoaded` + `carregarJavaScriptInicial` do spa.js
  150 ms depois), abortando e redesenhando o quadro: `initInvestigacao` agora ignora a 2ª chamada
  sobre o mesmo conteúdo do `#app`.
- **2026-09-25 (ficha editável + nome solto)** — §25. Testes:
  `tests/Feature/Investigacao/EditarFichaPeloCanvasTest.php` (7),
  `tests/Feature/Investigacao/NomeIncompletoTest.php` (11). Canvas segue com 5 falhas antigas de
  HTML/gate alheias a esta entrega.
- **2026-09-04 (o CPF colado na porta virava telefone)** — `669.996.722-08` tem os mesmos 11
  dígitos de `(66) 99967-2208`, e a porta lia a pontuação do CPF como separador de telefone: a tela
  recusava o documento (“Informe um CPF completo…”) e, uma linha abaixo, oferecia **descobrir de
  quem é este telefone**. O servidor abria mesmo — `ComandoSkynet::telefone()` só contava dígitos,
  então bastava confirmar para gastar consulta do plano numa diligência de linha telefônica contra
  o CPF de alguém. A guarda passou a ser a PONTUAÇÃO: **ponto e barra são de documento**, nunca de
  telefone, nos dois lados (`detectarSemente()` em `public/js/investigacao.js` e
  `ComandoSkynet::telefone()`). Junto: a recusa de documento passou a falar do NÚMERO digitado
  (dígito verificador que não fecha, ou quantos dígitos chegaram) em vez de repetir o catálogo do
  que a tela aceita, e o convite “abrir só com o nome” virou faixa com ícone e botão de contorno —
  como `<p>` em `display:flex` ele dependia de `[hidden]{display:none}` explícito, e o link
  sublinhado no meio da frase não era alvo de dedo em celular nenhum.

- **2026-09-01:** o modal **Abrir sem documento** ganhou opções pessoa/empresa com seleção
  inequívoca, botões com hierarquia e área de erro em bloco, legível também no celular. Recusas
  ligadas ao dado informado (`nome`, `documento` ou semente) agora fecham o modal, exibem a mensagem
  junto da porta de abertura e devolvem foco/seleção ao campo; erro de finalidade permanece no
  modal, ao lado do campo que precisa ser corrigido.

- **2026-09-01:** preço apresentado de forma canônica em toda a Investigação — abertura, prévia,
  canvas, ações do drawer, confirmação e catálogo do nó recebem `preco` efetivo e `preco_cheio`.
  Quando o plano reduz o valor, a tabela aparece riscada ao lado do que o usuário paga; quando o
  efetivo chega a zero, o rótulo é sempre **Incluso**, nunca “Grátis” ou “R$ 0,00”.

- **2026-08-29 (o imóvel do ONR parou de se dizer urbano, e o usuário pode dizer o que ele é)** —
  A Pesquisa Prévia projetava `imovel_urbano` em toda linha, e o registro de imóveis **não separa
  zona**: matricula a fazenda e o apartamento na mesma serventia, e o contrato do PNB não devolve
  campo de zona nenhum. Eram 722 linhas em produção afirmando o que a origem calou. Novo tipo
  `imovel_matriculado`, backfill por `bens:reclassificar-imoveis`, e a classe do card virou
  `is-imovel-matricula`. A ZONA passou a existir como atributo, com duas origens e precedência
  explícita: a declaração de quem leu a matrícula vence o cruzamento com o INCRA, e a origem viaja
  colada ao valor. O controle é a mesma peça no dossiê `/app/bens` e no drawer do nó
  (`bens._classificacao` + `bem-classificacao.js`), gravando pelo mesmo endpoint. Zona e domínio são
  eixos separados de propósito — terreno de marinha na orla é urbano E da União. Detalhe em
  [`../busca-de-bens/estado-atual.md`](../busca-de-bens/estado-atual.md) §13.

- **2026-08-29 (a decisão comercial que travava a liberação)** — Expansão do sócio mascarado pelo
  dump da RFB fica **grátis para todos** (§10). Custo nosso é zero e o que ela entrega é a rede, não
  a ficha; a `participacao_societaria` continua vendendo o cadastro. Os tetos de 20 escolhas por
  quadro e a proibição de expansão automática seguem valendo.


- **2026-08-29** — **O alvo aberto só com o CPF deixou de dizer que o nome dele é o CPF, e ganhou o
  botão que descobre quem é.** A ficha do card imprimia `Nome da pessoa · 714.963.590-38` (rótulo do
  nó cru, que cai no documento formatado quando não há cadastro): passou por `nomeDoNo()` e a linha
  some quando não há nome. E a descoberta paga por CPF (`/cpf3`, R$ 1,00), que só existia na tela de
  abertura, entrou na ficha do card e no painel da lupa, acima do campo `Nome da pessoa`, pelo novo
  `POST /app/investigacao/{id}/descobrir-nome` — irmão inverso do `buscar-cpf` do nó mascarado, com
  gate e preço próprios. Detalhe na seção 24.

- **2026-08-29** — **O quadro parou de abrir devagar e em branco, e o parentesco passou a ter uma
  grafia só.** Três coisas independentes, medidas na investigação 20 (135 nós):
  **(1) o enriquecimento cadastral era SERIAL.** `comFichasPublicas` gasta até
  `rfb.enriquecimento_max` (8) idas à Minha Receita por montagem, uma depois da outra — 6,6 s de
  tela parada, medidos contra a origem real. Agora saem juntas
  (`MinhaReceitaProvider::consultarMuitos`, `Http::pool`, largura casada com o teto de 8): as mesmas
  8 fichas frias em **2,0 s**. O contrato por ficha não mudou — mesmo cache de 12 h, mesma
  classificação de status, falha de origem continua fora do cache. O orçamento agora é decrementado
  POR REFERÊNCIA pelo próprio lote, o que também matou o `Cache::has` por CNPJ que existia só para
  contar quantas faltavam. **(2) três N+1 contra o banco**, todos por instância nova a cada `app()`:
  `ComercialParametroService` (104 leituras de `comercial_parametros`, via `precoReferencia()` das
  fontes de cartório), `ConsumoMapasService::tetoAtingido` (28 `SUM(custo_reais)`, uma por nó de
  endereço) e `FonteSaudeService::estados` (105 leituras do cache `database`). Os três viraram
  `scoped` no `AppServiceProvider`, com memo — e o de saúde é estático, invalidado por
  `IntegracaoStatus` em toda escrita, senão o worker congelaria o breaker no estado em que subiu.
  Resultado: **335 → 159 queries** por montagem. **(3) enquanto isso o canvas era um retângulo
  pontilhado vazio**, com a palavra "carregando…" na barra de cima — tela parada sem forma lê como
  tela quebrada. Agora tem a silhueta da rede (`#inv-carregando`: raiz azul à esquerda, ramos à
  direita, linhas entre eles, faixa com spinner). Nasce visível no blade, porque entre a pintura do
  HTML e a primeira linha do JS cabe um quadro de tela; some no `finally` de `carregar()`, inclusive
  no ramo de erro, onde a mensagem precisa ficar à vista; e **não aparece na recarga pós-consulta**,
  que preserva a view — cobri-la esconderia o nó de onde a consulta partiu.
  **O parentesco:** o mapa `MAE → Mãe` vivia privado no `ResultadoDetalhePresenter`, então só o
  relatório saía bonito. No canvas o card mostrava `MAE` cru ao lado do `Mãe` que o próprio grafo
  escreve para a filiação, e o inventário (`obito_parentescos`) ainda trazia uma terceira grafia,
  `Irmão(A)`. Virou `App\Support\Parentesco`, fonte única de card, aresta, drawer, relatório e
  ficha investigativa; a chave dobra caixa, acento e os parênteses de gênero, então `IRMA(O)`,
  `IRMAO(A)` e `Irmão(A)` caem todos em `Irmã(o)`. Grau fora do mapa passa **INTACTO** — inventar
  acento em palavra desconhecida erra mais do que não mexer, e o caminho para deixar um grau bonito
  é entrar no mapa. Resultado já pago é normalizado também na LEITURA (`obito_parentescos` gravou
  `Irmão(A)` no jsonb; regravar consulta paga para corrigir grafia não é opção). Testes:
  `tests/Unit/Support/ParentescoTest.php`, `CardInvestigativaCpfTest`, `ObitoTest` e um caso novo em
  `CanvasInvestigacaoTest`.

- **2026-08-29** — **A data de nascimento parou de ser perguntada três vezes.** O card
  `Ficha da pessoa` pede o nascimento porque `receita-federal/cpf` o exige como param — sem ele a
  origem FATURA a tentativa (606/607) —, e o campo mora no próprio card justamente para pular a
  fase 2. O que estava errado era tudo em volta: **(1)** o `resultado_dados` de uma consulta paga
  nunca ensinava o perfil durável do CPF — `investigativa_cpf` devolve nascimento, filiação e título
  eleitoral, e os quatro campos morriam no jsonb, então a fonte seguinte pedia de novo o que o
  cliente tinha acabado de comprar; **(2)** a data digitada na ABERTURA era descartada em quatro dos
  cinco caminhos de `GuardarRaizComoCliente` (já é cliente, já é participante, sem nome, sem
  finalidade) e também na recusa 422 do próprio controller, que nem chega na action — e o nome é
  campo OPCIONAL na tela, então quem preenchia só o nascimento perdia o dado sempre; **(3)** a
  prévia não devolvia o nascimento conhecido, então o campo abria vazio, e o bloco de identificação
  sumia inteiro quando o NOME era conhecido — CPF com nome no acervo e data faltando nunca era
  perguntado ali. Agora: `FecharLoteService::lembrarIdentidadePf()` colhe pelo mapa
  `IDENTIDADE_PF_POR_FONTE`, ao lado do score e dos bens (derivado, try/catch próprio, fora da
  transação monetária); a colheita **só preenche buraco** — `lembrarIdentidade()` é "novo vence"
  porque nasceu servindo input do usuário, e deixar uma origem sem fé pública derrubar um `nome_mae`
  corrigido à mão devolveria o `608` FATURADO que a correção existia para evitar; `nome` fica fora,
  porque `nome_oficial` é da Receita e já vem do `ProcessarConsultaJob`. Só o campo da RAIZ do bloco
  entra: `obito_parentescos` traz `data_nascimento` de cada PARENTE dentro de `registros`, e
  confundir os dois gravaria a data da mãe no perfil do filho. 13 testes novos
  (`ColheitaIdentidadePfTest`, `NascimentoNaAberturaTest`).

- **2026-08-27** — **A consulta de óbito virou fixa no painel do nó, e o carimbo do quadro passou a
  ler as três fontes que respondem óbito.** `obito` (Direct Data, R$ 0,36, só CPF de entrada) estava
  no catálogo opcional: quem não a ligasse no modal seguia investigando as sociedades de um falecido
  sem nenhum sinal na tela — e óbito muda o ALVO do quadro inteiro (participação vira espólio,
  penhora corre contra o inventário). Agora ela entra em `EXPANSOES` junto das cadastrais, e
  `GrafoService::obitosPorDocumento()` lê `obito` → `obito_parentescos` → `cadastro_pf` nessa
  precedência (as Direct Data devolvem a DATA; a Receita, só o ano), com a origem citada no
  `meta.obito`. Campo nulo continua sendo "a fonte não respondeu", nunca "estava vivo". A irmã
  `obito_parentescos` NÃO é fixa: é sensível (parente é terceiro que não é parte) e continua
  ofertada pelo modal do catálogo. Ver §2.2. 3 testes novos no canvas.

- **2026-08-27** — **O card da consulta passou a dizer o que a consulta respondeu.** O quadro tinha
  o veredito e a data; o CONTEÚDO exigia abrir `/app/consulta/lote/{id}` em outra aba, um card por
  vez. Agora a frase da origem vai no card, a ficha ganha o grupo "O que a consulta respondeu"
  (frase + itens + primeiras linhas de cada relação) e a ficha do grupo `Consultas` repete a frase
  em cada fonte — que é onde o alvo é lido inteiro. Releitura do MESMO bloco do
  `ResultadoDetalhePresenter` que a derivação já lia: nenhuma query nova, nenhuma origem chamada,
  nenhuma cobrança. Tetos declarados porque o resumo viaja no grafo derivado. Ver §23.

- **2026-08-27** — 🔴 **CPF identificado já entra na carteira, e o INPI parou de dizer que o
  titular é "regular".** Dois defeitos de vocabulário, um em cada ponta. **(1)** Confirmar a
  identidade de um nó mascarado (pelo `/identificar`, tanto vindo da busca paga por nome quanto do
  campo "informe o CPF inteiro") ainda abria o formulário **"Guardar entidade relacionada"** — uma
  segunda decisão para a MESMA intenção: quem pagou a busca, conferiu o candidato e clicou em
  confirmar já disse que é ela, e o formulário só repetia o nome que a origem devolveu. O canvas
  passa a guardar sozinho, chamando o MESMO escritor de sempre
  (`POST /app/consulta/nova/alvo/resolver`, `origem: investigacao`) — o servidor continua sendo
  quem rederiva o destino pela posição do nó (raiz → Cliente; descoberto → **Participante
  investigado do Cliente raiz**), o papel e a finalidade da diligência. Nenhum escritor novo de
  `Participante` nasceu. Falta de Cliente raiz ou de finalidade continua sendo 422 legítimo e cai
  no formulário de antes, com o motivo escrito — a identidade confirmada NÃO é desfeita por causa
  do cadastro. **(2)** O INPI (`inpi_marcas_titular`) não estava em
  `ResultadoDetalhePresenter::SEM_VEREDITO`, então o `CertidaoBadge` lia `status: "Negativa"` como
  **"Regular" verde** e `status: "Positiva"` como **"Irregular" vermelho**: o titular era carimbado
  de irregular exatamente por ter as marcas que o cliente pagou para encontrar (o resultado 1298
  saía "Regular" por não ter nenhuma). Marca, parcela rural (`sigef_parcelas`,
  `sigef_detalhes_parcela`) e vínculo societário (`vinculos_societarios`) são **ativo e relação, não
  regularidade** — a pergunta que a fonte responde é *tem ou não tem*. As quatro entraram em
  `SEM_VEREDITO`, e o chip da fita passou a mostrar a CONTAGEM (`Nenhuma marca` / `3 marcas`, verde
  no achado e âmbar no zero, nunca vermelho) por `CONTAGEM_LISTA` + `chipContagemLista()` — um só
  método, porque os dois loops de `certidoes()` (`SIGLAS` e `SIGLAS_DADOS`) precisam do mesmo chip e
  foi justamente a ausência dele no loop das siglas que deixou o INPI carimbado.

- **2026-08-27** — 🔴 **A fusão de pessoa citada parou de inventar parentesco, e a ponte do Telegram
  parou de reenviar sozinha.** Revisão da entrega de 26/08 achou cinco defeitos que só aparecem
  depois que alguém clica. **(1)** `NomeCompativel` casa nomes IDÊNTICOS, e pai e filho homônimos
  (o normal no Brasil, sem `JUNIOR` nenhum) viravam par candidato: o card da pessoa oferecia
  fundi-la com o próprio pai, e a fusão deixava a aresta `pai_informado` saindo e chegando no mesmo
  nó. Agora citação pendurada na pessoa por linha de parentesco sai da lista antes da comparação de
  nome (`parentescoJaDesenhado()`), e `reapontarArestas()` descarta laço. **(2)** A declaração de
  citação gravava `mascara(CPF escolhido)` — reconferência que batia sempre, por construção — e caía
  no mesmo balde do sócio mascarado: confirmar uma sócia fundia, sozinha e em silêncio, qualquer
  citação homônima em QUALQUER quadro. Passou a gravar o sentinela
  `IdentidadeDeclarada::CITADA`, que separa as duas populações por construção. **(3)** O `recusar`
  do endpoint `mesma-pessoa` era write-only: ninguém lia a linha, e a pergunta voltava a cada
  abertura enquanto a tela dizia "sugestão descartada". **(4)** Nome com dois CPFs confirmados
  fundia pelo maior id — escolha no escuro, o oposto da regra da própria sugestão; agora não funde.
  **(5)** `InvestigativaCpfFonte` virou `FonteNaoIdempotente`: sem o contrato, o `retry` do silêncio
  do bot entrava no auto-retry in-job E na fila de pendências, e a plataforma reenviava `/cpf3`
  sozinha — o padrão de spam que custa a CONTA do Telegram, não a mensagem. No mesmo passo,
  `EnviarPeloTelegramJob` passou a mandar para dead-letter a falha DURANTE o envio
  (`ConnectionException` escapava do `catch` e ganhava as 25 retentativas da fila) e `HTTP_*` saiu
  dos códigos retentáveis: ponte que quebrou pode ter quebrado depois de entregar ao MTProto.

  Mais três, do mesmo lote. **(6)** `RespostaSkynet::reconhecida()` separa "não achei" de "não
  respondi": o parser degrada tudo para `null` de propósito, então aviso de limite de plano, sessão
  recusada e formato mudado eram lidos como alvo sem ficha — cobrado, NÃO estornável e gravado no
  acervo como **nada consta** sobre quem a origem nunca consultou. O portão exige duas chaves do
  vocabulário do comando (o cabeçalho do bot vem em caixa-alta matemática Unicode e não serve de
  âncora); vale no `SkynetProvider` e no `BuscarCpfPorNome`. ⚠️ O "não encontrado" legítimo do
  `/cpf3` ainda não foi medido: até ser, ele cai como não faturado, e o risco fica conosco. O do
  `/nome` já passa, porque traz `RESULTADO`. **(7)** `BuscarCpfPorNome` grava o cache da resposta
  paga ANTES de confirmar a identidade: uma falha na escrita derivada deixava o usuário sem
  resultado, sem estorno (correto — o bot respondeu) e sem cache, e o clique seguinte, com a mesma
  chave de idempotência, cobrava de novo. **(8)** A revisão achou `RENDA PRESUMIDA: 12.345,67` sendo
  lido como **12.345** — doze mil impressos como doze reais, defeito que a fixture (`1954,70`) não
  exercita e que só apareceria na ficha de quem ganha mais. O campo acabou **saindo inteiro** em vez
  de ser corrigido: palpite sem método declarado, impresso com duas casas ao lado de dado cadastral
  conferido, é lido como fato — e rotular "presumida" não desfaz a precisão aparente. Some do
  parser, da fonte e da tela; se um dia entrar renda, entra de fonte que diga de onde tirou.

  E o rodapé. **(9)** O cache da busca é da CONTA e a identidade é gravada sob o ATOR — os dois
  escopos certos, o encontro deles enganando: o colaborador recebia "CPF confirmado" do cache e o nó
  continuava mascarado ao recarregar, porque a declaração não existe sob o id dele. Agora
  `confirmado` só volta para quem confirmou; a lista de candidatos continua lá, e confirmar não
  cobra. **(10)** `parDaLinha` fazia `ltrim` por BYTE numa lista com `•` (três bytes): espaço
  inquebrável e zero-width, que mensagem de Telegram carrega, sobravam colados na chave e o campo
  sumia em silêncio — e linha começando por `…` (`E2 80 A6`) tinha dois bytes arrancados. Uma
  varredura `/u` resolve os dois. **(11)** `ComandoSkynet::telefone` só tirava o `55` do país de 13
  dígitos; fixo tem **12**, e `+55 67 3333-4444` era recusado como "10 ou 11" tendo exatamente isso
  depois do prefixo — `TelefoneBr::canonico` já tratava, este era o único lugar que discordava.

  E os dois que estavam na prateleira, fechados no mesmo dia. **(12) A declaração de pessoa citada
  deixou de atravessar investigações.** A do sócio mascarado vale na conta inteira porque a máscara
  publicada viaja com ela e é reconferida do outro lado; aqui o que sustenta a resposta é o NOME, e
  nome não é chave — "esta mãe é aquele CPF", dita uma vez, fundia um homônimo do outro lado do
  acervo sem ninguém perguntar. `declaracoesCitadas()` passou a filtrar por `investigacao_id`; quem
  leva o id até lá é a propriedade `investigacaoAtual`, posta em `derivarInvestigacao()` (o caminho
  tem seis assinaturas que não têm o que fazer com uma investigação), e `derivarLocalMascarado()`,
  que roda fora de qualquer quadro, deixa em `null` e não lê declaração de citada nenhuma.
  **(13) O id da pessoa citada carrega a ORIGEM, não só o nome.** Chaveado só pelo nome, o pai de um
  alvo e o pai homônimo de outro viravam UM nó — e o quadro afirmava que os dois alvos são irmãos.
  ⚠️ **O preço é o oposto e é consciente:** a MESMA pessoa citada por dois alvos passa a ser dois
  cards, e o layout salvo daqueles nós reposiciona uma vez (o id mudou). Deixar de mostrar uma
  ligação é omissão; mostrar uma que não existe é afirmação falsa — e quando um dos dois ganha CPF,
  `sugerirPessoaJaNoQuadro()` reata o que puder, como pergunta.

  Fora do lote: `ComandoSkynet::Telefone->exigencia()` dizia "10 ou 11 no total" depois de o
  normalizador passar a aceitar o `+55` junto — a frase que o usuário lê ao ser recusado agora
  descreve o que a peneira realmente aceita.

- **2026-08-26** — 🔴 **A rede reta parou de riscar card, e o rótulo subiu para uma camada própria**
  (§17.7 e §17.8). O cliente devolveu a entrega do §17.6 com o diagnóstico certo — "*fica tudo uma
  bagunça com vários se sobrepondo, até quando tem poucos*" — apontando um quadro de **cinco
  filhos** em que a linha até o segundo diretor cruzava o card do primeiro. Duas causas, duas
  correções. **(1)** Das 108 linhas por trás de card, **100 pulavam coluna num nível repartido em
  subcolunas**: com a reta, a subcoluna 1 só é alcançável ATRAVESSANDO a subcoluna 0. A repartição
  virou **veto** (`travessiasDe` + `if (candidato.travessias > arranjo.travessias) return;`), e a
  ligação de mesma coluna com card no meio passou a contornar pela **espinha**
  (`pilhaObstruida`/`rotaDeEspinha`, faixas de 14 px). Resultado: **108 → 7**, e as 7 são grazes
  contra o deck do próprio dono. **(2)** A pílula ficava sob toda linha desenhada depois dela —
  **245 pares**, 112 riscos visíveis. O `#inv-edges` ganhou **duas camadas** (linhas embaixo,
  rótulos em cima); a pílula virou irmã da linha com a mesma classe e o mesmo `data-aresta`, então
  nenhum seletor do CSS mudou. 🔴 **O preço, explícito: o quadro fica ALTO** — o leque de 41
  administradores do Banco do Brasil foi de 2.680 × 1.766 (com 34 cruzamentos) para 760 × 8.411
  (com nenhum). Medido a um zoom em que o card se lê, porém, a área a percorrer subiu só **15 %** e
  a rolagem passou de dois eixos em 6 dos 9 quadros para **um eixo em 7 dos 9** — o quadro ficou
  mais estreito que a tela. Para o leque de 43 nenhum arranjo cabe: escapatória por altura foi
  testada e reprovada (devolve 20 a 85 cruzamentos e não faz caber), e a **pasta hoje NÃO cobre
  administração** por decisão escrita (§22.2) — estendê-la é decisão de produto em aberto. Junto,
  o piso do zoom caiu de 0,25 para **0,10** nos dois lados (§17.9): com a tira alta o "enquadrar"
  batia no piso e devolvia recorte em vez do quadro inteiro. `LAYOUT_VERSION` não muda. 225 testes
  do diretório verdes.

- **2026-08-26** — **Abrir pelo nome passou a buscar o documento no mesmo clique** (§8.2). O modal
  criava a diligência e largava o usuário no canvas diante de um painel pedindo que ele mandasse
  fazer a busca que acabara de pedir — nome digitado, tipo escolhido, finalidade declarada, e ainda
  um clique em outra tela. Hoje confirmar encadeia `POST /app/investigacao` →
  `POST /{id}/alvo/buscar`, com o rótulo dizendo o preço (`Abrir e buscar o CPF · R$ 1,00`). E
  **resultado único é promovido pela própria busca**, nos dois caminhos: pergunta sem alternativa,
  feita depois de a busca já ter sido paga, não é conferência — é o quadro parado a um passo do fim.
  Homônimo continua sendo escolha do usuário, agora dentro do próprio modal, sem entrar no quadro
  para decidir. `promoverAlvo()` virou o caminho de escrita único das duas rotas. De quebra, o modal
  parou de anunciar o preço de `/cpf3` e passou a anunciar o de `/nome`, que é o que ele cobra.
  4 testes novos/reescritos em `AlvoPorNomeTest` (225 do diretório, verdes).

- **2026-08-26** — **O quadro sem documento deixou de dar 500** (§8.2). Abrir a diligência só pelo
  nome gravava `alvo_documento` nulo — estado que o modelo documenta como legítimo — mas
  `GrafoService::documentoFormatado()` exigia `string`: `/app/investigacao/13` respondeu **500** um
  segundo depois de a diligência nascer. O `/grafo` já sabia desenhar a raiz provisória; quem
  quebrava era o cabeçalho da página que a mostra. O formatador passou a aceitar `?string` e a
  devolver **string vazia** quando não há dígitos (antes, `Cnpj::formatar('')` devolveria um CNPJ de
  zeros), e a correção cobre de uma vez os 16 pontos de chamada. Dois defeitos vizinhos do mesmo
  estado saíram junto: a lista derivava o tipo de pessoa do COMPRIMENTO do documento e rotulava a
  pessoa sem CPF como **"Empresa"** (agora usa `Investigacao::alvoTipoPessoa()`), e a busca da porta
  de entrada montava um atalho morto (`data-inv-atalho=""`) que ainda ocupava a chave vazia e
  bloqueava clientes e participantes. Na tela: o cabeçalho do canvas diz *documento a descobrir* e a
  célula da lista mostra `—`. 2 testes novos em `AlvoPorNomeTest` (15 no arquivo).

- **2026-08-26** — **A rede virou RETA** (§17.6). A linha sai do meio de um lado do card e entra no
  meio do lado de frente do outro, como no Mr Watson; o tronco de leque, os cotovelos e a busca de
  caminho pela malha de corredores foram removidos (o arquivo encolheu **395 linhas**, incluindo `rotaDeLeque`,
  `rotaPelaMalha`, `melhorRota`, `cruzamentosDaRota` e as constantes `RECUO_ROTA`/`PEDAGIO_CURVA`/
  `MARGEM_ROTA`). Sobreviveram a espinha do deck de consultas (pilha, não rede) e o `caminhoDaRota`.
  A pílula do vínculo passou a medir o recuo até sair do CARD, não do ponto de saída — sem isso ela
  deitava sobre o card que nomeia em 85 dos 198 rótulos. Medido nos nove quadros reais: linhas retas
  **22 → 209** de 239, dobras **1.068 → 60**, pílula sobre linha de outra aresta **−61 %**, sobre
  outra pílula **−91 %**, sobre card **−50 %**. 🔴 O preço, explícito: **linha por trás de card vai
  de 9 para 87** — todas cruzando card de coluna INTERMEDIÁRIA (34 das 43 no quadro 7, onde 41
  administradores abrem em 4 subcolunas). O conserto disso é no layout, não no traçado.
  `LAYOUT_VERSION` não muda.

- **2026-08-26** — **O rótulo do vínculo encostou no card** (§17.5). A pílula ficava no trecho mais
  longo da rota, que num leque é o TRONCO que várias linhas dividem: a descrição pousava no meio do
  feixe e não se sabia de qual ligação era — no quadro 7 os "Diretor" se amontoavam todos junto do
  Banco do Brasil, longe da pessoa que qualificam. Agora ela encosta no card pelo pedaço terminal, o
  único que a linha não divide com ninguém, do lado de menos companhia (o grau que o tronco já
  calcula), em FILA quando o extremo é compartilhado, e basta o CENTRO caber no pedaço. Medido nos
  nove quadros reais sobre 198 pílulas: a mais de 320 px dos dois cards **−92 %**, sobre outra pílula
  **−73 %**, sobre linha de outra aresta **−59 %**, sobre card **−47 %**.

- **2026-08-26** — **A coluna passou a olhar para os filhos** (§17.4). A colocação por famílias só
  centra nos PAIS, então quem tem muitos filhos nunca descobria onde eles couberam e o vão aberto por
  uma família que se afastou ficava aberto — as diagonais longas e o branco entre colunas dos quadros
  11 e 12. Um passo de refino resolve cada coluna inteira de uma vez (mediana dos vizinhos de um lado
  só + blocos adjacentes, preservando a ordem vertical), e a PRIMEIRA passada olha para os filhos.
  Medido nos nove quadros reais: comprimento médio da aresta **−10 %**, maior aresta **−13 %**,
  cruzamentos **−31 %**, linha sobre card **−15 %**, área **−7 %**, zero sobreposição. No Sollosit a
  aresta mais longa caiu de 1.999 px para 1.120 px. Pesar o custo pela área e recompor ilha em
  camadas foram tentados e **revertidos com medição**. `LAYOUT_VERSION` não muda — a anatomia é a
  mesma; o arranjo novo vem pelo botão **Reorganizar**.

- **2026-08-26** — **A diligência passou a poder começar sem documento nenhum** (§8.2). A porta de
  entrada exigia CPF, CNPJ ou máscara, e a busca-viva só varre o acervo da própria conta: quem
  chegava com o nome e nenhum cadastro lia "nada casa com FULANO" e era mandado colar um documento
  que não tinha. `alvo_documento` virou nullable e `alvo_tipo` ganhou `nome` (pessoa) e
  `razao_social` (empresa); o quadro nasce com uma raiz provisória `so_nome` que não consulta, não
  cobra e não cadastra. Descobrir o documento é `POST /{id}/alvo/buscar`: pessoa pelo bot (R$ 1,00,
  reusando `BuscarCpfPorNome` com máscara agora nullable — e, nesta primeira versão, **sem
  confirmação automática**; ⚠️ superado no mesmo dia pela entrada acima, que promove o candidato
  único) e empresa pelo dump local (R$ 0,00, via
  `ident_socio = 1`, onde `nome_socio` é a razão social e `doc_socio` o CNPJ inteiro). `POST
  /{id}/alvo/definir` promove a investigação e guarda o Cliente pelo mesmo escritor do §8.1 — num
  sentido só. ⚠️ A busca de empresa varre 28 M linhas em ~2,9 s (medido em prod) e cobre apenas
  empresa que é sócia de outra; o aviso viaja na resposta para "nada consta" não virar "não existe".
  A porta ficou em **uma linha** com a escolha no modal (§8.2.0): inline, o bloco crescia a cada
  tecla e empurrava prévia e lista — o mesmo defeito do esqueleto e do menu do usuário.

- **2026-08-26** — **As folhas repetidas viram pasta, e o endereço da Fonte Investigativa ganhou
  foto** (§22 e §18.9, layout v13). Com o `/cpf3` no ar, um CPF trazia dezenas de telefones,
  e-mails e endereços; somados às 18 matrículas do ONR, o quadro 4 tinha ~40 folhas num nível só e
  cabia na tela a 32 %. Agora, a partir de 4 folhas da mesma família num mesmo dono, elas nascem
  dentro de um card colapsado que já mostra as três primeiras — e **valor com dois donos nunca
  entra na pasta**, porque a coincidência é o achado que justifica o canvas. Quadro 4: 20 nós e
  44 %; quadro 9: 24 nós e 44 %. No mesmo passo, o endereço da ficha investigativa passou a ser
  desmontado em partes (`EnderecoTexto`), o que lhe dá satélite e fachada como o da RFB já tinha, e
  faz os dois — que descrevem a MESMA casa em formatos diferentes — virarem um nó só. Os filtros de
  vínculo pararam de jogar contato investigativo em "Outros", ganharam **Parentesco** e passaram a
  contar itens em vez de linhas.

- **2026-08-26** — **O alvo passou a virar Cliente na abertura** (§8.1). Antes, `criar()` só
  ligava cliente pré-existente: investigar documento novo abria um quadro cujo alvo não existia em
  lugar nenhum da conta — e sem a raiz guardada o `resolverAlvo` recusa salvar qualquer
  relacionado, então o caso inteiro ficava preso atrás de um passo invisível dentro do canvas.
  Agora a abertura guarda, pela ação única `GuardarRaizComoCliente`. CPF pede nome + finalidade
  LGPD (e nascimento, opcional, que é o campo que `cadastro_pf` e a CND Federal exigem depois);
  CNPJ não pede nada e se enche pela minhareceita via `AtualizarFichaCadastralService`. Só o CPF
  barra a abertura, e só a investigação NOVA — reabrir quadro antigo nunca passa a exigir o que a
  regra nova pede. Cadastro impossível devolve `cliente_motivo` e o quadro abre assim mesmo.
  Entrou também `POST /app/investigacao/identidade` (§8.1.1): descobre nome e nascimento pelo
  `/cpf3` **antes** de o alvo existir — a única rota paga do grupo, com estorno, idempotência e
  atalho grátis pelo perfil PF já conhecido. A regra "nada nasce sozinho" do §8 passou a valer só
  para os RELACIONADOS: o que a motivava era o fan-out da rede, que a raiz não tem.

- **2026-08-26** — **A lupa deixou de ser beco para quem chega com máscara.** A prévia de
  `/app/investigacao` oferecia ao alvo mascarado UM passo só — o cruzamento local do dump, que por
  construção nunca identifica ninguém — e quem parava ali concluía que a máscara era o fim da
  linha. A descoberta paga do CPF existe desde a F7, mas só aparecia DENTRO do canvas, no drawer do
  nó (`blocoIdentificar`). Agora `passosDisponiveis()` devolve os dois caminhos, com a diferença
  escrita no preço: cruzar o dump (R$ 0,00, fica em indício) e **descobrir o CPF e a data de
  nascimento** (`/nome`, R$ 1,00, devolve o documento inteiro). O passo pago com o bot desligado
  aparece **indisponível**, nunca escondido — esconder a porta repetiria o beco por outro motivo.
  O gate (`telegram.ponte.ativa` + `telegram.skynet.comandos.nome`) e o preço viraram fonte única
  (`buscaCpfPorNomeLigada()` / `precoBuscaCpfPorNome()`), lidos também pelo payload do canvas: a
  tela que ANUNCIA o passo e a que EXECUTA divergindo é a promessa que não se cumpre depois do
  clique.

- **2026-08-26** — Sócio com CPF mascarado ganhou **Buscar CPF pelo nome** (R$ 1,00): `/nome`
  consulta o Skynet com finalidade LGPD, filtra os candidatos pelo nome canônico e pela máscara da
  Receita e permite confirmação quando sobra mais de um. CPF confirmado libera a **Fonte
  Investigativa** (R$ 1,00 fixo, sem desconto), que executa `/cpf3`, persiste a ficha em
  `consulta_resultados` e projeta endereços, telefones, e-mails, filiação e parentes no canvas.
  Possíveis vizinhos são descartados. Smokes reais: 24 candidatos para José de Matos da Silva e 13
  para Caio Caires, ambos em mensagem comum; a ponte também suporta `.txt` textual até 512 KiB.

- **2026-08-26** — **Leque virou tronco e desvio virou local** (§17.3, layout v12). A faixa
  patrimonial parou de pagar largura na rede relacional (quadro 4: 3.160 → 2.712 px, 35 % → 38 %);
  o desvio deixou de dar a volta no quadro e passa por uma malha de corredores com pedágio por
  curva; e o leque — nos DOIS sentidos, o que abre e o que converge — desce por um tronco no vão e
  entra no card pela esquerda, acabando com o emaranhado de diagonais. Rótulo de irmã deixou de
  empilhar. Altura lida em lote e busca cara suspensa no arraste: 3,8 ms por movimento.

- **2026-08-26** — **O realce de trilha passou a subir até a raiz.** O hover acendia só o anel de 1
  salto: sócio que chega à raiz PELA empresa via a empresa acender e a raiz continuar apagada — a
  procedência que o realce promete saía pela metade em qualquer nó a 2+ saltos. `caminhoAteRaiz`
  (BFS, arestas de relação varridas antes das de proveniência) entra somado ao anel de vizinhos,
  que fica de pé — CNPJ compartilhado segue acendendo os dois PFs de origem. Nó órfão, sem caminho
  até a raiz, mantém só o anel.

- **2026-08-26** — **A linha ganhou regra** (§17.2, layout v11). O deck de consultas deixou de ser
  pilha e virou colchete (espinha no meio do recuo, entrada pela esquerda do card); quem mira o eixo
  do pai passou a ser o card do MEIO da família, com a mediana ponderada resolvendo a disputa entre
  duas famílias no mesmo nível; e linha que cortava card agora desvia por corredor livre, com o card
  engordado em 22 px para não valer passar raspando. Das 7 linhas sobre card da investigação 8
  sobraram **0**, nas cinco investigações. Arrastar o dono leva o deck junto, e card de consulta
  nunca vira `fixado`.

- **2026-08-26** — **O dossiê do nó passou a cruzar o acervo** (§21). Certidão diz se vale hoje e
  abre o PDF; pedido em fila deixou de parecer ausência de certidão; o processo diz de que lado o
  alvo está, e as movimentações passaram a ser as últimas de CADA um. Bem, empresa e PF ganharam o
  que a fonte já tinha publicado. E entraram **sete correlações** — sócio que se repete, empresas no
  mesmo endereço, bem e processo em comum com outro alvo, cadastro seu no polo contrário, contato
  compartilhado e movimento societário perto da distribuição —, cada uma dizendo na tela o que
  **não** afirma. Zero chamada paga: é `select` no acervo. `DossieDoNo` novo; 6 testes novos.

- **2026-08-26** — **O "Reorganizar" foi refeito** (§17.1, layout v10). O grupo de consultas saiu da
  coluna à direita — onde ficava a 2.400 px do CNPJ que certificava — e virou **deck embaixo do
  dono**, com a altura reservada na coluna. E a repartição em subcolunas deixou de ser contagem de
  irmãos e passou a perseguir o FORMATO da tela: a busca abre subcoluna no nível mais alto enquanto
  isso baixar `max(altura, largura / 1,6)`, medindo pela colocação de verdade em vez de estimar. A
  investigação 8 saiu de 25 % para 47 % de zoom no "ajustar à tela"; a 5, de um fio de 5.000 px para
  2.205. `LINHA` 96 → 72.

- **2026-08-25** — **O sócio identificado no meio da caminhada voltou a ser caminhado** (§20). O nó
  que nasce mascarado nunca era enfileirado, e a identidade só era resolvida depois da caminhada
  inteira: o sócio promovido ficava consultável e mudo, com o patrimônio dele visível só em
  `/app/bens`. A identidade passou a ser resolvida ao fim de cada nível, devolvendo o documento
  promovido à fila. Um quadro real saiu de 6 nós para 29. 1 teste novo.

- **2026-08-25** — **O painel do nó lê o tipo de pessoa, e a oferta sabe o que já entregou** (§19).
  O card do BCB Valores a Receber e o da CND Federal pediam data de nascimento de um CNPJ:
  `requisitos_pf` era somado para todo alvo. Tirado o nascimento, o BCB de PJ precisava da data de
  abertura — fato público que a tela agora preenche sozinha (`parametros_automaticos`) em vez de
  virar campo ou beco. E o botão parou de dizer `Consultar` para fonte já entregue: virou
  `Consultar novamente`, com a data da última e o aviso de nova cobrança quando é paga. 4 testes
  novos.

- **2026-08-25** — **O grupo de consultas deixou de ser só um contador** (§14.1.3 a §14.1.7). Cinco
  entregas sobre a mesma tela: o veredito que MUDOU entre duas execuções ganhou marca própria
  (vermelha, e estado de espera não conta como veredito); o hub passou a dizer **quanto já foi
  gasto no alvo** — rateado por lote e declarado como rateio, porque não existe custo por fonte no
  banco; a idade da consulta virou "há 8 meses" com piso configurável e o aviso de que piso não é
  validade legal; cada linha ganhou **Reconsultar**, que só MARCA a fonte e leva ao painel onde o
  preço já existe; e o grupo passou a somar os bens únicos que aquelas consultas trouxeram. 8 testes
  novos (134 no total no canvas).

- **2026-08-25** — **Painel de gasto + revisão da prévia** (§18.7, §18.8). O consumo do Google Maps
  ganhou tela própria em `/app/admin/mapas` com teto mensal que FREIA a emissão de imagem (R$ 50), e
  tile na Visão Geral. A revisão do código da véspera achou quatro defeitos, o pior deles geral:
  `Cache::remember` não guarda `null`, então endereço que a origem não resolve era reconsultado para
  sempre — 3 chamadas medidas onde deveria haver 1. 20 testes novos.

- **2026-08-25** — **F12: o endereço virou imagem** (§18). O nó `Localização` era uma linha de
  texto; agora traz satélite do lote e fachada do Street View, com a rua arrastável sob clique.
  Custo R$ 0 (tier gratuito do Google, fora do `SaldoService`). Três decisões que não são detalhe:
  a data da captura viaja junto da URL porque foto sem carimbo se passa por "hoje" num dossiê; a
  fachada só sai em coordenada precisa, porque o centro do CEP fotografaria a casa errada; e o
  `heading` é calculado do panorama até o imóvel — sem ele a câmera olha para onde o carro seguia e
  um teste real devolveu o interior de um túnel da Paulista. São duas chaves do Google por
  imposição do provedor: o Geocoding recusa chave com restrição de referrer. 10 testes novos.

- **2026-08-25** — **Conserto do "Reorganizar"** (§17). O nó de consulta entrou no `arranjar()`
  como nó comum e passou a disputar coluna com a rede: 12 consultas de um alvo abriam faixas e
  empurravam a cadeia societária para a direita, e o documento de imóvel caía na faixa relacional
  enquanto o imóvel ficava na patrimonial — linha atravessando o quadro. Satélite saiu do esqueleto
  e ganhou posição relativa a quem o trouxe.

- **2026-08-25** — **F11.2 e F11.3** (§15, §16). O documento registral passou a responder pelo
  IMÓVEL: casando `_alvo_contexto.imovel_matricula` com o bem do quadro, a matrícula e o inteiro
  teor nascem pendurados nele e saem do grupo da pessoa — com a trava do cartório, porque número de
  matrícula se repete entre serventias. Documento pago e em fila virou estado próprio (âmbar,
  previsão no lugar da data, `Aguardando a origem · N` no hub fechado), lido do
  `acompanhamento` do presenter e do `status_consulta` bruto. E o card agora acende o que aquela
  consulta trouxe ao quadro, a partir de `bens_encontrados.consulta_lote_id` + `fonte` — não do
  diff do navegador, que morre no primeiro recarregamento.

- **2026-08-25** — **F11.1: a consulta já paga virou nó** (§14). Hub `Consultas · N fontes` por
  alvo, colapsado; abre e fecha em `POST /{id}/consultas/expandir`, com a intenção guardada em
  `expansoes_consultas` e carregada adiante pelo `salvar()`. Os cards vêm do
  `ResultadoDetalhePresenter` — as chaves cruas do jsonb misturam fonte com sub-bloco do pipeline
  cadastral (`qsa`, `cnaes`, `endereco`) e desenhariam consultas que ninguém pediu. Aresta de
  proveniência: cinza, tracejada, sem rótulo, com filtro próprio. Custo zero: releitura de
  `consulta_resultados`.

- **2026-08-25** — Fases 2 e 3 ganharam CSS. Mesma falta do acompanhamento, na tela que decide o
  débito: `.inv-fase-topo`, `.inv-fase-voltar`, `.inv-fase-passo`, `.inv-confirma`,
  `.inv-confirma-linha`, `.inv-param` e `.inv-campo-area` não existiam no `<style>` — a confirmação
  saía como "FonteFicha da pessoa / AlvoLucia Elizabete Devecchi / ValorR$ 0,40", rótulo colado no
  valor. Agora: cabeçalho de fase com voltar e pílula "Passo N de 3", cartão de confirmação com a
  MARCA da origem no topo (a mesma do cartão da fase 1), pares rótulo/valor em grade e o valor numa
  faixa própria em 18px navy — verde quando é "Sem custo". Fase 2 ficou com bloco por campo,
  textarea com altura mínima e erro pendurado no campo certo. Novo na confirmação: o **documento**
  do alvo aparece abaixo do nome (conferir nome sem número não pega homônimo). Auditoria de classe
  emitida × classe definida rodada no arquivo inteiro: sobraram só ids e `for=`. De quebra,
  `.inv-casebar-nome` usava `font: 700 16px/1.3 inherit` — atalho inválido (`inherit` não vale como
  família), descartado pelo browser: o nome do caso vinha no tamanho padrão do `<input>`.

- **2026-08-25** — Vocabulário visual de espera no drawer. A marcação de acompanhamento
  (`painelExecucao`, `blocoEspera`, os fantasmas) existia inteira em `investigacao.js` e **não tinha
  uma linha de CSS** no `<style>` do canvas: `.inv-progresso`, `.inv-progresso-trilho`,
  `.inv-progresso-barra`, `.inv-spinner` e toda a família `.inv-espera-*` caíam como texto corrido
  empilhado — a tela parada que o painel foi feito para evitar. Entrou o bloco de estilo: spinner de
  anel, trilho com barra em degradê, listras andando dentro dela (o percentual pode ficar parado
  minutos numa origem lenta; o movimento é o que separa "demorando" de "travou"), shimmer e
  cronômetro do `ProgressoAutomacao`, pílula de tempo, pontos de "etapa N de M" (pontos, não uma
  segunda régua), aviso de lentidão em âmbar, card de fila com contador grande, linha do tempo do
  pedido e selo de origem aberta/fechada. Três "carregando…" em texto viraram fantasmas com a
  silhueta do que vem (catálogo do nó, dossiê remoto, modal do catálogo), o que também matou o
  salto de altura na abertura do drawer. Novo: o percentual não anda para trás (snapshot de cache
  atrasado fazia a barra recuar) e a consulta ganha um último quadro — barra cheia e verde, relógio
  parado, spinner virando ✓ — no 1,5 s entre o lote fechar e a rede recarregar. Tudo morre em
  `prefers-reduced-motion`. Medido em bancada headless com o CSS real da blade, a 500 px e a 390 px.

- **2026-08-24** — Catálogo completo dentro do quadro (§13). "Ver catálogo" virou modal com as ~94
  fontes de `/app/consultas`, buscáveis e agrupadas; o que o usuário marca entra no painel do nó e
  fica guardado em `grafo.catalogo_fontes` para a investigação inteira (teto de 40). As fontes
  fixas aparecem marcadas, travadas e com pino. Fonte sensível passou a virar caminho para o painel
  em vez de botão que devolveria 422. Cada linha leva a marca oficial do órgão (65 logos, 16
  monogramas) e três marcas que já existiam entraram no mapa. 6 testes novos no canvas.

- **2026-08-24** — Seleção múltipla no quadro (§12). Shift+arrasto no fundo abre o retângulo;
  Shift+clique soma um card; `Ctrl/Cmd+A` marca o visível. `st.selecionados` (Set) virou a fonte da
  verdade e `st.selecionado` ficou como espelho do caso de UM — foi o que deixou os doze leitores
  antigos intactos e calou drawer, rastro e ações do card em modo múltiplo sem tocar neles. A barra
  de bloco faz só layout: alinhar, distribuir, fixar, ocultar, remover, limpar. **Sem consulta e sem
  guardar em lote**, pela trava do §5. `removerNo` foi partido em `retirarNoDoQuadro` +
  `finalizarRemocao`: N cards saem com um desfazer, um redesenho e uma gravação. `oculto` ganhou o
  primeiro escritor do cliente — o campo já ia e voltava no jsonb e o desfazer dele já era o olho da
  toolbar. Gesto medido em bancada headless com a blade e o JS reais: laço marca 3 de 5, arrastar um
  move os três pelo mesmo delta, um `Ctrl+Z` devolve o bloco, ocultar 3 leva o quadro de 5 para 2
  cards e acende o olho com "3". Suíte da Investigação: 100 testes / 863 asserções.

- **2026-08-24** — A lista virou porta de entrada: busca-viva por nome sobre clientes, investigados
  e quadros salvos (`/busca`), prévia da rede com miniatura em SVG e preço do próximo passo
  (`/previa`), e listagem contando acervo real em vez de nós de layout. Nenhum dos dois endpoints
  consulta origem externa ou cobra — `GrafoService::derivarLocal()` deriva com orçamento zero de
  chamada pública nova. Máscara sai da busca antes de tudo, para os seis dígitos não casarem com o
  miolo de outro CPF. O campo vazio folheia a carteira inteira (clientes + investigados, ordem
  alfabética, teto de 60 declarado com o total ao lado). Junto: os três controles da barra de
  filtro foram nivelados em 36px — o `<select>` exige `py-1.5 text-xs` para sair do contrato de
  40px de `.auth-ui select`. Suíte da Investigação: 98 testes / 841 asserções.

- **2026-08-24** — Data da rede em pt-BR e contato com o valor à vista. A RFB, o dump societário e
  a Minha Receita publicam ISO, e o canvas exibia isso cru: "desde 2022-03-16" na aresta, na ficha
  do sócio e no início de atividade da empresa; competência mensal saía "2026-07". `DataBr` ganhou
  `formatar()` — reconhecimento por FORMA, nunca `Carbon::parse` solto, porque o valor chega de
  campo de texto livre da origem e o que não tem forma de data volta como veio. Aplicado no funil:
  `GrafoService::aresta()` cobre as quatro origens de vínculo de uma vez, mais `meta` do nó e
  `FichaCadastralPublica::paraDossie`; o JS mantém rede de segurança (`comDataBr`) para valor ISO
  que venha de outro endpoint, casando só o campo inteiro. Junto: em nó de contato o `rotulo` é o
  TIPO e o dado mora no `sub` — a relação escrevia "Contato telefônico → Telefone" em vez do
  número (`identificaVizinho`).

- **2026-08-24** — O drawer virou UMA grade rótulo/valor. Eram três primitivas divergentes
  (`inv-resumo-item` em grid de 42%, `inv-linha` em flex `space-between`, `inv-resultado-item` em
  2 colunas de 8px) e o valor alinhado à DIREITA: endereço, natureza jurídica e texto de
  movimentação processual quebravam com a margem esquerda serrilhada. Agora rótulo em coluna fixa
  (`clamp(84px, 29%, 124px)`), valor à esquerda, `is-num` para documento/data/dinheiro, e uma 3ª
  informação opcional (`inv-dl-nota`) para o CONTEXTO do dado — desde quando, validade, origem.
  Em folha inferior o par empilha. Junto: a **ficha pública deixou de abrir bloco próprio** e passou
  a completar a tabela de identidade do topo (`[data-inv-identidade]` + `htmlResumoDrawer`), que
  repetia razão social, situação, natureza, porte, capital e início de atividade seis linhas abaixo
  das mesmas seis; `chaveRotulo` casa as grafias divergentes das duas origens ("Porte" × "Porte da
  empresa"). **Telefone, e-mail e endereço saíram de "Relações no quadro"** quando só este nó os
  publica — como aresta eles só informam algo se o mesmo ponto tocar outro nó, e aí a linha diz
  "compartilhado com N outros nós". O grupo do acervo virou **"No seu cadastro"**, para não se
  confundir com as arestas do grafo. Suíte da Investigação: 84 testes / 774 asserções.

- **2026-08-24** — O drawer de Informações foi refeito como dossiê lateral inspirado na anatomia
  do Sr. Watson: ocupa cerca de um terço do quadro sem alterar sua geometria, identifica PF/PJ no
  cabeçalho, apresenta dados básicos em linhas rótulo/valor e organiza o acervo em cartões altos
  sob **Informações avançadas**. Os módulos continuam derivados do acervo real e fechados por
  padrão; no mobile, a mesma peça permanece como folha inferior. Suíte da Investigação: 83 testes /
  762 asserções.

- **2026-08-24** — A view de detalhe passou a ser um espaço de trabalho fixo, sem rolagem da
  página: o canvas ocupa toda a altura disponível abaixo da topbar e a rede continua navegável por
  pan/zoom. A toolbar ganhou **Tela inteira**, com Fullscreen API, saída por `Esc`, fallback visual
  e cleanup ao navegar pelo SPA.

- **2026-08-24** — O drawer do CNPJ passou a oferecer SINTEGRA como enriquecimento direto da IE e
  JUCESP completa conforme a UF cadastral gratuita da RFB. Os dois cards continuam visíveis quando
  não se aplicam, porém sem controle clicável e com o motivo. O SINTEGRA exige UF brasileira válida
  e não se aplica a entidade domiciliada no exterior; nesses cards a linha de IE também é omitida.
  A marca oficial do portal SINTEGRA foi centralizada em `config/orgaos.php` para catálogo público,
  catálogo autenticado e canvas. Nenhuma chamada paga é usada para descobrir aplicabilidade.

- **2026-08-24** — A ficha curta de CNPJ deixou de usar porte como substituto da inscrição
  estadual: IE persistida aparece com UF/situação e sua ausência fica explícita como “Não
  disponível”, sem disparar SINTEGRA. A atividade principal agora omite o código CNAE e ganhou um
  badge próprio, mais legível no canvas e no PNG. Validado também contra a Investigação 5, cujos
  resultados cadastrais persistidos não possuem bloco SINTEGRA nem IE.

- **2026-08-24** — Corrigida a causa do e-mail ausente na Investigação 5: o CNPJ do Mercado Livre
  estava no quadro, mas a Minha Receita devolvia `email: null`. A pipeline local do dump RFB passou
  a projetar e-mail/telefones de `Estabelecimentos*.zip`; o grafo usa essa base oficial apenas para
  preencher lacunas. Regressão cobre `naoresponder@mercadolivre.com`.

- **2026-08-24** — O card de imóvel urbano passou a começar pela identidade registral: matrícula
  no título, cartório no subtítulo e força da evidência no chip. CNS, localização, protocolo e data
  da pesquisa formam a ficha curta; cartório indisponível e acervo incompleto têm precedência como
  alertas. O card do CNPJ passou a incluir a IE já cadastrada e, quando existe resultado SINTEGRA
  persistido, sua UF e situação — abrir o canvas não consulta nem cobra a fonte. A mesma anatomia
  entra no PNG; o layout subiu para v9 para recalcular as alturas.

- **2026-08-24** — Fechado o caminho real do e-mail no canvas: a redaction saiu do payload interno
  e ficou somente em `paraVisitante()`; resultados históricos com contato ausente são completados
  pela ficha pública cacheada v2, sob orçamento global de 8 chamadas por abertura; cadastro local
  é fallback declarado. Suíte direcionada: 116 testes / 795 asserções.

- **2026-08-24** — O card do CNPJ ganhou uma ficha curta de quatro linhas inspirada na hierarquia
  do Mr Watson: atividade, status cadastral em badge, capital social e porte/natureza. Os campos
  continuam vindo da ficha real; “categoria” e situação de inscrição estadual não são inferidas
  quando o acervo não as possui. A mesma ficha entra na exportação PNG; o layout subiu para v8
  para recalcular a altura dos cards.

- **2026-08-24** — O arranjo automático e o botão “Reorganizar a rede” ganharam corredores mais
  amplos: 480 px entre colunas e 96 px entre cards. O aumento preserva as famílias e abre espaço
  para os rótulos das relações sem alterar os dados ou a persistência das posições manuais.

- **2026-08-24** — A ficha cadastral deixou de ficar achatada no card do CNPJ: cada telefone,
  e-mail e localização persistidos virou nó correlacionável, com card compacto inspirado na
  referência do Mr Watson. Todas as relações ganharam badge central com ponto na cor da confiança,
  inclusive no PNG; o layout subiu para v7. Suíte: 73 testes / 644 asserções.

- **2026-08-24** — As três ações ONR do drawer ganharam badges de cobertura que abrem as mesmas
  listas pesquisáveis de `/app/consultas`: estado e emolumento na Pesquisa Prévia; municípios e
  abas distintas para visualização da matrícula e inteiro teor. Nos nós de imóvel, visualização e
  certidão também passaram a usar marca ONR, hierarquia de texto e CTA específicos iguais aos cards
  de fonte. Nenhuma cobertura ou regra de oferta foi duplicada.

- **2026-08-24** — Os CTAs das consultas no drawer passaram a compartilhar o mesmo fundo
  azul-marinho e alinhamento central horizontal/vertical, inclusive quando o texto quebra em duas
  linhas; preço, disponibilidade e fluxo de execução não mudaram.

- **2026-08-24** — A lupa deixou de filtrar apenas “Relação principal”: ficha/QSA, participação
  societária, patrimônio e documentos aplicáveis aparecem no mesmo drawer. “Outras fontes e
  consultas” saiu das reticências, e o retorno da última busca não substitui mais a lupa — depois
  de consultar, a mesma porta continua disponível. O catálogo completo segue linkado no rodapé.

- **2026-08-24** — A base relacional introduzida no layout v6 passou a preservar famílias em
  expansões societárias densas. No caso
  da Investigação 5, CNPJs exclusivos de Fernando, compartilhados por Fernando+João e exclusivos de
  João ocupam blocos distintos; a distribuição não intercala mais origens por round-robin. Hover
  destaca temporariamente o ramo direto e clique o mantém aceso; CNPJ compartilhado revela os dois
  PFs de origem. Cada
  família ganhou moldura e título próprios, e o card do CNPJ declara `Via <PF>` ou `Via <PF + PF>`;
  as molduras são rederivadas em toda abertura, mas arrastar manualmente as dissolve e impede que
  elas mintam sobre um arranjo customizado.
  Todas as relações usam curvas suaves entre os cards, preservando sem alteração o destaque aprovado
  por hover/clique.

- **2026-08-24** — O feedback da lupa societária passou a separar três fatos: ficha com QSA vazio,
  sócios já conectados e novos vínculos. No caso real da `MERCADOLIBRE, INC.`, a ficha brasileira
  existe, está ativa e já vem da Minha Receita; o que a origem não publicou foi o QSA da entidade
  domiciliada no exterior. Drawer, resultado do clique e descrição da fonte agora explicam em
  linguagem leiga que os proprietários no exterior não estão disponíveis nessa consulta e apontam
  “Em que empresas é sócio” para localizar as participações brasileiras. Quando um sócio publicado
  já está em outro ponto do canvas, o mesmo nó é reaproveitado e ganha uma aresta para cada empresa.

- **2026-08-24** — Corrigido o caso real da Investigação 5: expansão por máscara não rebaixa mais
  uma aresta já oficial do QSA (as quatro ligações diretas da Mercado Livre permanecem azuis);
  sócia PJ publicada pela RFB apenas com raiz de 8 dígitos ganha o CNPJ matriz calculado —
  `MERCADOLIBRE, INC.` virou `05.528.233/0001-85`, nunca “CPF”; e fichas cadastrais em cache não
  consomem mais o teto síncrono, fazendo `37.679.449/0001-38` exibir a razão social no card. Suíte:
  67 testes / 536 asserções; JSON real da investigação validado no container.

- **2026-08-24** — O reorganizador passou ao layout v5: empresas e imóveis irmãos conservam a
  profundidade real, mas ocupam faixas verticais distintas. No caso da Investigação 4, isso elimina
  a falsa leitura de uma cadeia `empresa → imóveis`; os 18 imóveis continuam balanceados em
  subcolunas e ligados diretamente à raiz.

- **2026-08-24** — O caso real da Investigação 5 (duas PFs ligadas a três empresas em comum)
  deixou de empilhar os CNPJs recém-descobertos. Expansão agora recompõe todas as faixas automáticas,
  mantém o nó consultado no mesmo ponto da tela e trata cards arrastados como obstáculos; **Organizar**
  limpa as exceções e reconstrói o quadro inteiro. Validado no Chromium: 19 nós, zero colisões.

- **2026-08-24** — Layout v4 passou a priorizar a cadeia de pessoas e empresas e levou imóveis para
  uma faixa patrimonial final. Relações de imóveis ganharam filtro próprio; cards e dossiê exibem
  CNS, cartório, data, protocolo e alertas já existentes no resultado ONR, sem promover o indício
  registral a propriedade confirmada.

- **2026-08-24** — Associações manuais ganharam um × no meio da linha no hover/foco, com tamanho
  constante mesmo no canvas afastado. A ação remove e salva imediatamente, continua reversível por
  `Ctrl/Cmd+Z` na sessão e nunca aparece em vínculos derivados de fontes.

- **2026-08-24** — Layout v3 passou a quebrar fan-outs numerosos em subcolunas de até seis cards;
  a Investigação 4 (18 imóveis) deixa de formar uma coluna vertical gigante sem esconder nós ou
  vínculos. Fontes de bens agora exibem o nome comercial no card e no dossiê, nunca a chave crua em
  camel/snake case; chaves internas e nós manuais foram preservados.

- **2026-08-24** — Corrigido o nome civil confirmado no modal de participação societária: ele já
  chegava à consulta e ao perfil PF, mas não atualizava a ficha nem o card. O canvas agora usa
  `POST /app/consulta/nova/perfil-pf` com sincronização explícita antes de executar; o grafo usa
  `Cliente::nomeExibicao()`, preservando `nome` como campo canônico de PF mesmo diante de
  `razao_social` legada. A ficha real da Lucia na Investigação 4 foi sincronizada com o valor já
  informado. Suítes Investigação + perfil PF: 84 testes / 540 asserções.

- **2026-08-24** — Remoção de fatos derivados virou decisão reversível do quadro: linguagem
  “Remover”, painel **Itens removidos** para restaurar nós/arestas após recarga e aviso quando uma
  nova consulta societária reencontra vínculo que continua fora do quadro. A origem permanece
  intacta; nomes e relações da lista são rederivados, nunca persistidos no layout. Suíte:
  62 testes / 473 asserções.

- **2026-08-24** — Revisão pós-integração: autosaves foram serializados para uma resposta antiga
  não restaurar exclusões, apagar nó/aresta inicia o salvamento imediatamente, nomes longos de
  imagem respeitam o teto do card e IDs manuais ficaram reservados a `lnk_…`. O arraste entre
  conectores passou em smoke Chromium com pan/zoom; o autosave passou com latência artificial e
  exclusão durante uma requisição em voo. Suíte: 61 testes / 445 asserções.

- **2026-08-23** — Guardar passou a distinguir posição: a raiz vira Cliente com origem da
  investigação e os relacionados viram Participantes investigados dela. A investigação ganhou
  `alvo_cliente_id`; razão social de CNPJ vem da Minha Receita com fallback manual. O card foi
  refeito com hierarquia, respiro e ação separada do texto.

- **2026-08-23** — O canvas passou a ligar manualmente qualquer par de elementos, ganhou imagens
  privadas como nós e trocou “ocultar” por exclusão persistente do quadro para nós e arestas, sem
  apagar fatos/fontes. A ligação agora é arrastada diretamente entre conectores dos cards, sem
  botão/modo na toolbar. Imagens entram também no PNG exportado; o minimapa foi removido. 55 testes
  / 399 asserções no recorte da Investigação.

- **2026-08-23** — A lupa deixou de executar automaticamente a ficha/QSA gratuita: ela abre a
  confirmação com descrição e preço, e somente o botão do card inicia a consulta. Corrigido também
  o cap promocional que bloqueava a conta admin Corporativo da Investigação 4 por ela ter assinatura
  ativa atribuída sem uma transação `purchase`; assinatura paga e admin não são trial gratuito. O
  pan do canvas deixou de capturar cliques da toolbar — “mostrar ocultos” volta a restaurar os cards.

- **2026-08-23** — Corrigido o drawer “Relação principal” que só concluía o carregamento para o
  nó-raiz já selecionado (caso real: Lúcia na Investigação 4). Lupa e menu contextual agora
  selecionam o nó antes da requisição assíncrona; respostas de outros cards deixam de ser
  descartadas com o placeholder “carregando o que dá para consultar…” preso na tela.

- **2026-08-23** — Reconstrução do acabamento de usabilidade inspirado nas referências do Mr
  Watson, sem copiar a interface e sem reparenting pós-carga: busca, toolbar vertical e filtros
  derivados das relações já nascem no canvas; os cards de 280 px têm anatomia por tipo, lupa +
  reticências no hover/foco e feedback local quando a expansão não acha vínculo novo. Dossiê e
  consultas dividem um drawer organizado por grupos. Layout ganhou `layout_version=2`, invalida
  coordenadas antigas incompatíveis e preserva a raiz legível no celular. O arranjo e o roteamento
  de arestas do commit concorrente `ef91aa71` foram preservados. 47 testes / 333 asserções.

- **2026-08-23** — Correção do caso real da Investigação 4 (`LENITA DE CAMPOS`): expansão de sócio
  mascarado passou a exigir revisão/aceite explícito da hipótese, e nó + ligação exibem `INDÍCIO`.
  Empresas derivadas ganharam ficha cadastral pública cacheada (razão social, situação, natureza,
  porte, capital, início, CNAE e endereço), sem criar participante, persistir fato no layout ou
  abrir caminho de cobrança. O modal foi compactado, passou a formatar a competência por extenso e
  ganhou atalho para o fluxo canônico de identificação quando o usuário possui o CPF completo.

- **2026-08-23** — Sócio mascarado encontrado dentro de uma investigação com raiz completa ganhou
  **Buscar → Empresas em que pode ser sócio**. É a única ação compatível com máscara + nome; fontes
  que exigem CPF completo permanecem ocultas. A seleção persiste apenas o id do nó e rederiva fatos
  do snapshot RFB em cada abertura, sempre como `INDICIO`, sem criar participante. 61 testes / 357
  asserções no recorte Investigação + RFB.

- **2026-08-23** — Os cards de fontes do drawer ganharam as mesmas marcas institucionais locais da
  vitrine de Consultas, com monograma quando não há ativo confiável. Participação societária passou
  a usar oficialmente a marca da Receita Federal nas duas telas; o CTA que pede dados adicionais
  ficou restrito à navegação e não tenta mais executar a primeira fonte antes de abrir o formulário.

- **2026-08-23** — O painel “Buscar” deixou de ser uma coluna flex de 320px e virou drawer
  sobreposto ao canvas; a rede mantém largura e geometria ao abrir. Em telas estreitas, a mesma
  peça vira folha inferior, preservando uma faixa visível do quadro.

- **2026-08-23** — Investigação passou a começar por CPF mascarado + nome completo. O snapshot RFB
  gera a raiz provisória e as empresas como `INDICIO`; confirmar a hipótese grava só a decisão do
  quadro, enquanto confirmar um CPF completo usa `identidades_declaradas`. Máscara nunca vira
  `Participante`, e nem a confirmação completa cadastra automaticamente. DDL idempotente aplicado
  nos bancos principal/teste (`alvo_tipo`, nomes do alvo e `alvo_confirmado_em`); 58 testes / 329
  asserções no recorte Investigação + RFB.

- **2026-08-23** — O pack “Buscar bens deste documento” (quatro bases por R$ 3,60 no estado
  observado) saiu do painel da Investigação. O fluxo patrimonial agora tem sete ações à la carte:
  cinco buscas — Pesquisa Nacional de Bens/ONR, SPU, SIGEF/INCRA, INPI e BCB — mais visualização da
  matrícula e certidão de inteiro teor do RI Digital/ONR. A prévia coleta UF; os dois documentos
  coletam matrícula/CNM, número e município do cartório e UF, sempre no formulário com cotação antes
  do protocolo. O nó de imóvel conhecido oferece visualização e inteiro teor com esses campos já
  preenchidos. O kit continua existindo no produto Busca de Bens; a decisão é específica do canvas.

- **2026-08-23** — Rótulos de custo do painel de expansão foram normalizados pelo preço efetivo:
  fonte paga mostra o valor e qualquer fonte a R$ 0 mostra “Sem custo” no badge e “Consultar sem
  custo” no CTA. A
  causa do zero (gratuita ou inclusa no plano) permanece interna à cotação e à cobrança.

- **2026-08-23** — F7 (2ª rodada): a identidade declarada saiu de `investigacoes.grafo` e virou a
  tabela `identidades_declaradas`, com escopo de **conta**. Excluir o quadro deixava de valer a
  identificação, e um segundo quadro da mesma sócia perguntava tudo de novo — o dado é sobre a
  pessoa, não sobre a diligência. `investigacao_id` fica como trilha (`nullOnDelete`). O modal de
  excluir investigação deixou de ser `confirm()` nativo: diz QUAL quadro, conta o que se perde
  (nós arranjados, anotações, nós à mão, identidades confirmadas) e nomeia o que **fica** —
  consultas pagas, bens, certidões e participantes guardados. 33 testes / 170 asserções.

- **2026-08-23** — F7: sócio mascarado cuja máscara bate com um CPF já conhecido passou a ser
  **sugerido** no nó (candidatos do próprio quadro primeiro, cadastro depois) e confirmado em 1
  clique; nome deixou de ser chave de identidade. `POST /identificar` ganhou `confirmar`/`recusar`/
  `desfazer` e passou a gravar a declaração em `grafo.identidades`, sempre reconferida contra a
  máscara na leitura — o autosave não a apaga mais. Fim do "cliquei em Conferir e nada aconteceu":
  o botão gravava nada e oferecia *guardar* a quem já estava na base. 31 testes / 160 asserções.

- **2026-08-23** — Preço das duas expansões do canvas fechado: `cadastro` (CNPJ → sócios) segue
  R$ 0 para todos, e `participacao_societaria` (CPF → empresas) ficou **inclusa no Corporativo**
  via capability `fontes_inclusas` — custo nosso é zero nas duas (minhareceita e dump local da
  RFB). Vitrine e canvas passaram a dizer "Incluso", com o preço de tabela riscado.

- **2026-08-23** — Cards de fonte do drawer passaram a reutilizar a marca institucional do catálogo:
  `cadastro` e `participacao_societaria` exibem Receita Federal, e `spu_dados_imoveis` usa a
  assinatura branca original do portal oficial Imóveis da União sobre seu fundo azul-escuro.

- **2026-08-23** — F6: guardar um documento do quadro deixou de abrir o modal de associação. O alvo
  nasce participante `investigado` da empresa própria, com `origem_tipo=INVESTIGACAO` e a
  investigação carimbada em `origem_ref`; o canvas não cria Cliente nem por payload forjado. A
  finalidade de LGPD passou a ser da diligência (`investigacoes.finalidade_lgpd`), declarada uma
  vez e lida do banco. Filtro **Investigação** em `/app/participantes`, com o badge voltando ao
  quadro. 25 testes / 130 asserções no canvas.

- **2026-08-23** — Iteração intermediária, substituída pela reconstrução de UX no mesmo dia:
  dossiês chegaram a coexistir como quadros soltos. A qualificação societária real na aresta e os
  ajustes de roda/zoom foram preservados; os quadros soltos foram removidos em favor de um único
  drawer contextual.

- **2026-08-23** — Participação societária de PF ganhou confirmação prévia de identidade: nome
  completo e CPF são conferidos separadamente antes da cobrança; o nome revisado segue no
  `dados_pf` canônico e o modal declara que a máscara da RFB mantém o resultado como indício. CNPJ
  segue direto, sem confirmação. 21 testes / 103 asserções no canvas.

- **2026-08-23** — F5 entregue: clique no nó abre o dossiê e hover/foco revela lupa/reticências;
  busca e informações usam o mesmo drawer contextual com relações de cadastro, consultas, bens,
  certidões, processos e movimentações. O histórico de consultas usa os nomes comerciais da fonte,
  status em português e uma linha do tempo compacta — nunca slugs internos. Resultado e comprovante
  ficam dentro da execução exata que os produziu. 20 testes / 93 asserções no canvas nessa fase.

- **2026-08-23** — F4 entregue: anotação manual persistida sem virar fato, busca no quadro e
  exportação SVG→PNG sem dependência. O estado vazio deixou de cobrir o nó-raiz; na UX atual, clique
  abre o dossiê e a lupa abre a relação principal. 19 testes / 78 asserções no canvas nessa fase.

- **2026-08-23** — F3 entregue: oferta de aprofundamento no nó do bem, com a regra extraída para
  `OfertasPatrimonio` (fonte única com o dossiê `/app/bens`). 3 testes novos (17 no total).

- **2026-08-23** — F2 entregue: painel do nó com expansões e preço à vista, execução pelo
  `executarFontes`, acompanhamento por polling e recarga da rede; "Informar o CPF" no nó mascarado.
  5 testes novos (14 no total).

- **2026-08-23** — F1 entregue. Achado que mudou o desenho: a `CadastroFonte` **não** grava um bloco
  `cadastro`; ela espalha `qsa`, `razao_social`, `situacao_cadastral` e `endereco` na **raiz** de
  `resultado_dados` (0 de 21 fichas tinham a chave `cadastro`). Procurar pelo bloco aninhado abria o
  canvas sem nenhum sócio, calado.


### Produção do filme de lançamento — registro histórico de 2026-09-12

> Atualização de 2026-10-05: o master abaixo é uma produção distinta. A vitrine atual usa o vídeo comercial de 57s de `DemonstracoesPublicas`, com arquivos desktop/mobile existentes em `public/images/demonstracoes/`; ele também está na página pública de Investigação.

Master e spots em `/var/www/html/video-demo`; spots aguardam aprovação do master. Paleta escura, Instrument Sans e assets originais aprovados. A revisão V2 preserva V1 e altera transições, copy e locução, incluindo telefone, e-mail e endereço no desdobramento do CNPJ. Nove locuções medidas com ffprobe; montagem de 82s. `InvestigacaoVideoSeeder` corrigido para o schema atual e limitado a local/testing. Exportação do grafo para captura bloqueia enriquecimento público no processo de teste.

Em `testing`, atalhos de comprovantes do canvas podem abrir o componente de preview existente. Playwright verificou abertura na mesma aba com documento integral sintético e cinco seções. Essa adaptação não foi habilitada em produção. Os cards e a busca usam recortes do sistema; o contador e o painel de varredura são uma representação animada demonstrativa, não uma gravação de consulta real aos cartórios. O documento é inteiramente fictício. Foram revisados 15 timestamps em ambos os formatos e renderizado o trecho de 26s da busca prévia/matrícula. A trilha opcional `public/audio/track.mp3` não foi encontrada. Ainda não há master aprovado.

- [x] Drawer de investigação e catálogo transportam e mostram o contador da cota gratuita compartilhada.
- 2026-10-05 — Contador usados/limite e restantes acrescentado aos cards do drawer e do catálogo da investigação, vindo de `CatalogoFontesAvulsas`, igual à aba Consultas.

- 2026-10-05 — Contador da cota nos cards convertido em badge compacto “2 de 5 usadas”; azul com cota disponível, âmbar com “limite atingido”, restantes e regra compartilhada no tooltip.

- 2026-10-05 — Badge da cota movido para a mesma linha do preço “Incluso”, em Consultas e no drawer da investigação.

Log 28/12/2026: Para membro, o Perfil do Estúdio mostra os dados dele (e a senha conferida é a dele), Planos e Equipe só aparecem para quem pode abrir, e o extrato lista o uso da cota das consultas que ele criou (autoria pela trilha `consulta_criada`; uso sem lote, como o monitoramento, fica só com o titular). A exportação LGPD inclui os atendimentos do Suporte. O Estúdio segue fechado a membros.

Log 28/12/2026: Saldo e Perfil do Estúdio mostram o saldo e a cota da conta. Para membro, mostram também o teto de gasto dele, só as transações em que ele é o ator e nenhum controle de depósito, cartão, recarga ou plano (o Estúdio segue fechado a membros por `EstudioController::liberado`). Anonimizar a conta troca o assunto e o texto dos atendimentos do Suporte do titular por "Removido a Pedido do Titular".
- 2026-12-30. Listas de Integridade redesenhadas (`LinhaSancao` decide a linha, `sancaoEstudio` desenha): logo, selo e conclusão por fonte, ícone por tipo, onde a sanção vale, prazo com barra e filtro por tipo nas listas longas. No celular, linhas agrupadas por tipo, e o registro abre na folha de baixo com Anterior e Próxima. Regras: o ato repetido só se junta com processo, período e sanção iguais; o alcance não é afirmado nas sanções da Lei 8.666 (salvo inidoneidade); acordo de leniência não conta como punição; lista por nome pede confirmação.
- 2026-12-31. Esperas do Estúdio no molde da tela pronta: Imóvel e Matrícula Explicada com rótulos fixos, maquete e donos; Cálculos (lista, novo e salvo, com o topo já trocado); Alertas com selo e botão redondo; Relatórios com Conhecer Empresa e Conhecer Pessoa restritos. `estudio-esqueleto.mjs` compara espera e pronta nessas telas.
- 2026-12-30. Linhas de categoria da Ficha: a faixa inteira acende com o mouse, o **Completar** é o mesmo botão azul de Pessoas, selo e botão ficam centralizados em colunas fixas, a contagem ("4 de 6 fontes consultadas") desce para baixo do nome e **Falta Consultar** aparece também no computador. O esqueleto usa as mesmas medidas.
- 2026-12-30. **Linhas das consultas na Ficha.** Toda categoria usa a mesma linha (`linhaFonte`, em `estudio-perfil.js`): logo, nome do que se consulta com o órgão e a data embaixo, resultado no centro e uma barra com custo e botão. A cor cheia fica só no resultado. O tribunal sai do nome ("Certidão de Falência (TJBA)" vira "Falência"). A linha inteira abre o resultado. As três consultas mais recentes fora dos atalhos ficam à vista e o resto abre em Ver Consultas Anteriores. No celular, a categoria sem nada consultado entra fechada. Prova em `estudio-completar-ficha.mjs` (`ESTUDIO_PARTE=linhas`).
- 2026-12-30. **Rastro do Caso** registra também a gestão, com autor e hora: caso arquivado e desarquivado, responsável definido e valor da dívida alterado ou removido (`caso_arquivado`, `caso_desarquivado`, `caso_responsavel` e `caso_valor_divida` em `TrilhaConta`). Repetir o mesmo valor não gera registro, e a seção se atualiza na hora. O que mudou antes desta data não aparece.
- 2026-12-30. Ficha da pessoa: a CND de cada estado e município dos endereços virou linha própria em Certidões, com brasão e o mesmo botão das outras (`[data-local]`); **Outro Estado** e **Outro Município** ficam por último. Em Processos, os atalhos se dividem em **Por Justiça** (Estadual, Federal, Trabalho, Eleitoral, Militar, STJ) e **Por Assunto**. TJMSP, TJMMG e TJMRS saíram de Estadual para Militar. As certidões para fins eleitorais seguem com o TJ ou TRF que as emite.
- 2026-12-29. Quadro com um cartão por categoria (`categoriasEstudio`) e os assuntos como linhas dentro dele; falta consultar aparece em toda categoria com fonte. Catálogo e "Explorar por Assunto" da ficha agrupam pelas mesmas nove.
- 2026-12-29. Mais Ações do Resumo do Caso e do Saldo (celular) usa `acoesEstudio`, a folha da ficha; a folha antiga `.odFolha` saiu. Na lista de Casos, a prévia abre por uma seta. Nos PDFs da ficha e do dossiê, "Onde Encontrar" virou Contatos.
- 2026-12-29. Card "Quem você quer consultar" de Consultas com mais respiro (linha de 88 px, divisórias, margens de 20 px) e **Ver Ficha** em cada pessoa: abre a gaveta da pessoa do Quadro (`abrirFicha` em `estudio-quadro.js`, evento `estudio:ver-ficha`) fora de um caso, com o que já tem e o que falta consultar. Não marca a pessoa, não grava nada e não consulta ao abrir.
- 2026-12-28. Selo da conclusão na ficha (`.pfSinal`): o mesmo na faixa da categoria e na linha da consulta. "Não encontrado" aparece como Nada Consta; registro fica âmbar e achado, azul.
- 2026-12-28. Categorias da ficha: as nove entram abertas, cada uma num cartão com faixa no título, e o que a pessoa fecha continua fechado ao voltar (`fechadas`, em `estudio-perfil.js`).
- 2026-12-28. Ficha por categorias: as 9 linhas (Identidade, Contatos, Vínculos, Bens, Dívidas e Protestos, Crédito e Renda, Processos, Certidões, Integridade) abrem com o conteúdo de antes, com valor e Completar na linha fechada. Chave, nome, ordem e ícone ficam só em `categoriasEstudio` (`estudio-familias.js`); a categoria da fonte, em `FamiliaEstudio::categoria()`. Situação logo abaixo do nome, origem em uma linha, selos no celular e Mais Ações em folha (`acoesEstudio`). "Onde Encontrar" passou a "Contatos" nas gavetas; PDF e dossiê ainda usam o nome antigo. Testes: `tests/Browser/estudio.mjs`, `estudio-completar-ficha.mjs`, `estudio-gaveta-ficha.mjs`.
