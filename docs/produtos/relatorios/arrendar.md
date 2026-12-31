---
status: em-andamento
atualizado: 2026-12-25
owner: Felipe
tags: [produtos, relatorios, imovel-rural, arrendamento, ficha-do-imovel]
---

# Posso arrendar?

O modo `arrendar` ajuda quem vai arrendar uma propriedade rural a conferir quem pode ceder a terra, a situação ambiental da área e os registros que podem afetar o uso durante o contrato.

## Estado atual

- [x] Composição, orçamento, pedido, acompanhamento e PDF na OficialData.
- [ ] Integrar e homologar os vínculos do imóvel rural da AppConsultaAI com um smoke pago autorizado pelo Felipe.
- [ ] Definir o preço e integrar a vitrine, o pedido e o resultado na Ficha do Imóvel.

## Fluxo e semáforo

Informe a matrícula, o cartório, o município, a UF, o CAR e os proprietários. O CCIR é opcional e usa o código do imóvel no Incra e a sede. A consulta ao SNCR usa o primeiro proprietário informado. O pacote de pessoa usa os processos e protestos de Pronto para anunciar. O mapa usa o CAR e os vínculos entram na composição quando a fonte estiver registrada.

O relatório combina a avaliação de compra com os alertas das seis perguntas do arrendamento. A matrícula, os vínculos e o CCIR ajudam a conferir quem arrenda. O CCIR confirma vínculo cadastral e precisa ser confrontado com a matrícula. Condômino, operador ou divergência no Incra pedem conferência. Outros CARs ou parcelas do SIGEF sobre a área pedem comparação dos limites.

A pergunta de titularidade pode ficar cinza sem agravar a cor quando faltam vínculos e nenhuma outra fonte permite responder. Os achados na matrícula continuam compondo o semáforo. O [contrato da API](../../plataforma/api/relatorios.md#arrendamento-e-garantia-rural) lista as perguntas, os campos e a liberação por conta.

## Testes

`RelatorioImovelArrendarTest` e `RelatoriosApiTest` cobrem composição, regras de cor, acesso, preço, idempotência, PDF e retorno da API com respostas simuladas.

## Log

- 25/12/2026 · Motor, API e PDF implementados. A lista de contas começa vazia.
