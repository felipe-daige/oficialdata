---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, tjap, pje, smokes]
---

# TJAP — ledger de provas

[Visão geral](README.md)

Ledger append-only. Consulta pública gratuita: nenhuma chamada paga, nenhum captcha resolvido.

## 2026-11-14 — PJe 1.x por documento, egresso de produção (R$ 0,00)

Tela da consulta pública igual à do TJCE (`fPP:dpDec:documentoParte`, data de autuação), captcha
carregado e desligado (`executarReCaptcha(){ if (false) …}`). Documento sempre formatado.

| Grau | Alvo | Resultado |
|---|---|---|
| 1º grau | CNPJ `00.000.000/0001-91` (Banco do Brasil) | 30 linhas com o aviso de corte; 1º processo `0001142-91.1994.8.03.0001`; 23,3 s |
| 2º grau | CNPJ `00.000.000/0001-91` (Banco do Brasil) | 30 linhas com o aviso de corte; 4,8 s |
| 1º grau | CPF em laço fechado | processo `0001548-78.1995.8.03.0001` → CPF da parte → 3 processos, inclusive ele; 4,0 s |
| 2º grau | CPF em laço fechado | processo `0022629-34.2005.8.03.0001` → CPF da parte → 4 processos, inclusive ele; 3,2 s |

**Laço fechado de CPF:** processo tirado da relação do Banco do Brasil → ficha pública → CPF de uma
parte que não é advogado (a ficha publica o documento) → busca por esse CPF no mesmo grau devolve o
mesmo processo. CPFs não registrados aqui.

Nada consta: o CNPJ da casa (`63112970000107`) no 1º grau voltou `nao_encontrado` em 1,2 s, pelo provider.

## 2026-12-16: portal fora (R$ 0)

`pje.tjap.jus.br` respondeu `503 No server is available` (balanceador do tribunal) em 5 de 6 aberturas, nos dois
graus, entre 08:48 e 08:57. A fonte do 1º grau segue `degradado` até uma consulta entregar.

## 2026-12-20 Retomada do primeiro grau

O formulário público de `/1gconsulta` respondeu HTTP 200 por IPv4 na VPS. Às 17h57 de Brasília,
uma consulta ao CNPJ da casa pelo `PjeLegadoPortaisProvider` em
`tjap-pje/primeiro-grau` retornou `nao_encontrado` em 8,4 s. Uma busca, zero processos,
nenhum período pendente, `relacao_truncada=false` e `origemRespondeu=true`. Custo de R$ 0,00
(`billable=false`, `price=0`), sem captcha.

`FonteSaudeService::registrar` recebeu esse resultado para `tjap_pje_primeiro_grau`.
Uma segunda sessão do Laravel confirmou a transição de `degradado` para `operacional`
às 20h57min12s UTC, sob controle automático, sem pausa ou bloqueio no `FonteRegistry`.
A medição cobriu somente o 1º grau.
