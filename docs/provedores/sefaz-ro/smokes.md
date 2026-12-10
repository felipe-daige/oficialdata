---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-ro, cnd-estadual, descoberta]
---

# RO — ledger de descoberta e homologação

## 02/11/2026,22h — GET/Chromium,sem emissão

Entrada:`https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp` respondeu200/TLS estrito.
Chromium153 real descartável no nóCJF levou3970ms,incluindo espera deliberada3,5s;
não é tempo de emissão. Contrato parcial no[README](README.md). Zero alvo/login/solver/
documento;requisições nãoGET bloqueadas. Gasto externo realR$0. Provas privadas:
`assets-privados/sefaz-estaduais-cinco-api-20261102/restantes-chromium/ro.json` e`.png`.
Primeira rodada do coletor falhou por código próprio antes degravaro contrato; segunda
concluiu. Não contar isso como falha doórgão.

Form POST para `/Publico/certidaoNegativaResultado.jsp`,sem target.
Select `tipoParametro`:1IE,3CNPJ,2CPF. Campos `pCpf`, `sefin_response`required,submit
`Submit2`,hidden `servico` semvalor lido. A tela ofereceEmissão/Autenticação e texto de
imagem. ScriptreCAPTCHA também carregado; não presumir que `sefin_response` seja token
reCAPTCHA,nem herdar contratoAP/PB. Trêsrequisições auxiliares nãoGET bloqueadas,nenhuma
emissão. Não houve escolha de tipo,preenchimento ou clique.

Emissão/identidade/escopo/equivalência/fila/isolamento/dedup/recuperação/monitoramento
funcional não medidos. Nenhumgate ou fallbackpago novo.


## 03/11 — contrato público refinado, próxima implementação

Chromium153 real/motor existente `comChromeHonesto`, perfil descartável noCJF,2,592s até
captura; sem credencial/solver/ato. Seleção nativaCNPJ=`tipoParametro=3` habilita `pCpf`;
sem seleção o campo fica desabilitado. Semmaxlength imposto noDOM medido. FormPOST relativo
`certidaoNegativaResultado.jsp`; `sefin_response` é texto required de **imagemPNGdataURI
embutida**200×68, não tokenreCAPTCHA inferido pelo nome. SubmitEnviar; validaçãoJS exige
seleção/documento eHTML exige o captcha.

O scriptreCAPTCHA existe, mas a emissão não foi exercitada. Não afirmar que bastaGET,
que há login obrigatório ou que será necessário solver. POSTs bloqueados nesta leitura
foram analytics/chat; nenhuma submissão àSEFIN. `servico` hidden e resultado/documento
continuam por medir. URL dechat e imagem só em diretório privado, sem tokens/cookies.

RO é a próxima implementação pelo acesso público e contrato parcial já disponível.
Falta um ato nativo controlado, pareando imagem/resposta/sessão/validação, para medir retorno,
PDF original/identidade/escopo/datas, equivalência e desfechos. Só então provider/fonte/API;
não herdarATF deAP/PB. AM permanece na sequência. Gasto externoR$0, gates fechados.
Provas: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.


## 03/11/2026,15h18 e15h21 — dois resultados controlados, sem PDF

Autorização vigente para próprio63.112.970/0001-07. Chromium153/motor existente no CJF,
perfis descartáveis separados dos humanos. Antes de cada teste foram apresentados operação,
alvo, limite de um POST e R$0 previsto; sem solver/proxy pagos ou retry automático.

1. Captura18:17:18.490Z, POST18:18:18.865Z (15h18BRT): imagem/resposta visual `f2ow`,
   intervalo60,375s. Um POSTresultado302→formulário `tipo=erro`→HTTPS200, sem PDF/mensagem
   explicativa. JSESSIONID antes/depois conservado; imagem retornada mudou. Pedido e
   Location bruto não estavam preservados nessa primeira versão; não alegar par completo
   de transporte, nem certeza de leitura aceita. Cookies e identificadores remanescentes
   guardados privadamente, sem valores nos logs/documentação.
2. Depois de diagnosticar a lacuna e a espera, teste adicional isolado com imagem nova:
   captura18:20:51.010Z, POST18:21:02.293Z (15h21BRT),11,283s; resposta visual `592c`.
   Pedido nativo efetivo: tipoParametro3, pCpf63112970000107, sefin_response592c,
   Submit2Enviar, servico02. JSESSIONID enviado e igual antes/depois. Retorno302, Location
   `http://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp?tipo=erro`,
   seguido pelo Chrome atéHTTPS200. Nenhuma tela de autenticação, documento ou explicação.
   Headers/pedido/cookies/imagem/resposta/retorno preservados no diretório privado.

Total:2POSTs, **zero documentos/confirmacões de emissão**, zero solver/gasto externo realR$0.
Não houve terceiro POST. Mesma resposta com espera reduzida não prova OCR incorreto, TTL,
problema de sessão ou erro do servidor. Não transforma captcha/navegador em inviabilidade.
Recuperar um documento dessa intenção não tem rota/identificador documentado no retorno.

Código de captura preparado, **sem provider/fonte/rota API**: marcador anterior à rede,
alvo/campos exatos, bloqueio de segundoPOST concorrente, falha de disco antes de transmitir,
TLS obrigatório, headers/Location só privados e capturaPDF antes do viewer. Seis testes
Node22.23.2 locais aprovados; PDF sintético testa transporte, não emissão/identidade.
Próxima lacuna: explicação verificável do erro ou referência funcional nativa que permita
mapear o resultado/PDF antes de outro ato. Sem dependência de login demonstrada.
Contrato público da revenda reconferido: mesma URL e CNPJ/CPF/IE; nenhum ato pago InfoSimples.
Provas: `assets-privados/sefaz-estaduais-retomada1517-20261103/ro-*/`; cookies/headers brutos
somente0700/0600, fora de docs/git/logs. Gates fechados, abertura conjunta, sem fallback pago.


## 03/11/2026 — registro de retomada, sem terceiro POST

Duas submissões históricas continuam o total medido; 302/erro genérico, zero PDF ou
confirmação de emissão, causa aberta. Manifesto de
`assets-privados/sefaz-estaduais-retomada1517-20261103/` conferido offline; priorizar
`ro-segundo/` para pedido/headers/Location pareados. A primeira captura não tem pedido e
Location brutos completos; a redução de espera não provou causa do erro.

[README](README.md#retomada-para-sessão-nova--03112026): próxima ação é diagnóstico offline,
com explicação verificável/referência funcional antes de terceiro POST; sem isso interromper
e seguir AM. Guardas/testes de captura existem, sem provider/API homologados. Preservar
reservas consumidas e provas privadas; não reexecutar scripts nem usar perfis humanos SP/PE.
Zero requisição à origem, solver, gasto adicional ou emissão nesta preparação documental.


## 03/11/2026,16h20 — diagnóstico da segunda captura, sem terceiro POST

Auditoria offline de `ro-segundo/`: PNG idêntico à imagem embutida e hash registrado; leitura
visual592c coincide com texto transmitido. Cinco campos esperados e mesmoJSESSIONID conferidos;
scripts inline preservados validam/habilitam documento, sem transformar captcha.302/corpo0 e
Locationerro não explicam aceitação/vínculo interno/causa. Não há referência funcional dePDF.
Não foi feita nova requisição/solver, nenhum terceiro POST ou provider/APIRO. R$0 adicional.
Resumo sanitizado:`assets-privados/sefaz-estaduais-retomada-tecnica-20261103/ro-diagnostico-offline.json`.
Seis testes locais existentes do guarda passaram. Falta explicação verificável ou referência
nativa suficiente antes de planejar novo ato; original/identidade/escopo/equivalência abertos.


## 03/11/2026,17h — diagnóstico adicional das capturas, sem terceiro POST

Segunda captura reconferida sem rede: Origin eReferer oficiais, Content-TypeURLencoded,
cookie presente nos headersFetch; PNG/hash/leitura592c/pedido/cookie de sessão continuam
pareados conforme diagnóstico16h20. Screenshot do retorno só mostra formulário reinicializado,
sem causa ou referência dePDF. Origin/Referer corretos não provam regra interna satisfeita.
Sec-Fetch não consta nos headersFetch preservados; semeventoNetworkExtraInfo, não inferir
que faltou na requisição real nem modificar cabeçalhos por suposição.

Outra submissão precisa de hipótese verificável e mudança/instrumentação discriminantes;
exemplo de evidência útil é causa do ramo servidor`tipo=erro` ou par nativo bem-sucedido da
mesma versão com pedido/retorno/PDF. Nada disso foi obtido das capturas existentes.
Nenhum terceiroPOST, solver ou nova descoberta paga. Custo adicionalR$0. RO não bloqueou
a integraçãoAPI MS nem a sondaSP. Resumo sanitizado na selagem complementar da rodada.

## 03/11/2026,19h52 — captura física preparada, sem terceiro POST

As duas capturas continuam insuficientes para distinguir recusa interna do captcha, vínculo,
requisito auxiliar ou erro servidor. Não foi descoberto outro destino/documento nem alterado
OCR/case/cookies/cabeçalhos por suposição. Falta concreta preservada: causa do ramoerro ou
referência nativa funcional da mesma versão antes de planejar outro ato.

Implementado `rede.mjs` no guarda: Network.requestWillBeSent/ExtraInfo e responseExtraInfo
pareados porrequestId, cadeia de redirects e registro privado; ordenação inversa suportada,
buffer limitado, terceiros descartados e falha de persistência exposta semsegredos. Resumo
separa evento não observado de campo inexistente; nenhum cookie/header bruto vai ao log.
Nove casos locaisRO aprovados. PilotoChromium com HTTP apenasloopback comprovou POSTlocal302
eGET200/ExtraInfo comSec-Fetch, sem SEFAZ/solver/emissão. Isso valida instrumentação, não a
causa ou entrega funcionalRO. R$0 adicional, gatesfechados/provider/API não implementados.
Provas privadas: `assets-privados/sefaz-estaduais-observacao1955-20261103/ro/`.
- 09/12/2026, 14h12 — Chrome honesto no `rpa-cjf`, sem bloqueio de pedidos, CNPJ da casa, OCR 2Captcha
  US$ 0,0055: negativa nº 20265599919863, controle 599919863, resultado HTML. (Uma tentativa anterior
  esperava eu ler o captcha à mão; foi barrada pelas permissões e não enviou nada.)
- 10/12/2026, 05h48–05h49 — Módulo novo `certidao.mjs` (release temporária, autônomo): 1ª `ERR_TIMED_OUT` ao
  abrir o formulário (sem ato); 2ª negativa nº 20265599920079 em 14 s, replay devolveu o gravado sem reemitir.
  HTML e PDF dessa emissão viraram fixture (`tests/Fixtures/SefazRo/`).
