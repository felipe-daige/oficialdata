---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, catalogo, sefaz-sp]
---

# SEFAZ-SP — catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, alvo `uf=SP` | `infosimples`, `sefaz/sp/certidao-debitos` | SIDEB em descoberta, sem provider/fonte/gate SP |

## Demais fontes preservadas — fotografia de07/10/2026

| Chave / implementação | Provider declarado | Natureza | Selecionável PF/PJ na fotografia |
|---|---|---|---|
| [sefaz_sp_cadin](../../../app/Services/Consultas/Fontes/Advocacia/SefazSpCadinFonte.php) | `infosimples` | Terceiro; fora do escopo SIDEB | sim/sim |

Fotografia histórica do registry/catálogo, sem nova chamada à origem. `pronta()` não prova
disponibilidade comercial, homologação ou custo. O [resolver](../../../app/Services/Consultas/CaminhoDiretoResolver.php)
decide os caminhos condicionais; conferir o catálogo runtime antes de prometer seleção.

Preço e cota continuam nas autoridades comerciais (`CatalogoFontesAvulsas`,
`config/consultas.php` e planos). Não criar chave/card novo. Futuro gate fechado mantém a
revenda no roteamento normal; gate próprio aberto não terá fallback pago. Abertura conjunta
das novas UFs, conforme decisão de30/10. Gratuidade publicada da origem não é preço de venda.
