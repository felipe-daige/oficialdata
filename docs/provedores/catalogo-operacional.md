---
status: em-andamento
atualizado: 2026-12-28
owner: OficialData
tags: [provedor, catalogo, inventario]
---

# Catálogo completo — chave comercial e origem

[Origens](origens.md) · [Convenções](README.md)

Fotografia local de 07/10/2026, com a conferência própria do inteiro teor acrescentada em
13/10/2026; ver condições no catálogo de cada órgão. Inclui fontes fora da
vitrine para localizar caminhos próprios e reservas sem confundi-los com produtos vendidos.

**Atualização19/10 — inteiro teor:** emissão, conferência e PDF próprios ativos e entrega E2E
comprovada; disponíveis no sistema e na API às contas elegíveis. A declaração legada
`infosimples` da chave comercial é substituída em execução por `rpa_ridigital_certidao`.
[Memória vigente](onr/README.md#inteiro-teor-próprio-e2e-real-entregue--19102026).

| Chave | Origem / memória | Provider declarado | Presença na vitrine PF/PJ |
|---|---|---|---|
| `anvisa_empresa` | [anvisa](anvisa/catalogo-operacional.md) | `infosimples` | PJ |
| `bcb_valores_receber` | [banco-central](banco-central/catalogo-operacional.md) | `bcb_svr` | PF, PJ |
| `pm_sp_licenca_bombeiros` | [bombeiros-sp](bombeiros-sp/catalogo-operacional.md) | `bombeiros_sp` | PJ |
| `avcb_imovel` | [bombeiros-sp](bombeiros-sp/catalogo-operacional.md) | `bombeiros_sp` | PF, PJ |
| `cade_processos` | [cade](cade/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `crf_fgts` | [caixa](caixa/catalogo-operacional.md) | `rpa_crf_fgts` | PF, PJ |
| `carf_processo` | [carf](carf/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `protestos` | [cenprot](cenprot/catalogo-operacional.md) | `sollos` | PF, PJ |
| `cetesb_areas_contaminadas` | [cetesb](cetesb/catalogo-operacional.md) | `datageo` | PF, PJ |
| `cetesb_cnd` | [cetesb](cetesb/catalogo-operacional.md) | `assistido` | PF, PJ |
| `cetesb_licenciamento` | [cetesb](cetesb/catalogo-operacional.md) | `cetesb` | PJ |
| `ceaf` | [cgu](cgu/catalogo-operacional.md) | `portal_transparencia` | PF |
| `garantia_safra` | [cgu](cgu/catalogo-operacional.md) | `portal_transparencia` | PF (fechada até a prova real) |
| `ceis` | [cgu](cgu/catalogo-operacional.md) | `portal_transparencia` | PF, PJ |
| `cepim` | [cgu](cgu/catalogo-operacional.md) | `portal_transparencia` | PJ |
| `cgu_cnc` | [cgu](cgu/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `cgu_cnc_agente_publico` | [cgu](cgu/catalogo-operacional.md) | `infosimples` | PF |
| `cnep` | [cgu](cgu/catalogo-operacional.md) | `portal_transparencia` | PF, PJ |
| `leniencia` | [cgu](cgu/catalogo-operacional.md) | `portal_transparencia` | PJ |
| `pep_cgu` | [cgu](cgu/catalogo-operacional.md) | `listas_publicas` | PF (fechada ao público) |
| `certidao_trf` | [cjf](cjf/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf_criminal` | [cjf](cjf/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf_criminal_direta` | [cjf](cjf/catalogo-operacional.md) | `rpa_cjf` | fora da vitrine |
| `certidao_trf_direta` | [cjf](cjf/catalogo-operacional.md) | `rpa_cjf` | fora da vitrine |
| `certidao_trf_eleitoral` | [cjf](cjf/catalogo-operacional.md) | `rpa_cjf` | PF |
| `cnj_seeu_processos` | [cnj](cnj/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `datajud_historico` | [cnj](cnj/catalogo-operacional.md) | `datajud` | fora da vitrine |
| `improbidade` | [cnj](cnj/catalogo-operacional.md) | `cnj_improbidade` | PF, PJ |
| `mandado_prisao` | [cnj](cnj/catalogo-operacional.md) | `infosimples` | PF |
| `cvm_processo_administrativo` | [cvm](cvm/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `historico_veicular` | [directdata](directdata/catalogo-operacional.md) | `directdata` | PF, PJ |
| `obito` | [directdata](directdata/catalogo-operacional.md) | `directdata` | fora da vitrine |
| `obito_parentescos` | [directdata](directdata/catalogo-operacional.md) | `directdata` | fora da vitrine |
| `vinculos_societarios` | [directdata](directdata/catalogo-operacional.md) | `directdata` | fora da vitrine |
| `ambiental_documento` | [Ibama e ICMBio](geo-publico/catalogo.md) | `geo_publico` | PF, PJ |
| `ibama_autuacoes` | [ibama](ibama/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `ibama_debitos` | [ibama](ibama/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `ibama_embargos` | [ibama](ibama/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `ibama_regularidade` | [ibama](ibama/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `icij_offshore_leaks` | [icij](icij/catalogo-operacional.md) | `listas_publicas` (base própria desde 14/12/2026; `infosimples` por `.env`) | PF, PJ |
| `sigef_detalhes_parcela` | [incra](incra/catalogo-operacional.md) | `rpa_sigef_detalhes` | PF, PJ |
| `sigef_parcelas` | [incra](incra/catalogo-operacional.md) | `rpa_sigef_parcelas` | PF, PJ |
| `sncr_ccir` | [incra](incra/catalogo-operacional.md) | `infosimples`; caminho direto `incra_ccir` (`sncr_ccir_direta`, 25/12/2026) | PF, PJ |
| `inpi_marcas_titular` | [inpi](inpi/catalogo-operacional.md) | `inpi_pepi` | PF, PJ |
| `jucesp_completa` | [jucesp](jucesp/catalogo-operacional.md) | `infosimples` | PJ |
| `jucesp_documento` | [jucesp](jucesp/catalogo-operacional.md) | `infosimples` | PJ |
| `jucesp_documentos` | [jucesp](jucesp/catalogo-operacional.md) | `infosimples` | PJ |
| `jucesp_ficha` | [jucesp](jucesp/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `jucesp_nire_socio` | [jucesp](jucesp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `jucesp_nire_socio_direta` | [jucesp](jucesp/catalogo-operacional.md) | `jucesp` | fora da vitrine |
| `jucesp_simplificada` | [jucesp](jucesp/catalogo-operacional.md) | `infosimples` | PJ |
| `ceat_trt` | [justica-trabalho](justica-trabalho/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `ceat_trt_digital` | [justica-trabalho](justica-trabalho/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `ceat_trt_digital_direta` | [justica-trabalho](justica-trabalho/catalogo-operacional.md) | `pje_certidoes` | fora da vitrine |
| `ceat_trt_digital_nacional_trt{1..24}` (24 chaves, 13/11/2026) | [justica-trabalho](justica-trabalho/catalogo-operacional.md) | `pje_certidoes` | fora do catálogo — só a busca processual nacional da API |
| `ceat_trt_direta` | [justica-trabalho](justica-trabalho/catalogo-operacional.md) | `ceat_direta` | fora da vitrine |
| `trt_processos` | [justica-trabalho](justica-trabalho/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `comprot_processo` | [ministerio-fazenda](ministerio-fazenda/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_mpf` | [mpf](mpf/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_mpf_direta` | [mpf](mpf/catalogo-operacional.md) | `rpa_mpf` | fora da vitrine |
| `certidao_mpsp_civel` | [mpsp](mpsp/catalogo-operacional.md) | `rpa_mpsp` | PF, PJ |
| `certidao_mpsp_criminal` | [mpsp](mpsp/catalogo-operacional.md) | `rpa_mpsp` | PF, PJ |
| `mp_sp_inquerito_civil` | [mpsp](mpsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_mpt` | [mpt](mpt/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_mpt_direta` | [mpt](mpt/catalogo-operacional.md) | `mpt_certidoes` | fora da vitrine |
| `mte_certidao_debitos` | [mte](mte/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `mte_certidao_debitos_direta` | [mte](mte/catalogo-operacional.md) | `mte_sit` | fora da vitrine |
| `sit_trabalho_escravo` | [mte](mte/catalogo-operacional.md) | `listas_publicas` (base própria desde 14/12/2026; `infosimples` por `.env`) | PF, PJ |
| `ofac_sancoes` | [ofac](ofac/catalogo-operacional.md) | `listas_publicas` (base própria desde 14/12/2026; `infosimples` por `.env`) | PF, PJ |
| `analise_fiscal` | [oficialdata](oficialdata/catalogo-operacional.md) | `derivado` | fora da vitrine |
| `onr_mapa_registro` | [onr](onr/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `pesquisa_previa_bens` | [onr](onr/catalogo-operacional.md) | `rpa_onr` | PF, PJ |
| `registradores_certidao` | [onr](onr/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `registradores_certidao_direta` | [onr](onr/catalogo-operacional.md) | `rpa_ridigital_certidao` | fora da vitrine |
| `registradores_cadeia_dominial` | [onr](onr/cadeia-dominial.md) | `rpa_ridigital_certidao` | PF, PJ; sob orçamento, BETA, no ar 24/11/2026 |
| `registradores_matricula` | [onr](onr/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `onu_sancoes` | [onu](onu/catalogo-operacional.md) | `listas_publicas` (base própria desde 14/12/2026; `infosimples` por `.env`) | PF, PJ |
| `ue_sancoes` | [ue](ue/catalogo-operacional.md) | `listas_publicas` | PF, PJ (fechada ao público) |
| `uk_sancoes` | [reino-unido](reino-unido/catalogo-operacional.md) | `listas_publicas` | PF, PJ (fechada ao público) |
| `pge_sp_cndt` | [pge-sp](pge-sp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `pge_sp_divida_ativa` | [pge-sp](pge-sp/catalogo-operacional.md) | `pge_sp` | PF, PJ |
| `pgfn_devedores` | [pgfn](pgfn/catalogo-operacional.md) | `pgfn_dados_abertos` | PF, PJ |
| `antecedentes_sp` | [policia-civil-sp](policia-civil-sp/catalogo-operacional.md) | `infosimples` | PF |
| `antecedentes_pf` | [policia-federal](policia-federal/catalogo-operacional.md) | `infosimples` | PF |
| `geosampa_areas_contaminadas` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_desapropriacao` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_geotecnico` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_imovel_notificado` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_melhoramento_viario` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_metro_cptm` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_tca` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_tombamento` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `geosampa_vegetacao_significativa` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `geosampa` | PF, PJ |
| `pref_sp_cadin` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `cadin_sp` | PF, PJ |
| `pref_sp_ccm` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `pref_sp_divida_ativa` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `pref_sp_multas_unai` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `assistido` | PF, PJ |
| `pref_sp_valor_referencia` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `svma_certidao_ambiental` | [prefeitura-sp](prefeitura-sp/catalogo-operacional.md) | `assistido` | PF, PJ |
| `cnd_municipal` | [prefeituras](prefeituras/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `cnd_municipal_direta` | [prefeituras](prefeituras/catalogo-operacional.md) | `prefeitura_municipal` | fora da vitrine |
| `cnd_imovel_municipal` | [prefeituras](prefeituras/catalogo-operacional.md) | `prefeitura_imovel` | vitrine (Registro de imóveis) |
| `imoveis_iptu` | [prefeituras](prefeituras/sao-luis-stm.md) | `stm_sao_luis` | vitrine (Registro de imóveis), PF e PJ |
| `situacao_fiscal_imovel` | [prefeituras](prefeituras/prescon.md) | `prefeitura_situacao` (`prescon`) | vitrine (Registro de imóveis), PF e PJ |
| `cadastro` | [receita-federal](receita-federal/catalogo-operacional.md) | `minhareceita` | PJ |
| `cadastro_pf` | [receita-federal](receita-federal/catalogo-operacional.md) | `infosimples` | PF |
| `cafir_imovel` | [receita-federal](receita-federal/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `cib_imovel` | [receita-federal](receita-federal/cib.md) | `receita_cib` | fechada até a prova real |
| `rfb_representacao_penal` | [receita-federal](receita-federal/rffp.md) | `rfb_rffp` | aberta (22/12/2026) |
| `cnd_federal` | [receita-federal](receita-federal/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `cnd_federal_direta` | [receita-federal](receita-federal/catalogo-operacional.md) | `rfb_certidoes` | fora da vitrine |
| `cnd_obra` | [receita-federal](receita-federal/catalogo-operacional.md) | `rfb_certidoes` | PF, PJ |
| `nirf_imovel` | [receita-federal](receita-federal/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `nirf_imovel_direta` | [receita-federal](receita-federal/catalogo-operacional.md) | `rfb_certidoes` | fora da vitrine, fechada até a prova real |
| `participacao_societaria` | [receita-federal](receita-federal/catalogo-operacional.md) | `rfb_dump` | PF, PJ |
| `receita_situacao_fiscal` | [receita-federal](receita-federal/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_obito` | [registro-civil](registro-civil/catalogo-operacional.md) | `assistido` | PF — desligada em 12/11/2026 |
| `obito_registro` | [registro-civil](registro-civil/catalogo-operacional.md) | `assistido` | PF — desligada em 12/11/2026 |
| `cartorio_pj_certidao` | [registro-pj](registro-pj/catalogo-operacional.md) | `assistido` | fora da vitrine |
| `cnd_estadual` | [sefaz-estaduais](sefaz-estaduais/catalogo-operacional.md) | `infosimples`, com caminhos próprios por UF. [PE](sefaz-pe/catalogo-operacional.md) tem `sefaz_pe_regularidade`, gate aberto desde 17/12/2026 | PF, PJ |
| `sintegra` | [sefaz-estaduais](sefaz-estaduais/catalogo-operacional.md) | `infosimples` | PJ |
| `cnd_estadual_direta_mg` | [sefaz-mg](sefaz-mg/catalogo-operacional.md) | `sefaz_mg_cdt` | fora da vitrine |
| `sefaz_mg_cadin` | [sefaz-mg](sefaz-mg/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `sefaz_mg_protesto` | [sefaz-mg](sefaz-mg/catalogo-operacional.md) | `siare_mg` | PF, PJ |
| `ccc_ie` | [sefaz-rs](sefaz-rs/catalogo-operacional.md) | `ccc` | PJ |
| `sefaz_sp_cadin` | [sefaz-sp](sefaz-sp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_florestal_mg` | [semad-mg](semad-mg/catalogo-operacional.md) | `assistido` | PF, PJ |
| `siam_processos` | [semad-mg](semad-mg/catalogo-operacional.md) | `siam` | PF, PJ |
| `sivisa_sp` | [ses-sp](ses-sp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `car_demonstrativo` | [sicar](sicar/catalogo-operacional.md) | `sicar_demonstrativo` | PF, PJ |
| `mapa_propriedade` | [SICAR e camadas ambientais](geo-publico/catalogo.md) | `geo_publico` | PF, PJ com CAR (fechada) |
| `car_imovel` | [sicar](sicar/catalogo-operacional.md) | `sicar_wfs` | PF, PJ |
| `busca_cpf_por_nome` | [skynet](skynet/catalogo-operacional.md) | `skynet` | PF, PJ |
| `confirmacao_veicular` | [skynet](skynet/catalogo-operacional.md) | `skynet` | PF, PJ |
| `investigativa_cpf` | [skynet](skynet/catalogo-operacional.md) | `skynet` | PF |
| `titular_email` | [skynet](skynet/catalogo-operacional.md) | `skynet` | PF, PJ |
| `titular_telefone` | [skynet](skynet/catalogo-operacional.md) | `skynet` | PF, PJ |
| `spu_certidao_imoveis` | [spu](spu/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `spu_dados_imoveis` | [spu](spu/catalogo-operacional.md) | `spu_cadastro` | PF, PJ |
| `certidao_stj` | [stj](stj/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_stj_direta` | [stj](stj/catalogo-operacional.md) | `stj_certidoes` | fora da vitrine |
| `tce_sp_apenados` | [tce-sp](tce-sp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tcu` | [tcu](tcu/catalogo-operacional.md) | `tcu_certidoes` | PJ |
| `tcu_cni_inabilitado` | [tcu](tcu/catalogo-operacional.md) | `tcu_certidoes` | PF |
| `tcu_cni_inidoneo` | [tcu](tcu/catalogo-operacional.md) | `tcu_certidoes` | PF, PJ |
| `tcu_cnp` | [tcu](tcu/catalogo-operacional.md) | `tcu_certidoes` | PF, PJ |
| `tcu_contas_irregulares` | [tcu](tcu/catalogo-operacional.md) | `tcu_certidoes` | PF, PJ |
| `tcu_contas_irregulares_eleitoral` | [tcu](tcu/catalogo-operacional.md) | `tcu_certidoes` | PF |
| `tjac_eproc_primeiro_grau` | [tjac](tjac/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjac_eproc_segundo_grau` | [tjac](tjac/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjac_esaj_primeiro_grau` | [tjac](tjac/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjac_esaj_segundo_grau` | [tjac](tjac/catalogo-operacional.md) | `esaj` | PF, PJ |
| `certidao_tjal_civel` | [tjal](tjal/catalogo-operacional.md) | `saj_certidoes` | PF, PJ |
| `certidao_tjal_criminal` | [tjal](tjal/catalogo-operacional.md) | `saj_certidoes` | PF, PJ |
| `certidao_tjal_falencia` | [tjal](tjal/catalogo-operacional.md) | `saj_certidoes` | PF, PJ |
| `tjal_esaj_primeiro_grau` | [tjal](tjal/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjal_esaj_segundo_grau` | [tjal](tjal/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjam_esaj_primeiro_grau` | [tjam](tjam/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjam_esaj_segundo_grau` | [tjam](tjam/catalogo-operacional.md) | `esaj` | PF, PJ |
| `certidao_tjba_civel` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF, PJ |
| `certidao_tjba_criminal` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF, PJ |
| `certidao_tjba_criminal_2g` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF, PJ |
| `certidao_tjba_eleitoral_2g` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF |
| `certidao_tjba_falencia` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF, PJ |
| `certidao_tjba_interdicao` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF |
| `certidao_tjba_inventario` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF |
| `certidao_tjba_juizado_civel` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF, PJ |
| `certidao_tjba_juizado_criminal` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PF |
| `tjba_carteira_cnpj` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PJ |
| `tjba_carteira_falencias_cnpj` | [tjba](tjba/catalogo-operacional.md) | `tjba_certidoes` | PJ |
| `tjba_eproc_primeiro_grau` | [tjba](tjba/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjba_pje_primeiro_grau` | [tjba](tjba/catalogo-operacional.md) | `pje_consulta_publica` | PF, PJ |
| `tjba_pje_segundo_grau` | [tjba](tjba/catalogo-operacional.md) | `pje_consulta_publica` | PF, PJ |
| `tjba_projudi_primeiro_grau` | [tjba](tjba/catalogo-operacional.md) | `tjba_projudi` | PF, PJ |
| `tjba_saj_primeiro_grau` | [tjba](tjba/catalogo-operacional.md) | `tjba_saj` | PF, PJ |
| `tjba_saj_segundo_grau` | [tjba](tjba/catalogo-operacional.md) | `tjba_saj` | PF, PJ |
| `tjce_esaj_primeiro_grau` | [tjce](tjce/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjce_esaj_segundo_grau` | [tjce](tjce/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjce_pje_primeiro_grau` | [tjce](tjce/catalogo-operacional.md) | `tjce_pje` | fora da vitrine (monitoramento por número) |
| `tjce_pje_segundo_grau` | [tjce](tjce/catalogo-operacional.md) | `tjce_pje` | fora da vitrine (monitoramento por número) |
| `certidao_tjdft_civel` | [tjdft](tjdft/catalogo-operacional.md) | `tjdft_certidoes` | PJ |
| `certidao_tjdft_criminal` | [tjdft](tjdft/catalogo-operacional.md) | `tjdft_certidoes` | PJ |
| `certidao_tjdft_especial` | [tjdft](tjdft/catalogo-operacional.md) | `tjdft_certidoes` | PJ |
| `certidao_tjdft_falencia` | [tjdft](tjdft/catalogo-operacional.md) | `tjdft_certidoes` | PJ |
| `tjdft_pje_primeiro_grau` | [tjdft](tjdft/catalogo-operacional.md) | `pje_consulta_publica` | PF, PJ |
| `tjdft_pje_segundo_grau` | [tjdft](tjdft/catalogo-operacional.md) | `pje_consulta_publica` | PF, PJ |
| `tjgo_projudi_processos` | [tjgo](tjgo/catalogo-operacional.md) | `projudi_tjgo` | PF, PJ (motor interno, fora da vitrine) |
| `tjgo_projudi_processos_primeiro_grau` | [tjgo](tjgo/catalogo-operacional.md) | `projudi_tjgo` | PF, PJ |
| `tjgo_projudi_processos_segundo_grau` | [tjgo](tjgo/catalogo-operacional.md) | `projudi_tjgo` | PF, PJ |
| `certidao_tjmg_civel` | [tjmg](tjmg/catalogo-operacional.md) | `rpa_tjmg` | PF, PJ |
| `certidao_tjmg_criminal` | [tjmg](tjmg/catalogo-operacional.md) | `rpa_tjmg` | PF, PJ |
| `tjmg_eproc_primeiro_grau` | [tjmg](tjmg/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjmg_eproc_segundo_grau` | [tjmg](tjmg/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjmg_processos` | [tjmg](tjmg/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `tjmg_pje_processos` | [tjmg](tjmg/catalogo-operacional.md) | `tjmg_pje` | fora da vitrine (monitoramento por número) |
| `certidao_tjms` | [tjms](tjms/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjms_crime_militar` | [tjms](tjms/catalogo-operacional.md) | `saj_certidoes` | PF, PJ |
| `certidao_tjms_criminal` | [tjms](tjms/catalogo-operacional.md) | `saj_certidoes` | PF, PJ |
| `certidao_tjms_direta` | [tjms](tjms/catalogo-operacional.md) | `eproc_certidoes` | fora da vitrine |
| `certidao_tjms_falencia` | [tjms](tjms/catalogo-operacional.md) | `eproc_certidoes` | PF, PJ |
| `certidao_tjms_inventarios` | [tjms](tjms/catalogo-operacional.md) | `eproc_certidoes` | PF, PJ |
| `tjms_eproc_primeiro_grau` | [tjms](tjms/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjms_eproc_segundo_grau` | [tjms](tjms/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjms_esaj_primeiro_grau` | [tjms](tjms/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjms_esaj_segundo_grau` | [tjms](tjms/catalogo-operacional.md) | `esaj` | PF, PJ |
| `certidao_tjmt_civel` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_sec` | PF |
| `certidao_tjmt_criminal` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_sec` | PF |
| `certidao_tjmt_civel_2g` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_sec` | PF |
| `certidao_tjmt_criminal_2g` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_sec` | PF |
| `certidao_tjmt_eleitoral_1g` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_sec` | PF |
| `certidao_tjmt_eleitoral_2g` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_sec` | PF |
| `tjmt_processos` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_consulta` | PF, PJ (motor interno, fora da vitrine) |
| `tjmt_processos_primeiro_grau` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_consulta` | PF, PJ |
| `tjmt_processos_segundo_grau` | [tjmt](tjmt/catalogo-operacional.md) | `tjmt_consulta` | PF, PJ |
| `tjpr_projudi_primeiro_grau` | [tjpr](tjpr/catalogo-operacional.md) | `projudi` | PF, PJ |
| `tjpr_projudi_segundo_grau` | [tjpr](tjpr/catalogo-operacional.md) | `projudi` | PF, PJ |
| `tjpr_eproc_primeiro_grau` | [tjpr](tjpr/catalogo-operacional.md) | `eproc` | PF e PJ |
| `tjpr_eproc_segundo_grau` | [tjpr](tjpr/catalogo-operacional.md) | `eproc` | PF e PJ |
| `tjpr_scmpp_primeiro_grau` | [tjpr](tjpr/catalogo-operacional.md) | `tjpr_scmpp` | fora da vitrine |
| `tjpr_scmpp_segundo_grau` | [tjpr](tjpr/catalogo-operacional.md) | `tjpr_scmpp` | fora da vitrine |
| `certidao_tjrj_civel` | [tjrj](tjrj/catalogo-operacional.md) | `tjrj_certidoes` | PF, PJ |
| `certidao_tjrj_criminal` | [tjrj](tjrj/catalogo-operacional.md) | `tjrj_certidoes` | PF, PJ |
| `certidao_tjrj_falencia` | [tjrj](tjrj/catalogo-operacional.md) | `tjrj_certidoes` | PF, PJ |
| `certidao_tjrj_fazendaria` | [tjrj](tjrj/catalogo-operacional.md) | `tjrj_certidoes` | PF, PJ |
| `tjrj_eproc_primeiro_grau` | [tjrj](tjrj/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjrj_eproc_processos` | [tjrj](tjrj/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `tjrj_eproc_segundo_grau` | [tjrj](tjrj/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjrj_processos` | [tjrj](tjrj/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `tjrj_dcp_processos` | [tjrj](tjrj/catalogo-operacional.md) | `tjrj_dcp` | fora da vitrine (monitoramento por número) |
| `certidao_tjrs_civel` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `certidao_tjrs_criminal` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF |
| `certidao_tjrs_execucao_fiscal` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `certidao_tjrs_execucao_patrimonial` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `certidao_tjrs_falencia` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `certidao_tjrs_familia` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `certidao_tjrs_folha_corrida` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF |
| `certidao_tjrs_inelegibilidade_civel` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF |
| `certidao_tjrs_inelegibilidade_criminal` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF |
| `certidao_tjrs_insolvencia` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `certidao_tjrs_orfanologica` | [tjrs](tjrs/catalogo-operacional.md) | `tjrs_certidoes` | PF, PJ |
| `tjrs_eproc_primeiro_grau` | [tjrs](tjrs/catalogo-operacional.md) | `eproc` | fora da vitrine |
| `tjrs_eproc_segundo_grau` | [tjrs](tjrs/catalogo-operacional.md) | `eproc` | fora da vitrine |
| `certidao_tjsc` | [tjsc](tjsc/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `tjsc_eproc_primeiro_grau` | [tjsc](tjsc/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjsc_eproc_segundo_grau` | [tjsc](tjsc/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjse_eproc_primeiro_grau` | [tjse](tjse/catalogo-operacional.md) | `eproc` | PF, PJ |
| `certidao_tjsp` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_civel` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_civel_2grau` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_civel_2grau_direta` | [tjsp](tjsp/catalogo-operacional.md) | `eproc_certidoes` | fora da vitrine |
| `certidao_tjsp_civel_direta` | [tjsp](tjsp/catalogo-operacional.md) | `saj_certidoes` | fora da vitrine |
| `certidao_tjsp_criminal` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_criminal_2grau` | [tjsp](tjsp/catalogo-operacional.md) | `requerimento_email` | fora da vitrine |
| `certidao_tjsp_criminal_direta` | [tjsp](tjsp/catalogo-operacional.md) | `saj_certidoes` | fora da vitrine |
| `certidao_tjsp_criminal_eproc` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_criminal_eproc_direta` | [tjsp](tjsp/catalogo-operacional.md) | `eproc_certidoes` | fora da vitrine |
| `certidao_tjsp_direta` | [tjsp](tjsp/catalogo-operacional.md) | `eproc_certidoes` | fora da vitrine |
| `certidao_tjsp_execucao_penal` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_execucao_penal_direta` | [tjsp](tjsp/catalogo-operacional.md) | `saj_certidoes` | fora da vitrine |
| `certidao_tjsp_falencias` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_tjsp_falencias_direta` | [tjsp](tjsp/catalogo-operacional.md) | `saj_certidoes` | fora da vitrine |
| `certidao_tjsp_inventarios` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | PF |
| `certidao_tjsp_inventarios_direta` | [tjsp](tjsp/catalogo-operacional.md) | `saj_certidoes` | fora da vitrine |
| `tjsp_eproc_distribuicao` | [tjsp](tjsp/catalogo-operacional.md) | `eproc_distribuicao` | fora da liberação (02/12/2026) |
| `tjsp_eproc_distribuicao_primeiro_grau` | [tjsp](tjsp/catalogo-operacional.md) | `eproc_distribuicao` | PF, PJ |
| `tjsp_eproc_distribuicao_segundo_grau` | [tjsp](tjsp/catalogo-operacional.md) | `eproc_distribuicao` | PF, PJ |
| `tjsp_eproc_primeiro_grau` | [tjsp](tjsp/catalogo-operacional.md) | `tjsp_eproc` | PF, PJ |
| `tjsp_eproc_segundo_grau` | [tjsp](tjsp/catalogo-operacional.md) | `tjsp_eproc` | PF, PJ |
| `tjsp_esaj_primeiro_grau` | [tjsp](tjsp/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjsp_esaj_segundo_grau` | [tjsp](tjsp/catalogo-operacional.md) | `esaj` | PF, PJ |
| `tjsp_primeiro_grau` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `tjsp_segundo_grau` | [tjsp](tjsp/catalogo-operacional.md) | `infosimples` | fora da vitrine |
| `tjto_eproc_primeiro_grau` | [tjto](tjto/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjto_eproc_segundo_grau` | [tjto](tjto/catalogo-operacional.md) | `eproc` | PF, PJ |
| `tjto_sproc_historico` | [tjto](tjto/catalogo-operacional.md) | `tjto_sproc` | PJ |
| `certidao_tjto_civel_1g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `certidao_tjto_criminal_1g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `certidao_tjto_falencia_1g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF |
| `certidao_tjto_execucao_fiscal_1g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF |
| `certidao_tjto_geral_1g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `certidao_tjto_tutela_curatela_1g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `certidao_tjto_civel_2g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `certidao_tjto_criminal_2g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `certidao_tjto_geral_2g` | [tjto](tjto/catalogo-operacional.md) | `tjto_certidoes` | PF, PJ |
| `trf1_pje_primeiro_grau` | [trf1](trf1/catalogo-operacional.md) | `trf1_pje` | PF, PJ |
| `trf1_pje_segundo_grau` | [trf1](trf1/catalogo-operacional.md) | `trf1_pje` | PF, PJ |
| `trf2_processos` | [trf2](trf2/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf3` | [trf3](trf3/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf3_criminal` | [trf3](trf3/catalogo-operacional.md) | `rpa_trf3` | PF, PJ |
| `certidao_trf3_direta` | [trf3](trf3/catalogo-operacional.md) | `rpa_trf3` | fora da vitrine |
| `certidao_trf3_eleitoral` | [trf3](trf3/catalogo-operacional.md) | `rpa_trf3` | PF |
| `trf4_processos_primeiro_grau` | [trf4](trf4/catalogo-operacional.md) | `trf4_consulta` | PF, PJ |
| `trf4_processos_segundo_grau` | [trf4](trf4/catalogo-operacional.md) | `trf4_consulta` | PF, PJ |
| `trf5_processos` | [trf5](trf5/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf6_civel` | [trf6](trf6/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf6_civel_direta` | [trf6](trf6/catalogo-operacional.md) | `rpa_trf6` | fora da vitrine |
| `certidao_trf6_criminal` | [trf6](trf6/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `certidao_trf6_criminal_direta` | [trf6](trf6/catalogo-operacional.md) | `rpa_trf6` | fora da vitrine |
| `certidao_trf6_eleitoral` | [trf6](trf6/catalogo-operacional.md) | `rpa_trf6` | PF |
| `trf6_eproc_processos` | [trf6](trf6/catalogo-operacional.md) | `eproc` | PF, PJ |
| `trf6_eproc_segundo_grau` | [trf6](trf6/catalogo-operacional.md) | `eproc` | PF, PJ |
| `trt1_pje_consulta_api_primeiro_grau` | [trt1](trt1/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt1_pje_consulta_api_segundo_grau` | [trt1](trt1/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt10_pje_consulta_api_primeiro_grau` | [trt10](trt10/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt10_pje_consulta_api_segundo_grau` | [trt10](trt10/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt11_pje_consulta_api_primeiro_grau` | [trt11](trt11/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt11_pje_consulta_api_segundo_grau` | [trt11](trt11/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt12_pje_consulta_api_primeiro_grau` | [trt12](trt12/fontes.md) | `pje_consulta_api` | fora da vitrine |
| `trt12_pje_consulta_api_segundo_grau` | [trt12](trt12/fontes.md) | `pje_consulta_api` | fora da vitrine |
| `trt13_pje_consulta_api_primeiro_grau` | [trt13](trt13/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt13_pje_consulta_api_segundo_grau` | [trt13](trt13/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt14_pje_consulta_api_primeiro_grau` | [trt14](trt14/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt14_pje_consulta_api_segundo_grau` | [trt14](trt14/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt15_pje_consulta_api_primeiro_grau` | [trt15](trt15/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt15_pje_consulta_api_segundo_grau` | [trt15](trt15/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt16_pje_consulta_api_primeiro_grau` | [trt16](trt16/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt16_pje_consulta_api_segundo_grau` | [trt16](trt16/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt17_pje_consulta_api_primeiro_grau` | [trt17](trt17/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt17_pje_consulta_api_segundo_grau` | [trt17](trt17/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt18_pje_consulta_api_primeiro_grau` | [trt18](trt18/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt18_pje_consulta_api_segundo_grau` | [trt18](trt18/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt19_pje_consulta_api_primeiro_grau` | [trt19](trt19/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt19_pje_consulta_api_segundo_grau` | [trt19](trt19/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt2_pje_consulta_api_primeiro_grau` | [trt2](trt2/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt2_pje_consulta_api_segundo_grau` | [trt2](trt2/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt20_pje_consulta_api_primeiro_grau` | [trt20](trt20/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt20_pje_consulta_api_segundo_grau` | [trt20](trt20/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt21_pje_consulta_api_primeiro_grau` | [trt21](trt21/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt21_pje_consulta_api_segundo_grau` | [trt21](trt21/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt22_pje_consulta_api_primeiro_grau` | [trt22](trt22/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt22_pje_consulta_api_segundo_grau` | [trt22](trt22/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt23_pje_consulta_api_primeiro_grau` | [trt23](trt23/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt23_pje_consulta_api_segundo_grau` | [trt23](trt23/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt24_pje_consulta_api_primeiro_grau` | [trt24](trt24/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt24_pje_consulta_api_segundo_grau` | [trt24](trt24/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt4_pje_consulta_api_primeiro_grau` | [trt4](trt4/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt4_pje_consulta_api_segundo_grau` | [trt4](trt4/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt5_pje_consulta_api_primeiro_grau` | [trt5](trt5/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt5_pje_consulta_api_segundo_grau` | [trt5](trt5/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt6_pje_consulta_api_primeiro_grau` | [trt6](trt6/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt6_pje_consulta_api_segundo_grau` | [trt6](trt6/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt7_pje_consulta_api_primeiro_grau` | [trt7](trt7/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt7_pje_consulta_api_segundo_grau` | [trt7](trt7/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt8_pje_consulta_api_primeiro_grau` | [trt8](trt8/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt8_pje_consulta_api_segundo_grau` | [trt8](trt8/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt9_pje_consulta_api_primeiro_grau` | [trt9](trt9/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `trt9_pje_consulta_api_segundo_grau` | [trt9](trt9/catalogo-operacional.md) | `pje_consulta_api` | fora da vitrine |
| `quitacao_eleitoral` | [tse](tse/catalogo-operacional.md) | `infosimples` | PF |
| `tse_processos` | [tse](tse/catalogo-operacional.md) | `infosimples` | PF, PJ |
| `cndt` | [tst](tst/catalogo-operacional.md) | `rpa_cndt` | PF, PJ |
| `falencias` | [tst](tst/catalogo-operacional.md) | `infosimples` | PJ |
| `credito_score_pf` | [sollos](sollos/README.md) (bureau de crédito, base privada) | `sollos` | PF |
| `credito_score_pj` | [sollos](sollos/README.md) (bureau de crédito, base privada) | `sollos` | PJ |
| `cadastro_quod` | [sollos](sollos/README.md) (bureau Quod, base privada, KYC e avulsa no Estúdio administrativo) | `sollos` | PF, PJ |
| `quod_restritivo_acoes` | [sollos](sollos/README.md) (bureau Quod, base privada, KYC e avulsa no Estúdio administrativo) | `sollos` | PF, PJ |
| `renda_presumida` | [sollos](sollos/README.md) (bureau de crédito, base privada) | `sollos` | PF |
