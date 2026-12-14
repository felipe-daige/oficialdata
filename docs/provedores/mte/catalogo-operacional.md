---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, catalogo, mte]
---

# MTE — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [mte_certidao_debitos](../../../app/Services/Consultas/Fontes/Advocacia/MteCertidaoDebitosFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `mte_certidao_debitos_direta` (condicional ao alvo/config) |
| [mte_certidao_debitos_direta](../../../app/Services/Consultas/Fontes/Advocacia/MteCertidaoDebitosDiretaFonte.php) | `mte_sit` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `mte_certidao_debitos` (condicional) |
| [sit_trabalho_escravo](../../../app/Services/Consultas/Fontes/Advocacia/SitTrabalhoEscravoFonte.php) | `infosimples` ou `listas_publicas` (`CONSULTAS_SIT_TRABALHO_ESCRAVO_PROVIDER`) | Terceiro ou base própria | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
