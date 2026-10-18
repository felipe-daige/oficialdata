---
status: concluido
atualizado: 2026-09-06
owner: OficialData
tags: [operacao, migracao, docker, deploy]
---

# Migração — Hetzner/Alemanha (arm64) → Hostinger/São Paulo (amd64)

**Iniciada em 2026-09-04.** Servidor novo comprado e já preparado. Este documento é o roteiro de
corte e o registro do que foi medido; o caso da decisão está em
`HANDOFF-2026-09-04-cnd-federal-e-migracao.md` §6.3.

---

## 1. Os dois servidores, medidos

| | ATUAL (origem) | NOVO (destino) |
|---|---|---|
| endereço | Hetzner `178.104.14.138` | `179.199.144.223` (`srv1956827`) |
| arquitetura | `aarch64` | **`x86_64`**, AMD EPYC 9354P |
| vCPU / RAM | 4 / 8 GB | 4 / **16 GB** |
| swap | 4 GB **a 90 %** | 4 GB **a 0 %** |
| disco | 75 GB a 82 % | **197 GB a 1 %** |
| SO | Debian 12 bookworm | Debian 13 trixie |
| localização | **Alemanha** | **Brasil — 3 ms até o IX.br** |

### 🔴 O ganho maior não é CPU nem RAM: é a distância

A VPS atual está na Alemanha. RTT dela até destinos brasileiros é de **~221 ms**. Cada requisição de
cliente e **cada round-trip de RPA** contra Receita, ONR e tribunais paga essa travessia — e um
navegador headless faz centenas de round-trips por consulta. O handoff justificou a troca por swap e
disco; a distância provavelmente pesa mais que os dois. Vale remedir a lentidão da CND Federal do
lado de cá antes de culpar a máquina.

---

## 2. Já feito no servidor novo

- Acesso **só por chave**: `/home/claude/.ssh/oficialdata-br` (ed25519, `oficialdata-br-kvm4`).
  `PasswordAuthentication no`, `PermitRootLogin prohibit-password` em
  `/etc/ssh/sshd_config.d/00-oficialdata-hardening.conf`. Original em `/root/50-cloud-init.conf.bak`.
  ⚠️ A senha de root circulou em texto claro — trocar no painel da Hostinger.
- Swap de 4 GB (`/swapfile`, em `/etc/fstab`) e `vm.swappiness=10` em `/etc/sysctl.d/99-oficialdata.conf`.
- Docker CE 29.8.0, compose v5.5.1, buildx v0.37.0.

---

## 3. 🔴 A armadilha: produção NÃO é o que está no GitHub

Branch de produção: `revisao/cobertura-vitrine`, HEAD `0da98e6c`. A árvore de trabalho tem
**28 arquivos modificados e 6 untracked** que estão SERVINDO em produção — `app/` é bind-mount, então
o container executa a árvore, não a imagem.

Untracked vivos hoje: `AvisoConsultaConcluidaService.php`, `ConsultaConcluidaNotification.php`,
`ComprovantePesquisaPreviaService.php`, `FonteSemVeredito.php`, a migration
`2026_09_04_100000_add_email_consulta_concluida_to_users.php` e o teste que a cobre.

**Portanto: a cópia é `rsync` da árvore real.** Um `git clone` no destino perderia esses 34 arquivos
em silêncio e o defeito só apareceria em produção. O GitHub
(`https://github.com/felipe-daige/oficialdata`) entra como backup do que der para commitar, nunca
como origem da migração.

⚠️ Sessões de agente paralelas escrevem nesses mesmos arquivos. Congelar as sessões antes do rsync
final, senão a cópia sai de um estado que nunca existiu. Ver `feedback-arvore-git-compartilhada`.

---

## 4. Inventário do que atravessa

**Stacks compose:** `/var/www/html` (app, workers×3, scheduler, rpa, telegram, mailpit, app-test),
`/root/traefik`, `/root/postgres`, `/root/evolution`, `/root/rabbitmq`.

**Imagens próprias — todas arm64, todas precisam de rebuild amd64:**
`felipedaige/oficialdata:0.0.10-arm64` · `oficialdata-rpa:1.3.0` · `oficialdata-telegram:1.0.0`
Push para `felipedaige/oficialdata:<tag>` (tag nova, sem o sufixo `-arm64`).

**Volumes com dado:**

| volume | tamanho | como migra |
|---|---|---|
| `postgres_postgres_data` | **10 GB** | `pg_dumpall`, não cópia de arquivo — versão e arch diferentes |
| `app_storage` | parte dos 397 MB de storage | rsync |
| `oficialdata_rpa_estado` | — | rsync |
| `oficialdata_telegram_estado` | — | rsync (sessão do bot) |
| `evolution_evolution_instances` | — | rsync (sessões de WhatsApp, quebram se perdidas) |
| `evolution_evolution_redis_data` | — | rsync |
| `rabbitmq_rabbitmq_data` | — | fila vazia no corte, não migrar estado |

**Units systemd:** `telemetria-coleta`, `telemetria-alerta`, `telemetria-resumo`.
`rpa-cnd-tunel` **morre na migração** — ver §6.

**Segredos:** `.env` do app, `.env` da Evolution, `acme.json` do Traefik, chaves SSH.
⚠️ `.env` é bind-mount de arquivo único — copiar por conteúdo, nunca `sed -i`. Ver
`project-env-bind-mount-inode`.

**Não migra:** `/tmp/idx*` (lixo de sessão), `/root/n8n` (desligado por decisão; volumes preservados
lá, não ressuscitar), `/root/fiscaldock-backup-20260408`.

---

## 4.1 Medições feitas durante a preparação

**Banda origem→destino: 8 MB/s.** 1,7 GB de código em ~4 min.

### 🔴 Os 10 GB do Postgres são 97 % dump da RFB — a janela é minúscula

| banco | tamanho | quando migra |
|---|---|---|
| `rfb` | **9.754 MB** | ANTES da janela — dump estático da Receita, não muda |
| `oficialdata` | **99 MB** | na janela — segundos |
| `evolution` | 9 MB | antes da janela |
| `oficialdata_test_*` (7 bancos, ~130 MB) | — | **não migram** — de sessões de agente, recriáveis |

O banco que serve cliente tem 99 MB. A indisponibilidade real é o tempo de dumpar 99 MB, não "um
dia". O peso todo viaja com produção no ar.

### DNS: Cloudflare, TTL 300 s, sem proxy

`oficialdata.com.br` → `178.104.14.138` (Hetzner), TTL 300. `www` é CNAME da raiz; `api` e `app` são
CNAME de `manager.oficialdata.com.br`. **Virar dois A records** (raiz e `manager`) para
`179.199.144.223`; propaga em ~5 min. Nameservers `santino/imani.ns.cloudflare.com`.

### Dockerfiles: nada trava em arm

Todo `FROM` é multi-arch (`php:8.3`, `node:22-bookworm-slim`, `node:20-alpine`). Build amd64 roda
nativo no destino, sem emulação.

⚠️ **Decisão:** o RPA do destino usa a receita do `Dockerfile.amd64` (**Google Chrome**), não o
`Dockerfile` (chromium do Debian). Quem tem medição a favor contra o hCaptcha da Receita é o Chrome:
8/10 contra 0/120 do chromium arm64.

### 🔴 O proxy residencial pago pode ficar sem função

`RPA_PROXY_RESIDENCIAL_*` (IPRoyal) existe porque origens brasileiras recusam IP estrangeiro — o
DJEN entre elas. Com o servidor em São Paulo o IP já é brasileiro. **Remedir fonte por fonte depois
do corte**: parte do que hoje paga proxy deve passar direto. Ver `project-proxy-residencial-iproyal`
e `project-djen-medido-nao-construido`.

### Achado solto

`TRUSTED_HOSTS=fiscaldock.com.br,www.fiscaldock.com.br` — só o nome morto, sem `oficialdata.com.br`.
Não bloqueia a migração; conferir depois.

---

## 5. Ordem do corte

1. Congelar sessões de agente que escrevem em `/var/www/html`.
2. `rsync` do código e dos volumes de arquivo (pode rodar com produção no ar — é o passo demorado).
3. Rebuild das 3 imagens em amd64 no próprio destino (EPYC nativo, sem emulação) e push.
4. Subir a stack no destino **sem DNS**, apontando para um dump de teste do Postgres.
5. Conferir: app responde, worker consome fila, RPA abre Chrome nativo, e-mail sai.
6. **Janela**: parar workers e scheduler na origem, `pg_dumpall` final, restaurar no destino,
   segundo `rsync` incremental (só o delta), subir tudo.
7. DNS para `179.199.144.223`. Traefik reemite ACME se o `acme.json` não vier junto.
8. Origem fica **de pé e parada** por alguns dias — é o plano de volta.

## 6. O que a migração ENCERRA

- `rpa-cnd-tunel.service`, o nó free tier `137.131.192.140` e a sonda de cota que roda nele.
- `RPA_CND_FEDERAL_BASE_URL` no `.env`.
- `docker/rpa/Dockerfile.amd64` — o próprio arquivo diz que se apaga neste dia. **Apagado em 2026-09-06**, absorvido pelo `Dockerfile`.

Com Chrome amd64 nativo e latência brasileira, a CND Federal precisa ser **remedida do zero**: a
cota por IP passa a valer para o IP novo, e a sonda tem que ser reinstalada aqui.

---

## 7. Ensaio no destino — feito e medido em 2026-09-04

Stack inteira de pé no servidor novo, **sem DNS**, com cópia do banco:
traefik, postgres, rabbitmq, evolution, app, mailpit, rpa, telegram, 3 workers.

| prova | resultado |
|---|---|
| HTTPS pelo Traefik (`Host:` real) | **200** |
| `/consulta` renderiza | 200, 37 KB, `<title>` correto |
| App lê o banco | `users=30`, 98 tabelas nos dois lados |
| `rfb` íntegro | **59.512.427 e 27.992.378 linhas, contagem exata, igual à origem** |
| Volumes | conteúdo **idêntico por md5** (a diferença de `du` era diretório ext4) |
| Imagens amd64 | app `0.0.11` (PHP 8.3.33 x86_64), rpa `1.4.0` (Chrome 152), telegram `1.0.0` |
| Testes do RPA | **63/63** |
| `felipedaige/oficialdata:0.0.11` | no Docker Hub |

### 🔴 Lição do ensaio: subir a stack completa quase agiu duas vezes no mundo real

O `scheduler` subiu junto e **executou 4 comandos de verdade** (`certidoes:verificar-pedidos`, que lê
a caixa IMAP; `consultas:reprocessar-pendencias`; `rpa:pesquisa-previa-entregar`;
`importacao:expirar-travadas`) enquanto a produção rodava os mesmos. Não houve dano — nenhuma linha
tocada, nenhum e-mail enviado, log sem uma linha nova — mas foi sorte, não desenho: a fila estava
vazia e não havia pendência.

**Regra para qualquer ensaio futuro:** subir SEM `scheduler`, `worker`, `telegram` e `evolution-api`.
Eles falam com caixa de e-mail, WhatsApp e APIs pagas que são ÚNICOS e compartilhados com a produção.
Só entram depois do DNS virar.

### 🔴 A CND Federal: `023` em 6 de 6 num IP virgem

Testado do destino, com Chrome 152 amd64 e IP de São Paulo, ~10 s por volta (contra 9–70 s pelo
túnel). Seis tentativas, seis `023`, incluindo duas com a versão anunciada revertida para `151` — a
mesma que o nó Oracle usava quando passou 4/4 ontem.

**Isso enfraquece a hipótese de ontem.** IP nunca usado não deveria bater em cota. Não é o binário,
não é a arquitetura, não é IP estrangeiro e não é a versão anunciada. Sobra horário do dia ou algo
na faixa/ASN de saída. A sonda precisa ser reinstalada AQUI, no IP definitivo, antes de qualquer
conclusão. Ver [[project-cnd-federal-robo-proprio]].

## 8. Mudanças de código feitas na cópia do destino (ainda NÃO commitadas)

Feitas no destino de propósito: a árvore da origem tem sessões paralelas escrevendo nela.

1. `docker/rpa/Dockerfile` — absorveu o `Dockerfile.amd64` (Google Chrome no lugar do chromium do
   Debian, políticas em `/etc/opt/chrome`, `ENV RPA_CHROMIUM`). O `.amd64` pode ser apagado.
2. `docker/rpa/testes/tjmg.test.js` — 3 chamadas tinham `/usr/bin/chromium` **cravado** enquanto as
   outras 3 do mesmo arquivo respeitavam `RPA_CHROMIUM`. Era o que derrubava 3 testes.
3. `docker/rpa/src/config.js` — a versão anunciada passa a ser **lida do binário**. O Dockerfile
   instala `..._current_amd64.deb`, então qualquer literal envelhece sozinho; o literal batia com o
   chromium 151 e passou a mentir no primeiro dia do Chrome 152.
4. `docker/rpa/src/config.js` — `||` no lugar de `??` para env que chega como string vazia. O
   compose repassa `${RPA_CHROMIUM_VERSAO:-}`, e `??` deixava o vazio vencer: o navegador chegou a
   anunciar versão `""`. Vale para `RPA_CHROMIUM` também.
5. `docker-compose.yml` — tags novas e `RPA_CHROMIUM_VERSAO` repassada ao container.
6. `.env` — `RPA_CND_FEDERAL_BASE_URL` vazio (o Chrome agora é local).

---

## 9. 🔴 A árvore compartilhada muda embaixo da migração

Aviso da sessão `html-d6` em 2026-09-05, depois do corte já preparado: ela removeu
`docker/rpa/src/cndt/` e as 4 rotas `/cndt/*` do `servidor.js` porque **a CNDT virou HTTP puro no
Laravel** (o TST trocou a stack e a fonte quebrou em produção).

O servidor novo tinha a cópia ANTERIOR a isso. **Se o DNS tivesse virado, a CNDT rodaria o código
velho que o TST já quebrou** — a migração teria reintroduzido um defeito consertado horas antes.

E não era só a CNDT. O delta acumulado desde a primeira cópia trazia trabalho de várias sessões:
Portal Transparência (`ComprovanteOficialCgu`, `PortalWafToken`, `PortalSancaoLocalizador`),
`CapSolver`, `RpaClient`, `PersistenciaCnpj`, patrimônio (`Bem`, `DetalhesBem`,
`OfertasPatrimonio`), `config/consultas.php`, `seletores.json` e um rebuild de CSS
(`public/build/assets/`).

**A regra que sai disto:** entre a preparação e o corte, a cópia envelhece continuamente. O
`rsync` incremental não é um passo do roteiro — é uma rotina até o DNS virar, e o último tem de ser
imediatamente antes do corte. Ver [[feedback-arvore-git-compartilhada]].

Aplicado em 2026-09-05: delta sincronizado (preservando as 6 correções por `--exclude`), imagem do
RPA reconstruída como `oficialdata-rpa:1.4.1` (cndt fora, `portal-transparencia.js` dentro, 50/50
testes), compose apontando para ela.

### Armadilha achada no caminho: `config:cache` envelhece calado

Depois do sync, `config/consultas.php` era de 05:29 e o `bootstrap/cache/config.php` do container,
de 02:23. **O app servia configuração defasada sem nenhum sinal** — HTTP 200, banco respondendo,
nada no log. `bootstrap/cache` não é bind-mount: é por container, então cada um (app, scheduler, os
3 workers) precisa do seu. Regenerado com `-u www-data`, senão o arquivo nasce de root no volume
compartilhado. Ver [[project-config-cache-opcache-workers]] e [[project-view-cache-root-500]].

⚠️ **No corte, depois do último rsync:** `config:cache` em TODOS os containers e `queue:restart`
nos workers — `app/` é bind-mount mas o opcache do worker não revalida.

---

## 10. 🔴 Quase perdemos dinheiro de cliente: a cópia envelhece em DADOS, não só em código

Segundo aviso da `html-d6`, 2026-09-05. A §9 tratou de código; esta é pior, porque dado perdido não
se recupera com `rsync` depois do corte.

Entre 06:06 e 06:36 UTC a sessão operou o banco de PRODUÇÃO e o storage. Medido no momento do
aviso, o destino estava **2h40 atrasado**:

| evidência | origem | destino (antes) |
|---|---|---|
| `credit_transactions` | 276 | **274** — faltava o estorno #537/#538 |
| saldo do user 571 | com R$ 2,00 devolvidos | **sem** o estorno |
| `consulta_pendencias` 16/17/18 | `estornada/entregue/estornada` | **`entregue/aguardando/entregue`** |
| `max(updated_at)` em `consulta_resultados` | 06:44 | **04:01** |
| comprovantes da CND Federal e da CNDT do user 571 | presentes | **AUSENTES** |
| `storage/app/rpa/cndt` | 90 arquivos | 89 |

**O corte de DNS teria desfeito um estorno de R$ 2,00 a um cliente e apagado duas certidões
entregues** — uma delas com comprovante insubstituível na prática (a URL da origem expira em ~7
dias e a reemissão custaria outra chamada paga).

Corrigido: novo dump do `oficialdata` e ressincronização dos 5 volumes. Conferido depois: 537/538
presentes, pendências corretas, `ct=276 cr=245` idêntico, e os dois PDFs com md5 igual dos dois lados.

### A verificação que generaliza o caso

Dois comprovantes citados por uma sessão são um exemplo, não o problema. O problema é toda linha do
banco que aponta para um arquivo que o dump não carrega. Extraídos TODOS os `comprovante_arquivo` do
`resultado_dados` e conferidos contra o storage do destino: **411 caminhos distintos, zero ausentes**.

⚠️ **Armadilha na própria verificação:** a chave é ANINHADA no JSON, não de topo. A primeira
consulta, com `resultado_dados->>'comprovante_arquivo'`, devolveu **0 linhas** — falso negativo que
teria passado por "está tudo certo". O que revelou a forma real foi contar por
`resultado_dados::text like '%comprovante_arquivo%'`: 171 linhas. Consulta que devolve zero em base
com dado merece desconfiança, não comemoração.

### Regra de corte, revisada

Enquanto a produção viver na origem, **banco e storage envelhecem a cada minuto** — e não só por
tráfego de cliente: sessões de agente escrevem no banco de produção ao consertar coisas. Logo:

1. O dump final e o `rsync` de volumes vão **imediatamente antes** de virar o DNS, não antes.
2. Entre o último dump e o corte, ninguém escreve — nem cliente, nem agente.
3. Depois do corte, conferir: contagem de `credit_transactions`, `max(updated_at)` de
   `consulta_resultados` e os 411 comprovantes.


## 11. Retomada em 2026-09-06 — consolidar antes do corte

- [x] Consolidar a árvore da origem: `19c6615e`; validação registrada abaixo.
- [x] Release isolada em `storage/app/arquivo-assets-20261015/preservados/releases/releases/20260906-19c6615`, baseada em `8306119` de `oficialdata/main`.
- [x] Construir e validar imagens amd64; tags publicadas no Docker Hub privado e digests conferidos.
- [x] Usuário publica o commit no GitHub: `79f6e56d` em `felipe-daige/oficialdata`, `main`.
- [x] Corrigir a credencial da Evolution no destino — era a senha do role `postgres`, não a URI.
- [x] Janela final executada em 2026-09-06: manutenção, dump, delta, restauração, DNS e ativação.

## 12. O corte, executado em 2026-09-06

**Produção roda em São Paulo desde 2026-09-06 ~10:05 UTC.** Indisponibilidade real: ~35 min entre
`artisan down` e o DNS propagado, com o banco fora do ar por menos de 2 min.

### Ordem do que foi feito

1. Delta de código para o destino: 463 arquivos alterados, 17 novos, 6 removidos (assets Vite
   velhos, `.agents/` e um `.env.bak` com segredo que sobrava no destino).
2. Senha do role `postgres` do destino alinhada à de produção — **era esta a causa do `P1000` da
   Evolution**, não a URI dela. Com as duas pontas iguais, `.env` do app e URI da Evolution
   atravessam sem edição. O `.env` foi reescrito truncando no lugar: **inode preservado**, como o
   bind-mount de arquivo exige.
3. Compose do destino trocado pelo da release (digests fixos das 3 imagens amd64).
4. Telegram do destino PARADO antes de tudo: estava ativo nos dois lados havia 28 h, e dois bots na
   mesma conta disputam a fila de updates.
5. Congelamento: `artisan down`, `stop` de scheduler/workers/rpa/telegram/evolution, timers de
   telemetria parados, `rpa-cnd-tunel` desabilitado (morre com a migração, §6).
6. Dump com a fila comprovadamente vazia (`jobs=0`, `failed_jobs=0`, `job_batches` abertos = 0,
   lotes em processamento = 0). `oficialdata` 5,5 MB comprimidos, **1 s**.
7. Delta final: **0 arquivos de código**, 3 de storage. O `rfb` de 9,7 GB não entrou na janela.
8. Restauração, `config:cache` em TODOS os containers (é por container — `bootstrap/cache` não é
   bind-mount), `route:cache`, `queue:restart`, `artisan up`, workers escalados para 3.
9. DNS no Cloudflare: 5 registros A para `179.199.144.223`.

### Conferência depois do corte

| prova | resultado |
|---|---|
| 8 métricas do banco (origem × destino) | **idênticas**: `ct=283`, `cr=251`, `updated_at 08:31:22`, 98 tabelas, 31 users, 221 lotes, R$ 1.534,32 |
| comprovantes referenciados pelo banco | **449 caminhos distintos, zero ausentes** |
| home pública, byte a byte | **236.071 bytes nos dois lados** |
| HTTPS por nome real | raiz `200`, `www` `301`, `/v1/token` sem auth `401` |
| certificados | `acme.json` já estava no destino, os mesmos 11 domínios — **sem reemissão** |
| migrations pendentes | nenhuma |
| Chrome do RPA | 152.0.7977.82, amd64, nativo |

### 🔴 O que o corte QUEBROU, e não estava previsto: a CNDT

O roteiro previa que o IP brasileiro **dispensaria** o proxy residencial (§4.1). Numa fonte deu o
contrário: o TST **bloqueia o IP do datacenter novo** — 5/5 timeouts em
`cndt-certidao.tst.jus.br` e `403` nos outros hosts do TST, contra `200` do IP alemão. Pelo proxy
residencial, `200` em 2,3 s. O disjuntor abriu sozinho e tirou a fonte do catálogo, que é o
comportamento correto — mas a fonte estava no chão.

Corrigido no mesmo dia: `RPA_CNDT_VIA_PROXY_RESIDENCIAL=true` e a montagem do proxy extraída para
`App\Support\ProxyResidencial`. Detalhe e medição em [`rpa/cndt-tst.md`](../provedores/tst/cndt-tst.md).

**A lição, que vale para as próximas fontes:** alcance é do par **origem × IP de saída**, nunca da
fonte sozinha. "Funciona sem proxy" é uma afirmação datada e amarrada ao endereço em que foi
medida — trocar de servidor invalida a medição inteira, nos dois sentidos.

### Contas e ferramental no servidor novo (2026-09-06)

Replicado da origem: usuários `claude` (1001) e `santiago` (1002) com os **mesmos UID/GID** — é o
que faz a posse dos arquivos já sincronizados resolver por nome sem um `chown -R`. As ACLs foram
copiadas **entrada por entrada** do dump da origem, não recriadas por regra: a regra genérica
(`setfacl -R -m u:claude:rwX,u:santiago:rwX`) daria acesso a MAIS coisa do que a origem concede — o
`.env`, por exemplo, libera o `claude` e **não** o `santiago`. Conferido nos dois lados.

Instalado: Claude Code **2.1.263** (instalador nativo, x86_64) para o root e para o `claude` — o
binário da origem é arm64 e não atravessa. Node **v24.18.0** + npm 11.16.0 por nvm, que faltava:
sem ele `npm run build` não roda e mudança de Blade/CSS não vira deploy. Provado de ponta a ponta:
`npm ci` + `npm run build` no servidor novo, assets servindo `200`. O manifesto mudou de hash
(Vite não é byte-reproduzível entre máquinas) e a única diferença de CSS foi uma regra órfã que o
código já não usa — o build novo está mais correto que o que veio da origem.

Migrado também o que morreria com a máquina velha: **145 memórias** do root, 175 do `claude` e 8 do
`santiago`, mais `settings.json` e plugins dos três. **Não** foram copiados `.credentials.json`,
`.claude.json`, sessões, histórico nem cache — cada um autentica de novo no servidor novo.

### 🔴 Duas coisas que o rsync do projeto NÃO pega — e quase foram entregues faltando

Achadas na auditoria de 2026-09-06, antes de desligar a máquina velha. As duas só apareceriam com
cliente na linha.

**1. `/var/www/segredos/ri-digital-ecnpj.pfx` — o certificado A1.** Mora **fora** de
`/var/www/html`, então nenhum rsync do projeto o carrega; o diretório existia no destino e estava
**vazio**. É o certificado que autentica no RI Digital — sem ele as três APIs de registro de
imóveis (as que vendem) param. Copiado com as permissões exatas: diretório `drwx--x--- root:www-data`,
arquivo `-r-------- www-data:www-data`.
⚠️ São **dois** certificados, em lugares diferentes: este, montado por bind em app/worker/scheduler,
e o do RPA (`/dados/app/private/certificados/sistema/*.pfx`), que viaja dentro do volume
`app_storage`. Conferir os dois — achar um não prova o outro.

**2. O backup diário do banco não existia no destino.** `/etc/cron.d/oficialdata-backup` +
`/usr/local/bin/oficialdata-backup.sh` são de HOST, não do projeto. A produção rodou algumas horas
**sem backup automático**.
🔴 E não bastava copiar: **o Debian 13 não traz o `cron` instalado**. O arquivo em `/etc/cron.d/`
existiria sem nada para lê-lo — falha silenciosa, do pior tipo, porque só se descobre quando o
backup é necessário. Instalado o pacote, `systemctl enable --now cron`, e o script rodado à mão para
provar (dump de 5,3 MB gerado). Os 16 dumps históricos também atravessaram.

**A regra que fica:** antes de desligar a máquina de origem, listar os bind-mounts de TODOS os
contêineres e conferir se a origem de cada um existe no destino — é o que revelou o
`/var/www/segredos`:

```bash
for c in $(docker ps --format '{{.Names}}'); do
  docker inspect "$c" --format '{{range .Mounts}}{{if eq .Type "bind"}}{{println .Source}}{{end}}{{end}}'
done | sed '/^$/d' | sort -u | while read -r p; do
  [ -e "$p" ] && echo "  ok      $p" || echo "  AUSENTE $p"
done
```

E procurar o que é de HOST e não de projeto: `crontab -l`, `/etc/cron.d/`, `/usr/local/bin/`,
units de systemd.

### Pendências abertas depois do corte

- `rpa:sessao-manter` falha (`TIMEOUT`) e pede `rpa:sessao-importar` — **já falhava na origem** em
  2026-09-05, 6 vezes; não é regressão da migração, mas continua de pé.
- `TRUSTED_HOSTS` segue com o nome morto (`fiscaldock.com.br`), sem `oficialdata.com.br` (§4.1).
- ~~Proxy residencial: remedir fonte a fonte~~ ✅ **feito em 2026-09-06.** O proxy do NAVEGADOR
  (nó Oracle) foi desligado — função extinta e estava quebrando o ONR desde 05/09. O residencial
  ficou: nove TRTs e a CNDT recusam o IP do datacenter novo, onze TRTs foram liberados. Tabela,
  medições e **o método para refazer tudo na próxima troca de servidor**:
  [`egresso-e-proxies.md`](egresso-e-proxies.md).
- CND Federal: a sonda de cota tem de ser reinstalada no IP definitivo antes de qualquer conclusão.
- Origem fica **de pé e parada** por alguns dias, como plano de volta (§5.8). Bancos de teste
  (`oficialdata_test_*`, 7, ~130 MB) não migraram, por decisão.
- Senha de root da Hostinger circulou em texto claro na preparação — trocar no painel (§2).
- ~~`santiago` não entra no servidor novo~~ ✅ resolvido em 2026-09-06 **por senha, decisão do
  Felipe** (a proposta era chave; ele preferiu manter o que já usava). Feito da forma mais estreita:
  o global segue `PasswordAuthentication no` e a exceção é um `Match User santiago` no **fim do
  `/etc/ssh/sshd_config`**.
  🔴 **O bloco Match NÃO pode ir em `sshd_config.d/`**: o `Include` fica no TOPO do arquivo
  principal, e como `Match` não se fecha, ele engoliria todas as diretivas globais seguintes —
  `PermitRootLogin` inclusive. Conferido depois de aplicar: `sshd -T -C user=santiago` dá
  `passwordauthentication yes`; `-C user=root` continua `no`. Login testado de verdade.
  ⚠️ A senha dele circulou em texto claro numa sessão de agente — vale trocar. E, com senha
  habilitada, a porta aceita força bruta: considerar `fail2ban` se isso incomodar.
- ~~Privilégios do `claude`~~ ✅ aplicados em 2026-09-06 e **provados**: `claude` tem `sudo -n` sem
  senha e fala com o Docker pelo grupo; `santiago` roda `docker ps` por sudo, leva recusa em
  `docker volume ls` (a regra `SANT_DOCKER_NO` funciona) e não tem root de sistema.
  ⚠️ Do Windows do Felipe a chave só alcança o servidor novo como usuário `claude` — o root de lá
  aceita apenas a `oficialdata-br-kvm4`, que mora na máquina VELHA, e a chave gerenciada da
  Hostinger. Quando a velha for desligada, o caminho de root passa a ser `ssh claude@…` + `sudo -i`,
  ou o console do painel.

## 11. Log de progresso

**Históricos distintos:** origem com `origin=felipe-daige/fiscaldock`, branch
`revisao/cobertura-vitrine`; destino com `felipe-daige/oficialdata`, `main`, inicial `8306119`.
A release leva os arquivos revisados sobre o histórico novo, sem publicar o histórico antigo que
continha credenciais e sem force-push ou substituição do `.git` da origem.

**Estado medido:** origem ARM64 com workers/scheduler ativos, disco a 88%; destino amd64 com app
ativo, workers/scheduler parados e Evolution em restart por `P1000` (autenticação no Postgres).
Telegram ativo nos dois lados: exige exclusividade no corte. Contagens pontuais do banco não
comprovam igualdade de toda a base.

**Build:** `.dockerignore` exclui arquivos privados, storage, certificados, backups, caches,
testes e ferramentas locais. `ClearanceResultadoPainelTest` lê a senha sem fallback literal e
respeita `DB_DATABASE`, permitindo validação em base exclusiva.

### Log de progresso

- 2026-09-06: retomada da consolidação; removido fallback de senha do teste e reduzido o contexto
  Docker. Corte ainda não executado; produção continua na origem.

- Validação da consolidação: sintaxe de 96 PHP e 24 JS válida; primeira rodada dos 42 arquivos de testes: 555 passaram, 1 ignorado e 4 falharam. O alerta de custos em `PrecoDinamicoNoCatalogoTest` é deliberadamente vermelho por decisão documentada. Os outros três testes foram alinhados à manchete do perfil, ao gate explicitamente fechado e à última verificação do processo; revalidação dos três arquivos mais o painel de clearance: **59 testes passaram, 289 asserções**.

- Release amd64: imagens `felipedaige/oficialdata:{app,rpa,telegram}-20260906-19c6615-amd64`; adaptações de Chrome e detecção de versão preservadas. Build e publicação concluídos, sem trocar containers vivos.

### Imagens publicadas em 2026-09-06

| Serviço | Tag em `felipedaige/oficialdata` | Digest verificado |
|---|---|---|
| app | `app-20260906-19c6615-amd64` | `sha256:3d4daea9b6aa8af7d0008f9ac019c2b9536a3ff56e8a5883e5003026b8324db1` |
| rpa | `rpa-20260906-19c6615-amd64` | `sha256:258de401c1c7145c2a3d04206891aaf5a791173f913ee0cd04eece4320b1e5f1` |
| telegram | `telegram-20260906-19c6615-amd64` | `sha256:8c0cddf7795e0bfb2839e02d5c86178bfda4e62cf0c80e7f092417c33098c64b` |

Compose da release fixa os digests. App validado em container sem rede/volumes: views Blade compiladas, 559 rotas, arquitetura x86_64 e ausência de `.env`, `.git`, testes, `.codex` e arquivos privados. RPA: 50/50 testes; Telegram: 6/6. Pint dos quatro testes ajustados: aprovado. O banco temporário de testes foi removido.

**Push do Git (root na VPS nova):** `git -C /var/www/html/storage/app/arquivo-assets-20261015/preservados/releases/releases/20260906-19c6615 push origin main`. A pasta viva `/var/www/html` ainda não foi substituída por esta release; DNS, banco e serviços de produção não foram alterados nesta etapa.

- Commit da release pronto para o push: `79f6e56d9a6b2be7f8f63cd0cc6ffecba2904a48`, filho direto de `8306119`; árvore da release limpa. Snapshot de código da origem: `19c6615e`.
