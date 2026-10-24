---
status: em-andamento
atualizado: 2026-10-24
owner: OficialData
tags: [provedor, catalogo, tjce]
---

# TJCE — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [tjce_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjceEsajPrimeiroGrauFonte.php) | `esaj` | Próprio | sim | sim / sim | — |
| [tjce_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjceEsajSegundoGrauFonte.php) | `esaj` | Próprio | sim | sim / sim | — |
| [tjce_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjcePjePrimeiroGrauFonte.php) | `tjce_pje` | Próprio (24/10/2026) | sim | fora da vitrine / fora da vitrine | monitoramento por número do `3…` e do `0…` migrado; ver [pje.md](pje.md) |
| [tjce_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjcePjeSegundoGrauFonte.php) | `tjce_pje` | Próprio (24/10/2026) | sim | fora da vitrine / fora da vitrine | recurso que mantém o número; ver [pje.md](pje.md) |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
