---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, prefeitura-sp]
---

# Prefeitura de São Paulo — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [pref_sp_ccm](../../../app/Services/Consultas/Fontes/Advocacia/PrefSpCcmFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [pref_sp_valor_referencia](../../../app/Services/Consultas/Fontes/Advocacia/PrefSpValorReferenciaFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [pref_sp_divida_ativa](../../../app/Services/Consultas/Fontes/Advocacia/PrefSpDividaAtivaFonte.php) | `infosimples` | Terceiro | não | fora da vitrine / fora da vitrine | — |
| [pref_sp_cadin](../../../app/Services/Consultas/Fontes/Advocacia/PrefSpCadinFonte.php) | `cadin_sp` | Próprio | sim | sim / sim | — |
| [geosampa_melhoramento_viario](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaMelhoramentoViarioFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_tombamento](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaTombamentoFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_areas_contaminadas](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaAreasContaminadasFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_geotecnico](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaGeotecnicoFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_desapropriacao](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaDesapropriacaoFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_metro_cptm](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaMetroCptmFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_imovel_notificado](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaImovelNotificadoFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_tca](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaTcaFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [geosampa_vegetacao_significativa](../../../app/Services/Consultas/Fontes/Advocacia/GeoSampaVegetacaoSignificativaFonte.php) | `geosampa` | Próprio | sim | sim / sim | — |
| [svma_certidao_ambiental](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoAmbientalSvmaFonte.php) | `assistido` | Assistido / e-mail | sim | sim / sim | — |
| [pref_sp_multas_unai](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMultasUnaiFonte.php) | `assistido` | Assistido / e-mail | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
