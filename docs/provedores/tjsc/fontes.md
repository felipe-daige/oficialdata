---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjsc]
---

# TJSC — inventário de fontes

[Visão geral](README.md)

Atualização local de 31/12/2026. As duas chaves cíveis próprias ficam fora do registro com as travas fechadas. [Condições de abertura](certidoes.md).

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjsc](../../../app/Services/Consultas/Fontes/Advocacia/TjscPedidoCertidaoFonte.php) | `infosimples` | Certidão | não | — | — / — / — |
| [certidao_tjsc_civel_1g](../../../app/Services/Consultas/Fontes/Advocacia/TjscCivelEprocFonte.php) | `eproc_certidoes` | Próprio, cível de 1º grau | não | não / não | [Contrato](certidoes.md) |
| [certidao_tjsc_civel_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjscCivelEprocFonte.php) | `eproc_certidoes` | Próprio, cível de 2º grau | não | não / não | [Contrato](certidoes.md) |
| [tjsc_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjscEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjsc_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjscEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |
