---
status: em-andamento
atualizado: 2026-12-24
owner: OficialData
tags: [provedor, geo-publico, ambiental, rural]
---

# Mapas públicos

[Catálogo](catalogo.md) · [Smokes](smokes.md) · [Camadas em código](../../../config/camadas_geo.php)

A fonte `ambiental_documento` está fechada até a prova real. Aceita PF e PJ, com gate em
`advocacia.fontes_publicas_liberadas`. É consulta informativa de dados abertos. As certidões
oficiais `ibama_embargos` e `ibama_autuacoes` continuam com seu próprio contrato e preço.

## Somente leitura

Os serviços ArcGIS anunciam `Query,Create,Editing`. Use somente `/query`, inclusive no POST
de consulta. São proibidos `applyEdits`, `addFeatures` e qualquer POST de escrita. Nunca enviar
credenciais, seguir redirecionamento de manutenção ou desativar a verificação TLS. Não há login,
captcha ou revenda. Para o host da Funai, o leitor e o canário usam o bundle de
`CadeiaIncompleta::bundle('funai')`, com as CAs do sistema e o intermediário Sectigo OV R36.

## Contrato HTTP

A configuração `camadas_geo` agrupa os endereços, campos e rótulos. O timeout por
requisição vem de `CONSULTAS_GEO_PUBLICO_TIMEOUT` (20 s). A lista de feições só é válida com
HTTP 200, `features` em lista e os atributos do protocolo. HTML, XML de exceção, JSON com
`error`, falha de transporte e paginação inconsistente levantam `OrigemIndisponivel`.
Um array vazio em resposta válida significa que o filtro não encontrou feições.

- **Ibama.** ArcGIS REST, `f=json`, `outSR=4326`, até 2.000 por página com `resultOffset`.
  [Embargos](https://pamgia.ibama.gov.br/server/rest/services/01_Publicacoes_Bases/adm_embargos_ibama_a/FeatureServer/0/query) por `cpf_cnpj_embargado` e [autos](https://pamgia.ibama.gov.br/server/rest/services/app_dadosabertos/adm_auto_infracao_p/FeatureServer/0/query) por `cpf_cnpj_infrator`.
  A busca documental só recebe atributos. Embargos têm `num_tad`, `dat_embargo` em ms,
  `qtd_area_embargada` em ha e coordenada do termo. Autos têm `num_auto_infracao`,
  `dat_hora_auto_infracao`, `val_auto_infracao` e a situação da autuação. A busca espacial envia
  o polígono em POST de consulta com `esriSpatialRelIntersects`.
- **ICMBio via INDE.** WFS `ICMBio:embargos_icmbio` com `cpf_cnpj`, `numero_emb`, `data`,
  `area` e `processo`. A camada `ICMBio:limiteucsfederais_a` delimita as UCs. A coordenada
  de referência dos embargos do ICMBio é o centro da caixa envolvente, identificado na ficha.
  🔴 O firewall do INDE responde `Request Rejected` (HTML, HTTP 200) a `LIKE '...%'` no
  `CQL_FILTER`; a busca por raiz usa `strStartsWith(campo,'prefixo')=true` (medido em 24/12/2026).
- **INPE TerraBrasilis.** PRODES anual em Amazônia Legal, Cerrado, Caatinga, Mata Atlântica,
  Pampa e Pantanal. Usar o namespace do bioma, a camada `yearly_deforestation` e o campo `geom`.
- **SICAR.** WFS `sicar:sicar_imoveis_<uf>`, `geo_area_imovel`. Manter o `SicarWfsProvider` do
  produto CAR. O redirecionamento para manutenção é indisponibilidade.
- **Funai.** WMS 1.1.1 `GetFeatureInfo`, `Funai:tis_poligonais` em `layers` e `query_layers`,
  `srs=EPSG:4326` e `info_format=application/json`. O WFS recusou acesso (403). Usar o
  pixel central, até dez feições por amostra. A união por id de até 25 pontos internos é amostral.
  Uma interseção estreita pode ficar entre os pontos. Uma falha de rede invalida a amostra.

No WFS, usar 1.0.0, EPSG:4326 e longitude antes da latitude. GET com `CQL_FILTER` para
documento e ponto. POST com filtro GML `Intersects` para polígono. Em consultas espaciais
a simplificação Douglas-Peucker mantém o envelope e limita o total a 500 vértices. A geometria
original serve ao teste de inclusão. A aproximação serve à triagem.

## Busca ambiental

`geo_publico` aceita `ambiental/documento`. `cnpj_abrangencia` é opcional no alvo PJ.
`raiz`, ausente ou desconhecido consulta os oito primeiros dígitos. O filtro busca prefixos
com e sem máscara e a conferência local exige 14 dígitos com a raiz correta. Cada ocorrência
identifica o estabelecimento pelo CNPJ completo, matriz (ordem 0001) ou filial.
`estabelecimento` compara os 14 dígitos. CPF compara sempre 11 dígitos. Os dois números podem
chegar com pontuação. A ficha mostra a busca e três seções, uma por base.

O motor calcula a chave de deduplicação do lote a partir do provider, slug e `params()`.
A abrangência canônica do CNPJ integra esses parâmetros. A idempotência da tela e da API considera
o corpo da requisição. Na tela, use Editar parâmetros da consulta para mudar a opção por alvo.
Orçamento e execução da API leem `CamposDeAlvo` quando houver especificação publicada.

Quando há registros e alguma base falha, o provider devolve `sucesso`, o bloco marca
`SUCESSO` e `parcial: true`, e a mensagem nomeia as bases faltantes e avisa que pode haver mais.
Sem registros e com alguma falha, o resultado fica `INDETERMINADO` e identifica as bases ausentes.
A soma cobre apenas áreas numéricas de embargos, com contagem das áreas ausentes.
O comprovante registra os totais observados. Somente as três listas vazias permitem anunciar
que a busca não encontrou registros. Os canários são informativos para preservar essa entrega.
TerraBrasilis e Funai antecipam o próximo produto. O SICAR já tem canário próprio.

## Progresso

- [x] 24/12/2026: leitores, catálogo, canários, provider e consulta por documento com escopo PJ.
- [ ] Prova real ponta a ponta antes de qualquer liberação. Reiniciar as filas no deploy aprovado.
- [x] 24/12/2026: revisão da entrega parcial, bundle TLS compartilhado e catálogo em `config/camadas_geo.php`.
