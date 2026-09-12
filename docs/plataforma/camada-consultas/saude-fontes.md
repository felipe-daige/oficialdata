---
status: em-andamento
atualizado: 2026-09-08
owner: Felipe
tags: [plataforma, camada-consultas, saude-fontes]
---

# Saúde das fontes — breaker, pendura e entrega diferida

> **Status:** em andamento (spec fechada 2026-08-04)
> **Owner:** Felipe
> **Backlog:** `docs/backlog.md`

## Contexto

Antes desta feature, o OficialData não sabia quando uma origem externa caía. Um cliente viu a CND
Federal falhando nos testes do user 1 e sugeriu o óbvio: monitorar, marcar a fonte como indisponível
e parar de vender até voltar.

O estado anterior era todo **manual e reativo**:

- `IntegracaoStatus` + `/app/status` existiam, mas o status era digitado por um admin. Ninguém digitava.
- `CONSULTAS_FONTES_PAUSADAS` (env) tirava a fonte da venda de verdade (`pronta()=false`), mas exigia
  alguém perceber a queda, editar `.env` no host e recriar containers.
- A falha virava **estorno** no fechamento do lote (`ResultadoFonte::ehFalhaEstornavel()`: `fatal` e
  `retry`) e o cliente ficava com a mão vazia e a instrução implícita de tentar de novo sozinho.
- O auto-retry existente (`consultas.retry.auto`: 2 tentativas, cooldown 15s) vivia **dentro do job**
  e morria com ele. Não sobrevivia a uma origem que ficava 3 horas fora.

O resultado era o pior dos mundos: vendíamos fonte morta, cobrávamos, estornávamos, e o cliente
descobria a instabilidade antes de nós.

## Objetivo

1. **Detectar** queda de origem sozinho, com evidência boa o bastante pra não punir fonte saudável.
2. **Parar de vender** a fonte enquanto está fora, sem quebrar o resto do kit.
3. **Pendurar** a consulta que falhou por culpa da origem, retestar em backoff e **entregar depois**,
   avisando por e-mail — sem o cliente fazer nada.
4. **Segurar o dinheiro** durante a pendura em vez de estornar e recobrar.
5. Publicar tudo em `/app/status`, digerível, separando operação atual de fontes em desenvolvimento.

## Base existente na abertura da task (o que foi reusado)

| Peça | Onde | Papel no desenho novo |
|---|---|---|
| `IntegracaoStatus` (+ `/app/status`, `StatusController`) | `app/Models/IntegracaoStatus.php` | Virou o destino do status **automático**. Fonte única de incidentes — não criar painel paralelo. |
| `consultas.fontes_pausadas` (env) | `config/consultas.php` | Continua sendo a pausa **operacional manual**, e **vence** o automático. |
| `Fonte::pronta()` / `aplicavelPara()` | `app/Services/Consultas/Contracts/Fonte.php` | Gate já existente de "não vende, não cobra" — ganha a saúde como mais um insumo. |
| `ClassificadorCodigo` + `consultas.codigos` | `app/Services/Consultas/` | Classes `retry`/`fatal`/`erro_participante`. Insumo secundário — o sinal primário é `billable`. |
| `RetryConsultaService` + `FecharRetryService` | idem | Continua sendo o retry **pago e manual** dos erros que são do alvo, não da origem. |
| `CertidaoPedido` + `certidoes:verificar-pedidos` (everyMinute) | `app/Models/`, `routes/console.php` | **Precedente exato** de pendura + poll + entrega diferida + e-mail. A fila nova copia esse padrão. |
| `CatalogoFontesAvulsas::precificar()` | `app/Services/Advocacia/` | Já rateia o desconto do kit **por fonte** (`ratearFixo` fecha exato). Resolve o rateio do kit sem regra nova. |

## Modelo

### Duas funcionalidades independentes

O desenho tem **dois mecanismos separados**, que compartilham a origem do evento (a falha) e nada mais:

| | **Disponibilidade** (breaker) | **Reteste** (pendura) |
|---|---|---|
| Escopo | a fonte, global | uma consulta, de um cliente |
| Decide | vende ou não vende | entrega depois |
| Persistência | `integracao_statuses` | tabela `pendencias` |
| Dispara com | agregação de votos | **qualquer** falha de origem, sozinha |

**Uma falha isolada já pendura e já retesta**, com a fonte 100 % operacional — a pendura não espera o
breaker abrir. O breaker é um observador que só decide se a fonte continua à venda.

**Exceção — o breaker coordena a sonda.** Enquanto a fonte está `fora`, as pendências **suspendem as
escadas individuais** e passam a seguir uma **única** sonda da fonte. Sem isso, 50 pendências numa
fonte morta viram 50 chamadas pagas a cada 5 minutos. Breaker fechou, todas redespacham de uma vez.

### Estados (4, com rótulo suave)

O valor gravado em `integracao_statuses.status` **não muda** (já há linhas em produção). Só o rótulo:

| valor (banco) | rótulo | vende? | cor |
|---|---|---|---|
| `operacional` | Operacional | sim | `#047857` |
| `degradado` | **Instável no momento** | sim, com aviso | `#b45309` |
| `fora` | **Indisponível no momento** | **não** | `#dc2626` |
| `manutencao` | Em manutenção | não | `#2563eb` |

`degradado`/`fora` mantidos como valores para não migrar dados; a UI nunca mostra as palavras
"degradado" nem "fora do ar".

### Sinal primário: `billable`, não o código

**Regra dura:** só vota no breaker a falha em que o provedor **não cobrou** (`header.billable = false`).

- `billable = false` — a InfoSimples admite que não entregou. É culpa da origem. **Vota.**
- `billable = true` (`606`, `607`, `608`, `619`, `620`) — alguém respondeu alguma coisa; a origem está
  viva e o que não bate é o dado do alvo (nome divergente da base da PF, falta inscrição municipal,
  autorização GOV.BR pendente). **Nunca vota, nunca é retestado sozinho.**

Isso está alinhado com `docs/infosimples/README.md`: *"nunca inferir cobrança pelo código, persistir e
observar `header.billable`"*. O código só é usado como **peso**, nunca como veredito.

`612` (nada consta) e `611` (indeterminado) são resultado entregue — nem falha são.

### Piora progressiva do status

A fonte não pula de saudável pra morta: **piora conforme a evidência melhora**.

| Transição | Gatilho | Racional |
|---|---|---|
| `operacional` → `degradado` | 3 falhas **consecutivas sem nenhum sucesso** em 60 min — mesmo alvo permitido | Cobre a fonte de baixo tráfego, que nunca junta 3 alvos distintos e ficaria vendendo morta pra sempre. |
| → `fora` | 3 **alvos distintos** falhando (billable=false) em 10 min | Evidência forte: não é o dado de ninguém, é a origem. |
| → `fora` | 2 **alvos distintos** com `615` (billable=false) em 10 min | `615` = "origem oficial fora do ar", dito pelo provedor. Sinal mais forte que existe. |
| `degradado` → `fora` | um **alvo diferente** também falha | Promoção imediata: a suspeita virou prova. |
| qualquer → `operacional` | primeiro `200` | Sucesso zera votos e escadas. |

Contagem **deduplicada por `(fonte, alvo)`** dentro da janela: o mesmo CNPJ tentando 20 vezes vale
**1 voto**. Spam não abre `fora` — no máximo chega a `degradado`, que é o correto (3× `615` no mesmo
alvo é sinal, mas não prova queda global). O que promove é a **diversidade de alvos**, não o volume.

### O canário também vota — mas só por FORMA (2026-09-08)

O breaker acima é alimentado por consulta PAGA: alguém compra, a origem falha, o voto entra. Isso
deixa uma janela em que a origem já quebrou e ainda estamos vendendo — quem descobre é o cliente,
pagando. O `rpa:canario` fecha essa janela pelo mesmo breaker, sem custo:

| | Voto por consulta | Voto do canário |
|---|---|---|
| Custo | a chamada paga que falhou | **R$ 0** — o canário não emite nem protocola |
| Evidência | 3 alvos distintos com `billable=false` em 10 min | **1 checagem de forma reprovada** |
| Abre em | 3 votos | **na primeira** |
| Fecha com | primeiro `200` | corrida verde do canário |

🔴 **Só forma vota, nunca acesso.** Origem que não respondeu (`TIMEOUT`, `ORIGEM_INALCANCAVEL`) NÃO
tira a fonte da venda por aqui: pode ser o nosso IP, o nó do proxy, um azar da volta — e essa é a
falha transitória que o streak dos disjuntores de alvo já trata. Só `FORMA_INESPERADA`,
`SELETOR_AUSENTE` e `CLASSE_ILEGIVEL` provam defeito NOSSO, e esses não melhoram sozinhos.

🔴 **A corrida verde só reabre o que o canário derrubou.** `FonteSaudeService::MOTIVO_CANARIO`
prefixa o `motivo_auto`, e `reabrirSeDerrubadaPeloCanario()` confere o prefixo antes de reabrir. Sem
essa checagem, um canário verde devolveria à venda uma fonte que está `fora` por falha PAGA real —
o canário mede forma, não entrega, e quem descobriria seria o cliente.

**Por que aqui e não num disjuntor por alvo:** `FonteRegistry::indisponivel()` é o ponto único por
onde toda fonte passa — o docblock dele já dizia por que não mora numa classe base ("faria toda
fonte fora daquela hierarquia escapar do kill-switch em silêncio"). Um disjuntor por alvo teria de
ser religado à mão em cada fonte nova, e foi esse fio faltando que deixou a Pesquisa Prévia vendendo
com o portal do ONR quebrado. O mapa alvo→fontes vive no `ALVOS` do comando (o mesmo lugar que já é
obrigatório editar para um alvo existir), e `CanarioDisjuntorFormaTest` falha se um alvo novo não
declarar as fontes que vigia ou declarar chave inexistente.

### Cooldown por alvo (independente do breaker)

`(fonte, alvo)` que acabou de falhar entra em cooldown de 5 min. Nova tentativa no mesmo par **não
chama o provedor**: cai direto na fila e a tela responde "já está na fila, avisamos por e-mail".
Mata o spam antes de virar worker e dinheiro queimados, e mantém o breaker livre de ruído.

### Fechamento

Primeiro `200` fecha o breaker. Volta pra `operacional`, zera votos, e o mesmo tick redespacha
**todas** as pendências daquela fonte.

### Backoff

`5min · 30min · 1h · 2h · 4h · 8h · 16h · 32h` — soma **~63,6 h (2 dias e 15 h)**. Esgotada a escada
sem `200`, a pendura vira **falha conclusiva**.

Quem percorre a escada depende do estado da fonte:

- **Fonte `operacional`/`degradado`** — cada pendência segue a **própria** escada. É o caso de falha
  isolada: a fonte está de pé, aquela consulta deu azar, retesta sozinha e entrega.
- **Fonte `fora`** — as pendências **congelam** as escadas e passam a seguir uma **única sonda da
  fonte**, uma chamada por vez, nunca fan-out. É o que impede 50 pendências numa fonte morta de
  virarem 50 chamadas pagas a cada 5 minutos. Ao fechar o breaker, todas redespacham juntas.

O relógio da falha conclusiva (~63,6 h) conta desde a **primeira** falha, independente de quem está
tocando a escada — congelar a sonda não estende o prazo do cliente.

### Dinheiro: retenção, não estorno-e-recobra

Hoje `ehFalhaEstornavel()` (`fatal` + `retry`) estorna no fechamento do lote. Muda para:

- Falha **por origem** (billable=false) → **não estorna**. Marca `AGUARDANDO_FONTE` com o valor
  **retido** (o unitário exato que foi cobrado, `precosVenda[chave]`).
- Entregou (`200`) dentro da escada → a cobrança **fica**. Um evento de dinheiro só, sem recobrança
  surpresa e sem risco de saldo insuficiente travar a fila.
- **Falha conclusiva** → estorna automático + e-mail explicando.

**Falha conclusiva** é qualquer uma de:

1. `602` / `603` (slug removido do catálogo, serviço não habilitado na conta) — permanente por
   natureza, não se auto-cura por sonda. Estorna na hora e **alerta o admin**.
2. Reteste voltou `billable = true` — a origem respondeu; o problema é do alvo. Estorna a retenção e
   devolve pro caminho manual (`RetryConsultaService`) com a mensagem do que corrigir.
3. Escada de 32h esgotada sem `200`.

### Kit: só a fonte quebrada sai

`CatalogoFontesAvulsas::precificar()` **já distribui o desconto do kit por fonte** — desconto
percentual multiplica cada unitário; preço fixo é rateado por `ratearFixo()`, que fecha exato no
total. Esse mapa vira `precosVenda` no `ProcessarConsultaJob`, e o estorno atual já devolve o
unitário exato cobrado, com desconto aplicado.

Consequência: **zero mudança de precificação**. A fonte indisponível retém `precos[chave]`; as demais
do kit entregam e cobram normal, pelo mesmo preço de sempre. O cliente não perde o desconto do kit
porque uma origem caiu.

## Plugabilidade

Instrumentar o **provider**, não cada feature. Existem 9 chamadores hoje
(`ProcessarConsultaJob`, `VarreduraProcessos`, `VigilanciaPartes`, `DocumentoConsultaService`,
`CertidaoPedidoService`, `ExpandirPaginasJob`, `EmitirFichaJucespJob`, 2 comandos de smoke) e mais
virão.

**Detecção + status + bloqueio** nascem no `InfoSimplesProvider` (ou num decorator sobre
`ConsultaProvider`): toda feature — presente e futura — ganha de graça, sem escrever uma linha.

**Pendura + reprocesso** precisa de handler por feature, porque re-rodar uma consulta CNPJ não é a
mesma coisa que re-rodar uma varredura de processos. Contrato:

```php
interface PendenciaHandler
{
    public function tipo(): string;                  // 'consulta_cnpj' | 'processo' | 'vigilancia' | ...
    public function reprocessar(Pendencia $p): void; // redispara o job da própria feature
    public function descrever(Pendencia $p): string; // texto do e-mail e do banner
}
```

Feature nova pluga implementando 1 interface e registrando o handler. A tabela `pendencias` guarda
`tipo` + `referencia_id` (morph leve), fonte, alvo, tentativas, `valor_retido` e `proximo_reteste_em`.

**Pré-requisito original de código (entregue na F0):** `billable` só era **logado** no
`InfoSimplesProvider` e não subia no `RespostaProvider`. `billable` e `price` passaram a fazer parte
do DTO para materializar o sinal primário do desenho.

## `/app/status` — operação e roadmap sem falso incidente

A tela lista a **união do catálogo vivo com as integrações monitoradas**, sem virar uma parede.
`integracao_statuses` continua dona de incidentes, breaker e decisões manuais; o
`CatalogoFontesAvulsas` acrescenta o gate que realmente libera a venda (`Fonte::pronta()`, pausa e
saúde). A composição é read-only e em memória: fonte nova ou futura aparece mesmo sem linha
semeada, mas abrir a página nunca grava nem altera o status persistido.

- **Aba Serviços publicados:** contém somente as integrações já lançadas. O percentual e o bloco
  "precisam de atenção" são calculados sobre esse conjunto; fonte ainda não lançada não vira falso
  incidente nem reduz a disponibilidade publicada.
- **Aba Em desenvolvimento:** mantém todas as fontes futuras nominais, agrupadas e pesquisáveis,
  com a mensagem de que ficarão disponíveis em breve. Nada é omitido do catálogo.
- **Agrupamento por família** (Federais · Estaduais · Municipais · Judiciais · Sanções · Cadastrais ·
  Imóvel · Plataforma), cada grupo colapsável e fechado por padrão. Incidentes ficam visíveis sem
  interação no bloco de atenção acima; grupo fechado mostra hint com a contagem.
- **Linha por fonte:** nome, badge de status, "desde quando", motivo e observação de cobertura
  quando aplicável.
- **Previsão opcional:** o admin pode cadastrar `previsao_disponibilidade_em` tanto para fonte em
  desenvolvimento quanto para integração em manutenção. A tela só mostra data de hoje ou futura;
  campo vazio ou data vencida não produz texto de "prazo desconhecido" para o usuário.
- **Busca** por nome de fonte.
- Cores por `style="background-color: #hex"` inline, nunca classe Tailwind de cor (regra dura do
  design system).

## Admin: tudo gerenciável e observável

**Regra dura: nenhum limiar do desenho é constante no código.** Cada número desta spec (3 alvos, 10
min, 60 min, escada `5min…32h`, cooldown 5 min, teto de retenção) mora em `config/consultas.php` com
`env()`, e é **editável na tela** — mesmo padrão do preço por fonte, que já é override em banco
(`FontePreco`) sobre o config.

**Precedência é ASSIMÉTRICA de propósito** (`IntegracaoStatus::aceitaEscritaAutomatica()`):

| Situação | Breaker pode escrever? |
|---|---|
| `fixado_ate` no futuro (pin do admin) | **Não**, nas duas direções |
| Linha fechada à mão (`fora`/`manutencao` + `origem=manual`) | **Não pode REABRIR** — o admin fechou por um motivo que a máquina não conhece |
| Linha operacional escrita à mão | **Pode FECHAR** — "está tudo bem" digitado ontem não vale mais que a origem caindo agora |
| `origem=auto` | Sim |

Sem a assimetria, qualquer edição manual antiga desligaria a automação naquela fonte **para sempre e
em silêncio** — e foi exatamente o que a base real mostrou: `cnd_federal` estava com `atualizado_por`
preenchido de um ajuste manual anterior, justamente a fonte do incidente que originou a feature.

`CONSULTAS_FONTES_PAUSADAS` (env) continua sendo bloqueio independente e cumulativo: pausa por env
fecha a venda mesmo com a fonte `operacional`.

### `/app/admin/integracoes` vira o console (tela já existe)

`AdminIntegracaoController` (gate `EnsureAdmin`, padrão SPA-partial) hoje edita só `status` e
`mensagem` à mão. Ganha, sem virar tela nova:

- **Origem do status por fonte** — `automático (breaker)` · `manual` · `env` — com quem/quando e o
  motivo (ex.: "3 alvos distintos em 10 min, últimos códigos 615/615/600").
- **Forçar estado**: derrubar, reabrir ou fixar `manutencao`. Reabrir manual **zera os votos** — sem
  isso o breaker reabriria sozinho no próximo tick e o admin ficaria brigando com a máquina.
- **Fixar (`pin`)**: congela o status contra o automático, com validade opcional. É o caminho pra
  "sei que está fora, a InfoSimples avisou, não quero saber de sonda".
- **Últimas N falhas por fonte** (código, `billable`, alvo mascarado, timestamp) — o que abriu o
  breaker, visível sem `tail` de log.
- **Limiares editáveis** por fonte, com fallback no global. Origem sabidamente instável merece limiar
  próprio.
- **Previsão editorial de disponibilidade** por fonte. Salvar prazo de uma fonte futura pode criar
  sua linha administrativa mínima, mas não registra classe no `FonteRegistry`, não muda
  `Fonte::pronta()` e não habilita venda ou cobrança.

### `/app/admin/pendencias-fontes` (tela nova)

Fila viva, o que a gente hoje não enxerga de jeito nenhum:

- Linhas: fonte · alvo · cliente · tentativa (3/8) · próximo reteste · **valor retido** · idade.
- **Total retido em R$** no topo — é dinheiro de cliente parado; tem que ter um número na cara.
- Ações: **retestar agora**, **liberar** (entrega o que tem e cobra), **cancelar + estornar**,
  em massa por fonte.
- Filtro por fonte, estado e faixa de idade; destaque no que está perto do teto de ~63,6 h.

Só `EnsureAdmin`; nunca no menu do usuário comum.

### Observabilidade

- **Dashboard admin** (`/app/admin`, que já tem bloco "saúde operacional acionável"): 2 tiles —
  fontes fora agora e R$ retido em pendências.
- **Log estruturado** em toda transição de status e toda decisão de dinheiro (retém/entrega/estorna),
  com `fonte`, `motivo`, `codigo`, `billable`, `valor`.
- **Histórico de disponibilidade por fonte** (tabela `fonte_saude_eventos`): alimenta "esteve fora
  quantas horas no mês" e serve de argumento na renegociação com a InfoSimples.
- **Alerta pro admin** em `602`/`603` (permanente, não se cura sozinho) e ao estourar a escada.

### Design system

Tudo que for adicionado segue o **DANFE Modernizado** (`docs/design-system/README.md`), sem exceção:

- Blocos `bg-white rounded border border-gray-300`, header `bg-gray-50 px-4 py-2 border-b`, label
  `text-[10px] font-semibold text-gray-500 uppercase tracking-widest`.
- KPIs no padrão da grid `divide-x divide-gray-200`, valor `text-lg font-bold text-gray-900` — nunca
  cor vibrante em número.
- **Badge de status sempre `style="background-color: #hex"` inline** — classe Tailwind de cor compila
  pra `oklch()` e não renderiza em todo browser. Regra dura, sem exceção.
- Âmbar de atenção = **`#b45309`** (token unificado, `project-cor-ambar-atencao-token`), não `#d97706`.
- Grupo colapsado precisa de affordance: cara de linha clicável + hint do conteúdo
  (`feedback-colapsado-precisa-affordance`). Chevron sozinho não basta.
- Classe Tailwind inédita numa blade exige `npm run build` — senão não sai no CSS servido e falha em
  silêncio (`project-tailwind-classe-nova-exige-build`).
- Item novo de menu entra também no `App\Support\PaletteRegistry` (Ctrl+K), com o mesmo gate.
- Antes de entregar: renderizar em chromium headless e **olhar o PNG**
  (`feedback-renderizar-antes-de-entregar-ui`).

## Fluxos

### A — Falha isolada, fonte saudável (caso mais comum)

1. Job chama a fonte, volta `615` com `billable=false`.
2. Provider registra o voto — 1 só, fonte segue `operacional`, ninguém deixa de vender.
3. A consulta vira `Pendencia` com `valor_retido`; o resto do kit entrega e cobra normal.
4. Tela de resultado: banner + contador ("próximo reteste em 5 min"), card da fonte em âmbar
   explicando o que o sistema vai fazer.
5. `consultas:reprocessar-pendencias` retesta na escada própria da pendência. `200` → entrega,
   cobrança fica, e-mail "seu resultado está disponível".

O cliente não fez nada e não perdeu dinheiro. O breaker nem entrou em cena.

### B — Origem realmente caiu

1..3 iguais ao fluxo A, mas o 2º alvo distinto falha em 10 min.
4. Breaker abre `fora`, `IntegracaoStatus` atualiza, fonte some do seletor — para de vender.
5. Todas as pendências daquela fonte **congelam** as escadas e passam a seguir a sonda única.
6. `200` na sonda → breaker fecha, **todas** redespacham juntas, e-mails saem.
7. Escada esgotada (~63,6 h) sem `200` → falha conclusiva, estorno automático + e-mail explicando.

### C — Falha do alvo (não entra aqui)

`608` billable → nada de breaker, nada de pendura. Estorno de hoje + mensagem dizendo o que corrigir
+ botão de retry manual pago, como já é.

## Gaps / Plano de fases

As duas funcionalidades são independentes: F1+F2 (disponibilidade) e F3+F4 (reteste) poderiam ser
entregues em qualquer ordem. Disponibilidade vem primeiro porque não toca dinheiro.

- [x] **F0 — `billable` no `RespostaProvider`.** ✅ 2026-08-04.
- [x] **F1 — Disponibilidade: detecção + status automático + bloqueio.** ✅ 2026-08-04.
      `FonteSaudeService` + gate no `FonteRegistry` + instrumentação no funil do provider.
- [x] **F2 — Admin da disponibilidade.** ✅ 2026-08-04. Console em `/app/admin/integracoes` +
      `fonte_saude_eventos` + limiares por fonte + tile no `/app/admin`.
- [x] **F3 — `/app/status` completo.** ✅ 2026-08-04, reconciliado com o catálogo em 2026-08-23.
      União do catálogo vivo com as integrações monitoradas, agrupamento por família com colapso,
      abas de serviços publicados e fontes em desenvolvimento, busca, previsão editorial opcional
      e overlays de pausa, breaker e `Fonte::pronta()`. Previsão de reteste fica para a F4 (depende
      da fila de pendências).
- [x] **F4 — Reteste: pendura + retenção + reprocesso + e-mail.** ✅ 2026-08-04.
      `consulta_pendencias`, `PendenciaService`, `PendenciaHandler` + registry, handler de consulta
      CNPJ, `consultas:reprocessar-pendencias` (everyMinute), e-mail agrupado por lote.
- [x] **F5 — Admin da fila.** ✅ 2026-08-04. `/app/admin/pendencias-fontes` com total retido em R$,
      filtros, ações individuais e em massa por fonte.
- [x] **F6 — Banner + contador na tela de resultado.** ✅ 2026-08-04.
- [ ] **F7 — Handlers das demais features.** **REESCOPADA em 2026-08-04 depois de medir o código:**
      - **Processos e vigilância saem do escopo.** `VarreduraProcessos` e `VigilanciaPartes` já
        tratam origem fora do ar **adiando sem cobrar** ("Tribunal saiu do ar depois da assinatura:
        adia sem cobrar e sem alarmar"), e o scheduler horário já retenta. Não há dinheiro retido
        para gerenciar; pendurar ali seria trabalho sem ganho e ainda duplicaria a varredura.
      - **Clearance é o único candidato real:** cobra R$ 1,00/documento e estorna na falha
        (`clearance_estorno:{lote}:{chave}`, decidido por `$snapshot->estornavel` em
        `ProcessarClearanceJob`). Para pendurar falta levar `billable`/`codigo` até o snapshot
        (`DocumentoConsultaService` + DTO), aplicar `ehPenduravel()` e escrever
        `ClearancePendenciaHandler`. **Toca dinheiro de novo — fazer depois do code review da F4.**

## Testes

- Unit `FonteSaudeService`: 3 alvos distintos abre `fora`; 20× mesmo alvo **não** abre; 3
  consecutivas mesmo alvo abre `degradado`; 2× `615` abre `fora`; `billable=true` não vota;
  promoção `degradado→fora`; `200` fecha e zera.
- Feature: fonte `fora` some do seletor e do preço; kit com 1 fonte fora cobra as demais pelo preço
  cheio do kit; env pausada vence; override admin vence.
- Feature pendura: retenção não estorna; `200` no reteste mantém cobrança e dispara e-mail; escada
  esgotada estorna; reteste billable estorna e devolve pro retry manual.
- Admin: override manual vence breaker; reabrir manual zera votos (não reabre sozinho no tick
  seguinte); `pin` congela contra o automático; limiar por fonte sobrepõe o global; não-admin toma
  403 nas duas telas.
- Manual: forçar `fora` numa fonte de dev e conferir `/app/status`, `/app/admin/integracoes`, fila,
  seletor, banner e e-mail renderizado (chromium headless antes de entregar —
  `feedback-renderizar-antes-de-entregar-ui`).

## Decisões já tomadas (2026-08-04)

- **Duas funcionalidades independentes**: disponibilidade (breaker, escopo fonte) e reteste (pendura,
  escopo consulta). Falha isolada já pendura e retesta com a fonte operacional — a pendura não espera
  o breaker. Breaker aberto só congela as escadas individuais numa sonda única.
- Limiar `fora` = 3 alvos distintos / 10 min; `615` abre com 2. Contagem deduplicada por `(fonte,alvo)`.
- `degradado` = 3 consecutivas sem sucesso / 60 min, cobrindo fonte de baixo tráfego. Piora
  progressiva: o que promove é diversidade de alvos, não volume.
- Sinal primário é `header.billable`, não a classe do código.
- Backoff `5min·30min·1h·2h·4h·8h·16h·32h` (~63,6 h de teto).
- Dinheiro **retido** até `200` ou falha conclusiva; sem estorno-e-recobra.
- Kit: só a fonte quebrada fica de fora; as demais pelo mesmo preço. Rateio já existe em
  `precificar()` — sem regra nova.
- Rótulos suaves: "Instável no momento" / "Indisponível no momento"; valores do banco intactos.
- Detecção mora no provider (plugável de graça); pendura precisa de handler por feature.
- **Nenhum limiar hardcoded**: tudo em config + override editável na tela, como o preço por fonte já
  é. Precedência: override admin > env pausada > breaker automático.
- Console admin reusa `/app/admin/integracoes` (já existe, `EnsureAdmin`); fila ganha tela nova.
- Toda UI nova segue DANFE Modernizado — badge com hex inline, âmbar `#b45309`, colapsado com
  affordance, `npm run build` para classe inédita, render conferido em headless antes de entregar.

- **Teto de retenção uniforme** (~63,6 h) para todas as fontes, sem exceção por fonte. Teto por fonte
  seriam 68 números pra manter, cada um uma chance de divergir em silêncio; e a folga de 2 dias e
  meio cobre queda de fim de semana, que é o caso real que estoura prazo. Continua editável **global**
  pelo admin — só não nasce fragmentado.
- **E-mail de entrega diferida: 1 por lote, agrupado.** Kit de 8 fontes com 3 penduradas manda 1
  e-mail listando as 3, não 3 e-mails. Fontes que voltam em momentos diferentes acumulam num digest
  por lote (mesma lógica de agrupamento do `AlertaCentralService::agruparEnvios()`, que já existe pro
  monitoramento). Disparo **sempre depois** do `DB::transaction` retornar e em try/catch próprio
  (`project-emails-transacionais`).
- **Alerta de `602`/`603`:** badge no `/app/admin/integracoes` + log estruturado; e-mail pro admin só
  nesses dois códigos, porque são permanentes e não se curam por sonda — o resto já é visível no
  console.

## Revisão de código (2026-08-04/05)

O review multi-agente não pôde rodar (limite de créditos), então foi feito **inline**. Achados:

### 🔴 A pendura nunca entregaria nada — corrigido

`ConsultaCnpjPendenciaHandler` montava o job com `consultasIncluidas: []`, e
`FonteRegistry::fontesDe([])` devolve **zero fontes** (medido). O `somenteFontes` filtrava um array
já vazio: o job rodava **nenhuma consulta**. Toda pendência faria reteste → nada → reagenda → 8× →
expira → estorno. **A feature seria um reembolso com 63 h de atraso, nunca uma entrega.**

Os 16 testes da F4 passavam porque exercitavam cada peça isolada; nenhum contava chamadas ao
provider. Junto vinham dois defeitos do mesmo método: sem `matriz_filial` a CND Federal cairia na
heurística da ordem do CNPJ (incidente real, lote #220), e o alvo pobre sobrescreveria
`_alvo_contexto` via `gravarContextoAlvo`, apagando UF/município **para todas as reconsultas
futuras**.

**Correção:** o handler delega a `RetryConsultaService::montarJob` (tornado público) — fonte única
com a reconsulta manual, em vez de caminho paralelo. `PendenciaReprocessoTest` cobre ponta a ponta
com provider fake que **conta chamadas**.

### 🔴 Telemetria derrubava a consulta paga — corrigido

`FonteSaudeService::registrar()` fazia escrita em banco sem `try/catch`, dentro do `try` do job.
Qualquer falha ali (banco, lock, constraint) era capturada como erro `'interno'`, o resultado virava
`null` e `ehFalhaEstornavel()` nem rodava: **o cliente pagaria a chamada InfoSimples, não receberia o
dado e não seria estornado**. Agora é best-effort com log.

### 🟡 Outros, corrigidos

- `sondas()` sem teto: provedor inteiro fora viraria dezenas de chamadas pagas por minuto. Teto 20/ciclo.
- `pendurar()` ressuscitava pendência encerrada (`updateOrCreate` sobrescrevia status e zerava
  tentativas), retendo de novo valor já liquidado.
- Caminho quente: `publicar()` fazia 1 SELECT por fonte consultada (10 fontes × N alvos = 10N
  queries só para concluir "nada mudou"). Curto-circuito pelo mapa memoizado.
- `fonte_saude_eventos` crescia sem limite — o docblock prometia `saude:podar-eventos`, que não
  existia. Comando criado, retenção 90 dias, agendado 02:40.

### Fora do escopo, para o dono da feature

A migration `2026_01_14_000001_create_participantes_table.php` tornou `participantes.cliente_id`
**NOT NULL** (F1 identidade, trabalho em andamento de outra frente), e ~250 testes da suíte criam
`Participante` sem esse campo. A suíte cheia fica vermelha até aqueles testes serem atualizados —
não é regressão desta feature. Os testes desta feature já criam o `Cliente` dono.

## Convergência: a observação mora no provider (2026-08-05)

A primeira versão instrumentava o `ProcessarConsultaJob`, e a spec afirmava que a detecção era
herdada de graça. **Era falso.** Das 12 entradas do provedor, só 1 registrava saúde. Ficavam cegas
justamente as pagas: monitoramento de processos (o comando horário, o que mais sofre com tribunal
fora do ar), vigilância de partes, clearance, certidões de 2 etapas, expansão de páginas e JUCESP.

Hoje o `ProviderResolver` devolve todo provider envolvido em `ProviderObservado`, e o bind do
contrato `ConsultaProvider` resolve pelo mesmo caminho — as três features que injetavam a classe
concreta (`VarreduraProcessos`, `VigilanciaPartes`, `DocumentoConsultaService`) passaram a receber o
decorator. Um **teste de arquitetura** trava a regressão: injetar `InfoSimplesProvider` concreto
volta a cegar a feature em silêncio.

O decorator só conhece o slug, então `FonteRegistry::chavePorSlug()` traduz: 82 das 87 fontes têm
slug fixo e único; `cadastro` resolve pelo nome do provider; `cnd_municipal` por prefixo (a saúde é
da fonte, não de cada município); `tcu/cni` serve duas fontes que são a **mesma origem**. Slug fora
do catálogo não inventa fonte.

A instrumentação saiu do job para não contar voto em dobro. Hit de dedup intra-lote segue sem votar,
agora por construção — nunca chega ao provider.

**Exceção deliberada:** `consulta:smoke-fonte` injeta a classe concreta e **não** é observado. Sonda
de diagnóstico (que testa params desconhecidos e colhe 606/607 de propósito) não deve mexer no
status que o cliente vê.

## Validação com origem real (2026-08-05) — custo R$ 0,26

Primeiro **grátis**, pelo caminho observado: minhareceita respondeu `200` para a Telefônica, o
decorator capturou `billable=false`, e sucesso **não** gerou evento nem mexeu no status. A cadeia
decorator → serviço → banco funciona contra origem externa real.

Depois **pago**, e o smoke caiu num incidente de verdade:

| chamada | código | billable | votou? |
|---|---|---|---|
| `receita-federal/pgfn` (Vivo) | `615` "site de origem indisponível" | `false` (R$ 0,00) | **sim** |
| `receita-federal/pgfn` (2º CNPJ) | `611` | `true` (R$ 0,26) | **não** |

O breaker **corretamente não abriu**: um `615` seguido de resposta real não é queda de origem. É
exatamente a discriminação que o desenho promete — e ela só pôde ser provada contra a InfoSimples
real, porque provider fake não gera `header.billable` verdadeiro.

**Defeito encontrado pelo smoke:** gravava transição `operacional->operacional` quando uma linha
`manual` voltava ao controle automático sem mudar de estado — poluindo a trilha que o operador lê
para entender o que derrubou a fonte. Corrigido: só registra quando o status muda de fato.

**Ainda não exercitado com dinheiro real:** pendura → sonda → entrega → e-mail. Exige uma origem
que fique fora tempo suficiente para 2 alvos distintos falharem na mesma janela.

## Como validar que funciona (`saude:ensaio`)

A validação honesta desta feature depende de uma origem oficial cair, e isso não se encomenda. O
smoke pago pegou um `615` real, mas a origem voltou antes do segundo alvo — o caminho
pendura → sonda → entrega nunca fechou sozinho.

O ensaio resolve isso sem esperar e sem gastar:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan saude:ensaio cnd_federal --com-pendencia
```

**Não é mock.** O breaker, o banco, o cache, o saldo e o e-mail são os de produção; sintético é só o
"a origem não respondeu" (`RespostaProvider` idêntico ao que o provedor devolveu no incidente real
de 2026-08-05). Custo R$ 0,00 — nenhuma chamada externa. Restaura o estado ao final; `--manter`
preserva para inspecionar nas telas.

Cobre 9 verificações, e são justamente os edge cases que os limiares existem para tratar:

| Verificação | Por que importa |
|---|---|
| `608` faturado não vota | origem respondeu — retestar queimaria dinheiro sem mudar de resposta |
| 20× o MESMO alvo não abre | spam/um alvo problemático não derruba a fonte para a base |
| 3 alvos DISTINTOS abrem | é a diversidade que prova queda, não o volume |
| a fonte sai da venda | não entra no plano, não roda, não cobra |
| trilha registra a evidência | o operador consegue explicar o status |
| primeiro sucesso reabre | volta a vender sozinha |
| falha de origem RETÉM o valor | dinheiro espera a entrega em vez de ir e voltar |
| falha conclusiva devolve o exato | R$ retido = R$ estornado |
| estorno duplo não paga em dobro | guarda de idempotência |

Rodar depois de qualquer mexida no breaker, e depois de deploy. Saída não-zero se algo quebrar.

## Aviso ao operador

Quando o breaker tira uma fonte da venda, todo `is_admin` recebe e-mail
(`FonteIndisponivelAdmin`) com a evidência, quantas consultas estão penduradas e **quanto dinheiro
está retido**. Decisões que a máquina não toma — falar com a InfoSimples, avisar clientes, fixar a
fonte se a queda for longa — dependem de alguém saber que aconteceu.

Duas regras deliberadas:

- **Só a saída de VENDA avisa.** `degradado` continua vendendo; mandar e-mail de instabilidade
  transitória treinaria o operador a ignorar o canal, e o aviso que importa passaria batido junto.
- **Throttle de 6 h por fonte** (`CONSULTAS_SAUDE_AVISO_ADMIN_MINUTOS`). Origem que oscila mandaria
  e-mail a cada ciclo.

Código permanente (`602`/`603`) muda o tom e o assunto para `[AÇÃO]`: não se cura por sonda e exige
mexer no painel da InfoSimples.

## Decisões em aberto

- `degradado` mostra aviso no seletor antes do submit, ou só no resultado?

## Log de progresso

- 2026-09-04 — **A pendência é do PRODUTO, e a entrega diferida entrega mesmo.** O lote 573 mostrou
  os três defeitos do par de caminhos da CND Federal de uma vez:
  - `pendurar()` gravava a fonte que EXECUTOU. Como o `CaminhoDiretoResolver` pode trocar de porta a
    cada tentativa, o mesmo produto abriu DUAS pendências (#21 `cnd_federal`, que entregou às 21:19,
    e #23 `cnd_federal_direta`, aberta quando o reteste saiu pelo robô). A #23 nunca encerraria — e
    seguia consumindo o nó de RPA por uma certidão que o cliente já tinha. Agora a chave gravada é a
    VENDIDA (`EntregaPendencia::chaveDoProduto()`).
  - `entregou()` lia uma chave só. A regra saiu do comando para `EntregaPendencia` (testável direto)
    e passou a ler o PAR: sucesso em qualquer porta entrega; `retry`/`fatal` em qualquer porta ou
    erro registrado não entrega. A ordem importa — no 573 a direta seguia em `_fontes_erro` com o
    PDF da paga já arquivado.
  - `ConsultaPendenteResolvida` mandava só o recado. Passou a ler o resultado (pelo par), mostrar o
    VEREDITO de cada fonte na ficha e anexar o kit em ZIP, pelo `App\Support\Mail\KitDocumentos`
    — a mesma peça que a `ConsultaConcluidaNotification` usa. A leitura da linha ("Positiva
    (Irregular)") virou `App\Support\Mail\VereditoFonte`, também compartilhada.
  - Produção: a #23 foi encerrada à mão (produto entregue pela irmã) e as 5 pendências abertas sob a
    chave direta foram renomeadas para `cnd_federal`.
  - 13 testes novos (`PendenciaCaminhoDiretoTest`, `PendenciaResolvidaEmailTest`,
    `CaminhoDiretoUmCardTest`); Consultas 572✓.
  - ⚠️ **Commitado em duas levas.** A pendência, o presenter e os testes deles entraram agora; o
    pedaço do e-mail (`ConsultaPendenteResolvida`, `KitDocumentos`, `VereditoFonte` e
    `PendenciaResolvidaEmailTest`) depende de `App\Support\FonteSemVeredito`, que anda com a
    feature do e-mail do lote síncrono e ainda não estava no git — vai no commit dela.

- 2026-08-23 — **`/app/status` reconciliado com o gate comercial real.** A tela lia apenas
  `integracao_statuses` + pausa por env e, por isso, 20 fontes que o catálogo bloqueava por
  `Fonte::pronta()=false` apareciam falsamente como operacionais. `StatusIntegracoesService`
  passou a compor em memória banco + catálogo, incluindo fonte futura ainda sem linha semeada e
  preservando decisão persistida mais forte. As 21 fontes futuras ficam numa aba nominal e
  pesquisável de desenvolvimento, fora da taxa e do alerta operacional; o ambiente ficou em
  71/75 serviços disponíveis, 4 atenções reais e 21 em desenvolvimento. Admin ganhou previsão
  opcional para desenvolvimento/manutenção; prazo vazio ou vencido não gera mensagem ao usuário.
  44 testes focados, 172 asserções.
- 2026-08-04 — spec fechada com Felipe (limiares, backoff, retenção, kit, rótulos, plugabilidade,
  admin gerenciável/observável, teto uniforme, e-mail agrupado por lote).
- 2026-08-04 — **F0 e F1 entregues** (22 testes novos, suítes relacionadas verdes: Consultas+Unit
  799✓, Monitoramento+Advocacia+Clearance 768✓, Admin 496✓). Não commitado.
  - `RespostaProvider` ganhou `billable`/`price` + `foiFaturada()`; `InfoSimplesProvider` lê
    `header.billable`, `MinhaReceitaProvider` declara `false` (grátis, mas vota), e o cache de dedup
    intra-lote carrega os dois campos (hit não pode parecer chamada grátis).
  - `FonteSaudeService` (`app/Services/Consultas/Saude/`): votos em cache sob lock, dedup por
    `(fonte,alvo)`, poda por janela, piora progressiva, cooldown por par, publicação em
    `integracao_statuses`.
  - Instrumentação no funil único `ProcessarConsultaJob::consultarProvider` — só chamadas REAIS
    votam (hit de dedup é replay). Feature nova que use o provider herda a detecção.
  - Gate: `FonteRegistry::indisponivel()` (pausada por env OU breaker) substituiu `pausada()` em
    `cobre()`/`fontesDe()` e na vitrine `CatalogoFontesAvulsas::grupos()`.
  - `integracao_statuses` ganhou `origem`, `motivo_auto`, `detectado_em`, `fixado_ate` (migration
    existente editada, conforme convenção). **ALTER aplicado no banco real** (aditivo, nullable) +
    backfill: 8 linhas sem `atualizado_por` viraram `origem='auto'`; `cnd_federal`, `whatsapp` e
    `mensageria_email` ficaram `manual` por terem edição humana registrada.
  - Rótulos suaves aplicados no `label` do model.
  - `AdminIntegracaoController::update` passou a marcar `origem='manual'` e aceitar `fixar_minutos`.
- 2026-08-04 — **F2 entregue** (12 testes novos; Admin+Consultas 509✓/1893 asserções). Não commitado.
  - `fonte_saude_eventos` (migration nova) + model `FonteSaudeEvento`: trilha de falhas
    (código, `billable`, alvo mascarado) e de transições de status. Responde "o que derrubou esta
    fonte?" e "quanto tempo ficou fora?", que o log de aplicação não responde.
  - Limiares **por fonte** (`integracao_statuses.limiares` jsonb) sobrepondo o global; campo vazio
    volta ao padrão. Nenhum limiar é constante de código.
  - Console `/app/admin/integracoes` reescrito: panorama (4 KPIs), procedência do status por fonte,
    evidência do breaker, pin com validade, "Devolver ao controle automático" (reabre + solta o pin
    + **zera os votos**), limiares e trilha em `<details>` com hint.
  - Rotas novas: `POST .../automatizar` e `PUT .../limiares`.
  - Tile de Integrações do `/app/admin` passou a separar quantas foram fechadas pelo **breaker** das
    fechadas pelo operador — reações diferentes.
  - **3 defeitos que só o screenshot pegou:**
    1. `sm:grid-cols-[12rem_...]` (Tailwind v4 arbitrário) **não existe no CSS servido** e falhava em
       silêncio: os campos empilhavam em coluna única a 1440px. A classe antiga da tela também não
       estava no CSS — a tela já estava quebrada antes. Trocado por flex com larguras inline.
    2. Form controls sem borda visível (Tailwind v4 zera a borda; `border-gray-300` só define a cor).
       Borda inline.
    3. **Máscara do alvo mentia na trilha:** mascarando só o fim, três CNPJs distintos viravam
       `•••0191` idênticos — o operador leria como spam do mesmo alvo, o oposto do que abriu o
       breaker. Passou a mostrar 3 primeiros + 2 últimos (`111•••91`).
  - Ambiente: `limiares` e `fonte_saude_eventos` aplicados no banco real; `view:clear` +
    `route:cache` + `config:cache` (3 containers) + `queue:restart`. Evidência de teste semeada
    para conferir o render foi removida.
- 2026-08-04 — **F3 entregue** (9 testes novos; Admin+Consultas+Monitoramento 1009✓/4527 asserções).
  Não commitado.
  - 🔴 **Lacuna grave encontrada e fechada:** o breaker ignora fonte sem linha em
    `integracao_statuses`, e havia **11 linhas para 87 fontes registradas** — **80 origens podiam
    cair sem detecção, sem bloqueio de venda e sem aparecer em lugar nenhum.** A F1 só cobria de
    fato as 7 fontes fiscais originais. O `IntegracaoStatusSeeder` deixou de ser lista à mão e
    passou a derivar do catálogo (`advocacia.grupos`), com fallback `familia = 'outras'` para fonte
    registrada fora do catálogo (`trt_processos`, `certidao_tjsp`, `certidao_tjsc`, `jucesp_ficha`).
    **91 linhas, zero fonte registrada fora do breaker** — cravado em teste que compara registry ×
    banco, então fonte nova sem linha quebra a suíte em vez de sumir calada.
  - Coluna `familia` (migration existente editada): `grupo` segue como split grosso
    (consultas/plataforma) que os dois controllers já usam; `familia` dá o subgrupo do catálogo.
  - `/app/status` reescrito: resumo com os NOMES do que está fora, busca client-side, famílias
    ordenadas por problema e **colapsadas quando 100% operacionais**, e texto explicando que a
    consulta suspensa **não é cobrada** (sem isso o usuário tenta de novo achando que precisa pagar).
  - **Overlay de pausa por env:** fonte em `CONSULTAS_FONTES_PAUSADAS` aparecia "Operacional"
    embora ninguém conseguisse consultá-la — a tela mentia. `IntegracaoStatus::aplicarPausaPorEnv()`
    sobrepõe **em memória** (nunca persiste: reabrir no env tem de refletir na hora). Pegou uma
    pausa real em produção: `certidao_tjrj`.
  - Console admin também agrupado por família, com card de fonte operacional colapsado — 91 cards
    expandidos eram uma parede.
- 2026-08-04 — **F4 entregue** (16 testes novos; Consultas+Advocacia 957✓, Admin+Monitoramento+
  Clearance 760✓). Não commitado. **Esta é a fase que muda cobrança.**
  - `ResultadoFonte` ganhou `billable` + `codigo` e o predicado `ehPenduravel()`: só entra falha
    NÃO faturada e não-permanente. Faturada (606/607/608/619/620) segue no caminho antigo —
    retestar sozinho queimaria R$ 0,24 por rodada sem nunca mudar de resposta.
  - `consulta_pendencias` (nome longo de propósito: `pendencias` colidiria com `admin_pendencias`)
    + `PendenciaService`: pendura idempotente por (lote, alvo, fonte), escada, retenção, estorno
    sob transação com guarda contra estorno duplo.
  - **Ordem que quase virou bug:** a primeira versão pendurava dentro do laço de fontes, mas o
    auto-retry in-job roda DEPOIS e pode recuperar a fonte — teria criado pendência (e e-mail de
    "resultado disponível") para consulta entregue segundos depois. As candidatas passaram a ser
    coletadas e materializadas só após `retentarFontes`, que agora recebe a lista por referência e
    remove quem recuperou. Cobre também retry→fatal permanente (volta pro estorno imediato).
  - Congelamento sob breaker aberto implementado em `sondas()`: fonte `fora` recebe **1** chamada
    por ciclo, não uma por pendência. Cravado em teste (5 pendências ⇒ 1 sonda).
  - `ConsultaCnpjPendenciaHandler` reusa `ProcessarConsultaJob` com `somenteFontes` (mesmo caminho
    da reconsulta manual) e o `_alvo_contexto` já enriquecido — sem ele, fonte dependente de
    UF/município cairia em INDISPONÍVEL no reteste.
  - `consultas:reprocessar-pendencias` no scheduler (everyMinute, `withoutOverlapping`): estorna
    expiradas primeiro (senão a sonda seguraria o dinheiro do cliente indefinidamente), roda sondas,
    roda a fila normal, agrupa e-mail por (usuário, lote).
  - Tipo sem handler registrado **estorna** em vez de segurar dinheiro de uma feature que não sabe
    se recuperar.
  - **2 defeitos que só o render do e-mail pegou:** concordância errada ("As 2 consultas que não
    pôde ser concluída") e o botão apontando para `/app/consulta/lote/{id}`, **rota que não
    existe** — o certo é `app.consulta.lote.show`. Passou a usar `route()` para o link quebrar em
    teste, não na caixa do cliente.
  - Ambiente: `consulta_pendencias` criada no banco real; comando smokado (0 pendências) e
    confirmado no `schedule:list`.
- 2026-08-04 — **F5 e F6 entregues** (13 testes novos; Admin+Consultas 547✓,
  Monitoramento+Advocacia+Clearance 1183✓). Não commitado.
  - `/app/admin/pendencias-fontes`: total retido em R$ como primeiro KPI, "perto do teto" (vira
    estorno em ≤6h), filtros por status/fonte, ações **retestar** / **liberar** (encerra MANTENDO a
    cobrança) / **estornar**, e ação em massa por fonte para quando uma origem morre de vez. Entrada
    no nav admin (com badge) e no `PaletteRegistry`.
  - Banner no `/app/consulta/lote/{id}`: lista as fontes penduradas, quando é a próxima tentativa e
    a contagem (`tentativa N de 8`). A copy diz explicitamente **"você não precisa fazer nada"** e
    que o valor volta se não conseguirmos — sem isso o usuário reconsulta e paga por algo que já
    vem. Escopado por `user_id` (teste cobre o não-vazamento entre contas).
  - `php -l` acusa erro em `lote.blade.php` por causa de um backtick dentro de `@php` — **defeito
    pré-existente do linter em blade** (confirmado rodando contra a versão do HEAD), não regressão:
    a verificação válida é `Blade::compileString`, que passa.
- 2026-08-05 — **Revisão inline + correções** (ver seção "Revisão de código"). 6 defeitos, 2 deles
  críticos e ambos invisíveis para os testes que existiam. **82 testes desta feature verdes**
  (7 arquivos).
- 2026-08-05 — **COMMITADO** em `b3eb3ea` (48 arquivos, +4737/−125), por pathspec: a outra frente
  (F1 identidade) dividia o mesmo working tree e os 11 arquivos dela ficaram intocados.
  Estado operacional verificado em produção: 91 integrações (só `whatsapp` com problema, manual),
  0 pendências, breaker ativo, os 2 comandos no `schedule:list`, as 8 rotas registradas e as 3
  telas renderizando contra dados reais.
  **Falta para fechar de verdade:** a cadeia completa contra a InfoSimples real. Nenhuma pendência
  jamais existiu em produção, então o caminho pendura→sonda→entrega→e-mail nunca rodou de ponta a
  ponta com dinheiro de verdade — só com provider fake. Exercitar exige um incidente de origem ou
  um smoke pago dirigido.
- 2026-08-08 — **`/app/status`: densidade, largura e design system.** A tela estava em `max-w-4xl`
  (metade da tela vazia em 1440px) com as 91 linhas em coluna única, cada uma carregando um selo
  `OPERACIONAL` verde — 89 selos idênticos escondendo os 2 que importam. A primeira passada trocou
  isso por uma **grade de cards** por família; a grade ficou pior: cards de alturas diferentes
  deixavam buraco entre as colunas e a leitura virou proximidade, não alinhamento. A versão final
  **abandona a grade e volta pro dialeto DANFE** (`docs/design-system/README.md`):
  - **Largura total do shell** (`w-full`, o padrão das views autenticadas desde 2026-08-16;
    era `max-w-7xl` quando esta tela nasceu).
  - **Um bloco de resumo** com os KPIs em `grid ... divide-x` e barra de disponibilidade — quatro
    cards soltos e um banner colorido de página inteira eram outro dialeto visual. A barra é verde
    mesmo havendo incidente: ela mede o que está NO AR (pintá-la com a cor do pior status fazia
    "95% disponível" aparecer como faixa vermelha).
  - **Bloco de incidentes ativos** no padrão de alerta do DS (branco + `border-l-4` na cor do pior
    status). É ele que resolve a visita com pressa — e é por isso que o catálogo abaixo pôde passar
    a nascer **todo recolhido** sem esconder nada urgente (antes, a família com problema nascia
    aberta; a decisão mudou porque a informação subiu de lugar).
  - **Catálogo em UMA tabela** (`thead` DANFE + `tabela-cards` no mobile), um `<tbody>` por família
    com a linha do grupo servindo de toggle (`data-aberto`), contagem `N/TOTAL ok` e prévia dos 3
    primeiros nomes quando fechado.
  - **Selo só na exceção:** operacional é ponto + texto cinza na coluna Status; badge preenchido
    fica pra quem está fora. Mesma regra nas células `Desde`/`Observação` — vazias em vez de 89
    travessões, e sem `data-label` pro card mobile não ganhar rótulo em branco.
  - KPIs **são a legenda e o filtro** (clicar no ativo desliga); busca sticky; "Expandir tudo";
    cabeçalho de grupo vira `N de TOTAL` sob filtro.
  - **Defeito corrigido de brinde: a busca da página nunca funcionou.** O script inline empurrava o
    init para `window._spaScriptInitializers`, array que ninguém lê — o mapa de inits do `spa.js` é
    uma `const` de módulo indexada por PATH de script externo. Como `executarScripts()` recria todo
    script inline da view a cada navegação SPA, o certo é IIFE (roda no full-load e a cada volta).
  - Testes: `StatusPageTest` tinha 4 asserções paradas na copy de duas reescritas atrás ("Fora do
    ar", "Todos os sistemas operacionais", "N serviços com problema") — vermelhas ANTES desta
    mudança. Atualizadas. `StatusPaginaTest` trocou "família com problema nasce aberta" pelo novo
    contrato (incidente visível sem interação + todo grupo recolhido); a asserção negativa casa
    `<tbody ...>` porque `data-aberto="1"` também aparece nos seletores do `<style>`. 14✓.
- 2026-08-15 — **Rescaldo de teste: as 2 últimas asserções que envelheceram com a feature.** A
  varredura de 2026-08-08 pegou o `StatusPageTest`, mas duas ficaram vermelhas em `tests/Unit/`:
  - `IntegracaoStatusSeederTest` cravava `count() === 11` (7 consultas + 4 plataforma), a lista à
    mão que a F3 substituiu pela derivação — o banco tem 95. Contagem literal volta a quebrar a
    cada fonte nova sem apontar defeito nenhum. Reescrito para asseverar a **derivação**: nenhuma
    linha de consulta órfã do registry, família = a do catálogo (`outras` para a fonte registrada
    fora dele) e a lista fixa de plataforma. O sentido principal (fonte registrada SEM linha) já
    era coberto por `StatusPaginaTest`, junto com idempotência e não-sobrescrita — as três cópias
    saíram do teste unitário em vez de divergirem.
  - `IntegracaoStatusTest` esperava `label === 'Fora do ar'`, a copy anterior aos rótulos suaves.
    Atualizado para os 4 rótulos de `statusLabels()`, que é a cara que o cliente lê em `/app/status`.
