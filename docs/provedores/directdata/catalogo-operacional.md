---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, directdata]
---

# DirectData — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [vinculos_societarios](../../../app/Services/Consultas/Fontes/Advocacia/VinculosSocietariosFonte.php) | `directdata` | Terceiro | não | fora da vitrine / fora da vitrine | — |
| [historico_veicular](../../../app/Services/Consultas/Fontes/Advocacia/HistoricoVeicularFonte.php) | `directdata` | Terceiro | não | não / não | — |
| [obito](../../../app/Services/Consultas/Fontes/Advocacia/ObitoFonte.php) | `directdata` | Terceiro | não | fora da vitrine / fora da vitrine | — |
| [obito_parentescos](../../../app/Services/Consultas/Fontes/Advocacia/ObitoParentescosFonte.php) | `directdata` | Terceiro | não | fora da vitrine / fora da vitrine | — |

## Execuções por este intermediário

Chaves declaradas com este provider, embora a documentação da origem fique no órgão correspondente:

- `protestos` → [cenprot](../cenprot/README.md).
- `vinculos_societarios` → [directdata](../directdata/README.md).
- `historico_veicular` → [directdata](../directdata/README.md).
- `obito` → [directdata](../directdata/README.md).
- `obito_parentescos` → [directdata](../directdata/README.md).

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
