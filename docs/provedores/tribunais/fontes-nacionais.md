---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, nacional, fontes]
---

# Fontes nacionais e compartilhadas

[Estados](estados.md) · [Tribunais](README.md)

CNJ, DataJud, SEEU, CJF e CEAT não são um tribunal estadual. Sua existência não prova cobertura
de todos os tribunais atendidos pelo índice. Uma certidão tampouco substitui relação ou movimentos.

| Fonte / implementação | Provider | `pronta()` em 07/10 |
|---|---|---|
| [certidao_trf](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfFonte.php) | `infosimples` | sim |
| [certidao_trf_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfCriminalFonte.php) | `infosimples` | sim |
| [certidao_trf_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfCivelDiretaFonte.php) | `rpa_cjf` | sim |
| [certidao_trf_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfCriminalDiretaFonte.php) | `rpa_cjf` | sim |
| [certidao_trf_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrfEleitoralFonte.php) | `rpa_cjf` | sim |
| [ceat_trt](../../../app/Services/Consultas/Fontes/Advocacia/CeatTrtFonte.php) | `infosimples` | sim |
| [ceat_trt_digital](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtFonte.php) | `infosimples` | sim |
| [ceat_trt_digital_direta](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtDiretaFonte.php) | `pje_certidoes` | sim |
| [ceat_trt_direta](../../../app/Services/Consultas/Fontes/Advocacia/CeatTrtDiretaFonte.php) | `ceat_direta` | sim |
| [cnj_seeu_processos](../../../app/Services/Consultas/Fontes/Advocacia/CnjSeeuProcessosFonte.php) | `infosimples` | não |
| [datajud_historico](../../../app/Services/Consultas/Fontes/Advocacia/DataJudHistoricoFonte.php) | `datajud` | sim |
| [trt_processos](../../../app/Services/Consultas/Fontes/Advocacia/TrtProcessosFonte.php) | `infosimples` | sim |

SEEU/TJTO permanece pendente por WAF; não ativar a fonte nacional como promessa de todo o TJTO.
CJF/TRF sem número regional na chave deve ter a abrangência confirmada no contrato, não inferida
a partir do nome. CEAT pode exigir regional/comarca; consultar seus parâmetros reais.

## CNJ — índices adicionais

| Fonte / implementação | Provider | `pronta()` em 07/10 |
|---|---|---|
| [improbidade](../../../app/Services/Consultas/Fontes/Advocacia/ImprobidadeFonte.php) | `cnj_improbidade` | sim |
| [mandado_prisao](../../../app/Services/Consultas/Fontes/Advocacia/MandadoPrisaoFonte.php) | `infosimples` | sim |

Contrato próprio: [CNJ improbidade](../cnj-improbidade/README.md). BNMP/mandados e improbidade
não são carteira processual integral. Banco de falências foi associado ao [TST](../tst/README.md) pela
classe/slug; quitação eleitoral ao [TSE](../tse/README.md), não a cada TRE por inferência.

## Ministério Público — fontes correlatas, não tribunais

Estas fontes também entram na revisão de certidões da UF quando fizerem parte da oferta.
MPF, MPT e MPSP não são Poder Judiciário; listá-los aqui evita atribuir suas certidões a um TJ.

| Fonte / implementação | Provider | `pronta()` em 07/10 |
|---|---|---|
| [certidao_mpt](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMptFonte.php) | `infosimples` | sim |
| [certidao_mpt_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMptDiretaFonte.php) | `mpt_certidoes` | sim |
| [certidao_mpf](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpfFonte.php) | `infosimples` | sim |
| [certidao_mpf_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpfDiretaFonte.php) | `rpa_mpf` | sim |
| [certidao_mpsp_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpspCivelFonte.php) | `rpa_mpsp` | sim |
| [certidao_mpsp_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoMpspCriminalFonte.php) | `rpa_mpsp` | sim |
| [mp_sp_inquerito_civil](../../../app/Services/Consultas/Fontes/Advocacia/MpSpInqueritoCivilFonte.php) | `infosimples` | sim |

## Limite do inventário

Foram revisadas também todas as chaves do registry para localizar fontes judiciais sem sigla
no nome. O conjunto final contém **192 fontes judiciais e correlatas** distribuídas sem
repetição. `pge_sp_cndt` pertence à PGE-SP fiscal, não ao TST/TJ; tribunais de contas, CARF,
CADE e cadastros/protestos são outras frentes e não foram convertidos em tribunais judiciais.
