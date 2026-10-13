{{--
    Design system da família /solucoes — hub e as páginas por vertical.

    Vive num partial porque quatro páginas usam o MESMO CSS: duplicar o bloco era garantir que
    um ajuste de token entrasse em três lugares e esquecesse o quarto. O JS de reveal e de
    navegação por âncora (public/js/solucoes.js) liga sozinho em qualquer página que use o
    wrapper .solutions-page — o layout público já carrega o arquivo.
--}}
<style>
    .solutions-page {
        --sol-ink: var(--public-text, #0b1424);
        --sol-navy: #10233f;
        --sol-blue: var(--public-link, #1e4fa0);
        --sol-sky: var(--public-soft, #dcecff);
        --sol-paper: var(--public-soft, #f7f4ed);
        --sol-soft: var(--public-soft, #f5f7fa);
        --sol-line: var(--public-border, #dfe5ec);
        --sol-muted: var(--public-muted, #5f6b7a);
        --sol-yellow: #facc15;
        --sol-green: var(--public-success, #047857);
        color: var(--public-text, #111827);
        background: var(--public-surface, #fff);
        overflow: clip;
    }
    .solutions-page *, .solutions-page *::before, .solutions-page *::after { box-sizing: border-box; }
    .sol-shell { width: min(100% - 2rem, 80rem); margin-inline: auto; }
    .sol-serif { font-family: 'Fraunces', Georgia, serif; font-optical-sizing: auto; letter-spacing: -.025em; }
    .sol-kicker {
        display: inline-flex; align-items: center; gap: .65rem;
        font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace;
        font-size: 0.875rem; font-weight: 700; letter-spacing: .2em; line-height: 1.25;
        text-transform: uppercase; color: var(--public-muted, #526175);
    }
    .sol-kicker::before { content: ''; width: 1.65rem; height: 1px; background: currentColor; opacity: .5; }
    .sol-kicker--light { color: rgba(255,255,255,.62); }
    .sol-heading {
        margin-top: .9rem; font-family: 'Fraunces', Georgia, serif;
        font-size: clamp(2.25rem, 4.6vw, 4rem); font-weight: 600; line-height: 1.03;
        letter-spacing: -.038em; color: var(--sol-ink);
    }
    .sol-lead { margin-top: 1rem; max-width: 44rem; font-size: 1rem; line-height: 1.75; color: var(--sol-muted); }

    .sol-hero {
        position: relative; isolation: isolate;
        /* Altura e respiro do topo são compartilhados com .pricing-hero (/precos) — manter em sincronia. */
        display: flex; align-items: center;
        min-height: clamp(32rem, 70vw, 48rem);
        padding: clamp(4.5rem, 9vw, 7.5rem) 0 clamp(4rem, 8vw, 7rem);
        color: #fff;
        background:
            radial-gradient(circle at 83% 18%, rgba(55,116,198,.25), transparent 30rem),
            linear-gradient(145deg, #081322 0%, #10233f 62%, #0d1c32 100%);
    }
    .sol-hero::before, .sol-dark-grid::before {
        content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background-image:
            linear-gradient(to right, rgba(148,197,255,.055) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(148,197,255,.055) 1px, transparent 1px);
        background-size: 46px 46px;
        -webkit-mask-image: radial-gradient(100% 100% at 70% 15%, #000 10%, transparent 78%);
        mask-image: radial-gradient(100% 100% at 70% 15%, #000 10%, transparent 78%);
    }
    .sol-hero-grid { display: grid; grid-template-columns: minmax(0,1.05fr) minmax(23rem,.8fr); gap: clamp(2.5rem,7vw,6rem); align-items: center; }
    .sol-hero h1 { margin-top: 1.15rem; max-width: 48rem; font-size: clamp(2.9rem,6vw,5.45rem); font-weight: 600; line-height: .97; color: #fff; }
    .sol-hero h1 em { color: #fde68a; font-style: normal; }
    .sol-hero-copy { margin-top: 1.35rem; max-width: 42rem; font-size: clamp(1rem,1.45vw,1.16rem); line-height: 1.75; color: rgba(255,255,255,.72); }
    .sol-hero-actions { display: flex; flex-wrap: wrap; gap: .8rem; margin-top: 1.8rem; }
    .sol-btn-secondary {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 48px;
        padding: .875rem 1.35rem; border: 1px solid rgba(255,255,255,.27); border-radius: 8px;
        color: #fff; font-size: .94rem; font-weight: 700; text-decoration: none; transition: .18s ease;
    }
    .sol-btn-secondary:hover { background: rgba(255,255,255,.08); border-color: rgba(255,255,255,.5); }
    .sol-hero-facts { display: flex; flex-wrap: wrap; gap: .7rem 1.35rem; margin-top: 1.6rem; }
    .sol-hero-fact { display: inline-flex; align-items: center; gap: .45rem; font-size: 0.875rem; color: rgba(255,255,255,.66); }
    .sol-hero-fact::before { content: ''; width: .42rem; height: .42rem; border-radius: 50%; background: #fde68a; }

    .sol-radar {
        position: relative; border: 1px solid rgba(255,255,255,.15); border-radius: 1.3rem;
        padding: 1rem; background: rgba(7,17,31,.64); box-shadow: 0 36px 80px -40px rgba(0,0,0,.75);
        backdrop-filter: blur(14px);
    }
    .sol-radar::after {
        content: ''; position: absolute; inset: -18% -12% 40%; z-index: -1; pointer-events: none;
        border-radius: 50%; opacity: .55;
        background: radial-gradient(closest-side, rgba(94,152,224,.35), transparent 72%);
        filter: blur(26px);
    }
    .sol-radar-top { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .2rem .25rem .9rem; }
    .sol-radar-label { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .16em; text-transform: uppercase; color: rgba(255,255,255,.47); }
    .sol-radar-live { display: inline-flex; align-items: center; gap: .4rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .04em; color: var(--public-success, #bbf7d0); }
    .sol-radar-live::before { content: ''; width: .42rem; height: .42rem; border-radius: 50%; background: #34d399; box-shadow: 0 0 0 4px rgba(52,211,153,.12); animation: sol-radar-pulse 2.6s ease-in-out infinite; }
    @keyframes sol-radar-pulse { 0%, 100% { box-shadow: 0 0 0 4px rgba(52,211,153,.12); } 50% { box-shadow: 0 0 0 7px rgba(52,211,153,.04); } }
    .sol-radar-stage { position: relative; border: 1px solid rgba(255,255,255,.09); border-radius: .85rem; padding: .85rem .95rem; background: rgba(255,255,255,.045); }
    .sol-radar-stage + .sol-radar-stage { margin-top: .5rem; }
    .sol-radar-stage-head { display: flex; align-items: center; justify-content: space-between; gap: .8rem; }
    .sol-radar-stage-head span:first-child { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.5); }
    .sol-radar-stage-head strong { font-size: 0.875rem; white-space: nowrap; color: #fff; }
    .sol-radar-track { position: relative; height: 4px; margin-top: .65rem; border-radius: 999px; background: rgba(255,255,255,.1); overflow: hidden; }
    .sol-radar-track i {
        position: relative; display: block; height: 100%; border-radius: inherit; overflow: hidden;
        background: linear-gradient(90deg,#fde68a,#34d399);
        transform-origin: left center;
        animation: sol-radar-fill .95s cubic-bezier(.22,.9,.24,1) both;
        animation-delay: var(--delay, 0ms);
    }
    .sol-radar-track i::after {
        content: ''; position: absolute; inset: 0;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,.75), transparent);
        transform: translateX(-100%);
        animation: sol-radar-scan 3.6s ease-in-out infinite;
        animation-delay: var(--delay, 0ms);
    }
    @keyframes sol-radar-fill { from { transform: scaleX(0); } to { transform: scaleX(1); } }
    @keyframes sol-radar-scan { 0%, 35% { transform: translateX(-100%); } 70%, 100% { transform: translateX(100%); } }
    .sol-radar-stage-foot { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; margin-top: .55rem; }
    .sol-radar-stage-foot em { min-width: 0; font-size: 0.875rem; font-style: normal; line-height: 1.35; color: rgba(255,255,255,.42); }
    .sol-radar-stage-foot b { flex: 0 0 auto; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; white-space: nowrap; color: rgba(255,255,255,.72); }
    .sol-radar-stage--done .sol-radar-stage-foot b { color: var(--public-success, #a7f3d0); }
    .sol-radar-output { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .5rem; margin-top: .7rem; }
    .sol-radar-kpi { min-width: 0; border-radius: .65rem; padding: .7rem .75rem; color: var(--sol-ink); background: linear-gradient(145deg,var(--public-soft, #fffef8),var(--public-soft, #f7edcf)); }
    .sol-radar-kpi small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-radar-kpi strong { display: block; margin-top: .3rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.15rem; line-height: 1.05; color: var(--sol-ink); }
    .sol-radar-kpi span { display: block; margin-top: .2rem; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-radar-kpi--risk { background: linear-gradient(145deg,var(--public-soft, #fff8ec),var(--public-soft, #fbe3c0)); }
    .sol-radar-kpi--risk strong { color: #92400e; }
    .sol-radar-foot { margin-top: .75rem; padding-top: .7rem; border-top: 1px dashed rgba(255,255,255,.12); font-family: ui-monospace, monospace; font-size: 0.875rem; line-height: 1.5; letter-spacing: .04em; text-transform: uppercase; color: rgba(255,255,255,.38); }
    @media (prefers-reduced-motion: reduce) {
        .sol-radar-live::before, .sol-radar-track i { animation: none; }
        .sol-radar-track i::after { animation: none; opacity: 0; }
    }

    .sol-anchor-nav { position: sticky; top: 0; z-index: 35; border-bottom: 1px solid rgba(207,216,227,.9); background: rgba(255,255,255,.91); backdrop-filter: blur(14px) saturate(150%); }
    .sol-anchor-list { display: flex; gap: .25rem; align-items: center; overflow-x: auto; padding: .65rem 0; scrollbar-width: none; }
    .sol-anchor-list::-webkit-scrollbar { display: none; }
    .sol-anchor-link { flex: 0 0 auto; border-radius: .55rem; padding: .62rem .78rem; color: var(--public-muted, #526175); font-size: 0.875rem; font-weight: 700; text-decoration: none; transition: .15s ease; }
    .sol-anchor-link:hover, .sol-anchor-link.is-active { color: #fff; background: #0b1424; }

    .sol-section { padding: clamp(4.75rem,8vw,7.5rem) 0; }
    .sol-section--soft { background: var(--sol-soft); }
    .sol-section--paper { background: var(--sol-paper); }
    .sol-section-head { display: flex; align-items: end; justify-content: space-between; gap: 2rem; margin-bottom: 2.2rem; }
    .sol-section-head > p { max-width: 31rem; font-size: 0.875rem; line-height: 1.65; color: var(--public-muted, #526175); }

    .sol-journey { display: grid; grid-template-columns: repeat(5,minmax(0,1fr)); border: 1px solid var(--sol-line); border-radius: 1rem; background: var(--public-surface, #fff); overflow: hidden; }
    .sol-journey-step { position: relative; min-height: 13rem; padding: 1.25rem; }
    .sol-journey-step + .sol-journey-step { border-left: 1px solid var(--sol-line); }
    .sol-journey-num { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .14em; color: var(--public-muted, #526175); }
    .sol-journey-step h3 { margin-top: 1.35rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.25rem; font-weight: 650; color: var(--sol-ink); }
    .sol-journey-step p { margin-top: .6rem; font-size: 0.875rem; line-height: 1.55; color: var(--public-muted, #526175); }
    .sol-journey-token { position: absolute; right: 1rem; bottom: 1rem; display: grid; place-items: center; width: 2.25rem; height: 2.25rem; border-radius: .65rem; color: var(--sol-blue); background: var(--public-soft, #edf4fd); }
    .sol-journey-token svg { width: 1.05rem; height: 1.05rem; }

    .sol-chapter { display: grid; grid-template-columns: minmax(17rem,.58fr) minmax(0,1.42fr); gap: clamp(2.5rem,6vw,5.5rem); align-items: start; }
    .sol-chapter-intro { position: sticky; top: 5rem; }
    .sol-chapter-index { display: inline-flex; align-items: center; justify-content: center; width: 3rem; height: 3rem; border: 1px solid var(--public-border, #d6e0eb); border-radius: .75rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; color: var(--sol-blue); background: var(--public-soft, #f8fbff); }
    .sol-chapter h2 { margin-top: 1rem; font-family: 'Fraunces',Georgia,serif; font-size: clamp(2rem,3.5vw,3.15rem); font-weight: 600; line-height: 1.04; letter-spacing: -.034em; color: var(--sol-ink); }
    .sol-chapter-intro p { margin-top: 1rem; font-size: .9rem; line-height: 1.72; color: var(--public-muted, #526175); }
    .sol-text-link { display: inline-flex; align-items: center; gap: .4rem; margin-top: 1.25rem; color: var(--sol-blue); font-size: 0.875rem; font-weight: 750; text-decoration: none; }
    .sol-text-link:hover { text-decoration: underline; }

    .sol-feature-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .85rem; }
    .sol-feature-card { display: flex; min-height: 13.5rem; flex-direction: column; border: 1px solid var(--sol-line); border-radius: .95rem; padding: 1.25rem; background: var(--public-surface, #fff); transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease; }
    .sol-feature-card:hover { transform: translateY(-3px); border-color: var(--public-border, #b9c9da); box-shadow: 0 22px 45px -34px rgba(15,35,65,.5); }
    .sol-feature-top { display: flex; align-items: center; justify-content: space-between; gap: .8rem; }
    .sol-feature-icon { display: grid; place-items: center; width: 2.45rem; height: 2.45rem; border-radius: .7rem; color: var(--sol-blue); background: var(--public-soft, #edf4fd); }
    .sol-feature-icon svg { width: 1.15rem; height: 1.15rem; }
    .sol-feature-state { display: inline-flex; align-items: center; gap: .35rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; color: var(--sol-green); }
    .sol-feature-state::before { content: ''; width: .38rem; height: .38rem; border-radius: 50%; background: #10b981; }
    .sol-feature-card h3 { margin-top: 1rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.25rem; font-weight: 650; color: var(--sol-ink); }
    .sol-feature-card p { margin-top: .55rem; font-size: 0.875rem; line-height: 1.6; color: var(--public-muted, #526175); }
    .sol-feature-meta { margin-top: auto; padding-top: 1rem; font-family: ui-monospace, monospace; font-size: 0.875rem; line-height: 1.5; letter-spacing: .07em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-feature-card--wide { grid-column: span 2; min-height: auto; }

    .sol-credit-bridge { border-color: #182c49; color: #fff; background: linear-gradient(145deg,#0b1729,#132a49); box-shadow: 0 25px 55px -38px rgba(11,20,36,.72); }
    .sol-credit-bridge:hover { border-color: #294b78; }
    .sol-credit-bridge .sol-feature-state { color: var(--public-success, #a7f3d0); }
    .sol-credit-bridge h3 { color: #fff; }
    .sol-credit-bridge > p { max-width: 48rem; color: rgba(255,255,255,.65); }
    .sol-bridge-flow { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: .55rem; margin-top: 1rem; }
    .sol-bridge-step { border: 1px solid rgba(255,255,255,.1); border-radius: .7rem; padding: .8rem; background: rgba(255,255,255,.045); }
    .sol-bridge-step small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .11em; text-transform: uppercase; color: rgba(255,255,255,.4); }
    .sol-bridge-step strong { display: block; margin-top: .35rem; font-size: 0.875rem; line-height: 1.42; color: #fff; }
    .sol-bridge-note { margin-top: .8rem; border-left: 2px solid rgba(253,230,138,.45); padding-left: .75rem; font-size: 0.875rem; line-height: 1.55; color: rgba(255,255,255,.5); }

    .sol-console { border: 1px solid var(--public-border, #d6deea); border-radius: 1rem; overflow: hidden; background: var(--public-surface, #fff); box-shadow: 0 28px 65px -45px rgba(15,35,65,.45); }
    .sol-console-bar { display: flex; align-items: center; gap: 1rem; padding: .7rem 1rem; border-bottom: 1px solid var(--public-border, #e5e9ef); background: var(--public-soft, #f8fafc); }
    .sol-console-dots { display: flex; flex: 0 0 auto; gap: .35rem; }
    .sol-console-dots i { width: .48rem; height: .48rem; border-radius: 50%; background: var(--public-soft, #cbd5e1); }
    .sol-console-bar > span { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-console-filters { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .35rem; margin-left: auto; }
    .sol-console-filters span { border: 1px solid var(--public-border, #dde4ec); border-radius: 999px; padding: .28rem .55rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 650; letter-spacing: .04em; white-space: nowrap; color: var(--public-muted, #5d6875); background: var(--public-surface, #fff); }
    .sol-console-body { padding: 1.2rem; }
    .sol-console-kpis { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: .65rem; }
    .sol-console-kpi { border: 1px solid var(--public-border, #e1e6ed); border-radius: .7rem; padding: .85rem; background: var(--public-surface, #fff); }
    .sol-console-kpi--alert { border-color: #fde68a; background: var(--public-soft, #fffdf6); }
    .sol-console-kpi small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-console-kpi strong { display: block; margin-top: .4rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.5rem; line-height: 1; color: var(--sol-ink); }
    .sol-kpi-delta { display: block; margin-top: .4rem; font-size: 0.875rem; line-height: 1.35; color: var(--public-muted, #526175); }
    .sol-kpi-delta--up { font-weight: 700; color: var(--public-success, #047857); }
    .sol-kpi-delta--warn { font-weight: 700; color: #b45309; }
    .sol-console-chart { display: grid; grid-template-columns: minmax(0,1.35fr) minmax(12rem,.65fr); gap: .75rem; margin-top: .65rem; }
    .sol-chart-box, .sol-list-box { border: 1px solid var(--public-border, #e1e6ed); border-radius: .75rem; padding: 1rem; background: var(--public-surface, #fff); }
    .sol-chart-head { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; }
    .sol-chart-head .sol-feature-meta, .sol-list-box > .sol-feature-meta { display: block; margin-top: 0; padding-top: 0; }
    .sol-chart-head em { font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-chart-bars { display: flex; height: 9rem; align-items: stretch; gap: .3rem; margin: 1.35rem 0 1.35rem; border-bottom: 1px solid var(--public-border, #e6ebf1); }
    .sol-chart-col { position: relative; display: flex; flex: 1; min-width: 0; flex-direction: column; justify-content: flex-end; align-items: center; }
    .sol-chart-col i { display: block; width: 100%; max-width: 1.15rem; min-height: 8%; border-radius: .25rem .25rem 0 0; background: #9dc0e8; transition: background .18s ease; }
    .sol-chart-col--last i { background: var(--sol-blue); }
    .sol-chart-col:hover i { background: #3f74bb; }
    .sol-chart-col u { position: absolute; bottom: -1.1rem; font-family: ui-monospace, monospace; font-size: 0.875rem; text-decoration: none; color: var(--public-muted, #526175); }
    .sol-chart-col--last u { font-weight: 700; color: var(--public-muted, #5d6875); }
    .sol-chart-col::after { content: attr(data-valor); position: absolute; bottom: calc(100% + .3rem); left: 50%; padding: .2rem .35rem; border-radius: .3rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; white-space: nowrap; color: #fff; background: #0b1424; opacity: 0; transform: translate(-50%,3px); transition: opacity .16s ease, transform .16s ease; pointer-events: none; }
    .sol-chart-col:hover::after { opacity: 1; transform: translate(-50%,0); }
    .sol-chart-col--last::before { content: attr(data-valor); position: absolute; bottom: calc(100% + .25rem); left: 50%; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; white-space: nowrap; color: var(--sol-ink); transform: translateX(-50%); }
    .sol-list-box { display: flex; flex-direction: column; }
    .sol-list-row { display: grid; flex: 1 1 auto; grid-template-columns: auto minmax(0,1fr) auto; gap: .5rem; align-items: center; padding: .35rem 0; font-size: 0.875rem; color: var(--public-muted, #536071); }
    .sol-list-row + .sol-list-row { border-top: 1px solid var(--public-border, #edf0f4); }
    .sol-list-row::before { content: ''; width: .4rem; height: .4rem; border-radius: 50%; background: #10b981; box-shadow: 0 0 0 3px #d1fae5; }
    .sol-list-row strong { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; white-space: nowrap; color: var(--public-muted, #526175); }

    .sol-sheet { margin-top: 1rem; border: 1px solid var(--public-border, #e5eaf0); border-radius: .7rem; padding: .7rem .8rem; background: linear-gradient(180deg,var(--public-surface, #fbfcfe),var(--public-soft, #f4f7fb)); }
    .sol-sheet-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding-bottom: .5rem; border-bottom: 1px solid var(--public-border, #e5eaf0); }
    .sol-sheet-head span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-sheet-head em { font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; font-weight: 700; color: var(--public-muted, #5d6875); }
    .sol-sheet-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .42rem 0; font-size: 0.875rem; color: var(--public-muted, #526175); }
    .sol-sheet-row + .sol-sheet-row { border-top: 1px solid var(--public-border, #eef1f5); }
    .sol-sheet-row strong { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; white-space: nowrap; color: var(--public-muted, #344054); }
    .sol-sheet-row--total { margin-top: .1rem; border-top: 1px solid var(--public-border, #d9e0e8) !important; padding-top: .55rem; font-weight: 650; color: var(--sol-ink); }
    .sol-sheet-row--total strong { font-family: 'Fraunces',Georgia,serif; font-size: 1rem; font-weight: 650; color: var(--sol-ink); }

    .sol-bi-list { margin-top: 1rem; }
    .sol-bi-row { display: grid; grid-template-columns: auto minmax(0,1fr); gap: .55rem; align-items: baseline; padding: .5rem 0; }
    .sol-bi-row + .sol-bi-row { border-top: 1px solid var(--public-border, #eef1f5); }
    .sol-bi-row::before { content: '×'; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 800; color: var(--public-muted, #526175); }
    .sol-bi-row span { grid-column: 2; font-size: 0.875rem; font-weight: 700; color: var(--public-muted, #344054); }
    .sol-bi-row em { grid-column: 2; margin-top: .15rem; font-size: 0.875rem; font-style: normal; line-height: 1.4; color: var(--public-muted, #526175); }

    .sol-source-cloud { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: .4rem; margin-top: .6rem; }
    .sol-source-chip { display: flex; min-width: 0; align-items: center; gap: .42rem; border: 1px solid var(--public-border, #e3e9f0); border-radius: .55rem; padding: .45rem .55rem; background: var(--public-surface, #fff); font-size: 0.875rem; font-weight: 650; white-space: nowrap; color: var(--public-muted, #3f4a59); box-shadow: 0 1px 0 rgba(15,35,65,.03); transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
    .sol-source-chip:hover { transform: translateY(-1px); border-color: var(--public-border, #c6d5e4); box-shadow: 0 10px 22px -18px rgba(15,35,65,.55); }
    .sol-source-chip::before { content: ''; flex: 0 0 auto; width: .36rem; height: .36rem; border-radius: 50%; background: #10b981; box-shadow: 0 0 0 2px #d1fae5; animation: sol-source-pulse 2.8s ease-in-out infinite; }
    .sol-source-chip:nth-child(2)::before { animation-delay: .35s; }
    .sol-source-chip:nth-child(3)::before { animation-delay: .7s; }
    .sol-source-chip:nth-child(4)::before { animation-delay: 1.05s; }
    .sol-source-chip:nth-child(5)::before { animation-delay: 1.4s; }
    .sol-source-chip:nth-child(6)::before { animation-delay: 1.75s; }
    .sol-source-chip:nth-child(7)::before { animation-delay: 2.1s; }
    /* Nome oficial de fonte é longo ("Receita Federal — CAFIR do imóvel") e o chip original é
       nowrap de 4 colunas: sem esta variante o texto vaza da célula do grid. */
    .sol-source-cloud--nomes { grid-template-columns: repeat(auto-fill,minmax(13rem,1fr)); }
    .sol-source-chip--wrap { align-items: flex-start; white-space: normal; line-height: 1.35; }
    .sol-source-chip--wrap::before { margin-top: .3rem; }
    .sol-source-chip i { margin-left: auto; padding-left: .35rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); }
    @keyframes sol-source-pulse { 0%, 100% { box-shadow: 0 0 0 2px #d1fae5; } 50% { box-shadow: 0 0 0 4px rgba(16,185,129,.16); } }
    @media (prefers-reduced-motion: reduce) { .sol-source-chip::before { animation: none; } }

    .sol-cnpj-workspace { display: grid; grid-template-columns: minmax(20rem,.78fr) minmax(0,1.22fr); gap: .8rem; border: 1px solid var(--public-border, #d8e0e9); border-radius: 1.15rem; padding: .8rem; background: var(--public-soft, #f4f7fa); box-shadow: 0 30px 70px -48px rgba(15,35,65,.55); }
    .sol-cnpj-file { display: flex; flex-direction: column; min-width: 0; border: 1px solid var(--public-border, #dbe2ea); border-radius: .9rem; padding: 1.15rem; background: var(--public-surface, #fff); }
    .sol-cnpj-file-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--public-border, #e8ecf1); }
    .sol-cnpj-file-label { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-file h3 { margin-top: .45rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.3rem; font-weight: 650; color: var(--sol-ink); }
    .sol-cnpj-doc { display: block; margin-top: .25rem; font-family: ui-monospace, monospace; font-size: 0.875rem; color: var(--public-muted, #526175); }
    .sol-cnpj-badges { display: flex; flex: 0 0 auto; flex-direction: column; align-items: flex-end; gap: .3rem; }
    .sol-cnpj-badge { display: inline-flex; flex: 0 0 auto; align-items: center; gap: .35rem; border-radius: 999px; padding: .38rem .55rem; font-size: 0.875rem; font-weight: 750; white-space: nowrap; text-transform: uppercase; color: var(--public-success, #047857); background: var(--public-soft, #ecfdf5); }
    .sol-cnpj-badge::before { content: ''; width: .38rem; height: .38rem; border-radius: 50%; background: #10b981; }
    .sol-cnpj-badge--watch { color: var(--sol-blue); background: var(--public-soft, #eaf2fc); }
    .sol-cnpj-badge--watch::before { background: var(--sol-blue); }
    .sol-cnpj-tags { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .75rem; }
    .sol-cnpj-tags span { border: 1px solid var(--public-border, #e8ecf1); border-radius: 999px; padding: .28rem .5rem; font-size: 0.875rem; font-weight: 650; white-space: nowrap; color: var(--public-muted, #5d6875); background: var(--public-surface, #fbfcfe); }
    .sol-cnpj-regime { display: flex; align-items: center; justify-content: space-between; gap: .6rem; margin-top: .45rem; border: 1px solid var(--public-border, #e8ecf1); border-radius: .55rem; padding: .5rem .6rem; background: var(--public-surface, #fbfcfe); }
    .sol-cnpj-regime small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-regime strong { display: block; margin-top: .22rem; font-size: 0.875rem; font-weight: 750; color: var(--public-muted, #344054); }
    .sol-cnpj-origin { flex: 0 0 auto; border: 1px dashed var(--public-border, #cbd5e1); border-radius: 999px; padding: .28rem .5rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); background: var(--public-surface, #fff); }
    .sol-cnpj-score { display: grid; grid-template-columns: auto 1fr; gap: .85rem; align-items: center; margin-top: .55rem; border-radius: .8rem; padding: .8rem .85rem; color: #fff; background: #0b1424; }
    .sol-score-dial { position: relative; display: grid; place-items: center; width: 3.9rem; height: 3.9rem; border-radius: 50%; background: conic-gradient(#34d399 0 18%, rgba(255,255,255,.12) 18%); }
    .sol-score-dial::before { content: ''; position: absolute; inset: .34rem; border-radius: 50%; background: #0b1424; }
    .sol-score-dial strong { position: relative; font-family: 'Fraunces',Georgia,serif; font-size: 1.3rem; color: #fff; }
    .sol-score-copy small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.42); }
    .sol-score-copy strong { display: block; margin-top: .35rem; font-size: 0.875rem; color: var(--public-success, #a7f3d0); }
    .sol-score-copy span { display: block; margin-top: .25rem; font-size: 0.875rem; line-height: 1.4; color: rgba(255,255,255,.52); }
    .sol-cnpj-block { margin-top: .7rem; }
    .sol-cnpj-block-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding-bottom: .15rem; border-bottom: 1px solid var(--public-border, #edf0f4); }
    .sol-cnpj-block-head span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-block-head em { flex: 0 0 auto; font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-signals { margin-top: .1rem; }
    .sol-cnpj-signal { display: grid; grid-template-columns: auto minmax(0,1fr) auto auto; gap: .5rem; align-items: center; padding: .34rem 0; font-size: 0.875rem; color: var(--public-muted, #4d5968); }
    .sol-cnpj-signal + .sol-cnpj-signal { border-top: 1px solid var(--public-border, #edf0f4); }
    .sol-cnpj-signal::before { content: ''; width: .42rem; height: .42rem; border-radius: 50%; background: #10b981; box-shadow: 0 0 0 3px #d1fae5; }
    .sol-cnpj-signal--warning::before { background: #b45309; box-shadow: 0 0 0 3px #fef3c7; }
    .sol-cnpj-signal strong { white-space: nowrap; font-size: 0.875rem; font-weight: 750; color: var(--public-muted, #344054); }
    .sol-cnpj-signal--warning strong { color: #b45309; }
    .sol-cnpj-signal i { white-space: nowrap; font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; color: var(--public-muted, #526175); }
    .sol-cnpj-stats { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .4rem; margin-top: .55rem; }
    .sol-cnpj-stat { min-width: 0; border: 1px solid var(--public-border, #eaeef3); border-radius: .55rem; padding: .45rem .55rem; background: var(--public-soft, #f7f9fc); }
    .sol-cnpj-stat small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-stat strong { display: block; margin-top: .2rem; font-family: 'Fraunces',Georgia,serif; font-size: .92rem; font-weight: 650; color: var(--sol-ink); }
    .sol-cnpj-file-foot { margin-top: auto; padding-top: .8rem; border-top: 1px dashed var(--public-border, #dce2e9); font-family: ui-monospace, monospace; font-size: 0.875rem; line-height: 1.5; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-file-foot b { display: block; margin-bottom: .25rem; font-weight: 700; color: var(--public-muted, #5d6875); }
    .sol-cnpj-analysis { display: flex; min-width: 0; flex-direction: column; justify-content: space-between; border: 1px solid var(--public-border, #dbe2ea); border-radius: .9rem; padding: 1.15rem; background: var(--public-surface, #fff); }
    .sol-cnpj-analysis-head { display: flex; align-items: end; justify-content: space-between; gap: 1rem; }
    .sol-cnpj-analysis-head h3 { font-family: 'Fraunces',Georgia,serif; font-size: 1.35rem; font-weight: 650; color: var(--sol-ink); }
    .sol-cnpj-analysis-head p { max-width: 23rem; font-size: 0.875rem; line-height: 1.5; text-align: right; color: var(--public-muted, #526175); }
    .sol-cnpj-layers { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .6rem; margin-top: 1rem; }
    .sol-cnpj-layer { position: relative; display: flex; flex-direction: column; min-height: 9.5rem; border: 1px solid var(--public-border, #e1e6ec); border-radius: .75rem; padding: .9rem .9rem .8rem 1.1rem; overflow: hidden; background: var(--public-surface, #fff); transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease; }
    .sol-cnpj-layer::before { content: ''; position: absolute; top: 0; bottom: 0; left: 0; width: 3px; background: var(--layer-accent); transition: width .18s ease; }
    .sol-cnpj-layer::after { content: attr(data-layer); position: absolute; right: .65rem; bottom: -.35rem; font-family: 'Fraunces',Georgia,serif; font-size: 3.6rem; font-weight: 650; line-height: 1; color: var(--layer-ghost); pointer-events: none; transition: color .18s ease; }
    .sol-cnpj-layer:hover { transform: translateY(-2px); border-color: var(--public-border, #b9c9da); box-shadow: 0 18px 38px -30px rgba(15,35,65,.55); }
    .sol-cnpj-layer:hover::before { width: 5px; }
    .sol-cnpj-layer[data-layer="1"] { --layer-accent: #a7c6ea; --layer-ghost: #eff4f9; }
    .sol-cnpj-layer[data-layer="2"] { --layer-accent: #6d9fd8; --layer-ghost: #ebf1f8; }
    .sol-cnpj-layer[data-layer="3"] { --layer-accent: #3f74bb; --layer-ghost: #e7eef7; }
    .sol-cnpj-layer[data-layer="4"] { --layer-accent: #1e3a5f; --layer-ghost: #e3ebf4; }
    .sol-cnpj-layer small { position: relative; z-index: 1; display: inline-flex; align-items: center; gap: .38rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--sol-blue); }
    .sol-cnpj-layer small::before { content: ''; width: .32rem; height: .32rem; border-radius: 50%; background: var(--layer-accent); }
    .sol-cnpj-layer h4 { position: relative; z-index: 1; margin-top: .55rem; font-size: 0.875rem; font-weight: 750; line-height: 1.35; color: var(--public-text, #202938); }
    .sol-cnpj-layer p { position: relative; z-index: 1; margin-top: .35rem; padding-right: 1.4rem; font-size: 0.875rem; line-height: 1.48; color: var(--public-muted, #526175); }
    .sol-cnpj-layer-meta { position: relative; z-index: 1; margin-top: auto; padding: .65rem 2.6rem 0 0; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .08em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-cnpj-actions { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .5rem; margin-top: .65rem; }
    .sol-cnpj-action { display: grid; grid-template-columns: auto minmax(0,1fr) auto; gap: .55rem; align-items: center; border: 1px solid var(--public-border, #dbe3ec); border-radius: .7rem; padding: .72rem; background: var(--public-soft, #f8fafc); transition: transform .18s ease, border-color .18s ease, background .18s ease, box-shadow .18s ease; }
    .sol-cnpj-action:hover { transform: translateY(-2px); border-color: var(--public-border, #b9c9da); background: var(--public-surface, #fff); box-shadow: 0 16px 34px -30px rgba(15,35,65,.55); }
    .sol-cnpj-action i { display: grid; place-items: center; width: 1.7rem; height: 1.7rem; border-radius: .5rem; font-style: normal; font-size: 0.875rem; font-weight: 800; color: var(--sol-blue); background: var(--public-soft, #eaf2fc); transition: color .18s ease, background .18s ease; }
    .sol-cnpj-action:hover i { color: #fff; background: var(--sol-blue); }
    .sol-cnpj-action small { display: block; font-size: 0.875rem; color: var(--public-muted, #526175); }
    .sol-cnpj-action strong { display: block; margin-top: .15rem; font-size: 0.875rem; line-height: 1.35; color: var(--public-muted, #344054); }
    .sol-cnpj-action svg { width: .72rem; height: .72rem; flex: 0 0 auto; color: var(--public-muted, #526175); transition: color .18s ease, transform .18s ease; }
    .sol-cnpj-action:hover svg { color: var(--sol-blue); transform: translateX(2px); }
    .sol-cnpj-sources { margin-top: .8rem; border: 1px solid var(--public-border, #e6ebf1); border-radius: .8rem; padding: .75rem; background: linear-gradient(180deg,var(--public-surface, #fbfcfe),var(--public-soft, #f4f7fb)); }
    .sol-sources-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
    .sol-sources-head span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-sources-head em { font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); }

    .sol-reform { position: relative; isolation: isolate; color: #fff; background: linear-gradient(145deg,#081322,#10233f 64%,#0d1c32); }
    .sol-reform .sol-heading { color: #fff; max-width: 55rem; }
    .sol-reform .sol-lead { color: rgba(255,255,255,.68); }
    .sol-reform-grid { display: grid; grid-template-columns: minmax(0,.8fr) minmax(24rem,1.2fr); gap: clamp(2.5rem,7vw,6rem); align-items: center; }
    .sol-reform-bullets { display: grid; gap: .7rem; margin-top: 1.4rem; }
    .sol-reform-bullet { display: grid; grid-template-columns: auto 1fr; gap: .65rem; align-items: start; font-size: 0.875rem; line-height: 1.55; color: rgba(255,255,255,.73); }
    .sol-reform-bullet::before { content: '✓'; color: #fde68a; font-weight: 800; }
    .sol-credit-sheet { border: 1px solid rgba(255,255,255,.15); border-radius: 1.15rem; padding: 1rem; background: rgba(7,17,31,.62); backdrop-filter: blur(14px); }
    .sol-credit-sheet-head { display: flex; align-items: center; justify-content: space-between; gap: .8rem; padding: .25rem .25rem 1rem; }
    .sol-credit-sheet-head span { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .14em; text-transform: uppercase; color: rgba(255,255,255,.48); }
    .sol-credit-sheet-head strong { font-size: 0.875rem; color: var(--public-success, #a7f3d0); }
    .sol-credit-formula { border-radius: .85rem; padding: 1rem 1.1rem; color: var(--sol-ink); background: linear-gradient(145deg,var(--public-soft, #fffef8),var(--public-soft, #f7edcf)); }
    .sol-credit-formula small { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .12em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-credit-formula strong { display: block; margin-top: .5rem; font-family: 'Fraunces',Georgia,serif; font-size: clamp(1.25rem,2.3vw,1.7rem); font-weight: 650; line-height: 1.15; color: var(--sol-ink); }
    .sol-credit-inputs { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .5rem; margin-top: .8rem; border-top: 1px dashed rgba(11,20,36,.16); padding-top: .7rem; }
    .sol-credit-inputs span { display: block; min-width: 0; font-family: 'Fraunces',Georgia,serif; font-size: .95rem; font-weight: 650; color: var(--sol-ink); }
    .sol-credit-inputs i { display: block; margin-bottom: .2rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-credit-steps { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .55rem; margin-top: .65rem; }
    .sol-credit-step { position: relative; border: 1px solid rgba(255,255,255,.1); border-radius: .7rem; padding: .8rem; background: rgba(255,255,255,.045); }
    .sol-credit-step::before { content: ''; position: absolute; top: .8rem; bottom: .8rem; left: 0; width: 2px; border-radius: 0 2px 2px 0; background: rgba(255,255,255,.22); }
    .sol-credit-step--ok::before { background: #34d399; }
    .sol-credit-step--risk::before { background: #f0b355; }
    .sol-credit-step small { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .1em; text-transform: uppercase; color: rgba(255,255,255,.43); }
    .sol-credit-step b { display: block; margin-top: .4rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.35rem; font-weight: 650; line-height: 1; color: #fff; }
    .sol-credit-step--ok b { color: var(--public-success, #a7f3d0); }
    .sol-credit-step--risk b { color: #fde68a; }
    .sol-credit-step strong { display: block; margin-top: .35rem; font-size: 0.875rem; font-weight: 550; line-height: 1.4; color: rgba(255,255,255,.55); }
    .sol-credit-split { margin-top: .65rem; }
    .sol-credit-bar { display: flex; height: .42rem; overflow: hidden; border-radius: 999px; background: rgba(255,255,255,.08); }
    .sol-credit-bar i { background: linear-gradient(90deg,#34d399,#10b981); }
    .sol-credit-bar u { background: linear-gradient(90deg,#f0b355,#e59a34); }
    .sol-credit-legend { display: flex; flex-wrap: wrap; gap: .45rem 1rem; margin-top: .5rem; }
    .sol-credit-legend span { display: inline-flex; align-items: center; gap: .35rem; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .05em; text-transform: uppercase; color: rgba(255,255,255,.5); }
    .sol-credit-legend span::before { content: ''; width: .38rem; height: .38rem; border-radius: 50%; }
    .sol-credit-legend--ok::before { background: #34d399; }
    .sol-credit-legend--risk::before { background: #f0b355; }
    .sol-transition { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: .5rem; margin-top: 1rem; }
    .sol-transition-year { position: relative; padding: .85rem .15rem 0; }
    .sol-transition-year::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 2px; border-radius: 999px; background: rgba(255,255,255,.1); }
    .sol-transition-year::after { content: ''; position: absolute; top: 0; left: 0; width: var(--fase,100%); height: 2px; border-radius: 999px; background: #fde68a; }
    .sol-transition-year strong { display: block; font-family: 'Fraunces',Georgia,serif; font-size: 1.05rem; color: #fde68a; }
    .sol-transition-year span { display: block; margin-top: .25rem; font-size: 0.875rem; line-height: 1.4; color: rgba(255,255,255,.5); }
    .sol-reform-note { margin-top: 1rem; border-left: 2px solid rgba(253,230,138,.45); padding-left: .85rem; font-size: 0.875rem; line-height: 1.55; color: rgba(255,255,255,.5); }

    .sol-clearance-grid { display: grid; grid-template-columns: minmax(0,.75fr) minmax(0,1.25fr); gap: clamp(2.5rem,7vw,6rem); align-items: center; }
    .sol-compare { border: 1px solid var(--public-border, #d9e1ea); border-radius: 1rem; padding: 1rem; background: var(--public-surface, #fff); box-shadow: 0 28px 65px -45px rgba(15,35,65,.45); }
    .sol-compare-doc { display: flex; align-items: center; justify-content: space-between; gap: 1rem; border: 1px solid var(--public-border, #e5eaf0); border-radius: .75rem; padding: .7rem .85rem; background: linear-gradient(180deg,var(--public-surface, #fbfcfe),var(--public-soft, #f4f7fb)); }
    .sol-compare-doc-label { display: block; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-compare-doc strong { display: block; margin-top: .3rem; font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .02em; color: var(--sol-ink); }
    .sol-compare-verdict { display: inline-flex; flex: 0 0 auto; align-items: center; gap: .35rem; border: 1px solid #fde68a; border-radius: 999px; padding: .35rem .6rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #b45309; background: var(--public-soft, #fffbeb); }
    .sol-compare-verdict::before { content: ''; width: .38rem; height: .38rem; border-radius: 50%; background: #b45309; }
    .sol-compare-head { display: grid; grid-template-columns: minmax(0,1fr) auto minmax(0,1fr); gap: .75rem; align-items: center; padding: 1rem .25rem .55rem; }
    .sol-compare-head span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-compare-head span:last-child { text-align: right; }
    .sol-compare-head i { display: block; margin-top: .25rem; font-family: ui-monospace, monospace; font-size: 0.875rem; font-style: normal; font-weight: 600; letter-spacing: .06em; text-transform: none; color: var(--public-muted, #526175); }
    .sol-compare-head b { width: 1.7rem; height: 1px; background: var(--public-soft, #d5dde6); }
    .sol-compare-row { position: relative; display: grid; grid-template-columns: minmax(0,1fr) auto minmax(0,1fr); gap: .75rem; align-items: center; border: 1px solid var(--public-border, #e2e7ed); border-radius: .7rem; padding: 1.35rem .8rem .7rem; background: var(--public-surface, #fff); transition: border-color .18s ease, box-shadow .18s ease; }
    .sol-compare-row:hover { border-color: var(--public-border, #c6d2de); box-shadow: 0 14px 30px -26px rgba(15,35,65,.5); }
    .sol-compare-row + .sol-compare-row { margin-top: .4rem; }
    .sol-compare-row + .sol-compare-row::after { content: ''; position: absolute; top: -.4rem; left: 50%; width: 1px; height: .4rem; background: var(--public-soft, #e2e7ed); transform: translateX(-50%); }
    .sol-compare-row--alert { border-color: #fde68a; background: var(--public-soft, #fffdf6); }
    .sol-compare-field { position: absolute; top: .42rem; left: 50%; font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); transform: translateX(-50%); }
    .sol-compare-value { min-width: 0; font-size: 0.875rem; font-weight: 600; line-height: 1.4; color: var(--public-muted, #3f4a59); }
    .sol-compare-value:last-child { text-align: right; }
    .sol-compare-row--alert .sol-compare-value:last-child { font-weight: 750; color: #b45309; }
    .sol-match { display: grid; place-items: center; width: 1.7rem; height: 1.7rem; border-radius: 50%; font-size: 0.875rem; font-weight: 800; color: var(--sol-green); background: var(--public-soft, #ecfdf5); }
    .sol-match--alert { color: #b45309; background: var(--public-soft, #fef3c7); }
    .sol-compare-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-top: .85rem; border-top: 1px dashed var(--public-border, #dce2e9); padding-top: .8rem; font-size: 0.875rem; color: var(--public-muted, #526175); }
    .sol-compare-foot strong { font-weight: 750; color: var(--sol-ink); }
    .sol-compare-tag { font-family: ui-monospace, monospace; font-size: 0.875rem; letter-spacing: .06em; text-transform: uppercase; color: var(--public-muted, #526175); }

    .sol-atlas { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: .75rem; }
    .sol-atlas-card { min-height: 10.5rem; border: 1px solid var(--sol-line); border-radius: .85rem; padding: 1rem; background: var(--public-surface, #fff); }
    .sol-atlas-card span { font-family: ui-monospace, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--sol-blue); }
    .sol-atlas-card h3 { margin-top: .75rem; font-family: 'Fraunces',Georgia,serif; font-size: 1.08rem; font-weight: 650; color: var(--sol-ink); }
    .sol-atlas-card p { margin-top: .45rem; font-size: 0.875rem; line-height: 1.55; color: var(--public-muted, #526175); }

    .sol-final { position: relative; isolation: isolate; padding: clamp(4.5rem,8vw,7rem) 0; text-align: center; color: #fff; background: #0b1424; }
    .sol-final h2 { max-width: 55rem; margin: 1rem auto 0; font-family: 'Fraunces',Georgia,serif; font-size: clamp(2.35rem,5vw,4.25rem); font-weight: 600; line-height: 1.04; letter-spacing: -.038em; }
    .sol-final p { max-width: 42rem; margin: 1rem auto 0; font-size: .95rem; line-height: 1.7; color: rgba(255,255,255,.67); }
    .sol-final-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .8rem; margin-top: 1.6rem; }

    /* ---- Portas por vertical (hub /solucoes) ---- */
    .sol-doors { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 1rem; margin-top: 2.2rem; }
    .sol-door {
        display: flex; flex-direction: column; min-height: 22rem;
        padding: 1.5rem 1.35rem 1.35rem; border: 1px solid var(--sol-line); border-radius: 1rem;
        background: var(--public-surface, #fff); text-decoration: none; color: inherit; transition: .2s ease;
    }
    .sol-door:hover, .sol-door:focus-visible { border-color: var(--sol-blue); transform: translateY(-3px); box-shadow: 0 18px 40px -28px rgba(16,35,63,.55); }
    .sol-door-tag {
        align-self: flex-start; padding: .28rem .6rem; border-radius: 999px;
        background: var(--sol-sky); color: var(--sol-blue);
        font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace;
        font-size: 0.875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase;
    }
    .sol-door h3 { margin-top: 1rem; font-family: 'Fraunces', Georgia, serif; font-size: 1.5rem; font-weight: 600; letter-spacing: -.02em; color: var(--sol-ink); }
    .sol-door > p { margin-top: .6rem; font-size: .89rem; line-height: 1.65; color: var(--sol-muted); }
    .sol-door-items { margin-top: 1.1rem; display: grid; gap: .42rem; }
    .sol-door-item { display: flex; align-items: flex-start; gap: .5rem; font-size: 0.875rem; line-height: 1.45; color: var(--public-muted, #4a5666); }
    .sol-door-item::before { content: ''; flex: none; width: .3rem; height: .3rem; margin-top: .48rem; border-radius: 50%; background: var(--sol-blue); }
    .sol-door-go { margin-top: auto; padding-top: 1.2rem; display: inline-flex; align-items: center; gap: .45rem; font-size: 0.875rem; font-weight: 700; color: var(--sol-blue); }
    .sol-door:hover .sol-door-go { gap: .75rem; }

    /* ---- Mapa de trilhas (o mesmo motor, três entradas) ---- */
    .sol-tracks { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .85rem; margin-top: 1.9rem; }
    .sol-track { padding: 1.15rem 1.1rem; border: 1px solid var(--sol-line); border-radius: .9rem; background: var(--public-surface, #fff); }
    .sol-track-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .sol-track-head strong { font-size: .93rem; font-weight: 700; color: var(--sol-ink); }
    .sol-track-head em { font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 0.875rem; font-style: normal; letter-spacing: .1em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-track-steps { margin-top: .85rem; display: grid; gap: .5rem; }
    .sol-track-step { display: grid; grid-template-columns: 1.5rem 1fr; gap: .55rem; align-items: baseline; font-size: 0.875rem; line-height: 1.5; color: var(--public-muted, #4a5666); }
    .sol-track-step i { font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-style: normal; font-size: 0.875rem; font-weight: 700; color: var(--sol-blue); }
    .sol-track-foot { margin-top: .95rem; padding-top: .7rem; border-top: 1px dashed var(--sol-line); font-size: 0.875rem; line-height: 1.5; color: var(--public-muted, #526175); }

    /* ---- Linhas de preço e de produto ---- */
    .sol-price-grid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .85rem; margin-top: 1.6rem; }
    .sol-price-card { padding: 1.2rem 1.1rem; border: 1px solid var(--sol-line); border-radius: .9rem; background: var(--public-surface, #fff); display: flex; flex-direction: column; }
    .sol-price-card small { font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 0.875rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--public-muted, #526175); }
    .sol-price-card strong { margin-top: .55rem; font-family: 'Fraunces', Georgia, serif; font-size: 1.75rem; font-weight: 600; letter-spacing: -.02em; color: var(--sol-ink); }
    .sol-price-card b { margin-top: .1rem; font-size: 0.875rem; font-weight: 600; color: var(--public-muted, #526175); }
    .sol-price-card p { margin-top: .75rem; font-size: 0.875rem; line-height: 1.6; color: var(--sol-muted); }
    .sol-price-card em { margin-top: auto; padding-top: .9rem; font-style: normal; font-size: 0.875rem; line-height: 1.5; color: var(--public-muted, #526175); }

    /* ---- Linha do tempo (movimentações, prazos) ---- */
    .sol-timeline { margin-top: 1rem; border: 1px solid var(--sol-line); border-radius: .8rem; background: var(--public-surface, #fff); overflow: hidden; }
    .sol-timeline-row { display: grid; grid-template-columns: 5.4rem 1fr auto; gap: .75rem; align-items: center; padding: .72rem .95rem; }
    .sol-timeline-row + .sol-timeline-row { border-top: 1px solid var(--public-border, #eef1f5); }
    .sol-timeline-row small { font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 0.875rem; color: var(--public-muted, #526175); }
    .sol-timeline-row span { font-size: 0.875rem; line-height: 1.45; color: var(--public-muted, #354150); }
    .sol-timeline-row b { font-size: 0.875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--sol-blue); white-space: nowrap; }
    .sol-timeline-row--alert { background: var(--public-soft, #fffbeb); }
    .sol-timeline-row--alert b { color: #b45309; }

    /* ---- Kit de fontes (due diligence) ---- */
    .sol-kit-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .55rem; margin-top: 1.1rem; }
    .sol-kit-item { display: flex; align-items: flex-start; gap: .55rem; padding: .7rem .85rem; border: 1px solid var(--sol-line); border-radius: .6rem; background: var(--public-surface, #fff); }
    .sol-kit-item svg { flex: none; width: 1rem; height: 1rem; margin-top: .1rem; color: var(--sol-green); }
    .sol-kit-item div { display: grid; gap: .12rem; }
    .sol-kit-item strong { font-size: 0.875rem; font-weight: 700; color: var(--sol-ink); }
    .sol-kit-item span { font-size: 0.875rem; line-height: 1.45; color: var(--sol-muted); }

    /* ---- Catálogo de fontes (seção compartilhada pelas 4 páginas) ---- */
    .sol-fontes-stats { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: .85rem; margin-top: 1.6rem; }
    .sol-fontes-stat { padding: 1.1rem 1.15rem; border: 1px solid var(--sol-line); border-radius: .9rem; background: var(--public-surface, #fff); }
    .sol-fontes-stat strong { display: block; font-family: 'Fraunces', Georgia, serif; font-size: clamp(2rem,3.4vw,2.85rem); font-weight: 600; line-height: 1; letter-spacing: -.03em; color: var(--sol-ink); }
    .sol-fontes-stat span { display: block; margin-top: .45rem; font-size: 0.875rem; line-height: 1.5; color: var(--sol-muted); }

    /* Ledger, não grid de cards: os grupos têm de 2 a 17 fontes, e card de altura uniforme
       deixaria "Patrimônio" (2) com metade do corpo vazio ao lado de "Integridade" (17). Aqui
       cada grupo é uma LINHA cuja altura é a do próprio conteúdo, e a lista flui em colunas —
       grupo grande fica com mais linhas de texto, não com um card gigante. */
    .sol-fontes-ledger { margin-top: 1.4rem; border: 1px solid var(--sol-line); border-radius: 1rem; background: var(--public-surface, #fff); overflow: hidden; }
    .sol-fontes-row { display: grid; grid-template-columns: 15.5rem minmax(0,1fr); gap: clamp(1rem,3vw,2.4rem); padding: 1.15rem clamp(1rem,2.2vw,1.5rem); }
    .sol-fontes-row + .sol-fontes-row { border-top: 1px solid var(--public-border, #eef1f5); }
    .sol-fontes-row--destaque { background: linear-gradient(90deg,var(--public-soft, #f8fbff) 0%,var(--public-surface, #fff) 55%); }
    .sol-fontes-row-label h3 { font-family: 'Fraunces', Georgia, serif; font-size: 1.08rem; font-weight: 600; line-height: 1.25; letter-spacing: -.015em; color: var(--sol-ink); }
    .sol-fontes-row-count {
        display: inline-flex; align-items: center; gap: .3rem; margin-top: .35rem;
        font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace;
        font-size: 0.875rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--sol-blue);
    }
    .sol-fontes-row-count::before { content: ''; width: .3rem; height: .3rem; border-radius: 50%; background: #10b981; box-shadow: 0 0 0 2px #d1fae5; }
    .sol-fontes-row-note { margin-top: .35rem; font-size: 0.875rem; line-height: 1.45; color: var(--public-muted, #526175); }

    /* `columns` em vez de grid: item de altura variável não deixa buraco, e a coluna se
       reequilibra sozinha quando o catálogo cresce. */
    .sol-fontes-list { columns: 3; column-gap: clamp(1rem,2.4vw,2rem); }
    .sol-fonte-item {
        display: flex; align-items: flex-start; gap: .45rem; padding: .16rem 0;
        break-inside: avoid; -webkit-column-break-inside: avoid;
        font-size: 0.875rem; line-height: 1.4; color: var(--public-muted, #414d5d);
    }
    .sol-fonte-item::before { content: ''; flex: none; width: .3rem; height: .3rem; margin-top: .43rem; border-radius: 50%; background: var(--public-soft, #cbd5e1); }
    .sol-fontes-row--destaque .sol-fonte-item::before { background: #10b981; box-shadow: 0 0 0 2px #d1fae5; }
    .sol-fonte-item b {
        margin-left: .1rem; padding: .02rem .28rem; border-radius: .25rem; background: var(--public-soft, #fef3c7);
        font-size: 0.875rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase;
        color: #92400e; white-space: nowrap;
    }

    /* ---- Split genérico de capítulo (texto + peça) ---- */
    .sol-split { display: grid; grid-template-columns: minmax(0,.85fr) minmax(0,1.15fr); gap: clamp(1.6rem,4vw,3.2rem); align-items: start; }
    .sol-note { margin-top: 1.1rem; padding: .8rem .95rem; border-left: 2px solid var(--sol-yellow); background: var(--public-soft, #fffdf5); font-size: 0.875rem; line-height: 1.6; color: #6b5a2a; }

    [data-sol-reveal] { opacity: 1; transform: none; }
    .js .solutions-page [data-sol-reveal] { opacity: 0; transform: translateY(18px); transition: opacity .55s ease, transform .55s ease; }
    .js .solutions-page [data-sol-reveal].is-visible { opacity: 1; transform: none; }

    @media (max-width: 1080px) {
        .sol-journey { grid-template-columns: repeat(3,minmax(0,1fr)); }
        .sol-journey-step + .sol-journey-step { border-left: 0; }
        .sol-journey-step { border: 1px solid var(--sol-line); margin: -1px 0 0 -1px; }
        .sol-atlas { grid-template-columns: repeat(2,minmax(0,1fr)); }
    }
    @media (max-width: 1080px) {
        .sol-fontes-row { grid-template-columns: 12rem minmax(0,1fr); }
        .sol-fontes-list { columns: 2; }
    }
    @media (max-width: 900px) {
        .sol-hero-grid, .sol-reform-grid, .sol-clearance-grid, .sol-chapter { grid-template-columns: 1fr; }
        .sol-cnpj-workspace { grid-template-columns: 1fr; }
        .sol-chapter-intro { position: static; }
        .sol-section-head { display: grid; }
        .sol-console-kpis { grid-template-columns: repeat(2,minmax(0,1fr)); }
    }
    @media (max-width: 680px) {
        .sol-shell { width: min(100% - 1.25rem,80rem); }
        .sol-anchor-nav { top: calc(var(--lp-header-mobile-height,72px) + env(safe-area-inset-top)); }
        .sol-hero { padding-top: 3.5rem; }
        .sol-hero h1 { font-size: clamp(2.65rem,13vw,3.7rem); }
        .sol-hero-copy { font-size: .95rem; line-height: 1.65; }
        .sol-hero-actions, .sol-final-actions { display: grid; grid-template-columns: 1fr; }
        .sol-hero-actions > *, .sol-final-actions > * { width: 100%; }
        .sol-hero-facts { display: grid; gap: .65rem; }
        .sol-radar { padding: .75rem; border-radius: 1rem; }
        .sol-radar-output, .sol-credit-steps, .sol-transition { grid-template-columns: 1fr; }
        .sol-anchor-list { margin-inline: -.625rem; padding-inline: .625rem; }
        .sol-section { padding: 4.5rem 0; }
        .sol-heading { font-size: 2.35rem; }
        .sol-journey, .sol-feature-grid, .sol-atlas { grid-template-columns: 1fr; }
        .sol-journey-step { min-height: 10.5rem; }
        .sol-feature-card--wide { grid-column: auto; }
        .sol-bridge-flow { grid-template-columns: 1fr; }
        .sol-feature-card { min-height: auto; }
        .sol-feature-meta { margin-top: 1rem; }
        .sol-console-kpis, .sol-console-chart { grid-template-columns: 1fr; }
        .sol-chart-bars { height: 6rem; }
        .sol-source-cloud { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .sol-source-chip { font-size: 0.875rem; }
        .sol-cnpj-analysis-head { display: grid; }
        .sol-cnpj-analysis-head p { text-align: left; }
        .sol-cnpj-layers, .sol-cnpj-actions { grid-template-columns: 1fr; }
        .sol-cnpj-layer { min-height: auto; }
        .sol-cnpj-layer p, .sol-cnpj-layer-meta { padding-right: 2.9rem; }
        .sol-sources-head { display: grid; gap: .15rem; }
        .sol-credit-sheet { padding: .75rem; }
        .sol-transition-year { display: grid; grid-template-columns: 4rem 1fr; gap: .6rem; align-items: center; }
        .sol-transition-year span { margin-top: 0; }
        .sol-doors, .sol-tracks, .sol-price-grid, .sol-kit-grid, .sol-split { grid-template-columns: 1fr; }
        .sol-fontes-stats { grid-template-columns: 1fr; }
        .sol-fontes-row { grid-template-columns: 1fr; gap: .7rem; }
        .sol-fontes-list { columns: 1; }
        .sol-timeline-row { grid-template-columns: 4.4rem 1fr; }
        .sol-door { min-height: auto; }
    }
    @media (prefers-reduced-motion: reduce) {
        .solutions-page *, .solutions-page *::before, .solutions-page *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
    }
</style>
