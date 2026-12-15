---
status: em-andamento
atualizado: 2026-12-15
owner: Felipe
tags: [plataforma, camada-consultas, saude-fontes]
---

# Saúde das fontes — breaker, pendura e entrega diferida

## Avisos persistentes e falha de fila — 16/10/2026

- [x] Caixa existente de avisos não é mais removida antes de enfileirar notificações. `EnviarAvisosFonteJob` usa `processar`: exceção preserva o lote; ausência de admins é erro retentável. Após esgotar tentativas, libera só o agendamento, mantendo os itens para o próximo sweep.
- [x] `AvisosFonteAgrupados` conserva lotes sem TTL de um dia, deduplica por fonte e limpa reserva de dispatch recusado. O sweep `saude:expirar-evidencia` já agendado */15 também recupera lotes sem job e revisa avisos, sem nova consulta à origem.
- [x] Fontes automáticas que continuam `fora` após a confirmação usam a janela já configurada de6h para lembretes, sem exigir nova transição. Incidente não expira em30 dias. Retorno pendente conserva seu marcador até conseguir enfileirar; ausência de admins/falha da fila não encerram o episódio. Locks por fonte serializam reservas.
- [x] Regressão de79 cenários/173 asserções (agrupamento, persistência, breaker e observador) aprovada com fila/notificações simuladas; Pint em6 arquivos aprovado. Mantidos os critérios de expiração, preço, gate, pausa manual e cadastro de fontes. Estado `degradado` por evidência vencida não anuncia recuperação.

Escopo: mesmo canal e destinatários já configurados, mesmas caixas de queda/retorno e mesmo comando periódico; não cria outro sistema. Confirmação é **enfileiramento**, não recibo no telefone/caixa postal. Falha parcial durante despacho pode gerar repetição no retry (entrega ao menos uma vez), sem garantia de exatamente uma mensagem externa. Perda/limpeza do cache continua podendo perder lotes/marcadores; não é uma nova tabela durável. Regras carregadas em workers persistentes dependem da reciclagem normal desses processos; não houve restart indiscriminado para esta mudança. Registro local do runtime às03:33 UTC: saúde ativa, agrupamento120s, janela360min; sem envio externo de teste, emissão ou consulta paga.

**Execução automática comprovada:** scheduler PID1034056 observado vivo; no ciclo normal de16/10, `saude:expirar-evidencia` iniciou03:45:09 UTC e terminou em1s. Log próprio às03:45:10: `Revisão de avisos de saúde concluída`. Não houve disparo manual do comando, falha provocada ou mensagem externa de teste. Às03:44:25 os dois lotes estavam vazios/sem agendamento; isso não é recibo de entrega nem prova da saúde das origens.

## Vigilância do scheduler fora do Laravel — 16/10/2026

- [x] `saude:batimento-scheduler` agendado everyMinute, trava de 2min, grava epoch atômico em `storage/logs/saude-scheduler.timestamp` (bind host/scheduler). Sem consulta, fila ou segredo. Dois ticks reais medidos às03:28:02 e03:29:01 UTC, sem execução manual do comando.
- [x] `scripts/telemetria/telemetria-alerta.sh`/cópia instalada `/usr/local/bin/telemetria-alerta.sh` leem o arquivo fora do Docker/Laravel. Sinal ausente, inválido, futuro ou com idade ≥300s gera `scheduler_sem_batimento`. Reaproveita timer/canal SMTP/cooldown de 6h/recuperação existentes; não cria outro monitor.
- [x] Labels Compose de produção conferidos: app, worker (ao menos uma instância saudável), worker-api, scheduler, rpa, rpa-onr, rpa-sigef, rpa-ceat, rpa-cjf, rpa-crf, telegram; postgres/traefik externos. Cadastro-PF dormente e sondas experimentais não inscritos artificialmente.
- [x] Seis testes operacionais simulam sinal ausente/velho/futuro/ilegível, falha persistente, lembrete após6h, recuperação única, isolamento de executor e modo seco sem envio/alteração de incidente; dois testes PHP verificam escrita/substituição atômica e cadência/trava. Pint e bash aprovados. `TELEMETRIA_ENVIO_SIMULADO` grava só em diretório temporário.

Timer do host ativo e independente do scheduler, com leitura real em modo seco sem incidente de scheduler/container. Cópia instalada atualizada atomicamente, SHA256 `c204de8b4040f48af0c82bdcee623d5b05c789304ebba07f5f7648cba48c74fc`, execução real do timer às03:30:44–03:30:47 UTC com `ExecMainStatus=0`; tick do scheduler também atualizado às03:31. Sem reiniciar timer/container/navegador. O tick prova despacho do scheduler, não a conclusão de todos os seus comandos: sinais de canários/fontes precisam ser independentes e continuam na [matriz](../../provedores/origens.md). Queda do host/rede/canal SMTP inteiro ainda exige sonda em outra máquina; não foi configurada nem comprovada. Logs anteriores de telemetria mostram SMTP `rc=0` (aceitação), sem prova de recebimento no destino. Nenhum envio externo de teste nesta validação.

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

### 🔴 O companheiro do `billable`: `origemRespondeu` (2026-09-14)

**`billable` só sabe responder "alguém atendeu?" para quem COMPRA a chamada.** Robô próprio não
compra nada: `RpaCndtProvider`, `RfbCertidoesProvider` e as demais origens diretas devolvem
`billable=false` em TODO desfecho — inclusive quando a origem atendeu em 2 s e recusou o **alvo**
("O CNPJ / CPF informado é inválido"). O breaker lia esse `false` como queda.

Em **2026-09-14** isso tirou a CNDT da venda para a base inteira: três CNPJs de demonstração com
dígito verificador inválido bateram no TST às 04:00:26–28, o breaker abriu em **3 segundos**, e às
04:00:35 três participantes REAIS do mesmo lote levaram `Fonte fora do ar no momento da execução`.

O sinal que faltava é `RespostaProvider::$origemRespondeu` — **o provider declara**, não se deduz:

| Valor | Quem usa | Efeito no breaker |
|---|---|---|
| `true` | quem tem PROVA de que a origem falou (o `422` do TST sai antes até do captcha) | **NEUTRO**: não vota **e não reabre** |
| `null` (default) | todo mundo que não se pronuncia | regra de sempre (`billable` + status de origem viva) |

#### 🔴 Corrigido em 2026-09-15: o gatilho passou a ser o STATUS, não a declaração

A tabela acima descreve o mecanismo, mas ele nasceu **opt-in** — e quase ninguém optou. Dos **9
providers que emitem `erro_participante`** (`MinhaReceita`, `RfbCertidoes`, `RfbDump`, `Esaj`,
`SajCertidoes`, `RpaOnr`, `DirectData`, `CnjImprobidade`, `GeoSampa`), **um** declarava
`origemRespondeu`: o `RpaCndtProvider`, justamente o que motivou a regra. A correção da CNDT valeu
para a CNDT.

O preço veio 8 dias depois, na `cadastro` (minhareceita): 4 documentos inválidos voltaram `400` às
**04:00 de 14/09** — `erro_participante`, `billable=false`, `origemRespondeu` não declarado — e a
fonte cadastral base saiu da venda. Ficou **39 h 30** presa (ver "Evidência vence", abaixo, para o
segundo defeito que essa queda revelou).

Hoje o neutro dispara pelo **status**: `erro_participante` não vota nem reabre, venha de quem vier.
A justificativa é que ele é neutro nos dois mundos possíveis — ou a origem julgou o alvo (e então
está viva), ou nós recusamos antes de chamar (e então não se mediu nada). Nenhum dos dois é
evidência de queda. `origemRespondeu` continua valendo para o que o status sozinho não expressa,
como o `DOCUMENTO_RECUSADO` do `RpaCndtProvider`.

🔴 **A flag só neutraliza o que não é entrega (2026-12-15).** PDPJ, PJe, Projudi, TJPA e SPU
declaram `origemRespondeu: true` também no `sucesso`/`nao_encontrado`. Como a flag deixava neutra
qualquer resposta, a entrega nunca reabria a fonte e a falha seguia votando: 31 fontes de processos
ficaram `degradado` de novembro a 15/12 respondendo normal (TJGO: 60 de 73 chamadas boas). Hoje
`sucesso`, `nao_encontrado` e `indeterminado` contam como sucesso com ou sem a flag.

**Regra para provider novo:** não precisa lembrar de nada. Emitiu `erro_participante`, está coberto.

🔴 **Neutro nos dois sentidos, e isso é a parte não-óbvia.** Não vota porque três documentos ruins
não são prova de queda. Mas também **não conta como sucesso**: reabrir exige prova de ENTREGA, e a
origem pode estar de pé sem emitir nada. Deixar "CPF inválido" fechar o breaker devolveria à venda
uma fonte morta — e quem descobriria seria o cliente pagante.

⚠️ `504` do proxy, timeout e HTTP de erro do servidor **não** são resposta: quem os marcar como
`true` cega o breaker exatamente onde ele precisa enxergar. Por isso o default é `null`, nunca
`false` — o provider só se pronuncia sobre o que prova.

### 🔴 Pedido ACEITO (`retry`/`202`) é neutro (2026-10-20)

Fonte assíncrona que só ENFILEIRA no `consultar()` — a Pesquisa Prévia (`RpaOnrProvider`) — devolve
`retry`/`202`: "pedido aceito, o desfecho chega depois". Quem fala com o ONR é outro job, e o
resultado volta pela entrega (`rpa:pesquisa-previa-entregar`), que não passa pelo `ProviderObservado`.
Esse `202` votava como queda: toda corrida de 3 pedidos em 60 min publicava `degradado`, e nenhum
sucesso vinha reabrir. `pesquisa_previa_bens` ficou degradada de **09/10 a 20/10** com o pedido #29
respondido em 2 min no meio — e as 27 falhas da fonte desde 20/08 eram todas esse `202`. Hoje `retry` + `202` não vota nem reabre (`FonteSaudeService::registrar`),
pelo mesmo motivo do `erro_participante`: aceitar na nossa fila não mede a origem. A queda real
do ONR segue no disjuntor próprio (`RpaDisponibilidade`) e no canário de forma.

### 🔴 Falha nunca MELHORA o status publicado (2026-09-14)

`avaliar()` pesa duas evidências independentes: alvos distintos na janela curta (10 min) e streak
consecutivo na longa (60 min). Quando os votos de alvo envelhecem e só o streak sobra, ela devolve
`degradado` — e a fonte que estava `fora` **subia de volta por causa de mais uma falha**.

O estrago não é o rótulo. `degradado` continua vendendo, a falha seguinte publica `fora` de novo, e
isso conta como "saiu da venda": **rearma o e-mail ao operador**. A CNDT fez esse ciclo 4 vezes num
dia — mesma queda, quatro avisos, e o operador treinado a ignorar o canal.

`FonteSaudeService::piora()` é a trava: falha só publica se o estado apurado for PIOR que o vigente
(`operacional` < `degradado` < `fora`). Quem melhora status é sucesso, e só ele.

**Efeito colateral de graça — a sonda parou de se auto-sabotar.** `PendenciaService::sondas()` só
roda em fonte `status = fora` e rodizia um alvo por ciclo; com ≥3 pendências ela produzia "3 alvos
distintos em 10 min" sozinha, reabrindo o breaker a cada volta. Era circular: reabrir exige sucesso,
e o único que tentava era justamente quem estava sendo contado como queda. Sem plumbing novo: como a
sonda só existe em fonte já `fora`, nenhum voto dela pode piorar nada.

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
tocando a escada — congelar a sonda não estende o prazo do cliente. Três regras sustentam isso
(2026-09-24):

- **Re-pendura não reinicia.** O reteste que volta a falhar passa de novo pelo `pendurar()` do job;
  com a pendência viva, ele só atualiza `ultimo_codigo`/`ultima_mensagem`. Antes era um
  `updateOrCreate` cego que empurrava `expira_em` para agora + teto a cada re-falha.
- **O último degrau cabe no prazo.** `reagendar()` trava `proximo_reteste_em` em `expira_em − 1 min`;
  sem isso o degrau de 32 h caía depois do prazo e o `estornarExpiradas()` (que roda antes do
  reteste) estornava sem a 8ª tentativa.
- **Pendência órfã encerra na hora.** `referencia_id` não tem FK: lote apagado deixava a pendência
  viva, o handler voltava sem rodar nada e ela reagendava até expirar. O comando agora estorna ao
  ver `lote === null`.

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

🔴 **E o mesmo vale sem `billable`** (2026-09-14): origem própria que recusa o alvo declara
`origemRespondeu: true` e sai pela mesma porta — sem voto, sem pendura.

### D — Falha CONCLUSIVA: estorna agora, não em 63 h (2026-09-14)

**`fatal` nunca pendura.** O critério da pendura é *"retestar tem chance real de virar `200`"*, e a
classe `fatal` é por definição o que não se cura sozinho. Conferido um a um contra a tabela de
[`docs/provedores/infosimples/README.md`](../../provedores/infosimples/README.md) — 601 credencial,
602 slug, 603 autorização, 604 integração, 606/607 param nosso, 617 escalar ao prestador, 621
comprovante, 622 loop: a coluna *Tratamento* de **todos** diz "corrigir X" ou "não repetir".

Pendurar isso segurava o dinheiro do cliente pela escada inteira (~63 h) e, a cada ciclo, dava à
sonda um alvo que jamais responderia. Duas trancas, porque são dois momentos diferentes:

| Tranca | Onde | Cobre |
|---|---|---|
| `ResultadoFonte::ehPenduravel()` | origem | `fatal` não vira pendência — cai no estorno do lote |
| `EntregaPendencia::falhouDeVez()` | reteste | pendência que NASCEU de `retry` e depois passou a receber `fatal` (a origem voltou, e voltou recusando) |

`retry` fica de fora das duas: instabilidade transitória é exatamente o que a pendura existe para
cobrir, e essa merece a escada inteira.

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
- 🔴 **O INSUMO GRATUITO atravessa o breaker (2026-09-16).** Fonte de provedor gratuito **e** R$ 0
  para o cliente (`FonteRegistry::insumoGratuito()`) sai do corte de `fontesDe()`. O breaker é um
  disjuntor de DINHEIRO — não queimar chamada paga numa origem morta —, e onde não há chamada paga o
  custo de tentar é o tempo de uma requisição. O critério é o PREÇO, não o provedor: custo da fonte
  (`custoCreditos()`) **e** preço de venda do catálogo (`CatalogoFontesAvulsas::precoDe`, desde
  2026-12-06) em zero. Só o custo não bastava: desde que o preço saiu da fonte para o catálogo, o
  e-SAJ (provedor grátis, R$ 3,90 no Gratuito) dava custo 0 e atravessava o breaker vendido; o
  canário do tribunal também não o tirava de venda. **A PAUSA por env segue valendo para todas**: breaker é suspeita automática feita para ser
  desmentida por uma chamada, pausa é um humano mandando não chamar.
- 🔴 **Linha fechada À MÃO vale como pausa (2026-10-20).** `fora`/`manutencao` com `origem=manual`
  (`FonteSaudeService::fechadaAMao`) entra em `FonteRegistry::bloqueioHumano()` junto da pausa por
  env: bloqueia também o insumo gratuito e a sonda do retry (`ProcessarConsultaJob`). Antes disso,
  suspender à mão uma fonte gratuita não tirava nada da venda. Primeiro uso: TJTO certidões (9) e
  CETESB licenciamento, suspensas pelo Felipe.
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
- **Um aviso por INCIDENTE, não por fonte (2026-09-28).** O aviso de saída e o de retorno passam pela
  caixa `AvisosFonteAgrupados`; o `EnviarAvisosFonteJob` descarrega depois de
  `CONSULTAS_SAUDE_AVISO_AGRUPAR_SEGUNDOS` (120). Uma fonte = o e-mail de sempre; várias =
  `FontesAgrupadasAdmin`, com a lista agrupada por motivo (a causa comum em cima). Motivo: o proxy
  residencial zerou e ~45 fontes caíram juntas — foram ~40 e-mails na queda e ~40 na volta, porque o
  throttle é por fonte.

Código permanente (`602`/`603`) muda o tom e o assunto para `[AÇÃO]`: não se cura por sonda e exige
mexer no painel da InfoSimples.

### 🔴 O e-mail passou a responder "preciso agir?" (2026-09-15)

O aviso avisava, mas não **classificava** — e era isso que o operador precisava. A queixa, nas
palavras dele: *"chega um e-mail pra mim do nada às vezes e eu não sei se ainda funciona ou
quebrou"*. Dois buracos somados:

1. **Disparava na TRANSIÇÃO**, e nesse instante ninguém sabe — nem a máquina — se aquilo é uma
   piscada ou um incidente.
2. **Nunca fechava o ciclo.** O e-mail dizia que a fonte caiu e o assunto morria ali, então a caixa
   guardava um alarme sem desfecho.

**O tempo é o classificador, e o número veio de medição.** Nos 7 episódios de `fora` já fechados da
base: **18 s**, depois **19 min · 2,5 h · 3 h · 3,8 h · 4 h · 13 h**. Nada nunca se curou entre 18 s
e 19 min — o corte cai num buraco de 3 ordens de grandeza, e qualquer valor de 1 a 15 min dá o mesmo
resultado. Default: **5 min** (`CONSULTAS_SAUDE_AVISO_ATRASO`).

O que passou a existir:

| Assunto | Quando sai | O operador faz |
|---|---|---|
| 🔴 `[AÇÃO] X saiu da venda` | **na hora**, sem esperar (`602`/`603`) | age: painel da InfoSimples |
| 🟡 `[OficialData] X saiu da venda` | após o atraso, **se ainda estiver fora** | nada: a máquina retém e estorna |
| 🟢 `[OficialData] X voltou` (`FonteVoltouAdmin`) | ao voltar a vender, com o tempo fora | nada: encerrado |
| *(silêncio)* | piscada que se curou dentro do atraso | nada aconteceu |

**A regra que isso compra: e-mail na caixa = fato confirmado. Silêncio = nada. Saída sem retorno =
ainda fora.**

Três detalhes que parecem invertidos e não são:

- **`ConfirmarFonteForaJob` relê o STATUS PUBLICADO**, não o motivo que o agendou. O atraso existe
  para medir o mundo depois, não para repetir o que já se sabia.
- **O retorno dispara pela FLAG de "eu te avisei"** (`fonte_saude:alertado:{chave}`), nunca pelo
  estado de origem. A fonte pode voltar por `degradado` (é o caminho da expiração de evidência), e
  queda que nunca foi anunciada não pode gerar um "voltou" órfão.
- **Dedupe do agendamento é separado do throttle de 6 h.** Se a piscada consumisse a janela do
  throttle, uma queda real 10 min depois sairia calada — exatamente o aviso que se quer preservar.

O caso que motivou: em **2026-09-15** o `bcb_valores_receber` saiu da venda às **14:59:04** e voltou
às **14:59:22**. Os 3 alvos que o derrubaram vinham de **um único lote paralelo** e tomaram `609`
(código de *retry*) antes de a escada do job ter chance; os 3 foram entregues segundos depois, com
comprovante, sem cobrar nada — `609` é `billable=false`. Com a confirmação, aquele episódio não
geraria e-mail nenhum.

⚠️ **O breaker NÃO mudou, de propósito.** Tirar a fonte da venda em 18 s e devolvê-la é fail-safe
barato e protege o cliente; quem estava errado era o alarme, não a proteção.

### 🔴 Evidência vence — fonte não fica presa em `fora` para sempre (2026-09-15)

A `cadastro` expôs um laço fechado sobre si mesmo: **quem reabre é o primeiro sucesso, mas estando
`fora` o gate impede a chamada.** O único mecanismo que reabre é o reteste de `consulta_pendencias`
— e uma fonte derrubada sem pendência (recusa de alvo não gera nenhuma) não tem o que retestar.
Resultado medido: **39 h 30 presa**, e sem intervenção seria indefinidamente.

A saída é coerência com o próprio breaker: ele **decide** com janelas de 10 e 60 min, então
sustentar um veredito com prova de ontem contradiz o desenho. Vencido o prazo
(`CONSULTAS_SAUDE_EVIDENCIA_EXPIRA`, default **120 min**), `saude:expirar-evidencia` devolve a linha
para `degradado` — que **vende** — e o próximo tráfego real decide de novo.

**Não existe sonda, e isso é escolha:** sondar fonte paga queima dinheiro para descobrir o que o
primeiro cliente descobre de graça. O tráfego É a sonda.

🔴 **Só expira queda decidida por VOTO ACUMULADO**, porque só ela tem evidência com validade. Ficam
de fora, cada uma por um motivo próprio:

| Não expira | Por quê |
|---|---|
| `permanente` (`602`/`603`) | o endpoint não existe na conta; devolver à venda é vender o que não se pode entregar |
| `Canário: …` | forma quebrada não melhora com o tempo — quem reabre é o canário |
| `Mensalidade: …` | o plano do provedor não se paga sozinho |
| `origem = manual` | decisão humana; o breaker não a reverte |

Agendado a cada 15 min (`routes/console.php`). Em produção soltou a `cadastro` às **19:30:09 UTC**
de 2026-09-15, sozinho, na primeira janela após o deploy. O `tse_processos` (`603`, fora desde
10/09) seguiu fora — corretamente.

## Decisões em aberto

- `degradado` mostra aviso no seletor antes do submit, ou só no resultado?

## Log de progresso

- 2026-12-15: **Entrega com `origemRespondeu: true` reabre a fonte.** 31 fontes de processos presas em `degradado` desde novembro. Teste: `FonteSaudeServiceTest` (3 casos). Linhas sem tráfego desde então só reabrem na próxima entrega.
- 2026-10-20 — **Pedido aceito (`retry`/`202`) não vota.** A Pesquisa Prévia estava `degradado` desde 09/10 só por pedidos enfileirados. Testes: `FonteSaudeServiceTest` (2 novos). Estado publicado em produção ainda pede reabertura manual.
- 2026-09-28 — **Avisos agrupados por incidente.** Queda/retorno simultâneos saem num e-mail (e um Telegram) só, com a lista por motivo. Teste: `AvisosFonteAgrupadosTest`.
- 2026-09-24 — **Linha de saúde nasce sozinha.** `integracoes:sincronizar` roda o
  `IntegracaoStatusSeeder` a cada 5 min (`routes/console.php`): não há passo de deploy aqui, salvar
  o arquivo já publica a fonte, então quem semeia é o agendador. Fonte nova fica no máximo 5 min
  cega. O seeder passou a salvar só linha que mudou — `save()` de linha limpa ainda disparava o
  `saved` e derrubava o cache de saúde ~280 vezes por passada.

- 2026-09-24 — **"Sem medição de saúde" em `/app/admin/fontes`: um buraco real e um alarme falso.**
  `tjgo_projudi_processos` foi registrada depois da última rodada do `IntegracaoStatusSeeder` e
  ficou sem linha, com o breaker cego; rodado o seeder, e nenhuma fonte registrada ficou sem linha.
  Os três cards do TJMT (sem classe `Fonte`, em manutenção) também acusavam, mas não rodam nem
  cobram: `sem_saude` agora exige fonte registrada (`AdminFontesController::linha`).

- 2026-09-24 — **`/app/admin/pendencias-fontes` redesenhada (minimalista + celular).** Status virou
  chips com contagem (`contagemStatus` no controller, sob o recorte de fonte), fonte é select que
  aplica ao trocar, "Limpar filtros" quando há recorte. Lista com UM markup só (ficha empilhada no
  celular, grade no desktop — sem tabela com rolagem lateral), barra de 8 degraus da escada e aviso
  "Estorna em …" perto do teto. `confirm()` nativo trocado por `x-modal-painel` (fundo não fecha,
  peso no botão que preserva): estornar diz quanto volta e para quem; encerrar explica que a
  cobrança fica; estorno em massa idem. Conferido em 390 px e 1280 px, sem rolagem horizontal.

- 2026-09-24 — **Prazo de retenção passou a valer, e órfã deixou de pendurar.** Três pendências de
  um usuário seguiam "penduradas": duas eram de lotes apagados (#60, #62; canceladas à mão, sem
  valor retido) e mostravam "TJGO ainda não está habilitada", texto de 22/09. Corrigidos no
  `ReprocessarPendenciasCommand`/`PendenciaService`: órfã estorna na hora; `reagendar` relê a
  pendência antes de gravar o diagnóstico; re-pendura de pendência viva não zera escada nem estica
  `expira_em` (achado no teste: cada re-falha empurrava o prazo +63 h); último degrau travado em
  `expira_em − 1 min`. 4 testes novos em `PendenciaReprocessoTest`/`PendenciaRetencaoTest`.

- 2026-09-16 — **O `cadastro` deixou de ser derrubável pelo breaker, e o lote avulso recuperou o
  carimbo.** Os dois defeitos foram achados a partir dos lotes #653 e #658 (2026-09-15), em que
  `bcb_valores_receber`, `ceat_trt` e `cnd_municipal` saíram `nao_aplicavel` por falta de município e
  data de abertura — dados gratuitos, a uma requisição de distância.
  - **Breaker derrubando insumo grátis.** O expirador de 15/09 soltou a `cadastro` às 19:30, mas os
    lotes rodaram 17:12 e 17:58, dentro da janela. E derrubar a `cadastro` não deixa de entregar só
    ela: leva junto as ~41 fontes PJ que decidem `aplicavelPara()` por UF/município/início de
    atividade. Isenção medida e registrada na seção de decisões acima.
  - **O guard do reteste calava o lote avulso.** `ProcessarConsultaJob` perguntava
    `somenteFontes === null` para decidir se carimbava INDISPONÍVEL — mas desde a matriz de
    aplicabilidade (2026-08-17) todo lote à la carte preenche `somenteFontes` com a linha daquele
    alvo. A fonte fora do ar sumia sem bloco, sem `_fontes_meta` e **sem estorno**, justamente no
    fluxo em que o cliente paga tudo adiantado. A pergunta virou explícita:
    `ProcessarConsultaJob::$retesteDePendencia`, passada só pelo `ConsultaCnpjPendenciaHandler`.
  - Testes: `tests/Feature/Consultas/InsumoGratuitoAtravessaBreakerTest.php` (3, novo) +
    `FonteForaDoArNaExecucaoTest.php` (1 caso novo, 3 casos de pendência agora declarando a flag).
    13/13 verdes, mais 136 da vizinhança (saúde, pendências, retry, roteamento, caminho direto).

- 2026-09-15 — **O alarme virou classificador, e a fonte deixou de poder ficar presa.** Três
  defeitos, achados a partir de um e-mail que o operador não sabia interpretar:
  - **Alvo ruim derrubava fonte, ainda.** O neutro de 14/09 nasceu opt-in e só 1 dos 9 providers que
    emitem `erro_participante` declarava `origemRespondeu`. A `cadastro` (minhareceita) caiu por 4
    documentos `400` às 04:00 de 14/09. Gatilho passou a ser o STATUS — cobre os 9 e os futuros.
  - **Fonte presa para sempre.** Reabrir exige sucesso, mas `fora` impede a chamada, e sem pendência
    não há reteste: 39 h 30 travada. Nasce `saude:expirar-evidencia` (120 min → `degradado`), que
    NÃO toca permanente, canário, mensalidade nem decisão manual. Soltou a `cadastro` sozinho às
    19:30:09 UTC.
  - **E-mail não dizia se era pra agir.** Disparava na transição (quando ninguém sabe ainda) e nunca
    fechava o ciclo. Agora: `[AÇÃO]` na hora · saída confirmada após 5 min · `FonteVoltouAdmin` com
    o tempo fora · silêncio para piscada. Atraso medido, não escolhido: dos 7 episódios fechados,
    um durou 18 s e os outros 19 min–13 h.
  - Gatilho real: `bcb_valores_receber` fora das 14:59:04 às 14:59:22 (18 s). 3 alvos de UM lote
    paralelo tomaram `609` antes da escada do job; os 3 entregues com comprovante, R$ 0 cobrado.
  - 17 testes novos (49 no arquivo); Consultas+Rpa+Admin 1187✓ / 7 falhas pré-existentes de outra
    frente (Skynet WIP e pricing), confirmadas rodando o HEAD sem estas mudanças.

- 2026-09-14 — **Três CNPJs de demonstração tiraram a CNDT da venda, e a sonda a manteve fora o dia
  todo.** Origem sempre de pé (medido: `GET /api/captcha` `200` 3/3 pelo proxy BR, 2,8–6,0 s; smoke
  real emitiu certidão do BB e da Ambev). O que quebrou foram três regras da própria spec:
  - **`billable` não cobre robô próprio.** Recusa de alvo (`DOCUMENTO_RECUSADO`, o `422` que o TST
    dá antes do captcha) votava como queda. O `RpaCndtProvider` já a excluía do disjuntor PRÓPRIO —
    o genérico não sabia. Nasce `RespostaProvider::$origemRespondeu`, declarado pelo provider e
    **neutro** (não vota e não reabre).
  - **Falha melhorava status.** `fora → degradado` a cada volta, e cada retorno a `fora` rearmava o
    e-mail: 4 avisos para uma queda. `FonteSaudeService::piora()` trava — e, de quebra, neutraliza o
    voto da sonda, que só existe em fonte já `fora`.
  - **`fatal` pendurava.** 5 pendências × R$ 0,40 presas por 63 h batendo numa porta que nunca
    abriria. `ehPenduravel()` (origem) + `EntregaPendencia::falhouDeVez()` (reteste) encerram agora.
  - O teste `PendenciaRetencaoTest` afirmava que `fatal` + 604 PENDURA, usando `billable=false` como
    sinônimo de "culpa da origem". Revisto contra a tabela de códigos: nenhum `fatal` se cura por
    reteste.
  - Produção: 5 pendências estornadas, votos zerados, CNDT reaberta. **Causa de fundo fora do
    código** — a conta `demo.video@` tem 18 participantes e 10 clientes com CNPJ inventado, em
    monitoramento diário contra origens reais; 10 já foram trocados por CNPJs reais e ativos.
  - 10 testes novos; Consultas+Unit+Rpa 1311✓ (5 falhas pré-existentes, de outra frente).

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

## Auditoria de transporte e intervenção — 15/10/2026

- [x] `ProviderObservado`: `ConnectionException` sem resposta também chama o serviço de saúde com retry/código0, preservando a exceção original; erro local de programação não vota.
- [x] Falhas desconhecidas DataJud/PJe e zero parcial SIAM não viram ausência legítima.
- [ ] Providers multi-origem ainda podem agregar votos por chave comercial; divisão por portal não foi alterada nesta auditoria.

Monitor de sessão/processo é o `JuntasSessaoVigia` existente, sem acrescentar outro gate/comercial.
[Matriz e limites atuais](../../provedores/origens.md#auditoria-de-sessões-e-intervenção--15102026).
Log15/10/2026: rede sem resposta observada, contrato defensivo validado por falhas/recuperação simuladas; sem nova chamada paga.


## Contrato desconhecido não prova negativo — 16/10/2026

- [x] CGU diferencia objeto JSON e lista real, inclusive no encerramento da paginação. DataJud rejeita falha parcial/timeout/error, objeto em hits e ausência com total apenas limitado. Testes reproduziram o desfecho indevido antes da correção; não houve observação desses payloads em produção.
- [x] Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo.

Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta. Provas atuais gratuitas: CEIS página1 e DataJud match_none/TJSP; escopo e limites nos contratos/ledgers [CGU](../../provedores/cgu/portal-transparencia.md#respostas-desconhecidas-e-credencial--16102026) e [CNJ](../../provedores/cnj/README.md#datajud-falha-parcial-e-ausência-comprovada--16102026).


## Retentativa de canal sem repetir e-mail — 16/10/2026

- [x] Em Laravel12 da imagem em uso, `NotificationSender::queueNotification()` despacha `SendQueuedNotifications` com um único canal por job. Prova simulada:2 jobs para1 aviso, canais mail/Telegram separados. A justificativa antiga de engolir erro para não repetir e-mail estava incorreta nessa execução. O canal agora lança RuntimeException saneada em falha de transporte ou HTTP/`ok:false` para notificações ShouldQueue; o job Telegram pode retentar sem reenviar o job mail. Notificação sem ShouldQueue continua registrando falha sem lançar. Chamadores que forcem `sendNow` em uma notificação ShouldQueue não recebem essa garantia de isolamento; nenhum uso Telegram assim foi localizado.

Avisos de sessão/processo/A1/canário público, fontes agrupadas/queda/retorno, canário RPA/tribunal e passaporte Anubis usam3 tentativas com backoff60/300s nos jobs existentes. Outros avisos ShouldQueue herdam a política do worker. Não cria fila, tabela ou monitor paralelo. Token/chat ausentes continuam skip intencional; conferir configuração e destinatário faz parte da saúde do canal. Sucesso exige HTTP2xx e `ok=true`; log de aceitação contém somente classe, ID da notificação e HTTP. Falha contém tipo da exceção ou HTTP/código, sem URL com token, texto, destino pessoal ou descrição remota; exceção sem encadear segredo para `failed_jobs`.

93 testes/464 asserções aprovados em16/10 (canal Telegram, vigia, canários e agrupamento), com HTTP/mail/fila simulados; teste executa mail1vez, falha Telegram e retenta só seu job. Ensaios também cobrem recusa `ok:false`, transporte, recuperação, configuração, roteamento, backoff e ausência de segredo nos logs/exceções. Pint em13 arquivos aprovado. Suíte usa TEST_TOKEN próprio para isolar Storage::fake de outras tarefas simultâneas.

Produção16/10/2026 14:39 UTC:3 admins com e-mail,1 rota Telegram, token configurado, fila database/mailer smtp. Fila pendente0, failed_jobs17, nenhum dos17 é envio de notificação (classes/datas conferidas sem publicar payloads). Isso não é recibo de entrega. `queue:restart` sinalizou encerramento após job corrente; três workers e worker-api voltaram às14:39:14–14:39:16 UTC, comprovando carregamento do código. Não foi reiniciado navegador nem container RPA. Evidências sanitizadas em `assets-privados/saude-alertas-telegram-20261016/`.

Retentativa após timeout pode duplicar uma mensagem Telegram já aceita sem resposta: entrega exatamente uma vez não está provada. Falha definitiva após3 tentativas fica em `failed_jobs`; lembretes de incidentes persistentes seguem as janelas existentes, mas uma recuperação cujo job de envio falhe definitivamente não tem recibo externo garantido. Aceitação pela API não prova leitura no telefone. Não houve envio externo de teste, replay da fila, alteração de preço/gate ou sessão/browser. Falha geral de canal/host ainda exige vigilância independente. [Contrato Telegram](../telegram.md#retentativa-e-evidência-de-canal--16102026).

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] `MOTIVO_SESSAO`, `marcarSessaoCaida()` e `reabrirSeDerrubadaPelaSessao()` conectam o vigia ao breaker. Não expira com os 120min dos votos. Não substitui fonte já fora/em manutenção por outra razão, nem decisão manual sem pin. Recuperação independe de envio de alerta.
- [x] Dependências agregadas: MTE = sessão+atendente; CCC = sessão+atendente; SIGEF próprio = atendente; TJTO eproc = processo+grau; transporte honesto = processo. Sinal ausente impede reabertura; `sessao: EXPIRADA` de MTE/CCC bloqueia mesmo com heartbeat recente. `verificar(false)` só lê.
- [x] MTE só participa com direta liberada; SIGEF com provider próprio habilitado; TJTO/transporte conforme liberação/configuração. Sem fallback pago. Juntas gov.br não possuem chave comercial de execução correspondente no registry/resolver atual; continuam alertadas sem inventar dependência com JUCESP. PDPJ/ONR/A1/canários HTTP mantêm regras anteriores.
- [x] Cadência preservada: */10 e verificação em cada relato; não há garantia de detecção instantânea entre leituras. Recuperação exige todos os sinais positivos, sem consumir incidente de alerta.

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.

Prova operacional19/10 às12:20UTC: ciclo normal do scheduler publicou `fora/auto` com prefixo Sessão em CCC, SIGEF parcelas/detalhes, TJTO eproc1º/2º e TRF6 eproc2º. MTE permaneceu `fora/manual`. Nenhum comando de consulta/retry financeiro foi disparado. Quatro workers confirmados com PIDs novos após `queue:restart`; sem restart do RPA. Conjunto ampliado com PE:102 testes/237 asserções aprovados.
