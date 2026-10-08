# Handoff — CND Federal (cota por IP) e migração para x86_64

**Sessão de 2026-09-04.** Começou em "a CND Federal está lenta demais, quero ≤ 20 s" e terminou em
duas descobertas que mudam o plano: o gargalo do relógio era config nossa, e o `023` da Receita é
**cota por IP** — não parede permanente e não (só) máquina fraca.

---

## 1. Estado de produção AGORA

| item | estado |
|---|---|
| CND Federal entrega | pela **fonte paga** (`CndFederalFonte`, InfoSimples), 3–5 s |
| `cnd_federal_direta` (robô) | **DESLIGADA** — fora de `advocacia.fontes_publicas_liberadas` |
| túnel `rpa-cnd-tunel.service` | aponta para o nó free tier `137.131.192.140` |
| `rpa.cnd_federal.timeout` | 45 s (`RPA_CND_FEDERAL_TIMEOUT` no `.env`) |
| fallback pago dentro do robô | **REMOVIDO** por decisão de produto (2026-09-04, manhã) |
| preço | Corporativo R$ 0,00 · Equipe R$ 0,80 · tabela R$ 1,00 |
| instância `cnd-pool-test` | de teste, Felipe ia terminar no console da Oracle |

Produção está estável e não depende de nada que esteja para ser desligado.

---

## 2. O que foi commitado

- **`7eed0da1`** — o robô prendia o cliente 9 minutos e não entregava.
  `rpa.cnd_federal.timeout` 540 → 20 (hoje 45). E a folga do `RpaClient` deixou de ser 30 s fixos:
  com orçamento curto, `max($timeout - 30, 30)` caía no piso e o robô recebia orçamento **maior**
  que o timeout do HTTP — a trava de relógio estava desligada. Virou `min(30, max(3, intdiv($t,4)))`,
  que mantém os mesmos 30 s no antigo 540. Coberto por teste.
- **`ede790f0`** — o `023` é cota por IP. Desliga a troca de instância e registra a medição.

## 3. O que ficou SUJO na árvore (não commitado)

- `docker/rpa/src/cnd-federal/emissao.js` — o `75000` cravado (custo estimado da pior volta) virou
  **custo medido** (`piorVoltaMs`). Sem isso, qualquer orçamento abaixo de ~80 s admitia UMA volta
  só: o robô parava achando que não cabia outra quando cabiam seis. ⚠️ O arquivo também tem
  alterações de **outra sessão** (`claude-8a`, tmux `cnd`) — por isso não foi commitado.
- `docs/provedores/receita-federal/cnd-federal.md` — mesma situação: minhas seções novas convivem com as dela.

---

## 4. 🔴 A descoberta central: `023` é COTA POR IP

Medido com a **receita de produção** (não com sonda própria), nó E4.Flex 2 OCPU / 16 GB, `sa-saopaulo-1`:

```
20:24–20:26   captcha passou 4 de 4
              3 PDFs pela 2ª via: 9,3 s · 10,9 s · 69,8 s
              a 4ª deu 020 = Receita recusando emitir para AQUELE CNPJ (não é captcha)
20:44–20:50   0 de 17, todas 023
```

O nó free tier tem a **mesma forma**: entregou das 04:00 às 05:46 e depois `023` o dia inteiro.

Duas máquinas, dois IPs, o mesmo padrão — uma janela que funciona seguida de horas fechada. No dia
foram ~49 voltas naquele IP; **produção faz ~1 consulta por dia**.

### Dois diagnósticos meus que caíram no caminho

1. *"A Receita fechou a porta de vez."* Não fechou — passa 4 de 4 numa janela.
2. *"É só a máquina estrangulada."* Não é só — o nó sadio também é recusado depois de dezenas de voltas.

**A causa do erro:** minha sonda replicava apenas o `validar-contribuinte`, não a receita inteira do
`emissao.js`. Ela deu 24/24 `023` na mesma máquina onde o código de produção passou 4/4. Instrumento
ruim mede o instrumento. Medir com o código de PRODUÇÃO foi o que separou máquina, origem e cota.

---

## 5. Sonda rodando — a única incógnita que resta

Instalada no nó de produção (`137.131.192.140`), cron `0 */2` (era `*/30`), script
`~/sonda-porta.sh`, log `~/porta.log`. Uma volta por leitura (`teto: 1`) porque cada volta extra
consome a cota que se quer medir.

🔴 **Por que o intervalo caiu para 2 h em 2026-09-04 21:35** (backup do cron antigo em
`~/crontab.bak.20260904`): `*/30` são **48 voltas por dia** — o mesmo volume (~49) que fechou a cota
naquele IP. O nó free tier tinha entregado das 04:00 às 05:46 *antes* da sonda existir. Se a cota
reseta por janela de ociosidade, a sonda a mantém fechada e mede `023` para sempre. `0 */2` são 12
voltas/dia e ainda dão resolução de 2 h na hora do reset.

Como ler:

| no log | significa |
|---|---|
| `SUCESSO` | **porta aberta** — é o carimbo de hora que interessa |
| `023` | chegou na origem e foi recusado → cota fechada |
| `SEM_RESPOSTA` / `NAVEGADOR` | nem chegou → máquina lenta, **descartar** |

Primeira leitura: `2026-09-04T21:13:46 … 023`.

**Perguntas que ela responde:** quantas voltas por dia o IP aguenta, e em quanto tempo a cota volta.
Sem isso, religar o robô entrega nas primeiras consultas do dia e nada nas seguintes — pior que
desligado, porque *parece* funcionar.

---

## 6. Próximos passos, em ordem

### 6.1 Reuso por NI (grátis, alta alavanca) — NÃO FEITO

`CONSULTAS_REUSO_VIGENTE_ATIVO=false` hoje. Foi desligado de propósito para medir o robô sozinho, e
essa medição acabou.

🔴 **Por que é a alavanca maior:** as 3 entregas do robô foram todas `via: segunda-via` — certidão
que já existia. CND vale 180 dias. Com reuso por NI (NI = CPF/CNPJ, o termo da Receita), o robô
precisa acertar **uma vez por CNPJ a cada 6 meses**, não uma vez por consulta. A ~32 consultas/mês
isso vira poucos CNPJs distintos, e a cota por IP deixa de apertar.

Config: `consultas.reuso_vigente`, chaves `['cnd_federal', 'cnd_federal_direta']`, margem 30 dias.

### 6.2 Medir a cota — sonda já rodando, só ler

### 6.3 Migração para x86_64 — RECOMENDADA, e não pela CND

Medido no servidor atual em 2026-09-04:

| recurso | estado | veredito |
|---|---|---|
| swap | **3.669 MB de 4.095 (90 %)** | 🔴 estourado |
| RAM | 2 GB disponíveis de 8 | 🔴 no talo |
| disco | 68 GB de 75 (**94 %**) | 🔴 4,4 GB livres |
| CPU | load 1,5 em 4 vCPU, steal 0 % | 🟢 sobrando |
| pressão de IO | 10 % (avg60) | 🟡 sintoma do swap |

Demanda real de memória ≈ 8,7 GB (5 em RAM + 3,7 empurrados pro swap) numa caixa de 8 GB. Postgres
com disco a 94 % é risco de corromper banco.

**Hostinger KVM 4** (4 vCPU / 16 GB / 200 GB) dobra os dois eixos que estouraram e não cobra CPU que
sobra. O `x86_64` é bônus: Chrome nativo mata o nó separado, o túnel SSH e o
`RPA_CND_FEDERAL_BASE_URL` — o próprio `Dockerfile.amd64` já diz que se apaga nesse dia.

⚠️ **Confirmar antes de comprar:** que é `x86_64`/AMD EPYC (a Hostinger vende ARM em algumas
regiões) e datacenter São Paulo.

⚠️ **Dimensionar:** as imagens são `arm64` (`oficialdata:0.0.10-arm64`) e **todas precisam ser
reconstruídas para amd64**. Mais 11 GB de volumes do Postgres, `.env`, certificados, DNS, units do
systemd, cron e chaves SSH. Um dia de trabalho com janela de indisponibilidade.

Paliativo, se precisar de tempo: dá para liberar ~11 GB (`/home/claude` 6,9 GB, `/home/santiago`
2,9 GB, Docker 1,7 GB recuperáveis). Compra meses de disco e **não resolve nada de RAM**.

---

## 7. Decisão de produto pendente

Enquanto o robô for probabilístico, produto confiável = **robô primeiro, fonte paga por baixo**. O
fallback foi removido hoje para ter independência do provedor. Como destino faz sentido; como estado
permanente, com uma origem que tem cota, ele troca *"às vezes pagamos R$ 0,30"* por *"às vezes não
entregamos"* — e o cliente não sabe por quê. Vale reabrir quando o robô voltar.

---

## 8. Leituras obrigatórias antes de mexer

- `docs/provedores/receita-federal/cnd-federal.md` — contrato da API, medições, o que está MORTO
- `config/advocacia.php` → bloco `cnd_federal_direta` (comentado, com o histórico dos dois desligamentos)
- `config/rpa.php` → `cnd_federal.timeout` (por que 45 e por que está casado com o nó)
- `app/Services/Consultas/CaminhoDiretoResolver.php` — é ele que troca paga ↔ robô
- Cabeçalho de `RfbCertidoesProvider` — a decisão "SEM FALLBACK" e por quê
