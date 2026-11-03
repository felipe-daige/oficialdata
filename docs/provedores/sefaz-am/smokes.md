---
status: em-andamento
atualizado: 2026-11-03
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
