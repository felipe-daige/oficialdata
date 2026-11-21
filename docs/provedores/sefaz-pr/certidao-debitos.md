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

🟡 **Ato real em 31/10/2026: certidão NEGATIVA nº 40727028-20, 8,5 s, R$ 0,0200 — mas SEM o PDF.**
O veredito e o número vieram; o documento e as datas, não. Ledger: [smokes](smokes.md).

🟢 **O ato desmentiu a exigência de saída residencial**: o token foi aceito **sem proxy**, de
primeira. A premissa vinha do Projudi do TJPR (`.jus.br`) e eu a estendi a este portal sem medir.

🔴 **E confirmou, pela sexta UF seguida, que ler o contrato pelo front não basta**: o
`certidaoExportar` não aceita o `numeroCertidao`, e as datas têm outro nome.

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
| PDF | `GET certidao/v1/certidaoExportar/{id}/arquivo` | 🔴 **o `numeroCertidao` NÃO serve** — medido em 31/10/2026 com `40727028-20`. O id correto segue desconhecido, e o bundle não diz |
| Pendências | `POST pendencia/v1/consultarPendencia` | `{cpf, cnpj, tokenRequisicao}` — é a LISTA de débitos |
| Exceção | `certidao/v1/excecaoConsultar` | provável caminho do restritivo; por confirmar |

Campos de resposta vistos no front: `ack`, `tokenRequisicao`, `dataRequisicao`, `certidao`,
`listaCertidao`, e dentro da certidão `numeroCertidao`, `tipoCertidao`, `tipoCertidaoId`.

✅ **O objeto `certidao` MEDIDO em 31/10/2026**, capturado em disco em vez de adivinhado:

```json
{
  "numeroCertidao": "40727028-20",
  "tipoCertidaoId": 1,
  "tipoCertidao": "Certidão Negativa de Débitos Tributários e de Dívida Ativa Estadual - Automática",
  "nomeRequerente": "CNPJ não consta no Cadastro de Contribuintes do ICMS/PR",
  "idRequerente": "63112970000107",
  "tipoRequerente": "cnpj",
  "emissao":  "2026-10-31T18:18:50.513Z",
  "validade": "2027-02-28T03:00:00.000Z"
}
```

🔴 **`dataEmissao` e `dataValidade` NÃO existem** — eu os havia lido do front. Os campos são
**`emissao`** e **`validade`**, em **ISO 8601 UTC**.

🔴 **E a data é lida no fuso de São Paulo**, porque validade de certidão é **dia civil**, não
instante UTC. A origem carimba a validade às `03:00Z`, que é meia-noite em Brasília — nesse padrão
UTC e SP coincidem. A conversão existe para o instante anterior: `02:00Z` do dia 1º ainda é o dia 28
no Brasil, e ali o UTC erraria o dia.

🟢 **PR também certifica quem não é contribuinte dele**: `nomeRequerente` traz "CNPJ não consta no
Cadastro de Contribuintes do ICMS/PR" e a certidão sai negativa — igual a MT e MA.

⚠️ **Não há outro id no objeto além de `numeroCertidao` e `tipoCertidaoId`**, então o id do
`certidaoExportar` segue em aberto: o provider tenta o número com e sem pontuação e, falhando,
guarda a resposta do endpoint em `storage/app/cnd-estadual-desconhecida/pr-exportar-*.txt`.

🟢 **O fluxo saiu SÍNCRONO**: a certidão veio no primeiro corpo, sem `tokenRequisicao`. O caminho
assíncrono está implementado e testado, mas **não foi exercitado por nenhum ato**.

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
| Testes | `tests/Feature/Consultas/CndEstadualDiretaPrTest.php` (29 casos, sem rede) |
| Tempo | `consultas.tempos_fontes.cnd_estadual.sefaz_pr_cnd` — 8,5 s, 1 amostra |
| Smoke | `php artisan cnd-estadual:smoke-direta PR --cnpj=… --confirmo` |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## Log

- 2026-10-31 — ✅ **Campos de data corrigidos contra o objeto REAL da origem** (2º ato): são
  `emissao` e `validade`, em ISO 8601 UTC, lidos no fuso de São Paulo porque validade é dia civil.
  O 2º ato também exercitou o **dedup contra a origem de verdade** (`reemissao_vigente`, mesma
  certidão 40727028-20 com a data de expedição original — a lição do MS confirmada no PR). Para o
  PDF, duas correções: a API é JSON de ponta a ponta e o código exigia corpo começando em `%PDF`,
  descartando em silêncio um envelope `{"arquivo":"<base64>"}`; e o id do `certidaoExportar` passa a
  ser tentado com e sem pontuação, guardando em disco o que o endpoint responder. 29 testes.
- 2026-10-31 — 🟡 **Ato real: certidão 40727028-20, NEGATIVA, 8,5 s, R$ 0,0200 — sem o PDF.**
  Executado pelo Felipe. Provou que o token é aceito **sem proxy**, de primeira, derrubando a minha
  extrapolação do TJPR; e que o fluxo pode ser **síncrono** (o polling segue sem medição). Expôs
  duas lacunas: o `certidaoExportar` não aceita o `numeroCertidao`, e `dataEmissao`/`dataValidade`
  não existem na resposta. O desfecho passou a carregar `documento_ausente` e a guardar o objeto da
  origem em disco — **o gate não abre enquanto faltar o documento**, porque certidão sem PDF não é
  entrega. 24 testes.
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

## 10/11/2026 — ato real tentado: `403` de reputação, PR segue FECHADA

Com a autorização do Felipe para abrir toda API que passasse no smoke, o `POST` de emissão foi
tentado no CNPJ da casa (63112970000107) a partir do egresso normal da produção (datacenter):

```
status: retry | HTTP 403 | 6,67 s | gasto nosso: R$ 0,0200
"Desculpe, mas seu computador ou rede pode estar enviando consultas automatizadas.
 Para proteger nossos usuários, não podemos processar sua solicitação no momento."
```

🔴 **O `403` veio DEPOIS de comprar o token de reCAPTCHA** — os R$ 0,02 foram gastos e a origem
recusou pela reputação do IP, não pelo score do captcha. Isso fecha a dúvida que o doc de 31/10
deixava aberta: o bloqueio do PR é de **egresso**, e repetir do mesmo IP só queima token. Religar
exige saída residencial (ver `project_egresso_e_proxies`), não nova medição do portal.

O gate `cnd_estadual_direta_pr` continua comentado, e o PR segue como **card sem endpoint** no
catálogo da API.
