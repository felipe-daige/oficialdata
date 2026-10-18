---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, catalogo, cnj]
---

# CNJ — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [improbidade](../../../app/Services/Consultas/Fontes/Advocacia/ImprobidadeFonte.php) | `cnj_improbidade` | Próprio | sim | sim / sim | — |
| [cnj_seeu_processos](../../../app/Services/Consultas/Fontes/Advocacia/CnjSeeuProcessosFonte.php) | `infosimples` | Terceiro | não | não / não | — |
| [mandado_prisao](../../../app/Services/Consultas/Fontes/Advocacia/MandadoPrisaoFonte.php) | `infosimples` | Terceiro | sim | sim / fora da vitrine | — |
| [datajud_historico](../../../app/Services/Consultas/Fontes/Advocacia/DataJudHistoricoFonte.php) | `datajud` | Próprio | sim | fora da vitrine / fora da vitrine | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.

## Investigação SEEU — 13/10/2026

Consulta pública oficial com controles GO positivos; fonte comercial mantém provider/gates existentes, sem caminho novo registrado. [Contrato](README.md#consulta-publica-seeu--13102026) · [Smoke](smokes.md#2026-10-13--seeu-publico-com-controles-go). Formulário acessível não prova saúde, venda, acesso a atos ou certidão.


## Caminho público por CNJ — 14/10/2026

`cnj_seeu_processos`: default `infosimples` por CPF/CNPJ; seleção opcional `CONSULTAS_CNJ_SEEU_PROVIDER=seeu_publico` executa somente CNJ com ficha/atos na mesma sessão. Exige `SEEU_PUBLICO_HABILITADO` e as liberações pública/sensível anteriores. Conector real medido, sem nova chave/card, cobertura geral TJGO ou PDPJ autenticado. [Contrato](README.md#seeu-público-próprio-por-cnj--14102026) · [Provas](smokes.md#2026-10-14--seeu-público-ficha-ajax-e-acervo-reais).


## PDPJ autenticado — 15/10/2026

Acesso Jus.br/PDPJ e resposta real de processo público TJGO por CNJ comprovados. Alvos de login `pdpjprocessos`/`pdpjseeu` no encadeamento existente; não são novas chaves comerciais. Sem renovação homologada, consulta criminal documental ou conector comercial PDPJ. Provider/gates da chave `cnj_seeu_processos` preservados. [Contrato e limites](README.md#pdpjjusbr-autenticado--15102026) · [Ledger](smokes.md#2026-10-15--pdpj-autenticado-e-consulta-tjgo).
