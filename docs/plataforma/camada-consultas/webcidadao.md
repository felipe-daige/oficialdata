---
status: concluido
atualizado: 2026-11-09
owner: OficialData
tags: [camada-consultas, webcidadao, memory, cnd-municipal, captcha, piumhi]
---

# WebCidadão (Memory) — CND municipal direto na prefeitura

> **NO AR desde 2026-08-27** como `cnd_municipal_direta`, PF e PJ, custo de provedor **R$ 0**.
> Fecha Piumhi/MG, o último município do pedido da UTAM sem caminho nenhum
> ([`../../verticais/utam.md`](../../verticais/utam.md)).
> Motor: [`README.md`](README.md) · Fonte: `App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte`

## Por que esta fonte existe

A `cnd_municipal` cobre 78 prefeituras pela InfoSimples. **Fora dessa lista não havia caminho — nem
pago.** O cliente ouvia "não temos" e ia ao site da prefeitura na mão.

O WebCidadão é o sistema tributário que a **Memory Informática** vende a prefeituras, e nele a
certidão de débitos sai **de graça, sem login, por CPF ou CNPJ**. Um município novo aqui é **uma
linha de config** — o que muda entre cidades é o `codAux`.

## Como o município foi encontrado (e por que quase não foi)

O site da prefeitura de Piumhi **bloqueia nosso IP**: `403` do Cloudflare com
`Sorry, you have been blocked`, e não é o desafio de JavaScript que um navegador resolve — o
chromium do contêiner de RPA, com User-Agent real e `navigator.webdriver` mascarado, apanha igual.
Leitor externo (r.jina.ai) também.

Dois achados que valem para o próximo município:

1. **O domínio "óbvio" pode não existir.** `piumhi.mg.gov.br` não resolve; o site é
   `prefeiturapiumhi.mg.gov.br`. O plano antigo estimava a fonte a partir do domínio errado.
2. **O Wayback Machine passa onde o WAF barra.** A home arquivada
   (`web.archive.org/web/.../https://prefeiturapiumhi.mg.gov.br/`) traz os links de serviço, e é
   deles que sai o endereço real do sistema tributário — que mora em OUTRO domínio, sem Cloudflare.

⚠️ **O sistema tributário quase nunca está no domínio da prefeitura.** Procurar CND no site da
cidade é procurar no lugar errado: o que existe lá é um link para o fornecedor.

## Contrato medido (2026-08-27)

**Entrada:** `GET https://webcidadao.com.br/web-cidadao-web/login?codAux={COD}&pagina=CERTIDAO_DEBITO`
— redireciona para `pages/certidaodebitos/certidaodebitos.xhtml`. Sem login. Piumhi = `9CHJUT`.

A tela busca por **CPF/CNPJ**, inscrição imobiliária ou inscrição econômica (radio `customRadio`,
valor `0` = documento).

**Envio:** POST do formulário JSF/PrimeFaces, com `javax.faces.ViewState`, o campo do documento, o
`g-recaptcha-response` e o **id do commandLink** como parâmetro.

**Saída:** a tela oferece `Visualizar Certidão` → `pages/certidaodebitos/exibircertidaodebito.xhtml`,
que embute `<object type="application/pdf" data="/web-cidadao-web/gerarPdf?pfdrid_c=true">`. O PDF
vem com `Content-Disposition: cnd.pdf`, ~30 KB.

| Campo do PDF | Exemplo medido |
|---|---|
| Tipo | `Certidão Negativa de Débitos` |
| Número de Controle | `50424` |
| Chave de Autenticidade | `15A39239C8CFD54AA25C8D4F945966D101` |
| Validade | `60 DIAS` (não é data — ver armadilha 6) |
| Validação | `…?codAux=9CHJUT&pagina=VALIDAR_AUTENTICIDADE&codigoAutenticacao=…` + QR no cabeçalho |

## As 6 armadilhas, todas medidas

**1. O primeiro `addSubmitParam` da página é o botão *Entrar* do diálogo de login.** A tela tem dois
formulários. Submeter o do login devolve `200` com a mesma tela — **indistinguível de "não achou"**,
e foi exatamente o que a primeira implementação fez. O formulário certo é o que **contém o campo do
documento** (`formularioDefault`), e o botão certo é o `addSubmitParam` daquele formulário.

**2. `Resposta da soma errada!` está no HTML desde o primeiro GET.** É template de diálogo escondido,
não mensagem de erro — procurar por ela reprova toda consulta, inclusive as bem-sucedidas. O único
sinal confiável de emissão é **`Visualizar Certidão`**.

**3. Os ids do JSF são gerados** (`j_idt72`, `j_idt112`) e mudam a cada deploy da Memory. Nada pode
ser fixo no código: o campo é achado pela **classe** `cpfOuCnpj` (escolha de quem escreveu a tela), o
resto é derivado dela.

**4. O POST vai `application/x-www-form-urlencoded`, apesar de o `<form>` declarar
`multipart/form-data`.** O Cloudflare da Memory **derruba o multipart** (foi o `403` que o navegador
tomou) e passa o urlencoded, que o JSF processa igual.

**5. `200` com HTML no lugar do PDF** é sessão expirada. A checagem é o `%PDF` nos primeiros bytes —
gravar HTML como certidão entregaria papel falso a quem pagou.

**6. A validade vem em DIAS, não em data.** Sem converter (`emissão + 60`), o `CertidaoRegistro`
gravaria a certidão **sem `valida_ate`** e ela ficaria fora dos alertas de vencimento — o mesmo bug
que Belo Horizonte teve em 2026-08-22.

## O captcha

O formulário é protegido por **reCAPTCHA v2** (`PrimeFaces.cw("Captcha", …, sitekey:"6LffSNUS…")`),
resolvido pelo **CapSolver** (`App\Services\Captcha\CapSolver`, `services.capsolver.key`).
A mesma classe resolve **v3** desde 2026-08-27 (`resolverRecaptchaV3`, com `pageAction`), posto lá
para o RUPE/TJMG — aqui continua sendo v2, que é o que esta origem usa.

- **Custo: ~US$ 0,0008 por consulta, dinheiro NOSSO** — não entra no ledger do cliente. Leva 15-30 s
  (medido), que é a maior parte do tempo de resposta da fonte.
- **Captcha não resolvido devolve `retry`, nunca "nada consta".** Sem chave configurada, idem —
  ninguém é cobrado por consulta que não saiu.
- 🔴 **Só para origem PÚBLICA, gratuita e sem login.** Não é chave-mestra: portal com credencial ou
  emolumento continua fora, e ali o caminho é convênio, não contorno.

## Leitura do PDF sem dependência nova

`App\Services\Consultas\WebCidadao\CertidaoPdfParser` infla os streams com o **zlib que o PHP já
tem** e lê os literais de texto. Não há parser de PDF no `vendor/`, e **`vendor/` vem da imagem**:
`composer require` publicaria a chamada em produção (bind-mount de `app/`) sem o pacote no contêiner,
derrubando a área logada em 500 — ver memory `feedback-dependencia-nova-quebra-prod`.

Três detalhes que custaram tentativa:

- Os literais são **CP1252**, não UTF-8.
- **Os rótulos saem antes dos valores, em bloco** — "o que vem depois de `Nome/Razão Social:`" devolve
  o rótulo seguinte. O que ancora o nome é o **documento**, que vem logo depois dele.
- Streams de **imagem** também inflam e produzem lixo; entram só os trechos com proporção alta de
  caracteres legíveis.

## Desfechos

| Situação | Status | O que o cliente vê |
|---|---|---|
| Certidão emitida | `sucesso` → `Negativa` / `Positiva` / `Positiva com efeito de negativa` | Card com badge, número, validade e **o PDF da prefeitura** |
| `CNPJ NÃO LOCALIZADO – PROCURE A PREFEITURA` | `nao_encontrado` → `NAO_ENCONTRADA` | 🔴 **Nunca "Negativa"**: não ter cadastro na prefeitura não certifica ausência de débito |
| Captcha, portal fora do ar, PDF que não veio | `retry` | Fonte não entrega e **não cobra** |
| Município fora da cobertura | `INDISPONIVEL` | Não roda e não cobra |

## Comprovante

O documento é **da origem**, não nosso — diferente da CETESB e do SIAM, que respondem uma tela e
obrigam a um comprovante sintético. O PDF chega em **bytes presos à sessão** que o emitiu (a URL
sozinha devolveria HTML de sessão expirada), então o provider o traz em base64 e o
`ProcessarConsultaJob` o arquiva por `ComprovanteArquivador::arquivarBytes`.

🔴 **A chave `comprovante_bytes_base64` sai do bloco SEMPRE**, inclusive quando o arquivamento falha:
certidão inteira em base64 dentro de `consulta_resultados` (jsonb) incharia a linha em centenas de KB
sem servir a consulta nenhuma. As páginas HTML do caminho ficam na procedência (URL, params, HTTP,
SHA-256), como nas demais origens raspadas.

## Município novo

1. Achar o `codAux` do município: no site da prefeitura (ou na cópia do Wayback), o link de serviços
   traz `login?codAux=XXXXXX&pagina=CERTIDAO_DEBITO`.
2. Confirmar que a tela abre pelo nosso IP e que o rótulo do botão é `Pesquisar`.
3. Uma linha em `config('consultas.cnd_municipal_direta.municipios')`.
4. Smoke com um CNPJ **daquele município** — CNPJ de fora devolve `CNPJ NÃO LOCALIZADO`, que prova o
   caminho, não a emissão.

Não há classe nova, nem registro no presenter: a fonte é uma só.

## Log de progresso

- **2026-11-09** — **porta remedida e API aberta.** Smoke com o alvo próprio (CNPJ da OficialData,
  que não tem cadastro em Piumhi): `200` em **63,6 s**, parser rodando, desfecho `nao_encontrado` com
  a mensagem da origem *"CNPJ NÃO LOCALIZADO – PROCURE A PREFEITURA PARA MAIORES INFORMAÇÕES"* — o
  caminho provado, a emissão não, exatamente como o passo 4 de "Município novo" prevê. **R$ 0,00**:
  nem o solver foi consumido (sem linha em `provedor_custos`). A emissão segue provada pela medição de
  27/08. Com isso `cnd-municipal-direta` virou `integravel()` na API, com a cobertura publicada como
  o que ela é: **Piumhi/MG, um município**.
- **2026-08-27** — fonte no ar. Origem localizada pelo Wayback (o site da prefeitura bloqueia nosso
  IP), contrato medido, 6 armadilhas documentadas, 9 testes, PDF real emitido em produção
  (certidão 50423 e 50424, `QUEIJOS PIUMHI LTDA`, validade 60 dias). Custo total da descoberta:
  **5 resoluções de captcha (~US$ 0,004)**.
