---
status: concluido
atualizado: 2026-09-30
owner: OficialData
tags: [inpi, marcas, recon, http-direto, dados-abertos, caminho-proprio]
---

# INPI — Marcas por titular (caminho próprio de `inpi_marcas_titular`)

> **Não é RPA.** Dois caminhos oficiais sem login e sem captcha. Hoje a fonte sai 100% pela
> revenda (`inpi/marcas-titular`, R$ 0,15 medido). Fase 0 feita em 2026-09-30, **R$ 0,00**.

## Caminho A — pePI (busca web), o mesmo que a revenda usa

Origem declarada pela InfoSimples: `busca.inpi.gov.br/pePI/jsp/marcas/Pesquisa_titular.jsp`.

| Passo | Pedido | Resposta |
|---|---|---|
| 1 | `GET /pePI/servlet/LoginController?action=login` | login **anônimo** (o botão "Continuar" sem usuário), cookie de sessão |
| 2 | `POST /pePI/servlet/MarcasServletController` · `cpf_cgc_numINPI=<dígitos>` · `nomeTitular=` · `registerPerPage=20` · `Action=searchNome` · `precisao=aproximacao` · `tipoPesquisa=BY_CNPJ_NOME` | lista de **titulares** que casam ("Foram encontrados 2 registros"), cada um com link `?Action=searchMarca&tipoPesquisa=BY_CNPJ_NOME&pos=N`. 6,2 s |
| 3 | `GET …?Action=searchMarca&tipoPesquisa=BY_CNPJ_NOME&pos=0` | "Foram encontrados 1022 processos… página 1 de 52", colunas **Número · Prioridade · Marca · Situação · Titular · Classe**. 0,76 s |

As colunas são as mesmas do `processos[]` da revenda; `tipo` e `registro` são ícones, e o texto
sai do `alt` ("Marca Mista", "Marca Registrada"). ISO-8859-1 limpo.

🔴 **Vários titulares, uma lista.** O CNPJ da Petrobras abre dois titulares ("PETROBRAS" e
"PETROBRÁS"), mas `pos=0` e `pos=1` devolvem a MESMA relação (1.022, mesmos números, mesma
ordem). A lista é do documento; o `pos` só escolhe o rótulo. A 1ª versão do provider somava os dois
e anunciou 2.044 — pego no smoke ao vivo, não no teste.

Medido também: casamento **exato** (CNPJ com 12 ou 13 dígitos não acha nada, diferente do SIAM);
sem titular = *"Nenhum Nome de Titular foi encontrado na sua pesquisa"*; página de 20, 40, 60, 80 ou
100; paginação por sessão (`?Action=nextPageMarca&page=N`).

## Caminho B — dados abertos do INPI (base própria)

`dadosabertos.inpi.gov.br/index/marcas/` publica CSVs atualizados **semanalmente** (26/09/2026):
`MARCAS_DEPOSITANTES.csv` (850 MB) tem `numero_inpi, nome, cnpj_cpf_titular, tipo_pfpj_titular`,
e `MARCAS_DADOS_BIBLIOGRAFICOS.csv` (935 MB) tem `elemento_nominativo, descricao_situacao,
data_deposito, data_concessao, data_vigencia`. Classes em `MARCAS_CLASSIFICACOES_NICE.csv` (3,8 GB).

🔴 **PF vem mascarado**: amostra de 25 mil linhas — PJ `99999999999999` (CNPJ inteiro, 18.278), PF
`****999****` (só 3 dígitos do meio, 4.943). A base serve **só PJ**. Mesmo desenho da dívida
ativa PGFN carregada no banco `rfb` (`PgfnDevedoresFonte`), com a mesma cautela de índice.

## Como está construído (caminho A)

- `InpiPepiProvider` (`inpi_pepi`) + `PepiParser`; troca por
  `CONSULTAS_INPI_MARCAS_TITULAR_PROVIDER=inpi_pepi` (default `infosimples`). Chave e preço da fonte
  não mudam. **Sem fallback pago.** Caminho B (dados abertos) não foi construído.
- Envelope no formato da revenda: `processos` (1ª página, 20), `processos_total`, `pagina_atual`,
  `total_paginas`, e `titulares` (os nomes). Sem titular = `code 612` → Negativa.
- `price = 0.0`, `billable = false`, `origemRespondeu = true`. Titular listado cujos processos não
  abrem = `retry`, nunca nada consta.
- A fonte ganhou `FonteSemComprovanteDaOrigem`: comprovante nosso (tabela de processos + páginas da
  origem com procedência); inerte com a revenda.
- Ao vivo pelo `app-test`: Petrobras 1.022 em 5,7 s; CEF 1.540 em 7,2 s; sem titular em ~2 s.
- Testes: `tests/Unit/Advocacia/InpiPepiProviderTest.php`, páginas reais em `tests/Fixtures/Inpi/`.

## No ar — 2026-09-30

`CONSULTAS_INPI_MARCAS_TITULAR_PROVIDER=inpi_pepi` em produção. **Lote #814** (user 1, junto de SPU
e BCB): Bradesco 1.591 processos, BB 1.260, F. D. D. nada consta; R$ 0 de provedor, nenhuma chamada
à InfoSimples, comprovante arquivado nos três. O cabeçalho do PDF ganhou rótulo ("INPI Marcas do
Titular", não "Inpi Marcas Titular") e os PDFs do lote foram regerados.

## Falta

- Termos de uso do pePI não lidos; limite de cadência não medido.
