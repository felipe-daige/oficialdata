---
status: em-andamento
atualizado: 2026-09-22
owner: OficialData
tags: [provedor, tjgo, smokes]
---

# Evidência operacional — Projudi TJGO

Ledger append-only. Nenhuma cobrança de saldo em nenhum smoke (comando não persiste, não fatura
o cliente — o custo abaixo é o que a OficialData pagou ao CapSolver).

## 2026-09-22 — Achado do caminho público (sondagem, sem captcha)

`GET projudi.tjgo.jus.br/` (200, 110.414 bytes, bate com o censo de 2026-09-02) tem 3 forms de
login E um link solto `./BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24` ("Pública
processual", título "Consultar Processos de 1º e 2º grau"). `GET` desse link: 200, 35.689 bytes,
formulário com `CpfCnpjParte`/`NomeParte`/`ProcessoNumero` e Turnstile
(`sitekey: "0x4AAAAAABeYdOewv6AT0dzB"`). R$ 0 — só GET.

## 2026-09-22 — 1ª consulta real: Banco do Brasil (script de sondagem, fora da classe final)

Alvo `00000000000191`. Turnstile resolvido via `CapSolver::resolverTurnstile()` pela saída
residencial — **de primeira**, sem "Captcha inválida". POST devolveu `Consulta Todos Processos`,
15 processos na tabela, paginação até "Última" = página 1945 (15/página). Primeiro registro:
`5119738-92.2012.8.09.0051`, Polo Passivo `BANCO DO BRASIL S/A - AGENCIA Nº 1610-1`, Polo Ativo
`MUNICIPIO DE GOIANIA`, distribuição `10/09/2012 00:00:00`. HTML salvo como fixture
(`tests/Fixtures/Consultas/tjgo_projudi_bb.html`). Custo: 1 Turnstile (~R$ 0,03).

## 2026-09-22 — 2ª consulta real: CNPJ-teste sem processo (empty state)

Alvo `11222333000181` (CNPJ de teste, checksum válido, nenhuma entidade real). POST devolveu
`var mensagemErro = 'Nenhum Processo foi localizado.';` — sem tabela, sem erro de captcha. Fixture:
`tests/Fixtures/Consultas/tjgo_projudi_vazio.html`. Custo: 1 Turnstile (~R$ 0,03).

## 2026-09-22 — 3ª consulta real: pela classe final, busca por NÚMERO — resposta inesperada

`php artisan projudi:smoke-tjgo --processo=5271584-25.2013.8.09.0051` (um dos processos achados na
2ª consulta). `ProcessoNumero` enviado como dígitos puros (mesmo padrão do CPF/CNPJ). Resultado:
`status=retry`, "Resposta inesperada do TJGO (nem relação, nem 'nada consta')" — nem tabela nem a
mensagem de vazio. **Não remedido com outro formato** (com máscara) por custo — gap aberto em
[README §Gaps](README.md#gaps). Custo: 1 Turnstile (~R$ 0,03), sem entrega.

## 2026-09-22 — 4ª consulta real: pela classe final, busca por CPF/CNPJ — sucesso, pipeline completo

`php artisan projudi:smoke-tjgo 00000000000191`, agora pela classe de produção
(`ProjudiTjgoProvider` → `ProjudiTjgoResultadoParser` → `TjgoProjudiProcessosFonte`), não mais o
script de sondagem. `status=sucesso`, 15 processos, `tem_mais_paginas=true`, mesmos 5 primeiros
registros da 1ª consulta (mesma sessão de dados da origem). Confirma a classe real, não só o
script descartável. Custo: 1 Turnstile (~R$ 0,03).

**Total gasto nesta rodada: 4 tokens Turnstile, ~R$ 0,12.**
