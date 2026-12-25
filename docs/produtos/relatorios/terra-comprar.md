---
status: em-andamento
atualizado: 2026-12-25
owner: Felipe
tags: [produtos, relatorios, imovel-rural, car, ficha-do-imovel]
---

# Posso comprar esta terra?

O modo terra do relatório do imóvel ajuda quem compra a conferir quem vende, os registros da propriedade e o que as bases públicas apontam sobre a área.

## Estado atual

- [x] Motor, contrato da API e PDF da OficialData. O resultado traz o mapa, os papéis rurais, as sete perguntas e a lista Antes de assinar.
- [ ] Vitrine, pedido e tela da Ficha do Imóvel no segundo PR, após a integração do motor.

## Fluxo

O pedido usa a matrícula, o cartório, o município, a UF e os vendedores do Posso comprar?. O CAR é obrigatório. O NIRF tem oito dígitos. Para o CCIR, informe código do imóvel, UF e município da sede juntos. NIRF e CCIR são opcionais.

A matrícula segue o fluxo de leitura do Posso comprar?, com proprietários, pessoas encontradas no registro e processos dos ônus. O mapa e os papéis rurais usam o primeiro vendedor como alvo. A consulta aos vendedores acrescenta a busca ambiental por documento, os débitos do Ibama e a lista de trabalho escravo. A consulta por NIRF usa o caminho próprio da Receita, sujeito à liberação da fonte. O CCIR vem do SNCR.

Somente contas de RELATORIO_TERRA_CONTAS podem orçar e pedir. O adicional de RELATORIO_TERRA_ADICIONAL é somado ao preço final da parte da OficialData e começa em R$ 0. Contas isentas continuam sem débito. O [contrato da API](../../plataforma/api/relatorios.md#posso-comprar-esta-terra-25122026) descreve o retorno.

## Semáforo

| Cor | O que acende |
|---|---|
| Vermelho | Embargo do Ibama ou do ICMBio na área. Sobreposição com terra indígena ou unidade de conservação de proteção integral. Vendedor na lista de trabalho escravo. Penhora ou indisponibilidade em vigor na matrícula. Vendedor divergente dos proprietários atuais. |
| Amarelo | Indício de desmatamento após 22/07/2008 sem autorização identificada. Hipoteca ou cédula na matrícula. Operação a vencer no Sicor. Outro CAR ou parcela do SIGEF na área. Processo ou protesto do vendedor. CAR pendente ou cancelado. |
| Verde | Nenhum gatilho nas evidências disponíveis. |
| Cinza | A pergunta ficou sem confirmação por falta de dado ou de resposta da fonte. O cinza não entra na lista Antes de assinar. |

Cada regra acesa aparece nos gatilhos e gera uma ação. O CAR usa a situação publicada pelo SICAR ou pela cópia do Ibama. A contagem anual do PRODES começa em 2009 para localizar indícios após o marco. A autorização precisa ser conferida com o órgão, pois o ano sozinho não identifica a área efetivamente autorizada. O Sicor informa vencimento e não informa quitação. O mapa indica sobreposições para conferência das divisas.

## Depois

CPR, vínculos do imóvel, imóveis rurais por CPF e a certidão do ITR pela AppConsultaAI ficam para outra etapa. As consultas pagas exigem autorização do Felipe.

## Testes

RelatorioImovelTerraTest cobre a composição, o semáforo, as perguntas e a geração mesmo com fontes incompletas. RelatoriosApiTest cobre o acesso por conta, preço, idempotência e resultado. Os testes usam dados simulados.

## Log

- 25/12/2026 · Motor rural, API e PDF da OficialData implementados.
