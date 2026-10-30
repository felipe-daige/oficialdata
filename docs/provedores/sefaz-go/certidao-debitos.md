---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, sefaz-go, cnd-estadual, caminho-proprio, contrato]
---

# CND estadual de GO — Certidão de Débitos no portal público da SEFAZ-GO

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=GO` sai pela InfoSimples (`sefaz/go/certidao-debitos`, ~R$ 0,24).
O portal de GO é o mais simples do conjunto das 27 UFs: **ASP clássico, sem login, sem captcha**.
Contrato medido em 30/10/2026 **só por `GET` público** — R$ 0, sem POST e sem emissão.

🔴 **Nada aqui homologa emissão.** No portal o POST de confirmação **é** a emissão, e ele não foi
dado. O que está medido é a forma do formulário, o transporte, o envelope de erro e a tela de
confirmação de nome. Desfecho, PDF e tempo seguem por medir ([smokes](smokes.md)).

## Contrato medido (30/10/2026, por GET)

| Passo | Chamada | Observação |
|---|---|---|
| 1. Sessão | `GET https://www.sefaz.go.gov.br/Certidao/Emissao/` | `302` de HTTP para HTTPS. Devolve `ASPSESSIONID*` e os cookies `TS*` do **F5 ASM**. 🔴 Sem esses cookies o host passa a responder "Acesso Negado" |
| 2. Pedido | `POST .../Certidao/Emissao/certidao.asp` (form) | **não emite** — devolve a tela de confirmação do nome |
| 3. Confirmação | mesmo endpoint, + `Certidao.ConfirmaNomeContribuinte=Sim` | **É A EMISSÃO** |
| — | `POST .../Certidao/Validacao/validar.asp` | conferência pública por `Certidao.Numero` (8 dígitos, `dataType="numeric"`) |

### Campos, com a grafia EXATA (o ponto faz parte do nome)

| Campo | Valor | Nota |
|---|---|---|
| `Certidao.Tipo` | `01` | **única** opção do `<select>` ("Dívida Ativa"). Outro valor → `ERRO:7` |
| `Certidao.TipoDocumento` | `1` = CPF · `2` = CNPJ | radio; ausente ou inválido → `ERRO:1` |
| `Certidao.NumeroDocumento` | vazio | oculto; o navegador manda vazio e o JS **não** o preenche |
| `Certidao.NumeroDocumentoCPF` | só dígitos | o campo do tipo não escolhido fica `disabled` na tela, logo **não é enviado** |
| `Certidao.NumeroDocumentoCNPJ` | só dígitos | sem máscara: os validadores `dataType="cpf"/"cnpj"` do zion **não existem** no servidor (404), então o campo é texto cru |
| `Certidao.Espolio` | `S` \| `N` | obrigatório na validação da tela; default `N` |
| `Certidao.ConfirmaNomeContribuinte` | `Sim` \| `Não` | **só no passo 3.** É o botão que emite |

Comentados no HTML, portanto lidos pelo servidor mas **não medidos**: `Certidao.Render`
(`pdf` \| `html` \| `xml`) e `Certidao.ValidarEmissao_Emitir` (`0` emitir \| `1` validar). Podem ser
um caminho de leitura estruturada e um de validação sem emissão — **não usar sem medir**, porque
param ignorado volta a ser emissão.

### Envelope de erro

XML `application/xml`, HTTP `400`:

```xml
<nws><HttpStatusCode>400</HttpStatusCode><Category>Erro</Category><Code>400</Code>
<Description>OCORREU O ERRO:7 EMISSAO SUSPENSA PARA ESTE TIPO</Description><Detail></Detail></nws>
```

| Código | Texto medido | Tratamento |
|---|---|---|
| `1` | `TIPO DE DOCUMENTO INVALIDO! INFORME 1=CPF OU 2=CNPJ` | `fatal` — erro de quem chamou, não da origem |
| `7` | `EMISSAO SUSPENSA PARA ESTE TIPO` | `retry` — a origem não emitiu; **nunca** veredito |
| outros | por medir | `retry`. Afirmar "nada consta" numa tela não reconhecida é o erro do `certidao_tcu` (2026-07-29) |

### Tela de confirmação (passo 2 → 3)

```html
Confirma o Nome do Contribuinte: <strong>RAZÃO SOCIAL DO ALVO </strong>?
<input type="hidden" name="Certidao.Tipo" value="01">
<input type="hidden" name="Certidao.TipoDocumento" value="2">
<input type="hidden" name="Certidao.NumeroDocumentoCNPJ" value="...">
<input type="hidden" name="Certidao.Espolio" value="N">
<input type="submit" name="Certidao.ConfirmaNomeContribuinte" value="Sim">
```

O provider reenvia os ocultos **como a própria tela os devolveu** e acrescenta o `Sim`. A resposta
chega em ISO-8859-1.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | resposta `application/pdf` (ou corpo começando em `%PDF`) | veredito lido do PDF; situação ilegível → `INDETERMINADO`, com o documento anexado |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_go.restrita_regex` sobre o `<Description>` | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito nem veredito negativo** |
| Repetir | qualquer erro não mapeado, ou tela irreconhecível | `retry` (estorna e volta depois) |

O restritivo está em config porque é hipótese datada: errar para esse lado é inofensivo (não acusa
ninguém), errar para o outro acusaria quem não deve.

## Achados que mudam decisão

- 🔴 **O passo 1 não emite — e isso é o que torna GO mensurável de graça.** Toda a forma do contrato
  saiu de `GET`. Quem mexer aqui preserva a separação: passo 1 gratuito, passo 2 ato.
- 🔴 **O portal devolve o NOME do contribuinte para qualquer CPF/CNPJ, sem captcha, sem login e sem
  conferir dígito verificador** — na medição, um documento de dígito inválido ainda trouxe nome de
  contribuinte real. É busca reversa de nome aberta na origem. Consequências nossas: (1) a medição
  parou de usar documento de terceiro no mesmo instante; (2) não usar essa porta como "consulta de
  nome" sem decisão explícita — o produto vendido é certidão; (3) fixture do repositório leva dados
  nossos, nunca o nome que a origem devolveu.
- **O documento é do tipo 01, Dívida Ativa** (IN GSF 405/1999 — Certidão de Débito Inscrito em
  Dívida Ativa; IS GSF 001/1994 veda cobrança de taxa). Conferir o escopo contra o que a revenda
  entrega para GO **antes** de abrir o gate: mesma `cnd_estadual` entregando menos seria perda
  silenciosa para o cliente.
- **A conferência pública existe** (`validar.asp`, número de 8 dígitos) e pode virar releitura
  idempotente de certidão já emitida — o que o RS não tem. Não consumida ainda.

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazGoCertidaoProvider`](../../../app/Services/Consultas/Providers/SefazGoCertidaoProvider.php) (`sefaz_go_certidao`, em `consultas.providers_gratuitos`) |
| Fonte | [`CndEstadualDiretaGoFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaGoFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=GO` + `pronta()` |
| Gate | `cnd_estadual_direta_go` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_go` (URLs, `tipo_certidao`, `restrita_regex`, timeout) |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaGoTest.php` + fixtures em `tests/Fixtures/SefazGo/` (sem rede) |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## Log

- 2026-10-30 — Contrato medido por GET público (R$ 0, sem POST). Achados: são dois passos e o
  primeiro não emite; envelope `<nws>` com códigos 1 e 7; cookies do F5 obrigatórios; o portal
  devolve nome de contribuinte sem DV válido nem captcha; os validadores de CPF/CNPJ do zion não
  existem no servidor. Código escrito com gate FECHADO; nenhuma emissão, preço ou cota alterados.
