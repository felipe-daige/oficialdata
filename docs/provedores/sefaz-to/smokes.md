---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-to, cnd-estadual]
---

# TO: ledger de emissões

## 10/12/2026, 06h50: negativa PJ no CNPJ da casa

Robô `src/sefaz-to/certidao.mjs` rodado à mão (sessão de 10/12, antes de existir unidade de serviço).
CNPJ 63.112.970/0001-07: **Certidão Negativa de Débito, Pessoa Jurídica, nº 8802095**, "Não consta débito
inscrito em dívida ativa", emitida via internet em 10/12/2026 às 06h50m41s, validade de 30 dias. Custo: um
token do reCAPTCHA v2 (US$ 0,0155). O PDF é a fixture `tests/Fixtures/SefazTo/negativa-pj.pdf`.

O registro foi escrito em 14/12/2026, a partir do PDF, ao recuperar o trabalho que ficou sem commit; a
sessão original não deixou anotação de tempo por etapa.

## 14/12/2026, 16h49: unidade nova, PDF perdido na impressão (sem cobrança)

Release `a8fec167-ec5616932ac4` no `rpa-cjf`, unidade `oficialdata-sefaz-to` (porta 3030), chamada pelo
`SefazToCertidaoProvider` num tinker com a `base_url` só naquele processo (clientes seguiam na revenda).
CNPJ da casa, pedido `4940cca5-7ea8-4807-907b-69ec6b5aa9b3`, responsável 1.

| Etapa | Resultado |
|---|---|
| formulário e sitekey | conferidos |
| token reCAPTCHA v2 (2Captcha) | `TOKEN_PRONTO`, US$ 0,0155 |
| "Confirmar" | enviado 16h50m47s, chegou a `hecwbimp` |
| impressão | `Protocol error (Target.attachToTarget): Session with given id not found` ao abrir a sessão CDP |

Desfecho: `retry`, R$ 0 ao cliente, 84 s. A certidão provavelmente foi emitida na origem, mas o PDF não foi
capturado. Causa: a sessão CDP era aberta depois do POST do "Confirmar". Navegar de novo pelo formulário sem
enviar (experimento grátis, mesma release) não reproduz o erro, e a sessão aberta antes do `goto` sobrevive à
navegação. Correção: sessão aberta no início, como em AM, AL, SC e CE, com teste de regressão.

## 14/12/2026, 16h55: negativa nº 8817410 pela unidade, depois da correção

Release `d9c1b248-d042db642ad6` (PR #405, sessão CDP aberta antes de navegar), mesmo caminho do Laravel
(provider num tinker, `base_url` só no processo). CNPJ da casa, pedido `11c96f31-41df-49ca-a609-24591e4825c6`.
**Negativa nº 8817410**, validador 01554244104253087679896887580578, emitida na origem em 14/12/2026 às
16h56m24s, validade até 13/01/2027, identidade do PDF conferida, arquivada em `comprovantes/1/2026/12/`.
76 s de ponta a ponta, um token de US$ 0,0155, R$ 0 de cobrança (chamada fora de lote). Em seguida o
`RPA_SEFAZ_TO_BASE_URL` entrou no `.env` e o resolver passou a escolher a fonte própria para alvo de TO.

## 21/12/2026 · Diagnóstico dos pedidos de 16/12

Na release `d9c1b248-d042db642ad6`, o pedido `6ba736dd` gravou o original às 20h05min21s
de São Paulo. O pedido seguinte, `aeb1ab01`, de outro alvo, registrou o envio às 20h06min19s
e a recusa às 20h07min10s. A recusa informa `IMPRIMIR`, clique e zero bytes. O journal
registrou só início e fim. Não há status, erro de leitura ou destino da impressão nesse ato.

A sonda preservada de 10/12 observava novas abas. Registrou POST em `hecwbimp` e GET em
`arecrpcnd`, ambos HTTP 200, PDF na página original e nenhuma nova aba. O
[script de impressão](https://www.sefaz.to.gov.br/cnd/static/hecwbimp.js) delega `IMPCND`
ao servidor. A [biblioteca GeneXus](https://www.sefaz.to.gov.br/cnd/static/gxgral.js) admite
redirecionamento e popup. Não há prova de qual comando ou status voltou em 16/12.
Conferência de arquivos, journal e scripts públicos, sem Chrome, emissão ou gasto adicional.

## 21/12/2026 · Publicação do registro de falhas

No CJF, `oficialdata-sefaz-to` passou de `d9c1b248-d042db642ad6` para
`90e7e043-d7759f755325` (PR #677). Manifesto de 410 arquivos conferido e 17 testes
locais aprovados. GET autenticado de `/estado` na porta 3030 devolveu HTTP 200 e a
nova revisão. PID renovado, início confirmado no journal sem erro ou reinício automático.
Quatro pastas de atos antes e depois. Sem abrir navegador ou emitir. A verificação
comprova a partida do serviço e não esclarece a impressão de 16/12.
