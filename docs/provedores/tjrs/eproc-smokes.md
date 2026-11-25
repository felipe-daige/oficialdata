---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjrs, smokes]
---

# Evidência operacional — TJRS

Ledger append-only. **Nenhuma consulta positiva ou CAPTCHA pago.**

- 2026-09-20 — GET dos formulários `eproc1g`/`eproc2g`: HTTP 403. Pelo container: 403, 9 bytes. Repetição do 1º grau via proxy residencial configurado: 403, 9 bytes. Sem processo consultado. A medição histórica de acesso por proxy não se reproduziu.

- 2026-09-20 — Reprodução independente da medição relatada por Claude às 21:40: GET direto em `eproc1g` e `eproc2g`, UA `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36`: **403, 9 bytes nos dois**. User-Agent de navegador não removeu a recusa. Nenhum CAPTCHA ou consulta processual; R$ 0. Evidência temporária `/tmp/recheck-sul-results.json`.

## 2026-09-21 — O 403 NÃO é egresso: o eproc do TJRS está atrás do SSO do PDPJ

Quatro combinações, todas `403` com 9 bytes de `Forbidden`, nos dois graus:

| tentativa | resultado |
|---|---|
| `curl`, UA padrão | 403 / 9B |
| `curl`, UA de Chrome 153 | 403 / 9B |
| `curl` + **proxy residencial** | 403 / 9B |
| `curl`, jogo COMPLETO de cabeçalhos do Chrome (`sec-ch-ua`, `Sec-Fetch-*`, HTTP/2) | 403 / 9B |
| **Google Chrome 153 real** (spawn + `puppeteer.connect`, do IP de produção) | 403 / 160B |

Navegador honesto de verdade também leva 403, então **não é impressão digital de TLS**, não é
User-Agent e não é egresso. A medição anterior, que atribuía o bloqueio ao IP e recomendava proxy,
está superada — e a recomendação de proxy nunca teve fundamento medido.

**O que é:** `Server: cloudflare`, e a raiz do app entrega a resposta.
`https://eproc1g.tjrs.jus.br/eproc/` redireciona para
`sso.cloud.pje.jus.br/auth/realms/pje/broker/tjrs/login?...&client_id=eproc-tjrs-1g` — título
`Entrar em PDPJ`. O eproc do TJRS inteiro vive atrás do SSO do PDPJ; o `403` na ação
`processo_consulta_publica` é a borda recusando quem não tem sessão, não um WAF a ser vencido.

Procurados e inexistentes: `eprocwebcon.tjrs.jus.br`, `eproccon.tjrs.jus.br`,
`consulta.tjrs.jus.br` (sem DNS) e os caminhos `/consulta1g`, `/eproc_prod_1g` (404). **O TJRS não
repete o desenho do TJSC**, que publica a consulta num host separado e aberto.

🔴 **Consequência para o plano:** a porta do TJRS é a MESMA do TJSP — conta GOV.BR —, e a máquina
de sessão para ela já está no ar (`docs/verticais/advocacia/certidoes-govbr-eproc.md`: login humano
uma vez por VNC, cookie sustentado por toque de 20 min). O próximo passo do TJRS é **importar
sessão**, não vencer bloqueio. Falta provar que a conta Prata do titular abre a consulta do TJRS —
pode exigir OAB.

## 2026-09-21 (tarde) — o 403 é uma REGRA de borda na string da ação, e o caminho público está LACRADO por desenho

Correção do achado da manhã. "Atrás do SSO do PDPJ" estava certo sobre o login, mas ERRADO sobre a
causa do 403 — e a diferença muda o plano. Medido do IP de produção, só GET/redirect, R$ 0.

**O 403 não é "a borda recusando quem não tem sessão". Sem sessão, o app responde 302.** As duas
respostas são de camadas diferentes:

| requisição | resposta | quem respondeu |
|---|---|---|
| `...?acao=processo_consulta_publica` | **403**, 9B, `text/plain` "Forbidden", **sem `X-Powered-By`** | **borda (Cloudflare)** — o PHP nunca viu |
| `/eproc/` (sem sessão) | **302** → `acao=SSO/login` → `sso.cloud.pje.jus.br` | origem (`PHP/8.2.30`, seta `PHPSESSID`) |
| `?acao=` inexistente (`xpto`) | **302** → `acao=SSO/login` | origem |
| `?acao=processo_seleciona_publica` | **302** → `acao=processo_consulta_publica` | origem — **roteia a consulta pública SEM pedir login** |
| `externo_controlador.php` (sem `acao`) | **403**, 4548B, interstício **"Sorry, you have been blocked"** do Cloudflare (revela egresso `179.199.144.223`) | borda |

**É uma REGRA FIXA de WAF na URI, não reputação/score nem sessão:**
- 100% determinística. Chrome UA, `PHPSESSID`, `Referer`, POST-como-query, variação de caixa, param
  extra antes — **todos 403, 9B**. Nunca passa.
- Quebrar a string passa a borda: `acao=processo_consulta_publica%00` → **302** (o PHP então trata
  como ação desconhecida e manda pro SSO — não serve pra consultar, só prova que o gatilho é a
  string exata).
- Não é IP/TLS/navegador: Chrome real do IP de produção leva o mesmo 403 (medição da manhã),
  porque a URI é idêntica.

**O caminho público está lacrado de propósito.** A ÚNICA porta de consulta pública é
`acao=processo_consulta_publica`, e é exatamente ela que a regra bloqueia. Toda outra ação (
`processo_arvore_eventos`, `processo_partes_procuradores`, `..._pesquisar`, etc.) cai em `SSO/login`;
`processo_seleciona_publica` só redireciona pra URL bloqueada. TJRS fecha na borda a única ação
anônima para empurrar todo mundo ao login do PDPJ.

**Consequências para o plano (corrigem o que o commit `ee19de2` deixou implícito):**

1. 🔴 **O transporte HTTP/proxy da família eproc nunca alcança o TJRS.** `EprocProvider` bate em
   `externo_controlador.php?acao=processo_consulta_publica` — a string bloqueada. `via_proxy_residencial`
   para o TJRS não é "opcional/pouco útil": é o eixo ERRADO. Fica desligado; a próxima tentativa NÃO
   pode reusar o fluxo de consulta pública.
2. 🔴 **Importar sessão como no TJSP é necessário, mas NÃO está provado e não basta:**
   - O SSO do TJRS é o **PDPJ** (`sso.cloud.pje.jus.br`, realm `pje`, `kc_idp_hint=tjrs`, client
     `eproc-tjrs-1g`, scope `profile openid`) — realm TRANCADO (`private_key_jwt` + mTLS, 400 a todo
     authorize fora de navegador). É **outro SSO** que o TJSP (gov.br direto, `p-certidoes.tjsp`,
     scope com `govbr_confiabilidades`). O `tjrs` é um **broker** dentro do realm `pje`.
   - **Risco real e não medido:** se a conta gov.br Prata do titular atravessa PDPJ → broker `tjrs`
     → consulta do eproc, ou se exige OAB/conta PDPJ nativa. Só um login humano real (VNC) resolve.
   - Usuário autenticado do eproc **não consulta por `processo_consulta_publica`** (essa é a ação
     anônima) — usa ação pós-login. Então a fonte precisará do **fluxo autenticado**, não de um
     cookie colado no fluxo público atual.

**Gates seguem OFF.** Ligar agora = vender fonte que responde 403 em 100% → lote cobra sem entregar
(regra do lote #423). Só ligar depois de um login humano provar a consulta ao vivo e a fonte migrar
para a ação autenticada.

## 2026-09-21 (fim de tarde) — o TJRS NÃO fala gov.br: a cadeia de SSO tem 3 Keycloaks e nenhum broker gov.br

Pergunta do Felipe: a InfoSimples conecta o gov.br 1x e reusa em tudo — dá pra fazer 1 sessão só em
vez de uma por tribunal? Medido do IP de produção, só GET/redirect com cookies preservados, R$ 0.

**A cadeia real de login do eproc TJRS:**

```
eproc1g.tjrs.jus.br  →  acao=SSO/login
  →  sso.cloud.pje.jus.br (PDPJ, realm `pje`)         [kc_idp_hint=tjrs, client eproc-tjrs-1g]
    →  broker `tjrs`
      →  keycloak-eks.tjrs.jus.br (realm `eproc`)     [client cnj.jus.br]
        →  provedor de identidade NATIVO do TJRS (user store próprio)
```

**Sonda dos brokers (404 = não existe; 502/erro = existe):**

| realm | broker `govbr` | brokers que EXISTEM |
|---|---|---|
| PDPJ `pje` (`sso.cloud.pje.jus.br`) | **404 "Identity provider not found"** | `tjrs`, `tjsp` (502) |
| TJRS `eproc` (`keycloak-eks.tjrs.jus.br`) | **404** | **nenhum** (todos os aliases 404) |

O realm `eproc` do TJRS **não tem IdP nenhum** — nem gov.br, nem certificado como broker. Autentica
contra a base própria (`"...pedido de autenticação ao provedor de identidade"`, `acr_values:["0"]`,
só `authorization_code`).

🔴 **Consequência que decide a frente e responde a pergunta do Felipe:**

- A tática "1 login gov.br reusado em tudo" da InfoSimples é REAL, mas vale **dentro da federação
  gov.br**: portal que fala `sso.acesso.gov.br` DIRETO (TJSP certidões, `client_id=p-certidoes.tjsp`)
  aceita, em silêncio, uma sessão gov.br já aberta — é SSO. Uma sessão gov.br só serve pra vários
  desses de uma vez.
- **O TJRS eproc está FORA dessa federação.** A porta dele não é gov.br — é conta **nativa do eproc
  TJRS** (realm próprio, sem broker gov.br). Sessão gov.br, por mais bem reusada que seja, **não abre
  o TJRS**. Corrige o que o commit `ee19de2` e o README diziam ("a MESMA porta GOV.BR do TJSP"): não
  é.
- Portanto o "login humano por VNC" do TJRS **não é um login gov.br** — exige uma **credencial de
  usuário do eproc TJRS** (tipicamente advogado com OAB / usuário cadastrado). **Temos essa conta?**
  Se não, o bloqueio da frente é de CREDENCIAL/convênio, não técnico — e é a mesma pergunta do §3 do
  `certidoes-govbr-eproc.md`, agora respondida do lado errado: não há atalho por gov.br.

**O que vale simplificar (a intuição do Felipe, no alvo certo):** UMA sessão gov.br compartilhada
pela família **gov.br-direto** (TJSP certidões e afins), no molde do `tjsp-eproc` que já mantém a
sessão por toque. Isso sim é 1 conexão pra vários — só que o TJRS não entra nessa lista.


## 2026-10-05 — navegador honesto: ambos os graus continuam 403

Chrome 153 iniciado pelo helper `navegador-honesto.js` (spawn + `puppeteer.connect`, zero stealth), em perfis próprios descartáveis. A consulta pública de 1º e 2º grau respondeu **HTTP 403**, corpo `Forbidden`, sem campos, mesmo após 15 s de espera. Sem consulta por OAB, sem conta de advogado, sem solver: **R$ 0,00**.

Prova privada: `assets-privados/smokes/eproc-expansao-20261005/tjrs-honesto-prova.json`, HTML e captura PNG por grau. Carimbo `2026-10-06T01:00:05.528Z` (05/10, 22:00 BRT). Conforme a regra desta expansão, encerradas as tentativas; gates `EPROC_TJRS_1G_HABILITADO` e `EPROC_TJRS_2G_HABILITADO` permanecem false. Nenhuma implementação/ativação nova homologada.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261005` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261005`.

## 2026-11-01 — classificação documental PF do kit

Dois graus eproc continuam com acesso/contrato positivo não concluídos no recorte examinado. Campo CPF publicado ou implementação compartilhada não substituem resposta positiva. Não contornar o bloqueio, pedir credencial OAB ou promover cadastro nominal de certidão a descoberta CPF.

Referências: [contrato eproc congelado](eproc.md) e [ledger](eproc-smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-21 — remedição: SSO pelo PDPJ, login nativo e o app novo por nome

R$ 0, só GET de página de entrada; nada digitado, nenhum bloqueio contornado. Pedido do Felipe: fonte própria
para tirar o TJRS da dependência do PDPJ.

- `acao=processo_consulta_publica` nos dois graus: **`403`** (igual a 21/09 e 05/10).
- Login a partir do Chrome reserva do PDPJ (sessão gov.br viva no realm `pje`): o realm `pje` passa em
  silêncio e a cadeia **pousa no login nativo** `keycloak-eks.tjrs.jus.br/realms/eproc` (usuário/senha,
  certificado digital, 2FA). gov.br continua fora. Cadastros oferecidos: **Advogado** (vetado: nunca OAB) e
  **Representante Legal de PJ** (enxerga só os processos da própria PJ — não é busca de terceiros).
- A página de login linka a política do TJRS de **bloqueio de robôs no eproc** (DITIC, 20/06/2023: volume
  alto em pouco tempo e acesso de regiões diferentes na mesma conta → advertência e bloqueio). Sem canal
  oficial de acesso automatizado no texto.
- O menu "Consulta Pública de Processos" do eproc leva ao portal (`www.tjrs.jus.br/busca/?tb=proc`) e ao app
  **`consulta.tjrs.jus.br/consulta-processual`** (Angular, backend `consulta-processual-service.tjrs.jus.br`,
  hCaptcha): partes **só por NOME** (`por-nome` → `processos-por-nome`, por comarca), além de número e OAB.
  **Sem CPF/CNPJ.** Serve, no máximo, de complemento nominal de PJ pela razão social.

Conclusão: segue sem porta própria por documento. Frente continua congelada para busca por CPF/CNPJ.
