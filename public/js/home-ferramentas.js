/* Demonstrações locais da vitrine de ferramentas. Nenhuma consulta é executada. */
(()=>{
'use strict';
let dispose=()=>{};
function init(){
const root=document.querySelector('[data-home-tools]');
if(!root){dispose();return;}
if(root.dataset.toolsReady)return;
dispose();
const icons = {
  calculator:'<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8v4H8zM8 14h1m6 0h1m-8 4h1m6 0h1"/>',
  search:'<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
  graph:'<circle cx="12" cy="5" r="3"/><circle cx="5" cy="19" r="3"/><circle cx="19" cy="19" r="3"/><path d="m10.5 7.7-4 8.6m7-8.6 4 8.6M8 19h8"/>',
  process:'<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6m-6 4h6m-6 4h3"/>',
  calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18"/>',
  report:'<path d="M5 3h9l5 5v13H5zM14 3v6h5M8 17v-3m4 3v-5m4 5v-2"/>',
  code:'<path d="m8 6-6 6 6 6m8-12 6 6-6 6m-3-15-2 18"/>',
  person:'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
  building:'<path d="M4 21V3h12v18m0-12h4v12M8 7h4m-4 4h4m-4 4h4M2 21h20"/>',
  home:'<path d="m2 11 10-9 10 9M5 9v12h14V9M9 21v-8h6v8"/>',
  car:'<path d="m5 7 2-4h10l2 4 2 4v7H3v-7zM3 11h18M6 18v3m12-3v3M6 14h2m8 0h2"/>',
  check:'<path d="m5 12 4 4L19 6"/>',
  expand:'<path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5"/>',
  copy:'<rect x="8" y="7" width="12" height="15" rx="2"/><path d="M16 7V2H3v15h5"/>'
};
const icon = (name,cls='') => `<svg class="icon ${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${icons[name] || icons.search}</svg>`;
const tools = [
  {id:'consultar',title:'Consultar',panel:'Resultados e documentos',label:'consultas',icon:'search',url:'/solucoes/consultas'},
  {id:'investigar',title:'Investigar',panel:'Mapa de investigação',label:'investigação',icon:'graph',url:'/solucoes/investigacao'},
  {id:'processos',title:'Acompanhar processos',panel:'Movimentações e prazos',label:'processos',icon:'process',url:'/solucoes/monitoramento'},
  {id:'calculadoras',title:'Calculadoras',panel:'Cálculos judiciais',label:'calculadoras',icon:'calculator',url:'/solucoes/calculadoras',onlySide:true},
  {id:'organizar',title:'Organizar o escritório',panel:'Agenda e tarefas',label:'o escritório',icon:'calendar',url:'/solucoes/escritorio'},
  {id:'relatorios',title:'Gerar relatórios',panel:'Relatório Completo',label:'relatórios',icon:'report',url:'/solucoes/relatorios'},
  {id:'api',title:'Integrar via API',panel:'Dados para o seu sistema',label:'as APIs',icon:'code',url:'/apis'}
];
const chip=(text,type='green')=>`<span class="chip ${type}">${text}</span>`;
const scenes={
  consultar:()=>`<div class="consult-scene scene"><div class="consult-ui"><div class="document-tabs"><span class="chosen">${icon('person')}Pessoa</span><span>${icon('building')}Empresa</span><span>${icon('home')}Imóvel</span></div><div class="search-preview"><span>Nome, CPF ou CNPJ</span><span>${icon('search')}</span></div><div class="identity"><span class="avatar">${icon('building')}</span><div><small>CONSULTA DEMONSTRATIVA</small><strong>Atlas Tecnologia Demo</strong><span>Dados cadastrais localizados</span></div>${chip('Concluída')}</div><div class="sources"><div class="sources-title">Fontes consultadas <span>04 / 04</span></div>${[['RF','Receita Federal','Dados cadastrais'],['PG','PGFN / Receita','CND Federal'],['TS','Tribunal do Trabalho','CNDT'],['CX','Caixa Econômica','FGTS']].map(([short,title,desc])=>`<div class="source-row"><span class="source-logo">${short}</span><div><strong>${title}</strong><small>${desc}</small></div><span class="source-check">${icon('check')}</span></div>`).join('')}</div></div><div class="certificate-stack"><div class="certificate-back"></div><div class="certificate"><div class="certificate-mark">${icon('report')}</div><small>RECEITA FEDERAL · PGFN</small><h3>CERTIDÃO NEGATIVA<br>DE DÉBITOS</h3><div class="certificate-line"></div><dl><dt>Nome empresarial</dt><dd>Atlas Tecnologia Demo</dd><dt>Documento</dt><dd>Identificação demonstrativa</dd><dt>Situação</dt><dd class="certificate-ok">Nada consta</dd></dl><div class="seal">${icon('check')} Documento disponível</div><div class="certificate-bottom"><span>EXEMPLO ILUSTRATIVO<br>Sem validade documental</span><span class="qr-pattern" aria-hidden="true"></span></div></div></div></div>`,
  investigar:()=>`<div class="graph-scene scene"><div class="graph-hint">${icon('graph')} Conexões de Atlas Tecnologia Demo</div><div class="graph-space"><svg class="connections" viewBox="0 0 920 520" preserveAspectRatio="none" aria-hidden="true"><path d="M460 260 C460 110 220 260 220 110M460 260 C460 110 700 260 700 110M460 260H145M460 260H775M460 260 C460 410 240 260 240 420M460 260 C460 410 680 260 680 420"/></svg><div class="graph-label l1">Sócia</div><div class="graph-label l2">Administrador</div><div class="graph-label l3">Participação</div><div class="graph-label l4">Vínculo</div><div class="graph-label l5">Propriedade</div><div class="graph-label l6">Propriedade</div>${[
    ['center','building','Alvo da investigação','Atlas Tecnologia Demo','blue'],['top-left','person','Pessoa','Ana · Demonstração','purple'],['top-right','building','Empresa','Brava · Demonstração','green'],['middle-left','building','Empresa','Solare · Demonstração','purple'],['middle-right','person','Pessoa','Marcos · Demonstração','orange'],['bottom-left','home','Imóvel','Apartamento','orange'],['bottom-right','car','Veículo','Automóvel','green']
  ].map(([position,ic,type,name,color])=>`<div class="graph-node ${position} ${color}"><span class="node-icon">${icon(ic)}</span><div><small>${type}</small><strong>${name}</strong></div></div>`).join('')}</div><div class="graph-key"><span><i></i>Relações demonstrativas</span><span>7 conexões visíveis</span></div></div>`,
  processos:()=>`<div class="process-scene scene"><div class="case-head"><span class="avatar">${icon('process')}</span><div><small>PROCESSO DEMONSTRATIVO</small><h3>Atlas Tecnologia Demo</h3><span>Procedimento comum cível · TJSP</span></div>${chip('Monitorado')}</div><div class="process-body"><div class="timeline"><div class="timeline-head">Últimas movimentações${chip('1 nova','blue')}</div>${[
    ['active','17 OUT','Despacho proferido','Intimação para manifestação das partes.','Movimentação mais recente'],['','14 OUT','Petição juntada','Documento adicionado aos autos.',''],['','09 OUT','Conclusos para decisão','Encaminhado para análise do juízo.','']
  ].map(([cl,date,title,desc,badge])=>`<div class="timeline-item ${cl}"><span class="timeline-dot"></span><div><small>${date} 2026</small><h4>${title}</h4><p>${desc}</p>${badge?chip(badge,'blue'):''}</div></div>`).join('')}</div><aside class="deadline"><span class="deadline-icon">${icon('calendar')}</span><small>PRÓXIMO PRAZO</small><strong>23 out</strong><span class="deadline-year">2026</span><div class="deadline-line"></div><h4>Manifestação das partes</h4><p>Prazo demonstrativo vinculado à movimentação.</p>${chip('Na sua agenda','blue')}</aside></div></div>`,
  organizar:()=>`<div class="office-scene scene"><div class="office-top"><div><small>SUA SEMANA</small><h3>Outubro <span>2026</span></h3></div><span>19 – 23 out</span></div><div class="office-body"><div class="calendar-preview"><div class="calendar-days"><span></span>${[['SEG','19'],['TER','20'],['QUA','21'],['QUI','22'],['SEX','23']].map(([d,n])=>`<div class="${n==='20'?'today':''}"><small>${d}</small><strong>${n}</strong></div>`).join('')}</div><div class="calendar-grid">${['09:00','10:00','11:00','12:00','14:00'].map((h,i)=>`<span class="hour" style="grid-row:${i+1}">${h}</span>`).join('')}<div class="event blue-event e1"><strong>Reunião com cliente</strong><span>09:00 · Atlas Demo</span></div><div class="event green-event e2"><strong>Consulta de certidões</strong><span>10:00 · Documentos</span></div><div class="event purple-event e3"><strong>Audiência</strong><span>11:00 · Videoconferência</span></div><div class="event orange-event e4"><strong>Revisão de contrato</strong><span>14:00 · Equipe</span></div></div></div><aside class="task-preview"><div class="tasks-title"><h4>Tarefas</h4><span>+</span></div>${[['Revisar contrato','Hoje','red'],['Protocolar petição','Hoje','red'],['Retornar ao cliente','Amanhã','blue'],['Preparar documentos','22 out','gray'],['Atualizar carteira','23 out','gray']].map(([name,date,type],i)=>`<div class="task-row"><span class="task-checkbox ${i===0?'checked':''}">${i===0?icon('check'):''}</span><div><strong>${name}</strong>${chip(date,type)}</div></div>`).join('')}<div class="task-summary"><span>1 de 5 concluídas</span><div><i></i></div></div></aside></div></div>`,
  relatorios:()=>`<div class="reports-scene scene"><div class="paper-back"><div class="paper-small-brand">OficialData</div><h4>Resultados por fonte</h4><div class="paper-rule"></div>${[['Receita Federal','Ativa'],['CNDT','Negativa'],['FGTS','Regular'],['CND Federal','Positiva']].map(([name,status])=>`<div class="report-source"><strong>${name}</strong><span>${status}</span></div>`).join('')}<div class="paper-lines"></div></div><div class="report-paper"><div class="report-brand">OficialData <span>RELATÓRIO · DEMONSTRAÇÃO</span></div><div class="report-opening"><small>RELATÓRIO COMPLETO</small><h3>Atlas Tecnologia Demo</h3><span>Consulta demonstrativa · 17 de outubro de 2026</span></div><div class="report-indicators"><div><strong>08</strong><span>Fontes consultadas</span></div><div><strong>01</strong><span>Apontamento</span></div><div><strong>04</strong><span>Documentos</span></div></div><div class="report-section-title"><span>01</span><h4>O que exige atenção</h4></div><div class="report-finding"><small>CND FEDERAL · RECEITA / PGFN</small><strong>Certidão positiva</strong><span>Confira o documento e o detalhamento da fonte.</span></div><div class="report-section-title"><span>02</span><h4>Resultados por fonte</h4></div><div class="report-table"><div><strong>Fonte</strong><strong>Resultado</strong></div><div><span>Receita Federal</span><span>Cadastro ativo</span></div><div><span>CNDT</span><span>Certidão negativa</span></div><div><span>FGTS</span><span>Regular</span></div></div><div class="report-auth"><span>Documento ilustrativo · Dados fictícios</span><span>01 / 04</span></div></div></div>`,
  api:()=>`<div class="api-scene scene"><div class="api-address"><span class="http-method">GET</span><span>api.oficialdata.com.br/v1/<b>consultas</b></span><span class="copy-art">${icon('copy')}</span></div><div class="api-toolbar"><span class="api-tab active">Resposta</span><span class="api-tab">Cabeçalhos</span><span class="api-tab">Exemplo em cURL</span><span class="api-status"><i></i>200 OK <small>Exemplo</small></span></div><div class="code-window"><div class="code-lines" aria-hidden="true">${Array.from({length:17},(_,i)=>`<span>${i+1}</span>`).join('')}</div><pre><code>{
  <span class="code-key">"status"</span>: <span class="code-string">"concluido"</span>,
  <span class="code-key">"dados"</span>: {
    <span class="code-key">"nome"</span>: <span class="code-string">"Atlas Tecnologia Demo"</span>,
    <span class="code-key">"situacao"</span>: <span class="code-string">"ATIVA"</span>,
    <span class="code-key">"fontes"</span>: [
      {
        <span class="code-key">"nome"</span>: <span class="code-string">"Receita Federal"</span>,
        <span class="code-key">"resultado"</span>: <span class="code-string">"Localizado"</span>
      },
      {
        <span class="code-key">"nome"</span>: <span class="code-string">"CNDT"</span>,
        <span class="code-key">"resultado"</span>: <span class="code-string">"Negativa"</span>
      }
    ]
  }
}</code></pre></div><div class="api-bottom"><span>${icon('code')} Exemplo ilustrativo de integração</span><span>JSON</span></div></div>`
};

const refinedTitles = {consultar:'Resultado e certidão da fonte',processos:'Movimentações e prazos',calculadoras:'Cálculos e simulações'};
const refinedScenes = {
  consultar:()=>{
    const original=document.createElement('div');
    original.innerHTML=scenes.consultar();
    const logos=['receita-federal.svg','pgfn.png','tst.png','caixa.png'];
    original.querySelectorAll('.source-logo').forEach((slot,index)=>{
      const image=document.createElement('img');
      image.src='/images/orgaos/'+logos[index];
      image.alt='';
      image.setAttribute('aria-hidden','true');
      slot.replaceChildren(image);
    });
    const federal=[...original.querySelectorAll('.source-row')].find(row=>row.querySelector('strong').textContent==='PGFN / Receita');
    const status=federal.querySelector('.source-check');
    status.className='source-debt-status';
    status.textContent='Positiva';
    status.title='Certidão positiva com efeitos de negativa';
    return `<div class="refined-consult refined-consult--list scene">${original.querySelector('.consult-ui').outerHTML}<figure class="rc-document"><a class="rc-document-stack" href="/images/landing/tarefas/cnd-federal-anonimizada.png" target="_blank" rel="noopener" aria-label="Abrir a certidão real com dados protegidos em nova aba"><img class="rc-cndt-back" src="/images/landing/tarefas/cndt-positiva-desfocada.webp" width="1428" height="2021" alt="" aria-hidden="true"><span class="rc-paper-front"><img class="rc-federal-front" src="/images/landing/tarefas/cnd-federal-anonimizada.png" alt="Certidão real da Receita Federal e PGFN, positiva com efeitos de negativa, com os campos de nome, CNPJ e código de controle removidos e desfocados" width="1428" height="2021"></span></a><figcaption><span>${icon('check')} Documento real · Dados protegidos</span></figcaption></figure></div>`;
  },
  investigar:()=>`<div class="refined-graph scene">
    <div class="rg-top"><span>${icon('graph')} Pessoas, contatos e patrimônio</span><span>6 nós <i>·</i> 5 vínculos</span></div>
    <div class="rg-canvas" role="group" aria-label="Exemplo fictício: Ana Martins, renda presumida de R$ 8.500 por mês, telefone (11) 90000-0000, veículo Jeep Compass e participação em Atlas Tecnologia e Brava Participações. Um apartamento é apontado na pesquisa da Brava, com titularidade a confirmar.">
      <svg class="rg-lines rg-lines--wide" viewBox="0 0 1000 600" preserveAspectRatio="none" aria-hidden="true"><path d="M500 300H370Q330 300 330 260V160Q330 120 290 120H170M500 300H370Q330 300 330 340V440Q330 480 290 480H170M500 300H630Q670 300 670 260V130Q670 90 710 90H830M500 300H830"/><path class="rg-link-pending" d="M830 300V510"/></svg>
      <svg class="rg-lines rg-lines--stacked" viewBox="0 0 1000 600" preserveAspectRatio="none" aria-hidden="true"><path d="M500 72V390M250 240H750M250 390H750"/><path class="rg-link-pending" d="M750 390V540"/></svg>
      <div class="rg-card rg-card--person"><div class="rg-person-heading"><span class="rg-card-icon">${icon('person')}</span><div><small>Pessoa investigada</small><strong>Ana Martins</strong></div></div><div class="rg-income"><span>Renda presumida</span><strong>R$ 8.500 <span>/ mês</span></strong><small>Estimativa · Fonte privada</small></div></div>
      <div class="rg-card rg-card--phone"><div class="rg-card-heading"><span class="rg-card-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 3 3 5-3 3a15 15 0 0 0 5 5l3-3 5 3-1 4c-1 4-9 0-13-4S0 4 4 3z"/></svg></span><small>Telefone · (11)</small></div><strong>90000-0000</strong><span class="rg-card-note">Contato cadastral</span></div>
      <div class="rg-card rg-card--vehicle"><div class="rg-card-heading"><span class="rg-card-icon">${icon('car')}</span><small>Veículo</small></div><strong>Jeep Compass</strong><span class="rg-card-note">ABC0D00 · 2022</span></div>
      <div class="rg-card rg-card--atlas"><div class="rg-card-heading"><span class="rg-card-icon">${icon('building')}</span><small>Empresa</small></div><strong>Atlas Tecnologia</strong><span class="rg-relation">Sócia · 60%</span></div>
      <div class="rg-card rg-card--brava"><div class="rg-card-heading"><span class="rg-card-icon">${icon('building')}</span><small>Empresa</small></div><strong>Brava Participações</strong><span class="rg-relation">Sócia · 25%</span></div>
      <div class="rg-card rg-card--property"><div class="rg-card-heading"><span class="rg-card-icon">${icon('home')}</span><small>Imóvel</small></div><strong>Apartamento</strong><span class="rg-card-note">São Paulo · SP</span><span class="rg-pending">A confirmar</span></div>
    </div>
    <div class="rg-bottom"><span class="rg-legend"><span><i></i>Vínculos encontrados</span><span><i class="rg-key-pending"></i>A confirmar</span></span><span>Dados fictícios</span></div>
  </div>`,
  processos:()=>{
    const original=document.createElement('div');
    original.innerHTML=scenes.processos();
    const scene=original.firstElementChild;
    scene.classList.add('process-scene--restored');
    const head=scene.querySelector('.timeline-head');
    head.innerHTML=`<span class="process-timeline-heading">${head.innerHTML}</span><nav class="process-calc-shortcuts" aria-label="Calculadoras judiciais"><span class="process-calculators-label"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8v4H8zM8 14h1m6 0h1m-8 4h1m6 0h1"/></svg>Calculadoras</span><a href="/app/atualizacao-judicial/novo?fluxo=sentenca">Cumprimento de sentença <span aria-hidden="true">↗</span></a><a href="/app/atualizacao-judicial/novo?fluxo=atualizacao">Atualizar um valor <span aria-hidden="true">↗</span></a></nav>`;
    return scene.outerHTML;
  },
  relatorios:()=>`<div class="refined-reports scene"><div class="rr-top"><span>${icon('report')} Relatório Completo</span><span>Resultado <i>·</i> Fontes <i>·</i> Documentos</span></div><div class="rr-spread"><article class="rr-paper rr-support"><div class="rr-paper-brand">OficialData<span>02 / 04</span></div><div class="rr-support-title"><small>DETALHAMENTO</small><h3>O que cada fonte<br>respondeu.</h3></div><div class="rr-source"><div><span>01</span><strong>Receita Federal</strong></div><p>Dados cadastrais</p><b>Cadastro ativo</b></div><div class="rr-source"><div><span>02</span><strong>CND Federal</strong></div><p>Tributos federais e dívida ativa</p><b class="rr-amber">Positiva com efeitos de negativa</b></div><div class="rr-source"><div><span>03</span><strong>CNDT</strong></div><p>Débitos trabalhistas</p><b>Certidão negativa</b></div><div class="rr-appendix">${icon('report')} Documentos das fontes anexados</div></article><article class="rr-paper rr-cover"><div class="rr-paper-brand">OficialData<span>DADOS DEMONSTRATIVOS</span></div><div class="rr-opening"><span>RELATÓRIO COMPLETO</span><h3>Atlas Tecnologia<br>Demo</h3><div><span>Pesquisa de pessoa jurídica</span><span>17 OUT 2026</span></div></div><div class="rr-kpis"><div><strong>08</strong><span>fontes consultadas</span></div><div><strong>04</strong><span>documentos</span></div><div><strong>01</strong><span>ressalva</span></div></div><div class="rr-section-title"><span>01</span><h4>Resultados em destaque</h4></div><div class="rr-highlight"><small>CND FEDERAL · RECEITA FEDERAL / PGFN</small><h4>Positiva com efeitos <br>de negativa</h4><p>A situação e a validade constam na certidão anexada.</p></div><div class="rr-section-title"><span>02</span><h4>Visão das fontes</h4></div><div class="rr-table"><div><strong>Fonte</strong><strong>Resultado</strong></div><div><span>Receita Federal</span><b>Ativa</b></div><div><span>CNDT</span><b>Negativa</b></div><div><span>FGTS</span><b>Regular</b></div></div><div class="rr-footer"><span>Fontes identificadas · Comprovantes organizados</span><strong>01 / 04</strong></div></article></div></div>`,
  api:()=>`<div class="refined-api ra-rich scene"><div class="ra-top"><div class="ra-dots" aria-hidden="true"><i></i><i></i><i></i></div><span>Consulta a uma fonte oficial</span><span class="ra-json">JSON</span></div><div class="ra-request"><span>GET</span><div>api.oficialdata.com.br<b>/v1/consultas</b></div><span class="ra-inline-status">200 OK</span></div><div class="ra-response-head"><strong>Resposta</strong><span><i></i>200 OK <small>Exemplo</small></span></div><div class="ra-source-summary"><span><img src="/images/orgaos/receita-federal.svg" alt="" aria-hidden="true">CND Federal <small>RFB / PGFN</small></span><span class="ra-document-type">${icon('report')} PDF disponível</span></div><div class="ra-code"><pre aria-label="Resposta JSON ilustrativa com resultado da certidão e comprovante"><code>{
  <span class="ra-key">"id"</span>: <span class="ra-string">"demo_8f2c"</span>,
  <span class="ra-key">"status"</span>: <span class="ra-string">"concluido"</span>,
  <span class="ra-key">"fonte"</span>: <span class="ra-string">"cnd_federal"</span>,
  <span class="ra-key">"consultado_em"</span>: <span class="ra-string">"2026-10-18T12:30:00Z"</span>,
  <span class="ra-key">"alvo"</span>: {
    <span class="ra-key">"tipo"</span>: <span class="ra-string">"cnpj"</span>,
    <span class="ra-key">"documento"</span>: <span class="ra-string">"12.345.678/0001-90"</span>,
    <span class="ra-key">"nome"</span>: <span class="ra-string">"Atlas Tecnologia Demo"</span>
  },
  <span class="ra-key">"resultado"</span>: {
    <span class="ra-key">"certidao"</span>: <span class="ra-string ra-result-value">"Positiva com efeitos de negativa"</span>,
    <span class="ra-key">"debitos_identificados"</span>: <span class="ra-boolean">true</span>,
    <span class="ra-key">"emissao"</span>: <span class="ra-string">"2026-10-18"</span>,
    <span class="ra-key">"validade"</span>: <span class="ra-string">"2027-04-11"</span>
  },
  <span class="ra-key">"documento"</span>: {
    <span class="ra-key">"disponivel"</span>: <span class="ra-boolean">true</span>,
    <span class="ra-key">"tipo"</span>: <span class="ra-string">"application/pdf"</span>,
    <span class="ra-key">"url"</span>: <span class="ra-string">"https://example.com/cnd.pdf"</span>
  }
}</code></pre></div><div class="ra-foot"><span>${icon('check')} Dados estruturados e comprovante</span><span>Estrutura ilustrativa</span></div></div>`
};

const calculatorExamples={
  sentenca:{title:'Cumprimento de sentença',icon:'process',note:'Débito, multa e honorários',baseLabel:'Valor principal',base:'<span>R$</span> 10.000<span>,00</span>',rows:[['Correção monetária','R$ 750,00','correction',750],['Juros','R$ 500,00','interest',500],['Multa · 10%','R$ 1.125,00','fine',1125],['Honorários · 10%','R$ 1.125,00','fees',1125]],subtotal:['Principal corrigido + juros','R$ 11.250,00'],label:'Total do débito',total:'R$ 13.500<span>,00</span>',caption:'Cumprimento de sentença',metrics:[['Principal','R$ 10.000,00'],['Acréscimos','R$ 3.500,00']],parts:[['principal',10000],['correction',750],['interest',500],['fine',1125],['fees',1125]],url:'/app/atualizacao-judicial/novo?fluxo=sentenca'},
  atualizacao:{title:'Atualizar um valor',icon:'calendar',note:'Correção monetária e juros',baseLabel:'Valor principal',base:'<span>R$</span> 10.000<span>,00</span>',rows:[['Correção monetária','R$ 750,00','correction',750],['Juros','R$ 500,00','interest',500]],subtotal:['Principal corrigido + juros','R$ 11.250,00'],label:'Valor atualizado',total:'R$ 11.250<span>,00</span>',caption:'Atualização de valor',metrics:[['Principal','R$ 10.000,00'],['Acréscimos','R$ 1.250,00']],parts:[['principal',10000],['correction',750],['interest',500]],url:'/app/atualizacao-judicial/novo?fluxo=atualizacao'},
  custo:{title:'Custo do processo',icon:'calculator',note:'Equipe, estrutura e despesas',baseLabel:'Período analisado',base:'12 <span>meses</span>',rows:[['Equipe','R$ 6.000,00','principal',6000],['Estrutura','R$ 3.600,00','correction',3600],['Desembolsos','R$ 2.400,00','interest',2400]],subtotal:['Despesas reembolsáveis','R$ 2.400,00'],label:'Custo total do processo',total:'R$ 12.000<span>,00</span>',caption:'Estimativa para 12 meses',metrics:[['Reembolsável','R$ 2.400,00'],['Custo líquido','R$ 9.600,00']],parts:[['principal',6000],['correction',3600],['interest',2400]],url:'/app/custo-processo/novo'},
  regimes:{title:'Regimes tributários',icon:'building',note:'Simples, presumido e real',baseLabel:'Receita anual do exemplo',base:'<span>R$</span> 600.000<span>,00</span>',rows:[['Simples Nacional','R$ 63.360,00','correction',63360],['Lucro presumido','R$ 144.684,00','interest',144684],['Lucro real','R$ 144.554,00','principal',144554]],subtotal:['Serviços com Fator R','Cenário 2026'],label:'Menor carga no cenário',total:'R$ 63.360<span>,00</span>',caption:'Simples Nacional · Estimativa anual',url:'/app/calculos/regimes-tributarios'}
};
const calculatorStories={
  sentenca:{heading:'Da sentença ao valor devido.',text:'Correção, juros e acréscimos em uma conta que você consegue explicar.',tag:'Cumprimento de sentença',hint:'Do principal ao total',start:'R$ 10.000',end:'R$ 13.500',bars:[34,38,42,48,54,59,66,74,82,94]},
  atualizacao:{heading:'O tempo passa. O valor acompanha.',text:'Descubra quanto vale hoje um valor de outra data.',tag:'Atualização de valores',hint:'Evolução ilustrativa',start:'Valor original',end:'Valor atualizado',bars:[38,40,45,50,56,62,66,71,78,87]},
  custo:{heading:'Antes de assumir, saiba o custo.',text:'Enxergue o que o processo vai consumir de equipe, estrutura e despesas.',tag:'Planejamento do processo',hint:'Distribuição no período',start:'1º mês',end:'12º mês',bars:[56,83,45,64,40,75,52,92,66,48]},
  regimes:{heading:'Uma escolha melhor começa na comparação.',text:'Compare os regimes e visualize a transição tributária de 2026 a 2033.',tag:'Simulação tributária',hint:'Menor imposto × comparado',start:'2026',end:'2033'}
};
function calculatorVisualBody(mode,projection=null){
  const example=calculatorExamples[mode],story=calculatorStories[mode];
  const graphic=projection?projection.chart:(story.bars||[]).map((height,i)=>`<span style="--bar:${height}%;--delay:${i*20}ms"></span>`).join('');
  const total=projection?projection.total:example.total;
  const caption=projection?projection.caption:example.caption;
  return `<section class="calculator-showcase"><div class="calculator-intro"><span class="calculator-story-icon">${icon(example.icon)}</span><span class="calculator-story-tag">${story.tag}</span><h3>${story.heading}</h3><p>${story.text}</p><a class="calculator-story-link" href="${example.url}">${mode==='regimes'?'Explorar a simulação':'Fazer meu cálculo'} <span aria-hidden="true">↗</span></a></div><div class="calculator-preview-wrap"><div class="calculator-preview-card"><div class="calculator-preview-heading"><span>${mode==='regimes'?'Menor imposto · 2026':example.label}</span><span class="calculator-preview-mark">${icon('check')}</span></div><strong class="calculator-total">${total}</strong><span class="calculator-preview-caption">${caption}</span><div class="calculator-mini-chart${projection?' calculator-mini-chart--tax':''}" role="img" aria-label="${projection?'Projeção anual de menor imposto e regime comparado, de 2026 a 2033, usando cenário ilustrativo do simulador.':story.hint+'; dados demonstrativos.'}">${graphic}</div><div class="calculator-chart-axis"><span>${story.start}</span><span>${story.end}</span></div>${projection?projection.control:`<span class="calculator-preview-note">${icon('check')} ${mode==='custo'?'Equipe, estrutura e despesas':'Memória de cálculo detalhada'}</span>`}</div></div></section>`;
}
function calculatorTaxChartPreview(compared='real'){
  const engine=window.SimuladorRegimesTributarios;
  if(!engine)return calculatorVisualBody('regimes');
  const labels={sn:'Simples Nacional',pres:'Lucro presumido',real:'Lucro real',snh:'Simples híbrido'};
  const years=Array.from({length:8},(_,index)=>{
    const year=2026+index;
    const results=engine.calcular({fat:600000,luc:90000,folha:168000,comp:100000,ativ:'servFR',ano:year,aloc:5,cbs:8.8,ibs:17.7,enc:27.8,cpp4:22}).out;
    const best=results.filter(item=>item.elig&&!item.none&&Number.isFinite(item.total)).reduce((a,b)=>a.total<=b.total?a:b);
    return {year,best,selected:results.find(item=>item.id===compared)};
  });
  const max=Math.max(...years.flatMap(item=>[item.best.total,item.selected?.elig&&!item.selected.none?item.selected.total:0]));
  const chart=years.map(({year,best,selected})=>`<span class="calculator-year-bars" data-tax-year="${year}" data-tax-best="${best.id}" data-tax-total="${best.total.toFixed(2)}"><i class="calculator-year-best" style="height:${best.total/max*100}%" title="${year}: ${labels[best.id]} · R$ ${best.total.toLocaleString('pt-BR')}"></i><i class="calculator-year-compared" style="height:${selected?.elig&&!selected.none?selected.total/max*100:0}%" title="${year}: ${labels[compared]}"></i></span>`).join('');
  const amount=years[0].best.total.toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}).split(',');
  return calculatorVisualBody('regimes',{total:`R$ ${amount[0]}<span>,${amount[1]}</span>`,caption:`${labels[years[0].best.id]} · Exemplo anual`,chart,control:`<label class="calculator-chart-select"><span><i></i>Menor imposto</span><select data-tax-compare aria-label="Regime para comparar">${Object.entries(labels).map(([id,label])=>`<option value="${id}"${id===compared?' selected':''}>${label}</option>`).join('')}</select></label>`});
}
function calculatorExampleBody(mode){
  return mode==='regimes'?calculatorTaxChartPreview():calculatorVisualBody(mode);
}
function calculatorExampleFoot(mode){
  return `<span>${mode==='regimes'?'Exemplo · Serviços · Receita de R$ 600 mil/ano':'Exemplo ilustrativo'}</span><span>${mode==='regimes'?'Valores constantes · Estimativa':'Detalhes na ferramenta'}</span>`;
}
refinedScenes.calculadoras=()=>`<div class="calculator-scene scene" data-calculator-mode="sentenca"><div class="calculator-top"><span>${icon('calculator')} Escolha uma calculadora</span><span>4 opções</span></div><div class="calculator-modes" role="group" aria-label="Tipo de cálculo demonstrativo">${Object.entries(calculatorExamples).map(([id,example])=>`<button type="button" data-calculator="${id}" aria-label="${example.title}" aria-pressed="${id==='sentenca'}"><span class="calculator-mode-icon">${icon(example.icon)}</span><span><strong>${example.title}</strong><small>${example.note}</small></span><span class="calculator-mode-check">${icon('check')}</span></button>`).join('')}</div><div class="calculator-body" aria-live="polite" aria-atomic="true">${calculatorExampleBody('sentenca')}</div><div class="calculator-foot">${calculatorExampleFoot('sentenca')}</div></div>`;

root.addEventListener('click',event=>{
  const button=event.target.closest('[data-calculator]');
  if(!button)return;
  const scene=button.closest('.calculator-scene');
  const mode=button.dataset.calculator;
  if(!scene||!calculatorExamples[mode])return;
  scene.dataset.calculatorMode=mode;
  scene.querySelectorAll('[data-calculator]').forEach(item=>item.setAttribute('aria-pressed',String(item===button)));
  scene.querySelector('.calculator-body').innerHTML=calculatorExampleBody(mode);
  scene.querySelector('.calculator-foot').innerHTML=calculatorExampleFoot(mode);
});

root.addEventListener('change',event=>{
  if(!event.target.matches('[data-tax-compare]'))return;
  const body=event.target.closest('.calculator-body');
  const selection=event.target.value;
  body.innerHTML=calculatorTaxChartPreview(selection);
  body.querySelector('[data-tax-compare]').focus();
});

refinedScenes.organizar=()=>{
  const original=document.createElement('div');
  original.innerHTML=scenes.organizar();
  original.firstElementChild.classList.add('office-scene--refined');
  const completed=original.querySelector('.task-checkbox.checked').closest('.task-row');
  completed.classList.add('task-row--done');
  completed.querySelector('strong').insertAdjacentHTML('afterend','<span class="task-duration" aria-label="Tempo de conclusão demonstrativo: 18 minutos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/></svg>18 min</span>');
  return original.innerHTML;
};

const fitRefinedReports=()=>{
  root.querySelectorAll('.rc-document-stack').forEach(stack=>{
    const paper=stack.querySelector('.rc-paper-front');
    const width=Math.min(stack.clientWidth*.78,stack.clientHeight*.91*595/842);
    paper.style.width=`${width}px`;
    paper.style.height=`${width*842/595}px`;
  });
  root.querySelectorAll('.refined-reports .rr-paper').forEach(paper=>{
    const available=paper.parentElement.clientHeight-paper.offsetTop-24;
    paper.style.setProperty('--paper-scale',Math.min(1,available/paper.offsetHeight).toFixed(3));
  });
};

document.fonts.ready.then(()=>requestAnimationFrame(fitRefinedReports));

root.addEventListener('click',event=>{
  const button=event.target.closest('[data-calc]');
  if(!button)return;
  const panel=button.closest('.rp-calculation');
  if(!panel)return;
  const sentence=button.dataset.calc==='sentenca';
  panel.querySelectorAll('[data-calc]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));
  panel.querySelector('.rp-total>strong').innerHTML=sentence?'R$ 13.500<span>,00</span>':'R$ 11.250<span>,00</span>';
  panel.querySelector('.rp-penalty').hidden=!sentence;
  panel.querySelector('.rp-fees').hidden=!sentence;
  panel.querySelector('.rp-calc-link').href='/app/atualizacao-judicial/novo?fluxo='+(sentence?'sentenca':'atualizacao');
});

const nav=root.querySelector('.tools'),visual=root.querySelector('.detail>.visual'),zoom=root.querySelector('.zoom');
let active=0,previousOverflow='';
function render(announce=false){
 const tool=tools[active];
 nav.querySelectorAll('[data-tool]').forEach(button=>button.setAttribute('aria-pressed',String(Number(button.dataset.tool)===active)));
 root.querySelector('[data-tool-title]').textContent=refinedTitles[tool.id]||tool.panel;
 visual.dataset.scene=tool.id;visual.innerHTML=(refinedScenes[tool.id]||scenes[tool.id])();
 root.querySelector('.counter').innerHTML='<strong>0'+(active+1)+'</strong><span>/ 0'+tools.length+'</span>';
 root.querySelector('.explore-label').textContent=tool.label;root.querySelector('.explore').href=tool.url;
 if(announce)root.querySelector('[data-tool-announcement]').textContent=tool.title+'. Demonstração '+(active+1)+' de '+tools.length+'.';
 requestAnimationFrame(fitRefinedReports);
}
nav.innerHTML=tools.map((tool,index)=>'<button type="button" class="tool-button" data-tool="'+index+'" aria-pressed="'+(index===0)+'"><span class="tool-icon">'+icon(tool.icon)+'</span><span class="tool-title">'+tool.title+'</span><span class="tool-arrow" aria-hidden="true">↗</span></button>').join('');
nav.addEventListener('click',event=>{const button=event.target.closest('[data-tool]');if(!button)return;active=Number(button.dataset.tool);render(true);});
nav.addEventListener('keydown',event=>{
 if(!['ArrowDown','ArrowUp','ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
 event.preventDefault();active=event.key==='Home'?0:event.key==='End'?tools.length-1:(active+(['ArrowDown','ArrowRight'].includes(event.key)?1:-1)+tools.length)%tools.length;
 render(true);nav.querySelector('[data-tool="'+active+'"]').focus({preventScroll:true});
});
root.querySelector('.previous').addEventListener('click',()=>{active=(active+tools.length-1)%tools.length;render(true);});
root.querySelector('.next').addEventListener('click',()=>{active=(active+1)%tools.length;render(true);});
const expand=root.querySelector('.expand');expand.innerHTML=icon('expand');
expand.addEventListener('click',()=>{
 const tool=tools[active],calculatorMode=visual.querySelector('.calculator-scene')?.dataset.calculatorMode,taxCompared=visual.querySelector('[data-tax-compare]')?.value;
 zoom.querySelector('[data-zoom-title]').textContent=tool.title;
 zoom.querySelector('.zoom-content').innerHTML='<div class="visual" data-scene="'+tool.id+'">'+(refinedScenes[tool.id]||scenes[tool.id])()+'</div>';
 if(calculatorMode)zoom.querySelector('[data-calculator="'+calculatorMode+'"]').click();
 const select=zoom.querySelector('[data-tax-compare]');if(select&&taxCompared){select.value=taxCompared;select.dispatchEvent(new Event('change',{bubbles:true}));}
 previousOverflow=document.body.style.overflow;document.body.style.overflow='hidden';zoom.showModal();requestAnimationFrame(fitRefinedReports);
});
zoom.querySelector('[data-close-zoom]').addEventListener('click',()=>zoom.close());
zoom.addEventListener('click',event=>{if(event.target===zoom)zoom.close();});
zoom.addEventListener('close',()=>{document.body.style.overflow=previousOverflow;expand.focus({preventScroll:true});});
let frame;const onResize=()=>{cancelAnimationFrame(frame);frame=requestAnimationFrame(fitRefinedReports);};
window.addEventListener('resize',onResize);
dispose=()=>{window.removeEventListener('resize',onResize);cancelAnimationFrame(frame);if(zoom.open)zoom.close();delete root.dataset.toolsReady;};
root.dataset.toolsReady='true';render();

}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
document.addEventListener('contentLoaded',init);
})();
