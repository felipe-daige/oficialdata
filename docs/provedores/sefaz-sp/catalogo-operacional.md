---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, catalogo, sefaz-sp]
---

# SEFAZ-SP — catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, alvo `uf=SP` | Normal:`infosimples`,`sefaz/sp/certidao-debitos`;condicional:`sefaz_sp_certidao` | SIDEB em manutenção, gate fechado. Recuperação silenciosa04/11 falhou; autonomia sem login recorrente não atendida. Novo Chrome exclusivo05/11 com queda/reconexão/exclusão verificadas sem autenticação. Uma entrada diagnóstica própria agendada06h05, semlogin/emissão; causa/TTL, credencial oficial aplicável e fluxo autônomo pendentes. PerfisSP/PE preservados |

## Demais fontes preservadas — fotografia de07/10/2026

| Chave / implementação | Provider declarado | Natureza | Selecionável PF/PJ na fotografia |
|---|---|---|---|
| [sefaz_sp_cadin](../../../app/Services/Consultas/Fontes/Advocacia/SefazSpCadinFonte.php) | `infosimples` | Terceiro; fora do escopo SIDEB | sim/sim |

Fotografia histórica do registry/catálogo, sem nova chamada à origem. `pronta()` não prova
disponibilidade comercial, homologação ou custo. O [resolver](../../../app/Services/Consultas/CaminhoDiretoResolver.php)
decide os caminhos condicionais; conferir o catálogo runtime antes de prometer seleção.

O próprio mantém a chave comercial, sem registro duplicado no FonteRegistry. CNPJ próprio e Brasil Salomão
foram medidos; a guarda PHP exige hash/PDF/base/escopo e data pareada com o link da
origem. Ausência de contexto não vira validade presumida. CPF, demais terceiros, CPEN e volume sustentado
pendentes; contrato e provas no README/ledger, sem ampliar cobertura a partir do catálogo.

Preço e cota continuam nas autoridades comerciais (`CatalogoFontesAvulsas`,
`config/consultas.php` e planos). Não criar chave/card novo. Futuro gate fechado mantém a
revenda no roteamento normal; gate próprio aberto não terá fallback pago. Abertura conjunta
das novas UFs, conforme decisão de30/10. Gratuidade publicada da origem não é preço de venda.
