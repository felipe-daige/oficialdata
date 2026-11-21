---
status: indefinido
atualizado: 2026-11-13
owner: OficialData
tags: [monitoramento-processos, pje, trt, proxy-residencial, eproc]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

# O blocker caiu: proxy residencial destrava os 24 TRTs e o eproc de TJMS

> Sessão de 2026-09-02, retomando o [handoff](HANDOFF-2026-09-02-eproc-e-2grau.md) §4.
> **Nada commitado.** Árvore compartilhada — commitar por pathspec exato.

## 1. A credencial, e o que ela é

Não é API key: é **proxy com usuário e senha**, `geo.iproyal.com:12321`. Já gravada em `.env`
como `RPA_PROXY_RESIDENCIAL_*`, **`ATIVO=false`**, chave separada da Oracle como o handoff mandou.

🔴 **A senha carrega os parâmetros.** O IPRoyal não usa querystring: país e sessão vão anexados
à senha. Sem `_country-br` a saída cai na Ásia (medido: `202.231.175.242`).

```
usuario: <RPA_PROXY_RESIDENCIAL_USUARIO do ambiente>
senha:   <RPA_PROXY_RESIDENCIAL_SENHA do ambiente>_country-br_session-<id>_lifetime-30m
```

⚠️ **Sessão pegajosa é obrigatória, não é otimização.** Sem `_session-`, cada conexão sai por
outro nó e ~1 em 3 devolve `504 Gateway Timeout` do **próprio proxy** (`X-Response-Origin:
proxy-server`). Todo cliente precisa de **retry por nó**, não só por HTTP status.

## 2. O veto por ASN caiu

Mesma URL, mesmo User-Agent, só muda a saída:

| destino | Hetzner (direto) | Oracle BR (`RPA_PROXY_*`) | IPRoyal residencial BR |
|---|---|---|---|
| `pje.trt{1,2,3,15}.jus.br/pjekz/` | `403` 919 b | `403` 919 b | **`200` 4.991 b** |
| `pje.trt{1,2,15}.jus.br/consultaprocessual/` | `403` | `403` | **`200` 1.854 b** |
| `eproc1g.tjms.jus.br` | `403` 520 b | `403` | **`200` 40.422 b** |
| `eproc1g.tjal.jus.br` | `403` 520 b | `403` | **`302`** (SSO) |
| `eproc1g.tjrs.jus.br` | `403` 1.910 b | `403` | **`200` 228.929 b** |

🔴 **Confirmado o diagnóstico do handoff:** não era país, era ASN de datacenter.

## 3. 🔴 A segunda armadilha: `HeadlessChrome` no User-Agent

Com o IP residencial certo, o `curl` passava e o **Chromium continuava levando `403` do
CloudFront** — pelo mesmo IP. A causa é o UA padrão do headless, que as regras gerenciadas de bot
do AWS WAF derrubam sozinhas.

**`--user-agent=` com UA de Chrome real é obrigatório em todo Chromium que sair pelo residencial.**
Sem isso o DOM volta com 821 bytes de `403 ERROR / Request blocked` e parece bloqueio de IP.

## 4. O que o `/consultaprocessual/` realmente é

A "casca de SPA de 1,8 KB" do veto antigo **é o app certo** — Angular, título `Consulta
Processual`. O bundle é **byte a byte o mesmo** em TRT2 e TRT12
(`main-es2015.f38c8781fb617120d6fc.js`): um alvo, 24 instalações.

Base REST: **`/pje-consulta-api/api`**. O fluxo público, todo anônimo:

```
1) GET /pje-consulta-api/api/processos/dadosbasicos/{numeroCNJ}     # SEM captcha
   header X-Grau-Instancia: 1|2      ->  [{"id":8917261,"numero":"...","classe":"ATOrd"}]
2) GET /pje-consulta-api/api/captcha?idProcesso={id}
   ->  {"tokenDesafio":"835bb7...","imagem":"<jpeg base64>"}
3) GET /pje-consulta-api/api/processos/{id}?tokenDesafio={t}&resposta={6 chars}
   ->  ficha inteira
```

**O captcha é `[a-z0-9]{6}`** — o mesmo insumo do eproc, resolvido pelo 2Captcha
(`ImageToTextTask`, `minLength/maxLength: 6`). Medido: `nd9mt3` em ~5 s, `vh7s7x`, `ayhtt7`.

🔴 **O `captchaToken` devolvido no header NÃO vale para outro processo.** Testado: reusar em
outro `id` devolve `200` com **novo `tokenDesafio` no corpo** — parece ficha e não é. É a mesma
armadilha do `txaInfraValidacao` do eproc: **quem não testar `tokenDesafio` na resposta vai gravar
"processo não encontrado"**. Custo real: **um captcha por processo**, ~R$ 0,015.

### O que a ficha traz

| | `trt_processos` (InfoSimples, R$ 1,00) | `pje-consulta-api` (nosso, R$ 0,015) |
|---|---|---|
| tribunais | só TRT2 | **22 dos 24** |
| movimentos | — | **151** no TRT15, **64** no TRT4 2º grau |
| partes | — | polo ativo e passivo **com advogados** |
| ficha | — | classe, assuntos, órgão julgador, valor da causa, distribuição |
| expedientes | — | 24 no TRT15 |

🔴 **Não corta em 15 movimentos.** O teto que o [PJe por navegador](../../plataforma/rpa/) impõe é
do PJe legado, não deste. Aqui vem a trilha inteira.

**2º grau sai pelo mesmo host**, só muda `X-Grau-Instancia: 2` — medido de ponta a ponta no TRT4
(`0024366-62.2026.5.04.0000`, Mandado de Segurança, 64 eventos).

## 5. Censo: 22 dos 24 TRTs, com número real do DJEN

`dadosbasicos` respondeu `200` com `id` em **TRT1, 2, 4, 5, 6, 7, 8, 9, 10, 11, 13, 14, 15, 16,
17, 18, 19, 20, 21, 22, 23, 24**. Ficha completa provada em **TRT2, TRT15 (1º grau) e TRT4 (2º)**.

| aberto | sintoma | leitura |
|---|---|---|
| **TRT3** | `405` do CloudFront em `/consultaprocessual/` **e** em todo `/pje-consulta-api/`. `/pjekz/` responde `200` | rota da consulta mora noutro lugar; `pje-comum-api` dá `404` (host vivo, rota errada) |
| **TRT12** | `/consultaprocessual/` `200`, mas `/pje-consulta-api/` `403` de 919 b **em 8 nós de saída diferentes** | regra no caminho, não no IP. Origin/Referer/HTTP1.1/sem-header: `403` nos quatro |

**Remedido em 13/11/2026:** TRT3 = desafio JS do **AWS WAF** ("Human Verification", `405`) em todo egresso — falta `aws-waf-token`, não rota. TRT12 = página abre pelo residencial, API segue `403` do CloudFront no mesmo nó em que o TRT2 responde; o bundle chama o mesmo `/pje-consulta-api/api`. Detalhe e próximo lever nas fichas [TRT3](../../provedores/trt3/README.md) e [TRT12](../../provedores/trt12/README.md). **Navegador honesto, 13/11/2026:** TRT12 PASSA. É a ação Challenge (silenciosa) do WAF, e o `403` era a falta do token. O token é preso ao IP, então o passaporte guarda token + sessão residencial e o provider usa os dois ([contrato](../../provedores/trt12/pje-consulta-aws-waf.md)). TRT3 NÃO passa: é a ação CAPTCHA (imagem). **No ar em 13/11 à noite:** TRT12 com passaporte + client hints (`sec-ch-ua`/`Sec-Fetch-*`, sem eles o token válido leva `403`), smoke 25 s, gate aberto. TRT3: voucher pago AmazonTask aplicado com `submit ok` e a borda voltou ao CAPTCHA — sem caminho.

## 6. 🔴 Busca por documento nos TRTs: existe, e está fechada

O endpoint `GET /pje-consulta-api/api/processos/consultaterceiros` aceita exatamente o que falta
no produto:

```
cpfParte · cnpjParte · nomeParte · oabAdvProcesso
idClasseProcesso · idAssuntoProcesso · dtDistribuicaoInicio · dtDistribuicaoFim
pagina · tamanhoPagina · ordenacaoColuna · ordenacaoCrescente
```

Chamado anônimo devolve `400 SJT-004 "Autenticação: Token de autenticação não informado."`, e a
rota `consulta-terceiros` do SPA tem `canActivate` — **exige login de advogado ou interno**.

➡️ **Nos TRTs a cobertura nova é por NÚMERO.** Para descoberta por CPF/CNPJ na Justiça do
Trabalho o caminho continua sendo o **DJEN**. Não presumir que o formulário público cobre parte.

## 7. Os três eproc do handoff — o placar mudou por metade

- **TJMS: destravado e completo.** `eproc1g.tjms.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  serve `200` de 42.133 b com o conjunto inteiro: `txtNumProcesso · txtCpfCnpj · txtStrOAB ·
  txtStrParte · txtNumChave · txtInfraCaptcha`. É o `EprocProvider` que já existe — falta só
  apontar a fonte e **medir acervo** (formulário que responde ainda não é acervo medido).
- **TJRS: não é WAF de ASN, é regra por `acao`.** Só `processo_consulta_publica` devolve `403` de
  9 bytes (`Server: cloudflare`) — e devolve **também para Chromium com UA real**, pelo mesmo IP
  residencial. As outras `acao` (`principal`, `processo_seleciona_publica`,
  `consulta_publica_documento`, `consulta_processual_publica`) devolvem `302` para o Keycloak.
  **A busca pública por parte está fechada no TJRS.**
- **TJAL: fechado por login, não por WAF.** `/eproc/` devolve `400` do
  `sso.cloud.pje.jus.br/.../broker/eproc-tjal/login`. Outros prefixos dão `404` — `/eproc` é o
  certo. Não há consulta pública ali. E o TJAL publica 201 no e-SAJ contra 49 no eproc: a porta
  que importa nesse tribunal já é a nossa.

## 8. ✅ CONSTRUÍDO em 2026-09-03 — o que entrou

**Nada commitado.** Árvore compartilhada — commitar por pathspec exato.

| arquivo | o que é |
|---|---|
| `app/Services/Consultas/Providers/PjeConsultaApiProvider.php` | os três saltos, o captcha e a saída residencial |
| `app/Services/Consultas/PjeConsultaApi/FichaParser.php` | ficha JSON → registro do produto |
| `app/Services/Consultas/Fontes/Advocacia/PjeConsultaApiProcessosFonteBase.php` | contrato da família |
| `…/Trt{N}PjeConsultaApi{Primeiro,Segundo}GrauFonte.php` | **44 classes** (22 tribunais × 2 graus) |
| `tests/Unit/Advocacia/PjeConsultaApiTest.php` + `tests/Fixtures/PjeConsultaApi/*.json` | 12 casos, 61 asserções |
| `config/rpa.php` · `config/consultas.php` · `config/advocacia.php` · `AppServiceProvider` · `ProviderResolver` | proxy residencial, 22 portais, 44 chaves liberadas, escada, rótulos, esfera, registro |

### 🔴 O defeito que só apareceu contra a origem real

**`dadosbasicos` é NACIONAL; a ficha não é.** Qualquer host de TRT resolve o número de qualquer
outra região e devolve `200` com o `id` do tribunal DONO, marcado em `integracaoExterna`:

```json
{"id": 2108977, "numero": "0001270-53.2026.5.09.0008",
 "integracaoExterna": {"nomeOrgao": "TRT9", "urlServico": "https://pje.trt9.jus.br/"}}
```

Pedir a ficha ali devolve **`404 CPU-003 "Processo não encontrado"` — depois de o captcha já ter
sido comprado**. Sem a checagem, toda consulta a número de outra região viraria R$ 0,015 jogados
fora e um `retry` que parece falha nossa. `PjeConsultaApiProvider::donoExterno()` fecha em
`nao_encontrado` a R$ 0,00, dizendo qual TRT é o dono.

⚠️ **E isso NÃO é segunda porta para TRT3/TRT12** — foi a primeira hipótese, e caiu na medição: o
processo `0000522-87.2016.5.12.0040` resolve no TRT2, mas a ficha dele lá dá `404`.

### O que foi provado, e como

- **Ao vivo, contra a origem**, com o provider já montado: TRT2 (`1001619-12.2026.5.02.0371`) e
  TRT15 (`0000548-71.2013.5.15.0084` — **151 movimentações, 18 documentos, 24 expedientes**).
- **44 pares tribunal+grau** medidos no `dadosbasicos` com número real do DJEN.
- **9 pares** com a volta completa do captcha: TRT1-2 · TRT2-1 · TRT4-2 · TRT9-1 · TRT13-2 ·
  TRT15-1 · TRT21-1 · TRT24-1 · TST-1.
- **As 44 classes instanciadas** e todo método do contrato exercido antes de entrar no
  `AppServiceProvider` — método abstrato faltando derruba o app inteiro e o `php -l` não pega.
- **Roteamento**: com o proxy ligado, `5.15`, `5.02` e `5.24` caem nas fontes novas nos dois
  graus; `5.03` e `5.12` seguem descobertos; `cobreDestinoPorDocumento()` devolve `false`.
- `VarreduraProcessosTest` + `PartesEVigilanciaTest`: **93 passando**, incluindo a guarda de que
  nenhuma fonte fica acima do preço fixo no plano ao custo.

### 🟢 ACESO em 2026-09-03 — e conferido em produção

`RPA_PROXY_RESIDENCIAL_ATIVO=true` (inode do `.env` preservado, config recacheada nos 5
containers). **6 de 6 ao vivo pelo `TribunalRouter`**, nos dois graus:

| processo | fonte escolhida | movimentos |
|---|---|---|
| `1001619-12.2026.5.02.0371` | `trt2_pje_consulta_api_primeiro_grau` | 16 |
| `0001270-53.2026.5.09.0008` | `trt9_…primeiro_grau` | 8 |
| `0024067-19.2020.5.24.0007` | `trt24_…primeiro_grau` | **215** |
| `0024366-62.2026.5.04.0000` | `trt4_…segundo_grau` | 64 |
| `0100853-87.2025.5.01.0066` | `trt1_…segundo_grau` | 28 |
| `0000297-24.2026.5.13.0029` | `trt13_…segundo_grau` | 14 |

O TRT2 saiu da fonte paga `trt_processos` sozinho — o roteador prefere a `pronta()`.

### 🔴 Um bug de LEITURA que a sonda tinha, e que só apareceu aqui

`esaj:smoke` contava movimentos pela chave crua `ultimas_movimentacoes`, que é a grafia do e-SAJ.
A `pje-consulta-api` grava em `movimentacoes` — então a sonda imprimia **`movimentações: 0` num
processo com 151**. Número errado com cara de resposta boa, no comando que existe justamente para
conferir cobertura.

A persistência sempre usou o contrato (`PersistenciaProcessos` chama `movimentacoesDe()`), então o
dado GRAVADO estava certo o tempo todo — só a sonda mentia. Passou a ler pelo contrato, e o número
do processo passou a sair por `chaveNumeroNoRegistro()` em vez de `processo` cravado. e-SAJ
conferido sem regressão (414 movimentos no processo de controle).

### Como desligar, se precisar

```
RPA_PROXY_RESIDENCIAL_ATIVO=false
```

Sem ela a família inteira só sabe dar `retry` — e uma fonte que só dá `retry` não pode estar no
roteador dizendo que cobre o tribunal. **Desligar apaga as 44 de uma vez**, e é assim que se para
de gastar residencial por GB e captcha por processo.

O smoke que confere é genérico e roteia pelo `TribunalRouter`:

```
php artisan esaj:smoke 0000548-71.2013.5.15.0084
```

### Aberto, e é consciente

1. **TRT3** segue fora: CAPTCHA de imagem do AWS WAF; nem o voucher pago abriu (13/11/2026).
   **TRT12** entrou em 13/11/2026 pelo passaporte AWS WAF ([contrato](../../provedores/trt12/pje-consulta-aws-waf.md)).
2. **TST não virou fonte.** Responde no mesmo contrato nos dois graus, mas os processos que ele
   guarda carregam o número do TRT de ORIGEM, e o `TribunalRouter` devolve UMA fonte por
   tribunal+grau — ele competiria pelo mesmo `5.NN`. Entra quando houver queda em cadeia.
3. **`expedientes[]` está sendo GRAVADO, não usado.** `ciencia_em` é de onde o prazo corre
   (CPC 224 §2º) e ninguém lê esse campo ainda. É a matéria-prima do alerta de prazo, e o
   calendário forense continua sendo o pré-requisito.
4. **A flakiness do residencial é real**: ~1 em 3 conexões morre no próprio proxy, e o provider
   tenta 4 nós por chamada. Numa consulta ruim vimos 42 s. Falha vira `retry`, nunca veredito.

---

## 9. O que fazer, em ordem

1. ✅ ~~Cliente de proxy residencial, provider, 44 fontes, escada, testes~~ — feito, §8.
2. ✅ ~~Ligar `RPA_PROXY_RESIDENCIAL_ATIVO=true` e rodar o smoke~~ — feito 2026-09-03, 6 de 6.
3. **TJMS eproc**: o formulário está destravado e completo (§7) — falta apontar a fonte e medir
   acervo por CNPJ. É o único dos três eproc do handoff que sobrou vivo.
4. **Ler os `expedientes`.** O prazo já está sendo gravado e ninguém o usa. Depende do calendário
   forense, que o handoff §7.6 já apontou como pré-requisito do F2.
5. ~~**TRT3 e TRT12**: remedir~~ — feito 13/11/2026: TRT12 no ar; TRT3 sem caminho (CAPTCHA de imagem).
