---
status: pendente
atualizado: 2026-09-25
owner: OficialData
tags: [provedor, serpro, contrato, cnd, divida-ativa, cpf, cnpj]
---

# SERPRO — contrato

> **NÃO CONTRATADO.** Nenhuma chamada feita, nenhuma credencial. Este arquivo guarda o que a doc
> pública do API Center afirma, para ninguém redescobrir. Preço e veredito em
> [`catalogo.md`](catalogo.md); provas pagas em [`smokes.md`](smokes.md) (vazio).

## Decisão (2026-09-25)

**Não contratar como caminho padrão.** A CND custa R$ 0,8788 na faixa 1 contra R$ 0,40 de venda e
R$ 0 do robô próprio (`cnd_federal_direta`). Reabrir só se:

- o robô da CND cair de vez e a InfoSimples também — aí o SERPRO vira reserva oficial, com preço
  próprio; ou
- a Dívida Ativa sair barata E o caminho gratuito da PGFN (dados abertos / portal) não servir.

## Autenticação e contratação

- Loja SERPRO → "Quero Contratar" → login → assinatura com **e-CNPJ** (o A1 da F D D, AC
  SERPRORFBv5, vale até 2027-08-24) → credencial na Área do Cliente (`cliente.serpro.gov.br`) em ~10 min.
- Credencial = **Consumer Key + Consumer Secret** → token OAuth2 (client credentials) → `Bearer`.
- Sem e-CNPJ existe formulário manual — não se aplica.

## Pergunta aberta que decide viabilidade de revenda

🔴 **Consulta de terceiros e repasse do resultado.** O catálogo gov.br Conecta diz que a Consulta CND
aceita "qualquer CNPJ, CPF ou NIRF válido, não restrito aos documentos do próprio solicitante"; a doc
do SERPRO e a página gov.br se calam. Nada foi perguntado por escrito ainda. Perguntar antes de
contratar, junto com: repasse do PDF a usuário de plataforma, e o código do "nada consta" na Dívida
Ativa.

## Consulta CND

Doc: `apicenter.estaleiro.serpro.gov.br/documentacao/consulta-cnd/pt/`

- REST. Consulta RFB+PGFN no Sistema CND. Aceita **PJ, PF e NIRF** (imóvel rural).
- 🔴 **Não resolve a CND de obra (A52)** — ver `../../plataforma/rpa/cnd-federal.md`.
- Resposta (seção "Tipos retornados"):
  - `DocumentoPdf` — certidão em **PDF base64**, só quando o request manda `GerarCertidaoPdf=true`
  - `CodigoControle` — código de controle da certidão
  - `DataValidade` — `AAAA-MM-DD`, validade de **180 dias**
- Bilhetagem: **só HTTP 200 (status 1–4) e 201 (status 7)**. `202` (status 5/6, em processamento)
  e 8–15/99 não cobram.
- ⚠️ Nomes dos parâmetros do request **não conferidos** — o Swagger (`chamadas/consulta-cnd/`) não
  abriu por WebFetch. Conferir no Swagger antes de codar.

## Consulta Dívida Ativa (PGFN)

Doc: `apicenter.estaleiro.serpro.gov.br/documentacao/consulta-divida-ativa/pt/`

- Entrada: **CPF, CNPJ ou número da inscrição**.
- Retorno: uma linha por inscrição — `numeroInscricao`, `situacaoDescricao`,
  `valorTotalConsolidadoMoeda`. O valor é **da inscrição**; o débito total é a soma. `EXTINTA`
  vem com valor zero.
- Bilhetagem: **200 e 206** cobram; **400, 404, 500, 504 não**. "Nada consta" provavelmente é `404`
  (não cobra) — **não confirmado**.

## Consulta CPF

- Retorna `NI`, `Nome`, `Nome Social`, `Situação` (código+descrição), `Data de Nascimento` e `Data
  de Inscrição` (`DDMMAAAA`).
- 🔴 **Sem data de óbito.** Óbito só aparece como situação código 3, "Titular Falecido". Para data
  de óbito ver `certidao_obito` / `obito_registro` (CRC) — `../directdata/README.md` §óbito.

## Consulta CNPJ v2

- Níveis Básica, QSA e Empresa (sócios só nos dois últimos).
- 🔴 **Só dado, sem documento**: nenhum PDF, QR, código de autenticidade ou URL. **Não atende o
  Cartão CNPJ com QR pedido pela UTAM** (`../../verticais/utam.md` item 6 continua sem caminho).
