---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [produtos, assistente, ia, beta]
---

# Clara — assistente de IA da OficialData

> **Próximo passo:** [design do copiloto híbrido](hibrido-design.md). Já no ar dele: corpus de pedidos,
> freios de uso e, desde 10/11/2026, a **consulta à la carte e o ato de cartório confirmados no chat**.
> **Aberta a todos desde 21/11/2026** (selo "Beta"). Falta: relatório (pacote) pelo chat, doca de operação e
> resultado longo voltando à conversa.

## Contexto

A Clara em `/app/assistente` ajuda o operador a consultar dados locais da própria conta e a preparar atualização de valor, cumprimento de sentença, custo de processo e simulação tributária em cartões na conversa. Desde 21/11/2026 está **aberta a toda pessoa autenticada**, dona ou membro, cada uma com as próprias conversas; impersonação nunca conversa. O gate (`AcessoAssistente::permitidoPara`) é conferido nas operações, no job e em cada ferramenta; `assistente.aberto_para_todos = false` volta ao piloto (admin na própria conta + contas liberadas na ficha) sem deploy. Entre 13/11 e 21/11 era só admin; de 18/11 a 21/11, mais a lista de piloto. A apresentação `/app/assistente/conhecer` é visível a usuários autenticados e não abre conversa nem chama IA.

## Estado atual

- [x] 20/12/2026 — A Clara mostra o [selo de cota](../../plataforma/design-system/README.md#selo-de-cota-por-fonte) no catálogo, nos roteiros e na oferta por nome. A cesta agrupa as unidades usadas pelo pedido. Ao confirmar, a cesta refaz a cotação e exige nova confirmação se o valor fechado mudou. A busca de CPF por nome respeita a mesma cota de Consultas.

- [x] 06/12/2026 — Na localização de pessoa sem CPF, a ficha pede o nome civil em texto livre e entrega só a busca do CPF no chat após confirmação.

- [x] 13/11/2026 — Quatro calculadoras em cartões inline, com editor ampliável, rascunho por tipo na conversa, preenchimento por campos ou mensagem e confirmação antes de salvar. [Contrato](#cálculos-em-cartões--13112026).

- [x] 13/11/2026 — Identidade Clara aplicada ao início, apresentação, chat (respostas ao vivo e histórico), sidebar, Ctrl+K e origem dos lotes. Prompt identifica a Clara e orienta linguagem clara, acolhedora e profissional. 12 testes/75 asserções e Pint aprovados; 16 cenários Chromium em 390/1440 px, claro/escuro, sem overflow nem erros JS, com alternância de tema. Evidências em `/tmp/clara-visual/`; nenhuma chamada paga ao modelo nesta entrega.
- [x] 13/11/2026 — Destaque no topo de `/app/dashboard`, mantendo ferramentas e “Ver painel”. Cliente vê “Em breve” e apresentação; admin vê campo, sugestões e continuidade. `POST /app/assistente/iniciar` preserva o pedido na sessão, sem texto na URL. **Desde 26/11/2026 (pedido do Felipe) abre conversa NOVA e a tela envia o pedido sozinha**; antes caía na última conversa com o texto parado na caixa (ver Log). Sidebar abaixo de Início compartilha o gate. 12 testes/75 asserções e Pint aprovados; Blade real com usuários sintéticos, Chromium em 390/1440 px, claro/escuro. Capturas em `/tmp/inicio-assistente-visual/`; sem chamada paga ou sessão real de cliente.
- [x] 13/11/2026 — Corrigida a faixa branca acima do envio no modo escuro: `--assistente-fundo` era consumida sem declaração e caía em `#fff`. Agora resolve para superfície clara/canvas escuro; CSS versionado por `filemtime`. Revisão da conversa com histórico simulado nos dois temas e tamanhos, incluindo alternância.
- [x] Chat com histórico no banco, privado do ator, limite de 40 mensagens por dia, até três rodadas de resposta e ferramentas fechadas.
- [x] `contexto_conta`: contagens de processos/clientes e até cinco cálculos recentes; `buscar_processos`: até dez processos da conta; `abrir_tela`: destinos fixos da plataforma.
- [x] `processos_movimentados`: quais processos do acervo tiveram movimentação nos últimos N dias (1 a 30), com contagem por processo, data da última e flag de monitoramento. Conta pela **data do ato** (`processo_movimentacoes.data`), não pela data de captura, e exclui arquivado. Leitura local, gratuita, sem origem externa; o texto da movimentação vai só para a tela, nunca ao modelo.
- [x] `calcular_custo`: valida entradas e usa `MotorCustoProcesso`; a prévia não grava. O usuário vê premissas globais e, por linha, tipo, memória, início, duração aplicada, alocação, reembolso e total. Só a confirmação humana grava, com token de dez minutos vinculado à sessão e de uso único.
- [x] A última rodada da IA não oferece ferramentas e rejeita chamada inesperada, sem executá-la.
- [x] Componente revisado em Chromium com dados simulados, em 1440 e 390 px, nos temas claro e escuro; sem transbordamento e com premissas e botão desabilitado legíveis.
- [x] Revisão em sessão autenticada real (render do `/app/assistente` como ator 1 + Chrome headless), em 1440 e 390 px, claro e escuro, nos estados vazio, prévia e confirmação habilitada: sem transbordamento horizontal, foco visível no CTA e memória legível nos dois temas.
- [x] A tela consome os tokens de `resources/css/dark-theme.css` em vez de redefinir uma paleta própria. Antes o assistente pintava CTA `#1d4ed8`, superfícies `#172033`/`#111827` e bordas `#475569` — outro azul e outro cinza que o resto do app, nos dois temas. Agora: ação `--ui-action-solido`, superfície `--ui-surface`, bolha do usuário `--ui-surface-strong`, foco `--ui-focus`; os hex após a vírgula são fallback só da prévia isolada.
- [x] `Conferir premissas e memória` ganhou triângulo de abrir/fechar. O `display:flex` no `summary` apagava o marcador nativo, então o controle retrátil não tinha nenhuma pista; alvo de toque segue 44 px.
- [x] `/app/assistente` entrou no `PaletteRegistry` com gate `assistente`, a mesma regra da rota e da sidebar. É o catálogo que alimenta o Ctrl+K e o `Breadcrumb`; sem a linha a tela não aparecia na paleta nem tinha rótulo na topbar.
- [x] Histórico de conversas na tela (direção A, gaveta lateral): barra com ☰ · título · ＋, gaveta por cima no
  celular e fixa a partir de 1024 px, busca por título, lista paginada de 20 agrupada em Hoje / Últimos 7 dias / mês,
  renomear e "Excluir" (que ESCONDE: grava `arquivada_em` + `encerrada_em`, nada é apagado) e "carregar mensagens
  anteriores". Título automático vem do primeiro pedido, cortado em 60 caracteres, sem chamada ao modelo.
  Design: [historico-conversas-design.md](historico-conversas-design.md).
- [x] `catalogo_fontes`: panorama do catálogo por tipo de pessoa (PF/PJ) — 12 grupos com contagem de
  disponível / não entrega agora / sem integração e até 5 nomes de exemplo; com `grupo`, o detalhe daquele
  grupo (chave, preço DESTA conta, estado e motivo, requisitos do alvo, cobertura, prazo e avisos de LGPD).
  Leitura de config + registry: R$ 0, nenhuma origem tocada. O estado vem de `grupos()`, **nunca de
  `pronta()`** — fonte pronta ainda pode não vender por manutenção comercial, breaker, janela, fonte sensível
  sem liberação da conta ou depósito pendente.
- [x] **UM detalhe de grupo por turno** (`assistente.catalogo_grupos_por_turno`, teto próprio no
  `OrcamentoTurno`, separado do de ferramentas). O 2º pedido é recusado ANTES de gastar ferramenta: nenhum
  cartão é pintado e o modelo recebe o porquê no `function_call_output`. O catálogo inteiro continua
  alcançável — cada grupo do panorama é um botão que abre o detalhe por `POST /app/assistente/catalogo`,
  **sem turno de IA, sem consumir mensagem do teto diário e sem custo** (a rota devolve o mesmo payload da
  ferramenta, menos a `orientacao`, que é ordem ao modelo).
- [x] `buscar_alvo`: acha cliente ou participante do acervo por nome ou documento (casa também pelos dígitos,
  porque o cadastro tem gravação com e sem máscara) e devolve PF/PJ. Só lê — alvo novo nasce na tela.
- [x] `abrir_tela` ganhou `investigacao` e `bens`, com o gate da conta conferido (`BuscaBens`): tela fechada
  devolve `indisponivel` em vez de um botão que levaria a 403.
- [x] Resultado de ferramenta virou PAINEL, não parágrafo. O grupo do catálogo renderiza uma linha por fonte
  com caixa de marcar, preço, selo (`Na cota`, `Chega em até 3D`, `Exige finalidade (LGPD)`, estado quando não
  vende) e o que falta do alvo em português; rodapé com contagem, total ao vivo, `Marcar todas` e o botão
  `Consultar selecionadas`, que leva a `/app/consultas?fonte=a,b&alvo=participante:ID` — a tela confirma e cobra,
  o chat não. Alvo achado por `buscar_alvo` é escolhido na própria conversa e entra no atalho. Acima de 7 fontes,
  as **5 primeiras** ficam à vista e o resto espera um clique.
- [x] **Recorte por estado (`uf`) e primeira resposta que orienta em vez de despejar.** Metade do
  catálogo vale só para certos estados, e sem recorte o grupo judicial de PF abria 89 fontes — 62 de
  tribunais que não julgam o alvo. `EscopoUfFonte` é a tradução única de "em que estados esta fonte
  entrega" (declaração `uf_escopo` do catálogo → mapa da própria fonte em `CoberturaUf` → sem recorte
  = nacional ou UF como parâmetro; quem atende as 27 conta como nacional, senão o filtro esconderia o
  SINTEGRA de quem pediu um estado). Com `uf`, o grupo judicial PF cai para 27 fontes e o resultado diz
  quantas ficaram fora (`outros_estados`); sem `uf`, a cobertura NACIONAL vai à frente na lista e nos
  exemplos, e o resultado conta quantas dependem do estado (`depende_da_uf`) para a resposta recomendar
  o que serve e PERGUNTAR o estado numa frase. O clique no grupo carrega a mesma UF do cartão.
- [x] **Cartão repetido não volta à tela.** `paraModelo()` manda ao modelo só os pares de texto, então
  ele não sabia o que a pessoa estava vendo e repetia o panorama a cada mensagem — dizer "é de São
  Paulo" devolvia o catálogo inteiro outra vez e depois as mesmas 89 certidões (09/11/2026).
  `HistoricoConversa::cartoesCatalogo()` lista os cartões já na tela (`PF:grupo:UF`), o turno os
  anuncia nas instruções ("Já na tela") e a recusa acontece ANTES de gastar ferramenta, com o caminho
  no `function_call_output`: abrir o grupo com `uf`, não o panorama de novo.
- [x] **O grupo abre INLINE, dentro da linha clicada**, e o segundo clique fecha sem nova chamada. O
  cartão ia para o fim do log, longe do clique; agora nasce no `assistente__panorama-corpo` da própria
  linha, sem a casca de cartão (moldura dupla) e sem repetir o título que a linha já diz. A seta deita
  e levanta (`aria-expanded`), cada fonte com recorte ganha o selo `Só SP/MS` e o rodapé diz quantas
  ficaram fora do estado.
  Desde 12/11/2026 abre e fecha **deslizando** (grid `0fr→1fr` + fade, ~0,26 s): `hidden` virou `inert`,
  o corte (`overflow:hidden`) sai 320 ms depois de abrir para a cesta voltar a ser `sticky`, e a seta
  pulsa enquanto o primeiro clique busca o grupo.
- [x] Panorama é a porta do catálogo, não uma vitrine de nomes: 12 grupos em uma linha cada (rótulo, quantas
  entregam agora, seta), **sem os 5 nomes de exemplo** — eles continuam indo ao MODELO, que é quem precisa
  deles para escolher o grupo. Rodapé de cartão não se repete: `nota()` descarta a frase que já apareceu nas
  últimas quatro (era "Nada foi consultado nem cobrado." cinco vezes na mesma resposta).
- [ ] Trilha visível na topbar: `TopbarComposer` calcula `topbarTrilha`, mas nenhuma view consome hoje. É condição da plataforma inteira, não desta tela.
- [x] **Consulta pelo chat, com confirmação (incremento 2, 10/11/2026).** A ferramenta `preparar_consulta`
  (e o botão `Consultar selecionadas` dos cartões, por `POST /app/assistente/consulta/preparar`, sem turno de IA)
  confere alvo, fontes e dado faltando a R$ 0 e devolve um de quatro estados: `falta_alvo`, `falta_dado` (com o
  rótulo de cada campo — placa, telefone, matrícula/cartório/município/UF, nascimento…; o modelo pede tudo numa
  mensagem e o cartão também aceita digitar ali), `nada_aplicavel` ou `pronta`. Só `pronta` guarda o pedido no
  servidor (30 min) atrás de um token que o modelo nunca recebe. O cartão mostra o preço **da tela**
  (`consulta/cotar` chama `ConsultaController::calcularCustoFontes`) e o botão `Confirmar e consultar`
  (`consulta/confirmar`) executa por `ConsultaController::executarFontes` — o caminho único de dinheiro, com
  `pedido_busca` como idempotência. Não há preço, cota, saldo nem estorno reimplementado em `CestaConsulta`.
  Alvo fora do acervo é aceito por CPF/CNPJ e **só é cadastrado no clique** (`resolverAlvo` da tela; nome e
  "guardar como" no cartão). Finalidade de LGPD é digitada pela pessoa. **Ato de cartório vai sozinho** (um por
  pedido), com caixa de autorização própria, e depende de `ASSISTENTE_FAIXA3_ATIVA` — ligada em produção em
  10/11/2026 por aprovação do dono. Tetos do `PoliticaUso` valem no clique (R$ 20/dia ordinárias, R$ 100/dia
  cartório); recusa por teto, saldo ou finalidade **não queima** o pedido. Depois do clique a conversa mostra a
  situação do lote (`consulta/pedido/{uuid}`, leitura local) e o botão `Ver resultado`, que abre a tela do lote —
  o resultado não é redesenhado no chat. O lote nasce com `origem = assistente` ("Assistente IA" na trilha).
  **Limites desta entrega:** um alvo por pedido; cartão nascido de clique (sem turno) não entra no histórico da
  conversa; resultado que chega horas depois não volta sozinho à conversa; continua piloto administrativo.
- [x] **Pastas de processos: ler e organizar (11/11/2026).** `pastas_processos` lista as pastas da conta com a
  contagem e os processos sem pasta; com o nome de uma pasta (ou "sem pasta"), os 20 processos mais recentes
  dela — leitura local, direta, R$ 0. `organizar_pastas` PROPÕE criar, renomear, excluir pasta, pôr ou tirar
  processos (por número CNJ, conferido contra a conta); a mudança só é gravada no clique do cartão
  (`POST /app/assistente/pastas/confirmar`, token de uso único de 15 min que o modelo não recebe). Mexe só em
  `processo_pastas` e no pivô: nunca apaga processo, não toca monitoramento nem saldo. Serviço:
  `App\Services\Assistente\PastasProcessos`.
- [x] **Entrada suave de texto e cartões (12/11/2026).** Cada gota do conta-gotas entra num `<span class="assistente__gota">`
  que acende em 0,45 s e vira texto puro no `animationend`; a velocidade persegue o alvo em ~0,3 s em vez de
  saltar a cada rajada. Cartão ao vivo (`surgir` em `result()`) acende subindo e as linhas descem em cascata
  (45 ms, teto de 10); vários cartões do mesmo turno entram em fila. Histórico reaberto não anima; movimento
  reduzido desliga tudo. Validado headless com stream simulado, claro/escuro, 1440/390 px.
- [x] **Conversas no admin e custo por turno (18/11/2026).** `/app/admin/assistente/conversas` (Sistema → Conversas do
  assistente, `AssistenteConversasController`, `EnsureAdmin`): lista de toda conta com quem falou, turnos, incompletos,
  tokens e custo, filtro 7/30/90 dias e busca por pessoa/e-mail/título; a transcrição mostra pergunta e resposta SEM
  máscara, ferramentas, cartões (JSON, cortado em 20 mil caracteres), incompleta, tokens, custo, rodadas, duração e modelo.
  Conversa arquivada pela pessoa aparece marcada. **Cada abertura grava `ver_conversa_assistente` em `admin_action_logs`**
  (Auditoria). Medição: `ConversaAssistente::uso()` soma os tokens das rodadas e o job grava via `RegistrarUsoTurno` na
  mensagem que fecha o turno (também no turno que falhou) e no ledger `provedor_custos`. Custo é estimativa pela tabela
  do modelo, sem desconto de cache; turnos anteriores a 18/11 aparecem "não medido".
- [x] **Recomendação pergunta o objetivo antes (20/11/2026).** Na conversa 37, "quais outras consultas você
  recomendaria" depois da CNDT abriu "Patrimônio e ativos" por conta própria, com veículo por placa e fonte em
  manutenção, e perguntou o estado antes do objetivo. Agora:
  - **Alvo em foco:** `HistoricoConversa::alvoEmFoco` informa ao modelo o alvo e as fontes já pedidas (tipo, id e
    chaves; nunca o nome). Uma busca que só reencontra esse alvo não pinta outro cartão.
  - **Objetivo antes do catálogo:** com alvo em foco, algo já pedido e nenhum roteiro escolhido, um grupo do catálogo
    sem fonte pedida pelo nome é recusado e o modelo vai ao `roteiro_consulta` com pauta "". A trava fica no código.
    A exceção é a pessoa nomear o grupo.
  - **Lista de roteiros com hipótese:** os roteiros que usam o que já foi pedido vêm primeiro
    (`usa_o_ja_consultado`). A orientação manda dizer a hipótese e perguntar o caso.
  - **Prompt:** perguntar o objetivo não é pedir justificativa.
  - **Cartão do catálogo limpo:** quando a Clara abre o grupo, fonte parada e fonte que parte de identificador não
    citado (placa, matrícula, SQL, CAR, telefone…: `App\Support\Consultas\IdentificadorDeObjeto`) saem da lista e
    viram a linha "Tem placa?". O clique no panorama e a tela de Consultas seguem mostrando tudo. Roteiro não filtra,
    porque a pauta já traz o objeto.
  - **Um aviso só:** "Abrir consultas" sai ao lado de cartão que já consulta, e o cartão com cesta não repete
    "Nada foi consultado".
- [x] 26/11/2026: **Pedido que não temos, e empresa dita só pelo nome** (conversa 46, 25/11: conta nova, "e-mails da
  BD de Juiz de Fora, TI ou produção"). A Clara perguntou duas vezes a mesma coisa, chamou `localizar_pessoa` (só PF)
  para empresa, recebeu erro seco e pediu "nome completo ou CNPJ" sem dizer o que entregaria; o corpus gravou o turno
  como conversão. Agora:
  - **Pauta `contato_empresa`** (PJ): `contato_da_empresa` (e-mail e telefone declarados à Receita, `cadastro`, R$ 0),
    `socios_da_empresa` e a linha de autoconsciência `contato_por_setor` (contato de funcionário ou setor não existe em
    fonte oficial). Dado, não prompt: [curadoria](../../plataforma/camada-consultas/perguntas-fase-2-curadoria.md).
  - **Pauta do tipo errado traz a saída:** o `erro` fala a língua do cliente ("O roteiro "Localizar pessoa" é só para
    pessoa física.", sem chave técnica, porque o cartão o mostra quando é o único resultado) e a `orientacao` manda
    escolher entre as pautas daquele tipo e chamar de novo no mesmo turno. A descrição de `roteiro_consulta` lista
    "Só PF" e "Só PJ", já que o `enum` não amarra pauta a tipo de pessoa.
  - **`buscar_alvo` sem resultado:** diz que fora do acervo não existe busca de empresa por nome, manda pedir o CNPJ
    dizendo o que ele destrava e proíbe "razão social ou CNPJ"; PF sem CPF vai ao `localizar_pessoa`.
  - **Prompt:** esclarecer não começa por "Recomendo"; não repetir pergunta já respondida; FORA DO CATÁLOGO = dizer
    que não temos, oferecer o mais próximo, uma pergunta; alvo só pelo nome passa por `buscar_alvo` antes de pedir
    documento; saiu "piloto privado". Para caber no teto de 9.000 (o `main` já estava em 9.061), o formato do
    `dados_json` do `calcular_custo` legado foi para a descrição da ferramenta: 8.918 caracteres.
  - **Corpus:** ferramenta que devolve `erro` não conta como conversão e grava a lacuna `erro_ferramenta`; o painel
    `/app/admin/assistente/pedidos` soma `parou_sem_resultado` (último pedido da conversa sem entrega, parado há 30 min),
    que só se sabe depois do turno. Testes: `tests/Feature/Assistente/ContatoEmpresaTest.php` (7, vermelhos antes).
  - Falta: busca de CNPJ por razão social + município fora do acervo ([backlog](../../backlog.md)).
- [x] **CPF parcial vai à Investigação (26/11/2026).** Na conversa 29, "quero encontrar o cpf de uma pessoa, só
  tenho uma parte" abriu "Localizar pessoa" com sete fontes marcadas (~R$ 83) e a pergunta "nome, telefone ou
  e-mail?"; com o nome e `***.964.921-**` na mão, a Clara perguntou o estado e o usuário desistiu. Agora:
  - **Máscara detectada em código** (`CpfParcial`): a mensagem com `***.ddd.ddd-**` ganha a instrução de levar à
    Investigação, que filtra os homônimos pelos seis dígitos (`BuscarCpfPorNome`), e `roteiro_consulta` e
    `catalogo_fontes` são recusados naquele turno, antes de gastar ferramenta. "Só tenho parte do CPF", sem
    máscara ainda, ganha a instrução de pedir o nome civil completo e os dígitos que aparecem.
  - **`abrir_tela` com `documento` e `nome`:** só para `investigacao` e máscara que a pessoa escreveu (máscara
    inventada é recusada, sem cartão); nome que ela não escreveu fica de fora. A tela abre preenchida por
    `?preparo=<token>` (cache de 30 min, só a mesma conta lê): máscara e nome não vão na URL. Com o nome, a
    prévia sai sozinha; sem ele, o foco vai ao campo do nome.
  - **Roteiro marca só o que tem do que partir** (pelo chat): sem documento do alvo, só a pergunta que acha o
    CPF (`achar_cpf`); fonte que parte de telefone, e-mail, placa e afins só com o identificador citado
    (`IdentificadorDeObjeto`). A fonte continua na lista, só nasce desmarcada.
  - Falta: um turno pago de prova da OpenAI, só com o OK do Felipe.
  - **Superado no mesmo dia pela busca no chat** (item abaixo): a máscara agora leva a `descobrir_cpf`. O atalho
    `abrir_tela investigacao` com `?preparo=` continua existindo, mas deixou de ser o caminho da instrução.
- [x] **Busca do CPF no próprio chat (26/11/2026).** Na conversa 49 a Clara montou o atalho para a Investigação e
  parou ("não fez a consulta nem nada", Felipe). Agora:
  - **Ferramenta `descobrir_cpf`** (`DescobertaCpf::preparar`, R$ 0): nome civil e máscara só como a pessoa
    escreveu; devolve o cartão "Descobrir o CPF" com o preço desta conta, a finalidade (LGPD) e o botão Confirmar.
    O token fica no servidor; o modelo nunca o recebe. Sem nome escrito: `falta_nome`; sem a fonte para a conta:
    `indisponivel`, sem botão.
  - **O clique** (`POST /app/assistente/descoberta/confirmar`) executa a MESMA descoberta paga da etapa de alvos de
    `/app/consultas` (`DescobrirAlvoRelatorio`, contexto `assistente`, extrato "Clara · busca de CPF por nome"):
    preço, débito, estorno da origem que falha e idempotência são os de lá, com o teto diário de gasto do
    `PoliticaUso` (faixa 2). Os homônimos são filtrados pelos dígitos da máscara. Replay devolve o mesmo
    resultado sem buscar de novo; finalidade curta ou teto não queimam o pedido.
  - **O resultado entra na conversa** como fala da Clara (cartão no histórico + texto com o CPF). O `paraModelo`
    passou a juntar fala da Clara sem pedido antes à resposta anterior, senão o modelo não saberia o CPF no turno
    seguinte. "Seguir com este CPF" manda o próximo pedido pelo mesmo caminho do botão de enviar.
  - **Roteiro "Localizar pessoa" sem CPF** orienta a Clara a `descobrir_cpf`: o botão de consultar do cartão
    pediria o CPF que ainda não existe.
- [x] **CPF inteiro de quem queria achá-lo é CONFERIDO pelo nome; depois do objetivo, consulta, kit ou relatório
  (27/11/2026).** Na conversa 51 a pessoa disse que só tinha parte do CPF e, pedidos nome e dígitos, mandou nome +
  CPF inteiro: a Clara foi direto ao objetivo ("deveria ter oferecido a consulta de CPF pelo nome", Felipe). Agora:
  - `CpfParcial::instrucaoCpfCompleto`: CPF válido na mensagem + pedido de achar CPF na conversa
    (`pedeParaAcharCpf`: "parte", "descobrir/achar/qual o CPF") + nenhuma busca de CPF ainda
    (`HistoricoConversa::temBuscaDeCpf`) = o turno manda `descobrir_cpf` com `mascara` = o CPF inteiro e recusa
    roteiro/catálogo. Uma vez por conversa: "Seguir com este CPF" depois vai ao objetivo.
  - `descobrir_cpf` aceita o CPF inteiro que a pessoa escreveu (outro é recusado): a busca é a mesma, filtrada pelos
    dígitos do meio, e o resultado diz se **confere** (`cpf_informado`, `confere`). Homônimo com os mesmos dígitos não
    confirma, mas fica no cartão (pode ser erro de digitação). Cartão "Conferir o CPF pelo nome" / "CPF confere".
  - **Kit no roteiro**: `FerramentasAssistente::KIT_DA_PAUTA` liga pauta + tipo de pessoa a um kit da vitrine de
    Consultas (só o que a conta vê); o cartão ganha a oferta "Usar o kit" (`/app/consultas?kit=slug`) ao lado do
    relatório, e a orientação manda INDICAR o caminho mais adequado ao objetivo (avulsas, kit ou relatório), não só
    avisar que o pacote existe. Mapa à mão: a sobreposição de fontes casava kit de contador com futuro sócio PF.
    Sem kit hoje: localizar pessoa, imóvel rural, futuro sócio PF, locatário PJ.
- [ ] Expansão de acesso e ações além da prévia de cálculo, sujeitas a contrato de autorização e confirmação por operação.

## Abertura a todos — 21/11/2026 (decisão do Felipe)

**Regra de uso vigente** (`PoliticaUso`, dia comercial de São Paulo, contador POR PESSOA, plano da CONTA):

| Plano da conta | Mensagens/dia | Tokens/dia |
|---|---|---|
| Gratuito (`free`) | 10 | 200 mil |
| Qualquer outro (assinatura, investigativo, trial Comercial, personalizado, integrador) | 100 ("uso justo") | 1,5 milhão |

Iguais para todos: 12 mensagens/minuto, 3 turnos em voo por conta, 10 no sistema, **um turno por conversa**
(segundo envio na mesma conversa → 409, sem gastar mensagem — guarda nova, porque o `worker-assistente` passou
a 3 réplicas). A IA não cobra do cliente; consulta e cartório pelo chat só pelo clique no cartão, com a cobrança
da tela e teto de gasto por conta de R$ 20/dia (faixa 2) e R$ 100/dia (faixa 3), até 10 alvos por pedido.

Custo medido antes de abrir: 10 turnos com custo gravado (todos do admin), média R$ 0,008, máx R$ 0,011,
~12,5 mil tokens e ~9 s por turno → pior caso ≈ R$ 0,08/dia por pessoa no Gratuito e ≈ R$ 0,80 no pago; a
mensagem esgota antes do token nos dois degraus. **Rever os números com uso real de clientes** no painel
`/app/admin/assistente/conversas`.

O que foi ligado, tudo por config (sem `.env`): `assistente.aberto_para_todos` (novo, padrão `true`),
`assistente.limites_por_plano_ativo` (padrão `true`), privacidade 1.2 publicada (`config/legal.php`, vigente
desde 21/11/2026 — reaceite de todos no próximo acesso), `config:cache` em todos os contêineres PHP,
`queue:restart` com PIDs conferidos e `worker-assistente` com `deploy.replicas: 3` no compose. Selo da tela e da
home: "Beta". Testes: os de gate do piloto fixam `aberto_para_todos = false`; os da abertura moram em
`LiberacaoContaTest` (config padrão, conta sem lista + membro, impersonação, Gratuito vendo e cumprindo 10/dia,
quebrados de propósito antes). 419 verdes em `Feature/Assistente` + `Feature/Lgpd` no banco próprio
`tests/phpunit-clara.xml` (`oficialdata_test_clara`).

### Checklist de 18/11 — como fechou

Abriu com dois itens em aberto, por decisão do dono (21/11): nenhum cliente do piloto (contas 61, 63, 35) chegou
a conversar e não houve turno pago de prova fora do admin. Ficam como acompanhamento da primeira semana.
- [x] Aviso no chat (18/11): na introdução, OpenAI processa só para responder e não treina, conversa guardada na conta, equipe pode ler com leitura registrada, sem senhas nem dados de saúde; link "Privacidade" no pé (`/privacidade#assistente-ia`, nova aba).
- [x] Política de privacidade 1.2 (item 9 Clara + provedor de IA no item 4): texto aprovado em 18/11, **publicada em 21/11/2026** junto da abertura (`config/legal.php`: versão 1.2, vigente desde 21/11/2026) — reaceite de todos.
- [x] Lista de piloto (18/11): `accounts.assistente_liberado_em`, liberada/retirada na ficha do usuário com motivo e trilha (`liberar_assistente`/`revogar_assistente`); dono e membros entram, impersonação nunca. Gate único em `AcessoAssistente::permitidoPara`.
- [ ] Teste real com conta não admin — **aberto sem ele** (piloto não usado); acompanhar as primeiras conversas de clientes.
- [ ] Turnos pagos de prova nos fluxos que cobram (consulta confirmada no chat) fora do admin — **aberto sem ele**.
- [x] Suíte da Clara verde (18/11): teto do prompt subiu para 9.000 caracteres (decisão do Felipe), teste de gate passou a usar a lista de piloto, stub do `CatalogoFontesTest` acompanhou a assinatura nova de `grupos()`. 318/318 no banco isolado (`-c phpunit-api.xml`).
- [x] Custo medido (21/11): 10 turnos do admin, R$ 0,008 em média — base dos números 10/100 acima. Rever com uso de clientes.

Cobrança (decisão de 18/11/2026, LIGADA em 21/11/2026): não vender cota de mensagem. Gratuito 10 mensagens/200 mil tokens por dia; pagos "ilimitado com uso justo" (100/1,5 milhão), em `assistente.limites_por_plano`.

Recomendado antes, não bloqueia: 👍/👎 por resposta, alerta de taxa de incompletos, regra de retenção das mensagens, allowlist gradual.

## Fluxos e limites

O navegador envia apenas a mensagem atual. O servidor monta o histórico, autoriza cada ferramenta, valida seus argumentos e retorna os resultados. Dados de processo e cálculo são locais e datados. Consulta a fonte oficial sai do chat **somente pelo clique humano no cartão de confirmação** (`CestaConsulta`), pela mesma execução da tela de Consultas; o modelo prepara, nunca executa. O chat não contrata monitoramento nem executa ações administrativas: para essas, oferece um botão para a tela existente.

`ConversaAssistente` usa a infraestrutura OpenAI registrada em [provedor OpenAI](../provedores/openai/README.md). A chamada envia dados da conta que a ferramenta leu; o acesso restrito do piloto não substitui revisão de privacidade antes da abertura geral. Um único turno pago foi exercitado em produção em 08/11/2026, com autorização do dono — ver Log.

## Testes

`tests/Feature/Assistente/AssistenteTest.php`: nove casos, 37 asserções em 08/11/2026. Cobrem gate, isolamento de conta, validação, confirmação e replay, tool calling, chamada inesperada na rodada final e o gate do Ctrl+K. O caso do catálogo foi verificado quebrando o gate de propósito (`'assistente' => true`): a asserção falha, então ela prende a regressão. Chromium validou a tela na casca autenticada em 1440/390 px e claro/escuro; falta o fluxo real contra a OpenAI, que ainda não foi exercitado.

`tests/Feature/Assistente/CatalogoFontesTest.php`: 23 casos, 288 asserções em 09/11/2026. Os sete novos cobrem o
recorte por UF (fonte de outro estado fora da tela e dentro da contagem), a ordem nacional-primeiro com
`depende_da_uf`, o panorama recortado, UF minúscula aceita e UF inexistente recusada, o encolhimento real do grupo
judicial de PF em SP (asserção relativa: o catálogo cresce toda semana), a recusa do cartão já na tela com o motivo
chegando ao modelo, e o prompt. Antes deles: contagem dos três estados, exemplo
só do que entrega, teto do grupo com o disponível na frente, grupo inexistente devolvendo os válidos, validação de
tipo de pessoa, busca de alvo por dígitos e por nome, isolamento de conta, gate de tela fechada e o prompt. Os casos
de estado usam um `CatalogoFontesAvulsas` substituto: a produção tem **zero** fonte `em_breve` hoje, então a
asserção contra ela passaria mesmo com o filtro removido — o stub é o que lhe dá dente.

## Armadilhas encontradas na revisão

`config/assistente.php` nasceu depois do último `config:cache`, então `config('assistente')` resolvia `NULL` em produção: o modelo saía pelo fallback `config('analista.modelo')` e `ASSISTENTE_MODELO` era inerte. Corrigido com `config:cache` em app, workers e scheduler, e `queue:restart` conferido por PID (memory [[feedback_env_bindmount_e_config_cache_danger]]).

🔴 **Código do assistente só entra no ar com o `worker-assistente` reiniciado.** O turno roda no
`ProcessarTurnoAssistenteJob`, num `queue:work` de vida longa: a classe que um turno já carregou fica na
memória do processo, e o bind-mount de `app/` não a troca. Em 20/11/2026 a correção da CNDT (01:56) foi
testada e registrada como "conferida em prod", mas o worker estava de pé desde 00:33 e um turno das 01:54
já tinha carregado `FerramentasAssistente`/`ConversaAssistente` velhos. Os três turnos seguintes repetiram
o erro. Editou `app/Services/Assistente/` ou o job? Rode `docker restart oficialdata-worker-assistente-1 oficialdata-worker-assistente-2 oficialdata-worker-assistente-3`
(3 réplicas desde 21/11/2026; antes, conferir que não há job `assistente` reservado em `jobs`) e confira o PID novo em `docker top`.
O teste no tinker do `app-1` NÃO prova nada: ele sobe um processo novo.

O blade compilado da tela estava `root:root` em `storage/framework/views`, de um `php artisan` rodado sem `-u www-data`. Enquanto o `.blade.php` não mudasse, a página servia do compilado velho; na primeira edição o php-fpm tentou recompilar e a tela passou a dar 500. Mesma classe de [[feedback_storage_views_perm_prod]].

## Decisões

### Identidade Clara — 13/11/2026

Nome escolhido pelo dono: **Clara**, a assistente de IA da OficialData. Assinatura: **Mais clareza para decidir.** Apresentação no chat: “Sou a Clara. Como posso ajudar?”. Navegação: “Clara · IA”; apresentação completa: “Clara · Assistente IA”. O nome remete à clareza para transformar perguntas em próximos passos.

A voz é feminina, clara, acolhedora e profissional, com perguntas objetivas e sem jargão desnecessário. Ela se identifica quando perguntam quem é, sem repetir a apresentação em todo turno. As capacidades continuam sendo as ferramentas verificadas do produto; acesso administrativo e confirmações de operações seguem o contrato existente.

Prévia de custo usa o mesmo request e motor da calculadora existente. A confirmação guarda apenas os dados validados, não os argumentos brutos enviados pelo modelo. O token nunca retorna ao modelo.

- [x] **Canal API pelo assistente (12/11/2026).** Ferramenta `catalogo_apis` (panorama das APIs abertas por
  grupo, uma por chave de fonte, com preço avulso × Integrador × desta conta via `FaixaPrecoApi`/`PrecoOnr::taxaAvulsaApi`/
  `planos.integradores`, e a situação de acesso da conta por `PedidoAcessoApi::situacao`); ação `pedir_acesso_api`
  (prévia + clique humano em `POST /app/assistente/api/confirmar`) que grava `accounts.api_pedida_em` e avisa o
  WhatsApp admin (`AvisarPedidoAcessoApiAdminJob`) — a liberação continua manual na ficha do usuário; `abrir_tela`
  ganhou `apis`, `apis_tokens` (só conta liberada) e `planos_integrador` (só quem não assina); intenção `api` no
  classificador; prompt manda pergunta de API para `catalogo_apis`, nunca `catalogo_fontes`. A tela `/app/apis`
  ganhou o botão "Pedir liberação da conta" (mesma porta) e perdeu a copy morta "assinatura ou depósitos pagos".
  Testes: `tests/Feature/Assistente/CatalogoApisTest.php`.

## Cálculos em cartões — 13/11/2026

- `preparar_calculo` escolhe `atualizacao`, `sentenca` ou `custo` (o `tributario` saiu com o simulador de regimes em 10/12/2026); `escolher` mostra quatro opções. Só campos explicitamente informados entram em `dados_json`. Alterações parciais preservam os demais campos; listas recebidas substituem a lista inteira. Honorários avulsos continuam sem calculadora própria.
- `CalculadorasAssistente` reutiliza os editores oficiais por documento interno autenticado (`calculo-editor.blade.php`), com CSS do app, tema sincronizado e Downloads compartilhado. Nenhum motor, índice, regra legal ou export foi duplicado. `Ampliar cálculo` dá espaço no desktop e ocupa a tela no celular; `Voltar à conversa` e Escape retornam sem recriar o editor.
- Há **um rascunho de cada tipo por conversa**. `assistente_mensagens`, papel `ferramenta`, texto `calculadora:<tipo>`, guarda snapshots append-only no `payload`; não aparecem como bolhas e não entram no histórico enviado ao modelo. A revisão é o id da última mensagem, conferido sob lock da conversa; aba antiga recebe 409 e oferece carregar a versão atual. Tetos de 40 KB por snapshot e throttle 120/min. O modelo recebe somente quais tipos estão abertos, mais recente primeiro.
- Rotas: `POST /app/assistente/calculos/preparar`, `GET/POST /app/assistente/calculos/{conversa}/{tipo}`. Todas conferem piloto e titularidade do ator; conversa encerrada/arquivada recusa operações. Navegador guarda o rascunho antes de enviar mensagem e bloqueia os campos enquanto a IA trabalha.
- A ponte de autosave é exclusiva do documento interno: guarda o rascunho na conversa e invalida a prévia na edição. O resultado só entra na lista pelo botão **Confirmar e salvar** com confirmação humana. Usa POST/PUT canônicos e revisão do cálculo; assinatura SHA-256 impede duplicar um clique sem edição. Edição posterior atualiza o mesmo cálculo salvo. As telas independentes mantêm seu autosave atual.
- Tributário guarda respostas/etapa na conversa, mas continua sem registro na lista e sem PDF/Excel. Os demais mantêm exportações dos editores oficiais. A confirmação da prévia antiga de custo segue disponível por compatibilidade; o prompt novo orienta usar o cartão em etapas.
- Validação: 7 testes novos/54 asserções (render dos quatro, isolamento, revisão, alterações parciais, tool calling com IA simulada, entradas malformadas e três motores/salvamento canônicos); mais 12 testes existentes/75 asserções do assistente. Chromium com Blade real e rede simulada: 16 cenários em 390/1440 px, claro/escuro, ampliação/retorno e alternância, resultado tributário; três percursos jurídicos com prévias dos motores reais, confirmação e clique repetido. Evidências em `/tmp/assistente-calculos-visual/`. Nenhuma chamada paga à IA ou origem externa.
- Limites da validação: navegação com dados sintéticos, sem sessão real de cliente. Na suíte ampliada, 9 falhas em `TurnoResilienteTest`/`CorpusPedidosTest` ocorrem nos gates administrativos anteriores à integração (fixtures antigas assumem acesso de usuário 1); a suíte específica e `AssistenteTest` passam.

## Log

- 20/12/2026 — As fontes disponíveis aparecem primeiro em cada lista. Se uma fonte pedida pelo nome cair na parte recolhida, a Clara abre essa parte e preserva o destaque.
- 20/12/2026 — Validados o preço da cesta, a recusa de total desatualizado sem débito e o reenvio de pedido já concluído.

- 2026-11-27: **Conversa 51: conferir o CPF inteiro pelo nome e indicar consulta, kit ou relatório** (ver item no Estado atual). Testes: `tests/Feature/Assistente/CpfCompletoEObjetivoTest.php` (19; 16 vermelhos antes, os 3 verdes são guardas do caminho normal; "parte contrária, CPF ..." e "qual consulta faço com o CPF" não contam como pedido de achar CPF) e `tests/Frontend/assistente-conferir-cpf-e-kit.test.mjs` (cartão de conferência, "CPF confere", seguir, kit + relatório; vermelho contra o JS anterior; 1440/390, claro/escuro, sem erro de JS nem rolagem horizontal). `Feature/Assistente` sem falha nova (a de `CatalogoApisTest` já falha na `main`); front da busca do CPF, recomendação, cesta e cartão retomado verdes. Nenhum turno pago e nenhuma busca real.
- 2026-11-26: **"CPF pelo nome" não volta quando o CPF já é conhecido** (conversa 50: depois de achar o CPF, "puxar a capivara" trouxe a fonte MARCADA, porque o "encontrar o cpf" do começo da conversa ainda casava). Com o CPF no texto ou alvo PF em foco, o roteiro tira a pergunta `achar_cpf`, o grupo `pessoa_fisica` não lista a busca e a cesta a põe em "fora" com o motivo. Regra única em `App\Support\Consultas\DescobreDocumento` (também na tela de Consultas). Testes: `tests/Feature/Assistente/CpfPeloNomeComCpfTest.php` (3 vermelhos antes; o 4º prende o caminho sem CPF). `Feature/Assistente` e `Feature/Consulta` sem falha nova.
- 2026-11-26: **Busca do CPF no próprio chat** (conversa 49; ver item no Estado atual). Testes: `tests/Feature/Assistente/DescobertaCpfTest.php` (12, vermelhos antes), rótulo do extrato em `DescobrirNomeAlvoTest` (vermelho antes) e `tests/Frontend/assistente-descoberta-cpf.test.mjs` (turno vivo pelo stream, clique, resultado, "Seguir com este CPF" e histórico reaberto; vermelho antes; 1440/390, claro/escuro, sem erro de JS nem rolagem horizontal). `Feature/Assistente` sem falha nova (as 2 de `CatalogoApisTest` já falhavam na `main`). Rota nova: exige `route:cache` (o `puxar` faz). Nenhum turno pago e nenhuma busca real.
- 2026-11-26: **Conversa 46 (contato de empresa)**: pauta `contato_empresa`, erro de pauta com saída, `buscar_alvo` que pede o CNPJ dizendo o que destrava, regras de esclarecimento no prompt e corpus sem falsa conversão. Ver o item no [Estado atual](#estado-atual).
- 2026-11-26: **Pedido da home abre conversa nova e já é enviado** (pedido do Felipe: caía na última conversa, com o texto na caixa esperando o clique). `iniciar` cria a conversa (`HistoricoConversa::nova`, sem encerrar as outras, que seguem abertas com suas confirmações) e redireciona para `?conversa=<id>`; o texto vai por flash (`assistente_enviar`), e a tela marcada com `data-enviar-ao-abrir` envia uma vez pelo mesmo POST do botão, com os mesmos freios. A marca sai antes do envio: recarga, voltar do SPA e segundo init não reenviam. Nota da home: "Seu pedido abre uma conversa nova e já vai para a Clara." Testes: 4 Pest em `AssistenteTest` (vermelhos antes) e `tests/Frontend/assistente-envio-da-home.test.mjs` (vermelho antes; 1440/390, claro/escuro). Nota da home conferida por render da branch + Chrome headless nas quatro combinações. Nenhum turno pago.
- 2026-11-26: **CPF parcial vai à Investigação** (conversa 29; ver item no Estado atual). Testes: `tests/Feature/Assistente/CpfParcialTest.php`, 22 verdes, vermelhos antes da implementação. Suítes `Feature/Assistente` e `Feature/Investigacao` sem falha nova (as 4 e as 11 que falham já falhavam na `main`). Tela preenchida conferida com render do código da branch + Chrome headless, 1440/390 px, claro/escuro, prévia respondida por JSON da própria rota (nada consultado nem cobrado). Nenhum turno pago.
- 2026-11-21 — **Clara aberta a todos** (decisão do Felipe): gate `assistente.aberto_para_todos`, limite por plano ligado (Gratuito 10/dia, pagos 100/dia), privacidade 1.2 publicada com reaceite, selo "Beta", guarda de um turno por conversa (409) e `worker-assistente` em 3 réplicas. Smoke em prod por plano (free 10, escritório/corporativo/integrador 100, impersonação barrada), `/privacidade` servindo a 1.2, capturas 1440/390 claro/escuro do selo no chat e na home. Detalhe em [Abertura a todos](#abertura-a-todos--21112026-decisão-do-felipe).
- 2026-11-20 — **Fonte que não concluiu ganhou saída no cartão** (lote #1155, conversa 39: CNDT do Felipe, `fatal 502` por defeito NOSSO na leitura do PDF — `CndtPdf`, ver `docs/provedores/tst/cndt-tst.md` §4.2). O cartão só dizia "A fonte não entregou desta vez" e não oferecia nada. Agora `situacao()` traz `refazer` (falha nossa já estornada, regra única do `TentarNovamenteLote`: código com `reconsulta_util`, fonte disponível agora, nada de cartório/sensível) e `reconsulta_desconto`. O botão "Tentar de novo" chama `consulta/preparar` com o mesmo alvo, fontes e dados, e o cartão novo pede o Confirmar — nada é cobrado sem o clique. Falha que a reconsulta com desconto cobre ganha o link para a tela do lote. Conversa encerrada recusa o preparar (403) e o cartão explica. Testes: `tests/Feature/Consultas/TentarNovamenteLoteTest.php` e os 7 de `tests/Frontend/assistente-*.test.mjs` verdes; capturas 1366/390 claro/escuro. Detalhe da tela do lote em [`retry-pendentes.md`](../../plataforma/camada-consultas/retry-pendentes.md).
- 2026-11-20 — **Cartão de consulta repintado sem botão** (conversa 38, CNDT do Felipe): o turno entregou o token, mas a tela foi repintada do histórico — que não guarda o token — e o cartão ficou "Este pedido não foi confirmado", sem botão nem saída. Acontecia em qualquer repintura dentro dos 30 min: recarga, conversa aberta pela gaveta, voltar do SPA (`renovarAssistente`). Agora `preparar` grava o índice `pedido → token` com a mesma validade; `GET consulta/pedido/{uuid}` sem lote devolve `confirmacao` + `conversa_id` (`CestaConsulta::retomavel`: só o ator, conversa aberta, mesmo nonce, sem lote), e o JS volta a pintar preço e botão. Expirado ganha o link da tela de Consultas. Testes: 2 Pest em `CestaConsultaTest` (1 vermelho antes) e `tests/Frontend/assistente-cartao-retomado.test.mjs` (vermelho antes, capturas 1440/390 claro/escuro). Suítes: 345 Pest de `Feature/Assistente` e 3 testes de front relacionados verdes. `worker-assistente-1` reiniciado (PID 2147069).
- 2026-11-20 — **Recomendação com objetivo** (feedback do Felipe sobre a conversa 37; ver item no Estado atual).
  - **Testes:** `tests/Feature/Assistente/RecomendacaoComObjetivoTest.php` (14 casos, 9 vermelhos antes) e
    `tests/Frontend/assistente-recomendacao-objetivo.test.mjs`, vermelho contra o JS anterior, com capturas
    1440/390 claro/escuro.
  - **Suítes:** 401 Pest da Clara e 6 testes de front verdes. O prompt está em 8.977 caracteres (teto 9.000).
  - **Pendente:** turno pago de prova com o mesmo pedido, só com OK do Felipe.
- 2026-11-20 — Barra de progresso da consulta "andava e depois zerava": o servidor sempre manda `iniciado_em` (antes do job cai no `updated_at` do lote), então a faixa indeterminada acabava na 1ª busca e a barra ficava em 4% até a fonte responder — consulta de 1 fonte (lote #1153, 16 s) passava o tempo todo em 4%. Agora a barra é indeterminada (`assistente__tempo--indeterminada`) enquanto nenhuma fonte concluiu. Teste: `tests/Frontend/assistente-barra-progresso.test.mjs`.
- 2026-11-20 — Prévia do resultado: as informações ficam centralizadas na altura da capa do documento (`.assistente__tempo-previa` com `align-items:center`); no topo, sobrava vazio embaixo. Conferido claro/escuro, desktop/celular.
- 2026-11-20 — Segunda volta do feedback do Felipe no cartão de consulta:
  - **(1) Voltar à Clara pelo histórico do SPA deixava a tela morta.** O snapshot volta sem scripts e com `data-ready`/`data-gaveta-ready`, e o formulário fazia submit nativo. Agora a raiz tem `data-spa-init`, a guarda compara o elemento, e o snapshot é trocado pela tela atual do servidor (`renovarAssistente`). Detalhe em [`spa.md`](../../plataforma/spa.md).
  - **(2) Prévia do resultado no chat**, não só o selo. `situacao().fontes[].previa` recorta os blocos da tela do lote (`ResultadoDetalhePresenter::blocos`, mesmo filtro de `respostaRede`): mensagem, até 6 campos e listas com total e 3 de amostra. A linha mostra isso com a capa do documento (`?miniatura=1`), que abre o visualizador compartilhado `x-preview-arquivo`. O campo que repete o selo sai. Uma linha sem mudança é reaproveitada entre as buscas, então a capa não pisca.
  - **(3) Espera assíncrona bonita.**
    - As fontes aparecem "Na fila" no instante do clique (esqueleto pulsante).
    - A fonte em emissão ganha painel âmbar com o texto da vitrine (`espera`, a especificidade de peso entrega do catálogo).
    - O cartão fechado com "documento a caminho" continua consultando a cada 60 s por até 2 h; a conversa reaberta também.
    - Capturas reais publicadas para o Felipe num artifact.
  - **Testes:** 3 Pest novos e 2 testes de front estendidos ou criados, todos vermelhos antes. Suítes: 360 PHP verdes e 4 testes de front verdes.
- 2026-11-20 — **Linha do tempo da consulta no cartão** ([desenho](progresso-consulta-design.md), ideia A aprovada pelo Felipe no canvas).
  - **O que mudou na tela:** depois de "Confirmar e consultar", o cartão passa a ser o acompanhamento. Mostra a barra, o relógio, cada fonte com o seu estado e o aviso de origem lenta. No fim, mostra o veredito de cada fonte e "Baixar PDF". A lista estática do pedido sai, e o título vira "Consulta #N em andamento", "concluída" ou "aguardando emissão".
  - **De onde vem o dado:** `consulta/pedido/{uuid}` (`CestaConsulta::situacao`) passou a trazer horários, alvo e fontes a partir do `RedeOficialPresenter`. O estado sai por chave gravada, nunca por posição.
    - O presenter ganhou `veredito` e `documento`, campos aditivos que a tela do lote ignora.
    - O selo e a leitura vêm de `VereditoFonte`, o mesmo do e-mail.
    - O relógio segue o `agora` do servidor.
    - O polling para no fim; a conversa reaberta monta o estado final sem buscar.
  - **Testes:** 3 Pest; `tests/Frontend/assistente-progresso-consulta.test.mjs` com relógio falso, servidor 1 h adiantado e capturas 1440/390 claro/escuro. Os dois vermelhos antes.
  - **Prova real (só leitura):** a CNDT do lote 1148 sai "Negativa", Regular, com PDF arquivado e 15 s.
  - **Suítes:** Assistente + RedeOficial + MultiUF somam 358 verdes.
  - ~~Membro de escritório leva 404 no PDF~~ **falso, corrigido no mesmo dia.** `ConsultaComprovanteController` compara `lote.user_id` com `Auth::id()`, mas `ResolveAccountContext` troca o usuário autenticado pelo dono em `/app/*`, e a rota do comprovante não é pessoal. `tests/Feature/Consulta/ComprovanteMembroTest.php` prende isso: o membro abre o PDF (download e `?preview=1`) e outra conta segue com 404. Sem o middleware, o mesmo teste dá 404, prova de que não passa por acaso.
- 2026-11-20 — Feedback do Felipe na CNDT (turno #103):
  - (1) **Conversa nova na gaveta na hora:** `assistente.js` emite `assistente:conversa` quando o POST da mensagem volta (id e título do servidor) e no "nova conversa". A gaveta põe o item no topo de "Hoje" e o marca como aberto, sem buscar a lista de novo. Se a gaveta nunca carregou, ela não pinta nada às cegas: ao abrir, busca a lista, que já traz a conversa nomeada no POST. `?v=11` fixo da gaveta virou `filemtime`.
  - (2) **Cartões duplicados:** o turno pintou alvos + grupo `fiscal` com cesta + consulta pronta, dois "Consultar" para o mesmo pedido. `semPanoramaRedundante` virou `semCartoesRedundantes`: com `preparar_consulta` pronta no turno, saem `catalogo_fontes` e `buscar_alvo`; com `falta_alvo`, a lista de alvos fica. O payload segue inteiro, e o histórico reaberto (`mensagensDaTela`) passa pelo mesmo corte.
  - (3) **"Consultar 1 fonte" parecia não fazer nada:** o servidor respondia 200, mas o cartão pronto nascia no FIM do log. Agora nasce logo abaixo do catálogo, rola para a vista e, a cada novo clique, troca o anterior ainda não confirmado.
  - Testes: `tests/Frontend/assistente-gaveta-nova.test.mjs` (provado sem o evento: falha) e `assistente-cesta-catalogo.test.mjs`, ambos com rede simulada e capturas 1440/390 claro/escuro em `storage/app/evidencias-frontend/`; 2 testes PHP. Suíte Assistente: 325 verdes. `worker-assistente` reiniciado (PID conferido).
- 2026-11-20 — CNDT, terceira volta: a correção da linha abaixo **não estava no ar**. O `worker-assistente-1` (PID 2831179) estava de pé desde 00:33, e o turno #95 (01:54) carregou as classes velhas. Por isso os turnos #97, #99 e #101 (01:59–02:00) repetiram `Grupo inexistente`, mesmo com o código novo no disco. Worker reiniciado (PID 3263164), e conferido no próprio container que `trabalhista`+`[cndt]` abre `fiscal` com a `cndt` marcada. Também entraram duas mudanças: `destaque` passou a ser comparado em minúscula (`CNDT` ainda caía no erro) e o erro de grupo ganhou `orientacao`, que manda chamar de novo na mesma resposta com um dos `grupos_validos` (nos quatro turnos o modelo desistiu). Os dois casos ganharam asserção em `CatalogoFontesTest`, vermelha antes. Suíte Assistente: 323 verdes. Armadilha registrada acima.
- 2026-11-20 — Caixa da Clara na Home (`inicio-assistente`): campo de 2 linhas (~68 px) contra botão de 46 px alinhado embaixo deixava o botão deslocado. Virou pílula de 1 linha (campo = botão, 46 px, 5 px de folga) que cresce ao digitar (`inicio-assistente.js`); celular mantém 2 linhas com botão embaixo. Conferido claro/escuro × 1440/390.
- 2026-11-20 — CNDT de novo (mensagem #95): o modelo chamou `catalogo_fontes` com grupo inventado ("trabalhista"), o servidor devolveu `Grupo inexistente` e o front pintou o erro como panorama "0 fontes entregam agora". Correção: (1) `grupo` com enum das chaves de `advocacia.grupos` no schema; (2) `destaque` decide o grupo — se a fonte pedida não está no grupo dito, abre o grupo dela (`fiscal` para `cndt`); (3) `catalogo_fontes` com `erro` vira nota, nunca panorama zerado. Teste em `CatalogoFontesTest` (vermelho antes); suíte Assistente 323 verdes. ⚠️ O "conferido em prod" que constava aqui era falso: o worker não tinha sido reiniciado (ver linha acima).
- 2026-11-19 — Feedback do Felipe ("consultar a CNDT do Felipe Daige"): (1) `buscar_alvo` casa POR PALAVRA, sem acento (`unaccent`), não pela frase — "Felipe Daige" não achava o cliente 512 "FELIPE DEVECCHI DAIGE"; vários resultados → a Clara manda escolher no cartão, um só → já vem escolhido. (2) Panorama some do turno que também abriu um grupo (`ConversaAssistente::semPanoramaRedundante`, guarda em código, não só prompt). (3) `catalogo_fontes` ganhou `destaque` (chaves pedidas pelo nome): vêm primeiro, com selo "Você pediu" e faixa, e já marcadas se entregam agora. 4 testes novos; `tests/Feature/Assistente` 322 verdes. Sem turno pago. Visual conferido 1440/390 claro/escuro (conversa simulada com as ferramentas reais, transação revertida, Chrome headless): alvo único pré-escolhido, CNDT em primeiro, marcada, selo legível nos dois temas, cesta R$ 0,00 com o alvo, sem rolagem horizontal.
- 2026-11-18 — Piloto aberto para as contas 61 (Gabriel Prata), 63 (Ariela Falci) e 35 (Mariana Salomao), logs #145–147; WhatsApp de boas-vindas à Ariela (conversa #107, texto aprovado). Limite por plano (`PoliticaUso::limiteDiario`, Gratuito × `*`) pronto e desligado; contador da tela lê o mesmo número. 2 testes, provados forçando o caminho desligado (2 falham).
- 2026-11-18 — Lista de piloto por conta (coluna + ação na ficha + gate; 5 testes, provados desligando a lista: 3 falham). Analytics de cliente real: Pedidos e Conversas tiram a equipe (admin) por padrão, com "Incluir equipe"; pedido mostra autor e link para a conversa. Os 41 pedidos do corpus eram todos do Felipe (teste) e foram apagados a pedido dele (cópia CSV no scratchpad da sessão). Console ganhou o grupo "Clara · uso" (Conversas, Pedidos), saindo de Sistema; atalho do chat removido da sidebar do console.
- 2026-11-18 — Texto da privacidade 1.2 aprovado e preparado atrás da versão (some na 1.1, aparece na 1.2; teste nas duas). Novidades do reaceite derivam da mesma variável da versão. Prévia do reaceite/política/chat entregue ao Felipe como página privada; LGPD 80/80.
- 2026-11-18 — Aviso LGPD no chat (introdução + link no pé), teste `ConversasAdminTest`; visual 1440/390 claro/escuro. Cláusula da política redigida, não publicada (bump de versão = reaceite geral, decisão do dono).
- 2026-11-18 — Atalho "Uso do assistente" (ícone de gráfico) na barra da Clara, só para admin pelo ator; leva a `/app/admin/assistente/conversas`. Teste prova que cliente não vê (quebrado de propósito: falha). Seção "Liberação para todos" lista o que bloqueia abrir o gate.
- 2026-11-18 — Painel admin de conversas + custo por turno (ver checkbox). 6 testes/28 asserções em `ConversasAdminTest`, provados quebrando a medição no `catch` e a trilha (2 falham). Corrigida a fixture de 16 arquivos de `tests/Feature/Assistente` (usuário 1 nascia sem `is_admin` desde o gate de 13/11; 140 falhas → 3). As 3 restantes são anteriores: prompt com 8.421 caracteres contra o teto de 6.700 do `RoteiroConsultaTest` e um caso de gate do `CatalogoFontesTest`. Delta aplicado em prod (`ALTER TABLE assistente_mensagens`), `route:cache` e `worker-assistente` reiniciado (PID novo conferido). Visual por render interno como admin (transação revertida, nenhuma trilha falsa) + Chrome headless, 1440/390 px, claro/escuro, sem rolagem horizontal; nenhum turno pago.

- 2026-11-13 — Integradas as quatro calculadoras ao chat com etapas inline/ampliadas, rascunhos privados com revisão e confirmação humana para salvar; motores oficiais preservados, revisão visual dos dois temas/tamanhos e percursos de confirmação aprovados.

- 2026-11-13 — Refinada a apresentação da Clara na home: composição em duas colunas, exemplos por objetivo, aviso junto ao CTA e ação antes dos exemplos no celular. Gate preservado; revisão Chromium em 390/1440 px, claro/escuro, com dados sintéticos e sem chamadas externas.

- 2026-11-13 — Clara escolhida pelo dono e aplicada às superfícies do assistente e à identidade no prompt; assinatura “Mais clareza para decidir”. Testes e revisão visual nos dois temas/tamanhos aprovados; resposta real do modelo não remedida.

- 2026-11-13 — Home e sidebar destacam o assistente para todos, com apresentação sem execução para clientes e gate administrativo pessoal; pedido transportado por sessão para revisão no chat. Corrigida variável ausente do degradê no tema escuro. 12 testes/75 asserções, Pint e Chromium com dados sintéticos (390/1440 px, claro/escuro); sem chamada paga.

- 2026-11-08 — Piloto privado com quatro ferramentas, prévia e confirmação de custo; revisão das premissas por linha completada, chamada inesperada na rodada final bloqueada e cache de rotas atualizado. Oito testes e quatro cenários visuais isolados aprovados.
- 2026-11-08 — Revisão na casca autenticada: tela migrada para os tokens do tema, marcador do retrátil restaurado, destino registrado no Ctrl+K com gate próprio e `AcessoAssistente` endurecido contra requisição sem sessão. Corrigidos o `config:cache` pendente e o blade compilado com dono root. Nove testes verdes.
- 2026-11-08 — Turno resiliente: timeout e tentativas vindos de `services.openai`, orçamento de rodadas/segundos/ferramentas em `config/assistente.php` (3/90/4), chamadas de leitura em paralelo e fim do `abort(503)` quando o modelo pede duas ferramentas na mesma resposta. Excesso de chamada recebe `function_call_output` para manter os pares de `call_id`. 12 testes verdes.
- 2026-11-08 — Conversa saiu da sessão e passou a viver no banco, privada do ator: `assistente_conversas` e `assistente_mensagens` (dono em `user_id`, quem conversa em `ator_id`), histórico reconstruído do banco por `HistoricoConversa` e turno gravado também quando o orçamento acaba (`incompleta`). Conversa de outro ator responde 403. Enquanto a tela não renderiza o histórico, abrir `/app/assistente` encerra a conversa anterior e abre outra, para o modelo não receber contexto que a pessoa não vê. Resultado de ferramenta fica em `payload` para exibição e não é reproduzido ao modelo nos turnos seguintes. 19 testes, 108 asserções.
- 2026-11-08 — Turno saiu da requisição HTTP: roda em `ProcessarTurnoAssistenteJob` na fila própria `assistente` (serviço `worker-assistente`, `tries=1` porque turno repetido duplicaria texto), escrevendo texto e etapas no `CanalTurno` (cache append-only, leitura por offset). `ContextoTurno` substitui a dependência de `Request`, e `AcessoAssistente::permitidoPara()` autoriza fora do HTTP. O nonce do token de confirmação saiu da sessão para a coluna `assistente_conversas.nonce`: a fila não carrega mais id de sessão, e o token segue de uso único (`Cache::pull`) com 10 minutos. Teto diário (429) e credencial ausente (503) barram no controller antes de enfileirar, com as guardas do job como defesa em profundidade. 31 testes, 146 asserções.
- 2026-11-08 — Tela voltou a funcionar com o turno na fila: `GET /app/assistente/stream/{conversa}/{turno}?offset=N` (`AssistenteStreamController`, SSE no padrão `streamProgresso`) lê o `CanalTurno` e emite `texto {offset,pedaco}`, `etapa {indice,chave,estado,rotulo}`, `fim {mensagem,resultados,incompleta}` e `erro {mensagem}`; o `assistente.js` reconecta pelo último offset e renderiza com `textContent`. `/app/assistente` agora retoma a conversa aberta e mostra o histórico (o reset de 'Nova conversa' ao abrir saiu); prévias antigas aparecem sem botão de confirmar. Pendente em prod: `route:cache`. Revisão visual em Chrome headless de uma prévia estática com `EventSource` simulado, 1440 e 390 px, claro e escuro (sem navegador autenticado).
- 2026-11-08 — Tela de volta ao ar sobre o turno assíncrono: SSE em `GET /app/assistente/stream/{conversa}/{turno}` com eventos `texto`/`etapa`/`fim`/`erro`, retomada por offset, `indice` para deduplicar etapa na reconexão e heartbeat `: hb` por iteração (sem ele o `connection_aborted()` só dispararia na próxima escrita e uma aba fechada segurava um worker PHP até 300 s). Um stream vivo por vez, com `parar()` registrado em `window._cleanupFunctions`. O `index` voltou a retomar a conversa aberta e agora renderiza as 60 últimas mensagens — foi isso que liberou a remoção do reset. Limitação registrada: o passe visual usou a view real com `fetch`/`EventSource` simulados (Chrome por CDP, 390x844 e 1440x900, claro e escuro, `scrollWidth == clientWidth`, cores do botão de confirmar medidas em disabled e enabled); o SSE real pela rede, a limpeza na navegação SPA em navegador e as capturas de 1440 px (medidas, não vistas) não foram verificados. A limpeza do cliente não tem teste que a prenda — vale só por leitura de código. 40 testes, 174 asserções.
- 2026-11-08 — Corpus de pedidos no ar: cada turno grava uma linha em `assistente_pedidos` com o texto **mascarado** (`MascararDocumento`: CPF e CNPJ, inclusive o alfanumérico, com e sem pontuação, com espaço/NBSP/quebra de linha em volta dos separadores, mais `[EMAIL]`; CNJ, valores em R$, datas, OAB, CEP e RG seguem intactos — provado por dataset), intenção, produto oferecido, lacunas, conversão e desistência. A gravação nunca derruba o turno (mesmo contrato do `RegistrarEventoUso`) e o evento de funil vai para `eventos_uso` sem texto. Retenção de 180 dias **aplicada** pela poda diária `analista:podar-eventos` (`max(1, …)`: 0 poda para um dia, nunca "guardar para sempre"). Painel em `/app/admin/assistente/pedidos`, agrupado por intenção, já no Ctrl+K pelo `AdminNav`. 96 testes, 271 asserções. Limitação: passe visual do painel mediu as quatro combinações e viu duas capturas (claro/desktop e escuro/celular); a intenção vem das ferramentas usadas, então pedido livre cai em `conversa_livre` e o valor ali é o texto.
- 2026-11-08 — Freios instalados: `PoliticaUso` é a política única (antes o teto de 40/dia estava em dois lugares) — kill switch `assistente.ativo` só por config, teto diário de mensagens e de tokens, turnos em voo por conta e no total, e tetos de gasto por faixa (R$ 20 na faixa 2, R$ 100 na faixa 3), tudo com a janela do dia calculada em `America/Sao_Paulo` e convertida para UTC, para o dia não virar às 21h. Todo teto falha FECHADO: config nula ou zero bloqueia. `faixa3_ativa` nasce `false` — nada aqui gasta. `assistente:vigiar-gasto` roda a cada 15 min e **avisa** admin por e-mail e Telegram com dedup próprio. `retry` do provedor ganhou `when`: 4xx não é mais repetido (era uma segunda chamada paga que não podia dar certo). A sonda de fila passou a cobrir a fila `assistente` — fila sem worker não dá erro, e o cliente esperaria para sempre. 136 testes, 350 asserções, 18 guardrails quebrados de propósito para provar que as asserções pegam regressão.
- 2026-11-08 — `processos_movimentados`: o assistente passou a responder "algum processo da minha pasta se movimentou nos últimos 7 dias?" com dado, em vez de encaminhar para a tela de monitoramento. Lê `processo_movimentacoes` pela **data do ato** (`m.data`) numa janela `[hoje-N, hoje]` do calendário de São Paulo, exclui arquivado, agrupa por processo e devolve contagem, última data e flag de monitoramento; os 10 mais recentes vão na tela, o resto entra como "mostrando os 10 de N". Contar por `created_at` dá número inflado (182 contra 10 no mesmo acervo) porque captura em lote carimba atos antigos hoje — a pergunta é sobre o ato, então a janela é do ato. Texto da movimentação cita terceiros e não viaja ao modelo: sai em `para_tela`, que o turno remove antes de devolver a saída da ferramenta. Junto veio a correção de escopo das quatro leituras: `contexto_conta`, `buscar_processos`, `calcular_custo` e a nova liam pelo **ator**, enquanto `processos.user_id`/`clientes.user_id` guardam o **dono** — invisível na conta 1 (ator = dono), mas um membro de escritório ouviria "nenhum processo" sobre o acervo da firma e nunca conseguiria confirmar uma prévia (chave de confirmação pelo ator → 409). `donoDe()` resolve o dono uma vez, e ferramenta nova nasce recebendo o dono. Tela anuncia a capacidade (chip "Movimentações recentes" e texto de abertura). 173 testes, 456 asserções. **Smoke pago autorizado e gasto:** um turno real com a frase do dono, fila → `worker-assistente` → provedor → ferramenta (`etapas=[{processos_movimentados, ok}]`) → canal → histórico, respondendo "3 processos … 10 movimentações" com os números listados.
- 2026-11-08 — Acabamento da resposta de movimentações e do estado "pensando". O cartão deixou de repetir em lista o que o texto do modelo já diz em prosa: agora é cabeçalho (`Movimentações · 1 a 8 de nov de 2026` + `3 processos · 10 movimentações`) e uma linha por processo — número, selo de monitoramento, classe em caixa de título sem o código do CNJ (`APELAÇÃO CÍVEL (198)` → `Apelação Cível`), **sigla do tribunal** no lugar do segmento `J.TR` (`8.05` → `TJBA`, por `TribunalCnj`, que degrada para o próprio segmento quando não catalogado), contagem com plural correto, data em `3 de nov` e o texto do ato como citação. Datas são formatadas a partir do `Y-M-D` em pedaços: `new Date('2026-11-03')` seria lido como UTC e imprimiria **2** de novembro em São Paulo — um dia a menos no dado que a tela afirma. O link do processo virou ação secundária (alvo de 44 px preservado, peso de link). Enquanto o modelo pensa, a bolha mostra três pontos; quando o texto começa a chegar, um cursor piscando; a etapa concluída ganha ✓ e `[data-estado]` narra a fase (`Pensando no seu pedido…` → `Lendo os dados e redigindo a resposta…` → `Escrevendo a resposta…`). Animação respeita `prefers-reduced-motion`; os enfeites são `aria-hidden` e quem fala com leitor de tela continua sendo o `role=status`. Passe visual em Chrome headless com o **payload real** da conversa 2 e o CSS/JS reais, nos quatro recortes (1440 e 390 px × claro e escuro), nos dois estados: sem transbordamento horizontal e selo, citação e link legíveis nos dois temas. 174 testes, 459 asserções — inclui o caso que prende a sigla do tribunal.
- 2026-11-08 — Gaveta de conversas no ar. Coluna `arquivada_em` (migration 2026_09_03_100100 + ALTER em produção,
  com índice `(ator_id, arquivada_em, updated_at)`); `abrir()` passou a ordenar por `updated_at` e a aceitar conversa
  ENCERRADA quando o id é pedido, enquanto `abrirAtiva()` guarda a confirmação de prévia — sem ela, prévia de conversa
  encerrada voltaria a gravar cálculo. Reabrir limpa `encerrada_em` no controller, nunca no motor: o job e o SSE
  rebuscam a conversa com `whereNull('encerrada_em')` e um turno de conversa encerrada morreria em silêncio com a
  mensagem do dia já gasta. Quatro endpoints (`conversas`, `conversas/{id}/mensagens`, `.../titulo`, `.../arquivar`);
  arquivar responde 409 enquanto há turno em voo na conversa (`PoliticaUso::emVooNaConversa`). A lista esconde conversa
  sem título — `index` cria uma a cada visita e só o primeiro pedido a nomeia. Busca escapa `%` e `_` do ILIKE, e a
  paginação usa cursor pelo par `(updated_at, id)`, estável quando uma conversa sobe entre duas páginas. 🔴 A gaveta
  mostra/esconde por CLASSE: o preflight do Tailwind v4 traz `[hidden]{display:none!important}` e a gaveta fixa do
  desktop não aparecia. Títulos das duas conversas existentes preenchidos por backfill, senão nunca entrariam na lista.
  194 testes, 538 asserções; 8 mutações provaram as asserções novas. Passe visual em Chrome headless com a tela real
  autenticada (ator 1), 390×844 e 1440×900, claro e escuro, nos estados conversa / gaveta / menu ⋯ / modal de excluir:
  sem transbordamento horizontal, alvos de 44 px e cores dos tokens do tema. Não verificado: a gaveta em navegador
  real com SSE ao vivo, a limpeza de listeners na navegação SPA e o arraste da borda para abrir (não implementado).
- 2026-11-09 — Revisão externa e a passada de correção. Três defeitos reais, dois deles invisíveis para a
  suíte e para o passe visual (nenhum navegava pelo SPA): **(1)** `assistente.js` e `assistente-gaveta.js` eram
  IIFE anônimos e o SPA carrega cada script UMA vez (dedup por path em `_scriptsCarregados`) — abrir uma conversa
  pela gaveta trocava o `#app` sem religar nada, e era exatamente o caminho principal da entrega. Viraram
  `window.initAssistente` / `window.initAssistenteGaveta`, com `data-spa-init` nos dois `<script>`; medido em
  Chrome headless com navegação SPA de verdade (sem reload: `ready` e `gavetaReady` no DOM novo, 4 turnos pintados,
  ☰ respondendo). **(2)** `reiniciar` encerrava a conversa de atividade mais recente, não as abertas — e, desde que
  a gaveta deixou reabrir conversa antiga, duas ficam abertas ao mesmo tempo: a mensagem seguinte caía na outra e o
  modelo recebia um histórico que a tela tinha acabado de limpar, o anti-objetivo escrito na spec.
  `HistoricoConversa::encerrarAbertas()` fecha todas e não cria linha órfã. **(3)** O menu ⋯ do último item da
  página nascia fora de `.assistente__rolo` (`overflow-y:auto` clipa nos dois eixos) e Renomear/Excluir ficavam
  inalcançáveis; virou bloco dentro do item, e agora fecha por clique fora e por Esc. Também: abrir a gaveta não
  foca mais o campo de busca (o teclado do celular subia sozinho) — o foco vai para a própria gaveta.
  197 testes, 546 asserções. O teste do reabrir passou a rodar o JOB de verdade: com `Queue::fake()` ele não
  provava nada sobre os três `whereNull('encerrada_em')` do motor.
  Foco preso na gaveta sobreposta do celular (o desktop não prende: ali ela é faixa fixa, não diálogo) — medido
  com 16 Tab e 4 Shift+Tab sem sair, e Esc devolvendo o foco ao ☰.
  Cada item mostra a última atividade no relógio de São Paulo ("02:26", "Ontem, 00:46", "Quinta, 02:46",
  "15 de out", "5 de out de 2025"); Esc dentro do renomear cancela a edição sem fechar a gaveta.
  Pendências aceitas, não corrigidas: campo `corrente` da API da lista sem leitor no front (o front marca o item por
  `data-conversa-id`); conversa nova só entra na lista no próximo carregamento da gaveta; item pode ser "engolido"
  na paginação se subir de página entre dois carregamentos; `arquivada_em` ficou `timestamp(6)` em produção contra
  `timestamp(0)` da migration.
- 2026-11-09 — Barra do título e caixa de envio fixas na tela; a conversa rola entre as duas. A barra gruda em
  `--assistente-topo`, a altura real da topbar do app medida em JS (cravar 64px quebraria no celular). No desktop
  a gaveta também gruda, por `float:left` + `position:sticky` com `z-index:1` — antes ela rolava para fora e
  passava por cima da topbar. 🔴 Um grid de duas colunas foi tentado e descartado: sem `grid-template-rows`, o
  `-1` de `grid-row:1 / -1` aponta para a última linha EXPLÍCITA, que não existe, e a barra foi parar no meio da
  tela. No celular o bloco de envio encolheu (rótulo só para leitor de tela, duas linhas de digitação): a conversa
  visível subiu de ~460 para 579 px de 844.
- 2026-11-09 — Caixa de envio redesenhada como pílula única (campo + botão redondo de 44 px), no lugar do rótulo
  visível, da área de três linhas e do botão retangular. Cresce com o texto até 120 px e depois rola; nasce
  desabilitada com o campo vazio; Enter envia e Shift+Enter quebra linha. Com isso a conversa visível no celular
  subiu para 660 px de 844 (era ~460 antes da barra e do envio virarem fixos). Medido nos quatro recortes.
- 2026-11-09 — Barra e caixa de envio passaram a ocupar a largura inteira da área de conteúdo, e o bloco de envio
  encolheu (93 px no celular, era 106). O recuo é uma variável (`--assistente-gutter`) compensada por
  `margin-inline` negativa; a primeira versão deixou o `@media` do celular ANTES da regra base e a barra saiu com
  422 px numa tela de 390 — transbordamento, pego na medição. No desktop a seção perdeu o `max-width`: quem segura
  a largura de leitura agora é a coluna da conversa, 900 px centralizada.
- 2026-11-09 — Três defeitos de celular corrigidos. A barra não ficava rente ao cabeçalho do app porque a medição
  só conhecia `.topbar`, e no celular a faixa é `.mobile-auth-topbar` (69 px): a barra grudava em 0, por baixo
  dela. No iOS, o teclado abria e a caixa de envio ia parar no meio da tela — o `sticky bottom` fica preso ao
  viewport de layout, que o iOS não encolhe; agora `visualViewport` alimenta `--assistente-teclado` e o envio
  sobe junto (encanamento medido; o comportamento em iOS real não foi verificado por aqui). No escuro, o campo de
  busca da gaveta aparecia como um retângulo de outra cor: o tema pinta `[data-theme=dark] input:not(…)×3` e
  vencia por um ponto de especificidade — conferido com `CSS.getMatchedStylesForNode`, não por tentativa.
- 2026-11-09 — Celular virou tela cheia de chat, no padrão que o Felipe pediu ("igual ao ChatGPT, só abre o chat"). Duas medições comandam o desenho. (1) `sticky` gruda no viewport de LAYOUT, e nem iOS nem Android encolhem esse viewport quando o teclado abre — eles ROLAM o viewport VISUAL dentro dele: a barra da conversa e a topbar do app saíam de vista e a caixa de envio ficava boiando no meio da tela, porque `--assistente-teclado` adivinhava quanto subir a partir de `innerHeight - visualViewport.height`, medida que também conta a barra de endereço. (2) Trocar `sticky` por uma coluna de altura `visualViewport.height` no fluxo normal NÃO resolveu: a coluna continua ancorada no TOPO do layout viewport, que com o teclado aberto está acima da área visível — a tela apareceu inteira PRETA, com o conteúdo desenhado fora de vista. Desenho final, até 1023 px: `.assistente` é `position: fixed` com `top: var(--assistente-vv-top)` e `height: var(--assistente-vv)`, os DOIS números vindos do `visualViewport` por JS (`offsetTop` e `height`); `100dvh` não serve em lugar nenhum disto, porque não desconta teclado nem deslocamento. Dentro, `flex-column`: barra e envio nas pontas, só `.assistente__conversa` rola (`min-height:0` obrigatório, senão o item de flex não encolhe e a coluna estoura). O véu e a gaveta recebem o mesmo par de variáveis, para cobrirem a área visível e não o layout viewport. A topbar do app sai da tela no celular (`body:has([data-assistente]) .mobile-auth-topbar{display:none}`) e a barra da conversa passa a ser o cabeçalho; como ela era a única saída, o rodapé da gaveta ganhou **Voltar ao OficialData** (`.assistente__voltar`, escondido no desktop, onde a sidebar continua). `html`/`body` param de rolar — todo o `:has` é de propósito: se o SPA mantiver esta folha carregada em outra tela, as regras deixam de casar sozinhas. Como a conversa passou a ser o bloco com rolagem, `log.scrollTop = log.scrollHeight` — que era inerte — voltou a valer, e turno novo, cartão de resultado e stream de texto puxam para o fim **só quando a pessoa já estava no fim** (medido antes de inserir). Desktop (≥1024 px) segue `sticky` com rolagem de página, intocado. Passe visual em Chrome headless com a view real e o payload real da conta 1, em oito recortes: 390 px sem teclado, com teclado (`visualViewport` falso de 516 px) e com teclado **mais deslocamento** (`offsetTop` 336, que é o caso que tinha dado tela preta), gaveta aberta sobre o teclado, e 1440 px — claro e escuro. Com teclado e deslocamento: seção 336→852, barra visível em 336 e caixa de envio terminando em 852. Limitação: o teclado foi **simulado**; falta a conferência no aparelho do Felipe.
- 2026-11-09 — O assistente passou a conhecer o CATÁLOGO, que era a causa real da recusa relatada pelo dono: ele
  pediu o que consultar para avaliar um futuro sócio e ouviu que o produto não faz consulta sobre terceiros. Duas
  causas somadas. Mecânica: o prompt proíbe inventar fonte e nenhuma das cinco ferramentas devolvia catálogo, então
  a única pergunta que o prompt proibia responder de cabeça não tinha ferramenta — o dead-end era obrigatório.
  Deriva: as instruções enumeravam capacidades e nunca diziam que consultar CPF/CNPJ de terceiro em fonte oficial é
  o produto lícito que o cliente compra, e o vácuo virou sermão de privacidade para o dono de uma plataforma de
  diligência. Entraram `catalogo_fontes` e `buscar_alvo`, `investigacao`/`bens` nos destinos com gate, e o prompt
  passou a declarar o negócio, proibir ressalva moral e proibir recusar o pedido inteiro por não poder executar:
  orienta tudo (fontes, preço, prazo, dado que falta no alvo) e encaminha só a execução. `ferramentas_max` 4 → 6,
  porque o turno de orientação já gasta 4 leituras gratuitas. **Duas correções vieram da medição, não da leitura:**
  o panorama completo pesava 35 KB por chamada (~9k tokens de contexto pago em toda rodada seguinte), então virou
  contagem por grupo + 5 nomes de exemplo, com detalhe sob demanda, teto de 40 fontes por grupo e 3 especificidades
  por fonte — 185 fontes disponíveis para PF não cabem numa resposta; e a primeira versão do teste do `em_breve` era
  vazia, porque a produção não tem nenhuma nesse estado. `config:cache` nos sete containers e `queue:restart`
  conferido por PID (worker-assistente saiu de 25 h de uptime). 14 testes novos, 211 verdes na pasta do assistente,
  Pint limpo. Nada aqui gasta dinheiro: as duas ferramentas são leitura local, e a execução paga é o incremento 2.
- 2026-11-09 — Barra e caixa de envio redesenhadas, e o desktop voltou a ficar esquadrado. Três defeitos medidos em Chrome headless com a view e o payload reais da conta 1, em 1440 e 1920 px, claro e escuro. (1) O título da conversa saía com **28 px em negrito** e truncado no meio: `.assistente h1` (0,0,1,1) vencia `.assistente__barra-titulo` (0,0,1,0) por especificidade — corrigido com `.assistente .assistente__barra-titulo`, 16 px/20 px, e o subtítulo passou a ser só `Assistente IA`, com `piloto privado` virando selo à direita (`.assistente__selo-piloto`, escondido abaixo de 1024 px). (2) **Três alinhamentos diferentes na mesma tela**: a barra e o envio começavam na borda da área de conteúdo e a conversa no centro de uma coluna de 900 px — em 1920 px a diferença era de ~200 px, e era isso que deixava a tela torta. Entrou `.assistente__faixa`, a coluna interna (`max-width: var(--assistente-col)`, `margin-inline:auto`) que a barra, a conversa e o envio agora COMPARTILHAM; faixa nova em volta dos filhos do `<header>` e do `<form>`, sem tocar em nenhum seletor do JS (todos são por `data-*`). (3) A gaveta ficava 24 px afastada da borda e a barra passava 24 px POR CIMA dela (`margin-left:-312px` contra um `padding-left:336px`), e o rodapé dela (`Felipe · N de M mensagens hoje`) caía fora da tela porque `height:calc(100vh - topbar)` somava os 24 px de `padding-top` da seção: a gaveta foi para `-336px` (encosta na borda, a barra começa exatamente onde ela acaba) e o desktop perdeu o padding vertical. Acabamento: marca de 34 px à esquerda do título, pílula de envio com raio 26 px, elevação discreta e anel de foco por `box-shadow` (o `outline` saía quadrado em volta da pílula), e a conversa some num degradê por baixo do envio no desktop, no lugar da linha dura — o `::before` só existe acima de 1024 px, onde o `form` é `sticky` (no celular ele é `static` dentro de uma seção `fixed` e o pseudo ancoraria na seção). Só tokens do tema, nenhuma paleta própria. 213 testes verdes em `tests/Feature/Assistente`. Limitação: a conferência foi headless (claro/escuro em 1440, 1920 e 390 px); falta o olho no aparelho do Felipe.
- 2026-11-09 — Acabamento pedido pelo dono depois do primeiro uso real, e três dos quatro itens eram defeito meu.
  **(1) Vazamento de instrução na tela:** escrevi ordem ao modelo ("Só ofereça fonte com estado disponivel",
  "diga isso se o usuário pedir a lista inteira") no campo `observacao`, que o `result()` do `assistente.js`
  renderiza — o usuário leu seis balões de ordem interna como se fossem resposta. Agora o texto de cliente fica em
  `observacao` e a ordem em `orientacao`, que `ConversaAssistente` remove do que vai à TELA e mantém no que vai ao
  MODELO, espelhando o `para_tela`, que faz o inverso. Dois testes prendem os dois lados.
  **(2) Etapas genéricas:** o turno mostrava "Consultando ferramenta" cinco vezes porque as ferramentas novas não
  estavam em `AssistenteStreamController::ROTULOS`; agora dizem o que fazem, e `abrir_tela` deixou de ser
  "Preparando o destino". **(3) Resposta sem forma:** o prompt ganhou estrutura obrigatória (recomendação em uma
  frase → o que falta → o que decidir, no máximo 6 linhas, sem saudação nem resumo) e a proibição de repetir em
  prosa a lista que o painel já mostra. **(4) Pedido novo, atendido:** o resultado virou painel clicável com caixa
  por fonte, total ao vivo e atalho para `/app/consultas` já com fontes e alvo — a tela de consultas **já** aceitava
  `?fonte=a,b`, `?alvo=participante:ID` e `?kit=`, então não foi preciso tocar nela. Execução dentro do chat segue
  sendo o incremento 2. **Três defeitos só apareceram no navegador, nenhum em teste:** `.assistente label` é (0,1,1)
  e vencia `.assistente__fonte`, jogando a caixa de marcar para cima do nome e deixando a linha inteira em negrito;
  `birthdate` e `nome_mae` chegavam crus ao usuário, agora traduzidos com degradação para o próprio nome; e
  `.assistente__grupo` **já existia** — é o cabeçalho de data da gaveta, em caixa alta e 700 —, então o panorama
  saía em versalete e a minha regra ainda punha borda nos cabeçalhos da gaveta (renomeado para
  `.assistente__panorama-item`). Passe visual em Chrome headless 153 com o CSS, o JS e o payload REAIS (grupo
  judicial: 89 fontes, 40 entregues, 49 omitidas), nos quatro recortes 1440/390 × claro/escuro: sem transbordamento
  horizontal nos dois temas, CTA 9,7:1 no claro e 6,7:1 no escuro, estado vazio 8,4:1 e 7,6:1, 10 linhas à vista e
  30 colapsadas. **Limitação:** a bancada simula `fetch` e `EventSource` (o SSE real pela rede não foi exercitado) e
  o teclado do celular não foi conferido no aparelho. `?v=` do CSS e do JS subiram para 28 e 15 — sem isso o
  navegador serviria o antigo. 16 testes no arquivo do catálogo, 213 verdes na pasta, Pint limpo.
- 2026-11-09 — Conversa nova deixava a caixa de texto PARADA NO MEIO DA TELA. Causa: no desktop quem rolava era a página, e o envio era `position: sticky; bottom: 0` — sticky só gruda quando há rolagem, e numa conversa vazia (só a introdução) a página não passava da altura da janela, então a caixa ficava onde o fluxo a deixou, logo abaixo da introdução. Entrou `.assistente__palco`, a coluna flex que segura barra, conversa e envio (`height: calc(100vh - var(--assistente-topo))` no desktop, `flex:1` dentro da seção fixa no celular): quem empurra o envio para o rodapé passa a ser o flex, com ou sem mensagem. A gaveta fica FORA do palco, porque continua `fixed` no celular e `float`+`sticky` no desktop — dentro de um container flex o `float` é ignorado. Efeito colateral bem-vindo: a rolagem agora é da conversa, como já era no celular, e o auto-scroll voltou a valer no desktop (o JS só mexe em `log.scrollTop`, que era inerte enquanto quem rolava era a página) — medido com 60 mensagens: `scrollHeight - scrollTop - clientHeight = 0` no load, 7.223 px de sobra dentro da conversa e zero de rolagem na página. Armadilha achada na medição: `margin-left/right: auto` no eixo CRUZADO de um flex em coluna DESLIGA o `stretch`, e a conversa vazia media **zero de largura** — a coluna encolhia/esticava conforme o tamanho da mensagem; corrigido com `width:100%` junto do `max-width`, deixando de fora o botão de mensagens anteriores, que deve ter a largura do próprio rótulo. Conferido em 1440, 1920 e 390 px, claro e escuro, nos dois estados (conversa nova e conversa com histórico); 213 testes verdes em `tests/Feature/Assistente`.
- 2026-11-09 — Degradê acima da caixa de envio: o texto que passava por ele saía pela METADE e lia como defeito, não como efeito (apontado pelo dono). Três mudanças, todas conferidas em print: (1) a conversa ganhou `padding-bottom` (24 px no desktop, 12 px no celular), então EM REPOUSO a última linha fica acima da rampa em vez de nascer dentro dela — era o caso mais visível, porque o auto-scroll sempre para ali; (2) a rampa subiu de 32 px para 56 px e a base dela (os primeiros ~19 px) virou OPACA, de modo que o texto que entra desaparece inteiro em vez de aparecer cortado, com as paradas seguintes suavizadas para não deixar borda visível de onde o degradê começa; (3) entrou `backdrop-filter: blur(8px)` com `mask-image` na mesma rampa, o que faz o texto sair de FOCO antes de sumir. As paradas com `color-mix` vêm numa segunda declaração, depois do gradiente simples: navegador sem suporte ignora e fica com a versão linear. O efeito é só do desktop — no celular o `form` é `static` dentro de uma seção `fixed` e o pseudo-elemento ancoraria na seção inteira; lá a separação continua sendo a linha de borda. Conferido em 1440 e 390 px, claro e escuro, em repouso e com a conversa rolada no meio.
- 2026-11-09 — **Resposta curta: o texto estava certo, o excesso era dos cartões.** O dono mostrou um turno de
  diligência de futuro sócio em que o modelo obedeceu (3 linhas) e a tela devolveu um panorama com 12 grupos ×
  5 nomes, MAIS quatro cartões de grupo com 10 linhas cada e a mesma nota de rodapé cinco vezes. Três cortes:
  (1) teto próprio de **um detalhe de grupo por turno** (`assistente.catalogo_grupos_por_turno`, no
  `OrcamentoTurno`) — a recusa acontece antes de gastar ferramenta, o `call_id` recebe a saída exigida pela API
  com o motivo, e o prompt ganhou a regra de abrir só o grupo recomendado; (2) o panorama perdeu os nomes de
  exemplo na TELA (seguem indo ao modelo) e cada grupo virou `<button>` que abre o detalhe por
  `POST /app/assistente/catalogo` — leitura de config, R$ 0, sem turno de IA e sem consumir mensagem do teto
  diário; (3) linhas à vista por cartão de 10 para 5 e `nota()` descartando rodapé repetido numa janela de
  quatro. **Armadilhas achadas só no navegador:** a linha do panorama virou botão e perdeu a aparência (reset de
  fundo/borda/alinhamento), sem nada que dissesse "clique" — entraram a seta `›`, o sublinhado no hover e o aviso
  "toque num grupo para ver as fontes" no subtítulo; a seta como 3º filho do `space-between` jogou a contagem para
  o meio, cada linha num x diferente (`margin-left:auto` devolveu); e a regra geral de 640 px virava o topo em
  COLUNA, certo para a linha de fonte (preço + selos) e errado para o panorama, que dobrava para 24 linhas no
  celular — o item do panorama ficou em linha, com a seta ancorada à direita (celular caiu de 3.235 px para
  2.977 px de altura). Dedup de nota comparando só com a ÚLTIMA não resolveu: duas notas alternadas reviviam uma à
  outra, daí a janela de quatro. Passe visual em Chrome headless 153 com CSS, JS e payload reais, nos quatro
  recortes 1440/390 × claro/escuro: panorama sem exemplos, 5 linhas por cartão, 2 notas no total, zero
  transbordamento horizontal. O clique foi exercitado no navegador com a rota interceptada: sai
  `{"tipo_pessoa":"PF","grupo":"judicial"}` e entra um segundo cartão completo, com cesta e botão de consultar.
  **Limitação:** a bancada simula `fetch`/`EventSource`; a rota `/app/assistente/catalogo` pela rede real e o
  teclado do aparelho não foram exercitados. 8 testes novos em `RespostaCurtaTest.php` (o teto foi provado nos
  dois sentidos: com 1 passa um cartão, com 2 passam os dois), 221 verdes na pasta, Pint limpo.
- 2026-11-09 — **Recorte por estado e fim da resposta-catálogo.** Reclamação do dono: "vasculhar a vida de
  um futuro sócio" devolveu o catálogo inteiro, depois 89 certidões judiciais, e dizer "é de São Paulo"
  devolveu o catálogo outra vez com as mesmas 89. Três causas, três correções. (1) O catálogo não tinha
  eixo de estado: `catalogo_fontes` ganhou `uf`, servido por `App\Support\Consultas\EscopoUfFonte`
  (`uf_escopo` do catálogo → `CoberturaUf` → nacional); judicial PF em SP sai de 89 para 27, com 62
  declaradas fora do recorte. (2) Sem UF, nada dizia o que recomendar primeiro: a cobertura nacional foi
  para a frente da lista e dos exemplos, e `depende_da_uf` conta o que espera o estado, com o prompt
  mandando responder tudo numa mensagem — nacional, UM grupo e a pergunta do estado em uma frase. (3) O
  modelo não sabia o que já estava na tela, porque `paraModelo()` só manda texto: `cartoesCatalogo()`
  anuncia os cartões nas instruções e o turno recusa repetir qualquer um deles antes de gastar ferramenta.
  Na tela, o grupo passou a abrir inline, dentro da linha clicada, com toggle, selo `Só UF` por fonte e o
  rodapé de fontes fora do estado. 228 testes da pasta verdes (860 asserções); passe visual em Chrome
  headless com o payload REAL do catálogo nos quatro recortes (1440/390 px × claro/escuro): cartão dentro
  da linha, nenhum cartão sobrando no fim do log, segundo clique fecha e sem transbordamento horizontal.
  `worker-assistente` reiniciado (PID 114197 → 226977). **Não exercitado:** turno pago real — a mudança de
  comportamento do modelo está presa por prompt, pelas asserções do guard e pelo recorte da ferramenta,
  não por uma conversa paga.
- 2026-11-10 — **Sidebar do app alcançável de dentro do chat.** Reclamação do dono: "dentro da tela do
  assistente de IA não consigo abrir a sidebar". Causa: a tela cheia de 09/11 esconde a
  `mobile-auth-topbar`, e com ela some o `#sidebar-open-btn`, que é o ÚNICO gatilho do drawer —
  `Voltar ao OficialData` levava ao painel, nunca ao menu. Correção em três peças. (1) O rodapé da
  gaveta ganhou o botão **Menu** (`[data-abrir-menu-app]`), que fecha a gaveta de conversas e abre o
  drawer do app. Ele e o **Início** (o antigo "Voltar ao OficialData") ficam lado a lado, de largura
  igual, em `.assistente__saidas` — empilhados como dois links azuis eles repetiam "… do OficialData"
  e comiam 88px do pé da gaveta; o rótulo encolheu porque o par divide 288px num aparelho de 390, e a
  frase inteira foi para o `aria-label`. O par nasce escondido no desktop, onde a sidebar continua
  na tela. (2) `layout.js` passou a expor `window.openSidebarDrawer` ao lado do `closeSidebarDrawer` que
  já existia — mesma função do botão, para não haver dois caminhos; o clique no botão escondido fica
  como fallback da página servida antes do deploy. (3) Entre 768 e 1023 px **com toque** não há rail
  (ele exige `hover: hover`) e a sidebar fica em fluxo com `z-index: auto`, debaixo da tela cheia do
  chat (`fixed`, `z-index: 35`): nessa faixa ela volta a ser gaveta `fixed` em `z-index: 50`, com o
  véu do layout em 40 por cima do chat e o `X` de fechar (que é `md:hidden`) de volta. Desktop
  intocado: lá o rail já é `z-index: 40`, acima da gaveta de conversas (1) e da barra/envio (20/21).
  Passe visual em Chrome headless com a view real da conta 1, 390×844 claro e escuro, 820×1100 e
  1440×900: par visível só abaixo de 1024 px, sidebar medida em `position: fixed`, `z-index: 50`,
  aberta e no topo do ponto (`elementFromPoint`), sem transbordamento horizontal. O par foi medido de
  novo em 320/390/820 px, claro e escuro: dois alvos de 44 px e largura igual (117 px em 320, 140 em
  390), nenhum rótulo cortado, nenhuma rolagem lateral. **Não exercitado:**
  o aparelho do Felipe — o toque e o `hover: none` do tablet foram emulados pelo Chrome.

- 2026-11-10 — Gaveta RETRÁTIL no desktop e lista remorfada. (1) Acima de 1024 px a gaveta era faixa
  permanente, sem como sair dela: ganhou `⟨` no topo, e o `☰` da barra — o mesmo botão que no celular
  abre a gaveta — reaparece recolhido e devolve os 336 px. O estado é a classe
  `assistente--gaveta-recolhida` na seção (nunca `hidden` no `aside`: o preflight do Tailwind v4 traz
  `[hidden]{display:none!important}`) e fica no `localStorage`, porque cada navegação do SPA repinta a
  tela. Recolhida, a lista nem é buscada. (2) O `☰` recolhido vai para o EXTREMO ESQUERDO da área de
  conteúdo, e não para dentro da coluna de leitura: a faixa é centralizada em 900 px e em 1440 px o
  botão nascia a ~140 px da borda, solto no meio. Ele é `absolute` sobre a barra, então marca, título e
  conversa continuam alinhados na mesma coluna; o pino só vale por **container query**
  (`@container (min-width:976px)` sobre a barra, que é quem sabe a própria largura — a sidebar do app
  varia entre 64 e 256 px), porque abaixo disso a faixa já ocupa a barra inteira e o botão em fluxo já
  está na borda; pinado ali ele cairia por cima da marca. 🔴 Dois defeitos medidos e corrigidos no
  caminho: `position:relative` na barra REATIVOU o `top:var(--assistente-topo)` do `sticky` do celular
  (o desktop a deixa `static`, e é isso que torna aquele `top` inerte) e a barra descia 64 px, nascendo
  POR BAIXO da conversa — resolvido com `top:auto`; e `.assistente__recolher{display:none}` (0,1,0)
  perdia para `.assistente button` (0,1,1), então o botão de recolher aparecia no celular ao lado do X.
  (3) Morfologia da lista: o item virou pastilha arredondada com realce de hover, no lugar da faixa de
  borda a borda com filete azul; título 15 px/600 (era 16/500) e apoio 12 px; o cabeçalho de data ficou
  11 px e **sticky** no topo do rolo; a LINHA INTEIRA abre a conversa (overlay `::after` do link sobre a
  pastilha, com as ações num nível acima) e o `⋯` só aparece na linha sob o ponteiro, com
  `pointer-events:none` enquanto invisível para o clique na linha não morrer num botão que ninguém vê —
  em tela de toque, sem `hover`, ele segue sempre visível. O overlay é da LINHA, nunca do item: ancorado
  no item cobriria o bloco Renomear/Excluir. Passe visual em Chrome headless com a view e o payload
  reais da conta 1, claro e escuro, em 390, 1024, 1280, 1440 e 1920 px, nos estados lista / hover /
  recolhida / reaberta: sem transbordamento (os 4 px em 1024 px existem igual com a gaveta aberta, são
  anteriores), alvo de 55 px por linha, `☰` em x=264 (8 px da borda) em 1280+ e marca/conversa na mesma
  coluna. Contraste medido: na pastilha ativa o cinza de apoio dava 3,6:1 no claro e passou para o tom
  forte do tema (8,2:1); ativo 8:1 no claro e 7:1 no escuro. 228 testes verdes em
  `tests/Feature/Assistente`. **Não exercitado:** o `@media(hover:hover)` do `⋯` — este Chrome headless
  responde `hover: none` mesmo com emulação por CDP, então a revelação só foi lida no código; a falha,
  se houver, é benigna (o `⋯` fica sempre visível). Falta o olho do Felipe em navegador de verdade.
- 2026-11-10 — **Consulta pelo chat.** Pedido do dono: "consultar direto pela tela de assistente; se faltar
  documento/matrícula/placa/telefone, você pede" — até aqui o botão levava à tela de Consultas. Entraram
  `App\Services\Assistente\CestaConsulta` (preparar → cotar → confirmar → situação), a ferramenta
  `preparar_consulta`, quatro rotas em `/app/assistente/consulta/*` e o cartão de confirmação no
  `assistente.js`. Decisão de desenho: **nenhuma regra de dinheiro nova** — cotar e confirmar chamam os métodos
  do `ConsultaController` com a identidade e a sessão da requisição real, então preço exibido = preço cobrado
  por construção. Dois achados de teste: a sub-requisição precisa do MESMO host da real, senão o `Referer` é
  descartado e o lote nasce sem origem; e o teto de tamanho do prompt (5411) estourou — o detalhe da ferramenta
  foi para a descrição dela e o teto subiu para 5800. `tests/Feature/Assistente/CestaConsultaTest.php`: 14
  casos, 85 asserções (estados, isolamento de conta, cartório fora de bloco, cobrança única com replay, teto
  diário, alvo novo só no clique, gate do piloto); teto e isolamento provados quebrando-os de propósito. Pasta:
  262 testes verdes, Pint limpo. Passe visual em Chrome headless com a view real da conta 1 e as quatro rotas
  simuladas, 1440×900 e 390×844, claro e escuro, nos estados falta de dado / pronta desabilitada / pronta
  habilitada / confirmada: sem transbordamento, botões e campos de 44 px, cores dos tokens. Em produção:
  `route:cache`, `worker-assistente` reiniciado (PID conferido), `ASSISTENTE_FAIXA3_ATIVA=true` por append no
  `.env` + `config:cache` **só no app** (a flag só é lida no clique, que é requisição web). Smoke gratuito do
  preparo com o CNPJ da casa: CNDT `pronta`; confirmação veicular, matrícula e titular por telefone pedindo
  exatamente os campos esperados. **Não exercitado:** turno pago com o modelo chamando a ferramenta, e nenhuma
  confirmação real (nem ordinária nem de cartório) — fica para a primeira corrida supervisionada pelo dono.
- 2026-11-11 — **O assistente passou a ler e organizar as pastas de processos.** O dono perguntou "quais são
  minhas pastas de processos?" e ouviu "abra a tela de processos; há 1.043 cadastrados". Causa: nenhuma das
  ferramentas lia `processo_pastas` — `contexto_conta` só conta e `buscar_processos` exige termo —, então o
  encaminhamento à tela era a única saída. Entraram `pastas_processos` (leitura) e `organizar_pastas`
  (proposta + clique), o prompt passou a proibir responder pergunta de pasta mandando abrir a tela, e o teto
  do prompt foi a 6200. Decisão: a ESCRITA não é aplicada direto pelo modelo, mesmo sendo grátis — o contexto do
  turno carrega texto de terceiro e excluir pasta não tem desfazer; custa um clique.
  `tests/Feature/Assistente/PastasProcessosTest.php`: 6 casos, 38 asserções; o isolamento de conta foi provado
  removendo o `user_id` de propósito (2 casos caem). Pasta: 268 verdes, Pint limpo. Produção: `route:cache`,
  `worker-assistente` reiniciado por PID, leitura real da conta 1 conferida (1 pasta, "Processos Marcello", 41
  processos; 1.002 sem pasta). **Não exercitado:** turno pago com o modelo, e o passe visual dos dois cartões
  novos — eles só usam classes já medidas (`assistente__fonte`, `__mov`, `__cesta`), sem CSS novo.
- 2026-11-11 — **Cesta, oferta de relatório e digitação.** Reclamação do dono: a linha "12 fontes · R$ 7,14 ·
  4 na cota" era fraca para o ponto principal do cartão, o relatório saía como linha de lista com link solto,
  e a resposta aparecia em blocos. (1) A cesta virou barra tingida, com total em número grande, CTA com a
  quantidade ("Consultar 12 fontes"), `Marcar todas` e `Abrir na tela de Consultas` como links e a frase "o
  clique não cobra"; no desktop gruda no pé da rolagem (`sticky`), no celular não. (2) O relatório virou painel
  de oferta (`.assistente__oferta`) com nome, o que cobre, preço por versão e botão `Pedir relatório`; o do
  inquilino passou a mandar `precos` (PF/PJ de `relatorios.inquilino.precos`). (3) "Dependem do estado" virou
  um bloco só, com seletor de UF que envia o pedido na conversa (gasta um turno, como digitar). (4) Conta-gotas
  no cliente: o stream lê o canal a cada ~400 ms e chega em rajadas; a fila solta ~70 letras/s (acelera com
  atraso), os cartões só nascem depois da última letra, e `prefers-reduced-motion`/aba oculta despejam de uma
  vez. Servidor de stream inalterado. Validado com stream simulado em Chrome headless, 1440 e 390 px, claro e
  escuro, sem transbordo horizontal; `RoteiroConsultaTest` 20/20.
- 2026-11-11 — **Oferta do relatório em destaque e em mensagem própria.** Segunda rodada do dono ("ainda fica
  meio apagado"; "consultas numa mensagem, o resto na próxima"): a oferta saiu de dentro do cartão do roteiro e
  nasce logo abaixo dele, como bloco próprio (`.assistente__oferta--solta`), único de fundo cheio — azul sólido,
  texto branco, preço em 20 px e botão branco. Sem turno extra de IA: é o mesmo payload `relatorio` do roteiro.
- 2026-11-11 — Marcas oficiais nas listas de fontes (seleção e cartão da consulta): mapa `App\Support\MarcasFonteTela` vai uma vez na página (`data-marcas`), nunca no resultado de ferramenta; registro de imóveis segue sem logo, só sigla. Cartão "Quem será consultado?" com o campo antes da lista, máscara de CPF/CNPJ (inclusive alfanumérico), conferência dos dígitos no campo, Enter e botão que só libera com documento válido. Validado em claro/escuro, desktop/celular por captura headless.
- 2026-11-12 — **Indicador de atividade e barra de envio.** Pedido do dono: animação melhor do "pensando/ferramentas" no PC e no celular, e barra de baixo melhor. A bolha do assistente nasce junto com o envio (antes do POST voltar) com marca pulsando e rótulo com brilho; cada ferramenta concluída entra em linha própria, em cascata, com o visto desenhado; com 3+ etapas a lista recolhe para "N etapas concluídas" ao fim do turno. `[data-estado]` fica só para leitor de tela enquanto o turno corre (`.assistente--ocupado`); erro volta a aparecer nela. Envio: pílula de uma linha no celular; a partir de 641px, campo em cima e pé com dica de teclado (só `hover:hover`), contador a partir de 2.600 caracteres e botão; durante o turno a seta vira anel girando. `prefers-reduced-motion` desliga tudo. Validado em claro/escuro, desktop/celular por captura headless com stream simulado (a dica de teclado só com `visibility` forçada: o headless responde `hover:none`).
- 2026-11-12 — **Linha de "pensando" refeita.** Segundo pedido do dono ("melhore a animação de Analisando os resultados"). Marca em dois caminhos (estrela grande gira meia volta, pequena cintila fora de fase) com halo de sonar; reticências próprias em onda; a frase troca rolando (`rotular`) e avança sozinha para "Preparando a resposta" 2,8 s depois da última etapa. Dois defeitos achados na captura e corrigidos: o degradê do brilho com `no-repeat` deixava o começo da frase transparente a cada volta, e ponto `inline-block` não herda o fundo recortado (precisa de cor própria). Validado por quadros em claro/escuro, desktop/celular.
- 2026-11-12 — **Roteiros de consulta viram escolha por clique.** O dono aprovou o cartão "Roteiros de consulta" e pediu que ele seja o jeito do assistente: pool EXTENSO de casos e perguntar na hora certa, porque a maioria das conversas precisa de perguntas até chegar no objetivo. Primeiro passo, só na tela (`public/js/assistente.js` → `opcoesRoteiro`, CSS `.assistente__opcao*`): cada pauta é um botão com ícone (pela chave; pauta nova sem ícone cai na lupa), nome e o que avalia; o clique escreve `Quero seguir o roteiro "<rótulo>" para uma empresa|pessoa física.` e envia, e a IA segue. Digitar continua valendo. A frase leva rótulo e tipo de alvo porque o modelo não lê resultado de ferramenta de turno anterior. Pedido "todos do mesmo tamanho e uniformidade": `grid-auto-rows:1fr`, descrição cortada em 2 linhas (texto inteiro no `title`) e um tom só. Título virou a pergunta ("Qual destes casos é o seu?"). Depois da escolha o cartão encolhe para o escolhido (visto + "Ver os outros N roteiros"). Também vale para o cartão de pauta inexistente. Validado por captura headless com histórico simulado, claro/escuro, 1440 e 390 px: altura única (95/111 px), sem rolagem horizontal, POST simulado (nenhuma IA chamada). Ida e volta com o modelo medida no mesmo dia (1 turno pago autorizado, `docs/provedores/openai/smokes.md`): numa conversa nova, só a frase do clique, o modelo chamou `roteiro_consulta` com `socio_futuro`/PJ e perguntou o estado, em 8,9 s e 2 rodadas. O texto final ainda listava nomes de fontes e indisponibilidades e mandava clicar em consultar na mesma frase em que perguntava a UF. Corrigido com gatilho de estado em código: com a UF vazia e `pendente_de_uf` não vazio, a `orientacao` do `roteiro_consulta` pede só duas frases (o roteiro está no cartão; a pergunta do estado, com o tribunal quando a pauta tem processos ou certidões) e deixa nomes, indisponíveis, não aplicáveis, relatório e o pedido de clique para a resposta com a UF. O prompt ganhou só a cláusula "se ele pedir o estado, só pergunte o estado". 2º turno pago (#23): duas frases, 145 tokens de saída contra 375, 6,8 s. 3º turno (#23, resposta `SP`): o modelo chamou a mesma pauta com `uf=SP`, citou 3 fontes pelo nome (com os processos do TJSP), pediu o CNPJ, citou protestos indisponível, relatório e o clique, em 3 linhas e 7,8 s; ainda mencionava os não aplicáveis sem ninguém perguntar. A pedido do dono, `nao_se_aplica` saiu do texto (prompt e `orientacao`: fica só no cartão, e no texto apenas se perguntarem); essa última mudança não foi remedida com turno pago. As conversas de teste #22 e #23 foram apagadas. O pool de pautas (8 em `consulta_pautas`) e perguntas além da UF seguem em aberto.
- 2026-11-12 — **Grupo do panorama abre com animação.** Pedido do dono: expansão fluida ao clicar num grupo do catálogo. Vaga virou grid `0fr→1fr` com fade e 4 px de descida (sem medir altura em JS), `inert` no lugar de `hidden`, corte removido ao assentar (cesta `sticky` preservada) e linha sem o bloco cinza do `button:disabled` durante a busca. Medido em Chrome headless com payload real: abre 0→632 px em ~250 ms e fecha em ~285 ms, claro/escuro, desktop/celular; `prefers-reduced-motion` desliga.
- 2026-11-12 — **Texto e cartões entram suaves.** Pedido do dono: o texto "cuspia" e os cartões (catálogo, roteiro, painéis) só surgiam. Gota com fade por span, velocidade com inércia, cartão com entrada + cascata das linhas (`assistente__surge`, classe removida por relógio).
- 2026-11-12 — **Caixa de envio virou pílula de uma linha, sem faixa (desenho C).** O dono achou feios o fundo em volta do campo (faixa de ponta a ponta com linha em cima) e a própria caixa (alta demais para uma linha, halo de 4 px no foco, botão com sombra). Três desenhos foram para uma prancha (A flutuante, B rebaixada, C pílula; cada um em desktop/celular, claro/escuro) e ele escolheu a C, pedindo que o celular ficasse harmônico com o botão como no desktop. Entregue em `public/css/assistente.css` + `index.blade.php`: pílula única nos dois tamanhos (campo de uma linha com a altura do botão — 44 px no celular, 40 px no desktop — mais 5 px de folga; 56/52 px no total), contorno fino em `--ui-border`, fundo `--ui-surface-raised` (no escuro fica um tom acima da conversa), sem sombra; foco = borda `--ui-action` + anel de 3 px a 14%. Cresce até 5 linhas (`max-height` 140/136 px) e rola por dentro; `mask-image` no padding do campo dissolve a linha que entra pela borda arredondada em vez de cortá-la. O pé saiu da pílula e virou grade de 3 colunas (dica de teclado à esquerda, só desktop com foco; aviso ao centro em `--ui-text-muted`; contador à direita) para nada pular. `.assistente p.assistente__aviso` porque `.assistente p` vencia a margem. Validado por captura headless em 1280/390 px, claro/escuro, vazio/foco/9 linhas (rolagem confirmada). Mesma limitação de sempre: a dica de teclado não aparece no headless (`hover:none`).
- 2026-11-12 — **Anel de foco fora e estado vazio centralizado ("igual ao ChatGPT").** Dois pedidos do dono na sequência da pílula. (1) O anel de 3px a 14% no foco lia como "sombreado em volta da barra" porque o campo fica focado quase sempre: saiu; no foco só a borda muda para `--ui-action`. (2) Conversa sem mensagem: no desktop (≥1024px) título novo **"Como posso ajudar?"**, texto da intro, pílula (duas linhas de altura, 760px no máximo) e sugestões ficam no MEIO do palco; no primeiro envio a pílula desce para o pé e fica. Mecânica: classe `assistente--vazia` na seção (Blade emite quando `$mensagens` está vazio; o JS derruba no `submit` ANTES de `ajustarAltura()`, senão o `min-height` do estado vazio ficava gravado no `style.height`, e devolve no "nova conversa"); `display:contents` na intro deixa título, parágrafos, `form` e sugestões se ordenarem no mesmo flex por `order`, sem mexer no DOM; `margin-top:auto` no título e `margin-bottom:auto` nas sugestões centralizam o grupo; a conversa vazia fica `display:none` e a rampa `::before` some. Celular/tablet seguem com a caixa embaixo (o teclado manda). Armadilha medida: `.assistente--vazia .assistente form` nunca casa (as duas classes moram no mesmo elemento) — é `.assistente.assistente--vazia form`. Validado por captura headless em 1440/390px, claro/escuro, vazio e depois do primeiro envio simulado: grupo centralizado (título em 307px, pílula 523–599px, sugestões até 752px de 900) e pílula em 772px depois. Defeito achado no print escuro e corrigido na hora: o `form` pintava `--ui-surface` (#171f26) e a página no escuro é `--ui-canvas` (#10161b, `dark-theme.css` pinta o `body` assim) — um retângulo mais claro atrás da pílula. O `form` ficou transparente e a rampa `::before` e a linha de estado passaram a ler `--assistente-fundo` (surface no claro, canvas no escuro). CSS em `?v=67`.
- 2026-11-12 — **Assistente conhece o canal API.** Pedido do dono depois de uma conversa em que "preço de uma API pra cartórios de matrículas" devolveu o catálogo de fontes da tela: o assistente não sabia que a API existia. Entraram `catalogo_apis` (R$ 0, leitura de `CatalogoApisProprias` + preços por função, nunca do prompt), `pedir_acesso_api` com confirmação no cartão (grava `api_pedida_em`, avisa o admin; liberar segue manual), destinos `apis`/`apis_tokens`/`planos_integrador`, intenção `api` e regra no prompt. Cartões validados em claro/escuro, 1440/390 por captura headless com histórico simulado; a descrição de parâmetro vai só a primeira frase, sem markdown nem emoji (a doc inteira fica em `/apis/{slug}`). Prova real com turno pago ainda não feita: pedir ao dono repetir a pergunta no chat.
- 2026-11-13 — **Barra da conta no topo do cartão de APIs.** Pedido do dono: os botões ficavam no pé de uma lista longa. Estado da conta (ponto verde/âmbar/cinza + frase) e as ações (Criar/Gerenciar tokens ou Pedir liberação em sólido; Assinar Integrador contornado; documentação como link ↗) passaram para logo abaixo do título, no panorama e no detalhe. Validado claro/escuro, 1440/390 por captura headless.
