---
status: em-andamento
atualizado: 2026-12-24
owner: OficialData
tags: [provedor, geo-publico, ambiental, rural]
---

# Catálogo geo_publico

[Contrato](README.md) · [Medições](smokes.md)

| Fonte | Alvo | Etapa | Provider | Custo do provedor | Situação |
|---|---|---|---|---|---|
| `ambiental_documento` | PF, PJ | ambiental | `geo_publico` | R$ 0,00 | Liberada após prova real |
| `mapa_propriedade` | PF, PJ com CAR | imoveis | `geo_publico` | R$ 0,00 | Liberada após prova real |

Cada resposta declara `billable=false` e `price=0.0`. A consulta na web tem preço configurável
em `CONSULTA_CREDITOS_AMBIENTAL_DOCUMENTO`, padrão R$ 1,00, e `CONSULTA_CREDITOS_MAPA_PROPRIEDADE`,
padrão R$ 4,90. As duas foram liberadas após a prova real de 24/12/2026.

| Servidor | Camada | Protocolo |
|---|---|---|
| Ibama | `adm_embargos_ibama_a` | ArcGIS REST |
| Ibama | `adm_auto_infracao_p` | ArcGIS REST |
| [ICMBio](https://geoservicos.inde.gov.br/geoserver/ICMBio/ows) | `ICMBio:embargos_icmbio` | WFS |
| [ICMBio](https://geoservicos.inde.gov.br/geoserver/ICMBio/ows) | `ICMBio:limiteucsfederais_a` | WFS |
| Funai | `Funai:tis_poligonais` | WMS |
| [TerraBrasilis](https://terrabrasilis.dpi.inpe.br/geoserver/ows) | `prodes-<bioma>:yearly_deforestation` em seis biomas | WFS |
| [SICAR](../sicar/README.md) | `sicar:sicar_imoveis_<uf>` nas 27 UFs | WFS |
| Ibama (PAMGIA) | cópia do CAR `CAR_NACIONAL`, uma camada por UF | ArcGIS REST |
| [Incra](https://geoportal.incra.gov.br/geoserver/ows) | `geonode:sigef_geo` | WFS |
| [MMA](https://geoservicos.inde.gov.br/geoserver/MMA/ows) | `MMA:cnuc_26_07_31` | WFS |
| Ibama (PAMGIA) | `lim_assentamentos_incra_a`, `lim_quilombos_incra_a` | ArcGIS REST |
| [IBGE](https://geoservicos.ibge.gov.br/geoserver/ows) | `CGMAT:qg_2022_620_territorioquilombola__v02` | WFS |
| Ibama (PAMGIA) | `sinaflor_proj_externo_merge_a` | ArcGIS REST |
| [MapBiomas](https://plataforma.creditorural.mapbiomas.org) | `credito-rural:credit_parcels` e API `/api/v1` (Sicor) | WFS e REST |

Os atributos por camada ficam em [camadas_geo.php](../../../config/camadas_geo.php).

## Avaliadas e fora do mapa (24/12/2026)

| Candidata | Motivo |
|---|---|
| BCB SICOR | 403 do firewall para o servidor; não há consulta pública de tomador por CPF |
| Ibama ADA | sem polígono e com login |
| ITR/CAFIR | não há camada pública |
