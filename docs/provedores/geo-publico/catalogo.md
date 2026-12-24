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
| `mapa_propriedade` | PF, PJ com CAR | imoveis | `geo_publico` | R$ 0,00 | Fechada até a prova real |

Cada resposta declara `billable=false` e `price=0.0`. A consulta na web tem preço configurável
em `CONSULTA_CREDITOS_AMBIENTAL_DOCUMENTO`, padrão R$ 1,00, e `CONSULTA_CREDITOS_MAPA_PROPRIEDADE`,
padrão R$ 4,90. A liberação do mapa depende da prova real.

| Servidor | Camada | Protocolo |
|---|---|---|
| Ibama | `adm_embargos_ibama_a` | ArcGIS REST |
| Ibama | `adm_auto_infracao_p` | ArcGIS REST |
| [ICMBio](https://geoservicos.inde.gov.br/geoserver/ICMBio/ows) | `ICMBio:embargos_icmbio` | WFS |
| [ICMBio](https://geoservicos.inde.gov.br/geoserver/ICMBio/ows) | `ICMBio:limiteucsfederais_a` | WFS |
| Funai | `Funai:tis_poligonais` | WMS |
| [TerraBrasilis](https://terrabrasilis.dpi.inpe.br/geoserver/ows) | `prodes-<bioma>:yearly_deforestation` em seis biomas | WFS |
| [SICAR](../sicar/README.md) | `sicar:sicar_imoveis_<uf>` nas 27 UFs | WFS |

Os atributos por camada ficam em [camadas_geo.php](../../../config/camadas_geo.php).
