---
status: vigente
atualizado: 2026-10-05
owner: OficialData
tags: [rpa, playbook, metodo, aprendizados, alvo-novo]
---

# Playbook — construir um RPA novo


> 🔴 **Bateu em captcha ou em "acesso automatizado"? A resposta NÃO está aqui.** Vá para
> [`README.md` § Perfil do navegador — a escada anti-detecção](README.md#-perfil-do-navegador--a-escada-anti-detecção):
> 19 arranjos medidos em 2026-09-01 mostraram que a denúncia estava no perfil do navegador
> (WebGL ausente, `screen` 800×600, 22 fontes, Client Hints incoerentes), e **não** em IP, proxy,
> solucionador ou motor — todos testados e reprovados. Corrigir o perfil é grátis; comprar proxy
> antes disso é queimar dinheiro na variável errada.

O que a Pesquisa Prévia do ONR ensinou, escrito para o **próximo alvo** (CNIB, CENSEC, JUCESP, o
que vier). Cada item aqui custou corrida, dinheiro ou diagnóstico errado. Não é teoria.

> Complementa o [`README.md`](README.md) (fundação e invariantes) e o
> [`pesquisa-previa-arquitetura.md`](../../provedores/onr/pesquisa-previa-arquitetura.md) (desenho de um alvo pronto).
> Aqui é o **método**: a ordem de fazer as coisas e as armadilhas de cada etapa.

---

## Fase 0 — Reconhecimento, e ele é de graça

**Regra:** só se gasta dinheiro depois que o contrato está medido. O levantamento inteiro do ONR
custou R$ 0, e o do PNB também.

### 0.1 Existe canal oficial?

API, Web Service, convênio. Se existe, **ele é o destino** — o RPA é ponte com data de validade.
Escrever isso no doc do alvo, com o custo e o prazo do convênio, para a decisão não se perder.

### 0.2 Ler os termos do SERVIÇO, não do portal

No RI Digital a vedação a robô é **escopada em um serviço só**. A leitura genérica ("o portal proíbe
automação") teria matado o projeto inteiro à toa. Ler o termo específico do serviço que se quer
consumir.

### 0.3 O bundle JS publica o contrato inteiro

🔴 **Este é o atalho que mais economiza tempo, e quase ninguém tenta.** Portal moderno é SPA; a
camada de API dele está no JavaScript servido publicamente. Sem sessão, sem custo.

```bash
# 1. o index e os chunks de entrada
curl -s https://APP/ | grep -oE '(src|href)="[^"]*\.js"'

# 2. Nuxt: manifesto de build
curl -s https://APP/_nuxt/builds/latest.json

# 3. fecho TRANSITIVO — chunk importa chunk; um passo só não basta
#    (varrer, baixar os novos, repetir até não achar nome novo)
grep -ohE '"\./[A-Za-z0-9_-]{8}\.js"' *.js | tr -d '"' | sed 's#.*/##' | sort -u

# 4. o ouro: a camada de serviço, com os caminhos e os verbos
grep -oE '/v[0-9]/[a-zA-Z0-9_/{}$.-]+' *.js | sort -u
```

Procurar por um arquivo com nome tipo `*.service-*.js`: costuma trazer o mapa de rotas COMPLETO,
com verbo e corpo. Foi assim que saíram três endpoints que ninguém sabia que existiam
(`estatisticas`, `pagamento/recibo`, `ocorrencias/uf/qtd`).

**Sourcemaps** (`.js.map`) quando publicados dão o código original. O contrato de pagamento do SIPE
saiu de um.

### 0.4 🔴 O app principal pode ser só o LANÇADOR

**A armadilha mais cara desta implementação.** Dez sondagens deram 401 procurando o relatório em
`app.onr.org.br`. Ele nunca teve a tela — só um item de menu apontando para outro host. A UI vivia
em `pesquisaprevia.onr.org.br`, deploy separado (qiankun microfrontend).

Antes de concluir "não existe", conferir se a tela é do host que você está sondando:

```bash
# o bundle do app cita o serviço? se só aparece como item de menu, a tela está noutro lugar
grep -o 'service_codename:"[^"]*"' *.js

# sondar subdomínios prováveis
for h in servico.DOMINIO sv-servico.DOMINIO app2.DOMINIO; do
  getent hosts "$h" >/dev/null && curl -s -o /dev/null -w "$h %{http_code}\n" "https://$h/"
done
```

### 0.5 Existe documento (PDF) para baixar?

Pergunta de produto, não de curiosidade: sem comprovante da origem o cliente paga e não fica com
peça. **Como responder sem adivinhar rota:**

```bash
grep -E 'responseType.{0,20}(blob|arraybuffer)' *.js   # nada = não existe download por API
```

Se não houver nenhum, **pare de procurar rota** — a resposta é que o documento é montado no
cliente. Aí o caminho é imprimir a tela (§3.4).

### 0.6 401 não distingue "não existe" de "não pode"

Gateway costuma devolver 401 para rota inexistente. Então sondar caminhos às cegas **não conclui
nada**: nem a ausência, nem a falta de permissão. Só o bundle conclui.

### 0.7 🟢 Antes de montar robô, tente HTTP puro com o corpo INTEIRO do navegador

Medido no STJ (2026-09-28, `docs/plataforma/camada-consultas/stj-certidao-direta.md`): a primeira
tentativa por `curl` devolveu o formulário em branco, **sem erro**, e parecia exigir navegador. Uma
rodada no Chrome da casa capturando o `postData` do envio mostrou o que faltava: dois campos VAZIOS
(`parteCPF`, `parteNome`) que o servidor exige presentes. Com o corpo idêntico ao do navegador, o
`curl` recebeu o PDF em 0,4 s — virou provider HTTP no Laravel, sem RPA, sem nó, sem imagem.

Regra: **copie o corpo que o navegador manda, campo a campo, antes de concluir que precisa de
navegador.** Recusa muda (mesma página de volta, sem mensagem) é sintoma de corpo incompleto tanto
quanto de bloqueio. O contrário também existe — no CJF a borda F5 recusou o MESMO POST por HTTP e só
o Chrome passou —, então a conclusão sai da medição com corpo completo, nunca da primeira recusa.

🔴 **O corpo do navegador inclui o que o JS da página escreve ANTES do submit** — e o HTML estático
não mostra. No eproc do TJSP (2026-09-29) seis envios reais bateram em validação e depois em `500`
porque o hidden `certidao_terceiros` nasce vazio e só o botão *"Solicitar para outra pessoa"* grava
`"true"` nele; sem isso o servidor espera o titular logado. Ler os handlers (`.val(...)`,
`prop('disabled')`) do `<script>` inline antes do 1º envio: campo desabilitado não viaja, hidden
preenchido por JS viaja, e botão de submit com `name` também viaja.

---

## Fase 1 — Sessão, o recurso mais caro

**Invariante:** login é a parte cara e frágil; faz uma vez, usa muitas. Cada login novo é uma chance
de captcha.

- **Jar em VOLUME**, não em memória: restart de container e reciclagem de browser não podem custar
  login. Modo `0600` — depois do login, o jar **é** a credencial.
- **Validade declarada pelo portal manda** sobre o palpite de config. O ONR devolve `expiration` em
  toda chamada e a janela **desliza** (4 h rolantes). Usar o palpite tendo o número real fazia
  re-login de hora em hora à toa.
- **Renovação proativa**: descobrir sessão morta no meio de um pedido pago é o cenário que deixa
  dinheiro gasto e pedido órfão.
- **Plugue de credencial isolado na camada de sessão.** Hoje é cookie colado por humano; amanhã é
  certificado A1. Trocar não pode tocar o cliente da API.

### 1.1 🟢 GOV.BR: login humano UMA VEZ destrava qualquer alvo atrás da MESMA porta

**Medido em 2026-09-19 no eproc do TJSP** (`docs/verticais/advocacia/certidoes-govbr-eproc.md`
§3.4) e generalizável — é o mesmo truque que a InfoSimples usa (o cliente "conecta a conta GOV.BR
UMA vez" e isso vale por ~1 ano; a conta é sempre pessoal e humana, nunca "de sistema").

**O insight:** o captcha do gov.br mora no LOGIN (estabelecer a sessão SSO), não necessariamente em
cada request seguinte. Se o alvo só exige "ter uma sessão gov.br válida" (nível Prata/Ouro), então:

1. Humano loga UMA VEZ, de verdade, pelo Chrome do `rpa-1` — nunca automatizar o login em si, é
   exatamente aí que mora o hCaptcha. Ver receita de acesso em §1.1.1 abaixo.
2. Extrai os cookies via CDP (não precisa de browser depois disso — testado: `fetch` puro reproduz
   a sessão, o cookie não prende no fingerprint do Chrome que abriu).
3. Persiste em `/estado/<familia>/` pelo `sessao.js` **genérico** já existente (`familia` é
   parâmetro — não precisa de mecanismo novo por alvo, só uma pasta nova).
4. Mantém viva com um `<familia>:sessao-manter` batendo a **intervalo dentro do TTL que o PRÓPRIO
   servidor declara** — nunca chutar. O TTL sai do header `Set-Cookie` (`Max-Age`/`expires`) ou de
   um campo explícito na resposta (o PNB do ONR devolve `expiration` em `verify_token`). Medido no
   TJSP: sessão Laravel padrão, `Max-Age=3600` (1 h), ROLANTE — cada toque reemite. Sem toque, morre
   exatamente no prazo declarado (confirmado empiricamente, não só suposto pelo header).

**🟢🟢 O LOGIN em si pode ENCADEAR — medido 2026-09-22, muda o cálculo de custo por alvo novo.**
Depois do login humano no alvo 1, navegar (clique real, mesma aba, SEM fechar nada) pro
`/identificarSolicitante`-equivalente do alvo 2 pode autenticar **sozinho**, sem 2FA de novo —
`sso.acesso.gov.br/authorize` reconhece a sessão gov.br viva e completa o handshake OIDC/Keycloak
inteiro sem tela de login. Cadeia completa e prova em
`docs/verticais/advocacia/certidoes-govbr-eproc.md` §3.4. **A janela é CURTA** (medido: cookie
replay 12 min depois falhou, aba contínua 0 min funcionou — o número exato entre esses dois
extremos não foi medido) — só vale se o segundo login acontecer em SEGUIDA do primeiro, sem
intervalo. **Modo `encadear` construído em 2026-09-23** (§1.1.2): 1 login humano + N saltos
automáticos via CDP, na mesma aba, antes da janela fechar. **Testar cada alvo novo isolado primeiro** (a receita normal, 1 login completo) antes
de contar com o encadeamento — um alvo com a integração gov.br quebrada por dentro (visto no TJMS:
nunca saía do próprio domínio) não se beneficia de sessão nenhuma, viva ou não.

**🔴 Isto NÃO generaliza sozinho — verificar antes de investir a sessão de VNC:** existe alvo onde
estar autenticado no gov.br **não afrouxa nada**, porque o captcha é da APLICAÇÃO por trás do SSO,
não do login em si. `servicos.receitafederal.gov.br` (CND Federal) é esse caso — medido: "sessão
gov.br válida + nosso token → `023` igual" (`cnd-federal.md`). Antes de montar VNC e keep-alive,
testar rápido e barato: bater autenticado × anônimo no MESMO endpoint e comparar o comportamento do
captcha. Se não mudar nada, o alvo não é candidato a este padrão — o problema está noutro lugar
(perfil do navegador, ver topo deste doc).

**Candidatos a avaliar** (nenhum confirmado ainda, cada um exige o teste acima antes de começar):
qualquer fonte hoje presa atrás de GOV.BR prata/ouro onde a barreira é só "estar logado" — TJSC
(mesmo sistema do TJSP), e outras que forem aparecendo. Registrar o resultado do teste (positivo OU
negativo) no doc do alvo, mesmo que a resposta seja "não serve aqui" — evita repetir a pergunta.

#### 1.1.1 Como logar UMA vez sem automatizar nada

🟢 **Script pronto, não reconstruir na mão:** `docker/rpa/ferramentas/login-humano-vnc.sh`
(`abrir --rotulo <nome> --url <alvo>` / `fechar --rotulo <nome>`) faz os passos 1, 2 e 4 abaixo —
display isolado auto-alocado, Chrome honesto, x11vnc com senha aleatória, e cuidado de não matar o
display de outro rótulo se dois logins rodarem em paralelo. O que o script NÃO faz (de propósito,
é bloqueado pro agente): os dois comandos `iptables` do passo 3, que ele imprime prontos pro
operador colar.

Login humano de verdade, olho no olho com o captcha, mas dentro do `rpa-1` (importa que o cookie
nasça no MESMO ambiente/IP que vai reusá-lo depois — não testado se cookie exportado de fora
funciona igual, e é mais barato garantir do que medir):

1. `Xvfb` num display ISOLADO do de produção (`:98` se produção usa `:99`) — zero risco a job
   automatizado rodando ao mesmo tempo.
2. Chrome HONESTO no display isolado: `spawn` do binário puro (nunca `puppeteer.launch`, que injeta
   `--enable-automation`), porta de depuração efêmera, `--disable-blink-features=AutomationControlled`
   — mesma receita do `cnd-federal/emissao.js` §Fase 2 deste playbook.
3. Acesso remoto pro humano ver e clicar: **túnel SSH `-L` é o padrão, mas pode falhar de forma
   sistemática e nada óbvia** no Windows do operador (medido 2026-09-19: 3 portas diferentes, com e
   sem admin, não era exclusão de porta do Hyper-V — causa não identificada). Fallback que funcionou
   de primeira, DAS DUAS vezes que foi preciso: DNAT temporário no host, escopado ao IP do operador,
   direto pro `IP_DO_CONTAINER:porta` — sem túnel nenhum. Fechar a regra assim que o cookie for
   extraído. Dado o padrão (2/2), pular direto pro DNAT da próxima vez é razoável.
4. `x11vnc` no display isolado é como o humano enxerga a tela. **Ação de rede (abrir porta, VNC ou
   DNAT, e até `bash -n` num script que CONTÉM essas palavras) é bloqueada pelo classificador de
   permissão do Claude Code** ("Expose Local Services"/"External Ingress Tunnel") — o classificador
   olha o CONTEÚDO do comando/arquivo, não só o comportamento real. Rodar manualmente (o operador
   com shell no host) é o caminho, não vale tentar contornar.
5. Depois do login: extrair cookies via CDP (`Network.getAllCookies` na sessão do CDP, não só
   `page.cookies()` — pega os domínios todos, inclusive os de SSO fora do domínio alvo) e persistir.
6. Derrubar tudo (`fechar --rotulo <nome>` do script cobre x11vnc/Chrome/Xvfb; a regra de
   `iptables` é o operador que criou e é o operador que remove) — a superfície temporária não fica
   de pé depois de extrair o cookie.

#### 1.1.2 Encadear: um login humano abre todos os alvos (2026-09-23)

```bash
docker/rpa/ferramentas/login-humano-vnc.sh abrir    --rotulo govbr --url https://certidoes.tjsp.jus.br/identificarSolicitante
# humano loga no gov.br pelo VNC; em seguida, SEM intervalo:
docker/rpa/ferramentas/login-humano-vnc.sh encadear --rotulo govbr --alvos eproc,jucees,jucemg [--espera 180]
docker/rpa/ferramentas/login-humano-vnc.sh fechar   --rotulo govbr
```

- Alvos e grupos (`eproc`, `sigfacil`, `portal-servicos`, `juntas`, `ccc`, `todos`) moram em
  `docker/rpa/ferramentas/govbr-encadear.mjs`. Alvo novo = 1 linha no `ALVOS` + teste em
  `docker/rpa/testes/govbr-encadear.test.js`
- O script vai por STDIN ao `rpa-1` (`node --input-type=module -`): **não exige rebuild nem restart**
  do container, que derrubaria a sessão de 1 h do eproc
- **Nunca toca a tela do gov.br.** Alvo parado lá (1º acesso pede "Autorizar"; sessão caída pede
  login) → avisa no terminal e espera o humano no VNC até `--espera`. Keycloak do alvo com botão
  gov.br (Portal de Serviços, TJSC) → ele segue o link sozinho
- Eproc autenticado → importa o jar pela rota `/tjsp-eproc/sessao/importar` (a mesma do
  `extrair-cookies.mjs`). Junta autenticada → `SEM_MANUTENCAO`: abriu, mas nenhum job mantém essa
  sessão viva ainda. É o próximo passo de cada junta
- Estados no relatório: `AUTENTICADO` · `GOVBR` · `BROKER` · `LOGIN` · `BLOQUEADO` (WAF, ex.: TJSC
  devolve "Bloqueio temporário" com Support ID `_BOT` a curl/headless) · `ERRO_REDE` · `OUTRO`.
  Nunca imprime cookie nem query string. Exit 0 só se todos autenticaram
- Provado em container descartável da imagem do RPA: sem rede (conecta, relata, desconecta sem
  fechar o Chrome) e com rede, só leitura (JUCEMG seguiu o broker até o gov.br; JUCEES foi direto).
  **Falta a 1ª rodada com login humano de verdade**

#### 1.1.3 Sonda: quanto a sessão do gov.br dura (2026-09-23) — o número que decide o 24/7

🔴 **RESULTADO da 1ª medição (login 2026-09-23 ~15:40 SP):** a sessão do gov.br **morreu em ~90 min
MESMO com uso a cada 10 min** — última leitura VIVO 17:06, morta antes das ~17:16 (a aba parou na
tela de login com hCaptcha, `client_id=portal-logado.estaleiro.serp`). Ou seja: **ping não renova o
gov.br; há teto curto.** Na mesma noite, TJSP e TJSC seguiram vivos porque o jar do TRIBUNAL tem
keep-alive próprio, e as sessões de JUCEES/JUCEMG (sem keep-alive) morreram. **Conclusão de
desenho:** manter o gov.br vivo não é caminho; o 24/7 vem de **keep-alive por aplicação** (como o do
eproc), com o gov.br usado só no login. Falta medir o teto de sessão de cada junta mantida viva
(Keycloak da JUCEMG caiu em ~20 min ocioso). A sonda travou 7 h nessa aba — agora tem teto de 2 min
por leitura (estado `TRAVADA`).

Encadear só reabre site sem senha enquanto o **gov.br** estiver vivo. Dois números nunca medidos
decidem quantas vezes um humano precisa relogar: a sessão se renova com uso? tem teto absoluto?

```bash
# depois do login humano (e do encadear), mantendo o Chrome aberto:
docker/rpa/ferramentas/login-humano-vnc.sh sonda        --rotulo govbr --intervalo 10
docker/rpa/ferramentas/login-humano-vnc.sh fechar       --rotulo govbr --so-vnc   # fecha SÓ a porta do humano
docker/rpa/ferramentas/login-humano-vnc.sh sonda-status --rotulo govbr            # a qualquer hora
docker/rpa/ferramentas/login-humano-vnc.sh sonda-parar  --rotulo govbr
```

- A cada N min abre aba própria em `contas.acesso.gov.br`: sessão viva fica na conta, morta cai em
  `sso.acesso.gov.br/login` (medido com Chrome anônimo). **Não toca tribunal nem junta** — não
  disputa a sessão de produção do eproc
- Grava `/estado/govbr-sonda/medicoes.jsonl` (volume do `rpa-1`): estado + cookies do gov.br com
  **nome, domínio e validade, nunca o valor**. A validade andando entre leituras = o uso renova
- Morte só com **2 leituras MORTO seguidas**; aí encerra e imprime o resumo (`viveuMinutos` da 1ª
  à última leitura viva, precisão = intervalo). Restart da sonda arquiva a medição anterior
- ⚠️ A sonda É uso: com 10 min mede o **teto sob uso contínuo**. O tempo **ocioso** pede 2ª rodada
  com intervalo maior. `fechar` sem `--so-vnc` mata o Chrome e acaba a medição; restart do `rpa-1`
  também (a leitura sai `SEM_CHROME`)
- Validado em container descartável da imagem do RPA (Chrome anônimo → 2× MORTO → encerra; zero
  valor de cookie no arquivo). 4 testes em `docker/rpa/testes/govbr-sonda.test.js`
- 🔴 Achado junto: os `pkill`/`pgrep` do `fechar` casavam com o próprio `sh -c` (o 1º `pkill` matava
  o shell e Chrome/Xvfb ficavam de pé). Corrigido com colchete no 1º caractere do padrão

#### 1.1.4 Keep-alive das juntas pelo navegador (2026-09-24)

O 24/7 vem da sessão da APLICAÇÃO, não do gov.br (§1.1.3). Eproc já faz isso por HTTP; juntas fazem
pelo Chrome do login humano, que resolve o Keycloak da JUCEMG sozinho:

```bash
docker/rpa/ferramentas/login-humano-vnc.sh manter        --rotulo govbr --alvos jucees,jucemg --intervalo 5
docker/rpa/ferramentas/login-humano-vnc.sh manter-status --rotulo govbr   # status.json por junta
docker/rpa/ferramentas/login-humano-vnc.sh manter-parar  --rotulo govbr
```

- A cada N min visita `ALVOS[x].manter` (ES: `certidao-online/`; MG: `Portal/` **e**
  `certidaoweb/`, as duas sessões). Aplicação pediu login mas o SSO da junta vale → reentra sozinho
  (broker do Keycloak ou entrada do alvo) e registra `reentrou`. Parou no gov.br por 15 s → `CAIU`
  (só humano resolve). `BLOQUEADO`/`ERRO_REDE`/`TRAVADA`/`SEM_CHROME` não são sessão caída
- Catálogo e classificador são os do `govbr-encadear.mjs` (copiados juntos para
  `/estado/govbr-manter/`), para as duas ferramentas não divergirem sobre "autenticado"
- `alvosManteveis` recusa eproc: ele tem `tjsp-eproc:sessao-manter`, e dois keep-alives no mesmo
  tenant disputariam o jar
- Provado no Chrome real do `rpa-1` com sessões mortas: ES e MG → `CAIU` em `sso.acesso.gov.br/login`,
  sem tocar a tela. **Falta a rodada com login vivo** — ela mede quanto a sessão de cada junta dura
  mantida viva (o teto do Keycloak da JUCEMG não é conhecido)
- **Alerta ligado em 2026-09-24:** a cada ciclo o keep-alive relata em `POST /api/rpa/juntas/sessao`
  (rede do compose, `http://app`, Bearer `RPA_TOKEN`). `App\Services\Rpa\JuntasSessaoVigia` avisa os
  admins por e-mail + Telegram (`JuntaSessaoCaiuAdmin`) na transição para `CAIU`/`SEM_CHROME`, uma vez
  por episódio (volta a `VIVO` encerra). `rpa:juntas-vigiar` (a cada 10 min) avisa o **silêncio**: 20 min
  sem relato = keep-alive morto (restart do `rpa-1` mata o Chrome e ninguém sobra para relatar).
  Testes: `tests/Feature/Rpa/JuntasSessaoVigiaTest.php`
- ⚠️ Limite que sobra: morre com o Chrome (restart do `rpa-1`) — agora pelo menos AVISA
- ⚠️ **Quedas observadas, CAUSA NÃO PROVADA (login 2026-09-24 15:48 SP):** JUCEMG caiu às 01:50
  (~10 h — coincide com o "SSO Session Max" padrão do Keycloak) e JUCEES às 05:50 (~14 h, número sem
  explicação). Nas horas anteriores as duas estavam `VIVO` a cada visita, sem buraco — então não foi
  falta de ping. Mas a noite teve o defeito do `puppeteer.connect` e a cadência estava em 10 min (outra
  sessão religou com `--intervalo 10`). Hipóteses em aberto: teto de sessão × evento do lado deles
  (manutenção/reinício noturno) × algo nosso. **2ª medição** a partir de 2026-09-25 ~12:00 SP (login
  pelo e-CNPJ, cadência 5 min, `cdp-cru.mjs`): queda ~10 h depois = teto; no mesmo relógio = evento
  deles; muito depois = era nosso. Os alertas saíram
- 🟢 **O cookie declara o teto (lido 2026-09-25):** na JUCEMG, `KEYCLOAK_SESSION` vence **10 h** depois
  do login (`01:18Z` para login ~15:18Z) — é o SSO Session Max do realm, **fixo, não rolante**; bate com
  a queda de 10h02 da 1ª noite. Keep-alive não passa dele: ao vencer, o Keycloak manda ao gov.br.
  JUCEES só tem cookie de sessão (`sigfacil`, `auth_service`) — prazo no servidor, só medindo.
  gov.br: `Govbrid`/`GovbrUid` valem até **2027-10** — é o **dispositivo confiável** (~13 meses), e é a
  hipótese do "1 login por 1 ano" da InfoSimples: relogar SEM humano no mesmo navegador, se o gov.br
  dispensar o captcha para dispositivo confiável + certificado.
- 🔴 **Testado 2026-09-25 18:38 SP: NÃO dispensa.** Com o gov.br expirado, no Chrome confiável
  (`Govbrid` válido), clicar em "Seu certificado digital" abre o **desafio de imagens do hCaptcha** —
  com `element.click()` E com mouse real via `Input.dispatchMouseEvent`. Relogin do gov.br segue
  exigindo humano (1 clique + captcha, pelo e-CNPJ). O "1 ano" da InfoSimples não se explica por isto;
  pergunta aberta — ver a hipótese das sessões de APLICAÇÃO rolantes (como o eproc, vivo desde 22/09)
- ✅ **Relogin AUTOMÁTICO no ar (2026-10-05) — `ferramentas/govbr-relogar.mjs`.** O desafio de
  imagens se RESOLVE dentro da nossa aba: 2Captcha `GridTask` só diz quais ladrilhos clicar; clique é
  `Input.dispatchMouseEvent` no alvo da página (a grade é OOPIF, lida pelo próprio websocket em
  `/json/list`). O Login Único **aceitou** em 2 e em 4 rodadas, nos dois Chromes do rpa-1 (em agosto,
  no chromium arm64, recusava `ERL0033800` — o que mudou é o navegador honesto). ~R$ 0,02 por grade.
  O `manter` chama sozinho com `--relogar jucees` quando a JUCEES cai (freios: 1 tentativa/30 min,
  12/dia — `deveRelogar`); com o gov.br de volta, as outras juntas caídas reentram pelo SSO na mesma
  rodada (a JUCEMG voltou com `reentrou`). Medido também: **teto FIXO da Sigfácil = 16h41 desde o
  login** (JUCEES 2×, JUCESE no mesmo minuto) e JUCEMG 10 h → 20 h; ping não estende nenhum dos dois.
  Lançar: `login-humano-vnc.sh manter --rotulo tjsp-eproc-processos --alvos jucees,jucese,jucemg,ccc,mte --intervalo 5 --relogar jucees`
  (lê `TWOCAPTCHA_KEY` do `.env`). Evidência das grades em `/estado/govbr-manter/relogin/`.
- 🔴 A manutenção saía na PRIMEIRA rodada sem conexão ao CDP; duas vezes (2026-09-25 03:35 e 11:33 SP)
  era falha passageira com o Chrome vivo. Agora encerra só com 3 rodadas seguidas (`deveEncerrar`)

#### 1.1.5 Login pelo e-CNPJ (2026-09-25) — tira o dono da rotina

✅ **O gov.br aceita o certificado A1 da empresa** (`F D D SERVICOS LTDA`, já no NSS `/home/rpa/.pki/nssdb`
que o Chrome do VNC usa; a política `AutoSelectCertificateForUrls` escolhe sozinha). Na tela do
gov.br: "Outras opções de identificação" → "Seu certificado digital" → captcha. **Sem senha, sem 2FA
do celular do dono** — qualquer pessoa da equipe loga. Medido: **JUCEES e JUCEMG autenticaram**
(a JUCEMG exibe o nome do responsável, que o e-CNPJ carrega).
⚠️ O **"Contas gov.br"** recusa: *"não permite a autenticação utilizando credenciais de pessoa
jurídica"* — a sonda (`govbr-sonda.mjs`, que lê `contas.acesso.gov.br`) não serve com esse login.

🔴 **`puppeteer.connect` (puppeteer-core 23) TRAVA no Chrome 153** do `rpa-1`: o handshake completa e
ele espera para sempre a inicialização de alvos novos (`tab`, `iframe` OOPIF, `browser_ui` do
omnibox). Era a causa dos `SEM_CHROME` com o Chrome vivo (e da sonda parada 7 h). As ferramentas do
login humano usam agora `docker/rpa/ferramentas/cdp-cru.mjs` (HTTP + websocket do DevTools, teto por
comando). ⚠️ A rota `/tjsp-eproc/sessao/importar` do RPA ainda captura cookie por `puppeteer.connect`
— sujeita à mesma trava; a manutenção HTTP do eproc não é afetada.

⚠️ **Memória:** o `rpa-1` tem teto de **2 GB**; cada aba do Chrome do login custa ~140–185 MB. Abas
esquecidas (3 do CCC, com ~20 h) foram fechadas pelo `/json/close`. Ferramenta nova fecha o que abre.

### 🔴 Contexto de browser ISOLADO, sempre

O contexto padrão guarda cookies entre execuções, e aí **as verificações passam pelo motivo errado**:
em 2026-08-19 um cookie deliberadamente falso foi importado e o comando respondeu "sessão importada
e CONFERIDA" — quem autenticou foi a sessão boa que já estava no navegador. Um jar inválido viraria
"válido", e a verdade apareceria no meio de um pedido pago.

### 🔴 O gate do app pode ter orçamento menor que o seu

`ProtectedLayout` chamava `GET /v2/sga/user/verify_token` com `AbortSignal.timeout(10000)`, **uma
vez, sem retry**. Origem que pendura de forma intermitente + 10 s sem retry = tela morre em "Sessão
não autenticada" **com token perfeitamente válido** (as leituras respondiam 200 na mesma corrida).

Solução: buscar a MESMA resposta, do MESMO endpoint, com a MESMA credencial, usando o seu orçamento
(12 s × 3), e servi-la ao gate por interceptação.

🔴 **Só o sucesso é replicado.** Se a chamada falhar de verdade, nada é interceptado e a tela recusa
como deve. Nunca fabricar autenticação — no máximo, entregar com mais paciência a resposta que a
origem já deu.

---

## Fase 2 — O navegador é hostil

### 2.1 Nunca `networkidle` em SPA

SPA de portal deixa XHR **pendurada** (`verify_token`, `get_user_permissions` nunca respondem em
headless). Esperar silêncio de rede é esperar para sempre. **Esperar o ESTADO DA TELA.**

### 2.2 🔴 O pool de conexões é do BROWSER, não do contexto

**O bug que imitou "origem fora do ar" e me fez acusar a API errada.**

Fechar aba e contexto **não derruba** as conexões penduradas: elas ocupam o pool **por host** do
chromium. Depois de algumas corridas o limite esgota e **toda** chamada seguinte — inclusive leitura
barata de outra rota — fica na fila atrás de socket morto e estoura por timeout.

O sintoma engana de propósito: parece a origem caindo, e **some ao reiniciar o container**.

**Regra:** rota que navega em SPA de portal recicla o browser ao terminar.

### 2.3 Esperar PROGRESSO, não relógio

Tela que pagina centenas de itens monta progressivamente ("Carregando... 46%"). Teto fixo corta a
corrida no meio; aumentar o número só troca um chute por outro maior.

**Padrão:** enquanto a porcentagem sobe, espera; parou de subir por N segundos, desiste. Tela lenta
termina; tela travada é detectada em segundos.

### 2.4 O documento pode estar num iframe `srcdoc`

`.ready-container` era **antessala**: "Relatório pronto. Clique no botão abaixo para imprimir."
Imprimir ali rende 12 KB com essa frase. O documento real é montado como STRING em JS, injetado num
iframe via `srcdoc`, e só então o app chama `contentWindow.print()`.

**Padrão:** clicar, capturar o `srcdoc` (que **é** o HTML oficial), injetar `<base href>` para as
URLs relativas resolverem, e imprimir ELE.

### 2.5 Rota de SPA tem prefixo

`/protected` era a rota RAIZ do router (`/` redireciona para ela). Sem o prefixo o SPA monta e não
casa rota nenhuma: **tela branca, sem erro**. Ler o `path:` do router no bundle.

### 2.6 Semear credencial ANTES do boot

App standalone lê `localStorage.accessToken` no interceptor. Gravar depois do boot chega tarde — o
interceptor já saiu sem token. Usar `evaluateOnNewDocument`.

### 2.7 🔴 Captcha: não se compra resposta pronta — vence-se na própria aba

**Em 03/11/2026 CapSolver e 2Captcha tiraram o hCaptcha do catálogo** (fora da tabela de preços,
fora do índice da API, páginas dedicadas em 404). Nossa conta ainda ACEITA `HCaptchaTask` num
endpoint legado, mas sem fila atrás: o retorno virou *"Workers could not solve the Captcha"*
crônico. **Não é falta de saldo** — os dois tinham crédito quando isso foi medido.

E mesmo quando havia fila, comprar token já era o caminho pior: o token carrega a **sessão, o IP e
o navegador de quem resolveu**, e a origem recusa (`ERL0033800` no gov.br, medido em 2026-08-29).

#### A regra

> **O serviço externo só OLHA a imagem e diz onde clicar. Quem move o mouse, quem conversa com o
> `hcaptcha.com` e quem recebe o token é a NOSSA aba.**

Consequência prática, e ela elimina um atalho tentador: **não dá para resolver no navegador e
postar pelo PHP.** O token está amarrado à sessão do navegador que o produziu — se o envio sai de
outro lugar, a origem recusa um token perfeitamente válido. Ou o fluxo inteiro vai para a aba, ou
não vai.

#### As três formas, e o que usar em cada uma

| Forma na tela | Resposta | Tarefa no 2Captcha | Driver |
|---|---|---|---|
| 9 ladrilhos (`.task-image`) | índices 1-based | `GridTask` | `hcaptcha-canvas.js` ou `jucer/desafio.js` |
| imagem única (`canvas`) | pontos `{x,y}` | `CoordinatesTask` | `hcaptcha-canvas.js` |
| captcha de imagem com letras | texto | `ImageToTextTask` | `TwoCaptcha::resolverImagem` |

🔴 **A forma é da RODADA, não da origem.** Um mesmo sitekey do TJPA serviu **quatro enunciados
diferentes em oito giros**. Robô que fixa a forma na implantação quebra sozinho um dia, sem
ninguém ter mudado nada dos dois lados. Use `lerRodada()`, que detecta, e escolha a tarefa a cada
volta.

#### 💰 Girar é de graça; classificar é pago

O widget tem `.refresh.button` e a origem **sorteia** o enunciado. Censo de 8 giros no TJPA:

| Enunciado | Freq. | Tratável? |
|---|---|---|
| "elementos que são idênticos" | 3/8 | ✅ |
| "todos os laços fechados" | 3/8 | ⚠️ |
| "o ícone que é diferente" | 1/8 | ✅ (1 clique) |
| **"o número que pertence a este grupo"** | 1/8 | ❌ **adversária** |

A adversária é foto coberta por barras verticais com dígitos escondidos; o trabalhador genérico
não acerta. Uma corrida caiu nela e **pagou 4 classificações sem vencer**. **Ler o enunciado e
recarregar antes de pagar é a economia mais barata de todo este playbook.**

#### As armadilhas já pagas

1. 🔴 **Piso de bytes não prova que a imagem pintou.** O canvas passa por 112 kB **incompleto** e
   cai para 6-7 kB em repintura periódica. O sinal é **o mesmo hash visto duas vezes** — e não em
   quadros vizinhos, porque a repintura separa dois bons com um ruim no meio.
2. 🔴 **Existe desafio ANIMADO**, em que hash nenhum se repete: 13 quadros, 13 hashes, 57 a 93 kB.
   Ali a regra do hash nunca converge; o sinal passa a ser **o tamanho parar de variar**.
3. 🔴 **A assinatura da rodada é a IMAGEM, não o enunciado**, que se repete (o mesmo texto veio 4
   vezes seguidas) e faz esperar o teto inteiro à toa.
4. 🔴 **`maxClicks` acompanha enunciado no singular.** Sem o limite o trabalhador devolveu 2 e 3
   pontos onde cabia 1, e derrubou a rodada.
5. 🔴 **Depois de uma recusa o widget APAGA o canvas** e o deixa parado em ~2 kB. Isso não é "não
   pintou", é "o desafio fechou": olhar o token e pedir rodada nova de graça.
6. 🔴 **Clique é `page.mouse` com jitter**, em coordenada de página. Evento sintético não carrega
   `isTrusted`, que é o que o hCaptcha pontua. Nove cliques no pixel central dos nove ladrilhos
   também é padrão — e padrão é o que a pontuação comportamental procura.
7. 🔴 **Token antes do iframe, sempre.** Entre ler a rodada e voltar com a resposta passam ~15 s, e
   nesse intervalo o hCaptcha pode ter liberado sozinho; perguntar pelo iframe primeiro transforma
   o desfecho feliz em erro e descarta a sessão com as rodadas já pagas.
8. 🔴 **A recusa está SEMPRE no DOM** — o que muda é a **opacidade** de `.display-error`. Procurar
   o texto casa em toda rodada, inclusive nas boas.

#### Custo e desempenho medidos (TJPA, 03/11/2026)

| | |
|---|---|
| Classificação | **USD 0,0045 (R$ 0,024)** — saldo do 2Captcha antes e depois |
| Portão completo | 2 rodadas = **USD 0,009 (R$ 0,049)**, **85 s** ponta a ponta |
| Classificação que falha | **não é cobrada** |

#### Onde está o código

| Peça | Arquivo |
|---|---|
| Driver (detecta a forma, gira de graça, recorta, clica, lê o desfecho) | `docker/rpa/src/hcaptcha-canvas.js` |
| Exemplo completo de uso | `docker/rpa/src/tjpa/certidao.js` + `App\Services\Tjpa\TjpaCertidaoService` |
| A outra receita, do gov.br | `docker/rpa/src/jucer/desafio.js` + `JucerLoginService` |
| Classificadores | `TwoCaptcha::classificarGrade` · `::resolverCoordenadas` · `::resolverImagem` |

⚠️ **`TwoCaptcha::resolverHCaptcha` continua no código e NÃO deve ser usado em alvo novo**: é a
compra de token, e só o `TjrjCertidoesProvider` ainda depende dela — ver o backlog.

---

---

## Fase 3 — Contratos que não mentem

### 3.1 🔴 Não colidir nome com o envelope

O servidor devolve `{estado: SUCESSO|FALHA}`. A função devolvia `{estado: 'ready-container'}` e o
spread vinha depois — **toda impressão bem-sucedida chegava marcada como FALHA**, com o payload
certo embaixo. Campo da tela virou `estado_tela`.

**Regra:** o envelope é do transporte. Nada dentro do payload usa nome dele.

### 3.2 Falha parcial devolve o que já tem

Impressão que falha **não levanta**: devolve `caminho: null` com as leituras que já foram feitas.
Perder o documento é ruim; perder o documento **e** os números é pior, e era evitável.

### 3.3 `motivo` separa a origem do defeito

- `origem-nao-emite` → desfecho **legítimo** da origem (busca sem achado não gera relatório). Não é
  erro, não retenta, não alarma.
- `tela-nao-montou` → defeito **nosso**, sai como `log.erro`.

Conflatar os dois faz o caso normal parecer bug e manda retentar o que nunca vai existir.

### 3.4 Diagnóstico viaja JUNTO da falha

Sem URL final e texto da tela, "não ficou pronta" é indistinguível de rota errada, sessão recusada e
layout novo — três consertos diferentes. Anexar `visto: {url, titulo, texto}` e as últimas
requisições.

---

## Fase 4 — Dinheiro

Tudo aqui é lei, não estilo. As três primeiras vieram de dinheiro perdido de verdade.

| Regra | Por quê |
|---|---|
| **`tries = 1`** em job que protocola | Retry cego é bug de dinheiro: protocola de novo e paga de novo |
| **Prova de débito é a QUEDA DE SALDO** | O status da origem já mentiu duas vezes — 422 com o dinheiro debitado |
| **`divergente` nunca volta para a fila** | Sai da varredura de propósito; repagar é o erro que ela evita |
| **Orçar ANTES**: preço conhecido, teto, saldo | Preço varia 16× entre UFs; sem orçar não há margem |
| **Valor 0 = DESCONHECIDO, nunca grátis** | MA veio R$ 0,00; vender a R$ 0,00 seria prejuízo silencioso |
| **Criar ≠ pagar** | Cria pendente (recuperável); só o passo seguinte debita. Crash no meio nunca deixa pago-órfão |
| **Falhar FECHADO** | Sem preço confiável, a fonte não se oferece — em vez de virar surpresa no checkout |
| **Nunca gastar sem autorização explícita**, uma vez por vez | — |

🔴 **Job que NÃO custa dinheiro pode ter retry.** Imprimir comprovante de pedido já pago é leitura:
`tries = 2` ali é seguro. A regra é sobre o **ato que cobra**, não sobre o job.

---

## Fase 5 — Latência: medir antes de otimizar

**Medir a repartição real primeiro.** No lote 351: 72 s do clique ao comprovante, e a intuição
apontava para o lugar errado.

| etapa | tempo | conclusão |
|---|---|---|
| saldo + criar | ~6 s | ruído |
| **espera da resposta** | **~53 s** | **é a ORIGEM pensando — intocável** |
| impressão | ~10 s | nosso, e removível |

🔴 **85% do tempo era a origem.** Otimização de polling mexe na margem, não no bulk. Estimei "~15 s
de ganho" com a sonda barata; o real foi ~7 s, porque boa parte da economia acontecia **enquanto a
origem ainda processava** — economiza esforço nosso, não relógio do cliente.

### 5.1 Sonda barata: status vem no ENVELOPE

O laço de espera chamava o endpoint de resultado completo, que **paginava 328 itens** para ler um
campo de status. **2.564 ms e 4 chamadas por sondagem**, e o custo crescia com o tamanho do
resultado.

`status` vem no envelope, não dentro de `itens[]` → pedir `total_itens_pagina: 1`:
**800 ms, 1 chamada, ~1 KB**. O payload cheio é buscado UMA vez, quando o status vira.

### 5.2 Intervalo em escada

3 s → 3 s → 5 s → 5 s → 8 s → 8 s → 15 s: granularidade fina no começo, que é quando a resposta
costuma chegar, afrouxando depois para não martelar a origem. Intervalo fixo de 15 s significava até
15 s entre a origem responder e nós percebermos, com o cliente parado na tela.

### 5.3 Separar por urgência, não por origem

Leituras baratas que alimentam a TELA ficam no caminho crítico (~2,5 s). Peça de arquivo sai para
job próprio. O cliente vê o resultado completo e o documento chega segundos depois no mesmo card.

⚠️ Helper com nome que promete leveza precisa entregá-la: `statusDoPedido` chamava o resultado
inteiro por baixo. Não tinha chamador, então nunca custou nada — mas era armadilha armada.

---

## Fase 6 — Integrar no motor do Laravel

### 6.1 🔴 Fonte nova só está pronta quando roda PELO MOTOR

**O defeito mais caro do projeto (lote 339: cobrou R$ 27,04 e não rodou).**

`FonteRegistry` indexa por atributo, e o índice sai de `fornece()`. A fonte devolvia `[]`: existia em
`get()` — o catálogo **listava, precificava e cobrava** — e era **invisível** para `fontesDe()`, que
o job itera. O job iterou zero fontes; nem passou pelo caminho de "inaplicável".

Os testes chamavam o provider direto e passavam. **O buraco estava entre o catálogo e o job, onde
nenhum teste olhava.**

**Regra:** exercitar `ProcessarConsultaJob::dispatchSync`, não só o provider.

### 6.2 Decorator que não repassa capacidade a faz sumir

`ProviderObservado` embrulha todos os providers e não repassava `reconferir()` — o
`instanceof ProviderReconferivel` falhava em silêncio.

### 6.3 Pré-condição faltando é `fatal`, não `erro_participante`

`erro_participante` é a única classe que **não estorna**. Defeito nosso cobrado do cliente.

### 6.4 A fila precisa de consumidor

`queue:work` sem `--queue` escuta só `default`. Job despachado em `->onQueue('rpa')` com ninguém
escutando fica parado para sempre. Conferir o `Cmd` do container, não a intenção.

### 6.5 Arquivo grande vai por VOLUME, não por base64

Container e Laravel compartilham `app_storage`. O container grava e devolve o **caminho**; o
adotador lê do disco. Base64 num JSON é megabytes atravessando a rede interna por nada.

🔴 **Disco `local` do Laravel 11 tem raiz `storage/app/private`**, e o volume cai em `storage/app`.
`Storage::disk('local')->exists()` devolvia "não existe" com o arquivo lá, do tamanho certo.

### 6.6 Job assíncrono relê antes de gravar

Outras fontes do mesmo lote escrevem no `resultado_dados` no intervalo. Gravar a cópia que você
trouxe apaga o trabalho delas. E identificar a linha por `(lote, alvo)` quando o job é despachado
antes da persistência fechar — o id ainda não existe.

---

## Fase 7 — Vitrine: prometer o que dá para comprar

🔴 **O número de manchete tem de usar o mesmo critério do gate de venda.**

O chip contava UFs por `cartorios > 0` e dizia **27 UFs · 3.567 cartórios**. Mas MA tem 212
cartórios com emolumento R$ 0,00, então `precoPara()` devolve null e a fonte não se oferece. **212
cartórios anunciados e impesquisáveis.**

O painel até declarava "1 UF ainda não tem preço confiável" — em letra miúda, no rodapé. Quem lê o
chip não abre o painel.

**Regra:** contagem de vitrine deriva da mesma função que decide a venda. E o que não é vendável
**some da contagem, não da tela**: continua listado, com a ressalva.

---

## Fase 8 — Infra que morde

| Armadilha | Sintoma | Regra |
|---|---|---|
| `.env` é bind-mount de arquivo ÚNICO | `sed -i` troca o inode e o container lê a versão antiga **em silêncio** | Editar com `cat arquivo > .env`; conferir com `stat -c %i` dos dois lados |
| Config cacheada | `config()` devolve `null` para chave que existe no arquivo | `php artisan config:cache` depois de mexer em `config/` |
| Worker segura o código em memória | Mudou o job, o comportamento não muda | `docker compose restart worker` |
| 🔴 `up -d --scale worker=N` **não recria** | Container "Running", código velho | `restart` explícito; conferir com `grep` dentro do container |
| Árvore git compartilhada entre sessões | Falha em massa de teste; commit alheio leva seu código | `add`+`commit` por caminho na MESMA chamada; `ListAgents` antes; conferir por conteúdo (`git show HEAD:arquivo \| grep`), não por `git log` |
| Banco de teste compartilhado | Dezenas de falhas de uma vez | Rodar o teste suspeito **isolado** antes de investigar |

---

## Fase 9 — Nascer vendável

**Regra:** todo RPA novo é um produto de API que ainda não foi ligado. O que se decide aqui custa
zero agora e é irreversível depois que houver cliente integrado.

Spec completa em [`contrato-fonte-comercial.md`](contrato-fonte-comercial.md). O resumo do que a
Fase 9 obriga:

### 9.1 🔴 A saída é DTO tipado, não `array`

`Fonte::normalizar()` devolve `array` cru. **Nenhuma ferramenta de doc gera schema de `array`** —
Scramble, OpenAPI, playground, tudo morre nessa linha. Enquanto a saída for array, "documentar a
API" é trabalho manual que diverge do código na semana seguinte.

A camada RPA já faz certo (`PesquisaPreviaResultado`: `readonly`, campo a campo contra o contrato
oficial, `null` nunca `0`). O que se perde é na fronteira para a `Fonte`.

**Inverter:** DTO tipado é a verdade; o bloco de `resultado_dados` é projeção derivada dele.

### 9.2 Versão desde o primeiro pedido

O ONR chama o método oficial de `ConsultaPesquisaPrevia_v4` — versionam porque vendem. Fonte nova
nasce `…ResultadoV1`. Sem isso, o dia da primeira integração é o dia em que nenhum campo pode mais
mudar.

### 9.3 Manifesto: uma declaração, e a doc sai dela

Nome público, órgão, jurisdição medida, DTO de entrada, DTO de saída, códigos possíveis nesta fonte,
marcadores de borda, latência p50/p95 medida, exemplo real.

🔴 **Exemplo da doc e fixture do teste são o MESMO arquivo.** Dois arquivos divergem, e aí a doc
mente sem quebrar teste nenhum.

### 9.4 Borda declarada, não descoberta

As 19 marker interfaces de `app/Services/Consultas/Contracts/` são o diferencial real — cada uma
nasceu de um incidente com valor em reais, e a doc da InfoSimples **não publica nada disso**. O
cliente deles descobre no susto que uma fonte entrega por e-mail em horas úteis.

Fonte nova declara as suas. Marcador não declarado é promessa quebrada: `FonteNaoIdempotente`
existe porque um `605` com `billable: false` parecia reteste seguro e protocolaria um segundo ato
pagando o emolumento duas vezes — numa API pública o mesmo defeito vem do retry do **cliente**, que
você não controla.

### 9.5 Capacidade medida, antes de vender

**Mutex por conta** (invariante 3) serializa as corridas. A ~72 s por pedido isso é **≈50
pedidos/hora, teto duro por origem**. Dez clientes de API chamando junto entram numa fila só.

Decidir antes de vender: pool de contas na origem, ou prazo declarado no contrato. Descobrir o teto
com cliente pagando é o pior momento.

---

## Checklist de um alvo novo

**Antes de escrever código**

- [ ] Canal oficial existe? Custo e prazo anotados
- [ ] Termos do SERVIÇO lidos (não do portal)
- [ ] Bundle JS varrido em fecho transitivo; camada de serviço encontrada
- [ ] Confirmado que a tela é do host sondado, e não de um microfrontend
- [ ] `responseType: blob` grepado — existe documento por API?
- [ ] Contrato medido em `.md` irmão, com data de cada medição

**Fundação (reusar, não reescrever)**

- [ ] Container, session broker, mutex por conta, canário, arquivador
- [ ] Alvo novo entrega **parser + seletores + DTO**. Nada de infraestrutura

**Dinheiro**

- [ ] Orçamento antes do ato: preço, teto, saldo
- [ ] `tries = 1` no que protocola; `divergente` fora da varredura
- [ ] Prova de débito = queda de saldo
- [ ] Trava de ambiente (`PERMITIR_PROTOCOLO`) e ela **fecha** por padrão

**Integração**

- [ ] `fornece()` devolve atributo (senão a fonte é invisível e cobra sem rodar)
- [ ] Exercitado **pelo motor**, não só pelo provider
- [ ] Fila tem consumidor (conferir o `Cmd` do worker)
- [ ] Comprovante nos DOIS desfechos

**Antes de vender**

- [ ] Contagem da vitrine deriva do gate de venda
- [ ] O que não é vendável some da contagem, não da tela
- [ ] Teste real na UF/variante mais barata, não na conhecida

**Vendável por API** (Fase 9 — [`contrato-fonte-comercial.md`](contrato-fonte-comercial.md))

- [ ] DTO de saída tipado, `readonly`, **versionado** (`…ResultadoV1`)
- [ ] `null` para campo não lido — nunca `0`
- [ ] `manifesto()` completo; `jurisdicao` **medida**, não copiada da origem
- [ ] Códigos mapeados no catálogo 6xx, com estorno declarado por classe
- [ ] Marcadores de borda declarados, não implícitos
- [ ] Latência p50/p95 e capacidade/hora medidas no primeiro lote real
- [ ] Exemplo real gravado — o MESMO arquivo é fixture e doc

---

## As seis invariantes (valem para todo alvo)

1. **Fila sempre** entre o Laravel e o RPA. Web nunca fala com portal.
2. **Sessão é recurso único.** Login é caro e frágil.
3. **Mutex por conta.** Duas corridas na mesma conta se atropelam.
4. **Comprovante sempre**, nos dois desfechos.
5. **Canário** roda anônimo e mede a tela pública, sem gastar.
6. **Captcha se vence na PRÓPRIA aba, nunca comprando token** (§2.7). O serviço externo só olha a
   imagem e aponta; o token nasce aqui. E antes de pagar, **girar o desafio é de graça**.
