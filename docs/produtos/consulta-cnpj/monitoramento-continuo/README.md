---
status: em-andamento
atualizado: 2026-12-21
owner: Felipe
tags: [produtos, consulta-cnpj, monitoramento-continuo]
---

# Monitoramento Contínuo de Participantes

- [x] 21/12/2026 — A seleção, o freio de consumo e o lote usam apenas fontes vigentes. Retirar a consulta paulista preserva o histórico e as demais fontes da assinatura, sem contratar a nacional. Se a retirada deixar a seleção vazia ou somente gratuita, o ciclo registra `fontes_retiradas` sem débito, troca de plano ou lote. Se restar apenas fonte sensível sem declaração vigente, vale `finalidade_sensivel_ausente`.

## Busca no histórico — 14/11/2026

- [x] Nome/CPF/CNPJ de cliente ou participante, sem acentos e com/sem máscara, pesquisados antes da paginação. Tipo/situação combináveis; removido seletor de planos legados fixos. Resumo usa o conjunto filtrado; PF mostra nome/documento.
- [x] Busca automática via `data-filtros-auto`; mantém GET, paginação e abertura do resultado. Regressão cobre alvo fora dos primeiros 20 registros e isolamento da conta.

Log 14/11/2026 — Teste `FiltrosAutomaticosTest` e revisão desktop/celular claro/escuro. [Contrato e evidências](../../../plataforma/spa.md#filtros-automáticos-de-listagens--14112026).

- [x] 2026-10-17 — Vencimentos mantém data e prazo na mesma linha; resumos por e-mail e WhatsApp
  mostram dados, resultados e datas sem preços ou custos, inclusive em avisos já registrados.

Log: 17/10/2026 — Ajuste objetivo aprovado: 44 testes / 152 asserções e Chromium em 1440/390/320 px, claro/escuro, sem envio real.

- [x] 2026-10-17 — PDF da fonte acompanha apontamentos e regularizações no e-mail/WhatsApp;
  vários documentos em pacote único identificado, mantendo os originais; [regras e validação](renovacao-avisos.md#comprovantes-anexos--17102026).

Log: 17/10/2026 — Anexos do acompanhamento autorizados e implementados, sem consulta ou envio retroativo.

- [x] 2026-10-17 — Acompanhamento de certidões: quatro bugs corrigidos, agenda FGTS e recuperação
  de avisos ajustadas, e-mail/WhatsApp objetivos e revisão visual nos dois temas; [contrato e evidências](renovacao-avisos.md#correções-e-apresentação-objetiva--17102026).

Log: 17/10/2026 — Correções de mensagens e estado da renovação; detalhes e limites na memória acima.

## Entrada atual (2026-09-27)

- [x] `/app/monitoramento/contratar` renderiza a contratação com `ConsultaController::fontesIndex` e `modoMonitoramento=true`; `/app/monitoramento/nova` redireciona para ela. Catálogo, preço, gates e execução continuam compartilhados.
- [x] **Adicionar monitoramento** no painel e **Monitorar esta seleção** no resultado levam a essa entrada. O segundo conserva fontes e alvos da conta; a tela inicia com Mensal e respeita o teto do plano, mantendo a confirmação explícita em Executar e monitorar.
- [x] O piloto `/app/consultas/alvos` passou a duas etapas, sempre avulsas; não mostra frequência e recusa periodicidade no POST com `fluxo=alvos`. O fluxo tradicional de `/app/consultas` continua compatível durante o piloto.

As seções da F2 abaixo registram a unificação de 2026-08-17. A decisão de redirecionar `/contratar` para `/app/consultas` foi substituída pela entrada atual; o motor único, cobrança de hoje e gates de recorrência permanecem.


> **Status:** ✅ RE-ENTREGUE no Laravel (2026-06-16) — 17 testes verdes, pushado; falta só e2e manual (1 ciclo real c/ worker).
> **Owner:** Felipe
> **Backlog:** [`../../../backlog.md`](../../../backlog.md) → seção "Em andamento"
> **Spec (revisada):** [`../../../_arquivo/superpowers/specs/2026-05-14-monitoramento-continuo-motor-design.md`](../../../_arquivo/superpowers/specs/2026-05-14-monitoramento-continuo-motor-design.md) — revisão 2026-06-16 troca o disparo n8n pela pipeline Laravel.
> **Plano (vigente):** [`../../../_arquivo/superpowers/plans/2026-06-16-monitoramento-continuo-motor-pipeline.md`](../../../_arquivo/superpowers/plans/2026-06-16-monitoramento-continuo-motor-pipeline.md)
>
> ⚠️ **Mudança arquitetural (2026-06-16):** o disparo NÃO usa mais webhook n8n (morto pós-cutover de
> consultas pro Laravel). Cada ciclo reusa a **pipeline Laravel** (`ConsultaLote` + `ProcessarConsultaJob`
> + `Bus::batch` + `FecharLoteService`); o "retorno" é o callback do batch, não um endpoint. O texto abaixo
> que menciona webhook/endpoint n8n é histórico — ver a spec revisada e a memory `project_monitoramento_continuo`.

## Cobertura à la carte (2026-08-16)

O produto vendia **kit**: o único caminho para assinar era o `<select>` de planos legados + kits
pagos do painel, então das fontes monitoráveis o usuário alcançava um punhado. O motor já rodava
por fonte desde a migração à la carte — faltavam o **gate** e a **porta de entrada**.

**Quem decide o que é monitorável:** `CatalogoFontesAvulsas::motivoNaoMonitoravel()`. Três motivos,
separados por QUEM DESTRAVA (mesmo eixo dos estados da vitrine):

| Motivo | Quem destrava | Hoje |
|---|---|---|
| `sensivel` | **o próprio usuário**, declarando a finalidade | desde 2026-09-01 a fonte sensível ENTRA na repetição quando a declaração de finalidade (LGPD art. 11) viaja junto — ver abaixo |
| `indisponivel` | a origem / o admin | volta junto com a consulta avulsa |
| `requer_dados` | **nós** | a fonte pede matrícula/CAR/ano/nascimento e `monitoramento_assinaturas` não tem onde guardar o campo congelado |

Medição de 2026-08-16: **51 monitoráveis** (48 em PJ, 35 em PF), 10 barradas por `requer_dados`,
2 por `sensivel`. (A contagem de `sensivel` vale para quem NÃO declarou finalidade — ver abaixo.)

### Fonte sensível na repetição (2026-09-01)

Era barrada de forma permanente porque o safeguard do `executarFontes` exige declaração de
finalidade **por consulta** e um disparo agendado não tem humano digitando. Continua verdade — o
que mudou é de onde vem a declaração:

1. a etapa 2 de `/app/consultas` já coleta a finalidade (é o que libera a consulta de hoje);
2. `ContratarRecorrencia` a **congela** na assinatura
   (`sensivel_finalidade` + `sensivel_base_legal` + `sensivel_declarado_em`);
3. `DispararConsultaMonitoramento` a **carimba no `ConsultaLote` de cada ciclo** — a trilha do
   art. 11 continua existindo por execução, que é o ponto.

`motivoNaoMonitoravel($chave, $tipoPessoa, $finalidadeDeclarada)` só devolve `sensivel` quando o
terceiro argumento é falso. Um texto abaixo de `advocacia.sensivel.finalidade_min` não conta.

🔴 **Prazo de validade.** `advocacia.sensivel.monitoramento_validade_dias` (padrão `0` = sem
prazo) fecha a janela da declaração. Existe porque o art. 6º, III (necessidade) não sustenta
consulta indefinida a dado sensível a partir de um texto escrito uma vez: encerrado o processo que
a justificava, a repetição perdeu o motivo. Com o prazo ligado e a declaração vencida,
`MonitoramentoAssinatura::fontesDoCiclo()` tira a fonte sensível daquele ciclo (e do preço) sem
derrubar as outras; assinatura que fica sem fonte nenhuma erra o ciclo com
`finalidade_sensivel_ausente`, em vez de passar por vigilância que não aconteceu.

**O painel (`/app/monitoramento`) continua barrando o sensível**: ali não existe campo de
finalidade, e contratar sem declarar seria exatamente o que a LGPD não admite. A porta é a
consulta.

> 🔴 **A TELA desta seção MORREU na F2 (2026-08-17).** O **gate** (`motivoNaoMonitoravel`) e a
> medição continuam valendo e são o que a etapa 3 de `/app/consultas` usa hoje. Tudo o que vem
> abaixo **sobre a tela** é provenance: o JS próprio, o prefixo `mon` da trilha, o `data-spa-init`,
> o botão `Painel` do header e a adaptação de kits parciais foram apagados junto com a vitrine —
> Entre 2026-08-17 e 2026-09-26, `/app/monitoramento/contratar` respondia 302 para `/app/consultas`. A entrada atual está descrita acima.
>
> Uma mudança de gate desde então: **requisito de PF só barra alvo PF**. A contratação conhece o
> tipo do alvo, e julgar CNPJ por `birthdate` tirava a CND Federal do monitoramento de toda pessoa
> jurídica — a assinatura mais vendida do produto.

**Tela (até 2026-08-17):** `/app/monitoramento/contratar` (`MonitoramentoController::nova`, apagado
na F2). `/app/monitoramento/nova` foi o primeiro endereço (2026-08-16); desde 2026-09-27 ele redireciona para `/app/monitoramento/contratar`, que renderiza a contratação.

**Porta — revertida na F1 (2026-08-17, mesmo dia).** Por algumas horas a sidebar e o Ctrl+K
apontaram para o CATÁLOGO; a F1 devolveu os dois ao PAINEL. Sobra da versão anterior: o botão
`Painel` do header da vitrine, que vira **ação primária com a contagem** (`Painel · 12 monitorados`)
quando `jaMonitorados` não é vazio. O `PaletteRegistry` voltou a ter **uma** entrada — anunciar
`/contratar` no Ctrl+K seria oferecer a porta que a F2 está fechando.

**Kits: os mesmos das duas telas (2026-08-17).** Até aqui o kit com qualquer fonte não-monitorável
era DESCARTADO — "kit meio-aplicado é pior que kit ausente". O defeito disso é o mesmo que a
vitrine já recusa para a fonte barrada: o kit some e o usuário conclui que saiu do produto, com as
duas vitrines listando kits diferentes sem explicação. Agora o kit aparece **reduzido ao que dá
para assinar**, com:

- contagem `4 de 5` na pílula (a contagem sozinha faria o mesmo kit ter tamanhos diferentes em cada tela);
- o que ficou de fora + motivo no `title`, e nomeado no aviso do topo ao aplicar;
- preço = **soma das que sobraram, sem desconto** — `kitPara()` exige match exato do conjunto, então
  o subconjunto não casa com kit nenhum e é isso que o `criarAssinatura` cobra. Anunciar o desconto
  seria prometer um preço que a assinatura não pratica;
- ⚠️ por isso o kit parcial pode ficar **mais caro que o inteiro** da consulta (`Compliance`: R$ 5,00
  com 8 fontes lá, R$ 6,00 com 7 aqui). Preço maior por menos coisa, calado, parece defeito — o
  aviso do clique diz que o desconto caiu junto com o conjunto (`perdeu_desconto`);
- kit em que NADA é monitorável fica na faixa **desabilitado**, com o motivo no `title`.

O teste `mostra os MESMOS kits da consulta avulsa` compara os slugs das duas telas: o que pode
diferir é quantas fontes do kit a tela aceita, nunca QUAIS kits ela lista.

A grade é **o mesmo partial** da consulta avulsa — `consulta/partials/_catalogo-fontes.blade.php`,
mais `_catalogo-coberturas.blade.php` para os painéis que os chips abrem. Não há um `@if` de tela
dentro do card: quem adapta é o controller, que reescreve a fonte não-monitorável no vocabulário de
"em manutenção" que a vitrine já tinha (`selecionavel=false` + `estado` + `estado_label` +
`motivo_manutencao`). O teste `mostra o MESMO catálogo da consulta avulsa` compara as duas telas e
falha se as listas divergirem — é o que impede a duplicação de voltar.

O comportamento vivia em `public/js/monitoramento-fontes.js` (**apagado na F2**), que dirigia os
MESMOS ids do partial. A separação entre ele e o `consulta-fontes.js` — um era o fluxo de compra
(alvos, campos de imóvel, LGPD, cotação de cartório, executar) e o outro não tinha nada disso —
deixou de existir quando as duas telas viraram uma: hoje o `consulta-fontes.js` faz os dois papéis,
e o gate só decide o que entra na assinatura.

⚠️ **Filtro, paginação, chips e "selecionar todas" saíram dos dois arquivos (2026-08-17)** e viram
`public/js/catalogo-fontes.js`, carregado pelo **layout** (`autenticado/layouts/app.blade.php`) —
não pela view: em navegação SPA o `executarScripts` anexa `<script src>` como tag async, e a ordem
entre dois scripts de view não é determinística. Este arquivo tinha uma cópia empobrecida do
comportamento da consulta (busca de um termo só, sem debounce, chips sem contagem, listener de
viewport sem cleanup), e foi nela que a régua de paginação quebrou em 2026-08-16 — 85 consultas no
catálogo, 12 alcançáveis, com o conserto já existindo há meses no outro arquivo. O módulo tomou a
implementação da consulta (a superset) como canônica; o monitoramento ganhou os quatro
comportamentos que não tinha. Medido nas duas telas depois da unificação (chromium + CDP): 85 cards,
12 por página, `#catalogo-paginacao` em `flex`, página 2 troca os cards, busca "certidão" estreita
para 27 (prova a dobra NFD) e "limpar" volta para 85 — números idênticos, que é o ponto.

**Resumo do passo 3 na trilha = a frequência escolhida (2026-08-18).** Os passos 1 e 2 respondem
"o que" e "contra quem" (`2 consultas`, `1 alvo`); o 3 ficava mudo de propósito, para não repetir o
preço. Efeito colateral: o único passo que não respondia nada era justamente o da decisão que a F2
trouxe para cá — o usuário via "Revisão e frequência" com um branco embaixo e não sabia que
`Apenas uma vez` já estava escolhido por ele. Agora o resumo é o rótulo do rádio marcado, lido do
DOM (`frequenciaRotulo`) em vez de um segundo mapa de `FrequenciaMonitoramento::ROTULO` no JS, e
repintado no `change` do rádio. O preço continua fora da trilha: quem confirma e cobra é o cartão.

⚠️ **A trilha também é compartilhada (2026-08-17):** markup em
`consulta/partials/_trilha-etapas.blade.php`, pincel em `public/js/trilha-etapas.js` (layout, mesma
razão do catálogo). Os ids saem de um **`prefixo`** — `etapa` na consulta, `mon` aqui — porque cada
tela tem seu JS dirigindo a própria trilha e os prefixos atuais já estavam espalhados por ~3.300
linhas de `consulta-fontes.js`. A cópia que morava aqui pintava só a bolinha do número: sem "Etapa
N de 3", sem `aria-current`, sem cursor `not-allowed` no passo à frente do gate e com o travessão
do resumo vazio sempre visível.

⚠️ **O `<script>` da view precisa de `data-spa-init="initMonitoramentoFontes"`.** Na 2ª visita SPA o
arquivo já está em `_scriptsCarregados` e não é recarregado; sem o atributo nada religa e a tela
fica muda **sem erro no console** (o `_spaScriptInitializers` de `resources/js/spa.js` não tinha a
entrada desta view). Verificado com ida e volta real pela sidebar.

A etapa 3 é a única divergência de produto: lá é "executar agora?", aqui é "com que frequência, e
quanto por mês?".

### Vários alvos por assinatura (2026-08-17)

A etapa 2 escolhe **N alvos**, não um. O `criarAssinatura` sempre aceitou `participantes[]` /
`clientes[]` — uma assinatura por alvo, com a mesma seleção de fontes e frequência; era a TELA que
mandava um só, e quem monitora carteira repetia a trilha inteira por CNPJ.

- Trocar a aba (Participante/Cliente) **não limpa** a seleção: os dois convivem no mesmo pedido.
- **Grupo é exclusivo** — o backend responde 400 a grupo + alvos individuais no mesmo request
  (a cobrança e a dedup da assinatura de grupo são por grupo). A UI barra antes, com o motivo.
- O aviso de cobrança dupla virou **lista**: nomeia quais dos alvos escolhidos já têm assinatura.
- O custo por ciclo multiplica pelos alvos, com `N alvos × R$ X por alvo` embaixo e o rótulo
  "Por alvo" na lista de fontes — os dois números na mesma coluna pareciam contradição.

### "Monitorar esta seleção" (2026-08-17)

> 🔴 **Superado pela F2 (2026-08-17).** O link do cartão de resumo MORREU — monitorar virou o
> bloco de frequência da própria etapa 3, no mesmo POST. Sobrou o do **resultado do lote**, que
> continua fazendo sentido (o usuário decide acompanhar depois de ver o resultado) e hoje aponta
> para `/app/consultas?fonte=a,b,c&alvo=participante:12,cliente:3&frequencia=mensal` — param
> `fonte` no singular, que é a grafia do prefill da consulta. Quem converte é o
> `ConsultaController::fontesIndex`; `prefillDaConsulta` foi apagado com a vitrine.

Ponte da consulta avulsa para cá:
`/app/monitoramento/contratar?fontes=a,b,c&alvo=participante:12,cliente:3`.
Sai de dois lugares — o cartão de resumo da etapa 3 de `/app/consultas` (discreto, abaixo do
Executar: ali o usuário veio comprar uma consulta) e o cabeçalho do resultado do lote, ao lado de
"Consultar novamente" (um refaz UMA vez; o outro passa a mesma seleção para o que repete sozinho).

Quem converte é `MonitoramentoController::prefillDaConsulta`, e as duas decisões são de servidor:
o corte do que pode virar assinatura é `motivoNaoMonitoravel` (a consulta vende 12 fontes que o
monitoramento não assina) e alvo é **ownership** (id na querystring é entrada do usuário). O que
cai fora volta **nomeado** no aviso do topo — seleção que encolhe em silêncio é o que faz o cliente
achar que monitora algo que ninguém monitora. Com fontes **e** alvos, a tela abre direto na etapa 3:
a única decisão que sobra é a frequência.

⚠️ **Acima de 50 alvos o link do lote leva só as fontes**, e o rótulo muda para "Monitorar estas
consultas": `alvo=` com uma carteira inteira estoura o buffer de cabeçalho do nginx (8k) e a página
volta 400.

**Diff por fonte:** `App\Services\Monitoramento\DiffPorFonte`. `situacao_geral` resume o ciclo
olhando só `CERTIDOES_BADGE` + situação cadastral, e nenhuma das fontes novas (protesto, CADIN,
sanção, dívida ativa, processo) move aquele escalar — o ciclo detectava o protesto, cobrava e não
avisava. O diff compara o **bucket do badge** por fonte, não o payload cru (payload traz protocolo
e data novos todo ciclo; hash acusaria mudança sempre). Teto de 10 alertas por ciclo.

### Dívida aberta

- ~~**O comportamento do catálogo ainda é duplicado em JS.**~~ ✅ **PAGO em 2026-08-17** —
  `public/js/catalogo-fontes.js` e `public/js/trilha-etapas.js` (ver acima). O que continua em cada
  tela, de propósito, é o CLIQUE no kit: aplicar um kit mexe na SELEÇÃO, e o que a seleção significa
  (cobrança agora × assinatura recorrente) é justamente o que separa as duas telas — o markup da
  pílula, esse sim, é um só.
- **`requer_dados` continua barrado.** Destravar exige uma coluna `parametros` (jsonb) em
  `monitoramento_assinaturas` para congelar matrícula/CAR/NIRF/ano na assinatura. São as fontes
  caras e as mais pedidas.
- 🔴 **`requer_dados` está barrando demais (achado em 2026-08-17, NÃO corrigido).**
  `motivoNaoMonitoravel()` soma `requisitos_alvo` **e** `requisitos_pf` sem olhar o tipo de pessoa.
  Resultado: **`cnd_federal`** — que só pede `birthdate` quando o alvo é PF — sai como
  `requer_dados` mesmo para CNPJ, e some de 6 dos 12 kits da vitrine. Mesmo caso em `cadastro_pf`,
  `bcb_valores_receber` (`birthdate`) e `certidao_mpt` (`uf`). O parâmetro `?string $tipoPessoa` já
  existe na assinatura do método e é ignorado por `requisitosPf()`; a vitrine não sabe o alvo, mas
  o `criarAssinatura` sabe (o alvo tem documento). Destravar muda O QUE SE PODE ASSINAR — é decisão
  de produto, não conserto de tela.
- **Modal antigo do painel segue vivo** porque sabe adicionar MEMBROS a um grupo já monitorado,
  coisa que a tela nova não faz. Sai quando ela cobrir esse caso.

## Contexto

O usuário consulta um CNPJ uma vez (consulta avulsa). O **monitoramento contínuo** transforma isso numa assinatura: o sistema re-consulta o mesmo participante automaticamente numa frequência definida (mensal por padrão), debita saldo a cada execução e sinaliza quando a situação muda (regular → irregular, certidão vencendo, etc.).

É o que sustenta a recorrência comercial — a partir do mês 2, o cliente paga pelo acompanhamento automático dos CNPJs que ele já validou. O trial de 30 dias (`config/trial.php`) cobre exatamente 1 ciclo mensal de re-monitoramento — o usuário vê a re-checagem acontecer uma vez antes de o bônus expirar.

**Estado prático (2026-05-14): motor implementado.** O command `monitoramento:executar-pendentes` (agendado `dailyAt('04:00')`) varre assinaturas vencidas e retries de erro, debita saldo, dispara o webhook dedicado do n8n e reagenda. O endpoint de retorno avalia mudança de situação e estorna em erro. Suporta alvos `participante` e `cliente`. Falta a validação end-to-end com o workflow real do n8n.

## Estado atual / Arquitetura

### O que JÁ existe

**Tabelas (migrations `2026_01_14_000003` e `2026_01_14_000004`):**
- `monitoramento_assinaturas` — `user_id`, `participante_id`, `plano_id`, `status` (ativo/pausado/cancelado), `frequencia_dias` (default 30), `proxima_execucao_em`, `ultima_execucao_em`. Unique `(participante_id, plano_id)`.
- `monitoramento_consultas` — registro de cada execução: `tipo` (assinatura/avulso), `status` (pendente/processando/sucesso/erro), `resultado` (jsonb do n8n), `situacao_geral` (regular/atencao/irregular), `tem_pendencias`, `proxima_validade`, valor cobrado, `error_code`/`error_message`, `executado_em`.

**Models com lógica completa:**
- `MonitoramentoAssinatura` — `isPendenteExecucao()`, `agendarProximaExecucao()` (seta `ultima_execucao_em` + `proxima_execucao_em = now + frequencia_dias`), `pausar()`, `reativar()`, `cancelar()`, scope estático `pendentesExecucao()` (assinaturas ativas com `proxima_execucao_em <= now`), accessor `frequencia` (diario/semanal/quinzenal/mensal).
- `MonitoramentoConsulta` — helpers de status, `marcarProcessando()`, `marcarSucesso()`, `marcarErro()`, scopes `comPendencias`, `porSituacao`, `validadeProxima`, `ultimaPorParticipante`, `publicErrorUi()`.

**CRUD de assinatura funcional** (`MonitoramentoController` + rotas `app/monitoramento/assinatura*`):
- `POST /app/monitoramento/assinatura` → `criarAssinatura` — aceita participante único ou array, valida frequência, plano ativo, ownership, evita duplicada, seta `proxima_execucao_em`.
- `POST .../assinatura/{id}/pausar` → `pausarAssinatura`
- `POST .../assinatura/{id}/reativar` → `reativarAssinatura`
- `DELETE .../assinatura/{id}` → `cancelarAssinatura`

**Leitura na UI:** `ConsultaController` e `ParticipanteController` carregam `$participante->assinaturas` apenas para exibir o badge "Monitoramento ativo/pausado" no perfil do participante.

**Outros rastros:** `users.alertas_monitoramento` (boolean, default true).

### O que NÃO existe (o "sem funcionalidade")

- **Motor de execução** — nenhum scheduled command. `routes/console.php` só tinha os comandos de alertas e expiração do trial. Nada varria `MonitoramentoAssinatura::pendentesExecucao()`.
- **Débito recorrente** — o campo de valor cobrado existia na tabela, mas nada o populava; não havia integração com `SaldoService` no fluxo de assinatura.
- **Disparo n8n recorrente** — não há webhook dedicado nem payload para a consulta agendada.
- **Recebimento do resultado** — nenhum endpoint que receba o retorno do n8n e chame `marcarSucesso()`/`agendarProximaExecucao()`.
- **Notificação de mudança de situação** — nada compara o resultado novo com o anterior para alertar regressões (regular → irregular).
- **UI de gestão da assinatura** — as rotas de CRUD existem, mas falta confirmar se há tela onde o usuário escolhe frequência/plano e vê o histórico de execuções.

## Fluxos (alvo — a refinar no brainstorming)

1. **Criar assinatura** — já existe. Usuário escolhe participante(s) + plano + frequência → `MonitoramentoAssinatura` com `proxima_execucao_em` agendado.
2. **Execução agendada** — *a implementar.* Scheduler dispara command → `pendentesExecucao()` → para cada assinatura: valida saldo, debita saldo, cria `MonitoramentoConsulta` (tipo `assinatura`, status `pendente`), dispara webhook n8n, chama `agendarProximaExecucao()`.
3. **Retorno n8n** — *a implementar.* n8n consulta as fontes e devolve → endpoint marca `MonitoramentoConsulta` como `sucesso`/`erro`, persiste `resultado`/`situacao_geral`/`proxima_validade`.
4. **Alerta de regressão** — *a implementar.* Comparar `situacao_geral` da execução nova com a anterior; se piorou, gerar alerta.

## Gaps / Plano de fases

- [x] Fase 1 — Motor de execução: command `monitoramento:executar-pendentes` (2 sweeps: vencidas + retries), débito via `SaldoService`, `MonitoramentoConsulta`, disparo via `DispararConsultaMonitoramento`, reagendamento.
- [x] Fase 2 — Contrato n8n: webhooks dedicados (`WEBHOOK_MONITORAMENTO_CNPJ_PARTICIPANTE_URL`/`_CLIENTE_URL`), endpoint de retorno `receiveMonitoramentoConsulta` finalizado (avaliação + refund em erro).
- [x] Fase 3 — Saldo insuficiente: pausa a assinatura + alerta in-app (`assinaturaPausadaSemSaldo`).
- [x] Fase 4 — Alerta de mudança de situação: `AvaliarMudancaSituacao` + `MonitoramentoNotifier`/`AlertaCentralNotifier` (piora/melhora/pendências/certidão vencendo).
- [x] Extra — Suporte a `cliente` além de `participante`: schema (`cliente_id`), models, CRUD e UI.
- [x] Retry automático: consulta de retry via `parent_consulta_id`, ~1 dia de espera, 3 tentativas → pausa + alerta.
- [x] Fase 5 — UI de gestão: partials compartilhados `_assinatura-painel` (com custo mensal estimado + total já consumido) e `_assinatura-historico`, incluídos nas telas de participante e cliente. Paridade no cliente (painel + pausar/reativar/cancelar). `$totalConsumido` exclui `status='erro'` (estornados).
- [ ] Validação end-to-end com o workflow real do n8n (branch recorrente que devolve o resultado pro endpoint de monitoramento).
- [x] Fase 7 — Cobertura à la carte: gate no catálogo, tela `/app/monitoramento/nova`, diff por fonte. Ver a seção "Cobertura à la carte (2026-08-16)" no topo.
- [x] Catálogo de fontes num partial compartilhado entre as duas telas, com teste de paridade.
- [ ] Coluna `parametros` (jsonb) na assinatura, para destravar as 10 fontes de `requer_dados`.
- [ ] Módulo JS comum para filtro/paginação/kits (hoje duplicado nas duas telas).

## Refatoração 2026-08-17 — o monitoramento deixa de ter vitrine própria

**Decisão (2026-08-17, Felipe):** `/app/monitoramento` vira **painel de acompanhamento** dos
monitorados e das atualizações deles; contratar passa a ser uma etapa da revisão de
`/app/consultas`. Motivo: a vitrine de `/app/monitoramento` (nascida em 2026-08-16) é o MESMO
`CatalogoFontesAvulsas` da consulta, reskinado — duas vitrines para um catálogo só, com o risco de
divergência que este doc já registrou. E o produto não converte onde está: **8 assinaturas ativas /
2 ciclos rodados** contra **100 `consulta_lotes`** e 827 participantes (medido em prod 2026-08-17).
Quem já escolheu fontes e alvos é quem tem intenção de repetir.

**F0 (pré-requisito) — ✅ CONCLUÍDA 2026-08-17:** matriz de aplicabilidade `(fonte, alvo)` —
[`../../../plataforma/camada-consultas/aplicabilidade-por-alvo.md`](../../../plataforma/camada-consultas/aplicabilidade-por-alvo.md).
Era **bloqueante**: assinatura congela o par `(fontes, alvo)` e roda para sempre, e
`monitoramento_assinaturas.grupo_id` aceita grupo misto PF/PJ. Contratar antes da F0 congelaria a
INTERSEÇÃO e cobraria um conjunto menor todo ciclo, em silêncio. O 422 anterior ao menos gritava.

- [x] **F1 — `/app/monitoramento` vira o painel.** ✅ **ENTREGUE 2026-08-17** — ver
      "F1 entregue" logo abaixo.
- [x] **F2 — contratar dentro da revisão de `/app/consultas`.** ✅ **ENTREGUE 2026-08-17** — ver
      "F2 entregue" logo abaixo.
### F1 entregue (2026-08-17)

`/app/monitoramento` responde pelo PAINEL (route name `painel` intacto — name é identidade interna,
URI é endereço); `/painel` responde 301 (`painel.legado`). A vitrine **não morreu**: desceu para
`/app/monitoramento/contratar`, fora da sidebar e do Ctrl+K. Matá-la antes da F2 deixaria a
assinatura por-fonte sem tela nenhuma — sobraria o `<select>` de planos/kits do `modal-monitorar`,
que alcança um punhado das 51 monitoráveis, e os dois botões "Monitorar esta seleção" da consulta
apontariam para o nada. Ela sai no commit da F2.

**A tela abre por "Precisa de você"** — `App\Services\Monitoramento\PrecisaDeVoce`, que **não
recalcula nada** ([[feedback-fonte-unica-entre-features]]): a piora vem do `DiffPorFonte` (o mesmo
que alimenta o alerta) e a janela de validade é a constante do `AvaliarMudancaSituacao`, que virou
`public` justamente para não existir um segundo 30. Ordem = a do painel de processos: piorou →
certidão a vencer (<30d) → pausado (sem saldo primeiro). O quieto não é bloco: é a lista, que passou
a abrir **na mesma ordem** (`urgencia` 0..3 no map do controller) — apontar "a Alfa piorou" no topo
e deixar a Alfa na 14ª linha obriga o usuário a procurar o que a tela acabou de apontar.

Pontos que só apareceram no render (chromium, 1440×900, cenário de 4 monitorados):

- 🔴 **A linha do alvo que piorou exibia `Regular` em verde**, logo abaixo do bloco vermelho que o
  denuncia. Não é bug do badge: ele mostra `situacao_geral`, que resume o ciclo olhando só as
  certidões de regularidade + situação cadastral — protesto, CADIN e sanção não o movem (é o buraco
  que o `DiffPorFonte` fechou). São dois fatos; calar o segundo faz o primeiro parecer defeito.
  Entrou o selo `piorou` ao lado, condicionado a `urgencia === 0`.
- **Piora velha não é fila de trabalho.** O bloco só olha ciclos dos últimos 45 dias
  (`JANELA_PIORA_DIAS`): uma piora de três meses atrás já gerou alerta e já foi lida — repeti-la
  todo dia no topo é o que ensina o usuário a ignorar o bloco. Ela continua na lista, como estado.
- **`row_number()` em vez de N queries.** Os dois últimos ciclos de sucesso de todas as assinaturas
  saem numa consulta só; a tela já fazia 1 query por assinatura para a "última execução", e o diff
  somaria mais duas — carteira de 300 abriria o painel com ~900 consultas.
- **Vocabulário de validade é próprio, não `PrazoRelativo`.** Aquele mede distância até o INÍCIO de
  um prazo processual e o docblock dele **proíbe** que suas palavras sugiram vencimento; aqui o fato
  é vencimento (`vence em 6 dias` · `venceu há 3 dias`).

O `modal-monitorar` continua vivo: é o único caminho para monitorar em massa por busca/grupo. Vira
deep-link para `/app/consultas` quando a F2 aceitar grupo como alvo.

Testes: `tests/Feature/Monitoramento/PainelMonitoramentoAcaoTest.php` (9) — piora nomeada, melhora
que não é ação, piora velha ignorada, janela de validade, pausa por saldo na frente, ordem da lista,
os dois estados vazios e o isolamento por usuário. `TelaNovaAssinaturaTest` (que cobria a vitrine)
foi substituído na F2 por `ContratarNaConsultaTest`.
Suíte medida: 1.109 verdes (Monitoramento + Advocacia + Sidebar + Entitlements/Fase5).

⚠️ **No deploy, `route:cache` é obrigatório** ([[feedback-deploy-route-cache]]): a URI do painel
mudou e o sidebar referencia a rota.

### F2 entregue (2026-08-17) — pipeline única

`/app/consultas` é a **única** porta: etapa 1 catálogo · etapa 2 alvos e dados · **etapa 3 revisão e
frequência**. O bloco "Com que frequência" tem `Apenas uma vez` (default, primeira opção) mais as
quatro cadências; qualquer resposta diferente de `uma_vez` faz o **mesmo POST** cobrar a consulta de
hoje e contratar a repetição. A vitrine `/app/monitoramento/contratar` e o endereço `/nova`
respondem **302 para `/app/consultas`** (302 e não 301: link salvo não pode morrer, e 301 fica no
cache do browser para sempre). `MonitoramentoController::nova()`, `prefillDaConsulta()`,
`monitoramento/nova.blade.php` e `public/js/monitoramento-fontes.js` foram **apagados**.

| Peça | Onde |
|---|---|
| Mapa `chave → dias` (fonte única) | `app/Support/FrequenciaMonitoramento.php` |
| Criação/merge da assinatura + ciclo 1 | `app/Actions/Monitoramento/ContratarRecorrencia.php` |
| Contratação no mesmo POST | `ConsultaController::executarFontes` (param `frequencia`) |
| Segundo número da revisão | `ConsultaController::calcularCustoFontes` → chave `monitoravel` |
| Bloco de frequência + avisos | `resources/views/autenticado/consulta/fontes.blade.php` (etapa 3) |

Decisões que o código garante (e por quê):

- 🔴 **O lote recém-rodado É o ciclo 1.** Cada assinatura nasce com uma `MonitoramentoConsulta`
  apontando para `consulta_lote_id` e `proxima_execucao_em = agora + N dias`; o
  `FinalizarCicloMonitoramento` entra no `then()` do MESMO batch, então o diff do ciclo 2 já tem
  base de comparação. Sem isso o scheduler dispararia no mesmo dia e o cliente pagaria duas vezes.
- 🔴 **`creditos_cobrados = 0` no ciclo 1** — quem cobrou foi o lote; repetir o valor contaria a
  mesma cobrança duas vezes em todo relatório de consumo.
- 🔴 **Merge, não insert.** As uniques usam `plano_id`, NULL no à la carte, e em Postgres
  `NULL != NULL`: nada no banco impedia duplicata. Contratar de novo o mesmo alvo **une** as fontes,
  aplica a frequência nova e **reativa** (pausa velha calaria o produto).
- **Fonte não-monitorável roda hoje e fica de fora da assinatura, NOMEADA** (`freq-barradas` na
  etapa 3 e `monitoramento.barradas` na resposta). Bloquear o lote inteiro obrigaria a voltar à
  etapa 1; sumir em silêncio faria o cliente achar que vigia o que ninguém vigia.
- **A assinatura congela `Matriz::fontesDe($alvo)`**, a linha daquele alvo — nunca a interseção do
  lote: o que já não se aplica a este CNPJ não passa a se aplicar por estar no carrinho de outro.
- 🔴 **Requisito de PF só barra alvo PF** (`motivoNaoMonitoravel($chave, $tipoPessoa)`). O gate
  julgava a fonte sem o tipo em mãos, e `cnd_federal` pede `birthdate` — a CND Federal saía do
  monitoramento de **toda pessoa jurídica**, que é a assinatura mais vendida do produto. Sem o tipo
  (é o caso do `criarAssinatura`, que julga antes de conhecer o alvo) o corte segue conservador.
- **O `?alvo=participante:12,cliente:3` migrou para `/app/consultas`**: era o formato do "Monitorar
  esta seleção" da tela do lote, que conhece ids e não documentos. Sem aceitá-lo, o atalho levaria
  as fontes e perderia a carteira. `?frequencia=mensal` abre a etapa 3 com a repetição marcada.

O `modal-monitorar` do painel **continua vivo**: é o único caminho para monitorar um GRUPO (alvo
dinâmico) e para adicionar membros a um grupo já monitorado. `criarAssinatura` idem — é o endpoint
dele.

Testes: `tests/Feature/Monitoramento/ContratarNaConsultaTest.php` (13).

⚠️ **No deploy, `route:cache` é obrigatório** ([[feedback-deploy-route-cache]]): `/contratar` e
`/nova` mudaram de destino.

- [ ] **F3 — `requer_dados` (10 fontes).** Coluna `dados_congelados` jsonb em
      `monitoramento_assinaturas` — **editar a migration existente** `2026_01_14_000003_...`, nunca
      criar nova. A etapa 2 de `/app/consultas` já coleta os campos. (`sensivel` deixou de ser
      barreira em 2026-09-01 — a finalidade declarada viaja com a assinatura; ver a seção acima.)

## Testes

14 arquivos de teste Pest em `tests/Feature/` (33 testes / 84 assertions, verdes): schema,
models (`alvo()`/`retryCount()`), config de webhook, notifier, as duas Actions, os dois
sweeps do command, agendamento, endpoint de retorno, CRUD de cliente e as duas mudanças de UI.

## Decisões já tomadas

- 2026-01-14 — Schema de `monitoramento_assinaturas` / `monitoramento_consultas` criado; frequência guardada em dias (`frequencia_dias`), default 30 = mensal.
- CRUD de assinatura implementado no `MonitoramentoController` (data não rastreável — `docs/` fora do git).
- 2026-05-14 — Cadência diária (`dailyAt('04:00')`); saldo insuficiente → pausa + alerta; erro de ciclo → retry separado (`parent_consulta_id`), ~1 dia, 3 tentativas → pausa; alerta só in-app; webhook dedicado (mesmo workflow n8n da consulta de CNPJ); suporte a `cliente`; frequência só Mensal no MVP.

## Decisões em aberto

- Como o custo recorrente aparece para o usuário antes de ele assinar.
- Tela de gestão/histórico de execuções da assinatura (Fase 5).
- Quando ativar frequências quinzenal/60 dias (hoje "em breve" desabilitadas; o accessor `frequencia` rotula >15 dias como `mensal` — ajustar quando 60 dias entrar).

## Log de progresso

- 2026-12-21 — `AssinaturaAlaCarteTest` cobre seleção mista, aliases antigos, cadastro gratuito e ausência de finalidade após retirada. `DiffPorFonteTest` distingue o histórico paulista da consulta nacional.

- 2026-09-02 — **Painel refeito para explicar a cobertura.** `/app/monitoramento` deixou de
  apresentar a carteira como tabela administrativa e passou a usar uma ficha responsiva única por
  alvo. A ficha nomeia cada fonte/checagem acompanhada (inclusive nos planos legados), informa em
  linguagem direta o estado, a última e a próxima verificação, frequência e custo, e explica o que
  ocorrerá no ciclo seguinte. Cabeçalho ganhou a âncora navy do design system, resumo da carteira,
  ações com hierarquia e um bloco didático de três passos. Fonte sensível temporariamente fora do
  ciclo aparece nomeada; nenhum item contratado some em silêncio.

- 2026-08-17 — **F1: `/app/monitoramento` vira o painel.** A tela do produto deixou de ser uma
  tabela de assinaturas com a data da próxima execução e passou a abrir por "Precisa de você"
  (`PrecisaDeVoce`): piorou → certidão a vencer → pausado, com a lista abaixo na mesma ordem. O
  motor já detectava os três e os três só viravam notificação. A vitrine desceu para
  `/app/monitoramento/contratar` (fora da sidebar e do Ctrl+K) em vez de morrer: a F2 ainda não
  existe, e sem ela a assinatura por-fonte ficaria sem tela. Achado no render: a linha do alvo que
  acabou de piorar mostrava `Regular` em verde, porque `situacao_geral` não enxerga protesto —
  entrou o selo `piorou` ao lado. 9 testes novos; 1.109 verdes nas suítes tocadas.

- 2026-05-14 — Doc criado. Mapeados os rastros existentes (schema + models + CRUD prontos; motor de execução ausente).
- 2026-05-14 — Brainstorming + spec + plano (15 tasks TDD). Motor implementado: 14 commits na branch `feat/monitoramento-continuo-motor`, 33 testes verdes, Pint aplicado. Falta validação end-to-end com o n8n.
- 2026-05-14 — Fase 5 (gestão): spec + plano dedicados, 4 tasks TDD. Partials compartilhados de painel e histórico nas telas de participante e cliente, custo recorrente, paridade de gestão no cliente. Suíte de monitoramento: 39 testes verdes. Falta só o teste manual de browser e a validação end-to-end com o n8n.
- 2026-08-16 — Fase 7 (cobertura à la carte). O produto só vendia kit; o motor já sabia rodar por fonte. Entraram: `chavesMonitoraveis()`/`motivoNaoMonitoravel()`/`fontesNaoMonitoraveis()` no catálogo (51 monitoráveis medidas), gate no `criarAssinatura`, tela `/app/monitoramento/nova` com trilha de 3 etapas e estimativa mensal, e `DiffPorFonte` + dois tipos novos no `CatalogoAlertas`. Dois bugs achados no caminho: o `array_intersect` do `criarAssinatura` descartava fonte inválida em silêncio (assinava e cobrava a menos, sem avisar), e a aba Grupo receberia ids `cliente:N` do endpoint de grupos, que dariam 403 no ativar. 573 testes de Monitoramento verdes. Commits `d57ccc51` e `545d2828`.
- 2026-08-17 — Porta + comportamento único. A sidebar e o Ctrl+K passam a abrir o CATÁLOGO
  (`/app/monitoramento`) em vez do painel — a vitrine tinha uma entrada só, um botão dentro da
  gestão; o botão `Painel` do header vira ação primária com contagem para quem já assina.
  Filtro, paginação, chips e "selecionar todas" saíram das duas telas para
  `public/js/catalogo-fontes.js` (layout, não view): −201 linhas aqui, −330 no
  `consulta-fontes.js`, e o monitoramento herdou os 4 comportamentos que a cópia não tinha.
  Achado no caminho: o `<script>` desta view não declarava `data-spa-init`, então na 2ª visita
  SPA a tela ficava inteira sem religar, muda e sem erro no console. Verificado com chromium +
  CDP nas duas telas e numa ida e volta real pela sidebar.
- 2026-08-17 — Trilha compartilhada, multi-alvo e a ponte da consulta. A trilha virou o partial
  `consulta/partials/_trilha-etapas.blade.php` + `public/js/trilha-etapas.js` (layout), com os ids
  derivados de um `prefixo` (`etapa` aqui, `mon` lá); a cópia daqui pintava só a bolinha do número
  — sem "Etapa N de 3", sem `aria-current`, sem cursor `not-allowed` no passo bloqueado e com o
  travessão do resumo vazio sempre à vista. A etapa 2 passou a aceitar **vários alvos** (o
  `criarAssinatura` já aceitava `participantes[]`/`clientes[]`; era a tela que mandava um só), com
  o custo por ciclo multiplicando e dizendo `N alvos × R$ X por alvo`. E a consulta avulsa ganhou
  a saída **"Monitorar esta seleção"** (etapa 3 e tela do lote) que chega aqui por
  `?fontes=…&alvo=…`. Medido no navegador: prefill marca 2 de 3 fontes e nomeia a barrada no
  aviso, abre direto na etapa 3, 2 alvos = R$ 4,00/ciclo, e a ida/volta SPA não vaza o prefill da
  URL anterior.
- 2026-08-17 — **Kits iguais nas duas vitrines.** O descarte do kit com fonte não-monitorável caiu:
  o kit aparece reduzido, com `N de M`, o que saiu e por quê, e o aviso de que o parcial perde o
  desconto (pode custar mais que o inteiro da consulta). Medido no navegador: os **mesmos 12 kits**,
  na mesma ordem, nas duas telas — antes o monitoramento mostrava 3.
  🔴 **Achado não corrigido:** `motivoNaoMonitoravel()` aplica `requisitos_pf` sem olhar o tipo de
  pessoa, então **CND Federal** (que só pede `birthdate` quando o alvo é PF) sai como
  `requer_dados` até para CNPJ — e some de 6 dos 12 kits. Vale para `cadastro_pf`,
  `bcb_valores_receber` e `certidao_mpt` também. Destravar é decisão de produto (mudaria o que se
  pode assinar), não faz parte desta entrega.
- 2026-08-16 — Catálogo compartilhado de verdade. `fontes.blade.php` (1.382 linhas) cedeu o bloco do catálogo e os painéis de cobertura para dois partials, e caiu para 518; a extração foi verificada com um teste temporário que renderizava a tela antes e depois e comparava o HTML — idêntico. A tela de monitoramento passou a incluir os mesmos partials e mudou de `/app/monitoramento/nova` para `/app/monitoramento` (301 no endereço antigo). Um teste de paridade compara as fontes listadas nas duas telas e falha se divergirem.
- 2026-05-14 — Fase 6 (view central): spec + plano dedicados, 11 tasks TDD. `/app/monitoramento/clientes` (Painel) com 4 KPIs + listagem + filtros + modal de "Nova assinatura" (2 etapas, autocomplete via `/buscar-alvo`), `/historico` refatorado com filtro de tipo e coluna Tipo, `/alertas` novo (filtra `categoria='monitoramento'` com KPIs de Não lidos/Críticos/7d), `/clientes` (stub) virou redirect 301 → painel, sidebar com grupo Monitoramento (Painel/Histórico/Alertas/Grupos). 64 testes Monitoramento verdes (era 34; 30 novos). Falta validação manual de browser + end-to-end com n8n.

- 2026-09-27 — Contratação ganhou entrada própria pelo painel e resultado; piloto de consulta avulsa passou a duas etapas sem frequência. Validação: suítes ConsultaPorAlvoTest + ContratarNaConsultaTest (45 testes, 192 assertions).
- 2026-10-14 — **Spec da renovação automática de certidões** (modo `vencimento` da assinatura + aba Vencimentos em Consultas): [`renovacao-certidoes.md`](renovacao-certidoes.md). Pendente de implementação.
- 2026-10-14 — **Renovação automática de certidões implementada** (modo `vencimento`, aba Vencimentos, resumo único), atrás de `CERTIDOES_RENOVACAO_HABILITADA`; e2e e flag aguardam o Felipe. Ver [`renovacao-certidoes.md`](renovacao-certidoes.md).
- 2026-10-14 — Renovação: e2e pago e visual OK; piloto liberado para admin; falta o agendador ao vivo (15/10) e ligar para clientes. Ver [`renovacao-certidoes.md`](renovacao-certidoes.md).
- 2026-10-16 — Renovação de certidões avisa antes (3 dias, falta de saldo) e depois de toda execução, no resumo das 18h. Ver [`renovacao-avisos.md`](renovacao-avisos.md).
- 2026-10-28 — **Gate derivado: o catálogo deixa de oferecer assinatura onde há produto melhor, dinheiro de terceiro ou nenhum sinal.** `CatalogoFontesAvulsas::motivoNaoMonitoravel()` recebe o MODO (`frequencia`|`vencimento`; modo desconhecido lança) e ganha três motivos, todos derivados do código da fonte, nunca de lista escrita à mão: `repasse` (`FontePrecoDinamico`, barra a CRIAÇÃO nos dois modos), `tem_vigilancia` (`FonteProcessual` + Vigilância ligada + `VigilanciaPartes::cobreFonte()`) e `muda` (em `SEM_VEREDITO` sem chip de contagem). Precedência: `indisponivel > repasse > tem_vigilancia > muda > sensivel > requer_dados`. Recusa carrega DESTINO (`destino_url`/`destino_label`), e `config('monitoramento.gate.excecoes')` reabre sem deploy — só `tem_vigilancia` e `muda`, jamais `repasse`, `sensivel` (trava LGPD) ou `requer_dados` (inviabilidade). Certidão renovável **não** é barrada, apenas sugerida: barrá-la desligaria `situacao_geral` para toda assinatura por frequência. Partição medida em produção (frequência, sem finalidade, 209 disponíveis): monitorável 83, `requer_dados` 63, `tem_vigilancia` 40, `repasse` 9, `muda` 7, `sensivel` 7. Remover a exclusão de duas etapas em `RenovacaoCertidao::fonteEmiteCertidao()` **não** liberou as 7 fontes de TJSP/TJRJ para renovar: elas já renovavam (as linhas de `certidoes` saem do `ProcessarConsultaJob` pelo próprio `FonteDocumentoVigente` + `documentoComVigencia()`, e `motivoInelegivel()` nunca consultou esse predicado). O efeito medível é que `sugerirRenovacao()` passou a listá-las; a janela assíncrona de 8 dias úteis já existia. 🔴 **Lacuna conhecida:** o gate barra a CRIAÇÃO nos dois modos, mas o ciclo de renovação nunca consulta `motivoNaoMonitoravel`, e `monitoramento:migrar-para-vigilancia` recusa tudo que não é `MODO_FREQUENCIA`. Uma renovação de `certidao_florestal_mg` (R$ 79,80 de emolumento a cada 120 dias) ligada antes desta branch continuaria pagando, e a ferramenta feita para isso a recusa. Exposição medida hoje: zero; correção não feita. Spec: `docs/superpowers/specs/2026-10-27-gate-derivado-monitoramento-design.md` (local).
- 2026-10-28 — **Freio de consumo passa a proteger por padrão.** `EntitlementService::consumptionCap()` deriva `max(piso, 3 × mensalidade)` quando `limite_consumo_automatico` é null (antes devolvia 0 = sem teto, e 0 de 9 contas ativas tinham limite). Resolve o DONO da conta e lê `max(preço do plano, acordo['mensalidade_centavos'])`. `0` explícito segue significando "sem teto". Valores em `config/monitoramento.php` (`MONITORAMENTO_FREIO_*`); calibragem: maior consumo mensal real medido = R$ 70,40. E o adiamento passou a mostrar os NÚMEROS: `freioAtuou` carrega consumo e teto — o vão real não era a ausência de aviso, era o aviso não dizer quanto de qual limite.
- 2026-10-28 — **Diff compara CONTAGEM onde não há veredito**, então fonte de dado deixa de ser muda. `DiffPorFonte::contagens()` compara `total_registros`/`total_processos`/`total_areas` entre ciclos, sem `piorou` e sem cor (achar não é sempre boa notícia), só onde a fonte não produz bucket, e ignora origem em falha. Novo alerta `monitoramento_contagem_mudou`, com o teto de 10 aplicado ao TOTAL do ciclo. 🔴 De quebra, consertado bug PRÉ-EXISTENTE: `fonteMudou` não passava `dedup_extra`, então 8 fontes piorando no mesmo ciclo colapsavam em **1 alerta** gravado.
- 2026-10-28 — **Freio: tela, gravação e leitura passam a ser a MESMA linha.** O teto derivado vale também para conta sem assinatura (piso) e o painel agora mostra o freio nesse caso (sem campo de edição); `definirLimiteConsumo` grava na assinatura ATIVA do DONO (`EntitlementService::assinaturaDoFreio`) e responde 409 honesto quando ela não existe (antes: 409 só por falta de linha própria, ou "atualizado" sem efeito numa assinatura cancelada). O "padrão" exibido vem de `tetoPadraoDoFreio()` (3× a mensalidade, piso R$ 150), não mais do saldo incluso do plano. Testes: `FreioVisivelTest`.
- 2026-10-28 — Pendente de humano, não de código: os textos de recusa esperam aprovação e a UI não foi validada em light/dark nem no celular.
- 2026-10-29 — **Conta sem assinatura ativa deixa de ter teto derivado** (`derivarTeto()` devolve 0 = sem teto). Não há mensalidade de onde derivar nem campo onde gravar, e o aviso do freio mandava ajustar um limite inalcançável; ali o saldo é o limite real. O piso de R$ 150 segue valendo para assinatura ATIVA de mensalidade 0 (Gratuito, ou Personalizado sem valor no acordo). O painel já tratava o caso: cabeçalho "Limite de gastos automáticos" + "Disponível com uma assinatura de monitoramento", sem número e sem campo. Testes alinhados em `FreioDefaultTest`, `FreioVisivelTest`, `MonitoramentoFase5Test` e `EntitlementServiceTest` — este último ainda afirmava o comportamento PRÉ-freio ("não cria teto escondido") e já falhava antes desta mudança.
- 2026-10-29 — Assinatura #104 migrada e conferida no banco: Vigilância #39 ativa (cliente 618, tribunal `8.13`, grau 1, próxima varredura 05/11), assinatura em `cancelado`, 5 linhas de `monitoramento_consultas` preservadas, franquia 10 com 9 livres. **Nenhuma assinatura em `modo=frequencia` resta no sistema.** E o `config:cache` não estava pendente: o cache foi regravado em 28/10 19:23:14 e os 4 workers subiram 19:23:25, 11 s depois — `monitoramento.freio.*` e `monitoramento.gate.excecoes` resolvem hoje em app, worker e scheduler (medido, não inferido).
