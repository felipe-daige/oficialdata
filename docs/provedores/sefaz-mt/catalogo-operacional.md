---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, catalogo, sefaz-mt]
---

# SEFAZ-MT — catálogo operacional

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md) · [Smokes](smokes.md) · [Todas as origens](../origens.md)

O resolver seleciona `sefaz_mt_cnd` para a chave `cnd_estadual` e a UF MT conforme o canal.
O gate do caminho próprio foi aberto em 10/11/2026 e continuava configurado em 15/12.
A rota `/v1/consultas/cnd-estadual-mt` está registrada. Para disponibilidade funcional,
consultar o [ledger](smokes.md).

| Chave | Implementação | Provider | Natureza |
|---|---|---|---|
| `cnd_estadual`, UF MT | [CndEstadualDiretaMtFonte](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMtFonte.php) | `sefaz_mt_cnd` | Caminho próprio selecionado pelo `CaminhoDiretoResolver` |

| Item | Valor |
|---|---|
| Natureza técnica | Provider HTTP e emissão assíncrona no contrato histórico. No lote 1535, a recusa antecedeu o formulário. |
| Custo nosso por ato | **R$ 0** |
| Preço ao cliente | `consultas.fontes.cnd_estadual` — **do produto, nunca do caminho** |
| Ato real registrado | ✅ CND 0065617687, 31,13 s — ver [smokes](smokes.md) |
| Tempo parametrizado | `consultas.tempos_fontes.cnd_estadual.sefaz_mt_cnd` |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção depende da UF e do gate; ter par não significa fallback automático — **não há fallback pago**.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Spec do caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md) e [portais por UF](../sefaz-estaduais/portais-uf.md).

02/11,22h: caminhoAPI em manutenção reforçado e testado; original real entregue. Gate fechado,sem mudança comercial;prova e gasto no[ledger](smokes.md).
