---
status: concluido
atualizado: 2026-10-07
owner: Felipe
tags: [provedor, sollos, catalogo, preco]
---

> **Contrato técnico (auth, execução, códigos): [`README.md`](README.md).** Este arquivo é material
> de VENDA: serve para *localizar* a consulta e saber o **preço**. Não tem campo de resposta.
> **Nunca inferir contrato daqui.**

# Sollos Consultas — tabela de preços ("Tabela Oficial Data Crédito")

Transcrita em 2026-10-07 do PDF recebido da Sollos (gerado em **26/08/2026, 14:15**, 64 consultas,
5 categorias). O original está em `lista-consultas-parceiros/TABELA OFICIAL DATA CRÉDITO.pdf`; o
`.md` irmão naquele diretório é OCR com erros e sem a maioria dos preços — os valores abaixo foram
conferidos no PDF.

⚠️ O `#` é o número que a tabela mostra ao lado de cada consulta. **Hipótese não confirmada:** que
seja o `id` de `POST /consultas/executar/{id}`. Confirmar em `GET /consultas` (grátis) antes de
qualquer chamada paga.

Decisão de 2026-10-07 (Felipe): **Sollos substitui a Consultei** como fornecedor de crédito,
cadastral licenciado e veículos para os relatórios. A proposta da Consultei fica arquivada.

## Cadastral (4)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 139 | Localiza Bens Móveis — bens do CPF/CNPJ em nível nacional | PF/PJ | R$ 4,90 |
| 118 | Quod Cadastral PF | PF | R$ 0,59 |
| 127 | Antecedentes Criminais | PF | R$ 0,80 |
| 119 | Quod Cadastral PJ | PJ | R$ 0,79 |

## Compliance (6)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 81 | Consulta de Celular | — | R$ 0,12 |
| 82 | Busca Nome Avançado | — | R$ 0,15 |
| 83 | Classe Econômica e Renda PF | PF | R$ 0,12 |
| 56 | Classe Econômica + Renda PF | PF | R$ 0,15 |
| 80 | Localiza + Contatos + Sócios CPF (síntese completa + sócios) | PF | R$ 0,15 |
| 79 | Localiza + Contatos + Sócios CNPJ (síntese completa + sócios) | PJ | R$ 0,12 |

## Crédito — PF (20)

| # | Consulta | Preço |
|---|---|---:|
| 52 | Dívida Ativa CADIN Nacional PF | R$ 0,19 |
| 55 | CCF PF | R$ 0,20 |
| 41 | SCPC Básico PF (SCPC Net) | R$ 0,20 |
| 39 | Protesto Nacional Provedor 01 PF | R$ 0,28 |
| 142 | Protesto Nacional New PF | R$ 0,49 |
| 32 | Consulta Quod PF | R$ 0,69 |
| 53 | Protesto Nacional + Informações PF | R$ 0,79 |
| 35 | Protesto Nacional Provedor 02 PF | R$ 0,79 |
| 49 | SCPC Net + Protesto + Score PF | R$ 0,89 |
| 77 | Boa Vista + Quod + Ações PF | R$ 1,25 |
| 50 | Acerta Essencial Positivo PF | R$ 1,29 |
| 54 | Rating Avançado + Restrições PF | R$ 1,75 |
| 85 | Motor de Crédito + Restritivo + Classificação Rating + Score PF | R$ 2,49 |
| 128 | Max Brasil Premium PF | R$ 4,90 |
| 42 | Crednet PF | R$ 5,49 |
| 135 | Serasa Ultra PF | R$ 5,49 |
| 115 | SPC + Serasa PF | R$ 5,49 |
| 109 | Crednet + Protesto PF Provedor 2 | R$ 5,90 |
| 138 | Serasa Contingência PF (quando as mais baratas estão indisponíveis) | R$ 8,90 |
| 125 | Raio-X Rating Premium PF | R$ 15,90 |

## Crédito — PJ (20)

| # | Consulta | Preço |
|---|---|---:|
| 59 | Dívida Ativa CADIN Nacional PJ | R$ 0,19 |
| 62 | CCF PJ | R$ 0,20 |
| 40 | Protesto Nacional Provedor 01 PJ | R$ 0,28 |
| 60 | Protesto Nacional + Informações PJ | R$ 0,79 |
| 143 | Protesto Nacional New PJ | R$ 0,79 |
| 36 | Protesto Nacional Provedor 02 PJ | R$ 0,79 |
| 34 | Quod Restritivo PJ | R$ 0,89 |
| 58 | SCPC Net + Protesto PJ | R$ 0,89 |
| 88 | Define Risco Positivo + Score PJ | R$ 1,29 |
| 78 | Boa Vista + Quod + Ações PJ — **INATIVA** na tabela | R$ 1,75 |
| 61 | Rating Avançado + Restrições PJ | R$ 1,75 |
| 57 | Define Limite Premium + Restrições dos Sócios PJ | R$ 2,49 |
| 84 | Motor de Crédito + Restritivo + Classificação Rating + Score PJ | R$ 2,49 |
| 136 | Serasa Ultra PJ | R$ 4,90 |
| 86 | Crednet + Protesto PJ Provedor 2 | R$ 5,49 |
| 116 | SPC + Serasa PJ | R$ 5,49 |
| 43 | Crednet PJ | R$ 5,90 |
| 129 | Max Brasil Premium PJ | R$ 5,90 |
| 124 | Raio-X Empresarial Rating Avançado | R$ 9,90 |
| 126 | Raio-X Empresarial Rating Premium | R$ 15,90 |

## Judicial (6)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 103 | Processos Judiciais Básico PF — nível nacional | PF | R$ 0,50 |
| 20 | Processos Judiciais Avançado PF | PF | R$ 0,80 |
| 19 | Processos Judiciais Completo PF | PF | R$ 1,40 |
| 104 | Processos Judiciais Básico PJ — nível nacional | PJ | R$ 0,50 |
| 21 | Processos Judiciais Avançado PJ | PJ | R$ 0,80 |
| 22 | Processos Judiciais Completo PJ — bases públicas ampliadas | PJ | R$ 1,40 |

## SCR — Banco Central (8)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 130 | SCR Bacen Credenciado PF | PF | R$ 1,75 |
| 9 | SCR Bacen PF | PF | R$ 1,75 |
| 16 | SCR Bacen Provedor 2 PF | PF | R$ 1,75 |
| 75 | SCR PF Auto 1 | PF | R$ 1,75 |
| 131 | SCR Bacen Credenciado PJ | PJ | R$ 1,75 |
| 10 | SCR Bacen PJ | PJ | R$ 1,75 |
| 17 | SCR Bacen Provedor 2 PJ | PJ | R$ 1,75 |
| 26 | SCR PJ Auto 1 | PJ | R$ 1,75 |

## Para que serve cada uma no produto (avaliação de 2026-10-07)

| Prioridade | Consultas | Lacuna que fecha |
|---|---|---|
| 1 | Protesto Nacional Provedor 01 (#39/#40) | protesto no R1, Inquilino e R2 (IEPTB pausada, Cenprot SP não liberada) |
| 2 | CADIN Nacional (#52/#59) | dívidas no R1 |
| 3 | Quod Cadastral PF (#118) | identificação licenciada no lugar da Skynet |
| 4 | Localiza Bens Móveis (#139) | veículos no R3 |
| 5 | Processos Judiciais Básico (#103/#104) | processos nas UFs sem tribunal online (como base agregada, não tribunal) |
| 6 | CCF, Classe Econômica e Renda, SCPC+Protesto+Score, Define Risco+Score, SCR | Completo do R1 |
| não agora | Antecedentes Criminais (#127) | dado sensível; exige base legal + DPIA (mesmo motivo de `antecedentes_pf` estar desligada) |
| não agora | Celular, Busca Nome, Localiza+Contatos+Sócios | mesmo papel e risco de origem da Skynet; só atrás de `fontes_liberacao_por_conta` |
