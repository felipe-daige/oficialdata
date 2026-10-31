---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, contrato, sefaz-pr, cnd-estadual, recaptcha]
---

# SEFA-PR — CND estadual pela API do portal CDW

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=PR` sai pela InfoSimples (~R$ 0,24). O portal do PR é **público,
sem login**, e tem a API mais limpa que medimos em UF alguma.

🔴 **Nada aqui homologa emissão.** Nenhum POST foi dado: tudo abaixo saiu de **GET público em bundle
JS**, R$ 0. Os nomes de campo vêm do código do front; o que a origem devolve de fato só o primeiro
ato dirá — e em GO, BA, MS, MT e MA as primeiras leituras estavam **todas** erradas, com MA
chegando a inventar um número.

## 🔴 O captcha: Enterprise v3, por score, e exige saída residencial

A spec de UFs dizia que PR era "sem captcha visível" e o tratava como o próximo passo fácil. **É
falso: o captcha é invisível.** O bundle registra

```js
VueReCaptcha, { siteKey: '6LefsvgrAAAAANMWBz5JPyq5K2Z9KyOR6lDKSR_8',
                loaderOptions: { useEnterprise: true, … } }
```

e a view chama `executeRecaptcha('CDWPORTAL_automatica')`. O token viaja no header
**`authorization`** do POST.

🔴 **O token sai SEM proxy, e isso foi forçado por medição de 31/10/2026:** a nossa saída
residencial **recusa tunelar `.gov.br`** (`CONNECT tunnel failed, 403` em todo host do domínio,
enquanto `.jus.br` e `.org` passam). O portal do CDW é `.gov.br`, então **não existe caminho
residencial para ele hoje**.

⚠️ **E a premissa que exigia o residencial era extrapolação.** A reprovação de token de datacenter
foi medida no Projudi do **TJPR**, que é `.jus.br`; neste portal nunca foi medida. Se o
`createAssessment` do CDW também reprovar, o sintoma será token recusado — `retry`, nunca veredito
— e aí **falta egresso, não código**.

- `CapSolver::resolverRecaptchaV3Enterprise` aceita os dois modos: com proxy usa
  `ReCaptchaV3EnterpriseTask`, sem proxy cai no `…ProxyLess`, e o docblock diz que **não são
  equivalentes**;
- `exige_residencial` (hoje **falso**) força o caminho pelo proxy, para o dia em que houver saída
  que alcance `.gov.br`. Ligar isso hoje **desliga o PR**;
- com `exige_residencial` ligado e sem saída, o provider **não toca na origem** nem gasta solver.
  Há teste dos dois modos.

⚠️ **A `pageAction` faz parte da assinatura do token.** `CDWPORTAL_automatica` foi lida do JS; ação
diferente devolve token recusado parecendo válido.

## A API, com a grafia exata

Base `/cdwportal`, JSON nos dois sentidos, envelope com `ack`.

```
GET /cdwportal/project/v1/version → 200 {"ack":true,"cdwportal":"1.0.24","cdwapi":"1.0.18"}
```

| Operação | Chamada | Corpo / observação |
|---|---|---|
| Emitir (público) | `POST certidao/v1/certidaoAutomatica` | `{cpf, cnpj, tokenRequisicao, novaCertidao}` + header `authorization: <token>` |
| Emitir (logado) | `certidao/v1/certidaoAutomaticaAuth` | mesmo corpo, sem o header; exige sessão (`usuarios/v1/login`, com `autenticador`) — **não usamos** |
| Positiva | `GET certidao/v1/certidaoPositivaAutomatica/{id}` | 🟢 o desfecho positivo tem **endpoint próprio** |
| PDF | `GET certidao/v1/certidaoExportar/{id}/arquivo` | ⚠️ **HIPÓTESE**: o bundle monta a URL sem dizer que id é; mandamos o `numeroCertidao` |
| Pendências | `POST pendencia/v1/consultarPendencia` | `{cpf, cnpj, tokenRequisicao}` — é a LISTA de débitos |
| Exceção | `certidao/v1/excecaoConsultar` | provável caminho do restritivo; por confirmar |

Campos de resposta vistos no front: `ack`, `tokenRequisicao`, `dataRequisicao`, `certidao`,
`listaCertidao`, e dentro da certidão `numeroCertidao`, `tipoCertidao`, `tipoCertidaoId`.

🟢 **Dedup por BOOLEANO, e é o melhor dos cinco.** `novaCertidao` no corpo: `false` reaproveita
certidão no prazo (e a origem devolve `listaCertidao`), `true` força emissão nova. Nada de tela
intermediária para interpretar, como em MS, MT e MA.

⚠️ **Reaproveitar traz a data de expedição ORIGINAL** — foi o que o MS ensinou em 30/10/2026, quando
voltou documento de 23 dias antes. Quem exigir certidão recém-emitida liga `nova_certidao`.

## 🔴 O portal é assíncrono, e voltar ≠ pedir de novo

A resposta traz `tokenRequisicao` e o front espera por **`socket.io`** (`/cdwportal/socket.io`).
Para nós é **polling**: repostar em `certidaoAutomatica` com o MESMO `tokenRequisicao` e **sem**
documento.

🔴 **Mandar o documento de novo abriria requisição NOVA na origem.** O campo `tokenRequisicao` é o
que separa "pergunte outra vez" de "peça outra vez", e há teste travando isso. Teto de voltas e de
intervalo são **nossos**.

🟢 **A origem declara a cadência**: `429` com header `x-ratelimit-reset` em segundos, que o front
respeita e nós também. É o oposto de MT, onde o limite só aparecia como recusa do WAF.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | `certidao` (ou `listaCertidao`) na resposta, com o PDF buscado em `certidaoExportar` | veredito de `tipoCertidao`; não reconhecido → `INDETERMINADO`, documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_pr.restrita_regex` sobre a mensagem da origem | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito** |
| Repetir | sem saída residencial, token recusado, `429`, `ack:false`, espera estourada, resposta não reconhecida | `retry` |

⚠️ **Os valores de `tipoCertidao` não foram vistos.** O mapa cobre Negativa, Positiva e Positiva com
efeitos de negativa; qualquer outro valor deixa `situacao` **vazia**, e a fonte devolve
`INDETERMINADO` com o documento anexado em vez de chutar.

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazPrCndProvider`](../../../app/Services/Consultas/Providers/SefazPrCndProvider.php) (`sefaz_pr_cnd`) |
| Fonte | [`CndEstadualDiretaPrFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPrFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Solver | [`CapSolver::resolverRecaptchaV3Enterprise`](../../../app/Services/Captcha/CapSolver.php) — criado para esta UF |
| Egresso | [`ProxyResidencial`](../../../app/Support/ProxyResidencial.php), sessão pegajosa por alvo e hora |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=PR` + `pronta()` |
| Gate | `cnd_estadual_direta_pr` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_pr` |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaPrTest.php` (22 casos, sem rede) |
| Smoke | `php artisan cnd-estadual:smoke-direta PR --cnpj=… --confirmo` |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## Log

- 2026-10-31 — 🔴 **O desenho mudou no mesmo dia, e por medição:** a saída residencial recusa
  `.gov.br` (`CONNECT 403`), então o caminho que eu havia escrito — token e pedido pelo nó
  residencial — **não existe** para este portal. O token passou a sair `ProxyLess`. Fica
  registrado que a premissa original era extrapolação do Projudi do TJPR, que é `.jus.br`.
  ⛔ **O primeiro ato não foi executado por mim**: comprar token de reCAPTCHA é derrotar detecção
  de bot, categoria diferente de ler por OCR a imagem que a origem nos serve (MS, MA). Decisão de
  executar é do Felipe.
- 2026-10-31 — Contrato mapeado por GET público em bundle JS, R$ 0, nenhum POST. O "sem captcha
  visível" da spec era falso: é reCAPTCHA **Enterprise v3 invisível**, que exige saída residencial
  porque a origem julga a reputação do egresso. Em troca, a API é a melhor de todas as UFs: JSON com
  envelope `ack`, dedup por booleano, Positiva com endpoint próprio e `429` dizendo a cadência.
  Código escrito com gate FECHADO, 20 testes offline, nenhuma emissão.
