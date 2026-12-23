---
status: concluido
atualizado: 2026-12-23
owner: OficialData
tags: [plataforma, multiusuario]
---

# Conta multiusuário e assentos

> **Status:** entregue (2026-07-14); assento extra self-service permanece futuro
> **Owner:** OficialData
> **Backlog:** `docs/backlog.md` → “Conta multiusuário e assentos”

## Contexto

Os planos já expunham “assentos”, mas o sistema era tecnicamente monousuário: assinatura, saldo e
todos os dados fiscais pertenciam diretamente a `users.id`. Esta feature transforma assentos em uma
entrega real, permitindo que o dono convide pessoas com login próprio para trabalhar na mesma conta.

O objetivo comercial é cobrar o trabalho em equipe dentro da própria escada de planos:

Fonte de verdade dos números: `SubscriptionPlanSeeder::definitions()` (`assentos_inclusos`) —
a tabela abaixo é reflexo, não segunda fonte. Nomes conforme o rebatismo de 2026-08-18, com o
`codigo` ao lado porque os dois deixaram de coincidir.

| Plano | `codigo` | Assentos inclusos |
|---|---|---:|
| Gratuito | `free` | 1 |
| Essencial | `essencial` | 1 |
| Pro | `profissional` | 2 |
| Equipe | `escritorio` | 5 |
| Escritório | `corporativo` | 12 |
| Corporativo | `enterprise` | 25 |

Assentos extras permanecem disponíveis para contratação administrada, com preço de referência de
R$ 39/mês configurável no catálogo. Eles só viram self-service depois da implementação de cobrança
recorrente/pró-rata específica.

## Tela de equipe (2026-10-05)

- [x] 20/12/2026 — A lista de membros em Equipe usa a [silhueta de pessoa do Estúdio](design-system/README.md#identificação-de-fichas-no-estúdio).

Log 20/12/2026 — A miniatura acompanha o nome e o e-mail. Os convites pendentes mantêm a identificação pelo e-mail.

- [x] 20/12/2026 — Em Equipe, nome e sobrenome são apresentados juntos no [padrão do Estúdio](design-system/README.md#nomes-e-documentos-no-estúdio).

Log 20/12/2026 — Conferidos **Ana Clara da Silva** com o conectivo no sobrenome e a preservação do e-mail de cadastro.

- [x] 20/12/2026 — `/app/perfil/equipe?estudio=1` mostra membros, papéis e convites pendentes no piloto administrativo.

Log 20/12/2026 — Gestão da equipe e atividade individual abrem as rotas autenticadas existentes.

- [x] Lista única de pessoas e convites, com nome, e-mail e papel em destaque.
- [x] “Ver acesso e opções” revela módulos, consumo, limites e formulários individuais.
- [x] Mensagens da equipe no cabeçalho e Conversar em cada colega ativo com acesso; Geral e individuais em `/app/mensagens` ([contrato](../produtos/colaboracao.md)).
- [x] Cabeçalho com tarefas/conversas, atividade e convite. O formulário inicia recolhido e reabre em erro de validação.
- [x] No Estúdio, **Convidar membro** leva a `/app/perfil/equipe?convidar=1#team-invite-email` com o formulário aberto e foco no e-mail. **Gerenciar equipe** mantém a entrada habitual.
- [x] O painel de equipe verifica o titular administrador antes de ler os membros e convites válidos. A projeção omite os tokens e traz apenas os campos exibidos.
- [x] Capacidade e assentos extras sob demanda; atividade completa mantém rota própria.
- [x] Temas claro/escuro, Inter, piso de 14 px e comportamento em celular conferidos.

Validação: 20 testes de equipe / 83 asserções em banco temporário isolado; seis prévias Chromium em 1440/390/320 px, claro/escuro, sem overflow. Convite e edição de permissões acessíveis após expansão. Nenhum convite real enviado.

## Arquitetura

- Desde 2026-09-09, a criação de `ConsultaLote` com `AccountContext` registra `consulta_criada` com ator, conta e referência ao lote, inclusive sem débito. A trilha administrativa cruza essa evidência com o ledger para encontrar consultas feitas pelo mesmo usuário em contas compartilhadas, mesmo após sair da equipe. ⚠️ Esse log é a perna NOVA da autoria; a perna antiga é o ledger, e ela só passou a funcionar em 2026-09-12 — ver "Estorno devolve cota sozinho" abaixo. Consulta anterior a 09-09 depende exclusivamente do vínculo reconstruído pelo backfill.

- `accounts` representa a conta/workspace e possui um único dono.
- `account_members` liga cada login à conta, com papel e permissões por módulo.
- `account_invitations` guarda convites de uso único, com expiração e e-mail normalizado.
- Os dados fiscais continuam gravados com o `user_id` do dono. Um contexto de conta preserva o ator
  logado para autorização/auditoria e apresenta o dono aos fluxos legados de dados e saldo.
- 🔴 **E-mail de consulta vai para QUEM CONSULTOU, não para o dono (2026-09-13).** Como o lote é do
  dono, todo aviso fazia `$lote->user->notify()` e a conta 35 recebia na caixa da titular a certidão
  que um assento pediu — e quem pediu não recebia nada. O destinatário sai de
  `App\Support\Mail\DestinatarioConsulta::doLote()`: autoria pelo `consulta_criada`, depois pelo
  primeiro débito do ledger; o dono é a reserva quando não há prova (API, histórico) e quando o
  assento **saiu da conta, foi bloqueado ou anonimizado** — certidão de duas etapas chega dias
  depois, e documento da empresa não vai para ex-funcionário. A heurística do redirect (3ª perna da
  trilha do admin) fica de fora: serve para ler histórico, não para entregar documento. Preferência
  de opt-in lida é a do destinatário. Cobrança, resumo periódico e alertas de monitoramento
  continuam com o dono. Testes: `tests/Feature/Emails/AvisoVaiParaQuemConsultouTest.php`.
- A assinatura, o saldo e a cobrança pertencem exclusivamente ao dono da conta.
- Convites pendentes ocupam assento para impedir overbooking e aparecem junto aos cards dos membros em “Assentos da equipe”, identificados como “Pendente”, com papel, expiração e opção de revogar.

### Papéis

- **Dono:** cobrança, equipe, permissões e todos os módulos.
- **Administrador:** operação completa e gestão da equipe, sem cobrança nem transferência de dono.
- **Operador:** módulos operacionais autorizados; pode criar/alterar dados.
- **Leitura:** somente leitura nos módulos autorizados.

Na tela de equipe, a troca do papel aplica imediatamente seu preset de módulos. Administrador recebe
todos os módulos e somente o dono pode conceder esse papel; Operador e Leitura partem dos presets
canônicos de `AccountMember::permissoesPadrao()` e continuam personalizáveis pelo gestor.

Permissões de módulo: painel, clientes, documentos (Arquivos), consultas e **processos**. O módulo
`relatorios` saiu com a área fiscal em 10/12/2026 (só gateava BI e catálogo). Cobrança e
equipe têm regras próprias e não podem ser liberadas por uma flag genérica.

`processos` cobre a seção DIREITO (processos, prazos, vigilância, cálculos judiciais), que rodava
sem módulo nenhum — qualquer membro abria essas telas porque nenhum prefixo de rota casava.
Membership gravado antes dele existir não tem a chave no jsonb: `AccountMember::permits()` trata
**chave ausente como preset do papel**, nunca como negado, para publicar módulo novo não revogar
acesso em silêncio. `false` explícito continua `false`.

`App\Support\ModuloRotas` é a fonte única do de/para rota→módulo, em dois mapas lado a lado:
`POR_NOME` (o middleware só tem o nome da rota) e `POR_CAMINHO` (a command palette só tem hrefs).

`MODULOS_ALTERNATIVOS` cobre rota alcançada por mais de um módulo — basta ter **um**. Hoje só
`/app/alertas`: a Central é o destino dos alertas de movimentação e prazo processual, então prendê-la
em `painel` deixava o colaborador de `processos` recebendo alerta e batendo em 403 para abrir. O sino
da sidebar usa o mesmo critério.

O comando `accounts:instalar` **grava as chaves de módulo que faltam** no jsonb `permissoes` a partir
do preset do papel. O fallback de `permits()` existe para o intervalo entre deploy e backfill; sem a
gravação, a permissão fica implícita — não aparece na tela de Equipe nem na trilha, e o gestor não vê
o que o membro ganhou. O valor gravado preserva o comportamento anterior ao gate (as rotas de
`processos` não tinham módulo, todo membro já as alcançava), e o comando **lista os memberships que
haviam sido restringidos à mão** e ganharam módulo novo — esses pedem conferência humana.

## Fluxos

### Provisionamento

- Signup cria usuário, conta e membership de dono na mesma transação.
- O comando idempotente `accounts:instalar` cria a estrutura em bancos já migrados e provisiona os
  usuários legados. O middleware também mantém um fallback de provisionamento no primeiro acesso.

### Convite

1. Dono ou administrador informa e-mail, papel e módulos.
2. Backend conta membros ativos + convites pendentes e valida a capacidade de assentos.
3. Convite de uso único é enviado por e-mail e expira.
4. O convidado aceita com login existente ou cria sua credencial individual.
5. A aceitação cria o membership; nunca compartilha senha do dono.

### Autorização

- O middleware resolve ator, conta, dono e membership antes dos controllers autenticados.
- Fluxos legados usam o dono para escopo de dados/saldo.
- Outro middleware aplica papel, módulo e modo somente leitura.
- Rotas de cobrança são exclusivas do dono.
- Rotas administrativas OficialData verificam o ator real, não o dono resolvido da conta.

### Navegação: nada visível que o gate barre (2026-08-08)

Regra dura: **o que o `EnforceAccountAccess` bloqueia some do menu.** Item visível que devolve 403 é
pior que item ausente — o membro fica batendo numa porta que nunca abre e não descobre o motivo.

- Sidebar (`resources/views/autenticado/partials/sidebar.blade.php`) gateia por módulo e a seção
  inteira desaparece quando fica vazia. `/app/minha-empresa` exige gestão da conta; o bloco Financeiro e o widget de
  trial são só do dono.
- A logo e o sino de alertas apontavam fixo para `/app/dashboard` (módulo `painel`) — viravam 403 no
  primeiro clique de quem acabou de aceitar convite. Hoje a logo usa `AccountContext::rotaInicial()`
  e o sino some sem `painel`.
- `PaletteRegistry` (Ctrl+K) aplica o mesmo filtro via `ModuloRotas::paraCaminho()`.

### Sem beco de 403

- `AccountContext::DESTINO_POR_MODULO` é a fonte única de "para onde mando quem só tem X".
  `rotaInicial()` (com contexto) e `rotaInicialParaUsuario()` (login e aceite de convite, antes do
  middleware rodar) leem dela.
- Login, "já está logado" e aceite de convite param de mandar todo mundo para `/app/dashboard`.
- `/app/dashboard` sem `painel` **redireciona** em vez de abortar, porque é destino de inércia, não
  navegação: `isEntryPoint()` limita isso ao GET full-page da rota `dashboard`. Subrota
  (`app.dashboard.dados`) e URL pedida de propósito continuam 403.
- Sem nenhum módulo: `/app/sem-acesso` explica o estado e mostra o e-mail de quem libera.
- `resources/views/errors/403.blade.php` substituiu o 403 padrão: fundo azul, a frase canônica
  "Você não tem permissão para acessar este módulo." e a lista clicável do que aquele acesso abre.
  Atenção: esta view atende o 403 do app **inteiro** — `RequiresEntitlement`, `EnsureAdmin` e
  `ImpersonacaoReadOnly` caem aqui. Por isso o título vem da mensagem do gate e a frase de módulo é
  só o padrão: com ela fixa, o dono sem entitlement de export lia "não tem permissão para este
  módulo" e nunca descobria que o conserto era o plano. E quando o contexto de conta não resolve
  (abort do próprio `ResolveAccountContext`), o botão não pode apontar para `/app/dashboard` — todo
  `/app` passa pelo mesmo middleware e devolveria o mesmo 403; a saída ali é sair e entrar de novo.
  O 403 tem irmãs (404 e 500) desde 2026-08-31 e as três compartilham paleta, favicon explícito e a
  regra de não deixar beco — ver [`telas-de-erro.md`](telas-de-erro.md).

### Exclusão de conta (LGPD) numa conta com equipe

`/app/privacidade` é rota **pessoal**: o `ResolveAccountContext` não troca pelo dono ali, então o
pedido (`users.deletion_requested_at`) sempre marca o **ator**. Isso já estava certo. O que faltava
era a consequência do pedido dentro da conta:

- **Membro anonimizado devolve o assento.** A `account_members` sobrevivia com um login impossível
  (senha aleatória) e o assento ficava ocupado para sempre — a conta não conseguia convidar o
  substituto por causa de alguém que já tinha ido embora. `ProcessarExclusoesLgpd` agora apaga o
  membership junto com a anonimização e registra `membro_anonimizado_lgpd` na trilha da conta.
- **Dono com equipe não é anonimizado em silêncio.** Os membros continuam logando (o middleware só
  derruba acesso quando o dono está `bloqueado_em`, e anonimizar não bloqueia), a assinatura segue
  cobrando e ninguém alcança cobrança — essas rotas são exclusivas do dono, cujo login virou senha
  aleatória. Conta órfã e viva ao mesmo tempo. O comando pula esse caso com aviso; o **pedido
  continua registrado** (o direito do titular não é negado) e é processado depois que a posse for
  transferida ou os membros saírem. Dono sozinho segue o caminho normal.
- **Sessão viva do titular anonimizado era escalada de privilégio.** Reescrever a senha não derruba
  cookie (não há `AuthenticateSession` no stack) e o membership tinha acabado de ser apagado: a
  próxima requisição de uma aba aberta caía no `ensureForOwner` do `ResolveAccountContext` e criava
  uma conta NOVA com o excluído como **dono** — mais privilégio do que ele tinha antes de pedir
  exclusão. Duas travas: o middleware barra por `anonimizado_em` (logout + invalidate) e o comando
  apaga as sessões persistidas. A limpeza depende da TABELA existir, **não** do `session.driver`
  configurado — gatear pelo driver fazia virar no-op silencioso justamente onde ninguém notaria.
- **A tela avisa a consequência certa por papel:** o membro lê que aquilo encerra o acesso dele e
  que conta/saldo/documentos ficam com o responsável; o dono lê quantas pessoas perdem acesso e o
  link para Equipe. "Sua conta" sozinho servia para os dois casos opostos num botão irreversível.
- **Contagens da tela e do DSAR passam a usar o escopo do dono.** Os dados fiscais são gravados com
  o `user_id` do dono, então contar pelo ator mostrava zero em tudo para o colaborador, como se a
  conta em que ele trabalha estivesse vazia. O export ganhou o bloco `conta` dizendo de quem são.
- O pedido também entra na trilha da conta (`exclusao_conta_solicitada`) — o assento só volta na
  anonimização, e quem administra precisa enxergar isso antes para planejar a substituição.

### Formulário de aceite de convite

`resources/views/landing_page/auth/aceitar-convite.blade.php` + `public/js/convite.js`:
máscara de telefone `(00) 00000-0000`, filtro de nome (letra/espaço/apóstrofo/hífen), olho de
senha, checklist de requisitos marcando ao vivo e medidor fraca/média/forte. Máscara é conveniência
de teclado, **nunca** validação — colar, autofill e POST direto passam por fora, então o backend
ganhou `App\Rules\TelefoneBr` e a senha subiu para a mesma régua do signup
(`Password::min(8)->letters()->numbers()->uncompromised()`), com mensagens em pt-BR.

### Trilha de atividade da equipe (2026-08-20)

O dono via *quem* tinha acesso e não via *o que* essas pessoas faziam. `account_activity_logs`
existia desde a fase 1, mas só recebia evento de equipe (convite, papel, remoção) — a pergunta que
o gestor faz de verdade ("o que o Fulano andou fazendo com a minha conta?") não tinha resposta.

`App\Http\Middleware\RegistrarAtividadeConta` grava a trilha em **`terminate()`**, depois da
resposta sair (no FPM, depois do `fastcgi_finish_request`), e tudo dentro de `try/catch`: auditoria
que derruba requisição é pior que auditoria com buraco.

- **Fica ANTES do `EnforceAccountAccess` na pilha.** O 403 é justamente o evento que o gestor
  precisa ver — "tem gente batendo em Clearance todo dia" resolve-se liberando módulo. Middleware
  registrado depois do abort nunca veria a tentativa; `terminate` roda mesmo assim.
- **Cinco tipos:** `pagina_vista` · `arquivo_baixado` · `acao_executada` (POST/PUT/PATCH/DELETE) ·
  `acesso_negado` (403) · `saldo_consumido`/`saldo_creditado` (espelho do ledger, escrito pelo
  `SaldoService::logTransaction`). Vocabulário, grupo e cor em `App\Support\TrilhaConta`.
- **Download é detectado pelo `Content-Disposition`, nunca pela extensão da URL** — quase nenhuma
  rota de export tem extensão no caminho, e o comprovante responde `StreamedResponse`.
- 🔴 **O prefetch do SPA precisou de header próprio.** `spa.js` faz prefetch no *hover* com headers
  IDÊNTICOS aos da navegação real; sem distinguir, a trilha acusaria o colaborador de ter aberto
  todo link por onde o mouse passou. O prefetch agora manda `X-SPA-Prefetch: 1` e é ignorado.
- **Não entra na trilha:** polling e SSE (`/progresso`, `/stream`, `/balance`, `/status`…), a mesma
  página repetida pela mesma pessoa em 5 min (F5, botão voltar — dedup atômico por `Cache::add`) e
  a ESCRITA das rotas `app.equipe.*`, que já gravam evento próprio e mais rico.
- **O nome da tela vem do catálogo do Ctrl+K** (`Breadcrumb` → `PaletteRegistry`), nunca de uma
  segunda tabela "caminho → nome" — mesma regra da topbar. É resolvido na GRAVAÇÃO, não na leitura:
  o catálogo é gateado por `auth()->user()`, e resolver depois usaria o gate de quem lê a trilha em
  vez do de quem andou por ela. Destino que não está no catálogo aparece como caminho cru — por
  isso a própria tela de Atividade entrou no `PaletteRegistry`.

**Telas** (ambas gateadas por `canManageTeam()`, e sob `/app/perfil/` porque o
`ResolveAccountContext` trata esse prefixo como rota PESSOAL — sem isso o administrador seria
trocado pelo dono e leria a conta pelos olhos de outra pessoa):

| Rota | O que é |
|---|---|
| `/app/perfil/equipe` | Equipe: KPIs, pessoas com uso e teto, fatia recente da trilha |
| `/app/perfil/equipe/atividade` | Trilha da conta, filtrável por pessoa · grupo · janela (1/7/30/90d) |
| `/app/perfil/equipe/membro/{member}` | Ficha da pessoa: acesso, teto de gasto e a trilha dela |
| `/app/perfil/equipe/atividade/exportar/{pdf,csv,xlsx}` | Export da trilha filtrada |

**Export — um botão só, três formatos (2026-08-20).** O cabeçalho da trilha tem um `Exportar`
(`x-export-menu`), e o formato se escolhe dentro do modal, com a diferença entre eles escrita ali.
Antes eram dois links soltos, um por formato, sem PDF. Os três saem do MESMO
`TrilhaExportBuilder` e dos MESMOS filtros da tela — o arquivo é o que a pessoa está vendo, não um
recorte paralelo que precisaria ser explicado no suporte. Baixar a trilha fica registrado na
própria trilha (o middleware classifica pelo `Content-Disposition`) — quem tira cópia do registro
de todo mundo também responde por isso.

- **CSV e XLSX (formatos de TRABALHO)** levam MAIS colunas do que a tela mostra — método, rota,
  caminho cru, status, IP e user-agent: quem exporta trilha está montando evidência, e evidência
  sem dado técnico não sustenta conclusão. Streaming por `cursor()` com teto de 50 mil linhas, e o
  aviso de truncamento vai **na última linha do arquivo**, para ele nunca mentir por omissão.
- **PDF (formato de ENTREGA)** usa a Exportação de [`plataforma/pdf.md`](pdf.md#exportação) desde
  23/12/2026: registros agrupados por dia com hora, pessoa, o que aconteceu, valor em R$ e origem (IPv6
  desce inteiro para a linha de detalhe), barrados em "Pedem Atenção" e a nota das colunas técnicas que
  ficam só na planilha. Teto de `Exportacao::LIMITE` (1.500) com a faixa "Recortado" na página 1 e
  "Fim do Recorte" no fim. A hora sai em São Paulo (o PDF antigo imprimia UTC).

**Formato tabular é capability de plano** (2026-08-20), como em todo export do app: CSV exige `csv`
e XLSX exige `excel`. O PDF segue a regra global (`:export` sem formato, universal; desde
23/12/2026 sem marca d'água) porque é a peça que se anexa a um processo
ou a uma resposta a titular: com ele aberto, nenhum plano fica sem levar a própria trilha embora.
O que o plano compra é o formato de TRABALHO — planilha que filtra, soma e pivota —, não o direito
de ver o que a equipe fez. Quem não tem o formato lê a linha explicando, nunca uma lista mais curta.
O teste `TrilhaEquipeTest` trava as três metades — se um dia a política mudar, é lá que o aviso
aparece.

⚠️ **Os chips de grupo são `<a data-link>`, não `<button>` que submete o form.** Enquanto foram
botão, aplicar um filtro disparava `form.submit()` (recarga cheia), e numa carga cheia ninguém
chamava `initEquipe` — o `_spaScriptInitializers` do `spa.js` só REEXECUTA o init de um arquivo
que já estava carregado. Resultado em produção: o primeiro filtro aplicava e, depois dele, nenhum
controle da tela respondia mais. Hoje o chip é link (funciona sem JS), os selects navegam pelo SPA
e o `equipe.js` se auto-invoca na carga inicial, como o `processos.js`.

**Retenção — duas réguas, de propósito.** `trilha:podar` (scheduler diário, 02:20) apaga navegação,
download e alteração com mais de `TRILHA_RETENCAO_NAVEGACAO_DIAS` (120) e equipe/consumo com mais de
`TRILHA_RETENCAO_AUDITORIA_DIAS` (730). Ninguém pergunta que página alguém abriu há seis meses; já
convite, papel, remoção, teto e consumo são prova de quem autorizou o quê. Podar tudo pela mesma
régua apagaria a única evidência de uma troca de permissão contestada. Ação nova ainda não mapeada
cai na régua longa — guardar demais é caro, apagar cedo é irreversível.

### Teto de gasto por membro (2026-08-20)

O caixa continua sendo **um só, do dono** — nada aqui cria carteira própria, e estorno, trial, auto
top-up e assinatura seguem intocados. O que a cota faz é limitar QUANTO daquele caixa cada pessoa
pode queimar. `account_members.cota_reais`: **NULL = sem teto** (o comportamento de sempre); zero é
teto de verdade, e é por isso que "sem teto" precisa ser NULL.

- **O consumo é DERIVADO do ledger**, somando `credit_transactions` por `actor_user_id` a partir de
  `cota_definida_em`. Um contador paralelo em `account_members` divergiria no primeiro estorno
  assíncrono — e a cota é regra de bloqueio: divergir ali é barrar quem tem direito ou liberar quem
  não tem.
- **Estorno devolve cota sozinho.** O crédito entra positivo e **herda o ator do débito de mesma
  origem** (`SaldoService::atorDaTransacao`), porque o estorno acontece no worker, longe de quem
  pediu. Sem essa herança, a fonte que caiu seria cobrada da cota do membro para sempre.
- 🔴 **"Mesma origem" exige que o débito TENHA origem, e o da consulta nascia sem** (2026-09-12).
  O contrato de execução manda debitar ANTES de criar o lote — o lote é o comprovante do que foi
  cobrado —, então `source_type`/`source_id` ficavam nulos e ninguém voltava para preencher. O
  estorno não achava o débito, caía com `actor_user_id` nulo e devolvia dinheiro ao caixa **sem
  devolver cota a ninguém**; e a trilha do admin, que descobre o executor pelo mesmo vínculo,
  não exibia assento nenhum. Hoje quem cria o lote chama `SaldoService::vincularOrigem()` logo
  depois do `create()` — nos cinco pontos que abrem `ConsultaLote` (`ConsultaController::executar`,
  `ExecutarLoteAvulsoService`, `ExpansaoPaginasService`, `FichaJucespService`,
  `ClearanceLoteService`). Débito novo fora desses caminhos precisa do mesmo cuidado: `deduct()`
  devolve booleano, `debitar()` devolve a LINHA do ledger. Backfill do histórico:
  `saldo:vincular-debitos-orfaos` (157 débitos e 28 estornos reconciliados em 2026-09-12).
- `cota_definida_em` marca o **início do regime**, não a última mexida: repasse adicional mantém a
  régua onde estava (mover perdoaria gasto já feito), e "remover teto" a zera (senão o gasto do
  período livre viraria dívida da cota seguinte).
- **`SaldoService::hasEnough()` e `deduct()` respeitam o teto**, e `motivoIndisponibilidade()`
  existe para a tela parar de dizer "saldo insuficiente" quando o caixa está cheio e quem acabou
  foi a cota da pessoa. A tentativa barrada entra na trilha como `cota_esgotada` — senão o membro
  vê "sem saldo" e o gestor nunca descobre o motivo real.
- **Owner-only.** Administrador gere ACESSO, não caixa: com ele podendo definir teto, um admin
  liberaria para si mesmo o saldo que o dono paga. Mesma regra do `isBillingRoute`.
- Teto abaixo do já consumido é recusado — o dinheiro saiu e o trabalho foi entregue; o piso é o
  consumo, e zerar o disponível se faz com o valor exato dele.

## Plano de fases

- [x] Fase 1 — schema, models, provisionamento legado e contexto da conta.
- [x] Fase 2 — convites, aceite, papéis, permissões e tela da equipe.
- [x] Fase 3 — integrar assentos aos planos e bloquear overbooking.
- [x] Fase 4 — alinhar perfil, admin e trilha de auditoria ao ator real.
- [x] Fase 5 — testes de isolamento, autorização, convite e cobrança.
- [x] Fase 6 (2026-08-08) — navegação subtrativa por permissão, fim do beco de 403 e acabamento do
      formulário de convite. Testes: `tests/Feature/Accounts/AcessoModulosNavegacaoTest.php`.
- [x] Fase 7 (2026-08-08) — exclusão LGPD ciente da conta: assento devolvido, dono com equipe não
      orfaniza a conta, avisos por papel. Testes: `tests/Feature/Lgpd/ExclusaoContaMultiusuarioTest.php`.
- [x] Fase 8 (2026-08-20) — trilha de atividade da equipe (navegação, download, escrita, 403 e
      consumo), telas de Atividade e ficha da pessoa, export PDF/CSV/XLSX e poda com duas réguas.
      Testes: `tests/Feature/Accounts/TrilhaEquipeTest.php`.
- [x] Fase 9 (2026-08-20) — teto de gasto por membro sobre o caixa do dono, com consumo derivado do
      ledger e estorno devolvendo cota. Testes: `tests/Feature/Accounts/CotaMembroTest.php`.
- [x] 2026-10-05 — Acabamento dos filtros da trilha com controles de 44 px e cores do tema.
- [ ] Fase futura — escopo opcional por cliente e troca entre múltiplas contas pelo mesmo login.

## Testes

- Signup cria exatamente uma conta e um membership de dono.
- Usuário legado é provisionado idempotentemente.
- Membro acessa os dados/saldo do dono, mas mantém credencial e perfil próprios.
- Leitura não executa POST/PATCH/PUT/DELETE operacional.
- Operador só acessa módulos autorizados.
- Somente dono acessa checkout, assinatura, saldo e recarga.
- Convite não ultrapassa assentos inclusos + extras, reenvio não duplica a ocupação e token não
  pode ser reutilizado.
- Membro removido perde acesso à conta sem apagar dados fiscais.
- Membro de conta cujo dono é admin OficialData não herda acesso ao painel administrativo.
- Trilha: página abre registro com nome humano; prefetch do SPA não vira visita; F5 na janela curta
  não duplica; 403 vira `acesso_negado`; download é detectado pelo `Content-Disposition`; polling
  não entra; export por pessoa não vaza o resto da equipe; baixar a trilha entra na trilha.
- Cota: teto barra o débito com o caixa cheio e explica o motivo; consumo deriva do ledger e o
  estorno sem contexto devolve cota; dono nunca é barrado; só o dono define teto; teto abaixo do
  consumido é recusado; remover o teto zera o marco.

## Decisões já tomadas

- 2026-07-14 — Assentos inclusos: 1/2/3/10 em Free/Essencial/Profissional/Escritório.
  🔴 **Superado pela escada de 2026-08-17 e pelo rebatismo de 2026-08-18** — hoje são 6 tiers,
  1/1/2/5/12/25, com os nomes da tabela do Contexto. O seeder manda.
- 2026-07-14 — Assinatura e saldo pertencem ao dono; todos os membros consomem o mesmo saldo.
- 2026-07-14 — Enterprise fica fora da vitrine até existir oferta customizada operacional.
  🔴 **Revertido em 2026-08-17**: o tier de topo (`codigo=enterprise`, hoje exibido como
  **Corporativo**) tem preço de tabela e é assinável self-service.
- 2026-07-14 — Primeiro release suporta uma conta por login. Multi-workspace fica para fase futura.

## Decisões em aberto

- Confirmar o preço comercial de referência de R$ 39 e definir a política de pró-rata. Até isso ser
  aprovado, extras são ajustados pelo admin e não podem ser adicionados pelo cliente em self-service.
- Definir se o segundo release precisa de acesso por cliente além das permissões por módulo.

## Completar cadastro pessoal

- [x] 2026-10-12 — Leitores podem salvar exclusivamente os próprios dados em `PATCH /app/perfil` (`app.perfil.update`). `EnforceAccountAccess` confere que o usuário autenticado é o ator de `AccountContext`; não libera gravações nos dados compartilhados. Aviso e regras em [topbar](topbar.md#aviso-de-cadastro-pendente--12102026).

## Log de progresso

- 2026-12-20 — Equipe no Estúdio com leitura restrita aos dados da lista e aos convites pendentes da conta.

- 2026-12-20 — Conferidos convite pelo Estúdio, foco no e-mail e acesso normal com o formulário recolhido. A abertura não envia o convite.

- 2026-10-12 — Aviso de pendências usa o ator, sem herdar as pendências do dono; edição pessoal liberada para leitura, validada com isolamento da conta.

- 2026-10-05 — Equipe e acessos ganhou chat da equipe e Conversar por colega, com Geral e individuais autorizados por participantes.

- 2026-10-05 — Gestão de equipe simplificada: pessoas em destaque e configurações sob demanda; 20 testes e seis prévias aprovados.

- 2026-10-05 — Atalhos Tarefas e conversas e Atividade no cabeçalho de Equipe e acessos com ícones, borda, foco visível e área de toque de 44 px, responsivos e compatíveis com os temas.

- 2026-10-05 — Filtros da trilha redesenhados com campos de largura integral, tipos em lista, contagens alinhadas, seleção destacada e foco por teclado; aplicação automática preservada na atividade e na ficha do membro.

- 2026-10-05 — Convites pendentes integrados à lista de assentos na tela Equipe e acessos, com status Pendente e revogação.

- 2026-10-05 — Colaboração opcional por `account_id`, autoria pelo ator e módulo `tarefas`; conversas, delegação e revisão em [Colaboração](../produtos/colaboracao.md).

- 2026-07-14 — Arquitetura e matriz de papéis definidas; implementação iniciada.
- 2026-07-14 — Workspace, convites, aceite, papéis, permissões, tela da equipe, assentos e auditoria
  entregues. Banco principal instalado e 4 logins legados provisionados como owners.
- 2026-07-14 — Corrigida a tela para aplicar presets diferentes aos checkboxes ao trocar o papel;
  concessão de Administrador passou a ser exclusiva do dono também na validação do backend.
- 2026-07-14 — Menu expansível finalizado na ordem Perfil → Equipe e acessos → Privacidade →
  Configurações; ícones de Privacidade, Planos, Saldo, Faixa Comercial, Suporte, Clientes, Notas
  Fiscais, Importação, Clearance NF-e e Score Fiscal revisados.
- 2026-08-20 — Trilha de atividade da equipe e teto de gasto por membro entregues, com o redesenho
  da tela de Equipe (KPIs, cartão de pessoa com uso e teto, atividade recente). Schema: duas colunas
  em `account_members`, `credit_transactions.actor_user_id` e dois índices em
  `account_activity_logs` — migrations existentes editadas, ALTER aditivo aplicado no banco.
- 2026-07-14 — Revisão de segurança: privacidade permanece no ator real, autoria de alertas separa
  membro e owner, subrotas do painel respeitam a permissão, aceite por convite grava a prova LGPD e
  certidões permanecem válidas até o fim do dia de vencimento.
- 2026-09-12 — Débito da consulta/clearance passou a nascer amarrado ao lote (`vincularOrigem`), o
  que devolveu à trilha do admin o EXECUTOR de cada lote e ao estorno a devolução de cota. Backfill
  `saldo:vincular-debitos-orfaos` reconciliou 157 débitos e 28 estornos; 3 assentos que já
  consultavam (contas 35 e 37) apareceram no filtro pela primeira vez.
- 2026-09-13 — Os 6 avisos de consulta (certidão pronta, pesquisa prévia, emissão represada,
  pendência resolvida, consulta concluída, fonte re-executada) passaram a ir para o assento que
  executou o lote, via `DestinatarioConsulta`. Motivo: reclamação da titular da conta 35.
- 2026-08-20 — Filtros da trilha destravados (chips viraram link, `equipe.js` se auto-invoca) e os
  dois botões de download viraram um `Exportar` único com modal de formato, agora com PDF. A tela
  de Atividade ganhou o `← Equipe e acessos` que a ficha da pessoa já tinha: quem chega na trilha
  vem de lá e procura a volta no canto de sempre, não na faixa de abas.
- 2026-09-17 — Trilha legível no celular. A linha de evento era uma faixa de quatro colunas em que
  só a do texto encolhia (`min-w-0 flex-1` + `break-words`): as três fixas somavam ~297px e num
  390px sobravam **27,1px** para o objeto, que saía com duas letras por linha (medido em Chrome
  headless; o selo `Emitiu token de API` sozinho ocupa 154px). Abaixo de `sm` a linha agora quebra
  em cabeçalho (quando · selo · valor) + objeto com a largura inteira — 324px a 390px, sem
  `scrollWidth` estourado; no desktop a linha continua idêntica (`sm:flex-nowrap` + `sm:order-last`
  no valor). Vale para os três consumidores de `_trilha.blade.php`: Equipe, Atividade e ficha da
  pessoa.
- 2026-12-23 — PDF da trilha no esqueleto da Exportação (`TrilhaExportBuilder::pdf` → `Exportacao::pdf`), com
  hora de São Paulo, barrados em "Pedem Atenção", faixas de recorte e sem marca d'água. CSV e XLSX sem mudança.
