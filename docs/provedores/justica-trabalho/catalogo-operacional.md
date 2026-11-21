---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, justica-trabalho]
---

# Justiça do Trabalho — fontes compartilhadas — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [ceat_trt](../../../app/Services/Consultas/Fontes/Advocacia/CeatTrtFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `ceat_trt_direta` (condicional ao alvo/config) |
| [ceat_trt_digital](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `ceat_trt_digital_direta` (condicional ao alvo/config) |
| [ceat_trt_digital_direta](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtDiretaFonte.php) | `pje_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `ceat_trt_digital` (condicional) |
| [ceat_trt_direta](../../../app/Services/Consultas/Fontes/Advocacia/CeatTrtDiretaFonte.php) | `ceat_direta` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `ceat_trt` (condicional) |
| [ceat_trt_digital_nacional_trt{1..24}](../../../app/Services/Consultas/Fontes/Advocacia/CeatDigitalTrtNacionalFonte.php) (13/11/2026) | `pje_certidoes` | Próprio | gate da `ceat_trt_digital_direta` | fora do catálogo (`FonteForaDoCatalogo`) | TRT fixo por chave; só a [busca processual nacional](../../plataforma/api/busca-processual-nacional.md) §10, atrás de `API_BUSCA_NACIONAL_CEAT_DIGITAL` |
| [trt_processos](../../../app/Services/Consultas/Fontes/Advocacia/TrtProcessosFonte.php) | `infosimples` | Terceiro | sim | fora da vitrine / fora da vitrine | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
