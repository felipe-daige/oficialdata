<style>
    .od-plan-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; align-items: stretch; }
    .od-plan-card { position: relative; display: flex; flex-direction: column; min-width: 0; padding: 22px 22px 20px; background: #fff; color: #132d50; border: 1px solid #d6e1ef; border-radius: 20px; overflow: hidden; box-shadow: 0 12px 30px -24px rgba(17,45,83,.34), 0 2px 8px -6px rgba(17,45,83,.16); font-family: var(--font-sans); transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; }
    .od-plan-card::before { position: absolute; inset: 0 0 auto; height: 4px; background: linear-gradient(90deg, #2563eb, #83b5f0); content: ''; }
    .od-plan-card:hover { transform: translateY(-4px); border-color: #a8c5f3; box-shadow: 0 24px 42px -30px #1d4f91; }
    .od-plan-card__name { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; min-height: 32px; }
    .od-plan-card .od-plan-card__name h3 { margin: 0; font-size: 22px; line-height: 1.3; font-weight: 750; letter-spacing: -.03em; color: inherit; }
    .od-plan-card__badge { flex: none; border-radius: 100px; padding: 5px 9px; font-size: 14px; font-weight: 750; }
    .od-plan-card__price { display: flex; align-items: baseline; flex-wrap: wrap; gap: 8px; margin: 14px 0 12px; color: inherit; }
    .od-plan-card__price strong { font-size: clamp(36px, 2.8vw, 42px); letter-spacing: .015em; line-height: 1; font-weight: 800; white-space: nowrap; }
    .od-plan-card__price > span, .od-plan-card__note { color: #63748b; font-size: 14px; line-height: 1.5; }
    .od-plan-card__note { margin: -4px 0 12px; }
    .od-plan-card__action { display: flex; flex-direction: column; align-items: center; gap: 8px; }
    .od-plan-card .od-plan-card__cta { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; max-width: 100%; padding: 11px 24px; border: 1px solid #1e4679; border-radius: 999px; background: #1e4679; font-family: inherit; font-size: 16px; line-height: 1.4; color: #fff; font-weight: 750; text-decoration: none; text-align: center; cursor: pointer; transition: background-color .2s ease; }
    .od-plan-card .od-plan-card__cta:hover { background: #15355e; border-color: #15355e; }
    .od-plan-card .od-plan-card__cta:focus-visible { outline: 3px solid #4787d4; outline-offset: 4px; }
    .od-plan-card .od-plan-card__cta:disabled { background: #edf1f6; border-color: #d6e1ef; color: #526175; cursor: default; }
    .od-plan-card__included { margin: 16px 0 6px; padding-top: 14px; border-top: 1px solid #e5ebf3; color: inherit; font-size: 14px; line-height: 1.5; font-weight: 700; }
    .od-plan-card__features { display: grid; gap: 0; padding: 0; margin: 0; list-style: none; }
    .od-plan-card__features li { display: flex; align-items: flex-start; gap: 10px; padding: 3px 0; font-size: 15px; line-height: 1.45; }
    .od-plan-card__check { flex: none; width: 16px; height: 16px; margin-top: 3px; color: #2563eb; }
    .od-plan-card__features li > span { min-width: 0; color: #46576e; font-weight: 400; overflow-wrap: break-word; }
    .od-plan-card__features li strong { color: #132d50; font-weight: 700; }
    /* Cota em duas linhas (2026-10-15): "15 consultas gratuitas /mês" e a nota. Eram quatro, e o card
       passava de 1.200px de altura no notebook. `display: contents` deixa número e "/mês" na mesma
       linha flexível do rótulo. */
    .od-plan-card__quota { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: center; column-gap: 8px; row-gap: 2px; margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; background: #eef4fb; text-align: center; }
    .od-plan-card__quota-valor { display: contents; }
    .od-plan-card__quota-num { order: 1; }
    .od-plan-card__quota-txt { order: 2; }
    .od-plan-card__quota-per { order: 3; }
    .od-plan-card__quota-hint { order: 4; flex-basis: 100%; text-wrap: balance; }
    .od-plan-card__quota-num { color: #123765; font-size: 32px; font-weight: 800; line-height: 1; letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
    .od-plan-card__quota-per { color: #53667e; font-size: 15px; font-weight: 600; }
    .od-plan-card__quota-txt { color: #123765; font-size: 16px; font-weight: 700; line-height: 1.3; }
    .od-plan-card__quota-hint { color: #53667e; font-size: 14px; font-weight: 500; line-height: 1.4; }
    .od-plan-card--featured .od-plan-card__quota { background: #214a7c; }
    .od-plan-card--featured .od-plan-card__quota-num, .od-plan-card--featured .od-plan-card__quota-txt { color: #fff; }
    .od-plan-card--featured .od-plan-card__quota-per, .od-plan-card--featured .od-plan-card__quota-hint { color: #d7e6f8; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__quota { background: #22344b; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__quota-num,
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__quota-txt { color: #edf4ff; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__quota-per,
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__quota-hint { color: #bdcce0; }
    .od-plan-card--featured { background: #123765; border: 2px solid #2563eb; padding: 25px 19px 21px; color: #fff; }
    .od-plan-card--featured::before { background: #74aef2; }
    .od-plan-card--featured .od-plan-card__features li > span, .od-plan-card--featured .od-plan-card__price > span, .od-plan-card--featured .od-plan-card__note { color: #d7e6f8; }
    .od-plan-card--featured .od-plan-card__features li strong { color: #fff; }
    .od-plan-card--featured .od-plan-card__check { color: #9cc7ff; }
    .od-plan-card--featured .od-plan-card__features li, .od-plan-card--featured .od-plan-card__included { border-color: rgba(218,234,253,.2); }
    .od-plan-card--featured .od-plan-card__cta { background: #fff; border-color: #fff; color: #123765; }
    .od-plan-card--featured .od-plan-card__cta:hover { background: #eaf3ff; border-color: #eaf3ff; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) { background: #17253a; border-color: #344760; color: #eef3fb; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__features li strong { color: #eef3fb; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__check { color: #8db6ee; }
    [data-theme="dark"] .od-plan-card:not(.od-plan-card--featured) .od-plan-card__features li > span,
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
    @media(max-width: 640px) { .od-plan-card__quota-per { order: 1; } .od-plan-grid { grid-template-columns: 1fr; } .od-plan-card { padding: 24px; } .od-plan-card--featured { padding: 23px; } .od-plan-card__price strong { font-size: 38px; } .od-plan-card--horizontal { grid-template-columns: 1fr; gap: 22px; } .od-plan-card--horizontal .od-plan-card__features { grid-template-columns: 1fr; } }
    @media(prefers-reduced-motion: reduce) { .od-plan-card, .od-plan-card__cta { transition: none; } .od-plan-card:hover { transform: none; } }
</style>
