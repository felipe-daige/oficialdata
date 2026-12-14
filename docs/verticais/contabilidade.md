---
status: congelado
atualizado: 2026-12-10
owner: Claude
tags: [verticais, contabilidade, contador, fiscal]
---

Em 10/12/2026, a navegação passou a priorizar consultas e investigação. Administradores mantêm acesso às rotas fiscais para atender pedidos de exportação.

# Vertical Contabilidade

> **ICP:** contador e escritório contábil, atendendo carteira de clientes PJ.
> **Visão no código:** `contador` (`User::VISOES`). **Label:** "Contador".
> Comparação com os outros dois verticais: [`README.md`](README.md).
>
> Estado medido em **2026-08-15**.

## O que distingue este vertical

É o **único que importa documento**. Advocacia e imobiliária consultam pessoas; a contabilidade
trabalha sobre o acervo que a empresa já declarou — SPED e XML — e cruza esse acervo com o que as
fontes oficiais dizem.

Por isso a sidebar nasce com a seção `FISCAL` aberta e a `DIREITO` recolhida
(`User::VISOES_SEM_DIREITO` inclui `contador`).

## Escada de fontes — escopo FIXO

Diferente da advocacia, aqui o catálogo **não é à la carte**. São 6 fontes pagas mais o cadastral
grátis, e não se acrescenta fonte a esta escada — fonte nova vai para o catálogo aberto do vertical
advocacia. Todas conferidas com `pronta() === true`:

| Fonte | Chave | Origem |
|---|---|---|
| Cadastral (grátis) | `cadastro` | minhareceita.org |
| CND Federal | `cnd_federal` | `receita-federal/pgfn` |
| CND Estadual | `cnd_estadual` | `sefaz/certidao-debitos` |
| CND Municipal | `cnd_municipal` | `pref/{uf}/{cidade}/cnd` |
| CRF FGTS | `crf_fgts` | `caixa/regularidade` |
| CNDT | `cndt` | `tribunal/tst/cndt` |
| SINTEGRA | `sintegra` | `sintegra/unificada` |

**CGU CNC e CNJ Improbidade saíram desta escada em 2026-07-07.** `cgu_cnc` voltou a existir como
classe, mas pelo vertical advocacia — não é deste produto. `cnj_improbidade` não existe.

Contrato de cada origem: [`../provedores/infosimples/README.md`](../provedores/infosimples/README.md).

## Kits

| Kit | Slug | Fontes |
|---|---|---:|
| Cadastral do Contador (grátis) | `fiscal-gratuito` | 1 |
| Validação | `fiscal-validacao` | 2 |
| Licitação | `fiscal-licitacao` | 5 |
| Compliance | `fiscal-compliance` | 8 |

⚠️ Existe um kit `licitacao` **do vertical advocacia**, com 9 fontes e outro escopo. Como todos os
kits estão com `publico = 'todos'`, os dois aparecem na mesma vitrine — confira o slug, não o rótulo.

## Superfícies do produto

| Função | Doc |
|---|---|
| Consulta CNPJ — lote, resultado, histórico | [`../produtos/consulta-cnpj/`](../produtos/consulta-cnpj/README.md) |
| Monitoramento contínuo de participantes | [`../produtos/consulta-cnpj/monitoramento-continuo/`](../produtos/consulta-cnpj/monitoramento-continuo/README.md) |
| Importação EFD (SPED) | [`../produtos/importacao-efd/`](../produtos/importacao-efd/README.md) |
| Importação XML | [`../produtos/importacao-xml/`](../produtos/importacao-xml/README.md) |
| Notas fiscais — listagem, dashboard, resumo | [`../produtos/notas-fiscais/`](../produtos/notas-fiscais/README.md) |
| Catálogo × itens de nota | [`../produtos/catalogo-itens/`](../produtos/catalogo-itens/README.md) |
| Clearance DF-e — declarado × SEFAZ | [`../produtos/clearance/`](../produtos/clearance/README.md) |
| BI Fiscal — cruzamentos e apuração | [`../produtos/bi/`](../produtos/bi/README.md) |
| Score Fiscal e alertas | [`../produtos/score-risco/`](../produtos/score-risco/README.md) |

## Regras deste vertical

- **A escada é fixa.** Pedido de "adicionar mais uma fonte ao Compliance" é pedido de kit à la carte,
  não de mexer na escada — foi essa disciplina que manteve o produto do contador legível.
- **Regime tributário nunca fica "Não informado".** Quando a RFB não publica, o
  `RegimeEstimadoResolver` assume e a exibição vem marcada "(estimado)"; estimativa **nunca**
  sobrescreve regime real. Spec: [`../plataforma/camada-consultas/regime-estimado.md`](../plataforma/camada-consultas/regime-estimado.md).
- **Certidão tem um classificador só:** `App\Support\CertidaoBadge`. "Negativa" e "Positiva com
  efeitos de negativa" são REGULARES; só "Positiva" pura é irregular. Nenhuma view monta badge por
  conta própria.
- **CND Federal `611` é INDETERMINADO, nunca irregular** — significa que a origem não conseguiu
  emitir, não que há débito. Preservar a mensagem original.

## Aberto

- O material comercial deste vertical (preço, pitch, landing) ainda vive em
  [`../comercial/`](../comercial/precos-planos/README.md) sem recorte por persona.
- Kits sem gate por vertical (`publico = 'todos'`) — decisão de produto em aberto, ver
  [`README.md`](README.md).

## Log

- **2026-08-15** — Vertical criado. Era o único dos três sem doc próprio: o material estava
  espalhado entre `produtos/consulta-cnpj/` e `comercial/`, e o hub de verticais listava
  `contador/` como "(a criar)".
