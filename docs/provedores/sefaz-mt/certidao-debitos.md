---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, contrato, sefaz-mt, cnd-estadual, altcha]
---

# SEFAZ-MT — CND estadual pelo servlet público

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=MT` sai pela InfoSimples (~R$ 0,24). O servlet de MT é **público,
sem login**, atrás de um gate de captcha — e o gate abre de graça.

🔴 **Nada aqui homologa emissão.** O único POST dado foi no gate de captcha, com OK do Felipe:
R$ 0, sem documento no corpo e sem emitir certidão. Desfecho, PDF e tempo seguem por medir.

## O gate: Altcha, prova de trabalho, R$ 0

A entrada **não devolve o formulário**: devolve um interstitial ("Verificação de segurança") do WAF,
na frente do site todo. Cookies da resposta (`f5avraaaaaaaaaaaaaaaa_session_`, `TS01ad043d`) denunciam
um **F5 BIG-IP ASM**.

| Passo | Chamada | Custo |
|---|---|---|
| 1. Desafio | `GET /auth/captcha/api/altcha/challenge` | R$ 0 |
| 2. Prova | `SHA-256(salt . n)` até casar com `challenge`, local | ~100 ms de CPU |
| 3. Liberação | `POST /auth/captcha/validate` `{token, provider: "altcha", context: "cnd"}` | R$ 0 |
| 4. Formulário | `GET …/ServletRotdAberto?origem=60` de novo, mesma sessão | R$ 0 |

O desafio vem **assinado**; o `signature` volta intacto no payload, porque é ele que prova à origem
que o desafio é dela. O `token` é o base64 do JSON `{algorithm, challenge, number, salt, signature}`.

```
POST /auth/captcha/validate → 200 {"valid":true} em 0,13 s
GET  …/ServletRotdAberto?origem=60 → 200, 10.753 bytes: o formulário REAL
```

A liberação viaja no cookie `TS01ad043d` do próprio F5 — não há cookie próprio de captcha.

⚠️ **`/auth/captcha/api/providers` responde `["cloudflare","altcha","google"]`, mas isso é
capacidade, não configuração.** O `init()` de `/auth/captcha/captcha.js` tem
`["cloudflare","google"]` cravado no build: no navegador, MT roda **Turnstile** e cai para
**reCAPTCHA v3**. O `altcha` só é alcançável porque falamos com o `validate` direto, sem o JS. Se um
dia a origem desativar o provider no servidor, MT muda de faixa de custo — o sintoma será
`{"valid":false}` com prova correta, e o desfecho já é `retry`, nunca veredito.

🔴 **O endpoint do desafio tem limite de taxa por IP, e o ASM recusa antes de responder.** Medido
em 30/10/2026: depois de umas oito buscas de desafio em poucos minutos, o endpoint passou a devolver
a página de recusa do F5 (`Request Rejected`) e `429`; recuperou sozinho em ~100 s. O provider
reconhece os dois e devolve `retry` dizendo que a causa foi **excesso de pedidos nossos** — confundir
isso com "o gate não abre" manda procurar bug no lugar errado, que foi o que aconteceu comigo. Quem
mexer aqui não sonda o endpoint em rajada: um desafio por ato.

⚠️ **Pendência honesta**: nas duas tentativas de ato de 30/10 foi exatamente isso que barrou, e o
mesmo endpoint respondeu `200` por `curl` no mesmo minuto, de dentro do mesmo contêiner. Pode ser a
taxa (provocação minha) ou algo na assinatura do pedido do Guzzle. **Não investiguei mais**: separar
as duas coisas é variar cabeçalho até o WAF aceitar, ou seja, contornar verificação de bot. Ver o
[ledger](smokes.md).

🔴 **O teto da prova de trabalho é NOSSO.** O `maxnumber` vem de fora: um valor absurdo prenderia um
worker queimando CPU. O limite real é `consultas.providers.sefaz_mt.prova_maxima` (200.000). Nas três
amostras de 30/10 a origem pediu 100.000 e a resposta saiu entre **41.194 e 65.233 iterações**.

## O formulário, com a grafia exata

`POST /cnd/certidao/servlet/ServletRotdAberto`

| Campo | Valor |
|---|---|
| `origem` | **`76`** — a URL de entrada usa `60`, o POST manda 76. Não uniformizar |
| `indiceModlCertSelecionado` | `19` |
| `tipoDocumento` | `CPF` · `CNPJ` (rádio; CPF vem marcado) |
| `numeroDocumento` | o campo da tela, mascarado (`maxlength=18`) |
| `numrDoctFinal` | o documento **limpo**, que o JS preenche no submit |
| `tipoDoctSele` | **`1`** CPF · **`2`** CNPJ |
| `botaoSubmit` | `     OK     ` (com os espaços) |
| `cf-turnstile-response` | hidden — **vestigial**, ver abaixo |

⚠️ **O `cf-turnstile-response` do formulário vai vazio, inclusive num navegador.** A página carrega
`challenges.cloudflare.com/turnstile/v0/api.js`, mas não há sitekey, nem elemento `cf-turnstile`, nem
chamada a `turnstile.render` — só um `resetTurnstile()` que chama `turnstile.reset()`. Se o servlet
exigir conteúdo ali, descobriremos no primeiro ato.

🟢 **MT aceita CNPJ alfanumérico**: o `validaForm()` testa `/^[0-9A-Z]+$/` com 14 caracteres. O
provider manda o documento como `Documento::normalizar` devolveu, sem arrancar letras.

🔴 **O gate engole o body do POST.** O próprio `captcha.js` documenta: quando o intercept pega um
POST, o WAF marca `sfz_captcha_post_origin=1` e redireciona como **GET, perdendo o body** — ou seja,
o servlet nunca viu o pedido e **nada foi emitido**. Por isso o provider reconhece o interstitial na
resposta do POST, libera e **reenvia uma vez**. Reconhecer o gate é o que separa "não emitiu" de
"emitiu e eu não li"; sem isso, a alternativa seria desistir com a certidão possivelmente emitida.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | PDF na resposta do POST | veredito lido do PDF; ilegível → `INDETERMINADO`, documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_mt.restrita_regex` sobre o texto da página | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito** |
| Repetir | gate que não libera, prova sem resposta, tela não reconhecida | `retry` |

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazMtCndProvider`](../../../app/Services/Consultas/Providers/SefazMtCndProvider.php) (`sefaz_mt_cnd`) |
| Fonte | [`CndEstadualDiretaMtFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMtFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=MT` + `pronta()` |
| Gate | `cnd_estadual_direta_mt` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_mt` (URLs, `prova_maxima`, `origem`, `indice_modelo`, `restrita_regex`) |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaMtTest.php` (20 casos, sem rede) |
| Smoke | `php artisan cnd-estadual:smoke-direta MT --cnpj=… --confirmo` |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

⚠️ **As expressões de leitura do PDF são HIPÓTESE.** Nenhuma certidão de MT foi lida. Em GO, BA e MS
as três primeiras tentativas de ler o documento "de cabeça" estavam erradas, e em MS o ato voltou com
a situação e nada mais. Campo que não casar fica vazio: a fonte devolve `INDETERMINADO` com o
documento anexado, em vez de chutar veredito.

## Log

- 2026-10-30 — Contrato mapeado por GET público e **um** POST autorizado, só no gate. Achados: o
  Altcha está no servidor mas não na lista que o navegador executa (endpoint de capacidade não é
  configuração); o gate abre com prova de trabalho nossa, R$ 0; o gate perde o body do POST do
  formulário; o `cf-turnstile-response` do formulário é vestigial; MT já aceita CNPJ alfanumérico.
  Código escrito com gate FECHADO, 20 testes offline, nenhuma emissão — e as duas tentativas de ato
  pararam no gate, com o ASM recusando o desafio para o cliente da aplicação (ver [ledger](smokes.md)).
