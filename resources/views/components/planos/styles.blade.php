<style>
    .od-plan-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; align-items: stretch; }
    .od-plan-card { position: relative; display: flex; flex-direction: column; min-width: 0; padding: 26px 20px 22px; background: #fff; color: #132d50; border: 1px solid #d6e1ef; border-radius: 20px; overflow: hidden; box-shadow: 0 12px 30px -24px rgba(17,45,83,.34), 0 2px 8px -6px rgba(17,45,83,.16); font-family: var(--font-sans); transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; }
    .od-plan-card::before { position: absolute; inset: 0 0 auto; height: 4px; background: linear-gradient(90deg, #2563eb, #83b5f0); content: ''; }
    .od-plan-card:hover { transform: translateY(-4px); border-color: #a8c5f3; box-shadow: 0 24px 42px -30px #1d4f91; }
    .od-plan-card__name { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; min-height: 32px; }
    .od-plan-card .od-plan-card__name h3 { margin: 0; font-size: 24px; line-height: 1.3; font-weight: 750; letter-spacing: -.03em; color: inherit; }
    .od-plan-card__badge { flex: none; border-radius: 100px; padding: 5px 9px; font-size: 14px; font-weight: 750; }
    .od-plan-card__price { display: flex; align-items: baseline; flex-wrap: wrap; gap: 8px; margin: 20px 0 16px; color: inherit; }
    .od-plan-card__price strong { font-size: clamp(30px, 2.5vw, 38px); letter-spacing: .015em; line-height: 1; font-weight: 800; white-space: nowrap; }
    .od-plan-card__price > span, .od-plan-card__note { color: #63748b; font-size: 15px; line-height: 1.5; }
    .od-plan-card__note { margin: -6px 0 14px; }
    .od-plan-card__action { display: flex; flex-direction: column; align-items: center; gap: 8px; }
    .od-plan-card .od-plan-card__cta { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; max-width: 100%; padding: 11px 24px; border: 1px solid #1e4679; border-radius: 999px; background: #1e4679; font-family: inherit; font-size: 16px; line-height: 1.4; color: #fff; font-weight: 750; text-decoration: none; text-align: center; cursor: pointer; transition: background-color .2s ease; }
    .od-plan-card .od-plan-card__cta:hover { background: #15355e; border-color: #15355e; }
    .od-plan-card .od-plan-card__cta:focus-visible { outline: 3px solid #4787d4; outline-offset: 4px; }
    .od-plan-card .od-plan-card__cta:disabled { background: #edf1f6; border-color: #d6e1ef; color: #526175; cursor: default; }
    .od-plan-card__included { margin: 23px 0 11px; padding-top: 19px; border-top: 1px solid #e5ebf3; color: inherit; font-size: 15px; line-height: 1.5; font-weight: 750; }
    .od-plan-card__features { display: grid; gap: 0; padding: 0; margin: 0; list-style: none; }
    .od-plan-card__features li { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); align-items: center; gap: 8px; padding: 9px 0; border-bottom: 1px solid #eef1f6; font-size: 16px; line-height: 1.4; }
    .od-plan-card__features li:last-child { border-bottom: 0; }
    .od-plan-card__features li strong { min-width: 0; color: #33445b; font-weight: 500; }
    .od-plan-card__features li span { overflow-wrap: break-word; color: inherit; font-weight: 750; text-align: right; }
    .od-plan-card--featured { background: #123765; border: 2px solid #2563eb; padding: 25px 19px 21px; color: #fff; }
    .od-plan-card--featured::before { background: #74aef2; }
    .od-plan-card--featured .od-plan-card__features li strong, .od-plan-card--featured .od-plan-card__price > span, .od-plan-card--featured .od-plan-card__note { color: #d7e6f8; }
    .od-plan-card--featured .od-plan-card__features li, .od-plan-card--featured .od-plan-card__included { border-color: rgba(218,234,253,.2); }
    .od-plan-card--featured .od-plan-card__cta { background: #fff; border-color: #fff; color: #123765; }
    .od-plan-card--featured .od-plan-card__cta:hover { background: #eaf3ff; border-color: #eaf3ff; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) { background: #17253a; border-color: #344760; color: #eef3fb; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__features li strong,
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__price > span,
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__note { color: #bdcce0; }
    [data-theme="dark"] .od-plan-card .od-plan-card__features li, [data-theme="dark"] .od-plan-card .od-plan-card__included { border-color: #344760; }
    [data-theme="dark"] .od-plan-card .od-plan-card__cta:disabled { background: #26364b; border-color: #526175; color: #bdcce0; }
    html[data-theme="dark"] .od-plan-card--featured .od-plan-card__cta { color: #123765; }
    .od-plan-offer { margin: 18px 0 0; }
    .od-plan-card--horizontal { grid-column: 1 / -1; display: grid; grid-template-columns: minmax(220px, .8fr) minmax(0, 2fr); gap: 32px; align-items: start; }
    .od-plan-card--horizontal .od-plan-card__included { margin-top: 0; padding-top: 0; border-top: 0; }
    .od-plan-card--horizontal .od-plan-card__features { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 28px; }
    .od-plan-card--horizontal .od-plan-card__action { align-items: flex-start; }
    @media(max-width: 1240px) { .od-plan-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media(max-width: 640px) { .od-plan-grid { grid-template-columns: 1fr; } .od-plan-card { padding: 24px; } .od-plan-card--featured { padding: 23px; } .od-plan-card__price strong { font-size: 38px; } .od-plan-card--horizontal { grid-template-columns: 1fr; gap: 22px; } .od-plan-card--horizontal .od-plan-card__features { grid-template-columns: 1fr; } }
    @media(prefers-reduced-motion: reduce) { .od-plan-card, .od-plan-card__cta { transition: none; } .od-plan-card:hover { transform: none; } }
</style>
