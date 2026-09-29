{{-- Estilos locais: acompanham a view na navegação SPA e usam os tokens dos dois temas. --}}
<style>
    .consulta-resultado { color:var(--ui-text); }
    .consulta-resultado__pagina { max-width:1440px; margin-inline:auto; }
    .consulta-resultado__cabecalho { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:8px; padding-bottom:8px; border-bottom:1px solid var(--ui-border); }
    .consulta-resultado__titulo-contexto { display:flex; align-items:baseline; flex-wrap:wrap; gap:4px 16px; }
    .consulta-resultado__titulo-contexto h1 { margin:0; font-size:20px; line-height:1.4; }
    .consulta-resultado__contexto { display:flex; flex-wrap:wrap; gap:2px 12px; margin:0; font-size:14px; color:var(--ui-text-muted); }
    .consulta-resultado__acoes-topo { align-self:flex-end; }
    .consulta-resultado__exportar { background:var(--ui-action-solido)!important; border-color:var(--ui-action-solido)!important; color:#fff!important; padding-inline:12px; }
    .consulta-resultado__exportar svg { width:18px; height:18px; }
    .consulta-resultado__titulo-lista { margin-bottom:8px; }
    .consulta-resultado__titulo-lista > div > span:first-child { font-size:14px; }
    .consulta-resultado__paginacao { padding:18px 0 0; font-size:14px; }
    .consulta-resultado__acoes { box-shadow:none; }
    .consulta-resultado__acoes > div { flex-wrap:wrap; }
    .consulta-resultado__acoes [data-proximos-passos-acoes] { grid-auto-flow:row; grid-template-columns:repeat(2,minmax(0,1fr)); width:100%; }
    .consulta-ficha { min-width:0; overflow:hidden; border:1px solid var(--ui-border); border-radius:12px; background:var(--ui-surface); box-shadow:0 3px 12px rgb(15 23 42 / 3%); }
    .consulta-ficha__identidade { display:flex; align-items:center; gap:16px; padding:24px 28px; border-bottom:1px solid var(--ui-border); }
    .consulta-ficha__avatar { display:flex; align-items:center; justify-content:center; flex-shrink:0; width:52px; height:52px; border:1px solid var(--ui-tint-action-border); border-radius:12px; color:var(--ui-action); background:var(--ui-tint-action-bg); }
    .consulta-ficha__avatar svg { width:26px; height:26px; }
    .consulta-ficha__nome { min-width:0; flex:1; overflow-wrap:break-word; }
    .consulta-ficha__tipo { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
    .consulta-ficha__nome h3 { margin-top:4px; font-size:22px; line-height:1.35; }
    .consulta-ficha__nome h3 .truncate { white-space:normal; overflow:visible; text-overflow:clip; font-weight:600; }
    .consulta-ficha__documento { margin-top:6px; }
    .consulta-ficha__status { flex-shrink:0; }
    .consulta-ficha__visao { display:flex; flex-direction:column; gap:8px; padding:12px 28px; }
    .consulta-ficha__sintese { min-width:0; }
    .consulta-ficha__sintese:empty { display:none; }
    .consulta-ficha__leitura { margin:0; line-height:1.5; overflow-wrap:anywhere; }
    .consulta-ficha__dados { display:flex; flex-wrap:wrap; gap:4px 20px; margin:0; }
    .consulta-ficha__mensagem { margin-top:4px; }
    .consulta-ficha__dados > div { display:flex; flex-wrap:wrap; gap:4px; }
    .consulta-ficha__dados dt { font-size:14px; color:var(--ui-text-muted); }
    .consulta-ficha__dados dd { margin:0; font-size:14px; color:var(--ui-text-muted); overflow-wrap:anywhere; }
    .consulta-ficha__sinalizacoes { margin-top:18px; padding:14px 16px; border:1px solid var(--ui-tint-amber-border); border-radius:8px; background:var(--ui-tint-amber-bg); }
    .consulta-ficha__respostas { padding:0 28px 24px; }
    .consulta-ficha__certidoes { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0 24px; }
    .consulta-ficha__certidao { display:grid; grid-template-columns:8px minmax(0,1fr) auto; gap:10px; align-items:start; padding:12px 0; border-top:1px solid var(--ui-border); }
    .consulta-ficha__detalhe-barra { display:flex; justify-content:space-between; align-items:center; gap:16px; padding:18px 28px; border-top:1px solid var(--ui-border); background:var(--ui-surface-muted); }
    .consulta-ficha__toggle { display:inline-flex; align-items:center; justify-content:center; gap:10px; flex-shrink:0; border:1px solid var(--ui-tint-action-border); border-radius:6px; background:var(--ui-surface); color:var(--ui-action); font-weight:600; cursor:pointer; }
    .consulta-ficha__toggle[aria-expanded="true"] .consulta-ficha__chevron { transform:rotate(180deg); }
    .consulta-ficha__detalhe { padding:24px 28px; border-top:1px solid var(--ui-border); }
    .consulta-ficha__navegacao { display:flex; align-items:center; justify-content:flex-end; gap:12px; margin-bottom:18px; }
    .consulta-ficha__navegacao select { max-width:100%; width:320px; }
    .consulta-resultado [data-fonte-chave] { scroll-margin-top:100px; }
    .consulta-resultado .consulta-fontes-mosaic, .consulta-resultado .consulta-fontes-mosaic-column { gap:16px; }
    .consulta-resultado .consulta-fontes-mosaic-card > div { border-radius:8px; }
    .consulta-resultado .consulta-fontes-mosaic-card > div > button { flex-wrap:wrap; gap:10px; padding:16px; }
    .consulta-resultado .consulta-fontes-mosaic-card > div > button > span:first-child { flex-basis:100%; }
    .consulta-resultado .consulta-fontes-mosaic-card [data-card-titulo] { white-space:normal; overflow:visible; font-size:14px; }
    .consulta-resultado .consulta-fontes-mosaic-card > div > button > span:nth-child(2) { flex:1; flex-wrap:wrap; justify-content:space-between; }
    .consulta-resultado :is(button,a,select):focus-visible { outline:2px solid var(--ui-action); outline-offset:3px; }
    @media(min-width:1280px) {
        .consulta-resultado__acoes [data-proximos-passos-acoes] { display:flex; flex-wrap:wrap; width:auto; }
    }
    @media(max-width:767px) {
        .consulta-resultado__acoes-topo { align-self:stretch; }
        .consulta-resultado__exportar { width:auto; flex-shrink:0; }
        .consulta-ficha__identidade { padding:20px; gap:12px; }
        .consulta-ficha__avatar { width:44px; height:44px; border-radius:8px; }
        .consulta-ficha__nome h3 { font-size:18px; }
        .consulta-ficha__visao { gap:8px; padding:12px 20px; }
        .consulta-ficha__respostas { padding:0 20px 20px; }
        .consulta-ficha__certidoes { grid-template-columns:minmax(0,1fr); }
        .consulta-ficha__certidao { grid-template-columns:8px minmax(0,1fr); }
        .consulta-ficha__certidao > span:last-child { grid-column:2; }
        .consulta-ficha__detalhe-barra { align-items:stretch; flex-direction:column; padding:18px 20px; }
        .consulta-ficha__detalhe { padding:16px; }
        .consulta-ficha__navegacao { align-items:stretch; flex-direction:column; gap:8px; }
        .consulta-ficha__navegacao select { width:100%; }
        .consulta-resultado__paginacao > div { flex-wrap:wrap; }
        .consulta-resultado__paginacao :is(a,span.inline-flex) { min-height:44px; }
        .consulta-resultado__acoes [data-proximos-passos-acoes] { grid-template-columns:minmax(0,1fr); }
        .consulta-resultado__acoes .auth-control { white-space:normal; text-align:center; }
    }
</style>
