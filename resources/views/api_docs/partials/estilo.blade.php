{{--
    A linguagem visual da documentação pública — tokens, tipografia e componentes.

    🔴 **Um arquivo, três páginas.** `/guia`, `/docs` e `/docs/{slug}` leem daqui. Enquanto cada
    página trouxesse o seu `<style>`, a terceira já teria um verde diferente das outras duas — e
    ninguém perceberia, porque elas não ficam lado a lado na tela.

    ══ As três camadas, e por que são três ══

    1. **Tokens** (`:root`) — valem no documento inteiro. Claro, escuro por `prefers-color-scheme`
       e escuro forçado por `[data-theme]`, os três, porque o visitante que não escolheu tema é a
       maioria e é ele que cai no ramo sem marcação nenhuma.

    2. **Prosa** (`.guia`) — ESCOPADA. São seletores de elemento (`h2`, `p`, `table`), e soltos no
       documento eles pintariam também a view compartilhada de cada fonte, que já resolve
       heading e tabela por conta própria. Escopo aqui não é organização: é o que impede duas
       regras de tipografia disputarem o mesmo `<h2>`.

    3. **A view compartilhada** (`.docs-repaint` + tokens `--api-*`) — a camada que existe porque
       `autenticado/apis/doc.blade.php` **serve dois hosts**. Ela é a mesma view em `/docs/{slug}`
       e em `/app/apis/{slug}`, e ali dentro do app ela precisa continuar DANFE. Duplicar as 956
       linhas para ter uma versão pública criaria a segunda verdade que a `EspecificacaoApi`
       existe para matar, e a cópia divergiria no primeiro parâmetro novo. Então o host público
       repinta os neutros do Tailwind por token, e a área logada não é tocada.

       ⚠️ O preço disto: classe de cor NOVA na view compartilhada não nasce mapeada — ela aparece
       aqui em cinza do Tailwind, no meio da paleta do documento. Quem mexer lá e usar um
       `text-*`/`bg-*` que não esteja nesta lista precisa acrescentá-lo.
--}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Serif:wght@400;600;700&display=swap">

<style>
  /* ═══════════ 1 · tokens ═══════════ */

  :root {
    --ground:      #F6F8F9;
    --surface:     #FFFFFF;
    --surface-alt: #EFF3F4;
    --ink:         #16202B;
    --ink-soft:    #4A5C6B;
    --ink-faint:   #7E8F9B;
    --rule:        #DCE3E7;
    --rule-strong: #C3CED4;
    --accent:      #0F6B5C;
    --accent-soft: #E4F0EC;
    --money:       #B45309;
    --money-soft:  #FBF0E0;
    --danger:      #9F1239;
    --danger-soft: #FBE9EE;
    --code-bg:     #12262C;
    --code-ink:    #DCE8E6;

    /* Tintas da view compartilhada de fonte — as que não se derivam das de cima. Ver seção 4. */
    --api-sobre-acao:         #FFFFFF;
    --api-atencao-bg:         #FBF6EC;
    --api-atencao-borda:      #E8D5B0;
    --api-atencao-texto:      #8A4409;
    --api-ok-bg-suave:        #EEF6F3;
    --api-ok-borda:           #BEDCD4;
    --api-critico-bg-suave:   #FBEFF2;
    --api-critico-borda:      #EFC9D3;
    --api-codigo-cabecalho:   #193238;
    --api-codigo-borda:       #22434A;
    --api-codigo-borda-forte: #35595F;

    /* Largura da casca INTEIRA — cabeçalho, faixa de aviso, rodapé, guia e a view compartilhada de
       fonte leem daqui. Está em 1320 e não em 1180 por causa da página de fonte: lá dentro a mesma
       linha carrega índice (190) + prosa + painel de código (340), e a 1180 sobravam 486px medidos
       para o texto — coluna de leitura espremida entre duas colunas de serviço. Trocar num lugar só
       é o ponto de ter o token: as cinco medidas continuam batendo entre si. */
    --doc-largura: 1320px;

    --measure: 68ch;
    --step--1: 0.875rem;
    --step-0:  1rem;
    --step-1:  1.22rem;
    --step-2:  1.55rem;
    --step-3:  2.05rem;
    --step-4:  2.7rem;

    color-scheme: light;
  }

  @media (prefers-color-scheme: dark) {
    :root:not([data-theme="light"]) {
      --ground:      #10161B;
      --surface:     #171F26;
      --surface-alt: #1E282F;
      --ink:         #E6ECEF;
      --ink-soft:    #A3B4BF;
      --ink-faint:   #7A8B96;
      --rule:        #2A363F;
      --rule-strong: #3B4952;
      --accent:      #57B7A4;
      --accent-soft: #16302C;
      --money:       #E0973F;
      --money-soft:  #33260F;
      --danger:      #E8809B;
      --danger-soft: #331520;
      --code-bg:     #0C181C;
      --code-ink:    #CFE0DD;

      --api-sobre-acao:         #06201C;
      --api-atencao-bg:         #241D10;
      --api-atencao-borda:      #4A3A1C;
      --api-atencao-texto:      #E7C08A;
      --api-ok-bg-suave:        #132824;
      --api-ok-borda:           #245247;
      --api-critico-bg-suave:   #2A161C;
      --api-critico-borda:      #54202E;
      --api-codigo-cabecalho:   #122A2F;
      --api-codigo-borda:       #1E3A3F;
      --api-codigo-borda-forte: #2F565C;

      color-scheme: dark;
    }
  }

  :root[data-theme="dark"] {
    --ground:      #10161B;
    --surface:     #171F26;
    --surface-alt: #1E282F;
    --ink:         #E6ECEF;
    --ink-soft:    #A3B4BF;
    --ink-faint:   #7A8B96;
    --rule:        #2A363F;
    --rule-strong: #3B4952;
    --accent:      #57B7A4;
    --accent-soft: #16302C;
    --money:       #E0973F;
    --money-soft:  #33260F;
    --danger:      #E8809B;
    --danger-soft: #331520;
    --code-bg:     #0C181C;
    --code-ink:    #CFE0DD;

    --api-sobre-acao:         #06201C;
    --api-atencao-bg:         #241D10;
    --api-atencao-borda:      #4A3A1C;
    --api-atencao-texto:      #E7C08A;
    --api-ok-bg-suave:        #132824;
    --api-ok-borda:           #245247;
    --api-critico-bg-suave:   #2A161C;
    --api-critico-borda:      #54202E;
    --api-codigo-cabecalho:   #122A2F;
    --api-codigo-borda:       #1E3A3F;
    --api-codigo-borda-forte: #2F565C;

    color-scheme: dark;
  }

  /* ═══════════ 2 · base ═══════════ */

  body.docs {
    background: var(--ground);
    color: var(--ink);
    font-family: var(--font-sans);
    font-size: var(--step-0);
    line-height: 1.65;
    -webkit-font-smoothing: antialiased;
  }

  .docs ::selection { background: var(--accent-soft); color: var(--ink); }
  .docs :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; border-radius: 2px; }

  /* Cabeçalho e rodapé do host, comuns às três páginas. */

  .docs-top {
    font-family: var(--font-sans, Inter, system-ui, sans-serif);
    position: sticky;
    top: 0;
    z-index: 40;
    background: color-mix(in srgb, var(--ground) 88%, transparent);
    backdrop-filter: blur(8px);
    border-bottom: 1px solid var(--rule);
  }

  .docs-top__in {
    max-width: var(--doc-largura);
    margin: 0 auto;
    padding: 0 clamp(1rem, 4vw, 2.5rem);
    height: 3.4rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.5rem;
  }

  .docs-brand {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    text-decoration: none;
    color: var(--ink);
    min-width: 0;
  }
  .docs-brand img { height: 1.5rem; width: 1.5rem; border-radius: 5px; }
  .docs-brand b { font-weight: 600; font-size: 0.95rem; }

  .docs-ver {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 0.875rem;
    color: var(--ink-faint);
    border: 1px solid var(--rule-strong);
    border-radius: 2px;
    padding: 0.1rem 0.35rem;
    flex: none;
  }

  .docs-nav {
    display: flex;
    align-items: center;
    gap: 1.15rem;
    font-size: 0.875rem;
    flex: none;
  }
  .docs-nav a { color: var(--ink-soft); text-decoration: none; }
  .docs-nav a:hover { color: var(--ink); }
  .docs-nav a[aria-current="page"] { color: var(--accent); font-weight: 600; }

  .docs-cta {
    background: var(--accent);
    /* Texto escuro sobre o teal do tema escuro: branco ali dava ~2,3:1, e o rótulo do único botão
       da casca não pode ser o pior contraste da página. */
    color: var(--api-sobre-acao, #fff) !important;
    border-radius: 3px;
    padding: 0.34rem 0.8rem;
    font-weight: 600;
  }
  .docs-cta:hover { filter: brightness(1.08); }

  .docs-nav a { min-height: 44px; display: inline-flex; align-items: center; white-space: nowrap; }
  .docs-nav .theme-toggle { width: 44px; height: 44px; flex: none; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--rule); border-radius: 6px; background: var(--surface); color: var(--ink); }
  .docs-nav .theme-toggle svg { width: 20px; height: 20px; flex: none; }
  .docs-nav .theme-toggle__sun { display: none; }
  :root[data-theme="dark"] .docs-nav .theme-toggle__sun { display: block; }
  :root[data-theme="dark"] .docs-nav .theme-toggle__moon { display: none; }
  .docs-nav__links { display: contents; }
  .docs-nav a:focus-visible, .docs-brand:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }

  @media (max-width: 767px) {
    .docs-top__in { height: auto; padding: 0.5rem 1rem 0; display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 0 0.5rem; }
    .docs-brand { grid-column: 1; grid-row: 1; min-height: 44px; }
    .docs-brand img { flex: none; }
    .docs-brand b { font-size: 1rem; }
    .docs-ver { display: none; }
    .docs-nav { display: contents; }
    .docs-nav > button { grid-column: 2; grid-row: 1; }
    .docs-nav .docs-cta { grid-column: 3; grid-row: 1; padding: 0 0.7rem; }
    .docs-nav__links { grid-column: 1 / 4; grid-row: 2; display: flex; justify-content: space-between; gap: 0.5rem; border-top: 1px solid var(--rule); margin-top: 0.4rem; }
    .docs-nav__guia { order: 1; }
    .docs-nav__referencia { order: 2; }
    .docs-nav .docs-nav__precos { order: 3; color: var(--accent); font-weight: 600; }
    .docs-nav .docs-nav__openapi { display: none; }
  }

  .docs-foot {
    border-top: 1px solid var(--rule);
    margin-top: 4rem;
    background: var(--surface);
  }
  .docs-foot__in {
    max-width: var(--doc-largura);
    margin: 0 auto;
    padding: 1.6rem clamp(1rem, 4vw, 2.5rem);
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 1.5rem;
    font-size: 0.875rem;
    color: var(--ink-faint);
  }
  .docs-foot__in a { color: var(--ink-soft); text-decoration: none; }
  .docs-foot__in a:hover { color: var(--ink); }

  .docs-aviso {
    max-width: var(--doc-largura);
    margin: 1.5rem auto 0;
    padding: 0 clamp(1rem, 4vw, 2.5rem);
  }
  .docs-aviso > p {
    border-left: 3px solid var(--money);
    background: var(--api-atencao-bg);
    color: var(--ink);
    border-radius: 0 3px 3px 0;
    padding: 0.8rem 1.1rem;
    font-size: 0.875rem;
    line-height: 1.55;
    margin: 0;
  }
  .docs-aviso code {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    background: var(--surface) !important;
    color: var(--ink);
    padding: 0.1em 0.35em;
    border-radius: 3px;
  }

  /* ═══════════ 3 · prosa (escopada) ═══════════ */

  .guia { --measure: 68ch; }

  .guia .page {
    display: grid;
    grid-template-columns: 1fr;
    max-width: var(--doc-largura);
    margin: 0 auto;
    padding: 0 clamp(1rem, 4vw, 2.5rem) 5rem;
  }
  @media (min-width: 1080px) {
    .guia .page { grid-template-columns: 15rem 1fr; column-gap: 3.5rem; }
    .guia .masthead { grid-column: 1 / -1; }
  }

  .guia .masthead {
    padding: clamp(2.5rem, 7vw, 4.5rem) 0 2.5rem;
    border-bottom: 2px solid var(--ink);
  }

  .guia .eyebrow {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: var(--step--1);
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--accent);
    margin: 0 0 1.1rem;
  }

  .guia .masthead h1 {
    font-family: "IBM Plex Serif", ui-serif, Georgia, serif;
    font-size: var(--step-4);
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: -0.02em;
    text-wrap: balance;
    margin: 0 0 1rem;
  }

  .guia .lede {
    font-size: var(--step-1);
    color: var(--ink-soft);
    max-width: var(--measure);
    margin: 0 0 2rem;
    text-wrap: pretty;
  }

  .facts {
    display: flex;
    flex-wrap: wrap;
    border: 1px solid var(--rule);
    border-radius: 3px;
    background: var(--surface);
    overflow: hidden;
  }
  .fact { flex: 1 1 11rem; padding: 0.9rem 1.1rem; border-right: 1px solid var(--rule); }
  .fact:last-child { border-right: 0; }
  .fact dt {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 0.875rem;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--ink-faint);
    margin: 0 0 0.3rem;
  }
  .fact dd { margin: 0; font-weight: 600; font-variant-numeric: tabular-nums; font-size: 0.95rem; }

  .rail { display: none; }
  @media (min-width: 1080px) {
    .rail {
      display: block;
      position: sticky;
      top: 4.8rem;
      align-self: start;
      padding-top: 3rem;
      max-height: calc(100vh - 6.5rem);
      overflow-y: auto;
    }
    .rail ol {
      list-style: none;
      margin: 0;
      padding: 0;
      display: flex;
      flex-direction: column;
      gap: 0.1rem;
      border-left: 1px solid var(--rule);
    }
    .rail a {
      display: block;
      padding: 0.32rem 0 0.32rem 0.9rem;
      margin-left: -1px;
      border-left: 2px solid transparent;
      color: var(--ink-soft);
      text-decoration: none;
      font-size: 0.875rem;
      line-height: 1.35;
    }
    .rail a:hover { color: var(--ink); border-left-color: var(--rule-strong); }
    .rail a.is-current { color: var(--accent); border-left-color: var(--accent); font-weight: 600; }
  }

  .guia .corpo { padding-top: 3rem; min-width: 0; }
  .guia .corpo section { margin-bottom: 4rem; scroll-margin-top: 4.5rem; }

  .guia h2 {
    font-family: "IBM Plex Serif", ui-serif, Georgia, serif;
    font-size: var(--step-3);
    font-weight: 700;
    letter-spacing: -0.015em;
    line-height: 1.15;
    text-wrap: balance;
    margin: 0 0 0.4rem;
    padding-bottom: 0.6rem;
    border-bottom: 1px solid var(--rule);
  }
  .guia h3 {
    font-family: "IBM Plex Serif", ui-serif, Georgia, serif;
    font-size: var(--step-2);
    font-weight: 600;
    line-height: 1.25;
    text-wrap: balance;
    margin: 2.4rem 0 0.6rem;
  }
  .guia h4 { font-size: var(--step-0); font-weight: 700; margin: 1.6rem 0 0.4rem; }

  .guia p, .guia ul, .guia ol { max-width: var(--measure); }
  .guia p { margin: 0 0 1rem; text-wrap: pretty; }
  .guia ul, .guia ol { margin: 0 0 1rem; padding-left: 1.3rem; }
  .guia li { margin-bottom: 0.4rem; }
  .guia li::marker { color: var(--ink-faint); }
  .guia a { color: var(--accent); text-underline-offset: 2px; }
  .guia strong { font-weight: 600; }

  .guia .step { margin-bottom: 3rem; }
  .guia .step-head { display: flex; align-items: baseline; gap: 0.85rem; margin-bottom: 0.5rem; }
  .guia .step-head h3 { margin: 0; }
  .step-num {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 0.875rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    color: var(--accent);
    background: var(--accent-soft);
    border-radius: 2px;
    padding: 0.2rem 0.5rem;
    flex: none;
    font-variant-numeric: tabular-nums;
  }

  .guia .check { list-style: none; padding: 0; max-width: var(--measure); }
  .guia .check li { padding-left: 1.9rem; position: relative; margin-bottom: 0.65rem; }
  .guia .check li::before {
    content: "";
    position: absolute;
    left: 0;
    top: 0.38em;
    width: 0.95rem;
    height: 0.95rem;
    border: 1.5px solid var(--rule-strong);
    border-radius: 2px;
  }

  .guia footer {
    border-top: 1px solid var(--rule);
    padding-top: 1.5rem;
    color: var(--ink-faint);
    font-size: 0.875rem;
    max-width: var(--measure);
  }

  /* Componentes usados também fora da prosa (índice e página de fonte). */

  .note {
    border-left: 3px solid var(--rule-strong);
    background: var(--surface);
    padding: 0.95rem 1.2rem;
    margin: 0 0 1.3rem;
    max-width: var(--measure);
    border-radius: 0 3px 3px 0;
  }
  .note > :last-child { margin-bottom: 0; }
  .note--money  { border-left-color: var(--money);  background: var(--money-soft); }
  .note--danger { border-left-color: var(--danger); background: var(--danger-soft); }
  .note--accent { border-left-color: var(--accent); background: var(--accent-soft); }
  .note-label {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 0.875rem;
    letter-spacing: 0.11em;
    text-transform: uppercase;
    font-weight: 600;
    display: block;
    margin-bottom: 0.35rem;
    color: var(--ink-faint);
  }
  .note--money  .note-label { color: var(--money); }
  .note--danger .note-label { color: var(--danger); }
  .note--accent .note-label { color: var(--accent); }

  .docs pre {
    background: var(--code-bg);
    color: var(--code-ink);
    padding: 1.1rem 1.25rem;
    border-radius: 4px;
    overflow-x: auto;
    margin: 0 0 1.2rem;
    line-height: 1.55;
  }
  .docs pre code {
    background: none;
    padding: 0;
    font-size: 0.875rem;
    color: inherit;
    word-break: normal;
    font-family: "IBM Plex Mono", ui-monospace, monospace;
  }
  .guia code {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 1em;
    background: var(--surface-alt);
    padding: 0.1em 0.35em;
    border-radius: 3px;
    word-break: break-word;
  }
  .c-com { color: #7FA8A0; }
  .c-key { color: #8FD6C4; }
  .c-str { color: #E8C99B; }

  .tw { overflow-x: auto; margin: 0 0 1.4rem; border: 1px solid var(--rule); border-radius: 3px; }
  .tw table { border-collapse: collapse; width: 100%; background: var(--surface); font-size: 0.9rem; }
  .tw th, .tw td { text-align: left; padding: 0.6rem 0.9rem; border-bottom: 1px solid var(--rule); vertical-align: top; }
  .tw thead th {
    background: var(--surface-alt);
    font-size: 0.875rem;
    letter-spacing: 0.09em;
    text-transform: uppercase;
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-weight: 600;
    color: var(--ink-soft);
    white-space: nowrap;
  }
  .tw tbody tr:last-child td { border-bottom: 0; }
  .num  { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
  .mono { font-family: "IBM Plex Mono", ui-monospace, monospace; font-size: 1em; }

  .ufs {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(7.2rem, 1fr));
    gap: 1px;
    background: var(--rule);
    border: 1px solid var(--rule);
    border-radius: 3px;
    overflow: hidden;
    margin-bottom: 1.2rem;
  }
  .uf { background: var(--surface); padding: 0.55rem 0.7rem; display: flex; justify-content: space-between; align-items: baseline; gap: 0.4rem; }
  .uf b { font-family: "IBM Plex Mono", ui-monospace, monospace; font-size: 0.875rem; font-weight: 600; color: var(--ink-soft); }
  .uf span { font-variant-numeric: tabular-nums; font-size: 0.875rem; font-weight: 500; }
  .uf--cheap span { color: var(--accent); }
  .uf--dear  span { color: var(--money); }

  .chain {
    display: grid;
    gap: 1px;
    background: var(--rule);
    border: 1px solid var(--rule);
    border-radius: 3px;
    overflow: hidden;
    margin-bottom: 1.5rem;
  }
  @media (min-width: 760px) { .chain { grid-template-columns: repeat(3, 1fr); } }
  .link-card { background: var(--surface); padding: 1.15rem 1.25rem; }
  .link-card .slug {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 0.875rem;
    color: var(--accent);
    display: block;
    margin-bottom: 0.5rem;
    word-break: break-all;
  }
  .link-card h4 { margin: 0 0 0.4rem; font-size: 1.02rem; font-family: "IBM Plex Serif", ui-serif, Georgia, serif; font-weight: 600; }
  .link-card p { font-size: 0.875rem; color: var(--ink-soft); margin: 0 0 0.7rem; }
  .link-meta { display: flex; flex-direction: column; gap: 0.15rem; font-size: 0.875rem; border-top: 1px solid var(--rule); padding-top: 0.6rem; }
  .link-meta div { display: flex; justify-content: space-between; gap: 0.5rem; }
  .link-meta dt { color: var(--ink-faint); }
  .link-meta dd { margin: 0; font-weight: 600; font-variant-numeric: tabular-nums; }

  /* Abertura do índice — a mesma peça da masthead do guia, sem a grade de duas colunas. */

  /* A medida de leitura vale para o TEXTO, não para a faixa de fatos: presa em 68ch ela quebrava
     em duas linhas e sobrava um vão à direita do último item. */
  .docs-abre { padding: 1rem 0 2rem; }
  .docs-abre h1, .docs-abre .lede { max-width: var(--measure); }
  .docs-abre .eyebrow {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: var(--step--1);
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--accent);
    margin: 0 0 1rem;
  }
  .docs-abre h1 {
    font-family: "IBM Plex Serif", ui-serif, Georgia, serif;
    font-size: var(--step-3);
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: -0.02em;
    text-wrap: balance;
    margin: 0 0 0.9rem;
    color: var(--ink);
  }
  .docs-abre .lede {
    font-size: var(--step-1);
    color: var(--ink-soft);
    margin: 0 0 1.75rem;
    line-height: 1.55;
    text-wrap: pretty;
  }
  .docs-abre .facts { max-width: none; }

  .docs-comece { max-width: none; margin-bottom: 2rem; }
  .docs-comece p { margin: 0; font-size: 0.92rem; line-height: 1.6; color: var(--ink); }
  .docs-comece a { color: var(--accent); }
  .docs-comece code {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 1em;
    background: var(--surface);
    padding: 0.1em 0.35em;
    border-radius: 3px;
  }

  /* ═══════════ 4 · a view compartilhada de uma fonte ═══════════ */

  /*
     `autenticado/apis/doc.blade.php` é a MESMA view em `/docs/{slug}` e em `/app/apis/{slug}`, e
     ali dentro do app ela precisa continuar DANFE. Ela chega aqui pintada de duas maneiras, e cada
     uma tem o seu remédio:

     4a · **cor de significado** (nível da nota, selo de estado, chip de erro, faixa de preço) sai
          de lá como `var(--api-*, #hex-do-DANFE)`. Declarar o token aqui é o que troca a peça de
          paleta; a área logada não declara nenhum e continua no fallback.

     4b · **neutro estrutural** (`bg-white`, `text-gray-500`, `border-gray-200`) sai como utilitário
          do Tailwind, e aqui esses utilitários passam a ler o token. Especificidade (0,2,0) contra
          (0,1,0): vence sem `!important` e sem depender da ordem em que o bundle é servido.

     ⚠️ Classe de cor NOVA na view compartilhada não nasce mapeada — ela aparece aqui em cinza do
     Tailwind, no meio da paleta do documento. Quem mexer lá e usar um `text-*`/`bg-*`/`divide-*`
     que não esteja nesta lista precisa acrescentá-lo.
  */

  /* ── 4a · tokens de significado ─────────────────────────────────────────────
     Derivados dos tokens do documento, então seguem o tema sozinhos: o que muda entre claro e
     escuro está declarado uma vez só, lá em cima. Aqui só se diz QUAL papel cada cor cumpre.

     "Positivo" e "acento" são a MESMA cor de propósito: o documento tem um verde só, e um segundo
     verde só para dizer "estorna: Sim" acrescentaria matiz sem acrescentar significado. */
  :root {
    --api-acao:              var(--accent);
    --api-acao-ink:          var(--api-sobre-acao);
    --api-codigo-bg:         var(--code-bg);

    --api-critico-faixa:     var(--danger);
    --api-critico-ink:       var(--danger);
    --api-critico-chip-bg:   var(--danger-soft);
    --api-critico-chip-ink:  var(--danger);

    --api-atencao-faixa:     var(--money);
    --api-atencao-ink:       var(--money);
    --api-atencao-chip-bg:   var(--money-soft);
    --api-atencao-chip-ink:  var(--money);

    --api-info-faixa:        var(--accent);
    --api-info-chip-bg:      var(--accent-soft);
    --api-info-chip-ink:     var(--accent);

    --api-ok-bg:             var(--accent-soft);
    --api-ok-ink:            var(--accent);

    --api-neutro-bg:         var(--surface-alt);
    --api-neutro-ink:        var(--ink-soft);
    --api-neutro-ink-suave:  var(--ink-faint);
    --api-neutro-borda:      var(--rule-strong);
    --api-neutro-barra:      var(--rule-strong);

    --api-grupo-bg:          var(--surface-alt);

    /* O painel de código é escuro nos dois temas, então a coloração de sintaxe não se inverte —
       ela só sai da família azul/roxo do Tailwind para a do documento. */
    --api-sintaxe-chave:     #8FD6C4;
    --api-sintaxe-str:       #E8C99B;
    --api-sintaxe-bool:      #C0A6E8;
    --api-sintaxe-num:       #EDA95C;
  }

  /* ── 4b · neutros do Tailwind lendo o token ─────────────────────────────── */

  .docs-repaint h1,
  .docs-repaint h2,
  .docs-repaint h3 { font-family: "IBM Plex Serif", ui-serif, Georgia, serif; letter-spacing: -0.012em; }

  .docs-repaint .font-mono,
  .docs-repaint code,
  .docs-repaint pre { font-family: "IBM Plex Mono", ui-monospace, monospace; }

  .docs-repaint .bg-white   { background-color: var(--surface); }
  /* Media query não soma especificidade: a linha acima (0,2,0) vencia o `lg:bg-transparent` (0,1,0)
     do índice lateral, e no desktop ele reaparecia como um cartão vazio de 190px pendurado — a
     moldura que só deveria existir no celular. O desfazimento precisa de peso igual, dentro do
     mesmo breakpoint do Tailwind (`lg` = 64rem). */
  @media (min-width: 64rem) {
    .docs-repaint .lg\:bg-transparent { background-color: transparent; }
  }
  .docs-repaint .bg-gray-50 { background-color: var(--surface-alt); }
  .docs-repaint .bg-gray-100,
  .docs-repaint .bg-gray-200 { background-color: var(--surface-alt); }
  .docs-repaint .bg-blue-50  { background-color: var(--accent-soft); }

  /* Ladrilho da marca do órgão (o único `span.bg-white` da view). Símbolo oficial é arte fixa e
     quase sempre tinta escura sobre transparente: repintado pelo `--surface` do tema escuro, o
     brasão sumia dentro do próprio slot. O ladrilho fica branco nos dois temas — quem se adapta
     é a borda. */
  .docs-repaint span.bg-white { background-color: #FFFFFF; border-color: var(--rule-strong); }
  .docs-repaint .hover\:bg-gray-50:hover  { background-color: var(--surface-alt); }
  .docs-repaint .hover\:bg-gray-100:hover { background-color: var(--surface-alt); }

  /* `bg-white/70` é fundo de chip DENTRO de uma caixa âmbar: opaco ele vira retângulo branco no
     tema escuro. `color-mix` mantém a translucidez que a classe pedia. */
  .docs-repaint .bg-white\/70 { background-color: color-mix(in srgb, var(--surface) 70%, transparent); }

  .docs-repaint .text-gray-900,
  .docs-repaint .text-gray-800 { color: var(--ink); }
  .docs-repaint .text-gray-700,
  .docs-repaint .text-gray-600 { color: var(--ink-soft); }
  .docs-repaint .text-gray-500,
  .docs-repaint .text-gray-400,
  .docs-repaint .text-gray-300 { color: var(--ink-faint); }
  .docs-repaint .text-blue-800,
  .docs-repaint .text-blue-700 { color: var(--accent); }
  .docs-repaint .text-blue-800\/45 { color: color-mix(in srgb, var(--accent) 55%, transparent); }
  .docs-repaint .hover\:text-gray-900:hover { color: var(--ink); }
  .docs-repaint .hover\:text-gray-700:hover { color: var(--ink-soft); }

  .docs-repaint .border-gray-100,
  .docs-repaint .border-gray-200 { border-color: var(--rule); }
  .docs-repaint .border-gray-300,
  .docs-repaint .border-gray-400 { border-color: var(--rule-strong); }
  .docs-repaint .border-blue-200 { border-color: color-mix(in srgb, var(--accent) 40%, transparent); }
  .docs-repaint .focus\:border-gray-400:focus { border-color: var(--rule-strong); }

  /*
     `divide-*` não pinta o elemento: pinta a borda dos IRMÃOS, com o seletor
     `& > :not([hidden]) ~ :not([hidden])` — especificidade (0,3,0). Um `.docs-repaint .divide-x`
     simples (0,2,0) perde a disputa e o traço continuava cinza-claro do Tailwind, riscando o tema
     escuro. Repetir a forma do seletor é o que devolve a vitória. */
  .docs-repaint .divide-gray-100 > :not([hidden]) ~ :not([hidden]),
  .docs-repaint .divide-gray-200 > :not([hidden]) ~ :not([hidden]) { border-color: var(--rule); }

  /* O anel de foco/hover do Tailwind vive numa variável própria; pintar `border-color` não o alcança. */
  .docs-repaint .ring-gray-400,
  .docs-repaint .focus\:ring-gray-400:focus { --tw-ring-color: var(--rule-strong); }
  .docs-repaint .ring-blue-300,
  .docs-repaint .hover\:ring-blue-300:hover { --tw-ring-color: color-mix(in srgb, var(--accent) 55%, transparent); }

  /* O painel de código já nasce escuro; os tokens só o trazem para a família do documento. */
  .docs-repaint .bg-slate-900,
  .docs-repaint .bg-slate-800 { background-color: var(--code-bg); }
  .docs-repaint .text-slate-100,
  .docs-repaint .text-slate-200 { color: var(--code-ink); }
  .docs-repaint .text-slate-300,
  .docs-repaint .text-slate-400 { color: color-mix(in srgb, var(--code-ink) 62%, transparent); }
  .docs-repaint .hover\:text-slate-200:hover,
  .docs-repaint .hover\:text-white:hover { color: var(--code-ink); }
  .docs-repaint .border-slate-600 { border-color: var(--api-codigo-borda); }
  .docs-repaint .border-slate-400,
  .docs-repaint .hover\:border-slate-400:hover { border-color: var(--api-codigo-borda-forte); }

  .docs-repaint table { font-variant-numeric: tabular-nums; }

  /*
     Hierarquia de título. Na área logada o `<h2>` de cada bloco é ETIQUETA de cartão — 13px, caixa
     alta, sobre uma faixa cinza — e ali isso está certo, porque a tela tem topbar, sidebar e
     migalha competindo pela mesma atenção. Num documento a página é só o texto, e a mesma etiqueta
     lida em sequência (oito faixas cinza empilhadas) some no meio do próprio conteúdo em vez de
     marcar onde um assunto começa. Aqui ela volta a ser título: serif (herda de 4b), maior, sem
     caixa alta, sem faixa.

     `:first-child` para não apagar a faixa de números do `#precos`, que é IRMÃ do cabeçalho e um
     dado tabular de verdade.
  */
  .docs-repaint main .min-h-screen section > .bg-gray-50:first-child { background-color: transparent; }
  /* Escopado ao `min-h-screen` — o invólucro que SÓ a view compartilhada tem. Solto em
     `main section`, isto vencia `.guia h2` (0,2,0 contra 0,3,0) e achatava os títulos do guia,
     que são a peça de tipografia daquela página. */
  .docs-repaint main .min-h-screen section > h2,
  .docs-repaint main .min-h-screen section > :first-child h2 {
    font-size: 1.2rem;
    font-weight: 600;
    line-height: 1.3;
    text-transform: none;
    letter-spacing: -0.012em;
  }

  /*
     A view abre com `min-h-screen bg-gray-100` porque na área logada ela pinta a mesa em que os
     cartões pousam. Aqui essa mesa já existe (`body.docs`), e repintar `bg-gray-100` por token
     empilhava DOIS chãos de tons diferentes — a faixa de aviso ficava sobre um, o conteúdo sobre
     outro, com a emenda visível atravessando a página. Especificidade (0,3,0) para vencer a linha
     de `.bg-gray-100` acima.
  */
  .docs-repaint .min-h-screen.bg-gray-100 { background-color: transparent; }

  /*
     A mesma view nasce `w-full` porque na área logada quem limita a medida é a caixa do app. Aqui
     não há essa caixa: sem isto o cabeçalho do host ficava contido na largura da casca e o conteúdo corria
     até a borda da tela, desalinhando os dois em qualquer monitor largo.

     🔴 São DOIS seletores porque são duas formas de página: o índice (`api_docs/index`) põe o
     `.w-full` direto no `main`, e a view compartilhada de fonte o embrulha num `min-h-screen`.
     Enquanto havia só o primeiro, a página de fonte saía inteira fora de esquadro em relação à
     faixa de aviso logo acima dela — e trocar um pelo outro só mudava qual das duas quebrava.
  */
  .docs-repaint main > .w-full,
  .docs-repaint main .min-h-screen > .w-full {
    max-width: var(--doc-largura);
    margin-inline: auto;
    /* A MESMA goteira da casca (`.docs-top__in`, `.docs-aviso`, `.docs-foot__in`). Só limitar a
       largura não bastava: a view traz `px-3 sm:px-4 lg:px-6`, e 24px contra os 40px da casca
       deixavam a faixa de aviso 16px fora do prumo do cartão logo abaixo dela. */
    padding-inline: clamp(1rem, 4vw, 2.5rem);
  }

  @media (prefers-reduced-motion: reduce) {
    * { animation: none !important; transition: none !important; scroll-behavior: auto !important; }
  }
  html { scroll-behavior: smooth; }
</style>
