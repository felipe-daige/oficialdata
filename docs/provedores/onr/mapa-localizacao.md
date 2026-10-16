---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [onr, mapa, contrato, descoberta, desenho]
---

# ONR — mapa, localização e inventário de camadas

**D1: autorização informada pelo Felipe; modalidade técnica de acesso e provas sem gasto pendentes. Não há conector homologado nem liberação comercial.**
[Ficha](README.md) · [Ledger](smokes.md) · [Produto/desenho](../../produtos/busca-matricula-localizacao.md).

## Situação vigente — autorização informada e gasto vedado

Em 16/10/2026 Felipe informou que **há autorização ONR** e determinou **não gastar saldo
ainda**. Tratar autorização como informada pelo responsável; não repetir sua obtenção como
impedimento. A avaliação abaixo descreve o estado anterior a essa informação, sem alterar
o texto dos termos ou afirmar que um documento de autorização foi conferido nesta sessão.

Pendência atual: definir o caminho concedido (camadas públicas autorizadas ou API com
credencial própria), autenticação/renovação, escopo e limites. Autorização de uso não prova
que foi fornecida chave nova, e API privada não deve ser inventada como requisito se o
acesso público foi o autorizado. Pergunta de modalidade enviada ao usuário, sem pedir segredos.

Verificação local sem rede externa: Google web/servidor e assinatura presentes; há base
do RPA ONR dos serviços existentes. Não foi encontrada configuração específica de API do
mapa/SIG-RI nas variáveis e contratos de configuração revisados. A fonte legada continua
InfoSimples/CAR e não há controller/rotas/conector por localização implementados.
Credenciais do RI Digital/pesquisa prévia não comprovam acesso à API geográfica.

Até nova autorização de gasto: zero consultas InfoSimples, pedidos de documento, captcha,
geocoding/tiles/Street View faturáveis ou prova que possa debitar saldo do cliente/provedor.
Chaves configuradas e eventual franquia não são garantia de custo zero. Desenvolvimento e
testes locais podem usar dados fictícios/fixtures; origem só é chamada após confirmar o
acesso e que a operação não cobra. Não alterar gates ou habilitar tráfego pago por esse registro.

## D1 — decisão de acesso em 16/10/2026

**Histórico anterior à informação do Felipe: restrito para a integração comercial proposta.** A revisão do desenho não
libera D2. A autorização para navegar no geoportal não basta para oferecer seu conteúdo
em solução de terceiros. Nos documentos locais revisados não foi identificada autorização
específica para esse novo fluxo.

Fonte específica: [Termo de Uso do Mapa, PDF de 24 páginas](https://mapa.onr.org.br/intranet/arquivos/termo-de-uso/termo-de-uso.pdf),
vinculado pela [página oficial de termos](https://mapa.onr.org.br/sigri/termo-de-uso).
Leitura decisiva: §5, p.8, exige autorização escrita para disponibilização em solução de
terceiros; §6.2(d), p.11, restringe mecanismos automatizados de coleta; §8(II/IV), p.22,
condiciona exploração comercial/reprodução/distribuição e limita extração substancial.
O §4.1, p.4, descreve a visualização pública conforme o nível de publicidade.

**Efeito técnico:** não executar novos probes automatizados de imóveis, renovação do token,
extração em escala ou integração enquanto esse acesso não for autorizado. Continuar trabalho
local com dados fictícios e documentos públicos. Não muda as fontes de pesquisa prévia,
visualização e inteiro teor já existentes: têm contratos e fluxos próprios.

Evidências privadas em `assets-privados/onr-localizacao-d1-20261016/`:
PDF original, texto extraído e `manifesto-d1.json`. SHA-256 do termo:
`fe140e093bee22b3c8de1b0e68c461c668362ab9ab115194f5e323f7dc2071da`.
O HTML dos termos/privacidade mostrou aviso de manutenção, mas ambos incorporam PDFs
acessíveis. O PDF prevaleceu na leitura; não concluir indisponibilidade pelo aviso genérico.

### Estado de cada parte da homologação

| Parte | Resultado medido nesta D1 | O que falta |
|---|---|---|
| Uso público versus integração comercial | Restrição expressa nos termos específicos | Autorização escrita e modalidade de integração |
| Credencial visitante | Código público informa renovação preventiva de 7h, expiração declarada de 8h, erro 498 e endpoint de renovação | Tempos são declarações do frontend, sem prova de duração; não executada renovação |
| Autenticação suportada para OficialData | Nenhuma credencial de integração do mapa identificada | ONR deve indicar mecanismo/ambiente e escopo concedido |
| Quatro schemas prioritários | Snapshot D0 reanalisado localmente, tabela abaixo | Provas reais por ponto, raio, área e páginas após acesso permitido |
| Competência/cartórios e transferências recentes | Caminhos inventariados, sem schema homologado | Medição específica; não inferir pelo schema de outra camada |
| Casos urbanos/rurais e negativos | Não houve consulta nova de feições nesta D1 | Casos conhecidos, incluindo limites/ausência/falha, permanecem pendentes |
| Endereço → matrícula | Não executado ponta a ponta | Geocoder/custos compatíveis e acesso ONR permitido |
| Produto/runtime | Fonte legada não pronta; rotas propostas não existem | Nenhum gate/liberação/novo caminho implementado |

### Capacidades declaradas dos quatro schemas D0

As linhas abaixo vêm dos metadados preservados em D0, não de nova consulta D1 nem de
smoke ponta a ponta. `supports*` é declaração de serviço e não aprovação de licença.

| Serviço | ID | Geometria | Máximo declarado | Paginação / ordenação / distância |
|---|---|---|---:|---|
| `imoveis_georreferenciamento` | `objectid` | Polígono | 2000 | sim / sim / sim |
| `layer_transacoes_6965161_1754671667` | `objectid` | Ponto | 2000 | sim / sim / sim |
| `SIGEF_Atualizado` | `fid` | Polígono | 2000 | sim / sim / sim |
| `snci_competencias_matriculas` | `fid` | Polígono | 2000 | sim / sim / sim |

Após autorização, probar com `orderByFields=<ID> ASC`, `resultOffset` e
`resultRecordCount` pequeno; comparar páginas/IDs/limites e validar geometria na origem.
Não adotar 2000 como tamanho padrão de resposta. Capabilities gerais que mencionem edição
não concedem permissão ao visitante: nenhum endpoint de alteração integra esta frente.

### Solicitação de autorização preparada, não enviada

Destinatário institucional indicado no §10, p.23: `servicedesk@onr.org.br`.
O texto abaixo serve para revisão/envio pelo responsável; preparar não autoriza enviar.

**Assunto:** Integração autorizada ao Mapa/SIG-RI — OficialData

Prezados,

O OficialData (oficialdata.com.br) está avaliando uma funcionalidade de descoberta de
referências de matrícula por localização para clientes autenticados. Pretendemos permitir
busca por endereço/coordenada/área e exibir referências de CNM/matrícula, perímetros públicos
e circunscrição, preservando origem, data, nível de publicidade e limites da informação.
A eventual solicitação de documento registral continuará separada e sujeita à confirmação.

Antes de desenvolver a integração, solicitamos orientação sobre o canal e a autorização
escrita aplicáveis, considerando os §§5, 6.2(d) e 8 do Termo de Uso do Mapa:

1. Existe API ou modalidade de parceria habilitada para consulta de referências públicas
   por ponto, raio, área e identificador em plataforma comercial de terceiros?
2. Quais credenciais, escopos, ambientes de homologação, documentação, limites e custos
   se aplicam? A renovação deve usar qual mecanismo oficialmente suportado?
3. É permitido exibir os dados públicos a clientes autenticados, manter cache temporário
   de até 15 minutos e guardar/exportar evidência mediante solicitação explícita?
4. Quais atribuições, restrições por camada, regras de redistribuição e requisitos de
   privacidade/retenção devem ser cumpridos? Há distinção entre camadas ONR e bases de outros órgãos?
5. Quais procedimentos/termos devemos seguir para obter a autorização e executar testes
   limitados, incluindo casos urbanos e rurais, sem extração em massa?

Não solicitamos acesso a dados restritos, operação de cartório ou uso de credenciais de
terceiros. Agradecemos o encaminhamento à equipe responsável pela integração do SIG-RI.

### Condição para retomar

Registrar a autorização/contrato no diretório institucional (anexos privados), seu escopo,
titularidade e limites; ajustar o adaptador ao acesso concedido. Só depois executar provas
limitadas de ponto/raio/área/identificador/paginação. Recusa ou ausência de acesso adequado
mantém o caminho restrito; fontes diretas de outros órgãos exigem contratos próprios e
não substituem silenciosamente a cobertura registral ONR.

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

- [x] Termos específicos lidos: integração comercial e automação restritas; decisão e solicitação institucional registradas na D1.
- [x] Autorização informada pelo Felipe; não tratar sua obtenção como pendência vigente.
- [ ] Modalidade de acesso suportada, com autenticação/renovação/limites e gratuidade das provas confirmadas; sem operar nível restrito não autorizado.
- [ ] Busca espacial por ponto/raio/área, precisão, CRS, fronteiras/buracos e sobreposições.
- [ ] Campos/normalização/identidade de cada camada, alias SIGEF e sobreposição das transferências.
- [ ] Competência/CNS/ordinal por serviço de emissão, sem heurística nominal de cartório.
- [ ] Geocoding próprio, precisão/custos/tetos; bases cartográficas, atribuição e exportação.
- [ ] Camadas contextuais/ferramentas do inventário: contratos e habilitação por família.
- [ ] Casos positivos e negativos reais gratuitos na aplicação, sem emitir documento.

## Log

- 2026-10-16 — Inventário completo das configurações da página, controles/scripts selecionados
  e quatro schemas públicos lidos para o desenho. Sem implementação/habilitação nem chamada paga.
- 2026-10-16 — D1 parcial: termos específicos §§5/6.2(d)/8 condicionam integração/automação;
  caminho restrito até autorização. Schemas D0 conferidos localmente, sem novos probes de
  imóveis. Solicitação pronta e não enviada; runtime/custos de mapas conferidos sem gasto.
- 2026-10-16 — Felipe informou autorização ONR e vedou gasto de saldo. Pendência passa a ser
  modalidade técnica e provas sem custo; revisão somente local, sem chaves expostas ou origem acionada.
