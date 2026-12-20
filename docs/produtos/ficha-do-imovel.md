---
status: em-andamento
atualizado: 2026-12-19
owner: Felipe
tags: [produtos, imobiliaria, marca, ficha-do-imovel]
---

# Ficha do Imóvel

> **Guia de navegação em 19/12/2026.** Esta página preserva a história da extração. Para trabalho no produto, abra o [manual atual da Ficha](https://github.com/felipe-daige/fichadoimovel/blob/main/docs/produtos/ficha-do-imovel.md). Neste repositório mantenha a [API](../plataforma/api/relatorios.md). Consulte a [separação do código](#separação-do-código-19122026) antes de interpretar comandos antigos.
>
> - [x] Site, fila, agenda e PostgreSQL próprios ativos. A base anterior está bloqueada. O perfil legado permanece desligado.

- [x] 19/12/2026 — A prévia mostra três certidões por vez e mantém os dois cartões de pessoas compactos.
- [x] 19/12/2026 — Certidões e Pessoas mostram seis certidões fictícias, com uma positiva e duas negativas por pessoa.
- [x] 19/12/2026 — A prévia separa a situação da matrícula do histórico e identifica as certidões com os logos do TST e do TJMS por pessoa.
- [x] 19/12/2026 — Plano e crédito reúne o saldo da conta e a chamada da assinatura acima dos planos.
- [x] 19/12/2026 — A seção “Imóvel e pessoas no mesmo pedido.” apresenta uma prévia interativa da matrícula explicada, das certidões e dos vínculos entre as pessoas.
- [x] 19/12/2026 — Ficha do Imóvel aplica preços exclusivos em duas consultas, retira o simulador e ajusta o cabeçalho e o card Sanções.
- [x] 19/12/2026 — Ficha do Imóvel compartilha os cards de planos e relatórios entre site e conta, destaca o crédito mensal total e simplifica a barra lateral.
- [x] 19/12/2026 — Ficha do Imóvel destaca a economia potencial e simula relatórios por plano em `/app/plano`.
- [x] 19/12/2026 — Cabeçalho da ficha da pessoa com ícone de perfil para CPF e de prédio para CNPJ.
- [x] 19/12/2026 — A ficha da pessoa exibe ícones nos títulos dos cinco temas e dos imóveis ligados ao CPF ou CNPJ.
- [x] 18/12/2026: Matrícula explicada mostra a emissão e o prazo escrito, quem pode vender, perguntas de conferência e histórico de dono em dono com o texto dos atos. No computador o papel do cartório abre na largura toda, resposta sem dado some e o vermelho só marca perigo.
- [x] 18/12/2026: dados e pagamento do pedido em uma faixa compacta, com código separado e duas colunas no celular.
- [x] 18/12/2026 **Empresas em que é sócio** (`empresas-socio`). Consulta nacional de R$ 2,90 no avulso e R$ 0,99 para assinantes, para CPF e CNPJ, sem UF, nascimento ou liberação individual. Mesmo sem vínculos há cobrança. Se a base falhar, o valor volta. A ficha lê as empresas do pedido até a retenção de seis meses, sem alterar o risco dos cinco temas. “Criar ficha” só aparece para a conta do pedido quando há razão social e CNPJ válido.

- [x] 18/12/2026: na ficha da pessoa, o cartão de imóvel ficou deitado, um por linha (maquete à esquerda, dados à direita): com um imóvel só, metade da tela ficava vazia.
- [x] 18/12/2026 Cadastro gratuito de CPF ou CNPJ em Pessoas, sem pedido ou matrícula. A equipe pode editar nome e nascimento e iniciar consultas com a ficha preenchida. Sem plano nem pedido, a guarda é de 6 meses a partir do cadastro.

- [x] 18/12/2026: **Imóveis ligados ao documento** na ficha da pessoa (`App\Support\Ficha\ImoveisDaPessoa`): matrícula, cartório, inscrição do IPTU e cadastro rural de tudo que a conta já pediu, sem consultar nada. Matrícula lida diz "Dono hoje", "Do cônjuge" ou "Já foi dono"; pesquisa nos cartórios e dado digitado no pedido ficam em "Falta confirmar". Cada imóvel tem a maquete do tipo dele (`partials/maquete-imovel`), no traço de `/app/relatorios`.
- [x] 18/12/2026: telas de espera novas. Certidões, protestos, dívidas, sanções, IPTU e CPF pelo nome: lista em ordem alfabética, com o veredito no lugar do nome (`processando-certidao`). Endereço, contatos e localização: mapa que desce até a casa (`processando-endereco`). Busca de processos: versão própria para o celular, com todos os tribunais numa tela.
- [x] 18/12/2026 — Formulários compactos nas gavetas de Consultas, Relatórios e consultas da pessoa.

- [x] 18/12/2026: consultas **Contatos e endereços** (R$ 19,90), **Localização completa** (R$ 24,90) e **CPF pelo nome completo** (R$ 9,90), só para a conta que o admin libera, sem parentes.
- [x] Na OficialData, liberar `investigativa_cpf` e `busca_cpf_por_nome` para a conta parceira da Ficha (161): feito em 18/12/2026, junto do PR #539 no ar.
- [x] 18/12/2026: consulta avulsa **Endereço mais recente** (Quod, PF e PJ, R$ 9,90), com login confirmado e motivo obrigatórios, resultado só para a conta do pedido. Atrás do portão `FICHA_ENDERECO_RECENTE=admin`.
- [ ] Endereço mais recente: 1º pedido pago do Felipe e confirmação por escrito da Sollos sobre a revenda da Quod. Só depois, `FICHA_ENDERECO_RECENTE=todos`.
- [x] 18/12/2026 — Lupa percorre a casa e desenha a confirmação. Placa destaca VENDE-SE e acompanha os tirantes em arco. Chromium claro e escuro, 390 e 1366 px.
- [x] 18/12/2026 — Relatórios da Ficha com gesto de assinatura, aviso oscilante, documentos em leque e salto do marcador. Conferidos no Chromium em 390 e 1366 px, claro e escuro, com cancelamento por movimento reduzido.
- [x] 17/12/2026 — Nos temas e no histórico da pessoa, Reconsultar (lupa) vem antes de Abrir Resultado (olho), inclusive na navegação pelo teclado.
- [x] 17/12/2026 — Na ficha da pessoa, “Reconsultar” ao lado de “Abrir Resultado” abre a gaveta da avulsa com a pessoa preenchida. Vale para temas com um pedido e para o histórico, enquanto a consulta estiver à venda e o tema sem execução em curso.
- [x] 17/12/2026 — Visor expandido exibe apenas as páginas do PDF, com navegação, zoom e ações do relatório.
- [x] 17/12/2026 — O visor sempre abre no relatório completo. Certidões com várias fontes têm a segunda aba “Comprovantes das consultas”, com um registro por fonte e os originais disponíveis.

- [x] 17/12/2026 — Ficha mostra os logos dos órgãos nos resultados de pedidos, com iniciais para fontes sem marca.
- [x] 17/12/2026 — Na área, “Pedir de novo” abre a gaveta sobre o resultado da consulta com a pessoa do pedido e o documento mascarado.
- [x] 14/12/2026: Máscaras e validação em todo campo digitável do site e da área (CPF/CNPJ com dígito verificador e CNPJ com letra, matrícula, cartório, aluguel, telefone, datas, nome), em `public/js/ficha-mascaras.js`. O servidor também valida os campos dos pedidos.

- [x] 09/12/2026 — Troca circular de tema no site, nas telas de conta e na área logada, com o mesmo controle da OficialData.

- [x] 09/12/2026 — Vitrine para corretor e imobiliária (decisão do Felipe, 09/12): início com escolha de ficha animada, catálogo das 12 consultas avulsas sem preço, página de cada consulta (`/documentos/{slug}`) com mapa de cobertura (`CoberturaFicha`) e página de ficha direta, sem preço fora dos planos.

- [x] 07/12/2026 — Relatórios abre o catálogo na primeira visita sem pedidos e prioriza acompanhamento, pendências e histórico para quem já pediu.
- [x] 07/12/2026 — Em Certidões e pesquisas, cada opção explica sua finalidade, o resultado, o prazo e a composição do valor antes do pedido.

- [x] 07/12/2026 — Certidões avulsas da Ficha com seleção e detalhe lado a lado no desktop.

- [x] 07/12/2026 — Histórico de pedidos da conta em `/app/historico`, com paginação cronológica. Na sidebar, o histórico tem ícone de relógio com seta e fica logo acima de Plano e crédito.

- [x] 05/12/2026: marca nova (logo "Pingo", favicon, banner de compartilhamento, slogan "Antes da chave, a ficha." e PDF).

- [x] 05/12/2026 — Catálogo da home reorganizado em dois cartões e uma faixa de próximos serviços.

- [x] 05/12/2026 — Abertura original com CTA e prévia, seguida de catálogo, públicos e planos.

- [x] 05/12/2026 — Seletor de ficha, estado e CTA de pedido na abertura do catálogo.

- [x] 05/12/2026 — Abertura por relatórios, documentos avulsos e próximos lançamentos, seguida de públicos com imagens de imóveis e dos planos.

- [x] 05/12/2026 — Consultas e quatro públicos em sequência na home, incluindo pesquisa patrimonial para advogados.

- [x] 04/12/2026 — Três fichas com resumo curto e ação direta substituem a sequência de origens e benefícios repetidos.
- [x] 04/12/2026 — Resumo das fichas com texto curto, lista sem marcadores e cor de marca nos botões.
- [x] 04/12/2026 — Cards das fichas alinhados por título, entregas e ação, com altura uniforme.
- [x] 04/12/2026 — Cada ficha ocupa uma linha com público, itens entregues, preço quando disponível e acesso ao produto.
- [x] 04/12/2026 — A landing apresenta as consultas por documento e identifica o público de cada ficha com ícones.


A Ficha do Imóvel é uma aplicação Laravel independente, no domínio
(`fichadoimovel.com.br`). Motivo: foco de marketing. Quem chega querendo resolver um imóvel não se
perde no resto da OficialData. Rodapé: "Um produto OficialData". A Aivra não aparece.

## Decisões do Felipe (01/12/2026)

- Seis produtos e uma loja de certidões no lançamento; leilão ficou fora. Lista e textos:
  `App\Support\Ficha\ProdutosFicha`. A tela Relatórios da área (`/app/relatorios`)
  e o seletor do formulário de pedido derivam dessa lista (`ProdutosFicha::catalogoArea()`): produto novo
  aparece sozinho, à venda com preço ou "Em breve" sem pedido, respeitando os portões (08/12/2026).
- Compra avulsa fácil (Pix ou cartão) e assinatura em pacote de pedidos. A taxa do cartório nunca
  entra no pacote. Conta criada pelo e-mail, sem senha na compra: proposta nossa no desenho que ele
  aprovou, não pedido dele.
- Área do cliente própria e simples, nunca o `/app` cheio da OficialData.
- Vigia até a escritura lança em modo reserva (processos e protestos do vendedor + matrícula no
  início e na véspera) se o monitor registral do ONR não puder ser contratado. 08/12/2026: modo reserva
  confirmado ("sim"), o monitor fica como adicional futuro; avisos por e-mail e pelo WhatsApp da
  OficialData "por hora", até a Ficha ter número próprio; vendedor extra R$ 19, até 4.
- Os robôs do ONR que faltam (monitor registral, e-protocolo) são de outra frente.

## O que existe
- [x] 17/12/2026 — Relatórios e Consultas têm vitrines próprias. Meus pedidos mantém o Pix pendente e a opção de repetir consultas prontas.
- [x] 17/12/2026 — Sanções reúne os comprovantes da Ficha por fonte antes dos anexos, com horário de Brasília, resultado, link público e validação do relatório.

- [x] 17/12/2026 — Protestos, Dívidas e Sanções seguem sem UF na Ficha, como Processos. A gaveta indica “Consulta nacional”. A seleção de estado continua nas certidões.

- [x] 17/12/2026 — Dívidas e Sanções avulsas em Pessoas e no catálogo. Consultar abre o formulário com a pessoa da conta. A gaveta exibe marcas, prazo, documento mascarado e estimativa por UF e tipo. A confirmação usa a cotação do servidor. Os resultados aparecem por fonte na seção do tema. Correspondências de sanções pedem conferência de identidade.
- Dívidas prioriza PGFN e Cadin Nacional. Débitos federais continua uma certidão separada, oferecida como alternativa se a pesquisa estiver fora e a certidão disponível. Sem preço elegível, o atalho identifica o relatório. As opções da API ficam em cache por até uma hora na Ficha.

- [x] 17/12/2026 — Na pessoa, “Consultar” abre a avulsa e “Ver relatório” identifica a oferta do Posso comprar? quando não há avulsa. O topo da gaveta usa o ícone do catálogo.

- [x] Marca por host: `App\Support\Ficha\MarcaFicha` (lê `FICHA_URL`; vazio = desligada).
- [x] Páginas: início, `/produtos/{slug}` e `/certidoes` (`routes/ficha.php`,
  `SiteFichaController`, `resources/views/ficha/`, `public/css/ficha.css`).
- [x] `RestringeHostFicha`: no host da Ficha só responde a Ficha; `www.` vira 301. Todo erro
  (404, 405, 419, 429, 500, 503) sai com a cara da Ficha (`ErroFicha`, no `respond()` do
  `bootstrap/app.php`). Ícone próprio embutido na página.
- [x] `noindex` até `FICHA_INDEXAR=true`.
- [x] Visual da LP v1 do Felipe e redesenho do início, das seis fichas e das telas de conta (03/12/2026): ver "Visual" abaixo.
- [ ] Textos dos produtos para o Felipe aprovar. Prazo só com fonte: a duração do R2 nunca foi
  medida; o R4 levou ~2,4 min.
- [x] "Posso alugar?" (06/12/2026, Felipe: "fazer via api mesmo a fichadoimovel com a oficialdata"): o
  R4 do inquilino, com fiador opcional, pela API (`relatorio-inquilino`, [relatorios.md](../plataforma/api/relatorios.md)).
  Só no papel ficha (`MotorApi`; o `MotorInterno` recusa). Formulário: inquilino (nome, CPF ou CNPJ),
  estado do imóvel alugado, aluguel e a declaração "O inquilino autorizou esta análise para fins de
  locação."; "Fiador (opcional)" com nome, CPF ou CNPJ, nascimento e a matrícula do imóvel dele
  (partial `ficha/partials/imovel-campos`, o mesmo do Posso comprar?). Preço de vitrine: R$ 29 do
  inquilino PF; com fiador, + R$ 39 e a taxa do cartório da matrícula (`PrecosVitrine`). A área mostra
  o veredito do inquilino, o parecer do fiador e a garantia sugerida. Retenção de 6 meses apaga o
  inquilino (`pessoa`), o `fiador` e os motivos do fiador. Portão `FICHA_POSSO_ALUGAR` no ambiente da
  instalação da Ficha: `admin` (padrão) mostra e vende só ao admin logado na Ficha; `todos` abre a
  vitrine. Fechado, a página fica "Em breve" e pedir, cotar e pagar dão 404. A conta parceira é isenta
  (`api.relatorios.isentas`): a OficialData não cobra a Ficha, e o cartório sai do caixa dela com o
  teto diário. Matrícula do fiador em conferência: o admin recebe um aviso, o pedido segue acompanhado
  até a OficialData conciliar e avisa de novo se o valor voltar (devolver pelo Asaas) ou se a matrícula
  chegar tarde (mandar ao comprador pelo e-mail). Portão em `todos` desde 07/12/2026. Nenhum pedido pago ainda.
- [x] **Vigia até a escritura** (08/12/2026), R$ 49 + R$ 19 por vendedor a mais (até 4) + a matrícula do
  início e a da véspera, só o cartório. Desde 14/12/2026 acompanha também o outro dono e o cônjuge que a
  matrícula mostra (no começo e na véspera, sem custo) e relê o processo da penhora toda semana. Pedido pela API de relatórios (`modo=vigia`,
  `docs/plataforma/api/relatorios.md`); o `MotorInterno` recusa. Formulário com o mapa (`vigia_ufs`), até 4
  vendedores (nome e CPF ou CNPJ), data da escritura (de hoje + 3 a hoje + 60 dias) e celular opcional para o
  WhatsApp. Sem 7 dias de folga entre o início e a véspera, o cartório não aceita a mesma matrícula de novo:
  sai uma só. A área mostra "Vigiando até", a próxima consulta, as consultas (com o que não respondeu) e os
  avisos; `ficha:conferir-pedidos` lê o vigia de 15 em 15 minutos (`MINUTOS_VIGIA`) e manda um e-mail por
  aviso novo (`VigiaAlertaFichaNotification`, pelo `id`); vigiando não gera aviso de pedido parado. Portão
  `FICHA_VIGIA` (`admin` até o 1º pedido pago do Felipe).
- [x] **Endereço mais recente** (18/12/2026), R$ 9,90, sem cartório e sem estado: um CPF ou CNPJ, só pela Quod. Mostra o
  endereço de data mais nova na base ("Visto na base em"), os outros vistos até 90 dias antes e até 5 telefones. É dado
  pessoal de bureau, por isso:
  - 🔴 cotar e pagar exigem conta com e-mail confirmado e motivo (`DocumentosFicha::exigeLogin`); visitante vai para Entrar e
    volta ao pedido;
  - 🔴 o link `/pedidos/{token}` sozinho não abre a página, o andamento nem o PDF. Só a conta do pedido;
  - a tela, o PDF e o e-mail nunca dizem "endereço atual"; nome diferente na base avisa sem mostrar o outro nome; titular
    falecido e data com mais de 12 meses também avisam;
  - sem cadastro é resposta e cobra, e a página diz isso antes do pedido;
  - não entra em risco nem em "Sem apontamentos" da página da pessoa.
  Portão `FICHA_ENDERECO_RECENTE` (`admin` até o 1º pedido pago e a confirmação da Sollos sobre a revenda).
- [x] **Localizar pessoa** (18/12/2026, decisão do Felipe, que troca a de 17/12): `contatos-enderecos` (R$ 19,90),
  `endereco-completo` (Quod + localização, R$ 24,90, também atrás do portão acima) e `cpf-pelo-nome` (R$ 9,90).
  - 🔴 só a conta liberada vê, cota e paga. O admin libera e retira em Clientes, na ficha do titular, com motivo
    ("Liberar localizar pessoas"); fica no registro de ações. Quem não foi liberado recebe 404. Admin vê sempre.
  - 🔴 parentes nunca aparecem (a API não manda). A fonte também não data o endereço, e a tela não diz qual é o mais recente.
  - login confirmado, motivo, link fechado e cobrança de "sem cadastro" como no Endereço mais recente.
  - CPF pelo nome: um cartão por pessoa, com CPF, nascimento e "Copiar o CPF"; avisa que nome igual não é a mesma pessoa. Só o clique em “Criar ficha” cadastra a pessoa escolhida na conta do pedido. A retenção apaga os candidatos junto com os dados do pedido.
- [x] **Voltar ao pedido depois de criar a conta** (18/12/2026): o destino vai junto do link do e-mail (confirmar ou trocar a
  senha), então funciona também quando a pessoa abre o e-mail em outro aparelho. Só aceita endereço da área (`/app/...`).
- [x] **Kit da escritura** (07/12/2026), R$ 99 + cartório, R$ 29 por vendedor a mais (até 4): inteiro
  teor com fé pública, certidões de cada vendedor (CNDT, cível do TJ, cível federal, consulta nacional de
  protestos; no estado do imóvel e no de domicílio) e IPTU onde a prefeitura é atendida. Desde 14/12/2026
  também as certidões dos outros donos e dos cônjuges que a leitura do inteiro teor mostra (até 3, sem
  custo; o vendedor digitado a mais segue R$ 29), o processo de cada ônus judicial e quem ficou de fora;
  certidão de achado que não sai não gera devolução (não foi cobrada). Pedido pela API de
  relatórios (`modo=escritura` do R2 na OficialData, `docs/plataforma/api/relatorios.md`); o `MotorInterno`
  recusa. Formulário com **mapa dos estados** (`ficha/partials/mapa-escritura`): só acende a UF que o motor
  publica acesa em `escritura_ufs` (`GET /v1/relatorios/opcoes`); apagada diz "em breve" e é recusada no
  servidor. A UF acende só se a cível do TJ sai com nome, CPF e nascimento: SP, AL, RS, BA e GO ficam
  apagadas: o formulário pede só nome, CPF e nascimento (Felipe, 07/12/2026: não pedir gênero, RG ou mãe). A página
  do produto também só oferece UF acesa. Nascimento obrigatório para vendedor PF. A leitura da matrícula
  só confere vendedor × dono, sem custo a mais; o kit não tem semáforo. A área mostra as etapas Cartório,
  Conferência, Certidões do vendedor e Montagem e, pronto, "N de M documentos emitidos" com onde pedir o
  que faltou. Retenção de 6 meses apaga os vendedores e a lista de documentos. Portão
  `FICHA_KIT_ESCRITURA` (`admin` padrão, `todos` abre). Nenhum pedido pago ainda.
- [x] Compra avulsa do "Posso comprar?", atrás de `FICHA_COMPRA` (separada da vitrine): formulário,
  cotação, Pix e acompanhamento por token de 40 caracteres, sem login (`CompraFichaController`,
  `PedidoFichaService`, `CompradorFicha`, tabela `ficha_pedidos`, `ficha:conferir-pedidos` a cada
  minuto). Só Pix: contestação de cartão deixaria o emolumento no prejuízo.
- [x] Venda ligada em 03/12/2026. Itens da revisão de 01/12 que seguem abertos:
  - captcha (Turnstile) em `/cotar` e `/pagar`: o sistema não tem captcha público; precisa das chaves
    da Cloudflare;
  - ~~cliente no Asaas~~ feito em 03/12/2026: conta da Ficha tem cliente próprio, achado pela
    referência `user:{id}`, nunca pelo CPF digitado (o Asaas aceita CPF repetido, medido no sandbox);
  - `contato@fichadoimovel.com.br` e remetente do domínio com SPF e DKIM;
  - LGPD, resto: o pedido da Ficha apaga os dados do vendedor em 6 meses e o PDF sai pela retenção da
    OficialData, mas o CPF e o nome dele continuam em `relatorio_pedidos`, nos lotes e resultados das
    consultas, no cadastro de participante, na leitura e no PDF da matrícula e na descrição do débito.
    A política aprovada lá é "originais e trilha financeira permanecem"; mudar é decisão do Felipe;
  - um pedido real com OK do Felipe. Nenhum pedido pago foi feito.
- [x] Entrar com e-mail e senha, "Criar conta" e "Esqueci minha senha" (Felipe, 03/12/2026; troca o
  link sem senha de 01/12). A senha só vale com o e-mail confirmado pelo link de uso único (senão quem
  cadastrasse o e-mail de outra pessoa receberia os pedidos que ela fizesse sem conta); criar conta com
  e-mail que já existe não muda nada e responde igual; quem comprou sem conta cria a senha por
  "Esqueci minha senha"; convidado da equipe define a senha ao aceitar. Freio de 5 erros por e-mail.
- [x] Área logada, 1ª parte: entrar pelo link no e-mail, sem senha (Felipe, 01/12/2026; trocado em
  03/12, ver acima), e "Meus
  pedidos" (`AreaFichaController`, `LoginFicha`). Link assinado de 30 min e uso único (nonce no
  cache); a tela responde igual para qualquer e-mail; só conta nascida na Ficha, ativa e não admin
  recebe link; sessão só no host da Ficha. Abrir o link só mostra "Entrar como": o login é no clique
  (POST com CSRF), porque antivírus de e-mail abre links sozinho. Comprador da Ficha não ganha cadastro
  de empresa própria (o documento da compra não é conferido). Liga com `FICHA_COMPRA`.
  Pendente, menor: teto diário de links por e-mail, tempo de resposta igual para e-mail com e sem conta.
- [x] Nome e plano da conta no acesso a Meu perfil pelo menu.
- [x] Perfil com edição de nome, saldo no menu e busca administrativa com filtros e paginação.
- [x] Plano e crédito sem o formulário e a prévia da marca do PDF.
- [x] Perfil com marca da imobiliária, prévia do PDF e edição exclusiva do titular.
- [x] Todas as abas da área logada herdam do layout a largura e as margens responsivas.
- [x] Equipe do plano (02/12/2026): ver "Equipe" abaixo.
- [x] Documentos avulsos do ONR à venda (03/12/2026, Felipe: "todas as consultas do ONR fora dos relatórios, com o
  preço do Gratuito da OficialData"): matrícula, inteiro teor e pesquisa prévia em `/documentos/{slug}/pedir`; os demais
  aparecem "Em breve" em `/certidoes`, sem botão. Catálogo em `App\Support\Ficha\DocumentosFicha`; pedido com
  `produto = documento-{slug}` e `dados.tipo = documento`; motor pela API de documentos
  ([relatorios.md](../plataforma/api/relatorios.md), seção Documentos). Preço = taxa do Gratuito (29,90 / 29,90 / 39,90)
  + execução de R$ 0,48 na matrícula e no inteiro teor + cartório; o plano desconta só a taxa. Quem pede a matrícula ou a
  certidão é o dono da conta ou, sem documento na conta, quem preenche o formulário (o Pix usa o mesmo documento).
  No papel `oficialdata` o documento recusa antes do Pix.
- [x] Certidão de IPTU avulsa à venda (07/12/2026, Felipe: "pode por por 7,90"): `/documentos/certidao-iptu/pedir`,
  cidade da lista da API, inscrição do carnê e o dono do imóvel (`proprietario`, que a retenção apaga). Preço fechado,
  sem cartório nem desconto de plano; o recibo e os cartões não falam em cartório. Sai pela prefeitura em minutos.
- [x] Certidões por tipo do RI Digital (F2, 03/12/2026): ônus e alienações, propriedade e "Outras certidões do imóvel"
  (as demais abertas em `CertidoesRiTipo`; quesitos e negativa de penhor seguem fechadas). R$ 39,90 + cartório, sem
  execução. O formulário pede estado, cidade e cartório (rol do ONR lido no próprio código, `/documentos/cartorios/{uf}`),
  a forma de pedir e os campos dela (`public/js/ficha-certidao.js`) e a finalidade. "Ver o valor exato" abre a cotação
  no robô e a tela pergunta de novo a cada 3 s (`/documentos/{slug}/cotacao/{id}`) até o preço; o pedido guarda a
  cotação e a OficialData confirma sem débito, ou cota de novo se ela venceu. Só cartório de preço tabelado; o que
  orça depois responde que ainda não vendemos por aqui. Os campos da certidão (podem ter CPF e nome de terceiros)
  saem na retenção de 6 meses.
- [x] "Quem foi dono antes", a cadeia dominial (F3, 03/12/2026): R$ 59,90 + R$ 0,48 + o emolumento que o cartório orçar,
  o plano desconta só a taxa. Sem preço antes do pedido: "Pedir o orçamento (grátis)" cria o pedido sem Pix
  (`aguardando_orcamento`) e manda à OficialData; o cartório informa o valor em até 3 dias úteis e o `conferir` traz o
  orçamento (`orcado`, e-mail ao cliente). O cliente aprova em até 2 dias com "Aprovar e pagar" na ficha do pedido
  (`POST /pedidos/{token}/aprovar`): crédito e saldo da conta primeiro, o resto em Pix; pago, a Ficha aprova do lado de
  lá. Vencido sem aprovação ou cancelado no cartório: expira sem cobrança. A quitação no RI Digital nunca foi medida: o
  primeiro pedido pago é a medição.
- [x] Pesquisa qualificada (F4, 04/12/2026): R$ 29,90 + o valor dos cartórios, sem execução, o plano desconta só a
  taxa. A pessoa (nome, CPF ou CNPJ, finalidade), o estado, a cidade e os cartórios (caixas, até 30, do rol no código);
  "Ver o valor exato" cota no robô como a F2 e o Pix pago envia. A pessoa fica em `pessoa` (a retenção apaga), a cidade
  e os cartórios em `qualificada`. 🔴 A resposta dos cartórios ainda não é lida pelo sistema, nem na OficialData: o
  pedido protocolado fica em produção ("os cartórios respondem em até 5 dias úteis"). Felipe, 04/12/2026: vende-se já
  e a entrega se decide no primeiro pedido real.
- [x] Pesquisa prévia no Brasil inteiro (09/12/2026, Felipe: "fichadoimovel tem que vender todas também"): a pessoa
  (nome, CPF ou CNPJ, finalidade) e os estados marcados (caixas com o cartório de cada um); R$ 29,90 uma vez + o cartório de
  cada estado, o plano desconta só a taxa. Preço na hora; o Pix pago envia à API (`/v1/documentos/pesquisa-nacional`), que
  devolve um PDF só com os estados prontos. Estado que não saiu devolve o cartório dele inteiro (`devolvido_cartorio`).
  A pessoa fica em `pessoa` (a retenção apaga), os estados em `ufs`.
- [x] Monitor da matrícula avulso (09/12/2026, Felipe: "os dois, vender sozinho e junto"): o imóvel (estado do mapa do
  monitor, cidade e cartório do rol, matrícula); "Ver o valor exato" cota o período no robô como a certidão por tipo
  (R$ 39,90 + cartório, o plano desconta só a taxa); o Pix pago envia à API. Sem PDF: a área mostra "Acompanhando até
  dd/mm" e, no fim, "Mudou" (o cartório registrou um ato novo) ou "Sem mudança", com um e-mail ao cliente
  (`MonitorFichaEncerradoNotification`). Semanas acompanhando não disparam o aviso de pedido parado.
- [x] Monitor junto do Vigia (09/12/2026, Felipe: opcional, "pode" pelo preço do avulso): o Vigia em andamento, com o
  imóvel num estado do mapa do monitor, mostra "Incluir o monitor do cartório", que abre o pedido do monitor já preenchido
  (`?uf&municipio&cartorio&matricula&vigia={token}`; `ficha-monitor.js` escolhe cidade e cartório). O monitor fica ligado
  ao vigia (`dados.vigia`) e o Vigia passa a mostrar a situação dele. Pago à parte, num Pix próprio. A página do Vigia
  cita o opcional.
- [x] Registro da escritura no cartório, o e-Protocolo (09/12/2026): o cartório (estado da versão do e-Protocolo, cidade,
  cartório), o serviço, o tipo e a data do título, o PDF (sobe na hora pela API de anexos da OficialData,
  `/documentos/protocolo-eletronico/titulo`), as partes (linhas que se acrescentam) e o tabelionato só na escritura
  pública. "Ver o valor exato" cota a prenotação no robô (R$ 59,90 + prenotação, o plano desconta só a taxa); o Pix pago
  envia. Sem PDF de entrega: a área mostra "No cartório", "Exigência", "Custas a pagar" ou "Devolvido" (cada uma avisa o
  cliente e a equipe uma vez, `EProtocoloFichaNotification` + `PedidoFichaAtencaoAdmin`) e, no fim, "Registrado" ou
  "Encerrado". Exigência e custas a equipe resolve com o cliente pelo e-mail do pedido. Com isso a Ficha vende todos os
  produtos do ONR, menos a CNIB.
- [x] Desconto do plano crescente: Entrada 10%, Corretor 15%, Imobiliária 20%, Rede 25% (Felipe, 03/12/2026; era
  10/10/15/20). Vale em todo pedido; o comando citado nesta etapa usava o antigo app-ficha. Para uma instalação nova, seguir o README da Ficha.
- [ ] Área do cliente, resto (Clientes; Vigias com o vigia), produtos compostos novos e lançamento
  (DNS, TLS, remetente de e-mail, robots e sitemap).

## Visual (redesenho de 03/12/2026)

Nasceu da LP que o Felipe fez no Lovable (LP v1) e foi redesenhado com ele em 03/12/2026. Verde escuro,
Manrope, e duas marcas próprias: o **carimbo** do resultado e o **verde-limão como marca-texto**. Tudo em
`public/css/ficha.css`, sem build.

- **Início:** escolha (comprar, vender, achar imóveis) + estado (rótulo visível, muda com a escolha) +
  botão com a AÇÃO ("Conferir este imóvel", "Buscar imóveis"), nunca com o preço; o total vem logo embaixo,
  em destaque, com a composição ao lado (`data-preco="cta-total"` e `"linha"`). O bloco `.fi-cta` (início e
  páginas de produto) fica escuro nos dois temas e o limão é só do botão (05/12). Formulário GET:
  com a venda ligada e o estado escolhido, `/?ficha=x&uf=SP` vai direto a `/produtos/x/pedir?uf=SP`.
  A troca da ficha de exemplo é só CSS (`:has`). Ordem da home (Felipe, 05/12): abertura com CTA,
  "O que você pode consultar?", "Como funciona", para quem, planos, dúvidas e fecho.
- **"O que você pode consultar?":** mesmo desenho do "Você poderá consultar" da OficialData, nas cores da
  Ficha: 3 cards (Relatórios, Avulsos, Em breve) com frase "Ideal para…" e lista com check; os itens
  continuam links. Em 3 colunas, subgrid alinha cabeçalho, frase e lista entre os cards.
- **Termos, privacidade e "Conheça a OficialData"** (05/12): apontam para o site da OficialData por
  `MarcaFicha::urlOficialData()`. Nunca `Marca::url()` em tela da Ficha: no contêiner dela o APP_URL é
  o domínio da Ficha, e os links davam 404 (inclusive no "Li e aceito os termos" do pagamento).
- **Topo fixo** (05/12): `.fi-topo` em `position: sticky`, translúcido com desfoque, em todas as páginas
  públicas; `scroll-padding-top` (84 px, 72 px no celular) faz as âncoras do menu pararem abaixo dele.
- **Páginas das fichas:** uma view só (`ficha/produto.blade.php`); conteúdo em
  `App\Support\Ficha\PaginaFicha`. O miolo é o documento do cartório ao lado da tradução da ficha
  (a vigia usa uma linha do tempo). Trechos de documento são inventados e a página diz isso.
- **Preço na vitrine:** `App\Support\Ficha\PrecosVitrine` + `public/js/ficha-precos.js`. É estimativa:
  a matrícula usa a MAIOR taxa medida no estado (`EmolumentosOnr`), a busca usa o preço por estado do
  próprio R3. Quem cobra é a cotação do pedido, mostrada antes do Pix. Com a venda desligada não há preço.
- **Só promete o que o pedido entrega** (conferido no código em 03/12): um vendedor por pedido
  (`PedidoFichaService::dadosR2`), sem SQL de São Paulo (logo, sem tombamento e desapropriação),
  financiamento aberto é amarelo (`SemaforoImovel`), e a página da ficha não manda comprar em "Documentos avulsos".
  Quando um desses mudar, atualizar `PaginaFicha` e o teste "a página não promete".
- **Entrar, criar conta, senha e confirmação:** janela inteira (`telaCheia`), sem topo nem rodapé. Duas
  metades iguais com o conteúdo centrado em cada uma (Felipe, 03/12: a coluna fixa de 600 px deixava o
  formulário espremido à direita e o exemplo colado à esquerda em monitor largo).
- **Botão de tema** (`ficha/partials/tema.blade.php`): no topo, no menu do celular e nas telas de conta.
  Grava em `localStorage` `oficialdata-theme`; sem escolha, segue o sistema. A troca
  revela o tema a partir do botão em 400 ms. Com movimento reduzido ou sem suporte a View Transitions, é imediata.
- **Fontes:** Manrope e Courier Prime (só nos trechos de documento) hospedadas em `public/css/fonts/`,
  licença OFL ao lado. É exceção da marca: a OficialData segue em Inter.
- **Cores em hex**, claro e escuro por variável (`--fi-*`); situação por `fi-tom--*`. Piso de 14 px.
- **Com a venda desligada**, a página avisa que os pedidos não estão abertos e nenhum link leva a
  `/planos`, `/entrar` ou `/pedir`.
- Ícones do Lucide (ISC) em `ficha/partials/icone.blade.php`. No PDF, o cabeçalho da Ficha é o logo inteiro
  (`MarcaPdf`, abaixo); o miolo do PDF é o modelo comum.
- Desenho de referência (canvas privado): https://claude.ai/artifact/7cu1nEVQh4tzDegEu8uquS

### Marca (05/12/2026)

Felipe escolheu o logo "Pingo" entre três propostas e aprovou o kit (canvas privado
https://claude.ai/artifact/UqDfDJ5Nd9BSZu5z7SRDFV, com logo, favicon, banner e Instagram).

- **Logo:** "ficha" num marca-texto limão levemente inclinado, com o pingo do i virado telhado, e "do imóvel" ao
  lado. Texto em curvas, gerado da Bricolage Grotesque (OFL) por `scripts/marca/gerar-logo-ficha.cjs`: a fonte não é
  servida, então o logo não depende dela. Na página é SVG inline (`ficha/partials/logo.blade.php`, classe `.fi-logo`,
  medido pela altura); "do imóvel" usa `currentColor`, por isso o mesmo vetor serve no claro, no escuro e no rodapé.
  Arquivos-mestre em `public/binary_files/logo/ficha-logo-claro.svg`, `ficha-logo-escuro.svg` e `ficha-simbolo.svg`.
- **Favicon:** o símbolo ("fi" com o telhado no quadrado limão), embutido em data URI no `ficha/layout.blade.php`.
- **Slogan:** `MarcaFicha::LEMA` = "Antes da chave, a ficha." (era "Informação que aproxima"). Sob o logo no rodapé.
- **Prévia do link (WhatsApp, X):** `public/images/ficha/compartilhar.png`, 1200 x 630, com a ficha de exemplo ao
  lado do slogan. `og:image` com `?v=` do arquivo (o WhatsApp guarda a prévia em cache) e
  `twitter:card = summary_large_image`. Manter abaixo de 300 KB: acima disso o WhatsApp pode não mostrar.
  Refazer: `scripts/marca/gerar-pecas-ficha.py`, que também exporta post, story, foto de perfil e capas de destaque
  do Instagram (cópias em `assets-privados/marca-ficha/`, fora do git).
- **PDF:** `MarcaPdf::ficha()` leva o logo inteiro em PNG (`ficha-logo.png`, 465 x 112, desenhado a 116 x 28) no
  lugar da caixa com símbolo; o nome fica no `alt`. O ramo da OficialData não mudou. `PdfReport` guarda o PNG por
  processo: trocar o arquivo exige reiniciar os workers.

### Área logada (refeita em 03/12/2026)

Felipe achou a área "ruim" e aprovou o protótipo navegável (canvas privado
https://claude.ai/artifact/Fk9neeMPg3VPpYFV74z7yt). Casca própria: menu lateral com fundo liso no tema da conta no computador,
topo e barra embaixo no celular (`ficha/partials/area-menu.blade.php`, ligada por `$area` no layout).
CSS em `public/css/ficha-area.css`, JS em `public/js/ficha-area.js`. O que cada tela mostra vem de
`App\Support\Ficha\AreaFicha`, que só LÊ o que o pedido e o relatório já guardam.

O layout centraliza o conteúdo de todas as abas em até 72 rem, com 16 px de margem lateral no celular.
Novas abas usam o mesmo contêiner. Cada tela organiza suas colunas dentro dele.

**Carregamento e velocidade (14/12/2026).** Os desenhos ficam em
`ficha/partials/esqueletos.blade.php`. Uma página nova usa o formulário genérico até ganhar seu
template e uma entrada em `qual()` de `ficha-esqueleto.js`. O `<h1>` de cada desenho de página
deve coincidir com o da página real, como verifica `EsqueletoFichaTest`. O atributo
`data-sem-esqueleto` desliga o efeito no link ou grupo. A pré-busca fica em
`ficha/partials/pre-busca.blade.php` e começa só no clique na área logada. As fontes têm `?v=1`.

- **Relatórios, Consultas e Meus pedidos** (17/12/2026, desenho aprovado pelo Felipe): o que se vende tem duas telas, e o
  histórico, a sua. `/app` decide a entrada: quem nunca pediu cai em Relatórios; quem já pediu, em Meus pedidos.
  - **Relatórios** (`/app/relatorios`): um card por relatório, com a situação do cliente, a miniatura do resultado
    (`partials/cena-relatorio`), quatro itens conferidos, os órgãos e o preço. Textos e ordem em `VitrineRelatorios`. Os links usam
    `MarcaFicha::RELATORIOS` (`?ver=todos`): até 17/12 esse endereço respondia 301, e o navegador de quem passou guardou o desvio.
  - **Consultas** (`/app/consultas`): certidões, matrícula e pesquisas em três grupos (Do imóvel, Da pessoa, Imóveis da pessoa),
    com nome curto e frase em `VitrineConsultas`. A folha abre a gaveta com o resumo e, em "Pedir", o formulário. Recebe `?pessoa=`,
    e aí o grupo Da pessoa vem primeiro. O pedido de cada uma segue em `/app/certidoes/{slug}/pedir`; `/app/certidoes` redireciona.
  - **Meus pedidos** (`/app/pedidos`): a faixa limão do que espera o cliente (Pix, orçamento) e o histórico com busca e filtros.
    O relatório pronto já diz o resultado na lista (`AreaFicha::situacao()`).
  - 🔴 **Todos os cards têm o mesmo tamanho e a mesma largura, no celular e no computador.** Em Consultas a área do nome e da
    frase é fixa no CSS, por isso há limite de letras (`NOME_MAX`, `FRASE_MAX`); documento novo à venda exige uma linha em
    `VitrineConsultas::CARDS`. `VitrineFichaTest` cobra os limites, e `tests/Frontend/ficha-cards-iguais.test.mjs` mede no navegador.
- **Um pedido, um endereço** (`/app/pedido/{codigo}`): o código são os 12 primeiros caracteres do token, buscados só dentro da
  conta. É o mesmo endereço no Pix, no processamento e no resultado, e a tela troca sozinha. Sem conta, o link do e-mail
  continua em `/pedidos/{token}`, com as mesmas telas; o dono que o abre logado cai no endereço curto. Os endereços antigos com
  token (`/app/relatorios/{token}`, `/app/pedidos/{token}`) redirecionam.
- **Telas do pedido** (`App\Support\Ficha\PedidoTela`): processando por família (`relatorio`, `kit`, `locacao`, `bens`, `processos`,
  `certidao`, `cartorio`, `leitura`) e resultado por produto (`compra`, `anunciar`, `matricula`, `pessoa`, `bens`, `kit`, `locacao`,
  `certidao`). O molde fica em `resources/views/ficha/telas/*.blade.php`, a lógica em `public/js/ficha-telas/*.js`, o motor que desenha
  em `public/js/ficha-tela.js` e as cores dos dois temas em `public/css/ficha-tela.css`. Por baixo fica sempre a ficha simples
  (`ficha/area/ficha.blade.php`): é ela que aparece sem JavaScript, se a tela falhar, nos estados sem tela própria (Pix, orçamento,
  vigia, monitor, registro, atenção, expirado, apagado) e em pedido antigo, que não tem os dados novos.
- **Ao vivo:** a página pergunta `GET /pedidos/{token}/andamento` a cada 4 s. `PedidoFichaService::andamento` lê o `andamento` da
  OficialData com cache de 4 s e, se o resultado já chegou, acompanha o pedido na hora (trava por pedido, a mesma da tarefa de cada
  minuto). A tela só mostra o que de fato rodou: enquanto roda, quantas consultas responderam; a resposta de cada pergunta
  aparece na chegada.
- **O que a tela não afirma:** a busca por documento não diz quem cobra e quem é cobrado; registro de imóvel é pista até a
  matrícula confirmar; validade só do inteiro teor (30 dias) e da CNDT (180); "nada consta" só quando a fonte respondeu.
- **Conferir o desenho:** `scripts/agente/container php tests/Frontend/fixtures/ficha-telas.php > telas.json` gera o HTML de todas as
  telas com dados inventados, para fotografar em claro, escuro e celular.
- **Ficha pronta:** carimbo pela cor do `semaforo` do relatório (busca de bens: faixa do
  `TermometroBens`), motivos = `achados.semaforo.gatilhos`, e a lista de antes de assinar =
  `MontarRelatorioImovel::checklist()`, a mesma do PDF: o item do IPTU sai com a certidão negativa
  (`achados.iptu_negativa`; na compra vermelha, "leve a um advogado" vem antes).
  O que a pessoa marca fica em `ficha_pedidos.dados.feitos` (`POST /pedidos/{token}/feito`, só ficha
  pronta), para a equipe toda ver. Sem migration.
- **Em produção:** as quatro etapas do relatório (`rotulosEtapas()`), a atual pelo `etapa`.
- **Nova ficha** (`/produtos/{x}/pedir`, uma view para as três): logado, dentro da área; sem conta, no
  site. A matrícula de exemplo acende o campo que a pessoa preenche. O recibo começa como
  **estimativa** (preço de vitrine, desconto do plano, crédito e saldo) e vira **valor exato** com a
  cotação; mudar um campo volta à estimativa.
- **Plano e crédito:** frase com quantas fichas o crédito ainda paga, régua com um pedaço por ficha paga
  com o crédito desde o último crédito do plano, e o extrato (`credit_transactions`: `valor_campanha` é a
  parte do crédito). O extrato mostra o pedido pela matrícula, nunca a descrição do lançamento, que
  traz o CPF do vendedor.
- **Equipe:** quanto cada pessoa pediu no mês (pedidos da conta por `autor_user_id`, sem o Pix vencido).
- **Papel ficha** (relatório em outro banco): `GET /v1/relatorios/{protocolo}` traz `etapa` e, pronto,
  `resultado`; `PedidoFichaService::guardarAndamento` grava em `dados.motor`, e `AreaFicha::relatorio()` lê
  do relatório local ou dali. `motor` e `feitos` ficam fora da comparação do duplo clique. A retenção de 6
  meses apaga também os motivos, que podem citar o vendedor pelo nome.
- **Na tela, CPF e CNPJ de terceiro não aparecem** (`semDocumento`). O nome do vendedor pode aparecer num
  motivo, como no PDF que o mesmo link baixa.
- **Meu perfil** (`/app/perfil`): nome e sobrenome da própria pessoa, e-mail de acesso e link para trocar a senha. Em “Sua marca no PDF”, o titular configura nome, contato e logo. A equipe vê a prévia. O nome no rodapé do menu (no topo no celular) abre o perfil e mostra embaixo o plano vigente do titular ou “Sem assinatura”. O menu mostra o saldo da conta mesmo quando zerado e discrimina o crédito do plano.
- **Continuar com Google** (10/12/2026, ideia de um amigo do Felipe: "muita gente nem preenche"): botão
  oficial do Google (Google Identity Services) no topo de `/entrar` e `/criar-conta`, com "ou com e-mail"
  embaixo (`ficha/partials/google.blade.php`). O token volta para a página e sai num POST normal para
  `/entrar/google` com o CSRF nosso; `GoogleFicha::verificar` o confere no `tokeninfo` do Google (`aud` =
  nosso client id, emissor Google, não vencido, **e-mail confirmado pelo Google**). Sem pacote novo na
  imagem e sem chave secreta. E-mail novo vira conta da Ficha já confirmada
  (`CompradorFicha::cadastrarPeloGoogle`, com aceite registrado como no cadastro; a frase "Ao continuar
  com o Google, você aceita os termos" fica sob o botão); e-mail de conta da Ficha entra nela e a
  confirma; conta da OficialData, bloqueada ou admin fora do papel ficha recebe a mesma recusa de token
  ruim. Sem `FICHA_GOOGLE_CLIENT_ID` o botão some e a rota dá 404.

## Admin

- [x] PR 1, `/app/admin`. Área própria com o atalho **Admin** no menu da conta, disponível ao admin da Ficha com a compra habilitada. **Hoje** mostra vendas e Pix do dia de São Paulo, pedidos em produção, contas novas e pendências operacionais. Pedidos esperando o cliente ficam em uma fila distinta e não entram no selo.
- **Pedidos** (`/app/admin/pedidos`) filtra por situação, produto e período e busca número, matrícula, e-mail do dono ou autor, token e protocolo. A lista pagina de 25 em 25. O detalhe apresenta histórico, CPF/CNPJ de terceiros mascarados, acompanhamento e download autenticado de PDF dentro do prazo. Eventos históricos sem data própria aparecem como "Data indisponível".
- O detalhe permite reenviar à OficialData, conferir, devolver ao saldo, reenviar aviso de pronto, resolver pendência e registrar nota. Cada ação registra o admin e o ID do pedido em `admin_action_logs`. A devolução usa o débito do pedido no extrato, limita-se ao restante sob bloqueio de linha e grava o log na mesma transação. Resolver mantém a decisão em `dados.admin` enquanto a situação coincide.
- [x] PR 2, **Clientes** (`/app/admin/clientes`). Busca por nome, e-mail e CPF/CNPJ, com filtros por plano vigente, saldo, ausência de pedido e bloqueio. Cada membro aparece abaixo do titular. A coluna Pago soma o valor líquido de devoluções dos pedidos pagos da conta.
- O detalhe do cliente mostra saldo disponível, crédito e prazo do plano, equipe, convites abertos, pedidos, os últimos 50 lançamentos e o histórico de ações. O admin pode adicionar de R$ 0,01 a R$ 1.000,00 ao saldo do titular, mandar o link de senha da Ficha, bloquear ou desbloquear acesso e registrar nota. Crédito, bloqueio e desbloqueio registram motivo.
- A origem usa as UTMs existentes. Contas novas criadas pelo Google gravam `origem_utm.cadastro = google` para o rótulo **Google (login)** na ausência de UTMs. A atribuição se soma a essa chave no cadastro via Google.
- O alerta de atenção abre o pedido diretamente no admin. **Vendas** exclui os pedidos expirados e os marcados em atenção pelo Pix tardio que ficou no saldo.
- [x] PR 3, **Origem** (`/app/admin/origem`). O site guarda por 30 dias o primeiro toque com UTM, clique de anúncio ou origem externa. O formulário envia um campo opcional, saneado por `OrigemUtm`. Uma conta nova recebe a atribuição e preserva `cadastro: google`. Pedidos novos guardam a origem em `dados.origem`, fora da comparação de duplicidade e dos dados enviados ao motor.
- O painel agrupa pela fonte e campanha. Para pedidos sem atribuição própria, lê a do titular. **Contas** usa a data do cadastro. **Pix gerados** usa a criação da cobrança. **Pix pagos** conta as cobranças desse grupo creditadas. **Receita estimada** usa a data de pagamento dos pedidos vendidos e desconta emolumento e devolução. As janelas são de São Paulo.
- **Desistiram** lista pedidos expirados cujo Pix foi gerado no período e segue sem crédito. O filtro considera compras válidas do titular com pedido criado depois, mesmo fora do período exibido. O botão copia o e-mail.

- [x] PR 4, **Dinheiro** (`/app/admin/dinheiro`). Recebido soma `mercado_pago_payments.valor` pela data de `credited_at`: Pix avulsos ligados a um pedido e cobranças Asaas do tipo `subscription` cujo `pacote` é um dos planos da Ficha, sempre de contas da Ficha. A confirmação do plano grava `credited_at` na primeira aprovação. Cobranças históricas sem a data ficam fora. O crédito concedido e o valor dos pedidos pagos com saldo ficam fora do caixa recebido.
- **Cartório** soma os emolumentos das vendas pela data de pagamento. **Devolvido** soma as transações `relatorio_refund` cuja origem é um pedido da Ficha, pela data do lançamento. O líquido é estimado e a tabela por produto usa apenas a receita em Pix atribuível aos pedidos. O saldo atual separa dinheiro e crédito de plano. Períodos e barras diárias seguem São Paulo.
- **Sistema** (`/app/admin/sistema`) verifica a API pelo `GET /v1/token` gratuito, o arquivo de batimento de `saude:batimento-scheduler`, os jobs pendentes e as falhas das últimas 24 h, a configuração de recebimento do Asaas e os portões do produto. Cada resultado é cacheado por 60 s. A chamada HTTP e a consulta da fila têm teto de 3 s.
- `ficha:resumo-admin` roda às 08:00 de São Paulo na agenda da Ficha. Envia a venda, os Pix gerados e creditados e os cadastros de ontem com o total atual de **Precisa de você** e link ao admin. Sem vendas, contas novas ou itens na fila, não envia.

- [x] PR 5a. A OficialData publica a [saúde dos relatórios e documentos do parceiro](../plataforma/api/relatorios.md#saúde-das-fontes).
- **Fontes** (`/app/admin/fontes`, PR 5b) lê essa rota (`AdminFontesFicha`, teto de 3 s, cache de 60 s, última leitura boa guardada para quando a API cair). Cada produto à venda aparece com o pior status dos produtos da API que ele usa, as fontes com problema, para quem não sai (`fora_para`) e os pedidos parados dele na fila. Embaixo, as fontes com problema (todas em "Mostrar todas"), com situação, desde, chamadas das últimas 24 h, tempo típico e em quais produtos entram. Produto fora acende uma faixa no Hoje, um ponto no menu (só pelo cache, sem chamar a API em toda página) e a linha "Produtos com fonte fora" no resumo das 08:00. A Ficha só lê: o status se muda no admin de integrações da OficialData.

## Separação do código (19/12/2026)

- [x] No host, /var/www/html é a pasta pai. A OficialData fica em /var/www/html/oficialdata e a Ficha em /var/www/html/fichadoimovel. Cada checkout tem seu próprio Git. Dentro dos contêineres PHP o caminho continua /var/www/html.
- Use /var/www/html/oficialdata/scripts/agente/nova-tarefa para o trabalho na OficialData. Em branches antigas que ainda usam a pasta anterior, execute /var/www/html/oficialdata/scripts/agente/pest dentro da worktree. O deploy da OficialData é /var/www/html/oficialdata/scripts/deploy/puxar. Para a Ficha, siga o README do repositório próprio.

- [x] A [aplicação independente](https://github.com/felipe-daige/fichadoimovel/pull/1) parte da revisão 44ec5c3e8. Cada repositório tem seu próprio Composer, Docker, testes, documentação e arquivos de trabalho.
- [x] Em 19/12/2026, tráfego, worker e agenda passaram a /var/www/html/fichadoimovel. A Ficha roda em imagem própria e usa a API para relatórios. Os três serviços do perfil ficha-legado estão parados, com reinício desativado. [Roteiro de reversão](https://github.com/felipe-daige/fichadoimovel/blob/main/docs/produtos/ficha-do-imovel.md#virada-na-vps-atual).
- [ ] Depois da estabilização, retirar os três serviços antigos do Compose, o tratamento de deploy, o frontend, as rotas e demais componentes exclusivos desta marca na origem. Preservar os contratos de API, a segregação do Asaas e a compatibilidade dos registros históricos.

Desenvolver a Ficha em worktrees de felipe-daige/fichadoimovel. A ferramenta scripts/deploy/conferir-extracao-ficha serviu para conferir a extração inicial. Mudanças futuras na aplicação seguem pelo repositório próprio.

O primeiro ensaio da imagem independente usou PostgreSQL temporário, HTTP simulado para provedores e nenhuma credencial real. Passaram 634 testes e o smoke HTTP com a imagem sem dependências de desenvolvimento. Antes da virada foram ensaiadas restauração do backup cifrado e reversão. Após a virada foram conferidos os saldos, os pedidos e nove PDFs. Nenhuma cobrança real de teste.

## Ativação inicial de 01/12/2026 (histórico)


Até a separação de banco em 03/12, a Ficha usava o contêiner `app-ficha` com o mesmo código e banco. O
`FICHA_URL` mora só no `environment` dele, então ligar a vitrine não mexe no `.env` nem recria o
`app` da OficialData. O `puxar` refaz config e rotas também nele.

1. DNS: registro A de `fichadoimovel.com.br` e do `www` para o IP da produção, na Cloudflare em
   **DNS-only** (nuvem cinza): com o proxy, o Let's Encrypt não emite o certificado.
2. Conferir `migrate:status` sem pendência: o entrypoint roda `migrate --force` em produção.
3. `docker compose up -d --no-deps app-ficha` (cria só ele; o Traefik lê os rótulos e pede o cert).
4. Smoke: `/` é a Ficha, `/login` e `/app/dashboard` dão 404 da Ficha, `www` dá 301.
5. Venda: tabela `ficha_pedidos` à mão (DDL no PR #93, mais
   `ALTER TABLE ficha_pedidos ADD COLUMN IF NOT EXISTS autor_user_id bigint NULL REFERENCES users(id) ON DELETE SET NULL;`
   da equipe), os quatro planos com
   `php artisan planos:semear ficha_entrada ficha_corretor ficha_imobiliaria ficha_rede` (como
   `www-data`, no `app`), `FICHA_URL` e `FICHA_COMPRA=true` também no
   `.env` (o webhook do Asaas, o scheduler e os e-mails rodam em app, worker e scheduler), depois
   `config:cache` e `route:cache` nos contêineres PHP e `queue:restart` conferindo o PID.
6. Lançamento: `FICHA_INDEXAR=true` no `app-ficha`.
7. Continuar com Google: cliente OAuth do tipo Web no Google Cloud (projeto "Ficha do Imovel", tela de
   permissão Externa e **publicada**, sem logo para não cair em verificação, origem JavaScript
   `https://fichadoimovel.com.br`). Só o ID do cliente entra: acrescentar
   `FICHA_GOOGLE_CLIENT_ID=<id>.apps.googleusercontent.com` ao fim do `.env.ficha` com `>>` (mantém o
   inode do bind de arquivo; editor que regrava troca o inode e o contêiner não vê), depois
   `config:cache` como `www-data` no `app-ficha`. Conferir o botão em `/entrar`.

🔴 **Nada de `asset()` nas views da Ficha.** O `.env` de produção tem
`ASSET_URL=https://oficialdata.com.br`: todo `asset()` aponta para o domínio da OficialData, e a
fonte pedida de outro domínio cai no bloqueio de CORS do navegador. As views usam
`MarcaFicha::url()`; o teste `SiteFichaTest` ("carrega CSS, fonte e tema do próprio host") pega a
regressão.

## Instalação de 03/12/2026 · histórico encerrado em 19/12/2026

> Os passos até a seção de compra avulsa descrevem a fase anterior. Não os execute como recuperação. O endereço atual da API é `https://oficialdata.com.br`. A Ficha usa o próprio `.env`, PostgreSQL e Compose. Veja o [procedimento vigente](https://github.com/felipe-daige/fichadoimovel/blob/main/docs/produtos/ficha-do-imovel.md#postgresql-próprio).

Decisão do Felipe (03/12/2026): a Ficha terá banco, contêineres e configuração próprios, pronta para ir
para outra VPS, com o mesmo código e os relatórios só pela API da OficialData
([relatorios.md](../plataforma/api/relatorios.md)), sem pagar nada a ela. Com `APP_PAPEL=ficha`:

- só o endereço da Ficha responde, e só os caminhos dela mais `api/asaas/webhook` (`RestringeHostFicha`);
- a agenda é `routes/console_ficha.php`, e nada da OficialData roda contra o banco dela;
- toda referência no Asaas leva `ficha:` (`PrefixoReferencia`): a conta do Asaas é a mesma e os ids dos
  dois bancos repetem;
- admin (`is_admin`) entra com senha e tem o atalho **Admin** (`/app/admin`).

- os relatórios saem pela API (`MotorApi`, o único ponto que fala com ela, `OFICIALDATA_API_URL` e
  `OFICIALDATA_API_TOKEN`): a Ficha debita o cliente no banco dela e manda o pedido com a referência
  `ficha-{id}`; API fora do ar só espera e o `ficha:conferir-pedidos` reenvia; recusa definitiva devolve e
  pede atenção; pronto baixa o PDF para o disco da Ficha; o que a OficialData devolveria volta ao cliente.

Com o padrão (`oficialdata`), o `MotorInterno` faz tudo como antes.

### Virada para a instalação própria (feita em 03/12/2026, passos 1 a 8)

Estado: conta parceira 161 (usuário 703) na OficialData; banco e papel Postgres `ficha`; `.env.ficha` na
raiz da produção; `app-ficha`, `worker-ficha` e `scheduler-ficha` nela; webhook próprio no Asaas.
`OFICIALDATA_API_URL=http://oficialdata-app-1`: dentro do contêiner `oficialdata.com.br` resolve para
127.0.0.1, então o endereço público não serve na mesma máquina. Em VPS própria, usar o público.
Sem `ASAAS_WEBHOOK_TOKEN`: o token deriva da `APP_KEY` da Ficha. O plano `free` também foi semeado.
Cópia de segurança própria, diária às 03:30: banco, arquivos e `.env.ficha`, neste servidor (3) e na segunda
máquina (14). Restauração provada em banco descartável em 03/12/2026. Os arquivos vão em pacote datado, não em
espelho eterno, porque a Ficha apaga PDF vencido de propósito.
Isolamento: `CONNECT` retirado de `PUBLIC` nos bancos `oficialdata` e `ficha`; o usuário `ficha` é recusado no
`oficialdata`. Limite: a OficialData usa o superusuário `postgres`, que ainda enxerga todos os bancos.

Pré-requisito: os PRs da base (API de relatórios, prefixo do Asaas, papel ficha) e do motor no ar, e
nenhum pedido da Ficha em andamento no banco `oficialdata`.

1. **OficialData:** conta parceira "Ficha do Imóvel" (e-mail da empresa), API liberada, token
   `consultas:todas`; o `account_id` dela em `API_RELATORIOS_CONTAS`, `API_RELATORIOS_ISENTAS` e
   `API_RELATORIOS_MARCA_FICHA`; `config:cache` e workers reiniciados (PID novo).
2. **Banco:** `CREATE ROLE ficha LOGIN PASSWORD '…'; CREATE DATABASE ficha OWNER ficha;`.
3. **`.env.ficha`** (`root:www-data 640`, fora do git): `APP_KEY` nova, `APP_URL=https://fichadoimovel.com.br`,
   `APP_PAPEL=ficha`, `DB_DATABASE=ficha` e usuário `ficha`, `FICHA_URL`, `FICHA_COMPRA=false`, e-mail,
   Asaas (mesma chave), `ASAAS_WEBHOOK_TOKEN` novo, `OFICIALDATA_API_URL`, `OFICIALDATA_API_TOKEN`,
   `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`.
4. **`.env` da OficialData:** `FICHA_ENV_ARQUIVO=./.env.ficha`, `FICHA_STORAGE=ficha_storage`,
   `FICHA_LOGS=./storage/logs-ficha` (só o compose lê). `mkdir storage/logs-ficha`.
5. `docker compose up -d --no-deps app-ficha` (migra o banco `ficha`) e
   `docker compose --profile ficha up -d worker-ficha scheduler-ficha`.
6. No `app-ficha`: subir as sequências de `users` e `mercado_pago_payments` para 100000 (clientes
   `ficha:user:{id}` criados antes da virada têm ids do banco `oficialdata`); `planos:semear` dos quatro
   planos; conta admin `felipedaige@gmail.com` (`origem_cadastro ficha`, `is_admin`, e-mail confirmado;
   senha por "Esqueci minha senha"); `asaas:webhook-recebimento --aplicar`.
7. Conferir: páginas, login do admin, cotação real grátis. `FICHA_COMPRA=true` no `.env.ficha`,
   `config:cache` nos três contêineres da Ficha.
8. **OficialData:** tirar `FICHA_URL` e `FICHA_COMPRA` do `.env`, `config:cache`, `route:cache`, workers.
   Conferir `/api/health` e a Ficha respondendo pelo `app-ficha`.
9. Restos no banco `oficialdata`: planos `ficha_*` e conta 700 apagados em 03/12/2026 (OK do Felipe; linhas
   copiadas antes). Ficam a tabela `ficha_pedidos`, vazia, porque o código é o mesmo e a agenda a lê, e os dois
   registros de aceite da conta 700 em `consent_logs`. A conta parceira 161 é necessária.

Voltar atrás: tirar as três linhas do passo 4 do `.env`, `docker compose up -d --no-deps app-ficha` e
parar `worker-ficha` e `scheduler-ficha`; a Ficha volta a rodar no banco `oficialdata`. Depois do passo 8,
devolver também `FICHA_URL` e `FICHA_COMPRA` ao `.env`. O que foi comprado no banco `ficha` não volta junto.

## Compra avulsa: regras de dinheiro

- Preço e trava de venda conferidos no servidor ANTES do Pix; nunca debita mais do que o Pix pagou.
- Um relatório por pagamento, mesmo com webhook repetido. Nada quebra o webhook.
- Pix não pago em 24 h expira e a cobrança é cancelada no Asaas; pago depois disso vira `atencao`.
- Pagamento creditado e depois devolvido não abre relatório.
- Relatório que pede dado (data de nascimento) ou está há mais de 12 h em produção: um e-mail aos
  admins, sem mudar o que o comprador vê. A data é obrigatória para vendedor pessoa física.
- Sobra no saldo quando o relatório fica pronto (devolução parcial, preço menor): e-mail aos admins.
  O comprador avulso não acessa saldo. O assinante sim (em "Meu plano"), então para ele não há aviso
  nem devolução: o valor segue na conta para o próximo pedido.
- Freios: 50 pedidos com Pix por dia e 60 cotações por minuto no total (`FICHA_TETO_*`).
- Não abriu ou falhou: `atencao` + e-mail aos admins, dizendo quanto já voltou ao saldo e se o
  emolumento está em conferência. **Nada é devolvido sozinho** (Felipe,
  01/12/2026): estornar a cobrança no painel do Asaas, e o saldo da conta sai junto.
- Conta da OficialData não compra por aqui (um desconhecido poria pagamento em conta alheia); conta
  da Ficha é reaproveitada sem mudar dado dela. A mensagem de recusa revela que o e-mail já existe.
- Ligar a venda: aplicar o delta de `ficha_pedidos` à mão (antes do `puxar`), depois
  `FICHA_COMPRA=true` e os passos 4 e 5 de "Como ligar".

## Assinatura (02/12/2026)

Decisão do Felipe depois da pesquisa de concorrência: crédito em reais, maior que a mensalidade,
para gastar em qualquer produto. Valores em `config('planos.ficha')`, linhas em `subscription_plans`
(categoria `ficha`, fora de `CODIGOS_VITRINE`).

| Plano | Mensalidade | Crédito do mês | Desconto em todo pedido | Usuários |
|---|---|---|---|---|
| Essencial | R$ 99 | R$ 129 | 10% | 1 |
| Corretor | R$ 149 | R$ 199 | 15% | 1 |
| Imobiliária | R$ 349 | R$ 499 | 20% | 3 |
| Empresarial | R$ 799 | R$ 1.199 | 25% | 10 |

- 🔴 **O crédito nunca paga cartório.** Ele entra como crédito de campanha do `SaldoService`, que só
  cobre a parte nossa; o débito do R2 e do R3 passa o emolumento como `parcelaSemCortesia`. O
  cartório sai do saldo depositado ou de um Pix no pedido. Sem isto o bônus do plano Empresarial (R$ 400)
  pagaria cartório com dinheiro nosso.
- **Validade:** na renovação, a sobra acima de um mês de crédito vence (`aparaCreditoCampanha`,
  rollover 1x) e o balde vale até o fim do ciclo seguinte. Quem para de pagar usa o que tem por uns
  60 dias; o `trial:expirar-saldo` apaga o resto.
- **Consultas com preço de assinante** em `planos.consultas_ficha`. Os quatro planos vigentes e suas equipes pagam R$ 0,99 em Empresas em que é sócio e R$ 3,49 em Certidão trabalhista. A tabela não acumula desconto percentual. A cotação respeita o piso da API e preserva o preço original para executar e calcular devoluções. O menor valor anunciado acompanha as opções disponíveis. Emolumentos seguem à parte.
- **Desconto:** `margem_avulsa` do plano, o mesmo mecanismo da OficialData, só na parte nossa.
- **Pedido logado:** sem repetir os dados de comprador, com o desconto; crédito e saldo primeiro, Pix
  só do que falta (mínimo de R$ 5 do Asaas; a diferença fica no saldo). Cobrindo tudo, o relatório
  abre na hora, sem Pix.
- **Cobrança:** a mesma da OficialData (`CriarAssinaturaAsaas`, webhook `ProcessarCobrancaAsaas`,
  `assinatura:conceder-saldo` às 03:30). Fatura com o nome da Ficha, e-mail com a marca dela
  (`AssinaturaFichaNotification`). Troca de plano cobra o mês cheio do novo e dá o crédito cheio, sem
  proration. Cancelar para de cobrar; plano e crédito seguem até o fim do mês pago.
- Cada marca assina só os próprios planos: conta da Ficha não assina a OficialData e vice-versa.
- O crédito do plano não entra no orçamento de campanha do painel do analista.
- Telas: `/planos` (vitrine e assinatura, com ou sem login) e `/app/plano` (crédito, vencimento,
  saldo, troca e cancelamento), atrás de `FICHA_COMPRA`.
- A página de planos mostra os usuários de cada plano desde que a equipe existe.

## Equipe (02/12/2026)

O dono do plano põe colegas na conta pelo e-mail (`/app/equipe`, `EquipeFicha`,
`EquipeFichaController`). Mesma estrutura da OficialData (`accounts`, `account_members`,
`account_invitations`, assentos do plano em `AccountService`), com regras mais curtas:

- Só o dono convida, cancela convite e remove. Todo colega é `operador`. Convite vale 7 dias e
  ocupa um usuário até ser aceito ou cancelado; reenviar para o mesmo e-mail troca o convite.
- O colega entra pelo link do convite (`/convite/{token}`, 64 caracteres, guardado só o hash), sem
  senha: abrir o link só mostra o convite e o aceite é no clique, como no link de entrar. Conta nova
  informa nome e aceita os termos; depois entra pelo link no e-mail como qualquer conta da Ficha.
- Só entra quem não tem conta: e-mail novo ou ex-colega da Ficha. E-mail com conta própria (comprador
  da Ficha ou cliente da OficialData) é recusado no convite. Juntar a conta de um comprador avulso a
  uma equipe fica para depois.
- **Dinheiro:** o pedido é da conta (`ficha_pedidos.user_id` = dono) e guarda quem pediu
  (`autor_user_id`). O colega pede com o desconto do plano, o crédito e o saldo do dono; o Pix, se
  houver, entra no saldo do dono. O relatório leva o dono como conta e o colega como ator.
- Todos da equipe veem todos os pedidos da conta, com "Pedido por" quando foi outra pessoa. Os
  e-mails do pedido vão para quem pediu; se a pessoa saiu da equipe ou foi bloqueada, o aviso de
  pronto vai para o dono.
- O colega vê o plano, o crédito e o saldo, mas não assina, troca nem cancela (recusado também no
  serviço, `AssinaturaFicha::assinar` e `cancelar`).
- Plano que perdeu usuários (cancelado ou trocado para menor): quem já está fica; novos convites
  esperam alguém sair. Mesma regra da OficialData.

## Log

- 19/12/2026 — Orientação para agentes e distinção entre procedimentos atuais e históricos após a separação dos projetos.

- 19/12/2026 — Serviços antigos sob perfil ficha-legado para evitar partida acidental no Compose padrão. Backup e retorno conferidos em rede isolada.

- 19/12/2026 — Checkouts separados sob /var/www/html, com caminhos de deploy e operação próprios.
- 19/12/2026 — Extração do Laravel em repositório privado da Ficha, com conferência de mudanças posteriores. Virada concluída, incluindo o ajuste do caminho do ambiente no backup diário.

- 19/12/2026 — O seletor de titular em Certidões mantém os detalhes de cada pessoa. Em Pessoas, os seis resultados ficam em linhas compactas com logo e situação.

- 19/12/2026 — A prévia inclui a Justiça Federal e destaca em âmbar as duas certidões positivas, com explicações do que conferir.

- 19/12/2026 — A matrícula destaca a baixa da hipoteca. Certidões e Pessoas compartilham os resultados do exemplo e as marcas locais dos tribunais.

- 19/12/2026 — O saldo aparece ao lado de “Receba mais crédito do que paga” e logo abaixo da chamada em telas estreitas. O carregamento segue a mesma ordem.

- 19/12/2026 — O início usa um caso fictício em três abas com a maquete da área, histórico de atos e certidões por pessoa. A prévia funciona com HTML e CSS, sem consulta externa ou dados da conta.
- 19/12/2026 — A vitrine e o débito usam os preços de assinante. Sem fidelidade fica abaixo dos cards e o simulador saiu de Plano e crédito. A página inicial aproxima os logos de Sanções e mantém a identificação da OficialData no rodapé.

- 19/12/2026 — O início, Plano e crédito e a contratação exibem a mensalidade e o crédito mensal total, sem apresentar a diferença como bônus adicional. A simulação por relatório fica abaixo dos planos na conta. O início compartilha as miniaturas e os órgãos de Relatórios, com links públicos e sem preços avulsos. A barra lateral mantém apenas a marca Ficha do Imóvel.

- 19/12/2026 — Essencial e Empresarial preservam os códigos `ficha_entrada` e `ficha_rede`. Para contas sem plano, o equivalente avulso é o crédito dividido por (1 − desconto), com economia percentual arredondada para baixo. O simulador usa o preço-base com desconto em centavos, sem cartório nem adicionais.
- 19/12/2026 — A configuração da marca do PDF saiu de Plano e crédito e continua em Meu perfil.
- 19/12/2026 — O ícone acompanha o tipo e o nome da pessoa, usando o campo `pj` da ficha.

- 19/12/2026 — Os títulos usam os ícones decorativos da Ficha e preservam os sinais de resultado.

- [x] 18/12/2026 — Perfil reorganizado com acesso, dados pessoais e marca do PDF em seções responsivas, com validação independente.
- [x] 18/12/2026 Empresas usa a espera em lista da Receita e o logo no PDF. A ficha mostra até cinco empresas por consulta. Só quem não tem pedidos recebe o selo “Não consultada”.
- 18/12/2026 A consulta de participações passou a usar o recorte da Receita Federal no resultado, no PDF e em Pessoas, sem os demais sócios. [Contrato da API](../plataforma/api/relatorios.md).
- [x] 18/12/2026 A ficha lê os contatos nos pedidos da conta até a retenção, sem alterar os cinco temas. “Só tenho o nome” respeita a venda e cada candidato identificado pode ser cadastrado pelo resultado guardado.
- [x] 18/12/2026 Pessoas sem pedido mostram “Não consultada” e a orientação de guarda. A gaveta fecha pelo fundo e limpa o erro ao corrigir o campo.

- 18/12/2026 A lista ganhou o filtro Cadastradas e usa a data do cadastro quando não há aparições. O cadastro repetido só completa campos vazios na mesma conta.
- 18/12/2026 — Ajustamos a largura de datas, UF e documentos nas gavetas. No celular, os controles têm 48 px de altura e os pares de campos quebram a linha conforme o espaço.

- 18/12/2026: `/app/consultas` ganhou o card Endereço mais recente no grupo Da pessoa. Resultado em tela própria (`telas/resultado-endereco`), com copiar, enviar e PDF em laudo.
- [x] 18/12/2026 — Certidão avulsa da Justiça Federal pede todas as regiões do CJF sem selecionar UF. O retorno pode ser parcial. A certidão cível do TJ continua estadual.
- 18/12/2026 — A placa VENDE-SE acompanha os dois tirantes fixos na travessa e balança com amplitude decrescente.
- 18/12/2026 — Os seis relatórios têm cenas ilustradas com movimento suave que parte do repouso e volta à posição inicial. A preferência por movimento reduzido mantém as cenas estáticas.
- 17/12/2026 — O card Posso comprar? mostra a casa isométrica com lupa ao passar o mouse, focar ou entrar na tela no celular. Respeita movimento reduzido.

- 17/12/2026 — A lista de comprovantes fica no pedido. Ver abre os originais. Sem anexos, a expansão abre o relatório completo. Enviar e Baixar usam o PDF completo.

- 17/12/2026 — O resultado abre no relatório da Ficha do Imóvel inclusive ao voltar pelo histórico. Na aba de comprovantes, o botão Ver ocupa uma coluna própria apenas nas fontes com anexo.

- 17/12/2026 — A área ganhou as telas Relatórios e Consultas, e Pedidos virou Meus pedidos, só com o histórico. Cards do mesmo
  tamanho em toda largura, medidos por teste no navegador. Menu e barra do celular mostram o que se vende primeiro.
- 17/12/2026 — O visor de Sanções lê horários e indicações de anexos do quadro arquivado no PDF. Sem horário identificado, informa a ausência. O relatório continua completo.

- 17/12/2026 — As telas de resultado usam OrgaosFicha pela chave da fonte ou sigla do tribunal.
- 17/12/2026 — A repetição valida conta, produto e pedido pronto na abertura, cotação e compra. O preço é recalculado antes da confirmação.
- [x] 17/12/2026 — Pessoas exibe as marcas dos órgãos junto às fontes consultadas e na tabela por tribunal.
- 17/12/2026 — Laudo de Sanções usa resultados arquivados e sinaliza cada documento anexado. PDFs já armazenados exigem reemissão para incorporar o quadro.

- 17/12/2026 — Retirada a UF das consultas nacionais no formulário, na cotação e no pedido. O histórico informa a abrangência.

- 17/12/2026 — Venda avulsa de Dívidas e Sanções, laudos por fonte e novo formulário lateral de consultas da pessoa.

- 17/12/2026 — Diferenciados os atalhos de avulsas e relatório no resumo e nas ofertas da pessoa, com selo na gaveta.

- [x] 17/12/2026 — Identificação compartilhada em todos os moldes de resultado e na ficha simples. Na área logada, `ficha.partials.identificacao-pessoa` lista uma ficha por documento da conta com seus papéis, sem criar cadastros. `<sc-fichas>` reaproveita o bloco da ficha simples. O topo de Pessoas leva a “Onde apareceu” e cada linha abre o pedido.

- [x] 17/12/2026 — Na Certidão Trabalhista, o resultado permanece em destaque e o nome ou razão social e o CPF ou CNPJ mascarado levam à ficha da pessoa da mesma conta. Sem cadastro ou no link público, mantém o veredito sem atalho.

- [x] 17/12/2026 — Todas as páginas de pedido usam uma única inclusão de `ficha.partials.pagamento-pedido` no layout do pedido, inclusive a ficha simples e o acesso sem JavaScript. `AreaFicha` separa total, Pix pendente, orçamento, expiração e custo após devolução.

- [x] 17/12/2026 — Resultado de processos com orientação e mensagem por papel (vendedor, comprador, inquilino, locador e fiador). O cartão de pagamento dos resultados separa dados do pedido e custo final, descontando a devolução somente na apresentação.

- [x] 17/12/2026 — No resultado de processos com devolução parcial, a conta pode cotar só as fontes que falharam e ainda estão disponíveis. O aceite dos termos e a confirmação do preço criam outro pedido com saldo ou Pix. O resultado original permanece intacto e dá acesso ao novo pedido. [Contrato da API](../plataforma/api/relatorios.md#consultas-avulsas-de-pessoa-11122026).

- [x] 17/12/2026 — Resultado de processos com cobertura por justiça, falhas nomeadas, devolução, foro e lado quando disponíveis e orientações para empresa. Conferido com dados simulados em 390 e 1280 px nos dois temas.

- [x] 16/12/2026: visor com "Relatório ficha do imóvel" primeiro e completo (o PDF inteiro, comprovantes no fim), "Documento
  original" só com o que o órgão emitiu; abertura alterada para o relatório em 17/12. QR de autenticidade dos PDFs da Ficha no verde dela
  (`MarcaFicha::TINTA`, `QrCode::pngDataUri(..., $tinta)`); o da OficialData segue navy.

- [x] 16/12/2026: PDFs dos pedidos 7 e 8 remontados com o código novo (pedido do Felipe): 7 com 2 páginas, 8 de 2 para 36, QR em
  `fichadoimovel.com.br/v/`. `MotorApi::receber` não baixa de novo pedido que já tem PDF: a troca foi direta no `arquivo_path`.
  O visor passou a contar como relatório todas as folhas até a do validador (`PaginasPdf`): a primeira folha do laudo do 8 caía
  na aba do documento original.

- [x] 16/12/2026: **comprovante oficial sempre no fim do PDF** (Felipe): `ComprovantesOficiais` junta tudo o que os órgãos
  emitiram nas consultas do pedido (busca de processos, Posso comprar?, Pronto para anunciar, Posso alugar? e Vigia; certidão
  avulsa, Kit e Imóveis da pessoa já juntavam). Só documento da origem: a página montada por nós (`comprovante_sintetico`),
  base privada e birô ficam fora, e o laudo diz que os outros tribunais só mostram o resultado na tela. Medido no pedido 8:
  89 fontes, 27 certidões, de 2 para 36 páginas, 0,8 MB. Um documento quebrado ou protegido não tira os outros (`AnexosPdf`).
- [x] 16/12/2026: **validador da Ficha**: o QR do PDF leva a `fichadoimovel.com.br/v/{codigo}` (`ConferenciaFichaController`), que
  pergunta à OficialData, quem assina. Os PDFs antigos continuam conferindo no endereço da OficialData. Na tela, o nome do PDF
  leva a palavra da logo ("Relatório ficha do imóvel", `partials/rotulo-relatorio`); só texto, "FichaDoImovel".
- [x] 16/12/2026: remontar o relatório com a marca reaproveita o texto da leitura entregue (`leitura_guardada`); antes pedia outro
  ao modelo. Ninguém tinha gerado PDF com marca até então.

- [x] 16/12/2026: o PDF nosso se chama **"Relatório fichadoimovel"** na tela (aba do visor, nota e botão da certidão), não
  "Relatório da Ficha" (Felipe). "Pedir de novo" ganhou o ícone de refazer.

- [x] 16/12/2026: **"Com a minha marca" ao lado de todo "Baixar"** (Felipe: "4,90 em tudo, no máximo de lugares"): no topo do
  pedido, na tela cheia do visor, na ficha simples e nos botões de enviar do Posso comprar?, Pronto para anunciar e Kit. Vale
  para todo relatório e para a consulta de pessoa; documento do cartório segue sem marca. A OficialData remonta o relatório
  pronto com a marca (`POST /v1/relatorios/{protocolo}/marca`, `RelatorioComMarca`), do que já está guardado: cada
  `MontarRelatorio*` ganhou `pdf()` (monta sem gravar) ao lado do `gerar()`. O pedido de relatório deixou de levar a marca da
  imobiliária: o PDF da Ficha é um, o com a marca é o outro. R$ 4,90 sem plano, sem custo no plano.

- [x] 16/12/2026: **resultado da certidão com o documento ao lado e a marca da empresa** (Felipe): o PDF virou páginas em imagem
  num visor nosso (`PaginasPdf`, `js/ficha-visor.js`: abas "Documento original" e "Relatório fichadoimovel", zoom, tela cheia; no
  celular, miniaturas); na certidão o original abre sozinho à direita. Dois botões: "Abrir o relatório fichadoimovel" e "Gerar com
  a minha marca" (`PdfComMarca`, que pede à OficialData `POST /v1/documentos/{protocolo}/marca`). A marca ficou liberada para
  todos: no plano sai sem custo; sem plano, R$ 4,90 (`app.ficha_marca_preco`) do saldo, uma vez por pedido, devolvido se não
  sair. A consulta de pessoa passou a sair só com a marca da Ficha (a da empresa vem pelo botão); o relatório de plano segue
  saindo com ela. "Pagamento e dados do pedido" virou quadro aberto, com "Pedir de novo" e "Voltar aos pedidos" como botões.

- [x] 16/12/2026: **página da pessoa no celular** (Felipe): o atalho do tema vem no pé da seção com a largura toda; a resposta de
  cada fonte é uma pílula; o que dá para pedir tem a marca do órgão (`OrgaosFicha`), o assunto em cima e o preço que nunca se
  parte ao lado do botão, e assuntos que levam ao mesmo formulário dividem a linha. O nome da gaveta vai em `data-titulo`, sem
  texto escondido no botão (copiar saía "Protestos em cartórioConsultar"). "Onde apareceu" mostra o andamento do pedido que
  ainda consulta (`pedidos` no `/andamento`). A lateral diz o estado ("Peça antes de assinar", "Nada pesou até agora") e
  conta o que não respondeu por tribunal, com "Consultar de novo".

- [x] 16/12/2026: **página da pessoa mais direta** (Felipe): cada tema tem o atalho dele (Ver, Abrir Resultado, Acompanhar ou
  Consultar, que abre o formulário na gaveta já com a pessoa, `ConsultasDaPessoa`); enquanto um pedido roda, o tema mostra
  quantas fontes responderam e a página se atualiza sozinha (`/app/pessoas/{id}/andamento`, `js/ficha-pessoa.js`). Processos
  viraram uma casa por tribunal, por Justiça e em ordem, com 1º e 2º grau juntos (`TribunaisDaPessoa`): quem respondeu só em
  parte nunca conta como "sem processo". "Onde apareceu" tem um pedido por linha, com a situação e "Abrir Resultado".

- [x] 16/12/2026: acertos das telas novas com pedidos reais: empresa é chamada pelo nome inteiro (era "F."), "Outro" da matrícula vira
  Restrição ou Outro registro, consolidação diz que o credor ficou com o imóvel, e matrícula lida antes dos atos abre a ficha simples.

- [x] 16/12/2026: **telas novas de pedir, processando e resultado** (aprovadas pelo Felipe em artifact): uma lista só em `/app/pedidos`,
  endereço curto por pedido, 8 telas de processamento ao vivo, 8 de resultado com o PDF na mesma página, claro, escuro e celular.
  A API da OficialData passou a devolver `andamento`, `laudo`, `conta`, `bens`, `tribunais` e os atos da matrícula com o trecho.
  Ficaram de fora do desenho, porque não existem no produto: mandar e-mail ao tabelião, avisar antes de a certidão vencer, pedir
  várias matrículas de uma vez e o código de conferência da certidão. No lugar: enviar ou baixar o PDF e o link do próximo pedido.

- [x] 15/12/2026: matrícula lida leva à página Pessoas também quem já foi dono (papel `dono_anterior`, "até 14/11/2024"), de `leitura.donos_anteriores` da API. Antes só entrava o dono de hoje com documento, e a matrícula 28.651 não trouxe ninguém.
- [x] 15/12/2026: **novidades no início**: "Outros donos e cônjuge, conferidos", "Vendedor e cônjuge" no exemplo e o link "Já tem o PDF da matrícula? Envie e receba explicada". "Sua marca no PDF" deixou de dizer "Em breve" (no ar desde o #436) e diz "no plano". O campo de PDF virou a peça única `x-campo-arquivo`, a mesma das telas da OficialData.

- [x] 15/12/2026: **da página da pessoa para o pedido**: "Tirar uma certidão" e "Usar numa ficha" levam a pessoa (`?pessoa=`). Certidões mostra "Consultas para" com o nome; o formulário da consulta e o do Posso comprar? mostram nome e documento escondido, e o servidor troca `da_pessoa[pessoa|vendedor]` pelo documento guardado, só se a pessoa for da conta (`FichaDaPessoa::escolhida`/`daConta`). O CPF inteiro não vai à tela. Junto: "Já tenho a matrícula" perdeu o logo do ONR e diz "Você envia o PDF. A Ficha lê." (`OrgaosFicha::SEM_ORGAO`).

- [x] 15/12/2026: **prazo dos PDFs enviados** (LGPD): na OficialData o original some em 30 dias e a matrícula lida, com a explicação, em 6 meses, o mesmo prazo da Ficha (`anexos:apagar-vencidos`). Antes ficavam para sempre.

- [x] 15/12/2026: consulta avulsa de pessoa em **laudo**, no desenho do "Posso comprar?" e do relatório da Claro (Felipe), com a marca da imobiliária de quem tem plano: logo no topo, "Conferido pela Ficha" à direita, sem número do pedido no cabeçalho (fica no rodapé), "Preparado para você por" no fim com o celular abrindo o WhatsApp. O original do órgão vai atrás, sem marca. Com a marca, nos dois laudos, sai o "Dúvidas: contato@fichadoimovel": a dúvida é da imobiliária. "Conferido pela" alinhado (`_conferido-pela`), também no laudo do imóvel. O arquivo baixado se chama "Processos - Maria da Silva.pdf".

- [x] 15/12/2026: **animação do arquivo** (`<x-arquivo-andamento>`, peça única do design system): no campo de PDF a folha enche com a porcentagem real do envio e, quando tudo subiu, passa a "Conferindo o PDF..."; em "Lendo o PDF" e "Estamos lendo a matrícula", uma faixa passa pela folha. A tela da leitura pergunta de 20 em 20 segundos sem recarregar, e só recarrega quando a explicação chega (`tests/Frontend/ficha-lendo.test.mjs`). Pedido ao cartório segue sem animação, porque leva horas.

- [x] 15/12/2026: **campo de PDF da Ficha** (`partials/campo-pdf` + `js/ficha-campo-pdf.js`) no lugar do botão cru do navegador, em "Já tenho a matrícula" e no título do e-Protocolo: a área inteira clica ou recebe o arquivo solto, mostra o nome, o envio, o certo e "Trocar". Recusa na hora o que não é PDF ou passa do limite, segura o "Ver o valor exato" enquanto envia e, se trocar no meio, vale o último arquivo. Erro em inglês do servidor não aparece mais. O atalho "Já tenho a matrícula" saiu das avulsas de Meus relatórios (ficava escondido no fim da página) e foi para o topo, como em Pessoas. Conferido no Chrome sem tela, claro e escuro, 1366 e 390 px (`tests/Frontend/ficha-campo-pdf.test.mjs`).

- [x] 15/12/2026: atalho **"Já tenho a matrícula"** em Pessoas (no vazio, ao lado de Nova ficha; com gente na lista, no topo junto da busca) e no topo de Meus relatórios (abre na gaveta). Fora do menu de propósito: ali o único botão é Nova ficha, e o produto ainda não teve venda; se vender, reavaliar. Some se o documento sair de venda (`DocumentosFicha::vende`).

- [x] 15/12/2026: "Processos da pessoa" passou a consultar a Justiça do Trabalho, que a página já prometia (o filtro cortava as 30 CEATs por região), e os processos achados no PDPJ e em PJe de vários estados agora aparecem na página da pessoa. Detalhe em `docs/plataforma/api/relatorios.md`.

- [x] 15/12/2026: **"Já tenho a matrícula"**, R$ 14,90 fechado (Felipe: vender a leitura mais barato que os R$ 49,90 da Análise de Matrícula). O cliente envia o PDF da matrícula ou do inteiro teor (até 40 páginas); a Ficha o sobe pela API de anexos da OficialData e, pago, pede `POST /v1/documentos/leitura-matricula`; a explicação sai em 1 ou 2 minutos na mesma tela do documento pronto. Sem cartório e sem estado; o plano dá desconto com piso de R$ 4,90 (`MotorApi::PISO_LEITURA`). PDF ilegível volta o valor inteiro. Corrigido junto: documento novo sem entrada em `CoberturaFicha` derrubava a página pública (teste novo varre todos). Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.

- [x] 15/12/2026: matrícula e inteiro teor avulsos saem **explicados, no mesmo preço** (Felipe: justificar a taxa acima do emolumento que a ONR já cobra; canvas "Matrícula explicada"). A Ficha pede o documento com `leitura: true`; o PDF fica pronto na hora e a leitura por IA da OficialData chega em 1 ou 2 minutos na mesma tela (`AreaFicha::leitura`, `partials/leitura-matricula`): ônus em vigor primeiro, donos com estado civil e cônjuge, alertas, o que foi cancelado, o ato de cada item e a ressalva. Sem CPF na tela. Ilegível ou sem resposta em 30 minutos: a tela diz que não explicou e que o PDF está completo, sem devolução (o site avisa antes: "Se estiver ilegível, vem só o PDF"). Só lê, não consulta as pessoas: quem tem CPF entra em Pessoas como achado na matrícula (papel novo `dono`) e o botão leva ao Posso comprar?. A retenção de 6 meses apaga a leitura. Corrigidas duas respostas do site que não contavam os outros donos e o cônjuge sem custo (Posso comprar? e Kit).

- [x] 15/12/2026. Marca da imobiliária no PDF (planos pagos: Entrada, Corretor, Imobiliária e Rede). O dono envia logo, nome e uma linha de contato em Plano e crédito (`MarcaImobiliaria`, arquivo em `ficha/marcas/` do disco, sem tabela); a logo dela vai no topo de toda página, a Ficha à direita como "Conferido pela" e o fim leva "Preparado para você por {nome}. {contato}" antes da autenticidade, que segue da Ficha. Vai no pedido à OficialData como `marca_cliente` (`MotorApi`); documento do cartório ou da prefeitura nunca leva. Plano que acaba leva a marca junto. Embaixo do logo da Ficha não vai mais o nome do relatório (Felipe).
- [x] 15/12/2026. No laudo, o que consta sai em vermelho (Felipe): certidão positiva, ônus como hipoteca, débito de IPTU, restrição da prefeitura e processo de dono anterior ganham bolinha, texto e selo "Consta" vermelhos (cor `consta` em `LaudoImovel::CORES`). O laranja fica para a dúvida (não deu para conferir, não saiu pela internet, inscrição não encontrada). O sinal da capa segue o semáforo oficial: consta sem trava continua "Atenção", e "Grave" só no que trava.
- [x] 15/12/2026. PDF de "Posso comprar?" e "Pronto para anunciar" em formato de laudo (pedido do Felipe): a primeira página responde com o sinal e 6 perguntas, cada ponto diz o que significa e o que fazer, e a lista "Antes de assinar" vem com a quem pedir. Só na Ficha (`$laudo` em `reports/relatorio/imovel`); a OficialData segue com o desenho dela.
  - A cor vem sempre do semáforo (`LaudoImovel` não tem régua própria) e fonte sem resposta nunca vira "Nada consta". Resultado em código ("SUCESSO", "NAO_ENCONTRADA") vira frase; processo sai com valor da ação e tribunal lido do número; matrícula lida em campos (`LaudoMatricula`).
  - A lista de `MontarRelatorioImovel::CHECKLIST` foi conferida com a lei e vale também no site e na OficialData: cônjuge só é dispensado na separação total de pacto antenupcial (CC 1.647, I), CNIB é consultada pelo cartório de notas (Provimento CNJ 188/2024), condomínio só se houver. Ata de empresa sai quando todos os que vendem são pessoa física.
  - Ícones (`IconePdf`): o gerador de PDF entorta a linha que vem depois de um arco; o traçado vai convertido em linhas e curvas absolutas.

- [x] 15/12/2026. Selo “Admin” mais compacto na listagem e no detalhe da pessoa, com texto de 14 px.

- [x] 15/12/2026: página **Pessoas** na área (canvas aprovado em 14/12; parte 2 das pessoas da matrícula e entrega 3 da ficha da pessoa). Todo CPF/CNPJ que entra num pedido vira pessoa da conta (`ficha_pessoas`, único por conta e documento, nunca entre contas) e cada vez que apareceu fica em `ficha_pessoa_pedidos` com papel, origem (`informado` ou `matricula`), vínculo e as consultas daquela vez. `PessoasFicha::recolherSeMudou` roda no acompanhamento: pedido pago entra sem consultas (selo "Consultando"); pronto, com o que a API devolveu em `pessoas[]` e `fiador.pessoas[]`. `/app/pessoas`: busca pelo nome ou pelo documento inteiro, filtro por papel, iniciais, documento mascarado, papel, "Achado na matrícula", selo (Pendência, Atenção, Sem pendência, Consultando, Acompanhando para o Vigia, Sem resumo quando o pedido não devolve resultado por pessoa) e quando. `/app/pessoas/{id}`: a lista datilografada dos 5 temas (processos, protestos, dívidas, certidões, sanções; ✕ ! ✓ –), o detalhe de cada um (processo de execução, cobrança, cumprimento de sentença ou monitória marcado "Pode alcançar o imóvel"; tabela de protestos), onde apareceu, "Antes de assinar", "Tirar uma certidão", "Usar numa ficha" e "Apagar esta pessoa". Menu: Pessoas abaixo de Meus relatórios; no celular, no lugar do Plano, que foi para "Mais" (o saldo no topo leva ao plano). Guarda: com plano vigente fica; sem plano, último pedido + 6 meses; o plano acabou, 6 meses dali (`ficha:apagar-dados-vencidos`). ⚠️ Correção de LGPD: desde o #408 o resultado guardado no pedido trazia `pessoas[]` e `processos_onus[]` (co-dono, cônjuge, partes) e a retenção de 6 meses não apagava; agora apaga, também os do fiador. A reutilização de pedido igual ignora a marca da recolha (`pessoas_recolhidas`), senão o mesmo pedido em andamento seria pago de novo. Pedidos antigos: `ficha:pessoas-recolher` uma vez no deploy. OficialData: `pessoas[].fontes[].tema`, `pessoas[].protestos[]`, Posso alugar? com o inquilino e o fiador em `pessoas[]` e consulta avulsa de pessoa com `resultado.pessoas[]`. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.

- [x] 15/12/2026. A faixa “Consulta direto em” segue uma ordem única em todas as fichas (ONR, CNJ, CJF, Cenprot, PGFN, TST, Receita, CGU, OFAC, ONU; `OrgaosFicha::ORDEM`); o Posso alugar? fica igual ao Posso comprar?.

- [x] 15/12/2026. Certidões avulsas: depois do atalho entre matrícula e inteiro teor, o foco do teclado vai ao nome do documento novo (computador) ou ao título da gaveta (celular); antes caía no começo da página (`tests/Frontend/ficha-painel-atalho.test.mjs`).

- [x] 15/12/2026. Na faixa “Consulta direto em”, o ONR vem primeiro em toda ficha que consulta cartório, inclusive no Posso alugar? (matrícula do fiador).

- [x] 14/12/2026. Certidões avulsas (`/app/certidoes`) redesenhadas sobre o antes e depois aprovado pelo Felipe: filtros grandes abaixo do título (Do imóvel, Imóveis da pessoa, Certidões da pessoa), cartão com ícone do tipo, para que serve, preço e prazo, o emissor comum do grupo numa linha só, resumo com preço em destaque, o que você informa e recebe e o atalho matrícula/inteiro teor; no celular, lista e gaveta do tamanho do conteúdo, com o ícone do documento (antes mostrava o relógio). Em toda a Ficha, "taxa do cartório" virou **emolumento** (teste-guarda `TermoEmolumentoFichaTest`).

- [x] 14/12/2026. No início e em Meus relatórios, os cartões mostram pessoa, assunto principal, Processos e complemento nessa ordem. A faixa “Consulta direto em” deriva as marcas das fontes do imóvel e das pessoas, sem repetir logos.

- [x] 14/12/2026: Pronto para anunciar consulta o outro dono e o cônjuge que a matrícula mostra (processos, até 3, sem custo) e lê o processo da penhora; "O que conferimos no CPF/CNPJ" ganha o grupo deles no Kit, no Posso alugar? (cônjuge do fiador e outros donos), no Pronto para anunciar e no Vigia (no começo e na véspera).

- [x] 14/12/2026: Vigia acompanha o outro dono e o cônjuge da matrícula no começo e na véspera (Felipe: semanal custaria mais que o produto) e relê o processo da penhora toda semana.

- [x] 14/12/2026. Área no celular (pedido do Felipe): a barra de baixo fica Relatórios, Pedidos, Nova ficha, Plano e Mais. "Nova ficha" virou o botão redondo limão no meio, como app de iPhone; "Mais" abre Certidões avulsas, Equipe e Meu perfil, no desenho do "Mais" do admin, e fecha ao escolher, ao tocar fora e no Esc. Computador sem mudança.

- [x] 14/12/2026: Kit da escritura junta as certidões do outro dono e dos cônjuges que a matrícula mostra (até 3, sem custo) e lê o processo da penhora; a API devolve `pessoas[]` e `processos_onus[]` também no kit.

- [x] 14/12/2026: Posso comprar? passa a consultar os outros donos e o cônjuge que a matrícula mostrar (até 3, sem custo a mais) e a ler o processo da penhora; a página e a lista "O que conferimos no CPF/CNPJ" dizem isso.
- [x] 14/12/2026. Aluguel: o ponto digitado é milhar, como no exemplo do campo (2.500,00). Antes, digitar 2.500 virava R$ 2,50 e era barrado, e apagar o último número de 125.000 virava R$ 125,00 sem aviso. O ponto só vira decimal onde não pode ser milhar: 2500.50 colado ou o ponto logo depois de R$ 1.000 ou mais (`pontoDecimal` em `public/js/ficha-mascaras.js`).

- [x] 14/12/2026. Início público: abrir “O que conferimos no CPF/CNPJ” num cartão não estica mais os vizinhos (`.fi-cartoes:has(.fi-cpf[open])`), igual a Meus relatórios.

- [x] 14/12/2026. Meus relatórios: saiu o “Expandir todos” (pedido do Felipe). Abrir “O que conferimos no CPF/CNPJ” num cartão não estica mais os vizinhos: a grade esticava a linha inteira, e com um aberto os cartões passam a ter a própria altura (`.a-cartoes:has(.fi-cpf[open])`).

- [x] 14/12/2026: cotação, pagamento e assinatura apontam o primeiro campo inválido. Aluguel a partir de R$ 100, nascimento a partir de 1900 e sugestão de domínio de e-mail com confirmação pelo usuário. A digitação preserva as letras do CNPJ e o ponto decimal do aluguel. Os campos aninhados também exibem mensagens em português. A revisão visual em claro e escuro, no computador e no celular, fica para depois do deploy.
- [x] 14/12/2026. Em Meus relatórios, “Expandir todos” abre o texto de “O que conferimos no CPF/CNPJ” em todos os cartões. No celular, os cartões se empilham para leitura em sequência. Cada cartão também abre individualmente.
- [x] 14/12/2026. Logos dos órgãos (Felipe: "utilizar as logos dos órgãos oficiais tanto na tela do admin quanto pro usuário quando ele for selecionar"; desenho aprovado no canvas). `OrgaosFicha` mapeia documento, ficha e fonte para as marcas de `config/orgaos.php` (arquivos de `public/images/orgaos/`, servidos também no domínio da Ficha). Certidões avulsas (site, `/app/certidoes` com a linha de quem emite, catálogo da área) trocam o ícone genérico pelo logo; cível do TJ mostra TJSP, TJMG e TJRJ como exemplo e IPTU a Prefeitura de SP; os cartões das fichas ganham "Consulta direto em" com os logos; no admin, cada fonte leva o logo de `orgaos.por_fonte` ou as iniciais. Caixa do logo branca nos dois temas.
- [x] 14/12/2026. Tela Fontes padronizada (Felipe: "badges e posição dos elementos mais padronizada e estruturada"): um selo só, de largura fixa e com ponto de cor, em toda a tela; cartão com as mesmas faixas na mesma ordem (título e selo, alcance, fontes com selo à direita, rodapé dos pedidos parados); produtos OK numa lista compacta "Funcionando"; resumo em 4 números; tabela com colunas fixas e datas numa linha. Conferido claro/escuro, 1440 e 390.
- [x] 14/12/2026. PR 5b: tela Fontes no admin, faixa no Hoje, ponto no menu e linha no resumo diário. A rota de saúde passou a dizer para quem cada trava vale (`essenciais_por_pessoa`, `fora_para`): a CND federal fora não derruba mais o kit da escritura para vendedor pessoa física.
- [x] 14/12/2026. PR 5a implementa a leitura de saúde das fontes na API da OficialData.

- [x] 14/12/2026: tela de carregamento na área logada (desenho cinza da página de destino depois de 150 ms, título e menu na hora, aviso aos 10 s), na ficha aberta, no recibo da cotação e na gaveta. Pré-busca de páginas, troca com esmaecer, fonte em cache de 1 ano e início adiando as seções fora da tela.
- [x] 14/12/2026. Admin da Ficha ganhou Dinheiro, Sistema e o resumo diário às 08:00 de São Paulo.

- [x] 14/12/2026. PR 3 com captura opcional do primeiro toque, painel de campanhas e lista de Pix vencidos.

- [x] 14/12/2026. PR 2 com lista e detalhe de Clientes, ações auditadas, link no alerta de pedido e correção de Vendas.
- [x] 14/12/2026: o pedido aberto na área saiu de `/app/pedidos/{token}` para `/app/relatorios/{token}` (Felipe: nome do menu canônico com a rota). Ele é desenhado dentro de Meus relatórios, com a lista ao lado, e acendia esse item do menu estando sob `/app/pedidos`, que agora é Meus pedidos. `/app/pedidos/{token}` redireciona com 301, guardando a consulta. Mudaram o par do logado em `FichaLogadoSoNaArea` (`ficha.pedido`), o link de cada cartão (`AreaFicha::cartao`), o do monitor do vigia e o endereço devolvido pela compra com conta. Os links de e-mail seguem em `/pedidos/{token}` do site, que leva o logado ao par.
- [x] 13/12/2026. PR 1 da área administrativa com Hoje, lista, detalhe e ações auditadas sobre pedidos.
- [x] 13/12/2026: menu da área com o nome da rota (Felipe: "Meus pedidos deveria ser o nome do Histórico de pedidos"; "o nome da sidebar precisa ficar canônico com a rota"). `/app/relatorios` passou a se chamar **Meus relatórios** (Relatórios na barra do celular; era "Meus pedidos"), e o antigo "Histórico de pedidos" virou **Meus pedidos** em `/app/pedidos` (Pedidos no celular). `/app/historico` redireciona com 301 para `/app/pedidos`, guardando a página; `/app/pedidos` deixou de redirecionar para a lista; `/conta` e `/conta/pedidos` seguem levando a `/app/relatorios`. Rotas `ficha.conta.relatorios` e `ficha.conta.pedidos`, views `ficha.area.relatorios` e `ficha.area.pedidos`. O link do pé da lista virou "Ver todos os pedidos". O pedido aberto continua em `/app/pedidos/{token}`, desenhado dentro de Meus relatórios.
- [x] 13/12/2026: logado só vê a área `/app`, admin também (Felipe: "ao estar logado no fichadoimovel, não deveria acessar a landing page nunca; só a área /app"). Middleware próprio `FichaLogadoSoNaArea`, no grupo inteiro de rotas da Ficha, decide pelo nome da rota: início e página de produto levam a `/app/relatorios`, página de documento e `/certidoes` a `/app/certidoes` (sem a consulta do site); as telas do site que o logado usava ganharam par na área, com o mesmo controller e o menu dela: `/app/relatorios/{produto}/pedir`, `/app/certidoes/{documento}/pedir`, `/app/planos` (antes saía com topo e rodapé do site), `/app/pedidos/{token}` e `/app/senha` (trocar a senha pelo perfil); o logado que abre a do site vai para o par com a consulta e o aviso da tela (`reflash`), e o visitante que abre o par volta para a do site (compra sem conta segue aberta). Ficam de fora os links de uso único (`/entrar/{nonce}`, `/senha/{nonce}`, `/convite/{token}`), o JSON da compra e o PDF do pedido. Todo link da área aponta para o par (catálogo, Nova ficha, Pedir de novo, monitor do vigia, planos, trocar senha, marca das telas de senha e do pedido de outra conta); ficha "Em breve" ficou sem link (levava à página do produto). `LogadoFicaNaPlataforma` voltou a ser só da OficialData. Teste `LogadoSoNaAreaFichaTest` varre os `<a href>` de 13 telas da área. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px (planos, Meus pedidos, trocar senha).
- [x] 13/12/2026: fechamento do início e lado das telas de conta refeitos do zero (Felipe: "tá uma bosta"). As imagens 3D (chave e pasta em quadrado colorido) destoavam da página, que é toda de fichas desenhadas; 3 caminhos foram desenhados sobre a página real (ficha desenhada, foto, texto e planta de lotes) e o Felipe seguiu a recomendação: a ficha "Sem trava" do palco do topo (`TopoFicha::folhaSemTrava()`) desenhada em HTML, com duas folhas atrás, carimbo e selo "PDF pronto", subindo da base do bloco escuro (`ficha.partials.folha-pilha`, usada no início e em `partials/lado-conta`). Segue o tema claro e escuro como a folha do topo. `final.webp` e `conta.webp` saíram do site. Conferido no Chrome sem tela, claro e escuro, 390, 1024, 1366, 1440 e 1920 px.
- [x] 13/12/2026: "Processos da pessoa" virou busca nacional por R$ 4,90 fechado (Felipe: "não quero parecer que tô roubando ninguém"; antes saía de R$ 0,25 a R$ 1,50, só no estado escolhido). Sem campo de estado no pedido; a página mostra a lista de tribunais pesquisados (62 para pessoa física e 62 para empresa, nos 27 estados, em 13/12), o prazo medido (cerca de meia hora) e avisa que o PDF traz a primeira página de resultados de cada tribunal. Tribunal que falha volta proporcional. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 13/12/2026: protesto só com datas (Felipe: preço único que já considera a consulta com datas). A consulta avulsa de protestos usa só a fonte com datas (R$ 1,80 de custo medido em 5 chamadas; R$ 9,90 no catálogo), e os donos anteriores do Posso comprar? e o dono do Pronto para anunciar passam a conferir protestos (`ComposicaoImovel::donoAnterior` trocou `protestos_resumo`, desligado na Sollos desde 11/11, por `protestos`). A lista do que cada ficha confere volta a prometer protesto para eles.
- [x] 13/12/2026: revisão final das consultas de pessoa. A API passou a devolver a certidão que falhou depois de pedida (prazo vencido, recusa do CJF), a autorização pendente e a fonte que saiu do ar entre a cotação e o pedido (a Ficha manda `preco_cotado`); PDF do lote com 3 tentativas, depois tudo de volta. Processos diz a Justiça Federal só onde ela é consultada (PR, SC, RS e MG). O nascimento também fica no lote da conta parceira na OficialData, como no kit da escritura; a retenção da Ficha não alcança esse lado.
- [x] 13/12/2026: PDF do lote de processos, protestos e certidões sem original com a marca da Ficha do Imóvel, o número do pedido e QR de conferência. A API usa a lista de contas autorizadas dos relatórios. Falha de gravação conta no limite de três tentativas antes da devolução integral.
- [x] 11/12/2026: seis consultas avulsas de pessoa à venda (entrega 2 da ficha da pessoa): certidão trabalhista, cível do TJ, Justiça Federal, protestos, débitos com a Receita Federal e processos, pedidas por CPF ou CNPJ e estado, pagas por Pix ou crédito do plano, entregues em PDF. A OficialData ganhou `POST /v1/orcamento/documento/{doc}` e `POST /v1/documentos/{doc}` para os seis (`App\Services\Api\DocumentosPessoaApi`, lote R$ 0 da conta parceira, devolução por fonte que não respondeu, PDF do lote com a marca da Ficha para a conta autorizada; certidão original quando disponível) e publica `consultas_pessoa` nas opções (preço do Gratuito por estado e por PF/PJ; `null` onde a fonte não existe ou está desligada). A Ficha lê esse mapa (`ficha.consultas_pessoa`, uma leitura por requisição) e só vende o que tem preço: consulta sem preço some do início, da página, da área e do pedido (404), em vez de virar "Em breve". O pedido pede nome, CPF ou CNPJ, estado e, para CPF, data de nascimento (exigida no servidor; fica em `dados.pessoa`, que a retenção apaga); o motivo da recusa da API chega ao cliente. Área: aba "Consultas da pessoa" em Certidões (`?aba=consulta` abre nela; o resumo ao lado acompanha a aba) e seção em Relatórios. No celular, as três abas de Certidões viram três colunas (antes a pílula passava da tela). Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 11/12/2026: cada ficha diz o que confere no CPF/CNPJ de cada pessoa (Felipe: "deixar mais claro"; entrega 1 da ficha da pessoa). `App\Support\Ficha\ConsultasPessoaFicha` guarda, por ficha, quem é conferido (vendedor, donos anteriores, dono, inquilino, fiador, a pessoa) e os itens em palavras simples, cada um com as chaves de fonte que promete; `ConsultasPessoaFichaTest` chama as composições reais (`ComposicaoImovel`, `ComposicaoInquilino`, `ComposicaoBens`) por pessoa, CPF e CNPJ e em cada estado em que a ficha é vendida, e falha se a ficha prometer o que não consulta, ou se faltar "se for empresa", "se for pessoa física" ou "nos estados atendidos" (processos e certidão cível do TJ não existem em todo estado; Justiça Federal, só PR, SC, RS e MG). O Posso comprar? não promete o estado do domicílio: o pedido da Ficha não pergunta. Aparece como seção "No CPF ou CNPJ, conferimos" na página do produto, também com o portão fechado, e recolhido ("O que conferimos no CPF/CNPJ") nos cartões do início e de Meus pedidos (`partials/consultas-pessoa`). Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px. ⚠️ Pronto para anunciar e os donos anteriores pedem `protestos_resumo`, desligado na Sollos desde 11/11: a lista não promete protesto para eles até `ComposicaoImovel::donoAnterior` passar para a cadeia de `relatorios.composicao.protestos` (custo maior, decisão do Felipe).
- [x] 13/12/2026: imagens cortadas (Felipe: "bugadas"). Fechamento do início: `final.webp` é quadrada e o CSS a recortava em 4:3 no computador e em 210 px de altura no celular, comendo o selo e a base da folha; agora fica quadrada no computador e, na faixa do celular, inteira no centro com o limão do fundo preenchendo os lados (`object-fit: contain`). Telas de conta: a própria `conta.webp` tinha saído do gerador com a pasta cortada na base; refeita no gpt-image-2 médio com o mesmo estilo e o objeto inteiro com margem (original e prompt em `assets-privados/criativos/ficha-visual-2026-12/v2/`). Conferido no Chrome sem tela, claro e escuro, 390, 768, 1366, 1440 e 1920 px.
- [x] 11/12/2026: telas de conta e "Feito para" refeitas (Felipe: "a view de criar conta e login tá ruim"; "a animação chama muita atenção"). Criar conta: só nome, e-mail e senha com Mostrar; saíram "Repita a senha" e a caixa de aceite, o aceite é a frase sobre o botão e o cadastro segue registrando os documentos legais (`CompradorFicha::criarConta`). Entrar: título curto, link "Criar conta grátis" em linha, ajuda do pedido sem conta em uma linha. As duas: coluna de 400 px (a largura máxima do botão do Google), campos de 48 px, uma frase só dos termos para o Google e o e-mail; o botão do Google segue o tema (preto no escuro, redesenha ao trocar) e o iframe dele ganhou `color-scheme: light` para não pintar moldura branca. "Feito para": sem o anel colorido girando; imagem de 56 px com cantos arredondados, borda fina e o nome ao lado (2 colunas no celular). Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 11/12/2026: botão do Google recusado ("The given origin is not allowed for the given client ID") com a origem já cadastrada no console. Causa nossa: `/entrar` e `/criar-conta` saíam com `Referrer-Policy: no-referrer` (helper `tela()` do `AreaFichaController`), e sem Referer o Google não sabe de que site vem o pedido do botão (`gsi/button` 400). Essas duas telas, e o link vencido que mostra Entrar, passam a `strict-origin-when-cross-origin` (para fora vai só a origem, nunca o caminho); os links com assinatura válidos seguem `no-referrer`. Provado no Chrome sem tela trocando só o cabeçalho: `no-referrer` 400, o novo 200.
- [x] 10/12/2026: Plano e crédito no celular: a etiqueta "+R$ 150" do card de plano quebrava em duas linhas; agora fica inteira e desce para baixo de "Crédito" quando falta espaço. Conferido no ar (render da área com o PR #357) em 360, 390 e 1440 px, claro e escuro.
- [x] 10/12/2026: revisão do Vinícius, o que faltava. No computador, o "Feito para" vira cartão quadrado de 116 px (era círculo de 64 px) e continua cabendo na primeira tela de 1280×720 a 1920×1080. Nas telas de conta (`partials/lado-conta`), o exemplo "Meus pedidos" deu lugar a uma imagem grande (`public/images/ficha/conta.webp`, pasta com a ficha e o selo, gpt-image-2 médio), ao lado do título; a imagem encolhe pela altura da janela (42vh). Conferido no Chrome sem tela, claro e escuro.
- [x] 10/12/2026: as imagens do início (`publicos/*.webp` e `final.webp`) passam a levar `?v=` com a data do arquivo, como o CSS. O servidor manda guardar imagem por 1 ano (`immutable`), então trocar o arquivo no mesmo endereço não chegava a quem já tinha visitado.
- [x] 10/12/2026: revisão do Vinícius, parte visual. Saiu o fundo quadriculado (`.fi-hero`, que pinta o fechamento e o topo das páginas de produto, e `.fi-tela__lado`, nas telas de entrar e criar conta): verde liso. As 5 imagens do "Feito para" e a do fechamento foram refeitas como objeto 3D grande, cada público com fundo de uma cor da marca (antes todas verde-escuro com casinha branca, "parecem as mesmas"); gpt-image-2 qualidade média, 2 versões de cada (objeto 3D e foto com gente), escolhida a de objeto. O Nano Banana não serviu: a `GEMINI_API_KEY` é do plano grátis, com limite 0 para imagem. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 10/12/2026 (substituído em 13/12, logado só vê `/app`): cliente logado não vê o marketing (Felipe): início, página de produto e de documento levam à área (`/app/relatorios`, middleware `LogadoFicaNaPlataforma:ficha`); pedir, cotar, pagar, `/planos` e convite seguem abertos. Admin da Ficha segue vendo as páginas (confere produto atrás do portão `admin`). Na área, a marca leva a Meus pedidos e "Ver os planos"/"Trocar de plano" abrem `/planos`, que para o logado lista os quatro planos ali mesmo (o visitante segue indo para `/#planos`). Na OficialData, o mesmo middleware substitui o redirect do `renderLanding` e cobre `/sobre`, que escapava; destino igual ao do login (`AccountContext::rotaInicialParaUsuario`).
- [x] 10/12/2026: área do cliente no mesmo jeito do início (Felipe: "com o mesmo carinho e capricho"; desenho no canvas). Menu "Meus pedidos" (era "Relatórios e certidões"). Meus pedidos sem pedido: os cartões do início (o que cada ficha confere em ícones, preço e Pedir), depois do sinal em linha, bens por CPF como link e 6 certidões avulsas em ícones (`partials/area-catalogo`). Com pedidos: Pix pendente em faixa limão com Pagar, abas da situação com contagem (js/ficha-area.js), uma linha por pedido com ícone e selo; "Criar relatório" virou "Pedir outra ficha" no pé. Pedido pronto: Baixar e Pedir de novo em cima, achados numa caixa da cor do resultado, "antes de assinar" em caixas marcáveis (o porquê fica no title e para leitor de tela). Plano e crédito: faixa escura com o crédito, a barra do que sobra e "o crédito dá para" em fichas; desconto, usuários e renovação em selos; sem plano, os planos para assinar na própria tela; extrato em lista com ícone (a régua segue ligada). Histórico: por mês (`AreaFicha::cartao` ganhou `mes` e `total`), abas e busca na página, valor de cada pedido. Certidões: grade de ícones com prazo curto (`DocumentosFichaPagina::PRAZOS`), duas abas por rádio e :has(), resumo com quadros de prazo e valor. Conferido no Chrome sem tela, 1440 e 390 px, claro e escuro.
- [x] 10/12/2026: "Continuar com Google" em Entrar e Criar conta (ver Área logada), desligado até o `FICHA_GOOGLE_CLIENT_ID` (Como ligar, passo 7). Topo do site: "Criar conta" ao lado do "Entrar" no computador e como primeiro item do menu no celular (no topo do celular não cabe com o tema); o botão claro/escuro fica no topo também no celular, ao lado do "Entrar", e saiu do menu (um controle só). Pedido do Felipe, 10/12. Conferido no Chrome sem tela, claro e escuro, 1440, 390 e 360 px.
- [x] 10/12/2026: palco do topo maior (Felipe: "o mockup com animação ficou muito pequeno"). No computador o palco perdeu a sobra (abas mais perto, "PDF pronto" por cima do pé da folha), ficou mais largo (folha de 410 px) e só encolhe abaixo de ~690 px úteis: 92% no notebook 1366x768, 85% em 1280x600, nunca abaixo de 70%; em janela alta cresce (110% a partir de 760 px, 120% a partir de 860 px). Topo e faixa seguem cabendo de 1280x560 a 2560x1300.
- [x] 10/12/2026: primeira dobra do início (Felipe: "o CTA e a barra Feito para devem caber na tela, notebook, desktop etc"). No computador, `.fi-dobra` envolve topo e faixa com a altura da janela menos o topo fixo (85 px, até 1000 px); o palco encolhe por zoom em degraus de altura (920/840/740/610 px) e o título pela altura. Medido no Chrome sem tela: cabe em 1024x650, 1280x600, 1366x625, 1536x730, 1440x780, 1920x950 e 2560x1300. Celular segue rolando, como no desenho aprovado.
- [x] 10/12/2026: início com menos texto (Felipe: "geração TikTok"; desenho seção por seção no canvas, escolhas dele e, do Planos em diante, as minhas por delegação). Topo: as 4 folhas passam num palco animado só em CSS (Comprar, Vender, Alugar, Captar, 5,5 s cada; linha consultando e depois o achado, carimbo bate e o sinal da esquerda acende junto; `TopoFicha::folhas()`), com 3 sinais, botão e 3 selos com ícone; faixa "Feito para" com 5 públicos em imagem IA (`public/images/ficha/publicos/*.webp`, `TopoFicha::publicos()`). "O que você vai fazer?" vira 3 cartões com o que cada ficha confere em ícones (`EscolhaFicha` perdeu a `folha` e ganhou `confere`), deslizando no celular. Consultas avulsas em grade de ícones com nome curto (`DocumentosFichaPagina::ROTULOS`), abas no celular por rádio e `:has()`. Como funciona em 3 mini telas ("Pague no Pix ou no plano"), WhatsApp como selo Em breve. Imóvel e pessoas: trecho de matrícula inventado, seta "Explicada" e a ficha em 4 linhas. Planos em cartões com o bônus do crédito em selo limão. Perguntas: 6 com ícone e resposta desenhada (saíram "Quanto custa" e "WhatsApp", já respondidas na página). Fechamento com a chave sobre a ficha (`public/images/ficha/final.webp`). Movimento reduzido: tudo parado. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px, e com movimento reduzido.
- [x] 10/12/2026: nome da página e prévia de link. O `<title>`/`og:title` do início mostrava "Protestos" e o de cada ficha mostrava o título do último passo do exemplo ("Certidão de IPTU", "Escritura"...): laço `as [..., $titulo, ...]` na view sobrescrevia o `$titulo` do controlador, que o layout lê. Variáveis renomeadas em `inicio`, `produto` e `partials/exemplo`; teste confere o nome de toda página pública. Imagem de compartilhamento (`public/images/ficha/compartilhar.png`, 157 KB) regenerada com a chamada "Antes de captar, vender ou alugar, puxe a ficha." (`MarcaFicha::CHAMADA`, também no `og:image:alt`) e a folha no estilo atual. Para gerar sem chromium no host: `scripts/marca/gerar-pecas-ficha.py` com um `chromium` no PATH que roda o google-chrome da imagem do robô como root.
- [x] 09/12/2026: faixa final do início, "Antes da chave, a ficha.", com o "ficha" no desenho da logo (marca-texto inclinado e pingo do i em telhado), no lugar da caixa limão. O grupo do "ficha" saiu de `partials/logo` para `partials/logo-ficha-grupo`, usado pela logo e por `partials/logo-palavra`; o texto "ficha" segue no título para leitor de tela. No topo da página a palavra continua na fonte do texto (a logo já está a 80 px). Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 09/12/2026: slogan e botões do início. Título "Antes de captar, vender ou alugar, puxe a ficha." ("puxar a ficha" é como o corretor fala e repete a marca), apoio mais curto. Botão principal do topo e da faixa final: "Puxar uma ficha", que leva à escolha (`#fichas`); "Começar grátis" saiu, porque o teste grátis ainda não existe. A criação de conta virou link na nota ("Criar a conta é grátis. Você só paga a ficha que pedir."). Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 09/12/2026: "Precisa só de um documento?" com um ícone por consulta (`DocumentosFichaPagina::ICONES`, 12 sem repetir; novos no traço Lucide: cadeado, mapa, enviar, sino, recibo), em quadrado neutro à esquerda do nome. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 09/12/2026: "O que você vai fazer?" mostra a ficha em PDF em vez de descrever (desenho aprovado pelo Felipe no canvas, 09/12). Opções em dois grupos pelo andamento do negócio: "Antes do negócio" (comprar ou vender, captar, alugar) e "Depois do sinal" (Vigia e Kit da escritura, que seguem visíveis com "Em breve" enquanto o portão estiver fechado). "Quais imóveis essa pessoa tem?" sai das opções e vira link abaixo delas. Cada painel: nome, pergunta, botão e a folha de exemplo com carimbo, linhas com o achado ("Nada consta", "1 protesto", "Penhora") e o que fazer; um sinal por ficha (Captar verde, Comprar amarelo, Alugar vermelho), dados em `EscolhaFicha`. A folha monta (linhas, carimbo, caixa) quando a seção aparece na tela; sem JavaScript ou com movimento reduzido, fica parada. Tablet e celular: botões lado a lado com nome curto, folha só com título e achado, botão de pedir depois dela. Conferido no Chrome sem tela, claro e escuro, 1440, 900 e 390 px.
- [x] 09/12/2026: menu do topo na mesma ordem das seções do início (Fichas, Consultas avulsas, Como funciona, Planos); teste compara as duas ordens.
- [x] 09/12/2026: menu do topo leva às seções do início (Fichas, Como funciona, Planos, Consultas avulsas) em qualquer página, fixo na rolagem e com o item da seção na tela grifado. `/certidoes` vira 301 para `/#documentos` (view apagada); `/planos` sem plano escolhido leva a `/#planos` e `/planos?plano=...` segue como o passo de assinar. Botões "Ver os planos" da área logada apontam para a seção.
- [x] 09/12/2026: vitrine nova (branch `claude/ficha-lp-nova`). Início: topo claro "Pare de perder a tarde atrás de matrícula e certidão.", tela do sistema com imóvel e vendedor, escolha "O que você vai fazer?" com 6 opções e painel animado (rádio + `:has()`, sem JavaScript, sem animação com `prefers-reduced-motion`), consultas avulsas em 3 grupos, como funciona com o selo "Pelo WhatsApp: em desenvolvimento", diferenciais com a marca no PDF "Em breve", planos, 8 perguntas. Página nova `/documentos/{slug}` (você recebe, exemplo, para que serve, mapa de cobertura, tenha em mãos, prazo, de onde vem, validade, ficha relacionada); `/certidoes` vira "Consultas avulsas". Página da ficha sem preço (sai "Quanto custa", barra fixa e `ficha-precos`). Cobertura derivada do código: matrícula 27 UFs, inteiro teor 23, prévia/nacional/qualificada 26 (sem MA), ônus 14 + 4 sob orçamento e propriedade 19 + 8 (amostra da tabela pública), e-Protocolo 23 e monitor 15 (listas dos robôs, teste compara), IPTU 42 cidades. Conferido no Chrome sem tela, claro e escuro, 1440 e 390 px.
- [x] 09/12/2026: gaveta dos pedidos (certidões e relatórios) refeita em `partials/gaveta` + `js/ficha-painel.js`: entra deslizando com o selo limão do item, sai mais rápido; topo com nome, para que serve e X; esqueleto enquanto o formulário carrega e aviso com página inteira depois de 12 s; no celular vira folha que sobe, fecha arrastando o topo, o resumo tem o botão preso no pé e a seta volta do formulário ao resumo; tipos de relatório em pílulas; formulário na gaveta sem o título repetido. Movimento reduzido respeitado. Conferido no Chrome sem tela, claro e escuro, 1440, 1280 e 390 px.
- [x] 09/12/2026: registro da escritura no cartório (e-Protocolo) à venda nos documentos avulsos: PDF pela API de anexos, prenotação cotada no robô, acompanhamento sem PDF com avisos de exigência e custas. Conferido no Chrome sem tela, claro e escuro, 1366 e 390 px.
- [x] 09/12/2026: monitor do cartório junto do Vigia, opcional e pago à parte (botão no Vigia, pedido já preenchido, situação no Vigia). Conferido no Chrome sem tela, claro e escuro, 1366 e 390 px.
- [x] 09/12/2026: monitor da matrícula avulso à venda nos documentos avulsos (cotação no robô, acompanhamento sem PDF, e-mail no fim). Conferido no Chrome sem tela, claro e escuro, 1366 e 390 px.
- [x] 09/12/2026: pesquisa prévia no Brasil inteiro à venda nos documentos avulsos (estados marcados, taxa uma vez, um PDF só). Conferido no Chrome sem tela, claro e escuro, 1366 e 390 px.
- [x] 08/12/2026: Vigia até a escritura construído atrás do portão `FICHA_VIGIA=admin`: rodadas semanais de processos e protestos, matrícula no início e na véspera, avisos por e-mail e WhatsApp da OficialData, relatório final.
- [x] 08/12/2026: a área mostra todo relatório do catálogo (Felipe: "precisa deixar bem amostra esses kits, consultas, relatorios e tudo mais que formos desenvolvendo"): Posso alugar? e Kit da escritura (portão) entram, Vigia aparece "Em breve"; a lista fixa de três saiu.
- [x] 07/12/2026: Kit da escritura construído atrás do portão `FICHA_KIT_ESCRITURA=admin`: mapa dos estados, até 4 vendedores, área com a lista dos documentos emitidos.
- [x] 07/12/2026: Certidão de IPTU deixa o "Em breve" e entra à venda nos documentos avulsos, a R$ 7,90 fechado.
- [x] 07/12/2026 — Área da conta em `/app/*`, com certidões avulsas em `/app/certidoes` e redirecionamento dos links antigos.

- 2026-12-07: certidões avulsas dentro da conta (Felipe: "em /conta/pedidos também consiga emitir as certidões
  da ONR de maneira avulsa"): tela `/conta/documentos` ("Certidões avulsas" no menu lateral; no celular, pelo
  botão "Pedir certidão" no topo de Pedidos e no estado vazio), com os documentos à venda em dois grupos (do
  imóvel; por CPF ou CNPJ). Cada um abre o formulário de documento que já existia, que logado fica na área e
  usa crédito, saldo e desconto do plano.
- 2026-12-07: devolução ao assinante corrigida (antes de o primeiro assinar): o cartório devolvido volta
  inteiro e só o serviço leva a proporção do desconto do plano (`PedidoFichaService::naProporcao`, com o
  `devolvido_cartorio` da API). Antes, com 20% de desconto, voltavam 80% do emolumento pago.
- 2026-12-07: **Posso alugar? aberto a todos** (Felipe: "pode abrir pra todos e arrumar a landing page"):
  `FICHA_POSSO_ALUGAR=todos` no `.env.ficha`. Com a ficha aberta, o início fala de compra e de locação
  (título, apoio, catálogo, passos, "Como ler", card dos corretores levando ao Posso alugar?, dúvida sobre
  a autorização do inquilino e chamada final); fechada, volta ao texto só de compra. O exemplo do topo
  do Posso alugar? não acendia ao marcar "Vou alugar" (faltava a regra no `ficha.css`).
- 2026-12-06: Posso alugar? com fiador opcional pela API, atrás de `FICHA_POSSO_ALUGAR` (padrão `admin`).

- 2026-12-05: termos, privacidade e "Conheça a OficialData" da Ficha davam 404 (rodapé, entrar, criar conta, planos e pagamento); agora levam à OficialData. Testes da trava de certidões fixam o padrão em vez de herdar o `.env` da OficialData.

- 2026-12-05: CTA do topo refeito: botão diz a ação, total em destaque embaixo, rótulo do estado visível, bloco escuro nos dois temas com o botão limão; fecho da home "Conferir um imóvel".

- 2026-12-05: marca nova no ar com o PR do logo: logo "Pingo" em vetor, favicon limão, banner de compartilhamento, slogan "Antes da chave, a ficha." e logo no PDF.
- 2026-12-05: home reordenada (Como funciona logo após as consultas), topo fixo e catálogo no padrão da OficialData.
- 2026-12-04: pesquisa qualificada à venda pela loja (cotação no robô; resposta dos cartórios sem leitura ainda). Nenhum pedido real.

- 2026-12-03: "Quem foi dono antes" (cadeia dominial) à venda pela loja: orçamento grátis, aprovação com Pix. Nenhum pedido real.
- 2026-12-03: certidões por tipo do RI Digital à venda pela loja (ônus, propriedade, outras), cotação no robô. Nenhum pedido real.
- 2026-12-03: documentos avulsos do ONR (matrícula, inteiro teor, pesquisa prévia) à venda pela loja, preço do Gratuito,
  e desconto dos planos 10/15/20/25. Nenhum pedido real ainda.

- 2026-12-03 — Menu lateral com fundo liso nos dois temas e acesso ao perfil pelo nome, acompanhado do plano vigente da conta.

- 2026-12-03 — Unificadas as margens e a largura de todas as telas autenticadas, inclusive Equipe, Nova ficha e os estados de Pedidos.

- 2026-12-03 — A área ganhou Meu perfil, saldo sempre visível e triagem de pedidos por situação no admin.

- 2026-12-03 — Pedidos centraliza as três opções da primeira compra e o fichário. Plano e crédito mostra crédito e saldo lado a lado, com extrato e gestão da assinatura abaixo.

- 2026-12-03: a lista "antes de assinar" da tela passou a tirar o IPTU quando a certidão vem negativa, como o PDF.
- 2026-12-03: cópia de segurança própria, acesso entre os bancos fechado e restos da Ficha tirados do
  banco `oficialdata`.
- 2026-12-03: **virada feita**: a Ficha roda no banco `ficha`, com contêineres e configuração próprios, e
  orça pela API. Provado sem custo: páginas, login do admin, orçamento do imóvel. Nenhum pedido pago ainda.
- 2026-12-03: área logada refeita pelo protótipo aprovado (fichário de pedidos, ficha com carimbo e lista
  marcável, nova ficha com matrícula ao vivo e recibo, régua do crédito, uso da equipe, pedido sem conta
  com a mesma ficha). Ver "Área logada" em Visual.
- 2026-12-03: Ficha independente, 2ª parte: motor dos relatórios trocável (`MotorRelatorios`); no papel ficha
  tudo pela API. Colunas novas em `ficha_pedidos` (delta no PR).
- 2026-12-03: **a Ficha vai ser independente** (Felipe): banco, contêineres e configuração próprios, e os
  relatórios só pela API da OficialData, sem pagar nada a ela. 1ª parte: API de relatórios, fechada
  ([relatorios.md](../plataforma/api/relatorios.md)). A Ficha no ar ainda usa o banco `oficialdata`.
- 2026-12-03: 🔴 corrigido no mesmo dia, antes de qualquer pagamento: com o cliente próprio da Ficha (#131),
  o Asaas passou a ter CPF repetido, e a OficialData, que acha o cliente pelo CPF, poderia pegar o
  criado por um visitante da Ficha (fatura no e-mail errado). O da Ficha leva `ficha:user:{id}` e a
  busca por CPF o ignora.
- 2026-12-03: login com senha (Felipe): `/entrar` com e-mail e senha, `/criar-conta`, `/senha` e
  `/senha/{nonce}`; o link de `/entrar/{nonce}` virou confirmação do e-mail. Compra sem conta continua
  (decisão dele).
- 2026-12-03: os quatro planos aparecem no início (Felipe), com a venda ligada; "Assinar" abre
  `/planos?plano=<código>` já no formulário do plano. Cartão único em `ficha.partials.plano`.
- 2026-12-03: **venda LIGADA** (Felipe: "liga ai"), sem pedido real ainda: tabela `ficha_pedidos` criada
  à mão, os quatro planos semeados, `FICHA_URL` e `FICHA_COMPRA=true` no `.env`, caches e workers
  refeitos. Conferido ao vivo: páginas de pedido, planos e entrar; cotação real grátis (Quais imóveis
  SP R$ 86,52; Posso comprar? Campo Grande R$ 150,92), sem criar conta nem Pix. Indexação segue
  desligada (`FICHA_INDEXAR`).
- 2026-12-03: antes de ligar a venda: cliente do Asaas próprio da conta da Ficha (antes, quem
  digitasse o CPF de um cliente punha a cobrança no cadastro dele); pedido do "Pronto para anunciar"
  grava a finalidade "Análise para anunciar imóvel à venda" e pede a data de nascimento "do dono".
- 2026-12-03: `/certidoes` tem um nome só para quem lê, "Documentos avulsos" (menu, caminho, título e
  aba; a URL não mudou). No "Pronto para anunciar", o aceite obrigatório virou "Sou o dono ou tenho
  autorização para anunciar este imóvel, e vou usar o relatório só para isso." (Felipe); antes pedia
  interesse na compra a quem vende.
- 2026-12-03: visual da LP v1 em todo o site, na área do cliente, no e-mail e no símbolo do PDF.

- 2026-12-02: equipe do plano: o dono convida pelo e-mail, o colega entra pelo link sem senha e pede
  com o crédito e o saldo da conta; pedidos da conta visíveis a todos com quem pediu; colega não mexe
  no plano. Desligada com a venda. Novo: `ficha_pedidos.autor_user_id`.

- 2026-12-02: assinatura mensal com quatro planos (crédito em reais que não paga cartório, desconto
  em todo pedido, sobra que passa um mês), páginas `/planos` e `/conta/plano`, pedido logado pago com
  crédito e saldo antes do Pix. Desligada com a venda.
- 2026-12-01: "Quais imóveis essa pessoa tem?" à venda pela Ficha (desligada com a venda): é o R3
  Busca de bens da OficialData, mesmo preço (R$ 49 + por estado a pesquisa no cartório; SP PF
  R$ 86,52), PDF com a marca da Ficha. Finalidade obrigatória; dados da pessoa pesquisada saem em
  6 meses. O Pix da Ficha sai no valor exato do pedido (`pedidoExato`), fora do depósito mínimo, que
  é regra de recarga: antes, produto abaixo do mínimo falharia com "Valor mínimo de recarga".
- 2026-12-01: "Pronto para anunciar" à venda pela Ficha (desligada com a venda): modo `anunciar` do
  R2, R$ 59 + cartório sem extra por dono (Felipe), o dono leva só processos (TJ e TRF da UF), sem donos
  anteriores, PDF e checklist próprios. Composição única em `ComposicaoImovel::pessoa()` para execução,
  orçamento e cobertura prometida. Na OficialData ainda não há tela para o modo.
- 2026-12-01: dados do vendedor (CPF, nome, nascimento) saem do pedido 6 meses depois da compra
  (`ficha:apagar-dados-vencidos`, 03:40, mesmo com a Ficha desligada); a página e o e-mail avisam o
  prazo do PDF. Limite por IP medido em produção: cabeçalho de IP falso é ignorado (o Traefik não
  repassa o do visitante). Se a Cloudflare virar proxy (nuvem laranja), medir de novo.
- 2026-12-01: PDF do R2 comprado na Ficha sai com a marca dela (`MarcaPdf`, pela `composicao.marca` do
  pedido, porque quem monta é o worker), sem textos de saldo, plataforma e suporte da OficialData. A
  conferência de autenticidade continua em `oficialdata.com.br/v/`.
- 2026-12-01: área logada com entrada pelo link no e-mail e "Meus pedidos", desligada com a venda.

- 2026-12-01: compra avulsa do "Posso comprar?" (Pix, sem login), desligada. Delta de banco pendente
  em produção.

- 2026-12-01: site da Ficha (marca por host, seis produtos, certidões, 404 próprio), desligado em
  produção. Testes: `tests/Unit/Ficha`, `tests/Feature/Ficha`.

- [x] 2026-12-07 — Certidões avulsas em duas colunas no desktop e com atalhos por grupo no celular.
- [x] 2026-12-07 — Pedido de certidão no painel lateral da conta, em tela cheia no celular.

- [x] 2026-12-07 — Clique no fundo fecha o painel de certidões e o detalhe em Pedidos.

- [x] 2026-12-07 — Relatórios e certidões reúne a busca, o filtro de equipe e os documentos por situação em /app/pedidos.

- [x] 2026-12-07 — /app/relatorios abre o formulário de criação em painel e recebe os links antigos de /app/pedidos.
- [x] Certidões avulsas têm ícones próprios e resumo antes do formulário, com comparação entre matrícula de consulta e inteiro teor.
