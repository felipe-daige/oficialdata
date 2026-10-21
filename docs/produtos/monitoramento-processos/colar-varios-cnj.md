---
status: pendente
atualizado: 2026-10-21
owner: Felipe
tags: [produtos, monitoramento-processos, cnj, lote, gaveta]
---

# Colar vários números CNJ — buscar e monitorar em lote, organizado em gaveta

> Pedido do Felipe em 2026-10-21, a partir da carteira da Brasil Salomão (38 processos monitorados
> na conta 583, colados um a um). Desenho aprovado em conversa no mesmo dia. Parte 2 (planilha)
> fica para depois e reaproveita tudo daqui.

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
   - **já no acervo** — já monitorados: não cobram, só entram na gaveta; no acervo mas sem
     monitoramento: ligam o monitoramento (sem consulta inicial se já têm histórico, como o
     `ativar()` já faz);
   - **tribunal não atendido** — com o motivo de `motivoNaoCobre`;
   - **número com erro** — dígito verificador do CNJ inválido ou formato irreconhecível.
   Mostra o **custo total agora** (soma de `preco_inicial` por número, a mesma regra do
   `verificarCobertura`) e a **estimativa mensal**, ditos separados, como o lote por documento
   já faz.
3. **Escolhas do lote, uma vez só:**
   - **nome da gaveta** (novo conceito, abaixo);
   - **cliente — opcional** (decisão desta conversa);
   - **frequência** — uma para o lote inteiro, padrão "Automático".
4. **Confirmar** dispara a busca e o monitoramento de todos numa execução só, com progresso por
   número na tela. No fim, todos estão no acervo e na gaveta.

### Gaveta (conceito novo)

Um **nome livre** que agrupa processos no acervo, por exemplo "Carteira escritório out/26".
É organização, não posse:

- **Cliente** continua dizendo *de quem* é o processo (e é o que permite a varredura agrupada por
  parte). **Gaveta** diz *como o usuário quer ver*.
- No acervo, a gaveta aparece como uma pasta: clicar mostra só os processos dela, com os filtros e
  a barra de seleção de sempre.
- Renomear e excluir. **Excluir a gaveta não exclui processo nem desliga monitoramento.**
- Pertence à conta (mesmo `user_id` dono que `processos`), visível a todos os membros.

## Decisões tomadas

| Decisão | Origem |
|---|---|
| Colar até 100 números de uma vez; o sistema identifica o tribunal sozinho | Felipe |
| O que acontece com cada número é o mesmo "Buscar e monitorar" de hoje | Felipe |
| Resumo em quatro grupos + custo total antes de cobrar | Felipe aprovou |
| Gaveta com nome livre para organizar o lote | Felipe |
| Cliente **opcional** na lista colada **e no modal de um número só** ("Buscar e monitorar") | Felipe |
| Total debitado na confirmação, estorno por número que falhar | Felipe |
| Planilha = mesmo fluxo, muda só a entrada — fase 2 | Felipe |
| Sugerir cliente pelo nome das partes e "criar cliente a partir da parte" — depois | Felipe |

## Restrições (não negociáveis)

- **Saldo: o total sai na confirmação** (decisão do Felipe, 2026-10-21). O lote leva de 10 a
  30 min, e conferir sem debitar deixaria o saldo ser gasto no meio por outro membro, pelo scheduler
  ou pela vigilância. Por isso o débito do custo imediato inteiro acontece no ato de confirmar, numa
  transação só. Se não couber, nada começa. Cada número que falhar é **estornado individualmente**,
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
- Exportar o acervo ou a gaveta.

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
- Nome padrão da gaveta. Sugestão: pré-preenchido com "Lista de 21/10/2026 14:30", editável. Pode
  escolher uma gaveta existente para acrescentar processos.
- Um processo em várias gavetas ou em uma só. Sugestão: várias (colar o mesmo número em outra
  lista o acrescenta àquela gaveta também).
- Modelo das tabelas, endpoints, nomes de classes e a forma do progresso por número (reaproveitar
  `ProgressoVarredura::fila` e o polling que a tela já usa).
- Se o `ativarVarios` atual serve como base ou se o lote colado ganha um método irmão. Ele hoje
  confere saldo com o preço sem fonte (`precoMonitoramentoDe($user)`), enquanto o `ativar` usa o
  preço por fonte: o total exibido e o conferido precisam bater.

## Registro ao entregar

- Este arquivo: `status`, `atualizado`, seção "Como ficou".
- `README.md` desta pasta: 1 linha no log e o link para cá.
- `docs/plataforma/schema.md`: as tabelas da gaveta, no commit da migration.
- `docs/backlog.md`: 1 linha para a fase 2 (planilha) e 1 para sugestão/criação de cliente.
