---
status: em-andamento
atualizado: 2026-12-17
owner: Felipe / Claude
tags: [plataforma, marketing, whatsapp]
---

# Perfil de marketing

## PDFs comerciais — 27/10/2026

- [x] 18/11/2026 — **Vídeo de anúncio** na mesma tela, que passa a se chamar **Materiais comerciais**
  (aba, título e atalho da Central). Pasta nova `storage/app/videos/` com extensão por pasta
  (`MateriaisComerciais::EXTENSOES`): `videos/` só `.mp4`, as outras só `.pdf` — `.mp4` na pasta de
  propostas ou PDF na de vídeos dão 404. Material atual `video_anuncio` (padrão
  `videos/anuncio-reels/*.mp4`) com prévia `<video>` na linha (`preload=metadata`; `response()->file`
  atende `Range`), Abrir inline e Baixar como `Video OficialData - anuncio Reels - DD-MM-AAAA.mp4`.
  `storage/` é volume nomeado: o arquivo entra por `docker exec -i -u www-data … cat > .tmp && mv`.
  3 testes novos (22 no arquivo); revisão headless 1440/390 px, claro e escuro.

- [x] 01/11/2026 — **Proposta da API** também em **Materiais atuais**: edição geral sem
  destinatário, escolhida pelo padrão `propostas-api/Proposta-API-comercial-AAAA-MM-DD.pdf`.
  Propostas personalizadas ficam na lista por cliente e nunca substituem esse material;
  edições gerais anteriores ficam em versões anteriores. Download com nome genérico legível.
  Geração pelo mesmo comando `api:proposta-pdf`, sem `--para`. [Proposta e validação](api/README.md#proposta-geral-da-api--01112026).
- [x] Aba **PDFs comerciais** na Comunicação (`/app/marketing/materiais`, admin e marketing pelo
  `EnsureMarketing`) e atalho no Acesso rápido da Central. Lista os PDFs de `storage/app/` em
  `propostas-api`, `portfolio-comercial` e `catalogo` (mais novo primeiro), com Abrir (inline) e
  Baixar fora do SPA. Excluir só para admin, com confirmação na própria linha.
- [x] **Gerar proposta da API** pela tela (até 28/11/2026). Desde então o cartão é **Gerar de novo**,
  com quatro botões: Proposta comercial, Proposta: Brasil Salomão (`comercial:proposta-pdf
  [--brasil-salomao]`) e Guia das APIs com e sem preço (`api:guia-pdf [--sem-precos]`); mesmo nome de arquivo
  do comando, grava por `.tmp` + troca (`POST /app/marketing/materiais/gerar`). A proposta comercial é o
  PDF canônico de venda; portfólio, propostas por cliente e guia de cartório
  descem para "Versões anteriores". Não libera API nem envia nada.
- [x] Caminho vindo do navegador resolvido por `realpath` dentro da pasta (`MateriaisComerciais::resolver`):
  `../`, caminho absoluto, outra pasta e não-PDF dão 404. Raiz configurável (`marketing.materiais.raiz`)
  para o teste nunca tocar o storage real. Portfólio e catálogo seguem gerados pelo terminal.
- [x] 17 testes (`tests/Feature/Marketing/MateriaisComerciaisTest.php`); revisão em Chrome headless
  1440/390 px, claro e escuro, sem overflow nem erro de JS.

- [x] **Só o necessário (mesmo dia):** a tela mostra a VERSÃO ATUAL de cada material com nome legível
  (`MateriaisComerciais::MATERIAIS`: catálogo com e sem preço, portfólio geral e Brasil Salomão, com e
  sem fontes privadas), as propostas da API por cliente e o resto recolhido em "Versões anteriores".
  Versão atual = PDF mais novo que casa o padrão; gerar de novo troca sozinho. O arquivo baixado sai com
  nome legível (`Catalogo de Consultas OficialData - 27-10-2026.pdf`, `Proposta API OficialData - Cliente.pdf`).
  61 arquivos velhos (catálogos de 14/09 a 19/10, portfólios e revisões de 15 e 21/10, propostas do
  Jonatas e do José Vitor, HTMLs) foram MOVIDOS para `storage/app/arquivo-materiais-20261027/`, fora da tela.

Log: 27/10/2026 — PDFs comerciais na Comunicação, com geração da proposta da API e atalho na Central.
Log: 27/10/2026 — Tela reduzida às versões atuais, nomes legíveis no download e arquivos velhos arquivados.
Log: 18/11/2026 — Vídeo de anúncio em Materiais comerciais (mp4 só na pasta de vídeos, prévia e download legível).
Log: 01/11/2026 — Proposta geral da API incluída entre os materiais atuais, com escolha da última
versão e teste contra substituição por proposta personalizada; 28 testes e revisão nos dois temas.

## Retorno pelo SPA e remoção dos textos — 19/10/2026

- [x] Removidos os quatro blocos introdutórios (sobretítulo, título e descrição) de WhatsApp, Clientes novos, Funil e Novidades a pedido do responsável. Abas e ação CSV ficam na faixa compartilhada; nome da seção preservado em `aria-label`. Observer do inbox acompanha a faixa existente, sem observar cabeçalho removido.
- [x] Fila e ficha direta declaram `initMarketingFila` no próprio conteúdo, permitindo religar seleção/envio quando o histórico restaura um snapshot sem scripts. Seleção por recorte da fila preservada apenas na memória da aba (limite24); Voltar/Avançar não perde os contatos marcados e Limpar funciona após o retorno. Atualização de painel móvel preserva metadados existentes do histórico.
- [x] Cleanup invalida prévias/envios da view desmontada e cancela avanço automático pendente; resposta antiga não altera uma nova tela. Handler de histórico da fila fica restrito a `/app/marketing`.
- [x] Inicialização por `spa:navegou` com guarda por elemento elimina a janela em que a fila já aparecia, mas ainda não tinha listeners; replays do script não duplicam handlers. KPIs usam a cor de texto do tema, inclusive no retorno ao Funil escuro.
- [x] Validação final:49 testes/313 asserções de marketing/novidades aprovados. Runner ampliado em320/390/1440px claro/escuro:24 telas, ausência dos textos, contraste, sem reload/erro JS, seleção/Limpar após Back/Forward, filtros, busca, rascunho e alternância de tema. Transporte SSE simulado no navegador para contar uma conexão ativa no inbox e zero após sair; demais rotas/controllers/PostgreSQL reais e isolados. Evidências em `assets-privados/comunicacao-spa-revisao-final-20261019/resultado.json`. Sem envio ou publicação reais; revisão em navegador headless.

Log: 19/10/2026 — Controles da fila reinicializados nos snapshots, seleção preservada no histórico e cabeçalhos introdutórios retirados das quatro abas.

## Estrutura compartilhada de Comunicação — 19/10/2026

- [x] WhatsApp, Clientes novos, Funil e Novidades usam `x-comunicacao.pagina` para ações, abas e conteúdo; os títulos e descrições introdutórios foram removidos na revisão posterior. Estilo em `public/css/comunicacao.css`, com tokens claro/escuro, Inter, campos de 16px e controles de 44px. A ficha individual reutiliza a mesma navegação. Destinos e permissões continuam derivados de `AdminNav` pelo ator.
- [x] `comunicacao.js` guarda nesta aba do navegador o último endereço de cada seção (filtros, janela e conversa), inicializa por nó e remove observers/listeners ao sair. Filtros GET de Clientes novos usam `navigateTo`; CSV continua download. O roteador permite a troca SPA entre esses caminhos, incluindo `/app/admin/novidades`, sem alterar as fronteiras do restante do produto.
- [x] WhatsApp reinicializa no retorno e nos snapshots, sem duplicar SSE; rascunho continua apenas na memória da aba por ator/conversa. Contexto de busca/conversa acompanha a URL, respostas antigas de lista/conversa são descartadas após desmontagem. Sidebar reconhece os caminhos de Comunicação e abas não recebem o destaque genérico de links.
- [x] Build aprovado;121 regressões de marketing/novidades,22 do inbox e um caso novo de estrutura SPA aprovados, além das quatro combinações do runner do núcleo SPA. Jornada integrada `tests/Browser/Admin/comunicacao.mjs`:24 telas (quatro abas ×320/390/1440px ×claro/escuro), sem reload entre seções, overflow, exceções JS ou falhas de contraste; filtros, janela90dias, Voltar, rascunho do WhatsApp e alternância de tema conferidos. Evidências em `assets-privados/comunicacao-20261019/resultado.json`. Tudo em ambiente HTTP/PostgreSQL isolado, sem mensagem real ou publicação em produção.
- [x] Suíte ampliada da sidebar:41 passam e quatro divergências anteriores do menu do produto persistem também sem o novo atributo de Comunicação (compilação Blade em memória, sem regravar a aplicação): destinos de monitoramento/grupos, seletor `visao-chip` e item `/app/mensagens`. Contraprova em `assets-privados/comunicacao-20261019/sidebar-contraprova.log`; teste temporário removido. A suíte de18 cenários de chapéu/permissões/estrutura compartilhada passa integralmente.

Log: 19/10/2026 — Cabeçalho e navegação canônicos nas quatro telas de Comunicação; filtros e retorno ao inbox integrados ao SPA existente, sem nova rota ou alteração de permissões.

## Ficha individual e perfil completo — 19/10/2026

- [x] `/app/marketing/ficha/{id}` carrega o CSS de marketing e usa cabeçalho com identidade, empresa e resumo de cadastro/último contato/quantidade de registros. Contato, conversa, qualificação, atualização e histórico ficam em duas colunas no desktop e uma no celular, com tokens dos dois temas, campos de16px e foco visível.
- [x] Administrador recebe “Perfil completo” para `/app/admin/usuarios/{id}`, usando o ator real; marketing comum preserva a projeção fechada e não recebe link administrativo. Rotas e gates existentes preservados.
- [x] Envio rápido individual passa a inicializar também na ficha direta, com limpeza de listeners ao navegar pelo SPA e sem tentar avançar uma fila ausente. Revisão do envio com resposta simulada no navegador, sem envio externo.
- [x] 48 testes/248 asserções de marketing e Pint aprovados em PostgreSQL exclusivo. Chromium em320/390/1440px claro/escuro: contraste, overflow, navegação ao perfil e retorno à fila; registro de contato persistido com usuário sintético, alternância de tema e envio rápido simulado. Evidências em `assets-privados/marketing-ficha-20261019/`; navegador headless, sem aparelho físico.

Log: 19/10/2026 — Ficha individual redesenhada, acesso administrativo ao perfil completo e inicialização do envio rápido corrigidos; dados do cliente e regras comerciais preservados.

## Refino da tela e da fila de contatos — 18/10/2026

- [x] Fila sem limite de altura nem rolagem interna: os 20 contatos da página acompanham a
  rolagem do documento, com paginação ao final. Removida a restrição que deixava apenas dois
  cartões aparentes sob os filtros. Evidências em `assets-privados/marketing-altura-20261018/`.
- [x] Ajuste solicitado na seleção: linha azul removida tanto do Blade quanto da troca via JS;
  contatos com cantos arredondados e respiro, pessoa atual destacada por superfície neutra e
  contorno discreto. Foco de teclado preservado. Capturas em `assets-privados/marketing-selecao-20261018/`.
- [x] Indicadores com atalhos e ícones no desktop; três cartões compactos no celular. Fila com
  total dinâmico, faixa da página, busca identificada, situação e filtros adicionais. Nomes e
  empresas quebram linha; iniciais, situação, cadastro e retorno têm hierarquia própria.
- [x] Paginação dentro da fila; selecionar uma pessoa mantém a página e os filtros. Ficha com
  identidade, mensagem, canais e seções de registro/cadastro/histórico. Envio individual continua
  identificado pelo nome; envio em lote mantém seleção e prévia separadas, com confirmação
  desabilitada durante o carregamento. Fronteira de dados e permissões preservadas.
- [x] Cores semânticas de retorno, histórico e avisos adaptadas ao tema; campos de 16px,
  apoio de 14px, foco visível e controles com área de toque de pelo menos 44px.
- [x] Build, regressões e E2E integrado com PostgreSQL isolado. Evidências desta revisão em
  `assets-privados/marketing-refino-20261018/`; fila de 39 **pessoas sintéticas**, sem envio a clientes.

Reprodução: iniciar `tests/Browser/Admin/environment.sh start`; executar no container isolado
`php tests/Support/Admin/marketing.php` para ampliar a fila para 39; copiar `credentials.json` e
`fixture-manifest.json` gerados pelo ambiente para o diretório de evidências acima. Rodar
`tests/Browser/Admin/marketing.mjs` e depois `tests/Browser/Admin/marketing-refino.mjs` com
`ADMIN_E2E_URL=http://<IP privado do container>:8918` e `ADMIN_E2E_OUTPUT` apontando para esse diretório.
Executar os navegadores em sequência; credenciais e cookies são privados. As asserções de
gravação, CSV, paginação e prévia usam os controllers e serviços reais; apenas a integração externa
é simulada. Depois, parar os containers pelo mesmo script (`stop`).

Log 18/10/2026 — Refino da fila e ficha, paginação preservada ao selecionar, contraste nos dois
temas e revisão de capturas após os ajustes; métricas e artefatos no relatório privado desta revisão.

## Revisão da fila — 18/10/2026

- [x] Prioridades de retorno visíveis como filtros, lista com empresa/retorno e destaque da pessoa
  selecionada; ficha preserva envio individual, opt-in, registro de contato e histórico.
- [x] Troca rápida aborta a busca anterior e rejeita resposta atrasada; retorno móvel atualiza a
  URL e restaura foco. Busca/filtros/página permanecem nos formulários de contato. Controle de
  WhatsApp respeita a revogação do ator também dentro da ficha.
- [x] Estilos em `public/css/marketing-console.css`, tokens claro/escuro, texto mínimo14px,
  campos16px e controles44px. Cabeçalho do console oculta saldo/recarga e aviso de cadastro pessoal.
- [x] Aceite do redesign administrativo concluído: runner integrado
  `tests/Browser/Admin/marketing.mjs`, PostgreSQL exclusivo, seis larguras × dois temas,
  registro real de contato com reload e CSV pela projeção fechada. Resultados em
  `assets-privados/admin-redesign-validacao/20261018/marketing.json`.

Log 18/10/2026 — Revisão visual e de navegação da fila, preservando projeção e endpoints existentes;
12 combinações aprovadas e capturas inspecionadas; [aceite do admin](../produtos/admin/README.md).

Terceiro perfil de acesso, criado em 2026-09-03. Até então o sistema era binário: `users.is_admin`
ou cliente. Quem cuida de marketing não cabia em nenhum dos dois — precisa ver quem se cadastrou
para conversar, e não pode chegar perto de saldo, crédito, impersonação ou do que o cliente
consultou.

## O eixo do perfil

`users.perfil` (`cliente` | `marketing`) é o eixo do FUNCIONÁRIO. `users.is_admin` continua sendo
o eixo do OPERADOR e vence sempre:

| is_admin | perfil | Enxerga |
|---|---|---|
| `false` | `cliente` | só a própria conta |
| `false` | `marketing` | `/app/marketing` + a própria conta |
| `true`  | qualquer | `/app/admin/*` e `/app/marketing` (herda) |

Dois booleanos independentes admitiriam "admin e marketing ao mesmo tempo", estado que ninguém sabe
resolver na tela. Por isso `AdminAcaoService::definirMarketing()` **recusa** promover quem é admin:
tire o admin primeiro, conscientemente.

Quem trabalha aqui continua tendo a própria conta de cliente, com saldo e consultas. Virar
marketing não muda nada disso — só acrescenta o painel e manda o login para ele
(`AccountContext::ROTA_MARKETING`).

## Onde o gate mora

- `App\Http\Middleware\EnsureMarketing` — aplicado por FQCN nas rotas `app.marketing.*` (mesma razão
  do `EnsureAdmin`: `bootstrap/app.php` não monta alias para gate de painel). Lê o `actor` do
  `AccountContext` quando ele existe, para impersonação decidir pela permissão de quem dirige.
- `EnforceAccountAccess` deixa `app.marketing.*` passar como já deixava `app.admin.*`: o painel tem
  autorização própria pelo ator real. Sem isso, o `isReadOnly()` do papel na conta comum do
  funcionário engoliria o registro de contato.
- `PaletteRegistry` ganhou o gate `marketing` (Ctrl+K e, por tabela, o rótulo da trilha da topbar).

## A fronteira de dados

🔴 `App\Services\Marketing\MarketingClientesService::COLUNAS` é a fronteira, e ela é uma **projeção
fechada** — não um `select *` com a Blade escondendo coluna. View que só esconde continua carregando
o dado, e a próxima tela copiada dessa esquece de esconder.

Entra: nome, e-mail, telefone, empresa, cargo, o que respondeu no cadastro (persona, objetivo,
volume, faturamento declarado, desafios), opt-in de marketing, verificação de e-mail, data de
cadastro e situação do trial.

**Não** entra: saldo, consumo, consultas feitas, CPF, CNPJ, plano, faturas, `is_admin`,
`bloqueado_em`. Não existe impersonação nem qualquer escrita sobre a conta do cliente.

A lista também exclui funcionários (admin e marketing) e contas anonimizadas: pedido de exclusão
atendido não volta como lead. Um `GET` na ficha de quem está fora responde 404, não 403 — não se
confirma nem que aquele id existe.

## Conversar é dentro do sistema

🔴 **Deixou de ser verdade que "o painel não envia mensagem"** (Task 7, 2026-09-22 — ver
`docs/plataforma/whatsapp.md`, seção "Abordagem a partir do marketing"). O botão da ficha
(`Abrir WhatsApp`) leva a `/app/whatsapp?lead={id}`: a mensagem sai pela nossa própria instância
Evolution e fica registrada com bolha, confirmação de entrega (ack) e histórico, exatamente como
qualquer outra conversa do inbox. `wa.me` **saiu** — não existe mais caminho paralelo pelo aparelho
pessoal de quem clicou. `TelefoneBr::linkWhatsapp()` continua existindo (é utilitário genérico, sem
chamador hoje), mas `MensagensMarketing::paraCliente()` não chama mais e o array de modelos não traz
a chave `whatsapp` — só `texto` (pro painel) e `mailto`.

O que o sistema guarda é o desfecho, em `contatos_marketing`: canal, resultado, anotação, quando e
quem. Isso não mudou — o que mudou é que a **primeira linha nasce sozinha**: assim que a conversa é
criada (pelo botão do marketing, ou por um lead que escreve primeiro), `WhatsappController::iniciarComLead`
grava um `ContatoMarketing` (`canal=whatsapp`, `resultado=pendente`) automaticamente, sem exigir que
alguém preencha o formulário à mão. `resultado = pendente` continua sendo o contato ABERTO: já se
falou, ainda não se sabe o desfecho — quem fecha esse desfecho é o registro manual de
"Atualizar a situação", agora feito de dentro da própria thread.

A **fronteira de dados não mudou**: `MarketingClientesService::COLUNAS` continua sendo a projeção
fechada (nome, e-mail, telefone, empresa, cargo, o que respondeu no cadastro — nunca saldo, consumo,
CPF/CNPJ) e o painel do lead dentro do inbox de WhatsApp (`<x-marketing.painel-lead origem="whatsapp">`)
a respeita: lê da mesma projeção, nunca de `User::find()` direto, e tem gate próprio
(`podeAcessarMarketing()`) mais estreito que o da rota do inbox.

Sem o registro em `contatos_marketing`, a lista de clientes novos não teria como parar de oferecer
quem já foi abordado ontem — dois cadastros por dia viram dois contatos duplicados por semana.

Só o autor apaga o próprio registro (o admin apaga qualquer um): registro de conversa é memória
compartilhada da equipe.

Quando existir disparo automático, ele entra como uma segunda aba do painel
(`autenticado/marketing/partials/nav.blade.php` já é de dois níveis por isso) — a tela de clientes
não vira raiz de tudo.

## O chapéu da navegação

Acrescentado em 2026-09-03. O chapéu decide o que a **sidebar monta**, e sai da **rota** — não é
preferência e não tem seletor:

| Onde a pessoa está | Sidebar | Faixa de visão |
|---|---|---|
| qualquer tela do produto | menu do produto, como sempre | aparece |
| `/app/marketing*` ou `/app/whatsapp*` | Comunicação (`AdminNav::gruposPara`), folhas Clientes novos, Funil e WhatsApp conforme permissões | some |
| `/app/admin*` | sete grupos do console (`App\Support\AdminNav`), com o badge da fila | some |

🔴 Não existe controle para trocar de chapéu, e isso é a decisão, não uma etapa que faltou. Um
seletor seria um segundo estado dizendo a mesma coisa que a URL, e os dois divergem no primeiro
deep link: abrir `/app/admin` com o chapéu Cliente gravado dá o menu errado sobre a tela certa.
Sem seletor não há o que lembrar, sincronizar ou gravar. A entrada continua sendo os links
**Marketing** e **Admin** no menu do usuário, no rodapé da sidebar.

**Chapéu não é visão.** As visões (`User::VISOES` — advogado, contador, imobiliária) são verticais
do produto: mesmo trabalho, público diferente, e continuam sendo escolha da pessoa. Chapéu é o
PAPEL, e quem escolhe é o endereço. Por isso a faixa de visão some no console e no painel de
marketing: lá não há menu de produto para ela reorganizar.

`User::chapeuParaCaminho()` é **empacotamento de menu, nunca permissão** — mas checa `is_admin` /
`podeAcessarMarketing()` mesmo assim: sem isso, um caminho começado em `/app/admin` faria a sidebar
montar o console para qualquer um que chegasse lá. Quem barra a ROTA segue sendo `EnsureAdmin` /
`EnsureMarketing` / `EnforceAccountAccess`.

### Navegar dentro do console

Dois níveis, um em cada lugar:

- **Sidebar = o grupo** (sete no admin). `admin/partials/nav.blade.php` **não renderiza mais o 1º nível**:
  duas faixas com os mesmos seis destinos, na mesma tela, seriam dois controles para o mesmo estado.
- **Faixa da página = as telas do grupo ativo** (`Pendências · Certidões por e-mail · …`). Fica onde
  estava, porque a sidebar não desce até lá.

A **trilha da topbar** ganhou o caso do console (`Breadcrumb::trilhaDoConsole`): `Home › Admin ›
<tela>`. 🔴 Pelo catálogo do Ctrl+K o crumb do meio saía "Visão Geral" em toda tela do console — o
prefixo mais longo que casa `/app/admin/pendencias` é `/app/admin`, cujo rótulo é o nome da tela
inicial —, e "Home › Admin › Visão Geral › Pendências" dizia que Pendências fica dentro da Visão
Geral. Três níveis e não quatro: o grupo já está dito na sidebar, no item ativo.

O mesmo caso existe em `public/js/topbar.js`, porque o SPA recalcula a trilha depois do swap. Os
rótulos chegam lá por `window.topbarConsole` (`AdminNav::telasParaTrilha()`, só para admin) em vez
de uma segunda cópia da árvore no JS.

### Rótulos que a trilha nomeia

Dois defeitos que só apareceram quando estas telas ganharam trilha própria:

- **A tela que É a rota inicial de alguém** caía no atalho `Home › <tela>` com o rótulo CRU do
  catálogo — o perfil de marketing via `Home › Marketing — Clientes novos`. `rotuloDoDestino()`
  agora tira o prefixo do grupo, como o crumb da tela já fazia.
- **A ficha vive em `/app/marketing/ficha/{id}`**, não `/clientes/{id}`: o segmento vira crumb, e
  "Clientes" ali colidia com o módulo Clientes do produto — outra tela, outro assunto.
  `Breadcrumb::ROTULOS` nomeia o segmento como "Ficha do cliente".

Os dois casos existem em dobro, no PHP e em `public/js/topbar.js`: o SPA recalcula a trilha depois
do swap, e regra só no servidor volta ao errado no primeiro clique.

### Sair do console (e do marketing)

O último item das duas sidebars é **← Voltar ao painel**, separado por uma borda: é ação de SAIR
dali, não mais um destino da lista. Sem ele, a única volta ao produto era a logo — que não se
anuncia como botão de voltar — ou o menu do usuário no rodapé, e quem entrava no console ficava
sem porta de saída visível.

🔴 O destino é `AccountContext::rotaInicialDoProduto()`, **não** `rotaInicial()`: para quem tem
perfil de marketing a rota inicial É `/app/marketing`, e o botão devolveria a pessoa exatamente
para onde ela está. `rotaInicial()` continua sendo o do login e o da logo.

### Cruzar a fronteira recarrega a página

🔴 A sidebar mora **fora do `#app`** e sobrevive ao swap do SPA, exatamente como a topbar. Sem
tratamento, clicar em "Voltar ao painel" trocava só o conteúdo: dashboard na tela com o menu do
console ainda em cima.

`resources/js/spa.js` força **full load** quando o chapéu do destino difere do atual, no mesmo
ponto onde já forçava ao cruzar autenticado ↔ público. Vale para clique, Ctrl+K e `navigateTo`
programático — todos passam por aquele funil. Dentro do mesmo chapéu a navegação segue SPA.

Medido no navegador: produto → console e console → produto disparam `pagehide` (navegação nativa);
`/app/admin/usuarios` → `/app/admin/fontes` não dispara. **Mexer nesse arquivo exige
`npm run build`** — ele é servido pelo Vite.

## A fila de retorno (2026-09-04)

O registro de contato virou **fila** com `contatos_marketing.proximo_contato_em`. Antes o painel
só sabia dizer quem nunca tinha sido contatado: um lead marcado `pendente` sumia da tela no dia
seguinte e ninguém era lembrado do combinado ("me liga terça").

- O retorno mora no CONTATO, não no cliente — é o desfecho daquela conversa que marca a volta. O
  retorno vigente do lead é o do último contato, como o resultado vigente.
- O formulário oferece **atalho em dias** (amanhã, 2, 3, 7, 15, 30) e não um calendário: quem
  trabalha a fila combina "semana que vem", não uma data. Cai às **09h de São Paulo** — retorno
  marcado às 23h vence com a equipe fora e some da fila do dia seguinte.
- 🔴 **Lead encerrado não guarda retorno.** `convertido` e `descartado` (`RESULTADOS_ENCERRADOS`)
  saem da fila; um retorno pendurado ali reapareceria como trabalho a fazer para sempre.
- Duas filas novas na faixa de situações: **Retorno atrasado** e **Retorno hoje**, e uma
  ordenação nova (`proximo_retorno_em asc nulls last`).

### O dia é o de São Paulo

🔴 Laravel e Postgres rodam em UTC. "Cadastros hoje" contado em UTC começa às 21h do dia anterior
para quem lê a tela — o número da manhã já vinha com os cadastros da noite passada dentro. Toda
janela do `MarketingClientesService` nasce em `HoraBr::FUSO` e é convertida para UTC na comparação,
e a tela imprime por `HoraBr::de()`.

O mesmo vale na ESCRITA: o `datetime-local` entrega a hora do relógio de quem digitou, e sem fuso
explícito "falei às 20h" virava 20h UTC — 17h na tela do colega, três horas antes da conversa.

## Registrar sem sair da lista

🔴 **A gaveta morreu na Task 6 (2026-09-22) — virou split.** `/app/marketing` não é mais uma tabela
com formulário injetado por JS: é duas colunas, a fila estreita à esquerda (`#mkt-fila`,
`partials/fila.blade.php`) e a ficha do lead selecionado à direita (`#mkt-painel`,
`<x-marketing.painel-lead>` — a MESMA peça usada em `/app/marketing/ficha/{id}` e na coluna ao lado
da thread do WhatsApp). Clicar noutro lead da fila (`data-mkt-lead`, `public/js/marketing-fila.js`)
troca só o `#mkt-painel` via `fetch`, sem recarregar a fila nem perder a rolagem — o mesmo problema
que a gaveta resolvia, sem o formulário viajar escondido dentro da tabela.

Quem trabalha a fila abre “Atualizar a situação” dentro do painel selecionado; o formulário
`<x-marketing.registro-contato origem="marketing">` continua ao lado do lead, sem navegar para
outra ficha. Na tela principal ele nasce recolhido e abre automaticamente quando há erro de
validação. A ficha individual e o inbox continuam com o formulário visível. Ao salvar, a volta é para o split **com o mesmo lead selecionado e os mesmos
filtros** (`MarketingContatoController::voltar()`, branch `origem === 'marketing'`).

🔴 O destino da volta é remontado pela rota nomeada a partir dos filtros conhecidos
(`$request->only(['q', 'situacao', 'dias', 'ordenar', 'persona', 'page'])` + `lead`), nunca
`redirect()->to($request->input('voltar'))` — isso seria um open redirect esperando um forjador de
formulário. A mesma peça de registro tem uma terceira porta, `origem="whatsapp"`, que devolve para
a conversa (`conversa_id`) em vez do split — ver `docs/plataforma/whatsapp.md`. Há teste para as
três em `tests/Feature/Marketing/FilaSplitTest.php`.

## Modelos de mensagem

`config/marketing.php` guarda os modelos; `MensagensMarketing` preenche com o que a pessoa
respondeu no cadastro. Quem escreve a abordagem é marketing, e trocar uma frase não pode exigir
mexer em Blade.

- Placeholders: `{primeiro_nome}`, `{nome}`, `{empresa}`, `{objetivo}`, `{perfil}`.
- 🔴 **Frase sem buraco:** o modelo que usa um campo que aquele cadastro não tem é DESCARTADO, não
  renderizado com um espaço no meio. `personas` restringe o modelo a um perfil declarado.
- 🔴 **Não há mais seletor de modelo nem os DOIS links (wa.me e mailto) editáveis lado a lado** —
  isso saiu com a gaveta na Task 6. `<x-marketing.painel-lead>` usa só o **primeiro** modelo que
  serve para a persona (`$modelos[0]`, ver `MensagensMarketing::paraCliente()`): o botão "Abrir
  WhatsApp" leva a `/app/whatsapp?lead={id}&modelo={slug}` — quem escolhe/edita a frase é o painel
  de WhatsApp, onde o rascunho nasce editável na caixa de texto antes de enviar (nada gravado até
  o envio) — e "Escrever e-mail" é um `mailto:` fixo, já com assunto e corpo preenchidos.

### Primeiro contato por vertical — 09/11/2026

🔴 **Os modelos de boas-vindas são por VERTICAL, e a ORDEM do array é o fallback.** Como a tela usa
só `$modelos[0]`, basta pôr o específico antes do genérico: `paraCliente()` filtra por `personas`,
descarta o que tem placeholder vazio e entrega o primeiro que serve. Nenhum `if` novo no código.

| ordem | slug | `personas` |
|---|---|---|
| 1 | `boas-vindas-advogado` | `advogado` |
| 2 | `boas-vindas-imobiliaria` | `imobiliaria` |
| 3 | `boas-vindas-contador` | `contador` |
| 4 | `boas-vindas` | (todas) — **último fallback**, só `{primeiro_nome}` e `{agente}` |

`empresa`, `outro` e cadastro cru caem no 4. Travado por `Marketing/PainelMarketingTest` ("o modelo
que a tela abre é o da vertical declarada" + o guarda da frase sem buraco).

🔴 **Nenhum primeiro contato pergunta só por "consulta".** Os seis modelos antigos perguntavam
apenas isso ("como é sua rotina de consultas", "qual consulta você mais faz", "o que você precisava
consultar"), e a maior parte do que se vende não é consulta: é processo, prazo, vigilância,
matrícula, levantamento de bens, SPED e API. Cada abordagem agora tem **duas** perguntas: o que a
pessoa precisa resolver, e **qual fonte/tribunal/cartório falta** — a mesma segunda pergunta do
e-mail de boas-vindas (`docs/plataforma/emails/disparos.md`), e a entrada mais barata para
descobrir cobertura faltando.

⚠️ **5 dos 9 modelos são inalcançáveis pela UI.** Só `$modelos[0]` é usado (painel e o
`&modelo={slug}` que ele monta), então `objetivo`, `demonstracao`, `sem-resposta`,
`sem-primeira-consulta` e `escritorio` existem no config e nunca aparecem para a operação. O
seletor saiu na Task 6 e não voltou. Decisão pendente: devolver um seletor no rascunho do WhatsApp
ou assumir que esses cinco são rascunho de copy, não modelo vivo.

⚠️ `config/` é cacheado: depois de mexer numa frase, `config:cache` em app/workers/scheduler +
`queue:restart` — senão o texto velho continua saindo, e o disparo em lote resolve o texto no
`DisparoBoasVindasService`, que roda no worker.

## Mobile e idioma visual (2026-09-24)

**As três telas falam o canon do design system**, e não variantes locais. O que estava fora e foi
corrigido: 7 badges com `uppercase` + `px-1.5 font-bold` (o DS proíbe caixa alta em badge — é o que
fazia 14px parecer 10px) → `px-2 py-0.5 text-sm font-semibold`, texto capitalizado como frase;
3 títulos de card `text-sm font-bold text-gray-500` → `text-base font-semibold text-gray-900`;
2 `<thead>` do funil → `bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-600`; `<h1>` da ficha
em tamanho de página.

**Duas peças passaram a ser únicas**, porque estavam copiadas e divergiriam na primeira edição:

- `partials/fila-kpis.blade.php` — a faixa de números, IGUAL nas duas abas. Eram 3 na lista e 4 no
  funil, com conjuntos diferentes sob o mesmo visual: a faixa trocava de sentido embaixo de quem
  navegava. Agora é só fila de trabalho; número de período vive dentro do funil, onde há janela que
  lhe dê sentido.
- `partials/avisos.blade.php` — `status`/`aviso`/`erro`. Estavam na lista e na ficha, e **faltavam
  no funil**, que por isso engolia calado o flash de lead trocado.

**A lista é um painel por vez no mobile** (`max-lg:hidden` em `#mkt-fila`/`#mkt-painel`), pelo mesmo
motivo e com o mesmo mecanismo do inbox — ver [`whatsapp.md`](whatsapp.md#mobile--um-painel-por-vez-2026-09-24).
Quem decide o painel inicial é o servidor (`leadExplicito`): `?lead=` é escolha de quem clicou; sem
ele, abrir a ficha do primeiro da lista esconderia a fila que se veio consultar. O `popstate` que
isso exigiu conserta de lado um defeito do DESKTOP: voltar no navegador mudava a URL e a tela ficava
no lead anterior.

`<details>` dos filtros avançados **não nasce com `open`**: é ESTADO, não responde a media query, e
no mobile abrir sozinho empurrava a lista para fora da tela. Quem abre é `marketing-fila.js`, só em
`lg+`; um ponto no rótulo avisa que há filtro valendo.

**Nome de pessoa sai capitalizado** em toda a superfície via `TextoOficial::nomePessoa()` — método
irmão do `nomeProprio()`, que por design só age em texto GRITADO e por isso deixava `isaac` passar
intacto. O novo normaliza qualquer caixa mas NÃO aplica sigla nem UF: aquilo serve razão social e
endereço, e em nome de gente alguém chamado Sá viraria sigla. Roda na leitura, não regrava cadastro.

## Boas-vindas automática no cadastro, na voz da Clara (2026-11-18)

Decisão do Felipe: a boas-vindas **sai sozinha logo depois do cadastro** e o **mutirão em lote saiu**
(rotas `app.marketing.disparo*`, `MarketingDisparoController`, `DisparoBoasVindasService`, barra,
caixas de seleção e modal). `AuthController::agendarBoasVindasWhatsapp` despacha o
`EnviarBoasVindasLeadJob` depois do commit, com o texto de `MensagensMarketing::padrao()` pela
vertical; convite para conta existente não dispara, e falha aqui não desfaz o cadastro. Os freios do
job continuam (janela 08–20h SP, teto diário, descarte de quem já foi abordado ou já escreveu):
cadastro às 23h recebe às 8h. Os quatro modelos `boas-vindas*` de `config/marketing.php` falam como a
**Clara** ("Sou a Clara, assistente de IA do OficialData"), sem travessão e sem `{agente}`, e fecham
com "sua resposta será analisada pela nossa equipe e uma pessoa vai continuar a conversa com você",
porque quem responde é gente. `marketing.boas_vindas.ator_id` (padrão 1) é o autor registrado no
inbox. O envio individual pela ficha continua. Sem retroativo para quem se cadastrou antes.
Pendência: o JS do mutirão em `public/js/marketing-fila.js` ficou morto (inerte, à prova de elemento
ausente). Testes: `tests/Feature/Marketing/BoasVindasAutomaticaTest.php`.

🔴 **Uma boas-vindas por TELEFONE, não por conta (17/12/2026).** O descarte do job olhava só o
`user_id`; quem abria outra conta com o mesmo número recebia a mensagem de novo (contas 708, 712 e
740, três vezes; contas 659 e 681, duas). Agora usa `IniciarConversaService::conversaJaExiste()`, a
mesma guarda do envio manual, que casa por cadastro ou pelo telefone canônico. A conversa segue
vinculada à conta que já estava nela, e a conta nova fica sem registro de abordagem. Testes:
`tests/Feature/Marketing/DisparoBoasVindasJobTest.php`.

## Boas-vindas sem o vai-e-vem, e em lote (2026-09-24) — mutirão removido em 18/11/2026

Trabalhar a fila era ir à aba do WhatsApp, mandar a mesma mensagem, voltar — lead a lead. Medida da
base no dia: **51 leads, 47 nunca contatados, ~1,4 cadastro/dia**. Ou seja, um mutirão represado de
uma vez e um regime normal de um ou dois por dia. Por isso o que foi construído são duas coisas
pequenas, e **não** campanha agendada, warm-up progressivo nem relatório — com 1,4 mensagem por dia
aquilo é peso morto.

**1. Enviar da própria ficha.** `<x-marketing.painel-lead>` ganha um bloco com o texto do modelo já
preenchido e editável; envia por `fetch` para o `POST /app/whatsapp/lead/{id}/iniciar` (que agora
responde **JSON** quando `wantsJson()`), e a fila **avança para o próximo lead sozinha**. O botão
"Abrir WhatsApp" continua ali para quem quer conversar de verdade. O bloco só aparece para quem
ainda **não** foi abordado (`ultimo_contato_em` vazio): depois disso a operação certa é a thread.

**2. Mutirão.** Caixa de seleção por lead (irmã do link, nunca dentro dele), "marcar todos desta
fila", e uma confirmação que lista **quem recebe, o texto exato de cada um e quem fica de fora com
o motivo** (sem telefone · telefone fora de forma brasileira · já abordado · já tem conversa
aberta). Rotas: `POST /app/marketing/disparo/previa` (só calcula — não envia, não agenda, não chama
a origem) e `POST /app/marketing/disparo`.

🔴 **A seleção vive num `Set` no JS, fora do DOM.** `#mkt-fila` é reinjetado inteiro a cada troca de
lead; ler as caixas marcadas na hora de disparar perderia tudo que foi marcado antes do último
clique. O modal de confirmação mora **fora** de `#mkt-fila` pela mesma razão.

**Sem tabela nova.** Quem recebeu sai de "Nunca contatados" sozinho, porque o
`IniciarConversaService` grava o `ContatoMarketing`. Falha isolada (número sem WhatsApp) não derruba
o lote e **não** inventa registro: o lead continua na fila, que é a verdade.

### Os quatro freios contra ban

🔴 O número roda em **Baileys** e é o número real do negócio. Valores em `config/marketing.php` →
`disparo`; a explicação de cada um está no docblock de lá.

| freio | onde é aplicado | por que ali |
|---|---|---|
| jitter 20-60s | `DisparoBoasVindasService`, no `delay()` | cadência exata é assinatura de robô tanto quanto rajada |
| um envio por vez | `EnviarBoasVindasLeadJob::middleware()` | 🔴 são 3 workers: `delay()` agenda, **não serializa** |
| janela 08h-20h (SP) | `EnviarBoasVindasLeadJob` | madrugada é padrão de robô e acorda o cliente |
| teto de 50/dia | `EnviarBoasVindasLeadJob` | o gatilho é a rajada num dia, não o total do mês |

🔴 **Os três últimos moram no JOB, não em quem despacha** — freio aplicado pelo chamador é freio que
3 chamadores furam ao mesmo tempo, a mesma lição que o `EnviarPeloTelegramJob` já registra.
**Recusa no portão adia** (janela/teto: nada saiu, dá para voltar); **recusa da origem não** (pode
ter entregue, e retentar duplica).

🔴 **O texto é resolvido na REQUISIÇÃO e viaja pronto dentro do job.**
`MensagensMarketing::agente()` lê o ator do contexto para assinar a mensagem, e no worker não existe
ator: resolver o modelo lá assinaria o lote inteiro como "a equipe". Por isso o job recebe
`string $texto`, nunca um slug de modelo.

🔴 **Adiar não pode gastar tentativa (bug de 2026-09-28).** Lote disparado às 05:51 de SP não
enviou nada: `$espera->diffInSeconds(now())` é **assinado** no Carbon 3, o `release()` saía com
`-7740`, o job voltava na hora e morria em `MaxAttemptsExceeded` em segundos. O cálculo agora é
`now()->diffInSeconds($espera)` com piso de 60s, e o job não tem `$tries` — que conta TODO
`release()`, inclusive o do lock — e sim `retryUntil()` (3 dias) + `$maxExceptions = 3`.

⚠️ **Job novo exige `queue:restart` nos 3 workers** — sem isso o worker não conhece a classe.

🔴 **Os dois botões não podem ter o mesmo rótulo (bug de 2026-10-13).** O da ficha e o da barra do
mutirão diziam "Enviar boas-vindas", no mesmo verde. Juliana (624) e Jaqueline (625) marcadas,
clique no botão da **ficha** aberta, e só a 624 recebeu: o log tem um único
`POST /app/whatsapp/lead/624/iniciar` e nenhum `/app/marketing/disparo`. Agora o da ficha diz
**"Enviar só para {primeiro nome}"** e o da barra **"Enviar boas-vindas para as N pessoas"** (o JS
atualiza a cada marcação). O avanço automático pós-envio segue a ORDEM da fila, não a seleção.

Testes: `DisparoBoasVindasJobTest` (freios), `DisparoBoasVindasServiceTest` (lista e jitter),
`DisparoRotasTest` (prévia, disparo, envio da ficha), `DisparoTelaTest` (as portas na tela).

## A aba Funil

`/app/marketing/funil` — a lista responde "com quem falo agora", o funil responde "o que a conversa
virou". Janela própria (`?dias=`), separada da janela da lista: trocar uma não pode mexer na outra.

🔴 **A tabela "Quem registrou contato" tem DUAS ERAS de atribuição.** Até 22/09/2026 o
`MarketingContatoController::store()` gravava `autor_id` com o DONO da conta, porque o
`ResolveAccountContext` troca o `$request->user()` fora das rotas pessoais — o colaborador que
digitava não ficava registrado. Desde 23/09 grava o ator. As linhas antigas **não foram
reescritas**: não há registro de quem digitou, e qualquer backfill seria chute carimbado como fato.
O rodapé da tabela avisa. Consequência prática: não usar essa tabela para medir produtividade por
operador em série histórica — o corte começa em 23/09/2026.

- Etapas **acumuladas** (cadastraram › contatados › responderam › agendaram › viraram clientes), com
  a proporção sempre contra o total de cadastros. A etapa olha se o desfecho já aconteceu alguma
  vez, não o último resultado: um lead que agendou e voltou para "aguardando" continua tendo
  agendado.
- Cobertura, taxa de resposta, conversão e a média de horas até o 1º contato.
- Cadastros × contatos por dia (barras em CSS puro), quebra por perfil declarado e por origem
  (`users.trial_source`), e o que cada pessoa da equipe registrou na janela.
- 🔴 Os agregados **não passam pela projeção da lista**, então os três predicados de privacidade
  (`is_admin = false`, `perfil = cliente`, `anonimizado_em is null`) vivem em
  `somenteClientes()` — repeti-los à mão é como um funil acaba contando o e-mail da própria equipe
  como lead.

## Exportar

`/app/marketing/exportar.csv` leva os MESMOS filtros da tela e sai da MESMA projeção: o que não
pode ser lido no painel não sai no arquivo (teste cobre saldo e CPF). `;` e BOM porque o destino é
o Excel em português. Fora do SPA de propósito — a resposta é um arquivo, e `data-link` jogaria o
CSV dentro do `#app`.

## Operar

Definir/remover o perfil: `/app/admin/usuarios/{id}` › **Perfil marketing** (motivo obrigatório,
grava em `admin_action_logs` como `promover_marketing` / `rebaixar_marketing`).

Testes: `tests/Feature/Marketing/PainelMarketingTest.php`,
`tests/Feature/Marketing/FunilMarketingTest.php`,
`tests/Feature/Marketing/ChapeuNavegacaoTest.php`,
`tests/Feature/Marketing/PainelLeadTest.php` (a ficha, `<x-marketing.painel-lead>`) e
`tests/Feature/Marketing/FilaSplitTest.php` (o split — Task 6/7, 2026-09-22).

⚠️ O banco de teste é compartilhado entre sessões: falha em massa de "relation does not exist" é
colisão, não regressão. Para uma medição limpa, rode com um config próprio apontando outro
database.

⚠️ `@php($x = $a ?? $b)` **não compila** — o Blade devolve `<?php(` sem fechar e o erro aponta para
a linha errada, dezenas de linhas abaixo. Dentro de `@php(...)` nada de `??` nem de parêntese
abrindo a expressão; use o bloco `@php … @endphp`.


## Simplificação da tela principal (2026-10-13)

- [x] Busca e seletor único de situação substituem os nove chips; opções conservam contagens e filtros GET.
- [x] Indicadores ficam em “Resumo da fila”; detalhes do cadastro, histórico e registro de contato abrem sob demanda.
- [x] Painel principal usa uma superfície com divisórias, contatos de apoio lado a lado e menos badges. `simples=true` é passado apenas pela index; ficha individual e WhatsApp mantêm seus blocos expandidos.
- [x] Preservados envio individual com nome do destinatário, seleção em lote, prévia, filtros, CSV, paginação e retorno à fila no celular.

## Log de progresso

- 2026-10-13 — Simplificado `/app/marketing`: foco em lista e contato, resumo e detalhes recolhidos; build e 22 testes (64 asserções) aprovados em banco isolado. Revisão Chromium com Blade/dados fictícios em 1440/390/320 px e temas claro/escuro: troca de lead, seleção/prévia em lote, estados sem telefone/já abordado/erro, foco e alternância de tema; nenhuma mensagem enviada.
