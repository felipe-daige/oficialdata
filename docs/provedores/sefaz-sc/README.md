---
status: em-andamento
atualizado: 2026-11-04
owner: OficialData
tags: [provedor, sefaz-sc, cnd-estadual, descoberta]
---

# SEF-SC — original próprio e API por recuperação; emissão integrada pendente

[Origens](../origens.md) · [Matriz das 27 UFs](../sefaz-estaduais/portais-uf.md)

## Documentos neste diretório

- Este README: contrato parcial, implementação e limite da prova.
- [Catálogo operacional](catalogo-operacional.md): produto, origem e executor.
- [Smokes](smokes.md): ledger de medições, sem chamadas pagas de descoberta.

## Contrato medido em Chromium — 04/11, 00h21 BRT

A entrada histórica `https://tributario.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx`
redireciona para **`https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx`**.
GET final200, HTML54.571bytes, título “Conta Corrente - CND - Solicitação”. Formulário público
WebForms, CNPJ valor2/CPF valor3. A tela mostra “Entrar” e contador de sessão; isso não prova
conta autenticada nem prazo de autenticação no servidor. Não confundir com o SIDEB/SP.

Campo CNPJ `Body_Main_Main_sepBusca_idnCnd_MaskedField`; name
`ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$idnCnd$MaskedField`.
Seletor de tipo `Body_Main_Main_sepBusca_idnCnd_IdentificationTypeField`.
“Buscar” chama WebForm_DoPostBackWithOptions, evento
`ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$btnBuscar`; POST para a própria rota final.
`__VIEWSTATE`, `__EVENTVALIDATION` e `g-recaptcha-response` pertencem ao formulário corrente,
nunca devem ser reaproveitados de um snapshot. reCAPTCHA explícito medido, sem resolver ou
submeter nesta descoberta. Não presumir que contrato ou solver de AL serve para SC.

## Implementação preparada

`docker/rpa/src/sefaz-sc/navegacao.mjs` prepara o formulário sem submit.
`medicao.mjs` exige alvo autorizado, CNPJ2, evento Buscar, campos WebForms e token presentes;
reserva antes de transmitir, checkpoint privado/cifrado por callback, no máximo um POST,
bloqueio de duplicatas e de outros POSTs da SEF. Retorno200 é **consulta a conferir**, nunca
sucesso de certidão. Dois testes locais conferem corpo/identidade/duplicatas/checkpoint.
Na descoberta inicial ainda não havia provider; o avanço com original e API por recuperação está abaixo.

## Lacuna da descoberta inicial — histórico00h21

Medir desafio nativo na sessão preparada, retorno do Buscar, eventual etapa distinta de
emissão/download e PDF/identidade/escopo/datas. Conferir equivalência ao slug vendido sem
chamada paga de descoberta. Se a origem pedir desafio visual, isso não prova inviabilidade;
registrar o comportamento e automatização/ação específica necessária. Nenhum gasto de solver
SC está autorizado por transferência do limite nominal AL. Gates fechados/abertura conjunta,
mesma chave comercial, sem fallback pago. Sem capacidade ou disponibilidade homologadas.

- [x] Acesso final, campos e JavaScript nativos medidos em Chromium real.
- [x] Preparação e guarda de uma consulta implementadas e testadas localmente.
- [x] Resposta nativa, original, identidade e equivalência negativa PJ sem inscrição ICMS.
- [x] Provider/API privada/arquivo/download por reuso explícito do original.
- [ ] Nova emissão pelo job, outros desfechos, terceiros, monitor e capacidade.
- [ ] Monitor funcional e capacidade sustentada.

Log04/11 — SC escolhida pelo formulário público acessível; ES voltou a expirar sem resposta.
Descoberta e captura preparada, sem solver, submissão ou emissão; pendências nacionais preservadas.


## Documento e recuperação medidos — 04/11,00h40–00h55 BRT

Um primeiro clique nativo abriu desafio de imagens, zeroPOSTs/solver. Uma nova sessão foi
preparada com captura antes do desafio, resolução visual local assistida e **um único POST
Buscar**. Não há solver externo ou login humano. A resposta200 é delta WebForms, com mensagem
de criação e controle260140514066776; o DOM fotografado ainda estava processando. Não inferir
falha do backend dessa tela: o envelope completo foi capturado antes de fechar o browser.

`documento.mjs` interpreta registros por comprimento, sem eval, e extrai somente o GET de
`/tax.NET/Sat.CtaCte.Web/ExibirCertidaoDebitosFiscais.ashx?rq=...` no mesmo hostHTTPS. URL, cookies
e identificadores originais pareados foram usados uma única vez. GET00h46:200, PDF original
**114940bytes**, SHA256`227f1b481113938c091f289dc29a61faa9d426ba938935a93059e8c8cb65be11`.
Nenhum POST repetido. Contexto e retorno cifrados no namespace legado`sefaz-ce-contexto-v1`
do registrador compartilhado; o nome não indica origemCE. Token/cookies/rq não são publicados.

**260140514066776**, emitida04/11/2026 **00:43:38**, válida até**03/05/2027**. CNPJ
63.112.970/0001-07, nome F. D. D. SERVICOS LTDA conferidos. Solicitante sem inscrição no ICMS/SC;
o original ressalva que CPF/CNPJ não consta da base e devem ser conferidos com documentação.
Escopo literal: tributos, dívida ativa e demais débitos **administrados pela SEF**; não estender
a outros órgãos. O controle do PDF já estava no retornoPOST. Impressão/assinatura00h46 são do
GET, não outra certidão. pdfsig conferiu integridade criptográfica da assinatura; a cadeia ICP
não era confiada pelo repositórioNSS local. Não declarar validação completa da cadeia.

**API por recuperação, não emissão nova:** protocolo3 no banco exclusivo
`oficialdata_test_sefaz_20261104_scjob`, conta comum9120000000001. Orçamento200/aceite202/fila1,
worker→RPA3029 de leitura→provider→arquivo privado→download200, mesmo SHA/114940bytes.
Outra conta404/status ePDF, conflito422, replay manteve protocolo/ledger, uma chamadaRPA,
0jobs restantes e tokens revogados. A emissão nativa antecedeu o protocolo. `entrega.mjs`
só lê intenção/dono/arquivo; ausente retorna manutenção, sem emitir. O atendente temporário
fechou após a resposta; URLglobal vazia/gate fechado, sem serviço emissorSC permanente.

`SefazScCertidaoProvider`, `CertidaoScDocumento`, fonte/resolver/RpaClient/config/API e ação de
recuperação implementados. Parser rejeita outroCNPJ/escopo/data. A API continua no mesmo produto
`cnd_estadual`. Não confundir resolução visual assistida desta amostra com automação autônoma.

Equivalência histórica sem consulta paga:11eventos200 do slug`sefaz/sc/certidao-debitos`,
8PDFs locais vinculados encontrados entre86estaduais; todos têm o escopo fazendário medido.
Dois negativosPJ semICMS passaram no mesmo parser. Cinco não têm título negativo e um é
negativo de contribuinte inscrito, fora do parser restrito desta amostra. Não declarar esses
outros desfechos homologados nem troca integral para clientes. Não houve chamada InfoSimples.

Próximo bloqueio: classificador/desafio automatizado repetível e emissão nativa no mesmo job,
conservando delta/checkpoint para recuperarGET semPOST. Terceiro, contribuinte, outros desfechos,
capacidade sustentada e monitor continuam pendentes.41 testesNode e10PHP/86verificações na
regressão conjuntaAL/SC, sem provar vazão da origem. Gasto externoSC realR$0; tempo de assistência
visual não deve ser omitido. Log04/11 — original/GET pareados eAPI por recuperação comprovados;
gates fechados/abertura conjunta, sem fallback pago ou mudança comercial.
