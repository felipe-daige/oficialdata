---
status: em-andamento
atualizado: 2026-11-02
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
