---
status: pendente
atualizado: 2026-11-03
owner: OficialData
tags: [rpa, chrome, sessoes, infraestrutura, protocolo, analise]
---

# Organização da frota de RPAs, Chromes e sessões — análise e protocolo

Medido em 03/11/2026, com a frota em produção, ao preparar o rebuild do `rpa-1`
([runbook](rebuild-rpa-1.md)). A pergunta que gerou este documento foi *"onde vamos alocar os
Chromes, algo se perdeu, e qual o protocolo para isso não acontecer"*.

> **A resposta curta é desconfortável: não é o rebuild que vai nos fazer perder sessão. Estamos
> perdendo agora, em silêncio, sem rebuild nenhum — e a plataforma continua vendendo.**

## 1. O que existe hoje, medido

### 1.1 Contêineres de RPA

⚠️ Esta seção foi escrita com DEZ contêineres; desde 05/11/2026 há **onze** — entrou o
`oficialdata-rpa-tjes-1` (certidão do TJES, no compose, `unless-stopped`, sem perfil de Chrome: o
navegador é honesto e descartável por pedido). Os dois nós de autonomia fiscal (`rpa-sp-autonomia`,
`rpa-se-autonomia`) seguem fora desta tabela. `rpa-sp-autonomia` está **parado desde 23/11**
(`restart=no`; criado sem `--init`, travou por zumbis): retomada em
[SEFAZ-SP](../../provedores/sefaz-sp/README.md#para-retomar).

| Contêiner | No compose? | `restart` | Perfis de Chrome |
|---|---|---|---|
| `oficialdata-rpa-1` | ✅ `rpa` | `unless-stopped` | 3 em `/estado` · **2 em `/tmp`** |
| `oficialdata-rpa-onr-1` | ✅ `rpa-onr` | `unless-stopped` | descartável do puppeteer |
| `oficialdata-rpa-sigef-1` | ✅ `rpa-sigef` | `unless-stopped` | — |
| `oficialdata-rpa-ceat-1` | ✅ `rpa-ceat` | `unless-stopped` | — |
| `oficialdata-rpa-tjes-1` | ✅ `rpa-tjes` | `unless-stopped` | — (Chrome honesto por pedido) |
| `oficialdata-rpa-cjf-1` | ✅ `rpa-cjf` | `unless-stopped` | — |
| `oficialdata-rpa-crf-1` | ✅ `rpa-crf` | `unless-stopped` | — |
| **`rpa-ccc-atendente-central`** | 🔴 **nenhum** | 🔴 `no` | `/estado/sessao/perfil` (vol. `rpa-perfil-ccc`) |
| **`rpa-humano-ccc`** | 🔴 **nenhum** | 🔴 `no` | `/estado/sessao/perfil` (vol. `rpa-perfil-ccc`) |
| **`rpa-humano-jucees`** | 🔴 **nenhum** | 🔴 `no` | `/estado/sessao/perfil` (vol. `rpa-perfil-jucees`) |
| **`rpa-login-humano-diagnostico`** | 🔴 **nenhum** | 🔴 `no` | `/estado/diagnostico/perfil` |

### 1.2 Cinco Chromes logados no `rpa-1`

| Rótulo | Perfil | Display | Idade | Sobrevive a recreate? |
|---|---|---|---|---|
| `govbr-recuperacao` | `/estado/chromes/...` (2,0 G) | `:90` | 11,2 d | ✅ |
| `sefaz-sp-isolado-20261102` | `/estado/chromes/...` (205 M) | — | — | ✅ |
| `sefaz-humano-20261101-2` | `/estado/chromes/...` (225 M) | — | — | ✅ |
| **`tjsp-eproc-processos`** | **`/tmp/...` (2,2 G)** | `:92` | — | 🔴 **não** |
| **`govbr-diagnostico-20261019`** | **`/tmp/...` (588 M)** | `:93` | 7,4 d | 🔴 **não** |

### 1.3 🔴 E o estado das sessões, AGORA

| Sinal | Estado |
|---|---|
| `eproc_tjsp` · `eproc_tjsc` | **CAIU** |
| `pdpjprocessos` · `pdpjseeu` | **CAIU** |
| `jucemg` | **CAIU** |
| `mte` | **SEM_CHROME** |
| `jucees` · `jucese` · `ccc` | INDEFINIDO |
| `ccc_atendente` · `mte_atendente` · `sigef_atendente` · `tjto_atendente` | VIVO |

**Cinco caídas, três indefinidas — e todos os atendentes marcando VIVO.** É a ilustração exata da
regra que já está escrita e que a frota não respeita: *processo vivo não é prova de sessão viva*.

## 2. Diagnóstico — cinco falhas estruturais

### F1. Três classes de armazenamento, por acidente

Convivem hoje: volume compartilhado (`rpa_estado:/estado`), volume por contêiner
(`rpa-perfil-ccc`, `rpa-perfil-jucees`, `rpa-login-humano-diagnostico`) e **sistema de arquivos do
contêiner** (`/tmp`). Ninguém escolheu três; elas apareceram uma a uma. O resultado é que a
durabilidade de uma sessão depende de qual comando a criou, meses atrás.

O `CatalogoSessoes` diz, do perfil do eproc: *"o dispositivo confiável fica no disco"*. Verdade num
`restart`, **falso num `recreate`** — e nada no sistema marca essa diferença.

### F2. Quatro contêineres fora do compose, com `restart: no`

Não voltam de um reboot do host, não aparecem em `docker compose ps`, não têm receita versionada.
Foram criados à mão em 21/10 e só continuam de pé porque ninguém reiniciou a máquina. **Um reboot
derruba CCC e JUCEES sem nenhum alarme dizer por quê**, porque a procura vai olhar o compose.

### F3. ~~Dois contêineres apontando para o MESMO perfil~~ — 🔴 **FALSO, remedido em 03/11 (6ª parte)**

Esta seção dizia que `rpa-ccc-atendente-central` e `rpa-humano-ccc` **rodavam Chrome** sobre o mesmo
`/estado/sessao/perfil`, que era "uma corrida esperando acontecer", e a Onda E propunha separá-los.

O `docker inspect` diz outra coisa, e ela importa:

| | Medido em 03/11 |
|---|---|
| `rpa-ccc-atendente-central` → `PidMode` | `container:<rpa-humano-ccc>` |
| idem → `NetworkMode` | `container:<rpa-humano-ccc>` |
| comando dele | `porta=$(head -1 /estado/sessao/perfil/DevToolsActivePort); node ccc-atendente.mjs --atender --porta "$porta"` |
| processos Chrome principais, vistos dos dois | **1** (os mesmos PIDs, porque o namespace é o mesmo) |

É **sidecar**: existe UM Chrome, aberto pelo humano, e o segundo contêiner o **dirige por CDP** em
`127.0.0.1` — possível justamente porque divide o namespace de rede. É o padrão certo para navegador
que não se pode relançar, e **separá-los quebraria o CDP**.

Fica a lição de método: *montar o mesmo volume não é ser dono do perfil*. Dois donos é dois
**processos** Chrome no mesmo diretório — e disso quem sabe é o inventário de Chromes, não a lista de
montagens. O `rpa:auditar-frota` reconhece sidecar desde a mesma data (§8.4.2), com teste.

A falha que sobra do par é outra, e é a F2: os dois nasceram à mão, com `restart: no`.

### F4. Código de produção fora do repositório

🔴 **Remedido em 03/11 (2ª parte): o exemplo que esta seção dava estava errado.** Dizia que
`/app/tjto-atendente.mjs` "não existe em `docker/rpa/`" — existe, com md5 idêntico
(`8101c772…`) em três lugares: a cópia em execução, a da imagem (`/app/ferramentas/`) e a do git
(`ce7da457`). O `.sh` que o sobe faz `docker cp` **do repositório**, e o religador o chama de 2 em
2 min; rebuild nenhum o perde. Ver [rebuild §2](rebuild-rpa-1.md).

A falha é real, só mora noutro lugar: **26 rascunhos em `/app` fora do repositório**, dois deles
(`sigef-smoke.mjs`, `tjto-atendente.test.mjs`) com conteúdo **divergente** da versão versionada — e
divergência é pior que ausência, porque a cópia do repo parece cobrir o que não cobre.

🔴 E o caso consumado: **`node /tmp/es-pa.mjs` roda há ~22 h com o arquivo já apagado do disco.**
Não há cópia no repo, na imagem nem no resgate. Esse já se perdeu.

E a regra 4 vale além de `/app`: rodam de `/estado` o `mte-atendente/atendente.mjs`, o
`sigef-atendente/`, o `govbr-manter/manter.mjs` e os `releases/` de `sefaz-pb` e `sefaz-estaduais`.
O auditor precisa varrer os dois diretórios, e tratar **divergência** como achado próprio.

### F5. 🔴 Sessão morta não fecha a porta de venda

`JuntasSessaoVigia` sabe que a sessão caiu e avisa o admin. Mas quem **tira a fonte da prateleira**
é a `PortaDeVenda`, e ela é alimentada **só pelos canários HTTP** — `RpaJuntasVigiarCommand` não a
chama nenhuma vez.

Consequência direta, hoje: `certidao_tjsp_criminal_eproc` está em
`advocacia.fontes_publicas_liberadas` com `eproc_tjsp` **CAIU**; `mte_certidao_debitos` depende de
`mte`, que está **SEM_CHROME**; `ccc_ie` depende de `ccc`, **INDEFINIDO**. **O cliente pode
comprar as três — pela tela e pela API — e a falha só aparece depois da cobrança.**

É aqui que a desorganização vira dinheiro e reputação, e não no rebuild.

## 3. O padrão de alocação

Seis regras. São curtas de propósito: regra que não cabe na cabeça não é seguida.

1. **Perfil logado mora em volume nomeado, sempre.** Caminho canônico:
   `/estado/chromes/<rótulo>/perfil`. `/tmp` é só para perfil descartável de tarefa, que morre no
   fim dela (o `navegador-honesto.js` já faz certo).
2. **Um perfil, um Chrome, um dono.** Dois contêineres no mesmo perfil é defeito, não arranjo.
3. **Contêiner nasce no compose, com `restart: unless-stopped`.** Contêiner à mão é incidente de
   plantão, e tem de ser convertido ou morto no mesmo dia — nunca virar permanente.
4. **Código que roda em produção está no repositório.** `/app/*.mjs` solto é dívida, e some no
   próximo build.
5. **O rótulo é a identidade; o display e a porta são voláteis.** Já é a regra do
   `CatalogoSessoes` e vale para tudo.
6. **Sessão sem prova de vida fecha a porta de venda, sozinha.** Prova é resposta da origem, nunca
   processo vivo nem CDP acessível.

## 4. O protocolo — quatro ritos

### Rito 1 · Nascimento de uma sessão
Antes de existir: rótulo definido, perfil em `/estado/chromes/<rótulo>/`, linha no
`CatalogoSessoes` (o que é, quem mantém, teto, passo de recuperação por causa), sinal no vigia e
fonte mapeada em `mapaVenda()`. **Sessão que não está no catálogo não existe** — e por isso não
pode sustentar fonte à venda.

### Rito 2 · Prova de vida
Cada sessão declara **uma leitura barata na origem** que prova que está viva. Sem essa leitura, o
estado é `sem prova` e a porta fecha. Processo de pé, CDP respondendo e keep-alive rodando são
indícios operacionais, nunca prova.

### Rito 3 · Mudança de infraestrutura
Rebuild, recreate, restart e reboot seguem o [runbook do `rpa-1`](rebuild-rpa-1.md): foto do painel
antes, resgate do que é perecível, mudança, religação na ordem, conferência contra a foto. Nenhum
desses verbos é rotina enquanto houver perfil perecível.

### Rito 4 · Perda
Quando um sinal cai: a porta fecha sozinha (regra 6), o admin é avisado com o passo exato daquela
causa, e o reparo é registrado no ledger da sessão. **Fonte só volta à prateleira com prova nova**,
nunca por alguém ter religado o processo.

## 5. O que faz a regra valer

Documento sozinho apodrece — este diretório já tem bons documentos e a frota mesmo assim chegou
aqui. O protocolo precisa de dentes, e eles são três, em ordem de valor:

| # | Dente | O que impede | Esforço |
|---|---|---|---|
| 1 | ✅ **FEITO** — `PortaDeVenda` passa a ouvir os sinais de sessão (F5) | cliente comprar fonte com sessão morta | pequeno — o mecanismo existia, faltava a ligação |
| 2 | ✅ **FEITO 03/11** — `rpa:auditar-frota` confere os seis invariantes e separa FALHA de SEM PROVA; 16 testes. Primeira corrida real: **44 violações** (§8) | a frota voltar a divergir em silêncio | médio |
| 3 | 🟡 **Migração dos 2 perfis perecíveis + adoção dos 4 contêineres no compose** — os serviços já estão escritos (Onda D); falta o cutover, que mata Chrome logado | perder sessão em qualquer recreate ou reboot | médio, e o de maior risco — exige janela |

O dente 1 é o que eu faria primeiro: é o menor, e é o único que protege **o cliente** em vez de
proteger a operação.

## 6. Plano em ondas

| Onda | O quê | Reversível? | Precisa de janela? |
|---|---|---|---|
| **A** | ✅ **FEITA 03/11** — 2 perfis (2,2 G + 588 M) e os 26 `.mjs` de `/app` copiados a quente para `/estado/resgate-20261103/`, `Cookies` conferidos. R$ 0,00, nada interrompido. A cópia boa, com o Chrome fechado, continua sendo a do dia do rebuild ([runbook §5.2](rebuild-rpa-1.md)) | sim | **não** |
| **B** | ✅ **FEITA 03/11** — `PortaDeVendaSessoes` liga os sinais de sessão à porta de venda, chamada pelo `rpa:juntas-vigiar` (10 em 10 min, que casa com a janela de confirmação de 10 min da `PortaDeVenda`). Derruba em `CAIU`/`SEM_CHROME`; `INDEFINIDO` **não** derruba, porque falta de prova não é prova de queda. 7 testes | sim | não |
| **C** | ✅ **FEITA 03/11** — auditor `rpa:auditar-frota` + inventário da frota pelo host + 16 testes, provados quebrando (§8) | sim | não |
| **D** | 🟡 **ESCRITA 03/11** — os 4 serviços estão no `docker-compose.yml`, com `restart: unless-stopped`, receita extraída campo por campo do `inspect`, e os 3 volumes de perfil como `external: true`. 🔴 **O cutover NÃO foi feito**: `up -d` cria contêiner novo ao lado do antigo, e a troca mata o Chrome logado — é passo de janela (§9.2) | sim | sim, curta |
| **E** | ❌ **CANCELADA 03/11 — separar quebraria o CDP.** Não são dois donos: é sidecar (§F3). O que valia nela virou a correção do auditor (§8.4.2) | — | — |
| **F** | Rebuild do `rpa-1` com o porte do TJPA, pelo runbook | sim (tag antiga no host) | sim |
| **G** | ❌ **CANCELADA 03/11 — premissa falsa.** `tjto-atendente.mjs` já está no git e o `.sh` o recopia de lá a cada religamento (F4). Em lugar dela: triar os 26 rascunhos de `/app` (commitar, apagar ou declarar descartáveis) e aceitar `/tmp/es-pa.mjs` como perda | sim | não |

A ordem não é arbitrária: **A, B e C não param nada** e tiram a maior parte do risco. D, E e F
pedem janela e só valem depois que o auditor existir — senão não há como provar que a frota voltou
inteira.

## 7. O que isso custa hoje na entrega

- **Plataforma e API vendem três fontes com sessão morta** (`certidao_tjsp_criminal_eproc`,
  `mte_certidao_debitos`, `ccc_ie`). A falha aparece depois da cobrança, com estorno e atrito.
- **Nenhum reboot do host é seguro**: quatro contêineres não voltam, e dois perfis de 2,8 G
  morrem em qualquer recreate.
- **O diagnóstico de queda é caro** porque o sinal mente por construção: o atendente diz VIVO
  enquanto a sessão está morta há horas.

## 8. O auditor — `rpa:auditar-frota` (03/11/2026)

```bash
scripts/rpa/rpa-frota-inventario.sh                  # no HOST: colhe (somente leitura)
docker exec -u www-data oficialdata-app-1 php artisan rpa:auditar-frota --sem-prova
```

Exit 1 com qualquer FALHA. **SEM PROVA não derruba o comando** — é informação, não acusação, e é a
distinção que o auditor existe para preservar.

### 8.1 As peças, e por que são duas

| Peça | Onde roda | O que faz |
|---|---|---|
| `scripts/rpa/rpa-frota-inventario.sh` | **host** | `docker ps`/`inspect`, `ps` e `md5sum` → `frota.json` no volume. Somente leitura: não reinicia, não abre Chrome, não paga solver |
| `App\Services\Rpa\InventarioFrota` | app-1 | lê o `frota.json`; ausente = sem prova, nunca "frota em ordem" |
| `App\Services\Rpa\AuditorFrota` | app-1 | os seis invariantes, sem I/O — por isso cada regra tem teste |
| `rpa:auditar-frota` | app-1 | relatório, `--json`, `--sem-prova` |
| `scripts/rpa/rpa-frota-inventario.{service,timer}` | host | de hora em hora. ⚠️ **escritos, NÃO instalados** — habilitar é ato operacional |

São duas porque o `app-1` **não tem o socket do Docker**, e não deve ter: contêiner de aplicação que
fala com o Docker é dono da máquina.

### 8.2 🔴 A lição que a primeira corrida real ensinou

A primeira versão lia o `docker-compose.yml` e os `.mjs` de `docker/rpa/` **do disco do `app-1`** —
e acusou **33 scripts "fora do repositório" e os 10 contêineres "fora do compose"**, todos falsos.
Causa: o `app-1` monta `app/`, `config/`, `routes/`, `resources/`, `database/` e `public/*`, e **não**
monta `docker-compose.yml` nem `docker/rpa/{ferramentas,src,testes}`. **O auditor roda onde o
repositório não está.**

Por isso a lista de serviços do compose e o índice md5 dos `.mjs` versionados viajam **dentro do
`frota.json`**, colhidos no host; o disco local ficou só como alternativa de desenvolvimento. E, sem
nenhum dos dois, o veredito é SEM PROVA — porque **alarme que acusa tudo é alarme que se desliga**,
que é o mesmo defeito da invariante 1 do diretório vista pelo avesso.

O índice é **por nome de arquivo**, não por caminho: o script chega ao contêiner por `docker cp` para
`/app/<nome>.mjs`, então o caminho de execução nunca bate com o do repositório.

### 8.3 As 44 violações da primeira corrida

| Invariante | Qtd. | Quem |
|---|---|---|
| `codigo_fora_do_repo` | 24 | 23 rascunhos de `/app` **mais `/tmp/es-pa.mjs`**, que roda com o arquivo já apagado |
| `codigo_divergente_do_repo` | 6 | `/app/sigef-smoke.mjs`, `/app/tjto-atendente.test.mjs` e os 4 que rodam de `/estado` (`govbr-manter/manter.mjs`, `mte-atendente/atendente.mjs`, os 2 `sefaz-*/releases/.../servidor.mjs`) |
| `container_no_compose` | 4 | os quatro à mão de 21/10 |
| `container_reinicia_sozinho` | 4 | os mesmos quatro, `restart: no` |
| `perfil_sem_rotulo` | 3 | `govbr-recuperacao`, `sefaz-humano-20261101-2`, `sefaz-sp-isolado-20261102` — vivos em volume, sem linha no `CatalogoSessoes` |
| `perfil_em_volume` | 2 | os dois perecíveis de `/tmp` (some quando o §5.2 do runbook rodar) |
| `um_perfil_um_dono` | 1 | `rpa-perfil-ccc`, montado por `rpa-ccc-atendente-central` **e** `rpa-humano-ccc` (F3) |

🟢 **E o que ele NÃO acusou é tão importante:** `tjto-atendente.mjs` não aparece, porque de fato está
no git — é a prova automatizada de que a Onda G não existia.

### 8.3.1 Triagem dos 25 rascunhos — **todos apagados, nenhum commitado** (03/11, 5ª parte)

A pergunta era *commitar ou apagar*. A resposta, arquivo por arquivo, foi **apagar os 25**: nenhum
tinha conhecimento que o repositório já não guardasse em forma melhor. O teste aplicado não foi
"parece útil?", e sim **"a lição está escrita e o código bom está versionado?"**.

| Família | Qtd. | Por que apagar |
|---|---|---|
| `sigef-*` (raw-smoke ×5, correcao-smoke, login-menu, pagina2, recuperar-menu, revalidar-get, validacao-probe) | 11 | iterações de medição do captcha do SIGEF. O robô nasceu delas e está versionado inteiro em `docker/rpa/src/sigef/` (16 arquivos, com testes); o ledger de smokes pagos está em `docs/provedores/incra/sigef-smokes.md` |
| `tjto-*` (medir, sessao-medir, reentrada-verificar, seeu ×4, tjto2-busca) | 8 | sondas do eproc e do SEEU do TJTO. Contrato, catálogo e smokes vivem em `docs/provedores/tjto/` (14 arquivos) e o atendente está em `ferramentas/tjto-atendente.mjs` |
| `trf6-browser{,-smoke}` + `tjrs-medir` | 3 | medições que já viraram decisão (TRF6 2º grau ativado, TJRS com bloqueio honesto registrado — commit `8536fd9d`), com ficha completa em `docs/provedores/{trf6,tjrs}/` |
| `eproc-medir-navegador.mjs` | 1 | **cópia** de `docker/rpa/src/navegador-honesto.js`, e a versionada é melhor: importa `erros.js` em vez de redeclarar `CODIGO`/`FalhaRpa`, e exporta `abrirChromeHonesto` |
| `sigef-smoke.mjs` (divergente) | 1 | a de `/app` era a **mais velha** (43 linhas, `puppeteer.connect`); a versionada tem 57, usa `cdp-cru.mjs` e traz a guarda de gasto que exige registro prévio no ledger |
| `tjto-atendente.test.mjs` (divergente) | 1 | a de `/app` era um **toco de 489 bytes** contra 8.293 da versionada |

Antes de apagar, três provas: (1) nenhum deles é referenciado por script, serviço, timer ou código
do repositório; (2) nenhum está em execução; (3) **os 25 têm cópia de md5 idêntico** em
`/estado/resgate-20261103/scripts-app/` — é para isso que a Onda A serviu. Eles também não estavam
na imagem (chegaram por `docker cp` em 05–09/10, depois da tag de 23/09), então não voltam sozinhos.

**Resultado medido:** `rpa:auditar-frota` caiu de **44 para 19 violações**. O que resta do invariante
4 são as 4 divergências de `/estado/.../releases/` — legítimas em deploy por release (§8.4.3) — e
`/tmp/es-pa.mjs`, perda consumada que nenhuma triagem recupera.

### 8.4 Os limites, escritos de propósito

1. **Perfil de tarefa em `/tmp`** só é acusado se o catálogo o conhece ou se passou de **2 h**
   (`AuditorFrota::IDADE_DESCARTAVEL_S`): abaixo disso ainda pode ser tarefa em voo.
2. **"Dois donos" por contêiner** olha volume/destino que contenha `perfil` no nome. `rpa_estado` e
   `app_storage` são compartilhados por desenho, e incluí-los acusaria a frota inteira.
   🔴 **E sidecar não conta**: contêiner que compartilha o namespace de PID ou de rede de outro não
   abre um segundo Chrome — dirige o primeiro por CDP (§F3). O inventário do host grava `pid_de` e
   `rede_de` resolvidos para NOME, e o auditor desconta esses do grupo. Sem isso o par do CCC era
   acusado, e a correção "óbvia" quebraria o CDP.
3. **Divergência em `/estado/.../releases/`** é legítima em deploy por release — o achado continua
   honesto (*o código que roda não é o versionado*), mas lê-se como "qual release está no ar".
4. **Divergência de `/estado/.../releases/`** vale ser lida como "qual release está no ar", não como
   defeito — ver o item 3 acima.

## 9. O que ficou automático, e o que ainda pede janela (03/11, 6ª parte)

### 9.1 Automático

| O quê | Como |
|---|---|
| Auditoria diária | `Schedule::command('rpa:auditar-frota --avisar')->dailyAt('04:40')` em `routes/console.php` |
| Aviso ao admin | `FrotaForaDoPadraoAdmin` (e-mail + Telegram), irmão do `JuntaSessaoCaiuAdmin` |
| Porta de venda | Onda B, pelo `rpa:juntas-vigiar` de 10 em 10 min |

🔴 **O aviso é da MUDANÇA, não do estado.** A frota carrega 18 violações estruturais que só saem com
janela; repetir as mesmas toda noite treina o leitor a apagar o e-mail, e é assim que a 19ª passa
batida. O gatilho é `AuditorFrota::novos()` contra a assinatura (`invariante|alvo`, sem o detalhe —
reescrever uma frase nossa não é fato novo na frota) guardada em cache. Achado que **sumiu** também
não avisa: melhora é assunto do relatório, não do plantão. 5 testes, provados quebrando.

Diário e de madrugada de propósito: o que esse auditor mede não muda de minuto a minuto. Cadência de
plantão aqui seria desperdício — quem cuida do que muda rápido é o vigia de sessões.

⚠️ **Duas peças ficaram escritas e NÃO instaladas**, porque instalar unidade do systemd e abrir porta
de entrada são atos de operador, bloqueados para o agente por desenho:

```bash
# 1) inventário da frota de hora em hora (o auditor depende dele para ver contêiner e código)
install -m 644 scripts/rpa/rpa-frota-inventario.{service,timer} /etc/systemd/system/
systemctl daemon-reload && systemctl enable --now rpa-frota-inventario.timer

# 2) sem o timer, antes de cada auditoria manual:
scripts/rpa/rpa-frota-inventario.sh
```

Sem o inventário o auditor não mente: diz SEM PROVA, item por item.

### 9.2 O cutover da Onda D, quando houver janela

Os 4 serviços estão declarados, mas `docker compose --profile rpa up -d` **cria contêineres novos ao
lado dos antigos** — o Chrome logado continua no antigo, e o novo sobe sem sessão. A troca é:

1. Foto do painel `/app/admin/sessoes` (sem a foto, "voltou" vira opinião).
2. `docker rm -f rpa-ccc-atendente-central rpa-humano-ccc rpa-humano-jucees rpa-login-humano-diagnostico`
   — os perfis ficam, estão nos volumes `external`.
3. `docker compose --profile rpa up -d rpa-humano-ccc rpa-ccc-atendente rpa-humano-jucees rpa-login-humano-diagnostico`
4. Login humano no VNC de cada um (CCC e JUCEES) e `atendente` do CCC de pé.
5. `rpa:auditar-frota` deve perder os 4 `container_no_compose` e os 4 `container_reinicia_sozinho`.

⚠️ Conferir no cutover os dois desvios conscientes do `inspect`, anotados no próprio compose: a fila
do atendente do CCC (bind nas entranhas do Docker → volume `app_storage` em `/dados`) e a rede
(`bridge` → `postgres-internal`).

### 9.3 🔴 O catálogo apontava o navegador ERRADO — e o painel não vê Chrome fora do `rpa-1`

Medido em 03/11 ao preparar o login humano, e é a divergência mais cara deste documento porque leva
o operador a logar no lugar errado enquanto a fonte segue fora da venda.

| Sessão | `chrome` dizia | Onde ela realmente mora |
|---|---|---|
| `pdpj` | `eproc_processos` | Chrome **`govbr-recuperacao`** do `rpa-1` (`:90`) — é o perfil que o `govbr-manter.mjs` passa em `--perfil` |
| `juntas` | `eproc_processos` | **dois** navegadores: JUCEMG no `govbr-recuperacao`; JUCEES/JUCESE no contêiner **`rpa-humano-jucees`** (`:94`) |
| `ccc` | `eproc_processos` | contêiner **`rpa-humano-ccc`** (`:94`), com o atendente sidecar ao lado |

Corrigido: `govbr_recuperacao` entrou em `chromes()` (e com isso o auditor caiu de 18 para **17** —
aquele Chrome deixou de ser "perfil sem rótulo"), `pdpj` passou a apontar para ele, e `juntas`/`ccc`
ficaram com `chrome` **nulo**, porque o campo aceita um Chrome só e mentir é pior que não dizer. Os
passos de recuperação agora nomeiam o navegador e o display de cada alvo.

⚠️ **Lacuna conhecida, e é a razão do `null`:** o bloco "Chromes" do painel vem do
`inventario-chromes.mjs`, que lê **só o `/proc` do `rpa-1`**. Chrome que vive em outro contêiner
(CCC, JUCEES, diagnóstico) não aparece lá, e o painel não tem como dizer se está vivo. Enquanto
isso, quem prova vida é o sinal do vigia, não o inventário. Resolver pede estender o inventário aos
demais contêineres — e aí os dois perfis `/estado/sessao/perfil` passam a colidir no `keyBy('perfil')`
do painel, que é o que o teste `nao existem dois Chromes catalogados com o mesmo perfil` prende.

## Log

- 2026-11-03 (7ª parte) — **Timer do inventário instalado; 5 VNCs de pé; catálogo apontava o
  navegador errado.** `rpa-frota-inventario.timer` ativo no host (roda de hora em hora, primeira
  execução em 3 s, exit 0). VNC aberto nos cinco navegadores que seguram sessão, sem abrir Chrome
  novo — `:90`, `:92` e `:93` no `rpa-1`, mais o `:94` de `rpa-humano-ccc` e de `rpa-humano-jucees`.
  🔴 E, ao montar o roteiro de login, o `CatalogoSessoes` mostrou-se errado em três sessões: `pdpj`,
  `juntas` e `ccc` apontavam para o Chrome do eproc, quando o keep-alive roda no `govbr-recuperacao`
  e CCC/JUCEES moram em contêineres próprios (§9.3). Quem seguisse o runbook logaria no navegador
  errado com a fonte seguindo fora da venda. Corrigido, com `govbr_recuperacao` catalogado — o
  auditor caiu para **17** — e um teste novo prendendo a colisão de perfil no painel.

- 2026-11-03 (6ª parte) — **Auditor agendado com aviso de mudança; Onda D escrita; Onda E
  cancelada.** O auditor roda 04:40 e avisa o admin **só quando aparece achado novo** — agendar sem
  avisar seria teatro, e avisar o estado inteiro toda noite treinaria o leitor a apagar o e-mail (5
  testes). Os 4 contêineres à mão ganharam serviço no compose, com os 3 volumes de perfil como
  `external: true` (sem isso o cutover entregaria Chrome sem sessão). 🔴 E a Onda E **caiu por
  medição**: `rpa-ccc-atendente-central` compartilha namespace de PID e de rede com o
  `rpa-humano-ccc` e dirige por CDP o Chrome que o humano abriu — é sidecar, não dois donos (§F3).
  Separá-los, como a análise original propunha, quebraria o CDP. O auditor passou a reconhecer
  sidecar (3 testes) e caiu de 19 para **18** violações. Ficaram para o operador, por serem atos
  bloqueados ao agente: instalar o timer do inventário e abrir o VNC.

- 2026-11-03 (5ª parte) — **Triagem dos rascunhos: 25 apagados, 0 commitados.** Nenhum guardava
  conhecimento que o repositório já não tivesse em forma melhor — o robô do SIGEF está versionado
  inteiro, os três tribunais têm ficha completa, e os dois "divergentes" de `/app` eram a versão
  VELHA e um toco de 489 bytes. Apagados só depois de três provas: ninguém os referencia, nenhum
  está rodando, e os 25 têm cópia de md5 idêntico no resgate da Onda A. O auditor caiu de **44 para
  19 violações** (§8.3.1). Sobra do invariante 4: as 4 divergências de `releases/`, legítimas, e o
  `/tmp/es-pa.mjs`, que já estava perdido.

- 2026-11-03 (4ª parte) — **Onda C entregue.** `rpa:auditar-frota` + inventário da frota pelo host
  + 16 testes, provados quebrando de propósito (idade do descartável, limiar de dois donos,
  divergência × ausência, e a guarda do inventário atrasado). 44 violações na primeira corrida
  real, todas conferidas à mão antes de acreditar nelas (§8.3). 🔴 O achado de método: **o auditor
  roda onde o repositório não está** — lendo `docker-compose.yml` e `docker/rpa/*.mjs` do disco do
  `app-1`, que não os monta, ele acusou 33 scripts e 10 contêineres falsamente. As duas referências
  passaram a viajar no `frota.json`, e a falta de qualquer uma virou SEM PROVA. Nenhum arquivo
  reservado tocado: o `docker-compose.yml` é lido pelo host, e o agendamento em `routes/console.php`
  fica para quem detém a reserva.

- 2026-11-03 (3ª parte) — **Onda A entregue, Onda G cancelada.** A cópia a quente dos 2 perfis
  perecíveis e dos 26 `.mjs` de `/app` está em `/estado/resgate-20261103/` (R$ 0,00, nada
  interrompido). A Onda G caiu por premissa falsa: `tjto-atendente.mjs` tem md5 idêntico em
  execução, imagem e git, e o `.sh` o recopia do repositório a cada religamento — o rebuild nunca o
  apagaria. O resíduo verdadeiro, agora nomeado em F4, é outro: 26 rascunhos fora do repo, **dois
  divergentes** da versão versionada, e `node /tmp/es-pa.mjs` rodando com o arquivo já apagado do
  disco — perda consumada. Também medido: o `app-1` **não** tem socket do Docker, então o auditor
  da Onda C não enxerga contêiner; o que ele tem é o inventário
  (`storage/app/private/rpa/inventario/chromes.json`, regravado de 2 em 2 min pelo religador do
  host), o `CatalogoSessoes` e o `docker-compose.yml`.

- 2026-11-03 (2ª parte) — **Onda B entregue.** `PortaDeVendaSessoes` fecha a porta de venda da
  fonte cuja sessão caiu, pelo `rpa:juntas-vigiar` que já rodava de 10 em 10 min. Nenhum arquivo
  reservado foi tocado: a `PortaDeVenda` é consumida, não alterada. Decisão registrada: derruba em
  `CAIU` e `SEM_CHROME` (a constante `JuntasSessaoVigia::QUEDA`, que o projeto já tinha) e **não**
  em `INDEFINIDO`. E `jaPassou` é sempre verdadeiro aqui, ao contrário do canário HTTP — exigir um
  `VIVO` prévio deixaria a porta inerte justamente nas fontes mortas de hoje. 7 testes, provados
  quebrando de propósito.

- 2026-11-03 — Análise criada a pedido do Felipe, ao preparar o rebuild do `rpa-1`. Mede a frota
  inteira (10 contêineres, 5 Chromes logados, 31 sinais) e nomeia cinco falhas estruturais. O
  achado que reordena a prioridade: **não é o rebuild que perde sessão — cinco já estão caídas
  agora, e a porta de venda continua aberta**, porque `PortaDeVenda` só ouve canário HTTP e
  `RpaJuntasVigiarCommand` nunca a chama. Nada foi executado.
