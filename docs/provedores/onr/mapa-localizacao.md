---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [onr, mapa, contrato, descoberta, desenho]
---

# ONR — mapa, localização e inventário de camadas

**Contrato parcial para desenho. Não há conector homologado nem liberação comercial.**
[Ficha](README.md) · [Ledger](smokes.md) · [Produto/desenho](../../produtos/busca-matricula-localizacao.md).

## Evidência e alcance da inspeção

Em 16/10/2026 foi lido o HTML e um subconjunto dos scripts públicos em
`https://mapa.onr.org.br/`, sem aceitar termos pelo usuário, autenticar conta ou executar
emissão, solver, pesquisa prévia ou revenda. Quatro endpoints de metadados de feições
responderam; estatísticas municipais anteriores estão no ledger. Não foi feito teste de
busca ponta a ponta por endereço ou habilitação de todas as camadas.

Snapshot sem tokens/cookies/chaves em
`assets-privados/onr-localizacao-desenho-20261016/inventario-publico.json`:
todas as **672 chaves/configurações** do objeto `oCamadas`, caminhos publicados, datas,
limites/extensões declarados, scripts e controles. Partições repetidas não equivalem a
672 bases distintas, fontes de matrícula ou camadas públicas autorizadas para redistribuir.
Datas do frontend não provam data de atualização de cada imóvel.

Revisão Astra confirmou 670 caminhos distintos: 671 configurações FeatureServer e uma
MapServer externa municipal do Rio. Não encaminhar token ONR a host externo nem aplicar
contrato de FeatureServer uniformemente a MapServer. Capacidades devem ser aprovadas por
configuração (visualizar/consultar geometria/buscar identificador/exportar), não pelo prefixo.

| Família (prefixo no inventário) | Configurações |
|---|---:|
| CAR (`layer_car_`) | 281 |
| Ambiental (`layer_ambiental_`) | 176 |
| Parcelamento municipal (`layer_parcelamento_` e `layer_sp_capital_`) | 103 |
| PRODES | 13 |
| Energia | 12 |
| Imóveis públicos | 9 |
| Solos/EMBRAPA | 7 |
| IBAMA | 5 |
| Mineração | 5 |
| Transportes | 5 |
| Demais (registro, cartórios, SIGEF/SNCI, IBGE, territórios e outras) | 56 |
| **Total de configurações** | **672** |

Outras famílias observadas: competência registral, pontos de cartórios, transferências/ITBI,
terras indígenas/quilombos/assentamentos, unidades de conservação, bens da União/IPHAN,
ICMBio, SIRENEJUD, trabalho escravo, DETER, hidrografia, crédito rural e fusos UTM.
Presença no catálogo não prova que CPF/proprietário, documento registral ou processo judicial
sejam consultáveis. Cada origem mantém seu próprio contrato; não duplicar cobertura judicial aqui.

## Camadas prioritárias e campos conferidos

Base dos serviços abaixo:
`https://gis-mapas.onr.org.br/onrgisserver/rest/services/Hosted/<servico>/FeatureServer/0`.

| Chave frontend / serviço | Geometria e relação | Campos de referência | Estado |
|---|---|---|---|
| `layer_poligonos_rib` / `imoveis_georreferenciamento` | Polígono do imóvel publicado | `objectid,matricula,cnm,codigo_cns,cartorio,cidade,uf,nome_imovel,nivel_acesso` | Metadados conferidos; consulta deve exigir `nivel_acesso=1` e filtrar de novo a saída |
| `layer_transacoes` / `layer_transacoes_6965161_1754671667` | Ponto de referência geocodificada | `objectid,cnm,idlinha` | Metadados conferidos; não há endereço, cartório nominal ou perímetro nesses campos |
| `layer_sigef` e `layer_mosaicos_rurais` / `SIGEF_Atualizado` | Polígono rural | `fid,registro_m,codigo_cns,nome_area,municipio_,uf_id,parcela_co,codigo_imo,status,situacao_i,data_aprov` | Mesmo endpoint aparece com duas chaves/datas; não duplicar ocorrência por esse alias |
| `layer_incra_snci` / `snci_competencias_matriculas` | Polígono rural | `fid,matriculas,codigocns,nome_imove,uf_municip,num_certif,ativo` | Campo `matriculas` pode ser composto; não tratar como número único sem parser provado |
| `layer_poligonos` / `competencia_registral` | Competência territorial | Schema ainda não inspecionado nesta rodada | Caminho inventariado; não deriva matrícula nem cartório histórico do imóvel |
| `layer_cartorios` / `unid_registro_imoveis_prod_20230912_160550_v8` | Ponto do cartório | Schema ainda não inspecionado nesta rodada | Caminho inventariado; sede do cartório difere da localização do imóvel |
| `layer_transacoes_jul_2025` / `ctm_doi_geocoded` | Pontos adicionais | Schema ainda não inspecionado nesta rodada | Caminho/contagens anteriores; sobreposição e identidade a homologar |
| `layer_ibge_municipios` / `br_municipios_2022` | Limite municipal | `cd_mun,nm_mun,sigla_uf` nas medições anteriores | Limite serve para recorte; não para identificar RI pelo mais próximo |

## Acesso de visitante observado

O frontend contém `sTokenArcGis` e carrega `mapa/ArcGisTokenManager.js` e
`mapa/init-token-manager.js`. Sem a credencial de visitante publicada pela página, alguns
serviços responderam JSON `error.code=499` (“Token Required”); com o acesso da página e
Referer da própria origem, três metadados que antes exigiram token responderam. A camada
de transferências respondeu metadados também sem token nesta inspeção.

Isso não é contrato de API pública sem autenticação, autorização irrestrita ou garantia
de continuidade. Antes de implementar: verificar termos/licenças de uso e redistribuição,
renovação/expiração, limites e contato/contrato quando necessário. Usar somente nível visitante;
credencial/sessão de cartório não autoriza publicar camada restrita. Não guardar valor de token
em documentação, resposta de erro, URL no navegador, logs ou screenshot. Não copiar chaves
Google/Esri de terceiros para geocoding/tiles do nosso produto.

## Consulta espacial — contrato conhecido

Operação `GET`/`POST <camada>/query`, envelope JSON ArcGIS. As medições municipais anteriores
usaram `f=json`, `geometry` com EPSG:4326, `geometryType=esriGeometryPolygon`, `inSR=4326`,
`spatialRel=esriSpatialRelIntersects`, `returnCountOnly=true` e filtros de referência preenchida.
Transferências: contagem distinta de `cnm` via `returnDistinctValues=true` e `outFields=cnm`.
Essas contagens não homologam ainda consulta por ponto/raio, ordenação, páginas e exportação.

Implementação deve conferir `features`, `attributes`, `geometry`, `spatialReference`,
`exceededTransferLimit` e `error` do corpo mesmo com HTTP 200. Não classificar erro de token,
HTTP/timeout, schema inválido ou página truncada como “nenhum imóvel”. `resultRecordCount`
limita amostra, não ordena globalmente por distância. Testar `distance/units`, CRS, geometria,
paginação suportada e IDs de feições antes de oferecer “mais próximos”.

Contrato oficial ArcGIS:
[query de camada](https://developers.arcgis.com/rest/services-reference/enterprise/query-feature-service-layer/).
CNM: [estrutura ONR](https://cnm.onr.org.br/institucional.php); ler CNS/livro/número não prova
autenticidade nem matrícula ativa. CNS é distinto do ordinal RI esperado no pedido pago.

## Ferramentas ONR observadas nos scripts

`index-leaflet.js` declara providers de endereço, coordenadas, CNM, matrícula, número do
polígono, nome do imóvel/fazenda, CCIR/SNCR, certificação SIGEF/SNCI, projeto/lote/quadra/setor,
RIP e CAR. `GerenciadorFiltrosBuscaMapa.js` expõe UF/cidade/CNS. Outros scripts expõem
clusters, gerenciamento de camadas, UTM, Street View, impressão retrato/paisagem, popup e
tratamento de sobreposição. Observado no código, sem teste completo de cada botão.

`GerenciadorDownloadPoligono.js`: ação `downloadPoligono` em
`/includes/mapa-leaflet/consultas-ajax.php`, resposta usada com `urlArquivo/nomeArquivo`.
`GerenciadorCompartilharPoligono.js`: ação `gerarQRCodeCompartilharPoligono` no mesmo
endpoint, que apresenta QR e imagem. **Nenhuma dessas ações foi executada**; formato,
acesso, licença e validade do arquivo/link continuam não verificados. Não inferir KML/SHP/GeoJSON.

## Pendências de homologação

- [ ] Acesso/termos/licenças, credencial visitante e renovação com limite; sem operar nível restrito.
- [ ] Busca espacial por ponto/raio/área, precisão, CRS, fronteiras/buracos e sobreposições.
- [ ] Campos/normalização/identidade de cada camada, alias SIGEF e sobreposição das transferências.
- [ ] Competência/CNS/ordinal por serviço de emissão, sem heurística nominal de cartório.
- [ ] Geocoding próprio, precisão/custos/tetos; bases cartográficas, atribuição e exportação.
- [ ] Camadas contextuais/ferramentas do inventário: contratos e habilitação por família.
- [ ] Casos positivos e negativos reais gratuitos na aplicação, sem emitir documento.

## Log

- 2026-10-16 — Inventário completo das configurações da página, controles/scripts selecionados
  e quatro schemas públicos lidos para o desenho. Sem implementação/habilitação nem chamada paga.
