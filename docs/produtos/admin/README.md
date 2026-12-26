---
status: em-andamento
atualizado: 2026-12-25
owner: Codex
tags: [produtos, admin]
---

- [x] 25/12/2026: [Admin novo](#admin-novo-do-zero), entrega 3 com Ofertas e Sistema.

- [x] 25/12/2026: ao fechar a gaveta, o endereço perde os parâmetros dela. A leitura da Clara fica registrada uma vez por abertura.

Log 25/12/2026: Sistema passou a consultar a versão das bases no cache e a respeitar a pausa de fontes pelo servidor. O cadastro exibe a confirmação de gravação.

Log 25/12/2026: entrega 3 do admin novo (Ofertas com planos, kits, perguntas e pautas, parâmetros e materiais, editores em gaveta larga nas rotas de sempre; Sistema com auditoria, bases locais e os outros recursos em gavetas, e a conversa da Clara em `?conversa={id}` com a mesma trilha de leitura). A visão geral antiga de Sistema segue em `/app/admin/sistema/visao-geral`.

- [x] 25/12/2026: [Admin novo](#admin-novo-do-zero), entrega 2 com Consultas, Dinheiro e Fontes.

Log 25/12/2026: entrega 2 do admin novo (Consultas com recortes Hoje, 7 dias, API e falha e as gavetas de penduradas e certidões compartilhadas com Hoje; Dinheiro com entradas, assinaturas, notas e caixa dos provedores; Fontes com sessões, problemas, tempos, catálogo e editor em `?fonte=`). A trilha e o catálogo antigos seguem em `/app/admin/consultas/trilha` e `/app/admin/fontes/catalogo`.

- [x] 25/12/2026: [Admin novo](#admin-novo-do-zero), entrega 1: casca própria com 7 abas, Hoje, Clientes e ficha do cliente com as ações em gavetas.

Log 25/12/2026: admin novo, entrega 1, com Hoje, Clientes e a ficha do cliente; a Central antiga segue em `/app/admin/central`.

- [x] 08/12/2026 — [Notas fiscais](notas-fiscais.md): emissão de NFS-e sob pedido por pagamento Asaas, com conferência do tomador e cancelamento (Comercial → Notas fiscais).

Log 08/12/2026 — Tela de notas fiscais no console.

- [x] 07/12/2026 — O Analytics mostra a receita de hoje (depósitos e planos aprovados) e o lucro bruto por origem, da meia-noite de Brasília até agora. A margem soma a parcela paga do consumo, líquida de estornos, e desconta os custos diretos no dia do lançamento, inclusive tentativas cobradas e IA medida dos relatórios. Contas internas, recargas, bônus e despesas fixas ficam fora da margem. A franquia gera custo quando acionada e nenhuma receita avulsa. Cada movimento aparece em uma só linha. O canal API prevalece quando identificado, inclusive em pedidos de relatório. Origem ausente fica discriminada e medições pendentes sinalizam resultado parcial. A receita diária usa a data do pagamento Asaas ou do crédito do depósito, com recurso à criação da cobrança nos registros antigos. Layout conferido com dados de exemplo em Chromium a 390 e 1440 px nos temas claro e escuro.

Log 07/12/2026 — Receita e margem do dia com composição por origem no Analytics executivo.

- [x] 26/11/2026 — Analytics executivo reúne MRR auditado, assinaturas pagantes e comparação dos últimos 7, 30 ou 90 dias completos com o intervalo anterior.
- [x] 26/11/2026 — Analytics executivo redesenhado: MRR em destaque, variação em % contra o período anterior, receita por comprador e gráficos de receita (assinatura × saldo pré-pago) e novos titulares por dia ou por semana.
- [x] 26/11/2026 — A trilha administrativa compartilha a contagem de alvos por lote entre cartões e paginação e detalha apenas os pedidos da página.
- [x] 26/11/2026 — Console com links e submenus de 16 px, linhas de 44 px e textos auxiliares da trilha a partir de 14 px.
- [x] 26/11/2026 — Despesas incluem vencimentos da VPS Hostinger (R$ 196,99 desde 12/12/2026), domínio anual (R$ 64,99 desde 15/07/2027) e diferença positiva entre faturamento diário Sollos e consumo local no mesmo dia UTC. Sincronização às 04h15 de São Paulo, desde 26/11/2026.

## Admin novo (do zero)

Casca própria (`resources/views/admin/`, `public/css/admin.css`), em páginas inteiras, só para admin. As ações continuam nas mesmas rotas e serviços.

| Tela | Rota | Estado |
|---|---|---|
| Hoje | `/app/admin` | No ar nesta entrega |
| Clientes | `/app/admin/clientes` | No ar nesta entrega |
| Ficha do cliente | `/app/admin/clientes/{user}` | No ar nesta entrega |
| Consultas | `/app/admin/consultas` | Entrega 2 |
| Dinheiro | `/app/admin/dinheiro` | Entrega 2 |
| Fontes | `/app/admin/fontes` | Entrega 2 |
| Ofertas | `/app/admin/ofertas` | Entrega 3 |
| Sistema | `/app/admin/sistema` | Entrega 3 |

Entrega 2, o que cada tela faz:

- Consultas: chips Hoje, 7 dias, Pela API e Com falha recortam a lista (dia de São Paulo, pela criação do pedido); sem chip nem filtro a tela abre em Hoje, e filtro explícito do formulário vale para todo o histórico. Planilha CSV da página. Penduradas trazem Retentar na própria linha; a gaveta das penduradas (retentar, estornar, encerrar) e a das certidões por e-mail (baixar PDF, ligar ao pedido, descartar) são as mesmas de Hoje (`admin/partials/fila-consultas`). Link de lote antigo (`?lote=`, `?aba=`) cai na trilha detalhada.
- Dinheiro: entrou no mês (data do pagamento Asaas), assinaturas pagantes, gasto com provedores e saldo parado nos clientes. Gavetas para todas as assinaturas, analytics, notas fiscais (busca, emissão por `?nota=`, cancelamento com motivo), custos e margens e o caixa de cada provedor (saldo, mensalidade, pós-pago, lançar custo). A página não chama provedor nem Asaas ao abrir; só as gavetas de notas e de emissão leem o Asaas.
- Fontes: chips de estado, sessões dos robôs (a que caiu mostra como religar), com problema, tempo por fonte, catálogo paginado e o editor da fonte em gaveta larga por `?fonte=<chave>`, com os mesmos campos de `/fontes/{chave}/edicao`. Prova de vida (`?ver=proprias` ou `atencao`) e inventário (`?ver=inventario`) em gavetas.
- O `/app/admin/consultas` e o `/app/admin/fontes` passaram para as telas novas; as antigas seguem inteiras em `/consultas/trilha` e `/fontes/catalogo` até a Entrega 4.

Entrega 3, o que cada tela faz:

- Ofertas: planos da vitrine com preço e cota, kits, perguntas e pautas, parâmetros comerciais, trial (só leitura, vem de `config/trial.php`) e materiais comerciais para baixar. Editores em gaveta larga com os mesmos campos das telas antigas e postando nas mesmas rotas: plano por `?plano={id}`, kit por `?kit=novo|{id}`, pergunta por `?pergunta=novo|{id}` (com `&corrigir={chave}` para sobrescrever uma derivada), pauta por `?pauta=nova|{id}` e um parâmetro por gaveta. Com o campo `_gaveta`, os controllers antigos voltam para Ofertas; sem ele, para a tela antiga. A lista de perguntas (`?gaveta=perguntas`) e o comparativo de planos (`?gaveta=comparativo&dias=&user=`) só são calculados quando a gaveta é pedida.
- Sistema: Auditoria com as cinco últimas ações e a trilha inteira paginada em gaveta (`?gaveta=auditoria`); Bases locais com o estado de cada carga e gaveta por base com Atualizar e Refazer (a tela não cai se a lista não puder ser lida). Em Outros, cada recurso abre em gaveta por `?gaveta=`: armazenamento, uso da Clara (conversas e pedidos), novidades (editor em `?novidade=nova|{id}`), rótulos processuais, mapas e teto do mês, opções de cadastro e saúde das fontes (status manual, limiares e automação das rotas de `/integracoes`). A conversa da Clara abre em `?conversa={id}` e grava a mesma linha de auditoria da tela antiga, pelo mesmo método; a ficha do cliente passou a levar para ela. Os formulários postam nas rotas de sempre e voltam para Sistema com `_gaveta`.
- Ofertas e Sistema não moveram tela antiga de endereço, com uma exceção: a visão geral antiga de Sistema saiu de `/app/admin/sistema` para `/app/admin/sistema/visao-geral`. As telas de planos, kits, perguntas, parâmetros, comparativo, auditoria, bases locais, armazenamento, mapas, novidades, rótulos, cadastro, integrações e Clara seguem nos endereços delas até a Entrega 4.

A Central antiga fica em `/app/admin/central` até sua substituição: abre pelo item Central do console antigo e pelo link "Central antiga (auditoria de receita)" no bloco de números de Hoje. A Entrega 4 apaga o admin antigo e redireciona as URLs antigas.

A busca da lista de contas do console antigo também acha membros da equipe e CPF, e as ações de conta iniciadas na ficha nova voltam para ela.

- Hoje: a fila de integrações ignora a fonte pausada de propósito no env (`CONSULTAS_FONTES_PAUSADAS`, mapa ONR fechado), que segue visível no console antigo. O pedido de trial mostra outros cadastros com o mesmo telefone, CPF ou documento ("teve trial") e a aprovação pede confirmação, como na tela antiga.
- Clientes: busca com uma conta só, sem recorte e sem pessoa sem conta, abre a ficha direto.
- Ficha: Creditar e Debitar são gavetas separadas com valor positivo (a de débito manda `operacao=debitar`); Bloquear na gaveta da pessoa fica à parte e pede confirmação.

## Analytics executivo: redesenho e gráficos — 26/11/2026

- [x] `/app/admin/analytics?periodo=7|30|90&agrupar=dia|semana`. Sem `agrupar`, 90 dias abre por semana e os demais por dia; 7 dias não oferece semana.
- [x] Semana de segunda a domingo no horário de Brasília; as pontas do período são parciais, esmaecidas no gráfico e marcadas na dica e na tabela.
- [x] Série em `AdminAnalyticsService::executivo()['serie']`, com os mesmos recortes dos cards (`pagamentosAprovados`, `titularesClientes` sem contas internas): a soma das colunas fecha com o card. Agrupamento no PHP, porque a sessão do PostgreSQL de produção roda em São Paulo e as colunas são UTC sem fuso.
- [x] Receita empilhada: `tipo = subscription` é Assinaturas; avulso, recarga e recarga automática são Saldo pré-pago.
- [x] Gráfico em HTML/CSS desenhado no servidor (`admin/partials/grafico-colunas.blade.php`), eixo por `App\Support\Admin\EscalaGrafico`. Dica por hover, toque e teclado (setas, Home/End, Esc) com script inline sem listener global; tabela recolhida com todos os valores. Paleta validada nos dois temas.
- [x] Pest: `AdminAnalyticsServiceTest` (11) + `EscalaGraficoTest` (3), console e navegação, 36 testes. Chrome headless com dados de exemplo em 1440/390 px, claro e escuro, sem rolagem horizontal.

Log 26/11/2026: analytics executivo ganha gráficos por dia e por semana e variação percentual.

## Navegação do console

- [x] 26/11/2026 — As telas de cada área podem ser abertas pela sidebar, incluindo pedidos de trial, acordos, filas e auditoria. Analytics executivo tem acesso direto após a Central.

## Trilha de consultas: busca nacional, falha e custo legíveis (23/11/2026)

- [x] A linha diz **o que foi pedido**: "Busca processual nacional" (`TrilhaBuscaNacional::PRODUTO`) ou o nome da fonte, quando o pedido é de uma só. Vale também na faixa "Em andamento agora".
- [x] Busca nacional mostra "67 de 103 responderam" e **o que nunca rodou** ("33 não consultadas", lista no expandir; "na fila" enquanto o lote está aberto). A linha da trilha nasce do resultado gravado, então tribunal que não rodou não existia na tela. `job_batches.cancelled_at` diz se a busca foi interrompida.
- [x] **Código:** 2xx de chamada `retry`/`fatal` vira `falha` (`falha ×6`), com o HTTP como apoio (`App\Support\Trilha\CodigoDesfecho`). Os robôs próprios gravam 200 também na falha: 1.374 chamadas em 23/11. O filtro por código segue o valor gravado.
- [x] **Custo:** "R$ 8,96 em falha" (ledger `status` retry/fatal) e "84% em TJBA / PJe" quando uma fonte leva metade ou mais; faixa "Onde custou" no expandir.
- [x] Pedido com mais de 8 fontes abre em grupos por desfecho (`GruposDeFontes`): falha primeiro e aberta, "nada consta" fechado; dentro do grupo, a mais cara primeiro.
- [x] `TrilhaBuscaNacionalTest` 10 casos + suítes da trilha (165 testes/836 asserções), Pint. Render real do lote 1170 em 1440/390 px, claro e escuro, sem rolagem horizontal.

Log 23/11/2026: trilha passa a identificar a busca nacional, as fontes não consultadas, a falha com HTTP 200 e onde o custo se concentrou (lote 1170).

## Coluna de uso compacta — 17/11/2026

- [x] Grupos de contagem ficam sob “Detalhar uso”, recolhidos inicialmente; monitoramento também inicia fechado. Total e acesso à trilha preservados.
- Validação visual desktop/celular nos dois temas pendente: ambiente sem acesso ao Docker/navegador autenticado.

Log 17/11/2026 — Detalhamento de uso recolhido para reduzir altura e largura inicial da coluna na lista de contas.


## Uso por área na lista de contas — 17/11/2026

- [x] Lista e contexto detalham os últimos 30 dias: lotes por origem (API, consultas, investigação, processos, patrimônio, monitoramento de CNPJ, renovação de certidões e demais origens), verificações de OAB/processo/parte e itens criados ou pedidos (investigações, relatórios, leitura de matrícula, importações EFD/XML e cálculos salvos). Zeros permanecem visíveis ao expandir cada grupo.
- [x] Total e filtros continuam somando apenas lotes + verificações, sem duplicar investigações/relatórios e suas consultas. API conta lotes persistidos, sem polling/orçamento. Execuções não realizadas ficam fora. Itens criados são registros ainda existentes; não há reconstrução de exclusões ou inferência de acessos à tela. Uso gratuito não implica pagamento. Agregações em lote por página, sem consultas por linha; monitoramento e itens incluem equipe atual, lotes pertencem ao titular.
- [x] Pest: 9 testes/92 asserções (indicadores + regressão administrativa); Pint nos arquivos novos.
- [x] Blade com dados existentes revisado no Chromium em 1440/390 px, claro/escuro: lista e contexto, grupos expandidos, foco, alvos de 44 px, alternância e ausência de overflow. Evidências locais em `/tmp/admin-uso-20261117/`; ensaio do fragmento com CSS real, sem sessão administrativa completa ou aparelho físico.

Log 17/11/2026 — Uso discriminado por origem e tipo de monitoramento, com criações separadas e explicação da contagem.

## Identificação e uso na lista de contas — 17/11/2026

- [x] Contexto de conta/pessoa mostra e-mail, telefone, CPF formatado e cadastro da pessoa; ausências são explícitas.
- [x] Aba Contas mostra Consultas · 30 dias: lotes do responsável + registros de monitoramento (processo, parte, OAB) do responsável/equipe atual, excluindo `nao_executada`. Total usado no filtro mínimo/máximo e ordenação; discriminação de solicitadas/varreduras na célula e contexto. Cada processo verificado conta uma execução, inclusive em grupo; não mede chamadas ao provedor. CNPJ monitorado já entra pelos lotes. Link abre a trilha completa.
- Validação: diff dos caminhos alterados sem erros de whitespace; lint/testes indisponíveis (PHP ausente no host e Docker sem permissão nesta sessão). Revisão visual de claro/escuro em desktop/celular não realizada.

Log 17/11/2026 — Identificação no contexto e contagem filtrável de pedidos em 30 dias na aba Contas.

- [x] Leitura rápida: contato, plano/saldo, uso e equipe separados por seções; números de uso destacados, e-mail na lista, filtros com rótulos completos e explicação da contagem recolhida. CSS usa tokens dos dois temas e adaptação móvel. Revisão visual no navegador ainda não realizada.

## Criação da conta na lista de Pessoas — 01/11/2026

- [x] A aba Pessoas mostra, junto à identificação, “Conta criada há …” em português e a data/hora exata no fuso de Brasília. Usa `users.created_at` da própria pessoa, já retornado pela lista, inclusive para membros.
- [x] Blade renderizado com dados fictícios: meses, minutos e virada de dia UTC/Brasília conferidos. Chromium em 1440/390 px, claro/escuro, sem overflow; capturas revisadas em `assets-privados/admin-pessoas-criacao-20261101/`. Validação da lista com CSS real, sem sessão administrativa ou ensaio da página completa.

Log 01/11/2026 — Tempo desde o cadastro e data/hora de criação exibidos na aba Pessoas.

## Plano da conta na trilha de consultas — 23/10/2026

- [x] `/app/admin/consultas` mostra o plano da conta em cada linha das quatro abas, na coluna "Quem pediu", logo após "dono da conta"/"membro · conta de X". Selo por token: pago azul, trial roxo ("· trial"), Gratuito neutro; o `title` traz "renova em"/"expira em". O membro herda o plano do dono.
- [x] Regra única: `App\Support\Planos\PlanoDaConta` (extraída de `AdminUsuariosService::planoExibido`, que agora a usa), sobre `EntitlementService::planFor()`. O controller resolve só os donos da página, carregados de uma vez e memoizados por dono.
- [x] `TrilhaPlanoTest` 3/13 + suítes da trilha e da lista de usuários; Pint. Render real como admin em 1440/390 px, claro e escuro, conferido por captura; o overflow de 10 px a 390 px vem do avatar da topbar e existe com ou sem o selo.

Log 23/10/2026 — Plano da conta exibido na trilha de consultas; regra do plano exibido compartilhada com a lista de usuários.

## Telefone e bloqueio na lista de Pessoas — 23/10/2026

- [x] `/app/admin/usuarios?aba=pessoas` mostra em cada linha o telefone (`TelefoneBr::formatar`; vazio vira "Sem telefone") e o estado da pessoa: "Ativa" ou "Bloqueada desde dd/mm/aaaa" em vermelho (`.ac-bloqueada`, token `--ui-tint-red-text`). Membro cujo responsável está bloqueado recebe "Responsável da conta bloqueado" — ele ainda entra no app, mas a API da conta recusa (`AutenticaTokenApi`). `AdminUsuariosService::lista` expõe `dono.bloqueado_em` pelo join que já existia, sem consulta por linha.
- [x] Filtro Estado ganhou de volta a opção "Ativa" (o `<option>` estava fechado com atributos e o navegador descartava a opção).
- [x] `AdminRedesignTest` 8/84 e Pint aprovados; render autenticado em 1440/390 px nos temas claro e escuro conferido por captura.

Log 23/10/2026 — Telefone, estado de bloqueio da pessoa e do responsável na aba Pessoas; opção "Ativa" do filtro restaurada.

## Saldo na lista mobile — 19/10/2026

- [x] Contas e Pessoas exibem Saldo junto à identificação no celular, usando a mesma célula e valor do desktop. Em Pessoas, o valor vem do caixa do responsável (ou do próprio usuário sem vínculo), com indicação de compartilhamento para membros; contas internas mantêm identificação sem saldo fictício. `AdminUsuariosService` reutiliza o join do responsável, sem consultas por linha.
- [x] Regressão financeira:7 testes/74 asserções e Pint aprovados, incluindo membro com saldo legado e membro de conta interna. Revisão Chromium autenticada em1440/390/320px nos temas claro/escuro; evidências em `assets-privados/admin-usuarios-saldo-20261019/`.

Log19/10/2026 — Saldo destacado na lista mobile e valor da conta responsável exibido também na aba Pessoas.

## Navegação e ações canônicas — 19/10/2026

- [x] Referência vigente de Comunicação aplicada ao admin: abas com ícones, superfície única e seleção suave. `x-admin.abas` e `x-admin.icone` renderizam os grupos do admin e a Comunicação; destinos/permissões continuam em `AdminNav`, incluindo contagens e sinalização de filas. Nenhuma lista paralela de destinos.
- [x] Ações de formulário, tabela, modal e fragmento usam `data-admin-button="primary|secondary|danger|quiet|icon"`; autoridade visual em `public/css/admin-console.css`. Mesmos44px de toque, raio8px, Inter14px, estados de foco/hover/desabilitado e tokens dos dois temas. HTML montado por JS usa o mesmo atributo. Controles de seleção, busca e indicadores preservam sua semântica.
- [x]30 títulos introdutórios de listagem ficam disponíveis à tecnologia assistiva sem bloco visual repetido. Subtítulos redundantes retirados;15 instruções operacionais recolhidas em `x-admin.ajuda`. Nomes e dados de pessoas, pedidos e itens em edição continuam visíveis, assim como erros, impactos e confirmações.
- [x]625 testes/2.638 asserções em72 arquivos, contando uma vez o último resultado válido de cada arquivo; build e sintaxe JS aprovados.144 combinações de36 páginas/editores ×1440/390px claro/escuro sem overflow, com abas/ícones, raio8px e ações44px. Contextos AJAX, confirmações de débito/exclusão sem efetivar, teclado/foco, hover, desabilitado, tema e SPA/Voltar conferidos nos quatro modos; largura adicional320px revisada nos dois temas. Evidências em `assets-privados/admin-acoes-canonicas-20261019/`; navegador headless, sem aparelho físico. Regresso inicial sofreu concorrência de migrations no banco E2E compartilhado; grupo repetido com banco/trava exclusivos `oficialdata_admin_acoes_20261019_test`, resultado final aprovado. Nenhuma conta real alterada ou envio externo realizado.

Log19/10/2026 — Padrão de Comunicação consolidado no admin, com abas e ações compartilhadas, títulos introdutórios fora da composição visual e ajuda contextual; validação funcional/visual e regressões aprovadas.

## Despesas dos provedores — 19/10/2026

- [x] `/app/admin/provedores`: lançamento avulso com fornecedor, valor em R$, data local e descrição; origem `manual`, sem atribuição a cliente e com autoria em `admin_action_logs`, na mesma transação. Lista fechada em `provedores.custos_manuais`; descrição até112 caracteres para caber no slug de120 com prefixo. Sem alteração de tabela.
- [x] Resumo por fornecedor, gasto diário e extrato dos últimos20 registros respeitam o período. Somam consumo automático, manual e mensalidades em reais de `provedor_saldos`; recargas e acertos pós-pagos não duplicam despesas. Mensalidades configuradas em US$ ficam fora da soma: lançar o valor efetivamente pago em reais como despesa avulsa, mantendo o registro em dólares para a validade.
- [x] Despesa ONR/InfoSimples posterior ao marco reduz saldo estimado; gasto anterior ao marco apenas entra no histórico. Recarga deve usar o registro de saldo, não o lançamento de despesa. Gasto automático existente não deve ser lançado novamente. Lançamento manual de assinatura não renova nem destrava serviço: usar também o formulário de mensalidade apropriado.
- [x]42 testes/182 asserções do painel, mensalidades, pós-pago e saldo ONR aprovados; Pint. Chromium em1440/390px claro/escuro: lançamento sintético, mensagem, extrato, campos44px/16px e ausência de overflow; capturas revisadas. Alternância conferida pelo evento do botão, sem ensaio do acesso ao botão global oculto nessa tela. Evidências em `assets-privados/provedores-custos-20261019/`; sem aparelho físico. Caches de configuração/rotas atualizados, nenhum lançamento real pelo agente.

Log19/10/2026 — Retomado o rascunho de despesas manuais, corrigidos limites monetários/descrição, autoria, datas e total de mensalidades sem misturar moedas.

## Registro histórico — 09/10/2026

- [x] Pedidos de trial em `/app/admin/qualificacoes`: formulário só solicita, aprovação manual libera7 dias de Empresarial e registra`trial_aprovar`; nenhum bônus. Aviso administrativo ao WhatsApp67 99984-4366. Editor de trial recusa aumento de saldo e concessão sem pedido aprovado. Planos/acordos expõem cotas de partes e relatórios e desconto próprio; ofertasR$ 699/R$ 1.299 têm mesmos benefícios. Memória: `docs/produtos/bonus-qualificacao.md` e `docs/comercial/precos-planos/README.md`.


# Admin Console

## Navegação e trilha canônicas — 19/10/2026

- [x] Comunicação e Sistema compartilham a navegação SPA do console, inclusive histórico. A sidebar recebe todos os caminhos dos grupos de `AdminNav`; Trilha de consultas acende Contas e pessoas também após navegação SPA.
- [x] Trilha usa o mesmo agrupamento por lote no desktop e celular, fechado por padrão mesmo com filtros. Só o acesso direto a um lote expande automaticamente. O layout móvel respeita `hidden`; abrir/fechar mantém `aria-expanded` e `aria-controls`.
- [x] Ferramenta temporária Teste TJGO retirada: menu, rotas, controller, view, testes exclusivos e inventário. Cobertura operacional permanece registrada na memória do tribunal.

- [x] Validação:119 testes/621 asserções nas suítes de trilha, console, navegação e autorização; Pint e build aprovados. Núcleo SPA passou nos quatro cenários; Chromium autenticado isolado em1440/390px, claro/escuro, confirmou cliques Comunicação/Sistema, Voltar/Avançar, sidebar ativa, mesmos dados por fonte, expansão por clique/teclado, alternância de tema e ausência de overflow/erros JS. Capturas revisadas em `assets-privados/admin-spa-trilha-20261019/`; sem aparelho físico ou chamadas externas.
- [ ] A ampliação para `SidebarTest` encontrou quatro divergências fora dos trechos alterados: links de Monitoramento e API, identificação da visão e lista com Mensagens. Registro da execução ampla preservado com as evidências; essas diferenças do menu do produto não foram alteradas nesta tarefa.

Log 19/10/2026 — Corrigidos limite de layout no SPA, identificação da trilha na sidebar e fontes indevidamente abertas no celular; aposentada a ferramenta temporária TJGO.


## Atividades recentes — 18/10/2026

- [x] Central e Sistema exibem descrições em português via `AdminActionLog::acao_label`, como “Saldo adicionado”, “Acesso à API liberado” e “Período de teste atualizado”; identificação explícita de pessoa e responsável. Códigos persistidos e trilha de auditoria preservados; ações desconhecidas recebem fallback sem underscores.
- [x] Renderização Blade com dados sintéticos e fuso brasileiro conferidos; Pint aprovado. Componente revisado no Chromium em 1440/390/320 px, claro/escuro, sem overflow e com foco visível. Evidências em `assets-privados/admin-atividades-20261018/`. Validação restrita ao componente com CSS real, sem sessão administrativa ou ensaio da página completa nesta alteração.

Log 18/10/2026 — Slugs substituídos por descrições legíveis na atividade recente; autoria explicitada.

## Troca de espaço no cabeçalho — 19/10/2026

- [x] Atalho de WhatsApp retirado do header a pedido do usuário; celular recebe troca Plataforma ↔ API no mesmo lugar. O acesso rápido da Central continua disponível.

Log 19/10/2026 — [Contrato e validação do header compartilhado](../../plataforma/topbar.md#log).

## Histórico: atalho direto para WhatsApp — 18/10/2026

> O atalho do header descrito abaixo foi removido em 19/10/2026.

- [x] Cabeçalho do administrador com acesso direto ao inbox, rótulo “WhatsApp” no desktop e ícone com nome acessível no celular; o cartão da Central também passa a usar esse nome. Link usa a rota existente, navegação SPA e permissão do ator, sem aparecer no espaço API.
- [x] Chromium autenticado em ambiente isolado: 1440/390/320 px nos temas claro/escuro, clique/teclado até o inbox, foco, hover, alternância de tema e controles dentro da tela; seis cenários aprovados e capturas revisadas. Dez regressões existentes/77 asserções passaram. Evidências em `assets-privados/admin-whatsapp-atalho-20261018/`; nenhuma mensagem externa enviada na validação.

Log 18/10/2026 — Acrescentado atalho de WhatsApp ao cabeçalho e explicitado o nome no acesso rápido da Central; faixa móvel ajustada para comportar todos os controles.

O trial manual vigente segue `config/trial.php` e `TrialOferta` (Comercial na revisão de 18/10);
o registro de 09/10 acima descreve a oferta anterior. O redesign não altera benefícios ou contratos.

> **Status:** redesign concluído e validado em 18/10/2026
> **Owner:** Codex
> **Backlog:** `docs/backlog.md` -> "Admin console"

## Redesign entregue — 18/10/2026

**Implementação validada.** Sete áreas, busca interna, lista/contexto de contas,
fila SQL paginada e painéis de Comercial, Fontes e Sistema preservam as ações existentes.
Indicadores são atalhos no topo da Central; acesso rápido e Marketing foram refinados.
O aceite e os limites da validação estão registrados abaixo. Contrato de execução:
[Spec de implementação e revisão](redesign-implementacao-revisao.md).

### Aceite e reprodução

- [x] 102 rotas anteriores preservadas; quatro GETs novos, 106 endpoints administrativos no container principal após `route:cache`. Inventário inclui controller, view, gate, teste e jornada.
- [x] 84 combinações principais (320/390/768/1024/1440/1920 px × dois temas) e 164 páginas internas em desktop/celular; capturas inspecionadas. Retestes corrigem filtros recolhidos no runner e um timeout sob concorrência; tentativas anteriores permanecem nos logs.
- [x] E01–E20 nos quatro modos: 80 resultados aceitos com login real, sessão, CSRF, controllers, serviços e PostgreSQL exclusivo. 44 invariantes persistidas comprovam trial de sete dias sem bônus, aprovação única, estorno único e casamento/entrega dos documentos sintéticos.
- [x] 611 regressões/2.414 asserções passaram, mais 54 retestes/238 asserções após a revisão final; 13 verificações frontend, Pint (42 arquivos e três verificações finais), build e smoke HTTPS aprovados. Contagens de reteste se sobrepõem à regressão, não são somadas como testes distintos.
- [x] Marketing: 12 combinações, registro de contato com reload e CSV; KPIs/atalhos da Central em quatro modos. Contraste em 14 amostras de página/tema sem reprovação, reflow em 720 px, teclado, toque, tema e sidebar fixa conferidos. Escala de 20/80 contas mantém oito queries na lista.

Evidências privadas: `assets-privados/admin-redesign-validacao/20261018/relatorio.json`,
`journeys-accepted.json`, `matrix-accepted.json`, `internal.json`, `state-assertions.json`,
`inventory.json`, logs e capturas. Credenciais, cookies, backups e traces não devem ser compartilhados.

Ambiente: rede Docker **interna** `admin-redesign-e2e`, containers `admin-redesign-http` e
`admin-redesign-db`; banco HTTP `oficialdata_test_admin_e2e`, banco Pest
`oficialdata_admin_redesign_test`. Sem `.env`/credenciais de produção, worker ou scheduler;
rede externa bloqueada. Apenas a borda de envio Evolution é simulada; persistência e autorização
continuam reais. Nenhuma consulta paga ou mensagem externa foi emitida para validar a interface.

```bash
# Requer a imagem local oficialdata:dev-amd64 e Chromium/Playwright instalados.
# RESET atua somente no banco HTTP isolado, protegido pelo bootstrap do runner.
ADMIN_E2E_RESET=1 bash tests/Browser/Admin/environment.sh start
export ADMIN_E2E_URL="http://$(docker inspect -f '{{(index .NetworkSettings.Networks "admin-redesign-e2e").IPAddress}}' admin-redesign-http):8918"
# Se necessário: export ADMIN_PLAYWRIGHT_MODULE=/caminho/node_modules/playwright/index.mjs
node tests/Browser/Admin/journeys.mjs
node tests/Browser/Admin/matrix.mjs
ADMIN_E2E_INTERNAL=1 ADMIN_E2E_QUICK=1 node tests/Browser/Admin/matrix.mjs
node tests/Browser/Admin/marketing.mjs
node tests/Browser/Admin/central.mjs
node tests/Browser/Admin/accessibility.mjs
docker exec admin-redesign-http php tests/Support/Admin/assert-state.php
docker exec admin-redesign-http bash tests/Support/Admin/regressions.sh
```

Executar os runners de navegador **em sequência**: streams SSE simultâneos podem ocupar os quatro
workers do servidor de teste. Pest usa o segundo banco e serializa os arquivos. Uma nova execução
completa de escrita requer reset explícito da fixture. `ADMIN_E2E_SCENARIOS` e `ADMIN_E2E_CASE`
permitem retestar jornadas sem repetir aprovações já processadas.

**Limites:** headless não é ensaio em aparelho físico. A suíte ampliada de Entitlements mantém
29 falhas comerciais anteriores, reproduzidas também sem a otimização de catálogo deste redesign
(`entitlements-baseline.log` × `final-service-regressions.log`); não foi declarada verde. Isso não
altera os contratos comerciais existentes nem representa homologação de provedores ou conciliação
ao vivo com gateways. As regressões administrativas e os cenários deste aceite passaram.

**Conferência financeira de 18/10, somente leitura:** MRR R$ 297,00; recargas aprovadas acumuladas
R$ 1.950,00; receita aprovada acumulada R$ 2.247,00 (R$ 1.947,00 no recorte de 30 dias usado na
auditoria). A cobrança apenas gerada de R$ 699,00 não entra. Trials/cortesias sem pagamento,
incluindo os acordos citados pelo usuário, ficam fora do MRR. O antigo “2.950 vendidos” misturava
R$ 1.950,00 reais, R$ 250,00 promocionais e R$ 750,00 concedidos por assinatura. Saldo agregado
exclui admins e considera cada responsável uma vez; Pessoas não repete o caixa e contas antigas
de assentos saem da lista de caixas atuais. Os valores são uma fotografia datada, não números fixos.

Log 18/10/2026 — Redesign, indicadores financeiros, Marketing e identidade/rascunhos do WhatsApp
entregues com E2E isolado, revisão final, build publicado e evidências; alterações alheias preservadas.

### Documentos deste estudo

- [Spec de implementação e revisão](redesign-implementacao-revisao.md): sete áreas, rotas/ações,
  ambiente isolado de E2E, 84 combinações visuais de entrada, páginas internas, jornadas e aceite.
- As imagens aprovadas estão no diretório privado listado abaixo; evidências da implementação
  estão no diretório privado do aceite acima.

A conferência de
`artisan route:list --path=app/admin --json` encontrou 102 rotas, das quais 38 GET/HEAD — incluindo
formulários, redirecionamento e downloads, portanto **não são 38 telas de menu**. `AdminNav::grupos()`
passou de nove para sete grupos em 18/10. O registro histórico de seis grupos abaixo descreve a entrega de agosto,
não a árvore vigente. A leitura incluiu dashboard, subnav, ficha de usuário, controller de analytics,
`EnsureAdmin` e `FilaOperacionalService`; aquela leitura inicial foi seguida pela validação autenticada descrita no aceite.

### Organização implementada

| Entrada principal | Telas e tarefas que reúne |
|---|---|
| Central | Prioridades do dia, acesso rápido, atividade recente e indicadores com período próprio |
| Contas e pessoas | Contas, membros, acessos e trilha de consultas; ficha com contexto da conta e da pessoa |
| Operação | Consultas penduradas, certidões por e-mail, atendimento assistido, fila de crédito, bloqueios de cartório, remoções LGPD, pendências e rótulos processuais |
| Comercial | Planos, acordos, comparativo, pedidos de trial, kits, parâmetros e cadastro |
| Fontes e provedores | Catálogo/saúde, tempo por fonte, caixa/mensalidades dos provedores |
| Comunicação | Clientes novos, funil, WhatsApp e novidades, respeitando a permissão própria de cada destino |
| Sistema | Armazenamento, mapas, bases locais e auditoria |

Isto reorganiza **acesso a telas**; não unifica fontes, cards de produto ou contratos. A árvore
continua com fonte única em `AdminNav`, inclusive pesquisa e breadcrumbs. Marketing não herda
permissão administrativa por estar no mesmo agrupamento; o ator segue sendo distinto do titular.

### Imagens escolhidas e numeração vigente

Artefatos privados em `/var/www/html/assets-privados/admin-conceitos-20261018/`:

| Imagem | Escolha / proposta |
|---|---|
| `01-central.png` | **Aprovada**: composição inicial; pedido posterior do usuário colocou os indicadores no topo |
| `02-contas.png` | **Aprovada**: tabela de contas com contexto lateral, antiga imagem 10 |
| `03-operacao.png` | **Aprovada**: fila de trabalho com detalhe ao lado, antiga imagem 08, anexada pelo usuário |
| `04-comercial.png` | **Referência para implementar**: trial, contexto da conta e acesso a planos/acordos/kits/parâmetros |
| `05-fontes-provedores.png` | **Referência para implementar**: catálogo/saúde com detalhe; caixa, mensalidades e tempos |
| `06-comunicacao.png` | **Referência para implementar**: WhatsApp com contexto; Clientes novos/Funil/Novidades |
| `07-sistema.png` | **Referência para implementar**: recursos e contexto; armazenamento, mapas, bases e auditoria |

Em 18/10 o usuário pediu manter somente as três primeiras escolhas e gerar as quatro áreas
restantes do menu. As alternativas anteriores foram removidas; as três escolhidas foram
renomeadas sem alteração de conteúdo. Não gerar novas versões destas três sem novo pedido.
Prompts antigos permanecem como proveniência textual; os nomes anteriores neles não são mais
caminhos vigentes. Prompts da rodada nova em `prompts-demais-telas.md`, ferramenta integrada
`image_gen`, referência visual `02-contas.png`.

**Central:** acrescentar **Trilha de consultas** ao bloco Acesso rápido na implementação,
sem remover os demais atalhos. Destino existente `/app/admin/consultas`. O pedido permanece
textual para preservar somente a imagem 1. Reaproveitar contagens de `FilaOperacionalService`;
período comercial não filtra a fila operacional.

**Contas e pessoas:** selecionar uma linha atualiza o resumo lateral, preservando lista,
busca, paginação e filtros. A tabela mostra conta/responsável, pessoas, plano e saldo; o painel
mostra titular/membros com papéis explícitos, plano, saldo, atividade agregada e atalhos
**Abrir ficha completa** / **Ver trilha da conta**. O total inclui o titular; membros não têm
saldo separado. Na aba Pessoas, o recorte individual não recebe os totais da conta. No celular,
abrir detalhe com retorno à mesma lista. Prompt em `prompt-contas-hibrido.md`.

**Operação:** fila de itens à esquerda e pedido à direita, filtros por tipo e antiguidade,
conta responsável, executor, valor retido e eventos visíveis. **Revisar decisão** abre o fluxo
existente com motivo/impacto/confirmação e auditoria; **Ver trilha de consultas** abre a evidência.
Preservar todos os destinos das filas e seus contratos, sem criar um fluxo de escrita paralelo.

**Demais áreas:** trial é aprovação manual de sete dias sem saldo; publicação da fonte,
disponibilidade, origem, executor e chave comercial são conceitos distintos; custo não medido
não vira zero; em Comunicação, interlocutor e executor do pedido são identificados separadamente;
em Sistema, disco físico e quota lógica das contas permanecem medidas separadas.

São imagens conceituais geradas por IA, com nomes, valores e quantidades fictícios. Não comprovam
responsividade, contraste ou funcionamento. Tipografia Inter, piso 14 px/conteúdo 16 px, estados
com texto/ícone e alvos móveis de 44 px são critérios da futura implementação. A validação real
nos dois temas, desktop/celular, hover/foco/desabilitado e alternância permanece pendente.

### Sequência proposta de construção

- [x] Mapear a navegação real e preparar conceitos visuais de central, conta e operação.
- [x] Definir a Central como imagem 1 com atalho adicional para Trilha de consultas.
- [x] Aprovar Contas e pessoas híbrida e Operação com fila/detalhe; manter somente as três escolhas e renomear 01/02/03.
- [x] Conjunto visual aprovado e spec de implementação/revisão escrita para execução autônoma.
- [ ] Construir shell, busca/navegação e central; conectar telas atuais com contexto preservado.
- [ ] Refatorar ficha da conta e mesa de operação, depois Comercial, Fontes e Sistema.
- [ ] Conferir todos os destinos/permissões, fluxos de escrita/auditoria e revisão visual nos dois temas e tamanhos.

Reaproveitar serviços de domínio, regras comerciais, controles e endpoints de escrita já
existentes. Mudanças de busca global, fila agregada por item e atividade recente ainda exigem
definição técnica; as imagens não significam que estes recursos já estejam disponíveis.

## Resumo da operação no WhatsApp — 16/10/2026

`resumo:operacao` manda ao WhatsApp administrativo (`config/resumo.php`, o mesmo número dos avisos de
trial) o **diário** às 8h (ontem; dia sem movimento só envia se houver recomendação do analista ou item em
**Atenção**, desde 22/12/2026) e o **semanal** na segunda às 8h05 (semana
passada, comparada com a anterior). Fonte única: `App\Services\Comercial\ResumoOperacao`.

- **Consultas por origem:** tela de consulta, API, investigação, relatórios, renovação automática,
  monitoramento automático, suporte, testes, outras — clientes × internas (`AuditoriaReceitaService::usuariosInternos()`,
  a regra do `/app/admin`: `is_admin` ou e-mail no domínio próprio; mais lote `smoke`).
- **Dinheiro só de clientes, real:** consumo, estorno, receita líquida (bônus/trial à parte), consumo por
  produto, custo de provedores (uso interno separado), margem e depósitos.
- **Quem mais usou** (3 no diário, 5 no semanal + clientes ativos), **falhas estornadas por fonte**,
  **Atenção** (emolumento pago e devolvido ao cliente; pedido de cartório ambíguo há mais de 30 min; desde
  22/12/2026, a Receita voltou a entregar o PDF oficial do CIB, lido de `ecib` em `rpa/cib/status.json`) e
  **novos** (cadastros, pedidos de trial, assinaturas com plano).
- Janela no dia de São Paulo convertida para UTC (colunas sem fuso). Conferir sem enviar:
  `php artisan resumo:operacao diario --data=AAAA-MM-DD`. Testes: `tests/Feature/Comercial/ResumoOperacaoTest.php`.

## Contexto
A area `/app/admin` concentra as telas operacionais internas da OficialData. As views usam o layout autenticado e a subnav compartilhada `autenticado.admin.partials.nav`.

## Estado atual / Arquitetura

- [x] 2026-10-07 — Fontes SIGEF próprias: edição mostra provider, custo da origem,
  base ao custo e referência do captcha separadamente do preço de venda.

### Custo das fontes INCRA/SIGEF

Em `/app/admin/fontes`, abrir `sigef_parcelas` ou `sigef_detalhes_parcela`.
Quando o provider selecionado é próprio, a edição informa origem gratuita,
2Captcha USD0.006/tarefa concluída, até4 por tentativa (USD0.024 de referência),
base comercial R$0 e data da medição. Falhas também podem custar; custo completo
em reais não homologado. O preço editável mantém R$2,99 padrão e as regras de
plano/acordo/API. Não apresentar antiga revenda R$0,30 como custo próprio nem
confundir base comercial zero com ausência de custo. Seleção explícita InfoSimples
remove o aviso de fonte própria. Referências: [contrato](../../provedores/incra/sigef.md)
e [ledger](../../provedores/incra/sigef-smokes.md).

- [x] 2026-10-01 — Sidebar do console e abas internas com fonte de 16px e alvos de 44px; ícones do menu de 20px.
Rotas sob `/app/admin` usam `EnsureAdmin`. As principais views ficam em `resources/views/autenticado/admin/`.

### Planos da oferta atual

`/app/admin/planos` edita somente Gratuito, Essencial, Profissional, Escritório e Comercial. Os demais
registros do banco aparecem em seção informativa, sem botão de edição: `enterprise` sustenta o
trial e assinaturas antigas; `personalizado` sustenta os acordos. Outros códigos históricos são
listados nessa seção para investigação. A vitrine também aceita apenas os cinco códigos atuais.
O formulário expõe as quatro cotas e preserva valores quando uma integração antiga não envia os
campos; alterar outro dado do plano não apaga consultas, certidões, processos ou OABs.

### Acordos comerciais por conta

**Console próprio (2026-09-11):** `/app/admin/acordos` (Comercial → Acordos personalizados) lista
TODA conta com condição negociada — nome, cobrança, assentos ocupados/inclusos, vigência,
mensalidade e estado — e concede acordo novo pela conta responsável. O formulário é o mesmo partial
da ficha e **posta no mesmo endpoint** (`app.admin.usuarios.assinatura`): a tela é leitura e
navegação, nunca um segundo caminho de escrita. Assentos vêm do `AccountService` (membros +
convites em aberto), nunca de contagem própria. Antes dela, uma concessão só reaparecia se alguém
abrisse a ficha certa por acaso.

**Nome do acordo:** `acordo_personalizado.rotulo` (60 caracteres) substitui "Personalizado" em toda
tela que exibe plano, resolvido em `EntitlementService::planFor()`. O rótulo é do contrato; a linha
de plano `personalizado` continua única.

🔴 **Cortesia não cobre emolumento de cartório.** A cobrança padrão `cortesia` degrada para `custo`
(margem 0) em toda `FontePrecoDinamico` — matrícula, inteiro teor, pesquisa prévia de bens, certidão
de óbito —, porque o valor é do cartório e sai da nossa conta PJ. A exceção escrita naquela fonte
continua soberana e pode zerá-la de propósito. Regra em `AcordoComercial::regra()`.

**Páginas por consulta (2026-09-23):** `beneficios.teto_paginas` libera a relação processual acima
do teto padrão de 200 páginas — é o pedido que chega pelo aviso "A relação continua no tribunal →
Falar com o suporte". Vazio herda; número vira o teto da conta; **0 = sem teto**. Ver
`docs/plataforma/camada-consultas/paginacao-sob-demanda.md`.

Corporativo com assinatura vigente já cobra ao custo, sem precisar de acordo especial. Trial concede recursos, mas cobra investigação a R$ 1 por fonte. Use Personalizado para condições diferentes dessas regras; domínio de e-mail não concede benefício.

Em Usuários → Plano e assinatura → Personalizado, admin define cobrança padrão (tabela, custo ou
cortesia), exceções por fonte (incluindo preço fixo), liberação do Cenprot Nacional, assentos,
armazenamento e benefícios de API, Clearance, score e agenda. O campo de busca localiza fontes.
Prazo pode ser por meses ou data exata, sem teto de anos; status cancelada revoga o acordo. Campos
vazios de benefícios herdam o plano. A mensalidade fica registrada para cobrança administrativa.

A edição deve ocorrer no dono; membros herdam as condições. Regras ficam no JSON existente
`account_subscriptions.acordo_personalizado`, com auditoria de antes/depois e motivo. Não há concessão
por domínio nem novo saldo automático. Acordo ao custo usa a cotação para emolumentos; custo desconhecido
usa tabela. Cortesia total sem exceção cobrada inclui os demais produtos; nos outros modos, serviços
fora do catálogo mantêm sua tabela. Testes: `AcordoComercialTest`, `PlanoPersonalizadoTest`,
`AcordoCortesiaRepasseTest` e `AdminAcordosTest`.

### Fontes sensíveis liberadas por conta (2026-09-12)

Na ficha `/app/admin/usuarios/{id}`, o bloco **Fontes sensíveis** habilita, conta a conta, as fontes
cuja ORIGEM não se consegue nomear — hoje as cinco do agregador do Telegram. Caixa por fonte, motivo
obrigatório, e o formulário envia o estado FINAL: o que fica desmarcado é revogado no mesmo ato.
Membros herdam do dono. A lista `/app/admin/usuarios` mostra `Sensíveis N` (verde) ou `Sensíveis —`
(cinza); admin não recebe selo, porque passa pelo gate por ser admin e não por concessão escrita.

🔴 **São DOIS eixos, e confundi-los apaga um controle de LGPD.**

| Config | Pergunta | Quem entra |
|---|---|---|
| `advocacia.fontes_sensiveis` | exige **finalidade** declarada a cada consulta? | todo dado pessoal de terceiro, inclusive criminal de tribunal e da PF |
| `advocacia.fontes_liberacao_por_conta` | só roda na conta **habilitada**? | só as fontes sem contrato/DPA (as 5 do Telegram) |

O critério do segundo é a **origem**, não a natureza do dado: `certidao_tjmg_criminal`,
`antecedentes_pf` e `mandado_prisao` são tão sensíveis quanto, seguem exigindo finalidade e
continuam abertos a todos — vêm da InfoSimples, com contrato, e não há a quem identificar além de
quem já declara a finalidade. A primeira versão usou uma lista só, e tirar uma fonte do gate
apagava junto a exigência de finalidade dela.

Dado em `accounts.fontes_sensiveis_liberadas`, **não** no `acordo_personalizado` — aquele JSON é
anulado fora do plano Personalizado (`AdminAcaoService::assinatura`), e liberar uma fonte não pode
obrigar a trocar o plano do cliente. Escrita única em `AdminAcaoService::definirFontesSensiveis`;
gate lido por `App\Support\FonteSensivel` em duas portas — o catálogo (`chavesDisponiveis()`) e
`ExecutarConsultaController` (403 antes de resolver o alvo, porque o escopo sensível É emissível).
Sem ator resolvível o gate NÃO barra: job de lote já cobrado nunca pode ser recusado.
Testes: `LiberacaoFonteSensivelTest`, `EixoLiberacaoPorContaTest`, `FontesSensiveisAdminTest`,
`FontesSensiveisListaTest`, `FonteSensivelLiberacaoApiTest`.

### Assinatura de provedor no painel de caixa (2026-09-14)

`/app/admin/provedores` ganhou um segundo eixo, acima do resumo do período: **provedor cobrado por
MÊS**. O bloco de cima responde "quanto ainda temos" (saldo pré-pago da InfoSimples e do ONR); este
responde "até quando podemos consultar" — hoje só o bot do Telegram (R$ 40 / 30 dias).

O cartão mostra a data de corte, o selo (`em dia` · `vence em N dia(s)` · `vencida` · `sem registro`)
e o formulário de **Registrar pagamento**, que é o que **destrava as fontes**: `valor`, `pago em`
(nunca no futuro) e nada mais. O provedor vem de lista fechada (`config('provedores.mensalidades')`)
e não do POST — aceitar string livre criaria mensalidade para quem não é cobrado assim.

🔴 **A data avisa; quem TRAVA é a resposta da origem.** Ver
[`docs/provedores/skynet/README.md`](../../provedores/skynet/README.md) § Mensalidade: o vencimento
chega como texto de chat (*"Seu plano expirou"*), e foi ele que derrubou o lote 629 em silêncio.
Lembrete diário pelo `provedores:verificar-mensalidades` (09:05, a 5 dias do corte), aviso de
bloqueio por e-mail + Telegram de plantão. Teste: `MensalidadeSkynetTest`.

**Proxies do IPRoyal no mesmo painel (2026-09-28).** Dois cartões novos, em US$: **residencial**
(US$ 7/mês, +1 GB — 45 pontos de consulta dependem dele: CNDT, PJe dos TRTs, CEAT, Projudi, eproc) e
**ISP** (US$ 2,80/mês, IP fixo — CRF FGTS, a única origem `.gov`). O **mobile não entra**: não tem
consumidor, não precisa ser assinado. As fontes dependentes saem do `App\Support\Egresso` (saída
DECLARADA), nunca de lista à mão. O residencial mostra também o **consumo em MB desde o último
pagamento** (contador do egresso, aproximação para baixo) e fica "GB quase no fim" a 80% da franquia
(`PROVEDOR_IPROYAL_RESIDENCIAL_MB`, 1024) — é o GB acabar que corta (`402`), não a data. Motivo:
em 2026-09-28 o saldo zerou sem aviso e 45 fontes caíram juntas. Teste: `MensalidadeIproyalTest`.

**CEAT por TRT — por onde sai agora (2026-09-29).** Tabela no mesmo painel: para cada TRT, se a
CEAT **física** e a **digital** saem pelo caminho próprio (R$ 0 de provedor, só captcha) ou pela
revenda (InfoSimples, ~R$ 0,24), a estratégia (`pje`, `legado`, `rpa`…) e por que um TRT está na
revenda. Fonte: `App\Support\Consultas\CaminhosCeat`, que lê as MESMAS peças do
`CaminhoDiretoResolver` (liberação da fonte direta, estratégia, egresso) — mudou `CEAT_RPA_TRTS` ou a
liberação, o painel acompanha sem deploy. O cliente não vê isto: a vitrine mostra só se o TRT
atende. Testes: `CeatRpaTest` (regras) e `PainelProvedoresTest` (tela).

### Trilha de consultas por usuário

- [x] 21/10/2026 — **Trilha redesenhada: uma lista por aba.** Desenho em
  [trilha-redesenho.md](trilha-redesenho.md). Cada aba tem cartões de números, filtros numa faixa
  ("Mais filtros" com o código) e UMA lista de linhas de altura fixa, com o detalhe no expandir:
  **Pedidos** (quando · quem pediu e por qual tela · pedido · resultado · tempo · custo · cobrado ·
  margem; fontes no expandir, com o tempo em um número e as etapas no `title`), **Certidões
  monitoradas** (assinatura com quem ativou; disparos no expandir; "Disparos sem assinatura"),
  **Processos e OAB** (monitoramento com quem ativou; verificações no expandir, com tempo e custo;
  "Verificações sem monitoramento") e **Fora de pedido** (quem da conta agia quando a chamada saiu).
  Quem fez: ação `monitoramento_ativado` no log da conta + janela do log para o histórico
  (`AutoriaMonitoramento`). Verificação grava `duracao_ms` e `custo_provedor` (`RegistroCustoProvedor::medir`).
  Capturas 1440/390, claro/escuro, em `assets-privados/admin-trilha-redesenho-20261021/`.

Log 21/10/2026 — Trilha redesenhada (uma lista por aba, quem fez em toda lista, tempo e custo da verificação).

- [x] 20/10/2026 — **Quatro abas em vez de quatro listas** (`?aba=`, `AdminTrilhaConsultasController`).
  Felipe não entendia a tela: "Todas as execuções" repetia as chamadas dos pedidos e das verificações
  (77% das linhas em 7 dias). Agora: **Pedidos** (com "em andamento"; selo verde com quantos estão
  rodando), **Certidões monitoradas** (assinaturas de `monitoramento_assinaturas`, uma por alvo, e
  abaixo os lotes que elas disparam — `TrilhaConsultasService` filtra `tipo_lote`; disparo é lote
  amarrado em `monitoramento_consultas` ou de origem `monitoramento_auto`/`renovacao_certidao`),
  **Processos e OAB monitorados** (alvos + verificações, com o custo de fornecedor da varredura) e
  **Fora de pedido** (ledger sem lote e sem origem de varredura: investigação, canário, smoke, testes,
  sem cliente; selo vermelho = sem cliente nos últimos 7 dias). Encerrados não viraram lista: seletor
  Todos/Em monitoramento/Pausados/Encerrados com contagem nas duas abas de monitoramento. Link
  `?lote=` abre na aba da família do lote. Assinatura cancelada não guarda a hora: fim aproximado (≈).
  Testes `TrilhaAbasTest` (7/46) + suíte da trilha; prints claro/escuro 1440/390 conferidos em
  `assets-privados/admin-trilha-abas-20261020/`.

Log 20/10/2026 — Trilha de consultas dividida em quatro abas (pedidos, certidões monitoradas, processos/OAB, fora de pedido); fim da lista de execuções duplicada.

- [x] 20/10/2026 — **Categoria conforme a execução.** Síncronas, inclusive certidão e API, mostram
  apenas “Processamento”. Três etapas exigem pedido com entrega posterior (`certidao_pedidos` ou
  Pesquisa Prévia); orçamento/aceite/cancelamento e recusa anterior ao ato não criam tempos de emissão.
  Pedido assistido só inicia espera da origem em `protocolado_em`. Recorte por fonte/alvo preserva
  o mesmo conjunto de linhas da trilha; lote misto identifica a fonte do tempo assíncrono.
  [Matriz e critérios](../../plataforma/camada-consultas/tempo-por-fonte.md#onde-a-divisão-em-três-etapas-se-aplica--20102026).
- [x] Validação da categorização:112 regressões/574 asserções; após os ajustes finais,14 retestes
  focados/82 asserções (sobrepostos, sem somar como testes distintos), Pint em3 arquivos e sintaxe
  do runner aprovados. Chromium autenticado: certidão síncrona via API, Pesquisa Prévia e inteiro
  teor em1440/390/320px claro/escuro, com fuso do navegador em Tóquio;18 páginas sem overflow/erro
  JS, teclado e alternância de tema conferidos, capturas inspecionadas. Evidências `categorias-*`
  em `assets-privados/admin-trilha-fuso-20261020/`. Lote1035 preserva três etapas na renderização
  local; nenhuma chamada ao provedor, emissão, mensagem ou gravação em pedido de produção.

- [x] 20/10/2026 — **Horários e três tempos assíncronos.** Toda a trilha usa `HoraBr` (Brasília),
  incluindo pedido em andamento, última fonte e reexecução. Certidões com `certidao_pedidos` mostram
  **Pedido** (início do lote → protocolo confirmado, com fechamento do lote como fallback),
  **Resultado** (protocolo → PDF válido observado em `correlacao.medicao_entrega.pdf_validado_em`) e
  **Repasse** (PDF recebido → `concluido_em`, quando `baixada`: resultado disponível no sistema/API,
  sem afirmar retirada/download). Datas completas com segundos; etapas abertas têm contador local,
  baseado na duração do servidor, até nova leitura da página. Histórico sem marco fica “não medido”,
  nunca zero inventado; marcos no mesmo segundo exibem `< 1 s`. Leituras em lote por página.
  Autoria só aparece se o executor difere do titular; sem autoria individual (como API), fica só a
  conta responsável. Corrigida também a exclusão acidental de lotes antigos com `origem=NULL` pelo
  filtro de família. Evidências privadas: `assets-privados/admin-trilha-fuso-20261020/`.
- [x] Validação de 20/10: **100 testes/521 asserções** de trilha, execuções, monitoramento e escopo;
  Pint em cinco arquivos e sintaxe do JavaScript aprovados. Chromium autenticado e banco exclusivo:
  1440/390/320px, claro/escuro, navegador em `Asia/Tokyo` mantendo Brasília, contador em andamento,
  teclado, alternância de tema e ausência de overflow. Capturas finais inspecionadas. Lote real
  **1035** conferido somente por leitura/renderização: protocolo **13 s**, resultado **53 min 1 s**,
  disponibilização no mesmo segundo do PDF válido (`< 1 s`); autoria desconhecida/redundante ausente.
  Nenhuma consulta paga, chamada à origem, mensagem externa ou alteração no pedido real.

- [x] 20/10/2026 — **Todas as execuções, com quem pediu.** Bloco no topo da trilha lê o ledger
  `provedor_custos` (`TrilhaExecucoesService`): uma linha por chamada a fornecedor — tela, API,
  investigação, monitoramento, canário, smoke, agente na linha de comando —, com dono pelo lote ou
  pela conta. Sem lote nem conta e fora das origens conhecidas sai **SEM CLIENTE** em vermelho;
  filtro **Execuções → Só sem cliente**. Motivo: e-mails do ONR sem nada na trilha — os 3 pedidos
  pagos tinham saído da suíte de testes ([ledger ONR](../../provedores/onr/smokes.md)). Em prod, no
  dia: 689 chamadas sem cliente desde o início do ledger (R$ 115,26), quase todas agente/CLI.
- [x] 20/10/2026 — **Nenhuma chamada sem titular.** As 689 "sem cliente" eram, em boa parte, de
  CLIENTE: a varredura de processo e a vigilância de parte rodam no worker, sem `AccountContext`, e o
  ledger gravava sem conta (19/10: Marcello/conta 61 pôs 24 processos em monitoramento, 26 chamadas
  "sem cliente"). `RegistroCustoProvedor::comTitular()` marca a conta do dono em
  `VarreduraProcessos::executar` e `VigilanciaPartes::executar` (origem `monitoramento` /
  `vigilancia_parte`); mapas da investigação gravam a conta da sessão; artisan sem contexto grava
  `cli:<comando>` (titular OficialData). Histórico reconstituído só onde a prova é única: 171 pelo
  único lote rodando a fonte, 40 pelo processo tocado no minuto, 10 pela única conta que monitorava o
  tribunal, 207 internas (`interno_legado`: sem lote, processo nem cliente ativo). **261 seguem sem
  titular**: mais de uma conta possível, não se chuta. Lista para desfazer: ids salvos na sessão.
- [x] 20/10/2026 — **Monitoramento entra na trilha.** Varredura de processo, vigilância de parte e
  janela do DJEN por OAB nunca viram `consulta_lotes`, então a trilha e a timeline da ficha não os
  mostravam (u583: 38 processos monitorados, 4 lotes na trilha). Agora cada verificação grava uma
  linha em `monitoramento_execucoes` (`RegistroExecucaoMonitoramento`, chamado em
  `VarreduraProcessos::varrerGrupo`, `VigilanciaPartes::executar` e `VarreduraOab::janela`; falha
  de registro nunca derruba a varredura, inclusive dentro de transação). A trilha ganhou o bloco
  **Monitoramento — processos, partes e OAB** (`TrilhaMonitoramentoService`, paginação própria
  `pagina_monitoramento`), com filtros de pessoa, fonte, período e busca por CNJ só com dígitos;
  some com filtro de lote, resultado ou código. A ficha agrega por tipo e dia de São Paulo.
  Monitoramento de CNPJ já aparecia como lote ("Monitoramento automático"/"Renovação de
  certidão"). Sem histórico anterior a 20/10/2026.
- [x] 20/10/2026 — **Valor cobrado na linha.** Coluna **Cobrado** com valor, motivo e estorno:
  `CobrancaMonitoramento` (processo e vigilância) e `ConsultaUnicaProcesso` anotam valor + motivo
  no cache e o registro consome; estorno vem do ledger desde o início da varredura. Motivo existe
  porque R$ 0 (franquia, mês pago, cota do plano) não deixa linha no extrato. Anotação de R$ 0 de
  mês vigente não sobrescreve a mensalidade cobrada minutos antes pelo mesmo comando. OAB sai
  "incluso no plano". Bloco ganhou resumo do recorte (verificações, novidades, sem resposta,
  cobrado, estornado, líquido), filtro **Monitoramento** (processos/partes/OAB) e alvo clicável
  que filtra o histórico daquele alvo; a ficha soma o líquido do dia.
- [x] 20/10/2026 — **Alvo que parou de ser monitorado.** Felipe removeu as duas OABs e a trilha
  seguia listando "OAB monitorada" sem dizer que acabou. A linha é história e fica (a verificação
  aconteceu e pode ter cobrado); o que mudou é o selo da situação de HOJE no alvo:
  **monitoramento encerrado** (OAB apagada, processo com `monitorado = false`/arquivado/excluído,
  vigilância `cancelada`, alvo sumido) ou **pausado** (processo sem saldo, vigilância `pausada`).
  Processo traz a data (`monitorado_ate` posterior à última ativação, senão o arquivamento); OAB e
  vigilância não guardam a hora, então sem data. Filtro **Situação do alvo** e linha "Alvos hoje"
  no resumo, contando alvos distintos. Derivado na leitura (`TrilhaMonitoramentoService::SITUACAO_SQL`),
  sem coluna nova. Consulta única de processo não tem situação. Prod no dia: as 3 verificações da
  OAB 11555/SP saem encerradas. Capturas 1440/390, claro/escuro, em
  `assets-privados/admin-trilha-alvo-encerrado-20261020/`.
- [x] 20/10/2026 — **Monitoramentos, um por alvo, com início e encerramento.** Bloco novo acima
  das verificações (que viraram "Verificações do monitoramento"): situação, conta, alvo (tipo e
  fonte de legenda; parte com tribunal e grau), início, encerramento e verificações. **Em
  monitoramento primeiro**, depois pausados e encerrados; dentro do grupo, o mais recente. Lê as
  tabelas de origem (`TrilhaMonitoramentoService::monitoramentos`), não as verificações: processo
  ativado (`monitorado_desde`, a última ativação), vigilâncias e OABs vivas, mais as OABs removidas,
  que só existem em `monitoramento_encerramentos` (tabela nova, gravada ao remover OAB e cancelar
  vigilância). Placar do recorte (em monitoramento/pausados/encerrados) saiu do histórico e veio
  para cá. Período = monitoramento de pé em algum momento do intervalo. Vigilância cancelada antes
  de 20/10/2026 sem prova no log de atividade sai com fim aproximado (`≈`, última alteração).
  Prod no dia: 43 em monitoramento, 1 pausado, 22 encerrados; OAB 11555/SP 30/09 04:48 → 20/10 11:23.

- [x] 18/10/2026 — **Dinheiro da trilha é só de cliente**, mesma regra do `/app/admin`:
  `AuditoriaReceitaService::usuariosInternos()` (`is_admin` ou e-mail no domínio próprio) mais
  `origem = smoke`, pelo DONO do lote. Custo, cobrado, bônus, receita e margem da faixa excluem
  esses lotes; o custo deles aparece à parte como **uso interno**, e a linha interna mostra
  "conta interna" no lugar da margem. Contagens seguem com tudo. Medido em prod: margem R$ 43,04
  → R$ 237,51; 438 lotes internos com R$ 194,47 de provedor saíram da conta.

- [x] 18/10/2026 — Pedido de documento ainda aberto aparece como **Aguardando emissão** no
  cabeçalho, fonte, contagem e filtro da trilha. Lote fecha no protocolo; isso não prova entrega.
  Estado do pedido é lido por lote/alvo/fonte, incluindo chave comercial/direta, sem alterar
  o status persistido do lote, débito ou acompanhamento. Após PDF arquivado, desfecho volta ao
  resultado final; bloco legado `EM_EMISSAO` sem pedido também fica pendente. Duração curta
  do lote é rotulada como tempo de envio. Conferido no pedido real989 por leitura.

Log18/10/2026 — Corrigida a conclusão prematura na trilha administrativa; testes de filtro,
transição e regressão, com revisão desktop/celular claro/escuro, sem emissão ou chamada paga.
Validação:59 testes/263 asserções em banco exclusivo, Pint e4 cenas Chromium em1440/390 px,
claro/escuro com alternância real e expansão das fontes; sem overflow ou erroJS.

- [x] 2026-10-15 — Origem explícita `suporte` aparece como “Suporte”, compartilhada com o histórico do cliente. Pedido #971 reconciliado de origem vazia para suporte pela evidência da execução assistida; pedidos de API preservam `api`, sem alterar preço ou documento.

Log: 15/10/2026 — Identificação do pedido assistido corrigida. Motor sincroniza a entrega com o bloco direto do mesmo protocolo, eliminando o “Em emissão” residual do lote #971. Testes de origem/entrega e Pint aprovados; oito cenários Chromium em 1440/390 px, claro/escuro, sem overflow, com HTML real e rede externa bloqueada. Capturas locais em `/tmp/suporte-visual/`.

Em `/app/admin/consultas?user={id}`, o filtro reúne lotes da conta própria e os executados pelo usuário em outras contas. A autoria vem de `credit_transactions.actor_user_id` ligado ao lote ou do evento `consulta_criada` em `account_activity_logs`. Não depende do vínculo atual na equipe, nem atribui ao membro todas as consultas dos colegas.

**Desfecho `sem emissão · estornado` (azul, 2026-10-15):** a origem respondeu sobre o alvo, não havia o
que emitir e o valor voltou ao cliente (TJRJ pedida há menos de 30 dias, matrícula já pedida no
ONR, TJRS "não fornecido por meio eletrônico", TJTO requerimento manual, CNDT documento recusado).
O CRF FGTS sem empregador saiu desta lista em 2026-10-15: é resposta cobrada (`SEM_REGISTRO`), porque
a CAIXA respondeu sobre o alvo. Regra do dono: estorna quando não há veredito; cobra quando há.
O job grava `fatal` só para estornar e marca
`_fontes_erro.{fonte}.origem_respondeu` em duas situações: bloqueio reembolsável
(`FonteBloqueioReembolsavel`) ou `fatal` cujo provider declarou `origemRespondeu: true`. A trilha
lê a marca antes do status. Sem ela, o lote #951 aparecia "falha permanente" numa consulta que
funcionou. "Falha permanente" fica para o que quebrou — inclusive o `403` da SEFAZ-MG, de causa
desconhecida, que o provider de propósito não declara como resposta.

**Mensagem por fonte (2026-10-15):** `_fontes_erro.{fonte}.mensagem` guarda o recado de cada fonte.
`consulta_resultados.error_message` é uma coluna só por alvo (fica com a última que falhou): no
lote #949 a CND Federal exibia o texto do CRF FGTS. A trilha lê a mensagem da fonte, depois a do
bloco, e só usa a coluna do alvo quando ele tem uma falha — com mais, mostra nada em vez de errado.

**O seletor lista TODA pessoa do sistema (2026-09-12), agrupada pela conta dela, com o dono marcado
`★` e a contagem de lotes ao lado — inclusive `(0)`.** Antes ele era montado a partir da evidência,
então assento que nunca consultou não existia na tela; para o operador, "não aparece" é
indistinguível de "não usou" e de "a trilha quebrou". Num escritório com 12 logins em 2 contas,
8 sumiam do seletor. Zero é resposta; ausência não é. Fonte: `usuariosDaTrilha()`, com `LEFT JOIN`
nos dois lados (pessoa sem conta e pessoa sem lote continuam listadas).

**O alvo do clique é que diz o recorte** — não existe um segundo campo "Mostrar". A linha da CONTA
aplica `escopo=conta`; a de uma pessoa aplica `escopo=pessoa`:

| `escopo` | O que aparece |
|---|---|
| `conta` (padrão) | Tudo que a CONTA consumiu — dono e assentos juntos —, mais o que a pessoa executou em conta de terceiro |
| `pessoa` | Só o que ela mesma pediu; no DONO entram também os lotes sem nenhum registro de autoria, que é dele que o dinheiro saiu |

Conta inteira é o padrão porque o lote é sempre cobrado do dono e executado por qualquer assento.

**Desenho do seletor** (`_seletor-pessoa.blade.php`): popover no idioma `data-pop` do app, com busca
por nome/e-mail/conta, contas ordenadas por USO (25 contas, a maioria de uma pessoa — em ordem
alfabética os escritórios ficavam no meio delas) e assentos indentados sob o dono. A contagem do
dono leva o rótulo **"na conta"**, e só quando há assentos: sem ele, a Mariana aparecia com 8 ao
lado do nome numa conta em que o uso próprio dela é **zero**. Assento sem consulta mostra `—`, não
some. Escolher uma linha já aplica o filtro, levando fonte, período e busca que estavam na tela.

**Celular (2026-09-12).** O painel ocupa a largura toda da barra abaixo de 768px, a linha volta a
44px em `(pointer: coarse)` e o card do pedido deixa de repetir a conta: o e-mail do titular, o
rótulo "Conta responsável" e o e-mail do executor ficam só no desktop. Eram 4 linhas iguais em
todo card — o card caiu de **305px para 240px** num viewport de 390. **Desde 2026-09-27** a coluna
inteira troca, no celular, por uma frase só (`.trilha-quem`, acima do alvo). Desde **20/10/2026**,
"Consultado por **executor** · na conta de dono" aparece somente para executor diferente do
titular; nos demais casos, inclusive autoria ausente na API, aparece apenas a conta responsável.

🔴 **Hidden não conta como filtro por padrão** — `_token`, `page` e `tab_id` não são filtro —, e o
seletor guarda a pessoa escolhida exatamente num hidden. O acordeão do celular passou a mostrar só
"Filtros", sem número, com a lista já recortada. Quem é filtro agora se declara com `data-filtro`
(`public/js/mobile-filters.js`), e `user` e `lote` levam o atributo. Contrato travado nos dois
lados: `tests/Frontend/mobile-filters-contagem.test.mjs` (4 casos, `node`) e a guarda de fiação em
`TrilhaUsuariosEEscopoTest`.

### Três pernas de autoria

| Perna | Cobre | Desde |
|---|---|---|
| `credit_transactions.actor_user_id` + `source_id` do lote | toda consulta PAGA | 2026-09-12 (a amarra do débito) |
| `account_activity_logs.acao = 'consulta_criada'` | toda consulta, paga ou grátis | 2026-09-09 |
| `pagina_vista` em `/app/consulta/lote/{id}` até **5s** depois de o lote nascer | a consulta GRÁTIS antiga, que não deixa débito | retroativo |

🔴 A terceira existe porque consulta grátis anterior a 2026-09-09 não tinha rastro legível nenhum:
o lote caía no dono por descarte e a tela dizia que o titular consultou quando foi um assento (lote
#535 — quem executou foi a Cecília, e a trilha respondia "Mariana"). O caminho carrega o ID, então
não há adivinhação de lote; o que precisa de trava é o tempo, porque abrir o lote de um colega meia
hora depois é leitura, não autoria. Cinco segundos é o redirect do `executar` e nada mais — em
produção recuperou 31 lotes, nenhum com dois atores.

A tela identifica a conta responsável e os executores, com o mesmo recorte nos lotes, fontes, resumo e pedidos em andamento. Consultas novas registram autoria mesmo sem débito; histórico antigo só identifica executor quando existe evidência persistida. Testes em `AdminTrilhaConsultasTest` cobrem autoria compartilhada, contagem sem duplicação e saída da equipe.

🔴 **A perna do ledger esteve MORTA até 2026-09-12, e o filtro não listava assento nenhum.** O débito
sai antes de o lote existir (o lote é o comprovante do que foi cobrado), então `source_type`/`source_id`
ficavam nulos e o `JOIN` de autoria nunca casava; a outra perna, o log `consulta_criada`, só existe
desde 2026-09-09. Na prática o filtro mostrava só donos de conta: 11 consultas de 3 assentos das contas
35 e 37 estavam invisíveis, e o operador concluía que ninguém da equipe tinha consultado. Hoje os cinco
pontos que abrem `ConsultaLote` chamam `SaldoService::vincularOrigem()` logo depois do `create()`, e o
histórico foi reconciliado por `saldo:vincular-debitos-orfaos` (157 débitos, 28 estornos). Quem for
ampliar a trilha: **teste que monta a linha do ledger na mão não prova nada aqui** — foi exatamente o
que deixou o defeito passar. Exercitar o serviço que cobra (`ExecutarLoteAvulsoService`,
`ClearanceLoteService`) é o que pega.

### Auditoria dos cards de dinheiro (2026-09-12)

`MRR de clientes` e `Receita aprovada` são clicáveis e abrem um `x-modal-painel` que lista, linha por
linha, de onde vem cada real. Autoridade única: **`App\Services\Admin\AuditoriaReceitaService`** —
`AdminAnalyticsService` delega o MRR a ela, então o número grande e a lista que o explica não têm como
divergir. Os dois modais vão **renderizados na própria página** (sem rota nem `fetch`): são poucas
linhas, e assim a auditoria não depende de JS-file, que o nginx serve com 1h de cache.

**O MRR antigo somava `toda assinatura ativa × preço de tabela`** e chamava isso de receita. Em
2026-09-12, das 6 assinaturas ativas em produção, o card mostrava R$ 9.799 — dos quais R$ 6.000 eram
as duas contas de operador e R$ 799 a conta de demonstração do `VideoDemoSeeder`. Nenhuma das 6 tinha
`mp_preapproval_id`: o valor inteiro era concessão de admin, sem cobrança recorrente por trás.

Regra atual, na ordem (a **primeira** que casar ganha, para nada ser contado duas vezes):

| Classe | Entra no card? | Critério |
|---|---|---|
| `interna` | não | `is_admin`, ou e-mail no domínio próprio (`Marca::dominio()`) |
| `vencida` | não | `renova_em` no passado; no plano `personalizado`, `acordo_personalizado.termina_em` no passado |
| `sem_pagamento` | não | trial ativo, cortesia ou concessão sem pagamento aprovado de assinatura vinculado à mesma conta/plano e posterior ao início vigente |
| `cliente` | **sim** | assinatura vigente e pagamento confirmado; valor do último pagamento, nunca preço de tabela presumido |

- **Ciclo anual entra dividido por 12**, usando o valor efetivamente pago. O preço do acordo ou
  catálogo aparece apenas como referência nas linhas excluídas. Recarga não comprova assinatura paga.
- 🔴 **Add-on NUNCA soma.** Assento extra e pacote de espaço são debitados do saldo pré-pago em R$,
  não do preapproval (ver docblock do `AddonService`): o dinheiro deles já entrou no painel como
  recarga aprovada, e somar aqui contaria o mesmo real duas vezes na mesma tela.
- **Nada rebaixa plano pago sozinho** — `assinatura:expirar-personalizados` só alcança o
  `personalizado`. Por isso o grupo `vencida` existe: ele é a fila de "cancelar ou renovar", e sem
  esse corte a assinatura vencida somaria no MRR para sempre.
- `contagem` e `contagem_pagante` contam somente assinaturas com pagamento confirmado. Admins
  têm valor zero inclusive no grupo de auditoria; seus valores não compõem nenhum total financeiro.
- Sinais por linha não afetam soma alguma: `Sem cobrança recorrente vinculada a gateway`,
  `Mensalidade não informada no acordo`, `Acordo sem mensalidade (cortesia administrativa)` e os add-ons.

O MRR é **fotografia de agora** e ignora o filtro de período da página, de propósito. A receita
aprovada respeita o filtro e mostra o acumulado ao lado, com o `mp_payment_id` de cada pagamento —
é ele, não o id local, que fecha a conferência com o gateway (Mercado Pago ou Asaas).

**Correção de 18/10/2026:** recargas vendidas vêm dos pagamentos aprovados de tipo
`avulso|recarga|auto_topup`, pelo valor em reais, excluindo admins. `purchase` no ledger não é
prova de venda: havia R$250 promocionais sem pagamento e R$750 de concessão de assinatura na soma
de R$2.950. Somente R$1.950 eram recargas aprovadas; receita bruta acumulada R$2.247 inclui também
assinatura aprovada de R$297. R$699 contratados do Brasil Salomão não tinham pagamento e saíram do
MRR. Lange Conti e Grupo Utam também sem pagamento vinculado, fora do indicador; nenhuma condição
de acesso foi alterada. Conferência em transação somente leitura, sem consulta a gateway.

Saldo agregado: soma `users.credits` de responsáveis não-admin por `EXISTS accounts`, excluindo
pessoas cujo vínculo é assento de outro responsável, inclusive quando há conta própria legada.
Não faz JOIN multiplicador por membros. Consumo e conversão financeira também excluem admins;
conversão exige pagamento aprovado, não concessão `purchase`. Testes semânticos em
`AdminIndicadoresFinanceirosTest`, `AdminAnalyticsServiceTest` e `AuditoriaReceitaTest`.

### Bases locais (2026-09-25)

`/app/admin/bases-locais` (Sistema → Bases locais) mostra as três bases públicas carregadas no banco
`rfb` — **Dívida Ativa (PGFN)**, **Sócios (Receita)**, **Contatos do CNPJ (Receita)** — com versão
publicada, versão mais nova na origem (cache de 1 h), linhas, tamanho, próxima execução, a última
carga (erro em vermelho) e as 5 anteriores. Nasceu porque as cargas da Receita de 2026-09-15
falharam no download e a produção seguiu servindo sócios de 07/2026 sem ninguém saber.

- **O botão só grava um PEDIDO** (`PedidosCarga`, no cache `database`). Quem executa é
  `bases:atender-pedidos`, a cada minuto no **scheduler** (`runInBackground`, `withoutOverlapping`):
  a carga da PGFN leva ~17 min, e o worker mata job aos 10 e a fila reentrega aos ~16. O pedido sai
  do cache ANTES de rodar — carga que cai não se repete sozinha.
- **Agenda única:** `App\Support\AgendaCargas` guarda os cron das três cargas; `routes/console.php`
  e o painel leem dali (em request web o scheduler não é carregado, então não dá para perguntar a
  ele). Horário no fuso do scheduler (UTC), exibido em São Paulo.
- Leitura do estado sem tabela nova: ledger (`pgfn_carga`/`rfb_carga`) + dependência da view no
  catálogo do Postgres. Código: `App\Services\BasesLocais\{PainelBasesLocais,PedidosCarga}`.

## Kanban de desenvolvimento
`/app/admin/pendencias` organiza tarefas compartilhadas em Backlog (`aberta`),
Em desenvolvimento (`em_desenvolvimento`), Em revisão (`em_revisao`) e Concluído
(`resolvida`). Arrastar ou usar o seletor salva via PATCH sem recarregar; busca por título/contexto
e filtro de vencidas funcionam no quadro inteiro. Criação, edição de critérios de aceite,
lembrete e exclusão permanecem disponíveis. Todas as concluídas são exibidas.
Não há ordenação manual dentro das colunas: a carga prioriza lembretes vencidos.
Concluir registra autor/data; sair de Concluído limpa esses campos. Etapas intermediárias
contam como abertas nos indicadores e lembretes. Usa a coluna status existente, sem migration.

## Gaps / Plano de fases
- [x] Gerenciar acordos por conta: regras por fonte, prazo exato, benefícios, limites e Cenprot.
- [x] Incluir consultas executadas em contas compartilhadas na trilha do usuário, com conta responsável e executor identificados.
- [x] Transformar pendências em Kanban com quatro etapas, movimentação persistente, edição, busca e filtro de vencidas.
- [x] Tornar toda a area `/app/admin/*` utilizavel em celulares: subnavegacao rolavel, formularios sem zoom no iOS, tabelas em cards, acoes empilhadas e modais adaptados ao viewport.
- [x] Padronizar largura das views admin, alinhando Comercial, Detalhe de usuario e Auditoria ao mesmo comportamento visual das demais abas (era `max-w-7xl`; desde 2026-08-16 e a sidebar retratil, `w-full`).
- [x] Redesenhar o detalhe de usuario em `/app/admin/usuarios/{id}` como cockpit operacional: conta/acesso, financeiro, uso, acoes controladas e auditoria.
- [x] Melhorar `/app/admin/pendencias` com lista priorizada, formulario lateral e resolvidas escaneaveis.
- [x] Adicionar Mensageria / E-mail ao catalogo de status em `/app/admin/integracoes` (hoje `/app/admin/fontes`) ([task](integracoes-mensageria-email.md)).
- [x] Transformar `/app/admin/usuarios` em CRUD operacional: criar usuario, editar perfil/acesso, alterar assinatura/plano, ajustar trial, anonimizar conta preservando dados fiscais e gerenciar usuario existente por modal rapido na listagem.
- [x] Melhorar a confirmação de exclusão/anonimização de usuário com modal contextual, resumo de impactos e confirmação explícita por `ANONIMIZAR`.
- [x] Adicionar monitoramento de armazenamento em `/app/admin/armazenamento`, separando saúde física da VPS e quota lógica por conta ([task](armazenamento.md)).
- [x] Transformar `/app/admin` em uma visão geral simples e útil, com KPIs executivos,
  alertas operacionais acionáveis e resumos comercial/de uso ([task](dashboard-visao-geral.md)).
- [x] Reorganizar o console: 13 abas planas → 6 grupos com subaba, Fontes absorve Integrações,
  Visão Geral vira fila de trabalho, quarentena filtra ruído e rótulos convergem
  ([task](reorganizacao-console.md)).

## Testes
Kanban: 19 testes / 72 asserções em `AdminPendenciaHttpTest` e `AdminPendenciaModelTest` cobrem etapas, conclusão/reabertura, validação, autorização e renderização SPA. Demais alterações visuais: Validacao recomendada: navegar por `/app/admin`, `/app/admin/usuarios`, `/app/admin/comercial`, `/app/admin/auditoria`, `/app/admin/pendencias` e `/app/admin/fontes` e comparar largura/espacamento. (`/app/admin/integracoes` redireciona para `/app/admin/fontes` desde 2026-08-10.)

Responsividade: validar em 320 px, 375 px e 768 px; confirmar ausencia de rolagem horizontal da pagina, acesso a todas as abas da subnav, campos e botoes com area de toque adequada, tabelas legiveis como cards e modais contidos na altura visivel.

Detalhe de usuario: validar `/app/admin/usuarios/{id}` com usuario comum, admin, bloqueado, com e sem pagamentos/atividade. Testes focados em `tests/Feature/Admin/AdminUsuariosHttpTest.php`, `tests/Feature/Admin/AdminUsuariosServiceTest.php` e `tests/Feature/Admin/AdminUsuarioShowAcoesTest.php`.

CRUD de usuarios: validar criacao por admin, edicao de dados cadastrais, troca de plano/assinatura, ajuste de trial, bloqueio contra auto-exclusao e trilha em `admin_action_logs`.

Armazenamento: validar leitura física do volume local, faixas 70/85 e paridade do uso por conta com `/app/arquivos`. Testes focados em `tests/Feature/Admin/AdminArmazenamentoTest.php`.

Visão geral: validar filtros de período, KPIs, saúde de disco, pendências e integrações,
além dos links para as telas responsáveis. Testes focados em
`tests/Feature/Admin/AdminAnalyticsServiceTest.php` e `tests/Feature/Admin/AdminConsoleHttpTest.php`.

Auditoria de MRR e receita: 14 testes / 53 asserções em `tests/Feature/Admin/AuditoriaReceitaTest.php`
cobrem exclusão de conta interna e vencida, precedência entre as duas, anual ÷ 12, mensalidade do
acordo, cortesia a R$ 0, add-on fora da soma, recorte de período da receita e os dois modais no HTML.

## Decisoes ja tomadas
- 2026-09-11 - A trilha DIZ quando uma fonte foi re-executada (`consultas:backfill-fonte`), com a hora, o status que ela tinha antes e o motivo, e soma as chamadas pagas da mesma fonte no pedido ("R$ 0,48 · 2 chamadas"). Medido no lote 622: sem isso a linha da CEAT se apresentava como uma consulta que deu certo as 23:55, escondendo o `607` de R$ 0,24 das 13:34, o estorno ao cliente e a segunda chamada paga por nos. O sinal sai de `_fontes_meta.<fonte>.backfill`, que o comando ja gravava e ninguem lia. A coluna Codigo mostra a SEQUENCIA das chamadas (`607 → 200`, em ambar): vem do ledger, agregada na ordem do relogio, e do `backfill.codigo_anterior`, que o comando le ANTES de apagar `_fontes_erro` — senao o codigo que falhou morria exatamente quando a pergunta nasce.
- 2026-08-16 - O container padrao das views admin autenticadas e `w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8` (era `max-w-7xl mx-auto ...` desde 2026-07-08): com a sidebar retratil, o espaco que o rail devolve tem que virar conteudo. O que `/app/admin/comercial` fazia sozinho desde 2026-07-15 virou a regra. **Exceção:** formulario de coluna unica continua centrado — `planos-editar` (`4xl`; a barra fixa de salvar é `position: fixed`, logo centrada na viewport — fica ~32px à esquerda do form, desalinhamento conhecido e pré-existente), `usuarios/edit` (`5xl`), `usuarios/create` (`7xl`), `kits-editar` (`3xl`).
- 2026-07-08 - O detalhe de usuario continua sem migrations e sem novas rotas; metricas novas sao derivadas no `AdminUsuariosService` e acoes sensiveis permanecem na pagina com confirmacao.
- 2026-07-10 - Exclusao admin de usuario deve seguir o padrao LGPD do projeto: anonimizar PII e bloquear login, preservando dados fiscais e trilhas.
- 2026-07-10 - Alteracao de plano pelo admin atua em `account_subscriptions` local e nao sincroniza Mercado Pago; quando a cobranca real existir, o operador deve ajustar o MP separadamente.
- 2026-07-10 - A exclusao/anonimizacao admin usa modal contextual no front, mas a garantia de seguranca continua no backend: motivo obrigatorio e `confirmacao=ANONIMIZAR`.
- 2026-07-13 - O painel de armazenamento mantém duas métricas explicitamente separadas: disco físico inteiro da VPS e consumo lógico da quota por conta. Alertas são visuais em 70%/85%, sem histórico ou notificação automática.
- 2026-07-13 - A visão geral admin é um cockpit de leitura e decisão: sem gráficos,
  com período aplicado somente às métricas temporais e atalhos para cada problema operacional.

## Decisoes em aberto
Implementação e homologação pendentes; executar a [spec](redesign-implementacao-revisao.md).
Conjunto visual definido, com verificação dos contratos reais antes de cada alteração.

## Log de progresso

- 2026-12-01 — Provedores: cartões IPRoyal leem tráfego residencial, carteira e validade do ISP pela API (`IproyalApi`); aviso de "data registrada passou" separado do bloqueio real. Ver `docs/plataforma/egresso-e-proxies.md`.

- 2026-11-18 — Ficha do usuário: profissão (rótulo da persona) e versão aceita de Termos/Privacidade no topo; bloco "Perfil de cadastro" ganhou nome completo, CPF formatado, telefone, e-mail com confirmação, data de cadastro, marketing e, por documento, versão + data + IP do último aceite (de `consent_logs`) contra a vigente. Novo controle "Clara (assistente IA)" libera/retira a conta da lista de piloto. Teste em `tests/Feature/Assistente/UsoRealAdminTest.php`; visual 1440/390 claro/escuro. ⚠️ As datas da ficha (`$fmtDataHora`) saem em UTC, sem converter para São Paulo — dívida anterior, não corrigida aqui.

- 2026-10-20 — Revisada a categorização dos tempos: síncronas com processamento único; entrega diferida, Pesquisa Prévia e assistência com etapas correspondentes ao ciclo real, respeitando filtros.

- 2026-10-20 — Corrigidos fuso da trilha, tempos independentes de protocolo/resultado/repasse e autoria redundante/desconhecida; validação isolada registrada na seção da trilha.

- 2026-10-20 — Admin sem plantão: `users.avisos_admin_email = false` tira o e-mail dos avisos `*Admin` sem tirar o console (porta em `User::routeNotificationForMail`, chave na edição do usuário). Santiago e João ficam sem e-mail; só o Felipe recebe. Teste em `AvisosAdminEmailTest`.

- 2026-10-18 — Resumo da operação no WhatsApp: conta interna pela regra canônica (`usuariosInternos()`); a demonstração no domínio próprio deixou de contar como cliente.

- 2026-10-18 — Trilha de consultas: faixa de dinheiro sem contas internas (regra canônica do `AuditoriaReceitaService`); uso interno separado. Teste em `AdminTrilhaConsultasTest`.

- 2026-10-18 — Escrita [spec de implementação e revisão integral](redesign-implementacao-revisao.md): sete áreas, inventário real, E2E com Laravel/banco isolado e revisão headless desktop/mobile claro/escuro; execução ainda pendente.

- 2026-10-18 — Usuário aprovou Central/Contas híbrida/Operação fila-detalhe; imagens escolhidas renomeadas 01-central/02-contas/03-operacao, alternativas removidas e preparados conceitos das quatro áreas restantes.

- 2026-10-18 — Solicitado híbrido de Contas e pessoas: tabela de contas com painel lateral de contexto, titular/membros, saldo e trilha da conta; preparado conceito visual, sem implementação.

- 2026-10-18 — A pedido do usuário, removidas as imagens alternativas da Central; preservada somente a imagem 1, mantendo o requisito do atalho para a trilha e os exemplos de Contas e pessoas/Operação.

- 2026-10-18 — Usuário escolheu Central igual à imagem 1 com atalho para Trilha de consultas; preparados exemplos A/B de Contas e pessoas e Operação, sem alteração da interface de produção.

- 2026-10-18 — Revisão de rotas/navegação e estudo da nova central em quatro imagens: central do dia, ficha da conta, operação desktop/celular e alternativa por tarefas; proposta registrada acima, sem implementação ou homologação visual de interface.

- 2026-10-16 — [Resumo da operação no WhatsApp](#resumo-da-operação-no-whatsapp--16102026): diário 8h e semanal segunda 8h05; envio de teste do dia 15/10 feito; 4 testes.
- 2026-10-15 — Trilha de consultas: desfecho `sem emissão · estornado` para estorno por resposta da origem (marca `origem_respondeu` em `_fontes_erro`); 7 linhas antigas do CRF FGTS marcadas e 4 com código 200 → 620.
- 2026-10-15 — Trilha: "sem emissão" vale para todo `fatal` com `origemRespondeu` do provider (3 linhas antigas TJRS/TJTO marcadas); mensagem guardada por fonte em `_fontes_erro`, sem vazar a de outra fonte do mesmo alvo.
- 2026-10-08 — Acordo personalizado ganhou a marca "Preço de custo inclui imposto e taxa" (`custo_com_impostos`): a fonte paga sai a `custo ÷ (1 − advocacia.custo_impostos_taxas_pct)` (15% hoje, +17,6%), o ponto de equilíbrio; custo zero segue grátis e o emolumento de cartório segue puro. Uma regra só em `AcordoComercial::regra()` (campo `fator`). Aplicada no acordo do Brasil Salomão (#553), que saiu de cortesia. Testes em `tests/Feature/Entitlements/AcordoComercialTest.php`.
- 2026-10-07 — Admin → Fontes informa custo próprio SIGEF, captcha USD e base ao custo separados da venda. Campos e máscaras ampliados no card; revisão claro/escuro desktop/celular.

- 2026-10-04 — Felipe recebeu Comercial por troca administrativa auditada; saldo mensal legado R$ 750 passou a zero sem alterar o saldo disponível. Cinco acordos personalizados vigentes herdaram cotas e assentos do Comercial, mantendo nomes e regras próprias.
- 2026-10-04 — Admin de planos separa os cinco tiers vendáveis dos registros internos/históricos, bloqueia edição direta destes e preserva as quatro cotas ao salvar; 11 testes focados passaram.
- 2026-10-01 — Melhorada a legibilidade do console e das abas administrativas com a mesma escala do menu do produto.

- 2026-09-30 — Trilha (`/app/admin/consultas`, lotes e "em andamento") e histórico do usuário (`/app/consulta/historico`, coluna Produto) dizem **de qual tela saiu o pedido**: Consultas, Investigação, Processos, Patrimônio, Cadastros, Monitoramento de CNPJ, Clearance, API ou Monitoramento automático. Grava em `consulta_lotes.origem` (código de `App\Support\TelaOrigemConsulta`, tela lida do `Referer`); lote antigo cai em "tela não registrada" (admin) / "Manual" (usuário). Teste: `TelaOrigemConsultaTest`.
- 2026-09-30 — Comercial → **Bônus de qualificação** (`/app/admin/qualificacoes`): fila das respostas do formulário `/app/ganhe-saldo`, prioridade para quem decide e quer decidir este mês, aviso de cadastro com mesmo telefone/CPF/documento, link do WhatsApp, triagem (reunião · WhatsApp · negado) e conclusão com valor até o teto. Ficha do usuário mostra o status do bônus. Spec: [`../bonus-qualificacao.md`](../bonus-qualificacao.md).

- 2026-09-28 — Trilha: fonte com partes (TRF1–TRF5 da Certidão Unificada do CJF) mostra "n de 5 emitidas" + chip por TRF; `200` com região não emitida vira desfecho `parcial` (âmbar), também no cabeçalho do lote. O código é da CHAMADA, não da certidão (lote 782).

- 2026-09-27 — `/app/admin/consultas`: **margem sai da RECEITA, não do cobrado.** Consulta paga com trial, ajuste do admin ou saldo do plano não trouxe dinheiro, e a tela mostrava lucro nela. Receita = só o que entrou pelo Mercado Pago; o resto aparece como selo `bônus` no lote e KPI no resumo, e lote pago com bônus tem margem = −custo (o que o bônus custou). Lote cobrado sem débito rateado no ledger fica "receita não medida" e é contado no aviso do resumo. O lote de monitoramento de CNPJ é medido pelo débito da `MonitoramentoConsulta` (via `consulta_lote_id`) — eram 19 dos 20 "não medidos" em prod; depois disso, zero. Base: `credit_transactions.valor_promocional` (ver `docs/plataforma/schema.md`). Testes: `AdminTrilhaConsultasTest`, `SaldoPromocionalTest`, `RateioPromocionalTest`.
- 2026-09-27 — `/app/admin/consultas` no celular: o card agora diz **quem consultou** numa frase logo abaixo do número e acima do alvo — "Consultado por **Cecília** · na conta de Mariana". Antes a linha era "Pedido por <dono>" em 13px cinza, e o executor sumia quando era o dono: o nome à vista era o da CONTA, não o de quem clicou. "Na conta de" só aparece quando a conta é de outra pessoa; sem autoria registrada o card diz "Autor não registrado" em vez de promover o dono. Desktop inalterado. Teste: `AdminTrilhaConsultasTest` ("no card do celular diz QUEM consultou").
- 2026-09-25 — `/app/admin/usuarios`: coluna Plano mostra a data sob o chip — `expira dd/mm/aaaa · N dias` para trial e acordo personalizado (âmbar na última semana), `renova` para assinatura paga; Gratuito sem data. Resolvida do DONO em `AdminUsuariosService::planoExibido()`, então o assento herda a do acordo.
- 2026-09-24 — `/app/admin/consultas` no celular: um card por pedido sem a moldura em volta (era card dentro de card), status como selo colado ao número, documento no lugar do "—" quando o alvo não tem nome, "Executor" oculto quando é o próprio dono, dinheiro numa linha e resumo em 3 blocos; no card de fonte, data e custo não se sobrepõem mais e o código não quebra. CSS local em `.trilha-pagina` (sem `npm run build`). Página inicial em 390px: 6.725 → 5.772px de rolagem. Desktop inalterado.
- 2026-09-24 — `/app/admin/fontes` redesenhada (só a view; controller e rotas intactos): tiles do Panorama viram filtro, busca por nome/chave (sem acento) + família numa barra fixa abaixo da topbar (só md+), linha em grade Fonte · Venda · Origem com cor só no ponto de status e nos alertas, edição em 2 colunas (comercial × disponibilidade) que empilha no celular, e a linha salva reabre sozinha depois do redirect (`sessionStorage`). CSS local em tokens `--ui-*`, tema escuro coberto. Mesmo dia: o form de cada fonte virou partial (`admin/partials/fonte-edicao`) servido por `GET /app/admin/fontes/{chave}/edicao` na 1ª abertura da linha; só a fonte com problema (que já nasce aberta) vem inline. Índice caiu de ~4 MB para ~0,9 MB de HTML.
- 2026-09-28 — IPRoyal residencial (por GB, com consumo medido) e ISP (IP fixo) no painel de assinaturas; mobile fora (sem consumidor).
- 2026-09-14 — Assinatura de provedor entrou no painel de caixa: bot do Telegram (R$ 40/30 dias) com data de corte, lembrete diário e registro de pagamento que destrava as fontes. O aviso de "plano expirado" da origem passou a travar a venda e avisar, em vez de estornar em silêncio (lote 629).
- 2026-09-12 — MRR auditável: regra movida para `AuditoriaReceitaService`, conta interna/vencida fora do card (R$ 9.799 → R$ 3.000 em produção) e modal de detalhamento em cada card de dinheiro.
- 2026-09-11 — Console `/app/admin/acordos` (lista, concessão e nome próprio do acordo) e cortesia
  que para no emolumento de cartório. Plano `personalizado` seedado em produção pela primeira vez.
- 2026-09-10 — Gestão de acordos comerciais por conta com preço de custo, cortesia, preço fixo, benefícios e vigência auditada.
- 2026-09-09 — Trilha por dono ou executor histórico, incluindo contas compartilhadas e consultas sem débito; filtro, resumo, paginação e pedidos em andamento consistentes.
- 2026-09-09 — Trial Corporativo: extensão pela data de expiração sem limite de duração ou novo saldo, inclusive saldo zerado; campos monetários aceitam centavos.
- 2026-09-05 — Pendências convertidas em Kanban de desenvolvimento; etapas persistentes, edição, busca, filtro de vencidas e alternativa acessível ao arrastar.
- 2026-07-15 - Comercial deixou o card central `max-w-5xl`, passou a largura total e ganhou bloco DANFE único com comparação padrão × valor em uso; 9 testes / 22 asserções verdes. Detalhe em [`comercial-full-width.md`](comercial-full-width.md).
- 2026-07-13 - `/app/admin` redesenhado no padrão DANFE Modernizado: quatro KPIs,
  operação agora (disco, pendências e integrações), comercial/conversão e uso do produto;
  ApexCharts removido. 14 testes focados / 75 asserções verdes junto ao armazenamento.
- 2026-07-13 - `/app/admin/armazenamento` implementado com saúde do disco, espaço livre, uso lógico agregado e tabela pesquisável por conta; detalhe em [`armazenamento.md`](armazenamento.md).
- 2026-07-10 - Adaptacao mobile transversal concluida em `/app/admin/*`: subnav horizontal com alvos de toque, inputs de 16 px/44 px no mobile, planos e auditoria em cards, grids responsivos, acoes full-width, modais limitados por `100dvh` e barra fixa de edicao com safe area. Build Vite, compilacao Blade e 49 testes focados do admin passaram.
- 2026-07-10 - Cards de `/app/admin/usuarios` refinados para celular: identidade ganhou cabecalho proprio, dados operacionais foram organizados em grade compacta de duas colunas, acoes ficaram lado a lado e o modal rapido passou a ocupar corretamente a largura util com rodape reduzido.
- 2026-07-10 - CRUD operacional de usuarios entregue: create/edit, assinatura/plano local, trial, anonimização LGPD, logs administrativos e testes focados adicionados. A listagem ganhou modal rapido ao clicar no nome/gerenciar para alterar plano e saldo de usuarios existentes sem sair da tela.
- 2026-07-10 - Confirmacao nativa de exclusao substituida por modal contextual reutilizavel em `_delete_zone.blade.php`, com impactos separados entre alterado/preservado e botao final bloqueado ate `ANONIMIZAR`.
- 2026-07-08 - Comercial, Detalhe de usuario e Auditoria alinhadas ao container full-width admin.
- 2026-07-08 - Detalhe de usuario redesenhado com KPIs, blocos operacionais, painel de acoes controladas e empty states.
- 2026-07-08 - Corrigido erro 500 em `/app/admin/auditoria`: `AdminUsuarioAcaoController` restaurado e view de detalhe de usuario recriada.
- 2026-07-08 - Auditoria alinhada ao design das outras views admin: header padrao, descricao, nav e tabela com thead cinza/badge de acao.
- 2026-07-08 - Pendencias redesenhada com foco em vencidas, form lateral e lista de resolvidas. Cards de KPI removidos para reduzir ruido visual.
- 2026-07-08 - Iniciada inclusao de Mensageria / E-mail no catalogo de integracoes admin.
- 2026-07-08 - Mensageria / E-mail adicionada ao catalogo de integracoes e criada no banco como status Operacional.
- **2026-09-25** — Bases locais: painel `/app/admin/bases-locais` + pedido atendido pelo scheduler + `AgendaCargas` como agenda única. 7 testes (`tests/Feature/Admin/AdminBasesLocaisTest.php`).
- **2026-09-29** — `/app/admin/provedores`: tabela "CEAT por TRT — por onde sai agora" (caminho próprio × revenda, física e digital).

- 2026-10-08 — Acordos passam a editar cinco cotas próprias e carregar prévias Empresarial/Parceiro sem gravar no GET. Campos vazios herdam, zero remove incluso, campo ausente em integração antiga preserva. Mesmo endpoint e trilha administrativa; validação de formulário/testes e revisão visual em claro/escuro, desktop/celular.

### Log de 09/10/2026
- 2026-10-09 — Pedidos de trial em `/app/admin/qualificacoes`: formulário só solicita, aprovação manual libera7 dias de Empresarial e registra`trial_aprovar`; nenhum bônus.

- 2026-10-10 — [x] Frontend alinhado às taxas fixas API 5/10/15 e tela 15/20/25: admin sem desconto/isenção automática, regras compartilhadas de planos com valores de config, consumo sem promessa de faixa por volume, guia com trial de 7 dias aprovado sem saldo. 25 testes da tabela/admin e planos vigentes aprovados; suítes de admin geral e consumo aprovadas. Cinco expectativas antigas em PlanosViewTest divergem da oferta vigente (cotas, cards, armazenamento e API).

## Histórico: Teste TJGO — 11/10/2026

> Ferramenta retirada em 19/10/2026; os itens abaixo registram a implementação anterior.

- [x] Admin → Fontes → Teste TJGO, `/app/admin/tjgo`: consulta de página por OAB/documento com recorte padrão/arquivados. Restrição EnsureAdmin, POST/CSRF/throttle, sem importação automática/cobrança de cliente. Estimativa de despesas operacionais exibida; respostas sem hash/evidência.
- [x]49 testes/225 asserções admin/provider e Pint; formulário real revisado nos dois temas em desktop/celular com respostas sintéticas, layout completo não revisado nesse ensaio.

Log11/10/2026: teste interno TJGO liberado ao admin com paginação manual, resultados/JSON e isolamento do acervo; cobertura/contratos/provas somente na [memória do tribunal](../../provedores/tjgo/README.md).

- [x] 2026-10-12 — Usuário confirmou o formulário TJGO com resultados padrão e duas páginas de arquivados, grau/status preservados; relato registrado no ledger do tribunal. Sem nova consulta pelo agente ou alteração de UI/carteira.

- [x] 2026-10-13 — Teste TJGO: botão “Consultar todas as páginas” começa na1, acumula/deduplica por CNJ, progresso/custo estimado, Parar/Continuar e teto40. Intervalo mínimo11s entre inícios respeita throttle6/min. Falha preserva resultados; mudança de total pede reinício. Resultados somente enquanto tela aberta, sem importação.7 testes/29 asserções e ensaio de navegador com oito verificações funcionais, claro/escuro desktop/celular.

Log13/10/2026: consulta sequencial TJGO disponível ao admin em um clique; parada/retomada na mesma tela e limites conferidos, sem chamadas pagas durante validação.
