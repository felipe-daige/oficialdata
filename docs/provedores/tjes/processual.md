---
status: em-andamento
atualizado: 2026-11-08
owner: OficialData
tags: [judicial, tribunal, tjes, rpa, sessao]
---

# TJES — cobertura processual (sessão logada 🟢 desde 08/11/2026)

[Visão geral](README.md) · [Fontes](fontes.md) · [Smokes](smokes.md) ·
[DJEN por número e nome](../../produtos/monitoramento-processos/djen-por-numero-e-nome.md)

## Por que o ES precisa de sessão, e os outros PJe não

Nos outros tribunais o PJe entra por **caminho público**: `PjeConsultaPublicaProvider` (TJDFT,
TJBA, TJMG — a Consulta Pública do tribunal, sem login) ou a **API `pjekz`** (os TRTs, leitura por
número). O TJES fechou os dois:

- `ConsultaPublica/listView.seam` → **`300`**: *"a consulta deve ser realizada na base nacional do
  CNJ"* → `portaldeservicos.pdpj.jus.br` (gov.br);
- `login.seam` e `ConsultaProcesso` → **`405` + verificação humana** (CloudFront);
- PJe é **2.6.1 clássico** (Seam): `pjekz` → `404`, `/pje/api/v1/...` → `404`;
- não existe host separado de 2º grau (`pje2g`, `pjesg`, `pje1g`, `eproc`, `projudi` do TJES **não
  resolvem** no DNS — medido em 05/11/2026).

Logo, no ES o acervo por documento só existe **logado**.

## O que já cobre o ES sem sessão nenhuma

| Caminho | Entrega | Estado |
|---|---|---|
| **Certidões** (3 chaves) | nada consta / impedimento com contagem | 🟢 vendendo |
| **DJEN por número** | intimações com data (o que move prazo) | 🟢 `djen:varrer-numeros` |
| **DJEN por nome** | processos onde o nome foi intimado, com `confianca` | 🟢 `djen:descobrir-por-nome` |
| **DataJud por número** | andamentos oficiais | 🟡 índice `api_publica_tjes` existe; 429/timeout em 05/11 |

## 🟢 Logado em 08/11/2026 ~04h

Sequência que funcionou, na ordem: Felipe resolveu a **verificação humana da AWS WAF** no VNC 5907 →
piloto clicou "Certificado digital" → **PJe Office** assinou (a senha do A1 foi digitada à mão por
ele no diálogo Swing) → Keycloak pediu o **cadastro de TOTP** e o vigia leu `totpSecret`, calculou o
código e submeteu no mesmo ciclo → `Painel/painel_usuario/listView.seam` abriu. Segredo e URI
`otpauth://` em `/estado/totp-secret.txt` e `/estado/totp-otpauth.txt`.

Keep-alive de pé, relatando `VIVO` no painel de sessões (sinal `pjetjes`).

🔴 **O toque do keep-alive é NAVEGAÇÃO, não `fetch`.** Medido no mesmo dia, na sessão logada:
`fetch('/pje/Painel/painel_usuario/listView.seam')` devolve **404**, `login.seam` e
`ConsultaProcesso` devolvem **405** (e esta última ainda redireciona para `login.seam?cid=`). O
CloudFront do TJES recusa o que não é navegação de página — só `Page.navigate` prova sessão viva.

⚠️ **Relogin ainda não é autônomo:** `/estado/a1-senha.txt` continua inexistente, então o
`pje-senha-vigia.sh` não tem o que digitar e a próxima assinatura volta a parar no diálogo
"Informe a senha". Criar o arquivo fecha essa ponta (comando abaixo).

## 🔴 21/11/2026 — login técnico OK, PJe recusa o responsável pela PJ

Depois de um restart do contêiner, o login inteiro voltou a funcionar sem pessoa, menos a AWS WAF:
certificado → senha do A1 (`/estado/a1-senha.txt` existe desde 21/11) → TOTP. Mas o PJe devolve
`/pje/publico/usuario/cadastro.seam`: **"Não foi possível confirmar os dados do responsável pela
pessoa jurídica, por favor, entre em contato com o suporte do tribunal."** Em 08/11 o mesmo
certificado abria o painel; a versão do PJe mudou em 19/11 (`2.6.1.0.4.0`). Não é contornável por
robô — depende do suporte do TJES. Correções técnicas do dia:

- o restart apaga `/var/www` (fora do volume): o PJe Office perde a config. O certificado foi
  recadastrado por "Configurar um novo certificado → A1" apontando
  `/dados/app/private/certificados/sistema/fdd-63112970000107.pfx`; cópia da config em
  `/estado/home/.pjeoffice-pro/pjeoffice-pro.config.var-www`;
- 🔴 o `input[name=totpSecret]` do Keycloak é o segredo **cru**; o vigia o decodificava como base32 e
  o cadastro do TOTP dava "Código inválido" em loop. Corrigido (`pje-tjes/2fa-vigia.mjs`, confere o
  vetor da RFC 6238). O cadastro de 21/11 trocou o segredo: a URI antiga do celular não vale mais;
- "Autorização de site" do PJe Office respondida com "Sempre" para `sso.cloud.pje.jus.br`.

## Login por certificado — estado em 06/11/2026

Decisão do Felipe em 05/11: **login por certificado A1** (não gov.br). O que se descobriu em 06/11
mudou o desenho: **PJe 2.x não autentica certificado por mTLS do navegador** — quem assina é o
**PJe Office**, agente Java do CNJ em `http://localhost:8800` (contrato capturado do `pjeOffice.js`
do próprio Keycloak). A política `AutoSelectCertificateForUrls` não participa do fluxo.

| Peça | Onde | Estado |
|---|---|---|
| Nó | `oficialdata-rpa-tjes-1` (imagem `rpa-20261106-tjes-office-b-amd64`), volume `rpa_tjes_estado` | 🟢 de pé |
| Tela | Xvfb `:99` + `matchbox-window-manager` (sem WM o diálogo Swing abre EM BRANCO) | 🟢 |
| VNC | `5907`, DNAT só do IP do notebook do dono | 🟢 |
| PJe Office | 2.5.16u em `/estado/pjeoffice-pro` (`./pjeoffice-pro.sh`); responde `200 image/gif` em `localhost:8800` | 🟢 |
| Certificado | A1 em `/var/www/A1.pfx` — o seletor do Java resolve `user.home` pelo `/etc/passwd`, não pelo `HOME` | 🟢 lido pelo agente |
| Chrome | perfil em `/estado/chrome-perfil`, egresso pela ponte residencial, `--proxy-bypass-list='localhost;127.0.0.1;[::1]'` | 🟢 |
| Ponte CDP | `/estado/cdp-ponte.mjs` → `127.0.0.1:9333`; CLI `/estado/cdp.mjs`; cliente `/estado/pje-cdp.mjs` | 🟢 conectada |
| Piloto | `/estado/pje-piloto.mjs` — clica "Certificado digital" com mouse de verdade | 🟢 rodando |
| Vigia 2FA | `/estado/pje-2fa-vigia.mjs` — lê `totpSecret`, calcula o código e submete no mesmo ciclo | 🟢 rodando |
| Vigia da senha | `/estado/pje-senha-vigia.sh` — digita a senha do A1 no diálogo "Informe a senha" | 🟡 espera `/estado/a1-senha.txt` |
| Keep-alive | `/estado/pje-tjes-manter.mjs` (8 min, grava `/estado/pje-tjes-sessao.json`) | ⚪ subir depois do login |

🔴 **Toda conexão WebSocket nova ao Chrome dispara "Permitir a depuração remota?"**, que é clique
humano (ou `xdotool`). Por isso existe a ponte: ela segura UMA conexão consentida e todo o resto
(piloto, vigia, keep-alive, sessão futura) fala com ela por HTTP em `127.0.0.1:9333`. Script que
abrir WebSocket próprio volta a pedir clique — não fazer.

🔴 **O PJe Office pede a senha do A1 a CADA assinatura** e não tem chave de config para guardá-la
(o `pjeoffice-pro.config` só tem `list.a1`, `default.repository` e `auth.strategy`). O vigia da
senha resolve isso digitando por `xdotool type --file`, então a senha não aparece em argv nem em
log — mas exige o arquivo:

```bash
grep '^CONSULTAS_A1_SENHA=' /var/www/html/.env | cut -d= -f2- | tr -d '\n' \
  | docker exec -i oficialdata-rpa-tjes-1 sh -c 'cat > /estado/a1-senha.txt && chmod 600 /estado/a1-senha.txt'
```

### O passo que ainda é humano: a verificação da AWS WAF

`login.seam` cai em **"Vamos confirmar que você é humano"** (AWS WAF, grade 3×3 do tipo "escolha
todas as cadeiras"). É o único ponto do fluxo que um agente não vence sozinho — a política do
assistente barra resolver bot check. Fluxo humano: VNC `5907` → clicar **Iniciar** → marcar os
quadros → **Confirmar**. Depois disso o piloto segue sozinho: certificado → agente assina → senha
digitada pelo vigia → Keycloak → TOTP.

### Cadastro do TOTP (2FA do Keycloak)

O Keycloak do PJe exige cadastrar TOTP (`required-action?execution=CONFIGURE_TOTP`). O segredo está
no campo oculto `input[name=totpSecret]`; o vigia grava em `/estado/totp-secret.txt`, escreve a URI
`otpauth://` em `/estado/totp-otpauth.txt` (para o celular do dono) e submete o código no mesmo
ciclo — a primeira tentativa, em 06/11 ~03h, morreu com *"Você demorou muito para entrar"* por ler
o segredo e submeter depois.

**TOTP é boa notícia:** é calculável, então o relogin é certificado + código nosso, sem humano —
diferente do gov.br, que precisa de captcha.

### Diagnóstico sem navegador (foi o que destravou 06/11)

O contêiner não tem `xwd`, `import` nem `curl`. Para ver a tela: subir um segundo x11vnc sem senha
na rede do Docker e puxar um frame com um cliente RFB mínimo em Python (host tem PIL):

```bash
docker exec oficialdata-rpa-tjes-1 x11vnc -display :99 -noshm -rfbport 5998 -listen 0.0.0.0 \
  -nopw -shared -forever -bg -o /estado/vnc2.log      # 5998 NÃO é publicado no host
```

Foi assim que se viu que (a) a página estava em `Ah, não! Código de erro: 9` (renderer morto, o que
explicava `timeout Runtime.evaluate` por 19 h) e (b) o diálogo de consentimento do CDP estava
aberto. Derrubar o 5998 quando terminar.

## Porta alternativa: PDPJ/JUS.BR (medida em 06/11/2026)

O próprio TJES manda consultar a base nacional. Portas medidas naquela noite, R$ 0,00:
`portaldeservicos.pdpj.jus.br/api/v2/processos` → **401** sem sessão (é a rota que devolveu um TJGO
com 157 movimentos e 9 partes em 15/10); `api.pdpj.jus.br` → **403** (credencial institucional, não
solicitada); DJEN → **200**, grátis; DataJud `api_publica_tjes` → timeout direto e **429 da própria
origem** pela saída residencial (fila do CNJ cheia, não é chave nem IP nosso).

A sessão gov.br do PDPJ está **caída desde 06/11 05:45**. Ferramenta pronta para medir o ES assim
que ela voltar: `docker/rpa/ferramentas/pdpj-medir-es.mjs` (em `/estado/govbr-manter/` no `rpa-1`),
que mede número → partes/movimentos e testa descoberta por CPF/CNPJ. Detalhe e tabela completa em
[CNJ](../cnj/README.md#portas-do-es-medidas--06112026-r-000).

## Pendências

- [x] **Verificação humana da AWS WAF** vencida em 08/11 pelo Felipe (VNC `5907`); é o único passo
      que não automatiza e volta a cada sessão nova.
- [x] `/estado/a1-senha.txt` criado em 21/11 (modo 600, a partir de `CONSULTAS_A1_SENHA`).
- [ ] 🔴 Suporte do TJES: "não foi possível confirmar os dados do responsável pela pessoa jurídica" (21/11). E-mail ao suporte enviado em 21/11; SIC protocolo 03940.2026.002954-54 (prazo 14/12): [pedido-suporte-pje.md](pedido-suporte-pje.md).
- [x] Cadastro do TOTP concluído em 08/11 (vigia). Falta levar a URI `otpauth://` para o celular.
- [x] **Sessão inscrita no painel** (06/11): `CatalogoSessoes` aponta o nó novo, o perfil e o passo
      humano real; `JuntasSessaoVigia::JUNTAS` ganhou o rótulo do sinal `pjetjes`; o keep-alive
      relata a cada ciclo em `POST /api/rpa/juntas/sessao`. Os scripts saíram do volume e estão
      versionados em `docker/rpa/ferramentas/pje-tjes/`.
- [x] Keep-alive de pé desde 08/11, relatando `VIVO` (sinal `pjetjes`).
- [ ] Atendente de leitura: por número (capa, partes, movimentos) e a busca por documento do PJe
      logado — é o que fecha o processual do ES.
- [ ] Se o agente abrir **seletor de certificado** além da senha, estender o vigia (hoje ele só
      conhece a janela "Informe a senha").
