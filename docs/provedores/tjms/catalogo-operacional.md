---
status: em-andamento
atualizado: 2026-10-11
owner: OficialData
tags: [provedor, catalogo, tjms]
---

# TJMS — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjms](../../../app/Services/Consultas/Fontes/Advocacia/TjmsPedidoFonte.php) | `infosimples` | Terceiro | sim | não / sim | → `certidao_tjms_direta` (condicional ao alvo/config) |
| [certidao_tjms_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCivelDiretaFonte.php) | `eproc_certidoes` | Próprio | sim | fora da vitrine / fora da vitrine | Executa `certidao_tjms` (condicional) |
| [certidao_tjms_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCriminalFonte.php) | `saj_certidoes` | Próprio | sim | não / sim | — |
| [certidao_tjms_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjmsFalenciaFonte.php) | `eproc_certidoes` | Próprio | sim | não / sim | — |
| [certidao_tjms_crime_militar](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCrimeMilitarFonte.php) | `saj_certidoes` | Próprio | sim | não / sim | — |
| [certidao_tjms_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjmsInventariosFonte.php) | `eproc_certidoes` | Próprio | sim | não / sim | — |
| [tjms_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEsajSegundoGrauFonte.php) | `esaj` | Próprio | sim | sim / sim | — |
| [tjms_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEsajPrimeiroGrauFonte.php) | `esaj` | Próprio | sim | sim / sim | — |
| [tjms_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjms_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |

## Evidência e regras compartilhadas

- **PF em 11/10/2026:** modelos do SAJ existem para CPF, mas o catálogo operacional permanece sem liberação PF. Cível preparada no par comercial/direto; aceitação PF exige gate específico, protocolo próprio pronto e dados completos. Cível/criminal incluídas na composição dos relatórios, sem habilitar o tipo antecipadamente. Contrato e pendências na [ficha](README.md#certidoes-para-cpf--preparacao-em-11102026); registro [sem emissão](smokes.md#2026-10-11--preparacao-pf-sem-emissao).
- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
