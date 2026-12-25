---
status: em-andamento
atualizado: 2026-12-25
owner: Felipe
tags: [produtos, relatorios, imovel-rural, garantia, ficha-do-imovel]
---

# A garantia rural está limpa?

O modo `garantia` reúne a matrícula, as cédulas disponíveis e os impedimentos pesquisados no imóvel que vai servir de garantia.

## Estado atual

- [x] Composição, orçamento, pedido, acompanhamento e PDF na OficialData.
- [ ] Integrar e homologar a consulta de CPR da AppConsultaAI com um smoke pago autorizado pelo Felipe.
- [ ] Definir o preço e integrar a vitrine, o pedido e o resultado na Ficha do Imóvel.

## Fluxo e semáforo

Informe a matrícula, o cartório, o município, a UF, o CAR e os proprietários. O CCIR é opcional e usa o código do imóvel no Incra e a sede. A consulta ao SNCR usa o primeiro proprietário informado. O relatório consulta também o mapa do CAR, a lista de trabalho escravo e os dados ambientais por documento. A pesquisa de CPR por CPF ou CNPJ entra quando a fonte estiver registrada.

Uma CPR em aberto com o mesmo CAR ou com a mesma matrícula no mesmo cartório acende vermelho. Uma CPR em aberto sem identificação do imóvel pede conferência. A pergunta fica cinza e sem agravar o semáforo enquanto a fonte estiver ausente. Uma hipoteca, alienação fiduciária ou cédula vigente na matrícula pede atenção. Penhora ou indisponibilidade acendem vermelho.

Embargo na área, terra indígena, unidade de conservação de proteção integral, trabalho escravo ou CAR cancelado acendem vermelho. Um embargo por documento sem confirmação de que atinge a área pede conferência. A pergunta do CCIR fica verde com emissão e quitação confirmadas. Matrículas diferentes citadas pelo CCIR entram na lista Antes de assinar.

O [contrato da API](../../plataforma/api/relatorios.md#arrendamento-e-garantia-rural) lista os campos, as perguntas e a liberação por conta.

## Testes

`RelatorioImovelGarantiaTest` e `RelatoriosApiTest` cobrem composição, CPR, CCIR, impedimentos, acesso, preço, idempotência, PDF e retorno da API com respostas simuladas.

## Log

- 25/12/2026 · Motor, API e PDF implementados. A lista de contas começa vazia.
