---
status: concluido
atualizado: 2026-11-13
owner: Felipe / Codex
tags: [api, area-logada, navegacao, especificacao]
---

# Espaço da API — especificação aprovada e implementação

## Tela canônica — 13/11/2026

- [x] Menu **API** substitui “APIs e preços” e “Documentação”. Índice compartilhado público `/docs` e logado `/documentacao`, título **API OficialData**; rotas antigas `/catalogo` e `/catalogo/{slug}` passam a redirects 301. A view de marketplace da plataforma continua usada fora do portal e não foi removida.
- [x] 43 testes/562 asserções do portal e Pint aprovados.
- [x] Capturas da viewport revisadas nos dois temas, desktop/celular; busca/filtros exercitados em 1440/390/320 px. Limites: captura de página inteira distorce o menu fixo, scrollWidth excede a viewport na prévia sem elemento visível cortado, sem sessão real. Capturas em `/tmp/api-unificada-visual/`.

Log 13/11/2026 — Catálogo, preços e referência convergem para a tela escolhida; contextos público/logado preservados.

## Referência com catálogo visual — 10/11/2026

- [x] `/documentacao` usa a organização da etapa 2 de consultas: filtros laterais de disponibilidade, busca por fonte/órgão/endpoint e grade responsiva de cards. Instruções de autenticação, ciclo e envelope ficam em “Como integrar”, recolhível. Conteúdo e preços continuam derivados das specs e do contexto da conta; `/docs` reaproveita a mesma view.
- [x] Busca ignora acentos, combina termos e informa quantidade/estado vazio; limpar restaura o catálogo. Sem JavaScript, todas as fontes e o conteúdo técnico continuam acessíveis. CSS/JS próprios com `filemtime`, sem alteração do contrato, cobrança ou gates.
- [x] 43 testes do portal/577 asserções aprovados. Chromium com Blade real, usuário sintético e assets locais: 1440/390/320 px × claro/escuro, busca, filtros, vazio, limpeza, foco, hover, alternância de tema e instruções abertas, sem overflow nem erros JS. Capturas em `assets-privados/api-documentacao-20261110/`. `/docs` conferido por HTTP 200 em produção; revisão autenticada em prévia isolada, sem conta real ou aparelho físico.

Log 10/11/2026 — Referência reorganizada como catálogo visual; leitura e controles revisados nos dois temas, preservando contratos e preços.

## Documentação dentro do painel — 18/10/2026

- [x] `/documentacao`, `/documentacao/guia` e `/documentacao/{slug}` exigem a sessão do portal e preservam menu, cabeçalho e tema. Índice/guia reaproveitam `api_docs`, contratos reaproveitam `autenticado.apis.doc` e o controller de marketplace. Índice e contratos recebem os preços do responsável pela conta. Atalhos do início, header, rodapé, sidebar e Ctrl+K abrem na mesma aba; Documentação fica ativa também no guia/contrato.
- [x] Destinos permitidos da passagem de login e allowlist do host incluem as rotas novas; visitante conserva o destino ao entrar. `/docs`, `/guia` e `/docs/{slug}` continuam públicos e sem sessão; `/v1` continua exigindo Bearer. PDF/OpenAPI seguem como arquivos externos à leitura interna. Nenhuma consulta paga, token ou mensagem criada.
- [x] 43 testes/566 asserções do portal aprovados: sessão exigida, casca interna, destinos, links/aba atual, estado ativo, slug 404 e documentação pública independente. Chromium com HTML real de testes e rede interceptada: 18 cenas em 1440/390/320 px × claro/escuro, sem overflow/erros JS; navegação entre referência, guia e contrato, foco/hover, contraste e alternância de tema. Inter nos títulos; quebra de conteúdo ajustada para 320 px. Capturas/medidas em `/tmp/api-docs-internas-visual/`; limite: navegador headless, sem conta real/aparelho físico.

Log 18/10/2026 — Documentação acessível dentro do portal autenticado, com conteúdo compartilhado e navegação própria; cache de rotas atualizado em produção.

## Retorno à API depois de senha e termos — 18/10/2026

- [x] Auditoria confirmou login comum para a plataforma e entrada explícita da API para o portal, com e sem sessão prévia. Corrigido o caso em que a troca obrigatória da senha inicial ou o aceite dos termos terminava no dashboard da plataforma.
- [x] Gates da passagem guardam o destino antes de interromper; `ResolveAccountContext` deixa o gate canônico de termos cuidar desta rota. Após concluir a pendência, `PortalApi::entradaAposPendencia()` reinicia `/entrar` com destino filtrado e novo estado, sem reutilizar segredo/estado antigo. Sessão já aberta na API também atravessa esta entrada para concluir pendências na plataforma; cookies seguem restritos por host.
- [x] Plataforma conserva o destino padrão, as permissões por ator e os gates de senha/termos; acesso à API continua sujeito à liberação existente. Sem nova rota, credencial, cobrança ou chamada paga. Validação: 93 testes/614 asserções de portal, login, segurança, senha inicial e reaceite aprovados; Pint nos oito arquivos PHP aprovado. Nove combinações de visitante/sessão plataforma/sessão API × senha/termos/ambos chegam a `/tokens`; quatro fluxos normais completam autenticação/callback; destinos externos e malformados recusados. Testes com contas sintéticas; nenhum login real de produção. Aviso não fatal de permissão no cache de resultados do Pest.

Log 18/10/2026 — Retorno ao espaço API preservado também após concluir senha inicial e termos obrigatórios; revisão dos dois fluxos concluída.

## Retorno à API depois de senha e termos — 18/10/2026

- [x] Auditoria confirmou login comum para a plataforma e entrada explícita da API para o portal, com e sem sessão prévia. Corrigido o caso em que a troca obrigatória da senha inicial ou o aceite dos termos terminava no dashboard da plataforma.
- [x] Gates da passagem guardam o destino antes de interromper; `ResolveAccountContext` deixa o gate canônico de termos cuidar desta rota. Após concluir a pendência, `PortalApi::entradaAposPendencia()` reinicia `/entrar` com destino filtrado e novo estado, sem reutilizar segredo/estado antigo. Sessão já aberta na API também atravessa esta entrada para concluir pendências na plataforma; cookies seguem restritos por host.
- [x] Plataforma conserva o destino padrão, as permissões por ator e os gates de senha/termos; acesso à API continua sujeito à liberação existente. Sem nova rota, credencial, cobrança ou chamada paga. Validação: 93 testes/614 asserções de portal, login, segurança, senha inicial e reaceite aprovados; Pint nos oito arquivos PHP aprovado. Nove combinações de visitante/sessão plataforma/sessão API × senha/termos/ambos chegam a `/tokens`; quatro fluxos normais completam autenticação/callback; destinos externos e malformados recusados. Testes com contas sintéticas; nenhum login real de produção. Aviso não fatal de permissão no cache de resultados do Pest.

Log 18/10/2026 — Retorno ao espaço API preservado também após concluir senha inicial e termos obrigatórios; revisão dos dois fluxos concluída.

## Login com identidade da API — 18/10/2026

- [x] Entrada por `/entrar` conserva a passagem existente para a plataforma. `AuthController::showLogin()` reconhece `/app/api/conectar` no destino pretendido e renderiza `auth/login-api`, inclusive no fragmento AJAX; formulário, POST `/login`, CSRF, credenciais e redirecionamento continuam compartilhados. Sem outro login no host API ou mudança na liberação comercial. Resposta de login com `no-store`.
- [x] Tela com paleta verde canônica, marca “API · Desenvolvedores”, chamada “Entre para conectar.” e botão “Entrar no espaço API”. Painel próprio com terminal, tokens/chamadas/consumo e texto “Suas integrações. Um só ponto de conexão.” substitui a mensagem de monitoramento somente nesta entrada. No celular, marca/contexto ficam no formulário e o painel ilustrado é ocultado. Login comum usa o painel azul próprio da plataforma, revisado depois nesta mesma data; formulário compartilhado preservado.
- [x] 56 testes/381 asserções do portal, destinos de login e segurança aprovados; após ajuste final dos links, três regressões de apresentação/52 asserções e Pint aprovados. Testes usam cache Blade temporário, evitando arquivos de cache antigos com proprietário diferente. Aviso não fatal de permissão no cache de resultados do Pest; nenhum arquivo de `vendor/` alterado manualmente.
- [x] Chromium pela entrada pública em 1440/1024/768/390/320 px × claro/escuro: dez cenários sem overflow ou erros JS; campos/botão/links com contraste ≥4,5:1, links verdes nos dois temas, hover/foco, mostrar senha, lembrar dispositivo, erro de credenciais simulado e alternância global aprovados. Login comum verificado em contexto separado; capturas desktop/celular revisadas em `assets-privados/api-login-20261018/`. Sem autenticar conta real ou executar consulta; limite: Chromium headless, sem aparelho físico/Safari/Firefox.

Implementação: `landing_page/auth/login-api.blade.php`, formulário canônico `auth/login.blade.php`, `partials/auth-aside-api.blade.php` e `public/css/api-login.css`; paleta compartilhada em `api-paleta.css`. CSS público com `filemtime`, sem novo bundle.

Log 18/10/2026 — Login da API ganhou apresentação própria para integrações, mantendo a mesma conta e a passagem segura entre os espaços.

## Entrada pública do subdomínio — 18/10/2026

- [x] Raiz sem sessão redireciona para `/docs` com `private, no-store`; raiz autenticada
  conserva o painel. Links diretos privados continuam pela passagem de login e preservam destino.
- [x] `/docs`, `/guia` e `/docs/{slug}` usam `landing_page/partials/header.blade.php` com
  `headerApi=true`: mesma estrutura, marca, CTA, tema e menu móvel da landing. Links específicos
  de Documentação, Guia, Preços em PDF e OpenAPI; `Entrar` usa `/entrar` e cadastro usa a plataforma.
  O `layout.js` compartilhado conserva Escape, foco e bloqueio de rolagem/fundo no menu móvel.
- [x] Paleta da API aplicada ao cabeçalho e menu móvel via `[data-public-header="api"]`,
  com superfícies, textos, teal, bordas e foco de `api-paleta.css`; CTA/hover e marca também
  usam os tokens da API. A estrutura continua no partial canônico da landing.

Log 18/10/2026 — Primeira visita apresenta documentação pública; login reservado ao painel.
25 testes/239 asserções do portal e Pint aprovados.
Chromium público em 1440/1024/768/390/320 px × claro/escuro: cabeçalho e menu, login/cadastro,
contraste ≥4,5:1, foco/hover e alternância/persistência do tema conferidos; sem erros JS.
Revisão final da marca compacta em 320/390 px × dois temas; regressão do menu da landing
em oito larguras × dois temas aprovada. Capturas/medidas em `/tmp/api-header-landing-visual/`
e `assets-privados/criativos/landing-home-2026-10/menu-mobile-qa/`.
Limites: Chromium headless; overflow anterior de 28 px no corpo da documentação em 320 px
preservado (já registrado na revisão da casca de 16/10); cabeçalho cabe na viewport.

Log 18/10/2026 — Cores do cabeçalho público ajustadas à paleta da API após refinamento do usuário.
Chromium em 1440/1024/768/390/320 px × claro/escuro: superfícies/CTA conferidos contra os tokens,
contraste ≥4,5:1, menu, foco, hover e persistência do tema; capturas em `/tmp/api-header-paleta-visual/`.

## Login e transição minimalista — 17/10/2026

- [x] Login comum abre a primeira tela permitida da plataforma, mesmo com `visao=api` salva; marketing conserva seu destino. Links explícitos da plataforma e a entrada pelo host da API preservam o destino pretendido. A liberação da API não impõe mais a escolha de espaço no primeiro login.
- [x] Troca explícita e passagem de sessão usam `api_portal/transicao.blade.php`, com CSS/JS próprios, sem Vite: dois ícones, uma linha em movimento suave por `transform`/opacidade e entrada discreta de 280 ms. Sem cartão, skeleton ou spinner; o link Continuar aparece após oito segundos, ou imediatamente sem JavaScript. A navegação começa após a primeira pintura, sem espera artificial.
- [x] Tema global claro/escuro, Inter, foco e movimento reduzido preservados. Segredo continua somente no POST; passagem de uso único, `no-store`, `no-referrer` e reentrada ao restaurar pelo histórico preservados.

Validação: 69 testes/411 asserções (portal, login, segurança e navegação de marketing), Pint e sintaxe JS aprovados. Chromium com HTML real do container de teste e rede interceptada: 18 cenários (três variantes × 1440/390/320 px × dois temas), foco/hover, contraste, alternância de tema e movimento reduzido; navegação automática e manual sem JS nas três variantes. Evidências locais em `/tmp/espaco-transicao-20261017/`; sem autenticar conta de produção ou executar consulta paga.

## Webhook restrito e KPIs compactos — 17/10/2026

- [x] Webhook usa a pílula lateral `pill="Em breve"`/`pill-tom="breve"` de `x-sidebar.item`, na mesma linha do rótulo. Ctrl+K conserva o selo de indisponibilidade.
- [x] `PortalApiController::webhook()` permite abrir a tela somente quando `AccountContext::actor()->is_admin`; cliente recebe 403, inclusive membro cujo titular seja admin. Isso não habilita despacho, configuração ou entrega de webhook.
- [x] KPIs da visão geral com padding de 14×16 px, valor de 26 px (25 no celular), margem superior de 6 px e texto de apoio compacto. Em fixture sem cota: altura desktop de 192 para 149 px (~22% menor); em 390 px, de 200 para 168 px. Valores e informações preservados.

Validação: 25 testes/227 asserções do portal, incluindo gate por ator e estrutura do selo; Pint aprovado. Chromium claro/escuro em 1440/768/390/320 px: pílula na mesma linha, KPIs menores e sem overflow, drawer e Ctrl+K. Evidências em `assets-privados/api-webhook-kpis-20261017/`; nenhuma consulta ou entrega externa.

## Encontro entre header e sidebar — 16/10/2026

- [x] Plataforma e API passam a renderizar os mesmos partials `topbar`, `topbar-mobile`, `topbar-acoes`, `topbar-plano-conteudo` e `topbar-troca-espaco`. O header próprio da API e seus estilos de estrutura foram removidos; o portal adapta somente as tintas e seus dois atalhos (documentação/suporte).
- [x] A faixa desktop tem 64 px incluindo a borda; a borda inferior coincide com a da marca da sidebar e a borda esquerda começa exatamente depois do rail. O aviso de cadastro fica em faixa própria abaixo, preservando essa junção mesmo com pendências. Tablet abaixo de 1024 px usa a troca pelo menu, sem alargar o header. Celular mantém duas linhas com 120 px, tema, avatar e drawer compartilhados.
- [x] Saldo/recarga, avatar e botão de troca usam as peças da plataforma. O saldo e a cota vêm do dono; avatar e pendências vêm do ator. Membro leitor não ganha recarga. O portal conserva sua paleta verde; troca e logout também estão no rodapé da sidebar.

Validação: 43 testes/288 asserções de portal/header, incluindo membro com saldo e identidade diferentes do titular; Pint aprovado. Chromium com HTML real no container de teste, rede interceptada, claro/escuro em 1440/768/390/320 px: medidas da junção, rail expandido, drawer, tema e Ctrl+K. Evidências em `assets-privados/api-header-canonico-20261016/`; sem chamada paga. Os 4 testes de pendências de cadastro e 12 verificações frontend também passaram. Na checagem complementar de `FranquiaConsumoTest`, 8 passaram e 2 falharam em reserva/peso de fontes (`certidao_stj`/`certidao_tjsc`); esses casos não renderizam views nem exercitam o header alterado.

## Casca compartilhada com o portal API — 16/10/2026

- [x] `x-layout.header`, `x-sidebar.layout` e `x-sidebar.item` são compartilhados entre `/app` e o portal. O layout da sidebar aceita `brandHref` e `tagline`; destinos, gates e estado ativo vêm do menu de cada espaço. O portal mantém um inventário único de destinos em `api_portal/menu.blade.php` para a sidebar e Ctrl+K, com ícones SVG de 20 px.
- [x] `partials/layout-canonico.blade.php` carrega `public/css/layout-canonico.css`: header/marca com mínimo de **64 px**, rail **64 px**, painel expandido **256 px**, drawer **min(320px, 88vw)**, controles **44 px** e header móvel em duas linhas com mínimo de **120 px**. Conteúdo e avisos podem ampliar a altura; a expansão sobrepõe a página sem alterar a pegada do rail. Breakpoint comum: **768 px**, rail somente com hover.
- [x] `api_docs/partials/paleta.blade.php` carrega `public/css/api-paleta.css`, extraído da documentação sem alterar seus valores. O portal adapta `--p-*`, `--ui-*` e `--sb-cor-*` aos mesmos tokens semânticos. No escuro: fundo `#10161B`, superfície `#171F26`, seleção `#16302C`, ação `#57B7A4`, código `#0C181C`; no claro: ação `#0F6B5C`. Inter permanece na interface.
- [x] O portal carrega `layout.js` para usar o mesmo drawer e rail. Escape, Tab/Shift+Tab, retorno de foco, `aria-expanded`, fechamento por overlay/link e troca de breakpoint compartilham o comportamento; o drawer fechado não participa do foco móvel. O portal continua sem interceptor SPA.
- [x] **Espaço API** usa `x-icone-api`, SVG de terminal com caixa de 20 px e traço de 1,8 px. O botão permanece separado das notificações no desktop; o acesso móvel e o tablet de toque abaixo de 1024 px seguem pelo menu, preservando o espaço dos controles.

Validação: 42 testes de portal/header (251 asserções), 80 cenários dos espaços + 8 referências da documentação e 8 modais com contraste ≥4,5:1; Chromium com HTML real de teste e rede interceptada em 1440/768/390/320 px, claro/escuro; verificação de overflow, cores calculadas, dimensões, foco, drawer, paleta Ctrl+K, modal de token e troca de tema. Evidências em `assets-privados/api-casca-canonica-20261016/`. A referência pública `/docs` já apresenta overflow de 29 px em 320 px: a comparação com o CSS anterior reproduz os mesmos 349 px de largura; a extração da paleta preserva esse comportamento. Em tablet de toque de 768 px, a casca termina em 768 px e a sidebar mede 256 px, mas links do mapa inicial da plataforma avançam até 804 px; o mapa não foi alterado nesta tarefa. Sem chamada paga.

## Estado e referência

**Aprovada pelo Felipe e implementada em 16/10/2026, no subdomínio `api.oficialdata.com.br`.** O desenho de quatro
telas foi aprovado antes desta sessão: [rascunho](https://claude.ai/artifact/AeVtgEqBcHFvhPTZRinmy2).
O link não pôde ser aberto nesta sessão; a descrição das telas e as decisões da passagem de
16/10/2026 são a referência disponível, sem afirmar fidelidade visual ao artefato.

## Decisões recebidas

- Um login, uma conta, o mesmo saldo em reais e a mesma cota da plataforma.
- Espaço próprio de API, com menu exclusivo; troca Plataforma/API no topo.
- Login comum abre a plataforma; entrada direta pelo endereço da API e troca no topo abrem a API (ajuste solicitado em 17/10/2026).
- Menu: Visão geral, APIs e preços, Tokens, Chamadas, Webhook, Saldo e extrato,
  Documentação e Suporte.
- Quatro telas principais: entrada, visão geral, tokens e catálogo de APIs e preços.
- Acesso exige somente liberação manual da conta. Assinatura, depósito mínimo e piloto
  não habilitam API; piloto conserva apenas sua condição de taxa ONR.
- Token novo usa `consultas:todas`; tokens antigos por fonte continuam válidos.
- Pesquisa Prévia, Visualização de Matrícula e Processos TJGO abertas. Inteiro Teor e
  CNDT ficam em breve para clientes, com execução restrita a admin.
- Webhook permanece desabilitado, com apresentação Em breve.

## Base verificada em 16/10/2026

| Peça existente | Constatação e consequência |
|---|---|
| `User::visaoNavegacao()` (o `salvarVisao()` saiu em 11/12/2026; o portal grava por `PortalApi::escolher`) | Preferência do ator em `dashboard_prefs['visao']`; validação usa `User::VISOES`. Reaproveitar, preservando as três visões profissionais. |
| `AccountContext::rotaInicial*()` e `AuthController::login()` | Login usa destino pretendido e fallback por módulos. Entrada API precisa participar do cálculo sem quebrar convites, senha inicial, termos e marketing. |
| `GET /app/apis` | Hoje é catálogo, servido por `ApiMarketplaceController`; confirmado em `artisan route:list` no container principal. |
| `GET /app/apis/tokens` | Gestão do dono liberado; emissão, revogação e revelação com senha já existem. |
| `GET /app/apis/{slug}` | Documentação por spec. Rotas específicas novas devem vir antes do parâmetro. |
| `ConsumoApiService::resumo()` | Conta pedidos em `consulta_lotes.origem = api`, janela móvel de 30 dias; gasto agregado desconta estornos do ledger. Não conta todos os GETs/POSTs HTTP. |
| `RegistraChamadaApi` | Requisições HTTP são logs operacionais; não há tabela de histórico HTTP de cliente neste fluxo. |
| `FranquiaConsumo::paraUsuario()` | Fonte do resumo de cota compartilhada, com ciclo próprio. Não recalcular cota por canal. |
| Sidebar, topbar, `PaletteRegistry` e SPA | Casca sobrevive à navegação parcial; troca de espaço deve renovar documento e evitar menu/prefetch do espaço anterior. |

## Entrada e persistência propostas

Implementação: guardar `api` em `dashboard_prefs['visao']`, sem mudar a `persona`. A API é um
espaço, não uma quarta profissão: `User::VISOES` continua com os três verticais, pois também
alimenta alertas e presets de relatórios. `User::visaoNavegacao()` conserva a visão profissional
para links diretos da plataforma. Guardar a última visão profissional
em `dashboard_prefs['visao_plataforma']` ao entrar em API. Ao voltar, restaurá-la; usar o
fallback profissional atual quando não houver preferência. Preservar as demais chaves JSON.
Não exige migration nem alteração de saldo, assinatura ou dados comerciais.

O espaço é preferência **do ator**. Conta, saldo, cotas e tokens pertencem à conta resolvida
por `AccountContext`. A escolha de um membro não muda a navegação do dono ou de outro membro.

Entrada vigente em 17/10/2026: login sem destino explícito abre a primeira tela da plataforma
permitida para o ator. `/app/espacos` continua disponível como escolha manual; trocar salva a
visão profissional para restaurá-la ao voltar, sem alterar o destino do próximo login comum.
Quem usa API entra por seu endereço ou pelo topo. Não migrar preferências em massa.

Preservar destinos explícitos válidos e autorizados: abrir link de uma tela ou documento deve
continuar funcionando. Endereço de API usa a casca API; endereço de ferramenta usa a casca da
plataforma. A troca explícita no topo/entrada preserva a visão profissional do ator. Evitar ciclos
de redirecionamento e manter filtros de histórico ao voltar no navegador.

Liberação pendente apresenta orientação e Suporte, sem formulário funcional de token. Revogação
mantém credenciais dormentes e a regra atual de `403`; navegar entre espaços não altera o gate.
Respeitar permissões existentes: tokens e financeiro somente para o dono; membros não ganham
gestão por escolher API. Visibilidade de resumos segue as permissões de leitura atuais.

## Navegação e rotas entregues

| Menu/tela | Destino e comportamento |
|---|---|
| Escolha inicial | `GET /app/espacos`; salvar escolha por `POST /app/espacos` (plataforma) ou `POST /espacos` (portal). |
| Visão geral | `GET https://api.oficialdata.com.br/`: painel com sessão; visitante segue para `/docs`. `/app/apis` permanece como catálogo de compatibilidade da plataforma. |
| APIs e preços | `GET /catalogo` no subdomínio, reutiliza controller, filtros e specs atuais. |
| Tokens | `GET/POST /tokens`, `DELETE /tokens/{id}`, `POST /tokens/{id}/revelar`; reutiliza serviço/controller e confirmação de senha. URLs antigas preservadas na plataforma. |
| Chamadas | `GET /chamadas`, pedidos da API com paginação, filtros e valores líquidos após estorno. |
| Webhook | `GET /webhook`, somente Em breve e polling; POST continua bloqueado. |
| Saldo e extrato | `GET /saldo`, saldo e ledger compartilhados, restritos ao dono. Renderiza a view canônica `autenticado/saldo/index.blade.php` na própria casca do portal, com recarga e extrato locais; design e validação em [payments](../../produtos/payments.md). |
| Documentação | Documentação pública via `Marca::urlApi`, nova aba com `rel="noopener"`, sem `data-link`; docs autenticadas por fonte em `/catalogo/{slug}`; endereços antigos mantidos. |
| Suporte | `GET/POST /suporte`, com controller/formulário existentes e casca da API. |

Menu API não mostra ferramentas jurídicas/fiscais, mapa de ferramentas, anúncios ou tours da
plataforma. Topo mantém troca de espaço, identificação da conta/ator, saldo/cota, tema e perfil;
logout continua acessível. Troca de visão profissional fica na plataforma. Ctrl+K no espaço API
oferece os destinos deste espaço e a ação de voltar à plataforma, preservando permissões por URL.
URLs antigas de tokens e docs individuais seguem funcionando; o catálogo ganha endereço próprio.

## Conteúdo das quatro telas

**Entrada:** dois cartões, explicação curta de cada espaço e de que saldo/cota são compartilhados.
Escolher API não emite token nem faz consulta. Nenhum segundo cadastro ou pedido de senha.

**Visão geral:** saldo atual da conta; cota restante e renovação do ciclo; Chamadas (pedidos)
e Gasto via API nos últimos 30 dias. Explicar junto do indicador que chamadas são consultas
aceitas com protocolo, excluindo orçamento, polling, download e replay. Gasto é líquido de
estornos; saldo e cota incluem também o uso da plataforma. Mostrar zero/sem uso sem gráfico vazio.
Não confundir a janela de 30 dias dos pedidos com o ciclo da franquia.

Três passos: criar token, escolher API/conferir contrato e integrar. `curl` inicial usa
`GET /v1/token`, com `SEU_TOKEN` e base configurada, para validar a credencial sem consulta paga.
Copiar não executa pedido. Links levam a tokens, catálogo e documentação; exemplos de execução
por fonte permanecem gerados por `ExemplosIntegracaoApi`. Token real nunca entra no HTML da visão geral.

**Tokens:** reaproveitar tela/serviço atuais, inclusive confirmação de senha, trilha, validade,
revogação e cópia do segredo. Nenhuma seleção de APIs; texto informa acesso a todas as APIs abertas
e compatibilidade dos tokens antigos. Consumo sai da posição de painel principal e fica na visão
geral/Chamadas. Webhook vira destino próprio Em breve, sem habilitação por esta entrega.

**APIs e preços:** nome, resumo, disponibilidade e preço da conta; filtro por estado/órgão e
busca existentes. Separar disponíveis de em breve pela regra do catálogo, sem promover CNDT ou
Inteiro Teor a APIs abertas por terem rota ou preço interno. Admin conserva acesso interno existente.
Não duplicar tabelas de preços no Blade. Regras visíveis: cota ordinária vale nos dois canais;
cartório dentro da cota cobra emolumento; fora dela aplica tabela/taxa da conta; parte nossa tem
piso de R$ 0,30 quando cobrada, preservando fontes sensíveis e acordos aplicáveis. Orçamento do
alvo é referência final. Não prometer cobertura/homologação por `pronta()`.

**Chamadas, apoio:** lista de pedidos da API com protocolo, API, data, estado e valor líquido;
filtros por período/API/estado/protocolo. Consulta e detalhe sempre limitados à conta. Listagem
paginada, leituras locais, sem novo POST de execução. Não oferecer filtro por token sem vínculo
persistido comprovado. Não ler logs do servidor para simular histórico HTTP. Ajustar preço por
linha com estornos do ledger: `recentes`/`por_api` atuais ainda usam bruto. Download e resultados
usam os gates existentes; não expor caminhos internos ou resultados de outra conta.

## Plano de implementação executado

1. **Entrada e preferência:** resolver espaço/destino em um lugar, `User::VISOES`, salvamento da
   visão, `AccountContext` e login. Cobrir primeira escolha, retorno direto, troca e links explícitos;
   preservar marketing/admin, reaceite e senha inicial. Nenhuma migration.
2. **Casca e navegação:** sidebar/topbar, menu móvel, Ctrl+K, dashboard e respostas parciais;
   troca de espaço com recarga completa após save, rollback em erro. Ajustar `AbasConta` para
   evitar abas de Minha conta duplicadas no espaço API. Saldo/perfil/suporte preservam contexto.
3. **Telas:** visão geral e catálogo, reutilização de tokens e aviso Webhook. Rotas específicas
   antes de `{slug}`. Métricas derivadas dos serviços existentes; sem credenciais sintéticas em produção.
4. **Chamadas e dinheiro:** serviço de listagem paginada por conta, estado do lote/documento e
   valores líquidos conciliados com ledger. Reusar cobrança, cota, idempotência e entrega atuais.
5. **Validação/publicação:** Pest no banco API, casos de acesso/tenant/dinheiro e regressões de
   login/sidebar; revisão visual e navegação real claro/escuro em desktop e celular (incluindo
   320/390 px), foco, contraste, toque, copiar, troca de tema e Voltar/Avançar. Renderizar pelo
   container de teste, pois usuário 1 está em reaceite. HTTP simulado nas execuções.
   Alterações em serviço/job/config exigem `queue:restart` e prova de PID novo dos workers,
   inclusive `worker-api`; rotas exigem `route:cache`. Não regenerar config alheia pendente.
   Cada etapa deve deixar a árvore de produção coerente ao salvar arquivos; preparar primeiro
   arquivos ainda não referenciados e ativar navegação por último. Registrar validações e Log
   no mesmo commit, isolando somente os trechos desta frente.

## Critérios de aceite e pendências de aprovação

- [x] Correção do exemplo automatizado: Visualização de Matrícula integrável, cinco testes e
  25 asserções aprovados, Pint aprovado; preservados timeout, replay, prazo e trava.
- [x] Especificação/plano escritos contra os artefatos e rotas atuais.
- [x] Felipe aprovou esta especificação e confirmou o subdomínio com páginas na raiz, inclusive entrada para contas sem escolha e retorno
  ao último espaço, organização das rotas e métrica Chamadas como pedidos aceitos.
- [x] Área implementada e publicada no subdomínio, com menu e casca próprios; validação registrada abaixo.
- [ ] Felipe autorizar separadamente o aviso ao José (conta 86), pelo `IniciarConversaService`.

Texto preparado para o aviso: “José, seu token agora permite usar todas as APIs abertas da
OficialData. A Visualização de Matrícula pela API usa a mesma cota do seu plano; dentro da cota,
você paga só o emolumento do cartório. A CNDT ainda não está liberada para a sua conta.”
Não enviado; consultar conversa existente para evitar abordagem duplicada antes de qualquer envio.

O portfólio comercial ainda está sem commit de sua sessão dona. Preservado; contém a regra antiga
de plano ou R$ 500, inclusive referências nas notas dos planos. Corrigir quando o arquivo estiver
commitado. A implementação não habilita webhook nem autoriza smoke pago.

## Implementação e validação — 16/10/2026

- `routes/api_portal.php` é incluído antes das rotas genéricas, com domínio específico;
  `RestringeHostApi` mantém fechadas landing/cadastro e as demais páginas `/app/*` no subdomínio.
- Login único sem ampliar `SESSION_DOMAIN`: `/entrar` guarda estado na sessão do navegador e
  envia ao login central; `/app/api/conectar` passa pelos gates existentes e entrega por POST
  um segredo de uso único, válido por 60 s. `/conectar` valida estado, expiração, senha, conta e
  sessão de origem. Sem segredo na URL. CSRF dispensado somente nesse callback, protegido pelo
  estado; criar/revogar/copiar tokens continuam sob os controles existentes.
- Produção usa sessões `database`, cookies restritos a cada host. Sessão da API é invalidada
  quando a origem expira/sai ou a senha muda. A identidade de origem vem do payload do guard,
  pois o `user_id` informativo da linha pode refletir o dono no domínio legado multiusuário.
  Sair pelo portal encerra também sua sessão de origem, sem apagar sessões de outro usuário.
- `/docs`, `/guia`, OpenAPI e `/v1` continuam stateless. Sessão web não autentica `/v1`;
  conta sem liberação continua sem emitir token ou executar. CNDT/Inteiro Teor preservados.
- Preferência fica no ator e mantém as demais chaves JSON. Topo do desktop tem **Espaço API**,
  separado das notificações, com troca via POST; no header móvel ele foi removido conforme
  orientação do Felipe. Menu lateral da plataforma mantém acesso API no celular. Ctrl+K no
  portal busca apenas seus destinos e oferece voltar à plataforma.
- Chamadas contam lotes aceitos com `origem=api`, sem orçamento/polling/download/replay.
  Filtro de datas usa dias de São Paulo convertidos para UTC; finalizados abrangem o estado
  legado e o atual, separados dos pedidos em emissão. Valores por linha e total descontam
  `consulta_refund` do ledger da própria conta. Cota vem de `FranquiaConsumo`, sem cálculo por canal.
- Recarga e perfil abrem a central da mesma conta em nova aba; o portal permanece aberto.
  A antiga listagem `/app/apis` e os endereços de token/doc seguem compatíveis.
- Validação PHP: 54 testes/307 asserções de portal, preços publicados, login e topbar aprovados;
  o arquivo do portal isolado passou com 16 testes/110 asserções. Pint nos arquivos novos.
  Suíte ampliada anterior: 376 passaram, um ignorado, seis falhas; a de URL dos cards foi
  corrigida e revalidada, taxa ONR passou isoladamente. Persistem a expectativa antiga da CND
  Federal e três expectativas de sidebar fora dos trechos desta frente (monitoramento,
  seletor antigo e Mensagens da equipe). Sem alterar esses comportamentos para satisfazer testes.
- Revisão visual concluída em **60 cenários**: 10 telas × 1440/390/320 px × claro/escuro,
  sem overflow ou erro JS; copiar curl, Ctrl+K, menu móvel, modal de token, foco e alternância
  de tema exercitados. Botão Espaço API conferido separado das ações no desktop e ausente
  do header móvel; evidências em `assets-privados/api-portal-20261016/`.
- `route:cache` publicado no app; raiz → entrada, `/docs` 200 e `/v1/token` 401 sem Bearer
  conferidos por HTTP. `queue:restart` aplicado e quatro PIDs novos confirmados (três workers
  gerais e o worker exclusivo API). Configuração pendente de outras sessões não foi regenerada.
  Render por container de teste e Chrome com rede interceptada, sem sessão real de cliente.
  Nenhuma consulta paga, emissão de produção, webhook ou mensagem ao José nesta entrega.

## Log de progresso

- 2026-10-17 — Login comum corrigido para a plataforma; passagem sem tela branca e animação minimalista suave nos dois sentidos, com continuação em demora/sem JS. 69 testes/411 asserções e revisão Chromium claro/escuro, desktop/celular aprovados.

- 2026-10-16 — Portal aprovado e publicado no subdomínio; 54 testes direcionados/307 asserções,
  16 testes do portal e revisão visual de 60 cenários aprovados. Login de uso único entre hosts,
  saldo/cota compartilhados e botão Espaço API reposicionado conforme feedback; sem envio ao José.

- 2026-10-16 — Especificação e plano preparados; aguardando aprovação. Exemplo CNDT substituído
  pela Visualização de Matrícula, com teste isolado/Pint aprovados. Portfólio alheio preservado;
  mensagem ao José preparada, sem envio. Nenhuma interface de produção alterada.
  Suíte API: 266 passaram, um ignorado e duas falhas de preço; a de taxa ONR passou isoladamente
  (um teste/uma asserção), a da CND Federal já constava na passagem. Correção do teste mantida
  fora do commit documental: arquivo e dependências ainda não versionados pela sessão dona.
