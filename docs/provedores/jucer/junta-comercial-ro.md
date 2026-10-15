---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [rpa, junta-comercial, jucer, ro, sigfacil, govbr, certificado-a1, utam]
---

# Junta Comercial de Rondônia (JUCER) — o captcha caiu, a pontuação de risco não

> **Alvo da F4 da UTAM** (item 7 do pedido: certidões de junta comercial SP/MG/ES/RO; só SP existe
> hoje, por `jucesp_completa`). Medição e construção de 2026-08-29 — **nenhum pedido protocolado e
> nenhum emolumento gasto**; o custo total foi ~R$ 0,70 de captcha e R$ 0 de infraestrutura (VM
> Oracle Always Free).
>
> ⚠️ **Comece pelo §0.1.** O solucionador de hCaptcha está PRONTO e vence o desafio em 2 rodadas —
> mas o gov.br recusa o token mesmo assim, e o proxy residencial que testaria a última hipótese
> **bloqueia `.gov.br` por política de setor** (§0.1.2). Os dois caminhos vivos agora dependem de
> aprovação humana: convênio (§6, grátis) ou KYC no provedor de proxy.
>
> Consome: [`README.md`](../../plataforma/rpa/README.md) (fundação RPA) ·
> [`playbook-rpa-novo.md`](../../plataforma/rpa/playbook-rpa-novo.md) (método: recon grátis pelo bundle) ·
> [`../camada-consultas/sefaz-mg-cdt.md`](../../plataforma/camada-consultas/sefaz-mg-cdt.md) §7 (receita de mTLS
> no chromium, reusada aqui).

## 0. Atualização 2026-10-05 — o gov.br ACEITA o desafio resolvido na aba

O §0.1 abaixo ("o gov.br recusa esse token") vale para o chromium arm64 de agosto. No Google Chrome
amd64 honesto do `rpa-1` (perfil com dispositivo confiável + e-CNPJ), a mesma técnica de grade
**passou** (2 e 4 rodadas). Virou o relogin automático das juntas: `ferramentas/govbr-relogar.mjs`,
chamado pelo `govbr-manter.mjs --relogar jucees`. Detalhe e freios: `playbook-rpa-novo.md` §1.1.4.
O Sigfácil (JUCEES/JUCESE) tem teto FIXO de 16h41 desde o login — é isso que o relogin cobre.

**Fluxo da simplificada na JUCEES, mapeado em 2026-10-06 (R$ 0, nenhum pedido criado):**
`certidao-online/` → "CERTIDÃO SIMPLIFICADA" → `/s/consultaprevia/` (passo 1: NIRE **ou** CNPJ **ou**
nome; "boleto em nome de" REQUERENTE/EMPRESA/OUTROS — o REQUERENTE vem preenchido com o CPF do dono do
e-CNPJ; checkbox de ciência) → AVANÇAR → `/s/consultaprevia/atualizar-passo` (passo 2: dados
cadastrais da empresa, com administradores e "Solicitar atualização") → AVANÇAR → (não percorrido:
deve gerar o DUA). 🔴 Os cliques do SPA só funcionam com mouse real (`Input.dispatchMouseEvent`);
`element.click()` no AVANÇAR não sai do passo 1. A "Lista de Solicitações" segue vazia.
✅ **Decisão do dono (2026-10-06): a guia sai em nome da EMPRESA PAGADORA** — "OUTROS" com o CNPJ
da OficialData (F D D SERVICOS LTDA, `63.112.970/0001-07`), nunca o CPF do dono que o portal preenche.

### 0.0.1 Roteiro do 1º pedido pago (pronto em 2026-10-06, ainda NÃO rodado)

O mais barato que passa pelo pagamento é o **inteiro teor de 1 ato de empresário individual,
R$ 16,74** (`Tabela_Valores_2026.pdf`; a simplificada de MEI nem consta da tabela — talvez R$ 0, mas
não exercita o Pix). O alvo tem de ser um empresário individual registrado na JUCEES.

```
# 1. Ensaio (R$ 0, nada é criado): chega à lista de atos e mostra o escolhido
docker exec -u www-data oficialdata-rpa-1 sh -c 'cd /estado/govbr-manter && node jucees-pedido.mjs guia --porta 35235 --cnpj <CNPJ>'
# 2. Gera o DUA (cria a solicitação; guia não paga só expira) → valor + pix + evidência
docker exec -u www-data oficialdata-rpa-1 sh -c 'cd /estado/govbr-manter && node jucees-pedido.mjs guia --porta 35235 --cnpj <CNPJ> [--ato <ARQ>] --gerar'
# 3. Confere o QR na Asaas (simulação) e só então paga
docker exec -u www-data oficialdata-app-1 php artisan juntas:pagar-guia '<PIX>' 16.74 --producao
docker exec -u www-data oficialdata-app-1 php artisan juntas:pagar-guia '<PIX>' 16.74 --producao --confirmar --referencia='JUCEES inteiro teor <ARQ>'
# 4. Acompanha e baixa
docker exec -u www-data oficialdata-rpa-1 sh -c 'cd /estado/govbr-manter && node jucees-pedido.mjs listar --porta 35235'
docker exec -u www-data oficialdata-rpa-1 sh -c 'cd /estado/govbr-manter && node jucees-pedido.mjs baixar --porta 35235 --protocolo <P>'
```

- A porta é a do Chrome do keep-alive (`DevToolsActivePort` de `/tmp/login-humano-tjsp-eproc-processos/perfil`).
- ⚠️ **O que só o passo 2 real vai revelar:** a tela do DUA (o botão de confirmar da lista é
  "Salvar"; o Pix pode estar no texto, num campo ou só num PDF/imagem do DUA). Tudo vai para
  `/estado/jucees-pedidos/<carimbo>-resultado/` — se o `pix` vier `null`, o mapeamento sai dali.
- ⚠️ **Recebedor:** `ASAAS_RECEBEDORES_GUIA` tem só `18715615000160`. A simulação do passo 3 mostra o
  CNPJ do recebedor do DUA-ES; se não estiver na lista, conferir que é a SEFAZ-ES e incluir no `.env`.
- Ensaio do passo 1 feito com o Banestes (S.A., 672 atos): preenche "OUTROS" + nosso CNPJ e para.

## 0. Retomada — leia isto primeiro (handoff de 2026-08-29)

### 0.1 O solucionador de hCaptcha está PRONTO. A parede mudou de lugar.

**Decisão do dono em 2026-08-29:** construir o RPA, sem esperar convênio. O gate do §5 foi
levantado por quem podia levantá-lo, e o que segue é o resultado medido.

🟢 **O que ficou funcionando (e é reusável em qualquer origem com hCaptcha):** o desafio visual do
Login Único é vencido **dentro da nossa própria aba**, em **2 rodadas, ~R$ 0,07**, e o hCaptcha
emite um token real de ~1.510 caracteres direto no formulário da página.

🔴 **O que continua fechado:** o gov.br **recusa esse token** — `ERL0033800` pelo certificado,
`ERL0000900` pelo CPF, os dois com a frase *"Captcha inválido. Tente novamente."*

⚠️ **Isto derruba a conclusão da auditoria da manhã.** Ela dizia "não compre proxy residencial,
porque resolver na nossa sessão destrava". Resolver na nossa sessão **não destravou**, e o único
suspeito que sobrou é exatamente o que o proxy residencial ataca. A auditoria não foi inútil — ela
eliminou quatro hipóteses e construiu a máquina — mas a recomendação de compra dela está
**revogada**.

**O que foi ELIMINADO, cada um com sua medição:**

| Hipótese | Como caiu |
|---|---|
| Precisa de outro serviço de captcha | ❌ A conta de 2Captcha do `.env` resolve `GridTask`, `GridTask`+`imgInstructions` e `CoordinatesTask` |
| É fingerprint de headless | ❌ 4 corridas: headless, headless+UA `Chrome/151`, **headful de verdade** (`xvfb`) e headful+perfil persistente — desafio abre nas quatro |
| É o User-Agent | ❌ `UA_FIXO` dizia `Chrome/126` contra chromium **151**; corrigido para derivar do navegador, e o desafio continua abrindo |
| O token de farm é o problema | ⚠️ **Parcialmente.** É problema (o token carrega a sessão de quem resolveu), mas resolver na nossa aba **também é recusado** |
| Falta o CPF no envio do certificado | ❌ `accountId` **não é `required`** (a sessão anterior errou nisso). Com CPF (`accountId(11)`) e sem (`accountId(0)`): mesmo `ERL0033800` |
| Nós montávamos o POST errado | ❌ Corrigido — hoje quem envia é o JS do gov.br. Payload nativo `accountId · _csrf · operation · h-captcha-response(1514)`, sem o `g-recaptcha-response` que a página nunca teve. Mesma recusa |
| O token chega vazio ou velho | ❌ Espião no POST: 1.506–1.514 caracteres, emitido ~2 s antes do envio |
| É o certificado A1 | ❌ O caminho do **CPF** falha igual, e ele não toca no certificado |

**O que SOBROU, e é a única variável não testada:** o **IP de datacenter**. Token genuíno,
não expirado, não reusado, no host certo, recusado pela verificação do servidor — essa é a
assinatura clássica de **pontuação de risco** do hCaptcha, e o peso dominante dela é a reputação do
endereço. Nosso proxy BR é uma VM Oracle: IP de nuvem, tão marcado quanto o alemão. ⚠️ Desde
2026-09-06 a produção também é datacenter BR (Hostinger) — mudou o país, não a natureza do IP, então
esta hipótese continua de pé e **não** foi resolvida pela migração.

**Próximo passo era contratar proxy residencial BR — e aí apareceu a trava seguinte (§0.1.2).**

### 0.1.2 🔴 Proxy residencial NÃO se compra e usa: `.gov` é categoria restrita no mercado inteiro

Comprado na IPRoyal em 2026-08-29 (1 GB, US$ 6,25, tráfego não expira). O proxy funciona e entrega
IP **residencial brasileiro de verdade** — `189.113.242.140`, Unifique Telecomunicações,
Blumenau/SC — com sessão fixa segurando o mesmo IP entre chamadas, exatamente como o nosso fluxo
precisa. E os alvos devolvem:

```
CONNECT sso.acesso.gov.br:443 HTTP/1.1
< HTTP/1.1 403 Forbidden
< X-Response-Origin: proxy-server      ← quem recusa é o PROXY, não o gov.br
```

**O bloqueio é por padrão `.gov`, e pega `.gov.br`.** Medido no mesmo proxy, mesma sessão:

| Alvo | Resultado |
|---|---|
| `www.uol.com.br` | ✅ 200 |
| `www4.tjmg.jus.br` | ✅ 404 (responde — `.jus.br` passa) |
| `registradores.onr.org.br` | ✅ 302 |
| `licenciamento.cetesb.sp.gov.br` | 🔴 bloqueado |
| `www.gov.br` | 🔴 bloqueado |
| `www.empresafacil.ro.gov.br` · `sso.acesso.gov.br` · `certificado.sso.acesso.gov.br` | 🔴 bloqueados |

🔴 **Não é defeito da IPRoyal — é política do setor.** Conferido em três provedores: a IPRoyal
libera `.gov` só com verificação de identidade **+ US$ 500 de gasto acumulado**; a Webshare lista
*Government Websites* entre as categorias restritas e pede KYC pela `compliance@webshare.io`; a
Decodo restringe governo, banco e telecom, com KYC (documento com foto + descrição do caso de uso).
**Assumir que "basta comprar proxy residencial" é errado, e custou US$ 6,25 para descobrir.**

⚠️ **Isso muda a natureza do próximo passo.** Ele deixa de ser uma compra (minutos, reversível) e
vira **aprovação de um humano no provedor** (dias, com documento e justificativa) — o mesmo perfil
de custo do convênio do §6, que é grátis e termina em integração sancionada em vez de frágil. O
argumento que colocava o proxy à frente do convênio ("é rápido, é barato, é só trocar env") **caiu
com a medição**.

O 1 GB comprado não se perde: `.jus.br`, `.org.br` e `.com.br` passam, e o tráfego não expira — mas
os alvos que precisam disso (TJMG, ONR) já funcionam pela saída atual, então não há ganho hoje.

### 0.1.1 Como o solucionador funciona (a peça que ficou pronta)

`docker/rpa/src/jucer/desafio.js` + o laço em `app/Services/Jucer/JucerLoginService.php`.

```
abrir ──▶ desafio ──▶ classificarGrade (2Captcha) ──▶ responder ──┐
             ▲                                                     │
             └───────────────── outra rodada ────────────────────--┘
                                                     token ──▶ entrar
```

🔴 **A página conduz o token do começo ao fim; nós só clicamos nos ladrilhos.** `armarDesafio`
clica o botão REAL (`#login-certificate` ou `#enter-account-id`) e é o JavaScript do gov.br que
chama o hCaptcha, preenche `h-captcha-response` e envia por `submitOperationForm`. Chamar
`hcaptcha.execute({async:true})` e montar o envio à mão foi tentado e **produziu o mesmo erro** —
com a desvantagem de também disparar o callback do site, que enviava o formulário pelo caminho do
CPF e matava o contexto no meio da rodada seguinte (`Execution context was destroyed`).

**As cinco armadilhas que custaram uma corrida cada, todas resolvidas no código:**

1. 🔴 **Recortar a grade cedo demais.** O `background-image` aponta para o CDN muito antes de a
   imagem existir na tela. As corridas alternavam grade inteira (~220 kB) e grade **branca**
   (1,2 kB), e a branca era classificada a esmo. O sinal certo é `Image.decode()` **dos nove**,
   mais dois `requestAnimationFrame` — e uma guarda por tamanho de PNG (piso de 60 kB), porque
   grade **pela metade** pesa ~27 kB e passava por qualquer piso frouxo.
2. 🔴 **`.display-error` está sempre no DOM.** O texto *"Por favor, tentar novamente."* existe desde
   o primeiro quadro, com `opacity: 0`. Procurar a frase no `innerText` reporta recusa em **toda**
   rodada — foi uma corrida inteira gastando 6 classificações sem nunca esperar o token. O sinal é
   a **opacidade do pai**.
3. 🔴 **Perguntar pelo iframe antes de perguntar pelo token.** Entre ler a rodada e voltar com a
   resposta passam ~20 s de classificação, e nesse intervalo o hCaptcha pode ter liberado sozinho.
   A ordem certa é token → iframe, senão o desfecho feliz vira `SELETOR_AUSENTE`.
4. 🔴 **Depois do "Avançar" existem TRÊS futuros**, não dois: acabou · outra rodada · **o desafio
   some e o widget fica verificando**. Confundir o terceiro com "parou" abortava login que ia passar.
5. 🔴 **Clique é `page.mouse` em coordenada de página, nunca `element.click()`.** O `boundingBox()`
   do puppeteer já devolve o ladrilho em coordenadas da página principal mesmo dentro do iframe de
   outra origem (medido: ladrilho 0 em `[494,281]` = iframe `484,151` + `10,130` interno). Evento
   sintético não carrega `isTrusted`, que é o que o hCaptcha pontua.

**Contrato do DOM do desafio, medido:**

```
iframe[src*="frame=challenge"]        400×600 dentro da tela do Login Único
  .challenge-prompt > .prompt-text    enunciado, muda a cada rodada
  .challenge-example .image-wrapper   90×90 — a REFERÊNCIA
  .task-grid > .task > .task-image ×9 120×120, 3×3, ordem de leitura
  .button-submit                      "Avançar"
  .refresh.button                     recarrega a rodada
  .display-error                      opacity 0 quando não há erro
```

⚠️ **A referência é recortada da TELA, nunca baixada pela URL** — o `.image` do exemplo é uma tira
de 90×360 com as quatro variantes empilhadas; quem tem 90×90 é o `.image-wrapper`.

### 0.2 O que está NO AR (e não precisa ser refeito)

| Peça | Onde |
|---|---|
| Proxy BR (VM Oracle Always Free, São Paulo, squid autenticado na 44311) | credenciais em `.env`: `RPA_PROXY_*`. Chave SSH da VM: `storage/app/private/ssh/proxy_br` (600, `www-data`), usuário `ubuntu` |
| Import do A1 no boot do contêiner | `docker/rpa/src/certificado.js` + política na IMAGEM (`docker/rpa/Dockerfile`) |
| Proxy no chromium | `docker/rpa/src/navegador.js` (`flagsDeLancamento` + `autenticarProxy` por aba) |
| Login da JUCER | `docker/rpa/src/jucer/login.js` + rotas `/jucer/login/{abrir,desafio,desafio/responder,desafio/recarregar,entrar,descartar}` em `servidor.js` |
| **Solucionador de hCaptcha in-browser** | `docker/rpa/src/jucer/desafio.js` — vence a grade 3×3 na própria aba (§0.1.1) |
| **Laço de login** | `app/Services/Jucer/JucerLoginService.php` — abrir → desafio → classificar → responder → entrar |
| Classificação de grade | `TwoCaptcha::classificarGrade()` (`GridTask` + `imgInstructions`, poll de 2 s) |
| Driver de hCaptcha | `app/Services/Captcha/TwoCaptcha.php` (o CapSolver **descontinuou** hCaptcha) |
| Smoke | `php artisan jucer:smoke-login` (não protocola nada; ~R$ 0,07 de captcha em 2 rodadas). `--cpf=` preenche o CPF do titular; `--sonda-cpf=` entra pelo CPF em vez do certificado, para separar "recusou o captcha" de "recusou o certificado" |
| Evidências | `storage/app/rpa-recon-jucer/` (prints numerados de cada tentativa) |

⚠️ **Nada disso está commitado**, e o working tree tem arquivos de OUTRA sessão
(`docker/rpa/src/tjmg/`, `app/Services/Captcha/CapSolver.php`, docs da CETESB). **Nunca
`git add -A`** — some com o trabalho alheio. Commitar por caminho, um a um.

⚠️ Mudança em `docker/rpa/` só vale depois de `docker compose build rpa && docker compose up -d rpa`
— o diretório vem da IMAGEM, não é bind-mount. Foi o que fez a primeira corrida devolver
`ROTA_INEXISTENTE`.

### 0.3 O laboratório de mTLS que ficou de pé na VM

`nginx` na porta 8443 da VM ecoa o certificado do cliente (`ssl_verify_client optional_no_ca`).
Serve para responder "o chromium está apresentando o certificado?" sem adivinhação — foi ele que
provou que sim. ⚠️ **Se o servidor anunciar lista de CAs (`ssl_client_certificate`), o chromium
deixa de oferecer o certificado** e o teste dá falso negativo. Deixar sem a diretiva.

### 0.4 O que NÃO refazer

- Não voltar ao CapSolver para hCaptcha: os **seis** nomes de task foram recusados, inclusive contra
  o sitekey de demonstração do próprio hCaptcha (§4.2).
- Não montar o POST do Login Único à mão: use `submitOperationForm()` da própria página (§4.2).
- Não suspeitar do certificado: está provado que ele é apresentado e aceito (§4.2, item 1).
- Não testar login com a conta gov.br do `.env` (`CONSULTAS_GOVBR_LOGIN_CPF`): é a credencial que a
  InfoSimples usa nas fontes GOV.BR. Queimar essa conta derruba fonte que já vende.
- Não repetir as quatro corridas de fingerprint do §0.1: headless, UA e perfil persistente já estão
  medidos e **descartados** como causa do desafio.
- Não procurar outro serviço de captcha: a conta de 2Captcha que já temos resolve `GridTask`,
  `GridTask`+`imgInstructions` e `CoordinatesTask` (§0.1).
- 🔴 **Não voltar a montar o envio do formulário à mão.** Foi tentado, mede pior e ainda dispara o
  callback do site, que envia pelo caminho do CPF e mata o contexto (§0.1.1).
- Não suspeitar do CPF ausente nem do certificado: os dois estão medidos e descartados (§0.1).
- Não mexer nas cinco armadilhas do §0.1.1 sem ler o porquê — cada uma custou uma corrida paga. O que faltou nunca foi fornecedor.

## 0. Estado em uma linha

**O portal responde, o fluxo inteiro foi mapeado, e a porta está trancada por hCaptcha.** Toda
operação de login do gov.br — inclusive a do **certificado digital** — dispara desafio de imagem do
hCaptcha. Como a certidão da JUCER **cobra emolumento e identifica quem pede**, atravessar esse
captcha é exatamente o que a regra escrita do projeto proíbe: *"se a origem cobra ou identifica quem
pede, o caminho é convênio, não contorno"* (docblock de `App\Services\Captcha\CapSolver`).

**Recomendação: convênio com a JUCER**, pelo portal legado `convenios.jucer.ro.gov.br` — que é
usuário/senha, sem gov.br e sem captcha, e responde do nosso IP.

## 1. Por que RO e não ES

| | RO | ES |
|---|---|---|
| Portal | `www.empresafacil.ro.gov.br` (**Sigfácil**, Vox Tecnologia) | `simplifica.es.gov.br` (também Sigfácil) |
| Alcance do nosso IP | ✅ responde | ❌ **drop silencioso** em 80 e 443 |
| Alcance de um IP dos EUA | — | ❌ `ECONNREFUSED` |

🔴 ~~**ES está fora do alcance da nossa rede.**~~ **A condição escrita aqui se cumpriu em
2026-09-06.** O veto era: duas redes independentes (nosso VPS na Alemanha, Hetzner AS24940; e a
saída dos EUA do WebFetch) não abriam `simplifica.es.gov.br`, onde mora **todo** serviço da JUCEES —
o host institucional `jucees.es.gov.br` responde, mas só tem menu e links para lá. Cerca por
geo/ASN, com a ressalva literal: *"enquanto não houver saída de rede no Brasil"*.

✅ **Há, desde 2026-09-06.** Do host de São Paulo, `simplifica.es.gov.br` devolve **`200` em 0,15 s**
(medido 2026-09-10). ⚠️ É medição de BORDA — 1,4 KB na raiz, sem exercer formulário, sessão nem
captcha. ES sai do "impossível por rede" e entra em "a investigar", com o mesmo cuidado que o e-SAJ
recebeu antes de virar fato (`../egresso-e-proxies.md` §3.3).

🟢 **Recon de ES em 2026-09-23 (R$ 0, só `curl` do host de SP):**

- `www.simplifica.es.gov.br/certidao-online/login` → `auth.simplifica.es.gov.br/login/govbr` →
  `sso.acesso.gov.br/login?client_id=auth.simplifica.es.gov.br`. **Mesmo desenho de RO, e mesmo
  Login Único que o eproc do TJSP/TJSC já usa em produção.** Todo o `certidao-online` é
  server-side atrás desse login (validar/consulta sem sessão caem em `302 /home`)
- Preço 2026 (`jucees.es.gov.br/tabela-de-valor`, PDF `Tabela_Valores_2026.pdf`): **Simplificada
  R$ 91,56** (todo tipo exceto MEI; mesmo valor Normal/ME/EPP) · **Específica R$ 119,56** · **Inteiro
  teor por ato arquivado** a partir de R$ 16,74 (empresário) até R$ 188,05 (grupo de sociedades)
- 🔴 **O que muda o veredito de 2026-08-29:** a parede de RO era o hCaptcha do gov.br recusando o
  token do login AUTOMÁTICO a partir do IP alemão. Desde 2026-09-19 o projeto não loga o gov.br por
  robô — **login humano uma vez por VNC + sessão mantida viva** (`docs/verticais/advocacia/certidoes-govbr-eproc.md`),
  e o SSO encadeia para outro `client_id` na mesma aba. Esse caminho nunca foi tentado na JUCEES
  nem na JUCER. Próximo passo: encadear `auth.simplifica.es.gov.br` logo depois de um login humano
  do eproc e mapear a tela logada (tipos, formulário, pagamento)
- 🟢 **As juntas estão em DUAS plataformas, e as duas usam o Login Único** (varredura de 2026-09-23,
  R$ 0, só `curl`). Um adapter por família cobre quase o país:
  - **Sigfácil (Vox)** — `www.<host>/certidao-online/login` → `sso.acesso.gov.br` com
    `client_id=auth.<host>`, idêntico nas 11: ES `simplifica.es`, TO `simplifica.to`, RN
    `redesim.rn`, PB `redesim.pb`, GO `portaldoempreendedorgoiano.go`, PI `piauidigital.pi`, RO
    `empresafacil.ro`, AL `facilita.al`, PR `empresafacil.pr`, MA `empresafacil.ma`, SE `agiliza.se`
  - **Portal de Serviços (Keycloak, realm `Portalservicos`, `client_id=certidaoweb`, `.seam`)** —
    `portalservicos.<junta>.gov.br/certidaoweb/selecionarCertidao.seam`, IdP `brasilcidadao` (gov.br)
    nas 8: MG `jucemg` (tem também usuário/senha local), RS `jucisrs`, DF `jucis.df`, MT `jucemat`,
    MS `jucems`, CE `jucec`, AM `jucea`, AP `jucap`. AC usa o mesmo realm em `integrar.ac.gov.br`
  - **Próprias / não mapeadas:** SP (já vende, `jucesp_completa`), RJ (`jucerja.rj.gov.br/Servicos/Certidao`,
    login próprio + gov.br), SC (`cop.jucesc.sc.gov.br`), BA, PE, PA, RR
- ✅ **1º login humano + encadeamento real em 2026-09-23 (R$ 0):** um login gov.br (nível ouro)
  abriu TJSP, TJSC, **JUCEES** e **JUCEMG** pelo `govbr-encadear.mjs`. Primeiro acesso a cada junta
  pediu **"Autorizar"** no gov.br (humano, uma vez). A **JUCEES** exigiu ainda completar
  **"Meus Dados" (endereço)** antes de liberar; depois disso o `certidao-online` mostra Simplificada,
  Específica, Inteiro Teor e Acompanhar. A **JUCEMG** entra em `ERR_TOO_MANY_REDIRECTS` se aberta
  direto no `certidaoweb` — entrar pelo `/Portal/` (lista Simplificada Digital, Específica Digital,
  Inteiro Teor). Falta: mapear formulário e pagamento de cada uma, e o keep-alive das duas sessões
- ✅ **Pagamento medido em 2026-09-23 (sem criar pedido): guia estadual POR PEDIDO, com QR Pix — não
  há saldo pré-pago.** ES: o formulário da simplificada gera **DUA** ("o boleto deve ser gerado em nome
  do Requerente/Empresa/Outros"); a JUCEES aceita Pix pelo QR ao lado do código de barras e a
  simplificada sai **automática** quando a SEFAZ confirma o pagamento. MG: a solicitação emite **DAE**
  (SEF/MG gera QR Pix no DAE; beneficiário = Estado de MG), certidão em até **48 h após a
  compensação** (simplificada/inteiro teor; específica 72 h). ⚠️ A busca de empresa da JUCEMG tem
  **reCAPTCHA** ("Não sou um robô"). A sessão da JUCEMG caiu em ~20 min e **reabriu sozinha** pelo
  gov.br vivo (botão do Keycloak), sem humano
- ✅ **DECISÃO do dono (2026-09-23): NÓS pagamos a guia (Pix do DUA/DAE, conta PJ) e cobramos do
  saldo do usuário emolumento + nossa taxa.** Nunca repassar o Pix ao cliente como fluxo padrão.
  Débito do saldo ANTES de gerar a guia; estorno se a guia vencer sem pagamento ou a certidão não
  sair. Em aberto: valor da taxa, pagamento manual (assistido) × banco com API, aval ao reCAPTCHA
  da JUCEMG
- ⚠️ **Pagamento é a pergunta aberta:** emolumento por pedido, pago pela nossa conta. Se for
  boleto/DAE sem API, o molde é o atendimento ASSISTIDO (como IEF e CETESB), não a esteira síncrona

💡 **Sigfácil é plataforma compartilhada** — o bundle lista `es`, `pb`, `ma`, `se`, `pr`, `al` além
de RO. Um adapter serve vários estados; foi o principal argumento a favor de RO como primeiro alvo.

## 2. Mapa de hosts — MEDIDO

```
Portal (Angular):   https://www.empresafacil.ro.gov.br      ⚠️ o `www.` é obrigatório (§2.1)
API legado:         https://legacy.empresafacil.ro.gov.br/sigfacil     (Symfony, 400 = rota inexistente)
Autenticação local: https://autenticacao.empresafacil.ro.gov.br        (usuário/senha, SEM captcha visível)
Autenticação gov.br:https://auth.empresafacil.ro.gov.br/login/govbr
Assets:             https://sigfacil.staticvox.com.br/ro/…
Convênios (legado): https://convenios.jucer.ro.gov.br       ← usuário/senha, PHP antigo, sem gov.br
```

🔴 **`www.jucer.ro.gov.br` tem certificado VENCIDO** (Let's Encrypt E8) e só abre com `-k`; ele é um
meta-refresh para `rondonia.ro.gov.br/jucer`, que **não responde** do nosso IP (nem por IPv4 nem por
IPv6). Todo o material institucional da JUCER (tabela de UPF, manuais) está atrás disso.

### 2.1 O `www.` não é detalhe

Sem `www.`, o SPA quebra no boot com `TypeError: Cannot read properties of null (reading '1')` — ele
deriva o subdomínio do hostname e o `match()` volta `null`. Com `www.` o app monta normalmente (leva
~20 s até sair do esqueleto). Pelo mesmo motivo, `empresafacil.ro.gov.br/s/login` redireciona para
**`empresafacil-auth.ro.gov.br`, que é NXDOMAIN em DNS público** (conferido nos autoritativos de
`ro.gov.br`); com `www.` o destino é `auth.empresafacil.ro.gov.br`, que existe. **Sempre entrar pelo
`www.`.**

## 3. O fluxo de login — MEDIDO

```
GET  https://www.empresafacil.ro.gov.br/certidao-online/login
302  https://auth.empresafacil.ro.gov.br/login/govbr?return=…/certidao-online/pre-login&resource=certidao-online
302  /connect/govbr
302  https://sso.acesso.gov.br/authorize?response_type=code
       &client_id=auth.empresafacil.ro.gov.br
       &scope=openid+profile+phone+email
       &redirect_uri=https%3A%2F%2Fauth.empresafacil.ro.gov.br%2Fauth%2Flogin%2Fcheck-govbr%2F
200  https://sso.acesso.gov.br/login?client_id=…&authorization_id=…      ← tela do gov.br
```

OIDC padrão do Login Único. A tela oferece CPF+senha, banco, QR code, **certificado digital** e
certificado em nuvem.

**O botão do certificado, medido:**

```html
<button id="login-certificate" type="submit" name="operation" value="login-certificate"
        formaction="https://certificado.sso.acesso.gov.br/login?client_id=…&authorization_id=…">
```

Campos do formulário `#loginData`: `accountId` (CPF, `required`), `_csrf`, `operation-field`,
`provider-id-field`, `flow-token-field` e **`h-captcha-response`**.

⚠️ Um `GET` direto no `formaction` **funciona** e serve a mesma tela pelo host de mTLS
(`certificado.sso.acesso.gov.br`) — não é erro, e não autentica nada por si.

## 4. 🔴 A parede: hCaptcha em toda operação de login

**hCaptcha invisível, `sitekey 93b08d40-d46c-400a-ba07-6f91cda815b9`**, carregado por
`js.hcaptcha.com/1/api.js?…&render=explicit`. Quatro tentativas, quatro resultados:

| Tentativa | Resultado |
|---|---|
| Clique real (mouse) no `#login-certificate` | **Nada acontece** — o CPF é `required` e a validação HTML5 barra o submit em silêncio |
| Clique com `formnovalidate` + `required` removido | Nada acontece: o JS da página intercepta e chama o hCaptcha |
| `form.submit()` manual para o `formaction` (sem token) | Chega ao host de mTLS e volta com **`ERL0033600`** — *"Ocorreu um erro na requisição"* |
| CPF preenchido + "Continuar" | Não navega: o submit espera o token |

🟢 **A causa foi vista, não deduzida:** o print `22-cert-no-host-mtls.png` mostra o **desafio de
imagem do hCaptcha** aberto ("Clique em todos os conceitos apresentados na referência") com o
spinner ao lado de *Seu certificado digital*. **A parede não é o certificado — é o captcha**, e ele
guarda inclusive o caminho do A1.

**Evidência:** `storage/app/rpa-recon-jucer/` (9 capturas, do redirect ao desafio).

### 4.1 O A1 foi montado e funciona — o problema não é ele

A receita do §7 de [`../camada-consultas/sefaz-mg-cdt.md`](../../plataforma/camada-consultas/sefaz-mg-cdt.md) foi
executada no `oficialdata-rpa-1` e chegou até o fim:

- `libnss3-tools` instalado, banco NSS em `/home/rpa/.pki/nssdb`, `pk12util` importou o e-CNPJ
  (`F D D SERVICOS LTDA:63112970000107`) com a cadeia completa;
- política `AutoSelectCertificateForUrls` em `/etc/chromium/policies/managed/`, filtro pelo CN do
  **emissor** (`Autoridade Certificadora SERPRORFBv5`, exato), conferida em `chrome://policy` por
  travessia de shadow DOM: **"Mandatory OK"**.

✅ **Tudo isso foi REMOVIDO ao fim da medição** — banco NSS (com a chave privada dentro), política e
`nss-tools`. O contêiner voltou ao estado da imagem. Refazer leva ~2 min e está documentado.

## 4.2 O que foi CONSTRUÍDO e o que a construção provou (2026-08-29, tarde)

A fundação inteira está no ar e é reaproveitável por qualquer alvo futuro:

| Peça | Estado |
|---|---|
| **Proxy BR** (VM Oracle Always Free em São Paulo, squid autenticado) | ✅ no ar. Da VM, `simplifica.es.gov.br`, `rondonia.ro.gov.br` e `dare.sefin.ro.gov.br` respondem **200** — a cerca de IP caiu |
| **A1 no chromium** | ✅ automático: `src/certificado.js` monta o banco NSS no boot e a política `AutoSelectCertificateForUrls` vive na IMAGEM (`docker/rpa/Dockerfile`) |
| **Proxy no chromium** | ✅ `--proxy-server` + `page.authenticate` por aba (`RPA_PROXY_*`) |
| **Rotas** `/jucer/login/{abrir,entrar,descartar}` | ✅ sessão de 5 min entre as duas chamadas (o `authorization_id` é efêmero) |
| **`TwoCaptcha`** (PHP) | ✅ driver novo — o CapSolver **descontinuou hCaptcha** (6 nomes de task recusados, inclusive contra a demo do próprio hCaptcha) |
| **`jucer:smoke-login`** | ✅ percorre abrir → resolver → entrar, sem protocolar nada |

**As três medições que fecham o diagnóstico:**

1. 🟢 **O certificado É apresentado e o gov.br o aceita.** `curl --cert` e o chromium, os dois pelo
   proxy, recebem `302 → demo-auth.redesim.ro.gov.br` no host de mTLS — e o handshake mostra
   `Request CERT (13)` seguido de `Certificate (11)`. Um servidor nginx nosso, com
   `ssl_verify_client optional_no_ca`, ecoou `subject=CN=F D D SERVICOS LTDA:63112970000107`.
   ⚠️ Nesse teste, servidor que anuncia lista de CAs faz o chromium **não oferecer** o certificado —
   o falso negativo custou uma rodada. Sem `ssl_client_certificate`, ele oferece.
2. 🟢 **O POST sai completo:** `accountId(0) _csrf(36) operation(17) h-captcha-response(1506)`.
3. 🔴 **O gov.br RECUSA token de farm.** Mesmo erro nos dois caminhos e nos dois modos do 2Captcha
   (com proxy e proxyless): `Captcha inválido` — `ERL0033800` pelo certificado, `ERL0000900` pelo
   CPF. Como o caminho do CPF falha igual, **não é problema do certificado**.

**Mecânica da tela, medida** (vale para todo portal que autentica no Login Único):

- o formulário `#loginData` posta na PRÓPRIA URL; cada botão declara `operation`
  (`enter-account-id` no Continuar, `login-certificate` no certificado, que ainda traz `formaction`
  para `certificado.sso.acesso.gov.br`);
- `submitOperationForm()` (de `/assets/govbr/js/scripts.js`) **renomeia** `operation-field` para
  `operation` e envia. Montar o POST à mão diverge do que o servidor espera;
- o widget é `hcaptcha.render('hcaptcha', { size: 'invisible', callback: onHcaptchaCallback })`, e o
  callback é só `document.getElementById('loginData').submit()` — **o token não passa por código do
  site**: quem injeta o campo `h-captcha-response` no formulário é o próprio widget. Por isso não
  existe campo de captcha no HTML inicial;
- sem `rqdata`: é hCaptcha comum, não enterprise.

🔴 **Deixar o widget rodar no nosso chromium abre desafio de imagem** — inclusive com IP brasileiro
e com as marcas de automação mascaradas (`navigator.webdriver`, `languages`, `plugins`,
`--disable-blink-features=AutomationControlled`). O sinal que sobra é o IP de **datacenter**.

**Caminhos que restam — reordenados pela CONSTRUÇÃO do §0.1 (2026-08-29, noite):**

1. **Convênio JUCER** — sem gov.br, sem captcha, e o e-mail ainda não saiu (§6). Grátis, responde
   do nosso IP atual, e passou à frente porque o proxy também virou espera-por-humano (§0.1.2).
2. **KYC num provedor de proxy residencial** (Decodo ou Webshare) para liberar `.gov.br`. Nosso
   caso é defensável — certificado e conta da própria empresa, registro público, emolumento pago —
   mas leva dias e exige documento. Só isso destrava a hipótese do IP, que segue sendo a única de
   pé tecnicamente.
3. **Pedir o endpoint à InfoSimples** (§7). Grátis, não bloqueia nada.
4. ~~Resolver o desafio no nosso navegador~~ — ✅ **FEITO, e não bastou.** A máquina está no ar e é
   reusável em qualquer origem com hCaptcha; só não vence a pontuação de risco do Login Único.

## 5. A regra do projeto que este alvo encosta

O docblock de `App\Services\Captcha\CapSolver` é explícito:

> 🔴 **Só para origem PÚBLICA, gratuita e sem login.** Não é chave-mestra: portal com credencial,
> emolumento ou termo de uso que proíba automação continua fora — ali o captcha é a menor das
> barreiras. A regra prática é a da camada de RPA: **se a origem cobra ou identifica quem pede, o
> caminho é convênio, não contorno.**

A certidão simplificada da JUCER **cobra** (emolumento em UPF, boleto, emissão automática só após
compensação bancária) e **identifica quem pede** (conta gov.br). Os dois gatilhos da regra, ao mesmo
tempo. Resolver o hCaptcha do Login Único para operar em nome de uma conta gov.br é decisão de dono,
não de implementação.

✅ **O dono decidiu em 2026-08-29: construir.** O gate caiu para ESTE alvo, com o certificado A1 da
própria empresa (`F D D SERVICOS LTDA:63112970000107`) e a conta gov.br dela. A regra continua de pé
para todo alvo em que não houver decisão equivalente — e continua sendo decisão de dono, nunca de
implementação.

## 6. Caminho recomendado — convênio

`https://convenios.jucer.ro.gov.br` responde do nosso IP: PHP legado, formulário **usuário/senha**,
sem gov.br, sem captcha na tela de login, com um `valida.php` ao lado. É a mesma forma do ONR —
credencial própria, pré-pago, emissão. O que perguntar à JUCER (`empresafacil@jucer.ro.gov.br`,
(69) 3216-8606 / 3216-8640):

1. Existe convênio para **empresa privada** consumir certidão simplificada em volume? Qual o rito?
2. O acesso conveniado emite **pela web** (`convenios.jucer.ro.gov.br`) ou existe **web service**?
3. Preço por certidão para conveniado, e forma de recarga (pré-pago? boleto mensal?).
4. O convênio dispensa o gov.br por pedido, ou a credencial é só para o operador?
5. A certidão sai **na hora** para conveniado, ou segue dependendo de compensação bancária? Há **PIX** com confirmação imediata em algum dos dois caminhos?

⚠️ **O bloqueio de dinheiro é PAGAR BOLETO, não intermediar emolumento** — intermediar já fazemos
no ONR (pesquisa prévia, visualização de matrícula, inteiro teor): cotação, cobrança do cliente
antes de protocolar, emolumento saindo do nosso pré-pago e reconciliação. O que não temos é trilho
de pagamento **saindo** (o Mercado Pago é de recebimento), e o caminho cidadão da JUCER emite um
boleto por pedido. **Com conta pré-paga de conveniado o problema some** e a máquina do ONR é
reaproveitável quase 1:1 — por isso as perguntas 3 e 5 são as que decidem o produto.

**Enquanto não sai:** a `Fonte` já pode nascer atrás do contrato — a regra do diretório é *"RPA é
ponte, não destino; todo alvo nasce atrás do MESMO contrato que a integração oficial vai ter"*.

## 7. Caminho alternativo, se o convênio não existir

**Pedir o endpoint à InfoSimples** (F4 da UTAM). Eles constroem sob demanda — foi assim que a
família SP existe (9 slugs em `junta-comercial/sp/*`). O pedido é grátis e não bloqueia nada. Risco
conhecido: os três estados cobram emolumento, o que muda a economia para o provedor também.

## 8. O que NÃO fazer

- **Não resolver o hCaptcha do gov.br** para automatizar login enquanto a regra do §5 estiver de pé
  e sem decisão explícita do dono.
- **Não estimar ES pelo silêncio da rede** — o drop é cerca de IP, não prova de que o serviço não
  exista. Reavaliar assim que houver saída no Brasil.
- **Não entrar sem o `www.`** (§2.1): o SPA quebra e o redirect cai em host inexistente.
- **Não confundir `autenticacao.` com `auth.`** — o primeiro é a conta local do Sigfácil, o segundo
  é a ponte para o gov.br.

## 9. Log

| Data | O que aconteceu |
|---|---|
| 2026-08-29 (noite, 2) | **Proxy residencial comprado (IPRoyal, 1 GB, US$ 6,25) e ele NÃO serve:** `.gov` é categoria restrita no mercado inteiro. IP residencial BR real (Unifique, Blumenau) e sessão fixa funcionam, mas todo `.gov.br` volta `403` do PRÓPRIO proxy. IPRoyal exige US$ 500 de gasto; Webshare e Decodo exigem KYC. `.jus.br`/`.org.br`/`.com.br` passam. **O próximo passo virou espera-por-humano, igual ao convênio** |
| 2026-08-29 (noite) | **Solucionador de hCaptcha in-browser CONSTRUÍDO, ~R$ 0,60 de captcha em 8 corridas.** Vence a grade 3×3 do Login Único em 2 rodadas e o hCaptcha emite token real de ~1.510 chars no formulário da página. **O gov.br recusa assim mesmo** (`ERL0033800`/`ERL0000900`). Eliminados por medição: serviço de captcha, fingerprint headless, UA, CPF ausente, montagem do POST, token vazio/velho e o certificado A1. Sobrou o **IP de datacenter** — a recomendação de proxy residencial VOLTA, agora medida. 5 armadilhas do widget documentadas no §0.1.1 |
| 2026-08-29 (tarde) | **Auditoria da compra recomendada, R$ 0,10 de captcha.** As 4 perguntas do §0.1 respondidas medindo: a conta de 2Captcha já resolve `GridTask`/`imgInstructions`/`CoordinatesTask`; headless, UA e perfil persistente **descartados** como causa do desafio (4 corridas na tela real, `hcaptcha.execute()` sem submeter nada); `convenios.jucer.ro.gov.br` conferido de novo (200 do IP alemão, PHP 5.4, sem captcha) e o e-mail do §6 **ainda não saiu**. **Proxy residencial descartado — conclusão REVOGADA na mesma noite, ver linha acima.** Achado colateral: `UA_FIXO` declara `Chrome/126` contra chromium 151 |
| 2026-08-29 | Recon completo, R$ 0,00. Hosts mapeados, fluxo OIDC medido, A1 montado no chromium e removido depois. Parede identificada: hCaptcha em toda operação de login do gov.br, print do desafio guardado. Recomendação: convênio JUCER |

## Vigilância e contrato revalidados — 15/10/2026

O monitor existente foi religado no Chrome ativo, sem recriar navegador/container nem usar `--relogar`. Relatos por alvo, silêncio independente, lembretes 6h e recuperação; estados/expectativas duráveis e espelho em volume compartilhado. Isso não homologa emissão de novas juntas ou duração/renovação de sessão.

Detalhes e pendências na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).
