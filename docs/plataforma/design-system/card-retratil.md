---
status: concluido
atualizado: 2026-07-14
owner: OficialData
tags: [plataforma, design-system, card-retratil]
---

# Card retrátil de certidões/fontes — componente DS único

**Task (2026-07-14):** toda exibição de certidão usa o MESMO padrão retrátil da view `/app/participante/{id}` (commit 2c6c6c5): card colapsado por padrão, badge de status visível no header, corpo abre por onclick inline (DS cache-robusto), modal de comprovante.

## Decisão

- Extrair o markup do card retrátil de `resources/views/autenticado/consulta/partials/detalhe-blocos.blade.php` para componente Blade **`<x-card-retratil>`** (`resources/views/components/card-retratil.blade.php`).
- `detalhe-blocos` (partial canônico, alimentado por `ResultadoDetalhePresenter`) passa a consumir o componente — zero mudança visual.
- Telas server-rendered novas: `ResultadoDetalhePresenter` + include `detalhe-blocos`.
- Telas JS client-rendered (central de alertas): emitem markup idêntico ao do componente.
- **Nunca reintroduzir tabela/lista bespoke de certidões.** Memória: `feedback_certidao_card_retratil_ds`.

## Contrato do componente

Props: `titulo` (string), `acento` (hex; borda esquerda 3px; opcional), `id` (auto se omitido).
Slots: `badges` (chips no header, ficam visíveis colapsado), `subheader` (linhas de preview sob o título), default = corpo colapsável.
Toggle: onclick inline (sem listener em JS-file), `aria-expanded`/`aria-controls`, chevron rotaciona, label "Ver tudo"/"Ocultar".

## Fases

- [x] Mapear exibições de certidão (consulta/lote, participante, risk, clearance regularidade = já no partial; minha-empresa = tabela; alertas show/central = listas bespoke)
- [x] Componente `<x-card-retratil>` (TDD)
- [x] Refactor `detalhe-blocos` usando o componente (suíte existente verde)
- [x] `/app/minha-empresa`: tabela de certidões → card "Certidões e Cadastros Fiscais" com include `detalhe-blocos` (controller monta `fontesConsulta`/`certidoesConsulta` via presenter; `montarCertidaoLinhas` morre)
- [x] `alertas/show` (`certidao_positiva`): lista → `<x-card-retratil>` por certidão
- [x] `alertas/show` (`certidao_vencendo`): saiu do renderer genérico → seção "Prazos das certidões" com `<x-card-retratil>` (paridade com o modal da central)
- [x] `alertas/central` JS (`renderCertidaoPositiva`/`renderCertidaoVencendo`): markup idêntico client-side
- [x] `monitoramento/historico` modal JS (CND Federal/FGTS/CNDT): cards retráteis
- [x] Varredura sistema inteiro (2ª passada, keywords largos: regularidade/CND/fgts/sintegra/badge) — sem gaps restantes
- [x] Suíte relacionada verde (271✓ batch final) + validação manual (F5) — pendente só o F5 do usuário

## Varredura — veredito por local (2026-07-14)

| Local | Situação |
|---|---|
| consulta/lote, participante, risk/show, clearance buscar-resultado + notas-resultado (`_regularidade-contraparte`) | ✅ partial `detalhe-blocos` → `<x-card-retratil>` |
| minha-empresa, alertas/show (positiva+vencendo), alertas/central JS, monitoramento/historico JS | ✅ convertidos nesta task |
| clearance/notas expansível (`_detalhes-nota-listagem`) + `nota.blade` | sem certidão (só itens/SEFAZ da nota) — nada a fazer |
| clientes/index, participantes-importados (`certidoes_badges`) | chips compactos em linha de tabela — sem corpo, ficam |
| bi/cruzamentos, risk/index, consulta/nova, monitoramento/planos, configuracoes | texto/label/filtro — ficam |
| inicio.js (radar feed), notas/dashboard (cards "Em breve") | decorativo/placeholder — ficam |
| reports/* + clearance/pdf (dompdf) | PDF estático — retrátil impossível, ficam |
| landing/blog | marketing — ficam |

## Testes

- `tests/Feature/DesignSystem/CardRetratilTest.php` (componente)
- `MinhaEmpresaTest` ajustado (cards no lugar da tabela)
- `AlertaDetalheGuiaTest`/novo teste do show
