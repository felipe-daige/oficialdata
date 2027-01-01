---
status: em-andamento
atualizado: 2027-01-01
owner: OficialData
tags: [provedor, geo-publico, ambiental, rural]
---

# Mapas públicos

[Catálogo](catalogo.md) · [Smokes](smokes.md) · [Camadas em código](../../../config/camadas_geo.php)

A fonte `ambiental_documento` foi liberada após a prova real de 24/12/2026. Aceita PF e PJ,
com gate em `advocacia.fontes_publicas_liberadas`. É consulta informativa de dados abertos. As certidões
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

- **Ibama.** ArcGIS REST, `f=json`, `outSR=4326`, até 2.000 por página (100 no mapa). 🔴 Pagina
  por `orderByFields=objectid` e `objectid>último`, nunca por `resultOffset`: o PAMGIA conta o
  deslocamento antes do filtro espacial e devolve 94 de uma página de 100 com mais páginas, e
  avançar pelo recebido repetia feições (medido em 24/12/2026).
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
- **Cópia do CAR no Ibama (PAMGIA).** ArcGIS `CAR_NACIONAL/Cadastro_Ambiental_Rural__Área_Imóvel_`,
  uma camada por UF (índice em `camadas_geo.php`), com versões antigas do mesmo imóvel. A vigente
  é `flg_ativo='t' AND CAST(ultimo_valido AS INTEGER)=1`: `flg_ativo` sozinho deixa até 3 linhas
  do mesmo CAR, e `ultimo_valido=1` sem CAST devolve erro 400. Algumas feições trazem anéis de
  2 pontos depois do anel válido; o `Poligono` ignora anel que colapsa em segmento ou ponto.
- **SIGEF (Incra GeoNode).** WFS `geonode:sigef_geo` em `geoportal.incra.gov.br`, geometria
  `geometry` (`the_geom` e `geom` dão exceção). Traz parcela, status, matrícula, CNS do cartório,
  código SNCR, natureza e área. Aberto, sem login, ao contrário da busca por CPF do robô SIGEF.
- **CNUC (MMA via INDE).** WFS `MMA:cnuc_26_07_31`, UCs das três esferas. A camada federal do
  ICMBio segue como segunda leitura porque 5 UCs recentes faltam no CNUC; `cd_cnuc` evita repetir.
- **Incra no PAMGIA.** ArcGIS `lim_assentamentos_incra_a` e `lim_quilombos_incra_a`. Reserva de
  quilombolas: WFS do IBGE `CGMAT:qg_2022_620_territorioquilombola__v02` (Censo 2022), só quando o
  Incra não responde.
- **SINAFLOR (Ibama).** ArcGIS `sinaflor_proj_externo_merge_a`, autorizações de supressão de
  vegetação. O mapa não pede `nm_detentor` nem `nu_cpf_cnpj`.
- **Monitor do Crédito Rural (MapBiomas).** Republica os microdados públicos do Sicor (Banco
  Central): operações desde 2019 com recurso público, equalização de juros ou Proagro que
  publicaram a gleba, atualização mensal, sem CPF ou CNPJ do tomador. Dado aberto federal
  (Decreto 8.777/2016) e MapBiomas em CC BY 4.0: uso comercial com citação da fonte, que a ficha
  traz. O site do Banco Central dá 403 à VPS; o Monitor responde. Três portas, sem login
  (`LeitorCreditoRural`):
  - WFS `credito-rural:credit_parcels`: só a geometria, sem id nem atributos. 🔴 `Intersects`
    com GML dá "mixed SRID" e `startIndex` dá "Cannot do natural order without a primary key";
    funciona `BBOX(geometry,...,'EPSG:4326')` numa chamada só, até 1.000 glebas (111 no CAR de
    25 mil ha de Jaborandi, 68 KB, 0,4 s).
  - API `/api/v1/parcels?coordinates=lon,lat` (outra ordem volta vazia; `POINT(...)` dá 500) e
    `?car=<CAR>`: glebas com id, `refBacen`, `orderNumber`, data e geometria. A busca pelo CAR
    devolve operações que não listam aquele CAR entre os declarados: o Monitor não diz se é
    declaração ou detecção.
  - API `/api/v1/operations/{refBacen}/{ordem}`: banco e segmento, fonte do recurso, valor,
    juros, área financiada, cédula, vencimento, CARs, SNCR e CIB dos imóveis, alertas de
    desmatamento no período. O Sicor publica vencimento, nunca quitação.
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
TerraBrasilis e Funai também têm canários para o mapa. O SICAR usa o canário do WFS existente.

## Mapa da propriedade

`mapa_propriedade` aceita PF e PJ com `car` e chama `geo_publico / ambiental/mapa`.
Liberada após a prova real de 24/12/2026. O SICAR fornece a geometria completa pela camada da UF, com
`CQL_FILTER=cod_imovel='<CAR>'`. Resposta vazia válida gera `NAO_ENCONTRADO`. Falha, resposta
de manutenção ou geometria inválida leva à cópia do CAR no Ibama, só a versão vigente, e a
ficha diz de onde veio o polígono (`imovel.fonte_poligono`, "Ibama, cópia do CAR de mm/aaaa
(SICAR fora do ar)"). Os CARs vizinhos saem da mesma base que deu o polígono. Só o SICAR dá
`NAO_ENCONTRADO`: a cópia é de meses atrás, e CAR ausente nela (talvez só mais novo) gera
`INDETERMINADO`, como as duas fora do ar, antes dos cruzamentos.

O bloco interno do imóvel conserva a situação do CAR publicada pela camada de origem. O relatório rural usa esse dado para sinalizar cadastro pendente ou cancelado.

Temas, na ordem da ficha: embargos, autos, parcelas certificadas no SIGEF (matrícula e CNS no
resumo), unidades de conservação (CNUC com esfera, mais a camada federal do ICMBio sem repetir
`cd_cnuc`), terras indígenas, assentamentos do Incra, territórios quilombolas (IBGE como reserva,
com aviso), PRODES, autorizações de supressão (com `do_proprio_car`) e CARs sobrepostos. Com
autorização de supressão no imóvel, o recorte PRODES de 2008 ganha o aviso "há autorização de
supressão registrada no imóvel; confira as datas": o mapa não casa autorização com ano de desmate.

Crédito rural: operações que a busca pelo CAR devolve, mais as glebas do WFS no retângulo que
têm um ponto interno dentro do imóvel. Encostar na divisa não basta: em Jaborandi as 7 glebas
que "tocavam" o CAR grande eram de vizinhos, por diferença de coordenadas entre WFS e API.
Cada gleba nova pede esse ponto à API (até 15), que devolve todas as glebas dele; as operações
mais recentes ganham detalhe (até 10), o resto é contado. Gleba ligada pelo CAR e fora do
polígono aparece marcada. Gleba no imóvel sem operação ligada nunca vira "nenhuma operação".
Resultado gravado antes de um tema existir mostra a ficha com os temas que tem.

Os embargos do Ibama e ICMBio, unidades de conservação, PRODES e outros CARs usam o polígono
reduzido a 500 vértices para buscar candidatas. O mapa confere contato com o imóvel original,
incluindo a borda. Os autos do Ibama são pontos consultados pelo retângulo envolvente e
conferidos no polígono original. A Funai usa até 25 pontos internos, com união pelo `gid`
quando publicado. Outros CARs são consultados na mesma camada da UF, excluindo o próprio código.

O mapa calcula a área do imóvel em projeção local centrada na latitude do centroide.
Mostra as duas áreas quando o SICAR informa a sua e sinaliza divergência acima de 5%.
Áreas de sobreposição são estimadas pela fração da grade interna (24 × 24) coberta por cada
feição. Quando há uma feição, mas nenhum ponto foi coberto, a ficha informa que a
sobreposição está abaixo da resolução da estimativa, em vez de atribuir área zero.
A referência em hectares é a área calculada do imóvel dividida pelo número de pontos
internos da grade. A mesma referência vale para feições, totais por tema e recortes.
A chamada espacial usa geometria simplificada e a Funai é amostral. Recortes estreitos
podem escapar à seleção.

PRODES consulta só camadas cujo `LatLongBoundingBox` publicado no WFS toca o bbox do CAR.
Os valores do `GetCapabilities` foram conferidos em 24/12/2026 e ficam em
[camadas_geo.php](../../../config/camadas_geo.php). Bboxes de biomas podem se cruzar.
Os totais anuais e dos cortes usam união dos pontos cobertos para evitar dupla contagem.
O incremento PRODES de um ano cobre o intervalo entre duas imagens anuais. O mapa usa o
ano do incremento. Para o marco de 22/07/2008 da moratória da soja, a ficha soma **PRODES
2009 em diante**, excluindo o d2008 mesmo quando a imagem é de 24/07/2008. Para o marco de
31/12/2020, a ficha soma **PRODES 2021 em diante**. Esse recorte é conservador porque o
incremento de 2021 inclui agosto a dezembro de 2020.

Com achado e camada faltante, o bloco devolve `SUCESSO` parcial. Sem achado e com camada
faltante, devolve `INDETERMINADO`. Cada tema lista a origem que faltou ou o limite atingido.
O teto padrão é de 80 chamadas em 75 segundos por CAR (30 nos CARs reais de 24/12/2026, com crédito), incluindo paginação e WMS, com
`CONSULTAS_GEO_MAPA_MAX_CHAMADAS` e `CONSULTAS_GEO_MAPA_MAX_SEGUNDOS`.
A ficha registra resumo e seções por tema. O bloco guarda até 500 vértices do CAR e 50
feições por tema, com até 200 vértices cada. As contagens e estimativas usam toda a relação
obtida. Geometrias que excedem o limite de redução são sinalizadas e omitidas da visualização.
O comprovante segue o regime do motor para sucesso e CAR não encontrado.

### Pessoas com embargo ou auto dentro do imóvel

Desde 24/12/2026 a busca espacial de embargos (Ibama `nome_embargado`/`cpf_cnpj_embargado`,
ICMBio `autuado`/`cpf_cnpj`) e de autos (Ibama `nome_infrator`/`cpf_cnpj_infrator`) pede nome e
documento. Cada feição desses temas leva `pessoa` com nome, documento exibível e tipo. O bloco
ganha `pessoas`: uma linha por pessoa com nome, documento, embargos e autos dentro do imóvel,
data mais recente e soma do valor dos autos não cancelados, ordenada por número de registros,
até 30 linhas com a contagem do resto. CNPJ agrupa pela raiz e lista os estabelecimentos.
CPF agrupa pelo número inteiro. Sem documento válido, a linha usa o nome. O resumo ganha
"Pessoas com embargo ou auto no imóvel" e segue a regra de base faltante: nunca "nenhuma" com
embargo ou auto sem resposta.

O documento chega com ou sem pontuação e só vale com 11 ou 14 posições e verificador correto.
Nulo, curto ou inválido fica sem documento. Registro sem nome e sem documento entra só na
contagem de não identificados. O CNPJ sai completo porque identifica empresa e é publicado pelo
órgão. O CPF de terceiro sai como `***.456.789-**`, só com os seis dígitos do meio, porque o
cliente consulta o imóvel, não a pessoa, e a LGPD pede o mínimo necessário. O número inteiro
só existe na memória da consulta para agrupar e nunca vai ao bloco, à ficha ou à tela.

## Progresso

- [x] 24/12/2026: leitores, catálogo, canários, provider e consulta por documento com escopo PJ.
- [x] 24/12/2026: prova real de `ambiental_documento` e liberação registrada nos [smokes](smokes.md).
- [x] 24/12/2026: revisão da entrega parcial, bundle TLS compartilhado e catálogo em `config/camadas_geo.php`.
- [x] 24/12/2026: cruzamento por CAR, grade de sobreposição, resumo e comprovante do mapa rural.
- [x] 24/12/2026: a prova real reportada pela equipe confirmou os cruzamentos de embargos, autos, PRODES, UC e TI.
- [x] 24/12/2026: recortes pelo ano PRODES e resolução da grade na ficha quando a feição toca o imóvel sem cobrir pontos.
- [x] 24/12/2026: seção de pessoas com embargo ou auto dentro do imóvel, com CPF mascarado.
- [x] 24/12/2026: polígono pela cópia do CAR no Ibama, SIGEF, CNUC, assentamentos, quilombolas e supressão; paginação ArcGIS por `objectid`.
- [x] 24/12/2026: prova real em produção nos dois CARs de Jaborandi/BA e fonte liberada.
- [x] 24/12/2026: crédito rural do Sicor pelo Monitor do MapBiomas, provado nos dois CARs com o código da worktree.
- [x] 01/01/2027: o canário do Ibama pede um registro. O servidor deixou de listar `fields` em resposta vazia e o vigia acusava contrato alterado com as camadas inteiras. Mapa real de um CAR da BA gerado no mesmo dia pela cópia do Ibama, com o SICAR em manutenção (R$ 0).
