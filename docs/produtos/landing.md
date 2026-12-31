---
status: em-andamento
atualizado: 2026-12-30
owner: OficialData
tags: [landing, investigacao, banners, capturas, home]
---

# Landing — provas visuais da home

Destilado do handoff de banners (2026-08-16 a 2026-08-19), que foi apagado depois de concluído.
Aqui fica só o que continua verdadeiro e o que custa caro reaprender.

## O que a home mostra hoje

A home (`resources/views/landing_page/paginas/inicio.blade.php`) usa o exemplo fictício de Maria A. Souza para explicar como seguir um vínculo do CPF ao CNPJ.

- [x] Os canais comerciais permanecem na home. Na [consulta pública de CNPJ](consulta-publica/README.md#contato-da-empresa-consultada), o menu e o rodapé omitem a agenda e os contatos da OficialData.

- [x] 30/12/2026 · A ficha do topo abre com as partículas do Estúdio (`estudio-particulas.js`, chamado por `abrirFicha` em `home-ao-vivo.js`): escrevem um CPF, viram uma pessoa e pousam no avatar e nos ícones, em cerca de 5 s. Clique ou foco adianta. Com movimento reduzido ou sem JavaScript, a ficha aparece direto.
- [x] 20/12/2026 — O menu Plataforma abre a ficha, os assuntos, os produtos processuais e a vitrine de imóveis. Para quem usa os quatro perfis de `PaginasPublico`. `NavegacaoPublica` define os destinos para os dois tamanhos de tela e o rodapé. A documentação da API usa o mesmo cabeçalho com links técnicos e entrada própria.
- [x] 20/12/2026 — Em “O que você descobre”, o botão de grade e lupa abre o catálogo em “Todas”. Os botões brancos de cada assunto mantêm o filtro específico. O convite final combina a pasta da OficialData com cadastro e contato.
- [x] 20/12/2026 · A ficha de Maria fica no topo. Depois da faixa de fontes oficiais vêm “Como funciona”, “O que você descobre”, públicos, produtos processuais, API, planos, dúvidas e convite para investigar.
- [x] 20/12/2026 — “Quem você quer investigar?” abre a home. “Iniciar investigação” leva ao cadastro gratuito e preserva o perfil nas páginas por público. O visitante também pode consultar um CNPJ sem cadastro, falar com um especialista ou abrir a ficha com PDF.
- [x] 20/12/2026 · A ficha reúne Empresas, Imóveis, Processos, Protestos e Nada consta. Cada botão abre quatro campos em duas colunas e fecha o painel anterior. Clicar de novo recolhe o detalhe. A seta indica o estado de `aria-expanded` e respeita a preferência por movimento reduzido. Sem JavaScript, o resumo e o PDF continuam acessíveis.
- [x] 20/12/2026 — “O que você descobre” mostra seis resultados fictícios em cada um dos seis assuntos, inclusive no celular. Os exemplos e as três telas de “Como funciona” usam a marca OficialData. As marcas das fontes vêm de `PaginasPublico::logos()` quando disponíveis. Em Veículos, o exemplo de confirmação por placa indica a liberação por conta. Os campos seguem `ConfirmacaoVeicularFonte` e não anunciam a consulta à FIPE, que está fora da oferta pública.
- [x] 20/12/2026 · As três telas de “Como funciona” mostram o CPF de Maria, as consultas e os resultados com origem. O link “Explorar a ficha de Maria”, o menu e o rodapé levam a `#topo`. As quatro páginas por público mantêm o fechamento próprio em `#fechamento`.
- [x] 20/12/2026 — “Produtos processuais” fica entre a faixa de públicos e a API. O seletor da home mostra busca por documento, acompanhamento de processo conhecido, vigilância de partes, publicações do DJEN por OAB e agenda de prazos. Cada opção abre uma ficha fictícia com três registros. O exemplo de agenda diferencia início e vencimento do prazo. Os controles nativos de `partials/home/processos.blade.php` usam `public/css/home-processos.css` e funcionam sem JavaScript. Uma sombra fixa substitui a camada azul que cobria a ficha durante a troca de opção. A demonstração não chama provedores. O link aponta para `/advocacia`.
- “Como funciona” retoma “Do documento ao comprovante.” com três telas em HTML. Elas mostram a entrada do documento, a seleção de consultas e a origem do resultado. O exemplo lembra que o preço aparece antes da confirmação, pois varia conforme a consulta e o plano. Sem JavaScript, as etapas aparecem em sequência e os links para os exemplos continuam acessíveis.
- O componente `x-landing-contato` usa `support.comercial_whatsapp_url` para o link “Falar com especialista” e o atalho compacto da barra móvel. O botão azul continua reservado para o cadastro.
- `FichaFechamento::para('home')` fornece os cinco `achados` da ficha e preserva os campos usados pelo PDF e pelas três telas de “Como funciona”. O cabeçalho e os cinco comprovantes abrem o mesmo PDF fictício da home. A home e as quatro páginas por público usam `ResumoFontesPublicas::catalogoComDestaques()` nas contagens e no modal. Valores a receber fica fora desse recorte. O catálogo de preços mantém a consulta.

## Indicação da Ficha do Imóvel

- [x] 20/12/2026 · Na home, o convite com a origem `caso` aparece apenas ao abrir o detalhe de Imóveis na ficha do topo. Em `/imobiliarias` aparece depois das opções de cartório e em `/solucoes/imoveis` depois das buscas por imóvel. As ações da OficialData permanecem disponíveis.
- Na conta, imóveis com matrícula no acervo e resultados com matrícula levam ao relatório de compra. A leitura concluída sugere o Kit da escritura. Durante o processamento ou após falha da leitura o convite não aparece. Dispensar vale para os convites da conta neste navegador, inclusive nas telas carregadas pelo SPA.
- `App\Support\ConviteFicha` permite apenas destinos da Ficha e parâmetros fixos de campanha. Não inclui nome, CPF, CNPJ, matrícula, protocolo ou endereço de origem. O link externo abre em outra aba, sem `data-link`. Saldos e assinaturas continuam independentes.
- `FICHA_INDICACAO=servicos` é o padrão de lançamento. `desligada` ou qualquer valor desconhecido oculta os convites de saída. Só usar `teste` depois de confirmar as adesões abertas na Ficha em `/experimentar?origem=oficialdata`. Para encerrar, voltar a `servicos` antes de fechar as novas adesões na Ficha e renovar os caches pelo fluxo de deploy.
- No sentido inverso, a Ficha envia o interessado para `/app/ganhe-saldo` com a origem da indicação. O login e o cadastro da OficialData preservam o acesso ao [pedido de teste sujeito à aprovação](bonus-qualificacao.md). O cadastro não concede saldo ou benefícios.

## Histórico das seções

- [x] 20/12/2026 — O catálogo geral ganhou botão com foco visível e o convite final ficou mais compacto, com a pasta ilustrada ao lado do título no celular e no computador.

- [x] 20/12/2026 — A home aproxima os logos do CTA e antecipa a ficha. As seis dúvidas usam ícones, exemplos e controles nativos, com a primeira aberta. O convite final compartilha as ações da ficha e oculta a barra móvel enquanto está visível.

- [x] 10/12/2026 — PDF de exemplo no fechamento: um por página (home e os 4 públicos), gerado da mesma `FichaFechamento::para()` que desenha a ficha, uma página A4 com marca d'água "EXEMPLO" e dados fictícios, em `public/binary_files/exemplos/relatorio-exemplo-{chave}.pdf` (bind-mount; `public/exemplos` não chegaria à produção). O link "Ver exemplo do PDF" acende sozinho quando o arquivo existe. Corrigido o espaço dobrado em "Origem oficial em cada achado" no computador.
- [x] 10/12/2026 — Revisão do PR #356: a API usava `repeat()` no atalho `grid-template` com áreas, que o navegador descarta inteiro, e entre 700 e 1099 px os blocos se sobrepunham; agora é uma coluna até 1099 px e duas a partir de 1100, com teste que barra `repeat()` nesse atalho. No celular: até 6 etiquetas e 3 linhas no exemplo de cada assunto, API sem etiquetas, ficha do fechamento mais compacta, sombra que não escurece os botões, linhas da ficha fora do Tab, ícones certos nas garantias. Alturas a 390 px: descobre 1.375, como funciona 742, planos 947, API 1.035, fechamento 1.267 (o QA do celular trava esses tetos e mede também 768 e 1024).
- [x] 10/12/2026 — Categorias na ordem Pessoas, Empresas, Imóveis, Jurídico, Dívidas e restrições, Veículos. No celular são duas linhas de três. A altura segue o maior painel e a rotação de 5 s só roda com as abas visíveis, até o primeiro toque.
- [x] 10/12/2026 — Como funciona tem abas, deslize e botão Próximo passo no celular. Os cartões continuam em sequência sem JavaScript.
- [x] 10/12/2026 — Planos no celular abrem no destaque e mostram um plano pago por vez. Gratuito vira uma linha com o link de cadastro.
- [x] 10/12/2026 — Topo móvel com dois botões de mesma largura, link de CNPJ grátis com 44 px e exemplo da Maria com quatro achados visíveis.
- [x] 10/12/2026 — Faixa móvel de públicos em grade 2×2 com Advocacia, Imobiliárias, Crédito e cobrança e Empresas. Letreiro a partir de 700 px.
- [x] 10/12/2026 — Direto da fonte oficial exibe na home os logos disponíveis de oito órgãos, em uma fileira no computador e quatro colunas no celular.
- [x] 10/12/2026 — Vitrine da API mostra um pedido de CND estadual de SP, o protocolo e o PDF, com respostas resumidas. A contagem de consultas abertas usa as mesmas especificações canônicas e publicadas de /apis.
- [x] 10/12/2026 — Fechamento da home e das quatro páginas por público com título e ficha fictícia próprios. O exemplo do PDF aparece quando o arquivo existe.
- [x] 10/12/2026 — Barra móvel de cadastro e WhatsApp aparece fora do topo, do fechamento e do rodapé, com o aviso de cookies fechado.
- [x] 10/12/2026 — Aviso móvel de cookies com botões lado a lado e até 112 px de altura na tela de 390 px.
- [x] 10/12/2026 — Alvos de toque de 44 px na home e nas quatro páginas por público. O QA cobre 320, 390, 1366 e 1440 px nos dois temas.

- [x] 10/12/2026 — **Páginas por público** (molde aprovado pelo Felipe em artifact, 09/12): `/advocacia`, `/imobiliarias`, `/credito-e-cobranca` e `/empresas`, um molde só (`paginas/publico.blade.php`) e o texto em `App\Support\Landing\PaginasPublico`. Ordem: topo que cabe na primeira tela com ficha de exemplo (dados fictícios, documento zerado) e faixa "Fontes oficiais"; três fases do caso (pergunta + resposta); catálogo escuro com bloco grande e quatro blocos que abrem o catálogo filtrado, parede de logos oficiais (`config/orgaos.php`, mesmo fundo e janela de símbolo do `x-logo-tribunal`) e faixa "E mais"; dossiê em PDF; "Como funciona"; planos da home; 3 perguntas do público + a do teste do plano; fechamento com título próprio. Números do catálogo sempre contados no catálogo público, nunca escritos à mão. `/solucoes/advogados` e `/solucoes/imobiliarias` respondem 301 para as novas (views antigas apagadas); `/solucoes/contadores` segue no ar fora da vitrine. Menu "Para quem · Preços · API" (sai "Conteúdos" do menu), rodapé, faixa de públicos da home, sitemap e `llms.txt` apontam para as quatro. Imobiliárias leva à vitrine do cartório (`/solucoes/imoveis`) até ela vir para dentro da página (próximo PR).
- [x] 10/12/2026 — "Como funciona" da home vira três telas desenhadas do sistema (Felipe gostou no molde): digitar o documento, marcar o que quer saber ("de graça" no plano) e receber com a origem e o comprovante. A mesma peça nas páginas por público (`partials/home/como-funciona`).
- [x] 09/12/2026 — Sai a faixa "Faça uma consulta agora" (Felipe). Dado que decidiu: nos últimos 45 dias, 31 de ~71 cadastros (44%) entraram por `/consulta/{cnpj}` vindos do Google, não pela busca da home. No lugar, o link "Consulte um CNPJ grátis, sem cadastro" no topo, para `/consulta`. `partials/home/busca` e a lógica dela em `home-ao-vivo.js` ficam sem uso, prontos para voltar.
- [x] 09/12/2026 — Faixa de públicos vira letreiro escuro (versão A aprovada pelo Felipe no artifact): rótulo fixo à esquerda e 8 públicos passando em loop (Advocacia, Imobiliárias, Crédito e cobrança, Bancos e fintechs, Empresas e consultorias, Mercado automotivo, Construtoras, Licitações); para no hover/foco, parado com movimento reduzido; lista duplicada só para o loop (`aria-hidden`, `tabindex=-1`). **Contabilidade desvinculada da vitrine** (Felipe, 09/12): sai o "É contador?" da faixa, o contador do menu "Para quem" e o link "Contabilidade" do rodapé; `/solucoes/contadores` continua no ar, sem link na vitrine.
- [x] 09/12/2026 — "Para quem precisa decidir" (4 cards com imagem) virou a faixa "Feita para quem precisa decidir" logo abaixo do topo, no molde da Meta Tech: 4 públicos com ícone e link (Advocacia, Imobiliárias, Crédito e cobrança, Empresas e consultorias) e "É contador? Área fiscal". Topo + faixa ocupam exatamente a primeira tela no desktop (o topo desconta 64 px da faixa); saiu o aviso "Role para ver". As imagens de `public/images/landing/home/para-quem/` ficaram sem uso na home.
- [x] 09/12/2026 — Catálogo em janela filtrado pelos seis assuntos da home (`App\Support\Landing\AssuntosCatalogo`: Pessoas = aceita CPF, Empresas = aceita CNPJ, os outros por grupo do catálogo) no lugar do filtro CPF/CNPJ, em todas as páginas que usam o catálogo (`data-filtro="PF|PJ"` antigo continua valendo). O botão de cada assunto do seletor abre o catálogo já filtrado ("Ver as N consultas"). Cartão no padrão do catálogo logado: marca do órgão, categoria, nome e descrição em até duas linhas, rodapé com documentos, altura igual. Perguntas frequentes com abrir e fechar animados.
- [x] 09/12/2026 — "O que você descobre" vira seletor no estilo stories (Felipe: os cards enxutos ficaram pequenos demais; "geração TikTok, pouco texto"): seção escura, 6 bolinhas com anel que enche em 5 s e passa sozinho de assunto enquanto a seção está na tela (para no primeiro toque; não gira com movimento reduzido), painel com frase, 2 linhas de etiquetas (6 a 9, só fontes do catálogo público ou campos delas) e um resultado de exemplo que carrega linha a linha. Sem JS os seis painéis aparecem em sequência. O menu `/#cat-*` abre o assunto certo. Lógica em `public/js/home-ao-vivo.js`, estilo em `public/css/home-topo.css`.
- [x] 09/12/2026 — "O que você descobre" enxuto (Felipe: "muito texto, muito largo"): 6 cards lado a lado no desktop (3 em telas médias, 2 no celular), só título e até 4 palavras-chave, subtítulo de uma linha; seção de ~1.100 px para ~440 px de altura. Toda a home limitada a 1.280 px de largura, alinhada ao topo.
- [x] 09/12/2026 — **Home "Investigação"** (decisão do Felipe após críticas de que o produto não era claro): o produto vendido é investigação de pessoas, empresas, imóveis e veículos, com documento oficial. Ordem: topo "Investigue antes de decidir." (ocupa a primeira tela a partir de 1100 px; rede de exemplo com dados fictícios, CPF 000.000.000-00, telefone mascarado, "O que tem" × "O que pesa"), "O que você descobre" (Pessoas, Empresas, Imóveis, Veículos, Jurídico, Dívidas e restrições, âncoras `#cat-*`), "Faça uma consulta agora" (a única busca), "Como funciona", "Para quem precisa decidir" (4 públicos; contador só com link), planos (Gratuito + Essencial, Profissional, Escritório), API, 6 perguntas, fechamento. Duas saídas em toda a página: "Começar grátis" (cadastro) e "Falar com especialista" (WhatsApp comercial). Saíram órbita, ferramentas, demonstração, catálogo aberto, abas de planos e cards de investigação/integrador. Estilos novos em `public/css/home-topo.css`.
- [x] 09/12/2026 — **Sem preço por consulta na home** (relato de sócio: escritório se assusta com fonte pública a R$ 5 avulso). O catálogo em janela abre sem preço (`modal-catalogo` com `semPreco`) e a home diz "Nos planos, as consultas do dia são de graça, inclusive certidões"; cartório e fontes de terceiros seguem "à parte, com preço antes". /precos, /consulta e /solucoes/* mantêm o preço.
- [x] 09/12/2026 — Exceção à regra de fontes sensíveis abaixo, pedida pelo Felipe: o exemplo do topo mostra telefone, endereço (só cidade) e renda presumida em faixa, mascarados e marcados como dados fictícios. Não é atalho de consulta; a pergunta "Posso consultar qualquer pessoa?" explica a finalidade declarada.
- [x] 05/12/2026 — Card "Imóveis" da home termina no link "Ver tudo de imóveis e cartório", para a página `/solucoes/imoveis` (ferramenta nova em `FerramentasPublicas`, aparece também no menu Soluções, rodapé, sitemap e `llms.txt`). A página lista os produtos do registro de imóveis por necessidade (descobrir, ler a matrícula, certidões, vigiar, registrar, prefeitura e rural), com o cartão e o preço do catálogo público; o que ainda não se compra leva o selo "Em breve" (ali e no catálogo).
- [x] 05/12/2026 — Ordem após a abertura: “Você poderá consultar”, “Para quem a OficialData foi feita?”, “Ferramentas para o dia a dia”, “Faça sua consulta” junto do catálogo, e planos. “Assine quando a rotina pedir.” fica em uma linha.
- [x] 05/12/2026 — As seções da home usam a largura disponível com margens laterais fluidas. “Você poderá consultar” e “Para quem a OficialData foi feita?” usam margens um pouco maiores em desktop. Em desktop, as perguntas ocupam a coluna ao lado do título, e a chamada final divide o espaço com a ilustração.
- [x] 05/12/2026 — “Faça sua consulta” reúne o formulário, o comprovante do TJSP e o catálogo logo depois de “Ferramentas para o dia a dia”. A vitrine exibe cadastro de CNPJ, certidão cível do TJSP e inteiro teor com os preços do catálogo público. A busca cobre o catálogo inteiro, e “Ver fontes e preços” abre o modal, com link direto para o catálogo em `/solucoes/consultas`.
- [x] 04/12/2026 — "Para quem a OficialData foi feita?" (`partials/home/para-quem.blade.php`) em seis grupos, cada um com imagem gerada por IA (gpt-image-2, azul da marca, sem texto; WebP 640/960 em `public/images/landing/home/para-quem/`, originais e prompts em `assets-privados/criativos/landing-home-2026-12/para-quem/`) e uma frase curta: Advogados e escritórios; Imobiliárias, construtoras e agro; Empresas, consultores e licitantes; Investigação e cobrança; Despachantes e seguradoras; Contadores (por último, pela ordem de comunicação). Card inteiro clicável: verticais, relatórios e investigação levam à página; despachantes abre a busca do catálogo da home filtrada por veículo (`data-termo-catalogo`). A imagem deriva devagar só com a seção na tela (IntersectionObserver marca `[data-anima]`), parada sem JS ou com movimento reduzido. Grade 3 × 2 a partir de 1180 px, duas colunas no tablet, uma no celular. Dez públicos foram testados antes e descartados por poluir a seção.
- [x] 04/12/2026 — "Você poderá consultar" voltou a ser estático (pedido do Felipe, tudo visível sem clique), agora em cards de cor única: ícone e título, divisória que some nas pontas, linha "Ideal para..." e itens com marca preenchida na cor da marca; degradê do card desce para azul leve (escuro: navy). Nenhum item leva selo de "em manutenção" ou "indisponível" (decisão do Felipe). Três colunas a partir de 1100 px, duas até 621, uma abaixo; alturas iguais. Substitui o índice + painel do mesmo dia.
- [x] 04/12/2026 — "Você poderá consultar" deixou os seis cards coloridos: no desktop vira índice tipográfico dos assuntos à esquerda e um painel único à direita (hover, clique ou setas trocam; um fio liga o assunto ativo ao painel); abaixo de 900 px vira acordeão. Monocromático, sem ícones; "em manutenção" e "contratação indisponível" usam o selo `.state--soon`. Painel fechado é `data-fechado`, não `hidden`, porque o preflight do Tailwind força `[hidden]{display:none !important}` e o painel inativo precisa ocupar a célula para a seção não mudar de altura. Sem JS, `<noscript>` abre todos.
- [x] 04/12/2026 — Processos judiciais e certidões judiciais têm cards separados com cinco exemplos em cada um.
- [x] 04/12/2026 — Seis assuntos com até cinco exemplos na abertura. Pessoa física e empresa têm cards próprios, imóveis destacam IPTU, inteiro teor e ônus, e processos começam pela busca nacional. O card veicular apresenta cinco retornos por placa da AppConsultaAi com aviso de contratação indisponível. A busca e o catálogo completo mostram as demais fontes.
- [x] 04/12/2026 — Cards com superfícies neutras e consultas em linhas separadas em desktop e celular.
- [x] 04/12/2026 — Grade de consultas com alturas iguais, listas de leitura direta e três, duas ou uma coluna conforme a largura.
- [x] 04/12/2026 — Consultas em cards por assunto, com indicação de uso e exemplos filtrados pelas chaves do catálogo público.
- [x] 04/12/2026 — A home apresenta consultas por assunto e exemplos de uso por profissão logo após a abertura. A busca e o comprovante do TJSP ficam visíveis juntos. As oito ferramentas têm descrição e link direto.
- A busca por fonte, órgão ou assunto fica no modal do catálogo. Na home e nas páginas por público, os cartões omitem o preço avulso.

- 🔴 **Fontes sensíveis ficam fora da porta de entrada, de propósito**: antecedentes criminais,
  mandados de prisão e afins não abrem a home.

## Recaptura automatizada

`php artisan landing:capturar-telas` + `scripts/landing-capturas/capturar.sh`.

**Não é um comando artisan puro, e não pode ser**: `chromium` e `node` vivem no HOST e o container
não tem nenhum dos dois — o artisan orquestra, o script executa fora. `medir.js` devolve o retângulo
de cada card e é ele que define o recorte.

🔴 **O script recusa o usuário 1** (conta real do dono): fotografar a landing a partir dela
publicaria dado de cliente. Existe seeder de conta de demonstração — **nunca** apontá-lo para o
usuário 1.

## Armadilhas já pagas — não repetir

| Armadilha | O que acontece |
|---|---|
| **CSS passa pelo Vite** | Editar `resources/css/public-site.css` não muda nada sem `npm run build`. O `npm` só existe no HOST, não no container |
| **Screenshot em branco** | Imagem abaixo da dobra não rasteriza em headless: capturar com `ALTURA` maior que a página inteira (16000 no mobile) **e** rodar `carregar-imgs.js` antes |
| **Recorte cortando letra** | Medir rente ao conteúdo perde a primeira e a última letra quando a moldura tem `border-radius` + `overflow: hidden`. Medir pela caixa **com** padding |
| **Cookie de sessão** | Navegar autenticado na landing redireciona para o app — usar `--user-data-dir` limpo |
| **Preferência de visão** | O painel muda por `users.dashboard_prefs['visao']`. Se alterar para capturar, **restaurar depois** |
| **Sessões headless** | Cada captura cria linha em `sessions`: limpar por `user_agent like '%HeadlessChrome%'` |
| **`cover` corta** | Nenhum ajuste de zoom conserta recorte de `cover` — o pixel não está no arquivo. Recapturar |

## Log

- 21/12/2026 — Navegação e rodapé distinguem a consulta de CNPJ das páginas institucionais.

- 20/12/2026 · A ficha no topo substitui a seção “Exemplo interativo” e reúne os cinco resultados, o PDF de exemplo e a indicação da Ficha do Imóvel.
- 20/12/2026 — Indicação da Ficha na seleção de imóveis, nas vitrines e no resultado. Retorno da Ficha ao pedido de teste da OficialData depois de login ou cadastro.

- 20/12/2026 — Cabeçalho público com menus ilustrados e rodapé por grupos, recolhíveis no celular. Os links permanecem disponíveis sem JavaScript no rodapé.
- 20/12/2026 — Seção de Processos na home com cinco opções, navegação por teclado e exemplos nos dois temas.
- 20/12/2026 — Versão B de “Como funciona”, desenho vetorial com três balões, faixa de verificações sem ocorrência e correção da sobreposição azul ao alternar entre produtos processuais.
- 20/12/2026 — Marca oficial nos exemplos, seis resultados por assunto e ficha de Maria mais compacta com nova maquete e fontes por campo.
- 20/12/2026 — Opção A com gravura sem retrato, maquete de vínculos e ficha de exemplo com fontes por toque ou teclado.
- 20/12/2026 — Ficha ilustrada, seis ícones por assunto, contato por WhatsApp em formato de link e retorno das três telas de “Como funciona”.
- 20/12/2026 — Abertura investigativa, cartões com links para exemplos, três passos ilustrados e PDFs de home, advocacia e crédito revisados. A antiga seção “Além da consulta” saiu da home.

- 10/12/2026 — Bloco "Imóveis" do catálogo em Imobiliárias sem os 14 chips de pedidos (repetiam "Pedidos ao cartório"): no lugar, parede com 6 órgãos (ONR, Prefeitura de SP, SPU, Incra, Bombeiros SP, Receita), numa fileira só.

- 10/12/2026 — "Pedidos ao cartório" enxuto (Felipe): cada card só com ícone, nome, uma frase e a quantidade; no celular, linhas.

- 10/12/2026 — Imobiliárias ganha "Pedidos ao cartório": as 6 frentes da vitrine do cartório (`ImoveisPublicos`), sem preço, cada card levando ao detalhe em `/solucoes/imoveis#frente`; substitui o link do catálogo.

- 10/12/2026 — /termos, /privacidade e /apis também deixaram de pedir `/js/{pagina}.js` (404) ao SPA; vale depois do `npm run build`.

- 10/12/2026 — Site enxuto: blog (Conteúdos e 24 posts), `/duvidas`, `/inicio`, `/solucoes` e sete páginas de ferramenta viraram 301 (home, `/#duvidas`, `/advocacia` ou `/solucoes/contadores`); só a vitrine do cartório (`/solucoes/imoveis`) segue no ar. Rodapé, sitemap e llms.txt acompanham.

- 10/12/2026 — As quatro páginas por público e /sobre deixaram de pedir `/js/{pagina}.js` (404) ao SPA; vale depois do `npm run build`.

- 10/12/2026 — Quatro páginas por público no ar no molde de Advocacia; "Como funciona" em três telas na home; menu "Para quem".

- 05/12/2026 — Página "Imóveis e cartório" e selo "Em breve" no catálogo público; link no card de imóveis da home e na página de imobiliárias.

- 05/12/2026 — As seções de assuntos e de públicos receberam margens laterais maiores em desktop.

- 05/12/2026 — Os seis cards de “Você poderá consultar” voltaram a abrir a sequência de seções, e a segunda frase do título dos planos ganhou uma linha indivisível.

- 05/12/2026 — “Faça sua consulta” e o catálogo passaram para depois de “Ferramentas para o dia a dia”, com margens laterais alinhadas nas seções da home.

- 05/12/2026 — Formulário e catálogo reunidos na home, com três exemplos precificados e acesso em destaque à lista completa.

- 04/12/2026 — "Para quem" em seis grupos com imagem gerada por IA e frase curta; despachantes leva à busca filtrada do catálogo.

- 04/12/2026 — Consultas da home de volta a cards estáticos (sem clique), substituindo o índice + painel.

- 04/12/2026 — Seção de consultas da home redesenhada como índice + painel (desktop) e acordeão (celular), substituindo os seis cards coloridos.

- 04/12/2026 — O card de certidões judiciais substituiu o de dívidas e certidões na abertura da home.

- **2026-08-21** — Handoff destilado neste doc e apagado. O pendente "mount de `public/images`"
  fechou junto: os containers foram recriados na renomeação para OficialData, então o bind
  `public/images:ro` finalmente vale e asset novo não precisa mais de `docker cp`.
- **2026-08-19** — "Catálogo aberto" passou a renderizar o catálogo real; `modal-catalogo` saiu da home.
- **2026-08-17** — Banners recapturados com escala igual; recaptura automatizada.
- 09/12/2026 — Home reformada para vender investigação (topo com rede de exemplo, 6 categorias, planos enxutos, sem preço por consulta); menu do cabeçalho passa a "O que consultar" + "Para quem".
