---
status: em-andamento
atualizado: 2027-01-02
owner: OficialData
tags: [provedor, catalogo, prefeituras]
---

# Prefeituras — seletor municipal — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [imoveis_iptu](../../../app/Services/Consultas/Fontes/Advocacia/ImoveisIptuFonte.php) | `stm_sao_luis` | Próprio | sim | sim / sim | nenhum; só São Luís/MA ([contrato](sao-luis-stm.md), 02/01/2027) |
| [cnd_municipal](../../../app/Services/Consultas/Fontes/CndMunicipalFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `cnd_municipal_direta` (condicional ao alvo/config) |
| [cnd_municipal_direta](../../../app/Services/Consultas/Fontes/Advocacia/CndMunicipalDiretaFonte.php) | `prefeitura_municipal` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `cnd_municipal` (condicional) |
| [cnd_imovel_municipal](../../../app/Services/Consultas/Fontes/Advocacia/CndImovelMunicipalFonte.php) | `prefeitura_imovel` (roteia a `tributos_web`, `pbh_cnd_online`, `sp_certidao_anonima`, `rio_certidao_fiscal`, `betha_cidadao_web`, `conam_cidadao`, `ecidade_matricula`, `cetil_cidadao`, `campinas_certidoes_web`, `siap_egov`, `dsf_siat`, `vitoria_tributario`, `thema_grp`) | Próprio | sim desde 28/11/2026 (gate em `advocacia.fontes_publicas_liberadas`); cidades por `ativo`: Vila Velha, BH, SP, Rio, Campinas, Sorocaba, Mauá, Vitória, Jacareí, Nilópolis, Japeri, Niterói, 2 do Cetil, 20 do Betha e 8 do Conam abertas; Cariacica, Serra, 4 cidades TW, 49 do Betha, 6 do Conam e 5 do Cetil fechadas (conferido em 01/12/2026) | vitrine em Registro de imóveis desde 28/11/2026 (cidade por lista, `imovel_prefeitura`) / API `certidao-iptu` e `certidao-iptu-{cidade}` para as cidades provadas | R2. Contratos em [tributos-web.md](tributos-web.md), [sp-certidao-imovel.md](sp-certidao-imovel.md), [pbh-cnd-online.md](pbh-cnd-online.md), [rio-certidao-fiscal.md](rio-certidao-fiscal.md), [betha-cidadao-web.md](betha-cidadao-web.md), [conam-cidadao.md](conam-cidadao.md), [campinas-certidoes-web.md](campinas-certidoes-web.md), [siap-egov.md](siap-egov.md), [dsf-siat.md](dsf-siat.md), [vitoria-tributario.md](vitoria-tributario.md), [thema-grp.md](thema-grp.md) |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
