---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjsp]
---

# TJSP — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjsp](../../../app/Services/Consultas/Fontes/Advocacia/TjspPedidoCertidaoFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_direta` (condicional ao alvo/config) |
| [certidao_tjsp_civel_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCertidaoCivelSegundoGrauFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_civel_2grau_direta` (condicional ao alvo/config) |
| [certidao_tjsp_criminal_eproc](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_criminal_eproc_direta` (condicional ao alvo/config) |
| [certidao_tjsp_criminal_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalSegundoGrauFonte.php) | `requerimento_email` | Assistido / e-mail | não | fora da vitrine / fora da vitrine | — |
| [certidao_tjsp_falencias](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_falencias_direta` (condicional ao alvo/config) |
| [certidao_tjsp_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosFonte.php) | `infosimples` | Terceiro | sim | sim / fora da vitrine | → `certidao_tjsp_inventarios_direta` (condicional ao alvo/config) |
| [certidao_tjsp_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_civel_direta` (condicional ao alvo/config) |
| [certidao_tjsp_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_criminal_direta` (condicional ao alvo/config) |
| [certidao_tjsp_execucao_penal](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_tjsp_execucao_penal_direta` (condicional ao alvo/config) |
| [certidao_tjsp_falencias_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasDiretaFonte.php) | `saj_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_falencias` (condicional) |
| [certidao_tjsp_inventarios_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosDiretaFonte.php) | `saj_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_inventarios` (condicional) |
| [certidao_tjsp_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoDiretaFonte.php) | `saj_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_civel` (condicional) |
| [certidao_tjsp_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalDiretaFonte.php) | `saj_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_criminal` (condicional) |
| [certidao_tjsp_execucao_penal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalDiretaFonte.php) | `saj_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_execucao_penal` (condicional) |
| [certidao_tjsp_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelEprocDiretaFonte.php) | `eproc_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp` (condicional) |
| [certidao_tjsp_civel_2grau_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelSegundoGrauEprocDiretaFonte.php) | `eproc_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_civel_2grau` (condicional) |
| [certidao_tjsp_criminal_eproc_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocDiretaFonte.php) | `eproc_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjsp_criminal_eproc` (condicional) |
| [tjsp_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajPrimeiroGrauFonte.php) | `esaj` | Próprio | sim | sim / sim | Executa `tjsp_primeiro_grau` (condicional) |
| [tjsp_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajSegundoGrauFonte.php) | `esaj` | Próprio | sim | sim / sim | Executa `tjsp_segundo_grau` (condicional) |
| [tjsp_eproc_distribuicao](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoFonte.php) | `eproc_distribuicao` | Próprio; fora da liberação desde 02/12/2026 (só abre resultados antigos) | não | não / não | — |
| [tjsp_eproc_distribuicao_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoPrimeiroGrauFonte.php) | `eproc_distribuicao` | Próprio (índice, 1º grau) | sim | sim / sim | — |
| [tjsp_eproc_distribuicao_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoSegundoGrauFonte.php) | `eproc_distribuicao` | Próprio (índice, 2º grau) | sim | sim / sim | — |
| [tjsp_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocPrimeiroGrauFonte.php) | `tjsp_eproc` | Próprio | sim (01/12/2026) | sim / sim | — |
| [tjsp_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocSegundoGrauFonte.php) | `tjsp_eproc` | Próprio | sim (01/12/2026) | sim / sim | — |
| [tjsp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspPrimeiroGrauFonte.php) | `infosimples` | Terceiro | sim | fora da vitrine / fora da vitrine | → `tjsp_esaj_primeiro_grau` (condicional ao alvo/config) |
| [tjsp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspSegundoGrauFonte.php) | `infosimples` | Terceiro | sim | fora da vitrine / fora da vitrine | → `tjsp_esaj_segundo_grau` (condicional ao alvo/config) |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
