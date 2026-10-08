---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, skynet]
---

# Skynet — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [investigativa_cpf](../../../app/Services/Consultas/Fontes/Investigacao/InvestigativaCpfFonte.php) | `skynet` | Terceiro | sim | sim / fora da vitrine | — |
| [busca_cpf_por_nome](../../../app/Services/Consultas/Fontes/Investigacao/BuscaCpfPorNomeFonte.php) | `skynet` | Terceiro | sim | sim / sim | — |
| [titular_telefone](../../../app/Services/Consultas/Fontes/Investigacao/TitularTelefoneFonte.php) | `skynet` | Terceiro | sim | sim / sim | — |
| [titular_email](../../../app/Services/Consultas/Fontes/Investigacao/TitularEmailFonte.php) | `skynet` | Terceiro | sim | sim / sim | — |
| [confirmacao_veicular](../../../app/Services/Consultas/Fontes/Advocacia/ConfirmacaoVeicularFonte.php) | `skynet` | Terceiro | sim | sim / sim | — |

## Execuções por este intermediário

Chaves declaradas com este provider, embora a documentação da origem fique no órgão correspondente:

- `investigativa_cpf` → [skynet](../skynet/README.md).
- `busca_cpf_por_nome` → [skynet](../skynet/README.md).
- `titular_telefone` → [skynet](../skynet/README.md).
- `titular_email` → [skynet](../skynet/README.md).
- `confirmacao_veicular` → [skynet](../skynet/README.md).

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
