---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, sefaz-pi, cnd-estadual, smokes]
---

# SEFAZ-PI: medições da CND estadual

[Contrato](README.md) · [Catálogo operacional](catalogo-operacional.md)

| Data (BRT) | Alvo e operação | Resposta e tempo | Custo |
|---|---|---|---|
| 10/12/2026, cerca de 06h45 | CNPJ da casa, POST de solicitação SIAT | HTTP 201 `{"id":2600010035024812,"cdCorrelativo":2600010235024804,"arquivo":null}`. PDF registra 06:48:04 | Um token; valor da tarefa não consta na evidência desta rodada |
| 15/12/2026, 02h29 e 02h30 | CNPJ da casa, filtro sem ID e com ID 2600010035024812 | Dois HTTP 200 idênticos, em 202 ms e 391 ms, com captchas em 47,5 s e 42,5 s. Uma CND `APROVADA`, `NEGATIVA`, `AUTOMÁTICA`, solicitação e emissão em 10/12/2026 06:48:04, validade 08/02/2027, com link. Download de 1.394.685 bytes | US$ 0,0310, cerca de R$ 0,18 pela PTAX de 14/12 |
| 15/12/2026, fase 2 | CNPJ da casa, único POST pelo módulo da worktree no nó CJF | HTTP 409 `{"status":"CONFLICT","message":"Existe uma solicitação aprovada e não vencida para este CPF/CNPJ"}`. Captcha em 6,095 s, POST em 209 ms e total de 22,894 s. A certidão continuou vigente e o SIAT não gerou novo pedido | US$ 0,0155, cerca de R$ 0,09 pela PTAX de 14/12 |

A fase 2 tratou o conflito observado com o filtro sem ID e verificou em teste a seleção
da CND vigente mais recente, sem um segundo POST real. O filtro sem ID já havia sido
medido com a mesma certidão na fase 1.

O PDF da fase 1 é a fixture `tests/Fixtures/SefazPi/negativa.pdf`, certidão nº
`2600010235024804`, autenticação `629181CE-4E22-4306-BDC7-FF19F47DE3E1`. O texto
impresso inclui os CNPJs da casa e da SEFAZ. A tela de validação pede `documento` e
`codigo` e foi conferida sem comprar captcha. O campo gratuito `possuiAprovada`
havia retornado falso e não representa a aprovação observada no filtro.

## 15/12/2026: emissão real pelo provider e abertura

| Hora (SP) | Alvo | Resultado |
|---|---|---|
| 03:20 | CNPJ da casa | SUCESSO, 155 s: POST 409 "solicitação aprovada e não vencida". O robô entregou a vigente nº 2600010235024804, autenticação `629181CE-4E22-4306-BDC7-FF19F47DE3E1`, válida até 08/02/2027, com `reemissao_vigente=true`. |
| 03:23 | CPF do dono | SUCESSO, 154 s: pedido novo 2600010035231184, negativa AUTOMÁTICA nº 2600010235231176, autenticação `C59666C1-CE69-42C4-8D59-8C24EF4AF2E5`, emitida em 15/12 às 03:23:53 e válida até 13/02/2027. |

As duas operações rodaram em produção no release `dcf9c893207c86f3`, unit
`oficialdata-sefaz-pi` (`rpa-cjf:3032`), com `RPA_SEFAZ_PI_BASE_URL` configurada no `.env`.
Cada operação usou dois tokens de captcha, cerca de US$ 0,031.

O livro `autonomo-livro.jsonl` reserva US$ 0,06 por pedido e não concilia o gasto real.
Com o teto de US$ 3 por mês, o robô para em cerca de 50 pedidos.
