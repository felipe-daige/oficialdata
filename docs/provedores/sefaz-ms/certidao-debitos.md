---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, sefaz-ms, cnd-estadual, caminho-proprio, contrato]
---

# CND estadual de MS — Certidão Tributária no PNDFIS público

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=MS` sai pela InfoSimples (`sefaz/ms/certidao-debitos`, ~R$ 0,24).
O PNDFIS é **público, sem login, com captcha de IMAGEM próprio** — nada de reCAPTCHA de terceiro.
Contrato medido em 30/10/2026 por `GET` público e leitura do JavaScript da página: R$ 0, sem emissão.

🔴 **Nada aqui homologa emissão.** O ato foi autorizado e **bloqueado pelo classificador do agente**
por envolver gasto (o OCR). Desfecho, PDF, taxa de acerto do captcha e tempo seguem por medir.

## Contrato medido (30/10/2026)

São **quatro passos**, e o terceiro é o que emite:

| Passo | Chamada | Custo | Observação |
|---|---|---|---|
| 1. Sessão | `GET /pndfis/Home/Emissao` | R$ 0 | cookie de sessão; a imagem do captcha é servida em `/pndfis/Captcha/Show` (PNG 140×40; `?t=<ms>` troca o desafio) |
| 2. Validação | `POST /pndfis/Home/Validar` | OCR | **não emite**: confere o captcha e responde se já existe certidão válida |
| 3. Emissão | `POST /pndfis/Home/Emissao` com `chave` | R$ 0 | **É A EMISSÃO** (ou a reemissão da vigente) |
| 4. Download | `GET /pndfis/Home/Imprimir?chave=…&solicitacao=…` | R$ 0 | o PDF |

### Passo 2 — `Validar`

Campos (grafia exata): `tipoIdentificacao` (`IE` \| `CPF` \| `CNPJ`), `numeroIdentificacao`
**mascarado** (`99.999.999-9`, `999.999.999-99`, `99.999.999/9999-99`) e `CaptchaNumero` — que,
apesar do nome, leva o **TEXTO** lido da imagem, em minúsculas.

Resposta JSON: `{status, possuiCertidao, chave, chavep, mensagem}`.

🔴 **`possuiCertidao` é dedup DA ORIGEM, e nós obedecemos.** Quando o contribuinte já tem certidão
dentro da validade, o portal oferece duas saídas — `chavep` reemite **a que existe**, `chave` gera
**uma nova**. O padrão aqui é `chavep`: gerar documento novo havendo um válido é ato à toa, e
contraria a invariante de que dedup decide ANTES de repetir. Reversível por
`consultas.providers.sefaz_ms.reemitir_vigente` para quem precisar de documento novo de propósito.

### Passo 3 e 4

`POST /pndfis/Home/Emissao` com `{chave}` → `{status, solicitacao}`; depois
`GET /pndfis/Home/Imprimir?chave=…&solicitacao=…`, que no navegador abre numa janela popup.

## O captcha

Imagem própria, PNG 140×40, texto em minúsculas, sem terceiro no meio. Resolvido por **OCR
comprado** (`TwoCaptcha::resolverImagem`, `case: false`), ~R$ 0,01–0,02 por tentativa, com até
`consultas.providers.sefaz_ms.tentativas_captcha` tentativas. O `price` da resposta leva o que FOI
gasto — nunca o preço de venda —, e captcha não resolvido é falha NOSSA: `retry`, sem veredito e sem
cobrar o cliente.

🔴 **Correção da spec:** [`caminho-proprio.md`](../sefaz-estaduais/caminho-proprio.md) dizia que o
captcha de MS "resolve com OCR local, sem terceiro". **Não resolve**: não há `tesseract` na imagem
do app (conferido em 30/10/2026), e pôr um binário novo lá é rebuild de imagem — o que o CLAUDE.md
trata como risco de derrubar produção. O caminho real é o OCR comprado, que já existe e já é usado
pelo CADIN-SP. Se algum dia o OCR local entrar, a troca é de uma linha no provider.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | PDF no passo 4 | veredito lido do PDF; ilegível → `INDETERMINADO`, documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_ms.restrita_regex` sobre a `mensagem` do JSON | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito** |
| Repetir | captcha recusado (tenta de novo), mensagem não reconhecida, janela sem arquivo | `retry` |

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazMsPndfisProvider`](../../../app/Services/Consultas/Providers/SefazMsPndfisProvider.php) (`sefaz_ms_pndfis`) |
| Fonte | [`CndEstadualDiretaMsFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMsFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=MS` + `pronta()` |
| Gate | `cnd_estadual_direta_ms` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_ms` (base, tentativas, custo do captcha, `reemitir_vigente`, `restrita_regex`) |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaMsTest.php` (13 casos, sem rede e sem OCR real) |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

⚠️ **Rótulos do PDF são hipótese.** `numeroDaCertidao()` exige rótulo explícito com separador: uma
versão frouxa chegou a ler `EGATIVA` do título "CERTIDÃO NEGATIVA" e servir isso como número do
documento. Em campo não medido, não achar é melhor que achar errado — conferir contra a certidão
real no primeiro ato.

## Log

- 2026-10-30 — Contrato dos 4 passos medido por GET público e leitura do JS (R$ 0, sem emissão).
  Achados: o `Validar` é gratuito e separa captcha de emissão; `possuiCertidao` + `chavep` permitem
  REEMITIR a certidão vigente em vez de gerar outra; o captcha é PNG 140×40 próprio e exige OCR
  comprado (a spec dizia OCR local — não há tesseract na imagem). Código escrito com gate FECHADO;
  ato autorizado pelo dono e bloqueado pelo classificador do agente por envolver gasto.
