---
status: concluido
atualizado: 2026-12-21
owner: Felipe
tags: [produtos, monitoramento-processos, cnj, lote, pasta]
---

# Colar vários números CNJ — buscar e monitorar em lote, organizado em pasta

> Pedido do Felipe em 2026-10-21, a partir da carteira da Brasil Salomão (38 processos monitorados
> na conta 583, colados um a um). Desenho aprovado em conversa no mesmo dia. Parte 2 (planilha)
> fica para depois e reaproveita tudo daqui.
>
> Desde 24/10/2026 o andamento depois de confirmar mora numa tela própria, não no drawer:
> [colar-varios-cnj-acompanhamento.md](colar-varios-cnj-acompanhamento.md). No mesmo dia o drawer
> passou a conferir sozinho, com etiqueta por número, correção na linha, pasta existente e rascunho:
> [colar-varios-cnj-conferencia.md](colar-varios-cnj-conferencia.md) (o "Front" abaixo descreve a versão anterior).

## Por quê

O advogado junta a lista de processos do escritório num bloco de notas e hoje precisa colar
**um número por vez** no "Buscar e monitorar" de Processos, escolhendo pasta e frequência a cada
um. Com 40 processos isso é meia hora de cliques repetidos.

A segunda dor é a **pasta obrigatória**: todo usuário novo tropeça em cadastrar cliente e
participante antes de conseguir monitorar. Numa lista colada, o processo frequentemente nem tem
o cliente cadastrado como parte.

**Sucesso:** colar 40–100 números de uma vez, ver o que vai acontecer e quanto custa, confirmar
uma vez, e encontrar todos juntos no acervo sob um nome escolhido.

## O que é

1. **Entrada.** O usuário cola um texto livre com vários números (um por linha, ou separados por
   vírgula, ponto e vírgula ou espaço; com ou sem máscara; até 100 números distintos).
2. **Conferência, sem cobrar nada.** O sistema extrai os números, identifica o tribunal de cada um
   pelo próprio CNJ (`Processo::tribunalDoNumero`) e separa em quatro grupos:
   - **prontos para buscar** — tribunal atendido (`TribunalRouter::motivoNaoCobre` nulo);
   - **já no acervo** — já monitorados: não cobram, só entram na pasta; no acervo mas sem
     monitoramento: ligam o monitoramento (sem consulta inicial se já têm histórico, como o
     `ativar()` já faz);
   - **tribunal não atendido** — com o motivo de `motivoNaoCobre`;
   - **número com erro** — parece um CNJ digitado errado: de 18 a 22 dígitos, ou a máscara
     `NNNNNNN-DD.AAAA.J.TR.OOOO` com dígito verificador errado. CPF, CNPJ e telefone colados junto
     da lista são ignorados (revisão de 2026-10-21).
   Mostra o **custo total agora** (soma de `preco_inicial` por número, a mesma regra do
   `verificarCobertura`) e a **estimativa mensal**, ditos separados, como o lote por documento
   já faz.
3. **Escolhas do lote, uma vez só:**
   - **nome da pasta** (novo conceito, abaixo);
   - **cliente — opcional** (decisão desta conversa);
   - **frequência** — uma para o lote inteiro, padrão "Automático".
4. **Confirmar** dispara a busca e o monitoramento de todos numa execução só, com progresso por
   número na tela. No fim, todos estão no acervo e na pasta.

### Pasta de organização

Um **nome livre** que agrupa processos no acervo, por exemplo "Carteira escritório out/26".
É organização, não posse:

- **Cliente** continua dizendo *de quem* é o processo (e é o que permite a varredura agrupada por
  parte). **Pasta** diz *como o usuário quer ver*.
- No acervo, **Por pasta** lista os grupos; clicar mostra só os processos da pasta, com os filtros e
  a barra de seleção de sempre.
- Renomear e excluir, direto em cada linha da lista **Por pasta** (27/10/2026) ou no ⋯ da pasta
  aberta. **Excluir a pasta não exclui processo nem desliga monitoramento.**
- Desde 27/10/2026 o acervo **abre por pasta** quando a conta tem pasta (ver `acervo-por-cliente.md`).
- Processo que já está no acervo entra numa pasta pela tela **Sem pasta** (botão Pasta da linha, seleção
  ou "Adicionar os N"), sem precisar colar o número de novo (`POST /app/processos/pastas/adicionar`).
- Pertence à conta (mesmo `user_id` dono que `processos`), visível a todos os membros.

## Decisões tomadas

| Decisão | Origem |
|---|---|
| Colar até 100 números de uma vez; o sistema identifica o tribunal sozinho | Felipe |
| O que acontece com cada número é o mesmo "Buscar e monitorar" de hoje | Felipe |
| Resumo em quatro grupos + custo total antes de cobrar | Felipe aprovou |
| Pasta com nome livre para organizar o lote | Felipe |
| Cliente **opcional** na lista colada **e no modal de um número só** ("Buscar e monitorar") | Felipe |
| Total debitado na confirmação, estorno por número que falhar | Felipe |
| Planilha = mesmo fluxo, muda só a entrada — fase 2 | Felipe |
| Sugerir cliente pelo nome das partes e "criar cliente a partir da parte" — depois | Felipe |

## Restrições (não negociáveis)

- **Saldo: o total sai na confirmação** (decisão do Felipe, 2026-10-21). O lote leva de 10 a
  30 min, e conferir sem debitar deixaria o saldo ser gasto no meio por outro membro, pelo scheduler
  ou pela vigilância. Por isso o débito do custo imediato inteiro acontece no ato de confirmar, numa
  transação só. Se não couber, nada começa. *(Implementado com desvio aceito: o débito sai por
  processo, na mesma requisição — ver "Como ficou".)* Cada número que falhar é **estornado individualmente**,
  com a mesma regra de estorno da primeira verificação de hoje. Os jobs **não cobram de novo** o que
  a confirmação já pagou: a marca de "já pago" tem de ser lida pela `CobrancaMonitoramento`. A
  cobrança e o estorno ficam anotados em `monitoramento_execucoes` (`valor_cobrado`,
  `valor_estornado`).
- **Um lote visível, vários jobs por baixo.** Para o usuário é uma execução só, com um progresso.
  Por baixo, divide em jobs que mantêm junto cada grupo de `Processo::chaveDeVarredura()` (nunca
  um job por processo quando há parte em comum) e cobram **imediatamente antes de cada consulta**,
  como o `VarrerLoteMonitoradoJob` faz por origem. (No lote colado, a primeira verificação já foi
  paga na confirmação; cobrar antes de cada consulta vale para as verificações seguintes.) Um job único com 100 leituras por número
  (6–20 s cada, `estudo-cobertura-e-fila.md`) estoura o `--timeout=600` do worker e deixaria
  processos cobrados sem linha de base. *(Decisão de quem desenhou, a partir da revisão.)*
- **Processo sem cliente nasce sem cliente**, no lote e no modal de um número
  (`cliente_id` e `participante_id` nulos → chave `avulso{id}`, leitura pelo número). O modal de
  um número deixa de exigir a pasta e de pré-selecionar a empresa própria; o seletor continua lá,
  opcional. **Não** cair no degrau 4 do `ParteDoProcesso` (empresa
  própria) neste fluxo: a varredura buscaria pelo documento da empresa própria, que não é parte
  daqueles processos, pagaria a chamada por documento à toa e ainda cairia no fallback por número
  processo a processo (`VarreduraProcessos`). Sem cliente é mais barato que cliente errado.
- **Cliente escolhido no lote segue o agrupamento normal da varredura**, inclusive na primeira
  leitura: busca pelo documento do cliente e, para o processo em que ele não é parte, leitura pelo
  número. É a regra de hoje para qualquer processo com cliente. Forçar só a primeira leitura pelo
  número perderia a chamada única por cliente justamente no caso comum ("os processos do cliente
  X") e economizaria pouco no caso raro. *(Decisão de quem desenhou, revista ao planejar; a primeira
  versão forçava a leitura pelo número.)*
- **A herança de apenso continua valendo** (degrau 3 do `ParteDoProcesso`): número que é apenso
  de processo já no acervo herda a pasta do principal, mesmo sem cliente escolhido. É o que
  resolveu o bug de 2026-09-16, e não pode voltar.
- **Preço conferido na confirmação**, como o `monitorar()` faz com `preco_confirmado`: se o total
  mudou entre conferir e confirmar, recusar com 409 e pedir nova conferência.
- **Duplo clique não cobra duas vezes** — guarda de estado, não lock
  (memória `feedback_duplo_envio_guarda_e_estado_nao_lock`).
- Banco: **nenhuma migration nova**. As tabelas novas entram em
  `database/migrations/2026_07_31_000003_create_processos_tables.php`, com `CREATE` manual em prod
  e registro em `docs/plataforma/schema.md` no mesmo commit.
- UI: design system DANFE, badges com cor inline, Inter, piso de 14 px. Validar **claro e escuro,
  desktop e celular** antes de concluir.

## Fora do escopo

- Planilha (fase 2).
- Sugestão de cliente pelo nome das partes, e criar cliente a partir da parte com um clique.
- Busca em lote por CPF/CNPJ (já existe por documento).
- Consultas salvarem o consultado direto como cliente (ou mantê-lo como participante, se já for),
  sem perguntar: pedido do Felipe no mesmo dia, mas é **projeto separado**, com desenho próprio.
- API pública.
- Exportar o acervo ou a pasta.

## Seria fracasso mesmo funcionando

- Cobrar sem o usuário ter visto o total.
- Lote ligado pela metade por falta de saldo.
- Pagar busca por documento de quem não é parte do processo.
- Exigir cadastro de cliente para conseguir usar.
- Número digitado errado sumir em silêncio, sem aparecer no resumo.

## Deixado para quem constrói

- Onde fica a entrada. Sugestão: a busca inline de Processos reconhece **dois ou mais** CNJs no
  texto colado e abre o drawer de lote já preenchido, e um atalho "Colar vários números" abre o
  mesmo drawer vazio.
- Nome padrão da pasta. Sugestão: pré-preenchido com "Lista de 21/10/2026 14:30", editável. Pode
  escolher uma pasta existente para acrescentar processos.
- Um processo em várias pastas ou em uma só. Sugestão: várias (colar o mesmo número em outra
  lista o acrescenta àquela pasta também).
- Modelo das tabelas, endpoints, nomes de classes e a forma do progresso por número (reaproveitar
  `ProgressoVarredura::fila` e o polling que a tela já usa).
- Se o `ativarVarios` atual serve como base ou se o lote colado ganha um método irmão. Ele hoje
  confere saldo com o preço sem fonte (`precoMonitoramentoDe($user)`), enquanto o `ativar` usa o
  preço por fonte: o total exibido e o conferido precisam bater.

## Entrada pelo Estúdio

- [x] 21/12/2026 | A [gaveta de Adicionar Alvo](../investigacao/README.md#adicionar-alvo) confere um CNJ em `POST /app/investigacao/estudio/alvos`. A confirmação usa o mesmo `POST /app/processos/lote-cnj` da colagem com `texto`, `pasta_nome` e `preco_confirmado`. Se o preço mudar, o Estúdio faz outra prévia e aguarda novo clique.

## Como ficou (2026-10-21, revisão final em 2026-10-23)

Entregue em `main` (commits `aeb80b0b`..`664a8fe6`; revisão final na rodada de correção de
2026-10-23). O código vence este texto onde divergirem.

**Desvio aceito da restrição "o total sai numa transação só".** O débito sai **por processo**, via
`CobrancaMonitoramento::cobrarProcesso` (o único primitivo com reserva idempotente e trilha), depois
de o saldo do total ter sido conferido na mesma requisição. Uma corrida rara de saldo dentro dessa
requisição (outro membro, o scheduler ou a vigilância gastando no meio) pode deixar parte dos
processos ligados e pausados por saldo: eles voltam em `pausados_saldo` e a tela diz quantos. É uma
exceção ao "nunca ligar pela metade" desta spec, aceita na revisão porque o caminho alternativo
(transação própria do total) duplicaria a reserva e a trilha que a cobrança já mantém.

**Backend**
- `app/Services/Monitoramento/LoteColadoCnj.php`: `conferir()` (não cobra, devolve os quatro grupos,
  custo agora e estimativa mensal) e `confirmar()` (pasta, liga, cobra, despacha).
- `app/Http/Controllers/Dashboard/ProcessosLoteCnjController.php` (`conferir`, `confirmar`) e
  `ProcessoPastasController.php` (`update`, `destroy`). Rotas em `routes/web.php`:
  `POST app/processos/lote-cnj/conferir`, `POST app/processos/lote-cnj`,
  `PATCH|DELETE app/processos/pastas/{id}` (exigem `route:cache`).
- `NumeroCnj::extrairTodos` (extração, dedup e inválidos: 18–22 dígitos ou máscara CNJ com DV errado;
  pedaços de 10+ dígitos que não parecem CNJ, como CPF, CNPJ e telefone, são ignorados), `PrecoMonitoramento::primeirasVerificacoes`
  (preço do lote na ordem de ligar) e `ativar(..., semPastaPermitido)` / `ParteDoProcesso::resolver(..., bool)`
  (cliente opcional, também no modal de um número).
- `app/Services/Monitoramento/DespachoVarredura.php`: despacho por `chaveDeVarredura()` extraído do
  scheduler e reaproveitado; `VarrerLoteMonitoradoJob` ganhou o modo pré-pago (`prepago: true`) e o
  helper `marcarPrepago(Processo, float, bool)`, que grava `processos.prepago_valor` e
  `prepago_mensalidade` (ver "Dinheiro").
- Pasta: tabelas `processo_pastas` e `processo_pasta_itens` (delta `prepararPastasProcessos()` na
  migration `2026_07_31_000003`, ver `schema.md`); models `ProcessoPasta` / `Processo::pastas()`.
  Unique `(user_id, nome)`; um processo pode estar em várias pastas; excluir pasta só solta os itens.

**Front**
- `public/js/processos-lote-cnj.js` (drawer: conferir com descarte de resposta atrasada, confirmar,
  409 reconfere, progresso por polling em `/app/processos/status`) e `public/js/busca-processos.js`
  (colar 2+ CNJ no campo abre o drawer preenchido). Carregados por `data-spa-init`.
- Fechar o drawer não interrompe nada: com o Confirmar em voo ou o progresso em acompanhamento, o poll
  segue e reabrir mostra o andamento sem apagar a lista. Depois de ativar, "Conferir lista" vira
  "Colar outra lista" e é o único que recomeça (navegar pelo SPA também, porque o drawer é outro).
  Campos travados aparecem esmaecidos. 422 de validação do Laravel (`errors.texto`,
  `errors.pasta_nome`) mostra a primeira mensagem de `errors`.
- `public/js/processos-pastas.js` registra a limpeza do SPA por chave (`_cleanupFunctions.pastas`):
  o objeto é zerado para `{}` a cada navegação, e o `push` de array lançava TypeError.
- Partial `resources/views/autenticado/processos/_modal-lote-cnj.blade.php`, incluído por `_modais`.
- Entradas: colar vários números na caixa única de painel e acervo (27/10/2026: os botões/links
  próprios saíram) e o link da tela de lista colada. Pasta no acervo:
  chip ativo na fileira de pastas (⋯ com renomear/excluir, × para sair) e filtro `?pasta=`.
- "Vincular os N processos deste recorte" (grupo sem cliente e grupo de OAB) leva a `pasta` ativa: o
  botão a serializa e `vincularParteLote` a valida (`recorte.pasta`) e a aplica pela mesma
  `listagemFiltrada`. Antes, com a pasta ativa no modo por cliente, a tela mostrava os processos da
  pasta e o vínculo levava o grupo inteiro (Crítico da revisão final).

**Dinheiro, como implementado**
- O total é debitado na confirmação, **por processo** via `cobrarProcesso` (único primitivo idempotente,
  com reserva e trilha); a corrida rara de saldo dentro da mesma requisição vira `pausados_saldo` (o
  desvio aceito descrito no topo desta seção). O aviso de saldo do drawer diz se falta o saldo da
  conta (`saldo_motivo = saldo`, link "Recarregar saldo" só para o dono) ou a cota do membro
  (`saldo_motivo = cota`, sem link).
- Ordem de ligar determinística: religados por id crescente, depois novos na ordem do texto. O
  `conferir` precifica todos nessa ordem; religado com histórico entra no ranking da franquia e sai
  com preço 0.
- Guarda pós-ativação: antes de cobrar, soma o preço real dos que serão cobrados e compara em centavos
  arredondados (`round(soma, 2) > round(preco_confirmado, 2)`); se passar, desliga os recém-ligados e
  devolve `preco_mudou` sem cobrar. Nunca debita mais que o mostrado. Preço diferente entre conferir e
  confirmar também dá 409.
- **Pré-pago no BANCO** (revisão de 2026-10-21; antes era uma marca de cache que a cobrança não lia,
  e um `cache:clear` ou a reserva vencida fazia o scheduler cobrar de novo). Cada processo pago leva
  `processos.prepago_valor` (o valor cobrado; zero na franquia, que ainda precisa ser lido) e
  `prepago_mensalidade`, gravados por `marcarPrepago` (delta `prepararPrepagoProcessos()` na migration
  `2026_07_31_000003`, aplicado em prod à mão).
  - **Quem lê consome.** `cobrarProcesso` confere o pré-pago sob o lock que já existia, ANTES do teste
    da reserva de 15 min (a própria confirmação a deixou gravada): zera as colunas, reserva e devolve
    `COBRADO` sem debitar. Vale para o job do lote, o scheduler e o `VarrerProcessosJob` — quem chegar
    primeiro lê uma vez só, e os outros recebem `AGENDADA`. Processo desligado (`INATIVO`) não consome;
    tribunal sem cobertura (`SEM_COBERTURA`) conserva o pré-pago para quando a cobertura voltar.
  - O job pré-pago passa pela `cobrarProcesso` como o normal: só lê quem volta `COBRADO`.
  - **Quem nunca for lido é devolvido** pelo valor guardado (`monitoramento_processo_refund`;
    mensalidade também zera `cobrado_ate`), não por releitura de preço: no fim do job, o desligado,
    arquivado ou excluído antes da vez; no `failed()`, todo pré-pago que sobrou. A devolução relê a
    linha com lock e zera as colunas na mesma transação do crédito — chamar duas vezes não devolve
    duas, e um crédito que falha mantém o pré-pago na linha para o próximo executor consumir.
  - A confirmação despacha num `finally` quem já pagou, e reaproveita pré-pago pendente (pago antes,
    desligado e colado de novo antes do job) em vez de cobrar por cima.
  - Exceção no `executar` de um grupo já consumido segue o caminho normal do produto (a nova tentativa
    pula pela reserva; vencida, o scheduler cobra). Leitura que respondeu mal dentro do `executar`
    segue o `estornar` de sempre.
- **Trilha** (`monitoramento_execucoes`): o consumo do pré-pago anota a cobrança logo antes da leitura
  (valor guardado; motivo `verificacao`, `mensalidade` ou, no R$ 0, `franquia`/`sem_custo`), e a linha
  da leitura a grava — a anotação da confirmação expirava em 60 min. A devolução grava uma linha
  própria `nao_executada` com `valor_cobrado` = `valor_estornado` = o valor guardado
  (`RegistroExecucaoMonitoramento::prepagoDevolvido`).
- Vazio = nenhum número (nem válido nem inválido): `conferir` 422. Só inválidos/não atendidos é ok
  (nada some em silêncio); `confirmar` recusa `vazio` se buscar + religar + monitorado = 0.
- Cada `ativar` ok anexa o processo à pasta logo em seguida, para erro no meio não deixar ligado fora dela.

**Testes** (82 testes PHP e 30 node, verdes em 2026-10-21): `PastaProcessosTest`,
`NumeroCnjExtrairTodosTest`, `PrecoPrimeirasVerificacoesTest`, `ParteObrigatoriaTest`,
`VarreduraPrepagaTest`, `LoteColadoCnjTest`, `LoteColadoCnjHttpTest`, `PastaAcervoTest`,
`FilaVarreduraTest`, `ProcessosTelaTest`; `tests/Frontend/busca-processos.test.mjs` e
`processos-lote-cnj.test.mjs`. Validação visual headless claro/escuro, 1440 e 390 px (drawer, modal de
um número, pasta): 3 ajustes de celular em `664a8fe6`; capturas em `assets-privados/`. Nenhuma
chamada a tribunal nem lote real foi feito na entrega.

Revisão final (2026-10-23): regressões novas em `PastaAcervoTest` (vincular por recorte com pasta,
grupo sem cliente e de OAB), `VarreduraPrepagaTest` (consumo, `Cache::flush`, já consumido, `failed()`
duas vezes, desligado, sem cobertura, trilha), `LoteColadoCnjTest` (pré-pago pendente, motivo do
saldo), `NumeroCnjExtrairTodosTest` (CPF/CNPJ/telefone ignorados, 18–22 dígitos) e
`tests/Frontend/processos-pastas.test.mjs` + `processos-lote-cnj.test.mjs` (limpeza por chave, 422,
link de recarga, fechar/reabrir). Nas 17 suítes de monitoramento + `tests/Unit/Monitoramento`: 270
testes, as mesmas 12 falhas da linha de base medida antes da rodada (preço/tela, alheias ao lote); 37
testes node verdes. Visual de foco, hover, desabilitado e estado final em
`assets-privados/colar-varios-cnj-final-20261023/`.

### Pendências

- Corrida no unique de `(user_id, nome)` em `ProcessoPasta::paraNome` e no renomear: 500 raro em vez de 422.
- Rollback da guarda pós-ativação desativa também processo devolvido como "já monitorado" (corrida dupla)
  e deixa religado excluído de volta no acervo, desligado; a pasta nova fica após `preco_mudou`.
- Pivô `processo_pasta_itens.created_at` nulo se algum código usar `attach` sem gravar `now()`.
- Pré-pago de processo APAGADO de vez (não arquivado) antes da leitura some com a linha. Hoje só a
  conferência de homônimo apaga, e só processo não monitorado; o pré-pago do lote nasce monitorado.
- Testes HTTP sem os limites (texto > 20000, nome > 120, outra conta); `?pasta[]=` gera "Array to string".
- Rótulo "Pasta do processo" ficou no modal de um número, embora o apoio fale em cliente.
- Markup de optgroups/período duplicado entre `_modais` e `_modal-lote-cnj`; link do painel sem o gate `$monitorar`.
- Contraste numérico (razão WCAG) não foi medido; foco, hover, desabilitado e "Abrir a pasta" foram
  capturados e conferidos a olho em 2026-10-23.

## Registro ao entregar

- Este arquivo: `status`, `atualizado`, seção "Como ficou".
- `README.md` desta pasta: 1 linha no log e o link para cá.
- `docs/plataforma/schema.md`: as tabelas da pasta, no commit da migration.
- `docs/backlog.md`: 1 linha para a fase 2 (planilha) e 1 para sugestão/criação de cliente.
