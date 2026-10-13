@once
<style>
    .od-public-plans { --plan-ink: #183455; --plan-muted: #53667e; --plan-line: #dbe4ef; --plan-soft: #f2f6fb; }
    .od-public-plans__intro { display: flex; flex-wrap: wrap; gap: 12px 28px; margin: 0 0 28px; color: var(--plan-muted); font-size: 15px; line-height: 1.5; }
    .od-public-plans__intro span { display: inline-flex; gap: 9px; align-items: center; }
    .od-public-plans__intro span::before { content: ''; width: 7px; height: 7px; flex: none; border-radius: 50%; background: #4d84c1; }
    .od-public-plans .od-plan-grid { gap: 18px; }
    .od-public-plans .od-plan-card { border-radius: 18px; box-shadow: 0 8px 28px -24px #173e70; padding: 24px 20px; }
    .od-public-plans .od-plan-card:hover { transform: none; box-shadow: 0 12px 32px -24px #173e70; }
    .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__intro { display: contents; }
    .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__name { order: 0; min-height: 62px; align-content: start; gap: 8px; }
    .od-public-plans .od-plan-card .od-plan-card__name h3 { font-size: 23px; letter-spacing: -.025em; }
    .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__price { order: 1; margin: 10px 0 14px; }
    .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__note { order: 1; }
    .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__benefits { order: 2; margin: 6px 0 22px; }
    .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__action { order: 3; margin-top: auto; align-items: stretch; }
    .od-public-plans .od-plan-card .od-plan-card__cta { border-radius: 10px; }
    .od-public-plans .od-plan-card__included { margin: 18px 0 4px; padding-top: 0; border: 0; font-size: 14px; }
    .od-public-plans .od-plan-card__features li { grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); align-items: start; padding: 10px 0; font-size: 15px; line-height: 1.5; gap: 12px; }
    .od-public-plans .od-plan-card__features li strong { color: var(--plan-muted); }
    .od-public-plans .od-plan-card__quota { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; padding: 16px; border-radius: 12px; background: var(--plan-soft); }
    .od-public-plans .od-plan-card__quota > strong { color: var(--plan-ink); font-size: 26px; line-height: 1.2; letter-spacing: -.03em; }
    .od-public-plans .od-plan-card__quota > span { color: var(--plan-muted); font-size: 14px; line-height: 1.5; }
    .od-public-plans .od-plan-card--featured { border-color: #387ee0; background: #123765; }
    .od-public-plans .od-plan-card--featured .od-plan-card__quota { background: #214a7c; }
    .od-public-plans .od-plan-card--featured .od-plan-card__quota > strong { color: #fff; }
    .od-public-plans .od-plan-card--featured .od-plan-card__quota > span,
    .od-public-plans .od-plan-card--featured .od-plan-card__features li strong { color: #d7e6f8; }
    .od-public-plans .od-plan-card--horizontal { margin-top: 6px; gap: 36px; }
    .od-public-plans .od-plan-card[data-plano-card="free"]::before { display: none; }
    .od-public-plans .od-plan-card--horizontal .od-plan-card__quota { margin-bottom: 16px; }
    .od-public-plans__rules { margin-top: 24px; }
    .od-public-plans__compare { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; padding: 24px 0; font-size: 16px; }
    .od-public-plans__compare a { color: var(--plan-ink); font-weight: 650; text-decoration: underline; text-underline-offset: 5px; }
    .od-public-plans__compare > span { color: var(--plan-muted); }
    [data-theme="dark"] .od-public-plans { --plan-ink: #edf4ff; --plan-muted: #bdcce0; --plan-line: #344760; --plan-soft: #22344b; }
    .pricing-page .pricing-hero { min-height: auto; padding-top: clamp(40px, 5vw, 72px); padding-bottom: 64px; }
    .pricing-page .pricing-hero h1 { font-size: clamp(36px, 4.7vw, 64px); line-height: 1.08; max-width: 760px; }
    .pricing-page .pricing-hero-copy { font-size: 16px; max-width: 640px; }
    .pricing-page .pricing-hero-grid { align-items: center; gap: 48px; }
    .pricing-page .pricing-ledger { transform: none; }
    .pricing-page .pricing-ledger > .pricing-balance-note { color: #c4d2e5; font-size: 16px; line-height: 1.6; }
    .pricing-page .pricing-kicker { text-transform: none; letter-spacing: .02em; }
    .pricing-page .pricing-soon { margin-top: 24px; padding: 20px; border: 1px solid var(--pricing-line); border-radius: 14px; background: var(--public-surface, #fff); display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; }
    .pricing-page .pricing-soon-badge { border-radius: 6px; padding: 4px 8px; font-size: 14px; }
    .pricing-page .pricing-soon h3 { margin: 0; font-size: 16px; font-weight: 600; }
    .pricing-page .pricing-soon ul { display: flex; flex-wrap: wrap; gap: 8px 20px; margin: 0; padding: 0; list-style: none; font-size: 14px; color: var(--pricing-muted); }

    .pricing-page .pricing-section { padding-block: clamp(48px, 6vw, 80px); }
    .pricing-page #planos { scroll-margin-top: 100px; }
    .pricing-page .pricing-cycle button:focus-visible, .od-public-plans a:focus-visible { outline: 3px solid #4787d4; outline-offset: 4px; }
    @media(max-width: 1240px) { .od-public-plans .od-plan-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media(max-width: 1000px) {
        .od-public-plans .od-plan-card--horizontal { grid-template-columns: minmax(180px, .8fr) minmax(0, 1.4fr); gap: 24px; }
        .od-public-plans .od-plan-card--horizontal .od-plan-card__features { grid-template-columns: 1fr; }
    }
    @media(max-width: 640px) {
        .od-public-plans .od-plan-grid { grid-template-columns: 1fr; gap: 18px; }
        .od-public-plans .od-plan-card { padding: 22px; }
        .od-public-plans .od-plan-card[data-plano-card="free"] { order: -1; }
        .od-public-plans .od-plan-card:not(.od-plan-card--horizontal) .od-plan-card__name { min-height: 32px; }
        .od-public-plans .od-plan-card__quota { flex-wrap: nowrap; }
        .od-public-plans .od-plan-card__quota > strong { font-size: 24px; white-space: nowrap; }
        .od-public-plans .od-plan-card--horizontal { grid-template-columns: 1fr; gap: 24px; }
        .od-public-plans__intro { gap: 10px; flex-direction: column; margin-bottom: 22px; }
        .pricing-page .pricing-hero-grid { gap: 28px; }
        .pricing-page .pricing-shell { width: calc(100% - 32px); }
    }
</style>
@endonce
