---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# DF — ledger de descoberta e homologação

## 02/11/2026,22h — GET/Chromium,sem emissão

Entrada:`https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao` respondeu200/TLS estrito.
Chromium153 real descartável no nóCJF levou4726ms,incluindo espera deliberada3,5s;
não é tempo de emissão. Contrato parcial no[README](README.md). Zero alvo/login/solver/
documento;requisições nãoGET bloqueadas. Gasto externo realR$0. Provas privadas:
`assets-privados/sefaz-estaduais-cinco-api-20261102/restantes-chromium/df.json` e`.png`.
Primeira rodada do coletor falhou por código próprio antes degravaro contrato; segunda
concluiu. Não contar isso como falha doórgão.

SPA: GET200,shell3480bytes seminputs; Chromium153 real carregou13controles,
`#documento`,rádiosAngular,`cf-turnstile-response` e validação separada em
`#validacao-numero`/`#validacao-documento`. Valores dos campos não foram lidos.
Doisforms GET na mesma rota não definem oHTTP da emissão. O coletor bloqueou8requisições
nãoGET,incluindoGetMenuPSV e verificaçõesCloudflare/analytics. A tela mostrou “Serviço
indisponível,tente mais tarde” nessa instrumentação: **não prova indisponibilidade da origem**.
O coletorHTTP resolveu caminhos incorretos dosbundles e recebeuHTML200,sem contratoJS;
oChrome é a evidência do formulário. Não inferir login obrigatório oucaptcha insolúvel.

Emissão/identidade/escopo/equivalência/fila/isolamento/dedup/recuperação/monitoramento
funcional não medidos. Nenhumgate ou fallbackpago novo.
