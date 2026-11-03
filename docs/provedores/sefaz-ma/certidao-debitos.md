---
status: concluido
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, contrato, sefaz-ma, cnd-estadual, jsf, captcha]
---

# SEFAZ-MA — CND estadual pelo portal JSF

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=MA` sai pela InfoSimples (~R$ 0,24). O portal do MA é **público,
sem login**, e o que o separava de nós era cadeia TLS — não captcha nem bloqueio.

🟢 **Homologado em 31/10/2026**: certidão NEGATIVA nº **269601/26** emitida no nosso CNPJ em
**9,25 s**, por **R$ 0,0150** de OCR. Ledger: [smokes](smokes.md).

🔴 **O ato derrubou as duas hipóteses deste doc, e custou QUATRO tentativas.** O fluxo não tem dois
passos: tem **três**, e o campo do documento **troca de nome** no meio. Detalhe abaixo.

## 🔴 A origem não serve o emissor do próprio certificado

Até 31/10/2026 o MA constava como "não medido — cadeia TLS incompleta", e a nossa tabela dizia
**"falta o intermediário no nosso bundle"**. Está errado: falta na **resposta da origem**.

```
0 s:CN=*.sefaz.ma.gov.br
  i:C=BE, O=GlobalSign nv-sa, CN=GlobalSign GCC R3 DV TLS CA 2020
verify error:num=20:unable to get local issuer certificate
```

O servidor manda **só a folha**. Nenhum bundle de cliente resolve isso por si — é preciso ter o elo
em mão, e o próprio certificado diz onde buscá-lo, no campo AIA:

```
http://secure.globalsign.com/cacert/gsgccr3dvtlsca2020.crt
→ 200, ssl_verify_result=0, 0,17 s
```

🟢 **A verificação segue ESTRITA.** O intermediário é emitido por `GlobalSign Root CA - R3`, que já
está no bundle do sistema: é **completar a cadeia**, não abrir exceção de confiança. Mora em
[`Support\Egresso\CadeiaIncompleta`](../../../app/Support/Egresso/CadeiaIncompleta.php), junto do
elo que falta no AP.

🔴 **Nunca trocar isto por `verify => false`.** Ali o ganho de uma UF viraria um canal sem
autenticação de servidor, e a origem com quem pensamos falar não é necessariamente a que responde.

## O formulário, com a grafia exata

`POST` na **mesma URL**, na action que a página devolve.

| Campo | Valor |
|---|---|
| `form1` | `form1` — o JSF exige o nome do form como campo, senão descarta o pedido sem dizer por quê |
| `form1:tipoEmissao` | rádio — **`1`** Inscrição Estadual (vem marcado) · **`2`** CPF/CNPJ |
| `form1:inscricaoEstadual` | o documento. ⚠️ `maxlength=9` na tela, ver hipótese abaixo |
| `form1:j_id20` | **a resposta do captcha**, 4 caracteres — ⚠️ nome gerado, ver abaixo |
| `javax.faces.ViewState` | `j_id1` — volta intacto |
| `form1:btn` | `Emitir Certidão` |

🔴 **O `jsessionid` da action NÃO é opcional.** A action vem
`…/emissaoCertidaoNegativa.jsf;jsessionid=<id>`, e postar na URL limpa faz o JSF tratar o pedido
como sessão nova e perder o `ViewState`. O provider posta na action como a página a entregou.

🔴 **Os `id` do JSF são gerados e mudam no deploy da origem.** Hoje a resposta do captcha é
`form1:j_id20`; amanhã pode ser outro. Por isso o provider acha esse campo pela **estrutura** — o
`input` de texto com `maxlength=4` que não é o do documento — e não pelo nome. Casar pelo `j_id`
quebraria calado no dia do deploy deles, e o sintoma seria "a origem recusa o captcha", que manda
procurar bug no lugar errado. Há teste para isso, com os `j_id` renumerados.

## 🔴 São TRÊS passos, e o campo do documento troca de nome

Medido no ato de 31/10/2026, depois de três tentativas que a origem respondeu com
`java.lang.NullPointerException` e **HTTP 200**.

| Passo | O que é | Chamada |
|---|---|---|
| 1 | abrir o formulário | `GET` — campo do documento é `form1:inscricaoEstadual`, `maxlength=9` (IE) |
| 2 | **selecionar CPF/CNPJ** | `POST` A4J: `AJAXREQUEST=<containerId>` + `form1:j_id15=form1:j_id15` |
| 3 | **pedir a certidão** | `POST` A4J: `AJAXREQUEST=<containerId>` + `form1:j_id28=form1:j_id28`, com o captcha |
| 4 | buscar o documento | `POST` com o submit escondido (`form1:btn`) — só se o passo 3 liberar |

🔴 **O campo do documento MUDA DE NOME no passo 2:** `form1:inscricaoEstadual` (9) vira
**`form1:cpfCnpj`** (14). Era disto que vinha o `NullPointerException` — a origem procurava
`cpfCnpj` e achava nulo. Por isso o provider acha os campos por **tamanho**, nunca por nome.

🔴 **A resposta do passo 2 é PARCIAL**: não tem `<form>`, nem `action`, nem a imagem do captcha —
só o pedaço re-renderizado, mais um `<span id="ajax-view-state">` com o `ViewState` da vez.
Reparsear como página inteira devolve `null`, e foi o que fez o segundo ato repetir o erro do
primeiro **com o mesmo hash de tela**.

🔴 **"Emitir Certidão" NÃO é o submit.** O botão visível é `type=button` e dispara outro A4J; o
submit de verdade (`form1:btn`) tem `visibility: hidden` e `onclick="this.form.target='_blank'"`.
Quem decide é o servidor, no `oncomplete` que ele renderiza:

```js
oncomplete: function(request,event,data){ if(false){ document.getElementById('form1:btn').click() } }
```

**`if(false)` quer dizer "não há documento para buscar"** — e a condição vem verdadeira quando há.
É o contrato do desfecho inteiro, e o provider o lê daí: sem liberação, nada é submetido e o motivo
sai do texto da página; com liberação, o `POST` do submit entrega o PDF.

⚠️ O gatilho de emissão também é achado pela estrutura — o `type=button` cujo `onclick` manda
clicar no `id` do `type=submit` da tela. Procurar "o botão de emitir" pelo rótulo acha o errado,
porque os dois têm o MESMO rótulo.

## O captcha: imagem de 4 caracteres, OCR comprado

| Item | Valor |
|---|---|
| Controle | RichFaces `Paint2DResource` (`class="rich-paint2D"`, `id="form1:captcha"`) |
| Tamanho | **100×25**, resposta de **4 caracteres** |
| URL | caminho de recurso embutido na página (`/certidoes/a4j/s/…`), extraído do `<img src>` |
| Custo | OCR comprado, ~**R$ 0,015** por tentativa (`TwoCaptcha::resolverImagem`) |
| Tentativas | 3 (`consultas.providers.sefaz_ma.tentativas_captcha`) |

🔴 **Tamanho fixo vai DECLARADO ao operador** (`min`/`max` = 4): sem isso ele devolve 3 caracteres
para desafio de 4 — a lição dos Bombeiros SP de 2026-10-01, onde 2 de 4 erros eram de tamanho.

🔴 **Cada tentativa abre sessão NOVA.** O JSF amarra `ViewState` e captcha à sessão; reaproveitar a
anterior depois de um captcha recusado devolve o mesmo erro para sempre.

✅ **Captcha não lido é falha NOSSA**: `retry` com o gasto declarado em `price`, sem veredito e sem
cobrar o cliente. `price` leva o que FOI gasto, nunca o preço de venda.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | PDF na resposta do POST | veredito lido do PDF; ilegível → `INDETERMINADO`, documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_ma.restrita_regex` sobre o texto da página | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito** |
| Repetir | captcha recusado, formulário não reconhecido, tela não reconhecida | `retry` |

🔴 **O texto do desfecho restritivo é lido só do conteúdo VISÍVEL**: `script` e `style` saem antes
do `strip_tags`, senão uma frase dentro do JS da página viraria veredito tirado de código. Há teste.

Tela não reconhecida é guardada em `storage/app/cnd-estadual-desconhecida/`, com o caminho na
mensagem — foi o que permitiu mapear MT sem gastar atos adivinhando.

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazMaCndProvider`](../../../app/Services/Consultas/Providers/SefazMaCndProvider.php) (`sefaz_ma_cnd`) |
| Fonte | [`CndEstadualDiretaMaFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMaFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Cadeia TLS | [`CadeiaIncompleta`](../../../app/Support/Egresso/CadeiaIncompleta.php) + `app/Support/Egresso/cadeias/*.pem` |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=MA` + `pronta()` |
| Gate | `cnd_estadual_direta_ma` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_ma` |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaMaTest.php` (26 casos, sem rede) |
| Tempo | `consultas.tempos_fontes.cnd_estadual.sefaz_ma_cnd` — 9,3 s, 1 amostra |
| Smoke | `php artisan cnd-estadual:smoke-direta MA --cnpj=… --confirmo` |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## O documento, conferido no original

Certidão **gratuita** ("CERTIDÃO EMITIDA GRATUITAMENTE"), PDF **com texto** — nenhum OCR de leitura.
Rótulos medidos em 31/10/2026, não supostos:

| Campo | Rótulo no PDF |
|---|---|
| Situação | `CERTIDÃO NEGATIVA DE DÉBITO` |
| Número | 🔴 `Nº 269601/26` — o número vem **sozinho** depois do `Nº` |
| Emissão | `Data da 31/10/2026 03:22:08` (o rótulo quebra no layout) |
| Validade | `Validade da Certidão: 90 (noventa) dias: 29/01/2027.` — **90 dias**, o prazo mais longo das seis UFs |

🔴 **A primeira versão destas expressões não só errou: ela INVENTOU.** O padrão genérico
`(?:NÚMERO|CERTIDÃO|CND)\s*N?…` casou com "CERTIDÃO" + "N" e devolveu
`certidao_codigo = "EGATIVA"`, recortado de "NEGATIVA" — **número falso no bloco do cliente**, pior
que campo vazio. Quinta UF seguida em que ler o documento de cabeça deu errado, e a primeira em que
o erro foi positivo em vez de nulo. Há teste contra o texto real
(`tests/Fixtures/SefazMa/negativa-real.txt`).

🟢 **MA certifica negativa para quem não é contribuinte dele** ("NÃO INSCRITO NO CADASTRO DE
CONTRIBUINTES"), como MT.

## Log

- 2026-10-31 — ✅ **Homologado: certidão 269601/26 emitida no nosso CNPJ, 9,25 s, R$ 0,0150.**
  Quatro tentativas: as três primeiras bateram em `java.lang.NullPointerException` com HTTP 200 e a
  **mesma tela byte a byte**, que foi o sinal de que eu consertava a coisa errada. O fluxo tem
  **três passos A4J**, não um submit; o campo do documento **troca de nome** (`inscricaoEstadual` 9
  → `cpfCnpj` 14); a resposta do A4J é **parcial**, sem `<form>`; e quem decide se há documento é o
  `oncomplete` que o servidor renderiza (`if(false)` = não há). O quarto ato passou mas voltou com
  número **falso** (`EGATIVA`, recortado de "NEGATIVA") — corrigido contra o documento real, com
  teste. 26 testes, gate ainda FECHADO.
- 2026-10-31 — Contrato mapeado por GET público, R$ 0, nenhum POST. A cadeia TLS foi o destrave, e a
  culpa não era do nosso bundle: a origem não serve o emissor da própria folha. Formulário JSF com
  `jsessionid` obrigatório na action, `ViewState` intacto, e captcha de imagem de 4 caracteres por
  OCR comprado. Código escrito com gate FECHADO e 18 testes offline; o campo do captcha é achado
  pela estrutura porque o `j_id` do JSF muda no deploy da origem.


## Seleção OCR API —03/11/2026

`consultas.providers.sefaz_ma.ocr_api`/`SEFAZ_MA_OCR_API`: `2captcha` por padrão ou
`capsolver` explícito, sem fallback/cascata. Opção inválida ou chave ausente fecha antes
mesmo de consultar a origem. Web mantém seu leitor anterior. Não habilita gate nem autoriza
novas tarefas pagas. `ImageToTextTask` recebe imagem/case, não dados do alvo ou credenciais
da SEFAZ. Como min/max não fazem parte do payload desse cliente, o provider confere quatro
caracteres alfanuméricos antes de iniciar o passo emissor. API limita uma tarefa por intenção.

Testes locais usaram o PDF original da amostra autorizada02/11, preservando controle/data
originais; verificação local não é novo ato real. Nenhuma tarefa/ato MA em03/11 nesta rodada.
Antes de outra prova real, registrar custo observado e não supor que o custo legado fixo
TwoCaptcha mede o gasto CapSolver. Padrão de produção não foi trocado.


## Prova real do cliente nativo na API —03/11,03h

Protocolo privado9600000000001 concluiu conta comum → fila/worker → CapSolver nativo →
rádioA4J → açãoEmissãoA4J → downloadPOST → original arquivado/HTTP200 no canalAPI.
Uma tarefa OCR, uma ação emissora, sem repetição/cascata. Datas, identidade e escopo foram
conferidos no original; controle/emissão da vigente preservados, rodapé atualizado.
Outro dono404/replay202/conflicto422 não iniciaram novo ato. Não é carga real ou prova
para terceiros, CPF/IE/positiva/restrição. Padrão produção/web e gate não foram alterados.


## Saúde operacional sem ato emissor —03/11

Monitor passivo5min mede GETpúblico sem sessão; DF também consulta estado técnico3020.
Último PDF privado é referência histórica com hash/data/idade, sem afirmar emissão atual.
MA continua tributosSEFAZ; DF continua finalidade21/JuntoaoGDF e alvo próprio não cadastrado.
Outros desfechos, equivalência integral, volume e disponibilidade não foram ampliados pelo
monitor. Procedimento, limites e amostras no [ledger](smokes.md).
