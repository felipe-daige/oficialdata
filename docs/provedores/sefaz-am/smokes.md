---
status: em-andamento
atualizado: 2026-12-17
owner: OficialData
tags: [provedor, sefaz-am, cnd-estadual, descoberta]
---

# AM — ledger de descoberta e homologação

## 02/11/2026,22h — GET/Chromium,sem emissão

Entrada:`https://sistemas.sefaz.am.gov.br/GAE/mnt/dividaAtiva/certidaoNegativa/emitirCertidaoNegativaNaoContPortal.do` respondeu200/TLS estrito.
Chromium153 real descartável no nóCJF levou4740ms,incluindo espera deliberada3,5s;
não é tempo de emissão. Contrato parcial no[README](README.md). Zero alvo/login/solver/
documento;requisições nãoGET bloqueadas. Gasto externo realR$0. Provas privadas:
`assets-privados/sefaz-estaduais-cinco-api-20261102/restantes-chromium/am.json` e`.png`.
Primeira rodada do coletor falhou por código próprio antes degravaro contrato; segunda
concluiu. Não contar isso como falha doórgão.

**HTTPS/TLS estrito funcionou**,atualizando a pista antiga deHTTP.
Form POST na própria rota,`nrDocumento`,checkbox `csCompleto` (“CND completa”),hidden
`g-recaptcha-response`,submit `method`/id`botaoEmitir`. O campo chamado `method` encobre
a propriedadeDOM `form.method`; usar atributo conformeGET para ler o método. Depois doJS,
maxlength observado15,contra18 noHTMLbruto; não fixar máscara por hipótese. Iframe
`/GAE/html/recaptcha-script.html` eiframeCAS `online.sefaz.am.gov.br/cas/login` presentes.
**IframeCAS não comprova login obrigatório** na rotaNãoContribuinte. Nenhumalvo,checkbox
ou submit acionado;zero requisições nãoGET no período. Captcha não comprova necessidade
de intervenção obrigatória sem medir ocomportamento nativo.

Emissão/identidade/escopo/equivalência/fila/isolamento/dedup/recuperação/monitoramento
funcional não medidos. Nenhumgate ou fallbackpago novo.


## 03/11/2026,16h21 — contrato dos scripts públicos, zero POST

Chrome153 descartável noCJF/TLS estrito, formulário200, sem alvo/clique/solver/login. Todos
os nãoGET/HEAD bloqueados; nenhum sequer observado. Leitura direcionada à lacuna de máscara,
CNDcompleta e callback, sem repetir descoberta geral. `csCompleto=S` quando marcado; botão
oculto `method=emitir` remove máscara de `nrDocumento`. Plugin muda máscara por quantidade
de dígitos; maxlength15 inicial não é limite seguro deCNPJ. Callbackdo reCAPTCHApostMessage
preenche token e **clica submit no pai**; interação futura requer guarda antes do desafio.

Imagem/captcha não resolvidos, checkbox não acionado, zero atos/PDF/R$0. Nenhum contrato de
retorno/PDF/escopo/equivalência presumido, nenhum provider/API. IframeCAS continua insuficiente
para afirmar login obrigatório. Provas:`assets-privados/sefaz-estaduais-retomada-tecnica-20261103/am/`
(contratoJSON, formulário e iframe públicos). Próximo: guarda/reserva/captura e ato nativo
limitado necessário ao original, interrompendo quando houver desafio humano concreto.

## 03/11/2026,19h44 — negativa HTML própria, um POST nativo

Primeiro foram preservados os preflights anteriores: o segundo registrou documento divergente
antes do desafio/POST; o terceiro acionou o desafio uma vez e não capturou POST/documento. Não
atribuir esse silêncio a recusa do órgão ou necessidade humana: faltavam rastros discriminantes.
Leitura nova sóGET19h42 confirmou reCAPTCHA inicializado/cliente e iframeanchor presentes,
botão habilitado. CSS de tema foi recusado porORB; sem relação causal provada com emissão.

Novo ato apresentado antes e dentro da autorização vigente: própriaOficialData,
CNPJ63.112.970/0001-07; um desafio nativo/umPOST, semsolver/proxy pago ou repetição.
Chromium153 descartável noCJF, TLS estrito, perfisSP/PE intactos. Guarda/reserva e contexto
cifrado persistidos antes do desafio19:44:31.630 e do POST19:44:32.059BRT. Espera explícita
pela inicialização do widget e digitação nativa após remover máscara; campo conferido antes
do acionamento. Isso mudou a instrumentação/prontidão; não prova a causa do silêncio anterior.

POST na rota emissora retornou200/HTML3959bytes, certidão59141963 negativa, própriaidentidade,
emissão03/11/2026 e validade03/12/2026. Horário escrito18:44:32 é da origem, distinto do BRT
da captura. EscopoSEFAZ+DA/PGE/débitos fiscais em atraso. CNDcompleta não marcada. Nenhum
login, desafio humano ou solver foi necessário nessa amostra; gasto externo realR$0.

Coletor inicial esperava sóPDF e gravou `SEM_CALLBACK_SEM_REPETICAO` após90s. **Esse rótulo
estava errado**: umPOST e HTML oficial provam callback/entrega. Registro original preservado,
correção em `resultado-conferido.json`; matcherHTML/charset/identidade/datas/escopo adicionado
e testado sem nova chamada à origem. Não confundir ausênciaPDF com ausência de documento.

HTMLISO-8859-1 original e brasão preservados; impressão offline emChromium, rede bloqueada,
PDF derivado96945bytes/SHA256`dc2694eee97a358c73b276c1f02b9963c6ef2a1b308b9c09c69cbf6b6238aba7`,
uma página, texto e visual conferidos. SHAdo HTML noREADME. Não foi observado PDF original.
Dez testes locaisAM aprovados; semprovider/API/fila/capacidade homologados. Equivalência ao
serviço atual e terceiros/desfechos/completa pendentes. Gate fechado/abertura conjunta.
Provas0700/0600: `assets-privados/sefaz-estaduais-observacao1955-20261103/am/`.

## 03/11/2026,20h52 — BrasilSalomão pelaAPI e recuperação21h44

Alvo autorizado44.230.464/0001-60; ato concreto anunciado, limiteumdesafio/umPOST, R$0 externo,
sem solver/proxy pago/repetição. Conta comum/banco privado/fila exclusiva, KernelHTTPAPI→
workerreal→serviçoRPA3021. ReservaUUID/responsável/alvo e contexto cifrado antes do desafio/
POST, mesma intenção mantida. Negativa59142062, CNPJ/nomeBrasilSalomãoeMatthesAdvocacia,
emissão03/11/2026/validade03/12/2026, escopoSEFAZ+DA/PGE; CNDcompleta=false. Horário19:52:56
escrito pela origem corresponde à captura20h52BRT; não mudar data de emissão por isso.

HTML original3971bytes/SHA256
`d9ecd6e7950c3f0c5571f5f77ecb38b3ba7c8194aa6d5a37a88a1e79afc141c4`;
PDF impresso97010bytes/SHA256
`af113bd1cb23a1a1f584b0bbd0915d0a4507e24e87b1ceed67b4ec64c189f7b0`.
RPA15,236s; umPOST comprovado, arquivos preservados. APIinicial615: o leitor nativo gerou
1326caracteres, mas não reconheceu título/CNPJ/datas/escopo. PDFderivado doRPA estava íntegro;
poppler local leu1541caracteres e todos os campos concordaram comHTML. A falha foi de
validaçãoLaravel, não de entregaSEFAZ. Sem segundoPOST para corrigir essa falha.

Correção doprovider usa segunda leitura dos mesmos bytes quando primeira não permite conferir;
aceita somente concordância decontrole/identidade/datas/escopo comHTML. Recuperação21:44:27
BRT pelo endpointinterno de arquivos, mesmo protocolo9900000000002/responsável9910000000001.
StatusAPI200, PDF200/HTML200 idênticos aos hashes acima; outra conta404 nos três endpoints.
ReplayLaravel seguinte semRPA, jobs0/ledgerintocado/tokensrevogados, semnova emissão/OCR/
relação com sessãoSP. O piloto permanece privado, nãoadmissão públicaHTTPS.

HTML arquivado comooriginal; PDFidentificado comoimpressãoderivada noJSON eheaderdownload.
Trilha de recuperaçãolocal difere da recuperação realMS naorigem. NovaversãoAM implantada
apenas no serviço isolado, sem tocarperfis humanos. Gasto externo realR$0.

Equivalência: acervoInfoSimples tem umevento200/umresultadoAM e PDF90911bytes associado,
SHA256`e87a1698eecc9683d713733692c63d91e4cfb5abfbc5fbd24523a46fd7a500e7`.
Texto histórico passou no mesmo parser deCNPJ/datas/negativaSEFAZ+DA/PGE; rota oficial do
slug público também coincide. Nenhumachamada paga para descoberta. Limite: família negativa,
semoutrosdesfechos/CPF/CGF/completa.20pedidoslocais alternados validaramserial1/isolamento/
duplicatas; não são20emissões ou prova de vazão sustentada. Gates fechados/abertura conjunta.
Provas privadas:`assets-privados/sefaz-estaduais-am-api-sp-diagnostico-20261103/am/`.

Conferência21h55: atualizaçãoAM inicialmente conflitou comNode antigo deixado pelo cliente
dockerexec parado; tentativas do supervisor falharam antes de servir/emitir. Diagnóstico
e parada porPID/ticks/argv/ociosidade corrigidos emExecStop, somenteAM. Release finald25ef0e88e39524b
respondeu200, reinício controlado trocouPID434624→434710, mesmoshashesHTML/PDF recuperados
localmente antes/depois, outroresponsável recusado. ZeroOCR/POSTemissor/redeSEFAZ. Não contar
inicializações comoemissões/capacidade. SupervisorNRestarts0 após correção, processoativo
separado da prova funcional20h52. Ledger de21h44 e arquivos anteriores permanecem intactos.

## 03/11,22h40 — consolidação sem novo ato

Escopo concluído: dois CNPJs negativos, original HTML/PDF derivado, equivalência negativa e recuperação API privada; sem repetir emissão. Capacidade/outros desfechos e abertura conjunta pendentes. Gates fechados.

- 09/12/2026, ~09h — Emissão pelo caminho completo (provider com `pedido_id` e `responsavel_api_id`
  como o job injeta, CNPJ da casa), release `16d4fcf8b59bb709`: negativa em 19 s, válida até
  08/01/2027, PDF arquivado pelo responsável. R$ 0.


## Diagnóstico do lote 1528 em 15/12/2026

Em 10/12, as três execuções entre 14:18:59 e 14:19:27 BRT terminaram em 11,754 s,
6,908 s e 8,714 s. As três reservas tinham apenas `reserva.json`. Na release
`16d4fcf8b59bb709`, isso situa as falhas antes do registro do desafio.

Sonda GET no nó CJF, Chrome 153 em contexto descartável de navegador já ativo. Entrada e
iframe `/GAE/html/recaptcha-script.html` retornaram 200. Os campos `nrDocumento`, `csCompleto`,
`g-recaptcha-response` e `botaoEmitir` estavam presentes. O CAPTCHA cumpriu o predicado
da release, com um cliente e iframe de título `reCAPTCHA`. Nenhum preenchimento, clique,
requisição não GET/HEAD ou emissão na origem. Gasto externo R$ 0.

O JavaScript servido aplica `mask()` à classe `.mascara-cpfcnpj` e usa o ID `#nrDocumento`
em `removerMascara()`. O plugin jQuery Mask 1.14.11 guarda o observador pelo seletor com
intervalo de 300 ms. A reprodução offline em DOM emulado usou os scripts públicos e fez
o observador disparar depois do quinto dígito. Ele transformou `12345` em `123.45` com o
cursor ainda na posição 5. O valor final ficou `12.346.700/0901-85` para a entrada fictícia
`12345678000190`. Cancelar a observação pela classe manteve os 14 dígitos na ordem.
A corrida reproduz a saída antes do desafio. O journal de 10/12 não registrou o código
individual de cada execução.

A regressão e o teste de log falharam no código anterior à correção. Após corrigir,
42 testes Node e 8 testes Pest do AM passaram. Prova real com CNPJ da casa pendente
de release e OK do Felipe.

## 15/12/2026, 02h54 BRT | Prova real da correção do PR #426

Release `666223ed-ccc15ce01069`, montada da main em `666223ed23c44169e88733b92b3da0d6a87d0df4`.
Manifesto de 399 arquivos com SHA256
`ccc15ce0106961f8fae4aa135fac6cf9275122b206be3c1310b89bac402b4563`.
A unit `oficialdata-sefaz-am.service` respondeu HTTP 200 no `/estado`, porta 3021, com essa revisão.

Felipe autorizou uma emissão para o CNPJ da casa `63112970000107`. Com carga de um
minuto em 5,85, o smoke chamou a fonte `cnd_estadual` de UF AM pelo
`CaminhoDiretoResolver` e pelo provider `sefaz_am_certidao` no Laravel de produção.
Intenção `532db64d-d45b-4c9c-9c88-1eab90b9b386`, vinculada ao responsável da casa.
O atendente registrou um POST emissor. O journal mostrou uma execução iniciada e encerrada,
sem `SEFAZ_AM_FALHA`. Tempo de 15,704 s no Laravel e 15,373 s no RPA. Custo externo R$ 0.

**Negativa nº 59646860**, emitida em 15/12/2026 e válida até 14/01/2027, com CNPJ,
número, datas e escopo SEFAZ-AM e dívida ativa estadual/PGE conferidos no HTML e no PDF.
Os hashes dos arquivos privados arquivados no Laravel coincidiram com os do RPA.

- HTML oficial `original.html`, 3.958 bytes, SHA256
  `bbf31edee1841f6e1c4aaca07924e55862c04300bd44332d8b0784b24343a54a`.
- PDF de impressão derivada `impressao.pdf`, 96.899 bytes, SHA256
  `52e76a2605db4ebdf946c43c8e9b9ea20c0485707e766f7784ab3b5b9147c61b`.

## Validação offline da retentativa em 17/12/2026

O teste da rota local simulou falha no acionamento do desafio antes de qualquer
POST. Um callback tardio foi bloqueado e as duas reservas foram liberadas.
A segunda chamada com o mesmo pedido chegou ao POST simulado e falhou em seguida.
O marcador de envio permaneceu e a terceira chamada foi recusada. Os testes
Laravel confirmaram `retry` sem cobrança e a distinção entre zero POSTs e ato
a conferir. A validação usou somente fixtures e transportes simulados.
