---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# DF — catálogo operacional

[Contrato parcial](README.md) · [Ledger](smokes.md)

| Chave vendida | Origem | Executor vigente | Caminho próprio |
|---|---|---|---|
| `cnd_estadual`, `uf=DF` | Secretaria de Economia do Distrito Federal | `sefaz_df_certidao` com gate e URL do atendente | DF3020 no nó CJF, aberto em 08/12/2026 para CNPJ. Negativa com ou sem ressalva cadastral |

O `CaminhoDiretoResolver` seleciona a execução conforme a UF, o alvo e a configuração.
Na web, a fonte de revenda da InfoSimples mantém o slug `sefaz/df/certidao-debitos`.
A API do DF usa exclusivamente o caminho próprio.
Ver [contrato da certidão de débitos](certidao-debitos.md) e [provas](smokes.md) para os limites de cobertura.
