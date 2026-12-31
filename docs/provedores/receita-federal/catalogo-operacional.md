---
status: em-andamento
atualizado: 2026-12-24
owner: OficialData
tags: [provedor, catalogo, receita-federal]
---

# Receita Federal — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [cadastro](../../../app/Services/Consultas/Fontes/CadastroFonte.php) | `minhareceita` | Terceiro | sim | fora da vitrine / sim | — |
| [cnd_federal](../../../app/Services/Consultas/Fontes/CndFederalFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `cnd_federal_direta` (condicional ao alvo/config) |
| [participacao_societaria](../../../app/Services/Consultas/Fontes/Advocacia/ParticipacaoSocietariaFonte.php) | `rfb_dump` | Próprio | sim | sim / sim | — |
| [cafir_imovel](../../../app/Services/Consultas/Fontes/Advocacia/CafirImovelFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [cib_imovel](../../../app/Services/Consultas/Fontes/Advocacia/CibImovelFonte.php) | `receita_cib` | Próprio (atendente no rpa-1, [cib.md](cib.md)) | sim (22/12/2026) | alvo é o imóvel (CIB ou cidade + inscrição) | [smokes 22/12](smokes.md) |
| [rfb_representacao_penal](../../../app/Services/Consultas/Fontes/Advocacia/RffpRepresentacaoPenalFonte.php) | `rfb_rffp` | Próprio (portal público, [rffp.md](rffp.md)) | sim (22/12/2026) | sim / sim | — |
| [nirf_imovel](../../../app/Services/Consultas/Fontes/Advocacia/NirfImovelFonte.php) | `infosimples` | Terceiro | não | não / não | → `nirf_imovel_direta` (fechada) |
| [receita_situacao_fiscal](../../../app/Services/Consultas/Fontes/Advocacia/SituacaoFiscalFonte.php) | `infosimples` | Terceiro | não | não / não | — |
| [cadastro_pf](../../../app/Services/Consultas/Fontes/Advocacia/CadastroPfFonte.php) | `infosimples` | Terceiro | sim | sim / fora da vitrine | — |
| [cnd_federal_direta](../../../app/Services/Consultas/Fontes/CndFederalDiretaFonte.php) | `rfb_certidoes` | Próprio | sim com o atendente do CIB vivo (22/12/2026) | fora da vitrine / fora da vitrine | Executa `cnd_federal` PF e PJ quando `pronta()`; [contrato](cnd-federal.md) |
| [cnd_obra](../../../app/Services/Consultas/Fontes/CndObraFonte.php) | `rfb_certidoes` | Próprio | não | não / não | — |
| [nirf_imovel_direta](../../../app/Services/Consultas/Fontes/NirfImovelDiretaFonte.php) | `rfb_certidoes` | Próprio (tipo ITR, 24/12/2026) | não: fora da liberação até a prova real | fora da vitrine / fora da vitrine | Executa `nirf_imovel` quando liberada, com NIRF/CIB de 8 caracteres; [contrato](cnd-federal.md) |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
