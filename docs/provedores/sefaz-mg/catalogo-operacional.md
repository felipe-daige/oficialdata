---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, catalogo, sefaz-mg]
---

# SEFAZ-MG — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [sefaz_mg_cadin](../../../app/Services/Consultas/Fontes/Advocacia/SefazMgCadinFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [sefaz_mg_protesto](../../../app/Services/Consultas/Fontes/Advocacia/SefazMgProtestoFonte.php) | `siare_mg` | Próprio | sim | sim / sim | — |
| [cnd_estadual_direta_mg](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMgFonte.php) | `sefaz_mg_cdt` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `cnd_estadual` (condicional) |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.

## Atualização02/11 — CND estadual própria e API em manutenção

`cnd_estadual`,UF=MG, resolve o caminho próprio já ativo na web. NovaAPI
`cnd-estadual` somenteadmin/`integravel=false`, sem abertura de oferta ou alteração de
preço/cota. Dois alvos autorizados atravessaramHTTPS/filaapi/worker/arquivo/download;
identidade, escopo/ressalvas e custoR$0 externo no[ledger](smokes.md).
Tentativa única/reserva persistente são política exclusiva do canalAPI; não alteramweb.
Capacidade/disponibilidade sustentadas e validaçãoCADDI permanecem pendentes.
