# Migração — Hetzner/Alemanha (arm64) → Hostinger/São Paulo (amd64)

**Iniciada em 2026-09-04.** Servidor novo comprado e já preparado. Este documento é o roteiro de
corte e o registro do que foi medido; o caso da decisão está em
`HANDOFF-2026-09-04-cnd-federal-e-migracao.md` §6.3.

---

## 1. Os dois servidores, medidos

| | ATUAL (origem) | NOVO (destino) |
|---|---|---|
| endereço | Hetzner `213.239.*` | `179.199.144.223` (`srv1956827`) |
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
- `docker/rpa/Dockerfile.amd64` — o próprio arquivo diz que se apaga neste dia.

Com Chrome amd64 nativo e latência brasileira, a CND Federal precisa ser **remedida do zero**: a
cota por IP passa a valer para o IP novo, e a sonda tem que ser reinstalada aqui.
