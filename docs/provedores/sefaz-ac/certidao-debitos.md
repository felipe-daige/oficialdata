---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, contrato, sefaz-ac, genexus]
---

# AC — contrato parcial da navegação pública

[Visão geral](README.md) · [Evidências](smokes.md)

## Medição de 31/10/2026

Entrada pública: `https://sefazonline.ac.gov.br/sefazonline/`; HTML manda navegar para
`/sefazonline/app.sefazonline`. Menu carregado em Chromium real, sem alteração de User-Agent,
proxy, login ou solução de desafio. TLS permaneceu estrito.

| Operação | Resposta |
|---|---|
| GET direto HTTPS `app.cndprincipal` via curl | 302, header `Status: 403 Forbidden`, destino `acesso-negado` 404 |
| GET direto HTTP via curl | 403, “This transfer is blocked by a Web Application Firewall”, evento `110000003`, tipo `signature` |
| Entrada direta Chromium, HTTP e HTTPS | termina em HTTPS `acesso-negado`, 404 |
| Entrada pública e clique `#TABLECND` | POST GeneXus 200, comando redirect `app.cndprincipal`, sem documento |
| GET `app.cndprincipal` depois do menu | 200, JSON parcial GeneXus de 1.170 bytes, seguido de `acesso-negado`/404 |

O POST medido pertence **ao menu**, não ao assistente:
`app.sefazonline?<estado>,gx-no-cache=<tempo>`. Corpo JSON com `MPage`, `cmpCtx`, `parms`,
`hsh`, `objClass`, `pkgName`, `events`, `grids`; `events=["TABLECND.CLICK"]`, `parms=[]`.
Resposta exata sem segredos:

```json
{"gxCommands":[{"redirect":{"url":"app.cndprincipal","forceDisableFrm":1}}]}
```

Parcial da CND: `gxProps`, `gxHiddens`, `gxValues`, `gxMessages`, `gxComponents`, `gxGrids`.
`PreviousStep`/`CurrentStep` vazios, `GoingBack=false`. Hashes assinados são efêmeros e foram
removidos da captura sanitizada. Isso não constitui avanço ao passo 2 nem contrato de emissão.

Cookies no GET HTTPS: `GX_CLIENT_ID` e `GX_SESSION_ID` (HttpOnly), `JSESSIONID`
(`Path=/sefazonline`). Valores removidos. Não se mediu renovação/suficiência desses cookies.

## Limites e lacunas

Wizard de quatro passos e ausência de captcha **na primeira tela** são sondagem histórica,
não reproduzida nesta rodada. Causa da recusa não determinada; não variar identidade, token
ou egresso para transpô-la.

**Não medidos**: eventos dos passos, documento inválido, captcha posterior, ponto que cria a
certidão, restrição ao contribuinte, processamento, PDF, dedup, prazo/custo. Não foi escrito
provider de emissão. Retomar por acesso regular ao portal ou esclarecimento da SEFAZ. POST
com documento/efeito desconhecido exige ato concreto e autorização prévia do Felipe.

HTTPS existe no host, corrigindo a afirmação de que só há HTTP. Isso não prova HTTPS nos
passos seguintes; avaliar e apresentar transporte no ato antes de enviar documento.
