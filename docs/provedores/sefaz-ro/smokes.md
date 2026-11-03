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
