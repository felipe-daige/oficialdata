---
status: pendente
atualizado: 2026-10-07
owner: Felipe
tags: [provedor, sollos, smoke, ledger]
---

# Smokes pagos — Sollos Consultas

Ledger **append-only** do que já foi provado com dinheiro. Linha nova ao fim, nunca reescrever
linha antiga: impede pagar duas vezes pela mesma pergunta.

Não guardar aqui resposta bruta, CPF, nome, endereço ou telefone de alvo. O JSON cru vai para
`assets-privados/smokes/sollos-<consulta>-<data>/`; aqui sobe só o **fato observado**.

## Próximo smoke planejado — protestos (não executado)

Objetivo: entender a resposta de protesto antes de escolher qual das quatro variantes vira fonte.

1. Passo 0 grátis (contrato §6): `GET /consultas` → ids reais das variantes de protesto.
2. **Provedor 01** (#40 PJ, R$ 0,28) com um CNPJ que certamente tem protesto (Banco do Brasil) e
   (#39 PF, R$ 0,28) com o CPF do dono da conta (provável nada consta). Mede: formato, completude
   (cartório, UF, valor, data, credor), tempo, síncrono × assíncrono, e se o nada consta é cobrado.
3. Só se o 01 vier pobre: **New** (#143/#142), **Provedor 02** (#36/#35) e **+ Informações**
   (#60/#53) no mesmo CNPJ, para comparar campo a campo. Rodada completa ≈ R$ 5.
4. Conferir o total em `/consultas/faturamento` no mesmo dia.

## Ledger

| Data | Consulta (#/id) | Alvo | HTTP / status | Tempo | Custo | Fato observado | Dump |
|---|---|---|---|---|---|---|---|
| 2026-10-07 | login + `GET /consultas` (passo 0) | — | 200 / 200 | — | R$ 0,00 | 74 consultas; `#` = `id`; `parametros` e `produtos` por consulta | `assets-privados/smokes/sollos-catalogo-20261007/consultas.json` |
