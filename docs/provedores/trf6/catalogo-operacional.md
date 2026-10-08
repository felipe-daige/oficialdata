---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, trf6]
---

# TRF6 — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_trf6_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CivelFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_trf6_civel_direta` (condicional ao alvo/config) |
| [certidao_trf6_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CriminalFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `certidao_trf6_criminal_direta` (condicional ao alvo/config) |
| [certidao_trf6_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CivelDiretaFonte.php) | `rpa_trf6` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_trf6_civel` (condicional) |
| [certidao_trf6_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CriminalDiretaFonte.php) | `rpa_trf6` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_trf6_criminal` (condicional) |
| [certidao_trf6_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6EleitoralFonte.php) | `rpa_trf6` | Próprio | sim | sim / fora da vitrine | — |
| [trf6_eproc_processos](../../../app/Services/Consultas/Fontes/Advocacia/Trf6EprocProcessosFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [trf6_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf6EprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
