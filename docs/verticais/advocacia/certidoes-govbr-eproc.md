---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [advocacia, certidoes, tjsp, tjsc, govbr, eproc, caminho-direto]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/estados.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# As certidões atrás do GOV.BR — eproc do TJSP e TJSC

> **Operação vigente em 21/12/2026.** O [§6](#6-estado-para-quem-pega) descreve a conferência
> pública do TJSP e o vigia de sessão do TJSP, TJSC e TJMS. O histórico abaixo registra
> a implantação por etapas.

> **Contexto de 12/09/2026.** A última frente do TJSP que ainda saía pela revenda, mais o TJSC inteiro. Quatro fontes,
> R$ 2,00 a R$ 0,66 cada, todas presas atrás de **uma** porta: conta GOV.BR nível **prata ou ouro**.
>
> **Handoff escrito em 2026-09-12**, depois de o SAJ do TJSP fechar (7 de 10 fontes do TJSP passaram a
> sair por caminho nosso — ver [`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md)).
> A conferência do TJSP já foi entregue (§2.1). O mecanismo de sessão persistida está ATIVO em
> produção pros DOIS tenants — TJSP e TJSC, ambos relogados em 2026-09-22 depois de a sessão do
> TJSP ter morrido por um bug de `runInBackground()` (corrigido) e de o import do TJSC ter achado
> um marcador de login específico demais do TJSP (também corrigido, imagem nova em produção).
> Script reusável (`docker/rpa/ferramentas/login-humano-vnc.sh`) elimina a fricção manual pra
> próximo tenant. O protocolo próprio do TJSP foi ligado em 29/09/2026 (§4.2.4).

> 🟢 **2026-09-18 — METADE DA FRENTE CAIU, e não era a metade que este doc esperava.** A **etapa 2
> das 3 do TJSP é NOSSA**: `certidoes.tjsp.jus.br/certidao/download` entrega o PDF a quem tem o
> número do pedido e o documento do titular, **sem login, sem GOV.BR e R$ 0,00** — inclusive para os
> pedidos que a REVENDA protocolou. Provado nos três que já existiam no banco: **2502822** (cível 1º
> grau, pedido #27), **2515707** (criminal, #29) e **2488753** (cível 2º grau, #23), baixados,
> lidos campo a campo e conferidos ponta a ponta pelo motor. Ver §2.1.
>
> **Efeito:** o ciclo caiu de **R$ 0,52 para R$ 0,28** nas três. O que resta da frente é só o
> PROTOCOLO — e é ele que precisa do GOV.BR.
>
> ⚠️ **A pergunta do §3 ("de quem é a conta?") já estava respondida, impressa no rodapé de toda
> certidão que entregamos:** *"Solicitado por: FELIPE DEVECCHI DAIGE - CPF: \*\*\*.036.521-\*\* Prata"* —
> e `consultas.govbr.login_cpf` é esse mesmo CPF. A credencial "de sistema" da revenda **é a conta
> pessoal do dono**. Internalizar o protocolo não troca o nome no documento: mantém.

> 🟢 **2026-09-19 — O MURO DO §3 CAIU: a sessão do gov.br se sustenta por toque, mecanismo 100%
> entendido.** Login humano real via VNC no `rpa-1`, cookie extraído e medido: funciona por `fetch`
> puro sem browser, e o próprio servidor declara o prazo — sessão Laravel rolante de **1 h**
> (`Max-Age=3600`). Toque a cada ≤60 min sustenta sem limite conhecido (30 batidas/10 h sem falha);
> sem toque, morre em ~1 h — medido, não suposto (matou às 19:04 uma sessão que expirava às 18:59).
> Não precisa de convênio nem de cliente OIDC (§4): é o mesmo padrão do `rpa:sessao-manter` do ONR,
> só que 4× mais frequente. Extrator e rotas versionados em `docker/rpa/src/tjsp-eproc/`; comandos
> Laravel e agendamento de 20 minutos entregues.
>
> 🟢 **2026-09-19 (noite) — ATIVADO EM PRODUÇÃO.** `tjsp-eproc:sessao-importar --tribunal=tjsp`
> rodado com sessão humana nova (2ª sessão de VNC do dia — a 1ª morreu no `--force-recreate` que
> instalou o mecanismo); jar confere e renova, expira **2026-09-20T01:38:56Z**;
> `tjsp-eproc:sessao-manter` testado manualmente e renovou. `Schedule::command('tjsp-eproc:sessao-manter')`
> roda de 20 em 20 min sozinho a partir de agora — nenhuma ação humana adicional necessária até a
> sessão cair de verdade (o que só acontece se o cron parar por >1h, ou se o gov.br revogar).
> ⚠️ Achado no meio da importação: o `Storage.getCookies` do CDP traz um cookie residual com nome
> **vazio** (mesmo artefato visto na medição de ontem) — o validador do `login.js` rejeita com
> `CREDENCIAL_INCOMPATIVEL` (regex exige nome não-vazio). Contorno usado: capturar via CDP à parte,
> filtrar esse cookie, importar por `--arquivo`/STDIN em vez de `--porta`. Se `tjsp-eproc:sessao-importar
> --porta=N` voltar a falhar com esse código, é o mesmo cookie — vale considerar tolerar
> nome vazio no filtro de `cookiesValidos()` (ele já ignora silenciosamente cookies fora de domínio;
> hoje só esse caso vira exceção dura) em vez de repetir o contorno manual toda vez.

## 1. As 4 fontes

| Chave | Tribunal | Preço hoje | Slug da revenda |
|---|---|---|---|
| `certidao_tjsp` | TJSP eproc 1º grau cível | R$ 2,00 | `tribunal/tjsp/pedido-civel` → `obter-cert-1grau` |
| `certidao_tjsp_civel_2grau` | TJSP eproc 2º grau cível | R$ 2,00 | idem, com `instancia=2` |
| `certidao_tjsp_criminal_eproc` | TJSP eproc criminal | R$ 2,00 | `tribunal/tjsp/pedido-criminal` → `obter-cert-1grau` |
| `certidao_tjsc` | TJSC (tribunal inteiro) | R$ 0,66 | a mais cara do catálogo |

🔴 **Não confundir com a família SAJ.** As 5 certidões de DISTRIBUIÇÃO do TJSP
(`certidao_tjsp_falencias`, `_inventarios`, `_civel`, `_criminal`, `_execucao_penal`) já são nossas
desde 2026-09-11/12 e vivem em `esaj.tjsp.jus.br/sco`, sem GOV.BR nenhum. Estas quatro são **outro
portal, outra base, outra autenticação**. Nenhuma linha do `SajCertidoesProvider` serve aqui.

🟢 **Elas se COMPLEMENTAM, e isso é do produto:** o rodapé da certidão 2488753 declara os feitos "nos
sistemas informatizados SAJ **e eproc**". Quem compra só a família SAJ leva METADE do 1º grau cível do
TJSP. Fechar esta frente não é economizar R$ 2,00 — é completar o documento.

🔴 **O TJMS TAMBÉM está nesta família — achado em 2026-09-22, não construído.**
`certidoes.tjms.jus.br` responde `200` e é o MESMO sistema (mesmo texto, mesma rota
`/identificarSolicitante`, até o logo errado do TJSP aparecendo no tenant do MS). E a certidão
596652 (`certidao_tjms`/`certidao_tjms_direta`, cível, já vendida pelo caminho SAJ) tem a MESMA
ressalva impressa: *"Esta certidão não relaciona processos do sistema EPROC, que deverão ser objeto
de certidão complementar própria."* — prova, não suposição, de que o TJMS repete o padrão do TJSP.
`docker/rpa/src/tjsp-eproc/login.js` tem `PORTAIS` hardcoded para `tjsp`/`tjsc` só; entrar o TJMS é
3º tenant do mesmo mecanismo (sessão gov.br própria, validador SSO do domínio do TJMS ainda não
identificado). Detalhe: [`certidoes-distribuicao-tjms.md`](certidoes-distribuicao-tjms.md) §3.1.
Nenhum código escrito; ganho imediato sem RPA novo é a ressalva no card, que hoje falta.

## 2. 🟢 O achado que define a frente: é UM problema, não quatro

Medido em 2026-09-12, do IP de produção, com `curl` e GET apenas — R$ 0,00, nenhum ato:

`certidoes.tjsp.jus.br` e `certidoes.tjsc.jus.br` são **o mesmo sistema**. Mesma página inicial
(10.189 e 10.227 bytes), mesmo `<title>Certidão</title>`, mesmo texto de orientação, e a MESMA rota de
entrada `/identificarSolicitante`. Os dois avisam, com essas palavras:

> *"Para registrar um pedido de certidão é necessário entrar com suas credenciais no gov.br.
> **IMPORTANTE: Seu nível no gov.br deve ser ouro ou prata.**"*

**Resolver o GOV.BR uma vez abre as quatro fontes.** É por isso que esta frente vale mais que a soma
das partes, e é por isso que o TJSC saiu da fila do SAJ e veio para cá.

### A diferença entre os dois (medida, não suposta)

| | TJSP | TJSC |
|---|---|---|
| `/identificarSolicitante` leva a | **`sso.acesso.gov.br/authorize`** — direto no GOV.BR | `sso.tjsc.jus.br` (**Keycloak** próprio) que então faz broker para o `gov.br` |
| `client_id` | `p-certidoes.tjsp.jus.br` | `certidoes.tjsc.jus.br` |
| Resposta do nosso egresso | `200` | `400` (o `session_code` do Keycloak morre fora do navegador) |

**Comece pelo TJSP:** ele fala OIDC direto com o GOV.BR, sem o salto extra. O TJSC tem um Keycloak no
meio, que é onde o `400` nasce — não é bloqueio de IP.

### O contrato que o TJSP publica na própria URL

```
https://sso.acesso.gov.br/authorize
  ?kc_idp_hint=gov.br
  &response_type=code                        ← OAuth2 / OIDC, authorization code
  &redirect_uri=https://certidoes.tjsp.jus.br/identificarSolicitante
  &client_id=p-certidoes.tjsp.jus.br
  &nonce=…&state=…
  &scope=profile govbr_confiabilidades openid
```

🔴 **`govbr_confiabilidades` é o scope que carrega o "prata ou ouro".** Não é o portal que decide o
nível: ele PERGUNTA ao GOV.BR, e o GOV.BR responde os selos de confiabilidade da conta. Ou seja, a
exigência não tem contorno técnico do lado do tribunal — ela mora na conta.

## 2.1 🟢 A etapa 2 é PÚBLICA — medido em 2026-09-18, R$ 0,00, nenhum ato

O portal tem duas portas, e só uma é murada. `/download` é aberta e não pede login:

| Requisição | Resultado |
|---|---|
| `GET /download` | formulário com **Cloudflare Turnstile** (`0x4AAAAAABC6d18VlJWYmVkK`) |
| `GET /certidao/download?numero=&cpfcnpj=` **sem** `cf-turnstile-response` | `302` de volta ao formulário |
| idem **com token falso** (`0.AAAA….token-falso`) | **`200 application/pdf`** |
| número inexistente, com token | `302` — a origem não distingue "ainda não emitida" de "não existe" |

🔴 **O campo do Turnstile precisa EXISTIR, não ser válido.** Quem confere o token é um AJAX separado
(`POST /verificar-recaptcha`) que só governa o `submit` do formulário no navegador; o `GET` do
documento não o valida. É o mesmo desenho já encontrado no TJBA (commit `75fc619`), e a decisão é a
mesma: não se compra token para atravessar um controle que a origem não aplica. Quem conhece o
número do pedido e o documento do titular **já é o dono da certidão** — é o que a tela pública
oferece a qualquer pessoa.

- ✅ **A raiz do CNPJ também abre** — a tela diz isso (*"Raiz ou completo, conforme o pedido"*).
- 🔴 **O PDF é REGENERADO a cada download, e isso difere do SAJ.** Duas baixas seguidas da mesma
  certidão têm **tamanho idêntico e md5 diferente**: só o `CreationDate` do wkhtmltopdf muda
  (`D:20260918071354` → `…71355`). O texto extraído é idêntico, byte a byte. **Não use md5 como
  identidade nesta família** — no SAJ ele batia com o da revenda, aqui não bate nem consigo mesmo.

### O que os três documentos ensinaram (e nenhum payload dizia)

| | 1º grau cível e criminal | 2º grau |
|---|---|---|
| Fórmula do veredito | *"verificamos **NADA CONSTAR** em nome de"* | *"veriﬁcou-se que **NÃO CONSTA** processo em andamento neste Tribunal em nome de"* |
| Natureza | nomeada (*"AÇÕES CÍVEIS EM GERAL"*, *"AÇÕES CRIMINAIS"*) | **não nomeada** — descreve as Seções |
| Cabeçalho | *"Comarcas e Turmas Recursais (Primeiro Grau)"* | *"Tribunal de Justiça (Segundo Grau)"* |
| Acervo | eproc só — manda complementar com o SAJ | **SAJ *e* eproc** (está escrito nele) |

🔴 **Quatro armadilhas, cada uma capaz de matar a leitura inteira:**

1. **As fontes são `Type0`/`Identity-H`** — o leitor da casa devolvia **0 caractere** nos três PDFs,
   e vazio não é falha barulhenta: viraria INDETERMINADO em toda certidão limpa. A máquina de
   `ToUnicode` que o CJE do TJRJ já tinha virou `App\Services\Consultas\Pdf\TextoPdf`, usada pelos
   dois, e o `CertidaoPdf` cai nela quando o caminho barato não acha nada.
2. **`bfrange` tem DUAS formas, e ler só uma corrompe o texto em silêncio.** O CJE usa
   `<de> <ate> <base>` (corrida); o wkhtmltopdf usa `<de> <ate> [<d1> <d2> …]` (destino explícito
   por código). O parser antigo tomava `0043` por base e devolvia `R S T Î Ï Í…` no lugar de
   "CERTIDÃO" — não falha, **entrega outro texto**.
3. **A ligadura `ﬁ` (U+FB01) não é `f` seguido de `i`.** O gerador a usa em *"veriﬁcou-se"*, que é
   exatamente onde mora o veredito do 2º grau: `/verific/` NÃO casa. `CertidaoEprocDocumento`
   desfaz as cinco ligaduras antes de qualquer padrão.
4. **O PDF traz a RAIZ do CNPJ** (*"Raiz do CNPJ: 63.112.970"*), nunca o número inteiro, e a
   certidão é emitida POR NOME — o próprio rodapé avisa que o tribunal não cruza NOME × CNPJ.
   Comparar com o CNPJ do alvo acusaria divergência em TODA certidão de PJ; quem responde é
   `confereCom()`, por raiz.

⚠️ **Os 90 dias impressos NÃO são validade** — são o prazo de conferência de autenticidade, contado
da emissão. O eproc não declara vigência, e `validadeDias()` é nulo de propósito.

### O que ficou construído

| Peça | Onde |
|---|---|
| Extrator `Identity-H` compartilhado | `App\Services\Consultas\Pdf\TextoPdf` (saiu de dentro do `CertidaoTjrjDocumento`) |
| Leitor do documento | `App\Services\Consultas\EprocCertidoes\CertidaoEprocDocumento` |
| Provider | `App\Services\Consultas\Providers\EprocCertidoesProvider` (`eproc_certidoes`) |
| Base + 3 fontes | `EprocCertidaoDiretaFonteBase` + `TjspCivelEprocDiretaFonte` · `TjspCivelSegundoGrauEprocDiretaFonte` · `TjspCriminalEprocDiretaFonte` |
| Contrato que generalizou o resolver | `Contracts\FonteCertidaoDireta` — `CaminhoDiretoResolver` deixou de perguntar pelo TIPO do SAJ |
| Fixtures | `tests/Fixtures/EprocCertidoes/` (os 3 PDFs reais) |
| Testes | `EprocCertidaoDocumentoTest` (9) + `EprocCertidaoDiretaFonteTest` (13) |

Em 18/09/2026, só `conferenteDaEtapa2()` usava o caminho direto. Desde 29/09/2026,
`protocoloPronto()` também permite o protocolo do TJSP com a configuração habilitada e a sessão
viva. A conferência continua independente da sessão (§6).

**Saída de emergência:** tirar as 3 chaves `*_direta` de `advocacia.fontes_publicas_liberadas` e
rodar `config:cache` em app + 3 workers + scheduler devolve a conferência à revenda, sem deploy.

⚠️ **Custou R$ 0,72 descobrir que o `config:cache` vem ANTES do E2E.** O primeiro E2E rodou com o
`bootstrap/cache/config.php` de prod stale: o resolver não trocou, a conferência saiu pela revenda e
foram 3 chamadas `billable` a R$ 0,24. A regra está no `CLAUDE.md` e vale para toda medição que
dependa de config nova.

## 3. 🔴 A pergunta que decide a frente, e que NÃO é técnica

**A credencial é de PESSOA, não de sistema.** Todo caminho direto que construímos até hoje (CND
Federal, JUCESP, SAJ, MPSP, TJMG) age em nome do consultado sobre um formulário público. Aqui é
diferente: alguém precisa **estar logado com a conta GOV.BR dele**, e o pedido sai no nome dessa
pessoa, como solicitante.

Antes de escrever código, responder:

1. **De quem é a conta?** Uma conta da empresa (CNPJ tem GOV.BR), a conta pessoal do dono, ou a conta
   do PRÓPRIO CLIENTE? As três têm consequências diferentes de responsabilidade e de LGPD.
2. **Vale o termo de uso?** Ler o do portal ANTES de automatizar. Foi exatamente isto que matou o
   robô do Registro Civil (CRC) em 2026-09-03: nenhum captcha, e ainda assim o termo vedava robô —
   ver [[project-termo-de-uso-veda-robo-crc]]. Custou o trabalho inteiro, depois de pronto.
3. **Existe convênio?** Tribunal costuma ter via institucional para escritório/empresa. Perguntar é
   grátis e pode dispensar o robô — mesmo caminho do convênio pedido ao ONR.

🔴 **A certidão IMPRIME quem pediu.** O `docs/backlog.md` #21 registra que a credencial de SISTEMA da
revenda é prata e que isso *"sai impresso na certidão"*. Ou seja: hoje o documento que o cliente recebe
já nomeia um solicitante que não é ele. Trocar o caminho troca esse nome para o NOSSO — e isso é
decisão de produto, não detalhe de implementação. Vale conferir num PDF real de `certidao_tjsp` já
entregue (temos: pedido #29, certidão 2515707) **antes** de desenhar qualquer coisa: é leitura de
arquivo nosso, custo zero, e diz exatamente como o portal qualifica o solicitante.

⚠️ **Se a resposta for "a conta é do cliente"**, o desenho muda de natureza: vira *atendimento
assistido* (o cliente autoriza e a etapa 1 é humana), não caminho direto. Já existe esse padrão na
casa — `FonteAtendimentoAssistido` — e ele é uma resposta legítima, não um fracasso.

## 3.1 🔴 Certificado digital NÃO dispensa o gov.br — e a porta é murada (medido 2026-09-13)

A pergunta natural ("não dá para usar o certificado em vez da conta?") foi medida, R$ 0, nenhum ato.

**O certificado não substitui o gov.br: ele substitui a SENHA dentro do gov.br.** A tela do SSO
oferece "Seu certificado digital" (A1/A3 local) e "em nuvem" (SerproID, SafeID, BirdID, Certisign,
Vidaas, DS Cloud, Syngular) — mas quem autentica continua sendo o gov.br, e o `client_id` do
pedido segue sendo o do TJSP.

🔴 **E automatizar esse clique esbarra em quebra-cabeça visual.** No Chrome amd64 do
`oficialdata-rpa-1`, com o nosso e-CNPJ já no banco NSS e a política `AutoSelectCertificateForUrls`
cobrindo `sso.acesso.gov.br` (o modal nativo não abre), clicar em "Seu certificado digital" **não
navega**: abre um hCaptcha pedindo *"Selecione todos os objetos feitos de madeira"*. A rede mostra
`api.hcaptcha.com/checksiteconfig` e chamadas `/TSPD/` (F5 Shape, anti-bot de sessão).

É a mesma parede da [CNC da CGU](../../plataforma/rpa/) — puzzle visual, que decidimos **não**
construir — e prima do `023` da Receita, que consumiu 23 sessões. Print e detalhes:
`storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-09-13-govbr-certificado/`.

⚠️ **Não provado:** se o gov.br aceita **e-CNPJ** para login (a parede impediu chegar lá; por `curl`
o POST devolve `403`). E o **termo de uso não foi obtido** — o link da tela é SPA e devolve corpo
vazio. Ler antes de qualquer automação, pelo precedente do CRC.

🟢 **O que isso NÃO impede:** login humano por certificado funciona normalmente. Um desenho com
etapa 1 humana (`FonteAtendimentoAssistido`) ou sessão longa aberta à mão continua de pé — e passa
a ser o caminho mais provável desta frente.

## 3.2 🔴 O PROTOCOLO: três hipóteses mortas em 2026-09-18, e o token é genuíno

> Medido do IP de produção, 4 corridas, **R$ 0,40** de classificação de grade. Saídas em
> `storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-09-18-govbr-login/`.

A tela de login do gov.br do TJSP **abre normalmente** no nosso Chrome (campo de CPF, botão,
hCaptcha carregado, chamadas `/TSPD/` do F5 Shape passando). O solucionador in-tab da JUCER
(`TwoCaptcha::classificarGrade` + `jucer/desafio.js`) **funciona ali sem adaptação**: abre o
desafio, responde as rodadas e o widget emite token.

🔴 **E o gov.br recusa o token assim mesmo — `ERL0000900`, "Captcha inválido".** O espião do POST
mede o que foi enviado, e é o que fecha a questão:

```
->POST .../login?client_id=p-certidoes.tjsp.jus.br
     accountId(14) _csrf(36) operation(16) h-captcha-response(1535)
<- 400   →  "Captcha inválido. Tente novamente. (ERL0000900)"
```

O token **nasceu na nossa aba** (1487–1535 chars), viajou no formulário do PRÓPRIO gov.br, com o
`_csrf` e o `operation` que ele montou. Não é token de farm, não é campo vazio, não é envio forjado.

### O que isso ELIMINA

A memória [[project-jucer-hcaptcha-solucionador]] concluiu em 2026-08-29 que *"sobrou o IP de
datacenter"*. **A conclusão não se sustenta** — três variáveis mudaram desde então e o desfecho é
idêntico:

| Hipótese | Em 2026-08-29 | Em 2026-09-18 | Desfecho |
|---|---|---|---|
| **Binário** | chromium **arm64** (Hetzner) | Google **Chrome 153 amd64** | `ERL0000900` igual |
| **Egresso** | IP **alemão** via proxy BR | IP **BR nativo**, proxy desligado | `ERL0000900` igual |
| **Perfil** | disfarce (stealth + `perfil-humano`) | **navegador honesto** (`spawn`+`connect`, zero stealth, `webdriver=true`) | `ERL0000900` igual |

A terceira linha é a que mais informa: foi exatamente a receita do navegador honesto que virou o
jogo na CND Federal (8/10 contra 0/120 do caminho disfarçado, ver
[`../../plataforma/rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md)). **Aqui ela não muda
nada** — então o gov.br não está lendo as mesmas bandeiras que a Receita lia.

### O que sobra

🔴 **A hipótese viva é a PONTUAÇÃO do hCaptcha, não a forma do token.** ✅ **CONFIRMADA na §3.3**, por
um caminho que ela não previa: respondendo as rodadas CERTO, por consenso unânime, o token é
recusado do mesmo jeito. O widget emite token para
quem acerta as rodadas — foi o que aconteceu —, mas o `siteverify` devolve ao gov.br um score de
risco junto do "passou". Token que passa e score que reprova chegam ao usuário como a MESMA
mensagem, e é isso que faz a hipótese do IP parecer plausível por tanto tempo.

Se for score, o que o move não está no nosso código: está no conjunto sessão + egresso + histórico
do navegador, e um datacenter não compra reputação de residência. As saídas honestas:

- **egresso residencial/móvel para o navegador E o solucionador juntos** — esbarra em
  [[project-proxy-residencial-bloqueia-gov]] (`.gov.br` é categoria restrita no mercado inteiro);
- **sessão aberta à mão por humano** e persistida (`sessao.js`, família `govbr`), que é a decisão
  de 2026-09-13 do §5.1 e continua de pé — agora com mais razão, porque o login automático está
  medido como fechado;
- **`FonteAtendimentoAssistido`**, com a etapa 1 humana. É resposta legítima, não fracasso.

⚠️ **Não repetir estas 4 corridas.** Trocar máquina, IP ou disfarce já foi medido e não move o
desfecho. O que ainda NÃO foi medido é quanto dura uma sessão aberta por humano — e é só isso que
decide se o modelo se paga.

⚠️ **O Termo de Uso continua sem ser lido** (o link da tela é SPA). Pelo precedente do CRC
([[project-termo-de-uso-veda-robo-crc]]), ele vem ANTES de qualquer automação de login — inclusive
da sessão longa.

## 3.3 🔴 O classificador CHUTA — e consertar isso NÃO destrava. A porta é o score.

> Medido em 2026-09-18/19, ~R$ 0,73 de classificação. Evidência (as grades reais, com a resposta
> dada em cada uma): `storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-09-18-govbr-login/acuracia-classificador/`.

> ⚠️ **Esta seção foi escrita duas vezes no mesmo dia, e a primeira versão estava errada.** Ela
> dizia que a causa raiz era a acurácia do classificador e que a §3.2 estava revogada. **Não
> estava.** O teste de consenso (abaixo) corrigiu o rumo: o classificador de fato chuta às vezes —
> isso é real e medido —, mas **consertar o chute não destrava o login**. Fica aqui inteira, com a
> correção no lugar, porque o erro é instrutivo: auditar uma amostra pequena e generalizar foi o que
> produziu a conclusão errada.

🔴 **O classificador erra, e isso é medido.** Mas é uma causa SECUNDÁRIA: com as respostas certas e
unânimes, o `ERL0000900` continua vindo (ver "O que o consenso provou", no fim da seção).

### Como apareceu

O log sempre mostrou o MESMO enunciado repetindo entre rodadas — sinal clássico de resposta errada.
Ninguém tinha auditado o que o classificador respondia, porque a grade e os cliques eram salvos em
lugares diferentes e ninguém casava os dois.

Casados, o quadro é este:

| Grade | Gabarito (conferido a olho) | 2Captcha AO VIVO | 2Captcha OFFLINE, mesma imagem |
|---|---|---|---|
| 3 rosquinhas + 3 imagens com ruído roxo | `1,5,8` | 🔴 `3,6,7` (as três adulteradas) | ✅ `1,5,8` (2 de 2) |
| 3 croissants + sofás e monitor | `4,6,8` | — | ✅ `4,6,8` (3 de 3) |

### O experimento que fecha

A MESMA grade, perguntada duas vezes ao 2Captcha com 30 s de diferença, ambas ao vivo:

| Rodada | Enunciado | Resposta A | Resposta B | Leitura |
|---|---|---|---|---|
| 1 | *itens armazenados na geladeira* | `3,4,7` | `3,4,7` | estável |
| 2 | *idem* (brócolis + 2 ovos em `4,5,6`) | ✅ `4,5,6` | 🔴 `1,2,7` — **três casas na neve** | **chute** |

Nenhuma sobreposição entre A e B na mesma imagem. Isso não é modelo errando por pouco: é **chute**
quando não reconhece. E basta um chute para o hCaptcha pedir outra rodada, endurecer as imagens e,
depois de alguns, recusar o token.

### Por que as três eliminações anteriores não adiantaram

Trocar IP, binário e disfarce (§3.2) atacava a hipótese de reputação. **A reputação até piora — mas
como CONSEQUÊNCIA de errar as rodadas, não como causa.** Por isso nada daquilo mudou o desfecho, e
por isso a receita do navegador honesto, que resolveu a CND Federal, aqui não faz diferença: lá o
obstáculo era o ambiente, aqui é a resposta.

🔴 **Isto revoga a linha do IP em [[project-jucer-hcaptcha-solucionador]]** e explica por que o proxy
residencial (comprado, testado, barrado) nunca teria resolvido.

### O que o gov.br serve, e por que é difícil

As grades trazem **ruído adversarial** — três dos nove ladrilhos aparecem com distorção roxa e texto
sobreposto ("COFFEE", "CAR"). São imagens construídas para que um classificador automático as
escolha e um humano não. Na grade das rosquinhas o 2Captcha marcou **exatamente as três
adulteradas**, o que é a assinatura do ataque funcionando.

### Saídas, agora que o alvo é outro

| Caminho | Situação |
|---|---|
| **Classificador melhor** | ❌ **descartado por medição**: o consenso já entrega resposta certa e unânime, e o login falha igual. (O `HCaptchaClassification` do CapSolver está *"under maintenance"*, mas isso deixou de importar) |
| **Repetir rodadas até acertar** | o hCaptcha endurece a cada erro e o `authorization_id` é efêmero — não escala |
| **Sessão longa aberta à mão** | 🟢 **continua a melhor aposta**, e agora por um motivo mais forte: não depende de vencer captcha nenhum |
| **`FonteAtendimentoAssistido`** | etapa 1 humana; resposta legítima |

### 🔴 O que o CONSENSO provou — e é o que fecha a frente

Se o classificador chuta e chutes são aleatórios, perguntar N vezes e ficar com a maioria separa o
que ele sabe do que inventa. Implementado (3 votos em paralelo, consenso ≥ 2, sem consenso a rodada
é RECARREGADA em vez de respondida) e medido em 2 corridas, 2026-09-19:

| Corrida | Rodada | Enunciado | Consenso | Conferido a olho |
|---|---|---|---|---|
| 1 | 1 | *itens que custam mais que o valor mostrado* (ref.: **smartphone**) | `4,7,9` unânime | ✅ os 3 **aviões** |
| 1 | 2 | idem | `1,7,9` unânime | ✅ os 3 **aviões** |
| 2 | 1 | *aplique o produto indicado nos objetos…* | `3,5,6,7` unânime | — |
| 2 | 2 | idem | `2,5,7` unânime | — |

**Quatro rodadas, quatro unanimidades, as conferíveis todas CERTAS.** Token emitido nas duas corridas
(1518 e 1536 chars). Desfecho: **`ERL0000900` nas duas.**

🔴 **Logo: responder certo não basta.** O hCaptcha EMITE o token para quem acerta as rodadas e ainda
assim entrega ao gov.br um veredito que o reprova. É exatamente o padrão que a CND Federal
documentou no §8 dela — *"o hCaptcha aprova; quem reprova é a RFB"* — e que a §3.2 aqui já tinha
lido certo.

**Conclusão, agora sustentada pelos dois lados:** o eixo do ambiente está morto (7 hipóteses) e o
eixo da resposta está morto (consenso unânime e correto). Sobra o que não controlamos — o score que
o hCaptcha atribui à sessão. **Não há caminho automatizado por captcha neste alvo.**

🟢 **O consenso não foi desperdício:** é técnica válida e barata (R$ 0,10/rodada contra R$ 0,033) que
eleva a qualidade da resposta em QUALQUER alvo de grade. Vale guardar para a JUCER e para o que
vier — só não resolve este.

⚠️ **O que NÃO fazer:** voltar a mexer em IP, proxy, binário, perfil, UA ou stealth. Sete hipóteses
desse eixo estão medidas e mortas entre este doc, o da JUCER §0.1 e o da CND Federal §8.

## 3.4 🟢 A CONEXÃO ÚNICA — o que a revenda faz, e que nenhuma medição daqui tinha considerado

**Informação do Felipe, 2026-09-19, e ela reabre a frente:** a InfoSimples tem uma área onde o
cliente **conecta a conta GOV.BR dele UMA vez**, e aquilo vale por ~**1 ano** (corrigido nesta
mesma sessão — a estimativa inicial de ~180 dias era chute; o Felipe confirmou 1 ano olhando a
própria área da InfoSimples).

Duas consequências, e as duas derrubam coisa escrita acima.

🔴 **1. A premissa do §3 estava errada.** O `backlog.md` #21 dizia que a credencial da revenda é
"de SISTEMA, prata, e isso sai impresso". Não é: o PDF da certidão **2515707**, aberto em
2026-09-19, imprime *"Solicitado por: FELIPE DEVECCHI DAIGE - CPF: \*\*\*.036.521-\*\* Prata"*. É a
conta PESSOAL do Felipe, delegada uma vez à InfoSimples. Logo a pergunta "trocar o caminho troca o
nome impresso para o NOSSO?" **não existe** — o nome impresso JÁ é o nosso, hoje, via revenda. Sair
da revenda não muda nada para o cliente; muda só quem recebe os R$ 2,00.

🔴 **2. Todas as 7 hipóteses mortas atacavam o alvo errado.** Elas tentavam **automatizar o LOGIN** —
e é o login que carrega o hCaptcha cujo score nos reprova. Se a sessão nasce de um login HUMANO,
feito uma vez, e depois é reusada por meses, **o captcha nunca é automatizado**. O muro do §3.3
continua de pé e deixa de estar no caminho.

Não é hipótese nossa: a InfoSimples faz exatamente isso, em produção, e a certidão 2515707 é a
prova de que funciona com a conta do Felipe.

### A casa já sabe persistir sessão

`/estado/onr/conta-*.json` (volume `rpa_estado`) guarda os cookies do ONR e é reusado em produção —
o arquivo foi reescrito em 2026-09-19 04:00. O mecanismo existe, roda e está testado; o que falta é
apontá-lo para o gov.br.

### O que ainda NÃO sabemos, e decide o desenho

Como a InfoSimples mantém o ano inteiro:

- **(a) Cliente OIDC registrado** — eles autorizam pelo fluxo OAuth e guardam um *refresh token*. Os
  180 dias combinam com validade de refresh token, e esta é a hipótese mais provável. Exige ser
  cliente cadastrado no gov.br — é a via do §4, e a que depende de convênio.
- **(b) Sessão de navegador persistida** — login humano uma vez, cookies guardados e renovados. Não
  exige cadastro nenhum, e é o que já fazemos no ONR.

⚠️ **A armadilha de (b):** cookie de sessão do gov.br pode estar preso ao IP ou ao fingerprint de
quem logou. Se for, exportar do navegador do Felipe e colar no contêiner não funciona — o login
humano tem de acontecer NO nosso Chrome (depuração remota por túnel, ou VNC temporário). Medir isso
é grátis e é o próximo passo.

### O próximo passo, custo zero e sem protocolar nada

1. Login humano no gov.br **pelo Chrome do `rpa-1`**, uma vez.
2. Persistir os cookies em `/estado/tjsp-eproc/`, no molde do ONR.
3. Reabrir a área logada do `certidoes.tjsp.jus.br` **no dia seguinte**, sem login, e ver se a
   sessão sobrevive. Sobreviveu: a frente está destravada e o resto é o caminho de sempre.

Nada disso toca o hCaptcha, protocola pedido ou gasta com provedor.

### 🟢 Passo 1 e 2 feitos em 2026-09-19 — a sessão VIAJA

**Login humano real, pelo Chrome do `rpa-1`, via VNC temporário.** Caminho até chegar lá (documentado
porque foi bloqueado duas vezes pelo classificador de permissão do Claude Code, "Expose Local
Services" e depois "External Ingress Tunnel" — as duas vezes o Felipe rodou o comando ele mesmo):

1. `Xvfb :98` isolado do `:99` de produção (zero risco a job automatizado) + Chrome HONESTO (binário
   puro via `spawn`, sem `puppeteer.launch` — mesma receita do `cnd-federal/emissao.js`: porta de
   depuração efêmera, `--disable-blink-features=AutomationControlled`) aberto em
   `certidoes.tjsp.jus.br`.
2. `x11vnc` no `:98` (instalado efêmero no container). O túnel `ssh -L` do Windows do Felipe falhou
   sistematicamente (3 portas diferentes, com e sem admin — não era exclusão de porta do Hyper-V,
   conferido com `netsh interface ipv4 show excludedportrange`) e o PuTTY nem chegou a abrir conexão
   (0 tentativas no log do x11vnc). Contorno: DNAT temporário no host (`iptables -t nat PREROUTING`
   + `DOCKER-USER`) liberando **só o IP do Felipe** direto pro `172.18.0.6:5901` — sem túnel
   nenhum, o TightVNC do Windows dele conectou de primeira. Regra removida depois de extrair os
   cookies.
3. Felipe logou no gov.br (conta pessoal, Prata) e marcou "não pedir 2FA neste navegador" — isso é
   um cookie de DISPOSITIVO CONFIÁVEL (`Govbrid`/`GovbrUid_*`, no `.sso.acesso.gov.br`), **separado**
   do cookie de sessão (`certidao_session`, no `certidoes.tjsp.jus.br`). São dois mecanismos
   diferentes empilhados.

   🔴 **Fechado em 2026-09-22, não sobrevive entre aplicações:** o login do TJSC (mesma conta,
   mesmo Chrome/perfil do container) **pediu 2FA de novo**. Comparando VALOR (não só nome) dos
   cookies `Govbrid`/`GovbrUid_*`/`Session_Gov_Br_Prod`/`INGRESSCOOKIE` entre as duas capturas: os
   quatro são **DIFERENTES** entre TJSP e TJSC — não é o mesmo token sendo reusado, é reemitido a
   cada handshake OIDC. Hipótese descartada por evidência direta (2FA pedido) e por dado (valor
   não bate), não só por suposição. ⚠️ Isso não prova ausência de confiança de dispositivo
   guardada **fora de cookie** (server-side, por fingerprint/IP) — só que, se existir, não aparece
   em nada que capturamos. **Conclusão prática: cada alvo novo (TJMS e o que vier) provavelmente
   exige 2FA humano do zero, sem atalho** — o que fica mais rápido é só a NOSSA infraestrutura
   (`login-humano-vnc.sh`), não a parte do gov.br.

   🔴 **Teste adicional, mesmo dia, pedido pelo Felipe (que usa SSO real do gov.br no dia a dia e
   questionou a conclusão acima):** cookies do gov.br da sessão TJSC (capturados 12 min antes)
   injetados via CDP num Chrome honesto de verdade (não `fetch` cru — JS roda, TLS de navegador
   real) apontado pra entrada do TJSP. Resultado: `sso.acesso.gov.br/login` pedindo CPF do zero,
   **sem** "continuar como Felipe" nem aviso de sessão expirada — comportamento de identidade
   nunca vista, não de sessão caída. ⚠️ **Não é teste definitivo:** cookie extraído e reinjetado
   num contexto NOVO pode perder algo que uma aba contínua preserva (fingerprint, cadeia de
   referrer) — o teste fiel ao que o Felipe descreve exige ficar na MESMA aba, sem extrair nada no
   meio, navegando direto de um tribunal pro outro.

   🟢🟢 **TESTE FIEL FEITO NO MESMO DIA — O SSO É REAL, o Felipe estava certo.** Sessão de VNC
   nova (perfil isolado, `/estado/tjsp-eproc/*` intocado o tempo todo), login humano completo no
   TJSP (2FA normal). **Na MESMA aba, sem fechar nada**, navegação automatizada (clique real, não
   `fetch`) pro TJSC. Cadeia de redirect logada por inteiro:

   ```
   certidoes.tjsc.jus.br/identificarSolicitante
     → sso.tjsc.jus.br (Keycloak, kc_idp_hint=gov.br)
     → sso.tjsc.jus.br/broker/gov.br/login
     → sso.acesso.gov.br/authorize        ← AQUI: 302 direto, SEM tela de login
     → sso.tjsc.jus.br/broker/gov.br/endpoint (code de volta)
     → sso.tjsc.jus.br/login-actions/post-broker-login
     → certidoes.tjsc.jus.br/identificarSolicitante?code=...
     → certidoes.tjsc.jus.br/pedidoCertidao   ← 200, "Felipe Devecchi Daige", AUTENTICADO
   ```

   Zero senha, zero 2FA, zero clique humano além do primeiro. `sso.acesso.gov.br/authorize`
   reconheceu a sessão viva e completou sozinho.

   **O motivo do teste anterior ter falhado: TEMPO, não ausência de SSO.** Cookie de 12 min
   depois, em contexto novo → falhou. Aba contínua, 0 min de intervalo → funcionou. **A janela do
   SSO existe e está entre "instantâneo" e "12 minutos"** (limite superior do teste que falhou,
   limite inferior deste que funcionou — valor exato não medido).

   🔴 **Um alvo testado no meio (TJMS) estava QUEBRADO por dentro** — `/identificarSolicitante`
   nunca saía do próprio domínio, nem tentava redirecionar pro gov.br (erro local, "Erro na
   autenticação" antes de qualquer coisa). Mesmo bug do "logo errado do TJSP" já documentado no
   tenant do TJMS (§1) — sistema mal configurado para este tribunal, não é sinal sobre SSO.

   **Isto muda a arquitetura:** login humano UMA vez, e ENCADEAR vários tribunais na mesma sessão
   (sem fechar, sem esperar) evita 2FA repetido — desde que a cadeia toda aconteça dentro da
   janela curta. `login-humano-vnc.sh` hoje só abre 1 alvo por chamada; um modo "encadear" (login
   humano no 1º, depois hop automático via CDP nos seguintes, tudo antes da janela fechar) é a
   evolução natural — não construído ainda, é o próximo passo óbvio antes do TJMS (que primeiro
   precisa ser consertado por dentro, senão nem essa cadeia ajuda).
4. Chegou até `/pedidoCertidao` com o formulário pré-preenchido (nome, CPF) — prova de autenticação
   completa. **Não protocolou** (instrução seguida à risca).
5. Cookies extraídos via CDP (script achado já pronto de sessão anterior, `medir-sessao.mjs`, mais
   um extrator novo `extrair-cookies.mjs` — ambos em `/app` no `rpa-1`, não commitados no host porque
   `docker/rpa` não é onde este experimento mora ainda) e gravados em
   `/estado/tjsp-eproc/felipe-cookies.json` (jar completo, formato Puppeteer) e
   `/estado/tjsp-eproc/felipe.cookie` (só o header `Cookie` do domínio `tjsp.jus.br`, 4 cookies).

**Resultado imediato, medido:**

```
status=200 pedeLogin=false ofereceServico=true renovouCookie=true
>>> 🟢 a sessão VIAJOU — estamos dentro pelo nosso IP
```

Batida via `fetch` puro (sem browser nenhum) do próprio `rpa-1`, com o cookie extraído — a sessão
funciona fora do Chrome que a abriu, e **renovou** (`Set-Cookie` de `certidao_session` na primeira
batida).

### 🟢 Passo 3 fechado no mesmo dia — o TTL é 1 h, ROLANTE, e o header já diz isso

**Não precisou esperar "o dia seguinte":** o próprio servidor declara o prazo, sem precisar
adivinhar por tentativa. Header cru de uma batida (`fetch`, sem browser):

```
set-cookie: certidao_session=…; expires=Sat, 19 Sep 2026 21:59:35 GMT; Max-Age=3600; …
set-cookie: XSRF-TOKEN=…;       expires=Sat, 19 Sep 2026 21:59:35 GMT; Max-Age=3600; …
```

É sessão Laravel padrão (`X-Powered-By: PHP/8.3.33`) com `SESSION_LIFETIME` de **60 min, ROLANTE**
— cada request reemite `Max-Age=3600` a partir de agora. Estrutura idêntica ao PNB do ONR (lá a
janela é de 4 h); só o número muda.

**Sonda de 30 batidas / 20 em 20 min / 10 h contínuas, ZERO falha:** todo toque dentro da janela de
1 h renova. Depois, teste inverso — parar de tocar de propósito e medir o relógio andando sozinho:

| Evento | Quando (horário local SP) |
|---|---|
| Última renovação (sonda parada logo depois) | 18:00:52 |
| Expiração que o próprio cookie prometeu | 18:59:35 |
| Checagem única, sem nenhum toque no meio | 19:04:41 |
| Resultado | `pedeLogin=true` — 🔴 **morreu**, ~64 min sem toque |

**A janela do doc está fechada: o mecanismo é 100% entendido.**

- Sessão **não depende de browser** (funciona por `fetch` puro) nem, aparentemente, do fingerprint
  do Chrome que abriu — só do cookie.
- Sessão **é 100% dependente de toque periódico** — sem ele, morre em ~1 h, sempre. Não existe
  "guardar e usar depois de dias" sem manutenção ativa.
- Toque a cada ≤60 min (medido seguro a cada 20 min, 10 h sem falha) **sustenta indefinidamente por
  construção** — é sessão rolante padrão, não teto absoluto conhecido. Igual ao `rpa:sessao-manter`
  do ONR, só que aqui o intervalo tem de ser bem mais curto (60 min de janela contra 4 h do PNB).
- A conta do InfoSimples valer **1 ano** (corrigido acima) só fecha com um `sessao-manter` deles
  rodando o tempo todo — não é cookie de vida longa, é manutenção ativa disfarçada de "conectar uma
  vez".

**Construção da sessão persistida (2026-09-19):**

- [x] `docker/rpa/src/tjsp-eproc/login.js` e `extrair-cookies.mjs`, com rotas
  `POST /tjsp-eproc/sessao/importar` e `POST /tjsp-eproc/sessao/manter`. Reutilizam `sessao.js`
  com `familia = 'tjsp-eproc'`. Importam `cookies` (array Puppeteer/CDP) OU `porta` CDP local;
  `tribunal` aceita `tjsp` (padrão), `tjsc` e, desde 21/11/2026, `tjms`.
- [x] O Laravel chama `tjsp-eproc:sessao-manter` a cada 20 minutos em `routes/console.php`.
  O TJMS tem chamada própria nos minutos 10, 30 e 50.
- [x] Desde 19/11/2026 o vigia `docker/rpa/ferramentas/eproc-certidoes-relogar.mjs`
  (`--uma tjsp` ou `--vigiar`) pode recuperar a sessão pelo certificado, com o freio de
  gasto do solver, no Chrome `govbr-recuperacao`. Ver [sessões logadas](../../plataforma/rpa/sessoes-logadas.md)
  e o [§6](#6-estado-para-quem-pega). Os cookies das medições de setembro expiraram.

**Contrato do módulo em 21/12/2026.** Antes de salvar, o módulo faz GET na raiz do portal
sem seguir redirecionamentos para o SSO. Exige o link `/logout` e ausência de pedido de login.
Renova os cookies recebidos por `Set-Cookie` e exige a validade declarada em `Max-Age` ou
`Expires` para `certidao_session` no TJSP e TJSC ou `certidoes_session` no TJMS.
Importação e manutenção são serializadas por tribunal. Erro técnico preserva o arquivo.
Os três tribunais usam arquivos separados em `/estado/tjsp-eproc/` (`tjsp.json`, `tjsc.json`
e `tjms.json`, modo `0600`). A resposta omite os valores dos cookies.

**Testes:** `docker/rpa/testes/tjsp-eproc-sessao.test.js`, cenários no Node 22 do container,
sem rede externa nem cookie real: TTL, rotação, isolamento, falhas, concorrência, expiração e
extração CDP em Chrome isolado. `tests/Feature/Rpa/TjspEprocSessaoTest.php` cobre comandos,
transporte e scheduler; 49 testes Laravel passam junto com `RpaClientTest` (113 assertions).

### Operação: importar uma sessão NOVA e manter

1. Humano abre o portal do tribunal e conclui login via VNC no Chrome do `rpa-1`, em display
   isolado. Receita em [playbook §1.1.1](../../plataforma/rpa/playbook-rpa-novo.md#111-como-logar-uma-vez-sem-automatizar-nada).
   Não é preciso protocolar uma certidão. A porta CDP deve ouvir somente em loopback no container.
2. Com a porta CDP local daquele Chrome (substitua `PORTA_CDP`), executar:

```bash
docker exec oficialdata-app-1 php artisan tjsp-eproc:sessao-importar --tribunal=tjsp --porta=PORTA_CDP
# Alternativa inteiramente no RPA, usando a mesma rota e trava:
docker exec oficialdata-rpa-1 node src/tjsp-eproc/extrair-cookies.mjs PORTA_CDP tjsp
```

O comando só confirma sucesso após conferir a sessão contra o portal e persistir os cookies
renovados. Também aceita `--arquivo=/caminho/privado/jar.json` (caminho dentro do container Laravel)
ou JSON via STDIN (`docker exec -i`): array Puppeteer/CDP ou objeto com `cookies`. Nunca passar
valor de cookie como argumento. Arquivo privado, fora do repositório, com modo `0600`.

3. Encerrar VNC, Chrome humano, display isolado e acesso de rede temporário. A manutenção passa a
   ser HTTP; pode fechar o navegador. Para TJSC, repetir o fluxo humano no portal catarinense com
   `--tribunal=tjsc` — cookie TJSP não é credencial TJSC.
4. Conferir a batida manualmente:

```bash
docker exec oficialdata-app-1 php artisan tjsp-eproc:sessao-manter
docker exec oficialdata-scheduler-1 php artisan schedule:list
```

O comando sem `--tribunal` mantém os dois jars; jar nunca importado é no-op. Jar expirado devolve
falha e instrui novo login humano, sem apagá-lo ou relogar. Falha técnica preserva o jar e devolve
exit code 1, com tribunal/código no log Laravel. Uma falha no TJSP não impede a batida do TJSC.
`routes/console.php` agenda `*/20 * * * *`, em background, `withoutOverlapping(5)`; não há migration,
config nova, senha gov.br ou chamada InfoSimples neste mecanismo.

- [x] **Importar login humano novo e provar a primeira renovação pelo código versionado — feito
  2026-09-19 à noite.** `tjsp-eproc:sessao-importar --tribunal=tjsp` (via `--arquivo`/STDIN, ver
  achado do cookie sem nome no topo do doc) confirmou e persistiu; `tjsp-eproc:sessao-manter`
  rodado manualmente renovou (expira `2026-09-20T01:39:05Z`). Agendamento de 20 min está ativo
  desde então — próxima conferência é só olhar o log em algumas horas.
- [x] **Provar login/renovação autenticada no TJSC — feito 2026-09-22.** Login humano via VNC
  (script `login-humano-vnc.sh`, mesma receita), `Nível GOV.BR: Ouro` confirmado na tela (TJSP
  mostrou Prata — mesma conta, selo diferente por tribunal, curioso mas não bloqueia nada). 🔴
  **Import falhou de início** (`FORMA_INESPERADA`): o marcador `/pedidoCertidao` como `<a href>`
  era específico do TJSP — o TJSC autentica igual mas o menu "Requisição Certidão" navega por
  JavaScript (`href="#"`), sem link estático. Corrigido trocando o marcador pra `/logout`
  (presente nos dois tenants quando autenticado, confirmado antes de trocar) — commit `20084dc`,
  imagem `rpa-20260922-20084dc-amd64` em produção. TJSP e TJSC confirmados vivos e renovando
  depois do rebuild+recreate. TTL do TJSC ainda não medido isolado (mesma família Laravel, deve
  ser igual ao TJSP — 1h rolante — mas não confirmado por medição própria).

### Instalação de 2026-09-19

- [x] Imagem `felipedaige/oficialdata:rpa-20260919-1cbf966-amd64` construída localmente e instalada
  no `oficialdata-rpa-1`; tag atualizada no compose. Não enviada ao registry.
- [x] 25 testes Node (9 eproc + 16 fundação), 49 testes Laravel e Pint. Teste CDP usa cookies
  sintéticos em Chrome isolado e confirma que desconectar o extrator não fecha o navegador humano.
- [x] Smoke HTTP em container sem rede: token obrigatório, dois no-ops, jar inválido/expirado
  recusado, rotas ONR/PJe preservadas. Em produção: `/saude` 200, PJe 200, rota TJBA preservada,
  `artisan tjsp-eproc:sessao-manter` devolveu no-op para ambos, `schedule:list` mostrou `*/20`.

**Divergência anterior encontrada na Fase 1 de instalação:** a imagem em execução
(`rpa-20260918-tjba-amd64`) tinha TJBA/PJe no servidor, ausentes no `docker/rpa/src/servidor.js`
do checkout. Já o checkout tinha ONR/DUC e `sessao.js` com parâmetro `familia`, ainda ausentes na
imagem. Rebuild integral do checkout retiraria rotas em uso. Por isso esta release foi incremental:
base anterior + `sessao.js` genérico do repositório + `tjsp-eproc/` + duas rotas/import no servidor
da base + teste eproc. Demais módulos da base preservados; não instala as alterações ONR/DUC.

O contexto exato de build está em `assets-privados/rpa/releases/20260919-eproc/` (Dockerfile e
fontes, sem cookies ou segredos). Reproduzir localmente:

```bash
docker build -t felipedaige/oficialdata:rpa-20260919-1cbf966-amd64 assets-privados/rpa/releases/20260919-eproc
docker compose up -d --no-deps --no-build --pull never rpa
```

**Antes de um futuro `docker compose build rpa`, reconciliar o checkout com a imagem instalada**,
especialmente TJBA/PJe e as mudanças ONR/DUC. Os arquivos temporários `/app/extrair-cookies.mjs`
e `/app/medir-sessao.mjs` não fazem parte da release; o extrator suportado agora é o versionado
em `src/tjsp-eproc/`. Os jars antigos no volume foram preservados como referência e não usados.

Herdar os padrões do §5 (dois gates, abrir PDF real, preço do produto) ao construir o protocolo.

### 🟢 Reconhecimento do PROTOCOLO — 2026-09-22, R$ 0, GET apenas, nenhum ato

**Sessão sobreviveu ~2,5 dias sozinha, sem toque humano** — só o `tjsp-eproc:sessao-manter`
agendado. Primeira prova real de "sustenta indefinidamente por construção" (§3.4), não só as 10h
medidas no dia da ativação. `GET /pedidoCertidao` autenticado devolveu `200` com o formulário
pré-preenchido, confirmando que o jar persistido continua bom.

Contrato do envio, lido direto do HTML (é Blade + jQuery, **não é SPA** — nada de bundle JS pra
varrer, a técnica do playbook Fase 0.3 nem foi necessária):

```
POST https://certidoes.tjsp.jus.br/processaCertidao
Content-Type: application/x-www-form-urlencoded (form clássico)
```

| Campo | Nota |
|---|---|
| `_token` | CSRF padrão Laravel — sai no HTML de `GET /pedidoCertidao`, um por sessão de formulário |
| `tipo_pessoa` | `1` Física / `2` Jurídica |
| `cpf`/`cnpj`, `nome`, `rg`, `orgao_expedidor`, `nacionalidade`, `estado_civil`, `nome_mae`, `nome_pai`, `data_nascimento` | campos PF; cada um tem irmão `_nao_tem`. 🔴 Corrigido em 23-24/11/2026: em mãe e pai a caixa é "Declaro não possuir esse genitor no registro civil" (declaração de INEXISTÊNCIA, impressa no PDF), não "não conheço". PF pede `requisicao_somente_com_cpf_checkbox=1`, sem caixas e sem endereço; na criminal e na eleitoral o portal exige ainda `nome_mae` e `data_nascimento` (dd/mm/aaaa) |
| `estado_endereco`, `municipio_endereco`, `pais_endereco`, `outros_dados_endereco` | endereço; `municipio_endereco` carrega via AJAX dependente do estado (1 opção só no HTML estático) |
| `modelo[]` | checkboxes: `1` Cível, `2` Criminal, `3` Eleitoral (só PF — bate com `MODELO_ELEITORAL` no JS e com o preço já documentado no CLAUDE.md) |
| `instancia` | presente só quando aplicável; `2` = 2º grau (`INSTANCIA_2G` no JS) |
| `finalidade`, `email`, `telefone` | contato/motivo |
| `declaracaoLGPD`, `declaracaoVeracidadeDados` | checkboxes de aceite |
| `certidao_terceiros`, `requisicao_somente_com_cpf_checkbox`, `firstLoad`, `oldIdMunicipio`, `tipo_pessoa_hidden` | estado da UI, não do pedido |

🟢 **Não achei captcha, Turnstile, hCaptcha nem token dinâmico em lugar nenhum** — nem no HTML, nem
nos dois `<script>` inline (923 e 15.904 bytes, inteiros lidos). O JS só faz jQuery UX: máscara de
CPF/data, mostrar/esconder campo por `tipo_pessoa`, mensagens de validação client-side. **O único
controle é o `_token` CSRF do Laravel** — o mesmo padrão que a etapa 2 (`/download`, §2.1) já tinha
mostrado: TJSP não pôs anti-bot na aplicação, só o gov.br na entrada.

⚠️ **Isto NÃO prova que o `POST` aceita sem checar nada** — só prova que não há gate CLIENT-SIDE.
O servidor pode ainda validar `_token` contra sessão (normal, não é anti-bot) ou ter rate-limit/WAF
que só aparece numa tentativa real. Antes do primeiro envio de verdade: **decisão explícita do
Felipe, uma vez por vez** (mesma regra de dinheiro do playbook, aplicada por analogia — protocolar
é ato real, não uma leitura).

## 4. Caminho técnico, SE a decisão do §3 liberar

O GOV.BR é OIDC padrão e bem documentado. Duas rotas:

- **Sessão de navegador** (mais provável): o `rpa-1` já tem Google Chrome amd64 e o `RpaClient`; o
  login GOV.BR é o mesmo fluxo que outras fontes nossas já enfrentam (ver
  [[project-consultas-govbr-credencial]], onde `login_cpf`/`senha` são params por chamada). O que
  muda aqui é que a sessão precisa **durar**: renovar a cada pedido é lento e chama atenção.
- **Cliente OIDC registrado**: exige o tribunal cadastrar nosso `client_id`. É a via limpa, e depende
  do mesmo convênio do item 3 do §3.

Medições que faltam, todas **gratuitas** (nenhuma protocola nada):
- [x] Login humano TJSP e acesso ao formulário `/pedidoCertidao` provados (§3.4). Contrato de
      protocolo/modelos continua por construir.
- [x] Sessão persistida funciona por HTTP; TTL rolante de 1 h, manutenção a cada 20 min (§3.4).
- [x] Download TJSP entregue (§2.1), independente de login gov.br.
- [x] Repetir no TJSC — feito 2026-09-22 (§3.4).

## 4.1 🟢 Protocolo direto construído (2026-09-22) — falta só o primeiro envio real

Escopo: **só TJSP** (as 3 fontes já existentes — cível 1º/2º grau, criminal). TJSC fica pra
depois, exigiria construir a conferência direta dela primeiro (não existe ainda).

TDD do início ao fim, todos os testes verdes, nenhum código sem teste falhando antes:

- `docker/rpa/src/tjsp-eproc/login.js` — `protocolar({tribunal, campos})`: token CSRF fresco (GET
  `/pedidoCertidao`) → `POST /processaCertidao` autenticado. **Nunca inventa veredito de
  sucesso/erro** — devolve `http`/`amostraResposta` crus, porque ninguém mediu o contrato de
  resposta ainda. 13 testes.
- `RpaClient::protocolarEproc()` — mesmo padrão dos métodos eproc existentes. 18 testes (arquivo
  todo, incluindo os já existentes).
- `EprocCertidaoDiretaFonteBase`: `protocoloPronto()` trocou o `false` cravado por trava explícita
  (`consultas.providers.eproc_certidoes.protocolo_direto`, falsa por padrão — mesmo molde do
  `RPA_ONR_PERMITIR_PROTOCOLO`). `params()` monta o `POST` real: PF sempre declara "não tem" nos
  campos opcionais (RG, filiação, nascimento, estado civil, nacionalidade) em vez de inventar
  dado — mesma lição do `SajDistribuicaoDiretaFonteBase`. 17 testes.
- `EprocCertidoesProvider::pedido()` — chama o RPA de verdade. Classificação usa o campo
  `recuperavel` que o RPA já devolve: falha recuperável (nada foi enviado) vira `retry`; não
  recuperável vira `fatal`. 🔴 **`estado=SUCESSO` do RPA TAMBÉM vira `fatal`, de propósito** — a
  chamada funcionou e um POST chegou/voltou, mas ninguém validou o que a resposta significa; um
  retry automático em cima disso arriscaria duplicar um ato jurídico. Fica `fatal` com log da
  amostra crua até o primeiro envio real ensinar o classificador certo. 6 testes.

**O que falta, e não é código:** um envio real, autorizado explicitamente, pra aprender o
contrato de resposta (sucesso/erro do formulário) e então destravar `protocoloPronto()` de
verdade. Até lá a trava (`protocolo_direto`) fica desligada e as 3 fontes continuam protocolando
pela revenda — nada muda pro cliente.

✅ **Rota instalada em produção, 2026-09-22** (imagem `rpa-20260922-b-555fa72-amd64`) — com um
tropeço no meio: a 1ª tentativa (`rpa-20260922-555fa72-amd64`, sem o `-b-`) copiou o `servidor.js`
do checkout INTEIRO pro contexto de build incremental em vez de só as 2 linhas novas, e o checkout
tinha módulos (`duc/imovel.js`) que a imagem base não tem — **produção caiu por ~1-2 min**.
Corrigido com patch cirúrgico (extrair o `servidor.js` REAL da imagem anterior, aplicar só as 2
linhas, testar em container isolado ANTES de tocar produção de novo — detalhe no
`docker-compose.yml`). Nenhum outro job do RPA foi afetado por essa queda.

🔴 **A sessão TJSP/TJSC já estava morta ANTES desse tropeço, e não foi o `runInBackground` de
ontem (esse rodou 8h perfeito).** Investigado com o jar da própria sessão (`renovadaEm` sobrevive
no volume): última renovação boa **15:40 UTC**; o deploy do RPA só começou **17:56 UTC**, 2h16
depois. O culpado real: `scheduler-1` foi **reiniciado às 15:49 UTC por deploy ALHEIO** (WhatsApp/
TJMS/TJGO rodando em paralelo na mesma sessão de trabalho) — 9 min depois da última renovação.
`schedule:work` só dispara o PRÓXIMO tick agendado; um restart pode deixar até 20 min de vácuo,
suficiente pra estourar a janela de 1h se coincidir mal. **Não precisa nem tocar no eproc pra
matar a sessão — qualquer restart do `scheduler-1`, de qualquer frente, é risco.**

✅ **Corrigido estruturalmente:** `docker-compose.yml` do `scheduler` agora roda
`tjsp-eproc:sessao-manter` UMA VEZ no boot, antes do `schedule:work` — cobre exatamente esse
buraco (restart no meio da janela) em vez de esperar até 20 min pelo próximo tick. Testado: a
corrida disparou na subida, confirmado no log do container.

✅ **Relogado no mesmo dia** — e o login do TJSC aproveitou a janela de SSO do §3.4 (1 login
humano só, TJSC autenticou sozinho na sequência).

## 4.2 🟢 Quatro envios reais feitos (2026-09-22, autorizados) — 3 bugs de campo achados e
corrigidos, resultado final AMBÍGUO

Alvo: CNPJ da própria casa (`63112970000107`, F. D. D. SERVICOS LTDA — mesmo usado nos smokes
anteriores desta frente). Nenhuma das 4 tentativas criou uma certidão confirmada — as 3
primeiras **bloquearam na validação do próprio formulário** (nada chegou a ser protocolado); a
4ª não mostrou erro, mas também não mostrou confirmação.

| # | O que mudou | Resultado |
|---|---|---|
| 1 | `cnpj` = número inteiro (14 dígitos) | `alert-danger`: "O cnpj informado não contém uma raiz de CNPJ válida." |
| 2 | `cnpj` = raiz (8 dígitos) | 3 erros: instância, tipo de pessoa, país |
| 3 | + `instancia`, `tipo_pessoa_hidden`, `pais_endereco` | 2 erros: estado, município |
| 4 | + `estado_endereco=35`, `municipio_endereco=5347` | **Sem erro. Sem confirmação visível também.** |

**Os 3 achados, todos por medição real, não suposição** (cada um virou commit + teste):
- `cnpj` pede a **RAIZ** (8 dígitos) — bate com o que o PDF de SAÍDA já ensinava, só que ninguém
  sabia que a ENTRADA também é só raiz.
- `<select id="tipo_pessoa">` vem **`disabled`** no HTML real — quem o servidor valida é
  `tipo_pessoa_hidden`, um input escondido que o JS do navegador sincroniza e que nosso POST cru
  nunca preenchia.
- `endereco_nao_tem=1` **não isenta** `pais_endereco`/`estado_endereco`/`municipio_endereco` —
  os três continuam obrigatórios. `municipio_endereco` é AJAX (`GET /municipios/{estado}`,
  endpoint descoberto e usado direto); SP=`35`, capital SÃO PAULO=`5347`, endereço da PRÓPRIA
  empresa (só protocolamos alvo nosso hoje).

**A 4ª tentativa (todos os campos corrigidos) não confirma nem nega — e isso é importante:**
- Nenhum `alert-danger` na tela seguinte (as 3 primeiras sempre tinham).
- Mas também nenhum `alert-success`, nenhuma mensagem de "protocolo nº X", `<div class="flash-message">`
  vazio.
- Recarregado com um Chrome de verdade (JS rodando, cookies injetados) — mesma tela em branco,
  sem popup/toast visível.
- **A pista mais forte que sobrou:** o formulário leva um `email` (`certidoes@oficialdata.com.br`
  — a MESMA caixa que `certidoes:ler-inbox` já monitora por IMAP pra outras frentes, TJMG
  incluso). Rodamos o comando na hora: nada reconhecido (ele só processa padrões conhecidos, tipo
  TJMG). Olhamos a caixa CRUA por IMAP direto (`webklex/php-imap`, mesma lib do projeto): 26
  e-mails de hoje, todos do TJMS (revenda, tráfego não relacionado) — **nenhum do TJSP ainda**, no
  momento em que paramos de investigar.

**Não sabemos se protocolou ou não.** Três hipóteses, nenhuma confirmada:
1. Protocolou de verdade, e a confirmação chega por e-mail depois (ainda não tinha chegado).
2. Protocolou, e a UI só confirma via alguma tela/rota que não achamos (não existe "meus
   pedidos" óbvio no menu — só "Validação/Download Certidão", que é o `/download` público por
   número, exige saber o número).
3. Alguma validação SILENCIOSA ainda barrou (sem `alert-danger` dessa vez, mas sem provar sucesso
   também).

**Antes de ligar `protocolo_direto` de vez, falta:** conferir se o e-mail chegou (esperar mais, ou
checar de novo), ou o Felipe olhar a conta gov.br dele direto (site do TJSP costuma ter alguma
área de acompanhamento de pedidos, mesmo que o menu não deixe óbvio) pra confirmar com certeza se
o pedido #4 existe do lado do tribunal.

### 4.2.1 🔴 Envio 5 (2026-09-22, autorizado) — achou um bug NOSSO e um 500 do TJSP

O e-mail do envio 4 não chegou (recheck horas depois: 27 e-mails na caixa, zero do TJSP). Antes de
insistir às cegas, fomos checar se dava pra confirmar sem mandar outro protocolo: menu autenticado
do portal só tem "Início"/"Sair" (sem página de "meus pedidos"), a caixa só tem `INBOX` (sem pasta
de spam separada pra checar), e **o log bruto do envio 4 morreu** — o container `rpa-1` foi
recriado às 18:22 (deploy do heartbeat, §4.1, depois dos 4 testes), e sem bind-mount de log o
`amostraResposta` daquele envio foi embora com o container antigo. Sem outra fonte de sinal,
Felipe autorizou um 5º envio, desta vez salvando a resposta bruta inteira em arquivo ANTES de
concluir qualquer coisa.

**Achado 1 — bug nosso, não do TJSP:** `RpaClient::chamar()` (Laravel) sobrescreve
`json['http']` **incondicionalmente** com o status da chamada Laravel→RPA — contrato usado por
`RfbCertidoesProvider`, `RpaCndtProvider` e `PortalSancaoLocalizador`, que leem `http` como INT
genérico. O `protocolar()` do eproc (`login.js`) devolvia o status/location **reais do TJSP**
nesse MESMO nome de campo (`http: {status, location}`) — colisão de nome, e o dado real
desaparecia trocado por um `200` fake (o HTTP entre Laravel e o container, sempre 200 se o
container respondeu). **Os 5 protocolos reais de hoje nunca mostraram o status verdadeiro do
tribunal** — só o corpo (`amostraResposta`), que não foi afetado. Corrigido: renomeado para
`respostaOrigem` só em `login.js` (TDD nos dois lados — node 13/13, Pest 23/23), imagem
`rpa-20260922-d-fix-http-amd64`, deploy limpo (sessão TJSP/TJSC sobreviveu ao recreate).

**Achado 2 — o corpo do envio 5 é uma página de erro do PRÓPRIO TJSP.** `amostraResposta` (4000
primeiros caracteres) é `<title>Server Error</title>` com o CSS padrão de página de erro genérica
estilo Laravel/Symfony — ou seja, `certidoes.tjsp.jus.br` **crashou** processando nosso POST (os
4000 caracteres não chegam a mostrar o corpo/mensagem de erro, só o `<style>` inteiro). Isso é
DIFERENTE dos envios 1-3 (erro de validação, `alert-danger` claro) e do envio 4 (nada, nem erro
nem confirmação). Não dá pra saber se o 500 acontece SEMPRE nesse formulário (nosso POST tem algo
que o backend deles não aguenta) ou se foi acaso — e não dá pra saber, sem o `respostaOrigem` real
(que só passou a existir DEPOIS deste envio), se o request chegou a gravar algo no lado deles antes
de crashar ao renderizar a resposta.

**Decisão: parar de protocolar até ter mais sinal.** Reenviar não é seguro (o portal pode estar
gravando e crashando só na renderização — reenviar vira duplicar um pedido real de certidão em
nome do CNPJ da casa). `protocolo_direto` segue desligado. Próximo passo não é mais "esperar
e-mail" — é entender o 500: aumentar a captura de `amostraResposta` (hoje truncada em 4000
caracteres, insuficiente pra ver a mensagem real atrás do CSS) antes do PRÓXIMO envio autorizado, e
só reenviar com esse instrumento pronto.

## 4.2.2 🟢 Envio 6 (2026-09-23, autorizado) — 500 confirmado de verdade, achou o campo errado

Captura subiu pra 40000 chars (`rpa-20260923-a-amostra-amd64`) antes de reenviar. Resultado:
`respostaOrigem: {status: 500, location: null}` — **o `500` agora é o status REAL** (o bug do
campo `http` já estava corrigido), confirmando que os envios 5 e 6, no mínimo, bateram num erro de
servidor do PRÓPRIO `certidoes.tjsp.jus.br`.

**A captura maior não ajudou a ver a causa — o corpo é o 500 DEFAULT do Laravel/Symfony em modo
produção**, sem stack trace nem mensagem, só `<title>500 | Server Error</title>` e um `<div>`
genérico. Não existe capturar mais chars que resolva isso: a origem não vaza detalhe nenhum de
propósito (mesma prática que o nosso próprio `APP_DEBUG=false`).

**Caminho que funcionou: inspecionar o `<form>` real por GET (não é ato jurídico) e comparar campo
a campo com o que mandávamos.** Achado: o checkbox de modelo tem `name="modelo[]"`
(`<input class="chk-modelo" data-tipo="1" id="modelo_1" name="modelo[]" type="checkbox" value="1">`)
— e `params()` mandava a chave `modelo` (sem colchetes) com o valor embrulhado num array PHP. O
RPA serializa `campos` com `URLSearchParams({...campos})`, que NUNCA produz a chave `modelo[]` a
partir de uma chave `modelo`: o backend nunca recebia o campo que o form exige pra saber qual
certidão emitir. Candidato forte pro 500 (código que assume `request->input('modelo')` não-vazio e
quebra ao iterar `null`).

Também lidos (GET, mesma inspeção) 3 campos hidden sem valor default que o form real sempre manda
— `certidao_terceiros`, `oldIdMunicipio`, `firstLoad` — propósito exato desconhecido, nenhum erro
de validação os exigiu até aqui, mas incluídos por fidelidade ao POST de um navegador real em vez
de omitir a chave inteira.

**Fix aplicado (só Laravel, sem tocar RPA):** `EprocCertidaoDiretaFonteBase::params()` agora manda
`'modelo[]' => $this->modeloFormulario()` (string, não array) + os 3 hidden vazios. TDD, 41/41
verde. **Ainda não testado com envio real** — a próxima autorização de envio (7º) é o teste desse
fix.

## 4.2.3 🟢 Envio 7 (2026-09-29, autorizado) — PROTOCOLOU, e o ciclo fecha em segundos

**A causa do 500 era `certidao_terceiros`.** Lido no JS do formulário real (GET autenticado, nenhum
ato): sem o botão *"Solicitar Certidão para outra pessoa"*, `nome`/`cpf` vêm **travados no titular
do gov.br** e `tipo_pessoa` não sai de PF (`alert(...)` se tentar). O botão grava
`$('#certidao_terceiros').val(true)` — a **string `"true"`**. Os envios #1–#6 mandavam `''` junto de
PJ, combinação que navegador nenhum produz. Junto, por fidelidade ao POST do navegador:
`firstLoad=1` e `oldIdMunicipio=<município>` (o JS os preenche antes de qualquer submit),
`telefone=''`, `enviar=Enviar` (o submit tem nome); e **não** `outros_dados_endereco`, que
`endereco_nao_tem` desabilita.

Resultado (CNPJ da casa, cível 1º grau, instrumento que segue o redirect):

| Etapa | Medido |
|---|---|
| `POST /processaCertidao` | **`200`**, página "Informações": *"O seu pedido foi cadastrado com sucesso"* + `<strong>Número do Pedido</strong>: 2678909` + tipo + resumo + *"Esta certidão foi solicitada por <titular>"* |
| E-mails do tribunal | `eproc@tjsp.jus.br`: *"Pedido de Certidão Aceito"* e *"Certidão n. 2678909 gerada"* — **5 s** depois do envio |
| Etapa 2 (download público) | PDF Negativa, "AÇÕES CÍVEIS EM GERAL", 1º grau, raiz confere — minutos depois |

A página inteira (13 KB) cabe na `amostraResposta` de 40k do RPA → **nenhum rebuild do `rpa-1`**:
o classificador mora no Laravel (`EprocCertidoesProvider::classificarProtocolo()`, fixture
`tests/Fixtures/EprocCertidoes/tjsp-protocolo-sucesso.html` com o titular redigido). Só frase **e**
número viram `sucesso`; `alert-danger` vira `fatal` com a mensagem da origem (nada foi criado); todo
o resto (500, redirect, `200` sem a frase) é `fatal` ambíguo com a amostra no log.

**O que entrou para o protocolo poder atender cliente, não só o CNPJ da casa:**

- **Endereço do ALVO, nunca padrão.** O pedido sai sob `declaracaoVeracidadeDados`, e o SP/São
  Paulo cravado só era verdade para a casa. `estado` = código IBGE da UF; `municipio` = id INTERNO do
  TJSP, que só `GET /municipios/{uf}` **autenticado** publica (`401` anônimo). Snapshot das 27 UFs
  (5.568 municípios, 27 GETs pela sessão) em `resources/data/tjsp-eproc-municipios.json`, lido por
  `App\Support\Consultas\MunicipiosEprocTjsp`. 34 grafias divergem do IBGE (ex.: "PARATI"): esses
  alvos, e todo alvo sem UF/município, ficam com a revenda (`aplicavelPara()` falso) — nunca chute.
- **Sub-endereço por pedido** (`EmailPedidoCertidao::gerar()`, como no SAJ), gravado em
  `correlacao.email_envio`: os 2 e-mails do TJSP casam com o pedido e o ingestor os ignora, em vez
  de cada pedido virar 2 itens de quarentena acionável.
- **`protocoloPronto()` amarrado à sessão gov.br.** `tjsp-eproc:sessao-manter` e
  `sessao-importar` gravam a janela declarada em cache (`App\Services\Rpa\SessaoEprocGovbr`);
  `protocoloPronto()` = liberação + `eproc_certidoes.protocolo_direto` + sessão viva com folga de
  5 min. `SESSAO_EXPIRADA` no pedido marca caída na hora, e o retry (que re-resolve `efetiva()`) sai
  pela revenda. Sessão caída = revenda protocola, sem deploy e sem `fatal` para o cliente.
- **Etapa 1 aceita vira `EM ANDAMENTO`** com o número do pedido; 1ª conferência em **1 min** (era 15).

**Ainda não exercido por envio real:** criminal (`modelo[]=2`) e 2º grau (`instancia=2`). PF no
cível 1º grau foi exercido em 24/11/2026 no modo "somente com CPF" (pedido 3221003, CPF do dono,
Negativa, PDF só com nome e CPF; ledger do [TJSP](../../provedores/tjsp/smokes.md)). Até então o
código marcava as caixas `*_nao_tem`, o que declararia que o consultado não tem pai nem mãe; nenhum
pedido PF tinha saído por aqui. 🔴 Validação recusada no TJSP volta como `302` para `/pedidoCertidao`
com o erro guardado para a próxima abertura do formulário ("Favor preencher o nome completo", medido
em 24/11), e não como `alert-danger` no corpo: o provider classifica isso como "pode ter sido criado"
(conservador, `fatal` com estorno). Acompanhar os primeiros lotes.

**Ligar** (trava nasce `false`; a env é o interruptor e desligar devolve tudo à revenda):

```bash
printf '\nEPROC_CERTIDOES_PROTOCOLO_DIRETO=true\n' >> .env   # append preserva o inode do bind
for c in app-1 scheduler-1 worker-1 worker-2 worker-3; do
  docker exec -u www-data oficialdata-$c php artisan config:cache; done
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan queue:restart  # conferir PID!
docker exec -u www-data oficialdata-app-1 php artisan tjsp-eproc:sessao-manter    # grava o estado
```

## 4.2.4 🟢 Em produção (2026-09-29) — 1º lote de cliente e o prazo de 5 dias úteis

Ligado às ~07:10 SP (env + `config:cache` ×5 + `queue:restart`, PIDs conferidos). **Lote 801**
(CNPJ de terceiro, as 3 certidões): as TRÊS protocolaram pelo caminho direto (pedidos 2678940,
2678941, 2678942) — primeira prova real do criminal (`modelo[]=2`) e do 2º grau (`instancia=2`).

| Certidão | Desfecho |
|---|---|
| Criminal 1º grau | gerada em ~2 s, **Negativa**, PDF anexo |
| Cível 1º e 2º grau | "Pedido Aceito" e **sem PDF** — análise manual do tribunal |

🔴 **O e-mail de pedido aceito diz: "será atendido em até 5 (cinco) dias úteis, excluindo a data da
solicitação".** Negativa limpa sai em segundos (envio #7, a criminal do 801); quem tem processos vai
para análise manual. Consequências, todas já no código:

- **Janela de conferência:** era 10 conferências (~3,5 dias corridos) e desistia antes do prazo do
  tribunal, estornando com a certidão em produção. Subiu para 14 e, no mesmo dia, virou a cadência
  abaixo, com teste que trava a janela ≥ 8 dias corridos.
- 🔴 **Cadência plana, não escada (2026-09-29, tarde).** A escada `30 → 120 → 360 → 720 → 1440` é de
  conferência PAGA; a do eproc é gratuita (§2.1), então esperar só atrasava: no 801 a 3ª conferência
  (09:46) marcou a próxima para 15:46, e as seguintes iriam a +12 h e +24 h. Hoje
  (`EprocCertidaoDiretaFonteBase::intervaloVerificacaoMinutos`): 1 min → 10 min → 30 min em relógio
  corrido (a negativa automática sai a qualquer hora, inclusive à noite), depois **1 h de expediente**
  (seg–sex 08–19 SP, feriado nacional fora, via `ExpedienteCartorio`), até 70 conferências (~6,4 dias
  úteis). Chaves opcionais em `advocacia.eproc_certidoes.*` (`intervalos_corridos_min`,
  `intervalo_expediente_min`, `max_verificacoes`, `expediente`) — ausentes, vale o default do código.
- 🟢 **O aviso "Certidão n. X gerada" antecipa a conferência (2026-09-29).** O eproc manda esse
  e-mail ao endereço do pedido segundos depois de emitir; o `certidoes:ler-inbox` (a cada 5 min)
  antes o IGNORAVA por ser pedido de protocolo. Agora `CertidaoEmailIngestor::anteciparConferencia`
  põe `proxima_verificacao_em = now()` e o sweep de minuto baixa pelo caminho normal — o e-mail não
  finaliza nada. Latência: ≤ 5 min em vez de até 1 h. "Pedido de Certidão Aceito" não antecipa.
  🔴 O assunto chega CRU em MIME (`=?utf-8?Q?Certid=C3=A3o?= n. … gerada`) — decodificar antes de casar.
- **Card diz quando é a próxima conferência:** contrato opcional `FonteAvisaProximaConferencia`
  (só o eproc implementa); a cada conferência sem PDF, `CertidaoPedidoService` reescreve a
  `mensagem` do bloco e grava `proxima_conferencia_em`: *"Aguardando o TJSP — prazo até 06/10.
  Próxima conferência: hoje às 11:38."* Prazo = 5 dias de SEMANA após o pedido (feriado não conta).
  🔴 Não usar `FonteEntregaEmHorasUteis`: aquele painel conta em minuto de EXPEDIENTE e jogaria para
  o dia útil seguinte a certidão que o eproc emite em segundos, à noite ou no fim de semana.
- ⏳ **Falta destaque na TELA** (hoje o aviso mora na `mensagem` do card): mostrar
  `proxima_conferencia_em` + prazo abaixo do status, no molde do painel `acompanhamentoPedido` do
  presenter. Ficou para quem está na interface (views e presenter tinham WIP de outra sessão).

Junto, no mesmo dia:
- **Logo do órgão:** o card leva a chave `*_direta`, e `config/orgaos.php` não mapeava as 3 do eproc
  nem a `cnd_federal_direta` — card sem logo. Mapeadas, e `CaminhoDiretoMarcaOrgaoTest` exige que
  toda direta de `CAMINHOS_DIRETOS` herde a marca da vendida.
- **Nomes:** cível 2º grau virou "…Cível — 2º grau, eproc (TJSP)"; a criminal 2º grau (DEPRO, por
  e-mail) virou "…Criminal — 2º grau, por e-mail ao DEPRO (TJSP)" e **saiu da vitrine** por
  `fonte_precos.ativo=false` (o DEPRO nunca respondeu o único e2e, pedido #28). Religar pelo painel
  Admin → Fontes.

## 5. O que herdar do SAJ (não redescobrir)

A frente do SAJ deixou padrões que valem aqui inteiros — leia
[`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md) §5 e §7 antes de começar:

- **Duas etapas = dois gates.** Conferir é idempotente e barato; protocolar é ato jurídico. Separe,
  e ligue o de conferência primeiro — ele começa a render antes de o protocolo estar provado.
- **O que o modelo não declara, não se envia.** No SAJ, mandar `dtNascimento` num modelo que não o
  declara derruba todo alvo nascido antes de 1968.
- **Abra o PDF real antes de liberar.** O TJMS escreve "verifiquei" onde o TJSP escreve "verificou", e
  isso virou INDETERMINADO numa certidão limpa. Tribunal novo, fixture nova.
- **Preço é do PRODUTO, não do caminho.** `custoCreditos()` lê a env da vendida. Zero na direta daria
  a certidão de graça a todo plano.
- **A revenda continua registrada** como saída de emergência: tirar a chave `*_direta` da liberação
  faz a paga voltar, sem deploy.
- **Sem fallback pago por baixo** (decisão de 2026-09-04): o que o caminho direto não entrega vira
  desfecho honesto, sem certidão e sem cobrança.

## 5.1 Decisão de 2026-09-13: revenda por ora, sessão longa em teste

> **Registro histórico, superado em 2026-09-19:** a medição fechou (§3.4). Horas de TTL não
> inviabilizam a sessão: renovação ativa mantém a janela rolante. O estado atual está na §6.

**Felipe decidiu:** manter as 4 na revenda InfoSimples (são R$ 0,84 de gasto histórico — a margem
não paga furar a parede do §3.1) e **medir se a sessão do gov.br sobrevive**.

A hipótese: login humano por certificado UMA vez, sessão persistida, robô reusando enquanto durar.
Se a sessão durar dias, o humano entra raramente e todo o resto (pedir, conferir, baixar) é nosso —
e provavelmente é HTTP simples, como no TJSP e no TJAL.

A infraestrutura já existe e é reusável: `docker/rpa/src/sessao.js` guarda cookie jar em volume
(`oficialdata_rpa_estado`), escrito para o ONR sob a invariante *"sessão é recurso único; login é a
parte cara e frágil, faz uma vez e usa muitas"*. Respeita `expiraEm` declarado pelo portal quando
existe.

**Medições, na ordem e todas grátis:**

- [x] Login humano, captura e reuso HTTP provados no TJSP; estado em `/estado/tjsp-eproc/` (§3.4).
- [x] TTL declarado e expiração sem toque conferidos; sessão rolante viável com manutenção ativa.
- [x] Download TJSP entregue em 2026-09-18 (§2.1).

⚠️ Enquanto isso, **nada muda para o cliente**: as 4 seguem vendendo pela revenda, normalmente.

## 6. Estado para quem pega

### Entrada e recuperação das certidões em 21/12/2026

- [x] **Conferência pública.** Os dois GETs do TJSP (`/download` e `/certidao/download`) usam
  `EsajProvider::AGENTE_EPROC`. O TJMS conserva o agente anterior. Em exceção, `pegar()` avisa
  somente tribunal, caminho e classe da falha. O formulário continua opcional. Sem resposta
  ao download, a etapa 2 retorna `retry`.
- [x] **Sessão do protocolo.** `eproc-certidoes-relogar.mjs` abre uma aba própria. No TJSP,
  `cdp-browser-ws.mjs` ativa `Fetch` nessa sessão antes de navegar. Cada requisição para
  `https://certidoes.tjsp.jus.br/*` recebe `User-Agent: GuzzleHttp/7`, inclusive na volta do SSO.
  Os demais cabeçalhos seguem intactos. Gov.br, captcha e outras abas mantêm o agente nativo.
  TJMS e TJSC não ativam `Fetch`. A falha na interceptação encerra a tentativa e identifica
  a operação. Ao fechar a aba, o cliente aguarda as liberações pendentes e desativa o filtro.
- [x] **Diagnóstico.** O vigia observa a navegação principal e reconhece a resposta do gov.br
  mesmo em redirecionamento imediato. Uma conexão cortada aparece como
  `certidoes.tjsp.jus.br: net::ERR_EMPTY_RESPONSE`. As URLs de autenticação contêm `state` e
  `nonce`. Não registrar a query nem a mensagem bruta do navegador.
- [x] **Cadência.** Após três falhas seguidas antes do gov.br, o vigia espera pelo menos
  30 minutos para abrir outra aba daquele tribunal. O log indica `proximaTentativa`.
  A contagem fica em memória e zera ao chegar ao gov.br, recuperar a sessão ou encontrar
  a sessão viva. A manutenção de cada tribunal e a gravação de `status.json` seguem em
  cada ciclo de cinco minutos mais o tempo de execução. Durante a pausa, a sessão caída
  continua `CAIDA`. O freio de gasto de `criarReloginComFreio` permanece independente.
- [ ] **Operação após o deploy.** O lançador `eproc-certidoes-relogar.sh` só copia os módulos
  para `/estado/eproc-relogin` quando o vigia está ausente. Encerrar com `SIGTERM` apenas
  o processo `node /estado/eproc-relogin/eproc-certidoes-relogar.mjs --vigiar`, esperar a saída,
  executar o lançador atualizado e conferir PID único e novo batimento. Preservar o contêiner
  e o Chrome compartilhado. [A prova gratuita](../../provedores/tjsp/smokes.md#2026-12-21--entrada-das-certidões-eproc-r-0)
  chegou ao formulário de login. A sessão autenticada e a entrega aguardam observação em uso normal.

Para diagnosticar a sessão após a publicação, conferir a agenda e o batimento antes de
intervir. O comando de manutenção renova o jar quando válido. Em caso de `SESSAO_EXPIRADA`,
verificar o motivo informado pelo vigia antes de recorrer à importação manual do §3.4.

```bash
docker exec oficialdata-scheduler-1 php artisan schedule:list | grep tjsp-eproc
docker exec oficialdata-app-1 php artisan tjsp-eproc:sessao-manter
```

### Histórico de setembro de 2026

O protocolo direto do TJSP foi ligado em produção em 29/09/2026 (§4.2.3 e §4.2.4).
Depende de `EPROC_CERTIDOES_PROTOCOLO_DIRETO=true`, da chave liberada e da sessão viva.

Conferência própria do TJSP entregue (§2.1); mecanismo de sessão persistida construído e provado
em produção (§3.4) — **funcionou perfeito por 2 dias e 8h contínuos** (dezenas de renovações no log
do `rpa-1`, que nunca reiniciou nesse intervalo). 🔴 **Em 2026-09-22 a sessão TJSP MORREU, causa
verificada no log, não suposta:**

- Última renovação boa: **05:40:10**, válida até **06:40:10**.
- `app-1`/`scheduler-1` foram recriados às 05:51 (deploy alheio a esta frente — `app-1` com 4
  restarts no boot atual).
- O log do `rpa-1` (fonte confiável: ele não reiniciou) fica **mudo entre 05:40:10 e 07:12:09** —
  92 min sem nenhuma entrada, nem sucesso nem erro.
- Mas o log do PRÓPRIO scheduler mostra que ele TENTOU: disparou `tjsp-eproc:sessao-manter` em
  background às 06:03, 06:20:38 e 06:40:35 — bem dentro da janela morta. **As 3 tentativas nunca
  chegaram no `rpa-1`** e não deixaram `Log::warning` nenhum no Laravel.
- Conclusão: não foi "cron parado" — foi `runInBackground()` engolindo a falha. Um processo em
  background morto no meio (provavelmente órfão do recreate, mecanismo exato não reproduzido)
  desaparece sem rastro, porque a saída vai pra `/dev/null` e o `Log::warning` só dispara se o
  processo sobreviver até essa linha.

✅ **Corrigido no mesmo dia** (`routes/console.php`): tirado `runInBackground()` do agendamento —
agora roda inline, o `schedule:work` espera terminar e garante 1 linha de log sempre (sucesso ou
falha), igual aos outros comandos HTTP-only da lista. Custo: ~1-2s de bloqueio a cada 20 min,
desprezível. **Achado que generaliza pro playbook:** `runInBackground()` em job de manutenção de
sessão é ponto cego — nunca usar sem garantir log de conclusão por outro caminho.

✅ **TJSC relogado no mesmo dia**, com um 2º bug achado e corrigido: o marcador de "login vivo"
(`/pedidoCertidao` como `<a href>`) era específico do TJSP — o TJSC autentica idêntico mas navega
o menu por JavaScript. Trocado pra `/logout` (presente nos dois tenants), commit `20084dc`,
imagem `rpa-20260922-20084dc-amd64` já em produção. **TJSP e TJSC confirmados vivos e renovando
depois do rebuild.** Script `docker/rpa/ferramentas/login-humano-vnc.sh` elimina a reconstrução
manual do acesso VNC. O TJMS entrou posteriormente no vigia, com entrada em `/login`.

## Log de progresso

- 2026-12-21 — Conferência e entrada do TJSP com agente por host, diagnóstico do Chrome e intervalo por tribunal em caso de falhas consecutivas antes do gov.br.

- 2026-09-29 (tarde) — **Ligado em produção.** Lote 801: criminal Negativa em 2 s; cíveis em
  análise manual ("até 5 dias úteis"). Janela de conferência 10→14, aviso de próxima conferência no
  card (`FonteAvisaProximaConferencia`), logo do órgão nas diretas, criminal 2º grau (DEPRO) fora
  da vitrine. Falta: destaque visual do aviso na tela (§4.2.4).

- 2026-09-29 — **Envio real #7 protocolou** (pedido 2678909, gerado em 5 s): o 500 era
  `certidao_terceiros` vazio. Classificador de resposta, endereço real do alvo (snapshot dos
  municípios do TJSP), sub-endereço por pedido e `protocoloPronto()` amarrado à sessão gov.br
  (`SessaoEprocGovbr`). Sem rebuild do RPA. Trava `EPROC_CERTIDOES_PROTOCOLO_DIRETO` pronta, ainda
  desligada em produção (§4.2.3).

- 2026-09-19 (noite) — **ATIVAÇÃO em produção:** 2ª sessão de VNC do dia (a 1ª morreu no
  `--force-recreate` que instalou o mecanismo), jar TJSP importado via `--arquivo`/STDIN (achado:
  `Storage.getCookies` do CDP traz 1 cookie residual com nome vazio, rejeitado pelo validador —
  filtrado manualmente antes de importar), `sessao-manter` renovou manualmente. Agendamento de 20
  min rodando desde então, sem ação humana adicional prevista até a sessão cair de verdade.
- 2026-09-19 — Passo 3: imagem incremental instalada, 25 testes Node e smoke HTTP/Artisan/scheduler
  aprovados. Divergência imagem × checkout registrada; preservadas as rotas TJBA/PJe em uso.
- 2026-09-19 — Passo 2: importação Laravel por CDP/arquivo/STDIN, manutenção dos dois tribunais a
  cada 20 minutos e 49 testes Laravel verdes. Runbook de ativação incluído; requer sessão NOVA.
- 2026-09-19 — Passo 1: sessão persistida, extrator CDP e rotas HTTP versionados; oito testes sem
  rede no Node 22. Nenhum cookie expirado reutilizado, login automatizado ou pedido protocolado.
