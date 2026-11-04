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

### 1.1 Dez contêineres de RPA

| Contêiner | No compose? | `restart` | Perfis de Chrome |
|---|---|---|---|
| `oficialdata-rpa-1` | ✅ `rpa` | `unless-stopped` | 3 em `/estado` · **2 em `/tmp`** |
| `oficialdata-rpa-onr-1` | ✅ `rpa-onr` | `unless-stopped` | descartável do puppeteer |
| `oficialdata-rpa-sigef-1` | ✅ `rpa-sigef` | `unless-stopped` | — |
| `oficialdata-rpa-ceat-1` | ✅ `rpa-ceat` | `unless-stopped` | — |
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

### F3. Dois contêineres apontando para o MESMO perfil

`rpa-ccc-atendente-central` e `rpa-humano-ccc` montam ambos `rpa-perfil-ccc` e rodam Chrome sobre
`/estado/sessao/perfil`. O Chrome protege o perfil com `SingletonLock` justamente porque dois
processos no mesmo diretório corrompem cookies e histórico. É uma corrida esperando acontecer, e
explicaria "sessão caiu sozinha" sem causa aparente.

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
| 2 | **Auditor de invariantes** (`rpa:auditar-frota`): perfil fora de volume, contêiner fora do compose, dois donos no mesmo perfil, arquivo em `/app` fora do repositório | a frota voltar a divergir em silêncio | médio |
| 3 | **Migração dos 2 perfis perecíveis + adoção dos 4 contêineres no compose** | perder sessão em qualquer recreate ou reboot | médio, e o de maior risco — exige janela |

O dente 1 é o que eu faria primeiro: é o menor, e é o único que protege **o cliente** em vez de
proteger a operação.

## 6. Plano em ondas

| Onda | O quê | Reversível? | Precisa de janela? |
|---|---|---|---|
| **A** | ✅ **FEITA 03/11** — 2 perfis (2,2 G + 588 M) e os 26 `.mjs` de `/app` copiados a quente para `/estado/resgate-20261103/`, `Cookies` conferidos. R$ 0,00, nada interrompido. A cópia boa, com o Chrome fechado, continua sendo a do dia do rebuild ([runbook §5.2](rebuild-rpa-1.md)) | sim | **não** |
| **B** | ✅ **FEITA 03/11** — `PortaDeVendaSessoes` liga os sinais de sessão à porta de venda, chamada pelo `rpa:juntas-vigiar` (10 em 10 min, que casa com a janela de confirmação de 10 min da `PortaDeVenda`). Derruba em `CAIU`/`SEM_CHROME`; `INDEFINIDO` **não** derruba, porque falta de prova não é prova de queda. 7 testes | sim | não |
| **C** | Auditor `rpa:auditar-frota` + testes dos invariantes | sim | não |
| **D** | Adotar os 4 contêineres no compose, com `restart: unless-stopped` | sim | sim, curta |
| **E** | Separar `rpa-ccc-atendente-central` de `rpa-humano-ccc` (um perfil por dono) | sim | sim |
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

## Log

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
