---
status: em-andamento
atualizado: 2026-11-21
owner: OficialData
tags: [provedor, tjpr, eproc, smokes]
---

# TJPR eproc — ledger (append-only)

## 2026-11-21 — descoberta, smoke pago e ligação (só CNPJ)

Pedido do Felipe: fonte própria para tirar o TJPR da dependência do PDPJ. Verba autorizada: até R$ 0,20 em
captcha. Recon a R$ 0 registrada também em [scmpp-smokes](scmpp-smokes.md#2026-11-21--o-tjpr-tem-eproc-com-consulta-pública-aberta).

| Medição | Resultado |
|---|---|
| Controle Estado do PR, 1º grau | `sucesso`, **1.000** processos (no teto), 6–7 s |
| Controle Estado do PR, 2º grau | `sucesso`, **85** processos |
| Nosso CNPJ, 2º grau | `nao_encontrado` ("Nenhum registro encontrado" legível) |
| Nosso CNPJ, 1º grau | 1ª tentativa: captcha incorreto → `retry` (nunca nada consta); 2ª: `nao_encontrado` |
| Fichas (2º grau, 3 abertas) | trilha completa (5, 37 e 4 eventos), polos rotulados, documentos mascarados |
| CPF em laço fechado | **não fechou**: 1.085 números do eproc × ~800 linhas do PDPJ do mesmo controle = 0 em comum (CNJ caiu com `503` na página 9) |
| Pela config de produção, depois de ligar | 2º grau `sucesso`, 85 |

Gasto: 11 captchas (~R$ 0,165 pelo custo declarado de R$ 0,015). Ligado: `tjpr_eproc_{primeiro,segundo}_grau`
em `fontes_publicas_liberadas`, prova da varredura `pessoas: ['PJ']`. Busca nacional por CNPJ: 101 → 103
pesquisas; por CPF, 91 (sem mudança).

## 2026-11-21 (tarde) — CPF em laço fechado nos dois graus e prefixo do sequencial

Pedido do Felipe ("vamos fechar o CPF TJPR"). Método do TJAC, com uma troca: o DJEN publica processo do eproc
com link do Projudi, então o alvo saiu da **própria relação do eproc** (controle Estado do PR, colunas autor/réu),
não do host do `link`. Nome raro de parte PF → CPF pela `busca_cpf_por_nome` (Skynet, plano mensal; 4 nomes,
4 respostas com um CPF só) → busca pelo CPF no eproc. Nome e CPF ficam em
`assets-privados/varredura-pf-20261121/`; aqui só os CNJ, que são públicos.

| Medição | Resultado |
|---|---|
| Relação do controle (1º 1.000, 2º 85) | **1.085 de 1.085 números com sequencial `60…`** (`6000011-95.2026.8.16.0000`) — o prefixo do eproc TJPR |
| CPF, 2º grau (parte de `6000011-95.2026.8.16.0000`) | `sucesso`, **1 auto, o mesmo**, 5,8 s |
| CPF, 1º grau (parte de `6000174-73.2026.8.16.0130` e `6000350-30.2026.8.16.0105`) | `sucesso`, **2 autos, os dois esperados**, 5,8 s |

Gasto: 6 captchas (~R$ 0,09): 2 da relação perdidos por gravar fora do volume do container e repetidos, 2 da
relação, 2 da busca por CPF. Ligado: prova da varredura `pessoas: ['PF', 'PJ']` nas duas chaves. Busca nacional
por CPF: 91 → **93** pesquisas (CNPJ 103, 62 tribunais). Workers reciclados com PID novo.

## 2026-11-22: reprova da API `processos-tjpr-segundo-grau` (OK do Felipe)

Controle Estado do PR (`76416940000128`), 2º grau: `sucesso`, **85** processos (`6000011-95.2026.8.16.0000`), o
mesmo número de 21/11. O vazio do CNPJ da casa já estava provado em 21/11. API aberta; as 4 empresas da prova
anterior (Petrobras, Vale, BB, Caixa) simplesmente não litigam no 2º grau eproc. Gasto: 1 captcha (~R$ 0,015).
