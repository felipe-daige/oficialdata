---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, contrato, sefaz-ma, cnd-estadual, jsf, captcha]
---

# SEFAZ-MA — CND estadual pelo portal JSF

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=MA` sai pela InfoSimples (~R$ 0,24). O portal do MA é **público,
sem login**, e o que o separava de nós era cadeia TLS — não captcha nem bloqueio.

🔴 **Nada aqui homologa emissão.** Nenhum POST foi dado. Desfecho, PDF, tempo e taxa de acerto do
OCR seguem por medir, e as duas HIPÓTESES marcadas abaixo só o primeiro ato resolve.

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

⚠️ **HIPÓTESE 1, a confirmar no 1º ato:** trocar o rádio para CPF/CNPJ dispara um
`A4J.AJAX.Submit` que **re-renderiza o campo** (a máscara, e talvez o `maxlength=9`). Só existe
**um** campo de documento no DOM, então mandamos `tipoEmissao=2` com o documento em
`form1:inscricaoEstadual`, sem o passo de AJAX. Se o servlet validar o tamanho de IE, o ato dirá —
e o desfecho será `retry`, nunca veredito.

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
| Testes | `tests/Feature/Consultas/CndEstadualDiretaMaTest.php` (18 casos, sem rede) |
| Smoke | `php artisan cnd-estadual:smoke-direta MA --cnpj=… --confirmo` |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

⚠️ **As expressões de leitura do PDF são HIPÓTESE.** Nenhuma certidão do MA foi lida, e em GO, BA,
MS e MT as primeiras tentativas de ler o documento "de cabeça" estavam **todas** erradas — em MT o
número da CND só apareceu depois do ato. Campo que não casar fica vazio.

## Log

- 2026-10-31 — Contrato mapeado por GET público, R$ 0, nenhum POST. A cadeia TLS foi o destrave, e a
  culpa não era do nosso bundle: a origem não serve o emissor da própria folha. Formulário JSF com
  `jsessionid` obrigatório na action, `ViewState` intacto, e captcha de imagem de 4 caracteres por
  OCR comprado. Código escrito com gate FECHADO e 18 testes offline; o campo do captcha é achado
  pela estrutura porque o `j_id` do JSF muda no deploy da origem.
