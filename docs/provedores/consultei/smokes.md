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

## Plano do 1º smoke (aguarda doc da API, saldo e o "ok" do Felipe)

Pergunta: a busca de veículos por CPF/CNPJ (código 1027, R$ 25,20) acha veículo onde a Sollos #139
voltou vazia, e traz algo além da base anual da Direct Data (dono atual, data do retrato)?

1. **Uma chamada só**, no CPF do dono: tem veículos conhecidos no acervo (Direct Data, 27/08/2026)
   e foi um dos alvos vazios da Sollos em 07/10/2026. Dá comparação direta com as duas.
2. Medir: formato (JSON), campos por veículo (placa, RENAVAM, chassi, modelo, ano, UF, data), se
   traz data da base, tempo de resposta, síncrono ou assíncrono, valor debitado no extrato.
3. Só com o resultado do passo 1 decidir se vale testar o "nada consta" (CNPJ da casa) para saber
   se resposta vazia também cobra.

## Ledger

| Data | Consulta (código) | Alvo | HTTP / status | Tempo | Custo | Fato observado | Dump |
|---|---|---|---|---|---|---|---|
