# Handoff — o `023` da Receita: o que já morreu, o que sobrou, e por onde continuar

**Data:** 2026-09-12 (atualizado no fim do dia) · **Objetivo do Felipe:** *"levantar todas as
hipóteses e fazer todos os testes ATÉ funcionar"*. Este doc existe para a próxima sessão começar do
zero de contexto sem repetir nada.

> ## 🔴 LEIA ISTO ANTES DE QUALQUER COISA — o alvo mudou de lugar em 2026-09-12
>
> A **H-B foi feita** (§5 abaixo era a hipótese; virou medição). Instrumentando o **pedido** do
> `validar-contribuinte` — e não só a resposta, que é tudo que 23 sessões olharam — o resultado é:
>
> - o **hCaptcha não nos barra**: `getcaptcha` devolve `200`, **nenhum desafio abre**
>   (`challengeVisivel: 0`) e ele **entrega um token bem formado** (`P1_`+JWT, 2.280–2.330 chars);
> - nós o repassamos **íntegro e fresco** (8–150 ms de idade), com corpo exato e cabeçalhos honestos;
> - e a Receita responde `023` assim mesmo.
>
> 🔴 **Logo o portão nunca foi o widget.** É a verificação do lado do **servidor da Receita**, que no
> hCaptcha Enterprise recebe uma **nota de risco** junto do token e corta por limiar. Isso condena o
> método das 23 sessões: ~150 tentativas ajustaram o cliente para "vencer o widget" que já nos
> aprovava.
>
> 🔴 **E o obstáculo real, agora nomeado:** *não existe oráculo da nota*. `siteverify` exige o
> segredo da Receita. Sem ler a nota, qualquer mexida no ambiente é tiro no escuro com **1 bit de
> retorno por corrida**. Detalhe completo em [`rpa/cnd-federal.md`](../provedores/receita-federal/cnd-federal.md)
> §"A FRONTEIRA MEDIDA".
>
> **Morreram junto, medidos:** token vencido · máquina estrangulada (A/B de 8× em velocidade, mesmo
> `023`) · "2 rodadas de `getcaptcha` = reprovação" · cabeçalhos denunciarem (parte da H-D).
>
> 🔴 **Rota C medida até o fim:** o `authorize` funciona, o botão de certificado existe, mas o host
> de mTLS **valida o hCaptcha do Login Único antes do certificado** (`ERL0033600` com
> `h-captcha-response` vazio). A antiga medição "certificado autentica sem captcha" vale só para
> autenticação avulsa por `curl`, **não dentro do fluxo OIDC**. O caminho que sobra é o do JUCER
> (2Captcha, ~R$ 0,015/login) — construído e em produção. **Decisão comercial, não técnica.**
>
> 🟢 **E no fim do mesmo dia a Rota C destravou:** o `client_id`/`redirect_uri` do e-CAC foi
> capturado e validado (§4). Com o widget fora do jogo na Rota A e a Rota C sem peça faltando, **a
> próxima sessão constrói a Rota C** — é o único caminho que não depende de uma nota ilegível.

> **Leia junto:** [`rpa/cnd-federal.md`](../provedores/receita-federal/cnd-federal.md) é o doc vivo e tem o contrato da API, as
> medições antigas e as sondas. Este handoff é só o **estado + o que fazer agora**.

---

## 1. O problema, em três frases

A Receita emite CND Federal (e Certidão de Obra) numa SPA pública sem login, protegida por **hCaptcha
Enterprise passivo**. Nosso robô recebe `400 … "codigo":"023"` (`CaptchaFalhaValidacao`) no
`POST /api/consulta/validar-contribuinte` — o token é recusado antes de a Receita olhar o CNPJ.

A InfoSimples, que revende a mesma certidão, **passa** — 36 de 42 chamadas no mesmo período
(`provedor_custos`, 01h–22h). Então existe caminho; nós é que não achamos.

**Impacto:** a `cnd_federal` do cliente sai paga (R$ 0,30/consulta, InfoSimples) em vez de grátis, e
a `cnd_obra` (linha A52 do checklist de imóvel urbano) está **construída e gateada**, sem vender.

---

## 2. Infraestrutura de teste, montada e viva

Dois nós, ambos alcançáveis **da VPS**, ambos com o robô já rodando.

| Nó | Endereço | Acesso | Contêiner |
|---|---|---|---|
| **Notebook (casa do Felipe)** | Tailscale `100.113.38.56` · egresso **`187.21.42.180`** | `ssh -i ~/.ssh/notebook_rpa felipedaige@100.113.38.56` | `rpa`, porta `127.0.0.1:3000`, token `teste-local` |
| **Oracle SP (instância nova)** | `144.22.142.24` · egresso **é o próprio IP** (sem NAT) | `ssh -i ~/.ssh/notebook_rpa ubuntu@144.22.142.24` | `rpa` (:3000, token `teste-oracle`) e `rpa152` (:3001, token `teste-152`) |

- A **VPS** entrou no tailnet como `oficialdata-vps` (`100.87.87.123`).
- A chave `~/.ssh/notebook_rpa` está na VPS e serve nos dois nós.
- ⚠️ **No notebook, o usuário `felipedaige` não tem sudo sem senha.** O que exige root, o Felipe roda.
- ✅ **O patch de experimento do `rpa` da Oracle SAIU** (2026-09-12): o contêiner foi recriado da
  imagem. Ele agora roda o `emissao.js` do repo **com o instrumento de fronteira** e
  `RPA_CND_DIAGNOSTICO=1`.
- 🆕 **Nó de diagnóstico na própria VPS: `rpa-diag`, `127.0.0.1:3002`, token `diag-vps`.** Criado da
  imagem de produção, **separado do `oficialdata-rpa-1`** (não encosta em produção). É o nó RÁPIDO —
  4 vCPU e ~8,7 GB livres contra 2 vCPU e 85 MB da Oracle — e é nele que se mede sem o ruído de
  máquina estrangulada. Corrida inteira em ~11 s, contra ~100 s na Oracle.
- ⚠️ **Os três nós rodam o MESMO arquivo** (md5 `fe180560b7711bb7e5104d8b97b1a2db`, conferido).
  Ele está no working tree e **não commitado** (árvore compartilhada com outra frente).
- Imagem em uso: `felipedaige/oficialdata:rpa-20260909-ed9f337-amd64` (publicada no Docker Hub
  privado; a antiga `rpa-20260906-19c6615-amd64` tem **Chrome 152** e está na Oracle como `rpa152`).
  O `rpa-diag` da VPS usa `rpa-20260909-jucesp-amd64`, que é a de produção.

**Como reinstrumentar depois de mexer no `emissao.js`** (o módulo é lido no boot, então `cp` com o
contêiner de pé não vale nada):

```bash
docker stop rpa-diag && docker cp docker/rpa/src/cnd-federal/emissao.js \
  rpa-diag:/app/src/cnd-federal/emissao.js && docker start rpa-diag
docker logs rpa-diag | grep fronteira | tail -1
```

**Comando de corrida (o que mede de verdade):**

```bash
curl -s -m 280 -H "Authorization: Bearer teste-oracle" -H "Content-Type: application/json" \
  -d '{"ni":"60746948000112","tipo":"PJ","teto":1,"orcamento_ms":170000}' \
  http://127.0.0.1:3000/cnd-federal/emitir
```

---

## 3. 🔴 O CEMITÉRIO — não refazer nada disto

Cada linha custou pelo menos uma corrida. Ordenado do mais recente para o mais antigo.

### Medido em 2026-09-11 (esta sessão)

| Hipótese | Como caiu |
|---|---|
| **Cota / reputação por IP** | **IP VIRGEM** (Oracle nova, `144.22.142.24`) → `023` na **1ª tentativa** |
| **IP residencial** | notebook na casa do Felipe (`187.21.42.180`) → `023` |
| Versão do Chrome (153 × 152) | mesmo nó, mesma falha nas duas imagens |
| A origem bloquear nosso IP | `POST validar-contribuinte` sem token → `022` normal, dos dois IPs |
| O `Enter` de segurança do `emissao.js` | desligado + espera 30 s → `023` 3/3 |
| A fila / o HTTP do servidor | `emitirCndFederal()` chamada direto no contêiner → `023` 2/2 |
| Perfil diferir entre sonda e produção | **retratos IDÊNTICOS**: `webdriver:false`, UA, UA-CH `Google Chrome/153`, `screen 1920x1080`, GL SwiftShader, 5 plugins, `pt-BR` |
| Sitekey ter mudado | `GET /api/env` → `4a65992d-58fc-4812-8b87-789f7e7c4c4b`, o mesmo de setembro |
| Janela de horário | InfoSimples passa 36/42 distribuído de 01h a 22h |

### Medido antes (detalhe em `rpa/cnd-federal.md`)

Perfil de navegador coerente (0/60) · egresso residencial via SOCKS (0/60) · marca honesta Chromium
(0/20) · **GPU/SwiftShader** (o Chrome do Felipe passa com `--use-angle=swiftshader-webgl`) ·
histórico/reputação de perfil (perfil zerado passa) · disfarce completo removido (0/10) · token
comprado de farm (`HCaptchaTask` e `Proxyless`) · Firefox por BiDi · `xdotool` sem CDP · modo do
widget (`invisible` × `normal`) · queima por rajada (3 h de silêncio) · `--enable-automation`.

### ⚠️ O achado que subiu e caiu no mesmo dia

Uma sonda tirava **`105`** (código que só aparece *depois* de o captcha passar) enquanto a produção
tirava `023`, 3×3 na mesma janela. Parecia a chave. **Não era:** instrumentada para ler o endpoint,
a sonda devolveu `validar-contribuinte = null` — ela **nunca chamou aquele endpoint**. O `105` vinha
de outra chamada da SPA.

🔴 **REGRA DE MÉTODO, que já custou 3 sessões neste alvo:** *instrumento ruim mede o instrumento*.
**Toda sonda deste alvo tem de imprimir o status do `POST validar-contribuinte`.** Sem isso não é
medição — é a mesma armadilha de 2026-09-04 (sonda replicando só um passo e dando 24/24 `023`).

---

## 4. 🟢 O DADO NOVO: temos e-CNPJ A1, e isso reabre a Rota C

**Certificado:** `storage/app/private/certificados/sistema/fdd-moderno.pfx`, senha em
`CONSULTAS_A1_SENHA`. Conferido em 2026-09-12:

```
CN = F D D SERVICOS LTDA:63112970000107
OU = RFB e-CNPJ A1 · ICP-Brasil · ARSERPRO
notAfter = 2027-08-24
```

⚠️ `CONSULTAS_A1_ATIVO=false` hoje.

**Por que importa:** o doc registrava *"exige e-CPF e o nosso é e-CNPJ"* — isso vale para o
**cartório RCPJ**, não para o e-CAC. No e-CAC o **e-CNPJ autentica a própria empresa**, e a §"Rota C"
de `rpa/cnd-federal.md` já mediu que:

- o hCaptcha do e-CAC **aceita nosso token** (`(IP - 1 - )`, sem erro) — o bloqueio ali é outro, a
  checagem própria de *"atributos de acesso automatizado"*;
- **o certificado autentica no gov.br SEM captcha**;
- o caminho é **pular o `IndexGovBr`** e montar o `authorize` OIDC na mão;
- ✅ **O par `client_id` + `redirect_uri` FOI OBTIDO** (2026-09-12, captura do Felipe na aba Network,
  validada por `curl`):

  ```
  client_id     cav.receita.fazenda.gov.br
  redirect_uri  https://cav.receita.fazenda.gov.br/autenticacao/login/govbrsso
  scope         openid govbr_recupera_certificadox509
  ```

  O `authorize` montado à mão devolve `302` → `login?client_id=…&authorization_id=…`, e a tela que
  vem é a `gov.br - Acesse sua conta` com `certificado.sso`. **A Rota C não tem mais peça faltando.**

- ⚠️ **A tela do e-CAC mudou:** não há mais botão separado de certificado, só "Acesso Gov BR". O
  certificado autentica dentro do gov.br — que é exatamente o desenho que a Rota C queria.

🔴 **LIMITE DE ESCOPO, e ele decide se vale a pena:** o e-CAC entrega a certidão do **titular do
certificado** (F D D Serviços) ou de quem lhe deu **procuração eletrônica**. Serve para o cliente
emitir a CND da própria empresa. **Não serve para consultar terceiros**, que é a maior parte do
produto — isso segue pela InfoSimples.

---

## 5. As hipóteses VIVAS, em ordem de retorno

⚠️ **Esta lista foi reordenada em 2026-09-12.** Com o widget descartado como portão (ver o box do
topo), o que sobra se divide em dois: **descobrir a nota** (e não há como ler a nossa) ou **não
depender dela**. Todo caminho que não passa pela nota subiu; todo caminho que mira o cliente desceu.

### H-A · O que a InfoSimples faz de diferente (a mais valiosa)

Sabemos que ela passa 36/42. Não sabemos **como**: robô com outro perfil, pool de IPs residenciais,
convênio, ou API oficial. Portas baratas:

1. **Ler os comprovantes que já temos.** O PDF dela é `iTextSharp 5.5.5` e traz "Código de controle"
   — é 2ª via do mesmo backend, não revela outro caminho. **Já feito, deu nisso.**
2. **Perguntar a eles.** ⚠️ Há decisão do dono do produto de **não pedir liberação de slug**
   ([[feedback-construir-nunca-pedir-liberacao]]) — mas perguntar *"vocês usam API oficial ou robô?"*
   é outra coisa. **Decisão do Felipe, não minha.**
3. **Medir a latência das chamadas dela.** `provedor_custos` não guarda duração; o `ProviderObservado`
   pode instrumentar. Resposta em 3–5 s sugere API/cache; 30 s+ sugere robô com retentativa.

### H-B · ✅ FEITA em 2026-09-12 — deu "a nota é do ambiente"

Era: interceptar o corpo exato do POST e comparar com o que o widget devolveu. **Feito.** O token
chega íntegro, fresco e bem formado, e é recusado assim mesmo → **a nota é do ambiente, e o corte é
no servidor da Receita**. Não refazer. O instrumento ficou no `emissao.js`, atrás de
`RPA_CND_DIAGNOSTICO=1`, e é inerte sem o env (conferido).

⚠️ Uma comparação que **não** conclui nada: a `textarea[name=h-captcha-response]` está VAZIA depois
do envio, então "token enviado × token do widget" lido depois do POST é artefato, não evidência.

### H-C · Rota C pelo e-CAC com o e-CNPJ (§4)

Destranca só o titular, mas **destranca de verdade** — e é o único caminho que não depende de vencer
o hCaptcha passivo. Falta o `client_id`/`redirect_uri`: **um print do Felipe resolve.**

### H-D · ⚠️ ENCOLHEU em 2026-09-12 — o que sai no pedido está limpo

O pedido foi capturado inteiro: `Sec-Fetch-*`, `referer`, `accept`, `sec-ch-ua` e corpo **não têm
nada fora do lugar**. Essa metade da H-D morreu.

Sobra só o que não se lê da aba: **TLS/JA3 do Chrome sob Docker** e o **timing do PoW `hsw`** — e
ambos só importam por dentro da nota, que continua ilegível. Confirmado de passagem: o corpo do
`getcaptcha` é **binário cifrado de ponta a ponta** (não é JSON com miolo cifrado), então não há
veredito a extrair dali por `grep`.

### H-E · Certidão de obra pode ter porta diferente

A A52 usa a **mesma SPA** — mas ninguém testou se a rota `#/home/cno` tem o mesmo rigor. Corrida
barata: `{"ni":"<cno>","tipo":"OBRA","afericao":"000"}`. ⚠️ Precisa de um **CNO real**, que não temos
(a consulta pública da Receita exige gov.br Prata/Ouro e só mostra a obra ao dono).

---

## 6. O que o Felipe precisa fornecer (nada disto eu consigo sozinho)

| # | O quê | Para quê | Custo |
|---|---|---|---|
| ~~1~~ | ~~Print da aba Network logando no e-CAC~~ | ✅ **ENTREGUE em 2026-09-12** — par capturado e validado (§4) | — |
| 2 | **Um número de CNO real** | smoke da A52 (H-E) | pedir ao escritório |
| 3 | Decidir se pergunta à InfoSimples como eles passam (H-A2) | mata ou confirma a maior hipótese | decisão |
| 4 | Projeto Google Cloud (opcional) | baixar a base aberta do CNO (bucket "requester pays") | 10 min |

---

## 7. Estado do produto (não mexer sem querer)

- `cnd_federal` → **InfoSimples, entregando**, R$ 0,30. O cliente não percebe nada.
- `cnd_federal_direta` → `pronta()=false` (fora de `advocacia.fontes_publicas_liberadas`).
- `cnd_obra` → construída, testada (14 testes), **gateada**. Só falta o captcha e um CNO.
- **A sonda horária do notebook está PAUSADA** (`crontab` com a linha comentada) para não queimar o
  IP da casa — ele ainda é um controle útil.

---

## 8. Como NÃO desperdiçar a próxima sessão

1. **Não compre nada de endereço.** Proxy, VPS, instância: a hipótese do IP morreu nas duas pontas.
2. **Toda sonda imprime o status do `validar-contribuinte`.** Sem isso, não conta.
2b. 🔴 **Todo oráculo novo prova que enxerga o que diz medir** — imprima uma amostra CRUA da fonte
   antes de acreditar no veredito dela. Custou quase um achado falso em 2026-09-12: um
   `temDesafio: false` que parecia prova de aprovação passiva era um `grep` rodando sobre corpo
   **cifrado**, onde ele daria `false` de qualquer jeito. Um `false` constante e um `false`
   verdadeiro são indistinguíveis sem a amostra.
3. **Meça com o código de PRODUÇÃO**, não com uma sonda que replica um passo — foi o erro de 04/09 e
   quase foi o de 11/09.
4. **A origem responde normalmente** (`022` sem token). Se aparecer `105`, é limite de cadência
   *depois* do captcha; se `020`, é a Receita recusando emitir para aquele CNPJ. Só `023` é captcha.
5. O A/B "sonda × produção" **está fechado**: os dois caminhos têm perfil idêntico e a sonda parava
   antes. Não reabrir sem instrumentar os dois lados no mesmo endpoint.
