---
status: em-andamento
atualizado: 2027-01-01
owner: OficialData
tags: [produtos, imoveis, itbi, preco]
---

# Quanto vale (vendas do ITBI)

Preço de um apartamento pelas vendas recentes do próprio prédio. É o "Quanto vale?" da [Ficha do Imóvel](ficha-do-imovel.md), vendido só pela [API de documentos](../plataforma/api/relatorios.md) (`quanto-vale`). Não aparece no catálogo da OficialData.

## Regra

- Entrada: CEP, número do prédio e área. O CEP com o número acha o prédio sem depender da grafia da rua, que a prefeitura abrevia.
- Entram vendas inteiras de apartamento no mesmo CEP e número, nos últimos 12 meses, com área até 15% diferente.
- Valor central: mediana do preço por metro quadrado vezes a área. A faixa usa os fatores medidos em cada cidade.
- Com menos de 3 vendas parecidas não há preço. O orçamento responde `liberado: false` com o motivo, antes de qualquer cobrança.

Os parâmetros ficam em `config/vendas_itbi.php`.

## Medição de 01/01/2027

Cada venda dos últimos 120 dias de dados foi estimada só com vendas feitas pelo menos 30 dias antes dela. Os fatores da faixa vieram dos 120 dias anteriores.

| Cidade | Apartamentos com preço | Erro mediano | Erro até 20% | Dentro da faixa |
|---|---|---|---|---|
| São Paulo | 54% | 10,3% | 74% | 68% |
| Belo Horizonte | 28% | 9,3% | 80% | 66% |
| Porto Alegre | 41% | 9,7% | 77% | 71% |

Fora do prédio o erro cresce: 17% na mesma rua em São Paulo e 22% para casas. Por isso rua, bairro e casa não são vendidos.

## Origens

| Cidade | Origem | Valor | Área |
|---|---|---|---|
| São Paulo | Planilha mensal da Secretaria da Fazenda | Declarado na compra | Construída do IPTU, com parte das áreas comuns |
| Belo Horizonte | Dados abertos, um CSV por mês | Declarado na compra | Construída do IPTU |
| Porto Alegre | Dados abertos, um ZIP por ano | Avaliado pela prefeitura para o imposto | Privativa |

Rio de Janeiro publica só a média por rua. No Centro-Oeste não foi achada lista pública. Os dados não trazem comprador nem vendedor, e a unidade vendida não é guardada.

## Carga

`php artisan vendas-itbi:sync {cidade?*}`, toda terça, no banco `rfb`. Usa o ledger `lista_publica_carga` e o painel de bases locais. Cada carga cria uma tabela e só então troca a view `lista_itbi_<cidade>`. Arquivo igual não recarrega. Arquivo truncado, sem uma coluna ou mais antigo falha e deixa a base anterior no ar. A carga de São Paulo leva cerca de um minuto.

## Limites

Andar, vaga, reforma e estado do apartamento não estão nos dados. A estimativa não é laudo de avaliação. `API_RELATORIOS_QUANTO_VALE_ABERTO=false` fecha a venda sem deploy de código.

## Log

- 01/01/2027: primeira versão, com São Paulo, Belo Horizonte e Porto Alegre.
- 01/01/2027: o PDF passou a mostrar o prédio consultado e a prefeitura da cidade dele. Antes trazia o CNPJ da conta e, em toda cidade, a marca de São Paulo.
