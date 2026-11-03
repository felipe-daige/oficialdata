---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, catalogo, sefaz-ms]
---

# SEFAZ-MS — catálogo operacional

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md) · [Smokes](smokes.md) · [Todas as origens](../origens.md)

Fotografia do resolver e da configuração em **31/10/2026**, sem usuário, sem consulta à origem e
sem cobrança. "Selecionável" não garante sucesso nem dispensa requisitos do alvo, saldo, acordo ou
depósito. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [cnd_estadual](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaMsFonte.php) | `sefaz_ms_pndfis` | Próprio | **não** — gate `cnd_estadual_direta_ms` fechado | sim / sim, **pela `cnd_estadual`** | é o caminho direto: `CaminhoDiretoResolver::efetiva()` troca a instância para alvo `uf=MS` |

🔴 **A chave vendida é `cnd_estadual`, e não muda.** Esta fonte **não está no `FonteRegistry`**:
quem a devolve é o resolver, só para alvo de Mato Grosso do Sul e só com o gate aberto. Com o gate fechado —
que é o estado de hoje — a `cnd_estadual` de MS sai pela **InfoSimples**, a ~R$ 0,24 por ato.

| Item | Valor |
|---|---|
| Natureza técnica | HTTP com captcha de imagem próprio, resolvido por OCR comprado |
| Custo nosso por ato | **~R$ 0,015/ato (OCR)** |
| Preço ao cliente | `consultas.fontes.cnd_estadual` — **do produto, nunca do caminho** |
| Ato real registrado | ✅ certidão 210059/2026, 8,83 s — ver [smokes](smokes.md) |
| Tempo parametrizado | `consultas.tempos_fontes.cnd_estadual.sefaz_ms_pndfis` |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção depende da UF e do gate; ter par não significa fallback automático — **não há fallback pago**.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Spec do caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md) e [portais por UF](../sefaz-estaduais/portais-uf.md).

02/11,22h: caminhoAPI em manutenção reforçado e testado; prova real semPDF,pendente diagnóstico. Gate fechado,sem mudança comercial;prova e gasto no[ledger](smokes.md).

Atualização03/11,17h45: intenção nova com API privada de conta comum, checkpoint cifrado
e recuperação sóGET entregou o original vigente/arquivo/download200. Tentativa03:47 continua
indeterminada; outros alvos/desfechos/capacidade pendentes. Gasto individualCapSolver real
desconhecido; estimativaOCR histórica acima não é conciliação dessas tarefas. Gate fechado.
