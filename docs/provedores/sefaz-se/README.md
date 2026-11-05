---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, sefaz-se, cnd-estadual, descoberta]
---

# SEFAZ-SE — autenticação própria por certificado medida, emissor pendente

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

Continuar pela entradaServiçosOnline e pelo contexto próprio autenticado medido abaixo.
Certificado A1PJ já autenticou sem humano e houve refresh nativo; faltam o formulário e a
emissão, expiração completa, recuperação e capacidade. A primeira leituraDOM não permitia
afirmar que só existe certificado ou que não há CPF/senha. Nenhum login humano solicitado.

Faltam requisitos/captcha real, contratoPOST/retorno, original/identidade/escopo/datas e
equivalência com `sefaz/se/certidao-debitos`; depois provider/API/fila/isolamento/duplicidade/
recuperação/monitor/capacidade. Preparar reserva/checkpoint/recuperação antes de submeter quando
houver contrato suficiente; não implementar provider como pronto apenas pelos bundles.

- [x] Página/iframe/rotas e entrada oficial medidas emChromium, zeroPOST/alvo/custo.
- [x] Autenticação oficial por A1PJ próprio, contexto e refresh nativo medidos semVNC.
- [ ] Formulário/POST emissor e recuperação após expiração completa.
- [ ] Documento/equivalência/provider/API/download/capacidade.

Gates novos fechados, abertura conjunta/chave atual preservadas, sem fallback pago. SP/PE
mantidos nos mesmos perfis. RJ conserva a recusa explícita histórica; RO/AM/MS e outras
pendências intactas. Log04/11 — apósRR integral, SE avançou do wrapper para entrada oficial/SSO.

## A1 próprio e sessão nativa — 04/11,22h27 a 05/11,01h

O login oferece gov.br e “Certificado Digital”. A opção oficial redirecionou ao broker
`login-certificado` e ao host `portal-cert.apps.sefaz.se.gov.br`; handshakeTLS pediu certificado
cliente. No RPAprincipal, o A1 existente da própria OficialData foi conferido sem exportar chave
privada ou imprimir senha, válido até24/08/2027. Não houve uso dos perfis humanosSP/PE.

`src/sefaz-se/certificado.mjs` valida destino/callback/titular/prazo, reserva cifrada durável
antes de umGET mTLS, não segue redirects no cliente certificado e recusa segundo uso.
Primeiro preparo falhou por PKCS12/RC2 legado antes de rede; suporte legado foi limitado ao
processo leitor/cliente. TentativaTLS seguinte falhou por cadeia incompleta da origem:
`UNABLE_TO_VERIFY_LEAF_SIGNATURE`. A correção sustentada foi incluir **só nesse cliente** a
intermediária públicaSectigoR36 já existente, mantendo raízes/hostname/TLS verificados;
nenhuma alteração global deTLS/NSS ou 2FA.

Na tentativa3, umGET mTLS retornou302 ao callback nativo; Chrome completou broker/login e
trocaauthorization_code200. Servidor retornou200 emdetalhes/vínculos da própria empresa.
Em processos/Chromes descartáveis novos, cookies cifrados da **mesma autenticação** permitiram
reuso e POSTsnativosrefresh_token200. O servidor concedeu refresh_token/expires_in3600;
é duração anunciada do token, não duração observada máxima nem garantia de renovação ilimitada.

Seleção do vínculo existente “Empresa Não Inscrita” foi conferida peloCNPJ próprio e reservada
antes doPOST nativo `mudar-vinculo`:204, seguido derefresh200/detalhes-vínculo/perfis/sistemas200.
Não houve criação de vínculo. Uma primeira seleção foi barrada pela nossa guarda, e outra
parou antes doPOST por seletor ainda não pronto; não são recusas de credencial do órgão.
PortalServiçosOnline abriu móduloEmissão/CertidãoNegativa e iframeprivadoSicEmissao200.

Coleta posterior `form1` confirmou novamente token/detalhes/vínculo/menu/iframe200, mas a
avaliaçãoDOM do iframe terminou em **Target crashed** e não produziu o inventário de campos.
Preservar as respostas já capturadas: não chamar isso de expiração/autenticação recusada ou
contrato emissor comprovado. Próxima leitura precisa de capturaDOM limitada/instrumentação de
falha do renderer antes de outro ato. ZeroPOST emissor, zero documento, solver ou custo externo.

**Prova separada:** autenticação A1/reuso/refresh/contexto reais, sem intervenção humana;
emissão/provider/Laravel/API/identidade/escopo/datas/equivalência permanecem não homologados.
O A1PJ aceito aqui não prova aplicabilidade ao fluxo gov.br deSP. Segredos/URLsOAuth/cookies e
corpos preservadosAES-GCM; artefatos em `/estado/sefaz-se/mtls-20261105-{1,2,3}` e cópia privada
referenciada noledger. Três testes locais do cliente certificado aprovados; não são prova de
autonomia24/7. SP volta a ser prioridade; a sessãoSE não será mantida por emissões.
Log05/11 — alternativa oficial A1 autenticou semVNC e refresh nativo foi aceito; formulário
continua pendente após falha do renderer, gates fechados e pendências nacionais preservadas.
