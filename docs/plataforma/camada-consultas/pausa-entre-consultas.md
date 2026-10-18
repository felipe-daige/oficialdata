---
status: concluido
atualizado: 2026-09-14
owner: Felipe / Claude
tags: [consultas, throttle, rate-limit, concorrencia, stress]
---

# A pausa entre consultas

O que impede que três workers batam na mesma origem ao mesmo tempo — e onde essa proteção termina.

## São DOIS mecanismos, e eles não fazem a mesma coisa

| | `ThrottleProvider` | `pausa_ms` do provider |
|---|---|---|
| Onde vive | lock no **cache** (`database` em produção) | `usleep()` dentro do provider |
| Alcance | **global**: os 3 workers disputam a mesma janela | **um processo**, entre requisições da MESMA busca |
| Configuração | `consultas.providers.{x}.rate_limit_por_segundo` | `consultas.providers.{x}.pausa_ms` |
| Quem tem | `infosimples` (1/s), `portal_transparencia` (6/s), `directdata` (2/s), `saj_certidoes` (1/s) | `esaj` (350 ms), `siam`, `cetesb`, `saj_certidoes`, `portal_transparencia` |

🔴 **Confundir os dois é supor proteção que não existe.** `pausa_ms` é educação com origem pública
dentro de uma busca; ele não sabe que existem outros workers.

## O throttle global funciona — medido, não suposto

Stress de 2026-09-14 no contêiner de produção, com o cache real, 8 processos concorrentes e janela
de 500 ms (provider fictício, para não tocar a fila de cliente):

```
+0,00 · 0,50 · 1,00 · 1,50 · 2,00 · 2,50 · 3,00 · 3,50 s
```

Espaçamento exato, deriva zero. O lock cruza processo.

⚠️ **Isso não se prova no contêiner de teste:** ele usa `CACHE_STORE: array`, que é por processo.
A suíte cobre a janela e a aritmética; o cruzamento de processo é o harness
`storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/stress/stress-throttle.sh`:

```
bash storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/stress/stress-throttle.sh <provider_ficticio> <rps> <n_processos>
```

🔴 **Não rode o harness junto de uma suíte, nem dois blocos de `pest` juntos.** Em 2026-09-14 a
mesma suíte devolveu 11, depois 198 e depois 97 falhas em corridas idênticas — todas
`QueryException`. Não era regressão: é o `RefreshDatabase` de duas corridas disputando
`oficialdata_test`. **Vermelho que muda de número entre corridas idênticas é concorrência, não
defeito.** O sintoma engana porque parece catastrófico; o teste é repetir sozinho.

⚠️ **O harness custa MEMÓRIA no contêiner de produção, e o `n` é o multiplicador.** Cada processo é
um `artisan tinker`, ou seja um boot completo do Laravel: medido em 2026-09-14, o contêiner `app`
sai de **331 MiB** para **779 MiB** com 8 simultâneos — **~56 MiB por processo** —, e volta sozinho
ao terminar (não vaza). Os 15 do teste do precipício custam ~1,2 GB.

Isso sozinho não derruba uma máquina de 16 GB, mas **soma com o que mais estiver rodando**: na noite
de 14/09 o stress junto de corridas de `pest` deixou o host sem memória e o supervisor matou duas
tarefas de fundo. Antes de rodar com `n` alto: `free -m`, e de preferência fora do horário de
consulta. O harness não é instrumento de rotina — ele existe para provar uma mudança, não para
monitorar.

## 🔴 O precipício do lock — e a folga que nos separa dele

`aguardar()` segura o lock **durante** a espera. Então o enésimo da fila leva ~(n−1) × janela só
para ADQUIRIR o lock, e o `block(10)` desiste em 10 s lançando `LockTimeoutException`.

**Ninguém captura essa exceção no caminho principal** (`ProcessarConsultaJob::consultarFonte`, e o
laço de fontes não tem `try`): ela derrubaria o job de uma consulta **já paga**, e o dinheiro só
voltaria pelo caminho lento do `consultas:expirar-travados`.

Stress com 15 processos e janela de 1 s: **12 passaram, 3 estouraram** em ~10 s — exatamente onde a
conta manda.

```
tolerância = 10 s / janela + 1 = 10 × rps + 1 chamadas concorrentes
```

| provider | rps | tolera | concorrência real | folga |
|---|---|---|---|---|
| `infosimples` | 1 | 11 | 3 | 8 |
| `directdata` | 2 | 21 | 3 | 18 |
| `portal_transparencia` | 6 | 61 | 3 | 58 |
| `saj_certidoes` | 1 | 11 | 3 | 8 |

✅ **Não era alcançável nem antes do conserto.** A concorrência real é **3**: três containers `worker`, um `queue:work`
cada, e nenhum controller chama o throttle de forma síncrona. Vira alcançável se alguém **escalar
worker** ou **baixar um `rps`** — e é isso que o teste
`ThrottleProviderTest` ("todo rate limit configurado tolera mais concorrência do que a real") pega
antes da produção, com margem 8. Provado que morde: com `INFOSIMPLES_RATE_LIMIT=0.5` ele falha e diz
o que fazer.

### ✅ A rede por baixo — fila cheia CEDE a pausa (2026-09-14)

`aguardar()` captura a `LockTimeoutException`: estourando a espera, a consulta **segue sem a pausa**
e registra `throttle: fila cheia, consulta seguiu SEM a pausa` no log.

⚠️ Furar a cadência é o mal MENOR, de propósito: a origem responde a isso com um código que já
sabemos tratar (`retry`, com auto-retry e estorno), enquanto o job morto **não entrega nem devolve**.
É a mesma escolha do portão por portal do e-SAJ — os dois mecanismos de espera do motor degradam do
mesmo jeito, em vez de um ceder e o outro explodir.

E quem cedeu **não** libera o lock alheio: isso deixaria dois processos espaçando contra a mesma
janela. `consultas.throttle.espera_fila_s` (env `CONSULTAS_THROTTLE_ESPERA_FILA_S`, 10 s) dimensiona
a fila sem deploy, como o `espera_portal_s` do e-SAJ.

## Por que o e-SAJ não entra na tabela de rps — e o que ele tem no lugar

`consultas.providers.esaj` declara só `pausa_ms`, e `ThrottleProvider::aguardar('esaj')` é **no-op**
de propósito. Não é esquecimento: cadência não resolve o problema dele (ver abaixo), e o que ele tem
é o **portão por portal** da seção seguinte.

A conta que motivou o portão, medida no TJSP em 2026-09-14 do host de produção:

| requisições simultâneas | latência |
|---|---|
| 1 | 29 s |
| 2 | 28,5 · 29,4 s |
| **4** | 29,5 · 33,3 · 42,4 · **65,6 s** |
| 8 | 2 servidas em 81 s, 2 recusadas na hora |

Com o teto antigo de 60 s, a própria concorrência empurrava a fonte para fora — foi parte do
pisca-pisca de 13/09 (ver [`../../verticais/advocacia/conferencia-tribunais.md`](../../verticais/advocacia/conferencia-tribunais.md)).
Hoje o teto do TJSP é 120 s **e** o portão serializa por portal: a degradação não chega a acontecer.

## ✅ O teto por PORTAL — no ar desde 2026-09-14

`EsajProvider::comPortalExclusivo()`: **uma busca por vez em cada portal de tribunal**, com lock no
cache (vale entre os 3 workers).

🔴 **É MUTEX, não cadência — e a distinção é o ponto.** Um `rate_limit_por_segundo` espaça o INÍCIO
das chamadas; cada busca do e-SAJ dura dezenas de segundos, então espaçar partidas em 350 ms ainda
deixa três buscas em voo. O que degrada o portal é a CONCORRÊNCIA. Declarar um rps aqui teria a
aparência do conserto sem o efeito.

🔴 **A chave é o HOST, não o caderno nem o provider.** `cpopg` (1º grau) e `cposg` (2º) moram no
mesmo servidor e disputam o mesmo backend — gatear por caderno os deixaria competindo. E por portal,
não por provider: o `esaj` atende 12 tribunais, e um portão único faria o TJAL esperar o TJSP sem
motivo físico.

### A prova, com controle (2026-09-14, TJSP 1º grau, 3 buscas simultâneas do host de produção)

| | p1 | p2 | p3 | leitura |
|---|---|---|---|---|
| **portão LIGADO** | +11,57 s | +22,94 s | +34,36 s | serializado, ~11,4 s de busca cada |
| **portão DESLIGADO** | +11,24 s | +11,32 s | +11,46 s | as três ao mesmo tempo |

Harness: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/stress/stress-esaj-portal.sh <slug> <documento> <n>`.

⚠️ Mesmo custo de memória do harness acima (~56 MiB por processo), **mais** o tráfego real contra um
portal público e gratuito. Rodar com `n` pequeno: três buscas já provam a serialização, e rajada é
como tribunal ganha WAF.

### ⚠️ O trade-off, medido e assumido

No controle acima as três buscas CONCORRENTES custaram 11,3 s cada — ou seja, **em alvo leve a
concorrência não degrada nada**, e o portão só acrescenta fila (o terceiro esperou ~23 s). O ganho
aparece no alvo PESADO, que é onde a origem sofre: 1 busca = 29 s contra 4 simultâneas em
29 · 33 · 42 · **66 s**, e 8 simultâneas com duas recusadas na hora.

Fica LIGADO porque o que se protege é uma origem pública gratuita que não temos como substituir —
rajada é como tribunal ganha WAF, e já provocamos o banner de "origem ocupada" com o nosso próprio
tráfego de medição. O custo é fila em caso raro (2–3 workers no mesmo tribunal ao mesmo tempo);
dentro de um job as fontes já rodam em série, então o portão não cobra nada ali.

### 🔴 Best-effort, e isso não é detalhe de implementação

Se a espera estourar `espera_portal_s` (90 s), a busca **segue sem o portão**, degradando para o
comportamento anterior — e registra `e-SAJ: portão do portal cedeu por espera` no log.

Um portão que lançasse derrubaria o job de uma consulta **já paga**: é exatamente o defeito que o
stress do `ThrottleProvider` encontrou acima (`LockTimeoutException` não capturada). O worker mata o
job em 600 s e um lote consulta várias fontes — segurar minutos numa delas mataria o lote inteiro.

O TTL do lock é o teto do portal + 30 s: processo morto devolve a vez sozinho em vez de trancar o
tribunal até alguém perceber. E quem cedeu **não** libera o lock alheio — isso abriria o portal para
dois.

Interruptor: `ESAJ_PORTAL_EXCLUSIVO=false`. Testes: `tests/Feature/Advocacia/EsajPortalExclusivoTest.php`.
