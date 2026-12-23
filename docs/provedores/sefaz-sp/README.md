---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, origem, sefaz-sp, cnd-estadual, govbr]
---

# SEFAZ-SP: caminho próprio (SIDEB) ABERTO em 08/12/2026 para CNPJ e CPF

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## 15/12/2026: positiva com efeito de negativa e trava por documento

Às 14h47 BRT, o SIDEB retornou `PositivaComEfeitoNegativo` após a emissão. O robô
anterior deixou um marcador global que bloqueou também os demais documentos.
Na conferência da aba preservada, o texto confirmou a emissão e o link
**Baixar eCND** estava no painel de detalhes. O tipo do link era
`PositivaComEfeitoNegativo`, com o mesmo alvo, horário e identificador da emissão.
A conferência foi só de leitura. A validação da transferência do PDF fica para
depois do deploy. [Ledger](smokes.md#15122026-14h47-positiva-com-efeito-de-negativa).

O atendente reconhece a positiva com efeito de negativa pela URL e pelo texto.
Quando há link conferido, abre os detalhes e baixa o PDF original com um clique.
Se a página confirmar a emissão e não oferecer link, entrega o desfecho sem PDF.
O Laravel publica **Positiva com efeito de negativa** como prova de regularidade.
O prazo vem do PDF quando informado. A norma prevê 90 dias em geral e 180 para
o Cadastro Fiscal Positivo. Sem PDF, o resultado traz a data de emissão e o
vencimento fica em branco. [Resolução Conjunta SFP-PGE 1/2026](https://www.doe.sp.gov.br/executivo/secretaria-da-fazenda-e-planejamento/resolucao-conjunta-sfp-pge-n-1-de-11-de-setembro-de-2026-20260911112812202121791).
**Positiva** simples é resposta cobrável, sem emissão de certidão e sem PDF.

A trava fica em `/estado/sefaz-sp/atos/a-conferir/cnpj-<base>.json` para CNPJ
ou `/estado/sefaz-sp/atos/a-conferir/cpf-<documento>.json` para CPF. O arquivo
privado contém `id` do ato e `documento` completo. O SIDEB emite pelo CNPJ base,
então matriz e filiais compartilham a mesma trava. O marcador é gravado antes do
clique de emissão e removido depois de persistir um resultado conferido. Uma
emissão ambígua mantém o arquivo e a aba para conferência. Os demais alvos
continuam na fila. A exclusão operacional do Chrome continua serial.

Na primeira consulta após a troca de versão, um marcador global válido
`ato-a-conferir.json` é migrado para o alvo sob a trava operacional do SP.
Se o destino contiver outro ato, os dois registros ficam preservados para
conferência. Um legado sem documento identificável permanece no disco para
inspeção manual. Para liberar um alvo, conferir o ato pelo `id` na origem e
arquivar o marcador correspondente junto dos artefatos, preservando a trilha.

- [x] Cobrir em testes as duas positivas, o PDF e o isolamento do bloqueio.
- [ ] Conferir a entrega real da certidão positiva com efeito de negativa após o deploy.

## Sessão compartilhada com a CRF PE

O atendente da CRF PE é preparado na porta 3033 do mesmo processo que serve
o SIDEB. O Chrome mantém o perfil do SP e a trava operacional é comum às
duas rotas. A prioridade da fila é do SP. A CRF só considera relogin
pelo grupo `sefaz-pe` quando a sonda do SP observa a tela de login.
[Contrato e operação da CRF](../sefaz-pe/README.md).

## 23/11/2026: caminho próprio desligado, revenda segue vendendo

**O produto não mudou.** `cnd_estadual` com `uf=SP` sai pela revenda com a nossa credencial gov.br
(`consultas.cnd_estadual.ufs_govbr`), dias úteis 06h–21h. Gate próprio `cnd_estadual_direta_sp`
segue comentado em `config/advocacia.php`. Nada no app aponta para os itens abaixo.

**Por que desligou.** A frente estava parada desde 09/11 (decisão de ROI de 06/11, mais abaixo). O
nó `oficialdata-rpa-sp-autonomia-1` tinha sido criado por `docker run` **sem `--init`**: o PID 1 era
o `sefaz-fiscal-supervisor.mjs`, que não colhe órfãos. A cada 2 h um par de `cat` (o
`/usr/bin/google-chrome` cria dois por execução) virava zumbi; 242 zumbis + 141 threads = 383 de
384 do `pids_limit`, e em 19/11,21h23 o contêiner parou de criar processo (healthcheck,
`docker exec` do monitor e threads do próprio Chrome). Em todas as 954 leituras do monitor que
restavam no journal (16/11 a 19/11) o estado foi `AUTENTICACAO_NAO_COMPROVADA`: não havia login
vivo a perder. O gêmeo `rpa-se-autonomia` foi criado com `--init` e não tem zumbi.

**O que foi desligado (23/11, 08h21):**

| Item | Estado agora |
|---|---|
| `oficialdata-rpa-sp-autonomia-1` | parado, `restart=no` (não removido: guarda env e mounts de referência) |
| `oficialdata-sp-monitor-dedicado.timer` | `disabled` (fazia `docker exec` no nó a cada 240 s) |
| `oficialdata-sefaz-sp-manter.timer` | `disabled` (vigiava o Chrome isolado de SP no `rpa-1`, CDP 9346, PID fixo 2193895, que já não existia; estado gravado parado desde 03/11) |

**O que ficou preservado:** imagem `oficialdata-rpa-fiscal:20261105-1` (o SE usa), perfil do
Chrome (416 MB) e releases em `assets-privados/rpa-sp-autonomia-20261105/` (montado como `/estado`),
código em `docker/rpa/src/sefaz-sp/`, `CndEstadualDiretaSpFonte`, `SefazSpCertidaoProvider`, units
systemd (só desabilitadas) e `docker/rpa/infra/compose.sefaz-fiscal.yml`.

**Não mexido, de propósito:** `oficialdata-sefaz-monitor-passivo.timer` (servidor 3018 das
estaduais, no `rpa-1`). Ele segue `INTERVENCAO_OU_DIAGNOSTICO` desde 03/11,23h22 porque exige as
pontes humanas de SP **e de PE**, as duas em `AGUARDANDO_HUMANO`; nenhum app ou alerta lê esse
estado. Tratar junto com PE, não aqui.

### Para retomar

1. **Gatilho.** A decisão de 06/11 vale: reabrir acima de ~R$ 300/mês de provedor nesta chave, ou
   cliente com volume que a revenda não aguente.
2. **Não dar `docker start` no contêiner parado.** Sem `--init`, os zumbis voltam e ele trava de
   novo em ~10 dias. Recriar pelo `docker/rpa/infra/compose.sefaz-fiscal.yml` (serviço
   `sp-autonomia`, já com `init: true`): `/estado` = `assets-privados/rpa-sp-autonomia-20261105`,
   rede `postgres-internal`; `RPA_TOKEN` e `RPA_A1_SENHA` são os do contêiner parado (ler com
   `docker inspect`, nunca copiar para doc). Remover o parado só depois de conferir o novo.
3. **Rebuild antes de medir.** A imagem do nó está defasada da árvore (11 arquivos em
   `src/sefaz-sp` contra 20, anotado em 06/11).
4. **Onde parou (09/11):** o rumo é o Chrome real apresentar o A1 no handshake (NSS DB do perfil +
   `AutoSelectCertificateForUrls`); pelo ISP o F5 Shape desafiou antes do certificado. Ver a seção
   de 09/11 logo abaixo.
5. **Timers.** `systemctl enable --now oficialdata-sp-monitor-dedicado.timer` só com o nó novo de
   pé. O `sefaz-sp-manter` tem PID e início fixos no `ExecStart`: religar só com o Chrome isolado
   recriado e a unit reescrita.
6. **Gate.** Abrir `cnd_estadual_direta_sp` só depois da prova de emissão sem humano; gate de API
   aberto exige `route:cache`.

## 🔴 09/11,20h42 — a cadeia andou inteira pelo ISP, e o F5 Shape barrou ANTES do certificado

Corrida feita na janela, egresso conferido (`confere: true`, `200.234.132.153`, ML Telecom).
`post_certificado: 0`, R$ 0. Os nove saltos responderam; o último, `sso.acesso.gov.br/login?...
authorization_id=1a1c2b17547`, veio `200` com **7.306 B de desafio JS do F5 Shape** — `bobcmn`,
`failureConfig`, `TSPD`, `ie9rgb4`, e **sem `<form>`, sem `<input>`, sem o título do gov.br**. Daí o
`ENTRADA_CERTIFICADO_SP_AUSENTE`: não havia entrada de certificado no HTML porque não era a tela de
login. **A pergunta do score do hCaptcha segue SEM RESPOSTA.** Tabela por etapa no [ledger](smokes.md).

🔴 **Duas crenças deste diretório caem com esta corrida:**

1. **"O F5 Shape se resolve com ESPAÇAMENTO, não com proxy — 64 min bastaram em 06/11,17h32."**
   Falso como mecanismo. Hoje havia **3 dias** de silêncio e ele desafiou. O que mudou foi o
   EGRESSO: 06/11 saiu direto, hoje pelo ISP. Ou o F5 pontua pior a faixa do IPRoyal, ou o desafio é
   rotativo — uma corrida de cada não separa as duas hipóteses.
2. **"Login de máquina no gov.br está FECHADO por hCaptcha."** Exagerado. Em 09/11 o Felipe logou no
   gov.br **com certificado digital, do notebook dele, e nenhum captcha apareceu**. Então o hCaptcha
   ali é invisível/passivo: o navegador real emite o token em silêncio. O `400`/`FERL0010000` de
   06/11 não é "a origem nos barra", é **cliente sem token nenhum**. O que está fechado é o caminho
   do cliente HTTP puro, não o login por certificado.

**Consequência de direção: o alvo deixa de ser "resolver captcha" e passa a ser "ser navegador
real".** O A1 tem de ser apresentado pelo PRÓPRIO Chrome no handshake, e as peças para isso já estão
no `oficialdata-rpa-sp-autonomia-1`, conferidas em 09/11: `pk12util` e `certutil`
(`libnss3-tools 2:3.87.1`), `/etc/opt/chrome/policies/managed` (onde entra
`AutoSelectCertificateForUrls`, que elimina o diálogo de escolha), Google Chrome **153.0.8010.36**
amd64, `comChromeHonesto` em `/app/src/navegador-honesto.js` e o A1 em `/run/certificado/empresa.pfx`.
O Chrome honesto resolve o F5 Shape por construção — ele executa o JS.

O que falta é construir: importar o A1 numa NSS DB do perfil, escrever a política de auto-seleção
para `certificado.sso.acesso.gov.br`, e percorrer a cadeia com o Chrome honesto. Medir **direto
primeiro** (o IP do datacenter não foi desafiado em 06/11) e o ISP como segunda medição, nunca as
duas na mesma corrida.

## 06/11,22h — A1 por EGRESSO DECLARADO: túnel `CONNECT` pronto, e o ISP BR alcança a rota do certificado

Trabalho de código, zero contato de autenticação com a origem. O que mudou: a cadeia de SP deixou de
sair sempre pelo IP do datacenter. `ferramentas/sefaz-sp-autenticar-a1.mjs` era cliente Node em HTTP
puro com mTLS e **não tinha como falar por proxy** — era o que impedia medir o login por certificado
de outro IP.

**Peça nova:** [`src/sefaz-sp/tunel-proxy.mjs`](../../../docker/rpa/src/sefaz-sp/tunel-proxy.mjs).
Abre `CONNECT` autenticado e entrega o soquete CRU; o TLS (com o A1 dentro) é apertado por cima.
🔴 **É o único jeito de atravessar proxy levando o A1 ponta a ponta:** proxy que terminasse TLS veria
a chave privada, e `CONNECT` não termina nada — só repassa bytes.

**Vocabulário igual ao do Laravel** (`App\Support\Egresso`), na env `RPA_SP_PROXY`: `direto` ·
`isp` · `residencial` · `mobile`. O endereço vem das variáveis que já existem para aquele egresso,
sem segunda cópia do segredo no `.env`.

🔴 **Configuração errada LEVANTA ERRO; nunca cai para `direto` em silêncio.** Pedir `isp` sem
endereço dá `EGRESSO_SP_SEM_ENDERECO:isp`, nome desconhecido dá `EGRESSO_SP_DESCONHECIDO:<nome>`.
E antes de a cadeia começar, um **controle neutro pelo MESMO túnel** confere o IP de saída:
divergência devolve `ABORTADO_EGRESSO_NAO_CONFERE` **sem um pedido à origem e sem POST de
certificado**. Motivo: túnel que cai e deixa o cliente sair direto não dá erro — dá uma medição
atribuída ao IP errado, que é o defeito que custou os 9 dias calados da CRF FGTS.

**Medido hoje, de dentro do `oficialdata-rpa-sp-autonomia-1`:**

| Prova | Resultado |
|---|---|
| Controle neutro pelo túnel | `200`, `ip=200.234.132.153`, `org=AS10704 ML Telecom`, `pais=BR`, `confere=true` |
| Handshake TLS em `certificado.sso.acesso.gov.br` pelo túnel | fecha; ALPN lido |
| GET do SIDEB e do `sso.acesso.gov.br/login` pelo túnel | `200` / `200`, iguais ao direto |
| Senha do proxy errada | `TUNEL_SP_AUTENTICACAO_RECUSADA:407`, `confere=false` → abortaria |
| `RPA_SP_PROXY=isp` sem endereço | levanta, não sai direto |

⚠️ **Achado colateral que corrige a leitura do transporte:** `certificado.sso.acesso.gov.br`,
`idp.sp.gov.br`, `www4.fazenda.sp.gov.br` e `sso.acesso.gov.br` **não negociam ALPN nenhum**
(confirmado por `openssl s_client -alpn h2,http/1.1`: *"No ALPN negotiated"*, direto E pelo túnel).
Então `alpnDoHost` devolve `http/1.1` e o POST do certificado vai pelo agente HTTP/1.1 — é esse o
caminho que precisa do túnel, não o h2. O h2 segue tentado primeiro nos GETs e cai para h1 pela
sonda de sempre.

### Como rodar na segunda (09/11), dentro da janela 06h–21h

O contêiner **não é do compose** (`docker run` manual, imagem `oficialdata-rpa-fiscal:20261105-1`) e
**`/app` não é montado** — o código novo foi instalado no contêiner em 06/11,22h. `RPA_A1_PFX`,
`RPA_A1_SENHA` e `RPA_TOKEN` já estão no ambiente dele; só os quatro do proxy entram no `exec`, e é
de propósito: o egresso fica sendo decisão explícita de cada corrida.

```bash
docker exec \
  -e RPA_SP_PROXY=isp \
  -e RPA_PROXY_ISP_HOST="$RPA_PROXY_ISP_HOST" -e RPA_PROXY_ISP_PORTA="$RPA_PROXY_ISP_PORTA" \
  -e RPA_PROXY_ISP_USUARIO="$RPA_PROXY_ISP_USUARIO" -e RPA_PROXY_ISP_SENHA="$RPA_PROXY_ISP_SENHA" \
  oficialdata-rpa-sp-autonomia-1 \
  node /app/ferramentas/sefaz-sp-autenticar-a1.mjs /estado/sefaz-sp/a1-20261109 --executar-uma-vez
```

🔴 **Antes de disparar, dois pré-requisitos que não são negociáveis:**
1. **Espaçamento.** O F5 Shape do `/authorize` se resolve com silêncio, não com proxy: 64 min
   bastaram em 06/11,17h32. Conferir quando foi o último contato antes de rodar.
2. **Recriar o contêiner APAGA o código instalado** (ele vive na camada de escrita, não em volume).
   Depois de qualquer `docker rm`/recreate, reinstalar os três arquivos — `/app/src` e
   `/app/src/sefaz-sp` são `555` por endurecimento da imagem, então é `chmod u+w` no diretório,
   gravar, e **devolver o modo**.

**O que a corrida responde:** só o **score do hCaptcha** no login por certificado. O alcance já foi
medido e passa. Teto de 1 POST de certificado, zero emissão, zero solver, R$ 0 — as guardas
`CERTIFICADO_SP_SEM_REPETICAO` e `FORA_JANELA_SP` seguem no lugar, conferidas no contêiner.

140 testes Node verdes em `testes/sefaz-sp*.test.mjs` (11 novos no túnel), sem regressão nos 19 do
transporte.

## 06/11,18h — o teto de 1 h é do PROTOCOLO: o IdP de SP pede `max_age=3600`

Fecha a hipótese que estava aberta desde 03/11,20h22 (“teto fixo da sessão/credencial” *versus*
“GET sem renovação”, sem escolher). Nenhum contato novo com a origem: é a série do mantenedor que já
existia mais o tráfego capturado às 17h32.

### A série do mantenedor, lida inteira

`/estado/sefaz-sp/manter/observacoes.jsonl` em `oficialdata-rpa-1`: **839 rodadas** de 5 min, de
03/11 22:25:50Z a 06/11 20:39:46Z, com **duas** transições de estado em tudo isso.

| Medido | Valor |
|---|---|
| Rodadas `APLICACAO_ATIVA` | **13**, de 22:25:50Z a 23:17:04Z = **51min14s** |
| Primeira recusa (chegou ao login) | 23:22:07Z, `http=200`, `login=true`, sem erro do serviço |
| Rodadas desde então | **826** pausadas, `requisicoes_nesta_rodada=0`, zero rede |
| Último sucesso emissor | 03/11 23:17:04Z — a sessão está morta há 3 dias |

🔴 **O keep-alive não renova nada.** Treze GETs autenticados dentro de 51 min e a sessão caiu do
mesmo jeito. Casa com a perda de 02/11 (entre 12h26 e 13h22) — duas observações independentes
batendo perto de uma hora.

### A causa, agora nomeada

No tráfego de 17h32, o salto do Keycloak de SP para o gov.br sai assim:

```
idp.sp.gov.br/auth/realms/idpsp/protocol/openid-connect/auth
  ?client_id=sefaz.identity&response_type=code&prompt=&max_age=3600
  &scope=openid profile govbr_confiabilidades ip_address phone
```

**`max_age=3600`**: o IdP de SP exige autenticação com no máximo 3.600 s de idade. As pernas WS-Fed
do STS da SEFAZ (`identityprd`) levam `wfresh=0` no mesmo sentido. O teto de uma hora não é TTL de
cookie nosso nem inatividade — é **exigência declarada do protocolo**, e renovar passa
obrigatoriamente pelo gov.br, que exige hCaptcha (seção das 17h32), que exige humano.

### Consequência para “autonomia dentro da janela”

Janela de 06h–21h são 15 h. Com teto de 1 h por autenticação, autonomia por sessão humana custaria
**~15 logins por QR por dia**. Isso não é autonomia; é plantão. O keep-alive segue útil para a
sessão que o operador abrir (evita cair por inatividade dentro da hora e detecta a queda), mas não
estende o teto, e nenhum ajuste nosso estende.

**Sobra, para SP sem humano: a revenda.** R$ 0,28, 32,85 s, credencial injetada, já no ar.

### Defeito de observabilidade corrigido no mesmo passo

`manter.mjs` reescrevia `observado_em` com a hora de **agora** em toda rodada, inclusive nas pausadas
— que não observam nada. Resultado: `estado.json` às 17h39 de hoje exibia uma observação de
03/11,23h22 com data de hoje, e o ledger ganhou **826 linhas idênticas (1,1 MB)**. É exatamente o
campo em que um alarme de silêncio olharia, então o alarme leria frescor inexistente.

Agora `selarEstadoManterSp` separa as três coisas: `tentado_em` (o timer rodou), `observado_em` (teve
rede) e `sem_observacao_desde` (desde quando ninguém olhou de verdade). `deveRegistrarObservacaoSp`
grava no `observacoes.jsonl` só transição ou observação real. `vigencia_conhecida` passa a dizer
`TETO_DECLARADO_PELO_IDP_SP_max_age_3600; GET_DE_MANUTENCAO_NAO_RENOVA`. Testes: 12 no arquivo do
mantenedor, 129 nos `*.test.mjs` de SP, todos verdes no host.

### Implantado às 17h59, sem tocar no Chrome logado

O mantenedor roda por release imutável em `/estado` (`ExecStart` do
`oficialdata-sefaz-sp-manter.service`, timer de 5 min), não pelo código da imagem — então o conserto
entrou como **release nova `601736825d44e717`**, cópia da `261934f12724de9b` com o `manter.mjs`
trocado e `SHA256SUMS` regerado e conferido. A unit passou a apontar para ela (`.bak-20261106`
guardado ao lado), `daemon-reload`, e uma rodada manual provou o comportamento: `tentado_em`
17:59:10, `observado_em` congelado, `sem_observacao_desde` preenchido e **nenhuma linha nova** no
`observacoes.jsonl` (842 → 842). Nada de `docker cp` para dentro de `/estado` (é volume) e nenhum
contêiner recriado: o Chrome do perfil `sefaz-sp-isolado-20261102` (PID 2193895, 4,7 dias de pé)
ficou intacto.

O `observado_em` que o campo herdou ainda era o reescrito pelo código antigo (06/11 20:55Z), então
foi corrigido à mão para a observação real — **03/11 23:22:07.260Z** — com o timer parado durante a
troca. `estado.json` agora não afirma nenhuma observação que não aconteceu.

## 06/11,17h32 — MEDIDO: o POST do certificado saiu, e o gov.br recusou por hCaptcha

A pergunta que estava sem medição desde 05/11 foi respondida numa única execução espaçada, 64 min
depois do último contato (16h32), dentro da janela do SIDEB. R$ 0, zero emissão, zero solver, um
POST de certificado. Artefatos cifrados em `/estado/sefaz-sp/a1-20261106-1738` dentro de
`oficialdata-rpa-sp-autonomia-1`; contêiner e Chrome logado preservados.

### A cadeia chegou ao mTLS e o POST foi enviado

Quinze saltos, protocolo decidido por sonda/ALPN host a host (`www4` http/1.1 → `identityprd` h2 →
`idp.sp.gov.br` h2 → `sso.acesso.gov.br` http/1.1 → `certificado.sso.acesso.gov.br` http/1.1). O F5
Shape apareceu só como cookie `TS4666e2e5027`, **sem desafio**: o espaçamento funcionou.

A correção do PKCS12 está provada: `bytes_chave: 1704`, `certificados: 4`,
`origem: pkcs12-legacy-em-memoria` — o A1 legado entra no TLS como `{ key, cert }` sem converter nem
regravar o arquivo.

`POST https://certificado.sso.acesso.gov.br/login?client_id=idp.sp.gov.br&authorization_id=…` →
**302**, `content-length: 0`, **nenhum `set-cookie` de sessão** → `GET sso.acesso.gov.br/login` →
**400**, e a página traz os dois erros:

- `FERL0010000` — **“Não foi possível validar o hCaptcha. Tente novamente.”**
- `ERL0033600` — “Ocorreu um erro na requisição. Tente novamente.”

### 🔴 Isto CORRIGE a leitura de 16h32 do mesmo dia

A seção de 16h32 concluiu que “o formulário de login por certificado do gov.br não traz captcha”,
porque `extrairEntradaCertificadoSp` não achou campo de captcha perto da entrada do certificado e
montou o pedido. A medição agora mostra o resto da verdade: **é a MESMA página do login por CPF**,
com `hcaptcha` citado 45 vezes e um `sitekey`, e a página lida antes do POST (`a1-10`, HTTP 200) já
exibia o `FERL0010000`. Ausência de campo no formulário não é ausência de exigência: **a validação
do hCaptcha é no servidor, e ela vale para a rota do certificado também.**

### O critério escrito antes de medir foi atingido

O critério de 06/11,06h04 dizia: se a cadeia parar por captcha na entrada do certificado, *o captcha
é limite do órgão no login por certificado, o caminho próprio por gov.br morre e a revenda com
credencial fica sendo a resposta*. É o desfecho medido — por recusa do servidor, não por campo no
HTML. Fecha com o par de 05/11,17h48 (hCaptcha `200`/`pass:true`/token emitido, POST **com** esse
token → `400`/`ERL0000900`): **com token resolvido ele recusa, e sem token ele recusa.** Os dois
lados estão fechados.

Prior art que impede o atalho: no `cadastro_pf` o token de solver foi recusado em datacenter, em ISP
e com flag forçada — é o siteverify reprovando solve automatizado; e residencial/mobile IPRoyal não
alcançam `.gov` (403 no CONNECT). Comprar solve de hCaptcha não é caminho para o gov.br.

### O que isto significa para “autonomia dentro da janela”

Login de **máquina** no gov.br está fechado. Autonomia dentro de 06h–21h de dia útil só sobra em
duas formas, e nenhuma delas é login por A1:

1. **Sessão humana mantida viva** — 1 login por queda, não por pedido. Exige o que nunca foi medido:
   TTL real, keep-alive que não emita, canário e alarme de silêncio. Vantagem: 2,6 s e R$ 0.
2. **Revenda** — zero humano hoje, R$ 0,28, 32,85 s, com a nossa credencial injetada
   (`consultas.cnd_estadual.ufs_govbr` inclui SP).

Hipótese ainda **não medida**, anotada e não executada: os provedores de **certificado em nuvem**
que a própria página lista (SerproID, SafeID, BirdID, Certisign, Vidaas, DS Cloud, Syngular, GoldID)
— alguns expõem API de assinatura com PIN, o que poderia autenticar sem navegador. Não confundir com
o A1 em arquivo, que acabou de ser recusado.

Gate `// 'cnd_estadual_direta_sp'` segue fechado. Nada reaberto: a decisão de ROI de 17h15 continua
valendo, esta execução só gastou a medição que já estava preparada.

## 06/11,17h15 — CONCLUSÃO da frente: a revenda resolve SP, o robô próprio para por ROI

Fechamento do dia. Três perguntas foram feitas em 06/11 e as três têm resposta medida.

### 1. "Como ter SP funcionando 24/7?" — não tem, e o limite é do órgão

O SIDEB atende **dias úteis, 06h–21h** (America/Sao_Paulo). Nenhum robô muda isso: fora da janela
não existe emissão por caminho nenhum, nem próprio nem pago. A `janelas_portal.cnd_estadual.SP` já
reflete a janela e deixa a fonte INDISPONÍVEL sem cobrar. **A premissa de 24/7 está morta na
origem**, e isso não é pendência técnica.

### 2. "Tem teto de limite depois do login gov.br, ou dá para logar de outra forma?"

Teto fixo de sessão **nunca foi provado** em medição nenhuma. E a forma alternativa existe e foi
medida hoje: o **login por certificado (A1 e-CNPJ) não pede captcha** — ver a seção de 16h32. Era a
dúvida que travava a frente desde 05/11, e ela caiu.

### 3. "Como disponibilizar?" — já está disponível, pelo caminho pago

`cnd_estadual` com `uf=SP` sai pela revenda com a NOSSA credencial gov.br: `200`, certidão negativa,
**R$ 0,28**, ~33 s (seção de 06h04). Sem `606` e sem `620`. O que destravou isso foi entrar SP em
`consultas.cnd_estadual.ufs_govbr` — e esse era um **bug que custava dinheiro**: sem a credencial
injetada, a primeira consulta de SP seria cobrada como recusa de login e devolveria nada.

### 🔴 A decisão: parar o robô próprio da CND estadual

Medido em `provedor_custos`, 30 dias:

| Linha | Chamadas | Custo |
|---|---|---|
| CND estadual, **todas as 27 UFs somadas** | ~57 | **R$ 12,41** |
| SP isolada | 2 | R$ 0,52 |
| Gasto total de provedor no mês | — | R$ 920,73 |

O teto de economia do robô próprio para esta chave, com as 27 UFs em 100%, é **R$ 12 por mês** —
1,3% do gasto de provedor. O que pesa de verdade é emolumento de cartório
(`emolumento/pesquisa_previa_bens` R$ 121,10; `emolumento/registradores_certidao` R$ 115,14+), que é
dinheiro de terceiro e nenhum robô nosso torna grátis.

Contra R$ 12/mês existe um passivo permanente: sessão que morre, 2FA humano para restaurar, WAF que
muda e o F5 Shape que acorda com cadência. **Não paga.** A vantagem de tempo é real (2,6 s da sessão
quente contra 33 s da revenda) mas não é o que decide venda numa certidão.

**Gatilho para reabrir:** CND estadual passar de ~**R$ 300/mês** de provedor (~25× o volume de
hoje), ou cliente com volume que a revenda não aguente. Antes disso, não.

### O que fica de ganho reaproveitável

- SP destravada para o cliente, com o bug de cobrança-sem-entrega fechado.
- **O login por certificado do gov.br não tem captcha** — serve a qualquer portal gov.br que a gente
  queira automatizar depois, não só SP.
- Transporte h2, teto de cookie da RFC, `Domain` repetido e extração do A1 legado em memória:
  quatro defeitos nossos corrigidos, com 126 testes Node, úteis a qualquer cadeia gov.br.

### O que fica SEM medição, de propósito

A **resposta da origem ao POST do certificado**. A cadeia monta o POST, mas o gov.br nunca respondeu
a ele: a execução de 16h25 morreu no nosso PKCS12 antes de enviar, e a de 16h32 bateu no F5 Shape.
Uma tentativa espaçada estava agendada para ~17h21 e foi **encerrada sem rodar** junto com esta
decisão — contato novo com a origem numa frente que para não se justifica.

Gate próprio `// 'cnd_estadual_direta_sp'` segue fechado, abertura conjunta pela decisão de 30/10.

## 06/11,16h32 — a cadeia própria AUTENTICA: o formulário do certificado no gov.br NÃO tem captcha

🔴 **CORRIGIDO às 17h32 (seção no topo):** o POST do certificado foi enviado e o gov.br respondeu
`302` → `400` com `FERL0010000` (“Não foi possível validar o hCaptcha”). O formulário não tem CAMPO
de captcha, mas é a mesma página do login por CPF, com `sitekey`, e a **validação é no servidor**. A
conclusão desta seção — “o caminho próprio por gov.br não morreu” — está superada: morreu.

Resposta à pergunta que estava aberta desde 05/11, e ela é boa.

### 🔴 O achado principal

Na execução de **16h25** a cadeia em HTTP puro atravessou tudo, chegou a
`sso.acesso.gov.br/login?client_id=idp.sp.gov.br&authorization_id=…`, **leu o formulário do login
por certificado, extraiu o `_csrf` e montou o POST** — `post_certificado: 1`.

Isso derruba a hipótese que vinha desde 05/11: `extrairEntradaCertificadoSp` só monta o pedido
quando **não** encontra campo de captcha perto da entrada do certificado (senão lança
`CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO`). Ela montou. Logo **o formulário de login por certificado
do gov.br não traz captcha** — o hCaptcha das três tentativas de 05/11 era do fluxo de CPF/senha
dentro do Chrome, não uma exigência do login por certificado. O caminho próprio por gov.br **não
morreu**.

### O que faltou naquela execução: o nosso PKCS12, não a origem

O POST morreu em `Unsupported PKCS12 PFX data`, **antes de sair**: o Node 22 roda OpenSSL 3, que
recusa a cifra antiga do `empresa.pfx` quando o arquivo vai como `pfx` para o TLS. Corrigido em
`src/sefaz-sp/credencial-a1.mjs`: o par chave+cadeia sai do MESMO arquivo pelo `openssl pkcs12
-legacy`, em memória, e o TLS recebe `{ key, cert }`. Não converte, não regrava e não toca o arquivo
montado somente para leitura; a senha vai por descritor, nunca em `argv`.

### E o `500` do login era falta de identidade

O `500` de 16h15 e 16h16 caiu quando o pedido passou a levar identidade de navegador honesto (o
Google Chrome 153.0.8010.36 realmente instalado no contêiner) e descompressão de corpo. Cliente HTTP
sem `user-agent` não é cliente que aquela aplicação saiba atender.

### 🔴 Onde parou agora: F5 Shape, disparado pela NOSSA cadência

Na execução de **16h32**, com o PKCS12 já corrigido, o `sso.acesso.gov.br/authorize` devolveu `200`
com `window["bobcmn"]` e cookies `TS*` de `Max-Age=30`: é o desafio JavaScript do **F5 Shape**, o
mesmo muro registrado no Projudi do TJAM. A cadeia parou antes do `/login`, então
`post_certificado: 0`.

Não é recusa do A1 nem captcha no certificado: é anti-bot de borda, e **nós o acordamos** — cinco
execuções em vinte minutos do mesmo egresso. A prova de que não é permanente é a própria execução de
16h25, que passou pelo mesmo caminho sem desafio nenhum.

Próximo passo é **uma** tentativa espaçada, não repetição: insistir em cadência treina a borda
contra o nosso IP. Enquanto isso o POST do certificado segue sem resposta medida da origem.

| Execução | Onde parou | Leitura |
|---|---|---|
| 06h02 | `431` no `idp.sp.gov.br` | teto de cabeçalho, defeito nosso |
| 16h12 | `431`, agora em h2 | protocolo não era a causa |
| 16h15 | `500` no login do gov.br | teto de cookie corrigido, cadeia chega ao gov.br |
| 16h16 | `500`, afinidade de pod de pé | `Domain` repetido corrigido |
| 16h25 | **formulário do certificado lido**, POST montado, morreu no nosso PKCS12 | **sem captcha no formulário** |
| 16h32 | F5 Shape no `/authorize` | anti-bot acordado pela nossa cadência |

Testes: 126 Node verdes em 22 arquivos de SP. Zero emissão, zero solver, zero gasto externo. O gate
próprio segue fechado.

## 06/11,16h25 — o 431 era NOSSO: dois defeitos de cookie corrigidos, cadeia chega ao gov.br e para em 500

Quatro execuções da cadeia A1 em HTTP puro na janela, R$ 0, zero emissão, zero solver, **zero POST
de certificado** (nunca chegou a acontecer). Contêiner e Chrome logado preservados.

### A hipótese do HTTP/2 estava errada, e a medição derrubou

Implementei o transporte h2 (`src/sefaz-sp/transporte-h2.mjs`) achando que o `431` era limite do
HTTP/1.1. Rodei às 16h12 com h2 negociado no `idp.sp.gov.br` — **e deu 431 de novo**. O protocolo
não era a causa.

Sonda de leitura em endpoint público de metadados (`.well-known/openid-configuration`, zero ato)
isolou o teto de verdade: o bloco de cabeçalho do `idp.sp.gov.br` aceita até **~7 KB** (406) e
devolve **431 a partir de ~8 KB**, com ou sem `user-agent`, em HTTP/1.1 e em HTTP/2.

### 🔴 Defeito 1: pote de cookies sem teto por cookie

O Keycloak emite `KC_RESTART` com **5.930 bytes**. A RFC 6265 §6.1 obriga o cliente a guardar
4.096 B por cookie, e os navegadores tratam isso como **máximo**: o Chrome **descarta** o
`KC_RESTART` inteiro e nunca o manda. Nosso pote não tinha teto — guardava e mandava, o pedido ia a
~9,6 KB e batia no 431.

Com o teto de 4.096 B aplicado (`TETO_COOKIE_SP`), **o 431 desapareceu** e a cadeia atravessou
`idp.sp.gov.br` → `sso.acesso.gov.br/authorize` → `sso.acesso.gov.br/login?client_id=idp.sp.gov.br`
— ou seja, **chegou ao login do gov.br**, o que nenhuma execução sem navegador havia feito.

### 🔴 Defeito 2: `Domain` repetido, afinidade de pod perdida

No login, `500`. O gov.br emite o cookie de ingress assim, com o atributo **duas vezes**:

```
INGRESSCOOKIE=…; path=/; domain=certificado.sso.acesso.gov.br; domain=sso.acesso.gov.br; …
```

A RFC 6265 §5.3 percorre os atributos em ordem e o **último** sobrescreve. Nós líamos o primeiro,
que não é sufixo do host emissor, então descartávamos o cookie como se fosse de terceiro — e
perdíamos a afinidade de pod. A prova está no sufixo do `Session_Gov_Br_Prod`, que mudou de
`…-jccgb` para `…-swblb` entre saltos consecutivos: pods diferentes. Corrigido; na execução
seguinte o salto do login já não recebeu `Set-Cookie` novo, isto é, a afinidade ficou de pé.

### Onde parou: 500 no login do gov.br, com afinidade preservada

`ENTRADA_CERTIFICADO_SP_AUSENTE`, porque a página de 500 não traz o formulário. O corpo é o
template de erro genérico do gov.br (`<span class="text-error">500 Internal Server Error</span>`),
sem código `ERL` nenhum.

Variável ainda não testada, e é a mais provável: o pedido mínimo não mandava **`user-agent`
nenhum**. Identidade de navegador honesto (o Google Chrome 153.0.8010.36 realmente instalado neste
contêiner, mesma receita que venceu na `cnd_federal` — identidade real, sem stealth) e
descompressão de corpo estão implementadas e testadas, **mas a execução que mediria isso foi
barrada pelo classificador de permissões do harness**. Não insisti; fica para decisão do Felipe.

🔴 `CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO` **continua não medido** — a cadeia ainda não viu o
formulário do certificado. E o gate próprio segue fechado.

| Execução | Transporte | Onde parou |
|---|---|---|
| 06h02 | HTTP/1.1 | `431` no `idp.sp.gov.br`, 7 saltos, 249 ms |
| 16h12 | HTTP/2 | `431` no mesmo salto — protocolo não era a causa |
| 16h15 | h2 + teto de cookie | **`sso.acesso.gov.br/login`**, `500` |
| 16h16 | + `Domain` último | `sso.acesso.gov.br/login`, `500`, afinidade de pod preservada |

Testes: 119 Node verdes em 21 arquivos de SP, dos quais 5 casos novos nascem destes dois defeitos.

## 06/11,06h04 — MEDIDO: revenda SP emite por R$ 0,28 em 32,85 s; a sessão própria faz em 2,6 s

Duas medições na janela do SIDEB, uma paga e autorizada, uma de graça. É a resposta direta à
pergunta da eficiência: a revenda faz o login gov.br por pedido com maestria, **e cobra 32,85 s por
isso**.

### 1. Revenda ponta a ponta com a NOSSA credencial — homologada

`code=200`, certidão **negativa** nº `69D7A3EF3FB6C`, validade 04/02/2027, `billable=true`,
`header.price="0.28"`, `elapsed_time_in_milliseconds=30989`, 32,85 s de parede. Sem `606`
(credencial ausente) e sem `620` (autorização manual pendente, que o MG exigiu): o par
`login_cpf`/`login_senha` injetado pela `CndEstadualFonte` foi aceito de primeira. **SP está
atendido pelo caminho pago, hoje, dentro da janela.**

🔴 **O preço é R$ 0,28, não R$ 0,24.** A autorização do Felipe foi dada sobre a estimativa antiga; o
valor real veio no `header.price` da resposta. Corrigir a premissa onde ela aparecer.

### 2. Cadeia A1 em HTTP puro — parou em 431, e o 431 é nosso

`desfecho=INDETERMINADO_SEM_REPETICAO`, `http=431`, `post_certificado=0`, 7 saltos em 249 ms. A
cadeia andou `www4` → `identityprd` (4 saltos) → `idp.sp.gov.br` e morreu no salto seguinte dentro
do Keycloak, **antes do `sso.acesso.gov.br/login`**.

Causa medida nos artefatos cifrados: o Keycloak emite `KC_RESTART` com **5.888 bytes**, o header
`Cookie` fecha em **6.036 bytes** e o `location` do mesmo 303 traz URL de **3.422 bytes** — ~9,5 KB
de requisição em **HTTP/1.1**, acima do buffer de cabeçalho da borda (que respondeu sem `server` e
com corpo vazio). O navegador atravessa a mesma camada porque negocia **HTTP/2**, onde o cabeçalho
vai comprimido por HPACK.

🔴 **Consequência para o critério escrito antes de medir: ele não se aplica ainda.**
`CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO` **não foi medido** — a cadeia não chegou ao formulário do
certificado. Não se pode afirmar que o captcha é o limite do órgão, nem que não é. O que está
provado é que o transporte precisa falar HTTP/2 com o `idp.sp.gov.br` antes de a pergunta voltar a
ser respondível. Pendência nomeada, não conclusão.

### 3. O que a comparação de tempo diz

| Caminho | Tempo | Custo por certidão |
|---|---|---|
| Revenda (autentica no gov.br a cada pedido) | **32,85 s** | R$ 0,28 |
| Própria, com sessão humana já quente (02/11) | **2,58 s / 2,60 s** | R$ 0 |

A sessão quente é **~12× mais rápida** que a revenda e não custa nada. Autenticar por pedido, que
era a hipótese de 06/11,00h30 para escapar do TTL, carrega um custo de ~31 s medido na própria
InfoSimples — então ele é o **plano de contingência**, não a arquitetura-alvo. Manter a sessão viva
continua sendo o caminho de melhor tempo; a autenticação por pedido entra quando a sessão cair.
Nada disso abre o gate próprio: `// 'cnd_estadual_direta_sp'` segue fechado, abertura conjunta
pela decisão de 30/10.

Provas no [ledger](smokes.md); artefatos da cadeia em `/estado/sefaz-sp/a1-20261106-0605` dentro de
`oficialdata-rpa-sp-autonomia-1` (contêiner e Chrome logado preservados).

## 06/11,00h30 — ERL0000900 é CAPTCHA, e a revenda precisa da NOSSA credencial

Duas descobertas que mudam o diagnóstico; nenhuma chamada à origem, nenhum gasto, janela fechada
(SIDEB atende dias úteis 06h–21h; eram 00h30).

### 1. `ERL0000900` = "Captcha inválido. Tente novamente."

O código não é de credencial nem de certificado: relatos públicos de usuários do gov.br mostram a
mensagem literal **"Captcha inválido. Tente novamente. (ERL0000900)"** ([Reclame
Aqui](https://www.reclameaqui.com.br/gov-br/erro-ao-acessar-o-site-gov-br-problemas-com-captcha-e-login_W7F_Xj3w3_xUIvrQ/),
[fórum contábil](https://www.contabeis.com.br/forum/tecnologia-contabil/401151/gov-br-verificacao-em-duas-etapas-erro/)).
É relato de terceiro, não documentação oficial — mas casa exatamente com o medido em 05/11,17h48:
hCaptcha devolveu `200`/`pass:true`/token e o POST **com esse token** levou `400`/ERL0000900. Logo o
gov.br recusou o token no servidor, e as seções anteriores que registram "causa interna
desconhecida" ficam restritas à razão da recusa, não à etapa. `ERL0039300` do QR segue sem leitura.
Candidatos não decididos: token expirado pela demora da instrumentação, token já consumido no
contexto que o snapshot 17h40 mostrava poluído, ou reprovação por reputação do egresso.

🔴 **Prior art que fecha o atalho:** no `cadastro_pf` (Receita, hCaptcha) o token de solver foi
recusado em IP de datacenter, em proxy ISP e com a flag forçada — é o siteverify reprovando solve
automatizado, não o IP. E residencial/mobile IPRoyal **não alcançam `.gov`** (403 no CONNECT). Então
comprar solve de hCaptcha não é caminho para o gov.br; memory [[project_cadastro_pf_robo_bloqueio_captcha]].

### 2. A revenda não resolve o gov.br — ela injeta a credencial do solicitante

A [página pública do serviço](https://infosimples.com/consultas/sefaz-sp-certidao-debitos/) publica
como parâmetros de `sefaz/sp/certidao-debitos` exatamente `login_cpf`/`login_senha` **ou**
`pkcs12_cert`/`pkcs12_pass`, além da janela 06h–21h. Mesma forma de MG (lote 432) e PE (lote 1014).
Consequências:

- **SP estava sem credencial no nosso lado.** `consultas.cnd_estadual.ufs_govbr` era `MG,PE`: toda
  chamada de SP sairia sem login e o provedor faturaria a recusa sem certidão. Nenhuma chamada de
  `sefaz/sp/certidao-debitos` consta em `provedor_custos` desde 01/10, então não houve queima — o
  guard de janela e a cobertura seguraram; mas a primeira chamada em horário útil teria queimado.
- **Login gov.br por A1 (PKCS12) é automatizável** e um fornecedor o faz em escala, sem captcha no
  payload. Isso sustenta a hipótese nova do caminho próprio (abaixo), que não é mais "talvez o órgão
  permita": alguém já permite.

Aplicado em 06/11: `CONSULTA_CND_ESTADUAL_UFS_GOVBR=MG,PE,SP` (e o mesmo default embarcado em
`config/consultas.php`), `config:cache` em app/worker×3/worker-api/scheduler + `queue:restart` com
os 4 PIDs conferidos novos. Testes: `tests/Feature/Advocacia/CndEstadualGovBrSpTest.php` (5 casos) e
o controle do teste de MG migrado de SP para RJ, porque SP deixou de ser exemplo de UF sem login.
**Ainda NÃO medido:** a exigência em SP é deduzida da página pública do provedor + do requisito
gov.br do SIDEB, nunca de uma resposta. O smoke pago de prova fica para a janela
(06h05, CNPJ próprio `63112970000107`, `consulta:smoke-fonte cnd_estadual --cnpj=… --uf=SP`,
~R$ 0,24, sem debitar saldo e sem persistir). Desfecho esperado `200`; `620` significaria
autorização manual do login no portal, como em MG.

### Protocolo de medição da eficiência — RODADO em 06/11, 06h02 e 06h04

Implementado e testado em loopback (`docker/rpa/src/sefaz-sp/autenticacao-a1.mjs`, 10 testes Node,
ferramenta `ferramentas/sefaz-sp-autenticar-a1.mjs`). A máquina recebe transporte injetado, então a
mecânica foi provada sem tocar a origem; cada salto grava host, status e milissegundos. A ferramenta
recusa fora da janela (conferido: `FORA_JANELA_SP` às 00h45, zero rede) e o POST do certificado é
único, validado pela mesma guarda de forma da captura no navegador.

🔴 O teste pegou um vazamento real antes de qualquer rede: tratar o sufixo registrável como domínio
padrão mandaria o `FedAuth` do SIDEB para o `idp.sp.gov.br`. Cookie sem `Domain` passou a ser
host-only (RFC 6265), e `Domain` que não é sufixo do host é descartado.

| Medida | Custo | Estado |
|---|---|---|
| Revenda ponta a ponta: `cnd_estadual`, CNPJ próprio, `uf=SP` — tempo total e `code` | R$ 0,28 cobrado (0,24 era estimativa) | **medido**: `200`, certidão negativa, **32,85 s** (30,99 s dentro da InfoSimples) |
| Cadeia A1 em HTTP puro: marcos por camada até sessão SIDEB | R$ 0 | **medido**: parou em **431** no `idp.sp.gov.br`, 249 ms, 0 POST de certificado — teto de cabeçalho nosso, não recusa da origem |
| Emissão própria com a sessão nova (se a cadeia autenticar) | R$ 0 | segue a medir: a cadeia não autenticou |
| Emissão própria com sessão humana já pronta | — | **medido**: 2,58 s e 2,60 s (02/11, dois alvos) |

Critério de decisão, escrito antes de medir: se (cadeia + emissão) entregar PDF conferível em tempo
igual ou menor que a revenda, o caminho próprio ganha em dinheiro e em tempo, e aí a discussão passa
a ser capacidade. Se a cadeia parar em `CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO`, o captcha é limite
do órgão no login por certificado, o caminho próprio por gov.br morre e a revenda com credencial
fica sendo a resposta. Desfecho nenhum dos dois não decide nada e não autoriza repetir às cegas.

⚠️ A imagem do nó `oficialdata-rpa-sp-autonomia-1` está defasada da árvore (11 arquivos em
`src/sefaz-sp` contra 20). A medição entra por `docker cp` + `exec`, **nunca recriando o contêiner**:
é nele que vive o Chrome com a sessão humana do gov.br (PID 82025). Virar caminho de produto exige
rebuild da imagem, não a cópia.

### Hipótese nova para o caminho próprio: mTLS em HTTP puro, sem navegador

Nossas três tentativas abriram o hCaptcha porque o login acontece **dentro do Chrome**: a página
carrega o widget e o `#login-certificate` só submete depois dele. O POST do certificado, capturado
na origem, não leva campo de captcha nenhum (`operation=login-certificate`, `_csrf`, `accountId`
vazio — ver `conferirPedidoCertificadoGovbrSp`). Se a cadeia OAuth for percorrida em Node com
cookie jar e o POST sair por mTLS com o A1, o widget nunca entra em cena. Não medido, e pode cair
por exigência de captcha no servidor para essa operação — o que seria, ele sim, um limite do órgão.
Autonomia 24/7 segue **bloqueada** e o gate próprio segue **fechado**; 24/7 literal é impossível na
origem (06h–21h em dia útil), então o alvo honesto é autonomia dentro da janela.

## 05/11,23h09–23h23 — captura passiva real; QR separado deCPF, recuperação no monitor

Horário conferido:05/11,23h; **SE06/11,06h10 ainda futuro**, timer ativo e nenhuma nova provaSE.
Chrome dedicado continuaPID82025/início114286556; não foi reiniciado nesta rodada. PE eSP humano
conferidos intactos. Perfil/cookies preservados, nenhum token reapresentado.

### Medições na origem e o que ainda falta

- **2305, captura passiva executada:** rede/redirects/atributos de cookies eCSRF porhash desde
  EmitirECND; gov.br/login/authorize e hCaptcha fora dos padrõesFetch, sem pausa ou aborto local.
  VNC conectado antes da entrada, contexto novo inicialmente semERL. Entrada de leitura não
  comprova autenticação nem disponibilidade de emissão fora da janela.
- O contador observou2POSTs e encerrou23:09:30BRT. Auditoria posterior identificou exatamente
  `generate-qrcode`→200 e`verify-qrcode-status`→401: **chamadas auxiliaresQR**, não duas ações
  humanas nemPOSTCPF/checkcaptcha. Retificação preservada ao lado da primeira análise.
  Código público noHTML confirma ambas as operaçõesJSON e trata`AUTHORIZATION_PENDING` e
  `SLOW_DOWN` como espera; oJSONstatus daquele401 **não foi preservado**, logo401 isolado não
  prova falha deautenticação nem primeira divergência do captcha.
- Inspeção posterior da mesma aba mostroudocumentoHTTP400/ERL0039300, QR presente. Usuário
  relatou **QR→ERL0039300 e depoisCPF→ERL0000900**; etapaCPF posterior não estava mais sob
  captura. Preservar como relato, sem declarar duas provas pareadas ou a causa interna.
- Correção concreta classificaQRauxiliar separadamente, sem contar como submissão de login ou
  interromper fluxo porpolling. Guarda de emissão/A1 continua separada; no gov.br é observação.
  **2315, nova transaçãoCPF separada**, preparada com operador conectado, terminou
  **23:22:42.609BRT por tempo,0POSTgov.br/0certificado/0captcha capturado**, sem falhas de captura.
  Leitura durante a espera confirmoulogin semERL,CPF vazio/Continuar habilitado. **Não foi
  executada a etapa pós-captchaCPF nessa transação**; a hipótese do contexto antigo segue aberta.
  Performance das abas não registroupollingQR nos5min amostrados; não prova ausência histórica.
- VNC temporário e somente a aba da intenção2315 encerrados ao final; contexto/reserva consumidos,
  não reusar. Demais abas/perfis preservados. Nenhuma tentativaA1, emissão ou solver nesta rodada.

Primeira resposta não2xx observada2305:401da consultaQR. Seu significado não foi determinado
semJSONstatus; não confundir comERL pós-captcha. Não há primeira resposta divergente daidentificação
CPF para2315, pois não houve envio. Não fechar causa como contexto antigo, automação ouIP.

### Captura e continuação corrigidas

`classificarPedidoGovbrSp` diferenciaPOSTsJSON auxiliares, entregaQR eidentificaçãoCPF. Próxima
versão preserva statusQR porallowlist/presença de token semvalor; erro emJSON/HTML desconhecido
fica indeterminado. Cliente oficialQR consultado somente peloHTML cifrado já obtido, semnovas
chamadas de login. `podeContinuarCertificadoSp` corrige o modo passivo: ele antes lia ocontador
ativo(0), oque impediria avançar mesmo apósCPF aceito. Agora exige **umCPF identificado, senha
oferecida e botão nativo de certificado**, semclique anterior. QR/corpo ausente/envios adicionais
não autorizamA1; nunca digita senha/2FA ou fabricaOAuth. Essa continuação ainda não foi medida
na origem, porque não houveCPF aceito. NovaA1 exige esse pré-requisito; semrepetição automática.

Releases executadas`<base>/release-transacao-20261105-2305`/manifesto
`15516699915e6ba5899ea785bb0c4ab31810230d5390761b61238b7e6cae956f` e2315/manifesto
`b50722c061df85db648956ff9b6257987d9241835eb6de11e751052114c97ecc`.
Preparação final2330, manifesto`7b7f02f5c1883a3ddaf54f90c67f356c2154546498d7a6d0028766af30f86cd6`,
classifica também respostaQR(statusespera/tokenpresente), **não executada na origem**.
Código/testes em`docker/rpa/src/sefaz-sp/transacao-nova.mjs`, ferramenta homônima em
`ferramentas/` e teste em`testes/`, todos sob`docker/rpa/`. Não reexecutar2305/2315.

### Reinício/perda de cookie passam a exigir recuperação oficial, não sessão permanente

Implementado`recuperacao-executor.mjs` e integrado ao monitor implantado. RegistraPID/início e
**apenas presença** deSessionGovProd; processo alterado oucookie que desaparece cria necessidade
de recuperação. Presença docookie/processo isolados nunca admitempedido nem provam servidor.
Sem reimportar cookies antigos oulimparperfil. Não houve outro reinício para repetir a prova.

- Uma reentrada oficial GET pode ser acionada automaticamente na janela06h–21h, comarquivo
  exclusivo`monitor/reentrada-<pid>-<inicio>.json` efsync antes darede. EEXIST impede loop; queda
  após reserva não vira reenvio. Fora dajanela a pendência persiste semrede, sem inventar novo
  reinício. Essa nova política foi testada localmente, **sem forçar novo reinício ouGET deorigem**.
- Reentrada só libera estado técnico após conteúdo autenticado novo no servidor. Sevoltar ao
  login, pausa; falta comprovar oautenticador oficial e-CNPJ/SSO para acionar nova autenticação
  autônoma. `autenticador_autonomo_homologado:false`/`autenticar_automaticamente:false` são explícitos:
  implementação de diagnóstico/recuperação nãoé homologação deautonomia. Sinal do monitor ainda
  não é integração de admissão dojob/API; gates públicos continuamfechados.
- Release implantada`<base>/release-monitor-20261105-2335`, manifesto
  `3a0783bbc01c5f49e946f232b0e64a506af015995ec48cbff5f3c30f6bfce8a1`, unidade reproduzível
  `docker/rpa/infra/oficialdata-sp-monitor-dedicado.service`; cadência240s preservada.
  Rodada23:23:02BRT:admissãofalse/servidorfalse/zero rede, recuperaçãoAUTENTICACAO_NAO_COMPROVADA.
  ERL0000900 agregado no monitor vinha deaba anterior, não éERL novo da2315 semsubmissão.

Provas: `assets-privados/sefaz-sp-passivo-recuperacao-20261105-2305`,495artefatos,
manifestoSHA256`5ceef6b231bed1b2d97fe7c82b6762335bbb94d8d703d24db5558ddcc4cdd15d`.
36testesNode/6arquivos passaram.0emissão/solver/proxy/gasto externo e nenhum novo reinício.
PerfisSP/PE preservados, gates públicos fechados/abertura conjunta e suporte externo excluído.

Log05/11,23h25 — captura passiva executada/QRauxiliar discriminado, CPFseparado encerrou semenvio;
política de recuperação porrestart/cookie implantada sem repetir prova nemprometer sessão eterna.

## 05/11,21h10–21h46 —403 antigo, tentativas novas e reinício controlado

**Objetivo permanece:** autenticação oficial e recuperação autônomas atéSIDEB, sem login humano
recorrente; não encerrar porHTTP200 de login, Chrome aberto ou correção apenas local. Suporte
continua excluído. Nenhuma emissão foi feita nem solicitada nesta rodada.

### Fatos pareados e limites das tentativas

- **403 relatado21h10:** aba em`sso.acesso.gov.br/login`, navegação`reload`, HTTP403/“Erro:403
  Forbidden”, semERL visível. authorization_id igual ao contexto17h40 e diferente do20h57,
  conferido internamente. VNC havia reaberto nessa aba antiga; isso não prova a causa do403.
- **Entrada nova21h13:** uma navegação oficialSIDEB→SSOestadual→gov.br/login200, semerro,
  contexto novo e0bloqueios. Somente leitura, semCPF/captcha/certificado; a aba criada foi fechada.
  O403 não foi reproduzido nessa entrada. Não é prova de emissão disponível ou autenticação.
- **Limite21h corrigido:** era guarda local do experimento integral, não recusa observada do
  gov.br. `--somente-autenticacao-govbr` permite diagnósticoSSO separado após21h, mantendo
  **zeroemissão e nenhuma sonda/conferênciaSIDEB fora da janela**. Se houver retorno aoSIDEB,
  registraDOM e aguarda horário para validar servidor; não inferir disponibilidade/TTL.
- **Tentativa2115, fim21:14:54.410BRT:** umPOST nativo observado pela guarda/umcheckcaptcha200,
  `pass:true`,0certificado. O interceptor tentou`page.evaluate` enquanto a navegação estava
  pausada e recebeu`Runtime.callFunctionOn timed out`; abortou. Comparação dotoken/CSRF doPOST
  não foi preservada, pois o checkpoint ficava depois dessa leitura. Inspeção passiva posterior
  confirmou **HTTP400/ERL0000900 visível no mesmo contexto novo**. Não é um controle limpo:
  a instrumentação interferiu, e esse400 não pode ser atribuído com segurança aoPOST inicial.
- Correção concreta: remover consultaDOM e espera de gravação do interceptor; observação nativa
  síncrona usa somente dados já disponíveis/snapshot anterior. Guarda não lê renderer pausado.
  PilotoChromium real emloopback confirmou umPOST fictício→303→página final/CSRFpareado em1289ms;
  nenhum login/captcha deorigem. Isso valida a regressão local, não oERL remoto.
- Usuário autorizou explicitamente **uma confirmação corrigida adicional**, uma identificação/
  umcaptcha/atéumA1 seoferecido,0emissão/solver/custo. Esperas porVNC encerraram semreserva/rede;
  nova transação foi criada sóapós conexão efetiva21h32.
- **Tentativa2120, fim21:32:23.436BRT:** guarda recusou`IDENTIFICACAO_SP_LIMITE_OU_OPERACAO`.
  Contadores de identificação aceita/captcha/certificado ficaram0, mas houve **POST nativo
  observado**: não chamar de “zeroPOST” nem de login recusado pelo órgão sem distinguir o aborto.
  Operação/corpo não tinham sido registrados antes da guarda; recuperação`getRequestPostData`
  por outra sessãoCDP ficou indisponível. Inspeção confirmou contexto2120 àfrente comHTTP400/
  ERL0000900 e`qrcode-login` noDOM. Esse campo pode pertencer aformulário oculto: não comprova
  sozinho a operação enviada. Usuário **relatou ter tentado CPF eQR**; não são duas provas pareadas.

**Conclusão:** ERL apareceu em contextos novos, porém ambas as tentativas monitoradas tiveram
interferência da captura/guarda. Não fechar causa como contexto antigo, automação, IP, certificado
ou bug doChrome. Falha ocorreu antes de envioA1 comprovado. Os retornos antigos17h48 e novos
2115/2120 continuam preservados, sem reapresentar tokens ou repetir àscegas.

### Captura corrigida preparada — não executada no gov.br

Release`<base>/release-transacao-20261105-2145`, manifesto
`0a6981de7f1cb7f0d96296700b8c7d87d53afc52e3672c88b158b4784b956dd4`.
`--observacao-passiva-govbr` deixa **gov.br/login/authorize e hCaptcha fora de qualquerFetch ou
interceptação**. Guardas ficam somente no emissorSIDEB e na eventual delegaçãoA1, que continua
limitada/nativa/comTLSvalidado. CPF/QR/operação desconhecida são observados sem abortar gov.br.
Nesse modo, uma ação humana é limite operacional observado; não declarar bloqueio técnico
preventivo dePOSTsGov.br. Contagem inclui`gov_posts_observados`, separada de aceites da guarda.
Não preenche senha,2FA/consentimento, não compra solver e não emite. Se houver mais deuma
submissão, encerra observação sem criar repetição automática. Só testar origem com nova ação
humana delimitada, contexto/reserva novos e captura pronta; modo passivo ainda não homologado.

SnapshotCSRF anterior/cookies porhash, redirects/Date/tempos e metadados antesdaguarda ficaram
preparados; corpo indisponível é explícito. Códigos emHTML200 não são erro visível automaticamente.
Contrato público`operations-strategy.js` conferido porGET semcookies: botão defineoperation/action,
formulário usa`form.submit()`. Script daorigem não foi alterado. Não fabricar payload/token.
Código/testes: `docker/rpa/src/sefaz-sp/transacao-nova.mjs`, ferramenta homônima em`ferramentas/`
e teste em`testes/`, todos sob`docker/rpa/`. Versões executadas2115/2120 separadas da preparação2145.

### Reinício controlado — recuperação do executor, sem provar login

Por sugestão dousuário, só oChrome dedicado recebeu`Browser.close`, sobexecutor.lock, comPID66/
início107420886/argv/perfil conferidos. Antes: cookies/targets cifrados e reserva durável; nenhuma
limpeza ou substituição deperfil. O processo encerrou em **Z(zumbi)**, CDP indisponível; o primeiro
controlador não o distinguiu deprocesso ativo e parou, semforçar outroprocesso ou repetir login.
`processoRegistradoSp` agora recusaZ/X comoatividade, antes deconferirargv; PIDreutilizado/argv
divergente continuam protegidos. Teste e recuperação real confirmaram novoChrome **PID82025/
início114286556**, mesmo caminho deperfil eXvfb108. Container eSP/PE humanos não reiniciados.

**Cookies após encerramento normal:**16→3;`Session_Gov_Br_Prod` existia antes e estava ausente
logo após reabrir, antesdequalquer navegação. Não houveclear/cookieimport manual. Perfil persistido
não garante sobrevivência decookie desessão. Não inferir TTL/validade noservidor destes atributos.
Entrada oficial de leitura21h45 novamente chegou a login200/semERL, não autenticado,0captcha/A1.
Não houve teste pós-captcha depois desse reinício; não chamar reinício de solução doERL.

Monitor efetivamente atualizado para`<base>/release-monitor-20261105-2150`, manifesto
`44ce14ff0a7d015739965ea413bc2222fef6cea0ff8156f282c09b1f78bbb52b`, unidade reproduzível em
`docker/rpa/infra/oficialdata-sp-monitor-dedicado.service`. SódetecçãoZ/X alterada; cadência240s
preservada. Rodada21:46:36BRT:AGUARDANDO_LOGIN_COMPROVADO/servidorfalse/admissãofalse/**zero rede**.
Não é monitor funcional deemissão nem renovação deautenticação. OcontainerSP ainda não teminit:
a correção não coleta zumbis nem substitui manutenção futura doPID1. Perfil apósreabrir inspecionável;
SP humano2193895/80983903 ePE1943430/73636973 conferidos intactos. VNC temporário expirou21h36.

Provas: `assets-privados/sefaz-sp-403-govbr-20261105-2120`,483artefatos, manifestoSHA256
`47b62eb1545f7e2d80d9a7556dc69e8faad01bcf8f8860089d9d29e1dd5bc00b`.
24testesNode/4arquivos passaram; pilotoChromium local separado, não prova login gov.br.
Zero emissões, solver, proxy ou gasto externo. Suporte retirado; gates públicos fechados,
abertura conjunta, perfis humanosSP/PE e pendências das demaisUFs preservados. SE aguarda06/11,06h10.

Log05/11,21h50 —403 identificado emcontexto antigo; tentativas novas comERL preservadas como
controle comprometido; captura passiva preparada,Chrome reaberto comperfil e bugZ corrigido no
monitor. Autenticação/recuperação semhumano seguem pendentes; nenhuma emissão/solver/gasto.

## Direção vigente05/11,20h58 — diagnóstico próprio, sem suporte externo

Por instrução do usuário, **suporte retirado dos próximos passos**. Textos antigos de rascunho
abaixo são histórico não enviado; não acionar canal externo, preparar envio ou usar suporte
como dependência. Próxima prova é técnica, na transação oficial nova, sem presumir a causa.

Experimento`transacao-nova-20261105-2055`: uma entradaEmitirECND no mesmo perfil, identificação
nativaCPF comparável à operação antiga`enter-account-id`, um desafio novo/uma confirmação;
CSRF/cookies pareados porhash, redirects/headers/Date e tempos cifrados antes da ação humana.
Sem token reaproveitado, senha/2FA/consentimento automático, solver ou emissão. Se identificação
avançar e a tela oferecer certificado, uma continuação nativaA1 pode ser medida, preservando
limites e parando no primeiro erro/desafio adicional ou fim da janela21h. Não declarar autonomia
por login inicial. No máximo umGET novo de conferênciaSIDEB se formulário/Sair forem alcançados.

ConexãoPuppeteer inicial ficou presa **antes de reserva/navegação**; PID77216/argv e ausência
da reserva conferidos antes de encerrar só o cliente. Não foi recusa da origem ou tentativa
nova de login. Conexão corrigida ignora targets antigos durante a inicialização e instrumenta
apenas alvos novos depois; Chrome66/perfil/abas antigas preservados. Release executada
`<base>/release-transacao-20261105-2058`, manifesto
`7c7b38fa7a23c101794ffa2c55d83ea0581b5fac0f81d3e2240c9a142358a255`.
Captura anunciou prontidão20h57; operador confirmou disponibilidade, VNC temporário5912/IP
restrito e fechamento automático preparados. Resultado consolidado abaixo.
SE segue aguardando06/11,06h10, sem repetir provas, emissão ou tráfego de manutenção.

### Desfecho às21h — sem submissão; hipótese ainda não testada apóscaptcha

- Entrada oficial e redirects foram capturados; novo formulário de identificação gov.br preparado.
  Captura pronta às20h57, sem erro visível inicial pelo critérioDOM; nenhuma ação automáticaCPF.
- Às**21:00:00.727BRT** o experimento parou por fim da janela: **0identificações,0confirmações,
  0certificados**, falhas de captura0. Não há resultado de consumo pós-captcha; não atribuir a
  falha antiga ao contexto, nem declarar nova recusa/correção/autonomia. VNC não registrou conexão
  de cliente no período; a disponibilidade informada no chat não substitui essa medição.
- VNC/regras temporárias encerrados ao fim da janela; só a aba desta intenção foi fechada21h01,
  identificada pelaURL exata guardada no envelope cifrado. Chrome/perfil/abas anteriores preservados.
  Contexto e reserva`transacao-nova-20261105-2055` consumidos, **não reexecutar nem reusar token**.
- HTML final contémERL0010000, mas presença emHTML não comprova exibição; o loop não registrou
  erro visível como término. Não chamar isso de repetição doERL0000900 apóscaptcha, pois não houvePOST.

### Preparação da próxima janela — sem nova navegação executada

Código `src/sefaz-sp/transacao-nova.mjs`, `ferramentas/sefaz-sp-transacao-nova.mjs` e teste
`testes/sefaz-sp-transacao-nova.test.mjs`, relativos a`docker/rpa/`. Agora a ferramenta espera
**conexãoTCP VNC efetivamente estabelecida antes de reservar/criar a transação**, até120s dentro
da janela útil; listener aberto/disponibilidade no chat não bastam. Não presume que TCP comprove
senha aceita ou ação humana concluída. Evita abrir/aguardar contexto enquanto o operador conecta.
Puppeteer ignora alvos antigos só na conexão inicial e captura todos os novos depois, sem tocar
perfil nem reiniciar navegador. Snapshot CSRF/cookies atualizado imediatamente antes do únicoPOST;
metadados de cookies entre camadas guardam atributos/bloqueios/hash, jamais valor bruto no resumo.
ExtraInfo antecipado é aguardado para correlação. Redirects e tempos ficam cifrados; não se altera
CSRF/token/operação nativos. Sem senha/2FA/consentimento automatizados ou solver.

Release preparada`<base>/release-transacao-20261105-2105`, manifesto
`ef999b4540e61d8ea888be9a0f9f8a4bbd95e54624d10e510449615a6f2c9737`.
Testada localmente, **não executada na origem**; difere da2058 que produziu a captura real.
Próximo ato requer janela útil06h–21h e operadorVNC conectado, prefixo/reserva novos, mesma
identificaçãoCPF nativa para comparar a etapa antiga. Uma confirmação nova; se avançar e certificado
for oferecido, umA1 nativo e conferênciaSIDEB sememissão. Se novo desafio/erro/2FA aparecer,
interromper e diagnosticar antes de repetir. Não presumir causa nem pedir login para mero restabelecimento.

Provas: `assets-privados/sefaz-sp-transacao-nova-20261105-2055`,224artefatos, manifestoSHA256
`c6d920ea35488e17adf43f4d3c36380a7d9c0fae6e1a59ab88a8fe734ebbbabb`.
16testesNode/3arquivos passaram.0POSTidentificação/0confirmaçãohCaptcha/0certificado/0emissão/
0solver/gasto externoR$0. PerfisSP/PE e gates públicosfechados/abertura conjunta preservados.

Log05/11,21h05 — suporte retirado; entrada preparada terminou porjanela semsubmissão, hipótese
pós-captcha permanece aberta. Conexão local corrigida e gate de presençaVNC preparado/testado,
sem nova emissão/solver; SE segue somente aguardando a observação06h10.

## 05/11,20h23 — entrada oficial nova capturada até login, sem erro inicial

**Experimento executado** no mesmo Chrome66/início107420886/perfil dedicado preservado:
rede habilitada **antes** da única navegação paraEmitirECND, aba nova exclusiva. Captura cifrada
de pedidos, redirects/Location/método seguinte, ExtraInfo/cookies porhash, Date/expiração e DOMfinal.
Sem preencher CPF/senha, clicar login, confirmar captcha, reutilizar token ou enviar certificado.

| Cadeia de documentos medida | HTTP |
|---|---|
| SIDEB/EmitirECND |302|
| Identity estadual: LoginPortalSSO→Account/Login→LoginSSO→LoginSSO |302 em cada etapa|
| idp.sp.gov.br: openid-connect/auth→broker/govbr/login |303 em ambas|
| gov.br/authorize: documento e reentrada |200→302|
| gov.br/login |200|

Fim **20:23:36.531BRT**, DOMlogin semERL, authorization_id **diferente** do contexto recusado
17h40/17h48,0falhas de captura/0bloqueios locais. Aba criada foi fechada; abas antigas e perfil
permanecem. Isso refuta “toda entrada nesse perfil já chega emerro”, **não** resolve a recusa após
captcha nem prova autenticação, renovação ou autonomia. Cadeia medida é da entrada atélogin;
não há nova cadeiaPOSTcaptcha nesta rodada. Não inferir que400antigo foi diretamente noPOST.

**Hipótese refinada:** reutilizar o contexto já recusado pode ter contribuído para17h48. Entrada
nova normal é compatível com essa hipótese; confirmação apóscaptcha em novo contexto ainda falta.
Alternativas (vínculo token/CSRF/cookies/política interna) não foram eliminadas. Próximo teste só
se necessário: nova entrada oficial, captura desde o início, contexto semerro, uma confirmação
humana delimitada com instrumento pronto; comparar primeira resposta/continuidade pareada, parar
no primeiro erro/2FA/consentimento. Não reusar a aba/token antigo, não comprar token nem pedir
login apenas para restabelecer sessão. Não foi solicitado VNC nesta rodada.

Código/testes: `docker/rpa/src/sefaz-sp/entrada-diagnostica.mjs`, ferramenta
`ferramentas/sefaz-sp-capturar-entrada.mjs`, teste homônimo em`testes/`; estes dois paths relativos
partem de`docker/rpa/`. Release`<base>/release-entrada-20261105-2025`, manifesto
`3f4da9783eaa9a356edb2e7102a80645550d7733d99368f4e0682c42789ca79f`.
Reserva`entrada-completa-20261105-2025` consumida, não reexecutar. Captura não altera monitor/
executor/gates; monitor continua sem prova atual de conteúdoSIDEB autenticado.

### Histórico: texto sanitizado não enviado; suporte retirado da frente

> **Assunto: ERL0000900 após hCaptcha aprovado no acesso ao SIDEB.** Em05/11/2026,17h48:23–24BRT,
> no sso.acesso.gov.br/login, uma confirmação humana hCaptcha retornou200/pass:true. O formulário
> nativo enter-account-id enviou imediatamente o mesmo token, com identidade eCSRF presentes;
> a cadeia terminou400/ERL0000900, antes de senha, certificado e retornoSIDEB. O contexto já
> exibia o erro17h40. Faltam redirects intermediários, cookies enviados e pareamentoCSRF da
> captura antiga. Nova entrada oficial20h23, no mesmo Chrome/perfil, percorreu SIDEB→SSOestadual→
> idp.sp.gov.br→gov.br e chegou a login200, contexto novo e semERL, sem confirmarcaptcha.
> **Quais condições produzem ERL0000900 após aprovação do hCaptcha? Um contexto previamente
> recusado pode invalidar nova confirmação? Quais metadados não sensíveis e regras de validade/
> vínculo sessão/CSRF/transação devem ser conferidos para distinguir essas causas?**

Texto integral em`sp/suporte-para-revisao.txt` no pacote abaixo; sem CPF/CNPJ, tokens, cookies,
CSRF/identificadoresOAuth, senha ou certificado. Canal oficial:
[Atendimento gov.br](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br),
**“Falar com Atendente”**; botão não acionado e mensagem não enviada. Não há causa oficial recebida.

Provas: `assets-privados/sefaz-sp-entrada-se-job-20261105-2035`,225artefatos, manifestoSHA256
`fa3aeb5bf3104a048bc6fc8f04a98cf97d7bbb5dd2e30a9e9bf0121d7b9a877a`.
38testesNode/10arquivos (36SE+2SP) passaram. Nenhuma emissão nova, solver, proxy ou gasto externo.
Gates públicos fechados, abertura conjunta, perfisSP/PE e demais pendências preservados.

Log05/11,20h35 — entrada oficial completa atélogin200/contexto novo semERL; consumo pós-captcha
ainda pendente, diagnóstico atualizado para revisão e não enviado, sem emitir/login humano/solver.

## 05/11,19h03 — primeira falha disponível e diagnóstico para revisão

A sequência cifrada17h46–17h48 foi reordenada sem novo acesso. **Estado falho anterior confirmado:
17:40:34.235BRT**, snapshot já registravaERL0000900/“Captcha inválido. Tente novamente.”
O mesmo authorization_id chegou à confirmação17h48; o erro não surgiu pela primeira vez na captura.
Dentro da observação passiva, hCaptcha aprovou e a **primeira resposta falha gravada** é a final400
às17:48:24.107. Não há `redirectResponse`/ExtraInfo intermediários: não é possível descobrir
retroativamente uma resposta anterior não registrada ou atribuir400 diretamente aoPOST.
Horários de gravação do corpo podem suceder eventos do pedido seguinte; não inferir causalidade
pela ordem de gravação dos arquivos. Falha continua antes de certificado/autenticação/retornoSIDEB.

**Hipótese verificável, não conclusão:** transação de identificação já recusada pode não aceitar
nova confirmação no mesmo contexto. Experimento discriminante preparado: iniciar **uma nova
transação pelo fluxo oficial** no mesmo perfil, capturar entrada/redirects/DOM antes de uma ação,
comparar CSRF/cookies/client/authorization entre DOM ePOST por hashes cifrados, registrar primeira
resposta e método. Se a transação já começar emerro, não consumir captcha. Se começar normal,
uma confirmação delimitada e parar no primeiro erro/2FA/consentimento; zero emissão/solver.
Comparar novo contexto com o recusado e primeira resposta da cadeia distingue reutilização de
contexto de outra recusa; um eventual sucesso único não comprova autonomia. Nenhum login/captcha
novo foi solicitado/executado nesta rodada, nem há orçamento pagoSP novo.

### Diagnóstico sanitizado — pronto para revisão, não enviado

> SIDEB/EmitirECND encaminha à identificação em sso.acesso.gov.br/login. Em05/11,17h48:23–24BRT,
> confirmação humana hCaptcha recebeu200/pass:true; o formulário nativo enter-account-id enviou
> imediatamente o mesmo token. A cadeia terminou400/ERL0000900 antes de senha, certificado e
> retornoSIDEB. O contexto já exibia o erro17h40. Cookies enviados, CSRF pareado e redirects
> imediatos não foram preservados; causa interna desconhecida. Solicita-se esclarecer as condições
> desse código, validade/vínculo da transação e metadados não sensíveis necessários para correlação.

Versão integral para revisão: `sp/diagnostico-para-revisao.txt` no pacote abaixo. Sem CPF/CNPJ,
tokens, cookies, CSRF, identificadores OAuth, PFX ou senha. Identificadores dinâmicos do caminho
hCaptcha foram removidos do resumo derivado antes de selar o pacote; capturas originais seguem cifradas.

**Canal oficial conferido nesta rodada:** [Atendimento gov.br](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br),
botão **“Falar com Atendente”**. Botão não acionado e nenhuma mensagem enviada. Não há diagnóstico
oficial recebido nem explicação específicaERL0000900 nas páginas já consultadas. Revisão/autorização
de envio são etapas separadas; não atribuir a detecção de automação, IP, TTL ou certificado.

Enquanto isso SE avançou na recuperação após reinício; SP permanece bloqueado para autonomia,
monitor com admissãofalse, perfis/Chrome preservados. Não tratar captura/testes como resolução.

Evidências: `assets-privados/sefaz-se-reinicio-sp-cadeia-20261105-1920`,126artefatos, manifestoSHA256
`60614f53b86cc41f89358ff79539209c1af038908853749870eb7af54a998ef9`.
31testesNode/8arquivos na release final passaram. Zero emissão nova/solver/gasto externo.
Gates públicos fechados/abertura conjunta, semfallbackpago; perfis SP/PE e demais pendências preservados.

Log05/11,19h15 — cadeia auditada: erro já existia17h40; primeira resposta falha registrada na
observação é400final17h48. Hipótese de contexto inválido e canal oficial apresentados, sem novo login/envio.

## Auditoria 05/11,18h45 — etapa identificada; causa do HTTP400 ainda aberta

**Retificação da atribuição HTTP abaixo:** a captura17h48 guardou a resposta final da cadeia,
mas não os redirecionamentos imediatos. Portanto, a cadeia após o POST terminou em400;
não está comprovado que o próprio POST recebeu400 em vez de um GET redirecionado.
O formulário era `enter-account-id`: identificação por CPF **antes do envio do certificado,
da autenticação concluída e do retorno ao SIDEB**. Não foi uma recusa mTLS do e-CNPJ.

A auditoria dos checkpoints cifrados confirmou destino HTTPS, `client_id`/`authorization_id`
únicos, iguais à página17h40, e action do formulário igual ao destino enviado. O contexto já
existia havia ao menos7min49,467s; o prazo aceito pelo servidor não foi capturado. Token do
widget aprovado/pareado, validade anunciada120s e envio imediato; não há evidência de token
simplesmente ausente ou de expiração por espera após sua emissão. Oito cookies, incluindo o
de sessão gov.br, persistiram entre capturas anteriores; isso **não prova quais cookies foram
enviados17h48 nem sua validade no servidor**. CSRF estava presente, mas seu valor fora descartado:
comparação com DOM é impossível retroativamente. Date do servidor e redirects não foram salvos.
Relógio local conferido com NTP sincronizado; não determina o relógio do servidor naquela hora.

As leituras autenticadas03/11,19h51/19h56 mostram formulário/Sair reais no SIDEB. São posteriores
ao login, sem uma cadeia hCaptcha→gov.br comparável: não isolam a causa atual. Último autenticado
20:17:04.799 e primeiro login20:22:07.260 delimitam perda, sem provar TTL, inatividade ou renovação.

Consultadas por GET público as orientações oficiais de [navegador](https://acesso.gov.br/faq/_perguntasdafaq/navegador.html),
[autenticação/certificado](https://acesso.gov.br/faq/_perguntasdafaq/autenticacao.html),
[problemas com certificado](https://acesso.gov.br/faq/_perguntasdafaq/problemanacontadeacessocomertificadodogital.html)
e [erro403](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br/duvidas-na-conta-gov.br/erro-403-ao-fazer-o-login).
Nenhuma dessas páginas explica especificamente ERL0000900/HTTP400. Orientações genéricas de
limpeza/reinício ou VPN/IP para403 não diagnosticam este400 e não foram aplicadas. Automação,
IP, CSRF inválido e contexto vencido continuam hipóteses, sem causa atribuída.

`sp/diagnostico-suporte-govbr.txt` no pacote abaixo é rascunho sanitizado **não enviado**:
domínio/etapa/horários/códigos e perguntas sobre validade do contexto e contrato oficial e-CNPJ;
sem identidade, cookies, tokens, CSRF ou identificadores OAuth. Envio depende de autorização.

### Próxima captura preparada, sem nova tentativa

Código/testes `docker/rpa/src/sefaz-sp/diagnostico-captcha.mjs`, ferramenta homônima em
`ferramentas/` e teste em `testes/`: snapshot de sessão/CSRF por hash, metadados de cookies
associados/bloqueados, Origin/Referer, Date/expiração e cadeia de redirects/método final.
Distingue desconhecido de ausente/divergente; valores secretos não são registrados em claro.
**Preparado/testado, não publicado nem executado no SP nesta rodada.** Prefixo/reserva antigos
consumidos permanecem intactos: não executar o comando antigo de novo.

Experimento futuro, somente com hipótese discriminante: transação oficial recém-iniciada,
mesmo perfil, observação passiva antes da ação, uma única confirmação delimitada, zero emissão.
Distinguir continuidade DOM→POST e recusa inicial de recusa após redirect. Sucesso diagnóstico:
headers/cookies/CSRF pareados, redirect e resposta atribuídos, ou falta explicitamente registrada;
interromper em erro, 2FA/consentimento ou captura incompleta, sem retry/solver automático.
Ainda não solicitado login/captcha nem autorizado novo gasto SP. Não prova por si só autonomia.

Dedicado `oficialdata-rpa-sp-autonomia-1`, base `/estado/sefaz-sp/autonomia-20261105-2`, Chrome
66/início107420886/perfil persistente preservados. Monitor release1747/timer240s continua com
admissãofalse/AGUARDANDO_LOGIN_COMPROVADO; não renova autenticação nem comprova servidor válido.
Supervisor mede processo/Xvfb, não sessão; não foi reiniciado. HumanoSP2193895/80983903 e
PE1943430/73636973 mantidos, sem compartilhamento de perfil. Autonomia após expiração/noite/
reinício e alternativa oficial e-CNPJ aceita pelo SIDEB continuam pendentes. Nenhum VNC aberto.

Provas: `assets-privados/sefaz-sp-auditoria-se-recuperacao-20261105-1840`, 78 artefatos, manifesto SHA256
`6c565289a9036dcc205e97211d37018da9676f4db65939d0f84829e2b7c592c1`.
100 testes Node em 23 arquivos passaram; regressões locais não medem capacidade da origem.
Zero emissão nova, solver ou gasto externo nesta rodada. Gates públicos fechados, abertura
conjunta, perfis SP/PE e pendências das demais UFs preservados; sem fallback pago.

Log05/11,18h50 — auditoria delimitou a falha antes do certificado, corrigiu a atribuição do400,
preparou captura discriminante e rascunho de suporte; sem repetir captcha/login ou emitir.

## Diagnóstico de 05/11,17h48 — imagens aprovadas, token recusado pelo gov.br

O usuário relatou **ERL0000900 após confirmar as imagens**. Inspeção da aba preservada:
`sso.acesso.gov.br/login`, “Captcha inválido. Tente novamente. (ERL0000900)”, antes de qualquer
autenticação SIDEB comprovada. Sem refresh, limpeza de cookies ou reinício do Chrome.

Uma confirmação humana delimitada foi observada por CDP **passivo, sem interceptar pedidos**:

| Etapa | Resultado medido em Brasília |
|---|---|
| hCaptcha/checkcaptcha,17:48:23 | HTTP200, `pass:true`, token emitido, validade anunciada120s |
| POST gov.br/login,17:48:23–24 | Operação `enter-account-id`, identidade e CSRF presentes, token1530caracteres **igual ao emitido pelo widget**, comparado internamente por hash. Envio imediato |
| Retorno gov.br | HTTP400. DOM visívelERL0000900; o HTML de resposta contém tambémERL0010000, sem prova de que esse segundo código foi exibido ao usuário |
| Captura | Zero falhas; resultado `GOVBR_RECUSOU_TOKEN_PAREADO_DO_HCAPTCHA`. Nenhum clique/navegação automático, solver, emissão ou gasto externo |

**Conclusão limitada:** as imagens foram aprovadas; não é hipótese de simples erro de leitura
do usuário ou ausência de token nessa tentativa. A recusa ocorreu no consumo pelo gov.br.
CSRF/identidade presentes não comprovam sua validade semântica; motivo interno, vínculo do
token ao contexto, política do cliente/navegador e estado da transação continuam desconhecidos.
Não atribuir automaticamente a IP, portaCDP, conta, expiração ou certificado. A transação desta
tentativa tinha `authorization_id` diferente da aba de17h18; comparar perfis de outros serviços
não isola a causa deste clienteSIDEB. Não comprar outra resolução nem pedir repetições cegas.

O observador `sefaz-sp-diagnostico-captcha.mjs` e o contrato/testes em
`src/sefaz-sp/diagnostico-captcha.mjs` registram apenas nomes/presença de campos do POSTgov.br;
CPF/senha/CSRF/token em claro são descartados antes da persistência. Respostas hCaptcha ficam
cifradas; o resumo omite hashes/identificadores. A reserva `diagnostico-captcha-20261105-1750`
foi consumida e não deve ser reexecutada. VNC5912 temporário encerrado; nenhum login novo pedido.

### Monitor corrigido e próximo bloqueio

O monitor1716 teve timeout17h31 e deixou um executor/trava ocupados até o processo terminar;
a inicialização Puppeteer também ficou presa. CDP direto leu o DOM imediatamente. Corrigido
o monitor para anexar **somente as páginas principais**, com comandos limitados, sem aguardar
iframes hCaptcha. A unidade agora impõe `timeout` **dentro** do container, encerrando o grupo
do executor antes do timeoutsystemd; teste local confirmou liberação doflock após queda.
Nunca fecha o Chrome. Uma primeira montagem1745 faltou `ato.mjs`; preservada como falha,
substituída por release completa1747, importação/manifesta conferidos antes da ativação.

Release monitor `release-monitor-20261105-1747`, manifesto
`b1c32c40e0cfd464668f5bffbfd43f6fcc6a9361ca679d6b925eb2f392ff0a39`;
captura separada `release-passivo-20261105-1750`, manifesto
`abf1f525228f3d79638f46004f997e63e3dbe8a12e7b8b90d27fd6b6f115cea7`.
Timer240s retomado após a captura. Rodadas17h42/17h48/17h52/17h55 terminaram sem bloqueio:
`LOGIN_GOVBR_RECUSADO`, ERL0000900, admissãofalse, servidor_confirmadofalse e **nenhuma navegação
de origem iniciada pelo monitor**. Isso não é sessão mantida, recuperação ou alerta externo.

Próximo passo SP: conferir o contrato do consumo do token e contexto gov.br pelos artefatos
existentes; propor nova experiência somente se distinguir uma hipótese concreta, sem repetir
o desafio já aprovado. Se o contrato local conferir e a recusa depender do órgão, registrar
para diagnóstico oficial domínio, horário17:48:23–24, HTTP400 e ERL0000900, sem enviar tokens,
cookies ou identificadores OAuth. Nenhuma mensagem externa foi enviada. ReentradaA1, aceitação
SIDEB e recuperação após expiração/noite/reinício continuam pendentes, sem concluir inviabilidade.

Durante esta sessão entrou `42fed225`, com `govbr-relogar-certificado.mjs`/CDP consentido.
Foi lido, não executado: atende somente jucees/jucese/mte e permite até6tarefas sob autorização
própria; **não implementa SIDEB nem cria limite pagoSP**. Não copiar suas conclusões deTTL
ou critérios de sucesso de outros clientes paraSP. Sua infraestrutura pode ser avaliada numa
experiência específica posterior, preservando perfil atual e2FA, com contrato e limitesSP próprios.

Enquanto isso, [SE](../sefaz-se/README.md) mediu401 com credencial vencida no report719570;
recuperação A1 preparada, mas parou antes do novo GET por ausência do POST de contexto.
Job721856/API21 anterior continua comprovado.96Node/23arquivos passaram; testes locais não
substituem essa pendência funcional. Perfis SP66/107420886, humanoSP2193895/80983903 e
PE1943430/73636973 conferidos e preservados. Gates fechados, sem fallback ou mudanças comerciais.

Provas: `assets-privados/sefaz-sp-erl-se-report-20261105-1750`,54artefatos, manifestoSHA256
`822b0f1d37072d2172d5d942e1bf821ef2cbd5e7a32ce4a0db37c82698218a1b`.
Log05/11,17h58 — recusa gov.br pareada comprovada, monitor destravado sem reiniciar Chrome;
zero nova emissão/solver/gasto, causa da recusa e autonomia SP ainda abertas.

## Direção autorizada 05/11,17h01 — login humano inicial e monitor persistente

Após a etapa visual sem conclusão, Felipe autorizou **login humano completo**, priorizando
manter e monitorar a sessão. Isso substitui a restrição “somente resolver captcha” para esta
intervenção, sem autorizar emissão ou abertura comercial. Não prometer sessão eterna nem
chamar login humano inicial de recuperação autônoma após expiração/noite/reinício.

O modoVNC foi executado com operador conectado; a confirmação das imagens revelou outro
preflight nativo, `/checkcaptcha/{chave}/{identificador}`, em`api.hcaptcha.com` e`hcaptcha.com`,
mesma origemnewassets/POST/content-type. O guarda ainda o abortava: as confirmações não
chegaram ao serviço. Corrigido/testado no código; **não é recusa do certificado**. A tentativa
foi encerrada peloPID/início/argv conferidos, sem reservaPOSTA1, mantendo a aba/Chrome.
`certificado-vnc-20261105-interrupcao.json` registra a troca de fluxo; ausência de resultado
terminal desse processo não libera replay. Semsolver/gasto/emissãoSP em toda a rodada.

`sefaz-sp-login-humano.mjs` observa a aba existente sobexecutor.lock, preservando o fluxo
normal de autenticação no navegador e bloqueando emissão/downloadSIDEB. Não preenche CPF,
senha ou2FA. Após o formulário/Sair, exige outra leitura nova do servidor antes de registrar
`LOGIN_HUMANO_E_SERVIDOR_CONFIRMADOS`. Release`release-login-humano-20261105-1703`, manifesto
`857c7a2dd3999c8b7ea3a7ae72cb5cc4af1a55730aa6fd035da9cefae06410da`.
Até17h10, login/servidor **ainda não comprovados**; VNC restrito reaberto por15min, sem nova
credencial em documentação. Intervenção completa não depende mais da automaçãoA1 experimental.

- [x] Timer persistente`oficialdata-sp-monitor-dedicado.timer` habilitado/ativo, cadência240s;
  unidades reproduzíveis em`docker/rpa/infra/`, sem reiniciar3018/PE/Chrome/container.
- [x] Release atual`release-monitor-20261105-1716`, manifesto
  `8062411c296b05c5005ec765f74a913c92b943e316984df52b968e7de2045590`.
  Antes da prova de login, registra`AGUARDANDO_LOGIN_COMPROVADO`/admissãofalse/**zero rede**.
  Depois usa GET autenticado, uma reentrada regular se necessária, sem clicar login/emissão.
  Se o humano concluir depois do observador, o monitor reconhece formulário/Sair na aba
  existente apenas para liberar o GET de conferência; DOM sozinho continua sem admissão.
- [x] Falha/login/indeterminado pausa a manutenção; não há loop de reautenticação. Fora da
  janela útil06h–21hBRT aguarda sem rede. Indicador de admissão exige servidor/formulário/Sair,
  leitura com no máximo360s, janela e relógio válidos; cookie/processo/HTTP200 isolados falham.
- [ ] Conferir primeira leitura autenticada do monitor após o login e duração real. O estado
  fica no dedicado`<base>/monitor/estado.json`; consultar por`--estado`, que recalcula a idade.
  Não tomar o booleano salvo como gate eterno. Não está integrado como admissão do3018 nem
  como alerta externo: gates públicos permanecemfalse e a integração funcional segue pendente.
- [ ] Se a origem impuser expiração/relogin, medir a causa e o mecanismo oficial de renovação;
  GET periódico não garante que o teto seja renovável. Antigo mantenedor segue pausado.

Log05/11,17h10 — autorização humana incorporada, captcha experimental interrompido, observação
do login e monitor persistente publicados; sessão válida e manutenção funcional ainda aguardam
prova. SE721856/API21 integral permanece concluído no escopo nominal do[órgão](../sefaz-se/README.md).

Atualização17h16 —86testesNode/21arquivos passaram, incluindo monitor/falha/frescor; timer
habilitado/ativo continua aguardandologin/zero rede. VNC estendido por15min com fechamento
identificado agendado, sem matar Chrome nem desconectar para renovar o tempo.

Fecho17h19 — observador encerrou às17:18:30.611BRT como`LOGIN_HUMANO_NAO_CONCLUIDO`,
zero falhas de captura/nenhuma emissão. Monitor1716 conferido por execução real: aguardandologin,
admissãofalse/zero rede; pode reconhecer login posterior pela aba existente e confirmar porGET.
ConexãoCDP dinâmica validada sem origem. Não declarar sessãoSP viva; oVNC permanece restrito
até o fechamento agendado desta intervenção. Provas e integridade final no[ledger](smokes.md).

## Continuação 05/11,16h38–16h53 BRT — preflight corrigido; aceitação do A1 ainda pendente

Este é o ponto de retomada atual; a fotografia16h30 abaixo permanece histórica. HEAD de partida
`ed1d9441`, sem alteração posterior nos caminhosSP. Mesmo Chrome66/início107420886/perfil
`autonomia-20261105-2`, SP/PE humanos preservados. O perfilPE correto termina em
`/estado/chromes/sefaz-humano-20261101-2/perfil` (a fotografia anterior omitia o último segmento).

- [x] Captura pareada `request/response/requestfailed` e CDP, DOM/iframes/imagem cifrados;
  resumo distingue aborto local de falha sem aborto local, sem URLs/cookies/tokens.
- [x] Nova reserva `certificado-rede-20261105`: uma entrada/clique, zeroPOSTA1/emissão/solver.
  Imagens reais foram capturadas. O guarda abortou **OPTIONS** nativo em
  `api.hcaptcha.com/getcaptcha/{chave pública}`, origem`https://newassets.hcaptcha.com`,
  `access-control-request-method:POST`, `access-control-request-headers:content-type`.
  Isso prova um bloqueio local nesta tentativa; não estabelece sozinho a causa de15h34.
- [x] Correção restrita desse preflight testada e publicada em release imutável separada.
  Reserva `certificado-preflight-20261105`: preflight/respostas do widget200, imagens200,
  **zero abortos locais**, zero falhas de captura; encerrou novamente em recusa sem imagem,
  semPOSTA1/emissão/solver. Não atribuir a recusa final à rede nem chamar imagem transitória
  de autenticação. Nenhuma resolução visual ou conexãoVNC registrada até16h53.
- [ ] Resolução visual diagnóstica com operador já conectado, para medir aceitaçãoe-CNPJ,
  retornoSSO/SIDEB e eventual2FA/consentimento. Modo`--desafio-vnc-20261105` preparado com
  prefixo próprio, três resultados anteriores e prova da tentativa preflight; **não executado**.
  Não repetir os modos já consumidos. VNC disponibilizado por15min com IP atual informado;
  senha/IP/regras não são memória duradoura nem autorização para reabertura automática.
- [ ] Autenticação/reentrada após expiração/noite/reinício, emissão separada porjob/API e
  monitor de admissão continuam pendentes; não agendar sonda noturna sem sessão inicial válida.

Releases novas no mesmo diretóriobase: `release-captura-20261105-1645`, manifesto
`0dc3b46bb6eb9886c28667bf791136aa12b72b265f8004aee75288cc0e9edfad`, e
`release-preflight-20261105-1645`, manifesto
`c86ced5d81c7f1fb58a6cb6dfbd8ab3a869999930c2147f98b65c28a9f8dca06`.
Release anterior preservada. A segunda já corrige a conversãoUint8Array→PNG; a primeira imagem
foi recuperada offline da captura cifrada, sem navegar novamente. Código final no repositório
inclui o modoVNC ainda não publicado/executado. Guarda não altera OAuth/captcha/CSRF nem2FA.

Enquanto aguardava intervençãoSP, [SE](../sefaz-se/README.md) concluiu nova intenção integral
job/A1/emissão721856/API21, sem humano/solver, e replay local em processo novo.83testesNode
em20arquivos passaram. Evidências desta rodada em
`assets-privados/sefaz-sp-captura-se-job-20261105-1640`; detalhes/custos no[ledger](smokes.md).
Gates públicos reconferidosfalse, semfallbackpago. Log05/11,16h53 — diagnóstico executado,
preflight corrigido e comprovado; SP ainda antes do certificado, SE job integral positivo.

## Retomada SP — fotografia conferida em 05/11/2026,16h30 BRT

Esta seção é a base histórica da continuação acima. Preparação documental,
sem nova navegação na origem, login, captcha, emissão ou gasto. Base técnica: `878b5894`.

### Objetivo e critério de conclusão

Substituir o serviço estadual atual com **emissão sem login humano recorrente**, recuperação
automática após expiração, noite sem uso e reinício do executor. Respeitar a janela publicada/
medida do SIDEB: dias úteis,06h–21h de Brasília; fora dela, aguardar, sem atribuir indisponibilidade
a falha de autenticação. Não presumir como a InfoSimples opera nem alterar escopo do documento.

Conclusão exige pedidos reais em momentos separados, original/identidade/escopo/datas e entrega
privada pela API; recuperação após expiração e reinício; fila, isolamento, checkpoint e proteção
contra reemissão; monitor que recuse admissão quando a sessão estiver inválida. Chrome persistente,
HTTP200, cookies presentes e sucesso logo após VNC não encerram esse requisito. Não emitir para
manter sessão viva. Gates públicos fechados e abertura conjunta preservados, sem fallback pago.

### Infraestrutura atual — conferida, sem reiniciar

| Peça | Estado verificado e limite |
|---|---|
| Executor dedicado | `oficialdata-rpa-sp-autonomia-1`, running/healthy, restart `unless-stopped`,1GiB/384PIDs, sem portas publicadas. Imagem `sha256:e299b0931a2e0b2ea30b84a2be37fc92cd5397b80e8f161939c8a461666dd79d` |
| Estado persistente | Host `/var/www/html/assets-privados/rpa-sp-autonomia-20261105` → `/estado`; base ativa `/estado/sefaz-sp/autonomia-20261105-2`, modo0700 |
| Chrome dedicado | PID66/início107420886, perfil `/estado/sefaz-sp/autonomia-20261105-2/perfil`, CDP loopback/porta dinâmica de `DevToolsActivePort`; mesmo processo conferido. Xvfb próprio PID63/início107420844/display`:108` |
| Supervisor | PID1 `node /app/ferramentas/sefaz-fiscal-supervisor.mjs`; healthcheck confere Xvfb`:99`/processo, **não** o login SIDEB nem a operação do Chrome`:108` |
| Persistência/segurança | Perfil exclusivo, nenhuma cópia do humano. A1 próprio `/run/certificado/empresa.pfx` em mount somente leitura; senha/token apenas no ambiente seguro. Não exportar chave, cookies ou tokens para evidência sanitizada |
| Limite de manutenção | Template fiscal tem `init:true`, aplicado em SE; SP ativo ainda está sem init. Não recriar SP apenas para igualar o template. Reinício anterior conservou cookie **sintético**; nenhuma recuperação autenticada pósrestart foi comprovada |
| Mantenedor antigo | `oficialdata-sefaz-sp-manter.timer` ativo, mas estado `/estado/sefaz-sp/manter/estado.json` **pausado=true**, `requisicoes_nesta_rodada=0`, `verificacao_rede_em=null`. Não há observação funcional contínua nem renovação atualmente |
| Ponte antiga | `oficialdata-sefaz-estaduais.service`,3018, release `/estado/sefaz-estaduais/releases/16dee0cb-a834f7617ce8`; continua separada do laboratório dedicado e atende também PE |
| Sondas | Timer passivo estadual ativo; processo/arquivo/acesso não provam emissão. Experimento04/11 consumido; experimento dedicado05/11,06h05 executado e unidade transitória coletada. Não reagendar nenhum deles por ausência da unidade |

**Diferença entre código e implantação:** em `base/release`, ferramenta do certificado tem
SHA256 iniciado por `198806e5`, cliente `77857c56`; no repositório `878b5894`, respectivamente
`c4749ab9` e `49ee9cc0`. Portanto a captura dos retornos/bloqueios hCaptcha e a parada por recusa
sem imagem estão **testadas/versionadas, ainda não publicadas nessa release SP**. Telemetria
`rede-manutencao.mjs` (`481680c1`) e sonda dedicada (`f306fb47`) conferem. Publicar uma nova
release imutável antes do próximo experimento; não sobrescrever a release que produziu as provas.

### Última autenticação, noite sem uso e tentativas oficiais

| Quando/fluxo | Fato comprovado | O que permanece hipótese ou falta |
|---|---|---|
| 03/11,19h19→20h17 | Recuperação após intervenção humana;13leituras autenticadas de19:25:50.596 a20:17:04.799, **último sucesso servidor comprovado em03/11,20:17:04.799 BRT**. Formulário/Sair e conteúdo autenticado, não apenas200 | Não foi reautenticação automática; a duração observada não prova TTL |
| 03/11,20:22:07.260 | Primeira chegada ao login; FedAuth preservado, mesmos processos, cadência máxima308s. Leituras seguintes pausadas | Perda delimitada em20h17–20h22;51min14,203s observados não são TTL. Teto fixo, inatividade, renovação não acionada, SSO ou guarda auxiliar não foram discriminados naquele instante |
| Noite03→04/11,06h05 | Uma reentrada regular enviou cookiesSIDEB/SSO, zero bloqueios, terminou no login gov.br200; formulário/Sair falsos. Resultado `/estado/sefaz-sp/experimento-20261104/resultado.json`,06:05:12.869 BRT | **Recuperação silenciosa falhou**. SSO ainda válido não demonstrado; não prova perda do jar, TTL ou obrigação universal de login humano periódico |
| 05/11,06h05 | Uma entrada no **perfil novo sem autenticação SIDEB anterior**; journal06:05:00→06:05:07, resultado `diagnostico-resultado.json`09:05:07.716Z. SIDEB302→Identity302→IDP-SP303→gov.br/login200, zero bloqueios | Mede entrada, não outra noite de uma sessão autenticada. `wfresh=0`, `max_age=3600` noIDP-SP, `prompt` vazio; nenhum grant/refresh observado. Parâmetros de autenticação não são TTL doSIDEB |
| 05/11,15h17 | Primeira execução e-CNPJ parou em `LOGIN_NATIVO_NAO_ENCONTRADO`,0POST. EsperaDOM corrigida e retomada separada somente com prova anterior de não envio | Não foi recusa do certificado: ele não chegou a ser enviado |
| 05/11,15h25–15h46 | Clique nativo “Seu certificado digital” abriu **hCaptcha gov.br antes do mTLS**. Inspeção15h34: “Por favor, tentar novamente”,0canvas/0ladrilhos. Espera visual encerrou com0POSTcertificado/0emissão/0solver | Causa da recusa desconhecida; ResourceTimingHTTP0/bytes0 não prova falha de rede. Ainda não sabemos se e-CNPJ autentica o representante neste clienteSIDEB ou exige2FA/consentimento |

Erros20/500 anteriores e relatos de dispensa de2FA permanecem evidências das respectivas
tentativas; não atribuir a causa a “confiar no navegador” sem captura. A1 jurídico é modalidade
oficial a testar; não voltar à premissa de que e-CPF seria pré-requisito já demonstrado. Aceitação
do e-CNPJ, vínculo ao representante, concessão de sessão/refresh e acessoSIDEB seguem abertos.

### Evidências e código — existência e integridade conferidas

Pacotes abaixo em `/var/www/html/assets-privados/`, com manifestos reconferidos integralmente:

- `sefaz-sp-entrada-se-autenticacao-20261105-1515/`:188arquivos, `manifesto.sha256`, hash
  `e8a19bf7c3802b88a758fd1662108af1912bdcc0cc2f0dbe128f14bde9fe2390`.
  Em `sp/`: `diagnostico-{resultado,rede,analise}.json`, `parametros-sanitizados.json`,
  `timer-journal.txt`, três `certificado-*-resultado.json` e `captcha-estado-1538.json`.
  URLs/corpos/cookies do fluxo estão somente nos envelopes `.enc`, não nos resumos sanitizados.
- `sefaz-sp-entrada-se-autenticacao-20261105-1515-verificacao/`:11arquivos, manifesto
  `73314a0c65dae00f9c018a7e593a1c06e3fdcf5f600c7128be0e6bcccf170b7b`;
  código final, gates/perfis e replay local SE pósrestart, separado de autenticação SP.
- `sefaz-sc-job-al-rr-20261104/sp/experimento/{resultado,reserva}.json`: prova da manhã04/11;
  manifesto `SHA256SUMS` do pacote completo conferiu133arquivos.
- `sefaz-sp-manter-20261103/`, `sefaz-estaduais-observacao1955-20261103/` e
  `sefaz-ce-api-sp-camadas-20261103/`:12/72/110arquivos conferidos nos respectivos `SHA256SUMS`.
  Histórico vivo: `/estado/sefaz-sp/manter/{estado.json,observacoes.jsonl}` no RPA compartilhado;
  não publicar cookies/CSRF ou confundir atualizações da pausa com novas sondagens da origem.

Código: [dedicado.mjs](../../../docker/rpa/src/sefaz-sp/dedicado.mjs),
[sonda](../../../docker/rpa/src/sefaz-sp/sonda.mjs),
[telemetria](../../../docker/rpa/src/sefaz-sp/rede-manutencao.mjs),
[análise](../../../docker/rpa/src/sefaz-sp/diagnostico-resultado.mjs),
[cliente mTLS](../../../docker/rpa/src/sefaz-sp/certificado-govbr.mjs),
[ferramenta A1](../../../docker/rpa/ferramentas/sefaz-sp-certificado-experimento.mjs),
[sonda dedicada](../../../docker/rpa/ferramentas/sefaz-sp-diagnostico-dedicado.mjs),
[supervisor](../../../docker/rpa/ferramentas/sefaz-fiscal-supervisor.mjs) e
[compose fiscal](../../../docker/rpa/infra/compose.sefaz-fiscal.yml).

Testes relevantes em `docker/rpa/testes/`: `sefaz-sp-{certificado-govbr,rede-manutencao,dedicado,
diagnostico-dedicado,diagnostico-resultado,experimento}.test.mjs` e
`sefaz-fiscal-supervisor.test.mjs`: **25testes locais passaram nesta conferência**, sem origem.
Exercitam trava/identidade, janela, reserva sem repetição, login200 inválido, mTLS restrito,
recusa semimagem e separação da saúde técnica. Os40Node de `878b5894` eram outro conjunto.

### Autorizações e gastos

Continuam válidas as autorizações da migração para os alvos própria OficialData/F D D,
CNPJ63.112.970/0001-07, e Brasil Salomão,CNPJ44.230.464/0001-60, e para ambiente dedicado,
A1 oficial e experimentos delimitados. **Esta preparação não autoriza nem executa nova emissão.**
Não repetir autorização ampla já dada; respeitar reservas, alvo e limite de cada ato concreto.

SP consumiu0solver/R$0. **Não existe limite nominal de tarefa paga SP concedido até aqui**;
ter uma chave/saldo não cria esse limite. MS/MA, AL, SC e RR conservam seus limites específicos
já consumidos, sem transferência para SP (RR1/1; SC2/2; último loteAL4/4). Não comprar tarefa
sem desafio utilizável, usar solver alternativo, recarregar saldo ou contratar proxy/fallback.
Se houver imagem utilizável, pedir apenas o limite pago específico necessário, com payload,
custo de referência e interrupção preparados; não enviar identidade/A1/cookies/tokens ao solver.

### Próximo experimento concreto — preparar captura, depois uma entrada A1

Hipótese discriminante: a recusa visual ocorreu **antes do certificado**, podendo refletir
pedido auxiliar barrado pelo nosso guarda, falha de transporte/resposta do widget ou desafio
que não carregou. A captura anterior não distingue essas causas; repetir só o clique não resolve.

1. Conferir relógio/janela, PID/início/perfil e ausência de operação ativa. Publicar as correções
   versionadas em nova release SP. Preparar captura `request/response/requestfailed` e eventos
   CDP de falha, distinguindo aborto local do guarda de resposta/rejeição da origem. Capturar
   DOM/iframe/enunciado/imagem somente cifrados; resumo por domínio/etapa/status/código, sem segredos.
2. Adaptar/testar o invocador para **uma reserva nova com prefixo próprio no mesmo perfil**,
   vinculada às três provas anteriores0POST. Os comandos atuais já consumiram reservas
   `certificado`, `certificado-retomada` e `certificado-humano`: **não reexecutá-los, apagar markers
   ou trocar a base para criar outro perfil**. Conferir `certificado-post-unico-reserva.json`
   (ausente nesta fotografia); se surgir ou houver resultado indeterminado, apenas recuperar/
   inspecionar a captura, nunca reenviar o POST. Essa adaptação é trabalho da próxima sessão,
   não uma opçãoCLI já existente nem experimento executado nesta preparação.
3. Limites: uma entrada regular SIDEB, um clique nativo no certificado, no máximo umPOSTmTLS
   nativo após desafio válido, **zero emissão/download e zero tarefa paga**. Parar em até5min
   de diagnóstico sem imagem; não girar captcha ou refazer login em loop. Usar oA1 já provisionado,
   validaçãoTLS ativa, checkpoint antes do POST, sem alterar OAuth/WS-Fed/CSRF/captcha.
4. Se houver desafio estável, primeiro confirmar captura/contrato. Solver aguarda limiteSP
   específico. VNC só se indispensável a esse experimento: pedir **apenas resolver o desafio**
   para medir a aceitação doA1 e a etapa seguinte, sem login/emissão; tempo/IP restritos e captura
   preparados. Uma resolução humana diagnóstica não homologa autonomia de produção.
5. Sucesso desta etapa: resposta oficial ao e-CNPJ capturada, cadeia SSO/SIDEB identificada e,
   se aceito, uma leitura nova do servidor com formulário/Sair, ausência de erro/login e
   inicialização nativaBlazor conferidos. DOM antigo ou HTTP200 isolado não bastam. Recusa
   semimagem, CAPTCHA inválido,403/500,2FA/consentimento, timeout ou retorno indeterminado encerram
   a tentativa com evidência; não repetem POST nem autorizam contornar controles de acesso.

Só após autenticação positiva: observar inatividade sem tráfego de manutenção, uma reentrada
na próxima janela e recuperação após reinício controlado do **executor dedicado**. Instrumentar
antes da espera, registrar SIDEB versus SSO e eventual novoA1; não agendar outra sonda06h05
sem sessão inicial comprovada. Depois, validar pedidos reais separados pelo job/API, sob
autorizações vigentes e checkpoint. Necessidade humana periódica, se medida, impede declarar
autonomia; alternativa oficial institucional/certificado deve ter contrato e evidência próprios.

### Preservar e continuar em paralelo

RPA compartilhado `oficialdata-rpa-1`: SP humano PID2193895/início80983903,
perfil `/estado/chromes/sefaz-sp-isolado-20261102/perfil`, CDP9346; **PE humano PID1943430/
início73636973**, perfil `/estado/chromes/sefaz-humano-20261101-2`. Identidades reconferidas;
verificar novamente antes de qualquer ação. Não reiniciar3018/container compartilhado, limpar
cookies, sobrescrever/copiar perfil vivo ou compartilhar o perfil dedicado entre processos.
Travar o dedicado com `executor.lock`; não apagar lock para forçar posse. VNC anterior fechado;
não reutilizar regras temporárias ou senha em documentação. Nunca matar processo só peloPID.

Se SP depender de intervenção, avançar em[SE](../sefaz-se/README.md): autenticador A1→contexto204→
refresh200→formulário próprio comprovado15h49; composição nominal e nova emissão integral pelo
job/API ainda pendentes. A antigaAPI20 é recuperação de719570/2026, não novo job emissor.
Demais pendências permanecem na[matriz27UFs](../sefaz-estaduais/portais-uf.md): AM/MS/RR noescopo
provado, MS antiga indeterminada, RO sem hipótese para terceiroPOST, PE equivalência parcial
semCRF, AL/SC sem autonomia, AC bloqueado/PR congelado. Preservar CE monitorado e demais provas.

Log05/11,16h30 — retomada consolidada, seis manifestos/526arquivos e25testes locais conferidos;
diferença repositório/releaseSP registrada, perfis/gates preservados. Nenhum novo ato ou handoff.

## Continuação05/11,15h15–15h46 BRT — sonda executada; A1 parou antes do certificado

**06h05 executou:** journal registra início06:05:00 e término06:05:07 com sucesso técnico;
resultado09:05:07.716Z. As unidades transitórias foram coletadas depois; ausência atual no
systemd não significa falta de disparo. Uma entrada no perfil novo chegou ao **login gov.br200**,
zero emissões e bloqueios. Não havia sessão SIDEB autenticada prévia nesse perfil: isso mede
a política de entrada, não expiração de uma sessão existente nem causa da perda20h17→20h22.

Cadeia capturada: SIDEB302 → IdentitySEFAZ302 → IDP-SP303 → broker gov.br303 → authorize/login200.
O pedido WS-Fed contém `wfresh=0`; OIDC IDP-SP contém `max_age=3600`, `prompt` presente **vazio**,
openid semoffline_access. Nenhum grant/refresh/token emitido foi observado. A telemetria agora
preserva promptvazio, sem classificá-lo como loginforçado. `max_age` limita a idade da autenticação
na entrada, conforme [OIDC](https://openid.net/specs/openid-connect-core-1_0.html#AuthRequest),
**não é TTL medido doSIDEB**. `wfresh=0` é pedido de autenticação recente no protocolo
[WS-Fed](https://support.microsoft.com/en-gb/servicing/os/windows-server/2017/01/update-is-available-to-fix-several-issues-after-you-install-security-update-2843638-on-an-ad-fs-serv);
não alterar esses parâmetros nem inferir renovação automática/inviabilidade doportal.

Experimento e-CNPJ: primeira execução15h17 terminou antes dequalquerPOST com
`LOGIN_NATIVO_NAO_ENCONTRADO`. Corrigida espera peloDOMterminal, retomada imutável separada,
somente com prova0POST/nenhuma reserva anterior. O clique nativo “Seu certificado digital”
abriu **hCaptcha no gov.br**, antes domTLS. Uma fase visual delimitada aguardou20min, sem
CPF/senha/2FA/consentimento ou certificado enviado. Às15h34 a inspeção registrou
“Por favor, tentar novamente”, zero canvas/ladrilhos: não havia imagem classificável.
Captura cifrada preservada; causa da recusa **não determinada**. Metadados ResourceTimingHTTP0
oubytes0 de terceiros não estabelecem falha de rede. Fase terminou semPOST/emissão/gasto.
VNC temporário próprio encerrado; perfis humanosSP/PE não foram reiniciados nem copiados.

Há resolvedores existentes, mas nenhuma tarefaSP foi comprada: limites nominais anteriores
de outrasUFs não foram reutilizados. Classificador porimagem só poderá ser testado com imagem
estável/contrato medido e limite específico; não comprar token externo nem atribuir ao solver
uma falha que ocorreu antes dele. Correção preparada/testada: capturar retornos/bloqueios do
widget cifrados e interromper recusa semimagem, em vez de solicitar resolução indefinidamente.
Ela **não foi executada como outro login** nesta rodada.

**Bloqueio concreto:** ainda falta vencer a etapa visual para observar se o e-CNPJ é aceito
pelo clienteSIDEB e se há2FA/consentimento. A aceitação/reautenticação oficial, sessões necessárias,
pedidos separados, expiração/reinício autenticado e monitor de admissão continuam pendentes.
Não pedir login humano para apenas restabelecer o serviço; não declarar autonomia nem limite
oficial definitivo a partir desse captcha. Mantenedor antigo pausado; gates fechados/semfallback.
Provas e custos no[ledger](smokes.md). Log05/11,15h46 — sonda analisada e guarda visual corrigida;
nenhum novo certificado, documento ou consumo de solverSP.

## Continuação05/11,02h44 BRT — sonda ainda futura, e-CNPJ aplicável a investigar

Conferência de relógio/unidade: **06h05 de05/11 ainda não ocorreu**; timeractive, sem início
ou término do serviço. Não houve falha de disparo, resultado a interpretar ou reagendamento.
É a mesma ocorrência reservada, agora no container exclusivo abaixo. O resultado de04/11
continua válido no seu escopo; nenhuma sessão atual foi declarada válida porHTTP200.

**Correção do diagnóstico anterior:** o
[FAQ oficial](https://acesso.gov.br/faq/_perguntasdafaq/autenticacao.html) admite certificados
de pessoas físicas **ou jurídicas** A1/A3. A
[orientação de vínculo](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br/duvidas-na-conta-gov.br/duvidas-na-vinculacao-de-cnpj-no-gov.br/como-vincular-cnpj)
explica autenticação via e-CNPJ noCPF do representante. Não poder criar conta/aumentar nível
com e-CNPJ não impede concluir que existe modalidade oficial de login. **Não é necessário
obter e-CPF antes de testar o A1 existente.** Isso não prova aceitação peloSIDEB, prata/ouro,
dispensa de2FA, refresh ou autonomia; esses requisitos continuam a medir sem contornar recusas.

- Container `oficialdata-rpa-sp-autonomia-1`, perfil novo
  `/estado/sefaz-sp/autonomia-20261105-2/perfil`; nenhum perfil humano montado. Memória1GiB,
  PIDlimit384, sem portas publicadas/capacidades, A1 próprio emmountsomenteleitura.
- Imagem fiscal reproduzível `Dockerfile.sefaz-fiscal` e configuração em
  `docker/rpa/infra/compose.sefaz-fiscal.yml`. `/tmp` efêmero e supervisor doXvfb evitam a trava
  antiga após restart. Supervisor/healthcheck medem só processo/display, nunca autenticação.
  Código publicado naimagem é leitura; releases experimentais ficam noestado privado.
- Reinício completo do novo container foi testado: PID mudou e cookie **sintético** de domínio
  `.invalid` persistiu. A1 titular/prazo conferidos sem exportar chave. Não é recuperação
  SIDEB autenticada. O laboratório anteriorPID3113100 foi encerrado com identidade conferida;
  seu perfil preservado. Chromes humanosSP2193895 ePE1943430 mantêm inícios/perfis anteriores.
- Timer06h05 mantém uma única entrada/zero login/emissão. `ExecStartPost` interpreta apenas
  `diagnostico-rede.json`/resultado em `diagnostico-analise.json`, distinguindo login200,
  parâmetros deautenticação e cookies enviados de refresh/TTL efetivos. Não faz outra rede.
- Cliente `certificado-govbr.mjs` e ferramenta
  `sefaz-sp-certificado-experimento.mjs` preparados/testados: **POST** nativo de
  `certificado.sso.acesso.gov.br/login`, formaction medido noHTML anterior. Corpo/CSRF/captcha
  são os doChrome, sem fabricar/alterar; checkpoint cifrado antes deumPOSTmTLS, nenhum redirect
  seguido pelo clienteNode. Uma ação nativa, parada na recusa/2FA/consentimento, zero emissão.
  Ferramenta exige execução explícita, janela útil e resultado da sonda analisável; **não foi
  executada ou agendada automaticamente**. Após06h05 analisar cadeia antes de invocá-la com
  `node --openssl-legacy-provider .../sefaz-sp-certificado-experimento.mjs <base> --executar-uma-vez`.
  Não apagar reserva para tentar novamente; guardarURL/corpo/cookies somente cifrados.

**Bloqueio atual:** evidência do clienteSIDEB e teste real do e-CNPJ ainda faltam. Nenhuma
necessidade deVNC demonstrada nesta rodada. Se o experimento parar em2FA/consentimento, pedir
somente essa ação com captura e critério preparados. Pedidos separados/expiração/reinício
autenticado/checkpoint emissor/monitor de admissão/capacidade continuam abertos; infraestrutura
e testes locais não encerram operação autônoma. [Ledger](smokes.md), público fechado e semfallback.
Log05/11,02h44 — ambiente fiscal isolado/restart testado; interpretação do e-CNPJ corrigida,
experimento mTLS preparado, mesma sonda06h05 futura, nenhum login/atoSP novo.

## Prioridade SP — executor dedicado e diagnóstico preparado em 05/11

**Autonomia continua pendente.** A recuperação silenciosa de04/11,06h05 falhou mesmo com
cookies SIDEB/SSO enviados e zero bloqueios da guarda. Não há prova de perda do jar, reinício
do Chrome ou bloqueio do coletor naquela execução. A passagem autenticado20h17→login20h22
da véspera só delimita a perda; faltam os parâmetros/cadeia completos daquele instante para
atribuir inatividade, teto fixo, políticaSSO ou falha de renovação. Realm comrefresh anunciado
não prova concessão ao clienteSIDEB. O mantenedor continua pausado: timer vivo não é observação
funcional nem renovação. Não pedir login apenas para recolocar o serviço no ar.

Auditoria adicional de28JSONs emcinco pacotes de recuperação/manutenção antigos: não há
`wresult` nem prazosSAML (`NotOnOrAfter`/`AuthnInstant`/`SessionNotOnOrAfter`) nessas capturas.
O único `max_age` encontrado é atributo deSet-Cookie, não parâmetroOAuth. Não é possível
reconstituir esses prazos a partir desses registros; a telemetria nova preserva somente datas
anunciadas da federação, sem assertion/identidade, e não as trata comoTTL efetivo doSIDEB.

- [x] Chrome exclusivo novo: `/estado/sefaz-sp/autonomia-20261105/perfil`, display`:108`,
  PID3113100/início106754711 na implantação. Nenhuma cópia de perfil/cookies de SP/PE.
  Diretórios0700, capturas de autenticação cifradasAES-GCM, CDPloopback/porta dinâmica;
  confere PID/início/argv/perfil e identidade do endpointCDP antes de conectar.
- [x] Queda controlada somente do novo executor (`SIGKILL`) e reconexão por outro processo
  ao mesmo Chrome/PID/início; segunda posse simultânea recusada porflock do kernel.
  **Teste sem sessão autenticada: não prova recuperação de autenticação após reinício.**
- [x] Entrada normal de gestão de conta gov.br chegou ao login200/CPF e opção
  “Seu certificado digital”, sem enviar identidade/credenciais ou resolvercaptcha. O erro
  inicial de comunicação foi causado pela nossa guarda noPOST de inicialização; após medir
  oJavaScript público, permitiu-se uma única inicialização nativa com retorno à raiz.
  Isso não é recusa de credencial nem teste do clienteSIDEB; auxiliareshCaptcha bloqueados
  não são prova de inviabilidade. Zero autenticações/emissões/custo externo.
- [x] Telemetria passou a registrar somente valores permitidos de `prompt`, `max_age`,
  `wfresh`, tipo de resposta e presença deopenid/offline_access. Identificadores livres,
  códigos, state, nonce, tokens e valores de cookies continuam omitidos do resumo.
- [x] Sonda exclusiva preparada/testada e implantada; fora da janela retorna
  `AGUARDANDO_JANELA_BRT` sem abrir conexão/navegar. Reserva durável antes da entrada,
  replay do resultado e reserva sem conclusão impedem repetir experimento indeterminado.
- [ ] Única entradaSIDEB agendada para **05/11 às06h05BRT**, unidade
  `oficialdata-sefaz-sp-diagnostico-dedicado-20261105.timer`. **Experimento novo, distinto do
  timer04/11 já consumido**, no perfil novo, semlogin/emissão. Hipótese: descobrir se a cadeia
  nativa do clienteSIDEB exige autenticação recente/forçada (`wfresh`/`prompt`/`max_age`) e em
  qual camada termina. Não altera parâmetrosOAuth/WS-Fed. Login terminal encerra a sonda;
  sem loop, semVNC automático, sem retomar mantenedor ou apagar reserva.

Aplicação: release em `/estado/sefaz-sp/autonomia-20261105/release`, ferramenta
`docker/rpa/ferramentas/sefaz-sp-diagnostico-dedicado.mjs`; resultado em
`diagnostico-resultado.json`, cadeia sanitizada em `diagnostico-rede.json`, corpos/URLs/cookies
somente nos checkpoints cifrados. Conferir resultado/manifesto antes de qualquer próximo ato;
reinício da ferramenta recupera apenas a conclusão existente. O timer transitório não é
supervisor de produção nem monitor de admissão. A rota emissora3018 não foi substituída.

### Mecanismos oficiais e limites atuais

A [página oficialSP](https://portal.fazenda.sp.gov.br/servicos/certidoes/Paginas/Certidao-Unica-de-Debitos-Sefaz-PGE.aspx)
publicaSIDEB comgov.br prata ou superior, sem contratoM2M nessa página. O
[roteiroLoginÚnico](https://acesso.gov.br/roteiro-tecnico/iniciarintegracao.html) descreve
authorization_code e tokens do cliente integrado; criar outro cliente não concede sessão
aoSIDEB. Não foi encontrada concessão de refresh para oSIDEB; ausência na descoberta/manual
não demonstra impossibilidade de modalidade institucional a confirmar com o órgão.

A [orientação oficial de certificado](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br/duvidas-na-conta-gov.br/duvidas-no-login-com-certificado-no-gov.br)
descreve login peloCPF do certificado e preserva2FA se ativado. Os36meses ali citados são
duração do **nível ouro**, nãoTTL da sessão. Usuário possui e-CNPJ; as fontes complementares
acima confirmam a modalidade oficialA1PJ para login de representante. Sua aceitação no cliente
SIDEB/recuperação permanece não homologada, assim como integração/delegação institucional;
não substituir por certidão de cobertura menor nem desativar2FA para obter autonomia.

Navegação periódica só ajuda se renovar autenticação no servidor; mouse aleatório/troca de
páginas não é mecanismo de renovação. As13leituras autenticadas anteriores terminaram em
login apesar da cadência5min. Separar expiração por inatividade de limite fixo exigirá sinal
do servidor ou experimento comparativo preparado, não outro login de restabelecimento.

**Critérios ainda abertos:** autenticação automática aplicável; pedidos reais em momentos
separados; expiração/recuperação/reinício autenticado; checkpoint de emissão/download sem
reemissão; fila/isolamento do novo executor; monitor funcional que recuse sessão inválida
antes de aceitar pedido; capacidade/sustentação. Os43testesNodeSP e o teste real do executor
não substituem essas provas. Perfis antigosSP/PE e gates públicos permanecem preservados.
Log05/11 — dedicado implantado, queda/exclusão verificadas, diagnóstico oficial de uma entrada
preparado para janela; nenhuma nova autenticação/emissão e nenhum gasto externo.

## Retomada para sessão nova — 03/11/2026

**Última evidência:** mantenedor registrou13leituras autenticadas19h25→20h17 e chegou ao
login gov.br20h22, apesar da cadência5min. Pausa persistida; ciclos posteriores sem rede.
FedAuth permaneceu presente/inalterado e processosSP/PE não reiniciaram. Causa ainda aberta;
telemetria da cadeiaHTTP implantada em pausa, sem novo login por restabelecimento.
**Critério do usuário: operação autônoma24/7**, ainda não atendido. Provas no[ledger](smokes.md).

**Comprovado:** originais próprios e de Brasil Salomão em 02/11; login exigido às 15h17
de 03/11, humano relatou captcha/sem 2FA, erro 20 SSO seguido de entrada regular com
formulário e inicialização Blazor 200, sem emitir. **Hipóteses:** causa do erro 20/500,
confiança do navegador como causa da dispensa de 2FA, TTL e renovação autônoma. Quatro
logins de 02/11 e uma intervenção de 03/11 não são frequência diária nem SLA.

**Tentativas e freios:** a última recuperação usou três entradas regulares limitadas;
a leitura intermediária foi afetada pelo guarda da sonda, corrigido na aba descartável.
Não dar refresh no callback/erro SSO, repetir login/QR/captcha, emitir para manter sessão
ou concluir prontidão só pelo DOM. Não executar smoke anterior, apagar reserva/marker ou
reiniciar o perfil para reconstituir evidência. Patch de sonda preparado continua fora da
release 3018; não tratar teste local como implantação.

**Próxima ação:** diagnosticar perda de autenticação20h22 com os registros e instrumentar
cadeiaHTTP/Set-Cookie antes de propor novo login. Experimento humano só com hipótese/captura/
critério de conclusão concretos; não pedir para apenas recolocar serviço no ar. Sucesso exige
recuperação e execução autônomas24/7, respeitando o fluxo oficial; formulário apósVNC, cookies
salvos ou poucos minutos deGET não encerram a integração. TTL/renovação/teto/escala abertos.

**Preservar:** `/estado/chromes/sefaz-sp-isolado-20261102/perfil`, Chrome PID 2193895/início
80983903 e CDP loopback 9346, além do perfil anterior. Identificadores são da última
fotografia: conferir início/argv antes de manutenção. Manter PE PID 1943430/início 73636973,
atendente 3018/release `16dee0cb-a834f7617ce8`, 3000/3019/3020 e timer. Não copiar perfil
vivo/cookies, matar Chrome ou recriar container. VNC temporário já encerrou, sem reabrir.
Gate fechado/abertura conjunta e sem fallback pago. [Ordem e autorizações](../sefaz-estaduais/caminho-proprio.md#retomada-para-sessão-nova--03112026).

- [x] Recuperação e evidência de retomada registradas, sem nova operação nesta preparação.
- [x] Sonda corrigida implantada/validada em unidade isolada, sem reiniciar3018/PE.
- [x] Recuperação após login19h15 e mantenedor periódico da aplicação implantado/GET validado.
- [ ] Duração/renovação efetiva sob manutenção, teto fixo, esforço/escala e demais desfechos.

- [x] Patch revisto/testado em03/11,16h: guarda bloqueia emissão/download, permite Blazor/SSO
  medidos e distingue erro20/avisoBlazor. Continua fora da release3018, sem reiniciarPE.

Log03/11,16h23 — uma sonda perdeu resultado por erro do coletor (`status()` versus `status`);
uma única leitura corretiva pela fila3018 retornou `SONDAGEM_INDETERMINADA` em1093ms.
DOM já aberto lido separadamente: formulários/Sair e aba antigaerro20; não prova servidor/TTL
nem exige login novo. PIDs/inícios SP/PE preservados.14testes locais da sonda/serviço aprovados;
manutenção/reconexãoPE e validação funcional do patch continuam pendentes; ver[ledger](smokes.md).

## Implantação isolada da sonda —03/11,16h47

- [x] Dependência concreta conferida:3018 importa instânciasSP/PE no mesmo processo, e seu
  encerramento chama `soltar()` de ambas. Recarregar esse processo perderia a pontePE e
  poderia exigir novo consentimento. Não foi reiniciado nem alterado no disco dessa release.
- [x] `src/sefaz-sp/sonda-isolada.mjs` implantada em release imutável
  `/estado/sefaz-sp/sonda-releases/b206820ba961809a`, manifestSHA256
  `b206820ba961809a57ff9e0eecb0e4a1763327294bf4b37550d93b3a5b790e44`.
  Unidade `oficialdata-sefaz-sp-sonda-isolada.service`, **oneshot sob demanda, sem timer**.
  Usa o mesmo módulo de sonda guardada, CDPloopback9346 e apenas uma aba própria; não importaPE.
- [x] ConferePID/início/argv/perfil, ausência de ato pendente e ociosidade3018 antes/depois de
  conectar. Serializa suas sondas, fecha só seu clienteCDP/aba. Não homologa corrida com emissor:
  não usar quando houver ato em voo; não substituiu a rota emissora/sonda antiga do3018.
- [x] Execução real16:47:56: GETentrada200, DOMfinal login gov.br,1896ms, zero bloqueios,
  zero emissão/login automático. Evidência de autenticação exigida agora, distinta da falha
  indeterminada anterior e do DOM antigo. Causa antiga exata não preservada; código antigo
  avaliavaDOM imediatamente apósDOMloaded duranteSSO, enquanto novo espera estado terminal.
- [ ] Login humano e reuso posterior nessa sonda, TTL/esforço/capacidade continuam pendentes.

PIDs/inícios SP2193895/80983903 ePE1943430/73636973 preservados, mesmos perfis;3018/release
16dee0cb-a834f7617ce8 permanece conectado.17testesNodeSP aprovados. VNC reaberto só após
login exigido, restrito aoIP/credencial habituais, até17h20; nenhuma nova emissão autorizada
ao monitor. Log03/11 — sonda entregue isoladamente, sem tomar login por precaução.

Conferência17h37: hash da release/unidadeimplantada confirmado, nova execução isolada
retornouAGUARDANDO_HUMANO em1756ms, sem erro20/500/bloqueios/ato. Humano solicitado só após
essa necessidade: VNC restrito ao IP habitual com fechamento18h07, aba de login existente
à frente sem outra navegação. Nenhuma autenticação nova confirmada nesta observação.
Recuperação15:52→login exigido16:47 delimita mudança entre observações, nãoTTL55min; houve
navegações e coleta intermediária indeterminada. Não extrapolar uma renovação por hora.
Template da unidade em `docker/rpa/infra/oficialdata-sefaz-sp-sonda-isolada.service.in`:
preencher release conferida/PID/início atuais, verificar configuração e usar somente sob
demanda com emissor ocioso. Não é timer de renovação nem solução da dependência humana.

Log 03/11/2026 — Retomada documental parte da recuperação 15h52; nenhuma emissão ou novo login.

## Recuperação verificada sem emissão — 03/11, 15h48–15h52

- [x] Humano relatou login com captcha e sem solicitação de2FA. Causa da dispensa não medida;
  não atribuir a confiança no navegador nem presumir comportamento futuro igual.
- [x] Aba atual inspecionada: SSO estadual `LoginSSO.aspx`, títuloErro, mensagem
  “Problema (20) no acesso”, instante da tela15:46:43.279. Nenhum refresh desse retorno.
- [x] Uma entrada regular recuperou SIDEB/EmitirECND200/formulário/Sair em4,362s às15:48:41,
  sem outro login. TrocasSSO nativas preservadas, queries/cookies/tokens omitidos da prova.
- [x] Reuso imediato por nova entrada200 em2,009s; guarda do diagnóstico bloqueou inicialização
  Blazor, portanto não tomar essa leitura isolada como prontidão interativa. Corrigida somente
  a sonda descartável: negotiate e canalBlazor GET/POST200, formulário vazio/CSRF presente,
  sem erro/aviso visível,2,599s às15:51:50. Não foi observado handshakeWebSocket101.

Zero emissão/download/novo captcha nesta verificação;R$0 externo. São três entradas regulares
limitadas para recuperação/reuso/correção da captura, sem canário ou manutenção de sessão.
Uma nova intervenção humana em03/11; quatro autenticações confirmadas em02/11 permanecem
separadas. Tempo ativo do operador eTTL não medidos; acesso ao formulário não é prova de
nova emissão, escala ou renovação autônoma. Perfis/PIDs/inícios preservados. VNC temporário
fechou automaticamente; nenhuma ação humana adicional necessária nesta amostra.
Log03/11 — recuperação no servidor e inicialização conferidas sem ato emissor; prova no [ledger](smokes.md).

## Verificação anterior no servidor — 03/11, 15h17

Sonda existente fez uma entrada regular GET no EmitirECND, dentro da janela publicada
(terça-feira,06h–21hBRT). Terminou em login gov.br, `AGUARDANDO_HUMANO`, sem500 e sem
formulário autenticado;3,000s. Isso valida a necessidade atual de autenticação para essa
operação, sem emitir ou depender do DOM antigo. Não mede o TTL nominal do portal/gov.br.

Uma aba regular adicional foi preparada para o humano, sem preencher credenciais, refresh
de callback ou loop. VNC temporário restrito ao IP autorizado, com fechamento agendado;
login solicitado, ainda não confirmado nesta observação. Não contar o pedido como login.
Os quatro logins confirmados de02/11 continuam sendo a frequência observada daquele dia;
não extrapolar taxa diária ou esforço ativo. Perfis/PIDs/inícios conferidos15:26, iguais.
Log03/11 — zero emissão/custo externo; recuperação após o humano permanece pendente.
Procedimento/evidência no [ledger](smokes.md); arquitetura SP dedicada já preservada.

## Recuperação para nova operação — 02/11, 19h18

**Consolidação21h:** monitor passivo20:32:56–21:02:57BRT concluiu7amostras, conexãoSP
existente em todas, zero emissão/login/navegação/intervenção. Isso mede a ponte técnica;
autenticação no servidor eTTL não foram sondados por esse monitor. Ele encerrou, não é
vigilância funcional24/7. Supervisor do processo permanece separado da prova de emissão.

No período observado01:16–19:13 do dia02/11 houve **quatro autenticações humanas confirmadas**:
primeira e três renovações. Intervalos entre registros10h54/2h23/4h40 incluem inatividade e
lacunas de observação; não sãoTTL ou frequência diária prevista. Permissões de inspeçãoCDP
são outra categoria de intervenção, não contar cadaPermitir como login. Não houve login
adicional nas7amostras finais. Esforço ativo não cronometrado;17min37 da recuperação anterior
incluem espera/disponibilidade do operador. **Com essa evidência, não ofertar operação
autônoma contínua paraCADDI**, mesmo com emissão e recuperação funcionais. Log02/11,21h:
observação encerrada e dependência humana quantificada sem extrapolar quatro logins/dia.
Provas:`assets-privados/sefaz-estaduais-caddi-20261102/monitor-encerrado/`.

Entrada regular18:59 voltou ao gov.br, sem500/ato. Login humano desta rodada foi por CPF/senha,
**sem QR**, conforme operador. Inspeção19:13:48 encontrou página de erro do Chrome:
`www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/signin-wsfed`, HTTP500, após gov.br e
SSO estadual. Domínio/caminho/histórico sanitizados, sem query/token/cookie. Não houve refresh
do callback, limpeza de cookies ou loop de login. Primeira sonda regular ficou indeterminada.

Reentrada regular observada19:17 percorreu302/SSO e terminou em **EmitirECND200**, formulário
e Sair presentes, **sem outro login humano**. Nova operação própria19:18:10 concluiu viaLaravel
e arquivo privado em **2,974s/R$0**, um POST e um download: **C283221B19508**,228170bytes,
SHA256`11305df3c2298946105efc65aedf7f20142fd39d1dafac7cfdaabfa03ede5c3e`.
PDF confere base63112970/SFP-PGE/matriz-filiais, datas pareadas MM/dd×dd/MM e90dias;
validade calculada31/01/2027. Original preservado. Recuperação funcional comprovada;
causa do500 não esclarecida e nenhuma correção do servidor alegada.

A [InfoSimples](https://infosimples.com/consultas/sefaz-sp-certidao-debitos/) publica exatamente
`https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND`. Não é outro portal
nesta comparação. Publica dias úteis06h–21hBRT. Emissão no feriado02/11 prova esta operação,
não disponibilidade24/7; horário não explica isoladamente o500 de autenticação.

**Frequência observada, não SLA:** autenticações humanas confirmadas neste histórico em
01:16,12:10,14:33 e nesta recuperação19h13, com método semQR apenas na última explicitado.
Houve intervalos sem observação; não extrapolar quatro sessões deste dia para taxa diária.
Último formulário12:26:59→login13:22:29 e último sucesso14:37:15→login17:16:46 delimitam
expiração entre observações, não TTL nominal de55min31s ou2h39min31s. A operação atual exigiu
humano e diagnóstico de retorno; do preparo19:00:33 ao documento19:18:10 decorreram17min37s,
incluindo disponibilidade do operador, **não tempo de trabalho humano ativo cronometrado**.
Essa dependência limita escala e exige operação assistida; não prometer renovação autônoma.
Nenhum documento foi emitido para manter login vivo. Perfis/conexões preservados.

Provas: `assets-privados/sefaz-estaduais-pb-api-20261102/sp-*`. Gates fechados. UUIDv5 foi
aplicado no3018 às19:26, release`ff588c6b-ec61fc992217`;SP reconectou ePE confirmou
ponte apósPermitir humano19:31,sem reiniciar Chromes/perfis ou emitir nessa manutenção.

## Documentos neste diretório

- Este README: contrato público e condição para retomar a navegação autenticada.
- [Catálogo operacional](catalogo-operacional.md): chave, executor e gates.
- [Smokes](smokes.md): navegação real sem emissão e evidências.

Este diretório também preserva a fonte `sefaz_sp_cadin`, com seu executor no catálogo.
A descoberta SIDEB trata somente `cnd_estadual`, sem alterar outras fontes do órgão.

**Sondagem anterior conferida:** em18/10/2026,17h33BRT (domingo), o smoke autorizado da
Hidratop via `sefaz/sp/certidao-debitos` devolveu615/API pausada, sem cobrança e sem certidão.
Não prova causa por horário nem funcionamento após a migração SIDEB. O ledger original está
preservado abaixo da entrada de organização de07/10, sem novas chamadas ao intermediário.

## Estado verificado — 02/11, recuperação e dois alvos concluídos

Login humano renovado no perfil dedicado; às14:33:43BRT, aba existente em `/EmitirECND`
estava completa/autenticada, sem500/ERL. Uma emissão própria às14:35:42 e uma do Brasil
Salomão às14:37:15 reutilizaram **a mesma conexão/sessão**, sem login ou consentimento por
pedido. Cada operação abriu e fechou apenas sua aba própria; marcadores e PDFs separados.

| Alvo autorizado | Código | Bytes | Laravel | SHA256 |
|---|---|---|---|---|
| OficialData63.112.970/0001-07 |3ECAB9ADDF48E|227596|2,58s|`f1dd9b7db3ca7520fe7c68bf4c00149d68f98a0fe38c8c476018bc2ab7f30841`|
| Brasil Salomão44.230.464/0001-60 |83234F183084B|229273|2,60s|`b05967a5322554030abdcd534e453a5075ead7bc61697ef74e20afbe5083237c`|

R$0 cada, um POST por alvo. PDF identifica **CNPJ base**, sem razão social; confere8dígitos,
matriz/filiais, SFP/PGE. Data brutaMM/dd pareada ao linkdd/MM, validade **calculada**90dias
→31/01/2027; não alterar original nem inventar data explícita. Terceiro foi identificado em
comprovante local autorizado; isso não homologa outros alvos/CPEN/CPF.

Replay do ID terceiro e mesmo ID com CNPJ próprio foram recusados antes da fila, sem PDF
no retorno e sem novos diretórios/atos. Às17:16:46, sonda GET voltou ao gov.br em1188ms,
sem500; último sucesso emissor14:37:15. Intervalo2h39min31s **não é TTL nominal**. Entrada
nova após renovação humana comprova recuperação; não há relogin automático ou emissão
para manter sessão. Monitor passivo30min terminou; supervisor técnico ativo, sem canário
funcional24/7/alarme de silêncio novo. Para retomar SP agora, renovar login humano uma vez.

Capacidade: dois pedidos **sequenciais**, uma execução por vez; não houve benchmark de
volume sustentado SP nem concorrência agregada de processos. Gate fechado e abertura conjunta.
Provas: `assets-privados/sefaz-estaduais-reuso-20261102/sp-*/` e `sp-reuso-alvos-20261102.json`.

## Reuso observado e retomada — atualização02/11 após13h22

Sonda sem emissão encontrou formulário autenticado às12:26:59BRT, sem login novo; um GET
às13:22:29 voltou ao gov.br em597ms, sem500. A expiração ocorreu entre essas observações:
**não é medição de TTL nominal de55min31s**. A conexão CDP continuou existente, portanto
conexão técnica não prova login. Reentrada regular aberta no mesmo perfil e VNC restrito
preparado para QR humano; recuperação ainda não confirmada. Não houve emissão para manter
sessão, refresh de callback ou limpeza de cookies. Monitor técnico passivo não renova login.

Usuário autorizou própria e **BRASIL SALOMAO E MATTHES ADVOCACIA,44.230.464/0001-60**.
Provider/adapter preparados para esses dois CNPJs, sem aceitar outros alvos ou homologar o
segundo por antecipação; PDF de outro CNPJ/base é recusado. A proteção persistente de ato
ambíguo já existente é preservada; reserva por UUID aplicada na manutenção13:42, com replay/conflito recusados sem origem. Reuso de dois
atos e capacidade continuam pendentes. A fila1 comprovada em AP não é benchmark SP.

## Estado e contrato medido

Em 31/10/2026, Chromium153 no nó `oficialdata-rpa-cjf-1`, sem login, abriu com HTTP200
`https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos`.
A página carrega Blazor Server (`_framework/blazor.server.js`), com menu nativo por `location.href`.
Isso não define o transporte da emissão: em02/11, o formulário emissor foi medido como
HTML/JavaScript com POST tradicional, descrito abaixo.

| Ação | Caminho sob `/SIDEB/CertidaoNegativaDebitos` |
|---|---|
| Login | `/Login` |
| Emitir eCND | `/EmitirECND` |
| Validar/reemitir documento existente | `/Validacao` |
| Relatório de pendências | `/Debito/Pesquisa` |

A página informa **dias úteis, 06:00–21:00, horário de Brasília**. Esta rodada ocorreu
**sábado, 31/10, aproximadamente18h**, fora da janela. A home disponível não prova emissão
fora dela. Não interpretar falha nessa janela como defeito de autenticação ou inviabilidade.

No Chrome existente do RPA principal, perfil `/estado/chromes/govbr-recuperacao/perfil`,
uma aba nova em `EmitirECND` terminou na tela `sso.acesso.gov.br/login`. Nenhum campo foi
preenchido, nenhum botão de login/consentimento foi acionado. Não houve reutilização de
sessão gov.br válida para esse serviço nesta rodada; as abas dos demais serviços ficaram intactas.

## Requisitos publicados, ainda não homologados no formulário

A [SEFAZ-SP](https://portal.fazenda.sp.gov.br/servicos/certidoes/Paginas/Certidao-Unica-de-Debitos-Sefaz-PGE.aspx)
informa SIDEB desde14/10/2026, emissão gratuita, conta gov.br **prata ou superior**, CND ou CPEN
e abrangência de matriz/filiais pelo CNPJ base. A consulta das pendências é reservada ao
interessado/sócio ou procurador. Isso não autoriza consultar pendências de terceiro.
O portal antigo eCND só valida/reemite documentos anteriores à mudança; não o usar para
implementar emissão nova. Os requisitos publicados não substituem resposta/PDF medidos.

## Condição de retomada e implementação

**Retomada01/11,22:24BRT:** operador enviou o endereço exato`/EmitirECND`. Nova aba no Chrome
humano preservado chegou ao domínio`sso.acesso.gov.br`, tela de identificação com CPF vazio
e opção QR, sem erro visível; caminho OCR não confirmado por DOM, status HTTP não inferido.
Nenhum login, localização, alvo ou emissão acionado pelo agente. PE e demais abas preservados.
VNC5907 preparado até22:55BRT, somente IP autorizado/32 e mesma credencial. Login humano pode
ser medido agora; descoberta fora da janela não é prova de disponibilidade emissora nem causa
para eventual falha. Parar no retorno ao SIDEB ou erro, sem repetir login em loop.

Conferida também a [página pública da InfoSimples](https://infosimples.com/consultas/sefaz-sp-certidao-debitos/):
slug`sefaz/sp/certidao-debitos`, fonte consultada é exatamente
`https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND`; a página publica
janela útil06h–21h. Identifica o portal anunciado, não expõe a implementação interna do fornecedor.
Nenhuma chamada paga foi feita para essa comparação. Provas no [ledger](smokes.md).

**Retorno01/11,22:28–22:33BRT:** operador confirmou o QR no aplicativo gov.br. O Chrome
mostrou `HTTP ERROR 500` no domínio `www4.fazenda.sp.gov.br`, caminho
`/SIDEB/CertidaoNegativaDebitos/signin-wsfed` por OCR, antes do formulário. Um GET da home
em outra aba do mesmo Chrome voltou ao mesmo caminho/erro, sem outro login humano; um GET
público independente às22:32 respondeu HTTP200 com o aviso de janela. Isso localiza o erro
observado no retorno da autenticação, mas não prova sessão SIDEB válida, causa por horário,
recusa por automação ou indisponibilidade geral. Headers e cadeia de redirects não coletados.
Perfil e abas preservados; nenhum refresh/reenvio direto do callback, limpeza de cookies ou emissão.
Essa rodada deixou a entrada regular na janela útil como condição de retomada. A medição
seguinte avançou no diagnóstico antes dela, sem repetir diretamente o callback.

**Avanço01/11,22:35–22:42BRT:** home e validação públicas HTTP200; entrada anônima em
Chrome153 descartável chegou a `sso.acesso.gov.br/login`, HTTP200, CPF vazio. No Chrome
humano preservado, `/Validacao` abriu o formulário público como Visitante. Após o operador
permitir a inspeção nativa, **uma entrada regular** no emissor reutilizou a sessão SSO:
POST de autenticação `signin-wsfed` →302 →GET `/EmitirECND` →200 às22:40:56BRT, com
formulário autenticado visível, sem novo QR/login humano. Navegação medida em1,131s, sem
contar o tempo de consentimento. Não houve emissão. O500 anterior não se reproduziu nesta
entrada; sua causa continua desconhecida. Não foi necessário esperar para alcançar o formulário.

O seletor oferece **CNPJ Base** e **CPF**. Selecionar CNPJ Base revelou campo vazio e instrução
**“Digite apenas os 8 primeiros dígitos do CNPJ”**; o botão **Emitir** ficou visualmente
habilitado mesmo sem alvo, sem clique nele. Isso não prova validação, emissão por terceiro
ou funcionamento emissor fora da janela. Transporte Blazor do ato, retorno/PDF e dedup pendentes.
**Autorização atualizada01/11:** operador autorizou emissões em todas as UFs desta migração
sem novo pedido por ato. Próximo ato SP: própria OficialData/F D D,CNPJ63.112.970/0001-07,
base63112970, um clique Emitir,R$0, sem retry; gates permanecem fechados. Registrar operação,
limite e retorno. Consentimento nativo do Chrome continua humano; autorização de emissão
não permite automatizar essa permissão, alterar cookies ou abrir gates comerciais.

A captura registrou `NameValuePairExceedsMaxSize` em uma resposta do IDP, mas essa mesma
navegação concluiu a autenticação. Não é causa comprovada do500; não alterar cookies por
essa hipótese. Exclusões por domínio/caminho não provam falha. Valores de cookies, tokens,
query e corpos não foram gravados. Provas/limites completos no [ledger](smokes.md).
Se o500 voltar, capturar nova entrada regular com diagnóstico; a janela publicada continua
referência para testar emissão e acionar suporte, sem impedir descoberta independente.

**Primeiro ato01/11,23:48BRT:** com autorização ampla vigente, base63112970 conferida
visualmente, marcadores exclusivos em disco/host e um clique nativo em **Emitir**. O retorno
observado foi `sso.acesso.gov.br/login`, CPF vazio e opção QR, sem PDF, número ou confirmação.
Conexão de inspeção havia terminado antes do ato; não há medição HTTP/Blazor desse clique.
**Resultado indeterminado:** não afirmar pedido criado nem ausência dele. Reautenticação é
a dependência observada; causa/TTL/efeito do clique permanecem desconhecidos. A tela anterior
autenticada não provou sessão válida na operação. Sem repetir Emitir: recuperar login humano
e conferir **Minhas Solicitações** primeiro. Navegação regular fora da janela não prova causa
por horário. Conector provado preparado para observar o retorno e inventariar abas, sem emissão.

**Abas:** muitas abas são resíduos da descoberta, não requisito do serviço. Limpeza depende
de inventário consentido; fechar só erros SP já documentados e validação visitante vazia,
preservando emissor ativo, PE e outras sessões. Nenhuma aba foi fechada nesta rodada até aqui.

**Diagnóstico02/11,01:03–01:14BRT:** operador relatou refresh antes do login. Tela atual era
Validação/Reemissão como **Visitante**, não prova de sessão autenticada nem de falha causada
pelo refresh. Entrada regular mostrou erro IDPSP **Cookie not found**; leitura posterior
estabilizou em `signin-wsfed`,HTTP500 visual. Sem novo clique Emitir, nem replay do callback.

Foi identificado erro no auxiliar X11 do agente: ignorava CapsLock ligado e invertia letras.
O DOM confirmou `/sideb/cERTIDAOnEGATIVAdEBITOS/vALIDACAO`; antes alguns caminhos foram
tratados apenas como OCR incerto. Leitura **somente de metadados** confirmou cookies de
autenticação SP no path canônico `/SIDEB/CertidaoNegativaDebitos`, além de paths invertidos.
A diferença de caixa pode alterar o envio de cookies ([regra de path](https://www.rfc-editor.org/rfc/rfc6265#section-5.1.4));
isso não fecha a causa do500. Auxiliar corrigido para respeitar LockMask,104casos ASCII
aprovados; uma entrada pela home com correção também terminou em500. Nenhum cookie,
preferência ou perfil alterado. Não atribuir ao usuário/refresh a falha do auxiliar.

**Comparação isolada preparada:** novo Chrome normal, no mesmo RPA/display95, perfil
`/estado/chromes/sefaz-sp-isolado-20261102/perfil`, exclusivo SP; perfil anterior e PE intactos,
sem copiar cookies. Inspeção do perfil novo configurada no início, somente loopback no nó;
listener127.0.0.1:9346 conferido, sem porta CDP pública. Uma entrada canônica via CDP chegou
ao login gov.br com CPF vazio;1aba, login humano concluído às01:16:56. Objetivo é separar estado acumulado
do perfil e falha do serviço, não provar inviabilidade nem garantir solução. VNC existente
mostra essa nova janela. Depois do login, conferir **Minhas Solicitações** antes de novo ato;
efeito do primeiro clique permanece indeterminado. Isolamento de cookies não homologa
TTL/concorrência/lease/escala nem implanta serviço comercial. Provas no [ledger](smokes.md).

## Contrato medido no perfil exclusivo — 02/11/2026

QR confirmado pelo operador: callback WS-Fed302, emissor200 e estado autenticado. Não
houve500 no perfil exclusivo nessa sequência; comparação não determina a causa completa
do perfil anterior. **Minhas Solicitações** abriu autenticada, sem resultados, mas seus
filtros de tributos/status de análise não provam histórico de emissão. Portanto não usar
essa lista vazia para dedup nem concluir que o primeiro clique não gerou pedido.

| Etapa | Medido |
|---|---|
| Formulário | GET `/EmitirECND`; `formEmitir`,POST para o mesmo caminho; JS público `js/emitir-ecnd.js` |
| Campos | `tipoDocumento=CNPJ`, `cnpjBase`8caracteres, `cpf`, `numeroDocumento` e `__RequestVerificationToken`; valores de sessão nunca exportados |
| Tipos | Select `tipoDocumento`: `CNPJ`/`CPF`; piloto só CNPJ numérico próprio, CPF/alfa não homologados |
| Clique Emitir | `btnEmitir`,submit; JS copia a base para `numeroDocumento`; **POST HTML**, não evento Blazor inferido pelos assets |
| Resultado | `/EmitirECND/CertidaoEmitida`,HTTP200; pesquisa02/11/2026 01:24:10, sucesso para63112970 |
| Documento | Expandir informações revela **Baixar eCND**,âncora GET `/EmitirECND/BaixarCertidao`; parâmetros observados `numeroDocumento`, `tipoCertidao`, `dataEmissao`, `idConsultaPGE` |
| Validação | POST `/Validacao/ValidarOuReemitir`, `NumeroCertidao`13caracteres e antiforgery do próprio browser |

**Ato02:** um Emitir, expandir informações e um Baixar eCND, sem novo Emitir. Original
**228.730bytes**,PDF1.7,1página, negativa **8843B540B02C7**, base63.112.970, tributos estaduais
SFP e dívida ativa PGE, válida para matriz/filiais. CustoR$0, sem solver/proxy/API paga.
SHA256`47ccb5f450ba25838bb51d10ed1bad6b4977c45ec774943bb4caab7abb88cea6`.
Captura HTTP antes do visualizador; nenhuma reemissão para recuperar bytes. Um sucesso
às01:24 fora da janela anunciada não homologa24/7 nem a janela útil.

**Data exige contexto pareado:** tela e link do documento dizem `02/11/2026 01:24:10`, PDF imprime
`11/02/2026 01:24:10`; prazo literal90dias. Metadata PDF foi criada02/11 às01:27:13.
Validação única pelo número reconheceu a mesma base e voltou à tela de sucesso, com pesquisa
`02/11/2026 01:27:13`; não expôs vencimento nem esclareceu formato do PDF. O parser preparado
não usa essa validação para supor formato: exige **base do link igual à do PDF** e o mesmo
instante, lendo `dataEmissao` do link como dd/MM e a impressão como MM/dd. Só aceita quando
ambos coincidem exatamente. Para o original: emissão normalizada02/11/2026, vencimento
**calculado**31/01/2027 pelo prazo literal90dias. Preserva ambos os valores originais,
`data_pdf_formato`, `data_conferida_com_origem`, `validade_calculada` e ressalva de formato.
Sem contexto, data impossível ou diferença de um segundo, recusa resultado/vencimento;
não altera o PDF nem generaliza o formato para outros portais. Outra amostra segue pendente.

## Implementação e implantação, gate fechado

- Parser `App\Services\Consultas\SefazSp\CertidaoSpDocumento`,provider
  `SefazSpCertidaoProvider`,fonte `CndEstadualDiretaSpFonte` sob **cnd_estadual**,resolvers,
  `RpaClient::sefazSpCertidao` e prévia `cnd-estadual:smoke-direta SP` integrados.
  Gate `cnd_estadual_direta_sp` comentado, baseURL`http://rpa:3018`; sem cair no RPA genérico/revenda
  após seleção direta. Só CNPJ próprio medido; CPF/terceiros/CPEN não habilitados.
- Adapter `docker/rpa/src/sefaz-sp/{ato,servico}.mjs`: conecta só Chrome **já iniciado**,
  configurado por `RPA_SEFAZ_SP_PERFIL` e `RPA_SEFAZ_SP_CDP_HTTP`. Endpoint só loopback e
  processo precisa corresponder ao perfil/porta; nada de login ou novo Chrome automático.
  `POST /sefaz-sp/preparar`, `GET /sefaz-sp/estado`, `POST /sefaz-sp/certidao` preparados no
  servidor/fila/token existentes. Estado técnico não é saúde comercial nem homologação.
- Trava no perfil e exclusão de concorrência; marcador persistente antes do POST emissor.
  Ambiguidade bloqueia pedidos seguintes inclusive após reconectar. Não remover trava órfã
  ou marcador sem conferir o ato. Só fecha a aba criada pelo próprio serviço após arquivar;
  preserva aba ambígua, Chrome e abas humanas. Evita acumular abas a cada pedido.
- Captura exige resultado negativo/base correta, link original conferido, no máximo1Emitir
  e1Baixar. PDF capturado por resposta antes do visualizador, limite5MB; sem repetir para
  recuperar bytes. Validação PHP confere assinatura/hash/alvo/escopo e datas pareadas.
- **Implantado02/11,11:46BRT:** atendente estadual separado em release privada,porta3018
  na rede Docker,token/fila existentes. `/app`/servidor3000 não substituídos; ausência do
  módulo nesse caminho antigo não descreve o processo novo. URL interna Laravel configurada,
  cache regenerado,gatefalse. Perfil exclusivo e anterior seguem vivos; sem restart de Chrome/container.
- `POST /sefaz-sp/sondar` faz somente GET do formulário em aba própria,sem preencher/clicar,
  emitir ou conectar automaticamente; fecha sua aba. Às11:47:44BRT,após intervalo desde o
  login01:16,retornou login gov.br em1.159ms,sem500,sem emissão. Isso exige humano agora,
  mas não mede TTL exato nem prova uso/ociosidade contínua durante o intervalo.
- Restart **só do atendente** testado às11:51:novo processo ativo,Chromes1943430 e2193895
  com mesmo início de processo. Preparar conexão novamente funcionou; não confundir com
  recuperação automática do login. VNC/login humano preparado no perfil exclusivo,sem
  repetir QR pelo agente. Playbook/rollback no [atendente estadual](../sefaz-estaduais/README.md#atendente-estadual-isolado--implantação02112026).

**Renovação humana02/11,12hBRT:** operador confirmou acesso por QR no app,mas browser
permaneceu em`sso.acesso.gov.br/login`,modal aberto,semERL/500 visível. Observação passiva25s:
nenhuma nova requisição;cookies habilitados,aba visível,hcaptcha/widget carregados. Runtime
registrou **TypeError lendo status** em`/login`;estrutura do código QR redigida mostrou
`xhr.responseJSON.status` no callback de erro sem conferir presença do objeto. A exceção
interrompe essa rotina antes de agendar a próxima consulta. Não prova causa da resposta
inesperada,expiração exata,problema da conta/IP/captcha ou indisponibilidade do SIDEB.
Evidência preservada sem tokens/QR/cookies;uma entrada regular nova no mesmo perfil foi
preparada com observador de formato/status antes da tentativa humana,sem limpar sessão,
executar callbacks/solver,alterar JavaScript da autenticação ou repetir login em loop.

**Recuperação e prova implantada02/11,12:10–12:11:** operador confirmou novo QR e voltou ao
SIDEB. Observador registrou respostaQR **403,text/html,nãoJSON** seguida de TypeError lendo
status;outras respostas do fluxo foram JSON e o login terminou autenticado,emissorHTTP200.
Isso localiza incompatibilidade de resposta/handler,não determina por que o403 aconteceu.
Nenhum patch do gov.br ou limpeza de sessão. Sonda pelo atendente confirmou formulário
autenticado em407ms;um novo ato próprio autorizado viaLaravel trouxe original negativo
**B427F6B195C73**,228.210bytes,**2,30s**,R$0. Um Emitir/um Baixar,sem retry. PDF imprime
`11/02/2026 12:11:37`,link`02/11/2026 12:11:37`:guarda pareou base/instante,normalizou
emissão02/11 e validade calculada31/01/2027,preservando ambos os originais e ressalva.
SHA256`d76a066801f9f0bf8312187fe5d2a31be669e386722dfb8e0d9ed3eac8937a2e`.
Não usar a recuperação pontual para garantir que o403 ou o travamento não voltarão.

- [x] Home, menu, stack e janela medidos em Chromium real, sem documento.
- [x] Infra gov.br existente conferida; navegação em aba própria chegou ao login.
- [x] Operador confirmou QR no aplicativo; retorno ao SIDEB observado com HTTP500.
- [x] Autenticação SIDEB e formulário emissor alcançados em nova entrada regular, sem novo QR.
- [x] Tipos CNPJ Base/CPF e campo dos8primeiros dígitos medidos, sem informar alvo/submeter.
- [ ] Confirmar nível da conta e disponibilidade de emissão na janela **dia útil06h–21h**;
  medir possibilidade de emissão por terceiro. Formulário acessível não prova essas condições.
- [x] Medir POST HTML, fluxo até Baixar eCND, original negativo próprio e validação por número;
  limites e custos no ledger, sem repetir Emitir para obter bytes.
- [x] Tratar datas pareadas com a origem, preservar valores/formato e recusar contexto ausente.
- [x] Provider/fonte/resolver, adapter e testes offline com a prova real, mantendo gate fechado.
- [x] Implantar serviço/URL interna e testar restart isolado preservando Chromes/perfis.
- [x] Recuperar login humano e validar caminho implantado real viaLaravel:2,30s/PDF original.
- [ ] Medir TTL/retomada contínua/volume, terceiros/CPF/CPEN e amostras adicionais;
  manter abertura conjunta das novas UFs. Não inferir homologação integral do piloto próprio.

**Sessão:** abas separadas bastam para a descoberta, mas não são isolamento de credenciais ou
capacidade. Antes de atender volume, medir TTL/concorrência e adotar lease/fila na infraestrutura
existente; se houver disputa de conta, sessão ou reinício, usar perfil persistente/RPA dedicado.
Não copiar perfil vivo, exportar cookies, reiniciar Chrome alheio ou implantar mantenedor não medido.

## Log

- 2026-12-16. Versão do PR #462 no ar no atendente 3018 (AP, SP, PE): release `c7e80dc96f8372d5`, revisão
  `c7e80dc9-6f8372d5e547`, tirada do `main` com manifesto SHA256 conferido; 69 testes Node passaram num contêiner sem rede.
  Só o atendente reiniciou (`oficialdata-sefaz-estaduais.service` apontado para a pasta nova; a unidade anterior ficou em
  `/root/backup-units/`, a release `e7d8c8a85865f450` segue no volume para voltar). Os Chromes logados não mudaram de PID.
  Emissão de prova no CNPJ da casa pelo `cnd-estadual:smoke-direta SP`: negativa com PDF conferido em 15,6 s, R$ 0
  ([smokes](smokes.md)). A positiva com efeito de negativa ainda não passou por pedido real nesta versão.
- 2026-12-15. SIDEB passa a entregar a positiva com efeito de negativa e isola a trava pelo documento da origem.

- 2026-11-02 — Recuperação humana e dois alvos reais viaLaravel2,58/2,60s/R$0;mesma
  sessão/abas isoladas,originais e replay conferidos. Sonda tardia voltou ao login,TTL nominal
  desconhecido. Gates fechados,sem benchmark de volume ou repetição emissora.

- 2026-11-02 — Ponte reconectada após manutenção estadual, perfil preservado; login humano
  ainda pendente. Reserva por UUID recusou replay/conflito com alvo sintético rejeitado
  antes da origem; teste local de duas abas/identidades passou. Não é emissão de terceiro.

- 2026-11-02 — QR recuperado no mesmo perfil,emissor200;403HTML no acompanhamentoQR e
  TypeError capturados,causa do403 aberta. Ato próprio implantado B427F6B195C73/PDF228.210bytes
  em2,30s/R$0,datas pareadas,sem retry ou gate. PE segue com intervenção específica.
- 2026-11-02 — Renovação QR confirmou no app mas travou no browser;TypeError lendo status
  e25s sem novos requests medidos. Causa da resposta aberta;entrada regular única preparada
  para humano com observação sanitizada. Sem emissão,limpeza ou alteração da autenticação.
- 2026-11-02 — Atendente interno implantado/URL configurada,gate fechado;restart próprio
  preservou Chromes. Sondagem GET voltou ao login em1.159ms,sem emissão/500; humano necessário,
  TTL exato aberto. VNC preparado; AP validado independentemente,sem novo ato SP nesta etapa.
- 2026-11-02 — Integração/adapter SP preparados com fixture original e guarda de datas;
  167testesPHP/675asserções,SP isolado8/63 após marca de validade calculada,8Node e2pilotos
  Chrome153 locais aprovados. Prévia sem emissão; gatefalse/baseURL vazia, serviço não implantado.
- 2026-11-02 — Perfil exclusivo autenticou e ato02 trouxe original negativo8843B540B02C7,
  228.730bytes,R$0, fora da janela; fluxo POST HTML→resultado→Baixar medido. Validação por
  número reconheceu base; data UI/PDF divergente preservada, sem vencimento presumido/gates.
- 2026-11-02 — Refresh relatado, validação Visitante e retorno500 inspecionados. Erro de
  capitalização do auxiliar X11 corrigido/testado; hipótese de cookies não fecha causa.
  Perfil SP exclusivo preparado, login humano pendente; zero novas emissões/gates/custos.
- 2026-11-01 — Às23:48BRT, primeiro clique Emitir SP/base63112970 autorizado retornou ao
  login gov.br, sem PDF/confirmação. Marcadores/provas preservados, efeito indeterminado;
  sem retry. Recuperar humano e conferir Minhas Solicitações antes de novo ato.
- 2026-11-01 — Operador autorizou emissões em todas as UFs sem novo pedido por ato;
  preparo SP próprio/base63112970, um clique/R$0, captura e inventário/limpeza seletiva de abas.
  Aguardando consentimento nativo do Chrome, sem emissão ou fechamento de aba nesta preparação.
- 2026-11-01 — Diagnóstico adicional fora da janela alcançou emissor autenticado: entrada
  regular, SSO existente, callback302 e formulário200, sem novo QR. CNPJ Base/CPF medidos;
  zero cliques Emitir, sem cookie/token exportado ou mudança de gates.500 anterior sem causa fechada.
- 2026-11-01 — QR confirmado pelo operador; retorno `signin-wsfed` com HTTP500, antes do
  formulário. Home em outra aba repete erro; GET público200. Provas sanitizadas preservadas,
  causa indeterminada fora da janela; sem loop, limpeza, emissão ou mudança comercial.
- 2026-11-01 — Às22:24BRT, URL exata indicada pelo operador e catálogo InfoSimples conferidos:
  mesma entrada SIDEB; navegação no Chrome preservado chegou ao login gov.br sem erro visível.
  VNC até22:55 preparado para humano, sem login/emissão/gate ou inferência por horário.
- 2026-11-01 — Às05:48BRT, home SIDEB conferida no Chrome humano consentido: HTTP200,
  visitante, aviso dias úteis06h–21h. Domingo fora da janela; sem login, formulário ou emissão.
  Prova sanitizada no ledger; retomada na janela útil continua pendente.
- 2026-10-31 — SIDEB medido em Chrome real; horário conferido antes de diagnóstico. Perfil
  gov.br existente chegou ao login; aguardando humano e janela útil. Sem emissão/gasto/gate.
- 2026-10-18 — CND-SP da Hidratop testada diretamente no provedor: `615`, API pausada, R$ 0,00; migração ao SIDEB e horário oficial conferidos, sem alteração de gates.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Continuidade22h27 — SSO intermediário,sem emissão

Uma entradaregular emaba própriapelo atendente dedicado passou302/SSO e chegou a
`sso.acesso.gov.br/authorize`,HTTP200,sem500. O coletor encerrou na transiçãoSSO;isso não
confirma tela final deCPF nem expiração. Rodadafora da janela publicadadiasúteis06h–21h,
sem atribuir causa ao horário;nenhumlogin/emissão/refreshdocallback oulimpezadecookies.
Aba de diagnóstico fechada,perfil original preservado. Quatro logins observados continuam
olimite conhecido,nãohouve quinto nesta sondagem.

Sonda foi corrigida para aguardarDOM terminalaté10s sem segunda navegação e separar
`REDIRECIONAMENTO_SSO` de`AGUARDANDO_HUMANO`;12testesNode aprovados. **Pronta para próxima
manutenção,não aplicada ao3018 conectado**,evitando pedir novoPermitir emPE agora. Até
aplicar,sonda regular pode continuar indeterminada durante redirects. Timer passivo separado
implantado a cada5min medeponte/DOM,não navega emSP nem comprova login.
Log02/11,22h: estabilização técnica/diagnóstico preparado,autonomia contínua ainda não
homologada. Prova`assets-privados/sefaz-estaduais-cinco-api-20261102/sp-entrada-regular.json`.


Às22:52, a aba antiga mostrou erro de retomada (“Failed to resume the session”), sem refresh
ou nova autenticação. O patch preparado também distingue `SESSAO_INTERROMPIDA` de formulário
utilizável;12testes da sonda aprovados dentro dos72Node. Aplicação em manutenção: confirmar
3018 ocioso e ausência de ato pendente, gerar/verificar release imutável com o patch e os
módulos do atendente, preservar os mesmos perfis e reiniciar somente o serviço3018. Conferir
PIDs/inícios antes/depois, reconexão SP, eventual Permitir PE e uma sonda regular sem emissão.
Se a reconexão falhar, retornar à release anterior sem reiniciar Chrome; registrar a falha.
Até essa aplicação, o monitor recorrente lê apenas a conexão SP; erro de retomada exige
inspeção funcional específica. Nenhum gate muda por resultado técnico.


## Observação03/11,03:57

- [x] DOM lido no perfil exclusivo: três formulários/Sair e uma abaCertidaoEmitida, sem500
  ou aviso de sessão interrompida visível nesta amostra. Nenhuma navegação/login/emissão.
- [ ] Autenticação atual/recuperação funcional exigem nova entrada regular na janela
  publicada;4logins humanos em02/11 continuam o limite observado, sem quinta confirmação.

Log03/11 — perfis/conexões preservados, patchSP pronto e dependência eventual dePermitirPE
na manutenção explícita; não reiniciar3018 enquanto a recuperação humana não estiver coberta.
Prova, limites e retomada no [ledger](smokes.md); gate fechado.


## Preservação da aplicação conforme playbook —03/11,19h25

A cobrança do operador revelou uma lacuna: timer passivo observava ponte/DOM e a sonda
isolada só rodava sob demanda; **não havia mantenedor periódico do SIDEB**. Consultados
[playbook§1.1.3–1.1.4](../../plataforma/rpa/playbook-rpa-novo.md#113-sonda-quanto-a-sessão-do-govbr-dura-2026-09-23--o-número-que-decide-o-247)
e [sessões](../../plataforma/rpa/sessoes-logadas.md): preservar a aplicação e medir prazo/
renovação, sem tentar perpetuar gov.br. Os90min históricos não sãoTTL doSIDEB.

Mantenedor `docker/rpa/src/sefaz-sp/manter.mjs` implantado em unidade separada, mesmo perfil
SP/CDPloopback, uma aba própria em segundo plano e um GET autenticado semcache por rodada.
Cookies permanecem no navegador; só nomes/validade/mudança booleana saem. `FedAuth*` é cookie
de sessão semExpires: o prazo interno não foi declarado nessa captura. Cadência5min é
**experimento de manutenção/medição**, sem alegar prazo declarado, renovação ou24/7.

- Antes da rodada:PID/início/argv conferidos, atendente ocioso duas vezes/sem ato pendente;
  lock compartilhado com a sonda isolada. Não homologa corrida com emissor3018.
- GET usa `credentials:same-origin`, `redirect:manual`, `cache:no-store`; confirmaHTTP200/
  formulário/Sair no HTML recebido. Emissão/baixar bloqueados antes da rede.
- Se precisa reentrada, faz uma única navegação regular, sem senha/QR/captcha/clique de login.
  Chegou ao login ou resultado indeterminado: persiste pausa, próximos ciclos não fazem rede.
- Monitor passivo consome só sinal sanitizado/datado; com15min de atraso deixa de declarar
  autenticação observada. Prova de formulário não é nova emissão ou capacidade sustentada.

Unidade/timer `oficialdata-sefaz-sp-manter`, release atual
`/estado/sefaz-sp/manter-releases/cbf5afa0b648fe6c`, manifestoSHA256
`cbf5afa0b648fe6cdcf8d234620a59603dbdf3576c986dc92b9a200ead066fb3`.
Atualização21h45 somente da unidade isolada, pausa preservada; releases anteriores mantidas.
Monitor atualizado isoladamente para release`26d1815c852ecfaa`;3018/PE/Chrome preservados.
Estado/histórico: `/estado/sefaz-sp/manter/{estado.json,observacoes.jsonl}`; página própria
registrada privadamente em`pagina.json`, sem cookie/token. Não apagar o histórico para retomar.

Procedimento: conferir `systemctl status oficialdata-sefaz-sp-manter.timer` e o estado,
HTTP/último sucesso/pausa. Em falha, diagnosticar antes de retomar. Após humano realmente
necessário ou conserto do motivo, executar explicitamente o mesmo Node/release com
`--retomar-apos-humano`, PID/início conferidos e emissor ocioso; o timer nunca remove pausa.
Rollback: `systemctl disable --now oficialdata-sefaz-sp-manter.timer`; não pararChrome/
3018/PE nem apagar cookies. Monitor pode voltar à release anterior7945e68d98480887.

Log03/11 — primeira rodada19:25:50 confirmou aplicação200; rodada19:25:51 reutilizou porGET
sem reentrada/login/emissão. Nove testes do mantenedor e oito do monitor passaram noNode22.
Observação de duração segue ativa; nenhuma promessa de manter sessão indefinidamente.

## Conteúdo autenticado e duração observada —03/11,19h52

Oito leituras autenticadas19:25:50.596→19:51:45.206, **25min54,610s observados** sob manutenção,
sem expiração/recusa, novo login ou emissão nesse intervalo. Não éTTL nem duração garantida;
cookiesFedAuth de sessão não mudaram nessas rodadas, portanto renovação rolante não foi
comprovada. Recuperação regular19h19 após callbackIDPSP errado é evidência separada, não
expiração/recuperação medida durante o mantenedor.

Desde19h41 cada registro publica `conteudo_autenticado`: mesma rotaSIDEB, formulário eSair
verdadeiros; erro/login falsos. Critérios já eram exigidos pela decisão, agora são auditáveis
no histórico. Chrome real com respostas inteiramente locais confirmou que **login200 é
recusado**, inclusive com DOM anterior ainda autenticado; erro200 e503 também recusados.
Dezessete testes locaisSP/monitor mais esse piloto aprovados. Timer5min segue ativo, pausa
persistente em login/indeterminado; nenhum humano necessário agora. PerfisSP/PE e3018 intactos.
Log03/11,19h52 — observação/prova de conteúdo ampliadas, R$0; TTL/recuperação após expiração
sob manutenção, capacidade e alerta externo independente do timer ainda pendentes.

Fechamento19h57: **nove leituras autenticadas** até19:56:46.467, intervalo1855,871s/
**30min55,871s** desde19:25:50.596, sem expiração/recusa/novo login/emissão. Timer permanece
ativo; recuperar após expiração real sob manutenção continua pendente, sem forçar expiração.

## Requisito24/7 e perda sob manutenção —03/11,20h22

O requisito vigente é **novas operações e recuperação autônomas24/7**. Entrega após login
humano recorrente não o atende, mesmo com provider/API/testes funcionais. SP permanece piloto
pendente desse requisito, gate fechado; nenhuma promessa de sessão permanente.

| Evidência | Conclusão permitida |
|---|---|
| 13leituras autenticadas19:25:50.596→20:17:04.799 | 51min14,203s entre sucessos observados, nãoTTL |
| Primeira chegada ao login20:22:07.260 | Autenticação deixou de ser reutilizável entre20h17 e20h22, dentro da janela06–21 medida anteriormente |
| Intervalo máximo308s entre leituras, sem erro do serviço registrado | Mantenedor estava executando; GET periódico não comprovou renovação eficaz |
| FedAuth/FedAuthC1–3 presentes/sem alteração nas rodadas | Não há prova de perda desses cookies; presença não significa validade no servidor |
| SP PID2193895/ticks80983903 ePE1943430/73636973 iguais | Reinício desses Chromes não explica esta ocorrência |
| Uma reentrada regular chegou ao gov.br, um pedido foi bloqueado pelo guarda | Há perda de reutilização/SSO, mas rota do bloqueio não foi capturada; não assumir causa só do órgão |
| Rodadas seguintes pausadas com `requisicoes_nesta_rodada=0` | Sem repetição de login ou navegação após a primeira recusa |

**Hipóteses abertas:** teto fixo da sessão/credencial, GET sem renovação do estado no servidor,
atividade que não conta para o prazo de inatividade, expiração doSSO ou guarda recusando
recurso auxiliar. Semheaders/Location/Set-Cookie da primeira falha, não escolher uma causa.
O intervalo próximo de uma hora desde recuperação19h19 é pista para experimento, nãoTTL.
Não atribuir essa falha ao fechamento21h: ocorreu antes. Falhas fora da janela continuam
separadas de autenticação. Nenhuma certidão emitida para manter sessão.

Código de telemetria: `rede-manutencao.mjs` registra sórotas públicas/status/atributosSet-Cookie/
requisições bloqueadas, semURLquery/corpos/valores de cookies. `exclusao.mjs` permite trava
comum com emissor/sonda/mantenedor, sem expirar trava por tempo.26testesNode de serviço,
mantenedor, exclusão e telemetria passaram no host; regressãoNode noCJF também aprovada.
Telemetria implantada21h45 na unidadeisolada, mantendo a pausa/zero rede: não recompõe a
cadeia antiga nem mede renovação nova. `verificacao_rede_em` separa uma rodada real de rede
de atualização deestado pausado (null para falha antiga sem esse campo). **Exclusão no emissor
3018 ainda não implantada**; processo continua na releasepreservada, evitando desconexãoPE.

Arquitetura preparada: unidade`oficialdata-sefaz-sp-dedicado.service.in`, SPsomente/porta3022,
mesmo Chrome/perfil9346 e estado privado; **não iniciada**. Objetivo é permitir manutenção do
atendenteSP sem soltarPE, com uma posse de perfil e uma operação por vez. A transferência
depende de liberação explícita do dono3018, verificaçãoPID/início e troca do endereço sóSP;
nunca apagar a trava, copiar perfil vivo ou reiniciarChrome para forçar. Processo dedicado
melhora isolamento/recuperação técnica; não remove limite ou autenticação impostos pelo órgão.

Alternativas oficiais revisadas: o [SIDEB vigente](https://portal.fazenda.sp.gov.br/servicos/certidoes/Paginas/Certidao-Unica-de-Debitos-Sefaz-PGE.aspx)
declara acesso gov.br prataou superior; não documenta nessa página API máquina-a-máquina ou
renovação delegável. [LoginÚnico](https://acesso.gov.br/roteiro-tecnico/iniciarintegracao.html)
orienta sessão própria do serviço consumidor; não concede ao RPA credencial/refresh do cliente
SIDEB. Autenticação por certificadoICP-Brasil existe no gov.br, mas sua aceitação/automação
para esta sessão e produto não foi homologada; não contornar2FA. eCND legado é outro escopo/
validação histórica, não substituto automático da certidão única. Integração oficial específica
ou renovação oficialmente suportada continua a investigar; ausência nessas páginas não prova
inexistência. Não entrar emMGP/pendências de terceiros sem escopo correspondente.

Log03/11 — pedido deVNC para simples restabelecimento retirado; acesso temporário próprio
encerrado20h39, sem autenticação humana nova confirmada. Próximo experimento só depois da
captura implantada: distinguir qual camada recusa e se há renovação nativa permitida, sem ato
emissor ourelogin emloop. Causa, recuperação pós-falha e24/7 permanecem pendentes.

## Comparação passiva das camadas —03/11,22h19–22h39

Sem navegar/autenticar, leituraCDP local com trava comparou os metadados das camadas:
SIDEB mantémFedAuth/C1–3; SSO-SEFAZ temFedAuth/C1–2 eASP.NET_SessionId; IDP-SP tem
AUTH_SESSION_ID. Esses cookies são de sessão no cliente, semExpires persistente informado;
não comprovam validade nem prazo no servidor. Outrosnomes/valores/caminhos identificadores
foram omitidos. O inventário atual não reconstitui os cookies SSO/Location/Set-Cookie que
faltam na captura20h22. Logo, **não determinou em qual camada ocorreu a perda**.

A telemetria agora registra `camadas_autenticacao.antes/depois`, atributos, alteração booleana,
cadeiaHTTP e bloqueios sanitizados. Implantada22h32, mantendo pausa/zero rede, na release
`a8e8350715f07cd8` do mantenedor isolado; somente `manter.mjs`/`camadas.mjs` alterados emrelação
à release viva anterior. Configuração/dependências antigas preservadas. Timerativo;28ciclos
pausados sem rede nafotografia22h39,13leituras autenticadas históricas e mesmos PID/inícioSP/PE.
Nenhuma nova autenticação solicitada, renovação comprovada ou emissão de manutenção.

Experimento necessário antes de solicitarVNC: captura jáimplantada deve acompanhar uma
entrada regular e a próxima perda natural, comparando freshGETautenticado/DOM, redirecionamentos,
atributosSet-Cookie e as quatro camadas; uma única reentrada permitida, pausa na recusa.
Critério: localizar a camada/rota que interrompe o reuso e verificar se o fluxo oficial oferece
renovação automática efetiva. NovoHTTP200, cookie presente ouSet-Cookie sozinho não encerram
a medição. Não forçar expiração, repetir login ou permitirPOSTemissor para sustentar sessão.
Este relatório não solicita outro login só para restabelecer.

Autonomia24/7 continua **não comprovada**. Também não foi provada exigência de login humano
periódico por política do órgão: a causa da ocorrência permanece aberta. SP dedicado 3022 está
preparado, sem ativação/transferência do perfil3018; melhora isolamento de operação, não renova
credencial oficial. A página oficialSIDEB continua exigindo gov.br prata+ e não documenta ali
API deintegração/renovação delegável. Buscar canal oficial suportado, inclusive certificado se
aceito para o produto, continua alternativa a homologar; nenhum é hoje substituto autônomo
validado. PerfisSP/PE e exclusão ainda não implantada no emissor 3018 preservados. Log03/11 —
metadados porcamada ampliados e aplicados em pausa; causa/recuperação/24/7 pendentes.

## Diagnóstico possível e experimento delimitado —03/11,23h50

A pausa não produz observações novas do servidor. Portanto esta frente **não está em
“observação de sessão” enquanto pausada**: está aguardando o experimento específico abaixo.
O contador do timer confirma o registro da pausa, não mede autenticação ou recuperabilidade.

| Pergunta | O que os registros permitem concluir | Evidência ainda necessária |
|---|---|---|
| Houve reinício do Chrome ou perda do perfil? | PID/inícioSP/PE iguais eFedAuth preservados nessa ocorrência; não explicam a transição observada | Nenhuma reinstalação/relogin para repetir esse fato |
| O mantenedor estava executando? | 13leituras autenticadas/intervalo máximo308s; formulário/Sair da resposta, além deHTTP200 | Não prova queGETrenova a autenticação no servidor |
| Quando o reuso deixou de funcionar? | Entre20:17:04.799 e20:22:07.260; 51min14,203s entre sucessos anteriores | Não éTTL nem prova de limite fixo de1h |
| Qual camada recusou primeiro? | Resultado terminal gov.br/login euma requisição bloqueada; rota antiga ausente | Cadeia302/Location e cookies efetivamente enviados/recusados no momento |
| Foi inatividade, prazo fixo ou falha deSSO? | Hipóteses abertas; permanência dos cookies não fecha nenhuma | Respostas/renovação nativas pareadas e eventual sinal declarado pelo servidor; uma amostra isolada pode continuar insuficiente |
| É obrigatório login humano periódico? | Ainda não comprovado como política do órgão | Perda sobcaptura e reentrada oficial sem recuperação, separada de erro do nosso guarda |

Telemetria foi completada com sequência/pedidos públicos, Location sanitizado porhost/rota,
nomes e bloqueios de cookies efetivamente enviados e reconhecimento de hosts auxiliares
captcha sem path/query. Valores de cookies/corpos/token nunca registrados. Aplicada23h28
no mantenedor pausado/release`261934f12724de9b`;zero navegação/3018 ouChrome reiniciados.
Diferença efetiva da implantação foi somente`rede-manutencao.mjs`, dependências anteriores
preservadas. Contador do script foi corrigido para nomear esse arquivo, não manter/camadas.

**Experimento1 preparado/agendado:** unidade `oficialdata-sefaz-sp-experimento.service`/
timer de uma ocorrência para **04/11/2026 às06h05BRT**. `experimento.mjs` valida dia útil06–21,
PID/início/perfil/porta, ausência deato eociosidade3018 duas vezes, usa trava deoperação e
reserva durável que impede retry. Uma única entrada regular sem login/emissão; captura as
camadas/redirects/Set-Cookie/cookies enviados/bloqueios. Fecha só a aba própria e mantém a
pausa do mantenedor. Resultado em`/estado/sefaz-sp/experimento-20261104/resultado.json`.
Não executado nesta rodada noturna; não tratar plano como prova de recuperação.

Critério de conclusão: se formulário/Sair/fresh200, reuso nativo funcionou **nesse momento**;
sechegar ao login, localizar camada terminal e comparar cookies enviados/redirecionamentos/
recursos bloqueados. Seemissor ocupado/identidade mudou, adia semrede. Seindeterminado,
registrar causa técnica e não repetir. Nenhum resultado isolado comprova24/7.

**Só então considerar nova autenticação humana**, com hipótese de medição da próxima perda:
um login supervisionado comcaptura armada dentro da janela, no máximo95min deleituras
sememissão a cada5min, uma reentrada nativa na primeira recusa eparada. Permitirá distinguir
remoção/bloqueio cliente, expiração SIDEB e falha deSSO; semsinal servidor, prazo fixo versus
inatividade ainda pode exigir outro desenho. Esse acompanhamento de95min é protocolo de
experimento, não executor ativo nesta rodada. Não pedir login sópara restaurar o serviço.

Autonomia24/7 segue pendente; ambienteSPdedicado preparado, semtransferir perfil3018/PE,
resolve isolamento mas não impõe renovação ao órgão. Páginaoficial exige gov.br prata+ e
não oferece ali contratoAPI; roteiroLoginÚnico prevê sessão própria de cada serviço.
Nenhuma alternativa autônoma oficial foi homologada. Sem contornar2FA, alterar controles,
certificado ou autenticação repetitiva. Log03/11 — diagnóstico delimitado, lacuna de captura
corrigida eexperimento útil agendado; pausa preservada e nenhum novo login solicitado.


## Conferência do experimento — 04/11,01h02 BRT

**Ainda não venceu.** Timer ativo, NextElapse04/11/2026 06:05BRT; serviço inativo sem
ExecMainStartTimestamp/ExitTimestamp e sem resultado.json. Result=success padrão não prova
execução. Agora é antes das06h05, portanto não é disparo perdido e não há motivo para reagendar.
Pausa do mantenedor preservada. PID/início/perfilSP ePE continuam os mesmos. Nenhum login novo.

A execução futura deverá comparar freshGET autenticado, cookies efetivamente enviados e
cadeiaSIDEB→SSO→gov.br. Enquanto não ocorrer, não há prova nova de SIDEB expirado comSSO válido,
renovação ou recuperação automática. O intervalo20:17–20:22 continua só janela observada, nãoTTL.
Requisito24/7 ainda pendente; não pedir humano só para restabelecer temporariamente.

Página oficial [Certidão Única](https://portal.fazenda.sp.gov.br/servicos/certidoes/Paginas/Certidao-Unica-de-Debitos-Sefaz-PGE.aspx)
reconferida: acessoSIDEB gov.br prata+, sem contratoM2M/renovação delegável anunciado ali.
Isso não prova inexistência de integração oficial. Módulo Gestor de Procurações é citado para
relatório de pendências por terceiros; delegação não comprova autenticação autônoma. Nenhuma
alternativa oficial24/7 foi homologada. Ambiente dedicado resolve isolamento, não impõe prazo
ou renovação ao órgão. Sem emitir, reautenticar ou contornar controles. Log04/11 — agendamento
futuro confirmado; diagnóstico permanece aguardando a captura delimitada, sem pausa fictícia.


## Conferência04/11,01h57 BRT

Timer06h05 continua futuro/ativo; serviço sem ExecMainStartTimestamp/ExitTimestamp e sem
resultado.json. Nenhum reagendamento ou login. PID/início/perfilSP ePE conferem; mantenedor
pausado, portanto nenhuma nova observação de autenticação do servidor foi produzida. Não
inferir SIDEB/SSO válidos de processo vivo. Próximo passo continua analisar a captura única
após o horário, sem repetir entrada se indeterminada. Log04/11 — relógio e estado reconferidos,
sem transformar espera em diagnóstico de TTL/renovação/autonomia24/7.


## Resultado do experimento04/11,06h05 — análise17h40 BRT

A unidade executou06:05:05–06:05:12 BRT/exit0. Resultado observado06:05:12.869, reserva e
resultado preservados em `/estado/sefaz-sp/experimento-20261104`. Não houve falta de disparo,
reagendamento, login, emissão ou tentativa posterior para restabelecer o serviço.

Cadeia medida: SIDEB/EmitirECND **302** → IdentitySEFAZ **302** → IDP-SP/OpenID **303** →
gov.br/authorize, com transição posterior **302/login** → loginHTTP200. Estado terminal
AGUARDANDO_INTERVENCAO_HUMANA, formulário=false/Sair=false/mesma_rota=false/login=true.
O HTTP200 era da página de login. Zero requisições bloqueadas pela guarda; renovação no
servidor NÃO_COMPROVADA. Não interpretar cópias de resposta/ExtraInfo na telemetria como novas
entradas regulares; o experimento foi reservado uma vez e realizou o fluxo nativo delimitado.

FedAuth/FedAuthC1/C2/C3 do SIDEB foram efetivamente enviados sem bloqueios de domínio/caminho;
FedAuth/C1/C2 e ASP.NET_SessionId adequados à rota de SSO também foram enviados. Cookies de
outros escopos bloqueados por DomainMismatch/NotOnPath são esperados, não perda global do jar.
IDP enviou AUTH_SESSION_ID e recebeu outro; isso é estado de fluxo, não prova de autenticação
renovada. No gov.br os eventos de cookies enviados capturados estão vazios, embora o inventário
local conserve cookie de infraestruturaINGRESSCOOKIE. Não inferir uma sessão gov.br válida de
cookie de infraestrutura ou da existência de outros cookies omitidos por privacidade.

**Conclusão limitada:** a credencial local do SIDEB não foi suficiente e a reentrada oficial
não recuperou silenciosamente SIDEB/SSO nessa manhã. “SSO ainda válido que recupera SIDEB” não
foi demonstrado. Perda total de cookies no cliente e bloqueio do nosso guarda não explicam
esta execução. A captura não revela o TTL interno nem por que a sessão perdeu validade entre
20:17–20:22 na noite anterior; nessa perda inicial faltava a mesma cadeia completa. Tampouco
prova política do órgão obrigando autenticação humana periódica.

A pausa do mantenedor e os perfis foram preservados. Não usar novos logins como correção
operacional provisória. **Autonomia24/7 segue não atendida.** Ambiente dedicado prepara
isolamento, sem criar direito de renovação no órgão. Alternativa oficialM2M/renovação delegada
continua a confirmar com contrato da SEFAZ; não há alternativa autônoma homologada nem fallback
pago ativado. Para uma nova autenticação ser útil, o experimento já descrito deve capturar a
próxima perda desde o início autenticado e a única reentrada, com pausa imediata na recusa;
sem acompanhamento e captura prontos, não pedir VNC. Nenhum login solicitado nesta análise.
Log04/11 — experimento executado analisado; cookies enviados/recusa/SSO distinguidos, sem
prometer TTL, sessão permanente ou autonomia.


## Mecanismos oficiais investigados — 04/11/2026, sem nova autenticação

O experimento06h05 **executou e a recuperação silenciosa falhou**, conforme a seção anterior:
SIDEB/SSO enviaram os cookies e terminaram no login gov.br. Não é prova deTTL fixo, causa da
perda20:17–20:22 ou exigência periódica universal de intervenção humana. O timer consumido não
foi reagendado; o mantenedor continua pausado. Não contabilizar essa pausa como observação de
sessão autenticada nem solicitar login apenas para restabelecer o serviço temporariamente.

Consultas públicas, sem cookies, tokens/client_secret ou chamadas de autenticação:

| Camada | Evidência oficial lida | O que permite concluir |
|---|---|---|
| Gov.br | [DiscoveryOpenID](https://sso.acesso.gov.br/.well-known/openid-configuration): authorization_code e client_credentials; sem refresh_token anunciado | Não há refresh upstream anunciado. client_credentials não autentica automaticamente um cidadão prata+ no SIDEB |
| IDP-SP | [DiscoveryOpenID](https://idp.sp.gov.br/auth/realms/idpsp/.well-known/openid-configuration): refresh_token/client_credentials e offline_access no realm | O broker tem esses mecanismos; não demonstra concessão deles ao cliente SIDEB/SEFAZ ou renovação do gov.br associado |
| SIDEB | [Contrato público SEFAZ/PGE](https://portal.fazenda.sp.gov.br/servicos/certidoes/Paginas/Certidao-Unica-de-Debitos-Sefaz-PGE.aspx) | Continua indicando gov.br prata+. Não publica ali credencial M2M/API emissora delegável |
| Certificado | [Login oficial por certificado](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br/duvidas-na-conta-gov.br/duvidas-no-login-com-certificado-no-gov.br) | Alternativa oficial de autenticação a medir; identifica oCPF do certificado e não assegura dispensa de2FA |
| Dispositivo confiável | [Orientação oficial2FA](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br/duvidas-na-conta-gov.br/ativar-a-verificacao-em-duas-etapas) | Opção do titular para o navegador; não significa sessão permanente ou renovação do SIDEB |

O texto indexado do manual antigoIDP-SP descreve umahora para o access_token upstream e
reautenticação, semrefresh gov.br. O download oficial redirecionou para404 nesta conferência;
não usar esse material histórico para atribuir umahora aoTTL do SIDEB atual. Os metadados
públicos atuais foram arquivados integralmente; zero chamadas aos endpoints de emissão/token.
Ausência de escopoSIDEB na lista pública não prova inexistência de uma integração contratável.

### Alternativa sustentável e condição para implementá-la

RPA/perfil exclusivoSP é a arquitetura indicada para isolar fila/credencial/estado, mantendo
os perfisSP/PE atuais intactos. Deve usar volume privado cifrado, titular/escopo explícitos,
exclusão mútua por credencial e pedido, checkpoint/recuperação só de download e sinais separados
de processo, autenticação e entrega. Uma recusa/MFA pausa a rotina e impede loops; não emitir
para sustentar sessão. **Ambiente dedicado sozinho não renova autenticação no órgão**.

Antes de qualquer implantação autenticadora, falta um destes contratos/provas: (a) credencial
oficial delegada para o recursoSIDEB, com audience/scopes, grant/refresh efetivamente concedidos,
limites/horários e tratamento da sessão upstream; ou (b) fluxo oficial de certificado em perfil
dedicado, com titular/autorização e tratamento permitido de2FA/dispositivo confiável, validando
renovação após expiração e falha. Nenhum dos dois está homologado. Não reutilizar credenciais de
outro clienteOAuth, copiar sessão pessoal para múltiplos workers ou alterar os controles do2FA.
Não houve nova solicitação de login, uso de certificado, perfil novo ou transferência de chaves.
**Autonomia24/7 permanece bloqueada**, sem alternativa autônoma oficial já comprovada.
Log04/11 — mecanismos oficiais do realm e upstream distinguidos; bloqueio agora é concessão/
renovação do clienteSIDEB, não mera ausência de navegador. Perfis preservados/gates fechados.

- 2026-12-06 — Certidão Única SIDEB localizada no catálogo por PGE-SP na chave estadual existente. Piloto limitado aos dois CNPJs medidos. Suíte local com 10 testes aprovados, sem nova emissão externa.

- 06/12/2026 — SIDEB: reconexão ao Chrome dedicado antes da emissão quando o transporte cai. Teste local cobre perda de conexão e ato anterior pendente. Monitor de autonomia parado desde 23/11; login atual não comprovado.
- 06/12/2026 — Inclusão individual autorizada no piloto SIDEB para o alvo do lote 1268. Após preparar o navegador, o serviço informou AGUARDANDO_HUMANO. Nenhuma emissão iniciada.

## 06/12/2026: emissor SIDEB preparado para a Certidão Única do lote 1268

Sem emissão, sem login e sem tocar o SIDEB (domingo, fora da janela).

| Peça | Estado |
|---|---|
| Atendente 3018 (`oficialdata-sefaz-estaduais.service`) | release `8853a29f-b84222ecb314` (snapshot da `main` com #213/#214/#215 e manifesto SHA256 conferido); unit anterior guardada em `.bak-20261206-16dee0cb-a834f7617ce8`; testes Node SP/PE/estaduais 203/203 |
| Trava `oficialdata-sp-operacao.lock` | era de 02/11, sem processo dono (o atendente antigo morreu no restart do `rpa-1` em 21/11); removida |
| Chrome SP | perfil `sefaz-sp-isolado-20261102`, display `:95`, CDP `127.0.0.1:9346`, aba em branco; `Singleton*` antigos removidos |
| `POST /sefaz-sp/preparar` | `CONEXAO_EXISTENTE`; gate continua fechado |
| PE / AP | PE segue `AGUARDANDO_HUMANO` (Chrome de PE não roda desde 21/11); AP usa Chrome descartável |

**Falta, em dia útil 06h–21h:** login humano no gov.br por VNC no `:95` (x11vnc + DNAT/DOCKER-USER
para o IP do operador, como em `ferramentas/login-humano-vnc.sh`), conferir o SIDEB autenticado e
emitir a Certidão Única do alvo do lote 1268. Rollback: restaurar a unit `.bak`, `daemon-reload`,
reiniciar só o atendente.

### 07/12/2026: Certidão Única consultada, resultado positiva

Login humano por certificado no `:95`. A consulta saiu às 18h59 (a sessão das 14h20 já tinha
caído pelo teto de 1 h) e o SIDEB respondeu `CertidaoEmitida?...&resultado=Positiva`: com débito
vinculado ele não emite certidão nem oferece "Baixar eCND", e "Ver Débitos" só abre com procuração
(MGP). O robô tratava qualquer retorno sem "Certidão emitida com sucesso" como indeterminado e
travava SP com `ato-a-conferir.json`.

Desde então `capturarSp` reconhece a positiva quando URL (`resultado`, `cnpj` = base do alvo,
`dataHora`) e texto da origem concordam, e o serviço devolve `estado: POSITIVA`,
`certidao_emitida: false`, `motivo_origem: DEBITOS_VINCULADOS`, sem PDF e sem `idConsultaPGE`;
o marcador sai e o pedido fica `CONCLUIDO`. Naquela versão, o transporte Laravel ainda
levava a positiva a `retry`. O provider atual entrega **Positiva** e a API mantém a
cobrança após confirmar a resposta da origem.

### 08/12/2026: relogin automático e fonte própria pronta (gate fechado)

O teste de relogin pelo e-CNPJ com o desafio classificado pelo 2Captcha passou no SIDEB (2 rodadas,
R$ 0,04, ~46 s; [smokes](smokes.md)). Com isso:

| Peça | O que faz |
|---|---|
| `src/sefaz-sp/relogin.mjs` | Abre `EmitirECND` numa aba própria, espera o Login Único e chama `criarReloginComFreio` (grupo `sefaz-sp`, livro e teto mensal compartilhados em `/estado/govbr-manter`). Sessão viva não gasta. Endpoint CDP lido do `/json/version` local (o Chrome de porta fixa não grava `DevToolsActivePort`) |
| `servico.mjs` | Pedido que encontra a sessão caída (antes do marcador do ato) reloga uma vez e emite na mesma aba. Login recusado devolve `RELOGIN_FALHOU` sem marcador. Fora de dias úteis 06h–21h devolve `FORA_DO_HORARIO_ORIGEM` sem conectar |
| `ato.mjs` | Fim do piloto de 3 CNPJs: qualquer CNPJ numérico com DV válido |
| Laravel | `SefazSpCertidaoProvider` aceita CNPJ válido, transforma `POSITIVA` em veredito Positiva (sem PDF, R$ 0 de origem), repete `FORA_DO_HORARIO_ORIGEM`/`RELOGIN_FALHOU` e registra aviso no log quando o relogin falha; `RpaClient` deixa `POSITIVA` passar na rota SP |

Produção precisa, no atendente 3018: `RPA_RELOGIN_AUTOMATICO=1`, `TWOCAPTCHA_KEY`,
`RPA_SEFAZ_SP_RELOGIN_MODULO` e `RPA_SEFAZ_SP_CDP_MODULO` (caminhos em `ferramentas/` da release).
Sem qualquer uma o serviço continua esperando o humano. Abrir para clientes = gate
`cnd_estadual_direta_sp` + `RPA_SEFAZ_SP_BASE_URL`, depois de uma emissão real pelo caminho novo.

Emissão real pelo caminho novo em 08/12/2026, 10h22: relogin automático e negativa em 77 s. O PDF
mudou o formato da data para dia/mês; `CertidaoSpDocumento` aceita dia/mês ou mês/dia, desde que o
instante case com o `dataEmissao` do link ([smokes](smokes.md)).

**Aberto para clientes em 08/12/2026** (Felipe): gate `cnd_estadual_direta_sp` descomentado e
`RPA_SEFAZ_SP_BASE_URL=http://rpa:3018` (já no `.env`). Endpoint `cnd-estadual-sp` na faixa própria.
Só CNPJ; CPF de SP continua pela revenda. Fechar: comentar o gate, `route:cache` e reciclar workers.

**CPF pela fonte própria (08/12/2026, PR seguinte):** o formulário tem `tipoDocumento=CPF` e o campo
`#cpf` (11 dígitos), que só fica visível depois da troca do tipo. O robô escolhe o tipo pelo DV
(`planoSp`), digita os 11 dígitos e confere a positiva pelo parâmetro `cnpj` da URL, que leva o CPF
inteiro. O PDF imprime `CPF: 000.000.000-00` e a data em dia/mês. O `numeroDocumento` do link de
download para CPF foi suposto igual ao CPF inteiro; confirmado na emissão do CPF do dono às 14h55.

**Aviso ao admin (09/12/2026):** `AvisarFalhaSefazSpAdminJob` manda WhatsApp ao número administrativo
(`trial.aviso_admin_whatsapp`) quando o relogin falha, o atendente não responde ou aparece trava de
ato a conferir, no máximo um aviso por motivo por hora. `sefaz-sp:vigiar` roda de hora em hora
(07h–21h) e só lê `GET /sefaz-sp/estado`: sessão caída é normal e não avisa. Desde 21/12/2026 há
também o aviso **único** `CPEN_PRIMEIRA`: no primeiro pedido real de positiva com efeito de negativa
(com PDF, sem PDF ou com falha de conferência), o admin recebe uma mensagem para conferir a entrega.
O download desse PDF só foi provado em teste; a marca fica no cache por anos e o aviso não se repete.
