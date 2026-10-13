---
status: em-andamento
atualizado: 2026-09-30
owner: Claude
tags: [verticais, icp, produto, kits]
---

# Verticais — o mesmo motor, três empacotamentos

> 🔴 **Ordem de comunicação (2026-09-30, decisão do Felipe, core do produto):** **advogado → imobiliária → contador.**
> Vitrine, landing, copy, onboarding e prioridade de feature falam primeiro com o advogado, depois com a
> imobiliária, por último com o contador. Nada da contabilidade é removido nem congelado: ela segue como
> canal de entrada (o contador assina qualquer plano e paga o monitoramento por CNPJ por cima).

> **Um motor, três clientes.** A camada de consultas, o breaker, o estorno e a persistência são os
> mesmos para todo mundo ([`../plataforma/camada-consultas/`](../plataforma/camada-consultas/README.md)).
> O que muda por vertical é **quem compra, o que vê primeiro e em que kit as fontes vêm agrupadas**.
>
> Estado medido em **2026-08-15** contra `User::VISOES`, `consulta_kits` e o blade da sidebar.

## As três, lado a lado

| | 🧾 **Contabilidade** | ⚖️ **Advocacia** | 🏢 **Imobiliária** |
|---|---|---|---|
| **Quem é o cliente** | Contador e escritório contábil | Advogado e escritório | Imobiliária (**não** o proprietário) |
| **Visão no código** | `contador` | `advogado` | `imobiliaria` |
| **A pergunta que responde** | "Meu cliente está regular com o fisco?" | "Contra quem estou litigando, e ele tem o quê?" | "Posso fechar negócio com essa pessoa?" |
| **Escopo das fontes** | **Fixo** — 6 pagas + cadastral grátis | **À la carte** — catálogo aberto | Kits fechados de dossiê |
| **Seção da sidebar que nasce aberta** | `FISCAL` | `DIREITO` | nenhuma (as duas recolhidas) |
| **Doc** | [`contabilidade.md`](contabilidade.md) | [`advocacia/`](advocacia/README.md) | [`imobiliaria.md`](imobiliaria.md) |

## Divisão de funções

O que **só** aparece em cada vertical, e o que é de todos.

### 🧾 Contabilidade — o acervo fiscal

Único vertical que **importa documento**. Trabalha sobre o que a empresa já declarou.

- Importação **EFD/SPED** e **XML** · Listagem, dashboard e catálogo de notas
- **Clearance DF-e** — o documento declarado × o que a SEFAZ diz
- **BI Fiscal** — cruzamentos, apuração, carga tributária
- Consulta CNPJ com **escada fixa**: cadastral grátis + CND Federal/Estadual/Municipal, CRF FGTS, CNDT, SINTEGRA

📘 [`contabilidade.md`](contabilidade.md) · produto em [`../produtos/consulta-cnpj/`](../produtos/consulta-cnpj/README.md)

### ⚖️ Advocacia — a parte contrária

Único vertical que **acompanha processo no tempo**. Trabalha sobre pessoas e litígio.

- **Monitoramento processual** — varredura, movimentações, prazos, vigilância da parte
- **Certidões** com registro canônico, validade e as duas trilhas assíncronas
- **Busca de Bens** — patrimônio rastreável de um CPF/CNPJ
- **Cálculos judiciais** — atualização de débito, custo de processo
- Consulta **à la carte**: o catálogo aberto de fontes, PF e PJ

📘 [`advocacia/`](advocacia/README.md)

### 🏢 Imobiliária — a contraparte do negócio

Não importa nada e não acompanha nada: **consulta pontual antes de assinar**.

- **Dossiê de compra e venda** — due diligence do vendedor, PF ou PJ
- **Dossiê de locação** — o inquilino
- Fontes do lado **imóvel**: SPU, CAR, SIGEF, matrícula no RI Digital
- Sem bureau de crédito — não existe nos 810 slugs do provedor

📘 [`imobiliaria.md`](imobiliaria.md)

### Transversal

Motor, cobrança, saúde das fontes, design system e a própria consulta avulsa não pertencem a
vertical nenhum — vivem em [`../plataforma/`](../plataforma/) e [`../produtos/`](../produtos/).
Vertical **empacota**, não implementa.

## Kits configurados

12 kits ativos em `consulta_kits`, agrupados pelo prefixo do slug:

| Vertical | Slug | Fontes |
|---|---|---:|
| ⚖️ Advocacia | `licitacao` · `contencioso` · `due-diligence` · `busca-de-bens` | 9 · 7 · 17 · 4 |
| 🧾 Contabilidade | `fiscal-gratuito` · `fiscal-validacao` · `fiscal-licitacao` · `fiscal-compliance` | 1 · 2 · 5 · 8 |
| 🏢 Imobiliária | `imobiliaria-vendedor-pj` · `imobiliaria-vendedor-pf` · `imobiliaria-locacao-inquilino` | 12 · 11 · 4 |
| Transversal | `complemento-sao-paulo` | 6 |

⚠️ **Os 12 têm `publico = 'todos'`.** A divisão por vertical existe no nome do kit e na sidebar,
**não na visibilidade**: hoje todo usuário vê todos os kits. Isso é decisão de produto em aberto, não
bug — mas quem for mexer precisa saber que o agrupamento acima é convenção de nome, não gate.

⚠️ **Dois kits chamados "Licitação"**, com escopos diferentes: `licitacao` (advocacia, 9 fontes) e
`fiscal-licitacao` (contabilidade, 5 fontes). Como ambos são visíveis para todos, aparecem juntos na
vitrine. Ao mexer em qualquer um, confira o slug — não o rótulo.

## Pedidos de cliente específicos

Nem todo doc aqui é ICP novo. [`utam.md`](utam.md) é plano de fases pra fechar gaps de cobertura
que um cliente (UTAM) pediu — cruza fontes de vários verticais, não cria visão nova.

## Regras que valem para todo vertical

- **Vertical não implementa fonte.** Fonte nova é 1 classe `Fonte` + normalizer + teste, e mora na
  plataforma. O vertical só decide se ela entra num kit e como é rotulada.
- **Kit nacional nunca carrega fonte estadual.** As fontes paulistas não têm `aplicavelPara()` e
  cobram devolvendo "nada consta" fora de SP — por isso `complemento-sao-paulo` é kit separado.
- **A visão é subtrativa, nunca proibitiva.** `DIREITO` e `FISCAL` são `<details>`; a visão só muda
  qual nasce aberta. Um clique abre, o Ctrl+K ignora a visão, a rota nunca foi gate de compra.
- **Persona ≠ visão.** `User::PERSONAS` tem 4 (`empresa`, `contador`, `advogado`, `imobiliaria`) e
  `User::VISOES` tem 3 — `empresa` é persona de cadastro, não de navegação.

## Forma dos arquivos

`advocacia/` é diretório porque tem 11 arquivos; `contabilidade.md` e `imobiliaria.md` são arquivo
único porque cabem em um. **A simetria das três vive aqui neste hub**, não na forma física — a regra
do projeto é diretório a partir de 2 arquivos, e promover arquivo em diretório é `mkdir` + `mv`.
