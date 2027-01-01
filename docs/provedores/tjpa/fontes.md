---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjpa]
---

# TJPA — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

| Chave | Canal e situação |
|---|---|
| `tjpa_processos_primeiro_grau` | Consulta processual própria de 1º grau. [Contrato](processos.md) |
| `certidao_tjpa_civel` | Distribuição estadual de feitos cíveis, tipo 1. Robô próprio `rpa_tjpa_certidoes`, fonte fechada por padrão. Entra no Kit da escritura do PA quando liberada. [Contrato e travas](certidoes.md#113--o-que-falta-para-ligar-e-o-custo-disso) |

### Dados da certidão cível

| Pessoa | Exige |
|---|---|
| PJ | CNPJ numérico e razão social, que pode vir da consulta cadastral. |
| PF | CPF, nome completo, nome da mãe, data de nascimento (`birthdate`), estado civil (`estado_civil`), nacionalidade brasileira (`nacionalidade`) e sigla da UF de nascimento (`uf_nascimento`). |

O preço de tabela começa em R$ 1,00 e o custo de referência do portão é R$ 0,05.
A negativa exige o PDF conferido. Processo encontrado vem com orientação de análise pela Central
de Certidão. A retirada posterior e a negativa cível do tipo 1 ainda não foram medidas.
