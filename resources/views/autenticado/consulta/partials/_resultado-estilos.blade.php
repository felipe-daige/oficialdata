{{-- Composição específica do resultado; os renderizadores compartilhados conservam seus contratos. --}}
<style>
.consulta-resultado { --ui-action:#0646d8; --ui-action-solido:#0646d8; color:var(--ui-text); background:var(--ui-surface)!important; font-family:var(--font-sans); }
:root[data-theme="dark"] .consulta-resultado { --ui-action:#a4c4ff; --ui-action-solido:#215de9; }
.consulta-resultado__pagina { max-width:1320px; margin-inline:auto; }
.consulta-resultado__cabecalho { display:flex; align-items:center; justify-content:space-between; gap:16px; padding:8px 0 16px; border-bottom:1px solid var(--ui-border); margin-bottom:20px; }
.consulta-resultado__cabecalho:not(:has(.consulta-resultado__acoes-topo)) { display:none; }
.consulta-resultado__contexto { margin-top:20px; padding-top:16px; border-top:1px solid var(--ui-border); color:var(--ui-text-soft); font-size:14px; }
.consulta-mesa__toolbar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; border-bottom:1px solid var(--ui-border); margin-bottom:20px; }
.consulta-mesa__toolbar .consulta-mesa__modes { margin-bottom:0; border-bottom:0; }
.consulta-mesa__toolbar .consulta-resultado__acoes-topo { padding-bottom:8px; }
@media(max-width:767px) {
 .consulta-mesa__toolbar { gap:8px; margin-bottom:12px; }
 .consulta-mesa__toolbar .consulta-mesa__modes { width:100%; margin-bottom:0; }
 .consulta-mesa__toolbar .consulta-resultado__acoes-topo { width:100%; }
}
.consulta-resultado__acoes-topo { display:flex; flex-wrap:wrap; align-items:center; gap:12px; }
.consulta-resultado__nova { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:44px; border:1px solid var(--ui-tint-action-border); border-radius:5px; color:var(--ui-action); background:var(--ui-surface); }
.consulta-resultado__exportar { min-height:44px!important; gap:8px; padding:10px 16px!important; font-size:14px; font-weight:600; border-radius:6px; background:var(--ui-action-solido)!important; color:#fff!important; border-color:var(--ui-action-solido)!important; }
.consulta-resultado__exportar > svg { width:18px; height:18px; flex-shrink:0; }
.consulta-resultado__exportar:hover { filter:brightness(1.08); }
.consulta-resultado__nao-aplicadas { padding:0 16px; }
.consulta-resultado__nao-aplicadas[open] { padding-bottom:12px; }
.consulta-resultado__titulo-lista { margin:24px 0; font-size:14px; }
.consulta-resultado__titulo-lista--unico { display:none!important; }
.consulta-resultado__paginacao { padding:20px 0; font-size:14px; }
.consulta-ficha { min-width:0; padding:0 0 24px; border-bottom:1px solid var(--ui-border); }
.consulta-ficha__identidade { margin:24px 20px; padding-left:24px; border-left:5px solid var(--ui-action-solido); }
.consulta-ficha__nome { min-width:0; }
.consulta-ficha__nome h2 { font-size:clamp(24px,2.5vw,36px); font-weight:700; line-height:1.25; color:var(--ui-text); overflow-wrap:anywhere; }
.consulta-ficha__nome h2 .truncate { white-space:normal; overflow:visible; text-overflow:clip; }
.consulta-ficha__nome h2 :is(a,span) { font-weight:700; }
.consulta-ficha__documento { display:flex; flex-wrap:wrap; gap:8px 20px; margin-top:12px; font-size:16px; color:var(--ui-text-muted); }
.consulta-ficha__documento > span + span { padding-left:20px; border-left:1px solid var(--ui-border); }
.consulta-ficha__execucao { margin-top:8px; font-size:14px; color:var(--ui-text-muted); }
.consulta-ficha__ver-sinalizacoes { display:flex; align-items:center; gap:16px; text-align:left; min-height:44px; color:var(--ui-action); text-decoration:underline; text-underline-offset:4px; border-radius:4px; }
.consulta-ficha__ver-sinalizacoes:hover { background:var(--ui-surface); }
.consulta-ficha__sintese { display:flex; flex-wrap:wrap; align-items:center; gap:16px; padding:12px 24px; margin:24px 0 16px; border-radius:6px; background:var(--ui-tint-action-bg); }
.consulta-ficha__sintese p { display:flex; align-items:center; gap:16px; flex:1 1 220px; font-size:16px; color:var(--ui-text); }
.consulta-ficha__sintese p + p { border-left:1px solid var(--ui-tint-action-border); padding-left:24px; }
.consulta-ficha__sintese svg { width:24px; height:24px; flex-shrink:0; color:var(--ui-action); }
.consulta-ficha__sinalizacoes { padding:8px 0; color:var(--ui-text-muted); font-size:14px; }
.consulta-ficha__sinalizacoes:not([open]) { display:none; }
.consulta-ficha__sinalizacoes ul { padding:12px 20px; list-style:disc; line-height:1.7; }
.consulta-ficha__mensagem { font-size:16px; line-height:1.6; margin:12px 0; overflow-wrap:anywhere; }
.consulta-ficha__detalhe { min-width:0; }
.consulta-ficha__apoio { margin-top:24px; font-size:14px; }
.consulta-resultado__organizar { grid-column:1; grid-row:1; font-size:14px; }
.consulta-resultado__organizar summary { list-style:none; }
.consulta-resultado__organizar summary::-webkit-details-marker { display:none; }
.consulta-resultado__organizar[open] { grid-column:1 / -1; }
.consulta-resultado__organizar summary { width:max-content; max-width:100%; }
.consulta-resultado__organizar > div { width:100%; margin-top:10px; padding-top:12px; border-top:1px solid var(--ui-border); }
.consulta-resultado__reconsultar { grid-column:3; grid-row:1; justify-self:end; }
.consulta-resultado #rede-acompanhamento-concluido { margin-top:28px; }
.consulta-resultado__acoes { border:1px solid var(--ui-tint-action-border); border-radius:6px; padding:10px; background:var(--ui-surface-muted); }
.consulta-resultado__acoes [data-proximos-passos-acoes] { display:grid; grid-template-columns:minmax(240px,max-content) minmax(0,1fr) max-content; align-items:start; gap:8px; width:100%; }
.consulta-resultado__acoes [data-proximos-passos-acoes] > * { min-width:0; }
.consulta-resultado__acao { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:44px; padding:10px 14px; border:1px solid transparent; border-radius:5px; color:var(--ui-action); background:transparent; font-size:14px; font-weight:500; line-height:1.4; cursor:pointer; text-align:center; }
.consulta-resultado__acao svg { width:18px; height:18px; flex-shrink:0; }
.consulta-resultado__acao:hover { background:var(--ui-tint-action-bg); }
.consulta-resultado__acoes .consulta-resultado__acao.auth-control { color:var(--ui-action)!important; }
.consulta-resultado__acoes .consulta-resultado__reconsultar.auth-control { color:#fff!important; }
.consulta-resultado__monitorar { grid-column:2; grid-row:1; justify-self:start; border-left-color:var(--ui-tint-action-border); border-radius:0 5px 5px 0; }
.consulta-resultado__acoes [data-proximos-passos-acoes]:not(:has(.consulta-resultado__organizar)) .consulta-resultado__monitorar { grid-column:1; border-left-color:transparent; }
.consulta-resultado__processos { grid-column:1 / -1; grid-row:2; justify-self:start; }
.consulta-resultado__reconsultar { background:#153456; border-color:#153456; color:#fff; font-weight:600; }
.consulta-resultado__reconsultar:hover { background:#204872; border-color:#204872; }
:root[data-theme="dark"] .consulta-resultado__reconsultar { background:#215de9; border-color:#215de9; }
:root[data-theme="dark"] .consulta-resultado__reconsultar:hover { background:#326ef6; border-color:#326ef6; }
.consulta-resultado__acoes .auth-control { min-height:44px!important; }
.consulta-resultado :is(button,a,input,select,summary):focus-visible { outline:2px solid var(--ui-action); outline-offset:3px; }
.consulta-resultado summary { cursor:pointer; min-height:44px; align-content:center; }
.consulta-mesa { color:var(--ui-text); margin-top:12px; }
.consulta-mesa [hidden] { display:none!important; }
.consulta-mesa :is(button,input,select) { min-height:44px; }
.consulta-mesa__modes { display:flex; gap:12px; border-bottom:1px solid var(--ui-border); margin-bottom:20px; }
.consulta-mesa__modes button { min-height:52px; padding:12px 16px; border-bottom:2px solid transparent; font-size:16px; color:var(--ui-text-muted); }
.consulta-mesa__modes [aria-selected=true] { color:var(--ui-action); border-color:var(--ui-action-solido); font-weight:600; }
.consulta-mesa__modes button:hover { background:var(--ui-surface-muted); }
.consulta-mesa__workspace { display:grid; grid-template-columns:280px minmax(0,1fr); align-items:stretch; border:1px solid var(--ui-border); border-radius:5px; overflow:hidden; }
.consulta-mesa__sidebar { min-width:0; background:var(--ui-surface-muted); border-right:1px solid var(--ui-border); }
.consulta-mesa__search { display:block; padding:14px; border-bottom:1px solid var(--ui-border); }
.consulta-mesa__search input { width:100%; min-height:44px; border:1px solid var(--ui-border); border-radius:5px; padding:10px 12px; background:var(--ui-surface); color:var(--ui-text); font-size:16px; }
.consulta-mesa__index { display:flex; flex-direction:column; max-height:680px; overflow:auto; }
.consulta-mesa__index button { flex-shrink:0; display:flex; align-items:flex-start; gap:12px; text-align:left; padding:14px; border-bottom:1px solid var(--ui-border); min-width:0; min-height:72px; color:var(--ui-text); }
.consulta-mesa__index button:hover { background:var(--ui-tint-action-bg); }
.consulta-mesa__index [aria-current=true] { background:var(--ui-tint-action-bg); box-shadow:inset 3px 0 var(--ui-action-solido); }
.consulta-mesa__index button::after { content:'›'; align-self:center; margin-left:auto; font-size:24px; color:var(--ui-action); }
.consulta-mesa span[aria-hidden][style*="width:"]:has(img), .consulta-mesa img { background-color:#fff!important; filter:none!important; }
.consulta-mesa__source-text { min-width:0; }
.consulta-mesa__index strong { display:block; line-height:1.45; font-size:16px; font-weight:600; overflow-wrap:anywhere; }
.consulta-mesa__index small { display:block; margin-top:6px; color:var(--ui-text-muted); font-size:14px; line-height:1.5; }
.consulta-mesa__index button > [aria-hidden] { width:40px!important; height:40px!important; }
.consulta-mesa__mobile, .consulta-mesa__mobile-status { display:none; }
.consulta-mesa__content { min-width:0; display:flex; flex-direction:column; }
.consulta-mesa .consulta-fontes-mosaic { display:block; height:100%; }
.consulta-mesa .consulta-fontes-mosaic-card { min-width:0; scroll-margin-top:100px; }
.consulta-mesa[data-mode=analise] .consulta-fontes-mosaic-card { height:100%; }
.consulta-mesa .consulta-fonte-leitura { border:0!important; border-radius:0; background:var(--ui-surface); display:flex; flex-direction:column; height:100%; }
.consulta-mesa .consulta-fonte-leitura > button { min-height:88px; padding:16px 24px; background:var(--ui-surface); align-items:center; }
.consulta-mesa .consulta-fonte-leitura > button > span:first-child { min-width:0; }
.consulta-mesa .consulta-fonte-leitura > button > span:first-child > span { margin-top:0; }
.consulta-mesa .consulta-fonte-leitura [data-card-titulo] { font-size:20px; color:var(--ui-text); line-height:1.4; }
.consulta-mesa .consulta-fonte-leitura__origem { display:block; font-size:14px; color:var(--ui-text-muted); margin:6px 0 0; }
.consulta-mesa__panorama-result { display:none; }
.consulta-mesa[data-mode=panorama] .consulta-mesa__panorama-result { display:block; margin-top:16px; font-size:18px; font-weight:600; color:var(--ui-text); }
.consulta-mesa[data-mode=analise] .consulta-fonte-leitura > button > span:last-child { display:none; }
.consulta-mesa .consulta-fonte-leitura > div[id] { flex:1; padding:0; display:grid; grid-template-columns:minmax(0,1fr); grid-template-rows:1fr auto; gap:0; }
.consulta-mesa .consulta-fonte-leitura > div[id] > * { margin:0!important; }
.consulta-mesa .consulta-fonte-leitura > div[id][data-has-evidence] { grid-template-columns:minmax(0,1fr) 280px; }
.consulta-mesa__reading { min-width:0; padding:28px; }
.consulta-mesa .consulta-fonte-leitura__resultado { font-size:24px; line-height:1.35; font-weight:600; margin:8px 0 28px; color:var(--ui-text); }
.consulta-mesa .consulta-mesa__document-result { display:flex; align-items:center; gap:16px; color:var(--ui-tint-green-text); }
.consulta-mesa__document-result::before { content:'✓'; display:flex; align-items:center; justify-content:center; width:48px; height:48px; flex-shrink:0; border-radius:50%; background:#008966; color:#fff; font-size:28px; }
.consulta-mesa__reading > * + * { margin-top:20px; }
.consulta-mesa__reading :is(dl,ul) { min-width:0; }
.consulta-mesa__reading dl { grid-template-columns:repeat(2,minmax(0,1fr)); gap:24px; }
.consulta-mesa__reading dt { font-size:14px; color:var(--ui-text-muted); }
.consulta-mesa__reading dd { font-size:16px; line-height:1.6; font-family:var(--font-sans); color:var(--ui-text); }
.consulta-mesa__reading :is(p,li) { font-size:16px; line-height:1.6; }
.consulta-mesa__reading :is(.text-xs,.text-sm) { font-size:14px; }
.consulta-mesa__evidence { min-width:0; padding:24px 18px; border-left:1px solid var(--ui-border); background:var(--ui-surface-muted); }
.consulta-mesa__evidence h3 { font-size:16px; font-weight:600; margin:0 0 8px; }
.consulta-mesa__document-name { font-size:14px; line-height:1.5; margin-bottom:16px; overflow-wrap:anywhere; color:var(--ui-text-muted); }
.consulta-mesa__document-cover { display:grid; place-items:center; min-height:200px; margin-bottom:14px; border:1px solid var(--ui-border); border-radius:5px; background:var(--ui-surface); }
.consulta-mesa__document-icon { display:block; width:72px; height:90px; color:var(--ui-action); }
.consulta-mesa .consulta-mesa__document-cover--preview { display:block; min-height:0; background:#fff; overflow:hidden; }
.consulta-mesa__preview-open { display:block; width:100%; min-height:200px; text-align:center; background:#fff; color:#475569; cursor:pointer; }
.consulta-mesa__preview-open img { display:block; width:100%; height:auto; max-height:340px; object-fit:contain; }
.consulta-mesa__preview-message { display:block; padding:20px 14px; font-size:14px; line-height:1.5; }
.consulta-mesa__preview-open:hover { box-shadow:inset 0 0 0 2px var(--ui-action-solido); }
.consulta-mesa__index-status { display:flex!important; align-items:baseline; gap:8px; }
.consulta-mesa__index-status::before { content:''; width:8px; height:8px; flex-shrink:0; border-radius:50%; background:var(--ui-text-muted); }
.consulta-mesa__index-status--positivo::before { background:#008966; }
.consulta-mesa__evidence .consulta-fonte-leitura__acoes { display:flex; flex-direction:column; align-items:stretch; margin:0; }
.consulta-mesa__evidence .consulta-fonte-leitura__verificador { flex:initial; margin-top:20px; }
.consulta-mesa__evidence .consulta-fonte-leitura__link-linha { flex-wrap:wrap; }
.consulta-mesa__evidence a:not(.consulta-fonte-leitura__endereco) { min-height:44px; width:100%; font-size:14px; }
.consulta-mesa__evidence [data-comprovante-slot] { display:block!important; }
.consulta-mesa__evidence [data-comprovante-pendente] { opacity:1!important; color:var(--ui-text-muted)!important; background:var(--ui-surface)!important; border:1px solid var(--ui-border); min-height:44px; }
.consulta-mesa__parametros { grid-column:1 / -1; margin:0!important; border-top:1px solid var(--ui-border); padding:8px 24px; font-size:14px; }
.consulta-mesa__parametros > summary { color:var(--ui-text)!important; }
.consulta-mesa__parametros dl { padding:16px 0; gap:20px; }
.consulta-mesa__empty { padding:20px; color:var(--ui-text-muted); font-size:16px; }
.consulta-mesa[data-mode=panorama] .consulta-mesa__workspace { border:0; display:block; }
.consulta-mesa[data-mode=panorama] .consulta-mesa__sidebar { background:transparent; border:0; }
.consulta-mesa[data-mode=panorama] .consulta-mesa__search { padding:0 0 20px; border:0; max-width:420px; }
.consulta-mesa[data-mode=panorama] :is(.consulta-mesa__index,.consulta-mesa__mobile) { display:none; }
.consulta-mesa[data-mode=panorama] .consulta-fontes-mosaic { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }
.consulta-mesa[data-mode=panorama] .consulta-fonte-leitura { height:100%; border:1px solid var(--ui-border)!important; border-radius:5px; }
.consulta-mesa[data-mode=panorama] .consulta-fonte-leitura > div[id] { display:none; }
.consulta-mesa[data-mode=panorama] .consulta-fonte-leitura > button { min-height:140px; height:100%; flex-wrap:wrap; }
.consulta-mesa [data-estado-visual=irregular] { --estado-texto:var(--ui-tint-red-text, #dc2626); --estado-fundo:#dc2626; }
.consulta-mesa :is([data-estado-visual=regular],[data-estado-visual=documento]) { --estado-texto:var(--ui-tint-green-text, #047857); --estado-fundo:#008966; }
.consulta-mesa [data-estado-visual=atencao] { --estado-texto:var(--ui-tint-amber-text, #b45309); --estado-fundo:#d97706; }
.consulta-mesa [data-estado-visual=nao_encontrado] { --estado-texto:var(--ui-text-muted, #64748b); --estado-fundo:#64748b; }
.consulta-mesa [data-estado-visual] .consulta-mesa__status-alerta { display:flex; align-items:center; gap:16px; color:var(--estado-texto); }
.consulta-mesa__status-alerta::before { content:'!'; display:grid; place-items:center; width:48px; height:48px; flex-shrink:0; border-radius:50%; background:var(--estado-fundo); color:#fff; font-size:28px; }
.consulta-mesa [data-estado-visual=nao_encontrado] .consulta-mesa__status-alerta::before { content:'−'; }
.consulta-mesa [data-estado-visual] .consulta-mesa__index-status { color:var(--estado-texto, var(--ui-text-muted)); }
.consulta-mesa [data-estado-visual] .consulta-mesa__index-status::before { background:var(--estado-fundo, #008966); }
.consulta-mesa [data-estado-visual=informativo] .consulta-mesa__index-status::before { background:var(--ui-text-muted); }
.consulta-mesa [data-estado-visual] .consulta-mesa__panorama-result { color:var(--estado-texto, var(--ui-text)); }
@media(max-width:1200px) {
 .consulta-mesa__workspace { grid-template-columns:230px minmax(0,1fr); }
 .consulta-mesa .consulta-fonte-leitura > div[id][data-has-evidence] { grid-template-columns:minmax(0,1fr); }
 .consulta-mesa__evidence { border-left:0; border-top:1px solid var(--ui-border); }
 .consulta-mesa__document-cover { display:none; }
 .consulta-mesa .consulta-mesa__document-cover--preview { width:140px; margin:0 auto 14px; }
 .consulta-mesa__preview-open { min-height:160px; }
 .consulta-mesa__preview-open img { max-height:190px; }
}
@media(max-width:767px) {
 /* A barra da conta acompanha a rolagem nesta tela, liberando espaço para a leitura. */
 body:has(.consulta-resultado) .mobile-auth-topbar { position:relative; }
 .consulta-resultado__pagina { padding:12px!important; }
 .consulta-resultado__cabecalho { flex-direction:column; align-items:stretch; gap:10px; margin-bottom:16px; padding:0 0 12px; }
 .consulta-resultado__contexto { margin-top:4px; }
 .consulta-resultado__acoes-topo { gap:8px; }
 .consulta-resultado__nova { flex:1; }
 .consulta-resultado__nao-aplicadas { padding:0 12px; }
 .consulta-resultado__nao-aplicadas[open] { padding-bottom:12px; }
 .consulta-ficha { padding-bottom:16px; }
 .consulta-ficha__identidade { margin:16px 0; padding-left:12px; border-left-width:4px; }
 .consulta-ficha__nome h2 { font-size:22px; }
 .consulta-ficha__documento { gap:4px 10px; margin-top:6px; font-size:14px; }
 .consulta-ficha__documento > span + span { padding-left:0; border:0; }
 .consulta-ficha__sintese { display:block; padding:10px 12px; margin:16px 0 8px; }
 .consulta-ficha__sintese p { font-size:14px; gap:10px; min-height:28px; }
 .consulta-ficha__sintese p + p { border:0; padding:0; margin-top:4px; }
 .consulta-ficha__sintese svg { width:20px; height:20px; }
 .consulta-ficha__sinalizacoes { padding:0; }
 .consulta-mesa { margin-top:8px; }
 .consulta-mesa__modes { gap:0; margin-bottom:12px; }
 .consulta-mesa__modes button { flex:1; min-height:44px; padding:8px; font-size:14px; }
 .consulta-mesa__workspace { display:block; }
 .consulta-mesa__sidebar { position:relative; border:0; background:var(--ui-surface); }
 .consulta-mesa__search { padding:8px 56px 8px 8px; }
 .consulta-mesa__index { display:none; max-height:300px; }
 .consulta-mesa--buscando[data-mode=analise] .consulta-mesa__index { display:flex; }
 /* A seta abre o seletor nativo; a busca mostra as fontes correspondentes. */
 .consulta-mesa__mobile { display:block; position:absolute; top:8px; right:8px; width:44px; height:44px; border:1px solid var(--ui-border); border-radius:4px; color:var(--ui-action); }
 .consulta-mesa__mobile::before { content:'⌄'; display:grid; place-items:center; height:100%; font-size:24px; }
 .consulta-mesa__mobile:focus-within { outline:2px solid var(--ui-action); outline-offset:2px; }
 .consulta-mesa__mobile select { position:absolute; inset:0; width:100%; height:100%; opacity:0; font-size:16px; }
 .consulta-mesa .consulta-fonte-leitura > button { min-height:84px; padding:12px; }
 .consulta-mesa .consulta-fonte-leitura > button > span:first-child > [aria-hidden] { width:44px!important; height:44px!important; }
 .consulta-mesa .consulta-fonte-leitura [data-card-titulo] { font-size:16px; }
 .consulta-mesa .consulta-fonte-leitura__origem { margin-top:2px; line-height:1.4; }
 .consulta-mesa[data-mode=analise] .consulta-mesa__mobile-status { display:block; margin-top:4px; font-size:14px; font-weight:600; color:var(--ui-text); }
 .consulta-mesa[data-mode=analise] .consulta-mesa__mobile-status--positivo { display:flex; align-items:center; gap:8px; color:var(--ui-tint-green-text); }
 .consulta-mesa__mobile-status--positivo::before { content:'✓'; display:grid; place-items:center; width:28px; height:28px; flex-shrink:0; border-radius:50%; background:#008966; color:#fff; font-size:18px; }
 .consulta-mesa[data-mode=analise] [data-estado-visual] .consulta-mesa__mobile-status { color:var(--estado-texto, var(--ui-text)); }
 .consulta-mesa[data-mode=analise] [data-estado-visual=regular] .consulta-mesa__mobile-status { color:var(--ui-tint-green-text); }
 .consulta-mesa[data-mode=analise] :is([data-estado-visual=irregular],[data-estado-visual=atencao],[data-estado-visual=nao_encontrado]) .consulta-mesa__mobile-status { display:flex; align-items:center; gap:8px; }
 .consulta-mesa :is([data-estado-visual=irregular],[data-estado-visual=atencao],[data-estado-visual=nao_encontrado]) .consulta-mesa__mobile-status::before { content:'!'; display:grid; place-items:center; width:28px; height:28px; border-radius:50%; background:var(--estado-fundo); color:#fff; }
 .consulta-mesa [data-estado-visual=nao_encontrado] .consulta-mesa__mobile-status::before { content:'−'; }
 .consulta-mesa [data-estado-visual] .consulta-mesa__reading .consulta-fonte-leitura__resultado { display:none; }
 .consulta-mesa .consulta-fonte-leitura > div[id] { grid-template-rows:auto; }
 .consulta-mesa__reading { padding:16px 12px; }
 .consulta-mesa .consulta-fonte-leitura__resultado { display:none; }
 .consulta-mesa__reading > * + * { margin-top:14px; }
 .consulta-mesa__reading dl { grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px 12px; }
 .consulta-mesa__reading dd { overflow-wrap:anywhere; }
 .consulta-mesa__reading [data-ressalvas] { margin-bottom:16px; }
 .consulta-mesa__evidence { grid-row:1; padding:12px; border-top:0; border-bottom:1px solid var(--ui-border); }
 .consulta-mesa__evidence h3 { margin:0 0 8px; font-size:14px; }
 .consulta-mesa__document-name { margin-bottom:10px; }
 .consulta-mesa__parametros { padding:4px 12px; }
 .consulta-mesa[data-mode=panorama] .consulta-fontes-mosaic { grid-template-columns:minmax(0,1fr); }
 .consulta-resultado__acoes [data-proximos-passos-acoes] { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
 .consulta-resultado__acoes [data-proximos-passos-acoes] > * { width:100%; min-width:0; white-space:normal; }
 .consulta-resultado__acoes .consulta-resultado__reconsultar { grid-column:1 / -1; grid-row:2; justify-self:stretch; }
 .consulta-resultado__acoes .consulta-resultado__processos { grid-column:1 / -1; grid-row:2; }
 .consulta-resultado__acoes [data-proximos-passos-acoes]:has(.consulta-resultado__processos) .consulta-resultado__reconsultar { grid-row:3; }
 .consulta-resultado__acoes [data-proximos-passos-acoes]:not(:has(.consulta-resultado__organizar)) .consulta-resultado__monitorar { grid-column:1 / -1; }
 .consulta-resultado__acao-complemento { display:none; }
 .consulta-resultado__organizar summary { width:100%; padding:10px 8px; }
 .consulta-resultado__organizar[open] summary { width:calc(50% - 4px); }
 .consulta-resultado__acao { padding:10px 8px; }
 .consulta-resultado__paginacao :is(a,span.inline-flex) { min-height:44px; }
}
@media(max-width:359px) {
 .consulta-resultado__acoes-topo { flex-direction:column; align-items:stretch; }
 .consulta-resultado__acoes-topo > .auth-control { width:100%; }
}
/* Ações em uma linha; rolagem local conserva os rótulos no celular. */
.consulta-resultado__acoes { overflow-x:auto; }
.consulta-resultado__acoes [data-proximos-passos-acoes] { display:flex; flex-wrap:nowrap; align-items:flex-start; width:max-content; min-width:100%; }
.consulta-resultado__acoes [data-proximos-passos-acoes] > * { flex:0 0 auto; width:auto; white-space:nowrap; }
.consulta-resultado__acoes .consulta-resultado__organizar { order:0; }
.consulta-resultado__acoes .consulta-resultado__monitorar { order:1; }
.consulta-resultado__acoes .consulta-resultado__processos { order:2; }
.consulta-resultado__acoes .consulta-resultado__reconsultar { order:3; margin-left:auto; }
.consulta-resultado__acoes .consulta-resultado__acao { white-space:nowrap; }
.consulta-resultado__acoes .consulta-resultado__acao-complemento { display:inline; }
.consulta-resultado__acoes .consulta-resultado__organizar summary { width:max-content; }
.consulta-mesa [data-estado-visual=sem_processos] { --estado-texto:var(--ui-tint-green-text, #047857); --estado-fundo:#008966; }
@media(prefers-reduced-motion:reduce) { .consulta-mesa * { scroll-behavior:auto!important; transition:none!important; animation:none!important; } }
</style>
