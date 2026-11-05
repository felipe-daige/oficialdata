---
status: em-andamento
atualizado: 2026-11-04
owner: OficialData
tags: [provedor, sefaz-se, cnd-estadual, descoberta]
---

# SEFAZ-SE — entrada oficial/SSO medidos, contrato emissor pendente

[Origens](../origens.md) · [Matriz27UFs](../sefaz-estaduais/portais-uf.md)

## Documentos neste diretório

- Este README: contrato parcial e condição para avançar.
- [Catálogo operacional](catalogo-operacional.md): chave, origem e executor.
- [Smokes](smokes.md): medições/custos/evidências.

## Descoberta04/11/2026,21h50–21h56 BRT

Chromium real descartável/CJF, sem perfil humano, credencial ou alvo; POSTs bloqueados antes do
envio. Zero emissão, solver ou custo externo. Quatro entradas distintas:

| Entrada | Comportamento medido |
|---|---|
| `/SitePages/emissao_certidao_negativa.aspx` | HTTP200, wrapperSharePoint; iframe `https://sic-emissao.apps.sefaz.se.gov.br/certidao-negativa` |
| Iframe diretamente | Shell200, Angular termina `/public/404`, “Página não encontrada”, sem formulário emissor |
| `/private/certidao-negativa`, publicada no bundle | Guarda nativa→SSO fazendário; HTTP400 “Parâmentro inválido: redirect_uri”, antes do login |
| ServiçosOnline da carta oficial | Portal pai→mesmoSSO, agoraHTTP200/“Entrar na sua conta”, opção “Certificado Digital” e form `kc-form-login`; sem autenticar |

A [carta oficial](https://www.sefaz.se.gov.br/SitePages/servicos_cidadao.aspx) publica a entrada:
`https://portais-fazendario.apps.sefaz.se.gov.br/private/portal-fazendario/modulo?sistema=SERVICOSONLINE&descricao=Servi%C3%A7os%20Online&menu=S88ddff7d`.
As páginas institucionais `/SitePages/certidoes.aspx` e `/SitePages/emissao.aspx` também deram200
noCJF; a primeira publica ligação ao portal pai. O erro do leitorweb externo não prova erro500
na infraestruturaRPA, cujoGET foi200.

**Correção:** `__REQUESTDIGEST`, `__VIEWSTATE` e reCAPTCHA da página externa não são contrato do
emissor atual. O iframe é outro aplicativo. O403 noiframe de statusKeycloak em navegador novo
não prova expiração ou credencial recusada. A entrada oficial evita o redirect_uri inválido da
rota isolada, sem alterar queriesOAuth, guardas ou sessões.

Main público2115114bytes/SHA256
`029660bd440d1b5919a68792f4fda4a6b07f064b8f1064284507aa155896f15c`:
pai `private`, guardaKeycloak, filha `certidao-negativa`; `public`403/404 e wildcard404.
Chunk545 carrega identificação e visualizaçãoPDF. Isso não é contratoPOST, PDF entregue ou
autenticação aceita. Nenhum endpoint protegido chamado à parte ou credencial embutida usada.
Bundle e capturas completos preservados cifrados.

## Condição para implementar

Continuar pela entradaServiçosOnline e medir autenticação permitida da conta/certificado com
titular/escopo conhecidos, sessão no servidor e formulário emissor. Certificado é alternativa
oficial a investigar, sem prova de login automático, renovação ou dispensa de intervenção.
Os componentes do login não foram atravessados pela primeira leituraDOM; ela não permite
afirmar que só existe certificado ou que não há CPF/senha. Nenhum login humano solicitado.

Faltam requisitos/captcha real, contratoPOST/retorno, original/identidade/escopo/datas e
equivalência com `sefaz/se/certidao-debitos`; depois provider/API/fila/isolamento/duplicidade/
recuperação/monitor/capacidade. Preparar reserva/checkpoint/recuperação antes de submeter quando
houver contrato suficiente; não implementar provider como pronto apenas pelos bundles.

- [x] Página/iframe/rotas e entrada oficial medidas emChromium, zeroPOST/alvo/custo.
- [ ] Autenticação/sessão e formulário/POST emissor.
- [ ] Documento/equivalência/provider/API/download/capacidade.

Gates novos fechados, abertura conjunta/chave atual preservadas, sem fallback pago. SP/PE
mantidos nos mesmos perfis. RJ conserva a recusa explícita histórica; RO/AM/MS e outras
pendências intactas. Log04/11 — apósRR integral, SE avançou do wrapper para entrada oficial/SSO.
