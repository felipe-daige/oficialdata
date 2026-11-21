---
status: concluido
atualizado: 2026-11-10
owner: OficialData
tags: [provedor, sefaz-go, cnd-estadual, caminho-proprio, contrato]
---

# CND estadual de GO — Certidão de Débitos no portal público da SEFAZ-GO

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=GO` sai pela InfoSimples (`sefaz/go/certidao-debitos`, ~R$ 0,24).
O portal de GO é o mais simples do conjunto das 27 UFs: **ASP clássico, sem login, sem captcha**.
Contrato medido em 30/10/2026 **só por `GET` público** — R$ 0, sem POST e sem emissão.

🔴 **ABERTA em 10/11/2026** (decisão do Felipe: abrir a API a todas as fontes, com smoke antes). O
ato real saiu: certidão **77624428**, autenticação `5.555.563.926.860`, **negativa**, emitida
10/11/2026, válida até 10/03/2027, PDF de 7.566 bytes, **R$ 0,00 de origem**, no CNPJ da casa. O gate
`cnd_estadual_direta_go` está descomentado em `advocacia.fontes_publicas_liberadas`, então GO saiu da
InfoSimples **na tela e na API**, e `POST /v1/consultas/cnd-estadual-go` responde a cliente. Ledger:
[smokes](smokes.md).

✅ **Homologado no desfecho NEGATIVO em 30/10/2026**, com ato autorizado no nosso próprio CNPJ:
certidão **77359855**, `NAO CONSTA DEBITO`, PDF na resposta, **1,14 s**, R$ 0
([ledger](smokes.md)). Seguem por medir a **Positiva** e o **restritivo**.

## Contrato medido (30/10/2026, por GET)

| Passo | Chamada | Observação |
|---|---|---|
| 1. Sessão | `GET https://www.sefaz.go.gov.br/Certidao/Emissao/` | `302` de HTTP para HTTPS. Devolve `ASPSESSIONID*` e os cookies `TS*` do **F5 ASM**. 🔴 Sem esses cookies o host passa a responder "Acesso Negado" |
| 2. Pedido | `POST .../Certidao/Emissao/certidao.asp` (form) | 🔴 **pode emitir AQUI**: medido em 30/10, com documento sem nome cadastrado em GO o PDF vem nesta resposta. Quando o contribuinte tem nome na base, devolve a tela "Confirma o Nome do Contribuinte?" e **não** emite |
| 3. Confirmação | mesmo endpoint, + `Certidao.ConfirmaNomeContribuinte=Sim` | **É A EMISSÃO**, quando o passo 2 pediu confirmação |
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

### O documento (medido em 30/10/2026, certidão 77359855)

```
CERTIDAO DE DEBITO INSCRITO EM DIVIDA ATIVA - NEGATIVA
NR. CERTIDÃO: Nº 77359855
NOME: VALIDA PARA O CNPJ INFORMADO NESTE DOCUMENTO     CNPJ 63.112.970/0001-07
DESPACHO (Certidao valida para a matriz e suas filiais): NAO CONSTA DEBITO
Certidao VALIDA POR 120 DIAS.
VALIDADOR: 5.555.528.534.862                           EMITIDA VIA INTERNET
LOCAL E DATA: GOIANIA, 30 OUTUBRO DE 2026              HORA: 3:20:18
```

| Campo lido | Como |
|---|---|
| `situacao` | o título: `DIVIDA ATIVA - {NEGATIVA\|POSITIVA…}`. Sem título legível, **só** `NAO CONSTA DEBITO` no despacho vale como negativa; qualquer outro texto → INDETERMINADO |
| `certidao_codigo` | `NR. CERTIDÃO: Nº 77359855` — 8 dígitos, o mesmo tamanho que a conferência pública pede |
| `autenticacao` | `VALIDADOR: 5.555.528.534.862` |
| `data_emissao` | `LOCAL E DATA: GOIANIA, 30 OUTUBRO DE 2026` — **mês por extenso**, convertido no provider |
| `data_validade` | 🔴 **não existe no documento**: é emissão + os **120 DIAS** que ele declara (→ 27/02/2027) |
| `despacho` | `NAO CONSTA DEBITO` — guardado como leitura independente do título |

🔴 **Escopo resolvido pelo próprio documento:** ele declara "constitui documento habil para
comprovar a regularidade fiscal perante a Fazenda Publica Estadual, nos termos do inciso III do
art. 68 da Lei nr. 14.133, de 01 de abril de 2021", e vale "para a matriz e suas filiais". A dúvida
de 30/10 (se o tipo 01 entregaria menos que a revenda) morre aqui: é a prova de regularidade
estadual, a mesma coisa que o cliente compra em `cnd_estadual`. Fundamento: IN 405/1999-GSF,
alterada pela IN 828/2006-GSF.

### Conferência pública — medida em 30/10/2026, R$ 0 e SEM emitir

`POST https://www.sefaz.go.gov.br/Certidao/Validacao/validar.asp` com um campo só,
`Certidao.Numero` (8 dígitos). Lê certidão que já existe: **não emite nada**. Resposta em HTML
(ISO-8859-1), 521 caracteres de texto:

```
Certidao pesquisada e AUTENTICA para os dados abaixo COM VALIDADE DE 120 DIAS APOS DATA DE EMISSAO.
CERTIDAO DE DEBITO INSCRITO EM DIVIDA ATIVA - NEGATIVA
Número: 77359855      Pessoa: JURIDICA      Tipo de Documento: CNPJ
Número do Documento: 00.000.000/0000-00
Data da Emissão: 30/10/2026     Hora da Emissão: 3:20:18.2
Nome: VALIDA PARA O CNPJ INFORMADO NESTE DOCUMENTO
Emissor: EMITIDA VIA INTERNET   Espolio: NAO   Local: GOIANIA, 30 OUTUBRO DE 2026
```

Serve de **releitura idempotente**: título (logo, a situação), número, emissão e os 120 dias saem
daqui sem pedir certidão nova — o que o RS não tem. Não consumida pelo provider ainda.

🔴 **Caveat do alvo não cadastrado em GO.** A certidão do nosso CNPJ imprime
`NOME: VALIDA PARA O CNPJ INFORMADO NESTE DOCUMENTO`, e a conferência devolve
`Número do Documento: 00.000.000/0000-00`: para quem **não tem inscrição em Goiás**, o documento é
uma negativa genérica e a conferência **não ecoa o CPF/CNPJ**. Quem receber a certidão não confirma
o alvo pela validação pública — confirma pelo PDF. É propriedade da ORIGEM, não do nosso caminho
(a revenda emite do mesmo lugar), mas precisa ser dita antes de alguém prometer o contrário.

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
| Documento | resposta `application/pdf` (ou corpo começando em `%PDF`) | ✅ **medido**: veredito lido do PDF; situação ilegível → `INDETERMINADO`, com o documento anexado |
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
- **A conferência pública funciona e é grátis** (medida em 30/10 com o número 77359855): devolve
  "AUTENTICA", o título, a emissão e os 120 dias, sem emitir nada. É releitura idempotente — o que o
  RS não tem. Ainda não consumida pelo provider. ⚠️ Ela **não ecoa o documento** quando o alvo não
  tem inscrição em GO (ver o caveat acima).
- 🔴 **O passo de confirmação não é obrigatório** (medido em 30/10): com documento sem nome
  cadastrado em GO, o portal emite no primeiro POST. O provider trata os dois caminhos, e o teste
  conta as chamadas para que "já emitiu" nunca gere um segundo pedido — e uma segunda certidão.
- **Rápido:** 1,14 s ponta a ponta, contra os segundos da revenda. Parametrizado em
  `consultas.tempos_fontes.cnd_estadual.sefaz_go_certidao` (1 amostra, sem p50).

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazGoCertidaoProvider`](../../../app/Services/Consultas/Providers/SefazGoCertidaoProvider.php) (`sefaz_go_certidao`, em `consultas.providers_gratuitos`) |
| Fonte | [`CndEstadualDiretaGoFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaGoFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=GO` + `pronta()` |
| Gate | `cnd_estadual_direta_go` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_go` (URLs, `tipo_certidao`, `restrita_regex`, timeout) |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaGoTest.php` (13 casos, sem rede) + fixtures em `tests/Fixtures/SefazGo/`, incluindo a **certidão real** `negativa.pdf` |
| Tempo | `consultas.tempos_fontes.cnd_estadual.sefaz_go_certidao` — 1,1 s, 1 amostra (30/10/2026) |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## Log

- 2026-10-30 — Conferência pública medida (`validar.asp`, só `Certidao.Numero`): devolve "AUTENTICA"
  + título + emissão + 120 dias, R$ 0 e sem emitir. Achado: para alvo sem inscrição em GO ela mostra
  o documento como `00.000.000/0000-00` — a negativa é genérica e a validação não confirma o alvo.
- 2026-10-30 — **1º ato autorizado: certidão NEGATIVA 77359855 no nosso CNPJ, 1,14 s, R$ 0.** O PDF
  veio já no primeiro POST (o portal não pediu confirmação de nome para documento sem nome cadastrado
  em GO) e o parser foi ajustado ao texto real: título como situação, `NR. CERTIDÃO`, `VALIDADOR`,
  data por extenso e validade de **120 dias** calculada da emissão. Escopo do documento resolvido por
  ele mesmo (art. 68, III, da Lei 14.133/2021). Tempo parametrizado. Gate segue FECHADO.
- 2026-10-30 — Contrato medido por GET público (R$ 0, sem POST). Achados: são dois passos e o
  primeiro não emite; envelope `<nws>` com códigos 1 e 7; cookies do F5 obrigatórios; o portal
  devolve nome de contribuinte sem DV válido nem captcha; os validadores de CPF/CNPJ do zion não
  existem no servidor. Código escrito com gate FECHADO; nenhuma emissão, preço ou cota alterados.
