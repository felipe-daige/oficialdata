---
status: pendente
atualizado: 2026-12-09
owner: Felipe
tags: [provedor, consultei, smoke, ledger]
---

# Smokes pagos: Consultei

Ledger **append-only** do que já foi provado com dinheiro. Linha nova ao fim, nunca reescrever
linha antiga: impede pagar duas vezes pela mesma pergunta.

Não guardar aqui resposta bruta, CPF, nome, endereço ou telefone de alvo. O JSON cru vai para
`assets-privados/smokes/consultei-<consulta>-<data>/`; aqui sobe só o **fato observado**.

## Chamadas grátis já feitas (2026-12-09, R$ 0)

- `financeiro/service.aspx` Operacao 1 (saldo) com a chave de produção: `CODIGO 1`, conta Aivra
  (CNPJ da casa), saldo R$ 0,00, 0,8 s.
- `homologa.aspx` nas 56 consultas com degustação, chave pública da doc: todas `CODIGO 1`. Dumps em
  `assets-privados/smokes/consultei-homologacao-20261209/respostas/`; estrutura em `respostas.md`.

## Plano do 1º smoke (arquivado: decisão de 2026-12-09 foi não usar)

Pergunta: a busca de veículos por CPF/CNPJ (código 1027, R$ 25,20) acha veículo onde a Sollos #139
voltou vazia, e traz algo além da base anual da Direct Data (dono atual, data do retrato)?

1. **Uma chamada só**, no CPF do dono: tem veículos conhecidos no acervo (Direct Data, 27/08/2026)
   e foi um dos alvos vazios da Sollos em 07/10/2026. Dá comparação direta com as duas.
2. Saldo (grátis) antes e depois: é a única forma de saber o valor cobrado pela API, que a doc não
   publica. Medir também: quantos veículos, se UF/município/situação vêm preenchidos (vieram vazios na
   degustação), se há data da base, tempo de resposta.
3. Só com o resultado do passo 1 decidir se vale testar o "nada consta" (CNPJ da casa) para saber
   se resposta vazia também cobra.

## Ledger

| Data | Consulta (código) | Alvo | HTTP / status | Tempo | Custo | Fato observado | Dump |
|---|---|---|---|---|---|---|---|
