---
status: pendente
atualizado: 2026-10-16
owner: Felipe / Codex
tags: [api, area-logada, navegacao, especificacao]
---

# Espaço da API — especificação e plano para aprovação

## Estado e referência

**Especificação proposta; implementação depende da aprovação do Felipe.** O desenho de quatro
telas foi aprovado antes desta sessão: [rascunho](https://claude.ai/artifact/AeVtgEqBcHFvhPTZRinmy2).
O link não pôde ser aberto nesta sessão; a descrição das telas e as decisões da passagem de
16/10/2026 são a referência disponível, sem afirmar fidelidade visual ao artefato.

## Decisões recebidas

- Um login, uma conta, o mesmo saldo em reais e a mesma cota da plataforma.
- Espaço próprio de API, com menu exclusivo; troca Plataforma/API no topo.
- Entrada com escolha de espaço; usuário que só usa API entra diretamente nele.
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
| `User::visaoNavegacao()` e `DashboardController::salvarVisao()` | Preferência do ator em `dashboard_prefs['visao']`; validação usa `User::VISOES`. Reaproveitar, preservando as três visões profissionais. |
| `AccountContext::rotaInicial*()` e `AuthController::login()` | Login usa destino pretendido e fallback por módulos. Entrada API precisa participar do cálculo sem quebrar convites, senha inicial, termos e marketing. |
| `GET /app/apis` | Hoje é catálogo, servido por `ApiMarketplaceController`; confirmado em `artisan route:list` no container principal. |
| `GET /app/apis/tokens` | Gestão do dono liberado; emissão, revogação e revelação com senha já existem. |
| `GET /app/apis/{slug}` | Documentação por spec. Rotas específicas novas devem vir antes do parâmetro. |
| `ConsumoApiService::resumo()` | Conta pedidos em `consulta_lotes.origem = api`, janela móvel de 30 dias; gasto agregado desconta estornos do ledger. Não conta todos os GETs/POSTs HTTP. |
| `RegistraChamadaApi` | Requisições HTTP são logs operacionais; não há tabela de histórico HTTP de cliente neste fluxo. |
| `FranquiaConsumo::paraUsuario()` | Fonte do resumo de cota compartilhada, com ciclo próprio. Não recalcular cota por canal. |
| Sidebar, topbar, `PaletteRegistry` e SPA | Casca sobrevive à navegação parcial; troca de espaço deve renovar documento e evitar menu/prefetch do espaço anterior. |

## Entrada e persistência propostas

Adicionar `api` a `User::VISOES`, sem mudar a `persona`. Guardar a última visão profissional
em `dashboard_prefs['visao_plataforma']` ao entrar em API. Ao voltar, restaurá-la; usar o
fallback profissional atual quando não houver preferência. Preservar as demais chaves JSON.
Não exige migration nem alteração de saldo, assinatura ou dados comerciais.

O espaço é preferência **do ator**. Conta, saldo, cotas e tokens pertencem à conta resolvida
por `AccountContext`. A escolha de um membro não muda a navegação do dono ou de outro membro.

Proposta de primeira entrada: login sem destino explícito, com conta liberada e sem escolha
salva, abre `/app/espacos`, com dois cartões Plataforma e API. Escolher salva a visão e segue
ao destino; visitas seguintes abrem o último espaço. Contas existentes sem liberação seguem
o destino atual. Não deduzir uso exclusivo por ausência de consultas ou pela existência de token.
Para quem só usa API, a escolha API já basta para os próximos logins caírem nela diretamente;
quem usa os dois alterna no topo. Não migrar preferências em massa.

Preservar destinos explícitos válidos e autorizados: abrir link de uma tela ou documento deve
continuar funcionando. Endereço de API usa a casca API; endereço de ferramenta usa a casca da
plataforma. Só uma troca explícita no topo/entrada altera a preferência de login. Evitar ciclos
de redirecionamento e manter filtros de histórico ao voltar no navegador.

Liberação pendente apresenta orientação e Suporte, sem formulário funcional de token. Revogação
mantém credenciais dormentes e a regra atual de `403`; navegar entre espaços não altera o gate.
Respeitar permissões existentes: tokens e financeiro somente para o dono; membros não ganham
gestão por escolher API. Visibilidade de resumos segue as permissões de leitura atuais.

## Navegação e rotas propostas

| Menu/tela | Destino e comportamento |
|---|---|
| Escolha inicial | `GET /app/espacos`; salvar escolha pelo `POST /app/visao` existente. |
| Visão geral | `GET /app/apis`, substitui a listagem como entrada do espaço. |
| APIs e preços | `GET /app/apis/catalogo`, reaproveita listagem/filtros atuais e specs. |
| Tokens | `GET /app/apis/tokens`, mantém URLs e ações existentes. |
| Chamadas | `GET /app/apis/chamadas`, pedidos da API com paginação e filtros locais. |
| Webhook | `GET /app/apis/webhook`, somente Em breve e orientação para polling; POST continua bloqueado. |
| Saldo e extrato | `/app/saldo` existente, com casca API quando esta for a preferência; mantém caixa único e recarga existente. |
| Documentação | Documentação pública via `Marca::urlApi`, nova aba com `rel="noopener"`, sem `data-link`; docs por fonte continuam em `/app/apis/{slug}`. |
| Suporte | `/app/suporte`, com casca API quando esta for a preferência e permissões atuais. |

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

## Plano de implementação após aprovação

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
- [ ] Felipe aprovar esta especificação, inclusive entrada para contas sem escolha e retorno
  ao último espaço, organização das rotas e métrica Chamadas como pedidos aceitos.
- [ ] Implementar e validar a área conforme etapas acima, depois da aprovação.
- [ ] Felipe autorizar separadamente o aviso ao José (conta 86), pelo `IniciarConversaService`.

Texto preparado para o aviso: “José, seu token agora permite usar todas as APIs abertas da
OficialData. A Visualização de Matrícula pela API usa a mesma cota do seu plano; dentro da cota,
você paga só o emolumento do cartório. A CNDT ainda não está liberada para a sua conta.”
Não enviado; consultar conversa existente para evitar abordagem duplicada antes de qualquer envio.

O portfólio comercial ainda está sem commit de sua sessão dona. Preservado; contém a regra antiga
de plano ou R$ 500, inclusive referências nas notas dos planos. Corrigir quando o arquivo estiver
commitado. Esta especificação não publica interface, não habilita webhook e não autoriza smoke pago.

## Log de progresso

- 2026-10-16 — Especificação e plano preparados; aguardando aprovação. Exemplo CNDT substituído
  pela Visualização de Matrícula, com teste isolado/Pint aprovados. Portfólio alheio preservado;
  mensagem ao José preparada, sem envio. Nenhuma interface de produção alterada.
  Suíte API: 266 passaram, um ignorado e duas falhas de preço; a de taxa ONR passou isoladamente
  (um teste/uma asserção), a da CND Federal já constava na passagem. Correção do teste mantida
  fora do commit documental: arquivo e dependências ainda não versionados pela sessão dona.
