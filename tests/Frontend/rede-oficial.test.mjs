import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
// Tela e SPA reais; transporte sintético. Escritas só na transação revertida do banco de testes.
const fixture = JSON.parse(execFileSync('docker',['exec','-i',...phpTeste],{input:readFileSync(new URL('./fixtures/rede-oficial.php',import.meta.url)),maxBuffer:8*1024*1024}));
const dest=evidencias('rede-oficial-respostas-20261014');
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
const results=[];
const widths=process.env.REDE_VIEWPORTS?process.env.REDE_VIEWPORTS.split(',').map(Number):[1440,520,390,320];
try {
for (const width of widths) for (const theme of ['light','dark']) {
 const page=await browser.newPage({viewport:{width,height:1000}});
 const errors=[], posts=[];let statusCalls=0, final=false, snapshot=structuredClone(fixture.rede), responseCalls=0, failResponse=false;
 await page.addInitScript(theme=>{
  localStorage.setItem('oficialdata_theme',theme);localStorage.setItem('oficialdata-theme',theme);
  // A animação pode terminar antes do load da página. Observe a entrada desde a primeira pintura.
  const entrada = new MutationObserver(() => {
   if (!document.querySelector('.rede-oficial.rede-entrando')) return;
   window.__redeEntrou = true;
   entrada.disconnect();
  });
  entrada.observe(document, {subtree:true, childList:true, attributeFilter:['class']});
  window.__streams=[];window.EventSource=class {constructor(url){this.url=url;this.closed=false;window.__streams.push(this)} close(){this.closed=true}};
  window.__redeTimers=new Map();const interval=window.setInterval.bind(window), timeout=window.setTimeout.bind(window),clearI=window.clearInterval.bind(window),clearT=window.clearTimeout.bind(window);
  window.setInterval=(fn,ms,...args)=>{const id=interval(fn,ms,...args);if(new Error().stack.includes('consulta-lote-detalhe'))window.__redeTimers.set(id,'interval');return id};
  window.clearInterval=id=>{window.__redeTimers.delete(id);clearI(id)};
  window.setTimeout=(fn,ms,...args)=>{let id;const wrapped=()=>{window.__redeTimers.delete(id);fn(...args)};id=timeout(wrapped,ms);if(new Error().stack.includes('consulta-lote-detalhe'))window.__redeTimers.set(id,'timeout');return id};
  window.clearTimeout=id=>{window.__redeTimers.delete(id);clearT(id)};
 },theme);
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url());
  // Desliga só o coletor. Toda escrita iniciada pela tela continua sob verificação.
  if (req.method() === 'GET' && url.pathname === '/js/analista-eventos.js') return route.fulfill({ contentType: 'application/javascript', body: '' });
  if(req.method()==='POST'){posts.push(url.pathname);return route.fulfill({status:403,body:'{}'});}
  if(/^\/(build|css|js|images|binary_files)\//.test(url.pathname)){
   try{return route.fulfill({body:publico(url.pathname),contentType:url.pathname.endsWith('.js')?'application/javascript':url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.woff2')?'font/woff2':url.pathname.endsWith('.svg')?'image/svg+xml':url.pathname.endsWith('.png')?'image/png':'application/octet-stream'});}catch{return route.fulfill({status:404,body:''});}
  }
  if(url.pathname.endsWith('/status')&&url.searchParams.has('resposta_id')){
   responseCalls++;
   if(failResponse)return route.fulfill({status:503,contentType:'application/json',body:'{"success":false}'});
   return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,html:'<div data-resposta-fonte="'+url.searchParams.get('fonte')+'" data-resposta-alvo="'+url.searchParams.get('resposta_id')+'">'+fixture.resposta+'</div>'})});
  }
  if(url.pathname.endsWith('/status')){statusCalls++;return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,status:final?'finalizado':'processando',total_resultados:2,rede:final?fixture.partial:snapshot})});}
  if(url.pathname.includes('csrf-token'))return route.fulfill({contentType:'application/json',body:'{"csrf_token":"teste"}'});
  if(url.pathname==='/app/consulta/historico')return route.fulfill({contentType:'text/html',body:'<div id="rede-trabalho"><h1>Histórico</h1><a data-link href="/app/consulta/lote/'+fixture.id+'">Voltar à consulta</a></div>'});
  if(url.pathname==='/app/consulta/lote/'+fixture.id)return route.fulfill({contentType:'text/html',body:req.headers()['x-requested-with']?(final?fixture.finalFragment:fixture.fragment):(final?fixture.finalHtml:fixture.html)});
  return route.fulfill({contentType:'application/json',body:'{}'});
 });
 await page.goto('https://rede.oficialdata.test/app/consulta/lote/'+fixture.id);
 await page.waitForSelector('.rede-node');
 assert.equal(await page.evaluate(()=>window.__redeEntrou),true,'a rede iniciou a animação de entrada');
 await page.locator('.rede-oficial:not(.rede-entrando)').waitFor();
 assert.equal(await page.locator('.rede-oficial').evaluate(e=>e.classList.contains('rede-entrando')),false);
 await page.evaluate(theme=>{document.documentElement.dataset.theme=theme;document.documentElement.classList.toggle('dark',theme==='dark')},theme);
 await page.waitForTimeout(250);
 assert.equal(await page.locator('.rede-node').count(),6);
 assert.match(await page.locator('[data-rede-contagem]').innerText(),/3 de 6/);
 assert.equal(await page.locator('[data-rede-mensagem]').innerText(),'Confira as respostas já disponíveis.');
 assert.equal(await page.locator('[data-rede-borda]').getAttribute('stroke-dasharray'),'50 100');
 await page.waitForSelector('[data-resposta-fonte=crf_fgts]');
 assert.equal(await page.locator('[data-rede-resposta]').isVisible(),false);
 const initialResponseCalls=responseCalls;
 // Resize/snapshots idênticos não refazem requests nem substituem a resposta.
 await page.evaluate(()=>window.__responseNode=document.querySelector('[data-resposta-fonte]'));
 assert.equal(await page.locator('.rede-selo').evaluate(e=>Math.round(e.querySelector('.rede-borda').getBoundingClientRect().width-e.getBoundingClientRect().width)),8);
 // A refresh must preserve the path and animation timeline, even across cycle boundaries.
 await page.evaluate(()=>{window.__activeArm=document.querySelector('.rede-conexoes .processando');window.__activeAnimation=window.__activeArm.getAnimations()[0];window.__activeCard=document.querySelector('.rede-node.processando rect');window.__activeCardAnimation=window.__activeCard.getAnimations()[0]});
 await page.waitForTimeout(3200);
 await page.evaluate(()=>{window.__streams.find(s=>!s.closed).onmessage({data:'{"status":"processando"}'})});
 await page.waitForTimeout(200);
 assert.equal(await page.evaluate(()=>window.__activeArm===document.querySelector('.rede-conexoes .processando')),true);
 assert.equal(await page.evaluate(()=>window.__activeAnimation===window.__activeArm.getAnimations()[0]),true);
 assert.ok(await page.evaluate(()=>window.__activeAnimation.currentTime>3000));
 assert.equal(await page.evaluate(()=>window.__activeCardAnimation===document.querySelector('.rede-node.processando rect').getAnimations()[0]),true);
 assert.ok(await page.evaluate(()=>window.__activeCardAnimation.currentTime>3000));
 assert.equal(responseCalls,initialResponseCalls);
 assert.equal(await page.evaluate(()=>window.__responseNode===document.querySelector('[data-resposta-fonte]')),true);
 // A chegada de uma fonte mostra sua resposta sem clicar nem roubar foco/scroll.
 await page.locator('[data-rede-abrir-alvos]').focus();
 const focusBefore=await page.evaluate(()=>document.activeElement.getAttribute('data-rede-abrir-alvos'));
 const scrollBefore=await page.evaluate(()=>scrollY);
 const estadual=snapshot.alvos[0].fontes.find(f=>f.chave==='cnd_estadual');
 Object.assign(estadual,{disponivel:true,estado:'recebida',desfecho:'sucesso',label:'Resposta recebida',em:new Date().toISOString()});
 await page.evaluate(()=>window.__streams.find(s=>!s.closed).onmessage({data:'{"status":"processando"}'}));
 await page.waitForSelector('[data-resposta-fonte=cnd_estadual]');
 assert.equal(await page.evaluate(()=>document.activeElement.getAttribute('data-rede-abrir-alvos')),focusBefore);
 assert.ok(Math.abs(await page.evaluate(()=>scrollY)-scrollBefore)<2);
 snapshot=structuredClone(fixture.rede);
 await page.evaluate(()=>window.__streams.find(s=>!s.closed).onmessage({data:'{"status":"processando"}'}));
 await page.waitForSelector('[data-resposta-fonte=crf_fgts]');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_estadual] rect').evaluate(e=>getComputedStyle(e).animationName),'rede-card-flow');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_federal]').getAttribute('data-desfecho'),'sucesso');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_federal] .rede-outcome').innerText(),'✓');
 if(width<=520){
  assert.equal(await page.locator('.rede-nodes').evaluate(e=>getComputedStyle(e).display),'grid');
  assert.equal(await page.locator('.rede-nodes').evaluate(e=>getComputedStyle(e).gridTemplateColumns.split(' ').length),1);
  assert.equal(await page.locator('.rede-tray').isVisible(),false);
  assert.equal(await page.locator('.rede-node strong').first().evaluate(e=>getComputedStyle(e).fontSize),'16px');
  assert.ok(await page.locator('.rede-map').evaluate(e=>e.getBoundingClientRect().height)<850);
  const overlap=await page.evaluate(()=>{
   const items=[...document.querySelectorAll('.rede-node,.rede-centro')].map(e=>e.getBoundingClientRect());
   return items.some((a,i)=>items.slice(i+1).some(b=>Math.min(a.right,b.right)>Math.max(a.left,b.left)+1&&Math.min(a.bottom,b.bottom)>Math.max(a.top,b.top)+1));
  });assert.equal(overlap,false);
  assert.equal(await page.evaluate(()=>document.querySelector('.rede-centro').getBoundingClientRect().bottom<document.querySelector('.rede-node').getBoundingClientRect().top),true);
  assert.equal(await page.locator('.rede-node .rede-mark').first().evaluate(e=>getComputedStyle(e).whiteSpace),'nowrap');
  if(width<=340){assert.equal(await page.evaluate(()=>{
   const logo=document.querySelector('.mobile-auth-topbar__brand-logo').getBoundingClientRect();
   const actions=document.querySelector('.mobile-auth-topbar .topbar__acoes').getBoundingClientRect();
   return logo.right<=actions.left || logo.bottom<=actions.top || actions.bottom<=logo.top;
  }),true);
  assert.ok(await page.locator('.rede-head h2').evaluate(e=>e.getBoundingClientRect().height)<80);
  assert.equal(await page.locator('.rede-head').evaluate(e=>getComputedStyle(e).flexDirection),'column');}

 }
 // Controle real de tema e teclado, sem recriar a rede.
 await page.locator('[data-theme-toggle]:visible').first().click();
 assert.equal(await page.evaluate(()=>document.documentElement.dataset.theme),theme==='dark'?'light':'dark');
 await page.locator('[data-theme-toggle]:visible').first().click();
 await page.locator('.rede-node[data-fonte=cnd_federal]').focus();await page.keyboard.press('Enter');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_federal]').getAttribute('aria-pressed'),'true');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_federal]').evaluate(e=>getComputedStyle(e).outlineStyle),'solid');
 const start=await page.locator('[data-rede-tempo]').innerText();assert.notEqual(start,'00:00');
 await page.screenshot({path:`${dest}/processando-${theme}-${width}.png`,fullPage:true});
 const overflow=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,offenders:[...document.querySelectorAll('body *')].filter(e=>{const r=e.getBoundingClientRect();return r.right>innerWidth+1&&r.width>0&&!e.closest('.rede-tray-items,[data-rede-atividade]')}).map(e=>({tag:e.tagName,cls:e.className,x:e.getBoundingClientRect().x,w:e.getBoundingClientRect().width})).slice(0,12)}));
 if(overflow.scroll>overflow.width){console.log(JSON.stringify(overflow));throw new Error('overflow');}
 await page.locator('.rede-node[data-fonte=cnd_federal]').click();
 assert.match(await page.locator('[data-rede-explicacao]').innerText(),/A consulta desta fonte foi concluída/);
 await page.waitForSelector('[data-resposta-fonte=cnd_federal]');
 assert.equal(await page.locator('[data-rede-resposta]').isVisible(),false);
 // A escolha manual permanece mesmo quando outras respostas chegam.
 Object.assign(snapshot.alvos[0].fontes.find(f=>f.chave==='cnd_municipal'),{disponivel:true,estado:'recebida',em:new Date().toISOString()});
 await page.evaluate(()=>window.__streams.find(s=>!s.closed).onmessage({data:'{"status":"processando"}'}));
 await page.waitForTimeout(250);
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_federal]').getAttribute('aria-pressed'),'true');
 assert.equal(await page.locator('[data-resposta-fonte=cnd_federal]').count(),1);
 // Selecionar uma fonte em espera limpa a anterior; a chegada abre os dados.
 await page.locator('.rede-node[data-fonte=cndt]').click();
 assert.equal(await page.locator('[data-rede-resposta-html]').isVisible(),false);
 Object.assign(snapshot.alvos[0].fontes.find(f=>f.chave==='cndt'),{disponivel:true,estado:'em_emissao',em:new Date().toISOString()});
 await page.evaluate(()=>window.__streams.find(s=>!s.closed).onmessage({data:'{"status":"processando"}'}));
 await page.waitForSelector('[data-resposta-fonte=cndt]');
 // Falha de transporte tem nova tentativa explícita, sem consultar a origem.
 failResponse=true;
 await page.locator('.rede-node[data-fonte=cnd_federal]').click();
 await page.waitForSelector('[data-rede-resposta]:not([hidden])');
 failResponse=false;
 await page.locator('[data-rede-resposta]').click();
 await page.waitForSelector('[data-resposta-fonte=cnd_federal]');
 snapshot=structuredClone(fixture.rede);
 assert.match(await page.locator('[data-rede-resposta-html]').innerText(),/CND|Federal|Positiva|irregular/i);
 await page.locator('[data-rede-abrir-alvos]').click();await page.locator('#rede-alvo-select').selectOption(fixture.rede.alvos[1].id);
 assert.match(await page.locator('[data-rede-alvo-nome]').innerText(),/Segundo alvo/);
 await page.waitForSelector('[data-resposta-alvo="'+fixture.rede.alvos[1].resultado_id+'"]');
 await page.locator('#rede-alvo-select').selectOption(fixture.rede.alvos[0].id);
 // Repeated initialization stays at one SSE/clock.
 await page.evaluate(()=>{window.initConsultaLoteDetalhe();window.initConsultaLoteDetalhe()});
 assert.equal(await page.evaluate(()=>window.__streams.filter(s=>!s.closed).length),1);
 assert.equal(await page.evaluate(()=>[...window.__redeTimers.values()].filter(v=>v==='interval').length),1);
 // Error/reconnection preserves the same start, no double timers.
 await page.evaluate(()=>window.__streams.find(s=>!s.closed).onerror());await page.waitForTimeout(5300);
 assert.equal(await page.evaluate(()=>window.__streams.filter(s=>!s.closed).length),1);
 // Real SPA cleanup and browser back restore a snapshot with fresh listeners.
 await page.evaluate(()=>window.navigateTo('/app/consulta/historico'));await page.waitForSelector('#rede-trabalho');
 assert.equal(await page.evaluate(()=>window.__streams.filter(s=>!s.closed).length),0);
 assert.equal(await page.evaluate(()=>window.__redeTimers.size),0);
 await page.goBack();await page.waitForSelector('.rede-node');await page.waitForTimeout(400);
 assert.equal(await page.evaluate(()=>window.__streams.filter(s=>!s.closed).length),1);
 assert.equal(await page.evaluate(()=>[...window.__redeTimers.values()].filter(v=>v==='interval').length),1);
 // Real state transition reloads to the consolidated view, with disclosure closed.
 final=true;await page.evaluate(()=>window.__streams.find(s=>!s.closed).onmessage({data:'{"status":"finalizado"}'}));
 await page.waitForSelector('#rede-acompanhamento-concluido');
 assert.equal(await page.locator('#rede-acompanhamento-concluido').getAttribute('open'),null);
 assert.equal(await page.locator('.rede-stage').isVisible(),false);
 assert.equal(await page.evaluate(()=>window.__streams.filter(s=>!s.closed).length),0);
 assert.equal(await page.evaluate(()=>[...window.__redeTimers.values()].filter(v=>v==='interval').length),0);
 await page.evaluate(()=>window.scrollTo(0,0));
 await page.screenshot({path:`${dest}/resultado-${theme}-${width}.png`,fullPage:true});
 await page.locator('#rede-acompanhamento-concluido summary').click();
 assert.match(await page.locator('[data-rede-status]').innerText(),/parcial/);
 assert.equal(await page.locator('[data-rede-mensagem]').innerText(),'Consulta concluída. Confira os resultados.');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_estadual]').getAttribute('data-desfecho'),'erro');
 assert.equal(await page.locator('.rede-node[data-fonte=cnd_estadual] .rede-outcome').innerText(),'×');
 assert.equal(await page.locator('.rede-node[data-fonte=cndt]').getAttribute('data-desfecho'),'indeterminado');
 assert.equal(await page.locator('.rede-node[data-fonte=cndt] .rede-outcome').innerText(),'?');
 assert.equal(await page.locator('.rede-tray-source[data-fonte=cndt]').evaluate(e=>getComputedStyle(e).borderTopColor),await page.locator('.rede-node[data-fonte=cndt]').evaluate(e=>getComputedStyle(e).borderTopColor));
 assert.equal(await page.locator('.rede-tray-source[data-fonte=cnd_estadual]').evaluate(e=>getComputedStyle(e).borderTopColor),await page.locator('.rede-node[data-fonte=cnd_estadual]').evaluate(e=>getComputedStyle(e).borderTopColor));
 assert.equal(await page.evaluate(()=>[...document.querySelectorAll('.rede-conexoes path')].some(p=>getComputedStyle(p).animationName!=='none')),false);
 await page.emulateMedia({reducedMotion:'reduce'});
 assert.equal(await page.evaluate(()=>[...document.querySelectorAll('.rede-oficial *')].some(p=>getComputedStyle(p).animationName!=='none')),false);
 await page.evaluate(()=>window.scrollTo(0,0));
 await page.screenshot({path:`${dest}/conclusao-parcial-${theme}-${width}.png`,fullPage:true});
 assert.equal(posts.length,0);assert.deepEqual(errors,[]);
 results.push({width,theme,statusCalls,errors,posts,clock:start});await page.close();
}
} finally {await browser.close();writeFileSync(dest+(process.env.REDE_VIEWPORTS?'/validacao-'+widths.join('-')+'.json':'/validacao.json'),JSON.stringify(results,null,2));}
console.log(JSON.stringify(results));
