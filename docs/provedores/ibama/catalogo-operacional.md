---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, ibama]
---

# IBAMA — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [ibama_embargos](../../../app/Services/Consultas/Fontes/Advocacia/IbamaEmbargosFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [ibama_debitos](../../../app/Services/Consultas/Fontes/Advocacia/IbamaDebitosFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [ibama_regularidade](../../../app/Services/Consultas/Fontes/Advocacia/IbamaRegularidadeFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [ibama_autuacoes](../../../app/Services/Consultas/Fontes/Advocacia/IbamaAutuacoesFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
