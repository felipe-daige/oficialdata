---
status: em-andamento
atualizado: 2026-12-14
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
