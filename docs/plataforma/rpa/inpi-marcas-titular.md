---
status: pendente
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

As colunas são as mesmas do `processos[]` da revenda. ⚠️ O mesmo CNPJ pode ter **mais de um
titular** (grafias: "PETROBRAS" e "PETROBRÁS") — a revenda escolhe um ou soma? A medir contra um
retorno pago já arquivado antes de decidir; o `processos_total` do provider tem de somar os titulares
ou declarar o corte. ISO-8859-1.

## Caminho B — dados abertos do INPI (base própria)

`dadosabertos.inpi.gov.br/index/marcas/` publica CSVs atualizados **semanalmente** (26/09/2026):
`MARCAS_DEPOSITANTES.csv` (850 MB) tem `numero_inpi, nome, cnpj_cpf_titular, tipo_pfpj_titular`,
e `MARCAS_DADOS_BIBLIOGRAFICOS.csv` (935 MB) tem `elemento_nominativo, descricao_situacao,
data_deposito, data_concessao, data_vigencia`. Classes em `MARCAS_CLASSIFICACOES_NICE.csv` (3,8 GB).

🔴 **PF vem mascarado**: amostra de 25 mil linhas — PJ `99999999999999` (CNPJ inteiro, 18.278), PF
`****999****` (só 3 dígitos do meio, 4.943). A base serve **só PJ**. Mesmo desenho da dívida
ativa PGFN carregada no banco `rfb` (`PgfnDevedoresFonte`), com a mesma cautela de índice.

## Recomendação

Caminho A para PF e PJ agora (provider HTTP, `price = 0.0`, sem nó). Caminho B fica como
evolução para PJ se o pePI der cadência/instabilidade — não construir os dois de uma vez.

## Em aberto

- Termos de uso do pePI não lidos; limite de cadência não medido.
- Resposta do pePI para documento sem marca (texto exato para mapear o `612`).
- Paginação: a revenda aceita `pagina`; no pePI a navegação de páginas precisa ser mapeada.
