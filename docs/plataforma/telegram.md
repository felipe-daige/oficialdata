---
status: em-andamento
atualizado: 2026-10-16
owner: Felipe / Claude
tags: [plataforma, notificacoes, telegram, operacao]
---

# Telegram — dois canais que não se misturam

> **1 · Bot de plantão** — no ar e provado em 2026-08-26. @oficialdatabot → chat `1205078565`.
> **2 · Ponte MTProto** — no ar, logada e provada contra o Skynet em 2026-08-26.
>
> Não são dois jeitos de fazer a mesma coisa. O primeiro manda aviso NOSSO para NÓS pela Bot API,
> e não tem risco nenhum. O segundo age como uma PESSOA dentro do Telegram, com o peso que isso
> tem: a sessão vale mais que a senha, e padrão de uso ruim custa a conta, não a mensagem.

## O que é, e o que não é

Canal de **plantão**, não canal de produto. **Nenhum cliente recebe nada por aqui** — o destino é
um chat só, o do operador. Existe porque três avisos custam caro quando ficam horas sem ser lidos:

| Notificação | Dispara em | Custo da demora |
|---|---|---|
| `SaldoProvedorEsgotadoAdmin` | `FilaCreditoService.php:303` | pedido de cliente **represado** até alguém depositar |
| `SaldoProvedorBaixoAdmin` | `VerificarSaldoProvedoresCommand.php:82` | vira o de cima se ninguém recarregar |
| `FonteIndisponivelAdmin` | `FonteSaudeService.php:410` | fonte fora da venda; permanente (`602`/`603`) não se cura sozinho |
| `RpaCanarioQuebrouAdmin` | `RpaCanarioCommand.php:124` | próxima consulta sai errada, com emolumento gasto |

O e-mail continua sendo o **documento** (causa, passo a passo, links). O Telegram é o **cutucão**
que faz o e-mail ser aberto agora. `via()` devolve os dois — nunca só um.

## Peças

| Arquivo | Papel |
|---|---|
| `app/Notifications/Channels/TelegramChannel.php` | POST em `sendMessage`, `parse_mode: HTML` |
| `app/Support/Telegram/Mensagem.php` | Builder do corpo (`linha`/`ficha`/`link`), escape e teto de 4096 |
| `App\Models\User::routeNotificationForTelegram()` | Quem recebe |
| `config/telegram.php` → `bot` | Token, chat, operador, timeout |
| `php artisan telegram:teste` | Prova de ponta a ponta; sem `chat_id`, lista os chats conhecidos |
| `tests/Feature/TelegramCanalTest.php` | Roteamento, falha/recuperação, isolamento por canal e saneamento |

**Sem pacote de terceiro, de propósito.** A Bot API é um POST com dois campos, e `vendor/` vem da
IMAGEM enquanto `app/` vem de bind-mount: `composer require` publica o código sem o pacote e derruba
a produção inteira em 500.

## Invariantes

**Revalidado16/10/2026:** Em Laravel12 da imagem em uso, `NotificationSender::queueNotification()` despacha `SendQueuedNotifications` com um único canal por job. Prova simulada:2 jobs para1 aviso, canais mail/Telegram separados. A justificativa antiga de engolir erro para não repetir e-mail estava incorreta nessa execução. O canal agora lança RuntimeException saneada em falha de transporte ou HTTP/`ok:false` para notificações ShouldQueue; o job Telegram pode retentar sem reenviar o job mail. Notificação sem ShouldQueue continua registrando falha sem lançar. Chamadores que forcem `sendNow` em uma notificação ShouldQueue não recebem essa garantia de isolamento; nenhum uso Telegram assim foi localizado.

Avisos de sessão/processo/A1/canário público, fontes agrupadas/queda/retorno, canário RPA/tribunal e passaporte Anubis usam3 tentativas com backoff60/300s nos jobs existentes. Outros avisos ShouldQueue herdam a política do worker. Não cria fila, tabela ou monitor paralelo. Token/chat ausentes continuam skip intencional; conferir configuração e destinatário faz parte da saúde do canal. Sucesso exige HTTP2xx e `ok=true`; log de aceitação contém somente classe, ID da notificação e HTTP. Falha contém tipo da exceção ou HTTP/código, sem URL com token, texto, destino pessoal ou descrição remota; exceção sem encadear segredo para `failed_jobs`.

🔴 **A API devolve `200` com `ok:false`** em erro de aplicação (chat errado, bot bloqueado). Olhar
só o status HTTP dá sucesso silencioso — conferir `ok`.

🔴 **Todo valor é escapado** (`&`, `<`, `>`). O que alimenta estas mensagens é evidência de origem
externa (erro do provedor, seletor de portal) — justamente o texto mais provável de trazer um `<`
cru, e um só faz a API recusar a mensagem **inteira** com `can't parse entities`.

🔴 **`TELEGRAM_OPERADOR_USER_ID` não é enfeite.** Os avisos saem por
`Notification::send($admins, …)` — **um envio por admin**, todos apontando pro mesmo chat. Hoje há
um admin só (`id 1`); no dia em que nascer o segundo, sem essa trava cada aviso chega **repetido**.
Por isso o canal **não** cai no `chat_id` do `.env` como padrão: quem decide é
`routeNotificationForTelegram()`, e ele devolve `null` pra quem não é o operador.

## ❌ Bot não fala com bot

Testado em 2026-08-26 contra `@Skynet07Robot` (id `6733265490`):

```
{"ok":false,"error_code":400,"description":"Bad Request: USER_BOT_TO_BOT_DISABLED"}
```

Limite de plataforma, sem contorno na Bot API. O destino tem de ser uma **conta pessoal**. Entregar
em outro bot exigiria um userbot MTProto (Telethon/MadelineProto) logado como conta real — outra
stack e risco de ban da conta. Não vale para um cutucão de plantão.

## Ligar

1. `@BotFather` → token (feito: `@oficialdatabot`).
2. Operador abre `t.me/oficialdatabot` na conta **pessoal** e manda `/start`.
3. `php artisan telegram:teste` lista o chat descoberto → copiar o id pro `TELEGRAM_CHAT_ID`.
4. `config:cache` em **app, workers e scheduler** (`bootstrap/` não é montado; `config/*.php`
   editado não reflete sem isso).
5. `php artisan telegram:teste` de novo — tem de entregar a mensagem **e** listar o admin que roteia.

⚠️ **`sed -i` no `.env` custa um restart de produção.** O arquivo é bind de **arquivo**
(`./.env:/var/www/html/.env:ro`, 5 serviços): `sed -i` grava num temporário e faz `rename()`, o
inode muda, e os containers seguem lendo o inode ANTIGO — que some do host e vira inalcançável.
Aconteceu aqui em 2026-08-26 e só se resolveu com `docker compose up -d --force-recreate`. Anexar
com `>>` (que preserva o inode) é o caminho; conferir sempre com `grep` **dentro** do container. E
como o `.env` é `:ro`, não dá para escrever de dentro — o host é o único lado que grava.

⚠️ **`--force-recreate worker` derruba as réplicas extras.** O compose declara 1 worker e a
produção roda 3 (subidas por `--scale`): o recreate removeu `worker-2` e `worker-3` sem recriá-las.
Repor com `docker compose up -d --scale worker=3 worker`.


---

# Parte 2 — Ponte MTProto (conta de usuário)

## Por que ela existe

Medido em 2026-08-26, nosso bot contra `@Skynet07Robot` (id `6733265490`):

```
{"ok":false,"error_code":400,"description":"Bad Request: USER_BOT_TO_BOT_DISABLED"}
```

**Bot não fala com bot**, em canal nenhum — nem em grupo, porque o Telegram não entrega mensagem de
bot para outro bot. Limite de plataforma, sem flag e sem contorno.

O que fala com bot é **conta de usuário**. E conta de usuário só se opera por MTProto
(`core.telegram.org/api`), que é a API oficial e pública com que os clientes de terceiro são
feitos — o `api_id` é emitido para qualquer um em `my.telegram.org`. Não é API escondida.

O que é cinza é o **padrão de uso**, não a API: o que o Telegram pune é comportamento de spam.
Daí toda a arquitetura abaixo.

## A arquitetura, e por que ela é assim

**Duas filas, com funções diferentes. Não é redundância.**

| | Onde | Do que cuida |
|---|---|---|
| Fila `database` (`telegram`) + `EnviarPeloTelegramJob` | Laravel | **Não perder.** Sobrevive a restart, sabe esperar a janela abrir, tem dead-letter |
| Fila serial + tetos + pausa persistida (`src/fila.js`) | container | **Não tomar ban.** Uma ação por vez para a conta inteira |

🔴 **O ritmo TEM de morar no container.** São 3 workers no Laravel: teto aplicado por quem chama é
teto que 3 chamadores furam ao mesmo tempo. A ponte é o último portão antes do MTProto e o único
lugar onde "uma por vez" é verdade. O Laravel só sabe respeitar a recusa dela.

## As travas, em ordem do que realmente derruba conta

1. **`FLOOD_WAIT_X` é sagrado, e a pausa é PERSISTIDA em disco.** O servidor do Telegram lembra do
   prazo; o processo não. Reiniciar o container para escapar da punição é o jeito mais rápido de
   virar limitação em banimento — com o prazo em `/estado/estado.json`, o restart perde esse poder.
   `floodSleepThreshold: 0` no gramjs de propósito: o default faz a lib **dormir sozinha** no flood
   curto e nunca ficamos sabendo, quando esse é o aviso mais valioso que existe aqui.
2. **`PEER_FLOOD` congela tudo.** Não é ritmo — é o Telegram dizendo "você está spammando". Só sai
   por mão humana (`telegram:ponte descongelar`). Descongelar por temporizador deixaria a trava
   virar atraso, com o padrão que a causou intacto. Mesma forma do breaker de fontes.
3. **Serial + espaçamento com jitter** (3s + até 2,5s). Intervalo perfeitamente regular é a
   assinatura mais barata de detectar num cliente: gente não manda mensagem de 5 em 5s exatos.
4. **Tetos em três janelas** — valores vêm do `.env`; em produção, 10/min, 120/h, 600/dia. Só o
   teto por minuto deixaria uma automação quebrada vazar por horas. ⚠️ O teto da ponte não protege
   do anti-flood do **Skynet**: 10 perguntas em 56 s geraram captcha (13/11/2026). A trava, o aviso
   e a liberação ficam em `VerificacaoSkynet` ([contrato](../provedores/skynet/README.md)).
5. **Lista branca de peers, nos DOIS lados** (container e Laravel). Vazia = ninguém. Com um peer
   só, o pior bug possível incomoda UM chat; sem ela, o mesmo bug percorre a agenda e custa a conta.
6. **Nunca relogar sozinho.** Login é humano e raro: conta que pede código de SMS repetidamente é
   conta que o Telegram passa a tratar como comprometida. O servidor só CONECTA com a sessão salva.
7. **Envio é at-most-once.** Um `sendMessage` que estourou o timeout PODE ter chegado. Retentar
   duplica — e mensagem duplicada é o sinal de spam. Por isso o job distingue:
   - **recusa no PORTÃO** (em pausa, teto batido, congelada, desligada) = **nada saiu** → volta para
     a fila com o prazo do próprio servidor. É daqui que vem o "não perde dado".
   - **falha DURANTE o envio** (timeout, rede) = ambíguo → dead-letter, e a reconciliação se faz
     contra `historico()`. **O histórico do Telegram é o livro-razão**, melhor que uma tabela nossa
     espelhando o que achamos que mandamos.

## Peças

| Arquivo | Papel |
|---|---|
| `docker/telegram/src/estado.js` | Pausa e congelamento PERSISTIDOS; contadores das 3 janelas |
| `docker/telegram/src/fila.js` | Serial, espaçamento com jitter, portões |
| `docker/telegram/src/cliente.js` | MTProto (gramjs), tradução de `FLOOD_WAIT`/`PEER_FLOOD` |
| `docker/telegram/src/servidor.js` | Porta interna com token (`/vivo` `/saude` `/enviar` `/perguntar` `/historico` `/descongelar`) |
| `docker/telegram/src/login.js` | Login interativo, uma vez, à mão |
| `App\Services\Telegram\PonteClient` | Única porta do Laravel; 2ª lista branca |
| `App\Jobs\EnviarPeloTelegramJob` | Durabilidade (fila `telegram`) |
| `php artisan telegram:ponte` | `saude` · `enviar` · `perguntar` · `historico` · `descongelar` |
| `tests/Feature/TelegramPonteTest.php` + `docker/telegram/testes/fila.test.js` | 9 + 6 casos |

⚠️ **`queue:work` precisa nomear a fila.** O worker roda `--queue=rpa,telegram,default`; sem
`telegram` ali, o job fica parado para sempre. Foi o bug que já aconteceu com a fila `rpa`.

## Ligar ou recuperar a sessão

1. `my.telegram.org` → **API development tools** → `api_id` e `api_hash` no `.env`
   (`TELEGRAM_API_ID`, `TELEGRAM_API_HASH`) + `TELEGRAM_TELEFONE`.
2. `docker compose --profile telegram up -d telegram`
3. **Login, uma vez:** `docker exec -it oficialdata-telegram-1 node src/login.js` — pede o código
   que chega no Telegram. Grava a StringSession em `/estado/sessao.txt` (0600, volume próprio).
   🔴 **Esse arquivo entra na conta sem senha e sem código. É credencial, não cache.**
4. `PONTE_TELEGRAM_ATIVA=true` + `config:cache` no app, workers e scheduler.
5. `php artisan telegram:ponte saude` → depois `telegram:ponte perguntar "/start"`.

## Qual conta usar

**Não usar número novo nem descartável.** É o oposto da intuição: número recém-criado que começa a
automatizar é o perfil que cai mais rápido. Conta estabelecida tem folga maior — mas se cair, cai a
conta de verdade. A escolha é entre risco de perder a conta pessoal e risco maior de o burner nem
durar. Decisão do dono da conta, não do código.


---

# Parte 3 — Comandos do Skynet (o que a ponte foi buscar)

O `@Skynet07Robot` preenche o que falta na investigação: caminhos de busca que as fontes oficiais
não abrem. A conversa é texto puro — `/comando argumento`, e a resposta vem como mensagem.

| Comando | Grafia | Argumento | Estado |
|---|---|---|---|
| CPF | **`/cpf3`** | 11 dígitos, CPF válido | ligado na Fonte Investigativa |
| Nome | `/nome` | nome COMPLETO (≥ 2 palavras) | ligado no botão Buscar CPF |
| Telefone | `/telefone` | **DDD + número tudo junto**, 10 ou 11 dígitos | desligado |
| E-mail | `/email` | e-mail válido | desligado |
| Placa | `/placa` | `ABC1234` ou `ABC1D23` (Mercosul) | desligado |
| CNPJ | `/cnpj` | 14 dígitos | desligado — existe para plugar depois |

🔴 **`/cpf3` não é `/cpf`.** A grafia mora só em `App\Support\Telegram\ComandoSkynet` pelo mesmo
motivo do catálogo da InfoSimples: decorar em quatro lugares é ter três lugares errados, e
descobrir na marra custa consulta.

🔴 **O argumento é normalizado ANTES de sair.** Argumento malformado não devolve erro — devolve
"não encontrado" **depois** de gastar uma consulta do plano. Telefone formatado (`(67) 99123-4567`)
vira `67991234567` aqui, de graça; recusar depois custa dinheiro.

As respostas de `/nome` e `/cpf3` são interpretadas contra fixtures sanitizadas de respostas reais.
`/nome` num alvo comum repete `RESULTADO: N`; o maior índice é o total. A ponte também junta várias
mensagens e aceita anexo `text/plain` de até 512 KiB — os smokes com 24 e 13 candidatos ainda
vieram como uma mensagem comum. Os demais comandos continuam como texto cru até terem contrato
medido.

## Safeguard LGPD

Cinco dos seis comandos partem de **dado pessoal e devolvem mais dado pessoal** — é a operação que
o safeguard das fontes sensíveis do vertical advocacia já existe para registrar. Então:
`SkynetService` exige **finalidade declarada** (mínimo de `advocacia.sensivel.finalidade_min`
caracteres) em CPF, nome, telefone, e-mail e placa, e registra ator + comando + finalidade na
trilha, com o argumento **mascarado** — o log não pode virar o banco de dados que a busca foi
consultar.

O CNPJ fica de fora porque pessoa jurídica não é titular de dado pessoal. Desligar
`SKYNET_EXIGIR_FINALIDADE` é decisão jurídica, não técnica.

## Peças

| Arquivo | Papel |
|---|---|
| `App\Support\Telegram\ComandoSkynet` | Catálogo: grafia exata, normalização, exigência de cada argumento |
| `App\Services\Telegram\SkynetService` | Gate por comando, normalização, safeguard, trilha |
| `php artisan skynet:consultar {comando} {arg} --finalidade= --json` | Medir formato e depurar. **Gasta consulta do plano** |
| `App\Support\Telegram\RespostaSkynet` | Parser sanitizado de `/nome`, `/cpf3` e `/placa` |
| `App\Services\Consultas\Fontes\Advocacia\ConfirmacaoVeicularFonte` | `/placa` como fonte do catálogo (`confirmacao_veicular`) |
| `tests/Feature/SkynetComandosTest.php` + `tests/Unit/RespostaSkynetTest.php` | Contrato e parser |

`/nome` e `/cpf3` estão ligados por decisão de produto. Telefone, e-mail, **placa** e CNPJ
continuam desligados: ligar um é decidir onde aquele caminho existe no produto, não apenas trocar
ambiente. `/placa` já tem fonte, preço, tela e teste — falta só `SKYNET_PLACA_HABILITADO=true`, e
essa linha é decisão de produto porque a resposta nomeia dado pessoal de TERCEIRO (o proprietário
atual, que não é o alvo da investigação).

## O contrato do `/placa`

Medido em 2026-08-27 contra resposta real; a amostra virou `tests/Fixtures/Skynet/placa.txt` para o
parser mudar sem gastar consulta do plano.

```
• PLACA · SITUAÇÃO · RESTRIÇÃO 1..4 · MARCA/MODELO · COR
• ANO - FABRICAÇÃO · ANO - MODELO · MUNICIPIO · ESTADO · CHASSI · RENAVAM
• DOC. FATURADO · UF - FATURADO · ... ficha técnica ...
• ULTIMA ATUALIZAÇÃO · EMISSÃO ULTIMO CRV
• PROPRIETÁRIO   ← cabeçalho SEM dois-pontos, seguido de CPF/CNPJ + NOME
• POSSUIDOR      ← idem
• USUÁRIO        ← rodapé com o nome da NOSSA conta na ponte; descartado
```

Três coisas que só a medição contou, e que o parser guarda:

1. 🔴 **`PROPRIETÁRIO` e `POSSUIDOR` são blocos, não campos.** O cabeçalho vem sem dois-pontos e os
   dados vêm nas linhas seguintes. `escalares()` não serve aqui: nele a PRIMEIRA ocorrência vence,
   então `NOME`/`CPF/CNPJ` devolveriam sempre o proprietário e o possuidor sumiria calado. Em
   alienação fiduciária, leasing e consórcio os dois DIVERGEM — e é a divergência que decide se há
   o que penhorar.
2. ⚠️ **`EMISSÃO ULTIMO CRV` é TETO da posse atual, não data de transferência.** O CRV é reemitido
   a cada transferência, mas também em segunda via, mudança de característica e mudança de
   município. Autoriza dizer "o dono de hoje tem o carro desde no máximo esta data" e nada além.
   É o mais perto que qualquer fonte nossa chega de datar a saída de um veículo do patrimônio do
   alvo — como indício datado, nunca como prova. Prova é o prontuário do Detran.
3. **`SEM RESTRICAO` é preenchedor de slot**, e não é o sentinela `SEM INFORMAÇÃO` que o parser já
   derruba. Sem filtro explícito a tela desenhava três tags cinzas ao lado da restrição que importa.

**O frescor é o produto.** A resposta medida trouxe `ULTIMA ATUALIZAÇÃO` do dia anterior, contra a
base ANUAL da `historico_veicular` (Direct Data, entrada por CPF). Foi por isso que a fonte existe:
naquela medição, os **três** carros que a base anual ligava a um CPF real já estavam em nome de
terceiros. Vender aquela relação sem este passo é vender lista de placas velhas.

## Log de progresso

- **2026-08-27** — `/placa` virou a fonte `confirmacao_veicular`: entra pela placa que a
  `historico_veicular` descobre e devolve o proprietário ATUAL, restrições e a data do último CRV.
  Preço R$ 1,00 cheio, escada por tier de R$ 0,40 a R$ 0,80 — cobrada **por placa**, porque o custo
  é por placa e o alvo pode ter 1 ou 9 carros. O bem promove de `INDETERMINADO/INDICIO` para
  `proprietario` ou `ex_proprietario` em `REGISTRO_OFICIAL`, comparando o documento do dono com o do
  alvo; sem comparação possível, não promove nada. Migration canonizou a placa
  (`OOU-3291` → `OOU3291`) para as duas fontes casarem na mesma chave de bem. Gate
  `SKYNET_PLACA_HABILITADO` **fechado**.
- **2026-08-26** — `/nome` e `/cpf3` entraram na Investigação por R$ 1,00 cada. Smokes de nomes
  comuns provaram 24 e 13 candidatos em mensagem comum; suporte a `.txt` ficou pronto. O parser
  usa máscara + nome canônico, descarta vizinhos e a Fonte Investigativa projeta endereços,
  contatos e parentes do resultado persistido no canvas.
- **2026-08-26** — **ponte no ar**: login feito (conta id `1205078565`), gate ligado, `/start`
  respondido pelo Skynet. Catálogo dos 6 comandos + `SkynetService` com safeguard de finalidade e
  `skynet:consultar`. 10 testes. `/cpf3` e `/nome` foram ligados no mesmo dia, ao ganharem
  tela na Investigação; os outros quatro seguem desligados.
- **2026-08-26** — **ponte MTProto**: container `telegram` (gramjs), fila serial com jitter, tetos
  em 3 janelas, pausa de `FLOOD_WAIT` persistida, congelamento por `PEER_FLOOD`, `PonteClient`,
  `EnviarPeloTelegramJob` na fila `telegram` e `telegram:ponte`. 6 testes no container + 9 no
  Laravel. Ativada no mesmo dia depois do `api_id`/`api_hash` e login interativo.
- **2026-08-26** — canal do bot, builder, roteamento, `telegram:teste` e 10 testes. `.env` preenchido,
  containers recriados (o bind de arquivo exigiu — ver aviso acima) e `config:cache` nos 5.
  Entrega confirmada no chat do operador. 118 testes de notificação passando.


## Retentativa e evidência de canal — 16/10/2026

- [x] Falha antes engolida permanece retentável no job isolado do Telegram; mesmos avisos/destinatários/canais.
- [x] 93 testes/464 asserções aprovados em16/10 (canal Telegram, vigia, canários e agrupamento), com HTTP/mail/fila simulados; teste executa mail1vez, falha Telegram e retenta só seu job. Ensaios também cobrem recusa `ok:false`, transporte, recuperação, configuração, roteamento, backoff e ausência de segredo nos logs/exceções. Pint em13 arquivos aprovado. Suíte usa TEST_TOKEN próprio para isolar Storage::fake de outras tarefas simultâneas.
- [x] Produção16/10/2026 14:39 UTC:3 admins com e-mail,1 rota Telegram, token configurado, fila database/mailer smtp. Fila pendente0, failed_jobs17, nenhum dos17 é envio de notificação (classes/datas conferidas sem publicar payloads). Isso não é recibo de entrega. `queue:restart` sinalizou encerramento após job corrente; três workers e worker-api voltaram às14:39:14–14:39:16 UTC, comprovando carregamento do código. Não foi reiniciado navegador nem container RPA. Evidências sanitizadas em `assets-privados/saude-alertas-telegram-20261016/`.
- [ ] Entrega/leitura externa por canal e recuperação definitiva de job falho ainda sem comprovação.

Retentativa após timeout pode duplicar uma mensagem Telegram já aceita sem resposta: entrega exatamente uma vez não está provada. Falha definitiva após3 tentativas fica em `failed_jobs`; lembretes de incidentes persistentes seguem as janelas existentes, mas uma recuperação cujo job de envio falhe definitivamente não tem recibo externo garantido. Aceitação pela API não prova leitura no telefone. Não houve envio externo de teste, replay da fila, alteração de preço/gate ou sessão/browser. Falha geral de canal/host ainda exige vigilância independente.

Log16/10/2026: corrigida premissa de canais no mesmo job; retentativa e registros sem segredo, workers atualizados após job corrente e prova simulada sem mensagem externa.


**Aceitação real do canal16/10/2026:** registros existentes após a reciclagem dos workers mostram4 aceites `telegram: sendMessage aceito`, HTTP200 e `ok=true`, classe `JuntaSessaoCaiuAdmin` (últimos14:43:54/14:44:53/14:45:40 UTC). São notificações da operação normal do vigia, não envios de teste ou replay provocado. Comprova aceitação pela Bot API, sem prova de leitura no telefone ou recibo de e-mail. Extrato sanitizado em `assets-privados/saude-alertas-telegram-20261016/saude-telegram-aceitacao-real-20261016.json`.
