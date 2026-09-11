---
status: em-andamento
atualizado: 2026-09-05
owner: OficialData
tags: [design-system, legibilidade, handoff]
---

# Handoff — legibilidade em todas as telas web

As **regras permanentes** já moraram no [README do design system](README.md) (§ *Piso de
legibilidade*). Este arquivo guarda só o que a migração de 2026-09-05 mediu e o que ficou aberto.
Ao fechar as pendências abaixo, apagar este arquivo e remover os links para ele.

## 1. O que foi feito

Migração da tipografia e da organização aprovadas em `/app/bens` para o restante do sistema web:
área autenticada, admin, partials, componentes, `resources/css/app.css`, site público,
documentação da API, páginas de erro, overrides de paginação e HTML montado em JavaScript.

Alterações estruturais, não só de tamanho:

- **Piso de 14 px** aplicado em Blade, CSS compartilhado, `<style>` inline e strings de JS.
- **`uppercase tracking-wide/wider/widest` removido** de rótulo, cabeçalho, badge e título
  (≈2.150 ocorrências): era o que fazia 14 px parecer 10 px.
- **`text-gray-400` → `text-gray-500`/`600`** em texto (≈750 ocorrências); em `<svg>` decorativo ficou.
- **Caixas revistas junto da fonte**: contador da sidebar e da topbar (16→20 px), avatar `--sm`
  (24→28 px), pílula de filtro mobile, chips de cobertura (`leading-none` → `leading-tight`),
  caixa de sigla de UF (24×32 → 28×40), colunas do gráfico do funil (12→18 px de largura,
  altura 140→170 px), selo "breve" da topbar, `truncate` → `break-words` em nome de item.
- **Canvas da investigação** (`autenticado/investigacao/canvas.blade.php`): 147 declarações de
  `font-size` elevadas e 18 `text-transform: uppercase` removidos. O layout do grafo mede
  `offsetHeight` real (`alturaDe()` em `public/js/investigacao.js`), então card mais alto
  reposiciona sozinho.
- **Site público**: 371 declarações elevadas em `public-site.css` e nos `<style>` das landings;
  `--step--1` da documentação da API foi de 0,815rem para 0,875rem.

## 2. Como foi medido

Render pelo kernel HTTP (sem login, sem chamada paga) → `npm run build` → Chromium via
`~/tools/cdp.js` com `Emulation.setDeviceMetricsOverride`. A sonda `.text-sm` precisa dar 14 px:
sem ela a folha não carregou e a medida não vale (foi assim que capturas antigas enganaram).

Varredura: todo elemento com **texto próprio**, visível, fora de `<svg>`, com `font-size < 14 px`;
mais `scrollWidth - clientWidth` do documento. Temas claro e escuro, 1440 px e 390 px.

**Resultado:** 110 páginas renderizadas — 78 medidas com folha carregada, 32 são redirect (301/302)
ou fragmento SPA sem layout, que só existem dentro da página que os consome. Uma segunda passada
abriu `[hidden]`, `.hidden`, `<details>` e `display:none` para medir modais, gavetas e acordeões.

Sem overflow horizontal e sem texto abaixo de 14 px, exceto as exceções da §3.

Testes: `BuscaDeBensTest` 67/421, `DadosTabelaTest`, `ListaLongaRetratilTest` e
`HistoricoNotasPreviewTest` passando. As duas últimas afirmavam classes antigas (`text-[11px]`,
`text-gray-400`) e passaram a afirmar as novas — asserção de texto/estrutura, não de classe morta.

## 3. Exceções deliberadas (as únicas abaixo de 14 px)

- **`components/marca-fonte.blade.php`** — placa com a sigla da fonte. É logotipo desenhado em CSS,
  `aria-hidden`, com o corpo calculado por `$fator` para preencher um quadrado fixo (28/38/44/58 px).
  Aparece 3× em `/app/consultas`, mais nos cards ocultos do catálogo e na vitrine pública.
  Aumentar a letra desmonta a marca; o nome da fonte está ao lado, em 14 px.
- **Lockup da marca** — `.brand-lockup__tagline` e `.sidebar__brand-text` em `app.css`: wordmark.
- **PDF e e-mail** (`**/*-pdf.blade.php`, `reports/`, `emails/`, `vendor/mail/`) — renderer próprio.

## 4. Aberto

- [ ] **Promover o conteúdo nas telas restantes.** A promoção a 16 px foi feita em processos,
  clientes, consultas, dashboard e monitoramento. Falta o resto das ~370 views — e em `/app/alertas`
  as linhas são montadas por JS depois do fetch, então não aparecem no render estático: precisam
  ser conferidas com sessão real.
- [ ] **Revisão visual humana.** A medição prova tamanho, contraste de escala e ausência de
  overflow; não prova gosto, ritmo nem hierarquia percebida. Percorrer as famílias no navegador
  logado, principalmente `/app/consultas`, `/app/investigacao` (canvas com grafo cheio) e admin.
- [ ] **Canvas com grafo real.** Os nós foram medidos por geometria e pelo contrato de
  `alturaDe()`; falta abrir uma investigação com muitos nós e conferir sobreposição e as arestas.
- [ ] **Sidebar recolhida (rail) — conferir a passada de mouse de verdade.** A morfologia foi
  medida copiando as regras de dentro do `@media (hover: hover)` e alternando `.sidebar--teclado`
  (mesmo caminho do `:hover`), com amostragem de 16 em 16 ms: alturas constantes, nada deslocando,
  larguras monotônicas nos dois sentidos. Falta a passada real: o `:hover` verdadeiro, o atraso de
  intenção de 80 ms e o mouse que atravessa a sidebar a caminho do conteúdo.
- [ ] **Fluxos que exigem interação de verdade**: formulários com erro de validação, modais que
  só existem depois de um POST, e telas de resultado de consulta paga.
- [ ] **`#etapas-barra` tem `margin: -1px`** em `/app/consultas` (decisão anterior, para cobrir uma
  emenda), e isso deixa `scrollWidth` 1 px maior que a viewport em 390 px. Não foi introduzido
  aqui; decidir se fica.
