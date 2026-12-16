---
status: concluido
atualizado: 2026-12-16
owner: OficialData
tags: [provedor, contrato, sefaz-mt, cnd-estadual, altcha]
---

# SEFAZ-MT — CND estadual pelo servlet público

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Este contrato registra o fluxo histórico homologado no servlet público. O caminho próprio
entrou em produção em 10/11/2026. A recusa HTTP 200 do Sefaz Segura registrada no lote 1535
ocorre antes do formulário. A situação da entrada em 15/12 está no [ledger](smokes.md).

O [atendente Chrome](README.md#atendente-chrome) entra quando
`rpa.sefaz_mt.base_url` está preenchida. O contrato interno é `POST /sefaz-mt/certidao`
e `POST /sefaz-mt/recuperar`, com `documento`, `pedido_id` e `responsavel_id`.
Bloco de recusa ou CAPTCHA ativo encerra a tentativa. O requerimento observado
pode progredir pelo refresh nativo. Na tela de certidão vigente, o link que chama
`clickEmitirNova()` aciona um segundo POST com `origem=62` e o mesmo tipo e documento.
O atendente reserva essa confirmação no pedido e bloqueia um terceiro POST.
O PDF de origem chega por CDP, com SHA-256 e número conferidos novamente no Laravel.
A recuperação lê os arquivos locais do pedido.

As seções abaixo registram o comportamento histórico do cliente HTTP.

🟢 **Homologado em 31/10/2026**: certidão NEGATIVA nº **0065617687** emitida no nosso CNPJ,
solicitação **450212**, em **31,13 s**, a **R$ 0**. Ledger: [smokes](smokes.md).

🔴 **O ato desmentiu três coisas que este doc afirmava**, e todas valem para a próxima UF: o
User-Agent falso era o que barrava o gate; MT é **assíncrono**; e o navegador **não manda** o
`botaoSubmit`. Cada uma está marcada abaixo.

## 🔴 O cliente HTTP se identifica, e isso não é detalhe

Até 31/10/2026 o provider mandava `User-Agent: Mozilla/5.0 … Chrome/131.0.0.0` e **todo** pedido
nosso era recusado pelo F5 — enquanto `curl`, do MESMO contêiner e no mesmo minuto, era atendido.
A diferença não era cadência: era que o `curl` **fala a verdade** (`curl/8`) e nós não. Um ASM
pontua exatamente a incoerência de alegar Chrome sem nenhum outro traço de Chrome.

Trocado para `OficialData/1.0 (+https://oficialdata.com.br)`, o gate abriu na primeira tentativa e
a certidão saiu. É a mesma lição que a CND Federal já cobrou caro (o navegador **honesto**, sem
stealth, é o que passa) e agora valeu num cliente HTTP puro.

⚠️ **Se um dia a origem recusar quem se identifica, isso é a origem dizendo não.** A resposta não é
refinar disfarce — é parar e levar a decisão ao Felipe. Diagnosticar WAF variando cabeçalho é
contorno de verificação de bot, e foi barrado de propósito em 30/10.

Pelo mesmo princípio, o `Accept` de cada chamada diz o que ela realmente aceita: o endpoint do
desafio devolve JSON e recebe `Accept: application/json`, não `text/html`.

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

⚠️ **O endpoint do desafio tem limite de taxa por IP**: sondado umas oito vezes em poucos minutos
em 30/10/2026, passou a responder `429`; recuperou sozinho em ~100 s. Um desafio por ato, nunca em
rajada.

🔴 **Mas `429` e a página de recusa do F5 são coisas DIFERENTES, e confundi-las custou um dia.**
O provider chamava as duas de "excesso de pedidos do nosso IP"; a recusa do ASM que barrava os atos
de 30/10 não tinha `429` nenhum e aconteceu de novo **mais de 24 h depois** da última sondagem — a
causa era o User-Agent falso (seção acima). Hoje cada uma tem mensagem própria, e o teste
`recusa do WAF não é confundida com excesso de pedidos nosso` impede a volta da confusão.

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
| `codgMenu` `nomeMenu` `barraMenu` `codgTemporario` | ocultos **vazios** — vão junto, porque o navegador os manda |
| `cf-turnstile-response` | hidden, vazio — **vestigial**, e o servlet emitiu assim mesmo |
| ~~`botaoSubmit`~~ | 🔴 **NÃO enviar**, ver abaixo |

🔴 **O navegador NÃO manda o `botaoSubmit`.** O `onSubmit` chama `desabilitarBotoes()` antes do
`form.submit()`, e controle desabilitado não entra no envio — o servlet nunca vê o botão. Mandar o
botão **e** omitir os ocultos vazios (o inverso exato do navegador) é o que fez o ato das 00:08 de
31/10 não render documento legível. O envio hoje é **fiel ao formulário**: todo oculto da página,
inclusive os vazios, na ordem do DOM, e nenhum botão.

✅ **O `cf-turnstile-response` vai vazio, e está certo.** A página carrega
`challenges.cloudflare.com/turnstile/v0/api.js`, mas não há sitekey, nem elemento `cf-turnstile`,
nem chamada a `turnstile.render` — só um `resetTurnstile()`. O ato de 31/10 emitiu com o campo
vazio: é vestigial de ponta a ponta.

🟢 **MT aceita CNPJ alfanumérico**: o `validaForm()` testa `/^[0-9A-Z]+$/` com 14 caracteres. O
provider manda o documento como `Documento::normalizar` devolveu, sem arrancar letras.

🔴 **O gate engole o body do POST.** O próprio `captcha.js` documenta: quando o intercept pega um
POST, o WAF marca `sfz_captcha_post_origin=1` e redireciona como **GET, perdendo o body** — ou seja,
o servlet nunca viu o pedido e **nada foi emitido**. Por isso o provider reconhece o interstitial na
resposta do POST, libera e **reenvia uma vez**. Reconhecer o gate é o que separa "não emitiu" de
"emitiu e eu não li"; sem isso, a alternativa seria desistir com a certidão possivelmente emitida.

## 🔴 `origem` é o despachante de etapa, e MT é ASSÍNCRONO

Medido no primeiro ato. O servlet é um só; o que muda a etapa é o campo `origem`:

| `origem` | Etapa | Como |
|---|---|---|
| `60` | entrada | `GET` da URL de entrada |
| `76` | enviar o documento | `POST` do formulário |
| `62` | **emitir nova** certidão | re-`POST` do form da tela de dedup, com `origem` trocado |
| `57` | reimprimir a vigente | `GET` — ⚠️ **não devolve PDF**, ver abaixo |

O `POST` com `origem=76` **não devolve a certidão**. Devolve a tela `REQUERIMENTO`, sem corpo
visível, que carrega tudo no próprio cabeçalho:

```html
<meta http-equiv="refresh" content="15;url=…/ServletRotdAberto?origem=62&numeroSolicitacaoCnd=450209:<hash>">
```

Ou seja: a origem **enfileira** o ato, dá um número de solicitação e manda voltar em 15 s. O
provider segue essa espera por `GET` (nunca repetindo o `POST`, que emitiria certidão duplicada),
com **teto nosso** de voltas e de segundos — o `content` vem de fora e prenderia um worker.
Estourar o teto é `retry` citando a solicitação, nunca veredito: a certidão pode estar pronta
depois.

🔴 **Classificar essa tela como "formato não reconhecido" é o erro caro de MT**: abandona uma
certidão que a origem JÁ está emitindo. Foi o que aconteceu às 00:08 de 31/10.

### Dedup da origem: certidão vigente

Com certidão no prazo, o `POST` devolve "Caro Contribuinte… Você possui uma Certidão Negativa de
Débitos (CND) e/ou uma Certidão Positiva com Efeitos de Negativa (CPEND)… no prazo de validade",
com duas opções — reconhecidas pelas funções `clickReimprimir()`/`clickEmitirNova()`, nunca pelo
texto, que muda de redação sem avisar.

🔴 **O padrão de MT é EMITIR NOVA (`origem=62`), ao contrário do MS — e por medição.** O
`origem=57` não reimprime nada: abre um SEGUNDO formulário ("Reimpressão de CND e CPEND · Selecione
o tipo de documento") que recomeça o fluxo, enquanto emitir nova é um re-`POST` só. Some-se que a
reimpressão traria a data de expedição **original** (o MS devolveu documento de 23 dias antes) e que
o ato em MT custa **R$ 0**. Ligar `reemitir_vigente` exige implementar esse segundo formulário.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | PDF na resposta do POST | veredito lido do PDF; ilegível → `INDETERMINADO`, documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_mt.restrita_regex` sobre o texto da página | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito** |
| Repetir | gate que não libera, prova sem resposta, **espera que estourou o teto**, tela não reconhecida | `retry` |

Tela não reconhecida é guardada em `storage/app/cnd-estadual-desconhecida/`, e o caminho vai na
mensagem — foi o que permitiu mapear a assincronia sem gastar atos adivinhando.

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazMtCndProvider`](../../../app/Services/Consultas/Providers/SefazMtCndProvider.php) (`sefaz_mt_cnd`) |
| Fonte | [`CndEstadualDiretaMtFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMtFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=MT` + `pronta()` |
| Gate | `cnd_estadual_direta_mt` — configurado no Laravel em 15/12/2026 |
| Config | `rpa.sefaz_mt.base_url` para o Chrome. `consultas.providers.sefaz_mt` para o executor HTTP. |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaMtTest.php` (27 casos, sem rede) |
| Tempo | `consultas.tempos_fontes.cnd_estadual.sefaz_mt_cnd` — 31,1 s, 1 amostra |
| Smoke | `php artisan cnd-estadual:smoke-direta MT --cnpj=… --confirmo` |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## O documento, conferido no original

Certidão **conjunta** SEFAZ + Procuradoria-Geral do Estado, "Fornecimento gratuito", PDF **com
texto** (nenhum OCR, nenhum custo). Rótulos medidos em 31/10/2026, não supostos:

| Campo | Rótulo no PDF |
|---|---|
| Situação | `CERTIDÃO NEGATIVA DE DÉBITOS RELATIVOS A CRÉDITOS…` |
| Número | 🔴 `CND Nº 0065617687` — **sem a palavra "certidão" perto**; nenhum padrão genérico pegava, e o ato voltou sem número até isto ser corrigido. **Quarta UF seguida** em que ler "de cabeça" errou |
| Emissão | `Data da emissão: 31/10/2026 Hora da emissão: 00:17:11` |
| Validade | `Certidao válida até: 29/12/2026.` (60 dias, art. 1.050 do RICMS-MT) |
| Autenticação | `Número de Autenticação: 2LUTKLT2M2TLT2MM` — código **separado** do número da CND, e é ele que o site pede na conferência |

🟢 **MT certifica negativa para quem não é contribuinte dele**: o documento diz "Contribuinte não
consta no Cadastro de Contribuinte da SEFAZ e PGE do Estado de Mato Grosso" e certifica assim mesmo.
Não é recusa — é o caso normal de alvo de fora do estado.

Campo que não casar fica vazio: a fonte devolve `INDETERMINADO` com o documento anexado, em vez de
chutar veredito. O fixture do texto real é `tests/Fixtures/SefazMt/negativa-real.txt`.

## Log

- 2026-10-31 — ✅ **Homologado: certidão 0065617687 emitida no nosso CNPJ, 31,13 s, R$ 0.** A causa
  das falhas de 30/10 era o **User-Agent falso**, não limite de taxa: identificado honestamente, o
  gate abriu de primeira. O ato revelou o que o GET não mostrava — MT é **assíncrono** (requerimento
  + `meta refresh` de 15 s), o navegador **não manda** `botaoSubmit` e manda os ocultos vazios,
  existe **dedup** de certidão vigente, `origem` é despachante de etapa (60/76/62/57) e `origem=57`
  abre um segundo formulário em vez de reimprimir. O número da CND (`CND Nº`) não casava com padrão
  nenhum — quarta UF seguida. 27 testes, gate ainda FECHADO.
- 2026-10-30 — Contrato mapeado por GET público e **um** POST autorizado, só no gate. Achados: o
  Altcha está no servidor mas não na lista que o navegador executa (endpoint de capacidade não é
  configuração); o gate abre com prova de trabalho nossa, R$ 0; o gate perde o body do POST do
  formulário; o `cf-turnstile-response` do formulário é vestigial; MT já aceita CNPJ alfanumérico.
  Código escrito com gate FECHADO, 20 testes offline, nenhuma emissão — e as duas tentativas de ato
  pararam no gate, com o ASM recusando o desafio para o cliente da aplicação (ver [ledger](smokes.md)).
