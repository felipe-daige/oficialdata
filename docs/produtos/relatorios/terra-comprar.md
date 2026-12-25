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

A matrícula segue o fluxo de leitura do Posso comprar?, com proprietários, pessoas encontradas no registro e processos dos ônus. O mapa e os papéis rurais usam o primeiro vendedor como alvo. A consulta aos vendedores acrescenta a busca ambiental por documento, os débitos do Ibama e a lista de trabalho escravo. A certidão do ITR sai pelo produto `nirf_imovel`: o robô próprio da Receita quando liberado, a revenda no resto (25/12/2026). O CCIR vem do SNCR. Com a InfoSimples desligada como provedor (19/12/2026), CCIR, revenda do ITR e débitos do Ibama não respondem, e a pergunta dos papéis fica cinza sem mudar a cor.

Somente contas de RELATORIO_TERRA_CONTAS podem orçar e pedir. O adicional de RELATORIO_TERRA_ADICIONAL é somado ao preço final da parte da OficialData e começa em R$ 0. Contas isentas continuam sem débito. O [contrato da API](../../plataforma/api/relatorios.md#posso-comprar-esta-terra-25122026) descreve o retorno.

## Semáforo

O semáforo reúne todos os gatilhos da compra de imóvel, os riscos rurais e as confirmações pendentes. A cor final é a mais grave entre esses achados. Falhas ou lacunas na leitura da matrícula e fontes sem resposta geram alertas amarelos. Uma penhora vigente continua vermelha quando o processo foi arquivado. Os achados comuns às duas avaliações aparecem uma vez, com o texto da compra.

| Cor | O que acende |
|---|---|
| Vermelho | Achado grave da compra, como arresto, sequestro, penhora, bloqueio ou vendedor divergente da matrícula. No rural, embargo do Ibama ou ICMBio, sobreposição com terra indígena ou unidade de conservação de proteção integral, ou vendedor na lista de trabalho escravo. |
| Amarelo | Ponto de atenção da compra, como proprietário não informado, leitura incompleta, usufruto ou alienação fiduciária. No rural, indício de desmatamento após 22/07/2008 sem autorização identificada, cédula, operação a vencer no Sicor, outro CAR ou parcela do SIGEF na área ou CAR pendente ou cancelado. |
| Verde | Avaliação da compra sem impedimentos e verificações rurais sem gatilhos de atenção. |
| Cinza | Pergunta sem confirmação. Em dono, ônus, ambiental, garantias e vendedor, cada cinza gera um gatilho amarelo e um item em Antes de assinar. Os papéis opcionais ausentes e a divisa sem cartório identificado ficam em cinza na pergunta. |

O CAR usa a situação publicada pelo SICAR ou pela cópia do Ibama. A contagem anual do PRODES começa em 2009 para localizar indícios após o marco. A autorização precisa ser conferida com o órgão, pois o ano sozinho não identifica a área efetivamente autorizada. O Sicor informa vencimento e não informa quitação. O mapa indica sobreposições para conferência das divisas.

## Depois

CPR, vínculos do imóvel, imóveis rurais por CPF e a certidão do ITR pela AppConsultaAI ficam para outra etapa. As consultas pagas exigem autorização do Felipe.

## Testes

RelatorioImovelTerraTest cobre a composição, o semáforo, as perguntas e a geração mesmo com fontes incompletas. RelatoriosApiTest cobre o acesso por conta, preço, idempotência e resultado. Os testes usam dados simulados.

## Log

- 25/12/2026 · Motor rural, API e PDF da OficialData implementados.
- 25/12/2026 · Semáforo rural passa a combinar a avaliação da compra com alertas rurais e confirmações pendentes.
