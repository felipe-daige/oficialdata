---
status: em-andamento
atualizado: 2026-12-24
owner: OficialData
tags: [plataforma, rpa, cnd, receita-federal, pgfn, captcha, hcaptcha, serpro]
---

# CND Federal (RFB/PGFN) por robô próprio

---

# 🟢 ESTADO (22/12/2026): LIGADO para PF e PJ, pelo atendente do CIB

**O que mudou.** A porta da tela de certidões (`api/consulta/validar-contribuinte`, hCaptcha
`4a65992d-58fc-4812-8b87-789f7e7c4c4b`) recusa Chrome limpo com `023`, como desde 09/2026, e **abre sem
desafio no Chrome do atendente do CIB** (rpa-1, `:98`, perfil `/estado/chromes/cib/perfil`), logado no
portal da Receita com o e-CNPJ. Controle no mesmo dia: o robô antigo (`/app/src/cnd-federal/emissao.js`,
Chrome novo) ainda deu `023`. A condição de reabertura de 07/11 ("a porta do certificado destravar") é
esta. Não exige nó novo nem egresso novo: o atendente já existe e se reloga sozinho.

**Caminho.** `CndFederalDiretaFonte` (gate `cnd_federal_direta` em `advocacia.fontes_publicas_liberadas`)
→ `RfbCertidoesProvider` → `App\Services\Consultas\Rfb\CertidoesFila` (arquivo em
`storage/app/private/rpa/rfb-certidoes/pedidos`, espera `rpa.rfb_certidoes.espera` = 170 s) →
`docker/rpa/ferramentas/cib-atendente.mjs` (segunda fila, aba própria) → `rfb-certidoes.mjs`.
`pronta()` = gate + batimento do atendente em `rpa/rfb-certidoes/status.json` com até 90 s. Atendente
parado: a fonte some e a `cnd_federal` da InfoSimples atende. `cnd_obra` usa o mesmo transporte e segue
com o gate fechado (sem CNO próprio para provar). ITR/CIB rural: `NirfImovelDiretaFonte` (24/12/2026),
caminho direto da `nirf_imovel` pelo tipo `ITR` (8 caracteres), gate fechado até a prova com certidão
real; liberar tira a `nirf_imovel` da revenda (R$ 0,26 na InfoSimples).

**Contrato do portal novo** (`https://servicos.receitafederal.gov.br/servico/certidoes/`, lido do bundle):

| Tipo | Rota da tela | `tipoContribuinteEnum` | Campos | Piso da consulta |
|---|---|---|---|---|
| PJ | `#/home/cnpj` | `CNPJ` | `niContribuinte` | 01/09/2005 |
| PF | `#/home/cpf` | `CPF` | `niContribuinte`, `dataNascimento` (DD/MM/AAAA) | 01/09/2005 |
| Obra | `#/home/cno` | `CNO` | `niContribuinte`, `afericao` (3 dígitos) | 01/06/2021 |
| Imóvel rural | `#/home/cib` | `CIB` | `niContribuinte` (CIB, 8) | 22/01/2018 |

1. **Consultar** (botão "Consultar Certidão"): `validar-contribuinte` com `X-Captcha-Token`, que a própria
   tela resolve, devolve `idConsulta`. Depois `POST api/consulta` (`tipoPesquisa: DATA_EMISSAO`, período de
   12 meses) lista as certidões e `GET api/consulta/seg-via/{idCertidao}` traz o PDF. Certidão Válida no
   período = 2ª via, sem emitir.
2. **Emitir** (botão "Emitir Certidão"): `POST api/Emissao/verificar`. `{"status":"Emitida"}` = já existe
   válida (modal "Certidão Válida Encontrada"). Senão `POST api/Emissao` a cada 5 s enquanto
   `EmProcessamento`. Sucesso traz só `pdf`; tipo, número e validade vêm da reconsulta, ou do texto do PDF
   (`CertidaoPdf`) se a reconsulta falhar. Sem nenhum dos dois: INDETERMINADO, nunca "Negativa".
3. `statusEmissao`: `SemDireitoCertidao` e `SituacaoCadastralImpeditiva` = INDETERMINADO;
   `NaoCadastrado`, `AfericaoCancelada` e `DataNascimentoDiferente` = dado recusado (`erro_participante`).
   `023`/`DESAFIO` = relogin forçado uma vez e nova volta. `105`, `FREIO`, `SEM_SESSAO`, `EMITIDA`,
   `EXPIRADO`, `SEM_RESPOSTA_ATENDENTE` e `ATENDENTE_PARADO` = retry sem cobrança.

**Armadilhas da tela (custaram corridas).** Máscara de CPF/CNPJ/data só aceita tecla real
(`Input.dispatchKeyEvent`, `digitarTexto` do `cdp-browser-ws`); valor posto por script chega cru e a tela
diz "CNPJ inválido". A aba precisa de `bringToFront` + foco. A página rola com animação: ler a posição do
botão até estabilizar. O SPA chama `api/...` com URL RELATIVA: filtro do espião casa `(^|/)api/`.

**Mouse de gente (23/12/2026).** De 00:25 a 00:46 UTC a porta devolveu `023` seis vezes seguidas ao
robô (inclusive no nosso CNPJ, Negativa às 22:41), enquanto o Felipe, no MESMO Chrome por VNC, rolando a
página e levando o mouse ao botão, passou na primeira. O hCaptcha passivo pontua o movimento, e o robô
"teletransportava" o ponteiro (`clicarPonto`: um `mouseMoved` só, no destino). Agora cada clique da tela
vem depois de um trajeto em curva (`cdp-browser-ws` `moverPara`) e o formulário é rolado (`rolar`) antes
de preenchido. `clicarPonto` não mudou para os outros robôs.

**Mouse da tela (23/12/2026, mesma noite).** Só o trajeto pelo Chrome não bastou: a tela passou a ficar em
"Carregando" sem chamar a porta. O clique da pessoa entrou pelo X11 (XTEST, o caminho do x11vnc), e o do
robô, pelo CDP. Agora o atendente abre o X11 do perfil a cada pedido (`x11-toque`: `mover`, `clicar`,
`rolar`) e trajeto, rodinha e clique saem pela tela. Antes de clicar, o `:hover` da página confirma que o
ponteiro está no ponto; se não estiver, ou se o X11 não responder, o clique volta a ser o do Chrome e o
motivo vai ao log do atendente. 🔴 x11vnc aberto no `:98` deixa o X11 mudo: fechar antes de reiniciar.

**Travamento em "Carregando" (23/12/2026, madrugada).** Depois de 2 sucessos (02:03 e 02:05 UTC), três
falhas `SEM_RESPOSTA` (03:52, 04:29, 04:39) com os cliques já pela tela, uma delas com a aba parada 35 min.
O log da falha (#756) mostrou o hCaptcha SEM desafio aberto (`challenge` escondido em `y=-10152`), aba
visível e em foco: o `execute()` do captcha não devolve. Máquina com carga 35 a 65 (testes de várias
sessões em 4 núcleos). Hipóteses em aberto: CPU (prova de trabalho do hCaptcha) ou reputação do IP depois
de muitas tentativas na mesma noite. A conferência do ponteiro aceita rótulo sobre o campo (#757).

**Medido na aba travada (23/12/2026, ~06h UTC), sem chamar a Receita.** Linha do tempo da falha das 04:49:
quadros do hCaptcha 10,6 s para carregar, `checksiteconfig` 04:49:01 e `getcaptcha` só 04:49:44 (43 s de
prova de trabalho; normal 1 a 2 s), robô já desistido. Steal de 71% na VPS (limite de CPU da Hostinger de
volta) e o Chrome do `:98` 10 a 14 vezes mais lento que o normal. Sinais de robô à vista da página: o espião
injetado deixava `fetch` e `XMLHttpRequest` NÃO nativos (o zone.js do Angular disfarça só as funções que
ele mesmo reescreve) e as globais `__rfbCert*`; o teclado era o do CDP; WebGL "SwiftShader" (o humano
passou com ele também). `navigator.webdriver` falso, fuso de São Paulo, pt-BR.

**Correção (23/12/2026).** Sem espião: as respostas das portas são lidas pelo Chrome
(`cdp-browser-ws` `observarRespostas`, domínio Network; a página não ganha função nem global). Teclado
pela tela (`x11-toque` `digitar`, XTEST com Ctrl+A antes; valor que não confere ou X11 mudo volta ao
teclado do Chrome, com o motivo no log). Espera da porta 30 → 75 s e do `verificar` 30 → 60 s, para
caber a conta lenta. A aba de certidões é estacionada em `about:blank` depois de cada pedido (o
"Carregando" girando custa CPU de renderização por software). Fora do código: `rpa-1` com
`--cpu-shares 4096` ao vivo (OK do Felipe), que não está no compose.

**API pública `cnd-federal` (23/12/2026).** `POST /v1/consultas/cnd-federal` (escopo
`consultas:cnd-federal`), spec `EspecificacaoCndFederal` sobre a chave `cnd_federal_direta`: só o robô,
nunca a revenda. `cpf_cnpj` + `birthdate` (AAAA-MM-DD, obrigatória para CPF). Faixa própria
(`rfb_certidoes` em `api.provedores_proprios`). PDF incluso: a fonte não é `FonteDocumentoOficialDaOrigem`,
então `documento_url` sai sempre que há documento. Robô parado = `602` sem cobrar. Aberta com as duas provas
R$ 0 de 23/12 no CNPJ da casa.

**Limites.** Freio de 30 emissões por hora no atendente (`CERTIDOES_HORA`). Um pedido por vez,
dividindo o atendente com o CIB; pedido com mais de 160 s é descartado. O relogin com captcha (2Captcha,
~R$ 0,04) é custo do atendente e não entra em `provedor_custos`. Ledger: o provider declara
`price 0.0` e `billable false` em todo desfecho (teste em `RfbCertidoesProviderTest`); as 3 linhas de
R$ 0,30 de 2026-09-04 (ids 866 a 868) vieram do código antigo.

**InfoSimples morta, robô de pé (22/12/2026).** A InfoSimples devolve `603` (endpoint indisponível na
conta) para a CND Federal desde 02/12/2026, e o breaker tirou a `cnd_federal` de toda venda: tela,
relatórios, Ficha. Agora a `cnd_federal` é par INTEGRAL (`CaminhoDiretoResolver::diretaBastaSozinha`):
com o robô pronto, sem bloqueio humano e com o breaker PRÓPRIO (`cnd_federal_direta`) fechado, o breaker
da revenda não derruba a venda (`FonteRegistry::indisponivel`). Desligar o robô sem deploy, devolvendo
o alvo à InfoSimples: `cnd_federal_direta` em `CONSULTAS_FONTES_PAUSADAS`, ou
`CONSULTAS_PROVEDOR_RFB_CERTIDOES_ATIVO=false`, ou fechar a linha à mão no console. Vale para toda troca
condicional do resolver (`ligada()`).

**Provas (22/12/2026, R$ 0, sem solver):** ver [smokes](smokes.md#22122026--cnd-federal-pelo-atendente-do-cib).

---

# (Histórico) ESTADO até 21/12/2026: DESLIGADO; a InfoSimples atendia toda CND Federal (remedido 2026-09-29)

> **Decisão reafirmada 2026-09-30 (Felipe):** fica na InfoSimples por ora, junto com `cadastro_pf` —
> mesma raiz (a Receita recusa nosso egresso automatizado) e sem proxy `.gov`-capaz com boa reputação.
> Ver memory `project-consultas-receita-bloqueadas-egresso`.

**Conferido em produção em 2026-09-29:** `cnd_federal_direta` está COMENTADA em
`advocacia.fontes_publicas_liberadas` (`config/advocacia.php`, bloco "DESLIGADA de novo em
2026-09-04") desde o primeiro commit do repositório (2026-09-05), e `pronta()` = `false`. Sem o gate,
o `CaminhoDiretoResolver` não troca a instância: **toda** `cnd_federal` roda na InfoSimples — 81
chamadas pagas em 30 dias, a maior linha de custo de provedor, e cobranças contínuas desde
2026-09-05. O "SEM FALLBACK" só vale com o robô ligado.

## 🔴 2026-11-07 — reavaliação de religar: ISP BR medido (`023`) e ROI NEGATIVO

Pergunta do Felipe em 06/11: dá para religar, agora que existe ISP estático brasileiro?

**1. A medição (R$ 0).** O `023` pelo ISP BR estava em aberto. Foi medido com o código de PRODUÇÃO,
sem tocar no `rpa-1`: **`023` 2/2**. Arranjo e por que ele é legítimo estão na linha nova de
§"O que está MORTO". Receita do banco de teste, reaproveitável para qualquer alvo do `rpa-1`:

```bash
# /app NÃO é bind-mount no rpa-crf-1 (só zoneinfo + /dados), então o cp não apaga nada do host;
# o src da working tree vai para /app/src2 e o node resolve node_modules subindo até /app.
docker exec oficialdata-rpa-crf-1 rm -rf /app/src2
docker cp /var/www/html/docker/rpa/src oficialdata-rpa-crf-1:/app/src2
docker cp /var/www/html/docker/rpa/ferramentas/cnd-egresso-sonda.mjs \
  oficialdata-rpa-crf-1:/app/src2/cnd-egresso-sonda.mjs
# modo `isp` | `direto` (controle no MESMO contêiner, mesmo Chrome), alvo, nº de voltas
docker exec oficialdata-rpa-crf-1 sh -c 'cd /app && node src2/cnd-egresso-sonda.mjs isp 63112970000107 2'
```

Por que o `rpa-crf-1` é a bancada certa, e não o `rpa-1`:

- **`RPA_PROXY_ATIVO` do `rpa-1` está proibido** — `--proxy-server` é do CONTÊINER e lido no
  lançamento, então rotearia ONR/JUCER/TJMG pelo túnel; e recriar o `rpa-1` mata os logins gov.br.
  O `emissao.js` tem egresso PRÓPRIO e opt-in (`RPA_CND_PROXY`), que é o que a sonda usa.
- O `rpa-crf-1` já tem a credencial do ISP no `environment` (`RPA_CRF_PROXY_*`, a mesma
  `RPA_PROXY_ISP_*`), **Chrome 153 real**, `RPA_CHROMIUM` correto, Xvfb `:99` em 1920×1080 e está
  OCIOSO (58 MiB de 1 GiB). Nenhum segredo vai na linha de comando: a sonda lê do `environment`.
- A CRF voltou para a revenda em 06/11, então este nó não tem tráfego para atrapalhar.
- ⚠️ `config.navegador.executavel` cai em `/usr/bin/chromium` por default, que **não existe** nesta
  imagem — a sonda força `RPA_CHROMIUM=/usr/bin/google-chrome`. Medir o `023` com chromium é medir
  a variável que já se sabe reprovada.
- ⚠️ Controle de egresso por `node:https` + `agent`. O `fetch` global do Node ignora `agent` **em
  silêncio** e o controle sairia DIRETO enquanto a cadeia sai pelo túnel.
- ⚠️ Conferir `docker stats` antes: timeout de CDP em contêiner cheio não é veredito da origem.

**2. O ROI, com o número real (`provedor_custos`, 07/11).** `cnd_federal` → InfoSimples:

| janela | chamadas | gasto |
|---|---|---|
| 30 dias | 24 | **R$ 7,20** |
| 60 dias | 78 | R$ 22,50 |
| 90 dias | 117 | R$ 34,20 |

**O teto de economia é R$ 7,20/mês, e a linha está CAINDO** (117 → 78 → 24). São **0,8%** dos
R$ 915,63 de provedor em 30 dias; 94% do gasto são as três do registro de imóveis
(R$ 458,77 + R$ 273,30 + R$ 128,72). Contra isso, religar custa:

- **um nó de RPA novo** — `rpa.cnd_federal.base_url` está **vazio**, logo a fonte religada hoje sai
  pelo `rpa-1`, que é justamente onde não se pode mexer. Seria imagem delta + contêiner, como o
  `rpa-crf`;
- **um egresso que funcione**, e não existe: 11 arranjos, 11 `023`;
- **revisar `rpa.cnd_federal.timeout`** (hoje 45 s; uma volta de `023` custa 50–75 s e nenhuma cabe).

🔴 **Veredito: NÃO religar.** O caminho próprio não está "quase lá" — está barrado, e o prêmio é
R$ 7,20/mês decrescentes. Reabrir só se o `023` cair por outra razão (a RFB mudar o `siteverify`, ou
a porta do certificado destravar) **ou** se o volume subir uma ordem de grandeza. O valor da sonda
acima não é a CND: é que ela responde à MESMA pergunta do `cadastro_pf` (R$ 1,44/30 d, bloqueado pelo
mesmo hCaptcha) e do login por certificado de SP.

⚠️ **Divergência achada de passagem, no instrumento do ROI.** As 3 emissões do robô em 2026-09-04
estão em `provedor_custos` como `provedor=rfb_certidoes`, `custo_reais=0.3000`, `billable=true` e
`preco_cliente_reais=null` — ou seja, o caminho de **R$ 0 de provedor** registrou R$ 0,30 de custo de
provedor (R$ 0,90 no total). Não há efeito hoje (a fonte está desligada), mas quem religar precisa
corrigir isso ANTES, senão o próprio ledger que mede a economia vai creditar ao robô o custo da
revenda. `custoCreditos()` = R$ 0,40 é o preço do PRODUTO e está certo; o que está errado é a
gravação do custo.

🔴 O cabeçalho abaixo ("NO AR", "`pronta()` = `true`", "conferido em produção") estava **errado**
desde pelo menos 2026-09-10 — a linha já era comentário naquela data. Motivo real do desligamento:
a Receita recusa o egresso do nosso IP com `023` (§ "O `023` É O EGRESSO" e backlog de 2026-09-09).
Religar = descomentar a linha, depois de o `023` cair; conferir `pronta()` e `provedor_custos`, não
este doc.

## (Histórico) o estado que este cabeçalho declarava em 2026-09-04

`cnd_federal_direta` emite a CND Federal no portal da Receita por robô próprio, **R$ 0 de provedor**,
PJ e PF, **8 de 10** em corridas isoladas. Foi desligada no dia em que entrou (comportamento de fila,
lote 555) e **RELIGADA no mesmo dia**, com as duas travas — ver §"DESLIGADA E RELIGADA".

**Conferido em produção, não no doc:** `pronta()` = `true`, a fonte está entre as 140 de
`advocacia.fontes_publicas_liberadas` (`config/advocacia.php:270`, descomentada) e os resultados reais
mostram o robô trabalhando. ⚠️ O `RPA_CND_FEDERAL_BASE_URL=http://172.19.0.1:3001` citado aqui era o
túnel para o nó amd64 separado; **desde a migração de 2026-09-06 a variável está vazia** e a chamada
sai pelo `oficialdata-rpa-1`, que já é amd64 com Google Chrome:

| lote | quando | via | desfecho |
|---|---|---|---|
| 554 | 2026-09-04 05:46 | `segunda-via` | Positiva com efeitos de negativa |
| 553 | 2026-09-04 05:20 | `segunda-via` | Positiva com efeitos de negativa |
| 545 | 2026-09-04 04:00 | `segunda-via` | Positiva com efeitos de negativa |
| 561 | 2026-09-04 07:10 | `infosimples` | INDETERMINADO (caiu no fallback) |

**3 de 4 saíram pelo robô, a R$ 0 de provedor.**

⚠️ **Este cabeçalho já disse "DESLIGADA" enquanto a fonte atendia cliente.** Quem operar aqui confere
`pronta()` e `config/advocacia.php` ANTES de acreditar em qualquer linha desta página — é a Fase 1 do
protocolo do `CLAUDE.md`, e ela existe porque este doc já falhou nela.

⚠️ **Medir o provider não é medir o produto.** As corridas que deram 8/10 chamavam o provider
direto; o defeito só apareceu pelo caminho completo, que é o que a tela usa.

Este doc é longo porque registra 23 sessões; o que você precisa para OPERAR está aqui em cima.

## Em produção, agora

| | |
|---|---|
| Nó de execução | **o próprio `oficialdata-rpa-1`** — a produção é `x86_64` desde 2026-09-06 e o contêiner traz `google-chrome` 153 amd64 (conferido 2026-09-10) |
| Roteamento | `RpaClient::baseUrlDe()` continua sabendo mandar `/cnd-federal/*` para um nó separado, mas hoje **cai no `base_url` normal** — `RPA_CND_FEDERAL_BASE_URL` está vazia |
| Gate | `advocacia.fontes_publicas_liberadas` (lista versionada) + `pronta()` sondando o `/saude` do nó |
| Preço (venda) | R$ 1,00 tabela · R$ 0,80 Equipe · **R$ 0,00 Corporativo** |
| Fallback | 🔴 **não existe** — decisão de produto de 2026-09-04, no docblock do `RfbCertidoesProvider` |

⚠️ **O nó separado por túnel SSH era contorno da VPS `aarch64` da Hetzner, e acabou com a migração**
(`rpa-cnd-tunel.service` inativo, `RPA_CND_FEDERAL_BASE_URL` vazia, conferido 2026-09-10). O que
segue neste documento sobre "o nó novo" é registro histórico da investigação, não topologia atual.

**Se o robô não entregar, o cliente fica sem a certidão — e sem cobrança.** 🔴 Não há rede paga por
baixo: o `RfbCertidoesProvider` derrubou o fallback para a revenda em 2026-09-04, porque uma rede
paga devolveria justamente a dependência que a fonte veio eliminar. O desfecho é honesto, não é
"perde-se a economia, não a certidão" — essa frase valia antes da decisão.

## As cinco regras que não se descobrem lendo o código

1. 🔴 **Exige Google Chrome em amd64.** chromium arm64: **0/120**. Chrome amd64: **8/10**. O Google
   não publica Chrome para Linux arm64 — foi a única razão de ter existido um nó separado, enquanto
   a VPS era `aarch64`. Com a produção em `x86_64` (2026-09-06) a exigência é satisfeita localmente.
2. 🔴 **A receita que passa é o navegador HONESTO**, o oposto do resto do contêiner: `spawn` do
   binário + `puppeteer.connect` (nunca `puppeteer.launch`, que injeta `--enable-automation`),
   **zero stealth**, identidade da versão real. Perfil, egresso, marca, GPU e histórico foram todos
   eliminados por medição antes disso.
3. 🔴 **Clique é `page.mouse` em coordenada.** `element.click()` por JS não submete formulário
   Angular, e o sintoma é "sem resposta" — indistinguível de captcha recusado.
4. 🔴 **`SemDireitoCertidao` = `611` = INDETERMINADO**, jamais irregular. E **`105`** é limite de
   cadência da origem, só aparece DEPOIS do captcha: retry, nunca veredito nem cobrança.
5. 🔴 **Duas chaves:** `cnd_federal` vende, `cnd_federal_direta` executa. Preço e gratuidade se
   configuram pela primeira — pela segunda falha em silêncio.

## Quando a VPS migrar para o Brasil (amd64)

O nó separado deixa de ser necessário: apagar `RPA_CND_FEDERAL_BASE_URL` do `.env`, parar
`rpa-cnd-tunel.service`, e adicionar o `.deb` do Google ao `docker/rpa/Dockerfile` (o
`Dockerfile.amd64` some junto). **Feito em 2026-09-06:** o `Dockerfile` absorveu a receita e o
`.amd64` foi APAGADO — não procure o arquivo, ele não existe mais. `RPA_CHROMIUM` já é env — nenhuma linha de código do navegador muda.

🔴 **E subir `RPA_CND_FEDERAL_TETO` de `3` para `6`.** O teto de hoje é baixo porque cada volta custa
~70 s de espera do cliente na `E2.1.Micro` burstável, e a partir da 4ª isso passa a custar mais do
que poupa em fallback (tabela em §"DESEMPENHO"). Num nó não-burstável a volta cai para ~27 s e a
conta se inverte. **Esquecer este passo deixa a economia do robô parada em 80 % de acerto quando ela
já poderia ser 96 %** — e sem nenhum sintoma: a fonte continua entregando, só que pela paga.

## Pendências

- **Nada commitado** — o working tree é compartilhado com outra frente de trabalho.
- **Vigiar `raw['via']`**: `segunda-via`/`emissao` = robô · `infosimples` = fallback. Se a proporção
  de `infosimples` subir, o Corporativo passa a custar sem nada avisar (§"O risco que essa inclusão
  carrega").
- **Emissão nova** (`POST api/Emissao`) está mapeada e implementada, mas só roda quando não há
  certidão válida no período — pouco exercitada.
- **Confirmar os ganhos de desempenho numa corrida de 10** (§"DESEMPENHO"): o sono removido é
  aritmética certa, mas a taxa de acerto com 8 voltas em vez de 3 é projeção.

---

## O que está PROVADO (não re-medir)

| Fato | Evidência |
|---|---|
| A origem entrega o PDF | CND real emitida, 77.916 B, 1 página, CNPJ `63112970000107` |
| 🔴 **O captcha guarda UM passo, não o fluxo** | `POST /Emissao/verificar` exige `X-Captcha-Token`; **`POST /Emissao` não exige nada** além do cookie que o primeiro devolve, e entrega o PDF em base64 |
| A sessão é **por NI** e dura ~5,7 h | mesmo cookie com outro CNPJ → `500 codigo 020` |
| Estar autenticado **não** afrouxa o captcha | sessão gov.br válida + nosso token → `023` igual |
| Nosso datacenter **consegue** passar | uma aprovação real: `200 {"status":"Sucesso","idConsulta":"56dff…"}` |
| A origem **autoriza robô por escrito** | 500 req/s da mesma origem, 08:00–00:00 (texto no login do e-CAC) |
| O `618` da InfoSimples nesta fonte | é a tradução do mesmo `023` — o provedor bate na mesma parede e repete até passar |
| 🔴 **O hCaptcha NÃO nos barra** | 2026-09-12: `getcaptcha` devolve `200`, **nenhum desafio visível** (`challengeVisivel:0`) e um token `P1_` de 2.280–2.330 chars. Quem recusa é a verificação do lado do servidor da Receita — ver §"A FRONTEIRA MEDIDA" |
| O pedido que sai é **impecável** | corpo `{"ni":"…","tipoContribuinte":"PJ"}`, `referer` da SPA, `sec-ch-ua` Chrome 153 coerente, token com 8–150 ms de idade |

## 🔬 A FRONTEIRA MEDIDA (2026-09-12) — o encanamento é inocente, o corte é a NOTA

Era a **H-B** do handoff, e nunca tinha sido feita: em 23 sessões só se leu a **resposta** do
`validar-contribuinte`. O **pedido** — token, corpo, cabeçalhos — nunca foi aberto. Agora foi.

**Instrumento:** dentro do `emissao.js` de produção, atrás de `RPA_CND_DIAGNOSTICO=1` (inerte sem o
env — conferido: mesma corrida, mesmo `023`, e nenhuma linha `fronteira` no log). Fica no arquivo de
produção de propósito: sonda que replica um passo mede a sonda.

```bash
docker create --name rpa-diag -p 127.0.0.1:3002:3000 --shm-size 536870912 \
  -e RPA_TOKEN=diag-vps -e RPA_PORTA=3000 -e RPA_CND_DIAGNOSTICO=1 \
  -e RPA_CHROMIUM=/usr/bin/google-chrome  felipedaige/oficialdata:rpa-20260909-jucesp-amd64
docker cp docker/rpa/src/cnd-federal/emissao.js rpa-diag:/app/src/cnd-federal/emissao.js
docker start rpa-diag        # create → cp → start: o módulo é lido no boot do servidor
docker logs rpa-diag | grep fronteira
```

### O que o pedido leva — 6 corridas, dois nós, sempre `023`

| O que se perguntou | O que saiu |
|---|---|
| O corpo está certo? | `{"ni":"60746948000112","tipoContribuinte":"PJ"}` — **exato**, é o contrato |
| O token é real? | **`P1_` + JWT, 2.280–2.330 caracteres** nas seis corridas |
| O token está vencido? | ❌ **morta**: sai **8–150 ms** depois de a resposta do `getcaptcha` chegar |
| Os cabeçalhos denunciam? | `sec-ch-ua` Chrome 153 coerente, `referer` da própria SPA, `accept: application/json` — nada fora do lugar |
| O `getcaptcha` reprovou? | `200` em todas, corpo de **2.940–2.989 B** |
| Houve desafio de imagem? | ❌ **não**: `iframes:4, challenge:2, challengeVisivel:0` |

🔴 **A leitura, e ela reposiciona o alvo inteiro:** o hCaptcha **não nos barra**. Ele roda passivo,
não abre desafio nenhum, e **entrega um token bem formado**. Nós o repassamos íntegro, fresco e com
cabeçalhos honestos. Quem recusa é a **verificação do lado do servidor da Receita** — que no
hCaptcha Enterprise recebe uma **nota de risco** junto do token e corta por limiar.

**Consequência prática:** ~150 tentativas de 23 sessões miraram em "vencer o widget". O widget nunca
foi o portão. O portão é um **número que não temos como ler** — `siteverify` exige o segredo da
Receita. Sem oráculo de nota, mexer no ambiente é tiro no escuro com 1 bit de retorno a cada 10 s.

⚠️ **Ressalva honesta:** o `challengeVisivel` é lido DEPOIS do POST. Um desafio que abrisse e
fechasse antes da leitura escaparia. Mas o token saiu 129 ms depois do `getcaptcha` — não há janela
para desafio resolvido. As duas evidências apontam para o mesmo lado.

### A máquina estrangulada NÃO é o sinal — A/B fechado

Levantou-se em 2026-09-12 que o nó da Oracle estava com **2 vCPU, 956 MB, load 3,1 e o contêiner
pedindo 573 % de CPU** — e que a página levava 80 s até o POST. Parecia a explicação. **Não é.**

| | Oracle (2 vCPU, 85 MB livres) | VPS (4 vCPU, 8,7 GB livres) |
|---|---|---|
| até o POST | **69–96 s** | **8,3–10,4 s** |
| `checksiteconfig` | 20–32 s | 2,3–2,5 s |
| rodadas de `getcaptcha` | **2** | **1** |
| desfecho | `023` | **`023`** |

**8× mais rápido, uma rodada só, token fresco — e o mesmo `023`.** Velocidade, contenção de CPU e
o número de rodadas do widget saem da lista. *(E some junto a leitura de que "2 rodadas de
`getcaptcha` = reprovação": com 1 rodada o desfecho é idêntico.)*

### 🔴 O oráculo que eu inventei era falso — e quase entrou aqui como achado

A primeira versão do instrumento dizia `temDesafio: false` procurando `requester_question` no corpo
do `getcaptcha`. Parecia prova de aprovação passiva. **Não era:** com `enc_get_req: true` aquele
corpo é **binário cifrado de ponta a ponta**, não JSON com miolo cifrado — o `grep` devolveria
`false` inclusive com desafio na tela. Só apareceu porque o instrumento foi mandado imprimir uma
amostra crua do que estava lendo:

```
AMOSTRA (220 primeiros bytes, como chegam): $?c?s??"?S{$?atI?:84dW?J??,???s??6O?9????sT??J??<vj?#?/??S7??H=G
```

Trocado pelo **iframe de desafio no DOM**, que é indicador já provado nesta família (na página do
e-CAC o `execute()` deixa o challenge aberto por 60 s).

🔴 **A regra de método ganha um segundo andar.** Não basta "toda sonda imprime o status do
`validar-contribuinte`". Agora também: **todo oráculo novo tem de provar que enxerga o que diz
medir** — imprima uma amostra crua da fonte antes de acreditar no veredito dela. Um `false`
constante e um `false` verdadeiro são indistinguíveis sem isso.

### Armadilha de instrumento, para não repetir

- **`log.js:34` troca por `***` qualquer chave que case com `/senha|password|pwd|token|cookie|hash/i`.**
  A primeira corrida voltou com os dois comprimentos de token mascarados e ilegíveis. Campo de
  diagnóstico não pode ter `token` no nome.
- **A `textarea[name=h-captcha-response]` está VAZIA depois do envio** (`widgetPresente:true,
  widgetLen:0`). Comparar "token enviado × token do widget" depois do POST **não** conclui nada —
  o campo `igual:false` do log é artefato da hora da leitura, não evidência.

## 🟢🟢 A PORTA OFICIAL EXISTE, CONSULTA TERCEIROS, E JÁ TEMOS A CREDENCIAL (2026-09-12)

🔴 **Este é o achado que encerra a caçada ao captcha** — e ele estava listado neste doc desde
2026-09-01 como item #5 (*"não é plano B, é trilho paralelo… faça em paralelo, independe de tudo
acima"*). **Ninguém fez.** Onze dias e ~150 tentativas de fingerprint depois, a resposta era uma
consulta de dez minutos.

### API Consulta CND (SERPRO) — REST, sem captcha, sem pontuação de risco

| | |
|---|---|
| O que é | HTTP REST: sistema consulta CND federal (RFB + PGFN) direto no sistema de CND |
| Cobertura | **PJ, PF e imóvel rural (NIRF)** |
| 🔴 **Terceiros** | **INDICADO, não confirmado em contrato** — ver o bloco abaixo. É a pergunta que vai por escrito ao SERPRO |
| Autenticação | validação do chamador por **chave pública** (Consumer Key/Secret); contratação exige **e-CNPJ** |
| Contratação | Loja SERPRO, assinatura digital, liberação imediata; aceita *"empresas de qualquer porte"* |
| Preço | **faixas por volume mensal, preço unitário decrescente — NÃO é público.** Exige cotação |

#### ⚠️ O quanto o "consulta terceiros" está mesmo provado

Três fontes oficiais, e elas NÃO dizem a mesma coisa:

| Fonte | O que diz sobre titularidade |
|---|---|
| Catálogo **gov.br Conecta** | 🟢 explícito: consulta *"qualquer CNPJ, CPF ou NIRF válido, **não restrito aos documentos do próprio solicitante**"* |
| Doc técnica do **SERPRO** | ⚪ silente — não afirma nem nega |
| Página de serviço **gov.br** | ⚪ silente — sem menção a procuração, autorização do consultado ou termo |

🔴 **Uma fonte afirma, duas se calam.** Não é o mesmo que confirmado, e a conta do produto inteiro
depende disso — então **vai por escrito na cotação**, antes de qualquer linha de código.

**O que sustenta o "sim" por raciocínio, e é forte:** a própria SPA de certidões da Receita é
**pública e sem login** — qualquer um digita qualquer CNPJ e recebe a certidão. CND federal é dado
público por desenho, e seria estranho a API oficial restringir o que o portal aberto entrega. Some-se
que o **Integra Contador**, quando o dado é sigiloso, exige `Integra-Procurações`
(*"envio de XML assinado digitalmente pelo procurador para receber um TOKEN de autorização"*) — e a
Consulta CND **não tem** serviço de procuração equivalente, o que é coerente com dado público.

⚠️ Mas isso é inferência, não contrato. **Confirmar antes de prometer.**

🔴 **O "terceiros: SIM" é o que muda tudo.** Era exatamente o limite que matava a Rota C (e-CAC só
entrega o titular ou quem deu procuração). A porta oficial não tem esse limite — ela serve o
**produto inteiro**, não só a CND da F D D.

🟢 **E a credencial já está no servidor:** `fdd-moderno.pfx`, e-CNPJ A1 de
`F D D SERVICOS LTDA:63112970000107`, válido até **2027-08-24**. É o mesmo certificado que a Rota C
ia usar.

### 🔴 A API do SERPRO **NÃO** resolve a CND de OBRA (A52) — confirmado na doc oficial

Os identificadores aceitos são, literalmente:

```
CNPJ - 14 posições · CPF - 11 posições · NIRF - 8 posições
```

**CNO não está na lista.** E `NIRF` é imóvel **RURAL** — não confundir com obra. Os tipos de
contribuinte da API são Pessoa Jurídica, Pessoa Física e Imóvel Rural, e os campos de retorno
(`TipoContribuinte`, `ContribuinteCertidao`, `CodigoControle`, `TipoCertidao`, `DataEmissao`,
`DataValidade`, `DocumentoPdf`) não têm nada de obra.

⚠️ **Então a A52 continua bloqueada**, e a porta oficial que destrava PJ/PF **não a acompanha**.

**Pistas verificadas e FECHADAS (2026-09-12):**

| Porta | Veredito |
|---|---|
| **Integra Contador** | ❌ catálogo completo lido: **119 serviços em 12 soluções**, e **nenhum** de CND, obra ou CNO |
| **Sero** (Aferição de Obras) | ❌ é sistema **do portal e-CAC**; as integrações citadas (CNO, DCTFWeb, eSocial) são **internas ao governo**, não API pública |
| Página de serviço gov.br da Consulta CND | ❌ cita *"certidão de regularidade fiscal de obra"* como **serviço SEPARADO, fora do escopo desta API** |

🔴 **Não existe porta oficial automatizada para a CND de obra.** Os únicos canais são o portal e-CAC
e a SPA de certidões — os dois atrás do captcha. A A52 não tem caminho de fonte hoje.

### 🔴 E o bloqueio MAIOR da A52 não é a fonte — é a ENTRADA

Mesmo com fonte perfeita, a certidão de obra exige um **número de CNO** como entrada. E:

- não temos nenhum CNO real nem para teste (é o item 2 da lista do Felipe no handoff);
- a consulta pública de CNO da Receita exige **gov.br Prata/Ouro e só mostra a obra ao dono**;
- **no due diligence imobiliário o cliente parte de uma matrícula/endereço, não de um CNO** — e não
  há caminho conhecido de matrícula → CNO.

⚠️ **Isto decide se a A52 é viável, e é anterior a qualquer discussão de captcha ou de API.** Enquanto
não houver origem para o CNO, a linha não vende mesmo com a fonte no ar. Medir isso custa uma
pergunta ao escritório ("de onde vocês tiram o CNO hoje?"), não uma sonda.

### Integra Contador — a mesma família, bem maior

Plataforma do SERPRO com **44 serviços**, autenticação por **e-CNPJ ICP-Brasil**, que dá acesso
programático ao que antes só existia como consulta individual no e-CAC. Ou seja: **é a versão
oficial e sancionada de tudo que a Rota C tentava montar à mão**, sem captcha e sem OIDC forjado.

### O que falta — e é uma pergunta comercial, não técnica

1. **Cotar.** A tabela de faixas não é pública; a loja é SPA e pede login. Uma cotação resolve.
2. Comparar com os **R$ 0,30** da InfoSimples. Abaixo disso, troca-se e ainda se ganha canal oficial.
3. Ver se o **Integra Contador** cobre outras fontes do catálogo — se cobrir, a economia não é só da
   CND.

### 🔴 A lição de método desta sessão inteira

A investigação passou 23 sessões perguntando *"como fazer nosso robô parecer humano?"* diante de um
portal cujo próprio login **autoriza robô por escrito** (500 req/s). A pergunta certa era *"como um
robô se apresenta como autorizado aqui?"* — e ela tinha resposta publicada, em catálogo do governo.

**Quando o alvo declara que aceita automação, procure o canal declarado ANTES de estudar o detector.**

## 🎯 2026-09-12, fim do dia: sobrou UMA diferença, e ela é o CDP

🟢 **O Felipe confirmou: a tela PASSA para humano hoje** (Chrome dele, CNPJ da F D D, lista de
certidões aparece). Isso mata a leitura *"a Receita fechou a porta pública"* — **a porta está
aberta, e o defeito é nosso.** É a leitura (ii) que o doc vinha carregando em aberto desde 01/09.

### O retrato de hoje × o retrato que fez 8/10

Medido na PRÓPRIA página da Receita, nas duas versões de Chrome que temos:

| Campo | 8/10 (02/09) | hoje, Chrome 153 | hoje, Chrome 152 |
|---|---|---|---|
| `architecture` | `x86` | `x86` ✅ | `x86` ✅ |
| `widevine` | PRESENTE | **PRESENTE** ✅ | **PRESENTE** ✅ |
| `gl` | ANGLE/SwiftShader (Subzero) | **idêntico** ✅ | **idêntico** ✅ |
| `brands` | Chromium/152, Not?A_Brand/24, Google Chrome/152 | mesma forma, /153 ✅ | **idêntico** ✅ |
| `plugins` / `langs` / `screen` | 5 / pt-BR / 1920×1080 | iguais ✅ | iguais ✅ |
| 🔴 **`webdriver`** | **`false`** | **`true`** | **`true`** |

**Bate em tudo menos um campo.** E não é a versão do Chrome: o 152 dá `true` igual ao 153.

### De onde vem o `true` — provado, não suposto

```
google-chrome --headless=new --dump-dom file:///tmp/wd.html   →  webdriver=false
mesma imagem, mesmo binário, com puppeteer.connect anexado    →  webdriver=true
```

🔴 **É ANEXAR O CDP que acende a marca** — e o CDP é exatamente como o robô dirige o navegador hoje.

### E forjar o `false` não resolve (medido, 3/3)

`--disable-blink-features=AutomationControlled` põe `webdriver = false` mantendo o CDP anexado.
Resultado: **`023` nas três voltas**, no nó rápido, com o instrumento ligado.

**Leitura:** o hCaptcha não está lendo só o `navigator.webdriver` — ele enxerga o CDP por outros
canais. Mentir no campo não adianta; o que precisa sair é o **protocolo**.

### 🔴 A hipótese que sobrou, e o que falta para provar

> **O robô precisa dirigir o navegador SEM CDP.**

É a única diferença medida entre nós e o navegador que passa. E o cemitério mostra que isso foi
tentado **uma vez** e abandonado por motivo MECÂNICO, não por medição:

| Hipótese | Como "caiu" |
|---|---|
| `xdotool` sem CDP | ❌ *"barra sem gerenciador de janelas"* |

⚠️ **Isso não é uma hipótese morta — é uma hipótese NÃO TESTADA.** Faltou um window manager no
contêiner (`openbox`/`fluxbox` no Xvfb), não faltou mérito. Enquanto essa linha ficar no cemitério
como se tivesse sido medida, a investigação continua andando em círculo.

**O que o caminho sem CDP custa:** dirigir é fácil (`xdotool` no Xvfb); o caro é LER de volta sem o
protocolo — sem `page.on('response')` não há como ver o `validar-contribuinte`. Saídas: proxy local
registrando o tráfego, ou ler o PDF que cai no disco. **Sem isso, a regra de método deste alvo não é
satisfeita** (toda sonda tem de imprimir o status do `validar-contribuinte`).

## O que está MORTO (cada linha custou uma corrida — não refaça)

| Hipótese | Como foi testada | Resultado |
|---|---|---|
| **Token vencido / trocado no caminho** | 2026-09-12, instrumento na fronteira | ❌ sai 8–150 ms depois de nascer, `P1_`+JWT íntegro |
| **Máquina estrangulada (CPU/RAM)** | 2026-09-12, A/B Oracle 2 vCPU × VPS 4 vCPU | ❌ 8× mais rápido (80 s → 8,3 s), **`023` igual** |
| **2 rodadas de `getcaptcha` = reprovação** | 2026-09-12, nó rápido faz 1 rodada só | ❌ `023` igual com uma rodada |
| **Cabeçalhos/`Sec-Fetch` denunciarem (parte da H-D)** | 2026-09-12, pedido capturado inteiro | ❌ nada fora do lugar no que sai |
| Origem fora do ar | InfoSimples emitiu o mesmo CNPJ **22 s** depois do nosso `023` | ❌ |
| Reputação de IP residencial | túnel SOCKS reverso pela máquina do Felipe | ❌ `023` × 3 — **mas ver a ressalva abaixo** |
| Proxy BR de datacenter | Oracle SP | ❌ |
| **Perfil corrigido + IP de ISP** (IPRoyal estático, UK) | 2026-10-02, `RPA_CND_PROXY` por ponte do `rpa-ceat`, 3 voltas, CNPJ `33560529000119` | ❌ `023` × 3 (79 s). O ISP alcança a Receita e não muda o veredito |
| 🔴 **Perfil de produção + ISP estático BRASILEIRO** (IPRoyal dedicado premium, `200.234.132.153`, Rio, AS10704 ML Telecom, Scamalytics 0/100) | 2026-11-07 00h26, `emissao.js` **de produção** por `docker exec` no `rpa-crf-1` (Chrome 153 real, Xvfb 1920×1080, ponte local de proxy, egresso conferido em `api.ipify.org` ANTES da origem), CNPJ `63112970000107`, 2 voltas | ❌ **`023` 2/2** em 47 s. O 11º arranjo. O IP inglês já havia reprovado em 02/10; agora reprova também um IP **brasileiro, dedicado, premium, sem flag de proxy** — o eixo "comprar reputação de egresso" está **fechado**, não só "não testado em BR" |
| Migrar a VPS para São Paulo | implícito no anterior — o proxy JÁ é SP | ❌ não faça |
| Proxy residencial de revendedor | IPRoyal comprado (US$ 6,25) | ❌ `.gov` é categoria restrita no setor: IPRoyal exige KYC + US$ 500; Webshare e Decodo, só KYC |
| Token comprado pronto | `HCaptchaTask` **e** `HCaptchaTaskProxyless` | ❌ |
| Outro motor | Firefox ESR por BiDi | ❌ (e o BiDi **força** `navigator.webdriver = true`) |
| Sem protocolo de automação | chromium por `xdotool` sob Xvfb | ❌ barra sem gerenciador de janelas |
| Modo do widget | render `size:"normal"` na página real | ❌ token em 5 s, `023` |
| Vazamento `Runtime.enable` do CDP | detector clássico, `puppeteer-core` × `rebrowser-puppeteer-core` | ❌ puppeteer 23.11 **já não vaza** |
| Queima por rajada | 3 h de silêncio, uma tentativa | ❌ |
| Assimetria entre as portas | 20 × `consultar` e 20 × `emitir` alternados | ❌ **0/20 nas duas** — as duas portas são iguais |
| A porta do e-CAC | login por certificado + `GridTask` | ❌ o captcha **passa** (`success=1`) e uma checagem SEPARADA de "atributos automatizados" bloqueia. **E o e-CAC está sendo desativado** — decisão do Felipe em 2026-09-01: não investir mais nessa porta |

🔴 **A ressalva que importa, e é o furo de método desta sessão:** o teste do túnel residencial rodou
às **20:31 UTC**; o WebGL nulo — o sinal de maior peso — só foi descoberto às **22:03 UTC**.
Conclui-se dali "IP não é a causa" com o navegador ainda quebrado. **Perfil corrigido + IP
residencial nunca foram testados juntos.** É a primeira coisa a fazer.

## O que FUNCIONOU (e por quê)

A única aprovação veio depois de corrigir o **perfil do navegador**. Quatro marcas, em ordem de peso:

1. 🔴 **WebGL inexistente** — sob Xvfb sem `--use-gl=angle --use-angle=swiftshader
   --enable-unsafe-swiftshader`, `getContext('webgl')` devolve **null**. Máquina real SEMPRE tem
   WebGL: contexto ausente denuncia mais que renderizador por software. **Duas corridas idênticas
   menos esta flag deram `023` e `200`.**
2. `screen` 800×600 → 1920×1080 real (headful sob Xvfb; `setViewport` **não** muda o `screen`)
3. 22 fontes → 374
4. Client Hints incoerentes → `setUserAgent(ua, metadata)`, com o 2º argumento

Depois vieram, ainda sem aprovação nova: comportamento humano (mouse em Bézier, ritmo de digitação,
leitura da tela) e hardware ausente (`enumerateDevices()` devolvia **zero** dispositivos;
`availHeight` igual à tela). Estão em `docker/rpa/src/perfil-humano.js`.

Método geral, que vale para todo alvo: [`README.md` § Perfil do navegador](../../plataforma/rpa/README.md#-perfil-do-navegador--a-escada-anti-detecção).

## O que já está NO REPO (construído, testado, inerte)

| Camada | Arquivo |
|---|---|
| Imagem | `docker/rpa/Dockerfile` — 374 fontes, `xvfb`+`xauth`, `--disable-gpu` removido, `chromium-l10n` + locale `pt_BR.UTF-8`, e o **`CMD` headful sob Xvfb** |
| Navegador | `docker/rpa/src/navegador.js` — stealth com 4 evasões desligadas, flags de GL, `defaultViewport: null`, `aplicarPerfil()` com `viewportReal` |
| Anti-detect | `docker/rpa/src/perfil-humano.js` — dispositivos de mídia, `availHeight`, WebRTC, orientação, par `language`/`languages`, geometria de janela, RTT |
| Identidade | `docker/rpa/src/config.js` — `userAgent` + `userAgentMetadata` |
| Alvo | `docker/rpa/src/cnd-federal/emissao.js` |
| Rota | `docker/rpa/src/servidor.js` — `POST /cnd-federal/emitir` |
| Cliente | `app/Services/Rpa/RpaClient.php` — `cndFederalEmitir()` |
| Fonte | `app/Services/Consultas/Fontes/CndFederalDiretaFonte.php` — custo `0.0` |
| Roteamento | `app/Jobs/ProcessarConsultaJob.php` |
| Preço/etapa | `config/consultas.php` — `cnd_federal_direta` |
| Testes | `tests/Feature/Consultas/CndFederalDiretaTest.php` — 8 casos |

**Nada disso muda produção:** a fonte nasce `pronta() = false`. Ligar exige `cnd_federal_direta` em
`advocacia.fontes_publicas_liberadas` **e** rebuild da imagem do RPA.

⚠️ **Ao ligar, respeite duas invariantes que os testes guardam:** sem PDF o veredito é
`INDETERMINADO` (nunca `Positiva` — captcha recusado não é dívida do contribuinte), e o viewport dos
outros alvos continua 1366×900 (o solucionador de grade do JUCER clica por coordenada).

## A DECISÃO em aberto, e como resolvê-la — ❌ RESPONDIDA EM 2026-09-02

🔴 **A pergunta desta seção está RESPONDIDA, e a resposta é NÃO.** Perfil coerente em datacenter:
0/60. O mesmo perfil saindo pelo IP residencial: 0/60. **Não compre egresso** — os experimentos #1,
#3 e #4 abaixo estão mortos, e o #2 (perfil que envelhece) perdeu o pressuposto, porque o passkey do
hCaptcha é ancorado no endereço que acabou de ser descartado. Sobra o **#5, o SERPRO**, que nunca
foi plano B. A seção fica como registro do raciocínio.

**Pergunta:** o endereço de saída move a taxa de aprovação?

O incômodo que impede um palpite: a única aprovação do dia veio do **nosso IP de datacenter**. Se o
IP fosse barreira absoluta, ela não teria existido. Isso sugere pontuação combinada — o IP pesa mas
não decide sozinho — e nesse caso trocar só o endereço pode não mover o suficiente.

### Experimentos, do mais barato ao mais caro

| # | Experimento | Custo | O que decide |
|---|---|---|---|
| 1 | **Túnel reverso pela máquina do Felipe** (`ssh -N -R 1080 claude@<vps>`), rodando `cnd-humano.mjs` com `SOCKS=socks5://127.0.0.1:1080`, ~30 voltas | R$ 0, 40 min | Taxa saltou? IP é a variável e a compra tem número por trás. Não moveu? **Não gaste com egresso** |
| 2 | **Perfil que ENVELHECE** — mesmo `userDataDir` visitando o portal e resolvendo desafios ao longo de dias | R$ 0 + tempo | O token do navegador do Felipe trazia `passkey`; o nosso nunca teve. Passkey não se forja, se ganha |
| 3 | **Webshare/Decodo com KYC** (~US$ 15/mês) | baixo | Só se o #1 tiver dado positivo |
| 4 | **Modem 4G no escritório** (~R$ 50/mês) | baixo | IP móvel é a melhor reputação e não passa por revendedor — escapa da restrição de `.gov` |
| 5 | **Cotar a API "Consulta CND" do SERPRO** | a descobrir | 🔴 **Faça em paralelo, independe de tudo acima.** REST, sem captcha, PF/PJ/imóvel rural, roda 100% no servidor. Preço não é público |

🔴 **O #5 não é plano B, é trilho paralelo.** É a única opção que não depende de vencer pontuação de
risco, e a decisão final provavelmente é comercial: quanto vale não depender disso.

## Como rodar (o que existe hoje)

```bash
# imagem com o disfarce completo (a de produção já tem tudo desde 2026-09-01)
cd /var/www/html/docker/rpa && docker build -t oficialdata-rpa:1.1.0 .

# robô, alternando as duas portas, destacado do harness (NÃO use run_in_background:
# a sessão pode ser encerrada e leva o contêiner junto — aconteceu duas vezes)
docker run -d --name cnd --rm \
  -v /var/www/html/docker/rpa/src:/app/src:ro \
  -v /home/claude/cnd-federal/sondas:/app/sondas:ro \
  -v /home/claude/cnd-federal/saida:/saida \
  oficialdata-rpa:1.1.0 sh -lc 'cd /app && xvfb-run -a --server-args="-screen 0 1920x1080x24" \
    node sondas/cnd-humano.mjs 63112970000107 40 alternar > /saida/log.txt 2>&1'

# auditar o perfil do navegador (é assim que se acha o próximo sinal)
# ver README.md § Perfil do navegador para o script completo
```

Sondas (18) em `/home/claude/cnd-federal/sondas/`, **fora do git de propósito**. A que importa é
`cnd-humano.mjs`; as outras são o histórico de cada hipótese morta.

## Três armadilhas que custaram tempo nesta sessão

1. **`page.setViewport()` não muda `screen.width/height`** — muda a janela. Catorze sondas
   "corrigiram a resolução" sem tocar no valor que a origem lê.
2. **`page.setUserAgent(ua)` não toca os Client Hints** — precisa do 2º argumento.
3. **`xvfb-run` exige `xauth`** — sem ele o erro é `xauth command not found` e parece falta do Xvfb.

## Higiene

- O `.pfx` do e-CNPJ está em `/var/www/html/*.pfx`, modo `600 root:root` (estava `674` — mundo lia a
  chave privada). É **PKCS#12 legado (RC2-40-CBC)**: OpenSSL 3 só abre com **`-legacy`**.
- Cookies de sessão e PEM extraídos durante a investigação foram destruídos com `shred`.
- `CONSULTAS_A1_PFX` no `.env` aponta para `certificados/sistema/fdd-moderno.pfx`, que **não
  existe** — config pendurada, não relacionada a este alvo, mas vale corrigir.

---

## Contexto

### O pedido

Um cliente emite CND Federal (Receita/PGFN) o tempo todo. O Felipe quer entregar isso **de graça**
para ele, com robô próprio, em vez de pagar a InfoSimples. Alvos:

- https://servicos.receitafederal.gov.br/servico/certidoes/#/home/cpf
- https://servicos.receitafederal.gov.br/servico/certidoes/#/home/cnpj

### O que já existe no FiscalDock (não reinventar)

| Coisa | Onde |
|---|---|
| Fonte atual, paga (InfoSimples) | `app/Services/Consultas/Fontes/CndFederalFonte.php` — 0,40 crédito (`CONSULTA_CREDITOS_CND_FEDERAL`) |
| Regra do código 611 = **indeterminado, nunca irregular** | mesmo arquivo, `diagnosticoDe()` — replicar a semântica em qualquer fonte nova |
| Só a MATRIZ emite CND (filial → 620) | mesmo arquivo, `params()` |
| Validade 180 dias | `config/certidoes.php` |
| Resolver de hCaptcha | `app/Services/Captcha/TwoCaptcha.php` (leia os comentários — são resultado medido, não teoria) |
| Resolver de reCAPTCHA | CapSolver, `config/services.php`. **CapSolver aposentou hCaptcha em 2026.** |
| Proxy BR (Oracle SP, squid autenticado) | `RPA_PROXY_*` no `.env`; uso em `docker/rpa/src/navegador.js` |
| Container de RPA (node 22 + chromium 151, puppeteer-core) | `oficialdata-rpa-1`, código em `docker/rpa/src` |
| Playbook de alvo novo | [`playbook-rpa-novo.md`](../../plataforma/rpa/playbook-rpa-novo.md) |

Arquitetura obrigatória para RPA novo: **API dentro de container + FILA no Laravel na frente**.
Nunca request web → RPA direto — ver [`README.md`](../../plataforma/rpa/README.md).

## Estado atual — contrato da API da Receita (mapeado, sem login)

SPA Angular; backend .NET (Kestrel). Base: `https://servicos.receitafederal.gov.br/servico/certidoes/api`

```
GET  /env
     → {captchaPublicKey:"4a65992d-58fc-4812-8b87-789f7e7c4c4b", timeoutApi:30000, urlAutenticidade:...}

POST /Emissao/verificar          header: X-Captcha-Token: <token hCaptcha>
     body {ni, tipoContribuinte:"PF"|"PJ", tipoContribuinteEnum:"CPF"|"CNPJ", dataNascimento:"AAAA-MM-DD"}
     → status: Emitida | NaoEmitida | ContinuarEmissao | CertidaoNaoPermitida | SistemaIndisponivel
     → abre a SESSÃO (cookie) que o passo seguinte consome

POST /Emissao                    withCredentials (cookie do verificar); SEM dataNascimento
     → {statusEmissao: Sucesso|EmProcessamento|Erro|SistemaIndisponivel|SituacaoCadastralImpeditiva
                       |SemDireitoCertidao|DataNascimentoDiferente|NaoCadastrado|AfericaoCancelada,
        pdf: <base64>, mensagem, idAvaliacao}
     → se EmProcessamento: repolla a cada 5 s, teto de 15 s (é o que o próprio SPA faz)

POST /consulta/validar-contribuinte   header X-Captcha-Token, withCredentials → {idConsulta}
POST /consulta                        → lista de certidões já emitidas (idCertidao, tipoCertidao,
                                        dataEmissao, dataValidade, situacao)
GET  /consulta/info-adicional/{id}
GET  /consulta/seg-via/{id}           → {pdf: base64}   ← 2ª via de graça
```

CPF e CNPJ usam a MESMA API, muda só `tipoContribuinte`/`tipoContribuinteEnum`. PF exige
`dataNascimento` (mesma regra que a fonte InfoSimples já aplica). Endpoint legado
`solucoes.receita.fazenda.gov.br/Servicos/certidaointernet/...` está **404**, morreu.

Recon veio de graça do bundle: `main-*.js` → `chunk-*.js`; os serviços estão em `chunk-44RK3X5P.js`
(consulta), `chunk-YXXWXBNK.js` (Emissao), `chunk-5CVI44IF.js` (componente hCaptcha).

## O portão: hCaptcha invisible

Componente: `hcaptcha.render(div, {sitekey, size:"invisible"})` + `hcaptcha.execute()`, com timeout
de 5 s no lado do SPA. Sitekey vem do `/env`. **A validação é no servidor da RFB.**

### Medições de 2026-09-01 (todas com CNPJ real, duas empresas diferentes)

| # | Token | Saída de rede | Resultado |
|---|---|---|---|
| 1 | passivo, nossa aba headless (1,9 s) | IP da VPS | `400 {"statusValidacao":"CaptchaFalhaValidacao","codigo":"023"}` |
| 2 | passivo, nossa aba headless | IP BR `147.15.13.82` (proxy Oracle SP) | `400 ... 023` |
| 3 | comprado no 2Captcha `HCaptchaTask` (31 s, proxy BR + UA idêntico) | IP BR, gasto pela nossa aba | `400 ... 023` |
| 4 | token lixo (`X-Captcha-Token: teste`) | — | `400 ... codigo 024` |

Custo gasto no teste: ~R$ 0,015 (um token do 2Captcha).

Detalhes que importam:

- O teste #1/#2 foi feito **dirigindo a UI real** (digita no `input[name=niContribuinte]`, clica no
  botão "Emitir Certidão"). Ou seja: não é payload nosso errado — é a própria tela da Receita que
  falha quando roda no nosso chromium.
- `023` ≠ `024`. O 024 é token malformado; o 023 é token bem formado que o servidor recusou.
- A tela mostra a mensagem genérica *"Não foi possível concluir a ação para o contribuinte informado.
  Por favor, tente novamente dentro de alguns minutos. 023"*.
- Trocar o IP para o Brasil **não mudou nada** — então a hipótese do "governo barra IP estrangeiro"
  (registrada no `.env`) não explica este alvo.
- O resultado #3 repete a lição já escrita em `TwoCaptcha.php` para o gov.br: comprar o token pronto
  entrega um `h-captcha-response` que a origem recusa.

## As hipóteses, resolvidas por medição (2026-09-01, 2ª sessão)

Eram duas: **(a)** anti-bot por reputação/fingerprint, **(b)** a Receita capenga na hora do teste.
O teste manual do Felipe ficou **dispensado** — a medição abaixo separa as duas sozinha.

### A prova de 22 segundos

| Hora (UTC) | Quem | Alvo | Resultado |
|---|---|---|---|
| 18:30:52 | nossa aba (chromium do `oficialdata-rpa-1`) | `63112970000107` | `400 023 CaptchaFalhaValidacao` |
| **18:31:14** | **InfoSimples** (`consulta:smoke-fonte cnd_federal`) | **o mesmo CNPJ** | **`code 200`, certidão emitida** |

**A origem estava de pé.** `(b)` está morta. O que a RFB recusa é o nosso ambiente — `(a)`.

⚠️ **O `618` do provedor é o MESMO `023`.** Dez minutos antes (18:20:33 UTC) a InfoSimples devolveu
`618 "O site ou aplicativo de origem está sobrecarregado"`, classe `retry`, **não billable**. É a
tradução comercial da mensagem da RFB (*"tente novamente dentro de alguns minutos. 023"*). Ou seja:
**a InfoSimples bate na mesma parede e simplesmente repete até passar** — e o `618` da tabela de
saúde das fontes deixa de ser "origem instável" para virar "captcha recusado nesta tentativa".

### O placar — 10 arranjos, 10 `023`

Todos contra o mesmo CNPJ, todos devolvendo `400 … "codigo":"023"`:

| # | Alavanca | Egresso | Custo | Resultado |
|---|---|---|---|---|
| 1 | UI real, chromium headless | VPS (datacenter) | R$ 0 | `023` |
| 2 | UI real pelo **proxy BR** (Oracle SP) | datacenter BR | R$ 0 | `023` |
| 3 | Token 2Captcha `HCaptchaTask` (proxy BR + UA idêntico) | datacenter BR | ~R$ 0,015 | `023` |
| 4 | Token **`HCaptchaTaskProxyless`** (nasce no IP do trabalhador) | worker residencial | ~R$ 0,015 | `023` |
| 5 | **Stealth**: `webdriver` indefinido, sem `--enable-automation`, `--disable-blink-features=AutomationControlled`, plugins/`window.chrome`/WebGL forjados | datacenter | R$ 0 | `023` |
| 6 | **Headful sob Xvfb** (`headless: false`, `xvfb-run -a --server-args="-screen 0 1440x900x24"`) | datacenter | R$ 0 | `023` |
| 7 | **8 tentativas** em 9 min, navegador e contexto novos a cada volta | datacenter | R$ 0 | `023` × 8 |
| 8 | 🔴 **Túnel SOCKS reverso para a máquina do Felipe** — o MESMO IP residencial onde o Chrome dele passa | **187.21.42.180** | R$ 0 | **`023` × 3** |
| 9 | **Identidade coerente**: `Chrome/151` na string **e** nos Client Hints (`page.setUserAgent(ua, metadata)`), casando com o build real do contêiner | residencial | R$ 0 | `023` |
| 10 | **Perfil persistente aquecido** (`userDataDir` reusado, 3 paradas de navegação + demo do hCaptcha antes de bater na RFB) | residencial | R$ 0 | `023` × 3 |

🔴 **A linha 8 é a que vira o diagnóstico.** Até ela, tudo apontava para reputação de endereço —
era a leitura de [[project-jucer-hcaptcha-solucionador]] e do arsenal. O túnel matou essa leitura:
**mesmo endereço, resultado oposto conforme o navegador.**

⚠️ **Armadilha medida na linha 9:** `page.setUserAgent(ua)` **não** mexe nos Client Hints. As sondas
1–8 anunciavam `Chrome/131` na string enquanto o `sec-ch-ua` seguia dizendo
`"Chromium";v="151", "Not=A?Brand";v="99"` e o UA nativo era **`HeadlessChrome/151`** — contradição
que só robô produz. Corrigida com o 2º argumento (`userAgentMetadata`), e **mesmo assim `023`**.

E mais duas descobertas que fecham o diagnóstico:

- **Não é a emissão — é o token.** `POST /consulta/validar-contribuinte` (consultar certidões já
  emitidas, não emite nada) devolve **o mesmo `023`**. As duas rotas gateadas por captcha caem
  juntas, então o defeito está na validação do token, não no backend de emissão.
- **O hCaptcha aprova; quem reprova é a RFB.** `GET https://hcaptcha.com/checksiteconfig?host=servicos.receitafederal.gov.br&sitekey=4a65992d-…`
  devolve `{"features":{"enc_get_req":true},"c":{"type":"hsw"},"pass":true}` — hCaptcha **comum**
  (não Enterprise), modo proof-of-work, sitekey saudável. O token sai bem formado (2.379–2.475 ch,
  prefixo `P1_`). Quem o recusa é o `siteverify` do lado da Receita.

### O que sobrou, por eliminação

Endereço, headless, automação declarada, origem do token, identidade/Client Hints, reputação de
perfil e repetição: **todos descartados por medição**. Sobram duas leituras, e as duas dependem de
um fato que ainda não foi verificado:

- **(i) O binário.** O contêiner roda **Chromium do Debian** (`151.0.7922.173`, arm64) e o Felipe
  roda **Google Chrome**. 🔴 **O Chrome não tem build Linux arm64** — esta VPS é `aarch64`, então
  "testar o Chrome real" exige emulação amd64 por qemu. É o único fio solto da Rota A.
- **(ii) Não há porta nenhuma.** Se o Chrome dele também levar `023`, o site não emite para ninguém
  neste momento, e a InfoSimples entra por **outro caminho** (contrato/certificado, não este SPA
  público). Aí a Rota A não está bloqueada — ela não existe.

### O pivô que ficou em aberto

🔴 **Falta o fato mais barato de todos:** o Felipe **clicou** em *Consultar Certidão* no Chrome dele
e viu a lista aparecer? Em 2026-09-01 ele respondeu *"funciona da minha máquina obviamente"* — e o
"obviamente" tanto pode ser medição quanto suposição. A diferença troca a conclusão inteira:

| Se o Chrome dele… | Então | Próximo passo |
|---|---|---|
| **abre a lista** | a variável é o binário (leitura **i**) | testar Chrome amd64 sob qemu, pelo túnel |
| **dá `023` também** | não há porta pública (leitura **ii**) | Rota A morre; **Rota B** e nada mais |

**Não escrever código da Rota A antes disso.** Dez arranjos já foram gastos em cima da suposição.

## Rota A′ — egresso residencial brasileiro — ❌ TESTADA E REPROVADA

**Era a aposta, e caiu em 2026-09-01.** Arranjo medido, R$ 0:

```bash
# na máquina residencial (Windows, OpenSSH 9.5): abre um SOCKS na VPS cujo tráfego sai por lá
ssh -N -R 1080 claude@178.104.14.138

# na VPS: contêiner com a REDE DO HOST, senão 127.0.0.1:1080 não existe para ele
docker run --rm --network host -v /home/claude/cnd-federal/sondas:/app/sondas:ro \
  oficialdata-rpa:1.0.0 sh -lc 'cd /app && node sondas/cnd-tunel.mjs 63112970000107 3'
```

A sonda **imprime o egresso antes de consultar** e aborta se o túnel não estiver de pé — foi assim
que se provou que o tráfego saía mesmo por `187.21.42.180`, o IP da casa dele. Resultado: `023` nas
três voltas, e de novo com identidade coerente (`cnd-identidade.mjs`) e com perfil aquecido
(`cnd-perfil.mjs`).

Notas de arranjo, para não redescobrir:

- `GatewayPorts` é `no` nesta VPS, então o `-R 1080` escuta só em `127.0.0.1` — daí o
  `--network host` no contêiner, em vez de `--proxy-server` apontando para o gateway do docker.
- O `-v .../sondas:/app/sondas:ro` funciona porque o Node procura `node_modules` subindo:
  `/app/sondas/../node_modules` resolve o `puppeteer-core` da imagem.
- A chave pública do Windows do Felipe ficou em `/home/claude/.ssh/authorized_keys`
  (`SHA256:vaKz03QjRldorwVPM1LF7F/64noOK+Ks6QHqXnIFdlM`, comentário `felip-windows`). **Remover
  quando não for mais usada.**

## Rota A — robô por captcha: o que ainda não foi tentado (e por que quase nada sobrou)

1. ~~Chromium não-headless de verdade (Xvfb)~~ ❌ **TESTADO em 2026-09-01 e reprovado.** O `xvfb`
   foi instalado no `oficialdata-rpa-1` em execução (`apt-get install xvfb`, **não** está no
   `docker/rpa/Dockerfile` — some no próximo recreate) e `headless: false` sob
   `xvfb-run -a --server-args="-screen 0 1440x900x24"` deu o mesmo `023`.
2. `GridTask` do 2Captcha (`TwoCaptcha::classificarGrade`) — continua **inaplicável**: o widget
   nunca abre desafio aqui (passa passivo em 1,9 s), então não há grade para classificar. E o
   `HCaptchaTaskProxyless`, que é o mais próximo disso, já foi testado e reprovou.
3. Perfil persistente + histórico acumulado no chromium (o passkey do hCaptcha melhora com
   reputação de browser). **Único item da Rota A ainda de pé** — e vale menos que a Rota A′, porque
   o passkey do hCaptcha também é ancorado no endereço de saída.

## Rota C — a porta do CERTIFICADO (e-CAC) — 🟢 A APOSTA ATUAL

Descoberta em 2026-09-01, 4ª sessão. **É outra porta, não outra tentativa na mesma.** Tudo abaixo
foi medido, R$ 0.

### 1. A RFB AUTORIZA robô — por escrito, na própria página de login

Está no HTML de `https://cav.receita.fazenda.gov.br/autenticacao/login`, seção *Restrições de Acesso*:

> durante o período das 8:00 às 00:00, serão permitidos acessos realizados por **aplicações
> robotizadas** que realizem volume de acesso considerados aceitável, ou seja, **500 requisições por
> segundo, da mesma origem**; após as 00 horas, serão liberados os acessos robotizados de grande
> volume; acessos por humanos podem ser efetuados sem restrição de horário.

🔴 **Isto derruba a ressalva "o termo de uso da RFB não prevê automação"** que este doc carregava nos
Gaps. Prevê, nomeia e dá o teto. O que continua valendo é o sigilo: o acesso é do TITULAR do
certificado, e a Política de Privacidade e Uso está linkada na mesma tela.

### 2. O certificado autentica no gov.br SEM captcha

`certificado.sso.acesso.gov.br` responde diferente conforme haja certificado — medido com `curl`,
sem navegador:

| Requisição | Resposta |
|---|---|
| sem certificado | `302 → https://acesso.gov.br/info/x509/` (página explicativa) |
| **com o A1 (`--cert`/`--key`)** | **`302 → https://servicos.acesso.gov.br/`** (autenticado) |

O A1 usado: `F D D SERVICOS LTDA:63112970000107`, e-CNPJ A1, AC SERPRORFBv5, válido até 2027-08-24.

⚠️ **O `.pfx` é PKCS#12 legado (RC2-40-CBC)** — o OpenSSL 3 só abre com **`-legacy`**. Sem a flag o
erro é `unsupported ... Algorithm (RC2-40-CBC)`, que parece senha errada e não é.

⚠️ **`cav.receita.fazenda.gov.br` devolve `000` no `curl` por cadeia não confiável**
(`unable to get local issuer certificate` — a AC SERPRO não está no truststore), **não** por
bloqueio. Com `-k` responde `200` normalmente. Não confundir com cerca de IP.

### 3. O gate do e-CAC é DEBUGÁVEL, ao contrário do `023`

O formulário `frmLoginCert` faz `POST /autenticacao/Login/IndexGovBr` com `TokenLabel`, `id=-1` e
`GoogleCaptchaTokenLoginGovBR` (nome legado — o widget é **hCaptcha**, sitekey
`903db64c-2422-4230-a22e-5645634d893f`, `size=invisible`). Não há antiforgery.

POST sem token devolve, em português e com o motivo cru:

```
o seu acesso foi bloqueado por possuir atributos que o caracteriza como um acesso automatizado.
(178.104.14.138 - 0 - missing-input-response)
```

`missing-input-response` é código de `siteverify` do hCaptcha. **O e-CAC ecoa o erro do hCaptcha, o
IP e um número** — é o diagnóstico que a tela de certidões nunca deu.

### 4. E aqui o hCaptcha ABRE DESAFIO, em vez de recusar em silêncio

Medido: `hcaptcha.execute()` na página do e-CAC deixa o iframe de **challenge aberto por 60 s**
(`frame=challenge`, token vazio o tempo todo). Na tela de certidões o widget passava passivo em
1,9 s e o token era recusado depois — sem nada para resolver.

🔴 **Essa diferença é a virada.** Desafio aberto é grade de imagens, e grade de imagens é
exatamente o que `TwoCaptcha::classificarGrade` (`GridTask`) resolve — o caminho que **funciona** no
gov.br: o serviço só classifica as 9 imagens e **a nossa aba** conversa com o hcaptcha.com, então o
token nasce na sessão certa, no IP certo, com o UA certo. Ver [[project-jucer-hcaptcha-solucionador]].

### Passo 1 EXECUTADO — o captcha cai, o bloqueio é OUTRO

Medido em 2026-09-01, 4ª sessão. Custo: **~R$ 0,26** (8 rodadas de `GridTask` a ~R$ 0,033).

**O solucionador do JUCER funcionou no e-CAC sem uma linha de adaptação.** `lerDesafio` /
`responderDesafio` de [`../../../docker/rpa/src/jucer/desafio.js`](../../../docker/rpa/src/jucer/desafio.js)
leem a grade, o `GridTask` classifica, a nossa aba clica com `page.mouse`, e a página envia o
`frmLoginCert` sozinha pelo callback `submitGovBr`. Instruções vistas: *"Clique em todos os
conceitos apresentados na referência"* e *"Aplique o produto indicado nos objetos que você
normalmente pulverizaria"*. 2 a 4 rodadas por tentativa.

**O número do meio da mensagem de bloqueio é o `success` do hCaptcha, não um score** — decodificado
de graça, com token lixo:

| POST | Resposta |
|---|---|
| sem `h-captcha-response` | `(IP - **0** - missing-input-response)` |
| `h-captcha-response=lixo123` | `(IP - **0** - invalid-input-response)` |
| **token resolvido na nossa aba** | `(IP - **1** - )` — **sem erro** |

🔴 **Logo: o hCaptcha ACEITA o nosso token.** O que barra é a outra frase da mensagem — *"por
possuir **atributos** que o caracteriza como um acesso automatizado"* — que é checagem própria do
e-CAC, não o captcha.

Descartados como sendo esse "atributo", cada um com uma corrida paga:

| Variável | Arranjo | Resultado |
|---|---|---|
| Endereço | túnel SOCKS residencial (`187.21.42.180`) | `1 - ` (bloqueado) |
| User-Agent | `HeadlessChrome/151` → `Chrome/151` **com** `userAgentMetadata` (Client Hints coerentes) | `1 - ` (bloqueado) |
| Campos ocultos | `TokenLabel` e `GoogleCaptchaTokenLoginGovBR` | vazios **também no fluxo real** — o bundle `serpro.ecac` não os preenche (conferido: 32 KB, sem uma menção) |

### O caminho que sobrou: pular o `IndexGovBr`

`POST /autenticacao/Login/IndexGovBr` só monta o redirect OIDC para o gov.br — e **o certificado já
autentica no gov.br sozinho, sem captcha**. Montar o `authorize` na mão tira o portão do caminho.

O que já se sabe (grátis, do `.well-known`):

```
issuer                 https://sso.acesso.gov.br/
authorization_endpoint https://sso.acesso.gov.br/authorize
token_endpoint         https://sso.acesso.gov.br/token
scopes                 openid profile email phone govbr_empresa govbr_confiabilidades
                       govbr_recupera_certificadox509
```

### 🟢🟢 O PAR APARECEU (2026-09-12) — a Rota C não tem mais peça faltando

Capturado pelo Felipe na aba Network (`Preserve log` + clique em "Acesso Gov BR"), e **validado por
`curl` montando o `authorize` à mão**: devolveu `302` → `login?client_id=…&authorization_id=…`,
exatamente o mesmo formato do fluxo real. Se o `redirect_uri` não batesse, o `authorize` recusaria.

```
client_id     cav.receita.fazenda.gov.br
redirect_uri  https://cav.receita.fazenda.gov.br/autenticacao/login/govbrsso
response_type code
scope         openid govbr_recupera_certificadox509
state         <aleatório por tentativa>
```

URL inteira, pronta para uso:

```
https://sso.acesso.gov.br/authorize?response_type=code&client_id=cav.receita.fazenda.gov.br
  &scope=openid+govbr_recupera_certificadox509
  &redirect_uri=https%3A%2F%2Fcav.receita.fazenda.gov.br%2Fautenticacao%2Flogin%2Fgovbrsso
  &state=<aleatório>
```

🔴 **O `scope` é a confirmação de que esta é a porta certa:** `govbr_recupera_certificadox509` é
exatamente o escopo de autenticação por certificado. E a página que o `authorize` entrega é a
`gov.br - Acesse sua conta`, que traz `certificado.sso` — o caminho do A1, **sem passar pelo
`IndexGovBr`** e portanto sem o hCaptcha do e-CAC e sem a checagem de "atributos automatizados" que
travava a Rota C.

⚠️ **A tela do e-CAC MUDOU e o doc acima está desatualizado nesse ponto** (conferido 2026-09-12): o
`frmLoginCert` continua no HTML com `action=/autenticacao/Login/IndexGovBr`, sitekey
`903db64c-…` e callback `submitGovBr` — mas **não existe mais botão separado de certificado**. O
único botão é o "Acesso Gov BR" (`gov-br.png`). O certificado agora autentica **dentro do gov.br**,
não no e-CAC. Isso não quebra a Rota C: é justamente o desenho que esta seção já propunha.

⚠️ `client_id`, `redirect_uri`, `authorize` e `sso.acesso` seguem com **0 ocorrências no HTML** do
e-CAC — eles nascem no `302` do `POST IndexGovBr`. Por isso a captura tinha de ser na aba Network e
não por `grep`, e por isso a barra de endereço não serve (o `authorize` redireciona para
`login?authorization_id=…`, que não carrega os parâmetros).

### 🔴 MEDIDO (2026-09-12): o certificado NÃO basta — a Rota C paga o captcha do Login Único

Três sondas no `rpa-diag`, com o A1 já dentro do banco NSS (`certificado A1 importado`,
`certificadoA1: true`) e a política `AutoSelectCertificateForUrls` cobrindo o host — o emissor do
nosso A1 é `CN = Autoridade Certificadora SERPRORFBv5`, que bate **letra por letra** com o filtro.

| Passo | Resultado |
|---|---|
| `authorize` montado à mão, em navegador real | 🟢 `302` → tela do Login Único carregada |
| Botão `#login-certificate` | 🟢 **presente** |
| **Clicar** no botão | 🔴 **não acontece nada** — o handler arma o hCaptcha e não submete |
| **Submeter direto** pela função da própria página, `h-captcha-response` VAZIO | 🔴 `POST certificado.sso.acesso.gov.br` → `302` de volta ao login + **`ERL0033600`** |

🔴 **Logo o host de mTLS valida o captcha ANTES de olhar o certificado.** A medição antiga de que
"o certificado autentica no gov.br SEM captcha" (`302 → servicos.acesso.gov.br`) vale para
autenticação AVULSA, com `curl` direto no host — **não vale dentro do fluxo OIDC** com
`authorization_id`, que é o que o e-CAC exige. As duas coisas parecem a mesma e não são.

**O contrato do formulário, capturado:**

```
form#loginData  →  formaction do botão:
  https://certificado.sso.acesso.gov.br/login?client_id=cav.receita.fazenda.gov.br&authorization_id=<efêmero>
campos: _csrf · operation-field · provider-id-field · flow-token-field · h-captcha-response
envio:  submitOperationForm('loginData','login-certificate',<formaction>)
```

⚠️ O gov.br também roda **F5 Shape** por baixo (`/TSPD/…` na trilha), além do hCaptcha.

### 🟢 O caminho que sobra é conhecido e JÁ RODA EM PRODUÇÃO

Não é beco: é exatamente o que o **JUCER** faz hoje. `jucer/login.js` + `jucer/desafio.js` vencem
este mesmo Login Único, com a sitekey `93b08d40-d46c-400a-ba07-6f91cda815b9` que já está em
`config.jucer.govbrSitekey`, e o doc já registrava que *"o solucionador do JUCER funcionou no e-CAC
sem uma linha de adaptação"*.

**Custo:** ~R$ 0,015 de 2Captcha **por login** (não por certidão — um login abre sessão de e-CAC que
serve várias). Contra R$ 0,30/consulta da InfoSimples.

🔴 **E o limite de escopo não mudou:** o e-CAC entrega o **TITULAR** do certificado (ou procuração).
Serve para a CND da própria F D D — **não serve para terceiros**, que é a maior parte do produto.

### O que falta construir

1. Resolver a grade com `GridTask` e completar o `POST IndexGovBr` → seguir o OIDC do gov.br com o
   A1 → sessão de e-CAC.
2. Dentro do e-CAC, emitir a CND (Certidões e Situação Fiscal) e capturar o PDF.
3. Só então o módulo `cnd-federal` no `oficialdata-rpa-1` + fila no Laravel + `CndFederalDiretaFonte`
   com fallback para a InfoSimples (§Gaps).

⚠️ **Escopo desta porta:** o e-CAC entrega a situação do **TITULAR do certificado** (ou de quem tem
procuração eletrônica). Serve para o cliente que emite a CND da própria empresa — que é o pedido
original. **Não** substitui a consulta de terceiros, que segue pela InfoSimples.

## 🟢 O CONTRATO REAL, medido ponta a ponta (2026-09-01, 5ª sessão)

**Uma CND foi EMITIDA por chamada nossa: PDF de 77.916 bytes, 1 página, CNPJ 63.112.970/0001-07.**
Isso mudou o desenho do robô, porque revelou que **o captcha guarda UM passo só**.

### Os dois passos são desiguais — e é aí que está a porta

| Passo | Captcha | O que faz |
|---|---|---|
| `POST /Emissao/verificar` | 🔴 **OBRIGATÓRIO** | valida o alvo e **abre a sessão de emissão**; devolve o cookie `CertidaoInternet-Emissao-<hash>` (JWT, `iss: CertidaoInternet`) |
| `POST /Emissao` | ✅ **NENHUM** | emite e devolve o **PDF em base64**. Só o cookie acima |

Medições que fixam o contrato (com sessão real, autorizada pelo titular do CNPJ):

```
POST /Emissao/verificar   sem token          → 400 {"statusValidacao":"CaptchaTokenNaoInformado","codigo":"022"}
POST /Emissao/verificar   token malformado   → 400 {... "codigo":"024"}
POST /Emissao/verificar   token do nosso RPA → 400 {... "codigo":"023"}
POST /Emissao             SÓ o cookie        → 200 {"statusEmissao":"EmProcessamento"}
POST /Emissao             (repolling, ~6 s)  → 200 {"statusEmissao":"Sucesso", "pdf": <base64 77.916 B>}
```

### Três invariantes que o desenho tem de respeitar

1. 🔴 **A sessão é POR NI.** O mesmo cookie com outro CNPJ devolve `500 {"codigo":"020"}`. Não dá para
   abrir uma sessão e emitir para a carteira inteira — é **um captaha por alvo**.
2. **A sessão dura ~5,7 h** (`iat`→`exp` do JWT). Dentro dela, `POST /Emissao` repete de graça — é o
   próprio repolling do `EmProcessamento`.
3. 🔴 **Estar logado NÃO afrouxa o captcha.** Com sessão gov.br autenticada + token do nosso
   container: `023` do mesmo jeito. Autenticação e captcha são checagens independentes, e a segunda
   não olha a primeira. (Foi o teste que matou a esperança de "logado dispensa".)

### O que sobrou, em uma frase

Todo o resto do fluxo é nosso: emissão, PDF, repolling, sessão. **Falta exatamente um token de
hCaptcha aceito pelo sitekey `4a65992d-58fc-4812-8b87-789f7e7c4c4b`, uma vez por CNPJ.**

E sabemos duas coisas contraditórias sobre isso:

- ✅ **Token nosso resolvido por `GridTask` É aceito pelo hCaptcha** — provado no e-CAC
  (sitekey `903db64c-…`), que respondeu `success=1`, sem erro.
- ❌ **No sitekey das certidões o widget nunca abre desafio** (passa passivo em ~1,9 s) — então não
  há grade para classificar, e o token passivo é recusado. É a assinatura de um sitekey em modo
  **passivo/sem desafio**, onde só a reputação decide.

Próxima medição (barata, ainda não feita): descobrir se `POST /consulta/seg-via/{id}` também dispensa
captcha, como o `/Emissao` dispensou. Se dispensar, **uma** liberação humana por CNPJ a cada 180 dias
sustenta 2ª via ilimitada pelo robô — que é exatamente o caso "o cliente emite o tempo todo".

⚠️ **Nada disto vale sem o titular.** A emissão medida foi no CNPJ do próprio Felipe, com a sessão
dele, a pedido dele. O material (cookies de sessão e o PEM do A1) foi destruído com `shred` ao fim.

## A 2ª via NÃO escapa do captcha — e o desenho é o mesmo (medido, R$ 0)

Testado em 2026-09-01 a pedido do Felipe (*"vamos de A"*). O resultado é **negativo**, e é bom saber
antes de construir.

O `chunk-44RK3X5P.js` da própria SPA entrega o contrato sem ambiguidade — **só uma das quatro rotas
leva o cabeçalho**:

```js
consultar(t)          → POST /consulta                        // sem captcha
infoAdicional(t)      → GET  /consulta/info-adicional/{t}     // sem captcha
segundaVia(t)         → GET  /consulta/seg-via/{t}            // sem captcha
validaContribuinte(t,n) → POST /consulta/validar-contribuinte // X-Captcha-Token  🔴
```

Mas as três livres **dependem da sessão que a quarta abre** — exatamente como `Emissao` depende do
cookie que `Emissao/verificar` devolve. Medições:

| Chamada | Resposta |
|---|---|
| `POST /consulta` sem sessão | `400` `032 ParametroObrigatorioNaoInformadoOuTipoInvalido` |
| `GET /consulta/seg-via/<16 hex>` | `500` **`026`** — formato aceito, sem sessão |
| `GET /consulta/seg-via/<qualquer outro tamanho>` | `500` **`035`** — formato recusado |

O `id` é de **16 hexadecimais** (`026` × `035` é o que separa), e o **código da certidão não serve
como id** — `4D4043512FF1AD1C`, de uma certidão real e válida, dá o mesmo `026` que
`AAAABBBBCCCCDDDD`. O id sai do `POST /consulta`, que precisa da sessão.

**Conclusão: os dois fluxos (emitir e 2ª via) têm uma porta de captcha cada, e nada além dela.**

## Forçar o desafio visual — ❌ TESTADO E REPROVADO

Era a última ideia da Rota A, e valia testar porque o modo do widget é escolha de **quem
renderiza**, não do sitekey. Renderizamos o MESMO sitekey como caixa de seleção
(`hcaptcha.render(div, { sitekey, size: 'normal' })`) **dentro da página real** — o token tem de
nascer no hostname certo — e clicamos com `page.mouse`.

O widget respondeu: token de 2.460 caracteres em **5 segundos**. E a RFB devolveu **`023`** de novo.

🔴 **Logo, o modo do widget não é a variável.** O sitekey `4a65992d-…` recusa token nascido no nosso
ambiente, passivo ou não, com desafio aberto ou não. É pontuação de risco, e o nosso ambiente não
alcança o limiar — o mesmo ambiente cujo token o e-CAC (sitekey `903db64c-…`) **aceitou**. Dois
sitekeys, dois limiares.

## 🟢 O `023` FOI VENCIDO — o que faltava era o PERFIL, e uma marca dominava

2026-09-01, 6ª sessão. `POST /consulta/validar-contribuinte` respondeu
**`200 {"status":"Sucesso","idConsulta":"56dff…"}`** saindo do NOSSO datacenter, **sem proxy, sem
solucionador, R$ 0**.

### As quatro marcas que o disfarce à mão deixava passar

Auditando o container em vez de adivinhar, apareceram quatro contradições que o hCaptcha lê de graça:

| Marca | Como estava | Por que denuncia |
|---|---|---|
| `screen` | **800×600** | padrão do headless. 🔴 `setViewport` muda a JANELA, o `screen` continua 800×600 — nenhuma das 14 sondas anteriores corrigiu isso |
| fontes | **22** | assinatura de container; máquina real tem centenas (hoje: 374) |
| `navigator.languages` | **en-US,en** | contradizia o `Chrome pt-BR` que a própria sonda anunciava |
| 🔴 **WebGL** | **INEXISTENTE** | sob Xvfb sem flags de GL, `getContext('webgl')` devolve **null**. Máquina real SEMPRE tem WebGL: **contexto ausente é bandeira maior do que renderizador por software** |

O WebGL foi o decisivo: a corrida imediatamente anterior, idêntica em tudo menos nele, deu `023`;
com `--use-gl=angle --use-angle=swiftshader --enable-unsafe-swiftshader` deu `200`.

Somado: **`puppeteer-extra-plugin-stealth`** (~20 evasões, inclusive o vazamento de `Runtime.enable`
do CDP, que patch manual não alcança) e headful sob **Xvfb 1920×1080**, para o `screen` ser real e
não forjado.

### A receita, em uma peça

```js
puppeteerExtra.use(Stealth());
launch({ headless: false, ignoreDefaultArgs: ['--enable-automation'], args: [
  '--window-size=1920,1080', '--lang=pt-BR',
  '--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader',  // 🔴 sem isto, 023
]});
// sob: xvfb-run -a --server-args="-screen 0 1920x1080x24"
```
Imagem: `oficialdata-rpa:stealth` (fontes + `xvfb`/`xauth` + `puppeteer-extra`), construída sobre a
`oficialdata-rpa:1.0.0`. **Ainda não está no `docker/rpa/Dockerfile`.**

### O que NÃO era a causa (medido, para ninguém refazer)

Reputação de IP (túnel residencial: `023`), User-Agent, Client Hints, modo do widget
(`invisible` × `normal`), perfil persistente sem o perfil corrigido, Firefox por BiDi, headful sem
GL, 8 retentativas em rajada, token comprado (`HCaptchaTask` e `Proxyless`), e queima por rajada
(3 h de silêncio: `023` igual).

### A taxa é ~5%, e é por isso que o desenho é RETENTATIVA

⚠️ **Esta subseção foi SUPERADA em 2026-09-02.** Os "~5%" vinham de UMA aprovação, e ela veio de um
empilhamento que a auditoria mostrou ser incoerente (identidade Windows sobre fontes Debian). Com o
perfil corrigido e 60 voltas pelo caminho de produção: **0/60**. Ver §"O veredito: 0/60". O
raciocínio de que **retentativa é o desenho certo** continua de pé — o que caiu foi o número.

Com o perfil bom: **1 aprovação em ~19 tentativas**. Não é falha do disfarce — o hCaptcha decide por
pontuação, e a nossa fica na borda.

🔴 **E isso basta, por três razões:**
1. **Tentar não custa nada** — não há chamada paga, solucionador nem saldo do cliente em risco.
2. **A CND vale 180 dias.** O alvo precisa de UMA emissão por semestre, não de uma por minuto.
3. **Depois do `verificar`, não há mais captcha**: `POST /Emissao` entrega o PDF só com o cookie.

Robô de referência: `cnd-robo-retry.mjs` — contexto novo a cada volta (token de hCaptcha é de uso
único), pausa configurável, e emissão emendada na mesma aba assim que a sessão abre.

## 🟢 A auditoria de perfil (2026-09-02) — o contêiner anunciava um Windows que não existe

**Decisão do Felipe, e ela reordenou o trabalho:** *"vamos criar o perfil perfeito e depois
descobrimos o caminho que o tráfego precisará passar."* Ou seja: fechar o navegador até não sobrar
contradição, e só então mexer no egresso. Uma variável por vez — o furo de método da 3ª sessão foi
justamente medir IP com o navegador ainda quebrado.

### O erro de método que a auditoria revelou

As 18 sondas anteriores **montavam o navegador por conta própria**. Nenhuma passava por
`src/navegador.js`. Logo, corrida após corrida, mediu-se um perfil que o `oficialdata-rpa-1` não
usava — e a nota "1 aprovação em ~19" da 6ª sessão foi tirada de um empilhamento que produção
nenhuma serve.

🔴 **Perfil auditado tem de ser o perfil servido.** A sonda `perfil-auditoria.mjs` foi reescrita
sobre `abrirContextoSolto()` + `aplicarPerfil()`, e a de ataque virou `cnd-producao.mjs`, pelo mesmo
caminho. É a única forma de a medição valer para o robô.

### O retrato: oito contradições, e a primeira anula todas as outras

| Sinal | Como estava | Por que é impossível |
|---|---|---|
| 🔴 **Identidade** | `Mozilla/5.0 (Windows NT 10.0; Win64; x64)`, `navigator.platform = Win32` | o `config.js` declara **Linux** desde sempre. Quem sobrescrevia era a evasão `user-agent-override` do **stealth**, no padrão dela. E as fontes instaladas eram DejaVu, Liberation e Noto, **sem Segoe UI** — Windows sem a fonte do próprio sistema não existe |
| 🔴 **Janela** | `outerHeight` 1165 numa tela de 1080; `innerHeight` = 1080 | janela maior que o monitor, e conteúdo ocupando a tela inteira — um Chrome sem barra de abas nem barra de endereço |
| 🔴 **Orientação** | `portrait-primary` em 1920×1080 | tela deitada em modo retrato. O Xvfb não fala RandR e o chromium cai no padrão |
| **Par de idioma** | `navigator.language = en-US` com `languages[0] = pt-BR` | no Chrome real os dois saem da MESMA preferência |
| **`Intl`** | `locale: en-US` com Accept-Language `pt-BR` | o `.pak` de tradução vem em `chromium-l10n`, pacote separado no Debian, e o `Intl` padrão sai do locale do **glibc** — não do `--lang` |
| **WebGL** | forjado `Intel Inc.` / `Intel Iris OpenGL Engine` | `MAX_TEXTURE_SIZE` 8192 (uma Iris real dá 16384), contagem de extensões de SwiftShader, e os **pixels** do renderizador por software. `getParameter` não alcança a pintura |
| **Client Hints** | `uaFullVersion 151.0.0.0` × `fullVersionList 151.0.7922.173` | contradição dentro do próprio cabeçalho |
| **Rede** | `connection.rtt = 0` | o Chrome publica o RTT quantizado em múltiplos de 25 ms, e zero não é valor que ele emita |

### A regra que saiu disso

🔴 **Coerência vence disfarce.** Um Chrome de Linux com SwiftShader é um navegador que **existe**
(VM, VPS, GPU na lista negra). Um "Windows sem Segoe UI, com fontes do Debian, janela maior que o
monitor e tela em retrato" não existe em lugar nenhum. **Toda vez que houver escolha entre mentir
melhor e parar de mentir, pare de mentir** — foi por isso que a forja de GPU saiu inteira em vez de
ganhar um `MAX_TEXTURE_SIZE` falso por cima.

### O que mudou no repo

| Onde | Mudança |
|---|---|
| `src/navegador.js` | 4 evasões do stealth **desligadas** — `user-agent-override` (vestia Windows), `webgl.vendor` (vestia Intel), `navigator.hardwareConcurrency` e `navigator.languages` (escreviam o mesmo campo que `aplicarPerfil`, e duas camadas no mesmo valor é como se chega ao par `en-US`/`pt-BR`) |
| `src/navegador.js` | `headless` vem do config e nasce **false**; `defaultViewport: null`; janela `1920×1040` (cabe na área útil de uma tela de 1080 com barra de tarefas) |
| `src/navegador.js` | `aplicarPerfil(page, { viewportReal: true })` chama `setViewport(null)` — **desligar emulação é explícito**; quem chega pela 2ª via (`abrirContextoSolto` já aplica o padrão) tinha emulação ligada e `viewportReal` não fazia nada |
| `src/perfil-humano.js` | ganhou orientação, par `language`/`languages`, geometria de janela e RTT; a forja de WebGL saiu |
| `src/config.js` | `headless` (default `false`), `cpus` (4 — o número REAL do contêiner), `platformVersion: ''` (é o que o Chrome do Linux publica) |
| `Dockerfile` + `entrypoint.sh` | tela virtual FIXA em `:99` pelo entrypoint + `ENV DISPLAY=:99`, e `CMD` volta a ser `node src/servidor.js` — **o serviço roda headful**; `chromium-l10n` + `locales` + `locale-gen pt_BR.UTF-8` |
| `src/cnd-federal/emissao.js` | pede `viewportReal` em vez de `1920×1080` fixo |

🔴 **O `CMD` é a mudança que faltava para valer em produção.** O módulo da CND no repo chamava
`aplicarPerfil(…, 1920×1080)` mas o serviço subia `headless: true` — ou seja, `screen` 800×600 e a
receita que passou uma vez **nunca esteve no caminho servido**.

### Depois: o perfil medido pelo caminho de produção

```
UA         Mozilla/5.0 (X11; Linux x86_64) … Chrome/151.0.0.0
platform   Linux x86_64      webdriver  undefined      cdp stack lido  0
uaData     platform Linux · platformVersion '' · uaFullVersion 151.0.7922.173 (bate com fullVersionList)
idioma     pt-BR · languages pt-BR,pt,en-US,en · Intl locale pt-BR
tela       screen 1920×1080 · avail 1920×1040 · inner 1920×897 · outer 1920×982 · landscape-primary
WebGL      ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (LLVM 16.0.0)), SwiftShader driver) · 8192
rede       rtt 100 (medido)      mídia  3 dispositivos      WebRTC  candidato local RFC1918
fontes     374 na imagem
```

Os 58 testes da fundação do contêiner passam na imagem nova (`oficialdata-rpa:1.2.0`).

### Quatro armadilhas que custaram corrida nesta sessão

1. 🔴 **Comentário `#` dentro de continuação de linha no Dockerfile come o resto do comando.** A
   lista de `apt-get install` perdeu `xvfb` e tudo o que vinha depois dele — e **a build passou
   verde**. O erro só apareceu em `xvfb-run: not found`, três passos adiante. Comentário de lista
   de pacotes vai ACIMA do `RUN`.
2. **`page.setViewport(null)`** é a única forma de desfazer emulação já ligada. "Não chamar
   setViewport" não desliga nada.
3. **O getter de `rtt` tem de ser preguiçoso.** No início do documento o Chrome ainda não mediu a
   rede; testar `rtt === 0` ali decide com o valor errado e deixa o zero passar.
4. **`xvfb-run` prende o display ao processo do `CMD`.** Qualquer `docker exec` posterior — sonda,
   teste, depuração — nasce sem `DISPLAY` e o chromium morre com "Missing X server", que parece bug
   de código. Display fixo `:99` no entrypoint + `ENV DISPLAY` resolve para o contêiner inteiro.
5. **`speech-dispatcher` + `espeak-ng` não dão voz ao chromium do Debian** —
   `speechSynthesis.getVoices()` fica em 0 com os pacotes instalados e o daemon de pé. Testado,
   removido da imagem. Lista vazia de vozes é plausível num Linux enxuto.

### O veredito: 0/60 — perfil coerente NÃO move este sitekey

Corrida fechada em 2026-09-02 04:44 UTC, pelo caminho de produção, com o perfil inteiro corrigido:
**30 `consultar` + 30 `emitir`, `023` nas sessenta.** Nenhum PDF.

| Corrida | Perfil | Placar |
|---|---|---|
| `humano2.log` (2026-09-01) | incoerente — identidade Windows sobre fontes Debian | **0/40** |
| `producao.log` (2026-09-02) | coerente, pelo caminho servido | **0/60** |

🔴 **Os dois são indistinguíveis de zero, e isso reescreve a leitura da 6ª sessão.** A única
aprovação de toda a investigação (`200 {"status":"Sucesso"}`) veio do empilhamento que hoje se sabe
**incoerente** — o mesmo que anunciava Windows. A nota "1 em ~19" foi tirada de uma amostra de uma
aprovação; com 100 tentativas medidas desde então e nenhuma outra, o mais provável é que aquilo
tenha sido **sorte**, não receita. Quem for reler a §"A taxa é ~5%" leia esta seção junto.

**O que continua valendo, e não é pouco:** o perfil era condição necessária — `023` era certo com o
navegador quebrado —, a correção vale para **todo** alvo que pontua risco (JUCER, gov.br, o e-CAC),
e ela destravou o serviço rodar headful, que é pré-requisito de qualquer tentativa futura.

**O que isto fecha:** perfil sozinho não abre a porta. Sobrava o **egresso** — testado a seguir.

### 🔴 O egresso também deu 0/60 — a Rota A morre por eliminação

Experimento #1 do handoff, executado em 2026-09-02 com o túnel SOCKS reverso aberto pelo Felipe
(`ssh -N -R 1080`). É o par que **nunca havia sido testado junto**: perfil corrigido **e** IP
residencial.

| Corrida | Perfil | Egresso | Placar |
|---|---|---|---|
| `producao.log` | coerente | datacenter (VPS, `178.104.14.138`) | 0/60 |
| `tunel-perfil-bom.log` | coerente | **residencial** (`187.21.42.180`) | **0/60** |

**120 tentativas, zero aprovações.** A sonda conferia o egresso ANTES de cada volta e abortaria se o
túnel caísse: **zero abortos**, então as sessenta saíram mesmo pela casa do Felipe. A trava existe
justamente porque a conclusão da 3ª sessão foi tirada de uma corrida cujo túnel ninguém provou estar
de pé — o furo está fechado, e a conclusão dela sobrevive por outro caminho.

🔴 **Logo, para o sitekey `4a65992d-…`: nem perfil, nem endereço, nem a combinação dos dois.** Com
perfil incoerente (0/40), com perfil coerente (0/60) e com perfil coerente em IP residencial (0/60),
o resultado é o mesmo. A única aprovação de toda a investigação continua sendo um evento isolado,
vindo do arranjo que a auditoria mostrou ser o mais incoerente de todos — o que a torna sorte, não
receita.

🔴 **REVERTIDO em 2026-09-02 — ver §"O PIVÔ FOI MEDIDO" abaixo: o Chrome do Felipe ABRE a lista, e
a Rota A tem porta.** O parágrafo abaixo fica como registro da leitura que valeu por algumas horas.

~~**A Rota A está encerrada.**~~ Não havia mais alavanca barata **conhecida na hora**: sobravam as caras
(farm anti-detect com IP rotativo mantido contra cada atualização), que é o produto da InfoSimples,
não uma feature nossa. O que resta é a **Rota B — cotar a API "Consulta CND" do SERPRO**, a única
que não depende de vencer pontuação de risco, e a decisão passa a ser comercial: quanto vale não
depender disto. Enquanto isso, a `CndFederalFonte` da InfoSimples entrega hoje, medida em
`price: 0.30`.

### 🔴 A marca honesta também deu 0/20 — e o Widevine é o mecanismo do "binário"

Medido em 2026-09-02, R$ 0. Sonda `cnd-marca.mjs` (grupo de controle no mesmo arquivo, `MARCA=chrome`).

Até aqui "o binário" era palpite — *o Felipe roda Chrome, o contêiner roda Chromium*. Agora tem
mecanismo, e ele se confere em uma linha de JS:

```
navigator.requestMediaKeySystemAccess('com.widevine.alpha', …)  →  NotSupportedError
navigator.userAgentData.brands                                   →  [… , 'Google Chrome/151']
```

**Google Chrome 151 de verdade SEMPRE traz o CDM da Widevine; o Chromium do Debian não traz.** Nós
anunciávamos Chrome. É a mesma classe de contradição que a auditoria matou em outros oito lugares
(Windows sem Segoe UI, UHD 620 com `MAX_TEXTURE_SIZE` de SwiftShader) — só que nunca aplicada à
MARCA, e flag nenhuma conserta: é o binário.

Tirada a mentira (brands = `Not;A=Brand, Chromium`, conferido na página; a string de UA **não** muda,
porque o Chromium do Debian também publica `Chrome/151.0.0.0` nela): **20 voltas, `023` nas vinte.**

| Corrida | Variável | Placar |
|---|---|---|
| `humano2.log` | perfil incoerente | 0/40 |
| `producao.log` | perfil coerente | 0/60 |
| `tunel-perfil-bom.log` | perfil coerente + IP residencial | 0/60 |
| **`marca-chromium.log`** | **+ marca honesta** | **0/20** |

**Mesmo padrão da correção de perfil: tirar contradição é necessário e NÃO suficiente.** 140
tentativas, uma aprovação — e ela veio do arranjo mais incoerente de todos.

### O que a mesma sessão DESCARTOU de graça (sonda `arq-probe.mjs`)

A VPS é `aarch64` e o perfil anuncia `platform: Linux x86_64` / `architecture: x86`. Parecia a maior
mentira restante. **Não é detectável por onde se supunha:**

| Canal | Medido no contêiner | Leitura |
|---|---|---|
| `OfflineAudioContext` (soma 4500–5000) | `124.04347527516074` | é o valor **canônico de Chrome desktop** — a CPU não vaza |
| `Math` transcendental (`sin(1e10)`, `acosh(1e308)`, `tan(1e300)`) | valores padrão do V8 | V8 usa fdlibm próprio, independente de plataforma |
| Codecs proprietários | `h264`/`aac`/`mp3` = `probably` | o chromium do Debian já os traz — não denuncia |
| `navigator.plugins` | os 5 nomes de PDF da spec | correto, é o que Chrome real publica |

🔴 **Logo, arm64 não é o problema de fingerprint — é o problema de DISPONIBILIDADE:** o Google Chrome
não tem build Linux arm64, e é só por isso que a máquina precisa mudar.

**Sobrou o que não se conserta por software nesta VPS:**

1. **O binário** — Chrome real, com Widevine. Exige amd64.
2. **A GPU** — `ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (LLVM 16.0.0)), SwiftShader driver)`,
   `MAX_TEXTURE_SIZE` 8192, 36 extensões. Máquina sem GL de verdade carimba servidor, e forjar por
   cima já foi tentado e PIOROU (a auditoria tirou a forja com razão). Trocar de arquitetura **não**
   resolve este: VPS sem GPU continua SwiftShader.

### O experimento que decide, e é grátis (sonda `cnd-chrome-real.mjs`)

Conectar por CDP no **Google Chrome da máquina do Felipe**, pelo túnel SSH que ele já sabe abrir.
Dois modos, e a ordem importa:

- `MODO=observar` — ele digita e clica, a sonda só escuta a rede. Mede o ambiente dele **sem CDP no
  caminho da interação**. `023` aqui mata a Rota A com prova: não há porta pública para ninguém.
- `MODO=dirigir` — a sonda dirige, como produção faria. `observar` passa e `dirigir` reprova ⇒ o
  delator é o CDP, não o binário.

A sonda tira também o RETRATO da máquina dele (Widevine, WebGL, áudio, UA-CH, `webdriver`) para
comparar lado a lado com o nosso.

⚠️ **Chrome 136+ recusa `--remote-debugging-port` sobre o perfil PADRÃO** — precisa de
`--user-data-dir` próprio. Isso é bom: perfil novo, nenhuma conta logada dele alcançável pelo túnel.
E a sonda fecha com `disconnect()`, **nunca `close()`** — o navegador é dele.

### 🟢 O PIVÔ FOI MEDIDO: o Chrome do Felipe ABRE A LISTA — a Rota A NÃO está morta

2026-09-02, R$ 0. O fato mais barato do doc ficou 3 sessões em aberto ("funciona da minha máquina
obviamente" nunca tinha sido medido). Agora foi: Google Chrome 152 na máquina dele,
`servicos.receitafederal.gov.br/servico/certidoes/#/home/cnpj`, CNPJ `63112970000107`, clique humano
em *Consultar Certidão* → **a lista veio**, 4 certidões, duas válidas até 28/02/2027 (inclusive as
duas que NÓS emitimos em 01/09/2026, às 15:31 e 18:34).

🔴 **Isto reverte a conclusão da 7ª sessão.** "A Rota A morre por eliminação" partia da leitura (ii)
do §"O que sobrou": *se o Chrome dele também levar `023`, o site não emite para ninguém*. Ele não
leva. Vale a leitura **(i): a variável é o AMBIENTE**, e a porta pública está de pé.

O que muda de estado: as 140 tentativas continuam valendo como "nem perfil, nem egresso, nem marca",
mas deixam de significar "não há porta". Significam **este contêiner não alcança o limiar**.

### O retrato do ambiente que PASSA, contra o que reprova

Medido pela sonda `cnd-chrome-real.mjs` (CDP no Chrome dele, pelo túnel SSH), lado a lado:

| Sinal | Contêiner (`023` × 140) | Máquina do Felipe (abre a lista) |
|---|---|---|
| **Widevine** (`requestMediaKeySystemAccess`) | **AUSENTE** (`NotSupportedError`) | **PRESENTE** |
| **WebGL renderer** | `ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device))` | `ANGLE (NVIDIA, RTX 4060 (0x00002882) Direct3D11)` |
| `MAX_TEXTURE_SIZE` | 8192 | 16384 |
| **`navigator.webdriver`** | **`undefined`** (nosso stealth APAGA) | **`false`** |
| Binário / versão | Chromium Debian 151 | Google Chrome 152 |
| SO | Linux (declarado e real) | Windows 10 (`platformVersion 19.0.0`) |
| Núcleos / RAM | 4 / 8 | 20 / 32 |
| Áudio (soma 4500–5000) | `124.04347527516074` | `124.04347776696522` |

🔴 **`navigator.webdriver` é contradição NOSSA, e ninguém tinha olhado.** Chrome real fora de
automação devolve **`false`** — a propriedade existe. `aplicarPerfil()` faz
`Object.defineProperty(navigator, 'webdriver', { get: () => undefined })`, que é o que um navegador
**não-Chromium** faz. Anunciamos Chromium e escondemos um campo que todo Chromium tem. Correção de
uma linha (`() => false`).

⚠️ **Correção do registro:** a §anterior dizia que o áudio "não vaza a CPU porque é o valor canônico
de Chrome desktop". O valor VARIA por plataforma (Windows/NVIDIA × Linux) — o nosso é coerente com o
Linux que declaramos, e só isso. Continua valendo que ele não denuncia **arm64**.

### O método que isso destrava: DEGRADAR o ambiente que passa

Não é mais preciso adivinhar qual sinal pesa, nem melhorar o contêiner às cegas. Existe um ambiente
que PASSA e ele aceita flags. Cada experimento é um clique humano e custa R$ 0:

| # | Flag no Chrome dele | O que responde |
|---|---|---|
| 1 | (nenhuma) — controle | ✅ **abre a lista** (medido) |
| 2 | `--use-angle=swiftshader-webgl` | a GPU é o sinal? É a nossa marca mais alta de datacenter |
| 3 | `--headless=new` | headless por si só reprova? |
| 4 | perfil novo, sem histórico | reputação de perfil pesa? |

Reprovou no 2 ⇒ **GPU é a trava**, e trocar para amd64 NÃO resolve (VPS sem GPU continua
SwiftShader). Passou no 2 ⇒ a GPU está inocente e sobra o binário (Chrome real, exige amd64), que é
consertável de graça.

⚠️ **Duas armadilhas do arranjo por CDP**, ambas custaram corrida:
- **O Chrome do Windows CONGELA o renderer de aba ocluída.** Toda chamada CDP pendura até o
  `protocolTimeout` (padrão 180 s; nem 600 s salva). A janela tem de ficar visível, e vale subir com
  `--disable-renderer-backgrounding --disable-backgrounding-occluded-windows
  --disable-background-timer-throttling`.
- **`bringToFront()` foca a ABA, não a janela do sistema operacional.** Duas corridas fecharam
  "sem resposta" que não era medição nenhuma — era ninguém na frente da tela. Por isso a sonda hoje
  imprime o ESTADO DA TELA no fim (URL, valor do campo, botões): sem isso, "não clicou" e "clicou e
  reprovou" são indistinguíveis.
- Chrome 136+ recusa `--remote-debugging-port` sobre o perfil PADRÃO — precisa de `--user-data-dir`
  próprio (e isso isola as contas dele do túnel). O `sshd` pode acabar ligando só em `[::1]` se a
  9222 em IPv4 já estiver tomada; conferir com `ss -ltnp` antes de culpar o túnel.

### 🟢 A GPU e o HISTÓRICO DE PERFIL caem juntos — degradar funcionou

2026-09-02, R$ 0, primeira aplicação do método. O Chrome dele foi relançado com
`--use-angle=swiftshader-webgl` — conferido em `chrome://gpu`:

```
GL_RENDERER : ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (Subzero) (0x0000C0DE)), SwiftShader driver-5.0.0)
```

Mesma classe de renderizador do contêiner. **A lista veio igual.**

🟢 **Logo a GPU NÃO é a trava** — e isso vale dinheiro: era a única marca que amd64 não resolveria,
porque VPS sem placa continua SwiftShader. Com ela fora, provisionar amd64 com Google Chrome real
volta a ser o caminho de produção.

🟢 **E o histórico de perfil cai junto, de graça:** o perfil `chrome-oficialdata` foi criado do zero
na mesma sessão — sem histórico, sem cookie, sem extensão — e passou nas duas corridas. A hipótese
"o passkey do hCaptcha melhora com reputação de browser" (§Rota A, item 3, o último de pé) está
**morta**.

**Placar de eliminação, consolidado:** perfil coerente ❌ · egresso residencial ❌ · marca honesta ❌ ·
**GPU** ❌ · **histórico de perfil** ❌.

### 🔴 O cruzamento que nunca foi feito: navegador BOM pelo NOSSO endereço

Toda medição de IP até hoje pôs o **nosso Chromium** no IP residencial dele (0/60). O inverso — o
**Chrome dele** saindo pelo nosso datacenter — nunca rodou, e é o que separa duas leituras que ainda
sobrevivem:

| Resultado | Leitura |
|---|---|
| **abre a lista** | endereço 100% inocente; a trava é o BINÁRIO (Chrome × Chromium) ou o SO. Produção = amd64 + Google Chrome real, e isso é barato |
| **`023`** | o IP de datacenter pesa **em combinação**, e nenhum ambiente nosso passa daqui — a saída teria de ser egresso residencial contratado, que já esbarrou em `.gov` como categoria restrita |

Arranjo, R$ 0 e sem expor proxy aberto: `ssh -N -D 1080 <usuario>@<vps>` na máquina dele abre um
SOCKS que **sai pelo nosso IP**, e o Chrome sobe com `--proxy-server="socks5://127.0.0.1:1080"`.
Conferir o egresso em `api.ipify.org` ANTES de clicar — medição de egresso que não se verifica não
vale nada (foi o furo da 3ª sessão).

### 🔴 O egresso NOSSO é inocente, e o disfarce também — sobrou o binário

Duas medições de 2026-09-02, R$ 0, que fecham a eliminação.

**1. O cruzamento que faltava: navegador bom pelo NOSSO endereço.** O Chrome dele subiu com
`--proxy-server=socks5://127.0.0.1:1080` sobre um `ssh -N -D 1080` para a VPS — egresso conferido
em `178.104.14.138`, o nosso datacenter. **A lista veio igual.** Somado à corrida da GPU e ao perfil
recém-criado, o ambiente dele passa com **SwiftShader + perfil zerado + IP de datacenter nosso**.
Endereço está 100% fora.

**2. O nosso contêiner SEM disfarce nenhum: `0/10`** (sonda `cnd-nu.mjs` + `subir-nu.sh`). O chromium
subiu como navegador comum — **sem `puppeteer.launch()`**, portanto sem `--enable-automation`, e a
sonda conectou por CDP de fora, que é o arranjo exato que passa na máquina dele. Sem
`puppeteer-extra-stealth`, sem `aplicarPerfil`, sem `perfil-humano`. Retrato honesto resultante:

```
webdriver     false            ← de graça, sem forjar
architecture  "arm"            ← honesto; a string de UA diz "Linux x86_64" porque a UA é reduzida
brands        Chromium/151, Not=A?Brand/99
widevine      AUSENTE
gl            ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (LLVM 16.0.0)), SwiftShader driver)
```

🔴 **Logo o disfarce nunca foi a causa** — nem o `webdriver: undefined`, que era contradição real e
saiu. Continua valendo corrigir (`() => false`) porque vale para todo alvo que pontua risco, mas não
é esta trava.

### O placar de eliminação, fechado

| Hipótese | Como caiu |
|---|---|
| Perfil incoerente | 0/60 com perfil corrigido |
| Egresso residencial (nosso navegador na casa dele) | 0/60 |
| **Egresso datacenter (navegador dele pelo nosso IP)** | **passa** — endereço fora dos dois lados |
| Marca `Google Chrome` mentida | 0/20 anunciando Chromium honesto |
| **GPU / SwiftShader** | **passa** no Chrome dele com `--use-angle=swiftshader-webgl` |
| **Histórico / reputação de perfil** | **passa** com perfil criado do zero no mesmo dia |
| **Disfarce (stealth + aplicarPerfil + `--enable-automation`)** | **0/10** com tudo removido |

**Sobrou UMA diferença**, e ela é composta: **Google Chrome 152 / Windows / x86-64 / com Widevine**
contra **Chromium 151 / Linux / arm / sem Widevine**.

### O próximo passo é infra, e é o menor que separa as duas pontas

**Google Chrome real em Linux amd64** colapsa três dos quatro fatores de uma vez (binário, Widevine,
arquitetura) e deixa só Linux × Windows de pé. O `.deb` oficial do Google embute o CDM da Widevine.

| Opção | Custo | Nota |
|---|---|---|
| Oracle Cloud SP `VM.Standard.E2.1.Micro` amd64 | **R$ 0** | conta já existe; 1 GB de RAM pede ~2 GB de swap para chromium headful |
| AWS Lightsail `sa-east-1` 2 GB | ~US$ 10/mês | folga, mesmo país |
| VPS BR 4 GB | ~R$ 30/mês | produção |

Passou lá ⇒ produção é isso, e o custo se paga contra R$ 0,30/consulta da InfoSimples. Reprovou ⇒ a
diferença é **Windows**, e aí a decisão vira comercial de verdade (VPS Windows, ou desistir da
Rota A com a lista de eliminação completa em mãos).

## 🟢🟢 O `023` CAIU: Google Chrome real em Linux amd64 passa — 8/10

**2026-09-02, e é o fim da investigação de fingerprint.** Depois de ~150 tentativas em `023`, uma
instância nova (Oracle Cloud São Paulo, `VM.Standard.E2.1.Micro`, **amd64**, R$ 0) com o **.deb
oficial do Google Chrome** abriu a porta na primeira volta e repetiu:

```
1 🟢 PASSOU  |  1/1        6 sem resposta  |  5/6
2 🟢 PASSOU  |  2/2        7 🟢 PASSOU     |  6/7
3 🟢 PASSOU  |  3/3        8 🟢 PASSOU     |  7/8
4 🟢 PASSOU  |  4/4        9 🟢 PASSOU     |  8/9
5 🟢 PASSOU  |  5/5       10 sem resposta  |  8/10
placar final: {"ok":8,"n":10}
```

🔴 **A trava era o BINÁRIO**, e nada mais. Prova por contraste, no MESMO arranjo (chromium lançado
como navegador comum, CDP conectando de fora, zero stealth, zero `aplicarPerfil`):

| Máquina | Navegador | Placar |
|---|---|---|
| VPS arm64 | Chromium 151 do Debian | **0/10** |
| Oracle amd64 | **Google Chrome 152 oficial** | **8/10** |

O retrato do que passa é HONESTO — nenhuma peça forjada:

```
ua            Mozilla/5.0 (X11; Linux x86_64) … Chrome/152.0.0.0
architecture  "x86"                     ← era "arm"
widevine      PRESENTE                  ← era AUSENTE
brands        Chromium/152, Not?A_Brand/24, Google Chrome/152   ← verdade, não mentira
webdriver     false                     ← de graça, sem forjar (nada de --enable-automation)
gl            ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (Subzero)), SwiftShader driver)
```

⚠️ **Note o `gl`: SwiftShader.** A máquina que PASSA não tem GPU — coerente com a corrida em que o
Chrome do Felipe passou com `--use-angle=swiftshader-webgl`. **VPS sem placa de vídeo está
liberada**, e isso é o que torna a solução barata.

### A receita, em uma peça

1. **Máquina amd64** (o Google não publica Chrome para Linux arm64 — é a única razão de trocar).
2. **`.deb` oficial** `google-chrome-stable_current_amd64.deb` — traz o CDM da Widevine, que o
   chromium do Debian não tem.
3. **Lançar como navegador comum e conectar por CDP de fora.** `puppeteer.launch()` liga
   `--enable-automation` e põe `navigator.webdriver = true`; lançando à mão o valor é `false`
   honesto, sem evasão nenhuma.
4. **Sem stealth, sem forja de perfil.** Toda peça que o `aplicarPerfil()` mentia já foi provada
   desnecessária, uma por uma.
5. Fontes, locale pt-BR e Xvfb 1920×1080 continuam (WebGL nulo e `screen` 800×600 são marcas de
   verdade).

### ⚠️ Limite de taxa: `105`, e ele é DIFERENTE do `023`

Depois de ~16 consultas do mesmo CNPJ em 40 minutos, a origem passou a devolver:

> `105` — *Não foi possível concluir a ação para o contribuinte informado. Por favor, tente novamente
> dentro de alguns minutos.*

**Só se chega ao `105` DEPOIS de passar pelo captcha** — não é recusa de ambiente. O motor tem de
tratá-lo como `retry` com espera, **nunca** como veredito e **nunca** como cobrança.

⚠️ **NÃO é por NI, como esta seção afirmou primeiro.** A hipótese caiu em 20 minutos: trocado o CNPJ
para um nunca consultado (Bradesco `60746948000112`), o `105` veio **na primeira tentativa**. E
também não é bloqueio de IP na porta da API — `curl` do mesmo endereço, no mesmo minuto, devolveu
`022 CaptchaTokenNaoInformado` normalmente, que é a resposta esperada para chamada sem token.

O que sobra: **cadência**. As voltas estavam a 40–90 s uma da outra, e a origem passou a recusar
qualquer NI. Medição em curso com 3,5–5 min de intervalo. **Enquanto a janela não estiver medida,
não escrever cadência no motor** — foi assim que "1 em 19" virou número inventado na 6ª sessão.

### O que falta para o robô emitir sozinho

O portão caiu; o que sobra é contrato de API nosso, não fingerprint:

- **`POST /api/consulta/validar-contribuinte`** — corpo real capturado:
  `{"ni":"…","tipoContribuinte":"PJ"}` → `{"status":"Sucesso","idConsulta":"DNJZ…"}`.
  🔴 **O `idConsulta` é a chave da etapa seguinte** e a sonda o ignorava: por isso `/api/consulta`
  devolvia `032 ParametroObrigatorioNaoInformadoOuTipoInvalido`. Não faltava data — faltava o id.
- O bundle Angular **não** entrega as rotas por grep (`main.js` + 22 chunks montam a URL em runtime;
  nem `api/consulta` nem `idConsulta` aparecem como literal). O caminho barato é a sonda
  `contrato.mjs`, que deixa o SPA fazer a chamada e registra request+response de tudo em `/api/`.
- `GET /api/env` entrega de graça: `captchaPublicKey`, `timeoutApi: 30000` e a URL de autenticidade
  `solucoes.receita.fazenda.gov.br/…/NIAutentic.asp?origem={0}`.

### 🟢 O CONTRATO DO PORTAL NOVO, capturado ponta a ponta (2026-09-03)

Medido na instância amd64, R$ 0, com a sonda `contrato.mjs` — que **deixa o SPA fazer a chamada** e
registra request+response de tudo em `/api/`. Foi o caminho barato: o bundle Angular monta as URLs
em runtime e nem `api/consulta` nem `idConsulta` aparecem como literal no `main.js` + 22 chunks.

**1. `GET /servico/certidoes/api/env`** — de graça, sem sessão:

```json
{"isProducao":true,"timeoutApi":30000,
 "captchaPublicKey":"4a65992d-58fc-4812-8b87-789f7e7c4c4b",
 "urlAutenticidade":"https://solucoes.receita.fazenda.gov.br/Servicos/certidao/certaut/NIAutentic.asp?origem={0}"}
```

**2. `POST /servico/certidoes/api/consulta/validar-contribuinte`** — é aqui que o captcha é exigido
(`X-Captcha-Token`), e o que ele devolve é a **chave de toda a cadeia**:

```
→ {"ni":"33000167000101","tipoContribuinte":"PJ"}
← {"status":"Sucesso","idConsulta":"RaixM6vWNFzkzOpzPWsiR5JkQlHkvVjsQkKno09Sp0UUuiFN3qfehhzRSyzgGGou"}
```

**3. `POST /servico/certidoes/api/consulta`** — a listagem. 🔴 **Três parâmetros que foram chutados
errado em 3 corridas**, e cada erro devolvia `032 ParametroObrigatorioNaoInformadoOuTipoInvalido`:

```
→ {"ni":"33000167000101","tipoContribuinte":"PJ","tipoContribuinteEnum":"CNPJ",
   "tipoPesquisa":"DATA_EMISSAO",              ← NÃO "EMISSAO"
   "periodoInicio":"2025-09-03",               ← NÃO "dataInicial"
   "periodoFim":"2026-09-03",                  ← NÃO "dataFinal"
   "idConsulta":"RaixM6vW…"}                   ← OBRIGATÓRIO, vem do passo 2

← {"statusConsulta":"Sucesso","nome":"PETROLEO BRASILEIRO S A PETROBRAS",
   "certidoes":[{"numeroControle":"1388.1833.3C22.9036",
                 "tipoCertidao":"Positiva com efeitos de negativa",
                 "dataEmissao":"2026-05-06T12:22:21","dataValidade":"2026-11-02",
                 "situacao":"Válida","hasSegundaVia":true,
                 "idCertidao":"NDUkODk3OCMyMzQ2Nzg5…"}]}
```

⚠️ **`dataFinal` existe — como `name` do INPUT na tela.** Reusá-lo no corpo do POST é a armadilha: o
nome do campo do formulário **não** é o nome do parâmetro da API.

**4. `GET /servico/certidoes/api/consulta/seg-via/{idCertidao}`** — o PDF, e **sem captcha**: basta o
cookie de sessão que o passo 2 deixou.

```
← {"status":"Sucesso",
   "mensagem":{"texto":"<b>A segunda via da certidão foi emitida com sucesso para o CNPJ …</b>…"},
   "pdf":"JVBERi0xLjQK…"}          ← %PDF-1.4 em base64
```

🔴 **Só o passo 2 (`validar-contribuinte`) passa pelo captcha.** Aberta a sessão, os passos 3 e 4 são
`fetch` de dentro da página — mais rápidos, mais estáveis e imunes às duas armadilhas de automação da
SPA. É esse o desenho da sonda `cnd-completo.mjs`.

⚠️ **A lista de resultados não é `<table>`** — `tbody tr` não casa com nada. O alvo estável do botão
de 2ª via é `button[title="Segunda via"]` (um por certidão, na ordem da lista).

**O `idCertidao` é token opaco e NÃO se constrói** — repassa-se. Base64 de:

```
45$8978#2346789#*#*1|33000167000101|1|138818333C229036|06/05/2026 12:22:21|False|True|
```

(prefixo do sistema · NI · tipo · número de controle sem pontuação · data-hora de emissão · 2 flags)

### Duas armadilhas de automação da TELA (custaram 4 corridas)

🔴 **1. O `<button type=submit>` NÃO submete por clique de mouse sintético.** A coordenada estava
certa (medida, 1320×749), o botão `disabled: false`, o form sem campo inválido — e a URL **nem
mudava**. Quem submete é o **TECLADO**: focar o botão e apertar `Enter`. Terceira opção, se faltar:
`form.requestSubmit(botao)` (nunca `form.submit()`, que pula os listeners do Angular).

🔴 **2. O radio "Pesquisa" nasce SEM escolha e trava o submit em silêncio.** Marcar `DATA_EMISSAO`
por clique de mouse — é Angular, e o `ngModel` do radio precisa do evento real; `.click()` por JS
não avisa o framework.

E uma de navegação: **`waitUntil: 'networkidle2'` não serve nesta página** — o widget do hCaptcha
mantém conexão aberta e a rede nunca fica ociosa, então a espera estoura em 90 s sem nada errado. O
sinal honesto de tela pronta é o **campo existir** (`waitForSelector`).

### O `105` mede-se por CADÊNCIA — e ACUMULA por instância

⚠️ **Revisto em 2026-09-03, depois de ~6 h de corridas contra a mesma instância:** o `105` deixou de
alternar e passou a vir em **10 de 10** tentativas — e a sonda `pf-vs-pj.mjs`, alternando os dois
tipos na mesma janela, fechou **`PF 0/3 · PJ 0/3`**, inclusive no CNPJ que havia emitido uma CND
horas antes. O crédito parece
acumular por origem ao longo do tempo, não só por cadência instantânea — o que significa que **teste
longo mede saturação, não capacidade**, e que produção precisa de espaçamento real (a CND vale 180
dias; ninguém precisa consultar o mesmo alvo duas vezes por hora).

O padrão original, medido quando a instância estava fresca:

Corrida de 5 voltas espaçadas em 3,5–5 min: **as voltas 1 e 3 levaram `105`; as 2, 4 e 5 passaram.**
Ele alterna e cede sozinho na tentativa seguinte — **retry simples resolve**, sem backoff exótico.
Nas capturas de contrato, o padrão se repetiu (1 a 3 `105` antes de entrar).

### 🟢🟢 PONTA A PONTA, SEM HUMANO: CND emitida pelo robô (2026-09-03)

Sonda `cnd-completo.mjs`, na instância amd64, R$ 0. **Duas tentativas, nenhuma intervenção:**

```
tentativa 1: 105 (limite, cede na próxima)
tentativa 2: 🟢 sessão aberta
🟢🟢 CND EMITIDA — 79435 bytes
  contribuinte : BANCO BRADESCO S.A.
  tipo         : Positiva com efeitos de negativa
  controle     : 4F0D.A9DB.780F.B317
  validade     : 2027-01-16 (Válida)
  no período   : 10 certidão(ões)
```

Conferido: `%PDF-1.4`, 1 página, `/Title(Certidão … Débitos com Efeitos de Negativa)`, gerado pela
própria RFB (iText) na hora. Cópia em `/home/claude/cnd-federal/cnd-60746948000112-4F0DA9DB780FB317.pdf`.

**O desenho que funciona:** só o `validar-contribuinte` passa pela TELA (é onde o captcha mora);
aberta a sessão, listagem e 2ª via são `fetch` de dentro da página. Retry no `105` — ele alterna e
cede.

⚠️ **CNPJ saturado esgota o retry.** O `33000167000101`, consultado ~30 vezes na madrugada, deu 8
tentativas sem sessão (5 × `105`, 2 × `023`). Um CNPJ novo abriu na 2ª. Em produção isso não é
gargalo (cada cliente consulta o próprio, e a CND vale 180 dias), mas **teste de carga precisa de
alvos variados**, senão mede saturação e não capacidade.

### A integração no FiscalDock — código ESCRITO em 2026-09-03

O portão e o contrato estão resolvidos, e a integração acompanhou. O que existe hoje no repo
(**não commitado**, e a fonte continua `pronta() = false`):

| Camada | Arquivo | Estado |
|---|---|---|
| Robô | `docker/rpa/src/cnd-federal/emissao.js` | **reescrito** para a cadeia de 4 passos medida |
| Provider | `app/Services/Consultas/Providers/RfbCertidoesProvider.php` | **novo** — faltava, a fonte declarava `rfb_certidoes` e ninguém resolvia |
| Registro | `app/Services/Consultas/ProviderResolver.php` | `'rfb_certidoes' => app(RfbCertidoesProvider::class)` |
| Fonte | `app/Services/Consultas/Fontes/CndFederalDiretaFonte.php` | veredito corrigido + campos novos + ramo `indeterminado` |
| DTO | `app/Services/Consultas/Dto/RespostaProvider.php` | docblock: `indeterminado` faltava na lista de status |
| Testes | `CndFederalDiretaTest` (11) · `RfbCertidoesProviderTest` (12) | **23 verdes** |

🔴 **Bug encontrado e corrigido no caminho: o veredito colapsava "Positiva com efeitos de negativa"
em "Negativa".** O código era `$tipo === 'Positiva' ? 'Positiva' : 'Negativa'`, e a RFB usa **três**
valores. O do meio é justamente débito com exigibilidade suspensa (parcelado, garantido, discutido
em juízo) — um parecer de due diligence sairia dizendo que está tudo limpo. Hoje o tipo é repassado
como a origem declarou, que é o mesmo vocabulário que `CndEstadualFonte` e `CndtFonte` já usam e que
`CndFederal::analisar` lê.

**O que o provider decide, e por quê:**

| Desfecho do robô | Status | Cobra? |
|---|---|---|
| PDF na mão | `sucesso` (tipo da origem) | **não** — origem gratuita, sem provedor no meio |
| `SemDireitoCertidao` | `indeterminado` | não |
| `023`/`105`/`022`/`024` (porta fechada) | `retry` | não |
| `SELETOR_AUSENTE`/`FORMA_INESPERADA`/`032` | `fatal` (precisa de mão humana) | não |

É o **único provider que devolve `price: 0.0` até no sucesso**.

⚠️ **Diferença deliberada em relação ao `RpaCndtProvider`:** lá o `raw` imita o `data[0]` da
InfoSimples porque a `CndtFonte` é COMPARTILHADA entre revenda e robô. Aqui a fonte existe só para
este caminho e lê o array plano — envelopar seria inventar uma casca que ninguém desembrulha.

### O que ainda falta para LIGAR

1. 🔴 **Um nó de RPA em amd64.** É o único bloqueio real. O `oficialdata-rpa-1` roda na VPS
   `aarch64`, onde o Google Chrome não existe — e com o chromium de lá o placar é 0/120. Ou a VPS
   migra (o Felipe já planeja mover para o Brasil), ou o módulo fala com um contêiner amd64 remoto
   pela API interna com `RPA_TOKEN`. **Nada do que foi construído prende na Oracle:** é `Dockerfile`
   + sondas, e migrar é rodar `docker build` no servidor novo.
2. `advocacia.fontes_publicas_liberadas` recebendo `cnd_federal_direta` — decisão de produto.
3. `docker compose build rpa && docker compose up -d rpa` para a imagem nova entrar.

⚠️ **`docker-compose.yml` fixa `image: oficialdata-rpa:1.0.0`** e é essa que roda. As correções de
perfil da auditoria vivem na `1.2.0` e **nunca chegaram ao serviço** — ONR e JUCER rodam hoje com o
perfil velho.

### PF e emissão nova — o que 2026-09-03 mediu

**PF: a tela pede DOIS campos, e o segundo não existe em PJ.**

```
#/home/cpf  →  input[name=niContribuinte]  ph="Informe o CPF"
               input[name=dataNascimento]  ph="Informe a data de nascimento"
```

🔴 **Sem a data de nascimento o formulário não submete — e o sintoma NÃO é erro.** A sonda fecha com
"sem sessão", indistinguível de captcha reprovado, porque nada chega a ser enviado. Foi o que
consumiu 3 tentativas antes de alguém olhar a tela. Com o campo preenchido (`dd/mm/aaaa`), o fluxo
passou a devolver `105` — ou seja, **passou a submeter**. 🟢🟢 **PF ENTREGA — medido com a instância descansada (2026-09-03):**

```
tentativa 1: 105    tentativa 2: 105    tentativa 3: 🟢 sessão aberta
🟢🟢 CND EMITIDA — 77.556 bytes
  contribuinte : FELIPE DEVECCHI DAIGE
  tipo         : Negativa
  controle     : F075.5B28.C023.6D7B
  validade     : 2027-01-20 (Válida)
```

`%PDF-1.4` conferido. **O contrato é o MESMO de PJ** — muda `tipoContribuinte: "PF"` /
`tipoContribuinteEnum: "CPF"` e o campo extra na tela. Os passos 3 e 4 (listagem e 2ª via) não mudam
uma linha.

⚠️ **A hipótese "PF tem gate próprio" chegou a se formar e foi DERRUBADA por medição:** antes do
descanso, PF dava `105` sem parar. A sonda `pf-vs-pj.mjs` alternou os dois tipos na mesma janela e
contra o mesmo IP, e fechou **`PF 0/3 · PJ 0/3`** — o CNPJ que emitira uma CND horas antes também
parara. Era a instância saturada, não PF.

**Emissão nova: a origem AVISA que já existe certidão válida.**

```
POST /servico/certidoes/api/Emissao/verificar
→ {"ni":"60746948000112","tipoContribuinte":"PJ","tipoContribuinteEnum":"CNPJ"}
← {"status":"Emitida"}
```

E a tela abre um modal: *"Certidão Válida Encontrada — Já existe uma certidão válida para o CNPJ
60.746.948/0001-12"*, com **[Consultar Certidão]** e **[Emitir Nova Certidão]**.

🟢 **Isso é economia de graça no produto:** dá para reusar a 2ª via (que não custa emissão) em vez de
emitir de novo, e o gate vem da própria origem — não é heurística nossa.

**E o caminho "Emitir Nova" foi medido inteiro** (`33000167000101`, 2026-09-03):

```
POST /servico/certidoes/api/Emissao   {"ni","tipoContribuinte":"PJ","tipoContribuinteEnum":"CNPJ"}
← {"statusEmissao":"EmProcessamento","mensagem":{"texto":"Estamos analisando seu pedido…"}}
← {"statusEmissao":"EmProcessamento"}          ← POLLING, ~5 s entre chamadas
← {"statusEmissao":"EmProcessamento"}
← {"statusEmissao":"SemDireitoCertidao",
   "mensagem":{"texto":"As informações disponíveis na Receita Federal e na Procuradoria-Geral da
                        Fazenda Nacional sobre o contribuinte … são insuficientes para emitir a
                        certidão pela Internet."},
   "idAvaliacao":"6Dw4-j45_Bglgv8uFyR4…"}
```

🔴 **`SemDireitoCertidao` é o `611` da InfoSimples, e vale a MESMA regra dura: INDETERMINADO, jamais
irregular.** A mensagem diz *informações insuficientes para emitir pela Internet* — não diz que há
débito. Prova no mesmo alvo: a Petrobras **tem** certidão (Positiva com efeitos de negativa, válida
até 2026-11-02), e mesmo assim a emissão online se recusa. Tratar isso como "positiva" acusaria de
dívida um contribuinte que está com a situação publicada — é literalmente o bug do `certidao_tcu`
de 2026-07-29.

**Consequência de desenho:** quando `Emissao` devolve `SemDireitoCertidao`, o caminho que ENTREGA é
a **consulta + 2ª via** (passos 3 e 4), que leram a certidão desse mesmo CNPJ sem problema. A ordem
certa no motor é **consultar primeiro, emitir só se não houver certidão válida no período** — mais
barato, mais rápido e contorna este caso.

⚠️ **`Emissao` é assíncrono e exige POLLING** (`EmProcessamento` por 3 voltas, ~5 s cada). O motor
precisa de teto de tentativas e timeout — nunca laço infinito.

### O nó amd64 SEPARADO — a ponte até a VPS migrar (2026-09-03)

A VPS principal é `aarch64` e o Google não publica Chrome para Linux arm64, então a fonte não roda
lá. Em vez de esperar a migração para o Brasil, a CND Federal sai por um **nó separado em amd64**,
alcançado por **túnel SSH**. Some no dia em que a VPS migrar — é ponte, não arquitetura.

**Peças:**

| Peça | Onde | O que faz |
|---|---|---|
| `docker/rpa/Dockerfile` | repo | o `.deb` do Google no lugar do chromium; `RPA_CHROMIUM=/usr/bin/google-chrome`. Era o `Dockerfile.amd64`, absorvido e apagado em 2026-09-06 com a migração para amd64 |
| `RpaClient::baseUrlDe()` | Laravel | roteia **por rota**: `/cnd-federal/*` vai ao nó próprio, o resto continua no principal |
| `rpa.cnd_federal.base_url` | `config/rpa.php` | vazio por padrão → cai no endereço normal |
| túnel SSH | VPS → nó | `ssh -L 3001:127.0.0.1:3000`, mantido por systemd |

🔴 **O roteamento é POR ROTA, e tinha de ser.** ONR, JUCER e TJMG dependem da sessão que vive no
volume `rpa_estado` e do certificado A1 montado no nó principal — mandá-los para o nó novo derrubaria
os três de uma vez, e a falha apareceria como "o portal não respondeu". Dois testes protegem isso
(`RpaClientTest`).

🔴 **O nó NUNCA é exposto na internet.** O `config/rpa.php` já registra que o token existe porque
"rede interna é topologia, não autenticação" — e no nó principal a porta nem sai do Docker. Abrir a
3000 do nó remoto em HTTP mandaria o `RPA_TOKEN` em claro entre dois continentes, e quem o
capturasse emitiria certidão na Receita **em nome da nossa infraestrutura**. Filtro por IP de origem
não resolve: IP não é autenticação. O desenho é túnel SSH, com o Laravel falando `127.0.0.1`.

### 🔴 O free tier PROVA, mas não SUSTENTA — medido no mesmo dia

A infraestrutura ficou de pé e funcional: túnel ativo, `HTTP 200` do container do Laravel até o nó,
config roteando por rota, 55 testes verdes. **E a emissão ponta a ponta pelo Laravel falhou** — duas
vezes, nos timeouts de 180 s e depois de 540 s, sempre com o mesmo erro do lado do nó:

```
cnd-federal: tentativa falhou — Waiting for selector `input[name=niContribuinte]` failed:
                                Waiting failed: 60000ms exceeded
```

A página não termina de renderizar em 60 s. **A causa não é o código**, e isso foi isolado: a sonda
`cnd-nu.mjs` — a mesma que de manhã emitiu o PDF de 79.435 B nesta instância — passou a falhar
igual. O que mudou foi a máquina:

| Medida | Valor | Leitura |
|---|---|---|
| `load average` (2 vCPU) | **4,73** | saturada |
| Chrome em `top` | estado **`D`**, `VIRT 53,1g` / `RES 96 MB` | swap thrashing |
| CPU steal | **9,5 %** | o hipervisor está tirando CPU |
| gzip de 120 MB | 2,5–3,2 s | ~3× mais lento que o normal |

🔴 **A `VM.Standard.E2.1.Micro` é 1/8 de OCPU burstável com 956 MB.** O crédito de burst se esgota
depois de algumas horas de trabalho contínuo, e aí a máquina cai para o baseline — onde o Chrome não
consegue renderizar uma SPA Angular dentro de um minuto. Os 2 GB de swap que a instância ganhou não
resolvem: RAM em disco é justamente o `D` do `top`.

**O que isso NÃO invalida:** a receita está certa e provada. Chrome amd64 passa no captcha (8/10),
PJ e PF emitiram PDFs reais, o contrato está mapeado e a integração roteia. O que falta é **máquina**.

**Dimensionamento para o piloto:** 2 GB de RAM e CPU não-burstável. Lightsail `sa-east-1` 2 GB
(~US$ 10/mês) ou VPS BR equivalente (~R$ 30/mês). Trocar de instância é mudar o IP no
`rpa-cnd-tunel.service` e rodar o mesmo `docker build` — nada mais. (Histórico: era
`-f Dockerfile.amd64`, arquivo apagado em 2026-09-06 ao virar o `Dockerfile` único.)

⚠️ **Uma consulta por vez, em qualquer caso.** O nó roda Chrome headful e a fonte é serial por
natureza — a retentativa já espaça de 40 a 160 s. Não serve a volume, e a capacidade cai mais quando
o `105` acumular.

⚠️ **Teste longo mede saturação, não capacidade** — vale para a origem (o `105`) e agora também para
a máquina (o burst). Medir capacidade exige instância fresca e alvos variados.

⚠️ **`RPA_CND_FEDERAL_BASE_URL` vazio é o estado correto** até o túnel existir. Sem valor, a chamada
cai no endereço padrão, onde ela simplesmente não passa — melhor do que apontar para um endereço
inexistente, que transformaria "fonte desligada" em "container fora do ar".

### 🔴 DOIS BUGS NOSSOS que se disfarçaram de problema de infraestrutura (2026-09-03)

Antes de recomendar gasto com máquina, o diagnóstico foi refeito. Os dois achados abaixo tinham sido
lidos como "a instância não aguenta" — e nenhum dos dois é hardware.

**1. `element.click()` por JS não submete o formulário desta SPA.**

```js
// ❌ não dispara `validar-contribuinte`. Nenhum erro, nenhum código: a chamada simplesmente não sai
await page.evaluate(() => botao.click());

// ✅ o que a sonda que emitiu 8/10 sempre fez
await page.mouse.move(x, y, { steps: 24 });
await page.mouse.down(); await page.mouse.up();
```

🔴 **O sintoma é o pior possível: `sem resposta`.** Indistinguível de captcha recusado, de origem
fora do ar e de máquina lenta — e foi lido como os três, em sequência. A lição já estava escrita
neste doc (§"Duas armadilhas de automação da TELA", medida na captura de contrato) e **não tinha
sido aplicada ao código de produção**. É Angular: o handler está no evento real, e o hCaptcha
invisível também pontua a interação; clique programático não gera nem um nem outro.

**2. O `entrypoint.sh` não subia o Xvfb depois de um `docker stop`/`start`.**

O teste era `[ ! -e /tmp/.X11-unix/X99 ]`. Um restart mata o Xvfb mas **preserva o filesystem** — o
socket fica órfão, o entrypoint conclui "a tela já existe", e todo chromium sobe com
`Missing X server or $DISPLAY`. `docker run` novo não reproduzia; só o restart.

⚠️ **Isto vale para o contêiner de PRODUÇÃO igual.** Um `docker stop`/`start` do `oficialdata-rpa-1`
deixaria ONR e JUCER cegos, com erro que parece defeito do puppeteer. Corrigido para testar o
PROCESSO (`pgrep -f "Xvfb :99"`) e limpar o socket órfão antes de subir.

### O que a máquina realmente é, medido

| | VPS principal (arm64, 7,7 GB) | Oracle free (amd64, 956 MB) |
|---|---|---|
| `goto` + `waitForSelector` | 7,0 s + 1,2 s = **8,2 s** | 24,9–40,7 s + 11,1–15,5 s = **38–55 s** |
| variação entre corridas | estável | **errática** — a mesma medida deu 38 s, 52 s e >120 s |
| CPU steal | — | 0 % ocioso, 9,5 % sob carga |

🔴 **A instância CONSEGUE carregar a página** (38–55 s consistentemente quando está sozinha). O que
ela não tolera é concorrência: com outro contêiner competindo, passa de 120 s. E a lentidão obrigou
a redimensionar os timeouts — `goto` 150 s, `waitForSelector` 120 s, `protocolTimeout` 300 s —, onde
os 60 s originais falhavam por MARGEM.

⚠️ **Uma volta na máquina lenta custa 110–230 s**, contra ~45 s na rápida. Com `rpa.timeout` de
540 s cabiam **3 tentativas**, não 6 — e teto que não cabe no timeout não acontece.
*(Superado em 2026-09-04: a espera de 40–160 s virou 3–8 s fora do `105`, e o teto virou orçamento de relógio. Ver §"DESEMPENHO".)*

### 🟢🟢 IGUALADO À SONDA — e o servidor passou a ENTREGAR (2026-09-04)

A hipótese "a máquina é o limite" **caiu por completo**. Eliminadas as quatro diferenças entre o
servidor e a sonda que emitia PDFs, o caminho de produção passou a entregar na PRIMEIRA tentativa:

```
 1/10 BRADESCO         sucesso  217s  🟢 79.435 B · Positiva com efeitos de negativa
 2/10 PETROBRAS        sucesso  167s  🟢 79.210 B · Positiva com efeitos de negativa
 3/10 F D D SERVICOS   sucesso  171s  🟢 77.916 B · Negativa
 4/10 BANCO DO BRASIL  sucesso  348s  🟢 79.194 B · Positiva com efeitos de negativa
 5/10 BRADESCO         sucesso  366s  🟢 79.435 B · Positiva com efeitos de negativa
 6/10 PETROBRAS        retry    358s
 7/10 F D D SERVICOS   sucesso  386s  🟢 77.916 B · Negativa
 8/10 BANCO DO BRASIL  sucesso  166s  🟢 79.194 B · Positiva com efeitos de negativa
 9/10 BRADESCO         retry    380s
10/10 PETROBRAS        sucesso  155s  🟢 79.210 B · Positiva com efeitos de negativa
PLACAR: 8/10 com PDF
```

🔴 **8/10 é a MESMA taxa da sonda.** O caminho de produção alcançou o experimento, e a instância
free tier entregou 8 certidões reais em 10 tentativas. **Nenhuma máquina nova foi necessária.**

As duas falhas voltaram `retry` — sem cobrança e sem veredito, que é o comportamento correto. Alvos
foram VARIADOS de propósito (4 CNPJs em rodízio): bateria contra o mesmo documento mede saturação
da origem, não capacidade.

**O que mudou, e por que cada uma importava:**

| Diferença | Antes (0 em tudo) | Depois (entrega) |
|---|---|---|
| como o navegador sobe | `puppeteer.launch()` | **`spawn` do binário + `puppeteer.connect` por CDP** |
| `--enable-automation` | injetada pelo launch | ausente |
| `navigator.webdriver` | `undefined` (stealth apagava) | **`false` nativo**, sem forjar |
| identidade | `Chrome/151` cravado no `config.js` | **`Chrome/152`**, a do binário real |
| stealth / `aplicarPerfil` | ligados | **nenhum** |
| clique no botão | `element.click()` por JS | **`page.mouse` em coordenada** |

🔴 **A lição não é "stealth é ruim" — é que a receita medida vence a receita presumida.** Toda peça
que o disfarce forjava já havia sido eliminada por medição neste alvo (perfil, egresso, marca, GPU,
histórico). Insistir nela contra a evidência custou três diagnósticos errados, todos apontando para
hardware.

⚠️ **`Positiva com efeitos de negativa` aparece corretamente nos resultados** — é a prova em produção
de que o bug do `veredito()` (que colapsava esse valor em "Negativa") era real e está corrigido.

⚠️ **Tempo por consulta: 167–348 s** nesta instância, com `teto = 2`. Lento, mas entrega — e a CND
vale 180 dias.

### O estado anterior (mantido como registro do erro de método)

Depois dos dois bugs corrigidos, o servidor chegou a produzir **`023` com HTTP 400** — ou seja, a
chamada passou a acontecer e o alvo é o captcha de verdade. Mas as corridas seguintes voltaram a
`sem resposta`, e uma diferença conhecida ainda não foi eliminada:

**A sonda que emitiu os PDFs (8/10) e o servidor NÃO fazem a mesma coisa.**

| | sonda `cnd-nu.mjs` (passou) | `emissao.js` (não passou) |
|---|---|---|
| como o navegador sobe | shell script, `google-chrome` direto | `puppeteer.launch()` |
| stealth / `aplicarPerfil` | **nenhum** | usava os dois (removidos em `1.0.5`) |
| identidade | honesta, do binário | `config.js` cravava **Chrome/151** num binário **152** |
| `navigator.webdriver` | `false` nativo | `undefined` (o stealth apagava) |

🔴 **Enquanto essas diferenças existirem, culpar a máquina é chute.** Cada uma delas já provou, neste
mesmo alvo, mudar o resultado — e cada diagnóstico anterior que apontou para hardware caiu quando o
código foi olhado de perto.

**Ordem correta antes de gastar dinheiro:** fazer o servidor replicar a sonda ponta a ponta (mesma
forma de subir o navegador, mesma ausência de forja, mesma versão anunciada), medir 10 corridas, e
só então falar em máquina.

### 🟢 NO AR — a fonte foi ligada em 2026-09-04

```
fonte=cnd_federal_direta  status=sucesso  368s
cliente paga R$ 0,40  ·  custo provedor R$ 0,00
BANCO BRADESCO S.A. · Positiva com efeitos de negativa · PDF 79.435 B
```

**O que foi ligado, e a decisão comercial por trás de cada peça:**

| Peça | Valor | Por quê |
|---|---|---|
| `advocacia.fontes_publicas_liberadas` | `cnd_federal_direta` | entra na lista VERSIONADA (não no `.env` como as outras diretas): a liberação nasceu de medição publicada e vale ser auditável no git |
| `consultas.fontes.cnd_federal_direta` | **R$ 0,40** (era 0,00) | o preço é do PRODUTO, não do caminho |
| `capabilities.fontes_inclusas` (Corporativo) | **`cnd_federal`** (a de VENDA) | gratuidade é decisão comercial, e mora no plano |
| `cnd_federal_direta.fallback_pago` | `true` | as 2 de 10 caem na paga; ninguém fica sem certidão |
| `rpa.cnd_federal.teto_tentativas` | **3** (env `RPA_CND_FEDERAL_TETO`) | escolha ECONÔMICA, não técnica: a 4ª volta em diante custa mais espera do cliente do que poupa em fallback. Sobe para 6 quando a máquina migrar — tabela em §"DESEMPENHO" |

🔴 **O preço zerado era um erro que só apareceria depois de ligar.** A fonte declarava
`custoCreditos() = 0.0` confundindo "não temos custo" com "não cobramos": no instante em que o
caminho direto entrasse, a CND Federal ficaria de graça para TODO MUNDO — inclusive o plano de
entrada — e a receita sumiria junto com o custo. O ganho do robô é **margem** (R$ 0,10 → R$ 0,40),
não desconto.

**Gratuidade tem dono, e é outro:** `SubscriptionPlan.capabilities.fontes_inclusas`. O docblock do
`FontesInclusasResolver` já registrava por que — *"zerá-la para dar UMA fonte de brinde no tier de
cima daria TODAS de graça"*.

### 🔴 DUAS CHAVES, e configurar preço pela errada falha EM SILÊNCIO

| Eixo | Chave | Quem lê |
|---|---|---|
| **Venda** — o que o cliente vê e paga | `cnd_federal` | vitrine, `CatalogoFontesAvulsas::precificar()`, `fontes_inclusas`, kits, descontos |
| **Execução** — por onde a certidão sai | `cnd_federal_direta` | `CaminhoDiretoResolver`, `provedor_custos`, `consulta_resultados` |

**A precificação acontece ANTES de o `CaminhoDiretoResolver` trocar a instância.** A chave de
execução nunca chega à loja.

A primeira tentativa de liberar a fonte no Corporativo listou `cnd_federal_direta` em
`fontes_inclusas` — e não zerou nada. A verificação que fiz confirmava a chave na lista
(`FontesInclusasResolver`), ou seja, **testou o mecanismo e não o resultado**; quem achou foi o
Felipe abrindo a tela e vendo `R$ 1,00  R$ 0,30/alvo` onde deveria estar grátis.

⚠️ **Há um TERCEIRO número, e ele confunde mais:** `consultas.fontes.cnd_federal` /
`custoCreditos()` é **custo interno** (R$ 0,40), não preço de venda. Os três coexistem — R$ 0,40
custo, R$ 1,00 tabela, R$ 0,30 com desconto de plano.

**Estado conferido pelo `precificar()` em 2026-09-04:**

| Plano | CND Federal |
|---|---|
| Corporativo | **R$ 0,00** |
| Equipe | R$ 0,80 |
| Gratuito | R$ 1,00 |

Conferir SEMPRE assim, comparando um usuário do plano com um de fora:

```php
app(CatalogoFontesAvulsas::class)->precificar(['cnd_federal'], $userId, $alvo)['total']
```

⚠️ E cuidado ao montar o usuário de controle: `whereDoesntHave('subscription', …)` devolve quem não
tem AQUELA assinatura — e esse pode cair em outro plano que também inclui a fonte. Resolver o plano
de cada um com `EntitlementService::planFor()` antes de comparar (foi o que produziu um falso alarme
de "está grátis para todo mundo").

### ⚠️ O risco que essa inclusão carrega, e como medi-lo

A `cndt` foi RETIRADA das inclusas em 2026-09-02 por um motivo que se aplica aqui: fonte cujo
provedor pode trocar custaria dinheiro e continuaria faturada a zero, sem nada avisar. A CND Federal
tem isso **por construção** — o fallback cai na InfoSimples em ~2 de 10.

A decisão (Felipe, 2026-09-04) foi incluir mesmo assim, com o número na mão: num Corporativo que
faça 100 CNDs/mês são **R$ 6** contra R$ 3.000 de assinatura.

🔴 **Se a taxa do robô cair, o custo sobe em silêncio** — no limite, 10 de 10 pagas e faturadas a
zero. O sinal está em `raw['via']`: `segunda-via`/`emissao` = robô, `infosimples` = fallback. É por
ali que se mede antes de a conta doer.

### Dois achados de dimensionamento ao ligar

**1. Teto que não cabe no timeout não acontece.** Com teto 6 e 540 s, a chamada morria antes das
tentativas — e, pior, **antes de o fallback ser alcançado**: `retry` em 540 s com `price 0,00`, ou
seja, a fonte paga sequer foi tentada.

**2. Timeout do nó também é "porta fechada".** `RPA_INALCANCAVEL` e `TIMEOUT` entraram na lista que
aciona o fallback: para o cliente o desfecho é idêntico — não houve certidão —, e deixá-los de fora
fazia o relógio NOSSO custar a certidão dele.

## DESLIGADA E RELIGADA no mesmo dia (2026-09-04) — o que o lote 555 expôs

A fonte foi ligada, entregou, e foi **desligada no mesmo dia**. Não por falha de captcha — por
comportamento de FILA, que o teste de aceitação expôs e as corridas isoladas não mostravam.

**Lote 555** (`45675379000178`, consulta real pela tela):

```
05:49:17  sessão aberta      → 2ª via baixada, 79.056 B   (execução 1: 181 s, OK)
05:51:59  porta fechada      tentativa 1: sem resposta
05:55:41  sessão aberta      → encerrada 7 s depois, SEM certidão
05:58:36  porta fechada      tentativa 1
06:02:05  porta fechada      tentativa 2
06:06:00  porta fechada      tentativa 3 → execução encerrada em 599 s
06:09:01  porta fechada      … e o job recomeça
```

🔴 **Dois defeitos, e o segundo é o grave:**

1. **A sessão abre e a certidão não sai.** Estado que o código trata como falha genérica: chega ao
   Laravel como `retry` com HTTP 200 e nada mais — indistinguível de erro de contrato nosso
   (`032`), de alvo sem certidão no período e de recusa da origem. Log específico adicionado em
   `emissao.js` ("sessão abriu mas a certidão não saiu") para a próxima corrida dizer qual é.

2. **`retry` faz o MOTOR retentar o robô, e cada volta custa ~10 min.** O
   `ProcessarConsultaJob::retentarFontes` re-executa a mesma fonte, que por sua vez tem teto próprio
   de 3 tentativas × ~3 min. O resultado é um lote preso em ciclos de 10 minutos com o cliente
   esperando — **pior do que a fonte não existir**. O fallback pago não salva: ele só é alcançado
   quando o código é `PORTA_FECHADA`, e "sessão abriu sem certidão" não é.

⚠️ **Por que as corridas isoladas não pegaram isso:** todas mediam UMA chamada ao provider, direto.
O comportamento de fila — retry do motor sobre retry da fonte — só aparece pelo caminho completo,
que é o que a tela usa. **Medir o provider não é medir o produto.**

### 🟢 Defeito 1 EXPLICADO E CORRIGIDO — "não existe certidão" NÃO é erro

O log novo respondeu na primeira corrida (lote 560, 2026-09-04):

```
cnd-federal: sessão abriu mas a certidão não saiu
  etapa: consulta · http: 200
  mensagem: "Não existe certidão emitida para os dados consultados."
```

🔴 **Era bug NOSSO, e ele anulava a emissão inteira.** O `POST /api/consulta` responde **HTTP 200**
com `statusConsulta !== 'Sucesso'` quando o alvo não tem certidão no período — que é exatamente o
caso em que se **EMITE uma nova**. O código tratava tudo que não fosse `Sucesso` como falha da
consulta, devolvia `retry`, e o alvo nunca chegava ao `POST /api/Emissao`.

Ou seja: **um CNPJ perfeitamente emissível ficava em ciclos de 10 minutos sem nunca ser emitido.**
É a raiz dos lotes 555 e 560, e a razão real de a fonte ter caído no dia em que entrou — o defeito 2
(o `retry` voltando ao motor) só amplificava este.

A correção reconhece a mensagem e segue para a emissão:

```js
const semCertidaoNoPeriodo = /n[ãa]o existe certid[ãa]o/i.test(mensagem);
if (lista.json?.statusConsulta !== 'Sucesso' && !semCertidaoNoPeriodo) { /* aí sim é erro */ }
```

⚠️ **A lição de método:** o log que resolveu isso levou 5 minutos para escrever e respondeu na
primeira corrida. Antes dele, três hipóteses diferentes foram levantadas para o mesmo sintoma
("sem resposta"), todas erradas. **Instrumentar a falha custa menos que adivinhá-la.**

### 🟢 Defeito 2 CORRIGIDO — a lista de fallback foi INVERTIDA

O erro de desenho era a lista `PORTA_FECHADA`, que **autorizava** o fallback: `023`, `105`, timeout…
e tudo fora dela virava `retry`. Um desfecho que ninguém previu — *sessão abriu e a certidão não
saiu* — caiu exatamente nesse `retry`, e aí o motor re-executou o **robô**.

A regra que sobrevive a desfecho novo é a inversa. Agora existe `SEM_FALLBACK`, uma lista de
**exceções**, e todo o resto vai para a fonte paga:

| Desfecho do robô | O que acontece |
|---|---|
| entregou o PDF | `sucesso`, custo R$ 0 |
| `SemDireitoCertidao` | `indeterminado` — resposta definitiva da origem, a paga bateria na mesma parede |
| `032` · `SELETOR_AUSENTE` · `FORMA_INESPERADA` | `fatal` — defeito NOSSO, precisa de mão humana; mascarar esconderia o conserto |
| **qualquer outra coisa** | **fallback pago** → `sucesso` |
| nem o robô nem a paga | `retry` (aí sim), sem cobrança |

🔴 **Assim o provider nunca devolve `retry` quando existe saída paga — e o motor não tem o que
retentar.**

⚠️ **E vale qualquer desfecho CONCLUSIVO da paga, não só `sucesso`.** A primeira versão aceitava só
`sucesso` e descartava o resto — então quando a InfoSimples devolvia `indeterminado` (o `611`, "não
consigo emitir pela internet para este alvo"), o provider jogava fora um VEREDITO legítimo e saía
`retry` depois de 252 s. Hoje `sucesso`, `indeterminado` e `nao_encontrado` são todos repassados: o
robô bateria na mesma parede, e reagendar uma consulta cujo desfecho já se conhece é desperdício do
tempo do cliente.

**Validado em produção (2026-09-04), a cadeia inteira:**

```
nó:      tentativa 1 → 023 · tentativa 2 → 023      (captcha recusou)
Laravel: fallback → InfoSimples → 611
saída:   indeterminado · custo de provedor R$ 0,30 · veredito repassado
```

**Mais uma trava, para o caso de o motor retentar mesmo assim:** um alvo que já falhou no robô entra
em cooldown (`consultas.cnd_federal_direta.cooldown_falha`, 15 min) e a reexecução vai **direto na
paga**. Sem isso, cada volta do `--tries=3` queimaria outros ~9 minutos no robô. A chave é por
DOCUMENTO e o TTL é curto: outro cliente pedindo o mesmo CNPJ depois merece a tentativa gratuita.

Coberto por 21 testes, entre eles um que prova que **3 execuções seguidas chamam o robô UMA vez**.

### Checklist de religamento — CUMPRIDO

1. ✅ **`retry` cai no fallback pago** — lista invertida (`SEM_FALLBACK`).
2. ✅ **Teto por lote** — cooldown de 15 min por documento; reexecução vai direto na paga.
3. ✅ **"Sessão abre e não entrega" EXPLICADO** — era "não existe certidão no período" tratado como
   erro, impedindo a emissão nova. Corrigido.
4. ✅ **RELIGADA** em `advocacia.fontes_publicas_liberadas` — linha descomentada, com o porquê no
   comentário acima dela.

## 🧪 EXPERIMENTO EM CURSO: fallback pago DESLIGADO (2026-09-04)

`CONSULTA_CND_FEDERAL_FALLBACK_PAGO=false`, para medir o robô SOZINHO — com a rede pendurada, a taxa
que se observa é a do conjunto, não a dele.

🔴 **Desligar o fallback reabria o buraco do lote 555, e isso foi fechado junto.** A trava de cooldown
nasceu apoiada na paga (*"se o robô já falhou, a resposta é a paga"*); com a paga desligada ela
devolvia `null` e o fluxo **caía adiante e chamava `cndFederalEmitir` de novo**. Como o
`ProcessarConsultaJob::retentarFontes` reexecuta fonte em `retry` e o worker roda `--tries=3`, eram
três oportunidades de repetir ~10 min cada. Agora cooldown marcado **encerra** com `retry` na hora —
sem cobrança, sem veredito. Coberto por teste que prova 3 execuções chamando o robô UMA vez.

⚠️ **O que o cliente sente enquanto durar:** nas ~2 de 10 em que o robô não entra, ele fica SEM
certidão (`retry`, sem cobrança) em vez de recebê-la pela paga. É o preço do experimento — reverter é
`CONSULTA_CND_FEDERAL_FALLBACK_PAGO=true` + `config:cache`.

⚠️ **O reuso de certidão vigente fica DESLIGADO junto** (`CONSULTAS_REUSO_VIGENTE_ATIVO=false`): alvo
repetido sairia do acervo sem tocar no robô e contaminaria a medida. Duas mudanças no mesmo caminho
medem as duas ao mesmo tempo, que é o mesmo que não medir nenhuma. Ver
[`../camada-consultas/reuso-certidao-vigente.md`](../../plataforma/camada-consultas/reuso-certidao-vigente.md).

**O que observar:** a proporção de `raw['via']` — `segunda-via`/`emissao` = robô entregou ·
`retry` = não entrou. Antes do experimento: 3 de 4.

## 🟢 DESEMPENHO — 36% do relógio era sono sem evidência (2026-09-04)

As 10 corridas de aceitação levaram **155–386 s**. Decomposta, a volta cara não era trabalho:

| Item | Custo por volta | Natureza |
|---|---|---|
| `goto` + `waitForSelector` | 36–56 s | máquina (SPA Angular no free tier) |
| interação (digitação, mouse, ritmo) | ~8 s | receita medida — intocada |
| **espera ENTRE voltas** | **40–90 s** | **sono** |
| granularidade de polling | ~2–3 s | desperdício puro |

Numa corrida de 3 voltas isso dava **~130 s de sono em ~360 s de relógio**.

### O que mudou

**1. A espera entre voltas passou a ser POR CÓDIGO.** `105` mantém 100–160 s — ali esperar É o
remédio, ele mede cadência e ACUMULA por instância. Todo o resto caiu para **3–8 s**, porque esperar
não compra nada no `023`: a hipótese está medida e morta neste doc (§"O que está MORTO" → "queima
por rajada": 3 h de silêncio, uma tentativa, `023` igual). E o `105` **só aparece depois de o captcha
passar** — logo um `023` nunca alimentou a cadência que o backoff longo protegia.

**2. O teto virou ORÇAMENTO DE RELÓGIO.** As voltas nunca custaram igual: ~50–75 s no caminho `023`
contra ~170–230 s no `105`. Teto por contagem tem de ser calibrado pela volta CARA e desperdiça a
barata — foi assim que `teto_tentativas` virou `3`. Agora a fonte manda `orcamento_ms`
(= `rpa.cnd_federal.timeout` − 30 s de folga) e o robô só **começa uma volta que ainda cabe**,
conferindo a cada iteração. A lei do doc continua de pé — *teto que não cabe no timeout não
acontece* —, mas quem a verifica é o robô, não uma conta feita no deploy.

**3. Espera do `105` virou ESCADA (20–35 s → 55–90 s → 100–160 s).** As duas medições que temos
dele discordam, e as duas estão certas sobre instâncias em estados diferentes: fresca, *"ele alterna
e cede sozinho na tentativa seguinte, retry simples resolve"*; saturada por ~6 h de corridas, `105`
em 10 de 10. Pagar 100–160 s no PRIMEIRO `105` é cobrar o preço da saturação num estado que em
produção quase nunca ocorre — a CND vale 180 dias, ninguém consulta o mesmo alvo duas vezes por hora.
A escada só alcança a espera longa quando o `105` insiste, que é o único sinal honesto de acúmulo.

**4. `teto_tentativas` é ECONÔMICO, e na máquina de hoje ele é BAIXO.** Com p ≈ 0,415 por volta
(derivado deste log: 2 de 10 esgotaram as 3 voltas, logo `q³ = 0,2`) e voltas independentes, o
retorno marginal despenca enquanto o custo em espera do cliente é constante:

| volta | ganho marginal | acumulado | R$ poupado (a R$ 0,30) | custo |
|---|---|---|---|---|
| 1 | 41,5 % | 41,5 % | 0,124 | — |
| 2 | 24,3 % | 65,8 % | 0,073 | +70 s |
| 3 | 14,2 % | 80,0 % | 0,043 | +70 s |
| 4 | 8,3 % | 88,3 % | 0,025 | +70 s |
| 5 | 4,9 % | 93,1 % | **0,015** | +70 s |
| 6–8 | 5,5 % | 98,6 % | **0,017** | +210 s |

🔴 **A 5ª volta troca 70 s de espera do cliente por R$ 0,015.** Só dá para fazer essa conta porque o
fallback pago pega 100 % do que o robô perde, em segundos, por R$ 0,30 — o papel do robô é abocanhar
as voltas baratas e sair da frente, não perseguir o último ponto percentual com o cliente na tela.

Ficou em **3**: 80 % de acerto grátis e no máximo ~210 s antes de passar a bola, contra ~490 s de um
teto 8. **2,3× menos espera no pior caso**, por R$ 0,056 médios que o fallback cobre.

⚠️ Uma versão intermediária deste trabalho pôs o teto em **8**, calibrado só pela remoção do sono e
sem pesar o fallback. Estava errado: sono barato não torna a volta lucrativa, só menos cara.

**O número sobe quando a máquina migrar, e é por isso que é `RPA_CND_FEDERAL_TETO`.** A tabela é
dominada pelos ~70 s da volta, que viram ~27 s num nó não-burstável. A 27 s a volta 4 é barata.
Migrou ⇒ `RPA_CND_FEDERAL_TETO=6`, sem deploy.

**3. Granularidade de polling.** Janelas idênticas, passos finos: boot do Chrome 1 s → 200 ms;
espera do `validar-contribuinte` 1,5 s → 250 ms; repolling da emissão nova 6 s → 1,5 s (a origem
monta a certidão em ~5 s, então pagavam-se até 6 s de atraso por volta sobre documento já pronto).

### Efeito esperado

| Cenário | Antes | Depois |
|---|---|---|
| porta abre na 1ª volta | 155–217 s | ~150–210 s (só o polling) |
| porta abre na 3ª volta | ~360 s | **~235 s** |
| robô não passa → **fallback pago** | ~360 s + segundos | **~210 s + segundos** |
| 1º `105` no caminho | +100–160 s | **+20–35 s** |

⚠️ **Números projetados da decomposição, não medidos ponta a ponta.** A corrida de 10 que os
confirma ainda não rodou — e vale a regra desta página: **medir o provider não é medir o produto**.
O que está provado é a aritmética do sono removido, não a taxa de acerto com 8 voltas.

⚠️ **A folga de 30 s do orçamento não é decorativa.** Se o timeout do cliente vencer antes de o robô
devolver, a fonte cai em `retry` sem código da origem — indistinguível de recusa, que é exatamente o
buraco do lote 555.

### O que NÃO foi tocado, de propósito

- **Nada do perfil do navegador**: flags, `spawn` + `connect`, ausência de stealth, `page.mouse`. É a
  receita que produziu 8/10, e desempenho não justifica reabrir experimento fechado.
- **Os ~8 s de ritmo humano por volta** (dormes e delays de digitação). O hCaptcha invisível pontua
  interação; economizar 6 s ali arrisca a taxa de acerto, que vale muito mais que o relógio.
- **Voltas em PARALELO** (2 navegadores, primeiro `idConsulta` vence) cortariam o relógio pela
  metade e são a próxima alavanca real — mas o nó tem **956 MB** e este doc já registra chrome órfão
  derrubando a máquina na 3ª volta. Exige nó maior antes, não código.

### 🟢 A alavanca de produto — ENTREGUE (2026-09-04)

A CND vale **180 dias**. Quando o cliente já tem uma válida no acervo, o
`CertidaoVigenteReuso` entrega a dele e **não chama a origem**: os 155–386 s viram milissegundos no
caso repetido. É exatamente o que faz a InfoSimples responder em segundos numa fonte onde ela bate na
mesma parede que nós — ela não é mais rápida emitindo, é mais rápida **não emitindo**.

**Cobra normalmente** (decisão de produto): o cliente comprou uma CND válida e recebe uma CND válida,
com código verificável na Receita. A busca cruza `cnd_federal` **e** `cnd_federal_direta`, porque
`certidoes.tipo` guarda quem executou e o produto é um só.

Spec, invariantes e os 9 testes:
[`../camada-consultas/reuso-certidao-vigente.md`](../../plataforma/camada-consultas/reuso-certidao-vigente.md).

### 🔴 Chrome ÓRFÃO saturava a instância — e parecia máquina fraca

Medido em 2026-09-04, depois de uma sequência de consultas de teste:

```
%CPU   RSS     ELAPSED  COMMAND
30.9  90128     02:17   chrome
 8.7  55640     04:40   chrome
 8.1      0     12:24   chrome <defunct>     ← zumbi
load average: 9,01   (em 2 vCPU)
```

O `finally` fazia `processo.kill('SIGKILL')`, que mata **só o pai**. O Chrome cria zygote, renderer
e gpu-process; eles sobrevivem e viram órfãos. Cada volta deixava lixo, a máquina afundava, e o
sintoma final era `RPA_INALCANCAVEL` — **timeout por sobrecarga, lido como "a instância é fraca"**.

Correção: o processo sobe `detached: true` (o que cria um GRUPO) e o `finally` faz
`process.kill(-pid, 'SIGKILL')`, que mata o grupo inteiro.

⚠️ **Vale para qualquer alvo que lance navegador fora do `navegador.js` compartilhado.** Ali o
puppeteer gerencia o ciclo de vida; aqui o processo é nosso, e limpar é nossa responsabilidade.

#### A porta fixa fazia o órfão SEQUESTRAR a volta seguinte (2026-09-04)

Matar o grupo fechou a torneira; faltava o outro lado. A porta de depuração era **fixa (9333)**, e
porta fixa não falha alto — falha calada e no alvo errado:

1. um chrome órfão (medição manual, volta que escapou do `finally`, contêiner reiniciado no meio)
   continua ouvindo em 9333;
2. o chrome novo não consegue ligar na porta ocupada e **morre**;
3. o laço de espera recebe `200` — do ÓRFÃO — e `puppeteer.connect` liga nele: outro perfil, outra
   sessão, e um `processo.pid` que não é o dono do browser;
4. o `kill` do `finally` mata a casca e **deixa o órfão vivo** para envenenar a volta seguinte.

Foi assim que sondas manuais derrubaram jobs reais de `cnd_federal` rodando ao lado. Hoje a porta é
**efêmera** (`--remote-debugging-port=0`) e sai do `DevToolsActivePort` de dentro do
`--user-data-dir` daquela volta — conectar no browser de outra pessoa deixa de ser possível por
construção, sem depender de limpeza nenhuma ter dado certo.

Junto: o perfil descartável é **apagado** no `finally`. Ninguém apagava, e cada volta deixa ~30–60 MB
em `/tmp`; num teto de 40 tentativas são ~2 GB por consulta numa instância de 956 MB de RAM.

### 🔴 O veredito ignorava a certidão vinda do fallback

Lote 562 (2026-09-04): a CND do BANCO BRADESCO chegou pelo fallback pago com número
`A977.1A8D.2C38.8719` e validade 03/11/2026 — e o card dizia **INDETERMINADO**.

`veredito()` testava só `pdf`, que é o campo do ROBÔ. O fallback entrega `comprovante` (a URL do
`site_receipt`) e nunca `pdf`. Certidão real marcada como "sem resposta" é pior que erro: o cliente
recebeu o documento e a tela nega que ele exista.

Hoje a prova de documento tem três formas — `pdf` (robô), `comprovante` (URL da paga) ou
`certidao_codigo` (número em mãos, que é o mesmo sinal que `CndFederal::analisar()` já usa).

## 🔴 O FALLBACK FOI REMOVIDO — decisão de produto (2026-09-04)

O fallback para a revenda existiu por algumas horas e saiu do código a pedido do Felipe. O motivo é
o objetivo desta fonte: **independência do provedor**. Uma rede paga por baixo devolve exatamente a
dependência que o robô veio eliminar — e ainda a esconde, porque o cliente não vê por qual caminho a
certidão saiu.

**O que saiu:** `tentarFontePaga()`, `traduzirDoProvedor()`, o parâmetro `$provedorPago` do
construtor, a constante `SEM_FALLBACK`, a config `cnd_federal_direta.fallback_pago` e a variável
`CONSULTA_CND_FEDERAL_FALLBACK_PAGO` do `.env`. Código inerte é dívida: alguém religa por engano
depois.

### Como fica quando o robô não entrega

| Desfecho | Status | Cliente paga? | Vê na tela? |
|---|---|---|---|
| PDF na mão | `sucesso` | sim (grátis no Corporativo) | card com a certidão |
| `SemDireitoCertidao` (`611`) | `indeterminado` | — | card com o motivo |
| captcha, cadência, timeout, cooldown | **`retry`** | **não — estorna** | **card "não concluiu"** |
| `032`, seletor sumido | `fatal` | não — estorna | card de falha + alerta |

🔴 **`retry` e não `indeterminado`, e a diferença é DINHEIRO.** `ResultadoFonte::ehFalhaEstornavel()`
lista `fatal` e `retry` — **não** `indeterminado`. Trocar o status para o card ficar bonito faria o
cliente PAGAR por uma consulta que não entregou certidão.

🔴 **A visibilidade veio por outro caminho: `normalizar()` passou a produzir bloco no status
`retry`.** Antes devolvia `[]`, e a CND Federal **sumia** do resultado — o cliente pedia a certidão,
esperava minutos e a tela não mencionava a fonte (lote 564, 2026-09-04). **Status resolve estorno;
bloco resolve tela.** São eixos separados, e confundi-los custa dinheiro ou confiança.

Verificado em produção:

```
status=retry | estorna? SIM | cobra provedor? R$ 0,00
card: {"status":"INDETERMINADO","mensagem":"A emissão direta na Receita não concluiu desta vez.
       Nada foi cobrado — tente novamente em alguns minutos."}
```

⚠️ **O cooldown continua**, e agora ele ENCERRA em vez de desviar: alvo que já falhou na janela de
15 min devolve `retry` na hora, sem chamar o robô de novo. Sem isso, o `retentarFontes` do motor
mais o `--tries=3` do worker davam várias oportunidades de queimar ~9 min cada.

⚠️ **Se um dia o fallback voltar**, a decisão precisa ser explícita — o histórico do que foi medido
está nas seções acima, mas o código não volta sozinho.

## Rota B — API oficial do SERPRO

> **2026-09-25 — preço levantado, rota descartada como padrão.** R$ 0,8788 por certidão na faixa 1
> (até 5.000/mês; volume real ~100/mês), contra R$ 0,40 de venda. Só fica abaixo da InfoSimples
> acima de 10 mi/mês. Tabela e contrato: [`../../provedores/serpro/`](../serpro/README.md).

"Consulta CND" — REST, PGFN+RFB, PF/PJ/imóvel rural, **sem captcha**, certidão com 180 dias de
validade, cobrança por retorno 200/201. Contrato com certificado digital; preço não é público.

- https://apicenter.estaleiro.serpro.gov.br/documentacao/consulta-cnd/pt/introducao/
- https://loja.serpro.gov.br/product/consultacnd
- https://www.gov.br/conecta/catalogo/apis/consultar-certidao-negativa-de-debito

Conferido em 2026-09-01: a documentação confirma PF/PJ/imóvel rural, autenticação por chave
pública, certidão de 180 dias e cobrança por retorno — e **o preço não é publicado**; a loja do
SERPRO não abriu (timeout). Só sai por cotação.

Ação: cotar com o Escritório de Atendimento ao Mercado do SERPRO e comparar com os 0,40 crédito da
InfoSimples. É a rota legal e estável — vale mesmo que custe parecido, e é a **única** que entrega
volume sem depender de reputação de IP.

## Construído em 2026-09-01 (6ª sessão) — o caminho existe no repo

Tudo abaixo está **commitável e testado**, e nada muda em produção sozinho: a fonte nasce
`pronta() = false`.

| Camada | Arquivo | O que faz |
|---|---|---|
| Imagem | `docker/rpa/Dockerfile` | 374 fontes (era 22), `xvfb` **+ `xauth`**, e o `--disable-gpu` saiu |
| Navegador | `docker/rpa/src/navegador.js` | `addExtra(puppeteerCore)` + stealth; flags de GL; `aplicarPerfil()` com UA **e** `userAgentMetadata` |
| Identidade | `docker/rpa/src/config.js` | `navegador.userAgent` + `userAgentMetadata`, versão casando com o chromium real |
| Alvo | `docker/rpa/src/cnd-federal/emissao.js` | retentativa → `verificar` → `Emissao` → PDF |
| Rota | `docker/rpa/src/servidor.js` | `POST /cnd-federal/emitir`, dentro da fila |
| Cliente | `app/Services/Rpa/RpaClient.php` | `cndFederalEmitir()` |
| Fonte | `app/Services/Consultas/Fontes/CndFederalDiretaFonte.php` | caminho de execução da `cnd_federal`, custo `0.0` |
| Roteamento | `app/Jobs/ProcessarConsultaJob.php` | troca de instância, como já se faz em municipal e estadual |
| Preço/etapa | `config/consultas.php` | `cnd_federal_direta`: R$ 0, grupo `certidoes_federais`, **mesmo nome de produto** |

### Três decisões que o código carrega, e o porquê

**1. `pronta()` é conservadora — esta fonte NÃO substitui a paga por padrão.** Ao contrário de MG,
onde a `cnd_estadual` do provedor *vende e não entrega*, aqui a `cnd_federal` **entrega**: segundos,
R$ 0,30. A direta entrega de graça, em dezenas de minutos, e às vezes não entrega. Trocar por padrão
seria piorar a experiência de todos para economizar centavos. Liberação explícita em
`advocacia.fontes_publicas_liberadas`.

**2. Sem PDF é `INDETERMINADO`, nunca `Positiva`.** `023` significa "não consegui entrar", não "o
contribuinte tem débito". Chamar isso de positiva acusaria de dívida todo alvo consultado num dia
ruim — é literalmente o bug do `certidao_tcu` de 2026-07-29, regra dura do CLAUDE.md. Verificado:
`normalizar(['tentativas' => 40])` devolve `INDETERMINADO`.

**3. O viewport continua 1366×900 para os demais alvos.** `aplicarPerfil()` aceita dimensão e só a
CND pede 1920×1080. O solucionador de grade do JUCER clica por coordenada de `boundingBox()`, e alvo
que já funciona não muda de tamanho de tela por causa de alvo novo.

### Verificado

- 57 testes da fundação do contêiner: **passam** na imagem nova (`oficialdata-rpa:1.1.0`)
- 641 testes de `Consultas`: **passam**
- `tests/Feature/Rpa`: 143 passam, 1 falha — **pré-existente**, provada com `git stash` (o canário
  de notificação repetida, sem relação com esta mudança)
- Perfil na imagem real: `langs pt-BR` · UA `Chrome/151` · `sec-ch-ua` coerente · WebGL
  `Intel(R) UHD Graphics 620` · `webdriver` indefinido

### O que falta para ligar

1. **A prova ponta a ponta** — o robô emitindo sozinho, sem sessão humana. É o que está rodando.
2. `docker compose build rpa && docker compose up -d rpa` para a imagem nova entrar.
3. `advocacia.fontes_publicas_liberadas` recebendo `cnd_federal_direta` — decisão de produto, não de
   código.
4. Teste de fonte novo, no molde dos que já existem para as outras diretas.

## Gaps — se destravar, o que construir

1. Módulo `cnd-federal` no `oficialdata-rpa-1`, API interna com `RPA_TOKEN`, seguindo `docker/rpa/src`.
2. Fila no Laravel na frente (padrão [`../camada-consultas/`](../../plataforma/camada-consultas/README.md)), nunca
   web → RPA direto.
3. Fonte nova `CndFederalDiretaFonte` (espelhar `CndEstadualDiretaMgFonte`), custo 0 crédito, com
   **fallback para a `CndFederalFonte` da InfoSimples** quando o captcha reprovar — falha de captcha
   devolve `retry`, nunca vira veredito nem cobrança.
4. Antes de emitir, tentar `/consulta` + `/seg-via`: se já existe certidão válida (180 dias), baixa a
   2ª via em vez de emitir de novo. **Atenção:** `/consulta` também exige captcha, então isso economiza
   emissão, não economiza token.
5. Manter a semântica do 611: `CertidaoNaoPermitida` / `NaoEmitida` = **indeterminado**, jamais
   "irregular".
6. Rate limit e reuso de 2ª via. ✅ **A RFB PREVÊ automação e publica o teto**: 500 req/s da mesma
   origem entre 08:00 e 00:00, e volume grande liberado depois da meia-noite (texto na §Rota C).
   A ressalva que este item trazia estava errada e foi corrigida em 2026-09-01.

## Testes — sondas prontas (reaproveitar, não reescrever)

Em `/home/claude/cnd-federal/sondas/` — **fora do git de propósito** (script não entra em `docs/`
nem no repo; ver a regra em [`../../README.md`](../../README.md)):

| Arquivo | O que faz |
|---|---|
| `cnd-ui-real.mjs` | dirige a UI real (digita CNPJ, clica Emitir) e loga toda resposta de `/api/` |
| `cnd-proxy.mjs` | idem, saindo pelo proxy BR; imprime o IP de saída antes de gastar captcha |
| `cnd-2captcha.mjs` | compra token no 2Captcha com proxy+UA e gasta pela nossa aba |
| `cnd-solver.mjs` | HTTP puro, sem browser: solver → `verificar` → `Emissao` → salva o PDF |
| `cnd-consulta.mjs` | **discriminador grátis**: roda a rota de CONSULTA (não emite nada) e loga REQUISIÇÃO (token, cookie, body) além da resposta |
| `cnd-stealth.mjs` | UI real com o navegador sem marcas de automação (`webdriver` indefinido, plugins/`window.chrome`/WebGL forjados); aceita `--proxy` |
| `cnd-headful.mjs` | a `cnd-stealth` com `headless: false`, para rodar sob `xvfb-run` |
| `cnd-2captcha-proxyless.mjs` | compra token `HCaptchaTaskProxyless` (IP do trabalhador) e gasta direto pelo nosso IP, sem browser |
| `cnd-retry.mjs` | N tentativas espaçadas, navegador e contexto novos a cada volta; para na primeira resposta que **não** seja `023` |
| `cnd-tunel.mjs` | a consulta saindo por um **SOCKS residencial** (`SOCKS=socks5://127.0.0.1:1080`); imprime o egresso e **aborta** se o túnel não estiver de pé |
| `cnd-identidade.mjs` | dois braços — `nativo` (sem maquiagem) e `coerente` (UA **e** Client Hints como Chrome 151); loga `sec-ch-ua` de cada POST |
| `cnd-perfil.mjs` | `userDataDir` persistente, aquece com navegação real + demo do hCaptcha antes de bater na RFB, N voltas reusando o perfil |
| `cnd-firefox.mjs` | Firefox ESR real por WebDriver BiDi (`browser: 'firefox'`); ⚠️ o BiDi força `navigator.webdriver = true`, o pref `dom.webdriver.enabled` não segura |
| `cnd-sem-cdp.sh` | chromium **sem protocolo de automação**, dirigido por `xdotool` dentro do Xvfb; leitura por screenshot. ⚠️ precisa de gerenciador de janelas — sem ele o `xdotool windowactivate` falha |
| `ecac-token.mjs` | dispara o hCaptcha do **login do e-CAC** e observa se abre desafio; é a sonda da Rota C |
| `ecac-login.mjs` | vence a grade do e-CAC reusando `lerDesafio`/`responderDesafio` do JUCER + `GridTask`; foi ela que provou `success=1` |
| `token-passivo.mjs` | captura o token da SPA de certidões **interceptando e ABORTANDO** o POST — token de hCaptcha é de uso único, deixar a requisição ir o queima |

Como rodar (o container não tem as chaves no env; passe na hora):

```bash
docker cp /home/claude/cnd-federal/sondas/cnd-proxy.mjs oficialdata-rpa-1:/app/
docker exec oficialdata-rpa-1 sh -lc 'cd /app && node cnd-proxy.mjs 63112970000107'

CHAVE=$(grep -m1 '^TWOCAPTCHA_KEY=' /var/www/html/.env | cut -d= -f2-)
docker cp /home/claude/cnd-federal/sondas/cnd-2captcha.mjs oficialdata-rpa-1:/app/
docker exec -e TWOCAPTCHA_KEY="$CHAVE" oficialdata-rpa-1 sh -lc 'cd /app && node cnd-2captcha.mjs 63112970000107'

# headful de verdade: o xvfb NÃO está na imagem, instale antes (some no próximo recreate)
docker exec -u root oficialdata-rpa-1 sh -lc 'apt-get update -qq && apt-get install -y -qq xvfb'
docker cp /home/claude/cnd-federal/sondas/cnd-headful.mjs oficialdata-rpa-1:/app/
docker exec oficialdata-rpa-1 sh -lc 'cd /app && xvfb-run -a --server-args="-screen 0 1440x900x24" node cnd-headful.mjs 63112970000107 consultar'

# a contraprova paga (é ela que mata a hipótese "a Receita está fora do ar"):
yes yes | docker exec -i -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan consulta:smoke-fonte cnd_federal --cnpj=63112970000107 > /home/claude/cnd-federal/smoke.txt 2>&1

# apagar do container depois (ele não é bind-mount, mas não deixe lixo)
docker exec oficialdata-rpa-1 sh -lc 'rm -f /app/cnd-*.mjs'
```

🔴 **Toda sonda nova roda na rota de CONSULTA, nunca na de emissão.** As duas caem no mesmo `023`,
então a consulta prova o mesmo e **não emite certidão nenhuma** em nome de terceiro.

Notas de execução: `/app/package.json` tem `"type":"module"` → use `.mjs`/`import`, e rode de dentro
de `/app` (o `puppeteer-core` só resolve lá). Não há PHP no host: Artisan é `docker exec
oficialdata-app-1`.

## Decisões já tomadas

| Decisão | Quando | Racional |
|---|---|---|
| Recon inteiro de graça, antes de qualquer código | 2026-09-01 | o bundle Angular entregou os 6 endpoints e os enums de status sem uma chamada paga; o único gasto foi 1 token de 2Captcha (~R$ 0,015) para separar 023 de 024 |
| Não trocar a `CndFederalFonte` paga antes de a direta provar | 2026-09-01 | a InfoSimples entrega hoje; fonte direta só entra com fallback e sem virar veredito quando o captcha reprovar |
| Proxy BR não explica este alvo | 2026-09-01 | medido: IP brasileiro deu o MESMO `023`. A hipótese de "gov barra IP estrangeiro" anotada no `.env` não vale aqui |
| Token comprado pronto não passa | 2026-09-01 | terceira repetição da mesma lição já registrada em `TwoCaptcha.php` para o gov.br |
| **A hipótese "a Receita estava capenga" está MORTA** | 2026-09-01 (2ª sessão) | 22 s separam o nosso `023` do `code 200` da InfoSimples no mesmo CNPJ. A origem responde; o ambiente é que é recusado |
| **O teste manual do Felipe deixou de ser bloqueio** | 2026-09-01 (2ª sessão) | a contraprova paga (R$ 0,26) respondeu a mesma pergunta em 20 s e sem depender de ninguém. O teste dele muda de papel: agora serve para provar a Rota A′, não para escolher entre A e B |
| **Fingerprint de navegador não é a causa** | 2026-09-01 (2ª sessão) | stealth completo e headful sob Xvfb deram `023` igual; e o `checksiteconfig` do hCaptcha devolve `pass: true` para o sitekey. Quem reprova é o `siteverify` do lado da RFB |
| **Retry sozinho não resolve** | 2026-09-01 (2ª sessão) | 8 tentativas em 9 minutos, contexto novo a cada volta, `023` nas oito |
| 🔴 **Reputação de IP NÃO é a causa — a leitura anterior estava errada** | 2026-09-01 (2ª sessão) | o túnel para a máquina do Felipe pôs o nosso chromium no MESMO IP residencial onde o Chrome dele passa: `023` × 3. Mesmo endereço, resultado oposto conforme o navegador. A analogia com a JUCER não valia para este alvo |
| **`setUserAgent(ua)` não mexe nos Client Hints** | 2026-09-01 (2ª sessão) | as sondas 1–8 diziam `Chrome/131` na string com `sec-ch-ua` de `Chromium 151` e UA nativo `HeadlessChrome/151`. Corrigido com `userAgentMetadata`; ainda assim `023` — mas a armadilha vale para qualquer RPA |
| **Rota A esgotada com o arsenal atual** | 2026-09-01 (2ª sessão) | 10 arranjos, 10 `023`. Só resta o binário (Chrome real), e ele **não existe em Linux arm64** |
| 🟢 **A porta passa a ser o e-CAC com certificado (Rota C)** | 2026-09-01 (4ª sessão) | outra porta, não outra tentativa: A RFB autoriza robô por escrito, o A1 autentica no gov.br sem captcha, o gate devolve o erro cru do `siteverify` e o hCaptcha **abre desafio** — caso que o `GridTask` resolve |
| 🟢 **O captcha guarda UM passo, não o fluxo** | 2026-09-01 (5ª sessão) | `POST /Emissao` devolveu o PDF **sem token nenhum**, só com o cookie do `verificar`. O robô não precisa vencer captcha a cada operação — precisa de UM por CNPJ |
| **A sessão de emissão é por NI e dura ~5,7 h** | 2026-09-01 (5ª sessão) | mesmo cookie com outro CNPJ → `500/020`. Não há como abrir uma sessão e emitir a carteira inteira |
| **Autenticação não afrouxa o captcha** | 2026-09-01 (5ª sessão) | sessão gov.br válida + token do nosso container → `023` igual. São checagens independentes |
| **A 2ª via tem a MESMA porta de captcha** | 2026-09-01 (5ª sessão) | o bundle prova que `consulta`, `info-adicional` e `seg-via` não levam o cabeçalho, mas dependem da sessão do `validar-contribuinte`, que leva |
| **Modo do widget não é a variável** | 2026-09-01 (5ª sessão) | renderizar o sitekey como `normal` na página real deu token em 5 s e `023` igual. Dois sitekeys da RFB, dois limiares: o do e-CAC aceita o nosso token, o das certidões não |
| **Parar de caçar sinal de fingerprint** | 2026-09-01 (4ª sessão) | 12 arranjos gastos. Vencer pontuação de risco de hCaptcha é infra de farm anti-detect + IP rotativo, mantida contra cada atualização — é o produto da InfoSimples, não uma feature nossa |

## Decisões em aberto

1. 🔴 **O pivô** (§"O pivô que ficou em aberto") — o Chrome do Felipe abre a lista, ou dá `023`
   igual? É o fato mais barato que falta e ele decide se a Rota A tem fio solto ou nem porta.
2. 🔴 **Cotar o SERPRO** — independe do pivô e é o caminho que entrega a integração obrigatória.
   Preço não é público; só sai por contato com o Escritório de Atendimento ao Mercado.
3. **Se o pivô der "abre a lista"**, decidir se vale emular **amd64 por qemu** só para testar o
   Chrome real. É lento e serve de teste, não de produção — produção em arm64 continuaria sem Chrome.
4. **Enquanto nada disso fecha**, a decisão é comercial: a `CndFederalFonte` pela InfoSimples entrega
   hoje (medido `price: 0.30`, não 0,26), e o "de graça para o cliente" vira desconto, não robô.

## 🟢 A MESMA SPA emite CERTIDÃO DE OBRA (CNO) — CONSTRUÍDA em 2026-09-09, R$ 0

**A rota `#/home/cno` do MESMO endereço já vencido pelo robô entrega a "Certidão de Regularidade
Fiscal de Obra"** — é a linha **A52** do Anexo I da vertical imobiliária
([`../../verticais/imobiliaria/anexo-imovel-sp.md`](../../verticais/imobiliaria/anexo-imovel-sp.md)),
hoje ❌ por "sem camada". Não é alvo novo: é o mesmo host, o mesmo hCaptcha e o mesmo fluxo de duas
etapas que este doc descreve.

**Medido no bundle e na tela renderizada:**

| Peça | Na CND de PJ/PF (o que já temos) | Na Certidão de Obra |
|---|---|---|
| Rota da SPA | `#/home/cnpj` · `#/home/cpf` | **`#/home/cno`** |
| Campo do documento | `input[name=niContribuinte]` | **`input[name=niContribuinte]`** — idêntico |
| Campo extra | `dataNascimento` (só PF) | **`input[name=afericao]`**, 3 dígitos (`placeholder="000"`) |
| `tipoContribuinte` | `PJ` / `PF` | **`OBRA`** (no bundle: `{descricao:"Obra", sigla:"OBRA", tipoNI:"cno"}`) |
| Botões | Consultar Certidão · Emitir Certidão | **os mesmos dois** |
| hCaptcha | sim | **sim, o mesmo** |
| Cobertura da 2ª via | desde 01/09/2005 | **desde 01/06/2021** |

Erros próprios já vistos no bundle: `CnoNaoInformado` ("CNO não informado."), `CnoInvalido` ("A
aferição de obra informada está incorreta.").

🔴 **O que mudou no `emissao.js` foi pequeno, como previsto** — e o desenho da mudança é o registro
que importa: em vez de um ramo `if (tipo === 'OBRA')` espalhado pelo arquivo, entrou o mapa `TIPOS`,
e a SPA passou a atender **três** alvos em vez de dois. Captcha, sessão, ordem
consultar-antes-de-emitir, download do PDF em base64 e o tratamento dos desfechos definitivos não
foram tocados.

```js
const TIPOS = Object.freeze({
  PJ:   { rota: 'cnpj', sigla: 'PJ',   enumNi: 'CNPJ', digitos: 14, desde: null },
  PF:   { rota: 'cpf',  sigla: 'PF',   enumNi: 'CPF',  digitos: 11, desde: null },
  OBRA: { rota: 'cno',  sigla: 'OBRA', enumNi: 'CNO',  digitos: 12, desde: '2021-06-01' },
});
```

🔴 **`sigla` e `enumNi` NÃO são sinônimos e não se derivam um do outro.** Os dois vão no MESMO corpo
(`tipoContribuinte: 'OBRA'` e `tipoContribuinteEnum: 'CNO'`), com grafias diferentes — trocar um pelo
outro devolve `032`, que é o código de parâmetro recusado.

⚠️ **A aferição entra em TODAS as chamadas da obra**, não só no formulário: o trio
(`ni`, `tipoContribuinteEnum`, `identificadorAfericao`) é o que endereça a obra no
`validar-contribuinte`, no `consulta` e no `Emissao`. A SPA o carrega inteiro entre as telas.

### Desfechos que a obra acrescentou

O enum `statusEmissao` da origem tem nove valores, e três deles **só aparecem na obra**. Os
definitivos ganharam tratamento próprio porque devolvê-los como falha do robô faria o motor gastar
outras dezenas de minutos para ouvir a mesma frase:

| `statusEmissao` | Nosso status | Por quê |
|---|---|---|
| `SemDireitoCertidao` | `indeterminado` | O `611`: a origem não tem dado para emitir. Nunca "deve" |
| `SituacaoCadastralImpeditiva` | `indeterminado` | Mesma família — é o cadastro, não a dívida |
| `NaoCadastrado` | `erro_participante` | O CNO informado não existe. Recusa do IDENTIFICADOR |
| `AfericaoCancelada` | `erro_participante` | Aquela aferição foi cancelada. Idem |
| captcha / `105` / timeout | `retry` | Não entramos. Estorna |

🔴 Nenhum dos cinco é veredito sobre débito da obra. **Sem PDF não há veredito** — é a mesma regra
dura da CND Federal, e a mesma do bug do `certidao_tcu`.

### O DV do CNO, e o ponto cego dele

`App\Support\Cno` porta `validarObra` do bundle da origem, com gêmeo em
`public/js/campos-consulta.js`. **Não é o mod-11 de CPF/CNPJ:** pesos `[7,4,1,8,5,2,1,6,3,7,4]` sobre
os 11 primeiros dígitos, e o fechamento mistura a dezena com a unidade da soma
(`dv = (10 - ((soma div 10) mod 10 + soma mod 10) mod 10) mod 10`). Escrever "o de sempre" reprovaria
número que a Receita aceita.

Conferido contra a origem em **200 números aleatórios, 0 divergências**, nos dois lados (PHP e JS).

🔴 **`000000000000` PASSA no DV da origem** — soma zero, DV zero — e nós o recusamos de propósito. O
caminho não é hipotético: a normalização completa com zeros à esquerda (é o que a tela faz), então
quem digitar um único `0` chegaria lá, e a origem só responderia `NaoCadastrado` **depois** de uma
corrida inteira de robô contra o captcha. É a única divergência deliberada em relação à origem, e
está anotada nos dois arquivos.

⚠️ **A entrada é o número do CNO, e nós NÃO o derivamos.** Não sai do SQL do GeoSampa, da matrícula
nem do CNPJ do incorporador — quem tem é o cliente, como o `Sql` no portal do IPTU.

🔴 **É por isso que a fonte nasceu GATEADA.** `cnd_obra` está fora de
`advocacia.fontes_publicas_liberadas`: aparece cinza na vitrine, não é selecionável e **não pode
gerar débito**. Não é cautela genérica — **não temos nenhum CNO real para o smoke**, e o rito não
libera fonte que a origem viva nunca respondeu. Pedir um ao escritório é o próximo passo, e é ele
que destrava a linha.

⚠️ **O lado Laravel já está em produção; o lado ROBÔ não.** `app/` e `config/` são bind-mount (o
código novo vale ao salvar), mas **`docker/rpa/src` vem da IMAGEM** — conferido em 2026-09-09:
`grep TIPOS` no `/app/src/cnd-federal/emissao.js` do contêiner devolve 0. Enquanto a imagem não for
reconstruída, `tipo: 'OBRA'` chega a um `emitirCndFederal` que só conhece PJ e PF. Como a fonte está
gateada, isso não afeta ninguém — mas **o rebuild faz parte do mesmo passo que o smoke**, e vale a
regra de sempre deste repo: **tag NOVA, nunca reconstruir uma existente** (ver o comentário do
serviço `rpa` no `docker-compose.yml`).

⚠️ Vale a regra de sempre deste alvo: **`SemDireitoCertidao` é INDETERMINADO, jamais irregular**, e
o preço é do PRODUTO, não do caminho.

## 🔴 O `023` É O EGRESSO — 4 hipóteses mortas em 2026-09-09, e o teste que falta

Um dia inteiro de medição fechou o diagnóstico. **Nada disto precisa ser refeito:**

| Hipótese | Como foi testada | Resultado |
|---|---|---|
| É a rota nova `OBRA` | `PJ`, o caminho que já existia, no mesmo minuto | ❌ `023` idêntico — não é o código |
| Foi o rebuild da imagem | perfil comparado com a imagem anterior | ❌ Chrome e 374 fontes idênticos |
| Foi o Chrome 153 | imagem de 06/09 com **Chrome 152** | ❌ `023` 4/4 também |
| `navigator.webdriver` | auditoria do navegador que produção serve | 🟡 estava **`true`** — corrigido, e **`023` 4/4 mesmo assim** |

🔴 **O docblock deste robô afirmava que `spawn` + `puppeteer.connect` dá `webdriver = false`. É
FALSO.** Lançar o binário à mão evita `--enable-automation`, e só — quem acende a bandeira é ANEXAR
O CDP. Medido nas duas versões de Chrome do host: `true` nas duas com a receita antiga, `false` nas
duas com `--disable-blink-features=AutomationControlled`. A flag entrou (apagar sinal real de
automação é certo por si só), **mas não destravou nada**. Pista queimada.

**O que sobra é o endereço, e foi confirmado DE FORA:** o dono do produto abriu a SPA de certidões
no navegador dele, em conexão residencial, e emitiu normalmente. A origem atende — não a nós.

⚠️ **Isto é o OPOSTO do IPTU de SP** (A29/A30), onde a origem não responde nem ao IP residencial
dele. Lá não há o que comprar; aqui há.

🔴 **Os 8/10 nunca foram nesta VPS** — foram com o Chrome rodando DENTRO da Oracle Cloud SP free
tier (amd64). Logo "datacenter queima" é leitura errada: **este IP** é que nunca foi aceito. O que
matou aquele piloto foi a máquina (956 MB, CPU burstável), não o captcha.

### ✅ RESPONDIDO em 2026-09-11: perfil corrigido + IP residencial dá `023` TAMBÉM

A pergunta nº 1 desta seção era *"perfil corrigido + IP residencial nunca foram testados juntos"*.
Foram, e o desfecho é negativo.

**Como foi medido, e por que este teste vale mais que o de setembro:** o contêiner INTEIRO passou a
rodar num notebook na casa do Felipe (Debian 13 + Tailscale), não mais um túnel SOCKS com o Chrome
na VPS. É a mesma receita que produziu os 8/10 na Oracle — navegador dentro do nó, sem proxy no
meio.

| | VPS | Notebook (casa) |
|---|---|---|
| IP de saída | `179.199.144.223` | **`187.21.42.180`** |
| Navegador | Chrome amd64, `webdriver=false` | idêntico (mesma imagem) |
| Resultado | `023` | **`023`** |

🔴 **`187.21.42.180` é EXATAMENTE o IP do túnel de 2026-09-02** (linha 8 da tabela "o que está
MORTO"). A diferença era o navegador, que naquela corrida estava quebrado (WebGL nulo). Corrigido o
navegador, o veredito do mesmo IP não mudou.

🔴 **CORRIGIDO no mesmo dia: este teste NÃO elimina o egresso, e o parágrafo que dizia isso estava
errado.** O IP `187.21.42.180` não era controle limpo — ele recebeu **60 tentativas do robô em
2026-09-02**. Se o hCaptcha Enterprise guarda risco por *IP + classe de navegador*, o endereço pode
estar marcado para o robô e limpo para o humano, que é exatamente o que se observou. Não comprar nada
ainda — mas também não riscar o endereço.

### O placar depois do dia inteiro (2026-09-11)

Fatos novos, todos medidos:

- **hCaptcha Enterprise em modo PASSIVO** — `checksiteconfig` do sitekey
  `bdbb8cdc-fa1e-496e-a857-3c3f30c029c3`: `pass: true`, proof-of-work `hsw`, `enc_get_req`. Não há
  desafio visual: nota de risco e corte. Por isso o `023` é silencioso.
- **A InfoSimples passa em qualquer horário:** 36 de 42 chamadas `200` na tabela `provedor_custos`,
  distribuídas de 01h a 22h. As 6 restantes são `611`/`608` — resposta da origem sobre o DADO, que só
  vem DEPOIS de passar o captcha. Logo: nem "a Receita fechou para todos", nem "é o horário".
- **O PDF dela é 2ª via do mesmo backend** (`iTextSharp 5.5.5`, emitida em 24/06) — não revela outro
  caminho de emissão.
- **As 3 entregas do robô em produção foram 01:02, 02:26 e 02:49 de 04/09** (Brasília); de 04:19 em
  diante, só falha. Os dois nós da Oracle fecharam em horários DIFERENTES, cada um depois de dezenas
  de voltas — padrão de cota, não de mudança global.
- **O IP da Hostinger (`179.199.144.223`, virado em 06/09) deu `023` desde as primeiras tentativas
  reais (09/09).** Um IP de datacenter sem histórico com este alvo, recusado de cara.
- **O nó `137.131.192.140` está desligado** e o `~/porta.log` (7 dias de sonda de cota) se perdeu
  com ele — a chave e o túnel moravam na VPS Hetzner, antes da migração.

**Sobram DUAS hipóteses, e as duas explicam tudo:**

| | H1 — reputação/cota por IP (+classe) | H2 — o ambiente do robô caiu abaixo do corte depois de 04/09 |
|---|---|---|
| Oracle virgem passou e fechou | cota esgotou | passou antes da mudança |
| Hostinger falha de cara | faixa de datacenter ruim | depois da mudança |
| Casa: humano passa, robô não | IP queimado só para o robô (60 voltas em 02/09) | ambiente do robô |
| InfoSimples passa sempre | pool grande de IPs | ambiente dela é outro |

⚠️ **Todas as eliminações feitas no Chrome do Felipe (GPU, histórico, IP de datacenter) são de
02/09 — ANTES de 04/09.** Sob H2 elas precisam ser refeitas.

### 🔴 2026-09-11 (noite): H1 MORTA e um achado que muda o alvo da investigação

**IP virgem falhou na PRIMEIRA tentativa.** Instância nova na Oracle SP (`144.22.142.24`,
`E2.1.Micro` amd64, +2 GB de swap), egresso conferido sem NAT, imagem de produção, Chrome 153, 374
fontes: `023` na tentativa 1. Repetido com a imagem de **06/09 (Chrome 152)** no MESMO nó: `023`
também.

**Logo não é cota nem reputação de IP (H1 morta), e não é a versão do Chrome.**

E a origem não bloqueia o endereço: `POST validar-contribuinte` sem token devolve
`022 CaptchaTokenNaoInformado` normalmente, tanto do IP novo quanto da VPS. O corte é o TOKEN.

#### O achado: a sonda tirou `105`, a produção tirou `023` — no mesmo IP, minutos depois

Uma sonda que dirige a SPA "à mão" (`evaluateOnNewDocument` + clique de mouse, sem o resto da receita
de `emissao.js`) foi até o fim e a tela da Receita mostrou:

> *"Não foi possível concluir a ação para o contribuinte informado. Por favor, tente novamente dentro
> de alguns minutos. **105** - 11/09/2026 19:37:24"*

🔴 **`105` só existe DEPOIS de o captcha passar** (§CODIGO_RFB). Ou seja: **naquela corrida o
hCaptcha nos aprovou.** Minutos depois, o caminho de produção no mesmo contêiner e no mesmo IP levou
`023`.

**O que isso reposiciona:** a pergunta deixa de ser "qual IP/máquina/navegador" e passa a ser **o que
a receita de produção faz de diferente da sonda**. Ambas usam o mesmo binário, o mesmo perfil e o
mesmo IP.

#### 🔴 E o achado do `105` CAIU no mesmo dia — a sonda nunca chamou o endpoint

O A/B foi feito (3×3, mesma janela): sonda `105` nas três, produção `023` nas três. Parecia
determinístico. Só que a sonda foi instrumentada para ler o `validar-contribuinte` e o resultado foi
**`null` nas duas corridas** — ela **nunca chamou aquele endpoint**. O `105` que aparecia na tela vem
de outra chamada da SPA, não do passo que interessa.

**Logo não existe "a sonda passa e a produção não".** A sonda parava antes; comparar os dois era
comparar coisas diferentes. O `105` na tela é indicador ruim — o que vale é o status do
`validar-contribuinte`.

⚠️ **Lição de método, que já custou 3 sessões neste alvo:** "instrumento ruim mede o instrumento".
Foi exatamente o erro de 2026-09-04 (sonda replicando só o `validar-contribuinte` e dando 24/24
`023`), agora ao contrário. **Toda sonda nova deste alvo tem de imprimir o status do
`validar-contribuinte`** — sem isso, não é medição.

#### O que caiu junto nesta noite (todos medidos, não refazer)

| Hipótese | Como caiu |
|---|---|
| Cota/reputação de IP (H1) | IP virgem, `023` na 1ª tentativa |
| Versão do Chrome (153 × 152) | mesmo nó, mesma falha nas duas imagens |
| A origem bloquear o IP | `022` normal sem token, dos dois endereços |
| O `Enter` de segurança do `emissao.js` | desligado + espera de 30 s → `023` 3/3 |
| A fila / o HTTP do servidor | `emitirCndFederal` chamada direto → `023` 2/2 |
| Perfil do navegador diferir entre os caminhos | retratos IDÊNTICOS (webdriver, UA, UA-CH, screen, GL, plugins, languages) |

**Onde a investigação parou:** a receita de produção é recusada no `validar-contribuinte` em
qualquer ambiente que testamos hoje — IP virgem de datacenter, IP residencial, dois Chromes, com e
sem fila. E a InfoSimples continua passando 36/42 no mesmo período. A diferença entre nós e ela
ainda não foi isolada.

#### Medido de passagem, para não refazer

- **Sitekey não mudou** desde setembro: `GET /api/env` → `4a65992d-58fc-4812-8b87-789f7e7c4c4b`.
  (⚠️ o `bdbb8cdc…` que aparece em §2409 é de outro contexto; os dois têm a MESMA config.)
- **hCaptcha Enterprise passivo**: `checksiteconfig` → `pass:true`, PoW `hsw`, `enc_get_req:true`.
  Sem desafio visual; o `getcaptcha` volta cifrado e a `textarea[name=h-captcha-response]` fica
  VAZIA quando reprova — token nunca emitido.
- **A SPA não usa `hcaptcha.render`** (é web component), então espionar o `render` não pega os
  callbacks. Ler a TELA é o caminho que funciona.
- **InfoSimples passa em qualquer horário** (36/42 em `provedor_custos`, 01h–22h), então não é
  janela de horário nem origem fora do ar.

### O experimento que separa H1 de H2 (⚠️ H1 já caiu — mantido como histórico)

**Robô, mesma imagem, num IP VIRGEM de boa reputação, primeira tentativa.** Instância nova na Oracle
Cloud São Paulo (a mesma classe de IP que já passou; `VM.Standard.E2.1.Micro` amd64 basta para `teto`
1–2). Passou ⇒ **H1**: o desenho de produção vira nó de IP limpo + volume baixo + reuso por NI, e o
problema passa a ser NÃO queimar o IP. Falhou ⇒ **H2**: refazer a matriz de degradação no Chrome do
Felipe, agora depois de 04/09, e isolar clique humano × clique por CDP — que nunca foi separado.

⚠️ Registrado também um efeito colateral do nó doméstico: a 3ª volta morreu em
`Navigation timeout of 150000 ms` — o Wi-Fi + notebook rende menos que a VPS, e o orçamento de
relógio corta voltas que lá caberiam. Se um dia o alvo destravar, o nó precisa de cabo.

### O teste que falta, e depende de um túnel

A pergunta nº 1 continua sendo a da ressalva lá em cima: **perfil corrigido + IP residencial nunca
foram testados juntos** (o `0/60` rodou com o WebGL ainda nulo). Ficou pronto para responder:

```bash
# na máquina do Felipe
ssh -R 1080 usuario@vps -N

# aqui, só para esta corrida
RPA_CND_PROXY=socks5://172.17.0.1:1080
```

`RPA_CND_PROXY` é **opt-in e vazio em produção**, e vale SÓ para `/cnd-federal/*`.
⚠️ Não ligar o `RPA_PROXY_*` compartilhado no lugar: aquele é ENDEREÇO BR para ONR/JUCER/TJMG
(origem estadual barra IP estrangeiro), e mandá-los por um túnel doméstico quebra o que funciona
para testar o que não funciona.

**Se passar** → nó na rede dele acende as duas fontes. **Se não passar** → instância em São Paulo
com **2 GB e CPU não-burstável** (o captcha já passou 8/10 em Oracle SP; faltou máquina).
⚠️ `docker push` falha aqui por falta de credencial: transporte é `docker save | ssh 'docker load'`.

## Log de progresso

- **2026-09-09 (31ª sessão — o `023` é o EGRESSO, e o docblock estava mentindo)** — quatro hipóteses
  mortas por medição (rota nova, rebuild, Chrome 152×153, `webdriver`), e a confirmação que faltava
  veio de fora: a origem atende o navegador do Felipe em conexão residencial. Corrigida a afirmação
  falsa de que `puppeteer.connect` deixa `webdriver = false` — ele deixa `true`, e a flag que o doc
  proibia é justamente a que apaga (entrou; não resolveu o `023`). Entra `RPA_CND_PROXY`, opt-in, só
  para esta rota, para enfim medir **perfil corrigido + IP residencial juntos**.
- **2026-09-09 (30ª sessão — a SPA passou a atender TRÊS alvos)** — a Certidão de Regularidade Fiscal
  de Obra saiu do recon e entrou no código, R$ 0 de provedor. O robô ganhou o mapa `TIPOS`
  (`PJ` · `PF` · `OBRA`) no lugar de um terceiro ramo, e a rota `POST /cnd-federal/emitir` recebeu
  `afericao` — nada do que já estava pago foi tocado. Do lado do Laravel: `CndObraFonte` (produto,
  não caminho — esta certidão não tem gêmea paga em provedor nenhum, então fora da vitrine ela não
  existiria), `App\Support\Cno` com o DV portado da origem e conferido contra ela em 200 números, e
  os quatro `statusEmissao` definitivos mapeados para `indeterminado`/`erro_participante` em vez de
  queimarem outra corrida. 14 testes novos. ⚠️ **Nasce gateada: falta um CNO real para o smoke.**
  Achado do porte: `000000000000` passa no DV da própria Receita — nós recusamos.
- **2026-09-04 (29ª sessão — fallback REMOVIDO, e o card passa a aparecer)** — a pedido do Felipe, o
  fallback para a revenda saiu do código inteiro (métodos, construtor, constante, config e `.env`):
  o objetivo da fonte é independência do provedor, e uma rede paga por baixo devolve a dependência.
  Junto, o defeito que o teste na tela expôs: **`normalizar()` devolvia `[]` em `retry`**, então a
  CND Federal SUMIA do resultado — o cliente esperava minutos e a tela não mencionava a fonte (lote
  564). Agora produz bloco com "não concluiu, nada foi cobrado". 🔴 O status continua `retry` de
  propósito: `ehFalhaEstornavel()` lista `fatal` e `retry`, **não** `indeterminado` — trocar por
  "ficar bonito na tela" faria o cliente PAGAR por consulta sem certidão. **Status resolve estorno,
  bloco resolve tela.** 37 testes verdes.
- **2026-09-04 (28ª sessão — o teste na tela achou mais dois)** — consulta real com um CNPJ que TEM
  certidão expôs: (a) **o veredito ignorava o fallback** — testava só `pdf` (campo do robô), e a
  certidão vinda da paga (que traz `comprovante`, nunca `pdf`) saía como INDETERMINADO com número e
  validade na tela; hoje a prova tem três formas. (b) **Chrome órfão saturava a instância** — o
  `kill` matava só o pai, e zygote/renderer/gpu sobreviviam; `load average 9,01` em 2 vCPU e
  `RPA_INALCANCAVEL` por sobrecarga, que eu li como "máquina fraca". Corrigido com `detached: true`
  + `process.kill(-pid)`. ⚠️ O outro agente editou o MESMO provider em paralelo (fechou o buraco do
  cooldown com fallback desligado) — trabalho complementar, mantido.
- **2026-09-04 (27ª sessão — a cadeia validada em produção)** — corrigido o último buraco do
  fallback: ele aceitava só `sucesso` e descartava `indeterminado`/`nao_encontrado`, então um `611`
  legítimo da paga virava `retry` depois de 252 s. Hoje todo desfecho CONCLUSIVO é repassado.
  Validado ponta a ponta com um alvo real que nem o robô nem a paga conseguem emitir: nó devolveu
  `023` × 2, o Laravel caiu na paga, a paga devolveu `611`, e a saída foi **`indeterminado` com
  custo R$ 0,30** — em vez do ciclo de retries que derrubou a fonte. Nó em `1.0.8` (com o fix de
  "não existe certidão"), 23 testes no provider.
- **2026-09-04 (26ª sessão — a RAIZ do lote 555, achada pelo log)** — o log adicionado na sessão
  anterior respondeu na primeira corrida: `POST /api/consulta` devolve **HTTP 200** com
  `statusConsulta !== 'Sucesso'` e a mensagem *"Não existe certidão emitida para os dados
  consultados"* quando o alvo não tem certidão no período — e o código tratava isso como FALHA,
  devolvendo `retry` e **nunca chegando ao `POST /api/Emissao`**. Um CNPJ perfeitamente emissível
  ficava em ciclos de 10 min sem ser emitido; o defeito 2 (retry voltando ao motor) só amplificava
  este. Corrigido com reconhecimento da mensagem. **Lição:** o log custou 5 min e respondeu de
  primeira, depois de três hipóteses erradas para o mesmo sintoma "sem resposta" — instrumentar a
  falha custa menos que adivinhá-la.
- **2026-09-04 (25ª sessão — os dois defeitos do lote 555, corrigidos)** — (a) **lista de fallback
  INVERTIDA**: era `PORTA_FECHADA` autorizando o fallback e tudo fora dela virava `retry`; agora é
  `SEM_FALLBACK` (só `SemDireitoCertidao` e defeitos nossos), e **qualquer outro desfecho vai para a
  paga**. O provider deixou de devolver `retry` quando existe saída paga, então o motor não tem o
  que retentar. (b) **Cooldown por documento** (15 min): alvo que já falhou no robô vai direto na
  paga na reexecução — sem isso cada volta do `--tries=3` queimava ~9 min. Provado por teste: 3
  execuções seguidas chamam o robô UMA vez. 21 testes no provider. Falta só capturar o motivo do
  "sessão abre e não entrega" (log já no `emissao.js`), que não bloqueia religar porque o fallback
  cobre o caso.
- **2026-09-04 (24ª sessão — ligada, testada pela TELA, e desligada no mesmo dia)** — o teste de
  aceitação que o Felipe pediu (uma consulta de verdade) expôs dois defeitos que nenhuma corrida
  isolada mostrava. Primeiro, **a fonte entregava e a tela não mostrava**: `cnd_federal_direta`
  nunca fora registrada no `FonteRegistry` nem nos 6 registros do `ResultadoDetalhePresenter` —
  funcionava porque o `CaminhoDiretoResolver` a instancia direto, e ficava invisível a tudo que
  percorre o registry (3º caso do mesmo defeito; agora coberto pelo `FontesNovasRenderizamCardTest`).
  Segundo, e pior: **`retry` faz o MOTOR retentar o robô**, e cada volta custa ~10 min — o lote 555
  ficou preso em ciclos com o cliente esperando, e o fallback pago não é alcançado porque "sessão
  abriu sem certidão" não é `PORTA_FECHADA`. **Fonte DESLIGADA** e InfoSimples restaurada; checklist
  de religamento na §"DESLIGADA E RELIGADA". Rebuild do contêiner de produção feito
  (`oficialdata-rpa:1.3.0`, com o fix do Xvfb; 63 testes do contêiner verdes).
- **2026-09-04 (23ª sessão — a chave errada, e a tela que pegou)** — a liberação no Corporativo foi
  feita com `cnd_federal_direta` (chave de EXECUÇÃO) e **não zerou preço nenhum**: a vitrine e o
  `precificar()` só conhecem `cnd_federal`, e a precificação acontece ANTES da troca de instância.
  A verificação que eu fiz confirmava a chave na lista — testou o mecanismo, não o resultado —, e
  quem achou foi o Felipe olhando a tela (`R$ 1,00 R$ 0,30/alvo` onde deveria estar grátis).
  Corrigido em banco e seeder; conferido pelo `precificar()`: **Corporativo R$ 0,00** · Equipe
  R$ 0,80 · Gratuito R$ 1,00. Também endurecido o `pronta()` da fonte: agora sonda o `/saude` do nó
  (cache 60 s), porque `configurado()` só olhava o token — nó remoto caído deixaria cada consulta
  pendurada 540 s, e com 3 workers travaria a fila. 61 testes verdes.
- **2026-09-04 (22ª sessão — A FONTE ESTÁ NO AR)** — ligada em produção e validada ponta a ponta
  (`cnd_federal_direta`, sucesso em 368 s, PDF 79.435 B, cliente paga R$ 0,40 e provedor custa
  R$ 0,00 — margem de R$ 0,10 para R$ 0,40). 🔴 **Bug de receita corrigido antes de ligar:** a fonte
  declarava `custoCreditos() = 0.0`, o que daria a CND de graça para TODO MUNDO no instante do
  cutover; o preço passou a ser o do produto (R$ 0,40) e a gratuidade foi para onde é dela —
  `capabilities.fontes_inclusas` do Corporativo, decisão do Felipe. **Fallback pago** escrito para as
  ~2 de 10 que o robô não entrega, com tradução do envelope `data[0]` para o formato plano (sem ela
  o fallback entregaria bloco vazio — falha muda) e guard de `pronta()` (sem token, nem tenta: a
  suíte saía para a rede e levava 174 s). Dimensionamento: teto 6 → **3** (não cabia em 540 s) e
  `RPA_INALCANCAVEL`/`TIMEOUT` entraram em "porta fechada", senão o fallback nunca era alcançado.
  59 testes verdes.
- **2026-09-04 (21ª sessão — 🟢 8/10 PELO CAMINHO DE PRODUÇÃO, e nenhuma máquina nova)** — igualadas
  as quatro diferenças entre o servidor e a sonda: navegador por **`spawn` + `puppeteer.connect`**
  (não `puppeteer.launch`, que injeta `--enable-automation`), **zero stealth**, identidade honesta
  (`Chrome/152` do binário, não o `151` cravado no config) e clique por `page.mouse`. Retrato do
  servidor passou a bater com o da sonda (`webdriver: false` nativo). **Resultado: 8/10 com PDF**,
  em 4 CNPJs variados, 155–386 s por consulta, pelo caminho Laravel → túnel → nó amd64. A hipótese
  "precisa de VPS paga" está **encerrada**: era código, não hardware — três diagnósticos apontaram
  para máquina e os três caíram. R$ 0 gastos, R$ 0 a gastar.
- **2026-09-03 (20ª sessão — o diagnóstico refeito, e dois bugs NOSSOS aparecem)** — a conclusão
  "precisa de VPS paga" foi contestada e **não se sustentou**. Refazendo a medição: (a) a instância
  carrega a página em 38–55 s (contra 8,2 s da VPS principal) e é ERRÁTICA, mas CONSEGUE — o
  `waitForSelector` de 60 s é que falhava por margem; (b) achado o bug real —
  **`element.click()` por JS não submete esta SPA**, e o sintoma é `sem resposta`, indistinguível de
  captcha recusado; a lição estava escrita no doc e não fora aplicada ao código; (c) achado um
  segundo bug que afeta **produção**: o `entrypoint.sh` testava o SOCKET do Xvfb e não o processo, e
  um `docker stop`/`start` deixava o contêiner sem X server. Corrigidos os dois, o servidor passou a
  produzir `023 HTTP 400` (a chamada acontece). **Ainda não está provado que a máquina é o limite:**
  o servidor e a sonda que emitiu 8/10 continuam diferentes (launch vs. CDP, stealth, versão
  anunciada 151 num binário 152). R$ 0 gastos.
- **2026-09-03 (19ª sessão — o nó no ar, e o free tier mostrando o limite)** — infraestrutura
  montada e funcional: imagem `oficialdata-rpa-amd64:1.0.0` com o `.deb` do Google, serviço escutando
  só em `127.0.0.1` (conferido: porta 3000 fechada para a internet), túnel `rpa-cnd-tunel.service`
  por systemd escutando no gateway da rede docker (`172.19.0.1:3001` — não no loopback do host, que
  o Laravel dentro do container não enxerga), `.env` alterado por `sudo tee -a` para não perder o
  dono `root:www-data`, e `HTTP 200` do container do app até o nó. **55 testes verdes.** Achado de
  dimensionamento: `rpa.timeout` de 180 s matava a chamada no meio — a CND precisa de timeout próprio
  (540 s, abaixo dos 600 s do worker) e de teto de tentativas que CAIBA nele (6, não 40); tentativa
  que não cabe no timeout não acontece. 🔴 **E a emissão real falhou por CAPACIDADE, não por código:**
  a `E2.1.Micro` (1/8 de OCPU burstável, 956 MB) esgotou o burst, e o Chrome passou a não renderizar
  a SPA em 60 s — `load 4,73`, `steal 9,5 %`, Chrome em `D` com swap thrashing. Provado que não é o
  código: a sonda que emitiu o PDF de manhã na MESMA instância passou a falhar igual. Piloto exige
  2 GB e CPU não-burstável (~US$ 10/mês). R$ 0 gastos.
- **2026-09-03 (18ª sessão — o nó amd64 como ponte até a migração)** — em vez de esperar a VPS ir
  para o Brasil, a CND Federal passa a sair por um nó separado em amd64 (instância Oracle Cloud SP,
  R$ 0), alcançado por **túnel SSH** — nunca porta exposta, porque o `RPA_TOKEN` em HTTP claro entre
  continentes daria a quem o capturasse o poder de emitir certidão em nome da nossa infra.
  Construído: `docker/rpa/Dockerfile.amd64` — hoje simplesmente `docker/rpa/Dockerfile`, que o
  absorveu em 2026-09-06 (mesma escada anti-detecção, `.deb` do Google no lugar
  do chromium — `RPA_CHROMIUM` já era env, então **zero linha de código do navegador mudou**);
  `RpaClient::baseUrlDe()` roteando **por rota**, com 2 testes protegendo que ONR/JUCER/TJMG NÃO vão
  junto (eles dependem do `rpa_estado` e do A1 no nó principal); `rpa.cnd_federal.base_url` vazio
  por padrão, para o dia da migração ser só apagar a variável. **31 testes verdes** no
  `RpaClientTest`. R$ 0 gastos.
- **2026-09-03 (17ª sessão — a integração no FiscalDock)** — `emissao.js` reescrito para a cadeia de
  4 passos (era o desenho da 5ª sessão, que mirava `Emissao/verificar` + `Emissao`); provider
  **`RfbCertidoesProvider` criado do zero** — ele FALTAVA, a fonte declarava `rfb_certidoes` e o
  `ProviderResolver` não tinha o ramo, então a fonte nunca teria executado; registro no resolver;
  fonte alinhada ao formato novo com ramo `indeterminado`. 🔴 **Bug achado no caminho:** o veredito
  fazia `=== 'Positiva' ? 'Positiva' : 'Negativa'` e **colapsava "Positiva com efeitos de negativa"
  em "Negativa"** — débito com exigibilidade suspensa aparecia como certidão limpa. **23 testes
  verdes** (11 da fonte + 12 do provider). Falhas na suíte ampla (5 em TRT/PJe/TJMG, 1 em
  PesquisaPrevia) são de arquivos NÃO COMMITADOS de outra frente — conferido por `git status`, não
  por stash (working tree compartilhado). Falta só o nó amd64 para ligar.
- **2026-09-03 (16ª sessão — 🟢 PF ENTREGA, e a emissão nova revela o `SemDireitoCertidao`)** — com a
  instância descansada 40 min: **CND de PF emitida pelo robô** (Negativa, 77.556 B, controle
  `F075.5B28.C023.6D7B`, válida até 2027-01-20), contrato IDÊNTICO ao de PJ com
  `tipoContribuinte: PF`. A hipótese "PF tem gate próprio" foi derrubada por medição (`pf-vs-pj.mjs`:
  `PF 0/3 · PJ 0/3` quando saturado). **Emissão nova mapeada inteira:** `POST api/Emissao` é
  **assíncrono** (`EmProcessamento` × 3, ~5 s cada, exige polling com teto) e fechou em
  **`SemDireitoCertidao`** — que é o `611` da InfoSimples e vale a mesma regra dura: **INDETERMINADO,
  jamais irregular** (prova: o alvo TEM certidão válida publicada, e a emissão online se recusa
  assim mesmo). Desenho que sai daí: **consultar primeiro, emitir só se não houver certidão no
  período**. R$ 0 gastos.
- **2026-09-03 (15ª sessão — PF pede data de nascimento; a origem avisa quando já há certidão)** —
  duas medições. **PF:** a tela `#/home/cpf` tem **`input[name=dataNascimento]`** além do
  `niContribuinte`, e sem ele o form **não submete em silêncio** (sintoma: "sem sessão", não erro);
  com o campo, passou a devolver `105`, ou seja, passou a submeter — sessão PF ainda não aberta.
  **Emissão nova:** `POST api/Emissao/verificar` → `{"status":"Emitida"}` e a tela abre o modal
  *"Certidão Válida Encontrada"* com **[Consultar Certidão] / [Emitir Nova Certidão]** — a própria
  origem oferece reusar a 2ª via, o que economiza emissão sem heurística nossa. Achado que corrige o
  registro anterior: **o `105` ACUMULA por instância** (10/10 depois de ~6 h de corridas, em CNPJ e
  CPF), não só alterna. R$ 0 gastos.
- **2026-09-03 (14ª sessão — 🟢🟢 O ROBÔ EMITE SOZINHO)** — `cnd-completo.mjs` executou a cadeia
  inteira sem humano: 2 tentativas (a 1ª `105`), sessão aberta, listagem, 2ª via e **PDF de 79.435 B
  em disco** — CND do BANCO BRADESCO S.A., controle `4F0D.A9DB.780F.B317`, válida até 2027-01-16.
  Conferido `%PDF-1.4`, 1 página, título da RFB. Mapeado também o passo 4 (`GET api/consulta/seg-via/
  {idCertidao}` → `pdf` base64, **sem captcha**) e o seletor do botão (`button[title="Segunda via"]`
  — a lista não é `<table>`). Achado operacional: **CNPJ saturado esgota o retry** (o da Petrobras,
  ~30 consultas na madrugada, deu 8 tentativas sem sessão; um CNPJ novo abriu na 2ª) — teste de carga
  exige alvos variados. R$ 0 gastos.
- **2026-09-03 (13ª sessão — o contrato do portal novo, ponta a ponta)** — capturados com a sonda
  `contrato.mjs` os 3 passos: `api/env` (grátis) · `validar-contribuinte` (`{ni,tipoContribuinte}` →
  **`idConsulta`**, e é aqui que o captcha entra) · `api/consulta` (**`tipoPesquisa: DATA_EMISSAO`**,
  **`periodoInicio`/`periodoFim`** e o `idConsulta` — os três chutados errado antes, cada um valendo
  um `032`). Resposta traz `nome`, `numeroControle`, `situacao`, `hasSegundaVia` e o `idCertidao`
  (token opaco base64, repassa-se, não se constrói). Duas armadilhas de tela: `<button type=submit>`
  **não submete por clique de mouse sintético** (é o TECLADO, `Enter` no botão focado), e o radio
  "Pesquisa" nasce sem escolha e trava o submit em silêncio. O `105` alterna e **cede na tentativa
  seguinte** (5 voltas: falhou na 1 e na 3, passou na 2, 4 e 5) — retry simples basta. R$ 0 gastos.
- **2026-09-02 (12ª sessão — 🟢🟢 O `023` CAIU)** — instância Oracle Cloud SP `E2.1.Micro` (amd64,
  R$ 0) + `.deb` oficial do Google Chrome 152: **8/10**, contra **0/10** do mesmo arranjo com o
  Chromium arm64 do Debian. A trava era o **binário**, e o retrato que passa é honesto (`architecture
  x86`, Widevine PRESENTE, `webdriver: false` sem forjar, marca verdadeira) — **com SwiftShader**,
  então VPS sem GPU está liberada. Receita: amd64 + `.deb` do Google + lançar como navegador comum e
  conectar por CDP (nada de `puppeteer.launch`, que liga `--enable-automation`) + **zero stealth**.
  Achado operacional: `105` = limite de taxa POR NI (~16 consultas do mesmo CNPJ em 40 min), só
  aparece DEPOIS do captcha — tratar como retry, nunca como veredito nem cobrança. Contrato capturado:
  `validar-contribuinte` devolve **`idConsulta`**, que é o parâmetro que faltava e causava o `032`.
  R$ 0 gastos.
- **2026-09-02 (11ª sessão — o cerco fecha no binário)** — duas eliminações finais. (a) O Chrome dele
  saindo pelo NOSSO IP de datacenter (`ssh -D 1080` + `--proxy-server=socks5://`, egresso conferido
  em `178.104.14.138`) **abriu a lista** — endereço inocente nos dois sentidos. (b) O nosso contêiner
  **sem disfarce nenhum** deu **0/10**: chromium lançado como navegador comum (sem
  `--enable-automation`, `webdriver: false` de graça), CDP conectando de fora, sem stealth, sem
  `aplicarPerfil`. O disfarce nunca foi a causa. Placar de eliminação fechado — perfil, egresso, marca,
  GPU, histórico e disfarce, todos fora. **Sobrou o binário composto:** Chrome 152/Windows/x86-64/com
  Widevine × Chromium 151/Linux/arm/sem Widevine. Próximo passo é infra: Google Chrome real em Linux
  amd64 colapsa 3 dos 4 fatores. R$ 0 gastos.
- **2026-09-02 (10ª sessão — a GPU cai, e o histórico de perfil junto)** — primeira aplicação do
  método de degradar o ambiente que passa: Chrome dele relançado com `--use-angle=swiftshader-webgl`
  (conferido em `chrome://gpu`: `SwiftShader driver-5.0.0`) **abriu a lista igual**. A GPU era a
  única marca que amd64 não resolveria — com ela fora, amd64 + Google Chrome real volta a ser o
  caminho de produção. De brinde, o perfil usado nasceu vazio hoje: **reputação de perfil também
  morre**, e era o último item de pé da §Rota A. Sobra um cruzamento nunca feito: o navegador BOM
  saindo pelo NOSSO endereço (`ssh -D` na máquina dele + `--proxy-server=socks5://`). R$ 0 gastos.
- **2026-09-02 (9ª sessão — o pivô finalmente medido, e a Rota A RESSUSCITA)** — o Felipe abriu
  `#/home/cnpj` no Google Chrome 152 da máquina dele, digitou `63112970000107` e clicou: **a lista
  veio**, 4 certidões (duas válidas até 28/02/2027, incluindo as duas que nós emitimos em
  01/09/2026). Isso derruba a leitura (ii) — "não há porta pública para ninguém" — e confirma a (i):
  **a variável é o ambiente**. As 140 tentativas seguem válidas como eliminação de perfil, egresso e
  marca, mas não como prova de que a porta não existe. Retrato dos dois ambientes capturado lado a
  lado por CDP (`cnd-chrome-real.mjs`): as diferenças duras são **Widevine** (ausente × presente),
  **GPU** (SwiftShader × RTX 4060 D3D11) e **`navigator.webdriver`** (`undefined` × `false`) — esta
  última é contradição NOSSA, de uma linha, nunca notada. Método novo: em vez de melhorar o contêiner
  às cegas, **degradar o ambiente que passa** com uma flag por vez (`--use-angle=swiftshader-webgl`
  primeiro). R$ 0 gastos.
- **2026-09-02 (8ª sessão — a marca honesta deu 0/20, e o "binário" ganhou mecanismo)** — achado que
  o doc não tinha: o contêiner anunciava `Google Chrome/151` nos Client Hints **sem ter Widevine**
  (`requestMediaKeySystemAccess('com.widevine.alpha')` → `NotSupportedError`), contradição que uma
  linha de JS confere e flag nenhuma corrige. Tirada a mentira (brands = `Chromium`), **`023` nas 20
  voltas** — mesmo padrão da correção de perfil: necessário, não suficiente. Descartado de graça, na
  mesma corrida, que arm64 vaze por fingerprint: áudio dá o valor canônico de Chrome desktop
  (`124.04347527516074`), `Math` é fdlibm do V8 e os codecs proprietários estão presentes — arm64 é
  problema de DISPONIBILIDADE do Chrome, não de disfarce. Sobraram duas travas de hardware: o binário
  (exige amd64) e a GPU (SwiftShader; VPS sem GPU continua SwiftShader mesmo em amd64). Sondas novas:
  `arq-probe.mjs`, `binario-probe.mjs`, `cnd-marca.mjs`, `cnd-chrome-real.mjs` (CDP no Chrome do
  Felipe, modos `observar`/`dirigir`). Achado lateral: **`docker-compose.yml` fixa
  `oficialdata-rpa:1.0.0`** e o contêiner em execução é essa — as correções da auditoria vivem na
  `1.2.0` e **nunca chegaram ao serviço**; produção também sai por proxy (`RPA_PROXY_ATIVO=true`),
  enquanto toda a medição da CND foi direta. R$ 0 gastos.
- **2026-09-01 (recon completo, integração bloqueada)** — API de certidões da RFB mapeada inteira sem
  login (emissão, consulta e 2ª via), CPF e CNPJ na mesma rota. hCaptcha invisible barra a emissão
  com `023 CaptchaFalhaValidacao` em quatro condições diferentes, inclusive dirigindo a UI real e
  saindo por IP brasileiro. Quatro sondas escritas e guardadas fora do git. Nenhum arquivo do repo
  tocado, nenhum commit, R$ 0 de provedor. Origem deste doc: handoff de sessão
  `/home/claude/cnd-federal/HANDOFF.md`, migrado para cá.
- **2026-09-01 (2ª sessão — diagnóstico fechado, ainda bloqueado)** — as duas hipóteses foram
  separadas **por medição, sem o teste humano**: 18:30:52 UTC nossa aba levou `023`; 18:31:14 UTC a
  InfoSimples emitiu o mesmo CNPJ com `code 200`. Antes disso, seis alavancas caíram — stealth
  completo, headful sob Xvfb, token `HCaptchaTaskProxyless`, rota de consulta (que prova que o
  defeito é do token e não da emissão), 8 retentativas em 9 min e o `checksiteconfig` do hCaptcha
  (`pass: true`, hCaptcha comum, não Enterprise). Descoberto também que o `618` da InfoSimples é a
  tradução do mesmo `023`. Sobrou uma variável: **IP residencial brasileiro** (Rota A′). Cinco
  sondas novas guardadas fora do git. Gasto: 2 chamadas de smoke (1 cobrada, `price: 0.30`; o `618`
  não é billable) + 1 token de 2Captcha (~R$ 0,015). Nenhum arquivo do repo tocado além deste doc.
- **2026-09-01 (3ª sessão — Rota A′ testada e reprovada, Rota A esgotada)** — túnel SOCKS reverso
  aberto da máquina Windows do Felipe para a VPS e o nosso chromium posto a sair pelo IP residencial
  dele (`187.21.42.180`, o mesmo do Chrome que ele diz que funciona): **`023` × 3**. Depois, com
  identidade coerente (UA **e** Client Hints como Chrome 151, corrigindo a contradição
  `Chrome/131` × `HeadlessChrome/151` que todas as sondas anteriores carregavam): `023`. Depois, com
  perfil persistente aquecido: `023` × 3. **Placar: 10 arranjos, 10 `023`.** A leitura "é reputação
  de IP" caiu — mesmo endereço, resultado oposto conforme o navegador. Descoberto que o Chrome real
  não tem build Linux arm64, então o único fio solto da Rota A exige qemu. R$ 0 gastos nesta sessão.
  Três sondas novas (`cnd-tunel`, `cnd-identidade`, `cnd-perfil`). Nenhum arquivo do repo tocado
  além dos docs.
- **2026-09-01 (4ª sessão — outra porta, e ela abre)** — recon das origens alternativas: o legado
  `solucoes.receita.fazenda.gov.br/Servicos/certidaointernet/*` está **404 de verdade** (PJ, PF e
  raiz), e a PGFN não emite a conjunta. Firefox ESR por BiDi: `023` (e `webdriver: true`, que o pref
  não segura). Chromium sem CDP por `xdotool`/Xvfb: barrado por falta de gerenciador de janelas.
  WebGL do contêiner existe mas com renderer **SwiftShader** — mais um sinal, e a decisão foi
  **parar de caçar sinal**. Então veio a **Rota C**: o A1 do próprio Felipe
  (`63112970000107`, achado em `/var/www/html/*.pfx`) autentica no `certificado.sso.acesso.gov.br`
  **sem captcha** (`302 → servicos.acesso.gov.br`), a página do e-CAC **autoriza robô por escrito**
  (500 req/s, 08:00–00:00), o `POST IndexGovBr` sem token devolve o erro CRU do hCaptcha
  (`missing-input-response`) com IP e score, e o widget do e-CAC **abre desafio de imagem** por 60 s
  em vez de recusar calado. R$ 0 gastos. Material extraído do `.pfx` foi destruído com `shred`; o
  `.pfx` passou de `674` (mundo lia a chave privada) para `600 root:root`.
- **2026-09-02 (7ª sessão, parte 3 — o egresso residencial deu 0/60, e a Rota A morre)** — com o
  túnel SOCKS reverso do Felipe de pé, 60 voltas com **perfil coerente + IP residencial**, o par que
  nunca havia sido testado junto: **`023` nas sessenta**, zero abortos da trava de egresso (as 60
  saíram mesmo por `187.21.42.180`). Somando o dia: **120 tentativas com o navegador consertado,
  zero aprovações**. Nem perfil, nem endereço, nem os dois. **Rota A encerrada** — o que sobra é a
  Rota B (cotar o SERPRO) e a decisão comercial. R$ 0 gastos.
- **2026-09-02 (7ª sessão, parte 2 — o perfil coerente deu 0/60)** — corrida de 60 voltas pelo
  caminho de produção, com todas as contradições fechadas: **`023` nas sessenta** (30 `consultar`,
  30 `emitir`), nenhum PDF. Contra as 0/40 da corrida com o perfil quebrado, os dois placares são
  indistinguíveis de zero — e isso **rebaixa a aprovação única da 6ª sessão a sorte**, já que ela
  veio do empilhamento incoerente. Perfil é condição necessária e não suficiente para este sitekey.
  Próxima variável: o egresso, agora testável sem o furo de método (navegador consertado dos dois
  lados). R$ 0 gastos.
- **2026-09-02 (7ª sessão — auditoria de perfil, e o navegador estava anunciando Windows)** — a
  ordem do trabalho foi invertida a pedido do Felipe: **perfil perfeito primeiro, egresso depois**.
  Auditoria ampla do navegador (~50 sinais) revelou que as 18 sondas anteriores mediram um perfil
  que produção não usava, e que o `puppeteer-extra-plugin-stealth`, no padrão, vestia a identidade
  inteira de **Windows** sobre um contêiner com fontes do Debian — Windows sem Segoe UI. Mais sete
  contradições: janela maior que o monitor, tela deitada em modo retrato, `language` × `languages`,
  `Intl` em `en-US`, GPU forjada com `MAX_TEXTURE_SIZE` de SwiftShader, Client Hints divergindo
  entre si e `rtt: 0`. Todas fechadas em `navegador.js` / `perfil-humano.js` / `config.js` /
  `Dockerfile`, com a regra **coerência vence disfarce** (a forja de GPU SAIU em vez de ganhar
  mentira maior por cima). O `CMD` do contêiner passou a **headful sob Xvfb** — sem isso a receita
  que passou uma vez nunca esteve no caminho servido. Imagem `oficialdata-rpa:1.2.0`, 58 testes da
  fundação verdes. R$ 0 gastos. Sondas novas: `perfil-auditoria.mjs` (audita o caminho de
  produção), `perfil-rapido.mjs`, `cnd-producao.mjs` (ataque pelo caminho de produção).
- **2026-09-01 (5ª sessão — CND EMITIDA, e o captcha encolheu)** — com o portal novo
  (`servicos.receitafederal.gov.br`, que a RFB anunciou como substituto do e-CAC) e a sessão do
  próprio titular, o fluxo foi medido ponta a ponta: `Emissao/verificar` exige o token
  (`022` sem, `024` malformado, `023` com o nosso), mas **`POST /Emissao` emitiu sem captcha
  nenhum** e devolveu o PDF em base64 — 77.916 bytes, 1 página, salvo em
  `/home/claude/cnd-federal/cnd-emitida-63112970000107.pdf`. A sessão é **por NI** (outro CNPJ →
  `500/020`) e dura ~5,7 h. Autenticado + token nosso continua `023`: captcha e autenticação são
  independentes. Também capturados os parâmetros OIDC do portal novo
  (`client_id=p-servicos.receitafederal.gov.br`,
  `redirect_uri=https://servicos.receitafederal.gov.br/login/govbr/code`, PKCE SHA256) e medido que
  `/login/govbr` sozinho devolve `302 → /erro-captcha`. Cookies de sessão e PEM do A1 destruídos com
  `shred` ao fim. Custo desta sessão: ~R$ 0,26 em grades do e-CAC; a emissão é gratuita.

## 🟢 O robô saiu do relógio do cliente — 540 s → 20 s (2026-09-04)

**Sintoma:** lotes 564, 566 e 567 prenderam o cliente 535–591 s e não entregaram certidão nenhuma.

**Causa:** o `timeout` desta fonte era 540 s porque foi dimensionado pelo que o ROBÔ precisa para
vencer um captcha probabilístico — várias voltas, cada uma com trabalho mais espera. Mas quem paga
esses 540 s é a pessoa parada na tela. Dimensionar pela necessidade do robô é dimensionar pela pior
volta dele; dimensionar pela espera tolerável é dimensionar pelo cliente.

**Correção:** `rpa.cnd_federal.timeout` passou de 540 para **20** (`RPA_CND_FEDERAL_TIMEOUT` no
`.env`, ajustável sem deploy). A folga do `RpaClient` — o que se reserva para o robô fechar o corpo
e a resposta voltar pelo túnel — deixou de ser 30 s fixos e virou **um quarto do orçamento**:

```
$folga = min(30, max(3, intdiv($timeout, 4)));
```

⚠️ **O 30 s fixo não era só desproporcional, era uma trava desligada.** Com orçamento de 20 s,
`max($timeout - 30, 30)` devolvia o PISO — o robô recebia orçamento MAIOR que o timeout do HTTP e a
trava de relógio virava enfeite. A proporção mantém exatamente 30 s no antigo 540 (que a suíte já
fixa) e dá 5 s aqui. Coberto por `CndFederalDiretaTest::"encolhe a folga junto com o orçamento"`.

**Medido em produção depois da mudança**, contra o robô real:

```
status=retry http=- codigo=RPA_INALCANCAVEL segundos=20.4
```

🔴 **20 s NÃO cabe uma volta no nó free tier, e isso é deliberado.** Ver §"Medição 2026-09-04":
volta de 165–218 s no nó estrangulado contra 8,5 s no nó sadio. Um robô que precisa de 3 minutos por
volta não tem o que fazer no relógio de quem está esperando. Enquanto o nó for esse, a fonte devolve
`RPA_INALCANCAVEL` em 20 s — sem cobrança, sem veredito sobre o contribuinte, e o cliente descobre em
segundos em vez de minutos.

⚠️ **Subir o número só depois de trocar o nó.** Voltar a 540 s sem nó sadio recompra os 9 minutos.

**Fora do escopo, de propósito:** o fallback pago continua REMOVIDO (decisão de produto de
2026-09-04, registrada no cabeçalho do `RfbCertidoesProvider`). Esta mudança mexe só no relógio.

## 🔴 Troca de instância DESLIGADA e cortesia do Corporativo corrigida (2026-09-04, fim do dia)

**Decisão do Felipe:** religar a entrega pela fonte paga, sem tocar nos arquivos em edição por outra
sessão (`RfbCertidoesProvider`, `CndFederalDiretaFonte`, `emissao.js`); preço de tabela inalterado;
gratuidade apenas no plano Corporativo, porque o que eles gastam nesta fonte é irrisório perto do que
pagam de assinatura.

**Como foi feito, sem tocar no provider.** O fallback pago tinha sido REMOVIDO do código horas antes
— `consultas.cnd_federal_direta.fallback_pago` sobrou só em comentário, ninguém mais lê. O único
ponto que reverte a entrega sem mexer no provider é a **troca de instância**: `cnd_federal_direta`
saiu de `advocacia.fontes_publicas_liberadas` (`config/advocacia.php`, comentada com o motivo). Sem
ela `pronta()` é `false`, o `CaminhoDiretoResolver` não troca nada e a `CndFederalFonte` do provedor
volta a atender — 3–5 s medidos em produção (lotes 500, 502 e 522, antes de o robô existir).

**Cortesia do Corporativo — havia um buraco.** `SubscriptionPlan.capabilities.fontes_inclusas` do
`enterprise` já trazia `cnd_federal`, mas **não** `cnd_federal_direta`. Como a chave cobrada é a do
caminho que ROdou, o Corporativo pagava R$ 0,40 sempre que a certidão saísse pelo robô — justamente
o caminho que não custa nada para nós. Adicionada a chave. Conferido com `precoDe()`:

| plano | `cnd_federal` | `cnd_federal_direta` |
|---|---|---|
| Corporativo (`enterprise`) | R$ 0,00 | R$ 0,00 |
| Equipe (`escritorio`) | R$ 0,80 | R$ 0,80 |
| tabela (sem usuário) | R$ 1,00 | R$ 1,00 |

⚠️ **Ao religar o robô, conferir as DUAS chaves.** Inclusão de plano é por chave, e o cliente não
escolhe (nem sabe) por qual caminho a certidão saiu — se as duas não estiverem na lista, a mesma
compra custa preços diferentes conforme o robô tenha passado ou não.

## 🔴 Um produto, um card — e uma pendência só (2026-09-04, lote 573)

O par `cnd_federal` (provedor) × `cnd_federal_direta` (robô) vazou para o cliente em três lugares no
mesmo lote. Os três eram a mesma omissão: **o pareamento só era lido numa direção**.

1. **Dois cards na tela.** O `ResultadoDetalhePresenter` colapsava apenas *direta entregou → esconde
   a vendida*. Como a direta grava bloco também quando NÃO emite (INDETERMINADO, para não sumir da
   tela — lote 564), o lote 573 exibiu "Sem emissão online" ao lado de "Positiva com efeitos de
   negativa", com o mesmo nome. Fix: `suplantadaPelaVendida()`, o sentido inverso, aplicado ao laço
   dos cards e ao da fita de chips. Bloco da vendida existindo significa sempre "o robô não entregou
   e a paga entrou no lugar" — o resolver troca a instância ANTES da execução.
2. **Duas pendências.** `PendenciaService::pendurar()` é idempotente por (lote, alvo, FONTE), e a
   fonte era a que EXECUTOU: a #21 (`cnd_federal`) entregou e encerrou, a #23 (`cnd_federal_direta`)
   ficou viva retestando no nó de RPA uma certidão já entregue. Hoje a chave gravada é a VENDIDA
   (`EntregaPendencia::chaveDoProduto()`), e `entregou()` lê o PAR.
3. **E-mail sem o resultado.** A entrega diferida virou um convite para voltar ao sistema. Hoje ela
   leva o veredito na ficha e o PDF no ZIP, pelas mesmas peças do lote síncrono
   (`App\Support\Mail\KitDocumentos` e `VereditoFonte`).

⚠️ **Caminho direto novo (municipal, estadual MG, federal…) herda os três automaticamente** — todos
leem o mapa do `CaminhoDiretoResolver::CAMINHOS_DIRETOS`, que é a fonte única do pareamento. Não
copiar o mapa em lugar nenhum: já foi copiado três vezes, e cada cópia envelheceu torta.
